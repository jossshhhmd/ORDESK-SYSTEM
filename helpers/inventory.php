<?php
/* Inventory v1: static branch map from Excel "BRANCH REMOTE ID 2026" (John 2026-12-18). OFJI is a section, not a branch; SWASIA stays outside the map. */
if (!function_exists('inv_branch_map')) {
    function inv_branch_map() {
        return [
            'OCAMPOS' => ['OBIC', 'OFAR', 'OGAL', 'OMEG', 'OMOA', 'ORMI'],
            'MM1' => ['ERMI', 'FISH', 'LZRO', 'MANI', 'MLAO', 'GLOR', 'AYLA', 'ASIA', 'JOSE', 'CENT'],
            'MM2' => ['VENI', 'FAR3', 'GALE', 'MRKT', 'MKT2', 'MEGA', 'NOVA', 'HILS'], // MRKT = Excel "MRKT TJW"
            'MM3' => ['MAIN', 'NOMA', 'MAN2', 'ANGO', 'KINA', 'STLU', 'STAY', 'SNAG', 'POLO'],
            'NORTH' => ['BALI', 'SMBB', 'CLRK', 'HAB2', 'PAMP', 'SCAB', 'SMLU', 'STAR'],
            'PROVINCE SOUTH' => ['BACO', 'BTGS', 'DSMA', 'LCNA', 'LIP2', 'NAGA', 'GEN3', 'SPAB', 'SMCL', 'TNZA'],
            'METRO SOUTH' => ['FILI', 'SOUT', 'ALTC', 'ROSA', 'BICU', 'SCT3', 'PITX', 'SNUV'],
            'VIS' => ['SBAC', 'SCBU', 'SILO', 'JARO', 'SIDE'], // JARO = Excel "ROBI / JARO", code already used by charges_entry_catalog
            'MIN' => ['LIM2', 'SCDO', 'SDAV', 'SGEN', 'TRIO'],
        ];
    }
}
if (!function_exists('inv_branch_area')) {
    function inv_branch_area($code) {
        $code = strtoupper(trim((string)$code));
        foreach (inv_branch_map() as $area => $codes) if (in_array($code, $codes, true)) return $area;
        return '';
    }
}
if (!function_exists('inv_branch_company')) {
    function inv_branch_company($code) {
        $area = inv_branch_area($code);
        return $area === '' ? '' : ($area === 'OCAMPOS' ? 'OCAMPOS' : 'SW');
    }
}
if (!function_exists('inv_all_branches')) {
    function inv_all_branches() {
        return array_merge(...array_values(inv_branch_map()));
    }
}

/* ---- Ledger (S4): ONE where-builder for the table, the item popup and the CSV export. ---- */
if (!function_exists('inv_ledger_from_sql')) {
    function inv_ledger_from_sql() {
        return "office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id";
    }
}
if (!function_exists('inv_ledger_filters')) {
    function inv_ledger_filters(array $src) {
        $company = strtoupper(trim((string)($src['company'] ?? '')));
        $area = strtoupper(trim((string)($src['area'] ?? '')));
        $month = trim((string)($src['month'] ?? ''));
        return [
            'company' => in_array($company, ['SW', 'OCAMPOS'], true) ? $company : '',
            'area' => isset(inv_branch_map()[$area]) ? $area : '',
            'location' => mb_substr(trim((string)($src['location'] ?? '')), 0, 80),
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : '',
            'item' => max(0, intval($src['item'] ?? 0)),
            'q' => mb_substr(trim((string)($src['q'] ?? '')), 0, 100),
        ];
    }
}
if (!function_exists('inv_ledger_where')) {
    function inv_ledger_where($conn, array $f) {
        $base = [
            'from' => $f['month'] !== '' ? $f['month'] . '-01' : '2000-01-01',
            'to' => $f['month'] !== '' ? date('Y-m-t', strtotime($f['month'] . '-01')) : date('Y-m-d'),
            'flow' => 'all', 'item_id' => $f['item'], 'category' => '', 'branch' => '', 'user' => '', 'q' => $f['q'], 'dest' => $f['location'],
        ];
        $where = supply_movement_where_sql($conn, $base, false);
        $map = inv_branch_map();
        $codes = null;
        if ($f['area'] !== '') $codes = $map[$f['area']];
        elseif ($f['company'] === 'OCAMPOS') $codes = $map['OCAMPOS'];
        elseif ($f['company'] === 'SW') { unset($map['OCAMPOS']); $codes = array_merge(...array_values($map)); }
        if ($codes !== null) {
            $in = implode(',', array_map(function ($c) use ($conn) { return "'" . mysqli_real_escape_string($conn, $c) . "'"; }, $codes));
            $where .= ' AND ' . supply_movement_dest_sql() . " IN ({$in})";
        }
        return $where;
    }
}
if (!function_exists('inv_ledger_rows')) {
    function inv_ledger_rows($conn, array $f, $limit = 500, $offset = 0) {
        $sql = "SELECT m.id, m.supply_item_id, m.created_at, m.movement_type, m.quantity, m.before_on_hand, m.after_on_hand, m.reference_no, m.reason, m.performed_by_email, i.item_code, i.item_description, i.uom, " . supply_movement_dest_sql() . " AS dest
                FROM " . inv_ledger_from_sql() . " WHERE " . inv_ledger_where($conn, $f) . " ORDER BY m.created_at, m.id LIMIT " . intval($limit) . " OFFSET " . max(0, intval($offset));
        $res = mysqli_query($conn, $sql);
        $rows = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
        return $rows;
    }
}
/* Admin on_hand just before the item's first movement on/after $from (unfiltered); current on_hand when nothing moved since. */
if (!function_exists('inv_begin_balance')) {
    function inv_begin_balance($conn, $itemId, $from) {
        $stmt = mysqli_prepare($conn, "SELECT before_on_hand FROM office_supply_movements WHERE supply_item_id=? AND created_at>=? ORDER BY created_at, id LIMIT 1");
        $from = $from . ' 00:00:00';
        mysqli_stmt_bind_param($stmt, 'is', $itemId, $from);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if ($row) return (float)$row['before_on_hand'];
        $res = mysqli_query($conn, "SELECT on_hand_qty FROM office_supply_items WHERE id=" . intval($itemId));
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return (float)($row['on_hand_qty'] ?? 0);
    }
}

/* ---- Adjust / Count (S5, S6): set an item to a new on-hand qty. Caller owns the transaction. ---- */
if (!function_exists('inv_reason')) {
    function inv_reason($conn, $reasonId, $name = '') {
        $stmt = mysqli_prepare($conn, "SELECT * FROM supply_adjust_reasons WHERE (id=? OR name=?) AND is_active=1 LIMIT 1");
        $reasonId = intval($reasonId);
        mysqli_stmt_bind_param($stmt, 'is', $reasonId, $name);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$row) throw new RuntimeException('Choose an active reason.');
        return $row;
    }
}
/* One quantity gate for Adjust/Count/Receive/Transfer: numeric only, 0..9,999,999 (column is DECIMAL(12,2)). */
if (!function_exists('inv_qty')) {
    function inv_qty($v) {
        $v = trim((string)$v);
        if (!preg_match('/^-?(\d+(\.\d{0,2})?|\.\d{1,2})$/', $v)) throw new RuntimeException('Quantities must be plain numbers with up to 2 decimals.');
        $q = (float)$v;
        if ($q < 0 || $q > 9999999) throw new RuntimeException('Quantity must be between 0 and 9,999,999.');
        return $q;
    }
}
/* Lines map: blank = skipped, anything else must pass inv_qty, zero = skipped. */
if (!function_exists('inv_qty_lines')) {
    function inv_qty_lines(array $lines) {
        $out = [];
        foreach ($lines as $id => $q) {
            if (trim((string)$q) === '') continue;
            $q = inv_qty($q);
            if ($q <= 0) continue;
            $id = intval($id); // '118' and '0118' are the same item
            if (isset($out[$id])) throw new RuntimeException('The same item appears twice in this list.');
            $out[$id] = $q;
        }
        return $out;
    }
}
/* Receive/Transfer only touch active items (Adjust stays open so a deactivated item's count can still be corrected). */
if (!function_exists('inv_assert_active')) {
    function inv_assert_active($conn, $itemId) {
        $res = mysqli_query($conn, "SELECT item_description FROM office_supply_items WHERE id=" . intval($itemId) . " AND is_active=1 LIMIT 1");
        if (!$res || mysqli_num_rows($res) === 0) throw new RuntimeException('Supply item is inactive or not found.');
    }
}
if (!function_exists('inv_set_on_hand')) {
    function inv_set_on_hand($conn, $itemId, $newQty, array $reason, $remarks, $snap = null) {
        $remarks = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$remarks));
        if ((int)$reason['needs_remarks'] === 1 && $remarks === '') throw new RuntimeException('Remarks are required for "' . $reason['name'] . '".');
        $newQty = inv_qty($newQty);
        $res = mysqli_query($conn, "SELECT id, item_description, on_hand_qty, reserved_qty FROM office_supply_items WHERE id=" . intval($itemId) . " FOR UPDATE");
        $item = $res ? mysqli_fetch_assoc($res) : null;
        if (!$item) throw new RuntimeException('Supply item not found.');
        if ($snap !== null && $snap !== '' && abs((float)$snap - (float)$item['on_hand_qty']) > 0.000001) throw new RuntimeException($item['item_description'] . ': stock changed since you opened this page (now ' . (float)$item['on_hand_qty'] . '). Reload and try again.');
        if ($newQty < (float)$item['reserved_qty'] - 0.000001) throw new RuntimeException($item['item_description'] . ': new quantity cannot be below reserved stock (' . (float)$item['reserved_qty'] . ').');
        $delta = $newQty - (float)$item['on_hand_qty'];
        if (abs($delta) < 0.000001) return false;
        if ($reason['direction'] === 'OUT' && $delta > 0) throw new RuntimeException('"' . $reason['name'] . '" can only lower stock.');
        if ($reason['direction'] === 'IN' && $delta < 0) throw new RuntimeException('"' . $reason['name'] . '" can only raise stock.');
        $text = mb_substr($reason['name'] . ($remarks !== '' ? ': ' . $remarks : ''), 0, 255);
        supply_apply_stock_change($conn, intval($itemId), $delta > 0 ? 'ADJUSTMENT_ADD' : 'ADJUSTMENT_DEDUCT', abs($delta), '', $text);
        return true;
    }
}
/* Count post: $lines = [itemId => ['snap'=>qty shown on the sheet, 'count'=>counted qty]]. Stops if stock moved since the sheet was opened. */
if (!function_exists('inv_post_count')) {
    function inv_post_count($conn, array $lines) {
        ksort($lines);
        mysqli_begin_transaction($conn);
        try {
            $reason = inv_reason($conn, 0, 'Count correction');
            $changed = 0;
            foreach ($lines as $id => $l) {
                if (trim((string)$l['count']) === '') continue;
                $l['count'] = inv_qty($l['count']);
                if (abs($l['count'] - (float)$l['snap']) < 0.000001) continue;
                $res = mysqli_query($conn, "SELECT item_description, on_hand_qty FROM office_supply_items WHERE id=" . intval($id) . " FOR UPDATE");
                $live = $res ? mysqli_fetch_assoc($res) : null;
                if (!$live) throw new RuntimeException('A supply item no longer exists.');
                if (abs((float)$live['on_hand_qty'] - (float)$l['snap']) > 0.000001) throw new RuntimeException($live['item_description'] . ' changed since this count sheet was opened. Reload the sheet and count again. Nothing was saved.');
                if (inv_set_on_hand($conn, $id, $l['count'], $reason, '')) $changed++;
            }
            mysqli_commit($conn);
            return $changed;
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
    }
}

/* ---- Receive delivery (S6): DR row first (UNIQUE dr_no), then one STOCK_IN per line. $lines = [itemId => qty]. ---- */
if (!function_exists('inv_receive')) {
    function inv_receive($conn, $drNo, $supplier, $deliveredOn, $remarks, array $lines) {
        $drNo = strtoupper(trim((string)$drNo));
        $supplier = trim((string)$supplier);
        $remarks = trim((string)$remarks);
        if ($drNo === '' || strlen($drNo) > 60) throw new RuntimeException('Enter a DR number (up to 60 characters).');
        if (strlen($supplier) > 160 || strlen($remarks) > 255) throw new RuntimeException('Supplier or remarks is too long.');
        $d = DateTime::createFromFormat('!Y-m-d', (string)$deliveredOn);
        if (!$d || $d->format('Y-m-d') !== $deliveredOn || $deliveredOn > date('Y-m-d')) throw new RuntimeException('Enter a valid delivery date (not in the future).');
        $lines = inv_qty_lines($lines);
        if (!$lines) throw new RuntimeException('Enter a received quantity for at least one item.');
        ksort($lines);
        $uid = intval($_SESSION['user_id'] ?? 0);
        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "INSERT INTO supply_deliveries (dr_no, supplier, delivered_on, remarks, received_by) VALUES (?,NULLIF(?,''),?,NULLIF(?,''),?)");
            mysqli_stmt_bind_param($stmt, 'ssssi', $drNo, $supplier, $deliveredOn, $remarks, $uid);
            try { $ok = mysqli_stmt_execute($stmt); } catch (mysqli_sql_exception $e) { $ok = false; }
            $errno = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            if (!$ok) throw new RuntimeException($errno === 1062 ? 'DR number already received.' : 'Unable to record the delivery.');
            foreach ($lines as $id => $qty) { inv_assert_active($conn, $id); supply_apply_stock_change($conn, intval($id), 'STOCK_IN', $qty, $drNo, mb_substr('Delivery received' . ($supplier !== '' ? ' from ' . $supplier : ''), 0, 255)); }
            supply_log_activity($conn, 'DELIVERY_RECEIVED', $drNo, count($lines) . ' line(s)');
            mysqli_commit($conn);
            return count($lines);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
    }
}

/* ---- Transfer (S7): Admin stock out to a branch/section, available-checked, item id ASC lock order. ---- */
if (!function_exists('inv_transfer')) {
    function inv_transfer($conn, $dest, array $lines) {
        $dest = trim((string)$dest);
        $sections = function_exists('ms_fixed_sections') ? ms_fixed_sections() : [];
        $isBranch = in_array(strtoupper($dest), inv_all_branches(), true);
        if (!$isBranch && !in_array($dest, $sections, true)) throw new RuntimeException('Choose a valid branch or section.');
        if ($isBranch) $dest = strtoupper($dest);
        $lines = inv_qty_lines($lines);
        if (!$lines) throw new RuntimeException('Enter a transfer quantity for at least one item.');
        ksort($lines);
        mysqli_begin_transaction($conn);
        try {
            $ref = supply_generate_movement_reference($conn, 'TRF');
            foreach ($lines as $id => $qty) { inv_assert_active($conn, $id); supply_apply_stock_change($conn, intval($id), 'TRANSFER_OUT', $qty, $ref, 'Transfer: ' . $dest); }
            supply_log_activity($conn, 'STOCK_TRANSFER', $ref, $dest . ' / ' . count($lines) . ' line(s)');
            mysqli_commit($conn);
            return count($lines);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
    }
}

/* ---- Monthly Need (S7): active allotments per item split Sections / Ocampos / SW. OFJI is counted once, as Stock Control. ---- */
if (!function_exists('inv_monthly_need')) {
    function inv_monthly_need($conn) {
        $per = [];
        $res = mysqli_query($conn, "SELECT supply_item_id, requester_type, requester_name, qty_per_month FROM supply_allotments WHERE is_active=1");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $type = $r['requester_type']; $name = $r['requester_name'];
            if ($type === 'BRANCH' && strtoupper($name) === 'OFJI') { $type = 'SECTION'; $name = 'Stock Control'; }
            $per[intval($r['supply_item_id'])][$type . '|' . $name] = (float)$r['qty_per_month']; // same key twice = counted once
        }
        $out = [];
        if (!$per) return $out;
        $res = mysqli_query($conn, "SELECT i.id, i.item_code, i.item_description, i.uom, " . ms_available_sql() . " AS available FROM office_supply_items i WHERE i.id IN (" . implode(',', array_keys($per)) . ") ORDER BY i.category, i.item_description");
        while ($res && ($i = mysqli_fetch_assoc($res))) {
            $row = $i + ['sections' => 0.0, 'ocampos' => 0.0, 'sw' => 0.0];
            foreach ($per[intval($i['id'])] as $key => $qty) {
                [$type, $name] = explode('|', $key, 2);
                $bucket = $type === 'SECTION' ? 'sections' : (inv_branch_company($name) === 'OCAMPOS' ? 'ocampos' : 'sw');
                $row[$bucket] += $qty;
            }
            $row['total'] = $row['sections'] + $row['ocampos'] + $row['sw'];
            $out[] = $row;
        }
        return $out;
    }
}

/* ---- Summary (S8): opening + in - out = closing per item for [$from, $to]. ---- */
if (!function_exists('inv_summary')) {
    function inv_summary($conn, $from, $to) {
        $f = mysqli_real_escape_string($conn, $from);
        $t = mysqli_real_escape_string($conn, $to);
        $sql = "SELECT i.id, i.item_code, i.item_description, i.uom, i.on_hand_qty, i.is_active,
                    COALESCE(SUM(m.after_on_hand - m.before_on_hand),0) AS net_since,
                    COALESCE(SUM(CASE WHEN DATE(m.created_at)<='{$t}' AND m.after_on_hand>m.before_on_hand THEN m.after_on_hand-m.before_on_hand ELSE 0 END),0) AS in_qty,
                    COALESCE(SUM(CASE WHEN DATE(m.created_at)<='{$t}' AND m.after_on_hand<m.before_on_hand THEN m.before_on_hand-m.after_on_hand ELSE 0 END),0) AS out_qty
                FROM office_supply_items i LEFT JOIN office_supply_movements m ON m.supply_item_id=i.id AND DATE(m.created_at)>='{$f}'
                WHERE i.merged_into_item_id IS NULL OR i.merged_into_item_id=0
                GROUP BY i.id ORDER BY i.category, i.item_description";
        $res = mysqli_query($conn, $sql);
        $rows = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $r['opening'] = (float)$r['on_hand_qty'] - (float)$r['net_since'];
            $r['closing'] = $r['opening'] + (float)$r['in_qty'] - (float)$r['out_qty'];
            if (!intval($r['is_active']) && (float)$r['in_qty'] == 0 && (float)$r['out_qty'] == 0) continue;
            $rows[] = $r;
        }
        return $rows;
    }
}
