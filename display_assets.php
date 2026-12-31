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

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"]; // Ocampos
// Silverworks branches = the Audit Calendar branch list (stores/kiosks) + any existing branch account that is not Ocampos.
$SW_GROUPS = ["STORE" => [], "KIOSK" => [], "OTHER" => []];
$swRes = @mysqli_query($conn, "SELECT branch_code AS b, outlet_type AS t FROM audit_cal_inventories WHERE outlet_type IN ('STORE','KIOSK') AND branch_status = 'ACTIVE' AND branch_code <> 'PMMD'
    UNION ALL SELECT branch AS b, 'OTHER' AS t FROM users WHERE role = 'RETAIL' AND branch <> ''");
if ($swRes) {
    $swSeen = [];
    while ($swRow = mysqli_fetch_assoc($swRes)) {
        $swCode = strtoupper(trim((string)$swRow["b"]));
        if ($swCode === "" || isset($swSeen[$swCode]) || in_array($swCode, $BRANCHES, true)) continue;
        $swSeen[$swCode] = true;
        $SW_GROUPS[$swRow["t"]][] = $swCode;
    }
    foreach ($SW_GROUPS as &$swList) sort($swList);
    unset($swList);
}
$SW_BRANCHES = array_merge($SW_GROUPS["STORE"], $SW_GROUPS["KIOSK"], $SW_GROUPS["OTHER"]);
$ALL_BRANCHES = array_merge($BRANCHES, $SW_BRANCHES);
$SC_TAGS = ["SC1", "SC2", "SC3", "SC4"];
// Creatives/Marketing accounts have no SC1-SC4; their tag is the account's first name (A-Z0-9, max 12 chars).
// Any non-Stock-Control account that manages this module (Creatives, Marketing, or Custom Access) gets its own pool, tagged by name.
$isCreativesOwner = $role !== "ADMIN" && isSmUser($role) && !(function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : $role === "STOCK_CONTROL");
$ownerTag = substr(preg_replace("/[^A-Z0-9]/", "", strtoupper(strtok(trim($full_name) . " ", " "))), 0, 12) ?: "CREATIVES";

$canAccessDisplayAssets = isSmUser($role) || ($role === "RETAIL" && $branch !== "");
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

    // Custom Access: whoever System Admin gave MANAGE on Display Assets (branches stay branch users).
    if ($role !== "RETAIL" && function_exists("ordesk_can_manage_module") && ordesk_can_manage_module("DISPLAY_ASSETS")) return true;

    return $role === "ADMIN"
        || $role === "STOCK_CONTROL"
        || (in_array($role, ["STAFF", "MANAGER"], true)
            && in_array($department, ["STOCK MANAGEMENT", "STOCK CONTROL", "STOCK MANAGEMENT / STOCK CONTROL", "CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true));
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

function smName() { return !empty($GLOBALS["isCreativesOwner"]) ? "Creatives" : "SM"; }

// One shared code per asset type + SC; display_code stays the hidden unique id of each piece.
function daNewBaseCode($conn, $scTag) {
    for ($try = 0; $try < 80; $try++) {
        $base = randomBaseCode();
        if (count(fetchDisplayRows($conn, "SELECT id FROM display_assets WHERE sc_tag = ? AND base_code = ? LIMIT 1", "ss", $scTag, $base)) === 0) return $base;
    }
    return strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

function daSharedCode($asset) {
    $base = trim((string)($asset["base_code"] ?? ""));
    if ($base === "") return (string)($asset["display_code"] ?? "");
    return substr((string)($asset["display_code"] ?? ""), 0, 3) . ($asset["sc_tag"] ?? "") . "-" . $base;
}

function daPcs($count) { return intval($count) . (intval($count) === 1 ? " pc" : " pcs"); }

/* Rows that look the same become one line with a quantity; its id is the first (newest) piece. */
function daGroupRows($rows) {
    $groups = [];
    foreach ($rows as $row) {
        $key = implode("|", [daSharedCode($row), $row["asset_type"] ?? "", $row["status"] ?? "", $row["current_location"] ?? "", $row["assigned_branch"] ?? "", $row["return_reason"] ?? ""]);
        if (!isset($groups[$key])) $groups[$key] = $row + ["qty" => 0, "codes" => ""];
        $groups[$key]["qty"]++;
        $groups[$key]["codes"] .= " " . ($row["display_code"] ?? "");
    }
    return array_values($groups);
}

/* Lock $qty pieces that look like $asset (that piece first, so a resubmitted form fails instead of moving more). Call inside a transaction. */
function daPickIds($conn, $asset, $qty) {
    $rows = fetchDisplayRows(
        $conn,
        "SELECT id FROM display_assets
         WHERE sc_tag = ? AND asset_type = ? AND COALESCE(base_code, '') = ? AND (? <> '' OR id = ?) AND status = ? AND current_location = ?
           AND COALESCE(assigned_branch, '') = ? AND COALESCE(return_reason, '') = ?
         ORDER BY id = ? DESC, id LIMIT ? FOR UPDATE",
        "ssssissssii",
        $asset["sc_tag"], $asset["asset_type"], (string)$asset["base_code"], (string)$asset["base_code"], intval($asset["id"]), $asset["status"], $asset["current_location"],
        (string)$asset["assigned_branch"], (string)$asset["return_reason"], intval($asset["id"]), intval($qty)
    );
    return array_map("intval", array_column($rows, "id"));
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

/* Creatives (sc_tag = account name) and Stock Control (sc_tag SC1-SC4) keep separate pools; System Admin and branches are not restricted.
   shortcut: pool = sc_tag, no owner column; upgrade to an owner_dept column if a third owner appears. */
function daPoolSql() {
    $role = strtoupper((string)($_SESSION["role"] ?? ""));
    if ($role === "ADMIN" || $role === "RETAIL") return "1=1";
    return !empty($GLOBALS["isCreativesOwner"]) ? "sc_tag NOT IN ('SC1','SC2','SC3','SC4')" : "sc_tag IN ('SC1','SC2','SC3','SC4')";
}

function getDisplayAssetById($conn, $id) {
    $rows = fetchDisplayRows($conn, "SELECT * FROM display_assets WHERE id = ? AND " . daPoolSql() . " LIMIT 1", "i", $id);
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
        return smName() . " Storage";
    }

    if ($status === "FOR_RECEIVE") {
        return "For Receive by " . ($assigned ?: $current);
    }

    if ($status === "IN_USE") {
        return $assigned ?: $current;
    }

    if ($status === "FOR_RETURN") {
        return ($assigned ?: $current) . " → " . smName();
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

function daStatusLabel($status) {
    $labels = ["IN_STORAGE" => "In storage", "FOR_RECEIVE" => "For receive", "IN_USE" => "In use", "FOR_RETURN" => "For return", "DELETED" => "Deleted"];
    return $labels[$status] ?? ucfirst(strtolower(str_replace("_", " ", (string)$status)));
}

function daShortCode($asset) {
    $base = trim((string)($asset["base_code"] ?? ""));
    if ($base !== "") return $base;
    $parts = explode("-", (string)($asset["display_code"] ?? ""));
    return end($parts);
}

// Label shows the type without a trailing "FOR SET" (John 2026-11-15).
function daLabelType($assetType) {
    return trim(preg_replace('/\s+FOR\s+SET\s*$/i', "", (string)$assetType));
}

function daCode128Patterns() {
    return explode(" ", "212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112");
}

// Code128 set B (ASCII 32-126) as an inline SVG; display codes are uppercase letters, digits and "-".
function daCode128Svg($text, $heightMm = 11) {
    $patterns = daCode128Patterns();
    $values = [104];
    foreach (str_split((string)$text) as $char) {
        $ord = ord($char);
        $values[] = ($ord >= 32 && $ord <= 126) ? $ord - 32 : 0;
    }
    $sum = 104;
    for ($i = 1; $i < count($values); $i++) $sum += $values[$i] * $i;
    $values[] = $sum % 103;
    $values[] = 106;

    $x = 10; // quiet zone
    $bars = "";
    foreach ($values as $value) {
        foreach (str_split($patterns[$value]) as $index => $width) {
            if ($index % 2 === 0) $bars .= '<rect x="' . $x . '" y="0" width="' . $width . '" height="40"/>';
            $x += intval($width);
        }
    }
    $total = $x + 10;
    return '<svg class="da-barcode" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' 40" preserveAspectRatio="none" style="height:' . intval($heightMm) . 'mm" shape-rendering="crispEdges" role="img" aria-label="Barcode ' . h($text) . '">' . $bars . '</svg>';
}

function daMovement($asset) {
    $status = $asset["status"] ?? "";
    if ($status === "FOR_RECEIVE") return [$asset["assigned_at"] ?: $asset["updated_at"], "Assigned"];
    if ($status === "IN_USE") return [$asset["branch_received_at"] ?: $asset["assigned_at"] ?: $asset["updated_at"], "Received by branch"];
    if ($status === "FOR_RETURN") return [$asset["return_requested_at"] ?: $asset["updated_at"], "Pull out requested"];
    if ($status === "IN_STORAGE" && !empty($asset["received_at"])) return [$asset["received_at"], "Returned to " . smName() . ""];
    return [$asset["updated_at"] ?: $asset["created_at"], ""];
}

function daAssetBranch($asset, $branches) {
    $assetBranch = ($asset["assigned_branch"] ?? "") ?: ($asset["current_location"] ?? "");
    return in_array($assetBranch, $branches, true) ? $assetBranch : "OTHERS";
}

/* SM-only table: one line per shared code + status + location, with a quantity; data-* drive the client-side search/filter. */
function renderSmAssetTable($rows, $mode, $role, $bulkFormId, $branches, $emptyMessage) {
    $showBulk = $bulkFormId !== "";
    $showActions = $mode === "storage";
    $cols = 4 + ($showBulk ? 1 : 0) + ($showActions ? 1 : 0);
    $groups = daGroupRows($rows);
    if ($mode === "storage") usort($groups, function ($a, $b) { return [$a["asset_type"], $a["sc_tag"]] <=> [$b["asset_type"], $b["sc_tag"]]; });
    ?>
    <div class="table-wrap da-table-wrap">
        <table class="da-table">
            <thead>
                <tr>
                    <?php if ($showBulk): ?>
                        <th class="da-check-col"><input type="checkbox" class="da-all-check" data-bulk-form="<?php echo h($bulkFormId); ?>" aria-label="Select all shown assets"></th>
                    <?php endif; ?>
                    <th>Asset / Code</th>
                    <th>Quantity</th>
                    <th>Status</th>
                    <th>Location</th>
                    <th>Date</th>
                    <?php if ($showActions): ?><th class="da-actions-col"><span class="sr-only">Actions</span></th><?php endif; ?>
                </tr>
            </thead>
            <?php if (!$groups): ?>
                <tbody><tr><td colspan="<?php echo $cols; ?>" class="empty"><?php echo h($emptyMessage); ?></td></tr></tbody>
            <?php else: ?>
                <tbody data-da-group="">
                    <?php foreach ($groups as $asset): ?>
                        <?php
                            $assetId = intval($asset["id"]);
                            $qty = intval($asset["qty"]);
                            $code = daSharedCode($asset);
                            $short = daShortCode($asset);
                            $prefix = substr($code, -strlen($short)) === $short ? substr($code, 0, strlen($code) - strlen($short)) : "";
                            [$moveDate, $moveCaption] = daMovement($asset);
                            $rowBranch = daAssetBranch($asset, $branches);
                            $canSelect = $showBulk && ($mode === "storage" ? canAssignAsset($asset, $role) : ($mode === "return" && canReceiveReturnAsset($asset, $role)));
                            $note = $asset["status"] === "FOR_RETURN" && !empty($asset["return_reason"]) ? "Return note: " . $asset["return_reason"] : "";
                            $tag = implode(" \u{00B7} ", array_filter([empty($GLOBALS["isCreativesOwner"]) ? $asset["sc_tag"] : "", $note]));
                            $search = strtolower($code . $asset["codes"] . " " . $asset["asset_type"] . " " . $asset["sc_tag"] . " " . daStatusLabel($asset["status"]) . " " . $asset["current_location"] . " " . $asset["assigned_branch"]);
                        ?>
                        <tr data-asset-id="<?php echo $assetId; ?>" data-search="<?php echo h($search); ?>" data-sc="<?php echo h($asset["sc_tag"]); ?>" data-branch="<?php echo h($rowBranch); ?>">
                            <?php if ($showBulk): ?>
                                <td class="da-check-col">
                                    <?php if ($canSelect): ?>
                                        <input type="checkbox" name="asset_ids[]" value="<?php echo $assetId; ?>" class="asset-check" data-bulk-form="<?php echo h($bulkFormId); ?>" form="<?php echo h($bulkFormId); ?>" aria-label="Select <?php echo h($code); ?>">
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <span class="da-asset da-caption"><?php echo h($asset["asset_type"]); ?></span>
                                <span class="da-code"><span><?php echo h($prefix); ?></span><b><?php echo h($prefix === "" ? $code : $short); ?></b></span>
                                <button type="button" class="da-icon-btn" data-da-copy="<?php echo h($code); ?>" aria-label="Copy <?php echo h($code); ?>" title="Copy code">
                                    <svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M9 9h10v10H9zM5 15V5h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                                </button>
                                <?php if ($tag !== ""): ?><small class="da-muted da-caption"><?php echo h($tag); ?></small><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canSelect): ?>
                                    <b class="da-qty-all"><?php echo daPcs($qty); ?></b>
                                    <label class="da-qty-pick" hidden><?php echo $mode === "storage" ? "Send" : "Receive"; ?>
                                        <input type="number" class="da-num" name="qty[<?php echo $assetId; ?>]" min="1" max="<?php echo $qty; ?>" value="<?php echo $qty; ?>" form="<?php echo h($bulkFormId); ?>" required disabled>
                                        of <?php echo $qty; ?></label>
                                <?php else: ?>
                                    <b><?php echo daPcs($qty); ?></b>
                                <?php endif; ?>
                            </td>
                            <td><span class="pill <?php echo statusClassDisplay($asset["status"]); ?>"><?php echo h(daStatusLabel($asset["status"])); ?></span></td>
                            <td><?php echo h(displayLocationLabel($asset)); ?></td>
                            <td>
                                <span title="<?php echo h(formatDisplayDate($moveDate)); ?>"><?php echo h($moveDate ? date("M d, Y", strtotime($moveDate)) : "-"); ?></span>
                                <?php if ($moveCaption !== "" && !($mode === "storage" && $qty > 1)): ?><small class="da-muted da-caption"><?php echo h($moveCaption); ?></small><?php endif; ?>
                            </td>
                            <?php if ($showActions): ?>
                                <td class="da-actions-col">
                                    <a class="btn btn-light da-print" href="display_assets.php?labels=<?php echo $assetId . ":" . $qty; ?>" target="_blank" rel="noopener" aria-label="Print labels for <?php echo h($code); ?>">Print labels</a>
                                    <?php if (canDeleteAsset($asset, $role)): ?>
                                        <button type="button" class="da-icon-btn da-delete" data-da-delete="<?php echo $assetId; ?>" data-max="<?php echo $qty; ?>" data-code="<?php echo h($code); ?>" aria-label="Delete <?php echo h($code); ?>" title="Delete">
                                            <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="da-more-row" hidden>
                        <td colspan="<?php echo $cols; ?>"><button type="button" class="btn btn-light da-more">Show more</button></td>
                    </tr>
                </tbody>
            <?php endif; ?>
        </table>
    </div>
    <p class="da-nomatch" hidden>No assets match your search.</p>
    <?php
}

/* Printable A4 sheet: cut on the dashed lines and stick on the physical stuchi. */
function renderDisplayAssetLabels($assets) {
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Display Asset Labels | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }
        body { margin: 0; background: #f4f7fb; color: #0b2453; }
        .bar { max-width: 210mm; margin: 0 auto; padding: 18px 12px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .bar h1 { font-size: 20px; margin: 0 auto 0 0; color: #244a95; }
        .bar p { flex-basis: 100%; margin: 0; color: #475569; font-size: 13px; font-weight: 700; }
        .btn { border: none; padding: 10px 16px; border-radius: 10px; font-weight: bold; font-size: 13px; cursor: pointer; text-decoration: none; background: #eef2f7; color: #244a95; }
        .btn-primary { background: #244a95; color: #fff; }
        .sheet { width: 210mm; margin: 0 auto 24px; padding: 8mm; background: #fff; display: grid; grid-template-columns: repeat(3, 1fr); grid-auto-rows: 33mm; gap: 2mm; }
        .label { border: 1px dashed #94a3b8; padding: 2.5mm 3mm; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; overflow: hidden; break-inside: avoid; }
        .da-barcode { width: 100%; display: block; }
        .short { font-size: 20pt; font-weight: 900; letter-spacing: .06em; line-height: 1.1; margin-top: 1.5mm; color: #000; }
        .type { font-size: 8.5pt; font-weight: 700; color: #000; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
        .empty { padding: 40px; text-align: center; font-weight: bold; color: #64748b; }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { margin: 0; }
        }
        @media (max-width: 820px) { .sheet { width: 100%; grid-template-columns: repeat(2, 1fr); } }
    </style>
</head>
<body>
    <div class="bar">
        <h1>Print labels</h1>
        <a class="btn" href="display_assets.php#storage">Back to Display Asset</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print <?php echo count($assets); ?> label<?php echo count($assets) === 1 ? "" : "s"; ?></button>
        <p>A4, 24 labels per page. Print on sticker paper or plain paper, cut on the dashed lines, then stick one on each stuchi.</p>
    </div>
    <?php if (count($assets) === 0): ?>
        <div class="sheet"><div class="empty" style="grid-column:1/-1">No labels to print. Select assets on the Display Asset page first.</div></div>
    <?php else: ?>
        <div class="sheet">
            <?php foreach ($assets as $asset): ?>
                <div class="label">
                    <?php echo daCode128Svg(daSharedCode($asset)); ?>
                    <div class="short"><?php echo h(daShortCode($asset)); ?></div>
                    <div class="type"><?php echo h(daLabelType($asset["asset_type"])); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</body>
</html>
    <?php
}

function filterDisplayAssets($rows, $search, $status, $branchFilter, $scTag) {
    $filtered = [];
    $searchUpper = strtoupper($search);

    // An old sticker code finds its whole shared code, so the quantity stays right.
    $searchCodes = [];
    if ($search !== "") {
        foreach ($rows as $row) {
            if (strpos(strtoupper($row["display_code"] ?? ""), $searchUpper) !== false) $searchCodes[daSharedCode($row)] = true;
        }
    }

    foreach ($rows as $row) {
        $ok = true;

        if ($search !== "") {
            $haystack = strtoupper(
                daSharedCode($row) . " " . ($row["display_code"] ?? "") . " " .
                ($row["asset_type"] ?? "") . " " .
                ($row["sc_tag"] ?? "") . " " .
                ($row["status"] ?? "") . " " .
                ($row["current_location"] ?? "") . " " .
                ($row["assigned_branch"] ?? "")
            );
            $ok = $ok && (strpos($haystack, $searchUpper) !== false || isset($searchCodes[daSharedCode($row)]));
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

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["labels"])) {
    if (!isSmUser($role)) {
        ordesk_forbidden("Only SM / Stock Control can print display asset labels.");
    }

    $labelIds = [];
    foreach (explode(",", (string)$_GET["labels"]) as $pair) {
        [$rawId, $rawQty] = array_pad(explode(":", $pair, 2), 2, 1);
        $labelId = intval($rawId);
        if ($labelId > 0) $labelIds[$labelId] = max(1, min(300, intval($rawQty)));
    }
    $labelIds = array_slice($labelIds, 0, 300, true);

    $labelAssets = [];
    if (count($labelIds) > 0) {
        $found = fetchDisplayRows(
            $conn,
            "SELECT id, display_code, base_code, sc_tag, asset_type FROM display_assets WHERE " . daPoolSql() . " AND id IN (" . implode(",", array_fill(0, count($labelIds), "?")) . ") ORDER BY asset_type, display_code",
            str_repeat("i", count($labelIds)),
            ...array_keys($labelIds)
        );
        foreach ($found as $asset) {
            for ($i = 0; $i < $labelIds[intval($asset["id"])] && count($labelAssets) < 300; $i++) $labelAssets[] = $asset;
        }
    }

    renderDisplayAssetLabels($labelAssets);
    exit;
}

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
        $scTag = $isCreativesOwner ? $ownerTag : strtoupper(trim($_POST["sc_tag"] ?? ""));
        $count = intval($_POST["asset_count"] ?? 0);

        if ($assetType === "") {
            $assetType = "STUCHI";
        }

        if (!$isCreativesOwner && !in_array($scTag, ["SC1", "SC2", "SC3", "SC4"], true)) {
            flashDisplay("error", "Please select a valid SC tag.");
            redirectDisplayAssets();
        }

        if ($count <= 0 || $count > 100) {
            flashDisplay("error", "Bulk create count must be from 1 to 100.");
            redirectDisplayAssets();
        }

        mysqli_begin_transaction($conn);

        try {
            // shortcut: two users creating a brand-new type at the same second could get two codes; lock a per-type row if it ever happens.
            $found = fetchDisplayRows($conn, "SELECT base_code FROM display_assets WHERE asset_type = ? AND sc_tag = ? AND base_code <> '' ORDER BY updated_at DESC, id DESC LIMIT 1", "ss", $assetType, $scTag);
            $baseCode = $found[0]["base_code"] ?? daNewBaseCode($conn, $scTag);
            $sharedCode = ($isCreativesOwner ? "CR-" : "SM-") . $scTag . "-" . $baseCode;
            $firstId = 0;

            for ($i = 0; $i < $count; $i++) {
                $displayCode = $sharedCode . "/" . bin2hex(random_bytes(6));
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

                if ($i === 0) $firstId = mysqli_insert_id($conn);
            }

            logDisplayAsset($conn, $firstId, $sharedCode, "CREATE_ASSET", "Added " . daPcs($count) . " to " . smName() . " storage.", "SM");
            mysqli_commit($conn);
            flashDisplay("success", "Added " . daPcs($count) . " to " . $sharedCode . ".");
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets("#storage");
    }

    // Every movement is "N pieces of one shared code": each row posts its first piece id plus a quantity.
    $targetBranch = strtoupper(trim($_POST["target_branch"] ?? ""));
    $returnReason = trim($_POST["return_reason"] ?? "") ?: "Branch pull out / return to " . smName();
    $daMoves = [
        "bulk_assign_assets" => ["sm", "canAssignAsset", "#storage", "ASSIGN_TO_BRANCH", "status = 'FOR_RECEIVE', current_location = ?, assigned_branch = ?, assigned_by = ?, assigned_at = NOW()", "ssi", [$targetBranch, $targetBranch, $user_id]],
        "bulk_receive_branch_assets" => ["branch", "canReceiveToBranchAsset", "#forReceive", "RECEIVE_TO_BRANCH", "status = 'IN_USE', branch_received_by = ?, branch_received_at = NOW()", "i", [$user_id]],
        "bulk_pull_out_assets" => ["branch", "canPullOutAsset", "#myAssets", "PULL_OUT_TO_SM", "status = 'FOR_RETURN', return_requested_by = ?, return_requested_at = NOW(), return_reason = ?", "is", [$user_id, $returnReason]],
        "bulk_receive_return_assets" => ["sm", "canReceiveReturnAsset", "#returnQueue", "RECEIVE_RETURN_TO_SM", "status = 'IN_STORAGE', current_location = 'SM', assigned_branch = NULL, received_by = ?, received_at = NOW(), return_reason = NULL", "i", [$user_id]],
        "delete_asset" => ["sm", "canDeleteAsset", "#storage", "DELETE_ASSET", "", "", []],
    ];

    if (isset($daMoves[$action])) {
        [$who, $can, $hash, $logAction, $set, $types, $params] = $daMoves[$action];

        if (!($who === "sm" ? isSmUser($role) : isBranchUser($role))) {
            flashDisplay("error", $who === "sm" ? "Only SM / Stock Control can do this." : "Only branch users can do this.");
            redirectDisplayAssets($hash);
        }

        if ($action === "bulk_assign_assets" && !in_array($targetBranch, $ALL_BRANCHES, true)) {
            flashDisplay("error", "Please select a valid branch.");
            redirectDisplayAssets($hash);
        }

        $assetIds = is_array($_POST["asset_ids"] ?? null) ? array_unique(array_map("intval", $_POST["asset_ids"])) : [];

        if (count($assetIds) === 0) {
            flashDisplay("error", "Please select at least one display asset.");
            redirectDisplayAssets($hash);
        }

        $done = [];

        mysqli_begin_transaction($conn);

        try {
            foreach ($assetIds as $assetId) {
                $asset = getDisplayAssetById($conn, $assetId);
                $qty = intval($_POST["qty"][$assetId] ?? 0);

                if (!$asset || !$can($asset, $role, $branch)) {
                    throw new Exception("This list changed since you opened it. Please try again. Nothing was changed.");
                }
                if ($qty < 1) throw new Exception("Enter a quantity of at least 1.");

                $code = daSharedCode($asset);
                $ids = daPickIds($conn, $asset, $qty);
                if (count($ids) !== $qty) {
                    throw new Exception("Only " . daPcs(count($ids)) . " of " . $code . " available. Nothing was changed.");
                }

                $in = implode(",", array_fill(0, $qty, "?"));
                $stmt = mysqli_prepare($conn, $set === "" ? "DELETE FROM display_assets WHERE id IN ($in)" : "UPDATE display_assets SET $set WHERE id IN ($in)");
                $bind = array_merge($params, $ids);
                if ($stmt) mysqli_stmt_bind_param($stmt, $types . str_repeat("i", $qty), ...$bind);

                if (!$stmt || !mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== $qty) {
                    throw new Exception("Failed to update " . $code . ". Nothing was changed.");
                }

                $pcs = daPcs($qty) . " of " . $code;
                $text = [
                    "bulk_assign_assets" => "Sent $pcs to $targetBranch; waiting for branch receive.",
                    "bulk_receive_branch_assets" => "Branch received $pcs.",
                    "bulk_pull_out_assets" => "Branch marked $pcs for return to " . smName() . ". Reason: $returnReason",
                    "bulk_receive_return_assets" => smName() . " received $pcs back from " . ($asset["assigned_branch"] ?: $asset["current_location"]) . ".",
                    "delete_asset" => "Deleted $pcs (wrong record) from " . smName() . " storage.",
                ][$action];
                $logBranch = $action === "bulk_assign_assets" ? $targetBranch : ($who === "sm" ? "SM" : $branch);
                logDisplayAsset($conn, $assetId, $code, $logAction, $text, $logBranch);
                $done[] = $text;
            }

            mysqli_commit($conn);
            flashDisplay("success", implode(" ", $done));
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flashDisplay("error", $e->getMessage());
        }

        redirectDisplayAssets($hash);
    }
}

$search = trim($_GET["display_search"] ?? "");
$statusFilter = trim($_GET["status_filter"] ?? "");
$branchFilter = trim($_GET["branch_filter"] ?? "");
$scTagFilter = trim($_GET["sc_tag_filter"] ?? "");
$hasFilters = ($search !== "" || $statusFilter !== "" || $branchFilter !== "" || $scTagFilter !== "");

$assets = [];

if (isSmUser($role)) {
    $assets = fetchDisplayRows($conn, "SELECT * FROM display_assets WHERE " . daPoolSql() . " ORDER BY updated_at DESC, id DESC");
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
foreach ($ALL_BRANCHES as $b) {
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
foreach ($ALL_BRANCHES as $b) {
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

/* Branch view: one card per shared code + status; $mode "receive" | "pullout" | "". */
function renderDaBranchCards($rows, $mode, $emptyMessage) {
    if (count($rows) === 0) {
        echo '<p class="empty">' . h($emptyMessage) . '</p>';
        return;
    }
    echo '<div class="da-cards">';
    foreach (daGroupRows($rows) as $asset) {
        $assetId = intval($asset["id"]);
        $qty = intval($asset["qty"]);
        $code = daSharedCode($asset);
        [$moveDate, $caption] = daMovement($asset);
        $after = $mode === "pullout" ? " to " . smName() : "";
        $verb = $mode === "pullout" ? "Pull Out" : "Receive";
        ?>
        <div class="da-item">
            <span class="da-asset"><?php echo h($asset["asset_type"]); ?></span>
            <span class="da-code"><b><?php echo h($code); ?></b></span>
            <?php if (empty($GLOBALS["isCreativesOwner"])): ?><small class="da-muted"><?php echo h($asset["sc_tag"]); ?></small><?php endif; ?>
            <div class="da-row">
                <span class="pill <?php echo statusClassDisplay($asset["status"]); ?>"><?php echo h(daStatusLabel($asset["status"])); ?></span>
                <b><?php echo daPcs($qty); ?></b>
                <small class="da-muted"><?php echo h(($caption !== "" ? $caption . " " : "") . ($moveDate ? date("M d, Y", strtotime($moveDate)) : "")); ?></small>
            </div>
            <?php if ($asset["status"] === "FOR_RETURN" && !empty($asset["return_reason"])): ?>
                <small class="da-muted">Return note: <?php echo h($asset["return_reason"]); ?></small>
            <?php endif; ?>
            <?php if ($mode !== ""): ?>
                <form method="POST" onsubmit="return daConfirmCard(this);">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="<?php echo $mode === "pullout" ? "bulk_pull_out_assets" : "bulk_receive_branch_assets"; ?>">
                    <input type="hidden" name="asset_ids[]" value="<?php echo $assetId; ?>">
                    <label class="da-qty-pick"><?php echo $verb; ?>
                        <input type="number" class="da-num" name="qty[<?php echo $assetId; ?>]" min="1" max="<?php echo $qty; ?>" value="<?php echo $qty; ?>" required>
                        of <?php echo $qty; ?></label>
                    <button type="submit" class="btn <?php echo $mode === "pullout" ? "btn-warning" : "btn-success"; ?>" data-da-verb="<?php echo $verb; ?>" data-da-after="<?php echo h($after); ?>" data-code="<?php echo h($code); ?>"><?php echo h($verb . " " . $qty . $after); ?></button>
                </form>
                <?php if ($mode === "receive"): ?><small class="da-muted">Short delivery? Enter what arrived; the rest stays For Receive.</small><?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }
    echo '</div>';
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

        /* SM view (V2.890) */
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        .main [hidden] { display: none !important; }
        .da-head { align-items: center; padding: 20px 24px; }
        .da-head h1 { font-size: 28px; }
        .da-create .panel-body { border-top: 0; }
        .da-create-hint { margin: 10px 0 0; }
        .btn:focus-visible, .da-chip:focus-visible, .da-icon-btn:focus-visible, .tab-btn:focus-visible { outline: 3px solid #93b4ff; outline-offset: 2px; }
        .btn-sm { padding: 7px 12px; font-size: 12px; }
        .da-toolbar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin: -6px 0 14px; }
        .da-toolbar input[type="search"] { flex: 1 1 280px; max-width: 460px; }
        .da-toolbar select { width: 140px; }
        .da-card { overflow: visible; padding: 16px; }
        .da-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
        .da-chip { border: 1px solid #d9e3fb; background: #fff; color: #244a95; border-radius: 999px; padding: 7px 12px; font-size: 12px; font-weight: bold; cursor: pointer; }
        .da-chip span { color: #64748b; margin-left: 2px; }
        .da-chip.is-zero { opacity: .55; }
        .da-chip.active { background: #244a95; border-color: #244a95; color: #fff; }
        .da-chip.active span { color: #dbe6ff; }
        .da-table { min-width: 720px; }
        .da-table th { position: sticky; top: 0; z-index: 1; padding: 10px 12px; }
        .da-table td { padding: 9px 12px; }
        .da-check-col { width: 44px; }
        .da-check-col input, .da-group-head input { width: 17px; height: 17px; cursor: pointer; }
        .da-actions-col { text-align: right; white-space: nowrap; width: 1%; }
        .da-actions-col a.da-print { box-sizing: border-box; margin-right: 6px; text-decoration: none; vertical-align: middle; }
        .da-code { font-family: Consolas, "Courier New", monospace; font-size: 14px; color: #64748b; letter-spacing: .02em; }
        .da-code b { color: #0b2453; font-family: inherit; font-size: 15px; }
        .da-muted { color: #64748b; }
        .da-caption { display: block; font-size: 12px; }
        .da-asset { font-weight: bold; color: #0b2453; }
        .da-icon-btn { border: 0; background: transparent; color: #64748b; width: 32px; height: 32px; border-radius: 8px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; vertical-align: middle; }
        .da-icon-btn:hover { background: #eef3ff; color: #244a95; }
        .da-delete:hover { background: #ffe9e9; color: #b42318; }
        .da-group-row td { background: #f6f9ff; padding: 8px 12px; border-bottom: 1px solid #e1e8f7; }
        .da-group-head { display: flex; align-items: center; gap: 10px; }
        .da-group-head b { color: #244a95; }
        .da-group-head .da-collapse { margin-left: auto; }
        .da-more-row td { text-align: center; background: #fbfdff; }
        .da-nomatch { margin: 14px 0 0; text-align: center; color: #64748b; font-weight: bold; }
        .da-selbar { position: sticky; bottom: 12px; z-index: 5; margin-top: 12px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 10px 12px; border-radius: 14px; background: #0b2453; color: #fff; box-shadow: 0 12px 30px rgba(11,36,83,.28); }
        .da-selbar select { width: 200px; padding: 9px 10px; }
        .da-assign-panel { flex-basis: 100%; background: #fff; color: #172033; border-radius: 12px; padding: 14px 16px; display: flex; flex-direction: column; gap: 10px; }
        .da-ap-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .da-ap-hint { color: #5f6f86; font-size: 13px; margin: 0; }
        .da-seg { border: 1px solid #cfdced; background: #fff; color: #172033; font: inherit; font-weight: 700; padding: 9px 16px; border-radius: 8px; cursor: pointer; }
        .da-seg small { font-weight: 600; opacity: .75; }
        .da-seg[aria-pressed="true"] { background: #244a95; border-color: #244a95; color: #fff; }
        .da-ap-search { margin-left: auto; width: 240px; max-width: 100%; padding: 9px 12px; border: 1px solid #cfdced; border-radius: 8px; background: #f7faff; font: inherit; }
        .da-ap-group { display: flex; gap: 12px; align-items: flex-start; }
        .da-ap-group[hidden], .da-bchip[hidden] { display: none; }
        .da-ap-gname { flex: none; width: 74px; padding-top: 9px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #5f6f86; }
        .da-ap-chips { display: flex; flex-wrap: wrap; gap: 8px; flex: 1; min-width: 0; }
        .da-bchip { width: 68px; padding: 8px 0; border: 1px solid #cfdced; background: #f7faff; color: #172033; font: inherit; font-size: 13px; font-weight: 700; border-radius: 8px; text-align: center; cursor: pointer; }
        .da-bchip[aria-pressed="true"] { background: #244a95; border-color: #244a95; color: #fff; }
        .da-ap-more { display: none !important; background: #eef2f8 !important; color: #244a95 !important; }
        .da-ap-target { font-weight: 600; opacity: .85; margin-right: auto; }
        .da-selcount { font-weight: bold; margin-right: auto; }
        .da-selbar .btn-light { background: rgba(255,255,255,.14); color: #fff; }

        .da-table tbody tr[data-asset-id].da-sel td { background: #f6f9ff !important; }
        .da-qty-pick { display: inline-flex; align-items: center; gap: 8px; margin: 0; white-space: nowrap; color: #5f6f86 !important; font-size: 13px !important; }
        .da-qty-pick[hidden], .da-qty-all[hidden] { display: none; }
        .da-num { width: 72px; height: 40px; border: 1px solid #9fb4e0; border-radius: 8px; text-align: center; font-size: 15px !important; font-weight: 700 !important; }
        .da-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr)); gap: 12px; }
        .da-item { border: 1px solid #e1e8f7; border-radius: 14px; padding: 14px; display: flex; flex-direction: column; gap: 8px; }
        .da-item form { display: flex; flex-direction: column; gap: 8px; margin: 0; }
        .da-item form .btn { min-height: 44px !important; }
        .da-row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .da-dialog { border: 0; border-radius: 16px; padding: 20px; width: min(420px, 92vw); color: #172033; box-shadow: 0 14px 40px rgba(11,36,83,.28); }
        .da-dialog::backdrop { background: rgba(11,36,83,.45); }
        .da-dialog form { display: flex; flex-direction: column; gap: 12px; margin: 0; }
        .da-dialog h2, .da-dialog p { margin: 0; }

        @media (max-width: 760px) {
            .da-head h1 { font-size: 22px; }
            .da-table { min-width: 0; }
            .da-table thead { display: none; }
            .da-table, .da-table tbody { display: block; }
            .da-table tr[data-asset-id] { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; padding: 10px 6px; border-bottom: 1px solid #eef1f5; }
            .da-table tr[data-asset-id] td { border: 0; padding: 0; width: auto; }
            .da-table tr[data-asset-id] td.da-actions-col { margin-left: auto; }
            .da-table tr.da-group-row, .da-table tr.da-more-row, .da-table tr.sub-row { display: block; }
            .da-table tr.da-group-row td, .da-table tr.da-more-row td, .da-table tr.sub-row td { display: block; }
            .da-table-wrap { border: 0; }
            .da-selbar { position: static; }
            .da-selbar select { flex: 1 1 140px; width: auto; }
            .da-selcount { flex-basis: 100%; }
            .da-ap-group { flex-direction: column; gap: 4px; }
            .da-ap-gname { width: auto; padding-top: 0; }
            .da-ap-chips { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); }
            .da-bchip { width: auto; padding: 11px 0; }
            .da-ap-search { margin-left: 0; width: 100%; }
            .da-assign-panel:not(.is-all) .da-bextra { display: none; }
            .da-ap-more:not([hidden]) { display: inline-block !important; align-self: flex-start; }
        }

        @media (max-width: 1100px) {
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
    <?php if (isSmUser($role)): ?>
    <div class="page-header da-head">
        <div>
            <h1>Display Asset / Stuchi</h1>
            <p>Create and print codes, assign to branches, and receive returns.</p>
        </div>
        <button type="button" class="btn btn-primary" id="daCreateToggle" aria-expanded="false" aria-controls="daCreatePanel">+ Create Codes</button>
    </div>

    <div class="panel da-create" id="daCreatePanel" hidden>
        <form method="POST" class="panel-body">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="bulk_create_assets">
            <div class="form-grid">
                <div class="form-group">
                    <label for="daAssetType">Asset type</label>
                    <input type="text" id="daAssetType" name="asset_type" value="STUCHI" required>
                </div>
                <?php if (!$isCreativesOwner): ?>
                <div class="form-group">
                    <label for="daScTag">SC tag</label>
                    <select id="daScTag" name="sc_tag" required>
                        <option value="">Select SC</option>
                        <?php foreach ($SC_TAGS as $tag): ?>
                            <option value="<?php echo h($tag); ?>" <?php echo $sc_tag_session === $tag ? "selected" : ""; ?>><?php echo h($tag); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="daCount">How many?</label>
                    <input type="number" id="daCount" name="asset_count" value="1" min="1" max="100" required>
                </div>
                <button type="submit" class="btn btn-primary">Create codes</button>
            </div>
            <p class="hint da-create-hint">One code per asset type and SC: adding more of the same type reuses its code. Use Print labels on the row when you are ready, then cut on the dashed lines and stick one on each stuchi.</p>
        </form>
    </div>
    <?php else: ?>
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
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="message"><?php echo h($success); ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <?php if (!isSmUser($role)): ?>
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
                            <?php foreach ($ALL_BRANCHES as $b): ?>
                                <option value="<?php echo h($b); ?>" <?php echo $branchFilter === $b ? "selected" : ""; ?>>
                                    <?php echo h($b); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <?php if (!$isCreativesOwner): ?>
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
                <?php endif; ?>

                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="display_assets.php" class="btn btn-light">Clear</a>
            </form>
        </div>
    </details>

    <?php endif; ?>

    <?php if (isSmUser($role)): ?>
        <div class="tab-bar da-tabs" role="tablist" aria-label="Display asset views">
            <button type="button" class="tab-btn active" data-tab-target="storage">
                <?php echo h(smName()); ?> Storage <span class="pill green"><?php echo count($smStorage); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="branchAssets">
                At Branches <span class="pill blue"><?php echo count($branchAssets); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="returnQueue">
                Return Queue <span class="pill orange"><?php echo count($returnQueue); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="history">
                History <span class="pill gray"><?php echo count($historyLogs); ?></span>
            </button>
        </div>

        <div class="da-toolbar" id="daToolbar">
            <input type="search" id="daSearch" data-live-preserve placeholder="Search code, type, SC, branch..." aria-label="Search display assets" autocomplete="off">
            <?php if (!$isCreativesOwner): ?>
            <select id="daScFilter" data-live-preserve aria-label="Filter by SC tag">
                <option value="">All SC</option>
                <?php foreach ($SC_TAGS as $tag): ?>
                    <option value="<?php echo h($tag); ?>"><?php echo h($tag); ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <?php if ($hasFilters): ?>
                <span class="pill orange">Link filter: <?php echo h(trim($search . " " . $statusFilter . " " . $branchFilter . " " . $scTagFilter)); ?></span>
                <a href="display_assets.php" class="btn btn-light btn-sm">Show all</a>
            <?php endif; ?>
        </div>

        <div class="card tab-section active-tab da-card" id="tab-storage" data-tab="storage">
            <?php renderSmAssetTable($smStorage, "storage", $role, "bulkAssignAssetsForm", $ALL_BRANCHES, "No display assets in " . smName() . " storage yet. Use + Create Codes to add some."); ?>
            <p class="hint">One code for each asset type and SC. You pick how many to send; the code stays the same at the branch.</p>

            <form method="POST" id="bulkAssignAssetsForm" class="da-selbar" data-da-selbar data-da-stay="<?php echo h(smName()); ?> Storage" hidden onsubmit="return validateBulkAction(this);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="bulk_assign_assets">
                <div class="da-assign-panel" id="daAssignPanel" data-live-preserve>
                    <div class="da-ap-row">
                        <b>1. Company</b>
                        <button type="button" class="da-seg" data-co="OC" aria-pressed="false">Ocampos <small><?php echo count($BRANCHES); ?> branches</small></button>
                        <button type="button" class="da-seg" data-co="SW" aria-pressed="false">Silverworks <small><?php echo count($SW_BRANCHES); ?> branches</small></button>
                        <input type="search" id="daAssignSearch" class="da-ap-search" placeholder="Search branch code..." aria-label="Search branch code" autocomplete="off" disabled>
                    </div>
                    <div class="da-ap-row"><b>2. Branch</b><span class="da-ap-hint" id="daAssignHint">Choose a company first.</span></div>
                    <?php foreach ([["OC", "Ocampos", $BRANCHES], ["SW", "Stores", $SW_GROUPS["STORE"]], ["SW", "Kiosks", $SW_GROUPS["KIOSK"]], ["SW", "Other", $SW_GROUPS["OTHER"]]] as [$apCo, $apName, $apList]): ?>
                        <?php if (count($apList) === 0) continue; ?>
                        <div class="da-ap-group" data-co="<?php echo h($apCo); ?>" hidden>
                            <span class="da-ap-gname"><?php echo h($apName); ?> <small><?php echo count($apList); ?></small></span>
                            <div class="da-ap-chips">
                                <?php foreach ($apList as $apI => $apCode): ?>
                                    <button type="button" class="da-bchip<?php echo $apI >= 12 ? " da-bextra" : ""; ?>" data-code="<?php echo h($apCode); ?>" aria-pressed="false"><?php echo h($apCode); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-light btn-sm da-ap-more" id="daAssignMore" hidden>Show all branches</button>
                    <p class="da-ap-hint" id="daAssignNone" hidden>No branch matches your search.</p>
                    <input type="hidden" name="target_branch" id="daAssignBranch" value="">
                </div>
                <span class="da-selcount" data-selected-counter="bulkAssignAssetsForm">0 selected</span>
                <span class="da-ap-target" id="daAssignTarget"></span>
                <script>
                (function () {
                    var panel = document.getElementById("daAssignPanel"); if (!panel) return;
                    var hidden = document.getElementById("daAssignBranch"), search = document.getElementById("daAssignSearch");
                    var hint = document.getElementById("daAssignHint"), none = document.getElementById("daAssignNone"), more = document.getElementById("daAssignMore");
                    var target = document.getElementById("daAssignTarget");
                    var company = "", names = { OC: "Ocampos", SW: "Silverworks" };
                    function paint() {
                        var q = search.value.trim().toUpperCase(), shown = 0;
                        panel.querySelectorAll(".da-seg").forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.co === company ? "true" : "false"); });
                        panel.querySelectorAll(".da-ap-group").forEach(function (g) {
                            var on = g.dataset.co === company, any = 0;
                            g.querySelectorAll(".da-bchip").forEach(function (c) {
                                var ok = !q || c.dataset.code.indexOf(q) !== -1; c.hidden = !ok; if (ok) any++;
                                c.setAttribute("aria-pressed", c.dataset.code === hidden.value ? "true" : "false");
                            });
                            g.hidden = !on || any === 0; if (on) shown += any;
                        });
                        panel.classList.toggle("is-all", panel.dataset.all === "1" || q !== "");
                        more.hidden = !company || q !== "" || panel.dataset.all === "1";
                        none.hidden = !company || shown > 0;
                        hint.textContent = company ? (hidden.value ? "Selected: " + hidden.value : "Pick a branch.") : "Choose a company first.";
                        target.textContent = hidden.value ? "→ " + names[company] + " / " + hidden.value : "";
                        search.disabled = !company;
                        if (window.daSyncSelection) daSyncSelection("bulkAssignAssetsForm");
                    }
                    panel.addEventListener("click", function (e) {
                        var seg = e.target.closest(".da-seg"), chip = e.target.closest(".da-bchip");
                        if (seg) { company = seg.dataset.co; hidden.value = ""; search.value = ""; panel.dataset.all = ""; paint(); }
                        else if (chip) { hidden.value = chip.dataset.code; paint(); }
                        else if (e.target === more) { panel.dataset.all = "1"; paint(); }
                    });
                    search.addEventListener("input", paint);
                    var form = panel.closest("form");
                    form.addEventListener("reset", function () { company = ""; hidden.value = ""; search.value = ""; paint(); });
                    paint();
                })();
                </script>
                <button type="submit" class="btn btn-primary" data-da-verb="Assign">Assign</button>
                <button type="button" class="btn btn-light" data-da-print="bulkAssignAssetsForm">Print labels</button>
                <button type="button" class="btn btn-light" data-da-clear="bulkAssignAssetsForm">Clear</button>
            </form>
        </div>

        <?php foreach ([["branchAssets", $branchAssets, $branchGroups, "branchAssets", "", "No display assets at branches."], ["returnQueue", $returnQueue, $returnGroups, "return", "bulkReceiveReturnForm", "No display assets waiting for return. Branch pull outs show up here."]] as [$tabKey, $tabRows, $tabGroups, $tabMode, $tabForm, $tabEmpty]): ?>
            <div class="card tab-section da-card" id="tab-<?php echo h($tabKey); ?>" data-tab="<?php echo h($tabKey); ?>">
                <div class="da-chips" role="group" aria-label="Filter by branch">
                    <button type="button" class="da-chip active" data-da-branch="" aria-pressed="true">All <span><?php echo count($tabRows); ?></span></button>
                    <?php foreach ($tabGroups as $groupName => $groupRows): ?>
                        <?php if (count($groupRows) === 0 && ($groupName === "OTHERS" || in_array($groupName, $SW_BRANCHES, true))) continue; ?>
                        <button type="button" class="da-chip<?php echo count($groupRows) === 0 ? " is-zero" : ""; ?>" data-da-branch="<?php echo h($groupName); ?>" aria-pressed="false"><?php echo h($groupName); ?> <span><?php echo count($groupRows); ?></span></button>
                    <?php endforeach; ?>
                </div>

                <?php renderSmAssetTable($tabRows, $tabMode, $role, $tabForm, $ALL_BRANCHES, $tabEmpty); ?>

                <?php if ($tabForm !== ""): ?>
                    <form method="POST" id="<?php echo h($tabForm); ?>" class="da-selbar" data-da-selbar hidden onsubmit="return validateBulkAction(this);">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="bulk_receive_return_assets">
                        <span class="da-selcount" data-selected-counter="<?php echo h($tabForm); ?>">0 selected</span>
                        <button type="submit" class="btn btn-success" data-da-verb="Receive" data-da-to="<?php echo h(smName()); ?>">Receive to <?php echo h(smName()); ?></button>
                        <button type="button" class="btn btn-light" data-da-print="<?php echo h($tabForm); ?>">Print labels</button>
                        <button type="button" class="btn btn-light" data-da-clear="<?php echo h($tabForm); ?>">Clear</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="tab-bar">
            <button type="button" class="tab-btn active" data-tab-target="forReceive">
                For Receive <span class="pill purple"><?php echo count($myForReceive); ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab-target="myAssets">
                <?php echo h($branch); ?> Assets <span class="pill blue"><?php echo count($myAssets); ?></span>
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
            <p class="hint">Display assets assigned by <?php echo h(smName()); ?> will appear here first. Receive them before they move to your active branch display assets.</p>

            <?php renderDaBranchCards($myForReceive, "receive", "No display assets waiting for branch receive."); ?>
        </div>

        <div class="card tab-section" id="tab-myAssets" data-tab="myAssets">
            <h2><?php echo h($branch); ?> Display Assets</h2>
            <p class="hint">Only active display assets received by your branch are shown here.</p>

            <?php renderDaBranchCards($myAssets, "pullout", "No active display assets assigned to your branch."); ?>
        </div>

        <div class="card tab-section" id="tab-forReturn" data-tab="forReturn">
            <h2>For Pull Out / Return to <?php echo h(smName()); ?></h2>
            <p class="hint">These assets are already marked for return and are waiting for <?php echo h(smName()); ?> to receive them.</p>
            <?php renderDaBranchCards($myForReturn, "", "No display assets for pull out."); ?>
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

    <?php if (isSmUser($role)): ?>
    <dialog class="da-dialog" id="daDeleteDialog" aria-labelledby="daDeleteTitle">
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="delete_asset">
            <input type="hidden" name="asset_ids[]" value="">
            <h2 id="daDeleteTitle">Delete wrong records</h2>
            <p data-da-del-info></p>
            <label class="da-qty-pick">How many to delete? <input type="number" class="da-num" min="1" value="1" required></label>
            <p class="da-muted">This cannot be undone.</p>
            <div class="da-row">
                <button type="submit" class="btn btn-danger" data-da-verb="Delete">Delete 1 pc</button>
                <button type="button" class="btn btn-light" data-da-del-cancel>Cancel</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>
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

/* SM view: client-side search, SC/branch filter, paging, sticky selection bar, quantities, labels.
   State lives here and is re-applied after a live page sync (morph resets classes/hidden). */
const DA_PAGE = 20;
const daState = { collapsed: {}, limit: {}, branch: {}, createOpen: false };

function daSelected(formId) {
    return Array.from(document.querySelectorAll('.asset-check[data-bulk-form="' + formId + '"]:checked'));
}

function daPicked(formId) {
    return daSelected(formId).map(function(check) {
        const input = check.closest("tr").querySelector(".da-num");
        return { id: check.value, qty: parseInt(input.value, 10) || 0, max: parseInt(input.max, 10) || 0 };
    });
}

function daSyncSelection(formId) {
    const bar = document.getElementById(formId);
    if (!bar || !bar.hasAttribute("data-da-selbar")) return;

    document.querySelectorAll('.asset-check[data-bulk-form="' + formId + '"]').forEach(function(check) {
        const row = check.closest("tr");
        const pick = row.querySelector(".da-qty-pick");
        row.classList.toggle("da-sel", check.checked);
        row.querySelector(".da-qty-all").hidden = check.checked;
        pick.hidden = !check.checked;
        pick.querySelector("input").disabled = !check.checked;
    });

    const picked = daPicked(formId);
    const total = picked.reduce(function(sum, p) { return sum + p.qty; }, 0);
    bar.hidden = picked.length === 0;
    // A dirty form pauses the live page sync so the ticked rows are not wiped.
    if (picked.length > 0) bar.setAttribute("data-ordesk-live-dirty", "1"); else bar.removeAttribute("data-ordesk-live-dirty");

    const counter = bar.querySelector("[data-selected-counter]");
    if (counter) {
        const stay = picked.reduce(function(sum, p) { return sum + p.max - p.qty; }, 0);
        counter.textContent = total + (total === 1 ? " pc" : " pcs") + " selected" + (bar.dataset.daStay ? " \u00B7 " + stay + " stay in " + bar.dataset.daStay : "");
    }

    const submit = bar.querySelector("button[type=submit]");
    const branch = bar.querySelector('[name="target_branch"]');
    const to = branch ? branch.value : submit.dataset.daTo;
    submit.textContent = submit.dataset.daVerb + " " + total + (to ? " to " + to : "");

    document.querySelectorAll('.da-all-check[data-bulk-form="' + formId + '"]').forEach(function(box) {
        const checks = Array.from(box.closest("table").querySelectorAll('tr[data-match="1"] .asset-check'));
        const on = checks.filter(function(check) { return check.checked; }).length;
        box.checked = checks.length > 0 && on === checks.length;
        box.indeterminate = on > 0 && on < checks.length;
    });
}

function validateBulkAction(form) {
    const branch = form.querySelector('[name="target_branch"]');
    if (branch && branch.value === "") {
        alert("Please select a branch first.");
        return false;
    }
    return confirm(form.querySelector("button[type=submit]").textContent.trim() + "?");
}

function daConfirmCard(form) {
    const button = form.querySelector("button[type=submit]");
    return confirm(button.dataset.daVerb + " " + form.querySelector(".da-num").value + " pc(s) of " + button.dataset.code + button.dataset.daAfter + "?");
}

document.addEventListener("input", function(event) {
    const input = event.target;
    if (!input.classList.contains("da-num")) return;
    if (input.getAttribute("form")) { daSyncSelection(input.getAttribute("form")); return; }
    const form = input.closest("form");
    const button = form.querySelector("button[type=submit]");
    const count = input.value || 0;
    form.setAttribute("data-ordesk-live-dirty", "1");
    button.textContent = button.dataset.daVerb + " " + count + (button.dataset.daAfter || (form.closest("dialog") ? (count === "1" ? " pc" : " pcs") : ""));
});

function daApply(card) {
    const searchBox = document.getElementById("daSearch");
    const scBox = document.getElementById("daScFilter");
    const q = searchBox ? searchBox.value.trim().toLowerCase() : "";
    const sc = scBox ? scBox.value : "";
    const branch = daState.branch[card.id] || "";
    let total = 0;

    card.querySelectorAll("tbody[data-da-group]").forEach(function(body) {
        const key = card.id + "|" + body.dataset.daGroup;
        const limit = daState.limit[key] || DA_PAGE;
        const collapsed = !!daState.collapsed[key];
        let matched = 0;

        body.querySelectorAll("tr[data-asset-id]").forEach(function(row) {
            const ok = (!q || row.dataset.search.indexOf(q) !== -1) && (!sc || row.dataset.sc === sc) && (!branch || row.dataset.branch === branch);
            row.dataset.match = ok ? "1" : "0";
            if (ok) matched++;
            row.hidden = !ok || collapsed || matched > limit;
            const note = body.querySelector('tr[data-note-for="' + row.dataset.assetId + '"]');
            if (note) note.hidden = row.hidden;
        });

        body.hidden = matched === 0;
        const count = body.querySelector("[data-da-group-count]");
        if (count) count.textContent = matched;
        const toggle = body.querySelector(".da-collapse");
        if (toggle) {
            toggle.textContent = collapsed ? "Show" : "Hide";
            toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
        }
        const more = body.querySelector(".da-more-row");
        if (more) {
            const left = matched - limit;
            more.hidden = collapsed || left <= 0;
            more.querySelector("button").textContent = "Show more (" + left + " left)";
        }
        total += matched;
    });

    const nomatch = card.querySelector(".da-nomatch");
    if (nomatch) {
        nomatch.hidden = !card.querySelector("tr[data-asset-id]") || total > 0;
        nomatch.textContent = q ? 'No assets match "' + q + '".' : "No assets match this filter.";
    }

    card.querySelectorAll(".da-chip").forEach(function(chip) {
        const on = (chip.dataset.daBranch || "") === branch;
        chip.classList.toggle("active", on);
        chip.setAttribute("aria-pressed", on ? "true" : "false");
    });
}

function daApplyAll() {
    const toolbar = document.getElementById("daToolbar");
    if (!toolbar) return;
    const active = document.querySelector(".tab-section.active-tab");
    toolbar.hidden = !!active && active.dataset.tab === "history";
    const panel = document.getElementById("daCreatePanel");
    if (panel) {
        panel.hidden = !daState.createOpen;
        document.getElementById("daCreateToggle").setAttribute("aria-expanded", daState.createOpen ? "true" : "false");
    }
    document.querySelectorAll(".da-card").forEach(daApply);
    document.querySelectorAll("[data-da-selbar]").forEach(function(form) { daSyncSelection(form.id); });
}

document.addEventListener("input", function(event) {
    if (event.target.id === "daSearch") {
        daState.limit = {};
        daApplyAll();
    }
});

document.addEventListener("change", function(event) {
    const target = event.target;
    if (target.id === "daScFilter") {
        daState.limit = {};
        daApplyAll();
        return;
    }
    if (target.classList.contains("da-all-check")) {
        const scope = target.closest("table");
        scope.querySelectorAll('tr[data-match="1"] .asset-check').forEach(function(check) { check.checked = target.checked; });
        daSyncSelection(target.dataset.bulkForm);
        return;
    }
    if (target.classList.contains("asset-check")) daSyncSelection(target.dataset.bulkForm);
});

document.addEventListener("click", function(event) {
    const card = event.target.closest(".da-card");

    const chip = event.target.closest(".da-chip");
    if (chip && card) {
        daState.branch[card.id] = chip.dataset.daBranch || "";
        daApply(card);
        return;
    }

    const more = event.target.closest(".da-more");
    if (more && card) {
        const key = card.id + "|" + more.closest("tbody").dataset.daGroup;
        daState.limit[key] = (daState.limit[key] || DA_PAGE) + DA_PAGE;
        daApply(card);
        return;
    }

    const copy = event.target.closest("[data-da-copy]");
    if (copy) {
        const done = function() {
            copy.title = "Copied";
            copy.style.color = "#16a34a";
            setTimeout(function() { copy.title = "Copy code"; copy.style.color = ""; }, 1200);
        };
        if (navigator.clipboard) navigator.clipboard.writeText(copy.dataset.daCopy).then(done, function() { window.prompt("Copy this code:", copy.dataset.daCopy); });
        else window.prompt("Copy this code:", copy.dataset.daCopy);
        return;
    }

    const print = event.target.closest("[data-da-print]");
    if (print) {
        const picked = daPicked(print.dataset.daPrint);
        const total = picked.reduce(function(sum, p) { return sum + p.qty; }, 0);
        if (total === 0) return;
        if (total > 300) {
            alert("You can print up to 300 labels at a time. You selected " + total + ".");
            return;
        }
        window.open("display_assets.php?labels=" + picked.map(function(p) { return p.id + ":" + p.qty; }).join(","), "_blank");
        return;
    }

    const clear = event.target.closest("[data-da-clear]");
    if (clear) {
        daSelected(clear.dataset.daClear).forEach(function(check) { check.checked = false; });
        daSyncSelection(clear.dataset.daClear);
        return;
    }

    const del = event.target.closest("[data-da-delete]");
    if (del) {
        const dialog = document.getElementById("daDeleteDialog");
        const form = dialog.querySelector("form");
        const num = form.querySelector(".da-num");
        form.querySelector('[name="asset_ids[]"]').value = del.dataset.daDelete;
        num.name = "qty[" + del.dataset.daDelete + "]";
        num.max = del.dataset.max;
        num.value = 1;
        form.querySelector("button[type=submit]").textContent = "Delete 1 pc";
        form.querySelector("[data-da-del-info]").textContent = del.dataset.code + " \u00B7 " + del.dataset.max + " in storage";
        form.setAttribute("data-ordesk-live-dirty", "1");
        dialog.showModal();
        return;
    }

    if (event.target.closest("[data-da-del-cancel]")) {
        document.getElementById("daDeleteDialog").close();
        return;
    }

    if (event.target.closest("#daCreateToggle")) {
        daState.createOpen = !daState.createOpen;
        daApplyAll();
        if (daState.createOpen) document.getElementById("daAssetType").focus();
        return;
    }

    if (event.target.closest(".tab-btn")) daApplyAll();
});

// Cancel and Esc both end here; "close" does not bubble, hence capture.
document.addEventListener("close", function(event) {
    if (event.target.id === "daDeleteDialog") event.target.querySelector("form").removeAttribute("data-ordesk-live-dirty");
}, true);

function setupDisplayAssetLiveControls() {
    setupTabs();

    // Opened from a notification link (?display_search=...) with no tab: jump to the tab that has the asset.
    if (!window.location.hash && document.getElementById("daToolbar")) {
        const first = Array.from(document.querySelectorAll(".da-card")).find(function(card) { return card.querySelector("tr[data-asset-id]"); });
        if (first && !first.classList.contains("active-tab")) activateTab(first.dataset.tab);
    }
    daApplyAll();
}

document.addEventListener("DOMContentLoaded", setupDisplayAssetLiveControls);
document.addEventListener("ordesk:live-page-updated", setupDisplayAssetLiveControls);
</script>

</body>
</html>
