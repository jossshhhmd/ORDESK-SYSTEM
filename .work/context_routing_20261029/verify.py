from pathlib import Path
import json, tomllib, difflib

root = Path(r'C:\xampp\htdocs\monitoring_system')
work = root / '.work/context_routing_20261029'
backup = root / '_codex_backups/context_routing_20261029'
paths = [Path(p) for group in ('apply-local', 'apply-external') for p in json.loads((work / f'{group}.json').read_text())]
checks = {'routing_markers': [], 'toml_profiles': [], 'preserved_content': []}
for path in paths:
    raw = path.read_bytes()
    text = raw.decode('utf-8-sig').replace('\r\n', '\n')
    assert text.count('ORDESK-CONTEXT-20261029') == 1, path
    checks['routing_markers'].append(str(path))
    if path.suffix == '.toml':
        data = tomllib.loads(text)
        assert 'Compact task contract' in data['developer_instructions']
        checks['toml_profiles'].append(data['name'])
    local = path.is_relative_to(root)
    original = backup / ('local' if local else 'external') / str(path).replace(':', '').replace('\\', '/')
    if original.exists():
        old_raw = original.read_bytes()
        assert old_raw.startswith(b'\xef\xbb\xbf') == raw.startswith(b'\xef\xbb\xbf'), path
        if b'\r\n' in old_raw:
            assert b'\n' not in raw.replace(b'\r\n', b''), path
        old = old_raw.decode('utf-8-sig').replace('\r\n', '\n')
        # This setup inserts routing overrides; existing rules/history must stay intact.
        matcher = difflib.SequenceMatcher(None, old.splitlines(), text.splitlines(), autojunk=False)
        assert all(tag in ('equal', 'insert') for tag, *_ in matcher.get_opcodes()), path
        checks['preserved_content'].append(str(path))

vault = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
policy = (vault / 'rules/agent-context-budget.md').read_text()
for term in ('fork_turns="none"', 'max 2 active children', 'read/check ledger', '## Skills', 'No measured usage reduction'):
    assert term in policy, term
assert len(paths) == 22 and len(checks['toml_profiles']) == 6
report = {'result': 'PASS', 'groups': {k: len(v) for k, v in checks.items()}, 'files': [str(p) for p in paths], 'not_verified': ['future agent behavior', 'actual usage savings', 'client profile reload']}
(work / 'report.json').write_text(json.dumps(report, indent=2), encoding='utf-8')
print(json.dumps({k: v for k, v in report.items() if k != 'files'}))
