<?php
/* V2.707: employment status ledger and the one Headcount / Movement read model.
 * KPI cards, chart, table, CSV and Download Report all read adir_history_model();
 * the browser only draws it. Undated changes are counted as "No date recorded"
 * and are never spread over months. Snapshot headcounts are never summed across periods. */

if (!function_exists('adir_ledger_sql')) {
    function adir_ledger_sql(): string
    {
        return "CREATE TABLE IF NOT EXISTS ".adir_t('ledger')." (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            directory_id INT NOT NULL,
            employee_code VARCHAR(40) NOT NULL,
            status VARCHAR(10) NOT NULL,
            entry_kind VARCHAR(10) NOT NULL DEFAULT 'CHANGE',
            effective_date DATE NULL,
            source VARCHAR(12) NOT NULL DEFAULT 'EDIT',
            note VARCHAR(255) NOT NULL DEFAULT '',
            recorded_by INT NULL,
            recorded_by_name VARCHAR(160) NOT NULL DEFAULT '',
            recorded_via VARCHAR(190) NOT NULL DEFAULT '',
            recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_adsl_employee (directory_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }
}

if (!function_exists('adir_ledger_ready')) {
    /* CREATE TABLE commits an open transaction, so it only runs outside one (page start).
     * Without CREATE rights the Directory keeps working and history uses the saved dates only. */
    function adir_ledger_ready($conn, bool $allowCreate = true): bool
    {
        static $ready = []; $t = adir_t('ledger');
        if (isset($ready[$t])) return $ready[$t];
        $found = @mysqli_query($conn, "SHOW TABLES LIKE '".adir_t('ledger')."'");
        if ($found && mysqli_num_rows($found) > 0) return $ready[$t] = true;
        if (!$allowCreate) return false;
        $inTx = @mysqli_query($conn, 'SELECT @@in_transaction t');
        if ($inTx && (int)(mysqli_fetch_assoc($inTx)['t'] ?? 0)) return false;
        if (!@mysqli_query($conn, adir_ledger_sql())) {
            error_log('ORDESK '.adir_profile()['label'].' Directory'.': status ledger unavailable (' . mysqli_error($conn) . '). Import migrations/V2_707_audit_directory_status_ledger.sql.');
            return $ready[$t] = false;
        }
        return $ready[$t] = true;
    }
}

if (!function_exists('adir_exit_statuses')) {
    function adir_exit_statuses(): array { return ['RESIGN', 'AWOL', 'TERMINATED', 'TRANSFER']; }
}

if (!function_exists('adir_status_date')) {
    /* The dated start of a status: Date Hired for Active, the matching end-date column for an exit. */
    function adir_status_date(array $row, string $status): ?string
    {
        $field = $status === 'ACTIVE' ? 'date_hired' : adir_end_field($status);
        $value = $field ? ($row[$field] ?? null) : null;
        return adir_calendar_date($value) && $value <= adir_today() ? $value : null;
    }
}

if (!function_exists('adir_ledger_record')) {
    /* One row per status change (CHANGE) or per date set/corrected for the same status (DATE).
     * The first change of an employee also stores the state before it (BASELINE). */
    function adir_ledger_record($conn, ?array $before, array $after, string $source, string $note = ''): void
    {
        if (!adir_ledger_ready($conn, false)) return;
        $id = (int)$after['id'];
        $status = (string)$after['status'];
        $rows = [];
        if ($before === null) {
            $rows[] = ['CHANGE', $status, adir_status_date($after, $status), $source, $note];
        } else {
            $changed = (string)$before['status'] !== $status;
            $field = adir_end_field($status);
            $dateChanged = !$changed && $field && (string)($before[$field] ?? '') !== (string)($after[$field] ?? '');
            if (!$changed && !$dateChanged) return;
            if (!aper_query($conn, 'SELECT id FROM '.adir_t('ledger').' WHERE directory_id=? LIMIT 1', [$id])) {
                $rows[] = ['CHANGE', (string)$before['status'], adir_status_date($before, (string)$before['status']), 'BASELINE', 'State before the first recorded change'];
            }
            // A return to Active has no date column; its date stays unknown until backfilled.
            $rows[] = [$changed ? 'CHANGE' : 'DATE', $status, $status === 'ACTIVE' ? null : adir_status_date($after, $status), $source, $note];
        }
        $actor = adir_actor();
        foreach ($rows as [$kind, $rowStatus, $date, $rowSource, $rowNote]) {
            aper_query($conn, 'INSERT INTO '.adir_t('ledger').' (directory_id,employee_code,status,entry_kind,effective_date,source,note,recorded_by,recorded_by_name,recorded_via) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$id, (string)$after['employee_code'], $rowStatus, $kind, $date, substr($rowSource, 0, 12), mb_substr($rowNote, 0, 255), $actor['id'] ?: null, $actor['name'], $actor['via']]);
        }
    }
}

if (!function_exists('adir_ledger_rows')) {
    function adir_ledger_rows($conn, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids || !adir_ledger_ready($conn, false)) return [];
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            foreach (aper_query($conn, "SELECT directory_id,status,entry_kind,effective_date FROM ".adir_t('ledger')." WHERE directory_id IN ($marks) ORDER BY id", $chunk) as $row) $out[(int)$row['directory_id']][] = $row;
        }
        return $out;
    }
}

if (!function_exists('adir_status_episodes')) {
    /* Ordered status episodes [status, start date|null]. The saved Directory dates stay the
     * source of truth for the hire date and the current exit date; the ledger adds earlier episodes. */
    function adir_status_episodes(array $person, array $ledger): array
    {
        $eps = [];
        $valid = fn($v) => adir_calendar_date($v) && $v <= adir_today() ? $v : null;
        foreach ($ledger as $row) {
            $date = $valid($row['effective_date'] ?? null);
            $last = count($eps) - 1;
            if ($last >= 0 && $eps[$last]['status'] === $row['status']) {
                if ($row['entry_kind'] === 'DATE' || $eps[$last]['date'] === null) $eps[$last]['date'] = $date;
                continue;
            }
            if ($row['entry_kind'] === 'DATE') continue;
            $eps[] = ['status' => (string)$row['status'], 'date' => $date];
        }
        $current = (string)$person['status'];
        $last = count($eps) - 1;
        if ($last < 0 || $eps[$last]['status'] !== $current) $eps[] = ['status' => $current, 'date' => $current === 'ACTIVE' ? null : adir_status_date($person, $current)];
        elseif ($current !== 'ACTIVE') $eps[$last]['date'] = adir_status_date($person, $current);
        $hire = adir_status_date($person, 'ACTIVE');
        if ($eps[0]['status'] === 'ACTIVE') $eps[0]['date'] = $hire; else array_unshift($eps, ['status' => 'ACTIVE', 'date' => $hire]);
        return $eps;
    }
}

if (!function_exists('adir_status_at')) {
    /* Status at the end of a past period: a status, null (not yet hired) or '?' (no date recorded). */
    function adir_status_at(array $eps, string $end): ?string
    {
        if ($eps[0]['date'] === null) return '?';
        $status = null;
        foreach ($eps as $ep) {
            if ($ep['date'] === null) { if ($status !== null) $status = '?'; continue; }
            if ($ep['date'] > $end) break;
            $status = $ep['status'];
        }
        return $status;
    }
}

if (!function_exists('adir_history_labels')) {
    function adir_history_labels(): array
    {
        return ['HIRED' => 'Hired', 'ACTIVE' => 'Active', 'RESIGN' => 'Resigned', 'AWOL' => 'AWOL', 'TERMINATED' => 'Terminated', 'TRANSFER' => 'Transferred'];
    }
}

if (!function_exists('adir_history_slice')) {
    /* Periods, undated, missing, kpi and total for one list of people. $yearList (from ALL) keeps every
     * slice on the same year range; null = derive it from these people. */
    function adir_history_slice(array $people, array $ledger, string $today, ?array $yearList = null): array
    {
        $movement = ['HIRED', 'RESIGN', 'AWOL', 'TERMINATED', 'TRANSFER'];
        $headcount = ['ACTIVE', 'RESIGN', 'AWOL', 'TERMINATED', 'TRANSFER'];
        $kpi = array_fill_keys($headcount, 0);
        $persons = []; $events = []; $undated = array_fill_keys($movement, 0); $years = [];
        $missingHire = 0; $missingExit = 0; $missingReturn = 0;
        foreach ($people as $p) {
            if (isset($kpi[$p['status']])) $kpi[$p['status']]++;
            $eps = adir_status_episodes($p, $ledger[(int)$p['id']] ?? []);
            foreach ($eps as $i => $ep) {
                $type = $ep['status'] === 'ACTIVE' ? 'HIRED' : $ep['status'];
                if (!isset($undated[$type])) continue;
                if ($ep['date'] === null) {
                    $undated[$type]++;
                    if ($i === 0) $missingHire++; elseif ($ep['status'] === 'ACTIVE') $missingReturn++; else $missingExit++;
                    continue;
                }
                $events[] = [$type, $ep['date']];
                $years[(int)substr($ep['date'], 0, 4)] = true;
            }
            $persons[] = ['status' => (string)$p['status'], 'eps' => $eps];
        }
        $currentYear = (int)substr($today, 0, 4);
        $years[$currentYear] = true;
        $first = min(array_keys($years));
        $yearList = $yearList ?? range($first, $currentYear);
        $period = function (string $start, string $end, string $id, string $label, string $full) use ($today, $persons, $events, $movement, $headcount, $kpi) {
            $row = ['id' => $id, 'label' => $label, 'full' => $full, 'start' => $start, 'end' => $end,
                'state' => $start > $today ? 'future' : ($end >= $today ? 'current' : 'past'), 'movement' => null, 'headcount' => null, 'nodate' => 0];
            if ($row['state'] === 'future') return $row;
            $row['movement'] = array_fill_keys($movement, 0);
            foreach ($events as [$type, $date]) if ($date >= $start && $date <= $end) $row['movement'][$type]++;
            /* V2.709: Active = headcount at period end (today for the current period); the exit statuses
             * are only those who left inside this period (same dated events as Movement), never accumulated. */
            $row['headcount'] = array_fill_keys($headcount, 0);
            foreach ($headcount as $key) if ($key !== 'ACTIVE') $row['headcount'][$key] = $row['movement'][$key];
            if ($row['state'] === 'current') { $row['headcount']['ACTIVE'] = $kpi['ACTIVE']; return $row; }
            foreach ($persons as $person) {
                $status = adir_status_at($person['eps'], $end);
                if ($status === '?') {
                    // Already counted as leaving in this period: do not also list them as No date.
                    $left = false;
                    foreach ($person['eps'] as $ep) if ($ep['status'] !== 'ACTIVE' && $ep['date'] !== null && $ep['date'] >= $start && $ep['date'] <= $end) $left = true;
                    if (!$left) $row['nodate']++;
                } elseif ($status === 'ACTIVE') $row['headcount']['ACTIVE']++;
            }
            return $row;
        };
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $monthly = []; $quarterly = []; $yearly = [];
        foreach ($yearList as $y) {
            for ($m = 1; $m <= 12; $m++) {
                $start = sprintf('%04d-%02d-01', $y, $m);
                $monthly[$y][] = $period($start, date('Y-m-t', strtotime($start)), (string)$m, $months[$m - 1], date('F', strtotime($start)) . ' ' . $y);
            }
            for ($q = 1; $q <= 4; $q++) {
                $start = sprintf('%04d-%02d-01', $y, $q * 3 - 2);
                $quarterly[$y][] = $period($start, date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $q * 3))), (string)$q, 'Q' . $q, 'Q' . $q . ' ' . $y);
            }
            $yearly[] = $period($y . '-01-01', $y . '-12-31', (string)$y, (string)$y, (string)$y);
        }
        return ['year' => $currentYear, 'years' => $yearList, 'series' => ['movement' => $movement, 'headcount' => $headcount],
            'kpi' => ['ALL' => count($people)] + $kpi, 'total' => count($people),
            'periods' => ['monthly' => $monthly, 'quarterly' => $quarterly, 'yearly' => $yearly],
            'undated' => $undated, 'missing' => ['hire' => $missingHire, 'exit' => $missingExit, 'return' => $missingReturn]];
    }
}

if (!function_exists('adir_position_groups')) {
    /* V2.712: Position mixes, e.g. 'Audit Clerk (All)' = every Position named '...Audit Clerk...' (Internal + External).
     * Members come from aper_positions(); $present (Position names that really have people) keeps only
     * members that exist, and a group needs >= 2 of them. */
    function adir_position_groups(?array $present = null): array
    {
        $members = [];
        foreach (function_exists('aper_positions') ? array_values(aper_positions()) : [] as $n) {
            if (stripos((string)$n, 'Audit Clerk') !== false && ($present === null || in_array($n, $present, true))) $members[] = $n;
        }
        return count($members) >= 2 ? ['Audit Clerk (All)' => $members] : [];
    }
}

if (!function_exists('adir_history_model')) {
    function adir_history_model($conn, array $records, ?string $today = null): array
    {
        $today = $today ?? adir_today();
        $people = adir_unique_people($records);
        $ledger = adir_ledger_rows($conn, array_column($people, 'id'));
        $all = adir_history_slice($people, $ledger, $today);
        /* V2.710: Position dimension. Same year range for every slice so the periods line up with ALL. */
        $key = fn($p) => trim((string)($p['position'] ?? '')) ?: 'Not Assigned';
        $groups = [];
        foreach ($people as $p) $groups[$key($p)][] = $p;
        $order = function_exists('aper_positions') ? array_values(aper_positions()) : [];
        $names = array_keys($groups);
        $known = array_values(array_filter($order, fn($n) => isset($groups[$n])));
        $other = array_values(array_filter($names, fn($n) => !in_array($n, $order, true) && $n !== 'Not Assigned'));
        sort($other, SORT_NATURAL | SORT_FLAG_CASE);
        $names = array_merge($known, $other, isset($groups['Not Assigned']) ? ['Not Assigned'] : []);
        $positions = []; $byPosition = [];
        foreach ($names as $n) {
            $s = adir_history_slice($groups[$n], $ledger, $today, $all['years']);
            $positions[] = ['name' => $n, 'active' => $s['kpi']['ACTIVE'], 'total' => $s['total']];
            $byPosition[$n] = array_intersect_key($s, array_flip(['periods', 'undated', 'missing', 'kpi', 'total']));
        }
        /* V2.712: group slices (mix) are built from the UNION of the members' people, never a sum of slices.
         * They are not part of the single-position list that adds up to ALL. */
        foreach (adir_position_groups(array_keys($groups)) as $gName => $gMembers) {
            $union = [];
            foreach ($gMembers as $m) foreach ($groups[$m] ?? [] as $p) $union[] = $p;
            $s = adir_history_slice($union, $ledger, $today, $all['years']);
            $at = 0;
            foreach ($positions as $i => $row) if (in_array($row['name'], $gMembers, true)) $at = $i + 1;
            array_splice($positions, $at, 0, [['name' => $gName, 'active' => $s['kpi']['ACTIVE'], 'total' => $s['total'], 'group' => true, 'members' => $gMembers]]);
            $byPosition[$gName] = array_intersect_key($s, array_flip(['periods', 'undated', 'missing', 'kpi', 'total']));
        }
        return ['today' => $today, 'year' => $all['year'], 'years' => $all['years'], 'labels' => adir_history_labels(),
            'series' => $all['series'], 'kpi' => $all['kpi'], 'total' => $all['total'], 'periods' => $all['periods'],
            'undated' => $all['undated'], 'missing' => $all['missing'], 'ledger' => adir_ledger_ready($conn, false),
            'positions' => $positions, 'byPosition' => $byPosition];
    }
}

if (!function_exists('adir_backfill_rows')) {
    /* Employees whose history cannot be placed: no Date Hired, an exit status without its date,
     * or a return to Active without a date. */
    function adir_backfill_rows($conn): array
    {
        $people = aper_query($conn, 'SELECT * FROM '.adir_t('directory').' ORDER BY ' . adir_order_sql('code_asc'));
        $ledger = adir_ledger_rows($conn, array_column($people, 'id'));
        $out = [];
        foreach ($people as $p) {
            $eps = adir_status_episodes($p, $ledger[(int)$p['id']] ?? []);
            $needHire = $eps[0]['date'] === null;
            $needEnd = $p['status'] !== 'ACTIVE' && adir_status_date($p, (string)$p['status']) === null;
            $needReturn = $p['status'] === 'ACTIVE' && count($eps) > 1 && end($eps)['date'] === null;
            if ($needHire || $needEnd || $needReturn) $out[] = ['row' => $p, 'hire' => $needHire, 'end' => $needEnd, 'return' => $needReturn];
        }
        return $out;
    }
}

if (!function_exists('adir_save_backfill')) {
    /* Fills only dates that are still empty; saved dates are never overwritten here. */
    function adir_save_backfill($conn, array $dates, array $notes): array
    {
        $saved = 0; $errors = [];
        $pending = [];
        foreach (adir_backfill_rows($conn) as $item) $pending[(int)$item['row']['id']] = $item;
        foreach ($dates as $id => $fields) {
            $id = (int)$id;
            if (!isset($pending[$id]) || !is_array($fields)) continue;
            $item = $pending[$id]; $row = $item['row'];
            $note = mb_substr(trim((string)($notes[$id] ?? '')), 0, 255);
            $set = [];
            $hire = trim((string)($fields['date_hired'] ?? ''));
            $end = trim((string)($fields['end'] ?? ''));
            $return = trim((string)($fields['return'] ?? ''));
            if ($item['hire'] && $hire !== '') $set['date_hired'] = $hire;
            if ($item['end'] && $end !== '') $set[adir_end_field((string)$row['status'])] = $end;
            if (!$set && !($item['return'] && $return !== '')) continue;
            try {
                foreach ($set as $value) if (!adir_calendar_date($value)) throw new RuntimeException('Use a valid date.');
                if ($item['return'] && $return !== '') {
                    $returnDate = adir_calendar_date($return);
                    if (!$returnDate || $return > adir_today()) throw new RuntimeException('Return date must be a valid date that is not in the future.');
                }
                aper_tx($conn, function () use ($conn, $id, $set, $row, $item, $return, $note) {
                    if ($set) adir_update($conn, $id, $set, adir_actor(), 'BACKFILL', $note);
                    if ($item['return'] && $return !== '' && adir_ledger_ready($conn, false)) {
                        $actor = adir_actor();
                        aper_query($conn, "INSERT INTO ".adir_t('ledger')." (directory_id,employee_code,status,entry_kind,effective_date,source,note,recorded_by,recorded_by_name,recorded_via) VALUES (?,?,'ACTIVE','DATE',?,'BACKFILL',?,?,?,?)",
                            [$id, (string)$row['employee_code'], $return, $note, $actor['id'] ?: null, $actor['name'], $actor['via']]);
                    }
                });
                $fieldsText = implode(', ', array_map(fn($f) => adir_fields()[$f] ?? $f, array_keys($set))) . ($item['return'] && $return !== '' ? ($set ? ', ' : '') . 'Return to Active date' : '');
                adir_log($conn, 'BACKFILL_DATES', (string)$row['employee_code'], 'Filled ' . $fieldsText . ($note !== '' ? '; note: ' . $note : '') . '.');
                $saved++;
            } catch (Throwable $e) {
                $errors[] = $row['employee_code'] . ': ' . $e->getMessage();
            }
        }
        return [$saved, $errors];
    }
}
