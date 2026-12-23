<?php
/* V2.1081 MIS Calendar output + H.O Task + locations (CLI, no DB, no writes). Run: php tasks/mis-calendar-output/check.php */
if (PHP_SAPI !== 'cli') { exit("CLI only\n"); }
date_default_timezone_set('Asia/Manila');
$root = dirname(__DIR__, 2);
require_once $root . '/helpers/field_output.php';
require_once $root . '/helpers/audit_calendar_requests.php';
require_once $root . '/helpers/audit_schedule_kpi.php';
$fail = 0;
function ck(string $name, bool $ok): void { global $fail; if (!$ok) $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; }

$done = ['status' => 'DONE', 'done_at' => '2026-12-23 08:00:00', 'reopened_at' => null];
ck('Done is editable on the same day', !fo_locked($done, '2026-12-23'));
ck('Done locks the next day', fo_locked($done, '2026-12-24'));
ck('Pending never locks', !fo_locked(['status' => 'PENDING', 'done_at' => null, 'reopened_at' => null], '2027-01-30'));
ck('TC reopen unlocks', !fo_locked(['reopened_at' => '2026-12-25 09:00:00'] + $done, '2026-12-26'));
ck('location name is tidied and upper-cased', fo_location_name("  main \t warehouse ") === 'MAIN WAREHOUSE');

$audit = false; try { acn_ho_text(['start_time' => '08:00', 'end_time' => '17:00']); } catch (RuntimeException $e) { $audit = true; }
ck('Audit H.O still requires sections and reason', $audit && !fo_on());
fcal_profile('mis');
ck('MIS H.O needs only the times', acn_ho_text(['start_time' => '08:00', 'end_time' => '17:00']) === ['text' => 'H.O / 08:00-17:00', 'section' => '']);
$bad = false; try { acn_ho_text(['start_time' => '17:00', 'end_time' => '08:00']); } catch (RuntimeException $e) { $bad = true; }
ck('MIS H.O still refuses end before start', $bad);
ck('KPI parser reads the MIS H.O text', ask_ho_parse('H.O / 08:00-17:00', [], []) === ['secs' => [], 'rv' => '', 'pl' => 'Head Office']);
ck('MIS output tables are mis_cal_*', fo_t('outputs') === 'mis_cal_outputs' && fo_t('output_photos') === 'mis_cal_output_photos');
$sql = file_get_contents($root . '/migrations/V2_1081_mis_output.sql');
ck('migration only creates the two tables', substr_count($sql, 'CREATE TABLE IF NOT EXISTS mis_cal_output') === 2 && !preg_match('/\b(ALTER|DROP|UPDATE|INSERT|SELECT|DELETE FROM)\b/', $sql));
exit($fail ? 1 : 0);
