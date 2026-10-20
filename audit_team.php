<?php
/* V2.686: My Audit Team - Audit Team Coordinator (role TC, department AUDIT) only.
 * Lists the AUDIT Staff accounts, creates new Staff/AUDIT accounts (same password rule and hashing as users.php
 * add_user) and deactivates/reactivates them. Role and department are fixed on the server; every other role,
 * department and the TC's own account are refused (ordesk_audit_tc_can_manage_account). No password reset here.
 * Accounts live in the same users table, so they show at once in the System Admin User Management list. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/password_policy.php';
require_once __DIR__ . '/helpers/admin_user_control.php';

ordesk_require_login();
if (!ordesk_is_audit_tc()) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
        exit('My Audit Team is for the Audit Team Coordinator only.');
    }
    ordesk_forbidden('My Audit Team is for the Audit Team Coordinator only.');
}
require_csrf_for_post();

function ateam_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function ateam_flash($type, $message) { $_SESSION['ateam_flash_' . $type] = (string) $message; }
function ateam_take_flash($type) { $k = 'ateam_flash_' . $type; $m = (string) ($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function ateam_redirect() { header('Location: audit_team.php'); exit; }

/* Same activity_logs shape as users.php userManagementLog (module USER_MANAGEMENT), with the TC name in the details. */
function ateam_log($conn, $action, $reference, $details)
{
    $check = @mysqli_query($conn, "SHOW TABLES LIKE 'activity_logs'");
    if (!$check || mysqli_num_rows($check) === 0) return;
    $tcName = trim((string) ($_SESSION['full_name'] ?? ''));
    $via = '';
    if (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()) {
        $actor = ordesk_admin_actor_snapshot();
        $via = trim((string) ($actor['email'] ?? ''));
    }
    $details = 'Team Coordinator ' . ($tcName !== '' ? $tcName : (string) ($_SESSION['email'] ?? '')) . ($via !== '' ? ' (via ' . $via . ')' : '') . ': ' . $details;
    $userId = intval($_SESSION['user_id'] ?? 0);
    $email = (string) ($_SESSION['email'] ?? '');
    $role = (string) ($_SESSION['role'] ?? '');
    $branch = (string) ($_SESSION['branch'] ?? '');
    $module = 'USER_MANAGEMENT';
    $stmt = @mysqli_prepare($conn, 'INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)');
    if (!$stmt) return;
    mysqli_stmt_bind_param($stmt, 'isssssss', $userId, $email, $role, $branch, $module, $action, $reference, $details);
    @mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function ateam_get_user($conn, $id)
{
    $stmt = mysqli_prepare($conn, 'SELECT id,full_name,email,role,department,status FROM users WHERE id=? LIMIT 1');
    if (!$stmt) return null;
    $id = intval($id);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

/* ---------------------------------------------------------------- POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_staff') {
        // Role and department are fixed here; anything posted for them is ignored on purpose.
        $role = 'STAFF';
        $department = 'AUDIT';
        $fullName = trim(preg_replace('/\s+/', ' ', (string) ($_POST['full_name'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = trim((string) ($_POST['password'] ?? ''));
        $confirm = trim((string) ($_POST['password_confirm'] ?? ''));
        $postedRole = strtoupper(trim((string) ($_POST['role'] ?? 'STAFF')));
        $postedDepartment = strtoupper(trim((string) ($_POST['department'] ?? 'AUDIT')));

        if ($postedRole !== 'STAFF' || $postedDepartment !== 'AUDIT') {
            ateam_log($conn, 'CREATE_USER_BLOCKED', $email !== '' ? $email : '-', 'Tried to create a ' . $postedRole . ' / ' . $postedDepartment . ' account. Only STAFF / AUDIT is allowed.');
            ateam_flash('error', 'You can only create Staff accounts in the AUDIT department.');
            ateam_redirect();
        }
        if ($fullName === '' || $email === '' || $password === '') {
            ateam_flash('error', 'Full name, email and password are required.');
            ateam_redirect();
        }
        if (mb_strlen($fullName) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) {
            ateam_flash('error', 'Please enter a valid name and email address.');
            ateam_redirect();
        }
        if (!hash_equals($password, $confirm)) {
            ateam_flash('error', 'The two passwords do not match.');
            ateam_redirect();
        }
        [$passwordOk, $passwordError] = ordesk_validate_password_policy($password, $email, $fullName);
        if (!$passwordOk) {
            ateam_flash('error', $passwordError);
            ateam_redirect();
        }
        $check = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($check, 's', $email);
        mysqli_stmt_execute($check);
        $exists = mysqli_stmt_get_result($check);
        if ($exists && mysqli_num_rows($exists) > 0) {
            ateam_flash('error', 'Email already exists.');
            ateam_redirect();
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $branch = '';
        $scTag = '';
        $status = 'ACTIVE';
        $stmt = mysqli_prepare($conn, 'INSERT INTO users (full_name, email, password_hash, role, department, branch, sc_tag, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssssssss', $fullName, $email, $passwordHash, $role, $department, $branch, $scTag, $status);
        if ($stmt && mysqli_stmt_execute($stmt)) {
            $newId = intval(mysqli_insert_id($conn));
            ateam_log($conn, 'CREATE_USER', $email, 'Created Staff account (AUDIT) for ' . $fullName . ' / user_id=' . $newId . '.');
            ateam_flash('success', 'Account created for ' . $fullName . '. Give the password to the staff member privately.');
        } else {
            error_log('ORDESK My Audit Team create: ' . mysqli_error($conn));
            ateam_flash('error', 'Failed to create the account.');
        }
        ateam_redirect();
    }

    if ($action === 'set_status') {
        $target = ateam_get_user($conn, intval($_POST['user_id'] ?? 0));
        $newStatus = strtoupper(trim((string) ($_POST['status'] ?? '')));
        [$allowed, $reason] = ordesk_audit_tc_can_manage_account($target);
        if (!$allowed || !in_array($newStatus, ['ACTIVE', 'INACTIVE'], true)) {
            ateam_log($conn, 'CHANGE_USER_STATUS_BLOCKED', (string) ($target['email'] ?? ('user_id=' . intval($_POST['user_id'] ?? 0))), $allowed ? 'Invalid status.' : $reason);
            ateam_flash('error', $allowed ? 'Choose Deactivate or Reactivate.' : $reason);
            ateam_redirect();
        }
        if (strtoupper((string) $target['status']) === $newStatus) {
            ateam_flash('success', $target['full_name'] . ' is already ' . $newStatus . '.');
            ateam_redirect();
        }
        $stmt = mysqli_prepare($conn, "UPDATE users SET status = ? WHERE id = ? AND UPPER(role) = 'STAFF' AND UPPER(department) = 'AUDIT'");
        $targetId = intval($target['id']);
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $targetId);
        if ($stmt && mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
            ateam_log($conn, 'CHANGE_USER_STATUS', (string) $target['email'], ($newStatus === 'ACTIVE' ? 'Reactivated ' : 'Deactivated ') . $target['full_name'] . ' (Staff, AUDIT). Status ' . $target['status'] . ' -> ' . $newStatus . '.');
            ateam_flash('success', $target['full_name'] . ($newStatus === 'ACTIVE' ? ' was reactivated.' : ' was deactivated and can no longer sign in.'));
        } else {
            ateam_flash('error', 'Failed to change the account status.');
        }
        ateam_redirect();
    }

    ateam_flash('error', 'Unknown action.');
    ateam_redirect();
}

/* ---------------------------------------------------------------- page data */
$success = ateam_take_flash('success');
$error = ateam_take_flash('error');
$staff = [];
$res = mysqli_query($conn, "SELECT id,full_name,email,status,created_at FROM users WHERE UPPER(role)='STAFF' AND UPPER(department)='AUDIT' ORDER BY FIELD(UPPER(status),'ACTIVE') DESC, full_name ASC");
while ($res && ($row = mysqli_fetch_assoc($res))) $staff[] = $row;
$activeCount = count(array_filter($staff, function ($u) { return strtoupper((string) $u['status']) === 'ACTIVE'; }));
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My Audit Team | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<!-- patch-v2.686 -->
<meta name="ordesk-build" content="audit_team V2.686">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/dorm.css?v=2.626">
</head><body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
<?php if ($success !== ''): ?><div class="alert success"><?php echo ateam_h($success); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error"><?php echo ateam_h($error); ?></div><?php endif; ?>

<div class="hero"><div><h1>My Audit Team</h1><p>Audit Staff accounts. You can add Staff accounts and deactivate or reactivate them. Role, department and passwords of existing accounts stay with System Admin.</p></div><span class="pill blue">TEAM COORDINATOR</span></div>

<div class="panel">
    <div class="section-title"><div><h2>Audit Staff</h2><div class="meta"><?php echo number_format($activeCount); ?> active · <?php echo number_format(count($staff) - $activeCount); ?> inactive. A deactivated account cannot sign in.</div></div></div>
    <?php if (!$staff): ?><div class="empty">No Audit Staff accounts yet.</div><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
    <?php foreach ($staff as $u): $isActive = strtoupper((string) $u['status']) === 'ACTIVE'; ?>
        <tr>
            <td><strong><?php echo ateam_h($u['full_name']); ?></strong><div class="sub">Staff · AUDIT</div></td>
            <td><?php echo ateam_h($u['email']); ?></td>
            <td><span class="pill <?php echo $isActive ? 'green' : 'gray'; ?>"><?php echo ateam_h(strtoupper((string) $u['status'])); ?></span></td>
            <td><?php echo ateam_h($u['created_at'] ? date('M j, Y', strtotime($u['created_at'])) : '—'); ?></td>
            <td>
                <form method="post" style="display:inline" onsubmit="return confirm('<?php echo $isActive ? 'Deactivate' : 'Reactivate'; ?> <?php echo ateam_h(addslashes($u['full_name'])); ?>?');"><?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="set_status"><input type="hidden" name="user_id" value="<?php echo intval($u['id']); ?>">
                    <input type="hidden" name="status" value="<?php echo $isActive ? 'INACTIVE' : 'ACTIVE'; ?>">
                    <button class="btn <?php echo $isActive ? 'btn-danger' : 'btn-success'; ?> btn-sm" type="submit"><?php echo $isActive ? 'Deactivate' : 'Reactivate'; ?></button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="section-title"><div><h2>Add Account</h2><div class="meta">Creates a Staff account in the AUDIT department (fixed). It appears at once in System Admin User Management. Password: at least 8 characters with upper case, lower case and a number. Password reset is done by System Admin.</div></div></div>
    <form method="post" data-busy-submit autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="add_staff">
        <div class="dashboard-filter-grid">
            <div class="form-group"><label>Full Name *</label><input name="full_name" maxlength="160" required></div>
            <div class="form-group"><label>Email *</label><input type="email" name="email" maxlength="160" required></div>
            <div class="form-group"><label>Initial Password *</label><input type="password" name="password" minlength="8" autocomplete="new-password" required></div>
            <div class="form-group"><label>Confirm Password *</label><input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required></div>
            <div class="form-group"><label>Role</label><input value="Staff" readonly></div>
            <div class="form-group"><label>Department</label><input value="AUDIT" readonly></div>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Create Account</button></div>
    </form>
</div>
</div>
<script src="assets/dorm.js?v=2.623" defer></script>
</body></html>
