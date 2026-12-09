<?php
/* V2.1018 LGT Approvals: printable Approval Form for a COMPLETED request (every receiving section Done). PDF/JPEG are drawn in the browser from the card,
   same engine as admin_ticket_form.php. Anyone who can view the request may open it. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/ceo_approvals.php";

ordesk_require_login();
ordesk_require_module_access("CEO_APPROVALS");
if (!function_exists("h")) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); } }

$actor = ca_actor();
$row = ca_get($conn, intval($_GET["id"] ?? 0));
if (!$row) ordesk_not_found("Request not found.");
if (!ca_can_view($row, $actor)) ordesk_forbidden();
if ((string)$row["status"] !== "APPROVED" || !ca_completed($row)) ordesk_not_found("The approval form is available once every receiving section is done.");

function ceaf_title($s) {
    $s = trim((string)$s);
    if ($s === "STOCK MANAGEMENT") return "Stock Control";
    if ($s === "ADMIN OFFICE") return "Admin Section";
    $t = preg_replace_callback('/\b(Mis|Hr|Pmmd|Pmdd|Adl|Sm)\b/', function ($m) { return strtoupper($m[1]); }, ucwords(strtolower($s), " /-"));
    return str_replace(" And ", " and ", $t);
}
$fmtDate = fn($v) => $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-";
$money = fn($v) => "&#8369;" . number_format((float)$v, 2);
$userName = function ($id) use ($conn) { $r = $id ? ap_rows($conn, "SELECT full_name FROM users WHERE id=? LIMIT 1", "i", (int)$id) : []; return $r ? (string)$r[0]["full_name"] : "-"; };

$no = ca_display_no($row["approval_no"]);
$fileBase = preg_replace('/[^A-Za-z0-9-]/', '', $no) . "-approval-form";
$receivers = ca_receivers($row);
$releases = ca_releases($conn, $row["id"]);
$budget = (float)($row["budget_amount"] ?? 0);
$type = ca_type_label($row);
$approvedAt = $row["decided_at"];
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($no) ?> Approval Form | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=2.1018">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1016.4">
    <style>.adt-page .ceaf-rel{width:100%;border-collapse:collapse;margin:0 0 12px}.adt-page .ceaf-rel th,.adt-page .ceaf-rel td{padding:8px 10px;text-align:left;border-bottom:1px solid #d9e2f1;overflow-wrap:anywhere;font-size:14px;vertical-align:top}.adt-page .ceaf-rel thead th{background:#e8f0fe;color:#0b2a6b;font-size:12px;text-transform:uppercase}.adt-page .ceaf-rel tfoot th,.adt-page .ceaf-rel tfoot td{border-top:2px solid #b7c6e0;background:#f3f7fe}.adt-page .ceaf-rel th:nth-child(1),.adt-page .ceaf-rel td:nth-child(1),.adt-page .ceaf-rel th:nth-child(2),.adt-page .ceaf-rel td:nth-child(2){white-space:nowrap}.adt-page .ceaf-rel td:nth-child(3){white-space:nowrap}.adt-page .ceaf-rel th:nth-child(4),.adt-page .ceaf-rel td:nth-child(4){overflow-wrap:anywhere}@media(max-width:560px){.adt-page .ceaf-rel th,.adt-page .ceaf-rel td{padding:6px 4px;font-size:11px}.adt-page .ceaf-rel thead th{font-size:10px}}</style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <a class="adt-back" href="ceo_approvals.php?mode=view&amp;id=<?= intval($row["id"]) ?>">&larr; Back to <?= h($no) ?></a>
    <div class="card ap-head adt-head">
        <div>
            <h1>Approval Form</h1>
            <p>Download or print the completed approval form for <?= h($no) ?>.</p>
        </div>
        <div class="adt-row">
            <button type="button" class="btn btn-primary" data-adt-dl="pdf">Download PDF</button>
            <button type="button" class="btn btn-light" data-adt-dl="jpg">Download JPEG</button>
            <button type="button" class="btn btn-light" onclick="window.print()">Print</button>
        </div>
    </div>
    <div class="adt-alert adt-alert-bad" role="alert" id="adt-dl-error" hidden>The file could not be created. Use Print instead, or refresh and try again.</div>

    <div class="card adt-form-card" id="adt-form-card">
        <div data-adt-page class="adt-main-page">
        <div class="adt-card-head">
            <div>
                <h2>Approval Form</h2>
                <p class="adt-muted">ORDESK LGT Approvals</p>
            </div>
            <strong><?= h($no) ?></strong>
        </div>
        <dl class="adt-meta">
            <div><dt>Requester</dt><dd><?= h($row["requester_name"] ?: $row["requester_email"]) ?></dd></div>
            <div><dt>Department</dt><dd><?= h(ceaf_title($row["requester_department"])) ?></dd></div>
            <?php if ($type !== ""): ?><div><dt>Request type</dt><dd><?= h($type) ?></dd></div><?php endif; ?>
            <?php if ((string)($row["payee"] ?? "") !== ""): ?><div><dt>Payee</dt><dd><?= h($row["payee"]) ?></dd></div><?php endif; ?>
            <?php if ($budget > 0): ?><div><dt>Budget</dt><dd><?= $money($budget) ?></dd></div><?php endif; ?>
            <div><dt>Priority</dt><dd><?= h(ucfirst(strtolower((string)$row["priority"]))) ?></dd></div>
            <div><dt>Receiving</dt><dd><?= h(implode(", ", array_map(fn($i) => ceaf_title($i["department"]), $receivers))) ?></dd></div>
            <div><dt>Date sent</dt><dd><?= h($fmtDate($row["created_at"])) ?></dd></div>
            <div><dt>Date approved</dt><dd><?= h($fmtDate($approvedAt)) ?></dd></div>
        </dl>
        <h3>Request</h3>
        <p style="white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 12px"><?= h($row["description"]) ?></p>
        <?php if ($releases): ?>
        <h3>Releases</h3>
        <table class="ceaf-rel">
            <thead><tr><th scope="col">#</th><th scope="col">Amount</th><th scope="col">Paid on</th><th scope="col">Control no.</th></tr></thead>
            <tbody>
            <?php $paidTotal = 0; foreach ($releases as $rl): $paid = (string)$rl["status"] === "RELEASED"; if ($paid) $paidTotal += (float)$rl["amount"]; ?>
            <tr><td><?= intval($rl["release_no"]) ?></td><td><?= $money($rl["amount"]) ?></td>
                <td><?= $paid ? h(date("M j, Y", strtotime((string)$rl["released_at"]))) : "-" ?></td><td><?= $paid ? h($rl["release_ref"]) : "-" ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total paid</th><td colspan="2"><strong><?= $money($paidTotal) ?></strong></td></tr></tfoot>
        </table>
        <?php endif; ?>
        <div class="adt-sign">
            <div><strong><?= h($row["requester_name"] ?: $row["requester_email"]) ?></strong><br><span class="adt-muted">Requested &middot; <?= h($fmtDate($row["created_at"])) ?></span></div>
            <div><strong><?= h($userName($row["decided_by"])) ?></strong><br><span class="adt-muted">LGT approval &middot; <?= h($fmtDate($approvedAt)) ?></span></div>
            <?php foreach ($receivers as $i):
                $who = $i["done_by"]; $when = $i["done_at"];
                // Treasury mode: Cash Management's payment closes the Accounting row too, so Accounting signs with its own last release (who + when), never the payment time.
                if ((string)$i["department"] === "ACCOUNTING" && $releases && end($releases)["sent_by"]) { $who = end($releases)["sent_by"]; $when = end($releases)["sent_at"]; } ?>
            <div><strong><?= h($userName($who)) ?></strong><br><span class="adt-muted"><?= h(ceaf_title($i["department"])) ?> done &middot; <?= h($fmtDate($when)) ?></span></div>
            <?php endforeach; ?>
        </div>
        </div>
    </div>
</div>
<script src="assets/vendor/report/html2canvas-1.4.1.min.js"></script>
<script src="assets/vendor/report/pdf-lib-1.17.1.min.js"></script>
<script>
(function () {
    var cached = null, card = document.getElementById("adt-form-card"), err = document.getElementById("adt-dl-error"), base = <?= json_encode($fileBase) ?>;
    function save(blob, name) {
        var a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name;
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }
    document.querySelectorAll("[data-adt-dl]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var kind = btn.getAttribute("data-adt-dl"), label = btn.textContent;
            err.hidden = true; btn.disabled = true; btn.textContent = "Preparing...";
            // One html2canvas pass per page load, reused by JPEG and PDF (a second pass on the same page stalled in headless Edge).
            var shoot = function (el) { return cached ? Promise.resolve(cached) : html2canvas(el, { scale: 2, backgroundColor: "#ffffff" }).then(function (c) { cached = c; return c; }); };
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
                            return pdf.save();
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
