from pathlib import Path
import urllib.request, urllib.parse, urllib.error, http.cookiejar, json, hashlib, time

w = Path(__file__).resolve().parent
token = (w/'TOKEN').read_text().strip()
base = 'http://127.0.0.1:8891'
checks = []

def check(label, condition):
    checks.append({'check': label, 'pass': bool(condition)})
    if not condition:
        (w/'RESULTS.json').write_text(json.dumps({'checks':checks}, indent=2))
        raise AssertionError(label)

class Client:
    def __init__(self, user, target=None, tamper=None):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        query = {'user':user}
        if target is not None: query['target']=target
        if tamper is not None: query['tamper']=tamper
        code, body = self.call('/__fixture?'+urllib.parse.urlencode(query))
        assert code == 200, (code, body[:500])
        self.csrf = json.loads(body)['csrf']
    def call(self, path, data=None):
        headers={'X-Test-Token':token, 'X-ORDESK-Feedback':'1', 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest'}
        if data is not None: data=urllib.parse.urlencode(data).encode()
        req=urllib.request.Request(base+path, data=data, headers=headers)
        try:
            response=self.opener.open(req, timeout=30)
        except urllib.error.HTTPError as error:
            response=error
        return response.code, response.read().decode('utf-8')
    def review(self, rid, action='approve', reason='', **extra):
        data={'action':'barcode_feedback_'+action,'barcode_id':rid,'submission_id':rid,'feedback_version':1,'feedback_token':hashlib.sha256(f'{rid}-{action}-{reason}'.encode()).hexdigest(),'review_reason':reason,'csrf_token':self.csrf}
        data.update(extra)
        return self.call('/stock_requests.php?mode=barcode', data)
    def state(self, rid):
        code, body=self.call('/__state?id='+str(rid))
        assert code==200, body[:400]
        return json.loads(body)

# Group 1: requested Tests 1/2/3/6, real controller/database and real workspace-open helper.
for label, user, target, rid, expected_actor in [('Stock Control',2,None,1,0),('System Admin',1,None,2,0),('Admin acting as Stock',1,2,3,1)]:
    c=Client(user,target)
    code, body=c.review(rid,reason='Verified synthetic evidence')
    check(label+' approval succeeds',code==200 and json.loads(body)['ok'])
    state=c.state(rid); task=state['task']; review=state['review'][0]
    check(label+' full approval = 2 verified / 0 pending / Completed',int(task['verified_qty'])==2 and int(task['sent_qty'])-int(task['verified_qty'])==0 and task['status']=='COMPLETED')
    check(label+' reviewer/audit identity/action/time/remarks/report',int(review['actor_user_id'])==(target or user) and int(review['admin_actor_id'] or 0)==expected_actor and review['decision']=='APPROVE' and bool(review['created_at']) and review['reason']=='Verified synthetic evidence' and int(review['request_id'])==rid and int(review['submission_id'])==rid)
    check(label+' delivery status retained',state['request']['status']=='RECEIVED')
    if target:
        code,html=c.call('/__history?id='+str(rid))
        check('Visible history shows real Admin and effective Stock context',code==200 and 'test1@example.invalid (ID 1) acting as Stock Control 1' in html and 'patch-v2.701-admin-approval-impersonation' in html)
        code,body=c.review(rid,reason='Verified synthetic evidence')
        check('Repeated review is idempotent',code==200 and len(c.state(rid)['review'])==1)

# Group 2: requested Tests 4/5. Each denial must leave quantities/status/history untouched.
for label,user,target,rid in [('Stock update',2,None,8),('Admin update',1,None,4),('Acting Admin update',1,2,5)]:
    c=Client(user,target)
    code,body=c.review(rid,'update')
    check(label+' requires remarks',code==422 and 'Enter a reason' in body and not c.state(rid)['review'])
    code,body=c.review(rid,'update','Please add clearer evidence')
    state=c.state(rid)
    check(label+' saves Needs Update with verified quantity unchanged',code==200 and state['task']['status']=='NEEDS_UPDATE' and int(state['task']['verified_qty'])==0 and state['review'][0]['reason']=='Please add clearer evidence')

denials=[('Branch endpoint',3,None,None,10),('Unauthorized department endpoint',4,None,None,11),('MIS direct endpoint',5,None,None,12),('View-only Stock endpoint',8,None,None,13),('Forged direct Admin role',4,None,'effective_role',14),('Forged MIS actor Admin role',5,2,'actor_role',15),('Fabricated complete acting flags',2,None,'fabricated',16),('Mismatched acting target',1,2,'target',17),('Inactive real Admin',6,2,None,18),('Admin branch context remains outside Stock review',1,3,None,19),('Stock self-review',2,None,None,6),('MIS impersonator self-review',5,2,None,7)]
for label,user,target,tamper,rid in denials:
    c=Client(user,target,tamper)
    code,body=c.review(rid, role='ADMIN',admin_actor_id=1,ordesk_admin_actor='ADMIN')
    check(label+' denied',code in (401,403,422) and '"ok":true' not in body)
    # Use a separate valid observer because inactive sessions are correctly destroyed.
    observer=Client(7)
    state=observer.state(rid)
    check(label+' does not change history/status/quantity',not state['review'] and state['task']['status']=='FOR_REVIEW' and int(state['task']['verified_qty'])==0)
    if label=='Stock self-review': check('Non-admin separation-of-duties message retained','Another authorized reviewer' in body)

c=Client(2)
code,body=c.review(20,csrf_token='forged')
check('Invalid CSRF denied before review',code==403 and not c.state(20)['review'])
code,body=c.review(21,feedback_version=99)
check('Stale version denied',code==422 and 'changed' in body and not c.state(21)['review'])
code,body=c.review(22,submission_id=21)
check('Cross-submission request denied',code==422 and not c.state(22)['review'])
c=Client(5,2)
code,body=c.review(9)
state=c.state(9)
check('Authorized non-admin Stock workspace can review others without Admin exception',code==200 and int(state['review'][0]['admin_actor_id'])==5)

# Group 3: requested Test 7, existing operations using unmodified production helpers.
c=Client(2)
code,body=c.call('/__regression',{'csrf_token':c.csrf})
check('Existing barcode Prepare and Mark Ready remain functional',code==200 and json.loads(body)['status']=='READY' and int(json.loads(body)['prepared_qty'])==2)

result={'status':'PASS','groups':3,'requested_tests_covered':list(range(1,8)),'checks':checks,'passed':len(checks),'database':'synthetic isolated database only','limitations':['No real-user login/browser visual check','No actual photo upload','No live hosting execution or file fetch','No concurrency race rehearsal']}
(w/'RESULTS.json').write_text(json.dumps(result,indent=2))
print(json.dumps({'status':result['status'],'groups':3,'checks_passed':len(checks),'requested_tests_covered':result['requested_tests_covered']}))
