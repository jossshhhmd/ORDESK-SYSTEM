<?php
if(PHP_SAPI!=='cli-server'){http_response_code(403);exit;}
// TEST ONLY. Localhost bound isolated fixture database. Never package or deploy this router.
putenv('ORDESK_DB_NAME='.trim(file_get_contents(__DIR__.'/test_db.txt')));putenv('ORDESK_ENV=local');putenv('SENTRY_ENABLED=0');
$root=realpath(__DIR__.'/../..');$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__session'){
 require $root.'/helpers/bootstrap.php';ordesk_start_session();$_SESSION=[];
 require $root.'/config/database.php';require $root.'/helpers/access.php';require $root.'/helpers/security.php';require $root.'/helpers/personnel_access.php';
 $id=(int)($_GET['id']??9001);$s=mysqli_prepare($conn,'SELECT * FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$u=mysqli_fetch_assoc(mysqli_stmt_get_result($s));
 if(!$u){http_response_code(404);exit;}
 $_SESSION=['user_id'=>$id,'full_name'=>$u['full_name'],'email'=>$u['email'],'role'=>$u['role'],'department'=>$u['department'],'branch'=>'','sc_tag'=>''];
 if(isset($_GET['acting'])){$_SESSION['ordesk_admin_actor']=['user_id'=>9005,'role'=>'ADMIN','email'=>'fixture9005@example.invalid'];$_SESSION['ordesk_admin_mode']='ACCESS';}
 pacc_capture($conn,$id);header('Content-Type: application/json');echo json_encode(['csrf'=>csrf_token(),'user_id'=>$id]);return true;
}
if($path==='/__inspect'){
 require $root.'/helpers/bootstrap.php';ordesk_start_session();require $root.'/config/database.php';require $root.'/helpers/audit_directory.php';
 header('Content-Type: application/json');echo json_encode(['counts'=>adir_counts($conn),'employees'=>aper_query($conn,'SELECT id,employee_code,status,status_remarks,position,job_assignment FROM audit_directory'),'users'=>aper_query($conn,'SELECT u.id,u.status,u.employee_code,l.employee_id,l.access_epoch FROM users u LEFT JOIN audit_personnel_links l ON l.user_id=u.id'),'history'=>aper_query($conn,'SELECT * FROM audit_cal_inventories WHERE id=7001'),'links'=>aper_query($conn,'SELECT * FROM audit_cal_personnel_assignments'),'logs'=>aper_query($conn,'SELECT action,reference_code FROM activity_logs')]);return true;
}
if($path==='/__import'){
 require $root.'/helpers/bootstrap.php';ordesk_start_session();require $root.'/config/database.php';require $root.'/helpers/access.php';require $root.'/helpers/security.php';require $root.'/helpers/audit_directory.php';ordesk_require_audit_personnel();require_csrf_for_post();
 $rows=json_decode($_POST['rows']??'[]',true);$parsed=[];foreach($rows as $i=>$row){$c=adir_clean_record($row);$parsed[]=['row'=>$i+2,'data'=>$c['data'],'errors'=>$c['errors'],'notes'=>$c['notes']];}
 header('Content-Type: application/json');echo json_encode(adir_commit_rows($conn,$parsed));return true;
}
$file=realpath($root.$path);if(!$file||strpos($file,$root.DIRECTORY_SEPARATOR)!==0)return false;
if(str_ends_with($file,'.php')){chdir($root);require $file;return true;}return false;
