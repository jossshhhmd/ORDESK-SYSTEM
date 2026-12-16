<?php
/* V2.1018 LOG Approvals: printable Approval Form for an APPROVED request. PDF/JPEG are drawn in the browser from the card,
   same engine as admin_ticket_form.php. Anyone who can view the request may open it. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/log_approvals.php";

ordesk_require_login();
ordesk_require_module_access("LOG_APPROVALS");
if (!function_exists("h")) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); } }

$actor = loa_actor();
$row = loa_get($conn, intval($_GET["id"] ?? 0));
if (!$row) ordesk_not_found("Request not found.");
if (!loa_can_view($row, $actor)) ordesk_forbidden();
if ((string)$row["status"] !== "APPROVED") ordesk_not_found("The approval form is available once LOG approves the request.");

$no = loa_display_no($row["approval_no"]);
$fileBase = preg_replace('/[^A-Za-z0-9-]/', '', $no) . "-approval-form";
$fName = trim((string)$row["file_name"]); $fUrl = "log_approval_file.php?id=" . intval($row["id"]); $fMime = strtolower((string)$row["file_mime"]);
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
    <link rel="stylesheet" href="assets/ceo_approvals.css?v=2.1048">
    <?= loa_form_style() ?>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <a class="adt-back" href="log_approvals.php?mode=view&amp;id=<?= intval($row["id"]) ?>">&larr; Back to <?= h($no) ?></a>
    <div class="card ap-head adt-head">
        <div>
            <h1>Approval Form</h1>
            <p>Download or print the approval form for <?= h($no) ?>.</p>
        </div>
        <div class="adt-row">
            <?php if ($fName !== ""): ?><label class="ceaf-att-opt"><input type="checkbox" data-ceaf-att checked> <span>Include attachment</span></label><?php endif; ?>
            <button type="button" class="btn btn-primary" data-adt-dl="pdf">Download PDF</button>
            <button type="button" class="btn btn-light" data-adt-dl="jpg">Download JPEG</button>
            <button type="button" class="btn btn-light" onclick="window.print()">Print</button>
        </div>
    </div>
    <div class="adt-alert adt-alert-bad" role="alert" id="adt-dl-error" hidden>The file could not be created. Use Print instead, or refresh and try again.</div>

    <div class="card adt-form-card" id="adt-form-card">
        <?= loa_form_card_html($conn, $row) ?>
<?php if ($fName !== ""): ?>
        <section class="ceaf-thumbs" id="ceaf-thumbs" aria-label="Attachment thumbnails"><h3>Attachment</h3><p class="ceaf-thumbs-name"><?= h($fName) ?></p><div class="ceaf-thumb-row" data-ceaf-thumb-row></div></section>
<?php endif; ?>
    </div>

    <?php if ($fName !== ""): ?>
    <div class="card ceaf-attach" id="ceaf-attach" data-file-id="<?= intval($row["id"]) ?>" data-file-mime="<?= h($fMime) ?>" data-file-name="<?= h($fName) ?>" data-file-size="<?= intval($row["file_size"]) ?>" data-file-label="<?= h($no) ?>">
        <h2>Attachment</h2>
        <p class="cea-fname"><?= h($fName) ?><?= $row["file_size"] ? ' <span class="ap-muted">(' . h(number_format((int)$row["file_size"] / 1048576, 2)) . " MB)</span>" : "" ?></p>
        <?php if ($fMime === "application/pdf"): ?><div class="cea-prev"><iframe src="<?= $fUrl ?>#toolbar=0&amp;navpanes=0&amp;view=FitH" title="Preview of <?= h($fName) ?>" loading="lazy"></iframe></div>
        <?php elseif (in_array($fMime, ["image/jpeg", "image/png"], true)): ?><div class="cea-prev cea-prev-img"><img src="<?= $fUrl ?>" alt="Attachment <?= h($fName) ?>" loading="lazy"></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<script src="assets/vendor/report/html2canvas-1.4.1.min.js"></script>
<script src="assets/vendor/report/pdf-lib-1.17.1.min.js"></script>
<script src="assets/vendor/report/pdf.min.js"></script>
<script src="assets/lgt_approved.js?v=2.1047" data-ap-base="log"></script>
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
                            var at = document.getElementById("ceaf-attach"), cb = document.querySelector("[data-ceaf-att]");
                            if (!at || !cb || !cb.checked || !window.LgtAppr) return pdf.save();
                            return LgtAppr.appendAttachment(pdf, { id: at.dataset.fileId, mime: at.dataset.fileMime, name: at.dataset.fileName, size: at.dataset.fileSize, label: at.dataset.fileLabel }).then(function () { return pdf.save(); });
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
