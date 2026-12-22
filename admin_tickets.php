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
if (!in_array($mode, ["new", "mine", "adl", "queue", "involved", "view"], true)) $mode = $defaultMode;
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
            $res = adt_decide($conn, $actor, $id, $decision, $_POST["remarks"] ?? "", $_POST["tracking_no"] ?? "");
            adtx_flash("success", ["INVOLVED_APPROVE" => $res === "APPROVED" ? "Approved. Every involved department has approved, so the ticket is now approved." : "Approved. Waiting for the other involved departments.", "INVOLVED_REVISION" => "Sent back to the requester for revision.", "ADL_APPROVE" => "Approved. Sent to the Admin section.", "ADL_REVISION" => "Sent back for revision.", "ADMIN_APPROVE" => $res === "PENDING_INVOLVED" ? "Approved. Sent to the involved departments." : "Ticket approved.", "ADMIN_REVISION" => "Sent back for revision.", "ADMIN_REJECT" => "Ticket rejected.", "BOOKED" => "Ticket marked as booked."][$decision] ?? "Ticket updated.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "request_fix") {
            adt_request_fix($conn, $actor, $id, $_POST);
            adtx_flash("success", "Correction sent to the Admin section.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "decide_fix") {
            $decision = strtoupper((string)($_POST["decision"] ?? ""));
            adt_decide_fix($conn, $actor, $id, $decision, $_POST["remarks"] ?? "", $_POST["fix_at"] ?? "");
            adtx_flash("success", $decision === "CONFIRM" ? "Correction confirmed." : "Correction declined.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "update_delivery") {
            adt_update_delivery($conn, $actor, $id, $_POST);
            adtx_flash("success", "Delivery updated.");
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
function adtv_drop($field, $sel) { // V2.1039 Category chips (stored as item_name); a legacy free-text value is shown as a note and must be replaced before sending
    $o = "";
    foreach (ADT_DROPS as $d) $o .= '<label class="adt-branch"><input type="radio" name="' . $field . '" value="' . h($d) . '"' . ($d === $sel ? " checked" : "") . " required>" . h($d) . "</label>";
    $legacy = $sel !== "" && !in_array($sel, ADT_DROPS, true) ? '<small class="adt-cat-legacy">Saved as &ldquo;' . h($sel) . '&rdquo;. Choose a category.</small>' : "";
    return '<div class="adt-field adt-wide adt-cat" role="radiogroup" aria-label="Category"><span>Category <small>(required)</small></span><div class="adt-branches">' . $o . "</div>" . $legacy . "</div>";
}
/** One decision form: remarks first, then the action buttons in one row (remarks required only for revision/reject, also enforced in adt_decide). */
function adtv_decision($t, $approveVal, $approveLabel, $revVal, $rejectVal = "", $tracking = false) {
    $b = '<form method="post" class="adt-decision">' . csrf_field() . '<input type="hidden" name="action" value="decide"><input type="hidden" name="ticket_id" value="' . intval($t["id"]) . '">';
    if ($tracking) $b .= '<label class="adt-field">Tracking number (required to mark booked)<input type="text" name="tracking_no" minlength="3" maxlength="60"></label>';
    $b .= '<label class="adt-field">Remarks (required for revision' . ($rejectVal ? " or reject" : "") . ')<textarea name="remarks" rows="3" maxlength="2000"></textarea></label><div class="adt-row">';
    $b .= '<button type="submit" name="decision" value="' . $approveVal . '" class="btn btn-primary" onclick="this.form.remarks.required=false;' . ($tracking ? "this.form.tracking_no.required=true;" : "") . '">' . h($approveLabel) . "</button>";
    $b .= '<button type="submit" name="decision" value="' . $revVal . '" class="btn btn-light" onclick="this.form.remarks.required=true;' . ($tracking ? "this.form.tracking_no.required=false;" : "") . '">Send for Revision</button>';
    if ($rejectVal) $b .= '<button type="submit" name="decision" value="' . $rejectVal . '" class="btn btn-light adt-danger" data-confirm="Reject this ticket? This is final." onclick="this.form.remarks.required=true;' . ($tracking ? "this.form.tracking_no.required=false;" : "") . '">Reject</button>';
    return $b . "</div></form>";
}
function adtv_money($v) { return $v === null || $v === "" || (float)$v == 0 ? "-" : "&#8369;" . number_format((float)$v, 2); }
function adtv_date($v) { return $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-"; }
function adtv_no($r) { return $r["ticket_no"] ? $r["ticket_no"] : "Draft #" . intval($r["id"]); }
function adtv_chip($status) { $s = adt_statuses(); return '<span class="adt-chip adt-st-' . h(strtolower((string)$status)) . '">' . h($s[$status] ?? $status) . "</span>"; }
/** Human label for an audit-log action code (decision, status or setup code). */
function adtv_action($c) {
    $m = ["CREATE_DRAFT" => "Draft saved", "UPDATE_DRAFT" => "Draft updated", "SEND" => "Ticket sent", "RESEND" => "Revised and resent", "DRAFT" => "Draft saved", "PENDING_ADL" => "Sent to ADL", "PENDING_ADMIN" => "Sent to Admin", "ADL_APPROVE" => "ADL approved", "INVOLVED_APPROVE" => "Involved department approved", "INVOLVED_REVISION" => "Involved department asked for revision", "PENDING_INVOLVED" => "Sent to involved departments", "ADL_REVISION" => "ADL asked for revision", "ADMIN_APPROVE" => "Admin approved", "ADMIN_REVISION" => "Admin asked for revision", "ADMIN_REJECT" => "Admin rejected", "BOOKED" => "Booked", "CANCEL" => "Cancelled", "DELETE_DRAFT" => "Draft deleted", "ADL_ASSIGN" => "ADL branches assigned", "ADL_REASSIGN" => "Pending ticket moved to a new ADL", "DELIVERY_UPDATE" => "Delivery updated", "SELF_BOOKED" => "Booked by requester", "CORRECTION_REQUEST" => "Correction requested", "CORRECTION_CONFIRM" => "Correction confirmed", "CORRECTION_DECLINE" => "Correction declined", "SENT" => "Sent to ADL", "FOR_REVISION" => "Sent back for revision", "APPROVED" => "Approved", "REJECTED" => "Rejected", "CANCELLED" => "Cancelled"];
    return $m[$c] ?? ucfirst(strtolower(str_replace("_", " ", $c)));
}
function adtv_from($r) { return $r["requester_type"] === "BRANCH" ? (string)$r["requester_branch"] : (string)$r["requester_department"]; }

/** V2.1016: one item's attachments block (one list, a role toggle per file, an inline preview). $files = role => list of saved file rows. The inputs are filled by the page script. */
function adtv_att($n, array $files) {
    $ex = [];
    foreach (["ITEM_PHOTO" => "photo", "RECEIPT" => "receipt"] as $role => $field) foreach ($files[$role] ?? [] as $f) {
        $b = (int)$f["size"];
        $ex[] = ["id" => (int)$f["id"], "url" => "admin_ticket_file.php?id=" . (int)$f["id"], "name" => (string)$f["original_name"], "size" => $b >= 1048576 ? round($b / 1048576, 1) . " MB" : max(1, (int)round($b / 1024)) . " KB", "role" => $field, "pdf" => stripos((string)$f["mime"], "pdf") !== false];
    }
    ob_start(); ?>
    <div class="adt-att" data-adt-att data-existing="<?= h(json_encode($ex)) ?>">
        <div class="adt-att-head"><strong>Attachments</strong><small class="adt-muted">JPEG or PDF, up to <?= ADT_MAX_FILES ?> files</small><span class="adt-chips" data-adt-chips></span></div>
        <div class="adt-drop" data-adt-drop>
            <div><strong>Drop files for this entry here</strong><small>Mark each file as Item picture or Receipt. At least one file is needed.</small></div>
            <button type="button" class="btn btn-primary" data-adt-pick>Choose files</button>
        </div>
        <p class="adt-att-msg" data-adt-msg role="status" aria-live="polite" hidden></p>
        <input type="file" hidden multiple accept=".jpg,.jpeg,.pdf" data-adt-picker tabindex="-1">
        <input type="file" hidden accept=".jpg,.jpeg,.pdf" data-adt-swap tabindex="-1">
        <input type="file" hidden multiple name="items[<?= $n ?>][photo][]" data-adt-out="photo" tabindex="-1">
        <input type="file" hidden multiple name="items[<?= $n ?>][receipt][]" data-adt-out="receipt" tabindex="-1">
        <span hidden data-adt-rm></span>
        <div class="adt-att-body">
            <div class="adt-att-list" data-adt-list></div>
            <aside class="adt-prev" data-adt-prev hidden aria-label="File preview">
                <div class="adt-prev-head"><h4>Preview</h4><span class="adt-prev-role" data-p-role></span></div>
                <div class="adt-prev-box" data-p-box></div>
                <div class="adt-prev-name" data-p-name></div>
                <div class="adt-muted" data-p-meta></div>
                <p class="adt-prev-note" data-p-note></p>
                <div class="adt-row"><a class="btn btn-light" data-p-open target="_blank" rel="noopener noreferrer">Open full size</a><button type="button" class="btn btn-light" data-p-change>Change file</button></div>
            </aside>
        </div>
    </div>
    <?php return ob_get_clean();
}

/* ---- V2.1076 courier booking + delivery monitoring ---- */
function adtv_when($v) { return $v ? date("M j, Y g:i A", strtotime((string)$v)) : "-"; }
function adtv_dchip($status) { return '<span class="adt-chip adt-dlv-' . h(strtolower(strtok((string)$status, " "))) . '"><i class="adt-dot" aria-hidden="true"></i>' . h($status) . "</span>"; }
function adtv_opts(array $values, $sel) { // value => [data attributes]
    $o = "";
    foreach ($values as $v => $data) {
        $o .= '<option value="' . h($v) . '"' . ($sel === (string)$v ? " selected" : "");
        foreach ($data as $k => $d) $o .= " data-" . $k . '="' . h($d) . '"';
        $o .= ">" . h($v) . "</option>";
    }
    return $o;
}

/** Courier booking section of the Delivery form. */
function adtv_courier(array $src, $ticket) {
    if (!isset($src["company"])) { // saved row; after a failed POST the posted fields win
        $d = $ticket["delivery"] ?? [];
        $at = (string)($d["requested_at"] ?? "");
        $src = ["courier" => $d["courier"] ?? "", "company" => $d["company"] ?? "", "vehicle" => $d["vehicle"] ?? "", "req_date" => substr($at, 0, 10), "req_time" => substr($at, 11, 5),
            "booked_by" => $d["booked_by"] ?? "ADMIN", "tracking_no" => $ticket["tracking_no"] ?? ""];
    }
    $v = fn($k) => h($src[$k] ?? "");
    $self = ($src["booked_by"] ?? "") === "SELF";
    ?>
    <h3 class="adt-sec">Courier booking</h3>
    <div class="adt-field adt-who" role="radiogroup" aria-labelledby="adt-who-label">
        <span id="adt-who-label">Who will book? <small>(required)</small></span>
        <div class="adt-choices">
            <label class="adt-choice"><input type="radio" name="booked_by" value="ADMIN" <?= $self ? "" : "checked" ?> required><span><b>Admin Section</b><small>They book it and update the delivery.</small></span></label>
            <label class="adt-choice"><input type="radio" name="booked_by" value="SELF" <?= $self ? "checked" : "" ?>><span><b>Self-Book</b><small>You already booked it in your own courier account. Admin Section only monitors.</small></span></label>
        </div>
    </div>
    <div class="adt-grid">
        <div class="adt-field"><label for="adt-courier">Courier <small>(required)</small></label>
            <select id="adt-courier" name="courier" required><option value="">Choose courier</option><?= adtv_opts(array_map(fn($c) => ["badge" => $c[0], "color" => $c[1]], ADT_COURIERS), (string)($src["courier"] ?? "")) ?></select></div>
        <label class="adt-field"><span>Company <small>(required)</small></span><input type="text" name="company" class="adt-caps" value="<?= $v("company") ?>" maxlength="100" autocapitalize="characters" autocomplete="organization" required><small>Type the company. Letters turn into CAPITALS automatically.</small></label>
        <label class="adt-field"><span>Vehicle <small>(required)</small></span><input type="text" name="vehicle" value="<?= $v("vehicle") ?>" maxlength="100" required></label>
        <div class="adt-field"><label for="adt-req-date">Requested by (date and time) <small>(required)</small></label>
            <div class="adt-pair"><input id="adt-req-date" type="date" name="req_date" value="<?= $v("req_date") ?>" required><input type="time" name="req_time" value="<?= $v("req_time") ?>" aria-label="Requested time" required></div></div>
        <label class="adt-field" data-adt-track<?= $self ? "" : " hidden" ?>><span>Tracking # / Schedule # <small>(required)</small></span><input type="text" name="tracking_no" value="<?= $v("tracking_no") ?>" minlength="3" maxlength="60" required<?= $self ? "" : " disabled" ?>><small>Locked after you send it. Changes need Admin Section confirmation.</small></label>
    </div>
    <h3 class="adt-sec">Delivery contact</h3>
    <?php
}

/** Field | Current | Requested table of an open correction. */
function adtv_cmp(array $t, array $new) {
    $cur = adt_fix_current($t);
    $o = '<table class="adt-cmp"><thead><tr><th scope="col">Field</th><th scope="col">Current</th><th scope="col">Requested</th></tr></thead><tbody>';
    foreach ($new as $k => $v) $o .= '<tr><th scope="row">' . h(ADT_FIX_FIELDS[$k]) . '</th><td>' . h(adt_fix_show($k, $cur[$k])) . '</td><td><strong>' . h(adt_fix_show($k, $v)) . '</strong></td></tr>';
    return $o . "</tbody></table>";
}

/** Correction of a locked self-booked delivery: the open request (answer form for the Admin section), or the last answer + the request form for the requester. */
function adtv_correction($conn, $t, array $actor, array $logs, array $old) {
    $d = $t["delivery"];
    if ($d["fix_at"]) {
        $fix = adt_fix_data($t);
        if (adt_can_decide_fix($t, $actor)): ?>
        <div class="adt-box adt-box-warn">
            <h3>Correction requested</h3>
            <p class="adt-muted"><?= h($fix["name"]) ?> &middot; <?= h(adtv_when($d["fix_at"])) ?> &middot; &ldquo;<?= h($d["fix_reason"]) ?>&rdquo;</p>
            <?= adtv_cmp($t, $fix["new"]) ?>
            <form method="post" class="adt-fix-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="decide_fix"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>"><input type="hidden" name="fix_at" value="<?= h($d["fix_at"]) ?>">
                <label class="adt-field">Remarks (required to decline)<input type="text" name="remarks" maxlength="500"></label>
                <div class="adt-box-foot">
                    <button type="submit" name="decision" value="DECLINE" class="btn btn-light" onclick="this.form.remarks.required=true;">Decline</button>
                    <button type="submit" name="decision" value="CONFIRM" class="btn btn-primary" onclick="this.form.remarks.required=false;">Confirm change</button>
                </div>
            </form>
        </div>
        <?php else: ?>
        <div class="adt-box">
            <h3>Waiting for Admin Section</h3>
            <p class="adt-muted">Sent <?= h(adtv_when($d["fix_at"])) ?>. The current values stay until it is confirmed.</p>
            <?= adtv_cmp($t, $fix["new"]) ?>
        </div>
        <?php endif;
        return;
    }
    $last = null;
    foreach ($logs as $lg) if (in_array($lg["action"], ["CORRECTION_CONFIRM", "CORRECTION_DECLINE"], true)) $last = $lg;
    $declined = $last && $last["action"] === "CORRECTION_DECLINE";
    $can = adt_can_request_fix($t, $actor);
    $typed = $can && ($old["action"] ?? "") === "request_fix" && (int)($old["ticket_id"] ?? 0) === (int)$t["id"];
    $btn = $can ? '<button type="button" class="btn btn-light" data-adt-fix-open aria-controls="adt-fix" aria-expanded="' . ($typed ? "true" : "false") . '">Request correction</button>' : "";
    if ($last && adt_is_requester($t, $actor)):
        $who = "";
        try { $who = (string)(ap_rows($conn, "SELECT full_name FROM users WHERE id=?", "i", (int)$last["actor_id"])[0]["full_name"] ?? ""); } catch (RuntimeException $e) { error_log("admin_tickets fix name: " . $e->getMessage()); } ?>
        <div class="adt-box <?= $declined ? "adt-box-bad" : "adt-box-ok" ?>">
            <strong><?= $declined ? "Correction declined" : "Correction confirmed" ?></strong>
            <p class="adt-muted"><?= h($last["details"]) ?> <?= h($who !== "" ? $who : $last["actor_email"]) ?> &middot; <?= h(adtv_when($last["created_at"])) ?></p>
            <?php if ($declined && $can): ?><div><?= $btn ?></div><?php endif; ?>
        </div>
    <?php endif;
    if (!$can) return;
    if (!($declined && adt_is_requester($t, $actor))) echo '<div class="adt-fix-open">' . $btn . "</div>";
    if (!$typed) {
        $at = (string)$d["requested_at"];
        $old = ["tracking_no" => $t["tracking_no"], "courier" => $d["courier"], "company" => $d["company"], "vehicle" => $d["vehicle"], "req_date" => substr($at, 0, 10), "req_time" => substr($at, 11, 5), "reason" => ""];
    }
    $v = fn($k) => h($old[$k] ?? ""); ?>
    <div class="adt-box" id="adt-fix"<?= $typed ? "" : " hidden" ?>>
        <h3>Request correction</h3>
        <p class="adt-muted">Change only what is wrong. The Admin section confirms before it is applied.</p>
        <form method="post" class="adt-fix-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="request_fix"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
            <div class="adt-grid">
                <label class="adt-field">Tracking # / Schedule #<input type="text" name="tracking_no" value="<?= $v("tracking_no") ?>" minlength="3" maxlength="60" required></label>
                <div class="adt-field"><label for="adt-fix-courier">Courier</label>
                    <select id="adt-fix-courier" name="courier" required><?= adtv_opts(array_map(fn($c) => ["badge" => $c[0], "color" => $c[1]], ADT_COURIERS), (string)($old["courier"] ?? "")) ?></select></div>
                <label class="adt-field">Company<input type="text" name="company" class="adt-caps" value="<?= $v("company") ?>" maxlength="100" autocapitalize="characters" required></label>
                <label class="adt-field">Vehicle<input type="text" name="vehicle" value="<?= $v("vehicle") ?>" maxlength="100" required></label>
                <div class="adt-field"><label for="adt-fix-date">Requested by (date and time)</label>
                    <div class="adt-pair"><input id="adt-fix-date" type="date" name="req_date" value="<?= $v("req_date") ?>" required><input type="time" name="req_time" value="<?= $v("req_time") ?>" aria-label="Requested time" required></div></div>
                <label class="adt-field"><span>Reason <small>(required)</small></span><input type="text" name="reason" value="<?= $v("reason") ?>" minlength="3" maxlength="500" required></label>
            </div>
            <div class="adt-box-foot">
                <button type="button" class="btn btn-light" data-adt-fix-cancel>Cancel</button>
                <button type="submit" class="btn btn-primary">Send to Admin section</button>
            </div>
        </form>
    </div>
    <?php
}

/** Monitoring block of a booked courier delivery: a form for whoever booked it until Completed, read-only for everyone else. */
function adtv_monitor($t, array $actor, array $old) {
    $d = $t["delivery"]; ?>
    <div class="adt-dlv<?= adt_can_track($t, $actor) ? " adt-dlv-edit" : "" ?>">
    <h3>Delivery monitoring</h3>
    <?php if (!adt_can_track($t, $actor)):
        $stop = trim(($d["stop_date"] ? date("M j, Y", strtotime($d["stop_date"])) : "") . ($d["stop_from"] ? " " . date("g:i A", strtotime($d["stop_from"])) : "") . ($d["stop_to"] ? " to " . date("g:i A", strtotime($d["stop_to"])) : ""));
        $trip = ($d["stops"] !== null ? (int)$d["stops"] . ((int)$d["stops"] === 1 ? " stop" : " stops") : "-") . " / " . ($d["distance_km"] !== null ? (float)$d["distance_km"] . " km" : "-"); ?>
    <dl class="adt-meta adt-meta-4">
        <div><dt>Delivery status</dt><dd><?= adtv_dchip($d["delivery_status"]) ?></dd></div>
        <div><dt>Reach Final Stop By</dt><dd><?= h($stop !== "" ? $stop : "-") ?></dd></div>
        <div><dt>Completed</dt><dd><?= h(adtv_when($d["completed_at"])) ?></dd></div>
        <div><dt>Destination / Distance</dt><dd><?= h($trip) ?></dd></div>
        <div><dt>Price</dt><dd><?= adtv_money($d["price"]) ?></dd></div>
        <div><dt>Payment</dt><dd><?= h($d["payment"] ?: "-") ?></dd></div>
        <div><dt>Last update</dt><dd><?= h(adtv_when($d["updated_at"])) ?></dd></div>
    </dl>
    <?php else:
        if (($old["action"] ?? "") !== "update_delivery" || (int)($old["ticket_id"] ?? 0) !== (int)$t["id"]) {
            $done = (string)($d["completed_at"] ?? "");
            $old = ["delivery_status" => $d["delivery_status"], "stop_date" => $d["stop_date"] ?? "", "stop_from" => substr((string)($d["stop_from"] ?? ""), 0, 5), "stop_to" => substr((string)($d["stop_to"] ?? ""), 0, 5),
                "done_date" => substr($done, 0, 10), "done_time" => substr($done, 11, 5), "stops" => $d["stops"] ?? "", "distance_km" => $d["distance_km"] !== null ? (float)$d["distance_km"] : "",
                "price" => $d["price"] !== null ? number_format((float)$d["price"], 2) : "", "payment" => $d["payment"] ?? ""];
        }
        $v = fn($k) => h($old[$k] ?? ""); ?>
    <form method="post" class="adt-dlv-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="update_delivery"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
        <div class="adt-grid">
            <div class="adt-field"><label for="adt-dstatus">Delivery status</label>
                <select id="adt-dstatus" name="delivery_status" required><?= adtv_opts(array_map(fn($c) => ["color" => $c], ADT_DLV_STATUSES), (string)($old["delivery_status"] ?? "")) ?></select></div>
            <div class="adt-dlv-col">
                <div class="adt-field"><label for="adt-stop-date">Reach Final Stop By</label>
                    <div class="adt-pair adt-window">
                        <span><small>Date</small><input id="adt-stop-date" type="date" name="stop_date" value="<?= $v("stop_date") ?>"></span>
                        <span><small>From</small><input type="time" name="stop_from" value="<?= $v("stop_from") ?>" aria-label="Reach Final Stop By from"></span>
                        <span><small>To</small><input type="time" name="stop_to" value="<?= $v("stop_to") ?>" aria-label="Reach Final Stop By to"></span>
                    </div></div>
                <div class="adt-field"><label for="adt-done-date">Completed (date and time)</label>
                    <div class="adt-pair"><input id="adt-done-date" type="date" name="done_date" value="<?= $v("done_date") ?>"><input type="time" name="done_time" value="<?= $v("done_time") ?>" aria-label="Completed time"></div>
                    <small>Required when the status is Completed.</small></div>
            </div>
        </div>
        <div class="adt-grid adt-grid-3">
            <div class="adt-field"><label for="adt-stops">Destination / Distance</label>
                <div class="adt-pair">
                    <span class="adt-unit"><input id="adt-stops" type="number" name="stops" value="<?= $v("stops") ?>" min="0" max="99" step="1" inputmode="numeric"><b>stops</b></span>
                    <span class="adt-unit"><input type="number" name="distance_km" value="<?= $v("distance_km") ?>" min="0" max="99999.9" step="0.1" inputmode="decimal" aria-label="Distance in km"><b>km</b></span>
                </div></div>
            <label class="adt-field">Price (&#8369;)<input type="text" name="price" value="<?= $v("price") ?>" inputmode="decimal" maxlength="16"></label>
            <div class="adt-field"><label for="adt-payment">Payment</label>
                <select id="adt-payment" name="payment"><option value="">Choose payment</option><?= adtv_opts(array_fill_keys(ADT_PAYMENTS, []), (string)($old["payment"] ?? "")) ?></select></div>
        </div>
        <div class="adt-dlv-foot"><small class="adt-muted">Locks once the status is Completed.</small><button type="submit" class="btn btn-primary">Save update</button></div>
    </form>
    <?php endif; ?>
    </div>
    <?php
}

/** Approval item rows or Booking fields for a new ticket, a draft or a resend. $src = posted values ($old) or the ticket row. */
function adtv_fields($type, array $src, $ticket, array $actor, $courier = false) {
    $req = strtoupper((string)($src["requesting_dept"] ?? $src["requesting"] ?? ""));
    $groups = adt_requesting_groups($actor);
    $mine = array_merge(...array_values($groups));
    if (!in_array($req, $mine, true)) $req = strtoupper((string)$actor["department"]);
    $recv = array_map("strtoupper", (array)($src["receivers"] ?? []));
    ?>
    <div class="adt-grid adt-depts">
        <div class="adt-field adt-wide"><label for="adt-reqdept">Requesting Department / Section <small>(required)</small></label>
            <select id="adt-reqdept" name="requesting_dept" data-adt-req data-groups required>
                <?php if (!in_array($req, $mine, true)): // nothing preselected: the browser would silently pick the first option ?><option value="" selected>Choose a department</option><?php endif; ?>
                <?php foreach ($groups as $g => $list): ?><optgroup label="<?= h(loaf_title($g)) ?>"><?php foreach ($list as $d): ?><option value="<?= h($d) ?>" <?= $req === $d ? "selected" : "" ?>><?= h(adt_req_title($d)) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
            </select></div>
        <?php if ($type === "APPROVAL"): ?>
        <fieldset class="adt-field adt-wide adt-recv">
            <legend>Involved Department / Section <small>(optional)</small></legend>
            <p class="adt-muted adt-hint">The Admin Section always receives this ticket. Tick only the other departments that must approve it.</p>
            <div class="adt-branches">
                <?php foreach (adt_dept_list() as $d): if ($d === "ADMIN OFFICE") continue; ?><label class="adt-branch"><input type="checkbox" name="receivers[]" value="<?= h($d) ?>" <?= in_array($d, $recv, true) ? "checked" : "" ?>><?= h(adt_dept_title($d)) ?></label><?php endforeach; ?>
            </div>
        </fieldset>
        <?php endif; ?>
    </div>
    <?php
    if ($type === "BOOKING") {
        $v = fn($k) => h($src[$k] ?? "");
        if ($courier) adtv_courier($src, $ticket); ?>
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
            <legend>Entry <span class="adt-item-no"></span></legend>
            <?php if ($iid > 0): ?><input type="hidden" name="items[<?= $n ?>][id]" value="<?= $iid ?>"><?php endif; ?>
            <?= adtv_drop("items[$n][name]", (string)($it["name"] ?? $it["item_name"] ?? "")) ?>
            <label class="adt-field adt-wide">Description<textarea name="items[<?= $n ?>][description]" rows="2" minlength="2" maxlength="500" required><?= h($it["description"] ?? "") ?></textarea></label>
            <label class="adt-field">Amount (&#8369;)<input type="text" inputmode="decimal" name="items[<?= $n ?>][amount]" value="<?= h(($it["amount"] ?? "") === "0.00" ? "" : ($it["amount"] ?? "")) ?>" placeholder="Optional"></label>
            <?= adtv_att($n, $f) ?>
            <button type="button" class="btn btn-light adt-remove" data-adt-remove>Remove entry</button>
        </fieldset>
        <?php endforeach; ?>
    </div>
    <template id="adt-item-tpl">
        <fieldset class="adt-item" data-n="__N__">
            <legend>Entry <span class="adt-item-no"></span></legend>
            <?= adtv_drop("items[__N__][name]", "") ?>
            <label class="adt-field adt-wide">Description<textarea name="items[__N__][description]" rows="2" minlength="2" maxlength="500" required></textarea></label>
            <label class="adt-field">Amount (&#8369;)<input type="text" inputmode="decimal" name="items[__N__][amount]" placeholder="Optional"></label>
            <?= adtv_att("__N__", []) ?>
            <button type="button" class="btn btn-light adt-remove" data-adt-remove>Remove entry</button>
        </fieldset>
    </template>
    <div class="adt-row">
        <button type="button" class="btn btn-light" data-adt-add>Add entry</button>
        <small class="adt-muted" data-adt-left>Up to <?= ADT_MAX_ITEMS ?> entries. The total is computed when you send.</small>
    </div>
    <?php
}
$listTitle = ["mine" => "My Tickets", "adl" => "ADL Review", "queue" => "Admin Queue", "involved" => "To Approve"][$mode] ?? "";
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
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261222">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1076.1">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <div class="card ap-head adt-head">
        <div>
            <h1>Admin Tickets</h1>
            <p>Send approval and delivery tickets to the Admin section and track each one until it is done.</p>
        </div>
        <?php if ($ready): ?>
        <nav class="adt-tabs" aria-label="Admin Tickets">
            <?php if (adt_can_create($actor)): ?><a class="btn <?= $mode === "new" ? "ap-on" : "btn-primary" ?>" href="?mode=new" <?= $mode === "new" ? 'aria-current="page"' : "" ?>>New Ticket</a><?php endif; ?>
            <a class="btn <?= $mode === "mine" ? "ap-on" : "btn-light" ?>" href="?mode=mine" <?= $mode === "mine" ? 'aria-current="page"' : "" ?>>My Tickets</a>
            <?php if ($actor["is_adl"]): ?><a class="btn <?= $mode === "adl" ? "ap-on" : "btn-light" ?>" href="?mode=adl" <?= $mode === "adl" ? 'aria-current="page"' : "" ?>>ADL Review<?= $counts["adl"] > 0 ? ' <span class="adt-count">' . intval($counts["adl"]) . "</span>" : "" ?></a><?php endif; ?>
            <?php if (!empty($counts["involved_any"])): ?><a class="btn <?= $mode === "involved" ? "ap-on" : "btn-light" ?>" href="?mode=involved" <?= $mode === "involved" ? 'aria-current="page"' : "" ?>>To Approve<?= !empty($counts["involved"]) ? ' <span class="adt-count">' . intval($counts["involved"]) . "</span>" : "" ?></a><?php endif; ?>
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
            <div class="adt-field"><label for="adt-type">Request type <small>(required)</small></label>
                <select id="adt-type" name="type" onchange="this.form.submit()"><?php foreach ($types as $code => $label): ?><option value="<?= h($code) ?>" <?= $newType === $code ? "selected" : "" ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
            <noscript><button type="submit" class="btn btn-light">Show fields</button></noscript>
        </form>
        <?php $selfHint = "Give the delivery contact and the drop pin or location. Enter the tracking number from your courier account."; $adminHint = "Give the delivery contact and the drop pin or location. The Admin section adds the tracking number once booked."; ?>
        <p class="adt-muted adt-hint"<?= $newType === "BOOKING" ? ' data-adt-bookhint data-self="' . h($selfHint) . '" data-admin="' . h($adminHint) . '"' : "" ?>><?= $newType === "APPROVAL" ? "List what needs approval. Each entry needs at least one file, an item picture or a receipt (JPEG or PDF), up to 10 per entry." : (($old["booked_by"] ?? "") === "SELF" ? $selfHint : $adminHint) ?></p>
        <form method="post" enctype="multipart/form-data" class="adt-form" data-adt-form>
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= h(ap_form_token()) ?>">
            <input type="hidden" name="ticket_type" value="<?= h($newType) ?>">
            <?php adtv_fields($newType, ($old["ticket_type"] ?? "") === $newType ? $old : [], null, $actor, $newType === "BOOKING" && adt_courier_on($conn, null, $actor)); ?>
            <div class="adt-actions">
                <button type="submit" name="action" value="save_draft" class="btn btn-light" formnovalidate>Save draft</button>
                <button type="submit" name="action" value="send" class="btn btn-primary">Send ticket</button>
            </div>
        </form>
    </div>

    <?php elseif ($mode === "view" && $ticket):
        $t = $ticket; $isApproval = $t["ticket_type"] === "APPROVAL";
        $back = $defaultMode === "queue" ? "queue" : ($defaultMode === "adl" ? "adl" : "mine");
        if (adt_involved_match($t, $actor) && !adt_scope_match($t, $actor) && !$actor["is_admin_office"]) $back = "involved"; ?>
    <a class="adt-back" href="?mode=<?= h($back) ?>">&larr; Back to <?= h(["mine" => "my tickets", "adl" => "ADL review", "queue" => "the admin queue", "involved" => "tickets to approve"][$back]) ?></a>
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
            <?php if ($t["requesting"] !== ""): ?><div><dt>Requesting</dt><dd><?= h(adt_req_title($t["requesting"])) ?></dd></div><?php endif; ?>
            <?php if ($t["receivers"]): ?><div><dt>Receiving</dt><dd><?= h(implode(", ", array_map("adt_dept_title", $t["receivers"]))) ?></dd></div><?php endif; ?>
            <div><dt>Admin</dt><dd><?= $t["admin_name"] ? h($t["admin_name"]) . " &middot; " . h(adtv_date($t["admin_at"])) : "-" ?></dd></div>
            <?php if ($isApproval): ?><div><dt>Total</dt><dd><strong><?= adtv_money($t["total_amount"]) ?></strong></dd></div><?php endif; ?>
            <?php if ($t["tracking_no"] && empty($t["delivery"])): ?><div><dt>Tracking #</dt><dd><strong><?= h($t["tracking_no"]) ?></strong></dd></div><?php endif; ?>
        </dl>
        <?php if ($t["last_remarks"] && in_array($t["status"], ["FOR_REVISION", "REJECTED", "PENDING_ADL", "PENDING_ADMIN"], true)): ?>
        <div class="adt-note"><strong><?= $t["status"] === "REJECTED" ? "Rejection remarks" : ($t["status"] === "FOR_REVISION" ? "Revision remarks" : "Last remarks") ?>:</strong> <?= nl2br(h($t["last_remarks"])) ?></div>
        <?php endif; ?>

        <?php $invD = adt_involved_depts($t); if ($invD && $t["status"] !== "DRAFT"): ?>
        <h3>Involved departments</h3>
        <ul class="adt-inv">
            <?php foreach ($invD as $d): $m = $t["marks"][$d] ?? null; ?>
            <li><strong><?= h(adt_dept_title($d)) ?></strong>
                <?php if ($m && $m["state"] === "MARKED"): ?><span class="adt-chip adt-st-approved">Approved</span> <span class="adt-muted"><?= h($m["user_name"]) ?> &middot; <?= h(adtv_date($m["marked_at"])) ?></span>
                <?php elseif ($m): ?><span class="adt-chip adt-st-for_revision">Asked for revision</span> <span class="adt-muted"><?= h($m["user_name"]) ?> &middot; <?= h(adtv_date($m["marked_at"])) ?></span>
                <?php else: ?><span class="adt-chip">Waiting</span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php if ($isApproval): ?>
        <h3>Entries</h3>
        <?php if (!$t["items"]): ?>
        <p class="adt-muted">No entries yet.</p>
        <?php else: ?>
        <table class="adt-tbl adt-tbl-items">
            <thead><tr><th scope="col">#</th><th scope="col">Category</th><th scope="col">Amount</th><th scope="col">Item picture</th><th scope="col">Receipt</th></tr></thead>
            <tbody>
            <?php foreach ($t["items"] as $i => $it): ?>
            <tr>
                <td data-label="#"><?= $i + 1 ?></td>
                <td data-label="Category"><div><?= h($it["item_name"]) ?><?php if ($it["description"] !== ""): ?><small class="adt-muted"><?= nl2br(h($it["description"])) ?></small><?php endif; ?></div></td>
                <td data-label="Amount"><?= adtv_money($it["amount"]) ?></td>
                <?php foreach (["ITEM_PHOTO" => "Item picture", "RECEIPT" => "Receipt"] as $kind => $label): $fl = $it["files"][$kind] ?? []; ?>
                <td data-label="<?= $label ?>"><div class="adt-files">
                    <?php if (!$fl): ?><span class="adt-muted">None</span><?php endif; ?>
                    <?php foreach ($fl as $f): if (stripos((string)$f["mime"], "pdf") !== false): ?>
                    <a class="adt-pdf" href="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" target="_blank" rel="noopener noreferrer" title="<?= h($f["original_name"]) ?>"><span>PDF</span><?= h($f["original_name"]) ?></a>
                    <?php else: ?>
                    <a class="adt-thumb" href="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" target="_blank" rel="noopener noreferrer"><img src="admin_ticket_file.php?id=<?= intval($f["id"]) ?>" alt="<?= h($label . " for " . $it["item_name"]) ?>" loading="lazy" width="72" height="72"></a>
                    <?php endif; endforeach; ?>
                </div></td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total</th><td data-label="Total"><strong><?= adtv_money($t["total_amount"]) ?></strong></td><td colspan="2"></td></tr></tfoot>
        </table>
        <?php endif; ?>
        <?php else: ?>
        <h3>Delivery details</h3>
        <dl class="adt-meta<?= $t["delivery"] ? " adt-meta-4" : "" ?>">
            <?php if ($dlv = $t["delivery"]): ?>
            <div><dt>Booked by</dt><dd><?= $dlv["booked_by"] === "SELF" ? "Self-Book" : "Admin Section" ?></dd></div>
            <div><dt>Courier</dt><dd><?= h($dlv["courier"] ?: "-") ?></dd></div>
            <div><dt>Company</dt><dd><?= h($dlv["company"] ?: "-") ?></dd></div>
            <div><dt>Vehicle</dt><dd><?= h($dlv["vehicle"] ?: "-") ?></dd></div>
            <div><dt>Requested by (date and time)</dt><dd><?= h(adtv_when($dlv["requested_at"])) ?></dd></div>
            <?php endif; ?>
            <div><dt>Contact person</dt><dd><?= h($t["contact_person"] ?: "-") ?></dd></div>
            <div><dt>Contact number</dt><dd><?= $t["contact_number"] ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $t["contact_number"])) . '">' . h($t["contact_number"]) . "</a>" : "-" ?></dd></div>
            <div><dt>Drop pin / location</dt><dd><?= !$t["drop_pin_url"] ? "-" : (stripos($t["drop_pin_url"], "https://") === 0 && filter_var($t["drop_pin_url"], FILTER_VALIDATE_URL) ? '<a href="' . h($t["drop_pin_url"]) . '" target="_blank" rel="noopener noreferrer">Open map</a>' : h($t["drop_pin_url"])) ?></dd></div>
            <?php if ($t["requester_type"] === "BRANCH"): ?><div><dt>Pickup location</dt><dd><?= h($t["pickup_location"] ?: "-") ?></dd></div><?php endif; ?>
            <?php if ($t["delivery"] && $t["tracking_no"]): ?><div><dt>Tracking #<?= $t["delivery"]["booked_by"] === "SELF" && $t["status"] === "BOOKED" ? " (locked)" : "" ?></dt><dd><strong><?= h($t["tracking_no"]) ?></strong></dd></div><?php endif; ?>
        </dl>
        <?php if ($t["delivery"] && $t["status"] === "BOOKED") {
            if ($t["delivery"]["booked_by"] === "SELF") adtv_correction($conn, $t, $actor, $logs, $old);
            adtv_monitor($t, $actor, $old);
        } ?>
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
            <?= adtv_decision($t, "ADL_APPROVE", "Approve", "ADL_REVISION") ?>
        </div>
        <?php endif; ?>

        <?php if (adt_can_involved($t, $actor)): ?>
        <div class="adt-panel">
            <h3>Approval for <?= h(adt_dept_title(strtoupper($actor["department"]))) ?></h3>
            <?= adtv_decision($t, "INVOLVED_APPROVE", "Approve", "INVOLVED_REVISION") ?>
        </div>
        <?php endif; ?>

        <?php if (adt_can_admin($t, $actor)): ?>
        <div class="adt-panel">
            <h3>Admin decision</h3>
            <?= $isApproval ? adtv_decision($t, "ADMIN_APPROVE", "Approve", "ADMIN_REVISION", "ADMIN_REJECT") : adtv_decision($t, "BOOKED", "Mark Booked", "ADMIN_REVISION", "ADMIN_REJECT", true) ?>
        </div>
        <?php endif; ?>

        <?php if (adt_can_edit($t, $actor)): $draft = $t["status"] === "DRAFT"; ?>
        <div class="adt-panel">
            <h3 class="adt-sec"><?= $draft ? "Edit draft" : "Revise &amp; resend" ?></h3>
            <div class="adt-tiles">
                <div><span>Requested by</span><strong><?= h($t["requester_name"]) ?></strong></div>
                <div><span>Request type</span><strong><?= h($types[$t["ticket_type"]] ?? $t["ticket_type"]) ?></strong></div>
            </div>
            <p class="adt-muted adt-hint"><?= $t["ticket_type"] === "APPROVAL" ? "List what needs approval. Each entry needs at least one file, an item picture or a receipt (JPEG or PDF). Saved files stay unless you remove them." : "Give the delivery contact and the drop pin or location." ?><?= $t["status"] === "FOR_REVISION" && $t["revision_by"] === "INV" ? " After you resend, only the department that asked for the revision reviews it again; departments that already approved keep their approval." : "" ?></p>
            <form method="post" enctype="multipart/form-data" class="adt-form" data-adt-form>
                <?= csrf_field() ?>
                <input type="hidden" name="form_token" value="<?= h(ap_form_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
                <?php adtv_fields($t["ticket_type"], $old ?: $t, $t, $actor, $t["ticket_type"] === "BOOKING" && adt_courier_on($conn, $t, $actor)); ?>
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
                <?php if ((string)$lg["details"] !== "" && strcasecmp(trim((string)$lg["details"]), adtv_action((string)$lg["action"])) !== 0): ?><p><?= nl2br(h($lg["details"])) ?></p><?php endif; ?>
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
            <div class="adt-field adt-inline"><label for="adt-fstatus">Status</label>
                <select id="adt-fstatus" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $code => $label): if ($mode === "queue" && $code === "DRAFT") continue; ?>
                    <option value="<?= h($code) ?>"<?= $fStatus === $code ? " selected" : "" ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="adt-field adt-inline">Search<input type="search" name="q" value="<?= h($fQ) ?>" placeholder="Ticket # or name" maxlength="80"></label>
            <button type="submit" class="btn btn-light">Apply</button>
            <?php if ($fType !== "" || $fStatus !== "" || $fQ !== ""): ?><a class="btn btn-light" href="?mode=<?= h($mode) ?>">Clear</a><?php endif; ?>
        </form>
        <?php endif; ?>
        <?php if (!$rows): ?>
        <div class="adt-empty">
            <h3><?= $fType !== "" || $fStatus !== "" || $fQ !== "" ? "No tickets match these filters" : ($mode === "adl" ? "Nothing to review" : "No tickets yet") ?></h3>
            <p class="adt-muted"><?= $mode === "adl" ? "Branch tickets assigned to you appear here while they wait for your approval." : ($mode === "queue" ? "Sent tickets appear here." : ($mode === "involved" ? "Approval tickets that need your department's approval appear here after the Admin section approves them." : "Tickets you or your team send appear here, together with your drafts.")) ?></p>
            <?php if ($mode === "mine" && adt_can_create($actor)): ?><a class="btn btn-primary" href="?mode=new">New Ticket</a><?php endif; ?>
        </div>
        <?php else: ?>
        <?php $showAmt = false; foreach ($rows as $r) if ($r["ticket_type"] === "APPROVAL") { $showAmt = true; break; } // bookings carry no amount; the Admin section only books ?>
        <table class="adt-tbl adt-tbl-list<?= $showAmt ? "" : " adt-no-amt" ?>">
            <thead><tr><th scope="col">Ticket</th><th scope="col">Type</th><th scope="col">From</th><?php if ($showAmt): ?><th scope="col">Amount</th><?php endif; ?><th scope="col">Status</th><th scope="col">Updated</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $booked = $r["status"] === "BOOKED" && !empty($r["dlv_courier"]); ?>
            <tr>
                <td data-label="Ticket"><div><a href="?mode=view&amp;id=<?= intval($r["id"]) ?>"><strong><?= h(adtv_no($r)) ?></strong></a><?php if ($r["ticket_type"] === "APPROVAL"): ?> <span class="adt-muted"><?= intval($r["item_count"]) ?> <?= intval($r["item_count"]) === 1 ? "entry" : "entries" ?></span><?php endif; ?></div></td>
                <td data-label="Type"><div><?= h($types[$r["ticket_type"]] ?? $r["ticket_type"]) ?><?php if (!empty($r["dlv_courier"])): ?><small class="adt-muted"><?= h($r["dlv_courier"]) ?> &middot; <?= $r["dlv_by"] === "SELF" ? "Self-Book" : "Admin Section" ?></small><?php endif; ?></div></td>
                <td data-label="From"><div><span class="adt-clip"><?= h(adtv_from($r)) ?></span><small class="adt-clip adt-muted"><?= h($r["requester_name"]) ?></small></div></td>
                <?php if ($showAmt): ?><td data-label="Amount"><?= $r["ticket_type"] === "APPROVAL" ? adtv_money($r["total_amount"]) : "" ?></td><?php endif; ?>
                <td data-label="Status"><div><?php if ($booked): ?><?= $r["dlv_fix_at"] ? '<span class="adt-chip adt-dlv-waiting"><i class="adt-dot" aria-hidden="true"></i>' . ($mode === "queue" ? "Correction to review" : "Correction pending") . "</span>" : adtv_dchip($r["dlv_status"]) ?><?php else: ?><?= adtv_chip($r["status"]) ?><?php endif; ?><?php if (!$booked && $r["status"] === "BOOKED" && $r["tracking_no"]): ?><small class="adt-clip"><?= h($r["tracking_no"]) ?></small><?php elseif ($r["status"] === "PENDING_INVOLVED" && (int)$r["pending_n"] > 0): ?><small class="adt-muted">Waiting for <?= (int)$r["pending_n"] ?> more <?= (int)$r["pending_n"] === 1 ? "department" : "departments" ?></small><?php elseif ($r["revision_by"] && in_array($r["status"], ["PENDING_ADL", "PENDING_ADMIN"], true)): ?><small class="adt-muted">Revised</small><?php endif; ?></div></td>
                <td data-label="Updated"><?= $r["updated_at"] ? h(date("M j, Y", strtotime((string)$r["updated_at"]))) : "-" ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<script src="assets/ordesk-select.js?v=20261222" data-scope=".adt-page"></script>
<script>
(function () {
    var MAX = <?= ADT_MAX_ITEMS ?>;
    function initAtt(att) {
        if (!att || att._st) return;
        var st = att._st = {rows: [], sel: null}, MAXF = <?= ADT_MAX_FILES ?>, MAXNEW = 20; // PHP max_file_uploads is 20 per request
        try { JSON.parse(att.getAttribute("data-existing") || "[]").forEach(function (f) { st.rows.push({old: true, id: f.id, url: f.url, name: f.name, size: f.size, role: f.role, pdf: f.pdf}); }); } catch (e) {}
        var q = function (s) { return att.querySelector(s); }, label = {photo: "Item picture", receipt: "Receipt"};
        var list = q("[data-adt-list]"), prev = q("[data-adt-prev]"), msg = q("[data-adt-msg]"), picker = q("[data-adt-picker]"), swap = q("[data-adt-swap]"), rmBox = q("[data-adt-rm]"), chips = q("[data-adt-chips]"), drop = q("[data-adt-drop]");
        var n = att.closest(".adt-item").getAttribute("data-n");
        function say(t) { msg.textContent = t || ""; msg.hidden = !t; }
        function live() { return st.rows.filter(function (r) { return !r.removed; }); }
        function formNew() { var c = 0; att.closest("form").querySelectorAll("[data-adt-att]").forEach(function (a) { if (a._st) c += a._st.rows.filter(function (r) { return !r.old && !r.removed; }).length; }); return c; }
        function sizeOf(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(b / 1024)) + " KB"; }
        function fileRow(f, role) { return {old: false, file: f, role: role, name: f.name, size: sizeOf(f.size), pdf: /\.pdf$/i.test(f.name), url: URL.createObjectURL(f)}; }
        function add(files) {
            var bad = 0, over = 0, many = 0;
            Array.prototype.forEach.call(files, function (f) {
                if (!/\.(jpe?g|pdf)$/i.test(f.name)) { bad++; return; }
                if (live().length >= MAXF) { over++; return; }
                if (formNew() >= MAXNEW) { many++; return; }
                var l = live(), hasP = l.some(function (r) { return r.role === "photo"; }), hasR = l.some(function (r) { return r.role === "receipt"; });
                var r = fileRow(f, !hasP ? "photo" : (!hasR ? "receipt" : "photo"));
                st.rows.push(r); if (!st.sel) st.sel = r;
            });
            say(bad ? "Only JPEG or PDF files can be attached." : over ? "An entry can have up to " + MAXF + " files." : many ? "Up to " + MAXNEW + " new files can be sent at once. Save the ticket, then add more." : "");
            render();
        }
        function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
        function thumb(r) {
            if (r.pdf) return el("span", "adt-fthumb adt-fthumb-pdf", "PDF");
            var s = el("span", "adt-fthumb"), i = el("img"); i.src = r.url; i.alt = ""; s.appendChild(i); return s;
        }
        function render(focusRole) {
            var rows = live(), at = -1;
            if (st.sel && st.sel.removed) st.sel = null;
            if (!st.sel && rows.length) st.sel = rows[0];
            list.textContent = "";
            rows.forEach(function (r, idx) {
                var d = el("div", "adt-file" + (r === st.sel ? " is-sel" : "")), main = el("button", "adt-file-main"), t = el("span", "adt-file-txt");
                main.type = "button"; main.setAttribute("aria-pressed", r === st.sel ? "true" : "false");
                t.appendChild(el("span", "adt-file-name", r.name)); t.appendChild(el("span", "adt-file-meta", r.size + (r.old ? " · saved" : " · not uploaded yet")));
                if (r === st.sel) t.appendChild(el("span", "adt-file-now", "PREVIEWING"));
                main.appendChild(thumb(r)); main.appendChild(t);
                main.addEventListener("click", function () { st.sel = r; render(); });
                d.appendChild(main);
                var seg = el("div", "adt-role"); seg.setAttribute("role", "group"); seg.setAttribute("aria-label", "File type for " + r.name);
                ["photo", "receipt"].forEach(function (k) {
                    var b = el("button", "adt-role-b" + (r.role === k ? " on" : ""), label[k]); b.type = "button"; b.setAttribute("aria-pressed", r.role === k ? "true" : "false"); b.dataset.role = k;
                    if (r.old) b.disabled = true; // a saved file keeps its type; remove it and add it again to change
                    b.addEventListener("click", function () { r.role = k; render(); var nb = list.children[idx] && list.children[idx].querySelector('[data-role="' + k + '"]'); if (nb) nb.focus(); });
                    seg.appendChild(b);
                });
                d.appendChild(seg);
                var rm = el("button", "btn adt-file-rm", "Remove"); rm.type = "button"; rm.setAttribute("aria-label", "Remove " + r.name);
                rm.addEventListener("click", function () { r.removed = true; if (!r.old) URL.revokeObjectURL(r.url); render(); q("[data-adt-pick]").focus(); });
                d.appendChild(rm); list.appendChild(d);
            });
            var p = rows.filter(function (r) { return r.role === "photo"; }).length, c = rows.length - p;
            chips.textContent = "";
            chips.appendChild(el("span", "adt-chip" + (rows.length ? " ok" : ""), rows.length + " of " + MAXF + " files"));
            if (rows.length) { chips.appendChild(el("span", "adt-chip", "Item picture: " + p)); chips.appendChild(el("span", "adt-chip", "Receipt: " + c)); }
            var s = st.sel; prev.hidden = !s;
            if (s) {
                q("[data-p-role]").textContent = label[s.role]; q("[data-p-name]").textContent = s.name;
                q("[data-p-meta]").textContent = (s.pdf ? "PDF" : "Image") + " · " + s.size;
                q("[data-p-note]").textContent = s.old ? "Saved with this ticket." : "Check that this is the right file for this entry before you send. It has not been uploaded yet.";
                var box = q("[data-p-box]"); box.textContent = "";
                if (s.pdf) { box.appendChild(el("div", "adt-prev-pdf", "PDF file")); } else { var im = el("img"); im.src = s.url; im.alt = "Preview of " + s.name; box.appendChild(im); }
                var o = q("[data-p-open]"); o.href = s.url; q("[data-p-change]").hidden = s.old;
            }
            try {
                ["photo", "receipt"].forEach(function (k) { var dt = new DataTransfer(); st.rows.forEach(function (r) { if (!r.old && !r.removed && r.role === k) dt.items.add(r.file); }); q('[data-adt-out="' + k + '"]').files = dt.files; });
            } catch (e) { say("This browser cannot attach files here. Please use a current browser."); }
            rmBox.textContent = "";
            st.rows.forEach(function (r) { if (r.old && r.removed) { var i = document.createElement("input"); i.type = "hidden"; i.name = "items[" + n + "][remove][]"; i.value = r.id; rmBox.appendChild(i); } });
        }
        q("[data-adt-pick]").addEventListener("click", function () { picker.click(); });
        picker.addEventListener("change", function () { add(picker.files); picker.value = ""; });
        q("[data-p-change]").addEventListener("click", function () { swap.click(); });
        swap.addEventListener("change", function () {
            var f = swap.files[0], s = st.sel; swap.value = "";
            if (!f || !s || s.old) return;
            if (!/\.(jpe?g|pdf)$/i.test(f.name)) { say("Only JPEG or PDF files can be attached."); return; }
            URL.revokeObjectURL(s.url); var r = fileRow(f, s.role); s.file = r.file; s.name = r.name; s.size = r.size; s.pdf = r.pdf; s.url = r.url; say(""); render();
        });
        ["dragenter", "dragover"].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add("is-over"); }); });
        ["dragleave", "drop"].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove("is-over"); }); });
        drop.addEventListener("drop", function (e) { add(e.dataTransfer.files); });
        render();
    }
    document.querySelectorAll("[data-adt-att]").forEach(initAtt);
    document.querySelectorAll("[data-adt-form]").forEach(function (form) {
        var rq = form.querySelector("[data-adt-req]"); // the requesting department cannot also be a receiver
        function syncRecv() { form.querySelectorAll(".adt-recv input").forEach(function (c) { var same = rq && c.value === rq.value; if (same) c.checked = false; c.disabled = !!same; }); }
        if (rq) { rq.addEventListener("change", syncRecv); syncRecv(); }
        var track = form.querySelector("[data-adt-track]"), hint = document.querySelector("[data-adt-bookhint]");
        if (track) form.querySelectorAll('input[name="booked_by"]').forEach(function (radio) {
            radio.addEventListener("change", function () {
                var self = radio.value === "SELF";
                track.hidden = !self;
                track.querySelector("input").disabled = !self;
                if (hint) hint.textContent = hint.getAttribute(self ? "data-self" : "data-admin");
            });
        });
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
            initAtt(box.lastElementChild.querySelector("[data-adt-att]"));
            box.lastElementChild.querySelector("input").focus();
            sync();
        });
        box.addEventListener("click", function (e) {
            var b = e.target.closest("[data-adt-remove]");
            if (b) { b.closest(".adt-item").remove(); sync(); add.focus(); }
        });
        sync();
    });
    var fixBox = document.getElementById("adt-fix"), fixBtn = document.querySelector("[data-adt-fix-open]");
    if (fixBox && fixBtn) {
        var fixShow = function (on) { fixBox.hidden = !on; fixBtn.setAttribute("aria-expanded", on ? "true" : "false"); (on ? fixBox.querySelector("input[name=tracking_no]") : fixBtn).focus(); };
        fixBtn.addEventListener("click", function () { fixShow(true); });
        fixBox.querySelector("[data-adt-fix-cancel]").addEventListener("click", function () { fixBox.querySelector("form").reset(); fixShow(false); });
    }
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
