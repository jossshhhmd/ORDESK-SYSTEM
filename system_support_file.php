<?php
/* PATCH V2 361: System Admin + MIS Support Team attachment access. */
/* PATCH V2 341: Permission-checked System Support attachment delivery. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/system_support.php';

ordesk_require_login();
if (!ss_ensure_schema($conn)) { http_response_code(503); exit('System Support setup is unavailable.'); }
$attachmentId = intval($_GET['id'] ?? 0);
if ($attachmentId <= 0) { http_response_code(404); exit('File not found.'); }
$stmt = mysqli_prepare($conn, "SELECT * FROM system_support_attachments WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $attachmentId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$attachment = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);
if (!$attachment) { http_response_code(404); exit('File not found.'); }

$allowed = false;
$requestId = intval($attachment['request_id'] ?? 0);
$feedbackId = intval($attachment['feedback_id'] ?? 0);
if ($requestId > 0) {
    $request = ss_get_request($conn, $requestId);
    $allowed = ss_can_view_request($request);
}
if (!$allowed && $feedbackId > 0) {
    $feedback = ss_get_feedback($conn, $feedbackId);
    $allowed = $feedback && (ss_is_support_operator() || intval($feedback['user_id']) === intval($_SESSION['user_id'] ?? 0));
}
if ($allowed && intval($attachment['message_id']??0)>0) {
    $parent=ss_rows($conn,'SELECT request_id,is_internal FROM system_support_messages WHERE id=?',[intval($attachment['message_id'])])[0]??null;
    $allowed=$parent && intval($parent['request_id'])===$requestId && (empty($parent['is_internal'])||ss_is_support_operator());
}
if (!$allowed) { http_response_code(403); include __DIR__ . '/403.php'; exit; }

$appRoot = realpath(__DIR__);
$storageRoot = realpath(__DIR__ . '/storage/system_support');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$attachment['stored_path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if ($appRoot === false || $storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    http_response_code(404); exit('File not found.');
}

$name = basename((string)($attachment['original_name'] ?? 'attachment'));
$mime = trim((string)($attachment['mime_type'] ?? '')) ?: 'application/octet-stream';
$inline = strpos($mime, 'image/') === 0 || $mime === 'application/pdf';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($absolute);
exit;
