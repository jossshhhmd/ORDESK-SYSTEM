from pathlib import Path
p=Path('assets/audit_calendar.js')
raw=p.read_bytes(); text=raw.decode('utf-8'); old="const bad = !AD.b || (AD.mode === 'date' && !days.length);"
assert text.count(old)==1
p.write_bytes(text.replace(old,"const bad = !AD.b || ['H.O','H.O.','HEAD OFFICE'].includes(AD.b.trim().toUpperCase()) || (AD.mode === 'date' && !days.length);").encode('utf-8'))
print('Head Office branch save disabled; server validation retained.')
