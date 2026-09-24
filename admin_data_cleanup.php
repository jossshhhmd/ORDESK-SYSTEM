<?php
/* PATCH 285: Data Cleanup summary-card SVG icon polish; cleanup logic unchanged. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/admin_control.php";
require_once __DIR__ . "/helpers/admin_user_control.php";

ordesk_require_admin();
require_csrf_for_post();

function adminCleanupFilterModules() {
    return [
        "" => "All Modules",
        "JOBS" => "Jobs & Quotations",
        "SUPPLY" => "Supply Requests",
        "POUCH" => "Pouch Delivery",
        "BILLING_GROUP" => "Billing / Sales Payment Approval",
        "BILLING" => "Billing Tickets",
        "CARD" => "Sales Payment Approval Records",
        "DISPLAY" => "Display Assets",
        "AUDIT" => "Audit Charges",
        "HR" => "HR Tickets",
        "CREATIVE" => "Creative Requests",
    ];
}

function adminCleanupRecordModules() {
    return [
        "JOB" => "Jobs Ticketing",
        "BACKJOB" => "BackJobs",
        "QUOTATION" => "Quotation",
        "SUPPLY" => "Supply Request",
        "POUCH" => "Pouch Delivery",
        "BILLING" => "Billing Ticket",
        "CARD" => "Sales Payment Approval Record",
        "DISPLAY" => "Display Asset",
        "AUDIT" => "Audit Charge",
        "HR" => "HR Ticket",
        "CREATIVE" => "Creative Request",
    ];
}

function adminCleanupModuleLabel($module) {
    $map = adminCleanupRecordModules();
    return $map[strtoupper((string)$module)] ?? "Record";
}

function adminCleanupIsJobModule($module) {
    return in_array(strtoupper((string)$module), ["JOB", "BACKJOB", "QUOTATION"], true);
}

function adminCleanupJobTypeWhere($module) {
    $module = strtoupper((string)$module);
    if ($module === "BACKJOB") return "COALESCE(ticket_type,'JOB')='BACKJOB'";
    if ($module === "QUOTATION") return "COALESCE(ticket_type,'JOB')='QUOTATION'";
    return "COALESCE(ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION')";
}

function adminCleanupFriendlyStatus($status) {
    $s = strtoupper(trim((string)$status));
    $labels = [
        "FOR_GOLDSMITH" => "For Goldsmith Processing",
        "FOR_GOLDSMITH_PROCESSING" => "For Goldsmith Processing",
        "GOLDSMITH_PROCESS" => "Goldsmith Processing",
        "FOR_BILLING" => "For Billing Review",
        "FOR_BILLING_VERIFICATION" => "For Billing Verification",
        "FOR_BILLING_CHECK" => "For Billing Review",
        "PENDING_ADL_APPROVAL" => "Pending ADL Decision",
        "ADL_APPROVED" => "Approved by ADL",
        "ADL_PARTIALLY_APPROVED" => "Partially Approved by ADL",
        "ADL_REJECTED" => "Declined by ADL",
        "RETURNED_FOR_REVISION" => "Returned for Revision",
        "READY_FOR_RELEASE" => "Ready for Release",
        "PARTIALLY_RELEASED" => "Partially Released",
        "FOR_RECEIVE" => "For Receive",
        "SENT_TO_SM" => "Sent to SM",
        "FOR_PMMD_PICKUP" => "For PMMD Pickup",
        "HANDED_OVER" => "Handed Over",
        "IN_TRANSIT" => "In Transit",
        "IN_STORAGE" => "In Storage",
        "FOR_RETURN" => "For Return",
        "QTN_DRAFT" => "Draft",
        "QTN_SENT_TO_SM" => "Quotation Review",
        "QTN_APPROVED" => "Quotation Approved",
        "QTN_DECLINED" => "Quotation Declined",
        "QTN_CONVERTED" => "Converted to Job",
        "MARKETING_REVIEW" => "Marketing Review",
        "WITH_CREATIVES" => "With Creatives",
        "FOR_MARKETING_APPROVAL" => "For Marketing Approval",
        "REVISION_TO_CREATIVES" => "Revision to Creatives",
        "FOR_BRANCH_RECEIVE" => "For Branch Receive",
        "TEST_EXCLUDED" => "Excluded Test Data",
    ];
    if (isset($labels[$s])) return $labels[$s];
    if ($s === "") return "-";
    return ucwords(strtolower(str_replace("_", " ", $s)));
}


function adminCleanupSummaryIcon($name) {
    $icons = [
        "jobs" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 3.75h7.5L18.25 7.5V20.25H7z"/><path d="M14.5 3.75V7.5h3.75M9.75 11h5.75M9.75 14.5h5.75M9.75 18h3.5"/></svg>',
        "supply" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m4.5 8.25 7.5-4 7.5 4-7.5 4z"/><path d="M4.5 8.25v7.5l7.5 4 7.5-4v-7.5M12 12.25v7.5"/></svg>',
        "pouch" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.75 7.25h10.5v9.5H3.75zM14.25 10h3.25l2.75 3v3.75h-6z"/><circle cx="7.25" cy="18.25" r="1.5"/><circle cx="17.75" cy="18.25" r="1.5"/><path d="M6.5 10.25h5"/></svg>',
        "billing" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.75" y="5.25" width="16.5" height="13.5" rx="2"/><path d="M3.75 9.25h16.5M7 14h4.25M7 16.5h2.25"/></svg>',
        "audit" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.5 19 6v5.25c0 4.2-2.65 7.55-7 9.25-4.35-1.7-7-5.05-7-9.25V6z"/><path d="m8.75 11.75 2.15 2.15 4.4-4.55"/></svg>',
        "history" => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4.5 6.75V3.5M4.5 3.5H7.75"/><path d="M5 7.1A8 8 0 1 1 4.25 14"/><path d="M12 7.75v4.5l3 1.75"/></svg>',
    ];
    return $icons[$name] ?? $icons["jobs"];
}

function adminCleanupEnsureTables($conn) {
    if (!$conn) return false;
    $sqls = [
        "CREATE TABLE IF NOT EXISTS admin_deleted_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            module_key VARCHAR(40) NOT NULL,
            module_label VARCHAR(120) NOT NULL,
            record_id INT NOT NULL,
            record_code VARCHAR(160) NOT NULL,
            record_snapshot LONGTEXT NULL,
            delete_reason TEXT NULL,
            deleted_by_user_id INT NULL,
            deleted_by_name VARCHAR(160) NULL,
            deleted_by_email VARCHAR(180) NULL,
            deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_deleted_module (module_key),
            INDEX idx_deleted_record (record_code),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS admin_cleanup_record_flags (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            module_key VARCHAR(40) NOT NULL,
            record_id INT NOT NULL,
            record_code VARCHAR(160) NOT NULL,
            is_test TINYINT(1) NOT NULL DEFAULT 1,
            note VARCHAR(255) NULL,
            marked_by_user_id INT NULL,
            marked_by_name VARCHAR(160) NULL,
            marked_by_email VARCHAR(180) NULL,
            marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_cleanup_flag_record (module_key, record_id),
            INDEX idx_cleanup_flag_test (is_test, marked_at),
            INDEX idx_cleanup_flag_code (record_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($sqls as $sql) {
        if (!mysqli_query($conn, $sql)) return false;
    }
    return true;
}

function adminCleanupSelectExpr($conn, $table, $column, $alias, $fallback = "") {
    return adminControlFieldExpr($conn, $table, $column, $alias, $fallback);
}

function adminCleanupLikeWhere($conn, $table, $columns, $safeLike) {
    $parts = [];
    foreach ((array)$columns as $column) {
        if ($column === "id" || adminControlColumnExists($conn, $table, $column)) {
            $safeColumn = "`" . str_replace("`", "``", $column) . "`";
            $parts[] = "$safeColumn LIKE '$safeLike'";
        }
    }
    return $parts ? "(" . implode(" OR ", $parts) . ")" : "1=0";
}

function adminCleanupNormalizeRow($module, $row, $code, $status, $owner, $title, $updatedAt, $createdAt = "", $createdBy = 0, $createdByEmail = "") {
    return [
        "module" => strtoupper((string)$module),
        "module_label" => adminCleanupModuleLabel($module),
        "id" => intval($row["id"] ?? 0),
        "code" => trim((string)$code),
        "status" => trim((string)$status),
        "owner" => trim((string)$owner) !== "" ? trim((string)$owner) : "-",
        "title" => trim((string)$title) !== "" ? trim((string)$title) : "-",
        "updated_at" => (string)$updatedAt,
        "created_at" => (string)$createdAt,
        "created_by" => intval($createdBy),
        "created_by_email" => (string)$createdByEmail,
        "raw" => $row,
    ];
}

function adminCleanupSearchRows($conn, $moduleFilter, $search) {
    $rows = [];
    $search = trim((string)$search);
    $hasSearch = strlen($search) >= 2;
    $safeLike = "%" . mysqli_real_escape_string($conn, $search) . "%";
    $limit = $hasSearch ? 150 : 90;
    $moduleFilter = strtoupper(trim((string)$moduleFilter));

    $wantJobs = ($moduleFilter === "" || $moduleFilter === "JOBS");
    if ($wantJobs && adminControlTableExists($conn, "job_tickets")) {
        foreach (["JOB", "BACKJOB", "QUOTATION"] as $jobModule) {
            $whereType = adminCleanupJobTypeWhere($jobModule);
            $select = [
                "id",
                adminCleanupSelectExpr($conn, "job_tickets", "job_no", "code"),
                adminCleanupSelectExpr($conn, "job_tickets", "status", "status", "UNKNOWN"),
                adminCleanupSelectExpr($conn, "job_tickets", "request_branch", "owner", "-"),
                adminCleanupSelectExpr($conn, "job_tickets", "customer_name", "title", ""),
                adminCleanupSelectExpr($conn, "job_tickets", "created_by", "created_by", "0"),
                adminCleanupSelectExpr($conn, "job_tickets", "created_by_email", "created_by_email", ""),
                adminCleanupSelectExpr($conn, "job_tickets", "created_at", "created_at", ""),
                adminCleanupSelectExpr($conn, "job_tickets", "updated_at", "updated_at", "")
            ];
            $searchWhere = $hasSearch ? adminCleanupLikeWhere($conn, "job_tickets", ["job_no","request_branch","customer_name","contact_no","item_category","status","payment_status","billing_status","source_quotation_no","converted_job_no"], $safeLike) : "1=1";
            $order = adminControlColumnExists($conn, "job_tickets", "updated_at") ? "updated_at" : "id";
            $sql = "SELECT " . implode(",", $select) . " FROM job_tickets WHERE $whereType AND $searchWhere ORDER BY `$order` DESC,id DESC LIMIT $limit";
            foreach (adminControlRows($conn, $sql) as $r) {
                $rows[] = adminCleanupNormalizeRow($jobModule, $r, $r["code"] ?? "", $r["status"] ?? "", $r["owner"] ?? "-", $r["title"] ?? "-", $r["updated_at"] ?? "", $r["created_at"] ?? "", $r["created_by"] ?? 0, $r["created_by_email"] ?? "");
            }
        }
    }

    $defs = [
        "SUPPLY" => ["table"=>"office_supply_requests","code"=>"request_no","status"=>"status","owner"=>"branch","title"=>"purpose","created_by"=>"requested_by","created_email"=>"requested_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["request_no","branch","purpose","status","requested_by_email","admin_processed_email","adl_action_email"]],
        "POUCH" => ["table"=>"pouches","code"=>"pouch_code","status"=>"status","owner"=>"current_branch","title"=>"notes","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["pouch_code","status","current_branch","source_branch","target_branch","notes","courier_type","courier_name"]],
        "BILLING" => ["table"=>"billing_tickets","code"=>"ticket_no","status"=>"status","owner"=>"sender_branch","title"=>"remarks","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["ticket_no","sender_branch","receiver","status","remarks","created_by_email"]],
        "CARD" => ["table"=>"billing_card_tickets","code"=>"ticket_no","status"=>"status","owner"=>"request_branch","title"=>"customer_name","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["ticket_no","request_branch","customer_name","branch_section","service_department","status","item_code","created_by_email"]],
        "DISPLAY" => ["table"=>"display_assets","code"=>"display_code","status"=>"status","owner"=>"current_location","title"=>"asset_type","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["display_code","asset_type","status","current_location","assigned_branch","sc_tag"]],
        "AUDIT" => ["table"=>"audit_charge_monitoring","code"=>"record_no","status"=>"status","owner"=>"branch_section","title"=>"employee_name","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["record_no","category","branch_section","company","control_no","employee_code","employee_name","particular","status","remarks"]],
        "HR" => ["table"=>"hr_tickets","code"=>"ticket_no","status"=>"status","owner"=>"request_branch","title"=>"title","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["ticket_no","category","request_type","title","details","request_branch","requested_by_name","employee_name","status"]],
        "CREATIVE" => ["table"=>"creative_requests","code"=>"request_no","status"=>"status","owner"=>"request_branch","title"=>"request_type","created_by"=>"created_by","created_email"=>"created_by_email","created_at"=>"created_at","updated_at"=>"updated_at","search"=>["request_no","request_branch","request_type","material_type","campaign","description","status","created_by_email"]],
    ];

    foreach ($defs as $key => $def) {
        if ($moduleFilter !== "" && $moduleFilter !== $key && !($moduleFilter === "BILLING_GROUP" && in_array($key, ["BILLING","CARD"], true))) continue;
        if (!adminControlTableExists($conn, $def["table"])) continue;
        $table = $def["table"];
        $select = [
            "id",
            adminCleanupSelectExpr($conn, $table, $def["code"], "code"),
            adminCleanupSelectExpr($conn, $table, $def["status"], "status", "UNKNOWN"),
            adminCleanupSelectExpr($conn, $table, $def["owner"], "owner", "-"),
            adminCleanupSelectExpr($conn, $table, $def["title"], "title", ""),
            adminCleanupSelectExpr($conn, $table, $def["created_by"], "created_by", "0"),
            adminCleanupSelectExpr($conn, $table, $def["created_email"], "created_by_email", ""),
            adminCleanupSelectExpr($conn, $table, $def["created_at"], "created_at", ""),
            adminCleanupSelectExpr($conn, $table, $def["updated_at"], "updated_at", "")
        ];
        $searchWhere = $hasSearch ? adminCleanupLikeWhere($conn, $table, $def["search"], $safeLike) : "1=1";
        if ($key === "SUPPLY") $searchWhere = "($searchWhere) AND UPPER(COALESCE(status,''))<>'TEST_EXCLUDED'";
        $order = adminControlColumnExists($conn, $table, $def["updated_at"]) ? $def["updated_at"] : "id";
        $sql = "SELECT " . implode(",", $select) . " FROM `$table` WHERE $searchWhere ORDER BY `" . str_replace("`","``",$order) . "` DESC,id DESC LIMIT $limit";
        foreach (adminControlRows($conn, $sql) as $r) {
            $owner = $r["owner"] ?? "-";
            if ($key === "POUCH" && trim((string)$owner) === "" && adminControlColumnExists($conn, "pouches", "source_branch")) $owner = $r["source_branch"] ?? "-";
            $title = $r["title"] ?? "";
            if ($key === "AUDIT" && trim((string)$title) === "") $title = $r["code"] ?? "Audit charge";
            $rows[] = adminCleanupNormalizeRow($key, $r, $r["code"] ?? "", $r["status"] ?? "", $owner, $title, $r["updated_at"] ?? "", $r["created_at"] ?? "", $r["created_by"] ?? 0, $r["created_by_email"] ?? "");
        }
    }

    usort($rows, function($a, $b) {
        return strtotime((string)($b["updated_at"] ?? "")) <=> strtotime((string)($a["updated_at"] ?? ""));
    });
    return array_slice($rows, 0, 120);
}

function adminCleanupGetFlagMap($conn, $rows) {
    $map = [];
    if (!adminCleanupEnsureTables($conn) || !$rows) return $map;
    $clauses = [];
    foreach ($rows as $row) {
        $m = mysqli_real_escape_string($conn, (string)$row["module"]);
        $id = intval($row["id"]);
        if ($id > 0) $clauses[] = "(module_key='$m' AND record_id=$id)";
    }
    if (!$clauses) return $map;
    $result = mysqli_query($conn, "SELECT module_key,record_id,is_test,note,marked_at FROM admin_cleanup_record_flags WHERE " . implode(" OR ", $clauses));
    if ($result) while ($r = mysqli_fetch_assoc($result)) $map[strtoupper($r["module_key"]) . ":" . intval($r["record_id"])] = $r;
    return $map;
}

function adminCleanupAdminAccessIntervals($conn, $rows) {
    $intervals = [];
    if (!adminControlTableExists($conn, "ordesk_admin_mode_audit")) return $intervals;
    $userIds = [];
    $times = [];
    foreach ($rows as $row) {
        $uid = intval($row["created_by"] ?? 0);
        if ($uid > 0) $userIds[$uid] = true;
        $ts = strtotime((string)($row["created_at"] ?? ""));
        if ($ts) $times[] = $ts;
    }
    if (!$userIds || !$times) return $intervals;
    $idList = implode(",", array_map("intval", array_keys($userIds)));
    $from = date("Y-m-d H:i:s", min($times) - 86400);
    $to = date("Y-m-d H:i:s", max($times) + 86400);
    $fromEsc = mysqli_real_escape_string($conn, $from);
    $toEsc = mysqli_real_escape_string($conn, $to);
    $events = adminControlRows($conn, "SELECT target_user_id,action,created_at FROM ordesk_admin_mode_audit WHERE target_user_id IN ($idList) AND created_at BETWEEN '$fromEsc' AND '$toEsc' AND action IN ('OPEN_WORKSPACE','RETURN_ADMIN') ORDER BY target_user_id,created_at,id");
    $open = [];
    foreach ($events as $event) {
        $uid = intval($event["target_user_id"] ?? 0);
        $ts = strtotime((string)($event["created_at"] ?? ""));
        if (!$uid || !$ts) continue;
        if ($event["action"] === "OPEN_WORKSPACE") {
            $open[$uid] = $ts;
        } elseif ($event["action"] === "RETURN_ADMIN" && isset($open[$uid])) {
            $intervals[$uid][] = [$open[$uid], $ts];
            unset($open[$uid]);
        }
    }
    foreach ($open as $uid => $start) $intervals[$uid][] = [$start, $start + 43200];
    return $intervals;
}

function adminCleanupRowWasAdminAccessCreated($row, $intervals) {
    $uid = intval($row["created_by"] ?? 0);
    $ts = strtotime((string)($row["created_at"] ?? ""));
    if (!$uid || !$ts || empty($intervals[$uid])) return false;
    foreach ($intervals[$uid] as $range) if ($ts >= $range[0] && $ts <= $range[1]) return true;
    return false;
}

function adminCleanupGetRecord($conn, $module, $id) {
    $module = strtoupper(trim((string)$module));
    $id = intval($id);
    if ($id <= 0 || !isset(adminCleanupRecordModules()[$module])) return null;

    if (adminCleanupIsJobModule($module) && adminControlTableExists($conn, "job_tickets")) {
        $whereType = adminCleanupJobTypeWhere($module);
        $stmt = mysqli_prepare($conn, "SELECT * FROM job_tickets WHERE id=? AND $whereType LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, "i", $id); mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt); $r = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
        if (!$r) return null;
        return adminCleanupNormalizeRow($module, $r, $r["job_no"] ?? "", $r["status"] ?? "", $r["request_branch"] ?? "-", $r["customer_name"] ?? ($r["item_category"] ?? "-"), $r["updated_at"] ?? ($r["created_at"] ?? ""), $r["created_at"] ?? "", $r["created_by"] ?? 0, $r["created_by_email"] ?? "");
    }

    $defs = [
        "SUPPLY" => ["table"=>"office_supply_requests","code"=>"request_no","status"=>"status","owner"=>"branch","title"=>"purpose","created_by"=>"requested_by","created_email"=>"requested_by_email"],
        "POUCH" => ["table"=>"pouches","code"=>"pouch_code","status"=>"status","owner"=>"current_branch","title"=>"notes","created_by"=>"created_by","created_email"=>"created_by_email"],
        "BILLING" => ["table"=>"billing_tickets","code"=>"ticket_no","status"=>"status","owner"=>"sender_branch","title"=>"remarks","created_by"=>"created_by","created_email"=>"created_by_email"],
        "CARD" => ["table"=>"billing_card_tickets","code"=>"ticket_no","status"=>"status","owner"=>"request_branch","title"=>"customer_name","created_by"=>"created_by","created_email"=>"created_by_email"],
        "DISPLAY" => ["table"=>"display_assets","code"=>"display_code","status"=>"status","owner"=>"current_location","title"=>"asset_type","created_by"=>"created_by","created_email"=>"created_by_email"],
        "AUDIT" => ["table"=>"audit_charge_monitoring","code"=>"record_no","status"=>"status","owner"=>"branch_section","title"=>"employee_name","created_by"=>"created_by","created_email"=>"created_by_email"],
        "HR" => ["table"=>"hr_tickets","code"=>"ticket_no","status"=>"status","owner"=>"request_branch","title"=>"title","created_by"=>"created_by","created_email"=>"created_by_email"],
        "CREATIVE" => ["table"=>"creative_requests","code"=>"request_no","status"=>"status","owner"=>"request_branch","title"=>"request_type","created_by"=>"created_by","created_email"=>"created_by_email"],
    ];
    if (!isset($defs[$module]) || !adminControlTableExists($conn, $defs[$module]["table"])) return null;
    $d = $defs[$module]; $table = $d["table"];
    $stmt = mysqli_prepare($conn, "SELECT * FROM `$table` WHERE id=? LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, "i", $id); mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt); $r = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
    if (!$r) return null;
    $owner = $r[$d["owner"]] ?? "-";
    if ($module === "POUCH" && trim((string)$owner) === "") $owner = $r["source_branch"] ?? "-";
    $title = $r[$d["title"]] ?? "-";
    if ($module === "AUDIT" && trim((string)$title) === "") $title = $r["particular"] ?? ($r["category"] ?? "Audit charge");
    return adminCleanupNormalizeRow($module, $r, $r[$d["code"]] ?? "", $r[$d["status"]] ?? "", $owner, $title, $r["updated_at"] ?? ($r["created_at"] ?? ""), $r["created_at"] ?? "", $r[$d["created_by"]] ?? 0, $r[$d["created_email"]] ?? "");
}

function adminCleanupCountPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql); if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); return 0; }
    $res = mysqli_stmt_get_result($stmt); $r = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
    return intval($r["total"] ?? 0);
}

function adminCleanupAttachmentPaths($record) {
    $r = $record["raw"] ?? [];
    $keys = ["attachment_path","request_attachment_path","dispatch_attachment_path","receive_proof_path","installation_proof_path"];
    $paths = [];
    foreach ($keys as $key) if (!empty($r[$key])) $paths[] = $r[$key];
    return array_values(array_unique($paths));
}

function adminCleanupImpact($conn, $record) {
    $m = strtoupper((string)($record["module"] ?? ""));
    $id = intval($record["id"] ?? 0);
    $code = (string)($record["code"] ?? "");
    $impact = ["related"=>0,"notifications"=>0,"attachments"=>count(adminCleanupAttachmentPaths($record)),"logs"=>0,"safe_delete"=>true,"protected_reason"=>"","notes"=>[]];

    if (adminCleanupIsJobModule($m)) {
        if (adminControlTableExists($conn,"job_payment_updates")) $impact["related"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM job_payment_updates WHERE job_id=? OR job_no=?","is",$id,$code);
        if (adminControlTableExists($conn,"job_ticket_logs")) $impact["logs"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM job_ticket_logs WHERE job_id=? OR job_no=?","is",$id,$code);
    } elseif ($m === "SUPPLY") {
        if (adminControlTableExists($conn,"office_supply_request_items")) {
            $impact["related"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM office_supply_request_items WHERE request_id=?","i",$id);
            $released = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM office_supply_request_items WHERE request_id=? AND (released_qty>0 OR received_qty>0)","i",$id);
            if ($released > 0) { $impact["safe_delete"] = false; $impact["protected_reason"] = "This request already has released or received stock. Use the Supply Stock Movement reversal process instead of deleting it."; }
        }
        if (adminControlTableExists($conn,"office_supply_movements")) {
            $movements = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM office_supply_movements WHERE request_id=?","i",$id);
            $impact["logs"] += $movements;
            if ($movements > 0) { $impact["safe_delete"] = false; $impact["protected_reason"] = "This request already affected inventory. Reverse the related stock movement first; hard delete is blocked."; }
        }
        if (adminControlTableExists($conn,"telegram_adl_messages")) $impact["notifications"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM telegram_adl_messages WHERE request_id=?","i",$id);
        if (adminControlTableExists($conn,"telegram_adl_item_reviews")) $impact["logs"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM telegram_adl_item_reviews WHERE request_id=?","i",$id);
        if (adminControlColumnExists($conn,"office_supply_requests","revision_of_request_id")) {
            $child = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM office_supply_requests WHERE revision_of_request_id=?","i",$id);
            if ($child > 0) { $impact["safe_delete"] = false; $impact["protected_reason"] = "A revised request is linked to this record. Remove the newer revision first so the request history stays intact."; }
        }
    } elseif ($m === "POUCH") {
        if (adminControlTableExists($conn,"pouch_items")) { $impact["related"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM pouch_items WHERE pouch_id=? OR pouch_code=?","is",$id,$code); if (adminControlColumnExists($conn,"pouch_items","attachment_path")) $impact["attachments"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM pouch_items WHERE (pouch_id=? OR pouch_code=?) AND attachment_path IS NOT NULL AND attachment_path<>''","is",$id,$code); }
        if (adminControlTableExists($conn,"pouch_receipts")) $impact["related"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM pouch_receipts WHERE pouch_id=? OR pouch_code=?","is",$id,$code);
    } elseif ($m === "BILLING") {
        if (adminControlTableExists($conn,"billing_ticket_items")) { $impact["related"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM billing_ticket_items WHERE ticket_id=?","i",$id); $impact["attachments"] += adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM billing_ticket_items WHERE ticket_id=? AND attachment_path IS NOT NULL AND attachment_path<>''","i",$id); }
        if (adminControlTableExists($conn,"billing_history_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM billing_history_logs WHERE ticket_id=? OR ticket_no=?","is",$id,$code);
    } elseif ($m === "CARD") {
        if (adminControlTableExists($conn,"billing_card_ticket_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM billing_card_ticket_logs WHERE ticket_id=? OR ticket_no=?","is",$id,$code);
    } elseif ($m === "DISPLAY") {
        if (adminControlTableExists($conn,"display_asset_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM display_asset_logs WHERE asset_id=? OR display_code=?","is",$id,$code);
        $r = $record["raw"] ?? [];
        if (strtoupper((string)($r["status"] ?? "")) !== "IN_STORAGE" || strtoupper((string)($r["current_location"] ?? "")) !== "SM") {
            $impact["safe_delete"] = false;
            $impact["protected_reason"] = "Only display assets still in SM storage can be removed. Receive/return the asset first so location history stays correct.";
        }
    } elseif ($m === "AUDIT") {
        if (adminControlTableExists($conn,"audit_charge_monitoring_settlements")) $impact["related"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM audit_charge_monitoring_settlements WHERE charge_id=?","i",$id);
        if (adminControlTableExists($conn,"audit_charge_monitoring_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM audit_charge_monitoring_logs WHERE charge_id=?","i",$id);
        if ($impact["related"] > 0 || strtoupper((string)($record["status"] ?? "")) !== "DRAFT") {
            $impact["safe_delete"] = false;
            $impact["protected_reason"] = "Posted/imported Audit charges are protected. Use the Audit correction or reversal workflow so financial history remains traceable.";
        }
    } elseif ($m === "HR") {
        if (adminControlTableExists($conn,"hr_ticket_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM hr_ticket_logs WHERE ticket_id=? OR ticket_no=?","is",$id,$code);
    } elseif ($m === "CREATIVE") {
        if (adminControlTableExists($conn,"creative_request_logs")) $impact["logs"] = adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM creative_request_logs WHERE request_id=? OR request_no=?","is",$id,$code);
    }
    return $impact;
}

function adminCleanupSafeUnlinkFiles($files) {
    $deleted = 0; $base = realpath(__DIR__); if (!$base) return 0;
    foreach (array_unique(array_filter((array)$files)) as $relativePath) {
        $relativePath = str_replace("\\", "/", trim((string)$relativePath));
        if ($relativePath === "" || strpos($relativePath,"..") !== false || !preg_match('/^(uploads|private_storage)\//', ltrim($relativePath,"/"))) continue;
        $candidate = $base . DIRECTORY_SEPARATOR . str_replace("/",DIRECTORY_SEPARATOR,ltrim($relativePath,"/"));
        $real = realpath($candidate);
        if ($real && strpos($real,$base . DIRECTORY_SEPARATOR) === 0 && is_file($real) && @unlink($real)) $deleted++;
    }
    return $deleted;
}

function adminCleanupLogDeletedRecord($conn, $record, $reason) {
    adminCleanupEnsureTables($conn);
    $module = (string)$record["module"]; $label = (string)$record["module_label"]; $id = intval($record["id"]); $code = substr((string)$record["code"],0,160);
    $snapshot = json_encode($record["raw"] ?? [], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $uid = intval($_SESSION["user_id"] ?? 0); $name = substr((string)($_SESSION["full_name"] ?? ""),0,160); $email = substr((string)($_SESSION["email"] ?? ""),0,180);
    $stmt = mysqli_prepare($conn,"INSERT INTO admin_deleted_records (module_key,module_label,record_id,record_code,record_snapshot,delete_reason,deleted_by_user_id,deleted_by_name,deleted_by_email) VALUES (?,?,?,?,?,?,?,?,?)");
    if (!$stmt) throw new Exception("Unable to save cleanup history.");
    mysqli_stmt_bind_param($stmt,"ssisssiss",$module,$label,$id,$code,$snapshot,$reason,$uid,$name,$email);
    if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception("Unable to save cleanup history."); }
    mysqli_stmt_close($stmt);
}

function adminCleanupLogActivity($conn, $record, $reason, $action = "REMOVE_RECORD") {
    if (!adminControlTableExists($conn,"activity_logs")) return;
    $uid = intval($_SESSION["user_id"] ?? 0); $email=(string)($_SESSION["email"]??""); $role=(string)($_SESSION["role"]??""); $branch=(string)($_SESSION["branch"]??"");
    $module="ADMIN_DATA_CLEANUP"; $ref=substr((string)$record["code"],0,100); $details="System Admin " . strtolower(str_replace("_"," ",$action)) . " " . $record["module_label"] . ". Reason: " . trim((string)$reason);
    $stmt=mysqli_prepare($conn,"INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
    if ($stmt) { mysqli_stmt_bind_param($stmt,"isssssss",$uid,$email,$role,$branch,$module,$action,$ref,$details); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
}

function adminCleanupCollectJobFiles($conn,$id,$row) {
    $files=[]; if (!empty($row["attachment_path"])) $files[]=$row["attachment_path"];
    if (adminControlTableExists($conn,"job_payment_updates") && adminControlColumnExists($conn,"job_payment_updates","proof_path")) {
        $stmt=mysqli_prepare($conn,"SELECT proof_path FROM job_payment_updates WHERE job_id=? AND proof_path IS NOT NULL AND proof_path<>''");
        if ($stmt) { mysqli_stmt_bind_param($stmt,"i",$id); mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt); if ($res) while($r=mysqli_fetch_assoc($res)) $files[]=$r["proof_path"]; mysqli_stmt_close($stmt); }
    }
    return $files;
}

function adminCleanupDeleteRecord($conn, $record, $impact) {
    if (empty($impact["safe_delete"])) throw new Exception($impact["protected_reason"] ?: "This record is protected from hard delete.");
    $m=$record["module"]; $id=intval($record["id"]); $code=(string)$record["code"]; $r=$record["raw"]??[]; $files=adminCleanupAttachmentPaths($record);

    if (adminCleanupIsJobModule($m)) {
        $files=array_merge($files,adminCleanupCollectJobFiles($conn,$id,$r));
        if ($m==="QUOTATION" && adminControlColumnExists($conn,"job_tickets","source_quotation_id")) mysqli_query($conn,"UPDATE job_tickets SET source_quotation_id=NULL,source_quotation_no=NULL WHERE source_quotation_id=".$id." OR source_quotation_no='".mysqli_real_escape_string($conn,$code)."'");
        if ($m==="JOB" && intval($r["source_quotation_id"]??0)>0 && adminControlColumnExists($conn,"job_tickets","converted_job_id")) { $qid=intval($r["source_quotation_id"]); mysqli_query($conn,"UPDATE job_tickets SET converted_job_id=NULL,converted_job_no=NULL,converted_at=NULL,status=CASE WHEN status='QTN_CONVERTED' THEN 'QTN_APPROVED' ELSE status END WHERE id=$qid"); }
        if (adminControlTableExists($conn,"job_payment_updates")) { $stmt=mysqli_prepare($conn,"DELETE FROM job_payment_updates WHERE job_id=? OR job_no=?"); if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        if (adminControlTableExists($conn,"job_ticket_logs")) { $stmt=mysqli_prepare($conn,"DELETE FROM job_ticket_logs WHERE job_id=? OR job_no=?"); if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        if (adminControlTableExists($conn,"activity_logs")) { $stmt=mysqli_prepare($conn,"DELETE FROM activity_logs WHERE reference_code=? AND module IN ('JOBS_TICKETING','JOB_TICKETING','BACKJOBS','JOBS')"); if($stmt){mysqli_stmt_bind_param($stmt,"s",$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        $stmt=mysqli_prepare($conn,"DELETE FROM job_tickets WHERE id=? LIMIT 1"); if(!$stmt)throw new Exception("Unable to remove Job record."); mysqli_stmt_bind_param($stmt,"i",$id); if(!mysqli_stmt_execute($stmt))throw new Exception("Unable to remove Job record."); mysqli_stmt_close($stmt);
    } elseif ($m==="SUPPLY") {
        if (adminControlTableExists($conn,"telegram_adl_item_reviews")) {
            $reviewIds=[]; $stmt=mysqli_prepare($conn,"SELECT id FROM telegram_adl_item_reviews WHERE request_id=?"); if($stmt){mysqli_stmt_bind_param($stmt,"i",$id);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);if($res)while($x=mysqli_fetch_assoc($res))$reviewIds[]=intval($x["id"]);mysqli_stmt_close($stmt);} if($reviewIds && adminControlTableExists($conn,"telegram_adl_item_review_items")) mysqli_query($conn,"DELETE FROM telegram_adl_item_review_items WHERE review_id IN (".implode(",",$reviewIds).")");
            $stmt=mysqli_prepare($conn,"DELETE FROM telegram_adl_item_reviews WHERE request_id=?"); if($stmt){mysqli_stmt_bind_param($stmt,"i",$id);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        foreach (["telegram_adl_pending_declines","telegram_adl_messages"] as $table) if(adminControlTableExists($conn,$table)){ $stmt=mysqli_prepare($conn,"DELETE FROM `$table` WHERE request_id=?"); if($stmt){mysqli_stmt_bind_param($stmt,"i",$id);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        if (adminControlTableExists($conn,"activity_logs")) { $stmt=mysqli_prepare($conn,"DELETE FROM activity_logs WHERE module='ADMIN_SUPPLIES' AND reference_code=?"); if($stmt){mysqli_stmt_bind_param($stmt,"s",$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        $stmt=mysqli_prepare($conn,"DELETE FROM office_supply_requests WHERE id=? LIMIT 1"); if(!$stmt)throw new Exception("Unable to remove Supply Request."); mysqli_stmt_bind_param($stmt,"i",$id); if(!mysqli_stmt_execute($stmt))throw new Exception("Unable to remove Supply Request."); mysqli_stmt_close($stmt);
    } elseif ($m==="POUCH") {
        if(adminControlTableExists($conn,"pouch_items")){ if(adminControlColumnExists($conn,"pouch_items","attachment_path")){ $stmt=mysqli_prepare($conn,"SELECT attachment_path FROM pouch_items WHERE (pouch_id=? OR pouch_code=?) AND attachment_path IS NOT NULL AND attachment_path<>''"); if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);if($res)while($x=mysqli_fetch_assoc($res))$files[]=$x["attachment_path"];mysqli_stmt_close($stmt);} } $stmt=mysqli_prepare($conn,"DELETE FROM pouch_items WHERE pouch_id=? OR pouch_code=?"); if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        if(adminControlTableExists($conn,"pouch_receipts")){ $stmt=mysqli_prepare($conn,"DELETE FROM pouch_receipts WHERE pouch_id=? OR pouch_code=?"); if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        if(adminControlTableExists($conn,"activity_logs")){ $stmt=mysqli_prepare($conn,"DELETE FROM activity_logs WHERE module='POUCH_DELIVERY' AND reference_code=?"); if($stmt){mysqli_stmt_bind_param($stmt,"s",$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        $stmt=mysqli_prepare($conn,"DELETE FROM pouches WHERE id=? LIMIT 1"); if(!$stmt)throw new Exception("Unable to remove Pouch record.");mysqli_stmt_bind_param($stmt,"i",$id);if(!mysqli_stmt_execute($stmt))throw new Exception("Unable to remove Pouch record.");mysqli_stmt_close($stmt);
    } elseif ($m==="BILLING") {
        if(adminControlTableExists($conn,"billing_ticket_items")){ $stmt=mysqli_prepare($conn,"SELECT attachment_path FROM billing_ticket_items WHERE ticket_id=? AND attachment_path IS NOT NULL AND attachment_path<>''"); if($stmt){mysqli_stmt_bind_param($stmt,"i",$id);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);if($res)while($x=mysqli_fetch_assoc($res))$files[]=$x["attachment_path"];mysqli_stmt_close($stmt);} mysqli_query($conn,"DELETE FROM billing_ticket_items WHERE ticket_id=$id"); }
        if(adminControlTableExists($conn,"billing_history_logs")){ $stmt=mysqli_prepare($conn,"DELETE FROM billing_history_logs WHERE ticket_id=? OR ticket_no=?");if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        mysqli_query($conn,"DELETE FROM billing_tickets WHERE id=$id LIMIT 1");
    } elseif ($m==="CARD") {
        if(adminControlTableExists($conn,"billing_card_ticket_logs")){ $stmt=mysqli_prepare($conn,"DELETE FROM billing_card_ticket_logs WHERE ticket_id=? OR ticket_no=?");if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        mysqli_query($conn,"DELETE FROM billing_card_tickets WHERE id=$id LIMIT 1");
    } elseif ($m==="DISPLAY") {
        if(adminControlTableExists($conn,"display_asset_logs")) mysqli_query($conn,"DELETE FROM display_asset_logs WHERE asset_id=$id");
        mysqli_query($conn,"DELETE FROM display_assets WHERE id=$id LIMIT 1");
    } elseif ($m==="AUDIT") {
        if(adminControlTableExists($conn,"audit_charge_monitoring_logs")) mysqli_query($conn,"DELETE FROM audit_charge_monitoring_logs WHERE charge_id=$id");
        mysqli_query($conn,"DELETE FROM audit_charge_monitoring WHERE id=$id LIMIT 1");
    } elseif ($m==="HR") {
        if(adminControlTableExists($conn,"hr_ticket_logs")){ $stmt=mysqli_prepare($conn,"DELETE FROM hr_ticket_logs WHERE ticket_id=? OR ticket_no=?");if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        mysqli_query($conn,"DELETE FROM hr_tickets WHERE id=$id LIMIT 1");
    } elseif ($m==="CREATIVE") {
        if(adminControlTableExists($conn,"creative_request_logs")){ $stmt=mysqli_prepare($conn,"DELETE FROM creative_request_logs WHERE request_id=? OR request_no=?");if($stmt){mysqli_stmt_bind_param($stmt,"is",$id,$code);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);} }
        mysqli_query($conn,"DELETE FROM creative_requests WHERE id=$id LIMIT 1");
    } else throw new Exception("Unsupported cleanup module.");
    return array_values(array_unique(array_filter($files)));
}


function adminCleanupIsMarkedTest($conn, $module, $recordId) {
    if (!adminControlTableExists($conn, "admin_cleanup_record_flags")) return false;
    $module = strtoupper(trim((string)$module));
    $recordId = intval($recordId);
    $stmt = mysqli_prepare($conn, "SELECT is_test FROM admin_cleanup_record_flags WHERE module_key=? AND record_id=? LIMIT 1");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, "si", $module, $recordId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    return !empty($row["is_test"]);
}

function adminCleanupSupplyExcludeState($conn, $record) {
    $state = ["eligible"=>false,"has_inventory_effect"=>false,"reason"=>""];
    if (strtoupper((string)($record["module"] ?? "")) !== "SUPPLY") return $state;
    $id = intval($record["id"] ?? 0);
    if ($id <= 0) { $state["reason"] = "Supply Request not found."; return $state; }
    if (strtoupper((string)($record["status"] ?? "")) === "TEST_EXCLUDED") { $state["reason"] = "This test request is already excluded from operational views."; return $state; }
    if (adminControlColumnExists($conn, "office_supply_requests", "revision_of_request_id")) {
        $child = adminCleanupCountPrepared($conn, "SELECT COUNT(*) total FROM office_supply_requests WHERE revision_of_request_id=? AND status<>'TEST_EXCLUDED'", "i", $id);
        if ($child > 0) { $state["reason"] = "A newer revised request is linked to this record. Review the revision first so request history stays clear."; return $state; }
    }
    $released = 0; $received = 0; $reserved = 0;
    if (adminControlTableExists($conn, "office_supply_request_items")) {
        $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(released_qty),0) released,COALESCE(SUM(received_qty),0) received,COALESCE(SUM(reserved_qty),0) reserved FROM office_supply_request_items WHERE request_id=?");
        if ($stmt) { mysqli_stmt_bind_param($stmt,"i",$id); mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt); $row=$res?mysqli_fetch_assoc($res):null; mysqli_stmt_close($stmt); $released=(float)($row["released"]??0); $received=(float)($row["received"]??0); $reserved=(float)($row["reserved"]??0); }
    }
    $movements = adminControlTableExists($conn,"office_supply_movements") ? adminCleanupCountPrepared($conn,"SELECT COUNT(*) total FROM office_supply_movements WHERE request_id=?","i",$id) : 0;
    $state["has_inventory_effect"] = ($released > 0.000001 || $received > 0.000001 || $reserved > 0.000001 || $movements > 0);
    if (!$state["has_inventory_effect"]) { $state["reason"] = "This test request has no inventory effect and can be removed normally."; return $state; }
    $state["eligible"] = true;
    $state["reason"] = "Current inventory will not change. This test request will be excluded from operational views and normal supply reports while the original stock movement history remains preserved.";
    return $state;
}

function adminCleanupExcludeSupplyTest($conn, $record, $reason) {
    $id = intval($record["id"] ?? 0);
    if ($id <= 0 || strtoupper((string)($record["module"] ?? "")) !== "SUPPLY") throw new Exception("Invalid Supply Request cleanup target.");
    if (!adminCleanupIsMarkedTest($conn, "SUPPLY", $id)) throw new Exception("Mark this Supply Request as Test Data first.");
    $state = adminCleanupSupplyExcludeState($conn, $record);
    if (empty($state["eligible"])) throw new Exception($state["reason"] ?: "This Supply Request cannot be excluded safely.");

    $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET status='TEST_EXCLUDED', updated_at=NOW() WHERE id=? AND status<>'TEST_EXCLUDED'");
    if (!$stmt) throw new Exception("Unable to prepare test request exclusion.");
    mysqli_stmt_bind_param($stmt,"i",$id);
    if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) { mysqli_stmt_close($stmt); throw new Exception("Unable to exclude this test Supply Request."); }
    mysqli_stmt_close($stmt);

    $note = substr("Excluded from operations; inventory unchanged. " . trim((string)$reason),0,255);
    $stmt = mysqli_prepare($conn,"UPDATE admin_cleanup_record_flags SET is_test=1,note=?,updated_at=NOW() WHERE module_key='SUPPLY' AND record_id=?");
    if ($stmt) { mysqli_stmt_bind_param($stmt,"si",$note,$id); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
    return $state;
}

function adminCleanupMarkTest($conn,$record,$note="") {
    adminCleanupEnsureTables($conn);
    $m=$record["module"];$id=intval($record["id"]);$code=substr((string)$record["code"],0,160);$uid=intval($_SESSION["user_id"]??0);$name=substr((string)($_SESSION["full_name"]??""),0,160);$email=substr((string)($_SESSION["email"]??""),0,180);$note=substr(trim((string)$note),0,255);
    $stmt=mysqli_prepare($conn,"INSERT INTO admin_cleanup_record_flags (module_key,record_id,record_code,is_test,note,marked_by_user_id,marked_by_name,marked_by_email) VALUES (?,?,?,1,NULLIF(?,''),?,?,?) ON DUPLICATE KEY UPDATE is_test=1,note=VALUES(note),marked_by_user_id=VALUES(marked_by_user_id),marked_by_name=VALUES(marked_by_name),marked_by_email=VALUES(marked_by_email),marked_at=NOW()");
    if(!$stmt)throw new Exception("Unable to mark record as Test Data."); mysqli_stmt_bind_param($stmt,"sississ",$m,$id,$code,$note,$uid,$name,$email); if(!mysqli_stmt_execute($stmt))throw new Exception("Unable to mark record as Test Data."); mysqli_stmt_close($stmt);
    adminCleanupLogActivity($conn,$record,$note!==""?$note:"Marked for cleanup","MARK_AS_TEST");
}

function adminCleanupCountTable($conn,$table,$where="1=1") { return adminControlTableExists($conn,$table) ? adminControlCount($conn,"SELECT COUNT(*) total FROM `$table` WHERE $where") : 0; }

adminCleanupEnsureTables($conn);
$filterOptions=adminCleanupFilterModules();
$module=strtoupper(trim((string)($_GET["module"]??""))); if(!array_key_exists($module,$filterOptions))$module="";
$search=trim((string)($_GET["q"]??""));
$branchFilter=trim((string)($_GET["owner"]??""));
$statusFilter=strtoupper(trim((string)($_GET["status"]??"")));
$dataType=strtoupper(trim((string)($_GET["data_type"]??"ALL"))); if(!in_array($dataType,["ALL","TEST","ADMIN_ACCESS"],true))$dataType="ALL";
$selectedModule=strtoupper(trim((string)($_GET["selected_module"]??"")));$selectedId=intval($_GET["selected_id"]??0);if(!isset(adminCleanupRecordModules()[$selectedModule])){$selectedModule="";$selectedId=0;}
$successMessage="";$errorMessage="";

if(($_SERVER["REQUEST_METHOD"]??"GET")==="POST"){
    $action=(string)($_POST["action"]??"");$postModule=strtoupper(trim((string)($_POST["record_module"]??"")));$postId=intval($_POST["record_id"]??0);$record=adminCleanupGetRecord($conn,$postModule,$postId);
    if(!$record){$errorMessage="Record not found or already removed.";}
    elseif($action==="mark_test"){
        try{adminCleanupMarkTest($conn,$record,(string)($_POST["cleanup_reason"]??""));$_SESSION["admin_cleanup_success"]=$record["code"]." marked as Test Data.";header("Location: admin_data_cleanup.php?selected_module=".urlencode($postModule)."&selected_id=".$postId);exit;}catch(Throwable $e){$errorMessage=$e->getMessage();$selectedModule=$postModule;$selectedId=$postId;}
    }elseif($action==="exclude_supply_test"){
        $reason=trim((string)($_POST["cleanup_reason"]??""));
        if(strlen($reason)<5){$errorMessage="Please add a short reason before excluding the test request.";$selectedModule=$postModule;$selectedId=$postId;}
        elseif($postModule!=="SUPPLY"){$errorMessage="Test record exclusion is available only for Supply Requests.";$selectedModule=$postModule;$selectedId=$postId;}
        elseif(!adminCleanupIsMarkedTest($conn,$postModule,$postId)){$errorMessage="Mark this Supply Request as Test Data first.";$selectedModule=$postModule;$selectedId=$postId;}
        else{
            $excludeState=adminCleanupSupplyExcludeState($conn,$record);
            if(empty($excludeState["eligible"])){$errorMessage=$excludeState["reason"]?:"This test Supply Request cannot be excluded safely.";$selectedModule=$postModule;$selectedId=$postId;}
            else{
                mysqli_begin_transaction($conn);
                try{
                    adminCleanupLogDeletedRecord($conn,$record,"Excluded Test Data — inventory unchanged. ".$reason);
                    adminCleanupExcludeSupplyTest($conn,$record,$reason);
                    adminCleanupLogActivity($conn,$record,$reason." | Current inventory unchanged; original stock movement history preserved.","EXCLUDE_TEST_RECORD");
                    mysqli_commit($conn);
                    $_SESSION["admin_cleanup_success"]="Test Supply Request ".$record["code"]." excluded from operational views. Current inventory was not changed.";
                    header("Location: admin_data_cleanup.php?module=SUPPLY&data_type=TEST"); exit;
                }catch(Throwable $e){mysqli_rollback($conn);$errorMessage=$e->getMessage();$selectedModule=$postModule;$selectedId=$postId;}
            }
        }
    }elseif($action==="remove_record"){
        $reason=trim((string)($_POST["cleanup_reason"]??""));
        if(strlen($reason)<5){$errorMessage="Please add a short reason before removing the record.";$selectedModule=$postModule;$selectedId=$postId;}
        else{
            $impact=adminCleanupImpact($conn,$record);
            if(empty($impact["safe_delete"])){$errorMessage=$impact["protected_reason"]?:"This record cannot be removed safely.";$selectedModule=$postModule;$selectedId=$postId;}
            else{mysqli_begin_transaction($conn);try{adminCleanupLogDeletedRecord($conn,$record,$reason);$files=adminCleanupDeleteRecord($conn,$record,$impact);mysqli_query($conn,"DELETE FROM admin_cleanup_record_flags WHERE module_key='".mysqli_real_escape_string($conn,$postModule)."' AND record_id=".$postId);adminCleanupLogActivity($conn,$record,$reason,"REMOVE_RECORD");mysqli_commit($conn);$deletedFiles=adminCleanupSafeUnlinkFiles($files);$_SESSION["admin_cleanup_success"]=$record["module_label"]." ".$record["code"]." removed safely.".($deletedFiles?" Removed ".$deletedFiles." linked file(s).":"");header("Location: admin_data_cleanup.php");exit;}catch(Throwable $e){mysqli_rollback($conn);$errorMessage=$e->getMessage();$selectedModule=$postModule;$selectedId=$postId;}}
        }
    }
}
if(!empty($_SESSION["admin_cleanup_success"])){$successMessage=(string)$_SESSION["admin_cleanup_success"];unset($_SESSION["admin_cleanup_success"]);}

$tooShort=$search!==""&&strlen($search)<2;
$results=$tooShort?[]:adminCleanupSearchRows($conn,$module,$search);
$flagMap=adminCleanupGetFlagMap($conn,$results);
$intervals=adminCleanupAdminAccessIntervals($conn,$results);
foreach($results as &$row){$key=$row["module"].":".$row["id"];$row["is_test"]=!empty($flagMap[$key]["is_test"]);$row["admin_access_created"]=adminCleanupRowWasAdminAccessCreated($row,$intervals);}unset($row);
if($branchFilter!=="")$results=array_values(array_filter($results,fn($r)=>stripos((string)$r["owner"],$branchFilter)!==false));
if($statusFilter!=="")$results=array_values(array_filter($results,fn($r)=>strtoupper((string)$r["status"])===$statusFilter));
if($dataType==="TEST")$results=array_values(array_filter($results,fn($r)=>!empty($r["is_test"])));
if($dataType==="ADMIN_ACCESS")$results=array_values(array_filter($results,fn($r)=>!empty($r["admin_access_created"])));

$selectedRecord=($selectedModule&&$selectedId)?adminCleanupGetRecord($conn,$selectedModule,$selectedId):null;
$selectedImpact=$selectedRecord?adminCleanupImpact($conn,$selectedRecord):null;
$selectedFlag=null;
if($selectedRecord){$fm=adminCleanupGetFlagMap($conn,[$selectedRecord]);$selectedFlag=$fm[$selectedRecord["module"].":".$selectedRecord["id"]]??null;$si=adminCleanupAdminAccessIntervals($conn,[$selectedRecord]);$selectedRecord["admin_access_created"]=adminCleanupRowWasAdminAccessCreated($selectedRecord,$si);}
$selectedSupplyExcludeState=$selectedRecord&&$selectedRecord["module"]==="SUPPLY"?adminCleanupSupplyExcludeState($conn,$selectedRecord):null;
$selectedCanExclude=!empty($selectedFlag["is_test"])&&!empty($selectedSupplyExcludeState["eligible"]);

$jobCount=adminCleanupCountTable($conn,"job_tickets");
$supplyCount=adminCleanupCountTable($conn,"office_supply_requests","status<>'TEST_EXCLUDED'");
$pouchCount=adminCleanupCountTable($conn,"pouches");
$billingCount=adminCleanupCountTable($conn,"billing_tickets")+adminCleanupCountTable($conn,"billing_card_tickets");
$auditCount=adminCleanupCountTable($conn,"audit_charge_monitoring");
$otherCount=adminCleanupCountTable($conn,"display_assets")+adminCleanupCountTable($conn,"hr_tickets")+adminCleanupCountTable($conn,"creative_requests");
$deletedCount=adminCleanupCountTable($conn,"admin_deleted_records");
$recentDeleted=adminControlTableExists($conn,"admin_deleted_records")?adminControlRows($conn,"SELECT module_label,record_code,delete_reason,deleted_by_name,deleted_at FROM admin_deleted_records ORDER BY id DESC LIMIT 6"):[];

$ownerOptions=[];$statusOptions=[];
foreach($results as $r){if(trim((string)$r["owner"])!==""&&$r["owner"]!=="-")$ownerOptions[$r["owner"]]=true;if(trim((string)$r["status"])!=="")$statusOptions[strtoupper($r["status"])]=true;}ksort($ownerOptions);ksort($statusOptions);

adminControlRenderHeader("System Data Cleanup","Find and safely remove test or incorrect records across ORDESK.");
?>
<style>
.admin-nav{display:none!important}.page-header{border-radius:14px;padding:22px 26px;margin-bottom:14px}.page-header h1{font-size:28px;color:#102a5c}.page-header p{font-size:14px}.main{padding-top:26px}
.cleanup-shell{position:relative}.cleanup-notice{display:flex;align-items:center;gap:10px;background:#fff9f0;border:1px solid #f7c98b;color:#a94d00;border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:13px;font-weight:800}.cleanup-notice .icon{font-size:18px}.cleanup-stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin-bottom:16px}.cleanup-stat{position:relative;display:flex;align-items:center;gap:12px;background:#fff;border:1px solid #e1e9f5;border-radius:12px;padding:14px 13px;text-decoration:none;min-width:0;box-shadow:0 7px 18px rgba(30,64,120,.05);transition:.16s ease}.cleanup-stat:hover{transform:translateY(-1px);border-color:#a9c5f6}.cleanup-stat.active{border-color:#2f62c7;box-shadow:0 0 0 2px rgba(47,98,199,.08)}.stat-ico{width:36px;height:36px;border-radius:50%;display:grid;place-items:center;flex:0 0 auto}.stat-ico svg{width:18px;height:18px;display:block;fill:none;stroke:currentColor;stroke-width:1.85;stroke-linecap:round;stroke-linejoin:round}.stat-blue{background:#edf4ff;color:#145cc1}.stat-green{background:#e9fbef;color:#0d8b47}.stat-purple{background:#f2edff;color:#7351d5}.stat-orange{background:#fff4e4;color:#cc7600}.stat-cyan{background:#e9fbff;color:#087c9e}.stat-red{background:#fff0f0;color:#d13b36}.cleanup-stat strong{display:block;color:#14223b;font-size:20px;line-height:1.05;white-space:nowrap}.cleanup-stat>div>span{display:block;color:#30445f;font-size:11px;font-weight:900;margin-top:2px}.cleanup-stat>div>small{display:block;color:#7a889c;font-size:9px;margin-top:2px}
.cleanup-card{background:#fff;border:1px solid #e0e8f4;border-radius:13px;box-shadow:0 7px 18px rgba(30,64,120,.05);padding:16px;margin-bottom:16px;overflow:visible}.cleanup-card h2{margin:0 0 4px;color:#172b4d;font-size:18px}.cleanup-card .muted{margin:0;color:#718096;font-size:12px}.cleanup-filter{display:grid;grid-template-columns:minmax(300px,1.45fr) minmax(150px,.75fr) minmax(150px,.75fr) minmax(150px,.75fr) minmax(170px,.8fr) auto;gap:10px;align-items:end;margin-top:14px}.cleanup-filter label{display:block;color:#334155;font-size:10px;font-weight:900;margin:0 0 5px;text-transform:none}.cleanup-filter input,.cleanup-filter select{height:40px;border-radius:8px;font-size:12px}.filter-action{display:flex;gap:8px}.filter-action .btn{height:40px;min-height:40px;padding:8px 13px;white-space:nowrap}.cleanup-table{width:100%;min-width:0!important;table-layout:fixed}.cleanup-table col:nth-child(1){width:24%}.cleanup-table col:nth-child(2){width:15%}.cleanup-table col:nth-child(3){width:21%}.cleanup-table col:nth-child(4){width:16%}.cleanup-table col:nth-child(5){width:14%}.cleanup-table col:nth-child(6){width:10%}.cleanup-table th{padding:10px 11px;font-size:10px}.cleanup-table td{padding:11px;vertical-align:middle;font-size:12px;overflow:hidden}.cleanup-record{display:flex;gap:9px;align-items:flex-start;min-width:0}.record-ico{width:28px;height:28px;border-radius:7px;background:#edf4ff;color:#2f62c7;display:grid;place-items:center;font-size:12px;font-weight:900;flex:0 0 auto}.record-text{min-width:0}.record-code{display:block;color:#174a9b;font-weight:900;font-size:12px;line-height:1.25;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.record-sub{display:block;color:#728197;font-size:10px;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.module-label{font-weight:800;color:#334155}.owner-main{display:block;font-weight:850;color:#263b59;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.owner-sub{display:block;color:#7a889c;font-size:10px;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.cleanup-pill{display:inline-flex;max-width:100%;align-items:center;padding:6px 9px;border-radius:999px;font-weight:850;font-size:10px;line-height:1.15;white-space:normal;text-align:center}.test-chip{display:inline-flex;margin-top:4px;background:#eef4ff;color:#245eb7;border-radius:999px;padding:3px 7px;font-size:9px;font-weight:900}.access-chip{background:#f5f1ff;color:#7451be}.cleanup-table .btn{min-height:32px;padding:7px 12px;font-size:11px}.cleanup-table tr:hover td{background:#fbfdff}.cleanup-table tr.selected td{background:#f6f9ff}.cleanup-footer{display:flex;justify-content:space-between;gap:12px;align-items:center;padding-top:12px;color:#718096;font-size:11px}.cleanup-history{margin-top:4px}.cleanup-history-row{display:grid;grid-template-columns:130px minmax(150px,1fr) minmax(180px,1.4fr) 150px;gap:12px;padding:10px 0;border-top:1px solid #edf2f8;font-size:11px}.cleanup-history-row:first-child{border-top:0}.cleanup-history-row strong{color:#243b63;overflow-wrap:anywhere}
.cleanup-overlay{display:none;position:fixed;inset:0;background:rgba(15,31,57,.34);z-index:1990;backdrop-filter:blur(1px)}.cleanup-drawer{display:none;position:fixed;right:0;top:0;width:min(470px,94vw);height:100vh;background:#fff;z-index:1995;box-shadow:-18px 0 48px rgba(15,31,57,.18);overflow-y:auto;padding:20px 20px 94px}.cleanup-drawer.open,.cleanup-overlay.open{display:block}.drawer-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}.drawer-head h2{margin:0;color:#172b4d;font-size:21px}.drawer-close{width:36px;height:36px;border:0;border-radius:9px;background:#f2f5f9;color:#52657f;font-size:20px;cursor:pointer}.drawer-record{border:1px solid #e1e8f2;border-radius:11px;padding:14px;margin-bottom:14px}.drawer-record-code{font-size:15px;font-weight:900;color:#1755b1;overflow-wrap:anywhere}.drawer-module{font-size:11px;color:#6b7a90;margin-top:3px}.drawer-badges{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}.drawer-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px 16px;margin-top:14px;padding-top:14px;border-top:1px solid #edf2f7}.drawer-field span{display:block;color:#728197;font-size:9px;font-weight:900;text-transform:uppercase;margin-bottom:3px}.drawer-field strong{display:block;color:#263b59;font-size:11px;line-height:1.35;overflow-wrap:anywhere}.impact-cards{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:12px 0 14px}.impact-card{border:1px solid #e2e8f0;border-radius:10px;padding:11px;text-align:center}.impact-card b{display:block;color:#152c50;font-size:19px}.impact-card span{display:block;color:#66788f;font-size:9px;margin-top:3px}.impact-box{border:1px solid #f2b8b5;background:#fff8f8;border-radius:10px;padding:13px;margin-bottom:14px}.impact-box h3{margin:0 0 9px;color:#c3342c;font-size:14px}.impact-row{display:flex;justify-content:space-between;gap:10px;padding:5px 0;font-size:11px;color:#40526c}.impact-row strong{color:#1c3153}.protected-box{background:#fff7ed;border:1px solid #fed7aa;color:#9a4a00;border-radius:10px;padding:12px;font-size:11px;font-weight:750;line-height:1.45;margin-bottom:14px}.protected-box.reversible{background:#f0f9ff;border-color:#93c5fd;color:#174a83}.cleanup-reason label{display:block;font-size:10px;color:#334155;font-weight:900;margin-bottom:6px}.cleanup-reason textarea{min-height:92px;resize:vertical;font-size:11px}.drawer-actions{position:fixed;right:0;bottom:0;width:min(470px,94vw);background:#fff;border-top:1px solid #e2e8f0;padding:12px 18px;display:flex;gap:9px;justify-content:flex-end;z-index:1997}.drawer-actions form{margin:0}.drawer-actions .btn{min-height:38px}.btn-test{background:#2f62c7;color:#fff;border-color:#2f62c7}.btn-test[disabled]{opacity:.62;cursor:default}.btn-remove{background:#d92d20;color:#fff;border-color:#d92d20}.btn-exclude-test{min-width:158px}.btn-remove[disabled]{opacity:.45;cursor:not-allowed}.empty-cleanup{text-align:center;padding:34px 14px;color:#718096;font-weight:750}
@media(max-width:1450px){.cleanup-stats{grid-template-columns:repeat(3,1fr)}.cleanup-filter{grid-template-columns:2fr 1fr 1fr}.filter-action{grid-column:1/-1}.cleanup-table col:nth-child(1){width:25%}.cleanup-table col:nth-child(2){width:14%}.cleanup-table col:nth-child(3){width:22%}.cleanup-table col:nth-child(4){width:17%}.cleanup-table col:nth-child(5){width:13%}.cleanup-table col:nth-child(6){width:9%}}
@media(max-width:900px){.cleanup-stats{grid-template-columns:repeat(2,1fr)}.cleanup-filter{grid-template-columns:1fr 1fr}.cleanup-filter>div:first-child{grid-column:1/-1}.cleanup-table thead{display:none}.cleanup-table,.cleanup-table tbody,.cleanup-table tr,.cleanup-table td{display:block;width:100%}.cleanup-table tr{border:1px solid #e4eaf3;border-radius:10px;margin-bottom:10px;padding:10px}.cleanup-table td{border:0;padding:6px 4px}.cleanup-table td:last-child{text-align:right}.cleanup-footer{display:block}.drawer-grid{grid-template-columns:1fr}.cleanup-history-row{grid-template-columns:1fr}.main{padding-left:18px;padding-right:18px}}
.btn-exclude-test{background:#b7791f!important;border-color:#b7791f!important;color:#fff!important}
</style>

<div class="cleanup-shell">
<?php if($successMessage!==""):?><div class="alert alert-success"><?php echo adminControlH($successMessage);?></div><?php endif;?>
<?php if($errorMessage!==""):?><div class="alert alert-error"><?php echo adminControlH($errorMessage);?></div><?php endif;?>
<div class="cleanup-notice"><span class="icon">⚠</span><span><strong>System Admin only.</strong> Removed records are logged permanently. Records that already affected inventory or financial history are protected.</span></div>

<div class="cleanup-stats">
<?php
$cards=[
 ["JOBS","jobs",$jobCount,"Jobs & Quotations","All records","stat-blue"],
 ["SUPPLY","supply",$supplyCount,"Supply Requests","All records","stat-green"],
 ["POUCH","pouch",$pouchCount,"Pouch Delivery","All records","stat-purple"],
 ["BILLING_GROUP","billing",$billingCount,"Billing / Sales Payment Approval","Combined records","stat-orange"],
 ["AUDIT","audit",$auditCount,"Audit Records","All records","stat-cyan"],
 ["","history",$deletedCount,"Cleanup History","Removed / excluded","stat-red"],
];
foreach($cards as $c): $href=$c[0]===""?"#cleanup-history":"admin_data_cleanup.php?module=".urlencode($c[0]);?>
<a class="cleanup-stat <?php echo $module===$c[0]&&$c[0]!==""?"active":"";?>" href="<?php echo adminControlH($href);?>"><span class="stat-ico <?php echo $c[5];?>"><?php echo adminCleanupSummaryIcon($c[1]);?></span><div><strong><?php echo number_format($c[2]);?></strong><span><?php echo adminControlH($c[3]);?></span><small><?php echo adminControlH($c[4]);?></small></div></a>
<?php endforeach;?>
</div>

<section class="cleanup-card">
<h2>Find record to review</h2><p class="muted">Search across ORDESK, then review the cleanup impact before any record is removed.</p>
<form method="get" class="cleanup-filter" autocomplete="off">
<div><label>Search</label><input type="text" name="q" value="<?php echo adminControlH($search);?>" placeholder="Search record no., branch, user, customer, status..."></div>
<div><label>Module</label><select name="module"><?php foreach($filterOptions as $k=>$v):?><option value="<?php echo adminControlH($k);?>" <?php echo $module===$k?"selected":"";?>><?php echo adminControlH($v);?></option><?php endforeach;?></select></div>
<div><label>Branch / Owner</label><input type="text" name="owner" value="<?php echo adminControlH($branchFilter);?>" placeholder="All branches"></div>
<div><label>Status</label><select name="status"><option value="">All Statuses</option><?php foreach($statusOptions as $s=>$_):?><option value="<?php echo adminControlH($s);?>" <?php echo $statusFilter===$s?"selected":"";?>><?php echo adminControlH(adminCleanupFriendlyStatus($s));?></option><?php endforeach;?></select></div>
<div><label>Data Type</label><select name="data_type"><option value="ALL" <?php echo $dataType==="ALL"?"selected":"";?>>All Data</option><option value="TEST" <?php echo $dataType==="TEST"?"selected":"";?>>Test Data</option><option value="ADMIN_ACCESS" <?php echo $dataType==="ADMIN_ACCESS"?"selected":"";?>>Admin Access Created</option></select></div>
<div class="filter-action"><button class="btn btn-primary" type="submit">Search</button><a class="btn" href="admin_data_cleanup.php">Show Latest</a></div>
</form>
</section>

<section class="cleanup-card">
<div class="section-head"><div><h2>Records Across All Modules</h2><p class="muted">Summary view only. Open Review for full details and cleanup safety checks.</p></div><div class="muted"><?php echo number_format(count($results));?> shown</div></div>
<table class="cleanup-table"><colgroup><col><col><col><col><col><col></colgroup><thead><tr><th>Record</th><th>Module</th><th>Owner / Branch</th><th>Status</th><th>Last Update</th><th>Action</th></tr></thead><tbody>
<?php if($tooShort):?><tr><td colspan="6" class="empty-cleanup">Enter at least 2 characters, or leave Search blank to show the latest records.</td></tr>
<?php elseif(!$results):?><tr><td colspan="6" class="empty-cleanup">No records matched the current filters.</td></tr>
<?php else: foreach($results as $row): $selected=$selectedRecord&&$selectedRecord["module"]===$row["module"]&&$selectedRecord["id"]===$row["id"];?>
<tr class="<?php echo $selected?"selected":"";?>"><td><div class="cleanup-record"><span class="record-ico"><?php echo adminControlH(substr($row["module"],0,2));?></span><span class="record-text"><span class="record-code"><?php echo adminControlH($row["code"]?:"Record #".$row["id"]);?></span><span class="record-sub"><?php echo adminControlH(adminControlShortText($row["title"],70));?></span><?php if(!empty($row["is_test"])):?><span class="test-chip">Test Data</span><?php elseif(!empty($row["admin_access_created"])):?><span class="test-chip access-chip">Admin Access Created</span><?php endif;?></span></div></td>
<td><span class="module-label"><?php echo adminControlH($row["module_label"]);?></span></td>
<td><span class="owner-main"><?php echo adminControlH($row["owner"]);?></span><span class="owner-sub"><?php echo adminControlH($row["created_by_email"]?:"ORDESK user");?></span></td>
<td><span class="cleanup-pill <?php echo adminControlH(adminControlStatusClass($row["status"]));?>"><?php echo adminControlH(adminCleanupFriendlyStatus($row["status"]));?></span></td>
<td><span class="owner-main"><?php echo adminControlH(adminControlFormatDate($row["updated_at"]));?></span><span class="owner-sub"><?php echo adminControlH(adminControlAgeLabel($row["updated_at"]));?></span></td>
<td><a class="btn btn-small" href="admin_data_cleanup.php?<?php echo http_build_query(["module"=>$module,"q"=>$search,"owner"=>$branchFilter,"status"=>$statusFilter,"data_type"=>$dataType,"selected_module"=>$row["module"],"selected_id"=>$row["id"]]);?>">Review</a></td></tr>
<?php endforeach;endif;?></tbody></table>
<div class="cleanup-footer"><span>Showing the latest matching records. Search or filter for a specific record.</span><span><?php echo $otherCount>0?number_format($otherCount)." additional Display / HR / Creative records are included in All Modules.":"";?></span></div>
</section>

<section class="cleanup-card cleanup-history" id="cleanup-history"><div class="section-head"><div><h2>Recent Cleanup History</h2><p class="muted">A permanent System Admin record remains after a test/wrong record is removed or excluded from operations.</p></div><div class="muted"><?php echo number_format($deletedCount);?> total</div></div>
<?php if(!$recentDeleted):?><div class="empty-cleanup">No cleanup history yet.</div><?php else:foreach($recentDeleted as $h):?><div class="cleanup-history-row"><strong><?php echo adminControlH($h["module_label"]);?></strong><strong><?php echo adminControlH($h["record_code"]);?></strong><span><?php echo adminControlH(adminControlShortText($h["delete_reason"]??"-",110));?></span><span><?php echo adminControlH(adminControlFormatDate($h["deleted_at"]));?></span></div><?php endforeach;endif;?>
</section>
</div>

<?php if($selectedRecord):?>
<div class="cleanup-overlay open" id="cleanupOverlay"></div>
<aside class="cleanup-drawer open" id="cleanupDrawer" aria-label="Cleanup Review">
<div class="drawer-head"><h2>Cleanup Review</h2><button type="button" class="drawer-close" id="cleanupClose">×</button></div>
<div class="drawer-badges"><span class="cleanup-pill <?php echo adminControlH(adminControlStatusClass($selectedRecord["status"]));?>"><?php echo adminControlH(adminCleanupFriendlyStatus($selectedRecord["status"]));?></span><?php if($selectedFlag):?><span class="test-chip">Test Data</span><?php endif;?><?php if(!empty($selectedRecord["admin_access_created"])):?><span class="test-chip access-chip">Admin Access Created</span><?php endif;?></div>
<div class="drawer-record"><div class="drawer-record-code"><?php echo adminControlH($selectedRecord["code"]);?></div><div class="drawer-module"><?php echo adminControlH($selectedRecord["module_label"]);?></div><div class="drawer-grid">
<div class="drawer-field"><span>Branch / Owner</span><strong><?php echo adminControlH($selectedRecord["owner"]);?></strong></div><div class="drawer-field"><span>Created By</span><strong><?php echo adminControlH($selectedRecord["created_by_email"]?:"-");?></strong></div>
<div class="drawer-field"><span>Current Status</span><strong><?php echo adminControlH(adminCleanupFriendlyStatus($selectedRecord["status"]));?></strong></div><div class="drawer-field"><span>Created On</span><strong><?php echo adminControlH(adminControlFormatDate($selectedRecord["created_at"]));?></strong></div>
<div class="drawer-field"><span>Details</span><strong><?php echo adminControlH(adminControlShortText($selectedRecord["title"],180));?></strong></div><div class="drawer-field"><span>Last Updated</span><strong><?php echo adminControlH(adminControlFormatDate($selectedRecord["updated_at"]));?></strong></div>
</div></div>
<div class="impact-cards"><div class="impact-card"><b><?php echo intval($selectedImpact["related"]);?></b><span>Related Items</span></div><div class="impact-card"><b><?php echo intval($selectedImpact["notifications"]);?></b><span>Notifications</span></div><div class="impact-card"><b><?php echo intval($selectedImpact["attachments"]);?></b><span>Attachments</span></div></div>
<div class="impact-box"><h3>Cleanup Impact</h3><div class="impact-row"><span>Main record</span><strong>1</strong></div><div class="impact-row"><span>Related items</span><strong><?php echo intval($selectedImpact["related"]);?></strong></div><div class="impact-row"><span>Activity / approval logs</span><strong><?php echo intval($selectedImpact["logs"]);?></strong></div><div class="impact-row"><span>Linked files</span><strong><?php echo intval($selectedImpact["attachments"]);?></strong></div></div>
<?php if(empty($selectedImpact["safe_delete"])):?>
<div class="protected-box <?php echo $selectedCanExclude?'reversible':'';?>"><strong><?php echo $selectedCanExclude?'Test record can be excluded safely.':'Protected record.';?></strong><br><?php if($selectedCanExclude):?><strong>Current inventory will NOT change.</strong> This test request will be removed from operational views and normal supply reports while the original stock movement history stays preserved.<?php else:?><?php echo adminControlH($selectedImpact["protected_reason"]);?><?php endif;?></div>
<?php endif;?>
<form class="cleanup-reason" id="cleanupReasonForm"><label>Reason for cleanup *</label><textarea id="cleanupReason" placeholder="Example: Test request created during System Admin troubleshooting"></textarea></form>
<div class="drawer-actions"><a class="btn" href="admin_data_cleanup.php?<?php echo http_build_query(["module"=>$module,"q"=>$search,"owner"=>$branchFilter,"status"=>$statusFilter,"data_type"=>$dataType]);?>">Cancel</a>
<form method="post" class="drawer-action-form"><?php echo csrf_field();?><input type="hidden" name="action" value="mark_test"><input type="hidden" name="record_module" value="<?php echo adminControlH($selectedRecord["module"]);?>"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord["id"]);?>"><input type="hidden" name="cleanup_reason" class="reason-copy"><button type="submit" class="btn btn-test" <?php echo !empty($selectedFlag["is_test"])?"disabled":"";?>><?php echo !empty($selectedFlag["is_test"])?"Test Data":"Mark as Test";?></button></form>
<?php if($selectedCanExclude):?>
<form method="post" class="drawer-action-form" onsubmit="return confirm('Exclude this TEST Supply Request from operational views and normal supply reports? Current inventory and stock movement history will NOT be changed.');"><?php echo csrf_field();?><input type="hidden" name="action" value="exclude_supply_test"><input type="hidden" name="record_module" value="SUPPLY"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord["id"]);?>"><input type="hidden" name="cleanup_reason" class="reason-copy"><button type="submit" class="btn btn-remove btn-exclude-test">Exclude Test Record</button></form>
<?php else:?>
<form method="post" class="drawer-action-form" onsubmit="return confirm('Remove this record and its safe related data? This cannot be undone.');"><?php echo csrf_field();?><input type="hidden" name="action" value="remove_record"><input type="hidden" name="record_module" value="<?php echo adminControlH($selectedRecord["module"]);?>"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord["id"]);?>"><input type="hidden" name="cleanup_reason" class="reason-copy"><button type="submit" class="btn btn-remove" <?php echo empty($selectedImpact["safe_delete"])?"disabled":"";?>>Remove Record</button></form>
<?php endif;?></div>
</aside>
<script>
(function(){
 const drawer=document.getElementById('cleanupDrawer'), overlay=document.getElementById('cleanupOverlay'), close=document.getElementById('cleanupClose'), reason=document.getElementById('cleanupReason');
 const closeUrl=<?php echo json_encode("admin_data_cleanup.php?".http_build_query(["module"=>$module,"q"=>$search,"owner"=>$branchFilter,"status"=>$statusFilter,"data_type"=>$dataType]));?>;
 function closeDrawer(){window.location.href=closeUrl;}
 if(close)close.addEventListener('click',closeDrawer); if(overlay)overlay.addEventListener('click',closeDrawer); document.addEventListener('keydown',e=>{if(e.key==='Escape')closeDrawer();});
 document.querySelectorAll('.drawer-action-form').forEach(form=>form.addEventListener('submit',function(e){const hidden=this.querySelector('.reason-copy');if(hidden)hidden.value=(reason?reason.value:'').trim();const action=this.querySelector('input[name="action"]')?.value||'';if(['remove_record','exclude_supply_test'].includes(action) && hidden && hidden.value.length<5){e.preventDefault();alert(action==='exclude_supply_test'?'Please add a short reason before excluding the test request.':'Please add a short reason before removing the record.');if(reason)reason.focus();}}));
})();
</script>
<?php endif;?>
<?php adminControlRenderFooter(); ?>
