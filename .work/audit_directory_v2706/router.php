<?php
if(PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1'){http_response_code(403);exit;}
$test=trim(file_get_contents(__DIR__.'/test-db.txt'));
if(!preg_match('/^ordesk_directory_v2706_\d{6}$/D',$test)){http_response_code(403);exit;}
putenv('ORDESK_DB_NAME='.$test);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/_fixture_logout'){
 require __DIR__.'/../../helpers/bootstrap.php';ordesk_start_session();$_SESSION=[];session_destroy();
 header('Content-Type: application/json');echo '{"ok":true,"fixture_session_removed":true}';exit;
}
if($path==='/live_notifications.php'){header('Content-Type: application/json');echo '{"ok":true,"items":[],"actionable_count":0,"unread_count":0,"hash":"fixture"}';exit;}
if($path==='/_fixture_session'){
 require __DIR__.'/../../helpers/bootstrap.php';ordesk_start_session();require __DIR__.'/../../config/database.php';
 $id=(int)($_GET['id']??101);$r=mysqli_query($conn,'SELECT * FROM users WHERE id='.$id);$u=mysqli_fetch_assoc($r);
 $_SESSION=['user_id'=>$id,'role'=>$u['role'],'department'=>$u['department'],'full_name'=>$u['full_name'],'email'=>$u['email'],'branch'=>'','sc_tag'=>'','csrf_token'=>str_repeat('a',64)];
 if(!empty($_GET['actor'])){$_SESSION['ordesk_admin_actor']=['user_id'=>103,'role'=>'ADMIN','full_name'=>'Test System Administrator','email'=>'test103@example.invalid','department'=>''];$_SESSION['ordesk_admin_mode']='ACCESS';}
 require_once __DIR__.'/../../helpers/personnel_access.php';pacc_capture($conn,$id);
 header('Content-Type: application/json');echo '{"ok":true}';exit;
}
if(str_starts_with($path,'/.work')||str_starts_with($path,'/_codex_backups')){http_response_code(403);exit;}
return false;
