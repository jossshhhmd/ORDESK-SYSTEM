from pathlib import Path

def edit(path, changes):
    p = Path(path)
    with p.open(encoding='utf-8', newline='') as f:
        text = f.read()
    for old, new in changes:
        if text.count(old) != 1:
            raise ValueError(f'{path}: expected one occurrence: {old[:100]!r}, got {text.count(old)}')
        text = text.replace(old, new, 1)
    with p.open('w', encoding='utf-8', newline='') as f:
        f.write(text)

js = Path('assets/audit_calendar.js').read_text(encoding='utf-8')
start = js.index('    const chipTitle =')
end = js.index('    function toast(', start)
old = js[start:end]
new = '''    const safeActivity = r => {
        if (r.kind !== 'daily') return '';
        const text = r.text || '';
        if (/\\bleave\\b/i.test(text)) return 'Leave';
        if (/\\b(?:rd|rest\\s*day)\\b/i.test(text)) return 'Rest Day';
        return /^\\s*H\\.?O\\.?\\s*(?:\\d{1,2}\\s*[-–]\\s*\\d{1,2})?\\s*$/i.test(text) ? text : '';
    };
    const chipTitle = r => eventLabel(r) + (safeActivity(r) ? ' · ' + safeActivity(r) : '');
    function chip(r, d) {
        const part = r.days.length > 1 ? ' ' + (r.days.indexOf(d) + 1) + '/' + r.days.length : '';
        return '<button type="button" class="ev t-' + r.ty + (r.st === 'TODAY' ? ' sT' : '') + '" style="--c:' + STC[r.grp] + '" data-d="' + esc(d) + '" title="' + esc(chipTitle(r)) + '"><span class="b">' + esc(compactLabel(r)) + part + (r.kind === 'daily' ? '<small class="daily-source">Daily activity</small><span class="daily-text">' + esc(safeActivity(r)) + '</span>' : '') + '</span>' + (r.st === 'LATE' ? '<i class="tag" aria-label="Late">!</i>' : '') + '</button>';
    }
    function listEvent(r, details) {
        return '<button type="button" class="chip s-' + r.grp + ' t-' + r.ty + '" ' + (details ? 'data-i="' + esc(r.id) + '"' : 'data-d="' + esc(r.days[0]) + '"') + ' title="' + esc(chipTitle(r)) + '">' + esc(eventLabel(r)) + ' — ' + esc(LABEL[r.st] || r.st) + (r.kind === 'daily' ? '<span class="daily-text">' + esc(details ? r.text : safeActivity(r)) + '</span>' : '') + '</button>';
    }
'''
changes = [
    (old, new),
    ('data-i="\' + esc(r.id) + \'" title="\' + esc(chipTitle(r)) + \'"><div class="row2"><b>', 'data-d="\' + esc(date) + \'" title="\' + esc(chipTitle(r)) + \'"><div class="row2"><b>'),
    ("esc(r.text) + '</span>' : '<small>' + esc(r.co) + (r.t ? ' · ' + esc(r.t) : '') + '</small>'", "esc(safeActivity(r)) + '</span>' : ''"),
    ('items.map(listEvent).join(\'\') + \'</div></div>\';', "items.map(r => listEvent(r, false)).join('') + '</div></div>';"),
    ("items.map(listEvent).join('') || '<div class=\"note\">No inventory or daily activity on this day.</div>'", "items.map(r => listEvent(r, true)).join('') || '<div class=\"note\">No inventory or daily activity on this day.</div>'"),
    ("esc([r.a, r.co, r.t].filter(Boolean).join(' · '))", "esc(r.a || '')"),
    ("        auditors();\n        rail();", "        rail();"),
]
# Preserve the existing newline style by matching in the original file.
with Path('assets/audit_calendar.js').open(encoding='utf-8', newline='') as f: original = f.read()
newline = '\r\n' if '\r\n' in original[:2000] else '\n'
edit('assets/audit_calendar.js', [(a.replace('\n',newline), b.replace('\n',newline)) for a,b in changes])
