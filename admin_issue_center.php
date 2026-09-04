<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/admin_control.php";

require_csrf_for_post();
ordesk_require_admin();

function adminIssueFlash($type, $message) {
    $_SESSION["admin_issue_flash_" . $type] = $message;
}

function adminIssueGetFlash($type) {
    $key = "admin_issue_flash_" . $type;
    $message = $_SESSION[$key] ?? "";
    unset($_SESSION[$key]);
    return $message;
}

function adminIssueFilterValue($value, $allowed, $default = "") {
    $value = strtoupper(trim((string)$value));
    return in_array($value, $allowed, true) ? $value : $default;
}

function adminIssueStatusFromLatest($latest) {
    if (!$latest) return "NEW";

    $status = strtoupper(trim((string)($latest["resolution_status"] ?? "REVIEWED")));
    return in_array($status, ["REVIEWED", "FIXED", "NEEDS_ACTION"], true) ? $status : "REVIEWED";
}

function adminIssueMatchesSearch($issue, $search) {
    $search = strtolower(trim((string)$search));
    if ($search === "") return true;

    $ticket = $issue["ticket"] ?? [];
    $haystack = strtolower(implode(" ", [
        $issue["severity"] ?? "",
        $issue["type"] ?? "",
        $issue["message"] ?? "",
        $ticket["module"] ?? "",
        $ticket["code"] ?? "",
        $ticket["title"] ?? "",
        $ticket["status"] ?? "",
        $ticket["owner"] ?? "",
        $ticket["age_label"] ?? ""
    ]));

    return strpos($haystack, $search) !== false;
}

$search = trim((string)($_GET["search"] ?? ""));
$severityFilter = adminIssueFilterValue($_GET["severity_filter"] ?? "", ["CRITICAL", "HIGH", "MEDIUM"], "");
$reviewFilter = adminIssueFilterValue($_GET["review_filter"] ?? "", ["NEW", "REVIEWED", "FIXED", "NEEDS_ACTION"], "");
$filterQuery = http_build_query([
    "search" => $search,
    "severity_filter" => $severityFilter,
    "review_filter" => $reviewFilter
]);

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && ($_POST["action"] ?? "") === "mark_admin_issue") {
    $payload = adminControlIssuePayloadFromPost($_POST);

    if (adminControlSaveIssueResolution($conn, $payload)) {
        $label = $payload["resolution_status"] === "FIXED" ? "fixed" : "reviewed";
        adminIssueFlash("success", "Issue marked as " . $label . ": " . ($payload["ticket_code"] ?: "-"));
    } else {
        adminIssueFlash("error", "Unable to save issue review. Please try again.");
    }

    $returnQuery = http_build_query([
        "search" => trim((string)($_POST["search"] ?? "")),
        "severity_filter" => adminIssueFilterValue($_POST["severity_filter"] ?? "", ["CRITICAL", "HIGH", "MEDIUM"], ""),
        "review_filter" => adminIssueFilterValue($_POST["review_filter"] ?? "", ["NEW", "REVIEWED", "FIXED", "NEEDS_ACTION"], "")
    ]);

    header("Location: admin_issue_center.php" . ($returnQuery !== "" ? "?" . $returnQuery : ""));
    exit;
}

$allIssues = adminControlDetectIssues($conn, 500);
$issueResolutionMap = adminControlLatestIssueResolutions($conn);
$recentResolutions = adminControlRecentIssueResolutions($conn, "", "", 20);
$critical = 0;
$high = 0;
$medium = 0;
$newCount = 0;
$reviewedCount = 0;
$fixedCount = 0;
$criticalPending = 0;
$issues = [];

foreach ($allIssues as $issue) {
    $payload = adminControlIssuePayload($issue);
    $latest = $issueResolutionMap[$payload["issue_key"]] ?? null;
    $reviewStatus = adminIssueStatusFromLatest($latest);
    $severity = strtoupper($issue["severity"]);

    if ($severity === "CRITICAL") $critical++;
    if ($severity === "HIGH") $high++;
    if ($severity === "MEDIUM") $medium++;
    if ($reviewStatus === "NEW") $newCount++;
    if ($reviewStatus === "REVIEWED") $reviewedCount++;
    if ($reviewStatus === "FIXED") $fixedCount++;
    if ($severity === "CRITICAL" && $reviewStatus !== "FIXED") $criticalPending++;

    if ($severityFilter !== "" && $severity !== $severityFilter) continue;
    if ($reviewFilter !== "" && $reviewStatus !== $reviewFilter) continue;
    if (!adminIssueMatchesSearch($issue, $search)) continue;

    $issues[] = $issue;
}

adminControlRenderHeader("Issue Center", "Troubleshooting list for stuck workflows, overdue records, invalid statuses, and missing uploaded files.");
$successMessage = adminIssueGetFlash("success");
$errorMessage = adminIssueGetFlash("error");
?>

<?php if ($successMessage !== ""): ?>
    <div class="alert alert-success"><?php echo adminControlH($successMessage); ?></div>
<?php endif; ?>

<?php if ($errorMessage !== ""): ?>
    <div class="alert alert-error"><?php echo adminControlH($errorMessage); ?></div>
<?php endif; ?>

<div class="stats">
    <div class="stat"><span>Visible Issues</span><strong><?php echo intval(count($issues)); ?></strong></div>
    <div class="stat"><span>New Issues</span><strong><?php echo intval($newCount); ?></strong></div>
    <div class="stat"><span>Reviewed</span><strong><?php echo intval($reviewedCount); ?></strong></div>
    <div class="stat"><span>Fixed</span><strong><?php echo intval($fixedCount); ?></strong></div>
    <div class="stat"><span>Critical Pending</span><strong><?php echo intval($criticalPending); ?></strong></div>
</div>

<section class="card filter-card">
    <div class="section-head">
        <div>
            <h2>Search & Filter</h2>
            <p class="muted">Find issue records by ticket no., module, issue type, status, owner, or age.</p>
        </div>
        <span class="pill info"><?php echo intval(count($allIssues)); ?> total detected</span>
    </div>

    <form method="GET" class="issue-filter-form">
        <div>
            <label for="issue-search">Search</label>
            <input id="issue-search" type="text" name="search" value="<?php echo adminControlH($search); ?>" placeholder="Ticket no., module, issue, owner...">
        </div>

        <div>
            <label for="severity-filter">Severity</label>
            <select id="severity-filter" name="severity_filter">
                <option value="">All Severity</option>
                <?php foreach (["CRITICAL", "HIGH", "MEDIUM"] as $severityOption): ?>
                    <option value="<?php echo adminControlH($severityOption); ?>" <?php echo $severityFilter === $severityOption ? "selected" : ""; ?>><?php echo adminControlH($severityOption); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="review-filter">Fix Status</label>
            <select id="review-filter" name="review_filter">
                <option value="">All Fix Status</option>
                <?php foreach (["NEW" => "New", "REVIEWED" => "Reviewed", "FIXED" => "Fixed", "NEEDS_ACTION" => "Needs Action"] as $value => $label): ?>
                    <option value="<?php echo adminControlH($value); ?>" <?php echo $reviewFilter === $value ? "selected" : ""; ?>><?php echo adminControlH($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="admin_issue_center.php" class="btn">Clear</a>
        </div>
    </form>

    <div class="filter-chips">
        <a class="pill <?php echo $severityFilter === "" && $reviewFilter === "" ? "info" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>">All</a>
        <a class="pill <?php echo $severityFilter === "CRITICAL" ? "danger" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=CRITICAL&review_filter=<?php echo rawurlencode($reviewFilter); ?>">Critical</a>
        <a class="pill <?php echo $severityFilter === "HIGH" ? "danger" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=HIGH&review_filter=<?php echo rawurlencode($reviewFilter); ?>">High</a>
        <a class="pill <?php echo $severityFilter === "MEDIUM" ? "warning" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=MEDIUM&review_filter=<?php echo rawurlencode($reviewFilter); ?>">Medium</a>
        <a class="pill <?php echo $reviewFilter === "NEW" ? "warning" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=<?php echo rawurlencode($severityFilter); ?>&review_filter=NEW">New</a>
        <a class="pill <?php echo $reviewFilter === "REVIEWED" ? "info" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=<?php echo rawurlencode($severityFilter); ?>&review_filter=REVIEWED">Reviewed</a>
        <a class="pill <?php echo $reviewFilter === "FIXED" ? "success" : "neutral"; ?>" href="admin_issue_center.php?search=<?php echo rawurlencode($search); ?>&severity_filter=<?php echo rawurlencode($severityFilter); ?>&review_filter=FIXED">Fixed</a>
    </div>
</section>

<section class="card">
    <div class="section-head">
        <div>
            <h2>Detected Issues</h2>
            <p class="muted"><?php echo intval(count($issues)); ?> issue(s) shown after filters.</p>
        </div>
        <?php if ($search !== "" || $severityFilter !== "" || $reviewFilter !== ""): ?>
            <a class="btn btn-small" href="admin_issue_center.php">Reset View</a>
        <?php endif; ?>
    </div>
    <table class="issue-table">
        <thead>
            <tr>
                <th>Priority</th>
                <th>Issue Details</th>
                <th>Record</th>
                <th>Timeline</th>
                <th>Guided Fix</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($issues) === 0): ?>
                <tr><td colspan="5" class="empty">No issues match the current filters.</td></tr>
            <?php else: ?>
                <?php foreach ($issues as $issue): $ticket = $issue["ticket"]; $payload = adminControlIssuePayload($issue); $latest = $issueResolutionMap[$payload["issue_key"]] ?? null; ?>
                    <tr>
                        <td><span class="pill <?php echo adminControlH(adminControlSeverityClass($issue["severity"])); ?>"><?php echo adminControlH($issue["severity"]); ?></span></td>
                        <td class="issue-details">
                            <strong><?php echo adminControlH($issue["type"]); ?></strong>
                            <br><span class="muted"><?php echo adminControlH($issue["message"]); ?></span>
                            <span class="issue-label">Module</span>
                            <?php echo adminControlH($ticket["module"]); ?>
                        </td>
                        <td class="issue-record">
                            <span class="code"><?php echo adminControlH($ticket["code"]); ?></span>
                            <br><span class="muted"><?php echo adminControlH($ticket["title"]); ?></span>
                            <div class="issue-meta">
                                <span class="pill <?php echo adminControlH(adminControlStatusClass($ticket["status"])); ?>"><?php echo adminControlH($ticket["status"]); ?></span>
                                <span class="pill info"><?php echo adminControlH($ticket["owner"] ?: "No owner"); ?></span>
                            </div>
                        </td>
                        <td class="issue-timeline">
                            <span class="issue-label">Last Update</span>
                            <?php echo adminControlH(adminControlFormatDate($ticket["updated_at"] ?: $ticket["created_at"])); ?>
                            <br><span class="muted"><?php echo adminControlH($ticket["age_label"]); ?></span>

                            <span class="issue-label">Latest Review</span>
                            <?php if ($latest): ?>
                                <span class="pill <?php echo $latest["resolution_status"] === "FIXED" ? "success" : "info"; ?>"><?php echo adminControlH($latest["resolution_status"]); ?></span>
                                <br><span class="muted"><?php echo adminControlH(adminControlFormatDate($latest["created_at"] ?? "")); ?></span>
                                <br><span class="muted"><?php echo adminControlH($latest["resolved_by_name"] ?: ($latest["resolved_by_email"] ?? "-")); ?></span>
                            <?php else: ?>
                                <span class="pill warning">NEW</span>
                            <?php endif; ?>
                        </td>
                        <td class="issue-actions">
                            <div class="issue-action-row">
                                <a class="btn btn-small" href="<?php echo adminControlH($ticket["link"]); ?>">Open Fix</a>
                            </div>
                            <form method="POST" class="issue-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="mark_admin_issue">
                                <input type="hidden" name="search" value="<?php echo adminControlH($search); ?>">
                                <input type="hidden" name="severity_filter" value="<?php echo adminControlH($severityFilter); ?>">
                                <input type="hidden" name="review_filter" value="<?php echo adminControlH($reviewFilter); ?>">
                                <?php echo adminControlIssueHiddenFields($issue); ?>
                                <input type="text" name="resolution_remarks" placeholder="Fix note / action taken">
                                <button class="btn btn-small" type="submit" name="resolution_status" value="REVIEWED">Reviewed</button>
                                <button class="btn btn-small btn-success" type="submit" name="resolution_status" value="FIXED">Fixed</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<details class="card log-details">
    <summary>
        <div>
            <h2>Issue Fix Log</h2>
            <p class="muted"><?php echo intval(count($recentResolutions)); ?> latest review/fix action(s). Open only when you need the history.</p>
        </div>
    </summary>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Status</th>
                <th>Ticket</th>
                <th>Module</th>
                <th>Admin</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($recentResolutions) > 0): ?>
                <?php foreach ($recentResolutions as $row): ?>
                    <tr>
                        <td><?php echo adminControlH(adminControlFormatDate($row["created_at"] ?? "")); ?></td>
                        <td><span class="pill <?php echo ($row["resolution_status"] ?? "") === "FIXED" ? "success" : "info"; ?>"><?php echo adminControlH($row["resolution_status"] ?? "REVIEWED"); ?></span></td>
                        <td><a href="<?php echo adminControlH($row["ticket_link"] ?? "#"); ?>" class="code"><?php echo adminControlH($row["ticket_code"] ?? "-"); ?></a><br><span class="muted"><?php echo adminControlH($row["issue_type"] ?? "Issue"); ?></span></td>
                        <td><?php echo adminControlH($row["module"] ?? "-"); ?></td>
                        <td><?php echo adminControlH($row["resolved_by_name"] ?: ($row["resolved_by_email"] ?? "-")); ?></td>
                        <td><?php echo adminControlH($row["remarks"] ?: "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" class="empty">No issue review or fix log yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</details>

<?php adminControlRenderFooter(); ?>
