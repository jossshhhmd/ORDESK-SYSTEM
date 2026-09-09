<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 61: Creatives Marketing Approval Workflow
ORDESK - Office Request & Dispatch System
- Branch marketing/material requests
- Creatives review, approve, dispatch, complete
- Branch receive and upload installation proof
- ORDESK standard UI
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("CREATIVES", "Only Creatives/Marketing and branch accounts can open Marketing Materials.");
ordesk_require_module_manage_on_post("CREATIVES");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

$is_admin = $role === "ADMIN";
$is_creatives = ($role === "STAFF" || $role === "MANAGER" || $role === "ADMIN") && ($department === "CREATIVES / MARKETING" || $department === "CREATIVE MARKETING / ONLINE" || $is_admin);
$is_branch = $role === "RETAIL" && $branch !== "";

if (!$is_creatives && !$is_branch) {
    ordesk_forbidden("Only Creatives/Marketing and branch accounts can open Marketing Materials.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function creativeFlash($type, $message) {
    $_SESSION["creative_" . $type] = $message;
}

function getCreativeFlash($type) {
    $key = "creative_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function tableExistsCreative($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function countCreative($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function countCreativePrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function fetchCreativeRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function fetchCreativePrepared($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getCreativeRequest($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM creative_requests WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function creativeStatusClass($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ["COMPLETED", "RECEIVED", "INSTALLED"], true)) return "green";
    if (in_array($status, ["MARKETING_REVIEW", "WITH_CREATIVES", "FOR_MARKETING_APPROVAL", "FOR_BRANCH_RECEIVE", "PENDING", "APPROVED", "FOR_DISPATCH", "IN_TRANSIT"], true)) return "blue";
    if (in_array($status, ["REVISION_TO_CREATIVES", "RETURNED", "FOR_CLARIFICATION"], true)) return "orange";
    if (in_array($status, ["REJECTED", "CANCELLED"], true)) return "red";
    return "gray";
}

function creativeDisplayStatus($status) {
    $status = strtoupper((string)$status);
    $labels = [
        "MARKETING_REVIEW" => "Marketing Review",
        "WITH_CREATIVES" => "With Creatives",
        "FOR_MARKETING_APPROVAL" => "For Marketing Approval",
        "REVISION_TO_CREATIVES" => "Revision to Creatives",
        "FOR_BRANCH_RECEIVE" => "For Branch Receive",
        "PENDING" => "Marketing Review",
        "APPROVED" => "Approved",
        "FOR_DISPATCH" => "For Branch Receive",
        "IN_TRANSIT" => "For Branch Receive",
        "RECEIVED" => "Received",
        "INSTALLED" => "Installed",
        "COMPLETED" => "Completed",
        "REJECTED" => "Rejected",
        "RETURNED" => "Returned",
        "CANCELLED" => "Cancelled"
    ];

    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function creativeDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y, h:i A", $ts) : $value;
}

function creativeUpload($fieldName, $label = "Creative attachment") {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        $label
    );

    if (!$fileInfo) {
        return ["", ""];
    }

    $uploadDir = __DIR__ . "/uploads/creatives";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "CREATIVE-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/creatives/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save " . strtolower($label) . ".");
}

function createCreativeTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS creative_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(70) NOT NULL UNIQUE,
            request_branch VARCHAR(30) NOT NULL,
            request_type VARCHAR(160) NULL,
            material_type VARCHAR(160) NULL,
            campaign VARCHAR(160) NULL,
            quantity VARCHAR(60) NULL,
            needed_date DATE NULL,
            display_area VARCHAR(160) NULL,
            description TEXT NULL,
            request_attachment_path VARCHAR(255) NULL,
            request_attachment_name VARCHAR(255) NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
            creative_remarks TEXT NULL,
            dispatch_note TEXT NULL,
            dispatch_attachment_path VARCHAR(255) NULL,
            dispatch_attachment_name VARCHAR(255) NULL,
            received_by VARCHAR(160) NULL,
            received_at DATETIME NULL,
            receive_proof_path VARCHAR(255) NULL,
            receive_proof_name VARCHAR(255) NULL,
            installation_note TEXT NULL,
            installation_proof_path VARCHAR(255) NULL,
            installation_proof_name VARCHAR(255) NULL,
            completed_at DATETIME NULL,
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_request_branch (request_branch),
            INDEX idx_status (status),
            INDEX idx_material_type (material_type),
            INDEX idx_campaign (campaign)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS creative_request_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NULL,
            request_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_request_id (request_id),
            INDEX idx_request_no (request_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS creative_material_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_type VARCHAR(160) NOT NULL UNIQUE,
            description TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS creative_campaigns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            campaign_name VARCHAR(160) NOT NULL UNIQUE,
            description TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $defaultMaterials = [
        ["Sintra", "Printed sintra board / signage material."],
        ["Poster", "Branch poster or printed visual."],
        ["Tarp", "Tarpaulin request."],
        ["Counter Card", "Small display card for counters."],
        ["Window Display", "Window display material."],
        ["Acrylic Display", "Acrylic or standee display material."],
        ["Digital Layout", "Digital design/layout request."],
        ["Others", "Other marketing or branch display material."]
    ];

    foreach ($defaultMaterials as $item) {
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO creative_material_types (material_type, description) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "ss", $item[0], $item[1]);
        mysqli_stmt_execute($stmt);
    }

    $defaultCampaigns = [
        ["General Branch Request", "Default request category."],
        ["Promo Display", "Promotion related display request."],
        ["Seasonal Campaign", "Seasonal or holiday marketing campaign."],
        ["New Collection", "New product/new collection display."],
        ["Repair / Replacement", "Replacement of old or damaged display material."]
    ];

    foreach ($defaultCampaigns as $item) {
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO creative_campaigns (campaign_name, description) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "ss", $item[0], $item[1]);
        mysqli_stmt_execute($stmt);
    }
}

function creativeLog($conn, $requestId, $requestNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO creative_request_logs (request_id, request_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "isssssis", $requestId, $requestNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
}

createCreativeTables($conn);

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];
$CREATIVE_STATUSES = ["MARKETING_REVIEW", "WITH_CREATIVES", "FOR_MARKETING_APPROVAL", "REVISION_TO_CREATIVES", "FOR_BRANCH_RECEIVE", "COMPLETED", "REJECTED", "CANCELLED", "PENDING", "APPROVED", "FOR_DISPATCH", "IN_TRANSIT", "RECEIVED", "INSTALLED", "RETURNED"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_request" && ($is_branch || $is_creatives)) {
        $request_branch = $is_branch ? $branch : strtoupper(trim($_POST["request_branch"] ?? ""));
        $request_type = trim($_POST["request_type"] ?? "");
        $material_type = trim($_POST["material_type"] ?? "");
        $campaign = trim($_POST["campaign"] ?? "");
        $quantity = trim($_POST["quantity"] ?? "");
        $needed_date = trim($_POST["needed_date"] ?? "");
        $display_area = trim($_POST["display_area"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if (!in_array($request_branch, $BRANCHES, true)) {
            creativeFlash("error", "Please select a valid branch.");
            header("Location: creatives.php?mode=submit");
            exit;
        }

        if ($material_type === "" && $description === "" && $request_type === "") {
            creativeFlash("error", "Please enter at least a material type, request type, or description.");
            header("Location: creatives.php?mode=submit");
            exit;
        }

        try {
            [$request_attachment_path, $request_attachment_name] = creativeUpload("request_attachment", "Creative request attachment");
        } catch (Exception $e) {
            creativeFlash("error", $e->getMessage());
            header("Location: creatives.php?mode=submit");
            exit;
        }

        $request_no = "MKT-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $status = "MARKETING_REVIEW";
        $needed_date_db = $needed_date !== "" ? $needed_date : null;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO creative_requests
            (request_no, request_branch, request_type, material_type, campaign, quantity, needed_date, display_area, description, request_attachment_path, request_attachment_name, status, created_by, created_by_email, updated_by, updated_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ssssssssssssisis",
            $request_no,
            $request_branch,
            $request_type,
            $material_type,
            $campaign,
            $quantity,
            $needed_date_db,
            $display_area,
            $description,
            $request_attachment_path,
            $request_attachment_name,
            $status,
            $user_id,
            $email,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $request_id = mysqli_insert_id($conn);
            creativeLog($conn, $request_id, $request_no, "BRANCH_REQUEST", "", $status, "Branch request submitted to Marketing for initial review.", $user_id, $email);
            creativeFlash("success", "Marketing request created successfully: " . $request_no);
        } else {
            creativeFlash("error", "Failed to create request: " . mysqli_error($conn));
        }

        header("Location: creatives.php?mode=" . ($is_branch ? "my_requests" : "branch_requests"));
        exit;
    }

    if ($action === "update_status" && $is_creatives) {
        $request_id = intval($_POST["request_id"] ?? 0);
        $next_status = strtoupper(trim($_POST["next_status"] ?? ""));
        $remarks = trim($_POST["remarks"] ?? "");

        if (!in_array($next_status, $CREATIVE_STATUSES, true)) {
            creativeFlash("error", "Invalid request status.");
            header("Location: creatives.php");
            exit;
        }

        $request = getCreativeRequest($conn, $request_id);
        if (!$request) {
            creativeFlash("error", "Request not found.");
            header("Location: creatives.php");
            exit;
        }

        try {
            [$dispatch_attachment_path, $dispatch_attachment_name] = creativeUpload("dispatch_attachment", "Creative dispatch attachment");
        } catch (Exception $e) {
            creativeFlash("error", $e->getMessage());
            header("Location: creatives.php?mode=dispatch&request_id=" . $request_id);
            exit;
        }
        $old_status = $request["status"];
        $completed_at = in_array($next_status, ["COMPLETED"], true) ? date("Y-m-d H:i:s") : null;

        if ($dispatch_attachment_path !== "") {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE creative_requests
                 SET status = ?, creative_remarks = CONCAT(COALESCE(creative_remarks,''), '\n', ?),
                     dispatch_note = ?,
                     dispatch_attachment_path = ?,
                     dispatch_attachment_name = ?,
                     completed_at = COALESCE(?, completed_at),
                     updated_by = ?,
                     updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssssssisi", $next_status, $remarks, $remarks, $dispatch_attachment_path, $dispatch_attachment_name, $completed_at, $user_id, $email, $request_id);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE creative_requests
                 SET status = ?, creative_remarks = CONCAT(COALESCE(creative_remarks,''), '\n', ?),
                     dispatch_note = COALESCE(NULLIF(?, ''), dispatch_note),
                     completed_at = COALESCE(?, completed_at),
                     updated_by = ?,
                     updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssssisi", $next_status, $remarks, $remarks, $completed_at, $user_id, $email, $request_id);
        }

        if (mysqli_stmt_execute($stmt)) {
            creativeLog($conn, $request_id, $request["request_no"], "UPDATE_STATUS", $old_status, $next_status, $remarks, $user_id, $email);
            creativeFlash("success", "Request status updated to " . creativeDisplayStatus($next_status) . ".");
        } else {
            creativeFlash("error", "Failed to update request: " . mysqli_error($conn));
        }

        header("Location: creatives.php?mode=dispatch&request_id=" . $request_id);
        exit;
    }

    if ($action === "branch_receive" && $is_branch) {
        $request_id = intval($_POST["request_id"] ?? 0);
        $received_by = trim($_POST["received_by"] ?? "");

        $request = getCreativeRequest($conn, $request_id);
        if (!$request || strtoupper($request["request_branch"]) !== $branch) {
            creativeFlash("error", "Marketing request not found for your branch.");
            header("Location: creatives.php?mode=for_receive");
            exit;
        }

        if (!in_array($request["status"], ["FOR_BRANCH_RECEIVE", "IN_TRANSIT", "FOR_DISPATCH"], true)) {
            creativeFlash("error", "This request is not ready for branch receive.");
            header("Location: creatives.php?mode=for_receive");
            exit;
        }

        if ($received_by === "") {
            creativeFlash("error", "Please enter the receiver name.");
            header("Location: creatives.php?mode=for_receive&request_id=" . $request_id);
            exit;
        }

        try {
            [$receive_proof_path, $receive_proof_name] = creativeUpload("receive_proof", "Receive proof");
        } catch (Exception $e) {
            creativeFlash("error", $e->getMessage());
            header("Location: creatives.php?mode=for_receive&request_id=" . $request_id);
            exit;
        }
        $old_status = $request["status"];
        $next_status = "COMPLETED";
        $received_at = date("Y-m-d H:i:s");

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE creative_requests
             SET status = ?, received_by = ?, received_at = ?, receive_proof_path = ?, receive_proof_name = ?, updated_by = ?, updated_by_email = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "sssssisi", $next_status, $received_by, $received_at, $receive_proof_path, $receive_proof_name, $user_id, $email, $request_id);

        if (mysqli_stmt_execute($stmt)) {
            creativeLog($conn, $request_id, $request["request_no"], "BRANCH_RECEIVE_COMPLETE", $old_status, $next_status, "Branch received the material. Completed by " . $received_by, $user_id, $email);
            creativeFlash("success", "Marketing material received and marked completed successfully.");
        } else {
            creativeFlash("error", "Failed to receive request: " . mysqli_error($conn));
        }

        header("Location: creatives.php?mode=for_receive&request_id=" . $request_id);
        exit;
    }

    if ($action === "branch_install" && $is_branch) {
        $request_id = intval($_POST["request_id"] ?? 0);
        $installation_note = trim($_POST["installation_note"] ?? "");

        $request = getCreativeRequest($conn, $request_id);
        if (!$request || strtoupper($request["request_branch"]) !== $branch) {
            creativeFlash("error", "Marketing request not found for your branch.");
            header("Location: creatives.php?mode=my_requests");
            exit;
        }

        if (!in_array($request["status"], ["RECEIVED"], true)) {
            creativeFlash("error", "Request must be received before submitting installation proof.");
            header("Location: creatives.php?mode=my_requests&request_id=" . $request_id);
            exit;
        }

        try {
            [$installation_proof_path, $installation_proof_name] = creativeUpload("installation_proof", "Installation proof");
        } catch (Exception $e) {
            creativeFlash("error", $e->getMessage());
            header("Location: creatives.php?mode=my_requests&request_id=" . $request_id);
            exit;
        }
        $old_status = $request["status"];
        $next_status = "INSTALLED";

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE creative_requests
             SET status = ?, installation_note = ?, installation_proof_path = ?, installation_proof_name = ?, updated_by = ?, updated_by_email = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssisi", $next_status, $installation_note, $installation_proof_path, $installation_proof_name, $user_id, $email, $request_id);

        if (mysqli_stmt_execute($stmt)) {
            creativeLog($conn, $request_id, $request["request_no"], "INSTALLATION_PROOF", $old_status, $next_status, $installation_note, $user_id, $email);
            creativeFlash("success", "Installation proof submitted successfully.");
        } else {
            creativeFlash("error", "Failed to submit installation proof: " . mysqli_error($conn));
        }

        header("Location: creatives.php?mode=completed&request_id=" . $request_id);
        exit;
    }

    if ($action === "add_masterlist" && $is_creatives) {
        $list_type = $_POST["list_type"] ?? "";

        if ($list_type === "material_type") {
            $material_type = trim($_POST["material_type_name"] ?? "");
            $description = trim($_POST["material_description"] ?? "");

            if ($material_type !== "") {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO creative_material_types (material_type, description) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $material_type, $description);
                mysqli_stmt_execute($stmt);
                creativeFlash("success", "Material type added or already exists.");
            }
        } elseif ($list_type === "campaign") {
            $campaign_name = trim($_POST["campaign_name"] ?? "");
            $description = trim($_POST["campaign_description"] ?? "");

            if ($campaign_name !== "") {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO creative_campaigns (campaign_name, description) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $campaign_name, $description);
                mysqli_stmt_execute($stmt);
                creativeFlash("success", "Campaign added or already exists.");
            }
        }

        header("Location: creatives.php?mode=masterlist");
        exit;
    }
}

$mode = $_GET["mode"] ?? ($is_branch ? "submit" : "dashboard");

if ($is_branch) {
    $allowedBranchModes = ["submit", "my_requests", "for_receive", "completed", "history"];
    if (!in_array($mode, $allowedBranchModes, true)) $mode = "submit";
} else {
    $allowedCreativeModes = ["dashboard", "branch_requests", "with_creatives", "marketing_approval", "branch_receive", "approved", "dispatch", "completed", "reports", "masterlist", "history"];
    if (!in_array($mode, $allowedCreativeModes, true)) $mode = "dashboard";
}

$selected_id = intval($_GET["request_id"] ?? 0);
$selectedRequest = $selected_id > 0 ? getCreativeRequest($conn, $selected_id) : null;
if ($selectedRequest && $is_branch && strtoupper($selectedRequest["request_branch"]) !== $branch) {
    $selectedRequest = null;
}

$materialTypes = fetchCreativeRows($conn, "SELECT * FROM creative_material_types WHERE status = 'ACTIVE' ORDER BY material_type ASC");
$campaigns = fetchCreativeRows($conn, "SELECT * FROM creative_campaigns WHERE status = 'ACTIVE' ORDER BY campaign_name ASC");

$success = getCreativeFlash("success");
$error = getCreativeFlash("error");

$totalCreative = $is_branch
    ? countCreativePrepared($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ?", "s", $branch)
    : countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests");

$pendingCreative = $is_branch
    ? countCreativePrepared($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ? AND status IN ('PENDING','RETURNED')", "s", $branch)
    : countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('MARKETING_REVIEW','PENDING')");

$dispatchCreative = $is_branch
    ? countCreativePrepared($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ? AND status = 'IN_TRANSIT'", "s", $branch)
    : countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('FOR_BRANCH_RECEIVE','FOR_DISPATCH','IN_TRANSIT')");

$completedCreative = $is_branch
    ? countCreativePrepared($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ? AND status IN ('RECEIVED','INSTALLED','COMPLETED')", "s", $branch)
    : countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('RECEIVED','INSTALLED','COMPLETED')");

$monthLabel = date("F Y");

function getCreativeList($conn, $mode, $is_branch, $branch) {
    if ($is_branch) {
        if ($mode === "for_receive") {
            return fetchCreativePrepared($conn, "SELECT * FROM creative_requests WHERE request_branch = ? AND status IN ('FOR_BRANCH_RECEIVE','IN_TRANSIT','FOR_DISPATCH') ORDER BY updated_at DESC", "s", $branch);
        }
        if ($mode === "completed") {
            return fetchCreativePrepared($conn, "SELECT * FROM creative_requests WHERE request_branch = ? AND status IN ('RECEIVED','INSTALLED','COMPLETED') ORDER BY updated_at DESC", "s", $branch);
        }
        return fetchCreativePrepared($conn, "SELECT * FROM creative_requests WHERE request_branch = ? ORDER BY updated_at DESC LIMIT 100", "s", $branch);
    }

    if ($mode === "branch_requests") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status IN ('MARKETING_REVIEW','PENDING') ORDER BY updated_at DESC");
    }
    if ($mode === "with_creatives") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status IN ('WITH_CREATIVES','REVISION_TO_CREATIVES','RETURNED') ORDER BY updated_at DESC");
    }
    if ($mode === "marketing_approval") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status = 'FOR_MARKETING_APPROVAL' ORDER BY updated_at DESC");
    }
    if ($mode === "approved") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status IN ('APPROVED','FOR_BRANCH_RECEIVE') ORDER BY updated_at DESC");
    }
    if ($mode === "branch_receive" || $mode === "dispatch") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status IN ('FOR_BRANCH_RECEIVE','FOR_DISPATCH','IN_TRANSIT') ORDER BY updated_at DESC");
    }
    if ($mode === "completed") {
        return fetchCreativeRows($conn, "SELECT * FROM creative_requests WHERE status IN ('COMPLETED','RECEIVED','INSTALLED') ORDER BY updated_at DESC");
    }

    return fetchCreativeRows($conn, "SELECT * FROM creative_requests ORDER BY updated_at DESC LIMIT 100");
}

$requestRows = in_array($mode, ["dashboard", "branch_requests", "with_creatives", "marketing_approval", "approved", "branch_receive", "dispatch", "completed", "my_requests", "for_receive"], true)
    ? getCreativeList($conn, $mode, $is_branch, $branch)
    : [];

$historyRows = $mode === "history"
    ? fetchCreativeRows($conn, "SELECT * FROM creative_request_logs ORDER BY created_at DESC LIMIT 150")
    : [];

if ($is_branch && $mode === "history") {
    $historyRows = fetchCreativePrepared(
        $conn,
        "SELECT l.* FROM creative_request_logs l
         JOIN creative_requests r ON r.id = l.request_id
         WHERE r.request_branch = ?
         ORDER BY l.created_at DESC LIMIT 150",
        "s",
        $branch
    );
}

function renderCreativeTabs($is_branch, $mode) {
    if ($is_branch) {
        $tabs = [
            "submit" => "Submit Request",
            "my_requests" => "My Requests",
            "for_receive" => "For Receive",
            "completed" => "Received / Completed",
            "history" => "History"
        ];
    } else {
        $tabs = [
            "dashboard" => "Dashboard",
            "branch_requests" => "Branch Requests",
            "with_creatives" => "With Creatives",
            "marketing_approval" => "Marketing Approval",
            "branch_receive" => "For Branch Receive",
            "completed" => "Completed",
            "reports" => "Reports",
            "masterlist" => "Masterlist",
            "history" => "History"
        ];
    }

    echo '<form method="GET" action="creatives.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:16px;box-shadow:0 8px 20px rgba(15,35,80,.05);margin-bottom:18px;">';
    echo '<div><label>View</label><select name="mode">';
    foreach ($tabs as $key => $label) {
        $selected = $mode === $key ? " selected" : "";
        echo '<option value="' . h($key) . '"' . $selected . '>' . h($label) . '</option>';
    }
    echo '</select></div>';
    echo '<button class="btn btn-primary" type="submit">Apply View</button>';
    echo '<span style="color:#667085;font-size:12px;font-weight:800;align-self:center;">' . h($tabs[$mode] ?? "Selected view") . ' shown below.</span>';
    echo '</form>';
}

function renderCreativeRequestForm($is_branch, $branch, $BRANCHES, $materialTypes, $campaigns) {
    ?>
    <div class="panel">
        <h2>Submit Marketing Request</h2>
        <p class="panel-sub">Request Sintra, signage, display materials, campaign collateral, or other branch marketing support.</p>

        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_request">

            <div class="form-grid">
                <?php if (!$is_branch): ?>
                    <div>
                        <label>Branch</label>
                        <select name="request_branch" required>
                            <option value="">Select Branch</option>
                            <?php foreach ($BRANCHES as $b): ?>
                                <option value="<?php echo h($b); ?>"><?php echo h($b); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div>
                        <label>Branch</label>
                        <input type="text" value="<?php echo h($branch); ?>" readonly>
                    </div>
                <?php endif; ?>

                <div>
                    <label>Request Type</label>
                    <input type="text" name="request_type" placeholder="Display, signage, promo, layout...">
                </div>

                <div>
                    <label>Material Type</label>
                    <select name="material_type">
                        <option value="">Select Material Type</option>
                        <?php foreach ($materialTypes as $material): ?>
                            <option value="<?php echo h($material["material_type"]); ?>"><?php echo h($material["material_type"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Campaign / Purpose</label>
                    <select name="campaign">
                        <option value="">Select Campaign</option>
                        <?php foreach ($campaigns as $campaign): ?>
                            <option value="<?php echo h($campaign["campaign_name"]); ?>"><?php echo h($campaign["campaign_name"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Quantity</label>
                    <input type="text" name="quantity" placeholder="Example: 2 pcs">
                </div>

                <div>
                    <label>Needed Date</label>
                    <input type="date" name="needed_date">
                </div>

                <div class="span-2">
                    <label>Display Area</label>
                    <input type="text" name="display_area" placeholder="Window display, counter, entrance, vault area...">
                </div>
            </div>

            <label>Description / Remarks</label>
            <textarea name="description" placeholder="Explain what the branch needs, size, location, purpose, or important notes..."></textarea>

            <label>Reference Photo / Attachment</label>
            <input type="file" name="request_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">

            <div class="button-row">
                <button class="btn btn-primary" type="submit">Submit Request</button>
            </div>
        </form>
    </div>
    <?php
}

function renderCreativeTable($rows, $is_branch) {
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Request No.</th>
                    <th>Status</th>
                    <th>Branch</th>
                    <th>Material</th>
                    <th>Campaign</th>
                    <th>Qty</th>
                    <th>Needed</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><b><?php echo h($row["request_no"]); ?></b></td>
                            <td><span class="pill <?php echo h(creativeStatusClass($row["status"])); ?>"><?php echo h(creativeDisplayStatus($row["status"])); ?></span></td>
                            <td><?php echo h($row["request_branch"]); ?></td>
                            <td><?php echo h($row["material_type"] ?: "-"); ?><br><small><?php echo h($row["request_type"] ?: ""); ?></small></td>
                            <td><?php echo h($row["campaign"] ?: "-"); ?></td>
                            <td><?php echo h($row["quantity"] ?: "-"); ?></td>
                            <td><?php echo h($row["needed_date"] ?: "-"); ?></td>
                            <td><?php echo h(creativeDate($row["updated_at"])); ?></td>
                            <td class="action-cell">
                                <div class="actions">
                                    <a class="btn btn-primary" href="creatives.php?mode=<?php echo h($_GET["mode"] ?? ($is_branch ? "my_requests" : "dashboard")); ?>&request_id=<?php echo intval($row["id"]); ?>">View Details</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="9" class="empty">No marketing requests found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderCreativeDetails($conn, $request, $is_creatives, $is_branch, $branch) {
    if (!$request) return;

    $logs = fetchCreativePrepared($conn, "SELECT * FROM creative_request_logs WHERE request_id = ? ORDER BY created_at DESC LIMIT 8", "i", intval($request["id"]));
    ?>
    <div class="panel">
        <div class="panel-head">
            <div>
                <h2>Marketing Request Details</h2>
                <p><?php echo h($request["request_no"]); ?> • <?php echo h($request["request_branch"]); ?></p>
            </div>
            <span class="pill <?php echo h(creativeStatusClass($request["status"])); ?>"><?php echo h(creativeDisplayStatus($request["status"])); ?></span>
        </div>

        <div class="details-grid">
            <div class="detail-box"><label>Branch</label><b><?php echo h($request["request_branch"]); ?></b></div>
            <div class="detail-box"><label>Request Type</label><b><?php echo h($request["request_type"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Material</label><b><?php echo h($request["material_type"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Campaign</label><b><?php echo h($request["campaign"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Quantity</label><b><?php echo h($request["quantity"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Needed Date</label><b><?php echo h($request["needed_date"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Display Area</label><b><?php echo h($request["display_area"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Created By</label><b><?php echo h($request["created_by_email"] ?: "-"); ?></b></div>
        </div>

        <div class="note-box">
            <b>Branch Request Details</b>
            <p><?php echo nl2br(h($request["description"] ?: "-")); ?></p>
        </div>

        <?php if (!empty($request["request_attachment_path"])): ?>
            <div class="note-box">
                <b>Reference Attachment</b>
                <p><a class="btn btn-light" href="<?php echo h($request["request_attachment_path"]); ?>" target="_blank">Open Reference</a> <?php echo h($request["request_attachment_name"]); ?></p>
            </div>
        <?php endif; ?>

        <div class="note-box">
            <b>Creatives Remarks</b>
            <p><?php echo nl2br(h(trim($request["creative_remarks"]) ?: "-")); ?></p>
        </div>

        <?php if (!empty($request["dispatch_note"]) || !empty($request["dispatch_attachment_path"])): ?>
            <div class="note-box">
                <b>Dispatch Details</b>
                <p><?php echo nl2br(h($request["dispatch_note"] ?: "-")); ?></p>
                <?php if (!empty($request["dispatch_attachment_path"])): ?>
                    <a class="btn btn-light" href="<?php echo h($request["dispatch_attachment_path"]); ?>" target="_blank">Open Dispatch Attachment</a>
                    <small><?php echo h($request["dispatch_attachment_name"]); ?></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($request["received_by"])): ?>
            <div class="note-box">
                <b>Branch Receive</b>
                <p>Received by: <b><?php echo h($request["received_by"]); ?></b><br>Date: <?php echo h(creativeDate($request["received_at"])); ?></p>
                <?php if (!empty($request["receive_proof_path"])): ?>
                    <a class="btn btn-light" href="<?php echo h($request["receive_proof_path"]); ?>" target="_blank">Open Receive Proof</a>
                    <small><?php echo h($request["receive_proof_name"]); ?></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($request["installation_note"]) || !empty($request["installation_proof_path"])): ?>
            <div class="note-box">
                <b>Installation Proof</b>
                <p><?php echo nl2br(h($request["installation_note"] ?: "-")); ?></p>
                <?php if (!empty($request["installation_proof_path"])): ?>
                    <a class="btn btn-light" href="<?php echo h($request["installation_proof_path"]); ?>" target="_blank">Open Installation Proof</a>
                    <small><?php echo h($request["installation_proof_name"]); ?></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($is_creatives): ?>
            <div class="form-card compact">
                <h3>Marketing / Creatives Workflow Action</h3>
                <form method="POST" enctype="multipart/form-data" class="action-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="request_id" value="<?php echo intval($request["id"]); ?>">

                    <div>
                        <label>Next Status</label>
                        <select name="next_status" required>
                            <option value="WITH_CREATIVES">Send to Creatives</option>
                            <option value="FOR_MARKETING_APPROVAL">Submit for Marketing Approval</option>
                            <option value="REVISION_TO_CREATIVES">Revision to Creatives</option>
                            <option value="FOR_BRANCH_RECEIVE">Marketing Approved / Send to Branch</option>
                            <option value="COMPLETED">Mark Completed</option>
                            <option value="REJECTED">Reject</option>
                            <option value="CANCELLED">Cancel</option>
                        </select>
                    </div>

                    <div>
                        <label>Remarks / Workflow Notes</label>
                        <input type="text" name="remarks" placeholder="Optional notes, approval remarks, revision details, or dispatch instruction">
                    </div>

                    <div>
                        <label>Attachment / Dispatch File</label>
                        <input type="file" name="dispatch_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
                        <small>Optional. Attach dispatch proof when available.</small>
                    </div>

                    <button class="btn btn-primary" type="submit">Update Request</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($is_branch && strtoupper($request["request_branch"]) === $branch && in_array($request["status"], ["FOR_BRANCH_RECEIVE", "IN_TRANSIT", "FOR_DISPATCH"], true)): ?>
            <div class="form-card compact">
                <h3>Receive Marketing Materials</h3>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="branch_receive">
                    <input type="hidden" name="request_id" value="<?php echo intval($request["id"]); ?>">

                    <label>Received By</label>
                    <input type="text" name="received_by" placeholder="Receiver name" required>

                    <label>Receive Proof / Attachment</label>
                    <input type="file" name="receive_proof" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">

                    <button class="btn btn-primary" type="submit">Confirm Receive</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($is_branch && strtoupper($request["request_branch"]) === $branch && $request["status"] === "RECEIVED"): ?>
            <div class="form-card compact">
                <h3>Submit Installation Proof</h3>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="branch_install">
                    <input type="hidden" name="request_id" value="<?php echo intval($request["id"]); ?>">

                    <label>Installation Notes</label>
                    <textarea name="installation_note" placeholder="Where installed, actual placement, or branch remarks..."></textarea>

                    <label>Installation Photo / Proof</label>
                    <input type="file" name="installation_proof" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">

                    <button class="btn btn-primary" type="submit">Submit Installation Proof</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (count($logs) > 0): ?>
            <h3 class="subheading">Recent Movements</h3>
            <?php foreach ($logs as $log): ?>
                <div class="response-card">
                    <b><?php echo h($log["action"]); ?></b>
                    <small><?php echo h(creativeDate($log["created_at"])); ?> • <?php echo h($log["user_email"]); ?></small>
                    <p><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?><br><?php echo nl2br(h($log["details"] ?: "")); ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}

function renderCreativeReports($conn) {
    $branchRows = fetchCreativeRows($conn, "SELECT request_branch, COUNT(*) AS total_count FROM creative_requests GROUP BY request_branch ORDER BY total_count DESC");
    $materialRows = fetchCreativeRows($conn, "SELECT material_type, COUNT(*) AS total_count FROM creative_requests WHERE material_type IS NOT NULL AND material_type <> '' GROUP BY material_type ORDER BY total_count DESC");
    $completedMonth = countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status = 'COMPLETED' AND YEAR(updated_at)=YEAR(CURDATE()) AND MONTH(updated_at)=MONTH(CURDATE())");
    $totalMonth = countCreative($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())");
    ?>
    <div class="cards">
        <div class="stat-card"><h3>This Month</h3><p><?php echo intval($totalMonth); ?></p><small>Total created requests</small></div>
        <div class="stat-card"><h3>Completed This Month</h3><p><?php echo intval($completedMonth); ?></p><small>Completed marketing requests</small></div>
        <div class="stat-card"><h3>Branches</h3><p><?php echo count($branchRows); ?></p><small>Branches with requests</small></div>
        <div class="stat-card"><h3>Material Types</h3><p><?php echo count($materialRows); ?></p><small>Materials requested</small></div>
    </div>

    <div class="report-grid">
        <div class="panel">
            <h2>Branch Summary</h2>
            <p class="panel-sub">Requests grouped by branch.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Branch</th><th>Requests</th></tr></thead>
                    <tbody>
                        <?php foreach ($branchRows as $row): ?>
                            <tr><td><b><?php echo h($row["request_branch"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (count($branchRows) === 0): ?><tr><td colspan="2" class="empty">No branch summary yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <h2>Materials Summary</h2>
            <p class="panel-sub">Requests grouped by material type.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Material</th><th>Requests</th></tr></thead>
                    <tbody>
                        <?php foreach ($materialRows as $row): ?>
                            <tr><td><b><?php echo h($row["material_type"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (count($materialRows) === 0): ?><tr><td colspan="2" class="empty">No material summary yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
}

function renderCreativeMasterlist($materialTypes, $campaigns) {
    ?>
    <div class="master-grid">
        <div class="panel">
            <h2>Material Types</h2>
            <form method="POST" class="mini-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_masterlist">
                <input type="hidden" name="list_type" value="material_type">
                <input name="material_type_name" placeholder="Material type" required>
                <input name="material_description" placeholder="Description">
                <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="mini-list">
                <?php foreach ($materialTypes as $material): ?><span><?php echo h($material["material_type"]); ?></span><?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <h2>Campaigns</h2>
            <form method="POST" class="mini-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_masterlist">
                <input type="hidden" name="list_type" value="campaign">
                <input name="campaign_name" placeholder="Campaign name" required>
                <input name="campaign_description" placeholder="Description">
                <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="mini-list">
                <?php foreach ($campaigns as $campaign): ?><span><?php echo h($campaign["campaign_name"]); ?></span><?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <h2>Branch Display Areas</h2>
            <p class="panel-sub">Suggested areas for branch requests. We can turn this into a separate masterlist later.</p>
            <div class="mini-list">
                <span>Window Display</span>
                <span>Counter</span>
                <span>Entrance</span>
                <span>Vault Area</span>
                <span>Promo Table</span>
            </div>
        </div>
    </div>
    <?php
}

function renderCreativeHistory($historyRows) {
    ?>
    <div class="panel">
        <h2>Marketing Request History</h2>
        <p class="panel-sub">Important movements for marketing requests and dispatch flow.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Request No.</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead>
                <tbody>
                    <?php foreach ($historyRows as $log): ?>
                        <tr>
                            <td><?php echo h(creativeDate($log["created_at"])); ?></td>
                            <td><b><?php echo h($log["request_no"]); ?></b></td>
                            <td><span class="pill gray"><?php echo h($log["action"]); ?></span></td>
                            <td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td>
                            <td><?php echo h($log["details"]); ?></td>
                            <td><?php echo h($log["user_email"]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($historyRows) === 0): ?><tr><td colspan="6" class="empty">No history logs yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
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
    <title>Marketing Materials | ORDESK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        * { box-sizing:border-box; font-family:Arial, sans-serif !important; letter-spacing:normal !important; }
        :root { --blue:#244a95; --blue2:#2e5dbd; --navy:#0b2453; --muted:#667085; --line:#e1e8f7; --soft:#f4f7fb; --card:#fff; }
        body { margin:0; background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%); color:#17233c; }
        .main { margin-left:260px; padding:30px; }
        .topbar {
            background:white; border:1px solid var(--line); border-radius:22px; padding:26px 28px;
            box-shadow:0 10px 30px rgba(0,0,0,.06); margin-bottom:18px;
            display:flex; justify-content:space-between; align-items:flex-start; gap:18px; flex-wrap:wrap;
        }
        .topbar h1 { margin:0; color:var(--blue); font-size:32px; font-weight:700; }
        .topbar p { margin:9px 0 0; color:var(--muted); font-weight:600; line-height:1.45; }
        .topbar-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        .cards { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:18px; }
        .stat-card, .panel, .form-card { background:white; border:1px solid var(--line); border-radius:20px; box-shadow:0 8px 25px rgba(0,0,0,.06); }
        .stat-card { padding:20px; min-height:120px; }
        .stat-card h3 { margin:0 0 12px; color:#344054; font-size:14px; font-weight:700; }
        .stat-card p { margin:0; color:var(--blue); font-size:28px; font-weight:800; }
        .stat-card small { display:block; margin-top:8px; color:var(--muted); font-size:12px; font-weight:600; }
        .marketing-kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:18px; }
        .marketing-kpi-card {
            background:#fff; border:1px solid rgba(225,232,247,.9); border-radius:18px; min-height:126px;
            padding:20px 22px; box-shadow:0 10px 28px rgba(15,35,80,.06); position:relative; overflow:hidden;
        }
        .marketing-kpi-card::after { content:""; position:absolute; right:-36px; top:-42px; width:104px; height:104px; border-radius:999px; background:rgba(46,93,189,.04); }
        .kpi-top { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:13px; position:relative; z-index:1; }
        .kpi-icon { width:34px; height:34px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; position:relative; }
        .icon-blue { background:#edf3ff; }
        .icon-blue::before { content:""; width:20px; height:20px; border-radius:7px; background:#244a95; box-shadow:0 7px 14px rgba(36,74,149,.22); }
        .icon-teal { background:#e9fbf8; }
        .icon-teal::before { content:""; width:22px; height:16px; border-radius:5px; background:#14b8a6; box-shadow:0 7px 14px rgba(20,184,166,.18); }
        .icon-orange { background:#fff4e8; }
        .icon-orange::before { content:""; width:0; height:0; border-left:12px solid transparent; border-right:12px solid transparent; border-bottom:24px solid #f97316; }
        .icon-green { background:#e9fbf3; }
        .icon-green::before { content:"✓"; width:23px; height:23px; border-radius:50%; background:#20c27a; color:white; font-size:17px; font-weight:900; display:flex; align-items:center; justify-content:center; }
        .live-pill { min-width:46px; height:25px; padding:0 12px; border-radius:999px; background:#eef3fb; color:#64748b; font-size:11px; font-weight:800; display:inline-flex; align-items:center; justify-content:center; }
        .kpi-value { color:#17233c; font-size:27px; font-weight:900; line-height:1.05; position:relative; z-index:1; }
        .kpi-label { color:#344054; font-size:13px; font-weight:900; margin-top:8px; position:relative; z-index:1; }
        .kpi-sub { color:#8a94a6; font-size:11px; font-weight:800; margin-top:4px; position:relative; z-index:1; }
        .panel { padding:24px; margin-bottom:18px; }
        .panel h2 { margin:0; color:var(--blue); font-size:22px; font-weight:700; }
        .panel h3, .form-card h3 { color:var(--blue); margin:0 0 12px; }
        .panel-sub { margin:8px 0 18px; color:var(--muted); font-weight:600; font-size:13px; line-height:1.4; }
        .tabs { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:18px; }
        .tab {
            padding:12px 16px; border-radius:14px; text-decoration:none; border:1px solid #dce7fa;
            background:white; color:var(--blue); font-weight:800; box-shadow:0 5px 15px rgba(0,0,0,.04);
        }
        .tab.active { background:linear-gradient(135deg,#2e5dbd,#244a95); color:white; border-color:transparent; }
        .pill { display:inline-flex; align-items:center; justify-content:center; padding:7px 11px; border-radius:999px; font-size:12px; font-weight:800; border:1px solid transparent; }
        .blue { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .green { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .orange { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#eef1f6; color:#334155; border-color:#dbe3ef; }
        .message, .error { border-radius:16px; padding:14px 18px; margin-bottom:16px; font-weight:800; border:1px solid transparent; }
        .message { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .error { background:#ffe5e5; color:#b00020; border-color:#ffcaca; }
        label { display:block; color:#344054; font-size:12px; font-weight:800; margin:14px 0 7px; }
        input, select, textarea { width:100%; border:1px solid #d5dce8; border-radius:12px; padding:12px 13px; outline:none; background:white; color:#111827; }
        textarea { min-height:95px; resize:vertical; }
        input:focus, select:focus, textarea:focus { border-color:#2e5dbd; box-shadow:0 0 0 3px rgba(46,93,189,.12); }
        .form-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; }
        .span-2 { grid-column:span 2; }
        .button-row, .actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:14px; }
        .btn {
            border:none; border-radius:12px; padding:11px 15px; cursor:pointer; font-weight:800; text-decoration:none;
            display:inline-flex; align-items:center; justify-content:center; gap:6px; white-space:nowrap; font-size:13px;
        }
        .btn-primary { background:linear-gradient(135deg,#2e5dbd,#244a95); color:white; }
        .btn-light { background:#eef3fb; color:#244a95; }
        .table-wrap { overflow-x:auto; border:1px solid #edf2ff; border-radius:16px; }
        table { width:100%; min-width:980px; border-collapse:collapse; }
        th { background:#edf3ff; color:var(--blue); text-align:left; padding:14px; font-size:12px; text-transform:uppercase; font-weight:800; }
        td { padding:14px; border-bottom:1px solid #eef1f5; color:#334155; font-size:13px; font-weight:600; vertical-align:top; }
        tr:nth-child(even) td { background:#fbfdff; }
        .empty { text-align:center; padding:28px; color:var(--muted); font-weight:800; }
        .panel-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:18px; }
        .panel-head p { margin:6px 0 0; color:var(--muted); font-weight:700; }
        .details-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:14px; }
        .detail-box { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; }
        .detail-box label { margin:0 0 6px; color:#667085; text-transform:uppercase; }
        .detail-box b { color:#0b2453; }
        .note-box { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; margin-top:12px; }
        .note-box b { color:var(--blue); }
        .note-box p { color:#334155; font-weight:600; line-height:1.45; margin:8px 0 0; }
        .form-card { padding:18px; margin-top:16px; }
        .compact textarea { min-height:86px; }
        .action-form { display:grid; grid-template-columns:210px 1fr 250px auto; gap:12px; align-items:end; }
        .response-card { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; margin-top:10px; }
        .response-card small { display:block; color:#667085; font-weight:700; margin-top:4px; }
        .response-card p { color:#334155; line-height:1.45; font-weight:600; }
        .subheading { margin-top:18px !important; }
        .master-grid, .report-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
        .report-grid { grid-template-columns:repeat(2,1fr); }
        .mini-form { display:grid; gap:10px; margin-top:14px; }
        .mini-list { display:flex; flex-wrap:wrap; gap:8px; margin-top:16px; }
        .mini-list span { background:#edf3ff; color:var(--blue); border:1px solid #dce7fa; border-radius:999px; padding:7px 10px; font-size:12px; font-weight:800; }
        @media (max-width:1200px) {
            .cards, .marketing-kpi-grid, .form-grid, .details-grid, .master-grid, .report-grid { grid-template-columns:repeat(2,1fr); }
            .action-form { grid-template-columns:1fr; }
        }
        @media (max-width:760px) {
            .main { margin-left:0; padding:18px; }
            .cards, .marketing-kpi-grid, .form-grid, .details-grid, .master-grid, .report-grid { grid-template-columns:1fr; }
            .span-2 { grid-column:span 1; }
            .topbar h1 { font-size:27px; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $is_branch ? h($branch . " Marketing Requests") : "Marketing Materials"; ?></h1>
            <p>
                <?php if ($is_branch): ?>
                    Submit branch display/material requests, receive dispatched items, and upload installation proof.
                <?php else: ?>
                    Manage branch requests, Sintra/signage distribution, dispatch monitoring, reports, and masterlists.
                <?php endif; ?>
            </p>
        </div>

        <div class="topbar-actions">
            <span class="pill blue"><?php echo $is_branch ? "BRANCH" : "CREATIVES"; ?></span>
            <span class="pill gray"><?php echo h($is_branch ? $branch : ($full_name ?: $email)); ?></span>
        </div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if (!$is_branch): ?>
        <div class="marketing-kpi-grid">
            <div class="marketing-kpi-card">
                <div class="kpi-top"><span class="kpi-icon icon-blue"></span><span class="live-pill">Live</span></div>
                <div class="kpi-value"><?php echo intval($totalCreative); ?></div>
                <div class="kpi-label">Total Requests</div>
                <div class="kpi-sub">All branches</div>
            </div>
            <div class="marketing-kpi-card">
                <div class="kpi-top"><span class="kpi-icon icon-orange"></span></div>
                <div class="kpi-value"><?php echo intval($pendingCreative); ?></div>
                <div class="kpi-label">Pending Review</div>
                <div class="kpi-sub">Needs Creatives action</div>
            </div>
            <div class="marketing-kpi-card">
                <div class="kpi-top"><span class="kpi-icon icon-teal"></span></div>
                <div class="kpi-value"><?php echo intval($dispatchCreative); ?></div>
                <div class="kpi-label">For Dispatch</div>
                <div class="kpi-sub">For branch receive</div>
            </div>
            <div class="marketing-kpi-card">
                <div class="kpi-top"><span class="kpi-icon icon-green"></span></div>
                <div class="kpi-value"><?php echo intval($completedCreative); ?></div>
                <div class="kpi-label">Received / Completed</div>
                <div class="kpi-sub"><?php echo h($monthLabel); ?></div>
            </div>
        </div>
    <?php else: ?>
        <div class="cards">
            <div class="stat-card"><h3>My Requests</h3><p><?php echo intval($totalCreative); ?></p><small>Connected to your branch.</small></div>
            <div class="stat-card"><h3>Pending</h3><p><?php echo intval($pendingCreative); ?></p><small>Waiting for Creatives review.</small></div>
            <div class="stat-card"><h3>For Receive</h3><p><?php echo intval($dispatchCreative); ?></p><small>Dispatched by Creatives.</small></div>
            <div class="stat-card"><h3>Received / Completed</h3><p><?php echo intval($completedCreative); ?></p><small>Received or installed records.</small></div>
        </div>
    <?php endif; ?>

    <?php renderCreativeTabs($is_branch, $mode); ?>

    <?php if ($is_branch && $mode === "submit"): ?>
        <?php renderCreativeRequestForm($is_branch, $branch, $BRANCHES, $materialTypes, $campaigns); ?>
    <?php elseif (!$is_branch && $mode === "reports"): ?>
        <?php renderCreativeReports($conn); ?>
    <?php elseif (!$is_branch && $mode === "masterlist"): ?>
        <?php renderCreativeMasterlist($materialTypes, $campaigns); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderCreativeHistory($historyRows); ?>
    <?php else: ?>
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2>
                        <?php
                            if ($mode === "branch_requests") echo "Branch Requests";
                            elseif ($mode === "with_creatives") echo "With Creatives";
                            elseif ($mode === "marketing_approval") echo "For Marketing Approval";
                            elseif ($mode === "approved") echo "Approved Requests";
                            elseif ($mode === "branch_receive") echo "For Branch Receive";
                            elseif ($mode === "dispatch") echo "Dispatch Monitoring";
                            elseif ($mode === "completed") echo "Completed Requests";
                            elseif ($mode === "my_requests") echo "My Marketing Requests";
                            elseif ($mode === "for_receive") echo "For Branch Receive";
                            else echo $is_branch ? "Marketing Requests" : "Marketing Dashboard Queue";
                        ?>
                    </h2>
                    <p>Clean list view based on your selected workspace.</p>
                </div>

                <a class="btn btn-primary" href="creatives.php?mode=<?php echo $is_branch ? "submit" : "branch_requests"; ?>"><?php echo $is_branch ? "+ Submit Request" : "View Branch Requests"; ?></a>
            </div>

            <?php renderCreativeTable($requestRows, $is_branch); ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedRequest): ?>
        <?php renderCreativeDetails($conn, $selectedRequest, $is_creatives, $is_branch, $branch); ?>
    <?php endif; ?>
</div>
</body>
</html>
