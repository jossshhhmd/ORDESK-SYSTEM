<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$tickets = adminControlTicketRows($conn, 140);
$active = 0;
$final = 0;
foreach ($tickets as $ticket) {
    if ($ticket["is_final"]) $final++; else $active++;
}

adminControlRenderHeader("Ticket Monitor", "One admin view for tickets and workflow records across departments.");
?>

<div class="stats">
    <div class="stat"><span>Total Visible</span><strong><?php echo intval(count($tickets)); ?></strong></div>
    <div class="stat"><span>Active</span><strong><?php echo intval($active); ?></strong></div>
    <div class="stat"><span>Final / Completed</span><strong><?php echo intval($final); ?></strong></div>
    <div class="stat"><span>Modules</span><strong><?php echo intval(count(adminControlSources())); ?></strong></div>
</div>

<section class="card">
    <h2>All Department Tickets</h2>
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
            <?php if (count($tickets) === 0): ?>
                <tr><td colspan="8" class="empty">No ticket records found.</td></tr>
            <?php else: ?>
                <?php foreach ($tickets as $ticket): ?>
                    <tr>
                        <td><?php echo adminControlH($ticket["module"]); ?></td>
                        <td><?php echo adminControlH($ticket["department"]); ?></td>
                        <td><span class="code"><?php echo adminControlH($ticket["code"]); ?></span><br><span class="muted"><?php echo adminControlH($ticket["title"]); ?></span></td>
                        <td><span class="pill <?php echo adminControlH(adminControlStatusClass($ticket["status"])); ?>"><?php echo adminControlH($ticket["status"]); ?></span></td>
                        <td><?php echo adminControlH($ticket["owner"] ?: "-"); ?></td>
                        <td><?php echo adminControlH($ticket["due_date"] ?: "-"); ?></td>
                        <td><?php echo adminControlH(adminControlFormatDate($ticket["updated_at"] ?: $ticket["created_at"])); ?><br><span class="muted"><?php echo adminControlH($ticket["age_label"]); ?></span></td>
                        <td><a class="btn" href="<?php echo adminControlH($ticket["link"]); ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
