<?php
// V2.854 Audit Calendar badge check (static; no DB). Run: php tasks/audit-calendar-badge/check.php
$root = dirname(__DIR__, 2);
$live = file_get_contents("$root/helpers/live_notifications.php");
$js = file_get_contents("$root/assets/ordesk-live-notifications.js");
$side = file_get_contents("$root/sidebar.php");
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }

// (a) TC report notice -> Schedule Monitoring, counted on its own key and shown on that child only
check('TC daily report opens Schedule Monitoring', strpos($live, '"Daily report submitted"') !== false && preg_match('/"DAILY_REPORT", "SUBMITTED".*"audit_calendar\.php\?workspace=schedule"/', $live) === 1);
check('Review notices counted as AUDIT_CALENDAR_REVIEW', strpos($live, '"AUDIT_CALENDAR_REVIEW" : "AUDIT_CALENDAR"') !== false);
check('Schedule Monitoring link carries the review badge', strpos($side, 'href="audit_calendar.php?workspace=schedule" data-live-badge="AUDIT_CALENDAR_REVIEW"') !== false);
check('My Audit Schedule keeps own badge', strpos($side, 'href="audit_calendar.php?view=mine" data-live-badge="AUDIT_CALENDAR"') !== false);
// (b) own notices clear when the destination page opens; parent shows total only while collapsed
check('Auto-clear runs after each snapshot', strpos($js, 'autoClearCalendar(snapshot.items);') !== false);
check('Auto-clear limited to the opened destination', strpos($js, '"audit_calendar.php?" + dest') !== false);
check('Parent badge hidden while expanded', strpos($js, 'calDetails.open ? 0 : calTotal') !== false);
check('Children read their own count', strpos($js, 'counts[el.getAttribute("data-live-badge")]') !== false);
// (c) no unread -> no badge: zero counts remove badges (replaceLinkBadge with 0)
check('Zero count path uses || 0', substr_count($js, 'counts.AUDIT_CALENDAR_REVIEW || 0') === 1);
check('Script cache bumped', strpos($side, 'ordesk-live-notifications.js?v=2.854') !== false);

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
