<?php
/* PATCH 357: Custom-access users are not forced into legacy role redirects. */
/* PATCH 341: System Support notification labeling. */
/* PATCH 222: System-wide live Notification Center. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/live_notifications.php";

if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$hasCustomModuleAccess = function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access();
if (!$hasCustomModuleAccess && function_exists("ordesk_is_stock_report_viewer") && ordesk_is_stock_report_viewer()) {
    header("Location: reports.php?type=jobs");
    exit;
}

$branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper(trim((string)($_SESSION["branch"] ?? "")));
if (!$hasCustomModuleAccess && strtoupper((string)($_SESSION["role"] ?? "")) === "RETAIL" && $branch === "SWASIA") {
    header("Location: jobs_ticketing.php?mode=my_jobs");
    exit;
}

function notif_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function notif_module_label($module) {
    $labels = [
        "JOBS" => "Jobs",
        "PERMIT_FILES" => "Administrative Documents",
        "POUCH" => "Pouch Delivery",
        "SUPPLIES" => "Office Supplies",
        "DISPLAY" => "Display Assets",
        "BILLING" => "Billing Ticketing",
        "CARD" => "Sales Payment Approval",
        "HR" => "HR Requests",
        "HR_INVENTORY" => "HR Inventory",
        "CREATIVES" => "Marketing Materials",
        "CREATIVE_MATERIALS" => "Creative Materials",
        "AUDIT" => "Audit Findings",
        "AUDIT_ADJUSTMENTS" => "Audit Adjustments",
        "SYSTEM_SUPPORT" => "System Support",
    ];
    return $labels[strtoupper((string)$module)] ?? ucwords(strtolower(str_replace("_", " ", (string)$module)));
}

$snapshot = ordesk_collect_live_notifications($conn, 160);
if (function_exists("ordesk_filter_notification_snapshot_for_access")) {
    $snapshot = ordesk_filter_notification_snapshot_for_access($snapshot);
}
$items = $snapshot["items"] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notification Center | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#102a43;font-family:Inter,Arial,sans-serif}.notif-main{margin-left:260px;min-height:100vh;padding:28px}.notif-wrap{max-width:1180px;margin:0 auto}.notif-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px}.notif-title{margin:0;font-size:28px;line-height:1.2}.notif-sub{margin:7px 0 0;color:#627d98;font-size:14px}.notif-live{display:inline-flex;align-items:center;gap:7px;background:#e6fffa;color:#236b62;border:1px solid #9ae6b4;border-radius:999px;padding:8px 12px;font-size:12px;font-weight:800}.notif-live:before{content:"";width:8px;height:8px;border-radius:50%;background:#2f855a}.notif-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin-bottom:18px}.notif-stat{background:#fff;border:1px solid #e1eaf2;border-radius:15px;padding:17px 18px;box-shadow:0 7px 20px rgba(15,42,68,.05)}.notif-stat-label{color:#627d98;font-size:12px;font-weight:700}.notif-stat-value{margin-top:5px;color:#102a43;font-size:25px;font-weight:900}.notif-toolbar{display:flex;align-items:center;gap:9px;background:#fff;border:1px solid #e1eaf2;border-radius:15px;padding:11px 12px;margin-bottom:13px}.notif-filter{border:1px solid #d9e2ec;background:#fff;color:#486581;border-radius:9px;padding:8px 12px;font-size:12px;font-weight:800;cursor:pointer}.notif-filter.is-active{background:#173f5f;color:#fff;border-color:#173f5f}.notif-auto{margin-left:auto;color:#829ab1;font-size:11px}.notif-list{display:grid;gap:10px}.notif-card{display:grid;grid-template-columns:1fr auto;gap:16px;background:#fff;border:1px solid #e1eaf2;border-radius:15px;padding:16px 17px;text-decoration:none;color:inherit;box-shadow:0 5px 16px rgba(15,42,68,.045);transition:transform .15s ease,border-color .15s ease}.notif-card:hover{transform:translateY(-1px);border-color:#9fb3c8}.notif-card.is-unread{border-left:5px solid #2b6cb0}.notif-card-top{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.notif-module{display:inline-flex;border-radius:999px;background:#edf2f7;color:#486581;padding:4px 8px;font-size:10px;font-weight:900}.notif-action-pill{display:inline-flex;border-radius:999px;background:#fff4e5;color:#9c4221;padding:4px 8px;font-size:10px;font-weight:900}.notif-time{color:#829ab1;font-size:11px}.notif-card-title{margin-top:8px;font-size:15px;font-weight:900}.notif-card-message{margin-top:4px;color:#526d82;font-size:13px;line-height:1.45}.notif-ref{margin-top:6px;color:#829ab1;font-size:11px}.notif-open{align-self:center;background:#edf7ff;color:#1f5f99;border-radius:10px;padding:9px 12px;font-size:12px;font-weight:900;white-space:nowrap}.notif-empty{background:#fff;border:1px solid #e1eaf2;border-radius:15px;padding:42px 20px;text-align:center;color:#829ab1}.notif-card[hidden]{display:none}@media(max-width:860px){.notif-main{margin-left:0;padding:74px 14px 20px}.notif-head{display:block}.notif-live{margin-top:12px}.notif-stats{grid-template-columns:1fr}.notif-card{grid-template-columns:1fr}.notif-open{justify-self:start}.notif-toolbar{flex-wrap:wrap}.notif-auto{width:100%;margin-left:0}}
    </style>
</head>
<body>
<?php include __DIR__ . "/sidebar.php"; ?>
<main class="notif-main" data-notification-center>
    <div class="notif-wrap">
        <header class="notif-head">
            <div><h1 class="notif-title">Notification Center</h1><p class="notif-sub">All transactions that need your action, plus important recent updates.</p></div>
            <span class="notif-live">Live updates enabled</span>
        </header>

        <p class="notif-sub" data-center-feedback-unavailable role="status" <?php echo empty($snapshot['feedback_unavailable'])?'hidden':''; ?>>Installation feedback notifications are temporarily unavailable. Other updates remain visible.</p>

        <section class="notif-stats" aria-label="Notification summary">
            <article class="notif-stat"><div class="notif-stat-label">Needs Action</div><div class="notif-stat-value" data-center-actionable><?php echo !empty($snapshot["feedback_unavailable"])?'Unavailable':intval($snapshot["actionable_count"] ?? 0); ?></div></article>
            <article class="notif-stat"><div class="notif-stat-label">Unread</div><div class="notif-stat-value" data-center-unread><?php echo !empty($snapshot["feedback_unavailable"])?'Unavailable':intval($snapshot["unread_count"] ?? 0); ?></div></article>
            <article class="notif-stat"><div class="notif-stat-label">Active Modules</div><div class="notif-stat-value" data-center-modules><?php echo !empty($snapshot["feedback_unavailable"])?'Unavailable':count($snapshot["module_counts"] ?? []); ?></div></article>
        </section>

        <div class="notif-toolbar">
            <button type="button" class="notif-filter is-active" data-center-filter="all">All</button>
            <button type="button" class="notif-filter" data-center-filter="actionable">Needs Action</button>
            <button type="button" class="notif-filter" data-center-filter="updates">Recent Updates</button>
            <span class="notif-auto">Automatically refreshes while this page is open.</span>
        </div>

        <section class="notif-list" data-center-list>
            <?php if (!$items): ?>
                <div class="notif-empty"><?php echo !empty($snapshot["feedback_unavailable"])?'Installation feedback notifications are temporarily unavailable.':'No notification needs your attention.'; ?></div>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <a class="notif-card<?php echo empty($item["is_read"]) ? " is-unread" : ""; ?>" href="<?php echo notif_h($item["url"]); ?>" data-center-event-key="<?php echo notif_h($item["event_key"]); ?>" data-center-kind="<?php echo !empty($item["actionable"]) ? "actionable" : "update"; ?>">
                        <div>
                            <div class="notif-card-top"><span class="notif-module"><?php echo notif_h(notif_module_label($item["module"])); ?></span><?php if (!empty($item["actionable"])): ?><span class="notif-action-pill">Needs Action</span><?php endif; ?><span class="notif-time"><?php echo notif_h(date("M d, Y · h:i A", strtotime((string)$item["updated_at"]))); ?></span></div>
                            <div class="notif-card-title"><?php echo notif_h($item["title"]); ?></div>
                            <div class="notif-card-message"><?php echo notif_h($item["message"]); ?></div>
                            <?php if (!empty($item["reference"])): ?><div class="notif-ref"><?php echo notif_h($item["reference"]); ?></div><?php endif; ?>
                        </div>
                        <span class="notif-open"><?php echo notif_h($item["action_label"] ?: "Open"); ?> →</span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<!-- patch-v2.699 -->
</body>
</html>
