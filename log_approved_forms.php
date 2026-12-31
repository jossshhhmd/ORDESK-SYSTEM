<?php
/* V2.1029 LOG Approved Forms: batch page (max 20) for the REQUESTER's own APPROVED tickets, as one combined form or separate forms.
   Server renders the pages and is the only permission gate; the PDF is built in the browser by assets/lgt_approved.js. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/log_approvals.php";

ordesk_require_login();
ordesk_require_module_access("LOG_APPROVALS");
if (!loa_ready($conn)) { http_response_code(503); exit('LOG Approvals is not set up yet.'); }
if (!function_exists("h")) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); } }

$actor = loa_actor();
$ids = array_values(array_unique(array_filter(array_map("intval", explode(",", (string)($_GET["ids"] ?? ""))), fn($i) => $i > 0)));
if (!$ids) ordesk_not_found("Request not found.");
if (count($ids) > LOA_BATCH_MAX) { http_response_code(400); header("Content-Type: text/plain; charset=UTF-8"); exit("Select up to " . LOA_BATCH_MAX . " requests."); }
$rows = loa_approved_for_requester($conn, $ids, $actor["user_id"]); // requester-only: LOG approver, Admin and department peers get the same 404
if ($rows === null) ordesk_not_found("Request not found.");

$layout = (($_GET["layout"] ?? "") === "separate") ? "separate" : "combined";
$att = (string)($_GET["att"] ?? "1") !== "0";
$auto = (string)($_GET["auto"] ?? "") === "1";
$n = count($rows);
$fmtDate = fn($v) => $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-";
$money = fn($v, $c = "PHP") => loa_money($v, $c);
$names = [];
$uids = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r["decided_by"], $rows))));
if ($uids) foreach (ap_rows($conn, "SELECT id, full_name FROM users WHERE id IN (" . implode(",", array_fill(0, count($uids), "?")) . ")", str_repeat("i", count($uids)), ...$uids) as $u) $names[(int)$u["id"]] = $u["full_name"];
$me = $rows[0]["requester_name"] ?: $rows[0]["requester_email"];
$total = loa_sums($rows);
$fileBase = "LOG-approved-forms-" . date("Ymd");
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Approved Forms | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=2.1018">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1016.4">
    <link rel="stylesheet" href="assets/ceo_approvals.css?v=2.1048">
    <?= loa_form_style() ?>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page" id="ceaf-batch" data-layout="<?= h($layout) ?>" data-auto="<?= $auto ? "1" : "0" ?>" data-base="<?= h($fileBase) ?>">
    <a class="adt-back" href="log_approvals.php?mode=approved">&larr; Back to Approved Requests</a>
    <div class="card ap-head adt-head">
        <div>
            <h1><?= $layout === "combined" ? "Combined Approval Form" : "Approval Forms" ?></h1>
            <p><?= $n ?> approved request<?= $n === 1 ? "" : "s" ?> &middot; <?= $layout === "combined" ? "one page" : "one page each" ?>.</p>
        </div>
        <div class="adt-row">
            <label class="ceaf-att-opt"><input type="checkbox" data-ceaf-att <?= $att ? "checked" : "" ?>> <span>Include attachment</span></label>
            <button type="button" class="btn btn-primary" data-adt-dl="pdf">Download PDF</button>
            <button type="button" class="btn btn-light" onclick="window.print()">Print</button>
        </div>
    </div>
    <div class="ap-muted" id="ceaf-progress" role="status" aria-live="polite" hidden></div>
    <div class="adt-alert adt-alert-bad" role="alert" id="adt-dl-error" hidden>The file could not be created. Use Print instead, or refresh and try again.</div>

    <ol hidden data-ceaf-files>
    <?php foreach ($rows as $r): ?>
        <li data-req-id="<?= intval($r["id"]) ?>"><?php foreach (apf_list($conn, "loa", $r) as $f): ?><span data-ceaf-file data-file-id="<?= intval($f["id"]) ?>" data-url="<?= h(apf_kind("loa")["url"] . "?id=" . intval($r["id"]) . "&f=" . intval($f["id"])) ?>" data-file-mime="<?= h(strtolower($f["mime"])) ?>" data-file-name="<?= h($f["name"]) ?>" data-file-size="<?= intval($f["size"]) ?>" data-file-label="<?= h(loa_display_no($r["approval_no"])) ?>"></span><?php endforeach; ?></li>
    <?php endforeach; ?>
    </ol>

<?php if ($layout === "combined"): ?>
    <div class="card adt-form-card" id="adt-form-card">
        <div data-adt-page class="adt-main-page ceaf-combined">
            <div class="ceaf-banner"><span class="ceaf-banner-ic" aria-hidden="true">&#10003;</span><div><strong>ALL <?= $n ?> APPROVED BY LOG</strong><span><?= $n === 1 ? "1 request" : "$n requests" ?></span></div></div>
            <div class="adt-card-head">
                <div><h2>Approval Form</h2><p class="adt-muted">ORDESK LOG Approvals</p></div>
            </div>
            <dl class="adt-meta">
                <div><dt>Requester</dt><dd><?= h($me) ?></dd></div>
                <div><dt>Department</dt><dd><?= h(loaf_title($rows[0]["requester_department"])) ?></dd></div>
                <div><dt>Date printed</dt><dd><?= h(date("M j, Y g:i A")) ?></dd></div>
            </dl>
            <?php foreach ($rows as $r): ?>
            <div class="ceaf-item">
                <div class="ceaf-item-head"><strong><?= h(loa_display_no($r["approval_no"])) ?></strong><span><?= h(trim((string)($r["payee"] ?? "")) !== "" ? $r["payee"] : "-") ?></span><strong><?= (float)($r["budget_amount"] ?? 0) > 0 ? $money($r["budget_amount"], ($r["budget_currency"] ?? "") ?: "PHP") : "-" ?></strong></div>
                <p class="ceaf-item-desc"><?= h($r["description"]) ?></p>
                <span class="ceaf-item-ok">APPROVED<?= isset($names[(int)$r["decided_by"]]) ? " by " . h($names[(int)$r["decided_by"]]) : "" ?> &middot; <?= h($fmtDate($r["decided_at"])) ?></span>
            </div>
            <?php endforeach; ?>
            <div class="ceaf-total"><span>Total</span><strong><?= h(loa_sums_label($total)) ?></strong></div>
            <p class="adt-muted">Printed <?= h(date("M j, Y g:i A")) ?></p>
        </div>
    </div>
<?php else: foreach ($rows as $r): ?>
    <div class="card adt-form-card ceaf-sep"><?= loa_form_card_html($conn, $r) ?></div>
<?php endforeach; endif; ?>
</div>
<script src="assets/vendor/report/html2canvas-1.4.1.min.js"></script>
<script src="assets/vendor/report/pdf-lib-1.17.1.min.js"></script>
<script src="assets/approval_files.js?v=2.1104"></script>
<script src="assets/lgt_approved.js?v=2.1104" data-ap-base="log" defer></script>
</body>
</html>
