<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$tickets = adminControlTicketRows($conn, 80);
$issues = adminControlDetectIssues($conn, 200);
$activity = adminControlRecentActivity($conn, 8);
$imports = adminControlImportBatches($conn, 6);

$activeTickets = 0;
$completedTickets = 0;
foreach ($tickets as $ticket) {
    if ($ticket["is_final"]) $completedTickets++; else $activeTickets++;
}

$criticalIssues = 0;
foreach ($issues as $issue) {
    if (in_array(strtoupper($issue["severity"]), ["CRITICAL", "HIGH"], true)) {
        $criticalIssues++;
    }
}

adminControlRenderHeader("System Overview", "System admin snapshot for ticket movement, issues, user activity, and import health.");
?>

<div class="stats">
    <div class="stat"><span>Active Tickets</span><strong><?php echo intval($activeTickets); ?></strong></div>
    <div class="stat"><span>Completed / Final</span><strong><?php echo intval($completedTickets); ?></strong></div>
    <div class="stat"><span>Open Issues</span><strong><?php echo intval(count($issues)); ?></strong></div>
    <div class="stat"><span>Critical / High</span><strong><?php echo intval($criticalIssues); ?></strong></div>
</div>

<div class="grid-2">
    <section class="card">
        <h2>Priority Issues</h2>
        <table>
            <thead>
                <tr>
                    <th>Severity</th>
                    <th>Module</th>
                    <th>Record</th>
                    <th>Issue</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($issues) === 0): ?>
                    <tr><td colspan="5" class="empty">No active issue detected.</td></tr>
                <?php else: ?>
                    <?php foreach (array_slice($issues, 0, 8) as $issue): ?>
                        <tr>
                            <td><span class="pill <?php echo adminControlH(adminControlSeverityClass($issue["severity"])); ?>"><?php echo adminControlH($issue["severity"]); ?></span></td>
                            <td><?php echo adminControlH($issue["ticket"]["module"]); ?></td>
                            <td><span class="code"><?php echo adminControlH($issue["ticket"]["code"]); ?></span></td>
                            <td><strong><?php echo adminControlH($issue["type"]); ?></strong><br><span class="muted"><?php echo adminControlH($issue["message"]); ?></span></td>
                            <td><a class="btn" href="<?php echo adminControlH($issue["ticket"]["link"]); ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2>Recent User Activity</h2>
        <table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Module</th>
                    <th>Action</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($activity) === 0): ?>
                    <tr><td colspan="4" class="empty">No activity logs found.</td></tr>
                <?php else: ?>
                    <?php foreach ($activity as $row): ?>
                        <tr>
                            <td><?php echo adminControlH($row["user_email"] ?: "-"); ?></td>
                            <td><?php echo adminControlH($row["module"] ?: "-"); ?></td>
                            <td><span class="pill info"><?php echo adminControlH($row["action"] ?: "-"); ?></span></td>
                            <td><?php echo adminControlH(adminControlFormatDate($row["created_at"])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</div>

<section class="card">
    <h2>Latest Tickets Across Modules</h2>
    <table>
        <thead>
            <tr>
                <th>Module</th>
                <th>Record</th>
                <th>Status</th>
                <th>Owner / Branch</th>
                <th>Last Update</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($tickets) === 0): ?>
                <tr><td colspan="6" class="empty">No ticket records found.</td></tr>
            <?php else: ?>
                <?php foreach (array_slice($tickets, 0, 12) as $ticket): ?>
                    <tr>
                        <td><?php echo adminControlH($ticket["module"]); ?></td>
                        <td><span class="code"><?php echo adminControlH($ticket["code"]); ?></span><br><span class="muted"><?php echo adminControlH($ticket["title"]); ?></span></td>
                        <td><span class="pill <?php echo adminControlH(adminControlStatusClass($ticket["status"])); ?>"><?php echo adminControlH($ticket["status"]); ?></span></td>
                        <td><?php echo adminControlH($ticket["owner"] ?: "-"); ?></td>
                        <td><?php echo adminControlH(adminControlFormatDate($ticket["updated_at"] ?: $ticket["created_at"])); ?><br><span class="muted"><?php echo adminControlH($ticket["age_label"]); ?></span></td>
                        <td><a class="btn" href="<?php echo adminControlH($ticket["link"]); ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2>Recent Import Batches</h2>
    <table>
        <thead>
            <tr>
                <th>File</th>
                <th>Type</th>
                <th>Status</th>
                <th>Rows</th>
                <th>Errors</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($imports) === 0): ?>
                <tr><td colspan="6" class="empty">No import batches found.</td></tr>
            <?php else: ?>
                <?php foreach ($imports as $batch): ?>
                    <tr>
                        <td><?php echo adminControlH($batch["original_file_name"]); ?></td>
                        <td><?php echo adminControlH($batch["import_type"]); ?></td>
                        <td><span class="pill <?php echo adminControlH(adminControlStatusClass($batch["status"])); ?>"><?php echo adminControlH($batch["status"]); ?></span></td>
                        <td><?php echo intval($batch["total_rows"]); ?></td>
                        <td><?php echo intval($batch["error_rows"]); ?></td>
                        <td><?php echo adminControlH(adminControlFormatDate($batch["created_at"])); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
