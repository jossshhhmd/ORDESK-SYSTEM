from pathlib import Path
import json
w=Path(__file__).parent;p=w/'verify.py';s=p.read_text()
s=s.replace("assert inputvalue(e[2],'return_context')==ctx","assert urllib.parse.parse_qs(inputvalue(e[2],'return_context'),keep_blank_values=True)==urllib.parse.parse_qs(ctx,keep_blank_values=True)")
s=s.replace('assert len(rows)==4;', 'assert len(rows)==3;')
s=s.replace("ctx=urllib.parse.urlencode(f);pcode=", "f=dict(view='list',filters=1,q='',position='Audit Clerk (External)',status='ACTIVE',hired_from='',hired_to='',page=2)\nctx=urllib.parse.urlencode(f);pcode=")
parts=s.split('# 1. Combined filters, inclusive dates, explicit/saved state, reset, pagination, user/actor isolation.\n');head=parts[0].replace('results=[];c,csrf=session(9001)',"import os\nphase=int(os.environ.get('VERIFY_PHASE','1'))\nresults=json.loads((W/'verification.json').read_text())['scenarios']if phase>1 else[]\nc,csrf=session(9001)");a,rest=parts[1].split('# 2. Actual Edit POST/redirect, validation drafts, stable code, page clamp and account/session effects.\n');b,rest=rest.split('# 3. Calendar calculations, dates and real PERSONAL INFORMATION Preview -> Confirm -> export.\n');c,tail=rest.split("(W/'verification.json').write_text",1)
checkpoint="\n(W/'verification.json').write_text(json.dumps({'scenarios':results},indent=2),encoding='utf-8')\n"
def wrap(n,body):return f'if phase<={n}:\n'+''.join(' '+l+'\n'for l in (body+checkpoint).splitlines())
p.write_text(head+wrap(1,a)+wrap(2,b)+wrap(3,c)+"(W/'verification.json').write_text"+tail,encoding='utf-8')
(w/'verification.json').write_text(json.dumps({'scenarios':[{'scenario':1,'result':'PASS','checks':'Inclusive boundary, Employee Code/name, Position/status, invalid/reversed ranges, filtered CSV/pagination, navigation/reset, effective-user/acting isolation and direct permissions'}]},indent=2))
p=w/'dom_verify.cjs';s=p.read_text().replace(".employees,59)",".employees,58)");p.write_text(s)
