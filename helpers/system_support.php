<?php
/*
PATCH V2 361: System Admin + MIS shared Support Team workspace, assignment, and operator actions.
PATCH V2 341: System Support shared service.
- System-wide support requests and feedback for all authenticated users
- Backend ownership enforcement, admin workflow controls, secure attachments
- Conversation/history, feedback conversion, ratings, notification events
*/

require_once __DIR__ . '/access.php';
require_once __DIR__ . '/upload.php';

if (!function_exists('ss_h')) {
    function ss_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('ss_table_exists')) {
    function ss_table_exists($conn, $table) {
        if (!$conn || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $res = @mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('ss_column_exists')) {
    function ss_column_exists($conn, $table, $column) {
        if (!$conn || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table) || !preg_match('/^[A-Za-z0-9_]+$/', (string)$column)) return false;
        $safeColumn = mysqli_real_escape_string($conn, (string)$column);
        $res = @mysqli_query($conn, "SHOW COLUMNS FROM `" . $table . "` LIKE '$safeColumn'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('ss_ensure_schema')) {
    function ss_ensure_schema($conn) {
        static $done = false;
        if ($done) return true;
        if (!$conn) return false;

        $queries = [];
        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_sequences (
            sequence_date DATE NOT NULL,
            last_number INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (sequence_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_no VARCHAR(32) NOT NULL,
            request_type VARCHAR(40) NOT NULL,
            subject VARCHAR(180) NOT NULL,
            description TEXT NOT NULL,
            module_area VARCHAR(120) NOT NULL DEFAULT 'Other',
            page_path VARCHAR(255) NULL,
            impact VARCHAR(30) NOT NULL DEFAULT 'NORMAL',
            status VARCHAR(30) NOT NULL DEFAULT 'NEEDS_REVIEW',
            internal_priority VARCHAR(20) NOT NULL DEFAULT 'NORMAL',
            internal_note TEXT NULL,
            extra_when_happened VARCHAR(160) NULL,
            extra_permission_needed TEXT NULL,
            extra_report_data_needed TEXT NULL,
            requester_user_id INT NOT NULL,
            assigned_to_user_id INT NULL,
            assigned_by_user_id INT NULL,
            assigned_at DATETIME NULL,
            converted_from_feedback_id BIGINT UNSIGNED NULL,
            submission_token CHAR(64) NULL,
            first_viewed_at DATETIME NULL,
            resolved_at DATETIME NULL,
            closed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_system_support_ticket_no (ticket_no),
            UNIQUE KEY uq_system_support_submission_token (submission_token),
            KEY idx_system_support_requester (requester_user_id, created_at),
            KEY idx_system_support_assignee (assigned_to_user_id, updated_at),
            KEY idx_system_support_status (status, updated_at),
            KEY idx_system_support_type (request_type, updated_at),
            KEY idx_system_support_module (module_area, updated_at),
            KEY idx_system_support_feedback (converted_from_feedback_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_messages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            sender_user_id INT NOT NULL,
            message_text TEXT NOT NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0,
            submission_token CHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_system_support_message_token (submission_token),
            KEY idx_system_support_messages_request (request_id, created_at),
            KEY idx_system_support_messages_sender (sender_user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_feedback (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            category VARCHAR(40) NOT NULL,
            module_area VARCHAR(120) NULL,
            page_path VARCHAR(255) NULL,
            feedback_text TEXT NOT NULL,
            converted_request_id BIGINT UNSIGNED NULL,
            submission_token CHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_system_feedback_token (submission_token),
            KEY idx_system_feedback_user (user_id, created_at),
            KEY idx_system_feedback_category (category, created_at),
            KEY idx_system_feedback_rating (rating, created_at),
            KEY idx_system_feedback_request (converted_request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_attachments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NULL,
            message_id BIGINT UNSIGNED NULL,
            feedback_id BIGINT UNSIGNED NULL,
            uploaded_by INT NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NULL,
            file_size INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_system_support_attachment_request (request_id, created_at),
            KEY idx_system_support_attachment_message (message_id, created_at),
            KEY idx_system_support_attachment_feedback (feedback_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            action_code VARCHAR(60) NOT NULL,
            actor_user_id INT NOT NULL,
            from_status VARCHAR(30) NULL,
            to_status VARCHAR(30) NULL,
            note TEXT NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_system_support_history_request (request_id, created_at),
            KEY idx_system_support_history_actor (actor_user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS support_ratings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            resolved_yes TINYINT(1) NOT NULL DEFAULT 1,
            rating TINYINT UNSIGNED NOT NULL,
            additional_feedback TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_support_rating_request (request_id),
            KEY idx_support_rating_user (user_id, created_at),
            KEY idx_support_rating_value (rating, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $queries[] = "CREATE TABLE IF NOT EXISTS system_support_notification_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            target_user_id INT NULL,
            target_admin TINYINT(1) NOT NULL DEFAULT 0,
            event_type VARCHAR(50) NOT NULL,
            title VARCHAR(160) NOT NULL,
            message VARCHAR(500) NOT NULL,
            actionable TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_support_notification_user (target_user_id, created_at),
            KEY idx_support_notification_admin (target_admin, created_at),
            KEY idx_support_notification_request (request_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        foreach ($queries as $sql) {
            if (@mysqli_query($conn, $sql) === false) {
                error_log('ORDESK System Support schema error: ' . mysqli_error($conn));
                return false;
            }
        }

        // PATCH 361: Upgrade existing System Support tables without requiring a manual SQL import.
        $assignmentColumns = [
            'assigned_to_user_id' => 'INT NULL AFTER requester_user_id',
            'assigned_by_user_id' => 'INT NULL AFTER assigned_to_user_id',
            'assigned_at' => 'DATETIME NULL AFTER assigned_by_user_id',
        ];
        foreach ($assignmentColumns as $column => $definition) {
            if (!ss_column_exists($conn, 'system_support_requests', $column)) {
                if (!@mysqli_query($conn, "ALTER TABLE system_support_requests ADD COLUMN `$column` $definition")) {
                    error_log('ORDESK System Support assignment schema error: ' . mysqli_error($conn));
                    return false;
                }
            }
        }

        $done = true;
        return true;
    }
}

if (!function_exists('ss_request_types')) {
    function ss_request_types() {
        return [
            'SYSTEM_PROBLEM' => 'System Problem',
            'NEW_FEATURE' => 'New Feature',
            'UI_LAYOUT' => 'UI / Layout Improvement',
            'ACCESS_PERMISSION' => 'Access / Permission',
            'REPORT_DATA' => 'Report / Data Request',
            'DATA_CORRECTION' => 'Data Correction',
            'OTHER' => 'Other',
        ];
    }
}

if (!function_exists('ss_statuses')) {
    function ss_statuses() {
        return [
            'NEEDS_REVIEW' => 'Needs Review',
            'PLANNED' => 'Planned',
            'IN_PROGRESS' => 'In Progress',
            'WAITING_FOR_USER' => 'Waiting for User',
            'RESOLVED' => 'Resolved',
            'CLOSED' => 'Closed',
            'REJECTED' => 'Rejected',
            'DEFERRED' => 'Deferred',
        ];
    }
}

if (!function_exists('ss_impacts')) {
    function ss_impacts() {
        return [
            'MINOR' => 'Minor',
            'NORMAL' => 'Normal',
            'BLOCKING' => 'Blocking my work',
        ];
    }
}

if (!function_exists('ss_priorities')) {
    function ss_priorities() {
        return [
            'LOW' => 'Low',
            'NORMAL' => 'Normal',
            'HIGH' => 'High',
            'URGENT' => 'Urgent',
        ];
    }
}

if (!function_exists('ss_feedback_categories')) {
    function ss_feedback_categories() {
        return [
            'SUGGESTION' => 'Suggestion',
            'UI_UX' => 'UI / UX',
            'WORKFLOW' => 'Workflow Improvement',
            'FEATURE_IDEA' => 'Feature Idea',
            'PERFORMANCE' => 'Performance',
            'GENERAL' => 'General Feedback',
        ];
    }
}

if (!function_exists('ss_module_options')) {
    function ss_module_options() {
        return [
            'Home',
            'Audit Dashboard',
            'Charges Monitoring',
            'Audit Monitoring',
            'Stock Requests',
            'Pouch Delivery',
            'Inventory',
            'Reimbursements',
            'Job Ticketing',
            'Billing Ticketing',
            'Sales Payment Approval',
            'HR Ticketing',
            'HR Inventory',
            'Admin Office Supplies',
            'Marketing Materials',
            'Display Asset',
            'Reports',
            'Notifications',
            'Profile Settings',
            'System Support',
            'Other',
        ];
    }
}

if (!function_exists('ss_module_map')) {
    function ss_module_map() {
        return [
            'dashboard.php' => 'Home',
            'audit_dashboard.php' => 'Audit Dashboard',
            'charges_monitoring.php' => 'Charges Monitoring',
            'audit.php' => 'Audit Monitoring',
            'audit_adjustments.php' => 'Audit Monitoring',
            'stock_requests.php' => 'Stock Requests',
            'pouch_delivery.php' => 'Pouch Delivery',
            'inventory.php' => 'Inventory',
            'stock_reimbursements.php' => 'Reimbursements',
            'jobs_ticketing.php' => 'Job Ticketing',
            'billing_ticketing.php' => 'Billing Ticketing',
            'card_ticketing.php' => 'Sales Payment Approval',
            'hr_ticketing.php' => 'HR Ticketing',
            'hr_inventory_request.php' => 'HR Inventory',
            'admin_supplies.php' => 'Admin Office Supplies',
            'creatives.php' => 'Marketing Materials',
            'display_assets.php' => 'Display Asset',
            'reports.php' => 'Reports',
            'notifications.php' => 'Notifications',
            'profile.php' => 'Profile Settings',
            'system_support.php' => 'System Support',
        ];
    }
}

if (!function_exists('ss_detect_current_module')) {
    function ss_detect_current_module($explicitModule = '') {
        $explicitModule = trim((string)$explicitModule);
        if ($explicitModule !== '' && in_array($explicitModule, ss_module_options(), true)) return $explicitModule;

        $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($ref !== '') {
            $path = parse_url($ref, PHP_URL_PATH);
            $page = basename((string)$path);
            $map = ss_module_map();
            if (isset($map[$page]) && $map[$page] !== 'System Support') return $map[$page];
        }
        return 'Other';
    }
}

if (!function_exists('ss_detect_page_path')) {
    function ss_detect_page_path($explicit = '') {
        $explicit = trim((string)$explicit);
        if ($explicit !== '') return substr($explicit, 0, 255);
        $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($ref === '') return '';
        $path = (string)(parse_url($ref, PHP_URL_PATH) ?? '');
        $query = (string)(parse_url($ref, PHP_URL_QUERY) ?? '');
        $value = basename($path) . ($query !== '' ? '?' . $query : '');
        return substr($value, 0, 255);
    }
}

if (!function_exists('ss_is_admin')) {
    function ss_is_admin() {
        return strtoupper(trim((string)($_SESSION['role'] ?? ''))) === 'ADMIN';
    }
}

if (!function_exists('ss_is_support_operator')) {
    function ss_is_support_operator() {
        return function_exists('ordesk_is_system_support_operator')
            ? ordesk_is_system_support_operator()
            : ss_is_admin();
    }
}

if (!function_exists('ss_user_record_is_support_operator')) {
    function ss_user_record_is_support_operator($user) {
        if (!$user) return false;
        $role = strtoupper(trim((string)($user['role'] ?? '')));
        $department = strtoupper(trim((string)($user['department'] ?? '')));
        return $role === 'ADMIN'
            || (in_array($role, ['STAFF','MANAGER'], true)
                && in_array($department, ['MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS'], true));
    }
}

if (!function_exists('ss_support_operator_label')) {
    function ss_support_operator_label() {
        return ss_is_admin() ? 'System Admin' : 'MIS Support';
    }
}

if (!function_exists('ss_get_user')) {
    function ss_get_user($conn, $userId) {
        $userId = intval($userId);
        if ($userId <= 0) return null;
        $stmt = mysqli_prepare($conn, "SELECT id,full_name,email,role,department,branch,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_label')) {
    function ss_label($map, $key, $fallback = '') {
        return $map[$key] ?? ($fallback !== '' ? $fallback : ucwords(strtolower(str_replace('_', ' ', (string)$key))));
    }
}

if (!function_exists('ss_generate_ticket_no')) {
    function ss_generate_ticket_no($conn, $date = null) {
        ss_ensure_schema($conn);
        $date = $date ?: date('Y-m-d');
        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "SELECT last_number FROM system_support_sequences WHERE sequence_date=? FOR UPDATE");
            if (!$stmt) throw new Exception('Unable to prepare support sequence.');
            mysqli_stmt_bind_param($stmt, 's', $date);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);

            if ($row) {
                $next = intval($row['last_number']) + 1;
                $up = mysqli_prepare($conn, "UPDATE system_support_sequences SET last_number=? WHERE sequence_date=?");
                if (!$up) throw new Exception('Unable to update support sequence.');
                mysqli_stmt_bind_param($up, 'is', $next, $date);
                mysqli_stmt_execute($up);
                mysqli_stmt_close($up);
            } else {
                $next = 1;
                $ins = mysqli_prepare($conn, "INSERT INTO system_support_sequences (sequence_date,last_number) VALUES (?,?)");
                if (!$ins) throw new Exception('Unable to create support sequence.');
                mysqli_stmt_bind_param($ins, 'si', $date, $next);
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);
            }

            mysqli_commit($conn);
            return 'SYS-' . date('Ymd', strtotime($date)) . '-' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('ss_history')) {
    function ss_history($conn, $requestId, $action, $fromStatus = '', $toStatus = '', $note = '', $internal = false, $actorId = null) {
        $requestId = intval($requestId);
        $actorId = intval($actorId ?? ($_SESSION['user_id'] ?? 0));
        if ($requestId <= 0 || $actorId <= 0) return false;
        $stmt = mysqli_prepare($conn, "INSERT INTO system_support_history (request_id,action_code,actor_user_id,from_status,to_status,note,is_internal) VALUES (?,?,?,?,?,?,?)");
        if (!$stmt) return false;
        $internalInt = $internal ? 1 : 0;
        mysqli_stmt_bind_param($stmt, 'isisssi', $requestId, $action, $actorId, $fromStatus, $toStatus, $note, $internalInt);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('ss_notify')) {
    function ss_notify($conn, $requestId, $targetUserId, $targetAdmin, $eventType, $title, $message, $actionable = false) {
        $requestId = intval($requestId);
        $targetUserId = $targetUserId === null ? null : intval($targetUserId);
        $targetAdminInt = $targetAdmin ? 1 : 0;
        $actionableInt = $actionable ? 1 : 0;
        if ($requestId <= 0) return false;
        $stmt = mysqli_prepare($conn, "INSERT INTO system_support_notification_events (request_id,target_user_id,target_admin,event_type,title,message,actionable) VALUES (?,?,?,?,?,?,?)");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'iiisssi', $requestId, $targetUserId, $targetAdminInt, $eventType, $title, $message, $actionableInt);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('ss_log_activity')) {
    function ss_log_activity($conn, $action, $reference, $details) {
        if (!ss_table_exists($conn, 'activity_logs')) return;
        $userId = intval($_SESSION['user_id'] ?? 0);
        $email = (string)($_SESSION['email'] ?? '');
        $role = (string)($_SESSION['role'] ?? '');
        $branch = (string)($_SESSION['branch'] ?? '');
        $module = 'SYSTEM_SUPPORT';
        $stmt = mysqli_prepare($conn, "INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isssssss', $userId, $email, $role, $branch, $module, $action, $reference, $details);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('ss_flash')) {
    function ss_flash($type, $message) {
        $_SESSION['system_support_flash_' . $type] = (string)$message;
    }
}

if (!function_exists('ss_get_flash')) {
    function ss_get_flash($type) {
        $key = 'system_support_flash_' . $type;
        $message = (string)($_SESSION[$key] ?? '');
        unset($_SESSION[$key]);
        return $message;
    }
}

/* PATCH V2 358: Keep multiple one-time System Support form tokens valid per session.
   This prevents a newer page load/tab/prefetch from invalidating a form that the user is already filling out. */
if (!function_exists('ss_form_token_bucket')) {
    function ss_form_token_bucket($scope) {
        $scope = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$scope);
        return 'system_support_tokens_' . $scope;
    }
}

if (!function_exists('ss_prune_form_tokens')) {
    function ss_prune_form_tokens($scope) {
        $key = ss_form_token_bucket($scope);
        $now = time();
        $maxAge = 43200; // 12 hours: long enough for a user to finish a support form safely.
        $maxTokens = 12; // Allows multiple tabs/page reloads without unbounded session growth.
        $tokens = $_SESSION[$key] ?? [];
        if (!is_array($tokens)) $tokens = [];

        foreach ($tokens as $value => $createdAt) {
            if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/', $value) || intval($createdAt) <= 0 || ($now - intval($createdAt)) > $maxAge) {
                unset($tokens[$value]);
            }
        }
        if (count($tokens) > $maxTokens) {
            asort($tokens, SORT_NUMERIC);
            $tokens = array_slice($tokens, -$maxTokens, null, true);
        }
        $_SESSION[$key] = $tokens;
        return $tokens;
    }
}

if (!function_exists('ss_new_form_token')) {
    function ss_new_form_token($scope) {
        $token = bin2hex(random_bytes(32));
        $key = ss_form_token_bucket($scope);
        $tokens = ss_prune_form_tokens($scope);
        $tokens[$token] = time();
        if (count($tokens) > 12) {
            asort($tokens, SORT_NUMERIC);
            $tokens = array_slice($tokens, -12, null, true);
        }
        $_SESSION[$key] = $tokens;

        // Keep the legacy single-token value during rollout so mixed patch versions remain compatible.
        $_SESSION['system_support_token_' . $scope] = $token;
        return $token;
    }
}

if (!function_exists('ss_form_token_valid')) {
    function ss_form_token_valid($scope, $token, $consume = true) {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return false;

        $key = ss_form_token_bucket($scope);
        $tokens = ss_prune_form_tokens($scope);
        $valid = array_key_exists($token, $tokens);

        // Backward-compatible fallback for a form rendered before PATCH V2 358 was deployed.
        if (!$valid) {
            $legacyKey = 'system_support_token_' . $scope;
            $expected = (string)($_SESSION[$legacyKey] ?? '');
            $valid = $expected !== '' && hash_equals($expected, $token);
        }

        if ($valid && $consume) {
            unset($tokens[$token]);
            $_SESSION[$key] = $tokens;
            $legacyKey = 'system_support_token_' . $scope;
            if (isset($_SESSION[$legacyKey]) && is_string($_SESSION[$legacyKey]) && hash_equals($_SESSION[$legacyKey], $token)) {
                unset($_SESSION[$legacyKey]);
            }
        }
        return $valid;
    }
}

if (!function_exists('ss_get_request')) {
    function ss_get_request($conn, $requestId) {
        $requestId = intval($requestId);
        if ($requestId <= 0) return null;
        $sql = "SELECT r.*,u.full_name requester_name,u.email requester_email,u.role requester_role,u.department requester_department,u.branch requester_branch,
                       au.full_name assigned_name,au.email assigned_email,au.role assigned_role,au.department assigned_department,
                       abu.full_name assigned_by_name
                FROM system_support_requests r
                LEFT JOIN users u ON u.id=r.requester_user_id
                LEFT JOIN users au ON au.id=r.assigned_to_user_id
                LEFT JOIN users abu ON abu.id=r.assigned_by_user_id
                WHERE r.id=? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_can_view_request')) {
    function ss_can_view_request($request) {
        if (!$request) return false;
        if (ss_is_support_operator()) return true;
        return intval($request['requester_user_id'] ?? 0) === intval($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('ss_require_request_access')) {
    function ss_require_request_access($request) {
        if (!ss_can_view_request($request)) {
            http_response_code(403);
            include __DIR__ . '/../403.php';
            exit;
        }
    }
}

if (!function_exists('ss_get_messages')) {
    function ss_get_messages($conn, $requestId, $includeInternal = false) {
        $requestId = intval($requestId);
        $where = $includeInternal ? '' : ' AND m.is_internal=0';
        $sql = "SELECT m.*,u.full_name sender_name,u.role sender_role,u.department sender_department FROM system_support_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.request_id=?$where ORDER BY m.created_at ASC,m.id ASC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_get_history')) {
    function ss_get_history($conn, $requestId, $includeInternal = false) {
        $requestId = intval($requestId);
        $where = $includeInternal ? '' : ' AND h.is_internal=0';
        $sql = "SELECT h.*,u.full_name actor_name FROM system_support_history h LEFT JOIN users u ON u.id=h.actor_user_id WHERE h.request_id=?$where ORDER BY h.created_at DESC,h.id DESC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_get_attachments')) {
    function ss_get_attachments($conn, $requestId = 0, $messageId = 0, $feedbackId = 0) {
        $where = [];
        $types = '';
        $params = [];
        if ($requestId > 0) { $where[] = 'request_id=?'; $types .= 'i'; $params[] = intval($requestId); }
        if ($messageId > 0) { $where[] = 'message_id=?'; $types .= 'i'; $params[] = intval($messageId); }
        if ($feedbackId > 0) { $where[] = 'feedback_id=?'; $types .= 'i'; $params[] = intval($feedbackId); }
        if (!$where) return [];
        $stmt = mysqli_prepare($conn, "SELECT * FROM system_support_attachments WHERE " . implode(' AND ', $where) . " ORDER BY created_at ASC,id ASC");
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_uploaded_files')) {
    function ss_uploaded_files($field) {
        $files = $_FILES[$field] ?? null;
        if (!$files || !isset($files['name'])) return [];
        if (!is_array($files['name'])) return [$files];
        $out = [];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $out[] = [
                'name' => $files['name'][$i] ?? '',
                'type' => $files['type'][$i] ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$i] ?? 0,
            ];
        }
        return $out;
    }
}

if (!function_exists('ss_prevalidate_attachments')) {
    function ss_prevalidate_attachments($field, $maxFiles = 5) {
        $files = ss_uploaded_files($field);
        $usable = array_values(array_filter($files, function ($f) {
            return intval($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && trim((string)($f['name'] ?? '')) !== '';
        }));
        if (count($usable) > $maxFiles) throw new Exception('Please attach no more than ' . intval($maxFiles) . ' files.');
        foreach ($usable as $file) {
            ordesk_validate_uploaded_file(
                (string)($file['tmp_name'] ?? ''),
                (string)($file['name'] ?? ''),
                intval($file['size'] ?? 0),
                intval($file['error'] ?? UPLOAD_ERR_NO_FILE),
                'Support attachment'
            );
        }
        return true;
    }
}

if (!function_exists('ss_store_attachments')) {
    function ss_store_attachments($conn, $field, $requestId = null, $messageId = null, $feedbackId = null, $maxFiles = 5) {
        $files = ss_uploaded_files($field);
        $stored = [];
        $usable = array_values(array_filter($files, function ($f) {
            return intval($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && trim((string)($f['name'] ?? '')) !== '';
        }));
        if (!$usable) return [];
        if (count($usable) > $maxFiles) throw new Exception('Please attach no more than ' . intval($maxFiles) . ' files.');

        $base = realpath(__DIR__ . '/..');
        if ($base === false) throw new Exception('System Support storage is unavailable.');
        $relativeDir = 'storage/system_support/' . date('Y') . '/' . date('m');
        $dir = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new Exception('Unable to prepare support attachment storage.');
        $deny = $base . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($deny)) @file_put_contents($deny, "Options -Indexes\nRequire all denied\n", LOCK_EX);

        foreach ($usable as $file) {
            $meta = ordesk_validate_uploaded_file(
                (string)($file['tmp_name'] ?? ''),
                (string)($file['name'] ?? ''),
                intval($file['size'] ?? 0),
                intval($file['error'] ?? UPLOAD_ERR_NO_FILE),
                'Support attachment'
            );
            if (!$meta) continue;
            $storedName = 'ss_' . date('YmdHis') . '_' . bin2hex(random_bytes(10)) . '.' . $meta['extension'];
            $absolute = $dir . DIRECTORY_SEPARATOR . $storedName;
            if (!@move_uploaded_file((string)$file['tmp_name'], $absolute)) throw new Exception('Unable to save support attachment.');
            @chmod($absolute, 0640);
            $relativePath = $relativeDir . '/' . $storedName;
            $uploader = intval($_SESSION['user_id'] ?? 0);
            $rid = $requestId === null ? null : intval($requestId);
            $mid = $messageId === null ? null : intval($messageId);
            $fid = $feedbackId === null ? null : intval($feedbackId);
            $stmt = mysqli_prepare($conn, "INSERT INTO system_support_attachments (request_id,message_id,feedback_id,uploaded_by,original_name,stored_path,mime_type,file_size) VALUES (?,?,?,?,?,?,?,?)");
            if (!$stmt) { @unlink($absolute); throw new Exception('Unable to save support attachment record.'); }
            mysqli_stmt_bind_param($stmt, 'iiiisssi', $rid, $mid, $fid, $uploader, $meta['original_name'], $relativePath, $meta['mime'], $meta['size']);
            if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); @unlink($absolute); throw new Exception('Unable to save support attachment record.'); }
            $attachmentId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            $stored[] = $attachmentId;
        }
        return $stored;
    }
}

if (!function_exists('ss_status_action_label')) {
    function ss_status_action_label($status) {
        $labels = ss_statuses();
        return $labels[$status] ?? ucwords(strtolower(str_replace('_', ' ', (string)$status)));
    }
}

if (!function_exists('ss_status_notification')) {
    function ss_status_notification($conn, $request, $newStatus) {
        $ticket = (string)($request['ticket_no'] ?? 'System Support request');
        $uid = intval($request['requester_user_id'] ?? 0);
        $label = ss_status_action_label($newStatus);
        $actionable = in_array($newStatus, ['WAITING_FOR_USER', 'RESOLVED'], true);
        $title = 'System Support';
        $message = $ticket . ' is now ' . $label . '.';
        if ($newStatus === 'WAITING_FOR_USER') $message = $ticket . ' needs more information from you.';
        if ($newStatus === 'RESOLVED') $message = $ticket . ' was marked resolved. Please confirm whether the issue is fixed.';
        ss_notify($conn, intval($request['id']), $uid, false, 'STATUS_' . $newStatus, $title, $message, $actionable);
    }
}

if (!function_exists('ss_validate_request_fields')) {
    function ss_validate_request_fields($input) {
        $types = ss_request_types();
        $impacts = ss_impacts();
        $type = strtoupper(trim((string)($input['request_type'] ?? '')));
        $subject = trim((string)($input['subject'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $module = trim((string)($input['module_area'] ?? 'Other'));
        $impact = strtoupper(trim((string)($input['impact'] ?? 'NORMAL')));
        if (!isset($types[$type])) throw new Exception('Please choose what you need help with.');
        if ($subject === '' || mb_strlen($subject) < 4) throw new Exception('Please enter a short subject.');
        if (mb_strlen($subject) > 180) throw new Exception('Subject is too long.');
        if ($description === '' || mb_strlen($description) < 5) throw new Exception('Please briefly describe what you need.');
        if (!in_array($module, ss_module_options(), true)) $module = 'Other';
        if (!isset($impacts[$impact])) $impact = 'NORMAL';
        return [
            'request_type' => $type,
            'subject' => $subject,
            'description' => $description,
            'module_area' => $module,
            'impact' => $impact,
            'page_path' => substr(trim((string)($input['page_path'] ?? '')), 0, 255),
            'extra_when_happened' => substr(trim((string)($input['extra_when_happened'] ?? '')), 0, 160),
            'extra_permission_needed' => trim((string)($input['extra_permission_needed'] ?? '')),
            'extra_report_data_needed' => trim((string)($input['extra_report_data_needed'] ?? '')),
        ];
    }
}

if (!function_exists('ss_create_request')) {
    function ss_create_request($conn, $fields, $submissionToken, $requesterUserId = null, $convertedFeedbackId = null, $createdAt = null) {
        ss_ensure_schema($conn);
        $requesterUserId = intval($requesterUserId ?? ($_SESSION['user_id'] ?? 0));
        if ($requesterUserId <= 0) throw new Exception('Unable to identify the requester.');
        $fields = ss_validate_request_fields($fields);
        $ticketNo = ss_generate_ticket_no($conn);
        $createdAt = $createdAt ?: date('Y-m-d H:i:s');
        $converted = $convertedFeedbackId === null ? null : intval($convertedFeedbackId);
        $status = 'NEEDS_REVIEW';
        $priority = 'NORMAL';
        $stmt = mysqli_prepare($conn, "INSERT INTO system_support_requests
            (ticket_no,request_type,subject,description,module_area,page_path,impact,status,internal_priority,extra_when_happened,extra_permission_needed,extra_report_data_needed,requester_user_id,converted_from_feedback_id,submission_token,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        if (!$stmt) throw new Exception('Unable to create System Support request.');
        mysqli_stmt_bind_param($stmt, 'ssssssssssssiiss',
            $ticketNo,
            $fields['request_type'],
            $fields['subject'],
            $fields['description'],
            $fields['module_area'],
            $fields['page_path'],
            $fields['impact'],
            $status,
            $priority,
            $fields['extra_when_happened'],
            $fields['extra_permission_needed'],
            $fields['extra_report_data_needed'],
            $requesterUserId,
            $converted,
            $submissionToken,
            $createdAt
        );
        if (!mysqli_stmt_execute($stmt)) {
            $errno = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            if ($errno === 1062 && $submissionToken !== '') {
                $find = mysqli_prepare($conn, "SELECT id,ticket_no FROM system_support_requests WHERE submission_token=? LIMIT 1");
                mysqli_stmt_bind_param($find, 's', $submissionToken);
                mysqli_stmt_execute($find);
                $res = mysqli_stmt_get_result($find);
                $existing = $res ? mysqli_fetch_assoc($res) : null;
                mysqli_stmt_close($find);
                if ($existing) return [intval($existing['id']), (string)$existing['ticket_no'], true];
            }
            throw new Exception('Unable to create System Support request.');
        }
        $id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        ss_history($conn, $id, 'REQUEST_SUBMITTED', '', 'NEEDS_REVIEW', 'Request submitted.');
        ss_notify($conn, $id, null, true, 'NEW_REQUEST', 'New System Support Request', $ticketNo . ' was submitted and needs review.', true);
        ss_log_activity($conn, 'REQUEST_SUBMITTED', $ticketNo, 'System Support request submitted: ' . $fields['subject']);
        return [$id, $ticketNo, false];
    }
}

if (!function_exists('ss_add_message')) {
    function ss_add_message($conn, $request, $messageText, $submissionToken, $internal = false) {
        $messageText = trim((string)$messageText);
        if ($messageText === '') throw new Exception('Please enter a reply.');
        if (mb_strlen($messageText) > 5000) throw new Exception('Reply is too long.');
        $userId = intval($_SESSION['user_id'] ?? 0);
        $internalInt = $internal ? 1 : 0;
        $stmt = mysqli_prepare($conn, "INSERT INTO system_support_messages (request_id,sender_user_id,message_text,is_internal,submission_token) VALUES (?,?,?,?,?)");
        if (!$stmt) throw new Exception('Unable to send reply.');
        $requestId = intval($request['id']);
        mysqli_stmt_bind_param($stmt, 'iisis', $requestId, $userId, $messageText, $internalInt, $submissionToken);
        if (!mysqli_stmt_execute($stmt)) {
            $errno = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            if ($errno === 1062) return [0, true];
            throw new Exception('Unable to send reply.');
        }
        $messageId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        $isSupportReply = ss_is_support_operator();
        $replyAction = $internal ? 'INTERNAL_NOTE_ADDED' : ($isSupportReply ? 'SUPPORT_REPLIED' : 'USER_REPLIED');
        ss_history($conn, $requestId, $replyAction, (string)$request['status'], (string)$request['status'], $internal ? 'Internal note added.' : 'Reply added.', $internal);

        if (!$internal) {
            if ($isSupportReply) {
                ss_notify($conn, $requestId, intval($request['requester_user_id']), false, 'SUPPORT_REPLY', 'System Support', $request['ticket_no'] . ' has a new reply from the Support Team.', true);
            } else {
                // A reply supplies the information the Support Team was waiting for. Move the ticket back into active work automatically.
                if (strtoupper((string)($request['status'] ?? '')) === 'WAITING_FOR_USER') {
                    $resume = mysqli_prepare($conn, "UPDATE system_support_requests SET status='IN_PROGRESS' WHERE id=? AND status='WAITING_FOR_USER'");
                    if ($resume) {
                        mysqli_stmt_bind_param($resume, 'i', $requestId);
                        mysqli_stmt_execute($resume);
                        if (mysqli_stmt_affected_rows($resume) > 0) {
                            ss_history($conn, $requestId, 'STATUS_CHANGED', 'WAITING_FOR_USER', 'IN_PROGRESS', 'Requester replied with the requested information.');
                        }
                        mysqli_stmt_close($resume);
                    }
                }
                ss_notify($conn, $requestId, null, true, 'USER_REPLY', 'System Support reply received', $request['ticket_no'] . ' has a new reply from the requester.', true);
            }
        }
        ss_log_activity($conn, $internal ? 'INTERNAL_NOTE' : 'REPLY', (string)$request['ticket_no'], $internal ? 'System Support internal note added.' : 'System Support reply added.');
        return [$messageId, false];
    }
}

if (!function_exists('ss_update_status')) {
    function ss_update_status($conn, $request, $newStatus, $note = '') {
        if (!ss_is_support_operator()) throw new Exception('Only System Support staff can change request status.');
        $statuses = ss_statuses();
        $newStatus = strtoupper(trim((string)$newStatus));
        if (!isset($statuses[$newStatus])) throw new Exception('Invalid support status.');
        $old = strtoupper((string)$request['status']);
        if ($old === $newStatus) return false;
        $resolvedAt = $newStatus === 'RESOLVED' ? date('Y-m-d H:i:s') : ($request['resolved_at'] ?: null);
        $closedAt = $newStatus === 'CLOSED' ? date('Y-m-d H:i:s') : ($request['closed_at'] ?: null);
        if ($newStatus !== 'CLOSED' && $old === 'CLOSED') $closedAt = null;
        if (!in_array($newStatus, ['RESOLVED','CLOSED'], true) && in_array($old, ['RESOLVED','CLOSED'], true)) $resolvedAt = null;
        $stmt = mysqli_prepare($conn, "UPDATE system_support_requests SET status=?,resolved_at=?,closed_at=? WHERE id=?");
        $id = intval($request['id']);
        mysqli_stmt_bind_param($stmt, 'sssi', $newStatus, $resolvedAt, $closedAt, $id);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to update request status.'); }
        mysqli_stmt_close($stmt);
        ss_history($conn, $id, 'STATUS_CHANGED', $old, $newStatus, trim((string)$note));
        if ($newStatus === 'CLOSED') ss_history($conn, $id, 'REQUEST_CLOSED', $old, 'CLOSED', 'Request closed by the Support Team.');
        $updated = $request;
        $updated['status'] = $newStatus;
        ss_status_notification($conn, $updated, $newStatus);
        ss_log_activity($conn, 'STATUS_CHANGED', (string)$request['ticket_no'], $old . ' → ' . $newStatus);
        return true;
    }
}

if (!function_exists('ss_update_admin_fields')) {
    function ss_update_admin_fields($conn, $request, $priority, $internalNote) {
        if (!ss_is_support_operator()) throw new Exception('Only System Support staff can update internal support fields.');
        $priorities = ss_priorities();
        $priority = strtoupper(trim((string)$priority));
        if (!isset($priorities[$priority])) $priority = 'NORMAL';
        $internalNote = trim((string)$internalNote);
        $stmt = mysqli_prepare($conn, "UPDATE system_support_requests SET internal_priority=?,internal_note=? WHERE id=?");
        $id = intval($request['id']);
        mysqli_stmt_bind_param($stmt, 'ssi', $priority, $internalNote, $id);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to save internal support details.'); }
        mysqli_stmt_close($stmt);
        ss_history($conn, $id, 'SUPPORT_DETAILS_UPDATED', (string)$request['status'], (string)$request['status'], 'Internal priority/note updated.', true);
        ss_log_activity($conn, 'SUPPORT_DETAILS_UPDATED', (string)$request['ticket_no'], 'Internal support priority/note updated.');
    }
}

if (!function_exists('ss_user_resolution_action')) {
    function ss_user_resolution_action($conn, $request, $confirmed) {
        if (intval($request['requester_user_id']) !== intval($_SESSION['user_id'] ?? 0)) throw new Exception('You cannot update this request.');
        if (strtoupper((string)$request['status']) !== 'RESOLVED') throw new Exception('This request is not waiting for resolution confirmation.');
        $newStatus = $confirmed ? 'CLOSED' : 'IN_PROGRESS';
        $closedAt = $confirmed ? date('Y-m-d H:i:s') : null;
        $resolvedAt = $confirmed ? $request['resolved_at'] : null;
        $stmt = mysqli_prepare($conn, "UPDATE system_support_requests SET status=?,resolved_at=?,closed_at=? WHERE id=?");
        $id = intval($request['id']);
        mysqli_stmt_bind_param($stmt, 'sssi', $newStatus, $resolvedAt, $closedAt, $id);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to update resolution confirmation.'); }
        mysqli_stmt_close($stmt);
        if ($confirmed) {
            ss_history($conn, $id, 'USER_CONFIRMED', 'RESOLVED', 'CLOSED', 'Requester confirmed the request is resolved.');
            ss_history($conn, $id, 'REQUEST_CLOSED', 'RESOLVED', 'CLOSED', 'Request closed after requester confirmation.');
            ss_notify($conn, $id, null, true, 'USER_CONFIRMED', 'Support request confirmed', $request['ticket_no'] . ' was confirmed resolved by the requester.', false);
        } else {
            ss_history($conn, $id, 'USER_REOPENED', 'RESOLVED', 'IN_PROGRESS', 'Requester is still having an issue.');
            ss_notify($conn, $id, null, true, 'USER_REOPENED', 'Support request needs more work', $request['ticket_no'] . ' was reopened by the requester.', true);
        }
        ss_log_activity($conn, $confirmed ? 'USER_CONFIRMED' : 'USER_REOPENED', (string)$request['ticket_no'], $confirmed ? 'Requester confirmed resolution.' : 'Requester reported the issue is still present.');
    }
}

if (!function_exists('ss_save_rating')) {
    function ss_save_rating($conn, $request, $resolvedYes, $rating, $feedback) {
        if (intval($request['requester_user_id']) !== intval($_SESSION['user_id'] ?? 0)) throw new Exception('You cannot rate this request.');
        if (!in_array(strtoupper((string)$request['status']), ['RESOLVED','CLOSED'], true)) throw new Exception('Support rating is available after resolution.');
        $rating = intval($rating);
        if ($rating < 1 || $rating > 5) throw new Exception('Please choose a support rating from 1 to 5.');
        $resolvedInt = $resolvedYes ? 1 : 0;
        $feedback = trim((string)$feedback);
        $requestId = intval($request['id']);
        $userId = intval($_SESSION['user_id']);
        $stmt = mysqli_prepare($conn, "INSERT INTO support_ratings (request_id,user_id,resolved_yes,rating,additional_feedback) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE resolved_yes=VALUES(resolved_yes),rating=VALUES(rating),additional_feedback=VALUES(additional_feedback),updated_at=CURRENT_TIMESTAMP");
        mysqli_stmt_bind_param($stmt, 'iiiis', $requestId, $userId, $resolvedInt, $rating, $feedback);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to save support rating.'); }
        mysqli_stmt_close($stmt);
        ss_history($conn, $requestId, 'SUPPORT_RATED', (string)$request['status'], (string)$request['status'], 'Requester rated the support experience.');
        if (!$resolvedYes && strtoupper((string)$request['status']) === 'RESOLVED') {
            ss_user_resolution_action($conn, $request, false);
        }
    }
}

if (!function_exists('ss_mark_admin_viewed')) {
    function ss_mark_admin_viewed($conn, $request) {
        if (!ss_is_support_operator() || !empty($request['first_viewed_at'])) return;
        $id = intval($request['id']);
        @mysqli_query($conn, "UPDATE system_support_requests SET first_viewed_at=NOW() WHERE id=" . $id . " AND first_viewed_at IS NULL");
        ss_history($conn, $id, 'SUPPORT_VIEWED', (string)$request['status'], (string)$request['status'], ss_support_operator_label() . ' viewed the request.');
    }
}

if (!function_exists('ss_support_operator_users')) {
    function ss_support_operator_users($conn) {
        $rows = [];
        $sql = "SELECT id,full_name,email,role,department,branch FROM users
                WHERE status='ACTIVE' AND (UPPER(TRIM(role))='ADMIN' OR (UPPER(TRIM(role)) IN ('STAFF','MANAGER') AND UPPER(TRIM(department)) IN ('MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS')))
                ORDER BY CASE WHEN UPPER(TRIM(role))='ADMIN' THEN 0 ELSE 1 END,full_name,email";
        $res = mysqli_query($conn, $sql);
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        return $rows;
    }
}

if (!function_exists('ss_assign_request')) {
    function ss_assign_request($conn, $request, $assigneeId) {
        if (!ss_is_support_operator()) throw new Exception('Only System Support staff can assign requests.');
        if (!$request) throw new Exception('Support request not found.');
        $requestId = intval($request['id']);
        $assigneeId = intval($assigneeId);
        $actorId = intval($_SESSION['user_id'] ?? 0);
        $oldAssignee = intval($request['assigned_to_user_id'] ?? 0);
        if ($assigneeId === $oldAssignee) return false;

        $assignee = null;
        if ($assigneeId > 0) {
            $assignee = ss_get_user($conn, $assigneeId);
            if (!$assignee || strtoupper(trim((string)($assignee['status'] ?? ''))) !== 'ACTIVE' || !ss_user_record_is_support_operator($assignee)) {
                throw new Exception('Please select an active System Admin or MIS support staff account.');
            }
        }

        $assignedTo = $assigneeId > 0 ? $assigneeId : null;
        $assignedAt = $assigneeId > 0 ? date('Y-m-d H:i:s') : null;
        $assignedBy = $assigneeId > 0 ? $actorId : null;
        $stmt = mysqli_prepare($conn, "UPDATE system_support_requests SET assigned_to_user_id=?,assigned_by_user_id=?,assigned_at=? WHERE id=?");
        if (!$stmt) throw new Exception('Unable to update ticket assignment.');
        mysqli_stmt_bind_param($stmt, 'iisi', $assignedTo, $assignedBy, $assignedAt, $requestId);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to update ticket assignment.'); }
        mysqli_stmt_close($stmt);

        if ($assigneeId > 0) {
            $name = trim((string)($assignee['full_name'] ?? '')) ?: (string)($assignee['email'] ?? 'Support staff');
            ss_history($conn, $requestId, 'SUPPORT_ASSIGNED', (string)$request['status'], (string)$request['status'], 'Assigned to ' . $name . '.');
            ss_notify($conn, $requestId, $assigneeId, false, 'SUPPORT_ASSIGNED', 'System Support assignment', (string)$request['ticket_no'] . ' was assigned to you.', true);
            ss_log_activity($conn, 'SUPPORT_ASSIGNED', (string)$request['ticket_no'], 'Assigned to ' . $name . '.');
        } else {
            ss_history($conn, $requestId, 'SUPPORT_UNASSIGNED', (string)$request['status'], (string)$request['status'], 'Ticket returned to the shared Support Queue.');
            ss_log_activity($conn, 'SUPPORT_UNASSIGNED', (string)$request['ticket_no'], 'Ticket returned to the shared Support Queue.');
        }
        return true;
    }
}

if (!function_exists('ss_count')) {
    function ss_count($conn, $sql, $types = '', ...$params) {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return 0;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return intval($row['total'] ?? 0);
    }
}

if (!function_exists('ss_create_feedback')) {
    function ss_create_feedback($conn, $rating, $category, $moduleArea, $pagePath, $feedbackText, $submissionToken) {
        $rating = intval($rating);
        if ($rating < 1 || $rating > 5) throw new Exception('Please rate your ORDESK experience from 1 to 5.');
        $categories = ss_feedback_categories();
        $category = strtoupper(trim((string)$category));
        if (!isset($categories[$category])) throw new Exception('Please choose what you would like to share.');
        $moduleArea = trim((string)$moduleArea);
        if ($moduleArea !== '' && !in_array($moduleArea, ss_module_options(), true)) $moduleArea = 'Other';
        $feedbackText = trim((string)$feedbackText);
        if ($feedbackText === '') throw new Exception('Please tell us what would make ORDESK better.');
        $pagePath = substr(trim((string)$pagePath), 0, 255);
        $userId = intval($_SESSION['user_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "INSERT INTO system_feedback (user_id,rating,category,module_area,page_path,feedback_text,submission_token) VALUES (?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt, 'iisssss', $userId, $rating, $category, $moduleArea, $pagePath, $feedbackText, $submissionToken);
        if (!mysqli_stmt_execute($stmt)) {
            $errno = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            if ($errno === 1062) {
                $find = mysqli_prepare($conn, "SELECT id FROM system_feedback WHERE submission_token=? LIMIT 1");
                mysqli_stmt_bind_param($find, 's', $submissionToken);
                mysqli_stmt_execute($find);
                $res = mysqli_stmt_get_result($find);
                $existing = $res ? mysqli_fetch_assoc($res) : null;
                mysqli_stmt_close($find);
                if ($existing) return [intval($existing['id']), true];
            }
            throw new Exception('Unable to submit feedback.');
        }
        $id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        ss_log_activity($conn, 'FEEDBACK_SUBMITTED', 'FEEDBACK-' . $id, 'System feedback submitted.');
        return [$id, false];
    }
}

if (!function_exists('ss_get_feedback')) {
    function ss_get_feedback($conn, $feedbackId) {
        $feedbackId = intval($feedbackId);
        $stmt = mysqli_prepare($conn, "SELECT f.*,u.full_name,u.email,u.role,u.department,u.branch FROM system_feedback f LEFT JOIN users u ON u.id=f.user_id WHERE f.id=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $feedbackId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_convert_feedback')) {
    function ss_convert_feedback($conn, $feedback) {
        if (!ss_is_admin()) throw new Exception('Only System Admin can convert feedback.');
        if (!$feedback) throw new Exception('Feedback not found.');
        if (intval($feedback['converted_request_id'] ?? 0) > 0) return intval($feedback['converted_request_id']);
        $categoryToType = [
            'FEATURE_IDEA' => 'NEW_FEATURE',
            'UI_UX' => 'UI_LAYOUT',
            'WORKFLOW' => 'NEW_FEATURE',
            'PERFORMANCE' => 'SYSTEM_PROBLEM',
            'SUGGESTION' => 'NEW_FEATURE',
            'GENERAL' => 'OTHER',
        ];
        $type = $categoryToType[strtoupper((string)$feedback['category'])] ?? 'OTHER';
        $short = trim(preg_replace('/\s+/', ' ', (string)$feedback['feedback_text']));
        $subject = mb_strlen($short) > 90 ? mb_substr($short, 0, 87) . '...' : $short;
        if (mb_strlen($subject) < 4) $subject = 'Feedback follow-up';
        $fields = [
            'request_type' => $type,
            'subject' => $subject,
            'description' => (string)$feedback['feedback_text'],
            'module_area' => (string)($feedback['module_area'] ?: 'Other'),
            'page_path' => (string)($feedback['page_path'] ?? ''),
            'impact' => 'NORMAL',
            'extra_when_happened' => '',
            'extra_permission_needed' => '',
            'extra_report_data_needed' => '',
        ];
        $token = hash('sha256', 'feedback-conversion|' . intval($feedback['id']));
        [$requestId, $ticketNo] = ss_create_request($conn, $fields, $token, intval($feedback['user_id']), intval($feedback['id']), (string)$feedback['created_at']);
        $fid = intval($feedback['id']);
        $stmt = mysqli_prepare($conn, "UPDATE system_feedback SET converted_request_id=? WHERE id=? AND converted_request_id IS NULL");
        mysqli_stmt_bind_param($stmt, 'ii', $requestId, $fid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $stmt = mysqli_prepare($conn, "UPDATE system_support_attachments SET request_id=? WHERE feedback_id=? AND request_id IS NULL");
        mysqli_stmt_bind_param($stmt, 'ii', $requestId, $fid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        ss_history($conn, $requestId, 'CONVERTED_FROM_FEEDBACK', '', 'NEEDS_REVIEW', 'Converted from feedback #' . $fid . ' (system rating ' . intval($feedback['rating']) . '/5).');
        ss_notify($conn, $requestId, intval($feedback['user_id']), false, 'FEEDBACK_CONVERTED', 'System Support', 'Your feedback was converted to ' . $ticketNo . ' for follow-up.', false);
        ss_log_activity($conn, 'FEEDBACK_CONVERTED', $ticketNo, 'Feedback #' . $fid . ' converted to System Support request.');
        return $requestId;
    }
}

if (!function_exists('ss_datetime')) {
    function ss_datetime($value) {
        $ts = strtotime((string)$value);
        return $ts ? date('M j, Y · g:i A', $ts) : '-';
    }
}

if (!function_exists('ss_status_class')) {
    function ss_status_class($status) {
        $status = strtoupper((string)$status);
        if (in_array($status, ['RESOLVED','CLOSED'], true)) return 'success';
        if (in_array($status, ['REJECTED'], true)) return 'danger';
        if (in_array($status, ['WAITING_FOR_USER','DEFERRED'], true)) return 'warning';
        if (in_array($status, ['IN_PROGRESS','PLANNED'], true)) return 'info';
        return 'neutral';
    }
}

if (!function_exists('ss_history_label')) {
    function ss_history_label($row) {
        $action = strtoupper((string)($row['action_code'] ?? ''));
        $map = [
            'REQUEST_SUBMITTED' => 'Request Submitted',
            'ADMIN_VIEWED' => 'System Admin Viewed',
            'SUPPORT_VIEWED' => 'Support Team Viewed',
            'STATUS_CHANGED' => 'Status Changed',
            'REPLY_ADDED' => 'Reply Added',
            'ADMIN_REPLIED' => 'System Admin Replied',
            'SUPPORT_REPLIED' => 'Support Team Replied',
            'USER_REPLIED' => 'Requester Replied',
            'REQUEST_CLOSED' => 'Closed',
            'INTERNAL_NOTE_ADDED' => 'Internal Note Added',
            'ADMIN_DETAILS_UPDATED' => 'Admin Details Updated',
            'SUPPORT_DETAILS_UPDATED' => 'Support Details Updated',
            'SUPPORT_DETAILS_UPDATED' => 'Support Details Updated',
            'SUPPORT_ASSIGNED' => 'Assigned to Support Staff',
            'SUPPORT_UNASSIGNED' => 'Returned to Support Queue',
            'USER_CONFIRMED' => 'User Confirmed',
            'USER_REOPENED' => 'Still Having an Issue',
            'SUPPORT_RATED' => 'Support Rated',
            'CONVERTED_FROM_FEEDBACK' => 'Converted from Feedback',
        ];
        if ($action === 'STATUS_CHANGED' && !empty($row['to_status'])) return 'Status Changed to ' . ss_status_action_label($row['to_status']);
        return $map[$action] ?? ucwords(strtolower(str_replace('_', ' ', $action)));
    }
}
?>
