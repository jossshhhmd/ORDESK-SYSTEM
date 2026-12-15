<?php
/* V2.1013 Admin Ticketing: printable Approval Form (APPROVAL + APPROVED + adt_can_view only). PDF/JPEG are drawn in the browser from the card. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/admin_tickets.php";

ordesk_require_login();
ordesk_require_module_access("ADMIN_TICKETS");
if (!function_exists("h")) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); } }

$actor = adt_actor();
if (!adt_ready($conn)) ordesk_not_found("Admin Tickets is not set up yet.");
$t = adt_get($conn, intval($_GET["id"] ?? 0));
if (!$t) ordesk_not_found("Ticket not found.");
if (!adt_can_form($t, $actor)) ordesk_forbidden();

$fmtDate = fn($v) => $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-";
$money = fn($v) => (float)$v == 0 ? "-" : "&#8369;" . number_format((float)$v, 2);
$fileBase = preg_replace('/[^A-Za-z0-9-]/', '', (string)$t["ticket_no"]) . "-approval-form";
$isBranch = $t["requester_type"] === "BRANCH";
$waiting = array_map("adt_dept_title", adt_pending_depts($t)); // empty once every involved department approved
// Attachments in item order: item picture(s) then receipt(s) of each item.
$atts = [];
foreach ($t["items"] as $i => $it) foreach (["ITEM_PHOTO" => "Item picture", "RECEIPT" => "Receipt"] as $role => $lab) foreach ($it["files"][$role] ?? [] as $f)
    $atts[] = ["url" => "admin_ticket_file.php?id=" . intval($f["id"]), "mime" => strtolower((string)$f["mime"]), "size" => (int)$f["size"], "name" => (string)$f["original_name"], "label" => $t["ticket_no"] . " entry " . ($i + 1), "caption" => "Entry " . ($i + 1) . " · " . $lab . " · " . $f["original_name"]];
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($t["ticket_no"]) ?> Approval Form | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1039">
    <link rel="stylesheet" href="assets/ceo_approvals.css?v=2.1043">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <a class="adt-back" href="admin_tickets.php?mode=view&amp;id=<?= intval($t["id"]) ?>">&larr; Back to <?= h($t["ticket_no"]) ?></a>
    <div class="card ap-head adt-head">
        <div>
            <h1>Approval Form</h1>
            <p>Download or print the approved form for <?= h($t["ticket_no"]) ?>.</p>
        </div>
        <div class="adt-row">
            <?php if ($atts): ?><label class="ceaf-att-opt"><input type="checkbox" data-ceaf-att checked> <span>Include attachment</span></label><?php endif; ?>
            <button type="button" class="btn btn-primary" data-adt-dl="pdf">Download PDF</button>
            <button type="button" class="btn btn-light" data-adt-dl="jpg">Download JPEG</button>
            <button type="button" class="btn btn-light" onclick="window.print()">Print</button>
        </div>
    </div>
    <div class="adt-alert adt-alert-bad" role="alert" id="adt-dl-error" hidden>The file could not be created. Use Print instead, or refresh and try again.</div>

    <div class="card adt-form-card" id="adt-form-card">
        <div data-adt-page class="adt-main-page">
        <div class="ceaf-banner"><span class="ceaf-banner-ic" aria-hidden="true">&#10003;</span><div><strong><?= $t["status"] === "APPROVED" ? "APPROVED" : "APPROVED BY ADMIN SECTION" ?></strong><span><?= h(($t["admin_name"] ? $t["admin_name"] . " · " : "") . $fmtDate($t["admin_at"])) ?><?= $waiting ? " · Still waiting: " . h(implode(", ", $waiting)) : "" ?></span></div></div>
        <div class="adt-card-head">
            <div>
                <h2>Approval Form</h2>
                <p class="adt-muted">ORDESK Admin Tickets</p>
            </div>
            <strong><?= h($t["ticket_no"]) ?></strong>
        </div>
        <dl class="adt-meta">
            <div><dt>Requester</dt><dd><?= h($t["requester_name"]) ?></dd></div>
            <div><dt><?= $isBranch ? "Branch" : "Department" ?></dt><dd><?= h($isBranch ? $t["requester_branch"] : $t["requester_department"]) ?></dd></div>
            <?php if ($t["requesting"] !== ""): ?><div><dt>Requesting</dt><dd><?= h(adt_dept_title($t["requesting"])) ?></dd></div><?php endif; ?>
            <?php if ($t["receivers"]): ?><div><dt>Receiving</dt><dd><?= h(implode(", ", array_map("adt_dept_title", $t["receivers"]))) ?></dd></div><?php endif; ?>
            <div><dt>Date sent</dt><dd><?= h($fmtDate($t["sent_at"])) ?></dd></div>
            <div><dt>Date approved</dt><dd><?= h($fmtDate($t["status"] === "APPROVED" && $t["marks"] ? max(array_column($t["marks"], "marked_at")) : $t["admin_at"])) ?></dd></div>
        </dl>
        <h3>Entries</h3>
        <table class="adt-tbl adt-tbl-items">
            <thead><tr><th scope="col">#</th><th scope="col">Category</th><th scope="col">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($t["items"] as $i => $it): ?>
            <tr><td data-label="#"><?= $i + 1 ?></td><td data-label="Category"><div><?= h($it["item_name"]) ?><?php if ($it["description"] !== ""): ?><small class="adt-muted"><?= nl2br(h($it["description"])) ?></small><?php endif; ?>
                </div></td><td data-label="Amount"><?= $money($it["amount"]) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total</th><td data-label="Total"><strong><?= $money($t["total_amount"]) ?></strong></td></tr></tfoot>
        </table>
        <div class="adt-sign">
            <?php if ($isBranch): ?>
            <div><strong><?= h($t["adl_name"] ?: "-") ?></strong><br><span class="adt-muted">ADL approval &middot; <?= h($fmtDate($t["adl_at"])) ?></span></div>
            <?php endif; ?>
            <div><strong><?= h($t["admin_name"] ?: "-") ?></strong><br><span class="adt-muted">Admin approval &middot; <?= h($fmtDate($t["admin_at"])) ?></span></div>
            <?php foreach (adt_involved_depts($t) as $d): $m = $t["marks"][$d] ?? null; if (!$m || $m["state"] !== "MARKED") continue; ?>
            <div><strong><?= h($m["user_name"] ?: "-") ?></strong><br><span class="adt-muted"><?= h(adt_dept_title($d)) ?> approval &middot; <?= h($fmtDate($m["marked_at"])) ?></span></div>
            <?php endforeach; ?>
            <?php if ($t["status"] === "APPROVED"): ?><div class="ceaf-stamp">APPROVED</div><?php endif; ?>
        </div>
<?php if ($atts): ?>
        <section class="ceaf-thumbs" id="adt-thumbs" aria-label="Attachment thumbnails"><h3>Attachments</h3>
<?php foreach ($atts as $a): ?>
            <div data-adt-thumb data-url="<?= h($a["url"]) ?>" data-mime="<?= h($a["mime"]) ?>" data-size="<?= intval($a["size"]) ?>"><p class="ceaf-thumbs-name"><?= h($a["caption"]) ?></p><div class="ceaf-thumb-row" data-ceaf-thumb-row></div></div>
<?php endforeach; ?>
        </section>
<?php endif; ?>
        </div>
    </div>
</div>
<script src="assets/vendor/report/html2canvas-1.4.1.min.js"></script>
<script src="assets/vendor/report/pdf-lib-1.17.1.min.js"></script>
<script src="assets/vendor/report/pdf.min.js"></script>
<script src="assets/lgt_approved.js?v=2.1036"></script>
<script>
/* Same engine as the LGT approval form: one html2canvas pass of the card (thumbnails included), reused by JPEG and PDF; the PDF then gets every attachment merged. */
(function () {
    var cached = null, card = document.getElementById("adt-form-card"), err = document.getElementById("adt-dl-error"), base = <?= json_encode($fileBase) ?>, atts = <?= json_encode($atts) ?>;
    function save(blob, name) {
        var a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name;
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }
    document.querySelectorAll("[data-adt-dl]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var kind = btn.getAttribute("data-adt-dl"), label = btn.textContent;
            err.hidden = true; btn.disabled = true; btn.textContent = "Preparing...";
            var shoot = function (el) { return cached ? Promise.resolve(cached) : (window.LgtAppr && LgtAppr.thumbsReady || Promise.resolve()).then(function () { return html2canvas(el, { scale: 2, backgroundColor: "#ffffff" }); }).then(function (c) { cached = c; return c; }); };
            var run = function () {
                if (kind === "jpg") {
                    return shoot(card).then(function (canvas) { return fetch(canvas.toDataURL("image/jpeg", 0.92)).then(function (r) { return r.blob(); }); }).then(function (b) { save(b, base + ".jpg"); });
                }
                var W = 595.28, H = 841.89, m = 28;
                return PDFLib.PDFDocument.create().then(function (pdf) {
                    return shoot(card).then(function (canvas) {
                        return pdf.embedJpg(canvas.toDataURL("image/jpeg", 0.92)).then(function (img) {
                            var w = W - 2 * m, h = w * canvas.height / canvas.width;
                            if (h > H - 2 * m) { h = H - 2 * m; w = h * canvas.width / canvas.height; }
                            pdf.addPage([W, H]).drawImage(img, { x: (W - w) / 2, y: H - m - h, width: w, height: h });
                            var cb = document.querySelector("[data-ceaf-att]"), p = Promise.resolve();
                            if (cb && cb.checked && window.LgtAppr) atts.forEach(function (a) { p = p.then(function () { return LgtAppr.appendAttachment(pdf, a); }); });
                            return p.then(function () { return pdf.save(); });
                        });
                    });
                }).then(function (bytes) { save(new Blob([bytes], { type: "application/pdf" }), base + ".pdf"); });
            };
            run().catch(function (e) { console.error(e); err.textContent = "The file could not be created. Use Print instead, or refresh and try again."; err.hidden = false; }).then(function () { btn.disabled = false; btn.textContent = label; });
        });
    });
})();
</script>
</body>
</html>
