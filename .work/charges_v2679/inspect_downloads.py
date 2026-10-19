from pathlib import Path
import json, zipfile,sys
import pypdfium2 as pdfium
from PIL import Image,ImageOps,ImageDraw
from pypdf import PdfReader
root=Path(sys.argv[1]) if len(sys.argv)>1 else Path(__file__).parent
pdf=root/'actual-pdf.pdf'
if pdf.exists():
    doc=pdfium.PdfDocument(str(pdf)); pages=[]
    for i,page in enumerate(doc):
        img=page.render(scale=1.5).to_pil().convert('RGB');img.save(root/f'pdf-render-{i+1}.png')
        img.thumbnail((640,360));tile=Image.new('RGB',(660,395),'#dddddd');tile.paste(img,((660-img.width)//2,25));ImageDraw.Draw(tile).text((12,8),f'PDF page {i+1}',fill='black');pages.append(tile)
    sheet=Image.new('RGB',(1320,395*((len(pages)+1)//2)),'white')
    for i,img in enumerate(pages):sheet.paste(img,((i%2)*660,(i//2)*395))
    sheet.save(root/'pdf-contact.png')
    for start in range(0,len(pages),6):
        batch=pages[start:start+6];contact=Image.new('RGB',(1320,395*((len(batch)+1)//2)),'white')
        for i,img in enumerate(batch):contact.paste(img,((i%2)*660,(i//2)*395))
        contact.save(root/f'pdf-contact-{start//6+1}.png')
    print(json.dumps({'pdfPages':len(doc),'mediaBoxes':[list(p.mediabox) for p in PdfReader(pdf).pages]},default=str))
for p in root.glob('actual-*.zip'):
    with zipfile.ZipFile(p) as z:
        print(p.name,len(z.infolist()),'entries',z.testzip())
        out=root/(p.stem+'-images');out.mkdir(exist_ok=True)
        for n in z.namelist():
            img=Image.open(z.open(n));img.load();img.save(out/Path(n).name)
for p in root.glob('actual-*.xlsx'):
    import openpyxl
    w=openpyxl.load_workbook(p,data_only=False);print(p.name,[(s.title,s.max_row,s.max_column) for s in w]);print('formulas',sum(c.data_type=='f' for s in w for row in s for c in row))
