<?php
/* V2.1080: My Calendar, the personal meeting calendar of the Manpower Planning Manager (mockup MC-1 to MC-4).
 * Server rendered: month / week / agenda, day panel and form are plain GET links. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/my_calendar.php';

ordesk_require_login();
if (!mycal_allowed()) ordesk_forbidden('My Calendar is a personal calendar for the Manpower Planning Manager.');
require_csrf_for_post();

$userId = (int)($_SESSION['user_id'] ?? 0);
$get = function ($k) { return is_string($_GET[$k] ?? null) ? $_GET[$k] : ''; };
$view = in_array($get('view'), ['week', 'agenda'], true) ? $get('view') : 'month';
$today = mycal_now()->format('Y-m-d');
$sel = mycal_date($get('d'));
$month = mycal_date($get('m') . '-01') !== '' ? $get('m') : substr($sel !== '' ? $sel : $today, 0, 7);
$ready = mycal_ready($conn);
$error = '';

$url = function (array $p) use ($view, $month) {
    $p += ['view' => $view, 'm' => $month];
    return 'my_calendar.php?' . http_build_query(array_filter($p, function ($v) { return $v !== null && $v !== ''; }));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'delete') {
            if (!mycal_delete($conn, $userId, $id)) throw new RuntimeException('That event no longer exists.');
            $_SESSION['mycal_flash'] = 'Event deleted.';
            header('Location: ' . $url(['d' => $sel, 'go' => 1]));
            exit;
        }
        if ($action === 'save') {
            $date = mycal_save($conn, $userId, $_POST, $id);
            $_SESSION['mycal_flash'] = 'Event saved.';
            header('Location: ' . $url(['m' => substr($date, 0, 7), 'd' => $date, 'go' => 1]));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to save right now. Please try again.';
        if (!($e instanceof RuntimeException)) error_log('ORDESK My Calendar: ' . $e->getMessage());
    }
}
$flash = (string)($_SESSION['mycal_flash'] ?? '');
unset($_SESSION['mycal_flash']);

$events = $ready ? mycal_events($conn, $userId) : [];
$byId = array_column($events, null, 'id');

/* Form: ?form=new, ?edit=<id>, or a failed save (keeps what was typed). */
$form = null;
$editId = 0;
if ($error !== '' && ($_POST['action'] ?? '') === 'save') {
    $editId = (int)($_POST['id'] ?? 0);
    $form = array_map(function ($v) { return is_string($v) ? $v : ''; }, $_POST);
} elseif (isset($byId[(int)$get('edit')])) {
    $editId = (int)$get('edit');
    $form = $byId[$editId]; // the series start date, never the clicked occurrence
} elseif ($get('form') === 'new') {
    $form = ['event_date' => $sel !== '' ? $sel : $today, 'start_time' => '09:00', 'end_time' => '10:00', 'repeat_rule' => 'NONE', 'remind_minutes' => '10'];
}

$first = mycal_day($month . '-01');
$title = $first->format('F Y');
$prev = $url(['m' => $first->modify('-1 month')->format('Y-m'), 'd' => null]);
$next = $url(['m' => $first->modify('+1 month')->format('Y-m'), 'd' => null]);
$rangeFrom = $first->format('Y-m-d');
$rangeTo = $first->format('Y-m-t');
if ($view === 'week') {
    $anchor = mycal_day($sel !== '' ? $sel : ($month === substr($today, 0, 7) ? $today : $month . '-01'));
    $start = $anchor->modify('-' . $anchor->format('w') . ' days');
    $title = 'Week of ' . $start->format('M j, Y');
    $rangeFrom = $start->format('Y-m-d');
    $rangeTo = $start->modify('+6 days')->format('Y-m-d');
    $p = $anchor->modify('-7 days');
    $n = $anchor->modify('+7 days');
    $prev = $url(['m' => $p->format('Y-m'), 'd' => $p->format('Y-m-d')]);
    $next = $url(['m' => $n->format('Y-m'), 'd' => $n->format('Y-m-d')]);
}
$inRange = mycal_occurrences($events, $rangeFrom, $rangeTo);
$dayList = function ($date) use ($events) { return mycal_occurrences($events, $date, $date)[$date] ?? []; };
$chip = function (array $e) { return mycal_clock($e['start_time'], false) . ' ' . $e['title']; };

/* One event card of the right rail; $actions adds Edit / Delete (whole series). */
$card = function (array $e, $date, $actions) use ($url) {
    $h = '<article class="mc-card' . ($actions ? ' mc-card-actions' : '') . '"><b class="mc-time">' . mycal_h(mycal_range($e)) . '</b><b class="mc-title">' . mycal_h($e['title']) . '</b><span class="mc-meta">' . mycal_h(mycal_meta($e)) . '</span>';
    if ($actions) {
        $series = ($e['repeat_rule'] ?? 'NONE') !== 'NONE';
        $h .= '<div class="mc-actions"><a class="btn sm" href="' . mycal_h($url(['d' => $date, 'edit' => $e['id']])) . '">Edit</a>'
            . '<details class="mc-del"><summary class="btn sm">Delete</summary><form method="post" action="' . mycal_h($url(['d' => $date])) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$e['id'] . '">'
            . '<p>' . ($series ? 'Delete this repeating event on every date?' : 'Delete this event?') . ' This cannot be undone.</p>'
            . '<button class="btn sm mc-danger" type="submit">Delete permanently</button></form></details></div>';
    }
    return $h . '</article>';
};
$val = function ($k) use (&$form) { return mycal_h($form[$k] ?? ''); };
/* Messages sit inside the panel the phone scrolls to; printed once. */
$notices = function () use (&$flash, &$error) {
    if ($flash !== '') echo '<div class="alert success" role="status">' . mycal_h($flash) . '</div>';
    if ($error !== '') echo '<div class="alert error" role="alert">' . mycal_h($error) . '</div>';
    $flash = $error = '';
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Calendar | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<link rel="stylesheet" href="assets/audit_calendar.css?v=2.1065">
<link rel="stylesheet" href="assets/my_calendar.css?v=2.1080">
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
<div class="mk mycal">
    <header class="hero">
        <div>
            <h1>My Calendar</h1>
            <p>Your meetings and agenda for the day. Personal to your account.</p>
            <?php if ($ready): ?><a class="btn primary mc-add" href="<?php echo mycal_h($url(['d' => $sel, 'form' => 'new'])); ?>">+ Add event</a><?php endif; ?>
        </div>
    </header>
    <?php if (($form === null || !$ready) && $sel === '') $notices(); ?>
    <?php if (!$ready): ?><div class="alert error" role="alert">My Calendar is not set up yet. Ask the System Administrator to finish the update.</div><?php endif; ?>

    <div class="cal-layout">
        <div class="panel">
            <div class="toolbar">
                <div class="row">
                    <a class="btn sm" href="<?php echo mycal_h($prev); ?>" aria-label="Previous">&lsaquo;</a>
                    <h2><?php echo mycal_h($title); ?></h2>
                    <a class="btn sm" href="<?php echo mycal_h($next); ?>" aria-label="Next">&rsaquo;</a>
                    <a class="btn sm" href="<?php echo mycal_h($url(['m' => substr($today, 0, 7), 'd' => $view === 'week' ? $today : null])); ?>">Today</a>
                </div>
                <nav class="seg" aria-label="Calendar view">
                    <?php foreach (['month' => 'Month', 'week' => 'Week', 'agenda' => 'Agenda'] as $k => $label): ?>
                        <a href="<?php echo mycal_h($url(['view' => $k, 'd' => $sel])); ?>"<?php echo $k === $view ? ' class="on" aria-current="page"' : ''; ?>><?php echo $label; ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>

            <?php if ($view === 'month'): ?>
            <div class="month2">
                <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?><div class="dow2"><?php echo $dow; ?></div><?php endforeach; ?>
                <?php for ($i = 0; $i < (int)$first->format('w'); $i++): ?><div class="day2 out" aria-hidden="true"></div><?php endfor; ?>
                <?php for ($day = 1; $day <= (int)$first->format('t'); $day++):
                    $date = sprintf('%s-%02d', $month, $day);
                    $list = $inRange[$date] ?? [];
                    $count = count($list);
                    $weekend = in_array((int)mycal_day($date)->format('w'), [0, 6], true); ?>
                    <a class="day2<?php echo $weekend ? ' we' : ''; ?><?php echo $date === $today ? ' tod' : ''; ?>" href="<?php echo mycal_h($url(['d' => $date, 'go' => 1])); ?>" aria-label="<?php echo mycal_h(mycal_day($date)->format('F j') . ', ' . $count . ' event' . ($count === 1 ? '' : 's')); ?>"<?php echo $date === $sel ? ' aria-current="date"' : ''; ?>>
                        <span class="dh"><span class="dnum"><?php echo $day; ?></span></span>
                        <?php if ($count): ?><span class="mc-count"><?php echo $count . ' event' . ($count === 1 ? '' : 's'); ?></span><?php endif; ?>
                        <?php foreach (array_slice($list, 0, 2) as $e): ?><span class="ev" style="--c:#1767d5"><span class="b"><?php echo mycal_h($chip($e)); ?></span></span><?php endforeach; ?>
                        <?php if ($count > 2): ?><span class="more">+<?php echo $count - 2; ?> more</span><?php endif; ?>
                    </a>
                <?php endfor; ?>
            </div>
            <?php elseif ($view === 'week'): ?>
            <div class="week">
                <?php for ($i = 0; $i < 7; $i++):
                    $d = mycal_day($rangeFrom)->modify('+' . $i . ' days');
                    $date = $d->format('Y-m-d');
                    $list = $inRange[$date] ?? []; ?>
                    <div class="wcol<?php echo $date === $today ? ' tod' : ''; ?>">
                        <h4><?php echo $d->format('D'); ?> <b><?php echo $d->format('j'); ?></b></h4>
                        <?php foreach (array_slice($list, 0, 20) as $e): ?><a class="ev" style="--c:#1767d5" href="<?php echo mycal_h($url(['m' => substr($date, 0, 7), 'd' => $date, 'go' => 1])); ?>"><span class="b"><?php echo mycal_h($chip($e)); ?></span></a><?php endforeach; ?>
                        <?php if (!$list): ?><small class="mc-none">No events</small><?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <?php else:
                $flat = [];
                foreach ($inRange as $date => $list) foreach ($list as $e) $flat[] = [$date, $e];
                $pages = max(1, (int)ceil(count($flat) / 20));
                $page = min($pages, max(1, (int)$get('p')));
                $grouped = [];
                foreach (array_slice($flat, ($page - 1) * 20, 20) as [$date, $e]) $grouped[$date][] = $e; ?>
            <div class="agenda">
                <?php foreach ($grouped as $date => $list): $d = mycal_day($date); ?>
                    <div class="ag-day">
                        <div class="d"><?php echo $d->format('j'); ?><small><?php echo $d->format('D') . ($date === $today ? " \u{00B7} today" : ''); ?></small></div>
                        <div class="ag-items"><?php foreach ($list as $e) echo $card($e, $date, true); ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$flat): ?><p class="note">No events in <?php echo mycal_h($title); ?>.</p><?php endif; ?>
                <?php if ($pages > 1): ?>
                    <div class="mc-pages">
                        <?php if ($page > 1): ?><a class="btn sm" href="<?php echo mycal_h($url(['p' => $page - 1])); ?>">Previous</a><?php endif; ?>
                        <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
                        <?php if ($page < $pages): ?><a class="btn sm" href="<?php echo mycal_h($url(['p' => $page + 1])); ?>">Next</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <aside class="rail">
            <?php if ($form !== null && $ready): ?>
            <section class="panel mc-form" id="mcForm">
                <h3><?php echo $editId ? 'Edit event' : 'New event'; ?></h3>
                <?php $notices(); ?>
                <form method="post" action="<?php echo mycal_h($url(['d' => $sel])); ?>">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo $editId; ?>">
                    <label>Title<input name="title" maxlength="160" required autofocus value="<?php echo $val('title'); ?>"></label>
                    <label>Date<input type="date" name="event_date" min="2000-01-01" max="2100-12-31" required value="<?php echo $val('event_date'); ?>"></label>
                    <div class="mc-times">
                        <label>Starts<input type="time" name="start_time" required value="<?php echo mycal_h(substr((string)($form['start_time'] ?? ''), 0, 5)); ?>"></label>
                        <label>Ends<input type="time" name="end_time" required value="<?php echo mycal_h(substr((string)($form['end_time'] ?? ''), 0, 5)); ?>"></label>
                    </div>
                    <label>Location or link<input name="location" maxlength="255" value="<?php echo $val('location'); ?>"></label>
                    <label>Agenda / notes<textarea name="notes" rows="3" maxlength="4000"><?php echo $val('notes'); ?></textarea></label>
                    <label>Repeat<select name="repeat_rule"><?php foreach (mycal_repeats() as $k => $label): ?><option value="<?php echo $k; ?>"<?php echo ($form['repeat_rule'] ?? 'NONE') === $k ? ' selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label>
                    <label>Repeat until (optional)<input type="date" name="repeat_until" max="2100-12-31" value="<?php echo $val('repeat_until'); ?>"></label>
                    <label>Remind me<select name="remind_minutes"><?php foreach (mycal_reminders() as $k => $label): ?><option value="<?php echo $k; ?>"<?php echo (string)($form['remind_minutes'] ?? '') === (string)$k ? ' selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label>
                    <?php if ($editId && ($byId[$editId]['repeat_rule'] ?? 'NONE') !== 'NONE'): ?><p class="sub">Changes apply to every date in this series.</p><?php endif; ?>
                    <div class="mc-actions"><button class="btn primary" type="submit">Save event</button><a class="btn" href="<?php echo mycal_h($url(['d' => $sel, 'go' => 1])); ?>">Cancel</a></div>
                </form>
            </section>
            <?php else: ?>
                <?php $todayList = $dayList($today); $todaySel = $sel === $today; ?>
                <section class="panel"<?php echo $todaySel ? ' id="mcDay"' : ''; ?>>
                    <h3>Today &middot; <?php echo mycal_day($today)->format('M j'); ?></h3>
                    <?php if ($todaySel) $notices(); ?>
                    <div class="sub">Your agenda today</div>
                    <?php foreach (array_slice($todayList, 0, 20) as $e) echo $card($e, $today, $todaySel); ?>
                    <?php if (!$todayList): ?><p class="note">No meetings today.</p><?php endif; ?>
                    <?php if ($todaySel): ?><a class="btn primary sm" href="<?php echo mycal_h($url(['d' => $sel, 'form' => 'new'])); ?>">+ Add event</a><?php endif; ?>
                </section>
                <?php if ($sel !== '' && !$todaySel): $list = $dayList($sel); ?>
                <section class="panel" id="mcDay">
                    <h3><?php echo mycal_day($sel)->format('D, M j'); ?></h3>
                    <?php $notices(); ?>
                    <?php foreach (array_slice($list, 0, 20) as $e) echo $card($e, $sel, true); ?>
                    <?php if (!$list): ?><p class="note">No meetings on this day.</p><?php endif; ?>
                    <a class="btn primary sm" href="<?php echo mycal_h($url(['d' => $sel, 'form' => 'new'])); ?>">+ Add event</a>
                </section>
                <?php endif; ?>
            <?php endif; ?>
            <div class="panel">
                <div class="mini">
                    <?php foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $dow): ?><span class="h"><?php echo $dow; ?></span><?php endforeach; ?>
                    <?php for ($i = 0; $i < (int)$first->format('w'); $i++): ?><span></span><?php endfor; ?>
                    <?php for ($day = 1; $day <= (int)$first->format('t'); $day++): $date = sprintf('%s-%02d', $month, $day); ?>
                        <a href="<?php echo mycal_h($url(['d' => $date, 'go' => 1])); ?>"<?php echo $date === $today ? ' class="tdy"' : ''; ?> aria-label="<?php echo mycal_h(mycal_day($date)->format('F j')); ?>"><?php echo $day; ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        </aside>
    </div>
</div>
</div>
<script>
/* Phones stack the panels, so bring the form or the tapped day into view. No #fragment in the links: it would cancel autofocus. */
(function () {
    var el = document.getElementById('mcForm') || (/[?&](go|event)=/.test(location.search) && document.getElementById('mcDay'));
    if (el && window.matchMedia('(max-width:900px)').matches) el.scrollIntoView();
})();
</script>
</body>
</html>
