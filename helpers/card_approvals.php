<?php
/*
PATCH V2 405: Card Approval payment-routing workflow helpers.
- Supports single and split payments.
- Discount is calculated server-side from Original Amount.
- Per-payment approval routing and attachments.
- CASH -> CASH_APPROVER group (Mam Angel / Mam Alice by initial auto-seed).
- CARD / BANK TRANSFER / OTHER -> ADL_APPROVER group (Mam Cherry / ADL by initial auto-seed).
- Existing legacy Billing and V403/V404 ADL records remain readable.
*/

if (!function_exists('cap_h')) {
    function cap_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('cap_table_exists')) {
    function cap_table_exists($conn, $table) {
        if (!$conn) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $r = @mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $r && mysqli_num_rows($r) > 0;
    }
}

if (!function_exists('cap_column_exists')) {
    function cap_column_exists($conn, $table, $column) {
        if (!$conn || !cap_table_exists($conn, $table)) return false;
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
        $safeColumn = mysqli_real_escape_string($conn, (string)$column);
        $r = @mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
        return $r && mysqli_num_rows($r) > 0;
    }
}

if (!function_exists('cap_ensure_column')) {
    function cap_ensure_column($conn, $table, $column, $definition) {
        if (cap_column_exists($conn, $table, $column)) return true;
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
        $safeColumn = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$column);
        return @mysqli_query($conn, "ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeColumn}` {$definition}") !== false;
    }
}

if (!function_exists('cap_rows')) {
    function cap_rows($conn, $sql) {
        $rows = [];
        $r = @mysqli_query($conn, $sql);
        if ($r) while ($row = mysqli_fetch_assoc($r)) $rows[] = $row;
        return $rows;
    }
}

if (!function_exists('cap_rows_prepared')) {
    function cap_rows_prepared($conn, $sql, $types = '', ...$params) {
        $rows = [];
        $stmt = @mysqli_prepare($conn, $sql);
        if (!$stmt) return $rows;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        if (!@mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); return $rows; }
        $r = mysqli_stmt_get_result($stmt);
        if ($r) while ($row = mysqli_fetch_assoc($r)) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('cap_one_prepared')) {
    function cap_one_prepared($conn, $sql, $types = '', ...$params) {
        $rows = cap_rows_prepared($conn, $sql, $types, ...$params);
        return $rows[0] ?? null;
    }
}

if (!function_exists('cap_count_prepared')) {
    function cap_count_prepared($conn, $sql, $types = '', ...$params) {
        $row = cap_one_prepared($conn, $sql, $types, ...$params);
        return intval($row['total'] ?? 0);
    }
}

if (!function_exists('cap_ensure_schema')) {
    function cap_ensure_schema($conn) {
        if (!$conn) return false;

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS billing_card_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(70) NOT NULL UNIQUE,
            request_branch VARCHAR(30) NOT NULL,
            customer_name VARCHAR(160) NULL,
            branch_section VARCHAR(160) NULL,
            service_department VARCHAR(160) NULL,
            assisted_by VARCHAR(160) NULL,
            buddy_by VARCHAR(160) NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            item_code TEXT NULL,
            terms_of_payment VARCHAR(160) NULL,
            si_number VARCHAR(120) NULL,
            discount_percentage DECIMAL(5,2) NULL,
            mode_of_payment VARCHAR(160) NULL,
            mode_of_payment_other VARCHAR(160) NULL,
            approval_flow VARCHAR(30) NOT NULL DEFAULT 'LEGACY_BILLING',
            adl_status VARCHAR(40) NULL,
            adl_decision_by INT NULL,
            adl_decision_by_email VARCHAR(160) NULL,
            adl_decision_at DATETIME NULL,
            adl_remarks TEXT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
            first_status VARCHAR(50) NULL,
            first_date DATETIME NULL,
            first_approval_code VARCHAR(100) NULL,
            first_approved_by INT NULL,
            first_approved_by_email VARCHAR(160) NULL,
            second_status VARCHAR(50) NULL,
            second_date DATETIME NULL,
            second_approval_code VARCHAR(100) NULL,
            second_approved_by INT NULL,
            second_approved_by_email VARCHAR(160) NULL,
            billing_remarks TEXT NULL,
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_request_branch (request_branch),
            INDEX idx_status (status),
            INDEX idx_ticket_no (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $columns = [
            'si_number' => "VARCHAR(120) NULL AFTER terms_of_payment",
            'discount_percentage' => "DECIMAL(5,2) NULL AFTER si_number",
            'mode_of_payment' => "VARCHAR(160) NULL AFTER discount_percentage",
            'mode_of_payment_other' => "VARCHAR(160) NULL AFTER mode_of_payment",
            'approval_flow' => "VARCHAR(30) NOT NULL DEFAULT 'LEGACY_BILLING' AFTER mode_of_payment_other",
            'adl_status' => "VARCHAR(40) NULL AFTER approval_flow",
            'adl_decision_by' => "INT NULL AFTER adl_status",
            'adl_decision_by_email' => "VARCHAR(160) NULL AFTER adl_decision_by",
            'adl_decision_at' => "DATETIME NULL AFTER adl_decision_by_email",
            'adl_remarks' => "TEXT NULL AFTER adl_decision_at",
            'original_amount' => "DECIMAL(12,2) NULL AFTER amount",
            'discount_amount' => "DECIMAL(12,2) NULL AFTER discount_percentage",
            'final_amount' => "DECIMAL(12,2) NULL AFTER discount_amount",
            'payment_type' => "VARCHAR(20) NULL AFTER mode_of_payment_other"
        ];
        foreach ($columns as $column => $definition) cap_ensure_column($conn, 'billing_card_tickets', $column, $definition);
        @mysqli_query($conn, "UPDATE billing_card_tickets SET approval_flow='LEGACY_BILLING' WHERE approval_flow IS NULL OR approval_flow=''");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS billing_card_ticket_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            ticket_no VARCHAR(70) NOT NULL,
            sort_order INT NOT NULL DEFAULT 1,
            payment_method VARCHAR(40) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            card_term VARCHAR(30) NULL,
            other_method VARCHAR(160) NULL,
            approval_group VARCHAR(40) NOT NULL,
            approval_status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
            decision_by INT NULL,
            decision_by_email VARCHAR(160) NULL,
            decision_at DATETIME NULL,
            decision_remarks TEXT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_cap_payment_ticket (ticket_id, sort_order),
            KEY idx_cap_payment_group_status (approval_group, approval_status),
            KEY idx_cap_payment_ticket_no (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS billing_card_approval_approvers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            approval_group VARCHAR(40) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            assigned_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cap_approver (user_id, approval_group),
            KEY idx_cap_group_active (approval_group, active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS billing_card_ticket_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NULL,
            ticket_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ticket_id (ticket_id),
            INDEX idx_ticket_no (ticket_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS billing_card_ticket_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            ticket_no VARCHAR(70) NOT NULL,
            comment TEXT NOT NULL,
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            created_by_name VARCHAR(160) NULL,
            created_by_role VARCHAR(60) NULL,
            created_by_department VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_card_comment_ticket (ticket_id),
            INDEX idx_card_comment_created (created_at),
            INDEX idx_card_comment_ticket_no (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        cap_seed_default_approvers($conn);
        return true;
    }
}

if (!function_exists('cap_seed_default_approvers')) {
    function cap_seed_default_approvers($conn) {
        if (!$conn || !cap_table_exists($conn, 'billing_card_approval_approvers') || !cap_table_exists($conn, 'users')) return;

        $cashCount = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_approval_approvers WHERE approval_group='CASH_APPROVER' AND active=1");
        if ($cashCount <= 0) {
            @mysqli_query($conn, "INSERT IGNORE INTO billing_card_approval_approvers (user_id,approval_group,active)
                SELECT id,'CASH_APPROVER',1 FROM users
                WHERE UPPER(COALESCE(status,'ACTIVE'))='ACTIVE'
                  AND (UPPER(COALESCE(full_name,'')) LIKE '%ANGEL%' OR UPPER(COALESCE(full_name,'')) LIKE '%ALICE%')");
        }

        $adlCount = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_approval_approvers WHERE approval_group='ADL_APPROVER' AND active=1");
        if ($adlCount <= 0) {
            $cherryRows = cap_rows($conn, "SELECT id FROM users WHERE UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' AND UPPER(COALESCE(full_name,'')) LIKE '%CHERRY%' ORDER BY id ASC");
            if ($cherryRows) {
                foreach ($cherryRows as $row) {
                    $uid = intval($row['id'] ?? 0);
                    if ($uid > 0) @mysqli_query($conn, "INSERT IGNORE INTO billing_card_approval_approvers (user_id,approval_group,active) VALUES ({$uid},'ADL_APPROVER',1)");
                }
            }
            // Do not auto-promote the whole ADL department when Cherry cannot be identified.
            // System Admin must select the intended ADL approver in Approval Routing.
        }
    }
}

if (!function_exists('cap_log')) {
    function cap_log($conn, $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
        $stmt = @mysqli_prepare($conn, "INSERT INTO billing_card_ticket_logs (ticket_id,ticket_no,action,old_status,new_status,details,user_id,user_email) VALUES (?,?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isssssis', $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('cap_get_ticket')) {
    function cap_get_ticket($conn, $id) {
        return cap_one_prepared($conn, "SELECT * FROM billing_card_tickets WHERE id=? LIMIT 1", 'i', intval($id));
    }
}

if (!function_exists('cap_get_payments')) {
    function cap_get_payments($conn, $ticketId) {
        return cap_rows_prepared($conn, "SELECT * FROM billing_card_ticket_payments WHERE ticket_id=? ORDER BY sort_order ASC,id ASC", 'i', intval($ticketId));
    }
}

if (!function_exists('cap_get_payment')) {
    function cap_get_payment($conn, $paymentId) {
        return cap_one_prepared($conn, "SELECT * FROM billing_card_ticket_payments WHERE id=? LIMIT 1", 'i', intval($paymentId));
    }
}

if (!function_exists('cap_is_new_flow')) {
    function cap_is_new_flow($ticket) {
        return strtoupper(trim((string)($ticket['approval_flow'] ?? ''))) === 'PAYMENT_ROUTING';
    }
}

if (!function_exists('cap_is_adl_v403_flow')) {
    function cap_is_adl_v403_flow($ticket) {
        return strtoupper(trim((string)($ticket['approval_flow'] ?? ''))) === 'ADL_APPROVAL';
    }
}

if (!function_exists('cap_date')) {
    function cap_date($value, $short = false) {
        if (!$value) return '-';
        $ts = strtotime((string)$value);
        if (!$ts) return (string)$value;
        return $short ? date('M d, Y', $ts) : date('M d, Y, h:i A', $ts);
    }
}

if (!function_exists('cap_payment_methods')) {
    function cap_payment_methods() { return ['CASH','CARD','BANK TRANSFER','OTHER']; }
}

if (!function_exists('cap_card_terms')) {
    function cap_card_terms() { return ['STRAIGHT','3 MONTHS','6 MONTHS','9 MONTHS','12 MONTHS']; }
}

if (!function_exists('cap_group_for_method')) {
    function cap_group_for_method($method) {
        $method = strtoupper(trim((string)$method));
        return $method === 'CASH' ? 'CASH_APPROVER' : 'ADL_APPROVER';
    }
}

if (!function_exists('cap_group_label')) {
    function cap_group_label($group) {
        $group = strtoupper(trim((string)$group));
        if ($group === 'CASH_APPROVER') return 'Cash Approval Team (Mam Angel / Mam Alice)';
        if ($group === 'ADL_APPROVER') return 'ADL (Mam Cherry)';
        return ucwords(strtolower(str_replace('_',' ', $group)));
    }
}

if (!function_exists('cap_status_label')) {
    function cap_status_label($status) {
        $status = strtoupper(trim((string)$status));
        $map = [
            'PENDING_APPROVAL' => 'Pending Approval',
            'PARTIALLY_APPROVED' => 'Partially Approved',
            'APPROVED' => 'Approved',
            'DECLINED' => 'Declined',
            'CANCELLED' => 'Cancelled',
            'PENDING_ADL_APPROVAL' => 'Pending ADL Approval',
            'PENDING' => 'Pending (Legacy)',
            'FIRST_APPROVED' => 'First Approved (Legacy)',
            'REJECTED' => 'Rejected (Legacy)'
        ];
        return $map[$status] ?? ucwords(strtolower(str_replace('_',' ', $status)));
    }
}

if (!function_exists('cap_payment_status_label')) {
    function cap_payment_status_label($status) {
        $status = strtoupper(trim((string)$status));
        $map = [
            'PENDING' => 'Pending Approval',
            'APPROVED' => 'Approved',
            'DECLINED' => 'Declined'
        ];
        return $map[$status] ?? cap_status_label($status);
    }
}

if (!function_exists('cap_status_class')) {
    function cap_status_class($status) {
        $status = strtoupper(trim((string)$status));
        if ($status === 'APPROVED') return 'green';
        if ($status === 'DECLINED' || $status === 'REJECTED' || $status === 'CANCELLED') return 'red';
        if ($status === 'PARTIALLY_APPROVED') return 'amber';
        if (in_array($status, ['PENDING_APPROVAL','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED'], true)) return 'blue';
        return 'gray';
    }
}

if (!function_exists('cap_user_groups')) {
    function cap_user_groups($conn, $userId, $fullName = '', $department = '') {
        $userId = intval($userId);
        $groups = [];
        if ($userId > 0 && cap_table_exists($conn, 'billing_card_approval_approvers')) {
            $rows = cap_rows_prepared($conn, "SELECT approval_group FROM billing_card_approval_approvers WHERE user_id=? AND active=1", 'i', $userId);
            foreach ($rows as $row) {
                $g = strtoupper(trim((string)($row['approval_group'] ?? '')));
                if ($g !== '') $groups[$g] = true;
            }
        }
        $name = strtoupper(trim((string)$fullName));
        $dept = strtoupper(trim((string)$department));

        // Once a group has explicit active members, that mapping is authoritative.
        // Name/department fallbacks are used only while the group is still unconfigured.
        $cashConfigured = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_approval_approvers WHERE approval_group='CASH_APPROVER' AND active=1") > 0;
        $adlConfigured = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_approval_approvers WHERE approval_group='ADL_APPROVER' AND active=1") > 0;
        if (!$cashConfigured && (strpos($name, 'ANGEL') !== false || strpos($name, 'ALICE') !== false)) $groups['CASH_APPROVER'] = true;

        // PATCH V2 406: ADL fallback authority.
        // When System Admin has not configured an explicit ADL approver yet, an active
        // ADL-department account must still be able to process CARD / BANK TRANSFER / OTHER
        // components. This fixes the dead-end where ADL could monitor a request but the
        // Approve / Decline controls never appeared. Once an explicit ADL_APPROVER mapping
        // exists, that mapping remains authoritative and other ADL users are view-only.
        if (!$adlConfigured) {
            $adlFallback = false;
            if ($userId > 0 && cap_table_exists($conn, 'users')) {
                $adlFallback = cap_count_prepared(
                    $conn,
                    "SELECT COUNT(*) total FROM users WHERE id=? AND UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' AND UPPER(COALESCE(department,''))='ADL' AND UPPER(COALESCE(role,'')) IN ('STAFF','MANAGER')",
                    'i',
                    $userId
                ) > 0;
            } elseif ($dept === 'ADL' && strpos($name, 'CHERRY') !== false) {
                // Compatibility fallback for environments where the current user row cannot be read.
                $adlFallback = true;
            }
            if ($adlFallback) $groups['ADL_APPROVER'] = true;
        }
        return array_keys($groups);
    }
}

if (!function_exists('cap_user_in_group')) {
    function cap_user_in_group($conn, $userId, $group, $fullName = '', $department = '') {
        return in_array(strtoupper((string)$group), cap_user_groups($conn, $userId, $fullName, $department), true);
    }
}

if (!function_exists('cap_user_view_groups')) {
    function cap_user_view_groups($conn, $userId, $fullName = '', $department = '', $role = '') {
        $groups = array_fill_keys(cap_user_groups($conn, $userId, $fullName, $department), true);
        $dept = strtoupper(trim((string)$department));
        $r = strtoupper(trim((string)$role));
        // ADL team members may monitor ADL-routed requests and Billing comments,
        // but component decisions still require explicit ADL_APPROVER membership.
        if (in_array($r, ['STAFF','MANAGER'], true) && $dept === 'ADL') $groups['ADL_APPROVER'] = true;
        return array_keys($groups);
    }
}

if (!function_exists('cap_can_view_ticket')) {
    function cap_can_view_ticket($conn, $ticket, $context) {
        if (!$ticket || !is_array($ticket)) return false;
        if (!empty($context['is_admin'])) return true;
        if (!empty($context['is_branch'])) return strtoupper((string)$ticket['request_branch']) === strtoupper((string)($context['branch'] ?? ''));
        if (!empty($context['is_billing'])) return true;
        $groups = (array)($context['view_groups'] ?? ($context['approval_groups'] ?? []));
        if (!$groups) return false;
        if (cap_is_new_flow($ticket)) {
            $payments = cap_get_payments($conn, intval($ticket['id']));
            foreach ($payments as $payment) if (in_array(strtoupper((string)$payment['approval_group']), $groups, true)) return true;
            return false;
        }
        if (cap_is_adl_v403_flow($ticket) && in_array('ADL_APPROVER', $groups, true)) return true;
        return false;
    }
}

if (!function_exists('cap_can_decide_payment')) {
    function cap_can_decide_payment($payment, $context) {
        if (!$payment || strtoupper((string)($payment['approval_status'] ?? '')) !== 'PENDING') return false;
        $group = strtoupper((string)($payment['approval_group'] ?? ''));
        return in_array($group, (array)($context['approval_groups'] ?? []), true);
    }
}

if (!function_exists('cap_recalculate_ticket_status')) {
    function cap_recalculate_ticket_status($conn, $ticketId, $actorId = 0, $actorEmail = '') {
        $ticket = cap_get_ticket($conn, $ticketId);
        if (!$ticket || !cap_is_new_flow($ticket)) return $ticket['status'] ?? '';
        $payments = cap_get_payments($conn, $ticketId);
        if (!$payments) return $ticket['status'] ?? '';

        $approved = 0; $declined = 0; $pending = 0;
        $adlStatuses = [];
        foreach ($payments as $payment) {
            $st = strtoupper((string)($payment['approval_status'] ?? 'PENDING'));
            if ($st === 'APPROVED') $approved++;
            elseif ($st === 'DECLINED') $declined++;
            else $pending++;
            if (strtoupper((string)($payment['approval_group'] ?? '')) === 'ADL_APPROVER') $adlStatuses[] = $st;
        }

        if ($declined > 0) $newStatus = 'DECLINED';
        elseif ($pending === 0 && $approved === count($payments)) $newStatus = 'APPROVED';
        elseif ($approved > 0) $newStatus = 'PARTIALLY_APPROVED';
        else $newStatus = 'PENDING_APPROVAL';

        $adlStatus = null;
        if ($adlStatuses) {
            if (in_array('DECLINED', $adlStatuses, true)) $adlStatus = 'DECLINED';
            elseif (!in_array('PENDING', $adlStatuses, true)) $adlStatus = 'APPROVED';
            elseif (in_array('APPROVED', $adlStatuses, true)) $adlStatus = 'PARTIALLY_APPROVED';
            else $adlStatus = 'PENDING';
        }

        $oldStatus = strtoupper((string)($ticket['status'] ?? ''));
        $stmt = @mysqli_prepare($conn, "UPDATE billing_card_tickets SET status=?,adl_status=?,updated_by=?,updated_by_email=? WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ssisi', $newStatus, $adlStatus, $actorId, $actorEmail, $ticketId);
            @mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        if ($oldStatus !== $newStatus) cap_log($conn, $ticketId, (string)$ticket['ticket_no'], 'OVERALL_STATUS_UPDATED', $oldStatus, $newStatus, 'Overall status recalculated from payment approvals.', $actorId, $actorEmail);
        return $newStatus;
    }
}

if (!function_exists('cap_payment_summary')) {
    function cap_payment_summary($conn, $ticket) {
        if (!$ticket) return '-';
        if (cap_is_new_flow($ticket)) {
            $payments = cap_get_payments($conn, intval($ticket['id']));
            $labels = [];
            foreach ($payments as $p) {
                $method = strtoupper((string)$p['payment_method']);
                if ($method === 'OTHER' && trim((string)$p['other_method']) !== '') $method .= ' (' . trim((string)$p['other_method']) . ')';
                $labels[] = $method;
            }
            return implode(' + ', array_values(array_unique($labels))) ?: '-';
        }
        $label = trim((string)($ticket['mode_of_payment'] ?? $ticket['terms_of_payment'] ?? ''));
        if (strtoupper((string)($ticket['mode_of_payment'] ?? '')) === 'OTHER' && !empty($ticket['mode_of_payment_other'])) $label .= ' — ' . $ticket['mode_of_payment_other'];
        return $label ?: '-';
    }
}

if (!function_exists('cap_original_amount')) {
    function cap_original_amount($ticket) {
        $v = $ticket['original_amount'] ?? null;
        return ($v !== null && $v !== '') ? floatval($v) : floatval($ticket['amount'] ?? 0);
    }
}

if (!function_exists('cap_final_amount')) {
    function cap_final_amount($ticket) {
        $v = $ticket['final_amount'] ?? null;
        return ($v !== null && $v !== '') ? floatval($v) : floatval($ticket['amount'] ?? 0);
    }
}

if (!function_exists('cap_discount_amount')) {
    function cap_discount_amount($ticket) {
        $v = $ticket['discount_amount'] ?? null;
        if ($v !== null && $v !== '') return floatval($v);
        $original = cap_original_amount($ticket);
        $pct = floatval($ticket['discount_percentage'] ?? 0);
        return round($original * ($pct / 100), 2);
    }
}

if (!function_exists('cap_group_members')) {
    function cap_group_members($conn, $group) {
        if (!$conn || !cap_table_exists($conn, 'billing_card_approval_approvers') || !cap_table_exists($conn, 'users')) return [];
        $group = strtoupper(trim((string)$group));
        $rows = cap_rows_prepared($conn, "SELECT u.id,u.full_name,u.email,u.department FROM billing_card_approval_approvers a JOIN users u ON u.id=a.user_id WHERE a.approval_group=? AND a.active=1 AND UPPER(COALESCE(u.status,'ACTIVE'))='ACTIVE' ORDER BY u.full_name,u.email", 's', $group);
        if ($rows) return $rows;

        // PATCH V2 406: keep the UI and decision authority usable before an explicit
        // ADL routing record is configured. The fallback disappears automatically once
        // System Admin saves one or more active ADL_APPROVER mappings.
        if ($group === 'ADL_APPROVER') {
            return cap_rows($conn, "SELECT id,full_name,email,department FROM users WHERE UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' AND UPPER(COALESCE(department,''))='ADL' AND UPPER(COALESCE(role,'')) IN ('STAFF','MANAGER') ORDER BY full_name,email");
        }
        return [];
    }
}
