from pathlib import Path
import datetime, hashlib, json, shutil

root = Path.cwd()
vault = Path.home() / 'Desktop/ORDESK-Vault'
setup = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup'
manifest_path = setup / 'manifest.json'
m = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
p = next(p for p in m['projects'] if p['id'] == 'ordesk')
host_path = Path(p['graphRoot']) / 'semantic/host-extraction.json'
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
backup = root / '_codex_backups/V2_803_Live_Acceptance_Continuity_20261107'
backup.mkdir(parents=True, exist_ok=False)
rels = ['NEXT.md', '00_INDEX.md', 'plans/audit-calendar-branch-overview-row-inset-v2802.md', 'plans/audit-calendar-branch-overview-cache-refresh-v2803.md']
for rel in rels:
    dest = backup / rel
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(vault / rel, dest)
shutil.copy2(manifest_path, backup / 'graphify-manifest.json')
shutil.copy2(host_path, backup / 'host-extraction.json')

def append(rel, text):
    path = vault / rel
    data = path.read_bytes()
    if b'\r\n' in data:
        text = text.replace('\n', '\r\n')
    path.write_bytes(data + text.encode('utf-8'))

append(rels[2], '\n## Owner live acceptance - 7 Nov 2026\nJohn confirmed ALL GOOD after V2.803 PHP-only cache refresh. Row inset fix V2.802 plus asset query V2.803 accepted on owner live hosting. Independent HTTP verified uploaded CSS hashes; authenticated PHP/UI and phone were not browser-tested by Codex. See [[plans/audit-calendar-branch-overview-cache-refresh-v2803]] for caching evidence and prevention.\n')
append(rels[3], '''
## Owner live acceptance and reusable lesson - 7 Nov 2026
John confirmed ALL GOOD after uploading the V2.803 PHP-only file; record V2.802 CSS + V2.803 PHP as owner-confirmed working live. Codex independently verified public CSS hashes, not authenticated rendered UI/phone. No Codex deploy or commit.
Two separate causes: legacy summary CSS specificity removed the row inset; Cloudflare then served old CSS under the previously probed ?v=2.802 query. Raising scoped base/desktop selector specificity fixed the layout; switching PHP to ?v=2.803 fetched uploaded CSS.
Prevention: keep one canonical asset filename and bump only query version per John's rule. Do not probe the next intended release query before the changed asset is uploaded; use a unique diagnostic query. Compare HTTP bytes/hash, Last-Modified, Age and CF-Cache-Status before repeating a CSS patch or claiming stale framework. Existing static assertions guard both base and desktop inset selectors. Do not change server cache settings without a separate approved task.
Frontend dependencies checked locally and against official package/repository pages on 7 Nov 2026: Tailwind CSS/CLI 4.3.4, daisyUI 5.7.50, Alpine.js 3.17.5. No dependency/framework upgrade was made in V2.802/V2.803; this was CSS specificity and stale cache, not an outdated framework. Sources: https://github.com/tailwindlabs/tailwindcss/blob/main/packages/tailwindcss/package.json ; https://www.npmjs.com/package/daisyui ; https://www.npmjs.com/package/alpinejs . Backend/PHP/MySQL and whole-project dependency currency were not audited.
John reiterated automatic Obsidian + Graphify updates after fixes for future diagnosis; existing rules/agent-context-budget.md already requires this. Exact V2.802/V2.803 noteScopes are registered for genuine current-session extraction; unchanged semantic records are reused only when source hashes still match. Freshness/export is determined by Graphify status.json, not this historical pending text.
''')
append('NEXT.md', '\n## CURRENT LIVE ACCEPTANCE - 7 Nov 2026, John / Codex V2.803\nJohn confirmed ALL GOOD: V2.802 row CSS + V2.803 PHP cache query working on live hosting (owner confirmation; no Codex browser/phone test). Causes: legacy summary specificity, then Cloudflare HIT serving pre-upload ?v=2.802 bytes. Uploaded fixed CSS independently verified by fresh-query SHA256. [[plans/audit-calendar-branch-overview-cache-refresh-v2803]] contains prevention and exact checks. Frameworks unchanged: Tailwind 4.3.4, daisyUI 5.7.50, Alpine 3.17.5 checked against official releases; no whole-stack audit. Automatic Obsidian/Graphify continuity reaffirmed. Graphify current freshness/export: consult mapped status.json; earlier pending entries are historical. No runtime edit, deploy or commit in this acceptance update.\n')
append('00_INDEX.md', '\n**CURRENT 7 Nov 2026, V2.803: John confirmed ALL GOOD on live.** V2.802 row-inset CSS + V2.803 PHP cache version accepted. Two causes and prevention: [[plans/audit-calendar-branch-overview-cache-refresh-v2803]]. Automatic Obsidian/Graphify continuity reaffirmed; dependency versions checked, no framework upgrade. Owner visual acceptance, independently verified public CSS hash; no Codex browser/phone test.\n')

scope = next(s for s in p['noteScopes'] if s['vault'] == 'ordesk')
for rel in rels[2:]:
    if rel not in scope['paths']:
        scope['paths'].append(rel)
manifest_path.write_text(json.dumps(m, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

# Human-authored current-session semantic summaries of the changed sources read in this session.
facts = {
    'rules/agent-context-budget.md': [
        ('Independent Codex and Claude sessions share project facts, not private configuration or history', '## Separate assistants'),
        ('Small fixes and documentation stay main-only with bounded reads and reused evidence', '## Main session'),
        ('Automatic Obsidian checkpoints and exact Graphify noteScopes with current-session extraction, hashes and coverage', '## Automatic Obsidian'),
        ('Codex usage cleanup preserves security, tests, delivery and Ponytail full; quota savings unmeasured', '## Codex usage alignment')],
    'NEXT.md': [
        ('V2.803 owner-confirmed live acceptance of V2.802 row CSS plus V2.803 PHP cache refresh', '## CURRENT LIVE ACCEPTANCE'),
        ('V2.801 single canonical stylesheet filename and query-only version bump', '## 7 Nov 2026 - V2.801 asset rule change'),
        ('Repeat-visited definition remains an open decision distinct from layout fix', '**Open decision'),
        ('V2.802 legacy summary padding override fixed by scoped base and desktop selectors', '## 7 Nov 2026 - V2.802'),
        ('V2.803 Cloudflare stale query confirmed by HIT versus fresh-query CSS hash', '## 7 Nov 2026 - V2.803')],
    '00_INDEX.md': [
        ('ORDESK task router points to scoped module and rule notes before code reads', '## Routing table'),
        ('Current owner-confirmed live Branch Overview fix V2.803 and reusable cache diagnosis', '**CURRENT 7 Nov 2026, V2.803'),
        ('Independent assistants share scoped project facts only', '## Separate assistants')],
    rels[2]: [
        ('V2.802 row inset defect: legacy .mk .tc-details summary beat .bo .bo-sum padding', 'Cause:'),
        ('V2.802 scoped .mk .bo .bo-sum restores base and desktop 16px inset', 'Cause:'),
        ('V2.802 CSS build, lint, static checks and backup diff passed; Alpine unchanged', 'PASS:'),
        ('V2.802 row fix accepted live by owner after V2.803 cache refresh', '## Owner live acceptance')],
    rels[3]: [
        ('Cloudflare ?v=2.802 HIT returned old CSS; unique query MISS matched uploaded fixed CSS hash', 'Public HTTP verification'),
        ('V2.803 PHP-only canonical CSS ?v=2.803 refresh, no CSS or dependency upgrade', 'Authorized frontend-only'),
        ('John confirmed ALL GOOD on live; Codex public HTTP verification separate from owner visual acceptance', 'John confirmed ALL GOOD after'),
        ('Keep canonical filename; avoid pre-probing planned release query; use unique diagnostic query and compare HTTP hashes', 'Prevention:'),
        ('Tailwind 4.3.4, daisyUI 5.7.50, Alpine 3.17.5 checked against official packages; no whole-stack audit', 'Frontend dependencies checked'),
        ('Automatic Obsidian and Graphify updates reaffirmed after fixes', 'John reiterated automatic')]
}
vaults = {v['id']: Path(v['root']) for v in m['vaults']}
sources = sorted({str(vaults[s['vault']] / rel) for s in p['noteScopes'] for rel in s['paths']})
hashes = {src: hashlib.sha256(Path(src).read_bytes()).hexdigest() for src in sources}
changed = {src for src in sources if host.get('source_hashes', {}).get(src) != hashes[src]}
expected = {str(vault / rel) for rel in facts}
assert changed == expected, ('Unexpected changed sources; do not fake freshness', changed - expected, expected - changed)
host['nodes'] = [n for n in host['nodes'] if n.get('source_file') not in changed]
host['edges'] = [e for e in host['edges'] if e.get('source_file') not in changed]
for rel, entries in facts.items():
    src = str(vault / rel)
    lines = Path(src).read_text(encoding='utf-8-sig').splitlines()
    prefix = 'codex_20261107_' + hashlib.sha256(src.encode()).hexdigest()[:12]
    doc = prefix + '_doc'
    host['nodes'].append(dict(id=doc, label=Path(rel).stem, file_type='document', source_file=src, source_location=f'L1-L{len(lines)}', contributor='Codex'))
    for i, (label, marker) in enumerate(entries):
        line = next(i + 1 for i, text in enumerate(lines) if marker in text)
        node = prefix + '_' + str(i)
        host['nodes'].append(dict(id=node, label=label, file_type='concept', source_file=src, source_location=f'L{line}', contributor='Codex'))
        host['edges'].append(dict(source=doc, target=node, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=src, source_location=f'L{line}'))
    host.setdefault('coverage', {})[src] = len(lines)
ids = {n['id'] for n in host['nodes']}
host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
host['source_hashes'] = hashes
host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(), 'method': 'Current-session human-authored semantic summaries for changed notes; prior unchanged records reused only on matching SHA256', 'extracted_sources': sorted(changed), 'unchanged_sources_reused': len(sources) - len(changed)}
host['extraction_note'] = 'Genuine current-session incremental extraction; exact scope, coverage and SHA256 verified. No fabricated usage measurements.'
host['usage_measured'] = False
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print('Saved owner acceptance and prevention in Obsidian; registered two exact notes; extracted five changed sources, reused hash-matching unchanged sources:', len(sources) - len(changed))
