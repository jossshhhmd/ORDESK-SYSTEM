from pathlib import Path
import shutil

vault = Path.home() / 'Desktop/ORDESK-Vault'
backup = Path.cwd() / '_codex_backups/General_Audit_Calendar_Per_Person_Remarks_20261108'
for rel in ['NEXT.md', '00_INDEX.md', 'plans/general-audit-calendar-spec.md']:
    path = vault / rel
    dest = backup / rel
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, dest)
    text = path.read_bytes().decode('utf-8')
    text = text.replace('Remaining: shared team remarks versus separate required remarks per person.', 'Resolved by John: separate required remarks for each selected person in both H.O. and on-site assignments, linked by employee ID and reflected as that person\'s instructions in their own calendar.')
    text = text.replace('Next: resolve remarks scope and approve/revise spec.', 'Next: John approves/revises the updated specification; do not begin Plan yet.')
    if rel.startswith('plans/'):
        text += '\r\n## 8 Nov 2026 - Per-person remarks confirmed by John\r\nSeparate required remarks per selected employee for H.O. and on-site; no shared team instruction field for this new flow. Each own calendar receives the matching employee-specific instructions. Entire selection validates/saves atomically; reject blank selected-person remarks and injected unselected IDs. Storage/migration need is for Plan, with schema approval retained. Canonical spec updated and consistency assertions passed. Final spec approval pending, then separate Plan gate. No application edits, runtime tests, browser, package or deploy. Graphify registration/extraction/refresh/export pending.\r\n'
    path.write_bytes(text.encode('utf-8'))
print('Saved per-person remarks decision in vault/checkpoint/INDEX; spec approval pending.')
