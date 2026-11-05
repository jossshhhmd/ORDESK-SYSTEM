from pathlib import Path

vault = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
entry = ('- **In progress (5 Nov 2026, Codex):** John approved TC-only Calendar daily activity edit/remove, '
         'same-drawer Head Office form, technical plan, tasks and additive correction-history SQL (delivery only; '
         'no database application). Partial local H.O drawer edits in audit_calendar.php and assets/audit_calendar.js; '
         'not packaged, not deployed, not functionally verified. PHP/JS syntax and static wiring check passed. '
         'Backup: _codex_backups/V2_784_Calendar_Actions_20261105. TC actions, correction schema, '
         'Undo/re-import/request integrity and full checks remain unfinished. Exact working files: '
         'SPEC-calendar-activity-actions.md, PLAN-calendar-activity-actions.md, tasks/calendar-activity-actions/todo.md, '
         '.work/calendar_actions_v2784/. Latest completed app patch remains V2.783 local/packaged; hosting baseline unknown. '
         'Next: finish and verify correction design, integrate and package; no live DB or deployment. Graphify pending.\n\n')
path = vault / 'NEXT.md'
raw = path.read_bytes()
nl = b'\r\n' if b'\r\n' in raw else b'\n'
marker = b'## Latest actual state'
pos = raw.find(marker)
if pos < 0 or b'In progress (5 Nov 2026, Codex):' in raw:
    raise RuntimeError('Checkpoint marker missing or entry already exists; no write')
end = raw.find(nl, pos)
if end < 0:
    raise RuntimeError('Checkpoint heading incomplete; no write')
encoded = entry.replace('\n', nl.decode()).encode('utf-8')
path.write_bytes(raw[:end + len(nl)] + nl + encoded + raw[end + len(nl):].lstrip(b'\r\n'))
