from pathlib import Path

def replace(path, old, new):
    p = Path(path)
    data = p.read_bytes()
    a, b = old.encode(), new.encode()
    if data.count(a) != 1:
        raise RuntimeError(f'Expected one match in {path}: {old[:60]}')
    p.write_bytes(data.replace(a, b))

replace('assets/audit_calendar.js', "view: window.innerWidth < 700 ? 'agenda' : 'month'", "view: 'month'")
replace('assets/audit_calendar.js', "+ items.slice(0, 3).map(r => chip(r, date)).join('')", "+ (items.length ? '<span class=\"mobile-count\" aria-hidden=\"true\">' + items.length + ' ' + (items.length === 1 ? 'activity' : 'activities') + '</span>' : '') + items.slice(0, 3).map(r => chip(r, date)).join('')")
replace('assets/audit_calendar.js', "const empty = st.view !== 'week' && st.view !== 'year'", "const empty = st.view !== 'month' && st.view !== 'week' && st.view !== 'year'")
replace('assets/audit_calendar.css', '@container (max-width:700px){.mk .month2{min-width:700px}}', '@container (max-width:700px){.mk .month2{min-width:700px}}')
p = Path('assets/audit_calendar.css')
data = p.read_bytes()
newline = b'\r\n' if b'\r\n' in data else b'\n'
addition = '''
/* V2.779: fit the full month on phones; open a date for its complete list. */
.mk .mobile-count{display:none}
@media(max-width:700px){
.mk .month2{gap:3px}
.mk .day2{min-width:0;min-height:52px;padding:3px;gap:2px;align-items:center}
.mk .day2 .dh{justify-content:center}
.mk .day2 .ev,.mk .day2 .more,.mk .day2 .dots{display:none}
.mk .mobile-count{display:block;font-size:9px;line-height:1.15;text-align:center;overflow-wrap:anywhere;color:#29466f}
.mk .dow2{padding:2px 0;text-align:center;font-size:9px}
.mk .toolbar .row{gap:4px}
.mk .toolbar h2{min-width:0;font-size:16px}
.mk .toolbar .btn,.mk .seg button{min-height:44px}
.mk .seg{display:flex;width:100%}
.mk .seg button{flex:1;min-width:0;padding:7px 3px}
}
'''.strip('\n').encode().replace(b'\n', newline)
p.write_bytes(data + newline + addition + newline)
replace('audit_calendar.php', 'assets/audit_calendar.css?v=2.778', 'assets/audit_calendar.css?v=2.779')
replace('audit_calendar.php', 'assets/audit_calendar.js?v=2.778', 'assets/audit_calendar.js?v=2.779')
replace('audit_calendar.php', '<section id="acalCal"', '<!-- patch-v2.779 --><section id="acalCal"')
