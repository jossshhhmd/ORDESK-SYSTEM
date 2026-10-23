from pathlib import Path
p=Path('.work/audit_link_v2705')
s=Path('.work/audit_field_v2704/setup.php').read_text(encoding='utf-8')
a=s.index('$sql=file_get_contents(');b=s.index('af_require_schema($c);',a)
s=s[:a]+s[b:]
s=s.replace('ordesk_field_v2704_','ordesk_link_v2705_')
s=s.replace("file_put_contents(__DIR__.'/test-db.txt',$test);", """aper_query($c,"DELETE FROM audit_personnel_links WHERE user_id=102");
aper_query($c,"UPDATE users SET employee_code=NULL WHERE id=102");
aper_query($c,"INSERT INTO audit_directory(id,employee_code,full_name,status,position) VALUES(204,'T204','Test Correction Identity','ACTIVE','Audit Specialist')");
file_put_contents(__DIR__.'/test-db.txt',$test);""")
(p/'setup.php').write_text(s,encoding='utf-8')
r=Path('.work/audit_field_v2704/router.php').read_text(encoding='utf-8').replace('ordesk_field_v2704_','ordesk_link_v2705_')
r=r.replace("'personnel_epochs'=>[$id=>0]", "'personnel_epochs'=>[$id=>0]")
r=r.replace("header('Content-Type: application/json');echo json_encode(['ok'=>true]);exit;", """require __DIR__.'/../../helpers/personnel_access.php';pacc_capture($conn,$id);
    if(!empty($_GET['real_acting'])) {require_once __DIR__.'/../../helpers/access.php';[$ok,$message]=ordesk_admin_open_workspace($conn,(int)$_GET['real_acting']);if(!$ok){http_response_code(400);echo $message;exit;}}
    header('Content-Type: application/json');echo json_encode(['ok'=>true]);exit;""")
(p/'router.php').write_text(r,encoding='utf-8')
