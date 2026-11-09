from pathlib import Path
import json,hashlib
root=Path(__file__).resolve().parents[2]
setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup'
m=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'));p=next(x for x in m['projects'] if x['id']=='ordesk')
h=json.loads((Path(p['graphRoot'])/'semantic/host-extraction.json').read_text(encoding='utf-8-sig'))
vaults={v['id']:Path(v['root']) for v in m['vaults']}
for scope in p['noteScopes']:
    for rel in scope['paths']:
        source=vaults[scope['vault']]/rel
        if hashlib.sha256(source.read_bytes()).hexdigest()!=h['source_hashes'].get(str(source)):
            base=root/'_codex_backups/Docs_Support_Calendar_Availability_Font_20261109'/rel.replace('/','_')
            good=base.exists() and hashlib.sha256(base.read_bytes()).hexdigest()==h['source_hashes'].get(str(source)) and source.read_bytes().startswith(base.read_bytes())
            print(json.dumps({'source':str(source),'append_only_known_baseline':good,'extracted_lines':h['coverage'].get(str(source)),'current_lines':len(source.read_text(encoding='utf-8-sig').splitlines())}))
