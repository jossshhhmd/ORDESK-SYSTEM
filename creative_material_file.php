<?php
/*
Protected Creatives Materials proof view/download.
- Proof files are stored under private_storage and served only after access checks
- Creatives/Admin can view all proofs
- Branch users can view only proofs for their assigned branch material movements
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/creative_materials.php";

ordesk_require_login();

$userId = intval($_SESSION["user_id"]);
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

function cmf_deny($statusCode = 404) {
    if ($statusCode === 403) {
        ordesk_forbidden("You are not allowed to open this materials proof file.");
    }

    ordesk_not_found("The materials proof file could not be found.");
}

function cmf_inline_mime($mimeType, $originalName) {
    $type = creativeMaterialsProofType($mimeType, $originalName);
    if ($type === "") {
        return "";
    }

    $mime = strtolower(trim((string)$mimeType));
    $extension = strtolower(pathinfo((string)$originalName, PATHINFO_EXTENSION));
    $fallback = [
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "png" => "image/png",
        "webp" => "image/webp",
        "pdf" => "application/pdf"
    ];

    return $mime !== "" ? $mime : ($fallback[$extension] ?? "");
}

$recordId = intval($_GET["id"] ?? 0);
$type = strtolower(trim((string)($_GET["type"] ?? "")));
$mode = strtolower(trim((string)($_GET["mode"] ?? "download")));

if ($recordId <= 0 || !in_array($mode, ["view", "download"], true)) {
    cmf_deny(404);
}

creativeMaterialsEnsureTables($conn);

$canManage = creativeMaterialsCanManage($role, $department);
$isBranch = $role === "RETAIL" && $branch !== "";

if (!$canManage && !$isBranch) {
    cmf_deny(403);
}

$file = null;
$itemId = 0;
$dispatchId = 0;
$fileMap = [
    "dispatch" => ["dispatch_proof_original_name", "dispatch_proof_stored_path", "dispatch_proof_mime_type", "dispatch_proof_file_size"],
    "receive" => ["branch_receive_proof_original_name", "branch_receive_proof_stored_path", "branch_receive_proof_mime_type", "branch_receive_proof_file_size"],
    "return" => ["return_proof_original_name", "return_proof_stored_path", "return_proof_mime_type", "return_proof_file_size"],
    "return_receive" => ["return_receive_proof_original_name", "return_receive_proof_stored_path", "return_receive_proof_mime_type", "return_receive_proof_file_size"]
];

if ($type === "item") {
    $rows = creativeMaterialsRows(
        $conn,
        "SELECT i.*
         FROM creative_material_items i
         WHERE i.id = ?
           AND i.status = 'ACTIVE'
           AND (
                ? = 1 OR EXISTS (
                    SELECT 1
                    FROM creative_material_dispatches d
                    WHERE d.item_id = i.id
                      AND d.target_branch = ?
                      AND d.status <> 'CANCELLED'
                )
           )
         LIMIT 1",
        "iis",
        $recordId,
        $canManage ? 1 : 0,
        $branch
    );
    $row = $rows[0] ?? null;

    if ($row) {
        $itemId = intval($row["id"]);
        $file = [
            "original_name" => $row["proof_original_name"] ?? "",
            "stored_path" => $row["proof_stored_path"] ?? "",
            "mime_type" => $row["proof_mime_type"] ?? "",
            "file_size" => intval($row["proof_file_size"] ?? 0),
            "branch" => ""
        ];
    }
} elseif (isset($fileMap[$type])) {
    $cols = $fileMap[$type];
    $rows = creativeMaterialsRows(
        $conn,
        "SELECT d.*, i.item_name
         FROM creative_material_dispatches d
         INNER JOIN creative_material_items i ON i.id = d.item_id
         WHERE d.id = ?
           AND (? = 1 OR d.target_branch = ?)
         LIMIT 1",
        "iis",
        $recordId,
        $canManage ? 1 : 0,
        $branch
    );
    $row = $rows[0] ?? null;

    if ($row) {
        $itemId = intval($row["item_id"]);
        $dispatchId = intval($row["id"]);
        $file = [
            "original_name" => $row[$cols[0]] ?? "",
            "stored_path" => $row[$cols[1]] ?? "",
            "mime_type" => $row[$cols[2]] ?? "",
            "file_size" => intval($row[$cols[3]] ?? 0),
            "branch" => $row["target_branch"] ?? ""
        ];
    }
}

if (!$file || trim((string)$file["stored_path"]) === "" || trim((string)$file["original_name"]) === "") {
    cmf_deny(404);
}

$baseDir = realpath(__DIR__ . "/private_storage");
if ($baseDir === false) {
    cmf_deny(404);
}

$storedPath = str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $file["stored_path"]);
$targetPath = realpath($baseDir . DIRECTORY_SEPARATOR . $storedPath);
$basePrefix = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

if ($targetPath === false || stripos($targetPath, $basePrefix) !== 0 || !is_file($targetPath)) {
    creativeMaterialsLog($conn, $itemId, $dispatchId, "MISSING_PROOF", "Proof file missing on disk.", $file["branch"], $userId, $email, $role, $department);
    cmf_deny(404);
}

$downloadName = basename((string)$file["original_name"]);
if ($downloadName === "" || $downloadName === "." || $downloadName === "..") {
    $downloadName = "material-proof";
}

$action = $mode === "view" ? "VIEW_PROOF" : "DOWNLOAD_PROOF";
creativeMaterialsLog($conn, $itemId, $dispatchId, $action, $downloadName . " accessed.", $file["branch"], $userId, $email, $role, $department);

if (ob_get_level()) {
    ob_end_clean();
}

header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

if ($mode === "view") {
    $inlineMime = cmf_inline_mime($file["mime_type"], $downloadName);
    if ($inlineMime === "") {
        cmf_deny(404);
    }

    header("Content-Type: " . $inlineMime);
    header("Content-Disposition: inline; filename=\"" . addcslashes($downloadName, "\"\\") . "\"");
} else {
    header("Content-Type: application/octet-stream");
    header("Content-Disposition: attachment; filename=\"" . addcslashes($downloadName, "\"\\") . "\"");
}

header("Content-Length: " . filesize($targetPath));
readfile($targetPath);
exit;
?>
