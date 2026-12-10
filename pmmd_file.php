<?php
/* V2.1023: PMMD Tracking private file stream (PMMD TC only; mirrors admin_ticket_file.php). ?id = pmmd_files id. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/pmmd_tracking.php';

ordesk_require_login();
if (!ordesk_is_pmmd_tc()) ordesk_forbidden('PMMD Team Coordinator access required.');
if (!pmmd_schema_ready($conn)) ordesk_not_found('File not found.');
$file = pmmd_file($conn, intval($_GET['id'] ?? 0)); // row must exist and not be archived
if (!$file) ordesk_not_found('File not found.');

$storageRoot = realpath(__DIR__ . '/private_storage/pmmd_tracking');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$file['path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if (strpos($relative, 'private_storage/pmmd_tracking/') !== 0 || $storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    ordesk_not_found('File not found.');
}

$name = basename((string)($file['original_name'] ?? 'attachment'));
$mime = trim((string)($file['mime'] ?? '')) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true) && !isset($_GET['download']);
header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $name) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (!($inline && $mime === 'application/pdf')) header('Content-Security-Policy: sandbox'); // PDFs need the viewer; type is fixed + nosniff
readfile($absolute);
exit;
