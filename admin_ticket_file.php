<?php
/* V2.1013: Permission-checked Admin Ticketing attachment delivery (mirrors ceo_approval_file.php). ?id = admin_ticket_files id. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/admin_tickets.php';

ordesk_require_login();
ordesk_require_module_access('ADMIN_TICKETS');
if (!adt_ready($conn)) { http_response_code(503); exit('Admin Tickets is not set up yet.'); }
$file = adt_file($conn, intval($_GET['id'] ?? 0));
if (!$file) ordesk_not_found('File not found.');
// IDOR: re-check the ticket against the access matrix, never trust the id alone.
if (!adt_can_view(adt_get($conn, (int)$file['ticket_id']), adt_actor())) ordesk_forbidden();

$storageRoot = realpath(__DIR__ . '/private_storage/admin_tickets');
$relative = str_replace(['\\', "\0"], ['/', ''], (string)$file['path']);
$absolute = realpath(__DIR__ . '/' . ltrim($relative, '/'));
if (strpos($relative, 'private_storage/admin_tickets/') !== 0 || $storageRoot === false || $absolute === false || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
    ordesk_not_found('File not found.');
}

$name = basename((string)($file['original_name'] ?? 'attachment'));
$mime = trim((string)($file['mime'] ?? '')) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/jpeg'], true) && !isset($_GET['download']);
header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $name) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (!($inline && $mime === 'application/pdf')) header('Content-Security-Policy: sandbox'); // PDFs need the viewer; type is fixed + nosniff
readfile($absolute);
exit;
