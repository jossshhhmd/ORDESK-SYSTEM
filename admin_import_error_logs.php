<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/admin_control.php";

ordesk_require_admin();

$batches = adminControlImportBatches($conn, 80);
$errorRows = adminControlImportErrorRows($conn, 100);
$totalRows = 0;
$totalErrors = 0;
foreach ($batches as $batch) {
    $totalRows += intval($batch["total_rows"]);
    $totalErrors += intval($batch["error_rows"]);
}

adminControlRenderHeader("Import / Error Logs", "Audit CSV/Excel import batches, error rows, and records that need correction before re-import.");
?>

<div class="stats">
    <div class="stat"><span>Import Batches</span><strong><?php echo intval(count($batches)); ?></strong></div>
    <div class="stat"><span>Total Rows</span><strong><?php echo intval($totalRows); ?></strong></div>
    <div class="stat"><span>Error Rows</span><strong><?php echo intval($totalErrors); ?></strong></div>
    <div class="stat"><span>Import Tool</span><strong><a class="btn" href="audit_import.php">Open</a></strong></div>
</div>

<section class="card">
    <h2>Import Batches</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>File</th>
                <th>Type</th>
                <th>Status</th>
                <th>Total</th>
                <th>Valid</th>
                <th>Errors</th>
                <th>Imported</th>
                <th>User</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($batches) === 0): ?>
                <tr><td colspan="9" class="empty">No import batches found.</td></tr>
            <?php else: ?>
                <?php foreach ($batches as $batch): ?>
                    <tr>
                        <td><?php echo adminControlH(adminControlFormatDate($batch["created_at"])); ?></td>
                        <td><?php echo adminControlH($batch["original_file_name"]); ?></td>
                        <td><?php echo adminControlH($batch["import_type"]); ?></td>
                        <td><span class="pill <?php echo adminControlH(adminControlStatusClass($batch["status"])); ?>"><?php echo adminControlH($batch["status"]); ?></span></td>
                        <td><?php echo intval($batch["total_rows"]); ?></td>
                        <td><?php echo intval($batch["valid_rows"]); ?></td>
                        <td><?php echo intval($batch["error_rows"]); ?></td>
                        <td><?php echo intval($batch["imported_rows"]); ?></td>
                        <td><?php echo adminControlH($batch["uploaded_by_email"] ?: "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2>Error Rows</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>File</th>
                <th>Type</th>
                <th>Row No.</th>
                <th>Status</th>
                <th>Error</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($errorRows) === 0): ?>
                <tr><td colspan="6" class="empty">No import error rows found.</td></tr>
            <?php else: ?>
                <?php foreach ($errorRows as $row): ?>
                    <tr>
                        <td><?php echo adminControlH(adminControlFormatDate($row["created_at"])); ?></td>
                        <td><?php echo adminControlH($row["original_file_name"] ?: "-"); ?></td>
                        <td><?php echo adminControlH($row["import_type"] ?: "-"); ?></td>
                        <td><?php echo intval($row["row_no"]); ?></td>
                        <td><span class="pill danger"><?php echo adminControlH($row["validation_status"]); ?></span></td>
                        <td><?php echo adminControlH($row["validation_errors"] ?: "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php adminControlRenderFooter(); ?>
