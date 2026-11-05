from pathlib import Path

def modify(path, edits):
    p=Path(path); data=p.read_bytes().decode('utf-8'); nl='\r\n' if '\r\n' in data else '\n'; data=data.replace('\r\n','\n')
    for old,new in edits:
        if data.count(old)!=1: raise RuntimeError(f'{path}: {data.count(old)} matches for {old[:70]!r}')
        data=data.replace(old,new,1)
    p.write_bytes(data.replace('\n',nl).encode('utf-8'))

p=Path('helpers/audit_calendar_daily.php'); s=p.read_bytes().decode('utf-8').replace('\r\n','\n')
start=s.index('function acd_calendar_rows('); end=s.index('function acd_years(',start)
old=s[start:end]
new='''function acd_calendar_rows($conn,$year,array $months=[],array $employeeIds=[],string $q='') {
    if(!(ordesk_is_admin()||ordesk_can_manage_audit_personnel()))throw new RuntimeException('Audit coordinator access required.',403);
    if($year<2000||$year>2100)throw new RuntimeException('Invalid daily Calendar year.');acd_require_ready($conn);
    $out=[];
    foreach(acx_rows($conn,sprintf('%04d-01-01',$year),sprintf('%04d-01-01',$year+1)) as $row) {
        if($months&&!in_array((int)substr($row['date'],5,2),array_map('intval',$months),true))continue;
        if($employeeIds&&!in_array((string)$row['employee_id'],array_map('strval',$employeeIds),true))continue;
        $item=acx_payload($row);
        if($q!==''&&mb_stripos($item['text'].' '.$item['staff_name'].' '.$item['source_staff_name'],$q)===false)continue;
        $out[]=$item;
    }
    usort($out,fn($a,$b)=>[$a['date'],$a['staff_name'],$a['id']]<=>[$b['date'],$b['staff_name'],$b['id']]);return $out;
}
function acd_own_rows($conn,int $employee,string $from,string $to) {
    if(!(ordesk_is_admin()||ordesk_can_manage_audit_personnel())&&(int)(af_identity($conn)['id']??0)!==$employee)throw new RuntimeException('Daily activities are limited to your verified identity.',403);
    if($employee<1||!acd_valid_date($from)||!acd_valid_date($to)||$to<=$from||strtotime($to)-strtotime($from)>366*86400)throw new RuntimeException('Invalid own daily activity range.');acd_require_ready($conn);
    $out=[];foreach(acx_rows($conn,$from,$to) as $row)if((int)$row['employee_id']===$employee)$out[]=acx_payload($row);
    usort($out,fn($a,$b)=>[$a['date'],$a['id']]<=>[$b['date'],$b['id']]);return $out;
}
'''
modify('helpers/audit_calendar_daily.php',[
    ("require_once __DIR__.'/audit_calendar.php';", "require_once __DIR__.'/audit_calendar.php';\nrequire_once __DIR__.'/audit_calendar_corrections.php';"),
    (old,new),
    ("        if($current!==$receipt)throw new RuntimeException('Daily import rows changed. Undo was blocked; no rows were removed.');", "        if($current!==$receipt)throw new RuntimeException('Daily import rows changed. Undo was blocked; no rows were removed.');\n        acx_require_ready($conn);\n        if(aper_query($conn,\"SELECT c.id FROM audit_cal_activity_corrections c JOIN audit_cal_daily_activities a ON a.id=c.source_id WHERE c.source_kind='IMPORTED' AND a.batch_id=? LIMIT 1\",[(int)$id]))throw new RuntimeException('This import has corrected activities. Undo was blocked to preserve their history.');"),
])

p=Path('helpers/audit_calendar_requests.php'); s=p.read_bytes().decode('utf-8').replace('\r\n','\n')
start=s.index('function acn_conflicts(');end=s.index('function acn_assert_free(',start);old=s[start:end]
new='''function acn_conflicts($conn,array $person,array $days,$nativeOnly=false) {
    $out=[];$from=min($days);$to=max($days);$id=(int)$person['id'];
    $end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
    foreach(acx_rows($conn,$from,$end) as $row) {
        if($nativeOnly && $row['kind_code']!=='NATIVE')continue;
        if((int)$row['employee_id']===$id || ($row['employee_id']===null && acd_staff_key($row['source_staff_name'])===acd_staff_key($person['full_name'])))$out[$row['date']]='daily activity';
    }
    if(!$nativeOnly)foreach(aper_query($conn,'SELECT DISTINCT i.inventory_date,i.inventory_end_date FROM audit_cal_inventories i JOIN audit_cal_personnel_assignments a ON a.inventory_id=i.id WHERE a.employee_id=? AND i.inventory_date<=? AND COALESCE(i.inventory_end_date,i.inventory_date)>=?',[$id,$to,$from]) as $r)foreach($days as $day)if($day>=$r['inventory_date'] && $day<=($r['inventory_end_date']?:$r['inventory_date']))$out[$day]='branch inventory assignment';
    return $out;
}
'''
start2=s.index('function acn_import_guard(');end2=s.index('function acn_daily_rows(',start2);old2=s[start2:end2]
new2='''function acn_import_guard($conn,array $rows) {
    if(!acn_ready($conn))return;
    if(!$rows)return;
    $dates=array_column($rows,'activity_date');$end=(new DateTimeImmutable(max($dates)))->modify('+1 day')->format('Y-m-d');
    $existing=acx_rows($conn,min($dates),$end);
    foreach($rows as $row)foreach($existing as $current) {
        if($row['activity_date']!==$current['date'])continue;
        $samePerson=($row['employee_id']!==null && (int)$row['employee_id']===(int)$current['employee_id']) || ($current['employee_id']===null && $row['staff_key']===acd_staff_key($current['source_staff_name']));
        if(!$samePerson)continue;
        if($current['kind_code']==='IMPORTED' && $current['original_date']===$row['activity_date'] && $current['source_staff_key']===$row['staff_key'])continue;
        throw new RuntimeException('Daily import conflicts with an existing or corrected activity on '.$row['activity_date'].'. Existing schedules were kept.',409);
    }
}
function acn_inventory_guard($conn,$id) {
    if(!acn_ready($conn))return;
    $inventory=aper_query($conn,'SELECT inventory_date,inventory_end_date FROM audit_cal_inventories WHERE id=?',[$id])[0]??null;
    if(!$inventory||!$inventory['inventory_date'])return;
    $from=$inventory['inventory_date'];$to=$inventory['inventory_end_date']?:$from;
    $staff=array_map('intval',array_column(aper_query($conn,'SELECT employee_id FROM audit_cal_personnel_assignments WHERE inventory_id=?',[$id]),'employee_id'));
    foreach(acx_rows($conn,$from,(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d')) as $row)if($row['employee_id']!==null&&in_array((int)$row['employee_id'],$staff,true))throw new RuntimeException('Inventory assignment conflicts with a daily activity on '.$row['date'].'. Existing schedules were kept.',409);
}
'''
modify('helpers/audit_calendar_requests.php',[(old,new),(old2,new2)])
