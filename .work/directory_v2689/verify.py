import urllib.request,urllib.parse,urllib.error,http.cookiejar,json,re,secrets,copy,pathlib
BASE='http://127.0.0.1:8879'
def client():
 j=http.cookiejar.CookieJar();return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(j))
def request(c,path,data=None,ajax=False):
 b=urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None
 r=urllib.request.Request(BASE+path,data=b,headers={'Accept':'application/json' if ajax else 'text/html','X-Requested-With':'XMLHttpRequest' if ajax else ''})
 try:
  with c.open(r,timeout=30) as f:out=(f.status,f.geturl(),f.read().decode('utf-8','replace'))
 except urllib.error.HTTPError as e:out=(e.code,e.geturl(),e.read().decode('utf-8','replace'))
 assert 'Fatal error' not in out[2] and 'Warning:' not in out[2],out[2][:1500]
 return out
def session(id,acting=False):
 c=client();r=request(c,'/__session?id='+str(id)+('&acting=1' if acting else ''));return c,json.loads(r[2])['csrf']
def state(c):return json.loads(request(c,'/__inspect')[2])
def post(c,path,csrf,**kw):return request(c,path,dict(csrf_token=csrf,**kw))
def code_id(st,code):return next(e['id'] for e in st['employees'] if e['employee_code']==code)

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

results=[]
tc,csrf=session(9001);manager,mcsrf=session(9002)
initial=state(manager);history=initial['history']
# Scenario 1: Directory -> explicit account -> profile/manpower/calendar; synthetic import rows.
try:
 r=post(tc,'/audit_directory.php',csrf,action='save_entry',employee_code='SYN-A001',full_name='Synthetic Auditor One',status='ACTIVE',position='Audit Specialist',job_assignment='Inventory',status_remarks='Keep this note')
 assert 'Added SYN-A001' in r[2],r[2][-1000:]
 # Actual multipart preview/confirm with an isolated synthetic XLSX, never the reference personnel sheet.
 fixture=synthetic_workbook()
 boundary='----ordesk'+secrets.token_hex(12)
 parts=[]
 for key,value in {'csrf_token':csrf,'action':'preview_import'}.items():
  parts.append(('--'+boundary+'\r\nContent-Disposition: form-data; name="'+key+'"\r\n\r\n'+value+'\r\n').encode())
 parts.append(('--'+boundary+'\r\nContent-Disposition: form-data; name="import_file"; filename="synthetic_personnel.xlsx"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n').encode()+fixture+b'\r\n')
 parts.append(('--'+boundary+'--\r\n').encode())
 req=urllib.request.Request(BASE+'/audit_directory.php',data=b''.join(parts),headers={'Content-Type':'multipart/form-data; boundary='+boundary})
 with tc.open(req,timeout=30) as response:preview=response.read().decode()
 assert 'Confirm Import (1 to save)' in preview and 'Duplicate Employee Code in file' in preview and 'Job Assignment must belong' in preview,preview[-2200:]
 assert state(manager)['counts']['ACTIVE']==1
 token=re.search(r'name="token" value="([^"]+)"',preview).group(1)
 r=post(tc,'/audit_directory.php',csrf,action='confirm_import',token=token)
 assert '1 added' in r[2],r[2][-1500:]
 # Capture synthetic HTML for DOM runtime checks; screenshots require an available browser.
 pathlib.Path('.work/directory_v2689/dashboard.html').write_text(request(tc,'/audit_directory.php')[2],encoding='utf-8')
 st=state(manager);assert st['counts']['ACTIVE']==2 and len(st['users'])==6
 eid=code_id(st,'SYN-A001');password='Synthetic-'+secrets.token_urlsafe(16)+'!7'
 r=post(tc,'/audit_team.php',csrf,action='add_staff',employee_code='SYN-A001',email='newstaff@example.invalid',password=password,password_confirm=password)
 assert 'Staff account created and linked' in r[2],r[2][-1200:]
 st=state(manager);uid=next(u['id'] for u in st['users'] if u['employee_code']=='SYN-A001');assert len(st['users'])==7
 # Explicit linking of a pre-existing Staff/AUDIT account, using the second employee's code.
 r=post(manager,'/audit_team.php',mcsrf,action='link_account',employee_code='SYN-A002',user_id=9006);assert 'Account linked by Employee Code' in r[2]
 assert state(manager)['counts']['ACTIVE']==2
 r=post(tc,'/audit_team.php',csrf,action='add_staff',employee_code='SYN-A001',email='duplicate@example.invalid',password=password,password_confirm=password);assert len(state(manager)['users'])==7
 person,pcsrf=session(uid);r=request(person,'/profile.php');assert r[0]==200
 jobs=json.loads(pathlib.Path('config/audit_job_descriptions.json').read_text(encoding='utf-8'))['assignments']['inventory']
 import html
 for text in [jobs['position'],jobs['reports_to'],jobs['section'],*jobs['primary_functions'],*[d['duty'] for d in jobs['duties']]]:assert html.escape(text,quote=True).replace('&#x27;','&#039;') in r[2],text
 r=request(tc,'/audit_directory.php');assert 'Manpower Dashboard' in r[2] and '"total":2' in r[2]
 # A current ID assignment never maps the matching historical name automatically.
 r=post(tc,'/audit_calendar.php',csrf,action='save_entry',entry_id=0,year=2026,branch_code='SYN-NEW',company='TEST',area='TEST',month_no=10,inventory_type='REGULAR',inventory_date='2026-10-21',replace_physical='1',physical_ids=str(eid),replace_reporting='1',reporting_ids='')
 assert 'Schedule added' in r[2],r[2][-1000:]
 r=request(tc,'/audit_calendar.php?year=2026');match=re.search(r'id="acalCalData"[^>]*>(.*?)</script>',r[2],re.S);assert match
 cal=json.loads(match.group(1));assert len(cal['pool'])==2 and str(eid) in cal['pool'];assert all('Legacy' not in str(x) for x in cal['pool'])
 assert any(str(eid) in x['aids'] for x in cal['rows'])
 # Preview-compatible merging preserves blank optional cells, and invalid/mismatched assignments are classified.
 summary=json.loads(post(tc,'/__import',csrf,rows=json.dumps([{'employee_code':'SYN-A001','full_name':'Synthetic Auditor One','status':'ACTIVE','position':'','job_assignment':'','status_remarks':''},{'employee_code':'SYN-BAD','full_name':'Bad fixture','status':'ACTIVE','position':'Audit Staff','job_assignment':'Adjustment'}]))[2]);assert summary['same']==1 and summary['error']==1
 st=state(manager);assert next(e for e in st['employees'] if e['id']==eid)['status_remarks']=='Keep this note'
 results.append({'scenario':1,'result':'PASS','evidence':'Synthetic add/import merge; no automatic accounts; explicit create + link; duplicate prevention; all Inventory JD source rows; manpower; stable Calendar selection.'})
except Exception as e:
 results.append({'scenario':1,'result':'FAIL','error':str(e)});pathlib.Path('.work/directory_v2689/verification.json').write_text(json.dumps(results,indent=2));raise
# Scenario 2: all three non-active statuses revoke current/held sessions; ACTIVE needs explicit reactivation.
try:
 for employment in ['RESIGN','AWOL','TRANSFER']:
  p1,_=session(uid);held,_=session(uid)
  if employment=='AWOL':
   summary=json.loads(post(tc,'/__import',csrf,rows=json.dumps([{'employee_code':'SYN-A001','full_name':'Synthetic Auditor One','status':employment}]))[2]);assert summary['update']==1
  else:post(tc,'/audit_directory.php',csrf,action='set_status',id=eid,status=employment)
  st=state(manager);assert next(u for u in st['users'] if u['id']==uid)['status']=='INACTIVE'
  r=request(p1,'/profile.php');assert '/login.php' in r[1]
  fresh,_=session(uid);r=request(fresh,'/dashboard_prefs.php',{'csrf_token':'invalid'},ajax=True);assert r[0]==401
  # Actual password login is denied as well (synthetic account, no real credentials).
  anonymous=client();r=request(anonymous,'/login.php');token=re.search(r'name="csrf_token"[^>]*value="([^"]+)"',r[2]);assert token
  r=post(anonymous,'/login.php',token.group(1),email='newstaff@example.invalid',password=password);assert '/login.php' in r[1]
  r=post(tc,'/audit_team.php',csrf,action='set_status',user_id=uid,status='ACTIVE');assert 'Reactivate requires' in r[2]
  post(tc,'/audit_directory.php',csrf,action='set_status',id=eid,status='ACTIVE');assert next(u for u in state(manager)['users'] if u['id']==uid)['status']=='INACTIVE'
  r=post(manager,'/audit_team.php',mcsrf,action='set_status',user_id=uid,status='ACTIVE');assert 'Account status saved' in r[2]
  # Epoch prevents an old session from returning even if it never requested a page while disabled.
  assert '/login.php' in request(held,'/profile.php')[1]
  active,_=session(uid);assert request(active,'/profile.php')[0]==200
 results.append({'scenario':2,'result':'PASS','evidence':'RESIGN/AWOL/TRANSFER; import status disabling; login denial; direct/AJAX revocation; held-session epoch; ACTIVE keeps account disabled; explicit Audit Manager reactivation.'})
except Exception as e:
 results.append({'scenario':2,'result':'FAIL','error':str(e)});pathlib.Path('.work/directory_v2689/verification.json').write_text(json.dumps(results,indent=2));raise
# Scenario 3: roster cleanup + unchanged history, authorized and blocked effective roles.
try:
 assert state(manager)['history']==history
 r=request(tc,'/audit_calendar.php?year=2026');cal=json.loads(re.search(r'id="acalCalData"[^>]*>(.*?)</script>',r[2],re.S).group(1));old=next(x for x in cal['rows'] if x['id']==7001);assert old['p']=='Legacy Auditor' and old['aids']==[]
 for who,allowed,acting in [(9001,True,False),(9002,True,False),(9004,False,False),(9003,False,False),(9005,False,False),(9001,True,True),(9002,True,True),(9004,False,True)]:
  c,t=session(who,acting)
  for path in ['/audit_directory.php','/audit_team.php']:
   assert request(c,path)[0]==(200 if allowed else 403),(who,path)
   if not allowed:
    assert request(c,path,{'csrf_token':t,'action':'save_entry'},ajax=True)[0]==403
 # Returning a roster employee to a non-active state removes it from pool but preserves historical entries.
 post(tc,'/audit_directory.php',csrf,action='set_status',id=eid,status='TRANSFER')
 r=request(tc,'/audit_calendar.php?year=2026');cal=json.loads(re.search(r'id="acalCalData"[^>]*>(.*?)</script>',r[2],re.S).group(1));assert str(eid) not in cal['pool']
 # Forging a non-active ID is blocked; the historical record is untouched.
 r=post(tc,'/audit_calendar.php',csrf,action='save_entry',entry_id=7001,year=2026,branch_code='SYNTHETIC',month_no=1,inventory_type='REGULAR',replace_physical='1',physical_ids=str(eid),replace_reporting='0');assert state(manager)['history']==history
 # Clearing the final ACTIVE roster membership empties chips without deleting employee/history rows.
 eid2=code_id(state(manager),'SYN-A002');post(tc,'/audit_directory.php',csrf,action='set_status',id=eid2,status='AWOL')
 r=request(tc,'/audit_calendar.php?year=2026');assert 'No audit personnel yet. Add or import employees in Audit Directory.' in r[2];cal=json.loads(re.search(r'id="acalCalData"[^>]*>(.*?)</script>',r[2],re.S).group(1));assert cal['pool']==[]
 assert len(state(manager)['employees'])==2 and state(manager)['history']==history
 results.append({'scenario':3,'result':'PASS','evidence':'ID-only current roster; historical assignments untouched; inactive IDs refused; TC/Audit Manager allowed; HR Manager/Staff/direct Admin blocked GET/POST/AJAX; acting roles follow target; empty state.'})
except Exception as e:
 results.append({'scenario':3,'result':'FAIL','error':str(e)});raise
finally:
 pathlib.Path('.work/directory_v2689/verification.json').write_text(json.dumps(results,indent=2))
print(json.dumps(results,indent=2))
