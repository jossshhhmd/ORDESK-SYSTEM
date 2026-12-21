<?php
/* Monthly Supplies bell source (V2.1042). Isolated like adt_notifications.php: any error = no rows, all queries bound.
   Requester (own section/branch): "kit released, confirm receipt". Admin Office: open "ran out early" flags + kits waiting to be released.
   Everyone else, and a non-acting System Admin, gets nothing. */
function ms_live_notifications($conn, array $ctx) {
    $items = [];
    try {
        if (intval($ctx["user_id"]) <= 0 || !empty($ctx["is_admin"])) return [];
        if (!ordesk_live_table_exists($conn, "supply_monthly_issues") || !ordesk_live_table_exists($conn, "supply_allotments")) return [];
        require_once __DIR__ . "/monthly_supplies.php";
        $period = date("Y-m");
        $url = "monthly_supplies.php";

        $me = function_exists("ms_session_requester") ? ms_session_requester() : null;
        if ($me && empty($ctx["is_admin_office"])) {
            $rows = ordesk_live_rows($conn, "SELECT MAX(id) AS id, COUNT(*) AS n, MAX(issued_at) AS at FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? AND status='ISSUED' AND receiver_name IS NULL", "sss", $period, $me["type"], $me["name"]);
            $r = $rows[0] ?? null;
            if ($r && intval($r["n"]) > 0) {
                ordesk_live_add($items, "MONTHLY_SUPPLIES", $r["id"], "Monthly kit", "MS_CONFIRM", "RELEASED", "Your monthly kit was released",
                    "Admin released your " . date("F Y") . " supplies. Please confirm that you received them.", $url . "?p=" . $period, "Confirm receipt", 80, $r["at"]);
            }
        }

        if (function_exists("ms_is_adl") && ms_is_adl() && ordesk_live_table_exists($conn, "supply_runout_flags")) { // Branch reports waiting for this ADL
            $rows = ordesk_live_rows($conn, "SELECT MAX(id) AS id, COUNT(*) AS n, MAX(flagged_at) AS at FROM supply_runout_flags WHERE adl_stage='PENDING' AND adl_user_id=?", "i", intval($ctx["user_id"]));
            $r = $rows[0] ?? null;
            if ($r && intval($r["n"]) > 0) {
                ordesk_live_add($items, "MONTHLY_SUPPLIES", $r["id"], "ADL review", "MS_ADL", (string)$r["n"], "Ran out early reports to review",
                    intval($r["n"]) . " branch report" . (intval($r["n"]) === 1 ? " is" : "s are") . " waiting for your decision.", $url . "?tab=adl", "Review", 82, $r["at"]);
            }
        }
        if ($me && $me["type"] === "BRANCH" && ordesk_live_table_exists($conn, "supply_runout_flags")) { // ADL asked this branch for a new photo
            $rows = ordesk_live_rows($conn, "SELECT MAX(id) AS id, COUNT(*) AS n, MAX(adl_decided_at) AS at FROM supply_runout_flags WHERE adl_stage='RETURNED' AND requester_type=? AND requester_name=?", "ss", $me["type"], $me["name"]);
            $r = $rows[0] ?? null;
            if ($r && intval($r["n"]) > 0) {
                ordesk_live_add($items, "MONTHLY_SUPPLIES", $r["id"], "Ran out early", "MS_RETURNED", (string)$r["n"], "Your ADL needs a new photo",
                    "Your ADL returned a Ran out early report. Send a new photo so it can be approved.", $url, "Open", 81, $r["at"]);
            }
        }

        if (!empty($ctx["is_admin_office"])) {
            if (ordesk_live_table_exists($conn, "supply_runout_flags")) {
                $rows = ordesk_live_rows($conn, "SELECT f.id, f.requester_name, f.flagged_at, i.item_description FROM supply_runout_flags f JOIN office_supply_items i ON i.id=f.supply_item_id WHERE f.status='OPEN' AND f.adl_stage IN ('NONE','APPROVED') ORDER BY f.flagged_at DESC LIMIT 30");
                foreach ($rows as $r) {
                    ordesk_live_add($items, "MONTHLY_SUPPLIES", $r["id"], "Ran out early", "MS_FLAG", "OPEN", "Supply ran out early",
                        $r["requester_name"] . " reported that " . $r["item_description"] . " ran out early.", $url . "?tab=issue&f=flag", "Open", 78, $r["flagged_at"]);
                }
            }
            $c = ms_status_counts(ms_requesters($conn, $period));
            if (intval($c["pending"]) > 0) {
                // record id = the period as a number (202612) so there is one standing item per month; status carries the count so the bell re-alerts when it changes.
                ordesk_live_add($items, "MONTHLY_SUPPLIES", intval(str_replace("-", "", $period)), "Monthly kits", "MS_PENDING", (string)$c["pending"], "Kits waiting to be released",
                    intval($c["pending"]) . " monthly kit" . (intval($c["pending"]) === 1 ? " is" : "s are") . " waiting to be released for " . date("F Y") . ".", $url . "?tab=issue&f=pending", "Open", 60, date("Y-m-d H:i:s"));
            }
        }
    } catch (Throwable $e) {
        error_log("monthly supplies bell: " . $e->getMessage());
        return [];
    }
    return $items;
}
