<?php
/* V2.957 Accounting Phase 2 E: contracts shared per department. Rules live in helpers/accounting_contracts.php (acon_can_view on list, detail, file). */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/accounting_contracts.php";

ordesk_require_login();
ordesk_require_module_access("ACCOUNTING_CONTRACTS");
$actor = ap_actor();
$canManage = acon_can_manage($actor);

require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function acn_flash($type, $msg) { $_SESSION["acc_con_" . $type] = $msg; }
function acn_take($type) { $k = "acc_con_" . $type; $m = $_SESSION[$k] ?? ""; unset($_SESSION[$k]); return $m; }
function acn_date($d) { return $d ? date("M j, Y", strtotime((string)$d)) : "-"; }
function acn_chip($s) {
    $cls = ["Active" => "ap-chip-green", "Expiring" => "ap-chip-orange", "Expired" => "ap-chip-red"][$s] ?? "ap-chip-gray";
    return '<span class="ap-chip ' . $cls . '">' . h($s) . '</span>';
}
function acn_str($k) { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ""; }
function acn_depts() { return array_values(array_filter((array)($_POST["departments"] ?? []), "is_string")); }

$ready = acon_ready($conn);
$statuses = ["Active", "Expiring", "Expired"];

if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = acn_str("action");
    $id = intval($_POST["id"] ?? 0);
    $back = "accounting_contracts.php" . ($id ? "?id=" . $id : "");
    $in = ["title" => acn_str("title"), "counterparty" => acn_str("counterparty"), "contract_type" => acn_str("contract_type"),
        "start_date" => acn_str("start_date"), "end_date" => acn_str("end_date"), "reminder_days" => acn_str("reminder_days")];
    try {
        if ($action === "create") {
            $tok = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($tok)) { // double click / refresh re-post: send them to the contract the first submit made
                $dup = ap_form_token_ticket($tok);
                if ($dup) { header("Location: accounting_contracts.php?id=" . $dup); exit; }
                throw new InvalidArgumentException("This form was already submitted. Please check the list before saving again.");
            }
            $id = acon_create($conn, $actor, $in, $_FILES["files"] ?? null, acn_depts()); ap_form_token_done($tok, $id); $back = "accounting_contracts.php?id=" . (int)$id; acn_flash("success", "Contract saved."); }
        elseif ($action === "update") { acon_update($conn, $actor, $id, $in); acn_flash("success", "Contract details updated."); }
        elseif ($action === "add_files") { acon_add_files($conn, $actor, $id, $_FILES["files"] ?? null); acn_flash("success", "Files added."); }
        elseif ($action === "access") { acon_set_access($conn, $actor, $id, acn_depts()); acn_flash("success", "Department access updated."); }
        else throw new InvalidArgumentException("Unknown action.");
    } catch (Throwable $e) {
        error_log("accounting_contracts POST: " . $e->getMessage());
        // exact RuntimeException only: acon_tx's safe message; mysqli_sql_exception extends it and must stay hidden
        acn_flash("error", ($e instanceof InvalidArgumentException || get_class($e) === RuntimeException::class) ? $e->getMessage() : "Something went wrong. Please try again.");
        if ($action === "create" || $action === "update") {
            $_SESSION["acc_con_old"] = $in + ["departments" => acn_depts()];
            $back = $action === "create" ? "accounting_contracts.php?new=1" : $back . "&edit=1";
        }
    }
    header("Location: " . $back);
    exit;
}

$old = $_SESSION["acc_con_old"] ?? null;
unset($_SESSION["acc_con_old"]);
$success = acn_take("success");
$error = acn_take("error");
$id = intval($_GET["id"] ?? 0);
$q = trim(is_string($_GET["q"] ?? null) ? $_GET["q"] : "");
$status = in_array($_GET["status"] ?? "", $statuses, true) ? $_GET["status"] : "";
$showNew = $canManage && !$id && !empty($_GET["new"]);
$editing = $canManage && $id && !empty($_GET["edit"]);

$contract = null; $files = []; $access = []; $logs = []; $rows = []; $counts = array_fill_keys($statuses, 0); $depts = []; $loadError = "";
if ($ready) {
    try {
        if ($id) {
            $contract = acon_get($conn, $actor, $id);
            if ($contract) { $files = acon_files($conn, $id); $access = acon_access($conn, $id); $logs = acon_logs($conn, $id); }
            else http_response_code(403);
        } else {
            $all = acon_list($conn, $actor, ["q" => $q]);
            foreach ($all as $r) { $counts[$r["status"]]++; if ($status === "" || $r["status"] === $status) $rows[] = $r; }
        }
        if ($canManage && ($showNew || $contract)) $depts = acon_departments($conn);
    } catch (Throwable $e) {
        error_log("accounting_contracts load: " . $e->getMessage());
        $loadError = "Could not load contracts. Please reload the page.";
    }
}
function acn_url($status, $q) { $p = array_filter(["status" => $status, "q" => $q], "strlen"); return "accounting_contracts.php" . ($p ? "?" . http_build_query($p) : ""); }
/* contract fields form (new + edit); $v = old input or contract row */
function acn_fields($v) {
    $f = fn($k) => h($v[$k] ?? "");
    return '<fieldset class="ap-grid"><legend>Contract details</legend>'
        . '<div class="ap-full"><label for="c-title">Title</label><input id="c-title" type="text" name="title" maxlength="180" required value="' . $f("title") . '"></div>'
        . '<div><label for="c-party">Counterparty</label><input id="c-party" type="text" name="counterparty" maxlength="180" required value="' . $f("counterparty") . '"></div>'
        . '<div><label for="c-type">Type (optional)</label><input id="c-type" type="text" name="contract_type" maxlength="60" placeholder="e.g. Lease, Service, Supply" value="' . $f("contract_type") . '"></div>'
        . '<div><label for="c-start">Start date (optional)</label><input id="c-start" type="date" name="start_date" value="' . $f("start_date") . '"></div>'
        . '<div><label for="c-end">End date</label><input id="c-end" type="date" name="end_date" required value="' . $f("end_date") . '"></div>'
        . '<div><label for="c-rem">Remind before end (days)</label><input id="c-rem" type="number" name="reminder_days" min="0" max="365" value="' . h($v["reminder_days"] ?? 30) . '"></div>'
        . '</fieldset>';
}
/* department checkboxes; $checked = upper-case names; orphan (renamed) departments already on the contract stay listed */
function acn_dept_boxes($depts, $checked, $unknown = []) {
    $all = array_unique(array_merge($depts, $checked));
    sort($all);
    if (!$all) return '<p class="ap-muted">No departments found in User Control.</p>';
    $out = '<div class="acon-depts">';
    foreach ($all as $d) {
        $out .= '<label class="acon-dept"><input type="checkbox" name="departments[]" value="' . h($d) . '"' . (in_array($d, $checked, true) ? " checked" : "") . '> <span>' . h($d) . '</span>'
            . (isset($unknown[$d]) ? ' <span class="ap-chip ap-chip-orange">Unknown dept</span>' : "") . '</label>';
    }
    return $out . '</div>';
}
$fileAccept = ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png";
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
    <title>Contracts | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/accounting_contracts.css?v=20261201b">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page acon-page">
    <div class="card ap-head">
        <div>
            <h1>Contracts</h1>
            <p><?php echo $canManage ? "Upload contracts and track end dates." : "Contracts on file. Files open in a new tab."; ?></p>
        </div>
        <?php if ($ready && $canManage && !$id && !$showNew): ?><div class="ap-actions"><a class="btn btn-primary" href="accounting_contracts.php?new=1">New contract</a></div><?php endif; ?>
    </div>

    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($loadError !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($loadError); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>Contract tables are not installed yet.</strong>Ask System Admin to import the Accounting Contracts migration, then reload this page.</div>

<?php elseif ($id && !$contract && $loadError === ""): ?>
    <div class="card ap-empty"><a class="ap-back" href="accounting_contracts.php">&larr; Back to contracts</a><strong>Contract not found.</strong>It may have been removed.</div>

<?php elseif ($contract): $c = $contract; $unknown = []; foreach ($access as $ac) if ($ac["unknown"]) $unknown[strtoupper($ac["department"])] = 1; ?>
    <section class="card acon-detail" aria-labelledby="acon-title">
        <a class="ap-back" href="accounting_contracts.php">&larr; Back to contracts</a>
        <div class="ap-ctx-row"><h2 id="acon-title"><?php echo h($c["title"]); ?></h2><?php echo acn_chip($c["status"]); ?></div>
        <dl class="acon-meta">
            <div><dt>Counterparty</dt><dd><?php echo h($c["counterparty"]); ?></dd></div>
            <div><dt>Type</dt><dd><?php echo h($c["contract_type"] ?: "-"); ?></dd></div>
            <div><dt>Start</dt><dd><?php echo h(acn_date($c["start_date"])); ?></dd></div>
            <div><dt>End</dt><dd><?php echo h(acn_date($c["end_date"])); ?></dd></div>
            <div><dt>Reminder</dt><dd><?php echo (int)$c["reminder_days"]; ?> days before end</dd></div>
            <div><dt>Uploaded by</dt><dd><?php echo h(($c["created_by_name"] ?? "") ?: "-"); ?></dd></div>
        </dl>
        <?php if ($canManage && !$editing): ?><div class="ap-actions"><a class="btn btn-light" href="accounting_contracts.php?id=<?php echo (int)$c["id"]; ?>&amp;edit=1">Edit details</a></div><?php endif; ?>
        <?php if ($editing): ?>
        <form method="post" class="ap-form acon-panel" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?php echo (int)$c["id"]; ?>">
            <?php echo acn_fields($old ?: $c); ?>
            <div class="ap-actions"><button class="btn btn-primary" type="submit">Save changes</button><a class="btn btn-light" href="accounting_contracts.php?id=<?php echo (int)$c["id"]; ?>">Cancel</a></div>
        </form>
        <?php endif; ?>
    </section>

    <div class="acon-cols">
        <section class="card acon-box" aria-labelledby="acon-files">
            <h2 id="acon-files">Files <span class="acon-count"><?php echo count($files); ?></span></h2>
            <?php if (!$files): ?><p class="ap-muted">No files attached.</p><?php else: ?>
            <ul class="acon-list">
                <?php foreach ($files as $fl): ?>
                <li class="acon-file">
                    <span class="acon-fname" title="<?php echo h($fl["original_name"]); ?>"><?php echo h($fl["original_name"]); ?></span>
                    <span class="ap-muted"><?php echo h(number_format(((int)$fl["size"]) / 1024, 0)); ?> KB</span>
                    <a class="btn btn-light" href="accounting_contract_file.php?id=<?php echo (int)$fl["id"]; ?>" target="_blank" rel="noopener">Open</a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if ($canManage && count($files) < ACON_MAX_FILES): ?>
            <form method="post" enctype="multipart/form-data" class="ap-form acon-panel">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="add_files"><input type="hidden" name="id" value="<?php echo (int)$c["id"]; ?>">
                <label for="acon-add">Add files (up to <?php echo ACON_MAX_FILES - count($files); ?> more, PDF, JPG or PNG)</label>
                <input id="acon-add" type="file" name="files[]" multiple required accept="<?php echo $fileAccept; ?>">
                <div class="ap-actions"><button class="btn btn-primary" type="submit">Upload</button></div>
            </form>
            <?php endif; ?>
        </section>

        <?php $acnShare = defined("ORDESK_CONTRACTS_SHARE") && ORDESK_CONTRACTS_SHARE; /* Accounting only for now (John 2026-12-01) */ ?>
        <?php if ($acnShare): ?>
        <section class="card acon-box" aria-labelledby="acon-access">
            <h2 id="acon-access">Shared with</h2>
            <?php if (!$access): ?><p class="ap-muted">Not shared with any department. Only Accounting, CEO and Admin can see it.</p><?php else: ?>
            <p class="acon-chips"><?php foreach ($access as $ac): ?><span class="ap-chip <?php echo $ac["unknown"] ? "ap-chip-orange" : "ap-chip-blue"; ?>"<?php echo $ac["unknown"] ? ' title="No user has this department any more (renamed or removed in User Control)."' : ""; ?>><?php echo h($ac["department"]); ?><?php echo $ac["unknown"] ? " - unknown dept" : ""; ?></span><?php endforeach; ?></p>
            <?php if ($canManage && $unknown): ?><p class="acon-warn" role="note">Some departments no longer exist in User Control. Untick them below or rename them back.</p><?php endif; ?>
            <?php endif; ?>
            <?php if ($canManage): ?>
            <form method="post" class="ap-form acon-panel">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="access"><input type="hidden" name="id" value="<?php echo (int)$c["id"]; ?>">
                <fieldset><legend>Change department access</legend><?php echo acn_dept_boxes($depts, array_map("strtoupper", array_column($access, "department")), $unknown); ?></fieldset>
                <div class="ap-actions"><button class="btn btn-primary" type="submit">Save access</button></div>
            </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </div>

    <?php if (acon_sees_all($actor)): /* log carries names/emails: Accounting/CEO/Admin only, even if sharing is switched on */ ?>
    <section class="card acon-box" aria-labelledby="acon-log">
        <h2 id="acon-log">Activity</h2>
        <?php if (!$logs): ?><p class="ap-muted">No activity yet.</p><?php else: ?>
        <ul class="acon-list">
            <?php foreach ($logs as $lg): ?>
            <li class="acon-log">
                <strong><?php echo h(ucwords(strtolower(str_replace("_", " ", (string)$lg["action"])))); ?></strong>
                <span class="acon-ldet"><?php echo h($lg["details"] ?? ""); ?></span>
                <span class="ap-muted"><?php echo h(trim((string)($lg["full_name"] ?? "")) ?: ($lg["updated_by_email"] ?? "")); ?><?php echo !empty($lg["created_at"]) ? " - " . h(date("M j, Y g:i A", strtotime((string)$lg["created_at"]))) : ""; ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

<?php else: /* list */ ?>
    <?php if ($showNew): $v = $old ?: []; ?>
    <section class="card" aria-labelledby="acon-new">
        <a class="ap-back" href="accounting_contracts.php">&larr; Back to contracts</a>
        <h2 id="acon-new">New contract</h2>
        <form method="post" enctype="multipart/form-data" class="ap-form" autocomplete="off">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="create"><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
            <?php echo acn_fields($v); ?>
            <div class="acon-panel"><label for="acon-files-new">Contract files (1 to <?php echo ACON_MAX_FILES; ?>, PDF, JPG or PNG)</label><input id="acon-files-new" type="file" name="files[]" multiple required accept="<?php echo $fileAccept; ?>"></div>
            <?php if (defined("ORDESK_CONTRACTS_SHARE") && ORDESK_CONTRACTS_SHARE): ?><fieldset class="acon-panel"><legend>Share with departments</legend><p class="ap-muted">Accounting, CEO and Admin always see every contract.</p><?php echo acn_dept_boxes($depts, array_map("strtoupper", (array)($v["departments"] ?? []))); ?></fieldset><?php endif; ?>
            <div class="ap-actions"><button class="btn btn-primary" type="submit">Save contract</button><a class="btn btn-light" href="accounting_contracts.php">Cancel</a></div>
        </form>
    </section>
    <?php endif; ?>

    <div class="card acon-filter">
        <form method="get" class="acon-search" role="search">
            <?php if ($status !== ""): ?><input type="hidden" name="status" value="<?php echo h($status); ?>"><?php endif; ?>
            <label class="acon-sr" for="acon-q">Search contracts</label>
            <input id="acon-q" type="search" name="q" maxlength="100" placeholder="Search title, counterparty or type" value="<?php echo h($q); ?>">
            <button class="btn btn-primary" type="submit">Search</button>
            <?php if ($q !== ""): ?><a class="btn btn-light" href="<?php echo h(acn_url($status, "")); ?>">Clear</a><?php endif; ?>
        </form>
        <nav class="ap-tabs" aria-label="Filter by status">
            <a class="btn <?php echo $status === "" ? "ap-on" : "btn-light"; ?>" href="<?php echo h(acn_url("", $q)); ?>"<?php echo $status === "" ? ' aria-current="page"' : ""; ?>>All <span class="acon-count"><?php echo array_sum($counts); ?></span></a>
            <?php foreach ($statuses as $s): ?>
            <a class="btn <?php echo $status === $s ? "ap-on" : "btn-light"; ?>" href="<?php echo h(acn_url($s, $q)); ?>"<?php echo $status === $s ? ' aria-current="page"' : ""; ?>><?php echo h($s); ?> <span class="acon-count"><?php echo $counts[$s]; ?></span></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="card acon-tablecard">
        <?php if (!$rows && $loadError === ""): ?>
            <div class="ap-empty"><strong><?php echo $q !== "" || $status !== "" ? "No contracts match." : "No contracts yet."; ?></strong><?php echo $q !== "" || $status !== "" ? "Try another search or status." : ($canManage ? "Add the first contract with New contract." : "No contracts yet."); ?></div>
        <?php else: ?>
        <table class="acon-tbl">
            <thead><tr><th scope="col">Contract</th><th scope="col">Type</th><th scope="col">End date</th><th scope="col">Status</th><th scope="col">Files</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td data-label="Contract"><a class="acon-tlink" href="accounting_contracts.php?id=<?php echo (int)$r["id"]; ?>" title="<?php echo h($r["title"]); ?>"><?php echo h($r["title"]); ?></a><span class="ap-muted acon-cap" title="<?php echo h($r["counterparty"]); ?>"><?php echo h($r["counterparty"]); ?></span></td>
                <td data-label="Type"><span class="acon-cap"><?php echo h($r["contract_type"] ?: "-"); ?></span></td>
                <td data-label="End date"><?php echo h(acn_date($r["end_date"])); ?></td>
                <td data-label="Status"><?php echo acn_chip($r["status"]); ?></td>
                <td data-label="Files"><?php echo (int)$r["file_count"]; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
</body>
</html>
