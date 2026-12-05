<?php
/* PATCH V2 369: Barcode Requests may share request-linked pouches without changing normal Pouch Delivery. */
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH 327: Authoritative Pouch Contents — one Pouch ID, one item list for every role/lifecycle view; duplicate-save protection. */
/* PATCH 326: Complete Pouch Contents — explicit Additional Item source, dispatch snapshot, shared details/receive/history dataset. */
/* PATCH 325: Request-linked Draft Pouch UI/copy cleanup — professional English, structured linked requests/items/additional items/delivery details. */
/* PATCH 322: Request-linked Draft Pouch auto-destination, additional-item support, direct dispatch, dispatch-time inventory deduction. */
/* PATCH 310: Linked Branch stock requests validate exact pouch payload. */
/* PATCH 307: Manager Oversight — full Pouch visibility with hard read-only enforcement. */
/* PATCH 303: Stock Request prefill/link + automatic delivery status sync. */
/* PATCH 270: Office Staff courier accountability — Delivered By name with active staff suggestions */
/* PATCH 244: Delivery Courier Selection — PMMD special flow, all other couriers direct receive */
/* PATCH 184: PMMD Telegram Pickup + Handover Integration */
/* PATCH 179: PMMD Mobile Courier Flow + 72-Hour In-Transit Tracking */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/* PATCH 78: Secure Merge — Pouch Receiving Signature Proof */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/pmmd_delivery.php";
require_once __DIR__ . "/helpers/telegram_pmmd.php";
require_once __DIR__ . "/helpers/stock_requests.php";
require_once __DIR__ . "/helpers/barcode_requests.php";
require_once __DIR__ . "/helpers/certificate_requests.php";
require_once __DIR__ . "/helpers/pouch_contents.php";
require_once __DIR__ . "/helpers/barcode_feedback.php";

ordesk_require_module_access("POUCH_DELIVERY", "Only Stock Control, PMMD, and branch accounts can open Pouch Delivery.");
ordesk_require_module_manage_on_post("POUCH_DELIVERY");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");
$sc_tag = strtoupper($_SESSION["sc_tag"] ?? "");

// Centralized checks use the effective session identity, including Admin acting mode.
$stockReferenceSearch = ordesk_is_stock_team() && !ordesk_is_manager_oversight();

$branches = ["OFAR", "OGAL", "OMEG", "ORMI", "OMOA", "OBIC"];

$stockRequestPrefill = null;
$stockRequestPrefillItems = [];
$stockRequestPrefillTargetBranch = "";
$stockRequestPrefillId = intval($_GET["stock_request_id"] ?? 0);
if ($stockRequestPrefillId > 0 && ($role === "ADMIN" || (function_exists("ordesk_is_stock_team") && ordesk_is_stock_team()))) {
    try {
        stockreq_ensure_schema($conn);
        $candidate = stockreq_get($conn, $stockRequestPrefillId);
        if ($candidate
            && in_array((string)$candidate["request_type"], ["BRANCH_MATERIAL", "BRANCH_SOLUTION"], true)
            && (string)$candidate["status"] === "READY_FOR_POUCH") {
            $stockRequestPrefill = $candidate;
            $stockRequestPrefillItems = stockreq_items($conn, $stockRequestPrefillId);
            $stockRequestPrefillTargetBranch = strtoupper(trim((string)$candidate["branch"]));
        }
    } catch (Throwable $e) {
        error_log("ORDESK Stock Request pouch prefill: " . $e->getMessage());
    }
}

$isPmmd = function_exists("ordesk_is_pmmd_team") ? ordesk_is_pmmd_team() : (in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["PMMD", "PMDD"], true));
$isManagerOversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
$can_access_pouch_delivery = $role === "ADMIN"
    || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : $role === "STOCK_CONTROL")
    || $isPmmd
    || $isManagerOversight
    || ($role === "RETAIL" && $branch !== "");
if (!$can_access_pouch_delivery) {
    ordesk_forbidden("Only Stock Control, PMMD, and branch accounts can open Pouch Delivery.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function pouchQtyText($qty, $unit = "") {
    $qty = (float)$qty;
    $num = rtrim(rtrim(number_format($qty, 2, ".", ""), "0"), ".");
    $unit = strtoupper(trim((string)$unit));
    if ($unit === "PCS" || $unit === "PC" || $unit === "UNIT") return $num . " " . (abs($qty - 1.0) < 0.00001 ? "pc" : "pcs");
    if ($unit === "LITER" || $unit === "LITERS") return $num . " " . (abs($qty - 1.0) < 0.00001 ? "Liter" : "Liters");
    if ($unit === "GRAM" || $unit === "G") return $num . " g";
    if ($unit === "ML") return $num . " ML";
    return $unit !== "" ? $num . " " . trim((string)$unit) : $num;
}

function pouchLinkedRequestedText($item) {
    if (function_exists("stockreq_branch_requested_text")) {
        return stockreq_branch_requested_text([
            "unit_type" => $item["linked_unit_type"] ?? "UNIT",
            "size_ml" => $item["linked_size_ml"] ?? null,
            "requested_qty" => $item["linked_requested_qty"] ?? 0,
        ]);
    }
    return pouchQtyText((float)($item["linked_requested_qty"] ?? 0), (string)($item["unit_label"] ?? ""));
}

function pouchLinkedReleaseText($item) {
    $qty = (float)($item["linked_release_qty"] ?? $item["quantity"] ?? 0);
    if (function_exists("stockreq_branch_release_text")) {
        return stockreq_branch_release_text([
            "unit_type" => $item["linked_unit_type"] ?? "UNIT",
            "size_ml" => $item["linked_size_ml"] ?? null,
            "requested_qty" => $item["linked_requested_qty"] ?? 0,
        ], $qty);
    }
    return pouchQtyText($qty, (string)($item["unit_label"] ?? ""));
}

function pouchIsStockTeam() {
    $role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
    $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));

    return $role === "ADMIN"
        || $role === "STOCK_CONTROL"
        || (in_array($role, ["STAFF", "MANAGER"], true)
            && in_array($department, ["STOCK MANAGEMENT", "STOCK CONTROL", "STOCK MANAGEMENT / STOCK CONTROL"], true));
}

function pouchIsPmmdTeam() {
    if (function_exists("ordesk_is_pmmd_team")) {
        return ordesk_is_pmmd_team();
    }

    $role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
    $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));

    return in_array($role, ["STAFF", "MANAGER"], true)
        && in_array($department, ["PMMD", "PMDD"], true);
}

function pouchCourierOptions() {
    return [
        "PMMD" => "PMMD Courier",
        "LGT_DRIVER" => "LGT Driver",
        "OFFICE_STAFF" => "Office Staff",
        "STORE_STAFF" => "Store Staff",
        "OTHER" => "Other"
    ];
}

function pouchCourierLabel($code) {
    $code = strtoupper(trim((string)$code));
    $options = pouchCourierOptions();
    return $options[$code] ?? "";
}

function pouchNormalizeCourier($value) {
    $value = strtoupper(trim((string)$value));
    return array_key_exists($value, pouchCourierOptions()) ? $value : "";
}

function pouchActiveOfficeStaffNames($conn) {
    $names = [];
    $sql = "SELECT DISTINCT full_name FROM users WHERE UPPER(status)='ACTIVE' AND UPPER(role) IN ('STAFF','MANAGER') AND full_name IS NOT NULL AND TRIM(full_name)<>'' ORDER BY full_name ASC LIMIT 120";
    $result = @mysqli_query($conn, $sql);
    if (!$result) return $names;

    while ($row = mysqli_fetch_assoc($result)) {
        $name = trim((string)($row['full_name'] ?? ''));
        if ($name !== '') $names[] = $name;
    }
    return array_values(array_unique($names));
}

function pouchDeliveryLimitHours() {
    return 72;
}

function pouchNormalizeClientActionAt($value) {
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

function pouchDeliveryTimingInfo($pouch) {
    $startedRaw = trim((string)($pouch["in_transit_at"] ?? ""));
    if ($startedRaw === "" || $startedRaw === "0000-00-00 00:00:00") {
        return [
            "started_at" => "",
            "deadline_at" => "",
            "label" => "Timer starts when PMMD taps In Transit",
            "class" => "waiting",
            "seconds" => 0,
            "is_live" => false
        ];
    }

    $startedTs = strtotime($startedRaw);
    if (!$startedTs) {
        return [
            "started_at" => "",
            "deadline_at" => "",
            "label" => "Timer not available",
            "class" => "waiting",
            "seconds" => 0,
            "is_live" => false
        ];
    }

    $deadlineTs = $startedTs + (pouchDeliveryLimitHours() * 3600);
    $status = strtoupper(trim((string)($pouch["status"] ?? "")));
    $receivedTs = strtotime((string)($pouch["_received_at"] ?? "")) ?: null;
    $compareTs = ($status === "COMPLETED" && $receivedTs) ? $receivedTs : time();
    $remaining = $deadlineTs - $compareTs;
    $absolute = abs($remaining);
    $days = intdiv($absolute, 86400);
    $hours = intdiv($absolute % 86400, 3600);
    $minutes = intdiv($absolute % 3600, 60);
    $duration = ($days > 0 ? $days . "d " : "") . $hours . "h " . $minutes . "m";

    if ($status === "COMPLETED" && $receivedTs) {
        $label = $receivedTs <= $deadlineTs ? "Received On Time" : "Late Received by " . $duration;
        $class = $receivedTs <= $deadlineTs ? "ontime" : "overdue";
        $remainingForClient = 0;
    } else {
        $label = $remaining >= 0 ? $duration . " remaining" : $duration . " overdue";
        $class = $remaining >= 0 ? "ontime" : "overdue";
        $remainingForClient = $remaining;
    }

    return [
        "started_at" => date("M d, Y h:i A", $startedTs),
        "deadline_at" => date("M d, Y h:i A", $deadlineTs),
        "label" => $label,
        "class" => $class,
        "seconds" => $remainingForClient,
        "is_live" => $status !== "COMPLETED"
    ];
}

function flash($type, $message) {
    $_SESSION["flash_" . $type] = $message;
}

function redirectSelf() {
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && ($_POST["pmmd_sync_request"] ?? "") === "1") {
        $error = (string)($_SESSION["flash_error"] ?? "");
        $success = (string)($_SESSION["flash_success"] ?? "");
        unset($_SESSION["flash_error"], $_SESSION["flash_success"]);

        header("Content-Type: application/json; charset=UTF-8");
        http_response_code($error === "" ? 200 : 409);
        echo json_encode([
            "ok" => $error === "",
            "message" => $error !== "" ? $error : ($success !== "" ? $success : "Action synced successfully.")
        ]);
        exit;
    }

    header("Location: pouch_delivery.php");
    exit;
}

function getFlash($type) {
    $key = "flash_" . $type;
    if (!empty($_SESSION[$key])) {
        $msg = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $msg;
    }
    return "";
}

function logActivity($conn, $module, $action, $reference_code, $details) {
    $user_id = intval($_SESSION["user_id"] ?? 0);
    $user_email = $_SESSION["email"] ?? "";
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    $sql = "INSERT INTO activity_logs 
            (user_id, user_email, role, branch, module, action, reference_code, details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "isssssss",
        $user_id,
        $user_email,
        $role,
        $branch,
        $module,
        $action,
        $reference_code,
        $details
    );
    mysqli_stmt_execute($stmt);
}

function generateCode($conn, $prefix) {
    $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";

    for ($try = 0; $try < 50; $try++) {
        $rand = "";
        for ($i = 0; $i < 4; $i++) {
            $rand .= $chars[random_int(0, strlen($chars) - 1)];
        }

        $code = $prefix . "-PCH-" . $rand;

        $stmt = mysqli_prepare($conn, "SELECT id FROM pouches WHERE pouch_code = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $code);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) === 0) {
            return $code;
        }
    }

    return $prefix . "-PCH-" . time();
}

function generateReceiptNo($conn) {
    $prefix = "RCPT-" . date("Ymd");

    for ($try = 0; $try < 50; $try++) {
        $rand = random_int(1000, 9999);
        $receipt_no = $prefix . "-" . $rand;

        $stmt = mysqli_prepare($conn, "SELECT id FROM pouch_receipts WHERE receipt_no = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $receipt_no);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) === 0) {
            return $receipt_no;
        }
    }

    return $prefix . "-" . time();
}

function getPouchById($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouches WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_assoc($result);
}

function getItemCount($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM pouch_items WHERE pouch_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function sanitizeUploadFileName($name) {
    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$name);
    $name = trim($name, "._-");
    return $name !== "" ? $name : "attachment";
}

function savePouchItemAttachment($fieldName, $index, $pouchCode) {
    if (empty($fieldName) || !isset($_FILES[$fieldName])) {
        return ["", ""];
    }

    $file = $_FILES[$fieldName];

    if (is_array($file["name"])) {
        $originalName = $file["name"][$index] ?? "";
        $tmpName = $file["tmp_name"][$index] ?? "";
        $error = intval($file["error"][$index] ?? UPLOAD_ERR_NO_FILE);
        $size = intval($file["size"][$index] ?? 0);
    } else {
        $originalName = $file["name"] ?? "";
        $tmpName = $file["tmp_name"] ?? "";
        $error = intval($file["error"] ?? UPLOAD_ERR_NO_FILE);
        $size = intval($file["size"] ?? 0);
    }

    if ($error === UPLOAD_ERR_NO_FILE || $originalName === "") {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $tmpName,
        $originalName,
        $size,
        $error,
        "Pouch attachment"
    );

    if (!$fileInfo) {
        return ["", ""];
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "pouch_attachments";
    ordesk_ensure_upload_dir($uploadDir);

    $safeOriginal = sanitizeUploadFileName($fileInfo["original_name"]);
    $safePouch = sanitizeUploadFileName($pouchCode);
    $storedName = $safePouch . "_" . date("Ymd_His") . "_" . bin2hex(random_bytes(4)) . "_" . $safeOriginal;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        throw new Exception("Failed to save attachment file.");
    }

    return ["uploads/pouch_attachments/" . $storedName, $fileInfo["original_name"]];
}

function normalizeBulkItems($codeKey, $categoryKey, $quantityKey, $attachmentKey = "") {
    $codes = $_POST[$codeKey] ?? [];
    $categories = $_POST[$categoryKey] ?? [];
    $quantities = $_POST[$quantityKey] ?? [];

    if (!is_array($codes)) $codes = [$codes];
    if (!is_array($categories)) $categories = [$categories];
    if (!is_array($quantities)) $quantities = [$quantities];

    $items = [];

    foreach ($codes as $index => $code) {
        $stocks = trim((string)$code);
        $description = trim((string)($categories[$index] ?? ""));
        $qtyRaw = trim((string)($quantities[$index] ?? ""));
        $quantity = ($qtyRaw === "") ? 0 : (is_numeric($qtyRaw) ? (float)$qtyRaw : -1);

        $hasAttachment = false;
        if ($attachmentKey !== "" && isset($_FILES[$attachmentKey])) {
            if (is_array($_FILES[$attachmentKey]["name"])) {
                $hasAttachment = trim((string)($_FILES[$attachmentKey]["name"][$index] ?? "")) !== "";
            } else {
                $hasAttachment = trim((string)($_FILES[$attachmentKey]["name"] ?? "")) !== "";
            }
        }

        // Completely blank rows are ignored.
        if ($stocks === "" && $description === "" && !$hasAttachment) {
            continue;
        }

        // A pouch item can be saved with Stocks, Description, Attachment, or any combination.
        // Quantity is optional. Blank quantity is saved as 0 internally and shown as "-".
        if ($quantity < 0) {
            return [false, "Quantity cannot be negative.", []];
        }

        $items[] = [
            "item_code" => $stocks,
            "category" => $description,
            "quantity" => $quantity,
            "attachment_field" => $attachmentKey,
            "attachment_index" => $index
        ];
    }

    if (count($items) === 0) {
        return [false, "Please add at least one Item, Description, or Attachment before saving the pouch.", []];
    }

    return [true, "", $items];
}

/* Pouch contents retrieval/snapshot logic is centralized in helpers/pouch_contents.php.
   Keep this page focused on permissions, workflow actions, and presentation. */

function getPouchLinkedStockRequests($conn,$pouch_id) {
    if (!function_exists('stockreq_table_exists') || !stockreq_table_exists($conn,'stock_requests')) return [];
    $stmt=mysqli_prepare($conn,"SELECT id,request_no,branch,fulfillment_status,status FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') ORDER BY id ASC");
    if(!$stmt)return[];mysqli_stmt_bind_param($stmt,'i',$pouch_id);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$rows=[];while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;mysqli_stmt_close($stmt);return$rows;
}

function getPouchLinkedBarcodeRequests($conn,$pouch_id) {
    if (!function_exists('barcode_table_exists') || !barcode_table_exists($conn,'barcode_requests')) return [];
    $stmt=mysqli_prepare($conn,"SELECT id,request_no,branch,barcode_for_label,prepared_qty,status FROM barcode_requests WHERE pouch_id=? ORDER BY id ASC");
    if(!$stmt)return[];mysqli_stmt_bind_param($stmt,'i',$pouch_id);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$rows=[];while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;mysqli_stmt_close($stmt);return$rows;
}

function getLatestReceipt($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_receipts WHERE pouch_id = ? ORDER BY created_at DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_assoc($result);
}

function getPouchReceipts($conn, $pouch_id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_receipts WHERE pouch_id = ? ORDER BY received_at DESC, created_at DESC");
    mysqli_stmt_bind_param($stmt, "i", $pouch_id);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

function ensurePouchArchiveColumns($conn) {
    $columns = [
        "archived_status" => "ALTER TABLE pouches ADD archived_status VARCHAR(30) NULL AFTER status",
        "archived_at" => "ALTER TABLE pouches ADD archived_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at",
        "archived_by" => "ALTER TABLE pouches ADD archived_by INT NULL AFTER archived_at"
    ];

    foreach ($columns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM pouches LIKE '$safeColumn'");

        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }
}

function ensurePouchReceiptVerificationColumns($conn) {
    $columns = [
        "verification_method" => "ALTER TABLE pouch_receipts ADD verification_method VARCHAR(80) NULL AFTER signature_data_url",
        "verification_code" => "ALTER TABLE pouch_receipts ADD verification_code VARCHAR(150) NULL AFTER verification_method",
        "verification_note" => "ALTER TABLE pouch_receipts ADD verification_note TEXT NULL AFTER verification_code"
    ];

    foreach ($columns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM pouch_receipts LIKE '$safeColumn'");

        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }
}

function ensurePouchItemAttachmentColumns($conn) {
    $columns = [
        "attachment_path" => "ALTER TABLE pouch_items ADD attachment_path VARCHAR(255) NULL AFTER category",
        "attachment_name" => "ALTER TABLE pouch_items ADD attachment_name VARCHAR(255) NULL AFTER attachment_path"
    ];

    foreach ($columns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM pouch_items LIKE '$safeColumn'");

        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }
}

function ensurePouchPmmdColumns($conn) {
    $columns = [
        "pmmd_pickup_user_id" => "ALTER TABLE pouches ADD pmmd_pickup_user_id INT NULL",
        "pmmd_pickup_email" => "ALTER TABLE pouches ADD pmmd_pickup_email VARCHAR(190) NULL",
        "in_transit_at" => "ALTER TABLE pouches ADD in_transit_at DATETIME NULL DEFAULT NULL",
        "in_transit_synced_at" => "ALTER TABLE pouches ADD in_transit_synced_at DATETIME NULL DEFAULT NULL",
        "pmmd_handover_user_id" => "ALTER TABLE pouches ADD pmmd_handover_user_id INT NULL",
        "pmmd_handover_email" => "ALTER TABLE pouches ADD pmmd_handover_email VARCHAR(190) NULL",
        "handed_over_at" => "ALTER TABLE pouches ADD handed_over_at DATETIME NULL DEFAULT NULL",
        "handed_over_synced_at" => "ALTER TABLE pouches ADD handed_over_synced_at DATETIME NULL DEFAULT NULL"
    ];

    foreach ($columns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM pouches LIKE '$safeColumn'");
        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }

    $statusCheck = mysqli_query($conn, "SHOW COLUMNS FROM pouches LIKE 'status'");
    if ($statusCheck && ($statusRow = mysqli_fetch_assoc($statusCheck))) {
        $type = strtolower((string)($statusRow["Type"] ?? ""));
        $needsWiderStatus = strpos($type, "enum(") === 0;
        if (preg_match('/^varchar\((\d+)\)/', $type, $matches)) {
            $needsWiderStatus = intval($matches[1]) < 40;
        }
        if ($needsWiderStatus) {
            mysqli_query($conn, "ALTER TABLE pouches MODIFY status VARCHAR(40) NOT NULL DEFAULT 'DRAFT'");
        }
    }
}

function ensurePouchCourierColumns($conn) {
    $columns = [
        "delivery_courier" => "ALTER TABLE pouches ADD delivery_courier VARCHAR(30) NULL AFTER target_branch",
        "delivery_courier_name" => "ALTER TABLE pouches ADD delivery_courier_name VARCHAR(150) NULL AFTER delivery_courier",
        "delivery_selected_by" => "ALTER TABLE pouches ADD delivery_selected_by INT NULL AFTER delivery_courier_name",
        "delivery_selected_at" => "ALTER TABLE pouches ADD delivery_selected_at DATETIME NULL DEFAULT NULL AFTER delivery_selected_by"
    ];

    foreach ($columns as $column => $alterSql) {
        $safeColumn = mysqli_real_escape_string($conn, $column);
        $check = mysqli_query($conn, "SHOW COLUMNS FROM pouches LIKE '$safeColumn'");
        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $alterSql);
        }
    }

    // Active records already inside the PMMD courier flow before PATCH 244 are safely identifiable.
    mysqli_query($conn, "UPDATE pouches
        SET delivery_courier = 'PMMD'
        WHERE (delivery_courier IS NULL OR delivery_courier = '')
          AND status IN ('FOR_PMMD_PICKUP','IN_TRANSIT','HANDED_OVER')");
}

function canPmmdStartTransit($pouch) {
    return pouchIsPmmdTeam() && strtoupper((string)($pouch["status"] ?? "")) === "FOR_PMMD_PICKUP";
}

function canPmmdHandOver($pouch) {
    return pouchIsPmmdTeam() && strtoupper((string)($pouch["status"] ?? "")) === "IN_TRANSIT";
}

function canViewPouch($pouch) {
    $role = strtoupper((string)($_SESSION["role"] ?? ""));
    $branch = strtoupper((string)($_SESSION["branch"] ?? ""));
    $status = strtoupper((string)($pouch["status"] ?? ""));

    if (function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight()) {
        return true;
    }

    if (pouchIsStockTeam()) {
        return true;
    }

    if (pouchIsPmmdTeam()) {
        if (in_array($status, ["FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER"], true)) {
            return true;
        }

        $currentUserId = intval($_SESSION["user_id"] ?? 0);
        return $status === "COMPLETED"
            && ($currentUserId === intval($pouch["pmmd_pickup_user_id"] ?? 0)
                || $currentUserId === intval($pouch["pmmd_handover_user_id"] ?? 0));
    }

    if ($role === "RETAIL") {
        return (
            strtoupper((string)($pouch["source_branch"] ?? "")) === $branch ||
            strtoupper((string)($pouch["target_branch"] ?? "")) === $branch ||
            strtoupper((string)($pouch["current_branch"] ?? "")) === $branch
        );
    }

    return false;
}

function canAddItem($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    if ($role === "RETAIL") {
        return $pouch["source_branch"] === $branch && $pouch["status"] === "DRAFT";
    }

    if (pouchIsStockTeam()) {
        if ($pouch["source_branch"] === "SM" && $pouch["current_branch"] === "SM" && $pouch["status"] === "DRAFT" && intval($pouch["request_linked"] ?? 0) === 1) return true;
        return $pouch["source_branch"] === "SM"
            && $pouch["current_branch"] === "SM"
            && $pouch["status"] === "IN_STORAGE";
    }

    return false;
}

function canDispatchRequestLinkedPouch($pouch) {
    return pouchIsStockTeam()
        && strtoupper((string)($pouch["source_branch"] ?? "")) === "SM"
        && strtoupper((string)($pouch["current_branch"] ?? "")) === "SM"
        && strtoupper((string)($pouch["status"] ?? "")) === "DRAFT"
        && intval($pouch["request_linked"] ?? 0) === 1
        && trim((string)($pouch["target_branch"] ?? "")) !== "";
}

function canSendToSm($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    return $role === "RETAIL"
        && $pouch["source_branch"] === $branch
        && $pouch["status"] === "DRAFT";
}

function canCancelPouch($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    if ($role === "ADMIN" && $pouch["status"] === "DRAFT") {
        return true;
    }

    return $role === "RETAIL"
        && $pouch["source_branch"] === $branch
        && $pouch["status"] === "DRAFT";
}

function canArchivePouch($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";
    $status = $pouch["status"] ?? "";

    if ($status === "ARCHIVED") {
        return false;
    }

    if ($role === "ADMIN") {
        return true;
    }

    if ($role === "RETAIL") {
        return $pouch["source_branch"] === $branch && $status === "DRAFT";
    }

    if (pouchIsStockTeam()) {
        return in_array($status, ["DRAFT", "SENT_TO_SM", "IN_STORAGE", "COMPLETED", "CANCELLED"], true);
    }

    return false;
}

function canRestorePouch($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    if (($pouch["status"] ?? "") !== "ARCHIVED") {
        return false;
    }

    if (pouchIsStockTeam()) {
        return true;
    }

    if ($role === "RETAIL") {
        return $pouch["source_branch"] === $branch && ($pouch["archived_status"] ?? "") === "DRAFT";
    }

    return false;
}

function canDeletePouch($pouch) {
    global $conn;
    if (bfi_pouch_has_feedback($conn,(int)$pouch["id"])) return false;
    $role = $_SESSION["role"] ?? "";
    $status = $pouch["status"] ?? "";
    $source = $pouch["source_branch"] ?? "";
    $current = $pouch["current_branch"] ?? "";

    // Admin can permanently delete archived records.
    if ($role === "ADMIN" && $status === "ARCHIVED") {
        return true;
    }

    // Only SM/Admin side can permanently delete operational pouch records.
    if (!pouchIsStockTeam()) {
        return false;
    }

    // SM-created pouches can be deleted by SM/Admin even after assignment/branch receive.
    if ($source === "SM" && in_array($status, ["IN_STORAGE", "FOR_RECEIVE", "IN_USE", "COMPLETED"], true)) {
        return true;
    }

    // Branch-created pouches can be deleted ONLY after they are already inside SM storage.
    // This prevents branch users from deleting branch pouches and prevents deleting branch pouches
    // while still pending branch-side flow.
    if ($source !== "SM"
        && $current === "SM"
        && in_array($status, ["IN_STORAGE", "COMPLETED", "CANCELLED", "ARCHIVED"], true)) {
        return true;
    }

    return false;
}

function canReceiveToSm($pouch) {
    $status = strtoupper((string)($pouch["status"] ?? ""));
    $target = strtoupper((string)($pouch["target_branch"] ?? ""));

    return pouchIsStockTeam()
        && (($status === "HANDED_OVER" && $target === "SM") || $status === "SENT_TO_SM");
}

function canAssignToBranch($pouch) {
    $role = $_SESSION["role"] ?? "";

    return (pouchIsStockTeam())
        && $pouch["source_branch"] === "SM"
        && $pouch["current_branch"] === "SM"
        && $pouch["status"] === "IN_STORAGE";
}

function canReceiveToBranch($pouch) {
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    $status = strtoupper((string)($pouch["status"] ?? ""));

    return $role === "RETAIL"
        && strtoupper((string)($pouch["target_branch"] ?? "")) === strtoupper((string)$branch)
        && in_array($status, ["HANDED_OVER", "FOR_RECEIVE"], true);
}

function statusClass($status) {
    if ($status === "DRAFT") return "gray";
    if ($status === "SENT_TO_SM") return "orange";
    if ($status === "FOR_PMMD_PICKUP") return "orange";
    if ($status === "IN_TRANSIT") return "blue";
    if ($status === "HANDED_OVER") return "cyan";
    if ($status === "IN_STORAGE") return "green";
    if ($status === "COMPLETED") return "green";
    if ($status === "FOR_RECEIVE") return "blue";
    if ($status === "IN_USE") return "blue";
    if ($status === "CANCELLED") return "red";
    if ($status === "ARCHIVED") return "gray";
    return "gray";
}

/* PATCH 246: keep internal status codes in the database, but show clean user-facing labels. */
function pouchStatusLabel($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        "DRAFT" => "Draft",
        "FOR_PMMD_PICKUP" => "For PMMD Pickup",
        "IN_TRANSIT" => "In Transit",
        "HANDED_OVER" => "Handed Over",
        "SENT_TO_SM" => "Sent to SM",
        "IN_STORAGE" => "In Storage",
        "FOR_RECEIVE" => "For Receive",
        "COMPLETED" => "Completed",
        "IN_USE" => "In Use",
        "CANCELLED" => "Cancelled",
        "ARCHIVED" => "Archived",
    ];
    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

ensurePouchArchiveColumns($conn);
ensurePouchReceiptVerificationColumns($conn);
ensurePouchItemAttachmentColumns($conn);
ensurePouchPmmdColumns($conn);
ensurePouchCourierColumns($conn);
try {
    stockreq_ensure_schema($conn);
    barcode_ensure_schema($conn);
    pouch_contents_ensure_schema($conn);
    certificate_ensure_schema($conn);
} catch (Throwable $e) { error_log("Stock Request pouch schema: " . $e->getMessage()); }

// PATCH 170: Once a pouch is received by the destination side, mark it COMPLETED.
// This fixes both directions:
// - Legacy branch-created pouch received by SM: SENT_TO_SM -> COMPLETED
// - Legacy SM-created pouch received by Branch: FOR_RECEIVE -> COMPLETED
// - New PMMD flow: HANDED_OVER -> COMPLETED at the destination
// Keep SM-created pouches that are still inside SM as IN_STORAGE so they can still be assigned.
mysqli_query($conn, "
    UPDATE pouches
    SET status = 'COMPLETED'
    WHERE source_branch = 'SM'
      AND status IN ('IN_USE','IN_STORAGE')
      AND current_branch IS NOT NULL
      AND current_branch <> ''
      AND current_branch <> 'SM'
");

mysqli_query($conn, "
    UPDATE pouches
    SET status = 'COMPLETED'
    WHERE source_branch <> 'SM'
      AND status = 'IN_STORAGE'
      AND current_branch = 'SM'
");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if ($isManagerOversight) {
        ordesk_forbidden("Manager Oversight is read-only in Pouch Delivery. Open records and history without changing pouch workflow data.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "pmmd_start_in_transit") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $actualActionAt = pouchNormalizeClientActionAt($_POST["client_action_at"] ?? "");
        $result = pmmdDeliveryStartTransit($conn, $pouch_id, $user_id, $actualActionAt, "WEB");

        if (!empty($result["ok"])) {
            telegramPmmdRefreshPouchMessages($conn, $pouch_id);
            flash("success", (string)$result["message"]);
        } else {
            flash("error", (string)($result["message"] ?? "Unable to start pouch transit."));
        }

        redirectSelf();
    }

    if ($action === "pmmd_hand_over") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $actualActionAt = pouchNormalizeClientActionAt($_POST["client_action_at"] ?? "");
        $result = pmmdDeliveryHandOver($conn, $pouch_id, $user_id, $actualActionAt, "WEB");

        if (!empty($result["ok"])) {
            telegramPmmdRefreshPouchMessages($conn, $pouch_id);
            flash("success", (string)$result["message"]);
        } else {
            flash("error", (string)($result["message"] ?? "Unable to hand over the pouch."));
        }

        redirectSelf();
    }

    if ($action === "create_pouch_with_items") {
        [$validItems, $itemError, $itemsToSave] = normalizeBulkItems("new_item_code", "new_category", "new_quantity", "new_attachment");
        $linkedStockRequestId = intval($_POST["stock_request_id"] ?? 0);
        $linkedStockRequest = null;
        if ($linkedStockRequestId > 0 && pouchIsStockTeam()) {
            try {
                stockreq_ensure_schema($conn);
                $linkedStockRequest = stockreq_get($conn, $linkedStockRequestId);
                if (!$linkedStockRequest
                    || !in_array((string)$linkedStockRequest["request_type"], ["BRANCH_MATERIAL", "BRANCH_SOLUTION"], true)
                    || (string)$linkedStockRequest["status"] !== "READY_FOR_POUCH") {
                    $linkedStockRequest = null;
                    $linkedStockRequestId = 0;
                }
            } catch (Throwable $e) {
                $linkedStockRequest = null;
                $linkedStockRequestId = 0;
            }
        }

        if (!$validItems) {
            flash("error", $itemError);
            redirectSelf();
        }

        /* PATCH 310: A pouch created from a Stock Request must contain the complete locked request.
           This prevents a removed/edited row from deducting inventory that was not actually placed in the pouch. */
        if ($linkedStockRequest) {
            $expectedRows = [];
            foreach (stockreq_items($conn, $linkedStockRequestId) as $expectedItem) {
                $expectedQty = (float)stockreq_branch_release_base_qty($expectedItem);
                if ($expectedQty <= 0) continue;
                $expectedRows[] = [
                    "name" => trim((string)$expectedItem["item_name"]),
                    "qty" => $expectedQty,
                ];
            }
            if (count($itemsToSave) !== count($expectedRows)) {
                flash("error", "Stock Request pouch rows are locked. Keep every requested item in the pouch.");
                redirectSelf();
            }
            foreach ($expectedRows as $idx => $expectedRow) {
                $actualRow = $itemsToSave[$idx] ?? [];
                $actualName = trim((string)($actualRow["item_code"] ?? ""));
                $actualQty = (float)($actualRow["quantity"] ?? 0);
                if (strcasecmp($actualName, $expectedRow["name"]) !== 0 || abs($actualQty - (float)$expectedRow["qty"]) > 0.0001) {
                    flash("error", "Stock Request pouch items cannot be changed. Return to the request and create the pouch again.");
                    redirectSelf();
                }
            }
        }

        if ($role === "RETAIL") {
            if (empty($branch)) {
                flash("error", "Retail user has no branch assigned.");
                redirectSelf();
            }

            $pouch_code = generateCode($conn, $branch);
            $status = "DRAFT";
            $current_branch = $branch;
            $source_branch = $branch;
            $target_branch = "SM";
            $notes = "Retail pouch created with " . count($itemsToSave) . " item(s) by " . $full_name;
        } elseif (pouchIsStockTeam()) {
            $pouch_code = generateCode($conn, "SM");
            $status = $linkedStockRequest ? "DRAFT" : "IN_STORAGE";
            $current_branch = "SM";
            $source_branch = "SM";
            $target_branch = $linkedStockRequest ? strtoupper(trim((string)$linkedStockRequest["branch"])) : null;
            $notes = "SM pouch created with " . count($itemsToSave) . " item(s) by " . $full_name;
            if ($linkedStockRequest) {
                $notes .= " / Request-linked Draft / Stock Request: " . (string)$linkedStockRequest["request_no"] . " / Destination locked: " . $target_branch;
            }
        } else {
            flash("error", "You do not have permission to create pouch records.");
            redirectSelf();
        }

        mysqli_begin_transaction($conn);

        try {
            $sql = "INSERT INTO pouches 
                    (pouch_code, status, current_branch, source_branch, target_branch, request_linked, created_by, updated_by, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($conn, $sql);
            $requestLinkedFlag = $linkedStockRequest ? 1 : 0;
            mysqli_stmt_bind_param(
                $stmt,
                "sssssiiis",
                $pouch_code,
                $status,
                $current_branch,
                $source_branch,
                $target_branch,
                $requestLinkedFlag,
                $user_id,
                $user_id,
                $notes
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to create pouch: " . mysqli_error($conn));
            }

            $pouch_id = mysqli_insert_id($conn);

            $itemSql = "INSERT INTO pouch_items
                        (pouch_id, pouch_code, source_branch, item_code, category, attachment_path, attachment_name, quantity, added_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            foreach ($itemsToSave as $itemRow) {
                [$attachmentPath, $attachmentName] = savePouchItemAttachment($itemRow["attachment_field"], $itemRow["attachment_index"], $pouch_code);

                $itemStmt = mysqli_prepare($conn, $itemSql);
                mysqli_stmt_bind_param(
                    $itemStmt,
                    "issssssdi",
                    $pouch_id,
                    $pouch_code,
                    $source_branch,
                    $itemRow["item_code"],
                    $itemRow["category"],
                    $attachmentPath,
                    $attachmentName,
                    $itemRow["quantity"],
                    $user_id
                );

                if (!mysqli_stmt_execute($itemStmt)) {
                    throw new Exception("Failed to save pouch item: " . mysqli_error($conn));
                }
            }

            if ($linkedStockRequestId > 0) {
                if (!stockreq_link_pouch($conn, $linkedStockRequestId, $pouch_id, $pouch_code)) {
                    throw new Exception("Stock Request changed before it could be linked. Refresh the request and try again.");
                }
            }

            mysqli_commit($conn);

            logActivity($conn, "POUCH_DELIVERY", "CREATE_POUCH", $pouch_code, $notes);
            logActivity($conn, "POUCH_DELIVERY", "BULK_ADD_ITEMS", $pouch_code, "Added " . count($itemsToSave) . " item(s) during pouch creation");
            flash("success", "Pouch created with " . count($itemsToSave) . " item(s): " . $pouch_code);
        } catch (Exception $e) {
            mysqli_rollback($conn);
            flash("error", $e->getMessage());
        }

        redirectSelf();
    }

    if ($action === "create_pouch") {
        flash("error", "Please use Create Pouch modal and add at least one item before saving.");
        redirectSelf();
    }

    if ($action === "create_pouch_OLD_DISABLED") {
        flash("error", "Legacy pouch creation is disabled. Please use the Create Pouch modal with item rows.");
        redirectSelf();
    }

    if ($action === "add_items_bulk") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canViewPouch($pouch)) {
            flash("error", "Pouch not found or access denied.");
            redirectSelf();
        }

        if (!canAddItem($pouch)) {
            flash("error", "You cannot add items to this pouch.");
            redirectSelf();
        }

        [$validItems, $itemError, $itemsToSave] = normalizeBulkItems("item_code", "category", "quantity", "attachment");

        if (!$validItems) {
            flash("error", $itemError);
            redirectSelf();
        }

        mysqli_begin_transaction($conn);

        try {
            $lockStmt = mysqli_prepare($conn, "SELECT status FROM pouches WHERE id=? LIMIT 1 FOR UPDATE");
            if (!$lockStmt) throw new Exception("Unable to lock pouch for item update.");
            mysqli_stmt_bind_param($lockStmt, "i", $pouch_id);
            mysqli_stmt_execute($lockStmt);
            $lockRes = mysqli_stmt_get_result($lockStmt);
            $lockRow = $lockRes ? mysqli_fetch_assoc($lockRes) : null;
            mysqli_stmt_close($lockStmt);
            if (!$lockRow || strtoupper((string)$lockRow["status"]) !== "DRAFT") {
                throw new Exception("This pouch is no longer in Draft. Additional Items were not saved.");
            }

            $saveToken = strtolower(trim((string)($_POST["save_token"] ?? "")));
            if (!pouch_contents_claim_save_batch($conn, $pouch_id, $saveToken, $user_id)) {
                mysqli_rollback($conn);
                flash("success", "Additional Items were already saved. No duplicate items were created.");
                redirectSelf();
            }

            $sql = "INSERT INTO pouch_items
                    (pouch_id, pouch_code, source_branch, item_code, category, attachment_path, attachment_name, quantity, unit_label, is_pasabay, source_type, added_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PCS', 1, 'ADDITIONAL_ITEM', ?)";

            foreach ($itemsToSave as $itemRow) {
                [$attachmentPath, $attachmentName] = savePouchItemAttachment($itemRow["attachment_field"], $itemRow["attachment_index"], $pouch["pouch_code"]);

                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "issssssdi",
                    $pouch_id,
                    $pouch["pouch_code"],
                    $pouch["source_branch"],
                    $itemRow["item_code"],
                    $itemRow["category"],
                    $attachmentPath,
                    $attachmentName,
                    $itemRow["quantity"],
                    $user_id
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed to save pouch item: " . mysqli_error($conn));
                }
            }

            mysqli_commit($conn);
            logActivity($conn, "POUCH_DELIVERY", "BULK_ADD_ITEMS", $pouch["pouch_code"], "Added " . count($itemsToSave) . " item(s)");
            flash("success", count($itemsToSave) . " item(s) added successfully.");
        } catch (Exception $e) {
            mysqli_rollback($conn);
            flash("error", $e->getMessage());
        }

        redirectSelf();
    }

    if ($action === "add_item") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $item_code = trim($_POST["item_code"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $qtyRaw = trim((string)($_POST["quantity"] ?? ""));
        $quantity = ($qtyRaw === "") ? 0 : (is_numeric($qtyRaw) ? (float)$qtyRaw : -1);
        $hasAttachment = isset($_FILES["attachment"]) && trim((string)($_FILES["attachment"]["name"] ?? "")) !== "";

        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canViewPouch($pouch)) {
            flash("error", "Pouch not found or access denied.");
            redirectSelf();
        }

        if (!canAddItem($pouch)) {
            flash("error", "You cannot add items to this pouch.");
            redirectSelf();
        }

        if ($item_code === "" && $category === "" && !$hasAttachment) {
            flash("error", "Please enter an Item, Description, or Attachment before saving.");
            redirectSelf();
        }

        if ($quantity < 0) {
            flash("error", "Quantity cannot be negative.");
            redirectSelf();
        }

        mysqli_begin_transaction($conn);
        try {
            $lockStmt = mysqli_prepare($conn, "SELECT status FROM pouches WHERE id=? LIMIT 1 FOR UPDATE");
            if (!$lockStmt) throw new Exception("Unable to lock pouch for item update.");
            mysqli_stmt_bind_param($lockStmt, "i", $pouch_id);
            mysqli_stmt_execute($lockStmt);
            $lockRes = mysqli_stmt_get_result($lockStmt);
            $lockRow = $lockRes ? mysqli_fetch_assoc($lockRes) : null;
            mysqli_stmt_close($lockStmt);
            if (!$lockRow || strtoupper((string)$lockRow["status"]) !== "DRAFT") {
                throw new Exception("This pouch is no longer in Draft. The item was not saved.");
            }

            [$attachmentPath, $attachmentName] = savePouchItemAttachment("attachment", 0, $pouch["pouch_code"]);
            $sql = "INSERT INTO pouch_items
                    (pouch_id, pouch_code, source_branch, item_code, category, attachment_path, attachment_name, quantity, unit_label, is_pasabay, source_type, added_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PCS', 1, 'ADDITIONAL_ITEM', ?)";

            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) throw new Exception("Unable to prepare pouch item.");
            mysqli_stmt_bind_param(
                $stmt,
                "issssssdi",
                $pouch_id,
                $pouch["pouch_code"],
                $pouch["source_branch"],
                $item_code,
                $category,
                $attachmentPath,
                $attachmentName,
                $quantity,
                $user_id
            );
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) {
                $err = mysqli_stmt_error($stmt);
                mysqli_stmt_close($stmt);
                throw new Exception("Failed to save pouch item" . ($err ? ": " . $err : "."));
            }
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            logActivity($conn, "POUCH_DELIVERY", "ADD_ITEM", $pouch["pouch_code"], "Added Additional Item qty " . $quantity);
            flash("success", "Additional Item saved.");
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flash("error", $e->getMessage());
        }

        redirectSelf();
    }

    if ($action === "send_to_sm") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canSendToSm($pouch)) {
            flash("error", "You cannot send this pouch.");
            redirectSelf();
        }

        $item_count = getItemCount($conn, $pouch_id);
        if ($item_count <= 0) {
            flash("error", "Cannot send empty pouch. Please add item first.");
            redirectSelf();
        }

        $deliveryCourier = pouchNormalizeCourier($_POST["delivery_courier"] ?? "");
        $deliveryCourierName = trim((string)($_POST["delivery_courier_name"] ?? ""));
        if ($deliveryCourier === "") {
            flash("error", "Please select a delivery courier.");
            redirectSelf();
        }
        if ($deliveryCourier === "OFFICE_STAFF" && $deliveryCourierName === "") {
            flash("error", "Please enter the name of the office staff carrying the pouch.");
            redirectSelf();
        }
        if ($deliveryCourier === "OTHER" && $deliveryCourierName === "") {
            flash("error", "Please enter the courier or person name for Other.");
            redirectSelf();
        }
        if (strlen($deliveryCourierName) > 150) {
            flash("error", "Courier or staff name is too long.");
            redirectSelf();
        }
        if (!in_array($deliveryCourier, ["OFFICE_STAFF", "OTHER"], true)) {
            $deliveryCourierName = "";
        }

        $isPmmdCourier = $deliveryCourier === "PMMD";
        $nextStatus = $isPmmdCourier ? "FOR_PMMD_PICKUP" : "SENT_TO_SM";
        $sql = "UPDATE pouches
                SET status = ?,
                    current_branch = source_branch,
                    target_branch = 'SM',
                    delivery_courier = ?,
                    delivery_courier_name = NULLIF(?, ''),
                    delivery_selected_by = ?,
                    delivery_selected_at = NOW(),
                    sent_at = NOW(),
                    sent_by = ?,
                    pmmd_pickup_user_id = NULL,
                    pmmd_pickup_email = NULL,
                    in_transit_at = NULL,
                    in_transit_synced_at = NULL,
                    pmmd_handover_user_id = NULL,
                    pmmd_handover_email = NULL,
                    handed_over_at = NULL,
                    handed_over_synced_at = NULL,
                    updated_by = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssiiii", $nextStatus, $deliveryCourier, $deliveryCourierName, $user_id, $user_id, $user_id, $pouch_id);

        if (mysqli_stmt_execute($stmt)) {
            if (function_exists("stockreq_sync_pouch_status")) {
                try { stockreq_sync_pouch_status($conn, $pouch_id, "IN_TRANSIT", "Pouch dispatched / assigned for delivery."); } catch (Throwable $e) { error_log("Stock Request pouch dispatch sync: " . $e->getMessage()); }
            }
            $courierLabel = pouchCourierLabel($deliveryCourier);
            $courierDetail = $courierLabel . ($deliveryCourierName !== "" ? " — " . $deliveryCourierName : "");
            if ($isPmmdCourier) {
                logActivity($conn, "POUCH_DELIVERY", "SEND_TO_SM", $pouch["pouch_code"], "Retail pouch queued for PMMD pickup to SM / Courier: " . $courierDetail);
                telegramPmmdNotifyPickupAvailable($conn, $pouch_id);
                flash("success", "Pouch submitted for PMMD pickup to SM. PMMD has been notified.");
            } else {
                logActivity($conn, "POUCH_DELIVERY", "SEND_TO_SM", $pouch["pouch_code"], "Retail pouch sent directly to SM For Receive / Courier: " . $courierDetail);
                flash("success", "Pouch sent to SM for receiving via " . $courierDetail . ".");
            }
        } else {
            flash("error", "Failed to send pouch.");
        }

        redirectSelf();
    }

    if ($action === "cancel_pouch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canCancelPouch($pouch)) {
            flash("error", "Only DRAFT pouches can be cancelled.");
            redirectSelf();
        }

        $sql = "UPDATE pouches
                SET status = 'CANCELLED',
                    cancelled_at = NOW(),
                    cancelled_by = ?,
                    updated_by = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "iii", $user_id, $user_id, $pouch_id);

        if (mysqli_stmt_execute($stmt)) {
            logActivity($conn, "POUCH_DELIVERY", "CANCEL_POUCH", $pouch["pouch_code"], "Pouch cancelled while DRAFT");
            flash("success", "Pouch cancelled successfully.");
        } else {
            flash("error", "Failed to cancel pouch.");
        }

        redirectSelf();
    }

    if ($action === "archive_pouch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canViewPouch($pouch) || !canArchivePouch($pouch)) {
            flash("error", "You cannot archive this pouch.");
            redirectSelf();
        }

        $previous_status = $pouch["status"];

        $sql = "UPDATE pouches
                SET archived_status = ?,
                    status = 'ARCHIVED',
                    archived_at = NOW(),
                    archived_by = ?,
                    updated_by = ?
                WHERE id = ? AND status = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "siiis", $previous_status, $user_id, $user_id, $pouch_id, $previous_status);

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
            logActivity($conn, "POUCH_DELIVERY", "ARCHIVE_POUCH", $pouch["pouch_code"], "Archived pouch from status " . $previous_status);
            flash("success", "Pouch archived successfully.");
        } else {
            flash("error", "Pouch changed or could not be archived. Refresh and try again.");
        }

        redirectSelf();
    }

    if ($action === "restore_pouch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canViewPouch($pouch) || !canRestorePouch($pouch)) {
            flash("error", "You cannot restore this pouch.");
            redirectSelf();
        }

        $restore_status = !empty($pouch["archived_status"]) ? $pouch["archived_status"] : "DRAFT";

        $sql = "UPDATE pouches
                SET status = ?,
                    archived_status = NULL,
                    archived_at = NULL,
                    archived_by = NULL,
                    updated_by = ?
                WHERE id = ? AND status = 'ARCHIVED' AND COALESCE(NULLIF(archived_status,''),'DRAFT') = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "siis", $restore_status, $user_id, $pouch_id, $restore_status);

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
            logActivity($conn, "POUCH_DELIVERY", "RESTORE_POUCH", $pouch["pouch_code"], "Restored pouch to status " . $restore_status);
            flash("success", "Pouch restored successfully.");
        } else {
            flash("error", "Pouch changed or could not be restored. Refresh and try again.");
        }

        redirectSelf();
    }

    if ($action === "delete_pouch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canDeletePouch($pouch)) {
            flash("error", $pouch && bfi_pouch_has_feedback($conn,$pouch_id) ? "Feedback retention could not be cleared for deletion. Keep this pouch or archive it to preserve its receipt and evidence." : "Only SM/Admin can delete eligible pouches. Branch-created pouches can be deleted only after they are stored in SM.");
            redirectSelf();
        }

        mysqli_begin_transaction($conn);

        try {
            // Serialize deletion with destination Receive; retain feedback and its receipt forever.
            $locked=bfi_rows($conn,'SELECT * FROM pouches WHERE id=? FOR UPDATE','i',$pouch_id)[0]??null;
            if (!$locked || !canDeletePouch($locked) || bfi_pouch_has_feedback($conn,$pouch_id,true)) throw new RuntimeException('Feedback retention could not be cleared for deletion. Keep this pouch or archive it instead.');

            logActivity($conn, "POUCH_DELIVERY", "DELETE_POUCH", $pouch["pouch_code"], "Deleted pouch by SM/Admin. Source: " . ($pouch["source_branch"] ?? "-") . " / Current: " . ($pouch["current_branch"] ?? "-"));

            $attachmentRows = [];
            $attachmentCheck = mysqli_query($conn, "SHOW COLUMNS FROM pouch_items LIKE 'attachment_path'");
            if ($attachmentCheck && mysqli_num_rows($attachmentCheck) > 0) {
                $stmtAttachment = mysqli_prepare($conn, "SELECT attachment_path FROM pouch_items WHERE pouch_id = ? AND attachment_path IS NOT NULL AND attachment_path <> ''");
                mysqli_stmt_bind_param($stmtAttachment, "i", $pouch_id);
                mysqli_stmt_execute($stmtAttachment);
                $attachmentResult = mysqli_stmt_get_result($stmtAttachment);

                if ($attachmentResult) {
                    while ($attachmentRow = mysqli_fetch_assoc($attachmentResult)) {
                        $attachmentRows[] = $attachmentRow["attachment_path"];
                    }
                }
            }

            if (function_exists('certificate_revert_draft_pouch')) certificate_revert_draft_pouch($conn, $pouch_id);
            $stmtItems = mysqli_prepare($conn, "DELETE FROM pouch_items WHERE pouch_id = ?");
            mysqli_stmt_bind_param($stmtItems, "i", $pouch_id);
            mysqli_stmt_execute($stmtItems);

            foreach ($attachmentRows as $relativePath) {
                $safeRelativePath = str_replace(["..", "\\"], ["", "/"], $relativePath);
                $fullPath = __DIR__ . "/" . ltrim($safeRelativePath, "/");

                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }

            $stmtReceipts = mysqli_prepare($conn, "DELETE FROM pouch_receipts WHERE pouch_id = ?");
            mysqli_stmt_bind_param($stmtReceipts, "i", $pouch_id);
            mysqli_stmt_execute($stmtReceipts);

            $stmtPouch = mysqli_prepare($conn, "DELETE FROM pouches WHERE id = ?");
            mysqli_stmt_bind_param($stmtPouch, "i", $pouch_id);
            mysqli_stmt_execute($stmtPouch);

            mysqli_commit($conn);
            flash("success", "Pouch deleted successfully.");
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flash("error", "Failed to delete pouch permanently.");
        }

        redirectSelf();
    }

    if ($action === "receive_to_sm") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $receiver_name = trim($_POST["receiver_name"] ?? "");
        $receiver_id_number = trim($_POST["receiver_id_number"] ?? "");
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canReceiveToSm($pouch)) {
            flash("error", "You cannot receive this pouch.");
            redirectSelf();
        }

        if ($receiver_name === "") {
            flash("error", "Receiver name is required.");
            redirectSelf();
        }

        if ($receiver_id_number === "") {
            flash("error", "Receiver ID Number is required.");
            redirectSelf();
        }

        if (strlen($receiver_id_number) > 150) {
            flash("error", "Receiver ID Number is too long.");
            redirectSelf();
        }

        $receipt_no = generateReceiptNo($conn);
        $receive_mode = "SM";
        $received_date = date("F d, Y");
        $received_time = date("h:i A");
        $received_at = date("Y-m-d H:i:s");
        $receiver_role = $_SESSION["role"] ?? "";
        $receiver_branch = "SM";

        mysqli_begin_transaction($conn);

        try {
            $receiptSql = "INSERT INTO pouch_receipts
                    (receipt_no, receive_mode, pouch_id, pouch_code, receiver_name, received_date, received_time, received_at, receiver_user, receiver_role, receiver_branch, signature_data_url, verification_method, verification_code, verification_note)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', 'ID NUMBER', ?, 'Receiver ID number captured at pouch receiving.')";

            $receiptStmt = mysqli_prepare($conn, $receiptSql);
            mysqli_stmt_bind_param(
                $receiptStmt,
                "ssisssssisss",
                $receipt_no,
                $receive_mode,
                $pouch_id,
                $pouch["pouch_code"],
                $receiver_name,
                $received_date,
                $received_time,
                $received_at,
                $user_id,
                $receiver_role,
                $receiver_branch,
                $receiver_id_number
            );

            if (!mysqli_stmt_execute($receiptStmt)) {
                throw new Exception("Failed to save SM receiving proof: " . mysqli_error($conn));
            }

            $sql = "UPDATE pouches
                    SET status = 'COMPLETED',
                        current_branch = 'SM',
                        target_branch = 'SM',
                        updated_by = ?
                    WHERE id = ?";

            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "ii", $user_id, $pouch_id);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to receive pouch.");
            }

            mysqli_commit($conn);
            logActivity($conn, "POUCH_DELIVERY", "RECEIVE_TO_SM", $pouch["pouch_code"], "SM received and completed pouch from " . $pouch["source_branch"] . " / Received by " . $receiver_name . " / ID Number: " . $receiver_id_number . " / Receipt: " . $receipt_no);
            telegramPmmdRefreshPouchMessages($conn, $pouch_id);
            flash("success", "Pouch received by SM and marked as completed. Receipt saved: " . $receipt_no);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            flash("error", $e->getMessage());
        }

        redirectSelf();
    }

    if ($action === "dispatch_request_pouch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $pouch = getPouchById($conn, $pouch_id);
        if (!$pouch || !canDispatchRequestLinkedPouch($pouch)) {
            flash("error", "This request-linked Draft Pouch is not ready for dispatch.");
            redirectSelf();
        }
        $target_branch = strtoupper(trim((string)($pouch["target_branch"] ?? "")));
        if (!in_array($target_branch, $branches, true)) {
            flash("error", "The originating Branch destination is invalid.");
            redirectSelf();
        }
        if (getItemCount($conn, $pouch_id) <= 0) {
            flash("error", "Cannot dispatch an empty pouch.");
            redirectSelf();
        }
        $deliveryCourier = pouchNormalizeCourier($_POST["delivery_courier"] ?? "");
        $deliveryCourierName = trim((string)($_POST["delivery_courier_name"] ?? ""));
        if ($deliveryCourier === "") { flash("error", "Please select a delivery courier."); redirectSelf(); }
        if (in_array($deliveryCourier,["OFFICE_STAFF","OTHER"],true) && $deliveryCourierName === "") { flash("error", "Please enter the courier / office staff name."); redirectSelf(); }
        if (strlen($deliveryCourierName) > 150) { flash("error", "Courier or staff name is too long."); redirectSelf(); }
        if (!in_array($deliveryCourier,["OFFICE_STAFF","OTHER"],true)) $deliveryCourierName = "";
        $isPmmdCourier = $deliveryCourier === "PMMD";
        $nextStatus = $isPmmdCourier ? "FOR_PMMD_PICKUP" : "FOR_RECEIVE";
        mysqli_begin_transaction($conn);
        try {
            /* Lock the pouch/linked requests first. Inventory and snapshot stay in this same transaction. */
            $dispatchLinked=stockreq_inventory_dispatch_pouch($conn,$pouch_id,(string)$pouch["pouch_code"]);
            /* Preserve the exact complete pouch contents before the dispatch status changes. */
            capturePouchContentsForDispatch($conn,$pouch_id);
            $stmt=mysqli_prepare($conn,"UPDATE pouches SET status=?,current_branch='SM',delivery_courier=?,delivery_courier_name=NULLIF(?,''),delivery_selected_by=?,delivery_selected_at=NOW(),sent_at=NOW(),sent_by=?,updated_by=? WHERE id=? AND status='DRAFT' AND request_linked=1");
            if(!$stmt)throw new Exception('Unable to prepare request pouch dispatch.');
            mysqli_stmt_bind_param($stmt,'sssiiii',$nextStatus,$deliveryCourier,$deliveryCourierName,$user_id,$user_id,$user_id,$pouch_id);
            if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Pouch status changed before dispatch. Refresh and try again.');
            mysqli_stmt_close($stmt);
            stockreq_sync_pouch_status($conn,$pouch_id,"IN_TRANSIT","Request-linked pouch dispatched to ".$target_branch.". Inventory deducted only for linked Stock Request items.");
            if(function_exists('barcode_sync_pouch_status')) barcode_sync_pouch_status($conn,$pouch_id,"IN_TRANSIT","Barcode Request dispatched to ".$target_branch." through Pouch Delivery. No inventory deduction.");
            if(function_exists('certificate_sync_pouch_status')) certificate_sync_pouch_status($conn,$pouch_id,"IN_TRANSIT","Certificate Request dispatched to ".$target_branch." through Pouch Delivery. No inventory deduction.");
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);flash("error",$e->getMessage());redirectSelf();
        }
        $courierLabel=pouchCourierLabel($deliveryCourier);$courierDetail=$courierLabel.($deliveryCourierName!==''?' — '.$deliveryCourierName:'');
        logActivity($conn,"POUCH_DELIVERY","DISPATCH_REQUEST_POUCH",$pouch["pouch_code"],"Request-linked Draft dispatched to ".$target_branch." / Courier: ".$courierDetail);
        $stockDispatchCount=(int)($dispatchLinked['stock_requests']??$dispatchLinked['requests']??0);
        $dispatchNote=$stockDispatchCount>0 ? ' Stock inventory was deducted only for linked Stock Request release quantities.' : ' No stock inventory deduction was needed.';
        if($isPmmdCourier){telegramPmmdNotifyPickupAvailable($conn,$pouch_id);flash("success","Pouch dispatched for PMMD pickup to ".$target_branch.".".$dispatchNote);}
        else flash("success","Pouch dispatched to ".$target_branch." for receiving via ".$courierDetail.".".$dispatchNote);
        redirectSelf();
    }

    if ($action === "assign_to_branch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $target_branch = strtoupper(trim((string)($_POST["target_branch"] ?? "")));
        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || !canAssignToBranch($pouch)) {
            flash("error", "You cannot assign this pouch.");
            redirectSelf();
        }

        $allowed_branches = ["OFAR", "OGAL", "OMEG", "ORMI", "OMOA", "OBIC"];
        if (!in_array($target_branch, $allowed_branches, true)) {
            flash("error", "Please select a valid branch.");
            redirectSelf();
        }

        $item_count = getItemCount($conn, $pouch_id);
        if ($item_count <= 0) {
            flash("error", "Cannot assign an empty pouch. Please add items first.");
            redirectSelf();
        }

        if (function_exists("stockreq_table_exists") && stockreq_table_exists($conn, "stock_requests")) {
            $expectedBranch = "";
            $guardStmt = mysqli_prepare($conn, "SELECT branch FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') LIMIT 1");
            if ($guardStmt) {
                mysqli_stmt_bind_param($guardStmt, "i", $pouch_id);
                mysqli_stmt_execute($guardStmt);
                $guardResult = mysqli_stmt_get_result($guardStmt);
                $guardRow = $guardResult ? mysqli_fetch_assoc($guardResult) : null;
                $expectedBranch = strtoupper(trim((string)($guardRow["branch"] ?? "")));
                mysqli_stmt_close($guardStmt);
            }
            if ($expectedBranch !== "" && $target_branch !== $expectedBranch) {
                flash("error", "This pouch is linked to a Stock Request for " . $expectedBranch . ". Assign it to the same Branch.");
                redirectSelf();
            }
        }

        $deliveryCourier = pouchNormalizeCourier($_POST["delivery_courier"] ?? "");
        $deliveryCourierName = trim((string)($_POST["delivery_courier_name"] ?? ""));
        if ($deliveryCourier === "") {
            flash("error", "Please select a delivery courier.");
            redirectSelf();
        }
        if ($deliveryCourier === "OFFICE_STAFF" && $deliveryCourierName === "") {
            flash("error", "Please enter the name of the office staff carrying the pouch.");
            redirectSelf();
        }
        if ($deliveryCourier === "OTHER" && $deliveryCourierName === "") {
            flash("error", "Please enter the courier or person name for Other.");
            redirectSelf();
        }
        if (strlen($deliveryCourierName) > 150) {
            flash("error", "Courier or staff name is too long.");
            redirectSelf();
        }
        if (!in_array($deliveryCourier, ["OFFICE_STAFF", "OTHER"], true)) {
            $deliveryCourierName = "";
        }

        $isPmmdCourier = $deliveryCourier === "PMMD";
        $nextStatus = $isPmmdCourier ? "FOR_PMMD_PICKUP" : "FOR_RECEIVE";
        $sql = "UPDATE pouches
                SET status = ?,
                    current_branch = 'SM',
                    target_branch = ?,
                    delivery_courier = ?,
                    delivery_courier_name = NULLIF(?, ''),
                    delivery_selected_by = ?,
                    delivery_selected_at = NOW(),
                    sent_at = NOW(),
                    sent_by = ?,
                    pmmd_pickup_user_id = NULL,
                    pmmd_pickup_email = NULL,
                    in_transit_at = NULL,
                    in_transit_synced_at = NULL,
                    pmmd_handover_user_id = NULL,
                    pmmd_handover_email = NULL,
                    handed_over_at = NULL,
                    handed_over_synced_at = NULL,
                    updated_by = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssssiiii", $nextStatus, $target_branch, $deliveryCourier, $deliveryCourierName, $user_id, $user_id, $user_id, $pouch_id);

        if (mysqli_stmt_execute($stmt)) {
            if (function_exists("stockreq_sync_pouch_status")) {
                try { stockreq_sync_pouch_status($conn, $pouch_id, "IN_TRANSIT", "Pouch dispatched / assigned for delivery."); } catch (Throwable $e) { error_log("Stock Request pouch dispatch sync: " . $e->getMessage()); }
            }
            $courierLabel = pouchCourierLabel($deliveryCourier);
            $courierDetail = $courierLabel . ($deliveryCourierName !== "" ? " — " . $deliveryCourierName : "");
            if ($isPmmdCourier) {
                logActivity($conn, "POUCH_DELIVERY", "ASSIGN_TO_BRANCH", $pouch["pouch_code"], "Queued for PMMD pickup from SM to " . $target_branch . " / Courier: " . $courierDetail);
                telegramPmmdNotifyPickupAvailable($conn, $pouch_id);
                flash("success", "Pouch assigned to " . $target_branch . " for PMMD pickup. PMMD has been notified.");
            } else {
                logActivity($conn, "POUCH_DELIVERY", "ASSIGN_TO_BRANCH", $pouch["pouch_code"], "Sent directly to " . $target_branch . " For Receive / Courier: " . $courierDetail);
                flash("success", "Pouch sent directly to " . $target_branch . " for receiving via " . $courierDetail . ".");
            }
        } else {
            flash("error", "Failed to assign pouch.");
        }

        redirectSelf();
    }

    if ($action === "receive_to_branch") {
        $pouch_id = intval($_POST["pouch_id"] ?? 0);
        $receiver_name = trim($_POST["receiver_name"] ?? "");
        $receiver_id_number = trim($_POST["receiver_id_number"] ?? "");

        $pouch = getPouchById($conn, $pouch_id);

        if (!$pouch || (!canReceiveToBranch($pouch) && !($pouch["status"]==="COMPLETED" && stockreq_is_branch() && strtoupper(trim((string)$pouch["target_branch"]))===ordesk_current_branch()))) {
            flash("error", "You cannot receive this pouch.");
            redirectSelf();
        }

        if ($receiver_name === "") {
            flash("error", "Receiver name is required.");
            redirectSelf();
        }

        if ($receiver_id_number === "") {
            flash("error", "Receiver ID Number is required.");
            redirectSelf();
        }

        if (strlen($receiver_id_number) > 150) {
            flash("error", "Receiver ID Number is too long.");
            redirectSelf();
        }

        try {
            $receipt_no=bfi_receive_branch($conn,$pouch_id,$receiver_name,$receiver_id_number);
        } catch (Throwable $e) {
            error_log('Branch pouch receipt failed: '.$e->getMessage());
            flash('error', $e instanceof mysqli_sql_exception ? 'Unable to save receipt. Please try again or contact your administrator.' : $e->getMessage());
            redirectSelf();
        }
        // V2.698: independently recover feedback after verified delivery has committed.
        // Failure is visible/retryable in Barcode Requests; the durable receipt marker remains.
        $feedbackNotice = '';
        try {
            if (bfi_rows($conn,"SELECT id FROM barcode_requests WHERE pouch_id=? AND status='RECEIVED' LIMIT 1",'i',$pouch_id)) bfi_recover_pouch($conn,$pouch_id);
        } catch(Throwable $e) {
            error_log('Barcode feedback recovery pending for receipt '.$receipt_no.': '.$e->getMessage());
            // V2.708: the receipt is saved; say which Barcode Requests wait for Stock Control and why.
            try { $waiting = array_column(bfi_rows($conn,"SELECT request_no FROM barcode_requests WHERE pouch_id=? AND status='RECEIVED' ORDER BY id",'i',$pouch_id), 'request_no'); } catch(Throwable $ignored) { $waiting = []; }
            $feedbackNotice = '. Installation feedback for '.($waiting ? implode(', ', $waiting) : 'the Barcode Requests in this pouch').' is waiting for Stock Control receipt review ('.($e instanceof mysqli_sql_exception ? 'feedback could not be saved' : rtrim($e->getMessage(), '.')).'). No action is needed from the branch now; Stock Control will open it from Barcode Requests.';
        }
        // External courier refresh is outside the committed receipt transaction.
        try { telegramPmmdRefreshPouchMessages($conn,$pouch_id); } catch(Throwable $e) { error_log('Pouch receipt Telegram refresh failed: '.$e->getMessage()); }
        flash('success','Pouch received by branch and marked as completed. Receipt saved: '.$receipt_no.$feedbackNotice);

        redirectSelf();
    }
}

$success = getFlash("success");
$error = getFlash("error");

$pouches = [];
$sql = "SELECT p.*,
        (SELECT COUNT(*) FROM pouch_items pi WHERE pi.pouch_id = p.id) AS item_count
        FROM pouches p
        ORDER BY p.updated_at DESC";

$result = mysqli_query($conn, $sql);

while ($row = mysqli_fetch_assoc($result)) {
    if (canViewPouch($row)) {
        $pouches[] = $row;
    }
}

$officeStaffSuggestions = pouchActiveOfficeStaffNames($conn);

$statusOptions = ["DRAFT", "FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER", "SENT_TO_SM", "IN_STORAGE", "FOR_RECEIVE", "COMPLETED", "IN_USE", "CANCELLED", "ARCHIVED"];
$pouchSearch = trim($_GET["pouch_search"] ?? "");
$statusFilter = trim($_GET["status_filter"] ?? "");
$branchFilter = trim($_GET["branch_filter"] ?? "");
$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

$hasAdvancedFilters = (
    (!$stockReferenceSearch && $pouchSearch !== "") ||
    $statusFilter !== "" ||
    $branchFilter !== "" ||
    $dateFrom !== "" ||
    $dateTo !== ""
);

function pouchMatchesFilters($p, $pouchSearch, $statusFilter, $branchFilter, $dateFrom, $dateTo) {
    $matchesSearch = true;
    $matchesStatus = true;
    $matchesBranch = true;
    $matchesDateFrom = true;
    $matchesDateTo = true;

    if ($pouchSearch !== "") {
        $haystack = strtoupper(
            ($p["pouch_code"] ?? "") . " " .
            ($p["status"] ?? "") . " " .
            ($p["archived_status"] ?? "") . " " .
            ($p["source_branch"] ?? "") . " " .
            ($p["current_branch"] ?? "") . " " .
            ($p["target_branch"] ?? "") . " " .
            pouchCourierLabel($p["delivery_courier"] ?? "") . " " .
            ($p["delivery_courier_name"] ?? "")
        );
        $matchesSearch = strpos($haystack, strtoupper($pouchSearch)) !== false;
    }

    if ($statusFilter !== "") {
        $matchesStatus = ($p["status"] ?? "") === $statusFilter;
    }

    if ($branchFilter !== "") {
        $matchesBranch = (
            ($p["source_branch"] ?? "") === $branchFilter ||
            ($p["current_branch"] ?? "") === $branchFilter ||
            ($p["target_branch"] ?? "") === $branchFilter
        );
    }

    $dateBasis = substr(($p["updated_at"] ?? $p["created_at"] ?? ""), 0, 10);

    if ($dateFrom !== "" && $dateBasis !== "") {
        $matchesDateFrom = $dateBasis >= $dateFrom;
    }

    if ($dateTo !== "" && $dateBasis !== "") {
        $matchesDateTo = $dateBasis <= $dateTo;
    }

    return $matchesSearch && $matchesStatus && $matchesBranch && $matchesDateFrom && $matchesDateTo;
}

$activePouches = [];
$archivedPouchesAll = [];

foreach ($pouches as $p) {
    if (($p["status"] ?? "") === "ARCHIVED") {
        $archivedPouchesAll[] = $p;
    } else {
        $activePouches[] = $p;
    }
}

$filteredPouches = [];
$filteredArchivedPouches = [];
$listSearch = $stockReferenceSearch ? "" : $pouchSearch;

foreach ($activePouches as $p) {
    if (pouchMatchesFilters($p, $listSearch, $statusFilter, $branchFilter, $dateFrom, $dateTo)) {
        $filteredPouches[] = $p;
    }
}

foreach ($archivedPouchesAll as $p) {
    if (pouchMatchesFilters($p, $listSearch, $statusFilter, $branchFilter, $dateFrom, $dateTo)) {
        $filteredArchivedPouches[] = $p;
    }
}

$pouchSearchIndex = [];
$pouchSearchReady = true;
if ($stockReferenceSearch) {
    $searchPouches = array_merge($filteredPouches, $filteredArchivedPouches);
    try {
        $referenceMap = pouch_contents_search_references($conn, $searchPouches);
        foreach ($searchPouches as $p) {
            $pouchSearchIndex[(int)$p['id']] = [
                'status' => (string)$p['status'],
                'metadata' => implode(' ', [
                    $p['pouch_code'] ?? '', $p['status'] ?? '', $p['archived_status'] ?? '',
                    $p['source_branch'] ?? '', $p['current_branch'] ?? '', $p['target_branch'] ?? '',
                    pouchCourierLabel($p['delivery_courier'] ?? ''), $p['delivery_courier_name'] ?? ''
                ]),
                'references' => $referenceMap[(int)$p['id']] ?? []
            ];
        }
    } catch (Throwable $e) {
        $pouchSearchReady = false;
        error_log('ORDESK pouch reference search: ' . $e->getMessage());
    }
}

$statusBreakdown = [];
foreach ($statusOptions as $statusOption) {
    $statusBreakdown[$statusOption] = 0;
}

foreach ($pouches as $p) {
    $statusKey = $p["status"] ?? "";
    if (isset($statusBreakdown[$statusKey])) {
        $statusBreakdown[$statusKey]++;
    }
}

$filteredStatusBreakdown = [];
foreach ($statusOptions as $statusOption) {
    $filteredStatusBreakdown[$statusOption] = 0;
}

foreach (array_merge($filteredPouches, $filteredArchivedPouches) as $p) {
    $statusKey = $p["status"] ?? "";
    if (isset($filteredStatusBreakdown[$statusKey])) {
        $filteredStatusBreakdown[$statusKey]++;
    }
}

$incomingToSmAll = [];
$storedInSmAll = [];
$requestDraftsAll = [];
$forBranchReceiveAll = [];

foreach ($activePouches as $p) {
    if (in_array($p["status"], ["SENT_TO_SM", "HANDED_OVER"], true)
        && ($p["target_branch"] ?? "") === "SM"
        && ($p["source_branch"] ?? "") !== "SM") {
        $incomingToSmAll[] = $p;
    }

    if ($p["current_branch"] === "SM" && (in_array($p["status"], ["IN_STORAGE", "COMPLETED"], true) || ($p["status"] === "DRAFT" && intval($p["request_linked"] ?? 0) === 1))) {
        $storedInSmAll[] = $p;
    }
    if ($p["source_branch"] === "SM" && $p["current_branch"] === "SM" && $p["status"] === "DRAFT" && intval($p["request_linked"] ?? 0) === 1) {
        $requestDraftsAll[] = $p;
    }

    if ($role === "RETAIL"
        && $p["target_branch"] === $branch
        && in_array($p["status"], ["FOR_RECEIVE", "HANDED_OVER"], true)
        && ($p["source_branch"] ?? "") === "SM") {
        $forBranchReceiveAll[] = $p;
    }
}

$needActionCount = 0;
$needActionLabel = "No pending pouch actions";
$needActionSub = "All visible pouch records are already updated.";
$needActionTab = "all";

if ($role === "RETAIL") {
    $needActionCount = count($forBranchReceiveAll);
    $needActionLabel = $needActionCount . " pouch" . ($needActionCount === 1 ? "" : "es") . " waiting for branch receive";
    $needActionSub = "Open the For Branch Receive tab, enter receiver name and ID number, then receive the pouch.";
    $needActionTab = "branch";
} elseif (pouchIsStockTeam()) {
    $incomingCount = count($incomingToSmAll);
    $draftDispatchCount = count($requestDraftsAll);
    $needActionCount = $incomingCount + $draftDispatchCount;
    $needActionLabel = $needActionCount . " pouch action" . ($needActionCount === 1 ? "" : "s") . " waiting for Stock Control";
    $needActionSub = $draftDispatchCount > 0
        ? $draftDispatchCount . " request-linked Draft" . ($draftDispatchCount === 1 ? "" : "s") . " ready for additional items / dispatch" . ($incomingCount > 0 ? " · " . $incomingCount . " incoming to receive" : "")
        : "Open the Incoming to SM tab and receive the pouch to mark it completed.";
    $needActionTab = $draftDispatchCount > 0 ? "primary" : "incoming";
}

$incomingToSm = [];
$storedInSm = [];
$forBranchReceive = [];

foreach ($filteredPouches as $p) {
    if (in_array($p["status"], ["SENT_TO_SM", "HANDED_OVER"], true)
        && ($p["target_branch"] ?? "") === "SM"
        && ($p["source_branch"] ?? "") !== "SM") {
        $incomingToSm[] = $p;
    }

    if ($p["current_branch"] === "SM" && (in_array($p["status"], ["IN_STORAGE", "COMPLETED"], true) || ($p["status"] === "DRAFT" && intval($p["request_linked"] ?? 0) === 1))) {
        $storedInSm[] = $p;
    }

    if ($role === "RETAIL"
        && $p["target_branch"] === $branch
        && in_array($p["status"], ["FOR_RECEIVE", "HANDED_OVER"], true)
        && ($p["source_branch"] ?? "") === "SM") {
        $forBranchReceive[] = $p;
    }
}

$pmmdForPickup = [];
$pmmdInTransit = [];
$pmmdHandedOver = [];
$pmmdCompleted = [];

if ($isPmmd) {
    foreach ($filteredPouches as $p) {
        $pmmdStatus = strtoupper((string)($p["status"] ?? ""));
        if ($pmmdStatus === "FOR_PMMD_PICKUP") $pmmdForPickup[] = $p;
        elseif ($pmmdStatus === "IN_TRANSIT") $pmmdInTransit[] = $p;
        elseif ($pmmdStatus === "HANDED_OVER") $pmmdHandedOver[] = $p;
        elseif ($pmmdStatus === "COMPLETED") {
            $pmmdReceipt = getLatestReceipt($conn, intval($p["id"]));
            $p["_received_at"] = $pmmdReceipt["received_at"] ?? "";
            $pmmdCompleted[] = $p;
        }
    }
}

$branchCodes = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];

$branchPouchRecords = [];
$smPouchRecords = [];
$primaryPouches = [];
$secondaryPouches = [];

$branchLabel = $branch ?: "Branch";
$primaryTabLabel = $branchLabel . " Pouch";
$secondaryTabLabel = "SM Pouch to " . $branchLabel;
$primaryHint = "Pouches created by " . $branchLabel . " and sent to SM. Branch users can cancel DRAFT only.";
$secondaryHint = "Pouches created by SM and assigned/received by " . $branchLabel . ".";

foreach ($filteredPouches as $p) {
    if (($p["source_branch"] ?? "") === "SM") {
        $smPouchRecords[] = $p;
    } else {
        $branchPouchRecords[] = $p;
    }
}

if ($role === "RETAIL") {
    foreach ($filteredPouches as $p) {
        if (($p["source_branch"] ?? "") === $branch) {
            $primaryPouches[] = $p;
        }

        if (($p["source_branch"] ?? "") === "SM"
            && (($p["current_branch"] ?? "") === $branch || ($p["target_branch"] ?? "") === $branch)) {
            $secondaryPouches[] = $p;
        }
    }
} else {
    $primaryTabLabel = "SM Pouch / SM Storage";
    $secondaryTabLabel = "Branch Overview";
    $primaryHint = "Shows pouches currently at Stock Control, including request-linked Drafts ready for additional items / dispatch, stored pouches, and completed Branch-to-SM records.";
    $secondaryHint = "Pouches grouped by branch involvement. This includes branch-created pouches and SM-created pouches assigned/received by each branch.";

    // SM Pouch must represent CURRENT SM STORAGE, not all SM-created pouches.
    // This fixes two issues:
    // 1. Branch-created pouch received by SM should appear in SM Pouch / SM Storage.
    // 2. SM-created pouch assigned/received by a branch should disappear from SM Pouch and stay under that branch.
    $primaryPouches = $storedInSm;

    // Branch Overview must include BOTH:
    // 1. Branch-created pouches going to SM.
    // 2. SM-created pouches assigned/received by a branch.
    // This fixes the issue where OMEG/other branches can see the pouch in their account,
    // but SM Branch Overview shows it only under OFAR or not under the correct branch.
    $secondaryPouches = [];

    foreach ($filteredPouches as $p) {
        $sourceBranch = strtoupper(trim((string)($p["source_branch"] ?? "")));
        $currentBranch = strtoupper(trim((string)($p["current_branch"] ?? "")));
        $targetBranch = strtoupper(trim((string)($p["target_branch"] ?? "")));
        $overviewBranch = "";

        if ($sourceBranch !== "SM") {
            $overviewBranch = $sourceBranch;
        } else {
            if (in_array($targetBranch, $branchCodes, true)) {
                $overviewBranch = $targetBranch;
            } elseif (in_array($currentBranch, $branchCodes, true)) {
                $overviewBranch = $currentBranch;
            }
        }

        if ($overviewBranch !== "") {
            $p["_overview_branch"] = $overviewBranch;
            $secondaryPouches[] = $p;
        }
    }
}

$branchPouchGroups = [];
foreach ($branchCodes as $branchCode) {
    $branchPouchGroups[$branchCode] = [];
}
$branchPouchGroups["OTHERS"] = [];

if (pouchIsStockTeam()) {
    foreach ($secondaryPouches as $p) {
        $overviewBranch = strtoupper(trim((string)($p["_overview_branch"] ?? "")));

        if ($overviewBranch === "") {
            $sourceBranch = strtoupper(trim((string)($p["source_branch"] ?? "")));
            $currentBranch = strtoupper(trim((string)($p["current_branch"] ?? "")));
            $targetBranch = strtoupper(trim((string)($p["target_branch"] ?? "")));

            if ($sourceBranch !== "SM") {
                $overviewBranch = $sourceBranch;
            } elseif (in_array($targetBranch, $branchCodes, true)) {
                $overviewBranch = $targetBranch;
            } elseif (in_array($currentBranch, $branchCodes, true)) {
                $overviewBranch = $currentBranch;
            }
        }

        if (isset($branchPouchGroups[$overviewBranch])) {
            $branchPouchGroups[$overviewBranch][] = $p;
        } else {
            $branchPouchGroups["OTHERS"][] = $p;
        }
    }
}

$branchGroupTotal = count($secondaryPouches);

$modalPouchMap = [];
foreach (array_merge($primaryPouches, $secondaryPouches, $incomingToSm, $forBranchReceive) as $p) {
    $modalPouchMap[intval($p["id"])] = $p;
}
$modalPouches = array_values($modalPouchMap);

$receiptView = null;
$receiptPouchView = null;
$receiptError = "";

if (isset($_GET["receipt_pouch_id"])) {
    $receiptPouchId = intval($_GET["receipt_pouch_id"]);
    $receiptPouchView = getPouchById($conn, $receiptPouchId);

    if (!$receiptPouchView || !canViewPouch($receiptPouchView)) {
        $receiptError = "Receipt not found or access denied.";
    } else {
        $receiptView = getLatestReceipt($conn, $receiptPouchId);

        if (!$receiptView) {
            $receiptError = "No receipt found for this pouch yet.";
        }
    }
}

$importantHistoryActions = [
    "CREATE_POUCH",
    "SEND_TO_SM",
    "RECEIVE_TO_SM",
    "ASSIGN_TO_BRANCH",
    "PMMD_START_IN_TRANSIT",
    "PMMD_HAND_OVER",
    "RECEIVE_TO_BRANCH",
    "CANCEL_POUCH",
    "ARCHIVE_POUCH",
    "RESTORE_POUCH",
    "DELETE_POUCH"
];

$importantActionSql = "'" . implode("','", array_map(function ($action) use ($conn) {
    return mysqli_real_escape_string($conn, $action);
}, $importantHistoryActions)) . "'";

$historyLogs = [];

if (pouchIsStockTeam()) {
    $historySql = "SELECT * FROM activity_logs
                   WHERE module = 'POUCH_DELIVERY'
                   AND action IN ($importantActionSql)
                   ORDER BY created_at DESC
                   LIMIT 80";

    $historyResult = mysqli_query($conn, $historySql);

    while ($log = mysqli_fetch_assoc($historyResult)) {
        $historyLogs[] = $log;
    }
} else {
    $visibleCodes = array_column($pouches, "pouch_code");

    if (count($visibleCodes) > 0) {
        $escapedCodes = [];

        foreach ($visibleCodes as $code) {
            $escapedCodes[] = "'" . mysqli_real_escape_string($conn, $code) . "'";
        }

        $codeList = implode(",", $escapedCodes);

        $historySql = "SELECT * FROM activity_logs
                       WHERE module = 'POUCH_DELIVERY'
                       AND action IN ($importantActionSql)
                       AND reference_code IN ($codeList)
                       ORDER BY created_at DESC
                       LIMIT 80";

        $historyResult = mysqli_query($conn, $historySql);

        while ($log = mysqli_fetch_assoc($historyResult)) {
            $historyLogs[] = $log;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo $isPmmd ? "PMMD Pouch Courier" : "Pouch Delivery"; ?></title>
    <style>
        * {
            box-sizing: border-box;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            margin: 0;
            background: #f4f7fb;
            color: #0b2453;
        }

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            background: linear-gradient(180deg, #2e5dbd, #244a95);
            color: white;
            padding: 25px 18px;
        }

        .sidebar h2 {
            margin: 0 0 30px;
            font-size: 20px;
        }

        .sidebar a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 12px 14px;
            margin-bottom: 8px;
            border-radius: 10px;
            font-size: 14px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: rgba(255,255,255,0.18);
        }

        .nav-link-with-badge {
            display: flex !important;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .nav-badge,
        .tab-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 8px;
            border-radius: 999px;
            background: #ff4d4f;
            color: #ffffff;
            font-size: 12px;
            font-weight: 900;
            line-height: 1;
            box-shadow: 0 8px 18px rgba(255,77,79,0.28);
        }

        .tab-badge {
            margin-left: 8px;
            min-width: 22px;
            height: 22px;
            font-size: 11px;
        }

        .action-alert {
            background: linear-gradient(135deg, #fff7e6, #ffffff);
            border: 1px solid #ffd7a8;
            border-left: 6px solid #ff9f1c;
            border-radius: 18px;
            padding: 18px;
            margin-bottom: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .action-alert h3 {
            margin: 0;
            color: #9a4a00;
            font-size: 17px;
        }

        .action-alert p {
            margin: 6px 0 0;
            color: #6b4b1f;
            font-size: 13px;
        }

        .badge-muted {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            padding: 4px 9px;
            background: #eef2f7;
            color: #244a95;
            font-size: 12px;
            font-weight: 900;
            margin-left: 6px;
        }

        .main {
            margin-left: 260px;
            padding: 30px;
        }

        .page-header {
            background: white;
            padding: 24px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 22px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .page-header h1 {
            margin: 0;
            color: #244a95;
            font-size: 32px;
        }

        .page-header p {
            margin: 6px 0 0;
            color: #666;
        }

        .btn {
            border: none;
            padding: 11px 16px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
        }

        .btn-light {
            background: #eef2f7;
            color: #244a95;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-warning {
            background: #ffb020;
            color: #3c2500;
        }

        .btn-success {
            background: #16a34a;
            color: white;
        }

        .message {
            background: #e8f8ed;
            color: #147a32;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
        }

        .summary-card h3 {
            margin: 0;
            font-size: 13px;
            color: #667;
        }

        .summary-card p {
            margin: 10px 0 0;
            font-size: 30px;
            font-weight: bold;
            color: #244a95;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 22px;
        }

        .card h2 {
            margin: 0 0 16px;
            color: #244a95;
            font-size: 20px;
        }

        .hint {
            color: #6b7280;
            font-size: 13px;
            margin-top: 8px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            overflow: hidden;
            border-radius: 14px;
        }

        th {
            background: #edf3ff;
            color: #244a95;
            text-align: left;
            padding: 13px;
            font-size: 12px;
            text-transform: uppercase;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #eef1f5;
            font-size: 14px;
            color: #333;
            vertical-align: top;
        }

        tr:hover {
            background: #f8fbff;
        }

        .pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 800;
            line-height: 1;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .pill.gray {
            background: #eef1f6;
            color: #334155;
            border-color: #dbe3ef;
        }

        .pill.orange {
            background: #fff0e6;
            color: #a14b00;
            border-color: #ffd7bb;
        }

        .pill.green {
            background: #e9fff0;
            color: #0f7a3b;
            border-color: #c9f5d7;
        }

        .pill.blue {
            background: #e9f1ff;
            color: #1f4ea8;
            border-color: #cfe0ff;
        }

        .pill.red {
            background: #ffe9e9;
            color: #9b1c1c;
            border-color: #ffd1d1;
        }

        /* PATCH 245: premium compact action row — keep pouch actions on one line on desktop */
        .action-cell {
            white-space: nowrap;
            min-width: 322px;
        }

        .actions {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 6px;
            justify-content: flex-end;
            white-space: nowrap;
        }

        .actions .btn {
            flex: 0 0 auto;
            padding: 9px 12px;
            border-radius: 9px;
            font-size: 12px;
            line-height: 1.2;
            white-space: nowrap;
        }

        .actions .inline-form {
            display: inline-flex;
            flex: 0 0 auto;
            margin: 0;
        }

        .inline-form {
            display: inline;
        }

        .add-item-box,
        .assign-box,
        .receive-box {
            margin-top: 12px;
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 12px;
            padding: 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 120px auto;
            gap: 10px;
            align-items: end;
        }

        .assign-grid {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 10px;
            align-items: end;
            max-width: 420px;
        }

        .receive-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            max-width: 680px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 6px;
            color: #333;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d5d9e2;
            border-radius: 10px;
            outline: none;
            background: white;
        }

        textarea {
            min-height: 42px;
            resize: vertical;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #2e5dbd;
        }

        .items-list {
            margin-top: 10px;
            padding-left: 18px;
            color: #334155;
            font-size: 13px;
        }

        .items-list li {
            margin-bottom: 4px;
        }

        /* PATCH 246: courier badges must stay compact and on one line. */
        .courier-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: fit-content;
            max-width: 100%;
            padding: 4px 8px;
            border-radius: 999px;
            border: 1px solid #d7e3fb;
            background: #edf4ff;
            color: #244a95;
            font-size: 10.5px;
            font-weight: 900;
            line-height: 1;
            white-space: nowrap;
            word-break: keep-all;
        }

        .courier-name {
            display: block;
            max-width: 145px;
            margin-top: 4px;
            overflow: hidden;
            color: #64748b;
            font-size: 11px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Keep common courier names readable without wrapping into two lines. */
        .pouch-list-table th:nth-child(6),
        .pouch-list-table td:nth-child(6) {
            min-width: 88px;
        }

        .muted-dash { color: #94a3b8; }
        .detail-subvalue { margin-top: 3px; color: #64748b; font-size: 12px; font-weight: 700; }

        .courier-modal {
            position: fixed;
            inset: 0;
            z-index: 12000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, .58);
            backdrop-filter: blur(2px);
        }

        .courier-modal.open { display: flex; }

        .courier-dialog {
            width: min(510px, 100%);
            max-height: 92vh;
            overflow: auto;
            background: #fff;
            border: 1px solid #dbe5f7;
            border-radius: 18px;
            box-shadow: 0 24px 70px rgba(15, 35, 78, .28);
        }

        .courier-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 22px 14px;
        }

        .courier-header h2 { margin: 0; color: #244a95; font-size: 23px; }
        .courier-header p { margin: 5px 0 0; color: #64748b; font-size: 13px; line-height: 1.45; }
        .courier-close {
            width: 34px; height: 34px; border: 0; border-radius: 10px; background: #f1f5f9;
            color: #475569; font-size: 21px; cursor: pointer; flex: 0 0 34px;
        }

        /* PATCH 245: compact premium courier picker while preserving the ORDESK visual brand */
        .courier-options { padding: 0 22px 12px; display: grid; gap: 7px; }
        .courier-option {
            position: relative;
            display: grid;
            grid-template-columns: 22px 38px minmax(0, 1fr);
            align-items: center;
            gap: 9px;
            border: 1px solid #dbe3ef;
            border-radius: 12px;
            padding: 9px 11px;
            background: #fff;
            cursor: pointer;
            transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .courier-option:hover { border-color: #9ab8ef; background: #f8fbff; }
        .courier-option.selected {
            border-color: #2e5dbd;
            background: #eef5ff;
            box-shadow: 0 0 0 2px rgba(46,93,189,.10), inset 3px 0 0 #2e5dbd;
        }
        .courier-option input { width: 16px; height: 16px; margin: 0; accent-color: #2e5dbd; }
        .courier-icon {
            width: 36px;
            height: 36px;
            min-width: 36px;
            border-radius: 999px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: #edf3ff;
            color: #244a95;
            font-size: 9.5px;
            font-weight: 900;
            letter-spacing: -.15px;
            border: 1px solid #d8e5ff;
        }
        .courier-icon.pmmd { background: #eef4ff; color: #17458f; }
        .courier-icon.lgt { background: #e8f8ef; color: #13713a; font-size: 10px; }
        .courier-icon.staff { background: #edf3ff; color: #244a95; font-size: 8.5px; }
        .courier-icon.store { background: #fff1e8; color: #b45309; font-size: 8.5px; }
        .courier-icon.other { background: #f1f5f9; color: #64748b; font-size: 15px; }
        .courier-copy { min-width: 0; }
        .courier-copy strong { display: block; color: #244a95; font-size: 13px; line-height: 1.2; }
        .courier-copy small { display: block; color: #64748b; font-size: 11px; margin-top: 2px; line-height: 1.3; }

        .courier-detail-wrap {
            display: none;
            grid-column: 1 / -1;
            margin: -2px 0 2px;
            padding: 10px 12px 11px;
            border: 1px solid #d8e5fb;
            border-radius: 10px;
            background: #f8fbff;
        }
        .courier-detail-wrap.visible { display: block; }
        .courier-detail-wrap label { display: block; margin-bottom: 5px; color: #334155; font-size: 12px; font-weight: 900; }
        .courier-detail-wrap input { width: 100%; min-height: 38px; padding: 8px 10px; border: 1px solid #cbd8ec; border-radius: 9px; background: #fff; color: #0f172a; font-size: 13px; outline: 0; }
        .courier-detail-wrap input:focus { border-color: #2e5dbd; box-shadow: 0 0 0 3px rgba(46,93,189,.10); }
        .courier-detail-help { display: block; margin-top: 5px; color: #64748b; font-size: 10.5px; line-height: 1.35; }

        .courier-note {
            margin: 0 22px 14px;
            padding: 10px 12px;
            border-radius: 10px;
            background: #edf5ff;
            border: 1px solid #d6e7ff;
            color: #244a95;
            font-size: 12px;
            font-weight: 700;
        }

        .courier-footer {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding: 14px 22px 20px;
            border-top: 1px solid #eef2f7;
        }

        @media (max-width: 620px) {
            .courier-modal { padding: 10px; align-items: flex-end; }
            .courier-dialog { width: 100%; border-radius: 18px 18px 10px 10px; max-height: 94vh; }
            .courier-option { grid-template-columns: 20px 36px minmax(0,1fr); padding: 9px 10px; gap: 8px; }
            .courier-icon { width: 34px; height: 34px; min-width: 34px; }
            .courier-footer { position: sticky; bottom: 0; background: #fff; }
        }

        .pouch-detail-modal {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.58);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 22px;
        }

        .pouch-detail-modal.open {
            display: flex;
        }

        .pouch-detail-dialog {
            width: min(920px, 100%);
            max-height: 90vh;
            overflow: auto;
            background: white;
            border-radius: 22px;
            box-shadow: 0 22px 65px rgba(0,0,0,.28);
            border: 1px solid #e4ecff;
        }

        .pouch-detail-header {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
            padding: 20px 22px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
        }

        .pouch-detail-header h2 {
            margin: 0;
            font-size: 24px;
        }

        .pouch-detail-header p {
            margin: 6px 0 0;
            color: rgba(255,255,255,.82);
            font-size: 13px;
            font-weight: 600;
        }

        .modal-close {
            border: none;
            background: rgba(255,255,255,.18);
            color: white;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 20px;
            font-weight: bold;
            flex: 0 0 38px;
        }

        .pouch-detail-body {
            padding: 20px 22px 24px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 18px;
        }

        .detail-field {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 12px;
        }

        .detail-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .detail-value {
            color: #0b2453;
            font-size: 14px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .detail-section-title {
            color: #244a95;
            font-size: 18px;
            margin: 18px 0 10px;
        }

        .detail-table {
            width: 100%;
            border-collapse: collapse;
            border-radius: 14px;
            overflow: hidden;
            margin-bottom: 14px;
        }

        .detail-table th {
            background: #edf3ff;
            color: #244a95;
            text-align: left;
            padding: 12px;
            font-size: 12px;
            text-transform: uppercase;
        }

        .detail-table td {
            padding: 12px;
            border-bottom: 1px solid #eef1f5;
            color: #334155;
            font-size: 14px;
            vertical-align: top;
        }


        .receipt-proof-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 16px;
        }

        .receipt-proof-card {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 280px;
            gap: 14px;
            background: #f8fbff;
            border: 1px solid #dbe7ff;
            border-radius: 16px;
            padding: 14px;
            align-items: stretch;
        }

        .receipt-proof-info { min-width: 0; }

        .receipt-proof-top {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .receipt-proof-no {
            color: #0b2453;
            font-size: 15px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .receipt-proof-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .receipt-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #64748b;
            font-weight: 900;
            margin-bottom: 5px;
        }

        .receipt-value {
            color: #0b2453;
            font-size: 13px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .receipt-signature-box {
            background: white;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 10px;
            min-height: 116px;
        }

        .signature-frame {
            height: 82px;
            border-radius: 12px;
            border: 1px dashed #b9c9ee;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 6px;
        }

        .signature-frame img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            display: block;
        }

        .signature-empty {
            height: 82px;
            border-radius: 12px;
            background: #eef3fb;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 800;
            text-align: center;
        }

        .detail-actions-row {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 14px;
        }

        .multi-item-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 12px;
        }

        .multi-item-row {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 120px auto;
            gap: 10px;
            align-items: end;
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 12px;
        }

        .attachment-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #244a95;
            background: #eef4ff;
            border: 1px solid #dbe7ff;
            border-radius: 999px;
            padding: 6px 10px;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .attachment-link:hover {
            background: #dfeaff;
        }

        /* PATCH 325 — request-linked Draft Pouch layout */
        .draft-workflow-section {
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid #e7edf6;
        }
        .draft-workflow-section:first-of-type { margin-top: 18px; }
        .draft-section-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 12px;
        }
        .draft-workflow-section .detail-section-title { margin: 0; font-size: 17px; line-height: 1.3; }
        .draft-section-copy { margin: 4px 0 0; color: #64748b; font-size: 12px; line-height: 1.5; }
        .draft-inline-note { margin: 12px 0 0; color: #52647e; font-size: 12px; line-height: 1.5; }
        .linked-request-list { display: flex; flex-wrap: wrap; gap: 10px; }
        .linked-request-card {
            display: inline-flex;
            flex-direction: column;
            gap: 3px;
            min-width: 180px;
            padding: 10px 12px;
            border: 1px solid #dce6f4;
            border-radius: 10px;
            background: #fff;
            text-decoration: none;
        }
        .linked-request-card:hover { border-color: #b9cff0; background: #f8fbff; }
        .linked-request-number { color: #174793; font-size: 12px; font-weight: 850; overflow-wrap: anywhere; }
        .linked-request-status { color: #65758c; font-size: 11px; font-weight: 700; }
        .pouch-item-list { display: grid; gap: 0; border-top: 1px solid #e7edf6; }
        .pouch-item-row {
            display: grid;
            grid-template-columns: minmax(180px, 1.45fr) minmax(145px, .9fr) minmax(135px, .8fr) minmax(150px, 1fr);
            gap: 16px;
            align-items: start;
            padding: 14px 0;
            border-bottom: 1px solid #e7edf6;
            min-width: 0;
        }
        .pouch-item-main, .pouch-item-source, .pouch-item-metric, .pouch-item-attachment { min-width: 0; }
        .pouch-item-main strong { display: block; color: #183f7d; font-size: 13px; line-height: 1.35; overflow-wrap: anywhere; }
        .pouch-item-type { display: block; margin-top: 4px; color: #62738b; font-size: 11px; font-weight: 750; overflow-wrap: anywhere; }
        .pouch-item-description { display: block; margin-top: 4px; color: #64748b; font-size: 11px; line-height: 1.4; overflow-wrap: anywhere; }
        .pouch-item-source > span, .pouch-item-metric span, .pouch-item-attachment > span, .delivery-label {
            display: block;
            margin-bottom: 4px;
            color: #7a879a;
            font-size: 9px;
            font-weight: 850;
            text-transform: uppercase;
            letter-spacing: .05em;
        }
        .pouch-item-source strong, .pouch-item-metric strong, .pouch-item-attachment > strong { display:block; color: #263f67; font-size: 12px; line-height: 1.4; }
        .pouch-item-source small, .pouch-item-metric small { display:block; margin-top:3px; color:#718096; font-size:10px; line-height:1.4; overflow-wrap:anywhere; }
        .receipt-pouch-contents{margin-top:14px}.receipt-items-list{margin-top:8px;border-top:1px solid #e8edf5}.receipt-item-row{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:9px 0;border-bottom:1px solid #eef2f7}.receipt-item-row>div{min-width:0}.receipt-item-row strong{display:block;color:#233f6b;font-size:12px;overflow-wrap:anywhere}.receipt-item-row small{display:block;margin-top:2px;color:#758198;font-size:10px;overflow-wrap:anywhere}.receipt-item-row>span{flex:0 0 auto;color:#174793;font-size:12px;font-weight:850;white-space:nowrap}.save-additional-items-btn:disabled{opacity:.62;cursor:not-allowed}.receive-contents { margin-bottom:16px; padding-bottom:14px; border-bottom:1px solid #e5edf7; }
        .receive-contents-head { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:8px; color:#244b86; }
        .receive-contents-head span { color:#718096; font-size:11px; font-weight:750; }
        .receive-content-row { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; padding:8px 0; border-top:1px solid #eef3f8; }
        .receive-content-row:first-of-type { border-top:0; }
        .receive-content-row > div { min-width:0; }
        .receive-content-row strong { display:block; color:#263f67; font-size:12px; overflow-wrap:anywhere; }
        .receive-content-row small { display:block; margin-top:2px; color:#718096; font-size:10px; line-height:1.35; overflow-wrap:anywhere; }
        .receive-content-row > span { flex:0 0 auto; color:#174793; font-size:12px; font-weight:850; white-space:nowrap; }
        .draft-additional-box { margin-top: 0; padding: 16px; background: #f8fbff; }
        .multi-item-row {
            grid-template-columns: minmax(150px, 1fr) minmax(190px, 1.35fr) minmax(180px, 1.15fr) minmax(90px, .55fr) auto;
            gap: 12px;
            padding: 0 0 12px;
            background: transparent;
            border: 0;
            border-bottom: 1px solid #e1e8f3;
            border-radius: 0;
        }
        .multi-item-row:last-child { padding-bottom: 0; border-bottom: 0; }
        .multi-item-row .form-group { min-width: 0; margin: 0; }
        .multi-item-row input { width: 100%; min-width: 0; }
        .multi-item-row input[type=file] { max-width: 100%; }
        .additional-remove { align-self: end; padding-left: 12px; padding-right: 12px; }
        .additional-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .delivery-section { padding-bottom: 4px; }
        .delivery-details-grid {
            display: grid;
            grid-template-columns: minmax(0,1fr) auto;
            gap: 24px;
            align-items: center;
            padding: 16px;
            background: #f8fbff;
            border: 1px solid #e1e8f4;
            border-radius: 12px;
        }
        .delivery-destination strong { display: block; color: #163f7f; font-size: 18px; line-height: 1.25; }
        .delivery-destination small { display: block; margin-top: 5px; color: #66758b; font-size: 11px; line-height: 1.45; }
        .delivery-action { margin: 0; }
        .dispatch-pouch-btn { min-width: 150px; }

        .create-pouch-modal {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.58);
            z-index: 10000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 22px;
        }

        .create-pouch-modal.open {
            display: flex;
        }

        .create-pouch-dialog {
            width: min(980px, 100%);
            max-height: 90vh;
            overflow: auto;
            background: white;
            border-radius: 22px;
            box-shadow: 0 22px 65px rgba(0,0,0,.28);
            border: 1px solid #e4ecff;
        }

        .create-pouch-head {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
            padding: 20px 22px;
            display: flex;
            justify-content: space-between;
            gap: 14px;
            align-items: flex-start;
        }

        .create-pouch-head h2 {
            margin: 0;
            font-size: 24px;
        }

        .create-pouch-head p {
            margin: 6px 0 0;
            color: rgba(255,255,255,.82);
            font-size: 13px;
            font-weight: 600;
        }

        .create-pouch-body {
            padding: 20px 22px 24px;
        }

        .create-note {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 12px 14px;
            color: #64748b;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 14px;
            line-height: 1.45;
        }

        .signature-pad {
            width: 100%;
            height: 180px;
            border: 1px solid #d5d9e2;
            border-radius: 12px;
            background: white;
            display: block;
            touch-action: none;
            cursor: crosshair;
        }

        .signature-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .receipt-box {
            margin-top: 10px;
            background: #eef8f1;
            border: 1px solid #c9f5d7;
            border-radius: 12px;
            padding: 12px;
            color: #0f7a3b;
            font-size: 13px;
        }

        .receipt-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        .receipt-modal {
            width: min(820px, 100%);
            max-height: 90vh;
            overflow: auto;
            background: white;
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.25);
        }

        .receipt-header {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            align-items: flex-start;
            border-bottom: 1px solid #e5eaf5;
            padding-bottom: 16px;
            margin-bottom: 18px;
        }

        .receipt-header h2 {
            margin: 0;
            color: #244a95;
            font-size: 26px;
        }

        .receipt-header p {
            margin: 6px 0 0;
            color: #6b7280;
            font-size: 13px;
        }

        .receipt-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 18px;
        }

        .receipt-field {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 12px;
        }

        .receipt-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .receipt-value {
            color: #0f2454;
            font-weight: bold;
            font-size: 14px;
        }

        .signature-preview {
            width: 100%;
            min-height: 180px;
            max-height: 260px;
            object-fit: contain;
            background: #fff;
            border: 1px solid #d5d9e2;
            border-radius: 14px;
            padding: 10px;
        }

        .receipt-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        .history-table td {
            font-size: 13px;
        }

        .history-action {
            font-weight: bold;
            color: #244a95;
        }

        .history-details {
            color: #475569;
            line-height: 1.4;
        }


        .filter-card {
            background: white;
            padding: 18px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 18px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: minmax(220px, 1.4fr) minmax(150px, .75fr) minmax(150px, .75fr) minmax(145px, .65fr) minmax(145px, .65fr) auto auto;
            gap: 10px;
            align-items: end;
        }

        .filter-title {
            margin: 0 0 12px;
            color: #244a95;
            font-size: 17px;
            font-weight: bold;
        }

        .advanced-tools {
            background: #ffffff;
            border: 1px solid #e1e8f7;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 18px;
            overflow: hidden;
        }

        .advanced-tools summary {
            list-style: none;
            cursor: pointer;
            padding: 16px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            user-select: none;
        }

        .advanced-tools summary::-webkit-details-marker {
            display: none;
        }

        .advanced-tools-title {
            color: #244a95;
            font-size: 17px;
            font-weight: 900;
            margin-bottom: 4px;
        }

        .advanced-tools-sub {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
        }

        .filter-state-group {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-state-pill {
            border: 1px solid #d9e3fb;
            background: #f8fbff;
            color: #244a95;
            border-radius: 999px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 900;
            white-space: nowrap;
        }

        .filter-state-pill.active {
            background: #fff7e6;
            color: #a14b00;
            border-color: #ffd591;
        }

        .summary-caret {
            width: 34px;
            height: 34px;
            border-radius: 999px;
            background: #edf3ff;
            color: #244a95;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            transition: transform .2s ease;
        }

        .advanced-tools[open] .summary-caret {
            transform: rotate(180deg);
        }

        .advanced-tools-body {
            border-top: 1px solid #eef2ff;
            padding: 0 18px 18px;
        }

        .advanced-tools .filter-card {
            box-shadow: none;
            border: 1px solid #e1e8f7;
            background: #f8fbff;
            margin: 16px 0;
        }

        .advanced-tools .status-overview {
            margin: 0;
        }

        .tab-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0 0 18px;
        }

        .tab-btn {
            border: 1px solid #d9e3fb;
            background: #ffffff;
            color: #244a95;
            border-radius: 14px;
            padding: 11px 15px;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(31,59,120,0.06);
        }

        .tab-btn.active {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: #ffffff;
            border-color: #244a95;
        }

        .tab-section {
            display: none;
        }

        .tab-section.active-tab {
            display: block;
        }

        .branch-filter-bar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 14px 0 18px;
            padding: 12px;
            border: 1px solid #e1e8f7;
            border-radius: 16px;
            background: #f8fbff;
        }

        .branch-filter-btn {
            border: 1px solid #d9e3fb;
            background: #ffffff;
            color: #244a95;
            border-radius: 999px;
            padding: 9px 13px;
            font-size: 12px;
            font-weight: 900;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(31,59,120,0.05);
        }

        .branch-filter-btn.active {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: #ffffff;
            border-color: #244a95;
        }

        .branch-group-section {
            display: none;
            margin-top: 12px;
        }

        .branch-group-section.active {
            display: block;
        }

        .branch-group-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin: 0 0 12px;
            padding: 14px;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            background: #f8fbff;
        }

        .branch-group-head h3 {
            margin: 0;
            color: #244a95;
            font-size: 18px;
        }

        .branch-group-head p {
            margin: 4px 0 0;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
        }

        /* PATCH V2 309: Manager pouch view uses a compact responsive table instead of sideways scrolling. */
        .manager-readonly { font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
        .manager-pouch-wrap { width:100%; overflow:visible; border:1px solid #e4eaf4; border-radius:16px; background:#fff; }
        .manager-pouch-table { width:100%; min-width:0; table-layout:fixed; border-collapse:collapse; }
        .manager-pouch-table th,.manager-pouch-table td { padding:12px 10px; min-width:0; vertical-align:middle; white-space:normal; overflow-wrap:anywhere; }
        .manager-pouch-table th { color:#244a95; background:#edf3ff; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.025em; }
        .manager-pouch-table td { color:#334155; font-size:12px; font-weight:700; border-bottom:1px solid #eef2f7; }
        .manager-pouch-table th:nth-child(1){width:17%}.manager-pouch-table th:nth-child(2){width:12%}.manager-pouch-table th:nth-child(3){width:22%}.manager-pouch-table th:nth-child(4){width:16%}.manager-pouch-table th:nth-child(5){width:7%}.manager-pouch-table th:nth-child(6){width:16%}.manager-pouch-table th:nth-child(7){width:10%}
        .manager-pouch-code { color:#244a95; font-size:13px; }
        .manager-route { display:flex; align-items:center; gap:6px; flex-wrap:wrap; color:#244a95; }
        .manager-route span { color:#94a3b8; }
        .manager-pouch-table small { display:block; margin-top:4px; color:#667085; font-size:10px; font-weight:700; }
        .manager-pouch-table .pill { white-space:normal; min-width:0; font-size:10px; padding:6px 8px; }
        .manager-pouch-table .btn { min-width:0; width:100%; padding:9px 8px; font-size:11px; }
        @media(max-width:900px){.manager-pouch-wrap{border:0;background:transparent}.manager-pouch-table,.manager-pouch-table tbody,.manager-pouch-table tr,.manager-pouch-table td{display:block;width:100%!important}.manager-pouch-table thead{display:none}.manager-pouch-table tr{background:#fff;border:1px solid #e1e8f7;border-radius:15px;padding:12px 14px;margin-bottom:12px}.manager-pouch-table td{display:grid;grid-template-columns:95px minmax(0,1fr);gap:10px;border:0;padding:6px 0;background:transparent!important}.manager-pouch-table td::before{content:attr(data-label);font-size:9px;text-transform:uppercase;color:#667085;font-weight:900;letter-spacing:.05em}.manager-pouch-table td.action-cell{display:block;padding-top:10px}.manager-pouch-table td.action-cell::before{display:none}}

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .nowrap,
        td.code-cell,
        th.code-cell {
            white-space: nowrap;
        }

        .filter-note {
            margin: 10px 0 0;
            font-size: 12px;
            color: #64748b;
            font-weight: bold;
        }

        .status-overview {
            display: grid;
            grid-template-columns: repeat(7, minmax(110px, 1fr));
            gap: 10px;
            margin: 0 0 18px;
        }

        .status-chip {
            background: #ffffff;
            border: 1px solid #d9e3fb;
            border-radius: 14px;
            padding: 12px;
            box-shadow: 0 6px 18px rgba(31,59,120,0.06);
        }

        .status-chip-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .05em;
            margin-bottom: 8px;
        }

        .status-chip-value {
            color: #244a95;
            font-size: 24px;
            font-weight: 900;
            line-height: 1;
        }

        .status-chip small {
            color: #94a3b8;
            display: block;
            margin-top: 6px;
            font-weight: 700;
        }

        .quick-filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }

        .quick-filter-row a {
            text-decoration: none;
            border: 1px solid #d9e3fb;
            background: #f8fbff;
            color: #244a95;
            border-radius: 999px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 900;
        }

        .quick-filter-row a:hover {
            border-color: #2e5dbd;
            background: #edf3ff;
        }

        .empty {
            text-align: center;
            color: #777;
            padding: 24px;
        }

        @media print {
            body * {
                visibility: hidden;
            }

            .receipt-print,
            .receipt-print * {
                visibility: visible;
            }

            .receipt-print {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                max-height: none;
                overflow: visible;
                box-shadow: none;
                border-radius: 0;
            }

            .receipt-actions {
                display: none;
            }
        }

        @media (max-width: 1000px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
            }

            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .status-overview {
                grid-template-columns: repeat(2, 1fr);
            }

            .advanced-tools summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .filter-state-group {
                justify-content: flex-start;
            }

            .form-grid,
            .assign-grid,
            .filter-grid,
            .multi-item-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 1100px) {
            .pouch-item-row { grid-template-columns: minmax(180px,1.4fr) repeat(2,minmax(110px,.8fr)); }
            .pouch-item-attachment { grid-column: 1 / -1; }
            .multi-item-row { grid-template-columns: 1fr 1fr; }
            .multi-item-row .additional-remove { justify-self: start; }
        }

        @media (max-width: 760px) {
            .draft-workflow-section { margin-top: 20px; padding-top: 20px; }
            .pouch-item-row { grid-template-columns: 1fr 1fr; gap: 12px; }
            .pouch-item-main, .pouch-item-attachment { grid-column: 1 / -1; }
            .multi-item-row { grid-template-columns: 1fr; }
            .delivery-details-grid { grid-template-columns: 1fr; gap: 14px; }
            .delivery-action, .dispatch-pouch-btn { width: 100%; }
            .additional-actions { align-items: stretch; }
            .additional-actions .btn { flex: 1 1 180px; }
        }

        @media (max-width: 520px) {
            .pouch-item-row { grid-template-columns: 1fr; }
            .pouch-item-main, .pouch-item-attachment { grid-column: auto; }
            .linked-request-card { width: 100%; }
        }

        @media (max-width: 700px) {
            .receipt-grid {
                grid-template-columns: 1fr;
            }

            .status-overview {
                grid-template-columns: 1fr;
            }
        }
    
        @media (max-width: 900px) {
            .receipt-proof-card { grid-template-columns: 1fr; }
            .receipt-proof-grid { grid-template-columns: 1fr; }
        }

        .pmmd-shell {
            display: grid;
            gap: 16px;
        }

        .pmmd-connection {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            border-radius: 14px;
            border: 1px solid #dbe7ff;
            background: #ffffff;
            box-shadow: 0 8px 24px rgba(31,59,120,.07);
            font-weight: 800;
        }

        .pmmd-connection.offline {
            border-color: #f7c98b;
            background: #fff7ed;
            color: #9a3412;
        }

        .pmmd-connection.online {
            border-color: #a7e6c0;
            background: #f0fdf4;
            color: #166534;
        }

        .pmmd-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .pmmd-summary-card {
            background: #fff;
            border: 1px solid #dbe7ff;
            border-radius: 16px;
            padding: 16px;
            box-shadow: 0 8px 24px rgba(31,59,120,.07);
        }

        .pmmd-summary-card span {
            display: block;
            color: #64748b;
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .pmmd-summary-card strong {
            display: block;
            margin-top: 8px;
            color: #173b78;
            font-size: 30px;
            line-height: 1;
        }

        .pmmd-filter-card {
            background: #fff;
            border: 1px solid #dbe7ff;
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 8px 24px rgba(31,59,120,.07);
        }

        .pmmd-filter-grid {
            display: grid;
            grid-template-columns: minmax(180px, 1fr) minmax(160px, .55fr) auto;
            gap: 10px;
            align-items: end;
        }

        .pmmd-section {
            display: grid;
            gap: 12px;
        }

        .pmmd-section-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 4px;
        }

        .pmmd-section-head h2 {
            margin: 0;
            font-size: 19px;
            color: #173b78;
        }

        .pmmd-section-count {
            min-width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: #eaf1ff;
            color: #244a95;
            font-weight: 900;
        }

        .pmmd-card-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .pmmd-pouch-card {
            background: #fff;
            border: 1px solid #dbe7ff;
            border-radius: 18px;
            padding: 16px;
            box-shadow: 0 10px 28px rgba(31,59,120,.08);
            display: grid;
            gap: 13px;
        }

        .pmmd-card-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
        }

        .pmmd-code {
            font-size: 17px;
            font-weight: 950;
            color: #173b78;
            overflow-wrap: anywhere;
        }

        .pmmd-route {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 13px;
            border-radius: 14px;
            background: #f6f9ff;
            border: 1px solid #e2eaf8;
            font-size: 17px;
            font-weight: 950;
            color: #173b78;
        }

        .pmmd-route-arrow {
            color: #2f62c7;
            font-size: 20px;
        }

        .pmmd-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }

        .pmmd-meta div {
            border: 1px solid #e5ebf5;
            background: #fbfdff;
            border-radius: 12px;
            padding: 10px;
        }

        .pmmd-meta span {
            display: block;
            color: #64748b;
            font-size: 11px;
            font-weight: 850;
            text-transform: uppercase;
        }

        .pmmd-meta strong {
            display: block;
            margin-top: 5px;
            color: #1e3a6d;
            font-size: 13px;
        }

        .pmmd-timer {
            padding: 12px;
            border-radius: 13px;
            font-weight: 900;
            text-align: center;
        }

        .pmmd-timer.waiting { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }
        .pmmd-timer.ontime { background: #ecfdf3; color: #166534; border: 1px solid #bbf7d0; }
        .pmmd-timer.overdue { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }

        .pmmd-timer small {
            display: block;
            margin-top: 5px;
            font-weight: 700;
            color: inherit;
            opacity: .82;
        }

        .pmmd-action-form {
            margin: 0;
        }

        .pmmd-action-btn {
            width: 100%;
            min-height: 54px;
            border: 0;
            border-radius: 14px;
            padding: 14px 16px;
            font-size: 16px;
            font-weight: 950;
            cursor: pointer;
            background: #2f62c7;
            color: #fff;
            box-shadow: 0 8px 18px rgba(47,98,199,.22);
        }

        .pmmd-action-btn.handover { background: #0f8a58; }
        .pmmd-action-btn:disabled { opacity: .58; cursor: not-allowed; box-shadow: none; }

        .pmmd-waiting-note {
            padding: 12px;
            border-radius: 13px;
            background: #eef5ff;
            color: #244a95;
            border: 1px solid #cfe0ff;
            font-weight: 850;
            text-align: center;
        }

        .pmmd-empty {
            padding: 18px;
            border: 1px dashed #bfcee8;
            border-radius: 14px;
            background: #f8fbff;
            color: #64748b;
            text-align: center;
            font-weight: 800;
        }

        .pmmd-pending-sync {
            display: none;
            padding: 13px 15px;
            border-radius: 14px;
            border: 1px solid #f8d58b;
            background: #fffbeb;
            color: #92400e;
            font-weight: 900;
        }

        .pmmd-pending-sync.show { display: block; }

        @media (max-width: 900px) {
            .pmmd-card-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 700px) {
            .main { padding: 16px 12px 30px; }
            .page-header { align-items: flex-start; }
            .pmmd-summary { grid-template-columns: repeat(3, 1fr); gap: 8px; }
            .pmmd-summary-card { padding: 12px 10px; }
            .pmmd-summary-card strong { font-size: 24px; }
            .pmmd-filter-grid { grid-template-columns: 1fr; }
            .pmmd-meta { grid-template-columns: 1fr 1fr; }
            .pmmd-pouch-card { padding: 14px; border-radius: 16px; }
            .pmmd-route { font-size: 16px; }
        }

.manager-readonly form[method="POST"]{display:none!important}
.manager-readonly .manager-readonly-badge{display:inline-flex;align-items:center;gap:6px;padding:8px 12px;border-radius:999px;background:#eef4ff;color:#2454a6;font-size:12px;font-weight:900;border:1px solid #d8e6ff}
</style>
<?php if ($stockReferenceSearch): ?>
    <!-- patch-v2.696 -->
    <script src="assets/pouch_reference_search.js?v=2.696" defer></script>
    <style>
        .pouch-reference-search { margin: 0 0 18px; }
        .pouch-reference-search label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 7px; }
        .pouch-reference-control { position: relative; }
        .pouch-reference-control input { width: 100%; min-width: 0; padding: 12px 44px; border: 1px solid #d8e1f0; border-radius: 10px; font-size: 14px; background: #fff; }
        .pouch-reference-control input::-webkit-search-cancel-button { -webkit-appearance: none; }
        .pouch-reference-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b; pointer-events: none; }
        .pouch-reference-clear { position: absolute; right: 4px; top: 50%; transform: translateY(-50%); width: 36px; height: 36px; border: 0; border-radius: 7px; background: transparent; color: #475569; cursor: pointer; font-size: 22px; }
        .pouch-reference-control input:focus-visible, .pouch-reference-clear:focus-visible { outline: 2px solid #075bcf; outline-offset: 2px; }
        .pouch-reference-search .hint { margin: 7px 0 0; }
        .pouch-reference-search [hidden] { display: none !important; }
        [data-pouch-row][hidden], [data-pouch-search-empty][hidden] { display: none !important; }
        @media (min-width: 1001px) {
            #pouchAdvancedFilters { grid-template-columns: repeat(2, minmax(150px, .75fr)) repeat(2, minmax(145px, .65fr)) auto auto; }
        }
    </style>
<?php endif; ?>
</head>
<body class="<?php echo $isManagerOversight ? 'manager-readonly' : ''; ?>">
<!-- patch-v2.708 pouch-receive feedback=<?php echo defined('ORDESK_BARCODE_FEEDBACK_BUILD') ? h(ORDESK_BARCODE_FEEDBACK_BUILD) : 'OLD'; ?> barcode_requests=<?php echo defined('ORDESK_BARCODE_REQUESTS_BUILD') ? h(ORDESK_BARCODE_REQUESTS_BUILD) : 'OLD'; ?> -->


<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1><?php echo $isPmmd ? "PMMD Pouch Courier" : "Pouch Delivery"; ?></h1>
            <p>
                Logged in as <b><?php echo h($full_name); ?></b>
                — Role: <b><?php echo h($role); ?></b>
                <?php if (!empty($branch)): ?>
                    — Branch: <b><?php echo h($branch); ?></b>
                <?php elseif (!empty($department)): ?>
                    — Department: <b><?php echo h($department); ?></b>
                <?php endif; ?>
            </p>
        </div>

        <?php if ($isManagerOversight): ?>
            <span class="manager-readonly-badge">MANAGER • READ ONLY</span>
        <?php elseif (!$isPmmd): ?>
            <button type="button" class="btn btn-primary" onclick="openCreatePouchModal()">
                + Create Pouch
            </button>
        <?php endif; ?>
    </div>

    <?php if (!empty($success)): ?>
        <div class="message"><?php echo h($success); ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <?php if (pouchIsStockTeam() && (!bfi_ready($conn) || !bfi_receipts_readable($conn))): ?>
        <p class="hint" role="status">Permanent deletion is unavailable while feedback retention cannot be confirmed.</p>
    <?php endif; ?>

    <?php if (!empty($receiptError)): ?>
        <div class="error"><?php echo h($receiptError); ?></div>
    <?php endif; ?>

    <?php if ($isPmmd): ?>
        <div class="pmmd-shell">
            <div class="pmmd-connection online" id="pmmdConnectionState">
                <span id="pmmdConnectionText">Online — actions will sync immediately</span>
                <strong>72-hour timer starts at In Transit</strong>
            </div>

            <div class="pmmd-pending-sync" id="pmmdPendingSync"></div>

            <div class="pmmd-summary">
                <div class="pmmd-summary-card"><span>For Pickup</span><strong><?php echo count($pmmdForPickup); ?></strong></div>
                <div class="pmmd-summary-card"><span>In Transit</span><strong><?php echo count($pmmdInTransit); ?></strong></div>
                <div class="pmmd-summary-card"><span>Handed Over</span><strong><?php echo count($pmmdHandedOver); ?></strong></div>
            </div>

            <div class="pmmd-filter-card">
                <form method="GET" class="pmmd-filter-grid">
                    <div class="form-group">
                        <label>Search pouch or route</label>
                        <input type="text" name="pouch_search" value="<?php echo h($pouchSearch); ?>" placeholder="Example: ORMI or pouch code">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status_filter">
                            <option value="">Active courier statuses</option>
                            <?php foreach (["FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER", "COMPLETED"] as $pmmdStatusOption): ?>
                                <option value="<?php echo h($pmmdStatusOption); ?>" <?php echo $statusFilter === $pmmdStatusOption ? "selected" : ""; ?>><?php echo h(str_replace("_", " ", $pmmdStatusOption)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Apply</button>
                        <a href="pouch_delivery.php" class="btn btn-light">Clear</a>
                    </div>
                </form>
            </div>

            <?php
            $pmmdSections = [
                ["title" => "For Pickup", "rows" => $pmmdForPickup, "empty" => "No pouches waiting for pickup."],
                ["title" => "In Transit", "rows" => $pmmdInTransit, "empty" => "No pouches currently in transit."],
                ["title" => "Handed Over", "rows" => $pmmdHandedOver, "empty" => "No pouches waiting for destination receive."],
                ["title" => "My Completed Deliveries", "rows" => $pmmdCompleted, "empty" => "No completed PMMD deliveries found."],
            ];
            ?>

            <?php foreach ($pmmdSections as $pmmdSection): ?>
                <section class="pmmd-section">
                    <div class="pmmd-section-head">
                        <h2><?php echo h($pmmdSection["title"]); ?></h2>
                        <span class="pmmd-section-count"><?php echo count($pmmdSection["rows"]); ?></span>
                    </div>

                    <?php if (count($pmmdSection["rows"]) > 0): ?>
                        <div class="pmmd-card-grid">
                            <?php foreach ($pmmdSection["rows"] as $pmmdPouch): ?>
                                <?php
                                $pmmdTiming = pouchDeliveryTimingInfo($pmmdPouch);
                                $pmmdStatus = strtoupper((string)($pmmdPouch["status"] ?? ""));
                                $pmmdSource = strtoupper((string)($pmmdPouch["source_branch"] ?? "-"));
                                $pmmdTarget = strtoupper((string)($pmmdPouch["target_branch"] ?? "-"));
                                $pmmdSourceLabel = $pmmdSource === "SM" ? "STOCK CONTROL" : $pmmdSource;
                                $pmmdTargetLabel = $pmmdTarget === "SM" ? "STOCK CONTROL" : $pmmdTarget;
                                ?>
                                <article class="pmmd-pouch-card" data-pouch-id="<?php echo intval($pmmdPouch["id"]); ?>">
                                    <div class="pmmd-card-top">
                                        <div class="pmmd-code"><?php echo h($pmmdPouch["pouch_code"]); ?></div>
                                        <span class="status <?php echo h(statusClass($pmmdStatus)); ?>"><?php echo h(str_replace("_", " ", $pmmdStatus)); ?></span>
                                    </div>

                                    <div class="pmmd-route">
                                        <span><?php echo h($pmmdSourceLabel); ?></span>
                                        <span class="pmmd-route-arrow">→</span>
                                        <span><?php echo h($pmmdTargetLabel); ?></span>
                                    </div>

                                    <div class="pmmd-meta">
                                        <div><span>Items</span><strong><?php echo intval($pmmdPouch["item_count"] ?? 0); ?></strong></div>
                                        <div><span>Updated</span><strong><?php echo h(!empty($pmmdPouch["updated_at"]) ? date("M d, h:i A", strtotime($pmmdPouch["updated_at"])) : "-"); ?></strong></div>
                                        <div><span>In Transit At</span><strong><?php echo h($pmmdTiming["started_at"] ?: "Not started"); ?></strong></div>
                                        <div><span>Deadline</span><strong><?php echo h($pmmdTiming["deadline_at"] ?: "Not started"); ?></strong></div>
                                    </div>

                                    <div class="pmmd-timer <?php echo h($pmmdTiming["class"]); ?>" data-pmmd-timer="1" data-live="<?php echo !empty($pmmdTiming["is_live"]) ? "1" : "0"; ?>" data-remaining-seconds="<?php echo intval($pmmdTiming["seconds"]); ?>">
                                        <?php echo h($pmmdTiming["label"]); ?>
                                        <?php if ($pmmdStatus === "HANDED_OVER"): ?><small>Timer stops only when <?php echo h($pmmdTargetLabel); ?> clicks Receive Pouch.</small><?php endif; ?>
                                    </div>

                                    <?php if ($pmmdStatus === "FOR_PMMD_PICKUP"): ?>
                                        <form method="POST" class="pmmd-action-form" data-pmmd-action="pmmd_start_in_transit" data-pouch-id="<?php echo intval($pmmdPouch["id"]); ?>" onsubmit="return confirm('Confirm pickup and start the 72-hour In Transit timer?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="pmmd_start_in_transit">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($pmmdPouch["id"]); ?>">
                                            <input type="hidden" name="client_action_at" value="">
                                            <button type="submit" class="pmmd-action-btn">Picked Up — Start In Transit</button>
                                        </form>
                                    <?php elseif ($pmmdStatus === "IN_TRANSIT"): ?>
                                        <form method="POST" class="pmmd-action-form" data-pmmd-action="pmmd_hand_over" data-pouch-id="<?php echo intval($pmmdPouch["id"]); ?>" onsubmit="return confirm('Confirm that this pouch was handed over to <?php echo h($pmmdTargetLabel); ?>?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="pmmd_hand_over">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($pmmdPouch["id"]); ?>">
                                            <input type="hidden" name="client_action_at" value="">
                                            <button type="submit" class="pmmd-action-btn handover">Handed Over to <?php echo h($pmmdTargetLabel); ?></button>
                                        </form>
                                    <?php elseif ($pmmdStatus === "HANDED_OVER"): ?>
                                        <div class="pmmd-waiting-note">Waiting for <?php echo h($pmmdTargetLabel); ?> to click Receive Pouch.</div>
                                    <?php else: ?>
                                        <div class="pmmd-waiting-note">Delivery completed by the destination receiver.</div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="pmmd-empty"><?php echo h($pmmdSection["empty"]); ?></div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
    <div class="create-pouch-modal" id="createPouchModal">
        <div class="create-pouch-dialog">
            <div class="create-pouch-head">
                <div>
                    <h2><?php echo $stockRequestPrefill ? "Create Pouch from Stock Request" : "Create Pouch with Items"; ?></h2>
                    <p>Add one or more items, then save. Item, Description, or Attachment is enough; Quantity is optional.</p>
                </div>
                <button type="button" class="modal-close" onclick="closeCreatePouchModal()">×</button>
            </div>

            <div class="create-pouch-body">
                <div class="create-note">
                    <?php if ($role === "RETAIL"): ?>
                        This will create a branch pouch under <b><?php echo h($branch); ?></b> as DRAFT. After saving, you can review and send it to SM.
                    <?php else: ?>
                        This will create an SM pouch as IN_STORAGE. After saving, you can assign it to a branch. Once the branch receives it, the status becomes COMPLETED.
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" onsubmit="return validateMultiItemForm(this);">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create_pouch_with_items">
                    <?php if ($stockRequestPrefill): ?><input type="hidden" name="stock_request_id" value="<?php echo intval($stockRequestPrefill["id"]); ?>"><?php endif; ?>

                    <?php if ($stockRequestPrefill): ?>
                    <div class="create-note" style="margin-bottom:12px;background:#eef7ff;border-color:#c9def8;color:#194d89;">
                        Auto-filled from <b><?php echo h($stockRequestPrefill["request_no"]); ?></b> for <b><?php echo h($stockRequestPrefillTargetBranch); ?></b>. No re-encoding needed; review the rows, then save the pouch.
                    </div>
                    <?php endif; ?>
                    <div class="multi-item-list" id="createPouchItemList">
                        <?php if ($stockRequestPrefill && $stockRequestPrefillItems): foreach ($stockRequestPrefillItems as $prefillItem):
                            $prefillQty = (float)($prefillItem["approved_qty"] ?? $prefillItem["requested_qty"] ?? 0);
                            $prefillQtyText = (string)max(0, intval(round($prefillQty)));
                            $prefillDesc = "Stock Request " . (string)$stockRequestPrefill["request_no"];
                            if (strtoupper((string)$prefillItem["unit_type"]) === "GRAM") $prefillDesc .= " / " . $prefillQtyText . " gram(s)";
                            elseif (strtoupper((string)$prefillItem["unit_type"]) === "ML") { $sz=intval($prefillItem["size_ml"]??0); $prefillDesc .= " / " . $sz . "ML x " . $prefillQtyText . " / " . ($sz * intval($prefillQtyText)) . "ML total"; }
                        ?>
                        <div class="multi-item-row">
                            <div class="form-group"><label>Item</label><input type="text" name="new_item_code[]" value="<?php echo h($prefillItem["item_name"]); ?>" readonly></div>
                            <div class="form-group"><label>Description</label><input type="text" name="new_category[]" value="<?php echo h($prefillDesc); ?>" readonly></div>
                            <div class="form-group"><label>Attachment</label><input type="file" name="new_attachment[]" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div>
                            <div class="form-group"><label>Quantity</label><input type="number" name="new_quantity[]" value="<?php echo h($prefillQtyText); ?>" min="0" readonly></div>
                            <span class="pill" style="align-self:center;justify-self:center;">Locked</span>
                        </div>
                        <?php endforeach; else: ?>
                        <div class="multi-item-row">
                            <div class="form-group"><label>Item</label><input type="text" name="new_item_code[]" placeholder="Item name"></div>
                            <div class="form-group"><label>Description</label><input type="text" name="new_category[]" placeholder="Description or remarks"></div>
                            <div class="form-group"><label>Attachment</label><input type="file" name="new_attachment[]" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div>
                            <div class="form-group"><label>Quantity</label><input type="number" name="new_quantity[]" placeholder="Optional" min="0" step="0.01"></div>
                            <button type="button" class="btn btn-light" onclick="clearOrRemoveItemRow(this)">Remove</button>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="detail-actions-row" style="justify-content:space-between;">
                        <button type="button" class="btn btn-light" onclick="addItemRow('createPouchItemList', 'new_item_code[]', 'new_category[]', 'new_attachment[]', 'new_quantity[]')">
                            + Add Another Item
                        </button>

                        <div class="actions">
                            <button type="button" class="btn btn-light" onclick="closeCreatePouchModal()">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Pouch with Items</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="courier-modal" id="deliveryCourierModal" aria-hidden="true">
        <div class="courier-dialog" role="dialog" aria-modal="true" aria-labelledby="courierModalTitle">
            <div class="courier-header">
                <div>
                    <h2 id="courierModalTitle">Select Delivery Courier</h2>
                    <p id="courierModalSubtitle">Choose how this pouch will be delivered to the destination.</p>
                </div>
                <button type="button" class="courier-close" onclick="closeCourierModal()" aria-label="Close">×</button>
            </div>

            <div class="courier-options" id="courierOptions">
                <label class="courier-option" data-courier-option="PMMD">
                    <input type="radio" name="courier_modal_choice" value="PMMD">
                    <span class="courier-icon pmmd">PMMD</span>
                    <span class="courier-copy"><strong>PMMD Courier</strong><small>PMMD will receive a Telegram pickup request.</small></span>
                </label>
                <label class="courier-option" data-courier-option="LGT_DRIVER">
                    <input type="radio" name="courier_modal_choice" value="LGT_DRIVER">
                    <span class="courier-icon lgt">LGT</span>
                    <span class="courier-copy"><strong>LGT Driver</strong><small>Pouch goes directly to For Receive.</small></span>
                </label>
                <label class="courier-option" data-courier-option="OFFICE_STAFF">
                    <input type="radio" name="courier_modal_choice" value="OFFICE_STAFF">
                    <span class="courier-icon staff">STAFF</span>
                    <span class="courier-copy"><strong>Office Staff</strong><small>Delivered directly by an office staff member.</small></span>
                </label>
                <div class="courier-detail-wrap" id="courierOfficeStaffWrap">
                    <label for="courierOfficeStaffName">Delivered By <span aria-hidden="true">*</span></label>
                    <input type="text" id="courierOfficeStaffName" maxlength="150" list="courierOfficeStaffSuggestions" autocomplete="off" placeholder="Enter staff name">
                    <datalist id="courierOfficeStaffSuggestions">
                        <?php foreach ($officeStaffSuggestions as $staffName): ?><option value="<?php echo h($staffName); ?>"></option><?php endforeach; ?>
                    </datalist>
                    <small class="courier-detail-help">Select a suggested active staff member or type the name manually.</small>
                </div>
                <label class="courier-option" data-courier-option="STORE_STAFF">
                    <input type="radio" name="courier_modal_choice" value="STORE_STAFF">
                    <span class="courier-icon store">STORE</span>
                    <span class="courier-copy"><strong>Store Staff</strong><small>Pouch goes directly to For Receive.</small></span>
                </label>
                <label class="courier-option" data-courier-option="OTHER">
                    <input type="radio" name="courier_modal_choice" value="OTHER">
                    <span class="courier-icon other">•••</span>
                    <span class="courier-copy"><strong>Other</strong><small>Pouch goes directly to For Receive.</small></span>
                </label>
                <div class="courier-detail-wrap" id="courierOtherWrap">
                    <label for="courierOtherName">Courier / Person Name <span aria-hidden="true">*</span></label>
                    <input type="text" id="courierOtherName" maxlength="150" autocomplete="off" placeholder="Enter courier or person name">
                </div>
            </div>

            <div class="courier-note">Only PMMD uses the Telegram pickup and handoff flow. All other couriers go directly to the destination's For Receive queue.</div>

            <div class="courier-footer">
                <button type="button" class="btn btn-light" onclick="closeCourierModal()">Cancel</button>
                <button type="button" class="btn btn-primary" id="courierConfirmButton" onclick="confirmCourierAndSend()">Confirm &amp; Send</button>
            </div>
        </div>
    </div>

    <?php if ($receiptView && $receiptPouchView): ?>
        <div class="receipt-overlay">
            <div class="receipt-modal receipt-print">
                <div class="receipt-header">
                    <div>
                        <h2>Pouch Receiving Receipt</h2>
                        <p>ID verification and receiving details</p>
                    </div>

                    <div>
                        <span class="pill blue"><?php echo h(pouchStatusLabel($receiptPouchView["status"])); ?></span>
                    </div>
                </div>

                <div class="receipt-grid">
                    <div class="receipt-field">
                        <div class="receipt-label">Receipt No.</div>
                        <div class="receipt-value"><?php echo h($receiptView["receipt_no"]); ?></div>
                    </div>

                    <div class="receipt-field">
                        <div class="receipt-label">Pouch Code</div>
                        <div class="receipt-value"><?php echo h($receiptView["pouch_code"]); ?></div>
                    </div>

                    <div class="receipt-field">
                        <div class="receipt-label">Received By</div>
                        <div class="receipt-value"><?php echo h($receiptView["receiver_name"]); ?></div>
                    </div>

                    <div class="receipt-field">
                        <div class="receipt-label">Receiving Branch</div>
                        <div class="receipt-value"><?php echo h($receiptView["receiver_branch"]); ?></div>
                    </div>

                    <div class="receipt-field">
                        <div class="receipt-label">Receive Mode</div>
                        <div class="receipt-value"><?php echo h($receiptView["receive_mode"]); ?></div>
                    </div>

                    <div class="receipt-field">
                        <div class="receipt-label">Date / Time</div>
                        <div class="receipt-value">
                            <?php echo h($receiptView["received_date"]); ?>,
                            <?php echo h($receiptView["received_time"]); ?>
                        </div>
                    </div>
                </div>

                <div class="receipt-field">
                    <div class="receipt-label">Receiver ID Number</div>
                    <div class="receipt-value"><?php echo h($receiptView["verification_code"] ?: "-"); ?></div>
                </div>

                <?php if (empty($receiptView["verification_code"]) && !empty($receiptView["signature_data_url"]) && strpos($receiptView["signature_data_url"], "data:image") === 0): ?>
                    <div class="receipt-field">
                        <div class="receipt-label">Legacy Signature Proof</div>
                        <img
                            src="<?php echo h($receiptView["signature_data_url"]); ?>"
                            class="signature-preview"
                            alt="Receiver Signature"
                        >
                    </div>
                <?php endif; ?>

                <?php $receiptContents = getPouchContents($conn, intval($receiptPouchView["id"] ?? 0)); ?>
                <div class="receipt-field receipt-pouch-contents">
                    <div class="receipt-label">Pouch Items</div>
                    <?php if ($receiptContents): ?>
                        <div class="receipt-items-list">
                            <?php foreach ($receiptContents as $receiptItem): ?>
                                <div class="receipt-item-row">
                                    <div>
                                        <strong><?php echo h($receiptItem["display_item_name"] ?? "Item"); ?></strong>
                                        <small><?php $rSource=(string)($receiptItem["content_source"]??""); echo $rSource==="STOCK_REQUEST"?"Stock Request":($rSource==="BARCODE_REQUEST"?"Barcode Request":($rSource==="CERTIFICATE_REQUEST"?"Certificate Request":"Additional Item")); ?><?php if (!empty($receiptItem["linked_request_no"])): ?> • <?php echo h($receiptItem["linked_request_no"]); ?><?php endif; ?></small>
                                        <?php if (trim((string)($receiptItem["display_description"] ?? "")) !== ""): ?><small>Description: <?php echo h($receiptItem["display_description"]); ?></small><?php endif; ?>
                                        <?php if (($receiptItem["content_source"] ?? "") === "ADDITIONAL" && trim((string)($receiptItem["added_by_name"] ?? "")) !== ""): ?><small>Added by <?php echo h($receiptItem["added_by_name"]); ?></small><?php endif; ?>
                                        <?php if (!empty($receiptItem["attachment_path"])): ?><small><a class="attachment-link" href="<?php echo h($receiptItem["attachment_path"]); ?>" target="_blank"><?php echo h($receiptItem["attachment_name"] ?: "View Attachment"); ?></a></small><?php endif; ?>
                                    </div>
                                    <span><?php echo h($receiptItem["display_release"] ?? "—"); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?><div class="receipt-value">No pouch items found.</div><?php endif; ?>
                </div>

                <div class="receipt-actions">
                    <button type="button" class="btn btn-primary" onclick="window.print()">Print Receipt</button>
                    <a href="pouch_delivery.php" class="btn btn-light">Close</a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($needActionCount > 0): ?>
        <div class="action-alert">
            <div>
                <h3><?php echo h($needActionLabel); ?></h3>
                <p><?php echo h($needActionSub); ?></p>
            </div>
            <button type="button" class="btn btn-warning" data-open-tab="<?php echo h($needActionTab); ?>">
                View Pending
            </button>
        </div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-card">
            <h3>Filtered Visible Pouches</h3>
            <p<?php if ($stockReferenceSearch): ?> data-pouch-active-count<?php endif; ?>><?php echo count($filteredPouches); ?></p>
        </div>

        <div class="summary-card">
            <h3>Incoming to SM</h3>
            <p><?php echo count($incomingToSmAll); ?></p>
        </div>

        <div class="summary-card">
            <h3>SM Storage</h3>
            <p><?php echo count($storedInSmAll); ?></p>
        </div>

        <div class="summary-card">
            <h3>For Branch Receive</h3>
            <p><?php echo count($forBranchReceiveAll); ?></p>
        </div>
    </div>

    <details class="advanced-tools" <?php echo $hasAdvancedFilters ? "open" : ""; ?>>
        <summary>
            <div>
                <div class="advanced-tools-title"><?php echo $stockReferenceSearch ? 'Filters & Status Overview' : 'Search, Filters & Status Overview'; ?></div>
                <div class="advanced-tools-sub">
                    Click to show advanced filters and status counts. Hidden by default to keep the page clean.
                </div>
            </div>

            <div class="filter-state-group">
                <?php if ($hasAdvancedFilters): ?>
                    <span class="filter-state-pill active">Filters Active</span>
                <?php endif; ?>
                <span class="filter-state-pill"><span<?php if ($stockReferenceSearch): ?> data-pouch-active-count<?php endif; ?>><?php echo count($filteredPouches); ?></span> visible</span>
                <span class="summary-caret">⌄</span>
            </div>
        </summary>

        <div class="advanced-tools-body">
            <div class="filter-card">
                <div class="filter-title">Search & Filter Pouches</div>
                <form method="GET" class="filter-grid" id="pouchAdvancedFilters">
                    <?php if (!$stockReferenceSearch): ?>
                    <div class="form-group">
                        <label>Search</label>
                        <input type="text" name="pouch_search" placeholder="Pouch code, branch, status..." value="<?php echo h($pouchSearch); ?>">
                    </div>
                    <?php else: ?>
                    <input type="hidden" name="pouch_branch" value="<?php echo h((string)($_GET['pouch_branch'] ?? 'ALL')); ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label>Status</label>
                        <select name="status_filter">
                            <option value="">All Status</option>
                            <?php foreach ($statusOptions as $statusOption): ?>
                                <option value="<?php echo h($statusOption); ?>" <?php echo $statusFilter === $statusOption ? "selected" : ""; ?>>
                                    <?php echo h(pouchStatusLabel($statusOption)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Branch</label>
                        <select name="branch_filter">
                            <option value="">All Branches</option>
                            <option value="SM" <?php echo $branchFilter === "SM" ? "selected" : ""; ?>>SM</option>
                            <?php foreach ($branches as $branchOption): ?>
                                <option value="<?php echo h($branchOption); ?>" <?php echo $branchFilter === $branchOption ? "selected" : ""; ?>>
                                    <?php echo h($branchOption); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Date From</label>
                        <input type="date" name="date_from" value="<?php echo h($dateFrom); ?>">
                    </div>

                    <div class="form-group">
                        <label>Date To</label>
                        <input type="date" name="date_to" value="<?php echo h($dateTo); ?>">
                    </div>

                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <a href="pouch_delivery.php" class="btn btn-light">Clear</a>
                </form>

                <div class="filter-note">
                    Showing <span<?php if ($stockReferenceSearch): ?> data-pouch-active-count<?php endif; ?>><?php echo count($filteredPouches); ?></span> of <?php echo count($activePouches); ?> active visible pouch records. Archived records are under the Archived tab. Date filter uses the last updated date.
                </div>

                <div class="quick-filter-row">
                    <a href="pouch_delivery.php">All</a>
                    <?php foreach ($statusOptions as $statusOption): ?>
                        <a href="pouch_delivery.php?status_filter=<?php echo urlencode($statusOption); ?>">
                            <?php echo h(pouchStatusLabel($statusOption)); ?>: <?php echo intval($statusBreakdown[$statusOption] ?? 0); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="status-overview">
                <?php foreach ($statusOptions as $statusOption): ?>
                    <div class="status-chip">
                        <div class="status-chip-label"><?php echo h(pouchStatusLabel($statusOption)); ?></div>
                        <div class="status-chip-value"<?php if ($stockReferenceSearch): ?> data-pouch-status-count="<?php echo h($statusOption); ?>"<?php endif; ?>><?php echo intval($filteredStatusBreakdown[$statusOption] ?? 0); ?></div>
                        <small>Total visible: <?php echo intval($statusBreakdown[$statusOption] ?? 0); ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </details>

    <?php if ($stockReferenceSearch): ?>
    <div id="pouchReferenceIndex" hidden data-ready="<?php echo $pouchSearchReady ? '1' : '0'; ?>" data-index="<?php echo h(json_encode($pouchSearchIndex, JSON_INVALID_UTF8_SUBSTITUTE)); ?>"></div>
    <div class="pouch-reference-search" id="pouchReferenceSearch">
        <label for="pouchReferenceQuery">Search reference or pouch</label>
        <div class="pouch-reference-control">
            <span class="pouch-reference-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></span>
            <input id="pouchReferenceQuery" type="search" name="pouch_search" form="pouchAdvancedFilters" value="<?php echo h($pouchSearch); ?>" placeholder="124285, REF#124285, or pouch code" autocomplete="off" aria-describedby="pouchReferenceResult" data-live-preserve>
            <button class="pouch-reference-clear" type="button" id="pouchReferenceClear" aria-label="Clear search">×</button>
        </div>
        <p class="hint" id="pouchReferenceResult" role="status" aria-live="polite" aria-atomic="true"></p>
        <button type="button" class="btn btn-light" id="pouchReferenceRetry" hidden>Retry search</button>
        <noscript><p class="hint">Enable JavaScript to search references automatically.</p></noscript>
    </div>
    <?php endif; ?>

    <?php
    function renderPouchListTable($conn, $rows, $emptyMessage) {
        global $stockReferenceSearch;
        $managerOversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
        if ($managerOversight) {
            ?>
            <div class="manager-pouch-wrap">
            <table class="manager-pouch-table">
                <thead><tr><th>Pouch</th><th>Status</th><th>Route</th><th>Courier</th><th>Items</th><th>Updated</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $p): ?>
                        <?php $destination = trim((string)($p["target_branch"] ?? "")); if ($destination === "") $destination = trim((string)($p["current_branch"] ?? "")); $courierLabel = pouchCourierLabel($p["delivery_courier"] ?? ""); ?>
                        <tr>
                            <td data-label="Pouch"><b class="manager-pouch-code"><?php echo h($p["pouch_code"]); ?></b></td>
                            <td data-label="Status"><span class="pill <?php echo statusClass($p["status"]); ?>"><?php echo h(pouchStatusLabel($p["status"])); ?></span></td>
                            <td data-label="Route"><div class="manager-route"><b><?php echo h(($p["source_branch"] ?? "") ?: "-"); ?></b><span>→</span><b><?php echo h($destination ?: "-"); ?></b></div><?php if (!empty($p["current_branch"]) && $p["current_branch"] !== $destination): ?><small>Current: <?php echo h($p["current_branch"]); ?></small><?php endif; ?></td>
                            <td data-label="Courier"><?php if ($courierLabel !== ""): ?><span class="courier-badge"><?php echo h($courierLabel); ?></span><?php if (!empty($p["delivery_courier_name"])): ?><small class="courier-name"><?php echo h($p["delivery_courier_name"]); ?></small><?php endif; ?><?php else: ?><span class="muted-dash">-</span><?php endif; ?></td>
                            <td data-label="Items"><b><?php echo intval($p["item_count"]); ?></b></td>
                            <td data-label="Updated"><span class="manager-updated"><?php echo h(substr((string)($p["updated_at"] ?? "-"), 0, 16)); ?></span></td>
                            <td data-label="Action" class="action-cell"><button type="button" class="btn btn-primary" onclick="openPouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">View</button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?><tr><td colspan="7" class="empty"><?php echo h($emptyMessage); ?></td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
            <?php
            return;
        }
        ?>
        <table class="pouch-list-table">
            <thead>
                <tr>
                    <th class="code-cell">Pouch Code</th>
                    <th>Status</th>
                    <th>Source</th>
                    <th>Current</th>
                    <th>Target</th>
                    <th>Courier</th>
                    <th>Items</th>
                    <th>Updated</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $p): ?>
                        <tr<?php if ($stockReferenceSearch): ?> data-pouch-row="<?php echo intval($p['id']); ?>"<?php endif; ?>>
                            <td class="code-cell"><b><?php echo h($p["pouch_code"]); ?></b></td>
                            <td><span class="pill <?php echo statusClass($p["status"]); ?>"><?php echo h(pouchStatusLabel($p["status"])); ?></span></td>
                            <td><?php echo h($p["source_branch"] ?: "-"); ?></td>
                            <td><?php echo h($p["current_branch"] ?: "-"); ?></td>
                            <td><?php echo h($p["target_branch"] ?: "-"); ?></td>
                            <td>
                                <?php $courierLabel = pouchCourierLabel($p["delivery_courier"] ?? ""); ?>
                                <?php if ($courierLabel !== ""): ?>
                                    <span class="courier-badge"><?php echo h($courierLabel); ?></span>
                                    <?php if (!empty($p["delivery_courier_name"])): ?><small class="courier-name"><?php echo h($p["delivery_courier_name"]); ?></small><?php endif; ?>
                                <?php else: ?>
                                    <span class="muted-dash">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo intval($p["item_count"]); ?></td>
                            <td><?php echo h($p["updated_at"]); ?></td>
                            <td class="action-cell">
                                <div class="actions">
                                    <button type="button" class="btn btn-primary" onclick="openPouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">
                                        View Details
                                    </button>

                                    <?php if (canSendToSm($p)): ?>
                                        <form method="POST" class="inline-form courier-source-form" id="sendPouchForm<?php echo intval($p["id"]); ?>">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="send_to_sm">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <input type="hidden" name="delivery_courier" value="">
                                            <input type="hidden" name="delivery_courier_name" value="">
                                            <button type="button" class="btn btn-warning" onclick="openCourierModal('sendPouchForm<?php echo intval($p["id"]); ?>', 'SM')">Dispatch to SM</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (canCancelPouch($p)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Cancel this draft pouch? Branch users can cancel only, not delete.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="cancel_pouch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <button type="submit" class="btn btn-danger">Cancel</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (canReceiveToSm($p)): ?>
                                        <button type="button" class="btn btn-success" onclick="openPouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">
                                            Receive to SM
                                        </button>
                                    <?php endif; ?>

                                    <?php if (canDeletePouch($p) && $p["status"] !== "ARCHIVED"): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this SM-created pouch permanently? This may also remove its receipt/ID verification record if already received.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_pouch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <button type="submit" class="btn btn-danger">Delete</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (canArchivePouch($p)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Archive this pouch? It will be hidden from normal views but can be restored.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="archive_pouch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <button type="submit" class="btn btn-light">Archive</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty"><?php echo h($emptyMessage); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    function renderPouchDetailModals($conn, $rows, $branches) {
        foreach ($rows as $p): ?>
            <div class="pouch-detail-modal" id="pouchDetails<?php echo intval($p["id"]); ?>">
                <div class="pouch-detail-dialog">
                    <div class="pouch-detail-header">
                        <div>
                            <h2><?php echo h($p["pouch_code"]); ?></h2>
                            <p>Full pouch details, items, receipt information, and allowed actions.</p>
                        </div>
                        <button type="button" class="modal-close" onclick="closePouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">×</button>
                    </div>

                    <div class="pouch-detail-body">
                        <div class="detail-grid">
                            <div class="detail-field"><div class="detail-label">Status</div><div class="detail-value"><span class="pill <?php echo statusClass($p["status"]); ?>"><?php echo h(pouchStatusLabel($p["status"])); ?></span></div></div>
                            <div class="detail-field"><div class="detail-label">Source</div><div class="detail-value"><?php echo h($p["source_branch"] ?: "-"); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Current</div><div class="detail-value"><?php echo h($p["current_branch"] ?: "-"); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Target</div><div class="detail-value"><?php echo h($p["target_branch"] ?: "-"); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Delivery Courier</div><div class="detail-value">
                                <?php $detailCourierLabel = pouchCourierLabel($p["delivery_courier"] ?? ""); ?>
                                <?php echo h($detailCourierLabel !== "" ? $detailCourierLabel : "-"); ?>
                                <?php if (!empty($p["delivery_courier_name"])): ?><div class="detail-subvalue"><?php echo h($p["delivery_courier_name"]); ?></div><?php endif; ?>
                            </div></div>
                            <div class="detail-field"><div class="detail-label">Items</div><div class="detail-value"><?php echo intval($p["item_count"]); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Created</div><div class="detail-value"><?php echo h($p["created_at"]); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Updated</div><div class="detail-value"><?php echo h($p["updated_at"]); ?></div></div>
                            <div class="detail-field"><div class="detail-label">Pouch ID</div><div class="detail-value">#<?php echo intval($p["id"]); ?></div></div>
                        </div>

                        <h3 class="detail-section-title">Receiving Proof</h3>
                        <?php $receiptRows = getPouchReceipts($conn, intval($p["id"])); ?>
                        <?php if ($receiptRows && mysqli_num_rows($receiptRows) > 0): ?>
                            <div class="receipt-proof-list">
                                <?php while ($receipt = mysqli_fetch_assoc($receiptRows)): ?>
                                    <div class="receipt-proof-card">
                                        <div class="receipt-proof-info">
                                            <div class="receipt-proof-top">
                                                <span class="receipt-proof-no"><?php echo h($receipt["receipt_no"] ?: "No Receipt No."); ?></span>
                                                <span class="pill blue"><?php echo h($receipt["receive_mode"] ?: "Received"); ?></span>
                                            </div>

                                            <div class="receipt-proof-grid">
                                                <div>
                                                    <div class="receipt-label">Received By</div>
                                                    <div class="receipt-value"><?php echo h($receipt["receiver_name"] ?: "-"); ?></div>
                                                </div>
                                                <div>
                                                    <div class="receipt-label">Receiver Branch</div>
                                                    <div class="receipt-value"><?php echo h($receipt["receiver_branch"] ?: "-"); ?></div>
                                                </div>
                                                <div>
                                                    <div class="receipt-label">Receiver Role</div>
                                                    <div class="receipt-value"><?php echo h($receipt["receiver_role"] ?: "-"); ?></div>
                                                </div>
                                                <div>
                                                    <div class="receipt-label">Received Date / Time</div>
                                                    <div class="receipt-value"><?php echo h(($receipt["received_date"] ?: $receipt["received_at"] ?: "-") . " " . ($receipt["received_time"] ?: "")); ?></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="receipt-signature-box">
                                            <div class="receipt-label">Receiver ID Number</div>
                                            <div class="receipt-value"><?php echo h($receipt["verification_code"] ?: "-"); ?></div>
                                            <?php if (empty($receipt["verification_code"]) && !empty($receipt["signature_data_url"]) && strpos($receipt["signature_data_url"], "data:image") === 0): ?>
                                                <div class="receipt-label" style="margin-top:10px;">Legacy Signature Proof</div>
                                                <div class="signature-frame">
                                                    <img src="<?php echo h($receipt["signature_data_url"]); ?>" alt="Receiver signature">
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <p class="hint">No receiving record yet. Receiver name and ID number will appear here after SM or Branch receives this pouch.</p>
                        <?php endif; ?>

                        <?php $linkedStockRequests = intval($p["request_linked"] ?? 0) === 1 ? getPouchLinkedStockRequests($conn, intval($p["id"])) : []; ?>
                        <?php $linkedBarcodeRequests = intval($p["request_linked"] ?? 0) === 1 ? getPouchLinkedBarcodeRequests($conn, intval($p["id"])) : []; ?>
                        <?php if ($linkedStockRequests || $linkedBarcodeRequests): ?>
                            <section class="draft-workflow-section">
                                <div class="draft-section-heading">
                                    <div><h3 class="detail-section-title">Linked Requests</h3><p class="draft-section-copy">Stock and Barcode Requests included in this same-Branch draft.</p></div>
                                </div>
                                <div class="linked-request-list">
                                    <?php foreach ($linkedStockRequests as $linkedRequest): ?>
                                        <a class="linked-request-card" href="stock_requests.php?mode=branch&request_id=<?php echo intval($linkedRequest["id"]); ?>">
                                            <span class="linked-request-number"><?php echo h($linkedRequest["request_no"]); ?></span>
                                            <span class="linked-request-status">Stock Request • <?php echo h(function_exists('stockreq_fulfillment_label') ? stockreq_fulfillment_label($linkedRequest['fulfillment_status'] ?? '') : 'Fulfillment'); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                    <?php foreach ($linkedBarcodeRequests as $linkedRequest): ?>
                                        <a class="linked-request-card" href="stock_requests.php?mode=barcode&barcode_id=<?php echo intval($linkedRequest["id"]); ?>">
                                            <span class="linked-request-number"><?php echo h($linkedRequest["request_no"]); ?></span>
                                            <span class="linked-request-status">Barcode Request • <?php echo h($linkedRequest['barcode_for_label']); ?> • <?php echo intval($linkedRequest['prepared_qty'] ?? 0); ?> pcs</span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <p class="draft-inline-note">This pouch is assigned to <?php echo h($p["target_branch"]); ?>. Only requests for the same branch can be added. Barcode Requests do not affect inventory.</p>
                            </section>
                        <?php endif; ?>

                        <section class="draft-workflow-section">
                            <div class="draft-section-heading">
                                <div><h3 class="detail-section-title">Pouch Items</h3><p class="draft-section-copy">Items currently included in this draft.</p></div>
                            </div>
                            <?php $detailItems = getPouchContents($conn, intval($p["id"])); ?>
                            <?php if (count($detailItems) > 0): ?>
                                <div class="pouch-item-list">
                                    <?php foreach ($detailItems as $item): ?>
                                        <?php $sourceKind=(string)($item["content_source"] ?? "ADDITIONAL");$isAdditional=$sourceKind==="ADDITIONAL";$isBarcode=$sourceKind==="BARCODE_REQUEST"||$sourceKind==="CERTIFICATE_REQUEST"; ?>
                                        <div class="pouch-item-row">
                                            <div class="pouch-item-main">
                                                <strong><?php echo h($item["display_item_name"] ?? "Item"); ?></strong>
                                                <?php if (trim((string)($item["display_description"] ?? "")) !== ""): ?><span class="pouch-item-description"><?php echo h($item["display_description"]); ?></span><?php endif; ?>
                                            </div>
                                            <div class="pouch-item-source">
                                                <span>Source</span>
                                                <?php if ($isAdditional): ?>
                                                    <strong>Additional Item</strong>
                                                    <?php if (trim((string)($item["added_by_name"] ?? "")) !== ""): ?><small>Added by <?php echo h($item["added_by_name"]); ?></small><?php endif; ?>
                                                    <?php if (!empty($item["created_at"])): ?><small><?php echo h(date("M j, Y • g:i A", strtotime((string)$item["created_at"]))); ?></small><?php endif; ?>
                                                <?php elseif ($isBarcode): ?>
                                                    <strong><?php echo $sourceKind==="CERTIFICATE_REQUEST" ? "Certificate Request" : "Barcode Request"; ?></strong>
                                                    <?php if (!empty($item["linked_request_no"])): ?><small><?php echo h($item["linked_request_no"]); ?> • Non-inventory</small><?php endif; ?>
                                                <?php else: ?>
                                                    <strong>Stock Request</strong>
                                                    <?php if (!empty($item["linked_request_no"])): ?><small><?php echo h($item["linked_request_no"]); ?></small><?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="pouch-item-metric">
                                                <span><?php echo $isAdditional ? "Quantity" : ($isBarcode ? "Prepared" : "Released"); ?></span>
                                                <strong><?php echo h($item["display_release"] ?? "—"); ?></strong>
                                                <?php if (!$isAdditional && trim((string)($item["display_requested"] ?? "")) !== ""): ?><small>Requested: <?php echo h($item["display_requested"]); ?></small><?php endif; ?>
                                            </div>
                                            <div class="pouch-item-attachment">
                                                <span>Attachment</span>
                                                <?php if (!empty($item["attachment_path"])): ?>
                                                    <a href="<?php echo h($item["attachment_path"]); ?>" target="_blank" class="attachment-link"><?php echo h($item["attachment_name"] ?: "View Attachment"); ?></a>
                                                <?php else: ?><strong>—</strong><?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="hint">No items have been added yet.</p>
                            <?php endif; ?>
                        </section>

                        <?php if (canAddItem($p)): ?>
                            <section class="draft-workflow-section">
                                <div class="draft-section-heading">
                                    <div>
                                        <h3 class="detail-section-title"><?php echo intval($p["request_linked"] ?? 0)===1 ? "Additional Items" : "Add Items"; ?></h3>
                                        <?php if (intval($p["request_linked"] ?? 0)===1): ?><p class="draft-section-copy">Add other items going to the same branch while the pouch is still in Draft.</p><?php endif; ?>
                                    </div>
                                </div>
                                <div class="add-item-box draft-additional-box">
                                    <form method="POST" enctype="multipart/form-data" onsubmit="return validateMultiItemForm(this);">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="add_items_bulk">
                                        <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                        <input type="hidden" name="save_token" value="<?php echo h(bin2hex(random_bytes(16))); ?>">

                                        <div class="multi-item-list" id="bulkItems<?php echo intval($p["id"]); ?>">
                                            <div class="multi-item-row">
                                                <div class="form-group"><label>Item</label><input type="text" name="item_code[]" placeholder="Item name"></div>
                                                <div class="form-group"><label>Description</label><input type="text" name="category[]" placeholder="Description or remarks"></div>
                                                <div class="form-group"><label>Attachment</label><input type="file" name="attachment[]" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div>
                                                <div class="form-group"><label>Quantity</label><input type="number" name="quantity[]" placeholder="Optional" min="0" step="0.01"></div>
                                                <button type="button" class="btn btn-light additional-remove" onclick="clearOrRemoveItemRow(this)">Remove</button>
                                            </div>
                                        </div>

                                        <div class="additional-actions">
                                            <button type="button" class="btn btn-light" onclick="addItemRow('bulkItems<?php echo intval($p["id"]); ?>', 'item_code[]', 'category[]', 'attachment[]', 'quantity[]')">Add Another Item</button>
                                            <button type="submit" class="btn btn-primary save-additional-items-btn" data-saving-label="Saving..."><?php echo intval($p["request_linked"] ?? 0)===1 ? "Save Additional Items" : "Save Items"; ?></button>
                                        </div>
                                    </form>
                                </div>
                            </section>
                        <?php endif; ?>

                        <?php if (canDispatchRequestLinkedPouch($p)): ?>
                            <section class="draft-workflow-section delivery-section">
                                <div class="draft-section-heading"><div><h3 class="detail-section-title">Delivery Details</h3><p class="draft-section-copy">Review the destination before dispatch.</p></div></div>
                                <div class="delivery-details-grid">
                                    <div class="delivery-destination">
                                        <span class="delivery-label">Destination Branch</span>
                                        <strong><?php echo h($p["target_branch"]); ?></strong>
                                        <small>Set automatically from the original request.</small>
                                    </div>
                                    <form method="POST" class="courier-source-form delivery-action" id="dispatchRequestPouchForm<?php echo intval($p["id"]); ?>">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="dispatch_request_pouch">
                                        <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                        <input type="hidden" name="delivery_courier" value="">
                                        <input type="hidden" name="delivery_courier_name" value="">
                                        <button type="button" class="btn btn-warning dispatch-pouch-btn" onclick="openCourierModal('dispatchRequestPouchForm<?php echo intval($p["id"]); ?>','<?php echo h($p["target_branch"]); ?>')">Dispatch Pouch</button>
                                    </form>
                                </div>
                            </section>
                        <?php endif; ?>

                        <?php if (canAssignToBranch($p)): ?>
                            <h3 class="detail-section-title">Assign to Branch</h3>
                            <div class="assign-box">
                                <form method="POST" class="courier-source-form" id="assignPouchForm<?php echo intval($p["id"]); ?>">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="assign_to_branch">
                                    <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                    <input type="hidden" name="delivery_courier" value="">
                                    <input type="hidden" name="delivery_courier_name" value="">
                                    <div class="assign-grid">
                                        <div class="form-group">
                                            <label>Assign to Branch</label>
                                            <select name="target_branch" required>
                                                <option value="">Select Branch</option>
                                                <?php foreach ($branches as $b): ?>
                                                    <option value="<?php echo h($b); ?>"><?php echo h($b); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div><button type="button" class="btn btn-warning" onclick="openAssignCourierModal('assignPouchForm<?php echo intval($p["id"]); ?>')">Assign to Branch</button></div>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if (canReceiveToSm($p)): ?>
                            <h3 class="detail-section-title">Receive to SM</h3>
                            <div class="receive-box">
                                <form method="POST" class="receive-form" onsubmit="return confirmReceivePouch(this);">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="receive_to_sm">
                                    <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                    <div class="receive-grid">
                                        <div class="form-group">
                                            <label>Receiver Name</label>
                                            <input type="text" name="receiver_name" value="<?php echo h($_SESSION["full_name"] ?? ""); ?>" placeholder="Enter receiver name" required>
                                        </div>

                                        <div class="form-group">
                                            <label>Receiver ID Number</label>
                                            <input type="text" name="receiver_id_number" placeholder="Enter ID number" maxlength="150" required>
                                        </div>

                                        <div class="signature-actions">
                                            <button type="submit" class="btn btn-success">Receive to SM</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if (canDeletePouch($p) && $p["status"] !== "ARCHIVED"): ?>
                            <div class="detail-actions-row" style="justify-content:flex-start;">
                                <form method="POST" class="inline-form" onsubmit="return confirm('Delete this SM-created pouch permanently? This may also remove its receipt/ID verification record if already received.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete_pouch">
                                    <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                    <button type="submit" class="btn btn-danger">Delete SM Pouch</button>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if (!canAddItem($p) && !canAssignToBranch($p) && !canReceiveToBranch($p) && !canArchivePouch($p) && !canDeletePouch($p)): ?>
                            <p class="hint">View only. No item editing allowed for this status.</p>
                        <?php endif; ?>

                        <div class="detail-actions-row">
                            <button type="button" class="btn btn-light" onclick="closePouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">Close</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach;
    }
    ?>

    <div class="tab-bar">
        <button type="button" class="tab-btn active" data-tab-target="all">
            <?php echo h($primaryTabLabel); ?> <span class="badge-muted"><?php echo count($primaryPouches); ?></span>
        </button>
        <button type="button" class="tab-btn" data-tab-target="secondary">
            <?php echo h($secondaryTabLabel); ?> <span class="badge-muted"><?php echo count($secondaryPouches); ?></span>
        </button>
        <?php if ($role === "RETAIL"): ?>
            <button type="button" class="tab-btn" data-tab-target="branch">
                For Branch Receive
                <?php if (count($forBranchReceiveAll) > 0): ?>
                    <span class="tab-badge"><?php echo count($forBranchReceiveAll); ?></span>
                <?php else: ?>
                    <span class="badge-muted">0</span>
                <?php endif; ?>
            </button>
        <?php endif; ?>
        <?php if (pouchIsStockTeam()): ?>
            <button type="button" class="tab-btn" data-tab-target="incoming">
                Incoming to SM
                <?php if (count($incomingToSmAll) > 0): ?>
                    <span class="tab-badge"><?php echo count($incomingToSmAll); ?></span>
                <?php else: ?>
                    <span class="badge-muted">0</span>
                <?php endif; ?>
            </button>
        <?php endif; ?>
        <button type="button" class="tab-btn" data-tab-target="archived">
            Archived <span class="badge-muted"><?php echo count($filteredArchivedPouches); ?></span>
        </button>
        <button type="button" class="tab-btn" data-tab-target="history">
            Pouch History <span class="badge-muted"><?php echo count($historyLogs); ?></span>
        </button>
    </div>

    <?php if ($role === "RETAIL"): ?>
        <div class="card tab-section" id="tab-branch" data-tab="branch">
            <h2>For Branch Receive</h2>
            <p class="hint">Pouches assigned by SM to your branch will appear here. Receiver name and ID number are required.</p>

            <table>
                <thead>
                    <tr>
                        <th class="code-cell">Pouch Code</th>
                        <th>Source</th>
                        <th>Status</th>
                        <th>Items</th>
                        <th>Updated</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($forBranchReceive) > 0): ?>
                        <?php foreach ($forBranchReceive as $p): ?>
                            <tr>
                                <td class="code-cell"><b><?php echo h($p["pouch_code"]); ?></b></td>
                                <td><?php echo h($p["source_branch"]); ?></td>
                                <td><span class="pill <?php echo statusClass($p["status"]); ?>"><?php echo h(pouchStatusLabel($p["status"])); ?></span></td>
                                <td><?php echo intval($p["item_count"]); ?></td>
                                <td><?php echo h($p["updated_at"]); ?></td>
                                <td class="action-cell"><div class="actions"><button type="button" class="btn btn-primary" onclick="openPouchDetails('pouchDetails<?php echo intval($p["id"]); ?>')">View Details</button></div></td>
                            </tr>
                            <tr>
                                <td colspan="6">
                                    <div class="receive-box">
                                        <?php $receiveContents = getPouchContents($conn, intval($p["id"])); ?>
                                        <div class="receive-contents">
                                            <div class="receive-contents-head"><strong>Pouch Items</strong><span><?php echo count($receiveContents); ?> item<?php echo count($receiveContents)===1?'':'s'; ?></span></div>
                                            <?php foreach ($receiveContents as $receiveItem): ?>
                                                <div class="receive-content-row">
                                                    <div>
                                                        <strong><?php echo h($receiveItem["display_item_name"] ?? "Item"); ?></strong>
                                                        <small><?php $rvSource=(string)($receiveItem["content_source"]??""); if($rvSource==="ADDITIONAL"): ?>Additional Item<?php elseif($rvSource==="BARCODE_REQUEST"||$rvSource==="CERTIFICATE_REQUEST"): ?><?php echo $rvSource==="CERTIFICATE_REQUEST"?"Certificate Request":"Barcode Request"; ?><?php if (!empty($receiveItem["linked_request_no"])): ?> • <?php echo h($receiveItem["linked_request_no"]); ?><?php endif; ?><?php else: ?>Stock Request<?php if (!empty($receiveItem["linked_request_no"])): ?> • <?php echo h($receiveItem["linked_request_no"]); ?><?php endif; ?><?php endif; ?></small>
                                                        <?php if (trim((string)($receiveItem["display_description"] ?? "")) !== ""): ?><small>Description: <?php echo h($receiveItem["display_description"]); ?></small><?php endif; ?>
                                                        <?php if (($receiveItem["content_source"] ?? "") === "ADDITIONAL" && trim((string)($receiveItem["added_by_name"] ?? "")) !== ""): ?><small>Added by <?php echo h($receiveItem["added_by_name"]); ?></small><?php endif; ?>
                                                        <?php if (!empty($receiveItem["attachment_path"])): ?><small><a class="attachment-link" href="<?php echo h($receiveItem["attachment_path"]); ?>" target="_blank"><?php echo h($receiveItem["attachment_name"] ?: "View Attachment"); ?></a></small><?php endif; ?>
                                                    </div>
                                                    <span><?php echo h($receiveItem["display_release"] ?? "—"); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <form method="POST" class="receive-form" onsubmit="return confirmReceivePouch(this);">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="receive_to_branch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <div class="receive-grid">
                                                <div class="form-group">
                                                    <label>Receiver Name</label>
                                                    <input type="text" name="receiver_name" placeholder="Enter receiver name" required>
                                                </div>

                                                <div class="form-group">
                                                    <label>Receiver ID Number</label>
                                                    <input type="text" name="receiver_id_number" placeholder="Enter ID number" maxlength="150" required>
                                                </div>

                                                <div class="signature-actions">
                                                    <button type="submit" class="btn btn-success">Receive Pouch</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="empty">No pouches for branch receive.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if (pouchIsStockTeam()): ?>
        <div class="card tab-section" id="tab-incoming" data-tab="incoming">
            <h2>Incoming Pouches from Retail</h2>
            <p class="hint">This shows branch-created pouches waiting for SM to receive.</p>
            <?php renderPouchListTable($conn, $incomingToSm, "No incoming pouches."); ?>
        </div>
    <?php endif; ?>

    <div class="card tab-section active-tab" id="tab-all" data-tab="all">
        <h2><?php echo h($primaryTabLabel); ?></h2>
        <p class="hint"><?php echo h($primaryHint); ?></p>
        <?php renderPouchListTable($conn, $primaryPouches, "No records found under " . strtolower($primaryTabLabel) . "."); ?>
    </div>

    <div class="card tab-section" id="tab-secondary" data-tab="secondary">
        <h2><?php echo h($secondaryTabLabel); ?></h2>
        <p class="hint"><?php echo h($secondaryHint); ?></p>

        <?php if (pouchIsStockTeam()): ?>
            <div class="branch-filter-bar">
                <button type="button" class="branch-filter-btn active" data-branch-target="ALL">
                    All Branches <span class="badge-muted"><?php echo intval($branchGroupTotal); ?></span>
                </button>

                <?php foreach ($branchPouchGroups as $groupName => $groupRows): ?>
                    <?php if (!$stockReferenceSearch && $groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                    <button type="button" class="branch-filter-btn" data-branch-target="<?php echo h($groupName); ?>">
                        <?php echo h($groupName); ?> <span class="badge-muted"><?php echo count($groupRows); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="branch-group-section active" data-branch-group="ALL">
                <div class="branch-group-head">
                    <div>
                        <h3>All Branch Pouches</h3>
                        <p>Combined branch-related pouch records from all branches.</p>
                    </div>
                    <span class="pill blue"><?php echo intval($branchGroupTotal); ?> record(s)</span>
                </div>
                <?php renderPouchListTable($conn, $secondaryPouches, "No branch-related pouch records found."); ?>
            </div>

            <?php foreach ($branchPouchGroups as $groupName => $groupRows): ?>
                <?php if (!$stockReferenceSearch && $groupName === "OTHERS" && count($groupRows) === 0) continue; ?>
                <div class="branch-group-section" data-branch-group="<?php echo h($groupName); ?>">
                    <div class="branch-group-head">
                        <div>
                            <h3><?php echo h($groupName); ?> Pouches</h3>
                            <p>Pouches connected to <?php echo h($groupName); ?> only.</p>
                        </div>
                        <span class="pill blue"><?php echo count($groupRows); ?> record(s)</span>
                    </div>
                    <?php renderPouchListTable($conn, $groupRows, "No pouch records found for " . $groupName . "."); ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <?php renderPouchListTable($conn, $secondaryPouches, "No " . strtolower($secondaryTabLabel) . " records found."); ?>
        <?php endif; ?>
    </div>

    <?php renderPouchDetailModals($conn, $modalPouches, $branches); ?>

    <div class="card tab-section" id="tab-archived" data-tab="archived">
        <h2>Archived Pouches</h2>
        <p class="hint">
            Archived records are hidden from normal pouch views. Restore when needed. Permanent delete is Admin only.
        </p>

        <table>
            <thead>
                <tr>
                    <th class="code-cell">Pouch Code</th>
                    <th>Status</th>
                    <th>Previous Status</th>
                    <th>Source</th>
                    <th>Current</th>
                    <th>Target</th>
                    <th>Archived At</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($filteredArchivedPouches) > 0): ?>
                    <?php foreach ($filteredArchivedPouches as $p): ?>
                        <tr<?php if ($stockReferenceSearch): ?> data-pouch-row="<?php echo intval($p['id']); ?>"<?php endif; ?>>
                            <td class="code-cell"><b><?php echo h($p["pouch_code"]); ?></b></td>
                            <td><span class="pill <?php echo statusClass($p["status"]); ?>"><?php echo h(pouchStatusLabel($p["status"])); ?></span></td>
                            <td><?php echo h(!empty($p["archived_status"]) ? pouchStatusLabel($p["archived_status"]) : "-"); ?></td>
                            <td><?php echo h($p["source_branch"]); ?></td>
                            <td><?php echo h($p["current_branch"]); ?></td>
                            <td><?php echo h($p["target_branch"]); ?></td>
                            <td><?php echo h($p["archived_at"] ?: "-"); ?></td>
                            <td class="action-cell">
                                <div class="actions">
                                    <?php if (canRestorePouch($p)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Restore this pouch to its previous status?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="restore_pouch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <button type="submit" class="btn btn-success">Restore</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (canDeletePouch($p)): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Permanent delete? This will remove pouch, items, and receipts. This cannot be undone.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_pouch">
                                            <input type="hidden" name="pouch_id" value="<?php echo intval($p["id"]); ?>">
                                            <button type="submit" class="btn btn-danger">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty">No archived pouches found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card tab-section" id="tab-history" data-tab="history">
        <h2>Pouch History</h2>
        <p class="hint">
            Shows important pouch movements only: create, send, receive, assign, cancel, archive, restore, and delete. Item-add logs are intentionally hidden here to keep history clean.
        </p>

        <table class="history-table">
            <thead>
                <tr>
                    <th>Date / Time</th>
                    <th>Action</th>
                    <th class="code-cell">Pouch Code</th>
                    <th>User</th>
                    <th>Role</th>
                    <th>Branch</th>
                    <th>Details</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($historyLogs) > 0): ?>
                    <?php foreach ($historyLogs as $log): ?>
                        <tr>
                            <td><?php echo h($log["created_at"]); ?></td>
                            <td>
                                <span class="history-action">
                                    <?php echo h($log["action"]); ?>
                                </span>
                            </td>
                            <td class="code-cell"><b><?php echo h($log["reference_code"]); ?></b></td>
                            <td><?php echo h($log["user_email"]); ?></td>
                            <td><?php echo h($log["role"]); ?></td>
                            <td><?php echo h($log["branch"]); ?></td>
                            <td>
                                <div class="history-details">
                                    <?php echo h($log["details"]); ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty">No pouch history found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
function activatePouchTab(tabName) {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.rememberTab(tabName);
    }
    document.querySelectorAll(".tab-section").forEach(function (section) {
        section.classList.toggle("active-tab", section.dataset.tab === tabName);
    });

    document.querySelectorAll(".tab-btn").forEach(function (button) {
        button.classList.toggle("active", button.dataset.tabTarget === tabName);
    });

    setTimeout(function () {
        const activeSection = document.querySelector('.tab-section[data-tab="' + tabName + '"]');
        refreshSignaturePads(activeSection || document);
    }, 80);
}

function activateBranchGroup(groupName) {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.rememberBranch(groupName);
    }
    document.querySelectorAll(".branch-group-section").forEach(function (section) {
        section.classList.toggle("active", section.dataset.branchGroup === groupName);
    });

    document.querySelectorAll(".branch-filter-btn").forEach(function (button) {
        button.classList.toggle("active", button.dataset.branchTarget === groupName);
    });
}

function setupBranchGroups() {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.restoreBranch();
        return;
    }
    document.querySelectorAll(".branch-filter-btn").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            activateBranchGroup(button.dataset.branchTarget);
        });
    });

    if (document.querySelector('.branch-group-section[data-branch-group="ALL"]')) {
        activateBranchGroup("ALL");
    }
}

function setupPouchTabs() {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.restoreTab();
        return;
    }
    document.querySelectorAll(".tab-btn").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            activatePouchTab(button.dataset.tabTarget);
        });
    });

    const hash = window.location.hash.replace("#", "");
    if (hash && document.querySelector('.tab-section[data-tab="' + hash + '"]')) {
        activatePouchTab(hash);
    } else {
        activatePouchTab("all");
    }
}

function refreshSignaturePads(scope) {
    const root = scope || document;
    root.querySelectorAll(".signature-pad").forEach(function (canvas) {
        if (typeof canvas._resizeSignaturePad === "function" && canvas.dataset.hasInk !== "1") {
            canvas._resizeSignaturePad();
        }
    });
}

function setupSignaturePad(canvas) {
    if (!canvas || canvas.dataset.liveBound === "1") return;
    canvas.dataset.liveBound = "1";
    const ctx = canvas.getContext("2d");
    let drawing = false;

    function resizeCanvas() {
        const rect = canvas.getBoundingClientRect();
        const parentWidth = canvas.parentElement ? canvas.parentElement.clientWidth : 0;
        const cssWidth = rect.width || parentWidth || 620;
        const cssHeight = rect.height || 180;
        const ratio = window.devicePixelRatio || 1;

        canvas.width = Math.max(320, cssWidth) * ratio;
        canvas.height = Math.max(160, cssHeight) * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.lineWidth = 2;
        ctx.lineCap = "round";
        ctx.strokeStyle = "#111827";
        canvas.dataset.ready = "1";
    }

    canvas._resizeSignaturePad = resizeCanvas;

    function getPoint(event) {
        const rect = canvas.getBoundingClientRect();
        const touch = event.touches && event.touches[0] ? event.touches[0] : event;
        return {
            x: touch.clientX - rect.left,
            y: touch.clientY - rect.top
        };
    }

    function start(event) {
        event.preventDefault();

        if (canvas.dataset.ready !== "1") {
            resizeCanvas();
        }

        drawing = true;
        const point = getPoint(event);
        ctx.beginPath();
        ctx.moveTo(point.x, point.y);
        canvas.dataset.hasInk = "1";
    }

    function move(event) {
        if (!drawing) return;
        event.preventDefault();
        const point = getPoint(event);
        ctx.lineTo(point.x, point.y);
        ctx.stroke();
        canvas.dataset.hasInk = "1";
    }

    function end(event) {
        if (event) event.preventDefault();
        drawing = false;
    }

    resizeCanvas();

    canvas.addEventListener("mousedown", start);
    canvas.addEventListener("mousemove", move);
    window.addEventListener("mouseup", end);

    canvas.addEventListener("touchstart", start, { passive: false });
    canvas.addEventListener("touchmove", move, { passive: false });
    canvas.addEventListener("touchend", end, { passive: false });

    const form = canvas.closest("form");
    const clearBtn = form ? form.querySelector(".clear-signature") : null;

    if (clearBtn) {
        clearBtn.addEventListener("click", function () {
            resizeCanvas();
            canvas.dataset.hasInk = "";
        });
    }
}

function confirmReceivePouch(form) {
    const receiverName = form.querySelector('[name="receiver_name"]');
    const receiverId = form.querySelector('[name="receiver_id_number"]');

    if (!receiverName || receiverName.value.trim() === "") {
        alert("Receiver name is required.");
        return false;
    }

    if (!receiverId || receiverId.value.trim() === "") {
        alert("Receiver ID Number is required.");
        return false;
    }

    return confirm("Receive this pouch and mark it as COMPLETED?");
}

function prepareSignatureSubmit(form) {
    const canvas = form.querySelector(".signature-pad");
    const hidden = form.querySelector(".signature-data");

    if (!canvas || !hidden) {
        alert("Signature pad not found.");
        return false;
    }

    if (typeof canvas._resizeSignaturePad === "function" && canvas.dataset.hasInk !== "1") {
        canvas._resizeSignaturePad();
    }

    if (canvas.dataset.hasInk !== "1") {
        alert("Signature is required.");
        return false;
    }

    hidden.value = canvas.toDataURL("image/png");
    return confirm("Receive this pouch and mark it as COMPLETED?");
}

function openCreatePouchModal() {
    const modal = document.getElementById("createPouchModal");
    if (!modal) return;
    modal.classList.add("open");
    document.body.style.overflow = "hidden";
}

function closeCreatePouchModal() {
    const modal = document.getElementById("createPouchModal");
    if (!modal) return;
    modal.classList.remove("open");
    document.body.style.overflow = "";
}

function addItemRow(containerId, codeName, categoryName, attachmentName, quantityName) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const row = document.createElement("div");
    row.className = "multi-item-row";
    row.innerHTML = `
        <div class="form-group">
            <label>Item</label>
            <input type="text" name="${codeName}" placeholder="Item name">
        </div>
        <div class="form-group">
            <label>Description</label>
            <input type="text" name="${categoryName}" placeholder="Description or remarks">
        </div>
        <div class="form-group">
            <label>Attachment</label>
            <input type="file" name="${attachmentName}" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
        </div>
        <div class="form-group">
            <label>Quantity</label>
            <input type="number" name="${quantityName}" placeholder="Optional" min="0" step="0.01">
        </div>
        <button type="button" class="btn btn-light" onclick="clearOrRemoveItemRow(this)">Remove</button>
    `;

    container.appendChild(row);
    const firstInput = row.querySelector("input");
    if (firstInput) firstInput.focus();
}

function clearOrRemoveItemRow(button) {
    const row = button.closest(".multi-item-row");
    const container = button.closest(".multi-item-list");
    if (!row || !container) return;

    const rows = container.querySelectorAll(".multi-item-row");

    if (rows.length <= 1) {
        row.querySelectorAll("input").forEach(function(input) {
            input.value = "";
        });
        return;
    }

    row.remove();
}

function validateMultiItemForm(form) {
    const stockInputs = form.querySelectorAll('input[name="new_item_code[]"], input[name="item_code[]"]');
    const descInputs = form.querySelectorAll('input[name="new_category[]"], input[name="category[]"]');
    const attachmentInputs = form.querySelectorAll('input[name="new_attachment[]"], input[name="attachment[]"]');
    const qtyInputs = form.querySelectorAll('input[name="new_quantity[]"], input[name="quantity[]"]');
    let validRows = 0;

    stockInputs.forEach(function(input, index) {
        const stocks = input.value.trim();
        const description = descInputs[index] ? descInputs[index].value.trim() : "";
        const attachment = attachmentInputs[index] && attachmentInputs[index].files && attachmentInputs[index].files.length > 0;
        const qtyRaw = qtyInputs[index] ? qtyInputs[index].value.trim() : "";
        const qty = qtyRaw === "" ? 0 : Number(qtyRaw);

        if (stocks !== "" || description !== "" || attachment) {
            if (qty < 0) {
                alert("Quantity cannot be negative.");
                validRows = -999;
                return;
            }

            validRows++;
        }
    });

    if (validRows === -999) {
        return false;
    }

    if (validRows <= 0) {
        alert("Please add at least one Item, Description, or Attachment before saving.");
        return false;
    }

    const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
    submitButtons.forEach(function(button) {
        button.disabled = true;
        button.setAttribute("aria-disabled", "true");
        if (button.tagName === "BUTTON") {
            button.dataset.originalLabel = button.textContent;
            button.textContent = button.dataset.savingLabel || "Saving...";
        }
    });
    return true;
}

let activeCourierFormId = "";
let activeCourierDestination = "";

function resetCourierModal() {
    document.querySelectorAll('input[name="courier_modal_choice"]').forEach(function (radio) {
        radio.checked = false;
    });
    document.querySelectorAll('[data-courier-option]').forEach(function (option) {
        option.classList.remove('selected');
    });
    const officeWrap = document.getElementById('courierOfficeStaffWrap');
    const officeName = document.getElementById('courierOfficeStaffName');
    const otherWrap = document.getElementById('courierOtherWrap');
    const otherName = document.getElementById('courierOtherName');
    if (officeWrap) officeWrap.classList.remove('visible');
    if (officeName) officeName.value = '';
    if (otherWrap) otherWrap.classList.remove('visible');
    if (otherName) otherName.value = '';
    updateCourierConfirmState();
}

function updateCourierConfirmState() {
    const confirmButton = document.getElementById('courierConfirmButton');
    if (!confirmButton) return;
    const selected = document.querySelector('input[name="courier_modal_choice"]:checked');
    let canConfirm = !!selected;
    if (selected && selected.value === 'OFFICE_STAFF') {
        const officeName = document.getElementById('courierOfficeStaffName');
        canConfirm = !!(officeName && officeName.value.trim());
    } else if (selected && selected.value === 'OTHER') {
        const otherName = document.getElementById('courierOtherName');
        canConfirm = !!(otherName && otherName.value.trim());
    }
    confirmButton.disabled = !canConfirm;
}

function openCourierModal(formId, destinationLabel) {
    const form = document.getElementById(formId);
    const modal = document.getElementById('deliveryCourierModal');
    if (!form || !modal) return;
    activeCourierFormId = formId;
    activeCourierDestination = destinationLabel || 'destination';
    resetCourierModal();
    const confirmButton = document.getElementById('courierConfirmButton');
    if (confirmButton) { confirmButton.disabled = true; confirmButton.textContent = 'Confirm Dispatch'; }
    const subtitle = document.getElementById('courierModalSubtitle');
    if (subtitle) subtitle.textContent = 'Choose how this pouch will be delivered to ' + activeCourierDestination + '.';
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function openAssignCourierModal(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    const target = form.querySelector('select[name="target_branch"]');
    if (!target || !target.value) {
        alert('Please select a branch first.');
        if (target) target.focus();
        return;
    }
    openCourierModal(formId, target.value);
}

function closeCourierModal() {
    const modal = document.getElementById('deliveryCourierModal');
    if (modal) {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }
    activeCourierFormId = '';
    activeCourierDestination = '';
    document.body.style.overflow = '';
}

function confirmCourierAndSend() {
    const form = document.getElementById(activeCourierFormId);
    if (!form) return;
    const selected = document.querySelector('input[name="courier_modal_choice"]:checked');
    if (!selected) {
        alert('Please select a delivery courier.');
        return;
    }
    const courier = selected.value;
    const officeNameInput = document.getElementById('courierOfficeStaffName');
    const officeName = officeNameInput ? officeNameInput.value.trim() : '';
    const otherNameInput = document.getElementById('courierOtherName');
    const otherName = otherNameInput ? otherNameInput.value.trim() : '';
    if (courier === 'OFFICE_STAFF' && officeName === '') {
        alert('Please enter the name of the office staff carrying the pouch.');
        if (officeNameInput) officeNameInput.focus();
        return;
    }
    if (courier === 'OTHER' && otherName === '') {
        alert('Please enter the courier or person name.');
        if (otherNameInput) otherNameInput.focus();
        return;
    }
    const courierField = form.querySelector('input[name="delivery_courier"]');
    const nameField = form.querySelector('input[name="delivery_courier_name"]');
    if (courierField) courierField.value = courier;
    if (nameField) nameField.value = courier === 'OFFICE_STAFF' ? officeName : (courier === 'OTHER' ? otherName : '');
    const confirmButton = document.getElementById('courierConfirmButton');
    if (confirmButton) {
        confirmButton.disabled = true;
        confirmButton.textContent = 'Dispatching...';
    }
    form.submit();
}

document.addEventListener('change', function (event) {
    if (!event.target.matches('input[name="courier_modal_choice"]')) return;
    const selectedValue = event.target.value;
    document.querySelectorAll('[data-courier-option]').forEach(function (option) {
        option.classList.toggle('selected', option.getAttribute('data-courier-option') === selectedValue);
    });
    const officeWrap = document.getElementById('courierOfficeStaffWrap');
    const officeName = document.getElementById('courierOfficeStaffName');
    const otherWrap = document.getElementById('courierOtherWrap');
    const otherName = document.getElementById('courierOtherName');
    if (officeWrap) officeWrap.classList.toggle('visible', selectedValue === 'OFFICE_STAFF');
    if (otherWrap) otherWrap.classList.toggle('visible', selectedValue === 'OTHER');
    if (selectedValue !== 'OFFICE_STAFF' && officeName) officeName.value = '';
    if (selectedValue !== 'OTHER' && otherName) otherName.value = '';
    updateCourierConfirmState();
    if (selectedValue === 'OFFICE_STAFF' && officeName) setTimeout(function () { officeName.focus(); }, 50);
    if (selectedValue === 'OTHER' && otherName) setTimeout(function () { otherName.focus(); }, 50);
});

document.addEventListener('input', function (event) {
    if (!event.target.matches('#courierOfficeStaffName, #courierOtherName')) return;
    updateCourierConfirmState();
});

function openPouchDetails(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add("open");
    document.body.style.overflow = "hidden";
    setTimeout(function () {
        refreshSignaturePads(modal);
    }, 80);
}

function closePouchDetails(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove("open");
    document.body.style.overflow = "";
}

document.addEventListener("click", function (event) {
    if (event.target.classList && (event.target.classList.contains("pouch-detail-modal") || event.target.classList.contains("create-pouch-modal") || event.target.classList.contains("courier-modal"))) {
        event.target.classList.remove("open");
        document.body.style.overflow = "";
    }
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        document.querySelectorAll(".pouch-detail-modal.open, .create-pouch-modal.open, .courier-modal.open").forEach(function (modal) {
            modal.classList.remove("open");
        });
        document.body.style.overflow = "";
    }
});

const pmmdOfflineMode = <?php echo $isPmmd ? "true" : "false"; ?>;
const pmmdQueueKey = "ordesk_pmmd_pending_actions_<?php echo intval($user_id); ?>";
let pmmdSyncRunning = false;

function pmmdLocalTimestamp() {
    const now = new Date();
    const pad = value => String(value).padStart(2, "0");
    return now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate()) + " " + pad(now.getHours()) + ":" + pad(now.getMinutes()) + ":" + pad(now.getSeconds());
}

function pmmdReadQueue() {
    try {
        const parsed = JSON.parse(localStorage.getItem(pmmdQueueKey) || "[]");
        return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
        return [];
    }
}

function pmmdWriteQueue(queue) {
    localStorage.setItem(pmmdQueueKey, JSON.stringify(queue));
}

function pmmdSetConnectionState() {
    if (!pmmdOfflineMode) return;
    const box = document.getElementById("pmmdConnectionState");
    const text = document.getElementById("pmmdConnectionText");
    if (!box || !text) return;

    box.classList.toggle("online", navigator.onLine);
    box.classList.toggle("offline", !navigator.onLine);
    text.textContent = navigator.onLine
        ? "Online — actions will sync immediately"
        : "Offline — actions will be saved as Pending Sync";
}

function pmmdRefreshPendingUi() {
    if (!pmmdOfflineMode) return;
    const queue = pmmdReadQueue();
    const box = document.getElementById("pmmdPendingSync");
    if (box) {
        box.classList.toggle("show", queue.length > 0);
        box.textContent = queue.length > 0
            ? queue.length + " action" + (queue.length === 1 ? "" : "s") + " Pending Sync. It will upload automatically when internet returns."
            : "";
    }

    document.querySelectorAll(".pmmd-action-form").forEach(function (form) {
        const action = form.dataset.pmmdAction || "";
        const pouchId = form.dataset.pouchId || "";
        const pending = queue.some(item => item.action === action && String(item.pouch_id) === String(pouchId));
        const button = form.querySelector("button[type='submit']");
        if (!button) return;

        if (!button.dataset.originalText) button.dataset.originalText = button.textContent;
        button.disabled = pending;
        button.textContent = pending ? "Pending Sync" : button.dataset.originalText;
    });
}

function pmmdQueueForm(form) {
    const data = {};
    new FormData(form).forEach(function (value, key) {
        if (typeof value === "string") data[key] = value;
    });

    const queue = pmmdReadQueue();
    const duplicate = queue.some(item => item.action === data.action && String(item.pouch_id) === String(data.pouch_id));
    if (!duplicate) {
        queue.push({
            id: data.action + ":" + data.pouch_id + ":" + Date.now(),
            action: data.action,
            pouch_id: data.pouch_id,
            payload: data,
            queued_at: pmmdLocalTimestamp()
        });
        pmmdWriteQueue(queue);
    }
    pmmdRefreshPendingUi();
}

async function pmmdSyncPendingActions() {
    if (!pmmdOfflineMode || !navigator.onLine || pmmdSyncRunning) return;
    let queue = pmmdReadQueue();
    if (queue.length === 0) return;

    pmmdSyncRunning = true;
    let syncedCount = 0;

    for (const item of [...queue]) {
        try {
            const body = new URLSearchParams();
            Object.entries(item.payload || {}).forEach(([key, value]) => body.append(key, String(value)));
            body.set("pmmd_sync_request", "1");

            const response = await fetch("pouch_delivery.php", {
                method: "POST",
                credentials: "same-origin",
                headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
                body: body.toString()
            });

            if (response.url.includes("login.php")) {
                break;
            }

            let syncResult = null;
            try {
                syncResult = await response.json();
            } catch (error) {
                syncResult = null;
            }

            if (!response.ok || !syncResult || syncResult.ok !== true) {
                const box = document.getElementById("pmmdPendingSync");
                if (box) {
                    box.classList.add("show");
                    box.textContent = (syncResult && syncResult.message)
                        ? "Pending Sync: " + syncResult.message
                        : "Pending Sync could not be uploaded. Refresh your login or try again when the connection is stable.";
                }
                break;
            }

            queue = queue.filter(entry => entry.id !== item.id);
            pmmdWriteQueue(queue);
            syncedCount++;
            pmmdRefreshPendingUi();
        } catch (error) {
            break;
        }
    }

    pmmdSyncRunning = false;
    if (syncedCount > 0) {
        window.location.reload();
    }
}

function pmmdFormatDuration(seconds) {
    const absolute = Math.abs(seconds);
    const days = Math.floor(absolute / 86400);
    const hours = Math.floor((absolute % 86400) / 3600);
    const minutes = Math.floor((absolute % 3600) / 60);
    return (days > 0 ? days + "d " : "") + hours + "h " + minutes + "m";
}

function pmmdStartLiveTimers() {
    if (!pmmdOfflineMode) return;
    const timers = document.querySelectorAll('[data-pmmd-timer="1"][data-live="1"]');
    timers.forEach(function (timer) {
        if (timer.dataset.liveTimerBound === "1") return;
        timer.dataset.liveTimerBound = "1";
        const initial = Number(timer.dataset.remainingSeconds || 0);
        const started = Date.now();

        function update() {
            const elapsed = Math.floor((Date.now() - started) / 1000);
            const remaining = initial - elapsed;
            timer.classList.toggle("ontime", remaining >= 0);
            timer.classList.toggle("overdue", remaining < 0);
            const small = timer.querySelector("small");
            const mainText = pmmdFormatDuration(remaining) + (remaining >= 0 ? " remaining" : " overdue");
            timer.childNodes.forEach(function (node) {
                if (node.nodeType === Node.TEXT_NODE) node.textContent = "";
            });
            timer.insertBefore(document.createTextNode(mainText + " "), small || timer.firstChild);
        }

        update();
        window.setInterval(update, 60000);
    });
}

if (pmmdOfflineMode) {
    document.addEventListener("submit", function (event) {
        const form = event.target.closest ? event.target.closest(".pmmd-action-form") : null;
        if (!form) return;

        const timestamp = form.querySelector('[name="client_action_at"]');
        if (timestamp) timestamp.value = pmmdLocalTimestamp();

        if (!navigator.onLine) {
            event.preventDefault();
            pmmdQueueForm(form);
        }
    });

    window.addEventListener("online", function () {
        pmmdSetConnectionState();
        pmmdSyncPendingActions();
    });
    window.addEventListener("offline", pmmdSetConnectionState);
}

function setupPouchLiveControls() {
    pmmdSetConnectionState();
    pmmdRefreshPendingUi();
    pmmdStartLiveTimers();
    setupPouchTabs();
    setupBranchGroups();

    document.querySelectorAll("[data-open-tab]").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            const target = button.dataset.openTab;
            activatePouchTab(target);
            const section = document.querySelector('.tab-section[data-tab="' + target + '"]');
            if (section) {
                section.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    });

    document.querySelectorAll(".signature-pad").forEach(setupSignaturePad);
}

document.addEventListener("DOMContentLoaded", function () {
    setupPouchLiveControls();
    if (navigator.onLine) pmmdSyncPendingActions();
});

document.addEventListener("ordesk:live-page-updated", setupPouchLiveControls);
</script>


<?php if ($stockRequestPrefill): ?>
<script>document.addEventListener("DOMContentLoaded",function(){ if (typeof openCreatePouchModal === "function") openCreatePouchModal(); });</script>
<?php endif; ?>
<!-- patch-v2.699 -->
</body>
</html>
