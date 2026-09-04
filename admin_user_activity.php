<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$activity = adminControlRecentActivity($conn, 160);
$fileActivity = adminControlFileActivity($conn, 60);
$activityToday = adminControlTableExists($conn, "activity_logs")
    ? adminControlCount($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE DATE(created_at) = CURDATE()")
    : 0;

adminControlRenderHeader("User Activity", "Central admin feed for user actions, module movements, and secure file activity.");
?>

<div class="stats">
    <div class="stat"><span>General Logs</span><strong><?php echo intval(count($activity)); ?></strong></div>
    <div class="stat"><span>File Logs</span><strong><?php echo intval(count($fileActivity)); ?></strong></div>
    <div class="stat"><span>Today</span><strong><?php echo intval($activityToday); ?></strong></div>
    <div class="stat"><span>Full History</span><strong><a class="btn" href="activity_logs.php">Open</a></strong></div>
</div>

<section class="card">
    <h2>Recent General Activity</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>User</th>
                <th>Role / Branch</th>
                <th>Module</th>
                <th>Action</th>
                <th>Reference</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($activity) === 0): ?>
                <tr><td colspan="7" class="empty">No activity logs found.</td></tr>
            <?php else: ?>
                <?php foreach ($activity as $row): ?>
                    <tr>
                        <td><?php echo adminControlH(adminControlFormatDate($row["created_at"])); ?></td>
                        <td><?php echo adminControlH($row["user_email"] ?: "-"); ?></td>
                        <td><?php echo adminControlH(($row["role"] ?: "-") . " / " . ($row["branch"] ?: "-")); ?></td>
                        <td><?php echo adminControlH($row["module"] ?: "-"); ?></td>
                        <td><span class="pill info"><?php echo adminControlH($row["action"] ?: "-"); ?></span></td>
                        <td><span class="code"><?php echo adminControlH($row["reference_code"] ?: "-"); ?></span></td>
                        <td><?php echo adminControlH($row["details"] ?: "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2>Recent Secure File Activity</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>User</th>
                <th>Scope</th>
                <th>Action</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($fileActivity) === 0): ?>
                <tr><td colspan="5" class="empty">No secure file activity found.</td></tr>
            <?php else: ?>
                <?php foreach ($fileActivity as $row): ?>
                    <tr>
                        <td><?php echo adminControlH(adminControlFormatDate($row["created_at"])); ?></td>
                        <td><?php echo adminControlH($row["user_email"] ?: "-"); ?></td>
                        <td><?php echo adminControlH($row["storage_scope"] ?: "-"); ?></td>
                        <td><span class="pill <?php echo strpos(strtoupper($row["action"]), "DENIED") !== false ? "danger" : "info"; ?>"><?php echo adminControlH($row["action"] ?: "-"); ?></span></td>
                        <td><?php echo adminControlH($row["details"] ?: "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
