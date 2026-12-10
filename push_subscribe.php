<?php
/* V2.1028: save/remove this browser's push subscription for the logged-in user. POST: action, endpoint, p256dh, auth, csrf_token. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/push_notifications.php";

function push_subscribe_reply($status, $payload) {
    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, private");
    echo json_encode($payload);
    exit;
}

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") push_subscribe_reply(405, ["ok" => false]);
if (empty($_SESSION["user_id"])) push_subscribe_reply(401, ["ok" => false, "message" => "Session expired."]);
if (!verify_csrf_token((string)($_POST["csrf_token"] ?? ""))) push_subscribe_reply(403, ["ok" => false, "message" => "Invalid security token."]);
// Acting-as (Admin Access) must never create or re-point a subscription for the target user.
if (ordesk_admin_actor_snapshot()) push_subscribe_reply(403, ["ok" => false, "message" => "Not available while acting as another user."]);

$userId = (int)$_SESSION["user_id"];
$endpoint = (string)($_POST["endpoint"] ?? "");
$action = (string)($_POST["action"] ?? "");
if ($action === "subscribe") {
    $ok = ordesk_push_subscribe($conn, $userId, $endpoint, (string)($_POST["p256dh"] ?? ""), (string)($_POST["auth"] ?? ""), (string)($_SERVER["HTTP_USER_AGENT"] ?? ""));
    push_subscribe_reply($ok ? 200 : 400, ["ok" => $ok]);
}
if ($action === "unsubscribe") {
    push_subscribe_reply(200, ["ok" => ordesk_push_unsubscribe($conn, $userId, $endpoint)]);
}
push_subscribe_reply(400, ["ok" => false, "message" => "Invalid action."]);
