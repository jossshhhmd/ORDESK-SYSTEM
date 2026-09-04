<?php
/* PATCH 184: PMMD Telegram account linking page */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/telegram_pmmd.php";

ordesk_require_login();
if (!ordesk_is_pmmd_team()) {
    ordesk_forbidden("Only active PMMD users can link a Telegram account.");
}

require_csrf_for_post();

function telegramLinkH($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function telegramLinkFlash($type, $message) {
    $_SESSION["telegram_pmmd_" . $type] = (string)$message;
}

function telegramLinkGetFlash($type) {
    $key = "telegram_pmmd_" . $type;
    $message = (string)($_SESSION[$key] ?? "");
    unset($_SESSION[$key]);
    return $message;
}

$userId = intval($_SESSION["user_id"] ?? 0);
$config = telegramPmmdConfig();
telegramPmmdEnsureTables($conn);

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $action = (string)($_POST["action"] ?? "");

    if ($action === "generate_code") {
        $result = telegramPmmdGenerateLinkCode($conn, $userId, 15);
        if (!empty($result["ok"])) {
            $_SESSION["telegram_pmmd_active_code"] = (string)$result["code"];
            $_SESSION["telegram_pmmd_active_code_expires"] = (string)$result["expires_at"];
            telegramLinkFlash("success", "A one-time Telegram link code was created. It expires in 15 minutes.");
        } else {
            telegramLinkFlash("error", (string)($result["message"] ?? "Unable to create Telegram link code."));
        }
        header("Location: telegram_pmmd_link.php");
        exit;
    }

    if ($action === "unlink") {
        if (telegramPmmdUnlinkUser($conn, $userId)) {
            unset($_SESSION["telegram_pmmd_active_code"], $_SESSION["telegram_pmmd_active_code_expires"]);
            telegramLinkFlash("success", "Telegram was disconnected from this ORDESK PMMD account.");
        } else {
            telegramLinkFlash("error", "Unable to disconnect Telegram.");
        }
        header("Location: telegram_pmmd_link.php");
        exit;
    }

    if ($action === "send_test") {
        $link = telegramPmmdGetLinkByUserId($conn, $userId);
        if (!$link) {
            telegramLinkFlash("error", "Link Telegram first before sending a test message.");
        } else {
            $response = telegramPmmdSendText(
                intval($link["chat_id"]),
                "<b>ORDESK PMMD Test</b>\n\nYour Telegram account is connected and ready for pouch pickup notifications."
            );
            if (!empty($response["ok"])) {
                telegramLinkFlash("success", "Test message sent to Telegram.");
            } else {
                telegramLinkFlash("error", "Telegram test failed: " . (string)($response["description"] ?? "Unknown error"));
            }
        }
        header("Location: telegram_pmmd_link.php");
        exit;
    }
}

$link = telegramPmmdGetLinkByUserId($conn, $userId);
$success = telegramLinkGetFlash("success");
$error = telegramLinkGetFlash("error");
$activeCode = trim((string)($_SESSION["telegram_pmmd_active_code"] ?? ""));
$activeCodeExpires = trim((string)($_SESSION["telegram_pmmd_active_code_expires"] ?? ""));
if ($activeCodeExpires !== "" && strtotime($activeCodeExpires) < time()) {
    $activeCode = "";
    unset($_SESSION["telegram_pmmd_active_code"], $_SESSION["telegram_pmmd_active_code_expires"]);
}

$botUsername = telegramPmmdBotUsername();
$deepLink = ($botUsername !== "" && $activeCode !== "")
    ? "https://t.me/" . rawurlencode($botUsername) . "?start=" . rawurlencode($activeCode)
    : "";
$configReady = (string)$config["bot_token"] !== ""
    && (string)$config["webhook_secret"] !== ""
    && (string)$config["action_secret"] !== ""
    && (string)$config["public_base_url"] !== "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#075BCF">
    <title>PMMD Telegram Link | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif !important; }
        body { margin: 0; color: #17233c; background: linear-gradient(135deg, #f8fbff, #eef4ff); }
        .main { margin-left: 260px; padding: 28px; }
        .topbar, .card { background: #fff; border: 1px solid #e1e8f7; border-radius: 22px; box-shadow: 0 10px 30px rgba(0,0,0,.06); }
        .topbar { padding: 25px 28px; margin-bottom: 18px; }
        .topbar h1 { margin: 0; color: #244a95; font-size: 30px; }
        .topbar p { margin: 8px 0 0; color: #667085; font-weight: 600; line-height: 1.45; }
        .grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 18px; }
        .card { padding: 24px; margin-bottom: 18px; }
        .card h2 { margin: 0 0 8px; color: #244a95; font-size: 21px; }
        .card p { color: #667085; font-weight: 600; line-height: 1.5; }
        .status { border-radius: 16px; padding: 15px; font-weight: 800; margin-bottom: 16px; }
        .status.good { background: #e8f8ed; color: #147a32; border: 1px solid #bfe8ca; }
        .status.warn { background: #fff7df; color: #8a5a00; border: 1px solid #f3d58b; }
        .message, .error { border-radius: 16px; padding: 14px 18px; margin-bottom: 16px; font-weight: 800; }
        .message { background: #e8f8ed; color: #147a32; border: 1px solid #bfe8ca; }
        .error { background: #ffe5e5; color: #b00020; border: 1px solid #ffcaca; }
        .code { display: block; padding: 18px; margin: 14px 0; text-align: center; border: 2px dashed #8da9df; border-radius: 16px; background: #f7faff; color: #173d86; font-size: 28px; font-weight: 900; letter-spacing: 4px; user-select: all; }
        .btn { border: 0; border-radius: 12px; padding: 12px 16px; cursor: pointer; font-weight: 800; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; margin: 4px 6px 4px 0; }
        .btn-primary { background: linear-gradient(135deg, #2e5dbd, #244a95); color: #fff; }
        .btn-success { background: #16833c; color: #fff; }
        .btn-light { background: #eef3fb; color: #244a95; }
        .btn-danger { background: #c62828; color: #fff; }
        .steps { margin: 12px 0 0; padding-left: 22px; color: #475467; font-weight: 600; line-height: 1.7; }
        .info { display: grid; gap: 10px; }
        .info-item { border: 1px solid #e1e8f7; border-radius: 14px; background: #fbfdff; padding: 13px; }
        .info-item span { display: block; color: #667085; font-size: 11px; font-weight: 800; text-transform: uppercase; margin-bottom: 4px; }
        .info-item b { color: #244a95; word-break: break-word; }
        .small { color: #667085; font-size: 13px; line-height: 1.5; }
        form { display: inline; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
        @media (max-width: 760px) { .main { margin-left: 0; padding: 16px; } .topbar h1 { font-size: 25px; } .code { font-size: 22px; letter-spacing: 2px; } .btn { width: 100%; margin-right: 0; } }
    </style>
</head>
<body>
<?php include __DIR__ . "/sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <h1>PMMD Telegram Link</h1>
        <p>Connect your Telegram account so you can start In Transit and mark Handed Over directly from the bot.</p>
    </div>

    <?php if ($success !== ""): ?><div class="message"><?php echo telegramLinkH($success); ?></div><?php endif; ?>
    <?php if ($error !== ""): ?><div class="error"><?php echo telegramLinkH($error); ?></div><?php endif; ?>

    <div class="grid">
        <div>
            <div class="card">
                <h2>Connection Status</h2>
                <?php if ($link): ?>
                    <div class="status good">Telegram is linked and active.</div>
                    <div class="info">
                        <div class="info-item"><span>Telegram Name</span><b><?php echo telegramLinkH($link["telegram_first_name"] ?: "-"); ?></b></div>
                        <div class="info-item"><span>Telegram Username</span><b><?php echo telegramLinkH($link["telegram_username"] !== "" ? "@" . $link["telegram_username"] : "No username"); ?></b></div>
                        <div class="info-item"><span>Linked At</span><b><?php echo telegramLinkH($link["linked_at"] ?? "-"); ?></b></div>
                    </div>
                    <div style="margin-top:16px;">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="send_test">
                            <button class="btn btn-success" type="submit">Send Test Message</button>
                        </form>
                        <form method="POST" onsubmit="return confirm('Disconnect Telegram from this PMMD account?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="unlink">
                            <button class="btn btn-danger" type="submit">Disconnect Telegram</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="status warn">Telegram is not linked yet.</div>
                    <?php if (!$configReady): ?>
                        <div class="error">Telegram server configuration is incomplete. Ask the System Admin to open the Telegram PMMD Setup page.</div>
                    <?php endif; ?>

                    <?php if ($activeCode !== ""): ?>
                        <p>Use this one-time code before it expires:</p>
                        <span class="code"><?php echo telegramLinkH($activeCode); ?></span>
                        <p class="small">Expires: <?php echo telegramLinkH($activeCodeExpires); ?></p>
                        <?php if ($deepLink !== ""): ?>
                            <a class="btn btn-primary" href="<?php echo telegramLinkH($deepLink); ?>" target="_blank" rel="noopener">Open Telegram and Link</a>
                        <?php endif; ?>
                        <p class="small">Manual option: open the ORDESK bot and send <b>/link <?php echo telegramLinkH($activeCode); ?></b>.</p>
                    <?php else: ?>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="generate_code">
                            <button class="btn btn-primary" type="submit" <?php echo !$configReady ? "disabled" : ""; ?>>Generate Telegram Link Code</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Telegram PMMD Flow</h2>
                <ol class="steps">
                    <li>A new pouch appears in Telegram as <b>For Pickup</b>.</li>
                    <li>Tap <b>Picked Up — Start In Transit</b>. The ORDESK 72-hour timer starts once.</li>
                    <li>At the destination, tap <b>Handed Over / Dropped Off</b>.</li>
                    <li>The destination still completes the pouch through ORDESK Receive Pouch with receiver proof.</li>
                </ol>
            </div>
        </div>

        <div>
            <div class="card">
                <h2>Security</h2>
                <p>Only this linked Telegram account can perform actions under your PMMD user ID.</p>
                <div class="info">
                    <div class="info-item"><span>ORDESK User</span><b><?php echo telegramLinkH($_SESSION["full_name"] ?? "-"); ?></b></div>
                    <div class="info-item"><span>Email</span><b><?php echo telegramLinkH($_SESSION["email"] ?? "-"); ?></b></div>
                    <div class="info-item"><span>Department</span><b><?php echo telegramLinkH($_SESSION["department"] ?? "PMMD"); ?></b></div>
                    <div class="info-item"><span>Bot</span><b><?php echo telegramLinkH($botUsername !== "" ? "@" . $botUsername : "Not configured"); ?></b></div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
