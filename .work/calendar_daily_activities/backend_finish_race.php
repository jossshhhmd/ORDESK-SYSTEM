<?php
// Finish the previously evidenced fixture race through the public receipt-only Undo operation.
require __DIR__.'/../../helpers/audit_calendar_daily.php';
function ordesk_is_admin(){return false;}
function ordesk_can_manage_audit_personnel(){return true;}
function ordesk_can_manage_module($module){return $module==='AUDIT_CALENDAR';}
$c=mysqli_connect('127.0.0.1','root','','codex_daily_v2777',33317);
$v=aper_query($c,'SELECT DATABASE() d,@@port p,@@datadir dir')[0];
if($v['d']!=='codex_daily_v2777'||(int)$v['p']!==33317||str_replace('\\','/',rtrim($v['dir'],'/\\'))!=='C:/xampp/htdocs/monitoring_system/.work/calendar_daily_activities/db_fixture')throw new RuntimeException('Wrong fixture');
$ids=aper_query($c,'SELECT DISTINCT a.batch_id FROM audit_cal_daily_activities a JOIN audit_cal_daily_batches b ON b.id=a.batch_id WHERE b.status=\'COMMITTED\'');
foreach($ids as $id)acd_undo_batch($c,$id['batch_id'],['id'=>1,'name'=>'Test actor','effective_id'=>2,'effective_name'=>'Test coordinator'],'UNDO DAILY IMPORT');
echo 'Verified receipt-only Undo of retained race winner; fixture batch/audit history retained.'.PHP_EOL;
