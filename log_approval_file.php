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
if (!$row) ordesk_not_found('File not found.');
// IDOR: re-check the request against the access matrix, never trust the id alone.
if (!loa_can_view($row, loa_actor())) ordesk_forbidden();

apf_deliver($conn, 'loa', $row);
