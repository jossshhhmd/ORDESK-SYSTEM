from pathlib import Path
def mod(path, edits):
    p=Path(path);s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
    for a,b in edits:
        if s.count(a)!=1:raise RuntimeError(path+' '+str(s.count(a)))
        s=s.replace(a,b,1)
    p.write_bytes(s.replace('\n',nl).encode('utf-8'))
mod('helpers/audit_calendar_requests.php',[
    ("if((int)$row['employee_id']===$id || ($row['employee_id']===null && acd_staff_key($row['source_staff_name'])===acd_staff_key($person['full_name'])))", "if((int)$row['employee_id']===$id || ($row['kind_code']==='IMPORTED' && acd_staff_key($row['correction_id']!==null?$row['employee_name']:$row['source_staff_name'])===acd_staff_key($person['full_name'])))"),
    ("($current['employee_id']===null && $row['staff_key']===acd_staff_key($current['source_staff_name']))", "($current['employee_id']===null && ($row['staff_key']??acd_staff_key($row['staff_name']))===acd_staff_key($current['source_staff_name'])) || ($current['kind_code']==='NATIVE' && acd_staff_key($row['staff_name'])===acd_staff_key($current['employee_name']))"),
])
mod('audit_calendar.php',[("        acal_flash('error', $e->getMessage());", "        $safeError = in_array($action, ['correct_activity', 'create_ho_drawer'], true) && !in_array($e->getCode(), [403, 404, 409, 422, 503], true) ? 'Could not save the activity. Please retry or contact your Audit Coordinator.' : $e->getMessage();\n        acal_flash('error', $safeError);")])
mod('assets/audit_calendar.js',[("\n+ '<div class=\"fsec\"><div class=\"fld\"><label for=\"hoDate\">Date</label>","\n            + '<div class=\"fsec\"><div class=\"fld\"><label for=\"hoDate\">Date</label>")])
