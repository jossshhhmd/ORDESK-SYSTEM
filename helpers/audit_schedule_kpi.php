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
    $out = ['secs' => [], 'rv' => ''];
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
    return $out;
}

/* Rows for the given years. Coordinators only (same rule as the daily Calendar rows). */
function ask_kpi_data($conn, array $years) {
    acd_require_manage();
    $out = ['days' => [], 'chg' => [], 'reasons' => [], 'notice' => ''];
    $years = array_values(array_filter(array_map('intval', $years), function ($y) { return $y >= 2000 && $y <= 2100; }));
    if (!$years) return $out;
    $from = sprintf('%04d-01-01', min($years)); $to = sprintf('%04d-01-01', max($years) + 1);
    $sections = [];
    foreach (aci_section_rows(false) ?? [] as $s) $sections[$s['department'] . "\n" . $s['label']] = (string) $s['company'];
    $reasons = aci_reasons();
    if (acd_ready($conn) && acx_ready($conn)) {
        foreach (acx_rows($conn, $from, $to) as $r) {
            $kind = ask_kind($r['text']);
            $row = ['dt' => $r['date'], 'y' => (int) substr($r['date'], 0, 4), 'm' => (int) substr($r['date'], 5, 2) - 1, 'e' => $r['employee_id'] === null ? null : (string) $r['employee_id'], 'n' => (string) ($r['employee_name'] ?: $r['source_staff_name']), 'k' => $kind];
            if ($kind === 'HO') $row += ask_ho_parse($r['text'], $sections, $reasons) + ['t' => (string) $r['text']];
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
