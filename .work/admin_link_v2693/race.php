<?php
if(PHP_SAPI!=='cli')exit;
putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/security.php';require $root.'/helpers/audit_personnel_admin.php';
$db=trim(file_get_contents(__DIR__.'/test_db.txt'));if(!preg_match('/^ordesk_v2693_test_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}$/D',$db))exit(1);
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$db,(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
$_SESSION=['user_id'=>(int)$argv[1],'role'=>'ADMIN','full_name'=>'Synthetic Admin','csrf_token'=>'test-only'];
try{
 $review=aper_admin_prepare_link($conn,9026,$argv[2]);
 file_put_contents(__DIR__.'/ready_'.$argv[1], 'ready');
 $deadline=microtime(true)+10;while(!file_exists(__DIR__.'/race_go')){if(microtime(true)>$deadline)throw new Exception('Barrier timeout');usleep(10000);}
 echo json_encode(['ok'=>true,'result'=>aper_admin_confirm_link($conn,$review,['csrf_token'=>'test-only','review_token'=>$review['token'],'identity_confirmed'=>'1','directory_position'=>$review['employee']['position']])]);
}catch(Throwable $e){echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}
