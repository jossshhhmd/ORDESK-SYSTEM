<?php
/* PATCH 364: Dedicated BSR Ticketing workspace for Branch submissions and blank-form requests. */
/* PATCH 366: Billing-side BSR Ticketing UI/UX refinement. No BSR data model or attachment workflow changes. */
/* PATCH 367: Rebuild Billing BSR Received list + dedicated Review detail page to match approved ORDESK reference. */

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

function bsrFileTypeLabel($file) {
    $mime = strtolower(trim((string)($file["attachment_type"] ?? "")));
    $name = strtolower(trim((string)($file["attachment_name"] ?? "")));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($mime === "application/pdf" || $ext === "pdf") return "PDF";
    if (strpos($mime, "image/") === 0 || in_array($ext, ["jpg","jpeg","png","webp"], true)) return strtoupper($ext === "jpeg" ? "JPG" : ($ext ?: "Image"));
    if ($ext !== "") return strtoupper($ext);
    return "File";
}

function bsrFileSizeLabel($bytes) {
    $bytes = intval($bytes);
    if ($bytes <= 0) return "";
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . " MB";
    if ($bytes >= 1024) return number_format($bytes / 1024, 0) . " KB";
    return $bytes . " B";
}

function bsrBillingStatusLabel($status, $type = "BSR") {
    $status = strtoupper(trim((string)$status));
    $type = strtoupper(trim((string)$type));
    if ($type === "BSR" && in_array($status, ["PENDING", "SUBMITTED"], true)) return "New";
    return bsrStatusLabel($status, $type);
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
        if ($type === "BSR" && $status === "NEW") {
            $where[] = "bt.status IN ('PENDING','SUBMITTED')";
        } elseif ($type === "BSR" && $status === "UNDER REVIEW") {
            $where[] = "bt.status IN ('UNDER REVIEW','APPROVED','RECEIVED')";
        } else {
            $where[] = "bt.status=?";
            $params[] = $status;
            $types .= "s";
        }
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
// PATCH 367: Billing Received BSR now uses a true list page first.
// Do not auto-open the first record; a ticket is opened only after the user clicks Review/Open.
if (!$selectedTicket && $rows && !($isBillingUser && $mode === "received")) {
    $selectedTicket = $rows[0];
    $selectedTicketId = intval($selectedTicket["id"]);
    $selectedItems = bsrGetItems($conn, $selectedTicketId);
    $selectedAttachments = bsrGetAttachments($conn, $selectedTicketId);
}

$receivedPage = max(1, intval($_GET["page"] ?? 1));
$receivedPageSize = 6;
$receivedTotalRows = ($isBillingUser && $mode === "received") ? count($rows) : 0;
$receivedTotalPages = max(1, (int)ceil($receivedTotalRows / $receivedPageSize));
if ($receivedPage > $receivedTotalPages) $receivedPage = $receivedTotalPages;
$receivedPageRows = ($isBillingUser && $mode === "received" && !$selectedTicket)
    ? array_slice($rows, ($receivedPage - 1) * $receivedPageSize, $receivedPageSize)
    : [];
$isBillingReceivedDetail = ($isBillingUser && $mode === "received" && $selectedTicket !== null);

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
        *{box-sizing:border-box;font-family:Arial,sans-serif!important}
        :root{--bsr-blue:#1768d7;--bsr-navy:#244a95;--bsr-text:#17233c;--bsr-muted:#667085;--bsr-bg:#f3f6fb;--bsr-border:#dfe7f4;--bsr-soft:#f8fbff;--bsr-success:#16803d;--bsr-warning:#a86400;--bsr-danger:#c32639;--bsr-radius:16px}
        body{margin:0;background:var(--bsr-bg);color:var(--bsr-text)}
        .main{margin-left:260px;padding:24px 28px 56px;min-height:100vh}
        .topbar{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;margin-bottom:16px}
        .topbar h1{margin:0;color:var(--bsr-navy);font-size:30px;letter-spacing:-.4px}
        .topbar p{margin:6px 0 0;color:var(--bsr-muted);font-size:13px;font-weight:600;line-height:1.45}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;border:1px solid transparent;border-radius:10px;padding:9px 14px;text-decoration:none;cursor:pointer;font-weight:800;font-size:12px;transition:.16s ease}
        .btn:hover{transform:translateY(-1px)}
        .btn:focus-visible,.tab:focus-visible,.queue-item:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid rgba(23,104,215,.22);outline-offset:2px}
        .btn-primary{background:#2861bf;color:#fff}.btn-primary:hover{background:#2256aa}
        .btn-soft{background:#edf3ff;color:#244a95;border-color:#d8e5fb}.btn-soft:hover{background:#e4edfc}
        .btn-good{background:#16803d;color:#fff;border-color:#16803d}.btn-good:hover{background:#126d34}
        .btn-warn{background:#fff4df;color:#9a5b00;border-color:#ffd894}.btn-warn:hover{background:#ffedc7}
        .btn-danger{background:#fff0f1;color:#b42335;border-color:#ffc9cf}.btn-danger:hover{background:#ffe5e8}
        .btn:disabled{opacity:.55;cursor:not-allowed;transform:none}
        .message,.error{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-size:12px;font-weight:700}.message{background:#ecfdf3;border:1px solid #b7ebca;color:#16723a}.error{background:#fff1f2;border:1px solid #fecdd3;color:#b42318}
        .tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}.tab{padding:10px 14px;border:1px solid #dce5f4;border-radius:10px;background:#fff;color:#3f5578;text-decoration:none;font-size:12px;font-weight:800}.tab:hover{background:#f8fbff}.tab.active{background:var(--bsr-blue);color:#fff;border-color:var(--bsr-blue)}
        .stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.stat{background:#fff;border:1px solid var(--bsr-border);border-radius:var(--bsr-radius);padding:14px 16px;min-height:84px}.stat small{display:block;color:var(--bsr-muted);font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.35px}.stat strong{display:block;margin-top:7px;color:#173f83;font-size:25px;line-height:1}.stat.stat-new{border-top:3px solid #2d6dcc}.stat.stat-review{border-top:3px solid #e4a11b}.stat.stat-correction{border-top:3px solid #d94b52}.stat.stat-forms{border-top:3px solid #7b879d}
        .card,.panel{background:#fff;border:1px solid var(--bsr-border);border-radius:18px;box-shadow:0 8px 24px rgba(18,48,92,.04)}.card{padding:18px}.section-title{margin:0;color:var(--bsr-navy);font-size:20px}.section-sub{margin:6px 0 0;color:var(--bsr-muted);font-size:12px;font-weight:600;line-height:1.5}
        .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:16px}.field label{display:block;margin-bottom:6px;color:#344054;font-size:11px;font-weight:800}.field input,.field textarea,.field select,.filter input,.filter select{width:100%;border:1px solid #d7e0ee;border-radius:10px;padding:10px 12px;background:#fff;color:var(--bsr-text);font-size:12px;outline:0}.field textarea{min-height:86px;resize:vertical}.field input:focus,.field textarea:focus,.field select:focus,.filter input:focus,.filter select:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}
        .date-tool{display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end;padding:14px;margin-top:16px;border:1px solid #dce6f5;border-radius:14px;background:#f8fbff}.date-table{margin-top:12px;border:1px solid #e1e8f3;border-radius:14px;overflow:hidden}.date-head,.date-row{display:grid;grid-template-columns:42px 170px minmax(0,1fr) 90px;gap:10px;align-items:center;padding:10px 12px}.date-head{background:#edf4ff;color:#31538a;font-size:10px;font-weight:900;text-transform:uppercase}.date-row{border-top:1px solid #edf1f7}.date-row:first-of-type{border-top:0}.date-row input{width:100%;border:1px solid #dbe3ef;border-radius:9px;padding:9px;font-size:12px}.date-no{width:28px;height:28px;border-radius:8px;background:#edf3ff;color:#244a95;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:11px}.upload-box{margin-top:14px;padding:16px;border:1px dashed #a9bfdf;border-radius:14px;background:#f9fbff}.upload-box strong{display:block;color:#244a95}.upload-box p{margin:5px 0 10px;color:#667085;font-size:11px;font-weight:700}.upload-box input{width:100%}.submit-row{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px}.submit-row span{font-size:11px;color:#667085;font-weight:700}
        .workspace{display:grid;grid-template-columns:minmax(320px,35fr) minmax(0,65fr);gap:16px;align-items:start}.queue{overflow:hidden;position:sticky;top:16px;max-height:calc(100vh - 120px);display:flex;flex-direction:column}.queue-head{padding:16px 16px 13px;border-bottom:1px solid #e6edf7}.queue-head h2{margin:0;color:var(--bsr-navy);font-size:18px}.queue-head p{margin:5px 0 0;color:var(--bsr-muted);font-size:11px;line-height:1.45}.filter{display:grid;grid-template-columns:minmax(0,1fr) 128px 135px auto;gap:8px;padding:12px;border-bottom:1px solid #edf1f7;background:#fbfdff}.filter .btn{min-height:36px}.queue-list{overflow:auto;min-height:200px;max-height:calc(100vh - 310px);scrollbar-gutter:stable}.queue-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:14px 15px;border-bottom:1px solid #edf1f7;text-decoration:none;color:inherit;transition:.14s ease;position:relative}.queue-item:hover{background:#f8fbff}.queue-item.active{background:#edf4ff;box-shadow:inset 4px 0 #2b68ca}.queue-item strong{display:block;color:#1f4b91;font-size:12px;line-height:1.35;overflow-wrap:anywhere}.queue-meta{display:block;margin-top:5px;color:#667085;font-size:10.5px;font-weight:700;line-height:1.45}.queue-attachments{display:block;margin-top:4px;color:#7b879d;font-size:10px;font-weight:700}.pill{display:inline-flex;align-items:center;align-self:start;border-radius:999px;padding:6px 9px;font-size:10px;font-weight:900;white-space:nowrap;border:1px solid transparent}.pill.new{background:#eaf2ff;color:#1f5fbd;border-color:#cfdef8}.pill.review{background:#fff4df;color:#9a5b00;border-color:#ffdda0}.pill.bad{background:#fff0f1;color:#b42335;border-color:#ffcfd4}.pill.good{background:#e8f8ee;color:#16803d;border-color:#c3ebd1}.pill.muted{background:#eef1f5;color:#667085;border-color:#e1e5eb}
        .detail{padding:20px;min-width:0}.detail-top{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding-bottom:14px;border-bottom:1px solid #edf1f7}.detail-top h2{margin:0;color:var(--bsr-navy);font-size:22px;line-height:1.25;overflow-wrap:anywhere}.detail-top p{margin:5px 0 0;color:var(--bsr-muted);font-size:12px;font-weight:600}.summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;margin-top:14px;border:1px solid #e3eaf4;border-radius:12px;overflow:hidden;background:#fbfdff}.summary-box{padding:11px 12px;border-right:1px solid #e8eef7;min-width:0}.summary-box:last-child{border-right:0}.summary-box label{display:block;color:#667085;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.3px}.summary-box b{display:block;margin-top:5px;color:#173f83;font-size:12px;line-height:1.4;white-space:normal;overflow-wrap:anywhere}.content-section{padding:16px 0;border-bottom:1px solid #edf1f7}.content-section:last-of-type{border-bottom:0}.content-section h3{margin:0 0 10px;color:var(--bsr-navy);font-size:14px}.note{margin-top:14px;padding:12px 13px;border-left:3px solid #7ea4de;border-radius:8px;background:#f8fbff;font-size:11.5px;color:#475467;line-height:1.55}.note strong{color:#244a95}.dates{margin-top:0}.date-detail-list{display:grid;gap:9px}.date-detail{padding:10px 0;border-bottom:1px solid #eef2f7}.date-detail:last-child{border-bottom:0}.date-detail strong{display:block;color:#173f83;font-size:12px}.date-detail p{margin:5px 0 0;color:#526178;font-size:11.5px;line-height:1.55;overflow-wrap:anywhere}.date-detail .no-note{color:#98a2b3;font-style:italic}.files{margin-top:0}.files>h3{margin:0 0 10px;color:var(--bsr-navy);font-size:14px}.form-request-card .files{margin-top:12px}.file-list{display:grid;gap:8px}.file{display:flex;justify-content:space-between;gap:14px;align-items:center;padding:11px 12px;border:1px solid #e3eaf4;border-radius:11px;background:#fff}.file-info{min-width:0}.file>span{min-width:0;color:#344054;font-size:11.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.file-name{display:block;color:#344054;font-size:11.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.file-meta{display:block;margin-top:4px;color:#7b879d;font-size:10px;font-weight:600}.file-actions{display:flex;gap:6px;flex-shrink:0}.empty-state{padding:22px 16px;text-align:center;border:1px dashed #d8e2ef;border-radius:11px;background:#fbfdff}.empty-state strong{display:block;color:#344054;font-size:12px}.empty-state span{display:block;margin-top:4px;color:#7b879d;font-size:10.5px;line-height:1.45}.actions{margin-top:16px;padding:14px 15px;border:1px solid #dce7fa;border-radius:14px;background:#f8fbff}.actions.sticky-review{position:sticky;bottom:12px;z-index:4;box-shadow:0 10px 28px rgba(18,48,92,.10)}.actions h3{margin:0;color:#244a95;font-size:14px}.actions-sub{margin:4px 0 12px;color:#667085;font-size:10.5px;line-height:1.45}.review-form label{display:block;margin-bottom:6px;color:#344054;font-size:11px;font-weight:800}.review-form textarea{width:100%;min-height:70px;border:1px solid #d7e0ee;border-radius:10px;padding:10px 11px;resize:vertical;font-size:12px;color:#17233c;background:#fff}.review-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:10px;flex-wrap:wrap}.field-error{display:none;margin-top:6px;color:#b42318;font-size:10.5px;font-weight:700}.field-error.show{display:block}.waiting-state{margin-top:16px;padding:14px;border:1px solid #ffd8dc;border-radius:13px;background:#fff7f7}.waiting-state strong{display:block;color:#b42335;font-size:12px}.waiting-state p{margin:5px 0 0;color:#667085;font-size:11px;line-height:1.5}.completed-state{margin-top:16px;padding:14px;border:1px solid #c7ead3;border-radius:13px;background:#f1fbf5}.completed-state strong{display:block;color:#16803d;font-size:12px}.completed-state p{margin:5px 0 0;color:#667085;font-size:11px;line-height:1.5}
        .empty{padding:30px;text-align:center;color:#667085;font-size:12px;font-weight:800}.form-request-card{padding:16px}.form-request-card+.form-request-card{border-top:1px solid #edf1f7}.form-request-top{display:flex;justify-content:space-between;gap:10px}.form-request-top strong{color:#244a95}.form-request-meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:7px;color:#667085;font-size:10px;font-weight:700}.form-response{margin-top:12px;padding:12px;border:1px solid #e3eaf5;border-radius:12px;background:#fbfdff}.form-response form{display:grid;grid-template-columns:1fr minmax(180px,.8fr) auto;gap:8px;align-items:end}.history-type{display:flex;gap:8px;margin-bottom:12px}.history-type a{padding:8px 11px;border-radius:9px;text-decoration:none;background:#edf3ff;color:#244a95;font-size:11px;font-weight:900}.history-type a.active{background:#244a95;color:#fff}
        .confirm-backdrop{position:fixed;inset:0;background:rgba(15,31,58,.46);z-index:1000;display:none;align-items:center;justify-content:center;padding:18px}.confirm-backdrop.open{display:flex}.confirm-modal{width:min(430px,100%);background:#fff;border-radius:16px;border:1px solid #dfe7f4;box-shadow:0 24px 60px rgba(15,31,58,.24);padding:20px}.confirm-modal h3{margin:0;color:#244a95;font-size:18px}.confirm-modal p{margin:8px 0 0;color:#667085;font-size:12px;line-height:1.55}.confirm-modal .modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
        @media(max-width:1180px){.workspace{grid-template-columns:minmax(300px,40fr) minmax(0,60fr)}.summary{grid-template-columns:repeat(2,1fr)}.summary-box:nth-child(2){border-right:0}.summary-box:nth-child(-n+2){border-bottom:1px solid #e8eef7}.filter{grid-template-columns:1fr 120px}.filter .status-filter{grid-column:1/2}.filter .btn{grid-column:2/3}.queue{position:relative;top:auto;max-height:none}.queue-list{max-height:520px}}
        @media(max-width:860px){.workspace{grid-template-columns:1fr}.queue-list{max-height:390px}.detail{padding:18px}.actions.sticky-review{position:relative;bottom:auto}.filter{grid-template-columns:1fr 1fr}.filter input{grid-column:1/-1}}
        @media(max-width:760px){.main{margin-left:0;padding:18px 14px 50px}.topbar{display:block}.tabs{margin-top:12px}.stats{grid-template-columns:repeat(2,1fr)}.form-grid,.date-tool,.form-response form{grid-template-columns:1fr}.filter{grid-template-columns:1fr}.filter input{grid-column:auto}.date-head{display:none}.date-row{grid-template-columns:35px 1fr}.date-row input[type=text]{grid-column:2}.date-row button{grid-column:2}.summary{grid-template-columns:1fr}.summary-box{border-right:0;border-bottom:1px solid #e8eef7}.summary-box:last-child{border-bottom:0}.submit-row{align-items:stretch;flex-direction:column}.detail-top{flex-direction:column}.file{align-items:flex-start;flex-direction:column}.file-actions{width:100%}.file-actions .btn{flex:1}.review-actions{justify-content:stretch}.review-actions .btn{flex:1}.confirm-modal .modal-actions{flex-direction:column-reverse}.confirm-modal .modal-actions .btn{width:100%}}

        /* PATCH 367 — approved Received BSR list + dedicated Review BSR detail UI */
        .stats-reference .stat{display:flex;align-items:center;gap:14px;min-height:98px;padding:15px 17px;border-top:1px solid var(--bsr-border);box-shadow:0 5px 16px rgba(22,54,102,.035)}
        .stats-reference .stat-icon{width:44px;height:44px;flex:0 0 44px;display:flex;align-items:center;justify-content:center;border-radius:13px;font-size:21px;font-weight:900;border:1px solid currentColor}
        .stats-reference .stat strong{margin:0;font-size:25px;color:#173f83;line-height:1}
        .stats-reference .stat small{margin-top:4px;color:#233f75;font-size:11px;text-transform:none;letter-spacing:0}
        .stats-reference .stat em{display:block;margin-top:4px;color:#8994a8;font-size:9.5px;font-style:normal;font-weight:600}
        .stats-reference .stat-new{background:#f8fbff}.stats-reference .stat-new .stat-icon{color:#1768d7;background:#edf5ff;border-color:#cfe0fa}
        .stats-reference .stat-review{background:#fffaf1}.stats-reference .stat-review .stat-icon{color:#d98700;background:#fff4df;border-color:#ffd99a}
        .stats-reference .stat-correction{background:#fff7f7}.stats-reference .stat-correction .stat-icon{color:#c83f45;background:#ffeded;border-color:#ffd0d2}
        .stats-reference .stat-forms{background:#f5fcf8}.stats-reference .stat-forms .stat-icon{color:#309861;background:#eaf8ef;border-color:#c9ecd7}

        .bsr-list-card{background:#fff;border:1px solid #dfe7f4;border-radius:16px;box-shadow:0 8px 22px rgba(18,48,92,.04);overflow:hidden}
        .bsr-list-card-head{padding:16px 18px 12px}.bsr-list-card-head h2{margin:0;color:#173f83;font-size:18px}.bsr-list-card-head p{margin:5px 0 0;color:#7a879b;font-size:11px;font-weight:600}
        .bsr-list-filters{display:grid;grid-template-columns:minmax(230px,1.4fr) minmax(150px,.65fr) minmax(150px,.65fr) auto;gap:10px;align-items:center;padding:0 18px 14px}
        .bsr-list-filters input,.bsr-list-filters select{width:100%;height:40px;border:1px solid #d7e0ee;border-radius:9px;background:#fff;padding:0 12px;color:#26354f;font-size:12px;outline:none}
        .bsr-list-filters input:focus,.bsr-list-filters select:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}
        .bsr-list-filters .btn{height:40px;min-width:74px}
        .bsr-table-wrap{border-top:1px solid #edf1f7;overflow:hidden}
        .bsr-data-table{width:100%;border-collapse:collapse;table-layout:fixed}.bsr-data-table th{padding:11px 14px;background:#f7faff;border-bottom:1px solid #dfe7f4;text-align:left;color:#58709a;font-size:9px;letter-spacing:.25px;text-transform:uppercase;font-weight:900}.bsr-data-table td{padding:12px 14px;border-bottom:1px solid #edf1f7;vertical-align:middle;color:#344054;font-size:11px}.bsr-data-table tbody tr:last-child td{border-bottom:0}.bsr-data-table tbody tr:hover{background:#fbfdff}
        .bsr-data-table th:nth-child(1){width:25%}.bsr-data-table th:nth-child(2){width:10%}.bsr-data-table th:nth-child(3){width:18%}.bsr-data-table th:nth-child(4){width:13%}.bsr-data-table th:nth-child(5){width:15%}.bsr-data-table th:nth-child(6){width:12%;text-align:right}
        .bsr-data-table td:last-child{text-align:right}.ticket-cell strong{display:block;color:#1357ad;font-size:11px;line-height:1.35;overflow-wrap:anywhere}.ticket-cell span{display:block;margin-top:4px;color:#8b95a8;font-size:9.5px;font-weight:600}.cell-strong{color:#27456f;font-weight:800}.cell-muted{color:#667085;font-weight:700}
        .table-action{min-width:66px;padding:7px 12px;min-height:32px;border-radius:8px}.table-action.btn-outline{background:#fff;color:#1768d7;border-color:#9fc0ee}.table-action.btn-outline:hover{background:#f3f8ff}
        .bsr-list-empty{padding:34px 20px;text-align:center;color:#7b879d;font-size:12px;border-top:1px solid #edf1f7}.bsr-list-empty strong{display:block;color:#344054;margin-bottom:4px}
        .bsr-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-top:1px solid #edf1f7;color:#7a879b;font-size:10px;font-weight:700}.pagination-buttons{display:flex;gap:6px;align-items:center}.page-btn{min-width:30px;height:30px;border-radius:8px;border:1px solid #dce5f3;background:#fff;color:#496589;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-size:10px;font-weight:900}.page-btn.current{background:#1768d7;color:#fff;border-color:#1768d7}.page-btn.disabled{opacity:.45;pointer-events:none}

        .bsr-detail-page{max-width:1160px;margin:0 auto}.detail-flash{max-width:1160px;margin:0 auto 14px}
        .bsr-back{display:inline-flex;align-items:center;gap:6px;margin:2px 0 12px;color:#1768d7;text-decoration:none;font-size:11px;font-weight:800}.bsr-back:hover{text-decoration:underline}
        .bsr-ticket-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:14px;padding:0 2px}.bsr-ticket-heading h1{margin:0;color:#123f86;font-size:25px;line-height:1.2;letter-spacing:-.25px;overflow-wrap:anywhere}.bsr-ticket-heading .route{margin:6px 0 0;color:#52627c;font-size:12px;font-weight:800}.bsr-ticket-heading .submitted-meta{margin:4px 0 0;color:#7c8799;font-size:10.5px;font-weight:600}
        .reference-card{background:#fff;border:1px solid #dfe7f4;border-radius:15px;box-shadow:0 6px 18px rgba(18,48,92,.035);padding:16px 17px;margin-bottom:12px}.reference-card-title{display:flex;align-items:center;gap:10px;margin:0 0 12px;color:#173f83;font-size:16px;font-weight:900}.section-icon{width:31px;height:31px;flex:0 0 31px;border-radius:9px;background:#edf5ff;color:#1768d7;display:inline-flex;align-items:center;justify-content:center;border:1px solid #d6e6fc}.section-icon svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
        .reference-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));border:1px solid #e2e9f4;border-radius:11px;overflow:hidden;background:#fbfdff}.reference-summary>div{padding:11px 13px;border-right:1px solid #e6edf6;min-width:0}.reference-summary>div:last-child{border-right:0}.reference-summary label{display:block;color:#728099;font-size:8.5px;text-transform:uppercase;font-weight:900;letter-spacing:.3px}.reference-summary strong{display:block;margin-top:5px;color:#143f82;font-size:11.5px;line-height:1.45;overflow-wrap:anywhere}
        .reference-date-list{display:grid;gap:9px}.reference-date-entry{padding:12px 13px;border:1px solid #dce6f4;border-radius:10px;background:#f8fbff}.reference-date-entry strong{display:block;color:#173f83;font-size:11.5px}.reference-date-entry p{margin:5px 0 0;color:#60708a;font-size:10.5px;line-height:1.55;overflow-wrap:anywhere}.reference-date-entry p.no-note{color:#9aa5b5;font-style:italic}
        .reference-files{display:grid;gap:9px}.reference-file{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:11px 12px;border:1px solid #e1e8f3;border-radius:10px;background:#fbfdff}.reference-file-main{min-width:0;display:flex;align-items:center;gap:10px}.file-icon-mini{width:34px;height:34px;border-radius:9px;background:#edf5ff;color:#1768d7;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:900}.reference-file .file-name{color:#2b3e5d;font-size:11px}.reference-file .file-meta{font-size:9.5px}.reference-empty{min-height:82px;display:flex;align-items:center;justify-content:center;gap:11px;border:1px dashed #d5e0ef;border-radius:10px;background:#fbfdff;text-align:left;padding:16px}.reference-empty-icon{width:38px;height:38px;border-radius:10px;background:#eef3f8;color:#7b8da7;display:flex;align-items:center;justify-content:center;font-size:18px}.reference-empty strong{display:block;color:#35435c;font-size:11px}.reference-empty span{display:block;margin-top:3px;color:#8893a5;font-size:9.5px}
        .review-reference-card{padding:16px 17px 14px}.review-reference-card .reference-card-title{margin-bottom:4px}.review-intro{margin:0 0 12px;color:#748197;font-size:10.5px;font-weight:600}.review-reference-card label{display:block;margin-bottom:6px;color:#344054;font-size:10.5px;font-weight:800}.review-reference-card textarea{width:100%;min-height:78px;border:1px solid #d7e0ee;border-radius:9px;padding:10px 11px;color:#24334e;font-size:11px;resize:vertical;outline:none}.review-reference-card textarea:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}.review-reference-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:10px}.review-reference-actions .btn{min-width:106px}
        .review-state-box{padding:13px 14px;border-radius:10px;border:1px solid #e1e8f3;background:#fbfdff}.review-state-box strong{display:block;font-size:11.5px}.review-state-box p{margin:4px 0 0;color:#68758b;font-size:10.5px;line-height:1.5}.review-state-box.correction{background:#fff7f7;border-color:#ffd4d6}.review-state-box.correction strong{color:#b42335}.review-state-box.completed{background:#f3fbf6;border-color:#caead5}.review-state-box.completed strong{color:#16803d}.latest-review-note{margin-top:10px;padding:10px 12px;border-left:3px solid #8fb0df;border-radius:7px;background:#f8fbff;color:#53647e;font-size:10.5px;line-height:1.5}.latest-review-note strong{color:#244a95}

        @media(max-width:1100px){.bsr-list-filters{grid-template-columns:1fr 1fr}.bsr-list-filters .btn{justify-self:stretch}.stats-reference{grid-template-columns:repeat(2,1fr)}.reference-summary{grid-template-columns:repeat(2,1fr)}.reference-summary>div:nth-child(2){border-right:0}.reference-summary>div:nth-child(-n+2){border-bottom:1px solid #e6edf6}}
        @media(max-width:760px){.stats-reference{grid-template-columns:1fr}.bsr-list-filters{grid-template-columns:1fr}.bsr-table-wrap{overflow:visible}.bsr-data-table,.bsr-data-table tbody,.bsr-data-table tr,.bsr-data-table td{display:block;width:100%}.bsr-data-table thead{display:none}.bsr-data-table tr{padding:12px 14px;border-top:1px solid #edf1f7}.bsr-data-table td{display:grid;grid-template-columns:105px minmax(0,1fr);gap:10px;padding:6px 0;border:0;text-align:left!important}.bsr-data-table td:before{content:attr(data-label);color:#7d899d;font-size:9px;text-transform:uppercase;font-weight:900}.bsr-data-table td[data-label="Ticket ID"]{display:block;padding-bottom:8px}.bsr-data-table td[data-label="Ticket ID"]:before{display:none}.bsr-data-table td:last-child{display:flex;justify-content:flex-end}.bsr-data-table td:last-child:before{display:none}.bsr-pagination{align-items:flex-start;flex-direction:column}.bsr-ticket-heading{flex-direction:column}.bsr-ticket-heading h1{font-size:21px}.reference-summary{grid-template-columns:1fr}.reference-summary>div{border-right:0;border-bottom:1px solid #e6edf6}.reference-summary>div:last-child{border-bottom:0}.reference-file{align-items:flex-start;flex-direction:column}.reference-file .file-actions{width:100%}.reference-file .file-actions .btn{flex:1}.review-reference-actions{flex-direction:column}.review-reference-actions .btn{width:100%}}
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <?php if (!$isBillingReceivedDetail): ?>
        <div class="topbar">
            <div>
                <h1><?php echo $isBillingUser ? "BSR Ticketing" : ($branch . " BSR Ticketing"); ?></h1>
                <p><?php echo $isBillingUser ? "Review BSR submissions and manage Branch form requests." : "Send completed BSRs to Billing or request a blank BSR form when you need one."; ?></p>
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

        <div class="stats <?php echo $isBillingUser ? 'stats-reference' : ''; ?>">
            <?php if ($isBillingUser): ?>
                <div class="stat stat-new"><span class="stat-icon">▤</span><div><strong><?php echo $stat1; ?></strong><small>New BSR</small><em>Recently submitted</em></div></div>
                <div class="stat stat-review"><span class="stat-icon">◷</span><div><strong><?php echo $stat2; ?></strong><small>Under Review</small><em>In progress</em></div></div>
                <div class="stat stat-correction"><span class="stat-icon">!</span><div><strong><?php echo $stat3; ?></strong><small>Needs Correction</small><em>For branch revision</em></div></div>
                <div class="stat stat-forms"><span class="stat-icon">▧</span><div><strong><?php echo $stat4; ?></strong><small>Pending Form Requests</small><em>Awaiting branch submission</em></div></div>
            <?php else: ?>
                <div class="stat"><small>Submitted / Review</small><strong><?php echo $stat1; ?></strong></div>
                <div class="stat"><small>Needs Correction</small><strong><?php echo $stat2; ?></strong></div>
                <div class="stat"><small>Blank Form Available</small><strong><?php echo $stat3; ?></strong></div>
                <div class="stat"><small>Completed BSR</small><strong><?php echo $stat4; ?></strong></div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if ($success): ?><div class="message detail-flash"><?php echo bsrH($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="error detail-flash"><?php echo bsrH($error); ?></div><?php endif; ?>
    <?php endif; ?>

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
            <?php if ($isBillingUser && $mode === 'received'): ?>
                <?php if (!$selectedTicket): ?>
                    <section class="bsr-list-card" aria-label="Received BSR list">
                        <div class="bsr-list-card-head">
                            <h2>Received BSR</h2>
                        </div>
                        <form class="bsr-list-filters" method="GET">
                            <input type="hidden" name="mode" value="received">
                            <input name="search" value="<?php echo bsrH($search); ?>" placeholder="Search ticket or branch" aria-label="Search ticket or branch">
                            <select name="branch" aria-label="Filter by Branch">
                                <option value="">All Branches</option>
                                <?php foreach($BRANCHES as $b): ?><option value="<?php echo $b; ?>" <?php echo $branchFilter===$b?'selected':''; ?>><?php echo $b; ?></option><?php endforeach; ?>
                            </select>
                            <select name="status" aria-label="Filter by status">
                                <option value="">All Statuses</option>
                                <option value="NEW" <?php echo $status==='NEW'?'selected':''; ?>>New</option>
                                <option value="UNDER REVIEW" <?php echo $status==='UNDER REVIEW'?'selected':''; ?>>Under Review</option>
                                <option value="NEED REVISION" <?php echo $status==='NEED REVISION'?'selected':''; ?>>Needs Correction</option>
                            </select>
                            <button class="btn btn-primary" type="submit">Apply</button>
                        </form>

                        <?php if (!$receivedPageRows): ?>
                            <div class="bsr-list-empty"><strong>No BSR records found</strong>Try changing the search or filters.</div>
                        <?php else: ?>
                            <div class="bsr-table-wrap">
                                <table class="bsr-data-table">
                                    <thead><tr><th>Ticket ID</th><th>Branch</th><th>Date Coverage</th><th>Attachments</th><th>Status</th><th>Actions</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($receivedPageRows as $r): ?>
                                        <?php
                                            $coverage = ($r['first_date'] && $r['last_date']) ? (bsrFormatDate($r['first_date']) . ($r['first_date']!==$r['last_date'] ? ' – '.bsrFormatDate($r['last_date']) : '')) : 'No dates';
                                            $billingLabel = bsrBillingStatusLabel($r['status'], $r['ticket_type']);
                                            $actionLabel = $billingLabel === 'New' ? 'Review' : ($billingLabel === 'Completed' ? 'View' : 'Open');
                                            $detailQuery = ['mode'=>'received','ticket_id'=>intval($r['id']),'page'=>$receivedPage];
                                            if ($search!=='') $detailQuery['search']=$search;
                                            if ($branchFilter!=='') $detailQuery['branch']=$branchFilter;
                                            if ($status!=='') $detailQuery['status']=$status;
                                        ?>
                                        <tr>
                                            <td data-label="Ticket ID" class="ticket-cell"><strong><?php echo bsrH($r['ticket_no']); ?></strong><span><?php echo bsrH(bsrFormatDate($r['created_at'])); ?></span></td>
                                            <td data-label="Branch" class="cell-strong"><?php echo bsrH($r['sender_branch']); ?></td>
                                            <td data-label="Date Coverage" class="cell-muted"><?php echo bsrH($coverage); ?></td>
                                            <td data-label="Attachments" class="cell-muted"><?php echo intval($r['attachment_count']); ?> <?php echo intval($r['attachment_count'])===1?'attachment':'attachments'; ?></td>
                                            <td data-label="Status"><span class="pill <?php echo bsrStatusClass($r['status']); ?>"><?php echo bsrH($billingLabel); ?></span></td>
                                            <td data-label="Actions"><a class="btn <?php echo $billingLabel==='New'?'btn-primary':'btn-outline'; ?> table-action" href="bsr_ticketing.php?<?php echo bsrH(http_build_query($detailQuery)); ?>"><?php echo bsrH($actionLabel); ?></a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <?php
                            $fromEntry = $receivedTotalRows > 0 ? (($receivedPage - 1) * $receivedPageSize + 1) : 0;
                            $toEntry = min($receivedTotalRows, $receivedPage * $receivedPageSize);
                            $basePageQuery = ['mode'=>'received'];
                            if ($search!=='') $basePageQuery['search']=$search;
                            if ($branchFilter!=='') $basePageQuery['branch']=$branchFilter;
                            if ($status!=='') $basePageQuery['status']=$status;
                            $prevQuery=$basePageQuery;$prevQuery['page']=max(1,$receivedPage-1);
                            $nextQuery=$basePageQuery;$nextQuery['page']=min($receivedTotalPages,$receivedPage+1);
                        ?>
                        <div class="bsr-pagination">
                            <span>Showing <?php echo $fromEntry; ?>–<?php echo $toEntry; ?> of <?php echo $receivedTotalRows; ?> entries</span>
                            <div class="pagination-buttons">
                                <a class="page-btn <?php echo $receivedPage<=1?'disabled':''; ?>" href="bsr_ticketing.php?<?php echo bsrH(http_build_query($prevQuery)); ?>" aria-label="Previous page">‹</a>
                                <span class="page-btn current"><?php echo $receivedPage; ?></span>
                                <a class="page-btn <?php echo $receivedPage>=$receivedTotalPages?'disabled':''; ?>" href="bsr_ticketing.php?<?php echo bsrH(http_build_query($nextQuery)); ?>" aria-label="Next page">›</a>
                            </div>
                        </div>
                    </section>
                <?php else: ?>
                    <?php
                        $selectedStatus = strtoupper(trim((string)$selectedTicket['status']));
                        $backQuery=['mode'=>'received','page'=>$receivedPage];
                        if($search!=='')$backQuery['search']=$search;
                        if($branchFilter!=='')$backQuery['branch']=$branchFilter;
                        if($status!=='')$backQuery['status']=$status;
                    ?>
                    <div class="bsr-detail-page">
                        <a class="bsr-back" href="bsr_ticketing.php?<?php echo bsrH(http_build_query($backQuery)); ?>">← Back to Received BSR</a>
                        <div class="bsr-ticket-heading">
                            <div>
                                <h1><?php echo bsrH($selectedTicket['ticket_no']); ?></h1>
                                <p class="route"><?php echo bsrH($selectedTicket['sender_branch']); ?> Branch → Billing</p>
                                <p class="submitted-meta">Submitted on <?php echo bsrH(bsrFormatDateTime($selectedTicket['created_at'])); ?></p>
                            </div>
                            <span class="pill <?php echo bsrStatusClass($selectedTicket['status']); ?>"><?php echo bsrH(bsrBillingStatusLabel($selectedTicket['status'], $selectedTicket['ticket_type'])); ?></span>
                        </div>

                        <section class="reference-card">
                            <h2 class="reference-card-title"><span class="section-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h8l4 4v14H7z"></path><path d="M15 3v5h5"></path><path d="M10 12h6M10 16h6"></path></svg></span>BSR Summary</h2>
                            <div class="reference-summary">
                                <div><label>Branch</label><strong><?php echo bsrH($selectedTicket['sender_branch']); ?></strong></div>
                                <div><label>Date Coverage</label><strong><?php echo bsrH(bsrCoverage($selectedItems)); ?></strong></div>
                                <div><label>BSR Dates</label><strong><?php echo count($selectedItems); ?></strong></div>
                                <div><label>Submitted</label><strong><?php echo bsrH(bsrFormatDateTime($selectedTicket['created_at'])); ?></strong></div>
                            </div>
                        </section>

                        <section class="reference-card">
                            <h2 class="reference-card-title"><span class="section-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M8 3v4M16 3v4M3 10h18"></path></svg></span>BSR Dates</h2>
                            <div class="reference-date-list">
                                <?php if (!$selectedItems): ?><div class="reference-empty"><span class="reference-empty-icon">□</span><div><strong>No BSR dates recorded</strong><span>This ticket does not contain dated BSR entries.</span></div></div><?php endif; ?>
                                <?php foreach($selectedItems as $it): ?>
                                    <div class="reference-date-entry">
                                        <strong><?php echo bsrH(bsrFormatDate($it['reference_date'])); ?></strong>
                                        <?php if(trim((string)$it['details'])!==''): ?><p><?php echo nl2br(bsrH($it['details'])); ?></p><?php else: ?><p class="no-note">No additional note for this date.</p><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <section class="reference-card">
                            <h2 class="reference-card-title"><span class="section-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 12.5l5.7-5.7a4 4 0 015.6 5.7l-8.5 8.4a6 6 0 01-8.5-8.5l8.1-8.1"></path></svg></span>Attachments</h2>
                            <div class="reference-files">
                                <?php if(!$selectedAttachments): ?>
                                    <div class="reference-empty"><span class="reference-empty-icon">▤</span><div><strong>No attachments submitted</strong><span>The Branch did not attach a file to this BSR.</span></div></div>
                                <?php endif; ?>
                                <?php foreach($selectedAttachments as $f): ?>
                                    <?php $fileMeta = array_filter([bsrFileTypeLabel($f), bsrFileSizeLabel($f['attachment_size'] ?? 0), !empty($f['added_at']) ? bsrFormatDateTime($f['added_at']) : '']); ?>
                                    <div class="reference-file">
                                        <div class="reference-file-main"><span class="file-icon-mini">▤</span><div class="file-info"><span class="file-name"><?php echo bsrH($f['attachment_name']); ?></span><span class="file-meta"><?php echo bsrH(implode(' • ', $fileMeta)); ?></span></div></div>
                                        <div class="file-actions"><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" target="_blank" rel="noopener">View</a><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" download>Download</a></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <section class="reference-card review-reference-card">
                            <h2 class="reference-card-title"><span class="section-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18H6z"></path><path d="M9 8h6M9 12h6M9 16h4"></path></svg></span>Review BSR</h2>
                            <?php if (in_array($selectedStatus, ['PENDING','SUBMITTED'], true)): ?>
                                <p class="review-intro">Start the review when you are ready to check this submission.</p>
                                <form method="POST" class="bsr-review-form">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="bsr_action"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="received"><input type="hidden" name="task" value="">
                                    <label for="review-note-<?php echo intval($selectedTicket['id']); ?>">Review Note <span style="font-weight:600;color:#98a2b3">(optional)</span></label>
                                    <textarea id="review-note-<?php echo intval($selectedTicket['id']); ?>" name="note" placeholder="Add a note for the Branch."></textarea>
                                    <div class="field-error" role="alert">Please enter what the Branch needs to correct.</div>
                                    <div class="review-reference-actions"><button class="btn btn-primary js-review-action" type="button" data-task="REVIEW" data-title="Start review?" data-message="This BSR will move to Under Review.">Start Review</button></div>
                                </form>
                            <?php elseif (in_array($selectedStatus, ['UNDER REVIEW','APPROVED','RECEIVED'], true)): ?>
                                <p class="review-intro">Review the submission, then request a correction or complete the BSR.</p>
                                <form method="POST" class="bsr-review-form">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="bsr_action"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="received"><input type="hidden" name="task" value="">
                                    <label for="review-note-<?php echo intval($selectedTicket['id']); ?>">Review Note</label>
                                    <textarea id="review-note-<?php echo intval($selectedTicket['id']); ?>" name="note" placeholder="Add a note for the Branch."></textarea>
                                    <div class="field-error" role="alert">Please enter what the Branch needs to correct.</div>
                                    <div class="review-reference-actions"><button class="btn btn-warn js-review-action" type="button" data-task="CORRECTION" data-title="Request correction?" data-message="The Branch will be asked to correct and resubmit this BSR.">Request Correction</button><button class="btn btn-good js-review-action" type="button" data-task="COMPLETE" data-title="Mark BSR completed?" data-message="This BSR will be marked Completed.">Mark Completed</button></div>
                                </form>
                            <?php elseif ($selectedStatus === 'NEED REVISION'): ?>
                                <div class="review-state-box correction"><strong>Waiting for Branch correction</strong><p>The Branch has been asked to correct and resubmit this BSR.</p></div>
                                <?php if (!empty($selectedTicket['remarks'])): ?><div class="latest-review-note"><strong>Correction Note:</strong> <?php echo nl2br(bsrH($selectedTicket['remarks'])); ?></div><?php endif; ?>
                            <?php elseif ($selectedStatus === 'COMPLETED'): ?>
                                <div class="review-state-box completed"><strong>BSR completed</strong><p>This submission is closed and remains available in BSR History.</p></div>
                                <?php if (!empty($selectedTicket['remarks'])): ?><div class="latest-review-note"><strong>Final Review Note:</strong> <?php echo nl2br(bsrH($selectedTicket['remarks'])); ?></div><?php endif; ?>
                            <?php else: ?>
                                <div class="review-state-box"><strong><?php echo bsrH(bsrBillingStatusLabel($selectedTicket['status'], $selectedTicket['ticket_type'])); ?></strong><p>No additional Billing action is available for this status.</p></div>
                            <?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="workspace">
                <section class="panel queue">
                    <div class="queue-head">
                        <h2><?php echo $mode==='history' ? ($listType==='BSR'?'BSR History':'Blank Form History') : 'Received BSR'; ?></h2>
                        <p><?php echo $isBillingUser ? 'Select a BSR to review.' : 'Your submitted BSR records.'; ?></p>
                    </div>
                    <form class="filter" method="GET">
                        <input type="hidden" name="mode" value="<?php echo bsrH($mode); ?>"><?php if($mode==='history'): ?><input type="hidden" name="type" value="<?php echo $listType==='BSR_FORM_REQUEST'?'FORM':'BSR'; ?>"><?php endif; ?>
                        <input name="search" value="<?php echo bsrH($search); ?>" placeholder="Search ticket or branch" aria-label="Search ticket or branch">
                        <?php if ($isBillingUser): ?>
                            <select name="branch" aria-label="Filter by Branch"><option value="">All Branches</option><?php foreach($BRANCHES as $b): ?><option value="<?php echo $b; ?>" <?php echo $branchFilter===$b?'selected':''; ?>><?php echo $b; ?></option><?php endforeach; ?></select>
                            <?php if ($listType==='BSR' && $mode!=='history'): ?>
                                <select class="status-filter" name="status" aria-label="Filter by status">
                                    <option value="">All Statuses</option>
                                    <option value="NEW" <?php echo $status==='NEW'?'selected':''; ?>>New</option>
                                    <option value="UNDER REVIEW" <?php echo $status==='UNDER REVIEW'?'selected':''; ?>>Under Review</option>
                                    <option value="NEED REVISION" <?php echo $status==='NEED REVISION'?'selected':''; ?>>Needs Correction</option>
                                </select>
                                <button class="btn btn-soft" type="submit">Apply</button>
                            <?php else: ?><button class="btn btn-soft" type="submit">Apply</button><?php endif; ?>
                        <?php else: ?><button class="btn btn-soft" type="submit">Search</button><?php endif; ?>
                    </form>
                    <div class="queue-list" aria-label="BSR request list">
                        <?php if (!$rows): ?><div class="empty-state"><strong>No BSR records found</strong><span>Try changing the search or filter.</span></div><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                                $coverage = ($r['first_date'] && $r['last_date']) ? (bsrFormatDate($r['first_date']) . ($r['first_date']!==$r['last_date'] ? ' – '.bsrFormatDate($r['last_date']) : '')) : 'No dates';
                                $rowQuery = ['mode'=>$mode,'ticket_id'=>intval($r['id'])];
                                if ($mode==='history') $rowQuery['type'] = $listType==='BSR_FORM_REQUEST'?'FORM':'BSR';
                                if ($search!=='') $rowQuery['search'] = $search;
                                if ($branchFilter!=='') $rowQuery['branch'] = $branchFilter;
                                if ($status!=='') $rowQuery['status'] = $status;
                            ?>
                            <a class="queue-item <?php echo intval($r['id'])===$selectedTicketId?'active':''; ?>" href="bsr_ticketing.php?<?php echo bsrH(http_build_query($rowQuery)); ?>" <?php echo intval($r['id'])===$selectedTicketId?'aria-current="true"':''; ?>>
                                <span>
                                    <strong><?php echo bsrH($r['ticket_no']); ?></strong>
                                    <span class="queue-meta"><?php echo bsrH($r['sender_branch']); ?> • <?php echo bsrH($coverage); ?></span>
                                    <span class="queue-attachments"><?php echo intval($r['attachment_count']); ?> <?php echo intval($r['attachment_count'])===1?'attachment':'attachments'; ?></span>
                                </span>
                                <span class="pill <?php echo bsrStatusClass($r['status']); ?>"><?php echo bsrH($isBillingUser ? bsrBillingStatusLabel($r['status'], $r['ticket_type']) : bsrStatusLabel($r['status'], $r['ticket_type'])); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="panel detail">
                    <?php if (!$selectedTicket): ?><div class="empty-state"><strong>Select a BSR to review</strong><span>Choose a ticket from the request list.</span></div><?php else: ?>
                        <?php $selectedStatus = strtoupper(trim((string)$selectedTicket['status'])); ?>
                        <div class="detail-top">
                            <div><h2><?php echo bsrH($selectedTicket['ticket_no']); ?></h2><p><?php echo bsrH($selectedTicket['sender_branch']); ?> Branch → Billing</p></div>
                            <span class="pill <?php echo bsrStatusClass($selectedTicket['status']); ?>"><?php echo bsrH($isBillingUser ? bsrBillingStatusLabel($selectedTicket['status'], $selectedTicket['ticket_type']) : bsrStatusLabel($selectedTicket['status'], $selectedTicket['ticket_type'])); ?></span>
                        </div>
                        <div class="summary" aria-label="BSR summary">
                            <div class="summary-box"><label>Branch</label><b><?php echo bsrH($selectedTicket['sender_branch']); ?></b></div>
                            <div class="summary-box"><label>Date Coverage</label><b><?php echo bsrH(bsrCoverage($selectedItems)); ?></b></div>
                            <div class="summary-box"><label>BSR Dates</label><b><?php echo count($selectedItems); ?></b></div>
                            <div class="summary-box"><label>Submitted</label><b><?php echo bsrH(bsrFormatDateTime($selectedTicket['created_at'])); ?></b></div>
                        </div>
                        <?php if (!empty($selectedTicket['remarks'])): ?><div class="note"><strong>Latest Note:</strong> <?php echo nl2br(bsrH($selectedTicket['remarks'])); ?></div><?php endif; ?>

                        <div class="content-section dates">
                            <h3>BSR Dates</h3>
                            <div class="date-detail-list">
                                <?php if (!$selectedItems): ?><div class="empty-state"><strong>No BSR dates recorded</strong><span>This ticket does not contain dated BSR entries.</span></div><?php endif; ?>
                                <?php foreach($selectedItems as $it): ?>
                                    <div class="date-detail">
                                        <strong><?php echo bsrH(bsrFormatDate($it['reference_date'])); ?></strong>
                                        <?php if(trim((string)$it['details'])!==''): ?><p><?php echo nl2br(bsrH($it['details'])); ?></p><?php else: ?><p class="no-note">No additional note for this date.</p><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="content-section files">
                            <h3>Attachments</h3>
                            <div class="file-list">
                                <?php if(!$selectedAttachments): ?><div class="empty-state"><strong>No attachments submitted</strong><span>The Branch did not attach a file to this BSR.</span></div><?php endif; ?>
                                <?php foreach($selectedAttachments as $f): ?>
                                    <?php $fileMeta = array_filter([bsrFileTypeLabel($f), bsrFileSizeLabel($f['attachment_size'] ?? 0), !empty($f['added_at']) ? bsrFormatDateTime($f['added_at']) : '']); ?>
                                    <div class="file">
                                        <div class="file-info"><span class="file-name"><?php echo bsrH($f['attachment_name']); ?></span><span class="file-meta"><?php echo bsrH(implode(' • ', $fileMeta)); ?></span></div>
                                        <div class="file-actions"><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" target="_blank" rel="noopener">View</a><a class="btn btn-soft" href="<?php echo bsrH($f['attachment_path']); ?>" download>Download</a></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($isBillingUser && $listType==='BSR' && in_array($selectedStatus, ['PENDING','SUBMITTED'], true)): ?>
                            <div class="actions sticky-review">
                                <h3>Review BSR</h3><p class="actions-sub">Start the review when you are ready to check this submission.</p>
                                <form method="POST" class="review-form bsr-review-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="bsr_action"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="received"><input type="hidden" name="task" value="">
                                    <label for="review-note-<?php echo intval($selectedTicket['id']); ?>">Review Note <span style="font-weight:600;color:#98a2b3">(optional)</span></label>
                                    <textarea id="review-note-<?php echo intval($selectedTicket['id']); ?>" name="note" placeholder="Add a note for the Branch."></textarea>
                                    <div class="field-error" role="alert">Please enter what the Branch needs to correct.</div>
                                    <div class="review-actions"><button class="btn btn-primary js-review-action" type="button" data-task="REVIEW" data-title="Start review?" data-message="This BSR will move to Under Review.">Start Review</button></div>
                                </form>
                            </div>
                        <?php elseif ($isBillingUser && $listType==='BSR' && in_array($selectedStatus, ['UNDER REVIEW','APPROVED','RECEIVED'], true)): ?>
                            <div class="actions sticky-review">
                                <h3>Review BSR</h3><p class="actions-sub">Add a note if the Branch needs an update or correction.</p>
                                <form method="POST" class="review-form bsr-review-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="bsr_action"><input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket['id']); ?>"><input type="hidden" name="return_mode" value="received"><input type="hidden" name="task" value="">
                                    <label for="review-note-<?php echo intval($selectedTicket['id']); ?>">Review Note</label>
                                    <textarea id="review-note-<?php echo intval($selectedTicket['id']); ?>" name="note" placeholder="Add a note for the Branch."></textarea>
                                    <div class="field-error" role="alert">Please enter what the Branch needs to correct.</div>
                                    <div class="review-actions"><button class="btn btn-warn js-review-action" type="button" data-task="CORRECTION" data-title="Request correction?" data-message="The Branch will be asked to correct and resubmit this BSR.">Request Correction</button><button class="btn btn-good js-review-action" type="button" data-task="COMPLETE" data-title="Mark BSR completed?" data-message="This BSR will be marked Completed.">Mark Completed</button></div>
                                </form>
                            </div>
                        <?php elseif ($isBillingUser && $listType==='BSR' && $selectedStatus === 'NEED REVISION'): ?>
                            <div class="waiting-state"><strong>Waiting for Branch correction</strong><p>The Branch has been asked to correct this BSR. Billing actions will be available again after resubmission.</p></div>
                        <?php elseif ($isBillingUser && $listType==='BSR' && $selectedStatus === 'COMPLETED'): ?>
                            <div class="completed-state"><strong>BSR completed</strong><p>This submission is closed. The record remains available in BSR History.</p></div>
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
    <?php endif; ?>
</div>
<div class="confirm-backdrop" id="bsr-confirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="bsr-confirm-title" aria-describedby="bsr-confirm-message">
    <div class="confirm-modal">
        <h3 id="bsr-confirm-title">Confirm action</h3>
        <p id="bsr-confirm-message">Continue with this BSR update?</p>
        <div class="modal-actions"><button type="button" class="btn btn-soft" id="bsr-confirm-cancel">Cancel</button><button type="button" class="btn btn-primary" id="bsr-confirm-ok">Confirm</button></div>
    </div>
</div>
<script>

(function(){
    var backdrop=document.getElementById('bsr-confirm-backdrop');
    if(!backdrop) return;
    var title=document.getElementById('bsr-confirm-title');
    var message=document.getElementById('bsr-confirm-message');
    var cancel=document.getElementById('bsr-confirm-cancel');
    var ok=document.getElementById('bsr-confirm-ok');
    var pendingForm=null;
    var previousFocus=null;

    function closeModal(){backdrop.classList.remove('open');pendingForm=null;if(previousFocus)previousFocus.focus();}
    document.addEventListener('click',function(e){
        var btn=e.target.closest('.js-review-action');
        if(!btn) return;
        var form=btn.closest('.bsr-review-form');
        if(!form) return;
        var note=form.querySelector('textarea[name="note"]');
        var error=form.querySelector('.field-error');
        var task=btn.getAttribute('data-task')||'';
        if(error) error.classList.remove('show');
        if(task==='CORRECTION' && (!note || !note.value.trim())){
            if(error) error.classList.add('show');
            if(note){note.focus();note.setAttribute('aria-invalid','true');}
            return;
        }
        if(note) note.removeAttribute('aria-invalid');
        form.querySelector('input[name="task"]').value=task;
        pendingForm=form;previousFocus=btn;
        title.textContent=btn.getAttribute('data-title')||'Confirm action';
        message.textContent=btn.getAttribute('data-message')||'Continue with this BSR update?';
        backdrop.classList.add('open');
        ok.focus();
    });
    cancel.addEventListener('click',closeModal);
    backdrop.addEventListener('click',function(e){if(e.target===backdrop)closeModal();});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&backdrop.classList.contains('open'))closeModal();});
    ok.addEventListener('click',function(){if(!pendingForm)return;var form=pendingForm;backdrop.classList.remove('open');pendingForm=null;form.submit();});
})();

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
