<?php
/* PATCH 364: Dedicated BSR Ticketing workspace for Branch submissions and blank-form requests. */

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("BILLING", "Only Billing and branch accounts can open BSR Ticketing.");
ordesk_require_module_manage_on_post("BILLING");
require_csrf_for_post();

$user_id = intval($_SESSION["user_id"] ?? 0);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

$BRANCHES = ["OFAR", "OBIC", "OGAL", "OMEG", "OMOA", "ORMI"];
$BILLING_RECEIVER = "BILLING";
$isBillingUser = ($role === "ADMIN" || $department === "BILLING" || $department === "BILLING AND COLLECTION");
$isBranchUser = ($role === "RETAIL" && $branch !== "");

if (!$isBillingUser && !$isBranchUser) {
    ordesk_forbidden("Only Billing and branch accounts can open BSR Ticketing.");
}

function bsrH($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function bsrColumnExists($conn, $table, $column) {
    $table = preg_replace('/[^A-Za-z0-9_]/', '', (string)$table);
    $column = preg_replace('/[^A-Za-z0-9_]/', '', (string)$column);
    if ($table === '' || $column === '') return false;
    $res = @mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '" . mysqli_real_escape_string($conn, $column) . "'");
    return $res && mysqli_num_rows($res) > 0;
}

function bsrEnsureTables($conn) {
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

    if (!bsrColumnExists($conn, "billing_tickets", "ticket_type")) {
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

    // PATCH 364 compatibility: move historical records whose item is explicitly BSR
    // out of the generic Billing queue without changing their original ticket number/history.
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

function bsrUploadDir() {
    $dir = __DIR__ . "/uploads/billing_attachments";
    ordesk_ensure_upload_dir($dir);
    return $dir;
}

function bsrSaveSharedAttachments($conn, $inputName, $ticketId, $ticketNo, $addedBy, $addedByEmail, $required = true) {
    if (!isset($_FILES[$inputName])) {
        if ($required) throw new Exception("Please upload at least one supporting file.");
        return 0;
    }

    $file = $_FILES[$inputName];
    $names = is_array($file["name"] ?? null) ? $file["name"] : [$file["name"] ?? ""];
    $saved = 0;

    foreach ($names as $i => $unused) {
        $error = is_array($file["error"] ?? null) ? ($file["error"][$i] ?? UPLOAD_ERR_NO_FILE) : ($file["error"] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) continue;

        $tmp = is_array($file["tmp_name"] ?? null) ? ($file["tmp_name"][$i] ?? "") : ($file["tmp_name"] ?? "");
        $name = is_array($file["name"] ?? null) ? ($file["name"][$i] ?? "") : ($file["name"] ?? "");
        $size = is_array($file["size"] ?? null) ? ($file["size"][$i] ?? 0) : ($file["size"] ?? 0);
        $info = ordesk_validate_uploaded_file($tmp, $name, $size, $error, "BSR attachment " . ($i + 1));
        if (!$info) continue;

        $safeTicket = preg_replace('/[^A-Za-z0-9_-]/', '_', $ticketNo);
        $newName = $safeTicket . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . "." . $info["extension"];
        $target = bsrUploadDir() . "/" . $newName;
        if (!move_uploaded_file($tmp, $target)) {
            throw new Exception("Failed saving attachment " . ($i + 1) . ".");
        }

        $relative = "uploads/billing_attachments/" . $newName;
        $fileNo = $saved + 1;
        $stmt = mysqli_prepare($conn, "INSERT INTO billing_ticket_attachments
            (ticket_id,file_no,attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email)
            VALUES (?,?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt, "iisssiis", $ticketId, $fileNo, $info["original_name"], $relative, $info["mime"], $info["size"], $addedBy, $addedByEmail);
        if (!mysqli_stmt_execute($stmt)) {
            @unlink($target);
            throw new Exception("Failed saving attachment record.");
        }
        $saved++;
    }

    if ($required && $saved <= 0) {
        throw new Exception("Please upload at least one supporting file.");
    }
    return $saved;
}

function bsrGenerateNo($prefix = "BSR") {
    return $prefix . "-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
}

function bsrFlash($type, $message) {
    $_SESSION["bsr_" . $type] = $message;
}

function bsrGetFlash($type) {
    $key = "bsr_" . $type;
    if (!empty($_SESSION[$key])) {
        $m = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $m;
    }
    return "";
}

function bsrRedirect($query = "") {
    header("Location: bsr_ticketing.php" . $query);
    exit;
}

function bsrLog($conn, $ticket, $action, $details, $oldStatus, $newStatus) {
    global $user_id, $email, $role, $branch;
    $ticketId = intval($ticket["id"] ?? 0);
    $ticketNo = (string)($ticket["ticket_no"] ?? "");
    $stmt = mysqli_prepare($conn, "INSERT INTO billing_history_logs
        (ticket_id,ticket_no,action,details,old_status,new_status,updated_by,updated_by_email,role,branch)
        VALUES (?,?,?,?,?,?,?,?,?,?)");
    mysqli_stmt_bind_param($stmt, "isssssisss", $ticketId, $ticketNo, $action, $details, $oldStatus, $newStatus, $user_id, $email, $role, $branch);
    mysqli_stmt_execute($stmt);
}

function bsrGetTicket($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT bt.*,
        (SELECT COUNT(*) FROM billing_ticket_items i WHERE i.ticket_id=bt.id) item_count,
        ((SELECT COUNT(*) FROM billing_ticket_attachments a WHERE a.ticket_id=bt.id) + (SELECT COUNT(*) FROM billing_ticket_items li WHERE li.ticket_id=bt.id AND COALESCE(li.attachment_path,'')<>'')) attachment_count
        FROM billing_tickets bt WHERE bt.id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bsrGetItems($conn, $id) {
    $out = [];
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_ticket_items WHERE ticket_id=? ORDER BY item_no,id");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) $out[] = $row;
    return $out;
}

function bsrGetAttachments($conn, $id) {
    // PATCH 365: BSR Ticketing must display BOTH the new shared batch attachments
    // and legacy per-entry Billing attachments. Historical BSR tickets created before
    // PATCH 364 stored their files in billing_ticket_items, so reading only the new
    // billing_ticket_attachments table made those files appear missing.
    $out = [];
    $seen = [];

    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_ticket_attachments WHERE ticket_id=? ORDER BY file_no,id");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $path = trim((string)($row['attachment_path'] ?? ''));
        if ($path === '' || isset($seen[$path])) continue;
        $row['attachment_source'] = 'shared';
        $seen[$path] = true;
        $out[] = $row;
    }

    // Compatibility fallback for BSRs that originally came from the old
    // Billing Ticketing module where attachments lived on each item row.
    $stmt = mysqli_prepare($conn, "SELECT id,item_no,attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email,added_at FROM billing_ticket_items WHERE ticket_id=? AND COALESCE(attachment_path,'')<>'' ORDER BY item_no,id");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $path = trim((string)($row['attachment_path'] ?? ''));
        if ($path === '' || isset($seen[$path])) continue;
        $out[] = [
            'id' => 'legacy-' . intval($row['id']),
            'ticket_id' => $id,
            'file_no' => intval($row['item_no']),
            'attachment_name' => $row['attachment_name'] ?: basename($path),
            'attachment_path' => $path,
            'attachment_type' => $row['attachment_type'] ?? '',
            'attachment_size' => intval($row['attachment_size'] ?? 0),
            'added_by' => intval($row['added_by'] ?? 0),
            'added_by_email' => $row['added_by_email'] ?? '',
            'added_at' => $row['added_at'] ?? null,
            'attachment_source' => 'legacy_item'
        ];
        $seen[$path] = true;
    }

    return $out;
}

function bsrPreserveLegacyAttachments($conn, $ticketId) {
    // PATCH 365: before a corrected legacy BSR replaces its old item rows,
    // copy any item-level file references into the shared attachment table.
    // The physical file is NOT duplicated; only the existing safe path is preserved.
    $existing = [];
    $stmt = mysqli_prepare($conn, "SELECT attachment_path FROM billing_ticket_attachments WHERE ticket_id=?");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $path = trim((string)($row['attachment_path'] ?? ''));
        if ($path !== '') $existing[$path] = true;
    }

    $maxFileNo = 0;
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(MAX(file_no),0) max_file_no FROM billing_ticket_attachments WHERE ticket_id=?");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res && ($row = mysqli_fetch_assoc($res))) $maxFileNo = intval($row['max_file_no'] ?? 0);

    $stmt = mysqli_prepare($conn, "SELECT attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email FROM billing_ticket_items WHERE ticket_id=? AND COALESCE(attachment_path,'')<>'' ORDER BY item_no,id");
    mysqli_stmt_bind_param($stmt, "i", $ticketId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $path = trim((string)($row['attachment_path'] ?? ''));
        if ($path === '' || isset($existing[$path])) continue;
        $maxFileNo++;
        $name = trim((string)($row['attachment_name'] ?? '')) ?: basename($path);
        $type = (string)($row['attachment_type'] ?? '');
        $size = intval($row['attachment_size'] ?? 0);
        $addedBy = intval($row['added_by'] ?? 0);
        $addedEmail = (string)($row['added_by_email'] ?? '');
        $ins = mysqli_prepare($conn, "INSERT INTO billing_ticket_attachments (ticket_id,file_no,attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email) VALUES (?,?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($ins, "iisssiis", $ticketId, $maxFileNo, $name, $path, $type, $size, $addedBy, $addedEmail);
        if (!mysqli_stmt_execute($ins)) throw new Exception("Unable to preserve an existing BSR attachment before correction.");
        $existing[$path] = true;
    }
}

function bsrCanAccess($ticket) {
    global $isBillingUser, $isBranchUser, $branch;
    if (!$ticket) return false;
    if ($isBillingUser) return true;
    if ($isBranchUser) return strtoupper((string)($ticket["sender_branch"] ?? "")) === $branch || strtoupper((string)($ticket["receiver"] ?? "")) === $branch;
    return false;
}

function bsrStatusLabel($status, $type = "BSR") {
    $status = strtoupper(trim((string)$status));
    $type = strtoupper(trim((string)$type));
    if ($type === "BSR_FORM_REQUEST") {
        $map = ["PENDING"=>"Pending", "FORM SENT"=>"Form Sent", "RECEIVED"=>"Received", "COMPLETED"=>"Completed", "CANCELLED"=>"Cancelled"];
        return $map[$status] ?? ucwords(strtolower($status));
    }
    $map = [
        "PENDING"=>"New",
        "SUBMITTED"=>"Submitted",
        "APPROVED"=>"Under Review",
        "RECEIVED"=>"Under Review",
        "UNDER REVIEW"=>"Under Review",
        "NEED REVISION"=>"Needs Correction",
        "COMPLETED"=>"Completed",
        "CANCELLED"=>"Cancelled"
    ];
    return $map[$status] ?? ucwords(strtolower($status));
}

function bsrStatusClass($status) {
    $s = strtoupper(trim((string)$status));
    if (in_array($s, ["COMPLETED","FORM SENT","RECEIVED"], true)) return "good";
    if ($s === "NEED REVISION") return "bad";
    if (in_array($s, ["PENDING","SUBMITTED"], true)) return "new";
    if (in_array($s, ["APPROVED","UNDER REVIEW"], true)) return "review";
    if ($s === "CANCELLED") return "muted";
    return "muted";
}

function bsrFormatDateTime($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y h:i A", $ts) : $value;
}

function bsrFormatDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y", $ts) : $value;
}

function bsrCoverage($items) {
    $dates = [];
    foreach ($items as $item) {
        $d = trim((string)($item["reference_date"] ?? ""));
        if ($d !== "") $dates[] = $d;
    }
    sort($dates);
    if (!$dates) return "No dates";
    if (count($dates) === 1) return bsrFormatDate($dates[0]);
    return bsrFormatDate($dates[0]) . " – " . bsrFormatDate($dates[count($dates)-1]);
}

function bsrFetchList($conn, $type, $mode, $search, $status, $branchFilter) {
    global $isBillingUser, $isBranchUser, $branch;
    $where = ["bt.ticket_type=?"];
    $params = [$type];
    $types = "s";

    if ($isBranchUser) {
        $where[] = "bt.sender_branch=?";
        $params[] = $branch;
        $types .= "s";
    }
    if ($isBillingUser && $branchFilter !== "") {
        $where[] = "bt.sender_branch=?";
        $params[] = $branchFilter;
        $types .= "s";
    }
    if ($status !== "") {
        $where[] = "bt.status=?";
        $params[] = $status;
        $types .= "s";
    }
    if ($mode === "history" && $isBillingUser) {
        $where[] = "bt.status IN ('COMPLETED','CANCELLED')";
    } elseif ($type === "BSR" && $isBillingUser) {
        $where[] = "bt.status NOT IN ('COMPLETED','CANCELLED')";
    } elseif ($type === "BSR_FORM_REQUEST" && $isBillingUser) {
        $where[] = "bt.status NOT IN ('COMPLETED','CANCELLED')";
    }
    if ($search !== "") {
        $where[] = "(bt.ticket_no LIKE ? OR bt.sender_branch LIKE ? OR bt.remarks LIKE ? OR bt.created_by_email LIKE ?)";
        $like = "%" . $search . "%";
        array_push($params, $like, $like, $like, $like);
        $types .= "ssss";
    }

    $sql = "SELECT bt.*,
        (SELECT COUNT(*) FROM billing_ticket_items i WHERE i.ticket_id=bt.id) item_count,
        (SELECT MIN(reference_date) FROM billing_ticket_items i WHERE i.ticket_id=bt.id) first_date,
        (SELECT MAX(reference_date) FROM billing_ticket_items i WHERE i.ticket_id=bt.id) last_date,
        ((SELECT COUNT(*) FROM billing_ticket_attachments a WHERE a.ticket_id=bt.id) + (SELECT COUNT(*) FROM billing_ticket_items li WHERE li.ticket_id=bt.id AND COALESCE(li.attachment_path,'')<>'')) attachment_count
        FROM billing_tickets bt WHERE " . implode(" AND ", $where) . " ORDER BY bt.updated_at DESC, bt.created_at DESC LIMIT 150";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    return $rows;
}

function bsrUpdateStatus($conn, $ticket, $newStatus, $note, $action) {
    global $user_id, $email;
    $id = intval($ticket["id"]);
    $old = strtoupper((string)$ticket["status"]);
    $completedAt = $newStatus === "COMPLETED" ? date("Y-m-d H:i:s") : null;
    $stmt = mysqli_prepare($conn, "UPDATE billing_tickets SET status=?, remarks=?, updated_by=?, updated_by_email=?, completed_at=? WHERE id=?");
    mysqli_stmt_bind_param($stmt, "ssissi", $newStatus, $note, $user_id, $email, $completedAt, $id);
    if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to update this BSR ticket.");
    bsrLog($conn, $ticket, $action, $note ?: "Status updated.", $old, $newStatus);
}

bsrEnsureTables($conn);

$mode = $_GET["mode"] ?? ($isBillingUser ? "received" : "send");
$allowedBillingModes = ["received", "form_requests", "history"];
$allowedBranchModes = ["send", "request_form", "my_form_requests", "history"];
if ($isBillingUser && !in_array($mode, $allowedBillingModes, true)) $mode = "received";
if ($isBranchUser && !in_array($mode, $allowedBranchModes, true)) $mode = "send";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = trim((string)($_POST["action"] ?? ""));
    $returnMode = trim((string)($_POST["return_mode"] ?? $mode));
    try {
        if ($action === "submit_bsr") {
            if (!$isBranchUser) throw new Exception("Only Branch users can submit BSR.");
            $dates = $_POST["reference_date"] ?? [];
            $notes = $_POST["row_note"] ?? [];
            $batchNote = trim((string)($_POST["batch_note"] ?? ""));
            if (!is_array($dates) || count($dates) <= 0) throw new Exception("Add at least one BSR date.");
            if (count($dates) > 100) throw new Exception("A BSR submission can contain up to 100 dates only.");

            $cleanRows = [];
            foreach ($dates as $i => $date) {
                $date = trim((string)$date);
                if ($date === "") continue;
                $obj = DateTime::createFromFormat("Y-m-d", $date);
                if (!$obj || $obj->format("Y-m-d") !== $date) throw new Exception("Invalid BSR date on row " . ($i + 1) . ".");
                $cleanRows[] = [$date, trim((string)($notes[$i] ?? ""))];
            }
            if (!$cleanRows) throw new Exception("Add at least one valid BSR date.");

            $ticketNo = bsrGenerateNo("BSR");
            mysqli_begin_transaction($conn);
            $stmt = mysqli_prepare($conn, "INSERT INTO billing_tickets
                (ticket_no,created_by,created_by_email,sender_branch,receiver,status,remarks,updated_by,updated_by_email,ticket_type)
                VALUES (?,?,?,?,?,'SUBMITTED',?,?,?,'BSR')");
            mysqli_stmt_bind_param($stmt, "sissssis", $ticketNo, $user_id, $email, $branch, $BILLING_RECEIVER, $batchNote, $user_id, $email);
            if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to create BSR submission.");
            $ticketId = mysqli_insert_id($conn);

            $itemNo = 0;
            foreach ($cleanRows as [$date, $rowNote]) {
                $itemNo++;
                $particulars = "BSR";
                $stmt = mysqli_prepare($conn, "INSERT INTO billing_ticket_items
                    (ticket_id,item_no,particulars,details,reference_date,attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email)
                    VALUES (?,?,?,?,?,'','','',0,?,?)");
                mysqli_stmt_bind_param($stmt, "iisssis", $ticketId, $itemNo, $particulars, $rowNote, $date, $user_id, $email);
                if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to save BSR date row " . $itemNo . ".");
            }
            $fileCount = bsrSaveSharedAttachments($conn, "bsr_attachments", $ticketId, $ticketNo, $user_id, $email, true);
            $ticket = ["id"=>$ticketId,"ticket_no"=>$ticketNo];
            bsrLog($conn, $ticket, "BSR_SUBMITTED", "Branch sent " . count($cleanRows) . " BSR date(s) with " . $fileCount . " shared attachment(s).", "", "SUBMITTED");
            mysqli_commit($conn);
            bsrFlash("success", "BSR sent to Billing: " . $ticketNo);
            bsrRedirect("?mode=history&ticket_id=" . $ticketId);
        }

        if ($action === "submit_bsr_correction") {
            if (!$isBranchUser) throw new Exception("Only Branch users can submit a corrected BSR.");
            $ticketId = intval($_POST["ticket_id"] ?? 0);
            $ticket = bsrGetTicket($conn, $ticketId);
            if (!$ticket || !bsrCanAccess($ticket) || strtoupper((string)$ticket["ticket_type"]) !== "BSR") throw new Exception("BSR submission not found.");
            if (strtoupper((string)$ticket["sender_branch"]) !== $branch || strtoupper((string)$ticket["status"]) !== "NEED REVISION") throw new Exception("This BSR is not waiting for a Branch correction.");
            $note = trim((string)($_POST["note"] ?? ""));
            $dates = $_POST["reference_date"] ?? [];
            $rowNotes = $_POST["row_note"] ?? [];
            $cleanRows = [];
            foreach ((array)$dates as $i => $date) {
                $date = trim((string)$date);
                if ($date === "") continue;
                $obj = DateTime::createFromFormat("Y-m-d", $date);
                if (!$obj || $obj->format("Y-m-d") !== $date) throw new Exception("Invalid corrected BSR date on row " . ($i + 1) . ".");
                $cleanRows[] = [$date, trim((string)($rowNotes[$i] ?? ""))];
            }
            if (!$cleanRows) throw new Exception("Keep at least one BSR date on the corrected submission.");
            if (count($cleanRows) > 100) throw new Exception("A BSR submission can contain up to 100 dates only.");
            mysqli_begin_transaction($conn);
            bsrPreserveLegacyAttachments($conn, $ticketId);
            $del = mysqli_prepare($conn, "DELETE FROM billing_ticket_items WHERE ticket_id=?");
            mysqli_stmt_bind_param($del, "i", $ticketId);
            if (!mysqli_stmt_execute($del)) throw new Exception("Unable to update the corrected BSR dates.");
            $itemNo = 0;
            foreach ($cleanRows as [$date, $rowNote]) {
                $itemNo++;
                $particulars = "BSR";
                $stmt = mysqli_prepare($conn, "INSERT INTO billing_ticket_items (ticket_id,item_no,particulars,details,reference_date,attachment_name,attachment_path,attachment_type,attachment_size,added_by,added_by_email) VALUES (?,?,?,?,?,'','','',0,?,?)");
                mysqli_stmt_bind_param($stmt, "iisssis", $ticketId, $itemNo, $particulars, $rowNote, $date, $user_id, $email);
                if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to save corrected BSR date row " . $itemNo . ".");
            }
            $count = bsrSaveSharedAttachments($conn, "correction_attachments", $ticketId, $ticket["ticket_no"], $user_id, $email, true);
            bsrUpdateStatus($conn, $ticket, "SUBMITTED", $note ?: "Branch submitted corrected BSR details and attachment(s).", "BSR_CORRECTION_SUBMITTED");
            mysqli_commit($conn);
            bsrFlash("success", "Corrected BSR sent back to Billing.");
            bsrRedirect("?mode=history&ticket_id=" . $ticketId);
        }

        if ($action === "request_blank_form") {
            if (!$isBranchUser) throw new Exception("Only Branch users can request a blank BSR form.");
            $note = trim((string)($_POST["request_note"] ?? ""));
            $ticketNo = bsrGenerateNo("BSRF");
            $stmt = mysqli_prepare($conn, "INSERT INTO billing_tickets
                (ticket_no,created_by,created_by_email,sender_branch,receiver,status,remarks,updated_by,updated_by_email,ticket_type)
                VALUES (?,?,?,?,?,'PENDING',?,?,?,'BSR_FORM_REQUEST')");
            mysqli_stmt_bind_param($stmt, "sissssis", $ticketNo, $user_id, $email, $branch, $BILLING_RECEIVER, $note, $user_id, $email);
            if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to send blank form request.");
            $ticketId = mysqli_insert_id($conn);
            bsrLog($conn, ["id"=>$ticketId,"ticket_no"=>$ticketNo], "BLANK_FORM_REQUESTED", $note ?: "Branch requested a blank BSR form.", "", "PENDING");
            bsrFlash("success", "Blank BSR form request sent to Billing.");
            bsrRedirect("?mode=my_form_requests&ticket_id=" . $ticketId);
        }

        if ($action === "bsr_action") {
            $ticketId = intval($_POST["ticket_id"] ?? 0);
            $ticket = bsrGetTicket($conn, $ticketId);
            if (!$ticket || !bsrCanAccess($ticket)) throw new Exception("BSR ticket not found or no access.");
            if (strtoupper((string)$ticket["ticket_type"]) !== "BSR") throw new Exception("Invalid BSR submission.");
            $status = strtoupper((string)$ticket["status"]);
            $task = strtoupper(trim((string)($_POST["task"] ?? "")));
            $note = trim((string)($_POST["note"] ?? ""));
            if (!$isBillingUser) throw new Exception("Only Billing can update a BSR submission.");

            if ($task === "REVIEW" && !in_array($status, ["COMPLETED","CANCELLED"], true)) {
                bsrUpdateStatus($conn, $ticket, "UNDER REVIEW", $note ?: "Billing is reviewing this BSR.", "BSR_UNDER_REVIEW");
            } elseif ($task === "CORRECTION" && !in_array($status, ["COMPLETED","CANCELLED"], true)) {
                if ($note === "") throw new Exception("Please add a correction note for the Branch.");
                bsrUpdateStatus($conn, $ticket, "NEED REVISION", $note, "BSR_NEEDS_CORRECTION");
            } elseif ($task === "COMPLETE" && !in_array($status, ["COMPLETED","CANCELLED"], true)) {
                bsrUpdateStatus($conn, $ticket, "COMPLETED", $note ?: "BSR completed by Billing.", "BSR_COMPLETED");
            } else {
                throw new Exception("This action is not available for the current BSR status.");
            }
            bsrFlash("success", "BSR status updated.");
            bsrRedirect("?mode=received&ticket_id=" . $ticketId);
        }

        if ($action === "send_blank_form") {
            if (!$isBillingUser) throw new Exception("Only Billing can send blank BSR forms.");
            $ticketId = intval($_POST["ticket_id"] ?? 0);
            $ticket = bsrGetTicket($conn, $ticketId);
            if (!$ticket || strtoupper((string)$ticket["ticket_type"]) !== "BSR_FORM_REQUEST") throw new Exception("Blank form request not found.");
            if (in_array(strtoupper((string)$ticket["status"]), ["COMPLETED","CANCELLED"], true)) throw new Exception("This form request is already closed.");
            $note = trim((string)($_POST["note"] ?? ""));
            mysqli_begin_transaction($conn);
            $count = bsrSaveSharedAttachments($conn, "blank_form_files", $ticketId, $ticket["ticket_no"], $user_id, $email, true);
            bsrUpdateStatus($conn, $ticket, "FORM SENT", $note ?: "Billing sent the requested blank BSR form.", "BLANK_FORM_SENT");
            mysqli_commit($conn);
            bsrFlash("success", "Blank BSR form sent to " . $ticket["sender_branch"] . ".");
            bsrRedirect("?mode=form_requests&ticket_id=" . $ticketId);
        }

        if ($action === "form_request_action") {
            $ticketId = intval($_POST["ticket_id"] ?? 0);
            $ticket = bsrGetTicket($conn, $ticketId);
            if (!$ticket || !bsrCanAccess($ticket) || strtoupper((string)$ticket["ticket_type"]) !== "BSR_FORM_REQUEST") throw new Exception("Blank form request not found or no access.");
            $task = strtoupper(trim((string)($_POST["task"] ?? "")));
            $note = trim((string)($_POST["note"] ?? ""));
            $status = strtoupper((string)$ticket["status"]);
            if ($task === "RECEIVED" && $isBranchUser && $status === "FORM SENT") {
                bsrUpdateStatus($conn, $ticket, "RECEIVED", $note ?: "Branch confirmed receipt of the blank BSR form.", "BLANK_FORM_RECEIVED");
            } elseif ($task === "COMPLETE" && $isBillingUser && in_array($status, ["FORM SENT","RECEIVED"], true)) {
                bsrUpdateStatus($conn, $ticket, "COMPLETED", $note ?: "Blank form request completed.", "BLANK_FORM_COMPLETED");
            } elseif ($task === "CANCEL" && $isBillingUser && !in_array($status, ["COMPLETED","CANCELLED"], true)) {
                if ($note === "") throw new Exception("Please add a reason before cancelling.");
                bsrUpdateStatus($conn, $ticket, "CANCELLED", $note, "BLANK_FORM_CANCELLED");
            } else {
                throw new Exception("This action is not available for the current form request.");
            }
            bsrFlash("success", "Blank form request updated.");
            bsrRedirect("?mode=" . urlencode($returnMode) . "&ticket_id=" . $ticketId);
        }
    } catch (Throwable $e) {
        @mysqli_rollback($conn);
        bsrFlash("error", $e->getMessage());
        bsrRedirect("?mode=" . urlencode($returnMode));
    }
}

$search = trim((string)($_GET["search"] ?? ""));
$status = strtoupper(trim((string)($_GET["status"] ?? "")));
$branchFilter = strtoupper(trim((string)($_GET["branch"] ?? "")));
if ($branchFilter !== "" && !in_array($branchFilter, $BRANCHES, true)) $branchFilter = "";
$selectedTicketId = intval($_GET["ticket_id"] ?? 0);

$success = bsrGetFlash("success");
$error = bsrGetFlash("error");

$listType = "BSR";
if (in_array($mode, ["form_requests","my_form_requests"], true)) $listType = "BSR_FORM_REQUEST";
if ($mode === "history") $listType = strtoupper(trim((string)($_GET["type"] ?? "BSR"))) === "FORM" ? "BSR_FORM_REQUEST" : "BSR";

$rows = [];
if (!in_array($mode, ["send","request_form"], true)) {
    $rows = bsrFetchList($conn, $listType, $mode, $search, $status, $branchFilter);
}

$selectedTicket = null;
$selectedItems = [];
$selectedAttachments = [];
if ($selectedTicketId > 0) {
    $candidate = bsrGetTicket($conn, $selectedTicketId);
    if ($candidate && bsrCanAccess($candidate) && strtoupper((string)$candidate["ticket_type"]) === $listType) {
        $selectedTicket = $candidate;
        $selectedItems = bsrGetItems($conn, $selectedTicketId);
        $selectedAttachments = bsrGetAttachments($conn, $selectedTicketId);
    }
}
if (!$selectedTicket && $rows) {
    $selectedTicket = $rows[0];
    $selectedTicketId = intval($selectedTicket["id"]);
    $selectedItems = bsrGetItems($conn, $selectedTicketId);
    $selectedAttachments = bsrGetAttachments($conn, $selectedTicketId);
}

function bsrCount($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return intval($row["total"] ?? 0);
}

if ($isBillingUser) {
    $stat1 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND status IN ('PENDING','SUBMITTED')");
    $stat2 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND status IN ('UNDER REVIEW','APPROVED','RECEIVED')");
    $stat3 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND status='NEED REVISION'");
    $stat4 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR_FORM_REQUEST' AND status='PENDING'");
} else {
    $stat1 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND sender_branch=? AND status IN ('PENDING','SUBMITTED','UNDER REVIEW','APPROVED','RECEIVED')", "s", $branch);
    $stat2 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND sender_branch=? AND status='NEED REVISION'", "s", $branch);
    $stat3 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR_FORM_REQUEST' AND sender_branch=? AND status='FORM SENT'", "s", $branch);
    $stat4 = bsrCount($conn, "SELECT COUNT(*) total FROM billing_tickets WHERE ticket_type='BSR' AND sender_branch=? AND status='COMPLETED'", "s", $branch);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BSR Ticketing | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <style>
        *{box-sizing:border-box;font-family:Arial,sans-serif!important}body{margin:0;background:#f3f6fb;color:#17233c}.main{margin-left:260px;padding:24px 28px 56px;min-height:100vh}.topbar{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;margin-bottom:18px}.topbar h1{margin:0;color:#244a95;font-size:30px}.topbar p{margin:6px 0 0;color:#667085;font-size:13px;font-weight:700}.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:11px;padding:10px 15px;text-decoration:none;cursor:pointer;font-weight:900;font-size:12px}.btn-primary{background:#2861bf;color:#fff}.btn-soft{background:#edf3ff;color:#244a95}.btn-good{background:#e8f8ee;color:#16803d;border:1px solid #bfe9cf}.btn-warn{background:#fff4df;color:#a86400;border:1px solid #ffd894}.btn-danger{background:#fff0f1;color:#c52c3e;border:1px solid #ffc9cf}.btn:disabled{opacity:.55;cursor:not-allowed}.message,.error{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-size:12px;font-weight:800}.message{background:#ecfdf3;border:1px solid #b7ebca;color:#16723a}.error{background:#fff1f2;border:1px solid #fecdd3;color:#b42318}.tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}.tab{padding:10px 14px;border:1px solid #dce5f4;border-radius:11px;background:#fff;color:#3f5578;text-decoration:none;font-size:12px;font-weight:900}.tab.active{background:#1768d7;color:#fff;border-color:#1768d7}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.stat{background:#fff;border:1px solid #dfe7f4;border-radius:16px;padding:15px}.stat small{display:block;color:#667085;font-size:10px;font-weight:900;text-transform:uppercase}.stat strong{display:block;margin-top:7px;color:#173f83;font-size:25px}.card,.panel{background:#fff;border:1px solid #dfe7f4;border-radius:18px;box-shadow:0 8px 24px rgba(18,48,92,.04)}.card{padding:18px}.section-title{margin:0;color:#244a95;font-size:20px}.section-sub{margin:6px 0 0;color:#667085;font-size:12px;font-weight:700;line-height:1.5}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:16px}.field label{display:block;margin-bottom:6px;color:#344054;font-size:11px;font-weight:900}.field input,.field textarea,.field select,.filter input,.filter select{width:100%;border:1px solid #d7e0ee;border-radius:11px;padding:11px 12px;background:#fff;color:#17233c;font-size:12px;outline:0}.field textarea{min-height:86px;resize:vertical}.field input:focus,.field textarea:focus,.field select:focus,.filter input:focus,.filter select:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}.date-tool{display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end;padding:14px;margin-top:16px;border:1px solid #dce6f5;border-radius:14px;background:#f8fbff}.date-table{margin-top:12px;border:1px solid #e1e8f3;border-radius:14px;overflow:hidden}.date-head,.date-row{display:grid;grid-template-columns:42px 170px minmax(0,1fr) 90px;gap:10px;align-items:center;padding:10px 12px}.date-head{background:#edf4ff;color:#31538a;font-size:10px;font-weight:900;text-transform:uppercase}.date-row{border-top:1px solid #edf1f7}.date-row:first-of-type{border-top:0}.date-row input{width:100%;border:1px solid #dbe3ef;border-radius:9px;padding:9px;font-size:12px}.date-no{width:28px;height:28px;border-radius:8px;background:#edf3ff;color:#244a95;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:11px}.upload-box{margin-top:14px;padding:16px;border:1px dashed #a9bfdf;border-radius:14px;background:#f9fbff}.upload-box strong{display:block;color:#244a95}.upload-box p{margin:5px 0 10px;color:#667085;font-size:11px;font-weight:700}.upload-box input{width:100%}.submit-row{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px}.submit-row span{font-size:11px;color:#667085;font-weight:700}.workspace{display:grid;grid-template-columns:minmax(330px,.8fr) minmax(0,1.35fr);gap:14px;align-items:start}.queue{overflow:hidden;position:sticky;top:12px}.queue-head{padding:16px;border-bottom:1px solid #e6edf7}.queue-head h2{margin:0;color:#244a95;font-size:18px}.queue-head p{margin:5px 0 0;color:#667085;font-size:11px}.filter{display:grid;grid-template-columns:1fr 150px;gap:8px;padding:12px;border-bottom:1px solid #edf1f7}.queue-list{max-height:610px;overflow:auto}.queue-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;padding:13px 15px;border-bottom:1px solid #edf1f7;text-decoration:none;color:inherit}.queue-item:hover{background:#f8fbff}.queue-item.active{background:#edf4ff;box-shadow:inset 4px 0 #2b68ca}.queue-item strong{display:block;color:#1f4b91;font-size:12px}.queue-item small{display:block;margin-top:5px;color:#667085;font-size:10px;font-weight:700;line-height:1.45}.pill{display:inline-flex;align-items:center;align-self:start;border-radius:999px;padding:6px 9px;font-size:10px;font-weight:900;white-space:nowrap}.pill.new{background:#fff4dd;color:#a46200}.pill.review{background:#e9f1ff;color:#2359ae}.pill.bad{background:#fff0f1;color:#c32639}.pill.good{background:#e8f8ee;color:#16803d}.pill.muted{background:#eef1f5;color:#667085}.detail{padding:18px}.detail-top{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.detail-top h2{margin:0;color:#244a95;font-size:22px}.detail-top p{margin:5px 0 0;color:#667085;font-size:12px;font-weight:700}.summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.summary-box{padding:12px;border:1px solid #e2e9f4;border-radius:12px;background:#fbfdff}.summary-box label{display:block;color:#667085;font-size:9px;font-weight:900;text-transform:uppercase}.summary-box b{display:block;margin-top:5px;color:#173f83;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.note{margin-top:12px;padding:12px;border:1px solid #e3eaf5;border-radius:12px;background:#fbfdff;font-size:11px;color:#475467;line-height:1.5}.note strong{color:#244a95}.dates{margin-top:14px}.dates h3,.files h3,.actions h3{margin:0 0 9px;color:#244a95;font-size:14px}.date-chips{display:flex;flex-wrap:wrap;gap:7px}.date-chip{padding:7px 9px;border-radius:9px;background:#edf3ff;color:#31538a;font-size:10px;font-weight:900}.files{margin-top:14px}.file-list{display:grid;gap:8px}.file{display:flex;justify-content:space-between;gap:10px;align-items:center;padding:10px 12px;border:1px solid #e3eaf4;border-radius:11px}.file span{min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:11px;font-weight:800;color:#475467}.actions{margin-top:16px;padding:14px;border:1px solid #dce7fa;border-radius:14px;background:#f8fbff}.action-grid{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto;gap:8px;align-items:end}.action-grid textarea{width:100%;min-height:62px;border:1px solid #d7e0ee;border-radius:10px;padding:10px;resize:vertical}.empty{padding:30px;text-align:center;color:#667085;font-size:12px;font-weight:800}.form-request-card{padding:16px}.form-request-card+.form-request-card{border-top:1px solid #edf1f7}.form-request-top{display:flex;justify-content:space-between;gap:10px}.form-request-top strong{color:#244a95}.form-request-meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:7px;color:#667085;font-size:10px;font-weight:700}.form-response{margin-top:12px;padding:12px;border:1px solid #e3eaf5;border-radius:12px;background:#fbfdff}.form-response form{display:grid;grid-template-columns:1fr minmax(180px,.8fr) auto;gap:8px;align-items:end}.history-type{display:flex;gap:8px;margin-bottom:12px}.history-type a{padding:8px 11px;border-radius:9px;text-decoration:none;background:#edf3ff;color:#244a95;font-size:11px;font-weight:900}.history-type a.active{background:#244a95;color:#fff}@media(max-width:1100px){.workspace{grid-template-columns:1fr}.queue{position:relative;top:auto}.queue-list{max-height:390px}.summary{grid-template-columns:repeat(2,1fr)}}@media(max-width:760px){.main{margin-left:0;padding:18px 14px 50px}.topbar{display:block}.tabs{margin-top:12px}.stats{grid-template-columns:repeat(2,1fr)}.form-grid,.date-tool,.filter,.action-grid,.form-response form{grid-template-columns:1fr}.date-head{display:none}.date-row{grid-template-columns:35px 1fr}.date-row input[type=text]{grid-column:2}.date-row button{grid-column:2}.summary{grid-template-columns:1fr}.submit-row{align-items:stretch;flex-direction:column}}
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $isBillingUser ? "BSR Ticketing" : ($branch . " BSR Ticketing"); ?></h1>
            <p><?php echo $isBillingUser ? "Review completed BSR submissions and answer Branch requests for blank BSR forms." : "Send completed BSRs to Billing or request a blank BSR form when you need one."; ?></p>
        </div>
        <?php if ($isBranchUser): ?><a class="btn btn-primary" href="bsr_ticketing.php?mode=send">+ Send BSR</a><?php endif; ?>
    </div>

    <?php if ($success): ?><div class="message"><?php echo bsrH($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo bsrH($error); ?></div><?php endif; ?>

    <div class="tabs">
        <?php if ($isBillingUser): ?>
            <a class="tab <?php echo $mode==='received'?'active':''; ?>" href="bsr_ticketing.php?mode=received">Received BSR</a>
            <a class="tab <?php echo $mode==='form_requests'?'active':''; ?>" href="bsr_ticketing.php?mode=form_requests">Blank Form Requests</a>
            <a class="tab <?php echo $mode==='history'?'active':''; ?>" href="bsr_ticketing.php?mode=history">BSR History</a>
        <?php else: ?>
            <a class="tab <?php echo $mode==='send'?'active':''; ?>" href="bsr_ticketing.php?mode=send">Send BSR</a>
            <a class="tab <?php echo $mode==='request_form'?'active':''; ?>" href="bsr_ticketing.php?mode=request_form">Request Blank Form</a>
            <a class="tab <?php echo $mode==='my_form_requests'?'active':''; ?>" href="bsr_ticketing.php?mode=my_form_requests">My Form Requests</a>
            <a class="tab <?php echo $mode==='history'?'active':''; ?>" href="bsr_ticketing.php?mode=history">BSR History</a>
        <?php endif; ?>
    </div>

    <div class="stats">
        <?php if ($isBillingUser): ?>
            <div class="stat"><small>New BSR</small><strong><?php echo $stat1; ?></strong></div>
            <div class="stat"><small>Under Review</small><strong><?php echo $stat2; ?></strong></div>
            <div class="stat"><small>Needs Correction</small><strong><?php echo $stat3; ?></strong></div>
            <div class="stat"><small>Pending Form Requests</small><strong><?php echo $stat4; ?></strong></div>
        <?php else: ?>
            <div class="stat"><small>Submitted / Review</small><strong><?php echo $stat1; ?></strong></div>
            <div class="stat"><small>Needs Correction</small><strong><?php echo $stat2; ?></strong></div>
            <div class="stat"><small>Blank Form Available</small><strong><?php echo $stat3; ?></strong></div>
            <div class="stat"><small>Completed BSR</small><strong><?php echo $stat4; ?></strong></div>
        <?php endif; ?>
    </div>

    <?php if ($mode === "send" && $isBranchUser): ?>
        <section class="card">
            <h2 class="section-title">Send Completed BSR</h2>
            <p class="section-sub">Generate the dates you are sending, edit any date if needed, then upload one shared photo/PDF or several files at once.</p>
            <form method="POST" enctype="multipart/form-data" id="bsr-send-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="submit_bsr">
                <input type="hidden" name="return_mode" value="send">
                <div class="date-tool">
                    <div class="field"><label>Start Date</label><input type="date" id="bsr-start"></div>
                    <div class="field"><label>End Date</label><input type="date" id="bsr-end"></div>
                    <button class="btn btn-soft" type="button" id="bsr-generate">Generate Dates</button>
                </div>
                <div class="date-table" id="bsr-date-table">
                    <div class="date-head"><span>#</span><span>Date</span><span>Optional Note</span><span>Action</span></div>
                    <div id="bsr-date-rows"></div>
                </div>
                <button type="button" class="btn btn-soft" id="bsr-add-date" style="margin-top:10px">+ Add Date</button>
                <div class="upload-box">
                    <strong>BSR Attachment(s)</strong>
                    <p>One photo can contain all BSR forms. If needed, you can select several photos or a PDF in the same upload area.</p>
                    <input type="file" name="bsr_attachments[]" multiple required>
                </div>
                <div class="field" style="margin-top:14px"><label>Branch Note (Optional)</label><textarea name="batch_note" placeholder="Add a note only if Billing needs extra context."></textarea></div>
                <div class="submit-row"><span>Dates stay editable until you submit.</span><button class="btn btn-primary" type="submit">Send BSR to Billing</button></div>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($mode === "request_form" && $isBranchUser): ?>
        <section class="card">
            <h2 class="section-title">Request Blank BSR Form</h2>
            <p class="section-sub">Use this only when your Branch needs a fresh blank BSR form from Billing.</p>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="request_blank_form">
                <input type="hidden" name="return_mode" value="request_form">
                <div class="form-grid">
                    <div class="field"><label>Branch</label><input value="<?php echo bsrH($branch); ?>" disabled></div>
                    <div class="field"><label>Request Note (Optional)</label><input name="request_note" placeholder="Example: Need fresh blank BSR form"></div>
                </div>
                <div class="submit-row"><span>Billing will attach the blank form here once it is ready.</span><button class="btn btn-primary" type="submit">Send Request to Billing</button></div>
            </form>
        </section>
    <?php endif; ?>

    <?php if (in_array($mode, ["received","form_requests","my_form_requests","history"], true)): ?>
        <?php if ($mode === "history"): ?>
            <div class="history-type">
                <?php $histType = strtoupper(trim((string)($_GET['type'] ?? 'BSR'))); ?>
                <a class="<?php echo $histType!=='FORM'?'active':''; ?>" href="bsr_ticketing.php?mode=history&type=BSR">BSR Submissions</a>
                <a class="<?php echo $histType==='FORM'?'active':''; ?>" href="bsr_ticketing.php?mode=history&type=FORM">Blank Form Requests</a>
            </div>
        <?php endif; ?>

        <?php if ($mode === "form_requests" || $mode === "my_form_requests"): ?>
            <section class="panel">
                <div class="queue-head"><h2><?php echo $isBillingUser ? "Blank Form Requests" : "My Blank Form Requests"; ?></h2><p><?php echo $isBillingUser ? "Send the requested blank form back to the Branch." : "Track your request and open the form once Billing sends it."; ?></p></div>
                <?php if (!$rows): ?><div class="empty">No blank BSR form requests found.</div><?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <?php $atts = bsrGetAttachments($conn, intval($r['id'])); ?>
                    <article class="form-request-card" id="request-<?php echo intval($r['id']); ?>">
                        <div class="form-request-top">
                            <div><strong><?php echo bsrH($r['ticket_no']); ?></strong><div class="form-request-meta"><span><?php echo bsrH($r['sender_branch']); ?> Branch</span><span>Requested <?php echo bsrH(bsrFormatDateTime($r['created_at'])); ?></span></div></div>
                            <span class="pill <?php echo bsrStatusClass($r['status']); ?>"><?php echo bsrH(bsrStatusLabel($r['status'], 'BSR_FORM_REQUEST')); ?></span>
                        </div>
                        <?php if (!empty($r['remarks'])): ?><div class="note"><strong>Latest Note:</strong> <?php echo bsrH($r['remarks']); ?></div><?php endif; ?>
                        <?php if ($atts): ?><div class="files"><h3>Blank Form File(s)</h3><div class="file-list"><?php foreach ($atts as $f): ?><div class="file"><span><?php echo bsrH($f['attachment_name']); ?></span><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" target="_blank" rel="noopener">Open Form</a></div><?php endforeach; ?></div></div><?php endif; ?>
                        <?php if ($isBillingUser && !in_array(strtoupper($r['status']), ['COMPLETED','CANCELLED'], true)): ?>
                            <div class="form-response">
                                <?php if (strtoupper($r['status']) === 'PENDING'): ?>
                                    <form method="POST" enctype="multipart/form-data">
                                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="send_blank_form"><input type="hidden" name="ticket_id" value="<?php echo intval($r['id']); ?>"><input type="hidden" name="return_mode" value="form_requests">
                                        <div class="field"><label>Attach Blank BSR Form</label><input type="file" name="blank_form_files[]" multiple required></div>
                                        <div class="field"><label>Note (Optional)</label><input name="note" placeholder="Example: Latest BSR form attached"></div>
                                        <button class="btn btn-primary" type="submit">Send Form to Branch</button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST">
                                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="form_request_action"><input type="hidden" name="task" value="COMPLETE"><input type="hidden" name="ticket_id" value="<?php echo intval($r['id']); ?>"><input type="hidden" name="return_mode" value="form_requests">
                                        <div class="field"><label>Billing Note (Optional)</label><input name="note" placeholder="Close this form request"></div><span></span><button class="btn btn-good" type="submit">Mark Completed</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($isBranchUser && strtoupper($r['status']) === 'FORM SENT'): ?>
                            <div class="submit-row">
                                <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="form_request_action"><input type="hidden" name="task" value="RECEIVED"><input type="hidden" name="ticket_id" value="<?php echo intval($r['id']); ?>"><input type="hidden" name="return_mode" value="my_form_requests"><button class="btn btn-good" type="submit">Confirm Form Received</button></form>
                                <a class="btn btn-primary" href="bsr_ticketing.php?mode=send">Send Completed BSR</a>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <div class="workspace">
                <section class="panel queue">
                    <div class="queue-head"><h2><?php echo $mode==='history' ? ($listType==='BSR'?'BSR History':'Blank Form History') : 'Received BSR'; ?></h2><p><?php echo $isBillingUser ? 'Select a Branch submission to review it.' : 'Your submitted BSR records.'; ?></p></div>
                    <form class="filter" method="GET">
                        <input type="hidden" name="mode" value="<?php echo bsrH($mode); ?>"><?php if($mode==='history'): ?><input type="hidden" name="type" value="<?php echo $listType==='BSR_FORM_REQUEST'?'FORM':'BSR'; ?>"><?php endif; ?>
                        <input name="search" value="<?php echo bsrH($search); ?>" placeholder="Search ticket or branch">
                        <?php if ($isBillingUser): ?><select name="branch"><option value="">All Branches</option><?php foreach($BRANCHES as $b): ?><option value="<?php echo $b; ?>" <?php echo $branchFilter===$b?'selected':''; ?>><?php echo $b; ?></option><?php endforeach; ?></select><?php else: ?><button class="btn btn-soft">Search</button><?php endif; ?>
                    </form>
                    <div class="queue-list">
                        <?php if (!$rows): ?><div class="empty">No BSR records found.</div><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <?php $coverage = ($r['first_date'] && $r['last_date']) ? (bsrFormatDate($r['first_date']) . ($r['first_date']!==$r['last_date'] ? ' – '.bsrFormatDate($r['last_date']) : '')) : 'No dates'; ?>
                            <a class="queue-item <?php echo intval($r['id'])===$selectedTicketId?'active':''; ?>" href="bsr_ticketing.php?mode=<?php echo bsrH($mode); ?><?php echo $mode==='history'?'&type='.($listType==='BSR_FORM_REQUEST'?'FORM':'BSR'):''; ?>&ticket_id=<?php echo intval($r['id']); ?>">
                                <span><strong><?php echo bsrH($r['ticket_no']); ?></strong><small><?php echo bsrH($r['sender_branch']); ?> • <?php echo bsrH($coverage); ?><br><?php echo intval($r['attachment_count']); ?> attachment(s)</small></span>
                                <span class="pill <?php echo bsrStatusClass($r['status']); ?>"><?php echo bsrH(bsrStatusLabel($r['status'], $r['ticket_type'])); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="panel detail">
                    <?php if (!$selectedTicket): ?><div class="empty">Select a BSR ticket to view the details.</div><?php else: ?>
                        <div class="detail-top"><div><h2><?php echo bsrH($selectedTicket['ticket_no']); ?></h2><p><?php echo bsrH($selectedTicket['sender_branch']); ?> Branch → Billing</p></div><span class="pill <?php echo bsrStatusClass($selectedTicket['status']); ?>"><?php echo bsrH(bsrStatusLabel($selectedTicket['status'], $selectedTicket['ticket_type'])); ?></span></div>
                        <div class="summary">
                            <div class="summary-box"><label>Branch</label><b><?php echo bsrH($selectedTicket['sender_branch']); ?></b></div>
                            <div class="summary-box"><label>Date Coverage</label><b><?php echo bsrH(bsrCoverage($selectedItems)); ?></b></div>
                            <div class="summary-box"><label>BSR Dates</label><b><?php echo count($selectedItems); ?></b></div>
                            <div class="summary-box"><label>Submitted</label><b><?php echo bsrH(bsrFormatDateTime($selectedTicket['created_at'])); ?></b></div>
                        </div>
                        <?php if (!empty($selectedTicket['remarks'])): ?><div class="note"><strong>Branch / Latest Note:</strong> <?php echo nl2br(bsrH($selectedTicket['remarks'])); ?></div><?php endif; ?>
                        <div class="dates"><h3>BSR Dates</h3><div class="date-chips"><?php foreach($selectedItems as $it): ?><span class="date-chip"><?php echo bsrH(bsrFormatDate($it['reference_date'])); ?><?php if(trim((string)$it['details'])!==''): ?> • <?php echo bsrH($it['details']); ?><?php endif; ?></span><?php endforeach; ?></div></div>
                        <div class="files"><h3>Attachments</h3><div class="file-list"><?php if(!$selectedAttachments): ?><div class="empty">No shared attachment found.</div><?php endif; ?><?php foreach($selectedAttachments as $f): ?><div class="file"><span><?php echo bsrH($f['attachment_name']); ?><?php if(!empty($f['added_at'])): ?> • <?php echo bsrH(bsrFormatDateTime($f['added_at'])); ?><?php endif; ?></span><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" target="_blank" rel="noopener">Open File</a></div><?php endforeach; ?></div></div>
                        <?php if ($isBillingUser && $listType==='BSR' && !in_array(strtoupper($selectedTicket['status']), ['COMPLETED','CANCELLED'], true)): ?>
                            <div class="actions"><h3>Update This BSR</h3><form method="POST" class="action-grid"><?php echo csrf_field(); ?><input type="hidden" name="action" value="bsr_action"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="received"><textarea name="note" placeholder="Add a note for the Branch. Required for Needs Correction."></textarea><button class="btn btn-soft" name="task" value="REVIEW">Under Review</button><button class="btn btn-warn" name="task" value="CORRECTION">Needs Correction</button><button class="btn btn-good" name="task" value="COMPLETE">Mark Completed</button></form></div>
                        <?php endif; ?>
                        <?php if ($isBranchUser && $listType==='BSR' && strtoupper($selectedTicket['status']) === 'NEED REVISION'): ?>
                            <div class="actions">
                                <h3>Correct and Resubmit BSR</h3>
                                <form method="POST" enctype="multipart/form-data">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="submit_bsr_correction"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="history">
                                    <div class="date-table"><div class="date-head"><span>#</span><span>Date</span><span>Optional Note</span><span></span></div><?php foreach($selectedItems as $idx=>$it): ?><div class="date-row"><span class="date-no"><?php echo $idx+1; ?></span><input type="date" name="reference_date[]" value="<?php echo bsrH($it['reference_date']); ?>" required><input type="text" name="row_note[]" value="<?php echo bsrH($it['details']); ?>" placeholder="Optional note"><span></span></div><?php endforeach; ?></div>
                                    <div class="form-grid"><div class="field"><label>Corrected Attachment(s)</label><input type="file" name="correction_attachments[]" multiple required></div><div class="field"><label>Branch Note (Optional)</label><input name="note" placeholder="What was corrected?"></div></div>
                                    <div class="submit-row"><span>You can fix the dates here before sending the correction.</span><button class="btn btn-primary" type="submit">Send Correction</button></div>
                                </form>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script>
(function(){
    var rows=document.getElementById('bsr-date-rows');
    if(!rows) return;
    function reindex(){rows.querySelectorAll('.date-row').forEach(function(r,i){r.querySelector('.date-no').textContent=i+1;});}
    function addRow(date,note){
        var div=document.createElement('div'); div.className='date-row';
        div.innerHTML='<span class="date-no"></span><input type="date" name="reference_date[]" required><input type="text" name="row_note[]" placeholder="Optional note for this date"><button type="button" class="btn btn-danger bsr-remove">Remove</button>';
        div.querySelector('input[type=date]').value=date||''; div.querySelector('input[type=text]').value=note||''; rows.appendChild(div); reindex();
    }
    document.getElementById('bsr-add-date').addEventListener('click',function(){addRow('', '');});
    document.getElementById('bsr-generate').addEventListener('click',function(){
        var s=document.getElementById('bsr-start').value,e=document.getElementById('bsr-end').value;
        if(!s||!e){alert('Select both Start Date and End Date.');return;}
        var start=new Date(s+'T00:00:00'),end=new Date(e+'T00:00:00'); if(end<start){alert('End Date must be on or after Start Date.');return;}
        var days=Math.round((end-start)/86400000)+1;if(days>100){alert('You can generate up to 100 dates at a time.');return;}
        rows.innerHTML=''; for(var d=new Date(start);d<=end;d.setDate(d.getDate()+1)){var iso=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');addRow(iso,'');}
    });
    rows.addEventListener('click',function(e){var b=e.target.closest('.bsr-remove');if(!b)return;b.closest('.date-row').remove();reindex();});
    document.getElementById('bsr-send-form').addEventListener('submit',function(e){if(rows.querySelectorAll('.date-row').length===0){e.preventDefault();alert('Generate or add at least one BSR date.');}});
    addRow('', '');
})();
</script>
</body>
</html>
