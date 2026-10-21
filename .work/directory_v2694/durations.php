<?php
if(PHP_SAPI!=='cli')exit;putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_directory.php';
function check($ok,$message){if(!$ok)throw new Exception($message);}
$today='2026-10-21';
check(adir_elapsed('2024-02-29','2024-02-29',$today)===['days'=>0,'text'=>'0 days'],'same day');
check(adir_elapsed('2020-02-29','2024-02-29',$today)===['days'=>1461,'text'=>'4 years'],'leap-year service');
check(adir_elapsed('2020-01-31','2020-02-29',$today)===['days'=>29,'text'=>'29 days'],'short month uses calendar days');
check(adir_elapsed('2023-12-31','2024-01-01',$today)===['days'=>1,'text'=>'1 day'],'year boundary');
check(adir_elapsed('2023-01-01','2024-01-01',$today)['days']===365&&adir_elapsed('2024-01-01','2025-01-01',$today)['days']===366,'non-leap and leap days');
foreach([[null,$today],['2026-02-30',$today],['2024-01-02','2024-01-01'],['2020-01-01','2099-01-01']]as [$a,$b])check(adir_elapsed($a,$b,$today)===null,'invalid duration must be missing');
$r=['status'=>'TRANSFER','date_hired'=>'2024-01-01','transfer_date'=>'2023-01-01'];check(adir_durations($r,$today)===['Service Before Transfer'=>null,'Days Since Transfer'=>null],'invalid ordering excluded');
$r=['status'=>'TRANSFER','date_hired'=>null,'transfer_date'=>'2024-01-01'];$d=adir_durations($r,$today);check($d['Service Before Transfer']===null&&$d['Days Since Transfer']['days']===1024,'missing hire does not invent service or suppress valid event interval');
check(adir_durations(['status'=>'AWOL'],$today)===[],'no AWOL duration');
check(adir_duration_value('Current Tenure',null)==='Not available','missing display');
$rs=[['status'=>'ACTIVE','date_hired'=>'2026-10-21'],['status'=>'ACTIVE','date_hired'=>'2026-10-19'],['status'=>'ACTIVE','date_hired'=>null],['status'=>'ACTIVE','date_hired'=>'2099-01-01']];$s=adir_duration_summary($rs,$today);check($s[0]['average']==='1.0 days'&&$s[0]['included']===2,'average population excludes missing/invalid and includes zero');
$fallback=adir_list_params(adir_filter_defaults());foreach(['https://evil.invalid','view=list&next=https://evil.invalid','view=users','view=list&page=-1',"view=list\r\nLocation: https://evil.invalid",'view=list&q[]=x']as $bad)check(adir_return_context($bad,$fallback)===$fallback,'unsafe context accepted');
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),trim(file_get_contents(__DIR__.'/test_db.txt')),(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
$_SESSION=['user_id'=>9001,'full_name'=>'Synthetic TC','role'=>'TC','department'=>'AUDIT'];
$legacy=aper_employee_by_code($conn,'LEGACY-TRANSFER');$post=$legacy;$post['status_remarks']='Still editable without event';adir_save_manual($conn,$post,(int)$legacy['id']);check(adir_get($conn,$legacy['id'])['transfer_date']===null,'legacy missing event editable');
foreach([['resignation_date'=>'2099-01-01'],['transfer_date'=>'2019-01-01']]as $bad){$post=aper_employee_by_code($conn,'TRANSFERRED');$post=array_replace($post,$bad);try{adir_save_manual($conn,$post,(int)$post['id']);throw new Exception('bad date saved');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Date'),'date error');}}
[$f]=adir_filters(['status'=>'ALL','hired_from'=>'2020-01-01']);check(!in_array('MISSING',array_column(adir_filtered_rows($conn,$f),'employee_code'),true),'NULL hire included');
$row=adir_clean_record(['employee_code'=>'TRANSFERRED','full_name'=>'Transferred Synthetic','transfer_date'=>'2019-01-01']);$row=['row'=>2,'data'=>$row['data'],'errors'=>$row['errors'],'notes'=>$row['notes']];[, $summary]=adir_classify($conn,[$row]);check($summary['error']===1,'merged import ordering not validated');
$active=array_column(aper_roster($conn),'id');check(!in_array($legacy['id'],$active),'non-ACTIVE Calendar personnel');
file_put_contents(__DIR__.'/duration_verification.json',json_encode(['result'=>'PASS','same_day'=>0,'leap_service_days'=>1461,'month_boundary_days'=>29,'invalid_and_future_excluded'=>true,'legacy_missing_dates_editable'=>true,'invalid_merged_import_rejected'=>true,'average_valid_population'=>2,'calendar_active_only'=>true,'timezone'=>'Asia/Manila'],JSON_PRETTY_PRINT));echo "Duration/calendar/validation supplement PASS\n";
