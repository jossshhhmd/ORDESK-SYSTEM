from pathlib import Path
root=Path.cwd()
def edit(path,fn):
 p=root/path; raw=p.read_bytes(); s=raw.decode('utf-8'); out=fn(s); assert out!=s,path; p.write_bytes(out.encode('utf-8'))
def js(s):
 nl='\r\n' if '\r\n' in s else '\n'
 s=s.replace('function editDaily(id) {','function editDaily(id, fieldsOnly) {',1)
 needle="        const currentMissing = r.employee_id != null"
 s=s.replace(needle,"        if (!fieldsOnly) { openForm({activity: id, date: r.date}); return; }"+nl+needle,1)
 s=s.replace("<h2>Edit daily activity</h2>","<h2>Edit schedule</h2>",1)
 needle="+ '<div class=\"dbody\"><div class=\"fsec\"><div class=\"fld\"><label for=\"corDate\">"
 replacement="+ '<div class=\"dbody\"><nav class=\"tabs\" aria-label=\"Schedule type\"><button type=\"button\" class=\"tab\" data-daily-branch=\"' + esc(r.id) + '\">Branch inventory</button><span class=\"tab active\">Daily / Head Office activity</span></nav><div class=\"fsec\"><div class=\"fld\"><label for=\"corDate\">"
 assert needle in s;s=s.replace(needle,replacement,1)
 s=s.replace("const preset = staffFilter.filter(id => roster.has(id));", "const activity = o.activity ? byId.get(String(o.activity)) : null;"+nl+"        const preset = activity && activity.employee_id && roster.has(String(activity.employee_id)) ? [String(activity.employee_id)] : staffFilter.filter(id => roster.has(id));",1)
 s=s.replace('AD = {pool: pool, id:', 'AD = {activity: activity, pool: pool, id:',1)
 s=s.replace("(edit ? 'Edit schedule' : 'Add schedule')", "(edit || AD.activity ? 'Edit schedule' : 'Add schedule')",1)
 s=s.replace("+ (!edit ? '<nav", "+ (AD.activity ? '<nav class=\"tabs\" aria-label=\"Schedule type\"><span class=\"tab active\">Branch inventory</span><button type=\"button\" class=\"tab\" data-daily-fields=\"' + esc(AD.activity.id) + '\">Daily / Head Office activity</button></nav><p class=\"note\">Choose a branch to replace this daily activity with an inventory schedule. The original activity and history are kept. Cancel leaves it unchanged.</p>' : '')"+nl+"            + (!edit && !AD.activity ? '<nav",1)
 needle="+ staffFilter.map(id => '<input"
 repl="+ (AD.activity ? '<input type=\"hidden\" name=\"convert_activity\" value=\"1\"><input type=\"hidden\" name=\"source_kind\" value=\"' + (AD.activity.native ? 'NATIVE' : 'IMPORTED') + '\"><input type=\"hidden\" name=\"source_id\" value=\"' + esc(AD.activity.id.split(':').pop()) + '\"><input type=\"hidden\" name=\"revision\" value=\"' + esc(AD.activity.revision || '0') + '\">' : '')"+nl+"            + staffFilter.map(id => '<input"
 assert needle in s;s=s.replace(needle,repl,1)
 s=s.replace("(edit ? '' : '<button type=\"submit\" class=\"btn\" name=\"again\"", "(edit || AD.activity ? '' : '<button type=\"submit\" class=\"btn\" name=\"again\"",1)
 needle="            if (q('[data-ho]'))"
 s=s.replace(needle,"            if ((n = q('[data-daily-fields]'))) { editDaily(n.dataset.dailyFields, true); return; }"+nl+"            if ((n = q('[data-daily-branch]'))) { editDaily(n.dataset.dailyBranch); return; }"+nl+needle,1)
 needle="            // an unticked"
 s=s.replace(needle,"            if (AD.activity && !window.confirm('Replace this daily activity with the branch inventory shown? The original activity and its history will be kept.')) { e.preventDefault(); return; }"+nl+needle,1)
 return s
def php(s):
 nl='\r\n' if '\r\n' in s else '\n'
 needle='                $existing=$entryId>0 ?'
 s=s.replace(needle,"                $converting=isset($_POST['convert_activity']);"+nl+"                if($converting) {"+nl+"                    if($entryId!==0 || ($_POST['convert_activity']??null)!=='1')throw new RuntimeException('Invalid schedule conversion.',422);"+nl+"                    acx_save($conn,array_merge($_POST,['correction_action'=>'REMOVE']));"+nl+"                }"+nl+needle,1)
 needle='                return $id;'+nl+'            });'+nl+"            acal_flash('success', $entryId"
 replacement="                if($converting)acal_log($conn,'ACTIVITY_CONVERT','Source '.($_POST['source_kind']??'').':'.($_POST['source_id']??'').'; revision '.($_POST['revision']??'').' replaced by inventory #'.$id,$id,$userId,$userName);"+nl+needle
 assert needle in s;s=s.replace(needle,replacement,1)
 return s.replace('audit_calendar.js?v=2.784','audit_calendar.js?v=2.785').replace('<!-- patch-v2.784-calendar-actions -->','<!-- patch-v2.785-calendar-edit --><!-- patch-v2.784-calendar-actions -->')
edit('assets/audit_calendar.js',js);edit('audit_calendar.php',php)
