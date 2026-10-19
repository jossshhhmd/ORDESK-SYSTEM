from pathlib import Path
from hashlib import sha256
from collections import Counter
import json,zipfile,io,sys
import openpyxl
from PIL import Image
from pypdf import PdfReader
root=Path(sys.argv[1]) if len(sys.argv)>1 else Path(__file__).parent
snap=json.loads((root/'snapshot.json').read_text(encoding='utf-8'))
w=openpyxl.load_workbook(root/'actual-xlsx.xlsx')
assert len(w.worksheets)==len(snap['blocks'])+1
for sheet,block in zip(w.worksheets[1:],snap['blocks']):
    assert [c.value for c in sheet[1]]==[c['label'] for c in block['columns']]
    for row,expected in zip(sheet.iter_rows(min_row=2),block['rows']):
        for cell,col in zip(row,block['columns']):
            v=expected.get(col['key'])
            if isinstance(v,(int,float)):
                assert isinstance(cell.value,(int,float));assert abs(cell.value-v/(100 if col.get('percentage') else 1))<1e-7
            else:assert cell.value==v
    assert sheet.max_row==(len(block['rows'])+1 if block['rows'] else 2)
    if not block['rows']:assert sheet.cell(2,1).value==block['empty']
print('PASS downloaded workbook: all headers, rows, numeric cells and totals match captured snapshot')
special=root/'percentage-special.xlsx'
if special.exists():
    book=openpyxl.load_workbook(special)
    branch=next(s for s in book if s.title.startswith('All Branch'))
    assert branch.cell(2,1).value=='=1+1 & <ñ> '
    assert branch.cell(2,1).data_type=='s'
    shares=[i+1 for i,c in enumerate(branch[1]) if 'share %' in str(c.value)]
    assert shares
    for col in shares:
        assert branch.cell(2,col).number_format=='0.00%'
        assert isinstance(branch.cell(2,col).value,(int,float))
    assert not [c for s in book for row in s for c in row if c.data_type=='f']
    print('PASS percentage formatting; special characters and formula-looking text remain literal; XML controls removed')
first=root/'repeated-first.xlsx';second=root/'repeated-second.xlsx'
if first.exists() and second.exists():
    a=openpyxl.load_workbook(first);b=openpyxl.load_workbook(second)
    sa=next(s for s in a if s.title.startswith('All Branch'));sb=next(s for s in b if s.title.startswith('All Branch'))
    assert any('Q2' in str(c.value) for c in sa[1]);assert not any('Q2' in str(c.value) for c in sb[1]);assert any('Q1' in str(c.value) for c in sb[1])
    print('PASS repeated downloads change period columns from Q1+Q2 to Q1')
pdf=PdfReader(root/'actual-pdf.pdf')
raw=[]
for p in pdf.pages:
    assert list(p.mediabox)==[0,0,960,540]
    for obj in p['/Resources']['/XObject'].values():
        x=obj.get_object()
        if x.get('/Subtype')=='/Image':raw.append(sha256(x.get_data()).hexdigest())
preview=[sha256((root/f'pdf-page-{i+1}.jpg').read_bytes()).hexdigest() for i in range(len(pdf.pages))]
assert Counter(raw)==Counter(preview)
with zipfile.ZipFile(root/'actual-jpg.zip') as z:
    assert z.testzip() is None
    j=[]
    for name in z.namelist():
        data=z.read(name);img=Image.open(io.BytesIO(data));img.load();assert img.size==(2880,1620);j.append(sha256(data).hexdigest())
    assert Counter(j)==Counter(preview)
with zipfile.ZipFile(root/'actual-pptx.pptx') as z:
    assert z.testzip() is None
    media=[sha256(z.read(n)).hexdigest() for n in z.namelist() if n.startswith('ppt/media/') and n.lower().endswith(('.jpg','.jpeg','.png'))]
    assert Counter(media)==Counter(preview)
print(f'PASS PDF {len(pdf.pages)} pages, JPEG ZIP and PowerPoint contain byte-identical preview images; all images 2880x1620')
