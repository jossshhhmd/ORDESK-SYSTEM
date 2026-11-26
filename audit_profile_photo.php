<?php
/* Audit profile pictures: authenticated GET/HEAD read and POST save (save_self | save_employee). */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/admin_user_control.php';
require_once __DIR__.'/helpers/audit_directory.php';
require_once __DIR__.'/helpers/audit_profile_photos.php';
ordesk_require_login();
// V2.967: a whitelisted directory key is honored only for a manager of that directory; otherwise the session department picks it.
$adirKey = (string)((($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? ($_POST['directory'] ?? '') : ($_GET['directory'] ?? ''));
$adirAll = adir_profiles();
adir_profile(isset($adirAll[$adirKey]) && function_exists($adirAll[$adirKey]['can_manage']) && $adirAll[$adirKey]['can_manage']() ? $adirKey : adir_profile_for_department(ordesk_current_department()));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' || $method === 'HEAD') {
    try {
        $id = (int)($_GET['employee_id'] ?? 0);
        if (!aph_can_read($conn, $id)) throw new RuntimeException('Unavailable');
        $path = aph_path($id);
        if (!is_file($path)) throw new RuntimeException('Unavailable');
        header('Content-Type: image/jpeg');
        header('Content-Length: '.filesize($path));
        header('Content-Disposition: inline; filename="profile-picture.jpg"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        session_write_close();
        if ($method !== 'HEAD') readfile($path);
    } catch (Throwable $e) { http_response_code(404); echo 'Picture is unavailable.'; }
    exit;
}
if ($method !== 'POST') { http_response_code(405); header('Allow: GET, HEAD, POST'); exit; }

function aph_back($action, $employeeId, $message, $ok) {
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($action === 'save_employee') {
        $_SESSION['adir_flash_'.$uid.'_'.($ok ? 'success' : 'error')] = $message;
        $ctx = adir_return_context($_POST['return_context'] ?? null, ['view' => 'list']);
        header('Location: '.adir_profile()['route'].'?'.http_build_query(['view' => 'details', 'id' => $employeeId, 'return_context' => http_build_query($ctx)]));
    } else {
        $_SESSION['profile_'.($ok ? 'success' : 'error')] = $message;
        header('Location: profile.php');
    }
    exit;
}

// PHP drops the whole body (including the CSRF token) when it exceeds post_max_size.
if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) aph_back('save_self', 0, 'The upload was too large. Choose a picture under 2 MiB.', false);
require_csrf_for_post();
$action = (string)($_POST['action'] ?? '');
$postedId = (int)($_POST['employee_id'] ?? 0);
try {
    $employee = aph_authorize_save($conn, $action, $postedId);
    $f = $_FILES['photo'] ?? null;
    if (!$f || is_array($f['name'] ?? null)) throw new InvalidArgumentException('Select a picture first.');
    $jpeg = aph_process((string)$f['tmp_name'], (string)$f['name'], (int)$f['size'], (int)$f['error']);
    aph_save($conn, $employee, $jpeg, $action);
    aph_back($action, (int)$employee['id'], 'Profile picture saved.', true);
} catch (InvalidArgumentException $e) {
    aph_back($action, $postedId, $e->getMessage(), false);
} catch (Throwable $e) {
    error_log('ORDESK profile picture: '.$e->getMessage());
    aph_back($action, $postedId, $e instanceof RuntimeException ? $e->getMessage() : 'Picture could not be saved.', false);
}
