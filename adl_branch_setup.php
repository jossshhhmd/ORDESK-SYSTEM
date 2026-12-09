<?php
/* V2.1013 Admin Ticketing: System Admin assigns branches to ADL users (adl_branch_assignments). Not available in acting mode. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/admin_tickets.php";

ordesk_require_login();
if (!ordesk_is_admin() || ordesk_admin_mode_active()) ordesk_forbidden("Only the System Admin can open ADL Branch Setup.");
require_csrf_for_post();
if (!function_exists("h")) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); } }

$actor = adt_actor();
$ready = adt_ready($conn);

if ($ready && ($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && ($_POST["action"] ?? "") === "save_assignments") {
    try {
        $names = array_column(adt_adl_users($conn), "full_name", "id");
        $before = adt_assignments($conn);
        $adlId = intval($_POST["adl_user_id"] ?? 0);
        $picked = array_map("strval", (array)($_POST["branches"] ?? []));
        adt_save_assignments($conn, $actor, $adlId, $picked);
        $moved = [];
        foreach ($picked as $b) {
            $b = strtoupper(trim($b));
            if (isset($before[$b]) && $before[$b] !== $adlId) $moved[$b] = (string)($names[$before[$b]] ?? "another ADL");
        }
        $_SESSION["adt_setup_moved"] = $moved;
        $_SESSION["adt_setup_success"] = "Branches saved for " . ($names[$adlId] ?? "the ADL") . "." . ($moved ? " Pending tickets of moved branches now go to this ADL." : "");
    } catch (InvalidArgumentException $e) {
        $_SESSION["adt_setup_error"] = $e->getMessage();
    } catch (Throwable $e) {
        error_log("adl_branch_setup: " . $e->getMessage());
        $_SESSION["adt_setup_error"] = "The branches could not be saved. Please try again.";
    }
    header("Location: adl_branch_setup.php");
    exit;
}

$success = (string)($_SESSION["adt_setup_success"] ?? "");
$error = (string)($_SESSION["adt_setup_error"] ?? "");
$moved = (array)($_SESSION["adt_setup_moved"] ?? []);
unset($_SESSION["adt_setup_success"], $_SESSION["adt_setup_error"], $_SESSION["adt_setup_moved"]);

$adls = $branches = $owner = $pending = [];
$loadError = "";
if ($ready) {
    try {
        $adls = adt_adl_users($conn);
        $branches = adt_branch_options($conn);
        $owner = adt_assignments($conn);
        $pending = adt_pending_by_branch($conn);
    } catch (Throwable $e) {
        error_log("adl_branch_setup load: " . $e->getMessage());
        $loadError = "The ADL assignments could not be loaded. Please refresh the page.";
    }
}
$names = array_column($adls, "full_name", "id");
$unassigned = array_values(array_filter($branches, fn($b) => !isset($owner[$b])));
?><!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ADL Branch Setup | ORDESK</title>
    <link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
    <link rel="stylesheet" href="assets/accounting_payments.css?v=20261124b">
    <link rel="stylesheet" href="assets/admin_tickets.css?v=2.1016.3">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main ap-page adt-page">
    <a class="adt-back" href="admin_tickets.php">&larr; Back to Admin Tickets</a>
    <div class="card ap-head adt-head">
        <div>
            <h1>ADL Branch Setup</h1>
            <p>Choose which branches each ADL reviews. Branch approval tickets go to the ADL who owns the branch. Moving a branch also moves its tickets that are still waiting for ADL.</p>
        </div>
    </div>

    <?php if ($success !== ""): ?><div class="adt-alert adt-alert-ok" role="status"><?= h($success) ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="adt-alert adt-alert-bad" role="alert"><?= h($error) ?></div><?php endif; ?>

    <?php if (!$ready): ?>
    <div class="card adt-empty"><h2>Admin Tickets is not set up yet</h2><p>Import the Admin Tickets migration first, then refresh this page.</p></div>
    <?php elseif ($loadError !== ""): ?>
    <div class="card adt-empty" role="alert"><h2>Something went wrong</h2><p><?= h($loadError) ?></p><a class="btn btn-light" href="adl_branch_setup.php">Try again</a></div>
    <?php elseif (!$adls): ?>
    <div class="card adt-empty"><h2>No ADL accounts yet</h2><p>Active ADL staff and managers appear here. Add or activate them in User Control first.</p></div>
    <?php elseif (!$branches): ?>
    <div class="card adt-empty"><h2>No branches found</h2><p>Branches come from active Retail accounts. Add a Retail account with a branch first.</p></div>
    <?php else: ?>
    <div class="card adt-card">
        <div class="adt-card-head"><h2>Unassigned branches</h2><span class="adt-muted"><?= count($unassigned) ?> of <?= count($branches) ?></span></div>
        <?php if (!$unassigned): ?>
        <p class="adt-muted">Every branch has an ADL.</p>
        <?php else: ?>
        <p class="adt-muted">These branches cannot send approval tickets until an ADL owns them.</p>
        <div class="adt-branches">
            <?php foreach ($unassigned as $b): ?><span class="adt-chip adt-st-rejected"><?= h($b) ?></span><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="adt-adl-grid">
        <?php foreach ($adls as $u): $uid = (int)$u["id"]; $mine = array_keys(array_filter($owner, fn($o) => $o === $uid)); ?>
        <form method="post" class="card adt-card">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_assignments">
            <input type="hidden" name="adl_user_id" value="<?= $uid ?>">
            <div class="adt-card-head">
                <div>
                    <h2><?= h($u["full_name"]) ?></h2>
                    <p class="adt-muted"><?= h($u["email"]) ?> &middot; <?= count($mine) ?> branch<?= count($mine) === 1 ? "" : "es" ?></p>
                </div>
                <?php if ($u["status"] !== "ACTIVE"): ?><span class="adt-chip adt-st-rejected">Inactive</span><?php endif; ?>
            </div>
            <?php if ($u["status"] !== "ACTIVE"): ?>
            <div class="adt-alert adt-alert-warn" role="alert">This ADL account is inactive. Its branches cannot send approval tickets. Move them to an active ADL.</div>
            <?php endif; ?>
            <fieldset class="adt-branches" style="border:0;padding:0">
                <legend class="adt-muted">Branches</legend>
                <?php foreach ($branches as $b): $o = $owner[$b] ?? 0; $p = $pending[$b] ?? 0; ?>
                <label class="adt-branch">
                    <input type="checkbox" name="branches[]" value="<?= h($b) ?>"<?= $o === $uid ? " checked" : "" ?>>
                    <?= h($b) ?>
                    <?php if ($o === $uid && isset($moved[$b])): ?><small>Moved from <?= h($moved[$b]) ?></small>
                    <?php elseif ($o && $o !== $uid): ?><small>Owned by <?= h($names[$o] ?? "another ADL") ?></small><?php endif; ?>
                    <?php if ($p > 0): ?><small class="adt-pend"><?= $p ?> pending</small><?php endif; ?>
                </label>
                <?php endforeach; ?>
            </fieldset>
            <div class="adt-actions"><button type="submit" class="btn btn-primary">Save branches</button></div>
        </form>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
