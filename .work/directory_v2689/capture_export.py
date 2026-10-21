import sys,pathlib,json
sys.path.insert(0,str(pathlib.Path(__file__).parent))
# Load only client/helper definitions, without rerunning the three scenarios.
scope={};exec(pathlib.Path(__file__).with_name('verify.py').read_text().split('results=[]')[0],scope)
c,token=scope['session'](9001)
for employee in scope['state'](c)['employees']:
 scope['post'](c,'/audit_directory.php',token,action='set_status',id=employee['id'],status='ACTIVE')
html=scope['request'](c,'/audit_directory.php')[2]
assert 'data-ordesk-report-root' in html and 'data-report-manifest=' in html
pathlib.Path(__file__).with_name('dashboard.html').write_text(html,encoding='utf-8')
# Real shared preference endpoint: saved per account/module, returned by a subsequent page request.
key='ordesk.charges.visual.v519:9001:personnel-positions'
value=json.dumps({'type':'table','metric':'records','colors':{'records':'#127b73'}})
response=scope['request'](c,'/dashboard_prefs.php',{'csrf_token':token,'module':'audit_directory','key':key,'action':'save','value':value},True)
assert response[0]==200,response
next_html=scope['request'](c,'/audit_directory.php')[2]
assert '#127b73' in next_html and 'data-dash-prefs=' in next_html
# Server report authorization is checked using the signed context, with the same TC permission.
import re,html as h
manifest=h.unescape(re.search('data-report-manifest="([^"]+)"',next_html).group(1))
context=json.loads(h.unescape(re.search('data-report-context="([^"]+)"',next_html).group(1)))
authorized=scope['request'](c,'/dashboard_report_authorize.php',{'csrf_token':token,'manifest':manifest,'module':'audit_directory','workspace':'overview','format':'xlsx','sections[]':[s['id'] for s in context['sections']]},True)
assert authorized[0]==200,authorized
pathlib.Path(__file__).with_name('export_endpoint_verification.json').write_text(json.dumps({'result':'PASS','preference_roundtrip':True,'signed_export_authorization':True,'report_root_registered':True},indent=2))
print('Report root, server preference roundtrip and signed export authorization PASS')
