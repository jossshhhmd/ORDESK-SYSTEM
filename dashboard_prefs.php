<?php
/* V2.660: save / remove ONE dashboard preference of the signed-in user (chart colours, Graph Options). Never reads dashboard data, never
 * touches totals or filters. Needs: POST, CSRF, a session, and View access to the dashboard module the preference belongs to.
 * A user can only ever change his / her own rows. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false, 'message' => 'Use the dashboard.']); exit; }
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/dashboard_prefs.php';
try {
    if (empty($_SESSION['user_id']) || !is_string($_POST['csrf_token'] ?? null) || !verify_csrf_token($_POST['csrf_token'])) throw new RuntimeException('Your session changed. Reload the dashboard.');
    $module = (string) ($_POST['module'] ?? '');
    $access = ['audit_directory' => 'AUDIT_DIRECTORY', 'admin_office_directory' => 'ADMIN_OFFICE_DIRECTORY', 'mis_directory' => 'MIS_DIRECTORY', 'adjustment' => 'ADJUSTMENT_REPORT', 'charges' => 'CHARGES_DASHBOARD', 'dorm' => 'DORM', 'audit_calendar' => 'AUDIT_CALENDAR', 'mis_calendar' => 'MIS_CALENDAR', 'admin_calendar' => 'ADMIN_CALENDAR', 'system_support' => ''];
    if (!isset($access[$module])) throw new RuntimeException('Unknown dashboard.');
    // V2.808: the Support Dashboard is shown only to support operators, so only they may save its settings.
    if ($module === 'system_support' && !ordesk_is_system_support_operator()) throw new RuntimeException('Your account does not have access to this dashboard.');
    $role = strtoupper(trim((string) ($_SESSION['role'] ?? '')));
    $department = strtoupper(trim((string) ($_SESSION['department'] ?? '')));
    // Same gate as the Adjustment report itself (dashboard_report_authorize.php).
    if ($module === 'adjustment' && !($role === 'ADMIN' || (in_array(ordesk_effective_role($role), ['STAFF', 'MANAGER'], true) && ($department === 'AUDIT' || ordesk_parent_manager_covers(['AUDIT']))))) throw new RuntimeException('Your account does not have Adjustment report access.');
    if ($module !== 'system_support' && !ordesk_can_access_module($access[$module])) throw new RuntimeException('Your account does not have access to this dashboard.');
    $key = (string) ($_POST['key'] ?? '');
    if (!dpref_valid_key($key)) throw new RuntimeException('Invalid preference.');
    $userId = intval($_SESSION['user_id']);
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'remove') $ok = dpref_remove($conn, $userId, $key);
    else {
        $value = $_POST['value'] ?? null;
        if (!is_string($value)) throw new RuntimeException('Invalid preference.');
        $ok = dpref_save($conn, $userId, $module, $key, $value);
    }
    // Not an error for the user: without the table (no CREATE permission) the browser copy keeps working; the page stops sending saves.
    echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'unavailable' => true]);
} catch (RuntimeException $e) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
