<?php
/* V2.1028: background Web Push (VAPID, payload-less). Subscriptions + outbox; sender is injectable so tests can stub it. */
require_once __DIR__ . "/personnel_access.php";

if (!function_exists("ordesk_push_ensure_schema")) {
    function ordesk_push_ensure_schema($conn) {
        static $ensured = null;
        if ($ensured !== null) return $ensured;
        if (!$conn) return false;
        $a = mysqli_query($conn, "CREATE TABLE IF NOT EXISTS ordesk_push_subscriptions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            endpoint_hash CHAR(64) NOT NULL,
            endpoint TEXT NOT NULL,
            p256dh VARCHAR(255) NOT NULL,
            auth_key VARCHAR(64) NOT NULL,
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            last_outbox_id INT NOT NULL DEFAULT 0,
            fail_count INT NOT NULL DEFAULT 0,
            last_ok_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_push_endpoint (endpoint_hash),
            KEY idx_push_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $b = mysqli_query($conn, "CREATE TABLE IF NOT EXISTS ordesk_push_outbox (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            event_key VARCHAR(64) NOT NULL,
            title VARCHAR(190) NOT NULL DEFAULT '',
            body VARCHAR(500) NOT NULL DEFAULT '',
            url VARCHAR(500) NOT NULL DEFAULT '',
            silent TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_push_user_event (user_id, event_key),
            KEY idx_push_outbox_user (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return $ensured = ($a !== false && $b !== false);
    }
}

/* Prepared statement helper: returns the executed mysqli_stmt, or null on failure. */
if (!function_exists("ordesk_push_q")) {
    function ordesk_push_q($conn, $sql, $types = "", $params = []) {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return null;
        if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
        return mysqli_stmt_execute($stmt) ? $stmt : null;
    }
}

if (!function_exists("ordesk_push_b64u")) {
    function ordesk_push_b64u($bin) { return rtrim(strtr(base64_encode($bin), "+/", "-_"), "="); }
}

/* Secrets file returns ['VAPID_PUBLIC','VAPID_PRIVATE_PEM','VAPID_SUBJECT', optional ORDESK_DB_*]. [] when missing/invalid. */
if (!function_exists("ordesk_push_config")) {
    function ordesk_push_config() {
        static $cfg = null;
        if ($cfg !== null) return $cfg;
        $file = defined("ORDESK_PUSH_SECRETS_FILE") ? ORDESK_PUSH_SECRETS_FILE : __DIR__ . "/../private_storage/ordesk_push_secrets.php";
        $cfg = [];
        if (is_file($file)) {
            $data = @include $file;
            if (is_array($data) && !empty($data["VAPID_PUBLIC"]) && !empty($data["VAPID_PRIVATE_PEM"])) $cfg = $data;
        }
        return $cfg;
    }
}

if (!function_exists("ordesk_push_public_key")) {
    function ordesk_push_public_key() {
        $cfg = ordesk_push_config();
        return $cfg ? (string)$cfg["VAPID_PUBLIC"] : "";
    }
}

/* Returns ['public' => base64url 65-byte point, 'private_pem' => PEM] or null. */
if (!function_exists("ordesk_push_vapid_keys_generate")) {
    function ordesk_push_vapid_keys_generate() {
        $key = openssl_pkey_new(["curve_name" => "prime256v1", "private_key_type" => OPENSSL_KEYTYPE_EC]);
        if (!$key || !openssl_pkey_export($key, $pem)) return null;
        $ec = openssl_pkey_get_details($key)["ec"] ?? null;
        if (!$ec) return null;
        $point = "\x04" . str_pad($ec["x"], 32, "\0", STR_PAD_LEFT) . str_pad($ec["y"], 32, "\0", STR_PAD_LEFT);
        return ["public" => ordesk_push_b64u($point), "private_pem" => $pem];
    }
}

/* ES256 signature: openssl gives DER (SEQUENCE{INTEGER r, INTEGER s}), JWT needs raw 64-byte R||S. */
if (!function_exists("ordesk_push_der_to_raw")) {
    function ordesk_push_der_to_raw($der) {
        $o = 2 + ((ord($der[1]) & 0x80) ? (ord($der[1]) & 0x7f) : 0);
        $rl = ord($der[$o + 1]);
        $r = substr($der, $o + 2, $rl);
        $o += 2 + $rl;
        $sl = ord($der[$o + 1]);
        $s = substr($der, $o + 2, $sl);
        return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    }
}

if (!function_exists("ordesk_push_vapid_jwt")) {
    function ordesk_push_vapid_jwt($endpoint) {
        $cfg = ordesk_push_config();
        $p = parse_url((string)$endpoint);
        if (!$cfg || empty($p["scheme"]) || empty($p["host"])) return "";
        $aud = $p["scheme"] . "://" . $p["host"] . (isset($p["port"]) ? ":" . $p["port"] : "");
        $input = ordesk_push_b64u(json_encode(["typ" => "JWT", "alg" => "ES256"])) . "."
            . ordesk_push_b64u(json_encode(["aud" => $aud, "exp" => time() + 12 * 3600, "sub" => (string)($cfg["VAPID_SUBJECT"] ?? "mailto:admin@example.com")], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($input, $der, $cfg["VAPID_PRIVATE_PEM"], OPENSSL_ALGO_SHA256)) return "";
        return $input . "." . ordesk_push_b64u(ordesk_push_der_to_raw($der));
    }
}

/* Sends one empty push. Returns the HTTP status (201/200 ok, 404/410 gone), 0 on transport/config failure. */
if (!function_exists("ordesk_push_send")) {
    function ordesk_push_send($sub) {
        if (!ordesk_push_host_ok($sub["endpoint"] ?? "")) return 410; // unsafe/legacy row: worker drops it
        $jwt = ordesk_push_vapid_jwt($sub["endpoint"] ?? "");
        if ($jwt === "") return 0;
        $ch = curl_init($sub["endpoint"]);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => "",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ["TTL: 86400", "Urgency: high", "Content-Length: 0", "Authorization: vapid t=" . $jwt . ", k=" . ordesk_push_public_key()],
        ]);
        $res = curl_exec($ch);
        if ($res === false) error_log("ORDESK push send failed: " . curl_error($ch)); // e.g. missing CA bundle; never disable SSL verify
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    }
}

if (!function_exists("ordesk_push_apply_result")) {
    function ordesk_push_apply_result($conn, $sub, $code) {
        $id = (int)$sub["id"];
        if ($code === 404 || $code === 410) ordesk_push_q($conn, "DELETE FROM ordesk_push_subscriptions WHERE id=?", "i", [$id]);
        elseif ($code >= 200 && $code < 300) ordesk_push_q($conn, "UPDATE ordesk_push_subscriptions SET fail_count=0, last_ok_at=NOW() WHERE id=?", "i", [$id]);
        else ordesk_push_q($conn, "UPDATE ordesk_push_subscriptions SET fail_count=fail_count+1 WHERE id=?", "i", [$id]);
    }
}

/* SSRF guard: the worker curls the stored endpoint, so only the browsers' push services on 443 are accepted. */
if (!function_exists("ordesk_push_host_ok")) {
    function ordesk_push_host_ok($endpoint) {
        $p = parse_url((string)$endpoint);
        $host = strtolower((string)($p["host"] ?? ""));
        if (($p["scheme"] ?? "") !== "https" || $host === "" || (isset($p["port"]) && (int)$p["port"] !== 443) || isset($p["user"])) return false;
        $allowed = ["fcm.googleapis.com", "push.services.mozilla.com", "notify.windows.com", "push.apple.com"];
        if (defined("ORDESK_PUSH_EXTRA_HOSTS")) $allowed = array_merge($allowed, ORDESK_PUSH_EXTRA_HOSTS); // tests only
        foreach ($allowed as $a) if ($host === $a || substr($host, -strlen($a) - 1) === "." . $a) return true;
        return false;
    }
}

if (!function_exists("ordesk_push_subscribe")) {
    function ordesk_push_subscribe($conn, $userId, $endpoint, $p256dh, $auth, $ua = "") {
        $userId = (int)$userId;
        // https push-service hosts only (host_ok): the worker curls this URL, so no IP literals / localhost (SSRF).
        if ($userId <= 0 || strlen($endpoint) > 2000 || !ordesk_push_host_ok($endpoint)
            || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $auth)) return false;
        if (!ordesk_push_ensure_schema($conn)) return false;
        $hash = hash("sha256", $endpoint);
        $ua = mb_substr((string)$ua, 0, 255, "UTF-8");
        $st = ordesk_push_q($conn, "SELECT user_id FROM ordesk_push_subscriptions WHERE endpoint_hash=?", "s", [$hash]);
        $row = $st ? mysqli_fetch_assoc(mysqli_stmt_get_result($st)) : null;
        if ($row && (int)$row["user_id"] === $userId) {
            return (bool)ordesk_push_q($conn, "UPDATE ordesk_push_subscriptions SET endpoint=?, p256dh=?, auth_key=?, user_agent=?, fail_count=0 WHERE endpoint_hash=?", "sssss", [$endpoint, $p256dh, $auth, $ua, $hash]);
        }
        // New row or re-pointed to another user: cursor = current MAX so this device gets no backlog.
        $mx = ordesk_push_q($conn, "SELECT COALESCE(MAX(id),0) m FROM ordesk_push_outbox WHERE user_id=?", "i", [$userId]);
        $cursor = $mx ? (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($mx))["m"] ?? 0) : 0;
        return (bool)ordesk_push_q($conn,
            "INSERT INTO ordesk_push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth_key,user_agent,last_outbox_id) VALUES (?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), endpoint=VALUES(endpoint), p256dh=VALUES(p256dh), auth_key=VALUES(auth_key), user_agent=VALUES(user_agent), last_outbox_id=VALUES(last_outbox_id), fail_count=0",
            "isssssi", [$userId, $hash, $endpoint, $p256dh, $auth, $ua, $cursor]);
    }
}

/* Only the owner may remove a row (user_id from session), so one user cannot delete another's device. */
if (!function_exists("ordesk_push_unsubscribe")) {
    function ordesk_push_unsubscribe($conn, $userId, $endpoint) {
        if (!ordesk_push_ensure_schema($conn)) return false;
        return (bool)ordesk_push_q($conn, "DELETE FROM ordesk_push_subscriptions WHERE endpoint_hash=? AND user_id=?", "si", [hash("sha256", (string)$endpoint), (int)$userId]);
    }
}

if (!function_exists("ordesk_push_prune")) {
    function ordesk_push_prune($conn) {
        mysqli_query($conn, "DELETE FROM ordesk_push_outbox WHERE created_at < (NOW() - INTERVAL 30 DAY) AND event_key <> 'BASELINE'");
    }
}

/* One pass over every user with a subscription. $sender(array $sub): int HTTP status. Returns ['users','new','sent']. */
if (!function_exists("ordesk_push_tick")) {
    function ordesk_push_tick($conn, $sender) {
        require_once __DIR__ . "/live_notifications.php";
        $stats = ["users" => 0, "new" => 0, "sent" => 0];
        if (!ordesk_push_ensure_schema($conn)) return $stats;
        $ids = [];
        $res = mysqli_query($conn, "SELECT DISTINCT user_id FROM ordesk_push_subscriptions");
        while ($res && ($r = mysqli_fetch_assoc($res))) $ids[] = (int)$r["user_id"];
        foreach ($ids as $uid) {
            try {
                $st = ordesk_push_q($conn, "SELECT * FROM users WHERE id=?", "i", [$uid]);
                $u = $st ? mysqli_fetch_assoc(mysqli_stmt_get_result($st)) : null;
                if (!$u || !pacc_eligible(pacc_state($conn, $uid))) continue;
                // Exactly the login.php keys; no ordesk_admin_actor, no personnel_epochs (pacc_enforce would throw in CLI).
                $_SESSION = [
                    "user_id" => $uid,
                    "full_name" => $u["full_name"] ?? "",
                    "email" => $u["email"] ?? "",
                    "role" => strtoupper($u["role"] ?? ""),
                    "department" => strtoupper($u["department"] ?? ""),
                    "branch" => strtoupper($u["branch"] ?? ""),
                    "sc_tag" => strtoupper($u["sc_tag"] ?? ""),
                ];
                // Same runtime profile as the web session (access.php), else pushes arrive for modules the menu hides.
                if (ordesk_is_hr_profile_department($_SESSION["department"], $_SESSION["role"])) $_SESSION["role"] = "HR";
                ordesk_access_invalidate_cache();
                $snap = ordesk_live_user_snapshot($conn);
                if (!is_array($snap)) continue;
                $stats["users"]++;
                $b = ordesk_push_q($conn, "SELECT 1 FROM ordesk_push_outbox WHERE user_id=? LIMIT 1", "i", [$uid]);
                $baseline = !($b && mysqli_fetch_row(mysqli_stmt_get_result($b)));
                $ins = mysqli_prepare($conn, "INSERT IGNORE INTO ordesk_push_outbox (user_id,event_key,title,body,url,silent) VALUES (?,?,?,?,?,?)");
                if (!$ins) continue;
                $silent = $baseline ? 1 : 0;
                $new = 0;
                $rows = [];
                if ($baseline) $rows[] = ["event_key" => "BASELINE"]; // marker so an empty first pass still counts as baselined
                foreach ((array)($snap["items"] ?? []) as $it) {
                    if (!empty($it["actionable"]) && empty($it["is_read"]) && !empty($it["event_key"])) $rows[] = $it;
                }
                foreach ($rows as $it) {
                    $key = substr((string)$it["event_key"], 0, 64);
                    $title = mb_substr((string)($it["title"] ?? ""), 0, 190, "UTF-8");
                    $body = mb_substr((string)($it["message"] ?? ""), 0, 500, "UTF-8");
                    $url = mb_substr((string)($it["url"] ?? ""), 0, 500, "UTF-8");
                    mysqli_stmt_bind_param($ins, "issssi", $uid, $key, $title, $body, $url, $silent);
                    if (mysqli_stmt_execute($ins) && mysqli_stmt_affected_rows($ins) > 0 && $key !== "BASELINE") $new++;
                }
                $stats["new"] += $new;
                if ($baseline || $new === 0) continue;
                $subs = ordesk_push_q($conn, "SELECT id,user_id,endpoint,p256dh,auth_key FROM ordesk_push_subscriptions WHERE user_id=?", "i", [$uid]);
                $subs = $subs ? mysqli_fetch_all(mysqli_stmt_get_result($subs), MYSQLI_ASSOC) : [];
                foreach ($subs as $sub) {
                    ordesk_push_apply_result($conn, $sub, (int)$sender($sub));
                    $stats["sent"]++;
                }
            } catch (Throwable $e) {
                error_log("ORDESK push tick user $uid failed: " . $e->getMessage());
            } finally {
                $_SESSION = [];
            }
        }
        return $stats;
    }
}
