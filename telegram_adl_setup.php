<?php
/* PATCH 226: System Admin setup page for the dedicated ADL Telegram bot. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . '/helpers/admin_supplies.php';
require_once __DIR__ . '/helpers/telegram_adl.php';

ordesk_require_admin();
require_csrf_for_post();

function telegramSetupH($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function telegramSetupFlash($type, $message) {
    $_SESSION["telegram_setup_" . $type] = (string)$message;
}

function telegramSetupGetFlash($type) {
    $key = "telegram_setup_" . $type;
    $message = (string)($_SESSION[$key] ?? "");
    unset($_SESSION[$key]);
    return $message;
}

$config = telegramAdlConfig();
supply_ensure_schema($conn);
telegramAdlEnsureTables($conn);
$webhookUrl = telegramAdlExpectedWebhookUrl();

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $action = (string)($_POST["action"] ?? "");

    if ($action === "set_webhook") {
        if ((string)$config["bot_token"] === ""
            || (string)$config["webhook_secret"] === ""
            || (string)$config["action_secret"] === ""
            || $webhookUrl === "") {
            telegramSetupFlash("error", "Complete all required environment variables before setting the webhook.");
        } elseif (!preg_match('/^[A-Za-z0-9_-]{16,256}$/', (string)$config["webhook_secret"])) {
            telegramSetupFlash("error", "Webhook secret must be 16-256 characters using letters, numbers, underscore, or hyphen only.");
        } elseif (strlen((string)$config["action_secret"]) < 24) {
            telegramSetupFlash("error", "Action secret must be at least 24 characters long.");
        } elseif (stripos($webhookUrl, "https://") !== 0) {
            telegramSetupFlash("error", "The public ORDESK base URL must use HTTPS for Telegram webhook setup.");
        } else {
            $botCheck = telegramAdlApiRequest("getMe", []);
            $actualUsername = ltrim((string)($botCheck["result"]["username"] ?? ""), "@");
            $expectedUsername = ltrim((string)($config["bot_username"] ?? ""), "@");
            if (empty($botCheck["ok"])) {
                telegramSetupFlash("error", "Unable to verify the ADL bot token: " . (string)($botCheck["description"] ?? "Unknown error"));
            } elseif ($expectedUsername !== "" && strcasecmp($actualUsername, $expectedUsername) !== 0) {
                telegramSetupFlash("error", "The configured token belongs to @" . $actualUsername . ", not @" . $expectedUsername . ". Webhook registration was blocked.");
            } else {
                $response = telegramAdlEnsureWebhookReady($conn, true);

                if (!empty($response["ok"])) {
                    telegramSetupFlash("success", "ADL Telegram webhook was registered successfully for @" . $actualUsername . ".");
                } else {
                    telegramSetupFlash("error", "Telegram webhook setup failed: " . (string)($response["description"] ?? "Unknown error"));
                }
            }
        }

        header("Location: telegram_adl_setup.php");
        exit;
    }

    if ($action === "delete_webhook") {
        $response = telegramAdlApiRequest("deleteWebhook", ["drop_pending_updates" => false]);
        if (!empty($response["ok"])) {
            telegramSetupFlash("success", "Telegram webhook was removed.");
        } else {
            telegramSetupFlash("error", "Unable to remove webhook: " . (string)($response["description"] ?? "Unknown error"));
        }
        header("Location: telegram_adl_setup.php");
        exit;
    }

    if ($action === "test_bot") {
        $response = telegramAdlApiRequest("getMe", []);
        if (!empty($response["ok"])) {
            $username = ltrim((string)($response["result"]["username"] ?? ""), "@");
            $expectedUsername = ltrim((string)($config["bot_username"] ?? ""), "@");
            if ($expectedUsername !== "" && strcasecmp($username, $expectedUsername) !== 0) {
                telegramSetupFlash("error", "Bot token mismatch: connected to @" . $username . " instead of @" . $expectedUsername . ".");
            } else {
                telegramSetupFlash("success", "ADL bot connection is working" . ($username !== "" ? ": @" . $username : "."));
            }
        } else {
            telegramSetupFlash("error", "Bot connection failed: " . (string)($response["description"] ?? "Unknown error"));
        }
        header("Location: telegram_adl_setup.php");
        exit;
    }
}

$config = telegramAdlConfig();
$webhookUrl = telegramAdlExpectedWebhookUrl();
$webhookInfo = (string)$config["bot_token"] !== "" ? telegramAdlApiRequest("getWebhookInfo", []) : ["ok" => false];
$botInfo = (string)$config["bot_token"] !== "" ? telegramAdlApiRequest("getMe", []) : ["ok" => false];
$webhookResult = is_array($webhookInfo["result"] ?? null) ? $webhookInfo["result"] : [];
$registeredWebhookUrl = (string)($webhookResult["url"] ?? "");
$allowedUpdates = array_map('strval', (array)($webhookResult["allowed_updates"] ?? []));
$callbackReady = $webhookUrl !== ""
    && $registeredWebhookUrl !== ""
    && rtrim($registeredWebhookUrl, '/') === rtrim($webhookUrl, '/')
    && (empty($allowedUpdates) || in_array('callback_query', $allowedUpdates, true));
$success = telegramSetupGetFlash("success");
$error = telegramSetupGetFlash("error");

$linkedCount = 0;
$botEsc = mysqli_real_escape_string($conn, telegramAdlBotUsername());
$countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM telegram_adl_links WHERE status='ACTIVE' AND bot_username='{$botEsc}'");
if ($countResult) {
    $linkedCount = intval((mysqli_fetch_assoc($countResult)["total"] ?? 0));
}

$checks = [
    "ORDESK_ADL_TELEGRAM_BOT_TOKEN" => (string)$config["bot_token"] !== "",
    "ORDESK_ADL_TELEGRAM_BOT_USERNAME" => (string)$config["bot_username"] !== "" || !empty($botInfo["result"]["username"]),
    "ORDESK_ADL_TELEGRAM_WEBHOOK_SECRET" => (string)$config["webhook_secret"] !== "",
    "ORDESK_ADL_TELEGRAM_ACTION_SECRET" => (string)$config["action_secret"] !== "",
    "ORDESK_PUBLIC_BASE_URL" => (string)$config["public_base_url"] !== ""
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#075BCF">
    <title>Telegram ADL Setup | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif !important; }
        body { margin: 0; color: #17233c; background: linear-gradient(135deg, #f8fbff, #eef4ff); }
        .main { margin-left: 260px; padding: 28px; }
        .topbar, .card { background: #fff; border: 1px solid #e1e8f7; border-radius: 22px; box-shadow: 0 10px 30px rgba(0,0,0,.06); }
        .topbar { padding: 25px 28px; margin-bottom: 18px; }
        .topbar h1 { margin: 0; color: #244a95; font-size: 30px; }
        .topbar p { margin: 8px 0 0; color: #667085; font-weight: 600; line-height: 1.45; }
        .grid { display: grid; grid-template-columns: minmax(0, 1fr) 390px; gap: 18px; }
        .card { padding: 24px; margin-bottom: 18px; }
        .card h2 { margin: 0 0 10px; color: #244a95; font-size: 21px; }
        .message, .error { border-radius: 16px; padding: 14px 18px; margin-bottom: 16px; font-weight: 800; }
        .message { background: #e8f8ed; color: #147a32; border: 1px solid #bfe8ca; }
        .error { background: #ffe5e5; color: #b00020; border: 1px solid #ffcaca; }
        .check-list { display: grid; gap: 10px; }
        .check { display: flex; align-items: center; justify-content: space-between; gap: 16px; border: 1px solid #e1e8f7; background: #fbfdff; border-radius: 14px; padding: 13px; }
        .check code { color: #244a95; font-weight: 800; word-break: break-all; }
        .badge { border-radius: 999px; padding: 6px 10px; font-size: 11px; font-weight: 900; }
        .badge.good { background: #e8f8ed; color: #147a32; }
        .badge.bad { background: #ffe5e5; color: #b00020; }
        .info { display: grid; gap: 10px; }
        .info-item { border: 1px solid #e1e8f7; border-radius: 14px; background: #fbfdff; padding: 13px; }
        .info-item span { display: block; color: #667085; font-size: 11px; font-weight: 800; text-transform: uppercase; margin-bottom: 5px; }
        .info-item b, .info-item code { color: #244a95; word-break: break-all; }
        .btn { border: 0; border-radius: 12px; padding: 12px 16px; cursor: pointer; font-weight: 800; text-decoration: none; display: inline-flex; margin: 4px 6px 4px 0; }
        .btn-primary { background: linear-gradient(135deg, #2e5dbd, #244a95); color: #fff; }
        .btn-light { background: #eef3fb; color: #244a95; }
        .btn-danger { background: #c62828; color: #fff; }
        .note { background: #fff8e8; border: 1px solid #f1d28a; color: #765000; border-radius: 14px; padding: 14px; line-height: 1.5; font-weight: 600; }
        pre { white-space: pre-wrap; word-break: break-word; background: #0d1f3c; color: #dce8ff; padding: 16px; border-radius: 14px; overflow: auto; }
        form { display: inline; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
        @media (max-width: 760px) { .main { margin-left: 0; padding: 16px; } .topbar h1 { font-size: 25px; } .btn { width: 100%; margin-right: 0; justify-content: center; } }
    </style>
</head>
<body>
<?php include __DIR__ . "/sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <h1>Telegram ADL Setup</h1>
        <p>Configure @Adlocampos_bot, register its HTTPS webhook, and verify linked ADL users.</p>
    </div>

    <?php if ($success !== ""): ?><div class="message"><?php echo telegramSetupH($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="error"><?php echo telegramSetupH($error); ?></div><?php endif; ?>

    <div class="grid">
        <div>
            <div class="card">
                <h2>Environment Configuration</h2>
                <div class="check-list">
                    <?php foreach ($checks as $name => $ready): ?>
                        <div class="check">
                            <code><?php echo telegramSetupH($name); ?></code>
                            <span class="badge <?php echo $ready ? "good" : "bad"; ?>"><?php echo $ready ? "READY" : "MISSING"; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="note" style="margin-top:14px;">Store the bot token and secrets in server environment variables. Do not paste them into public PHP files or commit them to the project ZIP.</div>
                <pre>ORDESK_ADL_TELEGRAM_BOT_TOKEN=your_bot_token
ORDESK_ADL_TELEGRAM_BOT_USERNAME=Adlocampos_bot
ORDESK_ADL_TELEGRAM_WEBHOOK_SECRET=random_secret_for_telegram_header
ORDESK_ADL_TELEGRAM_ACTION_SECRET=separate_random_secret_for_buttons
ORDESK_PUBLIC_BASE_URL=https://yourdomain.com/monitoring_system</pre>
            </div>

            <div class="card">
                <h2>Webhook Actions</h2>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="test_bot">
                    <button type="submit" class="btn btn-light">Test Bot Connection</button>
                </form>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="set_webhook">
                    <button type="submit" class="btn btn-primary">Register / Refresh Webhook</button>
                </form>
                <form method="POST" onsubmit="return confirm('Remove the Telegram webhook? ADL Telegram approval actions will stop until it is registered again.');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_webhook">
                    <button type="submit" class="btn btn-danger">Remove Webhook</button>
                </form>
            </div>
        </div>

        <div>
            <div class="card">
                <h2>Current Status</h2>
                <div class="info">
                    <div class="info-item"><span>Bot</span><b><?php echo telegramSetupH(!empty($botInfo["result"]["username"]) ? "@" . $botInfo["result"]["username"] : "Not connected"); ?></b></div>
                    <div class="info-item"><span>Webhook URL</span><code><?php echo telegramSetupH($webhookUrl !== "" ? $webhookUrl : "Not configured"); ?></code></div>
                    <div class="info-item"><span>Telegram Webhook</span><b><?php echo telegramSetupH(!empty($webhookInfo["result"]["url"]) ? $webhookInfo["result"]["url"] : "Not registered"); ?></b></div>
                    <div class="info-item"><span>Approve / Decline Buttons</span><b style="color:<?php echo $callbackReady ? "#147a32" : "#b00020"; ?>;"><?php echo $callbackReady ? "READY" : "NEEDS WEBHOOK REFRESH"; ?></b></div>
                    <div class="info-item"><span>Pending Updates</span><b><?php echo intval($webhookInfo["result"]["pending_update_count"] ?? 0); ?></b></div>
                    <div class="info-item"><span>Last Webhook Error</span><b><?php echo telegramSetupH($webhookInfo["result"]["last_error_message"] ?? "None"); ?></b></div>
                    <div class="info-item"><span>Linked ADL Users</span><b><?php echo $linkedCount; ?></b></div>
                </div>
            </div>

            <div class="card">
                <h2>After Setup</h2>
                <p style="color:#667085;line-height:1.6;font-weight:600;">Each ADL user opens <b>ADL Telegram Link</b>, generates a one-time code, and links their private Telegram account. New Branch supply requests will then arrive with Approve and Decline actions.</p>
            </div>
        </div>
    </div>
</div>
</body>
</html>
