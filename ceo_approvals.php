<?php
/* V2.970 CEO Approvals: departments ask the CEO to approve, return or decline a request. Rules live in helpers/ceo_approvals.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/ceo_approvals.php";

ordesk_require_login();
ordesk_require_module_access("CEO_APPROVALS");
$actor = ca_actor();
$isQueueUser = $actor["is_ceo"] || $actor["is_admin"];
$canDecide = ca_can_decide($actor);
$canRequest = $actor["can_request"] && empty($actor["is_admin_mode"]);

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function cax_flash($type, $msg) { $_SESSION["ceo_appr_" . $type] = $msg; }
function cax_take($type) { $k = "ceo_appr_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function cax_go($query) { header("Location: ceo_approvals.php" . $query); exit; }
function cax_chip($status) {
    $s = strtoupper((string)$status);
    $cls = ["PENDING" => "blue", "APPROVED" => "green", "RETURNED" => "orange", "DECLINED" => "red", "CANCELLED" => "gray"][$s] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(ca_statuses()[$s] ?? $s) . '</span>';
}
function cax_prio($p) {
    $p = strtoupper((string)$p);
    $cls = ["URGENT" => "red", "HIGH" => "orange"][$p] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(ca_priorities()[$p] ?? $p) . '</span>';
}
function cax_involved($list) {
    $out = "";
    foreach ($list as $i) {
        $done = (string)$i["status"] === "DONE";
        $out .= '<span class="ap-chip ap-chip-' . ($done ? "green" : "gray") . '">' . h($i["department"]) . ": " . ($done ? "Done" : "Open") . "</span> ";
    }
    return $out !== "" ? '<span class="cea-inv">' . $out . "</span>" : '<span class="ap-muted">-</span>';
}
function cax_date($v, $fmt = "M j, Y") { return $v ? date($fmt, strtotime((string)$v)) : "-"; }

$ready = ca_ready($conn);
$counts = ["PENDING" => 0, "APPROVED" => 0, "RETURNED" => 0, "DECLINED" => 0, "CANCELLED" => 0, "TO_ACT" => 0];
$loadError = "";
if ($ready) {
    try { $counts = array_merge($counts, ca_counts($conn, $actor)); }
    catch (Throwable $e) { error_log("ceo_approvals counts: " . $e->getMessage()); }
}
$defaultMode = $isQueueUser ? "queue" : "my";
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "involved", "queue", "view"], true)) $mode = $defaultMode;
if ($isQueueUser && in_array($mode, ["new", "my", "involved"], true)) $mode = "queue"; // CEO/Admin do not file requests
if (!$isQueueUser && $mode === "queue") $mode = "my";
if ($mode === "new" && !$canRequest) $mode = "my";

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["approval_id"] ?? 0);
    try {
        if ($action === "create" || $action === "resubmit") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) {
                cax_flash("error", "This request was already submitted.");
                $dup = ap_form_token_ticket($tok);
                cax_go($dup > 0 ? "?mode=view&id=" . $dup : "?mode=my");
            }
            if ($action === "create") {
                $newId = ca_create($conn, $actor, $_POST, $_FILES["file"] ?? null);
                ap_form_token_done($tok, $newId);
                cax_flash("success", "Request sent to the CEO.");
                cax_go("?mode=view&id=" . $newId);
            }
            ca_resubmit($conn, $actor, $id, $_POST, $_FILES["file"] ?? null);
            ap_form_token_done($tok, $id);
            cax_flash("success", "Request resubmitted to the CEO.");
        } elseif ($action === "decide") {
            $decision = strtoupper((string)($_POST["decision"] ?? ""));
            ca_decide($conn, $actor, $id, $decision, $_POST["comment"] ?? "");
            cax_flash("success", ["APPROVE" => "Request approved.", "RETURN" => "Request returned to the department.", "DECLINE" => "Request declined."][$decision] ?? "Request updated.");
        } elseif ($action === "cancel") {
            ca_cancel($conn, $actor, $id);
            cax_flash("success", "Request cancelled.");
        } elseif ($action === "done") {
            ca_mark_done($conn, $actor, $id, $_POST["note"] ?? "");
            cax_flash("success", "Marked as done for your department.");
            if (($_POST["back"] ?? "") === "involved") cax_go("?mode=involved");
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        if (!($e instanceof InvalidArgumentException)) error_log("ceo_approvals " . $action . ": " . $e->getMessage());
        cax_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "create") { $_SESSION["ceo_appr_old"] = array_intersect_key($_POST, array_flip(["description", "priority", "priority_reason", "date_needed", "involved_1", "involved_2"])); cax_go("?mode=new"); }
        if ($action === "resubmit") $_SESSION["ceo_appr_old"] = array_intersect_key($_POST, array_flip(["description", "priority", "priority_reason", "date_needed", "involved_1", "involved_2"]));
    }
    cax_go($id ? "?mode=view&id=" . $id : "");
}

$groups = ordesk_department_groups();
$filters = [
    "status" => strtoupper((string)($_GET["status"] ?? "PENDING")),
    "group" => strtoupper(trim((string)($_GET["group"] ?? ""))),
    "section" => strtoupper(trim((string)($_GET["section"] ?? ""))),
    "priority" => strtoupper((string)($_GET["priority"] ?? "")),
    "from" => (string)($_GET["from"] ?? ""),
    "to" => (string)($_GET["to"] ?? ""),
    "q" => trim((string)($_GET["q"] ?? "")),
];
if ($filters["status"] !== "" && !isset(ca_statuses()[$filters["status"]])) $filters["status"] = "PENDING";
$row = null; $logs = []; $rows = [];
if ($ready) {
    try {
        if ($mode === "view") {
            $row = ca_get($conn, intval($_GET["id"] ?? 0));
            if (!ca_can_view($row, $actor)) $row = null;
            if ($row) $logs = ca_logs($conn, $row["id"]);
        } elseif ($mode === "queue") {
            $rows = ca_list($conn, $actor, $filters);
            usort($rows, fn($a, $b) => [(string)($a["requester_group"] ?: "OTHER"), (string)$a["requester_department"]] <=> [(string)($b["requester_group"] ?: "OTHER"), (string)$b["requester_department"]]);
        } elseif ($mode === "my") {
            $rows = ca_list($conn, $actor, ["status" => ""]);
        } elseif ($mode === "involved") {
            $rows = ca_to_act($conn, $actor);
        }
    } catch (Throwable $e) {
        error_log("ceo_approvals load: " . $e->getMessage());
        $loadError = "Could not load CEO approval requests. Please reload the page.";
    }
}
$old = $_SESSION["ceo_appr_old"] ?? [];
unset($_SESSION["ceo_appr_old"]);
$success = cax_take("success");
$error = cax_take("error");
$backMode = $isQueueUser ? "queue" : "my";
$backLabel = $isQueueUser ? "Back to approval queue" : "Back to my requests";
$hasFilter = $filters["status"] !== "PENDING" || $filters["group"] !== "" || $filters["section"] !== "" || $filters["priority"] !== "" || $filters["from"] !== "" || $filters["to"] !== "" || $filters["q"] !== "";
$accept = ".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.pptx";
$fileHint = "PDF, JPG, PNG, Word, Excel or PowerPoint (.pptx). 1 file, max 10 MB.";

/** Request form fields shared by New Request and Resubmit. $v = defaults. */
function cax_fields(array $v, array $groups, $accept, $fileHint, $isResub) {
    $prio = strtoupper((string)($v["priority"] ?? "NORMAL")) ?: "NORMAL";
    $inv = $v["involved_list"] ?? [];
    $inv1 = strtoupper((string)($v["involved_1"] ?? ($inv[0] ?? "")));
    $inv2 = strtoupper((string)($v["involved_2"] ?? ($inv[1] ?? "")));
    $groups = ca_picker_groups();
    $opts = function ($sel, $blank) use ($groups) {
        $o = '<option value="">' . h($blank) . "</option>";
        foreach ($groups as $g => $list) {
            $o .= '<optgroup label="' . h($g) . '">';
            foreach ($list as $d) $o .= '<option value="' . h($d) . '"' . ($sel === $d ? " selected" : "") . ">" . h($d) . "</option>";
            $o .= "</optgroup>";
        }
        return $o;
    };
    ob_start(); ?>
    <fieldset class="ap-grid">
        <legend>Request details</legend>
        <div class="ap-full"><label for="cea-desc">Description <span class="cea-req">(required)</span></label>
            <textarea id="cea-desc" name="description" minlength="10" maxlength="5000" required aria-describedby="cea-desc-hint"><?php echo h($v["description"] ?? ""); ?></textarea>
            <div class="hint" id="cea-desc-hint">What needs the CEO's approval, and why. 10 to 5000 characters.</div></div>
        <div><label for="cea-inv1">Involved department #1 <span class="cea-req">(required)</span></label>
            <select id="cea-inv1" name="involved_1" required><?php echo $opts($inv1, "Choose department"); ?></select></div>
        <div><label for="cea-inv2">Involved department #2 (optional)</label>
            <select id="cea-inv2" name="involved_2"><?php echo $opts($inv2, "None"); ?></select></div>
        <div class="ap-full"><span class="cea-label" id="cea-prio-label">Priority</span>
            <div class="cea-pills" role="radiogroup" aria-labelledby="cea-prio-label">
                <?php foreach (ca_priorities() as $code => $label): ?>
                <label class="cea-pill cea-pill-<?php echo h(strtolower($code)); ?>"><input type="radio" name="priority" value="<?php echo h($code); ?>" <?php echo $prio === $code ? "checked" : ""; ?>><span><?php echo h($label); ?></span></label>
                <?php endforeach; ?>
            </div></div>
        <div class="ap-full cea-urgent">
            <p class="cea-urgent-note">High and Urgent requests need a Date Needed and a short reason.</p>
            <div class="ap-grid">
                <div><label for="cea-date">Date Needed</label><input id="cea-date" type="date" name="date_needed" min="<?php echo h(date("Y-m-d")); ?>" value="<?php echo h($v["date_needed"] ?? ""); ?>"></div>
                <div><label for="cea-reason">Reason for priority</label><input id="cea-reason" type="text" name="priority_reason" maxlength="255" value="<?php echo h($v["priority_reason"] ?? ""); ?>"></div>
            </div>
        </div>
    </fieldset>
    <fieldset class="ap-grid">
        <legend>Attachment</legend>
        <div class="ap-full"><label for="cea-file"><?php echo $isResub ? "Replace file (optional)" : "Supporting file (optional)"; ?></label>
            <input id="cea-file" type="file" name="file" accept="<?php echo h($accept); ?>" aria-describedby="cea-file-hint">
            <div class="hint" id="cea-file-hint"><?php echo h($fileHint); ?><?php echo $isResub ? " The current file is kept if you do not choose a new one." : ""; ?></div></div>
    </fieldset>
    <?php return ob_get_clean();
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
    <title>CEO Approvals | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/ceo_approvals.css?v=2.978">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page cea-page">
    <div class="card ap-head">
        <div>
            <h1>CEO Approvals</h1>
            <p><?php echo $isQueueUser ? "Review department requests and approve, return or decline them." : "Ask the CEO to approve a request and track what your department needs to do."; ?></p>
        </div>
        <nav class="ap-tabs" aria-label="CEO Approvals">
            <?php if ($isQueueUser): ?>
            <a class="btn <?php echo $mode === "queue" ? "ap-on" : "btn-light"; ?>" href="?mode=queue" <?php echo $mode === "queue" ? 'aria-current="page"' : ""; ?>>Approval Queue<?php echo $counts["PENDING"] > 0 ? ' <span class="cea-count">' . intval($counts["PENDING"]) . "</span>" : ""; ?></a>
            <?php else: ?>
            <?php if ($canRequest): ?><a class="btn <?php echo $mode === "new" ? "ap-on" : "btn-primary"; ?>" href="?mode=new" <?php echo $mode === "new" ? 'aria-current="page"' : ""; ?>>New Request</a><?php endif; ?>
            <a class="btn <?php echo $mode === "my" ? "ap-on" : "btn-light"; ?>" href="?mode=my" <?php echo $mode === "my" ? 'aria-current="page"' : ""; ?>>My Requests</a>
            <a class="btn <?php echo $mode === "involved" ? "ap-on" : "btn-light"; ?>" href="?mode=involved" <?php echo $mode === "involved" ? 'aria-current="page"' : ""; ?>>Involved<?php echo $counts["TO_ACT"] > 0 ? ' <span class="cea-count">' . intval($counts["TO_ACT"]) . "</span>" : ""; ?></a>
            <?php endif; ?>
        </nav>
    </div>

    <?php if (!empty($actor["is_admin_mode"])): ?><div class="ap-alert cea-readonly" role="note">You are using Admin Access. This page is read only: decisions, Mark Done and new requests are turned off.</div>
    <?php elseif ($actor["is_admin"]): ?><div class="ap-alert cea-readonly" role="note">System Admin view. Only the CEO can approve, return or decline requests.</div><?php endif; ?>
    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>CEO Approvals is not set up yet.</strong>Ask System Admin to import the CEO Approvals migration, then reload this page.</div>

<?php elseif ($mode === "new"): ?>
    <div class="card">
        <a class="ap-back" href="?mode=my">&larr; Back to my requests</a>
        <h2>New request to the CEO</h2>
        <dl class="ap-facts cea-who">
            <div><dt>Requested by</dt><dd><?php echo h($actor["name"] !== "" ? $actor["name"] : $actor["email"]); ?></dd></div>
            <div><dt>Requesting department</dt><dd><?php echo h($actor["department"] !== "" ? $actor["department"] : "-"); ?></dd></div>
        </dl>
        <form method="post" enctype="multipart/form-data" class="ap-form cea-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
            <input type="hidden" name="action" value="create">
            <?php echo cax_fields($old, $groups, $accept, $fileHint, false); ?>
            <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Send to CEO</button>
                <a class="btn btn-light" href="?mode=my">Cancel</a></div>
        </form>
    </div>

<?php elseif ($mode === "view"): ?>
    <?php if (!$row): ?>
        <div class="card ap-empty"><strong>Request not found.</strong>It may not exist, or your department cannot open it.<br><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else:
        $st = (string)$row["status"];
        $rid = intval($row["id"]);
        $mine = ca_is_requester_section($row, $actor);
        $canAct = ca_can_act($row, $actor);
        $lastComment = trim((string)$row["ceo_comment"]);
    ?>
    <div class="card ap-ctx">
        <a class="ap-back" href="?mode=<?php echo h($canAct ? "involved" : $backMode); ?>">&larr; <?php echo h($canAct ? "Back to Involved" : $backLabel); ?></a>
        <div class="ap-ctx-row">
            <h2><?php echo h($row["approval_no"]); ?></h2><?php echo cax_chip($st); ?><?php echo cax_prio($row["priority"]); ?>
            <span class="ap-muted">Submitted <?php echo h(cax_date($row["created_at"], "M j, Y g:i A")); ?></span>
        </div>
        <?php if ($st === "PENDING"): ?><p class="ap-next">Next step: the CEO approves, returns or declines this request.</p>
        <?php elseif ($st === "RETURNED"): ?><p class="ap-next">Next step: the requesting department updates the request and resubmits it.</p>
        <?php elseif ($st === "APPROVED"): ?><p class="ap-next">Next step: each involved department marks its part as done.</p>
        <?php else: ?><p class="ap-next">This request is closed.</p><?php endif; ?>
    </div>

    <div class="ap-detail">
        <div>
            <div class="card">
                <h2>Request</h2>
                <dl class="ap-facts">
                    <div><dt>Requested by</dt><dd><?php echo h($row["requester_name"] ?: $row["requester_email"]); ?></dd></div>
                    <div><dt>Department</dt><dd><?php echo h($row["requester_department"]); ?><?php echo $row["requester_branch"] ? " (" . h($row["requester_branch"]) . ")" : ""; ?></dd></div>
                    <div><dt>Date needed</dt><dd><?php echo h(cax_date($row["date_needed"])); ?></dd></div>
                    <div><dt>Involved</dt><dd><?php echo cax_involved($row["involved"] ?? []); ?></dd></div>
                    <?php if (trim((string)$row["priority_reason"]) !== ""): ?><div class="cea-span"><dt>Reason for priority</dt><dd><?php echo h($row["priority_reason"]); ?></dd></div><?php endif; ?>
                </dl>
                <h3>Description</h3>
                <p class="ap-text"><?php echo h($row["description"]); ?></p>
                <h3>Attachment</h3>
                <?php if (trim((string)$row["file_name"]) !== ""): ?>
                <ul class="ap-files"><li><span><?php echo h($row["file_name"]); ?><?php echo $row["file_size"] ? ' <span class="ap-muted">(' . h(number_format((int)$row["file_size"] / 1048576, 2)) . " MB)</span>" : ""; ?></span>
                    <a class="btn btn-light" href="ceo_approval_file.php?id=<?php echo $rid; ?>" target="_blank" rel="noopener">Open file</a></li></ul>
                <?php else: ?><p class="ap-muted">No file attached.</p><?php endif; ?>
                <?php if ($lastComment !== ""): ?><h3>CEO comment</h3><p class="ap-text"><?php echo h($lastComment); ?></p><?php endif; ?>
                <?php foreach ($row["involved"] ?? [] as $i): if ((string)$i["status"] === "DONE"): ?>
                <p class="ap-muted"><?php echo h($i["department"]); ?> marked done <?php echo h(cax_date($i["done_at"], "M j, Y g:i A")); ?><?php echo trim((string)$i["done_note"]) !== "" ? ": " . h($i["done_note"]) : "."; ?></p>
                <?php endif; endforeach; ?>
            </div>

            <?php if ($st === "PENDING" && $canDecide): ?>
            <div class="card">
                <h2>Your decision</h2>
                <form method="post" class="ap-form" data-confirm-decline>
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="decide"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <label for="cea-comment">Comment (required to return or decline)</label>
                    <textarea id="cea-comment" name="comment" maxlength="5000"></textarea>
                    <div class="ap-actions cea-decide">
                        <button type="submit" class="btn btn-primary" name="decision" value="APPROVE" data-once>Approve</button>
                        <button type="submit" class="btn cea-btn-warn" name="decision" value="RETURN" data-once>Return for changes</button>
                        <button type="submit" class="btn btn-danger" name="decision" value="DECLINE" data-once>Decline</button>
                    </div>
                </form>
            </div>
            <?php elseif ($st === "PENDING" && $actor["is_ceo"]): ?>
            <div class="card"><p class="ap-muted">Read only: decisions are turned off in Admin Access.</p></div>
            <?php endif; ?>

            <?php if ($canAct): ?>
            <div class="card">
                <h2>Your department's part</h2>
                <form method="post" class="ap-form">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="done"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <label for="cea-note">Note (optional)</label>
                    <input id="cea-note" type="text" name="note" maxlength="500" placeholder="What was done">
                    <div class="ap-actions cea-decide"><button type="submit" class="btn btn-primary" data-once>Mark done</button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($st === "RETURNED" && $mine): ?>
            <div class="card">
                <h2>Update and resubmit</h2>
                <?php if ($lastComment !== ""): ?><div class="ap-alert cea-warn"><strong>CEO comment:</strong> <?php echo h($lastComment); ?></div><?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="ap-form cea-form" autocomplete="off">
                    <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
                    <input type="hidden" name="action" value="resubmit"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <?php echo cax_fields($old ?: $row + ["involved_list" => array_column($row["involved"] ?? [], "department")], $groups, $accept, $fileHint, true); ?>
                    <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Resubmit to CEO</button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($mine && in_array($st, ["PENDING", "RETURNED"], true)): ?>
            <form method="post" class="cea-cancel" onsubmit="return confirm('Cancel this request? This cannot be undone.');">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                <button type="submit" class="btn btn-danger">Cancel request</button>
            </form>
            <?php endif; ?>
        </div>
        <div class="card">
            <h2>History</h2>
            <?php if (!$logs): ?><p class="ap-muted">No history yet.</p><?php else: ?>
            <ol class="ap-timeline">
                <?php foreach ($logs as $l): ?>
                <li><strong><?php echo h(ucwords(strtolower(str_replace("_", " ", (string)$l["action"])))); ?></strong>
                    <div class="ap-muted"><?php echo h($l["actor_email"]); ?> &middot; <?php echo h(cax_date($l["created_at"], "M j, Y g:i A")); ?></div>
                    <?php if (trim((string)$l["details"]) !== ""): ?><p class="ap-text"><?php echo h($l["details"]); ?></p><?php endif; ?></li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

<?php elseif ($mode === "queue"): ?>
    <div class="ap-stats cea-stats">
        <?php foreach (["PENDING" => "Pending", "APPROVED" => "Approved", "RETURNED" => "Returned", "DECLINED" => "Declined"] as $code => $label): ?>
        <a class="ap-stat <?php echo $filters["status"] === $code ? "on" : ""; ?>" href="?mode=queue&amp;status=<?php echo h($code); ?>"><span class="ap-stat-label"><?php echo h($label); ?></span><span class="ap-stat-value"><?php echo intval($counts[$code]); ?></span></a>
        <?php endforeach; ?>
    </div>
    <form method="get" class="card ap-filters" aria-label="Filter requests">
        <input type="hidden" name="mode" value="queue">
        <div><label for="f-status">Status</label><select id="f-status" name="status"><option value="">All</option><?php foreach (ca_statuses() as $c => $l): ?><option value="<?php echo h($c); ?>" <?php echo $filters["status"] === $c ? "selected" : ""; ?>><?php echo h($l); ?></option><?php endforeach; ?></select></div>
        <div><label for="f-group">Group</label><select id="f-group" name="group"><option value="">All groups</option><?php foreach (array_merge(array_keys($groups), ["OTHER"]) as $g): ?><option value="<?php echo h($g); ?>" <?php echo $filters["group"] === $g ? "selected" : ""; ?>><?php echo h($g); ?></option><?php endforeach; ?></select></div>
        <div><label for="f-section">Section</label><select id="f-section" name="section"><option value="">All sections</option><?php foreach ($groups as $g => $list): ?><optgroup label="<?php echo h($g); ?>"><?php foreach ($list as $d): ?><option value="<?php echo h($d); ?>" <?php echo $filters["section"] === $d ? "selected" : ""; ?>><?php echo h($d); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
        <div><label for="f-prio">Priority</label><select id="f-prio" name="priority"><option value="">All</option><?php foreach (ca_priorities() as $c => $l): ?><option value="<?php echo h($c); ?>" <?php echo $filters["priority"] === $c ? "selected" : ""; ?>><?php echo h($l); ?></option><?php endforeach; ?></select></div>
        <div><label for="f-from">Submitted from</label><input id="f-from" type="date" name="from" value="<?php echo h($filters["from"]); ?>"></div>
        <div><label for="f-to">Submitted to</label><input id="f-to" type="date" name="to" value="<?php echo h($filters["to"]); ?>"></div>
        <div class="ap-grow"><label for="f-q">Search</label><input id="f-q" type="text" name="q" placeholder="Number, name or description" value="<?php echo h($filters["q"]); ?>"></div>
        <div class="ap-actions"><button type="submit" class="btn btn-primary">Apply</button><?php if ($hasFilter): ?><a class="btn btn-light" href="?mode=queue">Reset</a><?php endif; ?></div>
    </form>
    <?php if (!$rows && $loadError === ""): ?>
        <div class="card ap-empty"><strong><?php echo $hasFilter ? "No requests match these filters." : "No requests waiting for a decision."; ?></strong><?php echo $hasFilter ? "Try another status or clear the filters." : "New requests from departments will appear here."; ?></div>
    <?php elseif ($rows): ?>
    <div class="card ap-tablecard">
        <table class="ap-table">
            <thead><tr><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Requested by</th><th scope="col">Description</th><th scope="col">Submitted</th><th scope="col">Needed</th></tr></thead>
            <?php $lastKey = null; foreach ($rows as $r):
                $gKey = (string)($r["requester_group"] ?: "OTHER") . " / " . (string)$r["requester_department"];
                if ($gKey !== $lastKey): if ($lastKey !== null) echo "</tbody>"; $lastKey = $gKey; ?>
            <tbody><tr class="cea-grouprow"><th colspan="7" scope="rowgroup"><?php echo h($gKey); ?></th></tr>
            <?php endif; ?>
                <tr>
                    <td data-label="Request"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($r["approval_no"]); ?></a></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"]); ?></td>
                    <td data-label="Priority"><?php echo cax_prio($r["priority"]); ?></td>
                    <td data-label="Requested by"><?php echo h($r["requester_name"] ?: $r["requester_email"]); ?></td>
                    <td data-label="Description" class="cea-desc"><?php echo h(mb_strimwidth((string)$r["description"], 0, 120, "...")); ?></td>
                    <td data-label="Submitted"><?php echo h(cax_date($r["created_at"])); ?></td>
                    <td data-label="Needed"><?php echo h(cax_date($r["date_needed"])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

<?php else: /* my + involved */ $isInv = $mode === "involved"; ?>
    <?php if (!$rows && $loadError === ""): ?>
        <div class="card ap-empty">
            <?php if ($isInv): ?><strong>Nothing involves your department yet.</strong>Approved requests that involve your department will appear here, open first and done after.
            <?php else: ?><strong>No requests from your department yet.</strong><?php echo $canRequest ? '<a class="btn btn-primary cea-empty-cta" href="?mode=new">New Request</a>' : ""; ?><?php endif; ?>
        </div>
    <?php elseif ($rows): ?>
    <div class="card ap-tablecard">
        <table class="ap-table">
            <caption class="cea-sr"><?php echo $isInv ? "Approved requests that involve your department" : "Requests from your department"; ?></caption>
            <thead><tr><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col"><?php echo $isInv ? "From" : "Requested by"; ?></th><th scope="col">Description</th><th scope="col">Involved</th><th scope="col"><?php echo $isInv ? "Action" : "Submitted"; ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $rid = intval($r["id"]); $doneMine = false; foreach ($r["involved"] ?? [] as $iv) if ($iv["department"] === $actor["department"] && $iv["status"] === "DONE") $doneMine = true; ?>
                <tr>
                    <td data-label="Request"><a class="ap-tno" href="?mode=view&amp;id=<?php echo $rid; ?>"><?php echo h($r["approval_no"]); ?></a></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"]); ?></td>
                    <td data-label="Priority"><?php echo cax_prio($r["priority"]); ?></td>
                    <td data-label="<?php echo $isInv ? "From" : "Requested by"; ?>"><?php echo h($isInv ? $r["requester_department"] : ($r["requester_name"] ?: $r["requester_email"])); ?></td>
                    <td data-label="Description" class="cea-desc"><?php echo h(mb_strimwidth((string)$r["description"], 0, 120, "...")); ?></td>
                    <td data-label="Involved"><?php echo cax_involved($r["involved"] ?? []); ?></td>
                    <?php if ($isInv): ?>
                    <td data-label="Action">
                        <?php if (ca_can_act($r, $actor)): ?>
                        <form method="post" class="cea-done">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="done"><input type="hidden" name="back" value="involved"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                            <label class="cea-sr" for="note-<?php echo $rid; ?>">Note for <?php echo h($r["approval_no"]); ?></label>
                            <input id="note-<?php echo $rid; ?>" type="text" name="note" maxlength="500" placeholder="Note (optional)">
                            <button type="submit" class="btn btn-primary" data-once>Mark done</button>
                        </form>
                        <?php else: ?><span class="ap-muted"><?php echo $doneMine ? "Done" : "Read only"; ?></span><?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td data-label="Submitted"><?php echo h(cax_date($r["created_at"])); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        var b = e.submitter;
        if (f.hasAttribute('data-confirm-decline') && b && b.value === 'DECLINE' && !confirm('Decline this request? The department will see your comment.')) { e.preventDefault(); return; }
        // keep the clicked button's value, then block a second click
        f.querySelectorAll('[data-once]').forEach(function (x) { setTimeout(function () { x.disabled = true; }, 0); });
    });
});
</script>
</body>
</html>
