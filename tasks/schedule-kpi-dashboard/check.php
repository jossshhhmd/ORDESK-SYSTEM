<?php
// V2.856 Task 1: schedule history trail. Run: php tasks/schedule-kpi-dashboard/check.php
// Uses a throw-away fixture database (local XAMPP root) and drops it at the end.
$root = dirname(__DIR__, 2);
require_once "$root/helpers/audit_schedule_history.php";
mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { echo "SKIP no local MySQL\n"; exit(1); }
$fixture = 'ordesk_test_ash_' . bin2hex(random_bytes(6));
$conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($fixture);
$conn->set_charset('utf8mb4');

$checks = [];
$throws = function (callable $fn, $code = null) { try { $fn(); return false; } catch (Throwable $e) { return $code === null || $e->getCode() === $code; } };
$migrate = function ($file) use ($conn, $root) {
    $conn->multi_query(file_get_contents("$root/migrations/$file"));
    do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    return $conn->errno === 0;
};
$actor = ['actor' => 7, 'effective' => 7, 'actor_name' => 'TC Tester', 'effective_name' => 'TC Tester'];
$count = function () use ($conn) { return (int) aper_query($conn, 'SELECT COUNT(*) c FROM audit_cal_schedule_history')[0]['c']; };
$rec = function (array $e) use ($conn, $actor) { aper_tx($conn, function () use ($conn, $e, $actor) { ash_record($conn, $e, $actor); }); };

try {
    $checks['Not ready before migrations'] = !ash_ready($conn);
    $checks['Migrations apply'] = $migrate('V2_856_audit_schedule_history.sql') && $migrate('V2_856_audit_master_items.sql');
    $checks['Ready after migrations'] = ash_ready($conn);
    $checks['Master items rerun safe'] = $migrate('V2_856_audit_master_items.sql') && count(ash_items($conn, 'HO_SECTION')) === 14 && count(ash_items($conn, 'CHANGE_REASON')) === 6;

    $checks['Outside transaction rejected'] = $throws(function () use ($conn, $actor) { ash_record($conn, ['source_kind' => 'NATIVE', 'source_id' => 1, 'event' => 'CREATE'], $actor); }) && $count() === 0;

    $rec(['source_kind' => 'INVENTORY', 'source_id' => 5, 'event' => 'CREATE', 'date_new' => '2026-11-20', 'employee_new' => 'Hayden', 'place_new' => 'BR-001']);
    $checks['Create needs no reason'] = $count() === 1;

    $move = ['source_kind' => 'INVENTORY', 'source_id' => 5, 'event' => 'EDIT', 'date_old' => '2026-11-20', 'date_new' => '2026-11-22', 'employee_old' => 'Hayden', 'employee_new' => 'Hayden'];
    $checks['Moved date without reason -> 422'] = $throws(function () use ($rec, $move) { $rec($move); }, 422) && $count() === 1;
    $rec($move + ['reason_code' => 'absent']);
    $checks['Moved date with reason saved'] = $count() === 2;

    $rec(['source_kind' => 'NATIVE', 'source_id' => 9, 'event' => 'EDIT', 'date_old' => '2026-11-21', 'date_new' => '2026-11-21', 'employee_old' => 'Rosella', 'employee_new' => 'Rosella']);
    $checks['Same date/staff edit needs no reason'] = $count() === 3;

    $cancel = ['source_kind' => 'INVENTORY', 'source_id' => 5, 'event' => 'CANCEL', 'date_old' => '2026-11-22', 'employee_old' => 'Hayden', 'place_old' => 'BR-001', 'snapshot' => ['id' => 5, 'branch_code' => 'BR-001', 'company' => 'ÑIÑO CORP']];
    $checks['Other without remarks -> 422'] = $throws(function () use ($rec, $cancel) { $rec($cancel + ['reason_code' => 'OTHER']); }, 422);
    $conn->query("UPDATE audit_cal_master_items SET active=0 WHERE list_key='CHANGE_REASON' AND code='BRANCH'");
    $checks['Inactive reason rejected'] = $throws(function () use ($rec, $cancel) { $rec($cancel + ['reason_code' => 'BRANCH']); }, 422);
    $rec($cancel + ['reason_code' => 'PRIORITY', 'reason_remarks' => 'Special audit']);
    $checks['Cancel with reason saved'] = $count() === 4;

    // Rollback: the schedule change and its history live or die together.
    $conn->query('CREATE TABLE fake_schedule (id INT PRIMARY KEY, d DATE) ENGINE=InnoDB');
    $conn->query("INSERT INTO fake_schedule VALUES (1,'2026-11-20')");
    $throws(function () use ($conn, $actor, $move) { aper_tx($conn, function () use ($conn, $actor, $move) {
        aper_query($conn, "UPDATE fake_schedule SET d='2026-11-25' WHERE id=1");
        ash_record($conn, $move, $actor); // no reason -> throws
    }); });
    $checks['Failed history rolls back the change'] = aper_query($conn, 'SELECT d FROM fake_schedule WHERE id=1')[0]['d'] === '2026-11-20' && $count() === 4;

    $h = ash_history($conn, 'INVENTORY', 5);
    $checks['History in order with labels'] = array_column($h, 'event') === ['CREATE', 'EDIT', 'CANCEL'] && $h[1]['reason_label'] === 'Absent' && $h[2]['reason_label'] === 'Priority schedule';
    $checks['Snapshot keeps the cancelled row'] = json_decode($h[2]['snapshot'], true)['company'] === 'ÑIÑO CORP';
    $checks['Date filter uses original date'] = count(ash_history($conn, null, null, '2026-11-22', '2026-11-30')) === 1;
    $conn->query("UPDATE audit_cal_master_items SET active=0 WHERE code='PRIORITY'");
    $checks['Inactive reason label kept in history'] = ash_history($conn, 'INVENTORY', 5)[2]['reason_label'] === 'Priority schedule';

    // Task 2: reason rule edges.
    $checks['Filling an empty date/team needs no reason'] = !ash_needs_reason(['event' => 'EDIT', 'date_old' => '', 'date_new' => '2026-11-20', 'employee_old' => '', 'employee_new' => 'Hayden']);
    $checks['Changing the team needs a reason'] = ash_needs_reason(['event' => 'EDIT', 'date_old' => '2026-11-20', 'date_new' => '2026-11-20', 'employee_old' => 'Hayden', 'employee_new' => 'Rosella']);
    $checks['Array reason from POST rejected'] = $throws(function () use ($rec, $cancel) { $rec($cancel + ['reason_code' => ['ABSENT']]); }, 422);

    // Task 2: every onsite save point is wired to ash_record inside its transaction.
    $page = file_get_contents("$root/audit_calendar.php");
    $helper = file_get_contents("$root/helpers/audit_calendar.php");
    $js = file_get_contents("$root/assets/audit_calendar.js");
    $checks['Save/delete/import blocked until history is ready'] = strpos($page, "['save_entry', 'delete_entry', 'commit_import', 'undo_import', 'delete_imported_calendar_data', 'delete_activity_permanent', 'delete_data'], true)) ash_require_ready(\$conn)") !== false;
    $save = substr($page, strpos($page, "} elseif (\$action === 'save_entry') {"), 5000);
    $checks['Save writes CREATE/EDIT inside its aper_tx'] = (bool) preg_match('/aper_tx\(.*acal_save_entry\(.*ash_record\(.*return \$id;/s', $save);
    $del = substr($page, strpos($page, "} elseif (\$action === 'delete_entry') {"), 1500);
    $checks['Delete writes CANCEL + snapshot before the hard delete'] = strpos($del, 'aper_tx(') !== false && strpos($del, "'event' => 'CANCEL'") !== false && strpos($del, "'event' => 'CANCEL'") < strpos($del, 'acal_delete_entry(');
    $before = function ($fn) use ($helper) { $s = strpos($helper, "function $fn("); $body = substr($helper, $s, strpos($helper, 'mysqli_commit', $s) - $s); return strpos($body, 'ash_record(') !== false; };
    $checks['Import commit/undo/reset record history before commit'] = $before('acal_commit_batch') && $before('acal_undo_batch') && $before('acal_delete_imported_data');
    $checks['JS delete form carries the reason'] = strpos($js, 'name="change_reason"><input type="hidden" name="change_remarks"></form>') !== false && strpos($js, 'del.elements.change_reason.value = chg.value') !== false;

    // Task 3: daily save points.
    $req = file_get_contents("$root/helpers/audit_calendar_requests.php");
    $cor = file_get_contents("$root/helpers/audit_calendar_corrections.php");
    $ins = substr($req, strpos($req, 'function acn_insert_daily('), 900);
    $checks['Daily insert reads its id before writing history'] = strpos($ins, '$id=mysqli_insert_id($conn);') < strpos($ins, 'ash_record(') && strpos($ins, 'return $id;') !== false;
    $checks['H.O instructions use the returned daily id'] = strpos($req, "aci_save(\$conn,'NATIVE',\$dailyId,") !== false && strpos($req, "aci_save(\$conn,'NATIVE',mysqli_insert_id(") === false;
    $checks['Daily helpers require history ready'] = substr_count($req, 'ash_require_ready($conn);') === 2 && strpos($cor, 'acx_require_ready($conn); ash_require_ready($conn);') !== false;
    $checks['Correction writes CANCEL/EDIT history'] = strpos($cor, "'event'=>\$removed&&!\$converted?'CANCEL':'EDIT'") !== false;
    $checks['Only save_entry passes converted=true'] = substr_count($page, "acx_save(\$conn,array_merge(\$_POST,['correction_action'=>'REMOVE']),true)") === 1 && strpos($page, 'acx_save($conn, $_POST);') !== false;
    $checks['JS daily remove needs a reason'] = strpos($js, 'id="corChg" name="change_reason"') !== false && strpos($js, "toast('Choose a reason of change before removing.')") !== false;

    // Task 4: History view.
    $view = ash_view($conn, 'INVENTORY', 5);
    $checks['History view hides the snapshot'] = count($view['rows']) === 3 && !array_key_exists('snapshot', $view['rows'][2]) && $view['rows'][2]['reason_label'] === 'Priority schedule';
    $checks['History view rejects a bad kind/id'] = $throws(function () use ($conn) { ash_view($conn, 'BATCH', 5); }, 422) && $throws(function () use ($conn) { ash_view($conn, 'INVENTORY', 0); }, 422);
    $api = file_get_contents("$root/audit_field_api.php");
    $checks['API history is coordinator-only'] = (bool) preg_match("/case 'schedule_history':.*?if \(!af_coordinator\(\)\) af_error\([^;]*403\);\s*\\\$data=ash_view\(/s", $api);
    $checks['History panel on branch and daily edit forms'] = strpos($js, "historyHtml('INVENTORY', AD.id)") !== false && strpos($js, "historyHtml(match[1] ? 'NATIVE' : 'IMPORTED', match[2])") !== false;
    $page = file_get_contents("$root/audit_calendar.php");
    $checks['Entry page shows History for coordinators'] = strpos($page, "if (\$entry && af_coordinator()): \$hist = ash_view(\$conn, 'INVENTORY'") !== false;
    $checks['CSS/JS cache bumped'] = strpos($page, 'assets/audit_calendar.css?v=2.904') !== false && strpos($page, 'assets/audit_calendar.js?v=2.904') !== false;

    // V2.857 Task 5: Settings master lists.
    $save = function (array $p) use ($conn) { return ash_save_item($conn, $p, 'TC Tester'); };
    $checks['Settings: add H.O section'] = $save(['list_key' => 'HO_SECTION', 'code' => 'pm_wh', 'label' => 'PMMD', 'department' => 'Stock Management', 'company' => 'ACME Corp', 'location' => 'Warehouse 2', 'active' => '1', 'sort' => '5']) === 'PMMD'
        && (aper_query($conn, "SELECT company,location FROM audit_cal_master_items WHERE list_key='HO_SECTION' AND code='PM_WH'")[0]['location'] ?? '') === 'Warehouse 2';
    $checks['Settings: duplicate code -> 409'] = $throws(function () use ($save) { $save(['list_key' => 'HO_SECTION', 'code' => 'PM_WH', 'label' => 'X', 'department' => 'Y']); }, 409);
    $checks['Settings: H.O code over 8 chars -> 422'] = $throws(function () use ($save) { $save(['list_key' => 'HO_SECTION', 'code' => 'TOOLONG99', 'label' => 'X', 'department' => 'Y']); }, 422);
    $checks['Settings: bad list / missing department / array label -> 422'] = $throws(function () use ($save) { $save(['list_key' => 'USERS', 'code' => 'AB', 'label' => 'X']); }, 422)
        && $throws(function () use ($save) { $save(['list_key' => 'HO_SECTION', 'code' => 'AB', 'label' => 'X']); }, 422)
        && $throws(function () use ($save) { $save(['list_key' => 'CHANGE_REASON', 'code' => 'AB', 'label' => ['X']]); }, 422);
    $finAud = aper_query($conn, "SELECT id FROM audit_cal_master_items WHERE list_key='HO_SECTION' AND code='FIN_AUD'")[0]['id'];
    $save(['list_key' => 'HO_SECTION', 'id' => (string) $finAud, 'code' => 'HACKED', 'label' => 'Audit', 'department' => 'Finance', 'sort' => '10']); // no active=1 -> deactivated
    $checks['Settings: edit keeps code, deactivates'] = (aper_query($conn, "SELECT code,active FROM audit_cal_master_items WHERE id=?", [$finAud])[0] ?? []) == ['code' => 'FIN_AUD', 'active' => 0];
    $checks['Settings: edit cannot cross lists'] = $save(['list_key' => 'CHANGE_REASON', 'id' => (string) $finAud, 'label' => 'Moved']) === 'Moved' && aper_query($conn, 'SELECT label FROM audit_cal_master_items WHERE id=?', [$finAud])[0]['label'] === 'Audit';
    $checks['Settings POST is TC/admin only'] = (bool) preg_match("/\\\$action === 'save_master_item'\) \{\s*if \(!\\\$canManage \|\| !acal_can_reset_import\(\)\) throw new RuntimeException\([^;]*403\);/", $page);

    // V2.857 Task 6: H.O form reads the master list (cache filled on first call, after the edits above).
    require_once "$root/helpers/audit_calendar_instructions.php";
    $active = aci_active_sections(); $all = aci_sections(); $info = aci_section_info();
    $checks['H.O form: new section shown, inactive hidden'] = ($active['PM_WH'] ?? '') === 'Stock Management · PMMD' && !isset($active['FIN_AUD']) && isset($active['FIN_ACC']);
    $checks['H.O labels: inactive and legacy kept for old records'] = ($all['FIN_AUD'] ?? '') === 'Finance · Audit' && isset($all['MULTI'], $all['SM_OFJI']);
    $checks['H.O auto-fill: company + location'] = ($info['PM_WH'] ?? null) === ['company' => 'ACME Corp', 'location' => 'Warehouse 2'];
    $checks['H.O form payload + info line'] = strpos($page, "\$calPayload['hoSectionInfo'] = aci_section_info();") !== false && substr_count($js, 'sectionInfo(') >= 2;

    // V2.857 Task 7: leave pay type.
    $req = file_get_contents("$root/helpers/audit_calendar_requests.php"); $off = file_get_contents("$root/audit_time_off.php");
    eval(substr($req, strpos($req, '/* V2.857: leave'), strpos($req, 'function acn_create_ho(') - strpos($req, '/* V2.857: leave'))); // the helper file needs the full app to load
    $checks['Leave labels'] = acn_type_label('LWP') === 'Leave with pay' && acn_type_label('LWOP') === 'Leave without pay' && acn_type_label('LEAVE') === 'Leave (type not set)' && acn_type_label('RD') === 'Rest Day';
    $checks['New requests need a pay type'] = strpos($req, "in_array(\$type,['RD','LWP','LWOP'],true)") !== false && strpos($req, "acn_insert_daily(\$conn,\$person,\$day,acn_type_label(\$request['request_type'])") !== false;
    $checks['Request form + list use pay type'] = strpos($off, 'value="LWOP"') !== false && strpos($off, 'value="LEAVE"') === false && strpos($off, "acn_type_label(\$r['request_type'])") !== false;

    $src = '';
    foreach (array_merge(glob("$root/*.php"), glob("$root/helpers/*.php")) as $f) $src .= file_get_contents($f);
    $checks['No UPDATE/DELETE on history in code'] = !preg_match('/(UPDATE|DELETE\s+FROM)\s+audit_cal_schedule_history/i', $src);
} catch (Throwable $e) {
    $checks['Unexpected error: ' . $e->getMessage()] = false;
} finally {
    if (preg_match('/^ordesk_test_ash_[a-f0-9]{12}$/D', $fixture)) { $conn->select_db('information_schema'); $conn->query("DROP DATABASE `$fixture`"); }
}

// V2.862 Task 8: daily text -> kind, H.O text -> sections + reason (pure functions, no DB).
require_once "$root/helpers/audit_schedule_kpi.php";
$kinds = ['Leave with pay' => 'LWP', 'Leave without pay' => 'LWOP', 'Leave (type not set)' => 'LV', 'LEAVE' => 'LV', 'Rest Day' => 'RD', 'RD' => 'RD', 'ABSENT' => 'ABS',
    'H.O' => 'HO', 'HO 8-5' => 'HO', 'H.O - Finance · Payroll / Product Inventory: shelf / 08:00-17:00' => 'HO', 'BR-001 inventory' => 'ACT', 'Order processing' => 'ACT'];
$checks['Daily text kinds'] = array_map('ask_kind', array_keys($kinds)) === array_values($kinds);
$ho = ask_ho_parse('H.O - Finance · Payroll, Billing + HR · Records / Special Audit Request: memo / 08:00-17:00', ["Finance\nPayroll" => 'SW Corp'], ['SAR' => 'Special Audit Request', 'PI' => 'Product Inventory']);
$checks['H.O text parsed (sections, company, reason)'] = $ho === ['secs' => [['Finance', 'Payroll', 'SW Corp'], ['Finance', 'Billing', ''], ['HR', 'Records', '']], 'rv' => 'SAR', 'pl' => ''];
$checks['Imported H.O has no sections'] = ask_ho_parse('H.O', [], []) === ['secs' => [], 'rv' => '', 'pl' => 'H.O (place not recorded)'];

$fail = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; $fail += $ok ? 0 : 1; }
echo (count($checks) - $fail) . '/' . count($checks) . " PASS\n";
exit($fail ? 1 : 0);
