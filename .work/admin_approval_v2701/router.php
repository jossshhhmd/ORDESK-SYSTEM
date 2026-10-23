<?php
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') { http_response_code(404); exit; }
if (!hash_equals(trim(file_get_contents(__DIR__.'/TOKEN')), $_SERVER['HTTP_X_TEST_TOKEN'] ?? '')) { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
$fixture = json_decode(file_get_contents(__DIR__.'/FIXTURE.json'), true);
if ($fixture['database'] !== 'ordesk_test_admin_2701_20261023') throw new RuntimeException('Invalid fixture database.');
putenv('ORDESK_DB_NAME='.$fixture['database']);
putenv('ORDESK_ENV=local');
putenv('SENTRY_ENABLED=0');
ini_set('session.save_path', __DIR__.'/sessions');
require $root.'/helpers/bootstrap.php';
ordesk_start_session();
require $root.'/config/database.php';
require $root.'/helpers/access.php';
require_once $root.'/helpers/personnel_access.php';
require $root.'/helpers/security.php';
require $root.'/helpers/stock_requests.php';
require $root.'/helpers/barcode_requests.php';
require $root.'/helpers/barcode_feedback.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/__fixture') {
    $_SESSION = [];
    $uid = (int)($_GET['user'] ?? 2);
    $u = bfi_rows($conn, 'SELECT * FROM users WHERE id=?', 'i', $uid)[0];
    foreach (['full_name','email','role','department','branch','sc_tag'] as $field) $_SESSION[$field] = $u[$field] ?? '';
    $_SESSION['user_id'] = $uid;
    pacc_capture($conn, $uid);
    if ($uid === 8) {
        ordesk_access_ensure_schema($conn);
        bfi_write($conn, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level) VALUES (8,'STOCK_REQUESTS','VIEW') ON DUPLICATE KEY UPDATE access_level='VIEW'");
    }
    if (isset($_GET['target'])) {
        [$ok, $error] = ordesk_admin_open_workspace($conn, (int)$_GET['target']);
        if (!$ok) throw new RuntimeException($error);
    }
    $tamper = $_GET['tamper'] ?? '';
    if ($tamper === 'actor_role') $_SESSION['ordesk_admin_actor']['role'] = 'ADMIN';
    if ($tamper === 'effective_role') $_SESSION['role'] = 'ADMIN';
    if ($tamper === 'target') $_SESSION['ordesk_admin_target_user_id'] = 3;
    if ($tamper === 'fabricated') {
        $_SESSION['ordesk_admin_actor'] = ['user_id'=>1,'role'=>'ADMIN','department'=>'ADMIN','email'=>'test1@example.invalid'];
        $_SESSION['ordesk_admin_mode'] = 'ACCESS';
        $_SESSION['ordesk_admin_target_user_id'] = $uid;
        $_SESSION['ordesk_admin_mode_started_at'] = '2026-10-23 00:00:00';
    }
    header('Content-Type: application/json'); echo json_encode(['csrf'=>csrf_token(),'context'=>bfi_review_context($conn)!==null]); exit;
}
if ($path === '/__state') {
    $id = (int)($_GET['id'] ?? 1);
    header('Content-Type: application/json');
    echo json_encode(['task'=>bfi_get($conn,$id),'review'=>bfi_rows($conn,'SELECT * FROM barcode_feedback_reviews WHERE request_id=?','i',$id),'request'=>barcode_get($conn,$id)]); exit;
}
if ($path === '/__history') {
    $selectedBarcode = barcode_get($conn, (int)$_GET['id']);
    function srp_date($value) { return $value; }
    require $root.'/helpers/barcode_feedback_view.php'; exit;
}
if ($path === '/__regression') {
    ordesk_require_login(); require_csrf_for_post();
    if (!bfi_can_review()) { http_response_code(403); exit; }
    barcode_start_preparing($conn, 30, 'Synthetic regression');
    barcode_mark_ready($conn, 30, 2, 'Synthetic regression');
    header('Content-Type: application/json'); echo json_encode(barcode_get($conn,30)); exit;
}
if ($path === '/stock_requests.php') { require $root.'/stock_requests.php'; exit; }
http_response_code(404);
