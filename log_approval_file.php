<?php
/* V2.970: Permission-checked LOG Approvals attachment delivery (copy of accounting_payment_file.php). ?id = request id. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/log_approvals.php';

ordesk_require_login();
ordesk_require_module_access('LOG_APPROVALS');
if (!loa_ready($conn)) { http_response_code(503); exit('LOG Approvals is not set up yet.'); }
$id = intval($_GET['id'] ?? 0);
$row = $id > 0 ? loa_get($conn, $id) : null;
if (!$row || trim((string)$row['file_path']) === '') ordesk_not_found('File not found.');
// IDOR: re-check the request against the access matrix, never trust the id alone.
if (!loa_can_view($row, loa_actor())) ordesk_forbidden();

$storageRoot = realpath(__DIR__ . '/private_storage/log_approvals');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$row['file_path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if (strpos($relative, 'private_storage/log_approvals/') !== 0 || $storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    ordesk_not_found('File not found.');
}

$name = basename((string)($row['file_name'] ?? 'attachment'));
$mime = trim((string)($row['file_mime'] ?? '')) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true) && !isset($_GET['download']); // V2.1009: ?download=1 forces a save
header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $name) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
// V2.1009: Chrome's PDF viewer refuses a sandboxed PDF inside the preview iframe; content type is fixed + nosniff, so only PDFs skip it.
if (!($inline && $mime === 'application/pdf')) header('Content-Security-Policy: sandbox');
readfile($absolute);
exit;
