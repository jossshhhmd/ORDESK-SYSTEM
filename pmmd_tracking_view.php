<?php
/* V2.1025 PMMD Tracking view (matches the approved clickable prototype). Variables and POST contract: see the comment block at the top of pmmd_tracking.php. */
$contractors ??= []; $suppliers ??= []; $branches ??= []; $branchGroups ??= ['Ocampos' => [], 'SW' => [], 'Other' => []]; $history ??= []; $old = (array)($old ?? []);
$f_ = fn($act, $key, $val) => (($old['action'] ?? '') === $act && (int)($old[$key] ?? 0) === (int)$val) ? $old : [];
$v_ = fn(array $o, array $r, $k, $d = '') => h($o[$k] ?? $r[$k] ?? $d);
$ver_ = '2.1041';
$ret_ = fn($t, $i = 0) => '<input type="hidden" name="return_tab" value="' . h($t) . '"><input type="hidden" name="return_id" value="' . (int)$i . '">';
$act_ = fn($a) => csrf_field() . '<input type="hidden" name="action" value="' . h($a) . '">';
$dt_ = fn($s) => $s ? h(date('M j, Y', strtotime((string)$s))) : '-';
$n_ = fn($x) => h(rtrim(rtrim(number_format((float)$x, 1, '.', ''), '0'), '.'));
$low_ = fn(array $m) => (int)$m['current_qty'] <= (int)$m['min_qty'];
$initials_ = fn($s) => h(mb_strtoupper(mb_substr(trim((string)$s), 0, 2)));
$ico_ = function ($k) { static $m = [
    'box' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    'down' => '<path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M5 21h14"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.5"/>',
    'alert' => '<path d="M10.3 3.9L2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    'project' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6"/><path d="M9 12h6"/><path d="M9 16h4"/>',
    'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
    'truck' => '<path d="M1 6h13v11H1z"/><path d="M14 10h4l4 4v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
    'clip' => '<path d="M21 11.5l-8.6 8.6a5 5 0 0 1-7-7l8.6-8.6a3.3 3.3 0 0 1 4.7 4.7l-8.6 8.6a1.7 1.7 0 0 1-2.4-2.4l7.9-7.9"/>',
    'monitor' => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
    'pin' => '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
    'building' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
    'link' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'
]; return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($m[$k] ?? '') . '</svg>'; };
$kpi_ = fn($ic, $label, $val, $tone = '') => '<div class="card pmmd-kpi"><span class="pmmd-ic ' . $tone . '" aria-hidden="true">' . $ico_($ic) . '</span><div><span>' . h($label) . '</span><b>' . h($val) . '</b></div></div>';
// <label for> + id on the control (add and edit forms share one page, so the id is a running number): every field gets a real accessible name.
$lf_ = function ($label, $ctl) { static $n = 0; $i = 'pmf' . ++$n; return '<label for="' . $i . '">' . $label . '</label>' . preg_replace('/^<(input|select|textarea)/', '<$1 id="' . $i . '"', $ctl, 1); };
$chip_ = fn($url, $label, $on) => '<a class="pmmd-chip" href="' . h($url) . '"' . ($on ? ' aria-current="true"' : '') . '>' . h($label) . '</a>';
$head_ = function ($title, $sub, $actions = '') { echo '<header class="pmmd-head"><div><h1>' . h($title) . '</h1><p>' . h($sub) . '</p></div>' . ($actions ? '<div class="pmmd-actions">' . $actions . '</div>' : '') . '</header>'; };
$archiveForm_ = function ($entity, $rid, $archived, $t) use ($act_, $ret_) {
    return '<form method="post" data-pmmd-confirm="' . ($archived ? 'Restore' : 'Archive') . ' this record?">' . $act_('archive') . $ret_($t) . '<input type="hidden" name="entity" value="' . h($entity) . '"><input type="hidden" name="record_id" value="' . (int)$rid . '">'
        . ($archived ? '<input type="hidden" name="restore" value="1">' : '') . '<button class="btn btn-light pmmd-sm" type="submit">' . ($archived ? 'Restore' : 'Archive') . '</button></form>';
};
// V2.1041 System Admin permanent delete (server re-checks ca_real_admin). A list gets a select bar + row checkboxes (form="pm-del-<entity>"); a detail page ($one = [id, name]) gets one Delete button. Both open the same inline panel.
$canDel_ = empty($readOnlyCard) && ca_real_admin();
$archView_ = !empty($showArchived); // delete from the Archived view returns to the Archived view
$delForm_ = function ($entity, $noun, $t, $one = null) use ($canDel_, $act_, $ret_, $archView_) {
    if (!$canDel_) return '';
    $f = 'pm-del-' . $entity;
    $note = ['material' => 'Its stock-in and usage history is erased too.', 'project' => 'Its supplier links and uploaded files (invoices, BOQ, plans) are erased too.', 'partner' => 'Its company profile files are erased too. Any still used by a project or showcase is skipped.', 'showcase' => 'Its defects and remarks are erased too and its QR label stops working.', 'location' => 'Locations still used on usage records are skipped. Archive those instead.'][$entity];
    return '<form id="' . $f . '" class="pmmd-del" method="post" data-pmmd-del>' . $act_('bulk_delete') . $ret_($t, $one ? $one[0] : 0) . '<input type="hidden" name="entity" value="' . $entity . '">' . (!$one && $archView_ ? '<input type="hidden" name="from_archived" value="1">' : '')
        . ($one ? '<input type="checkbox" name="ids[]" value="' . (int)$one[0] . '" data-name="' . h($one[1]) . '" checked hidden>'
            : '<div class="pmmd-del-bar" data-bar><label class="pmmd-check"><input type="checkbox" data-all aria-label="Select all ' . $noun[1] . '"> Select all</label><span class="pmmd-muted" aria-live="polite"><b data-n>0</b> selected</span><span class="pmmd-grow"></span>'
            . '<button type="button" class="btn btn-light pmmd-sm" data-clear hidden>Clear selection</button><button type="button" class="btn pmmd-btn-del pmmd-sm" data-pmmd-ask="' . $f . '" aria-controls="' . $f . '-p" aria-expanded="false" disabled>Delete selected (<span data-n>0</span>)</button></div>')
        . '<div class="pmmd-del-pan" id="' . $f . '-p" data-panel hidden role="group" aria-labelledby="' . $f . '-t">'
        . '<h2 id="' . $f . '-t">Delete <span data-n>0</span> <span data-noun="' . $noun[0] . '|' . $noun[1] . '">' . $noun[1] . '</span> permanently?</h2><ul data-list></ul>'
        . '<p class="pmmd-muted">' . $note . ' This cannot be undone.</p>'
        . '<label for="' . $f . '-c">Type <b>DELETE</b> to confirm</label><input id="' . $f . '-c" name="confirm_text" autocomplete="off" spellcheck="false" autocapitalize="characters" maxlength="6">'
        . '<div class="pmmd-actions"><button class="btn pmmd-btn-del" type="submit" data-go disabled>Delete permanently</button><button class="btn btn-light" type="button" data-cancel>Cancel</button></div></div></form>';
};
$delCol_ = $canDel_ ? '<col style="width:48px">' : '';
$delTh_ = $canDel_ ? '<th class="pmmd-cbx"><span class="pmmd-sr">Select</span></th>' : '';
$delBox_ = fn($entity, $rid, $name) => $canDel_ ? '<td class="pmmd-cbx" data-label="Select"><input type="checkbox" form="pm-del-' . $entity . '" name="ids[]" value="' . (int)$rid . '" data-name="' . h($name) . '" aria-label="Select ' . h($name) . '"></td>' : '';
$delBtn_ = fn($entity) => $canDel_ ? '<button class="btn pmmd-btn-del pmmd-sm" type="button" data-pmmd-ask="pm-del-' . $entity . '" aria-controls="pm-del-' . $entity . '-p" aria-expanded="false">Delete</button>' : '';
$history_ = function () use ($history) {
    echo '<section class="card pmmd-card"><h2>History</h2>';
    if (!$history) { echo '<p class="pmmd-empty">No changes recorded yet.</p></section>'; return; }
    echo '<ul class="pmmd-log">';
    foreach ($history as $x) echo '<li><b>' . h($x['action']) . '</b> ' . h($x['details']) . '<small>' . h($x['user_email']) . ' &middot; ' . h($x['created_at']) . '</small></li>';
    echo '</ul>' . (count($history) >= 50 ? '<p class="pmmd-muted pmmd-gap">Showing the latest 50 changes.</p>' : '') . '</section>';
};
$fileBox_ = function ($kind, $title, $type, $eid, array $files, $t, $arch = false) use ($act_, $ret_, $dt_, $lf_) {
    $rows = array_values(array_filter($files, fn($x) => $x['kind'] === $kind));
    $lim_ = pmmd_upload_limits();
    echo '<div class="pmmd-filebox"><h3>' . h($title) . '</h3>';
    if (!$rows) echo '<p class="pmmd-muted">No files yet</p>';
    foreach ($rows as $x) {
        echo '<div class="pmmd-file"><span class="pmmd-fname" title="' . h($x['original_name']) . '">' . h($x['original_name']) . '<small>'
            . ($kind === 'INVOICE' ? ($x['amount'] !== null ? '&#8369;' . number_format((float)$x['amount'], 2) : '-') . ' &middot; ' . $dt_($x['doc_date']) : $dt_($x['uploaded_at'])) . '</small></span>'
            . '<a class="btn btn-light pmmd-sm" href="pmmd_file.php?id=' . (int)$x['id'] . '" target="_blank" rel="noopener">Open</a>'
            . '<form method="post" data-pmmd-confirm="Archive this file?">' . $act_('file_archive') . $ret_($t, $eid) . '<input type="hidden" name="file_id" value="' . (int)$x['id'] . '"><button class="btn btn-light pmmd-sm" type="submit" aria-label="Archive ' . h($x['original_name']) . '">Archive</button></form></div>';
    }
    if ($arch) { echo '<p class="pmmd-muted">Archived. Restore this record to add files.</p></div>'; return; }
    echo '<form method="post" enctype="multipart/form-data" class="pmmd-upload">' . $act_('file_upload') . $ret_($t, $eid) . '<input type="hidden" name="entity_type" value="' . h($type) . '"><input type="hidden" name="entity_id" value="' . (int)$eid . '"><input type="hidden" name="kind" value="' . h($kind) . '">'
        // the input sits AFTER the label (not inside it): the shared file preview is inserted after the input, so its Remove / Change buttons stay clickable
        . '<label class="pmmd-drop" for="pm-f-' . h(strtolower($kind)) . '-' . (int)$eid . '">Choose ' . ($kind === 'INVOICE' ? 'a file' : 'files') . ' or <b>Upload</b><small>PDF, JPG, PNG or XLSX, up to ' . h(pmmd_mb($lim_[0])) . ' each</small></label><input id="pm-f-' . h(strtolower($kind)) . '-' . (int)$eid . '" class="pmmd-sr" type="file" name="files[]"' . ($kind === 'INVOICE' ? '' : ' multiple') . ' required accept=".pdf,.jpg,.jpeg,.png,.xlsx" data-pmmd-file data-pmmd-max="' . $lim_[0] . '" data-pmmd-total="' . ($lim_[1] === PHP_INT_MAX ? 0 : $lim_[1]) . '">'
        . ($kind === 'INVOICE' ? '<div class="pmmd-fields"><div>' . $lf_('Invoice amount', '<input type="number" name="amount" min="0.01" step="0.01" required>') . '</div><div>' . $lf_('Invoice date', '<input type="date" name="doc_date" required>') . '</div></div>' : '')
        . '<button class="btn btn-primary pmmd-sm" type="submit">Upload</button></form></div>';
};
// Shared add/edit field groups. $o = values of the last failed save, $r = the saved record (both may be empty).
$projForm_ = function (array $o, array $r) use ($v_, $contractors, $suppliers, $lf_) {
    $sup = array_map('intval', $o ? (array)($o['supplier_ids'] ?? []) : (array)($r['supplier_ids'] ?? []));
    $cid = (int)($o['contractor_id'] ?? $r['contractor_id'] ?? 0);
    $con = '<select name="contractor_id"><option value="0">None</option>';
    foreach ($contractors as $c) $con .= '<option value="' . (int)$c['id'] . '"' . ($cid === (int)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    echo '<div class="pmmd-fields"><div>' . $lf_('Project', '<input name="name" maxlength="150" required placeholder="e.g. SM Nuvali" value="' . $v_($o, $r, 'name') . '">') . '</div>'
        . '<div>' . $lf_('Location', '<input name="location_text" maxlength="200" value="' . $v_($o, $r, 'location_text') . '">') . '</div>'
        . '<div>' . $lf_('Contractor', $con . '</select>') . '</div>'
        . '<div class="pmmd-wide">' . $lf_('Description', '<textarea name="description" maxlength="5000">' . $v_($o, $r, 'description') . '</textarea>') . '</div><div class="pmmd-wide"><label>Suppliers</label>';
    if (!$suppliers) echo '<p class="pmmd-muted">No suppliers in the directory yet.</p>';
    else { echo '<div class="pmmd-checks">'; foreach ($suppliers as $s) echo '<label><input type="checkbox" name="supplier_ids[]" value="' . (int)$s['id'] . '"' . (in_array((int)$s['id'], $sup, true) ? ' checked' : '') . '>' . h($s['name']) . '</label>'; echo '</div>'; }
    echo '</div></div>';
};
$partnerForm_ = function (array $o, array $r, $isEdit) use ($v_, $lf_) {
    $t = (string)($o['partner_type'] ?? $r['partner_type'] ?? 'CONTRACTOR');
    unset($o['bank_account'], $r['bank_account']); // the saved number is never printed into the form
    $sel = '<select name="partner_type">';
    foreach (['CONTRACTOR' => 'Contractor', 'SUPPLIER' => 'Supplier', 'BOTH' => 'Contractor and supplier'] as $k => $l) $sel .= '<option value="' . $k . '"' . ($t === $k ? ' selected' : '') . '>' . $l . '</option>';
    echo '<div class="pmmd-fields"><div>' . $lf_('Name', '<input name="name" maxlength="150" required value="' . $v_($o, $r, 'name') . '">') . '</div><div>' . $lf_('Type', $sel . '</select>') . '</div>'
        . '<div>' . $lf_('Services', '<input name="services" maxlength="255" value="' . $v_($o, $r, 'services') . '">') . '</div><div>' . $lf_('Contact person', '<input name="contact_person" maxlength="120" value="' . $v_($o, $r, 'contact_person') . '">') . '</div><div>' . $lf_('Contact number', '<input name="contact_number" maxlength="60" value="' . $v_($o, $r, 'contact_number') . '">') . '</div>'
        . '<div>' . $lf_('Bank account', '<input name="bank_account" maxlength="255" autocomplete="off"' . ($isEdit ? ' placeholder="Leave blank to keep the saved account"' : '') . '>') . '</div>'
        . ($isEdit ? '<div class="pmmd-checks pmmd-wide"><label><input type="checkbox" name="bank_clear" value="1"> Remove the saved bank account</label></div>' : '')
        . '<div class="pmmd-wide">' . $lf_('Remarks', '<textarea name="remarks" maxlength="2000">' . $v_($o, $r, 'remarks') . '</textarea>') . '</div></div>';
};
// Searchable branch picker: radio chips in groups. $required = Add/Edit form; otherwise the list filter (adds an "All branches" chip, submits on pick).
$branchPick_ = function (array $groups, string $sel, string $cls, bool $required) {
    $n = array_sum(array_map('count', $groups));
    $chip = fn($v, $label, $extra = '') => '<label class="pmmd-bchip"' . $extra . '><input type="radio" name="branch" value="' . h($v) . '"' . ($required ? ' required' : ' data-pmmd-autosubmit') . ($sel === (string)$v ? ' checked' : '') . '><span>' . h($label) . '</span></label>';
    echo '<fieldset class="pmmd-bpick ' . $cls . '" data-pmmd-bpick><legend class="pmmd-bleg">Branch</legend><div class="pmmd-bbar"><div class="pmmd-bsearchbox"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 13l5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
        . '<input type="search" class="pmmd-bsearch" placeholder="Search branch code" aria-label="Search branch code" autocomplete="off" data-pmmd-bsearch><button type="button" class="pmmd-bclear" aria-label="Clear search" data-pmmd-bclear hidden>&times;</button></div>'
        . '<span class="pmmd-bcount" role="status" aria-live="polite" data-pmmd-bcount data-total="' . $n . '">' . $n . ' branches</span></div>';
    if (!$required) echo '<div class="pmmd-bchips pmmd-ball">' . $chip('', 'All branches') . '</div>';
    foreach ($groups as $gName => $gList) {
        if (!$gList) continue;
        echo '<div class="pmmd-bgroup" data-pmmd-bgroup><span class="pmmd-bgname">' . h($gName) . ' <b data-pmmd-bgn>' . count($gList) . '</b></span><div class="pmmd-bchips">';
        foreach ($gList as $x) echo $chip($x, $x, ' data-pmmd-bc');
        echo '</div></div>';
    }
    echo '<p class="pmmd-empty" data-pmmd-bnone hidden>No branch matches.</p></fieldset>';
};
$showcaseForm_ = function (array $o, array $r) use ($v_, $branches, $branchGroups, $suppliers, $branchPick_, $lf_) {
    $b = (string)($o['branch'] ?? $r['branch'] ?? ''); $sid = (int)($o['supplier_id'] ?? $r['supplier_id'] ?? 0);
    if ($b !== '' && !in_array($b, $branches, true)) $branchGroups['Other'][] = $b; // a saved branch that left the catalog stays selectable
    echo '<div class="pmmd-fields">';
    foreach (['width_cm' => 'Width (cm)', 'depth_cm' => 'Depth (cm)', 'height_cm' => 'Height (cm)'] as $k => $l) echo '<div>' . $lf_($l, '<input type="number" name="' . $k . '" min="0.1" max="9999" step="0.1" required value="' . $v_($o, $r, $k) . '">') . '</div>';
    $sup = '<select name="supplier_id"><option value="0">None</option>';
    foreach ($suppliers as $s) $sup .= '<option value="' . (int)$s['id'] . '"' . ($sid === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    echo '<div>' . $lf_('Supplier', $sup . '</select>') . '</div>';
    $branchPick_($branchGroups, $b, 'pmmd-wide', true);
    echo '<div class="pmmd-wide">' . $lf_('Remarks', '<input name="remarks" maxlength="2000" value="' . $v_($o, $r, 'remarks') . '">') . '</div></div>';
};
// Timeline of showcase entries (newest first). Read-only, also used by the QR card.
$entries_ = function (array $list) {
    if (!$list) { echo '<div class="pmmd-empty"><b>No entries yet</b><br>Defects and remarks will show here as a history.</div>'; return; }
    echo '<div class="pmmd-tl">';
    foreach ($list as $e) { $d = $e['entry_type'] === 'DEFECT'; echo '<div class="pmmd-ti' . ($d ? ' pmmd-ti-out' : '') . '"><div class="pmmd-ti-h"><b>' . ($d ? 'Defect' : 'Remark') . '</b><span class="pmmd-muted">' . h(date('M j, Y g:i A', strtotime((string)$e['created_at']))) . '</span></div><p>' . h($e['details']) . '</p><small>' . h($e['created_by_name']) . '</small></div>'; }
    echo '</div>';
};
$defBadge_ = fn($n) => '<span class="pmmd-badge ' . ($n ? 'pmmd-defect' : 'pmmd-ok') . '">' . ($n ? $n . ' defect' . ($n > 1 ? 's' : '') : 'No defects') . '</span>';
$dims_ = fn($s) => '<div class="pmmd-dims">' . implode('', array_map(fn($k, $l) => '<div><span>' . $l . '</span><b>' . h(rtrim(rtrim(number_format((float)$s[$k], 1, '.', ''), '0'), '.')) . '</b></div>', ['width_cm', 'depth_cm', 'height_cm'], ['Width', 'Depth', 'Height'])) . '</div>';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PMMD Tracking | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
<link rel="stylesheet" href="assets/charges_overview.css?v=2.689">
<link rel="stylesheet" href="assets/charges_graph_options.css?v=2.689">
<link rel="stylesheet" href="assets/audit_directory.css?v=2.736">
<link rel="stylesheet" href="assets/pmmd_tracking.css?v=<?= $ver_ ?>">
</head><body class="pmmd-body">
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main"><div class="pmmd-page">

<?php if ($readOnlyCard): $nd = count(array_filter($showcase['entries'] ?? [], fn($e) => $e['entry_type'] === 'DEFECT')); ?>
<div class="pmmd-phone">
    <div class="pmmd-phone-top"><div><span class="pmmd-muted">Showcase</span><h1><?= h($showcase['code']) ?></h1></div><?= $defBadge_($nd) ?></div>
    <section class="pmmd-soft-card"><span class="pmmd-lbl">Dimension (cm)</span><?= $dims_($showcase) ?></section>
    <div class="pmmd-two">
        <section class="card pmmd-card"><span class="pmmd-lbl">Branch</span><b><?= h($showcase['branch']) ?></b></section>
        <section class="card pmmd-card"><span class="pmmd-lbl">Supplier</span><b><?= h($showcase['supplier_name'] ?: '-') ?></b></section>
    </div>
    <section class="card pmmd-card"><span class="pmmd-lbl">Defects and remarks</span><?php $entries_($showcase['entries'] ?? []); ?></section>
    <p class="pmmd-muted pmmd-center">Read-only card opened from the showcase QR.</p>
</div>

<?php else: ?>
<?php ob_start(); if ($flash): ?><p class="pmmd-flash <?= h($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= h($flash['msg']) ?></p><?php endif; $flashHtml = ob_get_clean(); ?>
<?php if ($id && $notFound): ?>
    <a class="pmmd-back" href="<?= h(pmmd_url($tab)) ?>">&lsaquo; Back to <?= h($tabs[$tab]) ?></a>
    <?= $flashHtml ?>
    <p class="pmmd-empty">This record was not found. It may have been removed.</p>

<?php elseif ($tab === 'materials'): ?>
<?php if ($id): $o = $f_('material_save', 'material_id', $id); $arch = !empty($material['is_archived']); $mv = (string)($_GET['move'] ?? ''); $cur = (int)$material['current_qty']; $low = $low_($material); ?>
    <a class="pmmd-back" href="<?= h(pmmd_url('materials')) ?>">&lsaquo; Back to Materials Inventory</a>
    <?php $head_('Item detail', 'Purchases, usage and remarks of one item'); ?>
    <?= $flashHtml ?>
    <section class="card pmmd-card pmmd-hero">
        <span class="pmmd-ic pmmd-ic-lg" aria-hidden="true"><?= $ico_('box') ?></span>
        <div class="pmmd-hero-name"><h2><?= h($material['item_name']) ?></h2><p class="pmmd-muted">Brand <?= h($material['brand'] ?: 'No brand') ?> &middot; last bought <?= $dt_($material['last_bought']) ?></p>
            <div class="pmmd-actions"><span class="pmmd-badge <?= $low ? 'pmmd-warn' : 'pmmd-ok' ?>"><?= $low ? 'Low stock' : 'In stock' ?></span><?= $arch ? '<span class="pmmd-badge">Archived</span>' : '' ?>
            <button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-edit" aria-expanded="<?= $o ? 'true' : 'false' ?>">Edit item</button><?= $archiveForm_('material', $id, $arch, 'materials') . $delBtn_('material') ?></div></div>
        <div class="pmmd-stats"><div><span>Bought</span><b><?= (int)$material['bought'] ?></b></div><div><span>Used</span><b><?= (int)$material['used'] ?></b></div><div><span>Current qty</span><b class="pmmd-blue"><?= $cur ?></b></div></div>
    </section>
    <?= $delForm_('material', ['item', 'items'], 'materials', [$id, $material['item_name']]) ?>
    <section class="card pmmd-card" id="pm-edit"<?= $o ? '' : ' hidden' ?>><h2>Edit item</h2>
        <form method="post"><?= $act_('material_save') . $ret_('materials', $id) ?><input type="hidden" name="material_id" value="<?= $id ?>">
            <div class="pmmd-fields">
                <div><label for="pm-mi">Item</label><input id="pm-mi" name="item_name" maxlength="150" required value="<?= $v_($o, $material, 'item_name') ?>"></div>
                <div><label for="pm-mb">Brand</label><input id="pm-mb" name="brand" maxlength="120" value="<?= $v_($o, $material, 'brand') ?>"></div>
                <div><label for="pm-mm">Low-stock minimum</label><input id="pm-mm" type="number" name="min_qty" min="0" max="1000000" value="<?= $v_($o, $material, 'min_qty', 3) ?>"></div>
                <div class="pmmd-wide"><label for="pm-mr">Remarks</label><textarea id="pm-mr" name="remarks" maxlength="2000"><?= $v_($o, $material, 'remarks') ?></textarea></div>
            </div><div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save item</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-edit">Cancel</button></div>
        </form>
    </section>
    <div class="pmmd-detail">
        <section class="card pmmd-card"><div class="pmmd-row"><h2>Activity</h2>
            <div class="pmmd-chips" role="group" aria-label="Activity filter"><?php foreach (['' => 'All', 'IN' => 'Stock in', 'OUT' => 'Usage'] as $k => $l) echo $chip_(pmmd_url('materials', $id, $k ? ['move' => $k] : []), $l, $mv === $k); ?></div></div>
            <?php if (!$moves): ?><p class="pmmd-empty">Nothing to show for this filter.</p><?php else: ?><div class="pmmd-tl">
            <?php foreach ($moves as $m): $out = $m['move_type'] === 'OUT'; $q = (int)$m['qty']; ?>
                <div class="pmmd-ti<?= $out ? ' pmmd-ti-out' : '' ?>"><div class="pmmd-ti-h"><?php if ($out): ?><b>Used <?= $q ?> <?= $q === 1 ? 'pc' : 'pcs' ?></b><?php if ($m['location_name']): ?><span class="pmmd-badge"><?= h($m['location_name']) ?></span><?php endif; ?><?php if ($m['personnel_name']): ?><span class="pmmd-badge"><?= h($m['personnel_name']) ?></span><?php endif; ?>
                    <?php else: ?><b>Stock in +<?= $q ?></b><span class="pmmd-badge pmmd-ok">Purchase</span><?php endif; ?></div>
                    <p class="pmmd-muted"><?= $m['remarks'] !== null && $m['remarks'] !== '' ? h($m['remarks']) . ' &middot; ' : ($out ? 'No remarks &middot; ' : '') ?><?= $dt_($m['move_date']) ?><?= $m['created_by_name'] ? ' &middot; by ' . h($m['created_by_name']) : '' ?></p></div>
            <?php endforeach; ?></div><?php if (count($moves) >= 300): ?><p class="pmmd-muted pmmd-gap">Showing the latest 300 entries.</p><?php endif; endif; ?>
        </section>
        <div class="pmmd-side">
            <section class="card pmmd-card" id="log"><h2>Log usage</h2>
                <?php $o = $f_('stock_out', 'material_id', $id); $who = (string)($o['personnel'] ?? ''); $uq = max(1, (int)($o['qty'] ?? 1)); ?>
                <?php if ($arch): ?><p class="pmmd-empty">Archived items cannot be used. Restore the item first.</p>
                <?php elseif (!$locations): ?><p class="pmmd-empty"><b>No location yet</b><br>Add a location before logging usage.</p>
                <p class="pmmd-gap"><a class="btn btn-primary" href="<?= h(pmmd_url('materials') . '#pm-locs') ?>">Add location</a></p>
                <?php else: ?>
                <form method="post"><?= $act_('stock_out') . $ret_('materials', $id) ?><input type="hidden" name="material_id" value="<?= $id ?>">
                    <div class="pmmd-fields">
                        <div class="pmmd-wide"><label for="pm-uq">Qty used</label><div class="pmmd-step"><button type="button" data-step="-1" aria-label="Less">&minus;</button><input id="pm-uq" type="number" name="qty" min="1" max="<?= $cur ?: 1 ?>" required value="<?= $uq ?>" data-pmmd-qty="<?= $cur ?>"><button type="button" data-step="1" aria-label="More">+</button></div></div>
                        <div class="pmmd-wide"><label for="pm-ur">Remarks</label><textarea id="pm-ur" name="remarks" maxlength="2000" placeholder="What was it used for?"><?= h($o['remarks'] ?? '') ?></textarea></div>
                        <div><label for="pm-ul">Location</label><select id="pm-ul" name="location_id" required><option value="">Choose location</option><?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)($o['location_id'] ?? 0) === (int)$l['id'] ? ' selected' : '' ?>><?= h($l['name']) ?></option><?php endforeach; ?></select></div>
                        <div><label for="pm-up">Personnel</label><select id="pm-up" name="personnel" data-pmmd-personnel required><option value="">Choose person</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"<?= $who === (string)$u['id'] ? ' selected' : '' ?>><?= h($u['full_name']) ?></option><?php endforeach; ?><option value="other"<?= $who === 'other' ? ' selected' : '' ?>>Other</option></select></div>
                        <div data-pmmd-other<?= $who === 'other' ? '' : ' hidden' ?>><label for="pm-uo">Name (other)</label><input id="pm-uo" name="personnel_other" maxlength="120" value="<?= h($o['personnel_other'] ?? '') ?>"></div>
                        <div><label for="pm-ud">Date used</label><input id="pm-ud" type="date" name="move_date" required value="<?= h($o['move_date'] ?? date('Y-m-d')) ?>"></div>
                    </div>
                    <div class="pmmd-after"><span>After saving, current qty</span><b data-pmmd-after><?= $cur ?> &rarr; <?= $cur - $uq ?></b></div>
                    <p class="pmmd-err" data-pmmd-qty-err<?= $uq > $cur ? '' : ' hidden' ?>><?= $cur ? 'Only ' . $cur . ' left in stock. Lower the qty used.' : 'Nothing left in stock. Add stock in first.' ?></p>
                    <button class="btn btn-primary" type="submit">Save usage</button>
                </form><?php endif; ?></section>
            <section class="card pmmd-card"><h2>Add stock in</h2>
                <?php $o = $f_('stock_in', 'material_id', $id); ?>
                <?php if ($arch): ?><p class="pmmd-empty">Archived items cannot receive stock. Restore the item first.</p><?php else: ?>
                <form method="post"><?= $act_('stock_in') . $ret_('materials', $id) ?><input type="hidden" name="material_id" value="<?= $id ?>">
                    <div class="pmmd-fields">
                        <div><label for="pm-sq">Qty bought</label><input id="pm-sq" type="number" name="qty" min="1" max="1000000" required placeholder="0" value="<?= h($o['qty'] ?? '') ?>"></div>
                        <div><label for="pm-sd">Date bought</label><input id="pm-sd" type="date" name="move_date" required value="<?= h($o['move_date'] ?? date('Y-m-d')) ?>"></div>
                        <div class="pmmd-wide"><label for="pm-sr">Remarks</label><input id="pm-sr" name="remarks" maxlength="2000" value="<?= h($o['remarks'] ?? '') ?>"></div>
                    </div><button class="btn btn-light" type="submit">Add stock in</button>
                </form><?php endif; ?></section>
        </div>
    </div>
    <?php $history_(); ?>
<?php else: $o = $f_('material_save', 'material_id', 0); $lo0 = $f_('location_save', 'location_id', 0); $locOpen = ($old['action'] ?? '') === 'location_save';
    $mf_ = fn(array $x) => pmmd_url('materials', 0, array_filter($x + ['q' => $q, 'location_id' => $fLocation ?: '', 'personnel' => $fPerson, 'status' => $fStatus === 'all' ? '' : $fStatus, 'archived' => $showArchived ? 1 : ''], fn($v) => $v !== '' && $v !== null)); ?>
    <?php $head_('Materials Inventory', 'Everything PMMD has in stock, with the current quantity',
        '<button class="btn btn-light" type="button" data-pmmd-toggle="pm-locs" aria-expanded="' . ($locOpen ? 'true' : 'false') . '">Locations <span class="pmmd-count">' . count($locations) . '</span></button>'
        . '<button class="btn btn-primary" type="button" data-pmmd-toggle="pm-add" aria-expanded="' . ($o ? 'true' : 'false') . '">+ Add item</button>'); ?>
    <?= $flashHtml ?>
    <div class="pmmd-kpis"><?= $kpi_('box', 'Items', (int)$materialKpis['items']) . $kpi_('down', 'Total bought', (int)$materialKpis['bought']) . $kpi_('check', 'Total used', (int)$materialKpis['used']) . $kpi_('alert', 'Low stock', (int)$materialKpis['low'], 'pmmd-ic-warn') ?></div>
    <section class="card pmmd-card" id="pm-locs"<?= $locOpen ? '' : ' hidden' ?>>
        <div class="pmmd-row"><div><h2>Locations</h2><p class="pmmd-muted">Where materials are used: <?= count($locations) ?> active, <?= count($locationsAll) - count($locations) ?> archived. Archived locations stay on old usage records.</p></div><button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-locs">Close</button></div>
        <?php if (!$locationsAll): ?><p class="pmmd-empty">No locations yet. Add the first one below.</p><?php else: ?><?= $delForm_('location', ['location', 'locations'], 'materials') ?><div class="pmmd-locs">
        <?php foreach ($locationsAll as $l): $lid = (int)$l['id']; $lo = $f_('location_save', 'location_id', $lid); $la = !empty($l['is_archived']); ?>
            <div class="pmmd-loc<?= $la ? ' is-archived' : '' ?>"><?= $canDel_ ? '<input type="checkbox" form="pm-del-location" name="ids[]" value="' . $lid . '" data-name="' . h($l['name']) . '" aria-label="Select location ' . h($l['name']) . '">' : '' ?><span><?= h($l['name']) ?><?= $la ? ' <small>(archived)</small>' : '' ?></span>
                <button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-loc-<?= $lid ?>" aria-expanded="<?= $lo ? 'true' : 'false' ?>" aria-label="Edit <?= h($l['name']) ?>">Edit</button><?= $archiveForm_('location', $lid, $la, 'materials') ?>
                <form method="post" class="pmmd-inline" id="pm-loc-<?= $lid ?>"<?= $lo ? '' : ' hidden' ?>><?= $act_('location_save') . $ret_('materials') ?><input type="hidden" name="location_id" value="<?= $lid ?>"><input name="name" maxlength="120" required aria-label="Location name" value="<?= h($lo['name'] ?? $l['name']) ?>"><button class="btn btn-primary pmmd-sm" type="submit">Save</button></form></div>
        <?php endforeach; ?></div><?php endif; ?>
        <form method="post" class="pmmd-inline pmmd-loc-add"><?= $act_('location_save') . $ret_('materials') ?><input type="hidden" name="location_id" value="0"><input name="name" maxlength="120" required placeholder="New location name" aria-label="New location name" value="<?= h($lo0['name'] ?? '') ?>"><button class="btn btn-primary pmmd-sm" type="submit">Add location</button></form>
    </section>
    <section class="card pmmd-card" id="pm-add"<?= $o ? '' : ' hidden' ?>><h2>Add item</h2>
        <form method="post"><?= $act_('material_save') . $ret_('materials') ?><input type="hidden" name="material_id" value="0">
            <div class="pmmd-fields">
                <div><label for="pm-ai">Item</label><input id="pm-ai" name="item_name" maxlength="150" required placeholder="e.g. Masking tape" value="<?= h($o['item_name'] ?? '') ?>"></div>
                <div><label for="pm-ab">Brand</label><input id="pm-ab" name="brand" maxlength="120" placeholder="e.g. 3M" value="<?= h($o['brand'] ?? '') ?>"></div>
                <div><label for="pm-aq">Qty bought</label><input id="pm-aq" type="number" name="qty" min="0" max="1000000" placeholder="0" value="<?= h($o['qty'] ?? '') ?>"></div>
                <div><label for="pm-am">Low-stock minimum</label><input id="pm-am" type="number" name="min_qty" min="0" max="1000000" value="<?= h($o['min_qty'] ?? 3) ?>"></div>
                <div><label for="pm-ad">Date bought</label><input id="pm-ad" type="date" name="move_date" value="<?= h($o['move_date'] ?? date('Y-m-d')) ?>"></div>
                <div class="pmmd-wide"><label for="pm-ar">Remarks</label><input id="pm-ar" name="remarks" maxlength="2000" value="<?= h($o['remarks'] ?? '') ?>"></div>
            </div><div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save item</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-add">Cancel</button></div></form>
    </section>
    <section class="card pmmd-card">
        <form method="get" class="pmmd-filters"><input type="hidden" name="tab" value="materials"><?php if ($fStatus !== 'all'): ?><input type="hidden" name="status" value="<?= h($fStatus) ?>"><?php endif; ?>
            <div class="pmmd-f-search"><label for="pm-q">Search</label><input id="pm-q" type="search" name="q" value="<?= h($q) ?>" placeholder="Search item or brand"></div>
            <div><label for="pm-fl">Used at location</label><select id="pm-fl" name="location_id" data-pmmd-autosubmit><option value="">All locations</option><?php foreach ($locationsAll as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $fLocation === (int)$l['id'] ? ' selected' : '' ?>><?= h($l['name']) ?></option><?php endforeach; ?></select></div>
            <div><label for="pm-fp">Personnel</label><select id="pm-fp" name="personnel" data-pmmd-autosubmit><option value="">All personnel</option><?php foreach ($personnelUsed as $pn): ?><option value="<?= h($pn) ?>"<?= $fPerson === (string)$pn ? ' selected' : '' ?>><?= h($pn) ?></option><?php endforeach; ?></select></div>
            <label class="pmmd-check"><input type="checkbox" name="archived" value="1"<?= $showArchived ? ' checked' : '' ?> data-pmmd-autosubmit> Archived only</label>
            <button class="btn btn-light" type="submit">Apply</button>
        </form>
        <div class="pmmd-row"><div class="pmmd-chips" role="group" aria-label="Stock status"><?= $chip_($mf_(['status' => '']), 'All', $fStatus === 'all') . $chip_($mf_(['status' => 'in']), 'In stock', $fStatus === 'in') . $chip_($mf_(['status' => 'low']), 'Low stock', $fStatus === 'low') ?></div><span class="pmmd-muted"><?= count($materials) ?> item<?= count($materials) === 1 ? '' : 's' ?></span></div>
        <?php if (!$materials): ?><p class="pmmd-empty"><?= $fLocation ? 'No usage is logged at that location for these filters. "Used at location" only lists items that were used there.' : (($q !== '' || $fPerson !== '' || $fStatus !== 'all') ? 'No items match. Try clearing the filters.' : ($showArchived ? 'No archived items.' : 'No items yet. Use Add item to start.')) ?></p><?php else: ?>
        <?= $delForm_('material', ['item', 'items'], 'materials') ?>
        <table class="pmmd-tbl"><colgroup><?= $delCol_ ?><col style="width:<?= $canDel_ ? 19 : 24 ?>%"><col style="width:12%"><col><col><col><col style="width:13%"><col style="width:11%"><col style="width:13%"></colgroup>
        <thead><tr><?= $delTh_ ?><th>Item</th><th>Stock level</th><th class="pmmd-num">Current qty</th><th class="pmmd-num">Bought</th><th class="pmmd-num">Used</th><th>Last bought</th><th>Status</th><th><span class="pmmd-sr">Action</span></th></tr></thead><tbody>
        <?php foreach ($materials as $m): $lw = $low_($m); $pct = max(0, min(100, (int)round((int)$m['current_qty'] / max(2 * (int)$m['min_qty'], 1) * 100))); $bt = (int)$m['bought']; ?><tr><?= $delBox_('material', $m['id'], $m['item_name']) ?>
            <td data-label="Item"><a href="<?= h(pmmd_url('materials', $m['id'])) ?>"><?= h($m['item_name']) ?></a><small class="pmmd-muted"><?= h($m['brand'] ?: 'No brand') ?></small><?= !empty($m['is_archived']) ? ' <span class="pmmd-badge">Archived</span>' : '' ?></td>
            <td data-label="Stock level"><span class="pmmd-meter<?= $lw ? ' is-low' : '' ?>" role="img" aria-label="<?= (int)$m['current_qty'] ?> in stock, minimum <?= (int)$m['min_qty'] ?>"><i style="width:<?= $pct ?>%"></i></span></td>
            <td data-label="Current qty" class="pmmd-num"><b><?= (int)$m['current_qty'] ?></b></td><td data-label="Bought" class="pmmd-num"><?= $bt ?></td><td data-label="Used" class="pmmd-num"><?= (int)$m['used'] ?></td>
            <td data-label="Last bought"><?= $dt_($m['last_bought']) ?></td>
            <td data-label="Status"><span class="pmmd-badge <?= $lw ? 'pmmd-warn' : 'pmmd-ok' ?>"><?= $lw ? 'Low stock' : 'In stock' ?></span></td>
            <td data-label="Action"><?php if (!empty($m['is_archived'])): ?><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('materials', $m['id'])) ?>">Open</a><?php else: ?><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('materials', $m['id'])) ?>#log">Log usage</a><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
<?php endif; ?>

<?php elseif ($tab === 'projects'): ?>
<?php if ($id): $o = $f_('project_save', 'project_id', $id); $arch = !empty($project['is_archived']); $have = array_map('intval', $project['supplier_ids'] ?? []); ?>
    <a class="pmmd-back" href="<?= h(pmmd_url('projects')) ?>">&lsaquo; Back to Projects</a>
    <?php $head_('Project detail', 'Contractor, suppliers and documents of one project'); ?>
    <?= $flashHtml ?>
    <section class="card pmmd-card">
        <div class="pmmd-row pmmd-top"><span class="pmmd-ic" aria-hidden="true"><?= $ico_('project') ?></span><div class="pmmd-grow"><h2><?= h($project['name']) ?> <?= $arch ? '<span class="pmmd-badge">Archived</span>' : '' ?></h2><p class="pmmd-muted"><?= h($project['description'] ?: 'No description') ?> &middot; <?= h($project['location_text'] ?: 'No location') ?></p></div>
            <div class="pmmd-actions"><button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-edit" aria-expanded="<?= $o ? 'true' : 'false' ?>">Edit project</button><?= $archiveForm_('project', $id, $arch, 'projects') . $delBtn_('project') ?></div></div>
        <div class="pmmd-links">
            <form method="post" class="pmmd-link-con"><?= $act_('project_link') . $ret_('projects', $id) ?><input type="hidden" name="project_id" value="<?= $id ?>"><input type="hidden" name="op" value="contractor">
                <label for="pm-pc">Contractor</label><div class="pmmd-inline"><select id="pm-pc" name="partner_id" data-pmmd-autosubmit<?= $arch ? ' disabled' : '' ?>><option value="0">None</option><?php foreach ($contractors as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$project['contractor_id'] === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?></select><button class="btn btn-light pmmd-sm" type="submit"<?= $arch ? ' disabled' : '' ?>>Save</button></div><?php if ($arch): ?><p class="pmmd-muted pmmd-gap">Archived. Restore this project to change its contractor or suppliers.</p><?php endif; ?></form>
            <div class="pmmd-link-sup"><span class="pmmd-lbl">Suppliers</span><div class="pmmd-actions">
                <?php foreach ($project['suppliers'] ?? [] as $s): ?><form method="post" class="pmmd-supchip"><?= $act_('project_link') . $ret_('projects', $id) ?><input type="hidden" name="project_id" value="<?= $id ?>"><input type="hidden" name="op" value="supplier_remove"><input type="hidden" name="partner_id" value="<?= (int)$s['id'] ?>"><span><?= h($s['name']) ?></span><button type="submit" aria-label="Remove <?= h($s['name']) ?>"<?= $arch ? ' disabled' : '' ?>>&times;</button></form><?php endforeach; ?>
                <?php if (empty($project['suppliers'])): ?><span class="pmmd-muted">No suppliers yet</span><?php endif; ?>
                <?php $left = array_filter($suppliers, fn($s) => !in_array((int)$s['id'], $have, true)); if ($left && !$arch): ?>
                <form method="post" class="pmmd-inline"><?= $act_('project_link') . $ret_('projects', $id) ?><input type="hidden" name="project_id" value="<?= $id ?>"><input type="hidden" name="op" value="supplier_add">
                    <select name="partner_id" required aria-label="Add supplier"><option value="">Add supplier...</option><?php foreach ($left as $s): ?><option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?></option><?php endforeach; ?></select><button class="btn btn-light pmmd-sm" type="submit">Add</button></form><?php endif; ?>
            </div></div>
        </div>
        <div class="pmmd-g3"><?php $fileBox_('INVOICE', 'Invoices', 'PROJECT', $id, $files, 'projects', $arch); $fileBox_('BOQ', 'BOQ', 'PROJECT', $id, $files, 'projects', $arch); $fileBox_('PLAN', 'Plans', 'PROJECT', $id, $files, 'projects', $arch); ?></div>
    </section>
    <?= $delForm_('project', ['project', 'projects'], 'projects', [$id, $project['name']]) ?>
    <section class="card pmmd-card" id="pm-edit"<?= $o ? '' : ' hidden' ?>><h2>Edit project</h2>
        <form method="post"><?= $act_('project_save') . $ret_('projects', $id) ?><input type="hidden" name="project_id" value="<?= $id ?>"><?php $projForm_($o, $project); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save project</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-edit">Cancel</button></div></form>
    </section>
    <?php $history_(); ?>
<?php else: $o = $f_('project_save', 'project_id', 0); $cf = (int)($_GET['contractor_id'] ?? 0); ?>
    <?php $head_('Projects', 'Contractor, suppliers and documents of each PMMD project', '<button class="btn btn-primary" type="button" data-pmmd-toggle="pm-add" aria-expanded="' . ($o ? 'true' : 'false') . '">+ Add project</button>'); ?>
    <?= $flashHtml ?>
    <div class="pmmd-kpis"><?= $kpi_('project', 'Projects', (int)$projectKpis['projects']) . $kpi_('users', 'Contractors', (int)$projectKpis['contractors']) . $kpi_('truck', 'Suppliers', (int)$projectKpis['suppliers']) . $kpi_('clip', 'Files attached', (int)$projectKpis['files']) ?></div>
    <section class="card pmmd-card" id="pm-add"<?= $o ? '' : ' hidden' ?>><h2>Add project</h2>
        <form method="post"><?= $act_('project_save') . $ret_('projects') ?><input type="hidden" name="project_id" value="0"><?php $projForm_($o, []); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save project</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-add">Cancel</button></div></form>
    </section>
    <section class="card pmmd-card">
        <form method="get" class="pmmd-filters"><input type="hidden" name="tab" value="projects">
            <div class="pmmd-f-search"><label for="pm-q">Search</label><input id="pm-q" type="search" name="q" value="<?= h($q) ?>" placeholder="Search project"></div>
            <div><label for="pm-cf">Contractor</label><select id="pm-cf" name="contractor_id" data-pmmd-autosubmit><option value="0">All contractors</option><?php foreach ($contractors as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $cf === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?></select></div>
            <label class="pmmd-check"><input type="checkbox" name="archived" value="1"<?= $showArchived ? ' checked' : '' ?> data-pmmd-autosubmit> Archived only</label>
            <button class="btn btn-light" type="submit">Apply</button><span class="pmmd-muted pmmd-end"><?= count($projects) ?> project<?= count($projects) === 1 ? '' : 's' ?></span>
        </form>
        <?php if (!$projects): ?><p class="pmmd-empty"><?= ($q !== '' || $cf) ? 'No projects match.' : ($showArchived ? 'No archived projects.' : 'No projects yet. Use Add project to start.') ?></p><?php else: ?>
        <?= $delForm_('project', ['project', 'projects'], 'projects') ?>
        <table class="pmmd-tbl"><colgroup><?= $delCol_ ?><col style="width:26%"><col style="width:16%"><col style="width:16%"><col><col style="width:10%"><col style="width:10%"></colgroup>
        <thead><tr><?= $delTh_ ?><th>Project</th><th>Location</th><th>Contractor</th><th>Suppliers</th><th>Files</th><th><span class="pmmd-sr">Action</span></th></tr></thead><tbody>
        <?php foreach ($projects as $p): ?><tr><?= $delBox_('project', $p['id'], $p['name']) ?><td data-label="Project"><a href="<?= h(pmmd_url('projects', $p['id'])) ?>"><?= h($p['name']) ?></a><small class="pmmd-muted pmmd-clip"><?= h($p['description'] ?? '') ?></small><?= !empty($p['is_archived']) ? ' <span class="pmmd-badge">Archived</span>' : '' ?></td>
            <td data-label="Location"><?= h($p['location_text'] ?: '-') ?></td><td data-label="Contractor"><?= h($p['contractor_name'] ?: '-') ?></td>
            <td data-label="Suppliers"><span class="pmmd-badges"><?php foreach ($p['supplier_names'] ?? [] as $sn): ?><span class="pmmd-badge"><?= h($sn) ?></span><?php endforeach; ?><?= empty($p['supplier_names']) ? '<span class="pmmd-muted">None</span>' : '' ?></span></td>
            <td data-label="Files"><span class="pmmd-badge pmmd-blue-badge"><?= (int)$p['file_count'] ?> file<?= (int)$p['file_count'] === 1 ? '' : 's' ?></span></td>
            <td data-label="Action"><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('projects', $p['id'])) ?>">Open</a></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
<?php endif; ?>

<?php elseif ($tab === 'partners'): $types_ = ['CONTRACTOR' => 'Contractor', 'SUPPLIER' => 'Supplier', 'BOTH' => 'Contractor and supplier']; ?>
<?php if ($id): $o = $f_('partner_save', 'partner_id', $id); $arch = !empty($partner['is_archived']); ?>
    <a class="pmmd-back" href="<?= h(pmmd_url('partners')) ?>">&lsaquo; Back to Contractors &amp; Suppliers</a>
    <?php $head_('Contractor / supplier', 'Contact, bank account, projects and company profile'); ?>
    <?= $flashHtml ?>
    <section class="card pmmd-card">
        <div class="pmmd-row pmmd-top"><span class="pmmd-av pmmd-av-lg" aria-hidden="true"><?= $initials_($partner['name']) ?></span><div class="pmmd-grow"><h2><?= h($partner['name']) ?></h2><p class="pmmd-muted"><?= h($partner['services'] ?: 'No services listed') ?></p></div>
            <div class="pmmd-actions"><span class="pmmd-badge pmmd-blue-badge"><?= h($types_[$partner['partner_type']] ?? $partner['partner_type']) ?></span><?= $arch ? '<span class="pmmd-badge">Archived</span>' : '' ?><button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-edit" aria-expanded="<?= $o ? 'true' : 'false' ?>">Edit</button><?= $archiveForm_('partner', $id, $arch, 'partners') . $delBtn_('partner') ?></div></div>
        <div class="pmmd-g3">
            <div><span class="pmmd-lbl">Contact person</span><p class="pmmd-val"><?= h($partner['contact_person'] ?: 'Not added yet') ?></p>
                <span class="pmmd-lbl">Contact number</span><p class="pmmd-val"><?= h($partner['contact_number'] ?: 'Not added yet') ?></p>
                <span class="pmmd-lbl">Bank account</span>
                <?php if (($partner['bank_masked'] ?? '') === ''): ?><p class="pmmd-val pmmd-muted">Not added yet</p>
                <?php elseif ($bankRevealed): ?><div class="pmmd-inline"><span class="pmmd-val"><?= h($partner['bank_account']) ?></span><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('partners', $id)) ?>">Hide</a></div>
                <?php else: ?><form method="post" class="pmmd-inline"><?= $act_('bank_reveal') . $ret_('partners', $id) ?><input type="hidden" name="partner_id" value="<?= $id ?>"><span class="pmmd-val"><?= h($partner['bank_masked']) ?></span><button class="btn btn-light pmmd-sm" type="submit">Show</button></form><?php endif; ?>
            </div>
            <div><span class="pmmd-lbl">Projects (linked automatically)</span>
                <div class="pmmd-badges"><?php foreach ($links['projects'] as $x): ?><a class="pmmd-badge pmmd-blue-badge" href="<?= h(pmmd_url('projects', $x['id'])) ?>"><?= h($x['name']) ?></a><?php endforeach; ?><?= $links['projects'] ? '' : '<span class="pmmd-muted">No projects yet</span>' ?></div>
                <?php if ($links['showcases']): ?><span class="pmmd-lbl pmmd-gap">Showcases supplied</span><div class="pmmd-badges"><?php foreach ($links['showcases'] as $x): ?><a class="pmmd-badge" href="<?= h(pmmd_url('showcases', $x['id'])) ?>"><?= h($x['code']) ?> &middot; <?= h($x['branch']) ?></a><?php endforeach; ?></div><?php endif; ?>
                <?php $or = $f_('partner_save', 'partner_id', $id); ?>
                <form method="post" class="pmmd-gap"><?= $act_('partner_save') . $ret_('partners', $id) ?><input type="hidden" name="partner_id" value="<?= $id ?>">
                    <?php foreach (['name', 'partner_type', 'services', 'contact_person', 'contact_number'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= h($partner[$k] ?? '') ?>"><?php endforeach; ?><input type="hidden" name="bank_account" value="">
                    <label class="pmmd-lbl" for="pm-rem">Remarks</label><textarea id="pm-rem" name="remarks" maxlength="2000" placeholder="Type remarks here."><?= $v_($or, $partner, 'remarks') ?></textarea>
                    <button class="btn btn-light pmmd-sm" type="submit">Save remarks</button></form>
            </div>
            <?php $fileBox_('PROFILE', 'Company profile', 'PARTNER', $id, $files, 'partners', $arch); ?>
        </div>
    </section>
    <?= $delForm_('partner', ['record', 'records'], 'partners', [$id, $partner['name']]) ?>
    <section class="card pmmd-card" id="pm-edit"<?= $o ? '' : ' hidden' ?>><h2>Edit contractor / supplier</h2>
        <form method="post"><?= $act_('partner_save') . $ret_('partners', $id) ?><input type="hidden" name="partner_id" value="<?= $id ?>"><?php $partnerForm_($o, $partner, true); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-edit">Cancel</button></div></form>
    </section>
    <?php $history_(); ?>
<?php else: $o = $f_('partner_save', 'partner_id', 0); $tf = (string)($_GET['type'] ?? ''); ?>
    <?php $head_('Contractors & Suppliers', 'One directory for everyone PMMD works with', '<button class="btn btn-primary" type="button" data-pmmd-toggle="pm-add" aria-expanded="' . ($o ? 'true' : 'false') . '">+ Add contractor or supplier</button>'); ?>
    <?= $flashHtml ?>
    <div class="pmmd-kpis"><?= $kpi_('users', 'Contractors', (int)$partnerKpis['contractors']) . $kpi_('building', 'With company profile', (int)$partnerKpis['with_profile']) . $kpi_('link', 'Projects linked', (int)$partnerKpis['projects_linked']) . $kpi_('lock', 'Bank accounts hidden', (int)$partnerKpis['bank_hidden']) ?></div>
    <section class="card pmmd-card" id="pm-add"<?= $o ? '' : ' hidden' ?>><h2>Add contractor or supplier</h2>
        <form method="post"><?= $act_('partner_save') . $ret_('partners') ?><input type="hidden" name="partner_id" value="0"><?php $partnerForm_($o, [], false); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-add">Cancel</button></div></form>
    </section>
    <section class="card pmmd-card">
        <form method="get" class="pmmd-filters"><input type="hidden" name="tab" value="partners">
            <div class="pmmd-f-search"><label for="pm-q">Search</label><input id="pm-q" type="search" name="q" value="<?= h($q) ?>" placeholder="Search name or service"></div>
            <div><label for="pm-tf">Type</label><select id="pm-tf" name="type" data-pmmd-autosubmit><option value="">All types</option><option value="CONTRACTOR"<?= $tf === 'CONTRACTOR' ? ' selected' : '' ?>>Contractors</option><option value="SUPPLIER"<?= $tf === 'SUPPLIER' ? ' selected' : '' ?>>Suppliers</option></select></div>
            <label class="pmmd-check"><input type="checkbox" name="archived" value="1"<?= $showArchived ? ' checked' : '' ?> data-pmmd-autosubmit> Archived only</label>
            <button class="btn btn-light" type="submit">Apply</button><span class="pmmd-muted pmmd-end"><?= count($partners) ?> record<?= count($partners) === 1 ? '' : 's' ?></span>
        </form>
        <?php if (!$partners): ?><p class="pmmd-empty"><?= ($q !== '' || $tf) ? 'No records match.' : ($showArchived ? 'No archived records.' : 'Nothing here yet. Use Add contractor or supplier to start.') ?></p><?php else: ?>
        <?= $delForm_('partner', ['record', 'records'], 'partners') ?>
        <table class="pmmd-tbl"><colgroup><?= $delCol_ ?><col style="width:26%"><col style="width:15%"><col><col style="width:20%"><col style="width:10%"><col style="width:10%"></colgroup>
        <thead><tr><?= $delTh_ ?><th>Name</th><th>Type</th><th>Services</th><th>Contact</th><th>Profile</th><th><span class="pmmd-sr">Action</span></th></tr></thead><tbody>
        <?php foreach ($partners as $p): ?><tr><?= $delBox_('partner', $p['id'], $p['name']) ?><td data-label="Name"><span class="pmmd-who"><span class="pmmd-av" aria-hidden="true"><?= $initials_($p['name']) ?></span><a href="<?= h(pmmd_url('partners', $p['id'])) ?>"><?= h($p['name']) ?></a></span><?= !empty($p['is_archived']) ? ' <span class="pmmd-badge">Archived</span>' : '' ?></td>
            <td data-label="Type"><span class="pmmd-badge pmmd-blue-badge"><?= h($types_[$p['partner_type']] ?? $p['partner_type']) ?></span></td>
            <td data-label="Services"><span class="pmmd-clip"><?= h($p['services'] ?: '-') ?></span></td>
            <td data-label="Contact"><?= ($ct = array_filter([(string)$p['contact_person'], (string)$p['contact_number']], 'strlen')) ? implode(' &middot; ', array_map('h', $ct)) : '<span class="pmmd-muted">Not added yet</span>' ?></td>
            <td data-label="Profile"><span class="pmmd-badge <?= !empty($p['has_profile']) ? 'pmmd-ok' : '' ?>"><?= !empty($p['has_profile']) ? 'Attached' : 'None' ?></span></td>
            <td data-label="Action"><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('partners', $p['id'])) ?>">Open</a></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
<?php endif; ?>

<?php elseif ($tab === 'showcases'): ?>
<?php if ($id): $o = $f_('showcase_save', 'showcase_id', $id); $arch = !empty($showcase['is_archived']); $oe = $f_('showcase_entry', 'showcase_id', $id); $et = ($oe['entry_type'] ?? 'DEFECT') === 'REMARK' ? 'REMARK' : 'DEFECT';
    $nd = count(array_filter($showcase['entries'] ?? [], fn($e) => $e['entry_type'] === 'DEFECT')); ?>
    <a class="pmmd-back" href="<?= h(pmmd_url('showcases')) ?>">&lsaquo; Back to Showcases</a>
    <?php $head_('Showcase detail', 'Size, branch, supplier, QR label and defects history'); ?>
    <?= $flashHtml ?>
    <section class="card pmmd-card">
        <div class="pmmd-row pmmd-top"><div class="pmmd-grow pmmd-actions"><h2><?= h($showcase['code']) ?></h2><?= $defBadge_($nd) ?><?= $arch ? '<span class="pmmd-badge">Archived</span>' : '' ?></div>
            <div class="pmmd-actions"><button class="btn btn-light pmmd-sm" type="button" data-pmmd-toggle="pm-edit" aria-expanded="<?= $o ? 'true' : 'false' ?>">Edit</button><?= $archiveForm_('showcase', $id, $arch, 'showcases') . $delBtn_('showcase') ?></div></div>
        <div class="pmmd-sc">
            <div class="pmmd-sc-qr"><div class="pmmd-qrbox" data-pmmd-qr="<?= h($showcaseUrl) ?>"></div><p class="pmmd-muted">Scan opens this showcase in ORDESK.</p>
                <div class="pmmd-actions"><button class="btn btn-light pmmd-sm" type="button" data-pmmd-qr-dl="<?= h($showcase['code']) ?>">Download</button><button class="btn btn-light pmmd-sm" type="button" data-pmmd-print>Print label</button></div></div>
            <div class="pmmd-sc-info"><span class="pmmd-lbl">Dimension (cm)</span><?= $dims_($showcase) ?>
                <div class="pmmd-two pmmd-gap"><div><span class="pmmd-lbl">Branch</span><b><?= h($showcase['branch']) ?></b></div><div><span class="pmmd-lbl">Supplier</span><b><?= h($showcase['supplier_name'] ?: '-') ?></b></div></div>
                <?php if (($showcase['remarks'] ?? '') !== ''): ?><span class="pmmd-lbl pmmd-gap">Remarks</span><p class="pmmd-val"><?= h($showcase['remarks']) ?></p><?php endif; ?></div>
            <div class="pmmd-sc-log"><h3>Defects and remarks</h3><?php $entries_($showcase['entries'] ?? []); ?>
                <?php if ($arch): ?><p class="pmmd-muted pmmd-gap">Archived. Restore this showcase to add entries.</p><?php else: ?>
                <form method="post" class="pmmd-gap"><?= $act_('showcase_entry') . $ret_('showcases', $id) ?><input type="hidden" name="showcase_id" value="<?= $id ?>">
                    <span class="pmmd-lbl">Add entry</span>
                    <div class="pmmd-chips" role="radiogroup" aria-label="Entry type"><?php foreach (['DEFECT' => 'Defect', 'REMARK' => 'Remark'] as $k => $l): ?><label class="pmmd-chip"><input type="radio" name="entry_type" value="<?= $k ?>"<?= $et === $k ? ' checked' : '' ?>><?= $l ?></label><?php endforeach; ?></div>
                    <label class="pmmd-lbl pmmd-gap" for="pm-et">Details</label><textarea id="pm-et" name="details" required maxlength="2000" placeholder="Details..."><?= h($oe['details'] ?? '') ?></textarea>
                    <button class="btn btn-primary pmmd-sm" type="submit">Save entry</button></form><?php endif; ?></div>
        </div>
    </section>
    <?= $delForm_('showcase', ['showcase', 'showcases'], 'showcases', [$id, $showcase['code'] . ' (' . $showcase['branch'] . ')']) ?>
    <section class="card pmmd-card" id="pm-edit"<?= $o ? '' : ' hidden' ?>><h2>Edit showcase</h2>
        <form method="post"><?= $act_('showcase_save') . $ret_('showcases', $id) ?><input type="hidden" name="showcase_id" value="<?= $id ?>"><?php $showcaseForm_($o, $showcase); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save showcase</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-edit">Cancel</button></div></form></section>
    <?php $history_(); ?>
    <div class="pmmd-sticker" aria-hidden="true"><div class="pmmd-sticker-qr" data-pmmd-qr="<?= h($showcaseUrl) ?>"></div><div class="pmmd-sticker-txt"><b><?= h($showcase['code']) ?></b><span><?= h($showcase['branch']) ?></span></div></div>
<?php else: $o = $f_('showcase_save', 'showcase_id', 0); ?>
    <?php $head_('Showcases', 'Every showcase with its size, branch, supplier and QR code', '<button class="btn btn-primary" type="button" data-pmmd-toggle="pm-add" aria-expanded="' . ($o ? 'true' : 'false') . '">+ Add showcase</button>'); ?>
    <?= $flashHtml ?>
    <div class="pmmd-kpis"><?= $kpi_('monitor', 'Showcases', (int)$showcaseKpis['showcases']) . $kpi_('check', 'No defects', (int)$showcaseKpis['no_defects'], 'pmmd-ic-ok') . $kpi_('pin', 'Branches', (int)$showcaseKpis['branches']) . $kpi_('truck', 'Suppliers', (int)$showcaseKpis['suppliers']) ?></div>
    <section class="card pmmd-card" id="pm-add"<?= $o ? '' : ' hidden' ?>><h2>Add showcase</h2><p class="pmmd-muted">The code (SC-000000N) and the QR are made automatically.</p>
        <form method="post"><?= $act_('showcase_save') . $ret_('showcases') ?><input type="hidden" name="showcase_id" value="0"><?php $showcaseForm_($o, []); ?>
            <div class="pmmd-actions"><button class="btn btn-primary" type="submit">Save showcase</button><button class="btn btn-light" type="button" data-pmmd-toggle="pm-add">Cancel</button></div></form></section>
    <section class="card pmmd-card">
        <form method="get" class="pmmd-filters"><input type="hidden" name="tab" value="showcases">
            <div class="pmmd-f-search"><label for="pm-q">Search</label><input id="pm-q" type="search" name="q" value="<?= h($q) ?>" placeholder="Search code, branch or supplier"></div>
            <div><label for="pm-fb">Branch</label><button id="pm-fb" class="btn btn-light pmmd-bfbtn" type="button" aria-expanded="false" aria-controls="pm-bpanel" data-pmmd-bfilter><span><?= h($fBranch !== '' ? $fBranch : 'All branches') ?></span><svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></div>
            <div><label for="pm-fs">Supplier</label><select id="pm-fs" name="supplier_id" data-pmmd-autosubmit><option value="">All suppliers</option><?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"<?= $fSupplier === (int)$s['id'] ? ' selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach; ?></select></div>
            <label class="pmmd-check"><input type="checkbox" name="archived" value="1"<?= $showArchived ? ' checked' : '' ?> data-pmmd-autosubmit> Archived only</label>
            <button class="btn btn-light" type="submit">Apply</button><span class="pmmd-muted pmmd-end"><?= count($showcases) ?> showcase<?= count($showcases) === 1 ? '' : 's' ?></span>
            <div class="pmmd-bpanel" id="pm-bpanel" hidden><?php $branchPick_($filterGroups, $fBranch, 'pmmd-bpick-flt', false); ?></div>
        </form>
        <?php if (!$showcases): ?><p class="pmmd-empty"><?= ($q !== '' || $fBranch !== '' || $fSupplier) ? 'No showcases match.' : ($showArchived ? 'No archived showcases.' : 'No showcases yet. Use Add showcase to start.') ?></p><?php else: ?>
        <?= $delForm_('showcase', ['showcase', 'showcases'], 'showcases') ?>
        <table class="pmmd-tbl"><colgroup><?= $delCol_ ?><col style="width:18%"><col style="width:24%"><col><col><col style="width:12%"><col style="width:10%"></colgroup>
        <thead><tr><?= $delTh_ ?><th>Showcase code</th><th>Dimension (cm)</th><th>Branch</th><th>Supplier</th><th>Defects</th><th><span class="pmmd-sr">Action</span></th></tr></thead><tbody>
        <?php foreach ($showcases as $s): $d = (int)$s['defects']; ?><tr><?= $delBox_('showcase', $s['id'], $s['code'] . ' (' . $s['branch'] . ')') ?><td data-label="Code"><a href="<?= h(pmmd_url('showcases', $s['id'])) ?>"><?= h($s['code']) ?></a><?= !empty($s['is_archived']) ? ' <span class="pmmd-badge">Archived</span>' : '' ?></td>
            <td data-label="Dimension"><?= $n_($s['width_cm']) ?>W x <?= $n_($s['depth_cm']) ?>D x <?= $n_($s['height_cm']) ?>H</td><td data-label="Branch"><?= h($s['branch']) ?></td><td data-label="Supplier"><?= h($s['supplier_name'] ?: '-') ?></td>
            <td data-label="Defects"><span class="pmmd-badge <?= $d ? 'pmmd-defect' : 'pmmd-ok' ?>"><?= $d ?: 'None' ?></span></td>
            <td data-label="Action"><a class="btn btn-light pmmd-sm" href="<?= h(pmmd_url('showcases', $s['id'])) ?>">Open</a></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
<?php endif; ?>

<?php else: /* dashboard */ $dinfo = ['project_cost' => ['Project Cost', 'Total of invoice amounts by invoice date.'], 'materials_used' => ['Materials Used', 'Top 5 materials by quantity used.'], 'low_stock' => ['Low Stock', 'Usage of the items that are low on stock now.'], 'showcases' => ['Showcase Defects', 'Defects logged per branch.']]; ?>
    <?php $head_('PMMD Dashboard', 'Project cost, materials, low stock and showcase defects by period', '<form method="get" action="pmmd_export.php" data-pmmd-download><input type="hidden" name="dtab" value="' . h($dtab) . '"><button class="btn btn-primary" type="submit">Download Report</button></form>'); ?>
    <?= $flashHtml ?>
    <nav class="pmmd-utabs" aria-label="Dashboard"><?php foreach ($dtabs as $k => $l): ?><a href="<?= h(pmmd_url('dashboard', 0, ['dtab' => $k])) ?>"<?= $k === $dtab ? ' aria-current="page"' : '' ?>><?= h($l) ?></a><?php endforeach; ?></nav>
    <script type="application/json" id="pmmdReport"><?= json_encode($reportModel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <script type="application/json" id="pmmdLow"><?= json_encode(array_values(array_unique(array_map(fn($m) => $matLabels[(int)$m['id']] ?? $m['item_name'], $lowStock))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <section class="card pmmd-card" data-pmmd-card="<?= h($dtab) ?>">
        <div class="pmmd-rpt-head"><div><h2><?= h($dinfo[$dtab][0]) ?></h2><p class="pmmd-muted"><?= h($dinfo[$dtab][1]) ?></p><p class="pmmd-muted" data-pm-caption aria-live="polite"></p></div>
            <details class="cov-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for <?= h($dinfo[$dtab][0]) ?>">Graph Options</summary><div class="cov-options-body"><div data-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-pm-reset>Reset graph</button><button class="btn btn-primary" type="button" data-pm-done>Done</button></div></div></details></div>
        <div class="adir-period-toolbar" data-pm-periods></div>
        <div class="pmmd-kpis pmmd-kpis-sm" data-pm-kpis></div>
        <div class="pmmd-chart" data-pm-chart><p class="pmmd-empty">Loading chart...</p></div>
        <div data-pm-values></div>
        <noscript><p class="pmmd-empty">Turn on JavaScript to see the chart.</p></noscript>
    </section>
    <?php if ($dtab === 'low_stock'): ?>
    <section class="card pmmd-card"><div class="pmmd-row"><h2>Low stock now</h2><span class="pmmd-muted"><?= count($lowStock) ?> item<?= count($lowStock) === 1 ? '' : 's' ?></span></div>
        <?php if (!$lowStock): ?><p class="pmmd-empty">No item is at or below its minimum. An item with minimum 0 shows here only when it runs out.</p><?php else: ?>
        <table class="pmmd-tbl"><thead><tr><th>Item</th><th class="pmmd-num">Current qty</th><th class="pmmd-num">Minimum</th><th class="pmmd-num">Used</th><th>Last bought</th></tr></thead><tbody>
        <?php foreach ($lowStock as $m): ?><tr><td data-label="Item"><a href="<?= h(pmmd_url('materials', $m['id'])) ?>"><?= h($m['item_name']) ?></a><small class="pmmd-muted"><?= h($m['brand'] ?: 'No brand') ?></small></td><td data-label="Current qty" class="pmmd-num"><b><?= (int)$m['current_qty'] ?></b></td><td data-label="Minimum" class="pmmd-num"><?= (int)$m['min_qty'] ?></td><td data-label="Used" class="pmmd-num"><?= (int)$m['used'] ?></td><td data-label="Last bought"><?= $dt_($m['last_bought']) ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?></section>
    <?php endif; ?>
<?php endif; ?>
<?php endif; ?>

</div></div>
<script src="assets/vendor/qrcode.min.js?v=<?= $ver_ ?>"></script>
<script src="assets/audit_directory_insights.js?v=2.966" defer></script>
<script src="assets/pmmd_tracking.js?v=<?= $ver_ ?>" defer></script>
</body></html>
