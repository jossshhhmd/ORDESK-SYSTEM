from pathlib import Path
import hashlib, json, os, shutil, subprocess

root=Path.cwd(); work=root/'.work/stock_mail_v2751'
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
backup=root/'_codex_backups/V2.751_live_email_20261030'
relative='plans/V2.751-stock-manager-notifications.md'
task=vault/relative
entry='''## Live email evidence - 30 October 2026
- John reported uploading the V2.751 files to live hosting. No agent deployment occurred; full runtime hashes/installed baseline were not independently verified.
- Screenshots identified the site's PHP 8.2 FPM pool and limited SSH sudo (CloudPanel wrapper only). SMTP was configured through existing Nginx Vhost FastCGI parameters before fastcgi_pass; the application reads these through ordesk_env. No application-code patch was needed for this setup.
- Sender: ordesksystem@gmail.com. Temporary test recipient: johnjoshuaperena30@gmail.com. Intended final Manager recipient remains Inventorymanagement.2log@gmail.com; restoration to that recipient is NOT confirmed. Login identity jessa@monitoring.local remains separate.
- Screenshot evidence: request REP-20261030-4828, Stock Control 1, GAS 1 Liter, Pending Manager Approval, created at 4:38 PM. Matching ORDESK email from ordesksystem@gmail.com arrived in the test Gmail account's Spam folder, showing the request/requester/materials/status and ORDESK link. This verifies one live new-request email delivery; it does not verify every Stock account, approval emails or inbox placement.
- Gmail guidance given: Report not spam and create a recipient-side From=ordesksystem@gmail.com filter with Never send it to Spam. User completion/future inbox behavior and Manager mailbox setup are NOT confirmed.
- Actual database password and Telegram credentials were visible in screenshots; John was advised to rotate the exposed credentials. No secret values are copied into this note/graph. Rotation is NOT confirmed.
- Still pending: full/partial approval confirmation delivery, duplicate-approval behavior on live, ORDESK confirmation read behavior on live, actual authenticated email-link navigation, Manager-recipient delivery, inbox/filter acceptance, full hosting before/after hash verification and credential rotation.
- Next: finish recipient-side filter, restore intended recipient when ready, and verify one authorized approval event. Do not duplicate requests or approvals just to resend email; this patch has one send attempt and no automatic retry.
'''
def save(relative, transform):
    path=vault/relative
    raw=path.read_bytes(); before=raw.decode('utf-8-sig')
    after=transform(before)
    target=backup/relative; target.parent.mkdir(parents=True,exist_ok=True)
    if target.exists(): raise RuntimeError('Backup exists: '+str(target))
    target.write_bytes(raw)
    newline='\r\n' if b'\r\n' in raw else '\n'
    bom=b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b''
    path.write_bytes(bom+after.replace('\r\n','\n').replace('\n',newline).encode('utf-8'))

def update_task(text):
    assert '## Live email evidence - 30 October 2026' not in text
    initial='Date: 30 October 2026. Status: LOCAL CHECKED, NOT DEPLOYED. Actual hosting baseline and Gmail delivery UNVERIFIED.'
    assert initial in text
    text=text.replace(initial,'Date: 30 October 2026. Current status: OWNER-REPORTED LIVE UPLOAD; ONE NEW-REQUEST EMAIL DELIVERY EVIDENCED IN SPAM. Approval confirmation, Manager delivery and full hosting baseline remain UNVERIFIED. Implementation/check/delivery sections below record the initial local checkpoint; latest live evidence is at the end.',1)
    text=text.replace('No assistant-private config/memory, browser, real database, uploads or deployment inspected.','No other assistant-private config/memory, browser, real database, uploads or deployment inspected.',1)
    return text.rstrip()+'\n\n'+entry

save(relative,update_task)
summary='''## V2.751 live email checkpoint - 30 October 2026
John reports live upload. Screenshot confirms REP-20261030-4828 (Stock Control 1, GAS 1 Liter) email from ordesksystem@gmail.com delivered to temporary test recipient johnjoshuaperena30@gmail.com in Spam. Sender config uses Vhost FastCGI parameters. Gmail not-spam/filter guidance given; filter completion/inbox behavior, intended Manager recipient restoration/delivery, approval confirmations and full hosting hashes remain unverified. Exposed DB/Telegram credentials require rotation; completion unconfirmed, no values stored. No agent deployment, code change or resend. Current evidence/limits/next action: [[plans/V2.751-stock-manager-notifications]].'''
for name in ['modules/stock-requests-inventory.md','modules/notifications.md','NEXT.md','00_INDEX.md','reference/patch-history.md']:
    save(name,lambda text: text.rstrip()+'\n\n'+summary+'\n')

rule_relative='rules/agent-context-budget.md'
rule_before=(vault/rule_relative).read_text(encoding='utf-8-sig')
rule_entry='''## Automatic Obsidian and Graphify checkpoint - John, 30 October 2026
- Automatically save authorized plan/decision checkpoints, patch results and owner-confirmed live evidence to the relevant existing Obsidian task/module note and NEXT; no reminder needed. Record actual checks, unknowns, exact continuation files and pending work; distinguish owner-reported upload from observed live behavior.
- After authored notes/code change, refresh and export the approved mapped Graphify scope. Add each relevant new decision/patch note's exact path to noteScopes before current-session semantic extraction; maintain complete coverage and source hashes. Never claim freshness on failure; report the pending layer.
- Start from the compact checkpoint and a bounded graph query, then inspect only exact affected current sources/dependencies before editing. No routine whole-repository reread. Graph summaries do not replace source/security checks or current-file drift checks.
- Read-only Plan Mode cannot write/refresh; preserve that restriction and record the pending checkpoint when authorized writing resumes. Never store secrets or other assistant-private configuration in notes/graphs. No measured token savings or automatic deployment is claimed.
'''
save(rule_relative,lambda text: text.rstrip()+'\n\n'+rule_entry)
rule_summary='\n\n## Automatic checkpoint reminder - John, 30 October 2026\nAuthorized plans/decisions, patch results and confirmed live evidence must automatically update Obsidian and approved Graphify refresh/export, without reminders. Bounded checkpoint/graph-first routing followed by exact current source inspection; no routine whole-repository reads. Failure/read-only limits stay explicit. [[rules/agent-context-budget]]\n'
# These two notes are already backed up above; append to their current versions.
for name in ['00_INDEX.md','NEXT.md']:
    path=vault/name; raw=path.read_bytes(); newline='\r\n' if b'\r\n' in raw else '\n'
    path.write_bytes(raw+rule_summary.replace('\n',newline).encode('utf-8'))

setup=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
manifest=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'))
project=next(p for p in manifest['projects'] if p['id']=='ordesk')
assert any(s['vault']=='ordesk' and relative in s['paths'] for s in project['noteScopes']), 'Task note must already be approved in noteScopes'
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json'
host=json.loads(host_path.read_text(encoding='utf-8-sig'))
source=str(task)
rule_source=str(vault/rule_relative)
for name,expected in host['source_hashes'].items():
    if name not in (source,rule_source): assert hashlib.sha256(Path(name).read_bytes()).hexdigest()==expected, 'Other scoped note changed; do not fake freshness: '+name
shutil.copy2(host_path,backup/'graphify-host-extraction.json')
lines=task.read_text(encoding='utf-8-sig').splitlines()
host['nodes']=[n for n in host['nodes'] if n.get('source_file')!=source]
host['edges']=[e for e in host['edges'] if e.get('source_file')!=source]
host['source_hashes'][source]=hashlib.sha256(task.read_bytes()).hexdigest()
host['coverage'][source]=len(lines)
# The entire task note was authored/re-extracted in this session; prior sections retain initial evidence limits.
host['nodes'].append({'id':'ordesk_v2751','label':'V2.751 Stock Manager notifications: new-request delivery evidenced in Spam','file_type':'document','source_file':source,'source_location':f'L1-L{len(lines)}'})
headings=[i for i,line in enumerate(lines,1) if line.startswith('## ')]
for idx,start in enumerate(headings):
    end=headings[idx+1]-1 if idx+1<len(headings) else len(lines)
    ident='ordesk_v2751_section_'+str(idx)
    host['nodes'].append({'id':ident,'label':lines[start-1][3:],'file_type':'concept','source_file':source,'source_location':f'L{start}-L{end}'})
    host['edges'].append({'source':'ordesk_v2751','target':ident,'relation':'documents','weight':1.0,'confidence':'EXTRACTED','source_file':source})
live_start=headings[-1]
for ident,label in [('delivery','One live new-request email delivered; Gmail classified it as Spam'),('pending','Approval emails and Manager delivery remain unverified; test recipient restoration pending'),('secrets','Exposed credentials require rotation; no credential values stored')]:
    ident='ordesk_v2751_live_'+ident
    host['nodes'].append({'id':ident,'label':label,'file_type':'concept','source_file':source,'source_location':f'L{live_start}-L{len(lines)}'})
    host['edges'].append({'source':'ordesk_v2751','target':ident,'relation':'records','weight':1.0,'confidence':'EXTRACTED','source_file':source})
# Existing 53 routing lines were inspected in this session and retained verbatim;
# existing semantic concepts still apply. Extract the newly authored owner rule.
rule_text=Path(rule_source).read_text(encoding='utf-8-sig')
assert rule_text.startswith(rule_before.rstrip())
rule_lines=rule_text.splitlines()
host['source_hashes'][rule_source]=hashlib.sha256(Path(rule_source).read_bytes()).hexdigest()
host['coverage'][rule_source]=len(rule_lines)
rule_start=next(i for i,line in enumerate(rule_lines,1) if line.startswith('## Automatic Obsidian and Graphify checkpoint'))
ident='ordesk_automatic_checkpoint_20261030'
host['nodes'].append({'id':ident,'label':'Automatically checkpoint authorized plans, patches and live evidence in Obsidian and refresh/export Graphify','file_type':'rationale','source_file':rule_source,'source_location':f'L{rule_start}-L{len(rule_lines)}'})
doc=next(n for n in host['nodes'] if n.get('source_file')==rule_source and n.get('file_type')=='document')
doc['source_location']=f'L1-L{len(rule_lines)}'
host['edges'].append({'source':doc['id'],'target':ident,'relation':'requires','weight':1.0,'confidence':'EXTRACTED','source_file':rule_source})
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
python=Path(os.environ['APPDATA'])/'uv/tools/graphifyy/Scripts/python.exe'
for action in ['refresh','export']:
    result=subprocess.run([str(python),str(setup/'graphify_project.py'),action,'ordesk'],text=True,capture_output=True,encoding='utf-8',errors='replace')
    (work/('live-graphify-'+action+'.log')).write_text(result.stdout+'\n'+result.stderr,encoding='utf-8')
    if result.returncode: raise RuntimeError('Graphify '+action+' failed; see local log')
status=json.loads((Path(project['graphRoot'])/'status.json').read_text(encoding='utf-8-sig'))
assert status['refresh']=='fresh' and status['code']['state']=='fresh' and status['semantic']['state']=='fresh'
print(json.dumps({'refresh':status['refresh'],'code':status['code']['state'],'semantic':status['semantic']['state'],'exports':len(status['exports']),'note':source,'live_evidence':'one new-request email in Spam; approval and Manager delivery pending'},indent=2))
