<?php
/* V2.1096 Telecom Expenses Management page. Rules live in helpers/telecom_expenses.php */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/accounting_payments.php";
require_once __DIR__ . "/helpers/ceo_approvals.php";
require_once __DIR__ . "/helpers/audit_branch_catalog.php";
require_once __DIR__ . "/helpers/telecom_expenses.php";

ordesk_require_login();
$actor = tem_actor();
if (!$actor["can_view"]) ordesk_forbidden("Telecom Expenses is for the MIS TC and the Manpower Dept Manager.");
require_csrf_for_post();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function tem_go($query) { header("Location: telecom_expenses.php" . $query); exit; }
function tem_money($v) { return number_format((float)$v, 2); }
function tem_day($v, $format = "m/d/Y") { return $v ? date($format, strtotime((string)$v)) : "-"; }
function tem_chip($status) {
    $class = ["DRAFT" => "gray", "WAITING" => "orange", "RETURNED" => "red", "APPROVED" => "green"][$status] ?? "gray";
    return '<span class="ap-chip ap-chip-' . $class . '">' . h(tem_statuses()[$status] ?? $status) . '</span>';
}
/** Sends a private file, only from inside the module's storage folder. */
function tem_send($relative, $mime) {
    $root = realpath(__DIR__ . "/private_storage/telecom_expenses");
    $path = $relative ? realpath(__DIR__ . "/" . $relative) : false;
    if ($root === false || $path === false || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) ordesk_not_found("File not found.");
    header("Content-Type: " . (in_array($mime, ["image/jpeg", "image/png"], true) ? $mime : "application/octet-stream"));
    header("Content-Length: " . filesize($path));
    header("Cache-Control: private, no-store, max-age=0");
    header("X-Content-Type-Options: nosniff");
    header("Content-Security-Policy: sandbox");
    readfile($path);
    exit;
}

$ready = tem_ready($conn);
$mode = (string)($_GET["mode"] ?? "list");
if (!in_array($mode, ["list", "new", "edit", "view", "paper", "receipt", "sig", "refcheck"], true)) $mode = "list";

if ($ready && $mode === "receipt") {
    $line = ap_rows($conn, "SELECT * FROM tem_lines WHERE id=?", "i", (int)($_GET["line"] ?? 0))[0] ?? null;
    if (!$line || !tem_can_view(tem_get($conn, $line["file_id"]), $actor)) ordesk_not_found("File not found.");
    tem_send($line["receipt_path"], (string)$line["receipt_mime"]);
}
if ($ready && $mode === "sig") {
    $file = tem_get($conn, (int)($_GET["id"] ?? 0));
    if (!tem_can_view($file, $actor) || $file["status"] !== "APPROVED") ordesk_not_found("File not found.");
    tem_send($file["signature_path"], "image/png");
}
if ($ready && $mode === "refcheck") {
    if (!$actor["can_file"]) ordesk_forbidden();
    $owner = tem_owner($conn, "ref_key", tem_ref_key($_GET["ref"] ?? ""), (int)($_GET["line"] ?? 0));
    header("Content-Type: application/json");
    echo json_encode(["used" => $owner ? tem_owner_text($owner) : "", "file" => $owner ? (int)$owner["file_id"] : 0]);
    exit;
}

$confirmDelete = [];
if ($ready && $_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");
    $id = (int)($_POST["id"] ?? 0);
    $stored = false;
    try {
        if (in_array($action, ["save", "submit", "preview"], true)) {
            $token = (string)($_POST["form_token"] ?? "");
            if (!ap_form_token_use($token)) {
                $_SESSION["tem_error"] = "This form was already sent.";
                $done = ap_form_token_ticket($token);
                tem_go($done ? "?mode=view&id=" . $done : "");
            }
            $id = tem_save($conn, $actor, $id, $_POST, $_FILES["receipt"] ?? null);
            $stored = true;
            ap_form_token_done($token, $id);
            if ($action === "preview") tem_go("?mode=paper&id=" . $id);
            if ($action === "submit") {
                tem_submit($conn, $actor, $id);
                $_SESSION["tem_success"] = "Sent to the manager for approval.";
                tem_go("?mode=view&id=" . $id);
            }
            $_SESSION["tem_success"] = "Draft saved.";
            tem_go("?mode=edit&id=" . $id);
        }
        if ($action === "approve" || $action === "return") {
            $new = tem_decide($conn, $actor, $id, strtoupper($action), $_POST["remark"] ?? "");
            $_SESSION["tem_success"] = $new === "APPROVED" ? "Approved. The paper is ready to print." : "Returned to the preparer.";
            tem_go("?mode=view&id=" . $id);
        }
        if ($action === "confirm_delete") {
            if (!$actor["is_admin"]) ordesk_forbidden();
            foreach ((array)($_POST["ids"] ?? []) as $one) { $f = tem_get($conn, (int)$one); if ($f) $confirmDelete[] = $f; }
            if (!$confirmDelete) throw new InvalidArgumentException("Tick the records to delete.");
        } elseif ($action === "delete") {
            if (trim((string)($_POST["confirm_word"] ?? "")) !== "DELETE") throw new InvalidArgumentException("Nothing deleted. Type DELETE to confirm.");
            $count = tem_delete($conn, $actor, (array)($_POST["ids"] ?? []));
            $_SESSION["tem_success"] = "Deleted " . $count . " record(s).";
            tem_go("");
        } else {
            throw new InvalidArgumentException("Unknown action.");
        }
    } catch (Throwable $e) {
        $_SESSION["tem_error"] = $e instanceof InvalidArgumentException ? $e->getMessage() : "Something went wrong. Please try again.";
        if (!$e instanceof InvalidArgumentException) error_log("telecom_expenses: " . $e->getMessage());
        if (in_array($action, ["save", "submit", "preview"], true)) {
            // Keep what was typed only when nothing was saved; after a good save the database is the truth.
            if (!$stored) $_SESSION["tem_old"] = $_POST;
            tem_go($id ? "?mode=edit&id=" . $id : "?mode=new");
        }
        tem_go($id ? "?mode=view&id=" . $id : "");
    }
}

$success = (string)($_SESSION["tem_success"] ?? "");
$error = (string)($_SESSION["tem_error"] ?? "");
$old = $_SESSION["tem_old"] ?? null;
unset($_SESSION["tem_success"], $_SESSION["tem_error"], $_SESSION["tem_old"]);

$file = null;
if ($ready && in_array($mode, ["edit", "view", "paper"], true)) {
    $file = tem_get($conn, (int)($_GET["id"] ?? 0));
    if (!tem_can_view($file, $actor)) ordesk_not_found("Record not found.");
    if ($mode === "edit" && (!$actor["can_file"] || !in_array($file["status"], ["DRAFT", "RETURNED"], true))) tem_go("?mode=view&id=" . (int)$file["id"]);
}
if ($mode === "new" && !$actor["can_file"]) tem_go("");

if ($ready && $mode === "paper") {
    $dates = array_filter(array_column($file["lines"], "loaded_at"));
    $period = $dates ? strtoupper(tem_day(min($dates), "F j, Y") . " - " . tem_day(max($dates), "F j, Y")) : "-";
    $approved = $file["status"] === "APPROVED";
    $company = strtoupper(tem_company_short($file["company"]));
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo h($file["control_no"]); ?> Schedule of Expenses</title>
    <link rel="stylesheet" href="assets/telecom_expenses.css?v=20261228">
</head>
<body class="tem-paper-body">
    <div class="tem-paper-bar">
        <a href="telecom_expenses.php?mode=view&amp;id=<?php echo (int)$file["id"]; ?>">&larr; Back to record</a>
        <button type="button" onclick="window.print()">Print</button>
    </div>
    <main class="tem-paper">
        <?php if (!$approved): ?><p class="tem-watermark">NOT YET APPROVED</p><?php endif; ?>
        <p class="tem-paper-head"><?php echo h(strtoupper($file["prepared_name"])); ?><br>SCHEDULE OF EXPENSES<br><?php echo h($period); ?><br>COMPANY : <?php echo h($company); ?></p>
        <table>
            <thead><tr><th>DATE</th><th>PARTICULARS / PURPOSE</th><th>COMPANY</th><th>BRANCH</th><th class="tem-num">AMOUNT</th></tr></thead>
            <tbody>
            <?php foreach ($file["lines"] as $l): ?>
                <tr>
                    <td><?php echo h(tem_day($l["loaded_at"])); ?></td>
                    <td>LIQUIDATION OF LOAD (<?php echo h(strtoupper($l["load_type"])); ?>) period from <?php echo h(tem_day($l["cover_from"])); ?> - <?php echo h(tem_day($l["cover_to"])); ?></td>
                    <td><?php echo h($company); ?></td><td><?php echo h($file["branch"]); ?></td>
                    <td class="tem-num"><?php echo tem_money($l["amount"]); ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="tem-total"><td></td><td>TOTAL</td><td></td><td></td><td class="tem-num"><?php echo tem_money($file["total"]); ?></td></tr>
            </tbody>
        </table>
        <div class="tem-sign">
            <div><span>Prepared by:</span><div class="tem-sig-space"></div><strong><?php echo h($file["prepared_name"]); ?></strong><br>MIS</div>
            <div><span>Approved by:</span>
                <div class="tem-sig-space"><?php if ($approved && $file["signature_path"]): ?><img src="telecom_expenses.php?mode=sig&amp;id=<?php echo (int)$file["id"]; ?>" alt="Manager signature"><?php endif; ?></div>
                <?php if ($approved): ?>
                    <strong><?php echo h(strtoupper($file["decided_name"])); ?></strong><br><?php echo h($file["decided_title"]); ?><br><?php echo h(tem_day($file["decided_at"])); ?><br><small>Approved in ORDESK <?php echo h(tem_day($file["decided_at"], "g:i A")); ?></small>
                <?php else: ?>MANPOWER DEPT MANAGER<?php endif; ?>
            </div>
        </div>
        <div class="tem-receipts">
            <?php foreach ($file["lines"] as $l): if (!$l["receipt_path"]) continue; ?>
                <figure><img src="telecom_expenses.php?mode=receipt&amp;line=<?php echo (int)$l["id"]; ?>" alt="Receipt, reference <?php echo h($l["ref_no"]); ?>"><figcaption>Ref. <?php echo h($l["ref_no"]); ?></figcaption></figure>
            <?php endforeach; ?>
        </div>
        <p class="tem-paper-foot"><?php echo h($file["control_no"]); ?> &middot; generated by ORDESK</p>
    </main>
</body>
</html>
<?php
    exit;
}

$isForm = $ready && ($mode === "new" || $mode === "edit");
if ($isForm) {
    $companies = ca_companies();
    $companyMap = tem_company_map($conn);
    $branches = tem_branches($conn);
    $blank = ["id" => 0, "load_type" => "", "mobile_no" => "", "loaded_at" => "", "cover_from" => "", "cover_to" => "", "amount" => "", "paid_via" => "", "ref_no" => "", "receipt_path" => null];
    if ($old && (int)($old["id"] ?? 0) !== (int)($file["id"] ?? 0)) $old = null;
    $branch = strtoupper((string)($old["branch"] ?? $file["branch"] ?? $_GET["branch"] ?? ""));
    $company = (string)($old["company"] ?? $file["company"] ?? $companyMap[$branch] ?? "");
    if (!empty($old["lines"])) {
        $have = array_column($file["lines"] ?? [], "receipt_path", "id");
        $lines = array_map(function ($l) use ($blank, $have) {
            $l = array_merge($blank, (array)$l);
            $l["receipt_path"] = $have[(int)$l["id"]] ?? null;
            return $l;
        }, array_values((array)$old["lines"]));
    } elseif ($file) $lines = $file["lines"];
    else {
        $lines = [$blank];
        // "Create reload": carry over what stays the same from the last load.
        $from = ap_rows($conn, "SELECT load_type, mobile_no, amount, paid_via FROM tem_lines WHERE id=?", "i", (int)($_GET["from"] ?? 0))[0] ?? null;
        if ($from) $lines = [array_merge($blank, $from)];
    }
}

$status = strtoupper((string)($_GET["status"] ?? ""));
$q = trim((string)($_GET["q"] ?? ""));
if ($ready && $mode === "list" && !$confirmDelete) {
    $list = tem_list($conn, $actor, $status, $q, $_GET["page"] ?? 1);
    $kpi = tem_kpis($conn);
    $ending = tem_ending($conn);
}

/** One load block of the form. */
function tem_line_form($i, array $l, $conn) {
    $n = is_numeric($i) ? $i + 1 : "__N__";
    $local = $l["loaded_at"] ? substr(str_replace(" ", "T", $l["loaded_at"]), 0, 16) : "";
    $owner = !empty($l["ref_no"]) ? tem_owner($conn, "ref_key", tem_ref_key($l["ref_no"]), $l["id"]) : null;
    $field = function ($name, $label, $value, $type = "text", $extra = "") use ($i) {
        $fid = "tem-$name-$i";
        echo '<div><label for="' . $fid . '">' . h($label) . '</label><input id="' . $fid . '" type="' . $type . '" name="lines[' . $i . '][' . $name . ']" data-f="' . $name . '" value="' . h($value) . '" ' . $extra . '></div>';
    };
    ?>
    <div class="card tem-line<?php echo $owner ? " tem-dup" : ""; ?>" data-line>
        <input type="hidden" name="lines[<?php echo $i; ?>][id]" value="<?php echo (int)$l["id"]; ?>" data-f="id">
        <div class="tem-line-head">
            <h2>Load <span data-n><?php echo $n; ?></span></h2>
            <span class="ap-chip <?php echo $owner ? "ap-chip-red" : "ap-chip-green"; ?>" data-ref-chip <?php echo empty($l["ref_no"]) ? "hidden" : ""; ?>><?php echo $owner ? "Duplicate reference" : "Reference is new"; ?></span>
            <button type="button" class="btn btn-light" data-remove>Remove</button>
        </div>
        <div class="tem-grid">
            <?php
            $field("load_type", "Load type", $l["load_type"], "text", 'maxlength="100" data-picker="tem-types" data-noun="load types"');
            $field("mobile_no", "Router / mobile no.", $l["mobile_no"], "text", 'maxlength="30" inputmode="tel"');
            $field("loaded_at", "Load date and time", $local, "datetime-local");
            $field("cover_from", "Covers from", $l["cover_from"], "date");
            $field("cover_to", "Covers to", $l["cover_to"], "date");
            $field("amount", "Amount (PHP)", $l["amount"], "text", 'inputmode="decimal"');
            $field("paid_via", "Paid via", $l["paid_via"], "text", 'maxlength="30" data-picker="tem-paid" data-noun="payment options"');
            $field("ref_no", "Reference no.", $l["ref_no"], "text", 'maxlength="60"');
            ?>
        </div>
        <p class="ap-alert ap-err" role="alert" data-ref-error <?php echo $owner ? "" : "hidden"; ?>><?php if ($owner): ?>Reference no. <?php echo h($l["ref_no"]); ?> is already on <a href="?mode=view&amp;id=<?php echo (int)$owner["file_id"]; ?>"><?php echo h(tem_owner_text($owner)); ?></a>. Submit is blocked until this is fixed.<?php endif; ?></p>
        <div class="tem-receipt">
            <?php if (!empty($l["receipt_path"])): ?><a href="?mode=receipt&amp;line=<?php echo (int)$l["id"]; ?>" target="_blank" rel="noopener"><img src="?mode=receipt&amp;line=<?php echo (int)$l["id"]; ?>" alt="Attached receipt"></a><?php endif; ?>
            <div><label for="tem-receipt-<?php echo $i; ?>"><?php echo empty($l["receipt_path"]) ? "Receipt photo" : "Replace photo"; ?></label>
                <input id="tem-receipt-<?php echo $i; ?>" type="file" name="receipt[<?php echo $i; ?>]" data-f="receipt" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                <div class="hint">JPG or PNG, max 10 MB.</div></div>
        </div>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Telecom Expenses | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/telecom_expenses.css?v=20261228b">
    <link rel="stylesheet" href="assets/vendor_picker.css?v=2.1096">
</head>
<body>
<?php include __DIR__ . "/sidebar.php"; ?>
<div class="main ap-page tem-page">
    <div class="card ap-head">
        <div>
            <h1><?php echo $mode === "new" ? "New telecom expense" : (($mode === "edit" || $mode === "view") ? h($file["control_no"] ?? "") : "Telecom Expenses Management"); ?></h1>
            <p><?php
                if ($isForm) echo "One file per branch. The Schedule of Expenses is generated for you.";
                elseif ($mode === "view" && $file) echo "Prepared by " . h($file["prepared_name"]) . ($file["submitted_at"] ? " &middot; sent " . h(tem_day($file["submitted_at"], "M j, Y g:i A")) : "");
                else echo "Internet load and telecom costs per branch";
            ?></p>
        </div>
        <div class="ap-tabs">
            <?php if ($mode !== "list"): ?><a class="btn btn-light" href="telecom_expenses.php">Back to list</a>
            <?php elseif ($actor["can_file"]): ?><a class="btn btn-primary" href="?mode=new">+ New expense</a><?php endif; ?>
            <?php if ($mode === "view" && $file) echo tem_chip($file["status"]); ?>
        </div>
    </div>

    <?php if ($success !== ""): ?><div class="ap-alert ap-ok" role="status"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="ap-alert ap-err" role="alert"><?php echo h($error); ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="card ap-empty"><strong>Telecom Expenses tables are not installed yet.</strong>Ask System Admin to import V2_1096_telecom_expenses.sql, then reload this page.</div>

<?php elseif ($confirmDelete): ?>
    <form method="post" class="card">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete">
        <h2>Delete <?php echo count($confirmDelete); ?> record(s) permanently?</h2>
        <ul>
        <?php foreach ($confirmDelete as $f): ?>
            <li><input type="hidden" name="ids[]" value="<?php echo (int)$f["id"]; ?>"><?php echo h($f["control_no"] . " · " . $f["branch"] . " · PHP " . tem_money($f["total"]) . " · " . tem_statuses()[$f["status"]]); ?></li>
        <?php endforeach; ?>
        </ul>
        <p>The loads and receipt photos are removed too, and their reference numbers become free. This cannot be undone.</p>
        <label for="tem-word">Type DELETE to confirm</label>
        <input id="tem-word" type="text" name="confirm_word" autocomplete="off" required pattern="DELETE">
        <div class="ap-actions"><button type="submit" class="btn tem-danger">Delete permanently</button><a class="btn btn-light" href="telecom_expenses.php">Cancel</a></div>
    </form>

<?php elseif ($isForm): ?>
    <?php if ($file && $file["status"] === "RETURNED" && $file["remark"]): ?><div class="ap-alert ap-err" role="alert"><strong>Manager remark:</strong> <?php echo h($file["remark"]); ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" autocomplete="off" id="tem-form" data-line-base="<?php echo count($lines); ?>">
        <?php echo csrf_field(); ?><input type="hidden" name="form_token" value="<?php echo h(ap_form_token()); ?>">
        <input type="hidden" name="id" value="<?php echo (int)($file["id"] ?? 0); ?>">
        <div class="card">
            <div class="tem-grid tem-grid-3">
                <div><label for="tem-branch">Branch</label><input id="tem-branch" type="text" name="branch" data-picker="tem-branches" data-noun="branches" data-strict required value="<?php echo h($branch); ?>" placeholder="Type to search"></div>
                <div><label for="tem-company">Company</label><select id="tem-company" name="company" required><option value="">Pick a company</option>
                    <?php foreach ($companies as $c): ?><option value="<?php echo h($c); ?>" <?php echo $c === $company ? "selected" : ""; ?>><?php echo h(tem_company_short($c)); ?></option><?php endforeach; ?></select></div>
                <div><span class="tem-label">Prepared by</span><p class="tem-auto"><?php echo h($actor["name"]); ?></p></div>
                <div><span class="tem-label">Expense period (auto)</span><p class="tem-auto" id="tem-period">-</p></div>
                <div><span class="tem-label">Control no. (auto)</span><p class="tem-auto"><?php echo h($file["control_no"] ?? "Assigned on save"); ?></p></div>
            </div>
        </div>
        <div id="tem-lines"><?php foreach ($lines as $i => $l) tem_line_form($i, $l, $conn); ?></div>
        <template id="tem-template"><?php tem_line_form("__I__", $blank, $conn); ?></template>
        <p><button type="button" class="btn btn-light" id="tem-add">+ Add another load for this branch</button></p>
        <div class="card tem-foot">
            <div><strong>Total PHP <span id="tem-total">0.00</span></strong> <span id="tem-count"></span></div>
            <div class="ap-actions">
                <button type="submit" class="btn btn-light" name="action" value="save">Save draft</button>
                <button type="submit" class="btn btn-light" name="action" value="preview">Preview paper</button>
                <button type="submit" class="btn btn-primary" name="action" value="submit" id="tem-submit">Submit to Manager</button>
            </div>
        </div>
    </form>
    <datalist id="tem-branches"><?php foreach ($branches as $b): ?><option value="<?php echo h($b); ?>"></option><?php endforeach; ?></datalist>
    <datalist id="tem-types"><option value="DITO Prepaid WiFi Router"></option><option value="Globe Prepaid WiFi"></option><option value="Smart Prepaid WiFi"></option><option value="PLDT Prepaid Home WiFi"></option></datalist>
    <datalist id="tem-paid"><option value="GCash"></option><option value="Maya"></option><option value="Cash"></option></datalist>

<?php elseif ($mode === "view" && $file): $approver = $actor["can_approve"] && $file["status"] === "WAITING" && (int)$file["prepared_by"] !== $actor["user_id"]; ?>
    <?php if ($file["status"] === "RETURNED" && $file["remark"]): ?><div class="ap-alert ap-err"><strong>Manager remark:</strong> <?php echo h($file["remark"]); ?></div><?php endif; ?>
    <?php foreach ($file["lines"] as $i => $l): ?>
    <div class="card">
        <h2><?php echo h($file["branch"]); ?> &middot; Load <?php echo $i + 1; ?></h2>
        <div class="tem-detail">
            <dl class="tem-grid">
                <?php foreach (["Branch" => $file["branch"], "Company" => tem_company_short($file["company"]), "Load type" => $l["load_type"], "Router / mobile no." => $l["mobile_no"],
                    "Loaded" => tem_day($l["loaded_at"], "m/d/Y g:i A"), "Covers" => tem_day($l["cover_from"]) . " to " . tem_day($l["cover_to"]),
                    "Amount" => "PHP " . tem_money($l["amount"]), "Paid via" => $l["paid_via"], "Reference no." => $l["ref_no"]] as $k => $v): ?>
                    <div><dt><?php echo h($k); ?></dt><dd><?php echo h($v !== "" ? $v : "-"); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <?php if ($l["receipt_path"]): ?><a class="tem-shot" href="?mode=receipt&amp;line=<?php echo (int)$l["id"]; ?>" target="_blank" rel="noopener"><img src="?mode=receipt&amp;line=<?php echo (int)$l["id"]; ?>" alt="Receipt for load <?php echo $i + 1; ?>"></a><?php endif; ?>
        </div>
        <?php if ($approver): ?>
            <h3>Automatic checks</h3>
            <ul class="tem-checks"><?php foreach (tem_checks($conn, $file, $l) as [$ok, $text]): ?><li><span class="ap-chip ap-chip-<?php echo $ok ? "green" : "orange"; ?>"><?php echo $ok ? "Pass" : "Check"; ?></span> <?php echo h($text); ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div class="card">
        <p><strong>Total PHP <?php echo tem_money($file["total"]); ?></strong></p>
        <?php if ($file["status"] === "APPROVED"): ?><p>Approved by <?php echo h($file["decided_name"]); ?> on <?php echo h(tem_day($file["decided_at"], "M j, Y g:i A")); ?>.</p><?php endif; ?>
        <?php if ($approver): ?>
            <?php if (!is_file(__DIR__ . "/" . tem_signature_file($actor["email"]))): ?><p class="ap-alert ap-err">There is no e-signature file for your account yet, so the paper will show your name only.</p><?php endif; ?>
            <form method="post">
                <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$file["id"]; ?>">
                <label for="tem-remark">Remark (required if you return it)</label>
                <input id="tem-remark" type="text" name="remark" maxlength="500">
                <div class="ap-actions">
                    <button type="submit" class="btn btn-primary" name="action" value="approve">Approve and sign</button>
                    <button type="submit" class="btn tem-danger" name="action" value="return">Return to preparer</button>
                    <a class="btn btn-light" href="?mode=paper&amp;id=<?php echo (int)$file["id"]; ?>">Preview paper</a>
                </div>
            </form>
        <?php else: ?>
            <div class="ap-actions">
                <?php if ($actor["can_file"] && in_array($file["status"], ["DRAFT", "RETURNED"], true)): ?><a class="btn btn-primary" href="?mode=edit&amp;id=<?php echo (int)$file["id"]; ?>">Edit and submit</a><?php endif; ?>
                <a class="btn btn-light" href="?mode=paper&amp;id=<?php echo (int)$file["id"]; ?>"><?php echo $file["status"] === "APPROVED" ? "Print paper" : "Preview paper"; ?></a>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="tem-kpis">
        <a class="card tem-kpi" href="?status=WAITING"><strong><?php echo $kpi["waiting"]; ?></strong><span>Waiting for manager</span></a>
        <a class="card tem-kpi" href="?status=APPROVED"><strong>PHP <?php echo tem_money($kpi["approved"]); ?></strong><span>Approved this month</span></a>
        <a class="card tem-kpi" href="#tem-ending"><strong><?php echo count($ending); ?></strong><span>Branch loads ending soon</span></a>
    </div>
    <div class="card" id="tem-ending">
        <h2>Ending soon</h2>
        <?php if (!$ending): ?><p class="ap-muted">No branch load ends in the next 3 days.</p><?php endif; ?>
        <?php foreach (array_slice($ending, 0, TEM_PER_PAGE) as $e): $days = (int)round((strtotime($e["ends"]) - strtotime(date("Y-m-d"))) / 86400); ?>
            <div class="tem-soon">
                <div><strong><?php echo h($e["branch"]); ?></strong> &middot; <?php echo h($e["mobile_no"]); ?> &middot; load <?php echo $days < 0 ? "ended" : "ends"; ?> <?php echo h(tem_day($e["ends"], "M j")); ?> (<?php echo $days < 0 ? abs($days) . ($days === -1 ? " day ago" : " days ago") : ($days === 0 ? "today" : $days . ($days === 1 ? " day" : " days")); ?>)</div>
                <?php if ($actor["can_file"]): ?><a class="btn btn-light" href="?mode=new&amp;branch=<?php echo urlencode($e["branch"]); ?>&amp;from=<?php echo (int)$e["line_id"]; ?>">Create reload</a><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (count($ending) > TEM_PER_PAGE): ?><p class="ap-muted"><?php echo count($ending) - TEM_PER_PAGE; ?> more not shown.</p><?php endif; ?>
    </div>
    <div class="card">
        <div class="tem-filter">
            <nav class="ap-tabs" aria-label="Status">
                <?php foreach (["" => "All"] + tem_statuses() as $key => $label): if ($key === "DRAFT" && !$actor["can_file"] && !$actor["is_admin"]) continue; ?>
                    <a class="btn <?php echo $status === $key ? "ap-on" : "btn-light"; ?>" href="?status=<?php echo h($key); ?>"><?php echo h($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="get" class="tem-search">
                <input type="hidden" name="status" value="<?php echo h($status); ?>">
                <input type="search" name="q" aria-label="Search" placeholder="Search branch or reference no." value="<?php echo h($q); ?>">
                <button type="submit" class="btn btn-light">Search</button>
            </form>
        </div>
        <?php if (!$list["rows"]): ?><div class="ap-empty"><strong>No records.</strong></div><?php else: ?>
        <form method="post">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="confirm_delete">
            <table class="tem-table">
                <thead><tr><?php if ($actor["is_admin"]): ?><th class="tem-tick"><span class="tem-sr">Select</span></th><?php endif; ?><th>Control no.</th><th>Branch</th><th>Coverage</th><th>Amount</th><th>Status</th><th><span class="tem-sr">Open</span></th></tr></thead>
                <tbody>
                <?php foreach ($list["rows"] as $r): ?>
                    <tr>
                        <?php if ($actor["is_admin"]): ?><td class="tem-tick"><input type="checkbox" name="ids[]" value="<?php echo (int)$r["id"]; ?>" aria-label="Select <?php echo h($r["control_no"]); ?>"></td><?php endif; ?>
                        <td data-label="Control no."><?php echo h($r["control_no"]); ?></td>
                        <td data-label="Branch"><?php echo h($r["branch"]); ?></td>
                        <td data-label="Coverage"><?php echo $r["cf"] ? h(tem_day($r["cf"], "m/d") . " to " . tem_day($r["ct"], "m/d")) : "-"; ?></td>
                        <td data-label="Amount"><?php echo tem_money($r["total"]); ?></td>
                        <td data-label="Status"><?php echo tem_chip($r["status"]); ?></td>
                        <td><a class="btn btn-light" href="?mode=view&amp;id=<?php echo (int)$r["id"]; ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($actor["is_admin"]): ?><p><button type="submit" class="btn tem-danger">Delete selected</button></p><?php endif; ?>
        </form>
        <?php endif; ?>
        <div class="tem-pager">
            <span class="ap-muted">20 per page &middot; Page <?php echo $list["page"]; ?> of <?php echo $list["pages"]; ?> &middot; <?php echo $list["total"]; ?> record(s)</span>
            <?php $link = function ($p) use ($status, $q) { return "?" . http_build_query(["status" => $status, "q" => $q, "page" => $p]); }; ?>
            <?php if ($list["page"] > 1): ?><a class="btn btn-light" href="<?php echo h($link($list["page"] - 1)); ?>">Previous</a><?php endif; ?>
            <?php if ($list["page"] < $list["pages"]): ?><a class="btn btn-light" href="<?php echo h($link($list["page"] + 1)); ?>">Next</a><?php endif; ?>
        </div>
    </div>
<?php endif; ?>
</div>
<?php if ($isForm): ?>
<script>
(function () {
    var form = document.getElementById('tem-form'), box = document.getElementById('tem-lines'), tpl = document.getElementById('tem-template');
    var next = parseInt(form.dataset.lineBase, 10), map = <?php echo json_encode($companyMap ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var day = function (s) { return s ? s.slice(5, 7) + '/' + s.slice(8, 10) + '/' + s.slice(0, 4) : ''; };
    function refresh() {
        var total = 0, dates = [], lines = box.querySelectorAll('[data-line]');
        lines.forEach(function (line, i) {
            line.querySelector('[data-n]').textContent = i + 1;
            total += Math.round((parseFloat(line.querySelector('[data-f=amount]').value.replace(/,/g, '')) || 0) * 100);
            var at = line.querySelector('[data-f=loaded_at]').value; if (at) dates.push(at.slice(0, 10));
            line.querySelector('[data-remove]').hidden = lines.length === 1;
        });
        dates.sort();
        document.getElementById('tem-total').textContent = (total / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('tem-count').textContent = '· ' + lines.length + (lines.length === 1 ? ' load' : ' loads');
        document.getElementById('tem-period').textContent = dates.length ? day(dates[0]) + ' to ' + day(dates[dates.length - 1]) : '-';
        document.getElementById('tem-submit').disabled = !!box.querySelector('.tem-dup');
    }
    function mark(line, used, fileId, sameForm) {
        var ref = line.querySelector('[data-f=ref_no]').value.trim(), chip = line.querySelector('[data-ref-chip]'), err = line.querySelector('[data-ref-error]');
        var dup = !!(used || sameForm);
        line.classList.toggle('tem-dup', dup);
        chip.hidden = !ref; chip.textContent = dup ? 'Duplicate reference' : 'Reference is new';
        chip.className = 'ap-chip ' + (dup ? 'ap-chip-red' : 'ap-chip-green');
        err.hidden = !dup; err.textContent = '';
        if (!dup) return;
        err.append('Reference no. ' + ref + ' is already on ');
        if (used) { var a = document.createElement('a'); a.href = '?mode=view&id=' + fileId; a.target = '_blank'; a.rel = 'noopener'; a.textContent = used; err.append(a); }
        else err.append('another load on this form');
        err.append('. Submit is blocked until this is fixed.');
    }
    function check(line) {
        var input = line.querySelector('[data-f=ref_no]'), ref = input.value.trim();
        var key = function (s) { return s.replace(/[^a-z0-9]/gi, '').toUpperCase(); };
        var same = Array.prototype.some.call(box.querySelectorAll('[data-f=ref_no]'), function (o) { return o !== input && ref && key(o.value) === key(ref); });
        if (!ref) { mark(line, '', 0, false); refresh(); return; }
        fetch('?mode=refcheck&ref=' + encodeURIComponent(ref) + '&line=' + line.querySelector('[data-f=id]').value, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (input.value.trim() === ref) { mark(line, d.used, d.file, same); refresh(); } })
            .catch(function () { /* the server checks again on submit */ });
    }
    var timer;
    box.addEventListener('input', function (e) {
        if (e.target.dataset.f === 'ref_no') { clearTimeout(timer); var l = e.target.closest('[data-line]'); timer = setTimeout(function () { check(l); }, 350); }
        refresh();
    });
    box.addEventListener('click', function (e) {
        if (!e.target.closest('[data-remove]')) return;
        e.target.closest('[data-line]').remove();
        box.querySelectorAll('[data-line]').forEach(check);
        refresh();
    });
    document.getElementById('tem-add').addEventListener('click', function () {
        if (box.querySelectorAll('[data-line]').length >= <?php echo TEM_MAX_LINES; ?>) return;
        var holder = document.createElement('div');
        holder.innerHTML = tpl.innerHTML.replace(/__I__/g, next++).trim();
        var added = box.appendChild(holder.firstElementChild);
        if (window.ordeskPicker) window.ordeskPicker(added);
        refresh();
    });
    document.getElementById('tem-branch').addEventListener('change', function () {
        this.value = this.value.trim().toUpperCase();
        var company = document.getElementById('tem-company');
        if (map[this.value] && company.value !== map[this.value]) { company.value = map[this.value]; company.dispatchEvent(new Event('change', { bubbles: true })); }
    });
    // One send only; the clicked button's action still goes with the form.
    var sent = false;
    form.addEventListener('submit', function (e) { if (sent) e.preventDefault(); sent = true; });
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
    refresh();
})();
</script>
<script src="assets/vendor_picker.js?v=2.1096" defer></script>
<script src="assets/ordesk-select.js?v=2.863" data-scope=".tem-page" defer></script>
<?php endif; ?>
</body>
</html>
