from pathlib import Path
import json,urllib.parse
w=Path(__file__).parent;scope={'__file__':str(w/'verify.py')};exec((w/'verify.py').read_text().split('import os\nphase=')[0],scope)
c,csrf=scope['session'](9001)
f=dict(view='list',filters=1,q='Boundary',position='Audit Specialist',status='ACTIVE',hired_from='2020-01-01',hired_to='2020-01-31',page=1);ctx=urllib.parse.urlencode(f)
scope['request'](c,scope['query'](**f));scope['edit'](c,'BOUND-A',ctx)
r=scope['post'](c,csrf,'BOUND-A',ctx,position='Audit Specialist');assert scope['context'](r)['q']==['Boundary']and scope['table_codes'](r[2])==['BOUND-A','BOUND-B']
f.update(q='Pagination',position='Audit Clerk (External)',hired_from='',hired_to='',page=9999);r=scope['request'](c,scope['query'](**f));assert 'Page 2 of 2'in r[2];code=scope['table_codes'](r[2])[0]
import re,html
link=html.unescape(re.search(r'href="([^"]+)">Edit</a>',r[2])[1]);form=scope['request'](c,'/'+link);returnctx=scope['inputvalue'](form[2],'return_context');assert urllib.parse.parse_qs(returnctx)['page']==['2']
f.update(q='',position='',status='ALL',page=1);ctx=urllib.parse.urlencode(f)
r=scope['post'](c,csrf,'EDIT',ctx,status='TRANSFER',date_hired='2020-01-15',transfer_date='2024-02-29');assert scope['context'](r)['q']==['']and scope['rec']('EDIT')['transfer_date']=='2024-02-29'
r=scope['post'](c,csrf,'EDIT',ctx,status='ACTIVE');assert scope['rec']('EDIT')['transfer_date']=='2024-02-29','Historical transfer cleared on status change'
form=scope['edit'](c,'TRANSFERRED',ctx);(w/'form.html').write_text(form[2],encoding='utf-8')
v=json.loads((w/'verification.json').read_text());v['scenarios'][1]['additional_checks']='Existing nonempty search retained; oversized page clamped before Edit; valid manual TRANSFER save and historical Transfer Date preserved on ACTIVE status change'
v['scenarios'].append({'scenario':3,'result':'PASS','checks':'Calendar elapsed and calendar Y/M/D, same-day/leap/month/year dates; missing/invalid exclusion; legacy missing dates remain editable; synthetic actual XLSX Preview/Confirm and blank Transfer Date preservation; filtered list/CSV; shared dashboard/export collector, structured sheets and signed export authorization'})
v.update(browser_visual='UNAVAILABLE: cua reports no apps or browsers',export_visual_downloads='NOT RUN: shared DOM collector/structured XLSX sheets and authorization verified; actual downloaded PNG/PDF/XLSX files not verified')
(w/'verification.json').write_text(json.dumps(v,indent=2),encoding='utf-8');print('Focused save/search/page and manual Transfer follow-up PASS; three scenario groups complete.')
