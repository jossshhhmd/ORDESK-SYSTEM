<?php
/* PATCH 357: Custom-access users keep the normal Home page instead of legacy role redirects. */
/* PATCH 261: OMOA Home includes one-way SW Asia Goldsmith support visibility. */
/* PATCH 256: System-wide role-based Home experience; Dashboard is now Home in the UI. */
/* PATCH 247: Reports-only Stock Control viewers land directly on Jobs Reports. */
/* PATCH 200: OGAL Goldsmith work is routed and counted under OFJI / Stock Control */
/* PATCH 198: Direct Goldsmith Routing + Shadow Monitoring Dashboard */
/* PATCH 197: Auditless Jobs Dashboard */
/* PATCH 182: Add Completed Deliveries to PMMD Delivery Queue Graph */
/* PATCH 181: PMMD Completed Deliveries Dashboard + Live History */
/* PATCH 180: PMMD Live Dashboard Sync + Browser Alerts + Completed History */
/* PATCH 179: PMMD Mobile Courier Dashboard + 72-Hour Transit Queue */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 73: Dashboard Activity Logs Column Safety Fix
Ocampo's Operations Hub
- One dashboard.php for all users
- Dashboard content changes based on role / department / branch / SC tag
- Standard dashboard design based on approved Figma direction
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/admin_control.php";
require_once __DIR__ . "/helpers/access.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$hasCustomModuleAccess = function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access();
if (!$hasCustomModuleAccess && function_exists("ordesk_is_sw_asia_branch") && ordesk_is_sw_asia_branch()) {
    header("Location: jobs_ticketing.php?mode=my_jobs");
    exit;
}

if (!$hasCustomModuleAccess && function_exists("ordesk_is_stock_report_viewer") && ordesk_is_stock_report_viewer()) {
    header("Location: reports.php?type=jobs");
    exit;
}

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");
$sc_tag = strtoupper($_SESSION["sc_tag"] ?? "");
$genericBillingRequestsEnabled = function_exists("ordesk_generic_billing_requests_enabled") ? ordesk_generic_billing_requests_enabled() : true;

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function dashboardTableExists($conn, $tableName) {
    if (!$conn) return false;

    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");

    return $result && mysqli_num_rows($result) > 0;
}

function dashboardCount($conn, $sql) {
    if (!$conn) return 0;

    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function dashboardPreparedCount($conn, $sql, $types = "", ...$params) {
    if (!$conn) return 0;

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

function dashboardFetchRows($conn, $sql, $limit = 6) {
    if (!$conn) return [];

    $rows = [];
    $result = mysqli_query($conn, $sql . " LIMIT " . intval($limit));

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function dashboardTableColumns($conn, $tableName) {
    if (!$conn) return [];

    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$safeTable`");

    $columns = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $columns[] = $row["Field"];
        }
    }

    return $columns;
}

function dashboardColumnExists($conn, $tableName, $columnName) {
    return in_array($columnName, dashboardTableColumns($conn, $tableName), true);
}

function dashboardFirstValue($row, $keys, $fallback = "-") {
    foreach ($keys as $key) {
        if (isset($row[$key]) && trim((string)$row[$key]) !== "") {
            return $row[$key];
        }
    }

    return $fallback;
}

function dashboardSafeActivityRows($conn, $limit = 6) {
    if (!dashboardTableExists($conn, "activity_logs")) {
        return [];
    }

    $columns = dashboardTableColumns($conn, "activity_logs");

    if (count($columns) === 0) {
        return [];
    }

    $orderColumn = "";
    foreach (["created_at", "updated_at", "timestamp", "date_created", "id"] as $candidate) {
        if (in_array($candidate, $columns, true)) {
            $orderColumn = $candidate;
            break;
        }
    }

    $orderSql = $orderColumn !== "" ? " ORDER BY `$orderColumn` DESC" : "";
    return dashboardFetchRows($conn, "SELECT * FROM activity_logs" . $orderSql, $limit);
}

function dashboardPreparedRows($conn, $sql, $types = "", $limit = 6, ...$params) {
    if (!$conn) return [];

    $rows = [];
    $sql .= " LIMIT " . intval($limit);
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

function dashboardStatusClass($status) {
    $status = strtoupper((string)$status);

    if (in_array($status, ["COMPLETED", "RECEIVED", "IN_STORAGE", "ACTIVE", "ADL_APPROVED", "RELEASED"], true)) return "green";
    if (in_array($status, ["PENDING", "FOR_RECEIVE", "SENT_TO_SM", "FOR_PMMD_PICKUP", "HANDED_OVER", "READY FOR DISPATCH", "RETURNED_FOR_REVISION"], true)) return "blue";
    if (in_array($status, ["IN TRANSIT", "IN_TRANSIT", "FOR_RETURN", "APPROVED", "PENDING_ADL_APPROVAL", "ADL_PARTIALLY_APPROVED", "PROCESSING", "READY_FOR_RELEASE", "PARTIALLY_RELEASED"], true)) return "orange";
    if (in_array($status, ["CANCELLED", "REJECTED", "DELETED", "ADL_REJECTED"], true)) return "red";

    return "gray";
}

function dashboardAdminToneClass($value) {
    $value = strtoupper(trim((string)$value));

    if (in_array($value, ["CRITICAL", "HIGH", "ERROR", "FAILED", "MISSING", "REJECTED", "CANCELLED"], true)) return "red";
    if (in_array($value, ["MEDIUM", "WARNING", "PENDING", "FOR_REVIEW", "DRAFT", "PREVIEW"], true)) return "orange";
    if (in_array($value, ["LOW", "INFO", "ACTIVE", "OPEN", "IN_PROGRESS"], true)) return "blue";
    if (in_array($value, ["DONE", "COMPLETED", "APPROVED", "IMPORTED", "SUCCESS"], true)) return "green";

    return "gray";
}

function renderStatCard($title, $value, $subtext = "", $liveKey = "") {
    $liveAttribute = $liveKey !== "" ? ' data-pmmd-card="' . h($liveKey) . '"' : "";
    ?>
    <div class="stat-card"<?php echo $liveAttribute; ?>>
        <h3><?php echo h($title); ?></h3>
        <p><?php echo h($value); ?></p>
        <small><?php echo h($subtext); ?></small>
    </div>
    <?php
}

function renderModuleTile($title, $description, $href, $initial = "") {
    $initial = $initial !== "" ? $initial : strtoupper(substr($title, 0, 1));
    ?>
    <a class="module-tile" href="<?php echo h($href); ?>">
        <div class="tile-icon"><?php echo h($initial); ?></div>
        <div>
            <strong><?php echo h($title); ?></strong>
            <span><?php echo h($description); ?></span>
        </div>
    </a>
    <?php
}

function dashboardAddPendingTask(&$tasks, $title, $count, $description, $href, $tone = "blue") {
    $count = intval($count);

    if ($count <= 0) {
        return;
    }

    $tasks[] = [
        "title" => $title,
        "count" => $count,
        "description" => $description,
        "href" => $href,
        "tone" => $tone
    ];
}

function renderPendingTasks($tasks) {
    ?>
    <div class="panel pending-panel">
        <div class="panel-head">
            <div>
                <h2>What Needs Your Attention</h2>
                <p class="panel-sub">Current items that need action from your role or workspace.</p>
            </div>
            <span class="pill <?php echo count($tasks) > 0 ? "blue" : "green"; ?>">
                <?php echo count($tasks) > 0 ? intval(array_sum(array_column($tasks, "count"))) . " pending" : "All clear"; ?>
            </span>
        </div>

        <?php if (count($tasks) > 0): ?>
            <div class="pending-grid">
                <?php foreach ($tasks as $task): ?>
                    <a class="pending-task" href="<?php echo h($task["href"]); ?>">
                        <span class="pending-count <?php echo h($task["tone"]); ?>"><?php echo intval($task["count"]); ?></span>
                        <span>
                            <strong><?php echo h($task["title"]); ?></strong>
                            <small><?php echo h($task["description"]); ?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                No action items need your attention right now.
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function renderBillingActionCenter($tasks) {
    ?>
    <div class="panel billing-action-panel">
        <div class="panel-head">
            <div>
                <h2>What Needs Your Attention</h2>
                <p class="panel-sub">Open the exact Billing work that needs review. No extra queue hunting.</p>
            </div>
            <span class="pill <?php echo count($tasks) > 0 ? "blue" : "green"; ?>">
                <?php echo count($tasks) > 0 ? intval(array_sum(array_column($tasks, "count"))) . " pending" : "All clear"; ?>
            </span>
        </div>
        <?php if (count($tasks) > 0): ?>
            <div class="billing-action-list">
                <?php foreach ($tasks as $task): ?>
                    <a class="billing-action-row" href="<?php echo h($task["href"]); ?>">
                        <span class="pending-count <?php echo h($task["tone"]); ?>"><?php echo intval($task["count"]); ?></span>
                        <span class="billing-action-copy">
                            <strong><?php echo h($task["title"]); ?></strong>
                            <small><?php echo h($task["description"]); ?></small>
                        </span>
                        <span class="billing-action-open">Open</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">No Billing actions need your attention right now.</div>
        <?php endif; ?>
    </div>
    <?php
}


function renderHomeUpdates($updates, $reminder = "") {
    ?>
    <div class="panel home-updates-panel">
        <div class="panel-head">
            <div>
                <h2>Updates &amp; Reminders</h2>
                <p class="panel-sub">Useful workspace updates without extra navigation.</p>
            </div>
        </div>

        <div class="home-update-list">
            <?php foreach (array_slice($updates, 0, 4) as $item): ?>
                <div class="home-update-row">
                    <div class="home-update-copy">
                        <strong><?php echo h($item[0] ?? "Update"); ?></strong>
                        <small><?php echo h($item[2] ?? ""); ?></small>
                    </div>
                    <span class="home-update-value"><?php echo h($item[1] ?? "-"); ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ($reminder !== ""): ?>
                <div class="home-reminder">
                    <span class="home-reminder-icon" aria-hidden="true">i</span>
                    <span><?php echo h($reminder); ?></span>
                </div>
            <?php elseif (count($updates) === 0): ?>
                <div class="empty-state">No additional updates right now.</div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function renderHomeQuickActions($modules) {
    $usable = [];
    foreach ($modules as $module) {
        $href = trim((string)($module[2] ?? ""));
        if ($href === "" || $href === "#") continue;
        $usable[] = $module;
        if (count($usable) >= 5) break;
    }
    ?>
    <div class="panel home-quick-panel">
        <div class="panel-head home-quick-head">
            <div>
                <h2>Quick Actions</h2>
                <p class="panel-sub">Common actions for this workspace.</p>
            </div>
        </div>
        <div class="home-quick-grid">
            <?php foreach ($usable as $module): ?>
                <a class="home-quick-action" href="<?php echo h($module[2]); ?>">
                    <span class="home-quick-icon" aria-hidden="true"><?php echo h($module[3] ?? strtoupper(substr((string)$module[0], 0, 1))); ?></span>
                    <span class="home-quick-copy">
                        <strong><?php echo h($module[0]); ?></strong>
                        <small><?php echo h($module[1]); ?></small>
                    </span>
                    <span class="home-quick-arrow" aria-hidden="true">›</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}


function renderBars($labels, $values) {
    $max = max(array_merge($values, [1]));
    $colors = [
        ["#7DA2FF", "#2E5DBD"],
        ["#67E8F9", "#14B8A6"],
        ["#C084FC", "#8B5CF6"],
        ["#FCD34D", "#F59E0B"],
        ["#FCA5A5", "#EF4444"],
        ["#93C5FD", "#38BDF8"]
    ];
    ?>
    <div class="bar-wrap">
        <?php foreach ($labels as $i => $label): ?>
            <?php
                $value = intval($values[$i] ?? 0);
                $height = max(8, round(($value / $max) * 150));
                $color = $colors[$i % count($colors)];
            ?>
            <div class="bar-item">
                <div class="bar-value"><?php echo $value; ?></div>
                <div
                    class="bar"
                    style="height: <?php echo $height; ?>px; background: linear-gradient(180deg, <?php echo h($color[0]); ?>, <?php echo h($color[1]); ?>);"
                ></div>
                <div class="bar-label"><?php echo h($label); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

function renderActivityTable($rows, $columns, $emptyText = "No recent records found.") {
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <th><?php echo h($column); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($row as $cell): ?>
                                <td><?php echo $cell; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?php echo count($columns); ?>" class="empty"><?php echo h($emptyText); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function dashboardPmmdLivePayload($conn, $userId) {
    $payload = [
        "counts" => [
            "for_pickup" => 0,
            "in_transit" => 0,
            "handed_over" => 0,
            "completed" => 0,
            "active" => 0
        ],
        "recent" => [],
        "completed" => [],
        "pickup_alerts" => [],
        "server_time" => date("Y-m-d H:i:s")
    ];

    if (!dashboardTableExists($conn, "pouches")) {
        return $payload;
    }

    $payload["counts"]["for_pickup"] = dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'FOR_PMMD_PICKUP'");
    $payload["counts"]["in_transit"] = dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'IN_TRANSIT'");
    $payload["counts"]["handed_over"] = dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'HANDED_OVER'");
    $payload["counts"]["active"] = $payload["counts"]["for_pickup"] + $payload["counts"]["in_transit"];

    $completedPmmdMarkers = [];

    if (dashboardColumnExists($conn, "pouches", "pmmd_pickup_user_id")) {
        $completedPmmdMarkers[] = "COALESCE(pmmd_pickup_user_id, 0) > 0";
    }

    if (dashboardColumnExists($conn, "pouches", "pmmd_handover_user_id")) {
        $completedPmmdMarkers[] = "COALESCE(pmmd_handover_user_id, 0) > 0";
    }

    if (dashboardColumnExists($conn, "pouches", "in_transit_at")) {
        $completedPmmdMarkers[] = "in_transit_at IS NOT NULL";
    }

    if (dashboardColumnExists($conn, "pouches", "handed_over_at")) {
        $completedPmmdMarkers[] = "handed_over_at IS NOT NULL";
    }

    $completedWhere = "";
    if (count($completedPmmdMarkers) > 0) {
        $completedWhere = "status = 'COMPLETED' AND (" . implode(" OR ", $completedPmmdMarkers) . ")";
        $payload["counts"]["completed"] = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS total FROM pouches WHERE " . $completedWhere
        );
    }

    $recentWhere = "status IN ('FOR_PMMD_PICKUP','IN_TRANSIT','HANDED_OVER')";
    if ($completedWhere !== "") {
        $recentWhere .= " OR (" . $completedWhere . ")";
    }

    $recentRows = dashboardFetchRows(
        $conn,
        "SELECT id, pouch_code, source_branch, target_branch, status, updated_at FROM pouches WHERE (" . $recentWhere . ") ORDER BY updated_at DESC",
        8
    );

    foreach ($recentRows as $row) {
        $source = strtoupper((string)($row["source_branch"] ?? ""));
        $target = strtoupper((string)($row["target_branch"] ?? ""));

        $payload["recent"][] = [
            "id" => intval($row["id"] ?? 0),
            "pouch_code" => (string)($row["pouch_code"] ?? ""),
            "source" => $source === "SM" ? "STOCK CONTROL" : ($source !== "" ? $source : "-"),
            "target" => $target === "SM" ? "STOCK CONTROL" : ($target !== "" ? $target : "-"),
            "status" => strtoupper((string)($row["status"] ?? "")),
            "updated_at" => (string)($row["updated_at"] ?? "")
        ];
    }

    if ($completedWhere !== "") {
        $completedRows = dashboardFetchRows(
            $conn,
            "SELECT id, pouch_code, source_branch, target_branch, status, updated_at FROM pouches WHERE " . $completedWhere . " ORDER BY updated_at DESC",
            10
        );

        foreach ($completedRows as $row) {
            $source = strtoupper((string)($row["source_branch"] ?? ""));
            $target = strtoupper((string)($row["target_branch"] ?? ""));

            $payload["completed"][] = [
                "id" => intval($row["id"] ?? 0),
                "pouch_code" => (string)($row["pouch_code"] ?? ""),
                "source" => $source === "SM" ? "STOCK CONTROL" : ($source !== "" ? $source : "-"),
                "target" => $target === "SM" ? "STOCK CONTROL" : ($target !== "" ? $target : "-"),
                "status" => "COMPLETED",
                "received_at" => (string)($row["updated_at"] ?? "")
            ];
        }
    }

    $pickupRows = dashboardFetchRows(
        $conn,
        "SELECT id, pouch_code, source_branch, target_branch, updated_at FROM pouches WHERE status = 'FOR_PMMD_PICKUP' ORDER BY updated_at DESC",
        20
    );

    foreach ($pickupRows as $row) {
        $source = strtoupper((string)($row["source_branch"] ?? ""));
        $target = strtoupper((string)($row["target_branch"] ?? ""));

        $payload["pickup_alerts"][] = [
            "id" => intval($row["id"] ?? 0),
            "pouch_code" => (string)($row["pouch_code"] ?? ""),
            "source" => $source === "SM" ? "STOCK CONTROL" : ($source !== "" ? $source : "-"),
            "target" => $target === "SM" ? "STOCK CONTROL" : ($target !== "" ? $target : "-"),
            "updated_at" => (string)($row["updated_at"] ?? "")
        ];
    }

    return $payload;
}

$isAdmin = $role === "ADMIN";
$isCeo = $role === "CEO";
$isSm = $isAdmin || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : ($role === "STOCK_CONTROL"));
$isPmmd = function_exists("ordesk_is_pmmd_team")
    ? ordesk_is_pmmd_team()
    : (in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["PMMD", "PMDD"], true));
$isRetail = $role === "RETAIL";
$isBilling = function_exists("ordesk_is_billing_team") ? ordesk_is_billing_team() : in_array($department, ["BILLING", "BILLING AND COLLECTION"], true);
$isHr = $department === "HR";
$isAdminOffice = $department === "ADMIN OFFICE";
$isCreatives = in_array($department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true);
$isAudit = function_exists("ordesk_is_audit_team") ? ordesk_is_audit_team() : ($department === "AUDIT");
$isAdl = $department === "ADL";
$isAccounting = function_exists("ordesk_is_accounting_team") && ordesk_is_accounting_team();
$accSummary = ["SUBMITTED" => 0, "IN_REVIEW" => 0, "FOR_LGT" => 0, "FOR_LOG" => 0, "RETURNED" => 0, "APPROVED" => 0, "PAID" => 0, "PAID_MONTH" => 0];
if ($isAccounting && !$hasCustomModuleAccess) {
    require_once __DIR__ . "/helpers/accounting_payments.php";
    if (ap_ready($conn)) {
        try { $accSummary = array_merge($accSummary, ap_summary($conn, ap_actor())); } catch (Throwable $e) { error_log("Accounting Home summary failed: " . $e->getMessage()); }
    }
}

// PATCH 357: Custom Access replaces the legacy role dashboard surface. Module pages still
// keep their own workflow/ownership rules, but Home must not leak cards from unassigned modules.
if ($hasCustomModuleAccess) {
    $isSm = false;
    $isPmmd = false;
    $isRetail = false;
    $isBilling = false;
    $isHr = false;
    $isAdminOffice = false;
    $isCreatives = false;
    $isAudit = false;
    $isAdl = false;
    $isAccounting = false;
}

if (($_GET["ajax"] ?? "") === "pmmd_live") {
    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

    if (!$isPmmd) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "PMMD access required."]);
        exit;
    }

    echo json_encode([
        "success" => true,
        "data" => dashboardPmmdLivePayload($conn, $user_id)
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$hasItems = dashboardTableExists($conn, "items_master");
$hasUsers = dashboardTableExists($conn, "users");
$hasLogs = dashboardTableExists($conn, "activity_logs");
$hasActivityCreatedAt = $hasLogs ? dashboardColumnExists($conn, "activity_logs", "created_at") : false;
$hasPouches = dashboardTableExists($conn, "pouches");
$hasDisplayAssets = dashboardTableExists($conn, "display_assets");
$hasBillingTickets = dashboardTableExists($conn, "billing_tickets");
$hasBookletUsed = dashboardTableExists($conn, "booklet_used_submissions");
$hasBookletRequests = dashboardTableExists($conn, "booklet_requests");
$hasBookletRanges = dashboardTableExists($conn, "booklet_request_ranges");
$hasCardTickets = dashboardTableExists($conn, "billing_card_tickets");
$hasCardPayments = dashboardTableExists($conn, "billing_card_ticket_payments");
$hasHrTickets = dashboardTableExists($conn, "hr_tickets");
$hasDeptRequests = dashboardTableExists($conn, "department_inventory_requests");
$hasSupplyRequests = dashboardTableExists($conn, "office_supply_requests");
$hasSupplyItems = dashboardTableExists($conn, "office_supply_items");
$hasJobTickets = dashboardTableExists($conn, "job_tickets");
$hasJobPaymentUpdates = dashboardTableExists($conn, "job_payment_updates");
$hasJobPartialPaymentStage = $hasJobTickets ? dashboardColumnExists($conn, "job_tickets", "partial_payment_stage") : false;
$hasAuditCharges = dashboardTableExists($conn, "audit_charges");
$hasAuditChargeMonitoring = dashboardTableExists($conn, "audit_charge_monitoring");
$hasAdjustmentRecords = dashboardTableExists($conn, "audit_adjustment_records");
$hasCreativeRequests = dashboardTableExists($conn, "creative_requests");
$hasCreativeMaterialDispatches = dashboardTableExists($conn, "creative_material_dispatches");

$branches = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG", "SWASIA"];

$pageTitle = "Operations Dashboard";
$pageSubtitle = "Role-based dashboard for Ocampo’s Operations Hub.";
$workspaceBadge = $role;
$contextBadge = $department ?: ($branch ?: "GENERAL");
$cards = [];
$modules = [];
$pendingTasks = [];
$dashboardJobsBillingCheckCount = 0;
$dashboardJobsPaymentVerificationCount = 0;
$dashboardBillingNoChargeCount = 0;
$dashboardBillingCardApprovalCount = 0;
$dashboardBillingBranchRequestCount = 0;
$billingDashboardCards = [];
$dashboardBranchJobsPaymentCount = 0;
$dashboardBranchJobsReceiveCount = 0;
$dashboardSmReleaseCount = 0;

if ($hasJobTickets && $isBilling) {
    $dashboardRegularJobWhere = "(
        (COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION') OR UPPER(COALESCE(job_no,'')) LIKE 'JOB-%')
        AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
    )";
    $dashboardBillingLegacyWhere = "status IN ('FOR_BILLING','FOR_VERIFICATION')
        AND (billing_date IS NULL OR COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL'))";
    $dashboardBillingActionWhere = $hasJobPartialPaymentStage
        ? "(COALESCE(partial_payment_stage,'') = 'FIRST_PAYMENT_VERIFICATION' OR ($dashboardBillingLegacyWhere))"
        : "($dashboardBillingLegacyWhere)";

    $dashboardJobsBillingCheckCount = dashboardCount(
        $conn,
        "SELECT COUNT(*) AS total FROM job_tickets WHERE $dashboardRegularJobWhere AND $dashboardBillingActionWhere"
    );
    $dashboardBillingNoChargeCount = dashboardCount(
        $conn,
        "SELECT COUNT(*) AS total FROM job_tickets
         WHERE $dashboardRegularJobWhere
           AND UPPER(COALESCE(payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')
           AND billing_date IS NULL
           AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK')"
    );

    if ($hasJobPaymentUpdates) {
        $dashboardJobsPaymentVerificationCount = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS total
             FROM job_payment_updates p
             JOIN job_tickets j ON j.id = p.job_id
             WHERE p.status = 'PENDING'
               AND ((COALESCE(j.ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION') OR UPPER(COALESCE(j.job_no,'')) LIKE 'JOB-%')
               AND UPPER(COALESCE(j.job_no,'')) NOT LIKE 'QTN-%')"
        );
    }
}

if ($hasJobTickets && $isRetail && $branch !== "") {
    $dashboardConvertedQuotationWhere = "(COALESCE(source_quotation_no,'') <> '' OR COALESCE(source_quotation_id,0) > 0)";
    $dashboardPendingPaymentExclusion = $hasJobPaymentUpdates
        ? " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id = job_tickets.id AND pu.status = 'PENDING')"
        : "";
    $dashboardWaitingFinalPaymentWhere = $hasJobPartialPaymentStage
        ? "COALESCE(partial_payment_stage,'') = 'WAITING_FINAL_PAYMENT'"
        : "0 = 1";
    $dashboardReadyForReceiveStageWhere = $hasJobPartialPaymentStage
        ? "(COALESCE(partial_payment_stage,'') = '' OR COALESCE(partial_payment_stage,'') IN ('READY_FOR_BRANCH_RELEASE','READY_FOR_BRANCH_RECEIVE'))"
        : "1 = 1";

    $dashboardBranchJobsPaymentCount = dashboardPreparedCount(
        $conn,
        "SELECT COUNT(*) AS total
         FROM job_tickets
         WHERE request_branch = ?
           AND COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION')
           AND (COALESCE(status,'') = 'WAITING_FINAL_PAYMENT' OR $dashboardWaitingFinalPaymentWhere)
           AND COALESCE(balance,0) > 0
           AND COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')
           $dashboardPendingPaymentExclusion",
        "s",
        $branch
    );

    $dashboardBranchJobsReceiveCount = dashboardPreparedCount(
        $conn,
        "SELECT COUNT(*) AS total
         FROM job_tickets
         WHERE request_branch = ?
           AND COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION')
           AND COALESCE(status,'') IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')
           AND billing_date IS NOT NULL
           AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))
           $dashboardPendingPaymentExclusion",
        "s",
        $branch
    );
}

if ($hasJobTickets && $isSm) {
    // Patch 197: Billing routes directly to the originating Branch; no SM final-release queue.
    $dashboardSmReleaseCount = 0;
}
$chartTitle = "Activity Summary";
$chartSubtitle = "Overview based on your assigned workspace.";
$chartLabels = [];
$chartValues = [];
$tableTitle = "Recent Activity";
$tableColumns = ["Reference", "Module", "Status"];
$tableRows = [];
$pmmdCompletedTableRows = [];
$tableEmptyText = "No recent records found.";
$noticeText = "Your dashboard changes based on the signed-in account.";
$smDashboardView = $_GET["sm_dashboard"] ?? "pouches";
$allowedSmDashboardViews = ["pouches", "jobs"];
if (!in_array($smDashboardView, $allowedSmDashboardViews, true)) {
    $smDashboardView = "pouches";
}

$adminDepartmentTableRows = [];
$adminActivityTableRows = [];
$adminFileActivityTableRows = [];
$adminImportTableRows = [];

if ($hasCustomModuleAccess) {
    $customModules = function_exists("ordesk_user_allowed_modules") ? ordesk_user_allowed_modules() : [];
    $customManageCount = 0;
    $customViewCount = 0;
    foreach ($customModules as $customModuleMeta) {
        if (($customModuleMeta["access_level"] ?? "VIEW") === "MANAGE") $customManageCount++;
        else $customViewCount++;
    }

    $pageTitle = "Custom Workspace";
    $pageSubtitle = "Only modules assigned by System Admin are shown in this workspace.";
    $workspaceBadge = "CUSTOM ACCESS";
    $contextBadge = $department ?: ($branch ?: "USER");
    $cards = [
        ["Assigned Modules", count($customModules), "Modules currently available to this account."],
        ["Manage Access", $customManageCount, "Modules where actions and updates are allowed."],
        ["View Only", $customViewCount, "Modules available for monitoring without changes."],
        ["System Support", "Available", "System Support stays available to every signed-in user."]
    ];
    $modules = [];
    foreach ($customModules as $customModuleKey => $customModuleMeta) {
        $customLabel = (string)($customModuleMeta["label"] ?? $customModuleKey);
        $customLevel = (string)($customModuleMeta["access_level"] ?? "VIEW");
        $customRoute = (string)($customModuleMeta["route"] ?? "dashboard.php");
        $modules[] = [
            $customLabel,
            $customLevel === "MANAGE" ? "Manage access assigned by System Admin." : "View-only access assigned by System Admin.",
            $customRoute,
            strtoupper(substr($customLabel, 0, 1))
        ];
    }
    $chartTitle = "Assigned Access Levels";
    $chartSubtitle = "Current custom permissions for this account.";
    $chartLabels = ["Manage", "View Only"];
    $chartValues = [$customManageCount, $customViewCount];
    $tableTitle = "Assigned Modules";
    $tableColumns = ["Module", "Access", "Workspace"];
    $tableEmptyText = "No optional modules are assigned yet. System Support remains available.";
    foreach ($customModules as $customModuleKey => $customModuleMeta) {
        $customLabel = (string)($customModuleMeta["label"] ?? $customModuleKey);
        $customLevel = (string)($customModuleMeta["access_level"] ?? "VIEW");
        $customRoute = (string)($customModuleMeta["route"] ?? "dashboard.php");
        $tableRows[] = [
            "<b>" . h($customLabel) . "</b>",
            '<span class="pill ' . ($customLevel === "MANAGE" ? "green" : "blue") . '">' . h($customLevel === "MANAGE" ? "Manage" : "View Only") . "</span>",
            '<a class="table-link" href="' . h($customRoute) . '">Open</a>'
        ];
    }
} elseif ($isCeo) {
    $pageTitle = "CEO Dashboard";
    $pageSubtitle = "Review requests waiting for your approval.";
    $workspaceBadge = "CEO";
    $contextBadge = "EXECUTIVE";
    $ceoPending = dashboardTableExists($conn, "ceo_approvals") ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM ceo_approvals WHERE status='PENDING'") : 0;
    $cards = [
        ["Workspace", "Executive", "CEO account is active and separated from System Admin controls."],
        ["Pending Approvals", $ceoPending, "Requests from departments waiting for your decision."],
        ["Notifications", "Available", "New approval requests also appear in your notifications."]
    ];
    $modules = [
        ["LGT Approvals", "Approve, return or decline department requests.", "ceo_approvals.php?mode=queue", "A"],
        ["Notifications", "Open the CEO notification center.", "notifications.php", "N"],
        ["Profile Settings", "Update account profile and password settings.", "profile.php", "P"]
    ];
    $chartTitle = "CEO Workspace";
    $chartSubtitle = "Requests waiting for your decision.";
    $chartLabels = ["Pending Approvals"];
    $chartValues = [$ceoPending];
    $tableTitle = "Executive Activity";
    $tableColumns = ["Item", "Status", "Date"];
    $tableRows = [];
    $tableEmptyText = "No LGT approval activity yet.";
    $noticeText = "Open LGT Approvals to review pending requests. System Admin controls remain separate.";
} elseif ($isAdmin) {
    $pageTitle = "System Control Overview";
    $pageSubtitle = "Admin-only dashboard for issue tracing, ticket monitoring, user activity, file access, and deployment checks.";
    $workspaceBadge = "ADMIN";
    $contextBadge = "CONTROL CENTER";

    $activeUsers = $hasUsers ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM users WHERE status = 'ACTIVE'") : 0;
    $logsToday = ($hasLogs && $hasActivityCreatedAt) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE DATE(created_at) = CURDATE()") : ($hasLogs ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM activity_logs") : 0);

    $adminTickets = adminControlTicketRows($conn, 120);
    $adminIssues = adminControlDetectIssues($conn, 160);
    $adminRecentActivity = adminControlRecentActivity($conn, 8);
    $adminFileActivity = adminControlFileActivity($conn, 8);
    $adminImportBatches = adminControlImportBatches($conn, 6);
    $adminDepartments = adminControlDepartmentRows($conn);

    usort($adminDepartments, function ($a, $b) {
        $issueCompare = intval($b["issues"] ?? 0) <=> intval($a["issues"] ?? 0);
        if ($issueCompare !== 0) return $issueCompare;
        return intval($b["active"] ?? 0) <=> intval($a["active"] ?? 0);
    });

    $activeWorkflows = 0;
    $completedWorkflows = 0;
    foreach ($adminTickets as $ticket) {
        if (!empty($ticket["is_final"])) {
            $completedWorkflows++;
        } else {
            $activeWorkflows++;
        }
    }

    $criticalIssues = 0;
    $highIssues = 0;
    $mediumIssues = 0;
    foreach ($adminIssues as $issue) {
        $severity = strtoupper((string)($issue["severity"] ?? ""));
        if ($severity === "CRITICAL") $criticalIssues++;
        if ($severity === "HIGH") $highIssues++;
        if ($severity === "MEDIUM") $mediumIssues++;
    }

    $hasFileLogs = dashboardTableExists($conn, "department_file_logs");
    $hasFileLogDate = $hasFileLogs ? dashboardColumnExists($conn, "department_file_logs", "created_at") : false;
    $fileLogsToday = ($hasFileLogs && $hasFileLogDate) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE DATE(created_at) = CURDATE()") : ($hasFileLogs ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs") : 0);

    $hasImportRows = dashboardTableExists($conn, "audit_import_rows");
    $hasImportValidation = $hasImportRows ? dashboardColumnExists($conn, "audit_import_rows", "validation_status") : false;
    $importErrorCount = $hasImportValidation ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_import_rows WHERE validation_status = 'ERROR'") : 0;

    $cards = [
        ["Active Workflows", $activeWorkflows, $completedWorkflows . " completed or final records."],
        ["Detected Issues", count($adminIssues), $criticalIssues . " critical / " . $highIssues . " high / " . $mediumIssues . " medium."],
        ["User Activity Today", $logsToday, $activeUsers . " active user accounts monitored."],
        ["File Access Today", $fileLogsToday, "Secure storage uploads, views, downloads, and archive logs."]
    ];

    $modules = [
        ["System Overview", "Open the full admin control center summary.", "admin_control_overview.php", "S"],
        ["Issue Center", "Review stuck workflows, missing files, and invalid statuses.", "admin_issue_center.php", "I"],
        ["Ticket Monitor", "Trace all department ticket records in one place.", "admin_ticket_monitor.php", "T"],
        ["User Activity", "Check user actions and recent system movements.", "admin_user_activity.php", "A"],
        ["File Access Logs", "Audit storage uploads, previews, downloads, and archives.", "file_access_logs.php", "F"],
        ["System Check", "Run route, database, and deployment readiness checks.", "system_check.php", "C"],
        ["Department Overview", "Compare active work and issue counts by module.", "admin_department_overview.php", "D"],
        ["Import Error Logs", "Review failed Audit Excel import rows.", "admin_import_error_logs.php", "E"],
        ["Users", "Manage accounts, departments, roles, and access.", "users.php", "U"]
    ];

    dashboardAddPendingTask($pendingTasks, "Critical / High Issues", $criticalIssues + $highIssues, "Priority system issues that need checking.", "admin_issue_center.php", $criticalIssues > 0 ? "red" : "orange");
    dashboardAddPendingTask($pendingTasks, "Active Ticket Monitor", $activeWorkflows, "Tickets still moving across all monitored modules.", "admin_ticket_monitor.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Import Errors", $importErrorCount, "Audit import rows with validation errors.", "admin_import_error_logs.php", "orange");
    dashboardAddPendingTask($pendingTasks, "File Activity Today", $fileLogsToday, "Secure storage actions recorded today.", "file_access_logs.php", "blue");

    $chartTitle = "Active Workflows by Module";
    $chartSubtitle = "Admin view of tickets that are not yet final.";
    foreach (array_slice($adminDepartments, 0, 6) as $departmentRow) {
        $chartLabels[] = (string)($departmentRow["module"] ?? "Module");
        $chartValues[] = intval($departmentRow["active"] ?? 0);
    }

    $tableTitle = "Priority Issue Watch";
    $tableColumns = ["Severity", "Issue", "Module", "Ticket", "Last Movement"];
    $tableEmptyText = "No priority issues detected right now.";
    foreach (array_slice($adminIssues, 0, 8) as $issue) {
        $ticket = $issue["ticket"] ?? [];
        $severity = strtoupper((string)($issue["severity"] ?? "INFO"));
        $ticketCode = adminControlFirstValue($ticket, ["code", "id"], "-");
        $ticketLink = $ticket["link"] ?? "#";

        $tableRows[] = [
            '<span class="pill ' . dashboardAdminToneClass($severity) . '">' . h($severity) . '</span>',
            '<b>' . h($issue["type"] ?? "Issue") . '</b><br><small>' . h($issue["message"] ?? "") . '</small>',
            h($ticket["module"] ?? "-"),
            '<a class="table-link" href="' . h($ticketLink) . '">' . h($ticketCode) . '</a><br><small>' . h($ticket["owner"] ?? "-") . '</small>',
            h($ticket["age_label"] ?? "-")
        ];
    }

    foreach (array_slice($adminDepartments, 0, 10) as $departmentRow) {
        $issueCount = intval($departmentRow["issues"] ?? 0);
        $adminDepartmentTableRows[] = [
            h($departmentRow["module"] ?? "-"),
            h($departmentRow["department"] ?? "-"),
            '<span class="pill blue">' . intval($departmentRow["active"] ?? 0) . ' active</span>',
            '<span class="pill green">' . intval($departmentRow["completed"] ?? 0) . ' final</span>',
            '<span class="pill ' . ($issueCount > 0 ? "red" : "green") . '">' . $issueCount . ' issue(s)</span>',
            h($departmentRow["last_activity"] ?? "-")
        ];
    }

    foreach ($adminRecentActivity as $activity) {
        $userMeta = trim((string)($activity["role"] ?? "") . " " . (string)($activity["branch"] ?? ""));
        $adminActivityTableRows[] = [
            h($activity["user_email"] ?? "-") . '<br><small>' . h($userMeta ?: "-") . '</small>',
            h($activity["action"] ?? "-"),
            h($activity["module"] ?? "-"),
            h($activity["reference_code"] ?? "-"),
            h(adminControlFormatDate($activity["created_at"] ?? ""))
        ];
    }

    foreach ($adminFileActivity as $fileActivity) {
        $adminFileActivityTableRows[] = [
            h($fileActivity["storage_scope"] ?? "-"),
            '<span class="pill ' . dashboardAdminToneClass($fileActivity["action"] ?? "INFO") . '">' . h($fileActivity["action"] ?? "-") . '</span>',
            h($fileActivity["user_email"] ?? "-") . '<br><small>' . h($fileActivity["department"] ?? ($fileActivity["role"] ?? "-")) . '</small>',
            h($fileActivity["details"] ?? "-"),
            h(adminControlFormatDate($fileActivity["created_at"] ?? ""))
        ];
    }

    foreach ($adminImportBatches as $batch) {
        $fileName = adminControlFirstValue($batch, ["original_file_name", "file_name", "source_file"], "-");
        $importType = adminControlFirstValue($batch, ["import_type", "type"], "-");
        $status = adminControlFirstValue($batch, ["status", "validation_status"], "-");
        $totalRows = adminControlFirstValue($batch, ["total_rows", "row_count", "processed_rows"], "0");
        $errorRows = adminControlFirstValue($batch, ["error_rows", "failed_rows", "error_count"], "0");

        $adminImportTableRows[] = [
            h($fileName),
            h($importType),
            '<span class="pill ' . dashboardAdminToneClass($status) . '">' . h($status) . '</span>',
            h($totalRows . " rows / " . $errorRows . " error(s)"),
            h(adminControlFormatDate($batch["created_at"] ?? ""))
        ];
    }
} elseif ($isSm) {
    $workspaceBadge = "STOCK CONTROL";
    $contextBadge = $sc_tag ?: "SM";

    if ($smDashboardView === "jobs") {
        $pageTitle = "Goldsmith Operations Dashboard";
        $pageSubtitle = "OFJI — Stock Control processes assigned tickets and monitors OFAR, OMOA, and OBIC without adding another approval step.";

        $jobsTotal = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets") : 0;
        $jobsMyGoldsmith = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')") : 0;
        $jobsShadow = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')") : 0;
        $jobsForBilling = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE status IN ('FOR_BILLING','FOR_VERIFICATION')") : 0;
        $jobsForBranchRelease = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','QTN_APPROVED')") : 0;

        $cards = [
            ["Total Tickets", $jobsTotal, "Jobs, BackJobs, and Quotations."],
            ["My Processing Queue", $jobsMyGoldsmith, "OFJI assigned to Stock Control."],
            ["Shadow Monitoring", $jobsShadow, "OFAR, OMOA, and OBIC active processing."],
            ["For Billing", $jobsForBilling, "Goldsmith-completed tickets waiting for Billing."],
            ["Back to Branch", $jobsForBranchRelease, "Release or client-confirmation tasks."]
        ];

        $modules = [
            ["My Goldsmith Queue", "Process OFJI assignments.", "goldsmith_accomplishments.php?view=my_queue", "G"],
            ["All Goldsmith Monitoring", "Shadow all selected Goldsmith work and timelines.", "goldsmith_accomplishments.php?view=monitoring", "M"],
            ["All Jobs Monitoring", "View Jobs, BackJobs, and current routing.", "jobs_ticketing.php?mode=in_progress", "J"],
            ["Completed Jobs", "Review closed job tickets.", "jobs_ticketing.php?mode=completed", "C"]
        ];

        $chartTitle = "Jobs by Branch";
        $chartSubtitle = "Branch job ticket distribution across the current records.";
        $chartLabels = $branches;
        foreach ($branches as $b) {
            $chartValues[] = $hasJobTickets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ?", "s", $b) : 0;
        }

        $tableTitle = "Recent Job Tickets";
        $tableColumns = ["Job No.", "Branch", "Status"];

        if ($hasJobTickets) {
            $rows = dashboardFetchRows($conn, "SELECT job_no, request_branch, status, updated_at FROM job_tickets ORDER BY updated_at DESC", 8);
            foreach ($rows as $r) {
                $tableRows[] = [
                    "<b>" . h($r["job_no"]) . "</b>",
                    h($r["request_branch"] ?: "-"),
                    '<span class="pill ' . dashboardStatusClass($r["status"]) . '">' . h(str_replace("_", " ", $r["status"])) . '</span>'
                ];
            }
        }
    } else {
        $pageTitle = "SM Dashboard";
        $pageSubtitle = "Stock Control workspace for pouch delivery, display assets, return queue, and branch monitoring.";

        $smPouchStorage = $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE current_branch = 'SM' AND status IN ('IN_STORAGE','COMPLETED')") : 0;
        $incomingPouches = $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE current_branch = 'SM' AND target_branch = 'SM' AND source_branch <> 'SM' AND status IN ('HANDED_OVER','SENT_TO_SM')") : 0;
        $displayStorage = $hasDisplayAssets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE current_location = 'SM' AND status = 'IN_STORAGE'") : 0;
        $displayReturns = $hasDisplayAssets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE status = 'FOR_RETURN'") : 0;
        $jobsForAction = $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')") : 0;

        $cards = [
            ["SM Pouches", $smPouchStorage, "Pouches currently stored in SM."],
            ["Incoming Pouches", $incomingPouches, "Branch pouches waiting for SM receive."],
            ["Display Storage", $displayStorage, "Stuchi/display assets inside SM."],
            ["Return Queue", $displayReturns, "Display assets waiting for SM receive."],
            ["My Goldsmith Queue", $jobsForAction, "OFJI tickets needing Stock Control action."]
        ];

        $modules = [
            ["Pouch Delivery", "Receive, assign, and monitor pouch records.", "pouch_delivery.php", "P"],
            ["Display Asset", "Create, assign, and receive returned stuchi.", "display_assets.php", "D"],
            ["Supply Requests", "Request office supplies directly from Admin Office.", "admin_supplies.php?mode=request&view=catalog", "S"],
            ["Goldsmith Queue", "Process OFJI assignments.", "goldsmith_accomplishments.php?view=my_queue", "G"],
            ["Reports", "Open report summaries.", "reports.php", "R"]
        ];

        $chartTitle = "Branch Pouch Overview";
        $chartSubtitle = "Overview based on your assigned workspace.";
        $chartLabels = $branches;
        foreach ($branches as $b) {
            $chartValues[] = $hasPouches ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE source_branch = ? OR target_branch = ? OR current_branch = ?", "sss", $b, $b, $b) : 0;
        }

        if ($hasPouches) {
            $rows = dashboardFetchRows($conn, "SELECT pouch_code, source_branch, current_branch, status, updated_at FROM pouches ORDER BY updated_at DESC", 6);
            foreach ($rows as $r) {
                $tableRows[] = [
                    "<b>" . h($r["pouch_code"]) . "</b>",
                    h(($r["source_branch"] ?: "-") . " → " . ($r["current_branch"] ?: "-")),
                    '<span class="pill ' . dashboardStatusClass($r["status"]) . '">' . h($r["status"]) . '</span>'
                ];
            }
        }
    }
} elseif ($isPmmd) {
    $pageTitle = "PMMD Courier Dashboard";
    $pageSubtitle = "Mobile-first pouch pickup, transit, and handover queue. The 72-hour delivery timer starts only when PMMD marks a pouch In Transit.";
    $workspaceBadge = "COURIER";
    $contextBadge = "PMMD";

    $pmmdLiveInitial = dashboardPmmdLivePayload($conn, $user_id);
    $pmmdForPickup = intval($pmmdLiveInitial["counts"]["for_pickup"] ?? 0);
    $pmmdInTransit = intval($pmmdLiveInitial["counts"]["in_transit"] ?? 0);
    $pmmdHandedOver = intval($pmmdLiveInitial["counts"]["handed_over"] ?? 0);
    $pmmdCompleted = intval($pmmdLiveInitial["counts"]["completed"] ?? 0);
    $pmmdActive = intval($pmmdLiveInitial["counts"]["active"] ?? 0);

    $cards = [
        ["For Pickup", $pmmdForPickup, "Pouches waiting for PMMD pickup."],
        ["In Transit", $pmmdInTransit, "72-hour delivery timer is running."],
        ["Handed Over", $pmmdHandedOver, "Waiting for the destination's final Receive Pouch action."],
        ["Completed Deliveries", $pmmdCompleted, "Pouches routed through PMMD and received by the destination."],
        ["Active Courier Queue", $pmmdActive, "Pickup and in-transit pouches needing PMMD action."]
    ];

    $modules = [
        ["Pouch Courier", "Open the mobile pickup, in-transit, and handover queue.", "pouch_delivery.php", "P"],
        ["Pouch Reports", "Review 72-hour delivery compliance from PMMD In Transit.", "reports.php?type=pouch", "R"]
    ];

    $chartTitle = "PMMD Delivery Queue";
    $chartSubtitle = "Courier stages and completed deliveries for pouches routed through PMMD.";
    $chartLabels = ["For Pickup", "In Transit", "Handed Over", "Completed"];
    $chartValues = [$pmmdForPickup, $pmmdInTransit, $pmmdHandedOver, $pmmdCompleted];

    $tableTitle = "Recent Courier Pouches";
    $tableColumns = ["Pouch", "Route", "Status"];
    $tableEmptyText = "No PMMD courier pouch records found.";

    foreach (($pmmdLiveInitial["recent"] ?? []) as $r) {
        $tableRows[] = [
            "<b>" . h($r["pouch_code"] ?? "") . "</b>",
            h(($r["source"] ?? "-") . " → " . ($r["target"] ?? "-")),
            '<span class="pill ' . dashboardStatusClass($r["status"] ?? "") . '">' . h(str_replace("_", " ", $r["status"] ?? "")) . '</span>'
        ];
    }

    foreach (($pmmdLiveInitial["completed"] ?? []) as $r) {
        $receivedAt = trim((string)($r["received_at"] ?? ""));
        $receivedTs = $receivedAt !== "" ? strtotime($receivedAt) : false;
        $receivedLabel = $receivedTs ? date("M j, Y h:i A", $receivedTs) : ($receivedAt !== "" ? $receivedAt : "-");
        $pmmdCompletedTableRows[] = [
            "<b>" . h($r["pouch_code"] ?? "") . "</b>",
            h(($r["source"] ?? "-") . " → " . ($r["target"] ?? "-")),
            h($receivedLabel)
        ];
    }
} elseif ($isRetail) {
    $pageTitle = ($branch ?: "Branch") . " Branch Dashboard";
    $pageSubtitle = "Branch-only dashboard. Shows data connected to your assigned branch only.";
    $workspaceBadge = "BRANCH";
    $contextBadge = $branch ?: "NO BRANCH";

    $branchPouches = ($hasPouches && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE source_branch = ? OR target_branch = ? OR current_branch = ?", "sss", $branch, $branch, $branch) : 0;
    $branchPouchReceive = ($hasPouches && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE target_branch = ? AND status IN ('HANDED_OVER','FOR_RECEIVE')", "s", $branch) : 0;
    $branchDisplay = ($hasDisplayAssets && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE assigned_branch = ? OR current_location = ?", "ss", $branch, $branch) : 0;
    $branchBilling = ($genericBillingRequestsEnabled && $hasBillingTickets && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch = ? OR receiver = ?", "ss", $branch, $branch) : 0;
    $branchSupplyRequests = ($hasSupplyRequests && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE branch = ? AND status<>'TEST_EXCLUDED'", "s", $branch) : 0;
    $branchSupplyActions = ($hasSupplyRequests && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE branch = ? AND status IN ('ADL_REJECTED','RETURNED_FOR_REVISION','RELEASED','PARTIALLY_RELEASED')", "s", $branch) : 0;
    $branchBookletCorrections = ($hasBookletUsed && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE branch=? AND status='RETURNED_FOR_CORRECTION'", "s", $branch) : 0;
    $branchBookletReceive = ($hasBookletRequests && $hasBookletRanges && $branch) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM booklet_requests r WHERE r.branch=? AND r.status IN ('PARTIALLY_RELEASED','RELEASED') AND EXISTS (SELECT 1 FROM booklet_request_ranges rr WHERE rr.request_id=r.id AND rr.received_at IS NULL)", "s", $branch) : 0;
    $branchBookletActions = $branchBookletCorrections + $branchBookletReceive;

    $cards = [
        ["Pouches", $branchPouches, $branch . " pouch records only."],
        ["For Receive", $branchPouchReceive, "SM pouches waiting for branch receive."],
        ["Supply Requests", $branchSupplyRequests, "Admin Office supply requests from this branch."],
        ["Supply Actions", $branchSupplyActions, "Returned requests or released supplies needing Branch action."],
        ["Display Assets", $branchDisplay, "Display assets connected to branch."],
        ["Booklet Actions", $branchBookletActions, "Booklet corrections or releases needing confirmation."]
    ];
    if ($genericBillingRequestsEnabled) {
        $cards[] = ["Billing Tickets", $branchBilling, "Billing submissions and dispatches."];
    }

    $modules = [
        ["Supply Requests", "Request supplies with mandatory ADL approval.", "admin_supplies.php?mode=request", "S"],
        ["Pouch Delivery", "Create and receive branch pouches.", "pouch_delivery.php", "P"],
        ["Display Asset", "Receive and return assigned stuchi.", "display_assets.php", "D"],
        ["BSR Ticketing", "Send BSR and manage blank-form requests.", "bsr_ticketing.php?mode=send", "B"],
        ["Booklet", "Submit used booklets and request new booklets.", "booklet_ticketing.php?page=home", "B"],
        ["Notifications", "Check branch pending actions.", "notifications.php", "N"]
    ];
    if ($genericBillingRequestsEnabled) {
        array_splice($modules, 3, 0, [["Billing Ticketing", "Submit and receive billing tickets.", "billing_ticketing.php", "B"]]);
    }

    $chartTitle = $branch . " Activity Summary";
    if ($genericBillingRequestsEnabled) {
        $chartLabels = ["Pouch", "Display", "Billing", "Receive"];
        $chartValues = [$branchPouches, $branchDisplay, $branchBilling, $branchPouchReceive];
    } else {
        $chartLabels = ["Pouch", "Display", "Supply", "Receive"];
        $chartValues = [$branchPouches, $branchDisplay, $branchSupplyRequests, $branchPouchReceive];
    }

    $recentRows = [];

    if ($hasPouches && $branch) {
        $rows = dashboardPreparedRows($conn, "SELECT pouch_code, status, updated_at FROM pouches WHERE source_branch = ? OR target_branch = ? OR current_branch = ? ORDER BY updated_at DESC", "sss", 3, $branch, $branch, $branch);
        foreach ($rows as $r) {
            $recentRows[] = ["Pouch", $r["pouch_code"], $r["status"]];
        }
    }

    if ($genericBillingRequestsEnabled && $hasBillingTickets && $branch) {
        $rows = dashboardPreparedRows($conn, "SELECT ticket_no, status, updated_at FROM billing_tickets WHERE sender_branch = ? OR receiver = ? ORDER BY updated_at DESC", "ss", 3, $branch, $branch);
        foreach ($rows as $r) {
            $recentRows[] = ["Billing", $r["ticket_no"], $r["status"]];
        }
    }

    foreach (array_slice($recentRows, 0, 6) as $r) {
        $tableRows[] = [
            h($r[0]),
            "<b>" . h($r[1]) . "</b>",
            '<span class="pill ' . dashboardStatusClass($r[2]) . '">' . h($r[2]) . '</span>'
        ];
    }
} elseif ($isHr) {
    $pageTitle = "HR Dashboard";
    $pageSubtitle = "Workspace for HR supply requests and 2LOG ticketing categories.";
    $workspaceBadge = "DEPARTMENT";
    $contextBadge = "HR";

    $hrRequests = $hasDeptRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM department_inventory_requests WHERE requester_department = 'HR'") : 0;
    $hrTickets = $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets") : 0;
    $openHrTickets = $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status = 'OPEN'") : 0;
    $urgentHrTickets = $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE priority = 'URGENT'") : 0;

    $cards = [
        ["Inventory Requests", $hrRequests, "Supply requests sent to Admin Office."],
        ["2LOG Tickets", $hrTickets, "All HR ticketing records."],
        ["Open Tickets", $openHrTickets, "Currently open HR tickets."],
        ["Urgent", $urgentHrTickets, "Urgent HR concerns."]
    ];

    $modules = [
        ["Inventory", "Request supplies from Admin Office.", "hr_inventory_request.php", "I"],
        ["Alliance Concern", "Alliance-related HR matters.", "hr_ticketing.php?type=alliance_concern", "A"],
        ["Allowances", "Allowance requests and concerns.", "hr_ticketing.php?type=allowances", "₱"],
        ["DOLE Relations", "DOLE and compliance concerns.", "hr_ticketing.php?type=dole_relations", "D"],
        ["Employee Relation", "Employee relation concerns.", "hr_ticketing.php?type=employee_relation", "E"]
    ];

    $chartTitle = "2LOG Ticketing Breakdown";
    $chartLabels = ["Alliance", "Allowances", "DOLE", "Employee"];
    $chartValues = [
        $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE category = 'alliance_concern'") : 0,
        $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE category = 'allowances'") : 0,
        $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE category = 'dole_relations'") : 0,
        $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE category = 'employee_relation'") : 0
    ];

    if ($hasHrTickets) {
        $rows = dashboardFetchRows($conn, "SELECT ticket_no, category, status FROM hr_tickets ORDER BY created_at DESC", 6);
        foreach ($rows as $r) {
            $tableRows[] = [
                "<b>" . h($r["ticket_no"]) . "</b>",
                h(str_replace("_", " ", strtoupper($r["category"]))),
                '<span class="pill ' . dashboardStatusClass($r["status"]) . '">' . h($r["status"]) . '</span>'
            ];
        }
    }
} elseif ($isBilling) {
    $pageTitle = "Billing Dashboard";
    $pageSubtitle = "Review payments, approvals, and Billing requests in one place.";
    $workspaceBadge = "DEPARTMENT";
    $contextBadge = "BILLING";

    $branchRequests = ($genericBillingRequestsEnabled && $hasBillingTickets) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch <> 'BILLING' AND receiver = 'BILLING'") : 0;
    $dispatches = ($genericBillingRequestsEnabled && $hasBillingTickets) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch = 'BILLING'") : 0;
    $inTransit = ($genericBillingRequestsEnabled && $hasBillingTickets) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE status = 'IN TRANSIT'") : 0;
    $completed = ($genericBillingRequestsEnabled && $hasBillingTickets) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE status = 'COMPLETED'") : 0;

    $dashboardBillingBranchRequestCount = ($genericBillingRequestsEnabled && $hasBillingTickets) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch <> 'BILLING' AND receiver = 'BILLING' AND status IN ('PENDING','NEED REVISION','APPROVED','RECEIVED')") : 0;
    $dashboardBillingCardApprovalCount = $hasCardTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')") : 0;
    $billingBookletVerify = $hasBookletUsed ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE status='FOR_VERIFICATION'") : 0;
    $billingBookletRequests = $hasBookletRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM booklet_requests WHERE status IN ('PENDING','ISSUE_REPORTED') OR (status='PARTIALLY_RELEASED' AND released_qty<requested_qty)") : 0;
    $regularPaymentChecks = max(0, intval($dashboardJobsBillingCheckCount) - intval($dashboardBillingNoChargeCount));

    $billingDashboardCards = [
        ["Payment Checks", $regularPaymentChecks, "Needs Billing review", "jobs_ticketing.php?mode=billing&task=payment"],
        ["Second Payments", $dashboardJobsPaymentVerificationCount, "New payment proof", "jobs_ticketing.php?mode=billing&task=second"],
        ["No Charge Checks", $dashboardBillingNoChargeCount, "Confirm or decline", "jobs_ticketing.php?mode=billing&task=no_charge"],
        ["Sales Payment Approvals", $dashboardBillingCardApprovalCount, "Unresolved payment approval / legacy record", "card_ticketing.php?mode=pending"],
        ["Used Booklets", $billingBookletVerify, "Waiting for verification", "booklet_ticketing.php?page=queue&tab=used"],
        ["Booklet Requests", $billingBookletRequests, "Waiting for processing", "booklet_ticketing.php?page=queue&tab=requests"]
    ];
    if ($genericBillingRequestsEnabled) {
        $billingDashboardCards[] = ["Branch Requests", $dashboardBillingBranchRequestCount, "Needs Billing action", "billing_ticketing.php?mode=branch_requests"];
    }

    $cards = [];
    $modules = [
        ["Jobs Billing", "Review payments, No Charge, and second payments.", "jobs_ticketing.php?mode=billing", "J"],
        ["Sales Payment Approvals", "Open pending Sales Payment Approvals.", "card_ticketing.php?mode=pending", "C"],
        ["BSR Ticketing", "Review BSR submissions and blank-form requests.", "bsr_ticketing.php?mode=received", "B"],
        ["Booklet", "Verify used booklets and process new booklet requests.", "booklet_ticketing.php?page=queue", "B"]
    ];
    if ($genericBillingRequestsEnabled) {
        $modules[] = ["Branch Requests", "Review branch Billing requests.", "billing_ticketing.php?mode=branch_requests", "R"];
        $modules[] = ["Billing Dispatches", "Create or monitor dispatches.", "billing_ticketing.php?mode=dispatches", "D"];
        $modules[] = ["History", "Review completed Billing movements.", "billing_ticketing.php?mode=history", "H"];
    }

    if ($genericBillingRequestsEnabled) {
        $chartTitle = "Tickets by Branch";
        $chartLabels = $branches;
        foreach ($branches as $b) {
            $chartValues[] = $hasBillingTickets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch = ? OR receiver = ?", "ss", $b, $b) : 0;
        }

        if ($hasBillingTickets) {
            $rows = dashboardFetchRows($conn, "SELECT ticket_no, sender_branch, receiver, status FROM billing_tickets ORDER BY updated_at DESC", 6);
            foreach ($rows as $r) {
                $tableRows[] = [
                    "<b>" . h($r["ticket_no"]) . "</b>",
                    h(($r["sender_branch"] ?: "-") . " → " . ($r["receiver"] ?: "-")),
                    '<span class="pill ' . dashboardStatusClass($r["status"]) . '">' . h($r["status"]) . '</span>'
                ];
            }
        }
    } else {
        $chartTitle = "Billing Action Queue";
        $chartLabels = ["Payment Checks", "Second Payments", "No Charge", "Sales Payment Approvals", "Used Booklets", "Booklet Requests"];
        $chartValues = [$regularPaymentChecks, $dashboardJobsPaymentVerificationCount, $dashboardBillingNoChargeCount, $dashboardBillingCardApprovalCount, $billingBookletVerify, $billingBookletRequests];
    }
} else {
    $deptName = $department ?: "Department";
    $pageTitle = ucwords(strtolower(str_replace("/", " / ", $deptName))) . " Dashboard";
    $pageSubtitle = "Department workspace placeholder. Module-specific features will be added in the next patches.";
    $workspaceBadge = "DEPARTMENT";
    $contextBadge = $deptName;

    if ($isAdminOffice) {
        $pageTitle = "Admin Office Dashboard";
        $pageSubtitle = "Workspace for Admin Office supplies, department requests, and office operations.";
    } elseif ($isCreatives) {
        $pageTitle = "Creatives / Marketing Dashboard";
        $pageSubtitle = "Workspace for creative requests, marketing tasks, and asset coordination.";
    } elseif ($isAudit) {
        $pageTitle = "Audit Dashboard";
        $pageSubtitle = "Workspace for audit checks, monitoring, adjustments, and branch compliance.";
        if ($hasAuditChargeMonitoring) require_once __DIR__ . "/helpers/charges_monitoring.php"; // shared counting rule
        $auditChargesMonth = $hasAuditChargeMonitoring ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_charge_monitoring WHERE report_year=YEAR(CURDATE()) AND report_month=MONTH(CURDATE()) AND status NOT IN ('CANCELLED','REVERSED') AND " . acm_counted_sql('')) : 0;
        $auditAdjustmentsMonth = $hasAdjustmentRecords ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustment_records WHERE report_year=YEAR(CURDATE()) AND report_month=MONTH(CURDATE()) AND record_status='POSTED'") : 0;
        $auditReviewQueue = $hasAuditCharges ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('FOR_REVIEW','BRANCH_RESPONDED','FOR_CORRECTION')") : 0;
        $auditBranchResponses = $hasAuditCharges ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('BRANCH_RESPONDED','FOR_CORRECTION')") : 0;
        $cards = [
            ["Charges This Month", $auditChargesMonth, "Charges Report records in the current month."],
            ["Adjustments This Month", $auditAdjustmentsMonth, "Posted Adjustment Report records in the current month."],
            ["Review Queue", $auditReviewQueue, "Audit findings waiting for review or correction."],
            ["Branch Responses", $auditBranchResponses, "Branch responses needing Audit follow-up."]
        ];
        $modules = [
            ["Charges Report", "Open the Charges Report dashboard and records.", "audit_dashboard.php", "C"],
            ["Adjustment Report", "Review adjustment totals, monitoring, entries, and imports.", "adjustment_report.php?view=dashboard", "A"],
            ["Branch Compliance", "Review branch responses and correction items.", "audit.php?mode=branch_responses", "B"],
            ["Audit Reports", "Open Audit reports and exports.", "audit.php?mode=reports", "R"]
        ];
        $chartTitle = "Audit Workload";
        $chartLabels = ["Charges", "Adjustments", "Review", "Responses"];
        $chartValues = [$auditChargesMonth, $auditAdjustmentsMonth, $auditReviewQueue, $auditBranchResponses];
    } elseif ($isAdl) {
        $pageTitle = "ADL Dashboard";
        $pageSubtitle = "Area Development Leader workspace for branch overview and operational monitoring.";
    }

    $deptRequests = ($hasDeptRequests && $department !== "") ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM department_inventory_requests WHERE requester_department = ? OR target_department = ?", "ss", $department, $department) : 0;
    $logsToday = ($hasLogs && $hasActivityCreatedAt) ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE DATE(created_at) = CURDATE()") : ($hasLogs ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM activity_logs") : 0);

    $cards = [
        ["Department", $deptName, "Signed-in department workspace."],
        ["Requests", $deptRequests, "Department requests connected to this account."],
        ["Pending", 0, "Pending items will appear once module is built."],
        ["Logs Today", $logsToday, "System activity recorded today."]
    ];

    $modules = [
        ["Home", "Department overview page.", "dashboard.php", "H"],
        ["Requests", "Future request module area.", "#", "R"],
        ["Reports", "Future reports and exports.", "#", "P"],
        ["History", "Future department activity logs.", "activity_logs.php", "H"]
    ];

    $chartTitle = "Department Workspace Overview";
    $chartLabels = ["Requests", "Pending", "Reports", "Logs"];
    $chartValues = [$deptRequests, 0, 0, $logsToday];

    if ($isAdminOffice) {
        $supplyApproved = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status IN ('ADL_APPROVED','ADL_PARTIALLY_APPROVED')") : 0;
        $supplyReady = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'READY_FOR_RELEASE'") : 0;
        $supplyCompleted = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'COMPLETED'") : 0;
        $supplyLow = $hasSupplyItems ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_items WHERE is_active=1 AND (on_hand_qty-reserved_qty) <= threshold_qty") : 0;
        $cards = [
            ["To Process", $supplyApproved, "ADL-approved requests ready for Admin Office processing."],
            ["Ready for Release", $supplyReady, "Reserved supplies waiting for confirmed release."],
            ["Low Stock", $supplyLow, "Supplies at or below threshold."],
            ["Completed", $supplyCompleted, "Branch-confirmed supply requests."]
        ];
        $modules = [
            ["Supply Inventory", "Stock in, adjust, and monitor thresholds.", "admin_supplies.php?mode=inventory", "I"],
            ["Processing", "Reserve and release ADL-approved requests.", "admin_supplies.php?mode=requests", "R"],
            ["Supply Reports", "Branch consumption and request analytics.", "admin_supplies.php?mode=reports", "P"],
            ["Supply History", "Review completed and closed requests.", "admin_supplies.php?mode=history", "H"]
        ];
        $chartTitle = "Admin Office Supply Workflow";
        $chartLabels = ["Approved", "Ready", "Low Stock", "Completed"];
        $chartValues = [$supplyApproved, $supplyReady, $supplyLow, $supplyCompleted];
    } elseif ($isAdl) {
        $adlPending = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'PENDING_ADL_APPROVAL'") : 0;
        $adlApproved = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status IN ('ADL_APPROVED','ADL_PARTIALLY_APPROVED')") : 0;
        $adlRejected = $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'ADL_REJECTED'") : 0;
        $adlCardPending = $hasCardPayments ? dashboardCount($conn, "SELECT COUNT(DISTINCT ticket_id) AS total FROM billing_card_ticket_payments WHERE approval_group='ADL_APPROVER' AND approval_status='PENDING'") : ($hasCardTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status='PENDING_ADL_APPROVAL'") : 0);
        $cards = [
            ["Supply Pending", $adlPending, "Branch supply requests waiting for ADL decision."],
            ["Payment Approval Pending", $adlCardPending, "Sales Payment Approval components waiting for the designated ADL approver."],
            ["Supply Approved", $adlApproved, "Supply requests released to Admin Office processing."],
            ["Supply Declined", $adlRejected, "Supply requests stopped by ADL."]
        ];
        $modules = [
            ["Sales Payment Approvals", "Monitor Sales Payment Approvals; the designated ADL approver decides assigned Card/Bank components.", "card_ticketing.php?mode=pending", "C"],
            ["Supply Approvals", "Approve or decline Branch supply requests.", "admin_supplies.php?mode=approvals", "A"],
            ["Approval History", "Review previous supply ADL decisions.", "admin_supplies.php?mode=history", "H"]
        ];
        $chartTitle = "ADL Approval Queue";
        $chartLabels = ["Supply Pending", "Payment Approval Pending", "Supply Approved", "Supply Declined"];
        $chartValues = [$adlPending, $adlCardPending, $adlApproved, $adlRejected];
    } elseif ($isAccounting) {
        $pageTitle = "Accounting Dashboard";
        $pageSubtitle = "Workspace for payment requests: review, Manager approval, and payment.";
        $cards = [
            ["Submitted", $accSummary["SUBMITTED"], "New payment requests waiting for Accounting."],
            ["In Review", $accSummary["IN_REVIEW"], "Requests being reviewed by Accounting."],
            ["For LGT Approval", $accSummary["FOR_LGT"], "Requests sent to LGT and waiting for a decision."],
            ["For LOG Approval", $accSummary["FOR_LOG"], "Requests sent to LOG and waiting for a decision."],
            ["Approved", $accSummary["APPROVED"], "Approved, ready to mark as paid."],
            ["Paid This Month", $accSummary["PAID_MONTH"], "Requests paid in the current month."]
        ];
        $modules = [
            ["Payment Requests", "Stock Management / Admin Office → Accounting review → Manager approval → Paid (NetSuite reference).", "accounting_payments.php", "P"]
        ];
        $chartTitle = "Payment Request Workflow";
        $chartLabels = ["Submitted", "In Review", "For LGT", "For LOG", "Returned", "Approved", "Paid"];
        $chartValues = [$accSummary["SUBMITTED"], $accSummary["IN_REVIEW"], $accSummary["FOR_LGT"], $accSummary["FOR_LOG"], $accSummary["RETURNED"], $accSummary["APPROVED"], $accSummary["PAID"]];
    }
}

// V2.1047 LOG Approval: the LOG approver gets a LOG pending card + link (CEO/LGT cards unchanged).
if (function_exists("ordesk_is_log_approver") && ordesk_is_log_approver()) {
    $logPending = dashboardTableExists($conn, "log_approvals") ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM log_approvals WHERE status='PENDING'") : 0;
    array_unshift($cards, ["LOG Pending Approvals", $logPending, "Requests waiting for your LOG decision."]);
    array_unshift($modules, ["LOG Approvals", "Approve, return or decline department requests.", "log_approvals.php?mode=queue", "A"]);
}

if ($hasCustomModuleAccess) {
    // Custom workspaces intentionally do not inherit role-wide Needs Attention queues.
} elseif ($isAdmin) {
    dashboardAddPendingTask($pendingTasks, "Pouch Actions", $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status IN ('FOR_PMMD_PICKUP', 'IN_TRANSIT', 'HANDED_OVER', 'SENT_TO_SM', 'FOR_RECEIVE')") : 0, "Pouches moving through PMMD or waiting for final destination receive.", "pouch_delivery.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Display Asset Queue", $hasDisplayAssets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE status IN ('FOR_RECEIVE', 'FOR_RETURN')") : 0, "Assets waiting for receive or return action.", "display_assets.php", "orange");
    dashboardAddPendingTask($pendingTasks, "Billing Tickets", $hasBillingTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE status IN ('PENDING', 'READY FOR DISPATCH', 'IN TRANSIT')") : 0, "Billing requests or dispatches needing movement.", "billing_ticketing.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Sales Payment Approvals", $hasCardTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')") : 0, "Sales Payment Approval requests waiting for assigned payment approvers or legacy completion.", "card_ticketing.php?mode=pending", "blue");
    dashboardAddPendingTask($pendingTasks, "HR Requests", $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status IN ('OPEN', 'PENDING', 'IN_PROGRESS')") : 0, "Branch HR requests still active.", "hr_ticketing.php?mode=requests&type=all", "orange");
    dashboardAddPendingTask($pendingTasks, "Audit Review", $hasAuditCharges ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('FOR_REVIEW', 'BRANCH_RESPONDED', 'FOR_CORRECTION')") : 0, "Audit findings waiting for review or branch response.", "audit.php", "orange");
    dashboardAddPendingTask($pendingTasks, "Creatives Requests", $hasCreativeRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('MARKETING_REVIEW', 'PENDING', 'WITH_CREATIVES', 'REVISION_TO_CREATIVES', 'RETURNED', 'FOR_BRANCH_RECEIVE', 'IN_TRANSIT')") : 0, "Creative requests currently moving.", "creatives.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Jobs Tickets", $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','WAITING_FINAL_PAYMENT')") : 0, "Jobs tickets still requiring department action.", "jobs_ticketing.php?mode=in_progress", "blue");
} elseif ($isSm) {
    dashboardAddPendingTask($pendingTasks, "Incoming Pouches", $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE current_branch = 'SM' AND target_branch = 'SM' AND source_branch <> 'SM' AND status IN ('HANDED_OVER','SENT_TO_SM')") : 0, "Branch pouches handed over by PMMD and waiting for SM receive.", "pouch_delivery.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Display Returns", $hasDisplayAssets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE status = 'FOR_RETURN'") : 0, "Returned display assets waiting for SM receive.", "display_assets.php", "orange");
    dashboardAddPendingTask($pendingTasks, "My Goldsmith Queue", $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')") : 0, "OFJI tickets requiring Stock Control processing.", "goldsmith_accomplishments.php?view=my_queue", "blue");
} elseif ($isPmmd) {
    dashboardAddPendingTask($pendingTasks, "Pouches for Pickup", $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'FOR_PMMD_PICKUP'") : 0, "Physical pouches waiting for PMMD pickup.", "pouch_delivery.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Pouches In Transit", $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'IN_TRANSIT'") : 0, "Courier pouches with an active 72-hour delivery timer.", "pouch_delivery.php", "orange");
    dashboardAddPendingTask($pendingTasks, "Handed Over", $hasPouches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE status = 'HANDED_OVER'") : 0, "Delivered pouches waiting for destination confirmation.", "pouch_delivery.php", "blue");
} elseif ($isRetail && $branch !== "") {
    dashboardAddPendingTask($pendingTasks, "Pouches for Receive", $hasPouches ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM pouches WHERE target_branch = ? AND status IN ('HANDED_OVER','FOR_RECEIVE')", "s", $branch) : 0, "Pouches handed over by PMMD and waiting for your branch receive.", "pouch_delivery.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Supply Request Actions", $hasSupplyRequests ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE branch = ? AND status IN ('ADL_REJECTED','RETURNED_FOR_REVISION','RELEASED','PARTIALLY_RELEASED')", "s", $branch) : 0, "Review declined requests or confirm released supplies received.", "admin_supplies.php?mode=request", "orange");
    dashboardAddPendingTask($pendingTasks, "Display Assets for Receive", $hasDisplayAssets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM display_assets WHERE assigned_branch = ? AND status = 'FOR_RECEIVE'", "s", $branch) : 0, "Display assets waiting for branch receive.", "display_assets.php", "blue");
    if ($genericBillingRequestsEnabled) {
        dashboardAddPendingTask($pendingTasks, "Billing Dispatches", $hasBillingTickets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE receiver = ? AND status IN ('READY FOR DISPATCH', 'IN TRANSIT')", "s", $branch) : 0, "Billing dispatches waiting for branch action.", "billing_ticketing.php", "orange");
    }
    dashboardAddPendingTask($pendingTasks, "Sales Payment Approval Pending", $hasCardTickets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch=? AND status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL')", "s", $branch) : 0, "Your Sales Payment Approval requests still waiting for assigned payment approvers.", "card_ticketing.php?mode=my_cards", "blue");
    dashboardAddPendingTask($pendingTasks, "Creative Requests", $hasCreativeRequests ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ? AND status IN ('FOR_BRANCH_RECEIVE', 'IN_TRANSIT', 'FOR_DISPATCH')", "s", $branch) : 0, "Creative request materials waiting for receive.", "creatives.php?mode=receive", "blue");
    dashboardAddPendingTask($pendingTasks, "Materials for Receive", $hasCreativeMaterialDispatches ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM creative_material_dispatches WHERE target_branch = ? AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')", "s", $branch) : 0, "Creatives materials waiting for branch receive.", "secure_storage.php?scope=CREATIVES#materials", "blue");
    dashboardAddPendingTask($pendingTasks, "Audit Response", $hasAuditCharges ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status IN ('SENT_TO_BRANCH', 'FOR_CORRECTION')", "s", $branch) : 0, "Audit charges requiring branch response.", "audit.php", "orange");
    if (in_array($branch, ["OFAR", "OMOA", "OBIC"], true)) {
        dashboardAddPendingTask($pendingTasks, "Goldsmith Processing", $hasJobTickets ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) = ? AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')", "s", $branch) : 0, "Jobs assigned to your Goldsmith workspace.", "goldsmith_accomplishments.php?view=my_queue", "blue");
        if ($branch === "OMOA") {
            dashboardAddPendingTask($pendingTasks, "SW Asia Jobs", $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,'')))='SWASIA' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'") : 0, "SW Asia Goldsmith Jobs available for OMOA support.", "goldsmith_accomplishments.php?view=sw_asia", "blue");
        }
    } elseif ($branch === "OGAL") {
        dashboardAddPendingTask($pendingTasks, "My Goldsmith Queue", $hasJobTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')") : 0, "OFJI tickets assigned to the shared Stock Control group.", "goldsmith_accomplishments.php?view=my_queue", "blue");
    }
    dashboardAddPendingTask($pendingTasks, "Jobs Final Payment Needed", $dashboardBranchJobsPaymentCount, "Collect and submit the remaining customer payment for Billing verification.", "jobs_ticketing.php?mode=my_jobs", "orange");
    dashboardAddPendingTask($pendingTasks, "Jobs for Client Release", $dashboardBranchJobsReceiveCount, "Billing-cleared jobs ready for one-click client release.", "jobs_ticketing.php?mode=for_receive", "blue");
    dashboardAddPendingTask($pendingTasks, "Booklet Correction", $hasBookletUsed ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE branch=? AND status='RETURNED_FOR_CORRECTION'", "s", $branch) : 0, "Correct a used booklet submission returned by Billing.", "booklet_ticketing.php?page=home", "orange");
    dashboardAddPendingTask($pendingTasks, "Booklet Ready for Confirmation", ($hasBookletRequests && $hasBookletRanges) ? dashboardPreparedCount($conn, "SELECT COUNT(*) AS total FROM booklet_requests r WHERE r.branch=? AND r.status IN ('PARTIALLY_RELEASED','RELEASED') AND EXISTS (SELECT 1 FROM booklet_request_ranges rr WHERE rr.request_id=r.id AND rr.received_at IS NULL)", "s", $branch) : 0, "Review the released series and confirm the booklets received.", "booklet_ticketing.php?page=request", "blue");
} elseif ($isHr) {
    dashboardAddPendingTask($pendingTasks, "Active HR Requests", $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE status IN ('OPEN', 'PENDING', 'IN_PROGRESS')") : 0, "Branch HR requests requiring review.", "hr_ticketing.php?mode=requests&type=all", "blue");
    dashboardAddPendingTask($pendingTasks, "Urgent HR Requests", $hasHrTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM hr_tickets WHERE priority = 'URGENT' AND status IN ('OPEN', 'PENDING', 'IN_PROGRESS')") : 0, "Urgent HR items to prioritize.", "hr_ticketing.php?mode=requests&type=all", "red");
    dashboardAddPendingTask($pendingTasks, "Supply Requests Sent", $hasDeptRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM department_inventory_requests WHERE requester_department = 'HR' AND status = 'PENDING'") : 0, "HR supply requests waiting for Admin Office.", "hr_inventory_request.php", "orange");
} elseif ($isBilling) {
    if ($genericBillingRequestsEnabled) {
        dashboardAddPendingTask($pendingTasks, "Branch Billing Requests", $hasBillingTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch <> 'BILLING' AND receiver = 'BILLING' AND status IN ('PENDING', 'READY FOR DISPATCH')") : 0, "Branch billing requests waiting for Billing.", "billing_ticketing.php?mode=branch_requests", "blue");
        dashboardAddPendingTask($pendingTasks, "In Transit Dispatches", $hasBillingTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch = 'BILLING' AND status = 'IN TRANSIT'") : 0, "Billing dispatches still in transit.", "billing_ticketing.php?mode=dispatches", "orange");
    }
    dashboardAddPendingTask($pendingTasks, "Sales Payment Approvals", $hasCardTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')") : 0, "New requests are visible while assigned payment approvers decide; legacy pending records remain available.", "card_ticketing.php?mode=pending", "blue");
    dashboardAddPendingTask($pendingTasks, "Jobs Billing Check", $dashboardJobsBillingCheckCount, "First payment or job billing details waiting for verification.", "jobs_ticketing.php?mode=billing", "blue");
    dashboardAddPendingTask($pendingTasks, "Jobs Payment Verification", $dashboardJobsPaymentVerificationCount, "Final payment updates submitted by branches waiting for verification.", "jobs_ticketing.php?mode=billing&task=second", "orange");
    dashboardAddPendingTask($pendingTasks, "Used Booklets for Verification", $hasBookletUsed ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE status='FOR_VERIFICATION'") : 0, "Used booklet series and attachments waiting for Billing verification.", "booklet_ticketing.php?page=queue&tab=used", "blue");
    dashboardAddPendingTask($pendingTasks, "Booklet Requests", $hasBookletRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM booklet_requests WHERE status IN ('PENDING','ISSUE_REPORTED') OR (status='PARTIALLY_RELEASED' AND released_qty<requested_qty)") : 0, "New or partially fulfilled booklet requests needing Billing action.", "booklet_ticketing.php?page=queue&tab=requests", "orange");
} elseif ($isCreatives) {
    dashboardAddPendingTask($pendingTasks, "Creative Requests", $hasCreativeRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('MARKETING_REVIEW', 'PENDING', 'WITH_CREATIVES', 'REVISION_TO_CREATIVES', 'RETURNED')") : 0, "Creative requests waiting for Creatives action.", "creatives.php", "blue");
    dashboardAddPendingTask($pendingTasks, "Materials for Return", $hasCreativeMaterialDispatches ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM creative_material_dispatches WHERE status = 'FOR_RETURN'") : 0, "Returned materials waiting for Creatives receive.", "secure_storage.php?scope=CREATIVES#materials", "orange");
} elseif ($isAudit) {
    dashboardAddPendingTask($pendingTasks, "Audit Review Queue", $hasAuditCharges ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('FOR_REVIEW', 'BRANCH_RESPONDED', 'FOR_CORRECTION')") : 0, "Audit charges needing review.", "audit.php", "orange");
    
} elseif ($isAdminOffice) {
    dashboardAddPendingTask($pendingTasks, "ADL Approved Requests", $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status IN ('ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING')") : 0, "Approved requests ready for automatic stock reservation.", "admin_supplies.php?mode=requests", "blue");
    dashboardAddPendingTask($pendingTasks, "Ready for Release", $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'READY_FOR_RELEASE'") : 0, "Reserved supplies waiting for release and automatic deduction.", "admin_supplies.php?mode=requests", "orange");
    dashboardAddPendingTask($pendingTasks, "Low Stock", $hasSupplyItems ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_items WHERE is_active=1 AND (on_hand_qty-reserved_qty) <= threshold_qty") : 0, "Supplies at or below threshold.", "admin_supplies.php?mode=inventory", "red");
} elseif ($isAccounting) {
    dashboardAddPendingTask($pendingTasks, "Payment Requests to Review", $accSummary["SUBMITTED"] + $accSummary["IN_REVIEW"], "Submitted or in-review payment requests waiting for Accounting.", "accounting_payments.php", "orange");
    dashboardAddPendingTask($pendingTasks, "Approved, Ready to Send", $accSummary["APPROVED"], "Approved requests ready to send to Cash Management.", "accounting_payments.php", "blue");
} elseif ($isAdl) {
    dashboardAddPendingTask($pendingTasks, "Supply Approvals", $hasSupplyRequests ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'PENDING_ADL_APPROVAL'") : 0, "Branch supply requests waiting for mandatory ADL decision.", "admin_supplies.php?mode=approvals", "orange");
    dashboardAddPendingTask($pendingTasks, "Sales Payment Approvals", $hasCardPayments ? dashboardCount($conn, "SELECT COUNT(DISTINCT ticket_id) AS total FROM billing_card_ticket_payments WHERE approval_group='ADL_APPROVER' AND approval_status='PENDING'") : ($hasCardTickets ? dashboardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status='PENDING_ADL_APPROVAL'") : 0), "Sales Payment Approval components waiting for the designated ADL approver.", "card_ticketing.php?mode=pending", "blue");
}

// PATCH 256: Home presentation is role-specific, but all values stay sourced from existing live workflow queries.
$homeLegacyTitle = $pageTitle;
$pageTitle = "Home";
$pageSubtitle = "Your ORDESK workspace summary and next actions.";

$hour = intval(date("G"));
$homeGreeting = $hour < 12 ? "Good morning" : ($hour < 18 ? "Good afternoon" : "Good evening");
$nameParts = preg_split('/\s+/', trim((string)$full_name));
$homeFirstName = trim((string)($nameParts[0] ?? ""));
if ($homeFirstName === "") $homeFirstName = "there";

$homeMetricSource = $hasCustomModuleAccess ? $cards : ($isBilling ? $billingDashboardCards : $cards);
$homeMetrics = array_slice($homeMetricSource, 0, 3);
$homeUpdates = array_slice($homeMetricSource, 3, 4);
$homePendingTotal = intval(array_sum(array_map(function ($task) { return intval($task["count"] ?? 0); }, $pendingTasks)));

$homeBannerTitle = $homeGreeting . ", " . $homeFirstName . "!";
$homeBannerSubtitle = "Here is your workspace summary for today.";
$homeReminder = "Use Home for today's work; use Reports for deeper history and analytics.";
$homePrimaryLabel = $homePendingTotal > 0 ? "Open Needs Action" : "Open Workspace";
$homePrimaryHref = "";

if (count($pendingTasks) > 0) {
    $homePrimaryHref = (string)($pendingTasks[0]["href"] ?? "");
} elseif (count($modules) > 0) {
    foreach ($modules as $moduleCandidate) {
        if (!empty($moduleCandidate[2]) && $moduleCandidate[2] !== "#") {
            $homePrimaryHref = (string)$moduleCandidate[2];
            break;
        }
    }
}

$homeQuickModules = $modules;
$homeRecentTitle = $tableTitle;
$homeRecentSubtitle = "Latest important records from your workspace.";
$homeRecentRows = $tableRows;
$homeRecentColumns = $tableColumns;
$homeRecentEmpty = $tableEmptyText;

if ($hasCustomModuleAccess) {
    $homeBannerTitle = "My Assigned Workspace";
    $homeBannerSubtitle = "Open only the modules assigned to your account by System Admin.";
    $homeReminder = "View Only modules cannot save changes. Manage modules still follow their normal workflow ownership rules.";
    $homeQuickModules = $modules;
    $homeRecentTitle = "Assigned Modules";
    $homeRecentSubtitle = "Your current module access and permission level.";
    $homeRecentRows = $tableRows;
    $homeRecentColumns = $tableColumns;
    $homeRecentEmpty = $tableEmptyText;
} elseif ($isCeo) {
    // PATCH 416: Executive Home follows the same Asia/Manila time-aware greeting used by department workspaces.
    $homeBannerTitle = $homeGreeting . ", " . $homeFirstName . "!";
    $homeBannerSubtitle = "Review requests waiting for your approval.";
    $homeReminder = "Open LGT Approvals for pending requests. System Admin controls remain separate.";
    $homeQuickModules = $modules;
} elseif ($isAdmin) {
    $homeBannerTitle = "System Overview";
    $homeBannerSubtitle = "Overall ORDESK status, priority work, and account activity in one place.";
    $homeReminder = "Use User Control to open any active user's workspace for troubleshooting without their password.";
    $homeQuickModules = [
        ["User Control", "Open any active user workspace for troubleshooting.", "admin_users_control.php", "U"],
        ["Add User", "Create and configure a new ORDESK account.", "users.php#add-user", "+"],
        ["Issue Center", "Review stuck or invalid workflow records.", "admin_issue_center.php", "!"],
        ["Admin Reports", "Open system-wide operational reports.", "reports.php", "R"],
        ["System Check", "Run deployment and system readiness checks.", "system_check.php", "C"]
    ];
    $homeRecentTitle = "Recent Admin Activity";
    $homeRecentSubtitle = "Latest recorded user and administrative actions.";
    $homeRecentRows = $adminActivityTableRows;
    $homeRecentColumns = ["User", "Action", "Module", "Reference", "Date"];
    $homeRecentEmpty = "No recent admin activity available yet.";
} elseif ($isBilling) {
    $homeBannerSubtitle = "Here is your Billing work queue for today.";
    $homeReminder = "Notifications and Home actions open the exact Billing queue so review work stays direct.";
} elseif ($isPmmd) {
    $homeBannerSubtitle = "Here is the PMMD pouch queue and movement for today.";
    $homeReminder = "The 72-hour delivery timer starts only when PMMD marks a pouch In Transit.";
    // Live PMMD counts are shown in the banner and Completed Deliveries panel; avoid stale duplicate counts here.
    $homeUpdates = [];
} elseif ($isSm) {
    $homeBannerSubtitle = $smDashboardView === "jobs"
        ? "Here is the Stock Control Jobs workload that needs attention."
        : "Here is the Stock Control pouch, display, and receiving summary for today.";
    $homeReminder = "Use Home View to switch between Pouch / Display and Jobs without leaving Home.";
} elseif ($isRetail) {
    $homeBannerSubtitle = "Here is the " . ($branch ?: "Branch") . " branch summary and current actions for today.";
    $homeReminder = $branch === "OMOA"
        ? "OMOA can open SW Asia Jobs for support. Once OMOA starts handling a Job, SW Asia keeps view-only progress until the work is completed or released before processing starts."
        : (in_array($branch, ["OFAR", "OBIC", "SWASIA"], true)
            ? "Goldsmith jobs forwarded to this workspace appear in your action queue with their route history."
            : "Payment, client-release, pouch, supply, and other branch actions appear here when ready.");
    $branchQuick = [
        ["Create Job", "Create a new Job Ticket.", "jobs_ticketing.php?mode=submit", "J"],
        ["Create Quotation", "Create a quotation for client approval.", "jobs_ticketing.php?mode=submit&ticket_type=quotation", "Q"],
        ["Pouch Delivery", "Create, track, or receive pouches.", "pouch_delivery.php", "P"],
        ["Supply Request", "Request office supplies through ADL approval.", "admin_supplies.php?mode=request&view=catalog", "S"]
    ];
    if (in_array($branch, ["OFAR", "OMOA", "OBIC", "SWASIA"], true)) {
        $goldsmithHomeUrl = $branch === "OMOA" ? "goldsmith_accomplishments.php?view=all_jobs" : "goldsmith_accomplishments.php?view=my_queue";
        $goldsmithHomeText = $branch === "OMOA" ? "Open OMOA jobs and SW Asia support jobs." : "Open jobs currently assigned to your Goldsmith workspace.";
        array_unshift($branchQuick, ["Goldsmith Processing", $goldsmithHomeText, $goldsmithHomeUrl, "G"]);
    } elseif ($branch === "OGAL") {
        array_unshift($branchQuick, ["Goldsmith Progress", "Monitor OFJI / Stock Control Goldsmith work.", "goldsmith_accomplishments.php?view=my_queue", "G"]);
    }
    $homeQuickModules = $branchQuick;
} elseif ($isHr) {
    $homeBannerSubtitle = "Here is the HR request and 2LOG workload for today.";
    $homeReminder = "Urgent HR requests stay visible in Needs Attention until they are handled.";
} elseif ($isAdminOffice) {
    $homeBannerSubtitle = "Here is the Admin Office supply workload and stock summary for today.";
    $homeReminder = "Exact supply quantities remain an Admin Office operational view; Branch users only see availability.";
} elseif ($isAdl) {
    $homeBannerSubtitle = "Here is the ADL approval queue for today.";
    $homeReminder = "Telegram and ORDESK approvals represent the same final ADL decision; no second approval is required.";
} elseif ($isAudit) {
    $homeBannerSubtitle = "Here is the Audit monitoring, adjustment, and branch-response workload for today.";
    $homeReminder = "Use Charges Report and Adjustment Report for detailed analytics; Home stays as the Audit workspace summary.";
} elseif ($isCreatives) {
    $homeBannerSubtitle = "Here is the Creatives / Marketing request and materials summary for today.";
} elseif ($isAccounting) {
    $homeBannerSubtitle = "Here is the Accounting payment request workload for today.";
    $homeReminder = "Payment requests flow from the requesting department to Accounting review, Manager approval, and Paid.";
}

if ($homePrimaryHref === "" && count($homeQuickModules) > 0) {
    foreach ($homeQuickModules as $moduleCandidate) {
        if (!empty($moduleCandidate[2]) && $moduleCandidate[2] !== "#") {
            $homePrimaryHref = (string)$moduleCandidate[2];
            break;
        }
    }
}

if (count($homeUpdates) === 0 && count($homeMetricSource) > 0) {
    $homeUpdates = array_slice($homeMetricSource, -1);
}

if (count($chartLabels) === 0) {
    $chartLabels = ["No Data"];
    $chartValues = [0];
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
    <title><?php echo h($pageTitle); ?> | Ocampo's Operations Hub</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif !important; letter-spacing: normal !important; }
        :root {
            --blue:#244a95; --blue2:#2e5dbd; --blue3:#174fb0; --navy:#0b2453;
            --muted:#667085; --soft:#f4f7fb; --line:#e1e8f7; --card:#fff;
            --green:#147a32; --orange:#a14b00; --red:#9b1c1c;
        }
        html, body { min-width:0; }
        body { margin:0; overflow-x:hidden; background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%); color:#17233c; }
        .main { margin-left:260px; padding:22px 26px 34px; min-width:0; transition:margin-left .18s ease; }
        .home-page-head { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:0 0 14px; min-width:0; }
        .home-page-head h1 { margin:0; color:var(--blue); font-size:30px; line-height:1.1; font-weight:900; }
        .home-page-head p { margin:5px 0 0; color:var(--muted); font-size:13px; font-weight:700; line-height:1.4; }
        .home-head-badges { display:flex; align-items:center; justify-content:flex-end; gap:8px; flex-wrap:wrap; min-width:0; padding-right:54px; }
        .pill { display:inline-flex; align-items:center; justify-content:center; max-width:100%; padding:7px 11px; border-radius:999px; font-size:12px; line-height:1; font-weight:800; border:1px solid transparent; white-space:nowrap; }
        .blue { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .green { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .orange { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#eef1f6; color:#334155; border-color:#dbe3ef; }
        .pmmd-notification-btn { appearance:none; border:1px solid #cbdaf6; background:#edf3ff; color:#244a95; border-radius:999px; padding:8px 12px; font-size:12px; font-weight:800; cursor:pointer; }
        .pmmd-notification-btn:disabled { cursor:default; opacity:.72; }
        .pmmd-live-dot { width:8px; height:8px; display:inline-block; border-radius:50%; background:currentColor; margin-right:6px; }

        .home-hero { position:relative; overflow:hidden; border-radius:22px; min-height:224px; margin-bottom:16px; padding:28px 30px; color:#fff; background:linear-gradient(115deg,#174b9e 0%,#075bcf 58%,#1478e4 100%); box-shadow:0 14px 34px rgba(24,76,158,.18); }
        .home-hero:before, .home-hero:after { content:""; position:absolute; border-radius:50%; pointer-events:none; }
        .home-hero:before { width:330px; height:330px; right:-95px; top:-185px; border:34px solid rgba(255,255,255,.07); }
        .home-hero:after { width:190px; height:190px; right:150px; bottom:-128px; background:rgba(255,255,255,.055); }
        .home-hero-inner { position:relative; z-index:2; display:grid; grid-template-columns:minmax(0,1fr) minmax(210px,280px); gap:28px; align-items:stretch; }
        .home-hero-copy { min-width:0; }
        .home-kicker { display:inline-flex; align-items:center; gap:8px; margin-bottom:12px; font-size:11px; text-transform:uppercase; font-weight:900; letter-spacing:.06em !important; opacity:.86; }
        .home-kicker-dot { width:8px; height:8px; border-radius:50%; background:#8de3ff; box-shadow:0 0 0 4px rgba(141,227,255,.14); }
        .home-hero h2 { margin:0; font-size:27px; line-height:1.16; font-weight:900; color:#fff; }
        .home-hero-copy > p { margin:8px 0 20px; max-width:720px; color:rgba(255,255,255,.85); font-size:13px; font-weight:700; line-height:1.45; }
        .home-hero-metrics { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; max-width:760px; }
        .home-hero-metric { min-width:0; padding:12px 14px; border:1px solid rgba(255,255,255,.16); border-radius:14px; background:rgba(255,255,255,.08); backdrop-filter:blur(2px); }
        .home-hero-metric strong { display:block; color:#fff; font-size:20px; line-height:1.1; font-weight:900; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .home-hero-metric span { display:block; margin-top:5px; color:rgba(255,255,255,.78); font-size:11px; line-height:1.25; font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .home-hero-metric p { margin:0; color:#fff; font-size:20px; line-height:1.1; font-weight:900; }
        .home-hero-cta { align-self:stretch; display:flex; flex-direction:column; justify-content:space-between; min-height:150px; padding:19px; border:1px solid rgba(255,255,255,.18); border-radius:18px; background:rgba(5,38,91,.22); }
        .home-hero-cta small { color:rgba(255,255,255,.72); font-size:11px; line-height:1.3; font-weight:800; text-transform:uppercase; }
        .home-hero-cta b { display:block; margin-top:7px; color:#fff; font-size:28px; line-height:1; font-weight:900; }
        .home-primary-action { display:flex; align-items:center; justify-content:space-between; gap:12px; width:100%; padding:12px 14px; border-radius:12px; text-decoration:none; background:#fff; color:#174b9e; font-size:12px; font-weight:900; box-shadow:0 9px 24px rgba(4,37,88,.16); }
        .home-primary-action:hover { transform:translateY(-1px); }

        .dashboard-switch-panel { background:#fff; border:1px solid var(--line); border-radius:17px; padding:14px 16px; margin-bottom:16px; box-shadow:0 8px 24px rgba(15,42,88,.05); display:flex; align-items:center; justify-content:space-between; gap:14px; }
        .dashboard-switch-panel h2 { margin:0; color:var(--blue); font-size:16px; font-weight:900; }
        .dashboard-switch-panel p { margin:4px 0 0; color:var(--muted); font-size:12px; font-weight:700; }
        .dashboard-switch-form { min-width:270px; display:flex; align-items:center; gap:8px; }
        .dashboard-switch-form label { color:var(--blue); font-size:11px; font-weight:900; text-transform:uppercase; }
        .dashboard-switch-form select { width:100%; min-width:200px; border:1px solid #dce7fa; outline:none; color:#17233c; background:#fff; border-radius:11px; padding:9px 11px; font-size:12px; font-weight:800; }

        .home-main-grid { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(320px,.85fr); gap:16px; align-items:stretch; margin-bottom:16px; }
        .panel { min-width:0; background:#fff; border:1px solid var(--line); border-radius:18px; box-shadow:0 8px 24px rgba(15,42,88,.055); padding:20px; }
        .panel-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; margin-bottom:14px; }
        .panel h2, .panel-head h2 { margin:0; color:var(--blue); font-size:19px; line-height:1.2; font-weight:900; }
        .panel-sub { margin:5px 0 0; color:var(--muted); font-weight:700; font-size:12px; line-height:1.4; }
        .pending-panel, .billing-action-panel, .home-updates-panel { height:100%; }
        .pending-grid { display:grid; grid-template-columns:1fr; gap:9px; }
        .pending-task { display:grid; grid-template-columns:auto minmax(0,1fr); align-items:center; gap:12px; min-width:0; padding:12px 13px; border:1px solid #e4ebf7; border-radius:13px; background:#fbfdff; color:inherit; text-decoration:none; transition:.15s ease; }
        .pending-task:hover { border-color:#c9d8f1; background:#f5f8ff; transform:translateY(-1px); }
        .pending-count { min-width:38px; height:38px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; font-size:14px; font-weight:900; }
        .pending-task strong { display:block; color:#244a95; font-size:13px; font-weight:900; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .pending-task small { display:block; margin-top:3px; color:#667085; font-size:11px; line-height:1.3; font-weight:700; }
        .billing-action-list { display:grid; grid-template-columns:1fr; gap:9px; }
        .billing-action-row { display:grid; grid-template-columns:auto minmax(0,1fr) auto; align-items:center; gap:11px; padding:12px 13px; border:1px solid #e4ebf7; border-radius:13px; background:#fbfdff; text-decoration:none; color:inherit; min-width:0; }
        .billing-action-row:hover { background:#f5f8ff; border-color:#c9d8f1; }
        .billing-action-copy { min-width:0; }
        .billing-action-copy strong { display:block; color:#244a95; font-size:13px; font-weight:900; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .billing-action-copy small { display:block; margin-top:3px; color:#667085; font-size:11px; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .billing-action-open { color:#244a95; font-size:11px; font-weight:900; white-space:nowrap; }
        .home-update-list { display:grid; gap:9px; }
        .home-update-row { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:12px 13px; border:1px solid #e8edf6; border-radius:13px; background:#fbfdff; }
        .home-update-copy { min-width:0; }
        .home-update-copy strong { display:block; color:#263a66; font-size:13px; font-weight:900; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .home-update-copy small { display:block; margin-top:3px; color:#667085; font-size:11px; font-weight:700; line-height:1.3; }
        .home-update-value { flex:0 0 auto; color:#244a95; background:#edf3ff; border:1px solid #dce7fa; border-radius:999px; padding:6px 9px; font-size:12px; font-weight:900; white-space:nowrap; }
        .home-reminder { display:grid; grid-template-columns:28px minmax(0,1fr); gap:10px; align-items:start; margin-top:3px; padding:12px 13px; border-radius:13px; background:#f1f6ff; color:#405579; font-size:11px; font-weight:750; line-height:1.4; }
        .home-reminder-icon { width:26px; height:26px; border-radius:50%; background:#fff; color:#244a95; border:1px solid #d5e2f7; display:inline-flex; align-items:center; justify-content:center; font-weight:900; }
        .empty-state { border:1px solid #dce7fa; background:#fbfdff; color:var(--muted); border-radius:13px; padding:16px; font-size:12px; font-weight:700; text-align:center; }

        .home-quick-panel { margin-bottom:16px; }
        .home-quick-head { margin-bottom:12px; }
        .home-quick-grid { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:10px; }
        .home-quick-action { min-width:0; min-height:86px; display:grid; grid-template-columns:38px minmax(0,1fr) auto; gap:10px; align-items:center; padding:12px; text-decoration:none; color:inherit; border:1px solid #e1e9f6; border-radius:14px; background:linear-gradient(180deg,#fff,#f9fbff); transition:.15s ease; }
        .home-quick-action:hover { transform:translateY(-1px); border-color:#c6d6ef; box-shadow:0 9px 22px rgba(36,74,149,.09); }
        .home-quick-icon { width:38px; height:38px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; background:#edf3ff; color:#244a95; font-size:13px; font-weight:900; }
        .home-quick-copy { min-width:0; }
        .home-quick-copy strong { display:block; color:#244a95; font-size:12px; font-weight:900; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .home-quick-copy small { display:block; margin-top:3px; color:#667085; font-size:10px; line-height:1.3; font-weight:700; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
        .home-quick-arrow { color:#8da5cf; font-size:19px; font-weight:900; }

        .home-recent-panel { margin-bottom:16px; }
        .table-wrap { width:100%; overflow:visible; border:1px solid #edf2ff; border-radius:14px; }
        table { width:100%; min-width:0; table-layout:fixed; border-collapse:collapse; }
        th { background:#edf3ff; color:#244a95; text-align:left; padding:11px 12px; font-size:10px; line-height:1.2; text-transform:uppercase; font-weight:900; white-space:normal; }
        td { padding:11px 12px; border-bottom:1px solid #eef1f5; color:#334155; font-size:11px; line-height:1.35; font-weight:700; overflow-wrap:anywhere; vertical-align:middle; }
        tbody tr:last-child td { border-bottom:0; }
        td small { display:block; margin-top:3px; color:var(--muted); font-size:10px; line-height:1.3; font-weight:700; }
        td.empty { text-align:center; color:var(--muted); padding:20px; }
        .table-link { color:#244a95; font-weight:900; text-decoration:none; }
        .table-link:hover { text-decoration:underline; }

        #pmmdCompletedDeliveriesPanel { margin-bottom:16px; }
        .notice { margin-top:16px; padding:12px 14px; border-radius:13px; border:1px solid #dce7fa; background:#f8fbff; color:#5a6b88; font-size:11px; line-height:1.45; font-weight:700; }
        .pmmd-toast-stack { position:fixed; right:18px; bottom:18px; z-index:9999; width:min(390px,calc(100vw - 36px)); display:grid; gap:10px; }
        .pmmd-toast { background:#0b2453; color:#fff; border-radius:16px; padding:14px 16px; box-shadow:0 16px 35px rgba(11,36,83,.28); font-size:13px; font-weight:700; line-height:1.45; animation:pmmdToastIn .18s ease-out; }
        .pmmd-toast strong { display:block; margin-bottom:3px; font-size:14px; }
        @keyframes pmmdToastIn { from { transform:translateY(10px); opacity:0; } to { transform:translateY(0); opacity:1; } }

        @media (max-width:1250px) {
            .home-quick-grid { grid-template-columns:repeat(3,minmax(0,1fr)); }
            .home-main-grid { grid-template-columns:minmax(0,1fr) minmax(300px,.8fr); }
        }
        @media (max-width:980px) {
            .home-hero-inner { grid-template-columns:1fr; }
            .home-hero-cta { min-height:0; }
            .home-main-grid { grid-template-columns:1fr; }
            .home-quick-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .home-head-badges { padding-right:48px; }
        }
        @media (max-width:760px) {
            .main { margin-left:0 !important; padding:16px; }
            .home-page-head { align-items:flex-start; }
            .home-page-head h1 { font-size:26px; }
            .home-head-badges { padding-right:0; }
            .home-hero { padding:22px 18px; min-height:0; }
            .home-hero h2 { font-size:23px; }
            .home-hero-metrics { grid-template-columns:1fr; }
            .home-quick-grid { grid-template-columns:1fr; }
            .dashboard-switch-panel { align-items:stretch; flex-direction:column; }
            .dashboard-switch-form { width:100%; min-width:0; }
            .dashboard-switch-form select { min-width:0; }
            table { table-layout:auto; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="home-page-head">
        <div>
            <h1>Home</h1>
            <p>Your ORDESK workspace summary and next actions.</p>
        </div>
        <?php if (!$isPmmd): /* PMMD: chips hidden; Enable Notifications lives in Profile Settings. JS null-guards the missing ids. */ ?>
        <div class="home-head-badges">
            <span class="pill blue"><?php echo h($workspaceBadge); ?></span>
            <span class="pill gray"><?php echo h($contextBadge); ?></span>
        </div>
        <?php endif; ?>
    </div>

    <section class="home-hero" aria-labelledby="homeHeroTitle">
        <div class="home-hero-inner">
            <div class="home-hero-copy">
                <div class="home-kicker"><span class="home-kicker-dot"></span><?php echo h($contextBadge ?: $workspaceBadge); ?> HOME</div>
                <h2 id="homeHeroTitle"><?php echo h($homeBannerTitle); ?></h2>
                <p><?php echo h($homeBannerSubtitle); ?></p>

                <div class="home-hero-metrics"<?php echo $isPmmd ? ' id="pmmdStatCards"' : ''; ?>>
                    <?php foreach ($homeMetrics as $metricIndex => $metric): ?>
                        <?php
                        $pmmdCardKeys = ["for_pickup", "in_transit", "handed_over", "completed", "active"];
                        $liveKey = $isPmmd ? ($pmmdCardKeys[$metricIndex] ?? "") : "";
                        $liveAttribute = $liveKey !== "" ? ' data-pmmd-card="' . h($liveKey) . '"' : "";
                        ?>
                        <div class="home-hero-metric"<?php echo $liveAttribute; ?>>
                            <p><?php echo h($metric[1] ?? 0); ?></p>
                            <span title="<?php echo h($metric[0] ?? "Metric"); ?>"><?php echo h($metric[0] ?? "Metric"); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <aside class="home-hero-cta">
                <div>
                    <small>Needs your attention</small>
                    <b id="homePendingTotal"><?php echo intval($homePendingTotal); ?></b>
                </div>
                <?php if ($homePrimaryHref !== ""): ?>
                    <a class="home-primary-action" href="<?php echo h($homePrimaryHref); ?>">
                        <span><?php echo h($homePrimaryLabel); ?></span><span aria-hidden="true">→</span>
                    </a>
                <?php else: ?>
                    <span class="home-primary-action"><span>All clear</span><span aria-hidden="true">✓</span></span>
                <?php endif; ?>
            </aside>
        </div>
    </section>

    <?php if ($isSm): ?>
        <div class="dashboard-switch-panel">
            <div>
                <h2>Home View</h2>
                <p>Switch between Stock Control monitoring and Jobs without leaving Home.</p>
            </div>
            <form method="GET" class="dashboard-switch-form">
                <label for="sm_dashboard">View</label>
                <select id="sm_dashboard" name="sm_dashboard" onchange="this.form.submit()">
                    <option value="pouches" <?php echo $smDashboardView === "pouches" ? "selected" : ""; ?>>Pouch / Display Overview</option>
                    <option value="jobs" <?php echo $smDashboardView === "jobs" ? "selected" : ""; ?>>Jobs Ticketing Overview</option>
                </select>
            </form>
        </div>
    <?php endif; ?>

    <div class="home-main-grid">
        <div<?php echo $isPmmd ? ' id="pmmdPendingTasksContainer"' : ''; ?>>
            <?php if ($isBilling) renderBillingActionCenter($pendingTasks); else renderPendingTasks($pendingTasks); ?>
        </div>
        <?php renderHomeUpdates($homeUpdates, $homeReminder); ?>
    </div>

    <?php renderHomeQuickActions($homeQuickModules); ?>

    <div class="panel home-recent-panel">
        <div class="panel-head">
            <div>
                <h2><?php echo h($homeRecentTitle); ?></h2>
                <p class="panel-sub"><?php echo h($homeRecentSubtitle); ?></p>
            </div>
        </div>
        <div<?php echo $isPmmd ? ' id="pmmdRecentCourierTable"' : ''; ?>>
            <?php renderActivityTable(array_slice($homeRecentRows, 0, 6), $homeRecentColumns, $homeRecentEmpty); ?>
        </div>
    </div>

    <?php if ($isPmmd): ?>
        <div class="panel" id="pmmdCompletedDeliveriesPanel">
            <div class="panel-head">
                <div>
                    <h2>Completed Deliveries</h2>
                    <p class="panel-sub">Recent PMMD-routed pouches already received by the destination.</p>
                </div>
                <span class="pill green" id="pmmdCompletedDeliveriesCount"><?php echo intval($pmmdCompleted ?? 0); ?> completed</span>
            </div>
            <div id="pmmdCompletedDeliveriesTable">
                <?php renderActivityTable($pmmdCompletedTableRows, ["Pouch", "Route", "Received"], "No completed PMMD deliveries found."); ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="notice">
        Home is personalized from your actual ORDESK access and workflow data.
        <b>Role:</b> <?php echo h($role ?: "-"); ?>,
        <b>Department:</b> <?php echo h($department ?: "-"); ?>,
        <b>Branch:</b> <?php echo h($branch ?: "-"); ?>.
    </div>
</div>

<?php if ($isPmmd): ?>
<div class="pmmd-toast-stack" id="pmmdToastStack" aria-live="polite" aria-atomic="true"></div>
<script>
(function () {
    "use strict";

    const pollUrl = "dashboard.php?ajax=pmmd_live";
    const pollIntervalMs = 5000;
    const userKey = <?php echo json_encode((string)$user_id); ?>;
    const seenStorageKey = "ordesk_pmmd_seen_pickups_" + userKey;
    const notificationStorageKey = "ordesk_pmmd_notifications_" + userKey;
    const initialPickupAlerts = <?php echo json_encode($pmmdLiveInitial["pickup_alerts"] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const liveState = document.getElementById("pmmdLiveState");
    const enableNotificationsButton = document.getElementById("pmmdEnableNotifications");
    const toastStack = document.getElementById("pmmdToastStack");
    let pollInProgress = false;
    let serviceWorkerRegistration = null;

    function readSeenPickupIds() {
        try {
            const stored = JSON.parse(localStorage.getItem(seenStorageKey) || "null");
            if (Array.isArray(stored)) {
                return new Set(stored.map(String));
            }
        } catch (error) {
            console.warn("PMMD seen-pouch storage could not be read.", error);
        }
        return null;
    }

    function saveSeenPickupIds(ids) {
        try {
            localStorage.setItem(seenStorageKey, JSON.stringify(Array.from(ids).slice(-100)));
        } catch (error) {
            console.warn("PMMD seen-pouch storage could not be saved.", error);
        }
    }

    let seenPickupIds = readSeenPickupIds();
    if (seenPickupIds === null) {
        seenPickupIds = new Set(initialPickupAlerts.map(item => String(item.id)));
        saveSeenPickupIds(seenPickupIds);
    }

    function setLiveState(state, label) {
        if (!liveState) return;
        liveState.classList.remove("green", "orange", "red", "gray");
        liveState.classList.add(state);
        liveState.innerHTML = '<span class="pmmd-live-dot"></span>' + label;
    }

    function showToast(title, message) {
        if (!toastStack) return;
        const toast = document.createElement("div");
        toast.className = "pmmd-toast";

        const heading = document.createElement("strong");
        heading.textContent = title;
        const body = document.createElement("span");
        body.textContent = message;

        toast.appendChild(heading);
        toast.appendChild(body);
        toastStack.appendChild(toast);

        window.setTimeout(() => {
            toast.remove();
        }, 7000);
    }

    async function prepareServiceWorker() {
        if (!("serviceWorker" in navigator) || !window.isSecureContext) {
            return null;
        }

        try {
            serviceWorkerRegistration = await navigator.serviceWorker.register("pmmd-live-sw.js?v=V2.1028", {updateViaCache: "none"});
            return serviceWorkerRegistration;
        } catch (error) {
            console.warn("PMMD service worker registration failed.", error);
            return null;
        }
    }

    function notificationSupported() {
        return "Notification" in window && window.isSecureContext;
    }

    function refreshNotificationButton() {
        if (!enableNotificationsButton) return;

        if (!notificationSupported()) {
            enableNotificationsButton.textContent = "In-app Alerts Active";
            enableNotificationsButton.disabled = true;
            enableNotificationsButton.title = "Full browser notifications require HTTPS or localhost. Live in-app alerts are still active.";
            return;
        }

        if (Notification.permission === "granted") {
            enableNotificationsButton.textContent = "Notifications Enabled";
            enableNotificationsButton.disabled = true;
            localStorage.setItem(notificationStorageKey, "enabled");
            return;
        }

        if (Notification.permission === "denied") {
            enableNotificationsButton.textContent = "Notifications Blocked";
            enableNotificationsButton.disabled = true;
            return;
        }

        enableNotificationsButton.textContent = "Enable Notifications";
        enableNotificationsButton.disabled = false;
    }

    async function requestNotifications() {
        if (!notificationSupported()) {
            showToast("In-app alerts active", "Full phone/desktop notifications require HTTPS or localhost.");
            return;
        }

        try {
            const permission = await Notification.requestPermission();
            if (permission === "granted") {
                await prepareServiceWorker();
                localStorage.setItem(notificationStorageKey, "enabled");
                showToast("Notifications enabled", "New PMMD pickup tasks can now trigger a browser notification while ORDESK is running.");
            }
        } catch (error) {
            console.warn("Notification permission request failed.", error);
            showToast("Notification error", "The browser could not enable system notifications. In-app alerts remain active.");
        }

        refreshNotificationButton();
    }

    async function showSystemNotification(pouch) {
        if (!notificationSupported() || Notification.permission !== "granted") {
            return;
        }

        const title = "New PMMD Pouch for Pickup";
        const options = {
            body: pouch.pouch_code + " • " + pouch.source + " → " + pouch.target,
            icon: "assets/apple-touch-icon.png",
            badge: "assets/favicon-48x48.png",
            tag: "pmmd-pickup-" + pouch.id,
            renotify: false,
            data: { url: "pouch_delivery.php" }
        };

        try {
            const registration = serviceWorkerRegistration || await prepareServiceWorker();
            // Background push already alerts this browser; skip the duplicate system notification (the toast stays).
            if (registration && registration.pushManager && await registration.pushManager.getSubscription()) {
                return;
            }
            if (registration && typeof registration.showNotification === "function") {
                await registration.showNotification(title, options);
                return;
            }

            new Notification(title, options);
        } catch (error) {
            console.warn("System notification failed.", error);
        }
    }

    function statusTone(status) {
        const normalized = String(status || "").toUpperCase();
        if (["COMPLETED", "RECEIVED", "IN_STORAGE", "ACTIVE"].includes(normalized)) return "green";
        if (["FOR_PMMD_PICKUP", "HANDED_OVER", "PENDING", "FOR_RECEIVE", "SENT_TO_SM"].includes(normalized)) return "blue";
        if (["IN_TRANSIT", "IN TRANSIT", "FOR_RETURN", "APPROVED"].includes(normalized)) return "orange";
        if (["CANCELLED", "REJECTED", "DELETED"].includes(normalized)) return "red";
        return "gray";
    }

    function updateCards(counts) {
        Object.entries(counts || {}).forEach(([key, value]) => {
            const cardValue = document.querySelector('[data-pmmd-card="' + key + '"] p');
            if (cardValue) cardValue.textContent = String(Number(value) || 0);
        });
    }

    function buildPendingTask(title, count, description, tone) {
        const link = document.createElement("a");
        link.className = "pending-task";
        link.href = "pouch_delivery.php";

        const countNode = document.createElement("span");
        countNode.className = "pending-count " + tone;
        countNode.textContent = String(count);

        const textWrap = document.createElement("span");
        const strong = document.createElement("strong");
        strong.textContent = title;
        const small = document.createElement("small");
        small.textContent = description;
        textWrap.appendChild(strong);
        textWrap.appendChild(small);

        link.appendChild(countNode);
        link.appendChild(textWrap);
        return link;
    }

    function updatePendingTasks(counts) {
        const container = document.getElementById("pmmdPendingTasksContainer");
        if (!container) return;

        const tasks = [
            ["Pouches for Pickup", Number(counts.for_pickup) || 0, "Physical pouches waiting for PMMD pickup.", "blue"],
            ["Pouches In Transit", Number(counts.in_transit) || 0, "Courier pouches with an active 72-hour delivery timer.", "orange"],
            ["Handed Over", Number(counts.handed_over) || 0, "Delivered pouches waiting for destination confirmation.", "blue"]
        ].filter(task => task[1] > 0);

        const panel = document.createElement("div");
        panel.className = "panel pending-panel";

        const panelHead = document.createElement("div");
        panelHead.className = "panel-head";
        const titleWrap = document.createElement("div");
        const title = document.createElement("h2");
        title.textContent = "What Needs Your Attention";
        const subtitle = document.createElement("p");
        subtitle.className = "panel-sub";
        subtitle.textContent = "Current items that need action from your role or workspace.";
        titleWrap.appendChild(title);
        titleWrap.appendChild(subtitle);

        const total = tasks.reduce((sum, task) => sum + task[1], 0);
        const homePendingTotal = document.getElementById("homePendingTotal");
        if (homePendingTotal) homePendingTotal.textContent = String(total);
        const pill = document.createElement("span");
        pill.className = "pill " + (total > 0 ? "blue" : "green");
        pill.textContent = total > 0 ? total + " pending" : "All clear";
        panelHead.appendChild(titleWrap);
        panelHead.appendChild(pill);
        panel.appendChild(panelHead);

        if (tasks.length > 0) {
            const grid = document.createElement("div");
            grid.className = "pending-grid";
            tasks.forEach(task => grid.appendChild(buildPendingTask(task[0], task[1], task[2], task[3])));
            panel.appendChild(grid);
        } else {
            const empty = document.createElement("div");
            empty.className = "empty-state";
            empty.textContent = "No action items need your attention right now.";
            panel.appendChild(empty);
        }

        container.replaceChildren(panel);
    }

    function updateChart(counts) {
        const chart = document.getElementById("pmmdCourierChart");
        if (!chart) return;

        const values = [
            Number(counts.for_pickup) || 0,
            Number(counts.in_transit) || 0,
            Number(counts.handed_over) || 0,
            Number(counts.completed) || 0
        ];
        const max = Math.max(...values, 1);
        const items = chart.querySelectorAll(".bar-item");

        items.forEach((item, index) => {
            const value = values[index] || 0;
            const valueNode = item.querySelector(".bar-value");
            const barNode = item.querySelector(".bar");
            if (valueNode) valueNode.textContent = String(value);
            if (barNode) barNode.style.height = Math.max(8, Math.round((value / max) * 150)) + "px";
        });
    }

    function updateRecentTable(rows) {
        const tableContainer = document.getElementById("pmmdRecentCourierTable");
        if (!tableContainer) return;

        const tbody = tableContainer.querySelector("tbody");
        if (!tbody) return;
        tbody.replaceChildren();

        if (!Array.isArray(rows) || rows.length === 0) {
            const tr = document.createElement("tr");
            const td = document.createElement("td");
            td.colSpan = 3;
            td.className = "empty";
            td.textContent = "No PMMD courier pouch records found.";
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }

        rows.forEach(row => {
            const tr = document.createElement("tr");
            const pouchCell = document.createElement("td");
            const pouchCode = document.createElement("b");
            pouchCode.textContent = row.pouch_code || "-";
            pouchCell.appendChild(pouchCode);

            const routeCell = document.createElement("td");
            routeCell.textContent = (row.source || "-") + " → " + (row.target || "-");

            const statusCell = document.createElement("td");
            const statusBadge = document.createElement("span");
            statusBadge.className = "pill " + statusTone(row.status);
            statusBadge.textContent = String(row.status || "-").replaceAll("_", " ");
            statusCell.appendChild(statusBadge);

            tr.appendChild(pouchCell);
            tr.appendChild(routeCell);
            tr.appendChild(statusCell);
            tbody.appendChild(tr);
        });
    }

    function formatPmmdDateTime(value) {
        if (!value) return "-";
        const parsed = new Date(String(value).replace(" ", "T"));
        if (Number.isNaN(parsed.getTime())) return String(value);

        return parsed.toLocaleString("en-PH", {
            month: "short",
            day: "numeric",
            year: "numeric",
            hour: "numeric",
            minute: "2-digit"
        });
    }

    function updateCompletedDeliveries(rows, completedCount) {
        const countNode = document.getElementById("pmmdCompletedDeliveriesCount");
        if (countNode) {
            countNode.textContent = String(Number(completedCount) || 0) + " completed";
        }

        const tableContainer = document.getElementById("pmmdCompletedDeliveriesTable");
        if (!tableContainer) return;

        const tbody = tableContainer.querySelector("tbody");
        if (!tbody) return;
        tbody.replaceChildren();

        if (!Array.isArray(rows) || rows.length === 0) {
            const tr = document.createElement("tr");
            const td = document.createElement("td");
            td.colSpan = 3;
            td.className = "empty";
            td.textContent = "No completed PMMD deliveries found.";
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }

        rows.forEach(row => {
            const tr = document.createElement("tr");

            const pouchCell = document.createElement("td");
            const pouchCode = document.createElement("b");
            pouchCode.textContent = row.pouch_code || "-";
            pouchCell.appendChild(pouchCode);

            const routeCell = document.createElement("td");
            routeCell.textContent = (row.source || "-") + " → " + (row.target || "-");

            const receivedCell = document.createElement("td");
            receivedCell.textContent = formatPmmdDateTime(row.received_at);

            tr.appendChild(pouchCell);
            tr.appendChild(routeCell);
            tr.appendChild(receivedCell);
            tbody.appendChild(tr);
        });
    }

    function processPickupAlerts(alerts) {
        if (!Array.isArray(alerts)) return;
        const newAlerts = alerts.filter(item => !seenPickupIds.has(String(item.id)));

        alerts.forEach(item => seenPickupIds.add(String(item.id)));
        saveSeenPickupIds(seenPickupIds);

        if (newAlerts.length === 0) return;

        const first = newAlerts[0];
        const suffix = newAlerts.length > 1 ? " + " + (newAlerts.length - 1) + " more" : "";
        showToast("New pouch for pickup" + suffix, first.pouch_code + " • " + first.source + " → " + first.target);
        showSystemNotification(first);

        if (navigator.vibrate) {
            navigator.vibrate([180, 80, 180]);
        }
    }

    async function refreshPmmdDashboard() {
        if (pollInProgress) return;
        pollInProgress = true;

        try {
            const response = await fetch(pollUrl, {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                headers: { "X-Requested-With": "XMLHttpRequest" }
            });

            if (!response.ok) {
                throw new Error("Home live request failed with status " + response.status);
            }

            const payload = await response.json();
            if (!payload.success || !payload.data) {
                throw new Error(payload.message || "Invalid live dashboard response.");
            }

            updateCards(payload.data.counts || {});
            updatePendingTasks(payload.data.counts || {});
            updateChart(payload.data.counts || {});
            updateRecentTable(payload.data.recent || []);
            updateCompletedDeliveries(payload.data.completed || [], (payload.data.counts && payload.data.counts.completed) || 0);
            processPickupAlerts(payload.data.pickup_alerts || []);
            setLiveState("green", "Live");
        } catch (error) {
            console.warn("PMMD dashboard live sync failed.", error);
            setLiveState(navigator.onLine ? "orange" : "red", navigator.onLine ? "Retrying" : "Offline");
        } finally {
            pollInProgress = false;
        }
    }

    window.addEventListener("online", () => {
        setLiveState("green", "Live");
        refreshPmmdDashboard();
    });

    window.addEventListener("offline", () => setLiveState("red", "Offline"));

    if (enableNotificationsButton) {
        enableNotificationsButton.addEventListener("click", requestNotifications);
    }

    refreshNotificationButton();
    if (notificationSupported() && localStorage.getItem(notificationStorageKey) === "enabled" && Notification.permission === "granted") {
        prepareServiceWorker();
    }

    refreshPmmdDashboard();
    window.setInterval(refreshPmmdDashboard, pollIntervalMs);
})();
</script>
<?php endif; ?>
</body>
</html>
