<?php
/* PATCH 226: PMMD-only Telegram webhook; ADL now uses its own bot. */
require_once __DIR__ . "/helpers/bootstrap.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/telegram_pmmd.php";

date_default_timezone_set("Asia/Manila");
header("Content-Type: application/json; charset=UTF-8");

if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "message" => "POST only"]);
    exit;
}

$config = telegramPmmdConfig();
$expectedSecret = (string)$config["webhook_secret"];
$providedSecret = trim((string)($_SERVER["HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN"] ?? ""));

if ($expectedSecret === "" || $providedSecret === "" || !hash_equals($expectedSecret, $providedSecret)) {
    http_response_code(403);
    echo json_encode(["ok" => false, "message" => "Invalid webhook secret"]);
    exit;
}

if ((string)$config["bot_token"] === "" || (string)$config["action_secret"] === "") {
    http_response_code(503);
    echo json_encode(["ok" => false, "message" => "Telegram PMMD is not fully configured"]);
    exit;
}

if (!telegramPmmdEnsureTables($conn) || !pmmdDeliveryEnsurePouchColumns($conn)) {
    http_response_code(500);
    echo json_encode(["ok" => false, "message" => "Telegram PMMD database setup failed"]);
    exit;
}

$raw = file_get_contents("php://input");
$update = json_decode((string)$raw, true);
if (!is_array($update)) {
    http_response_code(400);
    echo json_encode(["ok" => false, "message" => "Invalid Telegram update"]);
    exit;
}

function telegramPmmdWebhookSendHelp($chatId) {
    $text = "<b>ORDESK PMMD Bot</b>\n\n"
        . "Use the Telegram Link page inside ORDESK to connect your PMMD account.\n\n"
        . "Commands:\n"
        . "/status — check linked ORDESK account\n"
        . "/unlink — disconnect this Telegram account\n"
        . "/help — show this guide";
    telegramPmmdSendText($chatId, $text);
}

function telegramPmmdWebhookSendPendingPouches($conn, $link) {
    $result = mysqli_query(
        $conn,
        "SELECT id
         FROM pouches
         WHERE status IN ('FOR_PMMD_PICKUP','IN_TRANSIT','HANDED_OVER')
         ORDER BY updated_at DESC, id DESC
         LIMIT 20"
    );

    if (!$result) {
        return 0;
    }

    $sent = 0;
    while ($row = mysqli_fetch_assoc($result)) {
        $response = telegramPmmdSendOrEditPouchMessage($conn, intval($row["id"]), $link, 0);
        if (!empty($response["ok"])) {
            $sent++;
        }
    }

    return $sent;
}

$message = $update["message"] ?? null;
if (is_array($message)) {
    $chat = $message["chat"] ?? [];
    $from = $message["from"] ?? [];
    $chatId = intval($chat["id"] ?? 0);
    $text = trim((string)($message["text"] ?? ""));

    if ($chatId !== 0 && $text !== "") {
        if (preg_match('/^\/(?:start|link)(?:@\w+)?(?:\s+([A-Za-z0-9_-]+))?$/i', $text, $matches)) {
            $code = strtoupper(trim((string)($matches[1] ?? "")));
            if ($code === "") {
                telegramPmmdWebhookSendHelp($chatId);
            } else {
                $linkResult = telegramPmmdUseLinkCode($conn, $code, $from, $chat);
                if (!empty($linkResult["ok"])) {
                    telegramPmmdSendText(
                        $chatId,
                        "<b>Telegram Linked</b>\n\n"
                            . telegramPmmdHtml($linkResult["message"])
                            . "\n\nNew pouch pickup alerts and one-tap PMMD actions will appear here."
                    );

                    $link = telegramPmmdGetLinkByTelegramUser($conn, intval($from["id"] ?? 0));
                    if ($link) {
                        telegramPmmdWebhookSendPendingPouches($conn, $link);
                    }
                } else {
                    telegramPmmdSendText($chatId, "<b>Link Failed</b>\n\n" . telegramPmmdHtml($linkResult["message"] ?? "Unable to link account."));
                }
            }
        } elseif (preg_match('/^\/status(?:@\w+)?$/i', $text)) {
            $link = telegramPmmdGetLinkByTelegramUser($conn, intval($from["id"] ?? 0));
            if ($link) {
                telegramPmmdSendText(
                    $chatId,
                    "<b>ORDESK Link Active</b>\n\n"
                        . "User: " . telegramPmmdHtml($link["full_name"] ?? "-") . "\n"
                        . "Email: " . telegramPmmdHtml($link["email"] ?? "-") . "\n"
                        . "Department: " . telegramPmmdHtml($link["department"] ?? "PMMD")
                );
            } else {
                telegramPmmdSendText($chatId, "This Telegram account is not linked to an active ORDESK PMMD user.");
            }
        } elseif (preg_match('/^\/unlink(?:@\w+)?$/i', $text)) {
            $link = telegramPmmdGetLinkByTelegramUser($conn, intval($from["id"] ?? 0));
            if ($link && telegramPmmdUnlinkUser($conn, intval($link["user_id"] ?? 0))) {
                telegramPmmdSendText($chatId, "Telegram has been disconnected from your ORDESK PMMD account.");
            } else {
                telegramPmmdSendText($chatId, "No active ORDESK PMMD link was found.");
            }
        } elseif (preg_match('/^\/help(?:@\w+)?$/i', $text)) {
            telegramPmmdWebhookSendHelp($chatId);
        }
    }

    echo json_encode(["ok" => true]);
    exit;
}

$callback = $update["callback_query"] ?? null;
if (is_array($callback)) {
    $callbackId = (string)($callback["id"] ?? "");
    $from = $callback["from"] ?? [];
    $telegramUserId = intval($from["id"] ?? 0);
    $callbackData = (string)($callback["data"] ?? "");

    $verified = telegramPmmdVerifyCallbackData($callbackData);
    if (!$verified) {
        telegramPmmdAnswerCallback($callbackId, "Invalid or expired ORDESK action.", true);
        echo json_encode(["ok" => true]);
        exit;
    }

    $link = telegramPmmdGetLinkByTelegramUser($conn, $telegramUserId);
    if (!$link) {
        telegramPmmdAnswerCallback($callbackId, "Link your active PMMD account in ORDESK first.", true);
        echo json_encode(["ok" => true]);
        exit;
    }

    $pouchId = intval($verified["pouch_id"]);
    $actorUserId = intval($link["user_id"]);
    $actualActionAt = date("Y-m-d H:i:s");

    if ($verified["action"] === "pickup") {
        $actionResult = pmmdDeliveryStartTransit($conn, $pouchId, $actorUserId, $actualActionAt, "TELEGRAM");
    } else {
        $actionResult = pmmdDeliveryHandOver($conn, $pouchId, $actorUserId, $actualActionAt, "TELEGRAM");
    }

    telegramPmmdAnswerCallback(
        $callbackId,
        (string)($actionResult["message"] ?? "ORDESK action processed."),
        empty($actionResult["ok"])
    );

    if (!empty($actionResult["ok"])) {
        telegramPmmdRefreshPouchMessages($conn, $pouchId);
    }

    echo json_encode(["ok" => true]);
    exit;
}

echo json_encode(["ok" => true]);
?>
