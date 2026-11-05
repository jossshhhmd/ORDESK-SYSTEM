from pathlib import Path
def mod(path,a,b):
    p=Path(path);s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
    if s.count(a)!=1:raise RuntimeError(path+' '+str(s.count(a)))
    p.write_bytes(s.replace(a,b,1).replace('\n',nl).encode('utf-8'))
mod('helpers/audit_calendar_daily.php',"    $years=array_values(array_unique($years));rsort($years);return $years;", "    acx_require_ready($conn);\n    $years=array_merge($years,array_map('intval',array_column(aper_query($conn,\"SELECT DISTINCT YEAR(activity_date) y FROM audit_cal_activity_corrections WHERE action='EDIT'\"),'y')));\n    $years=array_values(array_unique($years));rsort($years);return $years;")
mod('helpers/audit_calendar_requests.php',"if($row['employee_id']!==null&&in_array((int)$row['employee_id'],$staff,true))throw new RuntimeException('Inventory assignment conflicts with a daily activity on '","if(($row['kind_code']==='NATIVE'||$row['correction_id']!==null)&&$row['employee_id']!==null&&in_array((int)$row['employee_id'],$staff,true))throw new RuntimeException('Inventory assignment conflicts with a daily activity on '")
mod('assets/audit_calendar.js',"        const options = (data.roster || []).map(person =>", "        const currentMissing = r.employee_id != null && !roster.has(String(r.employee_id));\n        const options = (currentMissing ? '<option value=\"' + esc(r.employee_id) + '\" selected>' + esc(r.staff_name) + ' (inactive)</option>' : '') + (data.roster || []).map(person =>")
