from pathlib import Path

root = Path(__file__).resolve().parents[2]
path = root / 'assets/audit_calendar.js'
text = path.read_bytes().decode('utf-8')
newline = '\r\n' if '\r\n' in text else '\n'
text = text.replace('\r\n', '\n')

def once(old, new):
    global text
    assert text.count(old) == 1, (old, text.count(old))
    text = text.replace(old, new)

once("    const chipTitle = r => r.b", "    // V2.702: real assignment names lead every event; branch context stays in details/tooltips.\n    const eventLabel = r => r.names.join(' / ') || 'Unassigned';\n    const chipTitle = r => eventLabel(r) + ' · ' + (r.bn ? r.bn + ' (' + r.b + ')' : r.b)")
once("esc(r.b) + part", "esc(eventLabel(r)) + part")
once("<div class=\"row2\"><b>' + esc(r.b)", "<div class=\"row2\"><b>' + esc(eventLabel(r))")
insert = """    function listEvent(r) {
        return '<button type="button" class="chip s-' + r.grp + ' t-' + r.ty + '" data-i="' + r.id + '" title="' + esc(chipTitle(r)) + '">' + esc(eventLabel(r)) + ' — ' + esc(LABEL[r.st] || r.st) + '</button>';
    }
"""
once('    function toast(text) {', insert + '    function toast(text) {')
lines = text.splitlines(keepends=True)
count = 0
for i, line in enumerate(lines):
    if "items.map(r => '<button type=\"button\" class=\"chip s-'" in line:
        start = line.index('items.map(r =>')
        end = line.index(".join('')", start)
        lines[i] = line[:start] + 'items.map(listEvent)' + line[end:]
        count += 1
assert count == 2, count
text = ''.join(lines)
once("'<dl class=\"dl\"><dt>Inventory date</dt>", "'<dl class=\"dl\"><dt>Branch name</dt><dd>' + esc(r.bn || 'Not available') + '</dd><dt>Branch code</dt><dd>' + esc(r.b) + '</dd><dt>Assigned staff</dt><dd>' + esc(eventLabel(r)) + '</dd><dt>Inventory date</dt>")
once("esc(r.p || '—')", "esc(r.pn.join(' / ') || 'Unassigned')")
once("esc(r.rp || '—')", "esc(r.rn.join(' / ') || 'Unassigned')")
path.write_bytes(text.replace('\n', newline).encode('utf-8'))

for rel, old, new in [
    ('ARCHITECTURE.md', '## V2.646 Audit Calendar - Report tab and importer', '''## V2.702 Audit Calendar assigned staff display
Calendar event labels use the distinct assigned physical/reporting staff names. acal_calendar_payload prefers explicit employee-ID assignment name_snapshot values (including former staff); blank snapshots may resolve only through the exact ACTIVE Directory ID, otherwise saved historical schedule names are retained. No automatic identity matching or assignment writes. Optional full branch names are read from the existing Audit branch catalog master-table candidates; missing/conflicting names stay unavailable. Click details show Branch name, Branch code, Assigned staff, Physical count and Reporting. Month/Week/Agenda/day lists share assignment labels; Year remains a density overview with the same day details. Schema, filters, permissions, Schedule/Report and save/import flows are unchanged.

## V2.646 Audit Calendar - Report tab and importer'''),
    ('DESIGN.md', '## V2.668 - Measured report inner budgets', '''## V2.702 - Audit Calendar staff labels (23 October 2026)
Month, Week, Agenda and opened-day event lists lead with the saved assigned staff names (physical then reporting, deduplicated), or Unassigned when absent. Month names wrap rather than ellipsize; status/type styles, multi-day indicators and +N more remain. Hover retains names and branch context; clicking opens explicit Branch name, Branch code, Assigned staff, Physical count and Reporting fields. Missing full branch names read Not available rather than an invented expansion. Year keeps the existing density grid and opens the same staff-first day list.

## V2.668 - Measured report inner budgets''')]:
    p = root / rel
    raw = p.read_bytes().decode('utf-8')
    assert raw.count(old) == 1
    p.write_bytes(raw.replace(old, new.replace('\n', '\r\n') if '\r\n' in raw else new).encode('utf-8'))

print('Updated Calendar labels, click details and scoped architecture/design notes.')
