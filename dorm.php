<?php
/* V2.620: Dorm (Admin Office). Brindisi first: Excel import with preview / commit / undo, Records, and a
 * Dashboard on the shared ORDESK chart engine. Other dorms are listed as "coming soon". */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/dorm.php';
require_once __DIR__ . '/helpers/dorm_overview.php';
require_once __DIR__ . '/helpers/dashboard_report_export.php';

ordesk_require_module_access('DORM', 'Only Admin Office and System Admin accounts can open Dorm.');
ordesk_require_module_manage_on_post('DORM');
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['email'] ?? 'User'));
$canManage = function_exists('ordesk_can_manage_module') ? ordesk_can_manage_module('DORM') : true;

try {
    if (!dorm_schema_ready($conn)) dorm_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize Dorm.' : dorm_h($e->getMessage()));
}

$catalog = dorm_catalog();
$dorm = strtoupper(trim((string) ($_GET['dorm'] ?? $_POST['dorm'] ?? 'BRINDISI')));
if (!isset($catalog[$dorm]) || empty($catalog[$dorm]['active'])) $dorm = 'BRINDISI';
$dormName = $catalog[$dorm]['name'];

$view = (string) ($_GET['view'] ?? 'list');
if (!in_array($view, ['list', 'dashboard', 'records', 'import'], true)) $view = 'list';

function dorm_flash($type, $message) { $_SESSION['dorm_flash_' . $type] = (string) $message; }
function dorm_take_flash($type) { $k = 'dorm_flash_' . $type; $m = (string) ($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function dorm_redirect(array $params = []) { header('Location: dorm.php' . ($params ? '?' . http_build_query($params) : '')); exit; }

/* ---------------------------------------------------------------- POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'upload_import') {
            $year = (int) ($_POST['report_year'] ?? 0);
            if ($year < 2000 || $year > 2100) throw new Exception('Enter a valid report year.');
            [$original, $stored, $local] = dorm_save_import_upload('import_file');
            $batchId = dorm_create_batch($conn, $dorm, $year, $original, $stored, $local, $userId, $userName);
            dorm_flash('success', 'File read. Review the preview, then press Commit Import.');
            dorm_redirect(['view' => 'import', 'dorm' => $dorm, 'batch' => $batchId]);
        } elseif ($action === 'commit_import') {
            $batchId = (int) ($_POST['batch_id'] ?? 0);
            dorm_commit_batch($conn, $batchId, $userId, $userName);
            dorm_flash('success', 'Import committed. The dashboard now shows the new data.');
            dorm_redirect(['view' => 'dashboard', 'dorm' => $dorm]);
        } elseif ($action === 'discard_import') {
            dorm_discard_batch($conn, (int) ($_POST['batch_id'] ?? 0));
            dorm_flash('success', 'Preview discarded.');
            dorm_redirect(['view' => 'import', 'dorm' => $dorm]);
        } elseif ($action === 'delete_year') {
            $delYear = (int) ($_POST['delete_year'] ?? 0);
            if ((string) ($_POST['confirm_year'] ?? '') !== (string) $delYear) throw new Exception('Type the year to confirm the delete.');
            dorm_delete_year($conn, $dorm, $delYear, $userId, $userName);
            dorm_flash('success', $delYear . ' data deleted. You can bring it back with Undo in the import history, or import a new file.');
            dorm_redirect(['view' => 'import', 'dorm' => $dorm]);
        } elseif ($action === 'undo_import') {
            dorm_undo_batch($conn, (int) ($_POST['batch_id'] ?? 0), $userId, $userName);
            dorm_flash('success', 'Import undone. The data is back to how it was before that import.');
            dorm_redirect(['view' => 'import', 'dorm' => $dorm]);
        }
    } catch (Throwable $e) {
        error_log('ORDESK Dorm: ' . $e->getMessage());
        dorm_flash('error', $e->getMessage());
        dorm_redirect(['view' => $view === 'list' ? 'import' : $view, 'dorm' => $dorm]);
    }
}

$success = dorm_take_flash('success');
$error = dorm_take_flash('error');

function dorm_money_text($value) { return $value === null ? '—' : '₱' . number_format((float) $value, 2); }
function dorm_pct_text($value) { return $value === null ? '—' : number_format((float) $value, 1) . '%'; }

function dorm_multiselect($name, $label, array $options, array $selected, $allLabel, $plural)
{
    $sel = array_fill_keys(array_map('strval', $selected), true);
    echo '<div class="form-group ms-field" data-all-label="' . dorm_h($allLabel) . '" data-plural="' . dorm_h($plural) . '"><label>' . dorm_h($label) . '</label><div class="ms-wrap"><button type="button" class="ms-trigger"><span class="ms-summary">' . dorm_h($allLabel) . '</span><span>⌄</span></button><div class="ms-menu">';
    echo '<label class="ms-option ms-select-all"><input type="checkbox" data-select-all><span>Select All</span></label><div class="ms-options">';
    foreach ($options as $value => $text) {
        $key = (string) $value;
        echo '<label class="ms-option ms-value"><input type="checkbox" name="' . dorm_h($name) . '[]" value="' . dorm_h($key) . '"' . (isset($sel[$key]) ? ' checked' : '') . '><span>' . dorm_h($text) . '</span></label>';
    }
    echo '</div></div></div></div>';
}

function dorm_kpi($label, $value, $note, $tone, $icon)
{
    $icons = [
        'bed' => '<path d="M3 18V7M3 14h18v4M21 14v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11" r="1.5"/>',
        'people' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 11a3 3 0 1 0 0-6M18 14c2 .6 3 2.6 3 6"/>',
        'door' => '<path d="M6 21V4h12v17M4 21h16"/><circle cx="14.5" cy="12.5" r=".8"/>',
        'pie' => '<path d="M12 3v9h9A9 9 0 1 1 12 3z"/><path d="M15 3.5A8.5 8.5 0 0 1 20.5 9H15z"/>',
        'coins' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/>',
        'rate' => '<path d="M5 20 19 4M7 8h.01M17 16h.01"/>',
    ];
    echo '<article class="adjustment-kpi ordesk-kpi-card ' . dorm_h($tone) . '"><span class="kpi-icon"><svg viewBox="0 0 24 24">' . ($icons[$icon] ?? $icons['bed']) . '</svg></span><div><span>' . dorm_h($label) . '</span><strong>' . dorm_h($value) . '</strong><small>' . dorm_h($note) . '</small></div></article>';
}

/* ---------------------------------------------------------------- Page data */
$filters = null;
$batch = null;
$batchSummary = null;
$batches = [];
$records = [];
$recordFilters = ['q' => '', 'floor' => '', 'room' => '', 'status' => '', 'year' => 0];
$years = dorm_years($conn, $dorm);

if ($view === 'dashboard') {
    $filters = dorm_filter_state($conn, $dorm, $_GET);
}
if ($view === 'import') {
    $batchId = (int) ($_GET['batch'] ?? 0);
    if ($batchId > 0) {
        $batch = dorm_get_batch($conn, $batchId);
        if ($batch && $batch['dorm_code'] !== $dorm) $batch = null;
        if ($batch) $batchSummary = json_decode((string) $batch['summary_json'], true) ?: [];
    }
    $yearCounts = dorm_year_counts($conn, $dorm);
    $batches = dorm_rows($conn, 'SELECT id, report_year, original_name, status, summary_json, created_by_name, created_at, committed_at FROM dorm_import_batches WHERE dorm_code=' . dorm_q($conn, $dorm) . ' ORDER BY id DESC LIMIT 15');
    $latestCommitted = [];
    foreach ($batches as $b) { if ($b['status'] === 'COMMITTED' && !isset($latestCommitted[$b['report_year']])) $latestCommitted[$b['report_year']] = (int) $b['id']; }
}
if ($view === 'records') {
    $recordFilters['year'] = (int) ($_GET['year'] ?? 0);
    if (!in_array($recordFilters['year'], $years, true)) $recordFilters['year'] = $years[0] ?? (int) date('Y');
    $recordFilters['q'] = trim((string) ($_GET['q'] ?? ''));
    $recordFilters['floor'] = strtoupper(trim((string) ($_GET['floor'] ?? '')));
    $recordFilters['room'] = strtoupper(trim((string) ($_GET['room'] ?? '')));
    $recordFilters['status'] = strtoupper(trim((string) ($_GET['status'] ?? '')));
    $where = 'dorm_code=' . dorm_q($conn, $dorm) . ' AND report_year=' . (int) $recordFilters['year'];
    if ($recordFilters['floor'] !== '') $where .= ' AND floor_label=' . dorm_q($conn, $recordFilters['floor']);
    if ($recordFilters['room'] !== '') $where .= ' AND room_label=' . dorm_q($conn, $recordFilters['room']);
    if (in_array($recordFilters['status'], ['OCCUPIED', 'VACANT'], true)) $where .= ' AND status=' . dorm_q($conn, $recordFilters['status']);
    if ($recordFilters['q'] !== '') {
        $like = dorm_q($conn, '%' . $recordFilters['q'] . '%');
        $where .= " AND (renter_name LIKE {$like} OR email LIKE {$like} OR contact_no LIKE {$like} OR permanent_address LIKE {$like} OR work_address LIKE {$like})";
    }
    $records = dorm_rows($conn, "SELECT * FROM dorm_beds WHERE {$where} ORDER BY FIELD(floor_label,'2ND','3RD','4TH'), floor_label, room_label, bed_seq LIMIT 400");
    $recordOptions = $years ? dorm_filter_options($conn, $dorm, $recordFilters['year']) : ['floors' => [], 'rooms' => []];
}

?>
<!doctype html><!-- patch-v2.687 --><html><head><!-- patch-v2.689 --><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Dorm | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.687">
<link rel="stylesheet" href="assets/dorm.css?v=2.626">
<link rel="stylesheet" href="assets/dashboard_sort.css?v=2.519">
<script src="assets/dashboard_sort.js?v=2.525" defer></script>
<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.588">
<link rel="stylesheet" href="assets/adjustment_overview.css?v=2.687">
<link rel="stylesheet" href="assets/dashboard_year_switch.css?v=2.636"><link rel="stylesheet" href="assets/dashboard_options_compact.css?v=2.642">
</head><body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
<?php if ($success !== ''): ?><div class="alert success"><?php echo dorm_h($success); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error"><?php echo dorm_h($error); ?></div><?php endif; ?>

<?php if ($view === 'list'): ?>
<div class="hero"><div><h1>Dorm</h1><p>Admin Office dorm monitoring. Pick a dorm to open its dashboard, records and Excel import.</p></div><span class="pill blue">ADMIN OFFICE</span></div>
<div class="panel">
    <div class="section-title"><div><h2>Dorms</h2><div class="meta">Brindisi is live. More dorms will appear here.</div></div></div>
    <div class="dorm-grid">
        <?php foreach ($catalog as $code => $meta): ?>
            <a class="dorm-card live" href="dorm.php?view=dashboard&dorm=<?php echo dorm_h($code); ?>">
                <h3><?php echo dorm_h($meta['name']); ?></h3>
                <p><?php echo $years ? 'Data for ' . dorm_h(implode(', ', $years)) : 'No data yet - import the Excel to start'; ?></p>
                <p style="margin-top:10px"><span class="pill green">OPEN</span></p>
            </a>
        <?php endforeach; ?>
        <div class="dorm-card soon"><h3>More dorms</h3><p>Other dorms will be added here.</p><p style="margin-top:10px"><span class="pill gray">COMING SOON</span></p></div>
    </div>
</div>

<?php else: ?>
<?php if ($view !== 'dashboard'): ?>
<div class="hero"><div><h1><?php echo dorm_h($dormName); ?> Dorm</h1><p>Renters, rooms, beds and monthly collections.</p>
    <div class="tabs">
        <a class="tab <?php echo $view === 'dashboard' ? 'active' : ''; ?>" href="dorm.php?view=dashboard&dorm=<?php echo dorm_h($dorm); ?>">Dashboard</a>
        <a class="tab <?php echo $view === 'records' ? 'active' : ''; ?>" href="dorm.php?view=records&dorm=<?php echo dorm_h($dorm); ?>">Records</a>
        <a class="tab <?php echo $view === 'import' ? 'active' : ''; ?>" href="dorm.php?view=import&dorm=<?php echo dorm_h($dorm); ?>">Import Excel</a>
        <a class="tab" href="dorm.php">All Dorms</a>
    </div></div><span class="pill blue">ADMIN OFFICE</span></div>
<?php endif; ?>

<?php if ($view === 'import'): ?>
    <?php if ($canManage): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Import Excel</h2><div class="meta">Reads the RENTER LIST and PAYMENT REPORT sheets (hidden sheets included). Pivot and report sheets are ignored; the dashboard recomputes them. Importing the same year again updates it.</div></div></div>
        <form method="post" enctype="multipart/form-data" class="upload import-form" data-busy-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="upload_import"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>">
            <div class="form-group"><label>Report year</label><input type="number" name="report_year" min="2000" max="2100" value="<?php echo intval($years[0] ?? date('Y')); ?>" required></div>
            <div class="form-group"><label><?php echo dorm_h($dormName); ?> directory (.xlsx)</label><input type="file" name="import_file" accept=".xlsx" required></div>
            <button class="btn btn-primary" type="submit">Read file</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($batch && $batchSummary !== null): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Preview · <?php echo dorm_h($batch['original_name']); ?> · <?php echo intval($batch['report_year']); ?></h2><div class="meta">Status: <?php echo dorm_h($batch['status']); ?> · Committing replaces the <?php echo intval($batch['report_year']); ?> data: beds and months that are not in this file are removed. Undo brings them back.</div></div></div>
        <div class="recon">
            <div><label>Beds in file</label><strong><?php echo number_format($batchSummary['beds'] ?? 0); ?></strong></div>
            <div><label>Occupied / Vacant</label><strong><?php echo number_format($batchSummary['occupied'] ?? 0); ?> / <?php echo number_format($batchSummary['vacant'] ?? 0); ?></strong></div>
            <div><label>Beds new / update / same</label><strong><?php echo intval($batchSummary['beds_new'] ?? 0); ?> / <?php echo intval($batchSummary['beds_update'] ?? 0); ?> / <?php echo intval($batchSummary['beds_same'] ?? 0); ?></strong></div>
            <div><label>Collection months</label><strong><?php echo intval($batchSummary['collections'] ?? 0); ?></strong></div>
            <div><label>Collected total</label><strong><?php echo dorm_h(dorm_money_text($batchSummary['collected_total'] ?? 0)); ?></strong></div>
            <div><label>Collections new / update / same</label><strong><?php echo intval($batchSummary['collections_new'] ?? 0); ?> / <?php echo intval($batchSummary['collections_update'] ?? 0); ?> / <?php echo intval($batchSummary['collections_same'] ?? 0); ?></strong></div>
            <div><label>Beds to remove (not in file)</label><strong><?php echo intval($batchSummary['beds_remove'] ?? 0); ?></strong></div>
            <div><label>Collection months to remove</label><strong><?php echo intval($batchSummary['collections_remove'] ?? 0); ?></strong></div>
            <div><label>Per-renter payments</label><strong><?php echo intval($batchSummary['payments'] ?? 0); ?></strong></div>
        </div>
        <?php foreach ((array) ($batchSummary['warnings'] ?? []) as $warning): ?><div class="alert warn"><?php echo dorm_h($warning); ?></div><?php endforeach; ?>
        <?php if ($batch['status'] === 'PREVIEW' && $canManage): ?>
        <div class="actions">
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="commit_import"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>"><input type="hidden" name="batch_id" value="<?php echo intval($batch['id']); ?>"><button class="btn btn-success" type="submit">Commit Import</button></form>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="discard_import"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>"><input type="hidden" name="batch_id" value="<?php echo intval($batch['id']); ?>"><button class="btn btn-light" type="submit">Discard</button></form>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canManage && $yearCounts): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Delete imported data</h2><div class="meta">Removes every bed, payment and collection month of one year so you can start clean. It is saved first, so Undo in the import history restores it.</div></div></div>
        <div class="table-wrap"><table><thead><tr><th>Year</th><th class="num">Beds</th><th class="num">Occupied</th><th class="num">Collection months</th><th></th></tr></thead><tbody>
        <?php foreach ($yearCounts as $yr => $cnt): ?>
            <tr><td><strong><?php echo intval($yr); ?></strong></td><td class="num"><?php echo number_format($cnt['beds']); ?></td><td class="num"><?php echo number_format($cnt['occupied']); ?></td><td class="num"><?php echo number_format($cnt['months']); ?></td>
            <td><form method="post" class="dorm-delete-form" data-delete-year="<?php echo intval($yr); ?>"><?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_year"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>"><input type="hidden" name="delete_year" value="<?php echo intval($yr); ?>"><input type="hidden" name="confirm_year" value=""><button class="btn btn-danger btn-sm" type="submit">Delete <?php echo intval($yr); ?> data</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
    <?php endif; ?>

    <div class="panel">
        <div class="section-title"><div><h2>Import history</h2><div class="meta">Latest 15 imports. Undo restores the year to how it was before that import (newest import of a year first).</div></div></div>
        <?php if (!$batches): ?><div class="empty">No imports yet.</div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>Year</th><th>File</th><th>Status</th><th>By</th><th>Uploaded</th><th></th></tr></thead><tbody>
        <?php foreach ($batches as $b): $tone = $b['status'] === 'COMMITTED' ? 'green' : ($b['status'] === 'PREVIEW' ? 'orange' : 'gray'); ?>
            <tr><td><?php echo intval($b['id']); ?></td><td><?php echo intval($b['report_year']); ?></td><td><?php echo dorm_h($b['original_name']); ?></td><td><span class="pill <?php echo $tone; ?>"><?php echo dorm_h($b['status']); ?></span></td><td><?php echo dorm_h($b['created_by_name']); ?></td><td><?php echo dorm_h($b['created_at']); ?></td>
            <td>
                <?php if ($b['status'] === 'PREVIEW'): ?><a class="btn btn-light btn-sm" href="dorm.php?view=import&dorm=<?php echo dorm_h($dorm); ?>&batch=<?php echo intval($b['id']); ?>">Open preview</a><?php endif; ?>
                <?php if ($b['status'] === 'COMMITTED' && $canManage && ($latestCommitted[$b['report_year']] ?? 0) === (int) $b['id']): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Undo this import? The year goes back to how it was before.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="undo_import"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>"><input type="hidden" name="batch_id" value="<?php echo intval($b['id']); ?>"><button class="btn btn-danger btn-sm" type="submit">Undo</button></form>
                <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

<?php elseif ($view === 'records'): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Renter records · <?php echo intval($recordFilters['year']); ?></h2><div class="meta">Personal details are shown here only; the dashboard and Download Report never include them. Showing up to 400 beds.</div></div></div>
        <form method="get" class="records-filter">
            <input type="hidden" name="view" value="records"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>">
            <div class="form-group"><label>Search</label><input name="q" value="<?php echo dorm_h($recordFilters['q']); ?>" placeholder="Name, email, contact, address"></div>
            <div class="form-group"><label>Year</label><select name="year"><?php foreach ($years ?: [(int) date('Y')] as $y): ?><option value="<?php echo $y; ?>"<?php echo $y === (int) $recordFilters['year'] ? ' selected' : ''; ?>><?php echo $y; ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Floor</label><select name="floor"><option value="">All</option><?php foreach ($recordOptions['floors'] as $v): ?><option<?php echo $recordFilters['floor'] === $v ? ' selected' : ''; ?>><?php echo dorm_h($v); ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Room</label><select name="room"><option value="">All</option><?php foreach ($recordOptions['rooms'] as $v): ?><option<?php echo $recordFilters['room'] === $v ? ' selected' : ''; ?>><?php echo dorm_h($v); ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Status</label><select name="status"><option value="">All</option><?php foreach (['OCCUPIED', 'VACANT'] as $v): ?><option<?php echo $recordFilters['status'] === $v ? ' selected' : ''; ?>><?php echo $v; ?></option><?php endforeach; ?></select></div>
            <button class="btn btn-primary" type="submit">Apply</button>
        </form>
        <?php if (!$records): ?><div class="empty">No records. <?php echo $years ? '' : 'Import the Excel first.'; ?></div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>Floor</th><th>Room</th><th>Bed</th><th>Gender</th><th>Renter</th><th>Status</th><th class="num">Rent</th><th>Move in</th><th>Move out</th><th>Contact</th><th>Email</th><th>Emergency contact</th></tr></thead><tbody>
        <?php foreach ($records as $r): ?>
            <tr><td><?php echo dorm_h($r['floor_label']); ?></td><td><?php echo dorm_h($r['room_label']); ?></td><td><?php echo dorm_h(trim($r['bed_type'] . ' ' . $r['bed_seq'])); ?></td><td><?php echo dorm_h($r['gender']); ?></td>
            <td><strong><?php echo dorm_h($r['renter_name'] !== '' ? $r['renter_name'] : '—'); ?></strong></td>
            <td><span class="pill <?php echo $r['status'] === 'OCCUPIED' ? 'green' : 'gray'; ?>"><?php echo dorm_h($r['status']); ?></span></td>
            <td class="num"><?php echo $r['rental_amount'] === null ? '—' : number_format((float) $r['rental_amount'], 2); ?></td>
            <td><?php echo dorm_h($r['move_in_date'] ?: ($r['move_in_text'] ?: '—')); ?></td><td><?php echo dorm_h($r['move_out_date'] ?: ($r['move_out_text'] ?: '—')); ?></td>
            <td><?php echo dorm_h($r['contact_no'] ?: '—'); ?></td><td><?php echo dorm_h($r['email'] ?: '—'); ?></td>
            <td><?php echo dorm_h(trim($r['emergency_name'] . ($r['emergency_relationship'] !== '' ? ' (' . $r['emergency_relationship'] . ')' : '') . ($r['emergency_contact_no'] !== '' ? ' · ' . $r['emergency_contact_no'] : '')) ?: '—'); ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

<?php else: /* dashboard */
    $f = $filters;
    $options = $years ? dorm_filter_options($conn, $dorm, $f['year']) : ['floors' => [], 'rooms' => [], 'genders' => [], 'beds' => []];
    $workspaceItems = ['overview' => 'Overview', 'occupancy' => 'Occupancy', 'collections' => 'Collections', 'report' => 'Report'];
    $workspaceIcons = [
        'overview' => '<svg viewBox="0 0 24 24"><path d="M3 11.5 12 4l9 7.5v8a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>',
        'occupancy' => '<svg viewBox="0 0 24 24"><path d="M4 21h16M6 21V5l6-2v18M12 8h6v13M8 8h1M8 12h1M8 16h1M15 11h1M15 15h1"/></svg>',
        'collections' => '<svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg>',
        'report' => '<svg viewBox="0 0 24 24"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7"/></svg>',
    ];
    $workspace = (string) ($_GET['workspace'] ?? 'overview');
    if (!isset($workspaceItems[$workspace])) $workspace = 'overview';
    $queryBase = array_filter(['view' => 'dashboard', 'dorm' => $dorm, 'year' => $f['year'], 'floors' => $f['floors'], 'rooms' => $f['rooms'], 'genders' => $f['genders'], 'beds' => $f['beds'], 'months' => $f['months'], 'quarters' => $f['quarters']], function ($v) { return $v !== [] && $v !== ''; });
    $monthLabels = array_map(function ($m) { return substr(dorm_month_names()[$m], 0, 3); }, $f['months']);
    $filterLabel = function ($values, $empty = 'All') { return $values ? implode(' + ', $values) : $empty; };
    $hasData = (bool) $years;
    ?>
<header class="hero report-dashboard-header" data-year-switch="<?php echo dorm_h(json_encode(['kind' => 'dorm', 'single' => true, 'years' => array_values(array_map('intval', $f['years'])), 'selected' => [intval($f['year'])]])); ?>">
    <div class="hero-copy"><h1><?php echo dorm_h($dormName); ?> Dorm Dashboard</h1><p>Monitor occupancy, renters and monthly collections for <?php echo intval($f['year']); ?>.</p></div>
    <div class="hero-actions">
        <a class="btn btn-light" href="dorm.php?view=records&dorm=<?php echo dorm_h($dorm); ?>&year=<?php echo intval($f['year']); ?>">Open Records</a>
        <?php if ($canManage): ?><a class="btn btn-light" href="dorm.php?view=import&dorm=<?php echo dorm_h($dorm); ?>">Import Excel</a><?php endif; ?>
        <?php if ($hasData): ?><button class="btn btn-primary" type="button" data-open-report aria-haspopup="dialog">Download Report</button><?php endif; ?>
        <a class="btn btn-light" href="dorm.php">All Dorms</a>
    </div>
</header>

<?php if (!$hasData): ?>
<div class="panel"><div class="empty">No <?php echo dorm_h($dormName); ?> data yet.<?php if ($canManage): ?> <a href="dorm.php?view=import&dorm=<?php echo dorm_h($dorm); ?>">Import the Excel</a> to see the dashboard.<?php endif; ?></div></div>
<?php else: ?>
<nav class="workspace-tabs" aria-label="Dorm workspace">
    <?php foreach ($workspaceItems as $key => $label): ?>
    <a class="workspace-tab <?php echo $workspace === $key ? 'active' : ''; ?>" href="dorm.php?<?php echo dorm_h(http_build_query(array_merge($queryBase, ['workspace' => $key]))); ?>"><span class="workspace-icon" aria-hidden="true"><?php echo $workspaceIcons[$key]; ?></span><span><?php echo dorm_h($label); ?></span></a>
    <?php endforeach; ?>
</nav>
<details class="filter-panel filter-shell"><summary><span><b>Filters</b><small><?php echo intval($f['year']); ?> • <?php echo dorm_h($filterLabel($f['floors'], 'All floors')); ?> • <?php echo dorm_h($filterLabel($monthLabels, 'All months')); ?></small></span><span class="filter-summary-action">Show / Hide</span></summary>
<form method="get" class="dashboard-filter-grid">
    <input type="hidden" name="view" value="dashboard"><input type="hidden" name="dorm" value="<?php echo dorm_h($dorm); ?>"><input type="hidden" name="workspace" value="<?php echo dorm_h($workspace); ?>">
    <div class="form-group"><label>Year</label><select name="year"><?php foreach ($f['years'] as $y): ?><option value="<?php echo $y; ?>"<?php echo $y === (int) $f['year'] ? ' selected' : ''; ?>><?php echo $y; ?></option><?php endforeach; ?></select></div>
    <?php
    dorm_multiselect('floors', 'Floor', $options['floors'], $f['floors'], 'All', 'Floors');
    dorm_multiselect('rooms', 'Room', $options['rooms'], $f['rooms'], 'All', 'Rooms');
    dorm_multiselect('genders', 'Gender', $options['genders'], $f['genders'], 'All', 'Genders');
    dorm_multiselect('beds', 'Bed', $options['beds'], $f['beds'], 'All', 'Beds');
    dorm_multiselect('quarters', 'Quarter', [1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4'], $f['quarters'], 'All', 'Quarters');
    $monthOptions = [];
    for ($m = 1; $m <= 12; $m++) $monthOptions[$m] = ucfirst(strtolower(dorm_month_names()[$m]));
    dorm_multiselect('months', 'Month', $monthOptions, $f['months'], 'All', 'Months');
    ?>
    <div class="filter-apply"><button class="btn btn-primary" type="submit">Apply Filters</button></div>
</form>
<p class="meta" style="padding:0 14px">Floor, Room, Gender and Bed filter the beds and renters. Month and Quarter filter collections and move-ins. Collections are recorded per dorm, so they do not split by floor.</p>
<div class="dashboard-filter-actions"><span class="meta">Available years: <?php echo dorm_h(implode(', ', $f['years'])); ?></span><a class="btn btn-light btn-sm" href="dorm.php?view=dashboard&dorm=<?php echo dorm_h($dorm); ?>&year=<?php echo intval($f['year']); ?>">Reset</a></div></details>

<?php
    $kpis = dorm_kpis($conn, $f);
    $expected = (float) $kpis['expected_monthly'];
    $scope = (string) $f['year'];
    $occMetrics = [['label' => 'Renters', 'format' => 'integer'], ['label' => 'Beds', 'format' => 'integer'], ['label' => 'Vacant', 'format' => 'integer']];
    $toOcc = function ($rows) { return array_map(function ($r) { return ['label' => $r['label'], 'full_label' => $r['label'], 'qty' => $r['renters'], 'sku' => $r['beds'], 'records' => $r['vacant']]; }, $rows); };
    $colMetrics = [['label' => 'Collected', 'format' => 'decimal'], ['label' => 'Expected', 'format' => 'decimal']];
    [$byMonth, $byQuarter] = dorm_collection_rows($conn, $f, $expected);
    $toCol = function ($rows) { return array_map(function ($r) { return ['label' => $r['label'], 'full_label' => $r['full_label'], 'sub' => $r['sub'] ?? '', 'qty' => $r['collected'], 'sku' => $r['expected']]; }, $rows); };
    $colBasis = 'Expected = rent of the beds occupied in the imported list (' . dorm_money_text($expected) . ' a month) for each month that has a collection. Months with no collection are left out, not shown as zero.';

    ob_start();
    ?>
<div class="adjustment-dashboard" id="dormDashboardContent" data-report-context="{}" data-workspace="<?php echo dorm_h($workspace); ?>">

<?php if ($workspace === 'overview'): ?>
<section class="panel adjustment-kpi-panel ordesk-kpi-panel">
    <div class="adjustment-kpi-grid ordesk-kpi-grid">
        <?php
        dorm_kpi('Total Beds', number_format($kpis['beds']), 'Beds in current filters', '', 'bed');
        dorm_kpi('Occupied', number_format($kpis['occupied']), 'Beds with a renter', 'green', 'people');
        dorm_kpi('Vacant', number_format($kpis['vacant']), 'Beds without a renter', 'amber', 'door');
        dorm_kpi('Occupancy', dorm_pct_text($kpis['occupancy']), 'Occupied of total beds', 'violet', 'pie');
        dorm_kpi('Expected Rent', dorm_money_text($expected), 'Per month, occupied beds', '', 'coins');
        dorm_kpi('Collected', dorm_money_text($kpis['collected']), $kpis['collection_months'] > 0 ? $kpis['collection_months'] . ' month(s)' . ($kpis['collection_rate'] !== null ? ' · ' . dorm_pct_text($kpis['collection_rate']) . ' of expected' : '') : 'No collection data', 'green', 'rate');
        ?>
    </div>
</section>
<?php
// V2.621: a problem in this one table (for example an old helpers/dorm.php) must never blank the rest of the dashboard.
$floorSummary = [];
$floorTotal = ['beds' => 0, 'occupied' => 0, 'vacant' => 0, 'lower_occupied' => 0, 'lower_vacant' => 0, 'upper_occupied' => 0, 'upper_vacant' => 0];
$floorError = '';
try {
    if (!function_exists('dorm_floor_summary')) throw new RuntimeException('Upload the latest helpers/dorm.php to show this table.');
    [$floorSummary, $floorTotal] = dorm_floor_summary($conn, $f);
} catch (Throwable $e) {
    error_log('ORDESK Dorm floor table: ' . $e->getMessage());
    $floorError = 'This table could not be loaded. The rest of the dashboard is unaffected.';
}
?>
<section class="panel kpi-panel dorm-floor-panel">
    <div class="panel-head">
        <div><h2><?php echo dorm_h($dormName); ?> per Floor</h2><div class="sub">Beds occupied and vacant on each floor · current filters</div></div>
        <label class="dorm-bedsplit-switch"><input type="checkbox" data-dorm-bedsplit> <span>Show Lower / Upper</span></label>
    </div>
    <div class="table-wrap"><table class="dorm-matrix dorm-floor-table" data-dorm-floor-table>
        <thead><tr><th>Floor</th><th class="num">Occupied</th><th class="num">Vacant</th><th class="num">Total Beds</th><th class="num bedsplit">Lower Occupied</th><th class="num bedsplit">Lower Vacant</th><th class="num bedsplit">Upper Occupied</th><th class="num bedsplit">Upper Vacant</th></tr></thead>
        <tbody>
        <?php foreach ($floorSummary as $row): ?>
            <tr><td><strong><?php echo dorm_h($row['floor']); ?></strong></td><td class="num"><?php echo number_format($row['occupied']); ?></td><td class="num"><?php echo number_format($row['vacant']); ?></td><td class="num"><?php echo number_format($row['beds']); ?></td><td class="num bedsplit"><?php echo number_format($row['lower_occupied']); ?></td><td class="num bedsplit"><?php echo number_format($row['lower_vacant']); ?></td><td class="num bedsplit"><?php echo number_format($row['upper_occupied']); ?></td><td class="num bedsplit"><?php echo number_format($row['upper_vacant']); ?></td></tr>
        <?php endforeach; ?>
        <?php if ($floorSummary): ?>
            <tr class="total"><td>Grand Total</td><td class="num"><?php echo number_format($floorTotal['occupied']); ?></td><td class="num"><?php echo number_format($floorTotal['vacant']); ?></td><td class="num"><?php echo number_format($floorTotal['beds']); ?></td><td class="num bedsplit"><?php echo number_format($floorTotal['lower_occupied']); ?></td><td class="num bedsplit"><?php echo number_format($floorTotal['lower_vacant']); ?></td><td class="num bedsplit"><?php echo number_format($floorTotal['upper_occupied']); ?></td><td class="num bedsplit"><?php echo number_format($floorTotal['upper_vacant']); ?></td></tr>
        <?php else: ?>
            <tr><td colspan="8" class="empty"><?php echo dorm_h($floorError !== '' ? $floorError : 'No beds match the current filters.'); ?></td></tr>
        <?php endif; ?>
        </tbody>
    </table></div>
</section>
<div class="overview-lower">
    <?php
    dorm_panel(['id' => 'room', 'title' => 'Occupancy by Room', 'subtitle' => 'Renters, beds and vacant beds per room · current filters', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'room_label')), 'metrics' => $occMetrics, 'default' => 'bar', 'periodNoun' => 'rooms', 'scope' => $scope, 'basis' => 'Rooms add up across the chosen floors. % uses each value divided by the total shown.']);
    dorm_panel(['id' => 'floor', 'title' => 'Occupancy by Floor', 'subtitle' => 'Renters, beds and vacant beds per floor', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'floor_label')), 'metrics' => $occMetrics, 'default' => 'bar', 'periodNoun' => 'floors', 'scope' => $scope]);
    ?>
</div>
<?php
dorm_panel(['id' => 'collection-month', 'title' => 'Collections by Month', 'subtitle' => 'Collected vs expected rent · ' . $scope, 'rows' => $toCol($byMonth), 'metrics' => $colMetrics, 'default' => 'bar', 'seriesNoun' => 'period', 'periodNoun' => 'months', 'scope' => $scope, 'basis' => $colBasis]);
?>
<div class="overview-lower">
    <?php
    dorm_panel(['id' => 'gender', 'title' => 'Occupancy by Gender', 'subtitle' => 'Girls and boys rooms', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'gender')), 'metrics' => $occMetrics, 'default' => 'gauge', 'periodNoun' => 'genders', 'scope' => $scope]);
    dorm_panel(['id' => 'bed-type-ov', 'title' => 'Upper and Lower Beds', 'subtitle' => 'Renters per bed type', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'bed_type')), 'metrics' => $occMetrics, 'default' => 'bar', 'periodNoun' => 'bed types', 'scope' => $scope]);
    ?>
</div>

<?php elseif ($workspace === 'occupancy'): ?>
<?php
    $floorRoom = dorm_floor_room_counts($conn, $f);
    $frRows = array_map(function ($r) { return ['label' => $r['floor'] . ' · ' . $r['room'], 'full_label' => $r['floor'] . ' floor, room ' . $r['room'], 'qty' => $r['renters'], 'sku' => $r['beds'], 'records' => $r['vacant']]; }, $floorRoom);
    dorm_panel(['id' => 'floor-room', 'title' => 'Occupancy by Floor and Room', 'subtitle' => 'Every floor and room · current filters', 'rows' => $frRows, 'metrics' => $occMetrics, 'default' => count($frRows) > 8 ? 'horizontal' : 'bar', 'periodNoun' => 'rooms', 'scope' => $scope]);
?>
<div class="overview-lower">
    <?php
    dorm_panel(['id' => 'bed-type', 'title' => 'Upper and Lower Beds', 'subtitle' => 'Renters per bed type', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'bed_type')), 'metrics' => $occMetrics, 'default' => 'bar', 'periodNoun' => 'bed types', 'scope' => $scope]);
    dorm_panel(['id' => 'gender-2', 'title' => 'Occupancy by Gender', 'subtitle' => 'Girls and boys rooms', 'rows' => $toOcc(dorm_group_counts($conn, $f, 'gender')), 'metrics' => $occMetrics, 'default' => 'gauge', 'periodNoun' => 'genders', 'scope' => $scope]);
    ?>
</div>

<?php elseif ($workspace === 'report'): ?>
<?php
    $floorRoom = dorm_floor_room_counts($conn, $f);
    $floorsShown = array_values(array_unique(array_column($floorRoom, 'floor')));
    $roomsShown = array_values(array_unique(array_column($floorRoom, 'room')));
    sort($roomsShown);
    $cell = [];
    foreach ($floorRoom as $r) $cell[$r['room']][$r['floor']] = (int) $r['renters'];
    $colTotals = array_fill_keys($floorsShown, 0);
    $rowTotals = array_fill_keys($roomsShown, 0);
    foreach ($roomsShown as $room) foreach ($floorsShown as $fl) { $v = $cell[$room][$fl] ?? 0; $colTotals[$fl] += $v; $rowTotals[$room] += $v; }
    $grandHeadCount = array_sum($colTotals);
    $quarterTotal = 0.0;
    foreach ($byQuarter as $qr) $quarterTotal += (float) $qr['collected'];
    $quarterByNo = [];
    foreach ($byQuarter as $qr) $quarterByNo[(int) substr($qr['label'], 1)] = (float) $qr['collected'];
?>
<?php
// V2.625: the Report bars use the same universal chart panels (Graph Options, Sort, Download Report) as every dashboard.
if ($floorRoom) {
    $roomChartRows = [];
    $roomChartMetrics = [];
    if (count($floorsShown) >= 2 && count($floorsShown) <= 3) {
        foreach ($floorsShown as $fl) $roomChartMetrics[] = ['label' => $fl, 'format' => 'integer'];
        $slots = ['qty', 'sku', 'records'];
        foreach ($roomsShown as $room) {
            $row = ['label' => $room, 'full_label' => 'Room ' . $room];
            foreach ($floorsShown as $i => $fl) $row[$slots[$i]] = $cell[$room][$fl] ?? 0;
            $roomChartRows[] = $row;
        }
    } else {
        $roomChartMetrics[] = ['label' => 'Renters', 'format' => 'integer'];
        foreach ($roomsShown as $room) $roomChartRows[] = ['label' => $room, 'full_label' => 'Room ' . $room, 'qty' => $rowTotals[$room]];
    }
}
?>
<div class="overview-lower">
    <?php
    if ($floorRoom) dorm_panel(['id' => 'report-room', 'title' => 'Head Count by Room', 'subtitle' => 'Renters per room, one bar per floor · ' . $scope, 'rows' => $roomChartRows, 'metrics' => $roomChartMetrics, 'default' => 'bar', 'periodNoun' => 'rooms', 'scope' => $scope, 'basis' => 'Each value is the renters of that floor in the room. % divides by the total of the rooms shown.']);
    if ($byQuarter) dorm_panel(['id' => 'report-quarter', 'title' => 'Collection Report', 'subtitle' => 'Collected amount per quarter · ' . $scope, 'rows' => $toCol($byQuarter), 'metrics' => $colMetrics, 'default' => 'bar', 'seriesNoun' => 'period', 'periodNoun' => 'quarters', 'scope' => $scope, 'basis' => $colBasis]);
    ?>
</div>
<section class="panel kpi-panel dorm-report-panel">
    <div class="panel-head"><div><h2>Renter Head Count by Room</h2><div class="sub">Renters per room and floor · <?php echo dorm_h($scope); ?> · current filters</div></div></div>
    <?php if (!$floorRoom): ?><div class="empty">No beds match the current filters.</div><?php else: ?>
    <div class="table-wrap"><table class="dorm-report-table"><thead><tr><th>Room</th><?php foreach ($floorsShown as $fl): ?><th class="num"><?php echo dorm_h($fl); ?></th><?php endforeach; ?><th class="num">Grand Total</th></tr></thead><tbody>
    <?php foreach ($roomsShown as $room): ?>
        <tr><td><strong><?php echo dorm_h($room); ?></strong></td><?php foreach ($floorsShown as $fl): ?><td class="num"><?php echo number_format($cell[$room][$fl] ?? 0); ?></td><?php endforeach; ?><td class="num"><?php echo number_format($rowTotals[$room]); ?></td></tr>
    <?php endforeach; ?>
        <tr class="total"><td>Grand Total</td><?php foreach ($floorsShown as $fl): ?><td class="num"><?php echo number_format($colTotals[$fl]); ?></td><?php endforeach; ?><td class="num"><?php echo number_format($grandHeadCount); ?></td></tr>
    </tbody></table></div>
    <?php endif; ?>
</section>
<section class="panel kpi-panel dorm-report-panel">
    <div class="panel-head"><div><h2>Renter Head Count by Floor</h2><div class="sub">The same numbers with floors down the side</div></div></div>
    <?php if (!$floorRoom): ?><div class="empty">No beds match the current filters.</div><?php else: ?>
    <div class="table-wrap"><table class="dorm-report-table"><thead><tr><th>Floor</th><?php foreach ($roomsShown as $room): ?><th class="num"><?php echo dorm_h($room); ?></th><?php endforeach; ?><th class="num">Grand Total</th></tr></thead><tbody>
    <?php foreach ($floorsShown as $fl): ?>
        <tr><td><strong><?php echo dorm_h($fl); ?></strong></td><?php foreach ($roomsShown as $room): ?><td class="num"><?php echo number_format($cell[$room][$fl] ?? 0); ?></td><?php endforeach; ?><td class="num"><?php echo number_format($colTotals[$fl]); ?></td></tr>
    <?php endforeach; ?>
        <tr class="total"><td>Grand Total</td><?php foreach ($roomsShown as $room): ?><td class="num"><?php echo number_format($rowTotals[$room]); ?></td><?php endforeach; ?><td class="num"><?php echo number_format($grandHeadCount); ?></td></tr>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php else: /* collections */ ?>
<?php
    dorm_panel(['id' => 'collection-month-2', 'title' => 'Collections by Month', 'subtitle' => 'Collected vs expected rent · ' . $scope, 'rows' => $toCol($byMonth), 'metrics' => $colMetrics, 'default' => 'bar', 'seriesNoun' => 'period', 'periodNoun' => 'months', 'scope' => $scope, 'basis' => $colBasis]);
?>
<div class="overview-lower">
    <?php
    dorm_panel(['id' => 'collection-quarter', 'title' => 'Collections by Quarter', 'subtitle' => 'Collected vs expected rent per quarter · ' . $scope, 'rows' => $toCol($byQuarter), 'metrics' => $colMetrics, 'default' => 'bar', 'seriesNoun' => 'period', 'periodNoun' => 'quarters', 'scope' => $scope, 'basis' => $colBasis]);
    $moveIns = dorm_move_in_rows($conn, $f);
    dorm_panel(['id' => 'move-ins', 'title' => 'Move-ins by Month', 'subtitle' => 'Renters who moved in during ' . $scope, 'rows' => array_map(function ($r) { return ['label' => $r['label'], 'full_label' => $r['full_label'], 'qty' => $r['moveins']]; }, $moveIns), 'metrics' => [['label' => 'Move-ins', 'format' => 'integer']], 'default' => 'bar', 'seriesNoun' => 'period', 'periodNoun' => 'months', 'scope' => $scope, 'basis' => 'Counts current renters whose move-in date falls in this year.']);
    ?>
</div>
<?php endif; ?>
</div>
<?php
    $reportHtml = ob_get_clean();
    $filterRows = [
        ['label' => 'Dorm', 'value' => $dormName],
        ['label' => 'Year', 'value' => (string) $f['year']],
        ['label' => 'Floor', 'value' => $filterLabel($f['floors'])],
        ['label' => 'Room', 'value' => $filterLabel($f['rooms'])],
        ['label' => 'Gender', 'value' => $filterLabel($f['genders'])],
        ['label' => 'Bed', 'value' => $filterLabel($f['beds'])],
        ['label' => 'Quarter', 'value' => $filterLabel(array_map(function ($q) { return 'Q' . $q; }, $f['quarters']))],
        ['label' => 'Month', 'value' => $filterLabel($monthLabels)],
    ];
    $reportContext = [
        'version' => 1, 'module' => 'dorm', 'reportTitle' => $dormName . ' Dorm Report', 'workspace' => $workspace,
        'workspaceName' => $workspaceItems[$workspace], 'generatedBy' => $userName ?: 'Admin Office User', 'filters' => $filterRows,
        'dataScope' => 'Current applied Dorm filters and visible panels. Renter personal details are never included.',
    ];
    echo odr_register_html($reportHtml, $reportContext);
?>
<?php endif; /* hasData */ ?>
<?php endif; /* dashboard */ ?>
<?php endif; /* not list */ ?>
</div>
<script src="assets/dorm.js?v=2.623" defer></script>
<?php if ($view === 'dashboard'): ?><script src="assets/dashboard_prefs.js?v=2.675" defer></script><script src="assets/dashboard_report_export.js?v=2.689" defer></script><script src="assets/dashboard_table_totals.js?v=2.687" defer></script><script src="assets/adjustment_overview.js?v=2.687" defer></script><script src="assets/dashboard_year_switch.js?v=2.642" defer></script><script src="assets/dashboard_options_compact.js?v=2.640" defer></script><?php endif; ?>
</body></html>
