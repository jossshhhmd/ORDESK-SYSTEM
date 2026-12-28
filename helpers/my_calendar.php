<?php
/* V2.1080: personal "My Calendar" of the Manpower Planning Manager. Every query is scoped to the session user.
 * One recurrence rule (mycal_occurs) feeds the page, the Home card and the bell, so they cannot disagree. */

if (!function_exists('mycal_allowed')) {

    /* Effective session role: "System Admin acting as her" sees exactly what she sees. */
    function mycal_allowed() {
        return function_exists('ordesk_parent_manager_covers') && ordesk_parent_manager_covers(['AUDIT', 'ADMIN OFFICE', 'MIS']);
    }

    function mycal_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

    function mycal_repeats() { return ['NONE' => 'Does not repeat', 'DAILY' => 'Every day', 'WEEKLY' => 'Every week', 'MONTHLY' => 'Every month']; }

    /* Minutes. A "month" is a fixed 30 days. */
    function mycal_reminders() { return ['10' => '10 minutes before', '30' => '30 minutes before', '60' => '1 hour before', '1440' => '1 day before', '10080' => '1 week before', '20160' => '2 weeks before', '30240' => '3 weeks before', '43200' => '1 month before', '86400' => '2 months before', '129600' => '3 months before', '' => 'None']; }

    /* Explicit zone: the push worker runs from the CLI, where the web bootstrap does not set it. */
    function mycal_zone() { return new DateTimeZone('Asia/Manila'); }

    function mycal_now() { return new DateTimeImmutable('now', mycal_zone()); }

    /* 'Y-m-d' of a real date between 2000 and 2100, else ''. */
    function mycal_date($v) {
        if (!is_string($v) || !preg_match('/^(20\d\d|2100)-(\d\d)-(\d\d)$/', $v, $m)) return '';
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : '';
    }

    function mycal_day($date) { return new DateTimeImmutable($date . ' 00:00:00', mycal_zone()); }

    function mycal_ready($conn) {
        static $ready = false;
        if ($ready) return true;
        if (!$conn) return false;
        $res = mysqli_query($conn, "SHOW TABLES LIKE 'my_calendar_events'");
        return $ready = (bool)($res && mysqli_num_rows($res) > 0);
    }

    function mycal_run($conn, $sql, $types, array $params) {
        $st = mysqli_prepare($conn, $sql);
        if (!$st) throw new RuntimeException('My Calendar query failed.');
        mysqli_stmt_bind_param($st, $types, ...$params);
        if (!mysqli_stmt_execute($st)) throw new RuntimeException('My Calendar query failed.');
        return $st;
    }

    /* shortcut: loads all of one person's events and expands repeats in PHP; add a date filter if a calendar ever reaches thousands of rows. */
    function mycal_events($conn, $userId) {
        if ((int)$userId <= 0 || !mycal_ready($conn)) return [];
        $st = mycal_run($conn, 'SELECT * FROM my_calendar_events WHERE user_id=? ORDER BY start_time, id', 'i', [(int)$userId]);
        return mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    }

    function mycal_occurs(array $e, $date) {
        $first = (string)$e['event_date'];
        $rule = (string)($e['repeat_rule'] ?? 'NONE');
        if ($rule === 'NONE') return $date === $first;
        if ($date < $first || (!empty($e['repeat_until']) && $date > $e['repeat_until'])) return false;
        if ($rule === 'DAILY') return true;
        if ($rule === 'WEEKLY') return mycal_day($first)->diff(mycal_day($date))->days % 7 === 0;
        if ($rule !== 'MONTHLY') return false;
        // A 29th to 31st series falls on the last day of shorter months.
        $d = mycal_day($date);
        return (int)$d->format('j') === min((int)substr($first, 8, 2), (int)$d->format('t'));
    }

    /* ['Y-m-d' => [events by start time]] for every day from $from to $to that has any. */
    function mycal_occurrences(array $events, $from, $to) {
        $out = [];
        for ($d = mycal_day($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');
            foreach ($events as $e) if (mycal_occurs($e, $date)) $out[$date][] = $e;
        }
        return $out;
    }

    function mycal_clock($time, $meridiem = true) {
        return date($meridiem ? 'g:i A' : 'g:i', strtotime('2000-01-01 ' . $time));
    }

    /* "9:00 – 10:00 AM" / "11:00 AM – 1:00 PM" */
    function mycal_range(array $e) {
        $same = ((int)substr($e['start_time'], 0, 2) < 12) === ((int)substr($e['end_time'], 0, 2) < 12);
        return mycal_clock($e['start_time'], !$same) . " \u{2013} " . mycal_clock($e['end_time']);
    }

    /* "Meeting Room A · Every week", or the reminder when it does not repeat. */
    function mycal_meta(array $e) {
        $short = ['10' => '10 min', '30' => '30 min', '60' => '1 hour', '1440' => '1 day', '10080' => '1 week', '20160' => '2 weeks', '30240' => '3 weeks', '43200' => '1 month', '86400' => '2 months', '129600' => '3 months'];
        $parts = [(string)$e['location']];
        if (($e['repeat_rule'] ?? 'NONE') !== 'NONE') $parts[] = mycal_repeats()[$e['repeat_rule']] ?? '';
        elseif (isset($short[(string)$e['remind_minutes']])) $parts[] = 'Reminder ' . $short[(string)$e['remind_minutes']];
        return implode(" \u{00B7} ", array_filter($parts, 'strlen'));
    }

    /* Insert ($id = 0) or update one of the user's own events. Returns the event date; throws a readable message. */
    function mycal_save($conn, $userId, array $in, $id = 0) {
        $text = function ($key, $max) use ($in) { return mb_substr(trim(is_string($in[$key] ?? null) ? $in[$key] : ''), 0, $max, 'UTF-8'); };
        $title = $text('title', 160);
        $date = mycal_date($text('event_date', 10));
        $start = $text('start_time', 8);
        $end = $text('end_time', 8);
        $rule = $text('repeat_rule', 10);
        $until = $text('repeat_until', 10);
        $remind = $text('remind_minutes', 6);
        $time = '/^([01]\d|2[0-3]):[0-5]\d(:00)?$/';
        if ($title === '') throw new RuntimeException('Enter a title.');
        if ($date === '') throw new RuntimeException('Pick a valid date.');
        if (!preg_match($time, $start) || !preg_match($time, $end)) throw new RuntimeException('Enter the start and end time.');
        if (substr($end, 0, 5) <= substr($start, 0, 5)) throw new RuntimeException('The end time must be after the start time.');
        if (!isset(mycal_repeats()[$rule])) throw new RuntimeException('Pick a repeat option.');
        if (!array_key_exists($remind, mycal_reminders())) throw new RuntimeException('Pick a reminder option.');
        if ($rule === 'NONE') $until = '';
        if ($until !== '' && (mycal_date($until) === '' || $until < $date)) throw new RuntimeException('"Repeat until" must be on or after the event date.');
        $values = [$title, $date, substr($start, 0, 5), substr($end, 0, 5), $text('location', 255), $text('notes', 4000), $rule, $until === '' ? null : $until, $remind === '' ? null : (int)$remind];
        if ((int)$id > 0) {
            // Checked first: an unchanged save reports zero affected rows.
            $st = mycal_run($conn, 'SELECT id FROM my_calendar_events WHERE id=? AND user_id=?', 'ii', [(int)$id, (int)$userId]);
            if (!mysqli_fetch_row(mysqli_stmt_get_result($st))) throw new RuntimeException('That event no longer exists.');
            mycal_run($conn, 'UPDATE my_calendar_events SET title=?, event_date=?, start_time=?, end_time=?, location=?, notes=?, repeat_rule=?, repeat_until=?, remind_minutes=? WHERE id=? AND user_id=?', 'ssssssssiii', array_merge($values, [(int)$id, (int)$userId]));
        } else {
            mycal_run($conn, 'INSERT INTO my_calendar_events (title, event_date, start_time, end_time, location, notes, repeat_rule, repeat_until, remind_minutes, user_id) VALUES (?,?,?,?,?,?,?,?,?,?)', 'ssssssssii', array_merge($values, [(int)$userId]));
        }
        return $date;
    }

    function mycal_delete($conn, $userId, $id) {
        $st = mycal_run($conn, 'DELETE FROM my_calendar_events WHERE id=? AND user_id=?', 'ii', [(int)$id, (int)$userId]);
        return mysqli_stmt_affected_rows($st) > 0;
    }

    function mycal_lead(DateTimeImmutable $start, DateTimeImmutable $now) {
        $min = (int)ceil(($start->getTimestamp() - $now->getTimestamp()) / 60);
        if ($min <= 0) return 'now';
        if ($min < 60) return 'in ' . $min . ' minute' . ($min === 1 ? '' : 's');
        if ($start->format('Y-m-d') !== $now->format('Y-m-d')) {
            $days = $now->setTime(0, 0)->diff($start->setTime(0, 0))->days;
            return $days === 1 ? 'tomorrow' : 'in ' . $days . ' days';
        }
        $rest = $min % 60;
        return 'in ' . intdiv($min, 60) . ' hour' . ($min >= 120 ? 's' : '') . ($rest ? ' ' . $rest . ' min' : '');
    }

    /* Bell + push items due at $now. 'extra' keys each occurrence, so a reminder is pushed once. */
    function mycal_due(array $events, DateTimeImmutable $now) {
        $out = [];
        $today = $now->format('Y-m-d');
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        // Look as far ahead as the longest reminder, never less than a day.
        $ahead = max(array_merge([1440], array_map('intval', array_column($events, 'remind_minutes'))));
        $days = mycal_occurrences($events, $today, $now->modify('+' . (int)ceil($ahead / 1440) . ' days')->format('Y-m-d'));
        $seen = []; // one reminder per event, the nearest: a long lead on a daily series would otherwise list every day
        foreach ($days as $date => $list) {
            foreach ($list as $e) {
                if ($e['remind_minutes'] === null || isset($seen[$e['id']])) continue;
                $start = new DateTimeImmutable($date . ' ' . $e['start_time'], mycal_zone());
                $from = $start->modify('-' . (int)$e['remind_minutes'] . ' minutes');
                if ($now < $from || $now > $start) continue;
                $seen[$e['id']] = true;
                $out[] = [
                    'id' => (int)$e['id'], 'ref' => (string)$e['title'], 'kind' => 'MYCAL_REMIND', 'status' => $date,
                    'title' => $e['title'] . " \u{00B7} " . mycal_lead($start, $now),
                    'message' => implode(" \u{00B7} ", array_filter([$date > $tomorrow ? mycal_day($date)->format('M j') : '', mycal_range($e), (string)$e['location']], 'strlen')),
                    'url' => 'my_calendar.php?d=' . $date . '&event=' . (int)$e['id'],
                    // Never older than the event: a long lead added today must not read "80d" and sink in the bell.
                    'at' => max($from->format('Y-m-d H:i:s'), (string)($e['created_at'] ?? '')), 'extra' => substr($e['start_time'], 0, 5) . '|' . (int)$e['remind_minutes'],
                ];
            }
        }
        // 8:00 AM agenda, only for a day that already had a meeting on the calendar at 8:00.
        $eight = $today . ' 08:00:00';
        $list = $days[$today] ?? [];
        $known = array_filter($list, function ($e) use ($eight) { return (string)$e['created_at'] < $eight; });
        if ($known && $now->format('Y-m-d H:i:s') >= $eight) {
            $count = count($list);
            $lines = array_map(function ($e) { return mycal_clock($e['start_time']) . ' ' . $e['title']; }, array_slice($list, 0, 2));
            if ($count > 2) $lines[] = '+' . ($count - 2) . ' more';
            $out[] = [
                'id' => (int)str_replace('-', '', $today), 'ref' => 'TODAY', 'kind' => 'MYCAL_AGENDA', 'status' => $today,
                'title' => "Today's agenda \u{00B7} " . $count . ' meeting' . ($count === 1 ? '' : 's'),
                'message' => implode("\n", $lines),
                'url' => 'my_calendar.php?d=' . $today . '&go=1',
                'at' => $eight, 'extra' => '',
            ];
        }
        return $out;
    }

    /* "Today's Agenda" card on Home; '' for everyone else or before the table exists. Styles: assets/my_calendar.css. */
    function mycal_home_card($conn, $userId) {
        if (!mycal_allowed() || !mycal_ready($conn)) return '';
        $today = mycal_now()->format('Y-m-d');
        $list = mycal_occurrences(mycal_events($conn, $userId), $today, $today)[$today] ?? [];
        $count = count($list);
        $h = '<link rel="stylesheet" href="assets/my_calendar.css?v=2.1080"><section class="mc-home" aria-labelledby="mcHomeTitle">'
            . '<div class="mc-home-head"><div><h2 id="mcHomeTitle">Today\'s Agenda</h2><p>' . mycal_h(mycal_day($today)->format('l, F j')) . " \u{00B7} " . $count . ' meeting' . ($count === 1 ? '' : 's') . '</p></div>'
            . '<a class="mc-home-open" href="my_calendar.php">Open My Calendar</a></div>';
        if (!$count) return $h . '<p class="mc-home-empty">No meetings today.</p></section>';
        $h .= '<ul>';
        foreach (array_slice($list, 0, 20) as $e) {
            $h .= '<li><span class="mc-home-time">' . mycal_h(mycal_range($e)) . '</span><b>' . mycal_h($e['title']) . '</b><span class="mc-home-place">' . mycal_h($e['location']) . '</span></li>';
        }
        $h .= '</ul>';
        if ($count > 20) $h .= '<p class="mc-home-empty"><a href="my_calendar.php?d=' . $today . '">' . ($count - 20) . ' more in My Calendar</a></p>';
        return $h . '</section>';
    }
}
