<?php
/* Monthly Supplies check (CLI). Own fixture DB, dropped at the end (also on failure).
   A issue-kit, B requester-own-only, C flag-extra-alerts. Run: php tasks/monthly_supplies/check.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
require_once "$root/helpers/access.php";
require_once "$root/helpers/monthly_supplies.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) $pass++; else { $fail++; echo "FAIL: $name\n"; } }
function throws($fn, $code = null) { try { $fn(); } catch (RuntimeException $e) { return $code === null || $e->getCode() === $code; } return false; }
function one($c, $sql) { $r = $c->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
$fixture = 'ordesk_chk_ms_' . bin2hex(random_bytes(4));
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");
try {
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = new mysqli('127.0.0.1', 'root', '', $fixture);
    $c->set_charset('utf8mb4');
    $c->query("CREATE TABLE users (id INT PRIMARY KEY, full_name VARCHAR(120), department VARCHAR(60), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $c->query("CREATE TABLE adl_branch_assignments (branch_code VARCHAR(20) PRIMARY KEY, adl_user_id INT NOT NULL, updated_by INT NULL)");
    $c->query("INSERT INTO users (id, full_name, department) VALUES (50,'Cherry ADL','ADL'),(51,'Other ADL','ADL')");
    supply_ensure_schema($c);
    ok(supply_table_exists($c, 'supply_allotments') && supply_table_exists($c, 'supply_monthly_issues') && supply_table_exists($c, 'supply_runout_flags'), 'T1 three tables exist');
    supply_ensure_schema($c); ok(true, 'T1 second run no error');
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('T-1','TEST','TEST ITEM ONE','PC',0,10),('T-2','TEST','TEST ITEM TWO','PC',0,10),('T-3','TEST','TEST ITEM THREE','PC',5,1)");
    $i1 = (int)one($c, "SELECT id FROM office_supply_items WHERE item_code='T-1'"); $i2 = $i1 + 1; $i3 = $i1 + 2;
    $_SESSION = ['user_id' => 7, 'email' => 'ms@test.local', 'role' => 'STAFF', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    ok(ms_can_edit(), 'Admin Office can edit');
    ms_save_allotment($c, 'SECTION', 'HR', $i1, 2); ms_save_allotment($c, 'SECTION', 'HR', $i2, 3); ms_save_allotment($c, 'SECTION', 'HR', $i3, 5);
    ok((int)one($c, "SELECT COUNT(*) FROM supply_allotments") === 3, 'allotments saved');
    $period = '2026-12';
    $lines = [$i1 => ['issue' => true, 'qty' => 1], $i2 => ['issue' => true, 'qty' => 3], $i3 => ['issue' => false, 'reason' => 'no stock']];
    $before = (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues") . '|' . (int)one($c, "SELECT COUNT(*) FROM office_supply_movements");

    // A: rejections leave no partial writes
    ok(throws(function () use ($c, $period, $i1) { ms_issue($c, $period, 'SECTION', 'HR', [$i1 => ['issue' => false, 'reason' => 'x']], '', 'MONTHLY'); }), 'A nothing ticked rejected');
    $bad = $lines; $bad[$i3] = ['issue' => true, 'qty' => 5];
    ok(throws(function () use ($c, $period, $bad) { ms_issue($c, $period, 'SECTION', 'HR', $bad, 'Ann', 'MONTHLY'); }), 'A qty above available rejected');
    $bad = $lines; $bad[$i1] = ['issue' => true, 'qty' => 3];
    ok(throws(function () use ($c, $period, $bad) { ms_issue($c, $period, 'SECTION', 'HR', $bad, 'Ann', 'MONTHLY'); }), 'A qty above allotment rejected');
    $after = (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues") . '|' . (int)one($c, "SELECT COUNT(*) FROM office_supply_movements");
    ok($before === $after && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i1") === 10.0, 'A no partial writes');
    ok(ms_issue($c, $period, 'SECTION', 'HR', $lines, '', 'MONTHLY') === 2, 'A kit released (2 lines, no receiver typed by Admin)');
    ok(ms_unconfirmed($c, $period, 'SECTION', 'HR') === 2, 'R two lines wait for the requester to confirm');
    ok(throws(function () use ($c, $period) { ms_confirm_receipt($c, $period, 'SECTION', 'HR', '  '); }), 'R blank name rejected');
    ok(ms_confirm_receipt($c, $period, 'SECTION', 'HR', 'Ann Receiver') === 2 && ms_unconfirmed($c, $period, 'SECTION', 'HR') === 0, 'R requester confirms receipt (2 lines)');
    ok(throws(function () use ($c, $period) { ms_confirm_receipt($c, $period, 'SECTION', 'HR', 'Bob'); }), 'R second confirm has nothing to do');
    ok(throws(function () use ($c, $period) { ms_confirm_receipt($c, $period, 'SECTION', 'Audit', 'Bob'); }), 'R other requester cannot confirm HR kit');
    ok((float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i1") === 9.0 && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i2") === 7.0 && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i3") === 1.0, 'A on_hand lowered, skipped item untouched');
    ok((int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE movement_type='MONTHLY_ISSUE'") === 2, 'A 2 MONTHLY_ISSUE movements');
    ok((int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE status='SKIPPED' AND supply_item_id=$i3") === 1, 'A SKIPPED row');
    ok(throws(function () use ($c, $period, $lines) { ms_issue($c, $period, 'SECTION', 'HR', $lines, 'Ann', 'MONTHLY'); }), 'A second issue same month rejected');

    // B: requester sees own only
    $_SESSION = ['user_id' => 8, 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OFAR'];
    ok(ms_session_requester() === ['type' => 'BRANCH', 'name' => 'OFAR'] && !ms_can_edit(), 'B branch user maps to BRANCH/OFAR, cannot edit');
    $_SESSION = ['user_id' => 9, 'role' => 'STAFF', 'department' => 'HR', 'branch' => ''];
    ok(ms_session_requester() === ['type' => 'SECTION', 'name' => 'HR'] && !ms_can_edit(), 'B HR staff maps to SECTION/HR');
    $_SESSION['department'] = 'PRODUCTION'; ok(ms_session_requester()['name'] === 'Production', 'B acting-as swapped session maps Production');
    $_SESSION = ['role' => 'STOCK_CONTROL', 'department' => 'STOCK MANAGEMENT', 'branch' => ''];
    ok(ms_session_requester() === ['type' => 'SECTION', 'name' => 'Stock Control'], 'B Stock Control user maps to Stock Control');
    $_SESSION = ['role' => 'STOCK_CONTROL', 'department' => 'STOCK MANAGEMENT - SC2', 'branch' => ''];
    ok(ms_session_requester()['name'] === 'Stock Control', 'B SC2 department text still maps to Stock Control');
    $_SESSION = ['role' => 'STAFF', 'department' => 'STOCK MANAGEMENT', 'branch' => ''];
    ok(ms_session_requester()['name'] === 'Stock Management', 'B real Stock Management staff maps to Stock Management');
    $_SESSION = ['role' => 'STAFF', 'department' => 'LEGAL', 'branch' => ''];
    ok(ms_session_requester() === null, 'B unmapped user = null');
    $_SESSION = ['user_id' => 9, 'role' => 'STAFF', 'department' => 'HR', 'branch' => ''];
    $me = ms_session_requester();
    $kit = ms_kit($c, $period, $me['type'], $me['name']);
    ok(count($kit) === 3, 'B own kit has 3 lines');
    ms_flag($c, $period, $me['type'], $me['name'], $i2, 'ran out');
    ok(throws(function () use ($c, $period, $me, $i2) { ms_flag($c, $period, $me['type'], $me['name'], $i2, ''); }), 'B duplicate open flag rejected');
    ms_save_allotment($c, 'SECTION', 'Audit', $i1, 1);
    $_SESSION = ['user_id' => 10, 'role' => 'STAFF', 'department' => 'ACCOUNTING', 'branch' => ''];
    $acc = ms_session_requester();
    ok(throws(function () use ($c, $period, $acc, $i1) { ms_flag($c, $period, $acc['type'], $acc['name'], $i1, ''); }, 403), 'B flag on another requester item = 403');

    // C: flag -> extra, dismiss, alerts
    $_SESSION = ['user_id' => 7, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $flagId = (int)one($c, "SELECT id FROM supply_runout_flags WHERE status='OPEN' AND supply_item_id=$i2");
    ok(count(ms_open_flags($c)) === 1, 'C one open flag listed');

    ms_issue($c, $period, 'SECTION', 'HR', [$i2 => ['issue' => true, 'qty' => 1]], 'Ann', 'EXTRA', $flagId);
    ok(one($c, "SELECT status FROM supply_runout_flags WHERE id=$flagId") === 'RESOLVED' && (int)one($c, "SELECT resolved_issue_id FROM supply_runout_flags WHERE id=$flagId") > 0, 'C flag RESOLVED with resolved_issue_id');
    [$rel, $relN] = ms_releases($c, ['type' => 'SECTION', 'name' => 'HR', 'issued_only' => true], 1, 15);
    ok($relN === 2 && count($rel) === 2 && $rel[0]['kind'] === 'EXTRA' && count($rel[0]['items']) === 1 && count($rel[1]['items']) === 3, 'R releases grouped: 1 kit (3 items) + 1 extra (1 item), newest first');
    [$rel1, $relN1] = ms_releases($c, ['type' => 'SECTION', 'name' => 'HR', 'issued_only' => true], 2, 1);
    ok($relN1 === 2 && count($rel1) === 1, 'R paging in SQL (page 2 of 1/page)');
    [, $relU] = ms_releases($c, ['unconfirmed' => true], 1, 15);
    [, $relX] = ms_releases($c, ['kind' => 'EXTRA', 'name' => 'Nobody', 'type' => 'SECTION'], 1, 15);
    ok($relU >= 1 && $relX === 0, "R filters: unconfirmed finds rows, unknown requester finds none ({$relU}/{$relX})");
    ok((int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE kind='EXTRA'") === 1 && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i2") === 6.0, 'C EXTRA row + stock lowered');
    $_SESSION = ['user_id' => 9, 'role' => 'STAFF', 'department' => 'HR', 'branch' => ''];
    ms_flag($c, $period, 'SECTION', 'HR', $i1, '');
    $_SESSION = ['user_id' => 7, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $f2 = (int)one($c, "SELECT id FROM supply_runout_flags WHERE status='OPEN'");
    ms_dismiss_flag($c, $f2);
    ok(one($c, "SELECT status FROM supply_runout_flags WHERE id=$f2") === 'DISMISSED' && throws(function () use ($c, $f2) { ms_dismiss_flag($c, $f2); }), 'C flag dismissed once');
    $al = ms_stock_alerts($c);
    $lowIds = array_map(function ($r) { return (int)$r['id']; }, $al['low']); $shortIds = array_map(function ($r) { return (int)$r['id']; }, $al['short']);
    ok(in_array($i3, $lowIds, true) && in_array($i3, $shortIds, true), 'C low + shortage alert for item 3');
    ok(count(ms_history($c, 50)) === 4, 'C history lists 4 rows');
    $_SESSION = ['user_id' => 7, 'role' => 'STAFF', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    // D: month navigation, board rows, date issued, batch allotments
    ok(ms_period_pick('2099-01') === date('Y-m') && ms_period_pick('2025-12') === date('Y-m') && ms_period_pick('x') === date('Y-m') && ms_period_pick('2026-01') === '2026-01', 'D period validated (future/before 2026-01/garbage fall back)');
    ok(ms_period_step('2026-01', -1) === null && ms_period_step(date('Y-m'), 1) === null && ms_period_step(date('Y-m'), -1) === date('Y-m', strtotime('first day of last month')), 'D prev/next null out of range');
    $rows = ms_requesters($c, $period);
    $by = []; foreach ($rows as $r) $by[$r['requester_name']] = $r;
    ok(count($rows) === 13 && $by['Admin']['status'] === 'NOT_SET_UP' && $by['HR']['status'] === 'ISSUED' && $by['Stock Control']['status'] === 'NOT_SET_UP', 'D all 13 fixed sections listed with status');
    ms_save_allotment($c, 'SECTION', 'Audit', $i1, 1);
    ms_save_allotment($c, 'BRANCH', 'OFAR', $i1, 1);
    $rows = ms_requesters($c, $period); $by = []; foreach ($rows as $r) $by[$r['requester_type'] . $r['requester_name']] = $r;
    ok(count($rows) === 14 && $by['SECTIONAudit']['status'] === 'PENDING' && $by['BRANCHOFAR']['status'] === 'PENDING', 'D extra branch listed, set-up section is PENDING');
    ok(ms_status_counts($rows) === ['all' => 14, 'pending' => 2, 'issued' => 1, 'none' => 11], 'D chip counts');
    ok(ms_requesters($c, '2026-01')[0]['status'] !== 'ISSUED' && array_search('HR', array_column(ms_requesters($c, '2026-01'), 'requester_name')) !== false, 'D other month is not issued');
    $one = [$i1 => ['issue' => true, 'qty' => 1]];
    ok(throws(function () use ($c, $one) { ms_issue($c, '2026-12', 'SECTION', 'Audit', $one, 'Ann', 'MONTHLY', 0, date('Y-m-d', strtotime('+1 day'))); }), 'D future date issued rejected');
    ok(throws(function () use ($c, $one) { ms_issue($c, '2026-12', 'SECTION', 'Audit', $one, 'Ann', 'MONTHLY', 0, '2026-11-30'); }), 'D date before the period rejected');
    ok(throws(function () use ($c, $one) { ms_issue($c, '2026-12', 'SECTION', 'Audit', $one, 'Ann', 'MONTHLY', 0, '2026-02-30'); }), 'D invalid date rejected');
    ok(throws(function () use ($c, $one) { ms_issue($c, date('Y-m', strtotime('+1 month')), 'SECTION', 'Audit', $one, 'Ann'); }), 'D future month rejected');
    ms_issue($c, '2026-12', 'SECTION', 'Audit', $one, 'Ann', 'MONTHLY', 0, '2026-12-03');
    ok(strpos((string)one($c, "SELECT issued_at FROM supply_monthly_issues WHERE requester_name='Audit'"), '2026-12-03') === 0, 'D issued_at stores the chosen date');
    $c->query("INSERT INTO supply_runout_flags (period,requester_type,requester_name,supply_item_id,note,flagged_by,flagged_at) VALUES ('2026-12','SECTION','Audit'," . (int)array_key_first($one) . ",'used up',1,'2026-12-18 09:00:00')");
    $lg = ms_ledgers($c, '2026-12', 'SECTION', 'Audit')[(int)array_key_first($one)] ?? ['begin' => 0, 'rows' => []];
    ok($lg['begin'] == 1 && count($lg['rows']) === 1 && $lg['rows'][0]['out'] == 1 && $lg['rows'][0]['bal'] == 0, 'L ledger: Beginning = kit given, ran-out empties balance to 0');
    ok(ms_ledgers($c, '2026-11', 'SECTION', 'Audit') === [], 'L ledger: other month empty');
    ms_save_allotments($c, 'SECTION', 'MIS', [$i1 => 4, $i2 => 2]);
    ms_save_allotments($c, 'SECTION', 'MIS', [$i1 => 0, $i2 => 5]);
    ok((int)one($c, "SELECT COUNT(*) FROM supply_allotments WHERE requester_name='MIS' AND is_active=1") === 1 && (float)one($c, "SELECT qty_per_month FROM supply_allotments WHERE requester_name='MIS' AND supply_item_id=$i2") === 5.0, 'D batch save: qty 0 removes, others update');
    ok(throws(function () use ($c, $i1, $i2) { ms_save_allotments($c, 'SECTION', 'MIS', [$i2 => 9, $i1 => -1]); }) && (float)one($c, "SELECT qty_per_month FROM supply_allotments WHERE requester_name='MIS' AND supply_item_id=$i2") === 5.0, 'D batch save is all-or-nothing');
    // Z: Branch Ran out early goes to the ADL first (Approve / Resubmit / Reject), Admin only sees approved ones
    ms_save_allotment($c, 'BRANCH', 'OFAR', $i1, 2); ms_save_allotment($c, 'BRANCH', 'OFAR', $i2, 2); ms_save_allotment($c, 'BRANCH', 'OFAR', $i3, 2);
    $_SESSION = ['user_id' => 8, 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OFAR'];
    ok(throws(function () use ($c, $period, $i1) { ms_flag($c, $period, 'BRANCH', 'OFAR', $i1, '', null); }), 'Z branch without an ADL cannot report');
    $c->query("INSERT INTO adl_branch_assignments (branch_code, adl_user_id) VALUES ('OFAR', 50)");
    ok((ms_adl_for_branch($c, 'ofar')['id'] ?? 0) === 50, 'Z ADL found for the branch');
    ok(throws(function () use ($c, $period, $i1) { ms_flag($c, $period, 'BRANCH', 'OFAR', $i1, '', null); }), 'Z branch report without a photo rejected');
    ok((int)one($c, "SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='OFAR'") === 0, 'Z rejected report leaves no row');
    foreach ([$i1, $i2, $i3] as $n => $iid) $c->query("INSERT INTO supply_runout_flags (period,requester_type,requester_name,supply_item_id,note,flagged_by,adl_stage,adl_user_id) VALUES ('$period','BRANCH','OFAR',$iid,'x',8,'PENDING',50)");
    $fa = (int)one($c, "SELECT id FROM supply_runout_flags WHERE requester_name='OFAR' AND supply_item_id=$i1"); $fb = $fa + 1; $fc = $fa + 2;
    ok(ms_open_flags($c, $period) !== null && !in_array('OFAR', array_column(ms_open_flags($c, $period), 'requester_name'), true), 'Z pending ADL report is hidden from Admin');
    ok(throws(function () use ($c, $period, $fa, $i1) { ms_issue($c, $period, 'BRANCH', 'OFAR', [$i1 => ['issue' => true, 'qty' => 1]], '', 'EXTRA', $fa, ''); }), 'Z Admin cannot release an extra for a report the ADL has not approved');
    ok(count(array_filter(ms_kit($c, $period, 'BRANCH', 'OFAR'), function ($k) { return $k['flag_stage'] === 'PENDING'; })) === 3, 'Z branch sees Waiting for ADL on 3 items');
    ok(throws(function () use ($c, $fa) { ms_adl_decide($c, $fa, 51, 'APPROVE', '', false, null); }, 403), 'Z another ADL cannot decide it');
    ok(throws(function () use ($c, $fa) { ms_adl_decide($c, $fa, 50, 'REJECT', '', false, null); }), 'Z reject needs a reason');
    ok(throws(function () use ($c, $fa) { ms_adl_decide($c, $fa, 50, 'APPROVE', 'visited', true, null); }), 'Z site visit needs the ADL own photo');
    ms_adl_decide($c, $fa, 50, 'APPROVE', '', false, null);
    $ap = array_values(array_filter(ms_open_flags($c, $period), function ($f) use ($fa) { return (int)$f['id'] === $fa; }));
    ok(count($ap) === 1 && $ap[0]['adl_name'] === 'Cherry ADL' && $ap[0]['adl_stage'] === 'APPROVED', 'Z approved report reaches Admin with the ADL name');
    ok(ms_issue($c, $period, 'BRANCH', 'OFAR', [$i1 => ['issue' => true, 'qty' => 1]], '', 'EXTRA', $fa, '') === 1, 'Z Admin releases the extra after approval');
    ms_adl_decide($c, $fb, 50, 'RESUBMIT', 'photo is blurry', false, null);
    ok((string)one($c, "SELECT adl_stage FROM supply_runout_flags WHERE id=$fb") === 'RETURNED' && !in_array('OFAR', array_column(array_filter(ms_open_flags($c, $period), function ($f) use ($fb) { return (int)$f['id'] === $fb; }), 'requester_name'), true), 'Z resubmit returns it to the branch, Admin still cannot see it');
    ok(throws(function () use ($c, $fb) { ms_resubmit($c, $fb, 'BRANCH', 'OFAR', '', null); }), 'Z new photo required to resubmit');
    ok(throws(function () use ($c, $fb) { ms_resubmit($c, $fb, 'BRANCH', 'OTHER', '', null); }), 'Z only the owner branch can resubmit');
    ms_adl_decide($c, $fc, 50, 'REJECT', 'still has stock', false, null);
    ok((string)one($c, "SELECT status FROM supply_runout_flags WHERE id=$fc") === 'DISMISSED' && !in_array($fc, array_map('intval', array_column(ms_open_flags($c, $period), 'id')), true), 'Z reject is final and never reaches Admin');
    ok(throws(function () use ($c, $period, $i3) { ms_flag($c, $period, 'BRANCH', 'OFAR', $i3, '', null); }), 'Z rejected item cannot be reported again this month');
    $rk = array_column(ms_kit($c, $period, 'BRANCH', 'OFAR'), 'flag_stage', 'supply_item_id');
    ok($rk[$i3] === 'REJECTED' && $rk[$i2] === 'RETURNED', 'Z branch sees Rejected and New photo needed');
    ok(ms_adl_queue($c, 50) === [] && count(ms_adl_queue($c, 51)) === 0, 'Z ADL queue only holds PENDING reports');
} catch (Throwable $e) {
    $fail++; echo "ERROR: " . $e->getMessage() . " @ " . $e->getLine() . "\n";
}
$admin->query("DROP DATABASE IF EXISTS `$fixture`");
echo ($fail ? "FAILED" : "OK") . " pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
