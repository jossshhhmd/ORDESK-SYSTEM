<?php
/* Permission-checked delivery of a Ran out early photo (mirrors admin_ticket_file.php). ?id = supply_runout_files id.
   Allowed: Admin Office / System Admin, the branch that reported it, and the ADL assigned to it. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/monthly_supplies.php';

ordesk_require_login();
$stmt = mysqli_prepare($conn, "SELECT x.path, x.original_name, x.mime, f.requester_type, f.requester_name, f.adl_user_id FROM supply_runout_files x JOIN supply_runout_flags f ON f.id=x.flag_id WHERE x.id=? LIMIT 1");
$fid = intval($_GET['id'] ?? 0);
mysqli_stmt_bind_param($stmt, 'i', $fid);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$file = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);
if (!$file) ordesk_not_found('File not found.');
$me = ms_session_requester();
$allowed = ms_can_edit()
    || ($me && $me['type'] === $file['requester_type'] && $me['name'] === $file['requester_name'])
    || (ms_is_adl() && intval($file['adl_user_id']) === intval($_SESSION['user_id'] ?? 0));
if (!$allowed) ordesk_forbidden();

$root = realpath(__DIR__ . '/private_storage/monthly_supplies');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$file['path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if (strpos($relative, 'private_storage/monthly_supplies/') !== 0 || $root === false || $absolute === false || strpos($absolute, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) ordesk_not_found('File not found.');

$mime = in_array($file['mime'], ['image/jpeg', 'image/png'], true) ? $file['mime'] : 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n", '\\'], '', basename((string)$file['original_name'])) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: sandbox');
readfile($absolute);
exit;
