<?php
/* Monthly Supplies (V2.1042): controller + view. Rules live in helpers/monthly_supplies.php. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/monthly_supplies.php';

ordesk_require_login(); // every logged-in user; what they see depends on editor / requester below
require_csrf_for_post();

try {
    supply_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize Monthly Supplies.' : supply_h($e->getMessage()));
}

function msx_flash($type, $msg) { $_SESSION['ms_' . $type] = (string)$msg; }
function msx_take($type) { $k = 'ms_' . $type; $m = (string)($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function msx_go($query = '') { global $period; if ($period !== date('Y-m')) $query .= ($query === '' ? '?' : '&') . 'p=' . $period; header('Location: monthly_supplies.php' . $query); exit; }
function msx_forbid() { http_response_code(403); exit('You do not have access to this action.'); }
function msx_requester($raw) { $p = explode('|', is_array($raw) ? '' : (string)$raw, 2); return [$p[0] ?? '', $p[1] ?? '']; }

foreach (['p', 'tab', 'f', 'q', 'pg', 'r', 'report', 'requester', 'receiver_name', 'issued_date', 'requester_type', 'requester_name', 'note', 'm', 'k', 'u', 'hist'] as $k) { // ?x[]=y would raise "Array to string" warnings
    if (isset($_GET[$k]) && is_array($_GET[$k])) unset($_GET[$k]);
    if (isset($_POST[$k]) && is_array($_POST[$k]) && $k !== 'requester') unset($_POST[$k]);
}
$period = ms_period_pick($_POST['p'] ?? $_GET['p'] ?? ''); // ?p=YYYY-MM, default current month
$prevPeriod = ms_period_step($period, -1); // null at the earliest month (2026-01)
$nextPeriod = ms_period_step($period, 1);  // null at the current month
$canEdit = ms_can_edit();
$me = ms_session_requester(); // ['type','name'] or null (not linked)
$tabs = ['issue' => 'Dashboard', 'allot' => 'Allotments', 'stock' => 'Stock', 'history' => 'History'];
$tab = (string)($_GET['tab'] ?? 'issue');
if (!isset($tabs[$tab])) $tab = 'issue';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $editorActions = ['save_allotment', 'save_allotments', 'add_requester', 'issue', 'issue_extra'];
    if (in_array($action, $editorActions, true) && !$canEdit) msx_forbid();
    if (($action === 'flag' || $action === 'confirm_receipt' || $action === 'resubmit') && ($canEdit || !$me)) msx_forbid();
    if ($action === 'adl_decide' && !ms_is_adl()) msx_forbid();
    $back = '?tab=' . $tab;
    try {
        if ($action === 'save_allotment') {
            [$t, $n] = msx_requester($_POST['requester'] ?? '');
            ms_save_allotment($conn, $t, $n, $_POST['supply_item_id'] ?? 0, $_POST['qty_per_month'] ?? 0);
            msx_flash('success', 'Allotment saved.');
            msx_go('?tab=allot&r=' . urlencode($t . '|' . $n));
        } elseif ($action === 'save_allotments') { // one form: requester + qty[itemId] for every edited row
            [$t, $n] = msx_requester($_POST['requester'] ?? '');
            $qtys = [];
            foreach ((array)($_POST['qty'] ?? []) as $id => $q) $qtys[intval($id)] = $q;
            $count = ms_save_allotments($conn, $t, $n, $qtys);
            msx_flash('success', 'Allotments saved (' . $count . ' line' . ($count === 1 ? '' : 's') . ').');
            msx_go('?tab=allot&r=' . urlencode($t . '|' . $n));
        } elseif ($action === 'add_requester') {
            [$t, $n] = ms_add_requester($conn, $_POST['requester_type'] ?? '', $_POST['requester_name'] ?? '', $_POST['supply_item_id'] ?? 0, $_POST['qty_per_month'] ?? 0);
            msx_flash('success', 'Requester added.');
            msx_go('?tab=allot&r=' . urlencode($t . '|' . $n));
        } elseif ($action === 'issue') {
            [$t, $n] = msx_requester($_POST['requester'] ?? '');
            $back = '?tab=issue&r=' . urlencode($t . '|' . $n);
            $lines = [];
            foreach ((array)($_POST['lines'] ?? []) as $id => $l) {
                $l = (array)$l;
                $lines[intval($id)] = ['issue' => !empty($l['issue']), 'qty' => $l['qty'] ?? 0, 'reason' => $l['reason'] ?? ''];
            }
            $count = ms_issue($conn, $period, $t, $n, $lines, '', 'MONTHLY', 0, '');
            msx_flash('success', "Monthly kit released ({$count} item" . ($count === 1 ? '' : 's') . ').');
            msx_go($back);
        } elseif ($action === 'issue_extra') {
            $flagId = intval($_POST['flag_id'] ?? 0);
            $res = mysqli_query($conn, "SELECT requester_type, requester_name, supply_item_id, period FROM supply_runout_flags WHERE id={$flagId} LIMIT 1");
            $flag = $res ? mysqli_fetch_assoc($res) : null;
            if (!$flag) throw new RuntimeException('This flag no longer exists.');
            $back = '?tab=issue';
            $lines = [intval($flag['supply_item_id']) => ['issue' => true, 'qty' => $_POST['qty'] ?? 0]];
            ms_issue($conn, $flag['period'], $flag['requester_type'], $flag['requester_name'], $lines, '', 'EXTRA', $flagId, '');
            msx_flash('success', 'Extra supply released.');
            msx_go($back);
        } elseif ($action === 'confirm_receipt') {
            ms_confirm_receipt($conn, $period, $me['type'], $me['name'], $_POST['receiver_name'] ?? '');
            msx_flash('success', 'Thank you. Receipt confirmed.');
            msx_go();
        } elseif ($action === 'flag') {
            ms_flag($conn, $period, $me['type'], $me['name'], $_POST['supply_item_id'] ?? 0, $_POST['note'] ?? '', $_FILES['photos'] ?? null);
            $adlTo = $me['type'] === 'BRANCH' ? ms_adl_for_branch($conn, $me['name']) : null;
            msx_flash('success', $adlTo ? 'Sent to your ADL, ' . $adlTo['name'] . '. Admin gets it after the ADL approves.' : 'Flag sent to the Admin section.');
            msx_go();
        } elseif ($action === 'resubmit') {
            ms_resubmit($conn, $_POST['flag_id'] ?? 0, $me['type'], $me['name'], $_POST['note'] ?? '', $_FILES['photos'] ?? null);
            msx_flash('success', 'New photo sent to your ADL.');
            msx_go();
        } elseif ($action === 'adl_decide') {
            $dec = strtoupper((string)($_POST['decision'] ?? ''));
            ms_adl_decide($conn, $_POST['flag_id'] ?? 0, intval($_SESSION['user_id'] ?? 0), $dec, $_POST['adl_note'] ?? '', !empty($_POST['site_visit']), $_FILES['adl_photos'] ?? null);
            msx_flash('success', ['APPROVE' => 'Approved. It now goes to Admin Office.', 'RESUBMIT' => 'Sent back to the branch for a new photo.', 'REJECT' => 'Rejected. The branch cannot report this item again this month.'][$dec] ?? 'Saved.');
            msx_go('?tab=adl');
        } else {
            msx_flash('error', 'Unknown action.');
            msx_go($back);
        }
    } catch (RuntimeException $e) {
        if ($e->getCode() === 403) msx_forbid();
        msx_flash('error', $e->getMessage());
        msx_go($back);
    } catch (Throwable $e) {
        error_log('monthly_supplies: ' . $e->getMessage());
        msx_flash('error', 'Something went wrong. Please try again.');
        msx_go($back);
    }
}

/* ---- View data ---- */
$success = msx_take('success');
$error = msx_take('error');
$requesters = $kit = $allotRows = $itemOptions = $flags = $history = $myKit = $myHist = $history = $adlQueue = $adlFiles = $flagFiles = [];
$myAdl = null;
$alerts = ['low' => [], 'short' => [], 'items' => []];
$selected = null; // ['type','name'] chosen with ?r=TYPE|name (editors only)
$loadError = '';
try {
    if ($canEdit) {
        $requesters = ms_requesters($conn, $period);
        [$st, $sn] = msx_requester($_GET['r'] ?? '');
        foreach ($requesters as $r) if ($r['requester_type'] === $st && $r['requester_name'] === $sn) $selected = ['type' => $st, 'name' => $sn];
        if (!$selected && $requesters && in_array($tab, ['issue', 'allot'], true)) $selected = ['type' => $requesters[0]['requester_type'], 'name' => $requesters[0]['requester_name']];
        $alerts = ms_stock_alerts($conn);
        if ($tab === 'issue') {
            $flags = ms_open_flags($conn, $period);
            $flagFiles = ms_flag_files($conn, array_column($flags, 'id'));
            if ($selected) { $kit = ms_kit($conn, $period, $selected['type'], $selected['name']); $selLed = ms_ledgers($conn, $period, $selected['type'], $selected['name']); }
        } elseif ($tab === 'allot') {
            if ($selected) $allotRows = ms_allotments($conn, $selected['type'], $selected['name']);
            // search-with-chips picker: category + name + uom + on_hand (physical) / available (on hand minus reserved)
            $res = mysqli_query($conn, "SELECT id, item_code, item_description, uom, category, on_hand_qty AS on_hand, (on_hand_qty - reserved_qty) AS available FROM office_supply_items WHERE is_active=1 ORDER BY category, item_description");
            while ($res && ($r = mysqli_fetch_assoc($res))) $itemOptions[] = $r;
        } elseif ($tab === 'history') {
            $hMonth = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : '';
            $hKind = in_array($_GET['k'] ?? '', ['MONTHLY', 'EXTRA'], true) ? $_GET['k'] : '';
            $hUnc = !empty($_GET['u']);
            $hPg = max(1, intval($_GET['pg'] ?? 1));
            [$history, $hTotal] = ms_releases($conn, ['type' => $selected['type'] ?? '', 'name' => $selected['name'] ?? '', 'period' => $hMonth, 'kind' => $hKind, 'unconfirmed' => $hUnc], $hPg, 15);
            $hPages = max(1, (int)ceil($hTotal / 15));
            $hMonths = [];
            $res = mysqli_query($conn, 'SELECT DISTINCT period FROM supply_monthly_issues ORDER BY period DESC LIMIT 36');
            while ($res && ($r = mysqli_fetch_row($res))) $hMonths[] = $r[0];
        }
    } elseif ($me) {
        if ($me['type'] === 'BRANCH') $myAdl = ms_adl_for_branch($conn, $me['name']);
        $myKit = ms_kit($conn, $period, $me['type'], $me['name']);
        $myLed = ms_ledgers($conn, $period, $me['type'], $me['name']);
        $histAll = !empty($_GET['hist']);
        $myPg = $histAll ? max(1, intval($_GET['pg'] ?? 1)) : 1;
        [$myHist, $myTotal] = ms_releases($conn, ['type' => $me['type'], 'name' => $me['name'], 'period' => $histAll ? '' : $period, 'issued_only' => true], $myPg, $histAll ? 15 : 5);
        $myPages = $histAll ? max(1, (int)ceil($myTotal / 15)) : 1;
    } elseif (ms_is_adl()) {
        $adlQueue = ms_adl_queue($conn, intval($_SESSION['user_id'] ?? 0));
        $adlFiles = ms_flag_files($conn, array_column($adlQueue, 'id'));
    }
} catch (Throwable $e) {
    error_log('monthly_supplies view: ' . $e->getMessage());
    $loadError = 'Unable to load Monthly Supplies. Please refresh the page.';
}
$isAdlView = !$canEdit && !$me && ms_is_adl();
$pageTitle = $canEdit ? 'Monthly Supplies' : ($isAdlView ? 'ADL review' : 'My Monthly Supplies');
$periodLabel = date('F Y', strtotime($period . '-01'));
$csrf = csrf_field();

/* ---- Display-only counts and helpers ---- */
function msx_day($dt) { $t = strtotime((string)$dt); return $t ? date('M j', $t) : ''; }
function msx_num($n) { return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.'); }
/* Item name as a real button + the inline Stock Ledger panel after its row (toggled by the script at the bottom). */
function msx_ledbtn($id, $label) { return '<button type="button" class="ms-ledbtn" data-led="ms-led-' . intval($id) . '" aria-expanded="false" aria-controls="ms-led-' . intval($id) . '">' . supply_h($label) . '</button>'; }
function msx_ledger($id, $uom, $led, $periodLabel) { $rows = $led['rows'] ?? []; $begin = (float)($led['begin'] ?? 0); ?>
<div class="ms-led" id="ms-led-<?= intval($id) ?>" hidden>
    <div class="ms-led-t">Stock Ledger &middot; <?= supply_h($periodLabel) ?></div>
    <div class="ms-led-w"><table class="ms-led-tb">
        <thead><tr><th>Date</th><th>Details</th><th class="ms-r">Stock In</th><th class="ms-r">Stock Out</th><th class="ms-r">Balance</th><th>Unit</th></tr></thead>
        <tbody>
            <tr class="ms-led-b"><td></td><td>Beginning Balance</td><td></td><td></td><td class="ms-r"><?= msx_num($begin) ?></td><td><?= supply_h($uom) ?></td></tr>
            <?php foreach ($rows as $r): ?>
            <tr><td><?= supply_h(date('m/d/Y', strtotime($r['at']))) ?></td><td><?= supply_h($r['text']) ?></td><td class="ms-r"><?= $r['in'] > 0 ? msx_num($r['in']) : '' ?></td><td class="ms-r ms-low"><?= $r['out'] > 0 ? '-' . msx_num($r['out']) : '' ?></td><td class="ms-r"><?= msx_num($r['bal']) ?></td><td><?= supply_h($uom) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$rows && $begin <= 0): ?><tr><td colspan="6" class="ms-led-e">Nothing released yet this month.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php }
$counts = ms_status_counts($requesters); // all / pending / issued / none
$countIssued = $counts['issued']; $countPending = $counts['pending']; $countNone = $counts['none'];
$alertAt = []; $alertCount = 0;
foreach ($alerts['items'] as $r) { $alertAt[intval($r['id'])] = (float)$r['threshold_qty']; if ($r['is_low'] || $r['is_short']) $alertCount++; }
$tabBadges = ['issue' => $countPending, 'stock' => $alertCount];
$filters = ['all' => 'All', 'pending' => 'Pending', 'issued' => 'Released', 'none' => 'Not set up', 'flag' => 'Ran out early', 'confirm' => 'To confirm'];
$flagKeys = []; foreach ($flags as $f) $flagKeys[$f['requester_type'] . '|' . $f['requester_name']] = 1;
$unconf = ($canEdit && $tab === 'issue' && $loadError === '') ? ms_unconfirmed_map($conn, $period) : [];
$counts['flag'] = count($flagKeys); $counts['confirm'] = count($unconf);
$listMode = isset($_GET['f']); // no f = Dashboard home, f = full list
$filter = (string)($_GET['f'] ?? 'all');
if (!isset($filters[$filter])) $filter = 'all';
$shown = array_filter($requesters, function ($r) use ($filter, $flagKeys, $unconf) {
    if ($filter === 'all') return true;
    if ($filter === 'flag') return isset($flagKeys[$r['requester_type'] . '|' . $r['requester_name']]);
    if ($filter === 'confirm') return isset($unconf[$r['requester_type'] . '|' . $r['requester_name']]);
    if ($filter === 'none') return $r['status'] === 'NOT_SET_UP';
    return $filter === 'issued' ? in_array($r['status'], ['ISSUED', 'SKIPPED'], true) : $r['status'] === 'PENDING';
});
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
if ($q !== '') $shown = array_filter($shown, function ($r) use ($q) { return mb_stripos($r['requester_name'], $q) !== false; });
$perPage = 15; $pages = max(1, (int)ceil(count($shown) / $perPage)); $pg = min(max(1, intval($_GET['pg'] ?? 1)), $pages);
$shownPage = array_slice(array_values($shown), ($pg - 1) * $perPage, $perPage);
$flagsBy = [];
foreach ($flags as $f) $flagsBy[$f['requester_type'] . '|' . $f['requester_name']][] = $f;
$selKey = $selected ? $selected['type'] . '|' . $selected['name'] : '';
$selRow = null;
foreach ($requesters as $r) if ($r['requester_type'] . '|' . $r['requester_name'] === $selKey) $selRow = $r;
$kitView = $canEdit && $tab === 'issue' && $selected && isset($_GET['r']) && $loadError === '';
$kitIssued = $selRow && $selRow['issued'];
$reportId = intval($_GET['report'] ?? 0);
$addOpen = isset($_GET['add']) || !$requesters;
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= supply_h($kitView ? 'Release kit: ' . $selected['name'] : $pageTitle) ?> | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/monthly_supplies.css?v=20261218b">
</head>
<body>
<?php include "sidebar.php"; ?>
<?php
/* View-only helpers: every own link and POST form keeps the month (?p=). */
$pq = '&amp;p=' . supply_h($period);
$pIn = '<input type="hidden" name="p" value="' . supply_h($period) . '">';
$today = date('Y-m-d');
$fixedSet = array_flip(ms_fixed_sections());
$lastIssued = [];
if ($kitView) {
    // shortcut: scans the latest 500 issue rows; add a per-item MAX(issued_at) query if older kits start showing "-"
    try {
        foreach (ms_history($conn, 500) as $h) {
            $hid = intval($h['supply_item_id']);
            if ($h['status'] === 'ISSUED' && $h['requester_type'] === $selected['type'] && $h['requester_name'] === $selected['name'] && $h['period'] <= $period && !isset($lastIssued[$hid])) $lastIssued[$hid] = $h['issued_at'];
        }
    } catch (Throwable $e) { error_log('monthly_supplies last issued: ' . $e->getMessage()); }
}
$got = null; $reportRow = null; $resubRow = null; $resubId = intval($_GET['resubmit'] ?? 0);
$needConfirm = (!$canEdit && $me) ? ms_unconfirmed($conn, $period, $me['type'], $me['name']) : 0;
if (!$canEdit && $me) foreach ($myKit as $k) { if (!$got && $k['issue_status'] === 'ISSUED') $got = $k; if (intval($k['supply_item_id']) === $reportId && $k['flag_stage'] === '' && ($me['type'] !== 'BRANCH' || $myAdl)) $reportRow = $k;
    if (intval($k['flag_id']) === $resubId && $k['flag_stage'] === 'RETURNED') $resubRow = $k; }
/* One row per release; the item list opens inline (details/summary), so rows never multiply with items. */
function msx_release_list(array $rels, $showWho, $label) { ?>
    <div class="card ms-tbl ms-g-rel<?= $showWho ? ' ms-g-rel-who' : '' ?>" role="table" aria-label="<?= supply_h($label) ?>">
        <div class="ms-th" role="row"><span role="columnheader">Date</span><?php if ($showWho): ?><span role="columnheader">Released to</span><?php endif; ?><span role="columnheader">Type</span><span role="columnheader">Items</span><span role="columnheader">Received by</span></div>
        <?php foreach ($rels as $r): $n = intval($r['n_issued']); ?>
        <details class="ms-rel" role="row">
            <summary class="ms-tr">
                <b class="ms-item"><?= supply_h(msx_day($r['issued_at'])) ?><small><?= supply_h($r['period']) ?></small></b>
                <?php if ($showWho): ?><span data-label="Released to"><?= supply_h($r['requester_name']) ?></span><?php endif; ?>
                <span data-label="Type"><?= $r['kind'] === 'EXTRA' ? '<span class="ms-pill ms-pill-wait">Extra</span>' : 'Monthly kit' ?></span>
                <span data-label="Items"><?= $n ?> item<?= $n === 1 ? '' : 's' ?><?= intval($r['n_skipped']) ? ', ' . intval($r['n_skipped']) . ' skipped' : '' ?> <span class="ms-rel-go">Details</span></span>
                <span data-label="Received by"><?php if (intval($r['n_unconf']) === 0 && (string)$r['receiver_name'] !== ''): ?><?= supply_h($r['receiver_name']) ?><?php elseif ($n === 0): ?><span class="ms-muted">-</span><?php else: ?><span class="ms-muted">Not confirmed yet</span><?php endif; ?></span>
            </summary>
            <ul class="ms-rel-items">
                <?php foreach ($r['items'] as $it): ?>
                <li><?php if ($it['status'] === 'SKIPPED'): ?><s><?= supply_h($it['item_description']) ?></s> <em>Skipped<?= (string)$it['skip_reason'] !== '' ? ': ' . supply_h($it['skip_reason']) : '' ?></em><?php else: ?><b><?= msx_num($it['issued_qty']) ?></b> <?= supply_h($it['uom']) ?> <span><?= supply_h($it['item_description']) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
        <?php endforeach; ?>
        <?php if (!$rels): ?><div class="ms-none">Nothing to show.</div><?php endif; ?>
    </div>
<?php }
function msx_monthnav($base, $prev, $next, $label) {
    $out = '<div class="ms-monthnav">';
    $out .= $prev ? '<a class="btn ms-btn-s ms-arw" href="?' . $base . 'p=' . supply_h($prev) . '" aria-label="Previous month">&#9664;</a>' : '<span class="btn ms-btn-s ms-arw" aria-disabled="true" title="No earlier month">&#9664;</span>';
    $out .= '<div class="ms-month">' . supply_h($label) . '</div>';
    $out .= $next ? '<a class="btn ms-btn-s ms-arw" href="?' . $base . 'p=' . supply_h($next) . '" aria-label="Next month">&#9654;</a>' : '<span class="btn ms-btn-s ms-arw" aria-disabled="true" title="This is the current month">&#9654;</span>';
    return $out . '</div>';
}
?>
<div class="main ap-page ms-page">
    <div class="card ms-head">
        <div class="ms-head-text">
            <?php if ($kitView): ?>
            <a class="ms-back" href="?tab=issue<?= $pq ?>">&lsaquo; Dashboard</a>
            <h1>Release kit: <?= supply_h($selected['name']) ?></h1>
            <p><?= supply_h($periodLabel) ?>.<span class="ms-dt"> <?= $kitIssued ? 'Released on ' . supply_h(msx_day($selRow['issued']['issued_at'])) . ' to ' . supply_h($selRow['issued']['receiver_name'] !== '' ? $selRow['issued']['receiver_name'] : 'awaiting confirmation') . '.' : 'Untick an item to skip it, or lower the qty if ' . supply_h($selected['name']) . ' still has stock.' ?></span></p>
            <?php else: ?>
            <h1><?= supply_h($pageTitle) ?></h1>
            <p><?php if ($canEdit): ?><span class="ms-dt">Admin Office. Each section and branch has a fixed monthly allotment. No ticket needed.</span><?php elseif ($me): ?><?= supply_h($me['name']) ?>.<span class="ms-dt"> Your monthly kit is prepared by Admin. You do not need to request it.</span><span class="ms-mb"> <?= supply_h($periodLabel) ?></span><?php elseif ($isAdlView): ?>Branch "Ran out early" reports waiting for your decision.<?php else: ?>Your monthly kit is prepared by Admin.<?php endif; ?></p>
            <?php if (!$canEdit && $me): ?><span class="ms-pill ms-mb <?= $got ? 'ms-pill-ok' : 'ms-pill-wait' ?>"><?= $got ? ($needConfirm ? 'Released ' : 'Received ') . supply_h(msx_day($got['issued_at'])) : 'Not released yet' ?></span><?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($kitView): ?>
        <span class="ms-pill ms-pill-lg <?= $kitIssued ? 'ms-pill-ok' : 'ms-pill-wait' ?>"><?= $kitIssued ? 'Released' : 'Pending' ?></span>
        <?php elseif ($canEdit): ?>
        <nav class="ms-tabs" aria-label="Monthly Supplies">
            <?php foreach ($tabs as $k => $label): ?>
            <a class="btn ms-tab<?= $k === $tab ? ' ms-tab-on' : '' ?>" href="?tab=<?= $k ?><?= $pq ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= supply_h($label) ?><?php if (!empty($tabBadges[$k])): ?> <span class="ms-bd"><?= intval($tabBadges[$k]) ?></span><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
        <?php elseif ($me): ?>
        <?= msx_monthnav('', $prevPeriod, $nextPeriod, $periodLabel) ?>
        <?php endif; ?>
    </div>

    <?php if ($success !== ''): ?><div class="ms-alert ms-alert-ok" role="status"><?= supply_h($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="ms-alert ms-alert-bad" role="alert"><?= supply_h($error) ?></div><?php endif; ?>

    <?php if ($loadError !== ''): ?>
    <div class="card ms-empty" role="alert"><h2>Something went wrong</h2><p><?= supply_h($loadError) ?></p><a class="btn ms-btn-s" href="monthly_supplies.php?p=<?= supply_h($period) ?>">Try again</a></div>

    <?php elseif ($kitView): /* ---- MS-3 Issue kit ---- */ ?>
        <?php foreach ($flagsBy[$selKey] ?? [] as $f): $fid = intval($f['id']); ?>
        <form method="post" class="card ms-flag">
            <?= $csrf ?><?= $pIn ?>
            <input type="hidden" name="flag_id" value="<?= $fid ?>">
            <div class="ms-flag-text">
                <b class="ms-low"><span class="ms-dt"><?= supply_h($f['requester_name']) ?> reported: </span><?= supply_h($f['item_description']) ?> ran out early</b>
                <?php if ($f['adl_stage'] === 'APPROVED'): ?><small><span class="ms-pill ms-pill-ok">Approved by ADL <?= supply_h($f['adl_name']) ?></span><?= $f['adl_site_visit'] ? ' <span class="ms-pill ms-pill-ok">Site visit verified</span>' : '' ?><?= $f['adl_note'] ? ' ' . supply_h($f['adl_note']) : '' ?></small><div class="ms-thumbs"><?php foreach ($flagFiles[$fid] ?? [] as $fl): if ($f['adl_site_visit'] && $fl['kind'] !== 'ADL') continue; ?><a href="ms_flag_file.php?id=<?= intval($fl['id']) ?>" target="_blank" rel="noopener"><img src="ms_flag_file.php?id=<?= intval($fl['id']) ?>" alt="<?= $fl['kind'] === 'ADL' ? 'ADL photo' : 'Branch photo' ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
                <small><?= supply_h(msx_day($f['flagged_at'])) ?><?= $f['flagged_at'] ? ', ' . supply_h(date('g:i A', strtotime($f['flagged_at']))) : '' ?>. <?= $f['note'] !== null && $f['note'] !== '' ? supply_h($f['note']) . '. ' : '' ?><?= msx_num($f['available']) ?> <?= supply_h($f['uom']) ?> on hand. Need to issue an extra?</small>
            </div>
            <div class="ms-flag-form">
                <div class="ms-field ms-f-qty"><label class="ms-lb" for="ms-xq-<?= $fid ?>">Extra qty <i>*</i></label><input id="ms-xq-<?= $fid ?>" type="number" name="qty" min="0.01" step="0.01" value="<?= msx_num($f['qty_per_month'] ?? 1) ?: 1 ?>" required></div>
                <div class="ms-actions"><button class="btn ms-btn-s" type="submit" name="action" value="issue_extra">Release extra</button></div>
            </div>
        </form>
        <?php endforeach; ?>
        <?php /* Kit already released + open "ran out early" flags: Admin only needs the flagged item(s), not the whole kit again. */
        $extrasOnly = $kitIssued && !empty($flagsBy[$selKey]) && !isset($_GET['full']); ?>
        <?php if ($extrasOnly): ?>
        <p class="ms-note"><a href="?tab=issue&amp;r=<?= urlencode($selKey) ?>&amp;full=1<?= $pq ?>">Show the full kit</a></p>
        <?php else: ?>
        <form method="post" class="ms-kitform">
            <?= $csrf ?><?= $pIn ?>
            <input type="hidden" name="action" value="issue">
            <input type="hidden" name="requester" value="<?= supply_h($selKey) ?>">
            <div class="card ms-tbl ms-g-kit" role="table" aria-label="Kit items">
                <div class="ms-th" role="row"><span role="columnheader"><span class="ms-sr">Release</span></span><span role="columnheader">Item</span><span role="columnheader">Unit</span><span role="columnheader">Allotted</span><span role="columnheader"><?= $kitIssued ? 'Issued' : 'Issue qty' ?></span><span role="columnheader"><?= $kitIssued ? 'On hand' : 'Stock after' ?></span><span role="columnheader">Last issued</span></div>
                <?php foreach ($kit as $k): $iid = intval($k['supply_item_id']); $left = (float)$k['available'] - (float)$k['qty_per_month']; $last = isset($lastIssued[$iid]) ? msx_day($lastIssued[$iid]) : '-'; ?>
                <div class="ms-tr ms-kitrow" role="row">
                    <?php if ($kitIssued): ?>
                    <span role="cell" class="ms-k-cb"></span>
                    <b role="cell" class="ms-item ms-k-item"><?= msx_ledbtn($iid, $k['item_description']) ?></b>
                    <span role="cell" class="ms-k-unit"><?= supply_h($k['uom']) ?></span>
                    <span role="cell" class="ms-k-allot"><?= msx_num($k['qty_per_month']) ?></span>
                    <span role="cell" class="ms-k-qty"><?php if ($k['issue_status'] === 'SKIPPED'): ?><span class="ms-pill ms-pill-off">Skipped</span><?php elseif ($k['issued_qty'] === null): ?>-<?php else: ?><span class="ms-mb">Issued </span><?= msx_num($k['issued_qty']) ?><?php endif; ?></span>
                    <span role="cell" class="ms-k-after"><span class="ms-mb">on hand </span><?= msx_num($k['available']) ?></span>
                    <span role="cell" class="ms-k-last"><?= supply_h($last) ?></span>
                    <?php else: ?>
                    <span role="cell" class="ms-k-cb"><input class="ms-cb" type="checkbox" name="lines[<?= $iid ?>][issue]" value="1" checked aria-label="Release <?= supply_h($k['item_description']) ?>"></span>
                    <b role="cell" class="ms-item ms-k-item"><?= supply_h($k['item_description']) ?></b>
                    <span role="cell" class="ms-k-unit"><?= supply_h($k['uom']) ?></span>
                    <span role="cell" class="ms-k-allot"><?= msx_num($k['qty_per_month']) ?></span>
                    <span role="cell" class="ms-k-qty">
                        <span class="ms-stp"><button type="button" data-step="-1" aria-label="Less <?= supply_h($k['item_description']) ?>">-</button><input class="ms-qty" type="number" name="lines[<?= $iid ?>][qty]" min="0" step="any" value="<?= msx_num($k['qty_per_month']) ?>" aria-label="Quantity for <?= supply_h($k['item_description']) ?>"><button type="button" data-step="1" aria-label="More <?= supply_h($k['item_description']) ?>">+</button></span>
                        <span class="ms-pill ms-pill-off ms-skip">Skipped</span>
                        <input class="ms-reason" type="text" name="lines[<?= $iid ?>][reason]" maxlength="255" placeholder="Skip reason, e.g. still has stock" aria-label="Skip reason for <?= supply_h($k['item_description']) ?>">
                    </span>
                    <span role="cell" class="ms-k-after"><span class="ms-mb">stock after </span><span class="ms-after<?= $left <= ($alertAt[$iid] ?? 0) ? ' ms-low' : ' ms-okt' ?>" data-avail="<?= msx_num($k['available']) ?>" data-alert="<?= msx_num($alertAt[$iid] ?? 0) ?>"><?= msx_num($left) ?></span></span>
                    <span role="cell" class="ms-k-last"><?= supply_h($last) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($kitIssued) msx_ledger($iid, $k['uom'], $selLed[$iid] ?? [], $periodLabel); ?>
                <?php endforeach; ?>
                <?php if (!$kit): ?><div class="ms-none">This requester has no active items. Add some in <a href="?tab=allot&amp;r=<?= urlencode($selKey) ?><?= $pq ?>">Allotments</a>.</div><?php endif; ?>
            </div>
            <?php if ($kit && !$kitIssued): ?>
            <div class="card ms-release">
                <h2 class="ms-h">Release kit</h2>
                <div class="ms-release-row">
                    <div class="ms-actions"><a class="btn ms-btn-s ms-dt" href="?tab=issue<?= $pq ?>">Cancel</a><button class="btn ms-btn-g" type="submit">Release kit (<span data-count><?= count($kit) ?> items</span>)</button></div>
                </div>
                <p class="ms-muted ms-dt">Releasing lowers stock and records one entry per item. The requester confirms receipt from their own account. Skipped items are logged with the reason. No carry-over to next month.</p>
            </div>
            <?php endif; ?>
        </form>
        <p class="ms-note ms-dt">Stock after turns red when it reaches the item's alert level.</p>
        <?php endif; ?>

    <?php elseif ($canEdit && $tab === 'issue'): /* ---- MS-6/8 Admin Dashboard: action first, capped lists; f = full list ---- */ ?>
        <div class="card ms-bar">
            <?= msx_monthnav('tab=issue' . ($listMode ? '&amp;f=' . $filter : '') . '&amp;', $prevPeriod, $nextPeriod, $periodLabel) ?>
            <?php if ($listMode): ?><a class="ms-back" href="?tab=issue<?= $pq ?>">&lsaquo; Dashboard</a><?php endif; ?>
        </div>
        <div class="ms-facts">
            <a class="ms-fact ms-fact-link" href="?tab=issue&amp;f=flag<?= $pq ?>"><small>Ran out early</small><b class="ms-low"><?= count($flags) ?></b></a>
            <a class="ms-fact ms-fact-link" href="?tab=issue&amp;f=pending<?= $pq ?>"><small>Waiting for release</small><b class="ms-warn"><?= $countPending ?></b></a>
            <a class="ms-fact ms-fact-link" href="?tab=issue&amp;f=confirm<?= $pq ?>"><small>To confirm</small><b><?= count($unconf) ?></b></a>
            <a class="ms-fact ms-fact-link" href="?tab=issue&amp;f=issued<?= $pq ?>"><small>Kits released</small><b class="ms-okt"><?= $countIssued ?> of <?= $countIssued + $countPending ?></b></a>
        </div>
        <?php if (!$listMode):
            $attn = []; // requester key => flags, most items first
            foreach ($flagsBy as $k => $fl) $attn[$k] = $fl;
            uasort($attn, function ($x, $y) { return count($y) <=> count($x); });
            $pendingRows = array_values(array_filter($requesters, function ($r) { return $r['status'] === 'PENDING'; }));
            $oldestKey = ''; $oldestAt = '';
            foreach ($unconf as $k => $u) if ($oldestAt === '' || $u['oldest'] < $oldestAt) { $oldestAt = $u['oldest']; $oldestKey = $k; }
        ?>
        <?php if ($attn): ?>
        <div class="card ms-attn ms-attn-red">
            <div class="ms-attn-head"><h2 class="ms-h ms-low">Ran out early: <?= count($flags) ?> item<?= count($flags) === 1 ? '' : 's' ?> from <?= count($attn) ?> section<?= count($attn) === 1 ? '' : 's' ?></h2></div>
            <?php foreach (array_slice($attn, 0, 5, true) as $key => $fl): ?>
            <div class="ms-attn-row">
                <b class="ms-attn-name"><?= supply_h($fl[0]['requester_name']) ?></b>
                <span class="ms-attn-tags"><?php foreach (array_slice($fl, 0, 4) as $f): ?><span class="ms-tag"><?= supply_h($f['item_description']) ?></span><?php endforeach; ?><?= count($fl) > 4 ? '<span class="ms-tag ms-tag-more">+' . (count($fl) - 4) . ' more</span>' : '' ?></span>
                <span class="ms-low ms-attn-n"><?= count($fl) ?> item<?= count($fl) === 1 ? '' : 's' ?></span>
                <a class="btn ms-btn-g ms-btn-sm" href="?tab=issue&amp;r=<?= urlencode($key) ?><?= $pq ?>"><?= count($fl) === 1 ? 'Release extra' : 'Release extras' ?></a>
            </div>
            <?php endforeach; ?>
            <?php if (count($attn) > 5 || count($flags) > 5): ?><div class="ms-attn-more"><span><?= count($attn) > 5 ? (count($attn) - 5) . ' more section' . (count($attn) - 5 === 1 ? '' : 's') : '' ?></span><a href="?tab=issue&amp;f=flag<?= $pq ?>">View all <?= count($flags) ?> reports &rsaquo;</a></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="card ms-attn">
            <div class="ms-attn-head"><h2 class="ms-h">Waiting for release: <?= count($pendingRows) ?> kit<?= count($pendingRows) === 1 ? '' : 's' ?></h2></div>
            <?php foreach (array_slice($pendingRows, 0, 5) as $r): $key = $r['requester_type'] . '|' . $r['requester_name']; $rf = $flagsBy[$key] ?? []; ?>
            <div class="ms-attn-row">
                <b class="ms-attn-name"><?= supply_h($r['requester_name']) ?><?php if ($r['requester_type'] === 'BRANCH'): ?><small>Branch</small><?php endif; ?></b>
                <span class="ms-attn-kit"><?= intval($r['items']) ?> item<?= intval($r['items']) === 1 ? '' : 's' ?></span>
                <span class="ms-attn-st"><span class="ms-pill ms-pill-wait">Pending</span><?php if ($rf): ?> <span class="ms-low ms-attn-flag"><?= count($rf) ?> ran out</span><?php endif; ?></span>
                <a class="btn ms-btn-p ms-btn-sm" href="?tab=issue&amp;r=<?= urlencode($key) ?><?= $pq ?>">Release</a>
            </div>
            <?php endforeach; ?>
            <?php if (!$pendingRows): ?><div class="ms-none">All kits for <?= supply_h($periodLabel) ?> are released.</div>
            <?php elseif (count($pendingRows) > 5): ?><div class="ms-attn-more"><span><?= count($pendingRows) - 5 ?> more pending</span><a href="?tab=issue&amp;f=pending<?= $pq ?>">View all <?= count($pendingRows) ?> &rsaquo;</a></div><?php endif; ?>
        </div>
        <?php if ($unconf): ?>
        <a class="card ms-attn-line" href="?tab=issue&amp;f=confirm<?= $pq ?>">
            <span><b>Waiting for the requester to confirm: <?= count($unconf) ?></b><small>Oldest: <?= supply_h(explode('|', $oldestKey, 2)[1] ?? '') ?>, released <?= supply_h(msx_day($oldestAt)) ?></small></span>
            <span class="btn ms-btn-s ms-btn-sm">View <?= count($unconf) ?></span>
        </a>
        <?php endif; ?>
        <?php if ($alertCount): ?>
        <a class="card ms-attn-line ms-attn-red" href="?tab=stock<?= $pq ?>">
            <span><b class="ms-low">Stock alerts: <?= $alertCount ?> item<?= $alertCount === 1 ? '' : 's' ?> low or short</b><small>The full list is in the Stock tab.</small></span>
            <span class="btn ms-btn-s ms-btn-sm">Open Stock</span>
        </a>
        <?php endif; ?>
        <p class="ms-note ms-dt">Ran out early is only a flag, not a ticket. Release extras opens that section's kit page, where you set the qty. Date is automatic.</p>
        <?php else: /* ---- full list: chips + search + 15 per page ---- */ ?>
        <div class="card ms-bar">
            <nav class="ms-chips" aria-label="Filter requesters">
                <?php foreach ($filters as $k => $label): ?>
                <a class="ms-chip<?= $k === $filter ? ' ms-chip-on' : '' ?>" href="?tab=issue&amp;f=<?= $k ?><?= $pq ?>"<?= $k === $filter ? ' aria-current="true"' : '' ?>><?= $label ?> <?= intval($counts[$k]) ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="get" class="ms-search" role="search">
                <input type="hidden" name="tab" value="issue"><input type="hidden" name="f" value="<?= supply_h($filter) ?>"><input type="hidden" name="p" value="<?= supply_h($period) ?>">
                <input type="search" name="q" value="<?= supply_h($q) ?>" maxlength="60" placeholder="Search section or branch" aria-label="Search section or branch"><button class="btn ms-btn-s" type="submit">Search</button>
            </form>
        </div>
        <div class="card ms-tbl ms-g-issue" role="table" aria-label="Requesters">
            <div class="ms-th" role="row"><span role="columnheader">Requester</span><span role="columnheader">Kit</span><span role="columnheader">Status</span><span role="columnheader">Ran out early</span><span role="columnheader">Action</span></div>
            <?php foreach ($shownPage as $r): $key = $r['requester_type'] . '|' . $r['requester_name']; $rf = $flagsBy[$key] ?? []; $st = $r['status']; $kitUrl = '?tab=issue&amp;r=' . urlencode($key) . $pq; ?>
            <div class="ms-tr" role="row">
                <span role="cell" class="ms-item ms-c-name"><b><?= supply_h($r['requester_name']) ?></b><?php if ($r['requester_type'] === 'BRANCH'): ?><small>Branch</small><?php endif; ?></span>
                <span role="cell" class="ms-c-kit"><?= $st === 'NOT_SET_UP' ? 'Not set up' : intval($r['items']) . ' item' . (intval($r['items']) === 1 ? '' : 's') ?></span>
                <span role="cell" class="ms-c-st"><?php if ($st === 'NOT_SET_UP'): ?><span class="ms-pill ms-pill-off">No allotment</span><?php elseif ($st === 'ISSUED'): ?><span class="ms-pill ms-pill-ok">Released <?= supply_h(msx_day($r['issued']['issued_at'])) ?></span><?php if (isset($unconf[$key])): ?><small class="ms-muted">Not confirmed yet</small><?php endif; ?><?php elseif ($st === 'SKIPPED'): ?><span class="ms-pill ms-pill-off">Skipped</span><?php else: ?><span class="ms-pill ms-pill-wait">Pending</span><?php endif; ?></span>
                <span role="cell" class="ms-c-flag<?= $rf ? '' : ' ms-nf' ?>"><?php if ($rf): ?><span class="ms-low"><span class="ms-mb">Ran out: </span><?= supply_h($rf[0]['item_description']) ?><small>reported <?= supply_h(msx_day($rf[0]['flagged_at'])) ?><?= count($rf) > 1 ? ', +' . (count($rf) - 1) . ' more' : '' ?></small></span><?php elseif ($st === 'NOT_SET_UP'): ?>-<?php else: ?>None<?php endif; ?></span>
                <span role="cell" class="ms-act ms-c-act"><?php if ($st === 'NOT_SET_UP'): ?><a class="btn ms-btn-s ms-btn-sm" href="?tab=allot&amp;r=<?= urlencode($key) ?><?= $pq ?>">Set up</a><?php elseif ($st === 'PENDING'): ?><a class="btn ms-btn-p ms-btn-sm" href="<?= $kitUrl ?>">Release</a><?php else: ?><a class="btn ms-btn-s ms-btn-sm" href="<?= $kitUrl ?>"><?= $rf ? 'Release extra' : 'View' ?></a><?php endif; ?></span>
            </div>
            <?php endforeach; ?>
            <?php if (!$shown): ?><div class="ms-none">No requester matches this filter.</div><?php endif; ?>
        </div>
        <?php if ($pages > 1): $pgBase = '?tab=issue&amp;f=' . $filter . '&amp;q=' . urlencode($q) . $pq . '&amp;pg='; ?>
        <nav class="ms-pager" aria-label="Pages">
            <?= $pg > 1 ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $pgBase . ($pg - 1) . '">&lsaquo; Previous</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">&lsaquo; Previous</span>' ?>
            <span>Page <?= $pg ?> of <?= $pages ?> (<?= count($shown) ?> total)</span>
            <?= $pg < $pages ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $pgBase . ($pg + 1) . '">Next &rsaquo;</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">Next &rsaquo;</span>' ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>

    <?php elseif ($canEdit && $tab === 'allot'): /* ---- MS-1 Allotments ---- */ ?>
        <div class="ms-split">
            <div class="card ms-side">
                <input id="ms-find" type="search" placeholder="Search section or branch" aria-label="Search section or branch">
                <?php foreach (['Sections' => true, 'Branches and added sections' => false] as $groupLabel => $fixed): ?>
                <h2 class="ms-h"><?= $groupLabel ?></h2>
                <?php $any = false; foreach ($requesters as $r): $key = $r['requester_type'] . '|' . $r['requester_name']; if (($r['requester_type'] === 'SECTION' && isset($fixedSet[$r['requester_name']])) !== $fixed) continue; $any = true; ?>
                <a class="ms-rowb<?= $key === $selKey ? ' ms-rowb-on' : '' ?>" href="?tab=allot&amp;r=<?= urlencode($key) ?><?= $pq ?>"<?= $key === $selKey ? ' aria-current="page"' : '' ?>><span><?= supply_h($r['requester_name']) ?></span><small><?= $r['items'] ? intval($r['items']) . ' item' . (intval($r['items']) === 1 ? '' : 's') : 'Not set up' ?></small></a>
                <?php endforeach; ?>
                <?php if (!$any): ?><p class="ms-muted"><?= $fixed ? 'None yet.' : 'None yet. Admin adds any branch or section here, with its own monthly list. No code needed.' ?></p><?php endif; ?>
                <?php endforeach; ?>
                <a class="btn ms-btn-s ms-btn-add" href="?tab=allot&amp;add=1<?= $selKey !== '' ? '&amp;r=' . urlencode($selKey) : '' ?><?= $pq ?>#ms-add">+ Add branch or section</a>
            </div>
            <div class="ms-main">
                <?php if ($addOpen): ?>
                <form method="post" class="card ms-pick" id="ms-add">
                    <?= $csrf ?><?= $pIn ?>
                    <input type="hidden" name="action" value="add_requester">
                    <h2 class="ms-h">Add a branch or section</h2>
                    <div class="ms-formgrid">
                        <div class="ms-field"><label class="ms-lb" for="ms-nt">Type</label><select id="ms-nt" name="requester_type"><option value="SECTION">Section</option><option value="BRANCH">Branch</option></select></div>
                        <div class="ms-field"><label class="ms-lb" for="ms-nn">Name <i>*</i></label><input id="ms-nn" type="text" name="requester_name" maxlength="80" required></div>
                        <div class="ms-field"><label class="ms-lb" for="ms-ni">First item <i>*</i></label><select id="ms-ni" name="supply_item_id" required><option value="">Choose an item</option><?php foreach ($itemOptions as $o): ?><option value="<?= intval($o['id']) ?>"><?= supply_h($o['item_description']) ?> (<?= supply_h($o['uom']) ?>)</option><?php endforeach; ?></select></div>
                        <div class="ms-field"><label class="ms-lb" for="ms-nq">Qty per month <i>*</i></label><input id="ms-nq" type="number" name="qty_per_month" min="0.01" step="0.01" required></div>
                    </div>
                    <div class="ms-actions"><?php if ($requesters): ?><a class="btn ms-btn-s" href="?tab=allot<?= $selKey !== '' ? '&amp;r=' . urlencode($selKey) : '' ?><?= $pq ?>">Cancel</a><?php endif; ?><button class="btn ms-btn-p" type="submit">Add requester</button></div>
                </form>
                <?php endif; ?>
                <?php if ($selected):
                    $activeCount = 0; $taken = [];
                    foreach ($allotRows as $a) if (intval($a['is_active'])) { $activeCount++; $taken[] = intval($a['supply_item_id']); }
                    $pickItems = [];
                    foreach ($itemOptions as $o) $pickItems[] = ['id' => intval($o['id']), 'name' => (string)$o['item_description'], 'uom' => (string)$o['uom'], 'cat' => (string)$o['category'], 'avail' => msx_num($o['available'])];
                ?>
                <div class="card ms-who">
                    <div class="ms-who-top">
                        <div class="ms-who-text"><h2 class="ms-who-name"><?= supply_h($selected['name']) ?> <span class="ms-pill <?= $activeCount ? 'ms-pill-ok' : 'ms-pill-off' ?>"><?= $activeCount ? 'Monthly allotment' : 'Not set up' ?></span></h2><p class="ms-muted">What <?= supply_h($selected['name']) ?> receives every month. Only Admin can change this list.</p></div>
                        <div class="ms-actions"><a class="btn ms-btn-s" href="#ms-pick-q">Add item</a><button class="btn ms-btn-p" type="submit" form="ms-allot">Save changes</button></div>
                    </div>
                    <div class="ms-facts ms-facts-in">
                        <div class="ms-fact"><small>Items</small><b><?= $activeCount ?></b></div>
                        <div class="ms-fact"><small>Used for</small><b><?= supply_h($periodLabel) ?> kit</b></div>
                        <div class="ms-fact"><small>Last released</small><b><?= $selRow && $selRow['issued'] ? supply_h(msx_day($selRow['issued']['issued_at']) . ((string)$selRow['issued']['receiver_name'] !== '' ? ' to ' . $selRow['issued']['receiver_name'] : ', not confirmed yet')) : '-' ?></b></div>
                    </div>
                </div>
                <form method="post" id="ms-allot" class="ms-allotform">
                    <?= $csrf ?><?= $pIn ?>
                    <input type="hidden" name="action" value="save_allotments">
                    <input type="hidden" name="requester" value="<?= supply_h($selKey) ?>">
                    <div class="card ms-pick">
                        <label class="ms-lb" for="ms-pick-q">Add item (search by name)</label>
                        <input id="ms-pick-q" type="search" autocomplete="off" placeholder="Type an item name, e.g. scotch" aria-describedby="ms-pick-help" data-items="<?= supply_h(json_encode($pickItems)) ?>" data-taken="<?= supply_h(json_encode($taken)) ?>">
                        <div id="ms-pick-res" class="ms-chips ms-pick-res" aria-live="polite"></div>
                        <div id="ms-pick-new" class="ms-newlist"></div>
                        <small id="ms-pick-help" class="ms-pick-help">Pick an item, set its qty per month, then press Save changes.</small>
                    </div>
                    <div class="card ms-tbl ms-g-allot" role="table" aria-label="Allotment for <?= supply_h($selected['name']) ?>">
                        <div class="ms-th" role="row"><span role="columnheader">Item</span><span role="columnheader">Unit</span><span role="columnheader">Qty per month</span><span role="columnheader">On hand</span><span role="columnheader"><span class="ms-sr">Actions</span></span></div>
                        <?php $cat = null; foreach ($allotRows as $a): $iid = intval($a['supply_item_id']); $on = intval($a['is_active']); ?>
                        <?php if ($a['category'] !== $cat): $cat = $a['category']; ?><div class="ms-cat" role="row"><span role="cell"><?= supply_h($cat !== '' && $cat !== null ? $cat : 'Other') ?></span></div><?php endif; ?>
                        <div class="ms-tr<?= $on ? '' : ' ms-tr-off' ?>" role="row">
                            <span role="cell" class="ms-item"><b><?= supply_h($a['item_description']) ?></b><?php if (!$on): ?><small>Removed. Set a qty and save to add it back.</small><?php endif; ?></span>
                            <span role="cell" data-label="Unit"><?= supply_h($a['uom']) ?></span>
                            <span role="cell" data-label="Qty per month"><span class="ms-stp"><button type="button" data-step="-1" aria-label="Less <?= supply_h($a['item_description']) ?>">-</button><input class="ms-qty" type="number" name="qty[<?= $iid ?>]" min="0" step="any" value="<?= msx_num($a['qty_per_month']) ?>" aria-label="Qty per month for <?= supply_h($a['item_description']) ?>"><button type="button" data-step="1" aria-label="More <?= supply_h($a['item_description']) ?>">+</button></span></span>
                            <span role="cell" data-label="On hand"><?php $low = (float)$a['available'] <= ($alertAt[$iid] ?? -1); ?><span class="<?= $low ? 'ms-low' : 'ms-okt' ?>"><?= msx_num($a['available']) ?><?= $low ? ' low' : '' ?></span></span>
                            <span role="cell" class="ms-act"><?php if ($on): ?><button class="ms-remove" type="submit" name="qty[<?= $iid ?>]" value="0" formnovalidate aria-label="Remove <?= supply_h($a['item_description']) ?>">Remove</button><?php endif; /* submitter comes after the qty input, so PHP keeps 0 */ ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php if (!$allotRows): ?><div class="ms-none">No items yet. Search above to add the first item.</div><?php endif; ?>
                    </div>
                </form>
                <p class="ms-note">Items are picked by name, no codes. A section with no list yet shows "Not set up" and can be filled in any time. Qty 0 or Remove takes an item off the list; history is kept.</p>
                <?php elseif (!$addOpen): ?>
                <div class="card ms-empty"><h2>No section or branch yet</h2><p>Add a branch or section to start its monthly list.</p></div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($canEdit && $tab === 'stock'): ?>
        <div class="ms-facts">
            <div class="ms-fact"><small>Low stock</small><b class="ms-low"><?= count($alerts['low']) ?></b></div>
            <div class="ms-fact"><small>Short for <?= supply_h($periodLabel) ?></small><b class="ms-low"><?= count($alerts['short']) ?></b></div>
            <div class="ms-fact"><small>Items tracked</small><b><?= count($alerts['items']) ?></b></div>
        </div>
        <div class="card ms-tbl ms-g-stock" role="table" aria-label="Stock">
            <div class="ms-th" role="row"><span role="columnheader">Item</span><span role="columnheader">Unit</span><span role="columnheader">On hand</span><span role="columnheader">Alert at</span><span role="columnheader">Monthly total</span><span role="columnheader">Alert</span></div>
            <?php foreach ($alerts['items'] as $r): ?>
            <div class="ms-tr" role="row">
                <span role="cell" class="ms-item"><b><?= supply_h($r['item_description']) ?></b><small><?= supply_h($r['category']) ?></small></span>
                <span role="cell" data-label="Unit"><?= supply_h($r['uom']) ?></span>
                <span role="cell" data-label="On hand"><?= msx_num($r['available']) ?></span>
                <span role="cell" data-label="Alert at"><?= msx_num($r['threshold_qty']) ?></span>
                <span role="cell" data-label="Monthly total"><?= msx_num($r['monthly_total']) ?></span>
                <span role="cell" data-label="Alert"><?php if ($r['is_low']): ?><span class="ms-pill ms-pill-bad">Low</span> <?php endif; ?><?php if ($r['is_short']): ?><span class="ms-pill ms-pill-wait">Short</span><?php endif; ?><?php if (!$r['is_low'] && !$r['is_short']): ?><span class="ms-pill ms-pill-ok">OK</span><?php endif; ?></span>
            </div>
            <?php endforeach; ?>
            <?php if (!$alerts['items']): ?><div class="ms-none">No items to show. Items appear here once they are in an allotment or have an alert level.</div><?php endif; ?>
        </div>
        <p class="ms-note">Restock items in Stock Management. Alert at is the item's low-stock level.</p>

    <?php elseif ($canEdit): /* history: one row per release, filtered + paged in SQL */ ?>
        <form method="get" class="card ms-bar ms-histf">
            <input type="hidden" name="tab" value="history"><input type="hidden" name="p" value="<?= supply_h($period) ?>">
            <div class="ms-field"><label class="ms-lb" for="ms-hr">Released to</label>
                <select id="ms-hr" name="r" onchange="this.form.submit()"><option value="">Everyone</option>
                    <?php foreach ($requesters as $rq): $rk = $rq['requester_type'] . '|' . $rq['requester_name']; ?>
                    <option value="<?= supply_h($rk) ?>"<?= $selected && $selected['type'] === $rq['requester_type'] && $selected['name'] === $rq['requester_name'] ? ' selected' : '' ?>><?= supply_h($rq['requester_name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="ms-field"><label class="ms-lb" for="ms-hm">Month</label>
                <select id="ms-hm" name="m" onchange="this.form.submit()"><option value="">All months</option>
                    <?php foreach ($hMonths as $pm): ?><option value="<?= supply_h($pm) ?>"<?= $pm === $hMonth ? ' selected' : '' ?>><?= supply_h(date('F Y', strtotime($pm . '-01'))) ?></option><?php endforeach; ?>
                </select></div>
            <div class="ms-field"><label class="ms-lb" for="ms-hk">Type</label>
                <select id="ms-hk" name="k" onchange="this.form.submit()"><option value="">All</option><option value="MONTHLY"<?= $hKind === 'MONTHLY' ? ' selected' : '' ?>>Monthly kit</option><option value="EXTRA"<?= $hKind === 'EXTRA' ? ' selected' : '' ?>>Extra</option></select></div>
            <label class="ms-chk"><input type="checkbox" name="u" value="1"<?= $hUnc ? ' checked' : '' ?> onchange="this.form.submit()"> Not confirmed yet</label>
            <noscript><button class="btn ms-btn-s" type="submit">Show</button></noscript>
        </form>
        <?php msx_release_list($history, true, 'Releases'); ?>
        <?php if ($hPages > 1): $hBase = '?tab=history&amp;r=' . urlencode(($selected ? $selected['type'] . '|' . $selected['name'] : '')) . '&amp;m=' . urlencode($hMonth) . '&amp;k=' . urlencode($hKind) . ($hUnc ? '&amp;u=1' : '') . $pq . '&amp;pg='; ?>
        <nav class="ms-pager" aria-label="Pages">
            <?= $hPg > 1 ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $hBase . ($hPg - 1) . '">&lsaquo; Previous</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">&lsaquo; Previous</span>' ?>
            <span>Page <?= $hPg ?> of <?= $hPages ?> (<?= $hTotal ?> releases)</span>
            <?= $hPg < $hPages ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $hBase . ($hPg + 1) . '">Next &rsaquo;</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">Next &rsaquo;</span>' ?>
        </nav>
        <?php endif; ?>
    <?php elseif ($me): /* ---- MS-4 Requester kit ---- */ ?>
        <?php if ($needConfirm): ?>
        <form method="post" class="card ms-release">
            <?= $csrf ?><?= $pIn ?>
            <input type="hidden" name="action" value="confirm_receipt">
            <h2 class="ms-h">Confirm receipt</h2>
            <p class="ms-rcv-lead">You are receiving:</p>
            <ul class="ms-rcv-list">
                <?php foreach (ms_unconfirmed_lines($conn, $period, $me['type'], $me['name']) as $k): ?>
                <li><b><?= msx_num($k['issued_qty']) ?></b> <?= supply_h($k['uom']) ?> <span><?= supply_h($k['item_description']) ?></span><?php if ($k['kind'] === 'EXTRA'): ?> <em>Extra</em><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="ms-release-row">
                <div class="ms-field"><label class="ms-lb" for="ms-rcv">Your name <i>*</i></label><input id="ms-rcv" type="text" name="receiver_name" maxlength="120" required autocomplete="name"><small>Admin released your kit. Enter the name of the person who received it.</small></div>
                <div class="ms-actions"><button class="btn ms-btn-g" type="submit">Confirm received</button></div>
            </div>
        </form>
        <?php endif; ?>
        <div class="card ms-tbl ms-g-my" role="table" aria-label="My monthly kit">
            <div class="ms-th" role="row"><span role="columnheader">Item</span><span role="columnheader">Unit</span><span role="columnheader"><?= $needConfirm ? 'Released' : 'Received' ?></span><span role="columnheader">Ran out early?</span></div>
            <?php foreach ($myKit as $k): ?>
            <div class="ms-tr" role="row">
                <b role="cell" class="ms-item ms-m-item"><?= msx_ledbtn($k['supply_item_id'], $k['item_description']) ?></b>
                <span role="cell" class="ms-m-unit"><?= supply_h($k['uom']) ?></span>
                <span role="cell" class="ms-m-rec"><?php if ($k['issue_status'] === 'ISSUED'): ?><?= $k['flag_open'] ? '0' : msx_num($k['last_qty'] ?? $k['issued_qty']) /* ran out = 0; after an extra, show the extra only, not kit + extra */ ?><span class="ms-mb"> <?= supply_h($k['uom']) ?> <?= $needConfirm ? 'released' : 'received' ?></span><?php else: ?><?= $k['issue_status'] === 'SKIPPED' ? 'Skipped' : 'Not yet' ?><?php endif; ?></span>
                <span role="cell" class="ms-act ms-m-act"><?php $st = $k['flag_stage']; if ($st === 'PENDING'): ?><span class="ms-item"><span class="ms-pill ms-pill-wait">Waiting for ADL</span><small class="ms-dt"><?= supply_h($k['flag_adl_name']) ?></small></span><?php elseif ($st === 'RETURNED'): ?><span class="ms-item"><span class="ms-pill ms-pill-wait">New photo needed</span><small class="ms-adlnote"><?= supply_h($k['flag_adl_note']) ?></small><a class="btn ms-btn-s ms-btn-sm" href="?resubmit=<?= intval($k['flag_id']) ?><?= $pq ?>#ms-resubmit">Send new photo</a></span><?php elseif ($st === 'REJECTED'): ?><span class="ms-item"><span class="ms-pill ms-pill-bad">Rejected by ADL</span><small class="ms-adlnote"><?= supply_h($k['flag_adl_note']) ?></small></span><?php elseif ($k['flag_open']): ?><span class="ms-item"><span class="ms-pill ms-pill-wait"><?= $st === 'APPROVED' ? 'Approved by ADL' : 'Reported' ?></span><small class="ms-dt">Waiting for Admin</small></span><?php elseif ($me['type'] === 'BRANCH' && !$myAdl): ?><small class="ms-dt">No ADL assigned yet</small><?php else: ?><a class="btn ms-btn-s ms-btn-sm" href="?report=<?= intval($k['supply_item_id']) ?><?= $pq ?>#ms-report">Ran out early</a><?php endif; ?></span>
            </div>
            <?php msx_ledger($k['supply_item_id'], $k['uom'], $myLed[intval($k['supply_item_id'])] ?? [], $periodLabel); ?>
            <?php endforeach; ?>
            <?php if (!$myKit): ?><div class="ms-none">No monthly list has been set up for you yet. Admin will add your items.</div><?php endif; ?>
        </div>
        <h2 class="ms-h ms-h-out"><?= $histAll ? 'Everything I received' : 'What I received in ' . supply_h($periodLabel) ?></h2>
        <?php msx_release_list($myHist, false, 'Items I received'); ?>
        <?php if ($histAll && $myPages > 1): $mBase = '?hist=1' . $pq . '&amp;pg='; ?>
        <nav class="ms-pager" aria-label="Pages">
            <?= $myPg > 1 ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $mBase . ($myPg - 1) . '">&lsaquo; Previous</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">&lsaquo; Previous</span>' ?>
            <span>Page <?= $myPg ?> of <?= $myPages ?> (<?= $myTotal ?> releases)</span>
            <?= $myPg < $myPages ? '<a class="btn ms-btn-s ms-btn-sm" href="' . $mBase . ($myPg + 1) . '">Next &rsaquo;</a>' : '<span class="btn ms-btn-s ms-btn-sm" aria-disabled="true">Next &rsaquo;</span>' ?>
        </nav>
        <?php elseif ($histAll): ?><p class="ms-note"><a href="monthly_supplies.php?p=<?= supply_h($period) ?>">&lsaquo; Back to this month</a></p>
        <?php elseif ($myTotal > count($myHist)): ?><p class="ms-note"><a href="?hist=1<?= $pq ?>">View all my releases (<?= intval($myTotal) ?> this month)</a></p>
        <?php else: ?><p class="ms-note"><a href="?hist=1<?= $pq ?>">View older months</a></p><?php endif; ?>
        <?php if ($reportRow): ?>
        <?php $isBr = $me['type'] === 'BRANCH'; ?>
        <form method="post" class="card ms-pick" id="ms-report"<?= $isBr ? ' enctype="multipart/form-data"' : '' ?>>
            <?= $csrf ?><?= $pIn ?>
            <input type="hidden" name="action" value="flag">
            <input type="hidden" name="supply_item_id" value="<?= intval($reportRow['supply_item_id']) ?>">
            <h2 class="ms-h">Report: <?= supply_h($reportRow['item_description']) ?></h2>
            <div class="ms-release-row">
                <div class="ms-field"><label class="ms-lb" for="ms-note">Note (optional)</label><input id="ms-note" type="text" name="note" maxlength="255" placeholder="Example: used for payroll forms"></div>
                <?php if ($isBr): ?><div class="ms-field"><label class="ms-lb" for="ms-photos">Photo that shows the item is empty <i>*</i></label><input id="ms-photos" type="file" name="photos[]" accept="image/jpeg,image/png" multiple required><small>JPG or PNG, up to 3 photos.</small></div><?php endif; ?>
                <div class="ms-actions"><a class="btn ms-btn-s" href="monthly_supplies.php?p=<?= supply_h($period) ?>">Cancel</a><button class="btn ms-btn-p" type="submit"><?= $isBr ? 'Send to my ADL' : 'Send to Admin' ?></button></div>
            </div>
            <p class="ms-muted"><?php if ($isBr): ?>Your ADL, <?= supply_h($myAdl['name'] ?? '') ?>, reviews this first. Admin Office gets it only after the ADL approves.<?php else: ?>This is not a ticket and needs no approval. Admin decides whether to release an extra.<?php endif; ?></p>
        </form>
        <?php endif; ?>
        <?php if ($resubRow): ?>
        <form method="post" class="card ms-pick" id="ms-resubmit" enctype="multipart/form-data">
            <?= $csrf ?><?= $pIn ?>
            <input type="hidden" name="action" value="resubmit">
            <input type="hidden" name="flag_id" value="<?= intval($resubRow['flag_id']) ?>">
            <h2 class="ms-h">New photo: <?= supply_h($resubRow['item_description']) ?></h2>
            <p class="ms-muted">Your ADL asked: <?= supply_h($resubRow['flag_adl_note']) ?></p>
            <div class="ms-release-row">
                <div class="ms-field"><label class="ms-lb" for="ms-rphotos">New photo <i>*</i></label><input id="ms-rphotos" type="file" name="photos[]" accept="image/jpeg,image/png" multiple required><small>JPG or PNG, up to 3 photos.</small></div>
                <div class="ms-field"><label class="ms-lb" for="ms-rnote">Note (optional)</label><input id="ms-rnote" type="text" name="note" maxlength="255"></div>
                <div class="ms-actions"><a class="btn ms-btn-s" href="monthly_supplies.php?p=<?= supply_h($period) ?>">Cancel</a><button class="btn ms-btn-p" type="submit">Send to my ADL</button></div>
            </div>
        </form>
        <?php endif; ?>
        <p class="ms-note ms-dt">You only see your own kit.</p>

    <?php elseif (ms_is_adl()): /* ---- ADL review ---- */ ?>
        <?php foreach ($adlQueue as $q): $qid = intval($q['id']); ?>
        <form method="post" class="card ms-adl" enctype="multipart/form-data">
            <?= $csrf ?>
            <input type="hidden" name="action" value="adl_decide">
            <input type="hidden" name="flag_id" value="<?= $qid ?>">
            <h2 class="ms-h"><?= supply_h($q['requester_name']) ?>: <?= supply_h($q['item_description']) ?></h2>
            <p class="ms-muted">Reported <?= supply_h(msx_day($q['flagged_at'])) ?>, <?= supply_h(date('g:i A', strtotime($q['flagged_at']))) ?>.<?= $q['note'] !== null && $q['note'] !== '' ? ' Note: ' . supply_h($q['note']) : '' ?></p>
            <?php if (!empty($adlFiles[$qid])): ?><div class="ms-thumbs"><?php foreach ($adlFiles[$qid] as $fl): if ($fl['kind'] !== 'BRANCH') continue; ?><a href="ms_flag_file.php?id=<?= intval($fl['id']) ?>" target="_blank" rel="noopener"><img src="ms_flag_file.php?id=<?= intval($fl['id']) ?>" alt="Branch photo: <?= supply_h($q['item_description']) ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
            <label class="ms-chk"><input type="checkbox" name="site_visit" value="1"> I verified by site visit (needs remarks and my own photo)</label>
            <div class="ms-release-row">
                <div class="ms-field"><label class="ms-lb" for="ms-an-<?= $qid ?>">Remarks (required for site visit, Resubmit and Reject)</label><input id="ms-an-<?= $qid ?>" type="text" name="adl_note" maxlength="255"></div>
                <div class="ms-field"><label class="ms-lb" for="ms-ap-<?= $qid ?>">My photo for Admin (site visit only)</label><input id="ms-ap-<?= $qid ?>" type="file" name="adl_photos[]" accept="image/jpeg,image/png" multiple></div>
            </div>
            <div class="ms-actions"><button class="btn ms-btn-g" type="submit" name="decision" value="APPROVE">Approve</button><button class="btn ms-btn-s" type="submit" name="decision" value="RESUBMIT">Resubmit: ask for a new photo</button><button class="btn ms-btn-s ms-btn-danger" type="submit" name="decision" value="REJECT">Reject</button></div>
            <p class="ms-muted">Reject is final: the branch cannot report this item again this month.</p>
        </form>
        <?php endforeach; ?>
        <?php if (!$adlQueue): ?><div class="card ms-empty"><h2>Nothing waiting</h2><p>No branch report needs your decision right now.</p></div><?php endif; ?>

    <?php else: ?>
        <div class="card ms-empty">
            <h2>Not linked to a supply list</h2>
            <p>Your account is not linked to a supply list. Ask the Admin section to set one up.</p>
        </div>
    <?php endif; ?>
</div>
<script>
(function () {
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.ms-stp [data-step]');
        if (!b) return;
        var i = b.parentNode.querySelector('input');
        var v = Math.max(0, (parseFloat(i.value) || 0) + Number(b.getAttribute('data-step')));
        if (i.max !== '') v = Math.min(v, parseFloat(i.max));
        i.value = v;
        i.dispatchEvent(new Event('input', {bubbles: true}));
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.ms-ledbtn');
        var p = b && document.getElementById(b.getAttribute('data-led'));
        if (!p) return;
        p.hidden = !p.hidden;
        b.setAttribute('aria-expanded', p.hidden ? 'false' : 'true');
    });
    var kit = document.querySelector('.ms-kitform');
    function msKit() {
        var n = 0;
        kit.querySelectorAll('.ms-kitrow').forEach(function (r) {
            var cb = r.querySelector('.ms-cb'), a = r.querySelector('.ms-after');
            if (!cb || !a) return;
            var left = Number(a.getAttribute('data-avail')) - (parseFloat(r.querySelector('.ms-qty').value) || 0);
            if (cb.checked) n++;
            a.textContent = cb.checked ? Math.round(left * 100) / 100 : '-';
            a.className = 'ms-after ' + (cb.checked && left <= Number(a.getAttribute('data-alert')) ? 'ms-low' : 'ms-okt');
        });
        var c = kit.querySelector('[data-count]');
        if (c) c.textContent = n + (n === 1 ? ' item' : ' items');
    }
    if (kit) { kit.addEventListener('input', msKit); kit.addEventListener('change', msKit); msKit(); }
    var find = document.getElementById('ms-find');
    if (find) find.addEventListener('input', function () {
        var q = find.value.trim().toLowerCase();
        document.querySelectorAll('.ms-rowb').forEach(function (a) { a.hidden = q !== '' && a.textContent.toLowerCase().indexOf(q) < 0; });
    });
    /* Item picker: search by name -> result chips -> chosen rows with qty[itemId], saved by "Save changes". */
    var pq = document.getElementById('ms-pick-q');
    if (pq) {
        var items = JSON.parse(pq.getAttribute('data-items') || '[]'), taken = JSON.parse(pq.getAttribute('data-taken') || '[]');
        var res = document.getElementById('ms-pick-res'), list = document.getElementById('ms-pick-new');
        var chosen = function (id) { return taken.indexOf(id) >= 0 || !!list.querySelector('[data-id="' + id + '"]'); };
        var draw = function () {
            var q = pq.value.trim().toLowerCase();
            res.textContent = '';
            if (q === '') return;
            var hits = items.filter(function (it) { return !chosen(it.id) && it.name.toLowerCase().indexOf(q) >= 0; }).slice(0, 12);
            if (!hits.length) { var p = document.createElement('small'); p.textContent = 'No item matches "' + pq.value.trim() + '".'; res.appendChild(p); return; }
            hits.forEach(function (it) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'ms-chip'; b.textContent = it.name;
                b.title = (it.cat ? it.cat + ', ' : '') + it.avail + ' ' + it.uom + ' on hand';
                b.addEventListener('click', function () { add(it); });
                res.appendChild(b);
            });
        };
        var add = function (it) {
            var row = document.createElement('div'), t = document.createElement('span'), s = document.createElement('small'), q = document.createElement('input'), x = document.createElement('button');
            row.className = 'ms-newrow'; row.setAttribute('data-id', it.id);
            t.className = 'ms-item'; t.textContent = it.name; s.textContent = it.uom + ', ' + it.avail + ' on hand'; t.appendChild(s);
            q.type = 'number'; q.name = 'qty[' + it.id + ']'; q.min = '0.01'; q.step = 'any'; q.value = '1'; q.required = true; q.setAttribute('aria-label', 'Qty per month for ' + it.name);
            x.type = 'button'; x.className = 'ms-remove'; x.textContent = 'Remove'; x.setAttribute('aria-label', 'Remove ' + it.name + ' from the new items');
            x.addEventListener('click', function () { row.remove(); draw(); pq.focus(); });
            row.appendChild(t); row.appendChild(q); row.appendChild(x);
            list.appendChild(row); draw(); q.focus(); q.select();
        };
        pq.addEventListener('input', draw);
        pq.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var f = res.querySelector('button'); if (f) f.click(); } });
    }
})();
</script>
</body>
</html>
