<?php
/* V2.1013 Admin Ticketing: Approval + Booking tickets. Rules live in helpers/admin_tickets.php; this top part is the POST/route controller. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/admin_tickets.php";

ordesk_require_login();
ordesk_require_module_access("ADMIN_TICKETS");
$actor = adt_actor();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function adtx_flash($type, $msg) { $_SESSION["adt_" . $type] = $msg; }
function adtx_take($type) { $k = "adt_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function adtx_url($query) { return "admin_tickets.php" . $query; }
function adtx_go($query) { header("Location: " . adtx_url($query)); exit; }

$ready = adt_ready($conn);
$defaultMode = $actor["is_admin_office"] || $actor["is_admin"] ? "queue" : ($actor["is_adl"] ? "adl" : "mine");
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "mine", "adl", "queue", "view"], true)) $mode = $defaultMode;
if ($mode === "new" && !adt_can_create($actor)) $mode = $defaultMode;
if ($mode === "queue" && !adt_can_queue($actor)) $mode = $defaultMode;
if ($mode === "adl" && !$actor["is_adl"]) $mode = $defaultMode;

// Too-large uploads arrive as an empty POST; say so before the CSRF check (which would only report a missing token).
if ($_SERVER["REQUEST_METHOD"] === "POST" && intval($_SERVER["CONTENT_LENGTH"] ?? 0) > 0 && !$_POST) {
    adtx_flash("error", "Upload too large. Send fewer or smaller files.");
    adtx_go("?mode=" . $mode);
}
require_csrf_for_post();

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["ticket_id"] ?? 0);
    $back = $id > 0 ? "?mode=view&id=" . $id : "?mode=new&type=" . urlencode(strtoupper((string)($_POST["ticket_type"] ?? "")));
    try {
        if ($action === "save_draft" || $action === "send" || $action === "resend") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) {
                adtx_flash("error", "This ticket was already submitted.");
                $dup = ap_form_token_ticket($tok);
                adtx_go($dup > 0 ? "?mode=view&id=" . $dup : "?mode=mine");
            }
            $send = $action !== "save_draft";
            $newId = adt_save($conn, $actor, $id, $_POST, $_FILES["items"] ?? null, $send);
            ap_form_token_done($tok, $newId);
            adtx_flash("success", $action === "save_draft" ? "Draft saved." : ($action === "resend" ? "Ticket resent." : "Ticket sent."));
            adtx_go("?mode=view&id=" . $newId);
        } elseif ($action === "decide") {
            $decision = strtoupper((string)($_POST["decision"] ?? ""));
            adt_decide($conn, $actor, $id, $decision, $_POST["remarks"] ?? "", $_POST["tracking_no"] ?? "");
            adtx_flash("success", ["ADL_APPROVE" => "Approved. Sent to the Admin section.", "ADL_REVISION" => "Sent back for revision.", "ADMIN_APPROVE" => "Ticket approved.", "ADMIN_REVISION" => "Sent back for revision.", "ADMIN_REJECT" => "Ticket rejected.", "BOOKED" => "Ticket marked as booked."][$decision] ?? "Ticket updated.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "cancel") {
            adt_cancel($conn, $actor, $id);
            adtx_flash("success", "Ticket cancelled.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "delete_draft") {
            adt_delete_draft($conn, $actor, $id);
            adtx_flash("success", "Draft deleted.");
            adtx_go("?mode=mine");
        } else {
            adtx_flash("error", "Unknown action.");
        }
    } catch (InvalidArgumentException $e) {
        adtx_flash("error", $e->getMessage());
        $_SESSION["adt_old"] = array_diff_key($_POST, ["csrf_token" => 1, "form_token" => 1]); // re-fill the form (files cannot be kept)
    } catch (Throwable $e) {
        error_log("admin_tickets: " . $e->getMessage());
        adtx_flash("error", $e instanceof RuntimeException ? $e->getMessage() : "Something went wrong. Please try again.");
    }
    adtx_go($back);
}

// Read side: data for the views below.
$old = $_SESSION["adt_old"] ?? []; unset($_SESSION["adt_old"]);
$counts = ["mine" => 0, "adl" => 0, "queue" => 0];
$rows = []; $ticket = null; $loadError = "";
$newType = strtoupper((string)($_GET["type"] ?? "APPROVAL"));
if (!isset(adt_types()[$newType])) $newType = "APPROVAL";
if ($ready) {
    try {
        $counts = adt_counts($conn, $actor);
        if ($mode === "view") {
            $ticket = adt_get($conn, intval($_GET["id"] ?? 0));
            if (!$ticket) ordesk_not_found("Ticket not found.");
            if (!adt_can_view($ticket, $actor)) ordesk_forbidden();
        } elseif ($mode !== "new") {
            $rows = adt_list($conn, $actor, $mode, ["type" => $_GET["type"] ?? "", "status" => $_GET["status"] ?? "", "q" => $_GET["q"] ?? ""]);
        }
    } catch (RuntimeException $e) {
        error_log("admin_tickets load: " . $e->getMessage());
        $loadError = "The tickets could not be loaded. Please refresh the page.";
    }
}

/* ---- KAREN: HTML views below ---- */
$success = adtx_take("success");
$error = adtx_take("error");
$statuses = adt_statuses();
$types = adt_types();
$logs = [];
if ($ticket) {
    try { $logs = adt_logs($conn, (int)$ticket["id"]); } catch (RuntimeException $e) { error_log("admin_tickets logs: " . $e->getMessage()); }
}
function adtv_money($v) { return $v === null || $v === "" ? "-" : "&#8369;" . number_format((float)$v, 2); }
function adtv_date($v) { return $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-"; }
function adtv_no($r) { return $r["ticket_no"] ? $r["ticket_no"] : "Draft #" . intval($r["id"]); }
function adtv_chip($status) { $s = adt_statuses(); return '<span class="adt-chip adt-st-' . h(strtolower((string)$status)) . '">' . h($s[$status] ?? $status) . "</span>"; }
/** Human label for an audit-log action code (decision, status or setup code). */
function adtv_action($c) {
    $m = ["CREATE_DRAFT" => "Draft saved", "UPDATE_DRAFT" => "Draft updated", "SEND" => "Ticket sent", "RESEND" => "Revised and resent", "DRAFT" => "Draft saved", "PENDING_ADL" => "Sent to ADL", "PENDING_ADMIN" => "Sent to Admin", "ADL_APPROVE" => "ADL approved", "ADL_REVISION" => "ADL asked for revision", "ADMIN_APPROVE" => "Admin approved", "ADMIN_REVISION" => "Admin asked for revision", "ADMIN_REJECT" => "Admin rejected", "BOOKED" => "Booked", "CANCEL" => "Cancelled", "DELETE_DRAFT" => "Draft deleted", "ADL_ASSIGN" => "ADL branches assigned", "ADL_REASSIGN" => "Pending ticket moved to a new ADL", "SENT" => "Sent to ADL", "FOR_REVISION" => "Sent back for revision", "APPROVED" => "Approved", "REJECTED" => "Rejected", "CANCELLED" => "Cancelled"];
    return $m[$c] ?? ucfirst(strtolower(str_replace("_", " ", $c)));
}
function adtv_from($r) { return $r["requester_type"] === "BRANCH" ? (string)$r["requester_branch"] : (string)$r["requester_department"]; }

/** Approval item rows or Booking fields for a new ticket, a draft or a resend. $src = posted values ($old) or the ticket row. */
function adtv_fields($type, array $src, $ticket, array $actor) {
    if ($type === "BOOKING") {
        $v = fn($k) => h($src[$k] ?? ""); ?>
        <div class="adt-grid">
            <label class="adt-field">Contact person<input type="text" name="contact_person" value="<?= $v("contact_person") ?>" minlength="2" maxlength="100" required autocomplete="name"></label>
            <label class="adt-field">Contact number<input type="tel" name="contact_number" value="<?= $v("contact_number") ?>" pattern="[0-9+\- ]{7,20}" maxlength="20" required autocomplete="tel"><small>7 to 20 digits, + or -</small></label>
            <label class="adt-field adt-wide">Drop pin / location<input type="text" name="drop_pin_url" value="<?= $v("drop_pin_url") ?>" maxlength="500" placeholder="Map link or address, e.g. H.O" required><small>A map link or a plain location (up to 500 characters)</small></label>
            <?php if ($actor["is_branch"]): ?>
            <label class="adt-field adt-wide">Pickup location<input type="text" name="pickup_location" value="<?= $v("pickup_location") ?>" maxlength="255" required></label>
            <?php endif; ?>
        </div>
        <?php return;
    }
    $files = [];
    foreach (($ticket["items"] ?? []) as $it) $files[(int)$it["id"]] = $it["files"] ?? [];
    $items = array_values(array_filter((array)($src["items"] ?? []), "is_array"));
    if (!$items) $items = [["name" => "", "amount" => "", "id" => 0]];
    ?>
    <div class="adt-items" data-adt-items>
        <?php foreach (array_slice($items, 0, ADT_MAX_ITEMS) as $n => $it):
            $iid = intval($it["id"] ?? 0); $f = $files[$iid] ?? []; ?>
        <fieldset class="adt-item" data-n="<?= $n ?>">
            <legend>Item <span class="adt-item-no"></span></legend>
            <?php if ($iid > 0): ?><input type="hidden" name="items[<?= $n ?>][id]" value="<?= $iid ?>"><?php endif; ?>
            <label class="adt-field adt-wide">Item name<input type="text" name="items[<?= $n ?>][name]" value="<?= h($it["name"] ?? $it["item_name"] ?? "") ?>" minlength="2" maxlength="150" required></label>
            <label class="adt-field">Amount (&#8369;)<input type="text" inputmode="decimal" name="items[<?= $n ?>][amount]" value="<?= h($it["amount"] ?? "") ?>" placeholder="0.00" required></label>
            <?php foreach (["photo" => ["ITEM_PHOTO", "Item picture"], "receipt" => ["RECEIPT", "Receipt"]] as $k => [$kind, $label]): $cur = $f[$kind] ?? null; ?>
            <label class="adt-field"><?= $label ?> (JPEG or PDF)<input type="file" name="items[<?= $n ?>][<?= $k ?>]" accept=".jpg,.jpeg,.pdf"<?= $cur ? "" : " required" ?>>
                <?php if ($cur): ?><small>Current: <a href="admin_ticket_file.php?id=<?= intval($cur["id"]) ?>" target="_blank" rel="noopener noreferrer"><?= h($cur["original_name"]) ?></a>. Leave empty to keep it.</small><?php endif; ?>
            </label>
            <?php endforeach; ?>
            <button type="button" class="btn btn-light adt-remove" data-adt-remove>Remove item</button>
        </fieldset>
        <?php endforeach; ?>
    </div>
    <template id="adt-item-tpl">
        <fieldset class="adt-item" data-n="__N__">
            <legend>Item <span class="adt-item-no"></span></legend>
            <label class="adt-field adt-wide">Item name<input type="text" name="items[__N__][name]" minlength="2" maxlength="150" required></label>
            <label class="adt-field">Amount (&#8369;)<input type="text" inputmode="decimal" name="items[__N__][amount]" placeholder="0.00" required></label>
            <label class="adt-field">Item picture (JPEG or PDF)<input type="file" name="items[__N__][photo]" accept=".jpg,.jpeg,.pdf" required></label>
            <label class="adt-field">Receipt (JPEG or PDF)<input type="file" name="items[__N__][receipt]" accept=".jpg,.jpeg,.pdf" required></label>
            <button type="button" class="btn btn-light adt-remove" data-adt-remove>Remove item</button>
        </fieldset>
    </template>
    <div class="adt-row">
        <button type="button" class="btn btn-light" data-adt-add>Add item</button>
        <small class="adt-muted" data-adt-left>Up to <?= ADT_MAX_ITEMS ?> items. The total is computed when you send.</small>
    </div>
    <?php
}
$listTitle = ["mine" => "My Tickets", "adl" => "ADL Review", "queue" => "Admin Queue"][$mode] ?? "";
$fType = strtoupper((string)($_GET["type"] ?? ""));
$fStatus = strtoupper((string)($_GET["status"] ?? ""));
$fQ = (string)($_GET["q"] ?? "");
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Tickets | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1014">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <div class="card ap-head adt-head">
        <div>
            <h1>Admin Tickets</h1>
            <p>Send approver and delivery tickets to the Admin section and track each one until it is done.</p>
        </div>
        <?php if ($ready): ?>
        <nav class="adt-tabs" aria-label="Admin Tickets">
            <?php if (adt_can_create($actor)): ?><a class="btn <?= $mode === "new" ? "ap-on" : "btn-primary" ?>" href="?mode=new" <?= $mode === "new" ? 'aria-current="page"' : "" ?>>New Ticket</a><?php endif; ?>
            <a class="btn <?= $mode === "mine" ? "ap-on" : "btn-light" ?>" href="?mode=mine" <?= $mode === "mine" ? 'aria-current="page"' : "" ?>>My Tickets</a>
            <?php if ($actor["is_adl"]): ?><a class="btn <?= $mode === "adl" ? "ap-on" : "btn-light" ?>" href="?mode=adl" <?= $mode === "adl" ? 'aria-current="page"' : "" ?>>ADL Review<?= $counts["adl"] > 0 ? ' <span class="adt-count">' . intval($counts["adl"]) . "</span>" : "" ?></a><?php endif; ?>
            <?php if (adt_can_queue($actor)): ?><a class="btn <?= $mode === "queue" ? "ap-on" : "btn-light" ?>" href="?mode=queue" <?= $mode === "queue" ? 'aria-current="page"' : "" ?>>Admin Queue<?= $counts["queue"] > 0 ? ' <span class="adt-count">' . intval($counts["queue"]) . "</span>" : "" ?></a><?php endif; ?>
        </nav>
        <?php endif; ?>
    </div>

    <?php if ($success !== ""): ?><div class="adt-alert adt-alert-ok" role="status"><?= h($success) ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="adt-alert adt-alert-bad" role="alert"><?= h($error) ?></div><?php endif; ?>

    <?php if (!$ready): ?>
    <div class="card adt-empty">
        <h2>Admin Tickets is not set up yet</h2>
        <p>The Admin Tickets tables have not been added to the database. Ask the System Admin to import the Admin Tickets migration, then refresh this page.</p>
    </div>
    <?php elseif ($loadError !== ""): ?>
    <div class="card adt-empty" role="alert">
        <h2>Something went wrong</h2>
        <p><?= h($loadError) ?></p>
        <a class="btn btn-light" href="<?= h(adtx_url("?mode=" . $mode . ($mode === "view" ? "&id=" . intval($_GET["id"] ?? 0) : ""))) ?>">Try again</a>
    </div>

    <?php elseif ($mode === "new"): ?>
    <div class="card adt-card adt-newcard">
        <a class="adt-back" href="?mode=mine">&larr; Back to my tickets</a>
        <h2>New request to Admin</h2>
        <div class="adt-tiles">
            <div><span>Requested by</span><strong><?= h($actor["name"]) ?></strong></div>
            <div><span><?= $actor["is_branch"] ? "Your branch" : "Your department" ?></span><strong><?= h($actor["is_branch"] ? $actor["branch"] : $actor["department"]) ?></strong></div>
        </div>
        <h3 class="adt-sec">Request details</h3>
        <form method="get" class="adt-typeform">
            <input type="hidden" name="mode" value="new">
            <label class="adt-field" for="adt-type">Request type <small>(required)</small>
                <select id="adt-type" name="type" onchange="this.form.submit()"><?php foreach ($types as $code => $label): ?><option value="<?= h($code) ?>" <?= $newType === $code ? "selected" : "" ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
            <noscript><button type="submit" class="btn btn-light">Show fields</button></noscript>
        </form>
        <p class="adt-muted adt-hint"><?= $newType === "APPROVAL" ? "List what needs approval. Each item needs an item picture and a receipt (JPEG or PDF)." : "Give the delivery contact and the drop pin or location. The Admin section adds the tracking number once booked." ?></p>
        <form method="post" enctype="multipart/form-data" class="adt-form" data-adt-form>
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= h(ap_form_token()) ?>">
            <input type="hidden" name="ticket_type" value="<?= h($newType) ?>">
            <?php adtv_fields($newType, ($old["ticket_type"] ?? "") === $newType ? $old : [], null, $actor); ?>
            <div class="adt-actions">
                <button type="submit" name="action" value="save_draft" class="btn btn-light" formnovalidate>Save draft</button>
                <button type="submit" name="action" value="send" class="btn btn-primary">Send ticket</button>
            </div>
        </form>
    </div>

    <?php elseif ($mode === "view" && $ticket):
        $t = $ticket; $isApproval = $t["ticket_type"] === "APPROVAL";
        $back = $defaultMode === "queue" ? "queue" : ($defaultMode === "adl" ? "adl" : "mine"); ?>
    <a class="adt-back" href="?mode=<?= h($back) ?>">&larr; Back to tickets</a>
    <div class="card adt-card">
        <div class="adt-card-head">
            <div>
                <h2><?= h(adtv_no($t)) ?> <span class="adt-muted">&middot; <?= h($types[$t["ticket_type"]] ?? $t["ticket_type"]) ?></span></h2>
                <p class="adt-muted"><?= h($t["requester_name"]) ?> &middot; <?= h(adtv_from($t)) ?></p>
            </div>
            <?= adtv_chip($t["status"]) ?>
        </div>
        <dl class="adt-meta">
            <div><dt>Sent</dt><dd><?= h(adtv_date($t["sent_at"])) ?></dd></div>
            <?php if ($t["requester_type"] === "BRANCH" && $isApproval): ?>
            <div><dt>ADL</dt><dd><?= $t["adl_name"] ? h($t["adl_name"]) . ($t["adl_at"] ? " &middot; " . h(adtv_date($t["adl_at"])) : ($t["status"] === "PENDING_ADL" ? " &middot; waiting for review" : "")) : ($t["status"] === "PENDING_ADL" ? "Waiting for ADL" : "-") ?></dd></div>
            <?php endif; ?>
            <div><dt>Admin</dt><dd><?= $t["admin_name"] ? h($t["admin_name"]) . " &middot; " . h(adtv_date($t["admin_at"])) : "-" ?></dd></div>
            <?php if ($isApproval): ?><div><dt>Total</dt><dd><strong><?= adtv_money($t["total_amount"]) ?></strong></dd></div><?php endif; ?>
            <?php if ($t["tracking_no"]): ?><div><dt>Tracking #</dt><dd><strong><?= h($t["tracking_no"]) ?></strong></dd></div><?php endif; ?>
        </dl>
        <?php if ($t["last_remarks"] && in_array($t["status"], ["FOR_REVISION", "REJECTED", "PENDING_ADL", "PENDING_ADMIN"], true)): ?>
        <div class="adt-note"><strong><?= $t["status"] === "REJECTED" ? "Rejection remarks" : ($t["status"] === "FOR_REVISION" ? "Revision remarks" : "Last remarks") ?>:</strong> <?= nl2br(h($t["last_remarks"])) ?></div>
        <?php endif; ?>

        <?php if ($isApproval): ?>
        <h3>Items</h3>
        <?php if (!$t["items"]): ?>
        <p class="adt-muted">No items yet.</p>
        <?php else: ?>
        <table class="adt-tbl adt-tbl-items">
            <thead><tr><th scope="col">#</th><th scope="col">Item</th><th scope="col">Amount</th><th scope="col">Item picture</th><th scope="col">Receipt</th></tr></thead>
            <tbody>
            <?php foreach ($t["items"] as $i => $it): ?>
            <tr>
                <td data-label="#"><?= $i + 1 ?></td>
                <td data-label="Item"><?= h($it["item_name"]) ?></td>
                <td data-label="Amount"><?= adtv_money($it["amount"]) ?></td>
                <?php foreach (["ITEM_PHOTO" => "Item picture", "RECEIPT" => "Receipt"] as $kind => $label): $f = $it["files"][$kind] ?? null; ?>
                <td data-label="<?= $label ?>">
                    <?php if (!$f): ?><span class="adt-muted">None</span>
                    <?php elseif (stripos((string)$f["mime"], "pdf") !== false): ?>
                    <a class="adt-pdf" href="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" target="_blank" rel="noopener noreferrer" title="<?= h($f["original_name"]) ?>"><span>PDF</span><?= h($f["original_name"]) ?></a>
                    <?php else: ?>
                    <a class="adt-thumb" href="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" target="_blank" rel="noopener noreferrer"><img src="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" alt="<?= h($label . " for " . $it["item_name"]) ?>" loading="lazy" width="72" height="72"></a>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total</th><td data-label="Total"><strong><?= adtv_money($t["total_amount"]) ?></strong></td><td colspan="2"></td></tr></tfoot>
        </table>
        <?php endif; ?>
        <?php else: ?>
        <h3>Delivery details</h3>
        <dl class="adt-meta">
            <div><dt>Contact person</dt><dd><?= h($t["contact_person"] ?: "-") ?></dd></div>
            <div><dt>Contact number</dt><dd><?= $t["contact_number"] ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $t["contact_number"])) . '">' . h($t["contact_number"]) . "</a>" : "-" ?></dd></div>
            <div><dt>Drop pin / location</dt><dd><?= !$t["drop_pin_url"] ? "-" : (stripos($t["drop_pin_url"], "https://") === 0 && filter_var($t["drop_pin_url"], FILTER_VALIDATE_URL) ? '<a href="' . h($t["drop_pin_url"]) . '" target="_blank" rel="noopener noreferrer">Open map</a>' : h($t["drop_pin_url"])) ?></dd></div>
            <?php if ($t["requester_type"] === "BRANCH"): ?><div><dt>Pickup location</dt><dd><?= h($t["pickup_location"] ?: "-") ?></dd></div><?php endif; ?>
        </dl>
        <?php endif; ?>

        <?php if (adt_can_form($t, $actor)): ?>
        <div class="adt-panel">
            <h3>Approval form</h3>
            <a class="btn btn-primary" href="admin_ticket_form.php?id=<?= intval($t["id"]) ?>">Open approval form (PDF, JPEG, Print)</a>
        </div>
        <?php endif; ?>

        <?php if (adt_can_adl($t, $actor)): ?>
        <div class="adt-panel">
            <h3>ADL decision</h3>
            <div class="adt-decide">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                    <button type="submit" name="decision" value="ADL_APPROVE" class="btn btn-primary">Approve</button>
                </form>
                <form method="post" class="adt-remarks"><?= csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                    <label class="adt-field">Remarks for revision<textarea name="remarks" rows="3" minlength="3" maxlength="2000" required></textarea></label>
                    <button type="submit" name="decision" value="ADL_REVISION" class="btn btn-light">Send for Revision</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if (adt_can_admin($t, $actor)): ?>
        <div class="adt-panel">
            <h3>Admin decision</h3>
            <div class="adt-decide">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                    <?php if ($isApproval): ?>
                    <button type="submit" name="decision" value="ADMIN_APPROVE" class="btn btn-primary">Approve</button>
                    <?php else: ?>
                    <label class="adt-field">Tracking number<input type="text" name="tracking_no" minlength="3" maxlength="60" required></label>
                    <button type="submit" name="decision" value="BOOKED" class="btn btn-primary">Mark Booked</button>
                    <?php endif; ?>
                </form>
                <form method="post" class="adt-remarks"><?= csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                    <label class="adt-field">Remarks (required for revision or reject)<textarea name="remarks" rows="3" minlength="3" maxlength="2000" required></textarea></label>
                    <div class="adt-row">
                        <button type="submit" name="decision" value="ADMIN_REVISION" class="btn btn-light">Send for Revision</button>
                        <button type="submit" name="decision" value="ADMIN_REJECT" class="btn btn-light adt-danger" data-confirm="Reject this ticket? This is final.">Reject</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if (adt_can_edit($t, $actor)): $draft = $t["status"] === "DRAFT"; ?>
        <div class="adt-panel">
            <h3><?= $draft ? "Edit draft" : "Revise &amp; Resend" ?></h3>
            <form method="post" enctype="multipart/form-data" class="adt-form" data-adt-form>
                <?= csrf_field() ?>
                <input type="hidden" name="form_token" value="<?= h(ap_form_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                <?php adtv_fields($t["ticket_type"], $old ?: $t, $t, $actor); ?>
                <div class="adt-actions">
                    <?php if ($draft): ?>
                    <button type="submit" name="action" value="save_draft" class="btn btn-light" formnovalidate>Save draft</button>
                    <button type="submit" name="action" value="send" class="btn btn-primary">Send ticket</button>
                    <?php else: ?>
                    <button type="submit" name="action" value="resend" class="btn btn-primary">Revise &amp; Resend</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (adt_can_cancel($t, $actor) || (adt_can_edit($t, $actor) && $t["status"] === "DRAFT")): ?>
        <div class="adt-row adt-end">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                <?php if ($t["status"] === "DRAFT"): ?>
                <button type="submit" name="action" value="delete_draft" class="btn btn-light adt-danger" data-confirm="Delete this draft and its files?">Delete draft</button>
                <?php else: ?>
                <button type="submit" name="action" value="cancel" class="btn btn-light adt-danger" data-confirm="Cancel this ticket?">Cancel ticket</button>
                <?php endif; ?>
            </form>
        </div>
        <?php endif; ?>
    </div>

    <div class="card adt-card">
        <h3>History</h3>
        <?php if (!$logs): ?>
        <p class="adt-muted">No history yet.</p>
        <?php else: ?>
        <ol class="adt-log">
            <?php foreach ($logs as $lg): ?>
            <li>
                <strong><?= h(adtv_action((string)$lg["action"])) ?></strong>
                <span class="adt-muted"><?= h(adtv_date($lg["created_at"] ?? "")) ?> &middot; <?= h($lg["actor_email"]) ?></span>
                <?php if ((string)$lg["details"] !== ""): ?><p><?= nl2br(h($lg["details"])) ?></p><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <div class="card adt-card">
        <div class="adt-card-head"><h2><?= h($listTitle) ?></h2><span class="adt-muted"><?= count($rows) ?> shown</span></div>
        <?php if ($mode !== "adl"): ?>
        <form method="get" class="adt-filter" role="search">
            <input type="hidden" name="mode" value="<?= h($mode) ?>">
            <input type="hidden" name="type" value="<?= h($fType) ?>">
            <div class="adt-chips" role="group" aria-label="Ticket type">
                <?php foreach (["" => "All"] + $types as $code => $label): ?>
                <button type="submit" name="type" value="<?= h($code) ?>" class="adt-chip-btn" aria-pressed="<?= $fType === $code ? "true" : "false" ?>"><?= h($label) ?></button>
                <?php endforeach; ?>
            </div>
            <label class="adt-field adt-inline">Status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $code => $label): if ($mode === "queue" && $code === "DRAFT") continue; ?>
                    <option value="<?= h($code) ?>"<?= $fStatus === $code ? " selected" : "" ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="adt-field adt-inline">Search<input type="search" name="q" value="<?= h($fQ) ?>" placeholder="Ticket # or name" maxlength="80"></label>
            <button type="submit" class="btn btn-light">Apply</button>
            <?php if ($fType !== "" || $fStatus !== "" || $fQ !== ""): ?><a class="btn btn-light" href="?mode=<?= h($mode) ?>">Clear</a><?php endif; ?>
        </form>
        <?php endif; ?>
        <?php if (!$rows): ?>
        <div class="adt-empty">
            <h3><?= $fType !== "" || $fStatus !== "" || $fQ !== "" ? "No tickets match these filters" : ($mode === "adl" ? "Nothing to review" : "No tickets yet") ?></h3>
            <p class="adt-muted"><?= $mode === "adl" ? "Branch tickets assigned to you appear here while they wait for your approval." : ($mode === "queue" ? "Sent tickets appear here." : "Tickets you or your team send appear here, together with your drafts.") ?></p>
            <?php if ($mode === "mine" && adt_can_create($actor)): ?><a class="btn btn-primary" href="?mode=new">New Ticket</a><?php endif; ?>
        </div>
        <?php else: ?>
        <?php $showAmt = false; foreach ($rows as $r) if ($r["ticket_type"] === "APPROVAL") { $showAmt = true; break; } // bookings carry no amount; the Admin section only books ?>
        <table class="adt-tbl adt-tbl-list<?= $showAmt ? "" : " adt-no-amt" ?>">
            <thead><tr><th scope="col">Ticket</th><th scope="col">Type</th><th scope="col">From</th><?php if ($showAmt): ?><th scope="col">Amount</th><?php endif; ?><th scope="col">Status</th><th scope="col">Updated</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td data-label="Ticket"><a href="?mode=view&amp;id=<?= intval($r["id"]) ?>"><strong><?= h(adtv_no($r)) ?></strong></a><?php if ($r["ticket_type"] === "APPROVAL"): ?> <span class="adt-muted"><?= intval($r["item_count"]) ?> item<?= intval($r["item_count"]) === 1 ? "" : "s" ?></span><?php endif; ?></td>
                <td data-label="Type"><?= h($types[$r["ticket_type"]] ?? $r["ticket_type"]) ?></td>
                <td data-label="From"><span class="adt-clip"><?= h(adtv_from($r)) ?></span><small class="adt-clip adt-muted"><?= h($r["requester_name"]) ?></small></td>
                <?php if ($showAmt): ?><td data-label="Amount"><?= $r["ticket_type"] === "APPROVAL" ? adtv_money($r["total_amount"]) : "" ?></td><?php endif; ?>
                <td data-label="Status"><?= adtv_chip($r["status"]) ?><?php if ($r["status"] === "BOOKED" && $r["tracking_no"]): ?><small class="adt-clip"><?= h($r["tracking_no"]) ?></small><?php elseif ($r["revision_by"] && in_array($r["status"], ["PENDING_ADL", "PENDING_ADMIN"], true)): ?><small class="adt-muted">Revised</small><?php endif; ?></td>
                <td data-label="Updated"><?= h(adtv_date($r["updated_at"])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<script>
(function () {
    var MAX = <?= ADT_MAX_ITEMS ?>;
    document.querySelectorAll("[data-adt-form]").forEach(function (form) {
        var box = form.querySelector("[data-adt-items]"), tpl = form.querySelector("#adt-item-tpl"), add = form.querySelector("[data-adt-add]");
        if (!box || !tpl || !add) return;
        function sync() {
            var rows = box.querySelectorAll(".adt-item");
            add.disabled = rows.length >= MAX;
            rows.forEach(function (r) { r.querySelector("[data-adt-remove]").hidden = rows.length < 2; });
        }
        add.addEventListener("click", function () {
            var used = Array.prototype.map.call(box.querySelectorAll(".adt-item"), function (r) { return r.getAttribute("data-n"); });
            for (var n = 0; n < MAX; n++) if (used.indexOf(String(n)) < 0) break; // the server reads items[0..9]
            if (n >= MAX) return;
            box.insertAdjacentHTML("beforeend", tpl.innerHTML.replace(/__N__/g, n));
            box.lastElementChild.querySelector("input").focus();
            sync();
        });
        box.addEventListener("click", function (e) {
            var b = e.target.closest("[data-adt-remove]");
            if (b) { b.closest(".adt-item").remove(); sync(); add.focus(); }
        });
        sync();
    });
    document.addEventListener("submit", function (e) {
        var btn = e.submitter;
        if (btn && btn.dataset.confirm && !window.confirm(btn.dataset.confirm)) { e.preventDefault(); return; }
        if (e.target.method.toLowerCase() !== "post") return;
        setTimeout(function () { // after the submitter value is captured: block a double click and show progress
            e.target.querySelectorAll("button").forEach(function (b) { b.disabled = true; });
            if (btn) btn.textContent = "Working...";
        }, 0);
    });
})();
</script>
</body>
</html>
