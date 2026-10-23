<?php
// Isolated loopback test router. Never packaged or used by Apache.
if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1') {http_response_code(403);exit;}
$fixtureDb=trim(file_get_contents(__DIR__.'/test-db.txt'));
if (!preg_match('/^ordesk_link_v2705_\d{6}$/D',$fixtureDb)) {http_response_code(403);exit;}
putenv('ORDESK_DB_NAME='.$fixtureDb);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/_fixture_logout') {require __DIR__.'/../../helpers/bootstrap.php';ordesk_start_session();$_SESSION=[];session_destroy();echo 'Fixture session removed';exit;}
if($path==='/live_notifications.php') {header('Content-Type: application/json');echo '{"ok":true,"items":[],"actionable_count":0,"unread_count":0,"hash":"fixture"}';exit;}
if($path==='/_fixture_session') {
    require __DIR__.'/../../helpers/bootstrap.php';ordesk_start_session();
    require __DIR__.'/../../config/database.php';
    $id=(int)($_GET['id']??101);
    $s=mysqli_prepare($conn,'SELECT * FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$u=mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    $_SESSION=['user_id'=>$id,'role'=>$u['role'],'department'=>$u['department'],'full_name'=>$u['full_name'],'email'=>$u['email'],'branch'=>'','sc_tag'=>'','csrf_token'=>str_repeat('a',64),'personnel_epochs'=>[$id=>0]];
    if(!empty($_GET['actor'])) {$_SESSION['ordesk_admin_actor']=['user_id'=>104,'role'=>'ADMIN','full_name'=>'Test System Administrator','email'=>'field104@example.invalid','department'=>''];$_SESSION['ordesk_admin_mode']='ACCESS';}
    require_once __DIR__.'/../../helpers/personnel_access.php';pacc_capture($conn,$id);
    if(!empty($_GET['real_acting'])) {require_once __DIR__.'/../../helpers/access.php';[$ok,$message]=ordesk_admin_open_workspace($conn,(int)$_GET['real_acting']);if(!$ok){http_response_code(400);echo $message;exit;}}
    header('Content-Type: application/json');echo json_encode(['ok'=>true]);exit;
}
if(str_starts_with($path,'/.work')||str_starts_with($path,'/_codex_backups')) {http_response_code(403);exit;}
return false;
