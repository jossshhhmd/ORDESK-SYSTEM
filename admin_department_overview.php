<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$rows = adminControlDepartmentRows($conn);

adminControlRenderHeader("Department Overview", "Per department/module status so admin can see active workload, issues, and latest movement.");
?>

<section class="card">
    <h2>Department / Module Status</h2>
    <table>
        <thead>
            <tr>
                <th>Department</th>
                <th>Module</th>
                <th>Active</th>
                <th>Completed / Final</th>
                <th>Issues</th>
                <th>Last Activity</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo adminControlH($row["department"]); ?></td>
                    <td><?php echo adminControlH($row["module"]); ?></td>
                    <td><span class="pill info"><?php echo intval($row["active"]); ?></span></td>
                    <td><span class="pill success"><?php echo intval($row["completed"]); ?></span></td>
                    <td><span class="pill <?php echo intval($row["issues"]) > 0 ? "danger" : "success"; ?>"><?php echo intval($row["issues"]); ?></span></td>
                    <td><?php echo adminControlH($row["last_activity"]); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
