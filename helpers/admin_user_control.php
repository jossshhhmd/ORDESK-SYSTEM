<?php
/* PATCH 362: Shared System Admin + MIS Open Workspace support access. */
/* PATCH 254: Simple System Admin Open Workspace access, session registry, and account helpers. */

if (!function_exists('ordesk_admin_control_table_exists')) {
    function ordesk_admin_control_table_exists($conn, $table) {
        if (!$conn) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $r = @mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
        return $r && mysqli_num_rows($r) > 0;
    }
}

if (!function_exists('ordesk_admin_control_column_exists')) {
    function ordesk_admin_control_column_exists($conn, $table, $column) {
        if (!$conn || !ordesk_admin_control_table_exists($conn, $table)) return false;
        $safe = mysqli_real_escape_string($conn, (string)$column);
        $qt = '`' . str_replace('`', '``', (string)$table) . '`';
        $r = @mysqli_query($conn, "SHOW COLUMNS FROM $qt LIKE '$safe'");
        return $r && mysqli_num_rows($r) > 0;
    }
}

if (!function_exists('ordesk_admin_control_ensure_tables')) {
    function ordesk_admin_control_ensure_tables($conn) {
        if (!$conn) return false;
        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS ordesk_admin_mode_audit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            admin_user_id INT NOT NULL,
            admin_email VARCHAR(160) NOT NULL DEFAULT '',
            target_user_id INT NOT NULL,
            target_email VARCHAR(160) NOT NULL DEFAULT '',
            mode VARCHAR(20) NOT NULL DEFAULT 'ACCESS',
            action VARCHAR(40) NOT NULL,
            details VARCHAR(500) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_admin_mode_target (target_user_id, created_at),
            KEY idx_admin_mode_admin (admin_user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS ordesk_session_registry (
            session_key CHAR(64) NOT NULL,
            user_id INT NOT NULL,
            actor_admin_id INT NULL,
            mode VARCHAR(20) NOT NULL DEFAULT 'NORMAL',
            ip_address VARCHAR(64) NULL,
            user_agent VARCHAR(255) NULL,
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL,
            PRIMARY KEY (session_key),
            KEY idx_session_user_active (user_id, revoked_at, last_seen_at),
            KEY idx_session_actor (actor_admin_id, last_seen_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return true;
    }
}


if (!function_exists('ordesk_workspace_access_actor_allowed')) {
    function ordesk_workspace_access_actor_allowed($snapshot = null) {
        $src = is_array($snapshot) ? $snapshot : $_SESSION;
        $role = strtoupper(trim((string)($src['role'] ?? '')));
        $department = strtoupper(trim((string)($src['department'] ?? '')));
        if ($role === 'ADMIN') return true;
        return in_array($role, ['STAFF', 'MANAGER'], true)
            && in_array($department, ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'], true);
    }
}

if (!function_exists('ordesk_workspace_actor_label')) {
    function ordesk_workspace_actor_label($snapshot = null) {
        $src = is_array($snapshot) ? $snapshot : ($_SESSION['ordesk_admin_actor'] ?? $_SESSION);
        $role = strtoupper(trim((string)($src['role'] ?? '')));
        return $role === 'ADMIN' ? 'System Admin' : 'MIS Support';
    }
}

if (!function_exists('ordesk_workspace_actor_is_system_admin')) {
    function ordesk_workspace_actor_is_system_admin() {
        $actor = ordesk_admin_actor_snapshot();
        if ($actor) return strtoupper(trim((string)($actor['role'] ?? ''))) === 'ADMIN';
        return strtoupper(trim((string)($_SESSION['role'] ?? ''))) === 'ADMIN';
    }
}

if (!function_exists('ordesk_admin_actor_snapshot')) {
    function ordesk_admin_actor_snapshot() {
        $v = $_SESSION['ordesk_admin_actor'] ?? null;
        return is_array($v) ? $v : null;
    }
}

if (!function_exists('ordesk_admin_mode_active')) {
    function ordesk_admin_mode_active() {
        return !empty($_SESSION['ordesk_admin_mode']) && (bool)ordesk_admin_actor_snapshot();
    }
}

if (!function_exists('ordesk_admin_mode_name')) {
    function ordesk_admin_mode_name() {
        return ordesk_admin_mode_active() ? 'ACCESS' : '';
    }
}

/* Backward-compatible helpers from PATCH 253. PATCH 254 has one fully interactive Admin Access mode only. */
if (!function_exists('ordesk_admin_is_view_mode')) {
    function ordesk_admin_is_view_mode() { return false; }
}
if (!function_exists('ordesk_admin_is_test_mode')) {
    function ordesk_admin_is_test_mode() { return false; }
}

if (!function_exists('ordesk_admin_actor_id')) {
    function ordesk_admin_actor_id() {
        $a = ordesk_admin_actor_snapshot();
        return intval($a['user_id'] ?? 0);
    }
}

if (!function_exists('ordesk_admin_actor_email')) {
    function ordesk_admin_actor_email() {
        $a = ordesk_admin_actor_snapshot();
        return (string)($a['email'] ?? '');
    }
}

if (!function_exists('ordesk_admin_target_label')) {
    function ordesk_admin_target_label() {
        return trim((string)($_SESSION['full_name'] ?? 'User'));
    }
}

if (!function_exists('ordesk_admin_mode_audit')) {
    function ordesk_admin_mode_audit($conn, $action, $mode, $targetUserId, $targetEmail, $details = '') {
        if (!$conn) return;
        ordesk_admin_control_ensure_tables($conn);
        if (!ordesk_admin_control_table_exists($conn, 'ordesk_admin_mode_audit')) return;
        $actor = ordesk_admin_actor_snapshot();
        $adminId = intval($actor['user_id'] ?? ($_SESSION['user_id'] ?? 0));
        $adminEmail = (string)($actor['email'] ?? ($_SESSION['email'] ?? ''));
        $stmt = @mysqli_prepare($conn, "INSERT INTO ordesk_admin_mode_audit (admin_user_id,admin_email,target_user_id,target_email,mode,action,details) VALUES (?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isissss', $adminId, $adminEmail, $targetUserId, $targetEmail, $mode, $action, $details);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('ordesk_admin_workspace_home')) {
    function ordesk_admin_workspace_home($user) {
        $role = strtoupper(trim((string)($user['role'] ?? '')));
        if ($role === 'STOCK_CONTROL_VIEWER') return 'reports.php?type=jobs';
        return 'dashboard.php';
    }
}

if (!function_exists('ordesk_admin_open_workspace')) {
    function ordesk_admin_open_workspace($conn, $targetUserId) {
        $actorLabel = ordesk_workspace_actor_label();
        if (ordesk_admin_mode_active()) return [false, 'Return to ' . $actorLabel . ' before opening another workspace.', 'admin_users_control.php'];
        if (!ordesk_workspace_access_actor_allowed()) return [false, 'Only System Admin or authorized MIS Support can open another user workspace.', 'dashboard.php'];

        $targetUserId = intval($targetUserId);
        $stmt = @mysqli_prepare($conn, "SELECT id,full_name,email,role,department,branch,sc_tag,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return [false, 'Unable to load user account.', 'admin_users_control.php'];
        mysqli_stmt_bind_param($stmt, 'i', $targetUserId);
        mysqli_stmt_execute($stmt);
        $r = mysqli_stmt_get_result($stmt);
        $u = $r ? mysqli_fetch_assoc($r) : null;
        mysqli_stmt_close($stmt);

        if (!$u) return [false, 'User account not found.', 'admin_users_control.php'];
        if (intval($u['id'] ?? 0) === intval($_SESSION['user_id'] ?? 0)) return [false, 'You are already using this account.', 'admin_users_control.php'];
        if (strtoupper((string)($u['role'] ?? '')) === 'ADMIN') return [false, 'System Admin accounts cannot be opened through Support Access.', 'admin_users_control.php'];
        if (strtoupper((string)($u['status'] ?? '')) !== 'ACTIVE') return [false, 'This account is inactive. Activate it first before opening its workspace.', 'admin_users_control.php?user_id=' . intval($u['id'])];

        $actor = [
            'user_id' => intval($_SESSION['user_id'] ?? 0),
            'full_name' => (string)($_SESSION['full_name'] ?? ''),
            'email' => (string)($_SESSION['email'] ?? ''),
            'role' => (string)($_SESSION['role'] ?? ''),
            'department' => (string)($_SESSION['department'] ?? ''),
            'branch' => (string)($_SESSION['branch'] ?? ''),
            'sc_tag' => (string)($_SESSION['sc_tag'] ?? '')
        ];

        $_SESSION['ordesk_admin_actor'] = $actor;
        $_SESSION['ordesk_admin_mode'] = 'ACCESS';
        $_SESSION['ordesk_admin_target_user_id'] = intval($u['id']);
        $_SESSION['ordesk_admin_mode_started_at'] = date('Y-m-d H:i:s');
        $_SESSION['user_id'] = intval($u['id']);
        require_once __DIR__.'/personnel_access.php';
        pacc_capture($conn,intval($u['id']));
        $_SESSION['full_name'] = (string)$u['full_name'];
        $_SESSION['email'] = (string)$u['email'];
        $_SESSION['role'] = strtoupper((string)$u['role']);
        $_SESSION['department'] = strtoupper((string)$u['department']);
        $_SESSION['branch'] = strtoupper((string)$u['branch']);
        $_SESSION['sc_tag'] = strtoupper((string)$u['sc_tag']);
        // V2.1116: keep the same session ID on switching. Regenerating deleted the old ID while polls
        // were still in flight; their blank cookie replaced the good one ("Invalid security token").

        ordesk_admin_mode_audit($conn, 'OPEN_WORKSPACE', 'ACCESS', intval($u['id']), (string)$u['email'], $actorLabel . ' opened this user workspace for troubleshooting.');
        return [true, '', ordesk_admin_workspace_home($u)];
    }
}

if (!function_exists('ordesk_admin_stop_mode')) {
    function ordesk_admin_stop_mode($conn) {
        $actor = ordesk_admin_actor_snapshot();
        if (!$actor) return [false, 'No active Support Access session.'];
        $targetId = intval($_SESSION['user_id'] ?? 0);
        $targetEmail = (string)($_SESSION['email'] ?? '');
        $actorLabel = ordesk_workspace_actor_label($actor);
        ordesk_admin_mode_audit($conn, 'RETURN_ADMIN', 'ACCESS', $targetId, $targetEmail, 'Returned to ' . $actorLabel . '.');
        $_SESSION['user_id'] = intval($actor['user_id'] ?? 0);
        $_SESSION['full_name'] = (string)($actor['full_name'] ?? '');
        $_SESSION['email'] = (string)($actor['email'] ?? '');
        $_SESSION['role'] = strtoupper((string)($actor['role'] ?? 'ADMIN'));
        $_SESSION['department'] = strtoupper((string)($actor['department'] ?? 'ADMIN'));
        $_SESSION['branch'] = strtoupper((string)($actor['branch'] ?? ''));
        $_SESSION['sc_tag'] = strtoupper((string)($actor['sc_tag'] ?? ''));
        unset($_SESSION['ordesk_admin_actor'], $_SESSION['ordesk_admin_mode'], $_SESSION['ordesk_admin_target_user_id'], $_SESSION['ordesk_admin_mode_started_at']);
        // Same session ID on purpose (see ordesk_admin_open_workspace).
        return [true, ''];
    }
}

if (!function_exists('ordesk_admin_register_session')) {
    function ordesk_admin_register_session($conn) {
        if (!$conn || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) return;
        require_once __DIR__.'/personnel_access.php';
        pacc_enforce($conn);
        ordesk_admin_control_ensure_tables($conn);
        if (!ordesk_admin_control_table_exists($conn, 'ordesk_session_registry')) return;
        $key = hash('sha256', session_id());
        $userId = intval($_SESSION['user_id']);
        $actorId = ordesk_admin_actor_id();
        $actorParam = $actorId > 0 ? $actorId : null;
        $mode = ordesk_admin_mode_active() ? 'ACCESS' : 'NORMAL';
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $check = @mysqli_prepare($conn, "SELECT revoked_at FROM ordesk_session_registry WHERE session_key=? LIMIT 1");
        if ($check) {
            mysqli_stmt_bind_param($check, 's', $key);
            mysqli_stmt_execute($check);
            $res = mysqli_stmt_get_result($check);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($check);
            if ($row && !empty($row['revoked_at'])) {
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
                }
                session_destroy();
                if (PHP_SAPI !== 'cli') {
                    header('Location: login.php?session=ended');
                    exit;
                }
                return;
            }
        }

        $actorSql = $actorParam === null ? 'NULL' : intval($actorParam);
        $safeMode = mysqli_real_escape_string($conn, $mode);
        $safeIp = mysqli_real_escape_string($conn, $ip);
        $safeUa = mysqli_real_escape_string($conn, $ua);
        $safeKey = mysqli_real_escape_string($conn, $key);
        @mysqli_query($conn, "INSERT INTO ordesk_session_registry (session_key,user_id,actor_admin_id,mode,ip_address,user_agent,started_at,last_seen_at,revoked_at)
            VALUES ('$safeKey',$userId,$actorSql,'$safeMode','$safeIp','$safeUa',NOW(),NOW(),NULL)
            ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),actor_admin_id=VALUES(actor_admin_id),mode=VALUES(mode),ip_address=VALUES(ip_address),user_agent=VALUES(user_agent),last_seen_at=NOW()");
    }
}

if (!function_exists('ordesk_admin_enforce_view_only')) {
    function ordesk_admin_enforce_view_only() { /* PATCH 254: removed — Admin Access is intentionally interactive. */ }
}

if (!function_exists('ordesk_admin_register_test_record')) {
    function ordesk_admin_register_test_record($conn, $module, $table, $recordId, $recordCode = '') { /* PATCH 254: TEST AS removed. */ }
}

if (!function_exists('ordesk_admin_force_logout_user')) {
    function ordesk_admin_force_logout_user($conn, $targetUserId) {
        ordesk_admin_control_ensure_tables($conn);
        if (!ordesk_admin_control_table_exists($conn, 'ordesk_session_registry')) return 0;
        $targetUserId = intval($targetUserId);
        if ($targetUserId <= 0) return 0;
        @mysqli_query($conn, "UPDATE ordesk_session_registry SET revoked_at=NOW() WHERE user_id=$targetUserId AND actor_admin_id IS NULL AND revoked_at IS NULL");
        return max(0, intval(mysqli_affected_rows($conn)));
    }
}

if (!function_exists('ordesk_admin_access_modules_for_user')) {
    function ordesk_admin_access_modules_for_user($user) {
        $role = strtoupper(trim((string)($user['role'] ?? '')));
        $dep = strtoupper(trim((string)($user['department'] ?? '')));
        $branch = strtoupper(trim((string)($user['branch'] ?? '')));
        if ($role === 'ADMIN') return ['Home','Issue Center','User Control','Reports','System Tools','All Operational Modules'];
        // V2.970: every non-admin role also gets the "CEO Approvals" link.
        if ($role === 'CEO') return ['Home','Approval','Notifications','System Support','Profile'];
        if ($role === 'STOCK_CONTROL_VIEWER') return ['Jobs Reports','CSV Export','Excel by Service','Print','LGT Ticketing'];
        if ($role === 'STOCK_CONTROL') return ['Home','Pouch Delivery','Display Asset','Stock Requests','Jobs Ticketing','Goldsmith Processing','Reports','LGT Ticketing'];
        if ($role === 'RETAIL') {
            if ($branch === 'SWASIA') return ['Jobs Ticketing','Goldsmith Processing','Jobs Reports','LGT Ticketing'];
            $m = ['Home','Pouch Delivery','Display Asset','Stock Requests','Supply Requests','Billing Ticketing','Sales Payment Approval','Jobs Ticketing','Marketing Requests','Audit Notices'];
            if (in_array($branch, ['OFAR','OGAL','OMOA','OBIC'], true)) $m[] = 'Goldsmith Processing';
            $m[] = 'LGT Ticketing';
            return $m;
        }
        if (in_array($dep, ['BILLING','BILLING AND COLLECTION'], true)) return ['Home','Jobs Billing','Sales Payment Approval','Branch Requests','Reports','History','LGT Ticketing'];
        if ($dep === 'ADMIN OFFICE') { $m=['Home','Stock Requests','Supply Processing','Inventory','Stock Movements','Reports','History']; if ($role==='MANAGER') { $m[]='Manager Approvals'; $m[]='Manager Telegram Link'; } $m[] = 'LGT Ticketing'; return $m; }
        if ($dep === 'ADL') return ['Home','Supply Approval','Branch Overview','Reports','LGT Ticketing'];
        if (in_array($dep, ['PMMD','PMDD'], true)) return ['Home','Pouch Courier Queue','Pouch Tracking','LGT Ticketing'];
        if ($role === 'HR' || ordesk_is_hr_profile_department($dep, $role)) return ['Home','LGT Approval','LOG Approval','Admin Tickets','MIS Ticketing','System Support'];
        if ($dep === 'MANPOWER PLANNING') return ['Home','Audit Charges','Jobs Audit','Reports','Audit Directory','Admin Section Directory','MIS Directory','LGT Ticketing']; // V2.967
        if ($dep === 'AUDIT') return $role === 'TC' ? ['Home','Audit Notices','Charges Report','Reports','Audit Directory','My Audit Team','LGT Ticketing'] : ['Home','Audit Notices','Charges Report','Reports','LGT Ticketing']; // V2.686
        if (in_array($dep, ['CREATIVES / MARKETING','CREATIVE MARKETING / ONLINE'], true)) return ['Home','Materials','Requests','Secure Storage','Reports','LGT Ticketing'];
        return ['Home','Profile','LGT Ticketing'];
    }
}

if (!function_exists('ordesk_admin_user_warnings')) {
    function ordesk_admin_user_warnings($user) {
        $w = [];
        $role = strtoupper(trim((string)($user['role'] ?? '')));
        $dep = strtoupper(trim((string)($user['department'] ?? '')));
        $branch = strtoupper(trim((string)($user['branch'] ?? '')));
        $tag = strtoupper(trim((string)($user['sc_tag'] ?? '')));
        $status = strtoupper(trim((string)($user['status'] ?? '')));
        if ($status !== 'ACTIVE') $w[] = 'Inactive';
        if ($role === 'CEO') { if ($dep !== 'EXECUTIVE') $w[] = 'CEO department should be Executive'; if ($branch !== '' || $tag !== '') $w[] = 'CEO workspace conflict'; }
        if ($role === 'RETAIL' && $branch === '') $w[] = 'Missing branch';
        if ($role === 'STOCK_CONTROL' && $tag === '') $w[] = 'Missing SC tag';
        if ($role === 'STOCK_CONTROL' && $dep !== 'STOCK MANAGEMENT') $w[] = 'Wrong Stock Control department';
        if ($role === 'STOCK_CONTROL_VIEWER' && ($tag !== '' || $branch !== '')) $w[] = 'Reports-only access conflict';
        if (in_array($role, ['STAFF','MANAGER','TC'], true) && $dep === '') $w[] = 'Missing department';
        if (function_exists('ordesk_is_production') && ordesk_is_production() && str_ends_with(strtolower((string)($user['email'] ?? '')), '@monitoring.local')) $w[] = 'Local/demo email';
        return $w;
    }
}
?>
