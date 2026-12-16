<?php
/* MIS Calendar Phase 1 check (CLI, no DB, no writes). Run: php tasks/mis-admin-calendar/check.php */
if (PHP_SAPI !== 'cli') { exit("CLI only\n"); }
$root = dirname(__DIR__, 2);
require_once $root . '/helpers/field_calendar_profile.php';
$fail = 0;
function ck(string $name, bool $ok, string $why = ''): void { global $fail; if (!$ok) $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' :: ' . $why) . "\n"; }

/* A) profile map */
$keys = array_keys(fcal_profiles()['audit']['tables']);
$bad = [];
foreach ($keys as $k) if (fcal_t($k) !== 'audit_cal_' . $k) $bad[] = $k;
ck('A1 default profile = audit, fcal_t = audit_cal_*', fcal_profile()['key'] === 'audit' && !$bad, implode(',', $bad));
fcal_profile('mis');
$bad = [];
foreach ($keys as $k) { $t = fcal_t($k); if (strpos($t, 'mis_cal_') !== 0 || preg_match('/^(audit_|admin_)/', $t)) $bad[] = $t; }
ck('A2 mis tables all mis_cal_*, none audit_/admin_', !$bad, implode(',', $bad));
$threw = false; try { fcal_profile('x'); } catch (InvalidArgumentException $e) { $threw = true; }
ck('A3 unknown profile throws', $threw);

/* B) static scan: comments are stripped, then no literal audit table names may remain */
$files = array_merge(
    glob($root . '/helpers/audit_calendar*.php'), glob($root . '/helpers/audit_field_*.php'),
    [$root . '/helpers/audit_schedule_history.php', $root . '/helpers/audit_personnel.php', $root . '/audit_calendar.php', $root . '/audit_field_api.php', $root . '/audit_time_off.php'],
    [$root . '/assets/audit_calendar.js', $root . '/assets/audit_field_operations.js']);
$allow = ['audit_cal_onsite_visit']; // feature flag name, not a table
$hits = [];
foreach ($files as $f) {
    if (!is_file($f)) { $hits[] = basename($f) . ' missing'; continue; }
    $src = file_get_contents($f);
    if (substr($f, -4) === '.php') {
        $code = '';
        foreach (token_get_all($src) as $t) if (!is_array($t)) $code .= $t; elseif ($t[0] !== T_COMMENT && $t[0] !== T_DOC_COMMENT) $code .= $t[1];
    } else {
        $code = preg_replace('~/\*.*?\*/~s', '', $src);
        $code = preg_replace('~(^|[^:"\'])//[^\n]*~', '$1', $code);
    }
    foreach (explode("\n", $code) as $i => $line) {
        if (!preg_match_all('/audit_cal_\w*|audit_directory\w*|audit_personnel_links\w*/', $line, $m)) continue;
        foreach ($m[0] as $w) if (!in_array($w, $allow, true)) $hits[] = basename($f) . ':' . ($i + 1) . ' ' . $w;
    }
}
ck('B1 no literal audit table names outside comments/allowlist', !$hits, implode('; ', $hits));
$sql = array_values(array_filter(array_map('trim', file($root . '/migrations/V2_1052_mis_calendar.sql'))));
$want = [];
foreach (fcal_profiles()['audit']['tables'] as $k => $t) $want[] = "CREATE TABLE IF NOT EXISTS mis_cal_$k LIKE $t;";
// LIKE copies no rows: write_guard row id=1 (acn_ready needs it) and the shared master lists must be seeded.
$want[] = 'INSERT IGNORE INTO mis_cal_write_guard (id) VALUES (1);';
$want[] = 'INSERT IGNORE INTO mis_cal_master_items (list_key,code,label,department,company,location,active,sort,updated_by) SELECT list_key,code,label,department,company,location,active,sort,updated_by FROM audit_cal_master_items;';
ck('B2 SQL = 19 CREATE LIKE lines + 2 seed lines, exact', count($sql) === 21 && $sql === $want, count($sql) . ' lines; diff ' . implode(' | ', array_diff($want, $sql)));

/* C) wrappers */
$bad = [];
foreach (['mis_calendar.php', 'mis_field_api.php', 'mis_time_off.php'] as $w) {
    $s = file_get_contents($root . '/' . $w);
    $p = strpos($s, "fcal_profile('mis')");
    if ($p === false) { $bad[] = "$w no fcal_profile('mis')"; continue; }
    if (preg_match('/\$_(GET|POST|COOKIE|REQUEST)\b/', substr($s, 0, $p))) $bad[] = "$w reads request before profile";
}
$shared = $files; // shared = scanned PHP files + helpers
foreach (glob($root . '/helpers/*.php') as $h) if (basename($h) !== 'field_calendar_profile.php') $shared[] = $h;
foreach (array_unique($shared) as $f) {
    if (substr($f, -4) !== '.php' || !is_file($f)) continue;
    if (preg_match('/fcal_profile\(\s*[^\s)]/', file_get_contents($f))) $bad[] = basename($f) . ' calls fcal_profile(arg)';
}
ck('C1 wrappers guard + shared files never set profile', !$bad, implode('; ', $bad));
/* D) report assets: every audit_calendar module test must also cover mis_calendar (the MIS report was rejected at the data phase without it) */
$bad = [];
$js = file_get_contents($root . "/assets/dashboard_report_export.js");
foreach (explode("\n", $js) as $i => $l) if (strpos($l, "audit_calendar") !== false && strpos($l, "mis_calendar") === false) $bad[] = "js:" . ($i + 1);
$css = file_get_contents($root . "/assets/dashboard_report_export.css");
foreach (explode("\n", $css) as $i => $l) if (strpos($l, "audit_calendar") !== false && strpos($l, "mis_calendar") === false) $bad[] = "css:" . ($i + 1);
ck("D1 report js/css treat mis_calendar like audit_calendar", !$bad, implode(", ", $bad));
/* E) Admin Section profile (Phase 2) */
fcal_profile('admin_office');
$bad = [];
foreach ($keys as $k) { $t = fcal_t($k); if (strpos($t, 'admin_cal_') !== 0 || preg_match('/^(audit_|mis_)/', $t)) $bad[] = $t; }
ck('E1 admin tables all admin_cal_*, none audit_/mis_', !$bad && count($keys) === 19, implode(',', $bad));
ck('E2 admin module key + dorm flag; audit/mis have no dorm flag', fcal_profile()['module'] === 'ADMIN_CALENDAR' && !empty(fcal_profile()['dorm_targets']) && empty(fcal_profiles()['audit']['dorm_targets']) && empty(fcal_profiles()['mis']['dorm_targets']));
$sql = array_values(array_filter(array_map('trim', file($root . '/migrations/V2_1056_admin_calendar.sql'))));
$like = array_filter($sql, fn($l) => preg_match('/^CREATE TABLE IF NOT EXISTS admin_cal_\w+ LIKE audit_cal_\w+;$/', $l));
ck('E3 admin SQL = 19 LIKE lines + seeds + target ALTER, no information_schema', count($like) === 19 && count($sql) === 22 && strpos($sql[21], "ALTER TABLE admin_cal_inventories ADD COLUMN target_type ENUM('BRANCH','DORM')") === 0 && stripos(implode('', $sql), 'information_schema') === false);
$bad = [];
foreach (['admin_calendar.php', 'admin_field_api.php', 'admin_time_off.php'] as $w) if (!is_file($root . '/' . $w) || strpos(file_get_contents($root . '/' . $w), "fcal_profile('admin_office')") === false) $bad[] = $w;
ck('E4 admin wrappers exist and set the profile', !$bad, implode(',', $bad));
$acc = file_get_contents($root . '/helpers/access.php');
ck('E5 ADMIN_CALENDAR registered + gated', strpos($acc, '"ADMIN_CALENDAR" => [') !== false && preg_match('/"ADMIN_CALENDAR"\)\s*\{\s*return ordesk_is_admin_office_team\(\)/', $acc) === 1);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
