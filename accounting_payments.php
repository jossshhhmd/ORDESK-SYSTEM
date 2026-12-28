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
require_once __DIR__ . "/helpers/log_approvals.php"; // loa_display_no for the LOG number

ordesk_require_login();
ordesk_require_module_access("ACCOUNTING_PAYMENTS");
$actor = ap_actor();
$isQueueUser = $actor["is_staff"] || $actor["is_ceo"];
$isCash = !empty($actor["is_cash"]); // Cash Management section: pays releases only
$isTreasury = $isQueueUser || $isCash;

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function apx_flash($type, $msg) { $_SESSION["acc_pay_" . $type] = $msg; }
function apx_take($type) { $k = "acc_pay_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function apx_go($query) { header("Location: accounting_payments.php" . $query); exit; }
function apx_chip($status) {
    $s = strtoupper((string)$status);
    $cls = ["SUBMITTED" => "blue", "IN_REVIEW" => "orange", "FOR_LGT" => "orange", "FOR_LOG" => "orange", "RETURNED" => "red", "APPROVED" => "cyan", "FOR_TREASURY" => "orange", "PAID" => "green", "CANCELLED" => "gray"][$s] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(ap_statuses()[$s] ?? $s) . '</span>';
}
function apx_money($v) { return "PHP " . number_format((float)$v, 2); }
function apx_date($v, $fmt = "M j, Y") { return $v ? date($fmt, strtotime((string)$v)) : "-"; }

$ready = ap_ready($conn);
$noticeOn = $ready && ap_notice_ready($conn); // false until SQL V2_954 is imported
$defaultMode = $isQueueUser ? "queue" : ($isCash ? "treasury" : "my");
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "queue", "view", "resubmit", "treasury"], true)) $mode = $defaultMode;
if ($mode === "queue" && !$isQueueUser) $mode = $defaultMode;
if ($mode === "treasury" && !$isTreasury) $mode = $defaultMode;
if (($mode === "new" || $mode === "my" || $mode === "resubmit") && $actor["is_ceo"]) $mode = "queue"; // CEO is read-only
if (($mode === "new" || $mode === "resubmit") && !$actor["can_request"]) $mode = $defaultMode;
if ($mode === "my" && $isCash && !$isQueueUser) $mode = $defaultMode; // V2.1017: Cash Management only pays releases, it files nothing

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
        } elseif ($action === "SEND_LOG") {
            $logNo = ap_send_log($conn, $actor, $id);
            apx_flash("success", "Sent to LOG" . ($logNo ? " as " . $logNo : "") . ".");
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
        } elseif ($action === "add_release") {
            ap_add_release($conn, $actor, $id, (float)str_replace(",", "", (string)($_POST["amount"] ?? "")));
            apx_flash("success", "Release sent to Cash Management.");
        } elseif ($action === "release_paid") {
            $res = ap_release_paid($conn, $actor, intval($_POST["release_id"] ?? 0), $_POST["release_ref"] ?? "");
            $note = "";
            if ($res === "PAID" && ap_notice_ready($conn)) {
                try { // mail failure must never undo Complete
                    $note = ["SENT" => " Supplier notice sent.", "HELD" => " Supplier notice held: BIR 2307 missing.", "FAILED" => " Supplier notice failed; use Resend.", "OFF" => " Supplier email is turned off."][ap_send_notice($conn, $actor, $id)] ?? "";
                } catch (Throwable $e) { $note = " Supplier notice failed; use Resend."; }
            }
            apx_flash("success", $res === "PAID" ? "Release marked as paid. The request is now Complete." . $note : "Release marked as paid.");
        } elseif ($action === "ca_release_paid") { // V2.1018: LGT-form release paid from the Cash Management tab
            $res = ca_release_paid($conn, $actor, intval($_POST["release_id"] ?? 0), $_POST["release_ref"] ?? "");
            apx_flash("success", $res === "DONE" ? "Release marked as paid. The LGT request is now Complete." : "Release marked as paid.");
            apx_go("?mode=treasury");
        } elseif ($action === "loa_release_paid") { // V2.1047: LOG-form release (log_approval_id), never routed through ap_release_paid / ca_release_paid
            $res = loa_release_paid($conn, $actor, intval($_POST["release_id"] ?? 0), $_POST["release_ref"] ?? "");
            apx_flash("success", $res === "DONE" ? "Release marked as paid. The LOG request is now Complete." : "Release marked as paid.");
            apx_go("?mode=treasury");
        } elseif (in_array($action, ["START_REVIEW", "RETURN", "APPROVE", "CANCEL"], true)) {
            $new = ap_transition($conn, $actor, $id, $action, $_POST["remarks"] ?? "");
            apx_flash("success", "Request is now " . (ap_statuses()[$new] ?? $new) . ".");
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        apx_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "ca_release_paid" || $action === "loa_release_paid") apx_go("?mode=treasury");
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
$relReady = $ready && ap_releases_ready($conn);
$caReady = $ready && ap_releases_ca_ready($conn); // V2.1018: LGT-form releases
$logReady = $ready && ap_releases_log_ready($conn); // V2.1047: LOG-form releases
$releases = []; $lgtRows = []; $logRows = [];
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
            if ($ticket && $mode === "view" && $relReady) $releases = ap_rows($conn, "SELECT * FROM acc_payment_releases WHERE ticket_id=? ORDER BY release_no", "i", (int)$ticket["id"]);
        } elseif ($mode === "treasury") {
            if ($relReady) $rows = ap_treasury_list($conn, $actor);
            if ($caReady) $lgtRows = ca_treasury_list($conn, $actor);
            if ($logReady) $logRows = loa_treasury_list($conn, $actor);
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
$backMode = $defaultMode;
$backLabel = ["queue" => "Back to queue", "treasury" => "Back to Cash Management", "my" => "Back to my requests"][$defaultMode];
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
    <link rel="stylesheet" href="assets/accounting_payments.css?v=2.1018">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page">
    <div class="card ap-head">
        <div>
            <h1>Payment Requests</h1>
            <p><?php echo $isQueueUser ? "Review and approve payment requests, then send releases to Cash Management to pay." : ($isCash ? "Pay the releases Accounting sends to Cash Management." : "Send payment requests to Accounting and track their status."); ?></p>
        </div>
        <nav class="ap-tabs" aria-label="Payment Requests">
            <?php if (!$actor["is_ceo"] && $actor["can_request"]): ?><a class="btn btn-primary" href="?mode=new">New Request</a><?php endif; ?>
            <?php if (!$actor["is_ceo"] && ($isQueueUser || !$isCash)): ?><a class="btn <?php echo $mode === "my" ? "ap-on" : "btn-light"; ?>" href="?mode=my">My Requests</a><?php endif; ?>
            <?php if ($isQueueUser): ?><a class="btn <?php echo $mode === "queue" ? "ap-on" : "btn-light"; ?>" href="?mode=queue">Payment Queue</a><?php endif; ?>
            <?php if ($isTreasury): ?><a class="btn <?php echo $mode === "treasury" ? "ap-on" : "btn-light"; ?>" href="?mode=treasury">Cash Management</a><?php endif; ?>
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
                <div><label for="ap-payee">Payee</label><input id="ap-payee" type="text" name="payee" data-vendor maxlength="180" required aria-describedby="ap-payee-hint" value="<?php echo h($v["payee"] ?? ""); ?>"><div class="vp-hint" id="ap-payee-hint">Pick from the list or type a new name.</div><?php require_once __DIR__ . "/helpers/vendor_picker.php"; vendor_picker(); ?></div>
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
        $logIdLinked = (int)($ticket["log_approval_id"] ?? 0); // column missing before the LOG SQL import
        $logNo = "";
        if ($logIdLinked > 0) { $lr = ap_rows($conn, "SELECT approval_no FROM log_approvals WHERE id=? LIMIT 1", "i", $logIdLinked); $logNo = $lr ? loa_display_no($lr[0]["approval_no"]) : ""; }
        $logReadyBtn = ap_log_ready($conn);
        $relPlanned = round(array_sum(array_column($releases, "amount")), 2);
        $remaining = round((float)$ticket["amount"] - $relPlanned, 2);
        $canAddRelease = $relReady && $actor["is_staff"] && !$own && in_array($st, ["APPROVED", "FOR_TREASURY"], true) && $remaining > 0 && count($releases) < 5;
        $canPayRelease = ($isCash || $actor["is_admin"]) && !$own && $st === "FOR_TREASURY";
        $hasActions = ($actor["is_staff"] && !$final) || $canResubmit || $canCancelReq;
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
        <?php elseif ($st === "FOR_LOG"): ?><p class="ap-next">Next step: waiting for LOG approval<?php echo $logNo !== "" ? " (" . h($logNo) . ")" : ""; ?>.</p>
        <?php elseif ($st === "FOR_LGT"): ?><p class="ap-next">Next step: waiting for LGT approval<?php echo $lgtNo !== "" ? " (" . h($lgtNo) . ")" : ""; ?>.</p>
        <?php elseif ($st === "APPROVED"): ?><p class="ap-next"><?php echo $lgtNo !== "" ? "Approved by LGT. " : ""; ?>Next step: Accounting sends the payment to Cash Management.</p>
        <?php elseif ($st === "FOR_TREASURY"): ?><p class="ap-next">Next step: Cash Management pays each release and enters the NetSuite control number.</p><?php endif; ?>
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
                    <?php if ($logNo !== ""): ?><div><dt>LOG request</dt><dd><a href="log_approvals.php?mode=view&amp;id=<?php echo $logIdLinked; ?>"><?php echo h($logNo); ?></a></dd></div><?php endif; ?>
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

            <?php if ($relReady && ($releases || $canAddRelease)): ?>
            <div class="card ap-rel">
                <h2>Payment releases</h2>
                <?php if ($canAddRelease): ?>
                <form method="post" class="ap-pay">
                    <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="add_release">
                    <div><label for="ap-relamt"><?php echo $releases ? "Add release (PHP)" : "Release amount (PHP)"; ?></label><input id="ap-relamt" type="text" name="amount" inputmode="decimal" required aria-describedby="ap-relhint" value="<?php echo h(number_format($remaining, 2, ".", "")); ?>"></div>
                    <button type="submit" class="btn btn-primary" data-once><?php echo $releases ? "Add release" : "Send to Cash Management"; ?></button>
                    <div class="hint" id="ap-relhint">Remaining to release: <?php echo h(apx_money($remaining)); ?>. Up to 5 releases, the total cannot exceed the request amount.</div>
                </form>
                <?php endif; ?>
                <?php if ($releases): ?>
                <table class="ap-table ap-reltable">
                    <caption class="ap-sr">Releases for <?php echo h($ticket["ticket_no"]); ?></caption>
                    <thead><tr><th scope="col">#</th><th scope="col" class="ap-num">Amount</th><th scope="col">Status</th><th scope="col">Sent</th><th scope="col">Paid</th><th scope="col">Control no.</th></tr></thead>
                    <tbody>
                    <?php foreach ($releases as $rl): $paid = (string)$rl["status"] === "RELEASED"; ?>
                        <tr>
                            <td data-label="Release">#<?php echo intval($rl["release_no"]); ?></td>
                            <td data-label="Amount" class="ap-num"><?php echo h(apx_money($rl["amount"])); ?></td>
                            <td data-label="Status"><span class="ap-chip ap-chip-<?php echo $paid ? "green" : "blue"; ?>"><?php echo $paid ? "Paid" : "Sent"; ?></span></td>
                            <td data-label="Sent" title="<?php echo h(apx_date($rl["sent_at"])); ?>"><?php echo h(date("M j", strtotime((string)$rl["sent_at"]))); ?></td>
                            <td data-label="Paid"<?php echo $paid ? ' title="' . h(apx_date($rl["released_at"])) . '"' : ""; ?>><?php echo $paid ? h(date("M j", strtotime((string)$rl["released_at"]))) : "-"; ?></td>
                            <td data-label="Control no." class="ap-relref">
                                <?php if ($paid): ?><?php echo h($rl["release_ref"]); ?>
                                <?php elseif ($canPayRelease): $rid = intval($rl["id"]); ?>
                                <form method="post" class="ap-relpay">
                                    <?php echo csrf_field(); ?><input type="hidden" name="ticket_id" value="<?php echo $tid; ?>"><input type="hidden" name="action" value="release_paid"><input type="hidden" name="release_id" value="<?php echo $rid; ?>">
                                    <label class="ap-sr" for="ap-ctl-<?php echo $rid; ?>">NetSuite control number for release #<?php echo intval($rl["release_no"]); ?></label>
                                    <input id="ap-ctl-<?php echo $rid; ?>" type="text" name="release_ref" maxlength="80" required placeholder="Control no.">
                                    <button type="submit" class="btn btn-primary" data-once>Mark paid</button>
                                </form>
                                <?php else: ?><span class="ap-muted">Waiting for Cash Management</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="6" class="ap-muted">Released <?php echo h(apx_money($relPlanned)); ?> of <?php echo h(apx_money($ticket["amount"])); ?></td></tr></tfoot>
                </table>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($hasActions): ?>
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
                                    <?php if ($logReadyBtn): ?><button type="submit" name="action" value="SEND_LOG" class="btn btn-light">Send to LOG</button>
                                    <?php else: ?><button type="button" class="btn btn-light" disabled aria-describedby="ap-log-note">Send to LOG</button><span id="ap-log-note" class="ap-muted">LOG link is not installed yet.</span><?php endif; ?>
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

<?php elseif ($mode === "treasury"): ?>
    <div class="card ap-tablecard">
        <?php if (!$relReady && !$caReady && !$logReady): ?>
            <div class="ap-empty"><strong>Cash Management is not set up yet.</strong>Ask System Admin to import the Cash Management migration, then reload this page.</div>
        <?php elseif (!$rows && !$lgtRows && !$logRows): ?>
            <div class="ap-empty"><strong>Nothing is waiting for Cash Management.</strong>Releases that Accounting sends will appear here.</div>
        <?php else: ?>
        <?php if ($rows): ?>
        <h2 class="ap-tt">Payment requests</h2>
        <table class="ap-table">
            <caption class="ap-sr">Payments sent to Cash Management</caption>
            <thead><tr><th scope="col">Ticket</th><th scope="col">Payee</th><th scope="col">Dept</th><th scope="col" class="ap-num">Amount</th><th scope="col">Releases</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $rl = $r["releases"] ?? []; $np = count(array_filter($rl, fn($x) => (string)$x["status"] === "RELEASED")); $ns = count($rl) - $np; ?>
                <tr>
                    <td data-label="Ticket"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($r["ticket_no"]); ?></a></td>
                    <td data-label="Payee" class="ap-wrap"><?php echo h($r["payee"]); ?></td>
                    <td data-label="Dept"><?php echo h($r["department"]); ?></td>
                    <td data-label="Amount" class="ap-num"><?php echo h(number_format((float)$r["amount"], 2)); ?></td>
                    <td data-label="Releases"><?php echo $ns > 0 ? '<span class="ap-chip ap-chip-blue">' . $ns . " to pay</span> " : ""; ?><?php echo $np > 0 ? '<span class="ap-chip ap-chip-green">' . $np . " paid</span>" : ""; ?></td>
                    <td data-label="Status"><?php echo apx_chip($r["status"]); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <?php if ($logRows): ?>
        <h2 class="ap-tt">LOG requests</h2>
        <table class="ap-table ap-lgttable">
            <caption class="ap-sr">LOG requests with releases for Cash Management</caption>
            <thead><tr><th scope="col">LOG no.</th><th scope="col">Payee</th><th scope="col">Dept</th><th scope="col" class="ap-num">Budget</th><th scope="col">Releases</th></tr></thead>
            <tbody>
            <?php foreach ($logRows as $r): $cno = loa_display_no($r["approval_no"]); ?>
                <tr>
                    <td data-label="LOG no."><?php if ($isQueueUser || $actor["is_admin"]): ?><a class="ap-tno" href="log_approvals.php?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($cno); ?></a><?php else: ?><span class="ap-tno"><?php echo h($cno); ?></span><?php endif; ?></td>
                    <td data-label="Payee" class="ap-wrap"><?php echo h(trim((string)$r["payee"]) !== "" ? $r["payee"] : "-"); ?></td>
                    <td data-label="Dept" class="ap-wrap"><?php echo h($r["requester_department"]); ?></td>
                    <td data-label="Budget" class="ap-num"><?php echo h(number_format((float)$r["budget_amount"], 2)); ?></td>
                    <td data-label="Releases" class="ap-relref">
                        <ul class="ap-lgtrel">
                        <?php foreach ($r["releases"] as $rl): $paid = (string)$rl["status"] === "RELEASED"; $rid = intval($rl["id"]); ?>
                            <li>
                                <span class="ap-lgtrel-info"><b>#<?php echo intval($rl["release_no"]); ?></b> <?php echo h(apx_money($rl["amount"])); ?>
                                    <span class="ap-chip ap-chip-<?php echo $paid ? "green" : "blue"; ?>"><?php echo $paid ? "Paid" : "Sent"; ?></span>
                                    <?php if ($paid): ?><span class="ap-muted">Control no. <?php echo h($rl["release_ref"]); ?></span><?php endif; ?></span>
                                <?php if (!$paid && ($isCash || $actor["is_admin"])): ?>
                                <form method="post" class="ap-relpay">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="loa_release_paid"><input type="hidden" name="release_id" value="<?php echo $rid; ?>">
                                    <label class="ap-sr" for="ap-lctl-<?php echo $rid; ?>">NetSuite control number for <?php echo h($cno); ?> release #<?php echo intval($rl["release_no"]); ?></label>
                                    <input id="ap-lctl-<?php echo $rid; ?>" type="text" name="release_ref" maxlength="80" required placeholder="Control no.">
                                    <button type="submit" class="btn btn-primary" data-once>Mark paid</button>
                                </form>
                                <?php elseif (!$paid): ?><span class="ap-muted">Waiting for Cash Management</span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <?php if ($lgtRows): ?>
        <h2 class="ap-tt">LGT requests</h2>
        <table class="ap-table ap-lgttable">
            <caption class="ap-sr">LGT requests with releases for Cash Management</caption>
            <thead><tr><th scope="col">LGT no.</th><th scope="col">Payee</th><th scope="col">Dept</th><th scope="col" class="ap-num">Budget</th><th scope="col">Releases</th></tr></thead>
            <tbody>
            <?php foreach ($lgtRows as $r): $cno = ca_display_no($r["approval_no"]); ?>
                <tr>
                    <td data-label="LGT no."><?php if ($isQueueUser || $actor["is_admin"]): ?><a class="ap-tno" href="ceo_approvals.php?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h($cno); ?></a><?php else: ?><span class="ap-tno"><?php echo h($cno); ?></span><?php endif; ?></td>
                    <td data-label="Payee" class="ap-wrap"><?php echo h(trim((string)$r["payee"]) !== "" ? $r["payee"] : "-"); ?></td>
                    <td data-label="Dept" class="ap-wrap"><?php echo h($r["requester_department"]); ?></td>
                    <td data-label="Budget" class="ap-num"><?php echo h(number_format((float)$r["budget_amount"], 2)); ?></td>
                    <td data-label="Releases" class="ap-relref">
                        <ul class="ap-lgtrel">
                        <?php foreach ($r["releases"] as $rl): $paid = (string)$rl["status"] === "RELEASED"; $rid = intval($rl["id"]); ?>
                            <li>
                                <span class="ap-lgtrel-info"><b>#<?php echo intval($rl["release_no"]); ?></b> <?php echo h(apx_money($rl["amount"])); ?>
                                    <span class="ap-chip ap-chip-<?php echo $paid ? "green" : "blue"; ?>"><?php echo $paid ? "Paid" : "Sent"; ?></span>
                                    <?php if ($paid): ?><span class="ap-muted">Control no. <?php echo h($rl["release_ref"]); ?></span><?php endif; ?></span>
                                <?php if (!$paid && ($isCash || $actor["is_admin"])): ?>
                                <form method="post" class="ap-relpay">
                                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="ca_release_paid"><input type="hidden" name="release_id" value="<?php echo $rid; ?>">
                                    <label class="ap-sr" for="ap-lctl-<?php echo $rid; ?>">NetSuite control number for <?php echo h($cno); ?> release #<?php echo intval($rl["release_no"]); ?></label>
                                    <input id="ap-lctl-<?php echo $rid; ?>" type="text" name="release_ref" maxlength="80" required placeholder="Control no.">
                                    <button type="submit" class="btn btn-primary" data-once>Mark paid</button>
                                </form>
                                <?php elseif (!$paid): ?><span class="ap-muted">Waiting for Cash Management</span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <?php endif; ?>
    </div>

<?php else: /* my / queue lists */ ?>
    <?php if ($summary): $chips = ["SUBMITTED", "IN_REVIEW", "FOR_LGT", "FOR_LOG", "RETURNED", "APPROVED", "FOR_TREASURY"]; ?>
    <div class="ap-stats ap-stats7">
        <?php foreach ($chips as $c): ?>
            <a class="ap-stat <?php echo $filters["status"] === $c ? "on" : ""; ?>" href="?mode=<?php echo h($mode); ?>&amp;status=<?php echo h($c); ?>"><span class="ap-stat-label"><?php echo h(ap_statuses()[$c]); ?></span><span class="ap-stat-value"><?php echo intval($summary[$c] ?? 0); ?></span></a>
        <?php endforeach; ?>
        <a class="ap-stat <?php echo $filters["status"] === "PAID" ? "on" : ""; ?>" href="?mode=<?php echo h($mode); ?>&amp;status=PAID"><span class="ap-stat-label">Complete this month</span><span class="ap-stat-value"><?php echo intval($summary["PAID_MONTH"]); ?></span></a>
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
