<?php
if(PHP_SAPI!=='cli-server'){http_response_code(403);exit;}
putenv('ORDESK_DB_NAME='.trim(file_get_contents(__DIR__.'/test_db.txt')));putenv('ORDESK_ENV=local');putenv('SENTRY_ENABLED=0');
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__session'){
 require $root.'/helpers/bootstrap.php';ordesk_start_session();$_SESSION=[];
 require $root.'/config/database.php';require $root.'/helpers/access.php';require $root.'/helpers/security.php';require $root.'/helpers/personnel_access.php';
 $id=(int)($_GET['id']??9001);$s=mysqli_prepare($conn,'SELECT * FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$u=mysqli_fetch_assoc(mysqli_stmt_get_result($s));
 if(!$u){http_response_code(404);exit;}
 $_SESSION=['user_id'=>$id,'full_name'=>$u['full_name'],'email'=>$u['email'],'role'=>$u['role'],'department'=>$u['department'],'branch'=>'','sc_tag'=>''];
 if(isset($_GET['acting'])){$_SESSION['ordesk_admin_actor']=['user_id'=>9001,'role'=>'ADMIN','email'=>'fixture9001@example.invalid'];$_SESSION['ordesk_admin_mode']='ACCESS';}
 pacc_capture($conn,$id);header('Content-Type: application/json');echo json_encode(['csrf'=>csrf_token()]);return true;
}
if($path==='/__inspect'){
 require $root.'/helpers/bootstrap.php';require $root.'/config/database.php';require $root.'/helpers/audit_personnel.php';
 header('Content-Type: application/json');echo json_encode(['users'=>aper_query($conn,'SELECT id,full_name,email,role,department,status,employee_code,password_hash FROM users ORDER BY id'),'employees'=>aper_query($conn,'SELECT id,employee_code,full_name,position,status FROM audit_directory ORDER BY id'),'links'=>aper_query($conn,'SELECT * FROM audit_personnel_links ORDER BY employee_id'),'logs'=>aper_query($conn,'SELECT user_id,user_email,action,reference_code,details FROM activity_logs ORDER BY id')]);return true;
}
// Only real task endpoints are exposed by this loopback test server.
if(!in_array($path,['/users.php','/audit_team.php','/profile.php','/login.php'],true)){http_response_code(404);return true;}
chdir($root);require $root.$path;return true;
