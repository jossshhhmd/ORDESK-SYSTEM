<?php
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 84: Protected Secure Storage View / Download
- Serves private department files only after session and role checks
- Allows inline image/PDF preview through the protected route
- Prevents direct path access and forces attachment download for other files
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";

ordesk_require_login();

$user_id = intval($_SESSION["user_id"]);
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");

function secureFileScopes() {
    return [
        "HR",
        "CREATIVES",
        "BILLING",
        "AUDIT",
        "ADMIN_OFFICE",
        "STOCK_CONTROL"
    ];
}

function secureFileUserScopes($role, $department) {
    if ($role === "ADMIN") {
        return secureFileScopes();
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

function secureFileDeny($statusCode = 404) {
    if ($statusCode === 403) {
        ordesk_forbidden("You are not allowed to open this protected file.");
    }

    ordesk_not_found("The protected file could not be found.");
}

function secureFileLog($conn, $fileId, $scope, $action, $details, $user_id, $email, $role, $department) {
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

function secureFileInlineMime($file, $targetPath) {
    $mime = strtolower(trim((string)($file["mime_type"] ?? "")));
    $extension = strtolower(pathinfo((string)($file["original_name"] ?? $targetPath), PATHINFO_EXTENSION));

    $fallback = [
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "png" => "image/png",
        "webp" => "image/webp",
        "pdf" => "application/pdf"
    ];

    if ($mime === "" && isset($fallback[$extension])) {
        $mime = $fallback[$extension];
    }

    $allowed = [
        "image/jpeg",
        "image/pjpeg",
        "image/png",
        "image/x-png",
        "image/webp",
        "application/pdf",
        "application/x-pdf"
    ];

    return in_array($mime, $allowed, true) ? $mime : "";
}

$fileId = intval($_GET["id"] ?? 0);
if ($fileId <= 0) {
    secureFileDeny(404);
}

$mode = strtolower(trim((string)($_GET["mode"] ?? "download")));
if (!in_array($mode, ["download", "view"], true)) {
    $mode = "download";
}

$allowedScopes = secureFileUserScopes($role, $department);
if (count($allowedScopes) === 0) {
    secureFileDeny(403);
}

$stmt = mysqli_prepare($conn, "SELECT * FROM department_files WHERE id = ? LIMIT 1");
if (!$stmt) {
    secureFileDeny(404);
}

mysqli_stmt_bind_param($stmt, "i", $fileId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$file = $result ? mysqli_fetch_assoc($result) : null;

if (!$file) {
    secureFileDeny(404);
}

$scope = strtoupper($file["storage_scope"] ?? "");
if (!in_array($scope, $allowedScopes, true)) {
    secureFileLog($conn, $fileId, $scope, "DENIED_DOWNLOAD", "Unauthorized download attempt.", $user_id, $email, $role, $department);
    secureFileDeny(403);
}

$baseDir = realpath(__DIR__ . "/private_storage");
if ($baseDir === false) {
    secureFileDeny(404);
}

$storedPath = str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $file["stored_path"] ?? "");
$targetPath = realpath($baseDir . DIRECTORY_SEPARATOR . $storedPath);
$basePrefix = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

if ($targetPath === false || stripos($targetPath, $basePrefix) !== 0 || !is_file($targetPath)) {
    secureFileLog($conn, $fileId, $scope, "MISSING_FILE", "Stored file path missing on disk.", $user_id, $email, $role, $department);
    secureFileDeny(404);
}

$downloadName = basename((string)($file["original_name"] ?? "secure-file"));
if ($downloadName === "" || $downloadName === "." || $downloadName === "..") {
    $downloadName = "secure-file";
}

if ($mode === "view") {
    $inlineMime = secureFileInlineMime($file, $targetPath);
    if ($inlineMime === "") {
        secureFileDeny(404);
    }

    secureFileLog($conn, $fileId, $scope, "VIEW_FILE", $downloadName . " viewed.", $user_id, $email, $role, $department);

    if (ob_get_level()) {
        ob_end_clean();
    }

    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");
    header("Content-Type: " . $inlineMime);
    header("Content-Disposition: inline; filename=\"" . addcslashes($downloadName, "\"\\") . "\"");
    header("Content-Length: " . filesize($targetPath));
    readfile($targetPath);
    exit;
}

secureFileLog($conn, $fileId, $scope, "DOWNLOAD_FILE", $downloadName . " downloaded.", $user_id, $email, $role, $department);

if (ob_get_level()) {
    ob_end_clean();
}

header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");
header("Content-Type: application/octet-stream");
header("Content-Disposition: attachment; filename=\"" . addcslashes($downloadName, "\"\\") . "\"");
header("Content-Length: " . filesize($targetPath));
readfile($targetPath);
exit;
?>
