from pathlib import Path

def change(path, edits):
    p = Path(path)
    original = p.read_bytes()
    data = original.decode('utf-8')
    newline = '\r\n' if '\r\n' in data else '\n'
    data = data.replace('\r\n', '\n')
    for old, new in edits:
        if data.count(old) != 1:
            raise RuntimeError(f'{path}: expected one match: {old[:80]!r}, found {data.count(old)}')
        data = data.replace(old, new, 1)
    p.write_bytes(data.replace('\n', newline).encode('utf-8'))

change('audit_calendar.php', [
    ("        } elseif ($action === 'upload_import') {", """        } elseif ($action === 'create_ho_drawer') {
            $count = acn_create_ho($conn, $_POST);
            acal_flash('success', 'Head Office saved for ' . $count . ' staff.');
            $date = (string) ($_POST['activity_date'] ?? '');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
        } elseif ($action === 'upload_import') {"""),
    ("        if ($action === 'save_entry') {\n            $failId", """        if ($action === 'create_ho_drawer') {
            $_SESSION['acal_ho_retry'] = [
                'activity_date' => is_string($_POST['activity_date'] ?? null) ? substr($_POST['activity_date'], 0, 10) : '',
                'time_text' => is_string($_POST['time_text'] ?? null) ? mb_substr($_POST['time_text'], 0, 40) : '',
                'staff_ids' => array_slice(array_values(array_filter((array) ($_POST['staff_ids'] ?? []), fn($id) => is_string($id) && ctype_digit($id))), 0, 100),
                'request_key' => is_string($_POST['request_key'] ?? null) ? substr($_POST['request_key'], 0, 64) : '',
            ];
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => $backYear, 'ho' => 1]);
        }
        if ($action === 'save_entry') {
            $failId"""),
    ("    $calPayload['csrf'] = csrf_field();", """    $calPayload['csrf'] = csrf_field();
    $calPayload['canHeadOffice'] = $canManage && af_coordinator();
    $calPayload['hoRetry'] = $_SESSION['acal_ho_retry'] ?? null;
    unset($_SESSION['acal_ho_retry']);
    $calPayload['hoKey'] = bin2hex(random_bytes(32));"""),
    ("'date' => preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : ''];", "'date' => preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : '', 'ho' => !empty($_GET['ho']) ? 1 : 0];"),
])

change('assets/audit_calendar.js', [
    ("<a class=\"tab\" href=\"audit_time_off.php?view=ho\">Head Office activity</a>", "<button type=\"button\" class=\"tab\" data-ho>Head Office activity</button>"),
    ("    function pickRow(key) {", """    function openHeadOffice(retry) {
        if (!data.canHeadOffice) return;
        const date = (retry && retry.activity_date) || (AD && AD.d1) || st.sel || TODAY;
        const key = retry && /^[a-f0-9]{64}$/.test(retry.request_key || '') ? retry.request_key : data.hoKey;
        const selected = new Set((retry && retry.staff_ids) || staffFilter);
        AD = null;
        const staff = (data.roster || []).map(r => '<label class="chk"><input type="checkbox" name="staff_ids[]" value="' + esc(r.id) + '"' + (selected.has(String(r.id)) ? ' checked' : '') + '> ' + esc(personnelLabel(r.id)) + '</label>').join('');
        show('<form method="post" action="audit_calendar.php" class="acal-form-drawer" style="display:flex;flex-direction:column;flex:1;min-height:0">' + data.csrf
            + '<input type="hidden" name="action" value="create_ho_drawer"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="request_key" value="' + esc(key) + '">'
            + '<div class="dhead"><div><h2>Add schedule</h2><div class="sub">Schedule Head Office work for your team.</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>'
            + '<div class="dbody"><nav class="tabs" aria-label="Schedule type"><button type="button" class="tab" data-branch>Branch inventory</button><span class="tab active">Head Office activity</span></nav>'
            + '<div class="fsec"><div class="fld"><label for="hoDate">Date</label><input id="hoDate" data-focus type="date" name="activity_date" min="2000-01-01" max="2100-12-31" required value="' + esc(date) + '"></div><div class="fld"><label for="hoTime">Time (optional)</label><input id="hoTime" name="time_text" maxlength="40" placeholder="For example, 8-5" value="' + esc((retry && retry.time_text) || '') + '"></div></div>'
            + '<fieldset class="fsec"><legend>Staff</legend>' + (staff || '<p class="note">No active staff available.</p>') + '</fieldset><p class="note">Existing daily activities or dated branch assignments must be resolved before saving. Check month-only assignments with your team.</p></div>'
            + '<div class="dfoot"><span class="grow"></span><button type="button" class="btn" data-close>Cancel</button><button type="submit" class="btn primary"' + (staff ? '' : ' disabled') + '>Save Head Office</button></div></form>', true);
    }
    function pickRow(key) {"""),
    ("            if (q('[data-close]')) { hide(); return; }", """            if (q('[data-close]')) { hide(); return; }
            if (q('[data-ho]')) { openHeadOffice(); return; }
            if (q('[data-branch]')) { openForm({}); return; }"""),
    ("    if (canManage && open.add) openForm({date: open.date || ''});", "    if (canManage && open.ho) openHeadOffice(data.hoRetry);\n    else if (canManage && open.add) openForm({date: open.date || ''});"),
])
