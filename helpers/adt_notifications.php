<?php
/* V2.1013 Admin Ticketing bell source. Separate from helpers/live_notifications.php so a bug here can never break another module:
   fail-safe (any error = no rows), every query bound by parameters, strictly scoped:
   ADL = only tickets where adl_user_id is me; Admin section = the Admin queue; requester = own branch/section/own tickets; everyone else = nothing.
   Local copies of the labels on purpose (helpers/admin_tickets.php is not loaded in the bell). Returns rows keyed by event key. */
function adt_live_notifications($conn, array $ctx) {
    $items = [];
    try {
        if (!ordesk_live_table_exists($conn, "admin_tickets") || intval($ctx["user_id"]) <= 0 || !empty($ctx["is_admin"])) return [];
        $uid = intval($ctx["user_id"]);
        $url = "admin_tickets.php?mode=view&id=";
        $type = function ($r) { return ($r["ticket_type"] === "BOOKING" ? "Courier Booking" : "Approval") . " ticket "; };
        $cols = "id,ticket_no,ticket_type,requester_name,requester_branch,requester_department,status,last_remarks,tracking_no,admin_by,updated_at";
        $from = function ($r) { return $r["requester_branch"] ?: ($r["requester_department"] ?: "a section"); };

        if (!empty($ctx["is_adl"])) {
            $rows = ordesk_live_rows($conn, "SELECT $cols FROM admin_tickets WHERE status='PENDING_ADL' AND adl_user_id=? ORDER BY updated_at DESC LIMIT 30", "i", $uid);
            foreach ($rows as $r) ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_ADL", $r["status"], "Ticket waiting for ADL", $type($r) . $r["ticket_no"] . " from " . $from($r) . " is waiting for your review.", $url . intval($r["id"]), "Review Ticket", 86, $r["updated_at"], true, $r["updated_at"]);
        }
        if (!empty($ctx["is_admin_office"])) {
            $rows = ordesk_live_rows($conn, "SELECT $cols FROM admin_tickets WHERE status='PENDING_ADMIN' ORDER BY updated_at DESC LIMIT 30");
            foreach ($rows as $r) ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_ADMIN", $r["status"], "Ticket waiting for Admin", $type($r) . $r["ticket_no"] . " from " . $from($r) . " is waiting for the Admin section.", $url . intval($r["id"]), "Review Ticket", 86, $r["updated_at"], true, $r["updated_at"]);
        }
        if (!empty($ctx["is_admin_office"])) { // self-booked deliveries + correction requests (V2.1076); nested so a missing table never hides the other rows
            try {
                if (ordesk_live_table_exists($conn, "admin_ticket_delivery")) {
                    $join = "SELECT t.id,t.ticket_no,t.requester_branch,t.requester_department,t.tracking_no,t.sent_at,d.fix_at,d.fix_data FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.status='BOOKED' AND t.requester_id<>?";
                    foreach (ordesk_live_rows($conn, "$join AND d.fix_at IS NOT NULL AND d.fix_by<>? ORDER BY d.fix_at DESC LIMIT 30", "ii", $uid, $uid) as $r) {
                        $asked = json_decode((string)$r["fix_data"], true);
                        $names = ["tracking_no" => "tracking number", "courier" => "courier", "origin_kind" => "branch or section", "company" => "branch or section", "vehicle" => "vehicle", "requested_at" => "booking date", "trip" => "trip", "via_branches" => "pasabay branches"];
                        $what = implode(", ", array_unique(array_intersect_key($names, (array)($asked["new"] ?? []))));
                        ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_FIX", "BOOKED", "Correction waiting for you", $r["ticket_no"] . " from " . $from($r) . " asks to change the " . ($what !== "" ? $what : "delivery details") . ".", $url . intval($r["id"]), "Review Ticket", 86, $r["fix_at"], true, $r["fix_at"]);
                    }
                    foreach (ordesk_live_rows($conn, "$join AND d.booked_by='SELF' AND t.sent_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY t.sent_at DESC LIMIT 30", "i", $uid) as $r)
                        ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_SELF", "BOOKED", "Self-booked delivery (for monitoring)", $r["ticket_no"] . " from " . $from($r) . " is booked. Tracking #: " . $r["tracking_no"] . ".", $url . intval($r["id"]), "View Ticket", 46, $r["sent_at"], false, $r["sent_at"]);
                }
            } catch (Throwable $e) {
                error_log("admin tickets bell (delivery): " . $e->getMessage());
            }
        }
        $branch = !empty($ctx["is_branch"]) ? (string)$ctx["branch"] : ""; $dept = !empty($ctx["is_branch"]) || ordesk_own_requests_only() ? "" : (string)$ctx["department"];
        $rows = ordesk_live_rows($conn,
            "SELECT $cols,adl_at FROM admin_tickets WHERE (requester_id=? OR (requester_type='BRANCH' AND requester_branch=?) OR (requester_type='HO' AND requester_department=?))"
            . " AND (status IN ('FOR_REVISION','APPROVED','BOOKED','REJECTED','CANCELLED','PENDING_INVOLVED') OR (status='PENDING_ADMIN' AND adl_at IS NOT NULL)) AND updated_at>=DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 30", "iss", $uid, $branch, $dept);
        foreach ($rows as $r) {
            $s = $r["status"];
            if ($s === "BOOKED" && $r["admin_by"] === null) continue; // Self-Book: no "Ticket booked" news to the people who booked it
            $title = ["PENDING_ADMIN" => "ADL approved your ticket", "PENDING_INVOLVED" => "Admin approved your ticket", "FOR_REVISION" => "Ticket needs revision", "APPROVED" => "Ticket approved", "BOOKED" => "Ticket booked", "REJECTED" => "Ticket rejected", "CANCELLED" => "Ticket cancelled"][$s] ?? "Ticket updated";
            $msg = $type($r) . $r["ticket_no"] . ($s === "PENDING_ADMIN" ? " was approved by ADL and is now with the Admin section." : ($s === "PENDING_INVOLVED" ? " was approved by the Admin section and is now waiting for the involved departments." : " is now " . ucwords(strtolower(str_replace("_", " ", $s))) . "."))
                . ($s === "BOOKED" && $r["tracking_no"] ? " Tracking #: " . $r["tracking_no"] . "." : "")
                . (in_array($s, ["FOR_REVISION", "REJECTED"], true) && $r["last_remarks"] ? " Remarks: " . mb_substr((string)$r["last_remarks"], 0, 200) : "");
            ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_UPDATE", $s, $title, $msg, $url . intval($r["id"]), $s === "FOR_REVISION" ? "Revise Ticket" : "View Ticket", $s === "FOR_REVISION" ? 82 : 46, $r["updated_at"], $s === "FOR_REVISION", $r["updated_at"]);
        }
        if (empty($ctx["is_branch"]) && trim((string)$ctx["department"]) !== "") { // an involved department sees tickets waiting for its approval (V2.1016)
            try {
                if (ordesk_live_table_exists($conn, "admin_ticket_marks")) {
                    $d = strtoupper(trim((string)$ctx["department"]));
                    $rows = ordesk_live_rows($conn, "SELECT $cols FROM admin_tickets WHERE status='PENDING_INVOLVED' AND ticket_type='APPROVAL' AND requester_id<>?"
                        . " AND EXISTS (SELECT 1 FROM admin_ticket_departments x WHERE x.ticket_id=admin_tickets.id AND x.kind='RECV' AND x.department=? AND x.department<>'ADMIN OFFICE')"
                        . " AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=admin_tickets.id AND m.department=?) ORDER BY updated_at DESC LIMIT 30", "iss", $uid, $d, $d);
                    foreach ($rows as $r) ordesk_live_add($items, "ADMIN_TICKETS", $r["id"], $r["ticket_no"], "ADT_INV", $r["status"], "Ticket waiting for your approval", $type($r) . $r["ticket_no"] . " from " . $from($r) . " needs your department's approval.", $url . intval($r["id"]), "Review Ticket", 86, $r["updated_at"], true, $r["updated_at"]);
                }
            } catch (Throwable $e) {
                error_log("admin tickets bell (involved): " . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        error_log("admin tickets bell: " . $e->getMessage());
        return [];
    }
    return $items;
}
