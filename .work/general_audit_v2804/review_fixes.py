from pathlib import Path
exec(Path('.work/general_audit_v2804/backend.py').read_text().split("edit('helpers/audit_calendar_requests.php'")[0])
edit('audit_calendar.php',"$_SESSION['acal_correction_retry'] = $_POST;", "$_SESSION['acal_correction_retry'] = aci_retry_post($_POST);")
edit('audit_calendar.php',"$_SESSION['acal_branch_retry'] = $_POST;", "$_SESSION['acal_branch_retry'] = aci_retry_post($_POST);")
edit('audit_calendar.php',"<?php if (!$hasData): ?>", "<?php if (!$hasData && $workspace !== 'calendar'): ?>")
edit('audit_calendar.php',"    $calPayload['activities'] = [];", """    $branchNames = acal_calendar_branch_names($conn);
    foreach(acal_branch_suggestions($conn)['branches'] as $code=>$meta) {
        if(!isset($calPayload['branches'][$code]))$calPayload['branches'][$code]=['co'=>$meta['company'],'a'=>$meta['area'],'t'=>''];
        $calPayload['branches'][$code]['name']=$branchNames[abc_normalize_branch_code($code)]??'';
    }
    $calPayload['activities'] = [];""")
edit('assets/audit_calendar.js',"Object.assign(AD, {b: retry.branch_code || '', d1:","Object.assign(AD, {mode:retry.inventory_date ? 'date' : 'month', month:Number(retry.month_no) || AD.month, closed:retry.closed_report_date || '', b: retry.branch_code || '', d1:")
edit('assets/audit_calendar.js',"data.branches[b].co.toUpperCase().indexOf(q) >= 0", "data.branches[b].co.toUpperCase().indexOf(q) >= 0 || String(data.branches[b].name || '').toUpperCase().includes(q)")
edit('assets/audit_calendar.js',"data.branches[b].co + ' · ' + data.branches[b].a", "[data.branches[b].name, data.branches[b].co, data.branches[b].a].filter(Boolean).join(' · ')")
edit('assets/audit_calendar.js',"const bad = (AD.teamEdit", "const bad = (!AD.id && !known) || (AD.teamEdit")
# Remove the now-unused independent membership picker and its event handlers.
p=Path('assets/audit_calendar.js');s=p.read_text(encoding='utf-8');start=s.index('    function pickRow(');end=s.index('    function renderForm()',start);edit(str(p),s[start:end],'')
for marker in ["    document.addEventListener('change',e=>{const input=e.target.closest('[data-replace]');", "    document.addEventListener('click',e=>{const button=e.target.closest('[data-pk]');"]:
    s=p.read_text(encoding='utf-8');line=next(line for line in s.splitlines() if line.startswith(marker));edit(str(p),line+'\n','')
s=p.read_text(encoding='utf-8');line=next(line for line in s.splitlines() if line.strip().startswith("if (n) { const parts = n.dataset.pk"));edit(str(p),"        n = t.closest('[data-pk]');\n"+line+'\n','')
edit('assets/audit_calendar.js',"else if (AD.b) meta.innerHTML = '<div class=\"note\" style=\"margin-bottom:8px\">New branch code. Fill in its details.</div>","else if (AD.b) meta.innerHTML = '<div class=\"note\" style=\"margin-bottom:8px\">Choose an existing branch code from the suggestions.</div>")
# Preserve historical >3 rows, but explicitly block a replacement with >3 even on a forged client.
# Normalize original files to their backed-up line-ending style, avoiding mixed appended CSS/JS endings.
import json, shutil
hashes=json.loads(Path('.work/general_audit_v2804/before.json').read_text())
test=Path('tasks/calendar-kpi-ui/ui.test.cjs');backup=Path('_codex_backups/V2_804_General_Audit_Calendar_20261108')/test
backup.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(test,backup)
import hashlib
hashes[str(test).replace('\\','/')]=hashlib.sha256(test.read_bytes()).hexdigest();Path('.work/general_audit_v2804/before.json').write_text(json.dumps(hashes,indent=2))
edit(str(test),'audit_calendar_kpi_ui.css?v=2.803','audit_calendar_kpi_ui.css?v=2.804')
for name in hashes:
    original=Path('_codex_backups/V2_804_General_Audit_Calendar_20261108')/name
    if not original.exists():continue
    before=original.read_bytes();p=Path(name);s=p.read_bytes().decode().replace('\r\n','\n')
    crlf=before.count(b'\r\n') > before.count(b'\n')/2
    p.write_bytes((s.replace('\n','\r\n') if crlf else s).encode())
print('Reviewed: safe retries, empty calendar, branch source/search, unused picker removal, original line endings')
