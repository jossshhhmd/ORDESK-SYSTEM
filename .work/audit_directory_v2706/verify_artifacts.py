from pathlib import Path
from zipfile import ZipFile
import io,json,re
from PIL import Image,ImageChops,ImageStat
from pypdf import PdfReader
from openpyxl import load_workbook
p=Path(__file__).resolve().parents[2]/'output/playwright/audit-directory-v2706'
pdf=PdfReader(p/'Audit_Directory.pdf')
assert len(pdf.pages)==9
assert all(abs(float(page.mediabox.width)/float(page.mediabox.height)-16/9)<0.001 for page in pdf.pages)
with ZipFile(p/'Audit_Directory_PNG.zip') as z:
    assert z.testzip() is None
    names=sorted(z.namelist(),key=lambda n:int(re.search(r'(\d+)\.png$',n).group(1)))
    assert len(names)==len(pdf.pages)
    dimensions=[];pixel_errors=[]
    for page,name in zip(pdf.pages,names):
        png=Image.open(io.BytesIO(z.read(name))).convert('RGB')
        embedded=Image.open(io.BytesIO(page.images[0].data)).convert('RGB')
        assert png.size==embedded.size
        # Existing PDF output embeds JPEG at .92; PNG is lossless. Compare layout with a compression tolerance.
        error=max(ImageStat.Stat(ImageChops.difference(png,embedded)).mean)
        assert error<4.0,('PDF/PNG layout differs beyond JPEG tolerance',error)
        pixel_errors.append(error)
        assert abs(png.width/png.height-16/9)<.001
        dimensions.append(png.size)
wb=load_workbook(p/'Audit_Directory.xlsx',data_only=True)
assert wb.sheetnames==['Summary','Manpower Summary','Employee Status Report','Employment Duration']
stats=[]
for sheet in wb:
    text=' '.join(str(c.value) for row in sheet for c in row if c.value is not None)
    assert 'PHP' not in text and '₱' not in text
    stats.append({'sheet':sheet.title,'rows':sheet.max_row,'columns':sheet.max_column})
status=next(s for s in wb if 'Employee Status' in s.title)
content=' '.join(str(c.value) for row in status for c in row if c.value is not None)
assert 'January 2026' in content and 'December 2026' in content and 'Total documented events' in content
assert any('%' in c.number_format for row in status for c in row),'percentage styles missing'
out={'status':'PASS','pdf_pages':len(pdf.pages),'pdf_aspect':'16:9','png_pages':len(dimensions),'pdf_jpeg_png_layout_mean_pixel_error':pixel_errors,'png_dimensions':dimensions,'excel':stats}
Path(__file__).with_name('artifacts.json').write_text(json.dumps(out,indent=2),encoding='utf-8')
print(json.dumps(out))
