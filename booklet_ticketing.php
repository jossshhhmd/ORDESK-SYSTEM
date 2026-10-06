<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("BILLING", "Only Billing and branch accounts can open Booklet.");

$user_id = intval($_SESSION["user_id"] ?? 0);
$full_name = trim((string)($_SESSION["full_name"] ?? ""));
$email = trim((string)($_SESSION["email"] ?? ""));
$role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
$department = strtoupper(trim((string)($_SESSION["department"] ?? "")));
$branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper(trim((string)($_SESSION["branch"] ?? "")));
$isBillingUser = $role === "ADMIN" || (function_exists("ordesk_is_billing_team") ? ordesk_is_billing_team() : in_array($department, ["BILLING", "BILLING AND COLLECTION"], true));
$isBranchUser = $role === "RETAIL" && $branch !== "";

if (!$isBillingUser && !$isBranchUser) {
    ordesk_forbidden("Only Billing and branch accounts can open Booklet.");
}

require_csrf_for_post();

function bookletH($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function bookletFlash($type, $message) {
    $_SESSION["booklet_" . $type] = $message;
}

function bookletGetFlash($type) {
    $key = "booklet_" . $type;
    $value = $_SESSION[$key] ?? "";
    unset($_SESSION[$key]);
    return $value;
}

function bookletRedirect($query = "") {
    header("Location: booklet_ticketing.php" . $query);
    exit;
}

function bookletEnsureTables($conn) {
    $queries = [
        "CREATE TABLE IF NOT EXISTS booklet_invoice_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_booklet_invoice_type_name (name),
            KEY idx_booklet_invoice_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS booklet_used_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reference_no VARCHAR(80) NOT NULL UNIQUE,
            branch VARCHAR(50) NOT NULL,
            invoice_type_id INT NOT NULL,
            invoice_type VARCHAR(120) NOT NULL,
            booklet_number_range VARCHAR(61) NULL,
            start_series VARCHAR(30) NOT NULL,
            end_series VARCHAR(30) NOT NULL,
            start_num DECIMAL(30,0) NOT NULL,
            end_num DECIMAL(30,0) NOT NULL,
            series_count DECIMAL(31,0) NOT NULL,
            attachment_name VARCHAR(255) NOT NULL,
            attachment_path VARCHAR(500) NOT NULL,
            attachment_type VARCHAR(120) NULL,
            attachment_size INT NOT NULL DEFAULT 0,
            status VARCHAR(40) NOT NULL DEFAULT 'FOR_VERIFICATION',
            correction_reason TEXT NULL,
            created_by INT NOT NULL,
            created_by_email VARCHAR(150) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            verified_by INT NULL,
            verified_by_email VARCHAR(150) NULL,
            verified_at DATETIME NULL,
            KEY idx_booklet_used_branch (branch),
            KEY idx_booklet_used_status (status),
            KEY idx_booklet_used_invoice (invoice_type_id),
            KEY idx_booklet_used_range (start_num, end_num)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS booklet_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(80) NOT NULL UNIQUE,
            branch VARCHAR(50) NOT NULL,
            invoice_type_id INT NOT NULL,
            invoice_type VARCHAR(120) NOT NULL,
            requested_qty INT NOT NULL,
            released_qty INT NOT NULL DEFAULT 0,
            note TEXT NULL,
            release_note TEXT NULL,
            issue_note TEXT NULL,
            cancel_reason TEXT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'PENDING',
            created_by INT NOT NULL,
            created_by_email VARCHAR(150) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            KEY idx_booklet_request_branch (branch),
            KEY idx_booklet_request_status (status),
            KEY idx_booklet_request_invoice (invoice_type_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS booklet_request_ranges (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            booklet_no INT NOT NULL,
            start_series VARCHAR(30) NOT NULL,
            end_series VARCHAR(30) NOT NULL,
            start_num DECIMAL(30,0) NOT NULL,
            end_num DECIMAL(30,0) NOT NULL,
            series_count DECIMAL(31,0) NOT NULL,
            issued_by INT NOT NULL,
            issued_by_email VARCHAR(150) NULL,
            issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            received_by INT NULL,
            received_by_email VARCHAR(150) NULL,
            received_at DATETIME NULL,
            KEY idx_booklet_range_request (request_id),
            KEY idx_booklet_range_numbers (start_num, end_num)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS booklet_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(20) NOT NULL,
            entity_id INT NOT NULL,
            reference_no VARCHAR(80) NOT NULL,
            action VARCHAR(80) NOT NULL,
            details TEXT NULL,
            old_status VARCHAR(40) NULL,
            new_status VARCHAR(40) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            branch VARCHAR(50) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_booklet_history_entity (entity_type, entity_id),
            KEY idx_booklet_history_reference (reference_no),
            KEY idx_booklet_history_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
    foreach ($queries as $sql) {
        if (!mysqli_query($conn, $sql)) {
            throw new Exception("Unable to prepare the Booklet workspace.");
        }
    }
    $rangeColumn = mysqli_query($conn, "SHOW COLUMNS FROM booklet_used_submissions LIKE 'booklet_number_range'");
    if (!$rangeColumn) throw new Exception("Unable to check the used booklet number field.");
    if (mysqli_num_rows($rangeColumn) === 0 && !mysqli_query($conn, "ALTER TABLE booklet_used_submissions ADD COLUMN booklet_number_range VARCHAR(61) NULL AFTER invoice_type")) {
        throw new Exception("Unable to add the used booklet number field.");
    }
    $defaults = ["Sales Invoice", "Official Receipt", "Cash Invoice", "Collection Report"];
    foreach ($defaults as $name) {
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO booklet_invoice_types (name,created_by) VALUES (?,?)");
        mysqli_stmt_bind_param($stmt, "si", $name, $GLOBALS["user_id"]);
        mysqli_stmt_execute($stmt);
    }
    mysqli_query($conn, "UPDATE booklet_invoice_types SET is_active=0 WHERE name='Delivery Receipt'");
}

function bookletInvoiceTypes($conn) {
    $rows = [];
    $res = mysqli_query($conn, "SELECT id,name FROM booklet_invoice_types WHERE is_active=1 ORDER BY name");
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    return $rows;
}

function bookletInvoiceType($conn, $id) {
    $id = intval($id);
    $stmt = mysqli_prepare($conn, "SELECT id,name FROM booklet_invoice_types WHERE id=? AND is_active=1 LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bookletSeriesParts($value) {
    $value = trim((string)$value);
    if ($value === "" || !preg_match('/^\d{1,30}$/', $value)) {
        throw new Exception("Series numbers must contain digits only and be 1 to 30 digits long.");
    }
    $num = ltrim($value, "0");
    if ($num === "") $num = "0";
    return [$value, $num];
}

function bookletNumberRange($value) {
    $value = trim((string)$value);
    if (!preg_match('/^(\d{1,30})\s*[-–]\s*(\d{1,30})$/u', $value, $matches)) {
        throw new Exception("Enter the booklet number range as 00039-00049.");
    }
    if (strlen($matches[1]) !== strlen($matches[2]) || bookletCompareNums($matches[1], $matches[2]) > 0) {
        throw new Exception("Booklet numbers must have matching digits and the end must be at least the start.");
    }
    return $matches[1] . "-" . $matches[2];
}

function bookletCompareNums($a, $b) {
    $a = ltrim((string)$a, "0");
    $b = ltrim((string)$b, "0");
    if ($a === "") $a = "0";
    if ($b === "") $b = "0";
    if (strlen($a) !== strlen($b)) return strlen($a) <=> strlen($b);
    return strcmp($a, $b);
}

function bookletSeriesCount($conn, $startNum, $endNum) {
    $stmt = mysqli_prepare($conn, "SELECT CAST(? AS DECIMAL(30,0)) - CAST(? AS DECIMAL(30,0)) + 1 AS total");
    mysqli_stmt_bind_param($stmt, "ss", $endNum, $startNum);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return (string)($row["total"] ?? "0");
}

function bookletGenerateRef($prefix) {
    return $prefix . "-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
}

function bookletSaveAttachment($inputName, $required = true) {
    if (!isset($_FILES[$inputName]) || intval($_FILES[$inputName]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) throw new Exception("Attachment is required.");
        return null;
    }
    $info = ordesk_validate_uploaded_file(
        $_FILES[$inputName]["tmp_name"] ?? "",
        $_FILES[$inputName]["name"] ?? "",
        $_FILES[$inputName]["size"] ?? 0,
        $_FILES[$inputName]["error"] ?? UPLOAD_ERR_NO_FILE,
        "Booklet attachment",
        5 * 1024 * 1024
    );
    if (!$info) {
        if ($required) throw new Exception("Attachment is required.");
        return null;
    }
    if (!in_array($info["extension"], ["jpg", "jpeg", "png", "webp", "pdf"], true)) {
        throw new Exception("Booklet attachments must be PDF, JPG, PNG, or WEBP.");
    }
    $dir = __DIR__ . "/uploads/booklet_attachments";
    ordesk_ensure_upload_dir($dir);
    $name = "BOOKLET_" . date("YmdHis") . "_" . bin2hex(random_bytes(4)) . "." . $info["extension"];
    if (!move_uploaded_file($_FILES[$inputName]["tmp_name"], $dir . "/" . $name)) {
        throw new Exception("Unable to save the attachment.");
    }
    return [
        "name" => $info["original_name"],
        "path" => "uploads/booklet_attachments/" . $name,
        "type" => $info["mime"],
        "size" => intval($info["size"])
    ];
}

function bookletLog($conn, $type, $id, $ref, $action, $details, $oldStatus, $newStatus) {
    global $user_id, $email, $role, $branch;
    $stmt = mysqli_prepare($conn, "INSERT INTO booklet_history (entity_type,entity_id,reference_no,action,details,old_status,new_status,updated_by,updated_by_email,role,branch) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    mysqli_stmt_bind_param($stmt, "sisssssisss", $type, $id, $ref, $action, $details, $oldStatus, $newStatus, $user_id, $email, $role, $branch);
    mysqli_stmt_execute($stmt);
}

function bookletUsed($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM booklet_used_submissions WHERE id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bookletRequest($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM booklet_requests WHERE id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bookletRanges($conn, $requestId) {
    $rows = [];
    $stmt = mysqli_prepare($conn, "SELECT * FROM booklet_request_ranges WHERE request_id=? ORDER BY booklet_no,id");
    mysqli_stmt_bind_param($stmt, "i", $requestId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    return $rows;
}

function bookletHistory($conn, $type, $id) {
    $rows = [];
    $stmt = mysqli_prepare($conn, "SELECT * FROM booklet_history WHERE entity_type=? AND entity_id=? ORDER BY id DESC");
    mysqli_stmt_bind_param($stmt, "si", $type, $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    return $rows;
}

function bookletUsedOverlap($conn, $invoiceTypeId, $startNum, $endNum, $excludeId = 0) {
    $sql = "SELECT id,reference_no,start_series,end_series FROM booklet_used_submissions WHERE invoice_type_id=? AND status<>'CANCELLED' AND start_num<=CAST(? AS DECIMAL(30,0)) AND end_num>=CAST(? AS DECIMAL(30,0))";
    if ($excludeId > 0) $sql .= " AND id<>?";
    $sql .= " LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    if ($excludeId > 0) mysqli_stmt_bind_param($stmt, "issi", $invoiceTypeId, $endNum, $startNum, $excludeId);
    else mysqli_stmt_bind_param($stmt, "iss", $invoiceTypeId, $endNum, $startNum);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bookletReleaseOverlap($conn, $invoiceTypeId, $startNum, $endNum) {
    $stmt = mysqli_prepare($conn, "SELECT rr.id,r.request_no,rr.start_series,rr.end_series FROM booklet_request_ranges rr JOIN booklet_requests r ON r.id=rr.request_id WHERE r.invoice_type_id=? AND rr.start_num<=CAST(? AS DECIMAL(30,0)) AND rr.end_num>=CAST(? AS DECIMAL(30,0)) LIMIT 1");
    mysqli_stmt_bind_param($stmt, "iss", $invoiceTypeId, $endNum, $startNum);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_assoc($res) : null;
}

function bookletCount($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return intval($row["total"] ?? 0);
}

function bookletStatusLabel($status) {
    $map = [
        "FOR_VERIFICATION" => "For Verification",
        "RETURNED_FOR_CORRECTION" => "Returned for Correction",
        "VERIFIED" => "Verified",
        "PENDING" => "Pending",
        "PARTIALLY_RELEASED" => "Partially Released",
        "RELEASED" => "Released",
        "ISSUE_REPORTED" => "Issue Reported",
        "COMPLETED" => "Completed",
        "CANCELLED" => "Cancelled"
    ];
    return $map[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function bookletStatusClass($status) {
    if (in_array($status, ["VERIFIED", "COMPLETED"], true)) return "good";
    if (in_array($status, ["RETURNED_FOR_CORRECTION", "ISSUE_REPORTED", "CANCELLED"], true)) return "bad";
    if (in_array($status, ["PENDING", "FOR_VERIFICATION", "PARTIALLY_RELEASED"], true)) return "warn";
    if ($status === "RELEASED") return "blue";
    return "muted";
}

bookletEnsureTables($conn);
$invoiceTypes = bookletInvoiceTypes($conn);

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $action = trim((string)($_POST["action"] ?? ""));
    try {
        if ($action === "submit_used") {
            if (!$isBranchUser) throw new Exception("Branch access is required.");
            $type = bookletInvoiceType($conn, intval($_POST["invoice_type_id"] ?? 0));
            if (!$type) throw new Exception("Select a valid invoice type.");
            $bookletNumberRange = bookletNumberRange($_POST["booklet_number_range"] ?? "");
            [$startDisplay, $startNum] = bookletSeriesParts($_POST["start_series"] ?? "");
            [$endDisplay, $endNum] = bookletSeriesParts($_POST["end_series"] ?? "");
            if (bookletCompareNums($endNum, $startNum) < 0) throw new Exception("End Series cannot be lower than Start Series.");
            $overlap = bookletUsedOverlap($conn, intval($type["id"]), $startNum, $endNum);
            if ($overlap) throw new Exception("This series overlaps " . $overlap["reference_no"] . " (" . $overlap["start_series"] . "–" . $overlap["end_series"] . ").");
            $count = bookletSeriesCount($conn, $startNum, $endNum);
            if ($count !== "50") throw new Exception("Used booklet series must contain exactly 50 numbers.");
            $file = bookletSaveAttachment("attachment", true);
            $ref = bookletGenerateRef("USED");
            $status = "FOR_VERIFICATION";
            $stmt = mysqli_prepare($conn, "INSERT INTO booklet_used_submissions (reference_no,branch,invoice_type_id,invoice_type,start_series,end_series,start_num,end_num,series_count,attachment_name,attachment_path,attachment_type,attachment_size,status,created_by,created_by_email,updated_by,updated_by_email,booklet_number_range) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, "ssisssssssssisisiss", $ref, $branch, $type["id"], $type["name"], $startDisplay, $endDisplay, $startNum, $endNum, $count, $file["name"], $file["path"], $file["type"], $file["size"], $status, $user_id, $email, $user_id, $email, $bookletNumberRange);
            if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to submit the used booklet.");
            $id = mysqli_insert_id($conn);
            bookletLog($conn, "USED", $id, $ref, "SUBMITTED", "Used booklet submitted for Billing verification.", "", $status);
            bookletFlash("success", "Used booklet submitted to Billing.");
            bookletRedirect("?page=used_detail&view=used&id=" . $id);
        }

        if ($action === "resubmit_used") {
            if (!$isBranchUser) throw new Exception("Branch access is required.");
            $id = intval($_POST["id"] ?? 0);
            $row = bookletUsed($conn, $id);
            if (!$row || strtoupper($row["branch"]) !== $branch) throw new Exception("Used booklet record not found.");
            if ($row["status"] !== "RETURNED_FOR_CORRECTION") throw new Exception("Only returned submissions can be corrected.");
            $type = bookletInvoiceType($conn, intval($_POST["invoice_type_id"] ?? 0));
            if (!$type) throw new Exception("Select a valid invoice type.");
            $bookletNumberRange = bookletNumberRange($_POST["booklet_number_range"] ?? "");
            [$startDisplay, $startNum] = bookletSeriesParts($_POST["start_series"] ?? "");
            [$endDisplay, $endNum] = bookletSeriesParts($_POST["end_series"] ?? "");
            if (bookletCompareNums($endNum, $startNum) < 0) throw new Exception("End Series cannot be lower than Start Series.");
            $overlap = bookletUsedOverlap($conn, intval($type["id"]), $startNum, $endNum, $id);
            if ($overlap) throw new Exception("This series overlaps " . $overlap["reference_no"] . " (" . $overlap["start_series"] . "–" . $overlap["end_series"] . ").");
            $count = bookletSeriesCount($conn, $startNum, $endNum);
            if ($count !== "50") throw new Exception("Used booklet series must contain exactly 50 numbers.");
            $file = bookletSaveAttachment("attachment", false);
            $newStatus = "FOR_VERIFICATION";
            if ($file) {
                $stmt = mysqli_prepare($conn, "UPDATE booklet_used_submissions SET invoice_type_id=?,invoice_type=?,start_series=?,end_series=?,start_num=?,end_num=?,series_count=?,attachment_name=?,attachment_path=?,attachment_type=?,attachment_size=?,status=?,correction_reason=NULL,updated_by=?,updated_by_email=?,booklet_number_range=? WHERE id=?");
                mysqli_stmt_bind_param($stmt, "isssssssssisissi", $type["id"], $type["name"], $startDisplay, $endDisplay, $startNum, $endNum, $count, $file["name"], $file["path"], $file["type"], $file["size"], $newStatus, $user_id, $email, $bookletNumberRange, $id);
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE booklet_used_submissions SET invoice_type_id=?,invoice_type=?,start_series=?,end_series=?,start_num=?,end_num=?,series_count=?,status=?,correction_reason=NULL,updated_by=?,updated_by_email=?,booklet_number_range=? WHERE id=?");
                mysqli_stmt_bind_param($stmt, "isssssssissi", $type["id"], $type["name"], $startDisplay, $endDisplay, $startNum, $endNum, $count, $newStatus, $user_id, $email, $bookletNumberRange, $id);
            }
            if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to resubmit the booklet.");
            bookletLog($conn, "USED", $id, $row["reference_no"], "RESUBMITTED", "Branch corrected and resubmitted the used booklet.", $row["status"], $newStatus);
            bookletFlash("success", "Correction sent back to Billing.");
            bookletRedirect("?page=used_detail&view=used&id=" . $id);
        }

        if ($action === "verify_used") {
            if (!$isBillingUser) throw new Exception("Billing access is required.");
            $id = intval($_POST["id"] ?? 0);
            $row = bookletUsed($conn, $id);
            if (!$row || $row["status"] !== "FOR_VERIFICATION") throw new Exception("This submission is not available for verification.");
            $newStatus = "VERIFIED";
            $stmt = mysqli_prepare($conn, "UPDATE booklet_used_submissions SET status=?,correction_reason=NULL,verified_by=?,verified_by_email=?,verified_at=NOW(),updated_by=?,updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "sisisi", $newStatus, $user_id, $email, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "USED", $id, $row["reference_no"], "VERIFIED", "Billing verified the used booklet.", $row["status"], $newStatus);
            bookletFlash("success", "Used booklet verified.");
            bookletRedirect("?page=queue&tab=used&view=used&id=" . $id);
        }

        if ($action === "return_used") {
            if (!$isBillingUser) throw new Exception("Billing access is required.");
            $id = intval($_POST["id"] ?? 0);
            $reason = trim((string)($_POST["reason"] ?? ""));
            if ($reason === "") throw new Exception("Correction reason is required.");
            $row = bookletUsed($conn, $id);
            if (!$row || $row["status"] !== "FOR_VERIFICATION") throw new Exception("This submission is not available for return.");
            $newStatus = "RETURNED_FOR_CORRECTION";
            $stmt = mysqli_prepare($conn, "UPDATE booklet_used_submissions SET status=?,correction_reason=?,updated_by=?,updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "ssisi", $newStatus, $reason, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "USED", $id, $row["reference_no"], "RETURNED", $reason, $row["status"], $newStatus);
            bookletFlash("success", "Submission returned to the branch for correction.");
            bookletRedirect("?page=queue&tab=used&view=used&id=" . $id);
        }

        if ($action === "request_booklet") {
            if (!$isBranchUser) throw new Exception("Branch access is required.");
            $type = bookletInvoiceType($conn, intval($_POST["invoice_type_id"] ?? 0));
            if (!$type) throw new Exception("Select a valid invoice type.");
            $qty = intval($_POST["requested_qty"] ?? 0);
            if ($qty < 1 || $qty > 100) throw new Exception("Quantity must be from 1 to 100 booklets.");
            $note = trim((string)($_POST["note"] ?? ""));
            $ref = bookletGenerateRef("REQ");
            $status = "PENDING";
            $stmt = mysqli_prepare($conn, "INSERT INTO booklet_requests (request_no,branch,invoice_type_id,invoice_type,requested_qty,note,status,created_by,created_by_email,updated_by,updated_by_email) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, "ssisissisis", $ref, $branch, $type["id"], $type["name"], $qty, $note, $status, $user_id, $email, $user_id, $email);
            if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to send the booklet request.");
            $id = mysqli_insert_id($conn);
            bookletLog($conn, "REQUEST", $id, $ref, "REQUESTED", "Branch requested " . $qty . " booklet(s).", "", $status);
            bookletFlash("success", "Booklet request sent to Billing.");
            bookletRedirect("?page=request_detail&view=request&id=" . $id);
        }

        if ($action === "release_request") {
            if (!$isBillingUser) throw new Exception("Billing access is required.");
            $id = intval($_POST["id"] ?? 0);
            $row = bookletRequest($conn, $id);
            if (!$row || in_array($row["status"], ["COMPLETED", "CANCELLED", "ISSUE_REPORTED"], true)) throw new Exception("This request cannot be released right now.");
            $remaining = max(0, intval($row["requested_qty"]) - intval($row["released_qty"]));
            $qty = intval($_POST["release_qty"] ?? 0);
            if ($qty < 1 || $qty > $remaining) throw new Exception("Release quantity must be between 1 and " . $remaining . ".");
            $starts = $_POST["range_start"] ?? [];
            $ends = $_POST["range_end"] ?? [];
            if (!is_array($starts) || !is_array($ends) || count($starts) < $qty || count($ends) < $qty) throw new Exception("Complete every booklet series range.");
            $validated = [];
            for ($i = 0; $i < $qty; $i++) {
                [$sd, $sn] = bookletSeriesParts($starts[$i] ?? "");
                [$ed, $en] = bookletSeriesParts($ends[$i] ?? "");
                if (bookletCompareNums($en, $sn) < 0) throw new Exception("End Series cannot be lower than Start Series on Booklet " . ($i + 1) . ".");
                $overlap = bookletReleaseOverlap($conn, intval($row["invoice_type_id"]), $sn, $en);
                if ($overlap) throw new Exception("Booklet " . ($i + 1) . " overlaps " . $overlap["request_no"] . " (" . $overlap["start_series"] . "–" . $overlap["end_series"] . ").");
                foreach ($validated as $existing) {
                    if (bookletCompareNums($sn, $existing["end_num"]) <= 0 && bookletCompareNums($en, $existing["start_num"]) >= 0) throw new Exception("Booklet " . ($i + 1) . " overlaps another range in this release.");
                }
                $validated[] = ["start" => $sd, "end" => $ed, "start_num" => $sn, "end_num" => $en, "count" => bookletSeriesCount($conn, $sn, $en)];
            }
            mysqli_begin_transaction($conn);
            try {
                $currentCount = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_request_ranges WHERE request_id=?", "i", $id);
                foreach ($validated as $index => $range) {
                    $bookletNo = $currentCount + $index + 1;
                    $stmt = mysqli_prepare($conn, "INSERT INTO booklet_request_ranges (request_id,booklet_no,start_series,end_series,start_num,end_num,series_count,issued_by,issued_by_email) VALUES (?,?,?,?,?,?,?,?,?)");
                    mysqli_stmt_bind_param($stmt, "iisssssis", $id, $bookletNo, $range["start"], $range["end"], $range["start_num"], $range["end_num"], $range["count"], $user_id, $email);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to save the booklet series.");
                }
                $newReleased = intval($row["released_qty"]) + $qty;
                $newStatus = $newReleased >= intval($row["requested_qty"]) ? "RELEASED" : "PARTIALLY_RELEASED";
                $releaseNote = trim((string)($_POST["release_note"] ?? ""));
                $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET released_qty=?,status=?,release_note=?,issue_note=NULL,updated_by=?,updated_by_email=? WHERE id=?");
                mysqli_stmt_bind_param($stmt, "issisi", $newReleased, $newStatus, $releaseNote, $user_id, $email, $id);
                if (!mysqli_stmt_execute($stmt)) throw new Exception("Unable to update the request.");
                bookletLog($conn, "REQUEST", $id, $row["request_no"], "RELEASED", "Billing released " . $qty . " booklet(s).", $row["status"], $newStatus);
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                throw $e;
            }
            bookletFlash("success", "Booklet series released to the branch.");
            bookletRedirect("?page=queue&tab=requests&view=request&id=" . $id);
        }

        if ($action === "confirm_received") {
            if (!$isBranchUser) throw new Exception("Branch access is required.");
            $id = intval($_POST["id"] ?? 0);
            $row = bookletRequest($conn, $id);
            if (!$row || strtoupper($row["branch"]) !== $branch) throw new Exception("Request not found.");
            if (!in_array($row["status"], ["PARTIALLY_RELEASED", "RELEASED"], true)) throw new Exception("There is no released booklet waiting for confirmation.");
            $stmt = mysqli_prepare($conn, "UPDATE booklet_request_ranges SET received_by=?,received_by_email=?,received_at=NOW() WHERE request_id=? AND received_at IS NULL");
            mysqli_stmt_bind_param($stmt, "isi", $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            $unreceived = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_request_ranges WHERE request_id=? AND received_at IS NULL", "i", $id);
            $newStatus = intval($row["released_qty"]) >= intval($row["requested_qty"]) && $unreceived === 0 ? "COMPLETED" : "PARTIALLY_RELEASED";
            if ($newStatus === "COMPLETED") {
                $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET status=?,completed_at=NOW(),updated_by=?,updated_by_email=? WHERE id=?");
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET status=?,updated_by=?,updated_by_email=? WHERE id=?");
            }
            mysqli_stmt_bind_param($stmt, "sisi", $newStatus, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "REQUEST", $id, $row["request_no"], "RECEIVED", "Branch confirmed the released booklet series received.", $row["status"], $newStatus);
            bookletFlash("success", $newStatus === "COMPLETED" ? "Booklet request completed." : "Released booklets confirmed received. Remaining quantity stays open.");
            bookletRedirect("?page=request_detail&view=request&id=" . $id);
        }

        if ($action === "report_issue") {
            if (!$isBranchUser) throw new Exception("Branch access is required.");
            $id = intval($_POST["id"] ?? 0);
            $reason = trim((string)($_POST["reason"] ?? ""));
            if ($reason === "") throw new Exception("Issue details are required.");
            $row = bookletRequest($conn, $id);
            if (!$row || strtoupper($row["branch"]) !== $branch) throw new Exception("Request not found.");
            if (!in_array($row["status"], ["PARTIALLY_RELEASED", "RELEASED"], true)) throw new Exception("This request is not waiting for branch confirmation.");
            $newStatus = "ISSUE_REPORTED";
            $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET status=?,issue_note=?,updated_by=?,updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "ssisi", $newStatus, $reason, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "REQUEST", $id, $row["request_no"], "ISSUE_REPORTED", $reason, $row["status"], $newStatus);
            bookletFlash("success", "Issue sent to Billing.");
            bookletRedirect("?page=request_detail&view=request&id=" . $id);
        }

        if ($action === "resolve_issue") {
            if (!$isBillingUser) throw new Exception("Billing access is required.");
            $id = intval($_POST["id"] ?? 0);
            $row = bookletRequest($conn, $id);
            if (!$row || $row["status"] !== "ISSUE_REPORTED") throw new Exception("No open issue was found.");
            $newStatus = intval($row["released_qty"]) >= intval($row["requested_qty"]) ? "RELEASED" : "PARTIALLY_RELEASED";
            $note = trim((string)($_POST["note"] ?? ""));
            $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET status=?,release_note=?,issue_note=NULL,updated_by=?,updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "ssisi", $newStatus, $note, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "REQUEST", $id, $row["request_no"], "ISSUE_RESOLVED", $note !== "" ? $note : "Billing resolved the reported issue.", $row["status"], $newStatus);
            bookletFlash("success", "Issue resolved. Branch can review the release again.");
            bookletRedirect("?page=queue&tab=requests&view=request&id=" . $id);
        }

        if ($action === "cancel_request") {
            $id = intval($_POST["id"] ?? 0);
            $reason = trim((string)($_POST["reason"] ?? ""));
            if ($reason === "") throw new Exception("Cancellation reason is required.");
            $row = bookletRequest($conn, $id);
            if (!$row) throw new Exception("Request not found.");
            if (!$isBillingUser && (!$isBranchUser || strtoupper($row["branch"]) !== $branch)) throw new Exception("You cannot cancel this request.");
            if (intval($row["released_qty"]) > 0 || in_array($row["status"], ["COMPLETED", "CANCELLED"], true)) throw new Exception("A request can only be cancelled before any booklet is released.");
            $newStatus = "CANCELLED";
            $stmt = mysqli_prepare($conn, "UPDATE booklet_requests SET status=?,cancel_reason=?,updated_by=?,updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "ssisi", $newStatus, $reason, $user_id, $email, $id);
            mysqli_stmt_execute($stmt);
            bookletLog($conn, "REQUEST", $id, $row["request_no"], "CANCELLED", $reason, $row["status"], $newStatus);
            bookletFlash("success", "Booklet request cancelled with history preserved.");
            bookletRedirect($isBillingUser ? "?page=queue&tab=requests&view=request&id=" . $id : "?page=request_detail&view=request&id=" . $id);
        }

        if ($action === "add_invoice_type") {
            if (!$isBillingUser) throw new Exception("Billing access is required.");
            $name = preg_replace('/\s+/', ' ', trim((string)($_POST["name"] ?? "")));
            if ($name === "" || strlen($name) > 120) throw new Exception("Enter a valid invoice type name.");
            $stmt = mysqli_prepare($conn, "INSERT INTO booklet_invoice_types (name,created_by) VALUES (?,?)");
            mysqli_stmt_bind_param($stmt, "si", $name, $user_id);
            if (!mysqli_stmt_execute($stmt)) throw new Exception("That invoice type already exists.");
            bookletFlash("success", "Invoice type added.");
            bookletRedirect("?page=queue&tab=used");
        }
    } catch (Throwable $e) {
        bookletFlash("error", $e->getMessage());
        $return = trim((string)($_POST["return_to"] ?? ""));
        bookletRedirect($return !== "" && str_starts_with($return, "?") ? $return : "");
    }
}

$legacyMode = strtolower(trim((string)($_GET["mode"] ?? "")));
$view = trim((string)($_GET["view"] ?? ""));
$viewId = intval($_GET["id"] ?? 0);
$page = strtolower(trim((string)($_GET["page"] ?? "")));
$tab = strtolower(trim((string)($_GET["tab"] ?? "")));

if ($isBillingUser) {
    if ($page === "") $page = "queue";
    if ($legacyMode === "requests" && $tab === "") $tab = "requests";
    if ($legacyMode === "used" && $tab === "") $tab = "used";
    if ($view === "request") $tab = "requests";
    if ($view === "used") $tab = "used";
    if (!in_array($tab, ["used", "requests"], true)) $tab = "used";
    if (!in_array($page, ["queue", "history"], true)) $page = "queue";
} else {
    if ($view === "used" && $viewId > 0) $page = "used_detail";
    elseif ($view === "request" && $viewId > 0) $page = "request_detail";
    elseif ($page === "" && $legacyMode === "requests") $page = "request";
    elseif ($page === "") $page = "home";
    if (!in_array($page, ["home", "submit", "request", "used_detail", "request_detail", "history"], true)) $page = "home";
}

$mode = $isBillingUser ? $tab : (($page === "request" || $page === "request_detail") ? "requests" : "used");
$success = bookletGetFlash("success");
$error = bookletGetFlash("error");
$q = trim((string)($_GET["q"] ?? ""));
$statusFilter = strtoupper(trim((string)($_GET["status"] ?? "")));
$invoiceFilter = intval($_GET["invoice"] ?? 0);
$recordTypeFilter = strtoupper(trim((string)($_GET["record_type"] ?? "")));

$selectedUsed = null;
$selectedRequest = null;
$selectedRanges = [];
$selectedHistory = [];
if ($view === "used" && $viewId > 0) {
    $selectedUsed = bookletUsed($conn, $viewId);
    if ($selectedUsed && !$isBillingUser && strtoupper($selectedUsed["branch"]) !== $branch) $selectedUsed = null;
    if ($selectedUsed) $selectedHistory = bookletHistory($conn, "USED", $viewId);
}
if ($view === "request" && $viewId > 0) {
    $selectedRequest = bookletRequest($conn, $viewId);
    if ($selectedRequest && !$isBillingUser && strtoupper($selectedRequest["branch"]) !== $branch) $selectedRequest = null;
    if ($selectedRequest) {
        $selectedRanges = bookletRanges($conn, $viewId);
        $selectedHistory = bookletHistory($conn, "REQUEST", $viewId);
    }
}

$allUsedRows = [];
$sql = $isBillingUser ? "SELECT * FROM booklet_used_submissions ORDER BY updated_at DESC,id DESC" : "SELECT * FROM booklet_used_submissions WHERE branch='" . mysqli_real_escape_string($conn, $branch) . "' ORDER BY updated_at DESC,id DESC";
$res = mysqli_query($conn, $sql);
while ($res && ($row = mysqli_fetch_assoc($res))) $allUsedRows[] = $row;

$allRequestRows = [];
$sql = $isBillingUser ? "SELECT * FROM booklet_requests ORDER BY updated_at DESC,id DESC" : "SELECT * FROM booklet_requests WHERE branch='" . mysqli_real_escape_string($conn, $branch) . "' ORDER BY updated_at DESC,id DESC";
$res = mysqli_query($conn, $sql);
while ($res && ($row = mysqli_fetch_assoc($res))) $allRequestRows[] = $row;

$usedRows = [];
foreach ($allUsedRows as $row) {
    $hay = strtolower($row["reference_no"] . " " . $row["branch"] . " " . $row["invoice_type"] . " " . ($row["booklet_number_range"] ?? "") . " " . $row["start_series"] . " " . $row["end_series"]);
    if ($q !== "" && strpos($hay, strtolower($q)) === false) continue;
    if ($statusFilter !== "" && $row["status"] !== $statusFilter) continue;
    if ($invoiceFilter > 0 && intval($row["invoice_type_id"]) !== $invoiceFilter) continue;
    $usedRows[] = $row;
}

$requestRows = [];
foreach ($allRequestRows as $row) {
    $hay = strtolower($row["request_no"] . " " . $row["branch"] . " " . $row["invoice_type"]);
    if ($q !== "" && strpos($hay, strtolower($q)) === false) continue;
    if ($statusFilter !== "" && $row["status"] !== $statusFilter) continue;
    if ($invoiceFilter > 0 && intval($row["invoice_type_id"]) !== $invoiceFilter) continue;
    $requestRows[] = $row;
}

if ($isBillingUser) {
    $statVerify = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_used_submissions WHERE status='FOR_VERIFICATION'");
    $statRequests = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_requests WHERE status IN ('PENDING','PARTIALLY_RELEASED','ISSUE_REPORTED')");
    $statReleased = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_request_ranges WHERE DATE(issued_at)=CURDATE()");
} else {
    $statVerify = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_used_submissions WHERE branch=? AND status='RETURNED_FOR_CORRECTION'", "s", $branch);
    $statRequests = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_requests WHERE branch=? AND status IN ('PARTIALLY_RELEASED','RELEASED') AND EXISTS (SELECT 1 FROM booklet_request_ranges rr WHERE rr.request_id=booklet_requests.id AND rr.received_at IS NULL)", "s", $branch);
    $statReleased = bookletCount($conn, "SELECT COUNT(*) total FROM booklet_requests WHERE branch=? AND status='COMPLETED'", "s", $branch);
}

$recentActivity = [];
if ($isBranchUser) {
    foreach (array_slice($allUsedRows, 0, 5) as $row) {
        $recentActivity[] = [
            "type" => "Used Booklet",
            "reference" => $row["reference_no"],
            "summary" => $row["invoice_type"] . " · " . $row["start_series"] . "–" . $row["end_series"],
            "status" => $row["status"],
            "updated_at" => $row["updated_at"],
            "url" => "booklet_ticketing.php?page=used_detail&view=used&id=" . intval($row["id"])
        ];
    }
    foreach (array_slice($allRequestRows, 0, 5) as $row) {
        $recentActivity[] = [
            "type" => "Booklet Request",
            "reference" => $row["request_no"],
            "summary" => $row["invoice_type"] . " · " . intval($row["requested_qty"]) . " booklet(s)",
            "status" => $row["status"],
            "updated_at" => $row["updated_at"],
            "url" => "booklet_ticketing.php?page=request_detail&view=request&id=" . intval($row["id"])
        ];
    }
    usort($recentActivity, function ($a, $b) {
        return strtotime($b["updated_at"]) <=> strtotime($a["updated_at"]);
    });
    $recentActivity = array_slice($recentActivity, 0, 6);
}

$firstReturnedUsed = null;
foreach ($allUsedRows as $row) {
    if ($row["status"] === "RETURNED_FOR_CORRECTION") { $firstReturnedUsed = $row; break; }
}
$firstReadyRequest = null;
foreach ($allRequestRows as $row) {
    if (in_array($row["status"], ["PARTIALLY_RELEASED", "RELEASED"], true)) { $firstReadyRequest = $row; break; }
}

$historyRows = [];
foreach ($allUsedRows as $row) {
    $hay = strtolower($row["reference_no"] . " " . $row["branch"] . " " . $row["invoice_type"] . " " . ($row["booklet_number_range"] ?? "") . " " . $row["start_series"] . " " . $row["end_series"]);
    if ($q !== "" && strpos($hay, strtolower($q)) === false) continue;
    if ($statusFilter !== "" && $row["status"] !== $statusFilter) continue;
    if ($invoiceFilter > 0 && intval($row["invoice_type_id"]) !== $invoiceFilter) continue;
    if ($recordTypeFilter !== "" && $recordTypeFilter !== "USED") continue;
    $historyRows[] = [
        "type_code" => "USED",
        "type_label" => "Used Booklet",
        "reference" => $row["reference_no"],
        "details" => $row["invoice_type"] . "
Booklet: " . ($row["booklet_number_range"] ?: "Not recorded") . "
" . $row["start_series"] . " - " . $row["end_series"] . " (" . $row["series_count"] . " series)",
        "date_sent" => $row["created_at"],
        "status" => $row["status"],
        "url" => "booklet_ticketing.php?page=used_detail&view=used&id=" . intval($row["id"])
    ];
}
foreach ($allRequestRows as $row) {
    $hay = strtolower($row["request_no"] . " " . $row["branch"] . " " . $row["invoice_type"] . " " . intval($row["requested_qty"]));
    if ($q !== "" && strpos($hay, strtolower($q)) === false) continue;
    if ($statusFilter !== "" && $row["status"] !== $statusFilter) continue;
    if ($invoiceFilter > 0 && intval($row["invoice_type_id"]) !== $invoiceFilter) continue;
    if ($recordTypeFilter !== "" && $recordTypeFilter !== "REQUEST") continue;
    $historyRows[] = [
        "type_code" => "REQUEST",
        "type_label" => "Request Booklet",
        "reference" => $row["request_no"],
        "details" => $row["invoice_type"] . "
Qty: " . intval($row["requested_qty"]),
        "date_sent" => $row["created_at"],
        "status" => $row["status"],
        "url" => "booklet_ticketing.php?page=request_detail&view=request&id=" . intval($row["id"])
    ];
}
usort($historyRows, function ($a, $b) {
    return strtotime($b["date_sent"]) <=> strtotime($a["date_sent"]);
});

$historyTotals = [
    "total" => count($allUsedRows) + count($allRequestRows),
    "used" => count($allUsedRows),
    "request" => count($allRequestRows),
    "completed" => 0
];
foreach ($allUsedRows as $row) {
    if ($row["status"] === "VERIFIED") $historyTotals["completed"]++;
}
foreach ($allRequestRows as $row) {
    if (in_array($row["status"], ["COMPLETED", "RELEASED"], true)) $historyTotals["completed"]++;
}

function bookletPageTitle($isBillingUser, $page) {
    if ($page === "history") {
        return $isBillingUser
            ? ["Booklet History", "Review all used booklet submissions and booklet requests."]
            : ["Booklet History", "View all booklet submissions and requests from your branch."];
    }
    if ($isBillingUser) return ["Booklet Work Queue", "Review used booklets and process booklet requests from branches."];
    if ($page === "submit") return ["Submit Used Booklet", "Send used booklet details and the required attachment to Billing."];
    if ($page === "request") return ["Request Booklet", "Send a simple booklet request to Billing and track recent requests."];
    if ($page === "used_detail") return ["Used Booklet Details", "Review the submission, status, and activity history."];
    if ($page === "request_detail") return ["Booklet Request Details", "Review released series, status, and request history."];
    return ["Booklet", "Manage used booklet submissions and requests from one clean workspace."];
}

[$pageTitle, $pageSubtitle] = bookletPageTitle($isBillingUser, $page);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo bookletH($pageTitle); ?> | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<style>
*{box-sizing:border-box;font-family:Arial,sans-serif!important}body{margin:0;background:#f4f7fb;color:#17233c}.main{margin-left:260px;padding:24px 28px 56px;min-height:100vh}.page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}.page-head h1{margin:0;color:#153f86;font-size:30px;line-height:1.1}.page-head p{margin:7px 0 0;color:#667085;font-size:12px;font-weight:600}.role-badge{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;background:#edf4ff;color:#174f9e;border:1px solid #dbe8fb;font-size:10px;font-weight:900}.crumbs{display:flex;align-items:center;gap:7px;margin-top:8px;color:#7a879b;font-size:10px;font-weight:800}.crumbs a{color:#1768d7;text-decoration:none}.panel{background:#fff;border:1px solid #dfe7f4;border-radius:17px;box-shadow:0 8px 24px rgba(18,48,92,.04)}.panel-pad{padding:19px}.panel h2,.panel h3{margin:0;color:#173f83}.panel h2{font-size:18px}.panel h3{font-size:14px}.sub{margin:6px 0 0;color:#667085;font-size:10px;font-weight:600;line-height:1.55}.message,.error{padding:12px 14px;border-radius:12px;margin-bottom:15px;font-size:11px;font-weight:800}.message{background:#ecfdf3;border:1px solid #b7ebca;color:#16723a}.error{background:#fff1f2;border:1px solid #fecdd3;color:#b42318}.home-hero{background:linear-gradient(135deg,#0f55b8,#1474ea);border-radius:20px;padding:23px 25px;color:#fff;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:22px;box-shadow:0 14px 30px rgba(23,87,184,.15)}.home-hero h2{margin:0;font-size:20px}.home-hero p{margin:7px 0 0;font-size:11px;font-weight:600;opacity:.9}.hero-icon{width:54px;height:54px;border-radius:15px;background:rgba(255,255,255,.14);display:flex;align-items:center;justify-content:center;font-size:26px}.action-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px}.action-card{display:flex;align-items:center;gap:15px;padding:18px;text-decoration:none;color:inherit;transition:.16s ease}.action-card:hover{transform:translateY(-1px);border-color:#bdd2ef;box-shadow:0 10px 24px rgba(23,104,215,.08)}.action-icon{width:50px;height:50px;border-radius:14px;background:#1768d7;color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:900;flex:0 0 auto}.action-copy{min-width:0;flex:1}.action-copy strong{display:block;color:#173f83;font-size:15px}.action-copy span{display:block;margin-top:5px;color:#667085;font-size:10px;line-height:1.45;font-weight:600}.arrow{color:#1768d7;font-size:20px;font-weight:900}.home-lower{display:grid;grid-template-columns:minmax(300px,.8fr) minmax(0,1.2fr);gap:14px}.section-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}.section-head a{color:#1768d7;text-decoration:none;font-size:10px;font-weight:900}.attention-list{display:grid;gap:9px}.attention-link{display:block;text-decoration:none;padding:12px;border:1px solid #ffe0a8;background:#fff7e8;border-radius:12px}.attention-link.bad{border-color:#fecdd3;background:#fff1f2}.attention-link strong{display:block;color:#7a4e00;font-size:11px}.attention-link.bad strong{color:#b42335}.attention-link span{display:block;margin-top:4px;color:#667085;font-size:10px;line-height:1.4}.empty{padding:22px;text-align:center;color:#7b879d;font-size:11px;font-weight:700}.activity-list{display:grid;gap:0}.activity-row{display:grid;grid-template-columns:92px minmax(0,1fr) auto 18px;gap:10px;align-items:center;padding:10px 3px;border-top:1px solid #edf1f7;text-decoration:none;color:inherit}.activity-row:first-child{border-top:0}.activity-type{font-size:9px;color:#667085;font-weight:900;text-transform:uppercase}.activity-main strong{display:block;color:#244a95;font-size:10px}.activity-main span{display:block;margin-top:3px;color:#667085;font-size:9px}.pill{display:inline-flex;padding:5px 8px;border-radius:999px;font-size:8px;font-weight:900;border:1px solid transparent;white-space:nowrap}.pill.good{background:#e8f8ee;color:#16803d;border-color:#c3ebd1}.pill.bad{background:#fff0f1;color:#b42335;border-color:#ffcfd4}.pill.warn{background:#fff4df;color:#9a5b00;border-color:#ffdda0}.pill.blue{background:#eaf2ff;color:#1f5fbd;border-color:#cfdef8}.pill.muted{background:#eef1f5;color:#667085;border-color:#e1e5eb}.form-layout{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:16px;align-items:start}.request-layout{display:grid;grid-template-columns:minmax(320px,.8fr) minmax(0,1.2fr);gap:16px;align-items:start}.field{margin-top:13px}.field label{display:block;margin-bottom:6px;color:#344054;font-size:10px;font-weight:900}.field input,.field select,.field textarea,.filters input,.filters select{width:100%;border:1px solid #d7e0ee;border-radius:10px;padding:10px 11px;background:#fff;color:#17233c;font-size:11px;outline:none}.field textarea{min-height:84px;resize:vertical}.field input:focus,.field select:focus,.field textarea:focus,.filters input:focus,.filters select:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}.form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.series-count{margin-top:12px;padding:12px 14px;border-radius:12px;background:#edf4ff;color:#244a95;display:flex;justify-content:space-between;align-items:center;font-size:10px;font-weight:800;border:1px solid transparent}.series-count strong{font-size:19px}.series-count.series-valid{background:#ecfdf3;color:#16723a;border-color:#b7ebca}.series-count.series-invalid{background:#fff1f2;color:#b42318;border-color:#fecdd3}.btn:disabled{opacity:.5;cursor:not-allowed}.upload{margin-top:13px;padding:17px;border:1px dashed #9cb8df;border-radius:13px;background:#fbfdff;text-align:center}.upload input{margin-top:11px;width:100%}.upload small{display:block;margin-top:6px;color:#7a879b;font-size:9px}.file-preview{margin-top:8px;color:#244a95;font-size:10px;font-weight:800}.file-thumb{display:none;max-width:180px;max-height:120px;margin:10px auto 0;border:1px solid #dfe7f4;border-radius:10px;object-fit:cover}.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;border:1px solid transparent;border-radius:10px;padding:9px 14px;text-decoration:none;cursor:pointer;font-weight:900;font-size:11px}.btn-primary{background:#1768d7;color:#fff}.btn-soft{background:#edf4ff;color:#244a95;border-color:#d7e5fb}.btn-good{background:#16803d;color:#fff}.btn-danger{background:#fff1f2;color:#b42335;border-color:#fecdd3}.btn-full{width:100%}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:15px}.guide-list{display:grid;gap:12px;margin:14px 0 0;padding:0;list-style:none;counter-reset:g}.guide-list li{position:relative;padding-left:28px;color:#526581;font-size:10px;line-height:1.5;font-weight:600}.guide-list li:before{counter-increment:g;content:counter(g);position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:#edf4ff;color:#1768d7;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:900}.recent-table,.data-table{width:100%;border-collapse:collapse}.recent-table th,.data-table th{background:#edf4ff;color:#31538a;font-size:9px;text-transform:uppercase;letter-spacing:.2px;text-align:left;padding:10px}.recent-table td,.data-table td{padding:11px 10px;border-top:1px solid #edf1f7;font-size:10px;vertical-align:middle}.table-wrap{overflow:auto;border:1px solid #e1e8f3;border-radius:13px}.recent-table{min-width:560px}.data-table{min-width:760px}.link{color:#1768d7;font-weight:900;text-decoration:none}.queue-tabs{display:flex;gap:8px;margin-bottom:13px}.queue-tab{display:inline-flex;align-items:center;gap:7px;padding:10px 13px;border-radius:10px;border:1px solid #dfe7f4;background:#fff;color:#526581;text-decoration:none;font-size:10px;font-weight:900}.queue-tab.active{background:#1768d7;border-color:#1768d7;color:#fff}.count-chip{min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:rgba(255,255,255,.18);display:inline-flex;align-items:center;justify-content:center;font-size:9px}.queue-tab:not(.active) .count-chip{background:#edf4ff;color:#1768d7}.queue-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(370px,410px);gap:16px;align-items:start}.queue-main{min-width:0}.queue-side{position:sticky;top:20px}.filters{display:grid;grid-template-columns:minmax(180px,1fr) 155px 170px auto;gap:8px;margin-bottom:12px}.work-summary{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}.summary-chip{padding:7px 10px;border-radius:999px;background:#edf4ff;color:#244a95;font-size:9px;font-weight:900}.side-empty{padding:34px 18px;text-align:center}.side-empty .big{width:48px;height:48px;margin:0 auto 12px;border-radius:14px;background:#edf4ff;color:#1768d7;display:flex;align-items:center;justify-content:center;font-size:21px;font-weight:900}.detail-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}.detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:13px}.detail-box{padding:10px;border:1px solid #e4eaf4;border-radius:10px;background:#fbfdff}.detail-box small{display:block;color:#7b879d;font-size:8px;font-weight:900;text-transform:uppercase}.detail-box strong{display:block;margin-top:4px;color:#243b63;font-size:10px;overflow-wrap:anywhere}.notice{margin-top:12px;padding:11px 12px;border-left:3px solid #e4a11b;background:#fff8e9;border-radius:8px;color:#6e541d;font-size:10px;line-height:1.5}.notice.bad{border-left-color:#d94b52;background:#fff3f4;color:#9b2633}.timeline{display:grid;gap:7px;margin-top:14px}.timeline h3{font-size:12px!important}.timeline-item{padding:9px 10px;border-left:3px solid #8fb0df;background:#f8fbff;border-radius:8px}.timeline-item strong{font-size:9px;color:#244a95}.timeline-item span{display:block;margin-top:3px;color:#667085;font-size:9px;line-height:1.45}.process{margin-top:16px;padding-top:16px;border-top:1px solid #edf1f7}.release-helper{display:block;margin-top:6px;color:#7b879d;font-size:11px;line-height:1.45;font-weight:600}.release-section-title{margin:16px 0 8px;color:#344054;font-size:12px;font-weight:900}.release-ranges{display:grid;gap:10px;margin-top:8px}.release-row{display:block;padding:12px;border:1px solid #e0e8f4;border-radius:12px;background:#f9fbfe}.release-row-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}.release-row-head strong{font-size:12px;color:#244a95}.release-row-number{display:inline-flex;align-items:center;justify-content:center;min-width:26px;height:26px;padding:0 8px;border-radius:999px;background:#eaf2ff;color:#1768d7;font-size:11px;font-weight:900}.release-fields{display:grid;grid-template-columns:1fr 1fr;gap:9px}.release-field label{display:block;margin-bottom:5px;color:#526581;font-size:10px;font-weight:900}.release-field input{width:100%;min-width:0;border:1px solid #d7e0ee;border-radius:9px;padding:10px 11px;background:#fff;color:#17233c;font-size:12px;outline:none}.release-field input:focus{border-color:#5d8bd6;box-shadow:0 0 0 3px rgba(37,99,190,.08)}.range-list{display:grid;gap:7px;margin-top:12px}.range-row{display:grid;grid-template-columns:70px 1fr 1fr 90px;gap:7px;align-items:center;padding:9px;border:1px solid #e3eaf4;border-radius:9px;background:#fbfdff;font-size:9px}.inline-return{display:grid;gap:8px;margin-top:9px}.inline-return input{width:100%;border:1px solid #d7e0ee;border-radius:9px;padding:9px 10px;font-size:10px}.invoice-manage{margin-bottom:12px}.invoice-manage summary{cursor:pointer;color:#1768d7;font-size:10px;font-weight:900;list-style:none}.invoice-manage summary::-webkit-details-marker{display:none}.invoice-manage form{display:grid;grid-template-columns:1fr auto;gap:8px;margin-top:9px}.invoice-manage input{border:1px solid #d7e0ee;border-radius:9px;padding:9px 10px;font-size:10px}.detail-page{max-width:980px;margin:0 auto}.detail-page .panel{margin-bottom:14px}.back-link{display:inline-flex;align-items:center;gap:6px;color:#1768d7;text-decoration:none;font-size:10px;font-weight:900;margin-bottom:13px}.two-detail{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:14px;align-items:start}.sticky{position:sticky;top:20px}.small{font-size:9px;color:#667085}.review-box{margin-top:13px;padding:12px;border:1px solid #dfe7f4;border-radius:11px;background:#fbfdff;display:grid;gap:6px}.review-line{display:flex;justify-content:space-between;gap:12px;font-size:9px}.review-line span{color:#667085;font-weight:700}.review-line strong{color:#244a95;text-align:right;overflow-wrap:anywhere}.field-help{display:block;margin-top:6px;color:#667085;font-size:12px;font-weight:600;line-height:1.45}.field input[name="booklet_number_range"]{font-variant-numeric:tabular-nums;letter-spacing:.02em}.review-line{align-items:baseline}.review-line span{min-width:0}.review-line strong{min-width:0}
@media(max-width:1120px){.queue-layout{grid-template-columns:1fr}.queue-side,.sticky{position:static}.form-layout,.request-layout,.two-detail{grid-template-columns:1fr}.home-lower{grid-template-columns:1fr}.filters{grid-template-columns:1fr 1fr}}
@media(max-width:1180px){.queue-layout{grid-template-columns:1fr}.queue-side{position:static}.release-fields{grid-template-columns:1fr 1fr}}@media(max-width:760px){.main{margin-left:0;padding:16px}.page-head{flex-direction:column}.action-grid,.form-row{grid-template-columns:1fr}.filters{grid-template-columns:1fr}.activity-row{grid-template-columns:80px 1fr auto}.activity-row .arrow{display:none}.release-fields,.range-row{grid-template-columns:1fr}.home-hero{align-items:flex-start}.data-table{min-width:720px}}
.history-shell{display:grid;gap:18px}.history-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:2px}.metric-card{display:flex;flex-direction:column;gap:6px}.metric-value{font-size:32px;line-height:1;color:#173f83;font-weight:900}.metric-label{font-size:14px;color:#667085;font-weight:700}.history-filters{grid-template-columns:minmax(240px,1.4fr) 180px 200px 190px auto;align-items:center}.history-table-wrap{margin-top:14px}.history-table td strong{font-size:14px;color:#173f83}.icon-open{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:999px;border:1px solid #d9e6fa;background:#edf4ff;color:#1768d7;text-decoration:none;font-size:18px;font-weight:900}.small{font-size:12px;color:#667085}.page-head h1{font-size:34px}.page-head p{font-size:14px}.role-badge{font-size:12px}.crumbs{font-size:12px}.panel h2{font-size:22px}.panel h3{font-size:18px}.sub{font-size:13px}.message,.error{font-size:13px}.home-hero h2{font-size:22px}.home-hero p{font-size:14px}.action-copy strong{font-size:18px}.action-copy span{font-size:14px}.section-head a{font-size:12px}.attention-link strong{font-size:14px}.attention-link span{font-size:12px}.empty{font-size:14px}.activity-row{grid-template-columns:120px minmax(0,1fr) auto 20px;padding:12px 3px}.activity-type{font-size:11px}.activity-main strong{font-size:13px}.activity-main span{font-size:12px}.pill{font-size:11px;padding:6px 10px}.field label{font-size:13px}.field input,.field select,.field textarea,.filters input,.filters select{font-size:14px;padding:11px 12px}.series-count{font-size:13px}.upload small,.file-preview{font-size:12px}.btn{font-size:13px;min-height:40px}.guide-list li{font-size:13px}.recent-table th,.data-table th{font-size:11px}.recent-table td,.data-table td{font-size:13px}.queue-tab{font-size:12px}.summary-chip{font-size:11px}.detail-box small{font-size:11px}.detail-box strong{font-size:15px}.timeline-item strong{font-size:13px}.timeline-item span{font-size:12px}@media (max-width: 1080px){.history-summary{grid-template-columns:1fr 1fr}.history-filters{grid-template-columns:1fr 1fr}.home-lower,.request-layout,.form-layout,.queue-layout{grid-template-columns:1fr}}@media (max-width: 700px){.history-summary,.history-filters,.action-grid{grid-template-columns:1fr}.main{margin-left:0;padding:18px 16px 46px}}.role-badge{white-space:nowrap;flex:0 0 auto;min-width:max-content}.section-head>div{min-width:0}.home-lower .section-head .sub{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.action-copy span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.3}.action-card{min-width:0}.action-icon,.hero-icon{overflow:hidden}.action-icon svg,.hero-icon svg{width:26px;height:26px;display:block;stroke:currentColor;fill:none;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}.hero-icon svg{width:28px;height:28px}.action-icon.used-icon{background:linear-gradient(145deg,#1768d7,#2e82ee)}.action-icon.request-icon{background:linear-gradient(145deg,#1768d7,#2276e4)}@media(max-width:900px){.home-lower .section-head .sub,.action-copy span{white-space:normal;overflow:visible;text-overflow:clip}}
.queue-table-wrap{overflow-x:hidden;overflow-y:visible;width:100%}.queue-data-table{width:100%;min-width:0!important;table-layout:fixed}.queue-data-table th,.queue-data-table td{overflow-wrap:anywhere;word-break:normal;white-space:normal}.queue-data-table th{padding:10px 8px;line-height:1.15}.queue-data-table td{padding:11px 8px;line-height:1.3}.queue-data-table th:nth-child(1),.queue-data-table td:nth-child(1){width:24%}.queue-data-table th:nth-child(2),.queue-data-table td:nth-child(2){width:17%}.queue-data-table th:nth-child(3),.queue-data-table td:nth-child(3){width:10%}.queue-data-table th:nth-child(4),.queue-data-table td:nth-child(4){width:10%}.queue-data-table th:nth-child(5),.queue-data-table td:nth-child(5){width:14%}.queue-data-table th:nth-child(6),.queue-data-table td:nth-child(6){width:13%}.queue-data-table th:nth-child(7),.queue-data-table td:nth-child(7){width:12%}.queue-data-table .btn{max-width:100%;padding:8px 10px;white-space:nowrap}.queue-data-table .pill{max-width:100%;white-space:nowrap}@media(max-width:1180px){.queue-data-table th,.queue-data-table td{padding-left:9px;padding-right:9px}}@media(max-width:760px){.queue-table-wrap{overflow-x:hidden}.queue-data-table{min-width:0!important;font-size:12px}.queue-data-table th,.queue-data-table td{padding:8px 5px}.queue-data-table .btn{padding:7px 8px;font-size:11px}}
</style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
<div class="page-head">
<div><h1><?php echo bookletH($pageTitle); ?></h1><p><?php echo bookletH($pageSubtitle); ?></p><?php if ($isBranchUser && $page !== "home"): ?><div class="crumbs"><a href="booklet_ticketing.php?page=home">Booklet</a><span>›</span><span><?php echo bookletH($pageTitle); ?></span></div><?php endif; ?></div>
<span class="role-badge"><?php echo bookletH($isBillingUser ? "BILLING" : ($branch ?: "BRANCH")); ?></span>
</div>
<?php if ($success): ?><div class="message"><?php echo bookletH($success); ?></div><?php endif; ?>
<?php if ($error): ?><div class="error"><?php echo bookletH($error); ?></div><?php endif; ?>

<?php if ($isBranchUser && $page === "home"): ?>
<div class="home-hero"><div><h2>Booklet Management</h2><p>Choose what you need to do. Forms and processing are kept on separate screens so the workspace stays easy to scan.</p></div><div class="hero-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H11v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M20 5.5A2.5 2.5 0 0 0 17.5 3H13v16h4.5A2.5 2.5 0 0 1 20 21.5z"/></svg></div></div>
<div class="action-grid">
<a class="panel action-card" href="booklet_ticketing.php?page=submit"><div class="action-icon used-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h9l3 3V20.5H6z"/><path d="M15 3.5v4h4"/><path d="M9 11h6M9 14h6M9 17h4"/></svg></div><div class="action-copy"><strong>Used Booklet</strong><span>Submit used booklet series with the required attachment.</span></div><span class="arrow">→</span></a>
<a class="panel action-card" href="booklet_ticketing.php?page=request"><div class="action-icon request-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h9l3 3V20.5H6z"/><path d="M15 3.5v4h4"/><path d="M12 11v6M9 14h6"/></svg></div><div class="action-copy"><strong>Request Booklet</strong><span>Send a new booklet request to Billing.</span></div><span class="arrow">→</span></a>
</div>
<div class="home-lower">
<section class="panel panel-pad"><div class="section-head"><div><h3>Needs Your Attention</h3><p class="sub">Only branch items needing action appear here.</p></div><span class="role-badge"><?php echo intval($statVerify + $statRequests); ?> pending</span></div><div class="attention-list">
<?php if ($firstReturnedUsed): ?><a class="attention-link bad" href="booklet_ticketing.php?page=used_detail&view=used&id=<?php echo intval($firstReturnedUsed["id"]); ?>"><strong>Used Booklet Returned for Correction</strong><span><?php echo bookletH($firstReturnedUsed["reference_no"] . " · " . $firstReturnedUsed["invoice_type"]); ?></span></a><?php endif; ?>
<?php if ($firstReadyRequest): ?><a class="attention-link" href="booklet_ticketing.php?page=request_detail&view=request&id=<?php echo intval($firstReadyRequest["id"]); ?>"><strong>Booklet Ready for Confirmation</strong><span><?php echo bookletH($firstReadyRequest["request_no"] . " · Review the released series before confirming."); ?></span></a><?php endif; ?>
<?php if (!$firstReturnedUsed && !$firstReadyRequest): ?><div class="empty">No booklet actions need your attention.</div><?php endif; ?>
</div></section>
<section class="panel panel-pad"><div class="section-head"><div><h3>Recent Activity</h3><p class="sub">Latest booklet submissions and requests from your branch.</p></div><a href="booklet_ticketing.php?page=history">View All History</a></div><div class="activity-list">
<?php foreach ($recentActivity as $item): ?><a class="activity-row" href="<?php echo bookletH($item["url"]); ?>"><span class="activity-type"><?php echo bookletH($item["type"]); ?></span><span class="activity-main"><strong><?php echo bookletH($item["reference"]); ?></strong><span><?php echo bookletH($item["summary"] . " · " . date("M j, Y", strtotime($item["updated_at"]))); ?></span></span><span class="pill <?php echo bookletStatusClass($item["status"]); ?>"><?php echo bookletH(bookletStatusLabel($item["status"])); ?></span><span class="arrow">›</span></a><?php endforeach; ?>
<?php if (!$recentActivity): ?><div class="empty">No booklet activity yet.</div><?php endif; ?>
</div></section>
</div>
<?php endif; ?>

<?php if ($isBranchUser && $page === "submit"): ?>
<div class="form-layout">
<section class="panel panel-pad"><h2>Booklet Details</h2><p class="sub">All fields are required. Every used booklet submission must contain exactly 50 series numbers.</p><form method="POST" enctype="multipart/form-data" id="used-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="submit_used"><input type="hidden" name="return_to" value="?page=submit"><div class="field"><label>Type of Invoice *</label><select name="invoice_type_id" id="used-type" required><option value="">Select invoice type</option><?php foreach ($invoiceTypes as $it): ?><option value="<?php echo intval($it["id"]); ?>"><?php echo bookletH($it["name"]); ?></option><?php endforeach; ?></select></div><div class="field"><label for="used-booklet-range">Booklet Numbers Sent *</label><input id="used-booklet-range" name="booklet_number_range" required maxlength="61" pattern="[0-9]+-[0-9]+" placeholder="e.g. 00039-00049" aria-describedby="used-booklet-range-help"><small class="field-help" id="used-booklet-range-help">Enter the booklet numbers sent, separate from the 50 series numbers below.</small></div><div class="form-row"><div class="field"><label>Start Series *</label><input id="used-start" name="start_series" required inputmode="numeric" placeholder="e.g. 000001"></div><div class="field"><label>End Series *</label><input id="used-end" name="end_series" required inputmode="numeric" placeholder="e.g. 000050"></div></div><div class="series-count" id="series-count-box"><span>Series Count<br><small id="series-count-help">Required: exactly 50 series</small></span><strong id="series-count">—</strong></div><div class="upload"><strong>Attachment *</strong><small>PDF, JPG, PNG, or WEBP · Maximum 5MB</small><input type="file" name="attachment" id="used-file" accept=".pdf,.jpg,.jpeg,.png,.webp" required><div class="file-preview" id="used-file-preview"></div><img class="file-thumb" id="used-file-thumb" alt="Selected attachment preview"></div><div class="review-box"><div class="review-line"><span>Invoice Type</span><strong id="review-type">—</strong></div><div class="review-line"><span>Booklet Numbers Sent</span><strong id="review-booklet-range">—</strong></div><div class="review-line"><span>Series</span><strong id="review-series">—</strong></div><div class="review-line"><span>Total Series</span><strong id="review-count">—</strong></div><div class="review-line"><span>Attachment</span><strong id="review-file">—</strong></div></div><div class="actions"><a class="btn btn-soft" href="booklet_ticketing.php?page=home">Cancel</a><button class="btn btn-primary" type="submit" id="submit-used-btn" disabled>Submit Used Booklet</button></div></form></section>
<aside class="panel panel-pad sticky"><h3>Guidelines</h3><p class="sub">A short checklist before sending the booklet to Billing.</p><ol class="guide-list"><li>Select the correct invoice type.</li><li>Enter the booklet number range sent, such as 00039-00049.</li><li>Enter the exact start and end series printed on the booklet.</li><li>Attach a clear PDF or image of the used booklet.</li><li>Review the summary, then submit for Billing verification.</li></ol></aside>
</div>
<?php endif; ?>

<?php if ($isBranchUser && $page === "request"): ?>
<div class="request-layout">
<section class="panel panel-pad"><h2>Request Details</h2><p class="sub">Only the invoice type and quantity are required.</p><form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="request_booklet"><input type="hidden" name="return_to" value="?page=request"><div class="field"><label>Type of Invoice *</label><select name="invoice_type_id" required><option value="">Select invoice type</option><?php foreach ($invoiceTypes as $it): ?><option value="<?php echo intval($it["id"]); ?>"><?php echo bookletH($it["name"]); ?></option><?php endforeach; ?></select></div><div class="field"><label>Quantity Needed *</label><input type="number" name="requested_qty" min="1" max="100" required placeholder="e.g. 2"></div><div class="field"><label>Note (Optional)</label><textarea name="note" placeholder="Add note or special request only when needed."></textarea></div><div class="actions"><a class="btn btn-soft" href="booklet_ticketing.php?page=home">Cancel</a><button class="btn btn-primary" type="submit">Request Booklet</button></div></form></section>
<section class="panel panel-pad"><div class="section-head"><div><h3>Recent Requests</h3><p class="sub">Open a request to review released series or confirm receipt.</p></div></div><div class="table-wrap"><table class="recent-table"><thead><tr><th>Date</th><th>Invoice Type</th><th>Qty</th><th>Status</th><th></th></tr></thead><tbody><?php foreach (array_slice($allRequestRows,0,8) as $row): ?><tr><td><?php echo bookletH(date("M j, Y", strtotime($row["created_at"]))); ?></td><td><?php echo bookletH($row["invoice_type"]); ?></td><td><?php echo intval($row["requested_qty"]); ?></td><td><span class="pill <?php echo bookletStatusClass($row["status"]); ?>"><?php echo bookletH(bookletStatusLabel($row["status"])); ?></span></td><td><a class="link" href="booklet_ticketing.php?page=request_detail&view=request&id=<?php echo intval($row["id"]); ?>">Open</a></td></tr><?php endforeach; ?><?php if (!$allRequestRows): ?><tr><td colspan="5"><div class="empty">No booklet requests yet.</div></td></tr><?php endif; ?></tbody></table></div></section>
</div>
<?php endif; ?>

<?php if ($isBranchUser && $page === "used_detail"): ?>
<div class="detail-page"><a class="back-link" href="booklet_ticketing.php?page=home">← Back to Booklet</a>
<?php if (!$selectedUsed): ?><section class="panel panel-pad"><div class="empty">Used booklet record not found.</div></section><?php else: ?>
<div class="two-detail"><section class="panel panel-pad"><div class="detail-head"><div><h2><?php echo bookletH($selectedUsed["reference_no"]); ?></h2><p class="sub"><?php echo bookletH($selectedUsed["invoice_type"] . " · Submitted " . date("M j, Y h:i A", strtotime($selectedUsed["created_at"]))); ?></p></div><span class="pill <?php echo bookletStatusClass($selectedUsed["status"]); ?>"><?php echo bookletH(bookletStatusLabel($selectedUsed["status"])); ?></span></div><div class="detail-grid"><div class="detail-box"><small>Booklet Numbers Sent</small><strong><?php echo bookletH($selectedUsed["booklet_number_range"] ?: "Not recorded"); ?></strong></div><div class="detail-box"><small>Start Series</small><strong><?php echo bookletH($selectedUsed["start_series"]); ?></strong></div><div class="detail-box"><small>End Series</small><strong><?php echo bookletH($selectedUsed["end_series"]); ?></strong></div><div class="detail-box"><small>Series Count</small><strong><?php echo bookletH($selectedUsed["series_count"]); ?></strong></div><div class="detail-box"><small>Attachment</small><strong><a class="link" href="<?php echo bookletH($selectedUsed["attachment_path"]); ?>" target="_blank" rel="noopener">View File</a></strong></div></div><?php if ($selectedUsed["correction_reason"]): ?><div class="notice bad"><strong>Correction needed:</strong> <?php echo bookletH($selectedUsed["correction_reason"]); ?></div><?php endif; ?>
<?php if ($selectedUsed["status"] === "RETURNED_FOR_CORRECTION"): ?><form method="POST" enctype="multipart/form-data" class="process"><?php echo csrf_field(); ?><input type="hidden" name="action" value="resubmit_used"><input type="hidden" name="id" value="<?php echo intval($selectedUsed["id"]); ?>"><input type="hidden" name="return_to" value="?page=used_detail&view=used&id=<?php echo intval($selectedUsed["id"]); ?>"><h3>Correct and Resubmit</h3><div class="field"><label>Type of Invoice *</label><select name="invoice_type_id" required><?php foreach ($invoiceTypes as $it): ?><option value="<?php echo intval($it["id"]); ?>" <?php echo intval($selectedUsed["invoice_type_id"])===intval($it["id"])?'selected':''; ?>><?php echo bookletH($it["name"]); ?></option><?php endforeach; ?></select></div><div class="field"><label for="correct-booklet-range">Booklet Numbers Sent *</label><input id="correct-booklet-range" name="booklet_number_range" value="<?php echo bookletH($selectedUsed["booklet_number_range"] ?? ""); ?>" required maxlength="61" pattern="[0-9]+-[0-9]+" placeholder="e.g. 00039-00049" aria-describedby="correct-booklet-range-help"><small class="field-help" id="correct-booklet-range-help">Enter the booklet numbers sent, separate from the series numbers.</small></div><div class="form-row"><div class="field"><label>Start Series *</label><input name="start_series" value="<?php echo bookletH($selectedUsed["start_series"]); ?>" required inputmode="numeric"></div><div class="field"><label>End Series *</label><input name="end_series" value="<?php echo bookletH($selectedUsed["end_series"]); ?>" required inputmode="numeric"></div></div><div class="field"><label>Replace Attachment (Optional)</label><input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"></div><div class="actions"><button class="btn btn-primary" type="submit">Resubmit to Billing</button></div></form><?php endif; ?>
</section><aside class="panel panel-pad sticky"><h3>Activity History</h3><div class="timeline"><?php foreach ($selectedHistory as $log): ?><div class="timeline-item"><strong><?php echo bookletH($log["action"] . " · " . date("M j, Y h:i A", strtotime($log["created_at"]))); ?></strong><span><?php echo bookletH($log["details"] ?: bookletStatusLabel($log["new_status"])); ?></span></div><?php endforeach; ?><?php if (!$selectedHistory): ?><div class="empty">No activity yet.</div><?php endif; ?></div></aside></div>
<?php endif; ?></div>
<?php endif; ?>

<?php if ($isBranchUser && $page === "request_detail"): ?>
<div class="detail-page"><a class="back-link" href="booklet_ticketing.php?page=request">← Back to Requests</a>
<?php if (!$selectedRequest): ?><section class="panel panel-pad"><div class="empty">Booklet request not found.</div></section><?php else: ?>
<div class="two-detail"><section class="panel panel-pad"><div class="detail-head"><div><h2><?php echo bookletH($selectedRequest["request_no"]); ?></h2><p class="sub"><?php echo bookletH($selectedRequest["invoice_type"] . " · Requested " . date("M j, Y h:i A", strtotime($selectedRequest["created_at"]))); ?></p></div><span class="pill <?php echo bookletStatusClass($selectedRequest["status"]); ?>"><?php echo bookletH(bookletStatusLabel($selectedRequest["status"])); ?></span></div><div class="detail-grid"><div class="detail-box"><small>Requested</small><strong><?php echo intval($selectedRequest["requested_qty"]); ?> booklet(s)</strong></div><div class="detail-box"><small>Released</small><strong><?php echo intval($selectedRequest["released_qty"]); ?> booklet(s)</strong></div><div class="detail-box"><small>Remaining</small><strong><?php echo max(0,intval($selectedRequest["requested_qty"])-intval($selectedRequest["released_qty"])); ?> booklet(s)</strong></div><div class="detail-box"><small>Status</small><strong><?php echo bookletH(bookletStatusLabel($selectedRequest["status"])); ?></strong></div></div><?php if ($selectedRequest["note"]): ?><div class="notice"><strong>Your note:</strong> <?php echo bookletH($selectedRequest["note"]); ?></div><?php endif; ?><?php if ($selectedRequest["issue_note"]): ?><div class="notice bad"><strong>Reported issue:</strong> <?php echo bookletH($selectedRequest["issue_note"]); ?></div><?php endif; ?><?php if ($selectedRanges): ?><div class="range-list"><h3>Released Series</h3><?php foreach ($selectedRanges as $r): ?><div class="range-row"><strong>Booklet <?php echo intval($r["booklet_no"]); ?></strong><span><?php echo bookletH($r["start_series"]); ?></span><span><?php echo bookletH($r["end_series"]); ?></span><span class="pill <?php echo $r["received_at"]?'good':'blue'; ?>"><?php echo $r["received_at"]?'Received':'For Receive'; ?></span></div><?php endforeach; ?></div><?php endif; ?><?php if (in_array($selectedRequest["status"],["PARTIALLY_RELEASED","RELEASED"],true)): ?><div class="actions"><form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="confirm_received"><input type="hidden" name="id" value="<?php echo intval($selectedRequest["id"]); ?>"><input type="hidden" name="return_to" value="?page=request_detail&view=request&id=<?php echo intval($selectedRequest["id"]); ?>"><button class="btn btn-good" type="submit">Confirm Received</button></form></div><form method="POST" class="inline-return"><?php echo csrf_field(); ?><input type="hidden" name="action" value="report_issue"><input type="hidden" name="id" value="<?php echo intval($selectedRequest["id"]); ?>"><input type="hidden" name="return_to" value="?page=request_detail&view=request&id=<?php echo intval($selectedRequest["id"]); ?>"><input name="reason" required placeholder="Describe any discrepancy before confirming"><button class="btn btn-danger" type="submit">Report Issue</button></form><?php endif; ?></section><aside class="panel panel-pad sticky"><h3>Activity History</h3><div class="timeline"><?php foreach ($selectedHistory as $log): ?><div class="timeline-item"><strong><?php echo bookletH($log["action"] . " · " . date("M j, Y h:i A", strtotime($log["created_at"]))); ?></strong><span><?php echo bookletH($log["details"] ?: bookletStatusLabel($log["new_status"])); ?></span></div><?php endforeach; ?><?php if (!$selectedHistory): ?><div class="empty">No activity yet.</div><?php endif; ?></div></aside></div>
<?php endif; ?></div>
<?php endif; ?>

<?php if ($page === "history"): ?>
<section class="history-shell">
<div class="history-summary">
<div class="panel panel-pad metric-card"><span class="metric-value"><?php echo intval($historyTotals["total"]); ?></span><span class="metric-label">Total Transactions</span></div>
<div class="panel panel-pad metric-card"><span class="metric-value"><?php echo intval($historyTotals["used"]); ?></span><span class="metric-label">Used Booklet</span></div>
<div class="panel panel-pad metric-card"><span class="metric-value"><?php echo intval($historyTotals["request"]); ?></span><span class="metric-label">Request Booklet</span></div>
<div class="panel panel-pad metric-card"><span class="metric-value"><?php echo intval($historyTotals["completed"]); ?></span><span class="metric-label">Verified / Completed</span></div>
</div>
<section class="panel panel-pad">
<div class="section-head"><div><h2>Booklet Records</h2><p class="sub"><?php echo bookletH($isBillingUser ? "All booklet transactions from branches, including verified records." : "All booklet transactions sent by your branch, including verified records."); ?></p></div></div>
<form method="GET" class="filters history-filters">
<input type="hidden" name="page" value="history">
<input type="text" name="q" value="<?php echo bookletH($q); ?>" placeholder="Search reference, invoice type, or series...">
<select name="record_type"><option value="">All Records</option><option value="USED" <?php echo $recordTypeFilter === "USED" ? "selected" : ""; ?>>Used Booklet</option><option value="REQUEST" <?php echo $recordTypeFilter === "REQUEST" ? "selected" : ""; ?>>Request Booklet</option></select>
<select name="invoice"><option value="0">All Invoice Types</option><?php foreach ($invoiceTypes as $it): ?><option value="<?php echo intval($it["id"]); ?>" <?php echo $invoiceFilter === intval($it["id"]) ? "selected" : ""; ?>><?php echo bookletH($it["name"]); ?></option><?php endforeach; ?></select>
<select name="status"><option value="">All Status</option><?php foreach (["FOR_VERIFICATION","RETURNED_FOR_CORRECTION","VERIFIED","PENDING","PARTIALLY_RELEASED","RELEASED","ISSUE_REPORTED","COMPLETED","CANCELLED"] as $st): ?><option value="<?php echo bookletH($st); ?>" <?php echo $statusFilter === $st ? "selected" : ""; ?>><?php echo bookletH(bookletStatusLabel($st)); ?></option><?php endforeach; ?></select>
<button class="btn btn-soft" type="submit">Apply</button>
</form>
<div class="table-wrap history-table-wrap"><table class="data-table history-table"><thead><tr><th>Type</th><th>Reference No.</th><th>Invoice Type / Details</th><th>Date Sent</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($historyRows as $row): ?><tr><td><span class="pill <?php echo $row["type_code"] === "USED" ? "blue" : "good"; ?>"><?php echo bookletH($row["type_label"]); ?></span></td><td><strong><?php echo bookletH($row["reference"]); ?></strong></td><td><?php echo nl2br(bookletH($row["details"])); ?></td><td><?php echo bookletH(date("M j, Y", strtotime($row["date_sent"]))); ?><br><span class="small"><?php echo bookletH(date("h:i A", strtotime($row["date_sent"]))); ?></span></td><td><span class="pill <?php echo bookletStatusClass($row["status"]); ?>"><?php echo bookletH(bookletStatusLabel($row["status"])); ?></span></td><td><a class="icon-open" href="<?php echo bookletH($row["url"]); ?>">→</a></td></tr><?php endforeach; ?>
<?php if (!$historyRows): ?><tr><td colspan="6"><div class="empty">No booklet records found.</div></td></tr><?php endif; ?>
</tbody></table></div>
</section>
</section>
<?php endif; ?>

<?php if ($isBillingUser && $page === "queue"): ?>
<div class="work-summary"><span class="summary-chip"><?php echo intval($statVerify); ?> for verification</span><span class="summary-chip"><?php echo intval($statRequests); ?> requests needing action</span><span class="summary-chip"><?php echo intval($statReleased); ?> released today</span></div>
<div class="queue-tabs"><a class="queue-tab <?php echo $tab==='used'?'active':''; ?>" href="booklet_ticketing.php?page=queue&tab=used">Used Booklets for Verification <span class="count-chip"><?php echo intval($statVerify); ?></span></a><a class="queue-tab <?php echo $tab==='requests'?'active':''; ?>" href="booklet_ticketing.php?page=queue&tab=requests">Booklet Requests <span class="count-chip"><?php echo intval($statRequests); ?></span></a></div>
<div class="queue-layout"><section class="panel panel-pad queue-main">
<div class="section-head"><div><h2><?php echo $tab==='used'?'Used Booklets':'Booklet Requests'; ?></h2><p class="sub"><?php echo $tab==='used'?'Review branch submissions and open only the record you are currently processing.':'Process requests, assign booklet series, and keep the work queue visible.'; ?></p></div></div>
<details class="invoice-manage"><summary>＋ Manage Invoice Types</summary><form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="add_invoice_type"><input type="hidden" name="return_to" value="?page=queue&tab=<?php echo bookletH($tab); ?>"><input name="name" required maxlength="120" placeholder="Add invoice type"><button class="btn btn-soft" type="submit">Add</button></form></details>
<form class="filters" method="GET"><input type="hidden" name="page" value="queue"><input type="hidden" name="tab" value="<?php echo bookletH($tab); ?>"><input name="q" value="<?php echo bookletH($q); ?>" placeholder="Search branch, reference, booklet, series..."><select name="invoice"><option value="0">All invoice types</option><?php foreach ($invoiceTypes as $it): ?><option value="<?php echo intval($it["id"]); ?>" <?php echo $invoiceFilter===intval($it["id"])?'selected':''; ?>><?php echo bookletH($it["name"]); ?></option><?php endforeach; ?></select><select name="status"><option value="">All statuses</option><?php $statuses=$tab==='used'?["FOR_VERIFICATION","RETURNED_FOR_CORRECTION","VERIFIED"]:["PENDING","PARTIALLY_RELEASED","RELEASED","ISSUE_REPORTED","COMPLETED","CANCELLED"]; foreach($statuses as $st): ?><option value="<?php echo bookletH($st); ?>" <?php echo $statusFilter===$st?'selected':''; ?>><?php echo bookletH(bookletStatusLabel($st)); ?></option><?php endforeach; ?></select><button class="btn btn-soft" type="submit">Filter</button></form>
<div class="table-wrap queue-table-wrap"><table class="data-table queue-data-table"><thead><tr><?php if($tab==='used'): ?><th>Branch</th><th>Invoice Type</th><th>Series Range</th><th>Attachment</th><th>Date Submitted</th><th>Status</th><th>Action</th><?php else: ?><th>Branch</th><th>Invoice Type</th><th>Requested</th><th>Released</th><th>Date Requested</th><th>Status</th><th>Action</th><?php endif; ?></tr></thead><tbody>
<?php if ($tab==='used'): foreach ($usedRows as $row): ?><tr><td><strong><?php echo bookletH($row["branch"]); ?></strong><br><span class="small"><?php echo bookletH($row["reference_no"]); ?></span></td><td><?php echo bookletH($row["invoice_type"]); ?></td><td><span class="small">Booklet: <?php echo bookletH($row["booklet_number_range"] ?: "Not recorded"); ?></span><br><?php echo bookletH($row["start_series"] . " – " . $row["end_series"]); ?><br><span class="small"><?php echo bookletH($row["series_count"]); ?> series</span></td><td><a class="link" href="<?php echo bookletH($row["attachment_path"]); ?>" target="_blank" rel="noopener">View</a></td><td><?php echo bookletH(date("M j, Y", strtotime($row["created_at"]))); ?></td><td><span class="pill <?php echo bookletStatusClass($row["status"]); ?>"><?php echo bookletH(bookletStatusLabel($row["status"])); ?></span></td><td><a class="btn btn-soft" href="booklet_ticketing.php?page=queue&tab=used&view=used&id=<?php echo intval($row["id"]); ?>">Review</a></td></tr><?php endforeach; if(!$usedRows): ?><tr><td colspan="7"><div class="empty">No used booklet records found.</div></td></tr><?php endif; ?>
<?php else: foreach ($requestRows as $row): ?><tr><td><strong><?php echo bookletH($row["branch"]); ?></strong><br><span class="small"><?php echo bookletH($row["request_no"]); ?></span></td><td><?php echo bookletH($row["invoice_type"]); ?></td><td><?php echo intval($row["requested_qty"]); ?></td><td><?php echo intval($row["released_qty"]); ?></td><td><?php echo bookletH(date("M j, Y", strtotime($row["created_at"]))); ?></td><td><span class="pill <?php echo bookletStatusClass($row["status"]); ?>"><?php echo bookletH(bookletStatusLabel($row["status"])); ?></span></td><td><a class="btn btn-soft" href="booklet_ticketing.php?page=queue&tab=requests&view=request&id=<?php echo intval($row["id"]); ?>"><?php echo !in_array($row["status"],["COMPLETED","CANCELLED"],true)?'Process':'Open'; ?></a></td></tr><?php endforeach; if(!$requestRows): ?><tr><td colspan="7"><div class="empty">No booklet requests found.</div></td></tr><?php endif; endif; ?>
</tbody></table></div></section>
<aside class="queue-side">
<?php if ($tab === "used" && $selectedUsed): ?><section class="panel panel-pad"><div class="detail-head"><div><h3>Review Used Booklet</h3><p class="sub"><?php echo bookletH($selectedUsed["reference_no"]); ?></p></div><a class="link" href="booklet_ticketing.php?page=queue&tab=used">×</a></div><div class="detail-grid"><div class="detail-box"><small>Branch</small><strong><?php echo bookletH($selectedUsed["branch"]); ?></strong></div><div class="detail-box"><small>Invoice Type</small><strong><?php echo bookletH($selectedUsed["invoice_type"]); ?></strong></div><div class="detail-box"><small>Booklet Numbers Sent</small><strong><?php echo bookletH($selectedUsed["booklet_number_range"] ?: "Not recorded"); ?></strong></div><div class="detail-box"><small>Series</small><strong><?php echo bookletH($selectedUsed["start_series"] . "–" . $selectedUsed["end_series"]); ?></strong></div><div class="detail-box"><small>Count</small><strong><?php echo bookletH($selectedUsed["series_count"]); ?></strong></div></div><div class="actions"><a class="btn btn-soft btn-full" href="<?php echo bookletH($selectedUsed["attachment_path"]); ?>" target="_blank" rel="noopener">View Attachment</a></div><?php if ($selectedUsed["correction_reason"]): ?><div class="notice bad"><strong>Previous correction:</strong> <?php echo bookletH($selectedUsed["correction_reason"]); ?></div><?php endif; ?><?php if ($selectedUsed["status"] === "FOR_VERIFICATION"): ?><form method="POST" class="process"><?php echo csrf_field(); ?><input type="hidden" name="action" value="verify_used"><input type="hidden" name="id" value="<?php echo intval($selectedUsed["id"]); ?>"><input type="hidden" name="return_to" value="?page=queue&tab=used&view=used&id=<?php echo intval($selectedUsed["id"]); ?>"><button class="btn btn-good btn-full" type="submit">Verify Used Booklet</button></form><form method="POST" class="inline-return"><?php echo csrf_field(); ?><input type="hidden" name="action" value="return_used"><input type="hidden" name="id" value="<?php echo intval($selectedUsed["id"]); ?>"><input type="hidden" name="return_to" value="?page=queue&tab=used&view=used&id=<?php echo intval($selectedUsed["id"]); ?>"><input name="reason" required placeholder="Required correction reason"><button class="btn btn-danger btn-full" type="submit">Return for Correction</button></form><?php endif; ?><div class="timeline"><h3>Recent History</h3><?php foreach (array_slice($selectedHistory,0,4) as $log): ?><div class="timeline-item"><strong><?php echo bookletH($log["action"] . " · " . date("M j, h:i A", strtotime($log["created_at"]))); ?></strong><span><?php echo bookletH($log["details"] ?: bookletStatusLabel($log["new_status"])); ?></span></div><?php endforeach; ?></div></section>
<?php elseif ($tab === "requests" && $selectedRequest): ?><section class="panel panel-pad"><div class="detail-head"><div><h3>Process Request</h3><p class="sub"><?php echo bookletH($selectedRequest["request_no"] . " · " . $selectedRequest["branch"]); ?></p></div><a class="link" href="booklet_ticketing.php?page=queue&tab=requests">×</a></div><div class="detail-grid"><div class="detail-box"><small>Invoice Type</small><strong><?php echo bookletH($selectedRequest["invoice_type"]); ?></strong></div><div class="detail-box"><small>Requested</small><strong><?php echo intval($selectedRequest["requested_qty"]); ?></strong></div><div class="detail-box"><small>Released</small><strong><?php echo intval($selectedRequest["released_qty"]); ?></strong></div><div class="detail-box"><small>Remaining</small><strong><?php echo max(0,intval($selectedRequest["requested_qty"])-intval($selectedRequest["released_qty"])); ?></strong></div></div><?php if ($selectedRequest["note"]): ?><div class="notice"><strong>Branch note:</strong> <?php echo bookletH($selectedRequest["note"]); ?></div><?php endif; ?><?php if ($selectedRequest["issue_note"]): ?><div class="notice bad"><strong>Reported issue:</strong> <?php echo bookletH($selectedRequest["issue_note"]); ?></div><?php endif; ?><?php if ($selectedRanges): ?><div class="range-list"><h3>Released Series</h3><?php foreach ($selectedRanges as $r): ?><div class="range-row"><strong>#<?php echo intval($r["booklet_no"]); ?></strong><span><?php echo bookletH($r["start_series"]); ?></span><span><?php echo bookletH($r["end_series"]); ?></span><span class="pill <?php echo $r["received_at"]?'good':'blue'; ?>"><?php echo $r["received_at"]?'Received':'For Receive'; ?></span></div><?php endforeach; ?></div><?php endif; ?>
<?php if (!in_array($selectedRequest["status"],["COMPLETED","CANCELLED","ISSUE_REPORTED"],true) && intval($selectedRequest["released_qty"]) < intval($selectedRequest["requested_qty"])): $remaining=max(0,intval($selectedRequest["requested_qty"])-intval($selectedRequest["released_qty"])); ?><form method="POST" class="process" id="release-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="release_request"><input type="hidden" name="id" value="<?php echo intval($selectedRequest["id"]); ?>"><input type="hidden" name="return_to" value="?page=queue&tab=requests&view=request&id=<?php echo intval($selectedRequest["id"]); ?>"><div class="field"><label>Quantity to Release *</label><input type="number" min="1" max="<?php echo $remaining; ?>" value="<?php echo min($remaining,1); ?>" name="release_qty" id="release-qty" required><span class="release-helper">Enter how many booklets you are releasing. A series range will appear for each booklet.</span></div><div class="release-section-title">Booklet Series *</div><div class="release-ranges" id="release-ranges"></div><div class="field"><label>Release Note (Optional)</label><textarea name="release_note" placeholder="Add context only when needed."></textarea></div><div class="actions"><button class="btn btn-primary btn-full" type="submit">Release Booklets</button></div></form><?php endif; ?>
<?php if ($selectedRequest["status"] === "ISSUE_REPORTED"): ?><form method="POST" class="process"><?php echo csrf_field(); ?><input type="hidden" name="action" value="resolve_issue"><input type="hidden" name="id" value="<?php echo intval($selectedRequest["id"]); ?>"><input type="hidden" name="return_to" value="?page=queue&tab=requests&view=request&id=<?php echo intval($selectedRequest["id"]); ?>"><div class="field"><label>Resolution Note</label><textarea name="note" placeholder="What was corrected or clarified?"></textarea></div><div class="actions"><button class="btn btn-primary btn-full" type="submit">Resolve Issue</button></div></form><?php endif; ?>
<?php if (intval($selectedRequest["released_qty"])===0 && !in_array($selectedRequest["status"],["COMPLETED","CANCELLED"],true)): ?><form method="POST" class="process" onsubmit="return confirm('Cancel this booklet request?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="id" value="<?php echo intval($selectedRequest["id"]); ?>"><input type="hidden" name="return_to" value="?page=queue&tab=requests&view=request&id=<?php echo intval($selectedRequest["id"]); ?>"><div class="field"><label>Cancellation Reason *</label><input name="reason" required placeholder="Reason for cancellation"></div><div class="actions"><button class="btn btn-danger btn-full" type="submit">Cancel Request</button></div></form><?php endif; ?>
</section>
<?php else: ?><section class="panel side-empty"><div class="big"><?php echo $tab==='used'?'✓':'↗'; ?></div><h3><?php echo $tab==='used'?'Select a Used Booklet':'Select a Booklet Request'; ?></h3><p class="sub"><?php echo $tab==='used'?'Choose Review from the queue to verify or return one submission.':'Choose Process from the queue to release series without leaving the list.'; ?></p></section><?php endif; ?>
</aside></div>
<?php endif; ?>
</div>
<script>
(function(){
const start=document.getElementById('used-start'),end=document.getElementById('used-end'),count=document.getElementById('series-count'),countBox=document.getElementById('series-count-box'),countHelp=document.getElementById('series-count-help'),submitUsed=document.getElementById('submit-used-btn'),usedForm=document.getElementById('used-form'),type=document.getElementById('used-type'),reviewType=document.getElementById('review-type'),reviewSeries=document.getElementById('review-series'),reviewCount=document.getElementById('review-count'),reviewFile=document.getElementById('review-file'),bookletRange=document.getElementById('used-booklet-range'),reviewBookletRange=document.getElementById('review-booklet-range');
function syncReview(){if(reviewBookletRange&&bookletRange)reviewBookletRange.textContent=bookletRange.value.trim()||'—';if(reviewType&&type)reviewType.textContent=type.options[type.selectedIndex]?.text||'—';if(reviewSeries&&start&&end)reviewSeries.textContent=start.value&&end.value?start.value+' – '+end.value:'—';if(reviewCount&&count)reviewCount.textContent=count.textContent}
function setSeriesState(valid,message){if(countBox){countBox.classList.toggle('series-valid',valid);countBox.classList.toggle('series-invalid',!valid&&count&&count.textContent!=='—')}if(countHelp)countHelp.textContent=message;if(submitUsed)submitUsed.disabled=!valid||!validBookletRange()}
function validBookletRange(){if(!bookletRange)return false;const m=bookletRange.value.trim().match(/^(\d{1,30})-(\d{1,30})$/);return !!m&&m[1].length===m[2].length&&BigInt(m[2])>=BigInt(m[1])}
function calc(){if(!start||!end||!count)return;const a=start.value.trim(),b=end.value.trim();if(!/^\d+$/.test(a)||!/^\d+$/.test(b)){count.textContent='—';setSeriesState(false,'Required: exactly 50 series');syncReview();return}try{const n=BigInt(b)-BigInt(a)+1n;if(n<=0n){count.textContent='Invalid';setSeriesState(false,'End Series must be higher than Start Series')}else{count.textContent=n.toString();setSeriesState(n===50n,n===50n?'Valid booklet range — exactly 50 series':'Series count must be exactly 50')} }catch(e){count.textContent='—';setSeriesState(false,'Required: exactly 50 series')}syncReview()}
if(start&&end){start.addEventListener('input',calc);end.addEventListener('input',calc)}if(type)type.addEventListener('change',syncReview);if(bookletRange)bookletRange.addEventListener('input',()=>{bookletRange.setCustomValidity(bookletRange.value&&!validBookletRange()?'Use a matching, ascending range such as 00039-00049.':'');calc()});if(usedForm)usedForm.addEventListener('submit',e=>{calc();if(!submitUsed||submitUsed.disabled){e.preventDefault();alert(validBookletRange()?'Series count must be exactly 50 before submitting.':'Enter the booklet number range, such as 00039-00049.')}});
const file=document.getElementById('used-file'),preview=document.getElementById('used-file-preview'),thumb=document.getElementById('used-file-thumb');if(file&&preview)file.addEventListener('change',()=>{const f=file.files&&file.files[0]?file.files[0]:null;preview.textContent=f?f.name:'';if(reviewFile)reviewFile.textContent=f?f.name:'—';if(thumb){thumb.style.display='none';thumb.removeAttribute('src');if(f&&f.type.startsWith('image/')){const reader=new FileReader();reader.onload=e=>{thumb.src=e.target.result;thumb.style.display='block'};reader.readAsDataURL(f)}}});syncReview();
const qty=document.getElementById('release-qty'),holder=document.getElementById('release-ranges');function ranges(){if(!qty||!holder)return;let n=parseInt(qty.value||'0',10);if(!Number.isFinite(n)||n<1)n=1;const max=parseInt(qty.max||'0',10);if(Number.isFinite(max)&&max>0&&n>max)n=max;holder.innerHTML='';for(let i=0;i<n;i++){const row=document.createElement('div');row.className='release-row';row.innerHTML='<div class="release-row-head"><strong>Booklet '+(i+1)+'</strong><span class="release-row-number">#'+(i+1)+'</span></div><div class="release-fields"><div class="release-field"><label>Start Series *</label><input name="range_start[]" required inputmode="numeric" autocomplete="off" placeholder="e.g. 000001"></div><div class="release-field"><label>End Series *</label><input name="range_end[]" required inputmode="numeric" autocomplete="off" placeholder="e.g. 000050"></div></div>';holder.appendChild(row)}}if(qty){qty.addEventListener('input',ranges);ranges()}
})();
</script>
</body>
</html>
