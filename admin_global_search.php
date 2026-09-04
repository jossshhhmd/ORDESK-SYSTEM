<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$search = trim((string)($_GET["q"] ?? ""));
$moduleFilter = strtoupper(trim((string)($_GET["module"] ?? "")));
$filters = adminControlGlobalSearchFilters();
if (!array_key_exists($moduleFilter, $filters)) {
    $moduleFilter = "";
}

$results = [];
$tooShort = false;
if ($search !== "") {
    if (strlen($search) < 2) {
        $tooShort = true;
    } else {
        $results = adminControlGlobalSearch($conn, $search, $moduleFilter, 35);
    }
}

$active = 0;
$final = 0;
$moduleHits = [];
foreach ($results as $row) {
    if ($row["is_final"]) {
        $final++;
    } else {
        $active++;
    }
    $moduleHits[$row["module"]] = true;
}

adminControlRenderHeader("Global Ticket Search", "Search Jobs, BackJobs, Quotations, Pouches, Billing, HR, Audit, Creatives, and other records in one admin screen.");
?>

<section class="card filter-card">
    <div class="section-head">
        <div>
            <h2>Search any record</h2>
            <p class="muted">Use Job No., BackJob No., Quotation No., Pouch No., customer, branch, LWF, Alliance No., item, or status.</p>
        </div>
    </div>
    <form method="get" class="global-search-form" autocomplete="off">
        <div>
            <label>Search keyword</label>
            <input type="text" name="q" value="<?php echo adminControlH($search); ?>" placeholder="Example: QTN-2026, BJOB-2026, JOB-2026, PCH, customer name, LWF, Alliance..." autofocus>
        </div>
        <div>
            <label>Module filter</label>
            <select name="module">
                <?php foreach ($filters as $key => $label): ?>
                    <option value="<?php echo adminControlH($key); ?>" <?php echo $moduleFilter === $key ? "selected" : ""; ?>><?php echo adminControlH($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="global-search-actions">
            <button type="submit" class="btn btn-primary">Search</button>
            <a class="btn" href="admin_global_search.php">Clear</a>
        </div>
    </form>
</section>

<div class="stats">
    <div class="stat"><span>Results</span><strong><?php echo intval(count($results)); ?></strong></div>
    <div class="stat"><span>Active</span><strong><?php echo intval($active); ?></strong></div>
    <div class="stat"><span>Final / Completed</span><strong><?php echo intval($final); ?></strong></div>
    <div class="stat"><span>Modules Found</span><strong><?php echo intval(count($moduleHits)); ?></strong></div>
</div>

<section class="card">
    <h2>Search Results</h2>
    <table>
        <thead>
            <tr>
                <th>Module</th>
                <th>Department</th>
                <th>Record</th>
                <th>Status</th>
                <th>Owner / Branch</th>
                <th>Due Date</th>
                <th>Last Update</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($search === ""): ?>
                <tr><td colspan="8" class="empty">Type a keyword above to search across ORDESK records.</td></tr>
            <?php elseif ($tooShort): ?>
                <tr><td colspan="8" class="empty">Please enter at least 2 characters.</td></tr>
            <?php elseif (count($results) === 0): ?>
                <tr><td colspan="8" class="empty">No matching records found.</td></tr>
            <?php else: ?>
                <?php foreach ($results as $row): ?>
                    <tr>
                        <td><?php echo adminControlH($row["module"]); ?></td>
                        <td><?php echo adminControlH($row["department"]); ?></td>
                        <td>
                            <span class="code"><?php echo adminControlH($row["code"]); ?></span><br>
                            <span class="muted"><?php echo adminControlH($row["title"] ?: "-"); ?></span>
                            <?php if (!empty($row["match_summary"])): ?>
                                <div class="match-summary">Matched: <?php echo adminControlH($row["match_summary"]); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="pill <?php echo adminControlH(adminControlStatusClass($row["status"])); ?>"><?php echo adminControlH($row["status"]); ?></span></td>
                        <td><?php echo adminControlH($row["owner"] ?: "-"); ?></td>
                        <td><?php echo adminControlH($row["due_date"] ?: "-"); ?></td>
                        <td><?php echo adminControlH(adminControlFormatDate($row["updated_at"] ?: $row["created_at"])); ?><br><span class="muted"><?php echo adminControlH($row["age_label"]); ?></span></td>
                        <td><a class="btn" href="<?php echo adminControlH($row["link"]); ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
