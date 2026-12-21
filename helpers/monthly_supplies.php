<?php
/* Monthly Supplies (V2.1042): fixed allotments, one-click monthly kit issue, run-out flags, stock alerts.
   Stock math uses office_supply_items.on_hand_qty - reserved_qty (live Supply Requests reserve stock). */
require_once __DIR__ . '/admin_supplies.php';

if (!function_exists('ms_can_edit')) {
    function ms_can_edit() {
        return (function_exists('ordesk_is_admin') && ordesk_is_admin()) || supply_is_admin_office();
    }
}

if (!function_exists('ms_section_for_department')) {
    function ms_section_for_department($department) {
        $map = [
            'ACCOUNTING' => 'Accounting', 'CASH MANAGEMENT' => 'Treasury', 'AUDIT' => 'Audit',
            'BILLING' => 'Billing & Collection', 'BILLING AND COLLECTION' => 'Billing & Collection',
            'CREATIVES / MARKETING' => 'Creatives', 'CREATIVE MARKETING / ONLINE' => 'Online',
            'HR' => 'HR', 'MIS' => 'MIS', 'MANAGEMENT INFORMATION SYSTEM' => 'MIS', 'MANAGEMENT INFORMATION SYSTEMS' => 'MIS',
            'PMMD' => 'PMMD', 'PMDD' => 'PMMD', 'ADMIN OFFICE' => 'Admin',
            'STOCK MANAGEMENT' => 'Stock Management', 'PRODUCTION' => 'Production',
        ];
        return $map[strtoupper(trim((string)$department))] ?? '';
    }
}

/* Month navigation: ?p=YYYY-MM, earliest 2026-01, never in the future. */
if (!function_exists('ms_period_pick')) {
    function ms_period_pick($raw) {
        $raw = trim((string)$raw);
        return (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) && $raw >= '2026-01' && $raw <= date('Y-m')) ? $raw : date('Y-m');
    }
}
if (!function_exists('ms_period_step')) {
    /* Neighbouring month ($dir -1 or +1), or null when it falls outside 2026-01..current month. */
    function ms_period_step($period, $dir) {
        $n = date('Y-m', strtotime($period . '-01 ' . ($dir < 0 ? '-1' : '+1') . ' month'));
        return ($n >= '2026-01' && $n <= date('Y-m')) ? $n : null;
    }
}

/* Every section that always appears in the Monthly Issue list, even before it has an allotment. */
if (!function_exists('ms_fixed_sections')) {
    function ms_fixed_sections() {
        return ['Accounting', 'Treasury', 'Audit', 'Billing & Collection', 'Creatives', 'Online', 'Production', 'Stock Management', 'Stock Control', 'HR', 'MIS', 'PMMD', 'Admin'];
    }
}

/* The logged-in user's own requester (reads $_SESSION, so acting-as is respected) or null when not linked. */
if (!function_exists('ms_session_requester')) {
    function ms_session_requester() {
        // Stock Control accounts (department "Stock Management - SC1..SC4") are the Stock Control section, not Stock Management.
        if (function_exists('ordesk_raw_role') && ordesk_raw_role() === 'STOCK_CONTROL') {
            return ['type' => 'SECTION', 'name' => 'Stock Control'];
        }
        if (function_exists('ordesk_is_branch_user') && ordesk_is_branch_user()) {
            return ['type' => 'BRANCH', 'name' => ordesk_current_branch()];
        }
        $name = ms_section_for_department(function_exists('ordesk_current_department') ? ordesk_current_department() : '');
        return $name !== '' ? ['type' => 'SECTION', 'name' => $name] : null;
    }
}

if (!function_exists('ms_available_sql')) {
    function ms_available_sql() { return '(i.on_hand_qty - i.reserved_qty)'; }
}

/* Every fixed section plus any section/branch with allotment rows. Each row gets this period's status:
   NOT_SET_UP (no active allotment) / PENDING / ISSUED / SKIPPED (kit recorded but nothing issued). */
if (!function_exists('ms_requesters')) {
    function ms_requesters($conn, $period) {
        $rows = [];
        foreach (ms_fixed_sections() as $s) $rows['SECTION|' . $s] = ['requester_type' => 'SECTION', 'requester_name' => $s, 'items' => 0, 'issued' => null, 'open_flags' => 0, 'status' => 'NOT_SET_UP'];
        $res = mysqli_query($conn, "SELECT requester_type, requester_name, SUM(is_active) AS items FROM supply_allotments GROUP BY requester_type, requester_name");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $k = $r['requester_type'] . '|' . $r['requester_name'];
            $r['issued'] = null; $r['open_flags'] = 0; $r['status'] = 'NOT_SET_UP';
            $r['items'] = intval($r['items']);
            if (isset($rows[$k])) $rows[$k]['items'] = $r['items']; else $rows[$k] = $r;
        }
        $stmt = mysqli_prepare($conn, "SELECT requester_type, requester_name, MAX(receiver_name) AS receiver_name, MAX(issued_at) AS issued_at, SUM(status='ISSUED') AS n_issued FROM supply_monthly_issues WHERE period=? AND kind='MONTHLY' GROUP BY requester_type, requester_name");
        mysqli_stmt_bind_param($stmt, 's', $period);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $k = $r['requester_type'] . '|' . $r['requester_name'];
            if (isset($rows[$k])) { $rows[$k]['issued'] = $r; $rows[$k]['status'] = intval($r['n_issued']) > 0 ? 'ISSUED' : 'SKIPPED'; }
        }
        mysqli_stmt_close($stmt);
        $stmt = mysqli_prepare($conn, "SELECT requester_type, requester_name, COUNT(*) AS n FROM supply_runout_flags WHERE status='OPEN' AND adl_stage IN ('NONE','APPROVED') AND period=? GROUP BY requester_type, requester_name");
        mysqli_stmt_bind_param($stmt, 's', $period);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $k = $r['requester_type'] . '|' . $r['requester_name'];
            if (isset($rows[$k])) $rows[$k]['open_flags'] = intval($r['n']);
        }
        mysqli_stmt_close($stmt);
        foreach ($rows as &$r) if ($r['status'] === 'NOT_SET_UP' && $r['items'] > 0) $r['status'] = 'PENDING';
        unset($r);
        $order = array_flip(array_map(function ($s) { return 'SECTION|' . $s; }, ms_fixed_sections()));
        uksort($rows, function ($a, $b) use ($order) {
            $ra = $order[$a] ?? (strncmp($a, 'SECTION', 7) === 0 ? 500 : 1000); $rb = $order[$b] ?? (strncmp($b, 'SECTION', 7) === 0 ? 500 : 1000);
            return $ra !== $rb ? $ra <=> $rb : strcmp($a, $b); // fixed sections first, then other sections, then branches
        });
        return array_values($rows);
    }
}

/* Chip counts for the Monthly Issue board: all / pending / issued (incl. skipped) / none (not set up). */
if (!function_exists('ms_status_counts')) {
    function ms_status_counts(array $requesters) {
        $c = ['all' => count($requesters), 'pending' => 0, 'issued' => 0, 'none' => 0];
        foreach ($requesters as $r) {
            if ($r['status'] === 'NOT_SET_UP') $c['none']++;
            elseif ($r['status'] === 'PENDING') $c['pending']++;
            else $c['issued']++;
        }
        return $c;
    }
}

/* One requester's allotment list joined to the item catalog (active and inactive lines). */
if (!function_exists('ms_allotments')) {
    function ms_allotments($conn, $type, $name) {
        $rows = [];
        $stmt = mysqli_prepare($conn, "SELECT a.id, a.supply_item_id, a.qty_per_month, a.is_active, i.item_code, i.item_description, i.category, i.uom, i.on_hand_qty, i.reserved_qty, " . ms_available_sql() . " AS available FROM supply_allotments a INNER JOIN office_supply_items i ON i.id=a.supply_item_id WHERE a.requester_type=? AND a.requester_name=? ORDER BY i.category, i.item_description");
        mysqli_stmt_bind_param($stmt, 'ss', $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

/* Requester's kit for a period: active allotments + what was issued + any open flag, keyed by item id. */
if (!function_exists('ms_kit')) {
    function ms_kit($conn, $period, $type, $name) {
        $kit = [];
        foreach (ms_allotments($conn, $type, $name) as $r) {
            if (!intval($r['is_active'])) continue;
            $r['issued_qty'] = null; $r['issue_status'] = ''; $r['receiver_name'] = ''; $r['issued_at'] = ''; $r['flag_open'] = false; $r['flag_stage'] = ''; $r['flag_id'] = 0; $r['flag_adl_note'] = ''; $r['flag_adl_name'] = '';
            $kit[intval($r['supply_item_id'])] = $r;
        }
        $stmt = mysqli_prepare($conn, "SELECT supply_item_id, SUM(issued_qty) AS qty, SUBSTRING_INDEX(GROUP_CONCAT(issued_qty ORDER BY id DESC), ',', 1) AS last_qty, MAX(status) AS st, MAX(receiver_name) AS rcv, MAX(issued_at) AS at FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? GROUP BY supply_item_id");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $id = intval($r['supply_item_id']);
            if (!isset($kit[$id])) continue;
            $kit[$id]['issued_qty'] = (float)$r['qty']; $kit[$id]['last_qty'] = (float)$r['last_qty']; $kit[$id]['issue_status'] = (string)$r['st'];
            $kit[$id]['receiver_name'] = (string)$r['rcv']; $kit[$id]['issued_at'] = (string)$r['at'];
        }
        mysqli_stmt_close($stmt);
        $stmt = mysqli_prepare($conn, "SELECT f.id, f.supply_item_id, f.adl_stage, f.adl_note, u.full_name AS adl_name FROM supply_runout_flags f LEFT JOIN users u ON u.id=f.adl_user_id WHERE f.period=? AND f.requester_type=? AND f.requester_name=? AND (f.status='OPEN' OR f.adl_stage='REJECTED')");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $id = intval($r['supply_item_id']);
            if (!isset($kit[$id])) continue;
            $kit[$id]['flag_stage'] = (string)$r['adl_stage']; $kit[$id]['flag_id'] = intval($r['id']); $kit[$id]['flag_adl_note'] = (string)$r['adl_note']; $kit[$id]['flag_adl_name'] = (string)$r['adl_name'];
            $kit[$id]['flag_open'] = in_array($r['adl_stage'], ['NONE', 'APPROVED'], true); // only Admin-visible reports count as open
        }
        mysqli_stmt_close($stmt);
        return array_values($kit);
    }
}

if (!function_exists('ms_check_requester')) {
    function ms_check_requester($type, $name) {
        $type = strtoupper(trim((string)$type));
        $name = trim(preg_replace('/\s+/', ' ', (string)$name));
        if (!in_array($type, ['SECTION', 'BRANCH'], true)) throw new RuntimeException('Choose Section or Branch.');
        if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('Enter a name of 1 to 80 characters.');
        return [$type, $name];
    }
}

if (!function_exists('ms_save_allotment')) {
    /* qty 0 or less switches the line off (kept so history and re-activating stay simple). */
    function ms_save_allotment($conn, $type, $name, $itemId, $qty) {
        [$type, $name] = ms_check_requester($type, $name);
        $itemId = intval($itemId);
        if (trim((string)$qty) === '') $qty = 0;
        if (!is_numeric($qty)) throw new RuntimeException('Quantity must be a number.');
        $qty = round((float)$qty, 2);
        if ($qty < 0 || $qty > 99999) throw new RuntimeException('Quantity must be between 0 and 99,999.');
        $chk = mysqli_query($conn, "SELECT id FROM office_supply_items WHERE id={$itemId} AND is_active=1 LIMIT 1");
        if (!$chk || mysqli_num_rows($chk) === 0) throw new RuntimeException('Choose an active supply item.');
        $active = $qty > 0 ? 1 : 0;
        $uid = intval($_SESSION['user_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "INSERT INTO supply_allotments (requester_type, requester_name, supply_item_id, qty_per_month, is_active, created_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE qty_per_month=VALUES(qty_per_month), is_active=VALUES(is_active)");
        mysqli_stmt_bind_param($stmt, 'ssidii', $type, $name, $itemId, $qty, $active, $uid);
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Unable to save the allotment.');
        mysqli_stmt_close($stmt);
        supply_log_activity($conn, 'ALLOTMENT_SAVED', $type . ':' . $name, "item_id={$itemId} qty={$qty}");
    }
}

/* "Save changes": every edited qty row of one requester in one transaction ($qtys = [itemId => qty]; 0 removes the line). */
if (!function_exists('ms_save_allotments')) {
    function ms_save_allotments($conn, $type, $name, array $qtys) {
        if (!$qtys) throw new RuntimeException('Nothing to save.');
        mysqli_begin_transaction($conn);
        try {
            foreach ($qtys as $itemId => $qty) ms_save_allotment($conn, $type, $name, $itemId, $qty);
            mysqli_commit($conn);
            return count($qtys);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('ms_add_requester')) {
    /* A requester exists through its allotment lines, so adding one needs its first item. */
    function ms_add_requester($conn, $type, $name, $itemId, $qty) {
        [$type, $name] = ms_check_requester($type, $name);
        if ((float)$qty <= 0) throw new RuntimeException('Enter a quantity above 0 for the first item.');
        ms_save_allotment($conn, $type, $name, $itemId, $qty);
        return [$type, $name];
    }
}

/* Issue a monthly kit (kind MONTHLY) or one extra line for an open flag (kind EXTRA).
   $lines = [itemId => ['issue'=>bool, 'qty'=>number, 'reason'=>string]]. All-or-nothing transaction.
   Returns the number of issued lines. Throws RuntimeException (user error) after a full rollback. */
if (!function_exists('ms_issue')) {
    function ms_issue($conn, $period, $type, $name, array $lines, $receiver, $kind = 'MONTHLY', $flagId = 0, $issuedDate = '') {
        [$type, $name] = ms_check_requester($type, $name);
        $kind = $kind === 'EXTRA' ? 'EXTRA' : 'MONTHLY';
        $flagId = intval($flagId);
        if (!preg_match('/^\d{4}-\d{2}$/', (string)$period)) throw new RuntimeException('Invalid period.');
        if ($period > date('Y-m')) throw new RuntimeException('You cannot issue for a future month.');
        $issuedDate = trim((string)$issuedDate) ?: date('Y-m-d');
        $d = DateTime::createFromFormat('!Y-m-d', $issuedDate);
        if (!$d || $d->format('Y-m-d') !== $issuedDate) throw new RuntimeException('Enter a valid date issued.');
        if ($issuedDate > date('Y-m-d')) throw new RuntimeException('Date issued cannot be in the future.');
        if ($issuedDate < $period . '-01') throw new RuntimeException('Date issued cannot be before the start of the month.');
        $issuedAt = $issuedDate . ' ' . date('H:i:s');
        $receiver = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$receiver));
        $uid = intval($_SESSION['user_id'] ?? 0);
        mysqli_begin_transaction($conn);
        try {
            if ($kind === 'MONTHLY') {
                $stmt = mysqli_prepare($conn, "SELECT id FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? AND kind='MONTHLY' FOR UPDATE");
                mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
                mysqli_stmt_execute($stmt);
                $dup = mysqli_stmt_get_result($stmt);
                $isDup = $dup && mysqli_num_rows($dup) > 0;
                mysqli_stmt_close($stmt);
                if ($isDup) throw new RuntimeException('Already issued for this month.');
            }
            $allot = [];
            foreach (ms_allotments($conn, $type, $name) as $a) if (intval($a['is_active'])) $allot[intval($a['supply_item_id'])] = (float)$a['qty_per_month'];
            if ($kind === 'EXTRA') {
                if ($flagId <= 0) throw new RuntimeException('Extra issue needs an open flag.');
                $res = mysqli_query($conn, "SELECT * FROM supply_runout_flags WHERE id={$flagId} FOR UPDATE");
                $flag = $res ? mysqli_fetch_assoc($res) : null;
                if (!$flag || $flag['status'] !== 'OPEN' || !in_array($flag['adl_stage'], ['NONE', 'APPROVED'], true) || $flag['requester_type'] !== $type || $flag['requester_name'] !== $name) throw new RuntimeException('This flag is no longer open.');
                $lines = array_intersect_key($lines, [intval($flag['supply_item_id']) => 1]);
                $allot = [intval($flag['supply_item_id']) => 0.0];
            }
            if (!$allot) throw new RuntimeException('This requester has no active allotment.');
            $ids = array_keys($allot);
            sort($ids);
            $res = mysqli_query($conn, "SELECT id, item_description, on_hand_qty, reserved_qty FROM office_supply_items WHERE id IN (" . implode(',', $ids) . ") ORDER BY id FOR UPDATE");
            $items = [];
            while ($res && ($r = mysqli_fetch_assoc($res))) $items[intval($r['id'])] = $r;

            $plan = []; $issuedCount = 0;
            foreach ($ids as $id) {
                $line = $lines[$id] ?? ['issue' => false];
                $doIssue = !empty($line['issue']);
                $qty = $doIssue ? round((float)($line['qty'] ?? 0), 2) : 0.0;
                $it = $items[$id] ?? null;
                if (!$it) throw new RuntimeException('A supply item no longer exists.');
                if ($doIssue) {
                    if ($qty <= 0) throw new RuntimeException('Enter a quantity above 0 for ' . $it['item_description'] . '.');
                    if ($kind === 'MONTHLY' && $qty > $allot[$id] + 0.0001) throw new RuntimeException($it['item_description'] . ': quantity is above the monthly allotment (' . (float)$allot[$id] . ').');
                    $avail = (float)$it['on_hand_qty'] - (float)$it['reserved_qty'];
                    if ($qty > $avail + 0.0001) throw new RuntimeException($it['item_description'] . ': only ' . (float)$avail . ' available in stock.');
                    $issuedCount++;
                }
                $plan[$id] = [$doIssue, $qty, trim((string)($line['reason'] ?? ''))];
            }
            if ($issuedCount === 0) throw new RuntimeException('Tick at least one item to issue.');

            $ref = supply_generate_movement_reference($conn, 'MS');
            $ins = mysqli_prepare($conn, "INSERT INTO supply_monthly_issues (period, requester_type, requester_name, supply_item_id, planned_qty, issued_qty, status, kind, skip_reason, receiver_name, issued_by, issued_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $upd = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty=? WHERE id=?");
            $firstIssueId = 0;
            foreach ($plan as $id => [$doIssue, $qty, $reason]) {
                $planned = $kind === 'MONTHLY' ? $allot[$id] : $qty;
                $status = $doIssue ? 'ISSUED' : 'SKIPPED';
                $skip = $doIssue ? null : ($reason !== '' ? mb_substr($reason, 0, 255) : null);
                $rcv = null; // the requester confirms receipt later (ms_confirm_receipt)
                mysqli_stmt_bind_param($ins, 'sssiddssssis', $period, $type, $name, $id, $planned, $qty, $status, $kind, $skip, $rcv, $uid, $issuedAt);
                if (!mysqli_stmt_execute($ins)) throw new RuntimeException('Unable to record the issue.');
                if (!$doIssue) continue;
                if (!$firstIssueId) $firstIssueId = intval(mysqli_insert_id($conn));
                $before = (float)$items[$id]['on_hand_qty']; $after = $before - $qty; $res_ = (float)$items[$id]['reserved_qty'];
                mysqli_stmt_bind_param($upd, 'di', $after, $id);
                if (!mysqli_stmt_execute($upd)) throw new RuntimeException('Unable to update stock.');
                supply_add_movement($conn, $id, 0, $kind === 'EXTRA' ? 'EXTRA_ISSUE' : 'MONTHLY_ISSUE', $qty, $before, $after, $res_, $res_, $ref, 'Monthly supplies: ' . $name);
            }
            mysqli_stmt_close($ins); mysqli_stmt_close($upd);
            if ($kind === 'EXTRA') mysqli_query($conn, "UPDATE supply_runout_flags SET status='RESOLVED', resolved_issue_id={$firstIssueId} WHERE id={$flagId}");
            supply_log_activity($conn, $kind . '_SUPPLIES_ISSUED', $ref, "{$type}:{$name} period={$period} lines={$issuedCount} receiver={$receiver}");
            mysqli_commit($conn);
            return $issuedCount;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

/* Requester flags "ran out early". Item must be in THEIR active allotment (403 otherwise). */
if (!function_exists('ms_flag')) {
    /* Requester confirms they got the released kit: fills receiver_name on the open ISSUED rows of their own period. Returns rows confirmed. */
    function ms_confirm_receipt($conn, $period, $type, $name, $receiver) {
        [$type, $name] = ms_check_requester($type, $name);
        $receiver = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$receiver));
        if ($receiver === '' || mb_strlen($receiver) > 120) throw new RuntimeException('Enter your name (1 to 120 characters).');
        $stmt = mysqli_prepare($conn, "UPDATE supply_monthly_issues SET receiver_name=? WHERE period=? AND requester_type=? AND requester_name=? AND status='ISSUED' AND receiver_name IS NULL");
        mysqli_stmt_bind_param($stmt, 'ssss', $receiver, $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $rows = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        if ($rows < 1) throw new RuntimeException('Nothing to confirm for this month.');
        supply_log_activity($conn, 'MONTHLY_SUPPLIES_RECEIVED', "{$type}:{$name}", "period={$period} receiver={$receiver} rows={$rows}");
        return $rows;
    }

    /* requester key => ['n' => lines, 'oldest' => issued_at] for released lines nobody confirmed yet this period (Admin dashboard). */
    function ms_unconfirmed_map($conn, $period) {
        $map = [];
        $stmt = mysqli_prepare($conn, "SELECT requester_type, requester_name, COUNT(*) AS n, MIN(issued_at) AS oldest FROM supply_monthly_issues WHERE period=? AND status='ISSUED' AND receiver_name IS NULL GROUP BY requester_type, requester_name");
        mysqli_stmt_bind_param($stmt, 's', $period);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) $map[$r['requester_type'] . '|' . $r['requester_name']] = ['n' => intval($r['n']), 'oldest' => (string)$r['oldest']];
        mysqli_stmt_close($stmt);
        return $map;
    }

    /* Count of released lines still waiting for the requester to confirm. */
    function ms_unconfirmed($conn, $period, $type, $name) {
        $stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? AND status='ISSUED' AND receiver_name IS NULL");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $c = intval(mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] ?? 0);
        mysqli_stmt_close($stmt);
        return $c;
    }

    /* The released lines the requester still has to confirm (e.g. only the extra bondpaper after a Release extra). */
    function ms_unconfirmed_lines($conn, $period, $type, $name) {
        $out = [];
        $stmt = mysqli_prepare($conn, "SELECT i.issued_qty, i.kind, s.item_description, s.uom FROM supply_monthly_issues i JOIN office_supply_items s ON s.id=i.supply_item_id WHERE i.period=? AND i.requester_type=? AND i.requester_name=? AND i.status='ISSUED' AND i.receiver_name IS NULL ORDER BY i.kind, s.item_description");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) $out[] = $r;
        mysqli_stmt_close($stmt);
        return $out;
    }

    /* Section = goes straight to Admin. Branch = needs an assigned ADL and a photo, goes to that ADL first (Reject is final for the month). */
    function ms_flag($conn, $period, $type, $name, $itemId, $note, $upload = null) {
        $itemId = intval($itemId);
        $ok = false;
        foreach (ms_allotments($conn, $type, $name) as $a) if (intval($a['supply_item_id']) === $itemId && intval($a['is_active'])) $ok = true;
        if (!$ok) throw new RuntimeException('That item is not in your monthly list.', 403);
        $stmt = mysqli_prepare($conn, "SELECT id FROM supply_runout_flags WHERE period=? AND requester_type=? AND requester_name=? AND supply_item_id=? AND (status='OPEN' OR adl_stage='REJECTED') LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'sssi', $period, $type, $name, $itemId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = $res && mysqli_num_rows($res) > 0;
        mysqli_stmt_close($stmt);
        if ($exists) throw new RuntimeException('You already reported this item this month.');
        $note = mb_substr(trim((string)$note), 0, 255);
        $uid = intval($_SESSION['user_id'] ?? 0);
        $stage = 'NONE'; $adlId = 0; $files = [];
        if ($type === 'BRANCH') {
            $adl = ms_adl_for_branch($conn, $name);
            if (!$adl) throw new RuntimeException('Your branch has no ADL assigned yet. Ask the Admin section to set it up.');
            $files = ms_store_photos($upload);
            if (!$files) throw new RuntimeException('Attach a photo that shows the item is empty.');
            $stage = 'PENDING'; $adlId = $adl['id'];
        }
        $stmt = mysqli_prepare($conn, "INSERT INTO supply_runout_flags (period, requester_type, requester_name, supply_item_id, note, flagged_by, adl_stage, adl_user_id) VALUES (?,?,?,?,NULLIF(?,''),?,?,NULLIF(?,0))");
        mysqli_stmt_bind_param($stmt, 'sssisisi', $period, $type, $name, $itemId, $note, $uid, $stage, $adlId);
        if (!mysqli_stmt_execute($stmt)) { foreach ($files as $x) @unlink(__DIR__ . '/../' . $x['path']); throw new RuntimeException('Unable to save the flag.'); }
        $flagId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        ms_save_flag_files($conn, $flagId, 'BRANCH', $files);
        supply_log_activity($conn, 'RUNOUT_FLAGGED', $type . ':' . $name, "item_id={$itemId}");
    }
}

/* Stock ledger per item for ONE requester + month: Beginning Balance = the monthly kit Admin gave, In = extras, Out = a ran-out report empties the running balance. Returns [itemId => ['begin'=>qty,'rows'=>[...]]]. */
if (!function_exists('ms_ledgers')) {
    function ms_ledgers($conn, $period, $type, $name) {
        $ev = []; $begin = [];
        $stmt = mysqli_prepare($conn, "SELECT supply_item_id, issued_qty, kind, issued_at AS at, receiver_name FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? AND status='ISSUED' AND issued_qty>0");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $id = intval($r['supply_item_id']);
            if ($r['kind'] !== 'EXTRA') { $begin[$id] = ($begin[$id] ?? 0) + (float)$r['issued_qty']; continue; } // the monthly kit IS the Beginning Balance
            $ev[$id][] = ['at' => $r['at'], 'in' => (float)$r['issued_qty'], 'out' => 0.0, 'text' => 'Extra released by Admin' . ($r['receiver_name'] ? ' (received by ' . $r['receiver_name'] . ')' : ' (not yet confirmed)')];
        }
        mysqli_stmt_close($stmt);
        $stmt = mysqli_prepare($conn, "SELECT supply_item_id, flagged_at AS at, note FROM supply_runout_flags WHERE period=? AND requester_type=? AND requester_name=? AND adl_stage IN ('NONE','APPROVED')");
        mysqli_stmt_bind_param($stmt, 'sss', $period, $type, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) $ev[intval($r['supply_item_id'])][] = ['at' => $r['at'], 'in' => 0.0, 'out' => null, 'text' => 'Ran out early' . ($r['note'] !== null && $r['note'] !== '' ? ': ' . $r['note'] : '')];
        mysqli_stmt_close($stmt);
        $led = [];
        foreach (array_unique(array_merge(array_keys($ev), array_keys($begin))) as $id) {
            $rows = $ev[$id] ?? [];
            usort($rows, function ($a, $b) { return strcmp((string)$a['at'], (string)$b['at']); });
            $bal = (float)($begin[$id] ?? 0);
            foreach ($rows as &$r) {
                if ($r['out'] === null) $r['out'] = $bal; // ran out = whatever was left
                $bal += $r['in'] - $r['out'];
                $r['bal'] = $bal;
            }
            unset($r);
            $led[$id] = ['begin' => (float)($begin[$id] ?? 0), 'rows' => $rows];
        }
        return $led;
    }
}

/* ---- Branch "Ran out early": the branch ADL decides first (Approve / Resubmit / Reject), only then Admin sees it. ---- */
if (!function_exists('ms_adl_for_branch')) {
    /* The ADL assigned to a branch in ADL Branch Setup, or null (then the branch cannot report). */
    function ms_adl_for_branch($conn, $branch) {
        $stmt = @mysqli_prepare($conn, "SELECT u.id, u.full_name FROM adl_branch_assignments a JOIN users u ON u.id=a.adl_user_id WHERE a.branch_code=? AND UPPER(COALESCE(u.status,'ACTIVE'))='ACTIVE' LIMIT 1");
        if (!$stmt) return null; // table not created yet = no ADL set up
        $code = strtoupper(trim((string)$branch));
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ? ['id' => intval($row['id']), 'name' => (string)$row['full_name']] : null;
    }
}

if (!function_exists('ms_is_adl')) {
    function ms_is_adl() { return function_exists('ordesk_current_department') && strtoupper(trim((string)ordesk_current_department())) === 'ADL' && intval($_SESSION['user_id'] ?? 0) > 0; }
}

if (!function_exists('ms_store_photos')) {
    /* Saves up to 3 JPG/PNG photos from one multi-file input into private_storage/monthly_supplies. Returns [['path','original_name','mime','size']]. */
    function ms_store_photos($upload, $max = 3) {
        require_once __DIR__ . '/upload.php';
        $list = [];
        if (is_array($upload) && isset($upload['name'])) {
            foreach ((array)$upload['name'] as $i => $name) {
                $err = intval(((array)$upload['error'])[$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE || trim((string)$name) === '') continue;
                $list[] = ['name' => $name, 'tmp_name' => ((array)$upload['tmp_name'])[$i] ?? '', 'size' => ((array)$upload['size'])[$i] ?? 0, 'error' => $err];
            }
        }
        if (count($list) > $max) throw new RuntimeException('Attach at most ' . $max . ' photos.');
        $saved = [];
        try {
            foreach ($list as $i => $f) {
                $meta = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], 'Photo ' . ($i + 1));
                if (!$meta) continue;
                if (!in_array($meta['extension'], ['jpg', 'jpeg', 'png'], true)) throw new RuntimeException('Photos must be JPG or PNG.');
                $relative = 'private_storage/monthly_supplies/' . date('Y') . '/' . date('m');
                $dir = __DIR__ . '/../' . $relative;
                ordesk_ensure_upload_dir($dir);
                $stored = bin2hex(random_bytes(18)) . '.' . $meta['extension'];
                if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $stored)) throw new RuntimeException('Unable to save the photo.');
                $saved[] = ['path' => $relative . '/' . $stored, 'original_name' => mb_substr($meta['original_name'], 0, 255), 'mime' => $meta['mime'], 'size' => $meta['size']];
            }
        } catch (Throwable $e) {
            foreach ($saved as $s) @unlink(__DIR__ . '/../' . $s['path']);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage());
        }
        return $saved;
    }
}

if (!function_exists('ms_save_flag_files')) {
    function ms_save_flag_files($conn, $flagId, $kind, array $files) {
        $uid = intval($_SESSION['user_id'] ?? 0);
        foreach ($files as $f) {
            $stmt = mysqli_prepare($conn, "INSERT INTO supply_runout_files (flag_id, kind, path, original_name, mime, size, uploaded_by) VALUES (?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, 'issssii', $flagId, $kind, $f['path'], $f['original_name'], $f['mime'], $f['size'], $uid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}

if (!function_exists('ms_flag_files')) {
    /* [flagId => [file rows]] for the given flag ids. */
    function ms_flag_files($conn, array $flagIds) {
        $ids = array_values(array_filter(array_map('intval', $flagIds)));
        $out = [];
        if (!$ids) return $out;
        $res = mysqli_query($conn, "SELECT id, flag_id, kind, original_name, created_at FROM supply_runout_files WHERE flag_id IN (" . implode(',', $ids) . ") ORDER BY id");
        while ($res && ($r = mysqli_fetch_assoc($res))) $out[intval($r['flag_id'])][] = $r;
        return $out;
    }
}

if (!function_exists('ms_adl_queue')) {
    /* Flags waiting for this ADL, oldest first. */
    function ms_adl_queue($conn, $adlUserId) {
        $uid = intval($adlUserId);
        $rows = [];
        $res = mysqli_query($conn, "SELECT f.id, f.period, f.requester_name, f.supply_item_id, f.note, f.flagged_at, i.item_description, i.uom FROM supply_runout_flags f INNER JOIN office_supply_items i ON i.id=f.supply_item_id WHERE f.adl_stage='PENDING' AND f.adl_user_id={$uid} ORDER BY f.flagged_at");
        while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
        return $rows;
    }
}

if (!function_exists('ms_adl_decide')) {
    /* $decision: APPROVE | RESUBMIT | REJECT. Site visit needs remarks and the ADL's own photo; resubmit / reject need a reason. */
    function ms_adl_decide($conn, $flagId, $adlUserId, $decision, $note, $siteVisit, $upload) {
        $flagId = intval($flagId); $adlUserId = intval($adlUserId);
        $note = mb_substr(trim((string)$note), 0, 255);
        $decision = strtoupper((string)$decision);
        if (!in_array($decision, ['APPROVE', 'RESUBMIT', 'REJECT'], true)) throw new RuntimeException('Choose Approve, Resubmit or Reject.');
        if ($decision !== 'APPROVE' && $note === '') throw new RuntimeException('Write the reason for ' . ($decision === 'REJECT' ? 'rejecting' : 'asking for a new photo') . '.');
        $siteVisit = ($decision === 'APPROVE' && $siteVisit) ? 1 : 0;
        if ($siteVisit && $note === '') throw new RuntimeException('Site visit: write your remarks.');
        $files = ($siteVisit) ? ms_store_photos($upload) : [];
        if ($siteVisit && !$files) throw new RuntimeException('Site visit: attach your own photo for Admin.');
        mysqli_begin_transaction($conn);
        try {
            $res = mysqli_query($conn, "SELECT id, adl_stage, adl_user_id FROM supply_runout_flags WHERE id={$flagId} FOR UPDATE");
            $f = $res ? mysqli_fetch_assoc($res) : null;
            if (!$f || $f['adl_stage'] !== 'PENDING' || intval($f['adl_user_id']) !== $adlUserId) throw new RuntimeException('This report is no longer waiting for you.', 403);
            $stage = ['APPROVE' => 'APPROVED', 'RESUBMIT' => 'RETURNED', 'REJECT' => 'REJECTED'][$decision];
            $status = $decision === 'REJECT' ? 'DISMISSED' : 'OPEN';
            $stmt = mysqli_prepare($conn, "UPDATE supply_runout_flags SET adl_stage=?, status=?, adl_note=NULLIF(?,''), adl_site_visit=?, adl_decided_at=NOW() WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'sssii', $stage, $status, $note, $siteVisit, $flagId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            ms_save_flag_files($conn, $flagId, 'ADL', $files);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            foreach ($files as $s) @unlink(__DIR__ . '/../' . $s['path']);
            throw $e;
        }
        supply_log_activity($conn, 'RUNOUT_ADL_' . $decision, (string)$flagId, $siteVisit ? 'site_visit=1' : '');
    }
}

if (!function_exists('ms_resubmit')) {
    /* Branch answers a Resubmit with new photo(s); the report goes back to the same ADL. */
    function ms_resubmit($conn, $flagId, $type, $name, $note, $upload) {
        $flagId = intval($flagId);
        $files = ms_store_photos($upload);
        if (!$files) throw new RuntimeException('Attach a new photo.');
        $note = mb_substr(trim((string)$note), 0, 255);
        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "SELECT id, adl_stage FROM supply_runout_flags WHERE id=? AND requester_type=? AND requester_name=? FOR UPDATE");
            mysqli_stmt_bind_param($stmt, 'iss', $flagId, $type, $name);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $f = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);
            if (!$f || $f['adl_stage'] !== 'RETURNED') throw new RuntimeException('This report is not waiting for a new photo.', 403);
            mysqli_query($conn, "UPDATE supply_runout_flags SET adl_stage='PENDING', note=COALESCE(NULLIF('" . mysqli_real_escape_string($conn, $note) . "',''), note) WHERE id={$flagId}");
            ms_save_flag_files($conn, $flagId, 'BRANCH', $files);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            foreach ($files as $s) @unlink(__DIR__ . '/../' . $s['path']);
            throw $e;
        }
        supply_log_activity($conn, 'RUNOUT_RESUBMITTED', (string)$flagId, '');
    }
}

if (!function_exists('ms_dismiss_flag')) {
    function ms_dismiss_flag($conn, $flagId) {
        $flagId = intval($flagId);
        mysqli_query($conn, "UPDATE supply_runout_flags SET status='DISMISSED' WHERE id={$flagId} AND status='OPEN'");
        if (mysqli_affected_rows($conn) !== 1) throw new RuntimeException('This flag is no longer open.');
        supply_log_activity($conn, 'RUNOUT_DISMISSED', (string)$flagId, '');
    }
}

if (!function_exists('ms_open_flags')) {
    function ms_open_flags($conn, $period = null) {
        $rows = [];
        $pw = $period === null ? '' : " AND f.period='" . mysqli_real_escape_string($conn, (string)$period) . "'";
        $res = mysqli_query($conn, "SELECT f.id, f.period, f.requester_type, f.requester_name, f.supply_item_id, f.note, f.flagged_at, f.adl_stage, f.adl_note, f.adl_site_visit, f.adl_decided_at, ua.full_name AS adl_name, i.item_description, i.uom, a.qty_per_month, " . ms_available_sql() . " AS available FROM supply_runout_flags f INNER JOIN office_supply_items i ON i.id=f.supply_item_id LEFT JOIN users ua ON ua.id=f.adl_user_id LEFT JOIN supply_allotments a ON a.requester_type=f.requester_type AND a.requester_name=f.requester_name AND a.supply_item_id=f.supply_item_id WHERE f.status='OPEN' AND f.adl_stage IN ('NONE','APPROVED'){$pw} ORDER BY f.flagged_at");
        while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
        return $rows;
    }
}

/* low = available <= threshold; short = total active monthly allotment > available. */
if (!function_exists('ms_stock_alerts')) {
    function ms_stock_alerts($conn) {
        $out = ['low' => [], 'short' => [], 'items' => []];
        $res = mysqli_query($conn, "SELECT i.id, i.item_code, i.category, i.item_description, i.uom, i.threshold_qty, i.on_hand_qty, i.reserved_qty, " . ms_available_sql() . " AS available, COALESCE(t.total,0) AS monthly_total FROM office_supply_items i LEFT JOIN (SELECT supply_item_id, SUM(qty_per_month) AS total FROM supply_allotments WHERE is_active=1 GROUP BY supply_item_id) t ON t.supply_item_id=i.id WHERE i.is_active=1 AND (t.total IS NOT NULL OR i.threshold_qty>0) ORDER BY i.category, i.item_description");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $r['is_low'] = (float)$r['available'] <= (float)$r['threshold_qty'];
            $r['is_short'] = (float)$r['monthly_total'] > (float)$r['available'];
            if ($r['is_low']) $out['low'][] = $r;
            if ($r['is_short']) $out['short'][] = $r;
            $out['items'][] = $r;
        }
        return $out;
    }
}

if (!function_exists('ms_history')) {
    /* One row per release (same requester + period + kind + issued_at), newest first, with its item lines attached.
       $f = [type, name, period, kind (MONTHLY|EXTRA), unconfirmed (bool)]. Returns [rows, total]. Paging is done in SQL, nothing is silently capped. */
    function ms_releases($conn, array $f, $page = 1, $per = 15) {
        $w = ['1=1'];
        $e = function ($v) use ($conn) { return "'" . mysqli_real_escape_string($conn, (string)$v) . "'"; };
        if (!empty($f['name'])) $w[] = "requester_type=" . $e($f['type']) . " AND requester_name=" . $e($f['name']);
        if (!empty($f['period']) && preg_match('/^\d{4}-\d{2}$/', $f['period'])) $w[] = "period=" . $e($f['period']);
        if (!empty($f['kind']) && in_array($f['kind'], ['MONTHLY', 'EXTRA'], true)) $w[] = "kind=" . $e($f['kind']);
        if (!empty($f['issued_only'])) $w[] = "status='ISSUED'";
        $where = implode(' AND ', $w);
        $having = !empty($f['unconfirmed']) ? ' HAVING n_unconf > 0' : '';
        $grp = "FROM supply_monthly_issues WHERE {$where} GROUP BY requester_type, requester_name, period, kind, issued_at{$having}";
        $res = mysqli_query($conn, "SELECT COUNT(*) FROM (SELECT SUM(status='ISSUED' AND receiver_name IS NULL) AS n_unconf {$grp}) t");
        $total = $res ? intval(mysqli_fetch_row($res)[0]) : 0;
        $per = max(1, min(50, intval($per))); $off = (max(1, intval($page)) - 1) * $per;
        $rows = [];
        $res = mysqli_query($conn, "SELECT requester_type, requester_name, period, kind, issued_at, SUM(status='ISSUED') AS n_issued, SUM(status='SKIPPED') AS n_skipped, SUM(status='ISSUED' AND receiver_name IS NULL) AS n_unconf, MAX(receiver_name) AS receiver_name {$grp} ORDER BY issued_at DESC, MIN(id) DESC LIMIT {$per} OFFSET {$off}");
        while ($res && ($r = mysqli_fetch_assoc($res))) { $r['items'] = []; $rows[] = $r; }
        if ($rows) {
            $or = [];
            foreach ($rows as $r) $or[] = "(h.requester_type=" . $e($r['requester_type']) . " AND h.requester_name=" . $e($r['requester_name']) . " AND h.period=" . $e($r['period']) . " AND h.kind=" . $e($r['kind']) . " AND h.issued_at=" . $e($r['issued_at']) . ")";
            $res = mysqli_query($conn, "SELECT h.requester_type, h.requester_name, h.period, h.kind, h.issued_at, h.issued_qty, h.status, h.skip_reason, i.item_description, i.uom FROM supply_monthly_issues h INNER JOIN office_supply_items i ON i.id=h.supply_item_id WHERE " . implode(' OR ', $or) . " ORDER BY i.item_description");
            $idx = [];
            foreach ($rows as $k => $r) $idx[$r['requester_type'] . '|' . $r['requester_name'] . '|' . $r['period'] . '|' . $r['kind'] . '|' . $r['issued_at']] = $k;
            while ($res && ($x = mysqli_fetch_assoc($res))) {
                $k = $idx[$x['requester_type'] . '|' . $x['requester_name'] . '|' . $x['period'] . '|' . $x['kind'] . '|' . $x['issued_at']] ?? null;
                if ($k !== null) $rows[$k]['items'][] = $x;
            }
        }
        return [$rows, $total];
    }

    function ms_history($conn, $limit = 100, $type = '', $name = '') {
        $limit = max(1, min(500, intval($limit)));
        $rows = [];
        $where = $type !== '' ? " WHERE h.requester_type='" . mysqli_real_escape_string($conn, $type) . "' AND h.requester_name='" . mysqli_real_escape_string($conn, $name) . "'" : '';
        $res = mysqli_query($conn, "SELECT h.*, i.item_description, i.uom FROM supply_monthly_issues h INNER JOIN office_supply_items i ON i.id=h.supply_item_id{$where} ORDER BY h.id DESC LIMIT {$limit}");
        while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
        return $rows;
    }
}
