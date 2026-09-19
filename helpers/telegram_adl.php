<?php
/* PATCH 226: Dedicated ADL Telegram bot for Admin Office supply approvals. */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/admin_supplies.php';
require_once __DIR__ . '/telegram_pmmd.php';

if (!function_exists('telegramAdlConfig')) {
    function telegramAdlConfig() {
        $baseUrl = rtrim((string)ordesk_env('ORDESK_PUBLIC_BASE_URL', ''), '/');
        $botUsername = ltrim(trim((string)ordesk_env('ORDESK_ADL_TELEGRAM_BOT_USERNAME', 'Adlocampos_bot')), '@');
        return [
            'bot_token' => trim((string)ordesk_env('ORDESK_ADL_TELEGRAM_BOT_TOKEN', '')),
            'bot_username' => $botUsername,
            'webhook_secret' => trim((string)ordesk_env('ORDESK_ADL_TELEGRAM_WEBHOOK_SECRET', '')),
            'action_secret' => trim((string)ordesk_env('ORDESK_ADL_TELEGRAM_ACTION_SECRET', '')),
            'public_base_url' => $baseUrl
        ];
    }
}

if (!function_exists('telegramAdlApiRequest')) {
    function telegramAdlApiRequest($method, $payload = []) {
        $config = telegramAdlConfig();
        $token = (string)($config['bot_token'] ?? '');
        if ($token === '') return ['ok'=>false,'description'=>'ADL Telegram bot token is not configured.'];
        $method = preg_replace('/[^A-Za-z0-9_]/', '', (string)$method);
        if ($method === '') return ['ok'=>false,'description'=>'Invalid Telegram API method.'];
        $url = 'https://api.telegram.org/bot' . $token . '/' . $method;
        $jsonPayload = json_encode((array)$payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) return ['ok'=>false,'description'=>'Unable to encode Telegram API request.'];
        $responseBody = false; $httpCode = 0;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>8,
                CURLOPT_TIMEOUT=>15, CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
                CURLOPT_POSTFIELDS=>$jsonPayload
            ]);
            $responseBody = curl_exec($ch);
            $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            $curlError = curl_error($ch);
            curl_close($ch);
            if ($responseBody === false) return ['ok'=>false,'description'=>'Telegram connection failed: '.$curlError];
        } else {
            $context = stream_context_create(['http'=>[
                'method'=>'POST','header'=>"Content-Type: application/json\r\n",'content'=>$jsonPayload,
                'timeout'=>15,'ignore_errors'=>true
            ]]);
            $responseBody = @file_get_contents($url, false, $context);
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $headerLine) {
                    if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) { $httpCode=intval($matches[1]); break; }
                }
            }
            if ($responseBody === false) return ['ok'=>false,'description'=>'Telegram connection failed. Enable PHP cURL or allow HTTPS requests.'];
        }
        $decoded = json_decode((string)$responseBody, true);
        if (!is_array($decoded)) return ['ok'=>false,'description'=>'Invalid response from Telegram.','http_code'=>$httpCode];
        $decoded['http_code']=$httpCode;
        return $decoded;
    }
}

if (!function_exists('telegramAdlHtml')) {
    function telegramAdlHtml($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

if (!function_exists('telegramAdlSendText')) {
    function telegramAdlSendText($chatId, $text, $replyMarkup = null) {
        $payload=['chat_id'=>intval($chatId),'text'=>(string)$text,'parse_mode'=>'HTML','disable_web_page_preview'=>true];
        if (is_array($replyMarkup)) $payload['reply_markup']=$replyMarkup;
        return telegramAdlApiRequest('sendMessage',$payload);
    }
}

if (!function_exists('telegramAdlAnswerCallback')) {
    function telegramAdlAnswerCallback($callbackQueryId, $text, $showAlert = false) {
        return telegramAdlApiRequest('answerCallbackQuery',[
            'callback_query_id'=>(string)$callbackQueryId,
            'text'=>substr((string)$text,0,180),
            'show_alert'=>(bool)$showAlert,
            'cache_time'=>0
        ]);
    }
}

if (!function_exists('telegramAdlBotUsername')) {
    function telegramAdlBotUsername() {
        $config=telegramAdlConfig();
        if ((string)($config['bot_username']??'')!=='') return (string)$config['bot_username'];
        $response=telegramAdlApiRequest('getMe',[]);
        return !empty($response['ok']) ? ltrim((string)($response['result']['username']??''),'@') : '';
    }
}


if (!function_exists('telegramAdlEnsureTables')) {
    function telegramAdlEnsureTables($conn) {
        if (!$conn) return false;

        $queries = [
            "CREATE TABLE IF NOT EXISTS telegram_adl_links (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                telegram_username VARCHAR(100) NULL,
                telegram_first_name VARCHAR(150) NULL,
                bot_username VARCHAR(100) NOT NULL DEFAULT '',
                status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
                linked_at DATETIME NOT NULL,
                last_seen_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_adl_user (user_id),
                UNIQUE KEY uniq_telegram_adl_telegram_user (telegram_user_id),
                INDEX idx_telegram_adl_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_link_codes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                code_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_adl_code_hash (code_hash),
                INDEX idx_telegram_adl_link_user (user_id),
                INDEX idx_telegram_adl_link_expiry (expires_at, used_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                message_id BIGINT NOT NULL,
                bot_username VARCHAR(100) NOT NULL DEFAULT '',
                last_status VARCHAR(50) NULL,
                sent_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uniq_telegram_adl_request_chat (request_id, chat_id),
                INDEX idx_telegram_adl_message_request (request_id),
                INDEX idx_telegram_adl_message_user (telegram_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_pending_declines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                request_id INT NOT NULL,
                source_message_id BIGINT NULL,
                state VARCHAR(30) NOT NULL DEFAULT 'WAITING_REASON',
                decline_note TEXT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_adl_pending_user (telegram_user_id),
                INDEX idx_telegram_adl_pending_request (request_id),
                INDEX idx_telegram_adl_pending_expiry (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_item_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                telegram_user_id BIGINT NOT NULL,
                chat_id BIGINT NOT NULL,
                request_id INT NOT NULL,
                source_message_id BIGINT NULL,
                review_message_id BIGINT NULL,
                state VARCHAR(30) NOT NULL DEFAULT 'REVIEWING',
                current_request_item_id INT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_adl_item_review_user (telegram_user_id),
                INDEX idx_telegram_adl_item_review_request (request_id),
                INDEX idx_telegram_adl_item_review_expiry (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_item_review_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                review_id INT NOT NULL,
                request_item_id INT NOT NULL,
                decision VARCHAR(20) NOT NULL DEFAULT 'APPROVED',
                approved_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
                decline_reason VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_telegram_adl_review_item (review_id, request_item_id),
                INDEX idx_telegram_adl_review_item_review (review_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS telegram_adl_runtime (
                task_key VARCHAR(60) PRIMARY KEY,
                last_run_at DATETIME NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];

        foreach ($queries as $sql) {
            if (!mysqli_query($conn, $sql)) {
                error_log('ORDESK Telegram ADL table setup failed: ' . mysqli_error($conn));
                return false;
            }
        }
        if (!supply_column_exists($conn,'telegram_adl_links','bot_username')) {
            if (!mysqli_query($conn,"ALTER TABLE telegram_adl_links ADD COLUMN bot_username VARCHAR(100) NOT NULL DEFAULT '' AFTER telegram_first_name")) return false;
        }
        if (!supply_column_exists($conn,'telegram_adl_messages','bot_username')) {
            if (!mysqli_query($conn,"ALTER TABLE telegram_adl_messages ADD COLUMN bot_username VARCHAR(100) NOT NULL DEFAULT '' AFTER message_id")) return false;
        }
        if (!supply_column_exists($conn,'telegram_adl_messages','message_version')) {
            if (!mysqli_query($conn,"ALTER TABLE telegram_adl_messages ADD COLUMN message_version INT NOT NULL DEFAULT 0 AFTER last_status")) return false;
        }
        return true;
    }
}

if (!function_exists('telegramAdlSchemaReady')) {
    function telegramAdlSchemaReady($conn) {
        static $ready = null;
        if ($ready !== null) return $ready;
        $result = mysqli_query($conn, "SHOW TABLES LIKE 'telegram_adl_runtime'");
        $ready = $result && mysqli_num_rows($result) > 0;
        return $ready;
    }
}

if (!function_exists('telegramAdlAcquireTaskSlot')) {
    function telegramAdlAcquireTaskSlot($conn, $taskKey, $intervalSeconds) {
        $taskKey = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)$taskKey)));
        $intervalSeconds = max(5, min(86400, intval($intervalSeconds)));
        if ($taskKey === '') return false;
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO telegram_adl_runtime (task_key,last_run_at) VALUES (?,'1970-01-01 00:00:00')");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 's', $taskKey);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $sql = "UPDATE telegram_adl_runtime SET last_run_at=NOW() WHERE task_key=? AND last_run_at<=DATE_SUB(NOW(),INTERVAL {$intervalSeconds} SECOND)";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 's', $taskKey);
        $ok = mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1;
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('telegramAdlExpectedWebhookUrl')) {
    function telegramAdlExpectedWebhookUrl() {
        $config = telegramAdlConfig();
        $base = rtrim((string)($config['public_base_url'] ?? ''), '/');
        return $base !== '' ? $base . '/telegram_adl_webhook.php' : '';
    }
}

if (!function_exists('telegramAdlEnsureWebhookReady')) {
    function telegramAdlEnsureWebhookReady($conn, $force = false) {
        $config = telegramAdlConfig();
        $token = trim((string)($config['bot_token'] ?? ''));
        $secret = trim((string)($config['webhook_secret'] ?? ''));
        $actionSecret = trim((string)($config['action_secret'] ?? ''));
        $url = telegramAdlExpectedWebhookUrl();
        if ($token === '' || $secret === '' || $actionSecret === '' || $url === '') {
            return ['ok'=>false,'description'=>'ADL Telegram webhook configuration is incomplete.'];
        }
        if (stripos($url, 'https://') !== 0) {
            return ['ok'=>false,'description'=>'ADL Telegram webhook requires an HTTPS public URL.'];
        }

        if (!$force) {
            if (!telegramAdlEnsureTables($conn)) return ['ok'=>false,'description'=>'ADL Telegram tables unavailable.'];
            if (!telegramAdlAcquireTaskSlot($conn, 'webhook_refresh', 300)) {
                return ['ok'=>true,'skipped'=>true,'description'=>'Webhook refresh recently completed.'];
            }
        }

        $response = telegramAdlApiRequest('setWebhook', [
            'url'=>$url,
            'secret_token'=>$secret,
            'allowed_updates'=>['message','callback_query'],
            'drop_pending_updates'=>false
        ]);
        if (empty($response['ok'])) {
            error_log('ORDESK Telegram ADL webhook refresh failed: ' . (string)($response['description'] ?? 'Unknown error'));
            return $response;
        }
        return ['ok'=>true,'description'=>'ADL Telegram webhook and callback actions are ready.','result'=>$response['result'] ?? true];
    }
}

if (!function_exists('telegramAdlLoadActor')) {
    function telegramAdlLoadActor($conn, $userId) {
        $userId = intval($userId);
        if ($userId <= 0) return null;
        $stmt = mysqli_prepare($conn, "SELECT id,full_name,email,role,department,branch,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if (!$row) return null;
        $role = strtoupper(trim((string)($row['role'] ?? '')));
        $department = strtoupper(trim((string)($row['department'] ?? '')));
        $status = strtoupper(trim((string)($row['status'] ?? '')));
        if (!in_array($role, ['STAFF','MANAGER'], true) || $department !== 'ADL' || $status !== 'ACTIVE') return null;
        return $row;
    }
}

if (!function_exists('telegramAdlActionSignature')) {
    function telegramAdlActionSignature($action, $requestId, $extra = '') {
        $config = telegramAdlConfig();
        $secret = trim((string)($config['action_secret'] ?? ''));
        if ($secret === '') return '';
        $payload = strtolower(trim((string)$action)) . ':' . intval($requestId) . ':' . trim((string)$extra);
        return substr(hash_hmac('sha256', $payload, $secret), 0, 12);
    }
}

if (!function_exists('telegramAdlBuildCallbackData')) {
    function telegramAdlBuildCallbackData($action, $requestId, $extra = '') {
        $action = strtolower(trim((string)$action));
        if (!in_array($action, ['ap','ac','dc','df','cx','rv','ri','ra','rd','rq','rr','rb','rs','rf','rp','rc'], true)) return '';
        $extra = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$extra);
        $signature = telegramAdlActionSignature($action, $requestId, $extra);
        if ($signature === '') return '';
        return 'adl:' . $action . ':' . intval($requestId) . ':' . ($extra === '' ? '-' : $extra) . ':' . $signature;
    }
}

if (!function_exists('telegramAdlVerifyCallbackData')) {
    function telegramAdlVerifyCallbackData($data) {
        $data = trim((string)$data);
        if (!preg_match('/^adl:(ap|ac|dc|df|cx|rv|ri|ra|rd|rq|rr|rb|rs|rf|rp|rc):(\d+):([A-Za-z0-9_-]+|-):([a-f0-9]{12})$/', $data, $m)) return null;
        $action = $m[1];
        $requestId = intval($m[2]);
        $extra = $m[3] === '-' ? '' : $m[3];
        $expected = telegramAdlActionSignature($action, $requestId, $extra);
        if ($expected === '' || !hash_equals($expected, $m[4])) return null;
        return ['action'=>$action,'request_id'=>$requestId,'extra'=>$extra];
    }
}

if (!function_exists('telegramAdlGenerateLinkCode')) {
    function telegramAdlGenerateLinkCode($conn, $userId, $ttlMinutes = 15) {
        if (!telegramAdlEnsureTables($conn)) return ['ok'=>false,'message'=>'Telegram ADL linking is unavailable.'];
        $actor = telegramAdlLoadActor($conn, $userId);
        if (!$actor) return ['ok'=>false,'message'=>'Only an active ADL account can link Telegram.'];

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = 'ADL';
        for ($i=0; $i<7; $i++) $code .= $alphabet[random_int(0, strlen($alphabet)-1)];
        $hash = hash('sha256', $code);
        $expiresAt = date('Y-m-d H:i:s', time() + max(5, intval($ttlMinutes))*60);
        $userId = intval($userId);
        mysqli_query($conn, "UPDATE telegram_adl_link_codes SET used_at=NOW() WHERE user_id={$userId} AND used_at IS NULL");
        $stmt = mysqli_prepare($conn, "INSERT INTO telegram_adl_link_codes (user_id,code_hash,expires_at) VALUES (?,?,?)");
        if (!$stmt) return ['ok'=>false,'message'=>'Unable to prepare Telegram link code.'];
        mysqli_stmt_bind_param($stmt, 'iss', $userId, $hash, $expiresAt);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok ? ['ok'=>true,'code'=>$code,'expires_at'=>$expiresAt] : ['ok'=>false,'message'=>'Unable to create Telegram link code.'];
    }
}

if (!function_exists('telegramAdlUseLinkCode')) {
    function telegramAdlUseLinkCode($conn, $code, $telegramUser, $chat) {
        if (!telegramAdlEnsureTables($conn)) return ['ok'=>false,'message'=>'Telegram ADL linking is unavailable.'];
        $code = strtoupper(trim((string)$code));
        if (!preg_match('/^ADL[A-Z2-9]{7}$/', $code)) return ['ok'=>false,'message'=>'Invalid or expired ADL link code.'];
        if (strtolower(trim((string)($chat['type'] ?? ''))) !== 'private') return ['ok'=>false,'message'=>'Please link in a private chat with the ADL bot.'];
        $telegramUserId = (string)intval($telegramUser['id'] ?? 0);
        $chatId = (string)intval($chat['id'] ?? 0);
        if ($telegramUserId === '0' || $chatId === '0') return ['ok'=>false,'message'=>'Telegram account information is missing.'];

        $hash = hash('sha256', $code);
        $username = substr((string)($telegramUser['username'] ?? ''), 0, 100);
        $firstName = substr(trim((string)($telegramUser['first_name'] ?? '')), 0, 150);
        $botUsername = telegramAdlBotUsername();
        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "SELECT user_id FROM telegram_adl_link_codes WHERE code_hash=? AND used_at IS NULL AND expires_at>=NOW() LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new Exception('Unable to verify ADL link code.');
            mysqli_stmt_bind_param($stmt, 's', $hash);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
            if (!$row) throw new Exception('Invalid or expired ADL link code.');
            $userId = intval($row['user_id']);
            $actor = telegramAdlLoadActor($conn, $userId);
            if (!$actor) throw new Exception('The ORDESK ADL account is inactive or no longer authorized.');

            $stmt = mysqli_prepare($conn, "SELECT user_id FROM telegram_adl_links WHERE telegram_user_id=? LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new Exception('Unable to verify Telegram account.');
            mysqli_stmt_bind_param($stmt, 's', $telegramUserId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $existing = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
            if ($existing && intval($existing['user_id']) !== $userId) throw new Exception('This Telegram account is already linked to another ORDESK ADL user.');

            $stmt = mysqli_prepare($conn, "SELECT user_id FROM telegram_pmmd_links WHERE telegram_user_id=? AND status='ACTIVE' LIMIT 1 FOR UPDATE");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $telegramUserId);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $pmmdExisting = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($stmt);
                if ($pmmdExisting) throw new Exception('This Telegram account is already linked to an ORDESK PMMD user. Disconnect that link first.');
            }

            $stmt = mysqli_prepare($conn, "INSERT INTO telegram_adl_links (user_id,telegram_user_id,chat_id,telegram_username,telegram_first_name,bot_username,status,linked_at,last_seen_at) VALUES (?,?,?,?,?,?,'ACTIVE',NOW(),NOW()) ON DUPLICATE KEY UPDATE telegram_user_id=VALUES(telegram_user_id),chat_id=VALUES(chat_id),telegram_username=VALUES(telegram_username),telegram_first_name=VALUES(telegram_first_name),bot_username=VALUES(bot_username),status='ACTIVE',linked_at=NOW(),last_seen_at=NOW()");
            if (!$stmt) throw new Exception('Unable to prepare Telegram ADL link.');
            mysqli_stmt_bind_param($stmt, 'isssss', $userId, $telegramUserId, $chatId, $username, $firstName, $botUsername);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save Telegram ADL link.');
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare($conn, "UPDATE telegram_adl_link_codes SET used_at=NOW() WHERE code_hash=? AND used_at IS NULL AND expires_at>=NOW()");
            if (!$stmt) throw new Exception('Unable to complete Telegram ADL linking.');
            mysqli_stmt_bind_param($stmt, 's', $hash);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('This ADL link code was already used or expired.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            return ['ok'=>false,'message'=>$e->getMessage()];
        }
        return ['ok'=>true,'message'=>'Telegram is now linked to ORDESK ADL for ' . ((string)$actor['full_name'] !== '' ? $actor['full_name'] : $actor['email']) . '.'];
    }
}

if (!function_exists('telegramAdlGetLinkByUserId')) {
    function telegramAdlGetLinkByUserId($conn, $userId) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $stmt = mysqli_prepare($conn, "SELECT * FROM telegram_adl_links WHERE user_id=? AND status='ACTIVE' AND bot_username=? LIMIT 1");
        if (!$stmt) return null;
        $userId = intval($userId);
        $botUsername = telegramAdlBotUsername();
        mysqli_stmt_bind_param($stmt, 'is', $userId, $botUsername);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        return $row;
    }
}

if (!function_exists('telegramAdlGetLinkByTelegramUser')) {
    function telegramAdlGetLinkByTelegramUser($conn, $telegramUserId) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $telegramUserId = (string)intval($telegramUserId);
        $botUsername = telegramAdlBotUsername();
        $stmt = mysqli_prepare($conn, "SELECT l.*,u.full_name,u.email,u.role,u.department,u.branch,u.status AS user_status FROM telegram_adl_links l INNER JOIN users u ON u.id=l.user_id WHERE l.telegram_user_id=? AND l.status='ACTIVE' AND l.bot_username=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'ss', $telegramUserId, $botUsername);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if (!$row || !telegramAdlLoadActor($conn, intval($row['user_id']))) return null;
        $stmt = mysqli_prepare($conn, "UPDATE telegram_adl_links SET last_seen_at=NOW() WHERE id=?");
        if ($stmt) {
            $id = intval($row['id']);
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        return $row;
    }
}

if (!function_exists('telegramAdlUnlinkUser')) {
    function telegramAdlUnlinkUser($conn, $userId) {
        if (!telegramAdlEnsureTables($conn)) return false;
        $stmt = mysqli_prepare($conn, "UPDATE telegram_adl_links SET status='DISABLED',updated_at=NOW() WHERE user_id=?");
        if (!$stmt) return false;
        $userId = intval($userId);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('telegramAdlGetRequest')) {
    function telegramAdlGetRequest($conn, $requestId, $forUpdate = false) {
        $requestId = intval($requestId);
        $sql = "SELECT r.*,COALESCE(u.full_name,r.requested_by_email,'Branch User') AS requester_name,(SELECT p.request_no FROM office_supply_requests p WHERE p.id=r.revision_of_request_id LIMIT 1) AS revision_of_request_no FROM office_supply_requests r LEFT JOIN users u ON u.id=r.requested_by WHERE r.id=? LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $request = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if (!$request) return null;
        $stmt = mysqli_prepare($conn, "SELECT ri.id AS request_item_id,ri.requested_qty,ri.approved_qty,ri.usage_reason,ri.assigned_to,si.item_code,si.item_description,si.uom,si.is_accountable FROM office_supply_request_items ri INNER JOIN office_supply_items si ON si.id=ri.supply_item_id WHERE ri.request_id=? ORDER BY si.category,si.item_description,ri.id");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $items = [];
        while ($result && ($row = mysqli_fetch_assoc($result))) $items[] = $row;
        mysqli_stmt_close($stmt);
        $request['items'] = $items;
        return $request;
    }
}

if (!function_exists('telegramAdlStatusLabel')) {
    function telegramAdlStatusLabel($status) {
        $status = strtoupper(trim((string)$status));
        $map = [
            'PENDING_ADL_APPROVAL'=>'Waiting for ADL Decision',
            'ADL_APPROVED'=>'ADL Approved',
            'ADL_PARTIALLY_APPROVED'=>'Partially Approved by ADL',
            'ADL_REJECTED'=>'ADL Declined',
            'CANCELLED'=>'Cancelled by Branch',
            'PROCESSING'=>'Admin Office Processing',
            'READY_FOR_RELEASE'=>'Ready for Release',
            'RELEASED'=>'Released',
            'PARTIALLY_RELEASED'=>'Partially Released',
            'COMPLETED'=>'Completed'
        ];
        return $map[$status] ?? ucwords(strtolower(str_replace('_',' ', $status)));
    }
}

if (!function_exists('telegramAdlOpenUrl')) {
    function telegramAdlOpenUrl($requestId, $mode = 'approvals') {
        $config = telegramAdlConfig();
        $base = rtrim((string)($config['public_base_url'] ?? ''), '/');
        if ($base === '') return '';
        $mode = strtolower(trim((string)$mode)) === 'history' ? 'history' : 'approvals';
        return $base . '/admin_supplies.php?mode=' . $mode . '&request_id=' . intval($requestId);
    }
}

if (!function_exists('telegramAdlClip')) {
    function telegramAdlClip($value, $limit) {
        $value = trim((string)$value);
        $limit = max(1, intval($limit));
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($value, 'UTF-8') <= $limit ? $value : rtrim(mb_substr($value, 0, $limit - 1, 'UTF-8')) . '…';
        }
        return strlen($value) <= $limit ? $value : rtrim(substr($value, 0, $limit - 3)) . '...';
    }
}

if (!function_exists('telegramAdlBuildRequestMessage')) {
    function telegramAdlBuildRequestMessage($conn, $requestId, $reminder = false) {
        $request = telegramAdlGetRequest($conn, $requestId, false);
        if (!$request) return null;
        $status = strtoupper(trim((string)$request['status']));
        $heading = $reminder ? '⏰ <b>ADL Approval Reminder</b>' : '<b>New Supply Request for ADL</b>';
        if ($status !== 'PENDING_ADL_APPROVAL') $heading = '<b>Supply Request Updated</b>';
        $lines = [
            $heading,
            '',
            '<b>Request:</b> ' . telegramAdlHtml($request['request_no'])
        ];
        if (!empty($request['revision_of_request_no'])) $lines[] = '<b>Revised From:</b> ' . telegramAdlHtml($request['revision_of_request_no']);
        $lines[] = '<b>Branch:</b> ' . telegramAdlHtml($request['branch']);
        $lines[] = '<b>Requester:</b> ' . telegramAdlHtml($request['requester_name']);
        $lines[] = '<b>Purpose:</b> ' . telegramAdlHtml(telegramAdlClip($request['purpose'], 600));
        $lines[] = '<b>Date Needed:</b> ' . telegramAdlHtml($request['date_needed'] ?: '-');
        $lines[] = '';
        $lines[] = '<b>Requested Items</b>';
        $allItems = (array)$request['items'];
        $omitted = 0;
        foreach ($allItems as $index => $item) {
            $qty = (float)$item['requested_qty'];
            $qtyText = abs($qty-round($qty)) < 0.00001 ? number_format($qty,0) : number_format($qty,2);
            $itemDecision = strtoupper(trim((string)($item['adl_decision'] ?? '')));
            $approvedQty = (float)($item['approved_qty'] ?? 0);
            $approvedQtyText = abs($approvedQty-round($approvedQty)) < 0.00001 ? number_format($approvedQty,0) : number_format($approvedQty,2);
            $prefix = '•';
            if ($status !== 'PENDING_ADL_APPROVAL' && $itemDecision === 'APPROVED') $prefix = '✅';
            elseif ($status !== 'PENDING_ADL_APPROVAL' && $itemDecision === 'ADJUSTED') $prefix = '✏️';
            elseif ($status !== 'PENDING_ADL_APPROVAL' && $itemDecision === 'DECLINED') $prefix = '❌';
            $line = $prefix . ' ' . telegramAdlHtml(telegramAdlClip($item['item_description'], 180)) . ' — <b>' . $qtyText . ' ' . telegramAdlHtml(telegramAdlClip($item['uom'], 30)) . '</b>';
            if ($status !== 'PENDING_ADL_APPROVAL' && $itemDecision === 'ADJUSTED') $line .= "\n  Approved: <b>" . $approvedQtyText . ' ' . telegramAdlHtml(telegramAdlClip($item['uom'], 30)) . '</b>';
            if ($status !== 'PENDING_ADL_APPROVAL' && $itemDecision === 'DECLINED' && trim((string)($item['adl_decision_reason'] ?? '')) !== '') $line .= "\n  ADL Reason: " . telegramAdlHtml(telegramAdlClip($item['adl_decision_reason'], 180));
            if (intval($item['is_accountable']) === 1) {
                $line .= "\n  Reason: " . telegramAdlHtml(telegramAdlClip($item['usage_reason'] ?: '-', 80)) . ' | Assigned: ' . telegramAdlHtml(telegramAdlClip($item['assigned_to'] ?: '-', 100));
            }
            $candidate = implode("\n", array_merge($lines, [$line]));
            if (strlen($candidate) > 2700) {
                $omitted = count($allItems) - $index;
                break;
            }
            $lines[] = $line;
        }
        if ($omitted > 0) $lines[] = '• +' . $omitted . ' more item(s). Open ORDESK for the complete list.';
        $lines[] = '';
        $lines[] = '<b>Status:</b> ' . telegramAdlHtml(telegramAdlStatusLabel($status));
        if ($reminder && $status === 'PENDING_ADL_APPROVAL') $lines[] = 'Use the original request message to Approve or Decline, or open ORDESK below.';
        if (!empty($request['adl_notes'])) $lines[] = '<b>ADL Note:</b> ' . telegramAdlHtml(telegramAdlClip($request['adl_notes'], 600));
        if (!empty($request['adl_action_at'])) {
            $lines[] = '<b>Decision:</b> ' . telegramAdlHtml($request['adl_action_email'] ?: 'ADL') . ' • ' . telegramAdlHtml($request['adl_action_at']) . ' • ' . telegramAdlHtml($request['adl_action_source'] ?: 'ORDESK');
        }

        $keyboard = [];
        if ($status === 'PENDING_ADL_APPROVAL' && !$reminder) {
            $keyboard[] = [
                ['text'=>'✅ Approve All','callback_data'=>telegramAdlBuildCallbackData('ap',$requestId)],
                ['text'=>'📝 Review Items','callback_data'=>telegramAdlBuildCallbackData('rv',$requestId)]
            ];
            $keyboard[] = [
                ['text'=>'❌ Decline All','callback_data'=>telegramAdlBuildCallbackData('dc',$requestId)]
            ];
        }
        $url = telegramAdlOpenUrl($requestId, $status === 'PENDING_ADL_APPROVAL' ? 'approvals' : 'history');
        if ($url !== '') $keyboard[] = [['text'=>'Open in ORDESK','url'=>$url]];
        return [
            'request'=>$request,
            'status'=>$status,
            'text'=>implode("\n", $lines),
            'reply_markup'=>['inline_keyboard'=>$keyboard]
        ];
    }
}

if (!function_exists('telegramAdlUpsertMessage')) {
    function telegramAdlUpsertMessage($conn, $requestId, $telegramUserId, $chatId, $messageId, $status) {
        $stmt = mysqli_prepare($conn, "INSERT INTO telegram_adl_messages (request_id,telegram_user_id,chat_id,message_id,bot_username,last_status,message_version,sent_at,updated_at) VALUES (?,?,?,?,?,?,281,NOW(),NOW()) ON DUPLICATE KEY UPDATE telegram_user_id=VALUES(telegram_user_id),message_id=VALUES(message_id),bot_username=VALUES(bot_username),last_status=VALUES(last_status),message_version=281,updated_at=NOW()");
        if (!$stmt) return false;
        $requestId = intval($requestId); $telegramUserId=(string)$telegramUserId; $chatId=(string)$chatId; $messageId=(string)$messageId; $botUsername=telegramAdlBotUsername();
        mysqli_stmt_bind_param($stmt, 'isssss', $requestId, $telegramUserId, $chatId, $messageId, $botUsername, $status);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('telegramAdlSendOrEditRequest')) {
    function telegramAdlSendOrEditRequest($conn, $requestId, $link, $existingMessageId = 0, $reminder = false) {
        $built = telegramAdlBuildRequestMessage($conn, $requestId, $reminder);
        if (!$built) return ['ok'=>false,'description'=>'Supply request not found.'];
        $chatId = (string)($link['chat_id'] ?? '0');
        $telegramUserId = (string)($link['telegram_user_id'] ?? '0');
        if ($chatId === '0' || $telegramUserId === '0') return ['ok'=>false,'description'=>'ADL Telegram link is invalid.'];

        $payload = [
            'chat_id'=>$chatId,
            'text'=>$built['text'],
            'parse_mode'=>'HTML',
            'disable_web_page_preview'=>true,
            'reply_markup'=>$built['reply_markup']
        ];
        if (!$reminder && intval($existingMessageId) <= 0) {
            $stmt = mysqli_prepare($conn, "SELECT message_id FROM telegram_adl_messages WHERE request_id=? AND chat_id=? AND bot_username=? LIMIT 1");
            if ($stmt) {
                $rid=intval($requestId); $botUsername=telegramAdlBotUsername(); mysqli_stmt_bind_param($stmt,'iss',$rid,$chatId,$botUsername); mysqli_stmt_execute($stmt);
                $result=mysqli_stmt_get_result($stmt); $row=$result?mysqli_fetch_assoc($result):null;
                $existingMessageId=intval($row['message_id']??0); mysqli_stmt_close($stmt);
            }
        }
        if (!$reminder && intval($existingMessageId) > 0) {
            $edit = telegramAdlApiRequest('editMessageText', array_merge($payload,['message_id'=>intval($existingMessageId)]));
            $description = strtolower((string)($edit['description'] ?? ''));
            if (!empty($edit['ok']) || strpos($description,'message is not modified') !== false) {
                telegramAdlUpsertMessage($conn,$requestId,$telegramUserId,$chatId,$existingMessageId,$built['status']);
                return ['ok'=>true,'result'=>$edit['result']??null];
            }
        }
        $send = telegramAdlApiRequest('sendMessage',$payload);
        if (!empty($send['ok'])) {
            $messageId = intval($send['result']['message_id'] ?? 0);
            if (!$reminder && $messageId > 0) telegramAdlUpsertMessage($conn,$requestId,$telegramUserId,$chatId,$messageId,$built['status']);
        }
        return $send;
    }
}

if (!function_exists('telegramAdlActiveLinks')) {
    function telegramAdlActiveLinks($conn) {
        $rows=[];
        if (!telegramAdlEnsureTables($conn)) return $rows;
        $botUsername=telegramAdlBotUsername();
        $stmt=mysqli_prepare($conn,"SELECT l.* FROM telegram_adl_links l INNER JOIN users u ON u.id=l.user_id WHERE l.status='ACTIVE' AND l.bot_username=? AND u.status='ACTIVE' AND UPPER(u.role) IN ('STAFF','MANAGER') AND UPPER(u.department)='ADL'");
        if (!$stmt) return $rows;
        mysqli_stmt_bind_param($stmt,'s',$botUsername); mysqli_stmt_execute($stmt);
        $result=mysqli_stmt_get_result($stmt);
        while ($result && ($row=mysqli_fetch_assoc($result))) $rows[]=$row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('telegramAdlNotifyRequest')) {
    function telegramAdlNotifyRequest($conn, $requestId) {
        if (!telegramAdlEnsureTables($conn)) return ['ok'=>false,'sent'=>0,'message'=>'Telegram ADL tables unavailable.'];
        $webhookReady=telegramAdlEnsureWebhookReady($conn,false);
        if (empty($webhookReady['ok'])) error_log('ORDESK Telegram ADL callback readiness warning: '.(string)($webhookReady['description']??'Unknown webhook error'));
        $sent=0;
        foreach (telegramAdlActiveLinks($conn) as $link) {
            $response=telegramAdlSendOrEditRequest($conn,$requestId,$link,0,false);
            if (!empty($response['ok'])) $sent++; else error_log('ORDESK Telegram ADL send failed: '.(string)($response['description']??'Unknown error'));
        }
        if ($sent>0 && supply_column_exists($conn,'office_supply_requests','adl_telegram_notified_at')) {
            $stmt=mysqli_prepare($conn,"UPDATE office_supply_requests SET adl_telegram_notified_at=COALESCE(adl_telegram_notified_at,NOW()) WHERE id=?");
            if ($stmt) { $requestId=intval($requestId); mysqli_stmt_bind_param($stmt,'i',$requestId); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
        }
        return ['ok'=>true,'sent'=>$sent,'message'=>'ADL Telegram notification processed.'];
    }
}

if (!function_exists('telegramAdlRefreshRequestMessages')) {
    function telegramAdlRefreshRequestMessages($conn, $requestId) {
        if (!telegramAdlEnsureTables($conn)) return 0;
        $stmt=mysqli_prepare($conn,"SELECT m.message_id,l.* FROM telegram_adl_messages m INNER JOIN telegram_adl_links l ON l.chat_id=m.chat_id AND l.bot_username=m.bot_username INNER JOIN users u ON u.id=l.user_id WHERE m.request_id=? AND m.bot_username=? AND l.status='ACTIVE' AND u.status='ACTIVE' AND UPPER(u.role) IN ('STAFF','MANAGER') AND UPPER(u.department)='ADL'");
        if (!$stmt) return 0;
        $requestId=intval($requestId); $botUsername=telegramAdlBotUsername(); mysqli_stmt_bind_param($stmt,'is',$requestId,$botUsername); mysqli_stmt_execute($stmt);
        $result=mysqli_stmt_get_result($stmt); $count=0;
        while ($result && ($row=mysqli_fetch_assoc($result))) {
            $response=telegramAdlSendOrEditRequest($conn,$requestId,$row,intval($row['message_id']),false);
            if (!empty($response['ok'])) $count++;
        }
        mysqli_stmt_close($stmt);
        return $count;
    }
}

if (!function_exists('telegramAdlLogDecision')) {
    function telegramAdlLogDecision($conn, $actor, $action, $requestNo, $details) {
        if (!supply_table_exists($conn,'activity_logs')) return;
        $uid=intval($actor['id']??0); $email=(string)($actor['email']??''); $role=(string)($actor['role']??''); $branch=(string)($actor['branch']??'');
        $module='ADMIN_SUPPLIES';
        $stmt=mysqli_prepare($conn,"INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt,'isssssss',$uid,$email,$role,$branch,$module,$action,$requestNo,$details);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
    }
}

if (!function_exists('telegramAdlApplyDecision')) {
    function telegramAdlApplyDecision($conn, $requestId, $decision, $notes, $actor, $source='ORDESK', $refreshMessages=true) {
        $decision=strtoupper(trim((string)$decision)); $notes=trim((string)$notes); $source=strtoupper(trim((string)$source));
        if (!in_array($decision,['APPROVE','DECLINE'],true)) return ['ok'=>false,'message'=>'Invalid ADL decision.'];
        if ($decision==='DECLINE' && $notes==='') return ['ok'=>false,'message'=>'Decline reason is required.'];
        $actorUserId=intval($actor['user_id']??($actor['id']??0));
        $validActor=telegramAdlLoadActor($conn,$actorUserId);
        if (!$validActor && $source==='ORDESK') {
            $actorId=intval($actor['id']??0);
            $stmt=mysqli_prepare($conn,"SELECT id,full_name,email,role,department,branch,status FROM users WHERE id=? AND UPPER(role)='ADMIN' AND UPPER(status)='ACTIVE' LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt,'i',$actorId); mysqli_stmt_execute($stmt);
                $result=mysqli_stmt_get_result($stmt); $validActor=$result?mysqli_fetch_assoc($result):null; mysqli_stmt_close($stmt);
            }
        }
        if (!$validActor) return ['ok'=>false,'message'=>'Only an active ADL account can decide this request.'];
        if (!in_array($source,['ORDESK','TELEGRAM'],true)) $source='ORDESK';

        mysqli_begin_transaction($conn);
        try {
            $request=telegramAdlGetRequest($conn,$requestId,true);
            if (!$request) throw new Exception('Supply request not found.');
            if (strtoupper((string)$request['status'])!=='PENDING_ADL_APPROVAL') {
                mysqli_rollback($conn);
                return ['ok'=>false,'stale'=>true,'message'=>'This request has already been processed.','request'=>$request];
            }
            $uid=intval($validActor['id']); $email=(string)$validActor['email']; $rid=intval($requestId);
            $itemDecision=$decision==='APPROVE'?'APPROVED':'DECLINED';
            $approvedExpr=$decision==='APPROVE'?'requested_qty':'0';
            $itemReason=$decision==='DECLINE'?$notes:'';
            $stmt=mysqli_prepare($conn,"UPDATE office_supply_request_items SET approved_qty={$approvedExpr},adl_decision=?,adl_decision_reason=NULLIF(?,''),adl_action_by=?,adl_action_email=?,adl_action_at=NOW(),adl_action_source=? WHERE request_id=?");
            if (!$stmt) throw new Exception('Unable to prepare ADL item decisions.');
            mysqli_stmt_bind_param($stmt,'ssissi',$itemDecision,$itemReason,$uid,$email,$source,$rid);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save ADL item decisions.');
            mysqli_stmt_close($stmt);
            $newStatus=$decision==='APPROVE'?'ADL_APPROVED':'ADL_REJECTED';
            $stmt=mysqli_prepare($conn,"UPDATE office_supply_requests SET status=?,adl_action_by=?,adl_action_email=?,adl_notes=NULLIF(?,''),adl_action_at=NOW(),adl_action_source=? WHERE id=? AND status='PENDING_ADL_APPROVAL'");
            if (!$stmt) throw new Exception('Unable to prepare ADL decision.');
            mysqli_stmt_bind_param($stmt,'sisssi',$newStatus,$uid,$email,$notes,$source,$rid);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt)!==1) throw new Exception('Unable to save ADL decision.');
            mysqli_stmt_close($stmt);
            mysqli_query($conn,"DELETE FROM telegram_adl_pending_declines WHERE request_id=".$rid);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            return ['ok'=>false,'message'=>$e->getMessage()];
        }
        telegramAdlLogDecision($conn,$validActor,'ADL_'.$decision,(string)$request['request_no'],'ADL '.$decision.' via '.$source.($notes!==''?' Reason: '.$notes:''));
        if (function_exists('telegramAdlClearItemReviewsByRequest')) telegramAdlClearItemReviewsByRequest($conn,$requestId);
        if ($refreshMessages) telegramAdlRefreshRequestMessages($conn,$requestId);
        return ['ok'=>true,'message'=>$decision==='APPROVE'?'Request approved and sent to Admin Office.':'Request declined. The Branch can view the ADL note.','status'=>$newStatus,'request'=>$request];
    }
}

if (!function_exists('telegramAdlStartDecline')) {
    function telegramAdlStartDecline($conn, $link, $requestId, $sourceMessageId=0) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $userId=intval($link['user_id']??0); $telegramUserId=(string)($link['telegram_user_id']??'0'); $chatId=(string)($link['chat_id']??'0'); $sourceMessageId=(string)intval($sourceMessageId);
        $expires=date('Y-m-d H:i:s',time()+15*60);
        $stmt=mysqli_prepare($conn,"INSERT INTO telegram_adl_pending_declines (user_id,telegram_user_id,chat_id,request_id,source_message_id,state,decline_note,expires_at) VALUES (?,?,?,?,?,'WAITING_REASON',NULL,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),chat_id=VALUES(chat_id),request_id=VALUES(request_id),source_message_id=VALUES(source_message_id),state='WAITING_REASON',decline_note=NULL,expires_at=VALUES(expires_at),updated_at=NOW()");
        if (!$stmt) return null;
        $requestId=intval($requestId); mysqli_stmt_bind_param($stmt,'ississ',$userId,$telegramUserId,$chatId,$requestId,$sourceMessageId,$expires);
        $ok=mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        if (!$ok) return null;
        return telegramAdlGetPendingDecline($conn,$telegramUserId,$requestId);
    }
}

if (!function_exists('telegramAdlGetPendingDecline')) {
    function telegramAdlGetPendingDecline($conn, $telegramUserId, $requestId=0, $pendingId=0) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $telegramUserId=(string)intval($telegramUserId);
        $requestId=intval($requestId);
        $pendingId=intval($pendingId);
        $sql="SELECT * FROM telegram_adl_pending_declines WHERE telegram_user_id=? AND expires_at>=NOW()";
        $types='s';
        $values=[$telegramUserId];
        if ($requestId>0) { $sql.=" AND request_id=?"; $types.='i'; $values[]=$requestId; }
        if ($pendingId>0) { $sql.=" AND id=?"; $types.='i'; $values[]=$pendingId; }
        $sql.=" ORDER BY updated_at DESC,id DESC LIMIT 1";
        $stmt=mysqli_prepare($conn,$sql);
        if (!$stmt) return null;
        if (count($values)===1) mysqli_stmt_bind_param($stmt,$types,$values[0]);
        elseif (count($values)===2) mysqli_stmt_bind_param($stmt,$types,$values[0],$values[1]);
        else mysqli_stmt_bind_param($stmt,$types,$values[0],$values[1],$values[2]);
        mysqli_stmt_execute($stmt);
        $result=mysqli_stmt_get_result($stmt); $row=$result?mysqli_fetch_assoc($result):null; mysqli_stmt_close($stmt);
        return $row;
    }
}

if (!function_exists('telegramAdlSetPendingNote')) {
    function telegramAdlSetPendingNote($conn, $pendingId, $note) {
        $note=trim((string)$note);
        if ($note==='' || strlen($note)>1000) return false;
        $stmt=mysqli_prepare($conn,"UPDATE telegram_adl_pending_declines SET state='READY_CONFIRM',decline_note=?,expires_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE),updated_at=NOW() WHERE id=? AND expires_at>=NOW()");
        if (!$stmt) return false;
        $pendingId=intval($pendingId); mysqli_stmt_bind_param($stmt,'si',$note,$pendingId); $ok=mysqli_stmt_execute($stmt)&&mysqli_stmt_affected_rows($stmt)===1; mysqli_stmt_close($stmt); return $ok;
    }
}

if (!function_exists('telegramAdlClearPendingDecline')) {
    function telegramAdlClearPendingDecline($conn, $telegramUserId, $requestId=0) {
        $telegramUserId=(string)intval($telegramUserId); $requestId=intval($requestId);
        $sql="DELETE FROM telegram_adl_pending_declines WHERE telegram_user_id=?".($requestId>0?' AND request_id=?':'');
        $stmt=mysqli_prepare($conn,$sql); if (!$stmt) return false;
        if ($requestId>0) mysqli_stmt_bind_param($stmt,'si',$telegramUserId,$requestId); else mysqli_stmt_bind_param($stmt,'s',$telegramUserId);
        $ok=mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); return $ok;
    }
}

if (!function_exists('telegramAdlClearPendingByRequest')) {
    function telegramAdlClearPendingByRequest($conn, $requestId) {
        if (!telegramAdlEnsureTables($conn)) return false;
        $stmt=mysqli_prepare($conn,"DELETE FROM telegram_adl_pending_declines WHERE request_id=?");
        if (!$stmt) return false;
        $requestId=intval($requestId); mysqli_stmt_bind_param($stmt,'i',$requestId); $ok=mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        if (function_exists('telegramAdlClearItemReviewsByRequest')) telegramAdlClearItemReviewsByRequest($conn,$requestId);
        return $ok;
    }
}


/* PATCH 260: Exception-based per-item ADL review. All items start approved; ADL changes only exceptions. */
if (!function_exists('telegramAdlClearItemReview')) {
    function telegramAdlClearItemReview($conn, $telegramUserId, $requestId=0) {
        if (!telegramAdlEnsureTables($conn)) return false;
        $telegramUserId=(string)intval($telegramUserId); $requestId=intval($requestId);
        $sql="SELECT id FROM telegram_adl_item_reviews WHERE telegram_user_id=?".($requestId>0?' AND request_id=?':'')." LIMIT 1";
        $stmt=mysqli_prepare($conn,$sql); if (!$stmt) return false;
        if ($requestId>0) mysqli_stmt_bind_param($stmt,'si',$telegramUserId,$requestId); else mysqli_stmt_bind_param($stmt,'s',$telegramUserId);
        mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt); $row=$res?mysqli_fetch_assoc($res):null; mysqli_stmt_close($stmt);
        if (!$row) return true;
        $reviewId=intval($row['id']);
        mysqli_query($conn,"DELETE FROM telegram_adl_item_review_items WHERE review_id={$reviewId}");
        mysqli_query($conn,"DELETE FROM telegram_adl_item_reviews WHERE id={$reviewId}");
        return true;
    }
}

if (!function_exists('telegramAdlClearItemReviewsByRequest')) {
    function telegramAdlClearItemReviewsByRequest($conn, $requestId) {
        if (!telegramAdlEnsureTables($conn)) return false;
        $requestId=intval($requestId); if ($requestId<=0) return false;
        $ids=[];
        $stmt=mysqli_prepare($conn,"SELECT id FROM telegram_adl_item_reviews WHERE request_id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt,'i',$requestId); mysqli_stmt_execute($stmt);
            $res=mysqli_stmt_get_result($stmt); while($res&&($row=mysqli_fetch_assoc($res))) $ids[]=intval($row['id']);
            mysqli_stmt_close($stmt);
        }
        foreach($ids as $reviewId) mysqli_query($conn,"DELETE FROM telegram_adl_item_review_items WHERE review_id={$reviewId}");
        $stmt=mysqli_prepare($conn,"DELETE FROM telegram_adl_item_reviews WHERE request_id=?");
        if(!$stmt) return false; mysqli_stmt_bind_param($stmt,'i',$requestId); $ok=mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); return $ok;
    }
}

if (!function_exists('telegramAdlGetItemReview')) {
    function telegramAdlGetItemReview($conn, $telegramUserId, $requestId=0) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $telegramUserId=(string)intval($telegramUserId); $requestId=intval($requestId);
        $sql="SELECT rv.*,r.request_no,r.status AS request_status FROM telegram_adl_item_reviews rv INNER JOIN office_supply_requests r ON r.id=rv.request_id WHERE rv.telegram_user_id=? AND rv.expires_at>=NOW()".($requestId>0?' AND rv.request_id=?':'')." LIMIT 1";
        $stmt=mysqli_prepare($conn,$sql); if (!$stmt) return null;
        if ($requestId>0) mysqli_stmt_bind_param($stmt,'si',$telegramUserId,$requestId); else mysqli_stmt_bind_param($stmt,'s',$telegramUserId);
        mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt); $row=$res?mysqli_fetch_assoc($res):null; mysqli_stmt_close($stmt); return $row;
    }
}

if (!function_exists('telegramAdlGetReviewItems')) {
    function telegramAdlGetReviewItems($conn, $reviewId) {
        $rows=[]; $reviewId=intval($reviewId);
        $stmt=mysqli_prepare($conn,"SELECT rvri.*,ri.requested_qty,si.item_description,si.uom,si.category,si.is_accountable,ri.usage_reason,ri.assigned_to FROM telegram_adl_item_review_items rvri INNER JOIN office_supply_request_items ri ON ri.id=rvri.request_item_id INNER JOIN office_supply_items si ON si.id=ri.supply_item_id WHERE rvri.review_id=? ORDER BY si.category,si.item_description,ri.id");
        if (!$stmt) return $rows; mysqli_stmt_bind_param($stmt,'i',$reviewId); mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt);
        while ($res && ($row=mysqli_fetch_assoc($res))) $rows[]=$row; mysqli_stmt_close($stmt); return $rows;
    }
}

if (!function_exists('telegramAdlStartItemReview')) {
    function telegramAdlStartItemReview($conn, $link, $requestId, $sourceMessageId=0) {
        if (!telegramAdlEnsureTables($conn)) return null;
        $request=telegramAdlGetRequest($conn,$requestId,false);
        if (!$request || strtoupper((string)$request['status'])!=='PENDING_ADL_APPROVAL') return null;
        $telegramUserId=(string)($link['telegram_user_id']??'0'); $chatId=(string)($link['chat_id']??'0'); $userId=intval($link['user_id']??0);
        telegramAdlClearPendingDecline($conn,$telegramUserId);
        telegramAdlClearItemReview($conn,$telegramUserId);
        $expires=date('Y-m-d H:i:s',time()+30*60); $sourceMessageId=(string)intval($sourceMessageId); $rid=intval($requestId);
        $stmt=mysqli_prepare($conn,"INSERT INTO telegram_adl_item_reviews (user_id,telegram_user_id,chat_id,request_id,source_message_id,state,current_request_item_id,expires_at) VALUES (?,?,?,?,?,'REVIEWING',NULL,?)");
        if (!$stmt) return null; mysqli_stmt_bind_param($stmt,'ississ',$userId,$telegramUserId,$chatId,$rid,$sourceMessageId,$expires);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); return null; }
        $reviewId=intval(mysqli_insert_id($conn)); mysqli_stmt_close($stmt);
        $items=(array)$request['items'];
        if (!$items) {
            error_log('ORDESK Telegram ADL item review start failed: request '.$rid.' has no request items.');
            telegramAdlClearItemReview($conn,$telegramUserId,$rid);
            return null;
        }
        $ins=mysqli_prepare($conn,"INSERT INTO telegram_adl_item_review_items (review_id,request_item_id,decision,approved_qty,decline_reason) VALUES (?,?,'APPROVED',?,NULL)");
        if (!$ins) {
            error_log('ORDESK Telegram ADL item review prepare failed: '.mysqli_error($conn));
            telegramAdlClearItemReview($conn,$telegramUserId,$rid);
            return null;
        }
        foreach ($items as $item) {
            $itemId=intval($item['request_item_id']??0);
            $qty=(float)($item['requested_qty']??0);
            if ($itemId<=0) {
                error_log('ORDESK Telegram ADL item review start failed: request '.$rid.' contains an invalid request item id.');
                mysqli_stmt_close($ins);
                telegramAdlClearItemReview($conn,$telegramUserId,$rid);
                return null;
            }
            mysqli_stmt_bind_param($ins,'iid',$reviewId,$itemId,$qty);
            if (!mysqli_stmt_execute($ins)) {
                error_log('ORDESK Telegram ADL item review item insert failed for request '.$rid.' item '.$itemId.': '.mysqli_stmt_error($ins));
                mysqli_stmt_close($ins);
                telegramAdlClearItemReview($conn,$telegramUserId,$rid);
                return null;
            }
        }
        mysqli_stmt_close($ins);
        $review=telegramAdlGetItemReview($conn,$telegramUserId,$rid);
        if (!$review) error_log('ORDESK Telegram ADL item review start failed: review session could not be reloaded for request '.$rid.'.');
        return $review;
    }
}

if (!function_exists('telegramAdlSetReviewState')) {
    function telegramAdlSetReviewState($conn, $reviewId, $state='REVIEWING', $requestItemId=0) {
        $reviewId=intval($reviewId); $requestItemId=intval($requestItemId); $state=strtoupper(trim((string)$state));
        if (!in_array($state,['REVIEWING','WAITING_ITEM_REASON','WAITING_ITEM_QTY'],true)) return false;
        $stmt=mysqli_prepare($conn,"UPDATE telegram_adl_item_reviews SET state=?,current_request_item_id=NULLIF(?,0),expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE),updated_at=NOW() WHERE id=?");
        if (!$stmt) return false; mysqli_stmt_bind_param($stmt,'sii',$state,$requestItemId,$reviewId); $ok=mysqli_stmt_execute($stmt)&&mysqli_stmt_affected_rows($stmt)>=0; mysqli_stmt_close($stmt); return $ok;
    }
}

if (!function_exists('telegramAdlUpdateReviewItem')) {
    function telegramAdlUpdateReviewItem($conn, $reviewId, $requestItemId, $decision, $approvedQty=null, $reason='') {
        $reviewId=intval($reviewId); $requestItemId=intval($requestItemId); $decision=strtoupper(trim((string)$decision)); $reason=trim((string)$reason);
        if (!in_array($decision,['APPROVED','ADJUSTED','DECLINED'],true)) return ['ok'=>false,'message'=>'Invalid item decision.'];
        $stmt=mysqli_prepare($conn,"SELECT rvri.id,ri.requested_qty FROM telegram_adl_item_review_items rvri INNER JOIN office_supply_request_items ri ON ri.id=rvri.request_item_id WHERE rvri.review_id=? AND rvri.request_item_id=? LIMIT 1");
        if (!$stmt) return ['ok'=>false,'message'=>'Unable to load item.']; mysqli_stmt_bind_param($stmt,'ii',$reviewId,$requestItemId); mysqli_stmt_execute($stmt); $res=mysqli_stmt_get_result($stmt); $row=$res?mysqli_fetch_assoc($res):null; mysqli_stmt_close($stmt);
        if (!$row) return ['ok'=>false,'message'=>'Review item not found.']; $requested=(float)$row['requested_qty'];
        if ($decision==='APPROVED') { $approvedQty=$requested; $reason=''; }
        elseif ($decision==='DECLINED') { $approvedQty=0; if ($reason==='') return ['ok'=>false,'message'=>'Decline reason is required.']; }
        else { $approvedQty=(float)$approvedQty; if ($approvedQty<=0 || $approvedQty>$requested) return ['ok'=>false,'message'=>'Approved quantity must be greater than 0 and not exceed the requested quantity.']; if (abs($approvedQty-$requested)<0.00001) { $decision='APPROVED'; $reason=''; } }
        if (strlen($reason)>500) $reason=substr($reason,0,500);
        $stmt=mysqli_prepare($conn,"UPDATE telegram_adl_item_review_items SET decision=?,approved_qty=?,decline_reason=NULLIF(?,''),updated_at=NOW() WHERE review_id=? AND request_item_id=?");
        if (!$stmt) return ['ok'=>false,'message'=>'Unable to save item decision.']; mysqli_stmt_bind_param($stmt,'sdsii',$decision,$approvedQty,$reason,$reviewId,$requestItemId); $ok=mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); return ['ok'=>$ok,'message'=>$ok?'Item decision updated.':'Unable to save item decision.'];
    }
}

if (!function_exists('telegramAdlReviewPageForItem')) {
    function telegramAdlReviewPageForItem($items, $requestItemId, $perPage=5) {
        foreach ((array)$items as $i=>$item) if (intval($item['request_item_id']??0)===intval($requestItemId)) return intdiv($i,max(1,intval($perPage)))+1; return 1;
    }
}

if (!function_exists('telegramAdlReviewListPayload')) {
    function telegramAdlReviewListPayload($conn, $review, $page=1) {
        $items=telegramAdlGetReviewItems($conn,intval($review['id'])); $perPage=5; $total=count($items); $pages=max(1,(int)ceil($total/$perPage)); $page=max(1,min($pages,intval($page)));
        $slice=array_slice($items,($page-1)*$perPage,$perPage); $approved=0;$adjusted=0;$declined=0;
        foreach ($items as $it) { $d=strtoupper((string)$it['decision']); if ($d==='DECLINED')$declined++; elseif($d==='ADJUSTED')$adjusted++; else $approved++; }
        $text="<b>Review / Change Items</b>\n\n<b>".telegramAdlHtml($review['request_no']??'Supply Request')."</b>\nEverything starts as ✅ Approved. Tap only the item you want to change.\n\n✅ Approved: <b>{$approved}</b>  •  ✏️ Adjusted: <b>{$adjusted}</b>  •  ❌ Declined: <b>{$declined}</b>";
        if ($pages>1) $text.="\nPage {$page} of {$pages}";
        $kb=[];
        foreach ($slice as $it) {
            $d=strtoupper((string)$it['decision']); $icon=$d==='DECLINED'?'❌':($d==='ADJUSTED'?'✏️':'✅'); $q=(float)$it['approved_qty']; $rq=(float)$it['requested_qty'];
            $qty=abs($q-round($q))<.00001?number_format($q,0):number_format($q,2); $rqty=abs($rq-round($rq))<.00001?number_format($rq,0):number_format($rq,2);
            $suffix=$d==='DECLINED'?'Declined':($d==='ADJUSTED'?"{$qty}/{$rqty} ".telegramAdlClip($it['uom'],12):"{$rqty} ".telegramAdlClip($it['uom'],12));
            $label=$icon.' '.telegramAdlClip($it['item_description'],30).' · '.$suffix;
            $kb[]=[['text'=>$label,'callback_data'=>telegramAdlBuildCallbackData('ri',intval($review['request_id']),(string)intval($it['request_item_id']))]];
        }
        if ($pages>1) { $nav=[]; if($page>1)$nav[]=['text'=>'‹ Prev','callback_data'=>telegramAdlBuildCallbackData('rp',intval($review['request_id']),(string)($page-1))]; $nav[]=['text'=>$page.'/'.$pages,'callback_data'=>telegramAdlBuildCallbackData('rp',intval($review['request_id']),(string)$page)]; if($page<$pages)$nav[]=['text'=>'Next ›','callback_data'=>telegramAdlBuildCallbackData('rp',intval($review['request_id']),(string)($page+1))]; $kb[]=$nav; }
        $kb[]=[['text'=>'✅ Confirm Decision','callback_data'=>telegramAdlBuildCallbackData('rs',intval($review['request_id']))]];
        $kb[]=[['text'=>'Cancel Review','callback_data'=>telegramAdlBuildCallbackData('rc',intval($review['request_id']))]];
        return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$kb],'page'=>$page];
    }
}

if (!function_exists('telegramAdlReviewDeclineReasonPayload')) {
    function telegramAdlReviewDeclineReasonPayload($conn, $review, $requestItemId) {
        $items=telegramAdlGetReviewItems($conn,intval($review['id'])); $selected=null;
        foreach($items as $it){if(intval($it['request_item_id'])===intval($requestItemId)){$selected=$it;break;}}
        if(!$selected)return null;
        $rid=intval($review['request_id']); $iid=intval($selected['request_item_id']);
        $text="<b>Why is this item declined?</b>\n\n<b>".telegramAdlHtml($selected['item_description'])."</b>\nChoose the closest reason. The Branch will see this reason.";
        $kb=[
            [['text'=>'Not Approved','callback_data'=>telegramAdlBuildCallbackData('rr',$rid,$iid.'-na')],['text'=>'Not Needed','callback_data'=>telegramAdlBuildCallbackData('rr',$rid,$iid.'-nn')]],
            [['text'=>'Incorrect Request','callback_data'=>telegramAdlBuildCallbackData('rr',$rid,$iid.'-ir')],['text'=>'Other','callback_data'=>telegramAdlBuildCallbackData('rr',$rid,$iid.'-ot')]],
            [['text'=>'← Back to Item','callback_data'=>telegramAdlBuildCallbackData('ri',$rid,(string)$iid)]]
        ];
        return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$kb]];
    }
}

if (!function_exists('telegramAdlReviewConfirmPayload')) {
    function telegramAdlReviewConfirmPayload($conn, $review) {
        $items=telegramAdlGetReviewItems($conn,intval($review['id']));
        $approved=0;$adjusted=0;$declined=0;$exceptions=[];
        foreach($items as $it){
            $d=strtoupper((string)$it['decision']);
            if($d==='DECLINED'){
                $declined++;
                $reason=trim((string)$it['decline_reason']);
                $exceptions[]='❌ '.telegramAdlHtml($it['item_description']).' — '.telegramAdlHtml($reason!==''?$reason:'Declined');
            }elseif($d==='ADJUSTED'){
                $adjusted++;
                $aq=(float)$it['approved_qty'];$rq=(float)$it['requested_qty'];
                $aqt=abs($aq-round($aq))<.00001?number_format($aq,0):number_format($aq,2);
                $rqt=abs($rq-round($rq))<.00001?number_format($rq,0):number_format($rq,2);
                $exceptions[]='✏️ '.telegramAdlHtml($it['item_description']).' — '.$aqt.' of '.$rqt.' approved';
            }else{$approved++;}
        }
        $text="<b>Final Review</b>\n\n<b>".telegramAdlHtml($review['request_no']??'Supply Request')."</b>\n✅ Approved: <b>{$approved}</b>  •  ✏️ Adjusted: <b>{$adjusted}</b>  •  ❌ Declined: <b>{$declined}</b>";
        if($exceptions){$text.="\n\n<b>Changes</b>\n".implode("\n",$exceptions);}else{$text.="\n\nAll requested items will be approved.";}
        $text.="\n\nConfirm only when the summary is correct.";
        $rid=intval($review['request_id']);
        $kb=[[['text'=>'✅ Confirm & Send','callback_data'=>telegramAdlBuildCallbackData('rf',$rid)]],[['text'=>'← Back to Review','callback_data'=>telegramAdlBuildCallbackData('rb',$rid,'1')]]];
        return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$kb]];
    }
}

if (!function_exists('telegramAdlReviewItemPayload')) {
    function telegramAdlReviewItemPayload($conn, $review, $requestItemId) {
        $items=telegramAdlGetReviewItems($conn,intval($review['id'])); $selected=null;$position=0; foreach($items as $i=>$it){if(intval($it['request_item_id'])===intval($requestItemId)){$selected=$it;$position=$i+1;break;}}
        if(!$selected)return null; $requested=(float)$selected['requested_qty'];$approved=(float)$selected['approved_qty'];$d=strtoupper((string)$selected['decision']);
        $rq=abs($requested-round($requested))<.00001?number_format($requested,0):number_format($requested,2);$aq=abs($approved-round($approved))<.00001?number_format($approved,0):number_format($approved,2);
        $decision=$d==='DECLINED'?'❌ Declined':($d==='ADJUSTED'?"✏️ {$aq} of {$rq} approved":'✅ Approve full quantity');
        $text="<b>Review Item {$position} of ".count($items)."</b>\n\n<b>".telegramAdlHtml($selected['item_description'])."</b>\nRequested: <b>{$rq} ".telegramAdlHtml($selected['uom'])."</b>\nCurrent: <b>{$decision}</b>";
        if($d==='DECLINED' && trim((string)$selected['decline_reason'])!=='')$text.="\nReason: ".telegramAdlHtml($selected['decline_reason']);
        if(intval($selected['is_accountable'])===1)$text.="\n\nAccountable: ".telegramAdlHtml(($selected['usage_reason']?:'-').' • Assigned: '.($selected['assigned_to']?:'-'));
        $rid=intval($review['request_id']);$iid=(string)intval($selected['request_item_id']);$page=telegramAdlReviewPageForItem($items,$selected['request_item_id'],5);
        $kb=[[['text'=>'✅ Approve Full','callback_data'=>telegramAdlBuildCallbackData('ra',$rid,$iid)],['text'=>'✏️ Adjust Qty','callback_data'=>telegramAdlBuildCallbackData('rq',$rid,$iid)]],[['text'=>'❌ Decline','callback_data'=>telegramAdlBuildCallbackData('rd',$rid,$iid)]],[['text'=>'← Back to Items','callback_data'=>telegramAdlBuildCallbackData('rb',$rid,(string)$page)]]];
        return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$kb],'page'=>$page];
    }
}

if (!function_exists('telegramAdlSendReviewPayload')) {
    function telegramAdlSendReviewPayload($conn, $review, $payload) {
        $chatId=(string)$review['chat_id']; $messageId=intval($review['review_message_id']??0);
        $api=['chat_id'=>$chatId,'text'=>$payload['text'],'parse_mode'=>'HTML','disable_web_page_preview'=>true,'reply_markup'=>$payload['reply_markup']];
        if($messageId>0){$res=telegramAdlApiRequest('editMessageText',array_merge($api,['message_id'=>$messageId]));$desc=strtolower((string)($res['description']??''));if(!empty($res['ok'])||strpos($desc,'message is not modified')!==false)return $res;}
        $res=telegramAdlApiRequest('sendMessage',$api); if(!empty($res['ok'])){$newId=intval($res['result']['message_id']??0);$reviewId=intval($review['id']);if($newId>0)mysqli_query($conn,"UPDATE telegram_adl_item_reviews SET review_message_id={$newId},updated_at=NOW() WHERE id={$reviewId}");} return $res;
    }
}

if (!function_exists('telegramAdlApplyItemReview')) {
    function telegramAdlApplyItemReview($conn, $review, $actor, $source='TELEGRAM') {
        $requestId=intval($review['request_id']??0);$reviewId=intval($review['id']??0);$source=strtoupper(trim((string)$source));if(!in_array($source,['TELEGRAM','ORDESK'],true))$source='TELEGRAM';
        $actorUserId=intval($actor['user_id']??($actor['id']??0));$validActor=telegramAdlLoadActor($conn,$actorUserId);if(!$validActor)return ['ok'=>false,'message'=>'Only an active ADL account can decide this request.'];
        mysqli_begin_transaction($conn);
        try{
            $request=telegramAdlGetRequest($conn,$requestId,true);if(!$request)throw new Exception('Supply request not found.');if(strtoupper((string)$request['status'])!=='PENDING_ADL_APPROVAL'){mysqli_rollback($conn);return ['ok'=>false,'stale'=>true,'message'=>'This request has already been processed.'];}
            $items=telegramAdlGetReviewItems($conn,$reviewId);if(!$items || count($items)!==count((array)$request['items']))throw new Exception('Item review is incomplete. Start Review Items again.');
            $uid=intval($validActor['id']);$email=(string)$validActor['email'];$full=0;$adjusted=0;$declined=0;$anyApproved=false;$summary=[];
            $stmt=mysqli_prepare($conn,"UPDATE office_supply_request_items SET approved_qty=?,adl_decision=?,adl_decision_reason=NULLIF(?,''),adl_action_by=?,adl_action_email=?,adl_action_at=NOW(),adl_action_source=? WHERE id=? AND request_id=?");if(!$stmt)throw new Exception('Unable to prepare item decisions.');
            foreach($items as $it){$decision=strtoupper((string)$it['decision']);$approved=(float)$it['approved_qty'];$requested=(float)$it['requested_qty'];$reason=trim((string)$it['decline_reason']);$iid=intval($it['request_item_id']);
                if($decision==='DECLINED'){if($reason==='')throw new Exception('Every declined item needs a reason.');$approved=0;$declined++;$summary[]=$it['item_description'].' — Declined: '.$reason;}
                elseif($decision==='ADJUSTED'){if($approved<=0||$approved>=$requested)throw new Exception('Adjusted quantity is invalid for '.$it['item_description'].'.');$adjusted++;$anyApproved=true;$summary[]=$it['item_description'].' — Approved '.$approved.' of '.$requested;}
                else{$decision='APPROVED';$approved=$requested;$reason='';$full++;$anyApproved=true;}
                mysqli_stmt_bind_param($stmt,'dssissii',$approved,$decision,$reason,$uid,$email,$source,$iid,$requestId);if(!mysqli_stmt_execute($stmt))throw new Exception('Unable to save decision for '.$it['item_description'].'.');
            }mysqli_stmt_close($stmt);
            if(!$anyApproved)$newStatus='ADL_REJECTED';elseif($declined>0||$adjusted>0)$newStatus='ADL_PARTIALLY_APPROVED';else$newStatus='ADL_APPROVED';
            $note=$newStatus==='ADL_PARTIALLY_APPROVED'?'Item review: '.$full.' approved, '.$adjusted.' adjusted, '.$declined.' declined.':($newStatus==='ADL_REJECTED'?'All requested items were declined during item review.':'');
            $rid=$requestId;$stmt=mysqli_prepare($conn,"UPDATE office_supply_requests SET status=?,adl_action_by=?,adl_action_email=?,adl_notes=NULLIF(?,''),adl_action_at=NOW(),adl_action_source=? WHERE id=? AND status='PENDING_ADL_APPROVAL'");if(!$stmt)throw new Exception('Unable to prepare final item review.');mysqli_stmt_bind_param($stmt,'sisssi',$newStatus,$uid,$email,$note,$source,$rid);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Unable to save final item review.');mysqli_stmt_close($stmt);
            mysqli_query($conn,"DELETE FROM telegram_adl_pending_declines WHERE request_id={$rid}");mysqli_query($conn,"DELETE FROM telegram_adl_item_review_items WHERE review_id={$reviewId}");mysqli_query($conn,"DELETE FROM telegram_adl_item_reviews WHERE id={$reviewId}");mysqli_commit($conn);
        }catch(Throwable $e){mysqli_rollback($conn);return ['ok'=>false,'message'=>$e->getMessage()];}
        if (function_exists('telegramAdlClearItemReviewsByRequest')) telegramAdlClearItemReviewsByRequest($conn,$requestId);
        $details='ADL item review via '.$source.': '.$full.' approved, '.$adjusted.' adjusted, '.$declined.' declined.';if($summary)$details.=' '.implode(' | ',$summary);telegramAdlLogDecision($conn,$validActor,'ADL_ITEM_REVIEW',(string)$request['request_no'],$details);telegramAdlRefreshRequestMessages($conn,$requestId);
        $message=$newStatus==='ADL_APPROVED'?'All items approved and sent to Admin Office.':($newStatus==='ADL_REJECTED'?'All items declined. The Branch can view the item reasons.':'Mixed decision saved. Approved items were sent to Admin Office.');
        return ['ok'=>true,'message'=>$message,'status'=>$newStatus,'summary'=>['approved'=>$full,'adjusted'=>$adjusted,'declined'=>$declined],'exceptions'=>$summary];
    }
}

if (!function_exists('telegramAdlSendPendingRequests')) {
    function telegramAdlSendPendingRequests($conn, $link, $limit=20) {
        $webhookReady=telegramAdlEnsureWebhookReady($conn,false);
        if (empty($webhookReady['ok'])) error_log('ORDESK Telegram ADL callback readiness warning: '.(string)($webhookReady['description']??'Unknown webhook error'));
        $limit=max(1,min(50,intval($limit))); $sent=0;
        $result=mysqli_query($conn,"SELECT id FROM office_supply_requests WHERE status='PENDING_ADL_APPROVAL' ORDER BY created_at ASC,id ASC LIMIT {$limit}");
        while ($result && ($row=mysqli_fetch_assoc($result))) {
            $response=telegramAdlSendOrEditRequest($conn,intval($row['id']),$link,0,false);
            if (!empty($response['ok'])) { $sent++; $rid=intval($row['id']); mysqli_query($conn,"UPDATE office_supply_requests SET adl_telegram_notified_at=COALESCE(adl_telegram_notified_at,NOW()) WHERE id={$rid}"); }
        }
        return $sent;
    }
}

if (!function_exists('telegramAdlDispatchUnsentRequests')) {
    function telegramAdlDispatchUnsentRequests($conn, $limit=5) {
        static $ran=false; if ($ran) return 0; $ran=true;
        if (!telegramAdlEnsureTables($conn)) return 0;
        $webhookReady=telegramAdlEnsureWebhookReady($conn,false);
        if (empty($webhookReady['ok'])) error_log('ORDESK Telegram ADL callback readiness warning: '.(string)($webhookReady['description']??'Unknown webhook error'));
        if (!telegramAdlAcquireTaskSlot($conn,'dispatch_missing',30)) return 0;
        $lockResult=mysqli_query($conn,"SELECT GET_LOCK('ordesk_adl_supply_dispatch',0) AS locked");
        $lockRow=$lockResult?mysqli_fetch_assoc($lockResult):null;
        if (intval($lockRow['locked']??0)!==1) return 0;
        $sent=0;
        try {
            $limit=max(1,min(20,intval($limit)));
            $botEsc=mysqli_real_escape_string($conn,telegramAdlBotUsername());
            $result=mysqli_query($conn,"SELECT r.id FROM office_supply_requests r WHERE r.status='PENDING_ADL_APPROVAL' AND r.created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) AND EXISTS (SELECT 1 FROM telegram_adl_links l INNER JOIN users u ON u.id=l.user_id WHERE l.status='ACTIVE' AND l.bot_username='{$botEsc}' AND u.status='ACTIVE' AND UPPER(u.role) IN ('STAFF','MANAGER') AND UPPER(u.department)='ADL' AND NOT EXISTS (SELECT 1 FROM telegram_adl_messages m WHERE m.request_id=r.id AND m.chat_id=l.chat_id AND m.bot_username='{$botEsc}')) ORDER BY r.created_at ASC LIMIT {$limit}");
            while ($result && ($row=mysqli_fetch_assoc($result))) {
                $response=telegramAdlNotifyRequest($conn,intval($row['id']));
                if (intval($response['sent']??0)>0) $sent++;
            }
        } finally {
            mysqli_query($conn,"SELECT RELEASE_LOCK('ordesk_adl_supply_dispatch')");
        }
        return $sent;
    }
}

if (!function_exists('telegramAdlRefreshStaleMessages')) {
    function telegramAdlRefreshStaleMessages($conn, $limit=8) {
        static $ran=false; if ($ran) return 0; $ran=true;
        if (!telegramAdlEnsureTables($conn)) return 0;
        if (!telegramAdlAcquireTaskSlot($conn,'refresh_stale',30)) return 0;
        $limit=max(1,min(20,intval($limit)));
        $botEsc=mysqli_real_escape_string($conn,telegramAdlBotUsername());
        $result=mysqli_query($conn,"SELECT DISTINCT m.request_id FROM telegram_adl_messages m INNER JOIN office_supply_requests r ON r.id=m.request_id WHERE m.bot_username='{$botEsc}' AND (COALESCE(m.last_status,'')<>COALESCE(r.status,'') OR COALESCE(m.message_version,0)<281) ORDER BY r.updated_at ASC LIMIT {$limit}");
        $count=0;
        while ($result && ($row=mysqli_fetch_assoc($result))) {
            if (telegramAdlRefreshRequestMessages($conn,intval($row['request_id']))>0) $count++;
        }
        return $count;
    }
}

if (!function_exists('telegramAdlSendDueReminders')) {
    function telegramAdlSendDueReminders($conn, $limit=10) {
        static $ran=false; if ($ran) return 0; $ran=true;
        if (!telegramAdlEnsureTables($conn)) return 0;
        if (!telegramAdlAcquireTaskSlot($conn,'send_reminders',600)) return 0;
        $lockResult=mysqli_query($conn,"SELECT GET_LOCK('ordesk_adl_supply_reminder',0) AS locked");
        $lockRow=$lockResult?mysqli_fetch_assoc($lockResult):null;
        if (intval($lockRow['locked']??0)!==1) return 0;
        $sentRequests=0;
        try {
            $limit=max(1,min(20,intval($limit)));
            $result=mysqli_query($conn,"SELECT id FROM office_supply_requests WHERE status='PENDING_ADL_APPROVAL' AND created_at<=DATE_SUB(NOW(),INTERVAL 24 HOUR) AND adl_telegram_reminded_at IS NULL ORDER BY created_at ASC LIMIT {$limit}");
            $links=telegramAdlActiveLinks($conn);
            while ($result && ($row=mysqli_fetch_assoc($result))) {
                $rid=intval($row['id']); $sent=0;
                foreach ($links as $link) {
                    $response=telegramAdlSendOrEditRequest($conn,$rid,$link,0,true);
                    if (!empty($response['ok'])) $sent++;
                }
                if ($sent>0) {
                    $stmt=mysqli_prepare($conn,"UPDATE office_supply_requests SET adl_telegram_reminded_at=NOW() WHERE id=? AND adl_telegram_reminded_at IS NULL");
                    if ($stmt) { mysqli_stmt_bind_param($stmt,'i',$rid); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
                    $sentRequests++;
                }
            }
        } finally {
            mysqli_query($conn,"SELECT RELEASE_LOCK('ordesk_adl_supply_reminder')");
        }
        return $sentRequests;
    }
}
?>
