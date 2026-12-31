<?php
/*
PATCH 295: ORDESK Security Hardening Phase 1
- CSRF helpers
- Trusted client IP resolution (proxy headers are opt-in and allowlisted)
- Three-layer login throttling (account+IP, IP-wide, account-wide)
- Security event logging with duplicate suppression
- Lightweight session throttling for sensitive authenticated actions
*/

if (!function_exists("csrf_token")) {
    function csrf_token() {
        if (empty($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }
        return $_SESSION["csrf_token"];
    }
}

if (!function_exists("csrf_field")) {
    function csrf_field() {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") . '">';
    }
}

if (!function_exists("verify_csrf_token")) {
    function verify_csrf_token($token) {
        return isset($_SESSION["csrf_token"])
            && is_string($token)
            && hash_equals($_SESSION["csrf_token"], $token);
    }
}

if (!function_exists("require_csrf_for_post")) {
    function require_csrf_for_post() {
        if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
            return;
        }

        $token = $_POST["csrf_token"] ?? "";
        if (!verify_csrf_token($token)) {
            // V2.1117: session already gone (idle, restart, signed out elsewhere) -> sign-in page.
            // Page submits only: a fetch would follow the redirect and read the sign-in page as success.
            if (empty($_SESSION["user_id"]) && ($_SERVER["HTTP_SEC_FETCH_DEST"] ?? "") === "document") {
                header("Location: login.php?session=ended");
                exit;
            }
            http_response_code(403);
            exit("Invalid security token. Please go back, refresh the page, and try again.");
        }
    }
}

if (!function_exists("ordesk_ip_in_cidr")) {
    function ordesk_ip_in_cidr($ip, $cidr) {
        $ip = trim((string)$ip);
        $cidr = trim((string)$cidr);
        if ($ip === "" || $cidr === "") return false;

        if (strpos($cidr, "/") === false) {
            return hash_equals(strtolower($cidr), strtolower($ip));
        }

        [$network, $prefix] = array_pad(explode("/", $cidr, 2), 2, "");
        $ipBin = @inet_pton($ip);
        $networkBin = @inet_pton(trim($network));
        if ($ipBin === false || $networkBin === false || strlen($ipBin) !== strlen($networkBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        $prefix = intval($prefix);
        if ($prefix < 0 || $prefix > $maxBits) return false;

        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($networkBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) return true;
        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($networkBin[$fullBytes]) & $mask);
    }
}

if (!function_exists("ordesk_proxy_is_trusted")) {
    function ordesk_proxy_is_trusted($remoteAddress) {
        $remoteAddress = trim((string)$remoteAddress);
        if (!filter_var($remoteAddress, FILTER_VALIDATE_IP)) return false;

        $configured = function_exists("ordesk_env")
            ? trim((string)ordesk_env("ORDESK_TRUSTED_PROXY_IPS", ""))
            : "";
        if ($configured === "") return false;

        foreach (preg_split('/[\s,;]+/', $configured) as $entry) {
            $entry = trim((string)$entry);
            if ($entry !== "" && ordesk_ip_in_cidr($remoteAddress, $entry)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists("auth_login_client_ip")) {
    function auth_login_client_ip() {
        $remoteAddress = trim((string)($_SERVER["REMOTE_ADDR"] ?? ""));
        $remoteValid = filter_var($remoteAddress, FILTER_VALIDATE_IP) ? $remoteAddress : "unknown";

        // Never trust client-supplied forwarding headers unless the immediate proxy
        // address is explicitly allowlisted through ORDESK_TRUSTED_PROXY_IPS.
        if ($remoteValid === "unknown" || !ordesk_proxy_is_trusted($remoteValid)) {
            return $remoteValid;
        }

        $candidates = [
            $_SERVER["HTTP_CF_CONNECTING_IP"] ?? "",
            $_SERVER["HTTP_X_REAL_IP"] ?? "",
            $_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate === "") continue;

            if (strpos($candidate, ",") !== false) {
                $candidate = trim(explode(",", $candidate)[0]);
            }

            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }

        return $remoteValid;
    }
}

if (!function_exists("auth_normalize_email")) {
    function auth_normalize_email($email) {
        return strtolower(trim((string)$email));
    }
}

if (!function_exists("auth_login_attempts_column_exists")) {
    function auth_login_attempts_column_exists($conn, $column) {
        if (!$conn) return false;
        $column = mysqli_real_escape_string($conn, (string)$column);
        try {
            $result = mysqli_query($conn, "SHOW COLUMNS FROM login_attempts LIKE '" . $column . "'");
            return $result && mysqli_num_rows($result) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists("auth_login_attempts_index_exists")) {
    function auth_login_attempts_index_exists($conn, $index) {
        if (!$conn) return false;
        $index = mysqli_real_escape_string($conn, (string)$index);
        try {
            $result = mysqli_query($conn, "SHOW INDEX FROM login_attempts WHERE Key_name='" . $index . "'");
            return $result && mysqli_num_rows($result) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists("auth_ensure_login_attempts_table")) {
    function auth_ensure_login_attempts_table($conn) {
        if (!$conn) return false;

        try {
            $created = (bool)mysqli_query($conn, "
                CREATE TABLE IF NOT EXISTS login_attempts (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    email VARCHAR(180) NOT NULL,
                    ip_address VARCHAR(64) NOT NULL,
                    user_agent VARCHAR(255) NULL,
                    successful TINYINT(1) NOT NULL DEFAULT 0,
                    attempt_count INT NOT NULL DEFAULT 0,
                    last_attempt_at DATETIME NULL,
                    locked_until DATETIME NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_login_email_ip (email, ip_address),
                    INDEX idx_login_attempts_email_ip_time (email, ip_address, attempted_at),
                    INDEX idx_login_attempts_attempted_at (attempted_at),
                    INDEX idx_login_attempts_locked_until (locked_until),
                    INDEX idx_login_attempts_ip_time (ip_address, last_attempt_at),
                    INDEX idx_login_attempts_email_time (email, last_attempt_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            if (!$created) return false;

            if (!auth_login_attempts_column_exists($conn, "user_agent")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN user_agent VARCHAR(255) NULL AFTER ip_address");
            }
            if (!auth_login_attempts_column_exists($conn, "successful")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN successful TINYINT(1) NOT NULL DEFAULT 0 AFTER user_agent");
            }
            if (!auth_login_attempts_column_exists($conn, "attempt_count")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN attempt_count INT NOT NULL DEFAULT 0 AFTER successful");
            }
            if (!auth_login_attempts_column_exists($conn, "last_attempt_at")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN last_attempt_at DATETIME NULL AFTER attempt_count");
            }
            if (!auth_login_attempts_column_exists($conn, "locked_until")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN locked_until DATETIME NULL AFTER last_attempt_at");
            }
            if (!auth_login_attempts_column_exists($conn, "attempted_at")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD COLUMN attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }

            if (!auth_login_attempts_index_exists($conn, "idx_login_attempts_ip_time")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD INDEX idx_login_attempts_ip_time (ip_address, last_attempt_at)");
            }
            if (!auth_login_attempts_index_exists($conn, "idx_login_attempts_email_time")) {
                @mysqli_query($conn, "ALTER TABLE login_attempts ADD INDEX idx_login_attempts_email_time (email, last_attempt_at)");
            }

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists("auth_login_failure_count")) {
    function auth_login_failure_count($conn, $email, $ipAddress, $windowMinutes = 15) {
        if (!auth_ensure_login_attempts_table($conn)) return 0;

        $email = auth_normalize_email($email);
        $ipAddress = trim((string)$ipAddress);
        $since = date("Y-m-d H:i:s", time() - (max(1, intval($windowMinutes)) * 60));

        $stmt = mysqli_prepare($conn, "SELECT attempt_count, last_attempt_at, locked_until FROM login_attempts WHERE email=? AND ip_address=? LIMIT 1");
        if (!$stmt) return 0;
        mysqli_stmt_bind_param($stmt, "ss", $email, $ipAddress);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if (!$row) return 0;
        $lockedUntil = trim((string)($row["locked_until"] ?? ""));
        if ($lockedUntil !== "" && strtotime($lockedUntil) > time()) return PHP_INT_MAX;

        $lastAttempt = trim((string)($row["last_attempt_at"] ?? ""));
        if ($lastAttempt === "" || strtotime($lastAttempt) < strtotime($since)) return 0;
        return intval($row["attempt_count"] ?? 0);
    }
}

if (!function_exists("auth_login_aggregate_count")) {
    function auth_login_aggregate_count($conn, $column, $value, $windowMinutes = 15) {
        if (!auth_ensure_login_attempts_table($conn)) return 0;
        if (!in_array($column, ["email", "ip_address"], true)) return 0;

        $since = date("Y-m-d H:i:s", time() - (max(1, intval($windowMinutes)) * 60));
        $sql = "SELECT COALESCE(SUM(attempt_count),0) AS total FROM login_attempts WHERE {$column}=? AND last_attempt_at>=?";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return 0;
        mysqli_stmt_bind_param($stmt, "ss", $value, $since);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        return intval($row["total"] ?? 0);
    }
}

if (!function_exists("auth_login_rate_limit_state")) {
    function auth_login_rate_limit_state($conn, $email, $ipAddress, $pairMax = 5, $ipMax = 20, $accountMax = 10, $windowMinutes = 15) {
        $email = auth_normalize_email($email);
        $ipAddress = trim((string)$ipAddress);
        $state = ["limited" => false, "scope" => "", "retry_after" => max(60, intval($windowMinutes) * 60)];
        if ($email === "" || $ipAddress === "") return $state;

        $pairCount = auth_login_failure_count($conn, $email, $ipAddress, $windowMinutes);
        if ($pairCount >= max(1, intval($pairMax))) {
            $state["limited"] = true;
            $state["scope"] = "ACCOUNT_IP";
            return $state;
        }

        $ipCount = auth_login_aggregate_count($conn, "ip_address", $ipAddress, $windowMinutes);
        if ($ipCount >= max(1, intval($ipMax))) {
            $state["limited"] = true;
            $state["scope"] = "IP";
            return $state;
        }

        $accountCount = auth_login_aggregate_count($conn, "email", $email, $windowMinutes);
        if ($accountCount >= max(1, intval($accountMax))) {
            $state["limited"] = true;
            $state["scope"] = "ACCOUNT";
            return $state;
        }

        return $state;
    }
}

if (!function_exists("auth_is_login_rate_limited")) {
    function auth_is_login_rate_limited($conn, $email, $ipAddress, $maxFailures = 5, $windowMinutes = 15) {
        $state = auth_login_rate_limit_state($conn, $email, $ipAddress, $maxFailures, 20, 10, $windowMinutes);
        return !empty($state["limited"]);
    }
}

if (!function_exists("auth_record_login_attempt")) {
    function auth_record_login_attempt($conn, $email, $ipAddress, $successful = false, $maxFailures = 5, $windowMinutes = 15, $lockMinutes = 15) {
        if (!auth_ensure_login_attempts_table($conn)) return;

        $email = auth_normalize_email($email);
        $ipAddress = trim((string)$ipAddress);
        $userAgent = substr((string)($_SERVER["HTTP_USER_AGENT"] ?? ""), 0, 255);
        $successFlag = $successful ? 1 : 0;
        $now = date("Y-m-d H:i:s");

        if ($successful) {
            $stmt = mysqli_prepare($conn, "
                INSERT INTO login_attempts (email,ip_address,user_agent,successful,attempt_count,last_attempt_at,locked_until,attempted_at)
                VALUES (?,?,?,1,0,?,NULL,?)
                ON DUPLICATE KEY UPDATE user_agent=VALUES(user_agent),successful=1,attempt_count=0,last_attempt_at=VALUES(last_attempt_at),locked_until=NULL,attempted_at=VALUES(attempted_at)
            ");
            if (!$stmt) return;
            mysqli_stmt_bind_param($stmt, "sssss", $email, $ipAddress, $userAgent, $now, $now);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return;
        }

        $currentCount = 0;
        $lastAttempt = "";
        $stmt = mysqli_prepare($conn, "SELECT attempt_count,last_attempt_at FROM login_attempts WHERE email=? AND ip_address=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $email, $ipAddress);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
            if ($row) {
                $currentCount = intval($row["attempt_count"] ?? 0);
                $lastAttempt = trim((string)($row["last_attempt_at"] ?? ""));
            }
        }

        $windowStartedAt = time() - (max(1, intval($windowMinutes)) * 60);
        $newCount = ($lastAttempt === "" || strtotime($lastAttempt) < $windowStartedAt) ? 1 : ($currentCount + 1);
        $lockedUntil = $newCount >= max(1, intval($maxFailures))
            ? date("Y-m-d H:i:s", time() + (max(1, intval($lockMinutes)) * 60))
            : null;

        $stmt = mysqli_prepare($conn, "
            INSERT INTO login_attempts (email,ip_address,user_agent,successful,attempt_count,last_attempt_at,locked_until,attempted_at)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE user_agent=VALUES(user_agent),successful=VALUES(successful),attempt_count=VALUES(attempt_count),last_attempt_at=VALUES(last_attempt_at),locked_until=VALUES(locked_until),attempted_at=VALUES(attempted_at)
        ");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, "sssiisss", $email, $ipAddress, $userAgent, $successFlag, $newCount, $now, $lockedUntil, $now);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists("auth_clear_login_failures")) {
    function auth_clear_login_failures($conn, $email, $ipAddress = "") {
        if (!auth_ensure_login_attempts_table($conn)) return;
        $email = auth_normalize_email($email);

        // A legitimate successful login clears stale failure counters for this account
        // across IPs so attackers cannot keep a user unnecessarily locked out.
        $stmt = mysqli_prepare($conn, "UPDATE login_attempts SET attempt_count=0, locked_until=NULL WHERE email=? AND attempt_count>0");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists("auth_prune_old_login_attempts")) {
    function auth_prune_old_login_attempts($conn, $days = 30) {
        if (!auth_ensure_login_attempts_table($conn)) return;
        $days = max(1, intval($days));
        @mysqli_query($conn, "DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL " . $days . " DAY)");
    }
}

if (!function_exists("security_ensure_events_table")) {
    function security_ensure_events_table($conn) {
        if (!$conn) return false;
        try {
            return (bool)@mysqli_query($conn, "
                CREATE TABLE IF NOT EXISTS ordesk_security_events (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    event_type VARCHAR(64) NOT NULL,
                    severity VARCHAR(16) NOT NULL DEFAULT 'INFO',
                    user_id INT NULL,
                    email VARCHAR(180) NULL,
                    ip_address VARCHAR(64) NULL,
                    user_agent VARCHAR(255) NULL,
                    request_uri VARCHAR(255) NULL,
                    details VARCHAR(500) NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_security_event_time (event_type, created_at),
                    KEY idx_security_ip_time (ip_address, created_at),
                    KEY idx_security_email_time (email, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists("security_event_log")) {
    function security_event_log($conn, $eventType, $severity = "INFO", $email = "", $details = "", $dedupeSeconds = 30) {
        if (!$conn || !security_ensure_events_table($conn)) return;

        $eventType = strtoupper(substr(preg_replace('/[^A-Z0-9_\-]+/i', '_', (string)$eventType), 0, 64));
        $severity = strtoupper(substr((string)$severity, 0, 16));
        $email = auth_normalize_email($email !== "" ? $email : ($_SESSION["email"] ?? ""));
        $userId = !empty($_SESSION["user_id"]) ? intval($_SESSION["user_id"]) : null;
        $ip = substr(auth_login_client_ip(), 0, 64);
        $ua = substr((string)($_SERVER["HTTP_USER_AGENT"] ?? ""), 0, 255);
        $uri = substr((string)($_SERVER["REQUEST_URI"] ?? ""), 0, 255);
        $details = substr(str_replace(["\r", "\n"], " ", (string)$details), 0, 500);
        $dedupeSeconds = max(0, intval($dedupeSeconds));

        try {
            if ($dedupeSeconds > 0) {
                $since = date("Y-m-d H:i:s", time() - $dedupeSeconds);
                $stmt = mysqli_prepare($conn, "SELECT id FROM ordesk_security_events WHERE event_type=? AND COALESCE(email,'')=? AND COALESCE(ip_address,'')=? AND created_at>=? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "ssss", $eventType, $email, $ip, $since);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $duplicate = $result && mysqli_fetch_assoc($result);
                    mysqli_stmt_close($stmt);
                    if ($duplicate) return;
                }
            }

            $stmt = mysqli_prepare($conn, "INSERT INTO ordesk_security_events (event_type,severity,user_id,email,ip_address,user_agent,request_uri,details) VALUES (?,?,?,?,?,?,?,?)");
            if (!$stmt) return;
            mysqli_stmt_bind_param($stmt, "ssisssss", $eventType, $severity, $userId, $email, $ip, $ua, $uri, $details);
            @mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            // Security telemetry must never interrupt normal ORDESK work.
            @error_log("ORDESK security log failure: " . $e->getMessage());
        }
    }
}

if (!function_exists("security_session_throttle")) {
    function security_session_throttle($key, $maxActions = 8, $windowSeconds = 60) {
        if (session_status() !== PHP_SESSION_ACTIVE) return 0;
        $key = preg_replace('/[^a-z0-9_\-]/i', '_', (string)$key);
        $maxActions = max(1, intval($maxActions));
        $windowSeconds = max(1, intval($windowSeconds));
        $now = time();

        if (!isset($_SESSION["_ordesk_security_throttle"]) || !is_array($_SESSION["_ordesk_security_throttle"])) {
            $_SESSION["_ordesk_security_throttle"] = [];
        }
        $events = $_SESSION["_ordesk_security_throttle"][$key] ?? [];
        if (!is_array($events)) $events = [];
        $events = array_values(array_filter($events, function ($ts) use ($now, $windowSeconds) {
            return is_numeric($ts) && intval($ts) > ($now - $windowSeconds);
        }));

        if (count($events) >= $maxActions) {
            $oldest = intval($events[0] ?? $now);
            $_SESSION["_ordesk_security_throttle"][$key] = $events;
            return max(1, $windowSeconds - ($now - $oldest));
        }

        $events[] = $now;
        $_SESSION["_ordesk_security_throttle"][$key] = $events;
        return 0;
    }
}
?>
