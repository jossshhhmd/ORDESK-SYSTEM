from pathlib import Path
import urllib.request,urllib.parse,urllib.error,http.cookiejar,json,re,html,csv,io,subprocess,zipfile
W=Path(__file__).parent;BASE='http://127.0.0.1:8894'
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(c,path,data=None,headers=None):
 req=urllib.request.Request(BASE+path,data=urllib.parse.urlencode(data,doseq=True).encode() if isinstance(data,dict) else data,headers=headers or {})
 try:
  with c.open(req,timeout=30)as r:out=(r.status,r.geturl(),r.read().decode('utf-8-sig','replace'))
 except urllib.error.HTTPError as e:out=(e.code,e.geturl(),e.read().decode('utf-8-sig','replace'))
 assert not re.search(r'(Fatal error|Warning:|Notice:|Deprecated:)',out[2]),out[2][:1500]
 return out
def session(uid,acting=False,c=None):
 c=c or client();r=request(c,'/__session?id='+str(uid)+('&acting=1'if acting else''));return c,json.loads(r[2])['csrf']
def state():return json.loads(request(client(),'/__inspect')[2])
def rec(code):return next(r for r in state()['employees']if r['employee_code']==code)
def query(**kw):return '/audit_directory.php?'+urllib.parse.urlencode(kw)
def listurl(**kw):return query(view='list',filters=1,q='',position='',hired_from='',hired_to='',**kw)
def table_codes(s):
 m=re.search(r'<table class="directory-table">(.*?)</table>',s,re.S)
 return re.findall(r'<tr>\s*<td><strong>(.*?)</strong>',m[1])if m else[]
def inputvalue(s,name):
 m=re.search(r'<input\b[^>]*name="'+name+r'"[^>]*value="([^"]*)"',s);assert m,name;return html.unescape(m[1])
def context(r):return urllib.parse.parse_qs(urllib.parse.urlparse(r[1]).query,keep_blank_values=True)
def edit(c,code,ctx):
 r=request(c,query(view='form',id=rec(code)['id'],return_context=ctx));assert r[0]==200;return r
def post(c,csrf,code,ctx,**kw):
 d=rec(code).copy();d.update(kw);d.update(action='save_entry',csrf_token=csrf,return_context=ctx);return request(c,'/audit_directory.php',d)
import os
phase=int(os.environ.get('VERIFY_PHASE','1'))
results=json.loads((W/'verification.json').read_text())['scenarios']if phase>1 else[]
c,csrf=session(9001)
if phase<=1:
 f=dict(view='list',filters=1,q='BOUND',position='Audit Specialist',status='ACTIVE',hired_from='2020-01-01',hired_to='2020-01-31')
 r=request(c,query(**f));assert table_codes(r[2])==['BOUND-A','BOUND-B'],table_codes(r[2]);assert '2 matching employees'in r[2]
 f.update(q='Boundary Beta',hired_from='2020-01-31');r=request(c,query(**f));assert table_codes(r[2])==['BOUND-B']
 export=dict(f,view='export');rows=list(csv.DictReader(io.StringIO(request(c,query(**export))[2])));assert [r['Employee Code']for r in rows]==['BOUND-B']
 request(c,'/audit_team.php');r=request(c,'/audit_directory.php?view=list');assert inputvalue(r[2],'q')=='Boundary Beta'and table_codes(r[2])==['BOUND-B']
 r=request(c,query(**dict(f,hired_from='2020-02-01',hired_to='2020-01-01')));assert 'must be on or before'in r[2]and not table_codes(r[2]);assert inputvalue(request(c,'/audit_directory.php?view=list')[2],'q')=='Boundary Beta'
 r=request(c,query(**dict(f,hired_from='2020-02-30')));assert 'Date Hired From is invalid'in r[2]
 r=request(c,listurl(status='RESIGN'));assert set(table_codes(r[2]))=={'RESIGNED','SAME-DAY'}
 c2,csrf2=session(9002);r=request(c2,'/audit_directory.php?view=list');assert 'RESIGNED'not in table_codes(r[2])
 c,csrf=session(9002,True,c);r=request(c,'/audit_directory.php?view=list');assert 'RESIGNED'not in table_codes(r[2]);request(c,listurl(status='TRANSFER'))
 c,csrf=session(9001,True,c);r=request(c,'/audit_directory.php?view=list');assert set(table_codes(r[2]))=={'RESIGNED','SAME-DAY'},table_codes(r[2])
 r=request(c,'/audit_directory.php?view=list&status=AWOL');assert table_codes(r[2])==['AWOL']
 r=request(c,'/audit_directory.php?view=list&reset_filters=1');assert inputvalue(r[2],'q')==''and 'MISSING'in table_codes(r[2])
 c,csrf=session(9001,False,c);r=request(c,'/audit_directory.php?view=list');assert 'RESIGNED'not in table_codes(r[2])
 f=dict(view='list',filters=1,q='',position='Audit Clerk (External)',status='ACTIVE',hired_from='',hired_to='',page=2)
 r=request(c,query(**f));assert len(table_codes(r[2]))==2 and 'Page 2 of 2'in r[2]
 rows=list(csv.DictReader(io.StringIO(request(c,query(**dict(f,view='export')))[2])));assert len(rows)==52
 for uid in [9003,9005]:
  denied,dc=session(uid);assert request(denied,'/audit_directory.php?view=list')[0]==403;assert request(denied,'/audit_directory.php',dict(action='set_status',csrf_token=dc,id=1,status='RESIGN'))[0]==403
 results.append(dict(scenario=1,result='PASS',checks='Inclusive boundaries, code/name and Position/status combinations, missing hire dates, invalid/reversed dates, filtered full CSV, paging, navigation, reset and effective-user/actor isolation; direct GET/POST permissions'))
 
 (W/'verification.json').write_text(json.dumps({'scenarios':results},indent=2),encoding='utf-8')
if phase<=2:
 f=dict(view='list',filters=1,q='',position='Audit Clerk (External)',status='ACTIVE',hired_from='',hired_to='',page=2)
 ctx=urllib.parse.urlencode(f);pcode=table_codes(request(c,query(**f))[2])[0]
 e=edit(c,pcode,ctx);assert urllib.parse.parse_qs(inputvalue(e[2],'return_context'),keep_blank_values=True)==urllib.parse.parse_qs(ctx,keep_blank_values=True)
 r=post(c,csrf,pcode,ctx,full_name=rec(pcode)['full_name']+' edited',employee_code='FORGED');assert context(r)['page']==['2']and context(r)['q']==[''];assert rec(pcode)['employee_code']==pcode
 f=dict(view='list',filters=1,q='',position='Audit Specialist',status='ACTIVE',hired_from='2020-01-01',hired_to='2020-01-31',page=1);ctx=urllib.parse.urlencode(f);request(c,query(**f));edit(c,'EDIT',ctx)
 r=post(c,csrf,'EDIT',ctx,position='Audit Clerk (External)');assert context(r)['q']==['']and context(r)['position']==['Audit Specialist'];assert 'no longer matches'in r[2]and 'EDIT'not in table_codes(r[2]);assert len(table_codes(r[2]))==3
 bad=post(c,csrf,'EDIT',ctx,full_name='',status='TRANSFER',transfer_date='2099-01-01',position='Audit Clerk (Internal)',status_remarks='Preserved draft')
 assert context(bad)['view']==['form']and 'No name'in bad[2];assert inputvalue(bad[2],'full_name')==''and inputvalue(bad[2],'transfer_date')=='2099-01-01'and inputvalue(bad[2],'status_remarks')=='Preserved draft';assert rec('EDIT')['status']=='ACTIVE'
 r=post(c,csrf,'EDIT',ctx,status='TRANSFER',transfer_date='2099-01-01');assert 'Transfer Date cannot be in the future'in r[2]and context(r)['view']==['form']
 old,oldcsrf=session(9004)
 r=post(c,csrf,'LINK',ctx,status='RESIGN',resignation_date='2024-03-01');assert context(r)['q']==['']and 'no longer matches'in r[2]
 st=state();assert next(u for u in st['users']if u['id']==9004)['status']=='INACTIVE';assert st['links'][0]['access_epoch']==6
 assert 'login.php'in request(old,'/profile.php')[1]
 r=request(c,'/audit_directory.php',dict(action='set_status',id=rec('LINK')['id'],status='ACTIVE',return_context=ctx,csrf_token=csrf));assert rec('LINK')['resignation_date']=='2024-03-01';assert next(u for u in state()['users']if u['id']==9004)['status']=='INACTIVE'
 request(c,'/audit_team.php',dict(action='set_status',user_id=9004,status='ACTIVE',csrf_token=csrf));assert next(u for u in state()['users']if u['id']==9004)['status']=='ACTIVE'
 r=post(c,csrf,'EDIT','https://evil.invalid/path?view=list',position='Audit Specialist');assert urllib.parse.urlparse(r[1]).netloc=='127.0.0.1:8894'and context(r)['q']==['']
 clamp=dict(f,position='Audit Specialist',q='DOES-NOT-EXIST',page=99999);r=request(c,query(**clamp));assert not table_codes(r[2])and '0 matching employees'in r[2]
 results.append(dict(scenario=2,result='PASS',checks='Actual form/save and success redirects preserve empty/original search, Position/date/status and valid page; leaving-filter message, immutable code, failed form drafts, future-event validation, safe return rejection, non-ACTIVE disable/revocation and explicit account reactivation'))
 
 (W/'verification.json').write_text(json.dumps({'scenarios':results},indent=2),encoding='utf-8')
if phase<=3:
 if not (W/'duration_verification.json').exists():subprocess.run(['php',str(W/'durations.php')],check=True)
 book=W/'synthetic.xlsx'
 headers=['EMPLOYEE CODE','NAME','STATUS','DATE HIRED','TRANSFER DATE','POSITION']
 data=[headers,['TRANSFERRED','Transferred Synthetic','TRANSFER','2020-01-31','',''],['IMPORT-TRANSFER','Synthetic Imported Transfer','TRANSFER','2020-02-29','2024-02-29','Audit Specialist']]
 from xml.sax.saxutils import escape
 sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'+''.join('<row r="'+str(i)+'">'+''.join('<c r="'+chr(65+j)+str(i)+'" t="inlineStr"><is><t>'+escape(v)+'</t></is></c>'for j,v in enumerate(row))+'</row>'for i,row in enumerate(data,1))+'</sheetData></worksheet>'
 with zipfile.ZipFile(book,'w')as z:
  z.writestr('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>')
  z.writestr('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="PERSONAL INFORMATION" sheetId="1" r:id="rId1"/></sheets></workbook>')
  z.writestr('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"/></Relationships>');z.writestr('xl/worksheets/sheet1.xml',sheet)
 boundary='----ordeskSynthetic2694';parts=[]
 for k,v in dict(action='preview_import',csrf_token=csrf).items():parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
 parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="import_file"; filename="synthetic.xlsx"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n'.encode()+book.read_bytes()+b'\r\n');parts.append(f'--{boundary}--\r\n'.encode())
 before=len(state()['employees']);r=request(c,'/audit_directory.php',b''.join(parts),{'Content-Type':'multipart/form-data; boundary='+boundary});assert context(r)['view']==['import']and 'Confirm Import'in r[2],r[2][:2000];assert len(state()['employees'])==before
 token=inputvalue(r[2],'token');request(c,'/audit_directory.php',dict(action='confirm_import',csrf_token=csrf,token=token));assert len(state()['employees'])==before+1;assert rec('TRANSFERRED')['transfer_date']=='2020-02-29';assert rec('IMPORT-TRANSFER')['transfer_date']=='2024-02-29'
 f=dict(view='list',filters=1,status='TRANSFER',q='',position='',hired_from='',hired_to='');r=request(c,query(**f));assert 'Service Before Transfer'in r[2]and 'Days Since Transfer'in r[2]and 'Not available'in r[2]
 rows=list(csv.DictReader(io.StringIO(request(c,query(**dict(f,view='export')))[2])));assert len(rows)==3;assert next(row for row in rows if row['Employee Code']=='TRANSFERRED')['Transfer Date']=='2020-02-29';assert next(row for row in rows if row['Employee Code']=='LEGACY-TRANSFER')['Service Before Transfer']=='Not available'
 r=request(c,'/audit_directory.php');assert r[0]==200 and r[2].count('data-report-section-id=')==4
 (W/'dashboard.html').write_text(r[2],encoding='utf-8');(W/'list.html').write_text(request(c,query(**f))[2],encoding='utf-8');(W/'form.html').write_text(edit(c,'TRANSFERRED',urllib.parse.urlencode(f))[2],encoding='utf-8')
 manifest=html.unescape(re.search(r'data-report-manifest="([^"]+)"',r[2])[1]);reportctx=json.loads(html.unescape(re.search(r'data-report-context="([^"]+)"',r[2])[1]));auth=request(c,'/dashboard_report_authorize.php',dict(csrf_token=csrf,manifest=manifest,module='audit_directory',workspace='overview',format='xlsx',**{'sections[]':[s['id']for s in reportctx['sections']]}));assert auth[0]==200,auth
 subprocess.run(['node',str(W/'dom_verify.cjs')],check=True)
 results.append(dict(scenario=3,result='PASS',checks='Calendar day and Y/M/D math including same-day/leap/month/year cases, invalid/missing events, typed average populations and included n, actual synthetic XLSX upload Preview/Confirm with blank transfer preservation; list/CSV/dashboard/shared collector and signed export authorization'))
 
 (W/'verification.json').write_text(json.dumps({'scenarios':results},indent=2),encoding='utf-8')
(W/'verification.json').write_text(json.dumps({'scenarios':results,'browser_visual':'UNAVAILABLE: cua reports no apps or browsers','export_visual_downloads':'NOT RUN: shared DOM collector/structured XLSX data and authorization only'},indent=2),encoding='utf-8');print(json.dumps(results,indent=2))
