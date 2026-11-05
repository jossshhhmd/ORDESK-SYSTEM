from pathlib import Path

root = Path(__file__).resolve().parents[2]
def edit(name, changes):
    path = root / name
    raw = path.read_bytes()
    newline = '\r\n' if b'\r\n' in raw else '\n'
    text = raw.decode('utf-8').replace('\r\n', '\n')
    if name == 'helpers/audit_calendar.php' and 'acn_lock($conn);' in text:
        return
    if name == 'audit_calendar.php' and 'acn_inventory_guard($conn,$id);' in text:
        return
    for old, new in changes:
        if name == 'helpers/audit_calendar_daily.php' and old == "return aper_tx($conn,function()use($conn,$id,$audit) {\n        $batch=":
            assert text.count(old) == 2
            text = text.replace(old, new)
            continue
        assert text.count(old) == 1, (name, old[:100], text.count(old))
        text = text.replace(old, new, 1)
    path.write_bytes(text.replace('\n', newline).encode('utf-8'))

edit('helpers/audit_calendar.php', [
    ('require_once __DIR__."/audit_personnel.php";', 'require_once __DIR__."/audit_personnel.php";\nrequire_once __DIR__."/audit_calendar_requests.php";'),
    ('        $year=(int)$year;\n        aper_query($conn, "SELECT id FROM audit_cal_inventories', '        acn_lock($conn);\n        $year=(int)$year;\n        aper_query($conn, "SELECT id FROM audit_cal_inventories'),
    ("        $branch = strtoupper(trim((string) ($post['branch_code'] ?? '')));", "        $branch = strtoupper(trim((string) ($post['branch_code'] ?? '')));\n        if (in_array($branch, ['H.O', 'H.O.', 'HEAD OFFICE'], true)) throw new InvalidArgumentException('Use Head Office activity instead of a branch inventory.');"),
])
edit('audit_calendar.php', [
    ('function()use($conn,$entryId,$entryYear,$userId,$userName,&$row){\n                $existing=', 'function()use($conn,$entryId,$entryYear,$userId,$userName,&$row){\n                acn_lock($conn);\n                $existing='),
    ('                aper_calendar_save($conn,$id,$assignment);', '                aper_calendar_save($conn,$id,$assignment);\n                acn_inventory_guard($conn,$id);'),
    ('<!-- patch-v2.782 -->', '<!-- patch-v2.782 --><!-- patch-v2.783-head-office-requests -->'),
    ('assets/audit_calendar.js?v=2.779', 'assets/audit_calendar.js?v=2.783'),
    ('assets/audit_field_operations.js?v=2.782', 'assets/audit_field_operations.js?v=2.783'),
    ('<?php if($personnelEmpty && af_coordinator()):?>', '<nav class="af-nav" aria-label="Head Office and requests"><a href="audit_time_off.php?view=mine">My RD/Leave Requests</a><?php if (af_report_coordinator() && $canManage): ?><a href="audit_time_off.php?view=review">TC Review</a><?php endif; ?><?php if (af_coordinator() && $canManage): ?><a href="audit_time_off.php?view=ho">Head Office</a><?php endif; ?></nav>\n<?php if($personnelEmpty && af_coordinator()):?>'),
    ('<div class="panel">\n    <?php if (!$canEditThis): ?>', '<div class="panel">\n    <?php if ($canManage && empty($entry[\'id\'])): ?><p><a class="btn" href="audit_time_off.php?view=ho">Add Head Office activity</a></p><?php endif; ?>\n    <?php if (!$canEditThis): ?>'),
])
edit('helpers/audit_calendar_daily.php', [
    ("return aper_tx($conn,function()use($conn,$id,$mappings,$ackUnresolved,$audit) {\n        $batch=", "return aper_tx($conn,function()use($conn,$id,$mappings,$ackUnresolved,$audit) {\n        acn_lock($conn);\n        $batch="),
    ("        $classified=acd_classify($conn,$rows,true);", "        acn_import_guard($conn,$rows);\n        $classified=acd_classify($conn,$rows,true);"),
    ("return aper_tx($conn,function()use($conn,$id,$audit) {\n        $batch=", "return aper_tx($conn,function()use($conn,$id,$audit) {\n        acn_lock($conn);\n        $batch="),
    ("    return acd_payload(aper_query($conn,'SELECT a.*,d.full_name directory_name FROM audit_cal_daily_activities a LEFT JOIN audit_directory d ON d.id=a.employee_id WHERE '.implode(' AND ',$where).' ORDER BY a.activity_date,a.source_staff_name,a.id',$values));", "    $rows=acd_payload(aper_query($conn,'SELECT a.*,d.full_name directory_name FROM audit_cal_daily_activities a LEFT JOIN audit_directory d ON d.id=a.employee_id WHERE '.implode(' AND ',$where).' ORDER BY a.activity_date,a.source_staff_name,a.id',$values));\n    $native=acn_daily_rows($conn,sprintf('%04d-01-01',$year),sprintf('%04d-01-01',$year+1),array_values(array_filter($employeeIds,fn($id)=>is_scalar($id)&&ctype_digit((string)$id)&&(int)$id>0)),$q);\n    if($months)$native=array_values(array_filter($native,fn($r)=>in_array((int)substr($r['date'],5,2),array_map('intval',$months),true)));\n    $rows=array_merge($rows,$native);usort($rows,fn($a,$b)=>[$a['date'],$a['staff_name'],$a['id']]<=>[$b['date'],$b['staff_name'],$b['id']]);return $rows;"),
    ("    return acd_payload(aper_query($conn,'SELECT a.*,d.full_name directory_name FROM audit_cal_daily_activities a LEFT JOIN audit_directory d ON d.id=a.employee_id WHERE a.employee_id=? AND a.activity_date>=? AND a.activity_date<? ORDER BY a.activity_date,a.id',[$employee,$from,$to]));", "    $rows=acd_payload(aper_query($conn,'SELECT a.*,d.full_name directory_name FROM audit_cal_daily_activities a LEFT JOIN audit_directory d ON d.id=a.employee_id WHERE a.employee_id=? AND a.activity_date>=? AND a.activity_date<? ORDER BY a.activity_date,a.id',[$employee,$from,$to]));\n    $rows=array_merge($rows,acn_daily_rows($conn,$from,$to,[$employee]));usort($rows,fn($a,$b)=>[$a['date'],$a['id']]<=>[$b['date'],$b['id']]);return $rows;"),
    ("    return array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT YEAR(activity_date) y FROM audit_cal_daily_activities ORDER BY y DESC'),'y'));", "    $years=array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT YEAR(activity_date) y FROM audit_cal_daily_activities ORDER BY y DESC'),'y'));\n    if(acn_ready($conn))$years=array_merge($years,array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT YEAR(activity_date) y FROM audit_cal_native_daily'),'y')));\n    $years=array_values(array_unique($years));rsort($years);return $years;"),
])
edit('assets/audit_calendar.js', [
    ("'<div class=\"dbody\">'\n            + '<div class=\"fsec\"><h4><i>1</i>Branch", "'<div class=\"dbody\">'\n            + (!edit ? '<nav class=\"tabs\" aria-label=\"Schedule type\"><span class=\"tab active\">Branch inventory</span><a class=\"tab\" href=\"audit_time_off.php?view=ho\">Head Office activity</a></nav>' : '')\n            + '<div class=\"fsec\"><h4><i>1</i>Branch"),
    ("            if (known) meta.innerHTML", "            if (['H.O','H.O.','HEAD OFFICE'].includes(AD.b.trim().toUpperCase())) meta.innerHTML = '<p class=\"note\">For Head Office work, <a href=\"audit_time_off.php?view=ho\">add a Head Office activity</a>.</p>';\n            else if (known) meta.innerHTML"),
    ("esc(r.source_sheet + ' · ' + r.source_cell)", "esc(r.source_label || [r.source_sheet, r.source_cell].filter(Boolean).join(' · '))"),
    ("</dl><p class=\"note\">Read-only imported daily activity.</p></div>', false);", "</dl><p class=\"note\">' + (r.native ? 'Saved daily activity.' : 'Read-only imported daily activity.') + '</p></div>', false);"),
])
edit('assets/audit_field_operations.js', [
    ("esc(row.source_sheet + ' · ' + row.source_cell)", "esc(row.source_label || [row.source_sheet, row.source_cell].filter(Boolean).join(' · '))"),
])
edit('helpers/audit_field_view.php', [
    ("<?=acal_h($activity['source_sheet'].' · '.$activity['source_cell'])?>", "<?=acal_h($activity['source_label']??implode(' · ',array_filter([$activity['source_sheet'],$activity['source_cell']])))?>"),
])
print('Integrated six existing files; original line endings preserved.')
