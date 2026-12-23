<?php
/* My Calendar checks: recurrence, reminders, and owner scoping against a throwaway database (dropped at the end).
 * Run: php tasks/my-calendar/check.php */
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 2);
$db = 'ordesk_mycal_check_' . getmypid();
$admin = mysqli_connect('127.0.0.1', 'root', '');
mysqli_query($admin, "CREATE DATABASE $db CHARACTER SET utf8mb4");
register_shutdown_function(function () use ($db) { $c = mysqli_connect('127.0.0.1', 'root', ''); mysqli_query($c, "DROP DATABASE IF EXISTS $db"); });
putenv("ORDESK_DB_NAME=$db");
require $root . '/config/database.php'; // same include order as push_worker.php
require_once $root . '/helpers/live_notifications.php';
require_once $root . '/helpers/my_calendar.php';

$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) $pass++; else { $fail++; echo "FAIL  $name\n"; } }
function ev(array $o = []) { return $o + ['id' => 1, 'title' => 'Sync', 'event_date' => '2027-01-31', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'location' => 'Room A', 'repeat_rule' => 'NONE', 'repeat_until' => null, 'remind_minutes' => 10, 'created_at' => '2026-12-01 00:00:00']; }
function at($s) { return new DateTimeImmutable($s, mycal_zone()); }

$dates = function ($e, $from, $to) { return array_keys(mycal_occurrences([$e], $from, $to)); };
ok($dates(ev(['repeat_rule' => 'MONTHLY']), '2027-01-01', '2027-04-30') === ['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], 'monthly 31st clamps to month end');
ok($dates(ev(['repeat_rule' => 'MONTHLY', 'event_date' => '2028-01-29']), '2028-02-01', '2028-02-29') === ['2028-02-29'], 'monthly 29th in a leap February');
ok($dates(ev(['repeat_rule' => 'WEEKLY', 'event_date' => '2026-12-28']), '2026-12-01', '2027-01-12') === ['2026-12-28', '2027-01-04', '2027-01-11'], 'weekly crosses the year, never before the start');
ok($dates(ev(['repeat_rule' => 'DAILY', 'repeat_until' => '2027-02-02']), '2027-01-30', '2027-02-05') === ['2027-01-31', '2027-02-01', '2027-02-02'], 'daily stops on repeat until (inclusive)');
ok($dates(ev(), '2027-01-01', '2027-12-31') === ['2027-01-31'], 'no repeat = one day');

ok(mycal_range(ev()) === "9:00 \u{2013} 10:00 AM", 'range same half');
ok(mycal_range(ev(['start_time' => '11:00', 'end_time' => '13:00'])) === "11:00 AM \u{2013} 1:00 PM", 'range across noon');
ok(mycal_meta(ev(['repeat_rule' => 'WEEKLY'])) === "Room A \u{00B7} Every week", 'meta repeat');
ok(mycal_meta(ev(['location' => '', 'remind_minutes' => 1440])) === 'Reminder 1 day', 'meta reminder only');

$night = ev(['event_date' => '2027-03-02', 'start_time' => '00:05:00', 'end_time' => '00:30:00']);
$due = mycal_due([$night], at('2027-03-01 23:56'));
ok(count($due) === 1 && $due[0]['title'] === "Sync \u{00B7} in 9 minutes" && $due[0]['status'] === '2027-03-02', 'reminder across midnight');
ok(mycal_due([$night], at('2027-03-01 23:54')) === [], 'not due before the window');
ok(mycal_due([$night], at('2027-03-02 00:06')) === [], 'gone after it starts');
$dayBefore = ev(['event_date' => '2027-03-02', 'remind_minutes' => 1440]);
$due = mycal_due([$dayBefore], at('2027-03-01 09:00'));
ok(count($due) === 1 && $due[0]['title'] === "Sync \u{00B7} tomorrow", '1 day before');
ok(mycal_due([ev(['event_date' => '2027-03-02', 'remind_minutes' => null])], at('2027-03-02 07:55')) === [], 'reminder None');

$three = [ev(['event_date' => '2027-03-02', 'remind_minutes' => null]), ev(['id' => 2, 'event_date' => '2027-03-02', 'start_time' => '13:00:00', 'title' => 'Heads', 'remind_minutes' => null]), ev(['id' => 3, 'event_date' => '2027-03-02', 'start_time' => '16:00:00', 'title' => 'Hiring', 'remind_minutes' => null])];
ok(mycal_due($three, at('2027-03-02 07:59')) === [], 'agenda not before 8');
$due = mycal_due($three, at('2027-03-02 08:00'));
ok(count($due) === 1 && $due[0]['title'] === "Today's agenda \u{00B7} 3 meetings" && $due[0]['message'] === "9:00 AM Sync\n1:00 PM Heads\n+1 more" && strpos($due[0]['url'], 'event=') === false, 'agenda text and URL without Open/Dismiss');
ok(mycal_due([ev(['event_date' => '2027-03-02', 'remind_minutes' => null, 'created_at' => '2027-03-02 15:00:00'])], at('2027-03-02 15:01')) === [], 'no agenda for a meeting added after 8');
$key = function ($now) use ($three) { $m = mycal_due($three, at($now))[0]; return ordesk_live_event_key('MY_CALENDAR', $m['id'], $m['kind'], strtoupper($m['status']), $m['extra']); };
ok($key('2027-03-02 08:00') === $key('2027-03-02 17:00'), 'same event key on later ticks (pushed once)');

ok(mycal_events($conn, 5) === [] && mycal_ready($conn) === false, 'missing table is harmless');
foreach (array_filter(array_map('trim', explode(';', file_get_contents($root . '/migrations/V2_1080_my_calendar.sql')))) as $q) mysqli_query($conn, $q);
ok(mycal_ready($conn), 'migration creates the table');

$in = ['title' => 'Planning', 'event_date' => '2027-03-02', 'start_time' => '09:00', 'end_time' => '10:00', 'location' => '', 'notes' => "a\nb", 'repeat_rule' => 'NONE', 'repeat_until' => '2000-01-01', 'remind_minutes' => ''];
ok(mycal_save($conn, 5, $in) === '2027-03-02', 'insert');
$row = mycal_events($conn, 5)[0];
ok($row['remind_minutes'] === null && $row['repeat_until'] === null && $row['notes'] === "a\nb", 'None reminder and unused repeat-until stored as NULL');
$id = (int)$row['id'];
foreach ([['title' => ' '], ['event_date' => '2027-02-30'], ['end_time' => '09:00'], ['start_time' => '25:00'], ['repeat_rule' => 'YEARLY'], ['remind_minutes' => '5'], ['repeat_rule' => 'DAILY', 'repeat_until' => '2027-03-01'], ['title' => ['x']]] as $bad) {
    try { mycal_save($conn, 5, array_merge($in, $bad)); ok(false, 'rejects ' . json_encode($bad)); } catch (RuntimeException $e) { ok(true, 'rejects'); }
}
ok(count(mycal_events($conn, 5)) === 1, 'rejected input wrote nothing');
ok(mycal_save($conn, 5, $in, $id) === '2027-03-02', 'unchanged save is not "not found"');
try { mycal_save($conn, 6, array_merge($in, ['title' => 'Stolen']), $id); ok(false, 'other user edit'); } catch (RuntimeException $e) { ok(true, 'other user edit'); }
ok(mycal_delete($conn, 6, $id) === false && mycal_events($conn, 6) === [] && mycal_events($conn, 5)[0]['title'] === 'Planning', 'other user cannot see or delete');
ok(mycal_delete($conn, 5, $id) === true && mycal_events($conn, 5) === [], 'owner delete');

$clock = mysqli_fetch_row(mysqli_query($conn, 'SELECT NOW()'))[0];
ok(abs(strtotime($clock . ' +08:00') - mycal_now()->getTimestamp()) <= 2, 'PHP CLI and MySQL agree on Manila time (MySQL ' . $clock . ')');

echo "my-calendar check: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
