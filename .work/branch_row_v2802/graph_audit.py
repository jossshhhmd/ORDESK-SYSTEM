from pathlib import Path
import hashlib, json

base = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup'
m = json.loads((base / 'manifest.json').read_text(encoding='utf-8-sig'))
p = next(p for p in m['projects'] if p['id'] == 'ordesk')
h = json.loads((Path(p['graphRoot']) / 'semantic/host-extraction.json').read_text(encoding='utf-8-sig'))
vaults = {v['id']: Path(v['root']) for v in m['vaults']}
dirty = []
for scope in p['noteScopes']:
    for rel in scope['paths']:
        path = vaults[scope['vault']] / rel
        digest = hashlib.sha256(path.read_bytes()).hexdigest()
        if h.get('source_hashes', {}).get(str(path)) != digest:
            dirty.append(str(path))
            print(len(path.read_text(encoding='utf-8-sig').splitlines()), str(path))
print('Dirty notes:', len(dirty))
