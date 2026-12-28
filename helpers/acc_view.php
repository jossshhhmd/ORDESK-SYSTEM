<?php
/* V2.1092 Accounting view shared by LGT ($p = 'ca') and LOG ($p = 'loa'): cut-off tag, Mark as paid, private Accounting remarks.
   Rules (John 2026-12-28): cut-off is read by Accounting, the requester and the LGT/LOG approver only; remarks by the Accounting department only;
   no new Treasury releases "for now" (set ORDESK_TREASURY_SEND=1 to switch the old release flow back on).
   The HTML functions use the page's h(), csrf_field() and cax_*() display helpers. */

const ODAV_PER_PAGE = 20;

function odav_table($p) { return $p === 'ca' ? 'ceo_approval' : 'log_approval'; }

/** True once migration V2_1092 is imported; before that every page behaves as it did. */
function odav_ready($conn, $p) {
    static $ready = [];
    if (isset($ready[$p])) return $ready[$p];
    $t = odav_table($p);
    $c = mysqli_query($conn, "SHOW COLUMNS FROM {$t}_involved LIKE 'cutoff_date'");
    $r = mysqli_query($conn, "SHOW TABLES LIKE '{$t}_acc_remarks'");
    return $ready[$p] = ($c && mysqli_num_rows($c) > 0 && $r && mysqli_num_rows($r) > 0);
}

/** Accounting marks paid itself; nothing new goes to Treasury. */
function odav_send_off($conn, $p) { return getenv('ORDESK_TREASURY_SEND') !== '1' && odav_ready($conn, $p); }

/** The Primary (acting) Accounting receiver row, or null. */
function odav_acc_row($p, $row) {
    foreach (($p . '_primary_receivers')($row) as $i) if ((string)$i['department'] === 'ACCOUNTING') return $i;
    return null;
}

/** Who may read the cut-off tag. */
function odav_sees($p, $row, array $a) {
    return (string)$a['department'] === 'ACCOUNTING' || $a['is_admin'] || !empty($a['is_ceo']) || !empty($a['is_approver']) || ($p . '_is_requester_section')($row, $a);
}

/** Remarks are the Accounting department's only (not System Admin, not the requester's own section unless it is Accounting). */
function odav_remarks_allowed($conn, $p, $row, array $a) {
    return odav_ready($conn, $p) && (string)$a['department'] === 'ACCOUNTING' && $row && odav_acc_row($p, $row) && ($p . '_can_view')($row, $a);
}

/** Next working day after $from (Sundays skipped; holidays are picked by hand). */
function odav_next_day($from = null) {
    $d = strtotime('+1 day', strtotime($from ?: date('Y-m-d')));
    if (date('w', $d) === '0') $d = strtotime('+1 day', $d);
    return date('Y-m-d', $d);
}

function odav_logs($p, $row, array $a, array $logs) {
    $out = [];
    foreach ($logs as $l) {
        if (strncmp((string)$l['action'], 'CUT-OFF', 7) === 0) { if (!odav_sees($p, $row, $a)) continue; $l['actor_email'] = 'Accounting'; } // readers get the tag and date, not who tagged
        $out[] = $l;
    }
    return $out;
}

/** History card body: newest first, 5 shown, older ones behind a button; what needs reading gets a colour (John 2026-12-28). */
function odav_history(array $logs) {
    if (!$logs) { echo '<p class="ap-muted">No history yet.</p>'; return; }
    $tone = ['NOTE' => 'yellow', 'CUT-OFF' => 'yellow', 'CUT-OFF_REMOVED' => 'yellow', 'RETURNED' => 'orange', 'ACC_RETURN' => 'orange', 'DECLINED' => 'orange',
        'APPROVED' => 'green', 'DONE' => 'green', 'PAID' => 'green', 'RELEASE_PAID' => 'green', 'COMPLETE' => 'green'];
    $list = function (array $rows) use ($tone) {
        echo '<ol class="ap-timeline">';
        foreach ($rows as $l) {
            $act = (string)$l['action'];
            echo '<li' . (isset($tone[$act]) ? ' class="odav-h-' . $tone[$act] . '"' : '') . '><strong>' . h(ucwords(strtolower(str_replace('_', ' ', $act)))) . '</strong>'
                . '<div class="ap-muted">' . h($l['actor_email']) . ' &middot; ' . h(cax_date($l['created_at'], 'M j, Y g:i A')) . '</div>'
                . (trim((string)$l['details']) !== '' ? '<p class="ap-text">' . h($l['details']) . '</p>' : '') . '</li>';
        }
        echo '</ol>';
    };
    $all = array_reverse($logs);
    $list(array_slice($all, 0, 5));
    if ($old = array_slice($all, 5)) {
        echo '<details class="odav-more"><summary class="odav-b odav-b-line"><span class="odav-more-show">Show older (' . count($old) . ')</span><span class="odav-more-hide">Hide older</span></summary>';
        $list($old);
        echo '</details>';
    }
}

/* ---------- actions ---------- */

/** $date '' removes the tag. */
function odav_cutoff($conn, $p, array $a, $id, $date) {
    $row = ($p . '_get')($conn, $id);
    if (!odav_ready($conn, $p) || !($p . '_acc_can')($row, $a)) throw new InvalidArgumentException('Only Accounting can tag a cut-off.');
    $date = trim((string)$date);
    if ($date !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date || $date <= date('Y-m-d') || $date > date('Y-m-d', strtotime('+90 days'))) throw new InvalidArgumentException('Pick a processing date after today (within 90 days).');
    }
    $t = odav_table($p);
    ($p . '_tx')($conn, function () use ($conn, $p, $t, $a, $row, $date) {
        $r = ($p . '_lock_acc')($conn, $row['id'], 'OPEN');
        if ($date === '') {
            if (ap_exec($conn, "UPDATE {$t}_involved SET cutoff_date=NULL, cutoff_by=NULL, cutoff_at=NULL WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN' AND cutoff_date IS NOT NULL", 'i', (int)$r['id']) !== 1) throw new InvalidArgumentException('This request has no cut-off to remove.');
            ($p . '_log')($conn, $r, $a, 'CUT-OFF_REMOVED', 'Cut-off removed by Accounting.', 'APPROVED', 'APPROVED');
            return;
        }
        ap_exec($conn, "UPDATE {$t}_involved SET cutoff_date=?, cutoff_by=?, cutoff_at=NOW() WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN'", 'sii', $date, $a['user_id'], (int)$r['id']);
        ($p . '_log')($conn, $r, $a, 'CUT-OFF', 'Processing ' . date('M j', strtotime($date)) . '.', 'APPROVED', 'APPROVED');
    });
}

/** The public remark, saved before Done. Any Accounting user writes it, everyone on the request reads it; '' removes it. */
function odav_note($conn, $p, array $a, $id, $note) {
    $row = ($p . '_get')($conn, $id);
    if (!odav_ready($conn, $p) || !($p . '_acc_can')($row, $a)) throw new InvalidArgumentException('Only Accounting can save a remark.');
    $note = trim((string)$note);
    if (mb_strlen($note) > 500) throw new InvalidArgumentException('Remark is too long (max 500 characters).');
    $t = odav_table($p);
    ($p . '_tx')($conn, function () use ($conn, $p, $t, $a, $row, $note) {
        $r = ($p . '_lock_acc')($conn, $row['id'], 'OPEN');
        $acc = ap_rows($conn, "SELECT done_note FROM {$t}_involved WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 LIMIT 1", 'i', (int)$r['id'])[0];
        if ($note === (string)$acc['done_note']) { if ($note === '') throw new InvalidArgumentException('Write a remark first.'); return; }
        ap_exec($conn, "UPDATE {$t}_involved SET done_note=?, done_by=? WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN'",
            'sii', $note === '' ? null : $note, $note === '' ? null : $a['user_id'], (int)$r['id']);
        ($p . '_log')($conn, $r, $a, 'NOTE', $note === '' ? 'Accounting removed its remark.' : 'Accounting remark: ' . $note, 'APPROVED', 'APPROVED');
    });
}

/** Accounting closes a budgeted request: paid. An untouched Treasury row is set to view only, so nothing waits on Treasury. */
function odav_paid($conn, $p, array $a, $id, $note, $ref) { // $ref '' = plain Done
    $row = ($p . '_get')($conn, $id);
    if (!odav_send_off($conn, $p) || !($p . '_acc_can')($row, $a) || !($p . '_treasury_mode')($conn, $row)) throw new InvalidArgumentException('Only Accounting can finish this request.');
    $note = trim((string)$note);
    if (mb_strlen($note) > 500) throw new InvalidArgumentException('Remark is too long (max 500 characters).');
    $ref = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string)$ref));
    if (mb_strlen($ref) > 80) throw new InvalidArgumentException('The NetSuite control number is too long (max 80 characters).');
    $t = odav_table($p);
    ($p . '_tx')($conn, function () use ($conn, $p, $t, $a, $row, $note, $ref) {
        $r = ($p . '_lock_acc')($conn, $row['id'], 'OPEN');
        if (ap_rows($conn, "SELECT id FROM acc_payment_releases WHERE {$t}_id=? AND status='SENT' LIMIT 1", 'i', (int)$r['id'])) throw new InvalidArgumentException('Treasury still has a release to pay on this request.');
        if (ap_exec($conn, "UPDATE {$t}_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW(), paid_ref=? WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN'",
            'issi', $a['user_id'], $note === '' ? null : $note, $ref === '' ? null : $ref, (int)$r['id']) !== 1) throw new InvalidArgumentException(($p === 'ca' ? CA_STALE : LOA_STALE));
        ap_exec($conn, "UPDATE {$t}_involved SET status='VIEW' WHERE approval_id=? AND department='CASH MANAGEMENT' AND sort_no>=2 AND status='OPEN'", 'i', (int)$r['id']);
        ($p . '_log')($conn, $r, $a, $ref === '' ? 'DONE' : 'PAID', ($ref === '' ? 'Accounting marked it done.' : 'Accounting marked it paid. NetSuite control no. ' . $ref . '.') . ($note === '' ? '' : ' ' . $note), 'APPROVED', 'APPROVED');
    });
}

function odav_remarks($conn, $p, $row, array $a) {
    return odav_remarks_allowed($conn, $p, $row, $a) ? ap_rows($conn, 'SELECT * FROM ' . odav_table($p) . '_acc_remarks WHERE approval_id=? ORDER BY id', 'i', (int)$row['id']) : [];
}

function odav_remark_add($conn, $p, array $a, $id, $body) {
    $row = ($p . '_get')($conn, $id);
    if (!odav_remarks_allowed($conn, $p, $row, $a)) throw new InvalidArgumentException('Only the Accounting team can add a remark.');
    $body = trim((string)$body);
    if ($body === '' || mb_strlen($body) > 1000) throw new InvalidArgumentException('Write a remark (up to 1000 characters).');
    ap_exec($conn, 'INSERT INTO ' . odav_table($p) . '_acc_remarks (approval_id,author_id,author_name,body) VALUES (?,?,?,?)', 'iiss', (int)$row['id'], $a['user_id'], mb_substr($a['name'] !== '' ? $a['name'] : $a['email'], 0, 180), $body);
}

/** Only the author, only while the Accounting row is not DONE (one statement, so it cannot race with Done). */
function odav_remark_edit($conn, $p, array $a, $id, $remarkId, $body) {
    $row = ($p . '_get')($conn, $id);
    if (!odav_remarks_allowed($conn, $p, $row, $a)) throw new InvalidArgumentException('Only the Accounting team can edit a remark.');
    $body = trim((string)$body);
    if ($body === '' || mb_strlen($body) > 1000) throw new InvalidArgumentException('Write a remark (up to 1000 characters).');
    $t = odav_table($p);
    if (ap_exec($conn, "UPDATE {$t}_acc_remarks r JOIN {$t}_involved i ON i.approval_id=r.approval_id AND i.department='ACCOUNTING' AND i.sort_no>=2 SET r.body=?, r.edited_at=NOW() WHERE r.id=? AND r.approval_id=? AND r.author_id=? AND i.status<>'DONE'",
        'siii', $body, (int)$remarkId, (int)$row['id'], $a['user_id']) < 1) throw new InvalidArgumentException('You can only edit your own remark, before the request is done.');
}

/** Handles the POST actions of this view; returns the success message, or null for any other action. */
function odav_post($conn, $p, array $a, $action, $id) {
    if (in_array($action, ['paid', 'done'], true) && !empty($_POST['note_only'])) { odav_note($conn, $p, $a, $id, $_POST['note'] ?? ''); return 'Remark saved.'; }
    if ($action === 'cutoff') { if (trim((string)($_POST['cutoff_date'] ?? '')) === '') throw new InvalidArgumentException('Choose the processing date.'); odav_cutoff($conn, $p, $a, $id, $_POST['cutoff_date']); return 'Cut-off saved.'; }
    if ($action === 'cutoff_undo') { odav_cutoff($conn, $p, $a, $id, ''); return 'Cut-off removed.'; }
    if ($action === 'paid') { odav_paid($conn, $p, $a, $id, $_POST['note'] ?? '', $_POST['control_no'] ?? ''); return trim((string)($_POST['control_no'] ?? '')) !== '' ? 'Marked as paid.' : 'Marked as done.'; }
    if ($action === 'acc_remark_edit') { odav_remark_edit($conn, $p, $a, $id, $_POST['remark_id'] ?? 0, $_POST['body'] ?? ''); return 'Remark updated.'; }
    if ($action === 'acc_remark') { odav_remark_add($conn, $p, $a, $id, $_POST['body'] ?? ''); return 'Remark saved.'; }
    return null;
}

/** Query string that brings a list action back to the same tab, search and page ('' when the action was not sent from the list). */
function odav_back() {
    if (($_POST['back'] ?? '') !== 'involved') return '';
    $q = ['mode' => 'involved'];
    foreach (['tab', 'q', 'pg'] as $k) if (is_string($_POST['l_' . $k] ?? null) && $_POST['l_' . $k] !== '') $q[$k] = $_POST['l_' . $k];
    return '?' . http_build_query($q);
}

/* ---------- list ---------- */

/** Adds _state / _sub / _paid to every received row (releases and payment links are read in two queries, not per row). */
function odav_list_rows($conn, $p, array $rows) {
    if (!$rows) return [];
    $t = odav_table($p);
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $in = implode(',', $ids); // integers only
    $rels = [];
    if (($p === 'ca' ? ap_releases_ca_ready($conn) : ap_releases_log_ready($conn))) foreach (ap_rows($conn, "SELECT * FROM acc_payment_releases WHERE {$t}_id IN ($in) ORDER BY release_no") as $x) $rels[(int)$x[$t . '_id']][] = $x;
    $linked = [];
    if (($p === 'ca' ? ap_lgt_ready($conn) : ap_log_ready($conn))) foreach (ap_rows($conn, "SELECT {$t}_id AS k FROM acc_payment_tickets WHERE {$t}_id IN ($in)") as $x) $linked[(int)$x['k']] = 1;
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $acc = null;
        foreach (($p . '_receivers')($r) as $i) if ((string)$i['department'] === 'ACCOUNTING') $acc = $i;
        $st = $acc ? (string)$acc['status'] : 'VIEW';
        $rl = $rels[(int)$r['id']] ?? [];
        $pay = (float)($r['budget_amount'] ?? 0) > 0 && $st !== 'VIEW' && !isset($linked[(int)$r['id']]);
        $paidRl = array_values(array_filter($rl, fn($x) => (string)$x['status'] === 'RELEASED'));
        $sentOpen = count($rl) - count($paidRl);
        $sub = '';
        if ($st === 'DONE') {
            $viaTreasury = $paidRl && array_sum(array_column($paidRl, 'amount')) >= (float)$r['budget_amount'] - 0.004; // otherwise Accounting marked it paid itself
            $when = $viaTreasury ? max(array_column($paidRl, 'released_at')) : $acc['done_at'];
            $refs = $viaTreasury ? array_values(array_filter(array_column($paidRl, 'release_ref'))) : array_values(array_filter([(string)($acc['paid_ref'] ?? '')]));
            $state = $pay && ($viaTreasury || $refs) ? 'paid' : 'done';
            $sub = cax_date($when, 'M j') . ($refs ? ', ' . $refs[0] : '');
            if (count($refs) > 1) { $r['_more'] = count($refs) - 1; $r['_full'] = implode(', ', $refs); }
        } elseif ($st === 'RETURN') { $state = 'returned'; $sub = 'Waiting for requester'; }
        elseif ($st === 'VIEW') { $state = 'view'; }
        elseif ($sentOpen > 0) { $state = 'treasury'; $sub = count($paidRl) . ' of ' . count($rl) . ' paid by Treasury'; }
        elseif (!empty($acc['cutoff_date']) && $acc['cutoff_date'] > $today) { $state = 'cutoff'; $sub = 'Process ' . cax_date($acc['cutoff_date'], 'D, M j'); }
        elseif (!empty($acc['cutoff_date'])) { $state = 'today'; $sub = 'Cut-off from ' . cax_date($acc['cutoff_at'], 'M j'); }
        else {
            $state = 'open';
            $got = (string)($r['decided_at'] ?: $r['created_at']);
            $sub = 'Received ' . (substr($got, 0, 10) === $today ? 'today ' . cax_date($got, 'g:i A') : cax_date($got, 'M j'));
        }
        $r['_state'] = $state; $r['_sub'] = $sub; $r['_cut'] = (string)($acc['cutoff_date'] ?? '');
    }
    unset($r);
    return $rows;
}

function odav_chip($state) {
    [$cls, $label] = ['open' => ['blue', 'Open'], 'cutoff' => ['orange', 'Cut-off'], 'today' => ['red', 'For today'], 'paid' => ['green', 'Paid'], 'done' => ['green', 'Done'],
        'returned' => ['orange', 'Returned'], 'view' => ['gray', 'View only'], 'treasury' => ['blue', 'Sent to Treasury']][$state];
    return '<span class="ap-chip ap-chip-' . $cls . '">' . $label . '</span>';
}

function odav_render_list($conn, $p, array $a, array $rows, $bulk, $approver) {
    $all = odav_list_rows($conn, $p, $rows);
    $tabs = ['all' => 'All', 'today' => 'Due today', 'cutoff' => 'Cut-off', 'paid' => 'Paid'];
    $tab = is_string($_GET['tab'] ?? null) && isset($tabs[$_GET['tab']]) ? $_GET['tab'] : 'all';
    $q = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 100)) : '';
    $hits = $q === '' ? $all : array_values(array_filter($all, fn($r) => mb_stripos(cax_no($r['approval_no']) . ' ' . $r['approval_no'] . ' ' . ($r['company'] ?? '') . ' ' . ($r['payee'] ?? ''), $q) !== false));
    $n = ['all' => count($hits)];
    foreach (['today', 'cutoff', 'paid'] as $k) $n[$k] = count(array_filter($hits, fn($r) => $r['_state'] === $k));
    $list = $tab === 'all' ? $hits : array_values(array_filter($hits, fn($r) => $r['_state'] === $tab));
    $total = count($list);
    $pg = max(1, min((int)($_GET['pg'] ?? 1), max(1, (int)ceil($total / ODAV_PER_PAGE))));
    $page = array_slice($list, ($pg - 1) * ODAV_PER_PAGE, ODAV_PER_PAGE);
    $url = fn(array $o) => '?' . http_build_query(array_filter(array_merge(['mode' => 'involved', 'tab' => $tab, 'q' => $q], $o), fn($v) => $v !== '' && $v !== null), '', '&amp;');
    $back = '<input type="hidden" name="back" value="involved"><input type="hidden" name="l_tab" value="' . h($tab) . '"><input type="hidden" name="l_q" value="' . h($q) . '"><input type="hidden" name="l_pg" value="' . $pg . '">';
    ?>
    <div class="odav-bar">
        <nav class="odav-tabs" aria-label="Accounting status">
            <?php foreach ($tabs as $k => $label): ?><a class="odav-b <?php echo $k === $tab ? 'odav-b-main' : ''; ?>" href="<?php echo $url(['tab' => $k, 'pg' => null]); ?>" <?php echo $k === $tab ? 'aria-current="page"' : ''; ?>><?php echo $label; ?> (<?php echo $n[$k]; ?>)</a><?php endforeach; ?>
        </nav>
        <form method="get" class="odav-search" role="search">
            <input type="hidden" name="mode" value="involved"><input type="hidden" name="tab" value="<?php echo h($tab); ?>">
            <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="Search request, company or payee" aria-label="Search">
        </form>
    </div>
    <?php if ($bulk) cax_bulk_ui($conn, 'involved'); ?>
    <div class="odav-wrap"><div class="card odav-card">
        <?php if (!$page): ?>
            <p class="odav-empty"><?php echo !$all ? 'Nothing has been received by your department yet.' : ($q !== '' ? 'No requests match your search.' : 'No requests in this tab.'); ?></p>
        <?php else: ?>
        <table class="odav-t<?php echo $bulk ? ' odav-has-box' : ''; ?>">
            <caption class="cea-sr">Approved requests received by Accounting</caption>
            <thead><tr><?php if ($bulk): ?><th scope="col" class="cea-cbx"><span class="cea-sr">Select</span></th><?php endif; ?>
                <th scope="col" class="odav-c-no">Request</th><th scope="col" class="odav-c-co">Company</th><th scope="col">Payee / Description</th><th scope="col" class="odav-c-bud">Budget</th><th scope="col" class="odav-c-pr">Priority</th><th scope="col" class="odav-c-st">Accounting</th><th scope="col" class="odav-c-act">Action</th></tr></thead>
            <tbody>
            <?php foreach ($page as $r):
                $rid = (int)$r['id']; $no = cax_no($r['approval_no']); $state = $r['_state'];
                $cos = array_values(array_filter(array_map('trim', explode('|', (string)($r['company'] ?? '')))));
                $type = ($p . '_type_label')($r);
                $line = trim($type . ($type !== '' ? " \u{00B7} " : '') . preg_replace('/\s+/', ' ', (string)$r['description']));
                $can = ($p . '_acc_can')($r, $a) && in_array($state, ['open', 'cutoff', 'today'], true);
                $budget = isset($r['budget_amount']) && $r['budget_amount'] !== null ? cax_money($r['budget_amount'], $r['budget_currency'] ?? 'PHP') : '-';
            ?>
                <tr class="odav-s-<?php echo $state; ?>">
                    <?php if ($bulk) echo cax_cb($r); ?>
                    <td class="odav-c-no"><a class="ap-tno" href="?mode=view&amp;id=<?php echo $rid; ?>"><?php echo h($no); ?></a><div class="odav-m odav-from"><?php echo h(cax_title($r['requester_department'])); ?></div></td>
                    <td class="odav-c-co"><div class="odav-co"><?php echo h($cos[0] ?? '-'); ?></div><?php if (count($cos) > 1): ?><div class="odav-m">+<?php echo count($cos) - 1; ?> more compan<?php echo count($cos) === 2 ? 'y' : 'ies'; ?></div><?php endif; ?></td>
                    <td class="odav-c-pay"><div class="odav-pay" title="<?php echo h($r['payee'] ?? ''); ?>"><?php echo h(trim((string)($r['payee'] ?? '')) !== '' ? $r['payee'] : '-'); ?></div><div class="odav-m odav-line" title="<?php echo h($line); ?>"><?php echo h(mb_strimwidth($line, 0, 160, '...')); ?></div></td>
                    <td class="odav-c-bud"><?php echo h($budget); ?></td>
                    <td class="odav-c-pr"><?php echo cax_prio($r['priority']); ?></td>
                    <td class="odav-c-st"><?php echo odav_chip($state); ?><?php if ($r['_sub'] !== ''): ?><div class="odav-m odav-sub" title="<?php echo h($r['_full'] ?? $r['_sub']); ?>"><span><?php echo h($r['_sub']); ?></span><?php if (!empty($r['_more'])): ?><b>+<?php echo (int)$r['_more']; ?> more</b><?php endif; ?></div><?php endif; ?></td>
                    <td class="odav-c-act"><div class="odav-acts">
                        <a class="odav-b <?php echo $state === 'today' ? 'odav-b-main' : ''; ?>" href="?mode=view&amp;id=<?php echo $rid; ?>">Open request</a>
                        <?php if ($can && $state === 'cutoff'): ?>
                        <form method="post"><?php echo csrf_field(), $back; ?><input type="hidden" name="action" value="cutoff_undo"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>"><button type="submit" class="odav-b odav-b-line" data-once>Undo cut-off</button></form>
                        <?php elseif ($can): ?>
                        <button type="button" class="odav-b odav-b-warn" data-cut="<?php echo $rid; ?>" data-no="<?php echo h($no); ?>" data-date="<?php echo odav_next_day(); ?>">Cut-off</button>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <?php if ($total > 0): ?>
        <div class="odav-foot"><span><?php echo ($pg - 1) * ODAV_PER_PAGE + 1; ?> to <?php echo min($pg * ODAV_PER_PAGE, $total); ?> of <?php echo $total; ?></span>
            <span class="odav-pager"><?php if ($pg > 1): ?><a class="odav-b" href="<?php echo $url(['pg' => $pg - 1]); ?>">Previous</a><?php endif; ?><?php if ($pg * ODAV_PER_PAGE < $total): ?><a class="odav-b" href="<?php echo $url(['pg' => $pg + 1]); ?>">Next</a><?php endif; ?></span></div>
        <?php endif; ?>
    </div></div>
    <?php
    odav_dialogs($approver, $back);
}

/* ---------- request page ---------- */

/** Attributes that make a form ask first. $msg is HTML the caller already escaped. */
function odav_ask($title, $msg, $yes, $kind = 'main') {
    return ' data-ask="' . h($title) . '" data-msg="' . h($msg) . '" data-yes="' . h($yes) . '" data-kind="' . h($kind) . '"';
}

function odav_banner($conn, $p, array $row, array $a) {
    $acc = odav_acc_row($p, $row);
    if (!odav_ready($conn, $p) || !$acc || (string)$acc['status'] !== 'OPEN') return;
    if ((string)$acc['done_note'] !== '') echo '<div class="odav-pubnote" role="note"><strong>Accounting remark:</strong> ' . nl2br(h($acc['done_note'])) . '</div>';
    if (empty($acc['cutoff_date']) || !odav_sees($p, $row, $a)) return;
    $day = cax_date($acc['cutoff_date'], 'l, M j');
    $isAcc = (string)$a['department'] === 'ACCOUNTING' || $a['is_admin'];
    echo '<div class="odav-banner" role="status"><div>';
    if ($isAcc) {
        $u = ap_rows($conn, 'SELECT full_name FROM users WHERE id=? LIMIT 1', 'i', (int)$acc['cutoff_by']);
        echo '<strong>Received after cut-off. Accounting will process this on ' . h($day) . '.</strong><div class="odav-m">Tagged by ' . h($u[0]['full_name'] ?? 'Accounting') . ' (Accounting), ' . h(cax_date($acc['cutoff_at'], 'M j, g:i A')) . '</div>';
    } else {
        echo '<strong>Received after the Accounting cut-off. Processing on ' . h($day) . '.</strong>';
    }
    echo '</div>';
    if (($p . '_acc_can')($row, $a)) {
        $rid = (int)$row['id'];
        echo '<div class="odav-acts"><button type="button" class="odav-b odav-b-line" data-cut="' . $rid . '" data-no="' . h(cax_no($row['approval_no'])) . '" data-date="' . h(max($acc['cutoff_date'], odav_next_day())) . '">Change date</button>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="cutoff_undo"><input type="hidden" name="approval_id" value="' . $rid . '"><button type="submit" class="odav-b odav-b-line" data-once>Undo cut-off</button></form></div>';
    }
    echo '</div>';
}

/** "Save remark": its own confirm popup, sends the same form with note_only. */
function odav_note_button() {
    return '<button type="submit" class="odav-b odav-b-line" name="note_only" value="1" data-once' . odav_ask('Save this remark?', 'Are you sure? <strong>Everyone on this request</strong> can read it.', 'Yes, save remark') . '>Save remark</button>';
}

/** "Finish this request": Remark (savable before Done), Done; Return while nothing was ever sent to Treasury. */
function odav_finish(array $row, $deptTitle, $canReturn, $acc) {
    $rid = (int)$row['id']; $no = cax_no($row['approval_no']);
    $who = trim((string)($row['payee'] ?? ''));
    $who = '<strong>' . ($who !== '' ? h($who) . ', ' : '') . h(cax_money($row['budget_amount'], $row['budget_currency'] ?? 'PHP')) . '</strong>';
    ?>
    <div class="card odav-finish">
        <h2>Finish this request</h2>
        <form method="post" class="ap-form"<?php echo odav_ask('Mark ' . $no . ' as done?', 'Are you sure? This completes the request for ' . $who . '.', 'Yes, mark as done'); ?>>
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="paid"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
            <label for="odav-note">Remark (optional). Everyone on this request can read it.</label>
            <div class="odav-row"><input id="odav-note" type="text" name="note" maxlength="500" value="<?php echo h($acc['done_note'] ?? ''); ?>"><?php echo odav_note_button(); ?><button type="submit" class="odav-b odav-b-main" data-once>Done</button></div>
        </form>
        <?php if ($canReturn): ?>
        <form method="post" class="ap-form odav-return"<?php echo odav_ask('Return ' . $no . ' to the requester?', h($deptTitle) . ' will see your note, fix the request and send it back.', 'Yes, return it', 'warn'); ?>>
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="acc_return"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
            <label for="odav-ret">Need a correction? Tell the requester what to fix (required)</label>
            <div class="odav-row"><input id="odav-ret" type="text" name="remark" minlength="3" maxlength="500" required><button type="submit" class="odav-b odav-b-warn" data-once>Return to requester</button></div>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

function odav_remarks_box($conn, $p, array $row, array $a) {
    $list = odav_remarks($conn, $p, $row, $a);
    $open = (string)(odav_acc_row($p, $row)['status'] ?? '') !== 'DONE';
    ?>
    <div class="card odav-remarks">
        <h2><svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>Accounting remarks</h2>
        <p class="odav-m">Private to the Accounting team.</p>
        <?php foreach ($list as $m): $mid = (int)$m['id']; ?>
        <div class="odav-rm"><strong><?php echo h($m['author_name']); ?></strong> <span class="odav-m"><?php echo h(cax_date($m['created_at'], 'M j, g:i A')); ?><?php echo !empty($m['edited_at']) ? ' &middot; edited ' . h(cax_date($m['edited_at'], 'M j, g:i A')) : ''; ?></span><p><?php echo nl2br(h($m['body'])); ?></p>
            <?php if ($open && (int)$m['author_id'] === (int)$a['user_id']): ?>
            <details class="odav-edit"><summary class="odav-b odav-b-line">Edit</summary>
                <form method="post" class="ap-form"<?php echo odav_ask('Save this change?', 'Are you sure? Only the <strong>Accounting team</strong> can see it.', 'Yes, save change'); ?>>
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="acc_remark_edit"><input type="hidden" name="approval_id" value="<?php echo (int)$row['id']; ?>"><input type="hidden" name="remark_id" value="<?php echo $mid; ?>">
                    <textarea name="body" rows="3" maxlength="1000" required aria-label="Edit your remark"><?php echo h($m['body']); ?></textarea>
                    <div><button type="submit" class="odav-b" data-once>Save change</button></div>
                </form>
            </details>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <form method="post" class="ap-form"<?php echo odav_ask('Save this remark?', 'Are you sure? Only the <strong>Accounting team</strong> can see it.', 'Yes, save remark'); ?>>
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="acc_remark"><input type="hidden" name="approval_id" value="<?php echo (int)$row['id']; ?>">
            <label for="odav-body">New remark</label>
            <textarea id="odav-body" name="body" rows="2" maxlength="1000" placeholder="Write a remark for your team" required></textarea>
            <div><button type="submit" class="odav-b" data-once>Save remark</button></div>
        </form>
    </div>
    <?php
}

/** The confirm popup and the cut-off popup. $back = hidden fields that return a list action to the list. */
function odav_dialogs($approver, $back = '') {
    ?>
    <dialog class="odav-dlg" id="odav-ask" aria-labelledby="odav-ask-t">
        <h2 id="odav-ask-t" data-t></h2><p data-m></p>
        <div class="odav-dbtn"><button type="button" class="odav-b odav-b-line" data-close>Cancel</button><button type="button" class="odav-b" data-y></button></div>
    </dialog>
    <dialog class="odav-dlg" id="odav-cut" aria-labelledby="odav-cut-t">
        <form method="post">
            <?php echo csrf_field(), $back; ?><input type="hidden" name="action" value="cutoff"><input type="hidden" name="approval_id" value="">
            <h2 id="odav-cut-t" data-t></h2>
            <p>It will be tagged <strong>Cut-off</strong>. The requester and <?php echo h($approver); ?> will see the new date.</p>
            <label for="odav-date">Processing date</label>
            <input id="odav-date" type="date" name="cutoff_date" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" max="<?php echo date('Y-m-d', strtotime('+90 days')); ?>" required>
            <div class="odav-m">Next working day, Sundays skipped. Pick another date for holidays.</div>
            <div class="odav-dbtn"><button type="button" class="odav-b odav-b-line" data-close>Cancel</button><button type="submit" class="odav-b odav-b-warn" data-once>Yes, move it</button></div>
        </form>
    </dialog>
    <?php
}
