from pathlib import Path
import shutil

root = Path.cwd()
path = root / 'SPEC-general-audit-calendar.md'
backup = root / '_codex_backups/General_Audit_Calendar_Plan_20261108'
backup.mkdir(parents=True, exist_ok=True)
shutil.copy2(path, backup / path.name)
raw = path.read_bytes()
newline = '\r\n' if b'\r\n' in raw else '\n'
text = raw.decode('utf-8').replace('\r\n', '\n')
changes = {
    "Status: DRAFT — for John's approval. Author: Codex, 8 November 2026.": "Status: APPROVED by John, 8 November 2026 (\"Approve ko na bro\"). Author: Codex.",
    'Gate: Specify only. Plan, Tasks and implementation require separate approval.': 'Gate: Specify approved; technical Plan prepared for review at tasks/general-audit-calendar/plan.md. Plan, Tasks and implementation require separate approval.',
    'Individual on-site duties remain the proposed interpretation.': 'Individual on-site duties are included in the approved specification.',
    '2. Individual on-site duty selection remains proposed.': '2. The approved specification includes individual on-site duty selection.',
    'This revision records Audit answers, not final spec approval. Section label examples and unlimited-to-eligible-roster H.O. selection remain reviewable interpretations.': 'John approved the revised specification after confirming per-person remarks. Technical Plan includes the four section labels and H.O. selection through the eligible roster; additive storage design requires Plan/schema-scope approval.',
    'Next gate: John approves/revises this updated specification. Clarification is not final approval; stop before Plan.': 'Next gate: John reviews tasks/general-audit-calendar/plan.md. Do not prepare the separate Tasks checklist or implement until the appropriate approval.'
}
for old,new in changes.items():
    assert text.count(old) == 1, old
    text = text.replace(old,new)
path.write_bytes(text.replace('\n',newline).encode('utf-8'))
plan = (root/'tasks/general-audit-calendar/plan.md').read_text(encoding='utf-8')
assert 'Plan status: FOR REVIEW' in plan and 'maximum three groups' in plan
assert 'Status: APPROVED' in text and 'not final spec approval' not in text
print('Recorded spec approval; plan/document consistency assertions passed.')
