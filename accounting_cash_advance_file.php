<?php
/* V2.955: Permission-checked cash advance attachment delivery (copy of accounting_payment_file.php). */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/accounting_cash_advances.php';

ordesk_require_login();
ordesk_require_module_access('ACCOUNTING_CASH_ADVANCE');
if (!ca_ready($conn)) { http_response_code(503); exit('Accounting tables are not installed yet.'); }
$fileId = intval($_GET['id'] ?? 0);
$file = $fileId > 0 ? ca_file($conn, $fileId) : null;
if (!$file) ordesk_not_found('File not found.');
// IDOR: re-check the cash advance against the access matrix, never trust the file id alone.
if (!ca_can_view(ca_get($conn, (int)$file['ca_id']), ca_actor())) ordesk_forbidden();

$storageRoot = realpath(__DIR__ . '/private_storage/accounting_cash_advances');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$file['stored_path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if ($storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    ordesk_not_found('File not found.');
}

$name = basename((string)($file['original_name'] ?? 'attachment'));
$mime = trim((string)($file['mime'] ?? '')) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $name) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: sandbox');
readfile($absolute);
exit;
