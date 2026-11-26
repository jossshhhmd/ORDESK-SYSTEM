<?php
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 82: Secure Department File Storage
- Protected HR / Creatives department storage
- Files are served through secure_file.php after role checks
- Direct folder browsing and script execution are blocked
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("SECURE_STORAGE", "Your account does not have access to department storage.");
ordesk_require_module_manage_on_post("SECURE_STORAGE");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

require_once __DIR__ . "/helpers/creative_materials.php";

function storageScopes() {
    return [
        "HR" => "HR Secure Storage",
        "CREATIVES" => "Creatives Department Storage",
        "BILLING" => "Billing Department Storage",
        "AUDIT" => "Audit Department Storage",
        "ADMIN_OFFICE" => "Admin Office Department Storage",
        "STOCK_CONTROL" => "Stock Control Department Storage"
    ];
}

function userStorageScopes($role, $department) {
    if ($role === "ADMIN") {
        return array_keys(storageScopes());
    }

    if (($role === "STAFF" || $role === "MANAGER") && $department === "HR") {
        return ["HR"];
    }

    if (($role === "STAFF" || $role === "MANAGER") && in_array($department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true)) {
        return ["CREATIVES"];
    }

    if (($role === "STAFF" || $role === "MANAGER") && in_array($department, ["BILLING", "BILLING AND COLLECTION"], true)) {
        return ["BILLING"];
    }

    if (in_array(ordesk_effective_role($role), ["STAFF", "MANAGER"], true) && ($department === "AUDIT" || ordesk_parent_manager_covers(['AUDIT']))) { // V2.686: TC = MANAGER
        return ["AUDIT"];
    }

    if (($role === "STAFF" || $role === "MANAGER") && $department === "ADMIN OFFICE") {
        return ["ADMIN_OFFICE"];
    }

    if ((function_exists("ordesk_is_stock_team") && ordesk_is_stock_team()) || $role === "STOCK_CONTROL") {
        return ["STOCK_CONTROL"];
    }

    return [];
}

function storageCanAccessScope($scope, $allowedScopes) {
    return in_array($scope, $allowedScopes, true);
}

function storageFlash($type, $message) {
    $_SESSION["secure_storage_" . $type] = $message;
}

function storageGetFlash($type) {
    $key = "secure_storage_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function storageRedirect($query = "") {
    $target = "secure_storage.php";
    if ($query !== "") {
        $target .= $query;
    }

    header("Location: " . $target);
    exit;
}

function storageBaseDir() {
    return __DIR__ . "/private_storage";
}

function storageEnsurePrivateDir($scope = "") {
    $baseDir = storageBaseDir();
    if (!is_dir($baseDir)) {
        mkdir($baseDir, 0775, true);
    }

    if (!is_dir($baseDir) || !is_writable($baseDir)) {
        throw new Exception("Private storage folder is not writable.");
    }

    $htaccess = $baseDir . "/.htaccess";
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes\nRequire all denied\n<FilesMatch \".*\">\n    Require all denied\n</FilesMatch>\n", LOCK_EX);
    }

    if ($scope !== "") {
        $safeScope = preg_replace("/[^A-Z0-9_]/", "_", strtoupper($scope));
        $scopeDir = $baseDir . "/" . $safeScope;

        if (!is_dir($scopeDir)) {
            mkdir($scopeDir, 0775, true);
        }

        if (!is_dir($scopeDir) || !is_writable($scopeDir)) {
            throw new Exception("Private storage scope folder is not writable.");
        }

        return $scopeDir;
    }

    return $baseDir;
}

function storageEnsureTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS department_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            storage_scope VARCHAR(80) NOT NULL,
            file_title VARCHAR(180) NOT NULL,
            category VARCHAR(120) NULL,
            description TEXT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            stored_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NULL,
            file_size INT NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            uploaded_by INT NULL,
            uploaded_by_email VARCHAR(150) NULL,
            uploaded_by_name VARCHAR(160) NULL,
            uploaded_role VARCHAR(50) NULL,
            uploaded_department VARCHAR(120) NULL,
            archived_at DATETIME NULL,
            archived_by INT NULL,
            archived_by_email VARCHAR(150) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_storage_scope (storage_scope),
            INDEX idx_status (status),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS department_file_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file_id INT NULL,
            storage_scope VARCHAR(80) NULL,
            action VARCHAR(80) NOT NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            department VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_file_id (file_id),
            INDEX idx_storage_scope (storage_scope),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function storageLog($conn, $fileId, $scope, $action, $details, $user_id, $email, $role, $department) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO department_file_logs
         (file_id, storage_scope, action, details, user_id, user_email, role, department)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, "isssisss", $fileId, $scope, $action, $details, $user_id, $email, $role, $department);
    mysqli_stmt_execute($stmt);
}

function storageBindParams($stmt, $types, &$params) {
    if ($types === "") {
        return true;
    }

    $bindValues = [$types];
    foreach ($params as $key => &$value) {
        $bindValues[] = &$value;
    }

    return mysqli_stmt_bind_param($stmt, ...$bindValues);
}

function storageRowsPrepared($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return $rows;
    }

    if ($types !== "") {
        storageBindParams($stmt, $types, $params);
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

function storageCountPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return 0;
    }

    if ($types !== "") {
        storageBindParams($stmt, $types, $params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function storageSaveFile($fieldName, $scope) {
    if (empty($_FILES[$fieldName]) || trim((string)($_FILES[$fieldName]["name"] ?? "")) === "") {
        throw new Exception("Please choose a file to upload.");
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Storage file"
    );

    if (!$fileInfo) {
        throw new Exception("Please choose a file to upload.");
    }

    $scopeDir = storageEnsurePrivateDir($scope);
    $safeScope = preg_replace("/[^A-Z0-9_]/", "_", strtoupper($scope));
    $storedName = $safeScope . "-" . date("YmdHis") . "-" . bin2hex(random_bytes(5)) . "." . $fileInfo["extension"];
    $targetPath = $scopeDir . "/" . $storedName;

    if (!move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        throw new Exception("Failed to save secure storage file.");
    }

    return [
        "original_name" => $fileInfo["original_name"],
        "stored_name" => $storedName,
        "stored_path" => $safeScope . "/" . $storedName,
        "mime_type" => $fileInfo["mime"],
        "file_size" => intval($fileInfo["size"])
    ];
}

function storageFormatBytes($bytes) {
    $bytes = intval($bytes);
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . " MB";
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . " KB";
    return $bytes . " B";
}

function storagePreviewType($file) {
    $mime = strtolower(trim((string)($file["mime_type"] ?? "")));
    $extension = strtolower(pathinfo((string)($file["original_name"] ?? ""), PATHINFO_EXTENSION));

    if (strpos($mime, "image/") === 0 || in_array($extension, ["jpg", "jpeg", "png", "webp"], true)) {
        return "image";
    }

    if (in_array($mime, ["application/pdf", "application/x-pdf"], true) || $extension === "pdf") {
        return "pdf";
    }

    return "";
}

function storagePageTitle($role, $department, $selectedScope) {
    if ($role === "ADMIN") {
        return "Storage Management";
    }

    if ($role === "RETAIL" && $selectedScope === "CREATIVES") {
        return "Materials Inventory";
    }

    if ($department === "HR" && $selectedScope === "HR") {
        return "Secure Storage";
    }

    return "Department Storage";
}

function storagePageDescription($pageTitle, $selectedScopeLabel) {
    if ($pageTitle === "Storage Management") {
        return "Admin overview for department files. Files require login and role access.";
    }

    if ($pageTitle === "Materials Inventory") {
        return "Receive, track, and return Creatives materials assigned to your branch.";
    }

    if ($pageTitle === "Secure Storage") {
        return $selectedScopeLabel . " for confidential HR files. Files require login and role access.";
    }

    return $selectedScopeLabel . " for department files and shared office documents. Files require login and role access.";
}

$scopeLabels = storageScopes();
$fileAllowedScopes = userStorageScopes($role, $department);
$canUseCreativeMaterials = creativeMaterialsCanAccess($role, $department, $branch);
$allowedScopes = $fileAllowedScopes;

if ($canUseCreativeMaterials && !in_array("CREATIVES", $allowedScopes, true)) {
    $allowedScopes[] = "CREATIVES";
}

if (count($allowedScopes) === 0) {
    ordesk_forbidden("Your account does not have any available department storage scope.");
}

storageEnsureTables($conn);
storageEnsurePrivateDir();

$selectedScope = strtoupper(trim($_GET["scope"] ?? ($allowedScopes[0] ?? "")));
if (!storageCanAccessScope($selectedScope, $allowedScopes)) {
    $selectedScope = $allowedScopes[0];
}

$showCreativeMaterials = $selectedScope === "CREATIVES" && $canUseCreativeMaterials;
$hideGenericStorageForCreatives = $showCreativeMaterials && creativeMaterialsCanManage($role, $department) && $role !== "ADMIN";
$canUseFileStorage = storageCanAccessScope($selectedScope, $fileAllowedScopes) && !$hideGenericStorageForCreatives;

if ($showCreativeMaterials) {
    creativeMaterialsEnsureTables($conn);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if (strpos($action, "creative_material_") === 0) {
        if (!$showCreativeMaterials) {
            storageFlash("error", "Creatives materials inventory is not available for this account.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        creativeMaterialsHandlePost($conn, $action, $role, $department, $branch, $user_id, $email);
    }

    if ($action === "upload_file") {
        if (!$canUseFileStorage) {
            storageFlash("error", "File storage upload is not available for this view.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        $scope = strtoupper(trim($_POST["storage_scope"] ?? $selectedScope));
        if (!storageCanAccessScope($scope, $fileAllowedScopes)) {
            storageFlash("error", "You are not allowed to upload to this storage scope.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        $fileTitle = trim($_POST["file_title"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if ($fileTitle === "") {
            storageFlash("error", "Please enter a file title.");
            storageRedirect("?scope=" . urlencode($scope));
        }

        try {
            $saved = storageSaveFile("storage_file", $scope);
        } catch (Exception $e) {
            storageFlash("error", $e->getMessage());
            storageRedirect("?scope=" . urlencode($scope));
        }

        $originalName = $saved["original_name"];
        $storedName = $saved["stored_name"];
        $storedPath = $saved["stored_path"];
        $mimeType = $saved["mime_type"];
        $fileSize = intval($saved["file_size"]);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO department_files
             (storage_scope, file_title, category, description, original_name, stored_name, stored_path, mime_type, file_size, status, uploaded_by, uploaded_by_email, uploaded_by_name, uploaded_role, uploaded_department)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'ACTIVE', ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "ssssssssiissss",
            $scope,
            $fileTitle,
            $category,
            $description,
            $originalName,
            $storedName,
            $storedPath,
            $mimeType,
            $fileSize,
            $user_id,
            $email,
            $full_name,
            $role,
            $department
        );

        if (mysqli_stmt_execute($stmt)) {
            $fileId = intval(mysqli_insert_id($conn));
            storageLog($conn, $fileId, $scope, "UPLOAD_FILE", $fileTitle . " uploaded.", $user_id, $email, $role, $department);
            storageFlash("success", "File uploaded to storage.");
        } else {
            $storedFile = storageBaseDir() . "/" . $saved["stored_path"];
            if (is_file($storedFile)) {
                @unlink($storedFile);
            }
            storageFlash("error", "Failed to save file record: " . mysqli_error($conn));
        }

        storageRedirect("?scope=" . urlencode($scope));
    }

    if ($action === "archive_file") {
        if (!$canUseFileStorage) {
            storageFlash("error", "File storage actions are not available for this view.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        $fileId = intval($_POST["file_id"] ?? 0);
        $rows = storageRowsPrepared($conn, "SELECT * FROM department_files WHERE id = ? LIMIT 1", "i", $fileId);
        $file = $rows[0] ?? null;

        if (!$file || !storageCanAccessScope($file["storage_scope"], $allowedScopes)) {
            storageFlash("error", "File not found or access denied.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        if (!storageCanAccessScope($file["storage_scope"], $fileAllowedScopes)) {
            storageFlash("error", "File not found or access denied.");
            storageRedirect("?scope=" . urlencode($selectedScope));
        }

        if (($file["status"] ?? "") !== "ARCHIVED") {
            $archivedAt = date("Y-m-d H:i:s");
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE department_files
                 SET status = 'ARCHIVED', archived_at = ?, archived_by = ?, archived_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "sisi", $archivedAt, $user_id, $email, $fileId);

            if (mysqli_stmt_execute($stmt)) {
                storageLog($conn, $fileId, $file["storage_scope"], "ARCHIVE_FILE", $file["file_title"] . " archived.", $user_id, $email, $role, $department);
                storageFlash("success", "File archived.");
            } else {
                storageFlash("error", "Failed to archive file.");
            }
        }

        storageRedirect("?scope=" . urlencode($file["storage_scope"]));
    }
}

$search = trim($_GET["search"] ?? "");
$statusFilter = strtoupper(trim($_GET["status"] ?? "ACTIVE"));
if (!in_array($statusFilter, ["ACTIVE", "ARCHIVED", "ALL"], true)) {
    $statusFilter = "ACTIVE";
}

$files = [];
$totalActive = 0;
$totalArchived = 0;
$totalSize = 0;

if ($canUseFileStorage) {
    $where = ["storage_scope = ?"];
    $types = "s";
    $params = [$selectedScope];

    if ($statusFilter !== "ALL") {
        $where[] = "status = ?";
        $types .= "s";
        $params[] = $statusFilter;
    }

    if ($search !== "") {
        $where[] = "(file_title LIKE ? OR category LIKE ? OR description LIKE ? OR original_name LIKE ? OR uploaded_by_email LIKE ?)";
        $like = "%" . $search . "%";
        for ($i = 0; $i < 5; $i++) {
            $params[] = $like;
            $types .= "s";
        }
    }

    $whereSql = implode(" AND ", $where);
    $files = storageRowsPrepared($conn, "SELECT * FROM department_files WHERE $whereSql ORDER BY created_at DESC LIMIT 150", $types, ...$params);
    $totalActive = storageCountPrepared($conn, "SELECT COUNT(*) AS total FROM department_files WHERE storage_scope = ? AND status = 'ACTIVE'", "s", $selectedScope);
    $totalArchived = storageCountPrepared($conn, "SELECT COUNT(*) AS total FROM department_files WHERE storage_scope = ? AND status = 'ARCHIVED'", "s", $selectedScope);
    $totalSize = storageCountPrepared($conn, "SELECT COALESCE(SUM(file_size),0) AS total FROM department_files WHERE storage_scope = ? AND status = 'ACTIVE'", "s", $selectedScope);
}

$creativeMaterialData = $showCreativeMaterials ? creativeMaterialsLoadData($conn, $role, $department, $branch) : [];

$success = storageGetFlash("success");
$error = storageGetFlash("error");
$selectedScopeLabel = $scopeLabels[$selectedScope] ?? $selectedScope;
$pageTitle = storagePageTitle($role, $department, $selectedScope);
$pageDescription = storagePageDescription($pageTitle, $selectedScopeLabel);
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
        * { box-sizing: border-box; font-family: "Segoe UI Variable", "Segoe UI", Arial, sans-serif; letter-spacing: 0; }
        body { margin: 0; background: #f5f7fb; color: #172033; }
        .main { margin-left: 260px; padding: 30px; }
        .topbar, .card { background: #fff; border: 1px solid #dfe7f3; border-radius: 8px; padding: 24px; box-shadow: 0 14px 32px rgba(15, 23, 42, 0.065); margin-bottom: 18px; }
        .topbar { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .topbar h1 { margin: 0; color: #173f8f; font-size: 32px; line-height: 1.16; }
        .topbar p { margin: 8px 0 0; color: #5c6b82; font-weight: 650; }
        .stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; margin-bottom: 18px; }
        .stat-card { background: linear-gradient(180deg, #fff, #fbfdff); border: 1px solid #dfe7f3; border-radius: 8px; padding: 20px; box-shadow: 0 12px 26px rgba(15, 23, 42, 0.055); }
        .stat-card h3 { margin: 0 0 10px; color: #4c5f7a; font-size: 13px; }
        .stat-card p { margin: 0; color: #1f4fa4; font-size: 30px; font-weight: 850; }
        label { display: block; color: #344256; font-size: 12px; font-weight: 800; margin-bottom: 7px; }
        input, select, textarea { width: 100%; min-height: 42px; border: 1px solid #cfd9ea; border-radius: 8px; padding: 11px 12px; color: #172033; background: #fff; outline: none; }
        textarea { min-height: 92px; resize: vertical; }
        input:focus, select:focus, textarea:focus { border-color: #2f5fc7; box-shadow: 0 0 0 3px rgba(47,95,199,.13); }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .grid.three { grid-template-columns: 1fr 1fr 180px; }
        .btn { border: 0; border-radius: 8px; padding: 11px 15px; min-height: 40px; cursor: pointer; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
        .btn-primary { background: #2f5fc7; color: #fff; }
        .btn-soft { background: #edf3ff; color: #173f8f; border: 1px solid #d8e4fb; }
        .btn-view { background: #0f766e; color: #fff; }
        .btn-danger { background: #dc2f45; color: #fff; }
        .message, .error { border-radius: 8px; padding: 12px 14px; margin-bottom: 14px; font-weight: 800; }
        .message { background: #e8f8ed; color: #147a32; }
        .error { background: #ffe5e5; color: #b00020; }
        .pill { display: inline-flex; align-items: center; border-radius: 999px; padding: 7px 11px; font-size: 12px; font-weight: 850; background: #edf3ff; color: #173f8f; white-space: nowrap; }
        .pill.green { background: #dcfce7; color: #027a48; }
        .pill.gray { background: #eef1f6; color: #334155; }
        .filter-form { display: grid; grid-template-columns: 220px minmax(220px, 1fr) 160px 150px; gap: 12px; align-items: end; }
        .table-wrap { overflow-x: auto; border: 1px solid #dfe7f3; border-radius: 8px; background: #fff; }
        table { width: 100%; min-width: 1120px; border-collapse: collapse; }
        th { background: #edf3ff; color: #173f8f; text-align: left; padding: 13px; font-size: 12px; text-transform: uppercase; }
        td { padding: 13px; border-bottom: 1px solid #eef1f5; color: #253349; vertical-align: top; }
        tr:hover td { background: #f8fbff; }
        small { color: #5c6b82; font-weight: 650; line-height: 1.45; }
        .empty { text-align: center; color: #5c6b82; padding: 24px; font-weight: 800; }
        .file-title { color: #10233f; font-size: 15px; line-height: 1.35; }
        .file-name { color: #253349; line-height: 1.35; overflow-wrap: anywhere; }
        .action-cell { min-width: 230px; }
        .action-group { display: flex; flex-wrap: wrap; gap: 8px; align-items: stretch; max-width: 260px; }
        .action-group form { margin: 0; flex: 1 1 108px; }
        .action-group .btn { flex: 1 1 108px; width: 100%; min-height: 42px; padding: 10px 12px; white-space: nowrap; }
        <?php echo creativeMaterialsStyles(); ?>
        .preview-overlay[hidden] { display: none !important; }
        .preview-overlay { position: fixed; inset: 0; z-index: 3000; background: rgba(15, 23, 42, .62); padding: 28px; display: flex; align-items: center; justify-content: center; }
        .preview-modal { width: min(1040px, 96vw); max-height: 92vh; background: #fff; border-radius: 8px; border: 1px solid #dfe7f3; box-shadow: 0 30px 70px rgba(0,0,0,.28); display: flex; flex-direction: column; overflow: hidden; }
        .preview-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid #e8eef8; }
        .preview-head h3 { margin: 0; color: #173f8f; font-size: 18px; line-height: 1.25; overflow-wrap: anywhere; }
        .preview-close { width: 38px; height: 38px; border: 0; border-radius: 8px; background: #edf3ff; color: #173f8f; cursor: pointer; font-size: 22px; font-weight: 900; line-height: 1; }
        .preview-body { min-height: 420px; background: #f6f8fc; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .preview-body img { max-width: 100%; max-height: 72vh; border-radius: 6px; box-shadow: 0 12px 30px rgba(15,23,42,.16); background: #fff; }
        .preview-body iframe { width: 100%; height: 72vh; border: 0; border-radius: 6px; background: #fff; }
        @media (max-width: 980px) {
            .stats, .grid, .grid.three, .filter-form { grid-template-columns: 1fr; }
            .topbar { flex-direction: column; align-items: flex-start; }
        }
        @media (max-width: 760px) {
            .main { margin-left: 0; padding: 18px; }
            .topbar h1 { font-size: 26px; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo h($pageTitle); ?></h1>
            <p><?php echo h($pageDescription); ?></p>
        </div>
        <span class="pill"><?php echo h($selectedScope); ?></span>
    </div>

    <?php if ($canUseFileStorage): ?>
        <div class="stats">
            <div class="stat-card"><h3>Active Files</h3><p><?php echo intval($totalActive); ?></p></div>
            <div class="stat-card"><h3>Archived Files</h3><p><?php echo intval($totalArchived); ?></p></div>
            <div class="stat-card"><h3>Active Storage Size</h3><p><?php echo h(storageFormatBytes($totalSize)); ?></p></div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if ($showCreativeMaterials): ?>
        <?php creativeMaterialsRenderSection($creativeMaterialData, $role, $department, $branch); ?>
    <?php endif; ?>

    <?php if ($canUseFileStorage): ?>
    <div class="card">
        <h2 style="margin:0 0 14px;color:#173f8f;">Upload File</h2>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="upload_file">

            <div class="grid three">
                <div>
                    <label>Storage Scope</label>
                    <select name="storage_scope" required>
                        <?php foreach ($allowedScopes as $scope): ?>
                            <option value="<?php echo h($scope); ?>" <?php echo $selectedScope === $scope ? "selected" : ""; ?>><?php echo h($scopeLabels[$scope] ?? $scope); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>File Title</label>
                    <input type="text" name="file_title" placeholder="Example: Employee contract batch" required>
                </div>
                <div>
                    <label>Category</label>
                    <input type="text" name="category" placeholder="Optional">
                </div>
            </div>

            <div style="margin-top:14px;">
                <label>Description / Notes</label>
                <textarea name="description" placeholder="Optional notes about this file."></textarea>
            </div>

            <div class="grid" style="margin-top:14px;align-items:end;">
                <div>
                    <label>File Upload</label>
                    <input type="file" name="storage_file" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" required>
                    <small>Allowed: images, PDF, Word, and Excel files. Max 10MB.</small>
                </div>
                <button class="btn btn-primary" type="submit">Upload File</button>
            </div>
        </form>
    </div>

    <div class="card">
        <form class="filter-form" method="GET">
            <div>
                <label>Scope</label>
                <select name="scope">
                    <?php foreach ($allowedScopes as $scope): ?>
                        <option value="<?php echo h($scope); ?>" <?php echo $selectedScope === $scope ? "selected" : ""; ?>><?php echo h($scopeLabels[$scope] ?? $scope); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Search</label>
                <input type="text" name="search" value="<?php echo h($search); ?>" placeholder="Title, category, filename, uploader...">
            </div>
            <div>
                <label>Status</label>
                <select name="status">
                    <option value="ACTIVE" <?php echo $statusFilter === "ACTIVE" ? "selected" : ""; ?>>Active</option>
                    <option value="ARCHIVED" <?php echo $statusFilter === "ARCHIVED" ? "selected" : ""; ?>>Archived</option>
                    <option value="ALL" <?php echo $statusFilter === "ALL" ? "selected" : ""; ?>>All</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Apply Filter</button>
        </form>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;">
            <h2 style="margin:0;color:#173f8f;"><?php echo h($selectedScopeLabel); ?></h2>
            <span class="pill"><?php echo intval(count($files)); ?> visible</span>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Category</th>
                        <th>Original Name</th>
                        <th>Size</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($files) > 0): ?>
                        <?php foreach ($files as $file): ?>
                            <tr>
                                <td><b class="file-title"><?php echo h($file["file_title"]); ?></b><br><small><?php echo nl2br(h($file["description"] ?: "-")); ?></small></td>
                                <td><?php echo h($file["category"] ?: "-"); ?></td>
                                <td class="file-name"><?php echo h($file["original_name"]); ?></td>
                                <td><?php echo h(storageFormatBytes($file["file_size"])); ?></td>
                                <td><span class="pill <?php echo $file["status"] === "ACTIVE" ? "green" : "gray"; ?>"><?php echo h($file["status"]); ?></span></td>
                                <td><?php echo h($file["uploaded_by_name"] ?: $file["uploaded_by_email"]); ?><br><small><?php echo h($file["uploaded_by_email"]); ?></small></td>
                                <td><?php echo h($file["created_at"]); ?></td>
                                <td class="action-cell">
                                    <?php
                                        $previewType = storagePreviewType($file);
                                        $viewUrl = "secure_file.php?id=" . intval($file["id"]) . "&mode=view";
                                        $downloadUrl = "secure_file.php?id=" . intval($file["id"]);
                                    ?>
                                    <div class="action-group">
                                        <?php if ($previewType !== ""): ?>
                                            <button
                                                type="button"
                                                class="btn btn-view preview-btn"
                                                data-preview-url="<?php echo h($viewUrl); ?>"
                                                data-preview-type="<?php echo h($previewType); ?>"
                                                data-preview-title="<?php echo h($file["original_name"]); ?>"
                                            >View</button>
                                        <?php endif; ?>

                                        <a class="btn btn-soft" href="<?php echo h($downloadUrl); ?>">Download</a>

                                    <?php if ($file["status"] === "ACTIVE"): ?>
                                        <form method="POST" onsubmit="return confirm('Archive this secure file?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="archive_file">
                                            <input type="hidden" name="file_id" value="<?php echo intval($file["id"]); ?>">
                                            <button class="btn btn-light" type="submit">Archive</button>
                                        </form>
                                    <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="empty">No secure files found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="preview-overlay" id="storagePreviewModal" hidden>
    <div class="preview-modal" role="dialog" aria-modal="true" aria-labelledby="storagePreviewTitle">
        <div class="preview-head">
            <h3 id="storagePreviewTitle">File Preview</h3>
            <button type="button" class="preview-close" id="storagePreviewClose" aria-label="Close preview">&times;</button>
        </div>
        <div class="preview-body">
            <img id="storagePreviewImage" src="" alt="" hidden>
            <iframe id="storagePreviewFrame" src="" title="File preview" hidden></iframe>
        </div>
    </div>
</div>

<script>
(function() {
    const modal = document.getElementById("storagePreviewModal");
    const title = document.getElementById("storagePreviewTitle");
    const closeBtn = document.getElementById("storagePreviewClose");
    const image = document.getElementById("storagePreviewImage");
    const frame = document.getElementById("storagePreviewFrame");

    function closePreview() {
        modal.hidden = true;
        image.hidden = true;
        frame.hidden = true;
        image.removeAttribute("src");
        frame.removeAttribute("src");
        document.body.style.overflow = "";
    }

    document.addEventListener("click", function(event) {
        const button = event.target.closest(".preview-btn");
        if (!button) return;

        const previewType = button.dataset.previewType || "";
        const previewUrl = button.dataset.previewUrl || "";
        const previewTitle = button.dataset.previewTitle || "File Preview";

        if (previewUrl === "") return;

        title.textContent = previewTitle;
        image.hidden = true;
        frame.hidden = true;
        image.removeAttribute("src");
        frame.removeAttribute("src");

        if (previewType === "image") {
            image.src = previewUrl;
            image.alt = previewTitle;
            image.hidden = false;
        } else {
            frame.src = previewUrl;
            frame.hidden = false;
        }

        modal.hidden = false;
        document.body.style.overflow = "hidden";
    });

    closeBtn.addEventListener("click", closePreview);
    modal.addEventListener("click", function(event) {
        if (event.target === modal) {
            closePreview();
        }
    });
    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape" && !modal.hidden) {
            closePreview();
        }
    });
})();
</script>
</body>
</html>
