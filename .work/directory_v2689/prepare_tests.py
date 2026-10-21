from pathlib import Path
import json
W=Path(__file__).parent;OLD=W.parent/'directory_v2688'
router=(OLD/'router.php').read_text().replace("putenv('ORDESK_DB_NAME=ordesk_v2688_test_20261021')","putenv('ORDESK_DB_NAME='.trim(file_get_contents(__DIR__.'/test_db.txt')))")
(W/'router.php').write_text(router)
v=(OLD/'verify.py').read_text().replace('127.0.0.1:8877','127.0.0.1:8879').replace('directory_v2688/verification.json','directory_v2689/verification.json').replace('Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.','No audit personnel yet. Add or import employees in Audit Directory.')
old=""" rows=[{'employee_code':'SYN-A002','full_name':'Synthetic Auditor Two','status':'ACTIVE','position':'Audit Staff','job_assignment':'Field Audit','status_remarks':'No login account'}]
 summary=json.loads(post(tc,'/__import',csrf,rows=json.dumps(rows))[2]);assert summary['new']==1"""
new=""" # Actual multipart preview/confirm with an isolated synthetic XLSX, never the reference personnel sheet.
 fixture=synthetic_workbook()
 boundary='----ordesk'+secrets.token_hex(12)
 parts=[]
 for key,value in {'csrf_token':csrf,'action':'preview_import'}.items():
  parts.append(('--'+boundary+'\\r\\nContent-Disposition: form-data; name="'+key+'"\\r\\n\\r\\n'+value+'\\r\\n').encode())
 parts.append(('--'+boundary+'\\r\\nContent-Disposition: form-data; name="import_file"; filename="synthetic_personnel.xlsx"\\r\\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\\r\\n\\r\\n').encode()+fixture+b'\\r\\n')
 parts.append(('--'+boundary+'--\\r\\n').encode())
 req=urllib.request.Request(BASE+'/audit_directory.php',data=b''.join(parts),headers={'Content-Type':'multipart/form-data; boundary='+boundary})
 with tc.open(req,timeout=30) as response:preview=response.read().decode()
 assert 'Confirm Import (1 to save)' in preview and 'Duplicate Employee Code in file' in preview and 'Job Assignment must belong' in preview,preview[-2200:]
 assert state(manager)['counts']['ACTIVE']==1
 token=re.search(r'name="token" value="([^\"]+)"',preview).group(1)
 r=post(tc,'/audit_directory.php',csrf,action='confirm_import',token=token)
 assert '1 added' in r[2],r[2][-1500:]
 # Capture synthetic HTML for DOM runtime checks; screenshots require an available browser.
 pathlib.Path('.work/directory_v2689/dashboard.html').write_text(request(tc,'/audit_directory.php')[2],encoding='utf-8')"""
assert old in v;v=v.replace(old,new)
helper='''
def synthetic_workbook():
 import io,zipfile,xml.sax.saxutils as xml
 heads=['EMPLOYEE CODE','NAME','STATUS','POSITION','JOB ASSIGNMENT','REMARKS']
 rows=[heads,['SYN-A002','Synthetic Auditor Two','ACTIVE','Audit Staff','Field Audit','No login account'],['SYN-A001','Synthetic Auditor One','ACTIVE','','',''],['SYN-DUP','Duplicate One','ACTIVE','','',''],['SYN-DUP','Duplicate Two','ACTIVE','','',''],['SYN-BAD','Bad Combination','ACTIVE','Audit Staff','Adjustment','']]
 sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
 for n,row in enumerate(rows,1):
  sheet+='<row r="'+str(n)+'">'+''.join('<c r="'+chr(65+c)+str(n)+'" t="inlineStr"><is><t>'+xml.escape(value)+'</t></is></c>' for c,value in enumerate(row))+'</row>'
 sheet+='</sheetData></worksheet>'
 data=io.BytesIO()
 with zipfile.ZipFile(data,'w')as z:
  z.writestr('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>')
  z.writestr('_rels/.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
  z.writestr('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="AUDIT DIRECTORY" sheetId="1" r:id="rId1"/></sheets></workbook>')
  z.writestr('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>')
  z.writestr('xl/worksheets/sheet1.xml',sheet)
 return data.getvalue()
'''
v=v.replace('results=[]',helper+'\nresults=[]')
(W/'verify.py').write_text(v,encoding='utf-8')
print('Prepared the same three focused scenarios, including actual synthetic XLSX preview/confirm')
