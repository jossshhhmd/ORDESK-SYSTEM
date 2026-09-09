<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 222: Admin Office read-only notification target
PATCH 45: HR Inventory Request Page
- HR supply request page to Admin Office
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("HR_INVENTORY", "Only HR and Admin Office users can access HR inventory requests.");
ordesk_require_module_manage_on_post("HR_INVENTORY");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");

$isHrRequester = $role === "ADMIN" || (in_array($role, ["STAFF", "MANAGER"], true) && $department === "HR");
$isAdminOfficeViewer = in_array($role, ["STAFF", "MANAGER"], true) && $department === "ADMIN OFFICE";
if (!$isHrRequester && !$isAdminOfficeViewer) {
    ordesk_forbidden("Only HR and Admin Office users can access HR inventory requests.");
}

require_csrf_for_post();
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$isHrRequester) {
    ordesk_forbidden("Admin Office access is view-only for this legacy request page.");
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function hrInvEnsureColumn($conn, $columnName, $definition) {
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $check = mysqli_query($conn, "SHOW COLUMNS FROM department_inventory_requests LIKE '$safeColumn'");

    if ($check && mysqli_num_rows($check) === 0) {
        mysqli_query($conn, "ALTER TABLE department_inventory_requests ADD COLUMN " . $columnName . " " . $definition);
    }
}

function hrInvUploadAttachment($fieldName, $requestNo) {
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
        "Inventory request attachment"
    );

    if (!$fileInfo) {
        return [
            "path" => "",
            "name" => "",
            "type" => "",
            "size" => 0
        ];
    }

    $uploadDir = __DIR__ . "/uploads/hr_inventory";
    ordesk_ensure_upload_dir($uploadDir);

    $safeRequest = preg_replace("/[^A-Z0-9_-]/i", "_", $requestNo);
    $storedName = $safeRequest . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $storedName;

    if (!move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        throw new Exception("Failed to save inventory request attachment.");
    }

    return [
        "path" => "uploads/hr_inventory/" . $storedName,
        "name" => $fileInfo["original_name"],
        "type" => $fileInfo["mime"],
        "size" => intval($fileInfo["size"])
    ];
}

function flashHrInv($type, $message) {
    $_SESSION["hr_inv_" . $type] = $message;
}

function getFlashHrInv($type) {
    $key = "hr_inv_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS department_inventory_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_no VARCHAR(60) NOT NULL UNIQUE,
        requester_department VARCHAR(80) NOT NULL,
        target_department VARCHAR(80) NOT NULL,
        item_name VARCHAR(180) NOT NULL,
        quantity VARCHAR(40) NULL,
        purpose TEXT NULL,
        attachment_path VARCHAR(500) NULL,
        attachment_name VARCHAR(255) NULL,
        attachment_type VARCHAR(120) NULL,
        attachment_size INT NOT NULL DEFAULT 0,
        status VARCHAR(40) NOT NULL DEFAULT 'PENDING',
        created_by INT NULL,
        created_by_email VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_requester_department (requester_department),
        INDEX idx_target_department (target_department),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

hrInvEnsureColumn($conn, "attachment_path", "VARCHAR(500) NULL AFTER purpose");
hrInvEnsureColumn($conn, "attachment_name", "VARCHAR(255) NULL AFTER attachment_path");
hrInvEnsureColumn($conn, "attachment_type", "VARCHAR(120) NULL AFTER attachment_name");
hrInvEnsureColumn($conn, "attachment_size", "INT NOT NULL DEFAULT 0 AFTER attachment_type");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_request") {
        $item_name = trim($_POST["item_name"] ?? "");
        $quantity = trim($_POST["quantity"] ?? "");
        $purpose = trim($_POST["purpose"] ?? "");

        if ($item_name === "") {
            flashHrInv("error", "Please enter the supply/item name.");
            header("Location: hr_inventory_request.php");
            exit;
        }

        $requestNo = "HR-INV-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $requester = "HR";
        $target = "ADMIN OFFICE";

        try {
            $attachment = hrInvUploadAttachment("attachment", $requestNo);
        } catch (Exception $e) {
            flashHrInv("error", $e->getMessage());
            header("Location: hr_inventory_request.php");
            exit;
        }

        $attachmentPath = $attachment["path"];
        $attachmentName = $attachment["name"];
        $attachmentType = $attachment["type"];
        $attachmentSize = intval($attachment["size"]);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO department_inventory_requests
             (request_no, requester_department, target_department, item_name, quantity, purpose, attachment_path, attachment_name, attachment_type, attachment_size, status, created_by, created_by_email)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "sssssssssiis",
            $requestNo,
            $requester,
            $target,
            $item_name,
            $quantity,
            $purpose,
            $attachmentPath,
            $attachmentName,
            $attachmentType,
            $attachmentSize,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            flashHrInv("success", "Inventory request submitted to Admin Office: " . $requestNo);
        } else {
            flashHrInv("error", "Failed to submit request: " . mysqli_error($conn));
        }

        header("Location: hr_inventory_request.php");
        exit;
    }
}

$result = mysqli_query($conn, "SELECT * FROM department_inventory_requests WHERE requester_department = 'HR' ORDER BY created_at DESC LIMIT 50");
$requests = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $requests[] = $row;
    }
}

$success = getFlashHrInv("success");
$error = getFlashHrInv("error");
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
    <title>HR Inventory Request | Ocampo's Operations Hub</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; letter-spacing: normal; }
        body { margin: 0; background: #f4f7fb; color: #0b2453; }
        .main { margin-left: 260px; padding: 30px; }
        .topbar, .card { background: white; border-radius: 18px; padding: 24px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); border: 1px solid #e1e8f7; margin-bottom: 18px; }
        .topbar { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
        .topbar h1 { margin: 0; color: #244a95; font-size: 32px; }
        .topbar p { margin: 8px 0 0; color: #667085; font-weight: 600; }
        .form-grid { display: grid; grid-template-columns: 1fr 160px; gap: 12px; }
        label { display:block; font-size:12px; font-weight:800; margin-bottom:6px; color:#344054; }
        input, textarea { width:100%; padding:12px; border:1px solid #d5dce8; border-radius:10px; outline:none; }
        textarea { min-height:100px; resize:vertical; }
        .btn { border:none; border-radius:10px; padding:12px 16px; cursor:pointer; font-weight:800; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:8px; }
        .btn-primary { background:#2e5dbd; color:white; }
        .message { background:#e8f8ed; color:#147a32; padding:12px 14px; border-radius:12px; margin-bottom:14px; font-weight:800; }
        .error { background:#ffe5e5; color:#b00020; padding:12px 14px; border-radius:12px; margin-bottom:14px; font-weight:800; }
        table { width:100%; border-collapse:collapse; }
        th { background:#edf3ff; color:#244a95; text-align:left; padding:13px; font-size:12px; text-transform:uppercase; }
        td { padding:13px; border-bottom:1px solid #eef1f5; color:#334155; vertical-align:top; }
        small { color:#667085; font-weight:700; }
        .pill { display:inline-flex; align-items:center; padding:7px 11px; border-radius:999px; font-size:12px; font-weight:900; background:#edf3ff; color:#244a95; white-space:nowrap; }
        .empty { text-align:center; color:#667085; padding:24px; font-weight:800; }
        .section-title { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px; }
        .section-title h2 { margin:0; color:#244a95; }
        .form-section { margin-top:12px; }
        .form-actions { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-top:14px; }
        .inventory-table-wrap { overflow-x:auto; border:1px solid #e1e8f7; border-radius:12px; background:#fff; }
        .inventory-table { min-width:900px; }
        .attachment-cell { min-width:140px; }
        .attachment-name { display:block; max-width:190px; margin-top:6px; overflow:hidden; color:#5f6f86; font-weight:800; text-overflow:ellipsis; white-space:nowrap; }
        .request-purpose { color:#5f6f86; font-weight:700; line-height:1.45; }
        @media (max-width:760px){ .main{margin-left:0;padding:18px}.topbar{flex-direction:column}.topbar h1{font-size:26px}.form-grid{grid-template-columns:1fr} }
    </style>
</head>
<body class="hr-workspace hr-inventory-page">
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div>
            <h1>HR Inventory Request</h1>
            <p><?php echo $isHrRequester ? "Request HR supplies from Admin Office." : "View incoming HR inventory requests."; ?> Logged in as <?php echo h($full_name); ?>.</p>
        </div>
        <span class="pill"><?php echo $isHrRequester ? "HR" : "Admin Office · View Only"; ?></span>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if ($isHrRequester): ?>
    <div class="card">
        <div class="section-title">
            <h2>New Supply Request</h2>
            <span class="pill">Admin Office</span>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_request">

            <div class="form-grid">
                <div>
                    <label>Supply / Item Name</label>
                    <input type="text" name="item_name" placeholder="Example: Bond paper, folder, printer ink" required>
                </div>

                <div>
                    <label>Quantity</label>
                    <input type="text" name="quantity" placeholder="Optional">
                </div>
            </div>

            <div class="form-section">
                <label>Purpose / Remarks</label>
                <textarea name="purpose" placeholder="Reason for request or additional details..."></textarea>
            </div>

            <div class="form-section">
                <label>Attachment / Proof</label>
                <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
                <small>Optional. Attach photo, PDF, Word, or Excel file as supporting proof when available.</small>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Submit Request to Admin Office</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="section-title">
            <h2>Recent HR Inventory Requests</h2>
            <span class="pill"><?php echo intval(count($requests)); ?> visible</span>
        </div>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead>
                    <tr>
                        <th>Request No.</th>
                        <th>Item</th>
                        <th>Qty</th>
                        <th>Attachment</th>
                        <th>Target</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($requests) > 0): ?>
                        <?php foreach ($requests as $request): ?>
                            <tr<?php echo intval($_GET["request_id"] ?? 0) === intval($request["id"]) ? ' style="background:#fff8e8"' : ""; ?>>
                                <td><b><?php echo h($request["request_no"]); ?></b></td>
                                <td><?php echo h($request["item_name"]); ?><br><small class="request-purpose"><?php echo h($request["purpose"]); ?></small></td>
                                <td><?php echo h($request["quantity"] ?: "-"); ?></td>
                                <td class="attachment-cell">
                                    <?php if (!empty($request["attachment_path"])): ?>
                                        <a class="btn btn-light" href="<?php echo h($request["attachment_path"]); ?>" target="_blank">Open File</a><br>
                                        <small class="attachment-name"><?php echo h($request["attachment_name"] ?: "Attachment"); ?></small>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($request["target_department"]); ?></td>
                                <td><span class="pill"><?php echo h($request["status"]); ?></span></td>
                                <td><?php echo h($request["created_at"]); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="empty">No HR inventory requests yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
