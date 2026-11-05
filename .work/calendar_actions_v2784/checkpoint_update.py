from pathlib import Path
p = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md')
data = p.read_bytes()
old = b'TC actions, correction schema, Undo/re-import/request integrity and full checks remain unfinished.'
new = (b'John confirmed imported entries are in scope. Additive migration draft '
       b'migrations/audit_calendar_activity_corrections.sql created but not applied or verified; '
       b'TC actions, integration, Undo/re-import/request integrity and full checks remain unfinished.')
if data.count(old) != 1:
    raise RuntimeError('Checkpoint drift; no write')
p.write_bytes(data.replace(old, new, 1))
