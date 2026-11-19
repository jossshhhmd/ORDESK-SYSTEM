<?php
// V2.855 source checks (no DB). Run: php tasks/my-audit-schedule-calendar/check.php
$root = dirname(__DIR__, 2);
$sb = file_get_contents("$root/sidebar.php");
$ac = file_get_contents("$root/audit_calendar.php");
$js = file_get_contents("$root/assets/audit_calendar.js");
$ln = file_get_contents("$root/assets/ordesk-live-notifications.js");
$tc = substr($sb, strpos($sb, 'Audit Calendar</span></span><span class="chev"'), 3000);
$checks = [
    'TC sidebar has no My Audit Schedule or My Summary Schedule' => strpos($tc, 'My Audit Schedule') === false && strpos($tc, 'My Summary Schedule') === false && strpos($tc, 'view=mine') === false,
    'TC sidebar has Summary Schedule with badge' => strpos($tc, 'workspace=calendar" data-live-badge="AUDIT_CALENDAR"') !== false && strpos($tc, "'active' : ''; ?>\">Summary Schedule</a>") !== false,
    'No General Audit Calendar text' => strpos($ac, 'General Audit Calendar') === false,
    'Page tab has no My Audit Schedule link' => strpos($ac, 'href="audit_calendar.php?view=mine" data-live-badge') === false,
    'Payload carries focus' => strpos($ac, "\$calPayload['focus']") !== false,
    'JS keeps only focus staff' => strpos($js, 'names = [data.focus]') !== false && strpos($js, 'team.pn = own(r.pn)') !== false,
    'Mark-read on Audit Schedule' => strpos($ln, 'ownCalendar') !== false,
    'view=mine route kept' => strpos($ac, "\$view === 'mine'") !== false,
];
$fail = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; $fail += $ok ? 0 : 1; }
echo (count($checks) - $fail) . '/' . count($checks) . " PASS\n";
exit($fail ? 1 : 0);
