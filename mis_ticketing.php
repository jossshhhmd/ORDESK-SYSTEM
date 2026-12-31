<?php
/* V2.858 MIS Ticketing: branches file IT tickets to MIS; MIS works one shared queue. Rules: helpers/mis_ticketing.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/mis_ticketing.php";

ordesk_require_login();

$role = strtoupper($_SESSION["role"] ?? "");
$branch = strtoupper(trim($_SESSION["branch"] ?? ""));
// Stock Control files under its SC tag (SC1...), like a branch does under its branch code.
if ($role === "STOCK_CONTROL" && $branch === "") $branch = strtoupper(trim($_SESSION["sc_tag"] ?? "")) ?: "STOCK CONTROL";
if ($role === "HR") $branch = ordesk_hr_profile_home(); // HR-profile accounts file and track like a branch, under their department
$actor = [
    "id" => intval($_SESSION["user_id"]),
    "email" => (string)($_SESSION["email"] ?? ""),
    "name" => (string)($_SESSION["full_name"] ?? ""),
    "role" => $role,
    "branch" => $branch,
    "own" => ordesk_own_requests_only(),
    "is_mis" => $role === "ADMIN" || ordesk_is_mis_team(),
    "is_branch" => in_array($role, ["RETAIL", "STOCK_CONTROL", "HR"], true) && $branch !== "",
];
if (!$actor["is_mis"] && !$actor["is_branch"]) ordesk_forbidden("Only branch accounts, Stock Control, HR, Online and MIS can open MIS Ticketing.");

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function mt_flash($type, $msg) { $_SESSION["mis_ticket_" . $type] = $msg; }
function mt_take_flash($type) { $k = "mis_ticket_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function mt_go($query) { header("Location: mis_ticketing.php" . $query); exit; }
function mt_chip($status) {
    $s = strtoupper((string)$status);
    $cls = ["PENDING" => "blue", "IN_PROGRESS" => "orange", "COMPLETED" => "green", "REJECTED" => "red", "CANCELLED" => "gray"][$s] ?? "gray";
    return '<span class="chip chip-' . $cls . '">' . h(mt_statuses()[$s] ?? $s) . '</span>';
}

/** Saves the optional attachment; returns [] when no file was chosen. */
function mt_upload($field) {
    if (empty($_FILES[$field]) || empty($_FILES[$field]["name"])) return [];
    $f = $_FILES[$field];
    $info = ordesk_validate_uploaded_file($f["tmp_name"], $f["name"], $f["size"], $f["error"], "Attachment");
    if (!$info) return [];
    $dir = __DIR__ . "/uploads/mis_tickets";
    ordesk_ensure_upload_dir($dir);
    $stored = "MIS-" . date("Ymd-His") . "-" . bin2hex(random_bytes(6)) . "." . $info["extension"];
    if (!move_uploaded_file($f["tmp_name"], $dir . "/" . $stored)) throw new Exception("Failed to save the attachment.");
    return ["path" => "uploads/mis_tickets/" . $stored, "name" => $info["original_name"], "type" => $info["mime"], "size" => intval($info["size"])];
}

$ready = mt_ready($conn);
$defaultMode = $actor["is_mis"] ? "all" : "my";
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "all", "view"], true)) $mode = $defaultMode;
if ($mode === "all" && !$actor["is_mis"]) $mode = "my";
if ($mode === "new" && !$actor["is_branch"]) $mode = $defaultMode; // only branches file tickets
if ($mode === "my" && $actor["is_mis"] && !$actor["is_branch"]) $mode = "all";

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["ticket_id"] ?? 0);
    $attach = [];
    try {
        if ($action === "create") {
            $attach = mt_upload("attachment");
            $newId = mt_create($conn, $actor, $_POST, $attach);
            mt_flash("success", "Ticket submitted to MIS.");
            mt_go("?mode=view&id=" . $newId);
        } elseif ($action === "update") {
            mt_update($conn, $actor, $id, $_POST["status"] ?? "", $_POST["mis_remarks"] ?? "");
            mt_flash("success", "Ticket updated.");
        } elseif ($action === "cancel") {
            mt_cancel($conn, $actor, $id);
            mt_flash("success", "Ticket cancelled.");
        }
    } catch (Throwable $e) {
        if (!empty($attach["path"])) @unlink(__DIR__ . "/" . $attach["path"]);
        mt_flash("error", ($e instanceof InvalidArgumentException || strpos($e->getMessage(), "Attachment") === 0) ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "create") { $_SESSION["mis_ticket_old"] = array_intersect_key($_POST, array_flip(["category", "title", "details", "priority", "branch"])); mt_go("?mode=new"); }
    }
    mt_go($id ? "?mode=view&id=" . $id : "");
}

$filters = [
    "status" => strtoupper((string)($_GET["status"] ?? "")),
    "category" => (string)($_GET["category"] ?? ""),
    "branch" => trim((string)($_GET["branch"] ?? "")),
    "q" => trim((string)($_GET["q"] ?? "")),
    "priority" => strtoupper((string)($_GET["priority"] ?? "")) === "URGENT" ? "URGENT" : "",
];
$summary = null;
$ticket = null;
$logs = [];
$rows = [];
if ($ready) {
    if ($mode === "view") {
        $ticket = mt_get($conn, intval($_GET["id"] ?? 0));
        if (!mt_can_view($ticket, $actor)) $ticket = null;
        if ($ticket) $logs = mt_logs($conn, $ticket["id"]);
    } elseif ($mode !== "new") {
        $rows = mt_list($conn, $actor, $filters);
        $summary = mt_summary($conn, $actor);
    }
}
$old = $_SESSION["mis_ticket_old"] ?? [];
unset($_SESSION["mis_ticket_old"]);
$success = mt_take_flash("success");
$error = mt_take_flash("error");
$listMode = $actor["is_mis"] ? "all" : "my";
$hasFilter = $filters["status"] !== "" || $filters["category"] !== "" || $filters["branch"] !== "" || $filters["q"] !== "" || $filters["priority"] !== "";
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
    <title>MIS Ticketing | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }
        body { margin: 0; background: #f4f7fb; color: #102a56; }
        .main { margin-left: 260px; padding: 30px; }
        .card { background: #fff; border-radius: 16px; padding: 22px; border: 1px solid #e1e8f7; box-shadow: 0 8px 25px rgba(15,35,80,.06); margin-bottom: 18px; }
        .head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; }
        .head h1 { margin: 0; color: #244a95; font-size: 28px; }
        .head p { margin: 6px 0 0; color: #5b6b83; font-weight: 600; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; }
        .tabs a, .btn { display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 10px 16px; font-weight: 700; font-size: 14px; text-decoration: none; border: 1px solid #cfdcf3; background: #fff; color: #244a95; cursor: pointer; }
        .tabs a.active, .btn-primary { background: #075bcf; border-color: #075bcf; color: #fff; }
        .btn-danger { background: #fff; border-color: #f3c2c2; color: #b42318; }
        .btn:focus-visible, .tabs a:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible { outline: 3px solid #9cc3ff; outline-offset: 2px; }
        .back { display: inline-block; margin-bottom: 12px; color: #075bcf; font-weight: 700; text-decoration: none; }
        .alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-weight: 700; }
        .alert-ok { background: #e8f7ee; color: #146c3a; border: 1px solid #b9e6c9; }
        .alert-err { background: #fdecec; color: #a12020; border: 1px solid #f3c2c2; }
        .filters { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr auto; gap: 10px; align-items: end; }
        .filters.branch-view { grid-template-columns: 2fr 1fr 1fr auto; }
        label { display: block; font-size: 13px; font-weight: 700; color: #3c4f70; margin-bottom: 6px; }
        input[type=text], select, textarea { width: 100%; padding: 10px 12px; border: 1px solid #cfdcf3; border-radius: 10px; font-size: 14px; color: #102a56; background: #fff; }
        textarea { min-height: 120px; resize: vertical; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .form-grid .full { grid-column: 1 / -1; }
        .hint { color: #6b7a93; font-size: 12px; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 12px; text-transform: uppercase; color: #5b6b83; padding: 10px; border-bottom: 1px solid #e1e8f7; position: sticky; top: 0; background: #fff; }
        td { padding: 12px 10px; border-bottom: 1px solid #eef2fa; font-size: 14px; vertical-align: top; }
        tr.row-link { cursor: pointer; }
        tr.row-link:hover td { background: #f7faff; }
        td a.tno { color: #075bcf; font-weight: 700; text-decoration: none; }
        .muted { color: #6b7a93; font-size: 12px; }
        .chip { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
        .chip-blue { background: #e6f0ff; color: #1d4fa8; } .chip-orange { background: #fff2e0; color: #a35a00; }
        .chip-green { background: #e3f6ea; color: #146c3a; } .chip-red { background: #fdecec; color: #a12020; } .chip-gray { background: #eef1f5; color: #4a5568; }
        .urgent { color: #b42318; font-weight: 700; font-size: 12px; }
        /* KPI cards follow the shared ORDESK KPI card (DESIGN.md V2.520): flat, tinted icon, label/value/note */
        .stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 18px; }
        .stat { display: flex; gap: 11px; align-items: flex-start; min-height: 94px; background: #fff; border: 1px solid #e0e9f6; border-radius: 14px; padding: 14px; text-decoration: none; color: #172033; transition: border-color .15s, background-color .15s; }
        .stat:hover { border-color: #9fc0f5; background: #fbfdff; }
        .stat:focus-visible { outline: 2px solid #075bcf; outline-offset: 2px; }
        .stat.on { border-color: #2f62c7; box-shadow: inset 0 0 0 1px #2f62c7; background: #f7faff; }
        .stat-ico { flex: 0 0 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; background: #e6f0ff; color: #1d4fa8; }
        .stat-ico svg { width: 20px; height: 20px; }
        .stat.t-cyan .stat-ico { background: #e0f4f8; color: #0e6a80; }
        .stat.t-red .stat-ico { background: #fee2e2; color: #b42318; }
        .stat.t-green .stat-ico { background: #dcfce7; color: #027a48; }
        .stat-label { display: block; font-size: 11px; font-weight: 800; color: #5f6f86; text-transform: uppercase; letter-spacing: .04em; }
        .stat-value { display: block; margin-top: 6px; font-size: 24px; font-weight: 800; line-height: 1.1; color: #0b2453; font-variant-numeric: tabular-nums; }
        .stat.t-red.warn .stat-value { color: #b42318; }
        .stat-note { display: block; margin-top: 4px; font-size: 12px; font-weight: 600; color: #5f6f86; }
        .age-late { color: #b42318; font-weight: 700; font-size: 13px; }
        @media (max-width: 520px) { .stats { grid-template-columns: 1fr; } .stat { min-height: 0; } }
        .empty { text-align: center; padding: 40px 16px; color: #5b6b83; }
        .empty strong { display: block; color: #244a95; font-size: 16px; margin-bottom: 6px; }
        .facts { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin: 16px 0; }
        .facts div { background: #f7faff; border-radius: 12px; padding: 12px; }
        .facts span { display: block; font-size: 12px; color: #6b7a93; font-weight: 700; margin-bottom: 4px; }
        .details { white-space: pre-wrap; line-height: 1.5; }
        .log { border-left: 3px solid #cfdcf3; padding: 4px 0 10px 14px; margin-left: 4px; }
        .log + .log { margin-top: 4px; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .actions-inline { margin-top: 0; }
        .update-box { margin-top: 18px; background: #f9fbff; }
        @media (max-width: 900px) {
            .main { margin-left: 0; padding: 16px; }
            .filters, .filters.branch-view, .form-grid, .facts { grid-template-columns: 1fr; }
            .stats { grid-template-columns: 1fr 1fr; }
            thead { display: none; }
            table, tbody, tr, td { display: block; width: 100%; }
            tr { border: 1px solid #e1e8f7; border-radius: 12px; margin-bottom: 10px; padding: 6px 4px; }
            td { border: 0; padding: 6px 10px; }
            td[data-label]::before { content: attr(data-label); display: block; font-size: 11px; color: #6b7a93; font-weight: 700; text-transform: uppercase; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="card head">
        <div>
            <h1>MIS Ticketing</h1>
            <p><?php echo $actor["is_mis"] ? "Branch IT concerns sent to MIS." : "Send IT concerns to MIS and track their status."; ?></p>
        </div>
        <nav class="tabs" aria-label="MIS Ticketing">
            <?php if ($actor["is_branch"]): ?><a href="?mode=new" class="<?php echo $mode === "new" ? "active" : ""; ?>">New Ticket</a><?php endif; ?>
            <a href="?mode=<?php echo $listMode; ?>" class="<?php echo in_array($mode, ["my", "all"], true) ? "active" : ""; ?>"><?php echo $actor["is_mis"] ? "All Tickets" : "My Tickets"; ?></a>
        </nav>
    </div>

    <?php if ($success): ?><div class="alert alert-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>

    <?php if (!$ready): ?>
        <div class="card empty"><strong>MIS Ticketing is not set up yet.</strong>Ask the system administrator to run the V2.858 MIS Ticketing database update.</div>

    <?php elseif ($mode === "new"): ?>
        <div class="card">
            <a class="back" href="?mode=<?php echo $listMode; ?>">&larr; Back to <?php echo $actor["is_mis"] ? "All Tickets" : "My Tickets"; ?></a>
            <h2>New MIS Ticket</h2>
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create">
                <div class="form-grid">
                    <div>
                        <label for="mt-category">Category</label>
                        <select id="mt-category" name="category" required>
                            <option value="">Choose</option>
                            <?php foreach (mt_allowed_categories($actor) as $key => $label): ?>
                                <option value="<?php echo h($key); ?>" <?php echo ($old["category"] ?? "") === $key ? "selected" : ""; ?>><?php echo h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="mt-priority">Priority</label>
                        <select id="mt-priority" name="priority">
                            <option value="NORMAL">Normal</option>
                            <option value="URGENT" <?php echo ($old["priority"] ?? "") === "URGENT" ? "selected" : ""; ?>>Urgent</option>
                        </select>
                    </div>
                    <?php if ($actor["is_branch"]): ?>
                        <div class="full"><label><?php echo $role === "HR" ? "Department" : "Branch"; ?></label><input type="text" value="<?php echo h($branch); ?>" disabled></div>
                    <?php else: ?>
                        <div class="full">
                            <label for="mt-branch">Branch (optional)</label>
                            <input id="mt-branch" type="text" name="branch" maxlength="80" value="<?php echo h($old["branch"] ?? ""); ?>">
                            <div class="hint">Leave blank for internal MIS work.</div>
                        </div>
                    <?php endif; ?>
                    <div class="full">
                        <label for="mt-title">Title</label>
                        <input id="mt-title" type="text" name="title" minlength="3" maxlength="180" required placeholder="Example: No internet since 9 AM" value="<?php echo h($old["title"] ?? ""); ?>">
                    </div>
                    <div class="full">
                        <label for="mt-details">Details</label>
                        <textarea id="mt-details" name="details" maxlength="5000" placeholder="What happened, which device, and what you already tried."><?php echo h($old["details"] ?? ""); ?></textarea>
                    </div>
                    <div class="full">
                        <label for="mt-file">Attachment (optional)</label>
                        <input id="mt-file" type="file" name="attachment">
                        <div class="hint">Photo, screenshot, PDF or document.</div>
                    </div>
                </div>
                <div class="actions"><button class="btn btn-primary" type="submit">Submit to MIS</button></div>
            </form>
        </div>

    <?php elseif ($mode === "view"): ?>
        <div class="card">
            <a class="back" href="?mode=<?php echo $listMode; ?>">&larr; Back to <?php echo $actor["is_mis"] ? "All Tickets" : "My Tickets"; ?></a>
            <?php if (!$ticket): ?>
                <div class="empty"><strong>Ticket not found.</strong>It may not exist or belongs to another branch.</div>
            <?php else: ?>
                <div class="head">
                    <div>
                        <div class="muted"><?php echo h($ticket["ticket_no"]); ?></div>
                        <h2><?php echo h($ticket["title"]); ?></h2>
                    </div>
                    <div><?php echo mt_chip($ticket["status"]); ?><?php if ($ticket["priority"] === "URGENT"): ?> <span class="urgent">Urgent</span><?php endif; ?></div>
                </div>
                <div class="facts">
                    <div><span>Category</span><?php echo h(mt_category_label($ticket["category"])); ?></div>
                    <div><span><?php echo isset(ORDESK_HR_PROFILE_DEPTS[$ticket["request_branch"]]) ? "Department" : "Branch"; ?></span><?php echo h($ticket["request_branch"] ?: "Internal (MIS)"); ?></div>
                    <div><span>Requested by</span><?php echo h($ticket["requested_by_name"] ?: $ticket["created_by_email"]); ?></div>
                    <div><span>Filed</span><?php echo h(date("M j, Y g:i A", strtotime($ticket["created_at"]))); ?></div>
                </div>
                <h3>Details</h3>
                <div class="details"><?php echo $ticket["details"] !== "" && $ticket["details"] !== null ? h($ticket["details"]) : '<span class="muted">No details given.</span>'; ?></div>
                <?php if (!empty($ticket["attachment_path"])): ?>
                    <p><a class="btn" href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank" rel="noopener">Open attachment: <?php echo h($ticket["attachment_name"]); ?></a></p>
                <?php endif; ?>
                <h3>MIS Remarks</h3>
                <div class="details"><?php echo trim((string)$ticket["mis_remarks"]) !== "" ? h($ticket["mis_remarks"]) : '<span class="muted">No remarks yet.</span>'; ?></div>

                <?php if ($actor["is_mis"] && !mt_is_locked($ticket["status"])): ?>
                    <form method="POST" class="card update-box">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                        <div class="form-grid">
                            <div>
                                <label for="mt-status">Status</label>
                                <select id="mt-status" name="status">
                                    <option value="<?php echo h($ticket["status"]); ?>"><?php echo h(mt_statuses()[$ticket["status"]] ?? $ticket["status"]); ?> (no change)</option>
                                    <?php foreach (mt_next_statuses($ticket["status"]) as $s): ?>
                                        <option value="<?php echo h($s); ?>"><?php echo h(mt_statuses()[$s]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="full">
                                <label for="mt-remarks">Remarks for the branch</label>
                                <textarea id="mt-remarks" name="mis_remarks" maxlength="5000"><?php echo h($ticket["mis_remarks"]); ?></textarea>
                                <div class="hint">Required when rejecting.</div>
                            </div>
                        </div>
                        <div class="actions"><button class="btn btn-primary" type="submit">Save update</button></div>
                    </form>
                <?php elseif ($actor["is_branch"] && $ticket["status"] === "PENDING"): ?>
                    <form method="POST" class="actions" onsubmit="return confirm('Cancel this ticket?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                        <button class="btn btn-danger" type="submit">Cancel ticket</button>
                    </form>
                <?php endif; ?>

                <h3>History</h3>
                <?php foreach ($logs as $log): ?>
                    <div class="log">
                        <strong><?php echo h(ucwords(strtolower(str_replace("_", " ", $log["action"])))); ?></strong>
                        <?php if ($log["old_status"] && $log["old_status"] !== $log["new_status"]): ?> &middot; <?php echo h(mt_statuses()[$log["old_status"]] ?? $log["old_status"]); ?> &rarr; <?php echo h(mt_statuses()[$log["new_status"]] ?? $log["new_status"]); ?><?php endif; ?>
                        <div class="muted"><?php echo h($log["updated_by_email"]); ?> &middot; <?php echo h(date("M j, Y g:i A", strtotime($log["created_at"]))); ?></div>
                        <?php if (trim((string)$log["details"]) !== ""): ?><div class="details"><?php echo h($log["details"]); ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <?php $svg = function ($d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>'; };
        $cards = [
            ["Pending", "Waiting for MIS", "status=PENDING", $summary["pending"], "t-blue", $filters["status"] === "PENDING", '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
            ["In Progress", "Being worked on", "status=IN_PROGRESS", $summary["in_progress"], "t-cyan", $filters["status"] === "IN_PROGRESS", '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L4 17l3 3 5.3-5.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.5-2.5z"/>'],
            ["Urgent", "Open urgent tickets", "priority=URGENT", $summary["urgent"], "t-red" . ($summary["urgent"] > 0 ? " warn" : ""), $filters["priority"] === "URGENT", '<path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17h.01"/>'],
            ["Completed This Month", "View all completed", "status=COMPLETED", $summary["completed_month"], "t-green", $filters["status"] === "COMPLETED", '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>'],
        ]; ?>
        <nav class="stats" aria-label="Ticket summary">
            <?php foreach ($cards as [$label, $note, $q, $n, $cls, $on, $icon]): ?>
                <a class="stat <?php echo $cls . ($on ? " on" : ""); ?>" href="?mode=<?php echo $listMode; ?>&amp;<?php echo $q; ?>"<?php echo $on ? ' aria-current="true"' : ""; ?>>
                    <span class="stat-ico"><?php echo $svg($icon); ?></span>
                    <span><span class="stat-label"><?php echo $label; ?></span><span class="stat-value"><?php echo number_format($n); ?></span><span class="stat-note"><?php echo $note; ?></span></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="card">
            <form method="GET" class="filters<?php echo $actor["is_mis"] ? "" : " branch-view"; ?>">
                <input type="hidden" name="mode" value="<?php echo $listMode; ?>">
                <?php if ($filters["priority"] !== ""): ?><input type="hidden" name="priority" value="URGENT"><?php endif; ?>
                <div><label for="f-q">Search</label><input id="f-q" type="text" name="q" value="<?php echo h($filters["q"]); ?>" placeholder="Ticket no., title, details, name"></div>
                <div><label for="f-status">Status</label>
                    <select id="f-status" name="status"><option value="">All</option>
                        <?php foreach (mt_statuses() as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $filters["status"] === $k ? "selected" : ""; ?>><?php echo h($label); ?></option><?php endforeach; ?>
                    </select></div>
                <div><label for="f-category">Category</label>
                    <select id="f-category" name="category"><option value="">All</option>
                        <?php foreach (mt_allowed_categories($actor) as $k => $label): ?><option value="<?php echo h($k); ?>" <?php echo $filters["category"] === $k ? "selected" : ""; ?>><?php echo h($label); ?></option><?php endforeach; ?>
                    </select></div>
                <?php if ($actor["is_mis"]): ?>
                    <div><label for="f-branch">Branch</label><input id="f-branch" type="text" name="branch" value="<?php echo h($filters["branch"]); ?>"></div>
                <?php endif; ?>
                <div class="actions actions-inline"><button class="btn btn-primary" type="submit">Filter</button><?php if ($hasFilter): ?><a class="btn" href="?mode=<?php echo $listMode; ?>">Clear</a><?php endif; ?></div>
            </form>
        </div>
        <div class="card">
            <?php if (!$rows): ?>
                <div class="empty">
                    <?php if ($hasFilter): ?><strong>No tickets match these filters.</strong>Try clearing the filters.
                    <?php elseif ($actor["is_mis"]): ?><strong>No tickets yet.</strong>Branch tickets will show here.
                    <?php else: ?><strong>No tickets yet.</strong><a href="?mode=new">File your first MIS ticket</a>.<?php endif; ?>
                </div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Ticket</th><th>Category</th><?php if ($actor["is_mis"]): ?><th>Branch</th><?php endif; ?><th>Status</th><th>Age</th><th>Filed</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): $url = "?mode=view&id=" . intval($r["id"]); ?>
                        <tr class="row-link" data-href="<?php echo h($url); ?>">
                            <td data-label="Ticket"><a class="tno" href="<?php echo h($url); ?>"><?php echo h($r["title"]); ?></a>
                                <div class="muted"><?php echo h($r["ticket_no"]); ?><?php if ($r["priority"] === "URGENT"): ?> &middot; <span class="urgent">Urgent</span><?php endif; ?></div></td>
                            <td data-label="Category"><?php echo h(mt_category_label($r["category"])); ?></td>
                            <?php if ($actor["is_mis"]): ?><td data-label="Branch"><?php echo h($r["request_branch"] ?: "Internal (MIS)"); ?></td><?php endif; ?>
                            <td data-label="Status"><?php echo mt_chip($r["status"]); ?></td>
                            <?php $days = (int)floor((time() - strtotime($r["created_at"])) / 86400); /* shortcut: 3-day "late" mark is a guess, make it per-category if MIS sets SLAs */ ?>
                            <td data-label="Age"><?php if (in_array($r["status"], ["PENDING", "IN_PROGRESS"], true)): ?><span class="<?php echo $days >= 3 ? "age-late" : "muted"; ?>"><?php echo $days < 1 ? "Today" : "Open " . $days . " day" . ($days === 1 ? "" : "s"); ?></span><?php else: ?><span class="muted">Closed</span><?php endif; ?></td>
                            <td data-label="Filed"><?php echo h(date("M j, Y g:i A", strtotime($r["created_at"]))); ?><div class="muted"><?php echo h($r["requested_by_name"] ?: $r["created_by_email"]); ?></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (count($rows) >= 300): ?><p class="muted">Showing the newest 300 tickets. Use the filters to narrow the list.</p><?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<script src="assets/ordesk-select.js?v=20261112"></script>
<script>
document.querySelectorAll("tr.row-link").forEach(function (tr) {
    tr.addEventListener("click", function (e) { if (!e.target.closest("a")) window.location = tr.dataset.href; });
});
</script>
</body>
</html>
