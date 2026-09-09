<?php
/* PATCH 357: Filter live notifications by custom System Admin module permissions. */
/* PATCH 294: Production-safe live notifications: fast JSON response, deferred Telegram maintenance, UTF-8-safe payloads. */
/* PATCH 224: Live-domain-safe notifications plus current-page transaction sync. */

// Keep accidental PHP warnings/notices from corrupting the JSON/SSE response.
if (ob_get_level() === 0) {
    ob_start();
}
@ini_set("display_errors", "0");

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/live_notifications.php";

if (!function_exists("ordesk_live_json_flags")) {
    function ordesk_live_json_flags() {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined("JSON_INVALID_UTF8_SUBSTITUTE")) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        if (defined("JSON_PARTIAL_OUTPUT_ON_ERROR")) $flags |= JSON_PARTIAL_OUTPUT_ON_ERROR;
        return $flags;
    }
}

if (!function_exists("ordesk_live_clear_output")) {
    function ordesk_live_clear_output() {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
    }
}

if (!function_exists("ordesk_live_emit_json")) {
    function ordesk_live_emit_json($payload, $status = 200) {
        ordesk_live_clear_output();
        http_response_code(intval($status));
        header("Content-Type: application/json; charset=UTF-8");
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0, no-transform");
        header("Pragma: no-cache");
        header("Expires: 0");

        $json = json_encode($payload, ordesk_live_json_flags());
        if ($json === false || $json === "") {
            $json = '{"ok":false,"message":"Unable to encode notification data."}';
        }
        echo $json;
    }
}

if (!function_exists("ordesk_live_safe_snapshot")) {
    function ordesk_live_safe_snapshot($conn, $revisionModules = []) {
        try {
            $snapshot = ordesk_collect_live_notifications($conn, 120, $revisionModules);
            return function_exists("ordesk_filter_notification_snapshot_for_access")
                ? ordesk_filter_notification_snapshot_for_access($snapshot)
                : $snapshot;
        } catch (Throwable $e) {
            error_log("ORDESK live notification snapshot failed: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists("ordesk_live_run_deferred_telegram_maintenance")) {
    function ordesk_live_run_deferred_telegram_maintenance($conn, $due) {
        if (!$due || !function_exists("fastcgi_finish_request")) return;

        // The browser already has the notification response at this point.
        // Telegram network/API work must never block the notification UI.
        @fastcgi_finish_request();
        @ignore_user_abort(true);
        @set_time_limit(45);

        try {
            require_once __DIR__ . "/helpers/telegram_adl.php";
            telegramAdlDispatchUnsentRequests($conn, 5);
            telegramAdlRefreshStaleMessages($conn, 8);
            telegramAdlSendDueReminders($conn, 5);
        } catch (Throwable $telegramReminderError) {
            error_log("ORDESK ADL Telegram deferred sync failed: " . $telegramReminderError->getMessage());
        }
    }
}

if (empty($_SESSION["user_id"])) {
    ordesk_live_emit_json(["ok" => false, "message" => "Session expired."], 401);
    exit;
}

if (!(function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access())
    && function_exists("ordesk_is_stock_report_viewer") && ordesk_is_stock_report_viewer()) {
    ordesk_live_emit_json([
        "ok" => true,
        "changed" => false,
        "snapshot" => [
            "items" => [],
            "actionable_count" => 0,
            "unread_count" => 0,
            "module_counts" => [],
            "module_revisions" => [],
            "hash" => sha1("stock-viewer-empty"),
            "generated_at" => date("c"),
        ],
    ]);
    exit;
}

$userId = intval($_SESSION["user_id"]);
$revisionModules = ordesk_live_normalize_modules((string)($_GET["modules"] ?? $_POST["modules"] ?? ""));

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $token = (string)($_POST["csrf_token"] ?? "");
    if (!verify_csrf_token($token)) {
        ordesk_live_emit_json(["ok" => false, "message" => "Invalid security token."], 403);
        exit;
    }

    $action = (string)($_POST["action"] ?? "");
    if ($action !== "mark_read") {
        ordesk_live_emit_json(["ok" => false, "message" => "Invalid notification action."], 400);
        exit;
    }

    $keys = $_POST["event_keys"] ?? [];
    if (!is_array($keys)) $keys = [$keys];

    try {
        $marked = ordesk_live_mark_read($conn, $userId, $keys);
        $snapshot = ordesk_live_safe_snapshot($conn, $revisionModules);
        if (!$snapshot) throw new RuntimeException("Snapshot unavailable after mark-read.");
        ordesk_live_emit_json(["ok" => true, "marked" => $marked, "snapshot" => $snapshot]);
    } catch (Throwable $e) {
        error_log("ORDESK live notification mark-read failed: " . $e->getMessage());
        ordesk_live_emit_json(["ok" => false, "message" => "Unable to update notifications right now."], 500);
    }
    exit;
}

$stream = ($_GET["stream"] ?? "") === "1";
$poll = ($_GET["poll"] ?? "") === "1";
$lastHash = trim((string)($_GET["hash"] ?? ""));
$telegramMaintenanceDue = time() >= intval($_SESSION["adl_telegram_maintenance_after"] ?? 0);
if ($telegramMaintenanceDue) $_SESSION["adl_telegram_maintenance_after"] = time() + 60;

// Release the PHP session lock before polling/streaming work.
session_write_close();

if (!$stream) {
    $snapshot = ordesk_live_safe_snapshot($conn, $revisionModules);
    if (!$snapshot) {
        ordesk_live_emit_json([
            "ok" => false,
            "changed" => false,
            "message" => "Notification data is temporarily unavailable. Retrying automatically.",
        ], 500);
        exit;
    }

    $hash = (string)($snapshot["hash"] ?? "");
    if ($poll && $lastHash !== "" && $hash !== "" && hash_equals($lastHash, $hash)) {
        ordesk_live_emit_json([
            "ok" => true,
            "changed" => false,
            "hash" => $hash,
            "generated_at" => (string)($snapshot["generated_at"] ?? date("c")),
        ]);
        ordesk_live_run_deferred_telegram_maintenance($conn, $telegramMaintenanceDue);
        exit;
    }

    ordesk_live_emit_json(["ok" => true, "changed" => true, "snapshot" => $snapshot]);
    ordesk_live_run_deferred_telegram_maintenance($conn, $telegramMaintenanceDue);
    exit;
}

// SSE is notification-only. External Telegram API maintenance is deliberately excluded
// so shared-host/proxy network delays cannot stall the live notification connection.
ordesk_live_clear_output();
header("Content-Type: text/event-stream; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0, no-transform");
header("Pragma: no-cache");
header("Expires: 0");
header("X-Accel-Buffering: no");
header("Connection: keep-alive");
@header_remove("Content-Encoding");

@ini_set("output_buffering", "0");
@ini_set("zlib.output_compression", "0");
@ini_set("implicit_flush", "1");
@set_time_limit(35);
@ob_implicit_flush(true);

echo "retry: 2000\n";
echo ": " . str_repeat(" ", 2048) . "\n\n";
@flush();

$started = time();
$sent = false;
while (!connection_aborted() && (time() - $started) < 28) {
    $snapshot = ordesk_live_safe_snapshot($conn, $revisionModules);
    if (!$snapshot) {
        echo "event: reconnect\n";
        echo "data: {\"reason\":\"snapshot_unavailable\"}\n\n";
        @flush();
        break;
    }

    $hash = (string)($snapshot["hash"] ?? "");
    if (!$sent || $hash !== $lastHash) {
        $payload = json_encode(["ok" => true, "snapshot" => $snapshot], ordesk_live_json_flags());
        if ($payload === false || $payload === "") $payload = '{"ok":false,"message":"Unable to encode notification stream."}';
        echo "id: " . preg_replace('/[^a-f0-9]/i', '', $hash) . "\n";
        echo "event: notifications\n";
        echo "data: " . $payload . "\n\n";
        $lastHash = $hash;
        $sent = true;
    } else {
        echo ": keepalive " . time() . "\n\n";
    }
    @flush();
    sleep(2);
}

echo "event: reconnect\n";
echo "data: {}\n\n";
@flush();
