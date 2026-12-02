<?php
/* V2.956 Accounting Phase 2 F: recurring Accounting tasks + checklist/calendar. ap_ helpers are reused (rows/exec/actor/handlers).
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic. Dates use Asia/Manila. */
require_once __DIR__ . '/accounting_payments.php';

function acal_categories() { return ['Tax filing', 'Payroll', 'Remittance', 'Closing', 'Daily', 'Other']; }
function acal_frequencies() { return ['DAILY', 'WEEKLY', 'MONTHLY', 'QUARTERLY', 'YEARLY', 'ONCE']; }

function acal_ready($conn) {
    foreach (['acc_tasks', 'acc_task_runs'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return false;
    }
    return true;
}

function acal_today() { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d'); }

/** ap_actor() plus can_edit (Admin or the Accounting manager). CEO is view only, so never can_edit. */
function acal_actor() {
    $a = ap_actor();
    $a['can_edit'] = !$a['is_ceo'] && ($a['is_admin'] || $a['is_acc_manager']);
    return $a;
}

function acal_date($raw, $msg) {
    $s = trim((string)$raw);
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) throw new InvalidArgumentException($msg);
    return $s;
}

/** Does $task (row) fall due on $d (DateTimeImmutable)? */
function acal_due_on(array $t, DateTimeImmutable $d) {
    $ds = $d->format('Y-m-d');
    if ($ds < $t['start_date'] || (!empty($t['end_date']) && $ds > $t['end_date'])) return false;
    $day = (int)$d->format('j');
    $month = (int)$d->format('n');
    $rd = (int)$t['rule_day'];
    $rm = (int)$t['rule_month'];
    $clamped = $day === min($rd, (int)$d->format('t'));
    switch ($t['frequency']) {
        case 'DAILY': return (int)$d->format('N') <= 5;
        case 'WEEKLY': return (int)$d->format('N') === $rd;
        case 'MONTHLY': return $clamped;
        case 'QUARTERLY': return ($month - 1) % 3 + 1 === $rm && $clamped;
        case 'YEARLY': return $month === $rm && $clamped;
        case 'ONCE': return $ds === $t['start_date'];
    }
    return false;
}

/** Idempotent: INSERT IGNORE on UNIQUE(task_id,due_date). Range is inclusive, max 62 days. */
function acal_generate($conn, $from, $to) {
    $from = acal_date($from, 'Enter a valid start date.');
    $to = acal_date($to, 'Enter a valid end date.');
    $tz = new DateTimeZone('Asia/Manila');
    $d = new DateTimeImmutable($from, $tz);
    $end = new DateTimeImmutable($to, $tz);
    if ($end < $d || $d->diff($end)->days > 62) throw new InvalidArgumentException('Choose a date range of up to 62 days.');
    $tasks = ap_rows($conn, 'SELECT id,frequency,rule_day,rule_month,start_date,end_date FROM acc_tasks WHERE active=1 AND start_date<=? AND (end_date IS NULL OR end_date>=?)', 'ss', $to, $from);
    for (; $d <= $end; $d = $d->modify('+1 day')) {
        foreach ($tasks as $t) {
            if (acal_due_on($t, $d)) ap_exec($conn, "INSERT IGNORE INTO acc_task_runs (task_id,due_date,status) VALUES (?,?,'OPEN')", 'is', (int)$t['id'], $d->format('Y-m-d'));
        }
    }
}

/** Runs in range with task + people names. Inactive tasks keep DONE/SKIPPED history only. */
function acal_runs($conn, $from, $to) {
    $from = acal_date($from, 'Enter a valid start date.');
    $to = acal_date($to, 'Enter a valid end date.');
    return ap_rows($conn,
        "SELECT r.*, t.title, t.category, t.frequency, t.assignee_id, u.full_name AS assignee_name, d.full_name AS done_by_name
         FROM acc_task_runs r JOIN acc_tasks t ON t.id=r.task_id
         LEFT JOIN users u ON u.id=t.assignee_id LEFT JOIN users d ON d.id=r.done_by
         WHERE r.due_date BETWEEN ? AND ? AND (t.active=1 OR r.status<>'OPEN') ORDER BY r.due_date, t.title",
        'ss', $from, $to);
}

function acal_tasks($conn) {
    return ap_rows($conn, 'SELECT t.*, u.full_name AS assignee_name FROM acc_tasks t LEFT JOIN users u ON u.id=t.assignee_id ORDER BY t.active DESC, t.title');
}

function acal_require_edit(array $a) {
    if (empty($a['can_edit'])) throw new InvalidArgumentException('Only the Accounting manager can manage tasks.');
}

/** Create ($in['id'] empty) or update. Returns the task id. DONE/SKIPPED runs are never touched. */
function acal_save_task($conn, array $a, array $in) {
    acal_require_edit($a);
    $title = trim((string)($in['title'] ?? ''));
    if ($title === '' || mb_strlen($title) > 160) throw new InvalidArgumentException('Enter a task title (up to 160 characters).');
    $category = (string)($in['category'] ?? '');
    if (!in_array($category, acal_categories(), true)) throw new InvalidArgumentException('Choose a category.');
    $freq = (string)($in['frequency'] ?? '');
    if (!in_array($freq, acal_frequencies(), true)) throw new InvalidArgumentException('Choose a frequency.');

    $day = trim((string)($in['rule_day'] ?? ''));
    $month = trim((string)($in['rule_month'] ?? ''));
    $day = ctype_digit($day) ? (int)$day : 0;
    $month = ctype_digit($month) ? (int)$month : 0;
    if ($freq === 'WEEKLY' && ($day < 1 || $day > 7)) throw new InvalidArgumentException('Choose the weekday.');
    if (in_array($freq, ['MONTHLY', 'QUARTERLY', 'YEARLY'], true) && ($day < 1 || $day > 31)) throw new InvalidArgumentException('Enter a day of the month from 1 to 31.');
    if ($freq === 'QUARTERLY' && ($month < 1 || $month > 3)) throw new InvalidArgumentException('Choose the month of the quarter (1 to 3).');
    if ($freq === 'YEARLY' && ($month < 1 || $month > 12)) throw new InvalidArgumentException('Choose the month.');
    $ruleDay = in_array($freq, ['WEEKLY', 'MONTHLY', 'QUARTERLY', 'YEARLY'], true) ? $day : null;
    $ruleMonth = in_array($freq, ['QUARTERLY', 'YEARLY'], true) ? $month : null;

    $start = trim((string)($in['start_date'] ?? ''));
    $start = $start === '' ? acal_today() : acal_date($start, 'Enter a valid start date.');
    $end = trim((string)($in['end_date'] ?? ''));
    $end = $end === '' ? null : acal_date($end, 'Enter a valid end date.');
    if ($end !== null && $end < $start) throw new InvalidArgumentException('The end date cannot be before the start date.');

    $assignee = (int)($in['assignee_id'] ?? 0);
    if ($assignee > 0 && !in_array($assignee, array_map('intval', array_column(ap_handlers($conn), 'id')), true)) throw new InvalidArgumentException('Choose an Accounting user as the assignee.');
    $assignee = $assignee > 0 ? $assignee : null;

    $id = (int)($in['id'] ?? 0);
    mysqli_begin_transaction($conn);
    try {
        if ($id > 0) {
            if (!ap_rows($conn, 'SELECT id FROM acc_tasks WHERE id=? LIMIT 1', 'i', $id)) throw new InvalidArgumentException('Task not found.');
            ap_exec($conn, 'UPDATE acc_tasks SET title=?,category=?,frequency=?,rule_day=?,rule_month=?,start_date=?,end_date=?,assignee_id=? WHERE id=?',
                'sssiissii', $title, $category, $freq, $ruleDay, $ruleMonth, $start, $end, $assignee, $id);
            // Open future runs may follow the old rule; the page regenerates them from the new one.
            ap_exec($conn, "DELETE FROM acc_task_runs WHERE task_id=? AND status='OPEN' AND due_date>=?", 'is', $id, acal_today());
        } else {
            ap_exec($conn, 'INSERT INTO acc_tasks (title,category,frequency,rule_day,rule_month,start_date,end_date,assignee_id,active,created_by) VALUES (?,?,?,?,?,?,?,?,1,?)',
                'sssiissii', $title, $category, $freq, $ruleDay, $ruleMonth, $start, $end, $assignee, (int)$a['user_id']);
            $id = (int)mysqli_insert_id($conn);
        }
        mysqli_commit($conn);
        return $id;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        if ($e instanceof InvalidArgumentException) throw $e;
        error_log('Accounting calendar: ' . $e->getMessage());
        throw new RuntimeException('The task could not be saved. Please try again.');
    }
}

function acal_toggle_task($conn, array $a, $id, $active) {
    acal_require_edit($a);
    ap_exec($conn, 'UPDATE acc_tasks SET active=? WHERE id=?', 'ii', $active ? 1 : 0, (int)$id);
}

function acal_close($conn, array $a, $runId, $status, $remark) {
    if (!empty($a['is_ceo'])) throw new InvalidArgumentException('You cannot update this task.');
    $remark = trim((string)$remark);
    if ($status === 'SKIPPED' && $remark === '') throw new InvalidArgumentException('Add a remark to skip this task.');
    if (mb_strlen($remark) > 500) throw new InvalidArgumentException('Remark is too long (500 characters max).');
    $run = ap_rows($conn, 'SELECT r.id, t.assignee_id FROM acc_task_runs r JOIN acc_tasks t ON t.id=r.task_id WHERE r.id=? LIMIT 1', 'i', (int)$runId)[0] ?? null;
    if (!$run) throw new InvalidArgumentException('Task not found.');
    if ((int)$run['assignee_id'] !== (int)$a['user_id'] && empty($a['is_acc']) && empty($a['is_admin'])) throw new InvalidArgumentException('You cannot update this task.');
    $n = ap_exec($conn, "UPDATE acc_task_runs SET status=?,done_by=?,done_at=NOW(),remarks=? WHERE id=? AND status='OPEN'",
        'sisi', $status, (int)$a['user_id'], $remark === '' ? null : $remark, (int)$runId);
    if ($n < 1) throw new InvalidArgumentException('This task was already updated.');
}

function acal_done($conn, array $a, $runId, $remark) { acal_close($conn, $a, $runId, 'DONE', $remark); }
function acal_skip($conn, array $a, $runId, $remark) { acal_close($conn, $a, $runId, 'SKIPPED', $remark); }
