<?php
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 35: Display Asset For Receive + Multi Select Flow
- SM bulk creates stuchi/display assets with auto-generated codes
- SM bulk assigns selected assets to branch
- Branch users only see their own branch assets
- Branch can Pull Out / Return to SM
- SM receives returned stuchi back to storage
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";

ordesk_require_module_access("DISPLAY_ASSETS", "Only Stock Control and branch accounts can open Display Assets.");
ordesk_require_module_manage_on_post("DISPLAY_ASSETS");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");
$sc_tag_session = strtoupper($_SESSION["sc_tag"] ?? "");

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];
$SC_TAGS = ["SC1", "SC2", "SC3", "SC4"];

$canAccessDisplayAssets = $role === "ADMIN" || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : $role === "STOCK_CONTROL") || ($role === "RETAIL" && $branch !== "");
if (!$canAccessDisplayAssets) {
    ordesk_forbidden("Only Stock Control and branch accounts can open Display Assets.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectDisplayAssets($hash = "") {
    header("Location: display_assets.php" . $hash);
    exit;
}

function flashDisplay($type, $message) {
    $_SESSION["display_asset_flash_" . $type] = $message;
}

function getFlashDisplay($type) {
    $key = "display_asset_flash_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function isSmUser($role) {
    $role = strtoupper(trim((string)$role));
    $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));

    return $role === "ADMIN"
        || $role === "STOCK_CONTROL"
        || (in_array($role, ["STAFF", "MANAGER"], true)
            && in_array($department, ["STOCK MANAGEMENT", "STOCK CONTROL", "STOCK MANAGEMENT / STOCK CONTROL"], true));
}

function isBranchUser($role) {
    return $role === "RETAIL";
}

function ensureDisplayAssetTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS display_assets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            display_code VARCHAR(80) NOT NULL UNIQUE,
            base_code VARCHAR(20) NULL,
            sc_tag VARCHAR(20) NOT NULL,
            asset_type VARCHAR(80) NOT NULL DEFAULT 'STUCHI',
            status VARCHAR(40) NOT NULL DEFAULT 'IN_STORAGE',
            current_location VARCHAR(50) NOT NULL DEFAULT 'SM',
            assigned_branch VARCHAR(50) NULL,
            created_by INT NULL,
            created_by_email VARCHAR(150) NULL,
            assigned_by INT NULL,
            assigned_at DATETIME NULL,
            branch_received_by INT NULL,
            branch_received_at DATETIME NULL,
            return_requested_by INT NULL,
            return_requested_at DATETIME NULL,
            return_reason TEXT NULL,
            received_by INT NULL,
            received_at DATETIME NULL,
            deleted_by INT NULL,
            deleted_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_current_location (current_location),
            INDEX idx_assigned_branch (assigned_branch),
            INDEX idx_sc_tag (sc_tag)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS display_asset_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            asset_id INT NULL,
            display_code VARCHAR(80) NULL,
            action VARCHAR(80) NOT NULL,
            user_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            branch VARCHAR(50) NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_display_code (display_code),
            INDEX idx_action (action),
            INDEX idx_branch (branch)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $assetColumns = [
        "branch_received_by" => "ALTER TABLE display_assets ADD branch_received_by INT NULL AFTER assigned_at",
        "branch_received_at" => "ALTER TABLE display_assets ADD branch_received_at DATETIME NULL AFTER branch_received_by"
    ];

    foreach ($assetColumns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM display_assets LIKE '$safeColumn'");

        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }
}

function logDisplayAsset($conn, $assetId, $displayCode, $action, $details, $branchOverride = null) {
    $userEmail = $_SESSION["email"] ?? "";
    $role = $_SESSION["role"] ?? "";
    $branch = $branchOverride !== null ? $branchOverride : ($_SESSION["branch"] ?? "");

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO display_asset_logs (asset_id, display_code, action, user_email, role, branch, details)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) return;

    mysqli_stmt_bind_param($stmt, "issssss", $assetId, $displayCode, $action, $userEmail, $role, $branch, $details);
    mysqli_stmt_execute($stmt);
}

function randomBaseCode() {
    $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    $code = "";

    for ($i = 0; $i < 4; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }

    return $code;
}

function generateDisplayCode($conn, $scTag) {
    $prefix = "SM-" . $scTag . "-";

    for ($try = 0; $try < 80; $try++) {
        $base = randomBaseCode();
        $displayCode = $prefix . $base;

        $stmt = mysqli_prepare($conn, "SELECT id FROM display_assets WHERE display_code = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $displayCode);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (!$result || mysqli_num_rows($result) === 0) {
            return [$displayCode, $base];
        }
    }

    $fallback = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    return [$prefix . $fallback, $fallback];
}

function fetchDisplayRows($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) return $rows;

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

function countDisplayRows($conn, $sql, $types = "", ...$params) {
    $rows = fetchDisplayRows($conn, $sql, $types, ...$params);
    if (count($rows) === 0) return 0;
    return intval($rows[0]["total"] ?? 0);
}

function getDisplayAssetById($conn, $id) {
    $rows = fetchDisplayRows($conn, "SELECT * FROM display_assets WHERE id = ? LIMIT 1", "i", $id);
    return $rows[0] ?? null;
}

function canViewDisplayAsset($asset, $role, $branch) {
    if (!$asset) return false;

    if (isSmUser($role)) {
        return true;
    }

    if (isBranchUser($role)) {
        return (
            ($asset["assigned_branch"] ?? "") === $branch ||
            ($asset["current_location"] ?? "") === $branch
        );
    }

    return false;
}

function canPullOutAsset($asset, $role, $branch) {
    if (!isBranchUser($role)) return false;

    return $asset &&
        ($asset["status"] ?? "") === "IN_USE" &&
        ($asset["assigned_branch"] ?? "") === $branch &&
        ($asset["current_location"] ?? "") === $branch;
}

function canReceiveReturnAsset($asset, $role) {
    return isSmUser($role) && $asset && ($asset["status"] ?? "") === "FOR_RETURN";
}

function canAssignAsset($asset, $role) {
    return isSmUser($role) &&
        $asset &&
        ($asset["status"] ?? "") === "IN_STORAGE" &&
        ($asset["current_location"] ?? "") === "SM";
}

function canReceiveToBranchAsset($asset, $role, $branch) {
    return isBranchUser($role) &&
        $asset &&
        ($asset["status"] ?? "") === "FOR_RECEIVE" &&
        ($asset["assigned_branch"] ?? "") === $branch &&
        ($asset["current_location"] ?? "") === $branch;
}

function canDeleteAsset($asset, $role) {
    return isSmUser($role) &&
        $asset &&
        ($asset["status"] ?? "") === "IN_STORAGE" &&
        ($asset["current_location"] ?? "") === "SM";
}

function formatDisplayDate($dateValue) {
    if (empty($dateValue)) return "-";
    $ts = strtotime($dateValue);
    if (!$ts) return $dateValue;
    return date("M d, Y h:i A", $ts);
}

function displayLocationLabel($asset) {
    $status = $asset["status"] ?? "";
    $current = $asset["current_location"] ?? "";
    $assigned = $asset["assigned_branch"] ?? "";

    if ($status === "IN_STORAGE") {
        return "SM Storage";
    }

    if ($status === "FOR_RECEIVE") {
        return "For Receive by " . ($assigned ?: $current);
    }

    if ($status === "IN_USE") {
        return $assigned ?: $current;
    }

    if ($status === "FOR_RETURN") {
        return ($assigned ?: $current) . " → SM";
    }

    return $current ?: "-";
}

function statusClassDisplay($status) {
    if ($status === "IN_STORAGE") return "green";
    if ($status === "FOR_RECEIVE") return "purple";
    if ($status === "IN_USE") return "blue";
    if ($status === "FOR_RETURN") return "orange";
    if ($status === "DELETED") return "red";
    return "gray";
}

function filterDisplayAssets($rows, $search, $status, $branchFilter, $scTag) {
    $filtered = [];
    $searchUpper = strtoupper($search);

    foreach ($rows as $row) {
        $ok = true;

        if ($search !== "") {
            $haystack = strtoupper(
                ($row["display_code"] ?? "") . " " .
                ($row["asset_type"] ?? "") . " " .
                ($row["sc_tag"] ?? "") . " " .
                ($row["status"] ?? "") . " " .
                ($row["current_location"] ?? "") . " " .
                ($row["assigned_branch"] ?? "")
            );
            $ok = $ok && strpos($haystack, $searchUpper) !== false;
        }

        if ($status !== "") {
            $ok = $ok && (($row["status"] ?? "") === $status);
        }

        if ($branchFilter !== "") {
            $ok = $ok && (
                ($row["assigned_branch"] ?? "") === $branchFilter ||
                ($row["current_location"] ?? "") === $branchFilter
            );
        }

        if ($scTag !== "") {
            $ok = $ok && (($row["sc_tag"] ?? "") === $scTag);
        }

        if ($ok) {
            $filtered[] = $row;
        }
    }

    return $filtered;
}

ensureDisplayAssetTables($conn);

$success = getFlashDisplay("success");
$error = getFlashDisplay("error");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "bulk_create_assets") {
        if (!isSmUser($role)) {
            flashDisplay("error", "Only SM / Stock Control can create display assets.");
            redirectDisplayAssets();
        }

        $assetType = strtoupper(trim($_POST["asset_type"] ?? "STUCHI"));
        $scTag = strtoupper(trim($_POST["sc_tag"] ?? ""));
        $count = intval($_POST["asset_count"] ?? 0);

        if ($assetType === "") {
            $assetType = "STUCHI";
        }

        if (!in_array($scTag, ["SC1", "SC2", "SC3", "SC4"], true)) {
            flashDisplay("error", "Please select a valid SC tag.");
            redirectDisplayAssets();
        }

        if ($count <= 0 || $count > 100) {
            flashDisplay("error", "Bulk create count must be from 1 to 100.");
            redirectDisplayAssets();
        }

        $createdCodes = [];

        mysqli_begin_transaction($conn);

        try {
            for ($i = 0; $i < $count; $i++) {
                [$displayCode, $baseCode] = generateDisplayCode($conn, $scTag);

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO display_assets
                    (display_code, base_code, sc_tag, asset_type, status, current_location, assigned_branch, created_by, created_by_email)
                    VALUES (?, ?, ?, ?, 'IN_STORAGE', 'SM', NULL, ?, ?)"
                );

                mysqli_stmt_bind_param($stmt, "ssssis", $displayCode, $baseCode, $scTag, $assetType, $user_id, $email);

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed to create display asset: " . mysqli_error($conn));
                }

                $assetId = mysqli_insert_id($conn);
                $createdCodes[] = $displayCode;
                logDisplayAsset($conn, $assetId, $displayCode, "CREATE_ASSET", "Created display asset in SM storage.", "SM");
            }

            mysqli_commit($conn);
            flashDisplay("success", "Created " . count($createdCodes) . " display asset(s): " . implode(", ", $createdCodes));
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#storage");
    }

    if ($action === "bulk_assign_assets") {
        if (!isSmUser($role)) {
            flashDisplay("error", "Only SM / Stock Control can assign display assets.");
            redirectDisplayAssets();
        }

        $assetIds = $_POST["asset_ids"] ?? [];
        $targetBranch = strtoupper(trim($_POST["target_branch"] ?? ""));

        if (!is_array($assetIds) || count($assetIds) === 0) {
            flashDisplay("error", "Please select at least one IN_STORAGE display asset before assigning.");
            redirectDisplayAssets("#storage");
        }

        if (!in_array($targetBranch, ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"], true)) {
            flashDisplay("error", "Please select a valid branch.");
            redirectDisplayAssets("#storage");
        }

        $assigned = 0;

        mysqli_begin_transaction($conn);

        try {
            foreach ($assetIds as $rawId) {
                $assetId = intval($rawId);
                $asset = getDisplayAssetById($conn, $assetId);

                if (!$asset || !canAssignAsset($asset, $role)) {
                    continue;
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE display_assets
                     SET status = 'FOR_RECEIVE',
                         current_location = ?,
                         assigned_branch = ?,
                         assigned_by = ?,
                         assigned_at = NOW()
                     WHERE id = ?
                       AND status = 'IN_STORAGE'
                       AND current_location = 'SM'"
                );

                mysqli_stmt_bind_param($stmt, "ssii", $targetBranch, $targetBranch, $user_id, $assetId);

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed assigning " . $asset["display_code"]);
                }

                if (mysqli_stmt_affected_rows($stmt) > 0) {
                    logDisplayAsset($conn, $assetId, $asset["display_code"], "ASSIGN_TO_BRANCH", "Assigned display asset to " . $targetBranch . " and waiting for branch receive.", $targetBranch);
                    $assigned++;
                }
            }

            mysqli_commit($conn);

            if ($assigned > 0) {
                flashDisplay("success", "Bulk assign complete: " . $assigned . " display asset(s) sent to " . $targetBranch . " for branch receive.");
            } else {
                flashDisplay("error", "No eligible IN_STORAGE assets were assigned.");
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#storage");
    }

    if ($action === "bulk_receive_branch_assets") {
        if (!isBranchUser($role)) {
            flashDisplay("error", "Only branch users can receive assigned display assets.");
            redirectDisplayAssets("#forReceive");
        }

        $assetIds = $_POST["asset_ids"] ?? [];

        if (!is_array($assetIds) || count($assetIds) === 0) {
            flashDisplay("error", "Please select at least one display asset to receive.");
            redirectDisplayAssets("#forReceive");
        }

        $received = 0;

        mysqli_begin_transaction($conn);

        try {
            foreach ($assetIds as $rawId) {
                $assetId = intval($rawId);
                $asset = getDisplayAssetById($conn, $assetId);

                if (!$asset || !canReceiveToBranchAsset($asset, $role, $branch)) {
                    continue;
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE display_assets
                     SET status = 'IN_USE',
                         current_location = ?,
                         assigned_branch = ?,
                         branch_received_by = ?,
                         branch_received_at = NOW()
                     WHERE id = ?
                       AND status = 'FOR_RECEIVE'
                       AND assigned_branch = ?"
                );

                mysqli_stmt_bind_param($stmt, "ssiis", $branch, $branch, $user_id, $assetId, $branch);

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed receiving " . $asset["display_code"]);
                }

                if (mysqli_stmt_affected_rows($stmt) > 0) {
                    logDisplayAsset($conn, $assetId, $asset["display_code"], "RECEIVE_TO_BRANCH", "Branch received assigned display asset.", $branch);
                    $received++;
                }
            }

            mysqli_commit($conn);

            if ($received > 0) {
                flashDisplay("success", "Branch receive complete: " . $received . " display asset(s) moved to active branch assets.");
            } else {
                flashDisplay("error", "No eligible FOR_RECEIVE assets were received.");
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#forReceive");
    }

    if ($action === "receive_branch_asset") {
        if (!isBranchUser($role)) {
            flashDisplay("error", "Only branch users can receive assigned display assets.");
            redirectDisplayAssets("#forReceive");
        }

        $assetId = intval($_POST["asset_id"] ?? 0);
        $asset = getDisplayAssetById($conn, $assetId);

        if (!$asset || !canReceiveToBranchAsset($asset, $role, $branch)) {
            flashDisplay("error", "You cannot receive this display asset.");
            redirectDisplayAssets("#forReceive");
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE display_assets
             SET status = 'IN_USE',
                 current_location = ?,
                 assigned_branch = ?,
                 branch_received_by = ?,
                 branch_received_at = NOW()
             WHERE id = ?
               AND status = 'FOR_RECEIVE'
               AND assigned_branch = ?"
        );

        mysqli_stmt_bind_param($stmt, "ssiis", $branch, $branch, $user_id, $assetId, $branch);

        if (mysqli_stmt_execute($stmt)) {
            logDisplayAsset($conn, $assetId, $asset["display_code"], "RECEIVE_TO_BRANCH", "Branch received assigned display asset.", $branch);
            flashDisplay("success", "Display asset received by branch.");
        } else {
            flashDisplay("error", "Failed to receive display asset.");
        }

        redirectDisplayAssets("#forReceive");
    }

    if ($action === "bulk_pull_out_assets") {
        if (!isBranchUser($role)) {
            flashDisplay("error", "Only branch users can pull out display assets.");
            redirectDisplayAssets("#myAssets");
        }

        $assetIds = $_POST["asset_ids"] ?? [];
        $reason = trim($_POST["return_reason"] ?? "Branch pull out / return to SM");

        if (!is_array($assetIds) || count($assetIds) === 0) {
            flashDisplay("error", "Please select at least one display asset for pull out.");
            redirectDisplayAssets("#myAssets");
        }

        $pulled = 0;

        mysqli_begin_transaction($conn);

        try {
            foreach ($assetIds as $rawId) {
                $assetId = intval($rawId);
                $asset = getDisplayAssetById($conn, $assetId);

                if (!$asset || !canPullOutAsset($asset, $role, $branch)) {
                    continue;
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE display_assets
                     SET status = 'FOR_RETURN',
                         return_requested_by = ?,
                         return_requested_at = NOW(),
                         return_reason = ?
                     WHERE id = ?
                       AND status = 'IN_USE'
                       AND assigned_branch = ?"
                );

                mysqli_stmt_bind_param($stmt, "isis", $user_id, $reason, $assetId, $branch);

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed marking " . $asset["display_code"] . " for pull out.");
                }

                if (mysqli_stmt_affected_rows($stmt) > 0) {
                    logDisplayAsset($conn, $assetId, $asset["display_code"], "PULL_OUT_TO_SM", "Branch marked display asset for return to SM. Reason: " . ($reason ?: "-"), $branch);
                    $pulled++;
                }
            }

            mysqli_commit($conn);

            if ($pulled > 0) {
                flashDisplay("success", "Bulk pull out complete: " . $pulled . " display asset(s) sent to SM Return Queue.");
            } else {
                flashDisplay("error", "No eligible IN_USE assets were marked for pull out.");
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#myAssets");
    }

    if ($action === "bulk_receive_return_assets") {
        if (!isSmUser($role)) {
            flashDisplay("error", "Only SM / Stock Control can receive returned display assets.");
            redirectDisplayAssets("#returnQueue");
        }

        $assetIds = $_POST["asset_ids"] ?? [];

        if (!is_array($assetIds) || count($assetIds) === 0) {
            flashDisplay("error", "Please select at least one returned display asset to receive.");
            redirectDisplayAssets("#returnQueue");
        }

        $received = 0;

        mysqli_begin_transaction($conn);

        try {
            foreach ($assetIds as $rawId) {
                $assetId = intval($rawId);
                $asset = getDisplayAssetById($conn, $assetId);

                if (!$asset || !canReceiveReturnAsset($asset, $role)) {
                    continue;
                }

                $fromBranch = $asset["assigned_branch"] ?: $asset["current_location"];

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE display_assets
                     SET status = 'IN_STORAGE',
                         current_location = 'SM',
                         assigned_branch = NULL,
                         received_by = ?,
                         received_at = NOW(),
                         return_reason = NULL
                     WHERE id = ?
                       AND status = 'FOR_RETURN'"
                );

                mysqli_stmt_bind_param($stmt, "ii", $user_id, $assetId);

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed receiving " . $asset["display_code"] . " to SM.");
                }

                if (mysqli_stmt_affected_rows($stmt) > 0) {
                    logDisplayAsset($conn, $assetId, $asset["display_code"], "RECEIVE_RETURN_TO_SM", "SM received returned display asset from " . $fromBranch . ". Asset is reusable.", "SM");
                    $received++;
                }
            }

            mysqli_commit($conn);

            if ($received > 0) {
                flashDisplay("success", "SM receive complete: " . $received . " returned display asset(s) back to SM Storage.");
            } else {
                flashDisplay("error", "No eligible FOR_RETURN assets were received.");
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#returnQueue");
    }

    if ($action === "pull_out_asset") {
        $assetId = intval($_POST["asset_id"] ?? 0);
        $reason = trim($_POST["return_reason"] ?? "");

        $asset = getDisplayAssetById($conn, $assetId);

        if (!$asset || !canPullOutAsset($asset, $role, $branch)) {
            flashDisplay("error", "You cannot pull out this display asset.");
            redirectDisplayAssets("#myAssets");
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE display_assets
             SET status = 'FOR_RETURN',
                 return_requested_by = ?,
                 return_requested_at = NOW(),
                 return_reason = ?
             WHERE id = ?"
        );

        mysqli_stmt_bind_param($stmt, "isi", $user_id, $reason, $assetId);

        if (mysqli_stmt_execute($stmt)) {
            logDisplayAsset($conn, $assetId, $asset["display_code"], "PULL_OUT_TO_SM", "Branch marked display asset for return to SM. Reason: " . ($reason ?: "-"), $branch);
            flashDisplay("success", "Display asset moved to For Pull Out / Return Queue. SM will now see it for receiving.");
        } else {
            flashDisplay("error", "Failed to mark display asset for return.");
        }

        redirectDisplayAssets("#myAssets");
    }

    if ($action === "receive_return_asset") {
        if (!isSmUser($role)) {
            flashDisplay("error", "Only SM / Stock Control can receive returned display assets.");
            redirectDisplayAssets("#returnQueue");
        }

        $assetId = intval($_POST["asset_id"] ?? 0);
        $asset = getDisplayAssetById($conn, $assetId);

        if (!$asset || !canReceiveReturnAsset($asset, $role)) {
            flashDisplay("error", "This asset is not eligible for SM receive.");
            redirectDisplayAssets("#returnQueue");
        }

        $fromBranch = $asset["assigned_branch"] ?: $asset["current_location"];

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE display_assets
             SET status = 'IN_STORAGE',
                 current_location = 'SM',
                 assigned_branch = NULL,
                 received_by = ?,
                 received_at = NOW(),
                 return_reason = NULL
             WHERE id = ?"
        );

        mysqli_stmt_bind_param($stmt, "ii", $user_id, $assetId);

        if (mysqli_stmt_execute($stmt)) {
            logDisplayAsset($conn, $assetId, $asset["display_code"], "RECEIVE_RETURN_TO_SM", "SM received returned display asset from " . $fromBranch . ". Asset is reusable.", "SM");
            flashDisplay("success", "Display asset received back to SM storage and is now reusable.");
        } else {
            flashDisplay("error", "Failed to receive display asset to SM.");
        }

        redirectDisplayAssets("#returnQueue");
    }

    if ($action === "delete_asset") {
        if (!isSmUser($role)) {
            flashDisplay("error", "Only SM / Stock Control can delete wrong display asset records.");
            redirectDisplayAssets("#storage");
        }

        $assetId = intval($_POST["asset_id"] ?? 0);
        $asset = getDisplayAssetById($conn, $assetId);

        if (!$asset || !canDeleteAsset($asset, $role)) {
            flashDisplay("error", "Only IN_STORAGE assets inside SM can be deleted.");
            redirectDisplayAssets("#storage");
        }

        mysqli_begin_transaction($conn);

        try {
            logDisplayAsset($conn, $assetId, $asset["display_code"], "DELETE_ASSET", "Deleted wrong display asset record from SM storage.", "SM");

            $stmt = mysqli_prepare($conn, "DELETE FROM display_assets WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $assetId);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to delete display asset.");
            }

            mysqli_commit($conn);
            flashDisplay("success", "Display asset deleted successfully.");
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#storage");
    }
}

$search = trim($_GET["display_search"] ?? "");
$statusFilter = trim($_GET["status_filter"] ?? "");
$branchFilter = trim($_GET["branch_filter"] ?? "");
$scTagFilter = trim($_GET["sc_tag_filter"] ?? "");
$hasFilters = ($search !== "" || $statusFilter !== "" || $branchFilter !== "" || $scTagFilter !== "");

$assets = [];

if (isSmUser($role)) {
    $assets = fetchDisplayRows($conn, "SELECT * FROM display_assets ORDER BY updated_at DESC, id DESC");
} elseif (isBranchUser($role)) {
    $assets = fetchDisplayRows(
        $conn,
        "SELECT * FROM display_assets
         WHERE assigned_branch = ? OR current_location = ?
         ORDER BY updated_at DESC, id DESC",
        "ss",
        $branch,
        $branch
    );
}

$filteredAssets = filterDisplayAssets($assets, $search, $statusFilter, $branchFilter, $scTagFilter);

$smStorage = [];
$branchAssets = [];
$returnQueue = [];
$myForReceive = [];
$myAssets = [];
$myForReturn = [];

foreach ($filteredAssets as $asset) {
    if (($asset["status"] ?? "") === "IN_STORAGE" && ($asset["current_location"] ?? "") === "SM") {
        $smStorage[] = $asset;
    }

    if (in_array(($asset["status"] ?? ""), ["FOR_RECEIVE", "IN_USE"], true)) {
        $branchAssets[] = $asset;
    }

    if (($asset["status"] ?? "") === "FOR_RETURN") {
        $returnQueue[] = $asset;
    }

    if (isBranchUser($role) && ($asset["assigned_branch"] ?? "") === $branch && ($asset["status"] ?? "") === "FOR_RECEIVE") {
        $myForReceive[] = $asset;
    }

    if (isBranchUser($role) && ($asset["assigned_branch"] ?? "") === $branch && ($asset["status"] ?? "") === "IN_USE") {
        $myAssets[] = $asset;
    }

    if (isBranchUser($role) && ($asset["assigned_branch"] ?? "") === $branch && ($asset["status"] ?? "") === "FOR_RETURN") {
        $myForReturn[] = $asset;
    }
}

$branchGroups = [];
foreach ($BRANCHES as $b) {
    $branchGroups[$b] = [];
}
$branchGroups["OTHERS"] = [];

foreach ($branchAssets as $asset) {
    $assetBranch = $asset["assigned_branch"] ?: $asset["current_location"];

    if (isset($branchGroups[$assetBranch])) {
        $branchGroups[$assetBranch][] = $asset;
    } else {
        $branchGroups["OTHERS"][] = $asset;
    }
}

$returnGroups = [];
foreach ($BRANCHES as $b) {
    $returnGroups[$b] = [];
}
$returnGroups["OTHERS"] = [];

foreach ($returnQueue as $asset) {
    $assetBranch = $asset["assigned_branch"] ?: $asset["current_location"];

    if (isset($returnGroups[$assetBranch])) {
        $returnGroups[$assetBranch][] = $asset;
    } else {
        $returnGroups["OTHERS"][] = $asset;
    }
}

$totalAssets = count($assets);
$totalStorage = count(array_filter($assets, function ($asset) {
    return ($asset["status"] ?? "") === "IN_STORAGE" && ($asset["current_location"] ?? "") === "SM";
}));
$totalForReceive = count(array_filter($assets, function ($asset) {
    return ($asset["status"] ?? "") === "FOR_RECEIVE";
}));
$totalInUse = count(array_filter($assets, function ($asset) {
    return ($asset["status"] ?? "") === "IN_USE";
}));
$totalForReturn = count(array_filter($assets, function ($asset) {
    return ($asset["status"] ?? "") === "FOR_RETURN";
}));

$historyLogs = [];

if (isSmUser($role)) {
    $historyLogs = fetchDisplayRows($conn, "SELECT * FROM display_asset_logs ORDER BY created_at DESC LIMIT 100");
} elseif (isBranchUser($role)) {
    $historyLogs = fetchDisplayRows(
        $conn,
        "SELECT * FROM display_asset_logs WHERE branch = ? ORDER BY created_at DESC LIMIT 80",
        "s",
        $branch
    );
}

function renderDisplayAssetTable($rows, $emptyMessage, $mode, $role, $branch, $bulkFormId = '') {
    $showBulk = $bulkFormId !== "";
    $selectAllId = $showBulk ? ("selectAll_" . preg_replace("/[^A-Za-z0-9_]/", "_", $bulkFormId)) : "";
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <?php if ($showBulk): ?>
                        <th style="width:42px;">
                            <input type="checkbox" id="<?php echo h($selectAllId); ?>" class="select-all-assets" data-bulk-form="<?php echo h($bulkFormId); ?>">
                        </th>
                    <?php endif; ?>
                    <th>Display Code</th>
                    <th>Asset Info</th>
                    <th>Status</th>
                    <th>Location</th>
                    <th>Movement Date</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $asset): ?>
                        <?php
                            $canSelect = false;

                            if ($mode === "storage") {
                                $canSelect = canAssignAsset($asset, $role);
                            } elseif ($mode === "branchReceive") {
                                $canSelect = canReceiveToBranchAsset($asset, $role, $branch);
                            } elseif ($mode === "branch") {
                                $canSelect = canPullOutAsset($asset, $role, $branch);
                            } elseif ($mode === "return") {
                                $canSelect = canReceiveReturnAsset($asset, $role);
                            }
                        ?>
                        <tr>
                            <?php if ($showBulk): ?>
                                <td>
                                    <?php if ($canSelect): ?>
                                        <input
                                            type="checkbox"
                                            name="asset_ids[]"
                                            value="<?php echo intval($asset["id"]); ?>"
                                            class="asset-check"
                                            data-bulk-form="<?php echo h($bulkFormId); ?>"
                                            form="<?php echo h($bulkFormId); ?>"
                                        >
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

                            <td>
                                <div class="code-stack">
                                    <b><?php echo h($asset["display_code"]); ?></b>
                                    <small>Physical stuchi code</small>
                                </div>
                            </td>
                            <td>
                                <div class="asset-meta">
                                    <span class="pill gray"><?php echo h($asset["asset_type"]); ?></span>
                                    <span class="pill blue"><?php echo h($asset["sc_tag"]); ?></span>
                                </div>
                                <small>
                                    Created: <?php echo h(formatDisplayDate($asset["created_at"])); ?>
                                </small>
                            </td>
                            <td><span class="pill <?php echo statusClassDisplay($asset["status"]); ?>"><?php echo h($asset["status"]); ?></span></td>
                            <td>
                                <b><?php echo h(displayLocationLabel($asset)); ?></b><br>
                                <small>
                                    Current: <?php echo h($asset["current_location"] ?: "-"); ?>
                                    <?php if (!empty($asset["assigned_branch"])): ?>
                                        / Assigned: <?php echo h($asset["assigned_branch"]); ?>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <?php if ($asset["status"] === "FOR_RECEIVE"): ?>
                                    <?php echo h(formatDisplayDate($asset["assigned_at"] ?: $asset["updated_at"])); ?>
                                    <br><small>Waiting branch receive</small>
                                <?php elseif ($asset["status"] === "IN_USE"): ?>
                                    <?php echo h(formatDisplayDate($asset["branch_received_at"] ?: $asset["assigned_at"] ?: $asset["updated_at"])); ?>
                                    <br><small>Received by branch</small>
                                <?php elseif ($asset["status"] === "FOR_RETURN"): ?>
                                    <?php echo h(formatDisplayDate($asset["return_requested_at"] ?: $asset["updated_at"])); ?>
                                    <br><small>For pull out</small>
                                <?php elseif ($asset["status"] === "IN_STORAGE" && !empty($asset["received_at"])): ?>
                                    <?php echo h(formatDisplayDate($asset["received_at"])); ?>
                                    <br><small>Received back by SM</small>
                                <?php else: ?>
                                    <?php echo h(formatDisplayDate($asset["updated_at"])); ?>
                                    <br><small>Last updated</small>
                                <?php endif; ?>
                            </td>
                            <td class="action-cell">
                                <div class="actions">
                                    <?php if ($mode === "branchReceive" && canReceiveToBranchAsset($asset, $role, $branch)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Receive this assigned stuchi/display asset?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="receive_branch_asset">
                                            <input type="hidden" name="asset_id" value="<?php echo intval($asset["id"]); ?>">
                                            <button type="submit" class="btn btn-success">Receive</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($mode === "branch" && canPullOutAsset($asset, $role, $branch)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Mark this stuchi/display asset for pull out and return to SM?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="pull_out_asset">
                                            <input type="hidden" name="asset_id" value="<?php echo intval($asset["id"]); ?>">
                                            <input type="hidden" name="return_reason" value="Branch pull out / return to SM">
                                            <button type="submit" class="btn btn-warning">Pull Out / Return to SM</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($mode === "return" && canReceiveReturnAsset($asset, $role)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Receive this returned stuchi/display asset back to SM storage?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="receive_return_asset">
                                            <input type="hidden" name="asset_id" value="<?php echo intval($asset["id"]); ?>">
                                            <button type="submit" class="btn btn-success">Receive to SM</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (canDeleteAsset($asset, $role)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this wrong display asset record? This cannot be undone.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_asset">
                                            <input type="hidden" name="asset_id" value="<?php echo intval($asset["id"]); ?>">
                                            <button type="submit" class="btn btn-danger">Delete</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (!canDeleteAsset($asset, $role) && !canPullOutAsset($asset, $role, $branch) && !canReceiveReturnAsset($asset, $role) && !canReceiveToBranchAsset($asset, $role, $branch)): ?>
                                        <span class="pill gray">View Only</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <?php if (!empty($asset["return_reason"]) && $asset["status"] === "FOR_RETURN"): ?>
                            <tr class="sub-row">
                                <td colspan="<?php echo $showBulk ? "7" : "6"; ?>">
                                    <b>Return Note:</b> <?php echo h($asset["return_reason"]); ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?php echo $showBulk ? "7" : "6"; ?>" class="empty"><?php echo h($emptyMessage); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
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
    <title>Display Asset | Monitoring System</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }

        body {
            margin: 0;
            background: #f4f7fb;
            color: #0b2453;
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

        .nav-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 8px;
            border-radius: 999px;
            background: #ff4d4f;
            color: white;
            font-size: 12px;
            font-weight: bold;
            box-shadow: 0 8px 18px rgba(255,77,79,.25);
        }

        .main {
            margin-left: 260px;
            padding: 30px;
        }

        .page-header {
            background: white;
            padding: 26px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
        }

        .page-header h1 {
            margin: 0;
            color: #244a95;
            font-size: 34px;
        }

        .page-header p {
            margin: 8px 0 0;
            color: #667085;
            line-height: 1.45;
        }

        .message,
        .error {
            padding: 12px 14px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 14px;
            font-weight: 700;
        }

        .message { background: #e8f8ed; color: #147a32; border: 1px solid #c9f5d7; }
        .error { background: #ffe5e5; color: #b00020; border: 1px solid #ffc9c9; }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            border: 1px solid #edf2ff;
        }

        .summary-card h3 {
            margin: 0;
            font-size: 13px;
            color: #667085;
        }

        .summary-card p {
            margin: 10px 0 0;
            font-size: 30px;
            font-weight: bold;
            color: #244a95;
        }

        .summary-card small {
            display: block;
            margin-top: 8px;
            color: #64748b;
            font-weight: 600;
            line-height: 1.35;
        }

        .panel,
        .card {
            background: white;
            border: 1px solid #e1e8f7;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 18px;
            overflow: hidden;
        }

        .panel summary {
            list-style: none;
            cursor: pointer;
            padding: 16px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            user-select: none;
        }

        .panel summary::-webkit-details-marker { display: none; }

        .panel-title {
            color: #244a95;
            font-size: 17px;
            font-weight: 900;
            margin-bottom: 4px;
        }

        .panel-sub {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
        }

        .panel-caret {
            width: 34px;
            height: 34px;
            border-radius: 999px;
            background: #edf3ff;
            color: #244a95;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            transition: transform .2s ease;
        }

        .panel[open] .panel-caret { transform: rotate(180deg); }
        .panel-body { border-top: 1px solid #eef2ff; padding: 18px; background: #fbfdff; }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 160px 160px auto;
            gap: 12px;
            align-items: end;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 1fr 170px 170px 170px auto auto;
            gap: 10px;
            align-items: end;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 6px;
            color: #333;
        }

        input,
        select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d5d9e2;
            border-radius: 10px;
            outline: none;
            background: white;
        }

        .btn {
            border: none;
            padding: 11px 16px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
            white-space: nowrap;
        }

        .btn-primary { background: linear-gradient(135deg, #2e5dbd, #244a95); color: white; }
        .btn-light { background: #eef2f7; color: #244a95; }
        .btn-warning { background: #ffb020; color: #3c2500; }
        .btn-success { background: #16a34a; color: white; }
        .btn-danger { background: #dc3545; color: white; }

        .tab-bar,
        .branch-filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0 0 18px;
        }

        .tab-btn,
        .branch-btn {
            border: 1px solid #d9e3fb;
            background: #ffffff;
            color: #244a95;
            border-radius: 14px;
            padding: 11px 15px;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(31,59,120,0.06);
        }

        .branch-btn {
            border-radius: 999px;
            font-size: 12px;
        }

        .tab-btn.active,
        .branch-btn.active {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
            border-color: #244a95;
        }

        .tab-section,
        .branch-section {
            display: none;
        }

        .tab-section.active-tab,
        .branch-section.active-branch {
            display: block;
        }

        .card {
            padding: 22px;
        }

        .card h2 {
            margin: 0 0 6px;
            color: #244a95;
        }

        .hint {
            color: #64748b;
            font-size: 12px;
            margin: 0 0 14px;
            font-weight: 700;
            line-height: 1.45;
        }

        .table-wrap {
            overflow-x: auto;
            border-radius: 14px;
            border: 1px solid #edf2ff;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1040px;
        }

        th {
            background: #edf3ff;
            color: #244a95;
            text-align: left;
            padding: 13px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .02em;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #eef1f5;
            font-size: 14px;
            color: #334155;
            vertical-align: middle;
        }

        tbody tr:hover { background: #f8fbff; }

        .pill {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: bold;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .green { background: #e9fff0; color:#0f7a3b; border-color:#c9f5d7; }
        .blue { background: #e9f1ff; color:#1f4ea8; border-color:#cfe0ff; }
        .orange { background: #fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .purple { background: #f3e8ff; color:#6d28d9; border-color:#dec8ff; }
        .red { background: #ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background: #eef1f6; color:#334155; border-color:#dbe3ef; }

        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .inline-form { display: inline; }

        .empty {
            text-align: center;
            color: #64748b;
            padding: 28px;
            font-weight: bold;
        }

        .history-details {
            max-width: 430px;
            white-space: normal;
            line-height: 1.35;
        }

        .code-stack {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .code-stack b {
            color: #0b2453;
            font-size: 15px;
        }

        .code-stack small,
        td small {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
        }

        .asset-meta {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }

        .sub-row td {
            background: #fffaf0;
            color: #7a4a00;
            font-size: 13px;
            padding-top: 10px;
            padding-bottom: 10px;
        }

        .flow-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin: 0 0 18px;
        }

        .flow-step {
            background: #ffffff;
            border: 1px solid #e1e8f7;
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.05);
        }

        .flow-step b {
            color: #244a95;
            display: block;
            margin-bottom: 5px;
        }

        .flow-step span {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.35;
        }

        .assign-bar {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            padding: 14px;
            border-radius: 14px;
            display: grid;
            grid-template-columns: 220px auto;
            gap: 10px;
            align-items: end;
            margin-bottom: 14px;
        }

        @media (max-width: 1100px) {
            .summary-grid, .flow-strip { grid-template-columns: repeat(2, 1fr); }
            .form-grid,
            .filter-grid,
            .assign-bar { grid-template-columns: 1fr 1fr; }
        }

        @media (max-width: 760px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .summary-grid,
            .flow-strip,
            .form-grid,
            .filter-grid,
            .assign-bar {
                grid-template-columns: 1fr;
            }

            .page-header h1 { font-size: 28px; }
        }
    </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>Display Asset / Stuchi</h1>
            <p>
                Logged in as <b><?php echo h($full_name); ?></b>
                — Role: <b><?php echo h($role); ?></b>
                <?php if (!empty($branch)): ?>
                    — Branch: <b><?php echo h($branch); ?></b>
                <?php endif; ?>
            </p>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="message"><?php echo h($success); ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-card">
            <h3>Total Visible Assets</h3>
            <p><?php echo intval($totalAssets); ?></p>
            <small><?php echo isBranchUser($role) ? "Only your branch display assets." : "All display assets visible to SM/Admin."; ?></small>
        </div>

        <div class="summary-card">
            <h3>SM Storage</h3>
            <p><?php echo intval($totalStorage); ?></p>
            <small>Reusable stuchi available inside SM.</small>
        </div>

        <div class="summary-card">
            <h3>For Branch Receive</h3>
            <p><?php echo intval($totalForReceive); ?></p>
            <small>Assigned by SM and waiting for branch confirmation.</small>
        </div>

        <div class="summary-card">
            <h3>For Return</h3>
            <p><?php echo intval($totalForReturn); ?></p>
            <small>Waiting for SM receive back to storage.</small>
        </div>
    </div>

    <div class="flow-strip">
        <div class="flow-step">
            <b>1. Create</b>
            <span>SM bulk creates stuchi and system generates physical display codes.</span>
        </div>
        <div class="flow-step">
            <b>2. Assign</b>
            <span>SM selects multiple IN_STORAGE assets and sends them to branch For Receive.</span>
        </div>
        <div class="flow-step">
            <b>3. Pull Out</b>
            <span>Branch returns assigned stuchi by moving it to FOR_RETURN.</span>
        </div>
        <div class="flow-step">
            <b>4. Reuse</b>
            <span>SM receives it back to IN_STORAGE and can assign it again.</span>
        </div>
    </div>

    <?php if (isSmUser($role)): ?>
        <details class="panel">
            <summary>
                <div>
                    <div class="panel-title">Bulk Create Display Asset / Stuchi</div>
                    <div class="panel-sub">System auto-generates physical stuchi codes. Use these codes on the actual display assets.</div>
                </div>
                <span class="panel-caret">⌄</span>
            </summary>

            <div class="panel-body">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="bulk_create_assets">

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Asset Type</label>
                            <input type="text" name="asset_type" value="STUCHI" required>
                        </div>

                        <div class="form-group">
                            <label>SC Tag</label>
                            <select name="sc_tag" required>
                                <option value="">Select SC</option>
                                <?php foreach ($SC_TAGS as $tag): ?>
                                    <option value="<?php echo h($tag); ?>" <?php echo $sc_tag_session === $tag ? "selected" : ""; ?>>
                                        <?php echo h($tag); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>How Many?</label>
                            <input type="number" name="asset_count" value="1" min="1" max="100" required>
                        </div>

                        <button type="submit" class="btn btn-primary">Create Codes</button>
                    </div>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <details class="panel" <?php echo $hasFilters ? "open" : ""; ?>>
        <summary>
            <div>
                <div class="panel-title">Search & Filter Display Assets</div>
                <div class="panel-sub">Filter by code, status, branch, or SC tag.</div>
            </div>

            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <?php if ($hasFilters): ?>
                    <span class="pill orange">Filters Active</span>
                <?php endif; ?>
                <span class="pill blue"><?php echo count($filteredAssets); ?> shown</span>
                <span class="panel-caret">⌄</span>
            </div>
        </summary>

        <div class="panel-body">
            <form method="GET" class="filter-grid">
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="display_search" placeholder="Search display code, SC tag, status..." value="<?php echo h($search); ?>">
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status_filter">
                        <option value="">All Status</option>
                        <option value="IN_STORAGE" <?php echo $statusFilter === "IN_STORAGE" ? "selected" : ""; ?>>IN_STORAGE</option>
                        <option value="FOR_RECEIVE" <?php echo $statusFilter === "FOR_RECEIVE" ? "selected" : ""; ?>>FOR_RECEIVE</option>
                        <option value="IN_USE" <?php echo $statusFilter === "IN_USE" ? "selected" : ""; ?>>IN_USE</option>
                        <option value="FOR_RETURN" <?php echo $statusFilter === "FOR_RETURN" ? "selected" : ""; ?>>FOR_RETURN</option>
                    </select>
                </div>

                <?php if (isSmUser($role)): ?>
                    <div class="form-group">
                        <label>Branch</label>
                        <select name="branch_filter">
                            <option value="">All Branches</option>
                            <?php foreach ($BRANCHES as $b): ?>
                                <option value="<?php echo h($b); ?>" <?php echo $branchFilter === $b ? "selected" : ""; ?>>
                                    <?php echo h($b); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>SC Tag</label>
                    <select name="sc_tag_filter">
                        <option value="">All SC</option>
                        <?php foreach ($SC_TAGS as $tag): ?>
                            <option value="<?php echo h($tag); ?>" <?php echo $scTagFilter === $tag ? "selected" : ""; ?>>
                                <?php echo h($tag); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="display_assets.php" class="btn btn-light">Clear</a>
            </form>
        </div>
    </details>

    <?php if (isSmUser($role)): ?>
        <div class="tab-bar">
            <button type="button" class="tab-btn active" data-tab-target="storage">
                SM Storage <span class="pill green"><?php echo count($smStorage); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="branchAssets">
                Branch Assets <span class="pill blue"><?php echo count($branchAssets); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="returnQueue">
                Return Queue <span class="pill orange"><?php echo count($returnQueue); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="history">
                History <span class="pill gray"><?php echo count($historyLogs); ?></span>
            </button>
        </div>

        <div class="card tab-section active-tab" id="tab-storage" data-tab="storage">
            <h2>SM Storage</h2>
            <p class="hint">Reusable stuchi inside SM. Select multiple assets, choose a branch, then assign.</p>

            <form method="POST" id="bulkAssignAssetsForm" onsubmit="return validateBulkAssignForm(this);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="bulk_assign_assets">

                <div class="assign-bar">
                    <div class="form-group">
                        <label>Assign selected to branch</label>
                        <select name="target_branch" required>
                            <option value="">Select Branch</option>
                            <?php foreach ($BRANCHES as $b): ?>
                                <option value="<?php echo h($b); ?>"><?php echo h($b); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary">Assign Selected</button>
                        <span class="pill gray" id="selectedAssetCount">0 selected</span>
                    </div>
                </div>
            </form>

            <?php renderDisplayAssetTable($smStorage, "No display assets in SM storage.", "storage", $role, $branch, "bulkAssignAssetsForm"); ?>
        </div>

        <div class="card tab-section" id="tab-branchAssets" data-tab="branchAssets">
            <h2>Branch Assets</h2>
            <p class="hint">Grouped by branch. Use the branch buttons to quickly check OFAR, OGAL, OBIC, OMOA, ORMI, and OMEG.</p>

            <div class="branch-filter-bar">
                <button type="button" class="branch-btn active" data-branch-target="ALL_BRANCH_ASSETS">
                    All Branches <span class="pill blue"><?php echo count($branchAssets); ?></span>
                </button>

                <?php foreach ($branchGroups as $groupName => $groupRows): ?>
                    <?php if ($groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                    <button type="button" class="branch-btn" data-branch-target="BRANCH_ASSET_<?php echo h($groupName); ?>">
                        <?php echo h($groupName); ?> <span class="pill gray"><?php echo count($groupRows); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="branch-section active-branch" data-branch-group="ALL_BRANCH_ASSETS">
                <?php renderDisplayAssetTable($branchAssets, "No branch display assets.", "branchAssets", $role, $branch); ?>
            </div>

            <?php foreach ($branchGroups as $groupName => $groupRows): ?>
                <?php if ($groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                <div class="branch-section" data-branch-group="BRANCH_ASSET_<?php echo h($groupName); ?>">
                    <?php renderDisplayAssetTable($groupRows, "No display assets for " . $groupName . ".", "branchAssets", $role, $branch); ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card tab-section" id="tab-returnQueue" data-tab="returnQueue">
            <h2>Return Queue</h2>
            <p class="hint">Assets marked by branches for pull out / return to SM. Receive them back to make them reusable.</p>

            <div class="branch-filter-bar">
                <button type="button" class="branch-btn active" data-branch-target="ALL_RETURNS">
                    All Returns <span class="pill orange"><?php echo count($returnQueue); ?></span>
                </button>

                <?php foreach ($returnGroups as $groupName => $groupRows): ?>
                    <?php if ($groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                    <button type="button" class="branch-btn" data-branch-target="RETURN_<?php echo h($groupName); ?>">
                        <?php echo h($groupName); ?> <span class="pill gray"><?php echo count($groupRows); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <form method="POST" id="bulkReceiveReturnForm" onsubmit="return validateBulkAction(this, 'receive returned asset(s) to SM', false);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="bulk_receive_return_assets">
                <div class="assign-bar">
                    <div>
                        <b>Bulk Receive to SM</b><br>
                        <small>Select returned assets below, then receive them back to SM Storage.</small>
                    </div>
                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-success">Receive Selected to SM</button>
                        <span class="pill gray" data-selected-counter="bulkReceiveReturnForm">0 selected</span>
                    </div>
                </div>
            </form>

            <div class="branch-section active-branch" data-branch-group="ALL_RETURNS">
                <?php renderDisplayAssetTable($returnQueue, "No display assets for return.", "return", $role, $branch, "bulkReceiveReturnForm"); ?>
            </div>

            <?php foreach ($returnGroups as $groupName => $groupRows): ?>
                <?php if ($groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                <div class="branch-section" data-branch-group="RETURN_<?php echo h($groupName); ?>">
                    <?php renderDisplayAssetTable($groupRows, "No returns from " . $groupName . ".", "return", $role, $branch, "bulkReceiveReturnForm"); ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="tab-bar">
            <button type="button" class="tab-btn active" data-tab-target="forReceive">
                For Receive <span class="pill purple"><?php echo count($myForReceive); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="myAssets">
                <?php echo h($branch); ?> Display Assets <span class="pill blue"><?php echo count($myAssets); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="forReturn">
                For Pull Out <span class="pill orange"><?php echo count($myForReturn); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="history">
                History <span class="pill gray"><?php echo count($historyLogs); ?></span>
            </button>
        </div>

        <div class="card tab-section active-tab" id="tab-forReceive" data-tab="forReceive">
            <h2>For Receive from SM</h2>
            <p class="hint">Display assets assigned by SM will appear here first. Receive them before they move to your active branch display assets.</p>

            <form method="POST" id="bulkBranchReceiveForm" onsubmit="return validateBulkAction(this, 'receive selected display asset(s)', false);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="bulk_receive_branch_assets">
                <div class="assign-bar">
                    <div>
                        <b>Bulk Receive</b><br>
                        <small>Select assigned stuchi from SM, then receive them to your branch.</small>
                    </div>
                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-success">Receive Selected</button>
                        <span class="pill gray" data-selected-counter="bulkBranchReceiveForm">0 selected</span>
                    </div>
                </div>
            </form>

            <?php renderDisplayAssetTable($myForReceive, "No display assets waiting for branch receive.", "branchReceive", $role, $branch, "bulkBranchReceiveForm"); ?>
        </div>

        <div class="card tab-section" id="tab-myAssets" data-tab="myAssets">
            <h2><?php echo h($branch); ?> Display Assets</h2>
            <p class="hint">Only active display assets received by your branch are shown here.</p>

            <form method="POST" id="bulkPullOutForm" onsubmit="return validateBulkAction(this, 'mark selected display asset(s) for pull out / return to SM', false);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="bulk_pull_out_assets">
                <input type="hidden" name="return_reason" value="Branch pull out / return to SM">
                <div class="assign-bar">
                    <div>
                        <b>Bulk Pull Out / Return to SM</b><br>
                        <small>Select active stuchi, then send them to SM Return Queue.</small>
                    </div>
                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-warning">Pull Out Selected</button>
                        <span class="pill gray" data-selected-counter="bulkPullOutForm">0 selected</span>
                    </div>
                </div>
            </form>

            <?php renderDisplayAssetTable($myAssets, "No active display assets assigned to your branch.", "branch", $role, $branch, "bulkPullOutForm"); ?>
        </div>

        <div class="card tab-section" id="tab-forReturn" data-tab="forReturn">
            <h2>For Pull Out / Return to SM</h2>
            <p class="hint">These assets are already marked for return and are waiting for SM to receive them.</p>
            <?php renderDisplayAssetTable($myForReturn, "No display assets for pull out.", "return", $role, $branch); ?>
        </div>
    <?php endif; ?>

    <div class="card tab-section" id="tab-history" data-tab="history">
        <h2>Display Asset History</h2>
        <p class="hint">Important movements only: create, assign, branch receive, pull out, SM receive return, and delete.</p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date / Time</th>
                        <th>Action</th>
                        <th>Display Code</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Branch</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($historyLogs) > 0): ?>
                        <?php foreach ($historyLogs as $log): ?>
                            <tr>
                                <td><?php echo h($log["created_at"]); ?></td>
                                <td><span class="pill blue"><?php echo h($log["action"]); ?></span></td>
                                <td><b><?php echo h($log["display_code"]); ?></b></td>
                                <td><?php echo h($log["user_email"]); ?></td>
                                <td><?php echo h($log["role"]); ?></td>
                                <td><?php echo h($log["branch"]); ?></td>
                                <td><div class="history-details"><?php echo h($log["details"]); ?></div></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="empty">No display asset history found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function activateTab(tabName) {
    document.querySelectorAll(".tab-section").forEach(function(section) {
        section.classList.toggle("active-tab", section.dataset.tab === tabName);
    });

    document.querySelectorAll(".tab-btn").forEach(function(button) {
        button.classList.toggle("active", button.dataset.tabTarget === tabName);
    });
}

function setupTabs() {
    document.querySelectorAll(".tab-btn").forEach(function(button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function() {
            activateTab(button.dataset.tabTarget);
            history.replaceState(null, "", "#" + button.dataset.tabTarget);
        });
    });

    const hash = window.location.hash.replace("#", "");
    if (hash && document.querySelector('.tab-section[data-tab="' + hash + '"]')) {
        activateTab(hash);
    }
}

function activateBranchGroup(target) {
    document.querySelectorAll(".branch-section").forEach(function(section) {
        section.classList.toggle("active-branch", section.dataset.branchGroup === target);
    });

    document.querySelectorAll(".branch-btn").forEach(function(button) {
        button.classList.toggle("active", button.dataset.branchTarget === target);
    });
}

function setupBranchGroups() {
    document.querySelectorAll(".branch-btn").forEach(function(button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function() {
            activateBranchGroup(button.dataset.branchTarget);
        });
    });
}

function updateBulkCounter(formId) {
    const selected = document.querySelectorAll('.asset-check[data-bulk-form="' + formId + '"]:checked').length;
    const counter = document.querySelector('[data-selected-counter="' + formId + '"], #selectedAssetCount');

    if (counter && (counter.dataset.selectedCounter === formId || formId === "bulkAssignAssetsForm")) {
        counter.textContent = selected + " selected";
    }
}

function setupSelectAll() {
    document.querySelectorAll(".select-all-assets").forEach(function(selectAll) {
        if (selectAll.dataset.liveBound === "1") return;
        selectAll.dataset.liveBound = "1";
        const formId = selectAll.dataset.bulkForm;

        selectAll.addEventListener("change", function() {
            document.querySelectorAll('.asset-check[data-bulk-form="' + formId + '"]').forEach(function(check) {
                check.checked = selectAll.checked;
            });

            updateBulkCounter(formId);
        });
    });

    document.querySelectorAll(".asset-check").forEach(function(check) {
        if (check.dataset.liveBound === "1") return;
        check.dataset.liveBound = "1";
        check.addEventListener("change", function() {
            updateBulkCounter(check.dataset.bulkForm);
        });
    });

    document.querySelectorAll(".select-all-assets").forEach(function(selectAll) {
        updateBulkCounter(selectAll.dataset.bulkForm);
    });
}

function validateBulkAction(form, actionText, requireBranch) {
    const formId = form.id;
    const selected = document.querySelectorAll('.asset-check[data-bulk-form="' + formId + '"]:checked').length;

    if (requireBranch) {
        const branch = form.querySelector('select[name="target_branch"]');

        if (!branch || branch.value === "") {
            alert("Please select a branch first.");
            return false;
        }

        if (selected <= 0) {
            alert("Please select at least one display asset first.");
            return false;
        }

        return confirm("Assign " + selected + " selected display asset(s) to " + branch.value + "?");
    }

    if (selected <= 0) {
        alert("Please select at least one display asset first.");
        return false;
    }

    return confirm("Proceed to " + actionText + " for " + selected + " selected asset(s)?");
}

function validateBulkAssignForm(form) {
    return validateBulkAction(form, "assign selected display asset(s)", true);
}

function setupDisplayAssetLiveControls() {
    setupTabs();
    setupBranchGroups();
    setupSelectAll();
}

document.addEventListener("DOMContentLoaded", setupDisplayAssetLiveControls);
document.addEventListener("ordesk:live-page-updated", setupDisplayAssetLiveControls);
</script>

</body>
</html>
