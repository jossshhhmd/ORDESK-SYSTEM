from pathlib import Path
import json, zipfile, xml.etree.ElementTree as ET, hashlib
p=Path(__file__).resolve().parent
ns={'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
checks=[]
for scenario in 'abc':
    expected=json.loads((p/f'table-{scenario}.json').read_text(encoding='utf-8'))
    with zipfile.ZipFile(p/f'actual-{scenario}-xlsx.xlsx') as z:
        assert z.testzip() is None
        xml=z.read('xl/worksheets/sheet2.xml')
        assert b'NaN' not in xml and b'Infinity' not in xml
        sheet=ET.fromstring(xml)
        rows=sheet.findall('.//s:sheetData/s:row',ns)
        parsed=[]
        for row in rows:
            cells=[]
            for cell in row.findall('s:c',ns):
                if cell.attrib.get('t')=='inlineStr': cells.append(''.join(cell.itertext()))
                else:
                    value=cell.find('s:v',ns)
                    cells.append(float(value.text) if value is not None else None)
            parsed.append(cells)
        # Workbook has report title/subtitle/filter header rows before its data table.
        start=next(i for i,row in enumerate(parsed) if row and row[0]=='Group')
        columns=parsed[start]
        for total in expected['columns'][1:]:
            ci=columns.index(total['label'])
            actual=parsed[start+1:start+5]
            assert len(actual)==4
            for got,want in zip(actual,expected['rows']):
                assert got[0]==want['label'],(scenario,got[0],want['label'])
                expected_value=want[total['key']]/100 if total.get('percentage') and want[total['key']] is not None else want[total['key']]
                assert (got[ci] is None and expected_value is None) or abs(got[ci]-expected_value)<1e-7,(scenario,total,got,want)
                if total.get('percentKey'):
                    pi=columns.index(total['label']+' %')
                    percent=want[total['percentKey']]
                    assert (got[pi] is None and percent is None) or abs(got[pi]-percent/100)<1e-7,(scenario,total,'share')
        checks.append({'scenario':scenario,'xlsx':'matching dashboard totals/footer/order; finite numbers','rows':4})

with zipfile.ZipFile(p/'actual-a-pptx.pptx') as z:
    media=[z.read(n) for n in z.namelist() if n.startswith('ppt/media/') and not n.endswith('/')]
    jpg=(p/'actual-a-jpg.jpg').read_bytes()
    assert jpg in media, 'PPTX slide image differs from cached JPG'
    checks.append({'pptx_jpg':'exact image-byte match','pptx_slides':len([n for n in z.namelist() if n.startswith('ppt/slides/slide') and n.endswith('.xml')])})
try:
    import fitz
    pdf=fitz.open(p/'actual-a-pdf.pdf')
    assert len(pdf)==1
    images=[pdf.extract_image(x[0])['image'] for x in pdf[0].get_images()]
    assert jpg in images, 'PDF image differs from JPG'
    checks.append({'pdf_jpg':'exact image-byte match','pdf_pages':len(pdf)})
except ImportError:
    assert jpg in (p/'actual-a-pdf.pdf').read_bytes()
    checks.append({'pdf_jpg':'exact embedded image-byte match; no separate PDF rasterization'})
(p/'artifact-verification.json').write_text(json.dumps(checks,indent=2))
print(json.dumps(checks,indent=2))
