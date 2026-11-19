<?php
// V2.854 Audit Calendar badge check (static; no DB). Run: php tasks/audit-calendar-badge/check.php
$root = dirname(__DIR__, 2);
$live = file_get_contents("$root/helpers/live_notifications.php");
$js = file_get_contents("$root/assets/ordesk-live-notifications.js");
$side = file_get_contents("$root/sidebar.php");
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }

// (a) TC report notice -> Audit Overview, counted on its own key and shown on that child only
check('TC daily report opens Audit Overview', strpos($live, '"Daily report submitted"') !== false && preg_match('/"DAILY_REPORT", "SUBMITTED".*"audit_calendar\.php\?workspace=schedule"/', $live) === 1);
check('Review notices counted as AUDIT_CALENDAR_REVIEW', strpos($live, '"AUDIT_CALENDAR_REVIEW" : "AUDIT_CALENDAR"') !== false);
// V2.887: Audit Overview is a tab of Summary Schedule; the tab carries the review badge, the sidebar link carries both counts.
$page = file_get_contents(__DIR__ . '/../../audit_calendar.php');
check('Audit Overview tab carries the review badge', preg_match('/workspace\' => \'schedule\'\]\)\)\); \?>" data-live-badge="AUDIT_CALENDAR_REVIEW"/', $page) === 1);
check('Schedule Monitoring removed from the sidebar', strpos($side, '>Schedule Monitoring</a>') === false);
check('Audit Overview is a tab only, not in the sidebar', strpos($side, '>Audit Overview</a>') === false);
check('Summary Schedule link sums both counts', strpos($side, 'data-live-badge="AUDIT_CALENDAR_ALL"') !== false && strpos($js, 'k === "AUDIT_CALENDAR_ALL" ? Number(counts.AUDIT_CALENDAR || 0) + Number(counts.AUDIT_CALENDAR_REVIEW || 0)') !== false);
check('My Summary Schedule keeps own badge', strpos($side, 'href="audit_calendar.php?view=mine" data-live-badge="AUDIT_CALENDAR"') !== false);
// (b) own notices clear when the destination page opens; parent shows total only while collapsed
check('Auto-clear runs after each snapshot', strpos($js, 'autoClearCalendar(snapshot.items);') !== false);
check('Auto-clear limited to the opened destination', strpos($js, '"audit_calendar.php?" + dest') !== false);
check('Parent badge hidden while expanded', strpos($js, 'calDetails.open ? 0 : calTotal') !== false);
check('Children read their own count', strpos($js, 'var k = el.getAttribute("data-live-badge")') !== false && strpos($js, 'Number(counts[k] || 0)') !== false);
// (c) no unread -> no badge: zero counts remove badges (replaceLinkBadge with 0)
check('Zero count path uses || 0', substr_count($js, 'counts.AUDIT_CALENDAR_REVIEW || 0') === 2);
check('Script cache bumped', strpos($side, 'ordesk-live-notifications.js?v=2.892') !== false);

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
