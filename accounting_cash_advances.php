<?php
/* V2.955 Accounting Phase 2 C: cash advance + liquidation page. Rules live in helpers/accounting_cash_advances.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/accounting_cash_advances.php";

ordesk_require_login();
ordesk_require_module_access("ACCOUNTING_CASH_ADVANCE");
$actor = ca_actor();
$isQueueUser = $actor["is_staff"] || $actor["is_ceo"];

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function cax_flash($type, $msg) { $_SESSION["acc_ca_" . $type] = $msg; }
function cax_take($type) { $k = "acc_ca_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function cax_go($query) { header("Location: accounting_cash_advances.php" . $query); exit; }
function cax_chip($status) {
    $s = strtoupper((string)$status);
    $cls = ["SUBMITTED" => "blue", "RETURNED" => "red", "APPROVED" => "cyan", "RELEASED" => "orange", "LIQ_SUBMITTED" => "blue", "LIQ_RETURNED" => "red", "CLOSED" => "green", "CANCELLED" => "gray"][$s] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(ca_statuses()[$s] ?? $s) . '</span>';
}
function cax_overdue($ca) {
    $g = ca_aging_bucket($ca);
    return $g["overdue"] ? '<span class="ap-chip ap-chip-red">Overdue ' . intval($g["days_over"]) . ' day' . ($g["days_over"] === 1 ? "" : "s") . '</span>' : "";
}
function cax_money($v) { return "PHP " . number_format((float)$v, 2); }
function cax_date($v, $fmt = "M j, Y") { return $v ? date($fmt, strtotime((string)$v)) : "-"; }

$ready = ca_ready($conn);
$defaultMode = $isQueueUser ? "queue" : "my";
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "queue", "view", "resubmit"], true)) $mode = $defaultMode;
if ($mode === "queue" && !$isQueueUser) $mode = "my";
if (($mode === "new" || $mode === "my" || $mode === "resubmit") && $actor["is_ceo"]) $mode = "queue"; // CEO is read-only
if (($mode === "new" || $mode === "resubmit") && !$actor["can_request"]) $mode = $defaultMode;

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["ca_id"] ?? 0);
    try {
        if (in_array($action, ["create", "resubmit", "liquidate"], true)) {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) {
                cax_flash("error", "This form was already submitted.");
                $dup = ap_form_token_ticket($tok);
                cax_go($dup > 0 ? "?mode=view&id=" . $dup : "?mode=my");
            }
            if ($action === "create") {
                $newId = ca_create($conn, $actor, $_POST, $_FILES["files"] ?? null);
                ap_form_token_done($tok, $newId);
                cax_flash("success", "Cash advance request submitted to Accounting.");
                cax_go("?mode=view&id=" . $newId);
            }
            if ($action === "resubmit") {
                ca_resubmit($conn, $actor, $id, $_POST, $_FILES["files"] ?? null);
                cax_flash("success", "Request resubmitted to Accounting.");
            } else {
                ca_submit_liquidation($conn, $actor, $id, $_POST, $_FILES["files"] ?? null);
                cax_flash("success", "Liquidation submitted to Accounting.");
            }
            ap_form_token_done($tok, $id);
        } elseif (in_array($action, ["APPROVE", "RETURN", "RELEASE", "APPROVE_LIQ", "RETURN_LIQ", "CANCEL"], true)) {
            $new = ca_transition($conn, $actor, $id, $action, $_POST["remarks"] ?? "", ["released_amount" => $_POST["released_amount"] ?? "", "released_at" => $_POST["released_at"] ?? "", "release_ref" => $_POST["release_ref"] ?? ""]);
            cax_flash("success", "Cash advance is now " . (ca_statuses()[$new] ?? $new) . ".");
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        cax_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "create") { $_SESSION["acc_ca_old"] = array_intersect_key($_POST, array_flip(["amount", "purpose", "needed_date"])); cax_go("?mode=new"); }
        if ($action === "resubmit") cax_go("?mode=resubmit&id=" . $id);
        if ($action === "liquidate") $_SESSION["acc_ca_old"] = array_intersect_key($_POST, array_flip(["liquidated_amount", "settlement_note"]));
    }
    cax_go($id ? "?mode=view&id=" . $id : "");
}

$filters = [
    "status" => strtoupper((string)($_GET["status"] ?? "")),
    "aging" => (string)($_GET["aging"] ?? ""),
    "q" => trim((string)($_GET["q"] ?? "")),
];
if (!in_array($filters["aging"], ["OVERDUE", "0-7", "8-15", "16-30", "30+"], true)) $filters["aging"] = "";
$ca = null; $reqFiles = []; $liqFiles = []; $logs = []; $rows = []; $summary = null; $overdueCa = null; $loadError = "";
if ($ready) {
    try {
        if ($mode === "view" || $mode === "resubmit") {
            $ca = ca_get($conn, intval($_GET["id"] ?? 0));
            if (!ca_can_view($ca, $actor)) $ca = null;
            if ($ca && $mode === "resubmit" && ((string)$ca["status"] !== "RETURNED" || (!$actor["is_admin"] && (string)$ca["department"] !== $actor["department"]))) {
                cax_go("?mode=view&id=" . intval($ca["id"]));
            }
            if ($ca) { $reqFiles = ca_files($conn, $ca["id"], "REQUEST"); $liqFiles = ca_files($conn, $ca["id"], "LIQUIDATION"); $logs = ca_logs($conn, $ca["id"]); }
        } elseif ($mode === "new") {
            $overdueCa = ca_overdue_for($conn, $actor["user_id"]);
        } else {
            $rows = ca_list($conn, $actor, $filters);
            if ($mode === "my" && $actor["is_staff"]) $rows = array_values(array_filter($rows, fn($r) => (int)$r["created_by"] === $actor["user_id"])); // staff "My" = own requests
            $summary = ca_summary($conn, $actor);
        }
    } catch (RuntimeException $e) {
        error_log("accounting_cash_advances load: " . $e->getMessage());
        $loadError = "Could not load cash advances. Please reload the page.";
    }
}
$old = $_SESSION["acc_ca_old"] ?? [];
unset($_SESSION["acc_ca_old"]);
$success = cax_take("success");
$error = cax_take("error");
$hasFilter = $filters["status"] !== "" || $filters["aging"] !== "" || $filters["q"] !== "";
$backMode = $isQueueUser ? "queue" : "my";
$backLabel = $isQueueUser ? "Back to queue" : "Back to my requests";
$isForm = $mode === "new" || $mode === "resubmit";
$v = $mode === "resubmit" && $ca ? $ca : $old; // form defaults
$accept = ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png";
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
    <title>Cash Advances | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page">
    <div class="card ap-head">
        <div>
            <h1>Cash Advances</h1>
            <p><?php echo $isQueueUser ? "Approve, release and close department cash advances and their liquidations." : "Request a cash advance, then liquidate it with receipts within 15 days of release."; ?></p>
        </div>
        <nav class="ap-tabs" aria-label="Cash Advances">
            <?php if (!$actor["is_ceo"] && $actor["can_request"]): ?><a class="btn btn-primary" href="?mode=new">New Request</a><?php endif; ?>
            <?php if (!$actor["is_ceo"]): ?><a class="btn <?php echo $mode === "my" ? "ap-on" : "btn-light"; ?>" href="?mode=my">My Requests</a><?php endif; ?>
            <?php if ($isQueueUser): ?><a class="btn <?php echo $mode === "queue" ? "ap-on" : "btn-light"; ?>" href="?mode=queue">Cash Advance Queue</a><?php endif; ?>
        </nav>
    </div>

    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>Cash advance tables are not installed yet.</strong>Ask System Admin to import the Cash Advance migration, then reload this page.</div>

<?php elseif ($isForm): ?>
    <?php if ($mode === "resubmit" && !$ca): ?>
        <div class="card ap-empty"><strong>Cash advance not found.</strong><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else: $isResub = $mode === "resubmit"; $blocked = !$isResub && $overdueCa; ?>
    <div class="card">
        <a class="ap-back" href="<?php echo $isResub ? "?mode=view&amp;id=" . intval($ca["id"]) : "?mode=" . h($backMode); ?>">&larr; <?php echo $isResub ? "Back to request" : h($backLabel); ?></a>
        <h2><?php echo $isResub ? "Correct and resubmit " . h($ca["ca_no"]) : "New cash advance request"; ?></h2>
        <?php if ($blocked): ?><div class="ap-alert ap-err" role="alert">You have an overdue cash advance (<a href="?mode=view&amp;id=<?php echo intval($overdueCa["id"]); ?>"><?php echo h($overdueCa["ca_no"]); ?></a>). Liquidate it first before requesting another.</div><?php endif; ?>
        <?php if ($isResub && trim((string)$ca["last_remarks"]) !== ""): ?><div class="ap-alert ap-err"><strong>Accounting remark:</strong> <?php echo h($ca["last_remarks"]); ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="ap-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
            <input type="hidden" name="action" value="<?php echo $isResub ? "resubmit" : "create"; ?>">
            <?php if ($isResub): ?><input type="hidden" name="ca_id" value="<?php echo intval($ca["id"]); ?>"><?php endif; ?>
            <fieldset class="ap-grid">
                <legend>Request details</legend>
                <div><label for="ca-amount">Amount needed (PHP)</label><input id="ca-amount" type="text" name="amount" inputmode="decimal" required placeholder="5,000.00" value="<?php echo h(isset($v["amount"]) ? ($isResub ? number_format((float)$v["amount"], 2, ".", "") : $v["amount"]) : ""); ?>"></div>
                <div><label for="ca-needed">Needed by (optional)</label><input id="ca-needed" type="date" name="needed_date" value="<?php echo h($v["needed_date"] ?? ""); ?>"></div>
                <div class="ap-full"><label for="ca-purpose">Purpose</label><textarea id="ca-purpose" name="purpose" maxlength="5000" required><?php echo h($v["purpose"] ?? ""); ?></textarea></div>
            </fieldset>
            <fieldset class="ap-grid">
                <legend>Supporting files (optional)</legend>
                <div class="ap-full"><label for="ca-files"><?php echo $isResub ? "Add more files" : "Files"; ?></label>
                    <input id="ca-files" type="file" name="files[]" multiple accept="<?php echo h($accept); ?>">
                    <div class="hint">PDF, JPG or PNG. Max 5 files, 10 MB each.<?php echo $isResub ? " Existing files are kept." : ""; ?></div></div>
            </fieldset>
            <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once <?php echo $blocked ? "disabled" : ""; ?>><?php echo $isResub ? "Resubmit to Accounting" : "Submit request"; ?></button>
                <a class="btn btn-light" href="<?php echo $isResub ? "?mode=view&amp;id=" . intval($ca["id"]) : "?mode=" . h($backMode); ?>">Cancel</a></div>
        </form>
    </div>
    <?php endif; ?>

<?php elseif ($mode === "view"): ?>
    <?php if (!$ca): ?>
        <div class="card ap-empty"><strong>Cash advance not found.</strong>It may not exist or belong to another department.<br><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else:
        $st = (string)$ca["status"];
        $final = ca_is_final($st);
        $cid = intval($ca["id"]);
        $own = (int)$ca["created_by"] === $actor["user_id"];
        $myDept = $actor["is_admin"] || (string)$ca["department"] === $actor["department"];
        $isStaff = $actor["is_staff"];
        $canApproveRole = $actor["is_acc_manager"] || $actor["is_admin"];
        $canResubmit = $st === "RETURNED" && $actor["can_request"] && $myDept;
        $canCancel = in_array($st, ["SUBMITTED", "RETURNED", "APPROVED"], true) && ($isStaff || ($own && $actor["can_request"]));
        $canLiquidate = in_array($st, ["RELEASED", "LIQ_RETURNED"], true) && $actor["can_request"] && ($own || $actor["is_admin"]);
        $staffAct = $isStaff && !$own && in_array($st, ["SUBMITTED", "APPROVED", "LIQ_SUBMITTED"], true); // approve / release / return
        $showActions = $canResubmit || $canCancel || $canLiquidate || ($isStaff && in_array($st, ["SUBMITTED", "APPROVED", "LIQ_SUBMITTED"], true));
        $ag = ca_aging_bucket($ca);
        $hasLiq = $ca["liquidated_amount"] !== null;
        $varCents = $hasLiq ? ca_variance($ca["released_amount"], $ca["liquidated_amount"]) : 0;
    ?>
    <div class="card ap-ctx">
        <a class="ap-back" href="?mode=<?php echo h($backMode); ?>">&larr; <?php echo h($backLabel); ?></a>
        <div class="ap-ctx-row">
            <h2><?php echo h($ca["ca_no"]); ?></h2><?php echo cax_chip($st); ?><?php echo cax_overdue($ca); ?>
            <span class="ap-muted"><?php echo h($ca["requested_by_name"] ?: $ca["created_by_email"]); ?> &middot; <?php echo h($ca["department"]); ?></span>
        </div>
        <?php if ($st === "SUBMITTED"): ?><p class="ap-next">Next step: the Accounting manager approves or returns this request.</p>
        <?php elseif ($st === "RETURNED"): ?><p class="ap-next">Next step: the requester corrects the request and resubmits it.</p>
        <?php elseif ($st === "APPROVED"): ?><p class="ap-next">Next step: Accounting releases the cash and records the reference.</p>
        <?php elseif ($st === "RELEASED" || $st === "LIQ_RETURNED"): ?><p class="ap-next">Next step: the requester submits the liquidation with receipts<?php echo $ca["liquidation_due"] ? " by " . h(cax_date($ca["liquidation_due"])) : ""; ?>.</p>
        <?php elseif ($st === "LIQ_SUBMITTED"): ?><p class="ap-next">Next step: the Accounting manager approves or returns the liquidation.</p><?php endif; ?>
    </div>

    <div class="ap-detail">
        <div class="ap-col">
            <div class="card">
                <h2>Request</h2>
                <dl class="ap-facts">
                    <div><dt>Amount requested</dt><dd><strong><?php echo h(cax_money($ca["amount"])); ?></strong></dd></div>
                    <div><dt>Needed by</dt><dd><?php echo h(cax_date($ca["needed_date"])); ?></dd></div>
                    <div><dt>Submitted</dt><dd><?php echo h(cax_date($ca["created_at"], "M j, Y g:i A")); ?></dd></div>
                    <?php if ($ca["approved_at"]): ?><div><dt>Approved</dt><dd><?php echo h(cax_date($ca["approved_at"], "M j, Y g:i A")); ?></dd></div><?php endif; ?>
                    <?php if ($ca["released_at"]): ?>
                    <div><dt>Released</dt><dd><strong><?php echo h(cax_money($ca["released_amount"])); ?></strong> on <?php echo h(cax_date($ca["released_at"])); ?></dd></div>
                    <div><dt>Release reference</dt><dd><?php echo h($ca["release_ref"]); ?></dd></div>
                    <div><dt>Liquidation due</dt><dd><?php echo h(cax_date($ca["liquidation_due"])); ?><?php if ($ag["open"]): ?> <span class="ap-muted">(<?php echo intval($ag["days_since"]); ?> days since release)</span><?php endif; ?></dd></div>
                    <?php endif; ?>
                    <?php if ($hasLiq): ?>
                    <div><dt>Total spent</dt><dd><strong><?php echo h(cax_money($ca["liquidated_amount"])); ?></strong></dd></div>
                    <div><dt>Difference</dt><dd><?php echo $varCents > 0 ? "Excess PHP " . number_format($varCents / 100, 2) . " to return to Accounting" : ($varCents < 0 ? "Shortage PHP " . number_format(-$varCents / 100, 2) . " to reimburse" : "Exact, no difference"); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($ca["closed_at"]): ?><div><dt>Closed</dt><dd><?php echo h(cax_date($ca["closed_at"], "M j, Y g:i A")); ?></dd></div><?php endif; ?>
                </dl>
                <h3>Purpose</h3><p class="ap-text"><?php echo h($ca["purpose"]); ?></p>
                <?php if (trim((string)$ca["settlement_note"]) !== ""): ?><h3>Settlement note</h3><p class="ap-text"><?php echo h($ca["settlement_note"]); ?></p><?php endif; ?>
                <?php if (trim((string)$ca["last_remarks"]) !== ""): ?><h3>Latest remark</h3><p class="ap-text"><?php echo h($ca["last_remarks"]); ?></p><?php endif; ?>
            </div>

            <?php if ($showActions): ?>
            <div class="card">
                <h2>Actions</h2>
                <?php if ($isStaff && $st === "APPROVED" && !$own): ?>
                    <form method="post" class="ap-pay ap-form">
                        <?php echo csrf_field(); ?><input type="hidden" name="ca_id" value="<?php echo $cid; ?>"><input type="hidden" name="action" value="RELEASE">
                        <div><label for="ca-ramt">Released amount (max <?php echo h(number_format((float)$ca["amount"], 2)); ?>)</label><input id="ca-ramt" type="text" name="released_amount" inputmode="decimal" required value="<?php echo h(number_format((float)$ca["amount"], 2, ".", "")); ?>"></div>
                        <div><label for="ca-rat">Release date</label><input id="ca-rat" type="date" name="released_at" max="<?php echo date("Y-m-d"); ?>" value="<?php echo date("Y-m-d"); ?>" required></div>
                        <div><label for="ca-rref">Release reference</label><input id="ca-rref" type="text" name="release_ref" maxlength="80" required></div>
                        <button type="submit" class="btn btn-primary" data-once>Release cash</button>
                    </form>
                <?php endif; ?>

                <?php if ($canLiquidate): ?>
                    <form method="post" enctype="multipart/form-data" class="ap-form ca-liq" data-released="<?php echo h(number_format((float)$ca["released_amount"], 2, ".", "")); ?>">
                        <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
                        <input type="hidden" name="ca_id" value="<?php echo $cid; ?>"><input type="hidden" name="action" value="liquidate">
                        <h3>Submit liquidation</h3>
                        <?php $lv = $old + ["liquidated_amount" => $hasLiq ? number_format((float)$ca["liquidated_amount"], 2, ".", "") : "", "settlement_note" => (string)$ca["settlement_note"]]; ?>
                        <div class="ap-grid">
                            <div><label for="ca-spent">Total spent (PHP)</label><input id="ca-spent" type="text" name="liquidated_amount" inputmode="decimal" required placeholder="0.00" value="<?php echo h($lv["liquidated_amount"]); ?>"></div>
                            <div><label>Released to you</label><div class="ca-static"><?php echo h(cax_money($ca["released_amount"])); ?></div></div>
                            <div class="ap-full"><div class="ca-variance" id="ca-variance" role="status" aria-live="polite">Enter the total spent to see the difference.</div></div>
                            <div class="ap-full"><label for="ca-note" id="ca-note-label">Settlement note</label><textarea id="ca-note" name="settlement_note" maxlength="5000" placeholder="Explain the excess returned or the shortage to reimburse"><?php echo h($lv["settlement_note"]); ?></textarea></div>
                            <div class="ap-full"><label for="ca-rcpt">Receipts<?php echo $liqFiles ? " (add more; " . count($liqFiles) . " already attached)" : " (1 to 20 files)"; ?></label>
                                <input id="ca-rcpt" type="file" name="files[]" multiple <?php echo $liqFiles ? "" : "required"; ?> accept="<?php echo h($accept); ?>">
                                <div class="hint">PDF, JPG or PNG. Max 20 receipts in total, 10 MB each.</div></div>
                        </div>
                        <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Submit liquidation</button></div>
                    </form>
                <?php endif; ?>

                <?php if (($isStaff && in_array($st, ["SUBMITTED", "APPROVED", "LIQ_SUBMITTED"], true)) || $canCancel): ?>
                    <form method="post" class="ap-remarks">
                        <?php echo csrf_field(); ?><input type="hidden" name="ca_id" value="<?php echo $cid; ?>">
                        <label for="ca-remarks"><?php echo $isStaff ? "Remarks (required to return)" : "Reason (optional)"; ?></label>
                        <textarea id="ca-remarks" name="remarks" maxlength="5000"></textarea>
                        <div class="ap-actions">
                            <?php if ($isStaff && in_array($st, ["SUBMITTED", "LIQ_SUBMITTED"], true)): $ap = $st === "SUBMITTED" ? "APPROVE" : "APPROVE_LIQ"; $rt = $st === "SUBMITTED" ? "RETURN" : "RETURN_LIQ"; ?>
                                <?php if ($canApproveRole): ?>
                                    <?php if ($own): ?><button type="button" class="btn btn-primary" disabled aria-describedby="ca-own-note">Approve</button><span id="ca-own-note" class="ap-muted">You cannot process a request you submitted.</span>
                                    <?php else: ?><button type="submit" name="action" value="<?php echo $ap; ?>" class="btn btn-primary"><?php echo $st === "SUBMITTED" ? "Approve request" : "Approve and close"; ?></button><?php endif; ?>
                                <?php endif; ?>
                                <?php if (!$own): ?><button type="submit" name="action" value="<?php echo $rt; ?>" class="btn btn-danger"><?php echo $st === "SUBMITTED" ? "Return for correction" : "Return liquidation"; ?></button><?php endif; ?>
                            <?php endif; ?>
                            <?php if ($canCancel): ?><button type="submit" name="action" value="CANCEL" class="btn btn-light" onclick="return confirm('Cancel this cash advance? This cannot be undone.');">Cancel request</button><?php endif; ?>
                        </div>
                    </form>
                <?php endif; ?>
                <?php if ($canResubmit): ?><div class="ap-actions"><a class="btn btn-primary" href="?mode=resubmit&amp;id=<?php echo $cid; ?>">Correct and resubmit</a></div><?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>History</h2>
                <?php if (!$logs): ?><p class="ap-muted">No history yet.</p><?php endif; ?>
                <ol class="ap-timeline">
                <?php foreach ($logs as $l): ?>
                    <li>
                        <span class="ap-muted"><?php echo h(cax_date($l["created_at"], "M j, Y g:i A")); ?> &middot; <?php echo h($l["updated_by_email"]); ?></span>
                        <div><strong><?php echo h(ucwords(strtolower(str_replace("_", " ", $l["action"])))); ?></strong>
                            <?php if ($l["old_status"] !== $l["new_status"] && $l["new_status"]): ?> <?php echo h(ca_statuses()[$l["old_status"]] ?? "New"); ?> &rarr; <?php echo h(ca_statuses()[$l["new_status"]] ?? $l["new_status"]); ?><?php endif; ?></div>
                        <?php if (trim((string)$l["details"]) !== ""): ?><div class="ap-text"><?php echo h($l["details"]); ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ol>
            </div>
        </div>

        <aside class="ap-col">
            <?php foreach ([["Request files", $reqFiles, "No request files attached."], ["Liquidation receipts", $liqFiles, "No receipts uploaded yet."]] as [$title, $list, $none]): ?>
            <div class="card">
                <h2><?php echo h($title); ?> (<?php echo count($list); ?>)</h2>
                <?php if (!$list): ?><p class="ap-muted"><?php echo h($none); ?></p><?php endif; ?>
                <ul class="ap-files">
                <?php foreach ($list as $f): ?>
                    <li><span><strong><?php echo h($f["original_name"]); ?></strong><br><span class="ap-muted"><?php echo h(number_format(((int)$f["size"]) / 1048576, 2)); ?> MB</span></span>
                        <a class="btn btn-light btn-sm" href="accounting_cash_advance_file.php?id=<?php echo intval($f["id"]); ?>" target="_blank" rel="noopener">Open</a></li>
                <?php endforeach; ?>
                </ul>
            </div>
            <?php endforeach; ?>
        </aside>
    </div>
    <?php endif; ?>

<?php else: /* my / queue lists */ ?>
    <?php $agingChips = ["OVERDUE" => "Overdue", "0-7" => "0-7 days", "8-15" => "8-15 days", "16-30" => "16-30 days", "30+" => "30+ days"]; ?>
    <div class="ca-chips" role="group" aria-label="Filter by days since release">
        <?php foreach ($agingChips as $k => $lbl): ?>
            <a class="ca-chip <?php echo $k === "OVERDUE" ? "ca-chip-red" : ""; ?> <?php echo $filters["aging"] === $k ? "on" : ""; ?>" href="?mode=<?php echo h($mode); ?>&amp;aging=<?php echo urlencode($k); ?>" <?php echo $filters["aging"] === $k ? 'aria-current="true"' : ""; ?>><?php echo h($lbl); ?><?php if ($k === "OVERDUE" && $summary): ?> <strong><?php echo intval($summary["OVERDUE"]); ?></strong><?php endif; ?></a>
        <?php endforeach; ?>
    </div>

    <form method="get" class="card ap-filters">
        <input type="hidden" name="mode" value="<?php echo h($mode); ?>">
        <input type="hidden" name="aging" value="<?php echo h($filters["aging"]); ?>">
        <div><label for="f-status">Status</label><select id="f-status" name="status"><option value="">All</option>
            <?php foreach (ca_statuses() as $k => $lbl): ?><option value="<?php echo h($k); ?>" <?php echo $filters["status"] === $k ? "selected" : ""; ?>><?php echo h($lbl); ?></option><?php endforeach; ?></select></div>
        <div class="ap-grow"><label for="f-q">Search</label><input id="f-q" type="text" name="q" maxlength="100" placeholder="CA number or requester" value="<?php echo h($filters["q"]); ?>"></div>
        <div class="ap-actions"><button type="submit" class="btn btn-primary">Apply</button><?php if ($hasFilter): ?><a class="btn btn-light" href="?mode=<?php echo h($mode); ?>">Clear</a><?php endif; ?></div>
    </form>

    <div class="card ap-tablecard">
        <?php if (!$rows): ?>
            <div class="ap-empty"><strong>No cash advances match these filters.</strong><?php echo $hasFilter ? "Clear the filters to see every cash advance." : ($mode === "my" && $actor["can_request"] ? "Use New Request to ask Accounting for a cash advance." : "New cash advances will appear here."); ?></div>
        <?php else: ?>
        <div class="table-wrap">
        <table class="ap-table">
            <thead><tr><th>Cash advance</th><th>Requester</th><th>Dept</th><th class="ap-num">Amount</th><th class="ap-num">Released</th><th>Status</th><th>Liquidate by</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td data-label="Cash advance"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($r["ca_no"]); ?></a></td>
                    <td data-label="Requester"><?php echo h($r["requested_by_name"] ?: $r["created_by_email"]); ?></td>
                    <td data-label="Dept"><?php echo h($r["department"]); ?></td>
                    <td data-label="Amount" class="ap-num"><?php echo h(number_format((float)$r["amount"], 2)); ?></td>
                    <td data-label="Released" class="ap-num"><?php echo $r["released_amount"] !== null ? h(number_format((float)$r["released_amount"], 2)) : "-"; ?></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"]); ?> <?php echo cax_overdue($r); ?></td>
                    <td data-label="Liquidate by"><?php echo h(cax_date($r["liquidation_due"])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('form.ap-form').forEach(function (f) {
    f.addEventListener('submit', function () { var b = f.querySelector('[data-once]'); if (b) setTimeout(function () { b.disabled = true; }, 0); });
});
(function () { // live variance (integer centavos, same rule as ca_variance)
    var f = document.querySelector('form.ca-liq'); if (!f) return;
    var spent = document.getElementById('ca-spent'), box = document.getElementById('ca-variance'), note = document.getElementById('ca-note'), lbl = document.getElementById('ca-note-label');
    var cents = function (s) { s = String(s).replace(/,/g, '').trim(); return /^\d+(\.\d{1,2})?$/.test(s) ? Math.round(parseFloat(s) * 100) : null; };
    var money = function (c) { return 'PHP ' + (Math.abs(c) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function update() {
        var s = cents(spent.value), rel = cents(f.dataset.released);
        box.className = 'ca-variance';
        if (s === null) { box.textContent = 'Enter the total spent to see the difference.'; note.required = false; lbl.textContent = 'Settlement note'; return; }
        var d = rel - s;
        if (d > 0) { box.classList.add('ca-var-excess'); box.textContent = 'Excess ' + money(d) + ': return this cash to Accounting.'; }
        else if (d < 0) { box.classList.add('ca-var-short'); box.textContent = 'Shortage ' + money(d) + ': Accounting reimburses this amount.'; }
        else { box.classList.add('ca-var-exact'); box.textContent = 'Exact: no difference.'; }
        note.required = d !== 0; lbl.textContent = d !== 0 ? 'Settlement note (required)' : 'Settlement note';
    }
    spent.addEventListener('input', update); update();
})();
</script>
</body>
</html>
