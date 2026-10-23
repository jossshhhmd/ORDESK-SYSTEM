<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';require __DIR__.'/../../helpers/access.php';require __DIR__.'/../../helpers/security.php';require __DIR__.'/../../helpers/audit_account_linking.php';
require __DIR__.'/../../helpers/admin_user_control.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=trim(file_get_contents(__DIR__.'/test-db.txt'));if(!preg_match('/^ordesk_link_v2705_\d{6}$/D',$db))exit(1);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$db);mysqli_set_charset($c,'utf8mb4');
$_SESSION=['user_id'=>104,'role'=>'ADMIN','department'=>'','full_name'=>'Test System Administrator','csrf_token'=>str_repeat('a',64)];
$checks=0;function ck($ok,$message){global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
ck((int)aper_query($c,'SELECT COUNT(*) n FROM users')[0]['n']===6,'No duplicate user accounts');
ck((int)aper_query($c,'SELECT COUNT(*) n FROM audit_personnel_links WHERE user_id=104')[0]['n']===0,'Admin account never linked');
$logs=aper_query($c,"SELECT user_id,details FROM activity_logs WHERE action='STAFF_ACCOUNT_LINK' ORDER BY id DESC");$acted=false;foreach($logs as $l){$d=json_decode($l['details'],true);if(($d['effective_user_id']??0)===103)$acted=(int)$l['user_id']===104 && $d['actor_user_id']===104;}ck($acted,'Acting coordinator log preserves actual actor');
$event=aper_query($c,'SELECT * FROM audit_cal_field_events WHERE employee_id=202')[0]??[];ck((int)($event['actor_user_id']??0)===104 && (int)$event['effective_user_id']===102,'Genuine acting event IDs');
$review=atl_prepare($c,['employee_id'=>'202','user_id'=>'102','employee_code'=>'T102']);
aper_query($c,"UPDATE users SET full_name='Changed during review' WHERE id=102");
try{atl_confirm($c,$review,['csrf_token'=>str_repeat('a',64),'review_token'=>$review['token'],'identity_confirmed'=>'1']);throw new LogicException('Stale review accepted');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'changed'),'Stale review denied');}
aper_query($c,"UPDATE users SET full_name='Test Field Auditor Two' WHERE id=102");
$review=atl_prepare($c,['employee_id'=>'202','user_id'=>'102','employee_code'=>'T102']);$review['created']=time()-601;
try{atl_confirm($c,$review,['csrf_token'=>str_repeat('a',64),'review_token'=>$review['token'],'identity_confirmed'=>'1']);throw new LogicException('Expired review accepted');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'expired'),'Expired review denied');}
// Add a synthetic unlinked Audit login for the missing-link browser check.
aper_query($c,"INSERT INTO users(id,full_name,email,password_hash,role,department,branch,sc_tag,status) VALUES(107,'Test Not Linked','unlinked@example.invalid','TEST-NOT-A-LOGIN','STAFF','AUDIT','','','ACTIVE')");
file_put_contents(__DIR__.'/backend-verification.json',json_encode(['result'=>'PASS','checks'=>$checks,'source_preservation'=>'pending final fingerprint'],JSON_PRETTY_PRINT));echo json_encode(['result'=>'PASS','checks'=>$checks]);
