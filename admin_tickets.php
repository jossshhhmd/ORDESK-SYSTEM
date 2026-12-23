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
            adtx_flash("success", adt_update_delivery($conn, $actor, $id, $_POST) ? "Delivery updated." : "No changes to save.");
            adtx_go("?mode=view&id=" . $id);
        } elseif ($action === "save_remarks") {
            adtx_flash("success", adt_save_remarks($conn, $actor, $id, $_POST) ? "Remarks saved." : "No changes to save.");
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
$rows = []; $ticket = null; $loadError = ""; $kpiCounts = []; $paging = ["page" => 1, "pages" => 1, "total" => 0, "approvals" => 0];
$kpi = (string)($_GET["kpi"] ?? "");
if (!isset(ADT_KPIS[$kpi]) || !in_array($mode, ["queue", "mine"], true)) $kpi = "";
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
            // KPI cards: the Admin queue, and My Tickets for accounts that have courier booking
            if ($mode === "queue" || ($mode === "mine" && adt_courier_on($conn, null, $actor))) $kpiCounts = adt_kpi_counts($conn, $actor, $mode);
            if (!$kpiCounts) $kpi = "";
            $rows = adt_list($conn, $actor, $mode, ["type" => $_GET["type"] ?? "", "status" => $_GET["status"] ?? "", "q" => $_GET["q"] ?? "", "kpi" => $kpi, "page" => $_GET["page"] ?? 1], $paging);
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
    $m = ["CREATE_DRAFT" => "Draft saved", "UPDATE_DRAFT" => "Draft updated", "SEND" => "Ticket sent", "RESEND" => "Revised and resent", "DRAFT" => "Draft saved", "PENDING_ADL" => "Sent to ADL", "PENDING_ADMIN" => "Sent to Admin", "ADL_APPROVE" => "ADL approved", "INVOLVED_APPROVE" => "Involved department approved", "INVOLVED_REVISION" => "Involved department asked for revision", "PENDING_INVOLVED" => "Sent to involved departments", "ADL_REVISION" => "ADL asked for revision", "ADMIN_APPROVE" => "Admin approved", "ADMIN_REVISION" => "Admin asked for revision", "ADMIN_REJECT" => "Admin rejected", "BOOKED" => "Booked", "CANCEL" => "Cancelled", "DELETE_DRAFT" => "Draft deleted", "ADL_ASSIGN" => "ADL branches assigned", "ADL_REASSIGN" => "Pending ticket moved to a new ADL", "DELIVERY_UPDATE" => "Delivery updated", "SELF_BOOKED" => "Booked by requester", "CORRECTION_REQUEST" => "Correction requested", "CORRECTION_CONFIRM" => "Correction confirmed", "CORRECTION_DECLINE" => "Correction declined", "REMARKS" => "Admin remarks saved", "DELIVERY_EDIT_DONE" => "Edited after Completed", "SENT" => "Sent to ADL", "FOR_REVISION" => "Sent back for revision", "APPROVED" => "Approved", "REJECTED" => "Rejected", "CANCELLED" => "Cancelled"];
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
function adtv_dchip($status) { $s = adt_dlv_label($status); return '<span class="adt-chip adt-dlv-' . h(strtolower($s)) . '"><i class="adt-dot" aria-hidden="true"></i>' . h($s) . "</span>"; }
function adtv_opts(array $values, $sel) { // value => [data attributes]
    $o = "";
    foreach ($values as $v => $data) {
        $o .= '<option value="' . h($v) . '"' . ($sel === (string)$v ? " selected" : "");
        foreach ($data as $k => $d) $o .= " data-" . $k . '="' . h($d) . '"';
        $o .= ">" . h($v) . "</option>";
    }
    return $o;
}

/** Vehicle dropdown: one list per courier, only the chosen courier's is enabled. $keep = stored courier + vehicle, so text typed before the list stays selectable. */
function adtv_vehicle($uid, $courier, $vehicle, array $keep = []) { ?>
    <div data-adt-vehicles>
        <div class="adt-field" data-adt-veh=""<?= isset(ADT_VEHICLES[$courier]) ? " hidden" : "" ?>><label>Vehicle <small>(required)</small></label>
            <select disabled aria-label="Vehicle"><option value="">Choose the courier first</option></select></div>
        <?php foreach (ADT_VEHICLES as $c => $list): $on = $courier === $c; $id = $uid . "-veh-" . strtolower($c);
            if (($keep["courier"] ?? "") === $c && (string)($keep["vehicle"] ?? "") !== "" && !in_array($keep["vehicle"], $list, true)) $list[] = $keep["vehicle"]; ?>
        <div class="adt-field" data-adt-veh="<?= h($c) ?>"<?= $on ? "" : " hidden" ?>><label for="<?= h($id) ?>">Vehicle <small>(required)</small></label>
            <select id="<?= h($id) ?>" name="vehicle" required<?= $on ? "" : " disabled" ?>><option value="">Choose vehicle</option><?= adtv_opts(array_fill_keys($list, ["color" => ADT_COURIERS[$c][1]]), $on ? (string)$vehicle : "") ?></select></div>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Saved delivery row -> the route fields of the form. */
function adtv_route_src(array $d) {
    $kind = (string)($d["origin_kind"] ?? "");
    return ["origin_kind" => $kind, "origin_branch" => $kind === "BRANCH" ? (string)$d["company"] : "", "origin_section" => $kind === "SECTION" ? (string)$d["company"] : "",
        "trip" => (string)($d["trip"] ?? "ONE"), "via" => array_values(array_filter(explode(",", (string)($d["via_branches"] ?? "")), "strlen"))];
}

/** Branch / Section, pickup, Trip and pasabay stops. $middle = fields that sit between the pickup and the Trip. $ownBranch = the branch of a branch account ('' for head office). */
function adtv_route($conn, $uid, array $src, array $actor, $ownBranch, $exceptId, $middle = "", $loose = false) { // $loose: nothing preselected or required (old free-text company)
    $list = adt_branches($conn);
    $own = strtoupper(trim((string)$ownBranch));
    $kind = $own !== "" ? "BRANCH" : (string)($src["origin_kind"] ?? "");
    if ($kind !== "SECTION" && $kind !== "BRANCH") $kind = $loose ? "" : "BRANCH";
    $branch = $own !== "" ? $own : strtoupper((string)($src["origin_branch"] ?? ""));
    $group = $list[$branch]["group"] ?? strtoupper((string)($src["origin_group"] ?? "SW"));
    $section = strtoupper((string)($src["origin_section"] ?? ""));
    $trip = ($src["trip"] ?? "") === "TWO" && $kind === "BRANCH" ? "TWO" : "ONE";
    $via = array_values(array_filter(array_map("strtoupper", array_merge((array)($src["via"] ?? []), [(string)($src["via_add"] ?? "")])), "strlen"));
    $byGroup = [];
    foreach ($list as $code => $b) $byGroup[$b["group"]][$b["areas"][0] ?? "No area"][] = (string)$code;
    if (!isset($byGroup[$group])) $group = (string)(array_key_first($byGroup) ?? "SW");
    $options = function (array $areas) {
        ksort($areas, SORT_NATURAL);
        $o = [];
        foreach ($areas as $area => $codes) foreach ($codes as $c) $o[$area][$c] = $c . ($area === "No area" ? "" : " \u{00B7} " . $area);
        return $o;
    };
    $areasOf = []; foreach ($list as $code => $b) $areasOf[(string)$code] = $b["areas"];
    ?>
    <div class="adt-routing" data-adt-route data-own="<?= h($own) ?>" data-areas="<?= h(json_encode((object)$areasOf)) ?>" data-open="<?= h(json_encode(adt_open_branches($conn, $exceptId))) ?>" data-via="<?= h(json_encode($via)) ?>">
        <?php if ($own !== ""): ?>
        <div class="adt-pickup"><span>Booking For: your branch</span><strong><?= h(adt_branch_label($conn, $own)) ?></strong></div>
        <?php else: ?>
        <div class="adt-field" role="radiogroup" aria-label="Booking For: Branch or Section"><span>Booking For (Branch / Section) <small>(required)</small></span>
            <div class="adt-segs">
                <?php foreach (["BRANCH" => "Branch", "SECTION" => "Section"] as $k => $label): ?><label class="adt-segb"><input type="radio" name="origin_kind" value="<?= $k ?>" <?= $kind === $k ? "checked" : "" ?><?= $loose ? "" : " required" ?>><b><?= $label ?></b></label><?php endforeach; ?>
            </div>
        </div>
        <div class="adt-grid" data-adt-kind="BRANCH"<?= $kind === "BRANCH" ? "" : " hidden" ?>>
            <div class="adt-field"><label for="<?= $uid ?>-group">Company group <small>(required)</small></label>
                <select id="<?= $uid ?>-group" name="origin_group" required<?= $kind === "BRANCH" ? "" : " disabled" ?>><?php foreach (ADT_GROUPS as $g => $label): if (empty($byGroup[$g])) continue; ?><option value="<?= h($g) ?>" <?= $group === $g ? "selected" : "" ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
            <div class="adt-field">
                <?php foreach ($byGroup as $g => $areas): $on = $kind === "BRANCH" && $g === $group; ?>
                <div class="adt-field" data-adt-group="<?= h($g) ?>"<?= $g === $group ? "" : " hidden" ?>><label for="<?= $uid ?>-branch-<?= h($g) ?>">Branch <small>(required)</small></label>
                    <select id="<?= $uid ?>-branch-<?= h($g) ?>" name="origin_branch" data-groups required<?= $on ? "" : " disabled" ?>>
                        <option value="">Choose branch</option>
                        <?php foreach ($options($areas) as $area => $codes): ?><optgroup label="<?= h($area) ?>"><?php foreach ($codes as $c => $short): ?><option value="<?= h($c) ?>" data-short="<?= h($short) ?>" <?= $branch === (string)$c ? "selected" : "" ?>><?= h($c) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
                    </select></div>
                <?php endforeach; ?>
                <small data-adt-pick><?= $trip === "TWO" ? "Two Way starts at H.O. and ends at this branch." : "This is the pickup branch." ?></small>
            </div>
        </div>
        <div class="adt-field" data-adt-kind="SECTION"<?= $kind === "SECTION" ? "" : " hidden" ?>><label for="<?= $uid ?>-section">Section <small>(required)</small></label>
            <select id="<?= $uid ?>-section" name="origin_section" required<?= $kind === "SECTION" ? "" : " disabled" ?>>
                <option value="">Choose section</option>
                <?php foreach (array_merge(...array_values(adt_requesting_groups($actor))) as $d): ?><option value="<?= h($d) ?>" <?= $section === $d ? "selected" : "" ?>><?= h(adt_req_title($d)) ?></option><?php endforeach; ?>
            </select>
            <small>Only the sections under your department are listed.</small></div>
        <?php endif; ?>
        <?= $middle ?>
        <div class="adt-field" role="radiogroup" aria-label="Trip"><span>Trip <small>(required)</small></span>
            <div class="adt-segs">
                <?php foreach (ADT_TRIPS as $k => $label): ?><label class="adt-segb"><input type="radio" name="trip" value="<?= $k ?>" <?= $trip === $k ? "checked" : "" ?> <?= $k === "TWO" && $kind !== "BRANCH" ? "disabled" : "" ?> required><b><?= $label ?></b></label><?php endforeach; ?>
            </div>
        </div>
        <p class="adt-muted adt-oneonly" data-adt-oneonly<?= $kind === "BRANCH" ? " hidden" : "" ?>>Two Way (pasabay) is for branch bookings only.</p>
        <div class="adt-two" data-adt-two hidden>
            <div class="adt-field"><span>Pasabay branches on the way <small>(pick at least one)</small></span>
                <small data-adt-same></small>
                <div class="adt-stops" data-adt-stops></div></div>
            <div class="adt-field"><label for="<?= $uid ?>-add">Add another branch on the route <small>(any area)</small></label>
                <select id="<?= $uid ?>-add" name="via_add" data-adt-via-add>
                    <option value="">Choose a branch</option>
                    <?php foreach (array_keys($list) as $c): ?><option value="<?= h($c) ?>"><?= h($c) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <div class="adt-routeline" data-adt-line aria-live="polite" hidden></div>
    </div>
    <?php
}

/** Courier section of the Courier Booking form. */
function adtv_courier($conn, array $src, $ticket, array $actor) {
    if (!isset($src["courier"])) { // saved row; after a failed POST the posted fields win
        $d = $ticket["delivery"] ?? [];
        $src = ["courier" => $d["courier"] ?? "", "vehicle" => $d["vehicle"] ?? "", "req_date" => substr((string)($d["requested_at"] ?? ""), 0, 10),
            "booked_by" => $d["booked_by"] ?? "ADMIN", "tracking_no" => $ticket["tracking_no"] ?? "", "booker_name" => $d["booker_name"] ?? $actor["name"], "booker_number" => $d["booker_number"] ?? ""] + ($d ? adtv_route_src($d) : []);
    }
    $v = fn($k) => h($src[$k] ?? "");
    $self = ($src["booked_by"] ?? "") === "SELF";
    $branchUser = $ticket ? $ticket["requester_type"] === "BRANCH" : $actor["is_branch"];
    $own = $branchUser ? (string)($ticket ? $ticket["requester_branch"] : $actor["branch"]) : "";
    ?>
    <h3 class="adt-sec">Courier details</h3>
    <div class="adt-field adt-who" role="radiogroup" aria-labelledby="adt-who-label">
        <span id="adt-who-label">Who will book? <small>(required)</small></span>
        <div class="adt-choices">
            <label class="adt-choice"><input type="radio" name="booked_by" value="ADMIN" <?= $self ? "" : "checked" ?> required><span><b>Admin Section</b><small>They book it and update the delivery.</small></span></label>
            <label class="adt-choice"><input type="radio" name="booked_by" value="SELF" <?= $self ? "checked" : "" ?>><span><b>Self-Book</b><small>You already booked it. You update the delivery; Admin Section adds remarks.</small></span></label>
        </div>
    </div>
    <div class="adt-grid">
        <div class="adt-field"><label for="adt-courier">Courier <small>(required)</small></label>
            <select id="adt-courier" name="courier" required><option value="">Choose courier</option><?= adtv_opts(array_map(fn($c) => ["badge" => $c[0], "color" => $c[1]], ADT_COURIERS), (string)($src["courier"] ?? "")) ?></select></div>
        <?php adtv_vehicle("adt-new", (string)($src["courier"] ?? ""), (string)($src["vehicle"] ?? ""), $ticket["delivery"] ?? []); ?>
    </div>
    <?php ob_start(); ?>
    <div class="adt-grid">
        <label class="adt-field"><span>Booking Date <small>(required)</small></span><input type="date" name="req_date" value="<?= $v("req_date") ?>" required></label>
        <label class="adt-field" data-adt-track<?= $self ? "" : " hidden" ?>><span>Tracking # / Schedule # <small>(required)</small></span><input type="text" name="tracking_no" value="<?= $v("tracking_no") ?>" minlength="3" maxlength="60" required<?= $self ? "" : " disabled" ?>><small>Locked after you send it. Changes need Admin Section confirmation.</small></label>
    </div>
    <?php
    adtv_route($conn, "adt-new", $src, $actor, $own, (int)($ticket["id"] ?? 0), ob_get_clean()); ?>
    <h3 class="adt-sec">Booker contact</h3>
    <div class="adt-grid">
        <label class="adt-field"><span>Booker name <small>(required)</small></span><input type="text" name="booker_name" value="<?= h($src["booker_name"] ?? $actor["name"]) ?>" minlength="2" maxlength="100" required></label>
        <label class="adt-field"><span>Booker number <small>(required)</small></span><input type="tel" name="booker_number" value="<?= $v("booker_number") ?>" pattern="[0-9+\- ]{7,20}" maxlength="20" required><small>7 to 20 digits, + or -</small></label>
    </div>
    <h3 class="adt-sec">Drop-off contact</h3>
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
    if ($last && adt_is_requester($t, $actor)): ?>
        <div class="adt-box <?= $declined ? "adt-box-bad" : "adt-box-ok" ?>">
            <strong><?= $declined ? "Correction declined" : "Correction confirmed" ?></strong>
            <p class="adt-muted"><?= nl2br(h($last["details"])) ?><br><?= h($last["actor_name"] ?: $last["actor_email"]) ?> &middot; <?= h(adtv_when($last["created_at"])) ?></p>
            <?php if ($declined && $can): ?><div><?= $btn ?></div><?php endif; ?>
        </div>
    <?php endif;
    if (!$can) return;
    if (!($declined && adt_is_requester($t, $actor))) echo '<div class="adt-fix-open">' . $btn . "</div>";
    if (!$typed) {
        $old = ["tracking_no" => $t["tracking_no"], "courier" => $d["courier"], "vehicle" => $d["vehicle"], "req_date" => substr((string)$d["requested_at"], 0, 10), "reason" => ""] + adtv_route_src($d);
    }
    $v = fn($k) => h($old[$k] ?? "");
    $own = $t["requester_type"] === "BRANCH" ? (string)$t["requester_branch"] : ""; ?>
    <div class="adt-box" id="adt-fix"<?= $typed ? "" : " hidden" ?>>
        <h3>Request correction</h3>
        <p class="adt-muted">Change only what is wrong. The Admin section confirms before it is applied.</p>
        <form method="post" class="adt-fix-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="request_fix"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
            <div class="adt-grid">
                <label class="adt-field">Tracking # / Schedule #<input type="text" name="tracking_no" value="<?= $v("tracking_no") ?>" minlength="3" maxlength="60" required></label>
                <div class="adt-field"><label for="adt-fix-courier">Courier</label>
                    <select id="adt-fix-courier" name="courier" required><?= adtv_opts(array_map(fn($c) => ["badge" => $c[0], "color" => $c[1]], ADT_COURIERS), (string)($old["courier"] ?? "")) ?></select></div>
                <?php adtv_vehicle("adt-fix", (string)($old["courier"] ?? ""), (string)($old["vehicle"] ?? ""), $d); ?>
                <label class="adt-field">Booking Date<input type="date" name="req_date" value="<?= $v("req_date") ?>" required></label>
            </div>
            <?php $legacy = ($d["origin_kind"] ?? "") === "" && $own === ""; if ($legacy): // booked before V2.1084: the old company text stays unless Branch / Section is picked ?>
            <p class="adt-muted">Saved company: <strong><?= h($d["company"] ?: "-") ?></strong>. It stays as it is unless you choose a branch or section below.</p>
            <?php endif; adtv_route($conn, "adt-fix", $old, $actor, $own, (int)$t["id"], "", $legacy); ?>
            <label class="adt-field"><span>Reason <small>(required)</small></span><input type="text" name="reason" value="<?= $v("reason") ?>" minlength="3" maxlength="500" required></label>
            <div class="adt-box-foot">
                <button type="button" class="btn btn-light" data-adt-fix-cancel>Cancel</button>
                <button type="submit" class="btn btn-primary">Send to Admin section</button>
            </div>
        </form>
    </div>
    <?php
}

/** "Reason for edit" field, shown once the delivery is Completed. After a failed save the typed text comes back. */
function adtv_reason($value) {
    return '<label class="adt-field adt-wide"><span>Reason for edit <small>(required after Completed)</small></span><input type="text" name="edit_reason" value="' . h($value) . '" minlength="3" maxlength="500" required></label>';
}

/** Admin section remarks: a form for the Admin section, plain text for everyone else who can see the ticket. */
function adtv_review($conn, $t, array $actor, array $old) {
    $d = $t["delivery"];
    if (!array_key_exists("admin_remarks", $d)) return;
    $edit = adt_can_track($t, $actor);
    if (!$edit && (string)$d["admin_remarks"] === "") return;
    $who = "";
    if ($d["remarks_by"]) {
        try { $who = (string)(ap_rows($conn, "SELECT full_name FROM users WHERE id=?", "i", (int)$d["remarks_by"])[0]["full_name"] ?? ""); } catch (RuntimeException $e) { error_log("admin_tickets remarks name: " . $e->getMessage()); }
    }
    $stamp = $d["remarks_at"] ? ($who !== "" ? $who . " \u{00B7} " : "") . adtv_when($d["remarks_at"]) : "";
    $posted = ($old["action"] ?? "") === "save_remarks" && (int)($old["ticket_id"] ?? 0) === (int)$t["id"];
    ?>
    <div class="adt-box">
        <h3>Admin Section review</h3>
        <?php if (!$edit): ?>
        <div><?= h($d["admin_remarks"]) ?><small class="adt-muted adt-stamp"><?= h($stamp) ?></small></div>
        <?php else: ?>
        <form method="post" class="adt-dlv-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_remarks"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>">
            <input type="hidden" name="ver" value="<?= h($posted ? ($old["ver"] ?? "") : adt_remarks_ver($d)) ?>">
            <label class="adt-field">Remarks<textarea name="admin_remarks" rows="3" maxlength="1000"><?= h($posted ? ($old["admin_remarks"] ?? "") : $d["admin_remarks"]) ?></textarea></label>
            <?php if ($d["delivery_status"] === "Completed") echo adtv_reason($posted ? ($old["edit_reason"] ?? "") : ""); ?>
            <div class="adt-dlv-foot"><small class="adt-muted"><?= $stamp !== "" ? "Last saved by " . h($stamp) : "" ?></small><button type="submit" class="btn btn-primary">Save remarks</button></div>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

/** Delivery block: status + price. A form for whoever adt_can_monitor allows, read-only for everyone else. */
function adtv_monitor($t, array $actor, array $old) {
    $d = $t["delivery"]; ?>
    <div class="adt-box">
    <h3>Delivery monitoring</h3>
    <?php if (!adt_can_monitor($t, $actor)): ?>
    <dl class="adt-meta adt-meta-4">
        <div><dt>Delivery status</dt><dd><?= adtv_dchip($d["delivery_status"]) ?></dd></div>
        <div><dt>Completed</dt><dd><?= h(adtv_when($d["completed_at"])) ?></dd></div>
        <div><dt>Price</dt><dd><?= adtv_money($d["price"]) ?></dd></div>
        <div><dt>Last update</dt><dd><?= h(adtv_when($d["updated_at"])) ?></dd></div>
    </dl>
    <?php else:
        $done = $d["delivery_status"] === "Completed";
        if (($old["action"] ?? "") !== "update_delivery" || (int)($old["ticket_id"] ?? 0) !== (int)$t["id"]) {
            $old = ["ver" => adt_dlv_ver($d), "delivery_status" => $d["delivery_status"], "price" => $d["price"] !== null ? number_format((float)$d["price"], 2) : ""];
        }
        $v = fn($k) => h($old[$k] ?? ""); $sel = (string)($old["delivery_status"] ?? ""); ?>
    <form method="post" class="adt-dlv-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="update_delivery"><input type="hidden" name="ticket_id" value="<?= intval($t["id"]) ?>"><input type="hidden" name="ver" value="<?= $v("ver") ?>">
        <div class="adt-grid">
            <?php if ($done): ?>
            <div class="adt-field"><span>Delivery status</span><div><?= adtv_dchip("Completed") ?></div><small>Stays Completed. The price can still be corrected, for example when the SOA arrives.</small></div>
            <?php else: ?>
            <div class="adt-field"><label for="adt-dstatus">Delivery status</label>
                <select id="adt-dstatus" name="delivery_status"><?php if ($d["delivery_status"] !== "Cancelled"): ?><option value="" data-color="#b7791f">Pending</option><?php endif; ?><?= adtv_opts(array_map(fn($c) => ["color" => $c], ADT_DLV_DONE), $sel) ?></select></div>
            <?php endif; ?>
            <label class="adt-field"><span>Price (&#8369;) <small>(required for Completed)</small></span><input type="text" name="price" value="<?= $v("price") ?>" inputmode="decimal" maxlength="16"<?= $done || $sel === "Completed" ? " required" : "" ?>></label>
            <?php if ($done) echo adtv_reason($old["edit_reason"] ?? ""); ?>
        </div>
        <div class="adt-dlv-foot"><small class="adt-muted"><?= $done ? "Old and new values are saved in History." : ($d["booked_by"] === "SELF" ? "After Completed, only the Admin Section can edit." : "After Completed, every edit needs a reason.") ?></small><button type="submit" class="btn btn-primary">Save update</button></div>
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
        if ($courier) adtv_courier($GLOBALS["conn"], $src, $ticket, $actor); ?>
        <div class="adt-grid">
            <label class="adt-field"><span>Contact person <small>(required)</small></span><input type="text" name="contact_person" value="<?= $v("contact_person") ?>" minlength="2" maxlength="100" required autocomplete="name"></label>
            <label class="adt-field"><span>Contact number <small>(required)</small></span><input type="tel" name="contact_number" value="<?= $v("contact_number") ?>" pattern="[0-9+\- ]{7,20}" maxlength="20" required autocomplete="tel"><small>7 to 20 digits, + or -</small></label>
            <label class="adt-field adt-wide"><span>Drop pin / location <small>(required)</small></span><input type="text" name="drop_pin_url" value="<?= $v("drop_pin_url") ?>" maxlength="500" placeholder="Map link or address, e.g. H.O" required><small>A map link or a plain location (up to 500 characters)</small></label>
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
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1086">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <div class="card ap-head adt-head">
        <div>
            <h1>Admin Tickets</h1>
            <p>Send approval and courier booking tickets to the Admin section and track each one until it is done.</p>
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
        <?php $selfHint = "Give the contact details and the drop pin or location. Enter the tracking number from your courier account."; $adminHint = "Give the contact details and the drop pin or location. The Admin section adds the tracking number once booked."; ?>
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
        <h3>Booking details</h3>
        <dl class="adt-meta<?= $t["delivery"] ? " adt-meta-4" : "" ?>">
            <?php if ($dlv = $t["delivery"]): $kind = (string)($dlv["origin_kind"] ?? ""); ?>
            <div><dt>Booked by</dt><dd><?= $dlv["booked_by"] === "SELF" ? "Self-Book" : "Admin Section" ?></dd></div>
            <div><dt>Courier</dt><dd><?= h($dlv["courier"] ?: "-") ?></dd></div>
            <div><dt>Vehicle</dt><dd><?= h($dlv["vehicle"] ?: "-") ?></dd></div>
            <div><dt>Booking Date</dt><dd><?= $dlv["requested_at"] ? h(date("M j, Y", strtotime((string)$dlv["requested_at"]))) : "-" ?></dd></div>
            <?php if ($kind === ""): ?>
            <div><dt>Company</dt><dd><?= h($dlv["company"] ?: "-") ?></dd></div>
            <?php else: ?>
            <div><dt>Booking For (<?= $kind === "SECTION" ? "Section" : "Branch" ?>)</dt><dd><?= $dlv["company"] ? h($kind === "SECTION" ? adt_req_title($dlv["company"]) : adt_branch_label($conn, $dlv["company"])) : "-" ?></dd></div>
            <div><dt>Trip</dt><dd><?= h(ADT_TRIPS[$dlv["trip"]] ?? "-") ?></dd></div>
            <div><dt>Route</dt><dd><?= h(adt_route_text($kind, $dlv["company"], $dlv["trip"], $dlv["via_branches"], $t["drop_pin_url"])) ?></dd></div>
            <?php endif; ?>
            <?php if ($t["tracking_no"]): ?><div><dt>Tracking #<?= $dlv["booked_by"] === "SELF" && $t["status"] === "BOOKED" ? " (locked)" : "" ?></dt><dd><strong><?= h($t["tracking_no"]) ?></strong></dd></div><?php endif; ?>
            <?php endif; ?>
            <?php if ($t["delivery"] && array_key_exists("booker_name", $t["delivery"])): $bn = (string)$t["delivery"]["booker_number"]; ?>
            <div><dt>Booker name</dt><dd><?= h($t["delivery"]["booker_name"] ?: "-") ?></dd></div>
            <div><dt>Booker number</dt><dd><?= $bn !== "" ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $bn)) . '">' . h($bn) . "</a>" : "-" ?></dd></div>
            <?php endif; ?>
            <div><dt><?= $t["delivery"] ? "Drop-off contact" : "Contact person" ?></dt><dd><?= h($t["contact_person"] ?: "-") ?></dd></div>
            <div><dt><?= $t["delivery"] ? "Drop-off number" : "Contact number" ?></dt><dd><?= $t["contact_number"] ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $t["contact_number"])) . '">' . h($t["contact_number"]) . "</a>" : "-" ?></dd></div>
            <div><dt>Drop pin / location</dt><dd><?= !$t["drop_pin_url"] ? "-" : (stripos($t["drop_pin_url"], "https://") === 0 && filter_var($t["drop_pin_url"], FILTER_VALIDATE_URL) ? '<a href="' . h($t["drop_pin_url"]) . '" target="_blank" rel="noopener noreferrer">Open map</a>' : h($t["drop_pin_url"])) ?></dd></div>
            <?php if ($t["requester_type"] === "BRANCH"): ?><div><dt>Pickup location</dt><dd><?= h($t["pickup_location"] ?: "-") ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($t["delivery"] && $t["status"] === "BOOKED") {
            adtv_review($conn, $t, $actor, $old);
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
            <p class="adt-muted adt-hint"><?= $t["ticket_type"] === "APPROVAL" ? "List what needs approval. Each entry needs at least one file, an item picture or a receipt (JPEG or PDF). Saved files stay unless you remove them." : "Give the contact details and the drop pin or location." ?><?= $t["status"] === "FOR_REVISION" && $t["revision_by"] === "INV" ? " After you resend, only the department that asked for the revision reviews it again; departments that already approved keep their approval." : "" ?></p>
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
        <?php $bk = $ticket["ticket_type"] === "BOOKING"; ?>
        <ol class="adt-log<?= $bk ? " adt-log-plain" : "" ?>">
            <?php foreach ($logs as $lg): $act = (string)$lg["action"]; $after = $act === "DELIVERY_EDIT_DONE"; ?>
            <li<?= $after ? ' class="adt-log-after"' : "" ?>>
                <strong><?= h(adtv_action($act)) ?></strong>
                <span class="adt-muted"><?= h(adtv_date($lg["created_at"] ?? "")) ?> &middot; <?= h($bk ? ($lg["actor_name"] ?: $lg["actor_email"]) : $lg["actor_email"]) ?></span>
                <?php if ((string)$lg["details"] !== "" && strcasecmp(trim((string)$lg["details"]), adtv_action($act)) !== 0): foreach (explode("\n", (string)$lg["details"]) as $line):
                    $line = rtrim($line, "\r"); $arrow = $after && strpos($line, "Reason: ") !== 0 ? strrpos($line, " \u{2192} ") : false; ?>
                <p><?php if ($arrow !== false): ?><?= h(substr($line, 0, $arrow)) ?> &rarr; <b><?= h(substr($line, $arrow + strlen(" \u{2192} "))) ?></b><?php else: ?><?= h($line) ?><?php endif; ?></p>
                <?php endforeach; endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <?php if ($kpiCounts): ?>
    <nav class="adt-kpis" aria-label="Courier booking summary">
        <?php foreach (ADT_KPIS as $k => $def): ?>
        <a class="adt-kpi<?= $kpi === $k ? " on" : "" ?>" href="?mode=<?= h($mode) ?><?= $kpi === $k ? "" : "&amp;kpi=" . h($k) ?>"<?= $kpi === $k ? ' aria-current="true"' : "" ?>><small><i style="background:<?= h($def[1]) ?>" aria-hidden="true"></i><?= h($def[0]) ?></small><b><?= intval($kpiCounts[$k] ?? 0) ?></b></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <div class="card adt-card">
        <div class="adt-card-head<?= $kpi !== "" ? " adt-kpi-head" : "" ?>"><h2><?= h($kpi !== "" ? ADT_KPIS[$kpi][0] : $listTitle) ?></h2><span class="adt-row"><span class="adt-muted"><?= $paging["total"] ?> shown</span><?php if ($kpi !== ""): ?><a class="btn btn-light" href="?mode=<?= h($mode) ?>">Show all tickets</a><?php endif; ?></span></div>
        <?php if ($mode !== "adl"): ?>
        <form method="get" class="adt-filter" role="search">
            <input type="hidden" name="mode" value="<?= h($mode) ?>">
            <input type="hidden" name="type" value="<?= h($fType) ?>">
            <?php if ($kpi !== ""): ?><input type="hidden" name="kpi" value="<?= h($kpi) ?>"><?php endif; ?>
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
            <h3><?= $fType !== "" || $fStatus !== "" || $fQ !== "" || $kpi !== "" ? "No tickets match these filters" : ($mode === "adl" ? "Nothing to review" : "No tickets yet") ?></h3>
            <p class="adt-muted"><?= $mode === "adl" ? "Branch tickets assigned to you appear here while they wait for your approval." : ($mode === "queue" ? "Sent tickets appear here." : ($mode === "involved" ? "Approval tickets that need your department's approval appear here after the Admin section approves them." : "Tickets you or your team send appear here, together with your drafts.")) ?></p>
            <?php if ($mode === "mine" && adt_can_create($actor)): ?><a class="btn btn-primary" href="?mode=new">New Ticket</a><?php endif; ?>
        </div>
        <?php else: ?>
        <?php $showAmt = $paging["approvals"] > 0; // bookings carry no amount; decided over every page so the columns do not change between pages
        $showRoute = !$showAmt && array_key_exists("dlv_company", $rows[0]); // Route takes Amount's place when the list is courier bookings only ?>
        <table class="adt-tbl adt-tbl-list<?= $showAmt ? "" : ($showRoute ? " adt-tbl-route" : " adt-no-amt") ?>">
            <thead><tr><th scope="col">Ticket</th><th scope="col">Type</th><th scope="col">From</th><?php if ($showAmt): ?><th scope="col">Amount</th><?php endif; ?><?php if ($showRoute): ?><th scope="col">Route</th><?php endif; ?><th scope="col">Status</th><th scope="col">Updated</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $booked = $r["status"] === "BOOKED" && !empty($r["dlv_courier"]); ?>
            <tr>
                <td data-label="Ticket"><div><a href="?mode=view&amp;id=<?= intval($r["id"]) ?>"><strong><?= h(adtv_no($r)) ?></strong></a><?php if ($r["ticket_type"] === "APPROVAL"): ?> <span class="adt-muted"><?= intval($r["item_count"]) ?> <?= intval($r["item_count"]) === 1 ? "entry" : "entries" ?></span><?php endif; ?></div></td>
                <td data-label="Type"><div><?= h($types[$r["ticket_type"]] ?? $r["ticket_type"]) ?><?php if (!empty($r["dlv_courier"])): ?><small class="adt-muted"><?= h($r["dlv_courier"]) ?> &middot; <?= $r["dlv_by"] === "SELF" ? "Self-Book" : "Admin Section" ?></small><?php endif; ?></div></td>
                <td data-label="From"><div><span class="adt-clip"><?= h(adtv_from($r)) ?></span><small class="adt-clip adt-muted"><?= h($r["requester_name"]) ?></small></div></td>
                <?php if ($showAmt): ?><td data-label="Amount"><?= $r["ticket_type"] === "APPROVAL" ? adtv_money($r["total_amount"]) : "" ?></td><?php endif; ?>
                <?php if ($showRoute): [$rf, $re, $rn] = adt_route_parts($r["dlv_kind"], $r["dlv_company"], $r["dlv_trip"], $r["dlv_via"], $r["drop_pin_url"]); ?><td data-label="Route"><div><span class="adt-clip" title="<?= h($rf . ($re === "" ? "" : " \u{2192} " . $re)) ?>"><?= $rf === "" ? "-" : h($rf) . ($re === "" ? "" : " &rarr; " . h($re)) ?></span><small class="adt-clip adt-muted"><?= h($rn) ?></small></div></td><?php endif; ?>
                <td data-label="Status"><div><?php if ($booked): ?><?= $r["dlv_fix_at"] ? '<span class="adt-chip adt-dlv-pending"><i class="adt-dot" aria-hidden="true"></i>' . ($mode === "queue" ? "Correction to review" : "Correction pending") . "</span>" : adtv_dchip($r["dlv_status"]) ?><?php else: ?><?= adtv_chip($r["status"]) ?><?php endif; ?><?php if (!$booked && $r["status"] === "BOOKED" && $r["tracking_no"]): ?><small class="adt-clip"><?= h($r["tracking_no"]) ?></small><?php elseif ($r["status"] === "PENDING_INVOLVED" && (int)$r["pending_n"] > 0): ?><small class="adt-muted">Waiting for <?= (int)$r["pending_n"] ?> more <?= (int)$r["pending_n"] === 1 ? "department" : "departments" ?></small><?php elseif ($r["revision_by"] && in_array($r["status"], ["PENDING_ADL", "PENDING_ADMIN"], true)): ?><small class="adt-muted">Revised</small><?php endif; ?></div></td>
                <td data-label="Updated"><?= $r["updated_at"] ? h(date("M j, Y", strtotime((string)$r["updated_at"]))) : "-" ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($paging["pages"] > 1):
            $pgLink = fn($n) => "?" . h(http_build_query(array_filter(["mode" => $mode, "type" => $fType, "status" => $fStatus, "q" => $fQ, "kpi" => $kpi], "strlen") + ["page" => $n]));
            $pgBtn = fn($on, $n, $label) => $on ? '<a class="btn btn-light" href="' . $pgLink($n) . '">' . $label . '</a>' : '<span class="btn btn-light" aria-disabled="true">' . $label . '</span>';
            $pgNow = $paging["page"]; ?>
        <nav class="adt-pg" aria-label="Ticket pages">
            <span class="adt-muted">Showing <?= ($pgNow - 1) * 20 + 1 ?>-<?= min($paging["total"], $pgNow * 20) ?> of <?= $paging["total"] ?> tickets</span>
            <span class="adt-row"><?= $pgBtn($pgNow > 1, $pgNow - 1, "Previous") . $pgBtn($pgNow < $paging["pages"], $pgNow + 1, "Next") ?></span>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<script src="assets/ordesk-select.js?v=2.1084" data-scope=".adt-page"></script>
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
    function refresh(sel) { var w = sel.closest(".os-select"); if (w && w.osRefresh) w.osRefresh(); } // the shared dropdown keeps its own disabled state and label
    function setOn(wrap, on) { wrap.hidden = !on; wrap.querySelectorAll("input, select").forEach(function (f) { f.disabled = !on; refresh(f); }); }
    function vehicles(courier) {
        var form = courier.closest("form");
        form.querySelectorAll("[data-adt-veh]").forEach(function (w) { var c = w.getAttribute("data-adt-veh"); if (c) setOn(w, c === courier.value); else w.hidden = !!courier.value; });
    }
    document.addEventListener("change", function (e) {
        if (e.target.name === "courier") vehicles(e.target);
        if (e.target.name === "delivery_status") e.target.closest("form").querySelector('[name="price"]').required = e.target.value === "Completed";
    });
    document.addEventListener("reset", function (e) { var c = e.target.querySelector('select[name="courier"]'); if (c) setTimeout(function () { vehicles(c); }, 0); });
    document.querySelectorAll("[data-adt-route]").forEach(function (box) {
        var own = box.getAttribute("data-own"), areas = JSON.parse(box.getAttribute("data-areas")), open = JSON.parse(box.getAttribute("data-open"));
        var via = JSON.parse(box.getAttribute("data-via")), q = function (s) { return box.querySelector(s); };
        var stops = q("[data-adt-stops]"), two = q("[data-adt-two]"), line = q("[data-adt-line]"), add = q("[data-adt-via-add]");
        function checked(name) { var r = q('input[name="' + name + '"]:checked'); return r ? r.value : ""; }
        function kind() { return own ? "BRANCH" : checked("origin_kind"); }
        function branch() { if (own) return own; var s = q("[data-adt-group]:not([hidden]) select"); return s ? s.value : ""; }
        function chip(code) {
            var l = document.createElement("label"), i = document.createElement("input"), t = document.createElement("span"), b = document.createElement("b");
            l.className = "adt-stop"; i.type = "checkbox"; i.name = "via[]"; i.value = code; i.checked = via.indexOf(code) >= 0;
            b.textContent = code; t.appendChild(b);
            if (open.indexOf(code) >= 0) { var s = document.createElement("small"); s.textContent = "Has an open booking"; t.appendChild(s); }
            i.addEventListener("change", function () { if (i.checked) via.push(code); else via = via.filter(function (v) { return v !== code; }); route(); });
            l.appendChild(i); l.appendChild(t); return l;
        }
        function route() {
            var k = kind(), from = branch(), trip = checked("trip"), sec = q('select[name="origin_section"]'), text = "";
            if (k === "SECTION") { if (sec && sec.value) text = sec.options[sec.selectedIndex].textContent + " \u2192 Drop pin / location"; }
            else if (from && trip === "TWO") text = "Route: " + ["H.O"].concat(Array.from(stops.querySelectorAll("input:checked"), function (i) { return i.value; }), from).join(" \u2192 "); // chip order = saved order
            else if (from) text = "Route: " + from + " \u2192 Drop pin / location";
            line.textContent = text; line.hidden = !text;
        }
        function draw() {
            var from = branch(), mine = (areas[from] || [])[0];
            via = via.filter(function (v, n) { return v !== from && via.indexOf(v) === n; });
            var same = Object.keys(areas).filter(function (c) { return c !== from && mine && areas[c][0] === mine; }).sort(); // the area shown next to each branch
            stops.textContent = "";
            same.concat(via.filter(function (v) { return same.indexOf(v) < 0; })).forEach(function (c) { stops.appendChild(chip(c)); });
            q("[data-adt-same]").textContent = same.length ? "Same area as " + from + " (" + mine + ") is listed first." : (from ? "" : "Choose the branch first.");
            route();
        }
        function sync() {
            var k = kind(), isBranch = k === "BRANCH";
            if (!own) {
                box.querySelectorAll("[data-adt-kind]").forEach(function (w) { setOn(w, w.getAttribute("data-adt-kind") === k); });
                if (isBranch) { var g = q('select[name="origin_group"]').value; box.querySelectorAll("[data-adt-group]").forEach(function (w) { setOn(w, w.getAttribute("data-adt-group") === g); }); }
            }
            var t2 = q('input[name="trip"][value="TWO"]');
            t2.disabled = !isBranch;
            if (!isBranch && t2.checked) q('input[name="trip"][value="ONE"]').checked = true;
            q("[data-adt-oneonly]").hidden = isBranch;
            var pick = q("[data-adt-pick]"); if (pick) pick.textContent = checked("trip") === "TWO" ? "Two Way starts at H.O. and ends at this branch." : "This is the pickup branch.";
            setOn(two, isBranch && checked("trip") === "TWO");
            draw();
        }
        box.addEventListener("change", function (e) {
            if (e.target === add) { if (add.value && via.indexOf(add.value) < 0) via.push(add.value); add.value = ""; refresh(add); draw(); }
            else if (e.target.name !== "via[]") sync();
        });
        var form = box.closest("form"); if (form) form.addEventListener("reset", function () { var saved = via.slice(); setTimeout(function () { via = saved; sync(); }, 0); });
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
