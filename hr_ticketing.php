<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 79: Branch HR Request + HR Request Management
- Branch users can submit and track HR requests
- HR users can review, filter, update status, and add remarks
- Keeps existing hr_tickets data and safely adds missing columns
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("HR_REQUESTS", "HR Requests is closed. Please use LGT Approval, LOG Approval, Admin Tickets or MIS Ticketing.");
ordesk_require_module_manage_on_post("HR_REQUESTS");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

$isHrUser = $role === "ADMIN" || (($role === "STAFF" || $role === "MANAGER") && $department === "HR");
$isBranchUser = $role === "RETAIL" && $branch !== "";

if (!$isHrUser && !$isBranchUser) {
    ordesk_forbidden("Only HR users and branch accounts can open HR Requests.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function hrFlash($type, $message) {
    $_SESSION["hr_request_" . $type] = $message;
}

function hrGetFlash($type) {
    $key = "hr_request_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function hrRedirect($query = "") {
    $target = "hr_ticketing.php";

    if ($query !== "") {
        $target .= $query;
    }

    header("Location: " . $target);
    exit;
}

function hrColumnExists($conn, $columnName) {
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM hr_tickets LIKE '$safeColumn'");

    return $result && mysqli_num_rows($result) > 0;
}

function hrEnsureColumn($conn, $columnName, $definition) {
    if (!hrColumnExists($conn, $columnName)) {
        mysqli_query($conn, "ALTER TABLE hr_tickets ADD COLUMN " . $columnName . " " . $definition);
    }
}

function hrEnsureTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS hr_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(60) NOT NULL UNIQUE,
            category VARCHAR(80) NOT NULL,
            request_type VARCHAR(120) NULL,
            title VARCHAR(180) NOT NULL,
            details TEXT NULL,
            priority VARCHAR(30) NOT NULL DEFAULT 'NORMAL',
            status VARCHAR(40) NOT NULL DEFAULT 'PENDING',
            created_by INT NULL,
            created_by_email VARCHAR(150) NULL,
            request_branch VARCHAR(80) NULL,
            requested_by_name VARCHAR(160) NULL,
            employee_name VARCHAR(160) NULL,
            attachment_path VARCHAR(500) NULL,
            attachment_name VARCHAR(255) NULL,
            attachment_type VARCHAR(120) NULL,
            attachment_size INT NULL,
            hr_remarks TEXT NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            resolved_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_category (category),
            INDEX idx_request_branch (request_branch),
            INDEX idx_status (status),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    hrEnsureColumn($conn, "request_type", "VARCHAR(120) NULL AFTER category");
    hrEnsureColumn($conn, "request_branch", "VARCHAR(80) NULL AFTER created_by_email");
    hrEnsureColumn($conn, "requested_by_name", "VARCHAR(160) NULL AFTER request_branch");
    hrEnsureColumn($conn, "employee_name", "VARCHAR(160) NULL AFTER requested_by_name");
    hrEnsureColumn($conn, "attachment_path", "VARCHAR(500) NULL AFTER employee_name");
    hrEnsureColumn($conn, "attachment_name", "VARCHAR(255) NULL AFTER attachment_path");
    hrEnsureColumn($conn, "attachment_type", "VARCHAR(120) NULL AFTER attachment_name");
    hrEnsureColumn($conn, "attachment_size", "INT NULL AFTER attachment_type");
    hrEnsureColumn($conn, "hr_remarks", "TEXT NULL AFTER attachment_size");
    hrEnsureColumn($conn, "updated_by", "INT NULL AFTER hr_remarks");
    hrEnsureColumn($conn, "updated_by_email", "VARCHAR(150) NULL AFTER updated_by");
    hrEnsureColumn($conn, "resolved_at", "DATETIME NULL AFTER updated_by_email");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS hr_ticket_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NULL,
            ticket_no VARCHAR(60) NULL,
            action VARCHAR(80) NOT NULL,
            details TEXT NULL,
            old_status VARCHAR(40) NULL,
            new_status VARCHAR(40) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            branch VARCHAR(80) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ticket_id (ticket_id),
            INDEX idx_ticket_no (ticket_no),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "UPDATE hr_tickets SET status = 'PENDING' WHERE status = 'OPEN'");
}

function hrRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function hrRowsPrepared($conn, $sql, $types = "", ...$params) {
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

function hrCount($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function hrCountPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return 0;
    }

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function hrGetTicket($conn, $ticketId) {
    $rows = hrRowsPrepared($conn, "SELECT * FROM hr_tickets WHERE id = ? LIMIT 1", "i", $ticketId);
    return $rows[0] ?? null;
}

function hrUploadAttachment($fieldName, $ticketNo) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return [
            "path" => "",
            "name" => "",
            "type" => "",
            "size" => 0
        ];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "HR request attachment"
    );

    if (!$fileInfo) {
        return [
            "path" => "",
            "name" => "",
            "type" => "",
            "size" => 0
        ];
    }

    $uploadDir = __DIR__ . "/uploads/hr_requests";
    ordesk_ensure_upload_dir($uploadDir);

    $safeTicket = preg_replace("/[^A-Z0-9_-]/i", "_", $ticketNo);
    $storedName = $safeTicket . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $storedName;

    if (!move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        throw new Exception("Failed to save HR request attachment.");
    }

    return [
        "path" => "uploads/hr_requests/" . $storedName,
        "name" => $fileInfo["original_name"],
        "type" => $fileInfo["mime"],
        "size" => intval($fileInfo["size"])
    ];
}

function hrCanViewTicket($ticket, $isHrUser, $isBranchUser, $branch, $user_id) {
    if (!$ticket) return false;
    if ($isHrUser) return true;
    if (!$isBranchUser) return false;

    $ticketBranch = strtoupper($ticket["request_branch"] ?? "");
    return $ticketBranch === $branch || intval($ticket["created_by"] ?? 0) === intval($user_id);
}

function hrLog($conn, $ticket, $action, $details, $oldStatus, $newStatus, $user_id, $email, $role, $branch) {
    $ticketId = intval($ticket["id"] ?? 0);
    $ticketNo = $ticket["ticket_no"] ?? "";

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO hr_ticket_logs
         (ticket_id, ticket_no, action, details, old_status, new_status, updated_by, updated_by_email, role, branch)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, "isssssisss", $ticketId, $ticketNo, $action, $details, $oldStatus, $newStatus, $user_id, $email, $role, $branch);
    mysqli_stmt_execute($stmt);
}

function hrStatusClass($status) {
    $status = strtoupper((string)$status);

    if ($status === "COMPLETED" || $status === "APPROVED") return "green";
    if ($status === "IN_PROGRESS") return "orange";
    if ($status === "REJECTED" || $status === "CANCELLED") return "red";
    return "blue";
}

function hrIsLockedStatus($status) {
    return in_array(strtoupper((string)$status), ["APPROVED", "COMPLETED"], true);
}

$categories = [
    "employee_information_sheet" => "Employee Information Sheet",
    "sil_leave" => "SIL / Leave Requests",
    "payroll" => "Payroll",
    "allowances" => "Allowances",
    "id_atm_uniform" => "ID / ATM / Uniform Requests",
    "government_benefits" => "Government Benefits",
    "employee_records" => "Employee Records",
    "employee_relation" => "Employer / Employee Relations",
    "evaluation_performance" => "Evaluation / Performance",
    "branch_reshuffle" => "Employee Branch Reshuffle",
    "hr_forms" => "HR Forms",
    "memos" => "Memos",
    "recruitment" => "Recruitment",
    "new_hire_requirements" => "Newly Hired Employee Requirements",
    "dole_relations" => "DOLE Relations",
    "alliance_concern" => "Alliance Concern"
];

$statuses = ["PENDING", "IN_PROGRESS", "APPROVED", "REJECTED", "COMPLETED"];
$priorities = ["LOW", "NORMAL", "HIGH", "URGENT"];

hrEnsureTables($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_ticket") {
        $category = $_POST["category"] ?? "employee_information_sheet";
        if (!isset($categories[$category])) {
            $category = "employee_information_sheet";
        }

        $requestBranch = $isBranchUser ? $branch : strtoupper(trim($_POST["request_branch"] ?? ""));
        if ($requestBranch === "") {
            $requestBranch = $isHrUser ? "HR" : $branch;
        }

        $requestedByName = trim($_POST["requested_by_name"] ?? $full_name);
        if ($requestedByName === "") {
            $requestedByName = $email;
        }

        $employeeName = trim($_POST["employee_name"] ?? "");
        $title = trim($_POST["title"] ?? "");
        $details = trim($_POST["details"] ?? "");
        $priority = strtoupper(trim($_POST["priority"] ?? "NORMAL"));

        if (!in_array($priority, $priorities, true)) {
            $priority = "NORMAL";
        }

        if ($title === "") {
            hrFlash("error", "Please enter a request title.");
            hrRedirect($isBranchUser ? "?mode=submit" : "?mode=requests&type=" . urlencode($category));
        }

        $ticketNo = "HR-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $requestType = $categories[$category];
        $status = "PENDING";

        try {
            $attachment = hrUploadAttachment("attachment", $ticketNo);
        } catch (Exception $e) {
            hrFlash("error", $e->getMessage());
            hrRedirect($isBranchUser ? "?mode=submit" : "?mode=requests&type=" . urlencode($category));
        }

        $attachmentPath = $attachment["path"];
        $attachmentName = $attachment["name"];
        $attachmentType = $attachment["type"];
        $attachmentSize = $attachment["size"];

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO hr_tickets
             (ticket_no, category, request_type, title, details, priority, status, created_by, created_by_email, request_branch, requested_by_name, employee_name, attachment_path, attachment_name, attachment_type, attachment_size)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "sssssssisssssssi",
            $ticketNo,
            $category,
            $requestType,
            $title,
            $details,
            $priority,
            $status,
            $user_id,
            $email,
            $requestBranch,
            $requestedByName,
            $employeeName,
            $attachmentPath,
            $attachmentName,
            $attachmentType,
            $attachmentSize
        );

        if (mysqli_stmt_execute($stmt)) {
            $ticket = hrGetTicket($conn, intval(mysqli_insert_id($conn)));
            hrLog($conn, $ticket, "CREATE_REQUEST", "HR request submitted.", "", $status, $user_id, $email, $role, $requestBranch);
            hrFlash("success", "HR request submitted successfully: " . $ticketNo);
        } else {
            if ($attachmentPath !== "") {
                $storedPath = __DIR__ . "/" . $attachmentPath;
                if (is_file($storedPath)) {
                    @unlink($storedPath);
                }
            }
            hrFlash("error", "Failed to submit HR request: " . mysqli_error($conn));
        }

        hrRedirect($isBranchUser ? "?mode=my_requests" : "?mode=requests&type=" . urlencode($category));
    }

    if ($action === "update_ticket" && $isHrUser) {
        $ticketId = intval($_POST["ticket_id"] ?? 0);
        $newStatus = strtoupper(trim($_POST["status"] ?? "PENDING"));
        $hrRemarks = trim($_POST["hr_remarks"] ?? "");

        if (!in_array($newStatus, $statuses, true)) {
            $newStatus = "PENDING";
        }

        $ticket = hrGetTicket($conn, $ticketId);
        if (!$ticket) {
            hrFlash("error", "HR request not found.");
            hrRedirect("?mode=requests&type=all");
        }

        $oldStatus = strtoupper($ticket["status"] ?? "PENDING");
        if (hrIsLockedStatus($oldStatus)) {
            hrFlash("error", "This HR request is already " . $oldStatus . " and can no longer be updated.");
            hrRedirect("?mode=requests&type=" . urlencode($_POST["return_type"] ?? "all") . "&ticket_id=" . $ticketId);
        }

        $resolvedAt = in_array($newStatus, ["APPROVED", "REJECTED", "COMPLETED"], true) ? date("Y-m-d H:i:s") : null;

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE hr_tickets
             SET status = ?, hr_remarks = ?, updated_by = ?, updated_by_email = ?, resolved_at = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssissi", $newStatus, $hrRemarks, $user_id, $email, $resolvedAt, $ticketId);

        if (mysqli_stmt_execute($stmt)) {
            $updatedTicket = hrGetTicket($conn, $ticketId);
            hrLog($conn, $updatedTicket, "UPDATE_STATUS", $hrRemarks, $oldStatus, $newStatus, $user_id, $email, $role, $branch);
            hrFlash("success", "HR request updated successfully.");
        } else {
            hrFlash("error", "Failed to update HR request: " . mysqli_error($conn));
        }

        hrRedirect("?mode=requests&type=" . urlencode($_POST["return_type"] ?? "all") . "&ticket_id=" . $ticketId);
    }
}

$mode = $_GET["mode"] ?? ($isBranchUser ? "submit" : "dashboard");
$type = $_GET["type"] ?? "all";

if ($type !== "all" && !isset($categories[$type])) {
    $type = "all";
}

if ($mode === "employees") {
    $type = "employee_information_sheet";
}

$branchModes = ["submit", "my_requests", "history"];
$hrModes = ["dashboard", "requests", "history", "employees", "submit"];

if ($isBranchUser && !in_array($mode, $branchModes, true)) {
    $mode = "submit";
}

if ($isHrUser && !$isBranchUser && !in_array($mode, $hrModes, true)) {
    $mode = "dashboard";
}

$selectedId = intval($_GET["ticket_id"] ?? 0);
$selectedTicket = $selectedId > 0 ? hrGetTicket($conn, $selectedId) : null;

if ($selectedTicket && !hrCanViewTicket($selectedTicket, $isHrUser, $isBranchUser, $branch, $user_id)) {
    $selectedTicket = null;
}

if ($isBranchUser) {
    $totalTickets = hrCountPrepared($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE request_branch = ? OR created_by = ?", "si", $branch, $user_id);
    $pendingTickets = hrCountPrepared($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE (request_branch = ? OR created_by = ?) AND status IN ('PENDING', 'IN_PROGRESS')", "si", $branch, $user_id);
    $approvedTickets = hrCountPrepared($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE (request_branch = ? OR created_by = ?) AND status = 'APPROVED'", "si", $branch, $user_id);
    $completedTickets = hrCountPrepared($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE (request_branch = ? OR created_by = ?) AND status = 'COMPLETED'", "si", $branch, $user_id);
    $ticketRows = hrRowsPrepared(
        $conn,
        "SELECT * FROM hr_tickets WHERE request_branch = ? OR created_by = ? ORDER BY updated_at DESC LIMIT 100",
        "si",
        $branch,
        $user_id
    );
} else {
    $totalTickets = hrCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets");
    $pendingTickets = hrCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status = 'PENDING'");
    $approvedTickets = hrCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status = 'APPROVED'");
    $completedTickets = hrCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status = 'COMPLETED'");

    if ($mode === "employees") {
        $ticketRows = hrRowsPrepared($conn, "SELECT * FROM hr_tickets WHERE category = ? ORDER BY updated_at DESC LIMIT 100", "s", $type);
    } elseif ($mode === "history") {
        $ticketRows = hrRows($conn, "SELECT * FROM hr_tickets WHERE status IN ('APPROVED', 'REJECTED', 'COMPLETED') ORDER BY updated_at DESC LIMIT 150");
    } elseif ($type !== "all") {
        $ticketRows = hrRowsPrepared($conn, "SELECT * FROM hr_tickets WHERE category = ? ORDER BY updated_at DESC LIMIT 100", "s", $type);
    } else {
        $ticketRows = hrRows($conn, "SELECT * FROM hr_tickets ORDER BY updated_at DESC LIMIT 100");
    }
}

$success = hrGetFlash("success");
$error = hrGetFlash("error");
$currentLabel = $type === "all" ? "All HR Requests" : $categories[$type];
$pageTitle = $isBranchUser ? "HR Request" : ($mode === "employees" ? "Employee Information Sheet" : "HR Requests");
$pageSubtitle = $isBranchUser
    ? "Submit and monitor HR requests from " . ($branch ?: "your branch") . "."
    : "Review branch HR requests and add HR remarks before final approval or completion.";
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
    <title><?php echo h($pageTitle); ?> | ORDESK</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; letter-spacing: normal; }
        body { margin: 0; background: #f4f7fb; color: #102a56; }
        .main { margin-left: 260px; padding: 30px; }
        .topbar, .card, .detail-panel { background: #fff; border-radius: 18px; padding: 24px; border: 1px solid #e1e8f7; box-shadow: 0 8px 25px rgba(15,35,80,0.06); margin-bottom: 18px; }
        .topbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .topbar h1 { margin: 0; color: #244a95; font-size: 32px; line-height: 1.15; }
        .topbar p { margin: 8px 0 0; color: #5b6b83; font-weight: 600; }
        .pill { display: inline-flex; align-items: center; gap: 6px; border-radius: 999px; padding: 7px 11px; font-size: 12px; font-weight: 900; background: #edf3ff; color: #244a95; white-space: nowrap; }
        .pill.green { background: #dcfce7; color: #027a48; }
        .pill.orange { background: #fff3d6; color: #a15c00; }
        .pill.red { background: #ffe4e6; color: #b42318; }
        .pill.blue { background: #e8f0ff; color: #244a95; }
        .stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
        .stat-card { background: #fff; border-radius: 16px; padding: 20px; border: 1px solid #e3eaf8; box-shadow: 0 8px 20px rgba(15,35,80,0.05); }
        .stat-card h3 { margin: 0 0 10px; color: #59667a; font-size: 13px; }
        .stat-card p { margin: 0; color: #244a95; font-size: 32px; font-weight: 900; }
        .tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 18px; }
        .tab { display: inline-flex; align-items: center; padding: 10px 13px; border-radius: 999px; border: 1px solid #d9e3fb; text-decoration: none; color: #244a95; background: #fff; font-weight: 900; font-size: 13px; }
        .tab.active { background: #2e5dbd; color: #fff; border-color: #2e5dbd; }
        .filter-card { background: #fff; border: 1px solid #e1e8f7; border-radius: 16px; padding: 16px; box-shadow: 0 8px 20px rgba(15,35,80,0.05); margin-bottom: 18px; }
        .filter-form { display: grid; grid-template-columns: minmax(240px, 360px) 150px 1fr; gap: 12px; align-items: end; }
        .filter-hint { color: #667085; font-size: 12px; font-weight: 800; align-self: center; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .form-grid.three { grid-template-columns: 1fr 1fr 170px; }
        label { display: block; font-size: 12px; font-weight: 900; margin-bottom: 6px; color: #344054; }
        input, select, textarea { width: 100%; padding: 12px; border: 1px solid #d5dce8; border-radius: 10px; outline: none; background: #fff; color: #17233c; }
        textarea { min-height: 105px; resize: vertical; }
        .btn { border: 0; border-radius: 10px; padding: 11px 15px; cursor: pointer; font-weight: 900; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-primary { background: #2e5dbd; color: #fff; }
        .btn-soft { background: #edf3ff; color: #244a95; }
        .btn-danger { background: #ef3340; color: #fff; }
        .message, .error { padding: 12px 14px; border-radius: 12px; margin-bottom: 14px; font-weight: 900; }
        .message { background: #e8f8ed; color: #147a32; }
        .error { background: #ffe5e5; color: #b00020; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #edf3ff; color: #244a95; text-align: left; padding: 13px; font-size: 12px; text-transform: uppercase; }
        td { padding: 13px; border-bottom: 1px solid #eef1f5; color: #334155; vertical-align: top; }
        small { color: #667085; font-weight: 700; }
        .empty { text-align: center; color: #667085; padding: 24px; font-weight: 900; }
        .section-title { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
        .section-title h2 { margin: 0; color: #244a95; }
        .detail-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
        .detail-box { background: #f8fbff; border: 1px solid #e3eaf8; border-radius: 12px; padding: 13px; }
        .detail-box label { margin-bottom: 4px; }
        .detail-box b { color: #17233c; }
        .note-box { background: #f8fbff; border: 1px solid #e3eaf8; border-radius: 12px; padding: 14px; margin-top: 12px; }
        .note-box p { margin: 7px 0 0; color: #334155; line-height: 1.5; }
        .locked-box { background: #ecfdf3; border-color: #bbf7d0; color: #027a48; }
        .locked-box b, .locked-box p { color: #027a48; }
        .hr-topline { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
        .hr-tabs { align-items: center; gap: 10px; }
        .hr-tabs .tab { min-height: 42px; border-radius: 10px; padding: 10px 15px; }
        .hr-tabs .tab.active { box-shadow: 0 8px 18px rgba(46,93,189,0.16); }
        .filter-card { padding: 14px; }
        .filter-form { grid-template-columns: minmax(220px, 360px) 150px minmax(180px, 1fr); }
        .form-section { margin-top: 14px; }
        .form-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .attachment-cell { min-width: 140px; }
        .attachment-name { display: block; max-width: 190px; margin-top: 6px; overflow: hidden; color: #5f6f86; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
        .attachment-inline { display: inline-flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .hr-request-table { min-width: 1040px; }
        .table-wrap .hr-request-table th:last-child,
        .table-wrap .hr-request-table td:last-child { text-align: right; }
        .request-actions { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; }
        .detail-panel { scroll-margin-top: 18px; }
        .detail-box { min-height: 76px; }
        .hr-update-grid { grid-template-columns: minmax(180px, 220px) minmax(0, 1fr); }
        @media (max-width: 980px) {
            .stats, .filter-form, .form-grid, .form-grid.three, .detail-grid, .hr-update-grid { grid-template-columns: 1fr; }
            .topbar { align-items: flex-start; flex-direction: column; }
        }
        @media (max-width: 760px) {
            .main { margin-left: 0; padding: 18px; }
            .topbar h1 { font-size: 26px; }
            table { min-width: 860px; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body class="hr-workspace">
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar hr-topline">
        <div>
            <h1><?php echo h($pageTitle); ?></h1>
            <p><?php echo h($pageSubtitle); ?> Logged in as <?php echo h($full_name ?: $email); ?>.</p>
        </div>
        <span class="pill blue"><?php echo h($isBranchUser ? ($branch ?: "BRANCH") : "HR"); ?></span>
    </div>

    <div class="stats">
        <div class="stat-card"><h3>Total Requests</h3><p><?php echo intval($totalTickets); ?></p></div>
        <div class="stat-card"><h3>Pending / Active</h3><p><?php echo intval($pendingTickets); ?></p></div>
        <div class="stat-card"><h3>Approved</h3><p><?php echo intval($approvedTickets); ?></p></div>
        <div class="stat-card"><h3>Completed</h3><p><?php echo intval($completedTickets); ?></p></div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if ($isBranchUser): ?>
        <div class="tabs hr-tabs">
            <a class="tab <?php echo $mode === "submit" ? "active" : ""; ?>" href="hr_ticketing.php?mode=submit">Submit HR Request</a>
            <a class="tab <?php echo $mode === "my_requests" ? "active" : ""; ?>" href="hr_ticketing.php?mode=my_requests">My HR Requests</a>
            <a class="tab <?php echo $mode === "history" ? "active" : ""; ?>" href="hr_ticketing.php?mode=history">History</a>
        </div>
    <?php else: ?>
        <div class="tabs hr-tabs">
            <a class="tab <?php echo $mode === "dashboard" ? "active" : ""; ?>" href="hr_ticketing.php?mode=dashboard">Dashboard</a>
            <a class="tab <?php echo $mode === "requests" && $type === "all" ? "active" : ""; ?>" href="hr_ticketing.php?mode=requests&type=all">All Requests</a>
            <a class="tab <?php echo $mode === "employees" ? "active" : ""; ?>" href="hr_ticketing.php?mode=employees">Employee Information Sheet</a>
            <a class="tab <?php echo $mode === "history" ? "active" : ""; ?>" href="hr_ticketing.php?mode=history">History</a>
        </div>

        <?php if ($mode !== "employees"): ?>
            <div class="filter-card">
                <form class="filter-form" method="GET">
                    <input type="hidden" name="mode" value="requests">
                    <div>
                        <label>Request Category</label>
                        <select name="type">
                            <option value="all" <?php echo $type === "all" ? "selected" : ""; ?>>All HR Requests</option>
                            <?php foreach ($categories as $key => $label): ?>
                                <option value="<?php echo h($key); ?>" <?php echo $type === $key ? "selected" : ""; ?>><?php echo h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary" type="submit">Apply Filter</button>
                    <span class="filter-hint"><?php echo h($currentLabel); ?> shown below.</span>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($mode === "submit" || ($isBranchUser && $mode === "submit")): ?>
        <div class="card">
            <div class="section-title">
                <h2>New HR Request</h2>
                <span class="pill blue"><?php echo h($branch ?: "BRANCH"); ?></span>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create_ticket">

                <div class="form-grid three">
                    <div>
                        <label>Request Type</label>
                        <select name="category" required>
                            <?php foreach ($categories as $key => $label): ?>
                                <option value="<?php echo h($key); ?>"><?php echo h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>Branch</label>
                        <?php if ($isBranchUser): ?>
                            <input type="text" value="<?php echo h($branch); ?>" readonly>
                        <?php else: ?>
                            <input type="text" name="request_branch" placeholder="Example: OFAR, OBIC, HR">
                        <?php endif; ?>
                    </div>
                    <div>
                        <label>Priority</label>
                        <select name="priority">
                            <?php foreach ($priorities as $priority): ?>
                                <option value="<?php echo h($priority); ?>" <?php echo $priority === "NORMAL" ? "selected" : ""; ?>><?php echo h($priority); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid form-section">
                    <div>
                        <label>Requested By</label>
                        <input type="text" name="requested_by_name" value="<?php echo h($full_name ?: $email); ?>">
                    </div>
                    <div>
                        <label>Employee Name</label>
                        <input type="text" name="employee_name" placeholder="Optional employee name">
                    </div>
                </div>

                <div class="form-section">
                    <label>Request Title</label>
                    <input type="text" name="title" placeholder="Example: SIL request for branch staff" required>
                </div>

                <div class="form-section">
                    <label>Details / Remarks</label>
                    <textarea name="details" placeholder="Write the request details, date needed, employee involved, and other remarks."></textarea>
                </div>

                <div class="form-section">
                    <label>Attachment / Photo</label>
                    <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
                    <small>Optional. Attach photo, PDF, Word, or Excel file as supporting proof when available.</small>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Submit HR Request</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="section-title">
            <h2><?php echo h($isBranchUser ? "My HR Requests" : $currentLabel); ?></h2>
            <?php if (!$isBranchUser): ?><span class="pill blue"><?php echo intval(count($ticketRows)); ?> visible</span><?php endif; ?>
        </div>
        <div class="table-wrap">
            <table class="hr-request-table">
                <thead>
                    <tr>
                        <th>Ticket No.</th>
                        <th>Request</th>
                        <th>Branch</th>
                        <th>Employee</th>
                        <th>Attachment</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($ticketRows) > 0): ?>
                        <?php foreach ($ticketRows as $ticket): ?>
                            <tr>
                                <td><b><?php echo h($ticket["ticket_no"]); ?></b><br><small><?php echo h($ticket["created_at"]); ?></small></td>
                                <td>
                                    <b><?php echo h($ticket["title"]); ?></b><br>
                                    <small><?php echo h($ticket["request_type"] ?: ($categories[$ticket["category"]] ?? $ticket["category"])); ?></small>
                                </td>
                                <td><?php echo h($ticket["request_branch"] ?: "-"); ?><br><small><?php echo h($ticket["requested_by_name"] ?: $ticket["created_by_email"]); ?></small></td>
                                <td><?php echo h($ticket["employee_name"] ?: "-"); ?></td>
                                <td class="attachment-cell">
                                    <?php if (!empty($ticket["attachment_path"])): ?>
                                        <a class="btn btn-soft" href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank">Open File</a><br>
                                        <small class="attachment-name"><?php echo h($ticket["attachment_name"] ?: "Attachment"); ?></small>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><span class="pill blue"><?php echo h($ticket["priority"]); ?></span></td>
                                <td><span class="pill <?php echo h(hrStatusClass($ticket["status"])); ?>"><?php echo h($ticket["status"]); ?></span></td>
                                <td><?php echo h($ticket["updated_at"]); ?></td>
                                <td>
                                    <div class="request-actions">
                                        <a class="btn btn-primary" href="hr_ticketing.php?mode=<?php echo h($mode); ?>&type=<?php echo h($type); ?>&ticket_id=<?php echo intval($ticket["id"]); ?>">View Details</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="empty">No HR requests found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($selectedTicket): ?>
        <div class="detail-panel">
            <div class="section-title">
                <div>
                    <h2>Request Details</h2>
                    <small><?php echo h($selectedTicket["ticket_no"]); ?></small>
                </div>
                <span class="pill <?php echo h(hrStatusClass($selectedTicket["status"])); ?>"><?php echo h($selectedTicket["status"]); ?></span>
            </div>

            <div class="detail-grid">
                <div class="detail-box"><label>Request Type</label><b><?php echo h($selectedTicket["request_type"] ?: ($categories[$selectedTicket["category"]] ?? $selectedTicket["category"])); ?></b></div>
                <div class="detail-box"><label>Branch</label><b><?php echo h($selectedTicket["request_branch"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Employee</label><b><?php echo h($selectedTicket["employee_name"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Requested By</label><b><?php echo h($selectedTicket["requested_by_name"] ?: $selectedTicket["created_by_email"]); ?></b></div>
                <div class="detail-box"><label>Priority</label><b><?php echo h($selectedTicket["priority"]); ?></b></div>
                <div class="detail-box"><label>Created</label><b><?php echo h($selectedTicket["created_at"]); ?></b></div>
            </div>

            <div class="note-box">
                <b><?php echo h($selectedTicket["title"]); ?></b>
                <p><?php echo nl2br(h($selectedTicket["details"] ?: "-")); ?></p>
            </div>

            <div class="note-box">
                <b>Attachment / Photo</b>
                <p>
                    <?php if (!empty($selectedTicket["attachment_path"])): ?>
                        <span class="attachment-inline">
                            <a class="btn btn-soft" href="<?php echo h($selectedTicket["attachment_path"]); ?>" target="_blank">Open Attachment</a>
                            <span class="attachment-name"><?php echo h($selectedTicket["attachment_name"] ?: "Attachment"); ?></span>
                        </span>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </p>
            </div>

            <div class="note-box">
                <b>HR Remarks</b>
                <p><?php echo nl2br(h($selectedTicket["hr_remarks"] ?: "-")); ?></p>
            </div>

            <?php if ($isHrUser && hrIsLockedStatus($selectedTicket["status"] ?? "")): ?>
                <div class="note-box locked-box">
                    <b>Request Locked</b>
                    <p>This request is already <?php echo h(strtoupper($selectedTicket["status"] ?? "")); ?>. Status and HR remarks can no longer be updated.</p>
                </div>
            <?php elseif ($isHrUser): ?>
                <div class="note-box">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="update_ticket">
                        <input type="hidden" name="ticket_id" value="<?php echo intval($selectedTicket["id"]); ?>">
                        <input type="hidden" name="return_type" value="<?php echo h($type); ?>">

                        <div class="form-grid hr-update-grid">
                            <div>
                                <label>Status</label>
                                <select name="status">
                                    <?php foreach ($statuses as $status): ?>
                                        <option value="<?php echo h($status); ?>" <?php echo strtoupper($selectedTicket["status"]) === $status ? "selected" : ""; ?>><?php echo h($status); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label>Updated By</label>
                                <input type="text" value="<?php echo h($full_name ?: $email); ?>" readonly>
                            </div>
                        </div>

                        <div class="form-section">
                            <label>HR Remarks / Reply</label>
                            <textarea name="hr_remarks"><?php echo h($selectedTicket["hr_remarks"] ?? ""); ?></textarea>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">Update HR Request</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
