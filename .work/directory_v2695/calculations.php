<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/helpers/audit_directory.php';
function check($ok,$message){if(!$ok)throw new Exception($message);}
$today='2026-10-21';
check(adir_elapsed('2024-02-29','2024-02-29',$today)===['days'=>0,'text'=>'0 days'],'same day');
check(adir_elapsed('2020-02-29','2024-02-29',$today)===['days'=>1461,'text'=>'4 years'],'leap-year service');
check(adir_elapsed('2020-01-31','2020-02-29',$today)['days']===29,'month boundary');
check(adir_elapsed('2023-12-31','2024-01-01',$today)['days']===1,'year boundary');
foreach([[null,$today],['2026-02-30',$today],['2024-01-02','2024-01-01'],['2020-01-01','2099-01-01']]as [$a,$b])check(adir_elapsed($a,$b,$today)===null,'missing is not zero');
$base=['id'=>1,'employee_code'=>'0001','full_name'=>'Synthetic Name','position'=>'','status'=>'ACTIVE','date_hired'=>$today];
$rs=[$base,array_replace($base,['id'=>2,'date_hired'=>'2026-10-19']),array_replace($base,['id'=>3,'date_hired'=>null]),array_replace($base,['id'=>4,'date_hired'=>'2099-01-01'])];
$d=adir_duration_details($rs,'tenure','longest',$today);check($d['average']===1.0&&$d['included']===2&&$d['excluded']===2,'correct average excludes missing and includes zero');
$row=array_replace($base,['status'=>'TRANSFER','date_hired'=>null,'transfer_date'=>'2024-01-01']);$d=adir_duration_details([$row],'since_transfer','longest',$today);check($d['included']===1&&$d['rows'][0]['elapsed_days']===1024,'event-only interval');
$row['date_hired']='2025-01-01';$d=adir_duration_details([$row],'since_transfer','longest',$today);check($d['excluded']===1&&$d['rows'][0]['reason']==='Transfer Date is before Date Hired.','invalid known ordering');
check(adir_code_compare('0002','10')<0&&adir_code_compare('0002','2')<0&&adir_code_compare('9999999999999999999999999999999999999999','100')>0,'numeric aware without casts');
check(adir_display_date('0000-00-00')==='Not available'&&adir_display_date('2026-02-30')==='Not available','invalid display does not normalize dates');
$d=adir_duration_details([array_replace($base,['id'=>1,'employee_code'=>'2','full_name'=>'Zeta Name']),array_replace($base,['id'=>2,'employee_code'=>'0002','full_name'=>'Alpha Name'])],'tenure','name',$today);check($d['rows'][0]['name']==='Alpha Name','full display name sort');
$fallback=adir_list_params(adir_filter_defaults());foreach(['https://evil.invalid','view=list&next=x','view=users','view=list&page=-1',"view=list\r\nLocation:x",'view=list&q[]=x']as $bad)check(adir_return_context($bad,$fallback)===$fallback,'safe context');
echo "Calendar dates, zero/missing/order/average populations, numeric codes and safe context PASS\n";
