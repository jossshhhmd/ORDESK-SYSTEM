<?php
/* V2.862 Schedule KPI dashboard: daily activities and schedule changes as small rows for the Dashboard JS.
 * Reads only through acx_rows() (daily, corrections applied) and ash_history() (changes), so the numbers match the Calendar and the History view. */
require_once __DIR__ . '/audit_schedule_history.php';

/* One daily activity text -> kind. Native leave/RD rows carry acn_type_label() text; imported Excel rows are free text. */
function ask_kind($text) {
    $t = (string) $text;
    if (preg_match('/\bleave\b/i', $t)) return preg_match('/without\s+pay/i', $t) ? 'LWOP' : (preg_match('/with\s+pay/i', $t) ? 'LWP' : 'LV');
    if (preg_match('/\b(?:rd|rest\s*day)\b/i', $t)) return 'RD';
    if (preg_match('/\b(?:absent|awol)\b/i', $t)) return 'ABS';
    if (preg_match('/^\s*H\.?\s?O\b|^\s*head\s+office\b/i', $t)) return 'HO';
    return 'ACT';
}

/* "H.O - Dept · A, B + Dept2 · C / Reason: remarks / 08:00-17:00" (acn_create_ho) -> sections + reason code. Imported "H.O" rows have neither. */
function ask_ho_parse($text, array $sections, array $reasons) {
    $out = ['secs' => [], 'rv' => '', 'pl' => ask_ho_place($text)];
    if (preg_match('/^H\.O \/ \d\d:\d\d-\d\d:\d\d$/', (string) $text)) return ['secs' => [], 'rv' => '', 'pl' => 'Head Office']; // MIS H.O has no sections
    if (!preg_match('/^\s*H\.O - (.+)$/u', (string) $text, $m)) return $out;
    $parts = explode(' / ', $m[1]);
    $reasonText = trim(explode(':', $parts[1] ?? '', 2)[0]);
    $code = array_search($reasonText, $reasons, true);
    $out['rv'] = $code === false ? '' : $code;
    foreach (explode(' + ', $parts[0]) as $place) {
        $bits = explode(' · ', $place, 2);
        if (count($bits) < 2) continue;
        $dept = trim($bits[0]);
        foreach (explode(', ', $bits[1]) as $label) {
            $label = trim($label);
            if ($label !== '') $out['secs'][] = [$dept, $label, $sections[$dept . "\n" . $label] ?? ''];
        }
    }
    if ($out['secs']) $out['pl'] = '';
    return $out;
}

/* V2.895 imported H.O text ("H.O 8-5", "H.O /Ermi Report 8-5", "H.O /Prod 8-5") -> [dept, section, company].
   John 19 Nov: hours only, branch codes, items and anything unknown = Finance · Audit; Prod = Prod SW & Ocampos. */
function ask_ho_guess($text, array $sections) {
    $t = preg_replace('/^\s*(?:head\s+office|H\.?\s?O)\b\s*(?:-|:)?\s*/iu', '', (string) $text);
    $t = explode(' / ', $t)[0];
    $t = preg_replace('/\b\d{1,2}(?::\d{2})?\s*(?:am|pm)?\s*(?:-|–|to)\s*\d{1,2}(?::\d{2})?\s*(?:am|pm)?\b|\b\d{1,2}(?::\d{2})?\s*(?:am|pm)\b/iu', ' ', $t);
    $t = trim(preg_replace('/\s+/u', ' ', $t), " /-–:,.\t");
    $lab = $dep = [];
    foreach ($sections as $k => $c) { [$d, $l] = array_pad(explode("\n", $k, 2), 2, ''); $lab[mb_strtolower($l)] = [$d, $l, $c]; $dep[mb_strtolower($d)] = $d; }
    $low = mb_strtolower($t);
    if ($t !== '' && isset($lab[$low])) return $lab[$low];
    if (preg_match('/\bprod(?:uction)?\b/iu', $t)) return [$lab['prod sw'][0] ?? 'Stock Management', 'Prod SW & Ocampos', ''];
    if ($t !== '' && isset($dep[$low])) return [$dep[$low], 'Section not recorded', ''];
    $audit = $lab['audit'] ?? ['Finance', 'Audit', ''];
    return $audit; // V2.897 John: branch reports, items and unknown text stay in Audit, never their own section
}

/* Place of an H.O row without sections: "H.O - Finance / memo" -> "Finance". Empty place -> placeholder. */
function ask_ho_place($text) {
    $t = preg_replace('/^\s*(?:head\s+office|H\.?\s?O)\b\s*(?:-|:)?\s*/iu', '', (string) $text);
    $t = trim(preg_replace('/\s+/u', ' ', explode(' / ', $t)[0]));
    return $t === '' ? 'H.O (place not recorded)' : mb_convert_case($t, MB_CASE_TITLE, 'UTF-8');
}

/* Branch codes -> one regex + code map. shortcut: one alternation regex, chunk it if the roster grows past ~2000 codes. */
function ask_branch_matcher(array $branches) {
    $map = [];
    foreach ($branches as $b) {
        $k = strtoupper(trim((string) ($b['b'] ?? '')));
        if ($k !== '' && !isset($map[$k])) $map[$k] = ['b' => $k, 'a' => (string) ($b['a'] ?? ''), 'c' => (string) ($b['c'] ?? ''), 'g' => $b['g'] ?? ''];
    }
    $codes = array_keys($map);
    usort($codes, function ($x, $y) { return strlen($y) <=> strlen($x); });
    $re = $codes ? '/(?<![A-Z0-9])(' . implode('|', array_map(function ($c) { return preg_quote($c, '/'); }, $codes)) . ')(?![A-Z0-9])/i' : '';
    return ['re' => $re, 'map' => $map];
}

/* Leftmost branch code in the text -> its row, or null. */
function ask_match_branch($text, array $m) {
    if ($m['re'] === '' || !preg_match($m['re'], (string) $text, $x)) return null;
    return $m['map'][strtoupper($x[1])] ?? null;
}

/* Rows for the given years. Coordinators only (same rule as the daily Calendar rows). */
function ask_kpi_data($conn, array $years, array $branches = []) {
    acd_require_manage();
    $out = ['days' => [], 'chg' => [], 'reasons' => [], 'notice' => ''];
    $years = array_values(array_filter(array_map('intval', $years), function ($y) { return $y >= 2000 && $y <= 2100; }));
    if (!$years) return $out;
    $from = sprintf('%04d-01-01', min($years)); $to = sprintf('%04d-01-01', max($years) + 1);
    $sections = [];
    foreach (aci_section_rows(false) ?? [] as $s) $sections[$s['department'] . "\n" . $s['label']] = (string) $s['company'];
    $reasons = aci_reasons();
    $matcher = ask_branch_matcher($branches);
    if (acd_ready($conn) && acx_ready($conn)) {
        foreach (acx_rows($conn, $from, $to) as $r) {
            $kind = ask_kind($r['text']);
            $row = ['dt' => $r['date'], 'y' => (int) substr($r['date'], 0, 4), 'm' => (int) substr($r['date'], 5, 2) - 1, 'e' => $r['employee_id'] === null ? null : (string) $r['employee_id'], 'n' => (string) ($r['employee_name'] ?: $r['source_staff_name']), 'k' => $kind];
            if ($kind === 'HO') {
                $row += ask_ho_parse($r['text'], $sections, $reasons) + ['t' => (string) $r['text']];
                if (!$row['secs']) $row['secs'] = [ask_ho_guess($r['text'], $sections)];
            }
            elseif ($kind === 'ACT' && ($br = ask_match_branch($r['text'], $matcher))) $row = ['k' => 'ONS'] + $br + $row;
            $out['days'][] = $row;
        }
    } else $out['notice'] = 'Daily activities are not set up, so H.O and Personnel show inventories only.';
    if (ash_ready($conn)) {
        foreach (ash_items($conn, 'CHANGE_REASON', false) as $i) $out['reasons'][$i['code']] = $i['label'];
        foreach (ash_history($conn, null, null, $from, date('Y-m-d', strtotime($to . ' -1 day'))) as $h) {
            if (!in_array($h['event'], ['EDIT', 'CANCEL'], true) || $h['reason_code'] === '') continue;
            $dt = $h['date_old'] ?: $h['date_new'];
            $place = (string) ($h['place_old'] ?: $h['place_new']);
            $out['chg'][] = ['dt' => $dt, 'y' => (int) substr($dt, 0, 4), 'm' => (int) substr($dt, 5, 2) - 1, 'ev' => $h['event'],
                'src' => $h['source_kind'] === 'INVENTORY' ? 'ons' : (preg_match('/^\s*H\.?\s?O\b/i', $place) ? 'ho' : 'day'),
                'rc' => $h['reason_code'], 'rl' => $h['reason_label'], 'rm' => (string) $h['reason_remarks'],
                'd0' => $h['date_old'], 'd1' => $h['date_new'], 'n0' => (string) $h['employee_old'], 'n1' => (string) $h['employee_new'],
                'p0' => (string) $h['place_old'], 'p1' => (string) $h['place_new'], 'by' => (string) ($h['effective_name'] ?: $h['actor_name']), 'at' => (string) $h['created_at']];
        }
    } else $out['notice'] = trim($out['notice'] . ' Schedule history is not set up yet (apply the V2.856 SQL), so Cancelled / Changed and Absent stay empty.');
    return $out;
}
/** Daily-activity totals from acx_rows() rows: n = activities, m = distinct staff. */
function ask_daily_totals(array $rows): array {
    $staff = [];
    foreach ($rows as $r) {
        $id = $r['employee_id'] ?? null;
        $staff[($id !== null && $id !== '') ? (string) $id : 'n:' . strtoupper(trim((string) ($r['source_staff_name'] ?? '')))] = 1;
    }
    return ['n' => count($rows), 'm' => count($staff)];
}
/** Audit Overview attendance from acx_rows() rows. One bucket per staff+day (present > leave > absent), Mon-Sat only, RD skipped. */
function ask_attendance(array $acxRows, string $from, string $to): array {
    $days = 0;
    for ($d = new DateTimeImmutable($from), $end = new DateTimeImmutable($to); $d <= $end; $d = $d->modify('+1 day')) if ($d->format('N') !== '7') $days++;
    $rank = ['present' => 3, 'leave' => 2, 'absent' => 1];
    $map = ['ACT' => 'present', 'HO' => 'present', 'LV' => 'leave', 'LWP' => 'leave', 'LWOP' => 'leave', 'ABS' => 'absent'];
    $best = []; $unlinked = 0;
    foreach ($acxRows as $r) {
        $date = (string) ($r['date'] ?? '');
        if ($date < $from || $date > $to || date('N', strtotime($date)) === '7') continue;
        $id = $r['employee_id'] ?? null;
        if ($id === null || $id === '') { $unlinked++; continue; }
        $b = $map[ask_kind($r['text'] ?? '')] ?? null;
        if ($b === null) continue;
        $k = (string) $id . '|' . $date;
        if (!isset($best[$k]) || $rank[$b] > $rank[$best[$k]]) $best[$k] = $b;
    }
    $by = [];
    foreach ($best as $k => $b) {
        $id = substr($k, 0, strpos($k, '|'));
        $by[$id] = ($by[$id] ?? ['present' => 0, 'leave' => 0, 'absent' => 0]);
        $by[$id][$b]++;
    }
    return ['days' => $days, 'by' => $by, 'unlinked' => $unlinked];
}
