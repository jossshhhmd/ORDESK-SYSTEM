<?php
/* Inventory v1 (S3-S9): Admin Office inventory workspace. Rules live in helpers/inventory.php + helpers/admin_supplies.php.
   Categories / Add item / Deactivate / Import post into the existing admin_supplies.php handlers (no copied logic). */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/monthly_supplies.php';
require_once __DIR__ . '/helpers/inventory.php';

ordesk_require_login();
if (!supply_can_manage_inventory()) { http_response_code(403); exit('Inventory is limited to Admin Office and System Admin users.'); }
require_csrf_for_post();
foreach ([$_GET, $_POST] as $inv_src) foreach (["action","area","cat","company","delivered_on","dest","direction","dr_no","export","f","item","item_id","location","month","name","needs_remarks","new_qty","page","ptype","q","qty_per_month","reason_id","remarks","requester_name","requester_type","set","source","supplier","tab","tok","type","view","dr","download"] as $inv_k) { if (isset($inv_src[$inv_k]) && is_array($inv_src[$inv_k])) { unset($_GET[$inv_k], $_POST[$inv_k]); } } // array-typed scalar params (a[]=1) are dropped, not cast to "Array"

try {
    supply_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize Inventory.' : supply_h($e->getMessage()));
}

$views = [
    'status' => 'Status', 'ledger' => 'Ledger', 'adjust' => 'Adjust', 'reasons' => 'Reasons', 'receive' => 'Receive Delivery',
    'count' => 'Count', 'transfer' => 'Transfer', 'kits' => 'Monthly Kits', 'need' => 'Monthly Need', 'reorder' => 'Reorder',
    'summary' => 'Summary', 'dead' => 'Dead Stock', 'categories' => 'Categories', 'add' => 'Add Item', 'deactivate' => 'Deactivate', 'import' => 'Import',
];
$view = (string)($_GET['view'] ?? 'status');
if (!isset($views[$view])) $view = 'status';

function inv_num($v) { $n = (float)$v; return abs($n - round($n)) < 0.00001 ? number_format($n, 0) : number_format($n, 2); }
function inv_go($view, array $q = []) {
    header('Location: inventory.php?' . http_build_query(['view' => $view] + array_filter($q, function ($v) { return $v !== '' && $v !== null; })));
    exit;
}
function inv_csv($filename, array $head, array $rows) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8 names (e.g. n-tilde) correctly
    fputcsv($out, $head, ',', '"', ''); // empty escape char = strict RFC-4180 (backslash-quote round-trips)
    foreach ($rows as $r) fputcsv($out, array_map(function ($v) { $v = (string)$v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }, $r), ',', '"', '');
    fclose($out);
    exit;
}

/* ---------- POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $back = isset($views[is_string($_POST['view'] ?? '') ? ($_POST['view'] ?? '') : '']) ? (string)$_POST['view'] : 'status';
    $backQ = ['cat' => (string)($_POST['cat'] ?? ''), 'type' => (string)($_POST['requester_type'] ?? ''), 'name' => (string)($_POST['requester_name'] ?? '')];
    try {
        if ($action === 'adjust') {
            mysqli_begin_transaction($conn);
            try {
                $reason = inv_reason($conn, intval($_POST['reason_id'] ?? 0));
                if (trim((string)($_POST['new_qty'] ?? '')) === '') throw new RuntimeException('Enter the new quantity.');
                $changed = inv_set_on_hand($conn, intval($_POST['item_id'] ?? 0), $_POST['new_qty'], $reason, (string)($_POST['remarks'] ?? ''), isset($_POST['snap']) ? (string)$_POST['snap'] : null);
                mysqli_commit($conn);
            } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
            $_SESSION['inv_flash'] = ['ok', $changed ? 'Stock adjusted.' : 'The quantity is unchanged. Nothing was saved.'];
        } elseif ($action === 'reason_add') {
            $name = trim((string)($_POST['name'] ?? ''));
            $dir = (string)($_POST['direction'] ?? 'BOTH');
            if ($name === '' || mb_strlen($name) > 60) throw new RuntimeException('Enter a reason of 1 to 60 characters.');
            if (!in_array($dir, ['IN', 'OUT', 'BOTH'], true)) throw new RuntimeException('Choose a direction.');
            $nr = isset($_POST['needs_remarks']) ? 1 : 0;
            $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO supply_adjust_reasons (name, direction, needs_remarks) VALUES (?,?,?)");
            mysqli_stmt_bind_param($stmt, 'ssi', $name, $dir, $nr);
            mysqli_stmt_execute($stmt);
            $added = mysqli_stmt_affected_rows($stmt) === 1;
            mysqli_stmt_close($stmt);
            if (!$added) throw new RuntimeException('That reason already exists.');
            supply_log_activity($conn, 'REASON_ADDED', $name, $dir);
            $_SESSION['inv_flash'] = ['ok', 'Reason added.'];
        } elseif ($action === 'reason_toggle') {
            $rid = intval($_POST['reason_id'] ?? 0); $to = !empty($_POST['set']) ? 1 : 0; // explicit target state: a double-click cannot flip it back
            $rr = mysqli_query($conn, "SELECT name FROM supply_adjust_reasons WHERE id=" . $rid);
            $rn = $rr ? mysqli_fetch_row($rr) : null;
            if (!$rn) throw new RuntimeException('That reason no longer exists.');
            if (!$to && $rn[0] === 'Count correction') throw new RuntimeException('"Count correction" is used by Count and cannot be deactivated.');
            mysqli_query($conn, "UPDATE supply_adjust_reasons SET is_active=" . $to . " WHERE id=" . $rid);
            supply_log_activity($conn, 'REASON_TOGGLED', $rn[0], $to ? 'activated' : 'deactivated');
            $_SESSION['inv_flash'] = ['ok', 'Reason updated.'];
        } elseif ($action === 'receive') {
            $n = inv_receive($conn, $_POST['dr_no'] ?? '', $_POST['supplier'] ?? '', (string)($_POST['delivered_on'] ?? ''), $_POST['remarks'] ?? '', (array)($_POST['qty'] ?? []));
            $_SESSION['inv_flash'] = ['ok', 'Delivery received: ' . $n . ' line(s) added to stock.'];
        } elseif ($action === 'count') {
            $lines = [];
            foreach ((array)($_POST['snap'] ?? []) as $id => $snap) $lines[intval($id)] = ['snap' => (float)$snap, 'count' => trim((string)($_POST['count'][$id] ?? ''))];
            $n = inv_post_count($conn, $lines);
            $_SESSION['inv_flash'] = ['ok', $n ? $n . ' count correction(s) posted.' : 'All counts match. Nothing was changed.'];
        } elseif ($action === 'transfer') {
            $tk = (string)($_POST['tok'] ?? '');
            if (!isset($_SESSION['inv_tok'][$tk])) throw new RuntimeException('This transfer was already posted or the form expired. Reload the page.');
            unset($_SESSION['inv_tok'][$tk]);
            $n = inv_transfer($conn, $_POST['dest'] ?? '', (array)($_POST['qty'] ?? []));
            $_SESSION['inv_flash'] = ['ok', 'Transfer posted: ' . $n . ' line(s).'];
        } elseif ($action === 'kit_save') {
            $qtys = [];
            foreach ((array)($_POST['qty'] ?? []) as $id => $q) if (trim((string)$q) !== '') $qtys[intval($id)] = $q;
            if (intval($_POST['new_item'] ?? 0) > 0 && (float)($_POST['new_qty'] ?? 0) > 0) $qtys[intval($_POST['new_item'])] = $_POST['new_qty'];
            ms_save_allotments($conn, $_POST['requester_type'] ?? '', $_POST['requester_name'] ?? '', $qtys);
            $_SESSION['inv_flash'] = ['ok', 'Kit saved.'];
        } elseif ($action === 'kit_add') {
            if (strtoupper(trim((string)($_POST['requester_type'] ?? ''))) === 'BRANCH' && !in_array(strtoupper(trim((string)($_POST['requester_name'] ?? ''))), array_merge(...array_values(inv_branch_map())), true)) throw new RuntimeException('Enter a valid branch code.'); if (strtoupper(trim((string)($_POST['requester_type'] ?? ''))) === 'BRANCH') $_POST['requester_name'] = strtoupper(trim((string)$_POST['requester_name']));
            [$t, $nm] = ms_add_requester($conn, $_POST['requester_type'] ?? '', $_POST['requester_name'] ?? '', intval($_POST['item_id'] ?? 0), $_POST['qty_per_month'] ?? 0);
            $backQ['type'] = $t; $backQ['name'] = $nm;
            $_SESSION['inv_flash'] = ['ok', 'Requester added.'];
        } elseif ($action === 'kit_copy') {
            [$st, $sn] = array_pad(explode('|', (string)($_POST['source'] ?? ''), 2), 2, '');
            $qtys = [];
            foreach (ms_allotments($conn, $st, $sn) as $a) if (intval($a['is_active'])) $qtys[intval($a['supply_item_id'])] = $a['qty_per_month'];
            if (!$qtys) throw new RuntimeException('The source kit has no active items.');
            ms_save_allotments($conn, $_POST['requester_type'] ?? '', $_POST['requester_name'] ?? '', $qtys);
            $_SESSION['inv_flash'] = ['ok', count($qtys) . ' item(s) copied into this kit.'];
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        $_SESSION['inv_flash'] = ['error', ($e instanceof RuntimeException || get_class($e) === 'Exception') ? $e->getMessage() : 'Unable to save. Please try again.'];
    }
    inv_go($back, $backQ);
}

/* ---------- GET data ---------- */
$flash = $_SESSION['inv_flash'] ?? null;
unset($_SESSION['inv_flash']);
foreach (['success' => 'ok', 'error' => 'error'] as $k => $t) if (!empty($_SESSION['supply_flash_' . $k])) { $flash = [$t, (string)$_SESSION['supply_flash_' . $k]]; unset($_SESSION['supply_flash_' . $k]); }

$cat = mb_substr(trim((string)($_GET['cat'] ?? '')), 0, 100);
$categories = [];
$res = mysqli_query($conn, "SELECT DISTINCT category FROM office_supply_items WHERE is_active=1 ORDER BY category");
while ($res && ($r = mysqli_fetch_row($res))) $categories[] = $r[0];
$itemsActive = function () use ($conn, $cat) {
    $sql = "SELECT i.*, " . ms_available_sql() . " AS available FROM office_supply_items i WHERE i.is_active=1" . ($cat !== '' ? " AND i.category='" . mysqli_real_escape_string($conn, $cat) . "'" : '') . " ORDER BY i.category, i.item_description";
    $res = mysqli_query($conn, $sql);
    $rows = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
    return $rows;
};
// Items shown on Status / Count / Adjust: active ones plus deactivated ones that still hold stock (so stock never vanishes).
$itemsStock = function () use ($conn, $cat) {
    $sql = "SELECT i.*, " . ms_available_sql() . " AS available FROM office_supply_items i WHERE (i.is_active=1 OR i.on_hand_qty>0)" . ($cat !== '' ? " AND i.category='" . mysqli_real_escape_string($conn, $cat) . "'" : '') . " ORDER BY i.category, i.item_description";
    $res = mysqli_query($conn, $sql); $rows = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
    return $rows;
};
$csrf = csrf_field();

if ($view === 'ledger') {
    $f = inv_ledger_filters($_GET);
    if (isset($_GET['export'])) {
        $rows = [];
        foreach (inv_ledger_rows($conn, $f, 20000) as $r) $rows[] = [$r['created_at'], $r['item_code'], $r['item_description'], supply_movement_type_label_inv($r['movement_type']), $r['quantity'], $r['before_on_hand'], $r['after_on_hand'], $r['dest'], $r['reference_no'], $r['reason'], $r['performed_by_email']];
        inv_csv('inventory-ledger-' . date('Ymd') . '.csv', ['Date', 'Code', 'Item', 'Type', 'Qty', 'Before', 'After', 'Location', 'Reference', 'Reason', 'By'], $rows);
    }
}
if ($view === 'import' && isset($_GET['export'])) {
    // Same columns as the import CSV (re-importable with "Update by item code"); on_hand_qty is extra, for reading only.
    $head = ['item_description', 'category', 'uom', 'item_code', 'threshold_qty', 'target_stock_qty', 'preferred_supplier', 'search_aliases', 'is_accountable', 'is_active', 'on_hand_qty'];
    $rows = []; $res = mysqli_query($conn, "SELECT " . implode(',', $head) . " FROM office_supply_items ORDER BY category, item_description");
    while ($res && ($r = mysqli_fetch_row($res))) $rows[] = $r;
    inv_csv('inventory-stock-' . date('Ymd') . '.csv', $head, $rows);
}
if ($view === 'summary') {
    $ptype = in_array($_GET['ptype'] ?? '', ['m', 'q', 'y'], true) ? $_GET['ptype'] : 'm';
    $year = intval(date('Y'));
    $opts = $ptype === 'm' ? range(1, 12) : ($ptype === 'q' ? range(1, 4) : range(2026, max(2026, $year)));
    $sel = array_values(array_intersect($opts, array_map('intval', (array)($_GET['sel'] ?? $opts))));
    if (!$sel) $sel = $opts;
    // shortcut: non-adjacent ticks use one span from the first to the last ticked period; upgrade to per-period columns if John asks.
    $lo = min($sel); $hi = max($sel);
    if ($ptype === 'm') { $from = sprintf('%d-%02d-01', $year, $lo); $to = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $year, $hi))); }
    elseif ($ptype === 'q') { $from = sprintf('%d-%02d-01', $year, ($lo - 1) * 3 + 1); $to = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $year, $hi * 3))); }
    else { $from = $lo . '-01-01'; $to = $hi . '-12-31'; }
    if ($to > date('Y-m-d')) $to = date('Y-m-d');
    $summary = $from <= $to ? inv_summary($conn, $from, $to) : [];
    if (isset($_GET['download'])) {
        $rows = [];
        foreach ($summary as $r) $rows[] = [$r['item_code'], $r['item_description'], $r['uom'], $r['opening'], $r['in_qty'], $r['out_qty'], $r['closing']];
        inv_csv('inventory-summary-' . $from . '-to-' . $to . '.csv', ['Code', 'Item', 'UOM', 'Opening', 'In', 'Out', 'Closing'], $rows);
    }
}
function supply_movement_type_label_inv($type) {
    $labels = ['ADJUSTMENT_ADD' => 'Adjustment In', 'ADJUSTMENT_DEDUCT' => 'Adjustment Out', 'RELEASE' => 'Branch Release'];
    return $labels[strtoupper((string)$type)] ?? ucwords(strtolower(str_replace('_', ' ', (string)$type)));
}
$catSelect = function ($v) use ($categories, $cat) {
    $h = '<form method="get" class="inv-filter"><input type="hidden" name="view" value="' . supply_h($v) . '"><label>Category <select name="cat" onchange="this.form.submit()"><option value="">All categories</option>';
    foreach ($categories as $c) $h .= '<option value="' . supply_h($c) . '"' . ($c === $cat ? ' selected' : '') . '>' . supply_h($c) . '</option>';
    return $h . '</select></label><noscript><button type="submit">Apply</button></noscript></form>';
};
$sections = ms_fixed_sections();
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= supply_h($views[$view]) ?> | Inventory | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/inventory.css?v=20261221b">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page inv-page">
    <?php /* Views are reached from the Inventory submenu in sidebar.php (mockup: no in-page tab row). */ if ($view !== 'status'): ?><header class="inv-head"><h1>Inventory</h1><p>Admin Office stock, deliveries, counts and monthly kits.</p></header><?php endif; ?>
    <?php if ($flash): ?><p class="inv-flash inv-flash-<?= supply_h($flash[0]) ?>" role="<?= $flash[0] === 'error' ? 'alert' : 'status' ?>"><?= supply_h($flash[1]) ?></p><?php endif; ?>

<?php if ($view === 'status'):
    $filter = in_array($_GET['f'] ?? '', ['attention', 'low', 'out', 'all'], true) ? $_GET['f'] : 'attention';
    $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
    $stOf = function ($r) { $a = (float)$r['available']; return $a <= 0 ? 'out' : ($a <= (float)$r['threshold_qty'] ? 'low' : 'ok'); }; // status stays on AVAILABLE (on hand minus reserved)
    $base = $itemsStock();
    $counts = ['attention' => 0, 'low' => 0, 'out' => 0, 'all' => count($base)];
    foreach ($base as $r) { $s = $stOf($r); if ($s !== 'ok') { $counts['attention']++; $counts[$s]++; } }
    $rows = array_values(array_filter($base, function ($r) use ($filter, $q, $stOf) {
        $s = $stOf($r);
        if ($filter === 'attention' ? $s === 'ok' : ($filter !== 'all' && $s !== $filter)) return false;
        return $q === '' || mb_stripos($r['item_description'] . ' ' . $r['item_code'] . ' ' . $r['category'], $q) !== false;
    }));
    $ord = ['out' => 0, 'low' => 1, 'ok' => 2];
    usort($rows, function ($x, $y) use ($ord, $stOf) { return ($ord[$stOf($x)] - $ord[$stOf($y)]) ?: strcasecmp($x['item_description'], $y['item_description']); });
    $n = count($rows); $pages = max(1, (int)ceil($n / 20));
    $pg = max(1, min($pages, intval($_GET['page'] ?? 1)));
    $shown = array_slice($rows, ($pg - 1) * 20, 20); // 20 rows per page (John's list rule)
    $stQ = array_filter(['f' => $filter, 'cat' => $cat, 'q' => $q], 'strlen');
    $stUrl = function (array $x) use ($stQ) { return 'inventory.php?' . http_build_query(['view' => 'status'] + $x + $stQ); };
    $pill = ['out' => '<span class="inv-pill inv-pill-out">Out of stock</span>', 'low' => '<span class="inv-pill inv-pill-low">Low</span>', 'ok' => '<span class="inv-pill inv-pill-ok">OK</span>']; ?>
    <section class="inv-card">
        <div class="inv-headrow"><div><h1>Inventory</h1><p>Office supplies on hand. Click an item to see its history.</p></div>
            <div class="inv-actions"><a class="inv-btn inv-btn-primary" href="inventory.php?view=add">+ Add Supply</a>
                <details class="inv-more"><summary>More <svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="2"/></svg></summary>
                    <div class="inv-menu"><a href="inventory.php?view=categories">Categories &amp; UOM</a><a href="inventory.php?view=import">Import / Export</a><a href="inventory.php?view=deactivate">Deactivate items</a></div></details></div></div>
        <nav class="inv-chips" aria-label="Status filter">
            <?php foreach (['attention' => 'Needs attention', 'low' => 'Low', 'out' => 'Out of stock', 'all' => 'All items'] as $k => $l): ?><a href="<?= supply_h($stUrl(['f' => $k])) ?>"<?= $k === $filter ? ' aria-current="true" class="is-active"' : '' ?>><?= $l ?><b><?= $counts[$k] ?></b></a><?php endforeach; ?>
        </nav>
        <form method="get" class="inv-filter inv-search" role="search"><input type="hidden" name="view" value="status"><input type="hidden" name="f" value="<?= supply_h($filter) ?>">
            <input type="search" name="q" value="<?= supply_h($q) ?>" maxlength="100" placeholder="Search item, code or category" aria-label="Search item, code or category">
            <select name="cat" aria-label="Category" onchange="this.form.submit()"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?= supply_h($c) ?>"<?= $c === $cat ? ' selected' : '' ?>><?= supply_h($c) ?></option><?php endforeach; ?></select>
            <noscript><button type="submit">Apply</button></noscript></form>
        <?php if (!$shown): ?><p class="inv-empty">No items match. Try another tab or clear the search.</p><?php else: ?>
        <table class="inv-table inv-stock"><thead><tr><th>Item</th><th>On hand</th><th class="inv-hide-m">Stock level</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($shown as $r): $s = $stOf($r); $t = (float)$r['threshold_qty']; $oh = (float)$r['on_hand_qty']; $pct = $t > 0 ? min(100, round(max(0, $oh) / $t * 100)) : ($oh > 0 ? 100 : 0); $href = $stUrl(['item' => intval($r['id'])] + ($pg > 1 ? ['page' => $pg] : [])); ?>
            <tr data-href="<?= supply_h($href) ?>"><td><a href="<?= supply_h($href) ?>"><?= supply_h($r['item_description']) ?></a><?= intval($r['is_active']) ? '' : ' [inactive]' ?> <small><?= supply_h($r['category']) ?> &middot; <?= supply_h($r['item_code']) ?></small></td><td><span><span class="inv-qty"><?= inv_num($oh) ?></span> <?= supply_h($r['uom']) ?> <small>Min <?= inv_num($t) ?></small></span></td><td class="inv-hide-m"><div class="inv-lv<?= $s === 'out' ? ' inv-lv-r' : ($s === 'low' ? ' inv-lv-a' : '') ?>"><i style="width:<?= $pct ?>%"></i></div></td><td><?= $pill[$s] ?></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>
        <div class="inv-pg"><span><?= $n ? 'Showing ' . (($pg - 1) * 20 + 1) . '-' . min($n, $pg * 20) . ' of ' . $n . ' items' : '0 items' ?></span><div>
            <?= $pg > 1 ? '<a class="inv-btn" href="' . supply_h($stUrl(['page' => $pg - 1])) . '">Previous</a>' : '<span class="inv-btn" aria-disabled="true">Previous</span>' ?>
            <?= $pg < $pages ? '<a class="inv-btn" href="' . supply_h($stUrl(['page' => $pg + 1])) . '">Next</a>' : '<span class="inv-btn" aria-disabled="true">Next</span>' ?></div></div>
    </section>
    <?php $pid = max(0, intval($_GET['item'] ?? 0));
    $pr = $pid ? mysqli_query($conn, "SELECT i.*, " . ms_available_sql() . " AS available FROM office_supply_items i WHERE i.id=" . $pid) : false;
    $pit = $pr ? mysqli_fetch_assoc($pr) : null;
    if ($pit):
        $moves = inv_ledger_rows($conn, ['company' => '', 'area' => '', 'location' => '', 'month' => '', 'item' => $pid, 'q' => ''], 20000);
        $beg = inv_begin_balance($conn, $pid, '2000-01-01'); $in = 0.0; $out = 0.0; $by = []; $co = [];
        foreach ($moves as $m) { $d = (float)$m['after_on_hand'] - (float)$m['before_on_hand']; if ($d > 0) $in += $d; elseif ($d < 0) { $out -= $d; if ((string)$m['dest'] !== '') $by[$m['dest']] = ($by[$m['dest']] ?? 0) - $d; } }
        arsort($by); $mx = $by ? max($by) : 1;
        $grpOf = function ($l) { $a = inv_branch_area($l); return $a === '' ? 'Head Office' : ($a === 'OCAMPOS' ? 'Ocampos' : 'SW ' . $a); };
        foreach ($by as $l => $qq) { $g = $grpOf($l); $g = strpos($g, 'SW ') === 0 ? 'SW' : $g; $co[$g] = ($co[$g] ?? 0) + $qq; }
        $hist = array_slice($moves, -20); $hBeg = $hist ? (float)$hist[0]['before_on_hand'] : $beg; // shortcut: popup shows the latest 20 movements; full history is in Ledger
        $closeUrl = $stUrl($pg > 1 ? ['page' => $pg] : []); $ohN = (float)$pit['on_hand_qty']; $avN = (float)$pit['available']; $tN = (float)$pit['threshold_qty']; ?>
    <div class="inv-ov" data-close="<?= supply_h($closeUrl) ?>">
    <div class="inv-md" id="inv-item" role="dialog" aria-modal="true" aria-labelledby="inv-item-h">
        <div class="inv-md-top"><div><h2 id="inv-item-h"><?= supply_h($pit['item_description']) ?></h2><small><?= supply_h($pit['category']) ?> &middot; <?= supply_h($pit['item_code']) ?> &middot; <?= supply_h($pit['uom']) ?><?= intval($pit['is_active']) ? '' : ' &middot; [inactive]' ?></small></div>
            <a class="inv-x" href="<?= supply_h($closeUrl) ?>" aria-label="Close" autofocus><svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M2 2l10 10M12 2 2 12" stroke="currentColor" stroke-width="2"/></svg></a></div>
        <div class="inv-k"><div><small>Beginning balance</small><b><?= inv_num($beg) ?></b></div><div><small>Received</small><b class="inv-p">+<?= inv_num($in) ?></b></div><div><small>Released</small><b class="inv-n">-<?= inv_num($out) ?></b></div><div><small>On hand now</small><b><?= inv_num($ohN) ?></b></div></div>
        <p class="inv-note"><?= inv_num($beg) ?> + <?= inv_num($in) ?> - <?= inv_num($out) ?> = <b><?= inv_num($ohN) ?></b> <?= supply_h($pit['uom']) ?> &middot; Reserved <?= inv_num($pit['reserved_qty']) ?> &middot; Available <?= inv_num($avN) ?> &middot; Minimum <?= inv_num($tN) ?> &middot; To order <?= inv_num(max(0, $tN - $ohN)) ?> &middot; <?= $pill[$stOf($pit)] ?></p>
        <h3>Where it went</h3>
        <?php if (!$by): ?><p class="inv-note">No releases yet.</p><?php else: ?>
        <p class="inv-note"><?= implode(' &middot; ', array_map(function ($g, $qq) { return '<b>' . supply_h($g) . '</b> ' . inv_num($qq); }, array_keys($co), $co)) ?></p>
        <div class="inv-wh"><?php foreach ($by as $l => $qq): ?><span><?= supply_h($l) ?><small><?= supply_h($grpOf($l)) ?></small></span><div class="inv-lv"><i style="width:<?= round($qq / $mx * 100) ?>%"></i></div><b><?= inv_num($qq) ?></b><?php endforeach; ?></div><?php endif; ?>
        <h3>History (oldest first, newest at the bottom)</h3>
        <?php if (count($moves) > 20): ?><p class="inv-note">Showing the latest 20 of <?= count($moves) ?> movements. <a href="inventory.php?view=ledger&amp;item=<?= $pid ?>#inv-item">Open full history in Ledger</a></p><?php endif; ?>
        <table class="inv-table inv-hist"><thead><tr><th>Date</th><th>Location</th><th>In</th><th>Out</th><th>Balance</th></tr></thead><tbody>
            <tr class="inv-bb"><td colspan="4">Beginning balance</td><td><?= inv_num($hBeg) ?></td></tr>
            <?php foreach ($hist as $m): $d = (float)$m['after_on_hand'] - (float)$m['before_on_hand']; ?><tr><td><?= supply_h(date('M j, Y', strtotime($m['created_at']))) ?></td><td><?= supply_h($m['dest'] ?? 'Admin') ?></td><td><?= $d > 0 ? '+' . inv_num($d) : '' ?></td><td><?= $d < 0 ? '-' . inv_num(-$d) : '' ?></td><td><b><?= inv_num($m['after_on_hand']) ?></b></td></tr><?php endforeach; ?>
        </tbody></table>
        <div class="inv-acts"><a class="inv-btn inv-btn-primary" href="inventory.php?view=receive">+ Add stock</a><a class="inv-btn" href="inventory.php?view=adjust">Adjust</a><a class="inv-btn" href="inventory.php?view=transfer">Transfer</a><a class="inv-btn" href="admin_supplies.php?mode=inventory&edit=<?= intval($pit['id']) ?>">Edit item</a></div>
    </div></div>
    <?php endif; ?>

<?php elseif ($view === 'ledger'):
    $fTable = ['item' => 0] + $f;
    $pg = max(1, min(100000, intval($_GET['page'] ?? 1)));
    $rows = inv_ledger_rows($conn, $fTable, 21, ($pg - 1) * 20); // 20 rows per page; the 21st row only tells us a Next page exists
    $hasNext = count($rows) > 20; $rows = array_slice($rows, 0, 20);
    $scopeQ = array_filter(['company' => $f['company'], 'area' => $f['area'], 'location' => $f['location'], 'month' => $f['month'], 'q' => $f['q']]); ?>
    <section class="inv-card">
        <h2>Ledger</h2>
        <form method="get" class="inv-filter">
            <input type="hidden" name="view" value="ledger">
            <label>Company <select name="company"><option value="">All</option><option value="SW"<?= $f['company'] === 'SW' ? ' selected' : '' ?>>SW</option><option value="OCAMPOS"<?= $f['company'] === 'OCAMPOS' ? ' selected' : '' ?>>Ocampos</option></select></label>
            <label>Area <select name="area"><option value="">All</option><?php foreach (array_keys(inv_branch_map()) as $ar): ?><option<?= $ar === $f['area'] ? ' selected' : '' ?>><?= supply_h($ar) ?></option><?php endforeach; ?></select></label>
            <label>Location <input type="text" name="location" value="<?= supply_h($f['location']) ?>" maxlength="80" placeholder="Exact branch code or section"></label>
            <label>Month <input type="month" name="month" value="<?= supply_h($f['month']) ?>"></label>
            <label>Search <input type="search" name="q" value="<?= supply_h($f['q']) ?>" maxlength="100"></label>
            <button type="submit">Apply</button>
            <a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger', 'export' => 1] + $scopeQ)) ?>">Export CSV</a>
        </form>
        <?php if (!$rows): ?><p class="inv-empty">No movements match these filters.</p><?php else: ?>
        <table class="inv-table inv-ledger"><thead><tr><th>Date</th><th>Item</th><th>Type</th><th>Qty</th><th>Before</th><th>After</th><th>Location</th><th>Reference</th><th>Reason</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= supply_h($r['created_at']) ?></td><td><a href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger', 'item' => intval($r['supply_item_id'])] + $scopeQ)) ?>#inv-item"><?= supply_h($r['item_description']) ?></a></td><td><?= supply_h(supply_movement_type_label_inv($r['movement_type'])) ?></td><td><?= inv_num($r['quantity']) ?></td><td><?= inv_num($r['before_on_hand']) ?></td><td><?= inv_num($r['after_on_hand']) ?></td><td><?= supply_h($r['dest'] ?? 'Admin') ?></td><td><?= supply_h($r['reference_no']) ?></td><td><?= supply_h($r['reason']) ?></td></tr>
        <?php endforeach; ?></tbody></table>
        <?php if ($pg > 1 || $hasNext): ?><p class="inv-pager"><?php if ($pg > 1): ?><a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger', 'page' => $pg - 1] + $scopeQ)) ?>">Previous</a> <?php endif; ?>Page <?= $pg ?><?php if ($hasNext): ?> <a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger', 'page' => $pg + 1] + $scopeQ)) ?>">Next</a><?php endif; ?></p><?php endif; ?><?php endif; ?>
    </section>
    <?php if ($f['item'] > 0):
        $pop = inv_ledger_rows($conn, $f);
        $filtered = (bool)$scopeQ;
        $begin = inv_begin_balance($conn, $f['item'], $f['month'] !== '' ? $f['month'] . '-01' : '2000-01-01');
        $ir = mysqli_query($conn, "SELECT item_description, uom FROM office_supply_items WHERE id=" . intval($f['item']));
        $it = $ir ? mysqli_fetch_assoc($ir) : null; ?>
    <section class="inv-card inv-popup" id="inv-item" aria-labelledby="inv-item-h">
        <h2 id="inv-item-h"><?= supply_h($it['item_description'] ?? 'Item') ?></h2>
        <?php if ($filtered): ?><p class="inv-banner">Filtered view. <a href="inventory.php?view=ledger&amp;item=<?= intval($f['item']) ?>#inv-item">Show all</a></p><?php endif; ?>
        <p class="inv-kpi">Beginning balance (Admin): <strong><?= inv_num($begin) ?> <?= supply_h($it['uom'] ?? '') ?></strong></p>
        <table class="inv-table"><thead><tr><th>Date</th><th>Type</th><th>Qty</th><th>Before</th><th>After</th><th>Location</th><th>Reference</th></tr></thead><tbody>
            <tr><td colspan="4">Beginning balance</td><td><?= inv_num($begin) ?></td><td>Admin</td><td></td></tr>
            <?php foreach ($pop as $r): ?><tr><td><?= supply_h($r['created_at']) ?></td><td><?= supply_h(supply_movement_type_label_inv($r['movement_type'])) ?></td><td><?= inv_num($r['quantity']) ?></td><td><?= inv_num($r['before_on_hand']) ?></td><td><?= inv_num($r['after_on_hand']) ?></td><td><?= supply_h($r['dest'] ?? 'Admin') ?></td><td><?= supply_h($r['reference_no']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p class="inv-foot"><a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger'] + $scopeQ)) ?>">Close</a><a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'ledger', 'export' => 1, 'item' => $f['item']] + $scopeQ)) ?>">Export this item</a></p>
    </section>
    <?php endif; ?>

<?php elseif ($view === 'adjust'):
    $reasons = []; $res = mysqli_query($conn, "SELECT * FROM supply_adjust_reasons WHERE is_active=1 ORDER BY name");
    while ($res && ($r = mysqli_fetch_assoc($res))) $reasons[] = $r; ?>
    <section class="inv-card">
        <h2>Adjust stock</h2>
        <p class="inv-help">Sets the item to the new on-hand quantity right away. It cannot go below reserved stock.</p>
        <form method="post" class="inv-form">
            <?= $csrf ?><input type="hidden" name="action" value="adjust"><input type="hidden" name="view" value="adjust"><input type="hidden" name="snap" value="">
            <label>Item <select name="item_id" required onchange="this.form.snap.value=this.selectedOptions[0].dataset.oh||''"><option value="">Choose an item</option><?php foreach ($itemsStock() as $r): ?><option value="<?= intval($r['id']) ?>" data-oh="<?= supply_h($r['on_hand_qty'] + 0) ?>"><?= supply_h($r['item_description']) ?><?= intval($r['is_active']) ? '' : ' [inactive]' ?> (on hand <?= inv_num($r['on_hand_qty']) ?>, reserved <?= inv_num($r['reserved_qty']) ?>)</option><?php endforeach; ?></select></label>
            <label>New on-hand qty <input type="number" name="new_qty" min="0" step="0.01" required></label>
            <label>Reason <select name="reason_id" required><option value="">Choose a reason</option><?php foreach ($reasons as $r): ?><option value="<?= intval($r['id']) ?>"><?= supply_h($r['name']) ?><?= intval($r['needs_remarks']) ? ' (remarks required)' : '' ?></option><?php endforeach; ?></select></label>
            <label>Remarks <input type="text" name="remarks" maxlength="200"></label>
            <button type="submit">Save adjustment</button>
        </form>
    </section>

<?php elseif ($view === 'reasons'):
    $reasons = []; $res = mysqli_query($conn, "SELECT * FROM supply_adjust_reasons ORDER BY name");
    while ($res && ($r = mysqli_fetch_assoc($res))) $reasons[] = $r; ?>
    <section class="inv-card">
        <h2>Adjustment reasons</h2>
        <?php if (!$reasons): ?><p class="inv-empty">No reasons yet.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Reason</th><th>Direction</th><th>Remarks</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($reasons as $r): ?><tr><td><?= supply_h($r['name']) ?></td><td><?= ['IN' => 'Raise only', 'OUT' => 'Lower only', 'BOTH' => 'Both'][$r['direction']] ?? '' ?></td><td><?= intval($r['needs_remarks']) ? 'Required' : 'Optional' ?></td><td><?= intval($r['is_active']) ? 'Active' : 'Inactive' ?></td>
            <td><form method="post"><?= $csrf ?><input type="hidden" name="action" value="reason_toggle"><input type="hidden" name="view" value="reasons"><input type="hidden" name="reason_id" value="<?= intval($r['id']) ?>"><input type="hidden" name="set" value="<?= intval($r['is_active']) ? 0 : 1 ?>"><button type="submit"><?= intval($r['is_active']) ? 'Deactivate' : 'Activate' ?></button></form></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>
        <form method="post" class="inv-form">
            <?= $csrf ?><input type="hidden" name="action" value="reason_add"><input type="hidden" name="view" value="reasons">
            <label>New reason <input type="text" name="name" maxlength="60" required></label>
            <label>Direction <select name="direction"><option value="BOTH">Both</option><option value="IN">Raise only</option><option value="OUT">Lower only</option></select></label>
            <label class="inv-check"><input type="checkbox" name="needs_remarks" value="1"> Remarks required</label>
            <button type="submit">Add reason</button>
        </form>
    </section>

<?php elseif ($view === 'receive' || $view === 'transfer' || $view === 'count'):
    $rows = $view === 'count' ? $itemsStock() : $itemsActive(); ?>
    <section class="inv-card">
        <h2><?= supply_h($views[$view]) ?></h2>
        <?= $catSelect($view) ?>
        <?php if (!$rows): ?><p class="inv-empty">No active items in this category.</p><?php else: ?>
        <form method="post" class="inv-form" autocomplete="off">
            <?= $csrf ?><input type="hidden" name="action" value="<?= $view ?>"><input type="hidden" name="view" value="<?= $view ?>"><input type="hidden" name="cat" value="<?= supply_h($cat) ?>">
            <?php if ($view === 'transfer'): $tk = bin2hex(random_bytes(16)); $_SESSION['inv_tok'] = array_slice((array)($_SESSION['inv_tok'] ?? []), -19, null, true); $_SESSION['inv_tok'][$tk] = 1; ?><input type="hidden" name="tok" value="<?= $tk ?>"><?php endif; ?>
            <?php if ($view === 'receive'): ?>
                <label>DR number <input type="text" name="dr_no" maxlength="60" required></label>
                <label>Supplier <input type="text" name="supplier" maxlength="160"></label>
                <label>Delivery date <input type="date" name="delivered_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
                <label>Remarks <input type="text" name="remarks" maxlength="255"></label>
            <?php elseif ($view === 'transfer'): ?>
                <label>Transfer to <select name="dest" required><option value="">Choose a branch or section</option>
                    <optgroup label="Sections"><?php foreach ($sections as $s): ?><option value="<?= supply_h($s) ?>"><?= supply_h($s) ?></option><?php endforeach; ?></optgroup>
                    <?php foreach (inv_branch_map() as $ar => $codes): ?><optgroup label="<?= supply_h($ar) ?>"><?php foreach ($codes as $c): ?><option value="<?= supply_h($c) ?>"><?= supply_h($c) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
                </select></label>
            <?php else: ?>
                <p class="inv-help">Enter what you counted. Only changed lines post a "Count correction". If stock moved since this sheet opened, nothing is saved.</p>
            <?php endif; ?>
            <table class="inv-table"><thead><tr><th>Item</th><th>On hand</th><th>Available</th><th><?= $view === 'count' ? 'Counted' : 'Qty' ?></th></tr></thead><tbody>
            <?php foreach ($rows as $r): $id = intval($r['id']); ?>
                <tr><td><label for="q<?= $id ?>"><?= supply_h($r['item_description']) ?></label> <small><?= supply_h($r['uom']) ?></small></td><td><?= inv_num($r['on_hand_qty']) ?></td><td><?= inv_num($r['available']) ?></td>
                <td><?php if ($view === 'count'): ?><input type="hidden" name="snap[<?= $id ?>]" value="<?= supply_h($r['on_hand_qty']) ?>"><input id="q<?= $id ?>" type="number" name="count[<?= $id ?>]" min="0" step="0.01" value="<?= supply_h((float)$r['on_hand_qty']) ?>">
                <?php else: ?><input id="q<?= $id ?>" type="number" name="qty[<?= $id ?>]" min="0" step="0.01"<?= $view === 'transfer' ? ' max="' . supply_h(max(0, (float)$r['available'])) . '"' : '' ?>><?php endif; ?></td></tr>
            <?php endforeach; ?></tbody></table>
            <button type="submit"><?= $view === 'receive' ? 'Receive delivery' : ($view === 'transfer' ? 'Post transfer' : 'Post count') ?></button>
        </form><?php endif; ?>
    </section>

<?php elseif ($view === 'kits'):
    $tab = in_array($_GET['tab'] ?? '', ['all', 'sections', 'ocampos', 'sw'], true) ? $_GET['tab'] : 'all';
    $area = isset(inv_branch_map()[(string)(is_scalar($_GET['area'] ?? '') ? ($_GET['area'] ?? '') : '')]) ? $_GET['area'] : '';
    $reqs = array_filter(ms_requesters($conn, date('Y-m')), function ($r) use ($tab, $area) {
        $isSec = $r['requester_type'] === 'SECTION';
        $co = $isSec ? '' : inv_branch_company($r['requester_name']);
        if ($tab === 'sections' && !$isSec) return false;
        if ($tab === 'ocampos' && $co !== 'OCAMPOS') return false;
        if ($tab === 'sw' && ($isSec || $co === 'OCAMPOS')) return false;
        return $area === '' || (!$isSec && inv_branch_area($r['requester_name']) === $area);
    });
    $selT = (string)($_GET['type'] ?? ''); $selN = (string)($_GET['name'] ?? '');
    $allItems = $itemsActive(); ?>
    <section class="inv-card">
        <h2>Monthly kits</h2>
        <nav class="inv-chips" aria-label="Requester group">
            <?php foreach (['all' => 'All', 'sections' => 'Sections', 'ocampos' => 'Ocampos', 'sw' => 'SW'] as $k => $l): ?><a href="inventory.php?view=kits&amp;tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="true" class="is-active"' : '' ?>><?= $l ?></a><?php endforeach; ?>
        </nav>
        <?php if ($tab === 'sw' || $tab === 'all'): ?><form method="get" class="inv-filter"><input type="hidden" name="view" value="kits"><input type="hidden" name="tab" value="<?= supply_h($tab) ?>"><label>Area <select name="area" onchange="this.form.submit()"><option value="">All areas</option><?php foreach (array_keys(inv_branch_map()) as $ar): if ($ar === 'OCAMPOS') continue; ?><option<?= $ar === $area ? ' selected' : '' ?>><?= supply_h($ar) ?></option><?php endforeach; ?></select></label><noscript><button type="submit">Apply</button></noscript></form><?php endif; ?>
        <?php if (!$reqs): ?><p class="inv-empty">No requesters in this group yet.</p><?php else: ?>
        <ul class="inv-list"><?php foreach ($reqs as $r): ?><li><a href="inventory.php?<?= supply_h(http_build_query(['view' => 'kits', 'tab' => $tab, 'area' => $area, 'type' => $r['requester_type'], 'name' => $r['requester_name']])) ?>"<?= $r['requester_type'] === $selT && $r['requester_name'] === $selN ? ' aria-current="true"' : '' ?>><?= supply_h($r['requester_name']) ?></a> <small><?= intval($r['items']) ?> item(s)</small></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <details class="inv-add"><summary>Add requester</summary>
            <form method="post" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="kit_add"><input type="hidden" name="view" value="kits">
                <label>Type <select name="requester_type"><option value="SECTION">Section</option><option value="BRANCH">Branch</option></select></label>
                <label>Name <input type="text" name="requester_name" maxlength="80" required></label>
                <label>First item <select name="item_id" required><option value="">Choose an item</option><?php foreach ($allItems as $o): ?><option value="<?= intval($o['id']) ?>"><?= supply_h($o['item_description']) ?></option><?php endforeach; ?></select></label>
                <label>Qty per month <input type="number" name="qty_per_month" min="0.01" step="0.01" required></label>
                <button type="submit">Add requester</button></form>
        </details>
    </section>
    <?php if ($selN !== ''): $lines = ms_allotments($conn, $selT, $selN); ?>
    <section class="inv-card">
        <h2>Kit: <?= supply_h($selN) ?></h2>
        <form method="post" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="kit_save"><input type="hidden" name="view" value="kits"><input type="hidden" name="requester_type" value="<?= supply_h($selT) ?>"><input type="hidden" name="requester_name" value="<?= supply_h($selN) ?>">
            <?php if (!$lines): ?><p class="inv-empty">This kit has no items yet.</p><?php else: ?>
            <table class="inv-table"><thead><tr><th>Item</th><th>Qty per month (0 removes)</th><th>Available</th></tr></thead><tbody>
            <?php foreach ($lines as $l): if (!intval($l['is_active'])) continue; $id = intval($l['supply_item_id']); ?><tr><td><label for="k<?= $id ?>"><?= supply_h($l['item_description']) ?></label></td><td><input id="k<?= $id ?>" type="number" name="qty[<?= $id ?>]" min="0" step="0.01" value="<?= supply_h((float)$l['qty_per_month']) ?>"></td><td><?= inv_num($l['available']) ?></td></tr><?php endforeach; ?>
            </tbody></table><?php endif; ?>
            <label>Add item <select name="new_item"><option value="">None</option><?php foreach ($allItems as $o): ?><option value="<?= intval($o['id']) ?>"><?= supply_h($o['item_description']) ?></option><?php endforeach; ?></select></label>
            <label>Qty <input type="number" name="new_qty" min="0" step="0.01"></label>
            <button type="submit">Save kit</button>
        </form>
        <form method="post" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="kit_copy"><input type="hidden" name="view" value="kits"><input type="hidden" name="requester_type" value="<?= supply_h($selT) ?>"><input type="hidden" name="requester_name" value="<?= supply_h($selN) ?>">
            <label>Copy from <select name="source" required><option value="">Choose a kit</option><?php foreach (ms_requesters($conn, date('Y-m')) as $r): if ($r['items'] < 1 || ($r['requester_type'] === $selT && $r['requester_name'] === $selN)) continue; ?><option value="<?= supply_h($r['requester_type'] . '|' . $r['requester_name']) ?>"><?= supply_h($r['requester_name']) ?></option><?php endforeach; ?></select></label>
            <button type="submit">Copy items</button>
        </form>
    </section>
    <?php endif; ?>

<?php elseif ($view === 'need'): $rows = inv_monthly_need($conn); ?>
    <section class="inv-card">
        <h2>Monthly need vs available</h2>
        <?php if (!$rows): ?><p class="inv-empty">No active monthly kits yet.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Item</th><th>Sections</th><th>Ocampos</th><th>SW</th><th>Total need</th><th>Available</th><th>Short</th></tr></thead><tbody>
        <?php foreach ($rows as $r): $short = max(0, $r['total'] - (float)$r['available']); ?><tr><td><?= supply_h($r['item_description']) ?> <small><?= supply_h($r['uom']) ?></small></td><td><?= inv_num($r['sections']) ?></td><td><?= inv_num($r['ocampos']) ?></td><td><?= inv_num($r['sw']) ?></td><td><?= inv_num($r['total']) ?></td><td><?= inv_num($r['available']) ?></td><td><?= $short > 0 ? '<span class="inv-short">' . inv_num($short) . '</span>' : '-' ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>

<?php elseif ($view === 'reorder'):
    $rows = array_filter($itemsActive(), function ($r) { return (float)$r['available'] <= (float)$r['threshold_qty']; }); ?>
    <section class="inv-card">
        <h2>Reorder</h2>
        <?php if (!$rows): ?><p class="inv-empty">Nothing is at or below its threshold.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Item</th><th>Available</th><th>Threshold</th><th>Target</th><th>Suggested order</th><th>Supplier</th></tr></thead><tbody>
        <?php foreach ($rows as $r): $t = (float)$r['target_stock_qty']; ?><tr><td><?= supply_h($r['item_description']) ?> <small><?= supply_h($r['uom']) ?></small></td><td><?= inv_num($r['available']) ?></td><td><?= inv_num($r['threshold_qty']) ?></td><td><?= $t > 0 ? inv_num($t) : '-' ?></td><td><?= $t > 0 ? inv_num(max(0, $t - (float)$r['available'])) : 'Set a target' ?></td><td><?= supply_h($r['preferred_supplier'] ?? '') ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>

<?php elseif ($view === 'summary'):
    $mLabels = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']; ?>
    <section class="inv-card">
        <h2>Summary <small><?= supply_h($from) ?> to <?= supply_h($to) ?></small></h2>
        <form method="get" class="inv-filter inv-periods">
            <input type="hidden" name="view" value="summary">
            <fieldset><legend>Period</legend><?php foreach (['m' => 'Monthly', 'q' => 'Quarterly', 'y' => 'Yearly'] as $k => $l): ?><label class="inv-check"><input type="radio" name="ptype" value="<?= $k ?>"<?= $k === $ptype ? ' checked' : '' ?> onchange="this.form.querySelectorAll('[name=&quot;sel[]&quot;]').forEach(function(c){c.disabled=true});this.form.submit()"> <?= $l ?></label><?php endforeach; ?></fieldset>
            <fieldset><legend><?= $ptype === 'm' ? 'Months' : ($ptype === 'q' ? 'Quarters' : 'Years') ?></legend>
                <button type="button" onclick="this.form.querySelectorAll('[name=&quot;sel[]&quot;]').forEach(function(c){c.checked=true})">All</button>
                <button type="button" onclick="this.form.querySelectorAll('[name=&quot;sel[]&quot;]').forEach(function(c){c.checked=false})">Clear</button>
                <?php foreach ($opts as $o): ?><label class="inv-check"><input type="checkbox" name="sel[]" value="<?= $o ?>"<?= in_array($o, $sel, true) ? ' checked' : '' ?>> <?= supply_h($ptype === 'm' ? $mLabels[$o - 1] : ($ptype === 'q' ? 'Q' . $o : (string)$o)) ?></label><?php endforeach; ?>
            </fieldset>
            <div class="inv-periods-actions"><button type="submit">Apply</button>
            <a class="inv-btn" href="inventory.php?<?= supply_h(http_build_query(['view' => 'summary', 'ptype' => $ptype, 'sel' => $sel, 'download' => 1])) ?>">Download report</a></div>
        </form>
        <?php if (!$summary): ?><p class="inv-empty">No items for this period.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Item</th><th>Opening</th><th>In</th><th>Out</th><th>Closing</th></tr></thead><tbody>
        <?php foreach ($summary as $r): ?><tr><td><?= supply_h($r['item_description']) ?> <small><?= supply_h($r['uom']) ?></small></td><td><?= inv_num($r['opening']) ?></td><td><?= inv_num($r['in_qty']) ?></td><td><?= inv_num($r['out_qty']) ?></td><td><?= inv_num($r['closing']) ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>

<?php elseif ($view === 'dead'):
    $rows = []; $res = mysqli_query($conn, "SELECT i.item_code, i.item_description, i.uom, i.on_hand_qty, (SELECT MAX(m.created_at) FROM office_supply_movements m WHERE m.supply_item_id=i.id AND m.after_on_hand<m.before_on_hand) AS last_out FROM office_supply_items i WHERE i.is_active=1 AND i.on_hand_qty>0 HAVING last_out IS NULL OR last_out < DATE_SUB(NOW(), INTERVAL 90 DAY) ORDER BY last_out, i.item_description");
    while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r; ?>
    <section class="inv-card">
        <h2>Dead stock <small>no stock out in 90 days</small></h2>
        <?php if (!$rows): ?><p class="inv-empty">Every item with stock moved out in the last 90 days.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Item</th><th>On hand</th><th>Last stock out</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td><?= supply_h($r['item_description']) ?> <small><?= supply_h($r['item_code']) ?></small></td><td><?= inv_num($r['on_hand_qty']) ?> <?= supply_h($r['uom']) ?></td><td><?= $r['last_out'] ? supply_h(date('M j, Y', strtotime($r['last_out']))) : 'Never' ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>

<?php elseif ($view === 'categories'):
    $list = []; $res = mysqli_query($conn, "SELECT id, name, is_active FROM office_supply_categories ORDER BY name");
    while ($res && ($r = mysqli_fetch_assoc($res))) $list[] = $r;
    $catN = []; $uomN = [];
    $res = mysqli_query($conn, "SELECT category, COUNT(*) FROM office_supply_items GROUP BY category");
    while ($res && ($r = mysqli_fetch_row($res))) $catN[strtoupper((string)$r[0])] = intval($r[1]);
    $res = mysqli_query($conn, "SELECT uom, COUNT(*) FROM office_supply_items GROUP BY uom");
    while ($res && ($r = mysqli_fetch_row($res))) $uomN[strtoupper((string)$r[0])] = intval($r[1]);
    $res = mysqli_query($conn, "SELECT name FROM office_supply_uoms WHERE is_active=1"); // units added here but not used by any item yet
    while ($res && ($r = mysqli_fetch_row($res))) $uomN += [strtoupper((string)$r[0]) => 0];
    ksort($uomN); ?>
    <section class="inv-card">
        <h2>Categories &amp; UOM</h2>
        <p class="inv-help">Groups and units used by supply items. Saved through the Admin Office Supplies page.</p>
        <div class="inv-two">
        <div><h3>Categories</h3>
        <form method="post" action="admin_supplies.php" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="list_type" value="CATEGORY"><input type="hidden" name="operation" value="ADD">
            <label>New category <input type="text" name="name" maxlength="100" required></label><button type="submit">Add</button></form>
        <?php if (!$list): ?><p class="inv-empty">No categories yet.</p><?php else: ?>
        <table class="inv-table inv-cats"><thead><tr><th>Name</th><th>Items</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($list as $r): ?><tr><td><?= supply_h($r['name']) ?></td><td><?= $catN[strtoupper($r['name'])] ?? 0 ?></td><td><?= intval($r['is_active']) ? 'Active' : 'Inactive' ?></td><td><form method="post" action="admin_supplies.php"><?= $csrf ?><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="list_type" value="CATEGORY"><input type="hidden" name="operation" value="TOGGLE"><input type="hidden" name="list_id" value="<?= intval($r['id']) ?>"><button type="submit"><?= intval($r['is_active']) ? 'Deactivate' : 'Activate' ?></button></form></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?></div>
        <div><h3>Units of measure</h3>
        <form method="post" action="admin_supplies.php" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="list_type" value="UOM"><input type="hidden" name="operation" value="ADD">
            <label>New unit <input type="text" name="name" maxlength="30" required></label><button type="submit">Add</button></form>
        <?php if (!$uomN): ?><p class="inv-empty">No units yet.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Unit</th><th>Items</th></tr></thead><tbody>
        <?php foreach ($uomN as $u => $c): ?><tr><td><?= supply_h($u) ?></td><td><?= $c ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?></div>
        </div>
    </section>

<?php elseif ($view === 'add'): ?>
    <section class="inv-card">
        <h2>Add item</h2>
        <p class="inv-help">Saved through the Admin Office Supplies page. Record stock afterwards with Receive Delivery or Adjust.</p>
        <form method="post" action="admin_supplies.php" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="save_supply_item"><input type="hidden" name="is_active" value="1">
            <label>Item description <input type="text" name="item_description" maxlength="180" required></label>
            <label>Category <input type="text" name="category" maxlength="100" list="inv-cats" required></label><datalist id="inv-cats"><?php foreach ($categories as $c): ?><option value="<?= supply_h($c) ?>"><?php endforeach; ?></datalist>
            <label>UOM <input type="text" name="uom" maxlength="30" required></label>
            <label>Threshold <input type="number" name="threshold_qty" min="0" step="0.01" value="0"></label>
            <label>Target stock <input type="number" name="target_stock_qty" min="0" step="0.01" value="0"></label>
            <label>Preferred supplier <input type="text" name="preferred_supplier" maxlength="180"></label>
            <button type="submit">Add item</button>
        </form>
    </section>

<?php elseif ($view === 'deactivate'): $rows = $itemsActive(); ?>
    <section class="inv-card">
        <h2>Deactivate items</h2>
        <p class="inv-help">Items with reserved stock, open requests or an active monthly kit cannot be deactivated.</p>
        <?= $catSelect('deactivate') ?>
        <?php if (!$rows): ?><p class="inv-empty">No active items in this category.</p><?php else: ?>
        <table class="inv-table"><thead><tr><th>Item</th><th>On hand</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td><?= supply_h($r['item_description']) ?> <small><?= supply_h($r['item_code']) ?></small></td><td><?= inv_num($r['on_hand_qty']) ?></td><td><form method="post" action="admin_supplies.php"><?= $csrf ?><input type="hidden" name="action" value="toggle_supply_item"><input type="hidden" name="item_id" value="<?= intval($r['id']) ?>"><input type="hidden" name="active" value="0"><button type="submit">Deactivate</button></form></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>

<?php elseif ($view === 'import'): ?>
    <section class="inv-card">
        <h2>Import / Export</h2>
        <p class="inv-foot"><a class="inv-btn" href="inventory.php?view=import&amp;export=1">Export current stock</a></p>
        <h3>Import supply master</h3>
        <p class="inv-help">CSV columns: item_description, category, uom (required), item_code, threshold_qty, target_stock_qty, preferred_supplier, search_aliases, is_accountable, is_active. Run a preview first. Negative values are set to 0 and listed.</p>
        <form method="post" action="admin_supplies.php" enctype="multipart/form-data" class="inv-form"><?= $csrf ?><input type="hidden" name="action" value="import_supply_master"><input type="hidden" name="return_to" value="inventory">
            <label>CSV file <input type="file" name="master_file" accept=".csv" required></label>
            <label>Mode <select name="import_mode"><option value="ADD_ONLY">Add new items only</option><option value="UPDATE_BY_CODE">Update by item code</option></select></label>
            <label class="inv-check"><input type="checkbox" name="allow_similar" value="1"> Allow similar items</label>
            <label class="inv-check"><input type="checkbox" name="preview_only" value="1" checked> Preview only (nothing is saved)</label>
            <button type="submit">Run import</button>
        </form>
    </section>
<?php endif; ?>
</div>
<script>
/* Mobile stacked cards: copy each header label onto its cells; mark forms busy on submit (loading state). */
document.querySelectorAll('.inv-page .inv-table').forEach(function (t) {
    var h = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
    t.querySelectorAll('tbody tr').forEach(function (tr) {
        var col = 0;
        Array.prototype.forEach.call(tr.children, function (td) { if (td.colSpan === 1 && h[col]) td.setAttribute('data-l', h[col]); col += td.colSpan; });
    });
});
document.querySelectorAll('.inv-page form').forEach(function (f) { f.addEventListener('submit', function () { f.setAttribute('aria-busy', 'true'); }); });
/* Back/forward cache can restore a form that is still marked busy; clear it so the button works again. */
window.addEventListener('pageshow', function () { document.querySelectorAll('.inv-page form[aria-busy]').forEach(function (f) { f.removeAttribute('aria-busy'); }); });
/* Esc closes the open item panel / popup (same as its Close link). */
document.addEventListener('keydown', function (e) { var c = e.key === 'Escape' && document.querySelector('#inv-item .inv-x, #inv-item .inv-foot a'); if (c) location.href = c.href; });
/* Stock Status: whole row opens the item popup; backdrop click closes it; More menu closes on outside click. */
document.querySelectorAll('.inv-page tr[data-href]').forEach(function (tr) { tr.addEventListener('click', function (e) { if (!e.target.closest('a')) location.href = tr.getAttribute('data-href'); }); });
document.querySelectorAll('.inv-page .inv-ov').forEach(function (ov) { ov.addEventListener('click', function (e) { if (e.target === ov) location.href = ov.getAttribute('data-close'); }); });
document.addEventListener('click', function (e) { document.querySelectorAll('.inv-page .inv-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); }); });
</script>
</body>
</html>
