<?php
/* check.php helper (auto_prepend_file for its private php -S server): LOG approver list + fake login. Fixture DB only. */
define('ORDESK_LOG_APPROVER_EMAILS', ['log@check.test']);
require __DIR__ . '/../charges-billing-flow/http_prepend.php';
