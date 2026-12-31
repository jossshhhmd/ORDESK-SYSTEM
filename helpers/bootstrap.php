<?php
/*
PATCH 295: ORDESK Security Hardening Phase 1
- Environment-aware production error protection
- Safer PHP session defaults
- Application-level security headers (works behind Nginx/CloudPanel too)
*/

if (!function_exists("ordesk_env")) {
    function ordesk_env($key, $default = "") {
        $value = getenv($key);
        if ($value === false && isset($_ENV[$key])) $value = $_ENV[$key];
        if ($value === false && isset($_SERVER[$key])) $value = $_SERVER[$key];
        if ($value === false || $value === "") return $default;
        return $value;
    }
}

if (!function_exists("ordesk_is_local_host")) {
    function ordesk_is_local_host() {
        if (PHP_SAPI === "cli") return true;

        $host = strtolower(trim((string)($_SERVER["HTTP_HOST"] ?? $_SERVER["SERVER_NAME"] ?? "")));
        $host = preg_replace('/:\d+$/', '', $host);
        $hostLooksLocal = $host === "" || in_array($host, ["localhost", "127.0.0.1", "::1"], true) || substr($host, -6) === ".local";
        if (!$hostLooksLocal) return false;

        // Do not trust the Host header by itself: a public request can spoof "localhost".
        $remote = trim((string)($_SERVER["REMOTE_ADDR"] ?? ""));
        if ($remote !== "" && !in_array($remote, ["127.0.0.1", "::1"], true)) return false;

        $server = trim((string)($_SERVER["SERVER_ADDR"] ?? ""));
        if ($server !== "" && !in_array($server, ["127.0.0.1", "::1"], true)) return false;

        return true;
    }
}

if (!function_exists("ordesk_app_env")) {
    function ordesk_app_env() {
        $configured = strtolower(trim((string)ordesk_env("ORDESK_ENV", "")));
        if ($configured !== "") return $configured;

        // Fail safe: an unconfigured public hostname is treated as production.
        return ordesk_is_local_host() ? "local" : "production";
    }
}

if (!function_exists("ordesk_is_production")) {
    function ordesk_is_production() {
        return in_array(ordesk_app_env(), ["prod", "production", "live"], true);
    }
}

if (!function_exists("ordesk_is_https")) {
    function ordesk_is_https() {
        if (!empty($_SERVER["HTTPS"]) && strtolower((string)$_SERVER["HTTPS"]) !== "off") return true;
        if (!empty($_SERVER["SERVER_PORT"]) && intval($_SERVER["SERVER_PORT"]) === 443) return true;
        if (!empty($_SERVER["HTTP_X_FORWARDED_PROTO"]) && strtolower((string)$_SERVER["HTTP_X_FORWARDED_PROTO"]) === "https") return true;
        return false;
    }
}

if (!function_exists("ordesk_send_security_headers")) {
    function ordesk_send_security_headers() {
        if (PHP_SAPI === "cli" || headers_sent()) return;

        @header_remove("X-Powered-By");
        header("X-Content-Type-Options: nosniff");
        header("X-Frame-Options: SAMEORIGIN");
        header("Referrer-Policy: strict-origin-when-cross-origin");
        header("Permissions-Policy: geolocation=(), microphone=(), camera=()");

        // Monitor first: this policy does not block existing ORDESK UI/JS.
        if (ordesk_is_production()) {
            header("Content-Security-Policy-Report-Only: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; img-src 'self' data: blob: https:; font-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' https:; connect-src 'self' https:; media-src 'self' blob: https:; frame-src 'self' https:");
        }

        if (ordesk_is_production() && ordesk_is_https()) {
            // No includeSubDomains/preload yet; keep rollout safe for unrelated subdomains.
            header("Strict-Transport-Security: max-age=31536000");
        }
    }
}

if (!function_exists("ordesk_configure_runtime")) {
    function ordesk_configure_runtime() {
        date_default_timezone_set("Asia/Manila");
        error_reporting(E_ALL);
        ini_set("log_errors", "1");

        if (ordesk_is_production()) {
            ini_set("display_errors", "0");
            ini_set("display_startup_errors", "0");
            ini_set("html_errors", "0");
            ini_set("expose_php", "0");
        }

        ordesk_send_security_headers();
    }
}

if (!function_exists("ordesk_start_session")) {
    function ordesk_start_session() {
        if (session_status() === PHP_SESSION_ACTIVE) return;

        if (session_status() === PHP_SESSION_NONE) {
            session_name("ORDESKSESSID");
            $secureCookie = ordesk_is_https() || ordesk_env("ORDESK_FORCE_SECURE_COOKIES", "0") === "1";

            session_set_cookie_params([
                "lifetime" => 0,
                "path" => "/",
                "domain" => "",
                "secure" => $secureCookie,
                "httponly" => true,
                "samesite" => "Lax"
            ]);

            ini_set("session.use_strict_mode", "1");
            ini_set("session.cookie_httponly", "1");
            ini_set("session.cookie_samesite", "Lax");
            ini_set("session.use_only_cookies", "1");
            if ($secureCookie) ini_set("session.cookie_secure", "1");

            session_start();
        }
    }
}

if (!function_exists("ordesk_clean_url_redirect")) {
    // V2.1115: opening page.php in the address bar moves to /page (index.php maps it back).
    // Page visits only: fetch, form POSTs, iframes and webhooks keep using .php untouched.
    function ordesk_clean_url_redirect() {
        if (($_SERVER["REQUEST_METHOD"] ?? "") !== "GET" || ($_SERVER["HTTP_SEC_FETCH_DEST"] ?? "") !== "document") return;
        $path = explode("?", (string)($_SERVER["REQUEST_URI"] ?? ""), 2)[0];
        $script = (string)($_SERVER["SCRIPT_FILENAME"] ?? "");
        $page = basename($script, ".php");
        if (substr($path, -4) !== ".php" || $page === "index" || realpath(dirname($script)) !== dirname(__DIR__) || headers_sent()) return;
        // Built from SCRIPT_NAME, not REQUEST_URI, so a "//host" path cannot redirect off-site.
        $base = rtrim(str_replace("\\", "/", dirname((string)$_SERVER["SCRIPT_NAME"])), "/") . "/";
        $query = (string)($_SERVER["QUERY_STRING"] ?? "");
        header("Cache-Control: no-store");
        header("Location: " . $base . $page . ($query === "" ? "" : "?" . $query), true, 302);
        exit;
    }
}

ordesk_configure_runtime();
if (is_file(__DIR__ . '/sentry.php')) require_once __DIR__ . '/sentry.php';
ordesk_clean_url_redirect();
?>
