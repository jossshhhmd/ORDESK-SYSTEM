<?php
if(PHP_SAPI!=='cli-server'){http_response_code(403);exit;}
putenv('ORDESK_DB_NAME='.trim(file_get_contents(__DIR__.'/test_db.txt')));putenv('ORDESK_ENV=local');putenv('SENTRY_ENABLED=0');
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__session'){
 require $root.'/helpers/bootstrap.php';ordesk_start_session();$_SESSION=[];require $root.'/config/database.php';require $root.'/helpers/access.php';require $root.'/helpers/security.php';require $root.'/helpers/personnel_access.php';
 $id=(int)($_GET['id']??9001);$u=aper_query_for_session($conn,$id);
 $_SESSION=['user_id'=>$id,'full_name'=>$u['full_name'],'email'=>$u['email'],'role'=>$u['role'],'department'=>$u['department'],'branch'=>'','sc_tag'=>''];
 if(isset($_GET['acting'])){$_SESSION['ordesk_admin_actor']=['user_id'=>9003,'role'=>'ADMIN','email'=>'fixture9003@example.invalid'];$_SESSION['ordesk_admin_mode']='ACCESS';}
 pacc_capture($conn,$id);header('Content-Type: application/json');echo json_encode(['csrf'=>csrf_token()]);return true;
}
function aper_query_for_session($c,$id){$s=mysqli_prepare($c,'SELECT * FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);return mysqli_fetch_assoc(mysqli_stmt_get_result($s));}
if($path==='/__inspect'){
 require $root.'/helpers/bootstrap.php';require $root.'/config/database.php';require $root.'/helpers/audit_directory.php';header('Content-Type: application/json');
 echo json_encode(['employees'=>aper_query($conn,'SELECT * FROM audit_directory ORDER BY id'),'users'=>aper_query($conn,'SELECT id,status,employee_code FROM users ORDER BY id'),'links'=>aper_query($conn,'SELECT * FROM audit_personnel_links'),'prefs'=>aper_query($conn,'SELECT * FROM dashboard_user_prefs ORDER BY user_id,pref_key')]);return true;
}
if(!in_array($path,['/audit_directory.php','/audit_team.php','/profile.php','/dashboard_report_authorize.php','/login.php'],true)){http_response_code(404);return true;}
chdir($root);require $root.$path;return true;
