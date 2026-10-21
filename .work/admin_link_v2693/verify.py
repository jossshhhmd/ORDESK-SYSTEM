import urllib.request,urllib.parse,urllib.error,http.cookiejar,json,re,pathlib,html,subprocess,time
W=pathlib.Path(__file__).parent
BASE='http://127.0.0.1:8893'
def request(c,path,data=None,ajax=False):
 req=urllib.request.Request(BASE+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers={'Accept':'application/json' if ajax else 'text/html','X-Requested-With':'XMLHttpRequest' if ajax else ''})
 try:
  with c.open(req,timeout=25)as r:out=(r.status,r.geturl(),r.read().decode('utf-8','replace'))
 except urllib.error.HTTPError as e:out=(e.code,e.geturl(),e.read().decode('utf-8','replace'))
 assert not re.search(r'(Fatal error|Warning:|Notice:)',out[2]),out[2][:1200]
 return out
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def session(uid,acting=False):
 c=client();r=request(c,'/__session?id='+str(uid)+('&acting=1' if acting else ''));assert r[0]==200,r;return c,json.loads(r[2])['csrf']
def state():return json.loads(request(client(),'/__inspect')[2])
def user(st,uid):return next(u for u in st['users']if u['id']==uid)
def review(c,csrf,uid,code):return request(c,'/users.php',dict(action='preview_audit_link',csrf_token=csrf,user_id=uid,employee_code=code))
def token(r):
 m=re.search(r'name="review_token" value="([^"]+)"',r[2]);assert m,r[2][:1600];return m.group(1)
def confirm(c,csrf,uid,t,pos,**extra):return request(c,'/users.php',dict(action='confirm_audit_link',csrf_token=csrf,user_id=uid,review_token=t,identity_confirmed='1',directory_position=pos,**extra))
def unchanged_account(before,after,allow=()):
 for k,v in before.items():
  if k not in allow:assert after[k]==v,(k,v,after[k])
results=[]
admin,csrf=session(9001)
initial=state()
# 1. Actual User Control GET/review/confirm -> profile, direct and effective acting user.
get=request(admin,'/users.php?audit_link_user=9010');assert get[0]==200 and 'patch-v2.693' in get[2],get[2][:1000]
assert state()['links']==initial['links'],'GET linked automatically'
for uid,code,pos in [(9010,'SYN-TC','Audit Team Coordinator'),(9011,'SYN-MAN','Audit Specialist')]:
 r=review(admin,csrf,uid,code);t=token(r)
 for text in ['fixture'+str(uid)+'@example.invalid','Synthetic '+str(uid),code,pos,'ACTIVE','I verified this account and employee.']:assert text in r[2],text
 assert len(state()['links'])==uid-9010,'Review wrote link'
 r=confirm(admin,csrf,uid,t,pos);assert 'Audit account linked.' in r[2],r[2][:1500]
 for acting in [False,True]:
  c,_=session(uid,acting);p=request(c,'/profile.php');assert p[0]==200 and code in p[2],p[2][:1200]
  j=json.loads(pathlib.Path('config/audit_job_descriptions.json').read_text(encoding='utf-8'))['positions'][pos]
  plain=html.unescape(p[2])
  for value in [j['reports_to'],j['section'],*j['primary_functions'],*[d[k] for d in j['duties']for k in ['duty','sections','time_frame']if d[k]]]:assert value in plain,(pos,value)
  assert p[2].count('<article>')==len(j['duties'])
 unchanged_account(user(initial,uid),user(state(),uid),['employee_code'])
assert list(json.loads(pathlib.Path('config/audit_job_descriptions.json').read_text(encoding='utf-8'))['positions'])==['Audit Team Coordinator','Audit Specialist','Audit Clerk (Internal)','Audit Clerk (External)']
results.append({'scenario':1,'result':'PASS','checks':'TC and Manager links through actual User Control; review is read-only; complete Position JD rendered by actual profile.php directly and in acting mode; four approved mappings unchanged'})
# 2. Every direct GET/POST/AJAX denied for unauthorized and acting identities; Staff workflow retained.
for uid,acting in [(9010,False),(9011,False),(9012,False),(9013,False),(9010,True),(9011,True),(9012,True),(9001,True)]:
 c,ct=session(uid,acting)
 for method,ajax in [('GET',False),('GET',True),('POST',False),('POST',True)]:
  r=request(c,'/users.php?audit_link_user=9020' if method=='GET' else '/users.php',None if method=='GET' else dict(action='confirm_audit_link',csrf_token=ct,user_id=9020),ajax)
  assert r[0]==403,(uid,acting,method,ajax,r[:2])
  if ajax:assert 'System Admin workspace' in json.loads(r[2])['message']
tc,tcsrf=session(9010)
r=request(tc,'/audit_team.php');assert r[0]==200 and '<option value="9011"' not in r[2]and '<option value="9001"' not in r[2]
before=state()
for target in [9011,9001]:
 r=request(tc,'/audit_team.php',dict(action='link_account',csrf_token=tcsrf,user_id=target,employee_code='SYN-STAFF'));assert 'only manage Staff accounts' in r[2],r[2][:1000]
assert state()['links']==before['links']
r=request(tc,'/audit_team.php',dict(action='link_account',csrf_token=tcsrf,user_id=9030,employee_code='SYN-STAFF'));assert 'Account linked' in r[2]
r=request(tc,'/audit_team.php',dict(action='add_staff',csrf_token=tcsrf,employee_code='SYN-CREATE',email='created@example.invalid',password='Isolated-Staff-Pass!738',password_confirm='Isolated-Staff-Pass!738'));assert 'Staff account created and linked' in r[2],r[2][:1000]
for status in ['INACTIVE','ACTIVE']:
 r=request(tc,'/audit_team.php',dict(action='set_status',csrf_token=tcsrf,user_id=9030,status=status));assert 'Account status saved.' in r[2]
for action in ['preview_audit_link','confirm_audit_link']:
 r=request(admin,'/users.php',dict(action=action,csrf_token='invalid',user_id=9020,employee_code='SYN-CONFLICT'));assert r[0]==403
assert request(tc,'/audit_team.php',dict(action='link_account',csrf_token='invalid',user_id=9031,employee_code='SYN-CONFLICT'))[0]==403
results.append({'scenario':2,'result':'PASS','checks':'Direct and AJAX GET/POST blocked for TC/Manager/Staff/MIS and acting sessions; CSRF failures rejected; My Audit Team stays Staff-only and existing Staff create/link/deactivate/reactivate succeeds'})
# 3. Conflicts, idempotency, explicit Position correction, access and race safety.
before=state();r=review(admin,csrf,9010,'SYN-TC');r=confirm(admin,csrf,9010,token(r),'Audit Team Coordinator');assert 'already linked' in r[2];assert state()['links']==before['links']
for uid,code in [(9010,'SYN-CONFLICT'),(9020,'SYN-TC'),(9025,'SYN-CONFLICT'),(9024,'SYN-CODE')]:
 r=review(admin,csrf,uid,code);assert 'review_token' not in r[2],(uid,code);assert state()['links']==before['links']
r=review(admin,csrf,9021,'SYN-INACTIVE');assert 'Choose Position' in r[2] and 'Not assigned' in r[2]
r=confirm(admin,csrf,9021,token(r),'Audit Clerk (External)');assert 'Audit account linked.' in r[2];assert user(state(),9021)['status']=='INACTIVE'
assert next(e for e in state()['employees']if e['employee_code']=='SYN-INACTIVE')['position']=='Audit Clerk (External)'
old_session,_=session(9022)
r=review(admin,csrf,9022,'SYN-RESIGN');assert 'will disable this account' in r[2]
r=confirm(admin,csrf,9022,token(r),'Audit Team Coordinator');assert 'Confirm that linking' in r[2]and user(state(),9022)['status']=='ACTIVE'
r=review(admin,csrf,9022,'SYN-RESIGN');r=confirm(admin,csrf,9022,token(r),'Audit Team Coordinator',disable_confirmed='1');assert 'Audit account linked.' in r[2]
assert user(state(),9022)['status']=='INACTIVE'
assert '/login.php' in request(old_session,'/profile.php')[1],'Existing session not revoked'
for name in ['race_go','ready_9001','ready_9002']:(W/name).unlink(missing_ok=True)
p1=subprocess.Popen(['php',str(W/'race.php'),'9001','SYN-RACE-A'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
p2=subprocess.Popen(['php',str(W/'race.php'),'9002','SYN-RACE-B'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
deadline=time.time()+12
while not all((W/n).exists()for n in ['ready_9001','ready_9002']):
 assert time.time()<deadline,'Race workers did not reach review barrier';time.sleep(.02)
(W/'race_go').write_text('go')
race=[]
for p in [p1,p2]:
 out,err=p.communicate(timeout=20);assert p.returncode==0,(out,err);race.append(json.loads(out))
assert sum(r['ok']for r in race)==1,race
assert len([l for l in state()['links']if l['user_id']==9026])==1
for uid in [9010,9011,9021,9022,9026]:unchanged_account(user(initial,uid),user(state(),uid),['employee_code','status']if uid==9022 else ['employee_code'])
logs=[l for l in state()['logs']if l['action'].startswith('ADMIN_')]
assert logs and all(l['user_id']in [9001,9002]and 'employee_id=' in l['details']and 'user_id=' in l['details']and l['user_email']=='' for l in logs)
results.append({'scenario':3,'result':'PASS','checks':'Conflicting employee/account/codes rejected; identical link unchanged; missing Position explicitly corrected; inactive account stays inactive; non-ACTIVE employee requires acknowledgment and disables/revokes; concurrent admin attempts yield one link; role/department/credentials preserved; minimal admin logs','race_results':race})
(W/'verification.json').write_text(json.dumps({'scenarios':results,'browser_visual_verification':False,'live_verification':False,'real_accounts_modified':False},indent=2))
print(json.dumps(results,indent=2))
