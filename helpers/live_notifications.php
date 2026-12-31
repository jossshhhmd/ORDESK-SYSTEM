<?php
/* PATCH V2 408: Card Approval attention notifications for ADL and Billing. */
/* PATCH V2 371: Barcode correction/resubmission live notifications. */
/* PATCH V2 369: Barcode Request live notifications inside Stock Requests. */
/* PATCH 364: BSR Ticketing notifications are separated from generic Billing Ticketing. */
/* PATCH 361: MIS Support receives the same System Support queue notifications as System Admin. */
/* PATCH 355: Restore System Support live notifications after later Stock Control overlays. */
/* PATCH 307: Manager live notifications use the dedicated Manager Oversight identity. */
/* PATCH 304: Manager approval notifications apply only to Stock Control replenishment. */
/* PATCH 297: Cancelled Goldsmith Jobs are terminal and must clear active reminders. */
/* PATCH 266: Persistent SW Asia / OMOA Goldsmith reminders until completion */
/* PATCH 265: Reliable OMOA alerts for newly available SW Asia Goldsmith Jobs */
/* PATCH 264: Clear OMOA alerts for eligible SW Asia Goldsmith Jobs */
/* PATCH 261: OMOA support notifications and SW Asia handling revision tracking. */
/* PATCH 252: Goldsmith forwarding live notification + route revision tracking. */
/* PATCH 224: System-wide live notifications and current-page revision tracking. */

require_once __DIR__ . "/access.php";
require_once __DIR__ . "/field_calendar_profile.php";

if (!function_exists("ordesk_live_table_exists")) {
    function ordesk_live_table_exists($conn, $table) {
        static $cache = [];
        $key = strtolower((string)$table);
        if (array_key_exists($key, $cache)) return $cache[$key];
        if (!$conn || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
        $cache[$key] = $result && mysqli_num_rows($result) > 0;
        return $cache[$key];
    }
}

if (!function_exists("ordesk_live_column_exists")) {
    function ordesk_live_column_exists($conn, $table, $column) {
        static $cache = [];
        $key = spl_object_id($conn) . ":" . strtolower((string)$table . "." . (string)$column);
        if (array_key_exists($key, $cache)) return $cache[$key];
        if (!ordesk_live_table_exists($conn, $table) || !preg_match('/^[A-Za-z0-9_]+$/', (string)$column)) return false;
        $safeColumn = mysqli_real_escape_string($conn, (string)$column);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `" . $table . "` LIKE '$safeColumn'");
        $cache[$key] = $result && mysqli_num_rows($result) > 0;
        return $cache[$key];
    }
}

if (!function_exists("ordesk_live_rows")) {
    function ordesk_live_rows($conn, $sql, $types = "", ...$params) {
        $rows = [];
        if (!$conn) return $rows;
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return $rows;
        if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
        if (!mysqli_stmt_execute($stmt)) return $rows;
        $result = mysqli_stmt_get_result($stmt);
        if (!$result) return $rows;
        while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
        return $rows;
    }
}

if (!function_exists("ordesk_live_ensure_read_table")) {
    function ordesk_live_ensure_read_table($conn) {
        static $ensured = null;
        if ($ensured !== null) return $ensured;
        if (!$conn) return false;
        $sql = "CREATE TABLE IF NOT EXISTS ordesk_notification_reads (
            user_id INT NOT NULL,
            event_key VARCHAR(64) NOT NULL,
            read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, event_key),
            INDEX idx_notification_read_time (user_id, read_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $ensured = mysqli_query($conn, $sql) !== false;
        return $ensured;
    }
}

/* System Admin corrections (LWF # / Invoice # / Price) -> Billing bell + Branch Findings badge. One group per save. */
if (!function_exists("ordesk_live_admin_edit_findings")) {
    function ordesk_live_admin_edit_findings($conn, $limit = 40) {
        if (!ordesk_live_table_exists($conn, "job_branch_findings")) return [];
        return ordesk_live_rows($conn, "SELECT job_id, MAX(job_no) AS job_no, MAX(branch) AS branch, corrected_at, GROUP_CONCAT(field ORDER BY field SEPARATOR ',') AS fields
            FROM job_branch_findings WHERE billing_reason LIKE 'System Admin correction:%' AND corrected_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY job_id, corrected_at ORDER BY corrected_at DESC LIMIT ?", "i", intval($limit));
    }
    function ordesk_live_admin_edit_key($row) {
        return ordesk_live_event_key("JOBS", $row["job_id"], "ADMIN_EDIT", "", $row["corrected_at"]);
    }
    function ordesk_live_unread_admin_edit_keys($conn, $userId) {
        $userId = intval($userId);
        $keys = [];
        foreach (ordesk_live_admin_edit_findings($conn, 200) as $r) $keys[] = ordesk_live_admin_edit_key($r);
        if ($userId <= 0 || !$keys || !ordesk_live_ensure_read_table($conn)) return $keys;
        $marks = implode(",", array_fill(0, count($keys), "?"));
        $read = array_column(ordesk_live_rows($conn, "SELECT event_key FROM ordesk_notification_reads WHERE user_id=? AND event_key IN ($marks)", "i" . str_repeat("s", count($keys)), $userId, ...$keys), "event_key");
        return array_values(array_diff($keys, $read));
    }
}

if (!function_exists("ordesk_live_context")) {
    function ordesk_live_context() {
        $role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
        $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));
        $branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper(trim((string)($_SESSION["branch"] ?? "")));
        $managerApproverEmail = function_exists("ordesk_env") ? strtolower(trim((string)ordesk_env("ORDESK_STOCK_MANAGER_APPROVER_EMAIL", ""))) : "";
        $currentEmail = strtolower(trim((string)($_SESSION["email"] ?? "")));
        return [
            "user_id" => intval($_SESSION["user_id"] ?? 0),
            "role" => $role,
            "department" => $department,
            "branch" => $branch,
            "is_admin" => $role === "ADMIN",
            "is_support_operator" => function_exists("ordesk_is_system_support_operator") ? ordesk_is_system_support_operator() : ($role === "ADMIN"),
            "is_branch" => $role === "RETAIL" && $branch !== "",
            "is_sw_asia" => $role === "RETAIL" && $branch === "SWASIA",
            "is_stock" => function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : $role === "STOCK_CONTROL",
            "is_billing" => function_exists("ordesk_is_billing_team") ? ordesk_is_billing_team() : (in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["BILLING", "BILLING AND COLLECTION"], true)),
            "is_pmmd" => function_exists("ordesk_is_pmmd_team") ? ordesk_is_pmmd_team() : (in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["PMMD", "PMDD"], true)),
            "is_hr" => in_array($role, ["STAFF", "MANAGER"], true) && $department === "HR",
            "is_audit" => function_exists("ordesk_is_audit_team") ? ordesk_is_audit_team() : (in_array($role, ["STAFF", "MANAGER"], true) && $department === "AUDIT"),
            "is_creatives" => in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true),
            "is_admin_office" => in_array($role, ["STAFF", "MANAGER"], true) && $department === "ADMIN OFFICE",
            "is_adl" => in_array($role, ["STAFF", "MANAGER"], true) && $department === "ADL",
            "is_card_special_approver" => function_exists("ordesk_is_card_special_approver") ? ordesk_is_card_special_approver() : false,
            "is_accounting" => function_exists("ordesk_is_accounting_team") ? ordesk_is_accounting_team() : false,
            "is_cash" => function_exists("ordesk_is_cash_management_team") ? ordesk_is_cash_management_team() : false,
            "is_manager" => function_exists("ordesk_is_manager_oversight")
                ? ordesk_is_manager_oversight()
                : ($role === "MANAGER" && (($managerApproverEmail !== "" && $currentEmail === $managerApproverEmail) || ($managerApproverEmail === "" && $department === "ADMIN"))),
        ];
    }
}

if (!function_exists("ordesk_live_event_key")) {
    function ordesk_live_event_key($module, $recordId, $kind, $status, $extra = "") {
        if ($module === "SYSTEM_SUPPORT") $status = "";
        return substr(strtoupper(preg_replace('/[^A-Z0-9_]/i', '', (string)$module)), 0, 16) . ":" . sha1(implode("|", [(string)$module, (string)$recordId, (string)$kind, (string)$status, (string)$extra]));
    }
}

if (!function_exists("ordesk_live_add")) {
    function ordesk_live_add(&$items, $module, $recordId, $reference, $kind, $status, $title, $message, $url, $actionLabel, $priority, $updatedAt, $actionable = true, $extraKey = "") {
        $recordId = intval($recordId);
        if ($recordId <= 0 || trim((string)$url) === "") return;
        $eventKey = ordesk_live_event_key($module, $recordId, $kind, $status, $extraKey);
        if (isset($items[$eventKey])) return;
        $items[$eventKey] = [
            "event_key" => $eventKey,
            "module" => strtoupper((string)$module),
            "record_id" => $recordId,
            "reference" => (string)$reference,
            "kind" => strtoupper((string)$kind),
            "status" => strtoupper((string)$status),
            "title" => (string)$title,
            "message" => (string)$message,
            "url" => (string)$url,
            "action_label" => (string)$actionLabel,
            "priority" => intval($priority),
            "updated_at" => (string)$updatedAt,
            "actionable" => (bool)$actionable,
            "is_read" => false,
        ];
    }
}

if (!function_exists("ordesk_live_job_url")) {
    function ordesk_live_job_url($row, $mode = "my_jobs") {
        $type = strtoupper(trim((string)($row["ticket_type"] ?? "JOB")));
        $query = ["mode" => $mode, "job_id" => intval($row["id"] ?? 0)];
        if ($type === "BACKJOB") $query["ticket_type"] = "backjob";
        if ($type === "QUOTATION" || strpos(strtoupper((string)($row["job_no"] ?? "")), "QTN-") === 0) $query["ticket_type"] = "quotation";
        if (in_array($mode, ["billing", "payment_updates"], true)) $query["focus"] = "billing_action";
        $url = "jobs_ticketing.php?" . http_build_query($query);
        if (in_array($mode, ["billing", "payment_updates"], true)) $url .= "#smart-action-panel";
        return $url;
    }
}


if (!function_exists("ordesk_live_goldsmith_work_state")) {
    function ordesk_live_goldsmith_work_state($row) {
        $goldsmith = strtoupper(str_replace(' ', '_', trim((string)($row["jobs_status_goldsmith"] ?? ""))));
        $parent = strtoupper(trim((string)($row["status"] ?? "")));
        if (in_array($goldsmith, ["COMPLETED", "DONE"], true)) return "COMPLETED";
        if (in_array($goldsmith, ["IN_PROGRESS", "IN_GOLDSMITH_PROCESS"], true) || in_array($parent, ["IN_PROGRESS", "IN_GOLDSMITH_PROCESS"], true)) return "IN_PROGRESS";
        return "PENDING";
    }
}


if (!function_exists("ordesk_live_normalize_modules")) {
    function ordesk_live_normalize_modules($modules) {
        $allowed = [
            "JOBS", "POUCH", "STOCKREQ", "STOCKTRANSFER", "SUPPLIES", "DISPLAY", "BILLING", "CARD",
            "HR", "HR_INVENTORY", "CREATIVES", "CREATIVE_MATERIALS",
            "AUDIT", "AUDIT_ADJUSTMENTS", "SYSTEM_SUPPORT", "ACCOUNTING", "ACCOUNTING_CA", "ACCOUNTING_CAL", "ACCOUNTING_CON", "CEO_APPROVALS", "LOG_APPROVALS", "CHARGES", "ADMIN_TICKETS"
        ];
        if (is_string($modules)) $modules = preg_split('/[\s,]+/', $modules, -1, PREG_SPLIT_NO_EMPTY);
        $normalized = [];
        foreach ((array)$modules as $module) {
            $module = strtoupper(trim((string)$module));
            if (in_array($module, $allowed, true)) $normalized[$module] = true;
        }
        return array_keys($normalized);
    }
}

if (!function_exists("ordesk_live_table_revision")) {
    function ordesk_live_table_revision($conn, $table, $fingerprintColumns = []) {
        if (!ordesk_live_table_exists($conn, $table) || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) return "missing";
        $parts = ["COUNT(*) AS row_count"];
        if (ordesk_live_column_exists($conn, $table, "id")) $parts[] = "COALESCE(MAX(id),0) AS max_id";
        $timeColumn = "";
        foreach (["updated_at", "date_updated", "modified_at", "created_at"] as $candidate) {
            if (ordesk_live_column_exists($conn, $table, $candidate)) { $timeColumn = $candidate; break; }
        }
        if ($timeColumn !== "") $parts[] = "COALESCE(DATE_FORMAT(MAX(`$timeColumn`),'%Y-%m-%d %H:%i:%s'),'') AS max_changed";

        $safeFingerprintColumns = [];
        foreach ((array)$fingerprintColumns as $column) {
            if (preg_match('/^[A-Za-z0-9_]+$/', (string)$column) && ordesk_live_column_exists($conn, $table, $column)) $safeFingerprintColumns[] = $column;
        }
        if (!$safeFingerprintColumns) {
            foreach (["id", "status", $timeColumn] as $column) {
                if ($column !== "" && ordesk_live_column_exists($conn, $table, $column)) $safeFingerprintColumns[] = $column;
            }
        }
        $safeFingerprintColumns = array_values(array_unique($safeFingerprintColumns));
        if ($safeFingerprintColumns) {
            $values = array_map(function ($column) { return "COALESCE(CAST(`$column` AS CHAR),'')"; }, $safeFingerprintColumns);
            $parts[] = "COALESCE(SUM(CRC32(CONCAT_WS('|'," . implode(",", $values) . "))),0) AS content_crc";
        }

        $source = "`" . $table . "`";
        $orderColumns = [];
        if ($timeColumn !== "") $orderColumns[] = "`$timeColumn` DESC";
        if (ordesk_live_column_exists($conn, $table, "id")) $orderColumns[] = "`id` DESC";
        if ($orderColumns) {
            $projectionColumns = array_values(array_unique(array_filter(array_merge($safeFingerprintColumns, ["id", $timeColumn]))));
            $projectionColumns = array_values(array_filter($projectionColumns, function ($column) use ($conn, $table) {
                return preg_match('/^[A-Za-z0-9_]+$/', (string)$column) && ordesk_live_column_exists($conn, $table, $column);
            }));
            $projection = $projectionColumns ? implode(",", array_map(function ($column) { return "`$column`"; }, $projectionColumns)) : "*";
            $source = "(SELECT $projection FROM `" . $table . "` ORDER BY " . implode(",", $orderColumns) . " LIMIT 300) AS live_revision_rows";
        }

        $result = mysqli_query($conn, "SELECT " . implode(",", $parts) . " FROM " . $source);
        if (!$result) return "query-error";
        $row = mysqli_fetch_assoc($result) ?: [];
        return sha1(json_encode($row));
    }
}

if (!function_exists("ordesk_live_module_revisions")) {
    function ordesk_live_module_revisions($conn, $modules) {
        $moduleTables = [
            "JOBS" => [
                "job_tickets" => ["id","status","updated_at","billing_status","billing_date","payment_status","balance","jobs_status_goldsmith","process_goldsmith","request_branch"],
                "job_payment_updates" => ["id","job_id","status","updated_at","amount"],
                "job_goldsmith_transfers" => ["id","job_id","from_workspace","to_workspace","forwarded_at"],
                "job_goldsmith_support_sessions" => ["id","job_id","origin_workspace","handler_workspace","status","handled_at","released_at","updated_at"],
            ],
            "POUCH" => ["pouches" => ["id","status","updated_at","source_branch","target_branch"], "pouch_items" => ["id","pouch_id","quantity","created_at"]],
            "STOCKREQ" => ["stock_requests" => ["id","status","fulfillment_status","updated_at","branch","pouch_id"], "stock_request_items" => ["id","request_id","requested_qty","stock_release_qty","released_qty","received_qty","updated_at"], "barcode_requests" => ["id","status","updated_at","branch","pouch_id","prepared_qty"], "barcode_feedback" => ["request_id","status","version","verified_qty","latest_submission_id","updated_at"], "barcode_feedback_activation" => ["id","receipt_floor"], "pouch_receipts" => ["id","pouch_id","received_at","verification_note"], "pouches" => ["id","status","target_branch","archived_status"], "pouch_dispatch_items" => ["id","pouch_id","pouch_item_id","linked_request_no","quantity"], "pouch_items" => ["id","pouch_id","barcode_request_id","quantity"]],
            "STOCKTRANSFER" => ["stock_transfers" => ["id","status","updated_at","from_loc","to_loc","on_hold"]],
            "SUPPLIES" => ["office_supply_requests" => ["id","status","updated_at","branch"]],
            "DISPLAY" => ["display_assets" => ["id","status","updated_at","assigned_branch"]],
            "BILLING" => ["billing_tickets" => ["id","status","updated_at","sender_branch","receiver"]],
            "CARD" => ["billing_card_tickets" => ["id","status","updated_at","request_branch"]],
            "HR" => ["hr_tickets" => ["id","status","updated_at","request_branch","priority"]],
            "HR_INVENTORY" => ["department_inventory_requests" => ["id","status","updated_at","requester_department","target_department"]],
            "CREATIVES" => ["creative_requests" => ["id","status","updated_at","request_branch"]],
            "CREATIVE_MATERIALS" => ["creative_material_dispatches" => ["id","status","updated_at","target_branch"]],
            "AUDIT" => ["audit_charges" => ["id","status","updated_at","assigned_branch"]],
            "CHARGES" => ["audit_charge_monitoring" => ["id","billing_status","billing_at","updated_at"]],
            "AUDIT_ADJUSTMENTS" => ["audit_adjustments" => ["id","status","updated_at","transacting_branch"]],
            "ACCOUNTING" => ["acc_payment_tickets" => ["id","status","updated_at","department","handler_id"]],
            "ACCOUNTING_CA" => ["acc_cash_advances" => ["id","status","updated_at","department","created_by"]],
            "ACCOUNTING_CAL" => ["acc_task_runs" => ["id","status","due_date","done_at"]],
            "ACCOUNTING_CON" => ["acc_contracts" => ["id","end_date","updated_at"]],
            "CEO_APPROVALS" => ["ceo_approvals" => ["id","status","updated_at","requester_department"], "ceo_approval_involved" => ["id","status","done_at"]],
            "LOG_APPROVALS" => ["log_approvals" => ["id","status","updated_at","requester_department"], "log_approval_involved" => ["id","status","done_at"]],
            "ADMIN_TICKETS" => ["admin_tickets" => ["id","status","updated_at","adl_user_id"]],
            "SYSTEM_SUPPORT" => [
                "system_support_requests" => ["id","status","updated_at","requester_user_id","impact"],
                "system_support_messages" => ["id","request_id","sender_user_id","created_at"],
                "system_support_notification_events" => ["id","request_id","target_user_id","target_admin","event_type","created_at"],
            ],
        ];
        $revisions = [];
        foreach (ordesk_live_normalize_modules($modules) as $module) {
            $parts = [];
            foreach ($moduleTables[$module] ?? [] as $table => $columns) $parts[$table] = ordesk_live_table_revision($conn, $table, $columns);
            $revisions[$module] = sha1(json_encode($parts));
        }
        return $revisions;
    }
}

if (!function_exists("ordesk_collect_live_notifications")) {
    function ordesk_collect_live_notifications($conn, $limit = 120, $revisionModules = []) {
        $ctx = ordesk_live_context();
        $items = [];
        $feedbackUnavailable=false;
        $branch = $ctx["branch"];
        $isAdmin = $ctx["is_admin"];
        $isSupportOperator = !empty($ctx["is_support_operator"]);

        /* JOBS / QUOTATIONS / BACKJOBS / GOLDSMITH / JOB BILLING */
        if (ordesk_live_table_exists($conn, "job_tickets")) {
            $jobFields = "id, job_no, ticket_type, request_branch, status, process_goldsmith, jobs_status_goldsmith, due_date, payment_status, balance, billing_status, billing_date, partial_payment_stage, source_quotation_id, source_quotation_no, converted_job_id, converted_job_no, updated_at";

            if ($ctx["is_branch"]) {
                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE request_branch = ? AND UPPER(COALESCE(billing_status,'')) = 'PAYMENT NEEDS FIX' AND UPPER(COALESCE(status,'')) <> 'CANCELLED' AND billing_date IS NULL ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) {
                    $isNoChargeFix = in_array(strtoupper(trim((string)($r["payment_status"] ?? ""))), ["NO CHARGE / WARRANTY", "NO CHARGE", "WARRANTY"], true);
                    $correctionUrl = ordesk_live_job_url($r, "my_jobs");
                    if ($isNoChargeFix) {
                        $correctionUrl .= (strpos($correctionUrl, '?') !== false ? '&' : '?') . 'focus=no_charge_correction#no-charge-fix';
                    } else {
                        $correctionUrl .= (strpos($correctionUrl, '?') !== false ? '&' : '?') . 'focus=payment_correction#full-payment-fix';
                    }
                    ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], $isNoChargeFix ? "NO_CHARGE_FIX" : "PAYMENT_FIX", $r["billing_status"], $isNoChargeFix ? "No Charge needs correction" : "Payment needs correction", $r["job_no"] . ($isNoChargeFix ? " was declined by Billing. Correct the No Charge reason and resubmit." : " was declined by Billing. Correct the payment details and resubmit."), $correctionUrl, $isNoChargeFix ? "Fix No Charge" : "Fix Payment", 98, $r["updated_at"], true);
                }

                $pendingPaymentExclusion = ordesk_live_table_exists($conn, "job_payment_updates") ? " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id = job_tickets.id AND pu.status = 'PENDING')" : "";
                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE request_branch = ? AND COALESCE(balance,0) > 0 AND (COALESCE(partial_payment_stage,'') = 'WAITING_FINAL_PAYMENT' OR status IN ('WAITING_FINAL_PAYMENT','RELEASED_TO_BRANCH','FOR_BRANCH_RECEIVE','BRANCH_RECEIVED')) AND UPPER(COALESCE(payment_status,'')) IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')" . $pendingPaymentExclusion . " ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "FINAL_PAYMENT", $r["status"], "Remaining payment needed", $r["job_no"] . " is waiting for the remaining client payment.", ordesk_live_job_url($r, "my_jobs"), "Add Payment", 92, $r["updated_at"], true);

                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE request_branch = ? AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE') AND billing_date IS NOT NULL AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))" . $pendingPaymentExclusion . " ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "CLIENT_RELEASE", $r["status"], "Ready for client release", $r["job_no"] . " is cleared and ready for Branch release.", ordesk_live_job_url($r, "for_receive"), "Open Release", 96, $r["updated_at"], true);

                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE request_branch = ? AND (COALESCE(ticket_type,'JOB')='QUOTATION' OR UPPER(COALESCE(job_no,'')) LIKE 'QTN-%') AND COALESCE(converted_job_id,0)=0 AND COALESCE(converted_job_no,'')='' AND status IN ('QTN_APPROVED','QTN_CLIENT_APPROVED') ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "QUOTATION_CONVERT", $r["status"], "Quotation ready to convert", $r["job_no"] . " is approved and ready to convert into a Job.", ordesk_live_job_url($r, "my_jobs"), "Convert to Job", 94, $r["updated_at"], true);

                if (in_array($branch, ["OFAR", "OMOA", "OBIC", "SWASIA"], true)) {
                    $hasGoldsmithTransfers = ordesk_live_table_exists($conn, "job_goldsmith_transfers");
                    $transferSelect = $hasGoldsmithTransfers
                        ? ", (SELECT t.id FROM job_goldsmith_transfers t WHERE t.job_id=job_tickets.id AND t.to_workspace=? ORDER BY t.id DESC LIMIT 1) AS latest_transfer_id, (SELECT t.from_workspace FROM job_goldsmith_transfers t WHERE t.job_id=job_tickets.id AND t.to_workspace=? ORDER BY t.id DESC LIMIT 1) AS forwarded_from"
                        : ", NULL AS latest_transfer_id, NULL AS forwarded_from";
                    $hasGoldsmithSupport = ordesk_live_table_exists($conn, "job_goldsmith_support_sessions");
                    $supportSelect = $hasGoldsmithSupport
                        ? ", (SELECT s.status FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_status, (SELECT s.handler_workspace FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_handler, (SELECT s.id FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_session_id"
                        : ", NULL AS support_status, NULL AS support_handler, NULL AS support_session_id";
                    $transferTypes = $hasGoldsmithTransfers ? "sss" : "s";
                    $transferParams = $hasGoldsmithTransfers ? [$branch, $branch, $branch] : [$branch];
                    $rows = ordesk_live_rows($conn, "SELECT $jobFields $transferSelect $supportSelect FROM job_tickets WHERE REPLACE(REPLACE(UPPER(TRIM(COALESCE(process_goldsmith,''))),' ',''),'-','') = REPLACE(REPLACE(UPPER(TRIM(?)),' ',''),'-','') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED' AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%' ORDER BY updated_at DESC LIMIT 50", $transferTypes, ...$transferParams);
                    foreach ($rows as $r) {
                        $problem = in_array(strtoupper(str_replace(' ', '_', trim((string)$r["jobs_status_goldsmith"]))), ["UNABLE_TO_COMPLETE"], true) || (!empty($r["due_date"]) && $r["due_date"] < date("Y-m-d"));
                        $isForwarded = intval($r["latest_transfer_id"] ?? 0) > 0;
                        $fromLabel = $isForwarded ? (function_exists("ordesk_branch_label") ? ordesk_branch_label($r["forwarded_from"] ?? "") : ($r["forwarded_from"] ?? "")) : "";

                        // PATCH 266: SW Asia Goldsmith Jobs keep one stable Needs Attention reminder
                        // while they are Pending/In Progress. The text updates as OMOA handles/releases
                        // the Job, but the event key stays the same so users are not spammed with duplicates.
                        if ($branch === "SWASIA") {
                            $supportStatus = strtoupper(trim((string)($r["support_status"] ?? "")));
                            $supportHandler = strtoupper(trim((string)($r["support_handler"] ?? "")));
                            $supportActive = $supportStatus === "ACTIVE" && $supportHandler === "OMOA";
                            $supportReleased = $supportStatus === "RELEASED";
                            $workState = ordesk_live_goldsmith_work_state($r);
                            if ($workState === "COMPLETED") continue;

                            if ($supportActive) {
                                $title = "OMOA is handling this Job";
                                $message = $workState === "IN_PROGRESS"
                                    ? ($r["job_no"] . " is still in progress with OMOA.")
                                    : ($r["job_no"] . " is being handled by OMOA and is waiting for Goldsmith completion.");
                                $actionLabel = "View Progress";
                                $priority = 95;
                            } elseif ($supportReleased) {
                                $title = "Job returned to SW Asia";
                                $message = $r["job_no"] . " was released by OMOA and is ready for SW Asia processing.";
                                $actionLabel = "Open Processing";
                                $priority = 96;
                            } elseif ($problem) {
                                $title = "SW Asia Job needs attention";
                                $message = $r["job_no"] . " needs Goldsmith review.";
                                $actionLabel = "Review Job";
                                $priority = 99;
                            } elseif ($isForwarded) {
                                $title = "SW Asia Job needs processing";
                                $message = $r["job_no"] . " was forwarded from " . $fromLabel . " and is waiting for SW Asia processing.";
                                $actionLabel = "Open Processing";
                                $priority = 95;
                            } else {
                                $title = "SW Asia Job needs processing";
                                $message = $workState === "IN_PROGRESS"
                                    ? ($r["job_no"] . " is still in progress in the SW Asia Goldsmith queue.")
                                    : ($r["job_no"] . " is waiting for SW Asia Goldsmith processing.");
                                $actionLabel = "Open Processing";
                                $priority = 92;
                            }

                            ordesk_live_add(
                                $items, "JOBS", $r["id"], $r["job_no"],
                                "SWASIA_GOLDSMITH_REMINDER", "OPEN",
                                $title, $message,
                                "goldsmith_accomplishments.php?view=my_queue&search=" . rawurlencode((string)$r["job_no"]) . "&open_job_id=" . intval($r["id"]),
                                $actionLabel, $priority, $r["updated_at"], true, "SWASIA"
                            );
                            continue;
                        }

                        $title = $problem ? "Goldsmith job needs attention" : ($isForwarded ? "Forwarded Goldsmith job" : "New Goldsmith assignment");
                        $message = $problem
                            ? ($r["job_no"] . " needs immediate Goldsmith review.")
                            : ($isForwarded ? ($r["job_no"] . " was forwarded from " . $fromLabel . " to your Goldsmith queue.") : ($r["job_no"] . " is assigned to " . (function_exists("ordesk_branch_label") ? ordesk_branch_label($branch) : $branch) . "."));
                        $kind = $problem ? "GOLDSMITH_ATTENTION" : "GOLDSMITH_ASSIGNED";
                        $actionLabel = $problem ? "Review Job" : "Open Processing";
                        $priority = $problem ? 99 : ($isForwarded ? 95 : 90);
                        $extra = $isForwarded ? (string)$r["latest_transfer_id"] : "";
                        ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], $kind, $r["status"], $title, $message, "goldsmith_accomplishments.php?view=my_queue&search=" . rawurlencode((string)$r["job_no"]) . "&open_job_id=" . intval($r["id"]), $actionLabel, $priority, $r["updated_at"], true, $extra);
                    }

                    if ($branch === "OMOA") {
                        $supportJoin = ordesk_live_table_exists($conn, "job_goldsmith_support_sessions")
                            ? ", (SELECT s.id FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_session_id, (SELECT s.status FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_status, (SELECT s.handler_workspace FROM job_goldsmith_support_sessions s WHERE s.job_id=job_tickets.id ORDER BY s.id DESC LIMIT 1) AS support_handler"
                            : ", NULL AS support_session_id, NULL AS support_status, NULL AS support_handler";
                        // Normalize legacy values such as "SW Asia" / "SW-ASIA" so OMOA never misses an eligible support Job.
                        $supportRows = ordesk_live_rows($conn, "SELECT $jobFields $supportJoin FROM job_tickets WHERE REPLACE(REPLACE(UPPER(TRIM(COALESCE(process_goldsmith,''))),' ',''),'-','')='SWASIA' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED' AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%' ORDER BY updated_at DESC LIMIT 50");
                        foreach ($supportRows as $supportJob) {
                            $supportStatus = strtoupper(trim((string)($supportJob["support_status"] ?? "")));
                            $supportHandler = strtoupper(trim((string)($supportJob["support_handler"] ?? "")));
                            $workState = ordesk_live_goldsmith_work_state($supportJob);
                            if ($supportStatus === "COMPLETED" || $workState === "COMPLETED") continue;

                            $handled = $supportStatus === "ACTIVE" && $supportHandler === "OMOA";
                            // If an ACTIVE support session belongs somewhere else, it is not available to OMOA.
                            if ($supportStatus === "ACTIVE" && !$handled) continue;

                            if ($handled) {
                                $title = $workState === "IN_PROGRESS" ? "SW Asia Job still in progress" : "SW Asia Job needs OMOA processing";
                                $message = $workState === "IN_PROGRESS"
                                    ? ($supportJob["job_no"] . " is still in progress with OMOA. Continue Goldsmith processing until completion.")
                                    : ($supportJob["job_no"] . " is being handled by OMOA and still needs Goldsmith processing.");
                                $actionLabel = "Continue Processing";
                                $priority = 97;
                            } else {
                                $title = "SW Asia Job needs OMOA processing";
                                $message = $supportStatus === "RELEASED"
                                    ? ($supportJob["job_no"] . " is still incomplete after being released to SW Asia. OMOA can handle it again if needed.")
                                    : ($supportJob["job_no"] . " is ready for Goldsmith processing and can be handled by OMOA.");
                                $actionLabel = "Open Job";
                                $priority = 96;
                            }

                            // Stable per-Job reminder: Handle / Take Over / Release / Pending -> In Progress
                            // update this same actionable item. It disappears only when Goldsmith work completes.
                            ordesk_live_add(
                                $items, "JOBS", $supportJob["id"], $supportJob["job_no"],
                                "OMOA_SWASIA_REMINDER", "OPEN",
                                $title, $message,
                                "goldsmith_accomplishments.php?view=sw_asia&search=" . rawurlencode((string)$supportJob["job_no"]) . "&open_job_id=" . intval($supportJob["id"]),
                                $actionLabel, $priority, $supportJob["updated_at"], true, "OMOA"
                            );
                        }
                    }

                    if (ordesk_live_table_exists($conn, "job_goldsmith_transfers")) {
                        $transferRows = ordesk_live_rows($conn, "SELECT id,job_id,job_no,from_workspace,to_workspace,reason_label,forwarded_at FROM job_goldsmith_transfers WHERE from_workspace=? AND forwarded_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY id DESC LIMIT 30", "s", $branch);
                        foreach ($transferRows as $transfer) {
                            $toLabel = function_exists("ordesk_branch_label") ? ordesk_branch_label($transfer["to_workspace"] ?? "") : ($transfer["to_workspace"] ?? "");
                            ordesk_live_add($items, "JOBS", intval($transfer["job_id"] ?? 0), $transfer["job_no"] ?? "Job", "GOLDSMITH_FORWARDED_OUT", $transfer["to_workspace"] ?? "", "Job forwarded to " . $toLabel, ($transfer["job_no"] ?? "Job") . " was forwarded to " . $toLabel . "." . (!empty($transfer["reason_label"]) ? " Reason: " . $transfer["reason_label"] . "." : ""), "goldsmith_accomplishments.php?view=my_queue", "Open Queue", 70, $transfer["forwarded_at"] ?? "", false, (string)($transfer["id"] ?? ""));
                        }
                    }
                }
            }

            if ($ctx["is_billing"] || $isAdmin) {
                $firstStage = ordesk_live_column_exists($conn, "job_tickets", "partial_payment_stage") ? "COALESCE(partial_payment_stage,'')='FIRST_PAYMENT_VERIFICATION' OR " : "";
                $paymentExclusion = ordesk_live_table_exists($conn, "job_payment_updates") ? " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id=job_tickets.id AND pu.status='PENDING')" : "";
                $where = "(($firstStage (status IN ('FOR_BILLING','FOR_VERIFICATION') AND (billing_date IS NULL OR UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK')))) OR (UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK')))";
                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE $where" . $paymentExclusion . " ORDER BY updated_at DESC LIMIT 60");
                foreach ($rows as $r) {
                    $isNoChargeCheck = in_array(strtoupper(trim((string)($r["payment_status"] ?? ""))), ["NO CHARGE / WARRANTY", "NO CHARGE", "WARRANTY"], true);
                    ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], $isNoChargeCheck ? "NO_CHARGE_CHECK" : "PAYMENT_CHECK", $r["billing_status"] ?: $r["status"], $isNoChargeCheck ? "No Charge check needed" : "Payment check needed", $r["job_no"] . ($isNoChargeCheck ? " is waiting for Billing No Charge confirmation." : " is waiting for Billing verification."), ordesk_live_job_url($r, "billing"), $isNoChargeCheck ? "Confirm No Charge" : "Check Payment", 97, $r["updated_at"], true);
                }

                if ($ctx["is_billing"]) {
                    $findLabels = ["lwf_no" => "LWF #", "invoice_no" => "Invoice #", "price" => "Price"];
                    foreach (ordesk_live_admin_edit_findings($conn) as $fr) {
                        $what = implode(", ", array_map(function ($f) use ($findLabels) { return $findLabels[$f] ?? $f; }, explode(",", (string)$fr["fields"])));
                        ordesk_live_add($items, "JOBS", $fr["job_id"], $fr["job_no"], "ADMIN_EDIT", "", "System Admin corrected a job", $fr["job_no"] . " (" . $fr["branch"] . "): " . $what . " changed by System Admin because branch staff entered it wrongly. Please re-check.", "jobs_ticketing.php?mode=findings", "Open Findings", 96, $fr["corrected_at"], true, (string)$fr["corrected_at"]);
                    }
                }

                if (ordesk_live_table_exists($conn, "job_payment_updates")) {
                    $rows = ordesk_live_rows($conn, "SELECT p.id AS payment_id, p.job_id AS id, p.job_no, p.ticket_type, p.status AS payment_update_status, p.updated_at, j.request_branch, j.status, j.process_goldsmith, j.jobs_status_goldsmith, j.due_date, j.payment_status, j.balance, j.billing_status, j.billing_date, j.partial_payment_stage, j.source_quotation_id, j.source_quotation_no, j.converted_job_id, j.converted_job_no FROM job_payment_updates p JOIN job_tickets j ON j.id=p.job_id WHERE p.status='PENDING' ORDER BY p.updated_at DESC LIMIT 60");
                    foreach ($rows as $r) ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "SECOND_PAYMENT_CHECK", $r["payment_update_status"], "Additional payment check", $r["job_no"] . " has a new payment receipt for Billing review.", ordesk_live_job_url($r, "billing"), "Review Payment", 99, $r["updated_at"], true, (string)$r["payment_id"]);
                }
            }

            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT $jobFields FROM job_tickets WHERE (COALESCE(ticket_type,'JOB')='QUOTATION' OR UPPER(COALESCE(job_no,'')) LIKE 'QTN-%') AND COALESCE(converted_job_id,0)=0 AND COALESCE(converted_job_no,'')='' AND status IN ('QTN_SENT_TO_SM','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING') ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "QUOTATION_APPROVAL", $r["status"], "Quotation for approval", $r["job_no"] . " is waiting for Stock Control review.", ordesk_live_job_url($r, "pending"), "Review Quotation", 95, $r["updated_at"], true);

                $stockTransferSelect = ordesk_live_table_exists($conn, "job_goldsmith_transfers")
                    ? ", (SELECT t.id FROM job_goldsmith_transfers t WHERE t.job_id=job_tickets.id AND t.to_workspace='OFJI' ORDER BY t.id DESC LIMIT 1) AS latest_transfer_id, (SELECT t.from_workspace FROM job_goldsmith_transfers t WHERE t.job_id=job_tickets.id AND t.to_workspace='OFJI' ORDER BY t.id DESC LIMIT 1) AS forwarded_from"
                    : ", NULL AS latest_transfer_id, NULL AS forwarded_from";
                $rows = ordesk_live_rows($conn, "SELECT $jobFields $stockTransferSelect FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED' AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%' ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) {
                    $isForwarded = intval($r["latest_transfer_id"] ?? 0) > 0;
                    $fromLabel = $isForwarded ? (function_exists("ordesk_branch_label") ? ordesk_branch_label($r["forwarded_from"] ?? "") : ($r["forwarded_from"] ?? "")) : "";
                    ordesk_live_add($items, "JOBS", $r["id"], $r["job_no"], "OFJI_PROCESSING", $r["status"], $isForwarded ? "Forwarded Goldsmith job" : "Stock Control Goldsmith work", $isForwarded ? ($r["job_no"] . " was forwarded from " . $fromLabel . " to OFJI — Stock Control.") : ($r["job_no"] . " is in the OFJI processing queue."), "goldsmith_accomplishments.php?view=my_queue&search=" . rawurlencode((string)$r["job_no"]), "Open Processing", $isForwarded ? 95 : 89, $r["updated_at"], true, $isForwarded ? (string)$r["latest_transfer_id"] : "");
                }
                if (ordesk_live_table_exists($conn, "job_goldsmith_transfers")) {
                    $transferRows = ordesk_live_rows($conn, "SELECT id,job_id,job_no,from_workspace,to_workspace,reason_label,forwarded_at FROM job_goldsmith_transfers WHERE from_workspace='OFJI' AND forwarded_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY id DESC LIMIT 30");
                    foreach ($transferRows as $transfer) {
                        $toLabel = function_exists("ordesk_branch_label") ? ordesk_branch_label($transfer["to_workspace"] ?? "") : ($transfer["to_workspace"] ?? "");
                        ordesk_live_add($items, "JOBS", intval($transfer["job_id"] ?? 0), $transfer["job_no"] ?? "Job", "GOLDSMITH_FORWARDED_OUT", $transfer["to_workspace"] ?? "", "Job forwarded to " . $toLabel, ($transfer["job_no"] ?? "Job") . " was forwarded from OFJI to " . $toLabel . "." . (!empty($transfer["reason_label"]) ? " Reason: " . $transfer["reason_label"] . "." : ""), "goldsmith_accomplishments.php?view=monitoring&search=" . rawurlencode((string)($transfer["job_no"] ?? "")), "View Monitoring", 70, $transfer["forwarded_at"] ?? "", false, (string)($transfer["id"] ?? ""));
                    }
                }
            }
        }

        /* POUCH DELIVERY */
        if (ordesk_live_table_exists($conn, "pouches")) {
            if (($ctx["is_pmmd"] || $isAdmin) && !(function_exists("ordesk_is_pmmd_tc") && ordesk_is_pmmd_tc())) { // PMMD Team Coordinator has no pouch role yet (John 2026-12-10)
                $rows = ordesk_live_rows($conn, "SELECT id,pouch_code,status,source_branch,target_branch,updated_at FROM pouches WHERE status IN ('FOR_PMMD_PICKUP','IN_TRANSIT') ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) ordesk_live_add($items, "POUCH", $r["id"], $r["pouch_code"], "PMMD_ACTION", $r["status"], $r["status"] === "FOR_PMMD_PICKUP" ? "Pouch ready for pickup" : "Pouch in transit", $r["pouch_code"] . " is moving from " . ($r["source_branch"] ?: "-") . " to " . ($r["target_branch"] ?: "-") . ".", "pouch_delivery.php?pouch_search=" . rawurlencode((string)$r["pouch_code"]), "Open Pouch", $r["status"] === "FOR_PMMD_PICKUP" ? 96 : 84, $r["updated_at"], true);
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,pouch_code,status,source_branch,target_branch,updated_at FROM pouches WHERE target_branch=? AND status IN ('HANDED_OVER','FOR_RECEIVE') ORDER BY updated_at DESC LIMIT 50", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "POUCH", $r["id"], $r["pouch_code"], "BRANCH_RECEIVE", $r["status"], "Pouch ready to receive", $r["pouch_code"] . " is waiting for " . (function_exists("ordesk_branch_label") ? ordesk_branch_label($branch) : $branch) . " receiving.", "pouch_delivery.php?pouch_search=" . rawurlencode((string)$r["pouch_code"]), "Receive Pouch", 97, $r["updated_at"], true);
                $rows = ordesk_live_rows($conn, "SELECT id,pouch_code,status,source_branch,target_branch,updated_at FROM pouches WHERE source_branch=? AND status IN ('COMPLETED','IN_STORAGE','IN_USE') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "POUCH", $r["id"], $r["pouch_code"], "POUCH_RECEIVED", $r["status"], "Pouch received", $r["pouch_code"] . " was received at its destination.", "pouch_delivery.php?pouch_search=" . rawurlencode((string)$r["pouch_code"]), "View Pouch", 45, $r["updated_at"], false);
            }
            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,pouch_code,status,source_branch,target_branch,updated_at FROM pouches WHERE target_branch='SM' AND source_branch<>'SM' AND status IN ('SENT_TO_SM','HANDED_OVER') ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) ordesk_live_add($items, "POUCH", $r["id"], $r["pouch_code"], "SM_RECEIVE", $r["status"], "Incoming pouch to Stock Control", $r["pouch_code"] . " is waiting for SM receiving.", "pouch_delivery.php?pouch_search=" . rawurlencode((string)$r["pouch_code"]), "Open Pouch", 95, $r["updated_at"], true);
                if (ordesk_live_column_exists($conn,"pouches","request_linked")) {
                    $rows = ordesk_live_rows($conn, "SELECT id,pouch_code,status,source_branch,target_branch,updated_at FROM pouches WHERE source_branch='SM' AND current_branch='SM' AND request_linked=1 AND status='DRAFT' ORDER BY updated_at DESC LIMIT 50");
                    foreach ($rows as $r) ordesk_live_add($items, "POUCH", $r["id"], $r["pouch_code"], "REQUEST_DRAFT_DISPATCH", $r["status"], "Request pouch ready to dispatch", $r["pouch_code"] . " is a Draft for " . ($r["target_branch"] ?: "Branch") . ". Add any pasabay items, then dispatch it.", "pouch_delivery.php?pouch_search=" . rawurlencode((string)$r["pouch_code"]), "Open Draft", 92, $r["updated_at"], true);
                }
            }
        }

        /* STOCK TRANSFER: bell + pop-up. Same rules as sttr_action_where(); the sender's name is in the message. */
        if (ordesk_live_table_exists($conn, "stock_transfers")) {
            $sttrLabel = function ($v) { return strtoupper((string)$v) === "SM" ? "H.O. Stock Control" : (function_exists("ordesk_branch_label") ? ordesk_branch_label($v) : $v); };
            $sttrAdd = function ($r, $kind, $title, $message, $button) use (&$items, $sttrLabel) {
                ordesk_live_add($items, "STOCKTRANSFER", $r["id"], $r["transfer_no"], $kind, $r["status"], $title, $message, "stock_transfers.php?id=" . intval($r["id"]), $button, 96, $r["updated_at"], true);
            };
            $sttrCols = "id,transfer_no,route,status,from_loc,to_loc,sent_by_name,requested_by_name,updated_at";
            $sttrLoc = $ctx["is_stock"] ? "SM" : ($ctx["is_branch"] ? $branch : "");
            if ($isAdmin || $ctx["is_stock"]) {
                foreach (ordesk_live_rows($conn, "SELECT $sttrCols FROM stock_transfers WHERE status='PENDING_VERIFY' ORDER BY updated_at DESC LIMIT 50") as $r)
                    $sttrAdd($r, "TRANSFER_VERIFY", "Transfer waiting for verification", $r["transfer_no"] . " was sent by " . ($r["sent_by_name"] ?: "a branch") . " (" . $sttrLabel($r["from_loc"]) . ") for " . $sttrLabel($r["to_loc"]) . ".", "Verify Transfer");
                foreach (ordesk_live_rows($conn, "SELECT $sttrCols FROM stock_transfers WHERE status='RECEIVED' ORDER BY updated_at DESC LIMIT 50") as $r)
                    $sttrAdd($r, "TRANSFER_CHECK", "Transfer received - check and approve", $r["transfer_no"] . " was received by " . $sttrLabel($r["to_loc"]) . ". Check the receipt and attachments, then Approve, Reject or keep Pending.", "Check Transfer");
            }
            if ($sttrLoc !== "" && !$isAdmin) {
                foreach (ordesk_live_rows($conn, "SELECT $sttrCols FROM stock_transfers WHERE status='REQUESTED' AND from_loc=? ORDER BY updated_at DESC LIMIT 50", "s", $sttrLoc) as $r)
                    $sttrAdd($r, "TRANSFER_REQUEST", "Transfer request from " . $sttrLabel($r["to_loc"]), ($r["requested_by_name"] ?: $sttrLabel($r["to_loc"])) . " (" . $sttrLabel($r["to_loc"]) . ") asked you for items" . ($r["route"] === "VIA_HO" ? " (to be sent via H.O.)" : "") . ". Send or decline.", "Open Request");
                foreach (ordesk_live_rows($conn, "SELECT $sttrCols FROM stock_transfers WHERE status='PENDING_VERIFY' AND to_loc=? AND EXISTS (SELECT 1 FROM stock_transfer_logs l WHERE l.transfer_id=stock_transfers.id AND l.action='REQUEST') ORDER BY updated_at DESC LIMIT 50", "s", $sttrLoc) as $r)
                    $sttrAdd($r, "TRANSFER_VIA_HO", "Your request was sent via H.O.", $r["transfer_no"] . " was sent by " . $sttrLabel($r["from_loc"]) . " to H.O. Stock Control. They will verify it and forward it to you.", "Open Transfer");
                foreach (ordesk_live_rows($conn, "SELECT $sttrCols FROM stock_transfers WHERE status='FOR_RECEIVING' AND to_loc=? ORDER BY updated_at DESC LIMIT 50", "s", $sttrLoc) as $r) {
                    $who = $r["route"] === "VIA_HO" ? "H.O. Stock Control (from " . $sttrLabel($r["from_loc"]) . ")" : (($r["sent_by_name"] ?: $sttrLabel($r["from_loc"])) . " (" . $sttrLabel($r["from_loc"]) . ")");
                    $sttrAdd($r, "TRANSFER_RECEIVE", "Incoming transfer to receive", $r["transfer_no"] . " was sent by " . $who . ". Confirm what arrived and attach proof.", "Receive Transfer");
                }
            }
        }

        /* STOCK REQUESTS / MANAGER APPROVAL */
        if (ordesk_live_table_exists($conn, "stock_requests")) {
            if (($ctx["is_manager"] ?? false) || $isAdmin) {
                $attSql = ordesk_live_table_exists($conn, "stock_request_attachments") ? "(SELECT COUNT(*) FROM stock_request_attachments a WHERE a.request_id=stock_requests.id)" : "0";
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_type,branch,status,purpose,stock_notes,updated_at," . $attSql . " att FROM stock_requests WHERE request_type IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT') AND status='PENDING_MANAGER_APPROVAL' ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) {
                    $source = $r["request_type"] === "STOCK_REPLENISHMENT" || $r["request_type"] === "STOCK_DOCUMENT" ? "Stock Control" : ($r["branch"] ?: "Branch");
                    $nt = $r["request_type"] === "STOCK_DOCUMENT" ? $r["stock_notes"] : $r["purpose"];
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "MANAGER_APPROVAL", $r["status"], "Manager approval required", ($r["request_type"] === "STOCK_DOCUMENT" ? $r["purpose"] . " (" . $r["request_no"] . ")" : $r["request_no"]) . " from " . $source . " is waiting for Manager approval." . (trim((string)$nt) !== "" ? " Note: " . substr(trim(preg_replace('/\s+/', ' ', (string)$nt)), 0, 80) . "." : "") . " Attachments: " . intval($r["att"]) . ".", "stock_requests.php?mode=manager&request_id=" . intval($r["id"]), "Review Request", 98, $r["updated_at"], true);
                }
            }
            if (($ctx["is_manager"] ?? false) && ordesk_live_table_exists($conn, "stock_request_logs")) {
                $rows = ordesk_live_rows($conn, "SELECT r.id,r.request_no,r.request_type,r.purpose,l.id event_id,l.to_status,l.created_at FROM stock_request_logs l INNER JOIN stock_requests r ON r.id=l.request_id WHERE r.request_type IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT') AND l.action='MANAGER_DECISION' AND l.to_status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED') AND l.actor_user_id=? AND l.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY l.id DESC LIMIT 50", "i", intval($ctx["user_id"]));
                foreach ($rows as $r) {
                    $partial = $r["to_status"] === "MANAGER_PARTIALLY_APPROVED";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "MANAGER_CONFIRMATION", $r["to_status"], $r["request_type"] === "STOCK_DOCUMENT" ? "Document approved" : ($partial ? "Replenishment partially approved" : "Replenishment approved"), $r["request_type"] === "STOCK_DOCUMENT" ? $r["purpose"] . " (" . $r["request_no"] . ") - your approval was saved." : $r["request_no"] . " - your approval was saved. Admin Office is next.", "stock_requests.php?mode=manager&request_id=" . intval($r["id"]), "View Request", 60, $r["created_at"], false, "decision:" . intval($r["event_id"]));
                }
            }
            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_type,branch,status,updated_at FROM stock_requests WHERE (request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND status IN ('SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','STOCK_PREPARING')) OR (request_type='STOCK_REPLENISHMENT' AND status='RELEASED') ORDER BY updated_at DESC LIMIT 70");
                foreach ($rows as $r) {
                    $receive = $r["request_type"] === "STOCK_REPLENISHMENT" && $r["status"] === "RELEASED";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], $receive ? "STOCK_RECEIVE" : "STOCK_PROCESS", $r["status"], $receive ? "Replenishment ready to receive" : "Stock request needs action", $receive ? $r["request_no"] . " was released by Admin Office and is waiting for Stock Control confirmation." : $r["request_no"] . " from " . ($r["branch"] ?: "Branch") . " is ready for Stock Control processing.", "stock_requests.php?mode=" . ($receive ? "receive" : "branch") . "&request_id=" . intval($r["id"]), $receive ? "Confirm Received" : "Open Request", 96, $r["updated_at"], true);
                }
            }
            if ($ctx["is_admin_office"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,status,updated_at FROM stock_requests WHERE request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','READY_FOR_RELEASE') ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "ADMIN_RELEASE", $r["status"], $r["status"] === "READY_FOR_RELEASE" ? "Replenishment ready for release" : "Approved Stock Control replenishment", $r["request_no"] . " needs Admin Office action.", "stock_requests.php?mode=admin&request_id=" . intval($r["id"]), $r["status"] === "READY_FOR_RELEASE" ? "Release to Stock Control" : "Process Request", 95, $r["updated_at"], true);
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,status,manager_notes,updated_at FROM stock_requests WHERE branch=? AND status IN ('MANAGER_DECLINED','COMPLETED') AND updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                foreach ($rows as $r) {
                    $declined = $r["status"] === "MANAGER_DECLINED";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], $declined ? "REQUEST_DECLINED" : "REQUEST_COMPLETE", $r["status"], $declined ? "Solution request declined" : "Stock request completed", $declined ? $r["request_no"] . " was declined" . (trim((string)$r["manager_notes"]) !== "" ? ": " . $r["manager_notes"] : ".") : $r["request_no"] . " is complete.", "stock_requests.php?mode=my&request_id=" . intval($r["id"]), "View Request", $declined ? 75 : 40, $r["updated_at"], false);
                }
            }
        }

        /* PATCH V2 369: BARCODE REQUESTS reuse Stock Requests notifications. */
        if (ordesk_live_table_exists($conn, "barcode_requests")) {
            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,barcode_for_label,status,updated_at FROM barcode_requests WHERE status IN ('NEW','PREPARING','READY') ORDER BY updated_at DESC LIMIT 70");
                foreach ($rows as $r) {
                    $title = $r["status"] === "NEW" ? "New Barcode Request" : ($r["status"] === "PREPARING" ? "Barcode Request in preparation" : "Barcode Request ready for pouch");
                    $action = $r["status"] === "READY" ? "Add to Pouch" : "Open Request";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "BARCODE_".$r["status"], $r["status"], $title, $r["request_no"] . " from " . ($r["branch"] ?: "Branch") . " • " . ($r["barcode_for_label"] ?: "Barcode"), "stock_requests.php?mode=barcode&barcode_id=" . intval($r["id"]), $action, 94, $r["updated_at"], true, "BARCODE");
                }
            }
            if ($ctx["is_branch"] && $branch !== "") {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,barcode_for_label,status,updated_at FROM barcode_requests WHERE branch=? AND (status='NEEDS_CORRECTION' OR (status IN ('IN_TRANSIT','RECEIVED') AND updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY))) ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) {
                    $needsCorrection = $r["status"] === "NEEDS_CORRECTION";
                    $received = $r["status"] === "RECEIVED";
                    $event = $needsCorrection ? "BARCODE_NEEDS_CORRECTION" : ($received ? "BARCODE_RECEIVED" : "BARCODE_RELEASED");
                    $title = $needsCorrection ? "Barcode Request needs correction" : ($received ? "Barcode Request received" : "Barcode Request released");
                    $message = $needsCorrection ? $r["request_no"] . " was returned by Stock Control. Open the request to review what needs to be corrected." : ($received ? $r["request_no"] . " was confirmed received." : $r["request_no"] . " is on the way through Pouch Delivery.");
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], $event, $r["status"], $title, $message, "stock_requests.php?mode=barcode&barcode_id=" . intval($r["id"]), $needsCorrection ? "Correct Request" : "View Request", $needsCorrection ? 98 : ($received ? 35 : 70), $r["updated_at"], $needsCorrection, "BARCODE");
                }
            }
        }

        /* V2.1010: CERTIFICATE REQUESTS. Text = request no. + branch only (never customer data). */
        if (ordesk_live_table_exists($conn, "certificate_requests")) {
            $overdueDays = defined('CERTIFICATE_FEEDBACK_OVERDUE_DAYS') ? (int)CERTIFICATE_FEEDBACK_OVERDUE_DAYS : 7;
            if ($ctx["is_stock"] || $isAdmin) {
                require_once __DIR__ . "/certificate_actions.php"; // same "needs action" rule as the sidebar badge
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,updated_at,DATEDIFF(CURDATE(),received_at) AS days FROM certificate_requests WHERE " . certificate_action_where(true) . " ORDER BY updated_at DESC LIMIT 70");
                foreach ($rows as $r) {
                    $new = $r["status"] === "NEW";
                    $stage = ["PREPARING" => ["CERTIFICATE_PREPARING", "Certificate Request in preparation"], "READY" => ["CERTIFICATE_READY", "Certificate ready for pouch"]][$r["status"]] ?? null;
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], $new ? "CERTIFICATE_NEW" : ($stage[0] ?? "CERTIFICATE_FEEDBACK_OVERDUE"), $r["status"], $new ? "New Certificate Request" : ($stage[1] ?? "Certificate feedback overdue"), $stage || $new ? $r["request_no"] . " from " . ($r["branch"] ?: "Branch") . "." : $r["request_no"] . " from " . ($r["branch"] ?: "Branch") . " has no feedback for " . (int)$r["days"] . " days.","stock_requests.php?mode=certificate&certificate_id=" . intval($r["id"]), "Open Request", $new ? 94 : 80, $r["updated_at"], true, "CERTIFICATE"); // every row here is actionable (same rule as the badge)
                }
            }
            if ($ctx["is_stock"] || $isAdmin) {
                // Branch sent its feedback photo: tell Stock Control (update only, not an action, so no badge count; 7 days like other updates).
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,feedback_at,feedback_by_name FROM certificate_requests WHERE status='RECEIVED' AND feedback_at IS NOT NULL AND feedback_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY feedback_at DESC LIMIT 40");
                foreach ($rows as $r) {
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], "CERTIFICATE_FEEDBACK_RECEIVED", "RECEIVED", "Certificate feedback received", $r["request_no"] . " from " . ($r["branch"] ?: "Branch") . " - feedback photo submitted.", "stock_requests.php?mode=certificate&certificate_id=" . intval($r["id"]), "View Feedback", 40, $r["feedback_at"], false, "CERTIFICATE_FB:" . $r["feedback_at"]);
                }
            }
            if ($ctx["is_branch"] && $branch !== "") {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,status,updated_at FROM certificate_requests WHERE branch=? AND (status='NEEDS_CORRECTION' OR (status='RECEIVED' AND feedback_at IS NULL)) ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) {
                    $fix = $r["status"] === "NEEDS_CORRECTION";
                    ordesk_live_add($items, "STOCKREQ", $r["id"], $r["request_no"], $fix ? "CERTIFICATE_NEEDS_CORRECTION" : "CERTIFICATE_FEEDBACK_NEEDED", $r["status"], $fix ? "Certificate Request needs correction" : "Certificate feedback needed", $fix ? $r["request_no"] . " was returned by Stock Control." : $r["request_no"] . " was received. Submit the feedback photo.", "stock_requests.php?mode=certificate&certificate_id=" . intval($r["id"]), $fix ? "Correct Request" : "Submit Feedback", $fix ? 98 : 90, $r["updated_at"], true, "CERTIFICATE");
                }
            }
        }

        /* V2.699: shared feedback scope includes durable missing-task recovery. */
        if (ordesk_can_access_module('STOCK_REQUESTS') && ($ctx['is_stock'] || $isAdmin || ($ctx['is_branch'] && $branch!==''))) {
            require_once __DIR__.'/barcode_feedback.php';
            $feedbackRows=bfi_attention($conn,$ctx['is_stock'] || $isAdmin,$branch);
            $feedbackUnavailable=$feedbackRows===null || !bfi_receipts_readable($conn) || (!bfi_tasks_readable($conn) && !bfi_tasks_absent($conn));
            foreach($feedbackRows??[] as $r) {
                $missing=empty($r['feedback_task_id']);
                $review=$r['status']==='FOR_REVIEW'; $complete=$r['status']==='COMPLETED'; $manage=ordesk_can_manage_module('STOCK_REQUESTS');
                $title=$missing?'Barcode feedback needs attention':($review?'Installation feedback for review':($r['status']==='NEEDS_UPDATE'?'Installation feedback needs an update':'Barcode installation feedback required'));
                $message=$missing?$r['request_no'].' - '.bfi_label($r['status']).'. Open this request.':$r['request_no'].' - '.(int)$r['verified_qty'].' of '.(int)$r['sent_qty'].' verified.';
                ordesk_live_add($items,'STOCKREQ',$r['request_id'],$r['request_no'],$missing?'BARCODE_FEEDBACK_RECOVERY':'BARCODE_INSTALLATION',$r['status'],$title,$message,'stock_requests.php?mode=barcode&barcode_id='.(int)$r['request_id'].'#installation-feedback',!$manage?'View Feedback':($missing?'Open Request':($review?'Review Feedback':'Update Feedback')),96,$r['updated_at'],$manage,$missing?'BARCODE_FEEDBACK_RECOVERY':'BARCODE_FEEDBACK:'.$r['version']);
            }
        }

        if (ordesk_can_access_module('STOCK_REQUESTS') && $ctx['is_branch'] && $branch!=='') {
            require_once __DIR__.'/barcode_feedback.php';
            $completed=bfi_tasks_readable($conn)?bfi_optional_rows($conn,"SELECT f.*,br.request_no FROM barcode_feedback f JOIN barcode_requests br ON br.id=f.request_id WHERE f.branch=? AND br.branch=? AND f.status='COMPLETED' AND f.updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY f.updated_at DESC LIMIT 70",'ss',$branch,$branch):null;
            if(bfi_tasks_readable($conn) && $completed===null) $feedbackUnavailable=true;
            foreach($completed??[] as $r) ordesk_live_add($items,'STOCKREQ',$r['request_id'],$r['request_no'],'BARCODE_INSTALLATION',$r['status'],'Barcode installation completed',$r['request_no'].' - '.(int)$r['verified_qty'].' of '.(int)$r['sent_qty'].' verified.','stock_requests.php?mode=barcode&barcode_id='.(int)$r['request_id'].'#installation-feedback','View Feedback',40,$r['updated_at'],false,'BARCODE_FEEDBACK:'.$r['version']);
        }

        /* OFFICE SUPPLY REQUESTS */
        if (ordesk_live_table_exists($conn, "office_supply_requests")) {
            if ($ctx["is_adl"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,updated_at FROM office_supply_requests WHERE status='PENDING_ADL_APPROVAL' ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "ADL_APPROVAL", $r["status"], "Supply request for approval", $r["request_no"] . " from " . $r["branch"] . " is waiting for ADL approval.", "admin_supplies.php?mode=approvals&request_id=" . intval($r["id"]), "Review Request", 96, $r["updated_at"], true);
            }
            if ($ctx["is_admin_office"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,updated_at FROM office_supply_requests WHERE status IN ('ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE') ORDER BY updated_at DESC LIMIT 60");
                foreach ($rows as $r) {
                    $label = $r["status"] === "READY_FOR_RELEASE" ? "Release Supplies" : "Process Request";
                    $direct = $r["status"] === "ADMIN_PENDING";
                    $title = $r["status"] === "READY_FOR_RELEASE" ? "Supplies ready for release" : ($direct ? "New Stock Control supply request" : "Approved supply request");
                    ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "ADMIN_PROCESS", $r["status"], $title, $r["request_no"] . " from " . $r["branch"] . " needs Admin Office action.", "admin_supplies.php?mode=requests&request_id=" . intval($r["id"]), $label, 93, $r["updated_at"], true);
                }
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,adl_notes,updated_at FROM office_supply_requests WHERE status='ADL_REJECTED' AND updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "ADMIN_DECLINED", $r["status"], "Supply request declined by ADL", $r["request_no"] . " from " . $r["branch"] . " was declined" . (trim((string)$r["adl_notes"]) !== "" ? ": " . $r["adl_notes"] : "."), "admin_supplies.php?mode=history&request_id=" . intval($r["id"]), "View History", 42, $r["updated_at"], false);
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT r.id,r.request_no,r.branch,r.status,r.adl_notes,r.updated_at,(SELECT c.id FROM office_supply_requests c WHERE c.revision_of_request_id=r.id LIMIT 1) AS revised_request_id,(SELECT c.request_no FROM office_supply_requests c WHERE c.revision_of_request_id=r.id LIMIT 1) AS revised_request_no FROM office_supply_requests r WHERE r.branch=? AND r.status IN ('ADL_APPROVED','ADL_PARTIALLY_APPROVED','ADL_REJECTED','RETURNED_FOR_REVISION','RELEASED','PARTIALLY_RELEASED') ORDER BY r.updated_at DESC LIMIT 50", "s", $branch);
                foreach ($rows as $r) {
                    $needsAction = in_array($r["status"], ["ADL_REJECTED","RETURNED_FOR_REVISION","RELEASED","PARTIALLY_RELEASED"], true);
                    if ($r["status"] === "ADL_REJECTED") {
                        if (intval($r["revised_request_id"] ?? 0) > 0) {
                            $needsAction = false;
                            $title = "Revised supply request created";
                            $message = $r["request_no"] . " was continued as " . ($r["revised_request_no"] ?: "a new request") . ".";
                            $url = "admin_supplies.php?mode=request&view=requests&request_id=" . intval($r["revised_request_id"]);
                            $label = "View Revised Request";
                            $priority = 45;
                        } else {
                            $title = "Supply request declined";
                            $message = $r["request_no"] . " was declined by ADL" . (trim((string)$r["adl_notes"]) !== "" ? ": " . $r["adl_notes"] : ".");
                            $url = "admin_supplies.php?mode=request&view=catalog&revise_from=" . intval($r["id"]);
                            $label = "Create Revised Request";
                            $priority = 97;
                        }
                    } elseif (in_array($r["status"], ["ADL_APPROVED","ADL_PARTIALLY_APPROVED"], true)) {
                        $title = $r["status"] === "ADL_PARTIALLY_APPROVED" ? "Supply request partially approved" : "Supply request approved";
                        $message = $r["status"] === "ADL_PARTIALLY_APPROVED" ? $r["request_no"] . " has a mixed ADL decision. Approved items were sent to Admin Office." : $r["request_no"] . " was approved by ADL and sent to Admin Office.";
                        $url = "admin_supplies.php?mode=request&view=requests&request_id=" . intval($r["id"]);
                        $label = "View Request";
                        $priority = 55;
                    } else {
                        $title = $r["status"] === "RETURNED_FOR_REVISION" ? "Supply request needs revision" : "Supplies ready to receive";
                        $message = $r["request_no"] . " needs Branch action.";
                        $url = "admin_supplies.php?mode=request&view=requests&request_id=" . intval($r["id"]);
                        $label = $r["status"] === "RETURNED_FOR_REVISION" ? "Revise Request" : "Receive Supplies";
                        $priority = 94;
                    }
                    ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "BRANCH_SUPPLY", $r["status"], $title, $message, $url, $label, $priority, $r["updated_at"], $needsAction);
                }
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,updated_at FROM office_supply_requests WHERE branch=? AND status='COMPLETED' AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 20", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "SUPPLY_COMPLETE", $r["status"], "Supply request completed", $r["request_no"] . " is complete.", "admin_supplies.php?mode=request&view=requests&request_id=" . intval($r["id"]), "View Request", 40, $r["updated_at"], false);
            }
            if (($ctx["is_stock"] ?? false) && !$isAdmin) {
                $uid = intval($ctx["user_id"] ?? 0);
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,branch,status,updated_at FROM office_supply_requests WHERE requested_by=? AND branch='STOCK CONTROL' AND status IN ('RELEASED','PARTIALLY_RELEASED') ORDER BY updated_at DESC LIMIT 40", "i", $uid);
                foreach ($rows as $r) {
                    ordesk_live_add($items, "SUPPLIES", $r["id"], $r["request_no"], "STOCK_CONTROL_RECEIVE", $r["status"], "Supplies ready to receive", $r["request_no"] . " was released by Admin Office and is waiting for Stock Control receipt confirmation.", "admin_supplies.php?mode=request&view=requests&request_id=" . intval($r["id"]), "Confirm Received", 94, $r["updated_at"], true);
                }
            }
        }

        /* DISPLAY ASSETS */
        if (ordesk_live_table_exists($conn, "display_assets")) {
            // One bell item per shared code (asset type + SC) and branch, not one per piece.
            $daSelect = "SELECT MIN(id) AS id, IF(COALESCE(base_code,'')='', display_code, CONCAT(LEFT(display_code,3), sc_tag, '-', base_code)) AS code, status, assigned_branch, COUNT(*) AS qty, MAX(updated_at) AS updated_at FROM display_assets";
            $daGroup = " GROUP BY code, status, assigned_branch ORDER BY updated_at DESC LIMIT 50";
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "$daSelect WHERE assigned_branch=? AND status='FOR_RECEIVE'$daGroup", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "DISPLAY", $r["id"], $r["code"], "BRANCH_RECEIVE", $r["status"], "Display asset for receive", $r["code"] . " (" . (int)$r["qty"] . " pc) is assigned to your Branch.", "display_assets.php?display_search=" . rawurlencode((string)$r["code"]), "Receive Asset", 92, $r["updated_at"], true);
            }
            if ($ctx["is_stock"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "$daSelect WHERE status='FOR_RETURN'$daGroup");
                foreach ($rows as $r) ordesk_live_add($items, "DISPLAY", $r["id"], $r["code"], "RETURN_RECEIVE", $r["status"], "Display asset return", $r["code"] . " (" . (int)$r["qty"] . " pc) is waiting for Stock Control return receiving.", "display_assets.php?display_search=" . rawurlencode((string)$r["code"]), "Receive Return", 92, $r["updated_at"], true);
            }
        }

        /* STANDALONE BILLING + BSR TICKETING */
        if (ordesk_live_table_exists($conn, "billing_tickets")) {
            $hasTicketType = ordesk_live_column_exists($conn, "billing_tickets", "ticket_type");
            $generalOnly = $hasTicketType ? " AND COALESCE(ticket_type,'GENERAL')='GENERAL'" : "";

            if ($ctx["is_billing"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,sender_branch,receiver,status,updated_at FROM billing_tickets WHERE (((receiver='BILLING' AND sender_branch<>'BILLING' AND status IN ('PENDING','NEED REVISION','APPROVED','RECEIVED')) OR (sender_branch='BILLING' AND receiver<>'BILLING' AND status IN ('READY FOR DISPATCH','RECEIVED')))" . $generalOnly . ") ORDER BY updated_at DESC LIMIT 60");
                foreach ($rows as $r) {
                    $dispatch = strtoupper($r["sender_branch"]) === "BILLING";
                    $mode = $dispatch ? "dispatches" : "branch_requests";
                    $title = $dispatch ? ($r["status"] === "RECEIVED" ? "Billing dispatch received" : "Billing dispatch action") : "Billing request";
                    $action = $r["status"] === "RECEIVED" ? "Complete Ticket" : ($r["status"] === "APPROVED" ? "Receive Ticket" : ($dispatch ? "Update Dispatch" : "Review Ticket"));
                    ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BILLING_ACTION", $r["status"], $title, $r["ticket_no"] . " needs Billing action.", "billing_ticketing.php?mode=" . $mode . "&ticket_id=" . intval($r["id"]) . "&focus=action#billing-ticket-action", $action, 91, $r["updated_at"], true);
                }

                if ($hasTicketType) {
                    $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,sender_branch,status,updated_at FROM billing_tickets WHERE ticket_type='BSR' AND status IN ('PENDING','SUBMITTED','UNDER REVIEW','APPROVED','RECEIVED') ORDER BY updated_at DESC LIMIT 50");
                    foreach ($rows as $r) {
                        ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BSR_REVIEW", $r["status"], "BSR from " . $r["sender_branch"], $r["ticket_no"] . " is ready for Billing review.", "bsr_ticketing.php?mode=received&ticket_id=" . intval($r["id"]), "Review BSR", 92, $r["updated_at"], true);
                    }
                    $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,sender_branch,status,updated_at FROM billing_tickets WHERE ticket_type='BSR_FORM_REQUEST' AND status IN ('PENDING','RECEIVED') ORDER BY updated_at DESC LIMIT 40");
                    foreach ($rows as $r) {
                        $formReceived = strtoupper($r["status"]) === "RECEIVED";
                        ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BSR_FORM_REQUEST", $r["status"], $formReceived ? "Blank form received by Branch" : "Blank BSR form requested", $formReceived ? ($r["sender_branch"] . " confirmed receipt of the blank BSR form.") : ($r["sender_branch"] . " requested a blank BSR form."), "bsr_ticketing.php?mode=form_requests&ticket_id=" . intval($r["id"]), $formReceived ? "Complete Request" : "Send Blank Form", 93, $r["updated_at"], true);
                    }
                }
            }

            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,sender_branch,receiver,status,updated_at FROM billing_tickets WHERE receiver=? AND sender_branch='BILLING' AND status IN ('READY FOR DISPATCH','IN TRANSIT')" . $generalOnly . " ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BRANCH_RECEIVE", $r["status"], "Billing dispatch incoming", $r["ticket_no"] . " is ready for Branch receiving.", "billing_ticketing.php?mode=incoming&ticket_id=" . intval($r["id"]), "Receive Dispatch", 93, $r["updated_at"], true);
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,sender_branch,receiver,status,updated_at FROM billing_tickets WHERE sender_branch=? AND receiver='BILLING' AND status IN ('APPROVED','NEED REVISION','RECEIVED','COMPLETED','CANCELLED')" . $generalOnly . " AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                foreach ($rows as $r) {
                    $needs = $r["status"] === "NEED REVISION";
                    ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BRANCH_UPDATE", $r["status"], $needs ? "Billing ticket needs revision" : "Billing ticket updated", $r["ticket_no"] . " is now " . $r["status"] . ".", "billing_ticketing.php?mode=my_requests&ticket_id=" . intval($r["id"]), "View Ticket", $needs ? 90 : 44, $r["updated_at"], $needs);
                }

                if ($hasTicketType) {
                    $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,status,updated_at FROM billing_tickets WHERE ticket_type='BSR' AND sender_branch=? AND status IN ('NEED REVISION','COMPLETED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                    foreach ($rows as $r) {
                        $needs = $r["status"] === "NEED REVISION";
                        ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BSR_BRANCH_UPDATE", $r["status"], $needs ? "BSR needs correction" : "BSR completed", $needs ? "Billing requested a correction for " . $r["ticket_no"] . "." : $r["ticket_no"] . " was completed by Billing.", "bsr_ticketing.php?mode=history&ticket_id=" . intval($r["id"]), $needs ? "Fix BSR" : "View BSR", $needs ? 94 : 45, $r["updated_at"], $needs);
                    }
                    $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,status,updated_at FROM billing_tickets WHERE ticket_type='BSR_FORM_REQUEST' AND sender_branch=? AND status='FORM SENT' ORDER BY updated_at DESC LIMIT 20", "s", $branch);
                    foreach ($rows as $r) {
                        ordesk_live_add($items, "BILLING", $r["id"], $r["ticket_no"], "BSR_FORM_READY", $r["status"], "Blank BSR form is ready", "Billing sent the blank BSR form you requested.", "bsr_ticketing.php?mode=my_form_requests&ticket_id=" . intval($r["id"]), "Open Form", 95, $r["updated_at"], true);
                    }
                }
            }
        }

        /* CHARGES BILLING FLOW: Billing (actionable) + Audit (info) see SUBMITTED and recent withdrawals; the submitter scope sees RETURNED + recent APPROVED. */
        if (ordesk_live_column_exists($conn, "audit_charge_monitoring", "billing_status")) {
            if (!function_exists("acm_actor")) require_once __DIR__ . "/charges_monitoring.php";
            $acmLive = acm_actor();
            // Select only columns this database has: a missing V2.982 column (ar_no) must not silently blank every charge bell.
            $acmHas = function ($col) use ($conn) { return ordesk_live_column_exists($conn, "audit_charge_monitoring", $col); };
            $acmReady = $acmHas("billing_status");
            $acmFields = "c.id,c.record_no,c.branch_section,c.billing_status,"
                . ($acmHas("billing_reason") ? "c.billing_reason" : "'' billing_reason") . ","
                . ($acmHas("ar_no") ? "c.ar_no" : "'' ar_no") . ","
                . ($acmHas("billing_at") ? "COALESCE(c.billing_at,c.created_at)" : "c.created_at") . " updated_at";
            $acmAt = $acmHas("billing_at") ? "c.billing_at" : "c.created_at"; // same fallback as the select list
            $acmView = acm_actor_can($acmLive, "records") ? "records&type=ALL" : "my";
            if ($acmReady && ($ctx["is_billing"] || $isAdmin || $acmLive["kind"] === "AUDIT")) {
                $acmActs = $ctx["is_billing"] || $isAdmin;
                foreach (ordesk_live_rows($conn, "SELECT $acmFields FROM audit_charge_monitoring c WHERE c.billing_status='SUBMITTED' ORDER BY c.id DESC LIMIT 60") as $r) {
                    ordesk_live_add($items, "CHARGES", $r["id"], $r["record_no"], "CHARGE_SUBMITTED", "SUBMITTED", "Charge submitted for Billing review", $r["record_no"] . " from " . $r["branch_section"] . " is waiting for Billing review.", "charges_monitoring.php?view=" . ($acmActs ? "billing" : $acmView) . "&record=" . intval($r["id"]), $acmActs ? "Review Charge" : "View Charge", $acmActs ? 90 : 40, $r["updated_at"], $acmActs);
                }
                foreach (ordesk_live_rows($conn, "SELECT $acmFields FROM audit_charge_monitoring c WHERE c.billing_status='CANCELLED' AND c.status<>'REVERSED' AND $acmAt>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY c.id DESC LIMIT 30") as $r) {
                    ordesk_live_add($items, "CHARGES", $r["id"], $r["record_no"], "CHARGE_WITHDRAWN", "CANCELLED", "Charge withdrawn", $r["record_no"] . " was withdrawn: " . $r["billing_reason"], "charges_monitoring.php?view=" . $acmView . "&record=" . intval($r["id"]), "View Charge", 40, $r["updated_at"], false);
                }
                if ($acmActs) { // V2.1004: Audit reversed a charge; the reason is the REVERSE log line. Main charge only (category<>'EMPLOYEE'), so its Employee copy does not ring twice.
                    foreach (ordesk_live_rows($conn, "SELECT c.id,c.record_no,c.branch_section,g.details reason,g.created_at updated_at FROM audit_charge_monitoring c JOIN audit_charge_monitoring_logs g ON g.charge_id=c.id AND g.action='REVERSE' WHERE c.status='REVERSED' AND c.category<>'EMPLOYEE' AND g.created_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY g.id DESC LIMIT 30") as $r) {
                        ordesk_live_add($items, "CHARGES", $r["id"], $r["record_no"], "CHARGE_REVERSED", "REVERSED", "Charge reversed by Audit", $r["record_no"] . " from " . $r["branch_section"] . " was reversed: " . $r["reason"], "charges_monitoring.php?view=records&type=ALL&record=" . intval($r["id"]), "View Charge", 45, $r["updated_at"], false);
                    }
                }
            }
            if ($acmReady && !in_array($acmLive["kind"], ["", "ADL", "ADMIN", "BILLING"], true)) {
                $acmScope = $acmLive["kind"] === "AUDIT" ? "c.created_by=" . intval($acmLive["uid"]) : acm_scope_where($conn, $acmLive);
                foreach (ordesk_live_rows($conn, "SELECT $acmFields FROM audit_charge_monitoring c WHERE c.billing_status='RETURNED' AND $acmScope ORDER BY c.id DESC LIMIT 40") as $r) {
                    ordesk_live_add($items, "CHARGES", $r["id"], $r["record_no"], "CHARGE_RETURNED", "RETURNED", "Charge returned by Billing", $r["record_no"] . " was returned: " . $r["billing_reason"], "charges_monitoring.php?view=entry&edit=1&record=" . intval($r["id"]), "Fix Charge", 94, $r["updated_at"], true);
                }
                foreach (ordesk_live_rows($conn, "SELECT $acmFields FROM audit_charge_monitoring c WHERE c.billing_status='APPROVED' AND $acmAt>=DATE_SUB(NOW(), INTERVAL 7 DAY) AND $acmScope ORDER BY c.id DESC LIMIT 30") as $r) {
                    ordesk_live_add($items, "CHARGES", $r["id"], $r["record_no"], "CHARGE_APPROVED", "APPROVED", "Charge approved by Billing", $r["record_no"] . ($r["ar_no"] ? " was approved. AR " . $r["ar_no"] . " is ready." : " was approved and posted."), "charges_monitoring.php?view=" . $acmView . "&record=" . intval($r["id"]), "View Charge", 45, $r["updated_at"], false);
                }
            }
        }

        /* CARD APPROVAL - PATCH V2 405: per-payment routing + dedicated details page. */
        if (ordesk_live_table_exists($conn, "billing_card_tickets")) {
            $cardGroups = [];
            $cardUid = intval($ctx["user_id"] ?? 0);
            $cashConfigured = false;
            $adlConfigured = false;
            if (ordesk_live_table_exists($conn, "billing_card_approval_approvers")) {
                $configuredGroups = ordesk_live_rows($conn, "SELECT approval_group,COUNT(*) AS total FROM billing_card_approval_approvers WHERE active=1 GROUP BY approval_group");
                foreach ($configuredGroups as $cfg) {
                    $cfgKey = strtoupper(trim((string)($cfg["approval_group"] ?? "")));
                    if ($cfgKey === "CASH_APPROVER" && intval($cfg["total"] ?? 0) > 0) $cashConfigured = true;
                    if ($cfgKey === "ADL_APPROVER" && intval($cfg["total"] ?? 0) > 0) $adlConfigured = true;
                }
                if ($cardUid > 0) {
                    $mappedGroups = ordesk_live_rows($conn, "SELECT approval_group FROM billing_card_approval_approvers WHERE user_id=? AND active=1", "i", $cardUid);
                    foreach ($mappedGroups as $g) {
                        $key = strtoupper(trim((string)($g["approval_group"] ?? "")));
                        if ($key !== "") $cardGroups[$key] = true;
                    }
                }
            }
            $cardName = strtoupper(trim((string)($_SESSION["full_name"] ?? "")));
            if (!$cashConfigured && (strpos($cardName, "ANGEL") !== false || strpos($cardName, "ALICE") !== false)) $cardGroups["CASH_APPROVER"] = true;
            if (!$adlConfigured && strpos($cardName, "CHERRY") !== false) $cardGroups["ADL_APPROVER"] = true;

            /*
             * PATCH V2 408: all ADL monitoring users must be alerted when an ADL-routed
             * component is still pending, even when System Admin configured a specific
             * ADL decision-maker. The dedicated details page still enforces who may decide.
             */
            if ($ctx["is_adl"]) $cardGroups["ADL_APPROVER"] = true;

            if ($cardGroups && ordesk_live_table_exists($conn, "billing_card_ticket_payments")) {
                $groupSql = implode(',', array_map(function($g) use ($conn) { return "'" . mysqli_real_escape_string($conn, $g) . "'"; }, array_keys($cardGroups)));
                $rows = ordesk_live_rows($conn, "SELECT DISTINCT t.id,t.ticket_no,t.request_branch,t.status,t.created_at,t.updated_at FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ($groupSql) AND p.approval_status='PENDING' AND t.status NOT IN ('DECLINED','CANCELLED') ORDER BY t.created_at ASC LIMIT 60");
                foreach ($rows as $r) {
                    $title = $ctx["is_adl"] ? "Sales Payment Approval needs ADL attention" : "Sales Payment Approval needs your decision";
                    $message = $ctx["is_adl"]
                        ? $r["ticket_no"] . " from " . $r["request_branch"] . " still has a CARD / BANK TRANSFER / OTHER component waiting for ADL approval."
                        : $r["ticket_no"] . " from " . $r["request_branch"] . " has a payment component assigned to your approval group.";
                    ordesk_live_add($items, "CARD", $r["id"], $r["ticket_no"], "PAYMENT_APPROVAL", $r["status"], $title, $message, "card_ticket_view.php?id=" . intval($r["id"]) . "&return_mode=pending", "Review Payment Approval", 94, $r["updated_at"], true);
                }
            }
            if ($ctx["is_adl"]) {
                // Previous V403/V404 requests remain actionable for the ADL department under their original rule.
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,request_branch,status,created_at,updated_at FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='PENDING_ADL_APPROVAL' ORDER BY created_at ASC LIMIT 40");
                foreach ($rows as $r) ordesk_live_add($items, "CARD", $r["id"], $r["ticket_no"], "ADL_CARD_APPROVAL_LEGACY", $r["status"], "Previous Sales Payment Approval needs ADL decision", $r["ticket_no"] . " from " . $r["request_branch"] . " is waiting for ADL approval.", "card_ticket_view.php?id=" . intval($r["id"]) . "&return_mode=pending", "Review Payment Approval", 90, $r["updated_at"], true);
            }

            if ($ctx["is_billing"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,request_branch,status,created_at,updated_at FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED') ORDER BY created_at DESC LIMIT 60");
                foreach ($rows as $r) {
                    // Billing is not an approver, but an active Card Approval is still a Billing attention item.
                    // Keep the reminder active until the ticket reaches a terminal decision so Billing does not miss a request.
                    ordesk_live_add($items, "CARD", $r["id"], $r["ticket_no"], "BILLING_CARD_VISIBILITY", $r["status"], "Sales Payment Approval needs Billing review", $r["ticket_no"] . " from " . $r["request_branch"] . " is active. Review the payment/approval status and add a Billing comment if needed.", "card_ticket_view.php?id=" . intval($r["id"]) . "&return_mode=pending", "Review Payment Approval", 88, $r["updated_at"], true);
                }
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,request_branch,status,updated_at FROM billing_card_tickets WHERE status IN ('APPROVED','DECLINED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY updated_at DESC LIMIT 50");
                foreach ($rows as $r) {
                    $title = $r["status"] === "APPROVED" ? "Sales Payment Approval fully approved" : "Sales Payment Approval declined";
                    ordesk_live_add($items, "CARD", $r["id"], $r["ticket_no"], "BILLING_CARD_DECISION", $r["status"], $title, $r["ticket_no"] . " from " . $r["request_branch"] . " is now " . str_replace('_',' ', $r["status"]) . ".", "card_ticket_view.php?id=" . intval($r["id"]) . "&return_mode=" . ($r["status"] === "APPROVED" ? "approved" : "declined"), "View Decision", 58, $r["updated_at"], false);
                }
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,request_branch,status,updated_at FROM billing_card_tickets WHERE request_branch=? AND status IN ('PARTIALLY_APPROVED','APPROVED','DECLINED','REJECTED','CANCELLED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY updated_at DESC LIMIT 50", "s", $branch);
                foreach ($rows as $r) {
                    ordesk_live_add($items, "CARD", $r["id"], $r["ticket_no"], "CARD_DECISION", $r["status"], "Sales Payment Approval updated", $r["ticket_no"] . " is now " . str_replace('_', ' ', $r["status"]) . ".", "card_ticket_view.php?id=" . intval($r["id"]) . "&return_mode=my_cards", "View Approval", 58, $r["updated_at"], false);
                }
            }

            if (ordesk_live_table_exists($conn, "billing_card_ticket_comments")) {
                if ($cardGroups && ordesk_live_table_exists($conn, "billing_card_ticket_payments")) {
                    $groupSql = implode(',', array_map(function($g) use ($conn) { return "'" . mysqli_real_escape_string($conn, $g) . "'"; }, array_keys($cardGroups)));
                    $rows = ordesk_live_rows($conn, "SELECT DISTINCT c.id AS comment_id,c.ticket_id,c.ticket_no,c.created_at,t.status,t.request_branch FROM billing_card_ticket_comments c JOIN billing_card_tickets t ON t.id=c.ticket_id JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ($groupSql) AND c.created_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY c.created_at DESC LIMIT 50");
                    foreach ($rows as $r) ordesk_live_add($items, "CARD", $r["comment_id"], $r["ticket_no"], "BILLING_CARD_COMMENT", $r["status"], "Billing commented on Sales Payment Approval", "Billing added a comment to " . $r["ticket_no"] . " from " . $r["request_branch"] . ".", "card_ticket_view.php?id=" . intval($r["ticket_id"]) . "&return_mode=pending#billing-comments", "View Comment", 74, $r["created_at"], false, (string)$r["comment_id"]);
                }
                if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                    $rows = ordesk_live_rows($conn, "SELECT c.id AS comment_id,c.ticket_id,c.ticket_no,c.created_at,t.status,t.request_branch FROM billing_card_ticket_comments c JOIN billing_card_tickets t ON t.id=c.ticket_id WHERE t.request_branch=? AND c.created_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY c.created_at DESC LIMIT 50", "s", $branch);
                    foreach ($rows as $r) ordesk_live_add($items, "CARD", $r["comment_id"], $r["ticket_no"], "BILLING_CARD_COMMENT", $r["status"], "Billing commented on your Sales Payment Approval", "Billing added a comment to " . $r["ticket_no"] . ".", "card_ticket_view.php?id=" . intval($r["ticket_id"]) . "&return_mode=my_cards#billing-comments", "View Comment", 74, $r["created_at"], false, (string)$r["comment_id"]);
                }
            }
        }

        /* HR REQUESTS */
        if (ordesk_live_table_exists($conn, "hr_tickets")) {
            if ($ctx["is_hr"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,request_branch,title,status,priority,updated_at FROM hr_tickets WHERE status IN ('PENDING','OPEN','IN_PROGRESS') ORDER BY updated_at DESC LIMIT 60");
                foreach ($rows as $r) ordesk_live_add($items, "HR", $r["id"], $r["ticket_no"], "HR_ACTION", $r["status"], "HR request needs action", $r["ticket_no"] . " — " . ($r["title"] ?: "HR request") . ".", "hr_ticketing.php?mode=requests&type=all&ticket_id=" . intval($r["id"]), "Review Request", strtoupper((string)$r["priority"]) === "URGENT" ? 96 : 86, $r["updated_at"], true);
            }
        }

        /* MIS TICKETING (V2.860): the branch hears when MIS moves its ticket */
        $misOwner = strtoupper((string)($_SESSION["role"] ?? "")) === "HR" ? ordesk_hr_profile_home() : ($ctx["is_branch"] ? $branch : "");
        if ($misOwner !== "" && ordesk_live_table_exists($conn, "mis_tickets")) {
            $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,title,status,updated_at FROM mis_tickets WHERE request_branch=?" . (ordesk_own_requests_only() ? " AND created_by=" . (int)($_SESSION["user_id"] ?? 0) : "") . " AND status IN ('IN_PROGRESS','COMPLETED','REJECTED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $misOwner);
            foreach ($rows as $r) {
                $statusLabel = ucwords(strtolower(str_replace("_", " ", (string)$r["status"])));
                ordesk_live_add($items, "MIS", $r["id"], $r["ticket_no"], "MIS_UPDATE", $r["status"], "MIS ticket updated", $r["ticket_no"] . " — " . ($r["title"] ?: "MIS ticket") . " is now " . $statusLabel . ".", "mis_ticketing.php?mode=view&id=" . intval($r["id"]), "View Ticket", 46, $r["updated_at"], false);
            }
        }

        /* ACCOUNTING PAYMENTS (V2.949): Accounting reviews, Accounting manager approves, requester dept hears outcomes */
        if (ordesk_live_table_exists($conn, "acc_payment_tickets")) {
            $accUrl = "accounting_payments.php?mode=view&id=";
            if ($ctx["is_accounting"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,department,status,updated_at FROM acc_payment_tickets WHERE status='SUBMITTED' AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_REVIEW", $r["status"], "Payment request waiting", $r["ticket_no"] . " from " . ($r["department"] ?: "a department") . " is waiting for review.", $accUrl . intval($r["id"]), "Review Request", 84, $r["updated_at"], true);
                if (ordesk_live_table_exists($conn, "acc_supplier_notices")) {
                    $rows = ordesk_live_rows($conn, "SELECT t.id,t.ticket_no,n.created_at AS updated_at FROM acc_supplier_notices n JOIN acc_payment_tickets t ON t.id=n.ticket_id WHERE n.status='FAILED' AND n.created_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) AND n.id=(SELECT MAX(n2.id) FROM acc_supplier_notices n2 WHERE n2.ticket_id=n.ticket_id) ORDER BY n.created_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_NOTICE_FAILED", "FAILED", "Supplier notice failed", "Supplier notice failed for " . $r["ticket_no"] . ".", $accUrl . intval($r["id"]), "Open Request", 80, $r["updated_at"], true);
                }
                if (ordesk_live_column_exists($conn, "acc_payment_tickets", "ceo_approval_id")) {
                    $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,status,updated_at FROM acc_payment_tickets WHERE status='APPROVED' AND ceo_approval_id IS NOT NULL AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_LGT_APPROVED", $r["status"], "LGT approved", $r["ticket_no"] . " was approved by LGT and is ready to send to Cash Management.", $accUrl . intval($r["id"]), "Open Request", 84, $r["updated_at"], true);
                }
            }
            if ($ctx["is_accounting"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,department,status,updated_at FROM acc_payment_tickets WHERE status='IN_REVIEW' AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_APPROVE", $r["status"], "Approval needed", $r["ticket_no"] . " from " . ($r["department"] ?: "a department") . " is ready for approval.", $accUrl . intval($r["id"]), "Review Request", 88, $r["updated_at"], true);
            }
            if (!$isAdmin && $ctx["department"] !== "") {
                $rows = ordesk_live_rows($conn, "SELECT id,ticket_no,status,updated_at FROM acc_payment_tickets WHERE department=? AND status IN ('RETURNED','APPROVED','PAID','CANCELLED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $ctx["department"]);
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_UPDATE", $r["status"], "Payment request updated", $r["ticket_no"] . " is now " . ($r["status"] === "PAID" ? "Complete" : ucwords(strtolower(str_replace("_", " ", (string)$r["status"])))) . ".", $accUrl . intval($r["id"]), "View Request", 46, $r["updated_at"], false);
            }
            // V2.1017 releases: Cash Management pays SENT releases; Accounting hears each paid release and the auto-Complete.
            if (ordesk_live_table_exists($conn, "acc_payment_releases")) {
                if ($ctx["is_cash"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.sent_at,t.id,t.ticket_no FROM acc_payment_releases r JOIN acc_payment_tickets t ON t.id=r.ticket_id WHERE r.status='SENT' AND r.sent_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY r.sent_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_TREASURY", "SENT", "Payment sent to Cash Management", $r["ticket_no"] . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") is ready to pay.", $accUrl . intval($r["id"]), "Open Request", 84, $r["sent_at"], true, "R" . intval($r["rid"]));
                }
                if ($ctx["is_accounting"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.released_at,t.id,t.ticket_no FROM acc_payment_releases r JOIN acc_payment_tickets t ON t.id=r.ticket_id WHERE r.status='RELEASED' AND r.released_at>=DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY r.released_at DESC, r.id DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_RELEASE_PAID", "RELEASED", "Release #" . intval($r["release_no"]) . " paid", $r["ticket_no"] . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") was paid by Cash Management.", $accUrl . intval($r["id"]), "Open Request", 46, $r["released_at"], false, "R" . intval($r["rid"]));
                    $rows = ordesk_live_rows($conn, "SELECT t.id,t.ticket_no,t.updated_at FROM acc_payment_tickets t WHERE t.status='PAID' AND t.updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) AND EXISTS (SELECT 1 FROM acc_payment_releases r WHERE r.ticket_id=t.id) ORDER BY t.updated_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["ticket_no"], "ACC_COMPLETE", "PAID", "Payment complete", $r["ticket_no"] . " is complete: every release was paid.", $accUrl . intval($r["id"]), "Open Request", 46, $r["updated_at"], false);
                }
            }
        }

        /* CEO APPROVALS (V2.970): raw CEO (not Admin acting) decides; requester section hears outcomes; involved sections act after approval */
        if (ordesk_live_table_exists($conn, "ceo_approvals")) {
            $ceoUrl = "ceo_approvals.php?mode=view&id=";
            $ceoAdminMode = function_exists("ordesk_admin_mode_active") && ordesk_admin_mode_active();
            // Display number "LGT-001" (DB keeps CEO-0001) + type prefix. Local copy of ca_display_no/ca_request_types: ceo_approvals.php helper is not loaded here (ca_* name clash).
            $lgtNo = function ($n) { return preg_match('/(\d+)\s*$/', (string)$n, $m) ? "LGT-" . str_pad((string)(int)$m[1], 3, "0", STR_PAD_LEFT) : (string)$n; };
            $typeCols = ordesk_live_column_exists($conn, "ceo_approvals", "request_type");
            $typeMap = ["PO_APPROVAL" => "P.O Approval", "CASH_ADVANCE" => "Cash Advance", "FLIGHT_TICKET" => "Flight Booking", "REFUND" => "Refund", "INCENTIVES" => "Incentives", "EVENT" => "Event", "MGMT_DOCUMENTATION" => "Documentation (Report & Memo)", "MGMT_ADMINISTRATIVE" => "Administrative (Approval of Official Letters)", "MGMT_SYSTEM_ACCESS" => "System Access Request", "REQUEST_FOR_PAYMENT" => "Request For Payment", "ALLOWANCE" => "Allowance", "BRIDAL_FAIR" => "Bridal Fair", "DEPARTMENT_BUDGET" => "Department Budget", "OTHER" => "Other"];
            $typeSel = $typeCols ? ",request_type" : "";
            $typeOf = function ($r) use ($typeMap) { return isset($r["request_type"], $typeMap[$r["request_type"]]) ? $typeMap[$r["request_type"]] . " " : ""; };
            // John 2026-12-04: Admin Access acting as LGT/dept user sees that user's items (reading them marks read for that user).
            $hasInv = ordesk_live_table_exists($conn, "ceo_approval_involved");
            $typeSelA = $typeCols ? ",a.request_type" : "";
            if (strtoupper((string)($_SESSION["role"] ?? "")) === "CEO") {
                // updated_at is the extra key: a resubmitted request rings LGT again.
                $rmkSel = ordesk_live_table_exists($conn, "ceo_approval_logs") ? ",(SELECT l.details FROM ceo_approval_logs l WHERE l.approval_id=ceo_approvals.id ORDER BY l.id DESC LIMIT 1) AS last_detail,(SELECT l.action FROM ceo_approval_logs l WHERE l.approval_id=ceo_approvals.id ORDER BY l.id DESC LIMIT 1) AS last_action" : "";
                $rows = ordesk_live_rows($conn, "SELECT id,approval_no,requester_department,status,updated_at$typeSel$rmkSel FROM ceo_approvals WHERE status='PENDING' ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_PENDING", $r["status"], "Approval request waiting", $typeOf($r) . $lgtNo($r["approval_no"]) . " from " . ($r["requester_department"] ?: "a department") . " is waiting for your approval." . (($r["last_action"] ?? "") === "REMARK" ? " Requester remarks: " . mb_substr(trim((string)$r["last_detail"]), 0, 140) : ""), $ceoUrl . intval($r["id"]), "Review Request", 88, $r["updated_at"], true, $r["updated_at"]);
                $rows = ordesk_live_rows($conn, "SELECT id,approval_no,requester_department,status,updated_at$typeSel FROM ceo_approvals WHERE status='CANCELLED' AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_CANCELLED", $r["status"], "Request cancelled", $typeOf($r) . $lgtNo($r["approval_no"]) . " from " . ($r["requester_department"] ?: "a department") . " was cancelled.", $ceoUrl . intval($r["id"]), "View Request", 46, $r["updated_at"], false);
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.department AS done_dept,i.done_at$typeSelA FROM ceo_approval_involved i JOIN ceo_approvals a ON a.id=i.approval_id WHERE i.status='DONE' AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY i.done_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_DONE", "DONE", "Request done", $typeOf($r) . $lgtNo($r["approval_no"]) . " was marked done by " . ($r["done_dept"] ?: "a section") . ".", $ceoUrl . intval($r["id"]), "View Request", 46, $r["done_at"], false, $r["done_dept"]);
                }
            }
            if (!$isAdmin && ($ctx["department"] !== "" || !empty($ctx["user_id"]))) {
                $dept = $ctx["department"]; $uid = intval($ctx["user_id"] ?? 0);
                // John 2026-12-31: a result rings the requester only; RETURNED also rings the section's Manager/TC ("" = not a lead).
                $role = ordesk_raw_role();
                if ($role === "HR") $role = strtoupper((string)(ordesk_live_rows($conn, "SELECT role FROM users WHERE id=?", "i", $uid)[0]["role"] ?? ""));
                $lead = in_array($role, ["MANAGER", "TC"], true) ? $dept : "";
                // Submitter, the lead for RETURNED, or a receiving section (sort_no>=2) of an APPROVED request. "Requesting" label rows hear nothing.
                $rel = "(a.requester_id=? OR (a.status='RETURNED' AND a.requester_department=? AND a.requester_department<>'') OR (a.status='APPROVED' AND EXISTS (SELECT 1 FROM ceo_approval_involved v WHERE v.approval_id=a.id AND v.department=? AND v.sort_no>=2)))";
                // V2.1007: rows linked to a payment request ring on the payment side (ACC_LGT_APPROVED / ACC_UPDATE), not here.
                $lgtSkip = ordesk_live_column_exists($conn, "acc_payment_tickets", "ceo_approval_id") ? " AND a.id NOT IN (SELECT ceo_approval_id FROM acc_payment_tickets WHERE ceo_approval_id IS NOT NULL)" : "";
                // The receiving section with an OPEN task gets CEO_ACT below instead, so no second bell for the same APPROVED row.
                $notAct = $hasInv ? " AND NOT (a.status='APPROVED' AND EXISTS (SELECT 1 FROM ceo_approval_involved i WHERE i.approval_id=a.id AND i.department=? AND i.sort_no>=2 AND (i.status='OPEN' OR (i.status IN ('DONE','RETURN') AND a.requester_id<>" . $uid . "))))" : "";
                // John 2026-12-04: once another section marked it DONE, the CEO_DONE bell below is the only one for that request (no second "Approved" bell).
                $notDone = $hasInv ? " AND NOT (a.status='APPROVED' AND EXISTS (SELECT 1 FROM ceo_approval_involved d WHERE d.approval_id=a.id AND d.status='DONE' AND (d.department<>? OR a.requester_id=" . $uid . ") AND d.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY)))" : "";
                $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,a.status,a.updated_at,a.requester_department$typeSelA FROM ceo_approvals a WHERE $rel AND a.status IN ('APPROVED','DECLINED','RETURNED','CANCELLED')$lgtSkip$notAct$notDone AND a.updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY a.updated_at DESC LIMIT 30", $hasInv ? "issss" : "iss", ...($hasInv ? [$uid, $lead, $dept, $dept, $dept] : [$uid, $lead, $dept]));
                foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_UPDATE", $r["status"], $r["status"] === "CANCELLED" ? "Request cancelled" : "LGT decision", $typeOf($r) . $lgtNo($r["approval_no"]) . " is now " . ucwords(strtolower((string)$r["status"])) . ($r["status"] === "RETURNED" ? ". Please fix and resubmit." : "."), $ceoUrl . intval($r["id"]), "View Request", 46, $r["updated_at"], $r["status"] === "RETURNED" && $r["requester_department"] === $dept);
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.department AS done_dept,i.done_at$typeSelA FROM ceo_approval_involved i JOIN ceo_approvals a ON a.id=i.approval_id WHERE i.status='DONE' AND (i.department<>? OR (a.requester_id=" . $uid . " AND COALESCE(i.done_by,0)<>" . $uid . ")) AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) AND $rel$lgtSkip AND NOT (a.requester_id<>" . $uid . " AND EXISTS (SELECT 1 FROM ceo_approval_involved x WHERE x.approval_id=a.id AND x.department=? AND x.sort_no>=2 AND x.status='DONE')) AND NOT (a.requester_id<>" . $uid . " AND ?='CASH MANAGEMENT' AND COALESCE(i.done_note,'') IN ('Paid via Treasury','Paid via Cash Management')) ORDER BY i.done_at DESC LIMIT 30", "sissss", $dept, $uid, $lead, $dept, $dept, $dept);
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_DONE", "DONE", "Request done", $typeOf($r) . $lgtNo($r["approval_no"]) . " was marked done by " . ($r["done_dept"] ?: "a section") . ".", $ceoUrl . intval($r["id"]), "View Request", 46, $r["done_at"], false, $r["done_dept"]);
                }
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,a.updated_at" . ($typeCols ? ",a.request_type" : "") . " FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.status='OPEN' AND i.sort_no>=2 ORDER BY a.updated_at DESC LIMIT 30", "s", $ctx["department"]);
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "CEO_ACT", "OPEN", "Action needed", $typeOf($r) . $lgtNo($r["approval_no"]) . " was approved by LGT. Your section is a receiving section; open it to see your next step.", $ceoUrl . intval($r["id"]), "Open Request", 80, $r["updated_at"], true);
                }
            }
            // V2.1018 LGT-form requests paid through Cash Management (release rows carry ceo_approval_id); key prefix "L" never collides with ticket "R" items.
            if (ordesk_live_column_exists($conn, "acc_payment_releases", "ceo_approval_id")) {
                if ($ctx["is_cash"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.sent_at,a.id,a.approval_no FROM acc_payment_releases r JOIN ceo_approvals a ON a.id=r.ceo_approval_id WHERE r.status='SENT' AND r.sent_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY r.sent_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["approval_no"], "LGT_TREASURY", "SENT", "Payment sent to Cash Management", $lgtNo($r["approval_no"]) . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") is ready to pay.", "accounting_payments.php?mode=treasury", "Open Cash Management", 84, $r["sent_at"], true, "L" . intval($r["rid"]));
                }
                if ($ctx["is_accounting"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.released_at,a.id,a.approval_no FROM acc_payment_releases r JOIN ceo_approvals a ON a.id=r.ceo_approval_id WHERE r.status='RELEASED' AND r.released_at>=DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY r.released_at DESC, r.id DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "LGT_RELEASE_PAID", "RELEASED", "Release #" . intval($r["release_no"]) . " paid", $lgtNo($r["approval_no"]) . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") was paid by Cash Management.", $ceoUrl . intval($r["id"]), "Open Request", 46, $r["released_at"], false, "L" . intval($r["rid"]));
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.done_at FROM ceo_approval_involved i JOIN ceo_approvals a ON a.id=i.approval_id WHERE i.department='ACCOUNTING' AND i.sort_no>=2 AND i.status='DONE' AND i.done_note IN ('Paid via Treasury','Paid via Cash Management') AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY i.done_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "LGT_COMPLETE", "DONE", "Payment complete", $lgtNo($r["approval_no"]) . " is complete: every release was paid.", $ceoUrl . intval($r["id"]), "Open Request", 46, $r["done_at"], false);
                }
                if (!$isAdmin && !empty($ctx["user_id"]) && $hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.done_note,a.updated_at FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE (a.requester_id=" . $uid . " OR (a.requester_department=? AND a.requester_department<>'')) AND a.status='APPROVED' AND i.sort_no>=2 AND i.status='RETURN' ORDER BY a.updated_at DESC LIMIT 30", "s", $lead);
                    foreach ($rows as $r) ordesk_live_add($items, "CEO_APPROVALS", $r["id"], $r["approval_no"], "LGT_ACC_RETURN", "RETURN", "Accounting returned a request", "Accounting returned " . $lgtNo($r["approval_no"]) . ": " . (string)$r["done_note"], $ceoUrl . intval($r["id"]), "Update Request", 82, $r["updated_at"], true);
                }
            }
        }

        /* LOG APPROVALS (V2.1047, copy of the LOG block): the listed LOG approver decides; requester section hears outcomes; involved sections act after approval */
        if (ordesk_live_table_exists($conn, "log_approvals")) {
            $logUrl = "log_approvals.php?mode=view&id=";
            $logAdminMode = function_exists("ordesk_admin_mode_active") && ordesk_admin_mode_active();
            // Display number "LOG-001" (DB keeps LOG-0001) + type prefix. Local copy of loa_display_no/loa_request_types: log_approvals.php helper is not loaded here (loa_* name clash).
            $logNo = function ($n) { return preg_match('/(\d+)\s*$/', (string)$n, $m) ? "LOG-" . str_pad((string)(int)$m[1], 3, "0", STR_PAD_LEFT) : (string)$n; };
            $typeCols = ordesk_live_column_exists($conn, "log_approvals", "request_type");
            $typeMap = ["PO_APPROVAL" => "P.O Approval", "CASH_ADVANCE" => "Cash Advance", "FLIGHT_TICKET" => "Flight Booking", "REFUND" => "Refund", "INCENTIVES" => "Incentives", "EVENT" => "Event", "MGMT_DOCUMENTATION" => "Documentation (Report & Memo)", "MGMT_ADMINISTRATIVE" => "Administrative (Approval of Official Letters)", "MGMT_SYSTEM_ACCESS" => "System Access Request", "REQUEST_FOR_PAYMENT" => "Request For Payment", "SUPPLIER_PAYMENT" => "Supplier Payment", "FORWARDER_PAYMENT" => "Forwarder Payment", "MGMT_PRICING" => "Pricing","ALLOWANCE" => "Allowance", "BRIDAL_FAIR" => "Bridal Fair", "DEPARTMENT_BUDGET" => "Department Budget", "OTHER" => "Other"];
            $typeSel = $typeCols ? ",request_type" : "";
            $typeOf = function ($r) use ($typeMap) { return isset($r["request_type"], $typeMap[$r["request_type"]]) ? $typeMap[$r["request_type"]] . " " : ""; };
            // John 2026-12-04: Admin Access acting as LOG/dept user sees that user's items (reading them marks read for that user).
            $hasInv = ordesk_live_table_exists($conn, "log_approval_involved");
            $typeSelA = $typeCols ? ",a.request_type" : "";
            if (ordesk_is_log_approver()) {
                // updated_at is the extra key: a resubmitted request rings LOG again.
                $rmkSel = ordesk_live_table_exists($conn, "log_approval_logs") ? ",(SELECT l.details FROM log_approval_logs l WHERE l.approval_id=log_approvals.id ORDER BY l.id DESC LIMIT 1) AS last_detail,(SELECT l.action FROM log_approval_logs l WHERE l.approval_id=log_approvals.id ORDER BY l.id DESC LIMIT 1) AS last_action" : "";
                $rows = ordesk_live_rows($conn, "SELECT id,approval_no,requester_department,status,updated_at$typeSel$rmkSel FROM log_approvals WHERE status='PENDING' ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_PENDING", $r["status"], "Approval request waiting", $typeOf($r) . $logNo($r["approval_no"]) . " from " . ($r["requester_department"] ?: "a department") . " is waiting for your approval." . (($r["last_action"] ?? "") === "REMARK" ? " Requester remarks: " . mb_substr(trim((string)$r["last_detail"]), 0, 140) : ""), $logUrl . intval($r["id"]), "Review Request", 88, $r["updated_at"], true, $r["updated_at"]);
                $rows = ordesk_live_rows($conn, "SELECT id,approval_no,requester_department,status,updated_at$typeSel FROM log_approvals WHERE status='CANCELLED' AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_CANCELLED", $r["status"], "Request cancelled", $typeOf($r) . $logNo($r["approval_no"]) . " from " . ($r["requester_department"] ?: "a department") . " was cancelled.", $logUrl . intval($r["id"]), "View Request", 46, $r["updated_at"], false);
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.department AS done_dept,i.done_at$typeSelA FROM log_approval_involved i JOIN log_approvals a ON a.id=i.approval_id WHERE i.status='DONE' AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY i.done_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_DONE", "DONE", "Request done", $typeOf($r) . $logNo($r["approval_no"]) . " was marked done by " . ($r["done_dept"] ?: "a section") . ".", $logUrl . intval($r["id"]), "View Request", 46, $r["done_at"], false, $r["done_dept"]);
                }
            }
            if (!$isAdmin && ($ctx["department"] !== "" || !empty($ctx["user_id"]))) {
                $dept = $ctx["department"]; $uid = intval($ctx["user_id"] ?? 0);
                // John 2026-12-31: a result rings the requester only; RETURNED also rings the section's Manager/TC ("" = not a lead).
                $role = ordesk_raw_role();
                if ($role === "HR") $role = strtoupper((string)(ordesk_live_rows($conn, "SELECT role FROM users WHERE id=?", "i", $uid)[0]["role"] ?? ""));
                $lead = in_array($role, ["MANAGER", "TC"], true) ? $dept : "";
                // Submitter, the lead for RETURNED, or a receiving section (sort_no>=2) of an APPROVED request. "Requesting" label rows hear nothing.
                $rel = "(a.requester_id=? OR (a.status='RETURNED' AND a.requester_department=? AND a.requester_department<>'') OR (a.status='APPROVED' AND EXISTS (SELECT 1 FROM log_approval_involved v WHERE v.approval_id=a.id AND v.department=? AND v.sort_no>=2)))";
                // V2.1007: rows linked to a payment request ring on the payment side (ACC_LOG_APPROVED / ACC_UPDATE), not here.
                $logSkip = ordesk_live_column_exists($conn, "acc_payment_tickets", "log_approval_id") ? " AND a.id NOT IN (SELECT log_approval_id FROM acc_payment_tickets WHERE log_approval_id IS NOT NULL)" : "";
                // The receiving section with an OPEN task gets LOG_ACT below instead, so no second bell for the same APPROVED row.
                $notAct = $hasInv ? " AND NOT (a.status='APPROVED' AND EXISTS (SELECT 1 FROM log_approval_involved i WHERE i.approval_id=a.id AND i.department=? AND i.sort_no>=2 AND (i.status='OPEN' OR (i.status IN ('DONE','RETURN') AND a.requester_id<>" . $uid . "))))" : "";
                // John 2026-12-04: once another section marked it DONE, the LOG_DONE bell below is the only one for that request (no second "Approved" bell).
                $notDone = $hasInv ? " AND NOT (a.status='APPROVED' AND EXISTS (SELECT 1 FROM log_approval_involved d WHERE d.approval_id=a.id AND d.status='DONE' AND (d.department<>? OR a.requester_id=" . $uid . ") AND d.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY)))" : "";
                $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,a.status,a.updated_at,a.requester_department$typeSelA FROM log_approvals a WHERE $rel AND a.status IN ('APPROVED','DECLINED','RETURNED','CANCELLED')$logSkip$notAct$notDone AND a.updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY a.updated_at DESC LIMIT 30", $hasInv ? "issss" : "iss", ...($hasInv ? [$uid, $lead, $dept, $dept, $dept] : [$uid, $lead, $dept]));
                foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_UPDATE", $r["status"], $r["status"] === "CANCELLED" ? "Request cancelled" : "LOG decision", $typeOf($r) . $logNo($r["approval_no"]) . " is now " . ucwords(strtolower((string)$r["status"])) . ($r["status"] === "RETURNED" ? ". Please fix and resubmit." : "."), $logUrl . intval($r["id"]), "View Request", 46, $r["updated_at"], $r["status"] === "RETURNED" && $r["requester_department"] === $dept);
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.department AS done_dept,i.done_at$typeSelA FROM log_approval_involved i JOIN log_approvals a ON a.id=i.approval_id WHERE i.status='DONE' AND (i.department<>? OR (a.requester_id=" . $uid . " AND COALESCE(i.done_by,0)<>" . $uid . ")) AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) AND $rel$logSkip AND NOT (a.requester_id<>" . $uid . " AND EXISTS (SELECT 1 FROM log_approval_involved x WHERE x.approval_id=a.id AND x.department=? AND x.sort_no>=2 AND x.status='DONE')) AND NOT (a.requester_id<>" . $uid . " AND ?='CASH MANAGEMENT' AND COALESCE(i.done_note,'') IN ('Paid via Treasury','Paid via Cash Management')) ORDER BY i.done_at DESC LIMIT 30", "sissss", $dept, $uid, $lead, $dept, $dept, $dept);
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_DONE", "DONE", "Request done", $typeOf($r) . $logNo($r["approval_no"]) . " was marked done by " . ($r["done_dept"] ?: "a section") . ".", $logUrl . intval($r["id"]), "View Request", 46, $r["done_at"], false, $r["done_dept"]);
                }
                if ($hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,a.updated_at" . ($typeCols ? ",a.request_type" : "") . " FROM log_approvals a JOIN log_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.status='OPEN' AND i.sort_no>=2 ORDER BY a.updated_at DESC LIMIT 30", "s", $ctx["department"]);
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_ACT", "OPEN", "Action needed", $typeOf($r) . $logNo($r["approval_no"]) . " was approved by LOG. Your section is a receiving section; open it to see your next step.", $logUrl . intval($r["id"]), "Open Request", 80, $r["updated_at"], true);
                }
            }
            // V2.1018 LOG-form requests paid through Cash Management (release rows carry log_approval_id); key prefix "G" never collides with ticket "R" items.
            if (ordesk_live_column_exists($conn, "acc_payment_releases", "log_approval_id")) {
                if ($ctx["is_cash"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.sent_at,a.id,a.approval_no FROM acc_payment_releases r JOIN log_approvals a ON a.id=r.log_approval_id WHERE r.status='SENT' AND r.sent_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY r.sent_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING", $r["id"], $r["approval_no"], "LOG_TREASURY", "SENT", "Payment sent to Cash Management", $logNo($r["approval_no"]) . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") is ready to pay.", "accounting_payments.php?mode=treasury", "Open Cash Management", 84, $r["sent_at"], true, "G" . intval($r["rid"]));
                }
                if ($ctx["is_accounting"] || $isAdmin) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id AS rid,r.release_no,r.amount,r.released_at,a.id,a.approval_no FROM acc_payment_releases r JOIN log_approvals a ON a.id=r.log_approval_id WHERE r.status='RELEASED' AND r.released_at>=DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY r.released_at DESC, r.id DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_RELEASE_PAID", "RELEASED", "Release #" . intval($r["release_no"]) . " paid", $logNo($r["approval_no"]) . " release #" . intval($r["release_no"]) . " (PHP " . number_format((float)$r["amount"], 2) . ") was paid by Cash Management.", $logUrl . intval($r["id"]), "Open Request", 46, $r["released_at"], false, "G" . intval($r["rid"]));
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.done_at FROM log_approval_involved i JOIN log_approvals a ON a.id=i.approval_id WHERE i.department='ACCOUNTING' AND i.sort_no>=2 AND i.status='DONE' AND i.done_note IN ('Paid via Treasury','Paid via Cash Management') AND i.done_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY i.done_at DESC LIMIT 30");
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_COMPLETE", "DONE", "Payment complete", $logNo($r["approval_no"]) . " is complete: every release was paid.", $logUrl . intval($r["id"]), "Open Request", 46, $r["done_at"], false);
                }
                if (!$isAdmin && !empty($ctx["user_id"]) && $hasInv) {
                    $rows = ordesk_live_rows($conn, "SELECT a.id,a.approval_no,i.done_note,a.updated_at FROM log_approvals a JOIN log_approval_involved i ON i.approval_id=a.id WHERE (a.requester_id=" . $uid . " OR (a.requester_department=? AND a.requester_department<>'')) AND a.status='APPROVED' AND i.sort_no>=2 AND i.status='RETURN' ORDER BY a.updated_at DESC LIMIT 30", "s", $lead);
                    foreach ($rows as $r) ordesk_live_add($items, "LOG_APPROVALS", $r["id"], $r["approval_no"], "LOG_ACC_RETURN", "RETURN", "Accounting returned a request", "Accounting returned " . $logNo($r["approval_no"]) . ": " . (string)$r["done_note"], $logUrl . intval($r["id"]), "Update Request", 82, $r["updated_at"], true);
                }
            }
        }

        /* ACCOUNTING CASH ADVANCES (V2.955): staff -> new CA / liquidation; requester -> outcomes + overdue (computed now, no cron) */
        if (ordesk_live_table_exists($conn, "acc_cash_advances")) {
            $caUrl = "accounting_cash_advances.php?mode=view&id=";
            $caLabel = function ($s) { return ucwords(strtolower(str_replace("_", " ", (string)$s))); };
            if ($ctx["is_accounting"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,ca_no,department,status,updated_at FROM acc_cash_advances WHERE status IN ('SUBMITTED','LIQ_SUBMITTED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30");
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING_CA", $r["id"], $r["ca_no"], "CA_STAFF", $r["status"], $r["status"] === "SUBMITTED" ? "Cash advance waiting" : "Liquidation waiting", $r["ca_no"] . " from " . ($r["department"] ?: "a department") . ($r["status"] === "SUBMITTED" ? " is waiting for approval." : " is waiting for review."), $caUrl . intval($r["id"]), "Review Cash Advance", 84, $r["updated_at"], true);
            }
            if ($ctx["user_id"] > 0) {
                $rows = ordesk_live_rows($conn, "SELECT id,ca_no,status,liquidation_due,updated_at FROM acc_cash_advances WHERE created_by=? AND status IN ('APPROVED','RELEASED','LIQ_RETURNED','CLOSED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "i", $ctx["user_id"]);
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING_CA", $r["id"], $r["ca_no"], "CA_UPDATE", $r["status"], "Cash advance updated", $r["ca_no"] . " is now " . $caLabel($r["status"]) . ($r["status"] === "RELEASED" && $r["liquidation_due"] ? ". Liquidate by " . $r["liquidation_due"] . "." : "."), $caUrl . intval($r["id"]), "View Cash Advance", 46, $r["updated_at"], false);
                $rows = ordesk_live_rows($conn, "SELECT id,ca_no,liquidation_due,DATEDIFF(CURDATE(),liquidation_due) AS days_over FROM acc_cash_advances WHERE created_by=? AND status IN ('RELEASED','LIQ_RETURNED') AND liquidation_due<CURDATE() ORDER BY liquidation_due LIMIT 30", "i", $ctx["user_id"]);
                foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING_CA", $r["id"], $r["ca_no"], "CA_OVERDUE", "OVERDUE", "Liquidation overdue", $r["ca_no"] . " liquidation is overdue by " . intval($r["days_over"]) . " day(s).", $caUrl . intval($r["id"]), "Liquidate Now", 90, date("Y-m-d H:i:s"), true);
            }
        }

        /* ACCOUNTING CALENDAR (V2.956): OPEN runs due today / overdue (7-day window) for the assignee, Accounting manager and admin. Read only; runs are generated when the page opens. */
        if (ordesk_live_table_exists($conn, "acc_task_runs") && ordesk_live_table_exists($conn, "acc_tasks")) {
            $calMgr = $ctx["is_accounting"] && strtoupper((string)($_SESSION["role"] ?? "")) === "MANAGER";
            $calAll = $calMgr || $isAdmin;
            if ($calAll || $ctx["user_id"] > 0) {
                $calSql = "SELECT r.id,r.due_date,t.title FROM acc_task_runs r JOIN acc_tasks t ON t.id=r.task_id WHERE r.status='OPEN' AND t.active=1 AND r.due_date<=CURDATE() AND r.due_date>=DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                $rows = $calAll
                    ? ordesk_live_rows($conn, $calSql . " ORDER BY r.due_date LIMIT 30")
                    : ordesk_live_rows($conn, $calSql . " AND t.assignee_id=? ORDER BY r.due_date LIMIT 30", "i", $ctx["user_id"]);
                $today = date("Y-m-d");
                $dueToday = 0;
                foreach ($rows as $r) {
                    if ($r["due_date"] === $today) { $dueToday++; continue; }
                    ordesk_live_add($items, "ACCOUNTING_CAL", $r["id"], $r["title"], "CAL_OVERDUE", "OVERDUE", "Task overdue", $r["title"] . " overdue", "accounting_calendar.php", "Open Calendar", 88, $r["due_date"] . " 00:00:00", true);
                }
                if ($dueToday > 0) ordesk_live_add($items, "ACCOUNTING_CAL", intval(str_replace("-", "", $today)), "TODAY", "CAL_TODAY", $today . ":" . $dueToday, "Accounting tasks due today", $dueToday . " Accounting task(s) due today", "accounting_calendar.php", "Open Calendar", 82, $today . " 00:00:00", true);
            }
        }

        /* MY CALENDAR (V2.1080): owner-only meeting reminders + 8:00 AM agenda. Clock based, so no table revision is needed. */
        require_once __DIR__ . "/my_calendar.php";
        if ($ctx["user_id"] > 0 && mycal_allowed()) {
            try {
                foreach (mycal_due(mycal_events($conn, $ctx["user_id"]), mycal_now()) as $m) {
                    ordesk_live_add($items, "MY_CALENDAR", $m["id"], $m["ref"], $m["kind"], $m["status"], $m["title"], $m["message"], $m["url"], "Open Calendar", 86, $m["at"], true, $m["extra"]);
                }
            } catch (Throwable $e) { error_log("ORDESK My Calendar notifications: " . $e->getMessage()); }
        }

        /* ACCOUNTING CONTRACTS (V2.957): Accounting only; contracts ending within their reminder days. Read time, no cron. */
        if ($ctx["is_accounting"] && ordesk_live_table_exists($conn, "acc_contracts")) {
            $today = date("Y-m-d");
            $rows = ordesk_live_rows($conn, "SELECT id,title,end_date,DATEDIFF(end_date,?) AS days_left FROM acc_contracts WHERE archived=0 AND end_date>=? AND DATEDIFF(end_date,?)<=reminder_days ORDER BY end_date LIMIT 30", "sss", $today, $today, $today);
            foreach ($rows as $r) ordesk_live_add($items, "ACCOUNTING_CON", $r["id"], $r["title"], "CON_EXPIRING", "EXPIRING:" . $r["end_date"], "Contract expiring", $r["title"] . " ends on " . $r["end_date"] . " (" . intval($r["days_left"]) . " day(s) left).", "accounting_contracts.php?id=" . intval($r["id"]), "Open Contract", 80, $today . " 00:00:00", true);
        }

        /* HR INVENTORY REQUESTS (legacy information handoff) */
        if (ordesk_live_table_exists($conn, "department_inventory_requests")) {
            if ($ctx["is_admin_office"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,requester_department,target_department,item_name,status,updated_at FROM department_inventory_requests WHERE target_department='ADMIN OFFICE' AND status='PENDING' AND updated_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY updated_at DESC LIMIT 40");
                foreach ($rows as $r) ordesk_live_add($items, "HR_INVENTORY", $r["id"], $r["request_no"], "NEW_REQUEST", $r["status"], "HR inventory request", $r["request_no"] . " requests " . $r["item_name"] . ".", "hr_inventory_request.php?request_id=" . intval($r["id"]), "View Request", 78, $r["updated_at"], false);
            }
        }

        /* MARKETING / CREATIVE REQUESTS */
        if (ordesk_live_table_exists($conn, "creative_requests")) {
            if ($ctx["is_creatives"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_branch,status,material_type,updated_at FROM creative_requests WHERE status IN ('MARKETING_REVIEW','PENDING','WITH_CREATIVES','FOR_MARKETING_APPROVAL','REVISION_TO_CREATIVES','FOR_DISPATCH','IN_TRANSIT','RECEIVED','INSTALLED','RETURNED') ORDER BY updated_at DESC LIMIT 70");
                foreach ($rows as $r) {
                    $actionable = !in_array($r["status"], ["IN_TRANSIT"], true);
                    $mode = in_array($r["status"], ["FOR_DISPATCH","IN_TRANSIT"], true) ? "dispatch" : "branch_requests";
                    ordesk_live_add($items, "CREATIVES", $r["id"], $r["request_no"], "CREATIVE_ACTION", $r["status"], "Marketing request update", $r["request_no"] . " from " . $r["request_branch"] . " is " . str_replace('_', ' ', $r["status"]) . ".", "creatives.php?mode=" . $mode . "&request_id=" . intval($r["id"]), "Open Request", $actionable ? 87 : 52, $r["updated_at"], $actionable);
                }
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,request_no,request_branch,status,material_type,updated_at FROM creative_requests WHERE request_branch=? AND status IN ('FOR_BRANCH_RECEIVE','FOR_DISPATCH','IN_TRANSIT','RECEIVED','RETURNED','REJECTED','COMPLETED','INSTALLED') ORDER BY updated_at DESC LIMIT 50", "s", $branch);
                foreach ($rows as $r) {
                    $actionable = in_array($r["status"], ["FOR_BRANCH_RECEIVE","FOR_DISPATCH","IN_TRANSIT","RECEIVED","RETURNED"], true);
                    $mode = in_array($r["status"], ["FOR_BRANCH_RECEIVE","FOR_DISPATCH","IN_TRANSIT"], true) ? "for_receive" : "my_requests";
                    $title = in_array($r["status"], ["FOR_BRANCH_RECEIVE","FOR_DISPATCH","IN_TRANSIT"], true) ? "Marketing material for receive" : "Marketing request updated";
                    ordesk_live_add($items, "CREATIVES", $r["id"], $r["request_no"], "BRANCH_CREATIVE", $r["status"], $title, $r["request_no"] . " is " . str_replace('_', ' ', $r["status"]) . ".", "creatives.php?mode=" . $mode . "&request_id=" . intval($r["id"]), $r["status"] === "RECEIVED" ? "Add Installation Proof" : "Open Request", $actionable ? 90 : 45, $r["updated_at"], $actionable);
                }
            }
        }

        /* CREATIVE MATERIAL DISPATCHES */
        if (ordesk_live_table_exists($conn, "creative_material_dispatches")) {
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,dispatch_no,target_branch,status,updated_at FROM creative_material_dispatches WHERE target_branch=? AND status='FOR_BRANCH_RECEIVE' ORDER BY updated_at DESC LIMIT 40", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "CREATIVE_MATERIALS", $r["id"], $r["dispatch_no"], "MATERIAL_RECEIVE", $r["status"], "Creative material for receive", $r["dispatch_no"] . " is waiting for Branch receiving.", "secure_storage.php?scope=CREATIVES#materials", "Receive Materials", 89, $r["updated_at"], true);
            }
            if ($ctx["is_creatives"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,dispatch_no,target_branch,status,updated_at FROM creative_material_dispatches WHERE status='FOR_RETURN' ORDER BY updated_at DESC LIMIT 40");
                foreach ($rows as $r) ordesk_live_add($items, "CREATIVE_MATERIALS", $r["id"], $r["dispatch_no"], "MATERIAL_RETURN", $r["status"], "Creative material return", $r["dispatch_no"] . " from " . $r["target_branch"] . " is ready for return receiving.", "secure_storage.php?scope=CREATIVES#materials", "Receive Return", 89, $r["updated_at"], true);
            }
        }

        /* AUDIT CHARGES / FINDINGS */
        if (ordesk_live_table_exists($conn, "audit_charges")) {
            if ($ctx["is_audit"] || $isAdmin) {
                $rows = ordesk_live_rows($conn, "SELECT id,charge_no,assigned_branch,status,updated_at FROM audit_charges WHERE status IN ('DRAFT','FOR_REVIEW','BRANCH_RESPONDED','DISPUTED') ORDER BY updated_at DESC LIMIT 60");
                foreach ($rows as $r) {
                    $mode = in_array($r["status"], ["BRANCH_RESPONDED","DISPUTED"], true) ? "branch_responses" : "for_review";
                    ordesk_live_add($items, "AUDIT", $r["id"], $r["charge_no"], "AUDIT_ACTION", $r["status"], "Audit finding needs action", $r["charge_no"] . " for " . ($r["assigned_branch"] ?: "-") . " is " . str_replace('_', ' ', $r["status"]) . ".", "audit.php?mode=" . $mode . "&charge_id=" . intval($r["id"]), "Review Finding", 90, $r["updated_at"], true);
                }
            }
            if ($ctx["is_branch"] && !$ctx["is_sw_asia"]) {
                $rows = ordesk_live_rows($conn, "SELECT id,charge_no,assigned_branch,status,updated_at FROM audit_charges WHERE assigned_branch=? AND status IN ('SENT_TO_BRANCH','FOR_CORRECTION') ORDER BY updated_at DESC LIMIT 50", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "AUDIT", $r["id"], $r["charge_no"], "BRANCH_RESPONSE", $r["status"], "Audit response required", $r["charge_no"] . " needs your Branch response.", "audit.php?mode=for_response&charge_id=" . intval($r["id"]), "Respond to Audit", 96, $r["updated_at"], true);
                $rows = ordesk_live_rows($conn, "SELECT id,charge_no,assigned_branch,status,updated_at FROM audit_charges WHERE assigned_branch=? AND status IN ('RESOLVED','APPROVED','POSTED','COMPLETED','REJECTED') AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "s", $branch);
                foreach ($rows as $r) ordesk_live_add($items, "AUDIT", $r["id"], $r["charge_no"], "AUDIT_RESULT", $r["status"], "Audit finding updated", $r["charge_no"] . " is now " . $r["status"] . ".", "audit.php?mode=resolved&charge_id=" . intval($r["id"]), "View Finding", 46, $r["updated_at"], false);
            }
        }

        /* AUDIT ADJUSTMENTS */
        if (ordesk_live_table_exists($conn, "audit_adjustments") && ($ctx["is_audit"] || $isAdmin)) {
            $rows = ordesk_live_rows($conn, "SELECT id,adjustment_no,status,transacting_branch,updated_at FROM audit_adjustments WHERE status IN ('DRAFT','FOR_REVIEW','DISPUTED') ORDER BY updated_at DESC LIMIT 50");
            foreach ($rows as $r) ordesk_live_add($items, "AUDIT_ADJUSTMENTS", $r["id"], $r["adjustment_no"], "ADJUSTMENT_ACTION", $r["status"], "Audit adjustment needs action", $r["adjustment_no"] . " is " . str_replace('_', ' ', $r["status"]) . ".", "audit_adjustments.php?mode=dashboard&adjustment_id=" . intval($r["id"]), "Open Adjustment", 84, $r["updated_at"], true);
        }

        /* V2.835: AUDIT CALENDAR - new schedules assigned to the linked auditor (H.O. and On-site), upcoming only, created/changed in the last 14 days. */
        foreach (["audit", "mis", "admin_office"] as $calNk) {
            if ($calNk === "mis" && !(function_exists("ordesk_is_mis_team") && (ordesk_is_mis_team() || ordesk_parent_manager_covers(["MIS"])))) continue;
            if ($calNk === "admin_office" && !(function_exists("ordesk_is_admin_office_team") && (ordesk_is_admin_office_team() || ordesk_parent_manager_covers(["ADMIN OFFICE"])))) continue;
            $calFp = fcal_profiles()[$calNk]; $calAp = adir_profiles()[$calNk]; $calT = $calFp["tables"]; $calLk = $calAp["tables"]["links"]; $calDr = $calAp["tables"]["directory"]; $calRo = $calFp["route"]; $calMo = $calNk === "mis" ? "MIS" : ($calNk === "admin_office" ? "Admin Section" : "AUDIT"); $calKp = $calNk === "mis" ? "MIS_CALENDAR_" : ($calNk === "admin_office" ? "ADMIN_CALENDAR_" : "");
        if ($ctx["user_id"] > 0 && ordesk_live_table_exists($conn, $calLk)) {
            if (ordesk_live_table_exists($conn, $calT['native_daily'])) {
                $rows = ordesk_live_rows($conn, "SELECT d.id,d.activity_date,d.activity_text,d.actor_name,d.created_at FROM {$calT['native_daily']} d JOIN {$calLk} l ON l.employee_id=d.employee_id WHERE l.user_id=? AND d.origin='HO' AND COALESCE(d.effective_user_id,0)<>? AND d.activity_date>=CURDATE() AND d.created_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY d.created_at DESC LIMIT 20", "ii", $ctx["user_id"], $ctx["user_id"]);
                foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], date("M j, Y", strtotime($r["activity_date"])), $calKp . "HO_SCHEDULE", "ASSIGNED", "New Head Office schedule", date("D, M j", strtotime($r["activity_date"])) . ": " . $r["activity_text"] . (!empty($r["actor_name"]) ? " (by " . $r["actor_name"] . ")" : ""), $calRo . "?view=mine", "View Schedule", 82, $r["created_at"], false);
            }
            if (ordesk_live_table_exists($conn, $calT['personnel_assignments']) && ordesk_live_table_exists($conn, $calT['inventories'])) {
                $rows = ordesk_live_rows($conn, "SELECT i.id,i.branch_code,i.inventory_date,i.inventory_end_date,i.updated_at FROM {$calT['inventories']} i JOIN {$calLk} l ON l.user_id=? WHERE EXISTS(SELECT 1 FROM {$calT['personnel_assignments']} a WHERE a.inventory_id=i.id AND a.employee_id=l.employee_id) AND COALESCE(i.inventory_end_date,i.inventory_date)>=CURDATE() AND i.updated_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY i.updated_at DESC LIMIT 20", "i", $ctx["user_id"]);
                // Date in the key: a moved schedule notifies again.
                foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], $r["branch_code"], $calKp . "ONSITE_SCHEDULE", "ASSIGNED", ($calNk === "audit" ? "New On-site audit schedule" : "New On-site schedule"), $r["branch_code"] . " on " . date("D, M j", strtotime($r["inventory_date"])) . ($r["inventory_end_date"] && $r["inventory_end_date"] !== $r["inventory_date"] ? " to " . date("M j", strtotime($r["inventory_end_date"])) : "") . ".", $calRo . "?view=mine&assignment=" . intval($r["id"]), "Open Assignment", 83, $r["updated_at"], false, $r["inventory_date"] . "|" . $r["inventory_end_date"]);
            }
            /* Schedule changes by the TC (edit, remove, replace, Rest Day move), any date, from the schedule history. Staff are matched by directory name. */
            if (ordesk_live_table_exists($conn, $calT['schedule_history']) && ordesk_live_table_exists($conn, $calDr)) {
                $rows = ordesk_live_rows($conn, "SELECT h.id,h.event,h.date_old,h.date_new,h.employee_old,h.employee_new,h.place_old,h.place_new,h.reason_remarks,h.created_at,d.full_name FROM {$calT['schedule_history']} h JOIN {$calDr} d ON (d.full_name=h.employee_old OR d.full_name=h.employee_new) JOIN {$calLk} l ON l.employee_id=d.id WHERE l.user_id=? AND h.source_kind IN ('NATIVE','IMPORTED') AND h.event IN ('EDIT','CANCEL') AND COALESCE(h.effective_user_id,0)<>? AND h.created_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY h.id DESC LIMIT 20", "ii", $ctx["user_id"], $ctx["user_id"]);
                $md = function ($d) { return $d ? date("M j", strtotime($d)) : ""; };
                foreach ($rows as $r) {
                    $old = $md($r["date_old"]); $new = $md($r["date_new"]);
                    $place = trim(preg_replace('/^Replaced by branch inventory:?\s*/', '', (string)$r["place_new"]));
                    if (preg_match('/^RD (moved|removed) (\d{4}-\d{2}-\d{2})(?: -> (\d{4}-\d{2}-\d{2}))?/', (string)$r["reason_remarks"], $m)) {
                        $msg = "Your Rest Day on " . $md($m[2]) . (isset($m[3]) ? " was moved to " . $md($m[3]) . "." : " was cancelled.") . ($place !== "" ? " You're assigned to " . $place . " on " . $md($m[2]) . "." : "");
                    } elseif ($r["event"] === "CANCEL") {
                        $msg = "Your schedule on " . $old . " (" . $r["place_old"] . ") was removed.";
                    } elseif ($r["employee_old"] !== $r["employee_new"]) {
                        $msg = $r["full_name"] === $r["employee_new"] ? "You were assigned to " . $r["place_new"] . " on " . $new . "." : "Your schedule on " . $old . " was reassigned to " . $r["employee_new"] . ".";
                    } elseif ($r["date_old"] !== $r["date_new"]) {
                        $msg = "Your schedule (" . $r["place_new"] . ") moved from " . $old . " to " . $new . ".";
                    } else {
                        $msg = "Your schedule on " . $old . " changed from " . $r["place_old"] . " to " . ($place !== "" ? $place : $r["place_new"]) . ".";
                    }
                    ordesk_live_add($items, $calMo, $r["id"], $old, $calKp . "SCHEDULE_CHANGE", "CHANGED", "Your schedule changed", $msg, $calRo . "?view=mine", "View Schedule", 84, $r["created_at"], false);
                }
            }
            /* V2.1081: output bell (MIS). TC/manager see submitted outputs; staff see a reopened one. No table, no bell. */
            $calOut = str_replace('daily_reports', 'outputs', $calT['daily_reports']);
            if (ordesk_live_table_exists($conn, $calOut)) {
                if (function_exists("ordesk_raw_role") && function_exists("ordesk_current_department") && ((in_array(ordesk_current_department(), $calAp["departments"] ?? [$calAp["department"]], true) && ordesk_raw_role() === "TC") || (function_exists("ordesk_parent_manager_covers") && ordesk_parent_manager_covers([$calAp["department"]])))) {
                    $rows = ordesk_live_rows($conn, "SELECT id,employee_name,activity_date,status,submitted_at FROM {$calOut} WHERE effective_user_id<>? AND reopened_at IS NULL AND submitted_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY submitted_at DESC LIMIT 20", "i", $ctx["user_id"]);
                    foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], date("M j, Y", strtotime($r["activity_date"])), $calKp . "OUTPUT", $r["status"], "Output submitted", $r["employee_name"] . " submitted an output (" . ($r["status"] === "DONE" ? "Done" : "Pending") . ") for " . date("D, M j", strtotime($r["activity_date"])) . ".", $calRo . "?view=dashboard", "View Calendar", 81, $r["submitted_at"], false);
                }
                $rows = ordesk_live_rows($conn, "SELECT r.id,r.activity_date,r.reopened_at FROM {$calOut} r JOIN {$calLk} l ON l.employee_id=r.employee_id WHERE l.user_id=? AND r.reopened_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY r.reopened_at DESC LIMIT 20", "i", $ctx["user_id"]);
                foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], date("M j, Y", strtotime($r["activity_date"])), $calKp . "OUTPUT_REOPENED", "REOPENED", "Output reopened", "Your output for " . date("D, M j", strtotime($r["activity_date"])) . " was reopened. You can edit it again.", $calRo . "?view=mine", "Open Schedule", 82, $r["reopened_at"], false);
            }
            /* V2.840: daily report bell. TC sees new reports; staff see a reopened report. Reopen needs the V2.840 column. */
            if (ordesk_live_table_exists($conn, $calT['daily_reports'])) {
                $hasReopen = ordesk_live_column_exists($conn, $calT['daily_reports'], "reopened_at");
                if (function_exists("ordesk_raw_role") && function_exists("ordesk_current_department") && ((in_array(ordesk_current_department(), $calAp["departments"] ?? [$calAp["department"]], true) && ordesk_raw_role() === "TC") || (function_exists("ordesk_parent_manager_covers") && ordesk_parent_manager_covers([$calAp["department"]])))) {
                    $rows = ordesk_live_rows($conn, "SELECT id,employee_name,activity_date,created_at FROM {$calT['daily_reports']} WHERE " . ($hasReopen ? "reopened_at IS NULL AND " : "") . "created_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY created_at DESC LIMIT 20");
                    foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], date("M j, Y", strtotime($r["activity_date"])), $calKp . "DAILY_REPORT", "SUBMITTED", "Daily report submitted", $r["employee_name"] . " submitted a report for " . date("D, M j", strtotime($r["activity_date"])) . ".", $calRo . "?workspace=schedule", $calFp["label"] . " Overview", 81, $r["created_at"], false);
                }
                if ($hasReopen) {
                    $rows = ordesk_live_rows($conn, "SELECT r.id,r.activity_date,r.reopened_at FROM {$calT['daily_reports']} r JOIN {$calLk} l ON l.employee_id=r.employee_id WHERE l.user_id=? AND r.reopened_at>=DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY r.reopened_at DESC LIMIT 20", "i", $ctx["user_id"]);
                    foreach ($rows as $r) ordesk_live_add($items, $calMo, $r["id"], date("M j, Y", strtotime($r["activity_date"])), $calKp . "DAILY_REPORT_REOPENED", "REOPENED", "Daily report reopened", "Your Team Coordinator reopened your report for " . date("D, M j", strtotime($r["activity_date"])) . ". You can submit a new one.", $calRo . "?view=mine", "Open Schedule", 82, $r["reopened_at"], false);
                }
            }
        }
        }


        /* SYSTEM SUPPORT — PATCH 355 restored */
        $supportReadAliases = [];
        if (ordesk_live_table_exists($conn, "system_support_notification_events") && ordesk_live_table_exists($conn, "system_support_requests")) {
            $supportRows = [];
            if ($isSupportOperator) {
                $supportRows = ordesk_live_rows($conn, "SELECT e.id event_id,e.request_id,e.event_type,e.title,e.message,e.actionable,e.created_at,r.ticket_no,r.status,r.assigned_to_user_id,r.requester_user_id,NOT EXISTS(SELECT 1 FROM system_support_notification_events later WHERE later.request_id=e.request_id AND later.id>e.id AND later.event_type IN ('USER_REPLY','USER_REOPENED','SUPPORT_REPLY','STATUS_CHANGED','USER_CONFIRMED','SUPPORT_ASSIGNED')) current_event FROM system_support_notification_events e INNER JOIN system_support_requests r ON r.id=e.request_id WHERE (e.target_admin=1 OR e.target_user_id=?) AND e.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY e.created_at DESC,e.id DESC LIMIT 100", "i", intval($ctx["user_id"]));
            } else {
                $supportRows = ordesk_live_rows($conn, "SELECT e.id event_id,e.request_id,e.event_type,e.title,e.message,e.actionable,e.created_at,r.ticket_no,r.status,r.assigned_to_user_id,r.requester_user_id,NOT EXISTS(SELECT 1 FROM system_support_notification_events later WHERE later.request_id=e.request_id AND later.id>e.id AND later.event_type IN ('USER_REPLY','USER_REOPENED','SUPPORT_REPLY','STATUS_CHANGED','USER_CONFIRMED','SUPPORT_ASSIGNED')) current_event FROM system_support_notification_events e INNER JOIN system_support_requests r ON r.id=e.request_id WHERE e.target_user_id=? AND e.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY e.created_at DESC,e.id DESC LIMIT 100", "i", intval($ctx["user_id"]));
            }
            foreach ($supportRows as $r) {
                $actionNeeded = !empty($r["current_event"]) && !empty($r["actionable"]) && (
                    ($isSupportOperator && in_array($r["status"],["NEEDS_REVIEW","PLANNED","IN_PROGRESS","DEFERRED"],true) && (!intval($r["assigned_to_user_id"]) || intval($r["assigned_to_user_id"])===intval($ctx["user_id"])) && in_array($r["event_type"],["REQUEST_CREATED","USER_REPLY","USER_REOPENED","SUPPORT_ASSIGNED"],true)) ||
                    (intval($r["requester_user_id"])===intval($ctx["user_id"]) && in_array($r["status"],["WAITING_FOR_USER","RESOLVED"],true) && in_array($r["event_type"],["STATUS_CHANGED","SUPPORT_REPLY"],true))
                );
                $stable=ordesk_live_event_key("SYSTEM_SUPPORT",intval($r["request_id"]),(string)$r["event_type"],"","event:".intval($r["event_id"]));
                foreach(["NEEDS_REVIEW","PLANNED","IN_PROGRESS","WAITING_FOR_USER","DEFERRED","RESOLVED","CLOSED","REJECTED"] as $legacyStatus) {
                    $old="SYSTEM_SUPPORT:".sha1(implode("|",["SYSTEM_SUPPORT",(string)$r["request_id"],(string)$r["event_type"],$legacyStatus,"event:".intval($r["event_id"])]));
                    $supportReadAliases[$old]=$stable;
                }
                ordesk_live_add(
                    $items,
                    "SYSTEM_SUPPORT",
                    intval($r["request_id"]),
                    /* V2.810: department schedule notices carry public text only and open the calendar; members cannot open the ticket. */
                    $r["event_type"] === "DEPARTMENT_SCHEDULED" ? "Support Calendar" : (string)$r["ticket_no"],
                    (string)$r["event_type"],
                    $r["event_type"] === "DEPARTMENT_SCHEDULED" ? "" : (string)$r["status"],
                    (string)$r["title"],
                    (string)$r["message"],
                    $r["event_type"] === "DEPARTMENT_SCHEDULED" ? "support_calendar.php" : "system_support.php?mode=detail&request_id=" . intval($r["request_id"]),
                    $r["event_type"] === "DEPARTMENT_SCHEDULED" ? "Open Calendar" : "Open Request",
                    $actionNeeded ? 95 : 58,
                    (string)$r["created_at"],
                    $actionNeeded,
                    "event:" . intval($r["event_id"])
                );
            }
        }

        try { require_once __DIR__ . "/adt_notifications.php"; $items += adt_live_notifications($conn, $ctx); } catch (Throwable $e) { error_log("ADMIN_TICKETS bell: " . $e->getMessage()); } // V2.1013, isolated and fail-safe

        // Permit Files expiry reminders (intern V2.745) use the existing per-user read state and bell.
        // A Permit Files failure (tables not imported yet, bad seed JSON) must not break the whole bell.
        try {
            require_once __DIR__ . "/document_expiry.php";
            ordesk_add_permit_expiry_notifications($conn, $items);
        } catch (Throwable $e) {
            error_log("PERMIT reminders: " . $e->getMessage());
        }

        /* Apply per-user read state. */
        $userId = intval($ctx["user_id"]);
        if ($userId > 0 && ordesk_live_ensure_read_table($conn) && count($items) > 0) {
            $keys = array_values(array_unique(array_merge(array_keys($items),array_keys($supportReadAliases))));
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            $types = 'i' . str_repeat('s', count($keys));
            $params = array_merge([$userId], $keys);
            $readRows = ordesk_live_rows($conn, "SELECT event_key FROM ordesk_notification_reads WHERE user_id=? AND event_key IN ($placeholders)", $types, ...$params);
            foreach ($readRows as $readRow) {
                $key = (string)($readRow["event_key"] ?? "");
                if (isset($items[$key])) $items[$key]["is_read"] = true;
                if (isset($supportReadAliases[$key],$items[$supportReadAliases[$key]])) $items[$supportReadAliases[$key]]["is_read"] = true;
            }
        }

        $list = array_values($items);
        usort($list, function ($a, $b) {
            if (($a["module"] ?? "") === "PERMIT_FILES" && ($b["module"] ?? "") === "PERMIT_FILES") return strcmp($a["expiry_date"] ?? "", $b["expiry_date"] ?? "");
            $p = intval($b["priority"] ?? 0) <=> intval($a["priority"] ?? 0);
            if ($p !== 0) return $p;
            return strtotime((string)($b["updated_at"] ?? "")) <=> strtotime((string)($a["updated_at"] ?? ""));
        });
        // Permit reminders and Charges (Billing flow) items are never cut by the list limit; other items keep the limit.
        if ($limit > 0) { $otherCount = 0; $list = array_values(array_filter($list, function ($item) use (&$otherCount, $limit) { return in_array(($item["module"] ?? ""), ["PERMIT_FILES", "CHARGES"], true) || $otherCount++ < $limit; })); }

        $moduleCounts = [];
        $actionableCount = 0;
        $unreadCount = 0;
        $lgtSeen = [];
        $logSeen = [];
        foreach ($list as $item) {
            if (!empty($item["actionable"])) {
                $actionableCount++;
                $module = (string)$item["module"];
                // LGT sidebar badge counts UNREAD items (cleared on open), below; other modules count actionable.
                if ($module !== "CEO_APPROVALS" && $module !== "LOG_APPROVALS") $moduleCounts[$module] = intval($moduleCounts[$module] ?? 0) + 1;
            }
            if (empty($item["is_read"])) {
                $unreadCount++;
                if (($item["module"] ?? "") === "CEO_APPROVALS" && empty($lgtSeen[$item["record_id"]])) { $lgtSeen[$item["record_id"]] = 1; $moduleCounts["CEO_APPROVALS"] = intval($moduleCounts["CEO_APPROVALS"] ?? 0) + 1; } // one badge count per request
                if (($item["module"] ?? "") === "LOG_APPROVALS" && empty($logSeen[$item["record_id"]])) { $logSeen[$item["record_id"]] = 1; $moduleCounts["LOG_APPROVALS"] = intval($moduleCounts["LOG_APPROVALS"] ?? 0) + 1; }
                // Sidebar badge for Audit Calendar until the notification is opened.
                // V2.854: keyed by destination; TC report notices open Audit Overview, own notices open My Audit Schedule.
                $calUrl = (string)$item["url"];
                foreach (["audit_calendar.php" => "AUDIT_CALENDAR", "mis_calendar.php" => "MIS_CALENDAR", "admin_calendar.php" => "ADMIN_CALENDAR"] as $calRoute => $calPrefix) {
                    if (strpos($calUrl, $calRoute) !== 0) continue;
                    $calKey = strpos($calUrl, "workspace=schedule") !== false ? $calPrefix . "_REVIEW" : $calPrefix;
                    $moduleCounts[$calKey] = intval($moduleCounts[$calKey] ?? 0) + 1;
                }
            }
        }

        $moduleRevisions = ordesk_live_module_revisions($conn, $revisionModules);
        $hashParts = [
            "feedback_unavailable" => $feedbackUnavailable,
            "items" => array_map(function ($item) {
                // My Calendar titles count down ("in 1 hour"), so an open tab must see them change.
                return array_merge([$item["event_key"], $item["is_read"], $item["updated_at"]], $item["module"] === "MY_CALENDAR" ? [$item["title"]] : []);
            }, $list),
            "module_revisions" => $moduleRevisions,
        ];

        return [
            "feedback_unavailable" => $feedbackUnavailable,
            "items" => $list,
            "actionable_count" => $actionableCount,
            "unread_count" => $unreadCount,
            "module_counts" => $moduleCounts,
            "module_revisions" => $moduleRevisions,
            "hash" => sha1(json_encode($hashParts)),
            "generated_at" => date("c"),
        ];
    }
}

/* V2.1028: bell snapshot for the current session user (same guard + collector + access filter as live_notifications.php); null on failure. */
if (!function_exists("ordesk_live_user_snapshot")) {
    function ordesk_live_user_snapshot($conn) {
        try {
            if (!(function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access())
                && function_exists("ordesk_is_stock_report_viewer") && ordesk_is_stock_report_viewer()) {
                return ["items" => [], "actionable_count" => 0, "unread_count" => 0, "module_counts" => [], "module_revisions" => [], "hash" => sha1("stock-viewer-empty"), "generated_at" => date("c")];
            }
            $snapshot = ordesk_collect_live_notifications($conn, 120, []);
            return function_exists("ordesk_filter_notification_snapshot_for_access")
                ? ordesk_filter_notification_snapshot_for_access($snapshot)
                : $snapshot;
        } catch (Throwable $e) {
            error_log("ORDESK live user snapshot failed: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists("ordesk_live_mark_read")) {
    function ordesk_live_mark_read($conn, $userId, $eventKeys) {
        $userId = intval($userId);
        if ($userId <= 0 || !ordesk_live_ensure_read_table($conn)) return 0;
        $eventKeys = array_values(array_unique(array_filter(array_map('strval', (array)$eventKeys), function ($key) {
            return preg_match('/^[A-Z0-9_]+:[a-f0-9]{40}$/', $key);
        })));
        if (!$eventKeys) return 0;
        $stmt = mysqli_prepare($conn, "INSERT INTO ordesk_notification_reads (user_id,event_key,read_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE read_at=NOW()");
        if (!$stmt) return 0;
        $count = 0;
        foreach ($eventKeys as $key) {
            mysqli_stmt_bind_param($stmt, "is", $userId, $key);
            if (mysqli_stmt_execute($stmt)) $count++;
        }
        return $count;
    }
}
