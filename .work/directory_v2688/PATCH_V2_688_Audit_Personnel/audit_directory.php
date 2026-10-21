<?php
/* V2.686: Audit Directory - Audit Team Coordinator (role TC, department AUDIT) only.
 * Directory table with search/status filter (RESIGN hidden until chosen), Add New / Edit / Mark RESIGN-ACTIVE,
 * and the AUDIT DIRECTORY sheet import with preview -> Confirm (merge by Employee Code).
 * Guard: effective session role (works for "System Admin acting as" the TC); everyone else gets 403 on GET and POST. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
require_once __DIR__ . '/helpers/audit_directory.php';

ordesk_require_audit_personnel();
require_csrf_for_post();

try {
    adir_ensure_schema($conn);
} catch (Throwable $e) {
    error_log('ORDESK Audit Directory: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to open the Audit Directory.');
}

$view = (string) ($_GET['view'] ?? 'dashboard');
if (!in_array($view, ['dashboard', 'list', 'form', 'import', 'export'], true)) $view = 'dashboard';

function adir_flash($type, $message) { $_SESSION['adir_flash_' . $type] = (string) $message; }
function adir_take_flash($type) { $k = 'adir_flash_' . $type; $m = (string) ($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function adir_redirect(array $params = []) { header('Location: audit_directory.php' . ($params ? '?' . http_build_query($params) : '')); exit; }
function adir_preview_session()
{
    $p = $_SESSION['adir_preview'] ?? null;
    if (!is_array($p)) return null;
    if (intval($p['user_id'] ?? 0) !== intval($_SESSION['user_id'] ?? 0) || (time() - intval($p['created'] ?? 0)) > ADIR_PREVIEW_TTL) {
        unset($_SESSION['adir_preview']);
        return null;
    }
    return $p;
}

/* ---------------------------------------------------------------- POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $back = ['view' => 'list'];
    try {
        if ($action === 'preview_import') {
            $back = ['view' => 'import'];
            [$fileName, $parsed] = adir_read_upload('import_file');
            [, $summary] = adir_classify($conn, $parsed['rows']);
            $_SESSION['adir_preview'] = [
                'token' => bin2hex(random_bytes(16)),
                'user_id' => intval($_SESSION['user_id'] ?? 0),
                'created' => time(),
                'file' => $fileName,
                'rows' => $parsed['rows'],
                'warnings' => $parsed['warnings'],
            ];
            adir_log($conn, 'IMPORT_PREVIEW', 'AUDIT DIRECTORY', 'Read ' . $fileName . ': ' . $summary['total'] . ' rows, ' . $summary['new'] . ' new, ' . $summary['update'] . ' update, ' . $summary['same'] . ' same, ' . $summary['error'] . ' error.');
            adir_flash('success', 'File read. Check the preview, then press Confirm Import.');
            adir_redirect(['view' => 'import']);
        } elseif ($action === 'confirm_import') {
            $back = ['view' => 'import'];
            $preview = adir_preview_session();
            if (!$preview || !hash_equals((string) $preview['token'], (string) ($_POST['token'] ?? ''))) throw new RuntimeException('The preview expired. Read the file again.');
            $summary = adir_commit_rows($conn, $preview['rows']);
            unset($_SESSION['adir_preview']);
            adir_log($conn, 'IMPORT', 'AUDIT DIRECTORY', 'Imported ' . $preview['file'] . ': ' . $summary['new'] . ' added, ' . $summary['update'] . ' updated, ' . $summary['same'] . ' unchanged, ' . $summary['error'] . ' skipped (errors).');
            adir_flash('success', 'Import saved: ' . $summary['new'] . ' added, ' . $summary['update'] . ' updated, ' . $summary['same'] . ' unchanged' . ($summary['error'] ? ', ' . $summary['error'] . ' skipped because of errors' : '') . '.');
            adir_redirect(['view' => 'list']);
        } elseif ($action === 'discard_import') {
            unset($_SESSION['adir_preview']);
            adir_flash('success', 'Preview discarded. Nothing was saved.');
            adir_redirect(['view' => 'import']);
        } elseif ($action === 'save_entry') {
            $id = intval($_POST['id'] ?? 0);
            $back = $id > 0 ? ['view' => 'form', 'id' => $id] : ['view' => 'form'];
            [$savedId, $code, $changed, $notes] = adir_save_manual($conn, $_POST, $id);
            if ($id > 0) {
                $labels = array_map(function ($f) { return adir_fields()[$f] ?? ($f === 'status_remarks' ? 'Remarks' : ($f === 'mobile_original' ? 'Mobile (original)' : $f)); }, $changed);
                adir_log($conn, 'EDIT', $code, $changed ? 'Edited ' . $code . ': ' . implode(', ', $labels) . '.' : 'Opened Edit for ' . $code . ' and saved with no change.');
                adir_flash('success', $changed ? 'Saved changes for ' . $code . '.' : 'No changes to save for ' . $code . '.');
            } else {
                adir_log($conn, 'ADD', $code, 'Added ' . $code . ' to the Audit Directory.');
                adir_flash('success', 'Added ' . $code . '.' . ($notes ? ' Note: ' . implode('; ', $notes) . '.' : ''));
            }
            adir_redirect(['view' => 'list', 'q' => $code, 'status' => 'ALL']);
        } elseif ($action === 'set_status') {
            $status = strtoupper(trim((string) ($_POST['status'] ?? '')));
            $back = ['view' => 'list', 'status' => (string) ($_POST['return_status'] ?? 'ACTIVE'), 'q' => (string) ($_POST['return_q'] ?? '')];
            [$row, $didChange] = adir_set_status($conn, intval($_POST['id'] ?? 0), $status);
            if ($didChange) adir_log($conn, 'STATUS_CHANGE', $row['employee_code'], $row['employee_code'] . ' marked ' . $status . ' (was ' . $row['status'] . ').');
            adir_flash('success', $row['employee_code'] . ' is now ' . $status . '.');
            adir_redirect($back);
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('ORDESK Audit Directory: ' . $e->getMessage());
        adir_flash('error', $e->getMessage());
        adir_redirect($back);
    }
}

// V2.688: full Directory export, no account creation and no list-limit truncation.
if($view==='export') {
    adir_log($conn,'EXPORT','AUDIT DIRECTORY','Exported Directory CSV.');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="Audit_Directory.csv"');header('Cache-Control: no-store');
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values(adir_fields()));
    $result=mysqli_query($conn,'SELECT * FROM audit_directory ORDER BY employee_code');
    while($record=mysqli_fetch_assoc($result)) {
        $values=[];foreach(adir_fields() as $field=>$label){$v=(string)($record[$field]??'');if($field==='job_assignment')$v=aper_jobs()[$v]['label']??$v;if(preg_match('/^[=+@-]/',$v))$v="'".$v;$values[]=$v;}fputcsv($out,$values);
    }fclose($out);exit;
}
/* ---------------------------------------------------------------- page data */
$success = adir_take_flash('success');
$error = adir_take_flash('error');
$statusFilter = strtoupper((string) ($_GET['status'] ?? 'ACTIVE'));
if (!in_array($statusFilter, ['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER', 'ALL'], true)) $statusFilter = 'ACTIVE';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$counts = adir_counts($conn);
$editRow = null;
if ($view === 'form' && intval($_GET['id'] ?? 0) > 0) {
    $editRow = adir_get($conn, intval($_GET['id']));
    if (!$editRow) { adir_flash('error', 'Directory row not found.'); adir_redirect(['view' => 'list']); }
}
$rows = $view === 'list' ? adir_list($conn, $q, $statusFilter) : [];
$preview = $view === 'import' ? adir_preview_session() : null;
$previewRows = [];
$previewSummary = null;
if ($preview) [$previewRows, $previewSummary] = adir_classify($conn, $preview['rows']);

adir_log($conn, 'VIEW', 'AUDIT DIRECTORY', 'Opened ' . ($view === 'form' ? ($editRow ? 'Edit ' . $editRow['employee_code'] : 'Add New') : ($view === 'import' ? 'Import Excel' . ($preview ? ' (preview)' : '') : 'Directory (status ' . $statusFilter . ($q !== '' ? ', search' : '') . ', ' . count($rows) . ' rows)')) . '.');

$fieldValue = function ($field) use ($editRow) {
    if (!$editRow) return '';
    return (string) ($editRow[$field] ?? '');
};
$actionTone = ['NEW' => 'green', 'UPDATE' => 'blue', 'SAME' => 'gray', 'ERROR' => 'red'];
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Directory | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<!-- patch-v2.688 -->
<meta name="ordesk-build" content="audit_directory V2.688">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/dorm.css?v=2.626">
<link rel="stylesheet" href="assets/audit_personnel.css?v=2.688">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.687">
</head><body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
<?php if ($success !== ''): ?><div class="alert success"><?php echo adir_h($success); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error"><?php echo adir_h($error); ?></div><?php endif; ?>

<div class="hero"><div><h1>Audit Directory</h1><p>Audit team contact and employment details. Managed by authorized Audit TC / Audit Manager.</p>
    <div class="tabs">
        <a class="tab <?php echo $view === 'dashboard' ? 'active' : ''; ?>" href="audit_directory.php">Dashboard</a>
        <a class="tab <?php echo $view === 'list' ? 'active' : ''; ?>" href="audit_directory.php?view=list">Directory</a>
        <a class="tab <?php echo ($view === 'form' && !$editRow) ? 'active' : ''; ?>" href="audit_directory.php?view=form">Add New</a>
        <a class="tab <?php echo $view === 'import' ? 'active' : ''; ?>" href="audit_directory.php?view=import">Import Excel</a>
        <a class="tab" href="audit_team.php">My Audit Team</a>
    </div></div><span class="pill blue">AUDIT PERSONNEL</span></div>

<?php if ($view === 'dashboard'): include __DIR__.'/helpers/audit_directory_dashboard.php'; ?>
<?php elseif ($view === 'list'): ?>
<div class="panel">
    <div class="section-title"><div><h2>Directory</h2><div class="meta"><?php echo number_format($counts['ACTIVE'] ?? 0); ?> active · <?php echo number_format($counts['RESIGN'] ?? 0); ?> RESIGN. AWOL at TRANSFER ay may sariling status filter. Personal details are shown on this page only.</div></div></div>
    <a class="btn btn-light" href="audit_directory.php?view=export">Export Directory CSV</a><form method="get" class="records-filter"><input type="hidden" name="view" value="list">
        <div class="form-group"><label>Search</label><input name="q" value="<?php echo adir_h($q); ?>" placeholder="Code, name, mobile, email, address" maxlength="80"></div>
        <div class="form-group"><label>Status</label><select name="status"><?php foreach (['ACTIVE' => 'ACTIVE', 'RESIGN' => 'RESIGN', 'AWOL' => 'AWOL', 'TRANSFER' => 'TRANSFER', 'ALL' => 'All'] as $v => $label): ?><option value="<?php echo $v; ?>"<?php echo $statusFilter === $v ? ' selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <?php if (!$rows): ?><div class="empty"><?php echo array_sum($counts) === 0 ? 'No directory rows yet. Use Import Excel or Add New.' : 'No rows match this search.'; ?></div><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Employee Code</th><th>Name</th><th>Position / Job Assignment</th><th>Mobile</th><th>Email</th><th>Address</th><th>Date Hired</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $isResign = $r['status'] !== 'ACTIVE'; ?>
        <tr>
            <td><strong><?php echo adir_h($r['employee_code']); ?></strong></td>
            <td><strong><?php echo adir_h($r['full_name']); ?></strong><?php if ($r['birth_date']): ?><div class="sub">Birth date <?php echo adir_h(adir_date_text($r['birth_date'])); ?></div><?php endif; ?></td>
            <td><?php echo adir_h($r['position'] ?: 'Not assigned'); ?><div class="sub"><?php echo adir_h(aper_jobs()[$r['job_assignment']]['label'] ?? 'Not assigned'); ?></div></td>
            <td><?php echo $r['mobile_number'] !== '' ? str_replace(' - ', '<br>', adir_h($r['mobile_number'])) : '—'; ?></td>
            <td><?php if ($r['personal_email'] !== ''): ?><div><?php echo adir_h($r['personal_email']); ?></div><?php endif; ?><?php if ($r['company_email'] !== ''): ?><div class="sub"><?php echo nl2br(adir_h($r['company_email'])); ?></div><?php endif; ?><?php echo ($r['personal_email'] === '' && $r['company_email'] === '') ? '—' : ''; ?></td>
            <td><?php echo adir_h($r['present_address'] ?: '—'); ?><?php if ($r['permanent_address'] !== '' && $r['permanent_address'] !== $r['present_address']): ?><div class="sub">Permanent: <?php echo adir_h($r['permanent_address']); ?></div><?php endif; ?></td>
            <td><?php echo adir_h(adir_date_text($r['date_hired']) ?: '—'); ?></td>
            <td><span class="pill <?php echo $isResign ? 'gray' : 'green'; ?>"><?php echo adir_h($r['status']); ?></span><div class="personnel-remarks sub"><?php echo adir_h($r['status_remarks']); ?></div><?php if ($r['resignation_date']): ?><div class="sub"><?php echo adir_h(adir_date_text($r['resignation_date'])); ?></div><?php endif; ?></td>
            <td style="white-space:nowrap">
                <a class="btn btn-light btn-sm" href="audit_directory.php?view=form&amp;id=<?php echo intval($r['id']); ?>">Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Mark <?php echo adir_h($r['employee_code']); ?> as <?php echo $isResign ? 'ACTIVE' : 'RESIGN'; ?>?');"><?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?php echo intval($r['id']); ?>">
                    <input type="hidden" name="status" value="<?php echo $isResign ? 'ACTIVE' : 'RESIGN'; ?>">
                    <input type="hidden" name="return_status" value="<?php echo adir_h($statusFilter); ?>"><input type="hidden" name="return_q" value="<?php echo adir_h($q); ?>">
                    <button class="btn <?php echo $isResign ? 'btn-success' : 'btn-danger'; ?> btn-sm" type="submit">Mark <?php echo $isResign ? 'ACTIVE' : 'RESIGN'; ?></button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if (count($rows) >= 1000): ?><div class="meta">Showing the first 1,000 rows. Use Search to narrow the list.</div><?php endif; ?>
    <?php endif; ?>
</div>

<?php elseif ($view === 'form'): ?>
<div class="panel">
    <div class="section-title"><div><h2><?php echo $editRow ? 'Edit ' . adir_h($editRow['employee_code']) : 'Add New'; ?></h2><div class="meta">Same columns as the AUDIT DIRECTORY sheet. Mobile numbers: separate two numbers with " - "; a missing leading 0 is added. Company email: one address per line.<?php echo $editRow ? ' Employee Code is the key and cannot be changed.' : ''; ?></div></div></div>
    <form method="post" data-busy-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_entry"><input type="hidden" name="id" value="<?php echo $editRow ? intval($editRow['id']) : 0; ?>">
        <div class="dashboard-filter-grid">
            <div class="form-group"><label>Employee Code *</label><input name="employee_code" value="<?php echo adir_h($fieldValue('employee_code')); ?>" maxlength="40" required<?php echo $editRow ? ' readonly' : ''; ?>></div>
            <div class="form-group"><label>Name *</label><input name="full_name" value="<?php echo adir_h($fieldValue('full_name')); ?>" maxlength="160" required></div>
            <div class="form-group"><label>Birth Date</label><input type="date" name="birth_date" value="<?php echo adir_h($fieldValue('birth_date')); ?>"></div>
            <div class="form-group"><label>Mobile Number</label><input name="mobile_number" value="<?php echo adir_h($fieldValue('mobile_number')); ?>" maxlength="120" placeholder="09xxxxxxxxx - 09xxxxxxxxx"></div>
            <div class="form-group"><label>Date Hired</label><input type="date" name="date_hired" value="<?php echo adir_h($fieldValue('date_hired')); ?>"></div>
            <div class="form-group"><label>Personal Email</label><input name="personal_email" value="<?php echo adir_h($fieldValue('personal_email')); ?>" maxlength="190"></div>
            <div class="form-group"><label>Position</label><select name="position"><option value="">Not assigned</option><?php foreach(aper_positions() as $p):?><option value="<?=adir_h($p)?>" <?=$fieldValue('position')===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
            <div class="form-group"><label>Job Assignment</label><select name="job_assignment"><option value="">Not assigned</option><?php foreach(aper_jobs() as $k=>$j):?><option value="<?=adir_h($k)?>" <?=$fieldValue('job_assignment')===$k?'selected':''?>><?=adir_h($j['position'].' · '.$j['label'])?></option><?php endforeach;?></select></div>
            <div class="form-group"><label>Status *</label><select name="status" required><?php foreach (['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER'] as $s): ?><option<?php echo ($fieldValue('status') ?: 'ACTIVE') === $s ? ' selected' : ''; ?>><?php echo $s; ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Resignation Date</label><input type="date" name="resignation_date" value="<?php echo adir_h($fieldValue('resignation_date')); ?>"></div>
            <div class="form-group"><label>Remarks</label><input name="status_remarks" value="<?php echo adir_h($fieldValue('status_remarks')); ?>" maxlength="1000" placeholder="Remarks for any employment status"></div>
            <div class="form-group"><label>Company Email</label><textarea name="company_email" rows="3" maxlength="1000"><?php echo adir_h($fieldValue('company_email')); ?></textarea></div>
            <div class="form-group"><label>Present Address</label><textarea name="present_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('present_address')); ?></textarea></div>
            <div class="form-group"><label>Permanent Address</label><textarea name="permanent_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('permanent_address')); ?></textarea></div>
        </div>
        <?php if ($editRow && $editRow['mobile_original'] !== '' && $editRow['mobile_original'] !== $editRow['mobile_number']): ?><div class="meta">Mobile as first entered: <?php echo adir_h($editRow['mobile_original']); ?></div><?php endif; ?>
        <div class="actions"><button class="btn btn-primary" type="submit"><?php echo $editRow ? 'Save Changes' : 'Add to Directory'; ?></button><a class="btn btn-light" href="audit_directory.php?view=list">Cancel</a></div>
    </form>
</div>

<?php else: /* import */ ?>
<div class="panel">
    <div class="section-title"><div><h2>Import Excel</h2><div class="meta">Reads only the "AUDIT DIRECTORY" sheet (header in row 1; empty rows are skipped). You see a preview first; nothing is saved until you press Confirm. Rows are matched by Employee Code: new codes are added, existing ones are updated, and staff not in the file are kept. Empty cells keep the saved value. .xlsx only, up to 5MB; the file itself is not stored.</div></div></div>
    <form method="post" enctype="multipart/form-data" class="upload" data-busy-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="preview_import">
        <div class="form-group"><label>Audit Directory workbook (.xlsx)</label><input type="file" name="import_file" accept=".xlsx" required></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Read file (Preview)</button></div>
    </form>
</div>

<?php if ($preview && $previewSummary !== null): $saveCount = $previewSummary['new'] + $previewSummary['update']; ?>
<div class="panel">
    <div class="section-title"><div><h2>Preview · <?php echo adir_h($preview['file']); ?></h2><div class="meta">Rows with errors are skipped on Confirm. The preview expires after 30 minutes.</div></div></div>
    <div class="recon">
        <div><label>Rows in file</label><strong><?php echo number_format($previewSummary['total']); ?></strong></div>
        <div><label>New</label><strong><?php echo number_format($previewSummary['new']); ?></strong></div>
        <div><label>To update</label><strong><?php echo number_format($previewSummary['update']); ?></strong></div>
        <div><label>No change</label><strong><?php echo number_format($previewSummary['same']); ?></strong></div>
        <div><label>Errors (skipped)</label><strong><?php echo number_format($previewSummary['error']); ?></strong></div>
    </div>
    <?php foreach ((array) $preview['warnings'] as $warning): ?><div class="alert warn"><?php echo adir_h($warning); ?></div><?php endforeach; ?>
    <div class="table-wrap"><table><thead><tr><th class="num">Row</th><th>Result</th><th>Employee Code</th><th>Name</th><th>Position / Job Assignment</th><th>Mobile</th><th>Company Email</th><th>Status</th><th>Details</th></tr></thead><tbody>
    <?php foreach ($previewRows as $r): $d = $r['data']; $r['notes'][]='Position: '.($d['position']?:'keep existing / not assigned').'; Job Assignment: '.(aper_jobs()[$d['job_assignment']]['label']??'keep existing / not assigned').'; Remarks: '.($d['status_remarks']?:'keep existing'); ?>
        <tr>
            <td class="num"><?php echo intval($r['row']); ?></td>
            <td><span class="pill <?php echo $actionTone[$r['action']] ?? 'gray'; ?>"><?php echo adir_h($r['action']); ?></span></td>
            <td><strong><?php echo adir_h($d['employee_code'] ?: '—'); ?></strong></td>
            <td><?php echo adir_h($d['full_name'] ?: '—'); ?></td>
            <td><?php echo $d['mobile_number'] !== '' ? str_replace(' - ', '<br>', adir_h($d['mobile_number'])) : '—'; ?><?php if ($d['mobile_original'] !== '' && $d['mobile_original'] !== $d['mobile_number']): ?><div class="sub">File: <?php echo adir_h($d['mobile_original']); ?></div><?php endif; ?></td>
            <td><?php echo $d['company_email'] !== '' ? nl2br(adir_h($d['company_email'])) : '—'; ?></td>
            <td><?php echo adir_h($d['status_remarks'] !== '' ? $d['status_remarks'] : ($d['status'] ?: '—')); ?></td>
            <td>
                <?php if ($r['errors']): ?><div><strong>Error:</strong> <?php echo adir_h(implode('; ', $r['errors'])); ?></div><?php endif; ?>
                <?php if ($r['action'] === 'UPDATE'): ?><div class="sub">Changes: <?php echo adir_h(implode(', ', array_map(function ($f) { return adir_fields()[$f] ?? ($f === 'status_remarks' ? 'Remarks' : $f); }, $r['changed']))); ?></div><?php endif; ?>
                <?php if ($r['notes']): ?><div class="sub"><?php echo adir_h(implode('; ', $r['notes'])); ?></div><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <div class="actions">
        <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="confirm_import"><input type="hidden" name="token" value="<?php echo adir_h($preview['token']); ?>"><button class="btn btn-success" type="submit"<?php echo $saveCount === 0 ? ' disabled' : ''; ?>>Confirm Import (<?php echo number_format($saveCount); ?> to save)</button></form>
        <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="discard_import"><button class="btn btn-light" type="submit">Discard</button></form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
</div>
<script type="application/json" id="personnelJobs"><?=json_encode(aper_jobs(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
<script src="assets/dorm.js?v=2.623" defer></script>
<script src="assets/dashboard_prefs.js?v=2.675" defer></script>
<script src="assets/audit_personnel.js?v=2.688" defer></script>
<?php if($view==='dashboard'):?><script src="assets/dashboard_report_export.js?v=2.687" defer></script><?php endif;?>
</body></html>
