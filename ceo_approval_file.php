<?php
/* V2.970: Permission-checked CEO Approvals attachment delivery (copy of accounting_payment_file.php). ?id = request id. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/ceo_approvals.php';

ordesk_require_login();
ordesk_require_module_access('CEO_APPROVALS');
if (!ca_ready($conn)) { http_response_code(503); exit('LGT Approvals is not set up yet.'); }
$id = intval($_GET['id'] ?? 0);
$row = $id > 0 ? ca_get($conn, $id) : null;
if (!$row) ordesk_not_found('File not found.');
// IDOR: re-check the request against the access matrix, never trust the id alone.
if (!ca_can_view($row, ca_actor())) ordesk_forbidden();

apf_deliver($conn, 'ca', $row);
