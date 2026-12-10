<?php
/* V2.1028: service-worker pull of pending push items. No session: the browser-held endpoint + auth key is the credential. */
header("Cache-Control: no-store, private");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/push_notifications.php";

function push_inbox_deny() { http_response_code(403); exit; }

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") push_inbox_deny();
$in = json_decode((string)file_get_contents("php://input", false, null, 0, 8192), true);
$endpoint = is_array($in) ? (string)($in["endpoint"] ?? "") : "";
$auth = is_array($in) ? (string)($in["auth"] ?? "") : "";
if ($endpoint === "" || $auth === "" || strlen($endpoint) > 2000) push_inbox_deny();
try { // generic 403 on any DB/schema problem; tables come from push_notifications.sql

$st = ordesk_push_q($conn, "SELECT id,user_id,auth_key,last_outbox_id FROM ordesk_push_subscriptions WHERE endpoint_hash=?", "s", [hash("sha256", $endpoint)]);
$sub = $st ? mysqli_fetch_assoc(mysqli_stmt_get_result($st)) : null;
if (!$sub || !hash_equals((string)$sub["auth_key"], $auth)) push_inbox_deny();
if (!pacc_eligible(pacc_state($conn, (int)$sub["user_id"]))) push_inbox_deny(); // disabled/offboarded user gets nothing

$q = ordesk_push_q($conn, "SELECT id,event_key,title,body,url FROM ordesk_push_outbox WHERE user_id=? AND silent=0 AND id>? ORDER BY id LIMIT 5", "ii", [(int)$sub["user_id"], (int)$sub["last_outbox_id"]]);
$rows = $q ? mysqli_fetch_all(mysqli_stmt_get_result($q), MYSQLI_ASSOC) : [];
if ($rows) {
    // Advance only to the last returned id so rows beyond the 5-item cap are delivered on the next push.
    ordesk_push_q($conn, "UPDATE ordesk_push_subscriptions SET last_outbox_id=? WHERE id=?", "ii", [(int)end($rows)["id"], (int)$sub["id"]]);
}
} catch (Throwable $e) { error_log("ORDESK push_inbox: " . $e->getMessage()); push_inbox_deny(); }
header("Content-Type: application/json; charset=UTF-8");
echo json_encode(["items" => array_map(function ($r) {
    return ["event_key" => $r["event_key"], "title" => $r["title"], "body" => $r["body"], "url" => $r["url"]];
}, $rows)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
