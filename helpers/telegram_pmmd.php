<?php
/* PATCH 184: Telegram integration for PMMD pouch pickup and handover */

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/pmmd_delivery.php";

if (!function_exists("telegramPmmdConfig")) {
    function telegramPmmdConfig() {
        $baseUrl = rtrim((string)ordesk_env("ORDESK_PUBLIC_BASE_URL", ""), "/");
        $botUsername = ltrim(trim((string)ordesk_env("ORDESK_TELEGRAM_BOT_USERNAME", "")), "@");

        return [
            "bot_token" => trim((string)ordesk_env("ORDESK_TELEGRAM_BOT_TOKEN", "")),
            "bot_username" => $botUsername,
            "webhook_secret" => trim((string)ordesk_env("ORDESK_TELEGRAM_WEBHOOK_SECRET", "")),
            "action_secret" => trim((string)ordesk_env("ORDESK_TELEGRAM_ACTION_SECRET", "")),
            "public_base_url" => $baseUrl
        ];
    }
}

if (!function_exists("telegramPmmdEnsureTables")) {
    function telegramPmmdEnsureTables($conn) {
        if (!$conn) {
            return false;
        }

        $queries = [
            "CREATE TABLE IF NOT EXISTS telegram_pmmd_links (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                telegram_username VARCHAR(100) NULL,
                telegram_first_name VARCHAR(150) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
                linked_at DATETIME NOT NULL,
                last_seen_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_pmmd_user (user_id),
                UNIQUE KEY uniq_telegram_pmmd_telegram_user (telegram_user_id),
                INDEX idx_telegram_pmmd_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_pmmd_link_codes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                code_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_pmmd_code_hash (code_hash),
                INDEX idx_telegram_pmmd_link_user (user_id),
                INDEX idx_telegram_pmmd_link_expiry (expires_at, used_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_pmmd_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                pouch_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                message_id BIGINT NOT NULL,
                last_status VARCHAR(40) NULL,
                sent_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uniq_telegram_pmmd_pouch_chat (pouch_id, chat_id),
                INDEX idx_telegram_pmmd_message_pouch (pouch_id),
                INDEX idx_telegram_pmmd_message_user (telegram_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];

        foreach ($queries as $sql) {
            if (!mysqli_query($conn, $sql)) {
                error_log("ORDESK Telegram PMMD table setup failed: " . mysqli_error($conn));
                return false;
            }
        }

        return true;
    }
}

if (!function_exists("telegramPmmdApiRequest")) {
    function telegramPmmdApiRequest($method, $payload = []) {
        $config = telegramPmmdConfig();
        $token = (string)$config["bot_token"];

        if ($token === "") {
            return ["ok" => false, "description" => "Telegram bot token is not configured."];
        }

        $method = preg_replace('/[^A-Za-z0-9_]/', '', (string)$method);
        if ($method === "") {
            return ["ok" => false, "description" => "Invalid Telegram API method."];
        }

        $url = "https://api.telegram.org/bot" . $token . "/" . $method;
        $jsonPayload = json_encode((array)$payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) {
            return ["ok" => false, "description" => "Unable to encode Telegram API request."];
        }

        $responseBody = false;
        $httpCode = 0;

        if (function_exists("curl_init")) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
                CURLOPT_POSTFIELDS => $jsonPayload
            ]);
            $responseBody = curl_exec($ch);
            $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($responseBody === false) {
                return ["ok" => false, "description" => "Telegram connection failed: " . $curlError];
            }
        } else {
            $context = stream_context_create([
                "http" => [
                    "method" => "POST",
                    "header" => "Content-Type: application/json\r\n",
                    "content" => $jsonPayload,
                    "timeout" => 15,
                    "ignore_errors" => true
                ]
            ]);
            $responseBody = @file_get_contents($url, false, $context);
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $headerLine) {
                    if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) {
                        $httpCode = intval($matches[1]);
                        break;
                    }
                }
            }

            if ($responseBody === false) {
                return ["ok" => false, "description" => "Telegram connection failed. Enable PHP cURL or allow HTTPS requests."];
            }
        }

        $decoded = json_decode((string)$responseBody, true);
        if (!is_array($decoded)) {
            return ["ok" => false, "description" => "Invalid response from Telegram.", "http_code" => $httpCode];
        }

        $decoded["http_code"] = $httpCode;
        return $decoded;
    }
}

if (!function_exists("telegramPmmdHtml")) {
    function telegramPmmdHtml($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    }
}

if (!function_exists("telegramPmmdActionSignature")) {
    function telegramPmmdActionSignature($action, $pouchId) {
        $config = telegramPmmdConfig();
        $secret = (string)$config["action_secret"];
        if ($secret === "") {
            return "";
        }

        $payload = strtolower(trim((string)$action)) . ":" . intval($pouchId);
        return substr(hash_hmac("sha256", $payload, $secret), 0, 16);
    }
}

if (!function_exists("telegramPmmdBuildCallbackData")) {
    function telegramPmmdBuildCallbackData($action, $pouchId) {
        $shortAction = strtolower(trim((string)$action)) === "handover" ? "ho" : "pk";
        $signature = telegramPmmdActionSignature($shortAction, $pouchId);
        if ($signature === "") {
            return "";
        }

        return $shortAction . ":" . intval($pouchId) . ":" . $signature;
    }
}

if (!function_exists("telegramPmmdVerifyCallbackData")) {
    function telegramPmmdVerifyCallbackData($data) {
        $data = trim((string)$data);
        if (!preg_match('/^(pk|ho):(\d+):([a-f0-9]{16})$/', $data, $matches)) {
            return null;
        }

        $action = $matches[1];
        $pouchId = intval($matches[2]);
        $provided = $matches[3];
        $expected = telegramPmmdActionSignature($action, $pouchId);

        if ($expected === "" || !hash_equals($expected, $provided)) {
            return null;
        }

        return [
            "action" => $action === "ho" ? "handover" : "pickup",
            "pouch_id" => $pouchId
        ];
    }
}

if (!function_exists("telegramPmmdGenerateLinkCode")) {
    function telegramPmmdGenerateLinkCode($conn, $userId, $ttlMinutes = 15) {
        if (!telegramPmmdEnsureTables($conn)) {
            return ["ok" => false, "message" => "Telegram linking tables could not be prepared."];
        }

        $actor = pmmdDeliveryLoadActor($conn, $userId);
        if (!$actor) {
            return ["ok" => false, "message" => "Only an active PMMD account can link Telegram."];
        }

        $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        $code = "";
        for ($i = 0; $i < 10; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        $codeHash = hash("sha256", $code);
        $expiresAt = date("Y-m-d H:i:s", time() + (max(5, intval($ttlMinutes)) * 60));
        $userId = intval($userId);

        mysqli_query(
            $conn,
            "UPDATE telegram_pmmd_link_codes
             SET used_at = NOW()
             WHERE user_id = " . $userId . "
               AND used_at IS NULL"
        );

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO telegram_pmmd_link_codes (user_id, code_hash, expires_at)
             VALUES (?, ?, ?)"
        );
        if (!$stmt) {
            return ["ok" => false, "message" => "Unable to prepare Telegram link code."];
        }

        mysqli_stmt_bind_param($stmt, "iss", $userId, $codeHash, $expiresAt);
        if (!mysqli_stmt_execute($stmt)) {
            return ["ok" => false, "message" => "Unable to create Telegram link code."];
        }

        return ["ok" => true, "code" => $code, "expires_at" => $expiresAt];
    }
}

if (!function_exists("telegramPmmdUseLinkCode")) {
    function telegramPmmdUseLinkCode($conn, $code, $telegramUser, $chat) {
        if (!telegramPmmdEnsureTables($conn)) {
            return ["ok" => false, "message" => "Telegram linking is not available."];
        }

        $code = strtoupper(trim((string)$code));
        if (!preg_match('/^[A-Z2-9]{10}$/', $code)) {
            return ["ok" => false, "message" => "Invalid or expired ORDESK link code."];
        }

        $chatType = strtolower(trim((string)($chat["type"] ?? "")));
        if ($chatType !== "private") {
            return ["ok" => false, "message" => "Please link your ORDESK account in a private chat with the bot."];
        }

        $telegramUserId = intval($telegramUser["id"] ?? 0);
        $chatId = intval($chat["id"] ?? 0);
        if ($telegramUserId <= 0 || $chatId === 0) {
            return ["ok" => false, "message" => "Telegram account information is missing."];
        }

        $codeHash = hash("sha256", $code);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT user_id
             FROM telegram_pmmd_link_codes
             WHERE code_hash = ?
               AND used_at IS NULL
               AND expires_at >= NOW()
             LIMIT 1"
        );
        if (!$stmt) {
            return ["ok" => false, "message" => "Unable to verify ORDESK link code."];
        }

        mysqli_stmt_bind_param($stmt, "s", $codeHash);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $codeRow = $result ? mysqli_fetch_assoc($result) : null;
        if (!$codeRow) {
            return ["ok" => false, "message" => "Invalid or expired ORDESK link code."];
        }

        $userId = intval($codeRow["user_id"]);
        $actor = pmmdDeliveryLoadActor($conn, $userId);
        if (!$actor) {
            return ["ok" => false, "message" => "The ORDESK PMMD account is inactive or no longer authorized."];
        }

        $check = mysqli_prepare(
            $conn,
            "SELECT user_id
             FROM telegram_pmmd_links
             WHERE telegram_user_id = ?
             LIMIT 1"
        );
        mysqli_stmt_bind_param($check, "i", $telegramUserId);
        mysqli_stmt_execute($check);
        $checkResult = mysqli_stmt_get_result($check);
        $existing = $checkResult ? mysqli_fetch_assoc($checkResult) : null;
        if ($existing && intval($existing["user_id"]) !== $userId) {
            return ["ok" => false, "message" => "This Telegram account is already linked to another ORDESK user."];
        }

        $adlTable = mysqli_query($conn, "SHOW TABLES LIKE 'telegram_adl_links'");
        if ($adlTable && mysqli_num_rows($adlTable) > 0) {
            $adlCheck = mysqli_prepare($conn, "SELECT user_id FROM telegram_adl_links WHERE telegram_user_id = ? AND status = 'ACTIVE' LIMIT 1");
            if ($adlCheck) {
                mysqli_stmt_bind_param($adlCheck, "i", $telegramUserId);
                mysqli_stmt_execute($adlCheck);
                $adlResult = mysqli_stmt_get_result($adlCheck);
                $adlExisting = $adlResult ? mysqli_fetch_assoc($adlResult) : null;
                mysqli_stmt_close($adlCheck);
                if ($adlExisting) {
                    return ["ok" => false, "message" => "This Telegram account is already linked to an ORDESK ADL user. Disconnect that link first."];
                }
            }
        }

        $username = substr((string)($telegramUser["username"] ?? ""), 0, 100);
        $firstName = substr(trim((string)($telegramUser["first_name"] ?? "")), 0, 150);

        mysqli_begin_transaction($conn);
        try {
            $stmtLink = mysqli_prepare(
                $conn,
                "INSERT INTO telegram_pmmd_links
                    (user_id, telegram_user_id, chat_id, telegram_username, telegram_first_name, status, linked_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, 'ACTIVE', NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    telegram_user_id = VALUES(telegram_user_id),
                    chat_id = VALUES(chat_id),
                    telegram_username = VALUES(telegram_username),
                    telegram_first_name = VALUES(telegram_first_name),
                    status = 'ACTIVE',
                    linked_at = NOW(),
                    last_seen_at = NOW()"
            );
            if (!$stmtLink) {
                throw new Exception("Unable to prepare Telegram account link.");
            }

            mysqli_stmt_bind_param($stmtLink, "iiiss", $userId, $telegramUserId, $chatId, $username, $firstName);
            if (!mysqli_stmt_execute($stmtLink)) {
                throw new Exception("Unable to save Telegram account link.");
            }

            $stmtUse = mysqli_prepare(
                $conn,
                "UPDATE telegram_pmmd_link_codes
                 SET used_at = NOW()
                 WHERE code_hash = ?
                   AND used_at IS NULL"
            );
            mysqli_stmt_bind_param($stmtUse, "s", $codeHash);
            if (!mysqli_stmt_execute($stmtUse)) {
                throw new Exception("Unable to complete Telegram linking.");
            }

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            return ["ok" => false, "message" => $e->getMessage()];
        }

        pmmdDeliveryLogActivity(
            $conn,
            $actor,
            "PMMD_TELEGRAM_LINKED",
            "TELEGRAM-" . $telegramUserId,
            "PMMD linked Telegram account @" . ($username !== "" ? $username : "no_username")
        );

        return [
            "ok" => true,
            "message" => "Telegram is now linked to ORDESK PMMD for " . ($actor["full_name"] !== "" ? $actor["full_name"] : $actor["email"]) . "."
        ];
    }
}

if (!function_exists("telegramPmmdGetLinkByUserId")) {
    function telegramPmmdGetLinkByUserId($conn, $userId) {
        if (!telegramPmmdEnsureTables($conn)) {
            return null;
        }

        $userId = intval($userId);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT *
             FROM telegram_pmmd_links
             WHERE user_id = ?
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }
}

if (!function_exists("telegramPmmdGetLinkByTelegramUser")) {
    function telegramPmmdGetLinkByTelegramUser($conn, $telegramUserId) {
        if (!telegramPmmdEnsureTables($conn)) {
            return null;
        }

        $telegramUserId = intval($telegramUserId);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT l.*, u.full_name, u.email, u.role, u.department, u.branch, u.status AS user_status
             FROM telegram_pmmd_links l
             INNER JOIN users u ON u.id = l.user_id
             WHERE l.telegram_user_id = ?
               AND l.status = 'ACTIVE'
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, "i", $telegramUserId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if (!$row) {
            return null;
        }

        $role = strtoupper(trim((string)($row["role"] ?? "")));
        $department = strtoupper(trim((string)($row["department"] ?? "")));
        $status = strtoupper(trim((string)($row["user_status"] ?? "")));
        if (!in_array($role, ["STAFF", "MANAGER"], true)
            || !in_array($department, ["PMMD", "PMDD"], true)
            || $status !== "ACTIVE") {
            return null;
        }

        $stmtSeen = mysqli_prepare($conn, "UPDATE telegram_pmmd_links SET last_seen_at = NOW() WHERE id = ?");
        if ($stmtSeen) {
            $linkId = intval($row["id"]);
            mysqli_stmt_bind_param($stmtSeen, "i", $linkId);
            mysqli_stmt_execute($stmtSeen);
        }

        return $row;
    }
}

if (!function_exists("telegramPmmdUnlinkUser")) {
    function telegramPmmdUnlinkUser($conn, $userId) {
        if (!telegramPmmdEnsureTables($conn)) {
            return false;
        }

        $userId = intval($userId);
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE telegram_pmmd_links
             SET status = 'DISABLED', updated_at = NOW()
             WHERE user_id = ?"
        );
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, "i", $userId);
        return mysqli_stmt_execute($stmt);
    }
}

if (!function_exists("telegramPmmdGetPouchForMessage")) {
    function telegramPmmdGetPouchForMessage($conn, $pouchId) {
        $pouchId = intval($pouchId);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT p.*,
                    (SELECT COUNT(*) FROM pouch_items pi WHERE pi.pouch_id = p.id) AS item_count,
                    (SELECT pr.received_at FROM pouch_receipts pr WHERE pr.pouch_id = p.id ORDER BY pr.id DESC LIMIT 1) AS received_at
             FROM pouches p
             WHERE p.id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, "i", $pouchId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }
}

if (!function_exists("telegramPmmdBuildPouchMessage")) {
    function telegramPmmdBuildPouchMessage($conn, $pouchId) {
        $pouch = telegramPmmdGetPouchForMessage($conn, $pouchId);
        if (!$pouch) {
            return null;
        }

        $status = strtoupper(trim((string)($pouch["status"] ?? "")));
        $source = strtoupper(trim((string)($pouch["source_branch"] ?? "-")));
        $target = strtoupper(trim((string)($pouch["target_branch"] ?? "-")));
        $pouchCode = (string)($pouch["pouch_code"] ?? "-");
        $itemCount = intval($pouch["item_count"] ?? 0);

        $statusLabel = str_replace("_", " ", $status);
        $details = "";
        if ($status === "FOR_PMMD_PICKUP") {
            $details = "Waiting for PMMD pickup. The 72-hour timer has not started.";
        } elseif ($status === "IN_TRANSIT") {
            $startedAt = trim((string)($pouch["in_transit_at"] ?? ""));
            $deadline = $startedAt !== "" ? date("M d, Y h:i A", strtotime($startedAt) + (72 * 3600)) : "-";
            $details = "Transit started: " . ($startedAt !== "" ? date("M d, Y h:i A", strtotime($startedAt)) : "-") . "\nDeadline: " . $deadline;
        } elseif ($status === "HANDED_OVER") {
            $handedAt = trim((string)($pouch["handed_over_at"] ?? ""));
            $details = "Dropped off at " . $target . ($handedAt !== "" ? " on " . date("M d, Y h:i A", strtotime($handedAt)) : "") . ". Waiting for destination Receive Pouch.";
        } elseif ($status === "COMPLETED") {
            $receivedAt = trim((string)($pouch["received_at"] ?? ""));
            $details = "Delivery completed" . ($receivedAt !== "" ? " on " . date("M d, Y h:i A", strtotime($receivedAt)) : "") . ".";
        } else {
            $details = "Current ORDESK status: " . $statusLabel . ".";
        }

        $text = "<b>ORDESK PMMD Pouch</b>\n\n"
            . "Pouch: <code>" . telegramPmmdHtml($pouchCode) . "</code>\n"
            . "From: <b>" . telegramPmmdHtml($source) . "</b>\n"
            . "To: <b>" . telegramPmmdHtml($target) . "</b>\n"
            . "Items: " . $itemCount . "\n"
            . "Status: <b>" . telegramPmmdHtml($statusLabel) . "</b>\n\n"
            . telegramPmmdHtml($details);

        $buttons = [];
        if ($status === "FOR_PMMD_PICKUP") {
            $callbackData = telegramPmmdBuildCallbackData("pickup", $pouchId);
            if ($callbackData !== "") {
                $buttons[] = [["text" => "Picked Up — Start In Transit", "callback_data" => $callbackData]];
            }
        } elseif ($status === "IN_TRANSIT") {
            $callbackData = telegramPmmdBuildCallbackData("handover", $pouchId);
            if ($callbackData !== "") {
                $buttons[] = [["text" => "Handed Over / Dropped Off", "callback_data" => $callbackData]];
            }
        }

        $config = telegramPmmdConfig();
        if ((string)$config["public_base_url"] !== "") {
            $openUrl = (string)$config["public_base_url"] . "/pouch_delivery.php?pouch_search=" . rawurlencode($pouchCode);
            $buttons[] = [["text" => "Open in ORDESK", "url" => $openUrl]];
        }

        return [
            "pouch" => $pouch,
            "text" => $text,
            "reply_markup" => ["inline_keyboard" => $buttons]
        ];
    }
}

if (!function_exists("telegramPmmdUpsertMessageRecord")) {
    function telegramPmmdUpsertMessageRecord($conn, $pouchId, $telegramUserId, $chatId, $messageId, $status) {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO telegram_pmmd_messages
                (pouch_id, telegram_user_id, chat_id, message_id, last_status, sent_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                telegram_user_id = VALUES(telegram_user_id),
                message_id = VALUES(message_id),
                last_status = VALUES(last_status),
                updated_at = NOW()"
        );
        if (!$stmt) {
            return false;
        }

        $pouchId = intval($pouchId);
        $telegramUserId = intval($telegramUserId);
        $chatId = intval($chatId);
        $messageId = intval($messageId);
        $status = strtoupper(trim((string)$status));
        mysqli_stmt_bind_param($stmt, "iiiis", $pouchId, $telegramUserId, $chatId, $messageId, $status);
        return mysqli_stmt_execute($stmt);
    }
}

if (!function_exists("telegramPmmdSendOrEditPouchMessage")) {
    function telegramPmmdSendOrEditPouchMessage($conn, $pouchId, $link, $existingMessageId = 0) {
        $built = telegramPmmdBuildPouchMessage($conn, $pouchId);
        if (!$built) {
            return ["ok" => false, "description" => "Pouch was not found."];
        }

        $chatId = intval($link["chat_id"] ?? 0);
        $telegramUserId = intval($link["telegram_user_id"] ?? 0);
        $status = strtoupper(trim((string)($built["pouch"]["status"] ?? "")));
        if ($chatId === 0 || $telegramUserId <= 0) {
            return ["ok" => false, "description" => "Telegram link is incomplete."];
        }

        $basePayload = [
            "chat_id" => $chatId,
            "text" => $built["text"],
            "parse_mode" => "HTML",
            "disable_web_page_preview" => true,
            "reply_markup" => $built["reply_markup"]
        ];

        if (intval($existingMessageId) > 0) {
            $editPayload = $basePayload;
            $editPayload["message_id"] = intval($existingMessageId);
            $edit = telegramPmmdApiRequest("editMessageText", $editPayload);
            $description = strtolower((string)($edit["description"] ?? ""));
            if (!empty($edit["ok"]) || strpos($description, "message is not modified") !== false) {
                telegramPmmdUpsertMessageRecord($conn, $pouchId, $telegramUserId, $chatId, intval($existingMessageId), $status);
                return ["ok" => true, "result" => $edit["result"] ?? null];
            }
        }

        $send = telegramPmmdApiRequest("sendMessage", $basePayload);
        if (!empty($send["ok"])) {
            $messageId = intval($send["result"]["message_id"] ?? 0);
            if ($messageId > 0) {
                telegramPmmdUpsertMessageRecord($conn, $pouchId, $telegramUserId, $chatId, $messageId, $status);
            }
        }

        return $send;
    }
}

if (!function_exists("telegramPmmdNotifyPickupAvailable")) {
    function telegramPmmdNotifyPickupAvailable($conn, $pouchId) {
        $config = telegramPmmdConfig();
        if ((string)$config["bot_token"] === "" || (string)$config["action_secret"] === "") {
            return ["ok" => false, "sent" => 0, "message" => "Telegram PMMD is not configured."];
        }

        if (!telegramPmmdEnsureTables($conn)) {
            return ["ok" => false, "sent" => 0, "message" => "Telegram PMMD tables are unavailable."];
        }

        $result = mysqli_query(
            $conn,
            "SELECT l.*
             FROM telegram_pmmd_links l
             INNER JOIN users u ON u.id = l.user_id
             WHERE l.status = 'ACTIVE'
               AND u.status = 'ACTIVE'
               AND UPPER(u.role) IN ('STAFF','MANAGER')
               AND UPPER(u.department) IN ('PMMD','PMDD')"
        );

        if (!$result) {
            return ["ok" => false, "sent" => 0, "message" => "Unable to load linked PMMD users."];
        }

        $sent = 0;
        while ($link = mysqli_fetch_assoc($result)) {
            $existingMessageId = 0;
            $stmt = mysqli_prepare(
                $conn,
                "SELECT message_id
                 FROM telegram_pmmd_messages
                 WHERE pouch_id = ?
                   AND chat_id = ?
                 LIMIT 1"
            );
            if ($stmt) {
                $pouchIdInt = intval($pouchId);
                $chatIdInt = intval($link["chat_id"]);
                mysqli_stmt_bind_param($stmt, "ii", $pouchIdInt, $chatIdInt);
                mysqli_stmt_execute($stmt);
                $messageResult = mysqli_stmt_get_result($stmt);
                $messageRow = $messageResult ? mysqli_fetch_assoc($messageResult) : null;
                $existingMessageId = intval($messageRow["message_id"] ?? 0);
            }

            $response = telegramPmmdSendOrEditPouchMessage($conn, $pouchId, $link, $existingMessageId);
            if (!empty($response["ok"])) {
                $sent++;
            } else {
                error_log("ORDESK Telegram PMMD send failed: " . (string)($response["description"] ?? "Unknown error"));
            }
        }

        return ["ok" => true, "sent" => $sent, "message" => "Telegram notification processed."];
    }
}

if (!function_exists("telegramPmmdRefreshPouchMessages")) {
    function telegramPmmdRefreshPouchMessages($conn, $pouchId) {
        if (!telegramPmmdEnsureTables($conn)) {
            return 0;
        }

        $pouchId = intval($pouchId);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT m.message_id, l.*
             FROM telegram_pmmd_messages m
             INNER JOIN telegram_pmmd_links l ON l.chat_id = m.chat_id
             INNER JOIN users u ON u.id = l.user_id
             WHERE m.pouch_id = ?
               AND l.status = 'ACTIVE'
               AND u.status = 'ACTIVE'
               AND UPPER(u.role) IN ('STAFF','MANAGER')
               AND UPPER(u.department) IN ('PMMD','PMDD')"
        );
        if (!$stmt) {
            return 0;
        }

        mysqli_stmt_bind_param($stmt, "i", $pouchId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $updated = 0;

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $response = telegramPmmdSendOrEditPouchMessage($conn, $pouchId, $row, intval($row["message_id"] ?? 0));
            if (!empty($response["ok"])) {
                $updated++;
            }
        }

        return $updated;
    }
}

if (!function_exists("telegramPmmdSendText")) {
    function telegramPmmdSendText($chatId, $text, $replyMarkup = null) {
        $payload = [
            "chat_id" => intval($chatId),
            "text" => (string)$text,
            "parse_mode" => "HTML",
            "disable_web_page_preview" => true
        ];
        if (is_array($replyMarkup)) {
            $payload["reply_markup"] = $replyMarkup;
        }

        return telegramPmmdApiRequest("sendMessage", $payload);
    }
}

if (!function_exists("telegramPmmdAnswerCallback")) {
    function telegramPmmdAnswerCallback($callbackQueryId, $text, $showAlert = false) {
        return telegramPmmdApiRequest("answerCallbackQuery", [
            "callback_query_id" => (string)$callbackQueryId,
            "text" => substr((string)$text, 0, 180),
            "show_alert" => (bool)$showAlert,
            "cache_time" => 0
        ]);
    }
}

if (!function_exists("telegramPmmdBotUsername")) {
    function telegramPmmdBotUsername() {
        $config = telegramPmmdConfig();
        if ((string)$config["bot_username"] !== "") {
            return (string)$config["bot_username"];
        }

        $response = telegramPmmdApiRequest("getMe", []);
        if (!empty($response["ok"])) {
            return ltrim((string)($response["result"]["username"] ?? ""), "@");
        }

        return "";
    }
}
?>
