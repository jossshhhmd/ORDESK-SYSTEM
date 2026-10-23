<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/audit_calendar.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
$checks=0;$results=[];
function ck($ok,$message){global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
function payload($conn){$rows=acal_load_rows($conn,2026,'2026-10-23');$p=acal_calendar_payload($conn,$rows,$rows,2026,false,2,'2026-10-23');$p['monthStart']=10;$p['csrf']='';$p['links']=['import'=>'audit_calendar.php?view=import'];return $p;}
function preservation($conn){return array_map(function($table)use($conn){$r=acal_rows($conn,"SELECT * FROM `$table` ORDER BY 1");return ['rows'=>count($r),'sha256'=>hash('sha256',json_encode($r))];},array_combine(['audit_cal_inventories','audit_cal_personnel_assignments','audit_directory','audit_personnel_links','users','audit_cal_logs','audit_cal_settings','audit_cal_import_batches'],['audit_cal_inventories','audit_cal_personnel_assignments','audit_directory','audit_personnel_links','users','audit_cal_logs','audit_cal_settings','audit_cal_import_batches']));}
$before=json_decode(file_get_contents(__DIR__.'/before.json'),true);
mysqli_begin_transaction($conn,MYSQLI_TRANS_START_READ_ONLY);
$p=payload($conn);
ck(count($p['rows'])===723,'Existing schedules preserved');
$named=0;$octoberDated=0;
foreach($p['rows'] as $r){
    ck($r['names']===array_values(array_unique(array_merge(acal_auditor_names($r['p']),acal_auditor_names($r['rp'])))),'Real legacy names preserved');
    ck($r['title']===(implode(' / ',$r['names'])?:'Unassigned Auditor'),'Backend title consistent');
    if($r['names'])$named++;
    if(strpos((string)$r['ds'],'2026-10-')===0)$octoberDated++;
}
ck(preservation($conn)===$before,'Eight real tables unchanged');
file_put_contents(__DIR__.'/real-payload.json',json_encode($p,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
mysqli_rollback($conn);
$results[]=['scenario'=>1,'result'=>'PASS','existing_schedules'=>count($p['rows']),'saved_names_only'=>$named,'dated_october_records'=>$octoberDated,'requested_dates_real_verification'=>'UNAVAILABLE: October rows have no dates or assigned names; local Directory and ID assignment tables are empty'];

// Connection-local temporary tables only. They shadow real tables; no real business inserts/updates.
$temporary=[];
try {
    ck(aper_ready($conn),'Personnel schema prerequisite');
    foreach(['audit_directory','audit_cal_personnel_assignments','audit_cal_inventories']as $t){
        $ddl=mysqli_fetch_row(mysqli_query($conn,"SHOW CREATE TABLE `$t`"))[1];
        mysqli_query($conn,preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl));$temporary[]=$t;
    }
    mysqli_query($conn,"INSERT INTO audit_directory(id,employee_code,full_name,status) VALUES(101,'TEST101','Test Primary Full Name','ACTIVE'),(102,'TEST102','Test Accompanying Full Name','RESIGN'),(103,'TEST103','Test Reporting Full Name','ACTIVE'),(104,'TEST104','Test Extremely Long Primary Full Name With Several Additional Family Names','ACTIVE'),(105,'TEST105','Test <Markup> & Full Name','ACTIVE')");
    $next=1000;
    foreach(['05','06','08','12','13','15','24'] as $day){
        $id=$next++;$date='2026-10-'.$day;
        mysqli_query($conn,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,area,branch_code,company,inventory_date,inventory_type,physical_by,reporting_by,remarks) VALUES($id,2026,10,4,'TEST','TEST$day','Test Company','$date','REGULAR','Stale short','Stale reporting','Test schedule remarks')");
        mysqli_query($conn,"INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES($id,'physical',101,'Short'),($id,'physical',102,''),($id,'reporting',103,'Old snapshot'),($id,'reporting',101,'Short')");
    }
    // Same primary staff, same date, distinct event IDs/branches; overflow, unassigned and hostile text.
    foreach([1100=>[101,'TEST-SECOND'],1101=>[104,'TEST-LONG'],1102=>[105,'TEST-ESCAPE'],1103=>[0,'TEST-NONE'],1104=>[999,'TEST-SNAPSHOT'],1105=>[998,'TEST-BLANK']] as $id=>$def){
        [$eid,$branch]=$def;
        mysqli_query($conn,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,area,branch_code,company,inventory_date,inventory_end_date,inventory_type,physical_by) VALUES($id,2026,10,4,'TEST','$branch','Test Company','2026-10-05','2026-10-06','T.O/SPECIAL','Unrelated legacy value')");
        if($eid){$snapshot=$eid===999?'Test Historical Full Name':'';mysqli_query($conn,"INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES($id,'physical',$eid,'$snapshot')");}
    }
    // No staff at all must be Unassigned Auditor; no fallback to branch/user.
    mysqli_query($conn,"UPDATE audit_cal_inventories SET physical_by='' WHERE id=1103");
    $p=payload($conn);$by=array_column($p['rows'],null,'id');
    foreach(range(1000,1006)as $id){
        ck($by[$id]['pn']===['Test Primary Full Name','Test Accompanying Full Name'],'Full names from exact IDs, including inactive accompanying staff');
        ck($by[$id]['rn']===['Test Primary Full Name','Test Reporting Full Name'],'Reporting names by ID');
        ck($by[$id]['names']===['Test Primary Full Name','Test Accompanying Full Name','Test Reporting Full Name'],'Distinct team and stable primary');
        ck($by[$id]['title']===implode(' / ',$by[$id]['names']),'Server title all full names');
    }
    ck($by[1100]['names']===['Test Primary Full Name'],'Same auditor second schedule');
    ck($by[1103]['title']==='Unassigned Auditor','Unassigned exact copy');
    ck($by[1104]['names']===['Test Historical Full Name'],'Missing Directory ID retains assignment snapshot');
    ck($by[1105]['names']===[],'Blank linked assignment never falls back to unrelated old names');
    ck($by[1101]['title']==='Test Extremely Long Primary Full Name With Several Additional Family Names','Full long name kept');
    ck($by[1102]['title']==='Test <Markup> & Full Name','Data kept for safely escaped frontend');
    ck(!in_array(102,array_column($p['roster'],'id')),'Display read does not reactivate former staff in selector');
    file_put_contents(__DIR__.'/fixture-payload.json',json_encode($p,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    $results[]=['scenario'=>2,'result'=>'PASS','scope'=>'Temporary synthetic assignment tables: exact-ID full names, inactive display, stale/blank snapshots, legacy fallback boundaries, deduplication, all seven requested dates, multiple IDs same staff/day, missing staff, long/escaped names'];
} finally {
    foreach(array_reverse($temporary)as $t)mysqli_query($conn,"DROP TEMPORARY TABLE `$t`");
}
ck(preservation($conn)===$before,'Real tables unchanged after temporary fixtures');
file_put_contents(__DIR__.'/php-results.json',json_encode(['checks'=>$checks,'scenarios'=>$results,'preserved_tables'=>8],JSON_PRETTY_PRINT));
echo json_encode(['checks'=>$checks,'scenarios'=>$results,'preserved_tables'=>8],JSON_PRETTY_PRINT),PHP_EOL;
