<?php
/* PATCH 184: Shared PMMD delivery action service for ORDESK Web + Telegram */

if (!function_exists("pmmdDeliveryEnsurePouchColumns")) {
    function pmmdDeliveryEnsurePouchColumns($conn) {
        if (!$conn) {
            return false;
        }

        $columns = [
            "pmmd_pickup_user_id" => "ALTER TABLE pouches ADD pmmd_pickup_user_id INT NULL DEFAULT NULL",
            "pmmd_pickup_email" => "ALTER TABLE pouches ADD pmmd_pickup_email VARCHAR(180) NULL DEFAULT NULL",
            "in_transit_at" => "ALTER TABLE pouches ADD in_transit_at DATETIME NULL DEFAULT NULL",
            "in_transit_synced_at" => "ALTER TABLE pouches ADD in_transit_synced_at DATETIME NULL DEFAULT NULL",
            "pmmd_handover_user_id" => "ALTER TABLE pouches ADD pmmd_handover_user_id INT NULL DEFAULT NULL",
            "pmmd_handover_email" => "ALTER TABLE pouches ADD pmmd_handover_email VARCHAR(180) NULL DEFAULT NULL",
            "handed_over_at" => "ALTER TABLE pouches ADD handed_over_at DATETIME NULL DEFAULT NULL",
            "handed_over_synced_at" => "ALTER TABLE pouches ADD handed_over_synced_at DATETIME NULL DEFAULT NULL"
        ];

        foreach ($columns as $column => $alterSql) {
            $safeColumn = mysqli_real_escape_string($conn, $column);
            $check = mysqli_query($conn, "SHOW COLUMNS FROM pouches LIKE '" . $safeColumn . "'");

            if ($check && mysqli_num_rows($check) === 0) {
                if (!mysqli_query($conn, $alterSql)) {
                    return false;
                }
            }
        }

        return true;
    }
}

if (!function_exists("pmmdDeliveryNormalizeActionAt")) {
    function pmmdDeliveryNormalizeActionAt($value) {
        $timezone = new DateTimeZone("Asia/Manila");
        $now = new DateTimeImmutable("now", $timezone);
        $value = trim((string)$value);

        if ($value === "") {
            return $now->format("Y-m-d H:i:s");
        }

        $parsed = DateTimeImmutable::createFromFormat("Y-m-d H:i:s", $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$parsed || (is_array($errors) && (($errors["warning_count"] ?? 0) > 0 || ($errors["error_count"] ?? 0) > 0))) {
            return $now->format("Y-m-d H:i:s");
        }

        if ($parsed > $now->modify("+5 minutes") || $parsed < $now->modify("-30 days")) {
            return $now->format("Y-m-d H:i:s");
        }

        return $parsed->format("Y-m-d H:i:s");
    }
}

if (!function_exists("pmmdDeliveryGetPouch")) {
    function pmmdDeliveryGetPouch($conn, $pouchId) {
        $pouchId = intval($pouchId);
        if (!$conn || $pouchId <= 0) {
            return null;
        }

        $stmt = mysqli_prepare($conn, "SELECT * FROM pouches WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, "i", $pouchId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }
}

if (!function_exists("pmmdDeliveryLoadActor")) {
    function pmmdDeliveryLoadActor($conn, $userId) {
        $userId = intval($userId);
        if (!$conn || $userId <= 0) {
            return null;
        }

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, full_name, email, role, department, branch, status
             FROM users
             WHERE id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if (!$row) {
            return null;
        }

        $role = strtoupper(trim((string)($row["role"] ?? "")));
        $department = strtoupper(trim((string)($row["department"] ?? "")));
        $status = strtoupper(trim((string)($row["status"] ?? "ACTIVE")));

        if (!in_array($role, ["STAFF", "MANAGER"], true)
            || !in_array($department, ["PMMD", "PMDD"], true)
            || $status !== "ACTIVE") {
            return null;
        }

        return [
            "user_id" => intval($row["id"]),
            "full_name" => (string)($row["full_name"] ?? ""),
            "email" => (string)($row["email"] ?? ""),
            "role" => $role,
            "department" => $department,
            "branch" => strtoupper(trim((string)($row["branch"] ?? "")))
        ];
    }
}

if (!function_exists("pmmdDeliveryLogActivity")) {
    function pmmdDeliveryLogActivity($conn, $actor, $action, $referenceCode, $details) {
        if (!$conn || !is_array($actor)) {
            return;
        }

        $userId = intval($actor["user_id"] ?? 0);
        $email = (string)($actor["email"] ?? "");
        $role = (string)($actor["role"] ?? "");
        $branch = (string)($actor["branch"] ?? "");
        $module = "POUCH_DELIVERY";
        $action = (string)$action;
        $referenceCode = (string)$referenceCode;
        $details = (string)$details;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO activity_logs
                (user_id, user_email, role, branch, module, action, reference_code, details)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            return;
        }

        mysqli_stmt_bind_param(
            $stmt,
            "isssssss",
            $userId,
            $email,
            $role,
            $branch,
            $module,
            $action,
            $referenceCode,
            $details
        );
        mysqli_stmt_execute($stmt);
    }
}

if (!function_exists("pmmdDeliveryResult")) {
    function pmmdDeliveryResult($ok, $message, $status = "", $pouch = null, $changed = false) {
        return [
            "ok" => (bool)$ok,
            "message" => (string)$message,
            "status" => strtoupper(trim((string)$status)),
            "pouch" => $pouch,
            "changed" => (bool)$changed
        ];
    }
}

if (!function_exists("pmmdDeliveryStartTransit")) {
    function pmmdDeliveryStartTransit($conn, $pouchId, $actorUserId, $actualActionAt = "", $source = "WEB") {
        if (!pmmdDeliveryEnsurePouchColumns($conn)) {
            return pmmdDeliveryResult(false, "PMMD tracking columns are not available.");
        }

        $actor = pmmdDeliveryLoadActor($conn, $actorUserId);
        if (!$actor) {
            return pmmdDeliveryResult(false, "Only an active PMMD account can start pouch transit.");
        }

        $pouch = pmmdDeliveryGetPouch($conn, $pouchId);
        if (!$pouch) {
            return pmmdDeliveryResult(false, "Pouch record was not found.");
        }

        $status = strtoupper(trim((string)($pouch["status"] ?? "")));
        if (in_array($status, ["IN_TRANSIT", "HANDED_OVER", "COMPLETED"], true)) {
            return pmmdDeliveryResult(true, "This pouch was already moved past the pickup stage.", $status, $pouch, false);
        }

        if ($status !== "FOR_PMMD_PICKUP") {
            return pmmdDeliveryResult(false, "This pouch is no longer available for PMMD pickup.", $status, $pouch, false);
        }

        $actualActionAt = pmmdDeliveryNormalizeActionAt($actualActionAt);
        $pmmdEmail = (string)$actor["email"];
        $userId = intval($actor["user_id"]);

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE pouches
             SET status = 'IN_TRANSIT',
                 current_branch = 'PMMD',
                 pmmd_pickup_user_id = ?,
                 pmmd_pickup_email = ?,
                 in_transit_at = ?,
                 in_transit_synced_at = NOW(),
                 updated_by = ?
             WHERE id = ?
               AND status = 'FOR_PMMD_PICKUP'"
        );

        if (!$stmt) {
            return pmmdDeliveryResult(false, "Unable to prepare the PMMD pickup update.", $status, $pouch, false);
        }

        mysqli_stmt_bind_param($stmt, "issii", $userId, $pmmdEmail, $actualActionAt, $userId, $pouchId);
        $executed = mysqli_stmt_execute($stmt);

        if (!$executed || mysqli_stmt_affected_rows($stmt) <= 0) {
            $latest = pmmdDeliveryGetPouch($conn, $pouchId);
            $latestStatus = strtoupper(trim((string)($latest["status"] ?? "")));
            if (in_array($latestStatus, ["IN_TRANSIT", "HANDED_OVER", "COMPLETED"], true)) {
                return pmmdDeliveryResult(true, "This pouch was already updated by another PMMD user.", $latestStatus, $latest, false);
            }

            return pmmdDeliveryResult(false, "Unable to start transit. The pouch may have already been updated.", $latestStatus, $latest, false);
        }

        $source = strtoupper(trim((string)$source));
        pmmdDeliveryLogActivity(
            $conn,
            $actor,
            "PMMD_START_IN_TRANSIT",
            (string)($pouch["pouch_code"] ?? ""),
            "PMMD picked up the pouch and started transit from "
                . ($pouch["source_branch"] ?? "-")
                . " to " . ($pouch["target_branch"] ?? "-")
                . " / Source: " . ($source !== "" ? $source : "WEB")
                . " / Actual action: " . $actualActionAt
                . " / Server sync: " . date("Y-m-d H:i:s")
        );

        $latest = pmmdDeliveryGetPouch($conn, $pouchId);
        return pmmdDeliveryResult(true, "Pouch is now IN TRANSIT. The 72-hour delivery timer has started.", "IN_TRANSIT", $latest, true);
    }
}

if (!function_exists("pmmdDeliveryHandOver")) {
    function pmmdDeliveryHandOver($conn, $pouchId, $actorUserId, $actualActionAt = "", $source = "WEB") {
        if (!pmmdDeliveryEnsurePouchColumns($conn)) {
            return pmmdDeliveryResult(false, "PMMD tracking columns are not available.");
        }

        $actor = pmmdDeliveryLoadActor($conn, $actorUserId);
        if (!$actor) {
            return pmmdDeliveryResult(false, "Only an active PMMD account can hand over a pouch.");
        }

        $pouch = pmmdDeliveryGetPouch($conn, $pouchId);
        if (!$pouch) {
            return pmmdDeliveryResult(false, "Pouch record was not found.");
        }

        $status = strtoupper(trim((string)($pouch["status"] ?? "")));
        if (in_array($status, ["HANDED_OVER", "COMPLETED"], true)) {
            return pmmdDeliveryResult(true, "This pouch was already handed over or received by the destination.", $status, $pouch, false);
        }

        if ($status !== "IN_TRANSIT") {
            return pmmdDeliveryResult(false, "This pouch is no longer available for handover.", $status, $pouch, false);
        }

        $target = strtoupper(trim((string)($pouch["target_branch"] ?? "")));
        if ($target === "") {
            return pmmdDeliveryResult(false, "This pouch has no delivery destination.", $status, $pouch, false);
        }

        $actualActionAt = pmmdDeliveryNormalizeActionAt($actualActionAt);
        $pmmdEmail = (string)$actor["email"];
        $userId = intval($actor["user_id"]);

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE pouches
             SET status = 'HANDED_OVER',
                 current_branch = ?,
                 pmmd_handover_user_id = ?,
                 pmmd_handover_email = ?,
                 handed_over_at = ?,
                 handed_over_synced_at = NOW(),
                 updated_by = ?
             WHERE id = ?
               AND status = 'IN_TRANSIT'"
        );

        if (!$stmt) {
            return pmmdDeliveryResult(false, "Unable to prepare the PMMD handover update.", $status, $pouch, false);
        }

        mysqli_stmt_bind_param($stmt, "sissii", $target, $userId, $pmmdEmail, $actualActionAt, $userId, $pouchId);
        $executed = mysqli_stmt_execute($stmt);

        if (!$executed || mysqli_stmt_affected_rows($stmt) <= 0) {
            $latest = pmmdDeliveryGetPouch($conn, $pouchId);
            $latestStatus = strtoupper(trim((string)($latest["status"] ?? "")));
            if (in_array($latestStatus, ["HANDED_OVER", "COMPLETED"], true)) {
                return pmmdDeliveryResult(true, "This pouch was already handed over or received.", $latestStatus, $latest, false);
            }

            return pmmdDeliveryResult(false, "Unable to hand over the pouch. It may have already been updated.", $latestStatus, $latest, false);
        }

        $source = strtoupper(trim((string)$source));
        pmmdDeliveryLogActivity(
            $conn,
            $actor,
            "PMMD_HAND_OVER",
            (string)($pouch["pouch_code"] ?? ""),
            "PMMD handed over the pouch to " . $target
                . " / Source: " . ($source !== "" ? $source : "WEB")
                . " / Actual action: " . $actualActionAt
                . " / Server sync: " . date("Y-m-d H:i:s")
        );

        $latest = pmmdDeliveryGetPouch($conn, $pouchId);
        return pmmdDeliveryResult(true, "Pouch handed over to " . $target . ". Waiting for destination Receive Pouch.", "HANDED_OVER", $latest, true);
    }
}
?>
