<?php
/* V2.1047 LOG Approvals: departments ask LOG to approve, return or decline a request. Rules live in helpers/log_approvals.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/log_approvals.php";
require_once __DIR__ . "/helpers/vendor_picker.php";

ordesk_require_login();
ordesk_require_module_access("LOG_APPROVALS");
$actor = loa_actor();
$isQueueUser = $actor["is_approver"] || $actor["is_admin"];
$canDecide = loa_can_decide($actor);
$canRequest = $actor["can_request"];

require_csrf_for_post();

function h($v) { return htmlspecialchars(is_array($v) ? "" : (string)$v, ENT_QUOTES, "UTF-8"); } // restored form values may be arrays from a tampered POST
function cax_flash($type, $msg) { $_SESSION["log_appr_" . $type] = $msg; }
function cax_take($type) { $k = "log_appr_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function cax_go($query) { header("Location: log_approvals.php" . $query); exit; }
function cax_chip($status, $row = null) {
    $s = strtoupper((string)$status);
    if ($s === "APPROVED" && $row && loa_completed($row)) return '<span class="ap-chip ap-chip-green">Completed</span>';
    $cls = ["PENDING" => "blue", "APPROVED" => "green", "RETURNED" => "orange", "DECLINED" => "red", "CANCELLED" => "gray"][$s] ?? "gray";    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(loa_statuses()[$s] ?? $s) . '</span>';
}
function cax_prio($p) {
    $p = strtoupper((string)$p);
    $cls = ["URGENT" => "red", "HIGH" => "orange"][$p] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $cls . '">' . h(loa_priorities()[$p] ?? $p) . '</span>';
}
/** $list = receiver rows (loa_receivers) or the full involved list; each chip shows Open/Done. */
function cax_involved($list) {
    $out = "";
    foreach ($list as $i) {
        $s = (string)$i["status"]; $done = $s === "DONE";
        $out .= '<span class="ap-chip ap-chip-' . ($done ? "green" : ($s === "RETURN" ? "orange" : "gray")) . '">' . h(cax_title($i["department"]) . (trim((string)($i["branch"] ?? "")) !== "" ? " - " . str_replace(" | ", ", ", $i["branch"]) : "")) . ": " . ($s === "VIEW" ? "View only" : ($done ? "Done" : ($s === "RETURN" ? "Returned" : "Open"))) . "</span> ";
    }
    return $out !== "" ? '<span class="cea-inv">' . $out . "</span>" : '<span class="ap-muted">-</span>';
}
/** PENDING rows: the priority the requester asked for + when LOG must answer by (V2.1048). */
function cax_req_prio(array $r) {
    $p = (string)($r["request_priority"] ?? "");
    if ($p === "") return '<span class="ap-muted">Set on approval</span>';
    $due = (string)$r["status"] === "PENDING" ? loa_sla_due($r) : ""; $late = $due !== "" && $due < date("Y-m-d H:i:s");
    return cax_prio($p) . ($due !== "" ? '<div class="' . ($late ? "cea-late" : "ap-muted") . '">' . ($late ? "Overdue " : "Reply by ") . h(cax_date($due, "M j, g:i A")) . "</div>" : "");
}
function cax_date($v, $fmt = "M j, Y") { return $v ? date($fmt, strtotime((string)$v)) : "-"; }
function cax_money($v, $cur = null) { return ($v === null || $v === "") ? "-" : loa_money($v, $cur ?? ($GLOBALS["cax_cur"] ?? "PHP")); }
/** Display only (stored department values never change): STOCK MANAGEMENT reads "Stock Control" on this page. */
function cax_title($s) {
    $s = trim((string)$s);
    if ($s === "STOCK MANAGEMENT") return "Ocampos Stock Management";
    if ($s === "SW STOCK MANAGEMENT") return "SW Stock Management";
    if ($s === "PRODUCTION") return "Production Ocampos";
    if ($s === "PRODUCTION SW") return "Production SW";
    if ($s === "CASH MANAGEMENT") return "Treasury"; // V2.1048 display only
    if ($s === "ADMIN OFFICE") return "Admin Section"; // display only, stored value unchanged
    if ($s === "CREATIVES / MARKETING") return "Creatives";
    if ($s === "CREATIVES AND MARKETING" || $s === "ONLINE AND MARKETING") return "Marketing / Creatives";
    if ($s === "CREATIVE MARKETING / ONLINE") return "Online Marketing";
    if ($s === "MARKETING") return "Retail Marketing"; // John 2026-12-16 display only
    $t = ucwords(strtolower($s), " /-");
    $t = preg_replace_callback('/\b(Mis|Hr|Pmmd|Pmdd|Adl|Sm)\b/', function ($m) { return strtoupper($m[1]); }, $t);
    return str_replace(" And ", " and ", $t);
}
/** Department-GROUP label (tab, chip, by-department list): the Stock tab holds Inventory Management + its sections, so it reads Inventory Management. Display only. */
function cax_gtitle($g) { return trim((string)$g) === "STOCK MANAGEMENT" ? "Inventory Management" : cax_title($g); }
/** Tab / header label for a section key (branch codes stay upper case). */
function cax_section_label($key, $dept = "") { return ($dept === "RETAIL" && $key !== "RETAIL") ? strtoupper((string)$key) : cax_title($key); }
/** Queue URL that keeps the current tab and filters; $over null = drop, "" only kept for status (= All). */
function cax_url(array $over = []) {
    $q = ["mode" => "queue"];
    foreach (["status", "group", "section", "priority", "from", "to", "q"] as $k) if (array_key_exists($k, $_GET) && ($k === "status" || (string)$_GET[$k] !== "")) $q[$k] = (string)$_GET[$k];
    foreach ($over as $k => $v) { if ($v === null) unset($q[$k]); else $q[$k] = $v; }
    return "?" . http_build_query($q, "", "&amp;");
}
/** Where a request sits: Section, or Department > Section when the department is not already known from the tab. */
function cax_where($r, $withGroup) { $g = cax_gtitle($r["_g"]); $sec = cax_section_label($r["_k"], (string)$r["requester_department"]); return (!$withGroup || $g === $sec) ? $sec : $g . " \u{203A} " . $sec; }
/** Display only: the DB keeps LOG-0001, screens show LOG-001. */
function cax_no($n) { return loa_display_no($n); }
/** Small request-type tag for list rows ('' for old rows without a type). */
function cax_typetag(array $r) { $t = loa_type_label($r); return $t !== "" ? '<span class="cea-typetag">' . h($t) . "</span>" : ""; }
/** System Admin only (real admin, also while acting as someone). Standalone form: row checkboxes join it with form="cea-bulk", so the Involved rows' own forms are never nested. */
function cax_bulk_ui($conn, $mode) {
    if (!loa_real_admin()) return;
    $total = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM log_approvals")[0]["n"] ?? 0);
    echo '<form id="cea-bulk" class="cea-bulk" method="post" data-total="' . $total . '">' . csrf_field() . '<input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="back_mode" value="' . h($mode) . '">'
        . '<div class="cea-bbar" data-bar hidden><span class="cea-bcnt" aria-live="polite"><b data-n>0</b> selected</span><span class="cea-bsp"></span>'
        . '<button type="button" class="btn cea-bghost" data-clear>Clear selection</button><button type="button" class="btn cea-bdel" data-ask>Delete selected (<span data-n>0</span>)</button></div>'
        . '<div class="cea-bpan" data-panel hidden role="alertdialog" aria-labelledby="cea-bt"><h2 id="cea-bt">Delete <span data-n>0</span> requests permanently?</h2><ul data-list></ul>'
        . '<p class="cea-bnote">Their history log and attachment files are erased too. This cannot be undone.</p>'
        . '<label class="cea-brow" data-resetrow hidden><input type="checkbox" name="reset_seq" value="1" checked> Reset numbering so the next request is LOG-001</label>'
        . '<div class="cea-brow"><label for="cea-bconf">Type <b>DELETE</b> to confirm:</label><input id="cea-bconf" type="text" name="confirm_text" autocomplete="off" maxlength="6"></div>'
        . '<div class="cea-brow"><button type="submit" class="btn cea-bdel" data-go disabled data-once>Delete <span data-n>0</span> requests</button><button type="button" class="btn btn-light" data-cancel>Cancel</button></div></div></form>';
}
function cax_cb($r) { return '<td class="cea-cbx"><input type="checkbox" form="cea-bulk" name="ids[]" value="' . intval($r["id"]) . '" data-no="' . h(cax_no($r["approval_no"])) . '" data-st="' . h(cax_chipLabel($r)) . '" aria-label="Select ' . h(cax_no($r["approval_no"])) . '"></td>'; }
function cax_chipLabel($r) { return strtoupper((string)$r["status"]) === "APPROVED" && loa_completed($r) ? "Completed" : (loa_statuses()[strtoupper((string)$r["status"])] ?? (string)$r["status"]); }
function cax_rank($p) { return ["URGENT" => 0, "HIGH" => 1, "NORMAL" => 2, "LOW" => 3][strtoupper((string)$p)] ?? 2; }
/** Section tabs under a department tab: fixed list for multi-section groups (zero shown muted) + any section that has requests. */
function cax_sub_keys($group, array $groups, array $counts) {
    $static = (isset($groups[$group]) && count($groups[$group]) > 1 && $group !== "RETAIL") ? $groups[$group] : [];
    return array_values(array_unique(array_merge($static, array_map("strval", array_keys($counts)))));
}

$ready = loa_ready($conn);
$bulk = $ready && loa_real_admin();
$counts = ["PENDING" => 0, "APPROVED" => 0, "RETURNED" => 0, "DECLINED" => 0, "CANCELLED" => 0, "TO_ACT" => 0];
$loadError = "";
if ($ready) {
    try { $counts = array_merge($counts, loa_counts($conn, $actor)); }
    catch (Throwable $e) { error_log("log_approvals counts: " . $e->getMessage()); }
}
$defaultMode = $isQueueUser ? "queue" : "my";
$mode = strtolower((string)($_GET["mode"] ?? $defaultMode));
if (!in_array($mode, ["new", "my", "involved", "queue", "view", "dashboard", "approved", "team"], true)) $mode = $defaultMode;
if ($isQueueUser && in_array($mode, ["new", "my", "involved", "dashboard", "approved"], true)) $mode = "queue"; // LOG/Admin do not file requests
if (!$isQueueUser && $mode === "queue") $mode = "my";
if ($mode === "new" && !$canRequest) $mode = "my";
$isTeamMgr = !$isQueueUser && apf_team_manager($actor);
if ($mode === "team" && !$isTeamMgr) $mode = $defaultMode;

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    foreach (["action", "approval_id", "decision", "priority", "comment", "reason", "note", "remark", "amount", "confirm_text", "back", "back_mode", "form_token", "release_id", "release_ref"] as $k) if (isset($_POST[$k]) && !is_scalar($_POST[$k])) unset($_POST[$k]); // arrays (field[]=x) would become "Array"
    $action = (string)($_POST["action"] ?? "");
    $id = intval($_POST["approval_id"] ?? 0);
    $backList = odav_back();
    try {
        $odavMsg = odav_post($conn, "loa", $actor, $action, $id);
        if ($odavMsg !== null) {
            cax_flash("success", $odavMsg);
        } elseif ($action === "create" || $action === "resubmit") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) {
                cax_flash("error", "This request was already submitted.");
                $dup = ap_form_token_ticket($tok);
                cax_go($dup > 0 ? "?mode=view&id=" . $dup : "?mode=my");
            }
            if ($action === "create") {
                loa_validate_form($_POST, $actor, $_FILES["file"] ?? null);
                $newId = loa_create($conn, $actor, $_POST, $_FILES["file"] ?? null);
                ap_form_token_done($tok, $newId);
                cax_flash("success", "Request sent to LOG.");
                cax_go("?mode=view&id=" . $newId);
            }
            $cur = loa_get($conn, $id);
            $wasPending = ($cur["status"] ?? "") === "PENDING";
            loa_validate_form($_POST, $actor, $_FILES["file"] ?? null, apf_kept_count($conn, "loa", $cur, $_POST["remove"] ?? []) > 0);
            loa_resubmit($conn, $actor, $id, $_POST, $_FILES["file"] ?? null);
            ap_form_token_done($tok, $id);
            cax_flash("success", $wasPending ? "Request updated." : "Request resubmitted to LOG.");
        } elseif ($action === "type_manage") { // John 2026-12-18: manager adds/removes a request type for the team
            $op = (string)($_POST["type_op"] ?? "");
            if (strpos($op, "add:") === 0) {
                $gk = substr($op, 4); $lbl = $_POST["type_label"] ?? [];
                loa_add_custom_type($conn, $actor, $gk, is_array($lbl) && isset($lbl[$gk]) && is_string($lbl[$gk]) ? $lbl[$gk] : "");
                cax_flash("success", "Request type added. Your team can now choose it.");
            } elseif (strpos($op, "rm:") === 0) {
                loa_remove_custom_type($conn, $actor, substr($op, 3));
                cax_flash("success", "Request type removed.");
            } else {
                throw new InvalidArgumentException("Unknown action.");
            }
            cax_go("?mode=new");
        } elseif ($action === "decide") {
            $decision = strtoupper((string)($_POST["decision"] ?? ""));
            loa_decide($conn, $actor, $id, $decision, $_POST["comment"] ?? "", $_POST["priority"] ?? "");
            cax_flash("success", ["APPROVE" => "Request approved.", "RETURN" => "Request returned to the department.", "DECLINE" => "Request declined."][$decision] ?? "Request updated.");
        } elseif ($action === "revise") {
            loa_revise($conn, $actor, $id, $_POST["reason"] ?? "");
            cax_flash("success", "Revision started. Update the request and resubmit it to LOG.");
        } elseif ($action === "cancel") {
            loa_cancel($conn, $actor, $id);
            cax_flash("success", "Request cancelled. You can reopen it from this page.");
        } elseif ($action === "reopen") {
            loa_reopen($conn, $actor, $id);
            cax_flash("success", "Request reopened. It is pending with LOG again; you can edit it while it is pending.");
        } elseif ($action === "done") {
            loa_mark_done($conn, $actor, $id, $_POST["note"] ?? "");
            cax_flash("success", "Marked as done for your department.");
            if (($_POST["back"] ?? "") === "involved") cax_go("?mode=involved");
        } elseif ($action === "acc_send") { // V2.1018 Accounting hands a release to Treasury
            loa_add_release($conn, $actor, $id, (string)($_POST["amount"] ?? ""));
            cax_flash("success", "Release sent to Treasury.");
        } elseif ($action === "acc_return") {
            loa_acc_return($conn, $actor, $id, $_POST["remark"] ?? "");
            cax_flash("success", "Returned to the requesting department.");
        } elseif ($action === "acc_resubmit") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) { cax_flash("error", "This request was already submitted."); cax_go("?mode=view&id=" . $id); }
            $again = loa_acc_resubmit($conn, $actor, $id, $_POST, $_FILES["file"] ?? null);
            ap_form_token_done($tok, $id);
            cax_flash("success", $again ? "The budget changed, so the request went back to LOG for approval." : "Request sent back to Accounting.");
        } elseif ($action === "bulk_delete") {
            $res = loa_bulk_delete($conn, (array)($_POST["ids"] ?? []), (string)($_POST["confirm_text"] ?? ""), !empty($_POST["reset_seq"]));
            cax_flash("success", $res["count"] . " request" . ($res["count"] === 1 ? "" : "s") . " deleted permanently." . ($res["reset"] ? " Numbering restarts at LOG-001." : ""));
            $bm = (string)($_POST["back_mode"] ?? "");
            cax_go("?mode=" . (in_array($bm, ["queue", "my", "involved"], true) ? $bm : "my") . ($bm === "queue" ? "&status=" : ""));
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        if (!($e instanceof InvalidArgumentException)) error_log("log_approvals " . $action . ": " . $e->getMessage());
        cax_flash("error", $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.");
        $keep = ["description", "request_type", "request_type_other", "payee", "payment_from", "date_needed", "involved_1", "involved_2", "has_budget", "budget_amount", "company", "company_other", "request_priority", "rcv_primary", "remarks"];
        if ($action === "type_manage") cax_go("?mode=new");
        if ($action === "create") { $_SESSION["log_appr_old"] = array_intersect_key($_POST, array_flip($keep)); cax_go("?mode=new"); }
        if ($action === "resubmit" || $action === "acc_resubmit") $_SESSION["log_appr_old"] = array_intersect_key($_POST, array_flip($keep));
    }
    cax_go($backList !== "" ? $backList : ($id ? "?mode=view&id=" . $id : ""));
}

$groups = ordesk_department_groups();
$filters = [
    "status" => strtoupper((string)($_GET["status"] ?? "PENDING")),
    "group" => strtoupper(trim((string)($_GET["group"] ?? ""))),
    "section" => strtoupper(trim((string)($_GET["section"] ?? ""))),
    "priority" => strtoupper((string)($_GET["priority"] ?? "")),
    "from" => (string)($_GET["from"] ?? ""),
    "to" => (string)($_GET["to"] ?? ""),
    "q" => trim((string)($_GET["q"] ?? "")),
];
if ($filters["status"] !== "" && !isset(loa_statuses()[$filters["status"]])) $filters["status"] = "PENDING";
$row = null; $logs = []; $rows = []; $pendRows = [];
if ($ready) {
    try {
        if ($mode === "view") {
            $row = loa_get($conn, intval($_GET["id"] ?? 0));
            if (!loa_can_view($row, $actor)) $row = null;
            if ($row) $logs = odav_logs("loa", $row, $actor, loa_logs($conn, $row["id"]));
        } elseif ($mode === "queue") {
            // Department / section are tabs now: fetch with the other filters, then cut by tab below (tab badges need the full counts).
            $rows = loa_list($conn, $actor, array_diff_key($filters, ["group" => 1, "section" => 1]));
            // Option A (John 2026-12-01): tab badges always = PENDING (needs LOG), whatever status is open.
            $pendRows = $filters["status"] === "PENDING" ? $rows : loa_list($conn, $actor, array_merge(array_diff_key($filters, ["group" => 1, "section" => 1]), ["status" => "PENDING"]));
        } elseif ($mode === "my") {
            $rows = loa_list($conn, $actor, ["status" => ""]);
        } elseif ($mode === "team") {
            $teamStatus = strtoupper((string)($_GET["status"] ?? ""));
            if (!isset(loa_statuses()[$teamStatus])) $teamStatus = "";
            $teamUid = max(0, intval($_GET["staff"] ?? 0));
            $teamCounts = loa_team_counts($conn, $teamUid);
            $teamTotal = $teamStatus === "" ? array_sum($teamCounts) : $teamCounts[$teamStatus];
            $teamPage = min(max(1, intval($_GET["page"] ?? 1)), max(1, (int)ceil($teamTotal / 20)));
            $rows = loa_team_list($conn, $teamStatus, $teamUid, $teamPage);
            $teamStaff = loa_team_staff($conn);
        } elseif ($mode === "involved") {
            $rows = loa_to_act($conn, $actor);
        } elseif ($mode === "approved") {
            $rows = loa_approved_mine($conn, $actor);
        } elseif ($mode === "dashboard") {
            $rows = loa_dash_rows($conn, $actor);
        }
    } catch (Throwable $e) {
        error_log("log_approvals load: " . $e->getMessage());
        $loadError = "Could not load LOG approval requests. Please reload the page.";
    }
}
$old = $_SESSION["log_appr_old"] ?? [];
foreach ($old as $k => $v) if (is_array($v) && !in_array($k, ["involved_1", "involved_2", "company"], true)) unset($old[$k]); // tampered POST arrays must not reach the form
unset($_SESSION["log_appr_old"]);
$success = cax_take("success");
$error = cax_take("error");
$backMode = $isQueueUser ? "queue" : "my";
$backLabel = $isQueueUser ? "Back to approval queue" : "Back to my requests";
$hasFilter = $filters["status"] !== "PENDING" || $filters["priority"] !== "" || $filters["from"] !== "" || $filters["to"] !== "" || $filters["q"] !== "";

/* V2.1009 Dashboard: counting + Graph Options run in assets/lgt_dashboard.js from this model (period = date submitted). */
$dashModel = $mode === "dashboard" && $ready && $loadError === "" ? loa_dash_model($rows, date("Y-m-d"), "cax_title") : null;
$dashLatest = $dashModel ? array_slice(array_values(array_filter($rows, fn($r) => $r["status"] !== "CANCELLED")), 0, 5) : [];

/* V2.979 queue tabs: Department tab > Section tab > Overview (pending only) or list. */
$tabGroup = $tabSection = ""; $overview = false; $gCount = []; $sCount = []; $subKeys = []; $groupOrder = []; $scoped = [];
if ($mode === "queue") {
    $groupOrder = array_values(array_diff(array_keys($groups), ["EXECUTIVE", "ADMIN"]));
    foreach ($rows as &$r) {
        $g = (string)($r["requester_group"] ?: "OTHER");
        $r["_g"] = $g; $r["_k"] = loa_section_key($r);
        $gCount[$g] = ($gCount[$g] ?? 0) + 1;
        $sCount[$g][$r["_k"]] = ($sCount[$g][$r["_k"]] ?? 0) + 1;
    }
    unset($r);
    $gP = []; $sP = [];
    foreach ($pendRows as $r) { $g = (string)($r["requester_group"] ?: "OTHER"); $k = loa_section_key($r); $gP[$g] = ($gP[$g] ?? 0) + 1; $sP[$g][$k] = ($sP[$g][$k] ?? 0) + 1; }
    $pTotal = count($pendRows);
    if (isset($gCount["OTHER"])) $groupOrder[] = "OTHER";
    $tabGroup = in_array($filters["group"], $groupOrder, true) ? $filters["group"] : "";
    if ($tabGroup !== "") {
        $subKeys = cax_sub_keys($tabGroup, $groups, $sCount[$tabGroup] ?? []);
        $tabSection = in_array($filters["section"], $subKeys, true) ? $filters["section"] : "";
    }
    $scoped = array_values(array_filter($rows, fn($r) => ($tabGroup === "" || $r["_g"] === $tabGroup) && ($tabSection === "" || $r["_k"] === $tabSection)));
    $overview = $tabSection === "" && $filters["status"] === "PENDING";
    $gIdx = array_flip($groupOrder);
    usort($scoped, $overview
        ? fn($a, $b) => [$a["date_needed"] ?: "9999-12-31", $a["created_at"]] <=> [$b["date_needed"] ?: "9999-12-31", $b["created_at"]]
        : fn($a, $b) => [$gIdx[$a["_g"]] ?? 99, $a["_k"], $b["created_at"]] <=> [$gIdx[$b["_g"]] ?? 99, $b["_k"], $a["created_at"]]);
}

/** Request form fields shared by New Request and Resubmit. $v = defaults. */
function cax_fields(array $v, array $groups, $fileField, $isResub, $lockRcv = false) { // $lockRcv: sections are fixed (Accounting fix), no pickers
    $type = strtoupper((string)($v["request_type"] ?? ""));
    $pick = fn($k, $dflt) => array_values(array_unique(array_filter(array_map(fn($x) => strtoupper(trim((string)$x)), (array)($v[$k] ?? $dflt)))));
    $inv1 = $pick("involved_1", array_merge(...array_map(fn($i) => trim((string)($i["branch"] ?? "")) !== "" ? array_map(fn($b) => $i["department"] . "|" . trim($b), explode(" | ", (string)$i["branch"])) : [$i["department"]], loa_requesters($v)) ?: [[]]));
    $tg = loa_type_group_of($type);
    $typeDept = (string)(loa_actor()["department"] ?? ""); // request types differ per department (John 2026-12-17)
    $canTypes = !$isResub && loa_can_manage_types(loa_actor()); // John 2026-12-18: managers add/remove their team's request types
    $custom = loa_custom_types_for($typeDept);
    $rp = strtoupper((string)($v["request_priority"] ?? ""));
    // John 2026-12-18: Company is multiple. DB value = names joined with ' | '; a restored POST = company[] (+ company_other).
    $coRaw = $v["company"] ?? ""; $coSel = []; $coOther = false; $co = trim((string)($v["company_other"] ?? ""));
    foreach (is_array($coRaw) ? $coRaw : explode(" | ", (string)$coRaw) as $x) {
        $x = trim((string)$x);
        if ($x === "") continue;
        if (in_array($x, loa_companies(), true)) $coSel[] = $x;
        else { $coOther = true; if ($x !== "OTHERS") $co = $x; }
    }
    $rbr = loa_retail_branches(); $rbCo = ""; // Retail picks: SW or Ocampos, then the branch
    foreach ($inv1 as $x) foreach ($rbr as $k => $list) if (strpos($x, "RETAIL|") === 0 && in_array(substr($x, 7), $list, true)) $rbCo = $rbCo ?: $k;
    $inv2 = $pick("involved_2", array_column(loa_receivers($v), "department"));
    $bv = (string)($v["budget_amount"] ?? "");
    $bc = strtoupper((string)(($v["budget_currency"] ?? "") ?: "PHP"));
    ob_start(); ?>
    <div class="cea-block">
        <div class="cea-lbl" id="cea-type-lbl">Request type <span class="cea-req">(required)</span></div>
        <div class="cea-tpills" role="group" aria-labelledby="cea-type-lbl">
        <?php foreach (loa_request_type_groups($typeDept) as $gc => [$gl, $codes]): ?>
            <label class="cea-tpill"><input type="radio" name="type_group" value="<?php echo h($gc); ?>" required <?php echo $tg === $gc ? "checked" : ""; ?>><span><?php echo h($gl); ?></span></label>
        <?php endforeach; ?>
        </div>
        <?php foreach (loa_request_type_groups($typeDept) as $gc => [$gl, $codes]): ?>
        <div class="cea-tpills cea-tsub" data-type-sub="<?php echo h($gc); ?>" role="group" aria-label="<?php echo h($gl); ?> types"<?php echo $tg === $gc ? "" : " hidden"; ?>>
            <?php foreach ($codes as $code): $isCustom = $canTypes && isset($custom[$code]); ?>
            <label class="cea-tpill"><input type="radio" name="request_type" value="<?php echo h($code); ?>" <?php echo $tg === $gc ? "required" : "disabled"; ?> <?php echo $type === $code ? "checked" : ""; ?>><span><?php echo h(loa_request_types()[$code]); ?></span></label>
            <?php if ($isCustom): ?><button type="submit" form="cea-addtype" class="cea-tx" name="type_op" value="rm:<?php echo h($code); ?>" aria-label="Remove <?php echo h(loa_request_types()[$code]); ?>" title="Remove this request type" onclick="return confirm('Remove this request type? Old requests keep it.');"><svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M2.5 2.5l7 7M9.5 2.5l-7 7"/></svg></button><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($canTypes): ?>
            <span class="cea-addpill"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
                <input type="text" form="cea-addtype" name="type_label[<?php echo h($gc); ?>]" maxlength="40" placeholder="Add your own type" aria-label="New request type name for <?php echo h($gl); ?>">
                <button type="submit" form="cea-addtype" name="type_op" value="add:<?php echo h($gc); ?>">Add</button></span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="cea-block cea-two cea-four">
        <div><label for="cea-payee">Payee</label>
            <input id="cea-payee" type="text" name="payee" data-vendor maxlength="180" aria-describedby="cea-payee-hint" value="<?php echo h($v["payee"] ?? ""); ?>">
            <div class="hint" id="cea-payee-hint">Pick from the list or type a new name.</div><?php vendor_picker(); ?></div>
        <div><label for="cea-payfrom">Payment from <span class="cea-req">(optional)</span></label>
            <input id="cea-payfrom" type="text" name="payment_from" maxlength="120" aria-describedby="cea-payfrom-hint" value="<?php echo h($v["payment_from"] ?? ""); ?>">
            <div class="hint" id="cea-payfrom-hint">Who will pay, if not Accounting.</div></div>
        <div><label for="cea-date">Date needed <span class="cea-req">(required)</span></label>
            <input id="cea-date" type="date" name="date_needed" required min="<?php echo h(date("Y-m-d")); ?>" value="<?php echo h($v["date_needed"] ?? ""); ?>" aria-describedby="cea-date-hint"><div class="hint" id="cea-date-hint">Priority is asked only when it is needed within <?php echo loa_prio_days(); ?> days.</div></div>
        <div><input type="hidden" name="has_budget" id="cea-hasbud" value="<?php echo $bv !== "" ? "1" : ""; ?>"><label for="cea-budget">Budget <span class="cea-req">(optional)</span></label>
            <div class="cea-budrow"><select id="cea-cur" name="budget_currency" aria-label="Currency"><?php foreach (loa_currencies() as $cc => $cs): ?><option value="<?php echo h($cc); ?>"<?php echo $bc === $cc ? " selected" : ""; ?>><?php echo h($cc . (ctype_alpha($cs) ? "" : " " . $cs)); ?></option><?php endforeach; ?></select>
            <input id="cea-budget" type="text" name="budget_amount" inputmode="decimal" maxlength="15" placeholder="0.00" aria-describedby="cea-budget-hint" value="<?php echo h($bv !== "" && is_numeric($bv) ? number_format((float)$bv, 2, ".", "") : $bv); ?>"></div>
            <div class="hint" id="cea-budget-hint">Choose the currency, then the amount, for example 25000.</div></div>
    </div>
    <div class="cea-block">
        <div class="cea-lbl" id="cea-co-lbl">Company <span class="cea-req">(required, pick one or more)</span></div>
        <div class="cea-tpills cea-copills" role="group" aria-labelledby="cea-co-lbl">
            <?php foreach (loa_companies() as $cn): ?><label class="cea-tpill"><input type="checkbox" name="company[]" value="<?php echo h($cn); ?>"<?php echo in_array($cn, $coSel, true) ? " checked" : ""; ?>><span><?php echo h($cn); ?></span></label><?php endforeach; ?>
            <label class="cea-tpill"><input type="checkbox" name="company[]" value="OTHERS" id="cea-co-others"<?php echo $coOther ? " checked" : ""; ?>><span>Others</span></label>
        </div>
        <div class="cea-co-other"<?php echo $coOther ? "" : " hidden"; ?>><label for="cea-company-other">Company name <span class="cea-req">(required)</span></label>
            <input id="cea-company-other" type="text" name="company_other" maxlength="120" value="<?php echo h($co); ?>"<?php echo $coOther ? " required" : " disabled"; ?>></div>
        <div class="hint">Pick every company this request is for, for example when one service is paid by several companies.</div>
    </div>
    <?php $pn = (string)($v["date_needed"] ?? "") !== "" && $v["date_needed"] <= date("Y-m-d", strtotime("+" . loa_prio_days() . " days")); ?>
    <div class="cea-block" id="cea-rprio-wrap" data-days="<?php echo loa_prio_days(); ?>"<?php echo $pn ? "" : " hidden"; ?>><fieldset class="cea-prio">
        <legend>Priority <span class="cea-req">(required)</span></legend>
        <div class="cea-pills">
            <?php foreach (loa_priority_choices() as $code => $label): ?>
            <label class="cea-pill cea-pill-<?php echo h(strtolower($code)); ?>"><input type="radio" name="request_priority" value="<?php echo h($code); ?>" <?php echo $pn ? "required" : "disabled"; ?> <?php echo $rp === $code ? "checked" : ""; ?> aria-describedby="cea-rprio-hint"><span><?php echo h($label . " - " . loa_sla_hours()[$code] . " hrs"); ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="hint" id="cea-rprio-hint">How many hours LOG has to answer. LOG then sets its own priority.</div>
    </fieldset></div>
    <?php if (!$lockRcv): ?>
    <div class="cea-block cea-routes">
        <?php $sides = [["involved_1", "requesting", "Request section for","Choose who is requesting. Add more if others request too.", $inv1, loa_requesting_groups(loa_actor())], ["involved_2", "receiving", "To (receiving sections)", "Add every section that must act on this request. The first one you add is Primary (acts on it); the others are Secondary (view only).", $inv2, loa_picker_groups(loa_actor())]]; ?>
        <?php foreach ($sides as [$fld, $word, $title, $hint, $chosen, $pg]): ?>
        <div class="cea-route" data-rcv="<?php echo $word; ?>" data-word="<?php echo $word; ?>"<?php echo $word === "receiving" ? " data-optional" : ""; ?>>
            <div class="cea-routehead"><h3><?php echo h($title); ?><?php if ($word === "requesting"): ?> <span class="cea-req">(required)</span><?php endif; ?></h3><span data-rcv-count aria-live="polite"><?php echo count($chosen); ?> / 5</span></div>
            <div class="cea-chiprow"><ul class="cea-rcv-list" data-rcv-list aria-label="Chosen <?php echo $word; ?> sections"></ul>
                <?php if ($word === "receiving"): ?><input type="hidden" name="rcv_primary" value="<?php echo h($inv2[0] ?? ""); ?>"><?php endif; ?>
                <button type="button" class="cea-addbtn" data-rcv-open aria-expanded="false" aria-controls="cea-panel-<?php echo $word; ?>">+ Add</button></div>
            <div class="hint" data-rcv-msg aria-live="polite"><?php echo h($hint); ?></div>
        </div>
        <?php endforeach; ?>
        <?php foreach ($sides as [$fld, $word, $title, $hint, $chosen, $pg]): ?>
        <div class="cea-panel" id="cea-panel-<?php echo $word; ?>" data-rcv-panel="<?php echo $word; ?>" hidden>
            <input type="search" class="cea-rsearch" data-rcv-q placeholder="Search sections" aria-label="Search <?php echo $word; ?> sections" autocomplete="off">
            <div class="cea-pgrid">
            <?php foreach ($pg as $gName => $gList): ?>
                <div class="cea-rgroup" data-rcv-group><div class="cea-rgh"><?php echo h(cax_title($gName)); ?></div>
                    <div class="cea-rpills">
                    <?php foreach ($gList as $d): $lbl = $word === "requesting" ? (loa_manager_heads()[$d] ?? cax_title($d)) : cax_title($d); ?><?php if ($word === "requesting" && $d === "RETAIL"): ?><label class="cea-pill cea-dpill" data-name="retail"><input type="checkbox" data-retail-toggle<?php echo $rbCo !== "" ? " checked" : ""; ?>><span>Retail</span></label><?php continue; endif; ?><label class="cea-pill cea-dpill" data-name="<?php echo h(strtolower($lbl)); ?>"><input type="checkbox" name="<?php echo $fld; ?>[]" value="<?php echo h($d); ?>" <?php echo in_array($d, $chosen, true) ? "checked" : ""; ?>><span><?php echo h($lbl); ?></span></label><?php endforeach; ?>
                    </div>
                    <?php if ($word === "requesting" && $gName === "RETAIL"): ?>
                    <div class="cea-retail" data-retail<?php echo $rbCo !== "" ? "" : " hidden"; ?>>
                        <div class="cea-rgh">Retail company</div>
                        <div class="cea-rpills" role="group" aria-label="Retail company">
                            <?php foreach (["SW" => "SW", "OCAMPOS" => "Ocampos"] as $rk => $rl): ?><label class="cea-tpill"><input type="radio" name="retail_company_pick" value="<?php echo $rk; ?>" data-retail-co<?php echo $rbCo === $rk ? " checked" : ""; ?>><span><?php echo $rl; ?></span></label><?php endforeach; ?>
                        </div>
                        <?php foreach ($rbr as $rk => $rlist): ?>
                        <div class="cea-rpills cea-retail-list" data-retail-list="<?php echo $rk; ?>" hidden>
                            <?php foreach ($rlist as $bn): $bv2 = "RETAIL|" . $bn; ?><label class="cea-pill cea-dpill" data-name="<?php echo h(strtolower("retail " . $rk . " " . $bn)); ?>"><input type="checkbox" name="<?php echo $fld; ?>[]" value="<?php echo h($bv2); ?>" <?php echo in_array($bv2, $chosen, true) ? "checked" : ""; ?>><span><?php echo h($bn); ?></span></label><?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <div class="hint cea-rempty" hidden>No match. Try another name.</div>
            <button type="button" class="btn btn-light" data-rcv-done>Done</button>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="cea-block"><label for="cea-desc">Description <span class="cea-req">(Purpose, Bank Details, etc.)</span> <span class="apf-star" aria-hidden="true">*</span></label>
        <textarea id="cea-desc" name="description" maxlength="5000" required aria-describedby="cea-desc-hint" placeholder="Purpose:&#10;Bank Details:"><?php echo h($v["description"] ?? ""); ?></textarea>
        <div class="hint cea-hintrow" id="cea-desc-hint"><span>Required. What needs approval and why. Up to 5000 characters.</span><span id="cea-desc-count" aria-live="polite">0 / 5000</span></div></div>
    <?php echo $fileField; ?>
    <?php if ($isResub): ?>
    <div class="cea-block"><label for="cea-remarks">Remarks <span class="cea-req">(optional)</span></label>
        <textarea id="cea-remarks" name="remarks" rows="3" maxlength="500" aria-describedby="cea-remarks-hint"><?php echo h($v["remarks"] ?? ""); ?></textarea>
        <div class="hint" id="cea-remarks-hint">A short note for LOG about this file or what changed. LOG sees it right under the attachment.</div></div>
    <?php endif; ?>
    <?php return ob_get_clean();
}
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
    <title>LOG Approvals | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=2.1104">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=2.1018">
    <?php if ($mode === "dashboard"): ?>
    <link rel="stylesheet" href="assets/charges_overview.css?v=2.689">
    <link rel="stylesheet" href="assets/charges_graph_options.css?v=2.689">
    <link rel="stylesheet" href="assets/audit_directory.css?v=2.736">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/ceo_approvals.css?v=2.1075">
    <link rel="stylesheet" href="assets/approval_files.css?v=2.1104">
    <link rel="stylesheet" href="assets/acc_view.css?v=2.1099">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page cea-page">
    <div class="card ap-head">
        <div>
            <h1>LOG Approvals</h1>
            <p><?php echo $isQueueUser ? "Review department requests and approve, return or decline them." : "Ask LOG to approve a request and track what your department needs to do."; ?></p>
        </div>
        <nav class="ap-tabs" aria-label="LOG Approvals">
            <?php if ($isQueueUser): ?>
            <a class="btn <?php echo $mode === "queue" ? "ap-on" : "btn-light"; ?>" href="?mode=queue" <?php echo $mode === "queue" ? 'aria-current="page"' : ""; ?>>Approval Queue<?php echo $counts["PENDING"] > 0 ? ' <span class="cea-count">' . intval($counts["PENDING"]) . "</span>" : ""; ?></a>
            <?php else: ?>
            <?php if ($canRequest): ?><a class="btn <?php echo $mode === "new" ? "ap-on" : "btn-primary"; ?>" href="?mode=new" <?php echo $mode === "new" ? 'aria-current="page"' : ""; ?>>New Request</a><?php endif; ?>
            <a class="btn <?php echo $mode === "my" ? "ap-on" : "btn-light"; ?>" href="?mode=my" <?php echo $mode === "my" ? 'aria-current="page"' : ""; ?>>My Requests</a>
            <?php if ($isTeamMgr): $teamPending = 0; try { $teamPending = loa_team_counts($conn, 0)["PENDING"]; } catch (Throwable $e) { error_log("log_approvals team badge: " . $e->getMessage()); } ?><a class="btn <?php echo $mode === "team" ? "ap-on" : "btn-light"; ?>" href="?mode=team" <?php echo $mode === "team" ? 'aria-current="page"' : ""; ?>>Team Requests<?php echo $teamPending > 0 ? " (" . $teamPending . ")" : ""; ?></a><?php endif; ?>
            <a class="btn <?php echo $mode === "involved" ? "ap-on" : "btn-light"; ?>" href="?mode=involved" <?php echo $mode === "involved" ? 'aria-current="page"' : ""; ?>>Received<?php echo $counts["TO_ACT"] > 0 ? ' <span class="cea-count">' . intval($counts["TO_ACT"]) . "</span>" : ""; ?></a>
            <a class="btn <?php echo $mode === "approved" ? "ap-on" : "btn-light"; ?>" href="?mode=approved" <?php echo $mode === "approved" ? 'aria-current="page"' : ""; ?>>Approved Requests</a>
            <a class="btn <?php echo $mode === "dashboard" ? "ap-on" : "btn-light"; ?>" href="?mode=dashboard" <?php echo $mode === "dashboard" ? 'aria-current="page"' : ""; ?>>Dashboard</a>
            <?php endif; ?>
        </nav>
    </div>

    <?php if (!empty($actor["is_admin_mode"])): ?><div class="ap-alert cea-readonly" role="note">You are using Admin Access. You have this role's full actions; the history records them as done by the System Admin.</div>
    <?php elseif ($actor["is_admin"]): ?><div class="ap-alert cea-readonly" role="note">System Admin view. You can approve, return or decline requests for testing.</div><?php endif; ?>
    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>LOG Approvals is not set up yet.</strong>Ask System Admin to import the LOG Approvals migration, then reload this page.</div>

<?php elseif ($mode === "new"): ?>
    <div class="card">
        <a class="ap-back" href="?mode=my">&larr; Back to my requests</a>
        <h2>New request to LOG</h2>
        <dl class="ap-facts cea-who">
            <div><dt>Requested by</dt><dd><?php echo h($actor["name"] !== "" ? $actor["name"] : $actor["email"]); ?></dd></div>
            <div><dt>Your department</dt><dd><?php echo h($actor["department"] !== "" ? cax_title($actor["department"]) : "-"); ?></dd></div>
        </dl>
        <form method="post" enctype="multipart/form-data" class="ap-form cea-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
            <input type="hidden" name="action" value="create">
            <?php $newVals = $old; // From starts empty: the requester picks it ?>
            <?php echo cax_fields($newVals, $groups, apf_field_html($conn, "loa", null), false); ?>
            <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Send to LOG</button>
                <a class="btn btn-light" href="?mode=my">Cancel</a></div>
        </form>
        <?php if (loa_can_manage_types($actor)): ?><form id="cea-addtype" method="post" hidden><?php echo csrf_field(); ?><input type="hidden" name="action" value="type_manage"></form><?php endif; ?>
    </div>

<?php elseif ($mode === "view"): ?>
    <?php if (!$row): ?>
        <div class="card ap-empty"><strong>Request not found.</strong>It may not exist, or your department cannot open it.<br><a class="ap-back" href="?mode=<?php echo h($backMode); ?>"><?php echo h($backLabel); ?></a></div>
    <?php else:
        $st = (string)$row["status"];
        $rid = intval($row["id"]);
        $mine = loa_is_requester_section($row, $actor);
        if (!$mine && $isTeamMgr && loa_team_view($row, $actor)) { $backMode = "team"; $backLabel = "Back to team requests"; }
        $canAct = loa_can_act($row, $actor);
        $lastComment = trim((string)$row["ceo_comment"]);
        $cLabel = ($logs && end($logs)["action"] === "REVISE") ? "Revision reason" : "LOG comment"; // a revision reason is the requester's, not LOG's
        $pay = ap_log_link($conn, $rid); // Accounting payment request behind this LOG row, or null
        $payFiles = $pay ? ap_files($conn, (int)$pay["id"]) : [];
        // V2.1018 treasury mode: Accounting hands the budget to Treasury in releases
        $tm = $st === "APPROVED" && loa_treasury_mode($conn, $row);
        $rels = $tm ? loa_releases($conn, $rid) : [];
        $accRow = null;
        if ($tm) foreach (loa_receivers($row) as $i) if ((string)$i["department"] === "ACCOUNTING") $accRow = $i;
        $accSt = $accRow ? (string)$accRow["status"] : "";
        $accReturned = $tm && $accSt === "RETURN";
        $accCan = $tm && $accSt === "OPEN" && loa_acc_can($row, $actor);
        $isTreasDept = in_array((string)$actor["department"], ["ACCOUNTING", "CASH MANAGEMENT"], true);
        $budget = (float)($row["budget_amount"] ?? 0);
        $GLOBALS["cax_cur"] = ($row["budget_currency"] ?? "") ?: "PHP"; // every amount on this request is in its budget currency
        $relSum = 0.0; $relPaid = 0.0; $relPaidN = 0;
        foreach ($rels as $rl) { $relSum += (float)$rl["amount"]; if ((string)$rl["status"] === "RELEASED") { $relPaid += (float)$rl["amount"]; $relPaidN++; } }
        $relLeft = max(0.0, round($budget - $relSum, 2));
        // V2.1092: Accounting marks paid itself. The Treasury view stays only while an already-sent release is unpaid (or sending is switched on).
        $sendOff = odav_send_off($conn, "loa");
        $legacy = $tm && (!$sendOff || ($rels && ($relPaidN < count($rels) || $relLeft <= 0)));
        $finish = $tm && !$legacy && $accCan;
        $accMine = odav_ready($conn, "loa") && ($row ? loa_acc_can($row, $actor) : false);
        $accAny = odav_acc_row("loa", $row);
        $cutOn = odav_ready($conn, "loa") && $accAny && (string)$accAny["status"] === "OPEN" && !empty($accAny["cutoff_date"]) && odav_sees("loa", $row, $actor);
        $remarks = odav_remarks_allowed($conn, "loa", $row, $actor);
        $showRel = $tm && (($accCan && !$sendOff) || $rels || ($legacy && $canAct && $isTreasDept));
    ?>
    <div class="card ap-ctx">
        <?php $toList = $canAct || ($accMine && !$isQueueUser); ?>
        <a class="<?php echo $accMine && !$isQueueUser ? "odav-b odav-b-line" : "ap-back"; ?>" href="?mode=<?php echo h($toList ? "involved" : $backMode); ?>"><?php echo $accMine && !$isQueueUser ? "" : "&larr; "; echo h($toList ? "Back to Received" : $backLabel); ?></a>
        <div class="ap-ctx-row">
            <h2><?php echo h(cax_no($row["approval_no"])); ?></h2><?php echo cax_chip($st, $row); ?><?php echo $st !== "PENDING" ? cax_prio($row["priority"]) : ""; ?><?php echo $cutOn ? '<span class="ap-chip ap-chip-orange">Cut-off</span>' : ""; ?>
            <span class="ap-muted">Submitted <?php echo h(cax_date($row["created_at"], "M j, Y g:i A")); ?></span>
        </div>
        <?php if ($st === "APPROVED"): ?><p class="ap-actions"><a class="btn btn-primary" href="log_approval_form.php?id=<?php echo intval($row["id"]); ?>">Download approval form</a>
            <?php if ($accMine && !$cutOn && $accAny && (string)$accAny["status"] === "OPEN" && $relPaidN === count($rels)): ?><button type="button" class="odav-b odav-b-warn" data-cut="<?php echo $rid; ?>" data-no="<?php echo h(cax_no($row["approval_no"])); ?>" data-date="<?php echo odav_next_day(); ?>">Tag as Cut-off</button><?php endif; ?></p><?php endif; ?>
        <?php if ($st === "PENDING" && $pay): ?><p class="ap-next">Next step: LOG approves or declines this payment request.</p>
        <?php elseif ($st === "PENDING"): ?><p class="ap-next">Next step: LOG approves, returns or declines this request.</p>
        <?php elseif ($st === "RETURNED"): ?><p class="ap-next">Next step: the requesting department updates the request and resubmits it.</p>
        <?php elseif ($accReturned): ?><p class="ap-next">Next step: the requesting department fixes the request and sends it back to Accounting. If the budget changes, LOG approves it again first.</p>
        <?php elseif ($tm && !$legacy && !loa_completed($row)): ?><p class="ap-next">Next step: Accounting reviews this request, then marks it done or returns it.</p>
        <?php elseif ($legacy && !$rels): ?><p class="ap-next">Next step: Accounting returns the request or sends it to Treasury.</p>
        <?php elseif ($legacy && $relPaidN < count($rels)): ?><p class="ap-next">Next step: Treasury pays each release and enters the NetSuite control number.</p>
        <?php elseif ($legacy && $relLeft > 0): ?><p class="ap-next">Next step: Accounting sends the remaining <?php echo h(cax_money($relLeft)); ?> to Treasury.</p>
        <?php elseif ($st === "APPROVED" && loa_completed($row)): ?><p class="ap-next">Complete. Every receiving department is done.</p>
        <?php elseif ($st === "APPROVED"): ?><p class="ap-next">Next step: the receiving department marks it as done.</p>
        <?php else: ?><p class="ap-next">This request is closed.</p><?php endif; ?>
        <?php odav_banner($conn, "loa", $row, $actor); ?>
        <?php if ($legacy): $accLbl = $accReturned ? "Returned" : ($accSt === "DONE" ? "Done" : ($rels ? "Sent" : "Open")); $cmLbl = $rels ? $relPaidN . " of " . count($rels) . " paid" : "Waiting"; $done = loa_completed($row); ?>
        <ol class="cea-strip" aria-label="Progress">
            <li class="cea-st-done"><b>Approved</b><span>by LOG</span></li>
            <li class="<?php echo $accSt === "DONE" || ($rels && !$accReturned) ? "cea-st-done" : ($accReturned ? "cea-st-warn" : "cea-st-now"); ?>"><b>Accounting</b><span><?php echo h($accLbl); ?></span></li>
            <li class="<?php echo $done ? "cea-st-done" : ($rels && !$accReturned ? "cea-st-now" : ""); ?>"><b>Treasury</b><span><?php echo h($cmLbl); ?><?php echo $rels ? " &middot; " . h(cax_money($relPaid)) . " / " . h(cax_money($budget)) : ""; ?></span></li>
            <li class="<?php echo $done ? "cea-st-done" : ""; ?>"><b>Complete</b><span><?php echo $done ? "All paid" : "Pending"; ?></span></li>
        </ol>
        <?php elseif ($tm): $done = loa_completed($row); $paidNow = $accSt === "DONE"; ?>
        <ol class="cea-strip odav-strip" aria-label="Progress">
            <li class="cea-st-done"><b>Approved</b><span>by LOG</span></li>
            <li class="<?php echo $paidNow ? "cea-st-done" : ($accReturned || $cutOn ? "cea-st-warn" : "cea-st-now"); ?>"><b>Accounting</b><span><?php echo $paidNow ? (trim((string)($accRow["paid_ref"] ?? "")) !== "" ? "Paid" : "Done") : ($accReturned ? "Returned" : "Open" . ($cutOn ? ", processing " . h(cax_date($accAny["cutoff_date"], "M j")) : "")); ?></span></li>
            <li class="<?php echo $done ? "cea-st-done" : ""; ?>"><b>Complete</b><span><?php echo $done ? (trim((string)($accRow["paid_ref"] ?? "")) !== "" ? "Paid" : "Done") : "Pending"; ?></span></li>
        </ol>
        <?php endif; ?>
    </div>

    <div class="ap-detail<?php echo $remarks ? " odav-detail" : ""; ?>">
        <div>
            <?php if ($pay): ?>
            <div class="card">
                <h2>Payment request from Accounting</h2>
                <dl class="ap-facts">
                    <div><dt>Ticket</dt><dd><a href="accounting_payments.php?mode=view&amp;id=<?php echo intval($pay["id"]); ?>"><?php echo h($pay["ticket_no"]); ?></a></dd></div>
                    <div><dt>Payee</dt><dd><?php echo h($pay["payee"]); ?></dd></div>
                    <div><dt>Amount</dt><dd><strong><?php echo h(cax_money($pay["amount"])); ?></strong></dd></div>
                    <div><dt>Due date</dt><dd><?php echo h(cax_date($pay["due_date"])); ?></dd></div>
                    <div><dt>Requesting department</dt><dd><?php echo h(cax_title($pay["department"])); ?></dd></div>
                </dl>
                <h3>Purpose</h3>
                <p class="ap-text"><?php echo h($pay["purpose"]); ?></p>
                <h3>Files</h3>
                <?php if (!$payFiles): ?><p class="ap-muted">No files attached.</p><?php endif; ?>
                <ul class="ap-files">
                <?php foreach ($payFiles as $pf): ?>
                    <li><span><?php echo h($pf["original_name"]); ?></span>
                        <a class="btn btn-light" href="accounting_payment_file.php?id=<?php echo intval($pf["id"]); ?>" target="_blank" rel="noopener">Open file</a></li>
                <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <div class="card">
                <h2>Request</h2>
                <dl class="ap-facts">
                    <div><dt>Requested by</dt><dd><?php echo h($row["requester_name"] ?: $row["requester_email"]); ?></dd></div>
                    <div><dt>Department</dt><dd><?php echo h(cax_title($row["requester_department"])); ?><?php $sk = loa_section_key($row); echo $sk !== (string)$row["requester_department"] ? " &rsaquo; " . h(cax_section_label($sk, (string)$row["requester_department"])) : ""; ?></dd></div>
                    <?php $tl = loa_type_label($row); if ($tl !== ""): ?><div><dt>Request type</dt><dd><?php echo h($tl); ?></dd></div><?php endif; ?>
                    <?php if (trim((string)($row["company"] ?? "")) !== ""): ?><div><dt>Company</dt><dd><?php echo h(str_replace(" | ", ", ", $row["company"])); ?></dd></div><?php endif; ?>
                    <?php if ((string)($row["request_priority"] ?? "") !== ""): ?><div><dt>Requested priority</dt><dd><?php echo cax_req_prio($row); ?></dd></div><?php endif; ?>
                    <?php $rq = loa_requesters($row); if (count($rq) > 1 || trim((string)($rq[0]["branch"] ?? "")) !== ""): ?><div><dt>Request section</dt><dd><?php echo cax_involved($rq); ?></dd></div><?php endif; ?>
                    <?php if (trim((string)($row["payee"] ?? "")) !== ""): ?><div><dt>Payee</dt><dd><?php echo h($row["payee"]); ?></dd></div><?php endif; ?>
                    <?php if (trim((string)($row["payment_from"] ?? "")) !== ""): ?><div><dt>Payment from</dt><dd><?php echo h($row["payment_from"]); ?></dd></div><?php endif; ?>
                    <div><dt>Date needed</dt><dd><?php echo h(cax_date($row["date_needed"])); ?></dd></div>
                    <?php if (isset($row["budget_amount"]) && $row["budget_amount"] !== null): ?><div><dt>Budget</dt><dd><?php echo h(cax_money($row["budget_amount"], $row["budget_currency"] ?? null)); ?></dd></div><?php endif; ?>
                    <div><dt>Received by</dt><dd><?php echo cax_involved(loa_receivers($row)); ?></dd></div>
                    <?php if (trim((string)$row["priority_reason"]) !== ""): ?><div class="cea-span"><dt>Reason for priority</dt><dd><?php echo h($row["priority_reason"]); ?></dd></div><?php endif; ?>
                </dl>
                <h3>Description</h3>
                <p class="ap-text"><?php echo h($row["description"]); ?></p>
                <?php echo apf_cards_html($conn, "loa", $row); ?>
                <?php $rmk = loa_requester_remark($logs); if ($rmk !== ""): ?><div class="cea-rmk" role="note"><span class="cea-rmk-h">Requester remarks</span><p><?php echo nl2br(h($rmk)); ?></p></div><?php endif; ?>
                <?php if ($lastComment !== ""): ?><h3><?php echo $cLabel; ?></h3><p class="ap-text"><?php echo h($lastComment); ?></p><?php endif; ?>
                <?php foreach (loa_receivers($row) as $i): if ((string)$i["status"] === "DONE"): ?>
                <p class="ap-muted"><?php echo h(cax_title($i["department"])); ?> marked <?php echo trim((string)($i["paid_ref"] ?? "")) !== "" ? "paid" : "done"; ?> <?php echo h(cax_date($i["done_at"], "M j, Y g:i A")); ?><?php echo trim((string)($i["paid_ref"] ?? "")) !== "" ? ", NetSuite control no. " . h($i["paid_ref"]) : ""; ?><?php echo trim((string)$i["done_note"]) !== "" ? ": " . h($i["done_note"]) : "."; ?></p>
                <?php elseif ((string)$i["status"] === "RETURN"): ?>
                <p class="ap-muted"><?php echo h(cax_title($i["department"])); ?> returned this request: <?php echo h($i["done_note"]); ?></p>
                <?php endif; endforeach; ?>
            </div>

            <?php if ($st === "PENDING" && $canDecide): ?>
            <div class="card">
                <h2>Your decision</h2>
                <form method="post" class="ap-form" data-confirm-decline>
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="decide"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <fieldset class="cea-prio">
                        <legend>Priority <span class="cea-req">(choose one to approve)</span></legend>
                        <div class="cea-pills">
                            <?php foreach (loa_priority_choices() as $code => $label): ?>
                            <label class="cea-pill cea-pill-<?php echo h(strtolower($code)); ?>"><input type="radio" name="priority" value="<?php echo h($code); ?>" <?php echo strtoupper((string)($row["request_priority"] ?? "")) === $code ? "checked" : ""; ?> aria-describedby="cea-prio-hint"><span><?php echo h($label); ?></span></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="hint" id="cea-prio-hint">LOG sets its own priority when approving. It starts on the one the requester asked for. Not needed to return or decline.</div>
                    </fieldset>
                    <label for="cea-comment"><?php echo $pay ? "Comment (required to decline)" : "Comment (required to return or decline)"; ?></label>
                    <textarea id="cea-comment" name="comment" maxlength="5000"></textarea>
                    <div class="ap-actions cea-decide">
                        <button type="submit" class="btn btn-primary" name="decision" value="APPROVE" data-once>Approve</button>
                        <?php if (!$pay): ?><button type="submit" class="btn cea-btn-warn" name="decision" value="RETURN" data-once>Return for changes</button><?php endif; ?>
                        <button type="submit" class="btn btn-danger" name="decision" value="DECLINE" data-once>Decline</button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($showRel): ?>
            <div class="card ap-rel cea-rel">
                <h2><?php echo $accCan && !$sendOff ? "Send to Treasury" : "Treasury releases"; ?></h2>
                <?php if ($accCan && !$sendOff && $relLeft > 0 && count($rels) < 5): ?>
                <form method="post" class="ap-pay">
                    <?php echo csrf_field(); ?><input type="hidden" name="approval_id" value="<?php echo $rid; ?>"><input type="hidden" name="action" value="acc_send">
                    <div class="cea-relsum"><span>Budget <b><?php echo h(cax_money($budget)); ?></b></span><span>Sent <b><?php echo h(cax_money($relSum)); ?></b></span><span>Left <b><?php echo h(cax_money($relLeft)); ?></b></span></div>
                    <div><label for="cea-relamt">Amount to send now (PHP) &mdash; lower it to pay in parts</label><input id="cea-relamt" type="text" name="amount" inputmode="decimal" required aria-describedby="cea-relhint" data-left="<?php echo h(number_format($relLeft, 2, ".", "")); ?>" value="<?php echo h(number_format($relLeft, 2, ".", "")); ?>"></div>
                    <button type="submit" class="btn btn-primary" id="cea-relbtn" data-once><?php echo $rels ? "Add release (full remaining)" : "Send full amount"; ?></button>
                    <div class="hint" id="cea-relhint">Up to 5 releases (the 5th must be the full remaining amount); the total cannot exceed the budget.</div>
                    <script>(function(){var i=document.getElementById("cea-relamt"),b=document.getElementById("cea-relbtn"),L=parseFloat(i.dataset.left),f=b.textContent;i.addEventListener("input",function(){var v=parseFloat(i.value.replace(/,/g,""));b.textContent=(v>0&&v<L-0.004)?"Send partial payment":f;});})();</script>
                </form>
                <?php endif; ?>
                <?php if ($accCan && !$sendOff && !$rels): ?>
                <form method="post" class="ap-form cea-accret" onsubmit="return confirm('Return this request to the requesting department?');">
                    <?php echo csrf_field(); ?><input type="hidden" name="approval_id" value="<?php echo $rid; ?>"><input type="hidden" name="action" value="acc_return">
                    <label for="cea-accremark">Cannot send it yet? Tell the requester what to fix (required)</label>
                    <input id="cea-accremark" type="text" name="remark" minlength="3" maxlength="500" required>
                    <div class="ap-actions cea-decide"><button type="submit" class="btn cea-btn-warn" data-once>Return to requester</button></div>
                </form>
                <?php endif; ?>
                <?php if ($rels): ?>
                <table class="ap-table ap-reltable">
                    <caption class="ap-sr">Releases for <?php echo h(cax_no($row["approval_no"])); ?></caption>
                    <thead><tr><th scope="col">#</th><th scope="col" class="ap-num">Amount</th><th scope="col">Status</th><th scope="col">Sent</th><th scope="col">Paid</th><th scope="col">Control no.</th></tr></thead>
                    <tbody>
                    <?php foreach ($rels as $rl): $paid = (string)$rl["status"] === "RELEASED"; ?>
                        <tr>
                            <td data-label="Release">#<?php echo intval($rl["release_no"]); ?></td>
                            <td data-label="Amount" class="ap-num"><?php echo h(cax_money($rl["amount"])); ?></td>
                            <td data-label="Status"><span class="ap-chip ap-chip-<?php echo $paid ? "green" : "blue"; ?>"><?php echo $paid ? "Paid" : "Sent"; ?></span></td>
                            <td data-label="Sent"><?php echo h(cax_date($rl["sent_at"], "M j")); ?></td>
                            <td data-label="Paid"><?php echo $paid ? h(cax_date($rl["released_at"], "M j")) : "-"; ?></td>
                            <td data-label="Control no." class="ap-relref"><?php echo $paid ? h($rl["release_ref"]) : '<span class="ap-muted">Waiting for Treasury</span>'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="6" class="ap-muted">Released <?php echo h(cax_money($relSum)); ?> of <?php echo h(cax_money($budget)); ?></td></tr></tfoot>
                </table>
                <?php endif; ?>
                <?php if ($canAct && (string)$actor["department"] === "CASH MANAGEMENT"): ?><p class="ap-muted">Treasury only records payments for this request. <a href="accounting_payments.php?mode=treasury">Open the Treasury tab</a> to mark releases paid.</p><?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($finish) odav_finish($row, cax_title($row["requester_department"]), !$rels, $accAny); ?>

            <?php if ($canAct && !($tm && $isTreasDept)): ?>
            <div class="card">
                <h2>Your department's part</h2>
                <form method="post" class="ap-form"<?php if ($odavAcc = odav_ready($conn, "loa") && (string)$actor["department"] === "ACCOUNTING") echo odav_ask("Mark " . cax_no($row["approval_no"]) . " as done?", "Are you sure? This marks your department's part done.", "Yes, mark as done"); ?>>
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="done"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <label for="cea-note"><?php echo $odavAcc ? "Remark (optional). Everyone on this request can read it." : "Note (optional)"; ?></label>
                    <input id="cea-note" type="text" name="note" maxlength="500" placeholder="What was done" value="<?php echo $odavAcc ? h($accAny["done_note"] ?? "") : ""; ?>">
                    <div class="ap-actions cea-decide"><?php if ($odavAcc && $accMine) echo odav_note_button(); ?><button type="submit" class="btn btn-primary" data-once><?php echo $odavAcc ? "Done" : "Mark done"; ?></button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($mine && !$pay && $st === "CANCELLED"): ?>
            <div class="card">
                <h2>Cancelled by mistake?</h2>
                <p class="ap-muted">Reopen it to send it back to LOG as pending. You can then edit it.</p>
                <form method="post" class="ap-form">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="reopen"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Reopen request</button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($mine && (($st === "PENDING" && !$pay) || $st === "RETURNED")): ?>
            <?php $isPend = $st === "PENDING"; ?>
            <div class="card">
                <h2><?php echo $isPend ? "Edit request" : "Update and resubmit"; ?></h2>
                <?php if (!$isPend && $lastComment !== ""): ?><div class="ap-alert cea-warn"><strong><?php echo $cLabel; ?>:</strong> <?php echo h($lastComment); ?></div><?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="ap-form cea-form" autocomplete="off">
                    <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
                    <input type="hidden" name="action" value="resubmit"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <?php echo cax_fields($old ?: $row, $groups, apf_field_html($conn, "loa", $row), true); ?>
                    <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once><?php echo $isPend ? "Save changes" : "Resubmit to LOG"; ?></button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($accReturned && $mine): ?>
            <div class="card">
                <h2>Update and send back to Accounting</h2>
                <div class="ap-alert cea-warn"><strong>Accounting remark:</strong> <?php echo h($accRow["done_note"]); ?></div>
                <form method="post" enctype="multipart/form-data" class="ap-form cea-form" autocomplete="off">
                    <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
                    <input type="hidden" name="action" value="acc_resubmit"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <?php echo cax_fields($old ?: $row, $groups, apf_field_html($conn, "loa", $row), true, true); ?>
                    <div class="hint">If you change the budget, this goes back to LOG for approval before Accounting gets it again.</div>
                    <div class="ap-actions"><button type="submit" class="btn btn-primary" data-once>Send back to Accounting</button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($mine && !$pay && loa_can_revise($row)): ?>
            <div class="card">
                <h2>Need to change something?</h2>
                <p class="ap-muted">You can request a revision until a receiving section starts. LOG approves it again after you resubmit.</p>
                <form method="post" class="ap-form" onsubmit="return confirm('Request a revision? The approval is withdrawn until LOG approves it again.');">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="revise"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                    <label for="cea-reason">What needs to change? (required)</label>
                    <input id="cea-reason" type="text" name="reason" maxlength="500" minlength="3" required>
                    <div class="ap-actions cea-decide"><button type="submit" class="btn cea-btn-warn" data-once>Request Revision</button></div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($mine && !$pay && in_array($st, ["PENDING", "RETURNED"], true)): ?>
            <form method="post" class="cea-cancel" onsubmit="return confirm('Cancel this request? You can reopen it later.');">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                <button type="submit" class="btn btn-danger">Cancel request</button>
            </form>
            <?php endif; ?>
        </div>
        <div class="odav-side">
        <?php if ($remarks) odav_remarks_box($conn, "loa", $row, $actor); ?>
        <div class="card">
            <h2>History</h2>
            <?php odav_history($logs); ?>
        </div>
        </div>
    </div>
    <?php if ($accMine || $remarks || (string)$actor["department"] === "ACCOUNTING") odav_dialogs("LOG"); ?>
    <?php endif; ?>

<?php elseif ($mode === "queue"):
    $nFilters = ($filters["priority"] !== "" ? 1 : 0) + ($filters["from"] !== "" ? 1 : 0) + ($filters["to"] !== "" ? 1 : 0);
    $chips = [];
    if ($filters["priority"] !== "" && isset(loa_priorities()[$filters["priority"]])) $chips[] = ["Priority: " . loa_priorities()[$filters["priority"]], cax_url(["priority" => null])];
    if ($filters["from"] !== "") $chips[] = ["From: " . $filters["from"], cax_url(["from" => null])];
    if ($filters["to"] !== "") $chips[] = ["To: " . $filters["to"], cax_url(["to" => null])];
    if ($filters["q"] !== "") $chips[] = ["Search: " . mb_strimwidth($filters["q"], 0, 24, "..."), cax_url(["q" => null])];
    $resetUrl = cax_url(["status" => null, "priority" => null, "from" => null, "to" => null, "q" => null]);
?>
    <div class="ap-stats cea-stats">
        <?php foreach (["PENDING" => "Pending", "APPROVED" => "Approved", "RETURNED" => "Returned", "DECLINED" => "Declined"] as $code => $label): ?>
        <a class="ap-stat <?php echo $filters["status"] === $code ? "on" : ""; ?>" href="<?php echo cax_url(["status" => $code]); ?>"><span class="ap-stat-label"><?php echo h($label); ?></span><span class="ap-stat-value"><?php echo intval($counts[$code]); ?></span></a>
        <?php endforeach; ?>
    </div>

    <form method="get" class="card cea-fcard" aria-label="Search and filter requests">
        <input type="hidden" name="mode" value="queue">
        <?php if ($tabGroup !== ""): ?><input type="hidden" name="group" value="<?php echo h($tabGroup); ?>"><?php endif; ?>
        <?php if ($tabSection !== ""): ?><input type="hidden" name="section" value="<?php echo h($tabSection); ?>"><?php endif; ?>
        <div class="cea-fbar">
            <div class="cea-search">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <label class="cea-sr" for="f-q">Search requests</label>
                <input id="f-q" type="search" name="q" placeholder="Search number, name or description" value="<?php echo h($filters["q"]); ?>">
            </div>
            <button type="button" class="btn btn-light cea-fbtn" id="cea-ftoggle" aria-expanded="<?php echo $nFilters > 0 ? "true" : "false"; ?>" aria-controls="cea-fpanel">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4-2v-4z"/></svg>Filters <span class="cea-fcnt <?php echo $nFilters > 0 ? "on" : ""; ?>"><?php echo $nFilters; ?></span>
            </button>
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
        <div id="cea-fpanel" class="cea-fpanel" <?php echo $nFilters > 0 ? "" : "hidden"; ?>>
            <div><label for="f-status">Status</label><select id="f-status" name="status"><option value="">All</option><?php foreach (loa_statuses() as $c => $l): ?><option value="<?php echo h($c); ?>" <?php echo $filters["status"] === $c ? "selected" : ""; ?>><?php echo h($l); ?></option><?php endforeach; ?></select></div>
            <div><label for="f-prio">Priority</label><select id="f-prio" name="priority"><option value="">All</option><?php foreach (loa_priorities() as $c => $l): ?><option value="<?php echo h($c); ?>" <?php echo $filters["priority"] === $c ? "selected" : ""; ?>><?php echo h($l); ?></option><?php endforeach; ?></select></div>
            <div><label for="f-from">Submitted from</label><input id="f-from" type="date" name="from" value="<?php echo h($filters["from"]); ?>"></div>
            <div><label for="f-to">Submitted to</label><input id="f-to" type="date" name="to" value="<?php echo h($filters["to"]); ?>"></div>
            <div class="ap-actions"><button type="submit" class="btn btn-primary">Apply filters</button><a class="btn btn-light" href="<?php echo $resetUrl; ?>">Reset</a></div>
        </div>
        <?php if ($chips): ?>
        <div class="cea-chips" aria-label="Active filters"><span class="ap-muted">Showing:</span>
            <?php foreach ($chips as $c): ?><a class="cea-chip" href="<?php echo $c[1]; ?>" aria-label="Remove filter <?php echo h($c[0]); ?>"><?php echo h($c[0]); ?> <span aria-hidden="true">&times;</span></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </form>

    <?php if ($loadError === ""): ?>
    <div class="card cea-qcard">
        <nav class="cea-tabs" aria-label="Departments">
            <a class="cea-tab <?php echo $tabGroup === "" ? "on" : ""; ?>" href="<?php echo cax_url(["group" => null, "section" => null]); ?>" <?php echo $tabGroup === "" ? 'aria-current="page"' : ""; ?>><?php echo $filters["status"] === "PENDING" ? "Overview" : "All"; ?> <span class="cea-bd <?php echo $pTotal > 0 ? "w" : "z"; ?>"><?php echo $pTotal; ?></span></a>
            <?php foreach ($groupOrder as $g): $n = $gP[$g] ?? 0; ?>
            <a class="cea-tab <?php echo $tabGroup === $g ? "on" : ""; ?> <?php echo $n === 0 ? "zero" : ""; ?>" href="<?php echo cax_url(["group" => $g, "section" => null]); ?>" <?php echo $tabGroup === $g ? 'aria-current="page"' : ""; ?>><?php echo h(cax_gtitle($g)); ?> <span class="cea-bd <?php echo $n === 0 ? "z" : "w"; ?>"><?php echo $n; ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php
        // John: always show every department tab, and the section tabs (All | Ocampos SM ...) once a department is open.
        $shownSubs = $subKeys;
        if ($tabGroup !== ""): ?>
        <nav class="cea-sub" aria-label="Sections of <?php echo h(cax_gtitle($tabGroup)); ?>">
            <a class="cea-st <?php echo $tabSection === "" ? "on" : ""; ?>" href="<?php echo cax_url(["section" => null]); ?>" <?php echo $tabSection === "" ? 'aria-current="page"' : ""; ?>><?php echo $filters["status"] === "PENDING" ? "Overview" : "All"; ?> <?php $np = intval($gP[$tabGroup] ?? 0); ?><span class="cea-bd <?php echo $np ? "w" : "z"; ?>"><?php echo $np; ?></span></a>
            <?php foreach ($shownSubs as $k): $n = $sP[$tabGroup][$k] ?? 0; ?>
            <a class="cea-st <?php echo $tabSection === $k ? "on" : ""; ?> <?php echo $n === 0 ? "zero" : ""; ?>" href="<?php echo cax_url(["section" => $k]); ?>" <?php echo $tabSection === $k ? 'aria-current="page"' : ""; ?>><?php echo h(cax_section_label($k, $k)); ?> <span class="cea-bd <?php echo $n === 0 ? "z" : "w"; ?>"><?php echo $n; ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php if ($filters["status"] !== "PENDING"): ?>
        <p class="cea-cap">Showing <?php echo count($scoped); ?> <?php echo $filters["status"] !== "" ? h(strtolower(loa_statuses()[$filters["status"]] ?? "")) . " " : ""; ?>request<?php echo count($scoped) === 1 ? "" : "s"; ?> <span>- <?php echo $pTotal; ?> waiting for your decision</span></p>
        <?php endif; ?>

        <?php if (!$scoped): ?>
            <div class="cea-empty"><strong><?php echo $hasFilter ? "No requests match these filters." : ($overview ? "Nothing is waiting for your decision here." : "No requests in this view."); ?></strong><?php echo $hasFilter ? "Try another status or remove a filter." : "New requests will appear here as soon as they are sent."; ?></div>

        <?php elseif ($overview):
            $nAll = count($scoped);
            $oldest = (int)floor((time() - strtotime((string)min(array_column($scoped, "created_at")))) / 86400);
            $dates = array_filter(array_column($scoped, "date_needed"));
            $soon = $dates ? min($dates) : null;
            $budgetSums = loa_sums($scoped);
            $by = [];
            foreach ($scoped as $r) {
                $key = $tabGroup === "" ? $r["_g"] : $r["_k"];
                $by[$key]["n"] = ($by[$key]["n"] ?? 0) + 1;
                foreach (loa_sums([$r]) as $bk => $bt) $by[$key]["b"][$bk] = ($by[$key]["b"][$bk] ?? 0) + $bt;
                $by[$key]["dept"] = (string)$r["requester_department"];
            }
            uasort($by, fn($a, $b) => $b["n"] <=> $a["n"]);
            $maxN = max(array_column($by, "n"));
        ?>
        <div class="cea-ov">
            <div class="cea-kpis">
                <div class="cea-kpi cea-kpi-amb"><small>Waiting for you</small><strong><?php echo $nAll; ?></strong></div>
                <div class="cea-kpi cea-kpi-red"><small>Past date needed</small><strong><?php echo count(array_filter($scoped, fn($r) => $r["date_needed"] && $r["date_needed"] < date("Y-m-d"))); ?></strong></div>
                <div class="cea-kpi"><small>Oldest waiting</small><strong><?php echo $oldest <= 0 ? "Today" : $oldest . ($oldest === 1 ? " day" : " days"); ?></strong></div>
                <div class="cea-kpi"><small>Needed soonest</small><strong><?php echo h($soon ? cax_date($soon, "M j") : "-"); ?></strong></div>
                <div class="cea-kpi"><small>Budget waiting</small><strong<?php echo count($budgetSums) > 1 ? ' class="cea-multi"' : ''; ?>><?php echo $budgetSums ? implode("<br>", array_map(fn($c, $t) => h(loa_money($t, $c)), array_keys($budgetSums), $budgetSums)) : "-"; ?></strong><?php if (array_diff(array_keys($budgetSums), ["PHP"])): ?><button type="button" class="cea-conv-btn" data-conv="<?php echo h(json_encode($budgetSums)); ?>">Convert to PHP</button><?php endif; ?></div>
            </div>
            <div class="cea-ovgrid">
                <div>
                    <h2 class="cea-h">Needs your decision</h2>
                    <div class="cea-needs">
                        <?php foreach (array_slice($scoped, 0, 12) as $r):
                            $bar = ($r["date_needed"] && $r["date_needed"] < date("Y-m-d")) ? "#b42318" : "#9fb3d6"; ?>
                        <div class="cea-need" style="--bar: <?php echo $bar; ?>">
                            <div class="cea-need-main">
                                <div class="cea-need-top"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h(cax_no($r["approval_no"])); ?></a><span class="cea-sectag"><?php echo h(cax_where($r, $tabGroup === "")); ?></span></div>
                                <div class="cea-need-desc"><?php echo cax_typetag($r); ?><?php echo h(mb_strimwidth((string)$r["description"], 0, 140, "...")); ?></div>
                                <?php if (trim((string)($r["payee"] ?? "")) !== ""): ?><div class="cea-need-meta"><span>Payee: <?php echo h($r["payee"]); ?></span></div><?php endif; ?>
                                <div class="cea-need-meta"><span><?php echo h($r["requester_name"] ?: $r["requester_email"]); ?></span><span>Submitted <?php echo h(cax_date($r["created_at"])); ?></span><span>Needed <?php echo h(cax_date($r["date_needed"])); ?></span></div>
                            </div>
                            <div class="cea-need-side"><small>Budget</small><b><?php echo h(cax_money($r["budget_amount"] ?? null, $r["budget_currency"] ?? "PHP")); ?></b><a class="btn btn-primary" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>">Review</a></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($nAll > 12): ?><p class="ap-muted cea-more">Showing the 12 most urgent of <?php echo $nAll; ?>. Open a department or section tab to see the rest.</p><?php endif; ?>
                </div>
                <div>
                    <h2 class="cea-h"><?php echo $tabGroup === "" ? "By department" : "By section"; ?></h2>
                    <div class="cea-by">
                        <?php foreach ($by as $key => $info): ?>
                        <a class="cea-bs" href="<?php echo $tabGroup === "" ? cax_url(["group" => $key, "section" => null]) : cax_url(["section" => $key]); ?>">
                            <span class="cea-bs-l"><b><?php echo h($tabGroup === "" ? cax_gtitle($key) : cax_section_label($key, $info["dept"])); ?></b><span><?php echo $info["n"]; ?> waiting</span></span>
                            <span class="cea-trk"><i style="width: <?php echo max(6, (int)round($info["n"] / $maxN * 100)); ?>%"></i></span>
                            <small><?php echo !empty($info["b"]) ? h(loa_sums_label($info["b"])) : "No budget"; ?></small>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php else: ?>
        <?php cax_bulk_ui($conn, "queue"); ?>
        <div class="cea-tablewrap">
        <table class="ap-table cea-table<?php echo $bulk ? " cea-hasbox" : ""; ?>">
            <thead><tr><?php if ($bulk): ?><th scope="col" class="cea-cbx"><input type="checkbox" data-all aria-label="Select all requests in this list"></th><?php endif; ?><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Requested by</th><th scope="col">Description</th><th scope="col">Budget</th><th scope="col">Submitted</th><th scope="col">Needed</th></tr></thead>
            <?php $lastKey = null; $open = false; foreach ($scoped as $r):
                $gKey = $r["_g"] . "|" . $r["_k"];
                if ($gKey !== $lastKey): if ($open) echo "</tbody>"; $lastKey = $gKey; $open = true;
                    $gl = cax_gtitle($r["_g"]); $sl = cax_section_label($r["_k"], (string)$r["requester_department"]); ?>
            <tbody>
                <?php if ($tabSection === ""): ?>
                <tr class="cea-grouprow"><th colspan="<?php echo $bulk ? 9 : 8; ?>" scope="rowgroup"><span class="cea-gl"><?php echo h($gl); ?></span><?php if ($gl !== $sl): ?> <span class="cea-arrow">&rsaquo;</span> <span class="cea-sectag"><?php echo h($sl); ?></span><?php endif; ?><span class="cea-gc"><?php echo intval($sCount[$r["_g"]][$r["_k"]] ?? 0); ?> request<?php echo ($sCount[$r["_g"]][$r["_k"]] ?? 0) === 1 ? "" : "s"; ?></span></th></tr>
                <?php endif; ?>
            <?php endif; ?>
                <tr>
                    <?php if ($bulk) echo cax_cb($r); ?>
                    <td data-label="Request"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h(cax_no($r["approval_no"])); ?></a></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"], $r); ?></td>
                    <td data-label="Priority"><?php echo (string)$r["status"] === "PENDING" ? cax_req_prio($r) : cax_prio($r["priority"]); ?></td>
                    <td data-label="Requested by"><?php echo h($r["requester_name"] ?: $r["requester_email"]); ?></td>
                    <td data-label="Description" class="cea-desc"><?php echo cax_typetag($r); ?><?php echo h(mb_strimwidth((string)$r["description"], 0, 120, "...")); ?></td>
                    <td data-label="Budget"><?php echo h(cax_money($r["budget_amount"] ?? null, $r["budget_currency"] ?? "PHP")); ?></td>
                    <td data-label="Submitted"><?php echo h(cax_date($r["created_at"])); ?></td>
                    <td data-label="Needed"><?php echo h(cax_date($r["date_needed"])); ?></td>
                </tr>
            <?php endforeach; if ($open) echo "</tbody>"; ?>
        </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php elseif ($mode === "team" && $loadError === ""): /* V2.1104 Inventory Manager: view only */
    $teamUrl = fn(array $over) => "?" . http_build_query(array_filter(array_merge(["mode" => "team", "status" => $teamStatus, "staff" => $teamUid ?: null, "page" => null], $over), fn($v) => $v !== null && $v !== "")); ?>
    <div class="card cea-qcard apf-team">
        <p class="ap-muted apf-team-note">Inventory Manager: requests sent by your staff. View only; LOG still decides.</p>
        <div class="apf-team-bar">
            <nav class="cea-sub" aria-label="Status">
                <?php foreach (["" => "All"] + loa_statuses() as $code => $label): $n = $code === "" ? array_sum($teamCounts) : $teamCounts[$code]; ?>
                <a class="cea-st <?php echo $teamStatus === $code ? "on" : ""; ?>" href="<?php echo h($teamUrl(["status" => $code])); ?>" <?php echo $teamStatus === $code ? 'aria-current="page"' : ""; ?>><?php echo h($label); ?> <span class="cea-bd"><?php echo intval($n); ?></span></a>
                <?php endforeach; ?>
            </nav>
            <form method="get" class="apf-team-staff">
                <input type="hidden" name="mode" value="team"><input type="hidden" name="status" value="<?php echo h($teamStatus); ?>">
                <label class="cea-sr" for="apf-staff">Staff</label>
                <select id="apf-staff" name="staff" data-search onchange="this.form.submit()"><option value="0">All staff (type to search)</option><?php foreach ($teamStaff as $s): ?><option value="<?php echo intval($s["requester_id"]); ?>" <?php echo $teamUid === (int)$s["requester_id"] ? "selected" : ""; ?>><?php echo h($s["name"]); ?></option><?php endforeach; ?></select>
                <noscript><button type="submit" class="btn btn-light">Show</button></noscript>
            </form>
        </div>
        <?php if (!$rows): ?>
        <div class="ap-empty"><strong>No requests here.</strong>Requests from Production SW, Production, Stock Management and SW Stock Management appear in this list.</div>
        <?php else: ?>
        <table class="ap-table cea-table apf-team-table">
            <thead><tr><th scope="col">Request</th><th scope="col">Staff</th><th scope="col">Section</th><th scope="col">Description</th><th scope="col">Budget</th><th scope="col">Sent</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td data-label="Request"><a class="ap-tno" href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><?php echo h(cax_no($r["approval_no"])); ?></a></td>
                    <td data-label="Staff"><?php echo h($r["requester_name"] ?: $r["requester_email"]); ?></td>
                    <td data-label="Section"><?php echo h(cax_section_label(loa_section_key($r), (string)$r["requester_department"])); ?></td>
                    <td data-label="Description" class="cea-desc"><?php echo h(mb_strimwidth((string)$r["description"], 0, 90, "...")); ?></td>
                    <td data-label="Budget"<?php echo ($r["budget_amount"] ?? null) === null ? ' class="apf-nobudget"' : ""; ?>><?php echo h(cax_money($r["budget_amount"] ?? null, $r["budget_currency"] ?? "PHP")); ?></td>
                    <td data-label="Sent"><?php echo h(cax_date($r["created_at"], "M j")); ?></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"], $r); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <div class="apf-team-foot">
            <span class="ap-muted">20 rows per page</span>
            <?php if ($teamPage > 1): ?><a class="btn btn-light" href="<?php echo h($teamUrl(["page" => $teamPage - 1])); ?>">Previous</a><?php endif; ?>
            <?php if ($teamPage * 20 < $teamTotal): ?><a class="btn btn-light" href="<?php echo h($teamUrl(["page" => $teamPage + 1])); ?>">Next</a><?php else: ?><button type="button" class="btn btn-light" disabled>Next</button><?php endif; ?>
        </div>
    </div>

<?php elseif ($mode === "dashboard" && $dashModel !== null): ?>
    <div class="ap-stats cea-stats cea-dkpi" data-ld-kpis aria-label="Requests in the selected periods"></div>
    <section class="card cea-dcard" data-lgt-dash data-model="<?php echo h(json_encode($dashModel, JSON_UNESCAPED_UNICODE)); ?>" data-user="<?php echo intval($actor["user_id"]); ?>">
        <div class="cea-dhead">
            <div><h2 data-ld-title>Requests Summary</h2><p class="ap-muted" data-ld-caption aria-live="polite"></p></div>
            <div class="cov-head-actions">
                <details class="cov-options adir-tenure-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Requests Summary">Graph Options</summary><div class="cov-options-body"><div data-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-ld-reset>Reset graph</button><button class="btn btn-primary" type="button" data-ld-done>Done</button></div></div></details>
                <button class="btn btn-light" type="button" data-ld-csv>CSV</button>
            </div>
        </div>
        <div class="adir-period-toolbar" data-ld-periods></div>
        <ul class="cea-lg" data-ld-legend></ul>
        <div class="cea-chart" data-ld-chart role="group" aria-label="Requests per period by status"></div>
        <div data-ld-values></div>
        <noscript><p class="ap-muted">Turn on JavaScript to see the dashboard.</p></noscript>
    </section>
    <div class="cea-dgrid">
        <div class="card"><h2 class="cea-h">By request type</h2><div data-ld-type></div></div>
        <div class="card"><h2 class="cea-h">By receiving section</h2><div data-ld-section></div></div>
    </div>
    <div class="card cea-latest"><h2 class="cea-h">Latest requests</h2>
        <?php if (!$dashLatest): ?><p class="ap-muted">No requests yet.</p><?php endif; ?>
        <ul class="cea-lrows"><?php foreach ($dashLatest as $r): ?><li><a href="?mode=view&amp;id=<?php echo intval($r["id"]); ?>"><strong><?php echo h(cax_no($r["approval_no"])); ?></strong></a><span><?php $tl = loa_type_label($r); echo h($tl !== "" ? $tl : "-"); ?></span><span><?php echo cax_chip($r["status"], $r); ?></span><span class="ap-muted"><?php echo h(cax_date($r["created_at"])); ?></span></li><?php endforeach; ?></ul>
        <a class="cea-all" href="?mode=my">View all in My Requests</a>
    </div>

<?php elseif ($mode === "approved"): /* V2.1029 requester's approved tickets; period picker, selection strip and styling are wired by assets/lgt_approved.js */
    $apNames = [];
    $apIds = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r["decided_by"], $rows))));
    if ($apIds) foreach (ap_rows($conn, "SELECT id, full_name FROM users WHERE id IN (" . implode(",", array_fill(0, count($apIds), "?")) . ")", str_repeat("i", count($apIds)), ...$apIds) as $u) $apNames[(int)$u["id"]] = $u["full_name"];
?>
    <section class="card cea-ap" data-ap-list data-today="<?php echo date("Y-m-d"); ?>" data-max="<?php echo LOA_BATCH_MAX; ?>">
        <h2>Approved Requests</h2>
        <p class="ap-muted">Select up to <?php echo LOA_BATCH_MAX; ?> approved requests to download them on one form, or open a single form.</p>
        <div class="adir-period-toolbar" data-ld-periods></div>
        <div class="cea-ap-strip" data-ap-strip></div>
        <p class="ap-muted" data-ap-empty <?php echo $rows ? "hidden" : ""; ?>>No approved requests in this period.</p>
        <ul class="cea-ap-list">
        <?php foreach ($rows as $r): $rid = intval($r["id"]); $apBy = $apNames[(int)$r["decided_by"]] ?? "-"; ?>
            <li class="cea-ap-card" data-date="<?php echo h(substr((string)$r["decided_at"], 0, 10)); ?>" data-amount="<?php echo h((float)($r["budget_amount"] ?? 0)); ?>">
                <label class="cea-ap-pick"><input type="checkbox" value="<?php echo $rid; ?>" data-ap-pick aria-label="Select <?php echo h(cax_no($r["approval_no"])); ?>"></label>
                <div class="cea-ap-body">
                    <strong class="cea-ap-no"><?php echo h(cax_no($r["approval_no"])); ?></strong>
                    <span class="cea-ap-payee"><?php echo h(trim((string)($r["payee"] ?? "")) !== "" ? $r["payee"] : "-"); ?></span>
                    <p class="cea-ap-desc"><?php echo h($r["description"]); ?></p>
                    <span class="cea-ap-by">APPROVED<?php echo $apBy !== "-" ? " by " . h($apBy) : ""; ?> &middot; <?php echo h(cax_date($r["decided_at"])); ?></span>
                </div>
                <div class="cea-ap-side">
                    <strong class="cea-ap-amt"><?php echo h(cax_money($r["budget_amount"] ?? null, $r["budget_currency"] ?? "PHP")); ?></strong>
                    <a class="btn btn-light" href="log_approval_form.php?id=<?php echo $rid; ?>">Download form</a>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
        <noscript><p class="ap-muted">Turn on JavaScript to select several requests.</p></noscript>
    </section>

<?php elseif ($mode === "involved" && $actor["department"] === "ACCOUNTING" && $loadError === "" && odav_ready($conn, "loa")): ?>
    <?php odav_render_list($conn, "loa", $actor, $rows, $bulk, "LOG"); ?>

<?php else: /* my + involved */ $isInv = $mode === "involved"; ?>
    <?php if (!$isInv): ?>
    <div class="ap-stats cea-stats" aria-label="Your department's requests by status">
        <?php foreach (["PENDING" => "Pending", "APPROVED" => "Approved", "RETURNED" => "Returned", "DECLINED" => "Declined"] as $code => $label): ?>
        <div class="ap-stat"><span class="ap-stat-label"><?php echo h($label); ?></span><span class="ap-stat-value"><?php echo intval($counts[$code]); ?></span></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if (!$rows && $loadError === ""): ?>
        <div class="card ap-empty">
            <?php if ($isInv): ?><strong>Nothing has been received by your department yet.</strong>Approved requests your department must act on will appear here, open first and done after.
            <?php else: ?><strong>No requests from your department yet.</strong><?php echo $canRequest ? '<a class="btn btn-primary cea-empty-cta" href="?mode=new">New Request</a>' : ""; ?><?php endif; ?>
        </div>
    <?php elseif ($rows): ?>
    <?php cax_bulk_ui($conn, $isInv ? "involved" : "my"); ?>
    <div class="card ap-tablecard">
        <table class="ap-table<?php echo $bulk ? " cea-hasbox" : ""; ?>">
            <caption class="cea-sr"><?php echo $isInv ? "Approved requests that involve your department" : "Requests from your department"; ?></caption>
            <thead><tr><?php if ($bulk): ?><th scope="col" class="cea-cbx"><input type="checkbox" data-all aria-label="Select all requests in this list"></th><?php endif; ?><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col"><?php echo $isInv ? "From" : "Requested by"; ?></th><th scope="col">Description</th><th scope="col"><?php echo $isInv ? "Received by" : "Receiving"; ?></th><th scope="col"><?php echo $isInv ? "Action" : "Submitted"; ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $rid = intval($r["id"]); $doneMine = false; foreach ($r["involved"] ?? [] as $iv) if ($iv["department"] === $actor["department"] && $iv["status"] === "DONE") $doneMine = true; ?>
                <tr>
                    <?php if ($bulk) echo cax_cb($r); ?>
                    <td data-label="Request"><a class="ap-tno" href="?mode=view&amp;id=<?php echo $rid; ?>"><?php echo h(cax_no($r["approval_no"])); ?></a></td>
                    <td data-label="Status"><?php echo cax_chip($r["status"], $r); ?></td>
                    <td data-label="Priority"><?php echo (string)$r["status"] === "PENDING" ? cax_req_prio($r) : cax_prio($r["priority"]); ?></td>
                    <td data-label="<?php echo $isInv ? "From" : "Requested by"; ?>"><?php echo h($isInv ? $r["requester_department"] : ($r["requester_name"] ?: $r["requester_email"])); ?></td>
                    <td data-label="Description" class="cea-desc"><?php echo cax_typetag($r); ?><?php echo h(mb_strimwidth((string)$r["description"], 0, 120, "...")); ?></td>
                    <td data-label="<?php echo $isInv ? "Received by" : "Receiving"; ?>"><?php echo cax_involved(loa_receivers($r)); ?></td>
                    <?php if ($isInv): ?>
                    <td data-label="Action">
                        <?php if (loa_can_act($r, $actor) && loa_treasury_mode($conn, $r)): ?>
                        <a class="btn btn-light" href="?mode=view&amp;id=<?php echo $rid; ?>">Open request</a>
                        <?php elseif (loa_can_act($r, $actor)): ?>
                        <form method="post" class="cea-done">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="done"><input type="hidden" name="back" value="involved"><input type="hidden" name="approval_id" value="<?php echo $rid; ?>">
                            <label class="cea-sr" for="note-<?php echo $rid; ?>">Note for <?php echo h(cax_no($r["approval_no"])); ?></label>
                            <input id="note-<?php echo $rid; ?>" type="text" name="note" maxlength="500" placeholder="Note (optional)">
                            <button type="submit" class="btn btn-primary" data-once>Mark done</button>
                        </form>
                        <?php else: ?><span class="ap-muted"><?php echo $doneMine ? "Done" : "Read only"; ?></span><?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td data-label="Submitted"><?php echo h(cax_date($r["created_at"])); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<script>
(function () { // live description counter
    var t = document.getElementById("cea-desc"), c = document.getElementById("cea-desc-count");
    if (!t || !c) return;
    function u() { c.textContent = t.value.length + " / 5000"; }
    t.addEventListener("input", u); u();
})();
(function () { // optional "Convert to PHP": the viewer types a rate per foreign currency; nothing is saved
    var btn = document.querySelector(".cea-conv-btn");
    if (!btn) return;
    var sums = JSON.parse(btn.getAttribute("data-conv")), box = null;
    btn.addEventListener("click", function () {
        if (box) { box.hidden = !box.hidden; return; }
        box = document.createElement("div"); box.className = "cea-conv";
        var out = document.createElement("b"), rates = {};
        function calc() {
            var t = sums.PHP || 0, ok = true;
            Object.keys(sums).forEach(function (c) { if (c === "PHP") return; var r = parseFloat(rates[c].value); if (r > 0) t += sums[c] * r; else ok = false; });
            out.textContent = ok ? "\u2248 \u20B1" + t.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : "Enter every rate";
        }
        Object.keys(sums).forEach(function (c) {
            if (c === "PHP") return;
            var l = document.createElement("label"); l.textContent = "1 " + c + " = \u20B1 ";
            var i = document.createElement("input"); i.type = "number"; i.min = "0"; i.step = "any"; i.inputMode = "decimal"; i.setAttribute("aria-label", "PHP per 1 " + c);
            i.addEventListener("input", calc); rates[c] = i; l.appendChild(i); box.appendChild(l);
        });
        var n = document.createElement("small"); n.textContent = "Your own rate, for viewing only. Not saved.";
        box.appendChild(out); box.appendChild(n); btn.parentNode.appendChild(box); calc();
    });
})();
(function () { // the server stores a budget only when has_budget is set: set it while the Budget box has text
    var b = document.getElementById("cea-budget"), f = document.getElementById("cea-hasbud");
    if (!b || !f) return;
    function u() { f.value = b.value.trim() !== "" ? "1" : ""; }
    b.addEventListener("input", u); u();
})();
(function () { // New Request pickers: checkboxes in the panels post involved_1[] / involved_2[]; JS adds max 5, chips, search, other-side lock
    var MAX = 5, sides = [].slice.call(document.querySelectorAll('[data-rcv]')).map(function (box) {
        return { box: box, panel: document.querySelector('[data-rcv-panel="' + box.getAttribute('data-rcv') + '"]'), hint: box.querySelector('[data-rcv-msg]').textContent, rcvRole: box.getAttribute('data-rcv') === 'receiving', hid: box.querySelector('[name="rcv_primary"]') };
    });
    if (!sides.length) return;
    sides.forEach(function (s) { s.primary = s.hid ? s.hid.value : ''; });
    var form = sides[0].box.closest('form');
    function all(s) { return [].slice.call(s.panel.querySelectorAll('input[type=checkbox][name]')); }
    function on(s) { return all(s).filter(function (c) { return c.checked; }); }
    function name(c) { return (c.value.indexOf('|') > -1 ? 'Retail - ' : '') + c.nextElementSibling.textContent; }
    // V2.1048: the receiving side keeps click order: first pick = Primary (acts), the others = Secondary (view only); tap Secondary to swap
    function ordered(s) {
        var m = on(s); if (!s.rcvRole) return m;
        var o = (s.order || []).filter(function (v) { return m.some(function (c) { return c.value === v; }); });
        m.forEach(function (c) { if (o.indexOf(c.value) < 0) o.push(c.value); });
        if (s.primary && o.indexOf(s.primary) > -1) { o.splice(o.indexOf(s.primary), 1); o.unshift(s.primary); }
        s.order = o; s.primary = o[0] || ''; s.hid.value = s.primary;
        return o.map(function (v) { return m.filter(function (c) { return c.value === v; })[0]; });
    }
    function roleBadge(s, c) {
        var p = c.value === s.primary, r = document.createElement(p ? 'span' : 'button');
        r.className = 'cea-role ' + (p ? 'cea-role-p' : 'cea-role-s'); r.textContent = p ? 'Primary' : 'Secondary';
        if (!p) { r.type = 'button'; r.title = 'Make ' + name(c) + ' the Primary'; r.setAttribute('aria-label', 'Make ' + name(c) + ' the Primary'); r.addEventListener('click', function () { s.primary = c.value; refresh(); }); }
        return r;
    }
    function sync(s, note) {
        var me = ordered(s), n = me.length, other = sides.filter(function (x) { return x !== s; })[0], lock = other ? on(other).map(function (c) { return c.value; }) : [];
        s.box.querySelector('[data-rcv-count]').textContent = n + ' / ' + MAX;
        all(s).forEach(function (c) {
            var locked = lock.indexOf(c.value) > -1;
            c.disabled = !c.checked && (n >= MAX || locked);
            c.parentNode.classList.toggle('cea-off', c.disabled);
            c.parentNode.title = c.disabled && locked ? 'Already chosen on the other side' : '';
        });
        var list = s.box.querySelector('[data-rcv-list]');
        list.textContent = '';
        me.forEach(function (c) {
            var li = document.createElement('li'), t = document.createElement('span'), b = document.createElement('button');
            li.className = 'cea-rcv-chip'; t.textContent = name(c);
            b.type = 'button'; b.textContent = 'Remove'; b.setAttribute('aria-label', 'Remove ' + name(c));
            b.addEventListener('click', function () { c.checked = false; refresh(); s.box.querySelector('[data-rcv-open]').focus(); });
            li.appendChild(t); if (s.rcvRole) li.appendChild(roleBadge(s, c)); li.appendChild(b); list.appendChild(li);
        });
        s.box.querySelector('[data-rcv-msg]').textContent = note || (n === 0 && !s.box.hasAttribute('data-optional') ? 'Choose at least one section.' : n >= MAX ? 'Limit reached: 5 ' + s.box.getAttribute('data-word') + ' sections.' : s.hint);
    }
    function refresh(note) { sides.forEach(function (s) { sync(s, note); }); }
    function toggle(s, show) {
        sides.forEach(function (x) { x.panel.hidden = true; x.box.querySelector('[data-rcv-open]').setAttribute('aria-expanded', 'false'); });
        if (show) { s.panel.hidden = false; s.box.querySelector('[data-rcv-open]').setAttribute('aria-expanded', 'true'); s.panel.querySelector('[data-rcv-q]').focus(); }
    }
    sides.forEach(function (s) {
        var q = s.panel.querySelector('[data-rcv-q]'), opener = s.box.querySelector('[data-rcv-open]');
        opener.addEventListener('click', function () { toggle(s, s.panel.hidden); });
        s.panel.querySelector('[data-rcv-done]').addEventListener('click', function () { toggle(s, false); opener.focus(); });
        s.panel.addEventListener('change', function () { refresh(); });
        q.addEventListener('input', function () {
            var t = q.value.trim().toLowerCase(), any = false;
            [].forEach.call(s.panel.querySelectorAll('[data-rcv-group]'), function (g) {
                var gn = g.querySelector('.cea-rgh').textContent.toLowerCase(), hit = 0;
                [].forEach.call(g.querySelectorAll('label[data-name]'), function (l) {
                    var m = !t || gn.indexOf(t) > -1 || l.getAttribute('data-name').indexOf(t) > -1;
                    l.hidden = !m; if (m) hit++;
                });
                g.hidden = hit === 0; if (hit) any = true;
            });
            s.panel.querySelector('.cea-rempty').hidden = any;
        });
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); }); // Enter in search must not send the form
    });
    form.addEventListener('submit', function (e) {
        var bad = sides.filter(function (s) { return on(s).length === 0 && !s.box.hasAttribute('data-optional'); })[0];
        if (bad) { e.preventDefault(); toggle(bad, true); sync(bad, 'Choose at least one ' + bad.box.getAttribute('data-word') + ' section before sending.'); }
    });
    refresh();
})();
(function () { // V2.1048: Request type steps, Company "Others", Retail > SW/Ocampos > branch
    var groups = [].slice.call(document.querySelectorAll('input[name="type_group"]')), subs = [].slice.call(document.querySelectorAll('[data-type-sub]'));
    function showType() {
        var g = (groups.filter(function (x) { return x.checked; })[0] || {}).value;
        subs.forEach(function (d) {
            var on = d.getAttribute('data-type-sub') === g; d.hidden = !on;
            [].forEach.call(d.querySelectorAll('input[name="request_type"]'), function (i) { i.disabled = !on; i.required = on; if (!on) i.checked = false; });
        });
    }
    groups.forEach(function (x) { x.addEventListener('change', showType); });
    [].forEach.call(document.querySelectorAll('.cea-addpill input'), function (i) { // Enter adds from THIS field (the shared form's default button could be a remove ×)
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.parentNode.querySelector('button').click(); } });
    });
    // John 2026-12-16: an Expenses type pre-fills the receivers (Accounting = Primary, Treasury = Secondary) when none is chosen; Management stays manual
    var rcv = document.querySelector('[data-rcv-panel="receiving"]'), auto = false;
    function setRcv(v, on) { var c = rcv.querySelector('input[type=checkbox][value="' + v + '"]'); if (c && !c.disabled && c.checked !== on) { c.checked = on; c.dispatchEvent(new Event('change', { bubbles: true })); } }
    if (rcv) {
        rcv.addEventListener('change', function (e) { if (e.isTrusted) auto = false; }); // a real click means the requester took over
        [].forEach.call(document.querySelectorAll('input[name="request_type"]'), function (r) { r.addEventListener('change', function () {
            var sub = r.closest('[data-type-sub]'); // only an Expenses type pre-fills; Management types stay manual
            if (sub && sub.getAttribute('data-type-sub') === 'EXPENSES' && !rcv.querySelector('input:checked')) { setRcv('ACCOUNTING', true); setRcv('CASH MANAGEMENT', true); auto = true; }
        }); });
        groups.forEach(function (x) { x.addEventListener('change', function () {
            if (x.value !== 'EXPENSES' && auto) { setRcv('ACCOUNTING', false); setRcv('CASH MANAGEMENT', false); auto = false; }
        }); });
    }
    // John 2026-12-16: Priority shows only when the Date needed is within data-days; later dates are saved as Normal by the server
    var pw = document.getElementById('cea-rprio-wrap'), dt = document.getElementById('cea-date');
    function showPrio() {
        var lim = new Date(); lim.setDate(lim.getDate() + Number(pw.getAttribute('data-days')));
        var near = dt.value !== '' && dt.value <= lim.toLocaleDateString('en-CA');
        pw.hidden = !near;
        [].forEach.call(pw.querySelectorAll('input'), function (i) { i.disabled = !near; i.required = near; });
    }
    if (pw && dt) { dt.addEventListener('input', showPrio); dt.addEventListener('change', showPrio); }
    var cbs = [].slice.call(document.querySelectorAll('input[name="company[]"]')), cob = document.getElementById('cea-co-others'), cw = document.querySelector('.cea-co-other'), ci = document.getElementById('cea-company-other');
    function showCo() { // Company is multiple: Others reveals the name field; at least one box must be ticked
        var o = !!(cob && cob.checked); cw.hidden = !o; ci.disabled = !o; ci.required = o;
        cbs[0].setCustomValidity(cbs.some(function (c) { return c.checked; }) ? '' : 'Choose at least one company.');
    }
    if (cbs.length && cw && ci) { cbs.forEach(function (c) { c.addEventListener('change', showCo); }); showCo(); }
    var tog = document.querySelector('[data-retail-toggle]'), rb = document.querySelector('[data-retail]');
    if (tog && rb) {
        var cos = [].slice.call(rb.querySelectorAll('[data-retail-co]')), lists = [].slice.call(rb.querySelectorAll('[data-retail-list]'));
        var showList = function () { var v = (cos.filter(function (x) { return x.checked; })[0] || {}).value; lists.forEach(function (l) { l.hidden = l.getAttribute('data-retail-list') !== v; }); };
        tog.addEventListener('change', function () {
            rb.hidden = !tog.checked;
            if (!tog.checked) { [].forEach.call(rb.querySelectorAll('input[name="involved_1[]"]'), function (c) { c.checked = false; }); }
        });
        cos.forEach(function (x) { x.addEventListener('change', showList); });
        showList();
    }
})();
document.querySelectorAll('form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return; // a confirm popup is open: keep the buttons usable
        var b = e.submitter;
        if (f.hasAttribute('data-confirm-decline') && b && b.value === 'DECLINE' && !confirm('Decline this request? The department will see your comment.')) { e.preventDefault(); return; }
        // keep the clicked button's value, then block a second click
        f.querySelectorAll('[data-once]').forEach(function (x) { setTimeout(function () { x.disabled = true; }, 0); });
    });
});
</script>
<script>
(function () {
    var b = document.getElementById("cea-ftoggle"), p = document.getElementById("cea-fpanel");
    if (!b || !p) return;
    b.addEventListener("click", function () {
        var open = p.hasAttribute("hidden");
        if (open) p.removeAttribute("hidden"); else p.setAttribute("hidden", "");
        b.setAttribute("aria-expanded", open ? "true" : "false");
    });
})();
</script>
<script>
(function () { // System Admin bulk delete: select rows, inline confirm panel
    var f = document.getElementById("cea-bulk");
    if (!f) return;
    var boxes = [].slice.call(document.querySelectorAll('input[name="ids[]"]')), all = document.querySelector("[data-all]"),
        bar = f.querySelector("[data-bar]"), pan = f.querySelector("[data-panel]"), list = f.querySelector("[data-list]"),
        conf = document.getElementById("cea-bconf"), go = f.querySelector("[data-go]"), rr = f.querySelector("[data-resetrow]"),
        rb = rr.querySelector("input"), total = parseInt(f.getAttribute("data-total"), 10) || 0;
    function sel() { return boxes.filter(function (b) { return b.checked; }); }
    function sync() {
        var s = sel(), n = s.length;
        f.querySelectorAll("[data-n]").forEach(function (el) { el.textContent = n; });
        if (n === 0) { pan.hidden = true; conf.value = ""; }
        bar.hidden = n === 0 || !pan.hidden;
        if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
        boxes.forEach(function (b) { var tr = b.closest("tr"); if (tr) tr.classList.toggle("cea-rowsel", b.checked); });
        list.textContent = "";
        s.forEach(function (b) { var li = document.createElement("li"), t = document.createElement("b"); t.textContent = b.getAttribute("data-no"); li.appendChild(t); li.appendChild(document.createTextNode(" " + b.getAttribute("data-st"))); list.appendChild(li); });
        rr.hidden = n !== total; rb.disabled = n !== total;
        go.disabled = conf.value !== "DELETE";
    }
    boxes.forEach(function (b) { b.addEventListener("change", sync); });
    if (all) all.addEventListener("change", function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
    f.querySelector("[data-clear]").addEventListener("click", function () { boxes.forEach(function (b) { b.checked = false; }); sync(); });
    f.querySelector("[data-ask]").addEventListener("click", function () { pan.hidden = false; sync(); conf.focus(); });
    f.querySelector("[data-cancel]").addEventListener("click", function () { pan.hidden = true; conf.value = ""; sync(); });
    conf.addEventListener("input", sync);
    sync();
})();
</script>
<script src="assets/acc_view.js?v=2.1099" defer></script>
<script src="assets/approval_files.js?v=2.1104" defer></script>
<?php if ($mode === "team"): ?><script src="assets/ordesk-select.js?v=2.1104" data-scope=".apf-team"></script><?php endif; ?>
<noscript><style>.cea-fpanel[hidden]{display:grid}</style></noscript>
<?php if ($mode === "approved"): ?>
<script src="assets/audit_directory_insights.js?v=2.966" defer></script>
<script src="assets/lgt_approved.js?v=2.1104" data-ap-base="log" defer></script>
<?php endif; ?>
<?php if ($mode === "dashboard" && $dashModel !== null): ?>
<script src="assets/audit_directory_insights.js?v=2.966" defer></script>
<script src="assets/lgt_dashboard.js?v=2.1009" defer></script>
<?php endif; ?>
</body>
</html>
