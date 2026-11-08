from pathlib import Path
import json,hashlib,datetime,subprocess,sys
root=Path.cwd();vault=Path.home()/'Desktop/ORDESK-Vault'
note='''
## 8 Nov 2026 - V2.804 owner live SQL import attempt: metadata access error
John provided phpMyAdmin screenshot: intended DB ordeskdb, green import summary says four queries executed, red #1044 access denied to information_schema. Migration source has CREATE TABLE, SHOW COLUMNS, SHOW INDEX, then SELECT ENGINE FROM information_schema.TABLES. Screenshot does not independently prove table creation or which statement failed; likely metadata verification/import handling. Next read-only check: SHOW CREATE TABLE ordeskdb.audit_cal_assignment_instructions; if present, inspect 11 columns, InnoDB and two keys; if #1146, creation not confirmed. Do not drop/recreate or broaden grants. aci_ready also uses information_schema; runtime restriction versus phpMyAdmin-only behavior remains unknown. No runtime/package changes or live query executed by Codex. V2.804 upload/functional acceptance remains unverified; last owner-confirmed working live stays V2.803. This diagnosis changes note hashes; Graphify extraction/refresh/export remains pending for this follow-up until confirmed.
'''
note+='''
### Confirmed follow-up - owner screenshot 8 Nov 2026 14:03
SHOW CREATE TABLE ordeskdb.audit_cal_assignment_instructions returned #1146: table does not exist. This supersedes the earlier table-creation uncertainty. Prepared .work/general_audit_v2804/CREATE_ONLY_V2_804_Assignment_Instructions.sql: exact approved schema, explicitly database-qualified to ordeskdb, no information_schema query, ending with SHOW CREATE TABLE. PASS PHP lint and initial/repeat recovery imports against a random isolated local DB; 11 columns, InnoDB/index assertions; fixture cleaned up. User should back up intended live DB and manually import only this recovery SQL, then inspect result. No runtime code/package modification, no live writes/deployment by Codex. Runtime information_schema access is still unverified; do not infer phpMyAdmin behavior applies to application connection. Graphify follow-up extraction/refresh/export pending after note changes.
'''
note='''
## 8 Nov 2026 - Owner confirms recovery SQL import succeeded
John reports successful import of Desktop/CREATE_ONLY_V2_804_Assignment_Instructions.sql. Earlier #1146 missing-table blocker is owner-reported resolved. Codex did not connect to live DB or independently inspect table columns/keys/engine. V2.804 application upload and functional acceptance remain unknown; no whole-feature live-success claim. Next owner checks: H.O. and on-site save with separate instructions, then each assignee own calendar; any application metadata/setup error needs exact message before further changes. Last whole-application owner live acceptance remains V2.803; this statement records successful migration import only. No runtime/package changes, deploy or live writes by Codex. Graphify refreshed after saving; consult mapped status and local graphify-import-success logs for actual export result.
'''
for rel in ['plans/general-audit-calendar-spec.md','NEXT.md','00_INDEX.md']:
    path=vault/rel;data=path.read_bytes()
    short=note if rel.startswith('plans/') else '\n## V2.804 recovery SQL import - owner confirmation, 8 Nov 2026\nJohn reports corrected Desktop SQL imported successfully; earlier missing-table blocker owner-reported resolved. Live structure not independently checked; V2.804 app upload and functional acceptance unknown. Next test H.O./on-site save and matching own-calendar instructions. Details [[plans/general-audit-calendar-spec]]. No runtime changes or Codex live writes. Graphify status/logs determine freshness/export.\n'
    path.write_bytes(data+short.replace('\n','\r\n' if b'\r\n' in data else '\n').encode())
(root/'.work/general_audit_v2804/live-import-diagnosis.md').write_text(note,encoding='utf-8')
print('Saved screenshot evidence, uncertainty and read-only next check; no application changes.')
setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup';manifest=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'));project=next(p for p in manifest['projects'] if p['id']=='ordesk');host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'))
vaults={v['id']:Path(v['root']) for v in manifest['vaults']};sources={vaults[s['vault']]/r for s in project['noteScopes'] for r in s['paths']};hashes={str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in sources};changed={s for s,h in hashes.items() if host['source_hashes'].get(s)!=h}
assert changed<={str(vault/r) for r in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']},'Unexpected graph source changes'
host['nodes']=[n for n in host['nodes'] if n.get('source_file') not in changed];host['edges']=[e for e in host['edges'] if e.get('source_file') not in changed]
for source in sorted(changed):
    path=Path(source);lines=path.read_text(encoding='utf-8-sig').splitlines();start=next(i+1 for i,l in enumerate(lines) if 'Owner confirms recovery SQL' in l or 'recovery SQL import - owner confirmation' in l);node='v2804_import_'+path.stem.replace('-','_')
    host['nodes'].append({'id':node,'label':'V2.804 recovery SQL import succeeded per owner; live structure and feature acceptance unverified','file_type':'document','source_file':source,'source_location':f'L{start}-L{len(lines)}'})
    host['coverage'][source]=len(lines)
ids={n['id'] for n in host['nodes']};host['edges']=[e for e in host['edges'] if e['source'] in ids and e['target'] in ids];host['source_hashes']=hashes
host['session_extraction']={'author':'Codex','date':datetime.datetime.now(datetime.timezone.utc).isoformat(),'method':'Current-session semantic extraction of owner-confirmed migration import and remaining uncertainty from updated checkpoint/task/index; unchanged sources reused only on matching SHA256.','extracted_sources':sorted(changed)}
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
for action in ['refresh','export']:
    log=root/'.work/general_audit_v2804'/('graphify-import-success-'+action+'.log')
    with log.open('w',encoding='utf-8') as output:result=subprocess.run([sys.executable,str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],stdout=output,stderr=output)
    print('Graphify',action,'PASS' if result.returncode==0 else 'FAILED; inspect log',flush=True)
    if result.returncode:break
