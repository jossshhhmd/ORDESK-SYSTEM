<?php
/* V2.949 Accounting Phase 1: payment requests (submit -> review -> approve -> paid). Rules live in helpers/accounting_payments.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/accounting_payments.php";
require_once __DIR__ . "/helpers/ceo_approvals.php"; // ca_display_no for the LGT number

ordesk_require_login();
ordesk_require_module_access("ACCOUNTING_PAYMENTS");
$actor = ap_actor();
$isQueueUser = $actor["is_staff"] || $actor["is_ceo"];

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function apx_flash($type, $msg) { $_SESSION["acc_pay_" . $type] = $msg; }
function apx_take($type) { $k = "acc_pay_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function apx_go($query) { header("Location: accounting_payments.php" . $query); exit; }
function apx_chip($status) {
    $s = strtoupper((string)$status);
    $cls = ["SUBMITTED" => "blue", "IN_REVIEW" => "orange", "FOR_LGT" => "orange", "RETURNED" => "red", "APPROVED" => "cyan", "PAID" => "green", "CANCELLED" => "gray"][$s] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(ap_statuses()[$s] ?? $s) . '</span>';
}
function apx_money($v) { return "PHP " . number_format((float)$v, 2); }
function apx_date($v, $fmt = "M j, Y") { return $v ? date($fmt, strtotime((string)$v)) : "-"; }

$ready = ap_ready($conn);
$noticeOn = $ready && ap_notice_ready($conn); // false until SQL V2_954 is imported
$defaultMode = $isQueueUser ? "queue" : "my";
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "queue", "view", "resubmit"], true)) $mode = $defaultMode;
if ($mode === "queue" && !$isQueueUser) $mode = "my";
if (($mode === "new" || $mode === "my" || $mode === "resubmit") && $actor["is_ceo"]) $mode = "queue"; // CEO is read-only
if (($mode === "new" || $mode === "resubmit") && !$actor["can_request"]) $mode = $defaultMode;

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["ticket_id"] ?? 0);
    try {
        if ($action === "create" || $action === "resubmit") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) {
                apx_flash("error", "This request was already submitted.");
                $dup = ap_form_token_ticket($tok);
                apx_go($dup > 0 ? "?mode=view&id=" . $dup : "?mode=my");
            }
            if ($action === "create") {
                $newId = ap_create($conn, $actor, $_POST, $_FILES["files"] ?? null);
                ap_form_token_done($tok, $newId);
                apx_flash("success", "Payment request submitted to Accounting.");
                apx_go("?mode=view&id=" . $newId);
            }
            ap_resubmit($conn, $actor, $id, $_POST, $_FILES["files"] ?? null);
            ap_form_token_done($tok, $id);
            apx_flash("success", "Request resubmitted to Accounting.");
        } elseif ($action === "SEND_LGT") {
            $lgtNo = ap_send_lgt($conn, $actor, $id);
            apx_flash("success", "Sent to LGT" . ($lgtNo ? " as " . $lgtNo : "") . ".");
        } elseif ($action === "add_2307") {
            $m = ap_add_2307($conn, $actor, $id, $_FILES["files"] ?? null);
            apx_flash("success", $m !== "" ? $m : "BIR 2307 uploaded.");
        } elseif ($action === "resend_notice") {
            ap_resend_notice($conn, $actor, $id);
            apx_flash("success", "Supplier notice resend attempted.");
        } elseif ($action === "assign") {
            ap_assign($conn, $actor, $id, intval($_POST["handler_id"] ?? 0));
            apx_flash("success", "Handler updated.");
        } elseif ($action === "remark") {
            ap_remark($conn, $actor, $id, $_POST["remarks"] ?? "");
            apx_flash("success", "Remark added.");
        } elseif (in_array($action, ["START_REVIEW", "RETURN", "APPROVE", "MARK_PAID", "CANCEL"], true)) {
            $new = ap_transition($conn, $actor, $id, $action, $_POST["remarks"] ?? "", ["netsuite_ref" => $_POST["netsuite_ref"] ?? "", "paid_at" => $_POST["paid_at"] ?? "", "disbursement_ref" => $_POST["disbursement_ref"] ?? ""]);
            $note = "";
            if ($new === "PAID" && ap_notice_ready($conn)) {
                try { // mail failure must never undo PAID
                    $note = ["SENT" => " Supplier notice sent.", "HELD" => " Supplier notice held: BIR 2307 missing.", "FAILED" => " Supplier notice failed; use Resend.", "OFF" => " Supplier email is turned off."][ap_send_notice($conn, $actor, $id)] ?? "";
                } catch (Throwable $e) { $note = " Supplier notice failed; use Resend."; }
            }
            apx_flash("success", "Request is now " . (ap_statuses()[$new] ?? $new) . "." . $note);
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        apx_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "create") { $_SESSION["acc_pay_old"] = array_intersect_key($_POST, array_flip(["payee", "amount", "purpose", "due_date", "cost_ref", "doc_type", "supplier_email", "needs_2307"])); apx_go("?mode=new"); }
        if ($action === "resubmit") apx_go("?mode=resubmit&id=" . $id);
    }
    apx_go($id ? "?mode=view&id=" . $id : "");
}

$filters = [
    "status" => strtoupper((string)($_GET["status"] ?? "")),
    "department" => strtoupper(trim((string)($_GET["department"] ?? ""))),
    "handler_id" => intval($_GET["handler_id"] ?? 0),
    "q" => trim((string)($_GET["q"] ?? "")),
];
$ticket = null; $files = []; $logs = []; $rows = []; $summary = null; $handlers = []; $departments = []; $loadError = "";
if ($ready) {
    try {
        if ($mode === "view" || $mode === "resubmit") {
            $ticket = ap_get($conn, intval($_GET["id"] ?? 0));
            if (!ap_can_view($ticket, $actor)) $ticket = null;
            if ($ticket && $mode === "resubmit" && ((string)$ticket["status"] !== "RETURNED" || (!$actor["is_admin"] && (string)$ticket["department"] !== $actor["department"]))) {
                apx_go("?mode=view&id=" . intval($ticket["id"]));
            }
            if ($ticket) { $files = ap_files($conn, $ticket["id"]); $logs = ap_logs($conn, $ticket["id"]); }
            if ($ticket && $actor["is_staff"] && $mode === "view") $handlers = ap_handlers($conn);
        } elseif ($mode !== "new") {
            if ($mode === "queue") $handlers = ap_handlers($conn);
            else { $filters["department"] = ""; $filters["handler_id"] = 0; }
            $rows = ap_list($conn, $actor, $filters);
            if ($mode === "my" && $actor["is_staff"]) $rows = array_values(array_filter($rows, fn($r) => (int)$r["created_by"] === $actor["user_id"])); // staff "My" = own submissions
            $summary = ap_summary($conn, $actor);
            if ($mode === "queue") foreach (ap_rows($conn, "SELECT DISTINCT department FROM acc_payment_tickets WHERE department<>'' ORDER BY department") as $d) $departments[] = $d["department"];
        }
    } catch (RuntimeException $e) {
        error_log("accounting_payments load: " . $e->getMessage());
        $loadError = "Could not load payment requests. Please reload the page.";
    }
}
$old = $_SESSION["acc_pay_old"] ?? [];
unset($_SESSION["acc_pay_old"]);
$success = apx_take("success");
$error = apx_take("error");
$hasFilter = $filters["status"] !== "" || $filters["department"] !== "" || $filters["handler_id"] !== 0 || $filters["q"] !== "";
$backMode = $isQueueUser ? "queue" : "my";
$backLabel = $isQueueUser ? "Back to queue" : "Back to my requests";
$isForm = $mode === "new" || $mode === "resubmit";
$v = $mode === "resubmit" && $ticket ? $ticket : $old; // form defaults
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
    <title>Payment Requests | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page">
    <div class="card ap-head">
        <div>
            <h1>Payment Requests</h1>
            <p><?php echo $isQueueUser ? "Review, approve and pay department payment requests." : "Send payment requests to Accounting and track their status."; ?></p>
        </div>
        <nav class="ap-tabs" aria-label="Payment Requests">
            <?php if (!$actor["is_ceo"] && $actor["can_request"]): ?><a class="btn btn-primary" href="?mode=new">New Request</a><?php endif; ?>
            <?php if (!$actor["is_ceo"]): ?><a class="btn <?php echo $mode === "my" ? "ap-on" : "btn-light"; ?>" href="?mode=my">My Requests</a><?php endif; ?>
            <?php if ($isQueueUser): ?><a class="btn <?php echo $mode === "queue" ? "ap-on" : "btn-light"; ?>" href="?mode=queue">Payment Queue</a><?php endif; ?>
        </nav>
    </div>

    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>Accounting tables are not installed yet.</strong>Ask System Admin to import the Accounting payment migration, then reload this page.</div>

<?php elseif ($isForm): ?>
    <?php if ($mode === "resubmit" && !$ticket): ?>
        <div class="card ap-empty"><strong>Payment request not found.</strong><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else: $isResub = $mode === "resubmit"; ?>
    <div class="card">
        <a class="ap-back" href="<?php echo $isResub ? "?mode=view&amp;id=" . intval($ticket["id"]) : "?mode=" . h($backMode); ?>">&larr; <?php echo $isResub ? "Back to request" : h($backLabel); ?></a>
        <h2><?php echo $isResub ? "Correct and resubmit " . h($ticket["ticket_no"]) : "New payment request"; ?></h2>
        <?php if ($isResub && trim((string)$ticket["last_remarks"]) !== ""): ?><div class="ap-alert ap-err"><strong>Accounting remark:</strong> <?php echo h($ticket["last_remarks"]); ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="ap-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
            <input type="hidden" name="action" value="<?php echo $isResub ? "resubmit" : "create"; ?>">
            <?php if ($isResub): ?><input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>"><?php endif; ?>
            <fieldset class="ap-grid">
                <legend>Request details</legend>
                <div><label for="ap-payee">Payee</label><input id="ap-payee" type="text" name="payee" maxlength="180" required value="<?php echo h($v["payee"] ?? ""); ?>"></div>
                <div><label for="ap-amount">Amount (PHP)</label><input id="ap-amount" type="text" name="amount" inputmode="decimal" required placeholder="12,500.00" value="<?php echo h(isset($v["amount"]) ? ($isResub ? number_format((float)$v["amount"], 2, ".", "") : $v["amount"]) : ""); ?>"></div>
                <div><label for="ap-due">Due date (optional)</label><input id="ap-due" type="date" name="due_date" value="<?php echo h($v["due_date"] ?? ""); ?>"></div>
                <div><label for="ap-cost">Cost reference (optional)</label><input id="ap-cost" type="text" name="cost_ref" maxlength="120" value="<?php echo h($v["cost_ref"] ?? ""); ?>"></div>
                <div class="ap-full"><label for="ap-purpose">Purpose</label><textarea id="ap-purpose" name="purpose" maxlength="5000" required><?php echo h($v["purpose"] ?? ""); ?></textarea></div>
                <?php if ($noticeOn): ?>
                <div><label for="ap-semail">Supplier email (optional)</label><input id="ap-semail" type="email" name="supplier_email" maxlength="190" value="<?php echo h($v["supplier_email"] ?? ""); ?>"></div>
                <div class="ap-check"><label><input type="checkbox" name="needs_2307" value="1" <?php echo !empty($v["needs_2307"]) ? "checked" : ""; ?>> BIR 2307 applicable</label></div>
                <?php endif; ?>
            </fieldset>
            <fieldset class="ap-grid">
                <legend>Supporting files</legend>
                <?php if (!$isResub): ?>
                <div><label for="ap-doctype">Main document</label>
                    <select id="ap-doctype" name="doc_type"><option value="INVOICE" <?php echo ($v["doc_type"] ?? "") !== "QUOTATION" ? "selected" : ""; ?>>Invoice</option><option value="QUOTATION" <?php echo ($v["doc_type"] ?? "") === "QUOTATION" ? "selected" : ""; ?>>Quotation</option></select></div>
                <?php endif; ?>
                <div class="ap-full"><label for="ap-files"><?php echo $isResub ? "Add more files (optional)" : "Files (invoice or quotation required)"; ?></label>
                    <input id="ap-files" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" <?php echo $isResub ? "" : "required"; ?>>
                    <div class="hint">PDF, JPG or PNG. Max 5 files, 10 MB each.<?php echo $isResub ? " Existing files are kept." : ""; ?></div></div>
            </fieldset>
            <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once><?php echo $isResub ? "Resubmit to Accounting" : "Submit request"; ?></button>
                <a class="btn btn-light" href="<?php echo $isResub ? "?mode=view&amp;id=" . intval($ticket["id"]) : "?mode=" . h($backMode); ?>">Cancel</a></div>
        </form>
        <script>document.querySelectorAll('form.ap-form').forEach(function(f){f.addEventListener('submit',function(){var b=f.querySelector('[data-once]');if(b)setTimeout(function(){b.disabled=true;},0);});});</script>
    </div>
    <?php endif; ?>

<?php elseif ($mode === "view"): ?>
    <?php if (!$ticket): ?>
        <div class="card ap-empty"><strong>Payment request not found.</strong>It may not exist or belong to another department.<br><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else:
        $st = (string)$ticket["status"];
        $final = ap_is_final($st);
        $own = (int)$ticket["created_by"] === $actor["user_id"];
        $myDept = $actor["is_admin"] || (string)$ticket["department"] === $actor["department"];
        $canResubmit = $st === "RETURNED" && $actor["can_request"] && $myDept;
        $canCancelReq = !$actor["is_staff"] && $own && $actor["can_request"] && $myDept &&in_array($st, ["SUBMITTED", "RETURNED"], true);
        $canApproveRole = !empty($actor["is_acc_approver"]) || $actor["is_admin"];
        $tid = intval($ticket["id"]);
        $needsLgt = ap_needs_lgt($ticket);
        $caId = (int)($ticket["ceo_approval_id"] ?? 0); // column missing before the LGT SQL import
        $lgtNo = "";
        if ($caId > 0) { $lr = ap_rows($conn, "SELECT approval_no FROM ceo_approvals WHERE id=? LIMIT 1", "i", $caId); $lgtNo = $lr ? ca_display_no($lr[0]["approval_no"]) : ""; }
        $lgtReady = ap_lgt_ready($conn);
    ?>
    <div class="card ap-ctx">
        <a class="ap-back" href="?mode=<?php echo h($backMode); ?>">&larr; <?php echo h($backLabel); ?></a>
        <div class="ap-ctx-row">
            <h2><?php echo h($ticket["ticket_no"]); ?></h2><?php echo apx_chip($st); ?>
            <span class="ap-muted">Handler: <?php echo h($ticket["handler_email"] ?: "Unassigned"); ?></span>
        </div>
        <?php if ($st === "RETURNED"): ?><p class="ap-next">Next step: the requesting department corrects this request and resubmits it.</p>
        <?php elseif ($st === "SUBMITTED"): ?><p class="ap-next">Next step: Accounting starts the review.</p>
        <?php elseif ($st === "IN_REVIEW"): ?><p class="ap-next"><?php echo $needsLgt ? "Next step: the amount is PHP 50,000.00 or more, so Accounting sends this request to LGT." : "Next step: the Accounting TC approves, or Accounting sends it to LGT or returns it."; ?></p>
        <?php elseif ($st === "FOR_LGT"): ?><p class="ap-next">Next step: waiting for LGT approval<?php echo $lgtNo !== "" ? " (" . h($lgtNo) . ")" : ""; ?>.</p>
        <?php elseif ($st === "APPROVED"): ?><p class="ap-next"><?php echo $lgtNo !== "" ? "Approved by LGT. " : ""; ?>Next step: Accounting pays and records the NetSuite reference.</p><?php endif; ?>
    </div>

    <div class="ap-detail">
        <div class="ap-col">
            <div class="card">
                <h2>Request</h2>
                <dl class="ap-facts">
                    <div><dt>Payee</dt><dd><?php echo h($ticket["payee"]); ?></dd></div>
                    <div><dt>Amount</dt><dd><strong><?php echo h(apx_money($ticket["amount"])); ?></strong></dd></div>
                    <div><dt>Due date</dt><dd><?php echo h(apx_date($ticket["due_date"])); ?></dd></div>
                    <div><dt>Department</dt><dd><?php echo h($ticket["department"]); ?></dd></div>
                    <div><dt>Requested by</dt><dd><?php echo h($ticket["requested_by_name"] ?: $ticket["created_by_email"]); ?></dd></div>
                    <div><dt>Submitted</dt><dd><?php echo h(apx_date($ticket["created_at"], "M j, Y g:i A")); ?></dd></div>
                    <?php if ($lgtNo !== ""): ?><div><dt>LGT request</dt><dd><a href="ceo_approvals.php?mode=view&amp;id=<?php echo $caId; ?>"><?php echo h($lgtNo); ?></a></dd></div><?php endif; ?>
                    <?php if ($ticket["cost_ref"]): ?><div><dt>Cost reference</dt><dd><?php echo h($ticket["cost_ref"]); ?></dd></div><?php endif; ?>
                    <?php if ($ticket["netsuite_ref"]): ?><div><dt>NetSuite ref</dt><dd><?php echo h($ticket["netsuite_ref"]); ?> (paid <?php echo h(apx_date($ticket["paid_at"])); ?>)</dd></div><?php endif; ?>
                </dl>
                <?php if ($noticeOn): $ns = ap_notice_status($conn, $tid); ?>
                    <?php if ($ticket["supplier_email"]): ?><dl class="ap-facts"><div><dt>Supplier email</dt><dd><?php echo h($ticket["supplier_email"]); ?><?php echo !empty($ticket["needs_2307"]) ? " (BIR 2307 required)" : ""; ?></dd></div><?php if ($ticket["disbursement_ref"]): ?><div><dt>Disbursement ref</dt><dd><?php echo h($ticket["disbursement_ref"]); ?></dd></div><?php endif; ?></dl><?php endif; ?>
                    <?php if ($ns !== "" || ($actor["is_staff"] && $ticket["supplier_email"])): ?>
                    <div class="ap-notice">
                        <?php if ($ns !== ""): ?><span>Supplier notice: <?php echo h($ns); ?></span><?php endif; ?>
                        <?php if ($actor["is_staff"] && $st === "PAID" && $ticket["supplier_email"]): ?>
                        <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="resend_notice"><button type="submit" class="btn btn-light">Resend</button></form>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($actor["is_staff"] && $ticket["supplier_email"] && !empty($ticket["needs_2307"]) && $st !== "CANCELLED"): ?>
                    <form method="post" enctype="multipart/form-data" class="ap-notice">
                        <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="add_2307">
                        <label for="ap-2307">BIR 2307 file</label><input id="ap-2307" type="file" name="files[]" multiple required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                        <button type="submit" class="btn btn-light">Upload 2307</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
                <h3>Purpose</h3><p class="ap-text"><?php echo h($ticket["purpose"]); ?></p>
                <?php if (trim((string)$ticket["last_remarks"]) !== ""): ?><h3>Latest remark</h3><p class="ap-text"><?php echo h($ticket["last_remarks"]); ?></p><?php endif; ?>
            </div>

            <?php if (!$final || $canResubmit || $canCancelReq): ?>
            <div class="card">
                <h2>Actions</h2>
                <?php if ($actor["is_staff"] && !$final): ?>
                    <form method="post" class="ap-assign">
                        <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="assign">
                        <label for="ap-handler">Handler</label>
                        <select id="ap-handler" name="handler_id">
                            <option value="<?php echo intval($actor["user_id"]); ?>">Assign to me</option>
                            <?php foreach ($handlers as $u): if ((int)$u["id"] === $actor["user_id"]) continue; ?><option value="<?php echo intval($u["id"]); ?>" <?php echo (int)$ticket["handler_id"] === (int)$u["id"] ? "selected" : ""; ?>><?php echo h($u["full_name"] ?: $u["email"]); ?></option><?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-light">Assign</button>
                    </form>
                    <?php if ($st === "APPROVED"): ?>
                    <form method="post" class="ap-pay">
                        <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="MARK_PAID">
                        <div><label for="ap-ref">NetSuite reference</label><input id="ap-ref" type="text" name="netsuite_ref" maxlength="80" required></div>
                        <?php if ($noticeOn): ?><div><label for="ap-disb">Disbursement reference (optional)</label><input id="ap-disb" type="text" name="disbursement_ref" maxlength="80"></div><?php endif; ?>
                        <div><label for="ap-paid">Paid date</label><input id="ap-paid" type="date" name="paid_at" max="<?php echo date("Y-m-d"); ?>" value="<?php echo date("Y-m-d"); ?>" required></div>
                        <button type="submit" class="btn btn-primary">Mark as paid</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (($actor["is_staff"] && !$final) || $canCancelReq): ?>
                    <form method="post" class="ap-remarks">
                        <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>">
                        <label for="ap-remarks"><?php echo $actor["is_staff"] ? "Remarks (required to return)" : "Reason (optional)"; ?></label>
                        <textarea id="ap-remarks" name="remarks" maxlength="5000"></textarea>
                        <div class="ap-actions">
                            <?php if ($actor["is_staff"]): ?>
                                <?php if ($st === "SUBMITTED"): ?><button type="submit" name="action" value="START_REVIEW" class="btn btn-light">Start review</button><?php endif; ?>
                                <?php if ($st === "IN_REVIEW" && !$needsLgt && $canApproveRole): ?>
                                    <?php if ($own): ?><button type="button" class="btn btn-primary" disabled aria-describedby="ap-own-note">Approve</button><span id="ap-own-note" class="ap-muted">You cannot approve a request you submitted.</span>
                                    <?php else: ?><button type="submit" name="action" value="APPROVE" class="btn btn-primary">Approve</button><?php endif; ?>
                                <?php endif; ?>
                                <?php if ($st === "IN_REVIEW" && !$own): ?>
                                    <?php if ($lgtReady): ?><button type="submit" name="action" value="SEND_LGT" class="btn <?php echo $needsLgt ? "btn-primary" : "btn-light"; ?>"<?php echo $needsLgt ? ' title="Amount is PHP 50,000 or more"' : ""; ?>>Send to LGT</button>
                                    <?php else: ?><button type="button" class="btn btn-light" disabled aria-describedby="ap-lgt-note">Send to LGT</button><span id="ap-lgt-note" class="ap-muted">LGT link is not installed yet.</span><?php endif; ?>
                                <?php endif; ?>
                                <?php if (in_array($st, ["SUBMITTED", "IN_REVIEW"], true)): ?><button type="submit" name="action" value="RETURN" class="btn btn-danger">Return for correction</button><?php endif; ?>
                                <button type="submit" name="action" value="remark" class="btn btn-light">Add remark</button>
                            <?php endif; ?>
                            <?php if ($own): ?><button type="submit" name="action" value="CANCEL" class="btn btn-light" onclick="return confirm('Cancel this payment request? This cannot be undone.');">Cancel request</button><?php endif; ?>
                        </div>
                    </form>
                <?php endif; ?>
                <?php if ($canResubmit): ?><div class="ap-actions"><a class="btn btn-primary" href="?mode=resubmit&amp;id=<?php echo $tid; ?>">Correct and resubmit</a></div><?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>History</h2>
                <?php if (!$logs): ?><p class="ap-muted">No history yet.</p><?php endif; ?>
                <ol class="ap-timeline">
                <?php foreach ($logs as $l): ?>
                    <li>
                        <span class="ap-muted"><?php echo h(apx_date($l["created_at"], "M j, Y g:i A")); ?> &middot; <?php echo h($l["updated_by_email"]); ?></span>
                        <div><strong><?php echo h(str_replace("Lgt", "LGT", ucwords(strtolower(str_replace("_", " ", $l["action"]))))); ?></strong>
                            <?php if ($l["old_status"] !== $l["new_status"] && $l["new_status"]): ?> <?php echo h(ap_statuses()[$l["old_status"]] ?? "New"); ?> &rarr; <?php echo h(ap_statuses()[$l["new_status"]] ?? $l["new_status"]); ?><?php endif; ?></div>
                        <?php if (trim((string)$l["details"]) !== ""): ?><div class="ap-text"><?php echo h($l["details"]); ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ol>
            </div>
        </div>

        <aside class="ap-col">
            <div class="card">
                <h2>Files (<?php echo count($files); ?>)</h2>
                <?php if (!$files): ?><p class="ap-muted">No files attached.</p><?php endif; ?>
                <ul class="ap-files">
                <?php foreach ($files as $f): ?>
                    <li><span><strong><?php echo h($f["original_name"]); ?></strong><br><span class="ap-muted"><?php echo h(ucfirst(strtolower((string)$f["doc_type"]))); ?> &middot; <?php echo h(number_format(((int)$f["size"]) / 1048576, 2)); ?> MB</span></span>
                        <a class="btn btn-light btn-sm" href="accounting_payment_file.php?id=<?php echo intval($f["id"]); ?>" target="_blank" rel="noopener">Open</a></li>
                <?php endforeach; ?>
                </ul>
            </div>
        </aside>
    </div>
    <?php endif; ?>

<?php else: /* my / queue lists */ ?>
    <?php if ($summary): $chips = ["SUBMITTED", "IN_REVIEW", "FOR_LGT", "RETURNED", "APPROVED"]; ?>
    <div class="ap-stats">
        <?php foreach ($chips as $c): ?>
            <a class="ap-stat <?php echo $filters["status"] === $c ? "on" : ""; ?>" href="?mode=<?php echo h($mode); ?>&amp;status=<?php echo h($c); ?>"><span class="ap-stat-label"><?php echo h(ap_statuses()[$c]); ?></span><span class="ap-stat-value"><?php echo intval($summary[$c] ?? 0); ?></span></a>
        <?php endforeach; ?>
        <a class="ap-stat <?php echo $filters["status"] === "PAID" ? "on" : ""; ?>" href="?mode=<?php echo h($mode); ?>&amp;status=PAID"><span class="ap-stat-label">Paid this month</span><span class="ap-stat-value"><?php echo intval($summary["PAID_MONTH"]); ?></span></a>
    </div>
    <?php endif; ?>

    <form method="get" class="card ap-filters">
        <input type="hidden" name="mode" value="<?php echo h($mode); ?>">
        <div><label for="f-status">Status</label><select id="f-status" name="status"><option value="">All</option>
            <?php foreach (ap_statuses() as $k => $lbl): ?><option value="<?php echo h($k); ?>" <?php echo $filters["status"] === $k ? "selected" : ""; ?>><?php echo h($lbl); ?></option><?php endforeach; ?></select></div>
        <?php if ($mode === "queue"): ?>
        <div><label for="f-dept">Department</label><select id="f-dept" name="department"><option value="">All</option>
            <?php foreach ($departments as $d): ?><option value="<?php echo h($d); ?>" <?php echo $filters["department"] === strtoupper($d) ? "selected" : ""; ?>><?php echo h($d); ?></option><?php endforeach; ?></select></div>
        <div><label for="f-handler">Handler</label><select id="f-handler" name="handler_id"><option value="0">All</option><option value="-1" <?php echo $filters["handler_id"] === -1 ? "selected" : ""; ?>>Unassigned</option>
            <?php foreach ($handlers as $u): ?><option value="<?php echo intval($u["id"]); ?>" <?php echo $filters["handler_id"] === (int)$u["id"] ? "selected" : ""; ?>><?php echo h($u["full_name"] ?: $u["email"]); ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="ap-grow"><label for="f-q">Search</label><input id="f-q" type="text" name="q" maxlength="100" placeholder="Ticket no. or payee" value="<?php echo h($filters["q"]); ?>"></div>
        <div class="ap-actions"><button type="submit" class="btn btn-primary">Apply</button><?php if ($hasFilter): ?><a class="btn btn-light" href="?mode=<?php echo h($mode); ?>">Clear</a><?php endif; ?></div>
    </form>

    <div class="card ap-tablecard">
        <?php if (!$rows): ?>
            <div class="ap-empty"><strong>No payment requests match these filters.</strong><?php echo $hasFilter ? "Clear the filters to see every request." : ($mode === "my" && $actor["can_request"] ? "Use New Request to send one to Accounting." : "New requests will appear here."); ?></div>
        <?php else: ?>
        <div class="table-wrap">
        <table class="ap-table">
            <thead><tr><th>Ticket</th><th>Payee</th><th>Dept</th><th class="ap-num">Amount</th><th>Due</th><th>Status</th><th>Handler</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td data-label="Ticket"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($r["ticket_no"]); ?></a></td>
                    <td data-label="Payee"><?php echo h($r["payee"]); ?></td>
                    <td data-label="Dept"><?php echo h($r["department"]); ?></td>
                    <td data-label="Amount" class="ap-num"><?php echo h(number_format((float)$r["amount"], 2)); ?></td>
                    <td data-label="Due"><?php echo h(apx_date($r["due_date"])); ?></td>
                    <td data-label="Status"><?php echo apx_chip($r["status"]); ?></td>
                    <td data-label="Handler"><?php echo h($r["handler_email"] ?: "Unassigned"); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
</body>
</html>
