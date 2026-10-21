from pathlib import Path
import urllib.request,urllib.parse,urllib.error,http.cookiejar,json,re,html,csv,io,subprocess,functools
W=Path(__file__).parent;BASE='http://127.0.0.1:8895'
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(c,path,data=None,headers=None):
 req=urllib.request.Request(BASE+path,data=urllib.parse.urlencode(data,doseq=True).encode()if isinstance(data,dict)else data,headers=headers or {})
 try:
  with c.open(req,timeout=30)as r:out=(r.status,r.geturl(),r.read().decode('utf-8-sig','replace'))
 except urllib.error.HTTPError as e:out=(e.code,e.geturl(),e.read().decode('utf-8-sig','replace'))
 assert not re.search(r'(Fatal error|Warning:|Notice:|Deprecated:)',out[2]),out[2][:1500]
 return out
def session(uid,acting=False,c=None):
 c=c or client();r=request(c,'/__session?id='+str(uid)+('&acting=1'if acting else''));assert r[0]==200;return c,json.loads(r[2])['csrf']
def state():return json.loads(request(client(),'/__inspect')[2])
def rec(code):return next(r for r in state()['employees']if r['employee_code']==code)
def query(**kw):return '/audit_directory.php?'+urllib.parse.urlencode(kw)
def listurl(**kw):return query(**dict(dict(view='list',filters=1,q='',position='',status='ALL',hired_from='',hired_to='',sort='code_asc'),**kw))
def dashurl(**kw):return query(**dict(dict(view='dashboard',dashboard_filters=1,position='',hired_from='',hired_to='',duration_metric='tenure',duration_sort='longest',detail_view='summary'),**kw))
def snapshots(s):return [json.loads(html.unescape(x))for x in re.findall(r'data-ordesk-table-snapshot="([^"]*)"',s)]
def codes(s):
 m=re.search(r'<table class="directory-table">(.*?)</table>',s,re.S)
 return re.findall(r'<td data-label="Employee Code"><strong>(.*?)</strong>',m[1])if m else[]
def csvrows(c,**kw):return list(csv.DictReader(io.StringIO(request(c,listurl(view='export',**kw))[2])))
def inputvalue(s,name):
 m=re.search(r'<input\b[^>]*name="'+name+r'"[^>]*value="([^"]*)"',s);assert m,name;return html.unescape(m[1])
def context(r):return urllib.parse.parse_qs(urllib.parse.urlparse(r[1]).query,keep_blank_values=True)
def post(c,csrf,code,ctx,**kw):
 d=rec(code).copy();d.update(kw);d.update(action='save_entry',csrf_token=csrf,return_context=ctx);return request(c,'/audit_directory.php',d)
def saved(uid,key):return next((json.loads(p['pref_value'])for p in state()['prefs']if p['user_id']==uid and p['pref_key']==key),None)
def savehtml(name,s): (W/name).write_text(s,encoding='utf-8')
results=[];c,csrf=session(9001)
# Group 1: dashboard controls, one scope, totals, links and effective-user isolation.
r=request(c,'/audit_directory.php');assert r[0]==200
allrows=state()['employees'];k=snapshots(r[2])[0]['rows'];assert len(k)==5
assert k[0]['employees']==len(allrows)==sum(x['employees']for x in k[1:])
for row in k[1:]:assert row['employees']==sum(x['status']==row['status']for x in allrows)
assert 'Scope and filters'not in r[2]and 'Open Directory filters'not in r[2]and 'AUDIT PERSONNEL</span>'not in r[2]
request(c,listurl(status='AWOL',q='AWOL',sort='name_desc'));r=request(c,'/audit_directory.php');assert snapshots(r[2])[0]['rows'][0]['employees']==len(allrows)
scope=dict(position='Audit Specialist',hired_from='2020-01-01',hired_to='2020-01-31');r=request(c,dashurl(**scope))
expected=[x for x in allrows if x['position']=='Audit Specialist'and x['date_hired']and '2020-01-01'<=x['date_hired']<='2020-01-31']
assert snapshots(r[2])[0]['rows'][0]['employees']==len(expected)
pos=json.loads(html.unescape(re.search(r'data-personnel-snapshot="([^"]*)"',r[2])[1]));assert sum(x['employees']for x in pos['rows'])==sum(x['status']=='ACTIVE'for x in expected)
links=re.findall(r'class="ordesk-kpi-card[^\"]*" href="([^"]*)"',r[2]);assert len(links)==5
for link,entry in zip(links,snapshots(r[2])[0]['rows']):
 link=html.unescape(link);p=urllib.parse.parse_qs(urllib.parse.urlparse(link).query,keep_blank_values=True)
 assert p['status']==[entry['status']]and p['position']==[scope['position']]and p['hired_from']==[scope['hired_from']]and p['q']==['']and p['sort']==['code_asc']
 request(c,'/'+link);actual=csvrows(c,**{k:p[k][0]for k in ['status','position','hired_from','hired_to','q','sort']});assert len(actual)==entry['employees']
assert snapshots(request(c,'/audit_directory.php')[2])[0]['rows'][0]['employees']==len(expected)
pref=saved(9001,'ordesk.audit_directory.dashboard.v1');bad=request(c,dashurl(hired_from='2021-01-01',hired_to='2020-01-01'));assert 'must be on or before'in bad[2]and re.search(r'data-open-report[^>]*disabled',bad[2]);assert saved(9001,'ordesk.audit_directory.dashboard.v1')==pref
request(c,dashurl(position='__unassigned__',ordesk_ro=1));assert saved(9001,'ordesk.audit_directory.dashboard.v1')==pref
c2,csrf2=session(9002,True);r2=request(c2,'/audit_directory.php');assert snapshots(r2[2])[0]['rows'][0]['employees']==len(allrows)
request(c2,dashurl(position='__unassigned__'));assert saved(9002,'ordesk.audit_directory.dashboard.v1')['position']=='__unassigned__';assert saved(9001,'ordesk.audit_directory.dashboard.v1')==pref
request(c,'/audit_directory.php?reset_dashboard=1');assert saved(9001,'ordesk.audit_directory.dashboard.v1')['position']==''
r=request(c,dashurl(hired_from='2099-01-01'));assert all(x['employees']==0 for x in snapshots(r[2])[0]['rows']);assert 'No active employees match'in r[2];savehtml('zero.html',r[2])
for uid in [9003,9005]:
 denied,token=session(uid);assert request(denied,'/audit_directory.php?view=list')[0]==403;assert request(denied,'/audit_directory.php',dict(action='set_status',csrf_token=token,id=1,status='RESIGN'))[0]==403
results.append({'group':1,'result':'PASS','checks':'Dashboard independent scope; inclusive boundaries/null dates; five counts and total=sum; ACTIVE Position data; complete KPI drill-down; zero/reset/invalid ranges/read-only; TC/Manager/acting preference isolation; denied direct GET/POST.'})
(W/'verification.json').write_text(json.dumps(results,indent=2))
# Group 2: allowlisted numeric/string sorting before pagination and exact save context/details.
allcodes=[x['employee_code']for x in allrows]
def codekey(code):return (0,len(code.lstrip('0')),code.lstrip('0'),code)if code.isdigit()else(1,0,'',code)
expected=sorted(allcodes,key=codekey)
assert [x['Employee Code']for x in csvrows(c)]==expected
descending=sorted([x for x in allcodes if x.isdigit()],key=codekey,reverse=True)+sorted([x for x in allcodes if not x.isdigit()],reverse=True)
assert [x['Employee Code']for x in csvrows(c,sort='code_desc')]==descending
for sort,reverse in [('name_asc',False),('name_desc',True)]:
 out=csvrows(c,sort=sort);assert [x['Name']for x in out]==sorted([x['full_name']for x in allrows],key=str.casefold,reverse=reverse)
p1=request(c,listurl(sort='code_asc'));p2=request(c,listurl(sort='code_asc',page=2));assert codes(p1[2])+codes(p2[2])==expected
assert codes(request(c,listurl(sort='code_desc',page=2))[2])==descending[50:]
request(c,listurl(q='Pagination',status='ACTIVE',position='Audit Clerk (External)',sort='code_desc'));restored=request(c,'/audit_directory.php?view=list');assert inputvalue(restored[2],'q')=='Pagination'and 'value="code_desc" selected'in restored[2]
assert 'Choose a valid Sort By option'in request(c,listurl(sort='id; DROP TABLE users'))[2]
r=request(c,'/audit_directory.php?view=list&reset_filters=1');assert inputvalue(r[2],'q')==''and 'value="code_asc" selected'in r[2]and 'value="ACTIVE" selected'in r[2]
f=dict(view='list',filters=1,q='Pagination',position='Audit Clerk (External)',status='ACTIVE',hired_from='2021-01-01',hired_to='2021-12-31',sort='code_desc',page=2);ctx=urllib.parse.urlencode(f)
r=request(c,query(**f));code=codes(r[2])[0];edited=post(c,csrf,code,ctx,full_name=rec(code)['full_name']+' edited',employee_code='FORGED')
assert context(edited)['sort']==['code_desc']and context(edited)['page']==['2']and context(edited)['q']==['Pagination']and rec(code)['employee_code']==code
r=post(c,csrf,code,ctx,position='Audit Specialist');assert 'no longer matches the current filters'in r[2]and context(r)['position']==['Audit Clerk (External)']and context(r)['q']==['Pagination']
f.update(q='BOUND',position='Audit Specialist',hired_from='',hired_to='',page=900);r=request(c,query(**f));assert context(r)['page']==['1']and 'Page 1 of 1'in r[2]
ctx=urllib.parse.urlencode(dict(view='list',filters=1,q='',position='',status='ALL',hired_from='',hired_to='',sort='name_desc',page=1))
details=request(c,query(view='details',id=rec('0002')['id'],return_context=ctx));assert all(x in details[2]for x in ['Permanent Address Complete','Long Address','long.synthetic.personnel.email@example.invalid','company.synthetic@example.invalid','Birth Date','Mobile Number','Resignation Date','Transfer Date','Back to Directory']);savehtml('details.html',details[2])
r=request(c,listurl());assert re.search(r'<th>Employee Code</th><th>Employee</th><th>Position</th><th>Date Hired</th><th>Status</th><th>Tenure</th><th>Actions</th>',r[2]);assert 'data-label="Actions"'in r[2]and 'confirm(this.dataset.confirm)'in r[2];savehtml('list.html',r[2])
old,oldcsrf=session(9004);post(c,csrf,'LINK',ctx,status='RESIGN',resignation_date='2024-03-01');assert next(x for x in state()['users']if x['id']==9004)['status']=='INACTIVE';assert 'login.php'in request(old,'/profile.php')[1]
request(c,'/audit_directory.php',dict(action='set_status',id=rec('LINK')['id'],status='ACTIVE',return_context=ctx,csrf_token=csrf));assert next(x for x in state()['users']if x['id']==9004)['status']=='INACTIVE'
request(c,'/audit_team.php',dict(action='set_status',user_id=9004,status='ACTIVE',csrf_token=csrf));assert next(x for x in state()['users']if x['id']==9004)['status']=='ACTIVE'
results.append({'group':2,'result':'PASS','checks':'Four server sorts; numeric length/value including leading zeros and huge/non-numeric codes; complete CSV vs paginated order; saved filters/reset and invalid sort; Edit Save original context/immutable code/out-of-filter/page clamp; complete details; consequential confirmations; status revocation/explicit reactivation.'})
(W/'verification.json').write_text(json.dumps(results,indent=2))
# Group 3: populations, exclusions, exact detail view and shared report/structured workbook contract.
for metric,population in [('tenure','ACTIVE'),('service','RESIGN'),('since_resignation','RESIGN'),('before_transfer','TRANSFER'),('since_transfer','TRANSFER')]:
 r=request(c,dashurl(duration_metric=metric,detail_view='all',duration_sort='code'));snap=snapshots(r[2])[-1];summary=snap['rows'][0];details=snap['rows'][1:]
 assert len(details)==sum(x['status']==population for x in state()['employees'])
 assert summary['included']==sum(x['elapsed_days']is not None for x in details)and summary['excluded']==sum(x['elapsed_days']is None for x in details)
 known=[x['elapsed_days']for x in details if x['elapsed_days']is not None];assert summary['average']==(round(sum(known)/len(known),1)if known else None)
 for view,available in [('included',True),('excluded',False)]:
  selected=snapshots(request(c,dashurl(duration_metric=metric,detail_view=view))[2])[-1]['rows'][1:];assert all((x['elapsed_days']is not None)==available for x in selected)
 assert all(x['duration']=='Not available'and x['reason']!='Included'for x in details if x['elapsed_days']is None)
 for sort in ['longest','shortest']:
  rows=snapshots(request(c,dashurl(duration_metric=metric,detail_view='all',duration_sort=sort))[2])[-1]['rows'][1:];days=[x['elapsed_days']for x in rows if x['elapsed_days']is not None];assert days==sorted(days,reverse=sort=='longest')
r=request(c,dashurl(duration_metric='before_transfer',detail_view='all'));savehtml('duration.html',r[2]);assert 'Transfer Date is before Date Hired.'in r[2]and 'Missing Transfer Date.'in r[2]
r=request(c,dashurl(duration_metric='tenure',detail_view='all',duration_sort='name'));savehtml('dashboard.html',r[2])
root=re.search(r'data-report-context="([^"]*)" data-report-manifest="([^"]*)" data-report-csrf="([^"]*)"',r[2]);assert root;report=json.loads(html.unescape(root[1]));assert len(report['sections'])==3
for fmt in ['pdf','png','xlsx']:
 d=dict(module='audit_directory',workspace='overview',manifest=html.unescape(root[2]),csrf_token=html.unescape(root[3]),format=fmt);d['sections[]']=[x['id']for x in report['sections']];assert request(c,'/dashboard_report_authorize.php',d)[0]==200
result=subprocess.run(['php',str(W/'calculations.php')],capture_output=True,text=True);assert result.returncode==0,result.stdout+result.stderr
result=subprocess.run(['node',str(W/'dom_verify.cjs')],capture_output=True,text=True);assert result.returncode==0,result.stdout+result.stderr
results.append({'group':3,'result':'PASS','checks':'All five status-derived duration populations; exact included/excluded inspection; missing/reversed dates and zero-day/calendar boundaries; four detail sorts; actual HTML data and installed shared chart/table/report collector/workbook/selected scope/settings; signed PDF/PNG/XLSX authorization. DOM geometry is synthetic, not visual proof.'})
(W/'verification.json').write_text(json.dumps(results,indent=2));print(json.dumps(results,indent=2))
