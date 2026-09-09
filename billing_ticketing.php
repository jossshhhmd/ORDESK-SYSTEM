<?php
/* PATCH 364: BSR records moved to dedicated BSR Ticketing; generic Billing queue now excludes BSR workflows. */
/* PATCH 359: Generic Batch Billing Request with editable generated dates and shared ticket attachments. */
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 48: Billing Dispatch Open Form + Default Font Fix
Migrated from uploaded Apps Script Billing Ticketing v3.0.
- Branch -> Billing ticket request
- Billing -> Branch dispatch
- Multiple item rows
- Attachments
- Workflow actions
- History logs
- Role-based Billing / Branch UI
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("BILLING", "Only Billing and branch accounts can open Billing Ticketing.");
ordesk_require_module_manage_on_post("BILLING");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");
$sc_tag = strtoupper($_SESSION["sc_tag"] ?? "");

$BRANCHES = ["OFAR", "OBIC", "OGAL", "OMEG", "OMOA", "ORMI"];
$BILLING_RECEIVER = "BILLING";
$STATUSES = ["PENDING", "APPROVED", "READY FOR DISPATCH", "IN TRANSIT", "RECEIVED", "COMPLETED", "NEED REVISION", "CANCELLED"];

$isBillingUser = ($role === "ADMIN" || $department === "BILLING" || $department === "BILLING AND COLLECTION");
$isBranchUser = ($role === "RETAIL" && $branch !== "");

if (!$isBillingUser && !$isBranchUser) {
    ordesk_forbidden("Only Billing and branch accounts can open Billing Ticketing.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function flashBilling($type, $message) {
    $_SESSION["billing_" . $type] = $message;
}

function getFlashBilling($type) {
    $key = "billing_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function redirectBilling($query = "") {
    $target = "billing_ticketing.php";

    if ($query !== "") {
        $target .= $query;
    }

    header("Location: " . $target);
    exit;
}

function billingColumnExists($conn, $table, $column) {
    $table = preg_replace('/[^A-Za-z0-9_]/', '', (string)$table);
    $column = preg_replace('/[^A-Za-z0-9_]/', '', (string)$column);
    if ($table === '' || $column === '') return false;
    $res = @mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '" . mysqli_real_escape_string($conn, $column) . "'");
    return $res && mysqli_num_rows($res) > 0;
}

function ensureBillingTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(80) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            created_by_email VARCHAR(150) NULL,
            sender_branch VARCHAR(50) NOT NULL,
            receiver VARCHAR(50) NOT NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
            remarks TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            completed_at DATETIME NULL,
            ticket_type VARCHAR(40) NOT NULL DEFAULT 'GENERAL',
            INDEX idx_ticket_no (ticket_no),
            INDEX idx_sender_branch (sender_branch),
            INDEX idx_receiver (receiver),
            INDEX idx_status (status),
            INDEX idx_created_at (created_at),
            INDEX idx_ticket_type (ticket_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if (!billingColumnExists($conn, "billing_tickets", "ticket_type")) {
        @mysqli_query($conn, "ALTER TABLE billing_tickets ADD COLUMN ticket_type VARCHAR(40) NOT NULL DEFAULT 'GENERAL' AFTER completed_at");
        @mysqli_query($conn, "ALTER TABLE billing_tickets ADD INDEX idx_ticket_type (ticket_type)");
    }

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_ticket_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            item_no INT NOT NULL DEFAULT 1,
            particulars VARCHAR(255) NOT NULL,
            details TEXT NOT NULL,
            reference_date DATE NULL,
            attachment_name VARCHAR(255) NULL,
            attachment_path VARCHAR(500) NULL,
            attachment_type VARCHAR(120) NULL,
            attachment_size INT NULL,
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            added_by INT NULL,
            added_by_email VARCHAR(150) NULL,
            INDEX idx_ticket_id (ticket_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_ticket_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            file_no INT NOT NULL DEFAULT 1,
            attachment_name VARCHAR(255) NOT NULL,
            attachment_path VARCHAR(500) NOT NULL,
            attachment_type VARCHAR(120) NULL,
            attachment_size INT NULL,
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            added_by INT NULL,
            added_by_email VARCHAR(150) NULL,
            INDEX idx_ticket_id (ticket_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_history_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NULL,
            ticket_no VARCHAR(80) NULL,
            action VARCHAR(80) NOT NULL,
            details TEXT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            branch VARCHAR(50) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ticket_id (ticket_id),
            INDEX idx_ticket_no (ticket_no),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // PATCH 364: move historical tickets explicitly labeled BSR into the dedicated BSR queue.
    @mysqli_query($conn, "
        UPDATE billing_tickets bt
        SET bt.ticket_type='BSR'
        WHERE COALESCE(bt.ticket_type,'GENERAL')='GENERAL'
          AND UPPER(COALESCE(bt.receiver,''))='BILLING'
          AND EXISTS (
              SELECT 1 FROM billing_ticket_items bi
              WHERE bi.ticket_id=bt.id
                AND UPPER(TRIM(COALESCE(bi.particulars,''))) IN ('BSR','BRANCH SALES REPORT')
          )
    ");
}

function billingUploadDir() {
    $dir = __DIR__ . "/uploads/billing_attachments";
    ordesk_ensure_upload_dir($dir);

    return $dir;
}

function saveBillingAttachment($inputName, $index, $ticketNo) {
    if (!isset($_FILES[$inputName])) {
        return ["name" => "", "path" => "", "type" => "", "size" => 0];
    }

    $file = $_FILES[$inputName];

    if (!isset($file["error"][$index]) || $file["error"][$index] === UPLOAD_ERR_NO_FILE) {
        return ["name" => "", "path" => "", "type" => "", "size" => 0];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $file["tmp_name"][$index] ?? "",
        $file["name"][$index] ?? "",
        $file["size"][$index] ?? 0,
        $file["error"][$index] ?? UPLOAD_ERR_NO_FILE,
        "Attachment on row " . ($index + 1)
    );

    if (!$fileInfo) {
        return ["name" => "", "path" => "", "type" => "", "size" => 0];
    }

    $safeTicket = preg_replace("/[^A-Za-z0-9_-]/", "_", $ticketNo);
    $newName = $safeTicket . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . "." . $fileInfo["extension"];

    $dir = billingUploadDir();
    $target = $dir . "/" . $newName;

    if (!move_uploaded_file($file["tmp_name"][$index], $target)) {
        throw new Exception("Failed saving attachment on row " . ($index + 1) . ".");
    }

    return [
        "name" => $fileInfo["original_name"],
        "path" => "uploads/billing_attachments/" . $newName,
        "type" => $fileInfo["mime"],
        "size" => $fileInfo["size"]
    ];
}

function saveBillingTicketAttachments($conn, $inputName, $ticketId, $ticketNo, $addedBy, $addedByEmail) {
    if (!isset($_FILES[$inputName])) {
        return 0;
    }

    $file = $_FILES[$inputName];
    $names = is_array($file["name"] ?? null) ? $file["name"] : [$file["name"] ?? ""];
    $count = count($names);
    $savedCount = 0;

    for ($i = 0; $i < $count; $i++) {
        $error = is_array($file["error"] ?? null) ? ($file["error"][$i] ?? UPLOAD_ERR_NO_FILE) : ($file["error"] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $tmpName = is_array($file["tmp_name"] ?? null) ? ($file["tmp_name"][$i] ?? "") : ($file["tmp_name"] ?? "");
        $originalName = is_array($file["name"] ?? null) ? ($file["name"][$i] ?? "") : ($file["name"] ?? "");
        $size = is_array($file["size"] ?? null) ? ($file["size"][$i] ?? 0) : ($file["size"] ?? 0);

        $fileInfo = ordesk_validate_uploaded_file($tmpName, $originalName, $size, $error, "Batch attachment " . ($i + 1));
        if (!$fileInfo) {
            continue;
        }

        $safeTicket = preg_replace("/[^A-Za-z0-9_-]/", "_", $ticketNo);
        $newName = $safeTicket . "_BATCH_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . "." . $fileInfo["extension"];
        $dir = billingUploadDir();
        $target = $dir . "/" . $newName;

        if (!move_uploaded_file($tmpName, $target)) {
            throw new Exception("Failed saving batch attachment " . ($i + 1) . ".");
        }

        $relativePath = "uploads/billing_attachments/" . $newName;
        $fileNo = $savedCount + 1;
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_ticket_attachments
             (ticket_id, file_no, attachment_name, attachment_path, attachment_type, attachment_size, added_by, added_by_email)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "iisssiis",
            $ticketId,
            $fileNo,
            $fileInfo["original_name"],
            $relativePath,
            $fileInfo["mime"],
            $fileInfo["size"],
            $addedBy,
            $addedByEmail
        );
        if (!mysqli_stmt_execute($stmt)) {
            @unlink($target);
            throw new Exception("Failed saving batch attachment record: " . mysqli_error($conn));
        }

        $savedCount++;
    }

    return $savedCount;
}

function generateBillingTicketNo() {
    return "BILL-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
}

function logBillingHistory($conn, $ticketId, $ticketNo, $action, $details, $oldStatus, $newStatus) {
    global $user_id, $email, $role, $branch;

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO billing_history_logs
         (ticket_id, ticket_no, action, details, old_status, new_status, updated_by, updated_by_email, role, branch)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    mysqli_stmt_bind_param(
        $stmt,
        "isssssisss",
        $ticketId,
        $ticketNo,
        $action,
        $details,
        $oldStatus,
        $newStatus,
        $user_id,
        $email,
        $role,
        $branch
    );

    mysqli_stmt_execute($stmt);
}

function getBillingTicket($conn, $ticketId) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_tickets WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function getBillingTicketItems($conn, $ticketId) {
    $items = [];
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_ticket_items WHERE ticket_id = ? ORDER BY item_no ASC, id ASC");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = $row;
        }
    }

    return $items;
}

function getBillingTicketAttachments($conn, $ticketId) {
    $files = [];
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_ticket_attachments WHERE ticket_id = ? ORDER BY file_no ASC, id ASC");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $files[] = $row;
        }
    }
    return $files;
}

function canAccessBillingTicket($ticket) {
    global $isBillingUser, $isBranchUser, $branch, $BILLING_RECEIVER;

    if (!$ticket) return false;
    if ($isBillingUser) return true;

    if ($isBranchUser) {
        return strtoupper($ticket["sender_branch"] ?? "") === $branch ||
               strtoupper($ticket["receiver"] ?? "") === $branch;
    }

    return false;
}

function isBranchRequestTicket($ticket) {
    global $BILLING_RECEIVER;
    return strtoupper($ticket["receiver"] ?? "") === $BILLING_RECEIVER &&
           strtoupper($ticket["sender_branch"] ?? "") !== $BILLING_RECEIVER;
}

function isBillingDispatchTicket($ticket) {
    global $BILLING_RECEIVER;
    return strtoupper($ticket["sender_branch"] ?? "") === $BILLING_RECEIVER &&
           strtoupper($ticket["receiver"] ?? "") !== $BILLING_RECEIVER;
}

function updateBillingStatus($conn, $ticket, $newStatus, $remarks, $actionName) {
    global $user_id, $email;

    $oldStatus = $ticket["status"];
    $ticketId = intval($ticket["id"]);
    $ticketNo = $ticket["ticket_no"];
    $completedAt = null;

    if ($newStatus === "COMPLETED") {
        $completedAt = date("Y-m-d H:i:s");
    }

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE billing_tickets
         SET status = ?,
             remarks = ?,
             updated_by = ?,
             updated_by_email = ?,
             completed_at = ?
         WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmt, "ssissi", $newStatus, $remarks, $user_id, $email, $completedAt, $ticketId);

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception("Failed to update ticket: " . mysqli_error($conn));
    }

    logBillingHistory($conn, $ticketId, $ticketNo, $actionName, $remarks ?: "Status updated.", $oldStatus, $newStatus);
}

function createBillingItems($conn, $ticketId, $ticketNo, $particulars, $details, $referenceDates, $addedBy, $addedByEmail) {
    $savedCount = 0;

    foreach ($particulars as $i => $particular) {
        $particular = trim((string)$particular);
        $detail = trim((string)($details[$i] ?? ""));
        $referenceDate = trim((string)($referenceDates[$i] ?? ""));

        if ($particular === "" && $detail === "") {
            continue;
        }

        if ($particular === "" || $detail === "") {
            throw new Exception("Particulars and Details are required on row " . ($i + 1) . ".");
        }

        $attachment = saveBillingAttachment("attachments", $i, $ticketNo);
        $itemNo = $savedCount + 1;
        $referenceDateValue = $referenceDate !== "" ? $referenceDate : null;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_ticket_items
             (ticket_id, item_no, particulars, details, reference_date, attachment_name, attachment_path, attachment_type, attachment_size, added_by, added_by_email)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "iissssssiss",
            $ticketId,
            $itemNo,
            $particular,
            $detail,
            $referenceDateValue,
            $attachment["name"],
            $attachment["path"],
            $attachment["type"],
            $attachment["size"],
            $addedBy,
            $addedByEmail
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed saving item row " . ($i + 1) . ": " . mysqli_error($conn));
        }

        $savedCount++;
    }

    if ($savedCount <= 0) {
        throw new Exception("Add at least one billing entry.");
    }

    return $savedCount;
}

function createBatchBillingItems($conn, $ticketId, $particulars, $details, $referenceDates, $addedBy, $addedByEmail) {
    $savedCount = 0;
    $rowCount = max(count($particulars), count($referenceDates));

    if ($rowCount > 100) {
        throw new Exception("A batch request can contain up to 100 entries only.");
    }

    for ($i = 0; $i < $rowCount; $i++) {
        $particular = trim((string)($particulars[$i] ?? ""));
        $detail = trim((string)($details[$i] ?? ""));
        $referenceDate = trim((string)($referenceDates[$i] ?? ""));

        if ($particular === "" && $referenceDate === "" && $detail === "") {
            continue;
        }
        if ($particular === "") {
            throw new Exception("Particulars are required on batch row " . ($i + 1) . ".");
        }
        if ($referenceDate === "") {
            throw new Exception("Reference Date is required on batch row " . ($i + 1) . ".");
        }
        $dateObj = DateTime::createFromFormat("Y-m-d", $referenceDate);
        if (!$dateObj || $dateObj->format("Y-m-d") !== $referenceDate) {
            throw new Exception("Invalid Reference Date on batch row " . ($i + 1) . ".");
        }

        $itemNo = $savedCount + 1;
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_ticket_items
             (ticket_id, item_no, particulars, details, reference_date, attachment_name, attachment_path, attachment_type, attachment_size, added_by, added_by_email)
             VALUES (?, ?, ?, ?, ?, '', '', '', 0, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "iisssis",
            $ticketId,
            $itemNo,
            $particular,
            $detail,
            $referenceDate,
            $addedBy,
            $addedByEmail
        );
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed saving batch row " . ($i + 1) . ": " . mysqli_error($conn));
        }
        $savedCount++;
    }

    if ($savedCount <= 0) {
        throw new Exception("Generate or add at least one dated batch entry.");
    }

    return $savedCount;
}

function statusClassBilling($status) {
    $status = strtoupper($status);

    if ($status === "PENDING") return "pending";
    if ($status === "APPROVED") return "approved";
    if ($status === "READY FOR DISPATCH") return "ready";
    if ($status === "IN TRANSIT") return "transit";
    if ($status === "RECEIVED") return "received";
    if ($status === "COMPLETED") return "completed";
    if ($status === "NEED REVISION") return "revision";
    if ($status === "CANCELLED") return "cancelled";

    return "neutral";
}

function formatBillingDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    if (!$ts) return $value;
    return date("M d, Y h:i A", $ts);
}

function fetchBillingTickets($conn, $mode, $statusFilter, $branchFilter, $search) {
    global $isBillingUser, $isBranchUser, $branch, $BILLING_RECEIVER;

    $where = ["COALESCE(bt.ticket_type,'GENERAL')='GENERAL'"];
    $params = [];
    $types = "";

    if ($isBranchUser) {
        $where[] = "(sender_branch = ? OR receiver = ?)";
        $params[] = $branch;
        $params[] = $branch;
        $types .= "ss";
    }

    if ($mode === "branch_requests") {
        $where[] = "receiver = ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
        $where[] = "sender_branch <> ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
    } elseif ($mode === "dispatches") {
        $where[] = "sender_branch = ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
        $where[] = "receiver <> ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
    } elseif ($mode === "my_requests" && $isBranchUser) {
        $where[] = "sender_branch = ?";
        $params[] = $branch;
        $types .= "s";
        $where[] = "receiver = ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
    } elseif ($mode === "incoming" && $isBranchUser) {
        $where[] = "sender_branch = ?";
        $params[] = $BILLING_RECEIVER;
        $types .= "s";
        $where[] = "receiver = ?";
        $params[] = $branch;
        $types .= "s";
    }

    if ($statusFilter !== "") {
        $where[] = "status = ?";
        $params[] = $statusFilter;
        $types .= "s";
    }

    if ($branchFilter !== "") {
        if ($mode === "dispatches") {
            $where[] = "receiver = ?";
        } else {
            $where[] = "sender_branch = ?";
        }
        $params[] = $branchFilter;
        $types .= "s";
    }

    if ($search !== "") {
        $where[] = "(ticket_no LIKE ? OR sender_branch LIKE ? OR receiver LIKE ? OR remarks LIKE ?)";
        $like = "%" . $search . "%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= "ssss";
    }

    $sql = "SELECT bt.*,
                   (SELECT COUNT(*) FROM billing_ticket_items bti WHERE bti.ticket_id = bt.id) AS item_count,
                   (SELECT COUNT(*) FROM billing_ticket_attachments bta WHERE bta.ticket_id = bt.id) AS attachment_count
            FROM billing_tickets bt";

    if (count($where) > 0) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY bt.updated_at DESC, bt.created_at DESC LIMIT 100";

    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return $rows;
    }

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

ensureBillingTables($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    try {
        if ($action === "create_branch_request") {
            if (!$isBranchUser && !$isBillingUser) {
                throw new Exception("Only branch users can create branch billing requests.");
            }

            $sender = $isBranchUser ? $branch : strtoupper($_POST["sender_branch"] ?? "");
            if (!in_array($sender, $BRANCHES, true)) {
                throw new Exception("Invalid sender branch.");
            }

            $requestMode = strtolower(trim((string)($_POST["request_mode"] ?? "regular")));
            if (!in_array($requestMode, ["regular", "batch"], true)) {
                $requestMode = "regular";
            }
            $particulars = $_POST["particulars"] ?? [];
            $details = $_POST["details"] ?? [];
            $referenceDates = $_POST["reference_date"] ?? [];
            foreach ((array)$particulars as $billingParticular) {
                if (in_array(strtoupper(trim((string)$billingParticular)), ["BSR", "BRANCH SALES REPORT"], true)) {
                    throw new Exception("Please use BSR Ticketing for BSR submissions.");
                }
            }
            $batchNote = $requestMode === "batch" ? trim((string)($_POST["batch_note"] ?? "")) : "";
            $ticketNo = generateBillingTicketNo();

            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO billing_tickets
                 (ticket_no, created_by, created_by_email, sender_branch, receiver, status, remarks, updated_by, updated_by_email, ticket_type)
                 VALUES (?, ?, ?, ?, ?, 'PENDING', ?, ?, ?, 'GENERAL')"
            );

            mysqli_stmt_bind_param($stmt, "sissssis", $ticketNo, $user_id, $email, $sender, $BILLING_RECEIVER, $batchNote, $user_id, $email);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed creating ticket: " . mysqli_error($conn));
            }

            $ticketId = mysqli_insert_id($conn);
            if ($requestMode === "batch") {
                $savedCount = createBatchBillingItems($conn, $ticketId, $particulars, $details, $referenceDates, $user_id, $email);
                $attachmentCount = saveBillingTicketAttachments($conn, "batch_attachments", $ticketId, $ticketNo, $user_id, $email);
                if ($attachmentCount <= 0) {
                    throw new Exception("Please upload at least one attachment for the batch request.");
                }
                logBillingHistory($conn, $ticketId, $ticketNo, "CREATE_BATCH_TICKET", "Batch ticket sent to Billing with " . $savedCount . " dated entry/entries and " . $attachmentCount . " shared attachment(s).", "", "PENDING");
            } else {
                $savedCount = createBillingItems($conn, $ticketId, $ticketNo, $particulars, $details, $referenceDates, $user_id, $email);
                logBillingHistory($conn, $ticketId, $ticketNo, "CREATE_TICKET", "Ticket sent to Billing with " . $savedCount . " item(s).", "", "PENDING");
            }

            mysqli_commit($conn);
            flashBilling("success", "Ticket sent to Billing: " . $ticketNo);
            redirectBilling("?mode=my_requests");
        }

        if ($action === "create_billing_dispatch") {
            if (!$isBillingUser) {
                throw new Exception("Only Billing users can create dispatches.");
            }

            $targetBranch = strtoupper(trim($_POST["target_branch"] ?? ""));
            $remarks = trim($_POST["remarks"] ?? "Created by Billing for branch dispatch.");

            if (!in_array($targetBranch, $BRANCHES, true)) {
                throw new Exception("Please select a valid target branch.");
            }

            $particulars = $_POST["particulars"] ?? [];
            $details = $_POST["details"] ?? [];
            $referenceDates = $_POST["reference_date"] ?? [];
            $ticketNo = generateBillingTicketNo();

            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO billing_tickets
                 (ticket_no, created_by, created_by_email, sender_branch, receiver, status, remarks, updated_by, updated_by_email, ticket_type)
                 VALUES (?, ?, ?, 'BILLING', ?, 'READY FOR DISPATCH', ?, ?, ?, 'GENERAL')"
            );

            mysqli_stmt_bind_param($stmt, "sisssis", $ticketNo, $user_id, $email, $targetBranch, $remarks, $user_id, $email);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed creating dispatch: " . mysqli_error($conn));
            }

            $ticketId = mysqli_insert_id($conn);
            $savedCount = createBillingItems($conn, $ticketId, $ticketNo, $particulars, $details, $referenceDates, $user_id, $email);

            logBillingHistory($conn, $ticketId, $ticketNo, "CREATE_BILLING_DISPATCH", "Billing created dispatch for " . $targetBranch . " with " . $savedCount . " item(s).", "", "READY FOR DISPATCH");

            mysqli_commit($conn);
            flashBilling("success", "Billing dispatch created for " . $targetBranch . ": " . $ticketNo);
            redirectBilling("?mode=dispatches");
        }

        if ($action === "ticket_action") {
            $ticketId = intval($_POST["ticket_id"] ?? 0);
            $ticketAction = strtoupper(trim($_POST["ticket_action"] ?? ""));
            $remarks = trim($_POST["remarks"] ?? "");

            $ticket = getBillingTicket($conn, $ticketId);

            if (!$ticket || !canAccessBillingTicket($ticket)) {
                throw new Exception("Ticket not found or no access.");
            }
            if (strtoupper((string)($ticket["ticket_type"] ?? "GENERAL")) !== "GENERAL") {
                throw new Exception("This record is managed in BSR Ticketing.");
            }

            $oldStatus = strtoupper($ticket["status"]);
            $newStatus = "";

            if ($ticketAction === "CANCEL") {
                if (!$isBillingUser) {
                    throw new Exception("Only Billing/Admin can cancel billing tickets.");
                }
                if (in_array($oldStatus, ["COMPLETED", "CANCELLED"], true)) {
                    throw new Exception("This ticket cannot be cancelled.");
                }
                if ($remarks === "") {
                    throw new Exception("Remarks are required for cancel.");
                }
                $newStatus = "CANCELLED";
            } elseif (isBranchRequestTicket($ticket)) {
                if (!$isBillingUser) {
                    throw new Exception("Only Billing/Admin can update branch requests.");
                }

                if ($ticketAction === "APPROVE" && in_array($oldStatus, ["PENDING", "NEED REVISION"], true)) {
                    $newStatus = "APPROVED";
                    $remarks = $remarks ?: "Approved by Billing.";
                } elseif ($ticketAction === "NEED_REVISION" && in_array($oldStatus, ["PENDING", "APPROVED"], true)) {
                    if ($remarks === "") {
                        throw new Exception("Remarks are required for Need Revision.");
                    }
                    $newStatus = "NEED REVISION";
                } elseif ($ticketAction === "RECEIVE_BILLING" && $oldStatus === "APPROVED") {
                    $newStatus = "RECEIVED";
                    $remarks = $remarks ?: "Received by Billing.";
                } elseif ($ticketAction === "COMPLETE" && $oldStatus === "RECEIVED") {
                    $newStatus = "COMPLETED";
                    $remarks = $remarks ?: "Ticket completed by Billing.";
                }
            } elseif (isBillingDispatchTicket($ticket)) {
                if ($ticketAction === "MARK_IN_TRANSIT" && $isBillingUser && $oldStatus === "READY FOR DISPATCH") {
                    $newStatus = "IN TRANSIT";
                    $remarks = $remarks ?: "Marked as in transit.";
                } elseif ($ticketAction === "RECEIVE_BRANCH" && $isBranchUser && strtoupper($ticket["receiver"]) === $branch && in_array($oldStatus, ["READY FOR DISPATCH", "IN TRANSIT"], true)) {
                    $newStatus = "RECEIVED";
                    $remarks = $remarks ?: "Received by branch.";
                } elseif ($ticketAction === "COMPLETE" && $isBillingUser && $oldStatus === "RECEIVED") {
                    $newStatus = "COMPLETED";
                    $remarks = $remarks ?: "Ticket completed by Billing.";
                }
            }

            if ($newStatus === "") {
                throw new Exception("Invalid action for current route/status.");
            }

            updateBillingStatus($conn, $ticket, $newStatus, $remarks, "ACTION_" . $ticketAction);

            flashBilling("success", "Ticket updated to " . $newStatus . ".");
            redirectBilling("?mode=" . urlencode($_POST["return_mode"] ?? "dashboard"));
        }
    } catch (Throwable $e) {
        if (mysqli_errno($conn)) {
            @mysqli_rollback($conn);
        }

        flashBilling("error", $e->getMessage());
        redirectBilling("?mode=" . urlencode($_POST["return_mode"] ?? "dashboard"));
    }
}

$mode = $_GET["mode"] ?? "dashboard";

if ($isBillingUser) {
    if (!in_array($mode, ["dashboard", "branch_requests", "dispatches", "history"], true)) {
        $mode = "dashboard";
    }
} else {
    if (!in_array($mode, ["dashboard", "submit", "my_requests", "incoming", "history"], true)) {
        $mode = "dashboard";
    }
}

$statusFilter = strtoupper(trim($_GET["status"] ?? ""));
if (!in_array($statusFilter, $STATUSES, true)) {
    $statusFilter = "";
}

$branchFilter = strtoupper(trim($_GET["branch"] ?? ""));
if (!in_array($branchFilter, $BRANCHES, true)) {
    $branchFilter = "";
}

$search = trim($_GET["search"] ?? "");
$selectedTicketId = intval($_GET["ticket_id"] ?? 0);

$totalTickets = 0;
$pendingCount = 0;
$approvedCount = 0;
$readyCount = 0;
$transitCount = 0;
$receivedCount = 0;
$completedCount = 0;
$revisionCount = 0;
$cancelledCount = 0;

$statsRows = fetchBillingTickets($conn, "dashboard", "", "", "");
foreach ($statsRows as $row) {
    $totalTickets++;
    $st = strtoupper($row["status"]);

    if ($st === "PENDING") $pendingCount++;
    if ($st === "APPROVED") $approvedCount++;
    if ($st === "READY FOR DISPATCH") $readyCount++;
    if ($st === "IN TRANSIT") $transitCount++;
    if ($st === "RECEIVED") $receivedCount++;
    if ($st === "COMPLETED") $completedCount++;
    if ($st === "NEED REVISION") $revisionCount++;
    if ($st === "CANCELLED") $cancelledCount++;
}

$listMode = $mode;
if ($mode === "dashboard") {
    $listMode = $isBillingUser ? "branch_requests" : "my_requests";
}
if ($mode === "submit" && $isBranchUser) {
    $listMode = "my_requests";
}
if ($mode === "history") {
    $listMode = "dashboard";
}

$tickets = fetchBillingTickets($conn, $listMode, $statusFilter, $branchFilter, $search);

// PATCH 249: Billing workspaces open a task immediately instead of showing a passive list first.
if ($isBillingUser && $selectedTicketId <= 0 && $mode !== "history" && count($tickets) > 0) {
    $candidateId = 0;
    foreach ($tickets as $ticketRow) {
        $candidateStatus = strtoupper(trim((string)($ticketRow["status"] ?? "")));
        if (!in_array($candidateStatus, ["COMPLETED", "CANCELLED"], true)) {
            $candidateId = intval($ticketRow["id"] ?? 0);
            break;
        }
    }
    if ($candidateId <= 0) $candidateId = intval($tickets[0]["id"] ?? 0);
    $selectedTicketId = $candidateId;
}

$selectedTicket = null;
$selectedItems = [];
$selectedAttachments = [];
if ($selectedTicketId > 0) {
    $selectedTicket = getBillingTicket($conn, $selectedTicketId);
    if ($selectedTicket && canAccessBillingTicket($selectedTicket) && strtoupper((string)($selectedTicket["ticket_type"] ?? "GENERAL")) === "GENERAL") {
        $selectedItems = getBillingTicketItems($conn, intval($selectedTicket["id"]));
        $selectedAttachments = getBillingTicketAttachments($conn, intval($selectedTicket["id"]));
    } else {
        $selectedTicket = null;
    }
}

$historyRows = [];
if ($mode === "history") {
    if ($isBillingUser) {
        $result = mysqli_query($conn, "SELECT h.* FROM billing_history_logs h INNER JOIN billing_tickets t ON t.id=h.ticket_id WHERE COALESCE(t.ticket_type,'GENERAL')='GENERAL' ORDER BY h.created_at DESC LIMIT 100");
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) $historyRows[] = $row;
        }
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT h.*
             FROM billing_history_logs h
             INNER JOIN billing_tickets t ON t.id = h.ticket_id
             WHERE COALESCE(t.ticket_type,'GENERAL')='GENERAL'
               AND (t.sender_branch = ? OR t.receiver = ?)
             ORDER BY h.created_at DESC
             LIMIT 100"
        );
        mysqli_stmt_bind_param($stmt, "ss", $branch, $branch);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) $historyRows[] = $row;
        }
    }
}

$success = getFlashBilling("success");
$error = getFlashBilling("error");

function pageLink($mode, $extra = []) {
    $params = array_merge(["mode" => $mode], $extra);
    return "billing_ticketing.php?" . http_build_query($params);
}

function renderItemBuilder($targetBranchSelect = false) {
    ?>
    <div class="item-builder">
        <div class="item-row">
            <div>
                <label>Particulars</label>
                <input type="text" name="particulars[]" placeholder="Document / concern / item" required>
            </div>

            <div>
                <label>Details / Explanation</label>
                <textarea name="details[]" placeholder="Details or explanation..." required></textarea>
            </div>

            <div>
                <label>Reference Date</label>
                <input type="date" name="reference_date[]">
            </div>

            <div>
                <label>Attachment</label>
                <input type="file" name="attachments[]" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
            </div>

            <div class="row-action">
                <button type="button" class="btn btn-light remove-item">Remove</button>
            </div>
        </div>
    </div>

    <button type="button" class="btn btn-soft add-item-btn">+ Add Another Entry</button>
    <?php
}

function renderBatchRequestBuilder() {
    ?>
    <div class="batch-request-builder" data-batch-builder>
        <div class="batch-setup-grid">
            <div>
                <label>Default Particulars <span class="required-mark">*</span></label>
                <input type="text" class="batch-default-particulars" placeholder="Example: BSR, Sales Report, Deposit Slip" autocomplete="off">
                <small>Used for generated rows. Every row can still be edited.</small>
            </div>
            <div>
                <label>Batch Note</label>
                <input type="text" name="batch_note" placeholder="Optional note for the whole batch" autocomplete="off">
                <small>Shown to Billing once for the whole ticket.</small>
            </div>
        </div>

        <div class="batch-date-tool">
            <div>
                <label>Start Date</label>
                <input type="date" class="batch-start-date">
            </div>
            <div>
                <label>End Date</label>
                <input type="date" class="batch-end-date">
            </div>
            <button type="button" class="btn btn-soft batch-generate-dates">Generate Dates</button>
            <button type="button" class="btn btn-light batch-add-row">+ Add Date</button>
        </div>
        <div class="batch-helper">Generate a date range, then edit or remove any date before submitting.</div>

        <div class="batch-rows-wrap">
            <div class="batch-rows-head">
                <span>Date</span><span>Particulars</span><span>Row Note</span><span></span>
            </div>
            <div class="batch-rows" data-batch-rows></div>
            <div class="batch-empty" data-batch-empty>No entries yet. Choose a date range and click <b>Generate Dates</b>, or add a date manually.</div>
        </div>

        <div class="batch-attachments-box">
            <div>
                <strong>Batch Attachments <span class="required-mark">*</span></strong>
                <p>Upload one photo containing all BSRs/documents, or select several photos/PDFs at once. These files support the whole batch.</p>
            </div>
            <input type="file" name="batch_attachments[]" class="batch-attachments-input" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" multiple required>
            <div class="batch-file-summary" data-batch-file-summary>No files selected yet.</div>
        </div>
        <div class="batch-ready-summary" data-batch-ready-summary>0 entries ready</div>
    </div>
    <?php
}

function renderTicketLevelAttachments($attachments) {
    if (count($attachments) <= 0) return;
    ?>
    <section class="billing-shared-files">
        <div class="billing-shared-files-head">
            <div>
                <strong>Batch Attachments</strong>
                <small><?php echo count($attachments); ?> shared file(s) for this ticket</small>
            </div>
            <span class="pill neutral">Shared</span>
        </div>
        <div class="billing-shared-files-list">
            <?php foreach ($attachments as $file): ?>
                <a class="billing-shared-file" href="<?php echo h($file["attachment_path"]); ?>" target="_blank" rel="noopener">
                    <span><?php echo h($file["attachment_name"]); ?></span>
                    <b>Open File</b>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function renderTicketActions($ticket, $mode) {
    global $isBillingUser, $isBranchUser, $branch;

    $status = strtoupper($ticket["status"]);
    $ticketId = intval($ticket["id"]);
    $forms = [];

    $makeForm = function ($action, $label, $class = "btn-primary", $placeholder = "Remarks optional") use ($ticketId, $mode) {
        $csrf = csrf_field();
        return '
        <form method="POST" class="mini-action">
            ' . $csrf . '
            <input type="hidden" name="action" value="ticket_action">
            <input type="hidden" name="ticket_id" value="' . intval($ticketId) . '">
            <input type="hidden" name="ticket_action" value="' . h($action) . '">
            <input type="hidden" name="return_mode" value="' . h($mode) . '">
            <input type="text" name="remarks" placeholder="' . h($placeholder) . '">
            <button type="submit" class="btn ' . h($class) . '">' . h($label) . '</button>
        </form>';
    };

    if (isBranchRequestTicket($ticket) && $isBillingUser) {
        if (in_array($status, ["PENDING", "NEED REVISION"], true)) {
            $forms[] = $makeForm("APPROVE", "Approve", "btn-primary");
        }

        if (in_array($status, ["PENDING", "APPROVED"], true)) {
            $forms[] = $makeForm("NEED_REVISION", "Need Revision", "btn-warning", "Required remarks");
        }

        if ($status === "APPROVED") {
            $forms[] = $makeForm("RECEIVE_BILLING", "Receive to Billing", "btn-success");
        }

        if ($status === "RECEIVED") {
            $forms[] = $makeForm("COMPLETE", "Complete", "btn-success");
        }

        if (!in_array($status, ["COMPLETED", "CANCELLED"], true)) {
            $forms[] = $makeForm("CANCEL", "Cancel", "btn-danger", "Required remarks");
        }
    }

    if (isBillingDispatchTicket($ticket)) {
        if ($isBillingUser && $status === "READY FOR DISPATCH") {
            $forms[] = $makeForm("MARK_IN_TRANSIT", "Mark In Transit", "btn-primary");
        }

        if ($isBranchUser && strtoupper($ticket["receiver"]) === $branch && in_array($status, ["READY FOR DISPATCH", "IN TRANSIT"], true)) {
            $forms[] = $makeForm("RECEIVE_BRANCH", "Receive", "btn-success");
        }

        if ($isBillingUser && $status === "RECEIVED") {
            $forms[] = $makeForm("COMPLETE", "Complete", "btn-success");
        }

        if ($isBillingUser && !in_array($status, ["COMPLETED", "CANCELLED"], true)) {
            $forms[] = $makeForm("CANCEL", "Cancel", "btn-danger", "Required remarks");
        }
    }

    if (count($forms) === 0) {
        echo '<span class="pill neutral">View Only</span>';
        return;
    }

    echo implode("", $forms);
}

function renderTicketsTable($tickets, $mode) {
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Ticket No.</th>
                    <th>Route</th>
                    <th>Status</th>
                    <th>Items</th>
                    <th>Remarks</th>
                    <th>Updated</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($tickets) > 0): ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <tr>
                            <td>
                                <b><?php echo h($ticket["ticket_no"]); ?></b><br>
                                <small>Created: <?php echo h(formatBillingDate($ticket["created_at"])); ?></small>
                            </td>
                            <td>
                                <b><?php echo h($ticket["sender_branch"]); ?></b>
                                <span class="arrow-route">→</span>
                                <b><?php echo h($ticket["receiver"]); ?></b>
                            </td>
                            <td><span class="pill <?php echo statusClassBilling($ticket["status"]); ?>"><?php echo h($ticket["status"]); ?></span></td>
                            <td><?php echo intval($ticket["item_count"] ?? 0); ?></td>
                            <td class="remarks-cell"><?php echo h($ticket["remarks"] ?: "-"); ?></td>
                            <td><?php echo h(formatBillingDate($ticket["updated_at"])); ?></td>
                            <td class="action-cell">
                                <div class="actions">
                                    <a class="btn btn-light" href="<?php echo h(pageLink($mode, ["ticket_id" => intval($ticket["id"])])); ?>">View Details</a>
                                    <?php renderTicketActions($ticket, $mode); ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7" class="empty">No billing ticket records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderBillingTicketQueue($tickets, $mode, $selectedTicketId) {
    ?>
    <section class="billing-ticket-queue panel">
        <div class="billing-ticket-queue-head">
            <div>
                <h2><?php echo $mode === "dispatches" ? "Billing Dispatches" : "Billing Requests"; ?></h2>
                <p>Open a ticket and work on it beside the queue.</p>
            </div>
            <span class="pill neutral"><?php echo count($tickets); ?> record(s)</span>
        </div>
        <input type="search" class="billing-ticket-search" placeholder="Search ticket, branch, status..." data-billing-ticket-search autocomplete="off">
        <div class="billing-ticket-queue-list" data-billing-ticket-list>
            <?php if (count($tickets) > 0): ?>
                <?php foreach ($tickets as $ticket): ?>
                    <?php
                    $ticketId = intval($ticket["id"] ?? 0);
                    $searchText = strtolower(implode(" ", [
                        (string)($ticket["ticket_no"] ?? ""),
                        (string)($ticket["sender_branch"] ?? ""),
                        (string)($ticket["receiver"] ?? ""),
                        (string)($ticket["status"] ?? ""),
                        (string)($ticket["remarks"] ?? "")
                    ]));
                    $href = pageLink($mode, ["ticket_id" => $ticketId, "focus" => "action"]) . "#billing-ticket-action";
                    ?>
                    <a class="billing-ticket-queue-item <?php echo $ticketId === intval($selectedTicketId) ? "active" : ""; ?>" href="<?php echo h($href); ?>" data-billing-ticket-item data-search="<?php echo h($searchText); ?>">
                        <span class="billing-ticket-queue-copy">
                            <strong><?php echo h($ticket["ticket_no"]); ?></strong>
                            <small><?php echo h($ticket["sender_branch"] . " → " . $ticket["receiver"]); ?> • <?php echo intval($ticket["attachment_count"] ?? 0) > 0 ? "Batch • " : ""; ?><?php echo intval($ticket["item_count"] ?? 0); ?> entr<?php echo intval($ticket["item_count"] ?? 0) === 1 ? "y" : "ies"; ?></small>
                        </span>
                        <span class="pill <?php echo statusClassBilling($ticket["status"]); ?>"><?php echo h($ticket["status"]); ?></span>
                        <span class="billing-ticket-arrow" aria-hidden="true">›</span>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty">No Billing ticket records found.</div>
            <?php endif; ?>
        </div>
        <div class="empty billing-ticket-no-match" data-billing-ticket-no-match hidden>No matching ticket.</div>
    </section>
    <?php
}

function renderBillingTicketActionPanel($ticket, $items, $attachments, $mode) {
    if (!$ticket) {
        echo '<section class="panel billing-ticket-detail"><div class="empty">No Billing action selected.</div></section>';
        return;
    }
    ?>
    <section class="panel billing-ticket-detail" id="billing-ticket-action">
        <div class="billing-direct-note">Opened from the queue or notification — the same action area is ready here.</div>
        <div class="panel-header billing-ticket-detail-head">
            <div>
                <h2><?php echo h($ticket["ticket_no"]); ?></h2>
                <p><?php echo h($ticket["sender_branch"] . " → " . $ticket["receiver"]); ?></p>
            </div>
            <span class="pill <?php echo statusClassBilling($ticket["status"]); ?>"><?php echo h($ticket["status"]); ?></span>
        </div>
        <div class="details-grid billing-ticket-summary">
            <div class="detail-box"><label>Route</label><b><?php echo h($ticket["sender_branch"] . " → " . $ticket["receiver"]); ?></b></div>
            <div class="detail-box"><label>Request Type</label><b><?php echo count($attachments) > 0 ? "Batch Request" : "Regular Request"; ?></b></div>
            <div class="detail-box"><label>Entries</label><b><?php echo intval(count($items)); ?></b></div>
            <div class="detail-box"><label>Updated</label><b><?php echo h(formatBillingDate($ticket["updated_at"])); ?></b></div>
            <div class="detail-box"><label>Created By</label><b><?php echo h($ticket["created_by_email"] ?: "-"); ?></b></div>
        </div>
        <?php if (!empty($ticket["remarks"])): ?>
            <div class="billing-ticket-remarks"><strong>Batch / Ticket Note</strong><span><?php echo h($ticket["remarks"]); ?></span></div>
        <?php endif; ?>
        <?php renderTicketLevelAttachments($attachments); ?>
        <div class="billing-ticket-items">
            <?php if (count($items) > 0): ?>
                <?php foreach ($items as $item): ?>
                    <article class="billing-ticket-item-card">
                        <div class="billing-ticket-item-no"><?php echo intval($item["item_no"]); ?></div>
                        <div class="billing-ticket-item-copy">
                            <strong><?php echo h($item["particulars"]); ?></strong>
                            <p><?php echo nl2br(h($item["details"])); ?></p>
                            <small>Reference: <?php echo h($item["reference_date"] ?: "-"); ?></small>
                        </div>
                        <div class="billing-ticket-file">
                            <?php if (!empty($item["attachment_path"])): ?>
                                <a class="btn btn-light" href="<?php echo h($item["attachment_path"]); ?>" target="_blank">Open File</a>
                                <small><?php echo h($item["attachment_name"]); ?></small>
                            <?php elseif (count($attachments) > 0): ?>
                                <span class="pill neutral">Uses Batch File</span>
                            <?php else: ?>
                                <span class="pill neutral">No Attachment</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty">No items found.</div>
            <?php endif; ?>
        </div>
        <div class="billing-ticket-actions">
            <div>
                <strong>Billing Action</strong>
                <small>Complete the current step here. The next pending ticket opens automatically after the update.</small>
            </div>
            <div class="billing-ticket-action-forms"><?php renderTicketActions($ticket, $mode); ?></div>
        </div>
    </section>
    <?php
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">

    <meta charset="UTF-8">
    <title>Billing Ticketing | Ocampo's Operations Hub</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif !important;
            letter-spacing: normal !important;
        }

        :root {
            --blue:#244a95;
            --blue2:#2e5dbd;
            --navy:#0b2453;
            --muted:#667085;
            --line:#e1e8f7;
            --soft:#f4f7fb;
            --card:#ffffff;
            --danger:#dc2f45;
            --success:#16a34a;
            --warning:#f59e0b;
        }

        body {
            margin: 0;
            background: var(--soft);
            color: #17233c;
        }

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            background: linear-gradient(180deg, #2e5dbd, #244a95);
            color: white;
            padding: 25px 18px;
        }

        .sidebar h2 { margin: 0 0 30px; font-size: 20px; }

        .sidebar a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            color: white;
            text-decoration: none;
            padding: 12px 14px;
            margin-bottom: 8px;
            border-radius: 10px;
            font-size: 14px;
        }

        .sidebar a:hover,
        .sidebar a.active { background: rgba(255,255,255,0.18); }

        .main {
            margin-left: 260px;
            padding: 28px 30px 46px;
        }

        .topbar {
            background: white;
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 26px 28px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            margin-bottom: 18px;
            display:flex;
            justify-content:space-between;
            align-items:flex-start;
            gap:18px;
            flex-wrap:wrap;
        }

        .topbar h1 {
            margin:0;
            color:var(--blue);
            font-size:30px;
            font-weight:700;
            letter-spacing:normal !important;
        }

        .topbar p {
            margin:9px 0 0;
            color:var(--muted);
            font-weight:600;
            line-height:1.45;
        }

        .topbar-actions {
            display:flex;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
        }

        .btn {
            border:none;
            border-radius:12px;
            padding:11px 15px;
            cursor:pointer;
            font-weight:700;
            text-decoration:none;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:6px;
            white-space:nowrap;
            font-size:13px;
        }

        .btn-primary { background:linear-gradient(135deg,#2e5dbd,#244a95); color:white; }
        .btn-light { background:#eef3fb; color:#244a95; }
        .btn-soft { background:#f7f9fd; color:#244a95; border:1px solid #dce7fa; margin-top:12px; }
        .btn-success { background:#16a34a; color:white; }
        .btn-warning { background:#f59e0b; color:#111827; }
        .btn-danger { background:#dc2f45; color:white; }

        .message,
        .error {
            border-radius: 16px;
            padding: 14px 18px;
            margin-bottom: 16px;
            font-weight: 800;
            border: 1px solid transparent;
        }

        .message { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .error { background:#ffe5e5; color:#b00020; border-color:#ffcaca; }

        .cards {
            display:grid;
            grid-template-columns:repeat(4,1fr);
            gap:16px;
            margin-bottom:18px;
        }

        .stat-card {
            background:white;
            border:1px solid var(--line);
            border-radius:18px;
            padding:20px;
            box-shadow:0 8px 25px rgba(0,0,0,.05);
            min-height:112px;
        }

        .stat-card h3 {
            margin:0 0 12px;
            color:#344054;
            font-size:14px;
            font-weight:700;
        }

        .stat-card p {
            margin:0;
            color:var(--blue);
            font-size:30px;
            font-weight:700;
        }

        .tabs {
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin: 4px 0 18px;
        }

        .tab {
            padding:12px 16px;
            border-radius:14px;
            text-decoration:none;
            border:1px solid #dce7fa;
            background:white;
            color:#244a95;
            font-weight:700;
            box-shadow:0 5px 15px rgba(0,0,0,.04);
        }

        .tab.active {
            background:linear-gradient(135deg,#2e5dbd,#244a95);
            color:white;
            border-color:transparent;
        }

        .tab-count {
            display:inline-flex;
            align-items:center;
            justify-content:center;
            min-width:24px;
            height:24px;
            margin-left:8px;
            border-radius:999px;
            background:#edf3ff;
            color:#244a95;
            font-size:12px;
            font-weight:700;
        }

        .tab.active .tab-count {
            background:rgba(255,255,255,.22);
            color:white;
        }

        .card,
        .panel {
            background:white;
            border:1px solid var(--line);
            border-radius:22px;
            padding:24px;
            box-shadow:0 10px 30px rgba(0,0,0,.06);
            margin-bottom:18px;
        }

        .panel-header {
            display:flex;
            justify-content:space-between;
            align-items:flex-start;
            gap:14px;
            flex-wrap:wrap;
            margin-bottom:16px;
        }

        .panel h2,
        .card h2 {
            margin:0;
            color:#244a95;
            font-size:22px;
            font-weight:700;
            letter-spacing:normal !important;
        }

        .panel p,
        .card p {
            color:#667085;
            font-weight:600;
            line-height:1.45;
        }

        .create-accordion {
            padding:0;
            overflow:hidden;
        }

        .create-accordion summary {
            cursor:pointer;
            list-style:none;
            padding:20px 24px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:14px;
            color:#244a95;
            font-weight:700;
            font-size:20px;
        }

        .create-accordion summary::-webkit-details-marker { display:none; }

        .create-accordion summary::after {
            content:"⌄";
            width:38px;
            height:38px;
            border-radius:999px;
            background:#edf3ff;
            color:#244a95;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            font-weight:700;
            transition:.18s ease;
        }

        .create-accordion[open] summary::after {
            transform:rotate(180deg);
        }

        .create-body {
            border-top:1px solid #edf2ff;
            padding:22px 24px 24px;
        }

        .create-hint {
            margin:0 0 16px;
            padding:13px 15px;
            border:1px solid #e1e8f7;
            border-radius:14px;
            background:#f8fbff;
            color:#667085;
            font-weight:700;
            line-height:1.45;
        }

        .filter-shell {
            padding:0;
            overflow:hidden;
        }

        .filter-shell summary {
            cursor:pointer;
            list-style:none;
            padding:19px 22px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:14px;
            color:#244a95;
            font-weight:700;
            font-size:20px;
        }

        .filter-shell summary::-webkit-details-marker { display:none; }

        .filter-shell summary::after {
            content:"⌄";
            width:36px;
            height:36px;
            border-radius:999px;
            background:#edf3ff;
            color:#244a95;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            font-weight:700;
            transition:.18s ease;
        }

        .filter-shell[open] summary::after { transform:rotate(180deg); }

        .filter-content {
            padding:0 22px 22px;
            border-top:1px solid #edf2ff;
        }

        .filter-bar {
            display:grid;
            grid-template-columns: 1fr 190px 190px 120px;
            gap:12px;
            align-items:end;
            margin-top:18px;
        }

        label {
            display:block;
            color:#344054;
            font-size:12px;
            font-weight:700;
            margin-bottom:7px;
        }

        input,
        select,
        textarea {
            width:100%;
            border:1px solid #d5dce8;
            border-radius:12px;
            padding:12px 13px;
            outline:none;
            background:white;
            color:#111827;
        }

        textarea {
            min-height:56px;
            resize:vertical;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color:#2e5dbd;
            box-shadow:0 0 0 3px rgba(46,93,189,.12);
        }

        .item-builder {
            border:1px solid #e1e8f7;
            background:#f8fbff;
            border-radius:18px;
            padding:14px;
            margin-top:14px;
        }

        .item-row {
            display:grid;
            grid-template-columns: 1.05fr 1.55fr 170px 230px 96px;
            gap:12px;
            align-items:start;
            padding:14px;
            background:white;
            border:1px solid #edf2ff;
            border-radius:16px;
            margin-bottom:10px;
        }

        .item-row:last-child {
            margin-bottom:0;
        }

        .row-action {
            display:flex;
            align-items:end;
            height:100%;
            padding-top:22px;
        }

        .table-wrap {
            overflow-x:auto;
            border:1px solid #edf2ff;
            border-radius:16px;
        }

        table {
            width:100%;
            border-collapse:collapse;
            min-width:980px;
        }

        th {
            background:#edf3ff;
            color:#244a95;
            text-align:left;
            padding:14px;
            font-size:12px;
            text-transform:uppercase;
            letter-spacing:normal !important;
        }

        td {
            padding:15px 14px;
            border-bottom:1px solid #eef1f5;
            color:#334155;
            vertical-align:top;
        }

        tr:nth-child(even) td {
            background:#fbfdff;
        }

        .remarks-cell {
            max-width:260px;
            white-space:normal;
            line-height:1.35;
        }

        .actions {
            display:flex;
            gap:8px;
            justify-content:flex-end;
            align-items:center;
            flex-wrap:wrap;
        }

        .mini-action {
            display:flex;
            gap:6px;
            align-items:center;
            justify-content:flex-end;
            flex-wrap:wrap;
        }

        .mini-action input {
            width:150px;
            padding:9px 10px;
        }

        .pill {
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:7px 11px;
            border-radius:999px;
            font-size:12px;
            font-weight:700;
            border:1px solid transparent;
        }

        .pending { background:#fff8db; color:#8a5a00; border-color:#ffe7a3; }
        .approved { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .ready { background:#f3e8ff; color:#6d28d9; border-color:#dec8ff; }
        .transit { background:#e0f2fe; color:#0369a1; border-color:#bae6fd; }
        .received { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .completed { background:#dcfce7; color:#166534; border-color:#bbf7d0; }
        .revision { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .cancelled { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .neutral { background:#eef1f6; color:#334155; border-color:#dbe3ef; }

        .arrow-route {
            color:#94a3b8;
            font-weight:700;
            margin:0 8px;
        }

        .empty {
            text-align:center;
            padding:32px;
            color:#667085;
            font-weight:700;
        }

        .details-grid {
            display:grid;
            grid-template-columns:repeat(4,1fr);
            gap:12px;
            margin-bottom:18px;
        }

        .detail-box {
            border:1px solid #e1e8f7;
            border-radius:14px;
            background:#fbfdff;
            padding:14px;
        }

        .detail-box label {
            color:#667085;
            text-transform:uppercase;
            letter-spacing:normal !important;
        }

        .detail-box b { color:#0b2453; }

        @media (max-width:1200px){
            .cards { grid-template-columns:repeat(2,1fr); }
            .filter-bar { grid-template-columns:1fr 1fr; }
            .item-row { grid-template-columns:1fr 1fr; }
            .details-grid { grid-template-columns:1fr 1fr; }
            .row-action { padding-top:0; }
        }

        @media (max-width:760px){
            .sidebar{position:relative;width:100%;height:auto}
            .main{margin-left:0;padding:18px}
            .cards,.filter-bar,.details-grid,.item-row{grid-template-columns:1fr}
            .topbar h1{font-size:28px}
            .actions{justify-content:flex-start}
        }
    
.billing-view-tabs{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin:0 0 18px}.billing-view-tab{display:inline-flex;align-items:center;justify-content:center;padding:11px 14px;border:1px solid #dce7fa;border-radius:13px;background:#fff;color:#244a95;text-decoration:none;font-size:12px;font-weight:900}.billing-view-tab.active{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff;border-color:transparent}.billing-create-dispatch-btn{margin-left:auto}
.billing-history-wrap{overflow-x:hidden}.billing-history-table{min-width:0!important;width:100%;table-layout:auto}.billing-history-table th,.billing-history-table td{padding:11px 10px;font-size:11px;overflow-wrap:anywhere}.billing-history-table .pill{white-space:nowrap;font-size:10px;padding:5px 8px}
        /* PATCH 359: Faster branch batch entry + shared attachments. */
        .billing-request-mode-tabs{display:flex;gap:8px;padding:5px;margin-bottom:16px;background:#f4f7fc;border:1px solid #e1e8f7;border-radius:14px;width:max-content;max-width:100%}.billing-request-mode{border:0;background:transparent;color:#52637f;font-weight:900;font-size:12px;padding:10px 16px;border-radius:10px;cursor:pointer}.billing-request-mode.active{background:#fff;color:#075bcf;box-shadow:0 4px 14px rgba(16,54,116,.10)}
        .billing-submit-row{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:16px;padding-top:14px;border-top:1px solid #edf2f8}.billing-submit-row span{font-size:11px;color:#667085;font-weight:800}
        .batch-request-builder{display:grid;gap:15px}.batch-setup-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.batch-setup-grid small{display:block;margin-top:5px;color:#7b8799;font-size:10px;font-weight:700}.required-mark{color:#d92d20}
        .batch-date-tool{display:grid;grid-template-columns:minmax(170px,.7fr) minmax(170px,.7fr) auto auto;gap:10px;align-items:end;padding:14px;border:1px solid #dce7fa;border-radius:14px;background:#f8fbff}.batch-helper{margin-top:-8px;color:#667085;font-size:10px;font-weight:800}
        .batch-rows-wrap{border:1px solid #dfe7f4;border-radius:15px;overflow:hidden;background:#fff}.batch-rows-head,.batch-row{display:grid;grid-template-columns:minmax(155px,.7fr) minmax(220px,1fr) minmax(220px,1.25fr) 90px;gap:10px;align-items:center}.batch-rows-head{padding:10px 13px;background:#f5f8fd;color:#52637f;font-size:10px;font-weight:900;text-transform:uppercase}.batch-row{padding:10px 13px;border-top:1px solid #edf2f8}.batch-row:first-child{border-top:0}.batch-row input{margin:0}.batch-row-remove{width:100%}.batch-empty{padding:20px;text-align:center;color:#7b8799;font-size:11px;font-weight:700}
        .batch-attachments-box{display:grid;grid-template-columns:minmax(240px,1fr) minmax(280px,1.1fr);gap:12px 18px;align-items:center;padding:16px;border:1px solid #cfe0fb;border-radius:15px;background:#f7fbff}.batch-attachments-box strong{display:block;color:#244a95;font-size:13px}.batch-attachments-box p{margin:5px 0 0;color:#667085;font-size:10px;line-height:1.45;font-weight:700}.batch-file-summary{grid-column:1/-1;padding:9px 11px;border-radius:10px;background:#fff;border:1px dashed #cfd9e8;color:#667085;font-size:10px;font-weight:800}.batch-ready-summary{justify-self:start;padding:8px 11px;border-radius:999px;background:#edf3ff;color:#244a95;font-size:10px;font-weight:900}
        .billing-shared-files{margin:0 0 12px;padding:12px;border:1px solid #cfe0fb;border-radius:14px;background:#f8fbff}.billing-shared-files-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:9px}.billing-shared-files-head strong{display:block;color:#244a95;font-size:12px}.billing-shared-files-head small{display:block;margin-top:2px;color:#667085;font-size:9px;font-weight:700}.billing-shared-files-list{display:flex;gap:8px;flex-wrap:wrap}.billing-shared-file{display:flex;align-items:center;gap:9px;max-width:100%;padding:8px 10px;border:1px solid #dce7fa;border-radius:10px;background:#fff;text-decoration:none}.billing-shared-file span{max-width:220px;color:#475467;font-size:10px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.billing-shared-file b{color:#075bcf;font-size:10px;white-space:nowrap}
        @media(max-width:900px){.batch-setup-grid{grid-template-columns:1fr}.batch-date-tool{grid-template-columns:1fr 1fr}.batch-rows-head{display:none}.batch-row{grid-template-columns:1fr 1fr}.batch-row .batch-row-remove{grid-column:2}.batch-attachments-box{grid-template-columns:1fr}.batch-file-summary{grid-column:auto}.billing-submit-row{align-items:stretch;flex-direction:column}.billing-submit-row .btn{width:100%}}
        @media(max-width:560px){.batch-date-tool,.batch-row{grid-template-columns:1fr}.batch-row .batch-row-remove{grid-column:auto}.billing-request-mode-tabs{width:100%}.billing-request-mode{flex:1}}

        /* PATCH 249: Billing action-first workspace. */
        .billing-ticket-action-center{display:grid;grid-template-columns:minmax(320px,.8fr) minmax(0,1.55fr);gap:16px;align-items:start;margin-bottom:18px}
        .billing-ticket-queue{padding:0;overflow:hidden;margin:0;position:sticky;top:16px;min-width:0}
        .billing-ticket-queue-head{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:18px 18px 12px;border-bottom:1px solid #edf2ff}
        .billing-ticket-queue-head h2{font-size:19px}.billing-ticket-queue-head p{margin:5px 0 0;font-size:11px}
        .billing-ticket-search{width:calc(100% - 32px);margin:12px 16px;padding:10px 12px;font-size:12px}
        .billing-ticket-queue-list{max-height:calc(100vh - 315px);overflow-y:auto;overscroll-behavior:contain}
        .billing-ticket-queue-item{position:relative;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px 10px;align-items:center;padding:13px 34px 13px 16px;border-bottom:1px solid #edf2ff;background:#fff;text-decoration:none;color:inherit}
        .billing-ticket-queue-item:hover{background:#f8fbff}.billing-ticket-queue-item.active{background:#f3f7ff;box-shadow:inset 4px 0 0 #2e5dbd}
        .billing-ticket-queue-copy{min-width:0}.billing-ticket-queue-copy strong{display:block;color:#244a95;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.billing-ticket-queue-copy small{display:block;margin-top:4px;color:#667085;font-size:10px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .billing-ticket-queue-item .pill{font-size:10px;padding:5px 8px;white-space:nowrap}.billing-ticket-arrow{position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:22px;color:#244a95}
        .billing-ticket-detail{margin:0;min-width:0;scroll-margin-top:16px}.billing-direct-note{margin:-4px 0 14px;padding:10px 12px;border:1px solid #dce7fa;border-radius:12px;background:#f5f8ff;color:#244a95;font-size:11px;font-weight:800}
        .billing-ticket-detail-head{margin-bottom:12px}.billing-ticket-detail-head p{margin:5px 0 0}.billing-ticket-summary{grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:12px}.billing-ticket-summary .detail-box{padding:12px}.billing-ticket-summary .detail-box b{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .billing-ticket-remarks{display:flex;gap:10px;align-items:flex-start;padding:11px 13px;margin-bottom:12px;border:1px solid #e6ebf4;border-radius:12px;background:#fbfdff;font-size:12px}.billing-ticket-remarks strong{color:#244a95;white-space:nowrap}.billing-ticket-remarks span{color:#475467}
        .billing-ticket-items{display:grid;gap:9px;margin:0 0 14px}.billing-ticket-item-card{display:grid;grid-template-columns:32px minmax(0,1fr) auto;gap:12px;align-items:start;padding:12px;border:1px solid #e6ebf4;border-radius:14px;background:#fff}.billing-ticket-item-no{display:flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:9px;background:#edf3ff;color:#244a95;font-size:12px;font-weight:900}.billing-ticket-item-copy{min-width:0}.billing-ticket-item-copy strong{color:#17233c;font-size:13px}.billing-ticket-item-copy p{margin:4px 0;font-size:11px;line-height:1.35}.billing-ticket-item-copy small{color:#667085;font-size:10px;font-weight:700}.billing-ticket-file{display:grid;gap:5px;justify-items:end;max-width:150px}.billing-ticket-file small{max-width:150px;font-size:9px;color:#667085;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .billing-ticket-actions{position:sticky;bottom:10px;z-index:6;display:grid;grid-template-columns:minmax(180px,.7fr) minmax(0,1.3fr);gap:12px;align-items:center;padding:13px;border:1px solid #dce7fa;border-radius:15px;background:rgba(255,255,255,.97);box-shadow:0 12px 30px rgba(15,35,80,.12);backdrop-filter:blur(8px)}.billing-ticket-actions>div:first-child strong{display:block;color:#244a95;font-size:13px}.billing-ticket-actions>div:first-child small{display:block;margin-top:3px;color:#667085;font-size:10px;font-weight:700}.billing-ticket-action-forms{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end}.billing-ticket-action-forms .mini-action{margin:0;flex-wrap:nowrap}.billing-ticket-action-forms .mini-action input{width:125px;font-size:11px;padding:9px}.billing-ticket-action-forms .btn{padding:10px 12px;font-size:11px}
        .billing-ticket-no-match{padding:18px}
        @media(max-width:1180px){.billing-ticket-action-center{grid-template-columns:1fr}.billing-ticket-queue{position:relative;top:auto}.billing-ticket-queue-list{max-height:360px}.billing-ticket-actions{position:static}.billing-ticket-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:720px){.billing-ticket-summary{grid-template-columns:1fr}.billing-ticket-item-card{grid-template-columns:32px minmax(0,1fr)}.billing-ticket-file{grid-column:2;justify-items:start}.billing-ticket-actions{grid-template-columns:1fr}.billing-ticket-action-forms{justify-content:flex-start}.billing-ticket-action-forms .mini-action{flex-wrap:wrap}.billing-ticket-action-forms .mini-action input{width:100%}}
</style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $isBillingUser ? "Billing Ticketing" : ($branch . " Billing Ticketing"); ?></h1>
            <p>
                <?php if ($isBillingUser): ?>
                    Clean billing workspace for reviewing non-BSR billing requests, dispatching to branches, and completing workflows.
                <?php else: ?>
                    Submit billing tickets and receive Billing dispatches for your branch only.
                <?php endif; ?>
            </p>
        </div>

        <div class="topbar-actions">
            <span class="pill neutral"><?php echo h($full_name); ?></span>
            <span class="pill neutral"><?php echo h($isBillingUser ? "BILLING" : $branch); ?></span>
            <?php if ($isBillingUser): ?>
                <a class="btn btn-primary" href="<?php echo h(pageLink("dispatches", ["create" => "dispatch"]) . "#create-dispatch"); ?>">+ Create Dispatch</a>
            <?php elseif ($isBranchUser): ?>
                <a class="btn btn-primary" href="<?php echo h(pageLink("submit")); ?>">+ Submit Ticket</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="cards">
        <div class="stat-card"><h3>Total Tickets</h3><p><?php echo intval($totalTickets); ?></p></div>
        <div class="stat-card"><h3>Pending</h3><p><?php echo intval($pendingCount); ?></p></div>
        <div class="stat-card"><h3>Ready / Transit</h3><p><?php echo intval($readyCount + $transitCount); ?></p></div>
        <div class="stat-card"><h3>Completed</h3><p><?php echo intval($completedCount); ?></p></div>
    </div>

    <details class="panel filter-shell">
        <summary>Search, Filters & Status Overview</summary>
        <div class="filter-content">
            <p style="margin:16px 0 0;color:#667085;font-weight:700;">
                Click to show advanced filters and status counts. Hidden by default to keep the page clean.
            </p>

            <div class="tabs" style="margin-top:16px;">
                <span class="tab">All <span class="tab-count"><?php echo intval($totalTickets); ?></span></span>
                <span class="tab">Pending <span class="tab-count"><?php echo intval($pendingCount); ?></span></span>
                <span class="tab">Approved <span class="tab-count"><?php echo intval($approvedCount); ?></span></span>
                <span class="tab">Ready <span class="tab-count"><?php echo intval($readyCount); ?></span></span>
                <span class="tab">In Transit <span class="tab-count"><?php echo intval($transitCount); ?></span></span>
                <span class="tab">Received <span class="tab-count"><?php echo intval($receivedCount); ?></span></span>
                <span class="tab">Completed <span class="tab-count"><?php echo intval($completedCount); ?></span></span>
                <span class="tab">Need Revision <span class="tab-count"><?php echo intval($revisionCount); ?></span></span>
                <span class="tab">Cancelled <span class="tab-count"><?php echo intval($cancelledCount); ?></span></span>
            </div>

            <?php if ($mode !== "history"): ?>
                <form method="GET" class="filter-bar">
                    <input type="hidden" name="mode" value="<?php echo h($mode); ?>">

                    <div>
                        <label>Search</label>
                        <input type="text" name="search" value="<?php echo h($search); ?>" placeholder="Ticket no, branch, remarks...">
                    </div>

                    <div>
                        <label>Status</label>
                        <select name="status">
                            <option value="">All Status</option>
                            <?php foreach ($STATUSES as $st): ?>
                                <option value="<?php echo h($st); ?>" <?php echo $statusFilter === $st ? "selected" : ""; ?>><?php echo h($st); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($isBillingUser): ?>
                        <div>
                            <label>Branch</label>
                            <select name="branch">
                                <option value="">All Branches</option>
                                <?php foreach ($BRANCHES as $b): ?>
                                    <option value="<?php echo h($b); ?>" <?php echo $branchFilter === $b ? "selected" : ""; ?>><?php echo h($b); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php else: ?>
                        <div></div>
                    <?php endif; ?>

                    <div>
                        <button class="btn btn-primary" type="submit" style="width:100%;">Apply</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </details>

    <?php
        $billingViewTabs = $isBillingUser
            ? ["dashboard" => "Dashboard", "branch_requests" => "Billing Requests", "dispatches" => "Billing Dispatches", "history" => "History"]
            : ["dashboard" => "Dashboard", "submit" => "Submit Ticket", "my_requests" => "My Requests", "incoming" => "Incoming Dispatches", "history" => "History"];
    ?>
    <?php if ($isBillingUser): ?>
        <div class="billing-view-tabs">
            <a class="billing-view-tab <?php echo in_array($mode, ["dashboard","branch_requests"], true) ? "active" : ""; ?>" href="billing_ticketing.php?mode=branch_requests">Billing Requests</a>
            <a class="billing-view-tab <?php echo $mode === "dispatches" ? "active" : ""; ?>" href="billing_ticketing.php?mode=dispatches">Billing Dispatches</a>
            <a class="billing-view-tab <?php echo $mode === "history" ? "active" : ""; ?>" href="billing_ticketing.php?mode=history">History</a>
            <a class="btn btn-primary billing-create-dispatch-btn" href="billing_ticketing.php?mode=dispatches&create=dispatch#create-dispatch">+ Create Dispatch</a>
        </div>
    <?php else: ?>
        <form method="GET" action="billing_ticketing.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:16px;box-shadow:0 8px 20px rgba(15,35,80,.05);margin-bottom:18px;">
            <div><label>View</label><select name="mode"><?php foreach ($billingViewTabs as $key => $label): ?><option value="<?php echo h($key); ?>" <?php echo $mode === $key ? "selected" : ""; ?>><?php echo h($label); ?></option><?php endforeach; ?></select></div>
            <button class="btn btn-primary" type="submit">Apply View</button>
            <span style="color:#667085;font-size:12px;font-weight:800;align-self:center;"><?php echo h($billingViewTabs[$mode] ?? "Selected view"); ?> shown below.</span>
        </form>
    <?php endif; ?>

    <?php if ($isBillingUser && ($mode === "dashboard" || $mode === "dispatches")): ?>
        <details class="card create-accordion" id="create-dispatch" <?php echo (($_GET["create"] ?? "") === "dispatch") ? "open" : ""; ?>>
            <summary>Create Billing Dispatch to Branch</summary>
            <div class="create-body">
                <p class="create-hint">
                    This is the Billing to Branch flow. Add one or more entries, choose the target branch, and attach supporting files before creating the dispatch.
                </p>

                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create_billing_dispatch">

                    <div class="filter-bar" style="grid-template-columns: 240px 1fr;">
                        <div>
                            <label>Target Branch</label>
                            <select name="target_branch" required>
                                <option value="">Select Branch</option>
                                <?php foreach ($BRANCHES as $b): ?>
                                    <option value="<?php echo h($b); ?>"><?php echo h($b); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label>Remarks</label>
                            <input type="text" name="remarks" placeholder="Optional dispatch remarks">
                        </div>
                    </div>

                    <?php renderItemBuilder(); ?>

                    <div style="margin-top:14px;">
                        <button type="submit" class="btn btn-primary">Create Dispatch for Branch</button>
                    </div>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <?php if ($isBranchUser && ($mode === "dashboard" || $mode === "submit")): ?>
        <details class="card create-accordion" id="create-branch-ticket" <?php echo $mode === "submit" ? "open" : ""; ?>>
            <summary>Create Billing Ticket</summary>
            <div class="create-body">
                <p class="create-hint">
                    Send a non-BSR Billing request from <?php echo h($branch); ?> to Billing. For completed BSR forms, use the separate BSR Ticketing module.
                </p>

                <div class="billing-request-mode-tabs" data-request-mode-tabs>
                    <button type="button" class="billing-request-mode active" data-request-mode="regular">Regular Request</button>
                    <button type="button" class="billing-request-mode" data-request-mode="batch">Batch Request</button>
                </div>

                <div data-request-panel="regular">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="create_branch_request">
                        <input type="hidden" name="request_mode" value="regular">
                        <input type="hidden" name="return_mode" value="submit">
                        <?php renderItemBuilder(); ?>

                        <div class="billing-submit-row">
                            <span>Best for one-off concerns or entries with separate attachments.</span>
                            <button type="submit" class="btn btn-primary">Send Regular Request</button>
                        </div>
                    </form>
                </div>

                <div data-request-panel="batch" hidden>
                    <form method="POST" enctype="multipart/form-data" class="batch-request-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="create_branch_request">
                        <input type="hidden" name="request_mode" value="batch">
                        <input type="hidden" name="return_mode" value="submit">
                        <?php renderBatchRequestBuilder(); ?>

                        <div class="billing-submit-row">
                            <span>One ticket, many editable dates, one shared attachment area.</span>
                            <button type="submit" class="btn btn-primary">Send Batch to Billing</button>
                        </div>
                    </form>
                </div>
            </div>
        </details>
    <?php endif; ?>

    <?php if ($mode !== "history"): ?>
        <?php if ($isBillingUser): ?>
            <div class="billing-ticket-action-center">
                <?php renderBillingTicketQueue($tickets, $listMode, $selectedTicketId); ?>
                <?php renderBillingTicketActionPanel($selectedTicket, $selectedItems, $selectedAttachments, $listMode); ?>
            </div>
        <?php else: ?>
            <div class="panel">
                <div class="panel-header">
                    <div>
                        <h2><?php echo $listMode === "incoming" ? "Incoming Billing Dispatches" : "Billing Tickets"; ?></h2>
                        <p style="margin:8px 0 0;">Clean list view based on the selected tab and filters.</p>
                    </div>
                    <span class="pill neutral"><?php echo count($tickets); ?> record(s)</span>
                </div>
                <?php renderTicketsTable($tickets, $listMode); ?>
            </div>
            <?php if ($selectedTicket): ?>
                <div class="card">
                    <h2>Ticket Details: <?php echo h($selectedTicket["ticket_no"]); ?></h2>
                    <div class="details-grid">
                        <div class="detail-box"><label>Route</label><b><?php echo h($selectedTicket["sender_branch"] . " → " . $selectedTicket["receiver"]); ?></b></div>
                        <div class="detail-box"><label>Status</label><b><?php echo h($selectedTicket["status"]); ?></b></div>
                        <div class="detail-box"><label>Created By</label><b><?php echo h($selectedTicket["created_by_email"]); ?></b></div>
                        <div class="detail-box"><label>Updated</label><b><?php echo h(formatBillingDate($selectedTicket["updated_at"])); ?></b></div>
                    </div>
                    <?php renderTicketLevelAttachments($selectedAttachments); ?>
                    <div class="table-wrap"><table><thead><tr><th>No.</th><th>Particulars</th><th>Details</th><th>Reference Date</th><th>Attachment</th></tr></thead><tbody>
                    <?php if (count($selectedItems) > 0): foreach ($selectedItems as $item): ?>
                        <tr><td><?php echo intval($item["item_no"]); ?></td><td><b><?php echo h($item["particulars"]); ?></b></td><td><?php echo nl2br(h($item["details"])); ?></td><td><?php echo h($item["reference_date"] ?: "-"); ?></td><td><?php if (!empty($item["attachment_path"])): ?><a class="btn btn-light" href="<?php echo h($item["attachment_path"]); ?>" target="_blank">Open File</a><?php elseif (count($selectedAttachments) > 0): ?><span class="pill neutral">Batch Attachment Above</span><?php else: ?><span class="pill neutral">No Attachment</span><?php endif; ?></td></tr>
                    <?php endforeach; else: ?><tr><td colspan="5" class="empty">No items found.</td></tr><?php endif; ?>
                    </tbody></table></div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($mode === "history"): ?>
        <div class="panel">
            <div class="panel-header">
                <div>
                    <h2>Billing History Logs</h2>
                    <p style="margin:8px 0 0;">Important Billing ticket movements and status updates.</p>
                </div>
                <span class="pill neutral"><?php echo count($historyRows); ?> log(s)</span>
            </div>

            <div class="table-wrap billing-history-wrap">
                <table class="billing-history-table">
                    <thead>
                        <tr>
                            <th>Date / Time</th>
                            <th>Ticket No.</th>
                            <th>Action</th>
                            <th>Status</th>
                            <th>Details</th>
                            <th>User</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($historyRows) > 0): ?>
                            <?php foreach ($historyRows as $log): ?>
                                <tr>
                                    <td><?php echo h(formatBillingDate($log["created_at"])); ?></td>
                                    <td><b><?php echo h($log["ticket_no"]); ?></b></td>
                                    <td><span class="pill neutral"><?php echo h($log["action"]); ?></span></td>
                                    <td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td>
                                    <td><?php echo h($log["details"]); ?></td>
                                    <td><?php echo h($log["updated_by_email"]); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty">No billing history logs yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function attachItemBuilders() {
    document.querySelectorAll(".item-builder").forEach(function(builder) {
        const wrapper = builder.closest("form") || document;
        const addBtn = wrapper.querySelector(".add-item-btn, #addItemBtn");

        if (!addBtn) return;

        addBtn.addEventListener("click", function() {
            const first = builder.querySelector(".item-row");
            if (!first) return;

            const clone = first.cloneNode(true);

            clone.querySelectorAll("input, textarea").forEach(function(field) {
                field.value = "";
            });

            builder.appendChild(clone);
        });

        builder.addEventListener("click", function(e) {
            if (!e.target.classList.contains("remove-item")) return;

            const rows = builder.querySelectorAll(".item-row");

            if (rows.length <= 1) {
                rows[0].querySelectorAll("input, textarea").forEach(function(field) {
                    field.value = "";
                });
                return;
            }

            e.target.closest(".item-row").remove();
        });
    });
}

attachItemBuilders();

(function initBillingBatchRequest(){
    var tabs=document.querySelector('[data-request-mode-tabs]');
    if(tabs){
        tabs.addEventListener('click',function(e){
            var btn=e.target.closest('[data-request-mode]');
            if(!btn)return;
            var mode=btn.getAttribute('data-request-mode');
            tabs.querySelectorAll('[data-request-mode]').forEach(function(b){b.classList.toggle('active',b===btn);});
            document.querySelectorAll('[data-request-panel]').forEach(function(panel){panel.hidden=panel.getAttribute('data-request-panel')!==mode;});
        });
    }

    document.querySelectorAll('[data-batch-builder]').forEach(function(builder){
        var rows=builder.querySelector('[data-batch-rows]');
        var empty=builder.querySelector('[data-batch-empty]');
        var summary=builder.querySelector('[data-batch-ready-summary]');
        var defaultParticulars=builder.querySelector('.batch-default-particulars');
        var start=builder.querySelector('.batch-start-date');
        var end=builder.querySelector('.batch-end-date');
        var fileInput=builder.querySelector('.batch-attachments-input');
        var fileSummary=builder.querySelector('[data-batch-file-summary]');

        function esc(v){return String(v||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];});}
        function update(){
            var count=rows.querySelectorAll('.batch-row').length;
            empty.hidden=count>0;
            if(summary){
                var fileCount=fileInput&&fileInput.files?fileInput.files.length:0;
                summary.textContent=count+' entr'+(count===1?'y':'ies')+' • '+fileCount+' attachment'+(fileCount===1?'':'s');
            }
        }
        function addRow(dateValue,particularValue){
            var row=document.createElement('div');
            row.className='batch-row';
            var p=particularValue||defaultParticulars.value.trim();
            row.innerHTML='<input type="date" name="reference_date[]" value="'+esc(dateValue||'')+'" required>'+
                '<input type="text" name="particulars[]" value="'+esc(p)+'" placeholder="Particulars" required>'+
                '<input type="text" name="details[]" placeholder="Optional row note">'+
                '<button type="button" class="btn btn-light batch-row-remove">Remove</button>';
            rows.appendChild(row);update();
        }
        function dateFromYmd(value){
            var parts=String(value||'').split('-');
            if(parts.length!==3)return null;
            return new Date(Number(parts[0]),Number(parts[1])-1,Number(parts[2]));
        }
        function ymd(date){
            var y=date.getFullYear(),m=String(date.getMonth()+1).padStart(2,'0'),d=String(date.getDate()).padStart(2,'0');
            return y+'-'+m+'-'+d;
        }

        builder.querySelector('.batch-generate-dates').addEventListener('click',function(){
            if(!start.value||!end.value){alert('Please select both Start Date and End Date.');return;}
            var from=dateFromYmd(start.value),to=dateFromYmd(end.value);
            if(!from||!to||from>to){alert('End Date must be the same as or later than Start Date.');return;}
            var dayMs=86400000;
            var days=Math.round((to-from)/dayMs)+1;
            if(days>100){alert('Please generate up to 100 dates at a time.');return;}
            rows.innerHTML='';
            for(var cursor=new Date(from);cursor<=to;cursor.setDate(cursor.getDate()+1)){addRow(ymd(cursor));}
            rows.querySelector('input')?.focus();
        });
        builder.querySelector('.batch-add-row').addEventListener('click',function(){addRow('');});
        rows.addEventListener('click',function(e){if(e.target.classList.contains('batch-row-remove')){e.target.closest('.batch-row').remove();update();}});
        defaultParticulars.addEventListener('input',function(){
            var value=defaultParticulars.value.trim();
            rows.querySelectorAll('input[name="particulars[]"]').forEach(function(input){if(!input.dataset.userEdited)input.value=value;});
        });
        rows.addEventListener('input',function(e){if(e.target.matches('input[name="particulars[]"]'))e.target.dataset.userEdited='1';});
        if(fileInput){fileInput.addEventListener('change',function(){
            var files=Array.from(fileInput.files||[]);
            fileSummary.textContent=files.length?files.length+' file(s): '+files.map(function(f){return f.name;}).join(', '):'No files selected yet.';update();
        });}
        update();

        var form=builder.closest('form');
        if(form){form.addEventListener('submit',function(e){
            var count=rows.querySelectorAll('.batch-row').length;
            if(count<1){e.preventDefault();alert('Generate or add at least one dated batch entry.');return;}
            if(!fileInput.files||fileInput.files.length<1){e.preventDefault();alert('Please upload at least one batch attachment.');}
        });}
    });
})();

if (window.location.hash === "#create-dispatch") {
    const createDispatch = document.getElementById("create-dispatch");
    if (createDispatch) {
        createDispatch.open = true;
        setTimeout(function() {
            createDispatch.scrollIntoView({ behavior: "smooth", block: "start" });
        }, 120);
    }
}
</script>


<script>
(function(){
    var search=document.querySelector('[data-billing-ticket-search]');
    var list=document.querySelector('[data-billing-ticket-list]');
    var empty=document.querySelector('[data-billing-ticket-no-match]');
    if(search&&list){
        search.addEventListener('input',function(){
            var term=String(search.value||'').trim().toLowerCase(),visible=0;
            list.querySelectorAll('[data-billing-ticket-item]').forEach(function(item){
                var show=!term||String(item.getAttribute('data-search')||item.textContent||'').toLowerCase().indexOf(term)!==-1;
                item.hidden=!show;if(show)visible++;
            });
            if(empty)empty.hidden=visible>0||!term;
        });
    }
    if(new URLSearchParams(window.location.search).get('focus')==='action'){
        window.setTimeout(function(){
            var target=document.getElementById('billing-ticket-action');
            if(target&&target.scrollIntoView)target.scrollIntoView({behavior:'smooth',block:'start'});
        },160);
    }
    document.querySelectorAll('.billing-ticket-action-forms form').forEach(function(form){
        form.addEventListener('submit',function(event){
            if(form.dataset.submitting==='1'){event.preventDefault();return;}
            if(!form.checkValidity())return;
            form.dataset.submitting='1';
            form.querySelectorAll('button[type="submit"]').forEach(function(btn){btn.disabled=true;btn.textContent='Saving...';});
        });
    });
})();
</script>
</body>
</html>
