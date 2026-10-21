<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config/database.php';
$tables=['users','audit_directory','audit_cal_inventories','audit_cal_settings','activity_logs'];
foreach($tables as $t){
 $r=mysqli_query($conn,"SHOW TABLES LIKE '$t'"); if(!mysqli_num_rows($r)){echo "$t absent\n";continue;}
 $cols=[];$r=mysqli_query($conn,"SHOW COLUMNS FROM `$t`");while($x=mysqli_fetch_assoc($r))$cols[]=$x['Field'];echo "$t columns: ".implode(',',$cols)."\n";
 $r=mysqli_query($conn,"SELECT COUNT(*) n FROM `$t`");echo 'count='.mysqli_fetch_assoc($r)['n']."\n";
 if($t==='audit_directory'){$r=mysqli_query($conn,'SELECT status,COUNT(*) n FROM audit_directory GROUP BY status');while($x=mysqli_fetch_assoc($r))echo json_encode($x)."\n";}
}
