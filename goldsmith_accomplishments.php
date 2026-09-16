<?php
/* PATCH V2 393: allow Stock Control Work Queue to reuse Goldsmith processing backend without leaving the new Jobs UI. */
/* PATCH 300: Promote Cancelled Jobs to sidebar/direct history view instead of a Goldsmith Processing tab. */
/* PATCH 298: Add a dedicated Cancelled history view with cancellation date while keeping cancelled work out of active queues. */
/* PATCH 299: Cancelled jobs are historical terminal records and must never display active Overdue urgency. */
/* PATCH 297: Treat Goldsmith Cancelled as terminal; remove it from active processing while preserving history. */
/* PATCH 264: OMOA can take over eligible in-progress SW Asia Jobs + clearer support notifications */
/* PATCH 263: SW Asia support Jobs can record Sandy or SW Asia as Process Goldsmith */
/* PATCH 261: OMOA one-way support access for SW Asia Goldsmith Jobs with handling lock */
/* PATCH 252: Goldsmith Forward Job with route history and current-workspace ownership */
/* PATCH 221: SW Asia is a selectable Goldsmith workspace and can process its assigned queue */
/* PATCH 215: BackJob Without Charge skips Billing and returns directly to Branch release */
/* PATCH 212: Raw Quotations are approval records and can never enter Goldsmith Processing */
/* PATCH 207: Unified Partial Payment flow for Job, BackJob, and converted-Quotation Job */
/* PATCH 204: OGAL Branch has view-only Goldsmith progress; OFJI actions are Stock Control only */
/* PATCH 220: Goldsmith may complete while Billing verification is still pending; client release remains Billing-locked. */
/* PATCH 200: OGAL uses the OFJI / Stock Control Goldsmith queue */
/* PATCH 199: One Ticket / One Goldsmith Record + Clean Drawer UI + Accurate Queues */
/* PATCH 198: Selected Goldsmith Ownership + Stock Control Shadow Monitoring */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/goldsmith.php";

ordesk_require_login();
ordesk_require_module_access("GOLDSMITH_ACCOMPLISHMENTS", "Only Stock Control, selected Goldsmith branches, and System Admin can open Goldsmith Processing.");
require_csrf_for_post();

$userId = intval($_SESSION["user_id"] ?? 0);
$fullName = trim((string)($_SESSION["full_name"] ?? ""));
$email = trim((string)($_SESSION["email"] ?? ""));
$role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
$branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper(trim((string)($_SESSION["branch"] ?? "")));

$isAdmin = ordesk_is_admin();
$isBranchUser = ordesk_is_branch_user();
$isStockTeam = ordesk_is_stock_team();
$isOgalViewer = $isBranchUser && $branch === "OGAL";
$isOmoaSupportUser = $isBranchUser && $branch === "OMOA";
$isSwAsiaUser = $isBranchUser && $branch === "SWASIA";
$goldsmithBranches = ["OFAR", "OMOA", "OBIC", "SWASIA"];
$processGoldsmithOptions = ordesk_goldsmith_workspaces();
$statusOptions = ordesk_goldsmith_status_options();
$canOpenProcessing = $isAdmin || $isStockTeam || ($isBranchUser && in_array($branch, $goldsmithBranches, true));

function ga_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function ga_flash($type, $message) {
    if (strtolower(trim((string)($_POST["return_target"] ?? ""))) === "jobs_work_queue") {
        $_SESSION["jobs_" . $type] = $message;
        return;
    }
    $_SESSION["ga_flash_" . $type] = $message;
}

function ga_post_redirect_url($jobId, $returnQuery = "") {
    if (strtolower(trim((string)($_POST["return_target"] ?? ""))) === "jobs_work_queue") {
        $queue = strtolower(trim((string)($_POST["return_queue"] ?? "my")));
        if (!in_array($queue, ["my","all","forwarded"], true)) $queue = "my";
        return "jobs_ticketing.php?workspace=work_queue&queue=" . rawurlencode($queue)
            . "&mode=dashboard&ticket_type=job&job_id=" . intval($jobId) . "&queue_detail=1";
    }
    $returnQuery = trim((string)$returnQuery);
    return "goldsmith_accomplishments.php" . ($returnQuery !== "" ? "?" . $returnQuery : "");
}

function ga_get_flash($type) {
    $key = "ga_flash_" . $type;
    $message = $_SESSION[$key] ?? "";
    unset($_SESSION[$key]);
    return $message;
}

function ga_rows_prepared($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function ga_row_prepared($conn, $sql, $types = "", ...$params) {
    $rows = ga_rows_prepared($conn, $sql, $types, ...$params);
    return $rows[0] ?? null;
}

function ga_table_exists($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function ga_create_table($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS goldsmith_accomplishments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_id INT NOT NULL,
        job_no VARCHAR(80) NOT NULL,
        ticket_type VARCHAR(30) NOT NULL DEFAULT 'JOB',
        request_branch VARCHAR(30) NULL,
        process_goldsmith VARCHAR(100) NOT NULL,
        service_key CHAR(64) NOT NULL,
        item_no INT NOT NULL DEFAULT 1,
        service_seq INT NOT NULL DEFAULT 1,
        item_category VARCHAR(100) NULL,
        service_name VARCHAR(180) NOT NULL,
        goldsmith_name VARCHAR(180) NULL,
        accomplishment_status VARCHAR(40) NOT NULL DEFAULT 'PENDING',
        started_at DATETIME NULL,
        completed_at DATETIME NULL,
        accomplishment_remarks TEXT NULL,
        updated_by_id INT NULL,
        updated_by_name VARCHAR(180) NULL,
        updated_by_email VARCHAR(190) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_goldsmith_job_service (job_id, service_key),
        KEY idx_goldsmith_process (process_goldsmith),
        KEY idx_goldsmith_status (accomplishment_status),
        KEY idx_goldsmith_job (job_id),
        KEY idx_goldsmith_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function ga_create_transfer_table($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS job_goldsmith_transfers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_id INT NOT NULL,
        job_no VARCHAR(80) NOT NULL,
        from_workspace VARCHAR(30) NOT NULL,
        to_workspace VARCHAR(30) NOT NULL,
        reason_code VARCHAR(60) NOT NULL,
        reason_label VARCHAR(160) NOT NULL,
        remarks VARCHAR(500) NULL,
        from_actual_goldsmith VARCHAR(180) NULL,
        from_goldsmith_status VARCHAR(40) NULL,
        from_started_at DATETIME NULL,
        from_completed_at DATETIME NULL,
        from_release_raw_material TEXT NULL,
        from_workspace_remarks TEXT NULL,
        forwarded_by_id INT NULL,
        forwarded_by_name VARCHAR(180) NULL,
        forwarded_by_email VARCHAR(190) NULL,
        forwarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_goldsmith_transfer_job (job_id, id),
        KEY idx_goldsmith_transfer_from (from_workspace, forwarded_at),
        KEY idx_goldsmith_transfer_to (to_workspace, forwarded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}


function ga_create_support_table($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS job_goldsmith_support_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_id INT NOT NULL,
        job_no VARCHAR(80) NOT NULL,
        origin_workspace VARCHAR(30) NOT NULL,
        handler_workspace VARCHAR(30) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
        handled_by_id INT NULL,
        handled_by_name VARCHAR(180) NULL,
        handled_by_email VARCHAR(190) NULL,
        handled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        released_by_id INT NULL,
        released_by_name VARCHAR(180) NULL,
        released_by_email VARCHAR(190) NULL,
        release_reason_code VARCHAR(60) NULL,
        release_reason_label VARCHAR(160) NULL,
        release_remarks VARCHAR(500) NULL,
        released_at DATETIME NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_goldsmith_support_job (job_id, id),
        KEY idx_goldsmith_support_handler (handler_workspace, status, handled_at),
        KEY idx_goldsmith_support_origin (origin_workspace, status, handled_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function ga_active_support($conn, $jobId, $lock = false) {
    $jobId = intval($jobId);
    if ($jobId <= 0 || !ga_table_exists($conn, 'job_goldsmith_support_sessions')) return null;
    $sql = "SELECT * FROM job_goldsmith_support_sessions WHERE job_id = ? AND status = 'ACTIVE' ORDER BY id DESC LIMIT 1" . ($lock ? " FOR UPDATE" : "");
    return ga_row_prepared($conn, $sql, 'i', $jobId);
}

function ga_support_release_reason_options() {
    return [
        'SELECTED_BY_MISTAKE' => 'Selected by mistake',
        'SW_ASIA_WILL_HANDLE' => 'SW Asia will handle this Job',
        'MANAGEMENT_INSTRUCTION' => 'Management instruction',
        'OTHER' => 'Other',
    ];
}

function ga_support_release_reason_label($code) {
    $code = strtoupper(trim((string)$code));
    $options = ga_support_release_reason_options();
    return $options[$code] ?? 'Other';
}

function ga_support_effective_workspace($jobWorkspace, $supportRow) {
    $jobWorkspace = ordesk_goldsmith_normalize_workspace($jobWorkspace);
    if (is_array($supportRow) && in_array(strtoupper(trim((string)($supportRow['status'] ?? ''))), ['ACTIVE','COMPLETED'], true)) {
        $handler = ordesk_goldsmith_normalize_workspace($supportRow['handler_workspace'] ?? '');
        if ($handler !== '') return $handler;
    }
    return $jobWorkspace;
}

// PATCH 263: When OMOA is actively helping with a SW Asia Job, keep the
// actual-Goldsmith choice flexible: Sandy (OMOA) or SW Asia. Normal OMOA
// Jobs remain Sandy-only, and normal SW Asia Jobs remain SW Asia-only.
function ga_actual_goldsmith_options_for_job($jobWorkspace, $supportRow) {
    $jobWorkspace = ordesk_goldsmith_normalize_workspace($jobWorkspace);
    $effectiveWorkspace = ga_support_effective_workspace($jobWorkspace, $supportRow);
    $supportStatus = is_array($supportRow) ? strtoupper(trim((string)($supportRow['status'] ?? ''))) : '';
    $supportHandler = is_array($supportRow) ? ordesk_goldsmith_normalize_workspace($supportRow['handler_workspace'] ?? '') : '';

    if ($jobWorkspace === 'SWASIA' && $supportStatus === 'ACTIVE' && $supportHandler === 'OMOA') {
        return ['Sandy', 'SW Asia'];
    }
    return ordesk_goldsmith_actual_names($effectiveWorkspace);
}

function ga_actual_goldsmith_valid_for_job($jobWorkspace, $supportRow, $name) {
    $name = trim((string)$name);
    if ($name === '') return false;
    foreach (ga_actual_goldsmith_options_for_job($jobWorkspace, $supportRow) as $allowed) {
        if (strcasecmp($allowed, $name) === 0) return true;
    }
    return false;
}

function ga_actual_goldsmith_prompt_for_job($jobWorkspace, $supportRow) {
    $options = ga_actual_goldsmith_options_for_job($jobWorkspace, $supportRow);
    if (count($options) === 1) return 'Please choose ' . $options[0] . ' under Process Goldsmith.';
    return 'Please choose ' . implode(' or ', $options) . ' under Process Goldsmith.';
}

function ga_can_process_job($jobWorkspace, $supportRow, $isAdmin, $isStockTeam, $isBranchUser, $branch) {
    $jobWorkspace = ordesk_goldsmith_normalize_workspace($jobWorkspace);
    $branch = function_exists('ordesk_normalize_branch_code') ? ordesk_normalize_branch_code($branch) : strtoupper(trim((string)$branch));
    if (is_array($supportRow) && strtoupper(trim((string)($supportRow['status'] ?? ''))) === 'ACTIVE') {
        $origin = ordesk_goldsmith_normalize_workspace($supportRow['origin_workspace'] ?? '');
        $handler = ordesk_goldsmith_normalize_workspace($supportRow['handler_workspace'] ?? '');
        if ($origin === $jobWorkspace && $handler !== '') {
            if ($isAdmin) return true;
            if ($isBranchUser && $branch === $handler) return true;
            // While another workspace is handling the Job, the original workspace keeps view-only access.
            if ($isBranchUser && $branch === $origin) return false;
            return false;
        }
    }
    return ordesk_goldsmith_can_process($jobWorkspace, $isAdmin, $isStockTeam, $isBranchUser, $branch);
}

function ga_can_start_support($jobWorkspace, $supportRow, $isBranchUser, $branch) {
    $jobWorkspace = ordesk_goldsmith_normalize_workspace($jobWorkspace);
    $branch = function_exists('ordesk_normalize_branch_code') ? ordesk_normalize_branch_code($branch) : strtoupper(trim((string)$branch));
    return $isBranchUser && $branch === 'OMOA' && $jobWorkspace === 'SWASIA' && empty($supportRow);
}

function ga_support_action_label($ticketStatus, $actualGoldsmith, $startedAt) {
    $ticketStatus = strtoupper(trim((string)$ticketStatus));
    $hasProgress = $ticketStatus === 'IN_PROGRESS'
        || trim((string)$actualGoldsmith) !== ''
        || trim((string)$startedAt) !== '';
    return $hasProgress ? 'Take Over Job' : 'Handle Job';
}

function ga_support_job_can_be_claimed($ticketStatus) {
    return in_array(strtoupper(trim((string)$ticketStatus)), ['PENDING','IN_PROGRESS'], true);
}

function ga_support_can_release($supportRow, $ticketStatus, $actualGoldsmith, $startedAt, $isBranchUser, $branch) {
    if (!is_array($supportRow) || strtoupper(trim((string)($supportRow['status'] ?? ''))) !== 'ACTIVE') return false;
    $branch = function_exists('ordesk_normalize_branch_code') ? ordesk_normalize_branch_code($branch) : strtoupper(trim((string)$branch));
    if (!$isBranchUser || $branch !== ordesk_goldsmith_normalize_workspace($supportRow['handler_workspace'] ?? '')) return false;
    return strtoupper(trim((string)$ticketStatus)) === 'PENDING'
        && trim((string)$actualGoldsmith) === ''
        && trim((string)$startedAt) === '';
}

function ga_forward_reason_options() {
    return [
        "WORKLOAD_CAPACITY" => "Workload / Capacity",
        "REQUIRED_EXPERTISE" => "Required Goldsmith Expertise",
        "EQUIPMENT_FACILITY" => "Equipment / Facility Needed",
        "MANAGEMENT_INSTRUCTION" => "Management Instruction",
        "OTHER" => "Other",
    ];
}

function ga_forward_reason_label($code) {
    $code = strtoupper(trim((string)$code));
    $options = ga_forward_reason_options();
    return $options[$code] ?? "Other";
}

function ga_can_forward_workspace($workspace, $isAdmin, $isStockTeam, $isBranchUser, $branch) {
    // Forwarding is an operational Goldsmith action. System Admin remains oversight-only.
    if ($isAdmin) return false;
    $workspace = ordesk_goldsmith_normalize_workspace($workspace);
    $branch = function_exists('ordesk_normalize_branch_code')
        ? ordesk_normalize_branch_code($branch)
        : strtoupper(trim((string)$branch));
    if ($isStockTeam) return $workspace === 'OFJI';
    return $isBranchUser
        && in_array($branch, ['OFAR','OMOA','OBIC','SWASIA'], true)
        && $branch === $workspace;
}

function ga_parse_count_summary($summary) {
    $items = [];
    foreach (preg_split('/\s*,\s*/', trim((string)$summary)) as $part) {
        $part = trim((string)$part);
        if ($part === "") continue;
        $count = 1;
        $name = $part;
        if (preg_match('/^(.*?)\s*\((\d+)\)$/', $part, $match)) {
            $name = trim($match[1]);
            $count = max(1, intval($match[2]));
        }
        for ($i = 0; $i < $count; $i++) $items[] = $name;
    }
    return $items;
}

function ga_parse_services($job) {
    $rows = [];
    $breakdown = trim((string)($job["job_services_breakdown"] ?? ""));

    if ($breakdown !== "") {
        foreach (preg_split('/\r\n|\r|\n/', $breakdown) as $line) {
            $line = trim((string)$line);
            if ($line === "" || !preg_match('/^Item\s+(\d+)\s*-\s*(.*?)\s*-\s*(.+)$/i', $line, $match)) continue;
            $itemNo = max(1, intval($match[1]));
            $category = strtoupper(trim((string)$match[2]));
            $services = preg_split('/\s*\|\s*/', trim((string)$match[3]));
            $serviceSeq = 0;
            $occurrences = [];
            foreach ($services as $service) {
                $service = trim((string)$service);
                if ($service === "" || $service === "-") continue;
                $serviceSeq++;
                $normalized = strtoupper(preg_replace('/\s+/', ' ', $service));
                $occurrences[$normalized] = ($occurrences[$normalized] ?? 0) + 1;
                $rows[] = [
                    "item_no" => $itemNo,
                    "service_seq" => $serviceSeq,
                    "category" => $category,
                    "service" => $service,
                    "occurrence" => $occurrences[$normalized],
                ];
            }
        }
    }

    if (!empty($rows)) return $rows;

    $services = ga_parse_count_summary($job["items_description"] ?? "");
    $categories = ga_parse_count_summary($job["item_category"] ?? "");
    foreach ($services as $index => $service) {
        $rows[] = [
            "item_no" => $index + 1,
            "service_seq" => 1,
            "category" => strtoupper(trim((string)($categories[$index] ?? ($categories[0] ?? ($job["item_category"] ?? ""))))),
            "service" => trim((string)$service),
            "occurrence" => 1,
        ];
    }

    if (empty($rows)) {
        $rows[] = [
            "item_no" => 1,
            "service_seq" => 1,
            "category" => strtoupper(trim((string)($job["item_category"] ?? "GENERAL"))) ?: "GENERAL",
            "service" => trim((string)($job["jobs_description"] ?? "")) ?: "General Goldsmith Processing",
            "occurrence" => 1,
        ];
    }

    return $rows;
}

function ga_sync_jobs($conn, $scopeProcess = "") {
    if (!ga_table_exists($conn, "job_tickets")) return;

    $scopeProcess = ordesk_goldsmith_normalize_workspace($scopeProcess);
    $allowed = ordesk_goldsmith_workspaces();

    // Compatibility mapping from Patch 198 and older labels. No historical rows are deleted.
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = 'OFJI' WHERE UPPER(TRIM(COALESCE(goldsmith,''))) IN ('OGAL','STOCK CONTROL','STOCK_CONTROL','STOCK MANAGEMENT','STOCK MANAGEMENT / STOCK CONTROL','SW PROD','SW')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'OFJI' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OGAL','STOCK CONTROL','STOCK_CONTROL','STOCK MANAGEMENT','STOCK MANAGEMENT / STOCK CONTROL','SW PROD','SW')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'OBIC' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OUTSOURCE','OUTSOURCE OBIC','OUTSOURCE SUPPLIER')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'SWASIA' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('SW ASIA','SW-ASIA','SW ASIAN','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = 'SWASIA' WHERE UPPER(TRIM(COALESCE(goldsmith,''))) IN ('SW ASIA','SW-ASIA','SW ASIAN','SWASIA')");
    @mysqli_query($conn, "UPDATE goldsmith_accomplishments SET process_goldsmith = 'SWASIA' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('SW ASIA','SW-ASIA','SW ASIAN','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = UPPER(TRIM(goldsmith)) WHERE COALESCE(process_goldsmith,'') = '' AND UPPER(TRIM(COALESCE(goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = UPPER(TRIM(process_goldsmith)) WHERE COALESCE(goldsmith,'') = '' AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");
    @mysqli_query($conn, "UPDATE goldsmith_accomplishments SET process_goldsmith = 'OFJI' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OGAL','STOCK CONTROL','STOCK_CONTROL','STOCK MANAGEMENT','STOCK MANAGEMENT / STOCK CONTROL','SW PROD','SW')");
    @mysqli_query($conn, "UPDATE goldsmith_accomplishments SET process_goldsmith = 'OBIC' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OUTSOURCE','OUTSOURCE OBIC','OUTSOURCE SUPPLIER')");

    // PATCH 212: Deactivate stale Goldsmith rows created for raw Quotations.
    // History stays in the database, but it can no longer create a queue action.
    @mysqli_query($conn, "UPDATE goldsmith_accomplishments a
        JOIN job_tickets j ON j.id = a.job_id
        SET a.is_active = 0
        WHERE UPPER(COALESCE(j.job_no,'')) LIKE 'QTN-%'");

    if ($scopeProcess !== "") {
        $cleanupStmt = mysqli_prepare($conn, "UPDATE goldsmith_accomplishments a JOIN job_tickets j ON j.id = a.job_id SET a.is_active = 0 WHERE a.process_goldsmith = ? AND UPPER(TRIM(COALESCE(j.process_goldsmith,''))) <> ?");
        if ($cleanupStmt) {
            mysqli_stmt_bind_param($cleanupStmt, "ss", $scopeProcess, $scopeProcess);
            mysqli_stmt_execute($cleanupStmt);
            mysqli_stmt_close($cleanupStmt);
        }
    } else {
        mysqli_query($conn, "UPDATE goldsmith_accomplishments a LEFT JOIN job_tickets j ON j.id = a.job_id
            SET a.is_active = 0
            WHERE j.id IS NULL
               OR UPPER(TRIM(COALESCE(j.process_goldsmith,''))) NOT IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");
    }

    $placeholders = implode(",", array_fill(0, count($allowed), "?"));
    $sql = "SELECT id, job_no, ticket_type, request_branch, process_goldsmith, item_category, items_description, job_services_breakdown, jobs_description
            FROM job_tickets
            WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ($placeholders)
              AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
              AND NOT (COALESCE(ticket_type,'JOB') = 'QUOTATION' AND COALESCE(source_quotation_id,0) = 0 AND COALESCE(source_quotation_no,'') = '')
              AND COALESCE(status,'') NOT IN ('QTN_DRAFT','QTN_SENT_TO_SM','QTN_APPROVED','QTN_CLIENT_APPROVED','CANCELLED','REJECTED','QTN_DECLINED','QTN_CLIENT_DECLINED','QTN_CONVERTED')";
    $types = str_repeat("s", count($allowed));
    $params = $allowed;

    if ($scopeProcess !== "") {
        $sql .= " AND UPPER(TRIM(process_goldsmith)) = ?";
        $types .= "s";
        $params[] = $scopeProcess;
    }

    $jobs = ga_rows_prepared($conn, $sql, $types, ...$params);
    if (empty($jobs)) return;

    $deactivateStmt = mysqli_prepare($conn, "UPDATE goldsmith_accomplishments SET is_active = 0 WHERE job_id = ?");
    $upsertStmt = mysqli_prepare($conn, "INSERT INTO goldsmith_accomplishments
        (job_id, job_no, ticket_type, request_branch, process_goldsmith, service_key, item_no, service_seq, item_category, service_name, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE
            job_no = VALUES(job_no),
            ticket_type = VALUES(ticket_type),
            request_branch = VALUES(request_branch),
            process_goldsmith = VALUES(process_goldsmith),
            item_no = VALUES(item_no),
            service_seq = VALUES(service_seq),
            item_category = VALUES(item_category),
            service_name = VALUES(service_name),
            is_active = 1");

    if (!$deactivateStmt || !$upsertStmt) return;

    foreach ($jobs as $job) {
        $jobId = intval($job["id"] ?? 0);
        if ($jobId <= 0) continue;
        mysqli_stmt_bind_param($deactivateStmt, "i", $jobId);
        mysqli_stmt_execute($deactivateStmt);

        foreach (ga_parse_services($job) as $serviceRow) {
            $jobNo = trim((string)($job["job_no"] ?? ""));
            $ticketType = strtoupper(trim((string)($job["ticket_type"] ?? "JOB"))) ?: "JOB";
            $requestBranch = strtoupper(trim((string)($job["request_branch"] ?? "")));
            $process = ordesk_goldsmith_normalize_workspace($job["process_goldsmith"] ?? "");
            $itemNo = max(1, intval($serviceRow["item_no"] ?? 1));
            $serviceSeq = max(1, intval($serviceRow["service_seq"] ?? 1));
            $category = strtoupper(trim((string)($serviceRow["category"] ?? "")));
            $serviceName = trim((string)($serviceRow["service"] ?? ""));
            $occurrence = max(1, intval($serviceRow["occurrence"] ?? 1));
            if ($process === "" || $serviceName === "") continue;
            $serviceKey = hash("sha256", implode("|", [$itemNo, $category, strtoupper($serviceName), $occurrence]));
            mysqli_stmt_bind_param($upsertStmt, "isssssiiss", $jobId, $jobNo, $ticketType, $requestBranch, $process, $serviceKey, $itemNo, $serviceSeq, $category, $serviceName);
            mysqli_stmt_execute($upsertStmt);
        }
    }

    mysqli_stmt_close($deactivateStmt);
    mysqli_stmt_close($upsertStmt);
}

function ga_status_label($status) {
    $status = strtoupper(trim((string)$status));
    $options = ordesk_goldsmith_status_options();
    return $options[$status] ?? ($status !== "" ? ucwords(strtolower(str_replace("_", " ", $status))) : "Pending");
}

function ga_status_class($status) {
    $status = strtoupper(trim((string)$status));
    if ($status === "COMPLETED") return "green";
    if ($status === "IN_PROGRESS") return "blue";
    if (in_array($status, ["UNABLE_TO_COMPLETE", "CANCELLED"], true)) return "red";
    return "orange";
}

function ga_job_stage_editable($status) {
    return in_array(strtoupper(trim((string)$status)), ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS", "SM_RECEIVED", "JOBS_RECEIVED"], true);
}

function ga_date($value, $dateOnly = false) {
    $value = trim((string)$value);
    if ($value === "" || $value === "0000-00-00 00:00:00" || $value === "0000-00-00") return "-";
    $time = strtotime($value);
    return $time ? date($dateOnly ? "M d, Y" : "M d, Y h:i A", $time) : "-";
}

function ga_type_label($value) {
    $value = strtoupper(trim((string)$value));
    if ($value === "BACKJOB") return "BackJob";
    if ($value === "QUOTATION") return "Quotation";
    return "Job";
}

function ga_turnaround($startedAt, $completedAt) {
    $start = strtotime((string)$startedAt);
    $end = strtotime((string)$completedAt);
    if (!$start || !$end || $end < $start) return "-";
    $hours = round(($end - $start) / 3600, 1);
    if ($hours < 24) return $hours . " hr" . ($hours == 1.0 ? "" : "s");
    $days = floor($hours / 24);
    $remaining = round($hours - ($days * 24), 1);
    return $days . " day" . ($days === 1 ? "" : "s") . ($remaining > 0 ? " " . $remaining . " hrs" : "");
}

function ga_parse_services_blob($blob) {
    $services = [];
    foreach (explode("||", (string)$blob) as $part) {
        if ($part === "") continue;
        $pieces = explode("~", $part, 3);
        $services[] = [
            "item_no" => max(1, intval($pieces[0] ?? 1)),
            "category" => trim((string)($pieces[1] ?? "")),
            "service" => trim((string)($pieces[2] ?? "")),
        ];
    }
    return $services;
}


function ga_reconcile_cancelled_jobs($conn) {
    // PATCH 297: Older builds saved the Goldsmith result as Cancelled but left the
    // parent Job in an active processing stage. Heal only those stale active rows.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status='CANCELLED', updated_at=NOW()
        WHERE UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_'))='CANCELLED'
          AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')
          AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'");
}

ga_create_table($conn);
ga_create_transfer_table($conn);
ga_create_support_table($conn);
$syncScope = $isOgalViewer ? "OFJI" : (($isBranchUser && in_array($branch, $goldsmithBranches, true)) ? $branch : "");
if ($isOmoaSupportUser) {
    ga_sync_jobs($conn, "OMOA");
    ga_sync_jobs($conn, "SWASIA");
} else {
    ga_sync_jobs($conn, $syncScope);
}
ga_reconcile_cancelled_jobs($conn);

// PATCH 212 destination guard: stale notifications or bookmarks that send a
// QTN number here are redirected to the real Stock Control approval record.
$requestedSearch = trim((string)($_GET["search"] ?? ""));
if (($isStockTeam || $isAdmin) && preg_match('/^QTN-/i', $requestedSearch)) {
    $quotationTarget = ga_row_prepared($conn, "SELECT id, status FROM job_tickets WHERE UPPER(job_no) = UPPER(?) AND UPPER(job_no) LIKE 'QTN-%' LIMIT 1", "s", $requestedSearch);
    if ($quotationTarget) {
        $quotationStatus = strtoupper(trim((string)($quotationTarget["status"] ?? "")));
        $quotationMode = in_array($quotationStatus, ["QTN_SENT_TO_SM", "FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS", "FOR_BILLING"], true) ? "pending" : "history";
        header("Location: jobs_ticketing.php?mode=" . urlencode($quotationMode) . "&ticket_type=quotation&job_id=" . intval($quotationTarget["id"]));
        exit;
    }
}


if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "start_support_handling") {
    if (!$canOpenProcessing) ordesk_forbidden("Your account does not have Goldsmith processing access.");
    $jobId = intval($_POST['job_id'] ?? 0);
    $returnQuery = trim((string)($_POST['return_query'] ?? ''));
    $redirectUrl = 'goldsmith_accomplishments.php' . ($returnQuery !== '' ? '?' . $returnQuery : '');

    mysqli_begin_transaction($conn);
    try {
        $record = ga_row_prepared($conn, "SELECT * FROM job_tickets WHERE id = ? LIMIT 1 FOR UPDATE", 'i', $jobId);
        if (!$record) throw new Exception('Job ticket was not found.');
        $workspace = ordesk_goldsmith_normalize_workspace($record['process_goldsmith'] ?? $record['goldsmith'] ?? '');
        $activeSupport = ga_active_support($conn, $jobId, true);
        if (!ga_can_start_support($workspace, $activeSupport, $isBranchUser, $branch)) {
            if ($activeSupport && ordesk_goldsmith_normalize_workspace($activeSupport['handler_workspace'] ?? '') === 'OMOA') {
                throw new Exception('OMOA is already handling this Job.');
            }
            throw new Exception('Only OMOA can start handling an available SW Asia Job.');
        }
        if (!ga_job_stage_editable($record['status'] ?? '') || !empty($record['goldsmith_completion_date'] ?? null)) {
            throw new Exception('This Job is no longer available for Goldsmith handling.');
        }
        $snapshot = ga_row_prepared($conn, "SELECT MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith, MIN(started_at) AS started_at, CASE WHEN COUNT(*) > 0 AND SUM(accomplishment_status='COMPLETED')=COUNT(*) THEN 'COMPLETED' WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED'))>0 THEN 'IN_PROGRESS' WHEN SUM(accomplishment_status IN ('UNABLE_TO_COMPLETE','CANCELLED'))>0 THEN 'ATTENTION' ELSE 'PENDING' END AS ticket_status FROM goldsmith_accomplishments WHERE job_id=? AND is_active=1", 'i', $jobId) ?: [];
        $snapshotStatus = strtoupper(trim((string)($snapshot['ticket_status'] ?? 'PENDING')));
        if (!ga_support_job_can_be_claimed($snapshotStatus)) {
            throw new Exception('This SW Asia Job is no longer available for OMOA processing.');
        }
        $supportActionLabel = ga_support_action_label($snapshotStatus, $snapshot['actual_goldsmith'] ?? '', $snapshot['started_at'] ?? '');
        $isTakeOver = $supportActionLabel === 'Take Over Job';
        $jobNo = trim((string)($record['job_no'] ?? ''));
        $actorName = $fullName !== '' ? $fullName : $email;
        $stmt = mysqli_prepare($conn, "INSERT INTO job_goldsmith_support_sessions (job_id,job_no,origin_workspace,handler_workspace,status,handled_by_id,handled_by_name,handled_by_email,handled_at) VALUES (?,?,'SWASIA','OMOA','ACTIVE',?,?,?,NOW())");
        if (!$stmt) throw new Exception(mysqli_error($conn));
        mysqli_stmt_bind_param($stmt, 'isiss', $jobId, $jobNo, $userId, $actorName, $email);
        if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);

        if (ga_table_exists($conn, 'job_ticket_logs')) {
            $details = $isTakeOver
                ? 'OMOA took over Goldsmith processing for this SW Asia Job. The original SW Asia assignment stays unchanged.'
                : 'OMOA started handling this SW Asia Job. The original SW Asia assignment stays unchanged.';
            $logAction = $isTakeOver ? 'GOLDSMITH_SUPPORT_TAKEOVER' : 'GOLDSMITH_SUPPORT_STARTED';
            $log = mysqli_prepare($conn, "INSERT INTO job_ticket_logs (job_id,job_no,action,old_status,new_status,details,user_id,user_email) VALUES (?,?,?, ?, ?, ?, ?, ?)");
            if ($log) {
                $parent = strtoupper(trim((string)($record['status'] ?? 'FOR_GOLDSMITH')));
                mysqli_stmt_bind_param($log, 'isssssis', $jobId, $jobNo, $logAction, $parent, $parent, $details, $userId, $email);
                mysqli_stmt_execute($log);
                mysqli_stmt_close($log);
            }
        }
        // Touch the Job so live page/notification revisions refresh immediately.
        $touch = mysqli_prepare($conn, "UPDATE job_tickets SET updated_by=?, updated_by_email=?, updated_at=NOW() WHERE id=?");
        if ($touch) { mysqli_stmt_bind_param($touch, 'isi', $userId, $email, $jobId); mysqli_stmt_execute($touch); mysqli_stmt_close($touch); }
        mysqli_commit($conn);
        ga_flash('success', $jobNo . ($isTakeOver ? ' is now handled by OMOA. Continue Goldsmith processing from this Job.' : ' is now handled by OMOA. You can start Goldsmith processing.'));
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        ga_flash('error', 'Unable to handle Job: ' . $error->getMessage());
    }
    header('Location: ' . $redirectUrl);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "release_support_handling") {
    if (!$canOpenProcessing) ordesk_forbidden("Your account does not have Goldsmith processing access.");
    $jobId = intval($_POST['job_id'] ?? 0);
    $reasonCode = strtoupper(trim((string)($_POST['release_reason'] ?? '')));
    $releaseRemarks = trim((string)($_POST['release_remarks'] ?? ''));
    $returnQuery = trim((string)($_POST['return_query'] ?? ''));
    $redirectUrl = 'goldsmith_accomplishments.php' . ($returnQuery !== '' ? '?' . $returnQuery : '');
    $reasons = ga_support_release_reason_options();
    if (!array_key_exists($reasonCode, $reasons)) {
        ga_flash('error', 'Please select why this Job is being released.');
        header('Location: ' . $redirectUrl); exit;
    }
    if ($reasonCode === 'OTHER' && $releaseRemarks === '') {
        ga_flash('error', 'Please add a short note when the reason is Other.');
        header('Location: ' . $redirectUrl); exit;
    }
    if (strlen($releaseRemarks) > 500) $releaseRemarks = substr($releaseRemarks, 0, 500);

    mysqli_begin_transaction($conn);
    try {
        $record = ga_row_prepared($conn, "SELECT * FROM job_tickets WHERE id=? LIMIT 1 FOR UPDATE", 'i', $jobId);
        if (!$record) throw new Exception('Job ticket was not found.');
        $support = ga_active_support($conn, $jobId, true);
        if (!$support || ordesk_goldsmith_normalize_workspace($support['handler_workspace'] ?? '') !== 'OMOA' || !$isBranchUser || $branch !== 'OMOA') {
            throw new Exception('Only OMOA can release a Job it is currently handling.');
        }
        $snapshot = ga_row_prepared($conn, "SELECT MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith, MIN(started_at) AS started_at, CASE WHEN COUNT(*) > 0 AND SUM(accomplishment_status='COMPLETED')=COUNT(*) THEN 'COMPLETED' WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED'))>0 THEN 'IN_PROGRESS' WHEN SUM(accomplishment_status IN ('UNABLE_TO_COMPLETE','CANCELLED'))>0 THEN 'ATTENTION' ELSE 'PENDING' END AS ticket_status FROM goldsmith_accomplishments WHERE job_id=? AND is_active=1", 'i', $jobId) ?: [];
        if (!ga_support_can_release($support, $snapshot['ticket_status'] ?? 'PENDING', $snapshot['actual_goldsmith'] ?? '', $snapshot['started_at'] ?? '', $isBranchUser, $branch)) {
            throw new Exception('This Job can no longer be released because Goldsmith processing already started.');
        }
        $reasonLabel = $reasons[$reasonCode];
        $actorName = $fullName !== '' ? $fullName : $email;
        $sessionId = intval($support['id'] ?? 0);
        $stmt = mysqli_prepare($conn, "UPDATE job_goldsmith_support_sessions SET status='RELEASED', released_by_id=?, released_by_name=?, released_by_email=?, release_reason_code=?, release_reason_label=?, release_remarks=?, released_at=NOW() WHERE id=? AND status='ACTIVE'");
        if (!$stmt) throw new Exception(mysqli_error($conn));
        mysqli_stmt_bind_param($stmt, 'isssssi', $userId, $actorName, $email, $reasonCode, $reasonLabel, $releaseRemarks, $sessionId);
        if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        $jobNo = trim((string)($record['job_no'] ?? ''));
        if (ga_table_exists($conn, 'job_ticket_logs')) {
            $details = 'OMOA released this Job back to SW Asia. Reason: ' . $reasonLabel . ($releaseRemarks !== '' ? '. Note: ' . $releaseRemarks : '');
            $log = mysqli_prepare($conn, "INSERT INTO job_ticket_logs (job_id,job_no,action,old_status,new_status,details,user_id,user_email) VALUES (?,?,'GOLDSMITH_SUPPORT_RELEASED',?, ?, ?, ?, ?)");
            if ($log) {
                $parent = strtoupper(trim((string)($record['status'] ?? 'FOR_GOLDSMITH')));
                mysqli_stmt_bind_param($log, 'issssis', $jobId, $jobNo, $parent, $parent, $details, $userId, $email);
                mysqli_stmt_execute($log); mysqli_stmt_close($log);
            }
        }
        $touch = mysqli_prepare($conn, "UPDATE job_tickets SET updated_by=?, updated_by_email=?, updated_at=NOW() WHERE id=?");
        if ($touch) { mysqli_stmt_bind_param($touch, 'isi', $userId, $email, $jobId); mysqli_stmt_execute($touch); mysqli_stmt_close($touch); }
        mysqli_commit($conn);
        ga_flash('success', $jobNo . ' was released back to SW Asia.');
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        ga_flash('error', 'Unable to release Job: ' . $error->getMessage());
    }
    header('Location: ' . $redirectUrl);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "forward_goldsmith_job") {
    if (!$canOpenProcessing) ordesk_forbidden("Your account does not have Goldsmith processing access.");

    $jobId = intval($_POST["job_id"] ?? 0);
    $targetWorkspace = ordesk_goldsmith_normalize_workspace($_POST["forward_to"] ?? "");
    $reasonCode = strtoupper(trim((string)($_POST["forward_reason"] ?? "")));
    $forwardRemarks = trim((string)($_POST["forward_remarks"] ?? ""));
    $returnQuery = trim((string)($_POST["return_query"] ?? ""));
    $redirectUrl = ga_post_redirect_url($jobId, $returnQuery);
    $reasonOptions = ga_forward_reason_options();

    if ($jobId <= 0 || $targetWorkspace === "" || !in_array($targetWorkspace, $processGoldsmithOptions, true)) {
        ga_flash("error", "Please select a valid Goldsmith workspace to forward this Job.");
        header("Location: " . $redirectUrl);
        exit;
    }
    if (!array_key_exists($reasonCode, $reasonOptions)) {
        ga_flash("error", "Please select why this Job is being forwarded.");
        header("Location: " . $redirectUrl);
        exit;
    }
    if ($reasonCode === "OTHER" && $forwardRemarks === "") {
        ga_flash("error", "Please add a short remark when the forwarding reason is Other.");
        header("Location: " . $redirectUrl);
        exit;
    }
    if (strlen($forwardRemarks) > 500) $forwardRemarks = substr($forwardRemarks, 0, 500);

    mysqli_begin_transaction($conn);
    try {
        $record = ga_row_prepared($conn, "SELECT * FROM job_tickets WHERE id = ? LIMIT 1 FOR UPDATE", "i", $jobId);
        if (!$record) throw new Exception("Job ticket was not found.");

        $isRawQuotation = strpos(strtoupper(trim((string)($record["job_no"] ?? ""))), "QTN-") === 0
            || (strtoupper(trim((string)($record["ticket_type"] ?? ""))) === "QUOTATION"
                && intval($record["source_quotation_id"] ?? 0) <= 0
                && trim((string)($record["source_quotation_no"] ?? "")) === "");
        if ($isRawQuotation) throw new Exception("Quotation records cannot be forwarded through Goldsmith Processing.");

        $currentWorkspace = ordesk_goldsmith_normalize_workspace($record["process_goldsmith"] ?? $record["goldsmith"] ?? "");
        if ($currentWorkspace === "") throw new Exception("This Job does not have a valid current Goldsmith workspace.");
        $activeSupport = ga_active_support($conn, $jobId, true);
        if ($activeSupport) {
            throw new Exception("This Job is currently handled by " . ordesk_goldsmith_workspace_label($activeSupport["handler_workspace"] ?? "") . " and cannot be forwarded until that handling is completed.");
        }
        if (!ga_can_forward_workspace($currentWorkspace, $isAdmin, $isStockTeam, $isBranchUser, $branch)) {
            throw new Exception("Only the current Goldsmith workspace can forward this Job.");
        }
        if ($targetWorkspace === $currentWorkspace) throw new Exception("Choose a different Goldsmith workspace.");
        if (!ga_job_stage_editable($record["status"] ?? "")
            || !empty($record["goldsmith_completion_date"] ?? null)
            || strtoupper(trim((string)($record["jobs_status_goldsmith"] ?? ""))) === "COMPLETED") {
            throw new Exception("This Job already moved beyond active Goldsmith Processing and can no longer be forwarded.");
        }

        $snapshot = ga_row_prepared($conn, "SELECT
                MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith,
                MIN(started_at) AS started_at,
                MAX(completed_at) AS completed_at,
                MAX(accomplishment_remarks) AS accomplishment_remarks,
                CASE
                    WHEN SUM(accomplishment_status = 'CANCELLED') > 0 THEN 'CANCELLED'
                    WHEN SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') > 0 THEN 'UNABLE_TO_COMPLETE'
                    WHEN COUNT(*) > 0 AND SUM(accomplishment_status = 'COMPLETED') = COUNT(*) THEN 'COMPLETED'
                    WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED')) > 0 THEN 'IN_PROGRESS'
                    ELSE 'PENDING'
                END AS current_status
            FROM goldsmith_accomplishments WHERE job_id = ? AND is_active = 1", "i", $jobId) ?: [];

        if (strtoupper(trim((string)($snapshot["current_status"] ?? "PENDING"))) === "COMPLETED") {
            throw new Exception("Completed Goldsmith work cannot be forwarded.");
        }

        $reasonLabel = $reasonOptions[$reasonCode];
        $jobNo = trim((string)($record["job_no"] ?? ""));
        $actorName = $fullName !== "" ? $fullName : $email;
        $oldParentStatus = strtoupper(trim((string)($record["status"] ?? "FOR_GOLDSMITH")));

        $transferStmt = mysqli_prepare($conn, "INSERT INTO job_goldsmith_transfers
            (job_id, job_no, from_workspace, to_workspace, reason_code, reason_label, remarks,
             from_actual_goldsmith, from_goldsmith_status, from_started_at, from_completed_at,
             from_release_raw_material, from_workspace_remarks,
             forwarded_by_id, forwarded_by_name, forwarded_by_email, forwarded_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
        if (!$transferStmt) throw new Exception(mysqli_error($conn));
        $fromActual = trim((string)($snapshot["actual_goldsmith"] ?? ""));
        $fromStatus = strtoupper(trim((string)($snapshot["current_status"] ?? "PENDING")));
        $fromStarted = $snapshot["started_at"] ?? null;
        $fromCompleted = $snapshot["completed_at"] ?? null;
        $fromRelease = trim((string)($record["release_raw_material"] ?? ""));
        $fromRemarks = trim((string)($record["sm_remarks"] ?? ($snapshot["accomplishment_remarks"] ?? "")));
        mysqli_stmt_bind_param($transferStmt, "issssssssssssiss", $jobId, $jobNo, $currentWorkspace, $targetWorkspace, $reasonCode, $reasonLabel, $forwardRemarks, $fromActual, $fromStatus, $fromStarted, $fromCompleted, $fromRelease, $fromRemarks, $userId, $actorName, $email);
        if (!mysqli_stmt_execute($transferStmt)) throw new Exception(mysqli_stmt_error($transferStmt));
        mysqli_stmt_close($transferStmt);

        $resetRows = mysqli_prepare($conn, "UPDATE goldsmith_accomplishments
            SET process_goldsmith = ?, goldsmith_name = NULL, accomplishment_status = 'PENDING',
                started_at = NULL, completed_at = NULL, accomplishment_remarks = NULL,
                updated_by_id = ?, updated_by_name = ?, updated_by_email = ?
            WHERE job_id = ? AND is_active = 1");
        if (!$resetRows) throw new Exception(mysqli_error($conn));
        mysqli_stmt_bind_param($resetRows, "sissi", $targetWorkspace, $userId, $actorName, $email, $jobId);
        if (!mysqli_stmt_execute($resetRows)) throw new Exception(mysqli_stmt_error($resetRows));
        mysqli_stmt_close($resetRows);

        // Preserve the original selected Goldsmith in `goldsmith`; `process_goldsmith`
        // is the current operational owner and changes as the route moves.
        $updateJob = mysqli_prepare($conn, "UPDATE job_tickets
            SET process_goldsmith = ?, status = 'FOR_GOLDSMITH', jobs_status_goldsmith = 'Pending',
                goldsmith_completion_date = NULL, release_raw_material = NULL, sm_remarks = '',
                updated_by = ?, updated_by_email = ?
            WHERE id = ?");
        if (!$updateJob) throw new Exception(mysqli_error($conn));
        mysqli_stmt_bind_param($updateJob, "sisi", $targetWorkspace, $userId, $email, $jobId);
        if (!mysqli_stmt_execute($updateJob)) throw new Exception(mysqli_stmt_error($updateJob));
        mysqli_stmt_close($updateJob);

        if (ga_table_exists($conn, "job_ticket_logs")) {
            $details = "Goldsmith Job forwarded from " . ordesk_goldsmith_workspace_label($currentWorkspace)
                . " to " . ordesk_goldsmith_workspace_label($targetWorkspace)
                . ". Reason: " . $reasonLabel
                . ($forwardRemarks !== "" ? ". Remark: " . $forwardRemarks : "")
                . ". Same Job No., payment, attachments, and Branch ownership were preserved.";
            $logStmt = mysqli_prepare($conn, "INSERT INTO job_ticket_logs (job_id, job_no, action, old_status, new_status, details, user_id, user_email) VALUES (?, ?, 'GOLDSMITH_FORWARDED', ?, 'FOR_GOLDSMITH', ?, ?, ?)");
            if ($logStmt) {
                mysqli_stmt_bind_param($logStmt, "isssis", $jobId, $jobNo, $oldParentStatus, $details, $userId, $email);
                if (!mysqli_stmt_execute($logStmt)) throw new Exception(mysqli_stmt_error($logStmt));
                mysqli_stmt_close($logStmt);
            }
        }

        mysqli_commit($conn);
        ga_flash("success", $jobNo . " forwarded to " . ordesk_goldsmith_workspace_label($targetWorkspace) . ". The same Job No. and complete history were preserved.");
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        ga_flash("error", "Unable to forward Job: " . $error->getMessage());
    }

    header("Location: " . $redirectUrl);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update_ticket_processing") {
    if (!$canOpenProcessing) ordesk_forbidden("Your account does not have Goldsmith processing access.");

    $jobId = intval($_POST["job_id"] ?? 0);
    $actualGoldsmith = trim((string)($_POST["actual_goldsmith"] ?? ""));
    $newStatus = strtoupper(trim((string)($_POST["goldsmith_status"] ?? "PENDING")));
    $releaseRawMaterial = trim((string)($_POST["release_raw_material"] ?? ""));
    $remarks = trim((string)($_POST["workspace_remarks"] ?? ""));
    $returnQuery = trim((string)($_POST["return_query"] ?? ""));
    $redirectUrl = ga_post_redirect_url($jobId, $returnQuery);

    if ($jobId <= 0 || !array_key_exists($newStatus, $statusOptions)) {
        ga_flash("error", "Please select a valid Goldsmith ticket and status.");
        header("Location: " . $redirectUrl);
        exit;
    }

    $record = ga_row_prepared($conn, "SELECT j.*, a.actual_goldsmith, a.current_status, a.started_at AS ticket_started_at, a.completed_at AS ticket_completed_at
        FROM job_tickets j
        JOIN (
            SELECT job_id,
                MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith,
                MIN(started_at) AS started_at,
                MAX(completed_at) AS completed_at,
                CASE
                    WHEN SUM(accomplishment_status = 'CANCELLED') > 0 THEN 'CANCELLED'
                    WHEN SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') > 0 THEN 'UNABLE_TO_COMPLETE'
                    WHEN COUNT(*) > 0 AND SUM(accomplishment_status = 'COMPLETED') = COUNT(*) THEN 'COMPLETED'
                    WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED')) > 0 THEN 'IN_PROGRESS'
                    ELSE 'PENDING'
                END AS current_status
            FROM goldsmith_accomplishments
            WHERE is_active = 1
            GROUP BY job_id
        ) a ON a.job_id = j.id
        WHERE j.id = ? LIMIT 1", "i", $jobId);

    if (!$record) {
        ga_flash("error", "Goldsmith ticket was not found or is no longer active.");
        header("Location: " . $redirectUrl);
        exit;
    }

    $isRawQuotation = strpos(strtoupper(trim((string)($record["job_no"] ?? ""))), "QTN-") === 0
        || (strtoupper(trim((string)($record["ticket_type"] ?? ""))) === "QUOTATION"
            && intval($record["source_quotation_id"] ?? 0) <= 0
            && trim((string)($record["source_quotation_no"] ?? "")) === "");
    if ($isRawQuotation) {
        ga_flash("error", "Quotation records must be reviewed in Stock Control Approval, not Goldsmith Processing.");
        header("Location: jobs_ticketing.php?mode=pending&ticket_type=quotation&job_id=" . $jobId);
        exit;
    }

    $workspace = ordesk_goldsmith_normalize_workspace($record["process_goldsmith"] ?? $record["goldsmith"] ?? "");
    $activeSupport = ga_active_support($conn, $jobId, false);
    $effectiveWorkspace = ga_support_effective_workspace($workspace, $activeSupport);
    if (!ga_can_process_job($workspace, $activeSupport, $isAdmin, $isStockTeam, $isBranchUser, $branch)) {
        ordesk_forbidden("This Job is currently view-only for your workspace.");
    }
    if (!ga_job_stage_editable($record["status"] ?? "")) {
        ga_flash("error", "This ticket already moved beyond Goldsmith Processing and is now view-only.");
        header("Location: " . $redirectUrl);
        exit;
    }
    if (!ga_actual_goldsmith_valid_for_job($workspace, $activeSupport, $actualGoldsmith)) {
        ga_flash("error", ga_actual_goldsmith_prompt_for_job($workspace, $activeSupport));
        header("Location: " . $redirectUrl);
        exit;
    }
    if (in_array($newStatus, ["UNABLE_TO_COMPLETE", "CANCELLED"], true) && $remarks === "") {
        ga_flash("error", "Remarks are required when the Goldsmith status is Unable to Complete or Cancelled.");
        header("Location: " . $redirectUrl);
        exit;
    }
    // PATCH 220: Billing verification no longer blocks Goldsmith completion.
    // Payment clearance is still required before Branch client release.
    $partialPaymentStage = strtoupper(trim((string)($record["partial_payment_stage"] ?? "")));

    $oldStatus = strtoupper(trim((string)($record["current_status"] ?? "PENDING")));
    $oldParentStatus = strtoupper(trim((string)($record["status"] ?? "FOR_GOLDSMITH")));
    $startedAt = $record["ticket_started_at"] ?? null;
    $completedAt = $record["ticket_completed_at"] ?? null;
    $now = date("Y-m-d H:i:s");
    $completionDate = null;
    $parentStatus = "FOR_GOLDSMITH";
    $billingStatus = trim((string)($record["billing_status"] ?? ""));
    $billingDate = $record["billing_date"] ?? null;
    $billingCheckedBy = trim((string)($record["billing_checked_by"] ?? ""));
    $nextPartialPaymentStage = $partialPaymentStage;
    $recordTicketType = strtoupper(trim((string)($record["ticket_type"] ?? "JOB")));
    $recordPaymentStatus = strtoupper(trim((string)($record["payment_status"] ?? "")));
    $recordChargeType = strtoupper(trim((string)($record["backjob_charge_type"] ?? "")));
    $isNoChargeBackJob = $recordTicketType === "BACKJOB"
        && ($recordChargeType === "WITHOUT_CHARGE" || in_array($recordPaymentStatus, ["NO CHARGE / WARRANTY", "NO CHARGE", "WARRANTY"], true));
    $isRegularPartialPayment = $recordTicketType !== "QUOTATION"
        && $partialPaymentStage !== "";

    if ($newStatus === "PENDING") {
        $startedAt = null;
        $completedAt = null;
    } elseif ($newStatus === "IN_PROGRESS") {
        if (empty($startedAt)) $startedAt = $now;
        $completedAt = null;
        $parentStatus = "IN_GOLDSMITH_PROCESS";
    } elseif ($newStatus === "COMPLETED") {
        if (empty($startedAt)) $startedAt = $now;
        $completedAt = $now;
        $completionDate = date("Y-m-d");
        // Final routing is recalculated from a locked, current job row inside
        // the transaction below so a simultaneous Billing action is not lost.
    } elseif ($newStatus === "CANCELLED") {
        // PATCH 297: Cancelled is a terminal Job outcome, not an active Goldsmith problem.
        // Keep the accomplishment/audit rows for history, but move the parent Job out of
        // every active Goldsmith queue so users do not keep seeing or processing it.
        if (empty($startedAt)) $startedAt = $now;
        $completedAt = null;
        $completionDate = null;
        $parentStatus = "CANCELLED";
    } else {
        if (empty($startedAt)) $startedAt = $now;
        $completedAt = null;
        $parentStatus = "IN_GOLDSMITH_PROCESS";
    }

    $paymentRecordLabel = strtoupper(trim((string)($record["ticket_type"] ?? "JOB"))) === "BACKJOB" ? "BackJob" : "Job";

    mysqli_begin_transaction($conn);
    try {
        $lockedSupport = ga_active_support($conn, $jobId, true);
        if (!ga_can_process_job($workspace, $lockedSupport, $isAdmin, $isStockTeam, $isBranchUser, $branch)) {
            throw new Exception("This Job is no longer available for processing in your workspace.");
        }
        $effectiveWorkspace = ga_support_effective_workspace($workspace, $lockedSupport);
        if (!ga_actual_goldsmith_valid_for_job($workspace, $lockedSupport, $actualGoldsmith)) {
            throw new Exception(ga_actual_goldsmith_prompt_for_job($workspace, $lockedSupport));
        }
        if ($newStatus === "COMPLETED") {
            $latestJob = ga_row_prepared($conn, "SELECT ticket_type, payment_status, balance, billing_status, billing_date, billing_checked_by, partial_payment_stage, backjob_charge_type
                FROM job_tickets WHERE id = ? LIMIT 1 FOR UPDATE", "i", $jobId);
            if (!$latestJob) throw new Exception("The job ticket is no longer available.");

            $recordTicketType = strtoupper(trim((string)($latestJob["ticket_type"] ?? "JOB")));
            $recordPaymentStatus = strtoupper(trim((string)($latestJob["payment_status"] ?? "")));
            $recordChargeType = strtoupper(trim((string)($latestJob["backjob_charge_type"] ?? "")));
            $partialPaymentStage = strtoupper(trim((string)($latestJob["partial_payment_stage"] ?? "")));
            $nextPartialPaymentStage = $partialPaymentStage;
            $balanceNow = max(0, floatval($latestJob["balance"] ?? 0));
            $billingStatus = trim((string)($latestJob["billing_status"] ?? ""));
            $billingDate = $latestJob["billing_date"] ?? null;
            $billingCheckedBy = trim((string)($latestJob["billing_checked_by"] ?? ""));
            $billingApproved = !empty($billingDate);
            $isNoChargeBackJob = $recordTicketType === "BACKJOB"
                && ($recordChargeType === "WITHOUT_CHARGE" || in_array($recordPaymentStatus, ["NO CHARGE / WARRANTY", "NO CHARGE", "WARRANTY"], true));
            $isRegularPartialPayment = $recordTicketType !== "QUOTATION" && $partialPaymentStage !== "";
            $paymentNeedsFollowup = in_array($recordPaymentStatus, ["", "PENDING PAYMENT", "PARTIAL PAYMENT", "PARTIAL", "FOR COLLECTION", "FOR VERIFICATION", "UNPAID"], true);

            if ($isNoChargeBackJob) {
                // No payment exists to verify, so Billing is skipped.
                $parentStatus = "FOR_BRANCH_RELEASE";
                $billingStatus = "NO CHARGE / WARRANTY";
                $billingDate = $now;
                $billingCheckedBy = "System - No Charge";
                $nextPartialPaymentStage = "READY_FOR_BRANCH_RELEASE";
            } elseif ($isRegularPartialPayment && $partialPaymentStage === "FIRST_PAYMENT_VERIFICATION") {
                // Goldsmith may finish first. Keep the first-payment Billing action alive.
                // Billing approval will then route the completed record to Branch final payment.
                $parentStatus = "FOR_BILLING";
                if ($billingStatus === "") $billingStatus = "FOR VERIFICATION";
                $nextPartialPaymentStage = "FIRST_PAYMENT_VERIFICATION";
            } elseif ($isRegularPartialPayment && $balanceNow > 0) {
                // First payment was already checked (or this is a charged BackJob with
                // no payment yet). Goldsmith completion sends it to Branch collection.
                $parentStatus = "WAITING_FINAL_PAYMENT";
                $billingStatus = "WAITING FOR BRANCH PAYMENT";
                $nextPartialPaymentStage = "WAITING_FINAL_PAYMENT";
            } elseif ($billingApproved && $balanceNow <= 0) {
                // Both independent requirements are complete.
                $parentStatus = "FOR_BRANCH_RELEASE";
                if ($billingStatus === "") $billingStatus = $recordPaymentStatus !== "" ? $recordPaymentStatus : "PAYMENT VERIFIED";
                if ($nextPartialPaymentStage !== "") $nextPartialPaymentStage = "READY_FOR_BRANCH_RELEASE";
            } elseif ($balanceNow > 0 && $paymentNeedsFollowup) {
                $parentStatus = "WAITING_FINAL_PAYMENT";
                $billingStatus = "WAITING FOR BRANCH PAYMENT";
                if ($nextPartialPaymentStage !== "") $nextPartialPaymentStage = "WAITING_FINAL_PAYMENT";
            } else {
                // Goldsmith is done, but payment still needs Billing approval/correction.
                // Preserve the current Billing label (including PAYMENT NEEDS FIX).
                $parentStatus = "FOR_BILLING";
                if ($billingStatus === "") $billingStatus = "FOR VERIFICATION";
            }
        }

        $updateRows = mysqli_prepare($conn, "UPDATE goldsmith_accomplishments
            SET goldsmith_name = ?, accomplishment_status = ?, started_at = ?, completed_at = ?, accomplishment_remarks = ?,
                updated_by_id = ?, updated_by_name = ?, updated_by_email = ?
            WHERE job_id = ? AND is_active = 1");
        if (!$updateRows) throw new Exception(mysqli_error($conn));
        mysqli_stmt_bind_param($updateRows, "sssssissi", $actualGoldsmith, $newStatus, $startedAt, $completedAt, $remarks, $userId, $fullName, $email, $jobId);
        if (!mysqli_stmt_execute($updateRows)) throw new Exception(mysqli_stmt_error($updateRows));
        mysqli_stmt_close($updateRows);

        $statusLabel = ga_status_label($newStatus);
        if ($newStatus === "COMPLETED") {
            // Completion records the Goldsmith result and routes from the latest locked
            // payment state. Client release still requires Billing clearance.
            $updateJob = mysqli_prepare($conn, "UPDATE job_tickets
                SET status = ?, jobs_status_goldsmith = ?, goldsmith_completion_date = ?,
                    release_raw_material = ?, sm_remarks = ?, billing_status = ?, partial_payment_stage = NULLIF(?, ''),
                    billing_date = ?, billing_checked_by = NULLIF(?, ''),
                    updated_by = ?, updated_by_email = ?
                WHERE id = ?");
            if (!$updateJob) throw new Exception(mysqli_error($conn));
            mysqli_stmt_bind_param($updateJob, "sssssssssisi", $parentStatus, $statusLabel, $completionDate, $releaseRawMaterial, $remarks, $billingStatus, $nextPartialPaymentStage, $billingDate, $billingCheckedBy, $userId, $email, $jobId);
        } else {
            // PATCH 218 safety: normal Goldsmith progress must never overwrite a Billing
            // approval/return that may happen at the same time in the parallel workflow.
            $updateJob = mysqli_prepare($conn, "UPDATE job_tickets
                SET status = ?, jobs_status_goldsmith = ?, goldsmith_completion_date = ?,
                    release_raw_material = ?, sm_remarks = ?, updated_by = ?, updated_by_email = ?
                WHERE id = ?");
            if (!$updateJob) throw new Exception(mysqli_error($conn));
            mysqli_stmt_bind_param($updateJob, "sssssisi", $parentStatus, $statusLabel, $completionDate, $releaseRawMaterial, $remarks, $userId, $email, $jobId);
        }
        if (!mysqli_stmt_execute($updateJob)) throw new Exception(mysqli_stmt_error($updateJob));
        mysqli_stmt_close($updateJob);

        if ($newStatus === "COMPLETED" && is_array($lockedSupport) && strtoupper(trim((string)($lockedSupport["status"] ?? ""))) === "ACTIVE") {
            $supportId = intval($lockedSupport["id"] ?? 0);
            $supportDone = mysqli_prepare($conn, "UPDATE job_goldsmith_support_sessions SET status='COMPLETED', completed_at=NOW() WHERE id=? AND status='ACTIVE'");
            if ($supportDone) { mysqli_stmt_bind_param($supportDone, "i", $supportId); mysqli_stmt_execute($supportDone); mysqli_stmt_close($supportDone); }
        } elseif ($newStatus === "CANCELLED" && is_array($lockedSupport) && strtoupper(trim((string)($lockedSupport["status"] ?? ""))) === "ACTIVE") {
            // A cancelled Job must not leave an OMOA/SW Asia support session looking active.
            $supportId = intval($lockedSupport["id"] ?? 0);
            $supportCancelled = mysqli_prepare($conn, "UPDATE job_goldsmith_support_sessions SET status='RELEASED', release_reason_code='JOB_CANCELLED', release_reason_label='Job Cancelled', release_remarks=?, released_by_id=?, released_by_name=?, released_by_email=?, released_at=NOW() WHERE id=? AND status='ACTIVE'");
            if ($supportCancelled) {
                $supportCancelRemarks = $remarks !== "" ? $remarks : "Goldsmith processing cancelled.";
                mysqli_stmt_bind_param($supportCancelled, "sissi", $supportCancelRemarks, $userId, $fullName, $email, $supportId);
                mysqli_stmt_execute($supportCancelled);
                mysqli_stmt_close($supportCancelled);
            }
        }

        $hasMeaningfulChange = $oldStatus !== $newStatus
            || strcasecmp(trim((string)($record["actual_goldsmith"] ?? "")), $actualGoldsmith) !== 0
            || trim((string)($record["release_raw_material"] ?? "")) !== $releaseRawMaterial
            || trim((string)($record["sm_remarks"] ?? "")) !== $remarks;

        if ($hasMeaningfulChange && ga_table_exists($conn, "job_ticket_logs")) {
            $jobNo = trim((string)($record["job_no"] ?? ""));
            $actor = $fullName !== "" ? $fullName : $email;
            $details = ordesk_goldsmith_workspace_label($effectiveWorkspace) . " processing updated by " . $actor
                . ($effectiveWorkspace !== $workspace ? " for " . ordesk_goldsmith_workspace_label($workspace) . "." : ".")
                . " Actual Goldsmith: " . $actualGoldsmith
                . ". Release Raw Material: " . ($releaseRawMaterial !== "" ? $releaseRawMaterial : "-")
                . ". Remarks: " . ($remarks !== "" ? $remarks : "-");
            $logStmt = mysqli_prepare($conn, "INSERT INTO job_ticket_logs (job_id, job_no, action, old_status, new_status, details, user_id, user_email) VALUES (?, ?, 'GOLDSMITH_TICKET_UPDATED', ?, ?, ?, ?, ?)");
            if ($logStmt) {
                mysqli_stmt_bind_param($logStmt, "issssis", $jobId, $jobNo, $oldStatus, $newStatus, $details, $userId, $email);
                mysqli_stmt_execute($logStmt);
                mysqli_stmt_close($logStmt);
            }
            if ($oldParentStatus !== $parentStatus) {
                $routeDetails = "Goldsmith stage routed from " . $oldParentStatus . " to " . $parentStatus . ".";
                $routeLog = mysqli_prepare($conn, "INSERT INTO job_ticket_logs (job_id, job_no, action, old_status, new_status, details, user_id, user_email) VALUES (?, ?, 'GOLDSMITH_STAGE_ROUTED', ?, ?, ?, ?, ?)");
                if ($routeLog) {
                    mysqli_stmt_bind_param($routeLog, "issssis", $jobId, $jobNo, $oldParentStatus, $parentStatus, $routeDetails, $userId, $email);
                    mysqli_stmt_execute($routeLog);
                    mysqli_stmt_close($routeLog);
                }
            }
        }

        mysqli_commit($conn);
        ga_flash("success", $newStatus === "COMPLETED"
            ? ($parentStatus === "FOR_BRANCH_RELEASE"
                ? ($isNoChargeBackJob
                    ? "Goldsmith work completed. This BackJob has no client charge and is ready for Branch release."
                    : "Goldsmith work completed. Billing is already clear, so the " . $paymentRecordLabel . " is ready for Branch release.")
                : ($parentStatus === "WAITING_FINAL_PAYMENT"
                    ? "Goldsmith work completed. The " . $paymentRecordLabel . " is back to Branch for payment."
                    : "Goldsmith work completed. Payment is still pending Billing approval or correction; client release remains locked."))
            : "Goldsmith Processing saved successfully.");
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        ga_flash("error", "Failed to save Goldsmith Processing: " . $error->getMessage());
    }

    header("Location: " . $redirectUrl);
    exit;
}

$view = strtolower(trim((string)($_GET["view"] ?? "")));
// Role-specific tab validation must stop at the most specific role. OMOA is also
// a Branch user, so allowing its support tabs here prevents the generic Branch
// restriction from resetting SW Asia / All Jobs back to My Jobs.
if ($isOmoaSupportUser) {
    if (!in_array($view, ["my_queue", "sw_asia", "all_jobs", "completed", "cancelled"], true)) $view = "my_queue";
} elseif ($isBranchUser) {
    if (!in_array($view, ["my_queue", "completed", "cancelled"], true)) $view = "my_queue";
} elseif ($isStockTeam) {
    if (!in_array($view, ["my_queue", "monitoring", "completed", "cancelled"], true)) $view = "my_queue";
} elseif ($isAdmin) {
    if (!in_array($view, ["my_queue", "monitoring", "completed", "cancelled"], true)) $view = "monitoring";
}
if ($view === "") $view = "my_queue";

$filterProcess = ordesk_goldsmith_normalize_workspace($_GET["process_goldsmith"] ?? "");
$filterStatus = strtoupper(trim((string)($_GET["status"] ?? "")));
$filterType = strtoupper(trim((string)($_GET["ticket_type"] ?? "")));
$filterSearch = trim((string)($_GET["search"] ?? ""));
$dateFrom = trim((string)($_GET["date_from"] ?? ""));
$dateTo = trim((string)($_GET["date_to"] ?? ""));

if ($isOgalViewer) $filterProcess = "OFJI";
elseif ($isOmoaSupportUser) {
    if ($view === "my_queue") $filterProcess = "OMOA";
    elseif ($view === "sw_asia") $filterProcess = "SWASIA";
    elseif (!in_array($filterProcess, ["OMOA", "SWASIA"], true)) $filterProcess = "";
} elseif ($isBranchUser) $filterProcess = $branch;
if ($filterProcess !== "" && !in_array($filterProcess, $processGoldsmithOptions, true)) $filterProcess = "";
if ($filterStatus !== "" && !array_key_exists($filterStatus, $statusOptions)) $filterStatus = "";
if ($filterType !== "" && !in_array($filterType, ["JOB", "BACKJOB"], true)) $filterType = "";

$aggregateSql = "SELECT job_id,
        COUNT(*) AS service_count,
        SUM(accomplishment_status = 'PENDING') AS pending_count,
        SUM(accomplishment_status = 'IN_PROGRESS') AS progress_count,
        SUM(accomplishment_status = 'COMPLETED') AS completed_count,
        SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') AS unable_count,
        SUM(accomplishment_status = 'CANCELLED') AS cancelled_count,
        MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith,
        MIN(started_at) AS started_at,
        MAX(completed_at) AS completed_at,
        MAX(CASE WHEN accomplishment_status = 'CANCELLED' THEN updated_at ELSE NULL END) AS cancelled_at,
        MAX(updated_at) AS accomplishment_updated_at,
        MAX(NULLIF(updated_by_name,'')) AS updated_by_name,
        MAX(NULLIF(updated_by_email,'')) AS updated_by_email,
        MAX(accomplishment_remarks) AS accomplishment_remarks,
        GROUP_CONCAT(CONCAT(item_no, '~', REPLACE(COALESCE(item_category,''), '~', '-'), '~', REPLACE(COALESCE(service_name,''), '~', '-')) ORDER BY item_no, service_seq SEPARATOR '||') AS services_blob,
        CASE
            WHEN SUM(accomplishment_status = 'CANCELLED') > 0 THEN 'CANCELLED'
            WHEN SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') > 0 THEN 'UNABLE_TO_COMPLETE'
            WHEN COUNT(*) > 0 AND SUM(accomplishment_status = 'COMPLETED') = COUNT(*) THEN 'COMPLETED'
            WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED')) > 0 THEN 'IN_PROGRESS'
            ELSE 'PENDING'
        END AS ticket_status
    FROM goldsmith_accomplishments
    WHERE is_active = 1
    GROUP BY job_id";

$where = ["1 = 1", "UPPER(COALESCE(j.job_no,'')) NOT LIKE 'QTN-%'", "NOT (COALESCE(j.ticket_type,'JOB') = 'QUOTATION' AND COALESCE(j.source_quotation_id,0) = 0 AND COALESCE(j.source_quotation_no,'') = '')"];
$types = "";
$params = [];

if ($isOgalViewer) {
    // OGAL may track only its own OFJI-routed records. This is visibility, not processing ownership.
    $where[] = "UPPER(TRIM(COALESCE(j.request_branch,''))) = ?";
    $types .= "s";
    $params[] = $branch;
    $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = 'OFJI'";
} elseif ($isOmoaSupportUser) {
    if ($view === "sw_asia") {
        $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = 'SWASIA'";
    } elseif (in_array($view, ["all_jobs", "completed", "cancelled"], true)) {
        if (in_array($filterProcess, ["OMOA", "SWASIA"], true)) {
            $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = ?";
            $types .= "s";
            $params[] = $filterProcess;
        } else {
            $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) IN ('OMOA','SWASIA')";
        }
    } else {
        $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = 'OMOA'";
    }
} elseif ($isBranchUser) {
    $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = ?";
    $types .= "s";
    $params[] = $branch;
} elseif ($isStockTeam && $view === "my_queue") {
    $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = 'OFJI'";
} elseif ($filterProcess !== "") {
    $where[] = "UPPER(TRIM(COALESCE(j.process_goldsmith,''))) = ?";
    $types .= "s";
    $params[] = $filterProcess;
}

if ($view === "completed") {
    $where[] = "ga.ticket_status = 'COMPLETED'";
} elseif ($view === "cancelled") {
    // PATCH 298: cancelled work is historical/view-only. Keep it out of active
    // queues while still giving Branch/Admin/Stock users a clear cancellation record.
    $where[] = "ga.ticket_status = 'CANCELLED'";
} else {
    // PATCH 297: cancelled work is terminal and must not stay in active processing.
    // This also hides older cancelled rows whose parent Job status was left active by prior builds.
    $where[] = "ga.ticket_status NOT IN ('COMPLETED','CANCELLED')";
    $where[] = "COALESCE(j.status,'') IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')";
}
if ($filterStatus !== "") {
    $where[] = "ga.ticket_status = ?";
    $types .= "s";
    $params[] = $filterStatus;
}
if ($filterType !== "") {
    $where[] = "COALESCE(j.ticket_type,'JOB') = ?";
    $types .= "s";
    $params[] = $filterType;
}
if ($filterSearch !== "") {
    $where[] = "(j.job_no LIKE ? OR j.customer_name LIKE ? OR j.request_branch LIKE ? OR j.process_goldsmith LIKE ? OR ga.actual_goldsmith LIKE ? OR ga.services_blob LIKE ?)";
    $like = "%" . $filterSearch . "%";
    $types .= "ssssss";
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($dateFrom !== "") {
    $where[] = "DATE(COALESCE(ga.completed_at, ga.started_at, j.created_at)) >= ?";
    $types .= "s";
    $params[] = $dateFrom;
}
if ($dateTo !== "") {
    $where[] = "DATE(COALESCE(ga.completed_at, ga.started_at, j.created_at)) <= ?";
    $types .= "s";
    $params[] = $dateTo;
}

$whereSql = implode(" AND ", $where);
$baseSql = "SELECT j.id AS job_id, j.job_no, j.rr_no AS lwf_no, COALESCE(j.ticket_type,'JOB') AS ticket_type,
        j.request_branch, j.customer_name, j.contact_no, j.process_goldsmith, j.status AS job_status,
        j.partial_payment_stage, j.payment_status, j.balance, j.billing_status, j.billing_date, j.source_quotation_id, j.source_quotation_no,
        j.due_date, j.created_at AS job_created_at, j.updated_at AS job_updated_at,
        j.goldsmith_completion_date, j.release_raw_material, j.jobs_status_goldsmith, j.sm_remarks,
        j.jobs_description, j.items_description, j.job_services_breakdown,
        ga.*
    FROM job_tickets j
    JOIN ($aggregateSql) ga ON ga.job_id = j.id
    WHERE $whereSql";
$orderSql = " ORDER BY
    CASE ga.ticket_status WHEN 'IN_PROGRESS' THEN 1 WHEN 'PENDING' THEN 2 WHEN 'UNABLE_TO_COMPLETE' THEN 3 WHEN 'CANCELLED' THEN 4 ELSE 5 END,
    CASE WHEN j.due_date IS NOT NULL AND j.due_date < CURDATE() AND ga.ticket_status NOT IN ('COMPLETED','CANCELLED') THEN 0 ELSE 1 END,
    COALESCE(j.due_date, '9999-12-31') ASC, ga.accomplishment_updated_at DESC, j.id DESC";
$rows = ga_rows_prepared($conn, $baseSql . $orderSql, $types, ...$params);

$jobIds = [];
foreach ($rows as $row) $jobIds[] = intval($row["job_id"] ?? 0);
$jobIds = array_values(array_filter(array_unique($jobIds)));
$logsByJob = [];
if (!empty($jobIds) && ga_table_exists($conn, "job_ticket_logs")) {
    $placeholders = implode(",", array_fill(0, count($jobIds), "?"));
    $logRows = ga_rows_prepared($conn, "SELECT job_id, action, old_status, new_status, details, user_email, created_at
        FROM job_ticket_logs WHERE job_id IN ($placeholders) ORDER BY id DESC", str_repeat("i", count($jobIds)), ...$jobIds);
    foreach ($logRows as $logRow) {
        $id = intval($logRow["job_id"] ?? 0);
        if (!isset($logsByJob[$id])) $logsByJob[$id] = [];
        if (count($logsByJob[$id]) < 8) $logsByJob[$id][] = $logRow;
    }
}

$transfersByJob = [];
$lastTransferByJob = [];
if (!empty($jobIds) && ga_table_exists($conn, "job_goldsmith_transfers")) {
    $placeholders = implode(",", array_fill(0, count($jobIds), "?"));
    $transferRows = ga_rows_prepared($conn, "SELECT * FROM job_goldsmith_transfers WHERE job_id IN ($placeholders) ORDER BY job_id, id ASC", str_repeat("i", count($jobIds)), ...$jobIds);
    foreach ($transferRows as $transferRow) {
        $id = intval($transferRow["job_id"] ?? 0);
        if (!isset($transfersByJob[$id])) $transfersByJob[$id] = [];
        $transfersByJob[$id][] = $transferRow;
        $lastTransferByJob[$id] = $transferRow;
    }
}


$supportSessionsByJob = [];
$latestSupportByJob = [];
$activeSupportByJob = [];
if (!empty($jobIds) && ga_table_exists($conn, 'job_goldsmith_support_sessions')) {
    $placeholders = implode(',', array_fill(0, count($jobIds), '?'));
    $supportRows = ga_rows_prepared($conn, "SELECT * FROM job_goldsmith_support_sessions WHERE job_id IN ($placeholders) ORDER BY job_id,id ASC", str_repeat('i', count($jobIds)), ...$jobIds);
    foreach ($supportRows as $supportRow) {
        $sid = intval($supportRow['job_id'] ?? 0);
        if (!isset($supportSessionsByJob[$sid])) $supportSessionsByJob[$sid] = [];
        $supportSessionsByJob[$sid][] = $supportRow;
        $latestSupportByJob[$sid] = $supportRow;
        if (strtoupper(trim((string)($supportRow['status'] ?? ''))) === 'ACTIVE') $activeSupportByJob[$sid] = $supportRow;
    }
}

$swAsiaActiveCount = 0;
if ($isOmoaSupportUser) {
    $swCountRow = ga_row_prepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,'')))='SWASIA' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED') AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'");
    $swAsiaActiveCount = intval($swCountRow['total'] ?? 0);
}

$exportType = strtolower(trim((string)($_GET["export"] ?? "")));
if (in_array($exportType, ["detailed", "summary"], true)) {
    $filename = "goldsmith_" . $exportType . "_" . date("Ymd_His") . ".csv";
    header("Content-Type: text/csv; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    $output = fopen("php://output", "w");
    fwrite($output, "\xEF\xBB\xBF");

    if ($exportType === "summary") {
        fputcsv($output, ["Job No.", "Ticket Type", "Origin Branch", "Customer", "Workspace", "Actual Goldsmith", "Services", "Goldsmith Status", "Due Date", "Started", "Completed", "Cancelled Date", "Release Raw Material", "Workspace Remarks", "Updated By"]);
        foreach ($rows as $row) {
            fputcsv($output, [
                $row["job_no"] ?? "",
                ga_type_label($row["ticket_type"] ?? ""),
                $row["request_branch"] ?? "",
                $row["customer_name"] ?? "",
                ordesk_goldsmith_workspace_label($row["process_goldsmith"] ?? ""),
                $row["actual_goldsmith"] ?? "",
                intval($row["service_count"] ?? 0),
                ga_status_label($row["ticket_status"] ?? ""),
                $row["due_date"] ?? "",
                $row["started_at"] ?? "",
                $row["completed_at"] ?? "",
                $row["cancelled_at"] ?? "",
                $row["release_raw_material"] ?? "",
                $row["sm_remarks"] ?? ($row["accomplishment_remarks"] ?? ""),
                $row["updated_by_name"] ?: ($row["updated_by_email"] ?? ""),
            ]);
        }
    } else {
        fputcsv($output, ["Job No.", "Ticket Type", "Origin Branch", "Customer", "Workspace", "Actual Goldsmith", "Item No.", "Item Category", "Service", "Goldsmith Status", "Due Date", "Started", "Completed", "Cancelled Date", "Turnaround", "Release Raw Material", "Workspace Remarks", "Updated By", "Updated"]);
        if (!empty($jobIds)) {
            $placeholders = implode(",", array_fill(0, count($jobIds), "?"));
            $detailRows = ga_rows_prepared($conn, "SELECT a.*, j.customer_name, j.due_date, j.release_raw_material, j.sm_remarks
                FROM goldsmith_accomplishments a JOIN job_tickets j ON j.id = a.job_id
                WHERE a.is_active = 1 AND a.job_id IN ($placeholders)
                ORDER BY a.job_no, a.item_no, a.service_seq", str_repeat("i", count($jobIds)), ...$jobIds);
            foreach ($detailRows as $row) {
                fputcsv($output, [
                    $row["job_no"] ?? "",
                    ga_type_label($row["ticket_type"] ?? ""),
                    $row["request_branch"] ?? "",
                    $row["customer_name"] ?? "",
                    ordesk_goldsmith_workspace_label($row["process_goldsmith"] ?? ""),
                    $row["goldsmith_name"] ?? "",
                    $row["item_no"] ?? "",
                    $row["item_category"] ?? "",
                    $row["service_name"] ?? "",
                    ga_status_label($row["accomplishment_status"] ?? ""),
                    $row["due_date"] ?? "",
                    $row["started_at"] ?? "",
                    $row["completed_at"] ?? "",
                    strtoupper(trim((string)($row["accomplishment_status"] ?? ""))) === "CANCELLED" ? ($row["updated_at"] ?? "") : "",
                    ga_turnaround($row["started_at"] ?? "", $row["completed_at"] ?? ""),
                    $row["release_raw_material"] ?? "",
                    $row["sm_remarks"] ?? ($row["accomplishment_remarks"] ?? ""),
                    $row["updated_by_name"] ?: ($row["updated_by_email"] ?? ""),
                    $row["updated_at"] ?? "",
                ]);
            }
        }
    }
    fclose($output);
    exit;
}

$counts = ["TOTAL" => count($rows), "PENDING" => 0, "IN_PROGRESS" => 0, "COMPLETED" => 0, "ATTENTION" => 0];
foreach ($rows as &$row) {
    $status = strtoupper(trim((string)($row["ticket_status"] ?? "PENDING")));
    if (isset($counts[$status])) $counts[$status]++;
    if ($status === "UNABLE_TO_COMPLETE") $counts["ATTENTION"]++;
    $dueTs = strtotime((string)($row["due_date"] ?? ""));
    $row["is_overdue"] = $dueTs && $dueTs < strtotime(date("Y-m-d")) && !in_array($status, ["COMPLETED", "CANCELLED"], true);
    if ($row["is_overdue"] && !in_array($status, ["UNABLE_TO_COMPLETE", "CANCELLED"], true)) $counts["ATTENTION"]++;
}
unset($row);

$returnParams = $_GET;
unset($returnParams["export"]);
$returnQuery = http_build_query($returnParams);
$summaryParams = $returnParams;
$summaryParams["export"] = "summary";
$detailedParams = $returnParams;
$detailedParams["export"] = "detailed";
$successMessage = ga_get_flash("success");
$errorMessage = ga_get_flash("error");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Goldsmith Processing | ORDESK</title>
    <link rel="icon" href="assets/favicon.ico">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }
        body { margin: 0; background: #f5f7fb; color: #172033; }
        body.drawer-open { overflow: hidden; }
        .main { margin-left: 260px; padding: 28px; min-height: 100vh; }
        .page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:18px; margin-bottom:18px; }
        .page-head h1 { margin:0 0 7px; color:#172033; font-size:29px; }
        .page-head p { margin:0; color:#667085; line-height:1.45; font-weight:700; }
        .head-actions { display:flex; gap:9px; flex-wrap:wrap; justify-content:flex-end; }
        .btn { min-height:40px; border:0; border-radius:10px; padding:10px 14px; font-weight:900; font-size:12px; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:7px; }
        .btn-primary { background:#2457bd; color:#fff; }
        .btn-light { background:#fff; color:#244a95; border:1px solid #d8e2f3; }
        .btn:disabled { opacity:.65; cursor:not-allowed; }
        .info-chip { display:inline-flex; align-items:center; gap:7px; background:#edf4ff; border:1px solid #d6e4ff; color:#244a95; border-radius:10px; padding:10px 13px; font-size:12px; font-weight:900; }
        .alert { border-radius:12px; padding:12px 14px; margin-bottom:14px; font-weight:800; }
        .alert-success { background:#eafbf0; color:#13723d; border:1px solid #c9eed7; }
        .alert-error { background:#fff0f0; color:#9b1c1c; border:1px solid #ffd1d1; }
        .access-note { border:1px solid #dbe6f8; background:#edf4ff; color:#244a95; border-radius:14px; padding:13px 15px; margin-bottom:14px; font-size:13px; font-weight:800; line-height:1.45; }
        .tabs { background:#fff; border:1px solid #e3e9f2; border-radius:14px; padding:0 12px; display:flex; gap:12px; margin-bottom:14px; overflow:auto; }
        .tabs a { color:#475467; text-decoration:none; font-size:13px; font-weight:900; padding:15px 10px 13px; border-bottom:3px solid transparent; white-space:nowrap; }
        .tabs a.active { color:#2457bd; border-bottom-color:#2457bd; }
        .summary-grid { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:12px; margin-bottom:14px; }
        .summary-card { background:#fff; border:1px solid #e4eaf3; border-radius:14px; padding:15px; }
        .summary-card span { display:block; color:#667085; font-size:11px; font-weight:900; text-transform:uppercase; margin-bottom:7px; }
        .summary-card strong { color:#244a95; font-size:25px; }
        .panel { background:#fff; border:1px solid #e3e9f2; border-radius:15px; overflow:hidden; margin-bottom:15px; box-shadow:0 7px 20px rgba(31,57,104,.04); }
        .toolbar { padding:14px 16px; display:flex; align-items:center; justify-content:space-between; gap:12px; border-bottom:1px solid #edf1f7; }
        .toolbar-left { color:#475467; font-size:12px; font-weight:900; }
        .toolbar-right { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .search-box { min-width:290px; position:relative; }
        .search-box input { width:100%; min-height:40px; border:1px solid #d8e0ec; border-radius:10px; padding:9px 12px; outline:none; }
        .filters { border-bottom:1px solid #edf1f7; }
        .filters summary { list-style:none; cursor:pointer; padding:12px 16px; color:#244a95; font-size:12px; font-weight:900; }
        .filters summary::-webkit-details-marker { display:none; }
        .filter-form { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:10px; padding:0 16px 15px; align-items:end; }
        .filter-form label { display:block; color:#344054; font-size:11px; font-weight:900; margin-bottom:6px; }
        .filter-form input,.filter-form select { width:100%; min-height:40px; border:1px solid #d8e0ec; border-radius:9px; padding:9px 10px; background:#fff; }
        .filter-actions { grid-column:1/-1; display:flex; justify-content:flex-end; gap:8px; }
        .table-wrap { width:100%; overflow:visible; }
        table { width:100%; min-width:0; table-layout:fixed; border-collapse:collapse; }
        th:nth-child(1){width:15%} th:nth-child(2){width:8%} th:nth-child(3){width:17%} th:nth-child(4){width:17%} th:nth-child(5){width:10%} th:nth-child(6){width:11%} th:nth-child(7){width:10%} th:nth-child(8){width:12%}
        th { background:#edf3ff; color:#244a95; padding:12px 13px; text-align:left; font-size:10px; text-transform:uppercase; white-space:nowrap; }
        td { padding:13px; border-bottom:1px solid #edf1f7; font-size:12px; vertical-align:middle; color:#344054; }
        tbody tr:hover { background:#f8fbff; }
        .code { color:#184b9d; font-weight:900; white-space:nowrap; }
        .job-lwf { color:#5f6f86; font-size:10px; font-weight:800; margin-top:3px; line-height:1.25; }
        .strong { color:#172033; font-weight:900; }
        .sub { color:#667085; font-size:10px; font-weight:700; margin-top:4px; }
        .pill { display:inline-flex; align-items:center; border-radius:999px; padding:5px 9px; font-size:10px; font-weight:900; white-space:nowrap; border:1px solid transparent; }
        .green { background:#e9fff0; color:#0f7a3b; border-color:#c9f5d7; }
        .blue { background:#e9f1ff; color:#1f4ea8; border-color:#cfe0ff; }
        .orange { background:#fff3e5; color:#9a5700; border-color:#ffdfb3; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#f2f4f7; color:#475467; border-color:#e4e7ec; }
        .due-overdue { color:#b42318; font-weight:900; }
        .empty { text-align:center; padding:30px; color:#667085; font-weight:800; }
        .export-note { padding:12px 16px; border-top:1px solid #edf1f7; color:#667085; font-size:11px; font-weight:700; }
        .drawer-backdrop { position:fixed; inset:0; z-index:4000; background:rgba(16,24,40,.42); display:none; }
        .drawer-backdrop.open { display:block; }
        .drawer { position:absolute; top:0; right:0; width:min(560px,100%); height:100%; background:#fff; box-shadow:-18px 0 45px rgba(16,24,40,.18); display:flex; flex-direction:column; }
        .drawer-head { padding:18px 20px; border-bottom:1px solid #e4e7ec; display:flex; justify-content:space-between; align-items:center; gap:12px; }
        .drawer-head h2 { margin:0; color:#172033; font-size:20px; }
        .drawer-close { width:36px; height:36px; border:0; border-radius:9px; background:#f2f4f7; color:#344054; font-size:21px; cursor:pointer; }
        .drawer-scroll { overflow:auto; padding:14px 16px 95px; }
        .section { border:1px solid #e3e9f2; border-radius:12px; margin-bottom:10px; overflow:hidden; }
        .section-title { background:#fbfcfe; padding:12px 13px; color:#172033; font-size:13px; font-weight:900; border-bottom:1px solid #edf1f7; }
        .section-body { padding:13px; }
        .overview-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        .info-label { display:block; color:#667085; font-size:10px; font-weight:900; margin-bottom:4px; text-transform:uppercase; }
        .info-value { color:#172033; font-size:12px; font-weight:900; word-break:break-word; }
        .service-item { padding:10px 0; border-bottom:1px solid #edf1f7; }
        .service-item:last-child { border-bottom:0; }
        .service-item b { display:block; font-size:12px; margin-bottom:5px; }
        .service-item span { color:#475467; font-size:12px; }
        .form-grid { display:grid; grid-template-columns:1fr 1fr; gap:11px; }
        .form-grid .full { grid-column:1/-1; }
        .form-grid label { display:block; color:#344054; font-size:11px; font-weight:900; margin-bottom:6px; }
        .form-grid input,.form-grid select,.form-grid textarea { width:100%; border:1px solid #d8e0ec; border-radius:9px; padding:10px 11px; background:#fff; outline:none; }
        .form-grid input[readonly] { background:#f7f9fc; color:#667085; }
        .form-grid textarea { min-height:88px; resize:vertical; }
        .helper { display:block; color:#667085; font-size:10px; font-weight:700; margin-top:5px; line-height:1.35; }
        .drawer-actions { position:absolute; left:0; right:0; bottom:0; padding:12px 16px; background:#fff; border-top:1px solid #e4e7ec; display:flex; gap:9px; justify-content:flex-end; }
        .drawer-actions .btn-primary { flex:1; }
        .timeline { position:relative; padding-left:17px; }
        .timeline:before { content:""; position:absolute; left:4px; top:5px; bottom:5px; width:2px; background:#dce5f3; }
        .timeline-row { position:relative; padding:0 0 12px 11px; font-size:11px; color:#475467; line-height:1.4; }
        .timeline-row:before { content:""; position:absolute; left:-16px; top:4px; width:8px; height:8px; border-radius:50%; background:#6685bd; }
        .timeline-row b { display:block; color:#172033; font-size:11px; }
        .route-strip { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
        .route-node { display:inline-flex; align-items:center; min-height:30px; padding:6px 9px; border-radius:9px; background:#edf4ff; border:1px solid #d5e3fb; color:#244a95; font-size:10px; font-weight:900; white-space:nowrap; }
        .route-node.current { background:#eafbf0; border-color:#c8ecd6; color:#13723d; }
        .route-arrow { color:#8091ad; font-weight:900; }
        .forwarded-note { color:#6a4b00; font-size:10px; font-weight:900; margin-top:4px; white-space:nowrap; }
        .support-note { display:inline-flex; align-items:center; margin-top:5px; padding:4px 7px; border-radius:999px; background:#eef8ff; border:1px solid #d3eafd; color:#246494; font-size:9px; font-weight:900; white-space:nowrap; }
        .support-note.active { background:#eafbf0; border-color:#c8ecd6; color:#13723d; }
        .btn-support { background:#2457bd; color:#fff; border:1px solid #2457bd; }
        .btn-release { background:#fff8ed; color:#935500; border:1px solid #f5d8a9; }
        .forward-history { display:grid; gap:8px; margin-top:11px; }
        .forward-history-row { border:1px solid #e3e9f2; background:#fbfcfe; border-radius:10px; padding:10px 11px; }
        .forward-history-row b { display:block; color:#244a95; font-size:11px; margin-bottom:4px; }
        .forward-history-row span { display:block; color:#667085; font-size:10px; font-weight:700; line-height:1.45; }
        .btn-forward { background:#eef4ff; color:#244a95; border:1px solid #cbdcf9; }
        .forward-modal-backdrop { position:fixed; inset:0; z-index:5000; display:none; align-items:center; justify-content:center; padding:18px; background:rgba(16,24,40,.48); }
        .forward-modal-backdrop.open { display:flex; }
        .forward-modal { width:min(520px,100%); max-height:90vh; overflow:auto; background:#fff; border-radius:16px; box-shadow:0 24px 60px rgba(16,24,40,.24); border:1px solid #dfe7f4; }
        .forward-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; padding:18px 19px 14px; border-bottom:1px solid #edf1f7; }
        .forward-modal-head h3 { margin:0 0 4px; color:#172033; font-size:18px; }
        .forward-modal-head p { margin:0; color:#667085; font-size:11px; font-weight:700; line-height:1.4; }
        .forward-modal-body { padding:16px 19px; display:grid; gap:12px; }
        .forward-current { display:flex; align-items:center; justify-content:space-between; gap:12px; background:#f7f9fc; border:1px solid #e3e9f2; border-radius:11px; padding:11px 12px; }
        .forward-current span { color:#667085; font-size:10px; font-weight:900; text-transform:uppercase; }
        .forward-current b { color:#244a95; font-size:12px; }
        .forward-field label { display:block; color:#344054; font-size:11px; font-weight:900; margin-bottom:6px; }
        .forward-field select,.forward-field textarea { width:100%; border:1px solid #d8e0ec; border-radius:10px; padding:10px 11px; background:#fff; outline:none; }
        .forward-field textarea { min-height:82px; resize:vertical; }
        .forward-info { background:#edf4ff; border:1px solid #d6e4ff; border-radius:11px; padding:10px 12px; color:#244a95; font-size:10px; font-weight:800; line-height:1.45; }
        .forward-modal-actions { display:flex; gap:9px; justify-content:flex-end; padding:13px 19px 17px; border-top:1px solid #edf1f7; }
        @media (max-width:1200px) { .summary-grid { grid-template-columns:repeat(3,1fr); } .filter-form { grid-template-columns:repeat(3,1fr); } }
        @media (max-width:760px) {
            .main { margin-left:0; padding:16px; }
            .page-head { display:block; }
            .head-actions { justify-content:flex-start; margin-top:12px; }
            .summary-grid { grid-template-columns:repeat(2,1fr); }
            .toolbar { align-items:stretch; flex-direction:column; }
            .toolbar-right { width:100%; }
            .search-box { min-width:0; flex:1; }
            .filter-form,.overview-grid,.form-grid { grid-template-columns:1fr; }
            .form-grid .full { grid-column:auto; }
            .drawer { top:auto; bottom:0; width:100%; height:min(88vh,760px); border-radius:18px 18px 0 0; }
            .drawer-actions { position:sticky; bottom:0; }
            .drawer-scroll { padding-bottom:15px; }
        }
        @media print { .sidebar,.head-actions,.tabs,.summary-grid,.toolbar,.filters,.drawer-backdrop,.btn,.access-note,.export-note { display:none!important; } .main { margin:0; padding:0; } .panel { border:0; box-shadow:none; } table { min-width:0; } }
    </style>
</head>
<body>
<?php include __DIR__ . "/sidebar.php"; ?>
<div class="main">
    <div class="page-head">
        <div>
            <?php if ($view === "cancelled"): ?>
                <h1>Cancelled Jobs</h1>
                <p>History of cancelled Jobs. These records are kept for branch reference and audit.</p>
            <?php else: ?>
                <h1>Goldsmith Processing</h1>
                <p>One ticket per row. All items and services stay grouped inside the processing drawer.</p>
            <?php endif; ?>
        </div>
        <div class="head-actions">
            <span class="info-chip">1 Ticket = 1 Record</span>
            <a class="btn btn-light" href="goldsmith_accomplishments.php?<?php echo ga_h(http_build_query($summaryParams)); ?>">Summary Excel (.csv)</a>
            <a class="btn btn-primary" href="goldsmith_accomplishments.php?<?php echo ga_h(http_build_query($detailedParams)); ?>">Detailed Excel (.csv)</a>
        </div>
    </div>

    <?php if ($view === "cancelled"): ?>
        <div class="access-note">Cancelled Jobs are history only. They are no longer counted as active Goldsmith work and cannot be processed again.</div>
    <?php else: ?>
        <?php if ($isOgalViewer): ?>
            <div class="access-note">View only: OGAL can monitor its own OFJI Goldsmith progress. Stock Control owns all processing actions.</div>
        <?php elseif ($isOmoaSupportUser): ?>
            <div class="access-note">OMOA can process its own Jobs and help with SW Asia Jobs. When OMOA handles a SW Asia Job, SW Asia can still follow the progress but processing stays with OMOA.</div>
        <?php elseif ($isBranchUser): ?>
            <div class="access-note"><?php echo ga_h(ordesk_goldsmith_workspace_label($branch)); ?> users own processing actions for tickets assigned to this workspace.</div>
        <?php elseif ($isStockTeam): ?>
            <div class="access-note">OFJI — Stock Control processes assigned tickets and has full shadow visibility across OFAR, OMOA, OBIC, OFJI, and SW Asia.</div>
        <?php else: ?>
            <div class="access-note">System Admin has full Goldsmith Processing oversight. Ticket actions still follow the selected workspace matrix.</div>
        <?php endif; ?>

        <nav class="tabs">
            <a class="<?php echo $view === "my_queue" ? "active" : ""; ?>" href="goldsmith_accomplishments.php?view=my_queue"><?php echo $isOgalViewer ? "My Goldsmith Progress" : ($isOmoaSupportUser ? "My Jobs" : "My Processing Queue"); ?></a>
            <?php if ($isOmoaSupportUser): ?>
                <a class="<?php echo $view === "sw_asia" ? "active" : ""; ?>" href="goldsmith_accomplishments.php?view=sw_asia">SW Asia Jobs<?php echo $swAsiaActiveCount > 0 ? " · " . intval($swAsiaActiveCount) : ""; ?></a>
                <a class="<?php echo $view === "all_jobs" ? "active" : ""; ?>" href="goldsmith_accomplishments.php?view=all_jobs">All Jobs</a>
            <?php endif; ?>
            <?php if ($isStockTeam || $isAdmin): ?><a class="<?php echo $view === "monitoring" ? "active" : ""; ?>" href="goldsmith_accomplishments.php?view=monitoring">All Goldsmith Monitoring<?php echo $counts["ATTENTION"] > 0 && $view === "monitoring" ? " · " . intval($counts["ATTENTION"]) : ""; ?></a><?php endif; ?>
            <a class="<?php echo $view === "completed" ? "active" : ""; ?>" href="goldsmith_accomplishments.php?view=completed">Completed</a>
        </nav>
    <?php endif; ?>

    <?php if ($successMessage !== ""): ?><div class="alert alert-success"><?php echo ga_h($successMessage); ?></div><?php endif; ?>
    <?php if ($errorMessage !== ""): ?><div class="alert alert-error"><?php echo ga_h($errorMessage); ?></div><?php endif; ?>

    <div class="summary-grid">
        <div class="summary-card"><span>Total Tickets</span><strong><?php echo intval($counts["TOTAL"]); ?></strong></div>
        <div class="summary-card"><span>Pending</span><strong><?php echo intval($counts["PENDING"]); ?></strong></div>
        <div class="summary-card"><span>In Progress</span><strong><?php echo intval($counts["IN_PROGRESS"]); ?></strong></div>
        <div class="summary-card"><span>Completed</span><strong><?php echo intval($counts["COMPLETED"]); ?></strong></div>
        <?php if ($view === "cancelled"): ?>
            <div class="summary-card"><span>Cancelled</span><strong><?php echo intval($counts["TOTAL"]); ?></strong></div>
        <?php else: ?>
            <div class="summary-card"><span>Needs Attention</span><strong><?php echo intval($counts["ATTENTION"]); ?></strong></div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <form method="get">
            <input type="hidden" name="view" value="<?php echo ga_h($view); ?>">
            <div class="toolbar">
                <div class="toolbar-left"><?php echo count($rows); ?> ticket<?php echo count($rows) === 1 ? "" : "s"; ?></div>
                <div class="toolbar-right">
                    <div class="search-box"><input type="search" name="search" value="<?php echo ga_h($filterSearch); ?>" placeholder="Search job no., customer, workspace..."></div>
                    <button class="btn btn-primary" type="submit">Search</button>
                </div>
            </div>
            <details class="filters" <?php echo ($filterProcess !== "" || $filterStatus !== "" || $filterType !== "" || $dateFrom !== "" || $dateTo !== "") ? "open" : ""; ?>>
                <summary>Filters</summary>
                <div class="filter-form">
                    <?php if ($isOmoaSupportUser && in_array($view, ["all_jobs","completed"], true)): ?>
                        <div><label>Goldsmith Workspace</label><select name="process_goldsmith"><option value="">OMOA + SW Asia</option><option value="OMOA" <?php echo $filterProcess === "OMOA" ? "selected" : ""; ?>>OMOA</option><option value="SWASIA" <?php echo $filterProcess === "SWASIA" ? "selected" : ""; ?>>SW Asia</option></select></div>
                    <?php elseif (!$isBranchUser && !($isStockTeam && $view === "my_queue")): ?>
                        <div><label>Goldsmith Workspace</label><select name="process_goldsmith"><option value="">All Workspaces</option><?php foreach ($processGoldsmithOptions as $option): ?><option value="<?php echo ga_h($option); ?>" <?php echo $filterProcess === $option ? "selected" : ""; ?>><?php echo ga_h(ordesk_goldsmith_workspace_label($option)); ?></option><?php endforeach; ?></select></div>
                    <?php else: ?>
                        <?php $lockedWorkspace = $isStockTeam ? "OFJI" : (($isOmoaSupportUser && $view === "sw_asia") ? "SWASIA" : $branch); ?>
                        <div><label>Goldsmith Workspace</label><input value="<?php echo ga_h(ordesk_goldsmith_workspace_label($lockedWorkspace)); ?>" readonly></div>
                    <?php endif; ?>
                    <div><label>Status</label><select name="status"><option value="">All Statuses</option><?php foreach ($statusOptions as $value => $label): ?><option value="<?php echo ga_h($value); ?>" <?php echo $filterStatus === $value ? "selected" : ""; ?>><?php echo ga_h($label); ?></option><?php endforeach; ?></select></div>
                    <div><label>Ticket Type</label><select name="ticket_type"><option value="">All Types</option><option value="JOB" <?php echo $filterType === "JOB" ? "selected" : ""; ?>>Job</option><option value="BACKJOB" <?php echo $filterType === "BACKJOB" ? "selected" : ""; ?>>BackJob</option></select></div>
                    <div><label>Date From</label><input type="date" name="date_from" value="<?php echo ga_h($dateFrom); ?>"></div>
                    <div><label>Date To</label><input type="date" name="date_to" value="<?php echo ga_h($dateTo); ?>"></div>
                    <div class="filter-actions"><a class="btn btn-light" href="goldsmith_accomplishments.php?view=<?php echo ga_h($view); ?>">Clear</a><button class="btn btn-primary" type="submit">Apply Filters</button></div>
                </div>
            </details>
        </form>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Job</th><th>Origin</th><th>Customer</th><th>Goldsmith</th><th>Services</th><th>Status</th><th><?php echo $view === "cancelled" ? "Cancelled Date" : "Due"; ?></th><th>Action</th></tr></thead>
                <tbody>
                <?php if (!empty($rows)): foreach ($rows as $row):
                    $jobId = intval($row["job_id"] ?? 0);
                    $workspace = ordesk_goldsmith_normalize_workspace($row["process_goldsmith"] ?? "");
                    $activeSupport = $activeSupportByJob[$jobId] ?? null;
                    $latestSupport = $latestSupportByJob[$jobId] ?? null;
                    $effectiveWorkspace = ga_support_effective_workspace($workspace, $activeSupport ?: $latestSupport);
                    $canProcessRow = $view !== "monitoring" && ga_job_stage_editable($row["job_status"] ?? "") && ga_can_process_job($workspace, $activeSupport, $isAdmin, $isStockTeam, $isBranchUser, $branch);
                    $canHandleRow = $view !== "monitoring"
                        && ga_job_stage_editable($row["job_status"] ?? "")
                        && ga_can_start_support($workspace, $activeSupport, $isBranchUser, $branch)
                        && ga_support_job_can_be_claimed($row["ticket_status"] ?? "PENDING");
                    $supportActionLabel = ga_support_action_label($row["ticket_status"] ?? "PENDING", $row["actual_goldsmith"] ?? "", $row["started_at"] ?? "");
                    $canReleaseSupport = ga_support_can_release($activeSupport, $row["ticket_status"] ?? "PENDING", $row["actual_goldsmith"] ?? "", $row["started_at"] ?? "", $isBranchUser, $branch);
                    $services = ga_parse_services_blob($row["services_blob"] ?? "");
                    $payload = [
                        "job_id" => $jobId,
                        "job_no" => $row["job_no"] ?? "",
                        "lwf_no" => trim((string)($row["lwf_no"] ?? "")),
                        "type" => ga_type_label($row["ticket_type"] ?? ""),
                        "origin" => $row["request_branch"] ?? "",
                        "customer" => $row["customer_name"] ?? "",
                        "contact" => $row["contact_no"] ?? "",
                        "workspace" => $workspace,
                        "workspace_label" => ordesk_goldsmith_workspace_label($workspace),
                        "processing_workspace" => $effectiveWorkspace,
                        "processing_workspace_label" => ordesk_goldsmith_workspace_label($effectiveWorkspace),
                        "support_handler" => $latestSupport ? ordesk_goldsmith_normalize_workspace($latestSupport["handler_workspace"] ?? "") : "",
                        "support_handler_label" => $latestSupport ? ordesk_goldsmith_workspace_label($latestSupport["handler_workspace"] ?? "") : "",
                        "support_status" => strtoupper(trim((string)($latestSupport["status"] ?? ""))),
                        "actual_goldsmith" => $row["actual_goldsmith"] ?? "",
                        "actual_options" => ga_actual_goldsmith_options_for_job($workspace, $activeSupport),
                        "status" => $row["ticket_status"] ?? "PENDING",
                        "first_payment_pending" => strtoupper(trim((string)($row["partial_payment_stage"] ?? ""))) === "FIRST_PAYMENT_VERIFICATION",
                        "full_payment_pending" => in_array(strtoupper(trim((string)($row["payment_status"] ?? ""))), ["FULLY PAID", "PAID"], true) && empty($row["billing_date"] ?? null),
                        "payment_needs_fix" => strtoupper(trim((string)($row["billing_status"] ?? ""))) === "PAYMENT NEEDS FIX",
                        "completion_date" => $row["goldsmith_completion_date"] ?? "",
                        "release_raw_material" => $row["release_raw_material"] ?? "",
                        "remarks" => $row["sm_remarks"] ?? ($row["accomplishment_remarks"] ?? ""),
                        "remarks_label" => ordesk_goldsmith_remarks_label($effectiveWorkspace),
                        "due_date" => ga_date($row["due_date"] ?? "", true),
                        "services" => $services,
                        "can_process" => $canProcessRow,
                        "can_handle" => $canHandleRow,
                        "support_action_label" => $supportActionLabel,
                        "can_release_support" => $canReleaseSupport,
                        "can_forward" => $canProcessRow && empty($activeSupport) && ga_can_forward_workspace($workspace, $isAdmin, $isStockTeam, $isBranchUser, $branch),
                        "release_reasons" => array_map(function ($code, $label) { return ["value" => $code, "label" => $label]; }, array_keys(ga_support_release_reason_options()), array_values(ga_support_release_reason_options())),
                        "forward_options" => array_values(array_map(function ($option) { return ["value" => $option, "label" => ordesk_goldsmith_workspace_label($option)]; }, array_values(array_filter($processGoldsmithOptions, function ($option) use ($workspace) { return $option !== $workspace; })))),
                        "forward_reasons" => array_map(function ($code, $label) { return ["value" => $code, "label" => $label]; }, array_keys(ga_forward_reason_options()), array_values(ga_forward_reason_options())),
                        "route_history" => array_values(array_map(function ($transfer) { return [
                            "from" => $transfer["from_workspace"] ?? "",
                            "from_label" => ordesk_goldsmith_workspace_label($transfer["from_workspace"] ?? ""),
                            "to" => $transfer["to_workspace"] ?? "",
                            "to_label" => ordesk_goldsmith_workspace_label($transfer["to_workspace"] ?? ""),
                            "reason" => $transfer["reason_label"] ?? ga_forward_reason_label($transfer["reason_code"] ?? ""),
                            "remarks" => $transfer["remarks"] ?? "",
                            "by" => $transfer["forwarded_by_name"] ?: ($transfer["forwarded_by_email"] ?? ""),
                            "at" => ga_date($transfer["forwarded_at"] ?? ""),
                        ]; }, $transfersByJob[$jobId] ?? [])),
                        "support_history" => array_values(array_map(function ($session) { return [
                            "handler" => ordesk_goldsmith_workspace_label($session["handler_workspace"] ?? ""),
                            "status" => strtoupper(trim((string)($session["status"] ?? ""))),
                            "handled_by" => $session["handled_by_name"] ?: ($session["handled_by_email"] ?? ""),
                            "handled_at" => ga_date($session["handled_at"] ?? ""),
                            "release_reason" => $session["release_reason_label"] ?? "",
                            "release_remarks" => $session["release_remarks"] ?? "",
                            "released_at" => ga_date($session["released_at"] ?? ""),
                        ]; }, $supportSessionsByJob[$jobId] ?? [])),
                        "timeline" => $logsByJob[$jobId] ?? [],
                        "created_at" => ga_date($row["job_created_at"] ?? ""),
                        "started_at" => ga_date($row["started_at"] ?? ""),
                        "completed_at" => ga_date($row["completed_at"] ?? ""),
                        "cancelled_at" => ga_date($row["cancelled_at"] ?? ""),
                    ];
                ?>
                    <tr>
                        <td><div class="code"><?php echo ga_h($row["job_no"] ?? "-"); ?></div><?php if (trim((string)($row["lwf_no"] ?? "")) !== ""): ?><div class="job-lwf">LWF: <?php echo ga_h($row["lwf_no"]); ?></div><?php endif; ?><div class="sub"><?php echo ga_h(ga_type_label($row["ticket_type"] ?? "")); ?> · Created <?php echo ga_h(ga_date($row["job_created_at"] ?? "")); ?></div></td>
                        <td><div class="strong"><?php echo ga_h($row["request_branch"] ?: "-"); ?></div></td>
                        <td><div class="strong"><?php echo ga_h($row["customer_name"] ?: "-"); ?></div><div class="sub"><?php echo ga_h($row["contact_no"] ?: ""); ?></div></td>
                        <td><div class="strong"><?php echo ga_h($row["actual_goldsmith"] ?: "Not assigned"); ?></div><div class="sub"><?php echo ga_h(ordesk_goldsmith_workspace_label($workspace)); ?></div><?php if ($latestSupport && ordesk_goldsmith_normalize_workspace($latestSupport["handler_workspace"] ?? "") === "OMOA"): ?><div class="support-note <?php echo strtoupper(trim((string)($latestSupport["status"] ?? ""))) === "ACTIVE" ? "active" : ""; ?>"><?php echo strtoupper(trim((string)($latestSupport["status"] ?? ""))) === "RELEASED" ? "Released to SW Asia" : "Handled by OMOA"; ?></div><?php elseif ($isOmoaSupportUser && $workspace === "SWASIA"): ?><div class="support-note">SW Asia Job</div><?php endif; ?><?php if (!empty($lastTransferByJob[$jobId])): ?><div class="forwarded-note">Forwarded from <?php echo ga_h(ordesk_goldsmith_workspace_label($lastTransferByJob[$jobId]["from_workspace"] ?? "")); ?></div><?php endif; ?></td>
                        <td><span class="pill blue"><?php echo intval($row["service_count"] ?? 0); ?> Service<?php echo intval($row["service_count"] ?? 0) === 1 ? "" : "s"; ?></span></td>
                        <td><span class="pill <?php echo ga_h(ga_status_class($row["ticket_status"] ?? "")); ?>"><?php echo ga_h(ga_status_label($row["ticket_status"] ?? "")); ?></span><?php if (!empty($row["is_overdue"])): ?><div class="sub due-overdue">Overdue</div><?php endif; ?></td>
                        <td class="<?php echo !empty($row["is_overdue"]) ? "due-overdue" : ""; ?>"><?php echo ga_h($view === "cancelled" ? ga_date($row["cancelled_at"] ?? "") : ga_date($row["due_date"] ?? "", true)); ?></td>
                        <td><button type="button" class="btn <?php echo ($canProcessRow || $canHandleRow) ? "btn-primary" : "btn-light"; ?> ga-open" data-ticket="<?php echo $jobId; ?>"><?php echo $canProcessRow ? "View & Process" : ($canHandleRow ? $supportActionLabel : "View Details"); ?></button><script type="application/json" id="ga-data-<?php echo $jobId; ?>"><?php echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td class="empty" colspan="8">No Goldsmith tickets matched this queue or filter.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="export-note">Detailed Excel export keeps one row per item/service. The system queue stays one row per ticket.</div>
    </div>
</div>

<div class="drawer-backdrop" id="gaDrawer" aria-hidden="true">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="gaDrawerTitle">
        <div class="drawer-head"><h2 id="gaDrawerTitle">View & Process</h2><button type="button" class="drawer-close" id="gaDrawerClose" aria-label="Close">×</button></div>
        <form method="post" id="gaForm" class="drawer-scroll">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="update_ticket_processing">
            <input type="hidden" name="job_id" id="gaJobId">
            <input type="hidden" name="return_query" value="<?php echo ga_h($returnQuery); ?>">

            <section class="section">
                <div class="section-title">Ticket Overview</div>
                <div class="section-body overview-grid" id="gaOverview"></div>
            </section>

            <section class="section">
                <div class="section-title">Goldsmith Route</div>
                <div class="section-body">
                    <div class="route-strip" id="gaRouteStrip"></div>
                    <div class="forward-history" id="gaForwardHistory"></div>
                </div>
            </section>

            <section class="section">
                <div class="section-title">Items & Services</div>
                <div class="section-body" id="gaServices"></div>
            </section>

            <section class="section">
                <div class="section-title" id="gaProcessingTitle">Goldsmith Processing — Step 2</div>
                <div class="section-body form-grid">
                    <div><label>Goldsmith Completion Date</label><input type="date" id="gaCompletionDate" readonly><span class="helper">Automatic when status becomes Completed.</span></div>
                    <div><label>Process Goldsmith <span aria-hidden="true">*</span></label><select name="actual_goldsmith" id="gaActualGoldsmith" required></select><span class="helper" id="gaGoldsmithHelper"></span></div>
                    <div><label>Release Raw Material</label><input type="text" name="release_raw_material" id="gaReleaseRaw" placeholder="Remarks / grams"></div>
                    <div><label>Jobs Status Goldsmith <span aria-hidden="true">*</span></label><select name="goldsmith_status" id="gaStatus" required><?php foreach ($statusOptions as $value => $label): ?><option value="<?php echo ga_h($value); ?>"><?php echo ga_h($label); ?></option><?php endforeach; ?></select></div>
                    <div class="full"><label id="gaRemarksLabel">Workspace Remarks</label><textarea name="workspace_remarks" id="gaRemarks" placeholder="Optional for normal processing; required for issues or cancellation."></textarea><span class="helper" id="gaRemarksBy">Saved by <?php echo ga_h($fullName !== "" ? $fullName : $email); ?> with the current date/time.</span></div>
                </div>
            </section>

            <section class="section">
                <div class="section-title">Activity Timeline</div>
                <div class="section-body timeline" id="gaTimeline"></div>
            </section>

            <div class="drawer-actions"><button type="button" class="btn btn-light" id="gaCancel">Close</button><button type="button" class="btn btn-release" id="gaReleaseSupport">Release Job</button><button type="button" class="btn btn-support" id="gaHandleSupport">Handle Job</button><button type="button" class="btn btn-forward" id="gaForward">Forward Job</button><button type="submit" class="btn btn-primary" id="gaSave">Save Goldsmith Processing</button></div>
        </form>
    </aside>
</div>


<form method="post" id="gaHandleSupportForm" style="display:none">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="start_support_handling">
    <input type="hidden" name="job_id" id="gaHandleSupportJobId">
    <input type="hidden" name="return_query" value="<?php echo ga_h($returnQuery); ?>">
</form>

<div class="forward-modal-backdrop" id="gaReleaseSupportModal" aria-hidden="true">
    <form method="post" class="forward-modal" id="gaReleaseSupportForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="release_support_handling">
        <input type="hidden" name="job_id" id="gaReleaseSupportJobId">
        <input type="hidden" name="return_query" value="<?php echo ga_h($returnQuery); ?>">
        <div class="forward-modal-head">
            <div><h3>Release Job</h3><p>Return this Job to SW Asia before Goldsmith processing starts.</p></div>
            <button type="button" class="drawer-close" id="gaReleaseSupportClose" aria-label="Close">×</button>
        </div>
        <div class="forward-modal-body">
            <div class="forward-current"><span>Current Handler</span><b>OMOA</b></div>
            <div class="forward-field"><label>Reason <span aria-hidden="true">*</span></label><select name="release_reason" id="gaReleaseSupportReason" required><option value="">Select reason</option></select></div>
            <div class="forward-field"><label>Note <span class="helper">Optional except when reason is Other</span></label><textarea name="release_remarks" id="gaReleaseSupportRemarks" maxlength="500" placeholder="Short note for SW Asia"></textarea></div>
            <div class="forward-info">Release is available only before an actual Goldsmith is assigned or processing begins.</div>
        </div>
        <div class="forward-modal-actions"><button type="button" class="btn btn-light" id="gaReleaseSupportCancel">Cancel</button><button type="submit" class="btn btn-primary" id="gaReleaseSupportSubmit">Release Job</button></div>
    </form>
</div>

<div class="forward-modal-backdrop" id="gaForwardModal" aria-hidden="true">
    <form method="post" class="forward-modal" id="gaForwardForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="forward_goldsmith_job">
        <input type="hidden" name="job_id" id="gaForwardJobId">
        <input type="hidden" name="return_query" value="<?php echo ga_h($returnQuery); ?>">
        <div class="forward-modal-head">
            <div><h3>Forward Job</h3><p>Move this Job to another Goldsmith workspace without cancelling or creating a new ticket.</p></div>
            <button type="button" class="drawer-close" id="gaForwardClose" aria-label="Close">×</button>
        </div>
        <div class="forward-modal-body">
            <div class="forward-current"><span>Current Goldsmith</span><b id="gaForwardCurrent">-</b></div>
            <div class="forward-field"><label>Forward To <span aria-hidden="true">*</span></label><select name="forward_to" id="gaForwardTo" required><option value="">Select Goldsmith workspace</option></select></div>
            <div class="forward-field"><label>Reason <span aria-hidden="true">*</span></label><select name="forward_reason" id="gaForwardReason" required><option value="">Select reason</option></select></div>
            <div class="forward-field"><label>Remark <span class="helper">Optional except when reason is Other</span></label><textarea name="forward_remarks" id="gaForwardRemarks" maxlength="500" placeholder="Short note for the receiving Goldsmith workspace"></textarea></div>
            <div class="forward-info">The same Job No., Branch ownership, payment details, attachments, and audit history stay intact. The receiving Goldsmith sees the Job in its processing queue.</div>
        </div>
        <div class="forward-modal-actions"><button type="button" class="btn btn-light" id="gaForwardCancel">Cancel</button><button type="submit" class="btn btn-primary" id="gaForwardSubmit">Forward Job</button></div>
    </form>
</div>
<script>
(function () {
    const drawer = document.getElementById('gaDrawer');
    const form = document.getElementById('gaForm');
    const saveButton = document.getElementById('gaSave');
    const jobIdField = document.getElementById('gaJobId');
    const actualField = document.getElementById('gaActualGoldsmith');
    const statusField = document.getElementById('gaStatus');
    const completionField = document.getElementById('gaCompletionDate');
    const releaseField = document.getElementById('gaReleaseRaw');
    const remarksField = document.getElementById('gaRemarks');
    const remarksLabel = document.getElementById('gaRemarksLabel');
    const overview = document.getElementById('gaOverview');
    const servicesBox = document.getElementById('gaServices');
    const timeline = document.getElementById('gaTimeline');
    const helper = document.getElementById('gaGoldsmithHelper');
    const processingTitle = document.getElementById('gaProcessingTitle');
    const routeStrip = document.getElementById('gaRouteStrip');
    const handleSupportButton = document.getElementById('gaHandleSupport');
    const handleSupportForm = document.getElementById('gaHandleSupportForm');
    const handleSupportJobId = document.getElementById('gaHandleSupportJobId');
    const releaseSupportButton = document.getElementById('gaReleaseSupport');
    const releaseSupportModal = document.getElementById('gaReleaseSupportModal');
    const releaseSupportForm = document.getElementById('gaReleaseSupportForm');
    const releaseSupportJobId = document.getElementById('gaReleaseSupportJobId');
    const releaseSupportReason = document.getElementById('gaReleaseSupportReason');
    const releaseSupportRemarks = document.getElementById('gaReleaseSupportRemarks');
    const releaseSupportSubmit = document.getElementById('gaReleaseSupportSubmit');
    const forwardHistory = document.getElementById('gaForwardHistory');
    const forwardButton = document.getElementById('gaForward');
    const forwardModal = document.getElementById('gaForwardModal');
    const forwardForm = document.getElementById('gaForwardForm');
    const forwardJobId = document.getElementById('gaForwardJobId');
    const forwardCurrent = document.getElementById('gaForwardCurrent');
    const forwardTo = document.getElementById('gaForwardTo');
    const forwardReason = document.getElementById('gaForwardReason');
    const forwardRemarks = document.getElementById('gaForwardRemarks');
    const forwardSubmit = document.getElementById('gaForwardSubmit');
    let activeData = null;

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>'"]/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[char];
        });
    }

    function info(label, value) {
        return '<div><span class="info-label">' + escapeHtml(label) + '</span><div class="info-value">' + escapeHtml(value || '-') + '</div></div>';
    }

    function closeDrawer() {
        drawer.classList.remove('open');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('drawer-open');
    }

    function renderRoute(data) {
        const transfers = Array.isArray(data.route_history) ? data.route_history : [];
        const nodes = [];
        const origin = String(data.origin || '').trim();
        if (origin) nodes.push({label: origin, current: false});
        if (transfers.length) {
            const firstFrom = transfers[0].from_label || transfers[0].from || '';
            if (firstFrom && (!nodes.length || nodes[nodes.length - 1].label !== firstFrom)) nodes.push({label: firstFrom, current: false});
            transfers.forEach(function (item, index) {
                const label = item.to_label || item.to || '';
                if (label && (!nodes.length || nodes[nodes.length - 1].label !== label)) nodes.push({label: label, current: index === transfers.length - 1});
            });
        } else {
            const current = data.workspace_label || data.workspace || '';
            if (current && (!nodes.length || nodes[nodes.length - 1].label !== current)) nodes.push({label: current, current: true});
        }
        routeStrip.innerHTML = nodes.map(function (node, index) {
            return (index ? '<span class="route-arrow">→</span>' : '') + '<span class="route-node' + (node.current ? ' current' : '') + '">' + escapeHtml(node.label) + '</span>';
        }).join('');
        forwardHistory.innerHTML = transfers.length ? transfers.slice().reverse().map(function (item) {
            const route = (item.from_label || item.from || '-') + ' → ' + (item.to_label || item.to || '-');
            const meta = [item.at || '', item.by ? 'By ' + item.by : '', item.reason || ''].filter(Boolean).join(' · ');
            return '<div class="forward-history-row"><b>' + escapeHtml(route) + '</b><span>' + escapeHtml(meta) + '</span>' + (item.remarks ? '<span>Remark: ' + escapeHtml(item.remarks) + '</span>' : '') + '</div>';
        }).join('') : '<div class="sub">Original Goldsmith assignment. No forwarding history yet.</div>';
        const supportHistory = Array.isArray(data.support_history) ? data.support_history : [];
        if (supportHistory.length) {
            forwardHistory.innerHTML += supportHistory.slice().reverse().map(function (item) {
                const label = item.status === 'RELEASED' ? 'OMOA released Job to SW Asia' : (item.status === 'COMPLETED' ? 'Processed by OMOA' : 'Handled by OMOA');
                const meta = [item.handled_at || '', item.handled_by ? 'By ' + item.handled_by : '', item.release_reason || ''].filter(Boolean).join(' · ');
                return '<div class="forward-history-row"><b>' + escapeHtml(label) + '</b><span>' + escapeHtml(meta) + '</span>' + (item.release_remarks ? '<span>Note: ' + escapeHtml(item.release_remarks) + '</span>' : '') + '</div>';
            }).join('');
        }
    }

    function closeForwardModal() {
        forwardModal.classList.remove('open');
        forwardModal.setAttribute('aria-hidden', 'true');
        if (forwardSubmit) { forwardSubmit.disabled = false; forwardSubmit.textContent = 'Forward Job'; }
    }

    function openForwardModal() {
        if (!activeData || !activeData.can_forward) return;
        forwardJobId.value = activeData.job_id || '';
        forwardCurrent.textContent = activeData.workspace_label || activeData.workspace || '-';
        forwardTo.innerHTML = '<option value="">Select Goldsmith workspace</option>';
        (activeData.forward_options || []).forEach(function (item) {
            const option = document.createElement('option'); option.value = item.value || ''; option.textContent = item.label || item.value || ''; forwardTo.appendChild(option);
        });
        forwardReason.innerHTML = '<option value="">Select reason</option>';
        (activeData.forward_reasons || []).forEach(function (item) {
            const option = document.createElement('option'); option.value = item.value || ''; option.textContent = item.label || item.value || ''; forwardReason.appendChild(option);
        });
        forwardRemarks.value = '';
        forwardRemarks.required = false;
        forwardModal.classList.add('open');
        forwardModal.setAttribute('aria-hidden', 'false');
        setTimeout(function () { forwardTo.focus(); }, 40);
    }


    function closeReleaseSupportModal() {
        releaseSupportModal.classList.remove('open');
        releaseSupportModal.setAttribute('aria-hidden', 'true');
        if (releaseSupportSubmit) { releaseSupportSubmit.disabled = false; releaseSupportSubmit.textContent = 'Release Job'; }
    }

    function openReleaseSupportModal() {
        if (!activeData || !activeData.can_release_support) return;
        releaseSupportJobId.value = activeData.job_id || '';
        releaseSupportReason.innerHTML = '<option value="">Select reason</option>';
        (activeData.release_reasons || []).forEach(function (item) {
            const option = document.createElement('option'); option.value = item.value || ''; option.textContent = item.label || item.value || ''; releaseSupportReason.appendChild(option);
        });
        releaseSupportRemarks.value = '';
        releaseSupportRemarks.required = false;
        releaseSupportModal.classList.add('open');
        releaseSupportModal.setAttribute('aria-hidden', 'false');
        setTimeout(function () { releaseSupportReason.focus(); }, 40);
    }

    function openDrawer(data) {
        activeData = data;
        jobIdField.value = data.job_id || '';
        completionField.value = data.completion_date || '';
        releaseField.value = data.release_raw_material || '';
        remarksField.value = data.remarks || '';
        statusField.value = data.status || 'PENDING';
        const completedOption = statusField.querySelector('option[value="COMPLETED"]');
        if (completedOption) completedOption.disabled = false;
        remarksLabel.textContent = data.remarks_label || 'Workspace Remarks';
        let helperText = (data.processing_workspace_label || data.workspace_label || data.workspace || '') + ' options only.';
        if (data.full_payment_pending) helperText = 'Fully Paid receipt is still with Billing. Goldsmith may complete; client release stays locked until approval.';
        if (data.payment_needs_fix) helperText = 'Payment needs Branch correction. Goldsmith may continue and complete; client release stays locked.';
        if (data.first_payment_pending) helperText = 'Billing is still checking the first payment. Goldsmith may complete; client release stays locked until payment is cleared.';
        if (data.can_handle) helperText = data.support_action_label === 'Take Over Job'
            ? 'SW Asia already started this Job. Select Take Over Job if OMOA needs to continue the Goldsmith work.'
            : 'This SW Asia Job is available for OMOA. Select Handle Job to start processing.';
        if (data.support_handler_label && data.support_status === 'ACTIVE') helperText = data.can_process
            ? 'This SW Asia Job is currently handled by OMOA.'
            : 'Handled by OMOA. You can monitor progress here while OMOA processes the Job.';
        helper.textContent = helperText;

        actualField.innerHTML = '<option value="">Select actual Goldsmith</option>';
        (data.actual_options || []).forEach(function (name) {
            const option = document.createElement('option');
            option.value = name;
            option.textContent = name;
            if (String(data.actual_goldsmith || '').toLowerCase() === String(name).toLowerCase()) option.selected = true;
            actualField.appendChild(option);
        });

        overview.innerHTML = info('Job No.', data.job_no)
            + (data.lwf_no ? info('LWF No.', data.lwf_no) : '')
            + info('Customer', [data.customer, data.contact].filter(Boolean).join(' · '))
            + info('Type', data.type)
            + info('Goldsmith Workspace', data.workspace_label)
            + (data.support_handler_label && data.support_status !== 'RELEASED' ? info('Handled by', data.support_handler_label) : '')
            + info('Origin Branch', data.origin)
            + info('Date Needed', data.due_date);

        const grouped = {};
        (data.services || []).forEach(function (service) {
            const key = String(service.item_no || 1) + '|' + String(service.category || 'Item');
            if (!grouped[key]) grouped[key] = {item_no: service.item_no || 1, category: service.category || 'Item', services: []};
            grouped[key].services.push(service.service || '-');
        });
        renderRoute(data);

        servicesBox.innerHTML = Object.keys(grouped).length ? Object.keys(grouped).map(function (key) {
            const item = grouped[key];
            return '<div class="service-item"><b>Item ' + escapeHtml(item.item_no) + ' — ' + escapeHtml(item.category) + '</b><span>• ' + item.services.map(escapeHtml).join('<br>• ') + '</span></div>';
        }).join('') : '<div class="sub">No service details available.</div>';

        const timelineRows = [];
        timelineRows.push('<div class="timeline-row"><b>Ticket Created</b>' + escapeHtml(data.created_at || '-') + '</div>');
        if (data.started_at && data.started_at !== '-') timelineRows.push('<div class="timeline-row"><b>Goldsmith Processing Started</b>' + escapeHtml(data.started_at) + '</div>');
        (data.timeline || []).forEach(function (entry) {
            timelineRows.push('<div class="timeline-row"><b>' + escapeHtml(String(entry.action || '').replaceAll('_', ' ')) + '</b>' + escapeHtml(entry.created_at || '') + (entry.details ? '<br>' + escapeHtml(entry.details) : '') + '</div>');
        });
        if (data.completed_at && data.completed_at !== '-') timelineRows.push('<div class="timeline-row"><b>Goldsmith Processing Completed</b>' + escapeHtml(data.completed_at) + '</div>');
        if (data.cancelled_at && data.cancelled_at !== '-') timelineRows.push('<div class="timeline-row"><b>Job Cancelled</b>' + escapeHtml(data.cancelled_at) + '</div>');
        timeline.innerHTML = timelineRows.join('');

        const canProcess = !!data.can_process;
        [actualField, statusField, releaseField, remarksField].forEach(function (field) { field.disabled = !canProcess; });
        saveButton.style.display = canProcess ? '' : 'none';
        forwardButton.style.display = data.can_forward ? '' : 'none';
        handleSupportButton.style.display = data.can_handle ? '' : 'none';
        if (data.can_handle) handleSupportButton.textContent = data.support_action_label || 'Handle Job';
        releaseSupportButton.style.display = data.can_release_support ? '' : 'none';
        document.getElementById('gaDrawerTitle').textContent = canProcess ? 'View & Process' : (data.can_handle ? 'SW Asia Job' : 'Goldsmith Details');
        if (processingTitle) processingTitle.textContent = canProcess
            ? 'Goldsmith Processing'
            : (data.can_handle
                ? (data.support_action_label === 'Take Over Job' ? 'Goldsmith Processing — OMOA Can Take Over' : 'Goldsmith Processing — Available for OMOA')
                : 'Goldsmith Progress — View Only');

        drawer.classList.add('open');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('drawer-open');
        setTimeout(function () { (canProcess ? actualField : (data.can_handle ? handleSupportButton : document.getElementById('gaDrawerClose'))).focus(); }, 40);
    }

    document.addEventListener('click', function (event) {
        const button = event.target && event.target.closest ? event.target.closest('.ga-open') : null;
        if (!button) return;
        const script = document.getElementById('ga-data-' + button.dataset.ticket);
        if (!script) return;
        try { openDrawer(JSON.parse(script.textContent)); } catch (error) { console.error(error); }
    });

    const autoOpenJobId = new URLSearchParams(window.location.search).get('open_job_id');
    if (autoOpenJobId) {
        const autoButton = document.querySelector('.ga-open[data-ticket="' + String(autoOpenJobId).replace(/[^0-9]/g, '') + '"]');
        if (autoButton) setTimeout(function () { autoButton.click(); }, 80);
    }

    function syncRemarksRequirement() {
        const required = statusField.value === 'UNABLE_TO_COMPLETE' || statusField.value === 'CANCELLED';
        remarksField.required = required;
    }
    statusField.addEventListener('change', syncRemarksRequirement);

    form.addEventListener('submit', function () {
        syncRemarksRequirement();
        if (!form.checkValidity()) return;
        saveButton.disabled = true;
        saveButton.textContent = 'Saving...';
    });


    handleSupportButton.addEventListener('click', function () {
        if (!activeData || !activeData.can_handle) return;
        handleSupportJobId.value = activeData.job_id || '';
        handleSupportButton.disabled = true;
        handleSupportButton.textContent = activeData.support_action_label === 'Take Over Job' ? 'Taking over...' : 'Opening...';
        handleSupportForm.submit();
    });
    releaseSupportButton.addEventListener('click', openReleaseSupportModal);
    document.getElementById('gaReleaseSupportClose').addEventListener('click', closeReleaseSupportModal);
    document.getElementById('gaReleaseSupportCancel').addEventListener('click', closeReleaseSupportModal);
    releaseSupportModal.addEventListener('click', function (event) { if (event.target === releaseSupportModal) closeReleaseSupportModal(); });
    releaseSupportReason.addEventListener('change', function () { releaseSupportRemarks.required = releaseSupportReason.value === 'OTHER'; });
    releaseSupportForm.addEventListener('submit', function () {
        releaseSupportRemarks.required = releaseSupportReason.value === 'OTHER';
        if (!releaseSupportForm.checkValidity()) return;
        releaseSupportSubmit.disabled = true;
        releaseSupportSubmit.textContent = 'Releasing...';
    });
    forwardButton.addEventListener('click', openForwardModal);
    document.getElementById('gaForwardClose').addEventListener('click', closeForwardModal);
    document.getElementById('gaForwardCancel').addEventListener('click', closeForwardModal);
    forwardModal.addEventListener('click', function (event) { if (event.target === forwardModal) closeForwardModal(); });
    forwardReason.addEventListener('change', function () { forwardRemarks.required = forwardReason.value === 'OTHER'; });
    forwardForm.addEventListener('submit', function () {
        forwardRemarks.required = forwardReason.value === 'OTHER';
        if (!forwardForm.checkValidity()) return;
        forwardSubmit.disabled = true;
        forwardSubmit.textContent = 'Forwarding...';
    });

    document.getElementById('gaDrawerClose').addEventListener('click', closeDrawer);
    document.getElementById('gaCancel').addEventListener('click', closeDrawer);
    drawer.addEventListener('click', function (event) { if (event.target === drawer) closeDrawer(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { if (releaseSupportModal.classList.contains('open')) closeReleaseSupportModal(); else if (forwardModal.classList.contains('open')) closeForwardModal(); else closeDrawer(); } });
})();
</script>
</body>
</html>
