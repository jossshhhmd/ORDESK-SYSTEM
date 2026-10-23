from pathlib import Path
p=Path('assets/audit_calendar.js')
text=p.read_bytes().decode('utf-8')
def once(a,b):
    global text
    assert text.count(a)==1,(a,text.count(a))
    text=text.replace(a,b)
once("esc(eventLabel(r)) + '</b>' + avs(r)","esc(compactLabel(r)) + '</b>'")
once("todayRows.map(r => r.b).join(', ')","todayRows.map(eventLabel).join('; ')")
once("'<div class=\"tray-item\"><div><b>' + esc(r.b)","'<div class=\"tray-item\"><div><b>' + esc(compactLabel(r))")
once("<dt>Assigned staff</dt><dd>' + esc(eventLabel(r)) + '</dd><dt>Inventory date</dt>","<dt>Assigned staff</dt><dd>' + esc(eventLabel(r)) + '</dd><dt>Company</dt><dd>' + esc(r.co || 'Not available') + '</dd><dt>Inventory date</dt>")
text=text.replace("r.pn.join(' / ') || 'Unassigned'","r.pn.join(' / ') || 'Unassigned Auditor'").replace("r.rn.join(' / ') || 'Unassigned'","r.rn.join(' / ') || 'Unassigned Auditor'")
p.write_bytes(text.encode('utf-8'))
