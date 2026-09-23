<?php
/*
PATCH V2 406: Dedicated Card Approval ticket details page with server-verified discount totals.
ADL and Billing monitoring pages remain list-only; this page handles the focused review experience.
*/

$requestedId = intval($_GET["id"] ?? $_POST["ticket_id"] ?? 0);
$requestedMode = trim((string)($_GET["from"] ?? ""));
if ($requestedId > 0) $_GET["ticket_id"] = $requestedId;
if ($requestedMode !== "") $_GET["mode"] = $requestedMode;

define("ORDESK_CARD_TICKET_VIEW_ONLY", true);
require __DIR__ . "/card_ticketing.php";

$backMode = $mode;
if ($actor === "branch" && !in_array($backMode, ["my_cards", "approved", "declined"], true)) $backMode = "my_cards";
if ($actor === "adl" && !in_array($backMode, ["pending", "approved", "declined"], true)) $backMode = "pending";
if ($actor === "billing" && !in_array($backMode, ["all", "pending", "approved", "declined"], true)) $backMode = "all";
$backUrl = "card_ticketing.php?mode=" . rawurlencode($backMode);
$pageRole = $actor === "adl" ? "ADL Review" : ($actor === "billing" ? "Billing Review" : "Branch View");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
<link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<meta name="theme-color" content="#075BCF">
<meta charset="UTF-8">
<title>Card Approval Details | ORDESK</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/card_ticketing.css?v=20260923-2406">
</head>
<body class="card-ticket-view-page">
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="detail-page-header">
        <div class="detail-page-copy">
            <a class="btn btn-light" href="<?php echo h($backUrl); ?>">← Back to Monitoring</a>
            <div>
                <h1>Card Approval Request</h1>
                <?php if ($selectedTicket): ?>
                    <p><?php echo h($selectedTicket["ticket_no"]); ?> • <?php echo h($selectedTicket["request_branch"]); ?> • <?php echo h($pageRole); ?></p>
                <?php else: ?>
                    <p>The requested Card Approval ticket is unavailable or outside your access scope.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($selectedTicket): ?><div class="detail-page-status"><span class="pill <?php echo h(cardStatusClass($selectedTicket["status"])); ?>"><?php echo h(cardDisplayStatus($selectedTicket["status"])); ?></span></div><?php endif; ?>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if ($selectedTicket): ?>
        <div class="detail-view-note">Focused ticket view: review the complete request here, then use “Back to Monitoring” to return to the list. Monitoring pages no longer show a side-by-side details panel.</div>
        <?php renderCardDetails($conn, $selectedTicket, $actor, $is_billing, $is_adl, $backMode); ?>
    <?php else: ?>
        <section class="panel"><div class="empty">Card Approval request not found or you do not have permission to view it.</div></section>
    <?php endif; ?>
</div>
<script>
(function(){
    document.querySelectorAll('[data-adl-decision-form]').forEach(function(form){form.addEventListener('submit',function(event){var submitter=event.submitter;var remarks=form.querySelector('[name="adl_remarks"]');if(submitter&&submitter.value==='DECLINED'&&remarks&&!String(remarks.value||'').trim()){event.preventDefault();remarks.required=true;remarks.focus();remarks.reportValidity();return;}if(remarks)remarks.required=false;});});
    document.querySelectorAll('[data-card-submit-form]').forEach(function(form){form.addEventListener('submit',function(event){if(event.defaultPrevented)return;if(!form.checkValidity())return;if(form.dataset.submitting==='1'){event.preventDefault();return;}form.dataset.submitting='1';window.setTimeout(function(){form.querySelectorAll('button[type="submit"]').forEach(function(btn){btn.disabled=true;});},0);});});
})();
</script>
</body>
</html>
