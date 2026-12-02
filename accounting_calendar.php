<?php
/* V2.956 Accounting Phase 2 F: recurring accounting checklist + month calendar. Rules live in helpers/accounting_calendar.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/accounting_payments.php";
require_once __DIR__ . "/helpers/accounting_calendar.php";

ordesk_require_login();
ordesk_require_module_access("ACCOUNTING_CALENDAR");
$actor = acal_actor();
$canEdit = !empty($actor["can_edit"]);
$canAct = empty($actor["is_ceo"]); // Done/Skip: Accounting staff + manager + admin (acal_close enforces); CEO is read only

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function acx_flash($type, $msg) { $_SESSION["acc_cal_" . $type] = $msg; }
function acx_take($type) { $k = "acc_cal_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function acx_who($r) { return trim((string)($r["assignee_name"] ?? "")); }
function acx_freq($f) { return ["DAILY" => "Daily (weekdays)", "WEEKLY" => "Weekly", "MONTHLY" => "Monthly", "QUARTERLY" => "Quarterly", "YEARLY" => "Yearly", "ONCE" => "One time"][strtoupper((string)$f)] ?? (string)$f; }
function acx_chip($r, $today) {
    $s = strtoupper((string)$r["status"]);
    if ($s === "DONE") return '<span class="ap-chip ap-chip-green">Done</span>';
    if ($s === "SKIPPED") return '<span class="ap-chip ap-chip-gray">Skipped</span>';
    $days = (int)floor((strtotime($today) - strtotime((string)$r["due_date"])) / 86400);
    return $days > 0 ? '<span class="ap-chip ap-chip-red">Overdue ' . $days . ' day' . ($days === 1 ? "" : "s") . '</span>' : '<span class="ap-chip ap-chip-blue">Open</span>';
}
function acx_url($view, $m = "", $extra = "") { return "accounting_calendar.php?view=" . $view . ($m !== "" ? "&m=" . $m : "") . $extra; }

$today = date("Y-m-d");
$view = (string)($_GET["view"] ?? "checklist");
if (!in_array($view, ["checklist", "month", "tasks"], true) || ($view === "tasks" && !$canEdit)) $view = "checklist";
$m = (string)($_GET["m"] ?? date("Y-m"));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) $m = date("Y-m");
$ready = acal_ready($conn);

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $pv = in_array($_POST["view"] ?? "", ["checklist", "month", "tasks"], true) ? $_POST["view"] : "checklist";
    $pm = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', is_string($_POST["m"] ?? null) ? $_POST["m"] : "") ? $_POST["m"] : date("Y-m");
    $back = acx_url($pv, $pm);
    try {
        if ($action === "done") { acal_done($conn, $actor, intval($_POST["run_id"] ?? 0), is_string($_POST["remarks"] ?? null) ? $_POST["remarks"] : ""); acx_flash("success", "Task marked as done."); }
        elseif ($action === "skip") { acal_skip($conn, $actor, intval($_POST["run_id"] ?? 0), is_string($_POST["remarks"] ?? null) ? $_POST["remarks"] : ""); acx_flash("success", "Task skipped."); }
        elseif ($action === "toggle") { $on = !empty($_POST["on"]); acal_toggle_task($conn, $actor, intval($_POST["task_id"] ?? 0), $on); acx_flash("success", $on ? "Task activated." : "Task deactivated."); }
        elseif ($action === "save_task") { acal_save_task($conn, $actor, $_POST); acx_flash("success", "Task saved."); }
        else throw new InvalidArgumentException("Unknown action.");
    } catch (Throwable $e) {
        error_log("accounting_calendar POST: " . $e->getMessage());
        acx_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "save_task") { $_SESSION["acc_cal_old"] = array_diff_key($_POST, ["csrf_token" => 1]); $back = acx_url("tasks", $pm, "&edit=" . (intval($_POST["id"] ?? 0) ?: "new")); }
    }
    header("Location: " . $back);
    exit;
}

$runs = []; $tasks = []; $handlers = []; $loadError = "";
$from = $to = "";
if ($ready) {
    try {
        if ($view === "month") {
            $from = $m . "-01"; $to = date("Y-m-t", strtotime($from));
        } else {
            $from = date("Y-m-d", strtotime("-30 days")); $to = date("Y-m-d", strtotime("sunday this week")); // 30-day overdue window, ends Sunday
            if ($to < $today) $to = $today;
        }
        if ($view !== "tasks") { acal_generate($conn, $from, $to); $runs = acal_runs($conn, $from, $to); }
        else { $tasks = acal_tasks($conn); $handlers = ap_handlers($conn); }
    } catch (Throwable $e) {
        error_log("accounting_calendar load: " . $e->getMessage());
        $loadError = $e instanceof InvalidArgumentException ? $e->getMessage() : "Could not load the calendar. Please reload the page.";
    }
}
$old = $_SESSION["acc_cal_old"] ?? [];
unset($_SESSION["acc_cal_old"]);
$success = acx_take("success");
$error = acx_take("error");

/* checklist groups */
$groups = ["Overdue" => [], "Today" => [], "This week" => []];
foreach ($runs as $r) {
    $d = (string)$r["due_date"]; $open = strtoupper((string)$r["status"]) === "OPEN";
    if ($d < $today) { if ($open) $groups["Overdue"][] = $r; }
    elseif ($d === $today) $groups["Today"][] = $r;
    else $groups["This week"][] = $r;
}
/* month grid */
$byDay = [];
foreach ($runs as $r) $byDay[(string)$r["due_date"]][] = $r;
$openId = intval($_GET["open"] ?? 0);
$openRun = null;
if ($openId) foreach ($runs as $r) if ((int)$r["id"] === $openId) $openRun = $r;
$prevM = date("Y-m", strtotime($m . "-01 -1 month")); $nextM = date("Y-m", strtotime($m . "-01 +1 month"));
$firstDow = (int)date("N", strtotime($m . "-01")); $daysIn = (int)date("t", strtotime($m . "-01"));
/* task form */
$editParam = (string)($_GET["edit"] ?? "");
$editTask = null;
if ($view === "tasks" && $editParam !== "") {
    $editTask = $old ?: [];
    if (!$old && $editParam !== "new") foreach ($tasks as $t) if ((int)$t["id"] === (int)$editParam) $editTask = $t;
}
$cats = acal_categories();

function acx_actions($r, $canAct, $view, $m) {
    if (!$canAct || strtoupper((string)$r["status"]) !== "OPEN") return "";
    $id = intval($r["id"]);
    return '<form method="post" class="acal-act">' . csrf_field() . '<input type="hidden" name="run_id" value="' . $id . '"><input type="hidden" name="view" value="' . h($view) . '"><input type="hidden" name="m" value="' . h($m) . '">'
        . '<label class="acal-sr" for="rm' . $id . '">Remark</label><input id="rm' . $id . '" type="text" name="remarks" maxlength="500" placeholder="Remark (required to skip)">'
        . '<button class="btn btn-primary" type="submit" name="action" value="done">Done</button><button class="btn btn-light" type="submit" name="action" value="skip">Skip</button></form>';
}
function acx_meta($r) {
    $bits = array_filter([(string)($r["category"] ?? ""), acx_freq($r["frequency"] ?? ""), acx_who($r)], fn($x) => $x !== "");
    return h(implode(" - ", $bits));
}
function acx_done_line($r) {
    $s = strtoupper((string)$r["status"]);
    if ($s === "OPEN") return "";
    $t = !empty($r["done_at"]) ? " " . date("M j, g:i A", strtotime((string)$r["done_at"])) : "";
    return '<p class="ap-muted">' . ($s === "DONE" ? "Done" : "Skipped") . h($t) . (trim((string)($r["remarks"] ?? "")) !== "" ? " - " . h($r["remarks"]) : "") . '</p>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Accounting Calendar | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/accounting_calendar.css?v=20261201">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page acal-page">
    <div class="card ap-head">
        <div>
            <h1>Accounting Calendar</h1>
            <p><?php echo $canEdit ? "Recurring accounting tasks: tick them off, skip with a reason, and manage the schedule." : "Read-only view of recurring accounting tasks and their status."; ?></p>
        </div>
        <nav class="ap-tabs" aria-label="Accounting Calendar views">
            <a class="btn <?php echo $view === "checklist" ? "ap-on" : "btn-light"; ?>" href="<?php echo h(acx_url("checklist")); ?>">Checklist</a>
            <a class="btn <?php echo $view === "month" ? "ap-on" : "btn-light"; ?>" href="<?php echo h(acx_url("month", $m)); ?>">Month</a>
            <?php if ($canEdit): ?><a class="btn <?php echo $view === "tasks" ? "ap-on" : "btn-light"; ?>" href="<?php echo h(acx_url("tasks")); ?>">Tasks</a><?php endif; ?>
        </nav>
    </div>

    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>Accounting calendar tables are not installed yet.</strong>Ask System Admin to import the Accounting Calendar migration, then reload this page.</div>

<?php elseif ($view === "checklist"): ?>
    <?php $any = count($groups["Overdue"]) + count($groups["Today"]) + count($groups["This week"]); ?>
    <?php if (!$any && $loadError === ""): ?><div class="card ap-empty"><strong>Nothing due this week.</strong>No open tasks are scheduled for today or the rest of this week.</div><?php endif; ?>
    <?php foreach ($groups as $label => $list): if (!$list && !($label === "Today" && $any)) continue; ?>
    <section class="card acal-group <?php echo $label === "Overdue" ? "acal-group-over" : ""; ?>" aria-labelledby="g-<?php echo h(strtolower(str_replace(" ", "", $label))); ?>">
        <h2 id="g-<?php echo h(strtolower(str_replace(" ", "", $label))); ?>"><?php echo h($label); ?> <span class="acal-count"><?php echo count($list); ?></span></h2>
        <?php if (!$list): ?><p class="ap-muted">Nothing due today.</p><?php endif; ?>
        <ul class="acal-list">
        <?php foreach ($list as $r): ?>
            <li class="acal-row">
                <div class="acal-main">
                    <strong class="acal-title"><?php echo h($r["title"]); ?></strong>
                    <span class="ap-muted"><?php echo acx_meta($r); ?> - due <?php echo h(date("D, M j", strtotime((string)$r["due_date"]))); ?></span>
                    <?php echo acx_done_line($r); ?>
                </div>
                <div class="acal-side"><?php echo acx_chip($r, $today); ?></div>
                <?php echo acx_actions($r, $canAct, "checklist", $m); ?>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php endforeach; ?>

<?php elseif ($view === "month"): ?>
    <div class="card acal-monthcard">
        <div class="acal-monthbar">
            <h2><?php echo h(date("F Y", strtotime($m . "-01"))); ?></h2>
            <div class="ap-actions">
                <a class="btn btn-light" href="<?php echo h(acx_url("month", $prevM)); ?>" aria-label="Previous month">&larr; Prev</a>
                <a class="btn btn-light" href="<?php echo h(acx_url("month", date("Y-m"))); ?>">This month</a>
                <a class="btn btn-light" href="<?php echo h(acx_url("month", $nextM)); ?>" aria-label="Next month">Next &rarr;</a>
            </div>
        </div>
        <?php if ($openRun): ?>
        <div class="acal-open" role="region" aria-label="Task details">
            <a class="ap-back" href="<?php echo h(acx_url("month", $m)); ?>">&larr; Back to month</a>
            <div class="ap-ctx-row"><h2><?php echo h($openRun["title"]); ?></h2><?php echo acx_chip($openRun, $today); ?></div>
            <p class="ap-muted"><?php echo acx_meta($openRun); ?> - due <?php echo h(date("D, M j, Y", strtotime((string)$openRun["due_date"]))); ?></p>
            <?php echo acx_done_line($openRun); ?>
            <?php echo acx_actions($openRun, $canAct, "month", $m); ?>
        </div>
        <?php endif; ?>
        <?php if (!$runs && $loadError === ""): ?><p class="ap-muted acal-none">No tasks are scheduled this month.</p><?php endif; ?>
        <div class="acal-grid" role="grid" aria-label="<?php echo h(date("F Y", strtotime($m . "-01"))); ?>">
            <?php foreach (["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"] as $dn): ?><div class="acal-dow" role="columnheader"><?php echo $dn; ?></div><?php endforeach; ?>
            <?php for ($i = 1; $i < $firstDow; $i++): ?><div class="acal-day acal-pad" aria-hidden="true"></div><?php endfor; ?>
            <?php for ($d = 1; $d <= $daysIn; $d++): $ds = $m . "-" . str_pad((string)$d, 2, "0", STR_PAD_LEFT); $items = $byDay[$ds] ?? []; ?>
            <div class="acal-day <?php echo $ds === $today ? "acal-today" : ""; ?> <?php echo $items ? "acal-has" : ""; ?>" role="gridcell">
                <span class="acal-dn"><span class="acal-dwd"><?php echo h(date("D", strtotime($ds))); ?> </span><?php echo $d; ?></span>
                <?php foreach ($items as $r):
                    $s = strtoupper((string)$r["status"]);
                    $cls = $s === "DONE" ? "done" : ($s === "SKIPPED" ? "skip" : ($ds < $today ? "over" : "open")); ?>
                <a class="acal-item acal-s-<?php echo $cls; ?>" href="<?php echo h(acx_url("month", $m, "&open=" . intval($r["id"]))); ?>" title="<?php echo h($r["title"]); ?>"><?php echo h($r["title"]); ?></a>
                <?php endforeach; ?>
            </div>
            <?php endfor; ?>
        </div>
        <p class="acal-legend"><span class="acal-key acal-s-open">Open</span><span class="acal-key acal-s-over">Overdue</span><span class="acal-key acal-s-done">Done</span><span class="acal-key acal-s-skip">Skipped</span></p>
    </div>

<?php else: /* tasks */ ?>
    <?php if ($editTask !== null): $et = $editTask; $isNew = empty($et["id"]); ?>
    <div class="card">
        <a class="ap-back" href="<?php echo h(acx_url("tasks")); ?>">&larr; Back to tasks</a>
        <h2><?php echo $isNew ? "New task" : "Edit task"; ?></h2>
        <form method="post" class="ap-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_task"><input type="hidden" name="view" value="tasks">
            <?php if (!$isNew): ?><input type="hidden" name="id" value="<?php echo intval($et["id"]); ?>"><?php endif; ?>
            <fieldset class="ap-grid">
                <legend>Task details</legend>
                <div class="ap-full"><label for="t-title">Title</label><input id="t-title" type="text" name="title" maxlength="160" required value="<?php echo h($et["title"] ?? ""); ?>"></div>
                <div><label for="t-cat">Category</label><select id="t-cat" name="category"><?php foreach ($cats as $c): ?><option value="<?php echo h($c); ?>" <?php echo ($et["category"] ?? "") === $c ? "selected" : ""; ?>><?php echo h($c); ?></option><?php endforeach; ?></select></div>
                <div><label for="t-freq">Repeats</label><select id="t-freq" name="frequency"><?php foreach (acal_frequencies() as $f): ?><option value="<?php echo $f; ?>" <?php echo strtoupper((string)($et["frequency"] ?? "MONTHLY")) === $f ? "selected" : ""; ?>><?php echo h(acx_freq($f)); ?></option><?php endforeach; ?></select></div>
                <div><label for="t-day">Day (weekly: 1 = Mon to 7 = Sun; monthly: 1-31)</label><input id="t-day" type="number" name="rule_day" min="1" max="31" value="<?php echo h($et["rule_day"] ?? ""); ?>"></div>
                <div><label for="t-mon">Month (1-12, quarterly and yearly only)</label><input id="t-mon" type="number" name="rule_month" min="1" max="12" value="<?php echo h($et["rule_month"] ?? ""); ?>"></div>
                <div><label for="t-start">Starts</label><input id="t-start" type="date" name="start_date" required value="<?php echo h($et["start_date"] ?? $today); ?>"></div>
                <div><label for="t-end">Ends (optional)</label><input id="t-end" type="date" name="end_date" value="<?php echo h($et["end_date"] ?? ""); ?>"></div>
                <div class="ap-full"><label for="t-as">Assignee</label><select id="t-as" name="assignee_id"><option value="">Unassigned</option><?php foreach ($handlers as $u): ?><option value="<?php echo intval($u["id"]); ?>" <?php echo (int)($et["assignee_id"] ?? 0) === (int)$u["id"] ? "selected" : ""; ?>><?php echo h($u["full_name"] !== "" ? $u["full_name"] : $u["email"]); ?></option><?php endforeach; ?></select></div>
            </fieldset>
            <div class="ap-actions"><button class="btn btn-primary" type="submit">Save task</button><a class="btn btn-light" href="<?php echo h(acx_url("tasks")); ?>">Cancel</a></div>
        </form>
    </div>
    <?php endif; ?>
    <div class="card">
        <div class="acal-monthbar"><h2>Task schedule</h2><a class="btn btn-primary" href="<?php echo h(acx_url("tasks", "", "&edit=new")); ?>">Add task</a></div>
        <?php if (!$tasks): ?>
            <div class="ap-empty"><strong>No tasks yet.</strong>Add the first recurring task to start the checklist.</div>
        <?php else: ?>
        <ul class="acal-list">
        <?php foreach ($tasks as $t): $on = !empty($t["active"]); ?>
            <li class="acal-row">
                <div class="acal-main">
                    <strong class="acal-title"><?php echo h($t["title"]); ?></strong>
                    <span class="ap-muted"><?php echo acx_meta($t); ?></span>
                </div>
                <div class="acal-side"><span class="ap-chip <?php echo $on ? "ap-chip-green" : "ap-chip-gray"; ?>"><?php echo $on ? "Active" : "Inactive"; ?></span></div>
                <div class="acal-act">
                    <a class="btn btn-light" href="<?php echo h(acx_url("tasks", "", "&edit=" . intval($t["id"]))); ?>">Edit</a>
                    <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="view" value="tasks"><input type="hidden" name="task_id" value="<?php echo intval($t["id"]); ?>"><input type="hidden" name="on" value="<?php echo $on ? "" : "1"; ?>"><button class="btn btn-light" type="submit"><?php echo $on ? "Deactivate" : "Activate"; ?></button></form>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
</body>
</html>
