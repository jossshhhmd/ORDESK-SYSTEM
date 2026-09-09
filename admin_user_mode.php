<?php
/* PATCH 362: Allow authorized MIS Support to use audited Open Workspace access. */
/* PATCH 295: Sensitive Admin Access throttling. */
/* PATCH 254: Simple System Admin Open Workspace controller. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
require_csrf_for_post();

$action = (string)($_POST['action'] ?? '');

// PATCH 295: throttle repeated privileged workspace-open requests without blocking Return to Admin.
if ($action === 'open_workspace') {
    $retryAfter = security_session_throttle('admin_open_workspace', 8, 60);
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . intval($retryAfter));
        security_event_log($conn, 'ADMIN_ACTION_RATE_LIMIT', 'WARNING', (string)($_SESSION['email'] ?? ''), 'Open Workspace temporarily throttled.', 60);
        $_SESSION['admin_control_error'] = 'Too many Workspace Access requests. Please wait a moment and try again.';
        header('Location: admin_users_control.php');
        exit;
    }
}

if ($action === 'return_admin' || $action === 'stop_mode' || $action === 'switch_user') {
    [$ok, $message] = ordesk_admin_stop_mode($conn);
    if (!$ok && $message !== '') $_SESSION['admin_control_error'] = $message;
    header('Location: admin_users_control.php');
    exit;
}

if (ordesk_admin_mode_active() || !ordesk_workspace_access_actor_allowed()) {
    header('Location: dashboard.php');
    exit;
}

if ($action === 'open_workspace') {
    $target = intval($_POST['user_id'] ?? 0);
    [$ok, $message, $targetUrl] = ordesk_admin_open_workspace($conn, $target);
    if (!$ok) {
        $_SESSION['admin_control_error'] = $message;
        header('Location: ' . ($targetUrl ?: 'admin_users_control.php'));
        exit;
    }
    header('Location: ' . ($targetUrl ?: 'dashboard.php'));
    exit;
}

header('Location: admin_users_control.php');
exit;
?>
