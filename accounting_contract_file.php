<?php
/* V2.957: Permission-checked Accounting contract file delivery (mirror of accounting_payment_file.php) + DOWNLOAD log. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/accounting_contracts.php';

ordesk_require_login();
ordesk_require_module_access('ACCOUNTING_CONTRACTS');
if (!acon_ready($conn)) { http_response_code(503); exit('Accounting contract tables are not installed yet.'); }
$a = ap_actor();
$fileId = intval($_GET['id'] ?? 0);
$file = $fileId > 0 ? acon_file($conn, $fileId) : null;
// IDOR: load the contract through the file row and re-check department access; missing and forbidden look the same.
$contract = $file ? acon_get($conn, $a, (int)$file['contract_id']) : null;
if (!$contract) ordesk_forbidden('Contract not found.');

$storageRoot = realpath(__DIR__ . '/private_storage/accounting_contracts');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$file['stored_path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if ($storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    ordesk_not_found('File not found.');
}

$name = basename((string)($file['original_name'] ?? 'attachment'));
try {
    acon_log($conn, (int)$contract['id'], $a, 'DOWNLOAD', $name);
} catch (Throwable $e) {
    error_log('Accounting contracts download log: ' . $e->getMessage());
    http_response_code(500);
    exit('The download could not be recorded. Please try again.');
}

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
