from pathlib import Path

def mod(path, edits):
    p=Path(path);data=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in data else '\n';data=data.replace('\r\n','\n')
    for a,b in edits:
        if data.count(a)!=1:raise RuntimeError(f'{path}: {data.count(a)} matches: {a[:100]}')
        data=data.replace(a,b,1)
    p.write_bytes(data.replace('\n',nl).encode('utf-8'))

mod('audit_calendar.php',[
    ("        } elseif ($action === 'create_ho_drawer') {", """        } elseif ($action === 'correct_activity') {
            $result = acx_save($conn, $_POST);
            acal_flash('success', $result === 'REMOVE' ? 'Activity removed.' : 'Activity updated.');
            $date = is_string($_POST['activity_date'] ?? null) ? $_POST['activity_date'] : '';
            if (!acd_valid_date($date)) $date = sprintf('%04d-01-01', max(2000, min(2100, $backYear)));
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
        } elseif ($action === 'create_ho_drawer') {"""),
    ("        if ($action === 'create_ho_drawer') {\n            $_SESSION['acal_ho_retry']", """        if ($action === 'correct_activity') {
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => max(2000, min(2100, $backYear))]);
        }
        if ($action === 'create_ho_drawer') {
            $_SESSION['acal_ho_retry']"""),
    ("<!-- patch-v2.779 --><section id=\"acalCal\"", "<!-- patch-v2.784-calendar-actions --><!-- patch-v2.779 --><section id=\"acalCal\""),
    ('assets/audit_calendar.js?v=2.783','assets/audit_calendar.js?v=2.784'),
])

p=Path('assets/audit_calendar.js');s=p.read_bytes().decode('utf-8').replace('\r\n','\n')
start=s.index("        if (r.kind === 'daily') {\n            show(",s.index('    function openRow(id)'))
end=s.index("        const isOpen = r.grp === 'OPEN';",start)
old=s[start:end]
new='''        if (r.kind === 'daily') {
            const actions = canReportManage ? '<div class="dfoot"><span class="grow"></span><button type="button" class="btn primary" data-daily-edit="' + esc(r.id) + '">Edit / Remove</button></div>' : '';
            show('<div class="dhead"><div><span class="pill gray">Daily activity</span><h2>' + esc(eventLabel(r)) + '</h2></div><button type="button" class="btn sm" data-close aria-label="Close details">Close ✕</button></div>'
                + '<div class="dbody"><dl class="dl"><dt>Date</dt><dd>' + esc(r.date) + '</dd><dt>Activity</dt><dd class="daily-text">' + esc(r.text) + '</dd><dt>Original staff label</dt><dd>' + esc(r.source_staff_name) + '</dd><dt>Assigned staff</dt><dd>' + esc(r.employee_id == null ? 'Unresolved (coordinator only)' : eventLabel(r)) + '</dd><dt>Source</dt><dd>' + esc(r.source_label || [r.source_sheet, r.source_cell].filter(Boolean).join(' · ')) + '</dd></dl></div>' + actions, false);
            return;
        }
'''
function='''    function editDaily(id) {
        const r = byId.get(String(id));
        if (!r || r.kind !== 'daily' || !canReportManage) return;
        const match = /^daily:(?:(native):)?(\\d+)$/.exec(String(r.id));
        if (!match) return;
        const options = (data.roster || []).map(person => '<option value="' + esc(person.id) + '"' + (String(person.id) === String(r.employee_id) ? ' selected' : '') + '>' + esc(personnelLabel(person.id)) + '</option>').join('');
        AD = null;
        show('<form method="post" action="audit_calendar.php" id="dailyCorrection" class="acal-form-drawer" style="display:flex;flex-direction:column;flex:1;min-height:0">' + data.csrf
            + '<input type="hidden" name="action" value="correct_activity"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="source_kind" value="' + (match[1] ? 'NATIVE' : 'IMPORTED') + '"><input type="hidden" name="source_id" value="' + esc(match[2]) + '"><input type="hidden" name="revision" value="' + esc(r.revision || '0') + '">'
            + '<div class="dhead"><div><h2>Edit daily activity</h2><div class="sub">The original source and history are kept.</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>'
            + '<div class="dbody"><div class="fsec"><div class="fld"><label for="corDate">Date</label><input id="corDate" data-focus type="date" name="activity_date" required min="2000-01-01" max="2100-12-31" value="' + esc(r.date) + '"></div>'
            + '<div class="fld"><label for="corStaff">Staff</label><select id="corStaff" name="employee_id" required><option value="">Select staff</option>' + options + '</select></div>'
            + '<div class="fld"><label for="corText">Activity</label><textarea id="corText" name="activity_text" maxlength="1000" rows="3" required>' + esc(r.text) + '</textarea></div></div>'
            + (r.native && /request/i.test(r.source_label || '') ? '<p class="note">This correction changes the Calendar entry; the original request and decision remain in history.</p>' : '') + '</div>'
            + '<div class="dfoot"><button type="submit" name="correction_action" value="REMOVE" class="btn danger sm" formnovalidate>Remove</button><span class="grow"></span><button type="button" class="btn" data-close>Cancel</button><button type="submit" name="correction_action" value="EDIT" class="btn primary">Save</button></div></form>', true);
    }
'''
mod('assets/audit_calendar.js',[
    (old,new),
    ('    function dateRange(r) {',function+'    function dateRange(r) {'),
    ("            if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }", "            if ((n = q('[data-daily-edit]'))) { editDaily(n.dataset.dailyEdit); return; }\n            if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }"),
    ("        if (e.target.id === 'acalDelForm' && !window.confirm", "        if (e.target.id === 'dailyCorrection' && e.submitter && e.submitter.value === 'REMOVE' && !window.confirm('Remove this activity from the Calendar? The original history will be kept.')) e.preventDefault();\n        if (e.target.id === 'acalDelForm' && !window.confirm"),
])
