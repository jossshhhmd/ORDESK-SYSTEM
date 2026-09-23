<?php
/*
PATCH V2 406: Card Approval automatic discount calculation + dedicated ticket details view
- Branch submits Card Approval requests.
- Branch and submitted date are server-controlled.
- ADL is the decision maker for new requests.
- Billing receives immediate visibility and can post shared comments.
- Legacy Billing-approval records remain supported/readable.
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("CARD_TICKETING", "Only authorized Branch, ADL, Billing, and System Admin accounts can open Card Approval.");
ordesk_require_module_manage_on_post("CARD_TICKETING");

$user_id = intval($_SESSION["user_id"] ?? 0);
$full_name = trim((string)($_SESSION["full_name"] ?? ""));
$email = trim((string)($_SESSION["email"] ?? ""));
$role = strtoupper(trim((string)($_SESSION["role"] ?? "")));
$department = strtoupper(trim((string)($_SESSION["department"] ?? "")));
$branch = strtoupper(trim((string)($_SESSION["branch"] ?? "")));

$is_admin = $role === "ADMIN";
$is_billing_team = in_array($role, ["STAFF", "MANAGER"], true) && in_array($department, ["BILLING", "BILLING AND COLLECTION"], true);
$is_billing = $is_billing_team || $is_admin;
$is_adl = in_array($role, ["STAFF", "MANAGER"], true) && $department === "ADL";
$is_branch = $role === "RETAIL" && $branch !== "";

if (!$is_billing && !$is_adl && !$is_branch) {
    ordesk_forbidden("Only authorized Branch, ADL, Billing, and System Admin accounts can open Card Approval.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function cardFlash($type, $message) {
    $_SESSION["card_" . $type] = $message;
}

function getCardFlash($type) {
    $key = "card_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function cardCount($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function cardCountPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function cardRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    return $rows;
}

function cardRowsPrepared($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    return $rows;
}

function cardColumnExists($conn, $table, $column) {
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
    $safeColumn = mysqli_real_escape_string($conn, (string)$column);
    $result = @mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    return $result && mysqli_num_rows($result) > 0;
}

function cardEnsureColumn($conn, $table, $column, $definition) {
    if (cardColumnExists($conn, $table, $column)) return true;
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
    $safeColumn = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$column);
    return @mysqli_query($conn, "ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeColumn}` {$definition}") !== false;
}

function createCardTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_card_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(70) NOT NULL UNIQUE,
            request_branch VARCHAR(30) NOT NULL,
            customer_name VARCHAR(160) NULL,
            branch_section VARCHAR(160) NULL,
            service_department VARCHAR(160) NULL,
            assisted_by VARCHAR(160) NULL,
            buddy_by VARCHAR(160) NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            original_amount DECIMAL(12,2) NULL,
            discount_amount DECIMAL(12,2) NULL,
            item_code TEXT NULL,
            terms_of_payment VARCHAR(160) NULL,
            si_number VARCHAR(120) NULL,
            discount_percentage DECIMAL(5,2) NULL,
            mode_of_payment VARCHAR(160) NULL,
            mode_of_payment_other VARCHAR(160) NULL,
            approval_flow VARCHAR(30) NOT NULL DEFAULT 'LEGACY_BILLING',
            adl_status VARCHAR(40) NULL,
            adl_decision_by INT NULL,
            adl_decision_by_email VARCHAR(160) NULL,
            adl_decision_at DATETIME NULL,
            adl_remarks TEXT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
            first_status VARCHAR(50) NULL,
            first_date DATETIME NULL,
            first_approval_code VARCHAR(100) NULL,
            first_approved_by INT NULL,
            first_approved_by_email VARCHAR(160) NULL,
            second_status VARCHAR(50) NULL,
            second_date DATETIME NULL,
            second_approval_code VARCHAR(100) NULL,
            second_approved_by INT NULL,
            second_approved_by_email VARCHAR(160) NULL,
            billing_remarks TEXT NULL,
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_request_branch (request_branch),
            INDEX idx_status (status),
            INDEX idx_ticket_no (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $columns = [
        "original_amount" => "DECIMAL(12,2) NULL AFTER amount",
        "discount_amount" => "DECIMAL(12,2) NULL AFTER original_amount",
        "si_number" => "VARCHAR(120) NULL AFTER terms_of_payment",
        "discount_percentage" => "DECIMAL(5,2) NULL AFTER si_number",
        "mode_of_payment" => "VARCHAR(160) NULL AFTER discount_percentage",
        "mode_of_payment_other" => "VARCHAR(160) NULL AFTER mode_of_payment",
        "approval_flow" => "VARCHAR(30) NOT NULL DEFAULT 'LEGACY_BILLING' AFTER mode_of_payment_other",
        "adl_status" => "VARCHAR(40) NULL AFTER approval_flow",
        "adl_decision_by" => "INT NULL AFTER adl_status",
        "adl_decision_by_email" => "VARCHAR(160) NULL AFTER adl_decision_by",
        "adl_decision_at" => "DATETIME NULL AFTER adl_decision_by_email",
        "adl_remarks" => "TEXT NULL AFTER adl_decision_at"
    ];
    foreach ($columns as $column => $definition) cardEnsureColumn($conn, "billing_card_tickets", $column, $definition);
    @mysqli_query($conn, "UPDATE billing_card_tickets SET approval_flow='LEGACY_BILLING' WHERE approval_flow IS NULL OR approval_flow=''");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_card_ticket_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NULL,
            ticket_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ticket_id (ticket_id),
            INDEX idx_ticket_no (ticket_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS billing_card_ticket_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            ticket_no VARCHAR(70) NOT NULL,
            comment TEXT NOT NULL,
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            created_by_name VARCHAR(160) NULL,
            created_by_role VARCHAR(60) NULL,
            created_by_department VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_card_comment_ticket (ticket_id),
            INDEX idx_card_comment_created (created_at),
            INDEX idx_card_comment_ticket_no (ticket_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function cardLog($conn, $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO billing_card_ticket_logs (ticket_id, ticket_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) return;
    mysqli_stmt_bind_param($stmt, "isssssis", $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
}

function getCardTicket($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_card_tickets WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function cardDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y, h:i A", $ts) : $value;
}

function cardShortDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y", $ts) : $value;
}

function cardIsAdlFlow($ticket) {
    return strtoupper(trim((string)($ticket["approval_flow"] ?? "LEGACY_BILLING"))) === "ADL_APPROVAL";
}

function cardStatusClass($status) {
    $status = strtoupper((string)$status);
    if ($status === "APPROVED") return "green";
    if (in_array($status, ["PENDING", "FIRST_APPROVED", "PENDING_ADL_APPROVAL"], true)) return "blue";
    if (in_array($status, ["DECLINED", "REJECTED", "CANCELLED"], true)) return "red";
    return "gray";
}

function cardDisplayStatus($status) {
    $status = strtoupper((string)$status);
    $labels = [
        "PENDING_ADL_APPROVAL" => "Pending ADL Approval",
        "PENDING" => "Pending (Legacy)",
        "FIRST_APPROVED" => "First Approved (Legacy)",
        "APPROVED" => "Approved",
        "DECLINED" => "Declined",
        "REJECTED" => "Rejected (Legacy)",
        "CANCELLED" => "Cancelled"
    ];
    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function cardReturnLocation($mode, $ticketId = 0, $anchor = "") {
    $mode = preg_replace('/[^a-z_]/', '', strtolower((string)$mode));
    if ($mode === "") $mode = "all";
    $ticketId = intval($ticketId);
    if (defined("ORDESK_CARD_TICKET_VIEW_ONLY") && $ticketId > 0) {
        return "card_ticket_view.php?id=" . $ticketId . "&from=" . rawurlencode($mode) . $anchor;
    }
    $url = "card_ticketing.php?mode=" . rawurlencode($mode);
    if ($ticketId > 0) $url .= "&ticket_id=" . $ticketId;
    return $url . $anchor;
}

function cardUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) return ["", ""];

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Card approval attachment"
    );
    if (!$fileInfo) return ["", ""];

    $uploadDir = __DIR__ . "/uploads/card_ticketing";
    ordesk_ensure_upload_dir($uploadDir);
    $safeName = "CARD-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;
    if (!move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) throw new Exception("Failed to save Card Approval attachment.");
    return ["uploads/card_ticketing/" . $safeName, $fileInfo["original_name"]];
}

createCardTables($conn);

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];
$PAYMENT_MODES = [
    "BANK TRANSFER",
    "CASH",
    "OTHER"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = trim((string)($_POST["action"] ?? ""));

    if ($action === "create_card_ticket" && $is_branch) {
        $request_branch = $branch; // Server-controlled; never trust a submitted Branch field.
        $si_number = trim((string)($_POST["si_number"] ?? ""));
        $item_code = trim((string)($_POST["item_code"] ?? ""));
        $discount_raw = trim((string)($_POST["discount_percentage"] ?? ""));
        $mode_of_payment = trim((string)($_POST["mode_of_payment"] ?? ""));
        $mode_other = trim((string)($_POST["mode_of_payment_other"] ?? ""));
        $original_amount_raw = trim((string)($_POST["original_amount"] ?? ""));
        $discount_percentage = is_numeric($discount_raw) ? round((float)$discount_raw, 2) : -1;
        $original_amount = is_numeric($original_amount_raw) ? round((float)$original_amount_raw, 2) : 0;
        // Backend is the source of truth for money math. Never trust a client-calculated final amount.
        $discount_amount = ($original_amount > 0 && $discount_percentage >= 0 && $discount_percentage <= 100)
            ? round($original_amount * ($discount_percentage / 100), 2)
            : 0;
        $amount = round(max(0, $original_amount - $discount_amount), 2); // Existing `amount` column remains the final amount for report compatibility.

        if (!in_array($request_branch, $BRANCHES, true)) {
            cardFlash("error", "Your account does not have a valid Branch assignment for Card Approval.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        if ($si_number === "" || $item_code === "" || $mode_of_payment === "" || $discount_raw === "" || $original_amount_raw === "") {
            cardFlash("error", "SI Number, Item Code, Discount Percentage, Mode of Payment, Original Price / Amount, and Attachment are required.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        if (!in_array($mode_of_payment, $PAYMENT_MODES, true)) {
            cardFlash("error", "Please select a valid Mode of Payment: Bank Transfer, Cash, or Other.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        if ($discount_percentage < 0 || $discount_percentage > 100) {
            cardFlash("error", "Discount Percentage must be between 0 and 100.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        if ($original_amount <= 0) {
            cardFlash("error", "Original Price / Amount must be greater than zero.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        if ($mode_of_payment === "OTHER") {
            if ($mode_other === "") {
                cardFlash("error", "Please specify the Mode of Payment when Other is selected.");
                header("Location: card_ticketing.php?mode=submit");
                exit;
            }
        } else {
            $mode_other = "";
        }

        if (
            empty($_FILES["file_attachment"]) ||
            empty($_FILES["file_attachment"]["name"]) ||
            intval($_FILES["file_attachment"]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE
        ) {
            cardFlash("error", "Attachment is required for every Card Approval request.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }

        try {
            [$attachment_path, $attachment_name] = cardUpload("file_attachment");
            if ($attachment_path === "" || $attachment_name === "") {
                throw new Exception("A valid Card Approval attachment is required.");
            }
        } catch (Exception $e) {
            cardFlash("error", $e->getMessage());
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }

        $ticket_no = "CARD-" . date("YmdHis") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $status = "PENDING_ADL_APPROVAL";
        $approval_flow = "ADL_APPROVAL";
        $adl_status = "PENDING";
        $terms_of_payment = $mode_of_payment; // Keep the legacy column populated for old reports/searches.

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_card_tickets
            (ticket_no, request_branch, amount, original_amount, discount_amount, item_code, terms_of_payment, si_number, discount_percentage, mode_of_payment, mode_of_payment_other, approval_flow, adl_status, attachment_path, attachment_name, status, created_by, created_by_email, updated_by, updated_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            cardFlash("error", "Unable to prepare Card Approval request.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        mysqli_stmt_bind_param(
            $stmt,
            "ssdddsssdsssssssisis",
            $ticket_no,
            $request_branch,
            $amount,
            $original_amount,
            $discount_amount,
            $item_code,
            $terms_of_payment,
            $si_number,
            $discount_percentage,
            $mode_of_payment,
            $mode_other,
            $approval_flow,
            $adl_status,
            $attachment_path,
            $attachment_name,
            $status,
            $user_id,
            $email,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $ticket_id = mysqli_insert_id($conn);
            cardLog($conn, $ticket_id, $ticket_no, "CARD_SUBMITTED", "", $status, "Branch submitted Card Approval request. Original amount ₱" . number_format($original_amount, 2) . ", discount " . number_format($discount_percentage, 2) . "% (₱" . number_format($discount_amount, 2) . "), final amount ₱" . number_format($amount, 2) . ". Waiting for ADL decision; Billing can monitor and comment.", $user_id, $email);
            cardFlash("success", "Card Approval submitted successfully: " . $ticket_no);
            header("Location: card_ticketing.php?mode=my_cards&ticket_id=" . intval($ticket_id));
            exit;
        }

        cardFlash("error", "Failed to create Card Approval request: " . mysqli_error($conn));
        header("Location: card_ticketing.php?mode=submit");
        exit;
    }

    if ($action === "adl_decision" && $is_adl) {
        $ticket_id = intval($_POST["ticket_id"] ?? 0);
        $decision = strtoupper(trim((string)($_POST["decision"] ?? "")));
        $remarks = trim((string)($_POST["adl_remarks"] ?? ""));
        if (!in_array($decision, ["APPROVED", "DECLINED"], true)) {
            cardFlash("error", "Invalid ADL decision.");
            header("Location: " . cardReturnLocation("pending", $ticket_id));
            exit;
        }
        if ($decision === "DECLINED" && $remarks === "") {
            cardFlash("error", "ADL remarks are required when declining a Card Approval request.");
            header("Location: " . cardReturnLocation("pending", $ticket_id));
            exit;
        }

        $ticket = getCardTicket($conn, $ticket_id);
        if (!$ticket || !cardIsAdlFlow($ticket)) {
            cardFlash("error", "Card Approval request not found or is a legacy record.");
            header("Location: " . cardReturnLocation("pending", $ticket_id));
            exit;
        }
        $old_status = strtoupper((string)($ticket["status"] ?? ""));
        if ($old_status !== "PENDING_ADL_APPROVAL") {
            cardFlash("error", "This Card Approval request already has an ADL decision.");
            header("Location: " . cardReturnLocation(($decision === "APPROVED" ? "approved" : "declined"), $ticket_id));
            exit;
        }

        $now = date("Y-m-d H:i:s");
        $adl_status = $decision;
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE billing_card_tickets
             SET status=?, adl_status=?, adl_decision_by=?, adl_decision_by_email=?, adl_decision_at=?, adl_remarks=?, updated_by=?, updated_by_email=?
             WHERE id=? AND status='PENDING_ADL_APPROVAL'"
        );
        mysqli_stmt_bind_param($stmt, "ssisssisi", $decision, $adl_status, $user_id, $email, $now, $remarks, $user_id, $email, $ticket_id);
        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
            cardLog($conn, $ticket_id, $ticket["ticket_no"], "ADL_" . $decision, $old_status, $decision, $remarks !== "" ? $remarks : "ADL approved the Card Approval request.", $user_id, $email);
            cardFlash("success", "Card Approval " . strtolower($decision) . " successfully.");
        } else {
            cardFlash("error", "Unable to save the ADL decision. The request may already have been updated.");
        }
        header("Location: " . cardReturnLocation(($decision === "APPROVED" ? "approved" : "declined"), $ticket_id));
        exit;
    }

    if ($action === "billing_comment" && $is_billing) {
        $ticket_id = intval($_POST["ticket_id"] ?? 0);
        $return_mode = trim((string)($_POST["return_mode"] ?? "all"));
        $comment = trim((string)($_POST["comment"] ?? ""));
        $ticket = getCardTicket($conn, $ticket_id);
        if (!$ticket) {
            cardFlash("error", "Card Approval request not found.");
            header("Location: " . cardReturnLocation("all", $ticket_id));
            exit;
        }
        if ($comment === "") {
            cardFlash("error", "Billing comment cannot be empty.");
            header("Location: " . cardReturnLocation($return_mode, $ticket_id, "#billing-comments"));
            exit;
        }
        if (mb_strlen($comment) > 4000) $comment = mb_substr($comment, 0, 4000);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_card_ticket_comments
             (ticket_id, ticket_no, comment, created_by, created_by_email, created_by_name, created_by_role, created_by_department)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "ississss", $ticket_id, $ticket["ticket_no"], $comment, $user_id, $email, $full_name, $role, $department);
        if (mysqli_stmt_execute($stmt)) {
            $stmtUpdate = mysqli_prepare($conn, "UPDATE billing_card_tickets SET updated_by=?, updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmtUpdate, "isi", $user_id, $email, $ticket_id);
            mysqli_stmt_execute($stmtUpdate);
            cardLog($conn, $ticket_id, $ticket["ticket_no"], "BILLING_COMMENT", $ticket["status"], $ticket["status"], $comment, $user_id, $email);
            cardFlash("success", "Billing comment posted. Branch and ADL can now see it.");
        } else {
            cardFlash("error", "Unable to post Billing comment.");
        }
        header("Location: " . cardReturnLocation($return_mode, $ticket_id, "#billing-comments"));
        exit;
    }

    /* Legacy Billing workflow remains available only for old records. New ADL-flow records never enter this action. */
    if ($action === "billing_approval" && $is_billing) {
        $ticket_id = intval($_POST["ticket_id"] ?? 0);
        $next_status = strtoupper(trim((string)($_POST["next_status"] ?? "")));
        $approval_code = trim((string)($_POST["approval_code"] ?? ""));
        $remarks = trim((string)($_POST["remarks"] ?? ""));
        if (!in_array($next_status, ["FIRST_APPROVED", "APPROVED", "REJECTED", "CANCELLED"], true)) {
            cardFlash("error", "Invalid legacy Card Ticket status.");
            header("Location: " . cardReturnLocation("all", $ticket_id));
            exit;
        }
        $ticket = getCardTicket($conn, $ticket_id);
        if (!$ticket || cardIsAdlFlow($ticket)) {
            cardFlash("error", "Billing approval controls are available only for legacy Card Ticket records.");
            header("Location: " . cardReturnLocation("all", $ticket_id));
            exit;
        }
        $old_status = strtoupper((string)$ticket["status"]);
        $now = date("Y-m-d H:i:s");
        if ($next_status === "FIRST_APPROVED") {
            $stmt = mysqli_prepare($conn, "UPDATE billing_card_tickets SET status=?, first_status='APPROVED', first_date=?, first_approval_code=?, first_approved_by=?, first_approved_by_email=?, billing_remarks=CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by=?, updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "sssissisi", $next_status, $now, $approval_code, $user_id, $email, $remarks, $user_id, $email, $ticket_id);
        } elseif ($next_status === "APPROVED") {
            $stmt = mysqli_prepare($conn, "UPDATE billing_card_tickets SET status=?, second_status='APPROVED', second_date=?, second_approval_code=?, second_approved_by=?, second_approved_by_email=?, billing_remarks=CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by=?, updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "sssissisi", $next_status, $now, $approval_code, $user_id, $email, $remarks, $user_id, $email, $ticket_id);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE billing_card_tickets SET status=?, billing_remarks=CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by=?, updated_by_email=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, "ssisi", $next_status, $remarks, $user_id, $email, $ticket_id);
        }
        if (mysqli_stmt_execute($stmt)) {
            cardLog($conn, $ticket_id, $ticket["ticket_no"], "LEGACY_BILLING_APPROVAL", $old_status, $next_status, $remarks . ($approval_code ? " | Code: " . $approval_code : ""), $user_id, $email);
            cardFlash("success", "Legacy Card Ticket updated to " . cardDisplayStatus($next_status) . ".");
        } else {
            cardFlash("error", "Unable to update legacy Card Ticket.");
        }
        header("Location: " . cardReturnLocation("all", $ticket_id));
        exit;
    }
}

$defaultMode = $is_branch ? "submit" : ($is_adl ? "pending" : "all");
$mode = trim((string)($_GET["mode"] ?? $defaultMode));

if ($is_branch) {
    $allowedModes = ["submit", "my_cards", "approved", "declined", "history"];
    if (!in_array($mode, $allowedModes, true)) $mode = "submit";
} elseif ($is_adl) {
    $allowedModes = ["pending", "approved", "declined", "history"];
    if (!in_array($mode, $allowedModes, true)) $mode = "pending";
} else {
    $allowedModes = ["all", "pending", "approved", "declined", "reports", "history"];
    if (!in_array($mode, $allowedModes, true)) $mode = "all";
}

function getCardList($conn, $mode, $actor, $branch) {
    if ($actor === "branch") {
        if ($mode === "approved") return cardRowsPrepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? AND status='APPROVED' ORDER BY created_at DESC, id DESC LIMIT 150", "s", $branch);
        if ($mode === "declined") return cardRowsPrepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? AND status IN ('DECLINED','REJECTED','CANCELLED') ORDER BY created_at DESC, id DESC LIMIT 150", "s", $branch);
        return cardRowsPrepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? ORDER BY created_at DESC, id DESC LIMIT 150", "s", $branch);
    }
    if ($actor === "adl") {
        if ($mode === "pending") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='PENDING_ADL_APPROVAL' ORDER BY created_at ASC, id ASC LIMIT 150");
        if ($mode === "approved") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='APPROVED' ORDER BY adl_decision_at DESC, id DESC LIMIT 150");
        if ($mode === "declined") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='DECLINED' ORDER BY adl_decision_at DESC, id DESC LIMIT 150");
        return [];
    }
    if ($mode === "pending") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status IN ('PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED') ORDER BY created_at DESC, id DESC LIMIT 150");
    if ($mode === "approved") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status='APPROVED' ORDER BY created_at DESC, id DESC LIMIT 150");
    if ($mode === "declined") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status IN ('DECLINED','REJECTED','CANCELLED') ORDER BY created_at DESC, id DESC LIMIT 150");
    return cardRows($conn, "SELECT * FROM billing_card_tickets ORDER BY created_at DESC, id DESC LIMIT 200");
}

$actor = $is_branch ? "branch" : ($is_adl ? "adl" : "billing");
$ticketRows = in_array($mode, ["my_cards", "all", "pending", "approved", "declined"], true) ? getCardList($conn, $mode, $actor, $branch) : [];

$selected_id = intval($_GET["ticket_id"] ?? 0);
$selectedTicket = $selected_id > 0 ? getCardTicket($conn, $selected_id) : null;
if ($selectedTicket && $is_branch && strtoupper((string)$selectedTicket["request_branch"]) !== $branch) $selectedTicket = null;
if ($selectedTicket && $is_adl && !cardIsAdlFlow($selectedTicket)) $selectedTicket = null;

if ($is_branch) {
    $totalCards = cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch=?", "s", $branch);
    $pendingCards = cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch=? AND status IN ('PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')", "s", $branch);
    $approvedCards = cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch=? AND status='APPROVED'", "s", $branch);
    $declinedCards = cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch=? AND status IN ('DECLINED','REJECTED','CANCELLED')", "s", $branch);
    $monthRows = cardRowsPrepared($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE request_branch=? AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())", "s", $branch);
} elseif ($is_adl) {
    $totalCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL'");
    $pendingCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='PENDING_ADL_APPROVAL'");
    $approvedCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='APPROVED'");
    $declinedCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND status='DECLINED'");
    $monthRows = cardRows($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())");
} else {
    $totalCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets");
    $pendingCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')");
    $approvedCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status='APPROVED'");
    $declinedCards = cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('DECLINED','REJECTED','CANCELLED')");
    $monthRows = cardRows($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())");
}
$monthAmount = floatval($monthRows[0]["total_amount"] ?? 0);

$historyRows = [];
if ($mode === "history") {
    if ($is_branch) {
        $historyRows = cardRowsPrepared($conn, "SELECT l.* FROM billing_card_ticket_logs l JOIN billing_card_tickets t ON t.id=l.ticket_id WHERE t.request_branch=? ORDER BY l.created_at DESC LIMIT 200", "s", $branch);
    } elseif ($is_adl) {
        $historyRows = cardRows($conn, "SELECT l.* FROM billing_card_ticket_logs l JOIN billing_card_tickets t ON t.id=l.ticket_id WHERE t.approval_flow='ADL_APPROVAL' ORDER BY l.created_at DESC LIMIT 200");
    } else {
        $historyRows = cardRows($conn, "SELECT * FROM billing_card_ticket_logs ORDER BY created_at DESC LIMIT 250");
    }
}

$success = getCardFlash("success");
$error = getCardFlash("error");

function renderCardTabs($actor, $mode) {
    if ($actor === "branch") {
        $tabs = ["submit" => "New Request", "my_cards" => "My Requests", "approved" => "Approved", "declined" => "Declined", "history" => "History"];
    } elseif ($actor === "adl") {
        $tabs = ["pending" => "Needs Approval", "approved" => "Approved", "declined" => "Declined", "history" => "History"];
    } else {
        $tabs = ["all" => "All Requests", "pending" => "Pending ADL", "approved" => "Approved", "declined" => "Declined", "reports" => "Reports", "history" => "History"];
    }
    echo '<div class="tabs">';
    foreach ($tabs as $key => $label) {
        $active = $mode === $key ? " active" : "";
        echo '<a class="tab' . $active . '" href="card_ticketing.php?mode=' . h($key) . '">' . h($label) . '</a>';
    }
    echo '</div>';
}

function renderCardForm($branch, $PAYMENT_MODES) {
    ?>
    <div class="panel card-request-form">
        <div class="panel-head">
            <div><h2>New Card Approval Request</h2><p>Branch and submission time are recorded automatically from your logged-in account and the ORDESK server.</p></div>
            <span class="pill blue">ADL APPROVAL FLOW</span>
        </div>
        <form method="POST" enctype="multipart/form-data" data-card-submit-form>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_card_ticket">
            <div class="auto-info-grid">
                <div class="auto-info-card"><span>Branch</span><strong><?php echo h($branch); ?></strong><small>Automatically assigned from your account</small></div>
                <div class="auto-info-card"><span>Date Submitted</span><strong><?php echo h(date("M d, Y")); ?></strong><small><?php echo h(date("h:i A")); ?> • Philippine Time • automatically recorded</small></div>
            </div>
            <div class="form-grid card-form-grid">
                <div><label>SI Number <em>*</em></label><input type="text" name="si_number" maxlength="120" required autocomplete="off" placeholder="Enter SI number"></div>
                <div><label>Item Code <em>*</em></label><input type="text" name="item_code" maxlength="500" required autocomplete="off" placeholder="Enter item code"></div>
                <div><label>Discount Percentage <em>*</em></label><div class="input-suffix"><input type="number" name="discount_percentage" min="0" max="100" step="0.01" required placeholder="0.00"><span>%</span></div></div>
                <div><label>Mode of Payment <em>*</em></label><select name="mode_of_payment" required data-payment-mode><option value="">Select mode of payment</option><?php foreach ($PAYMENT_MODES as $payment): ?><option value="<?php echo h($payment); ?>"><?php echo h($payment); ?></option><?php endforeach; ?></select></div>
                <div data-payment-other-wrap hidden><label>Specify Other Mode of Payment <em>*</em></label><input type="text" name="mode_of_payment_other" maxlength="160" data-payment-other placeholder="Specify other payment method"></div>
                <div><label>Original Price / Amount <em>*</em></label><div class="input-prefix"><span>₱</span><input type="number" name="original_amount" min="0.01" step="0.01" required placeholder="0.00" data-card-original-amount></div></div>
            </div>
            <div class="discount-calculator" data-card-discount-calculator>
                <div><span>Original Amount</span><strong data-calc-original>₱0.00</strong></div>
                <div class="calc-operator"><span>Discount</span><strong data-calc-discount>- ₱0.00</strong><small data-calc-percent>0.00%</small></div>
                <div class="calc-result"><span>Final Amount After Discount</span><strong data-calc-final>₱0.00</strong><small>Automatically calculated; server verified on submit</small></div>
            </div>
            <label>Attachment <em>*</em></label>
            <input type="file" name="file_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" required>
            <small class="field-help">Required. Attach the supporting payment proof/document; for Bank Transfer, the attachment can show the bank used.</small>
            <div class="workflow-note"><b>After submission:</b> ADL receives the request for approval immediately. Billing can view it at the same time and may post comments visible to both ADL and your Branch.</div>
            <div class="button-row"><button class="btn btn-primary" type="submit">Submit Card Approval</button></div>
        </form>
    </div>
    <?php
}

function renderCardTable($rows, $mode, $actor) {
    ?>
    <div class="table-wrap card-table-wrap">
        <table class="card-table">
            <thead><tr><th>Ticket / Submitted</th><th>Branch</th><th>SI Number</th><th>Item Code</th><th>Discount</th><th>Payment</th><th>Final Amount</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (count($rows) > 0): foreach ($rows as $row): ?>
                <tr>
                    <td><b><?php echo h($row["ticket_no"]); ?></b><br><small><?php echo h(cardDate($row["created_at"])); ?></small></td>
                    <td><b><?php echo h($row["request_branch"]); ?></b><?php if (!cardIsAdlFlow($row)): ?><br><small>Legacy record</small><?php endif; ?></td>
                    <td><?php echo h($row["si_number"] ?: "-"); ?></td>
                    <td><?php echo h($row["item_code"] ?: "-"); ?></td>
                    <td><?php echo $row["discount_percentage"] !== null && $row["discount_percentage"] !== "" ? h(number_format((float)$row["discount_percentage"], 2)) . "%" : "-"; ?></td>
                    <td><?php $paymentLabel = ($row["mode_of_payment"] ?: $row["terms_of_payment"]) ?: "-"; if (($row["mode_of_payment"] ?? "") === "OTHER" && !empty($row["mode_of_payment_other"])) $paymentLabel .= " — " . $row["mode_of_payment_other"]; echo h($paymentLabel); ?></td>
                    <td>₱<?php echo number_format((float)$row["amount"], 2); ?></td>
                    <td><span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span></td>
                    <td><a class="btn btn-light" href="card_ticketing.php?mode=<?php echo h($mode); ?>&ticket_id=<?php echo intval($row["id"]); ?>">View</a></td>
                </tr>
            <?php endforeach; else: ?><tr><td colspan="9" class="empty">No Card Approval requests found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderCardQueue($rows, $selectedId, $mode, $actor) {
    $title = $actor === "adl" ? "Needs Approval" : ($mode === "pending" ? "Pending ADL" : "Card Requests");
    $subtitle = $actor === "adl" ? "Oldest pending request appears first." : "Select a request to review its details and comments.";
    ?>
    <section class="panel card-queue">
        <div class="card-queue-head"><div><h2><?php echo h($title); ?></h2><p><?php echo h($subtitle); ?></p></div><span class="pill blue"><?php echo count($rows); ?></span></div>
        <input type="search" class="card-search" placeholder="Search ticket, branch, SI, item..." data-card-search autocomplete="off">
        <div class="card-queue-list" data-card-list>
            <?php if (count($rows) > 0): foreach ($rows as $row):
                $id = intval($row["id"] ?? 0);
                $search = strtolower(implode(" ", [(string)$row["ticket_no"], (string)$row["request_branch"], (string)($row["si_number"] ?? ""), (string)$row["item_code"], (string)$row["status"], (string)($row["mode_of_payment"] ?? ""), (string)($row["mode_of_payment_other"] ?? "")]));
                ?>
                <a class="card-queue-item <?php echo $id === intval($selectedId) ? "active" : ""; ?>" href="card_ticketing.php?mode=<?php echo h($mode); ?>&ticket_id=<?php echo $id; ?>" data-card-item data-search="<?php echo h($search); ?>">
                    <span class="card-queue-copy"><strong><?php echo h($row["ticket_no"]); ?></strong><small><?php echo h($row["request_branch"]); ?> • SI <?php echo h($row["si_number"] ?: "-"); ?></small><small>₱<?php echo number_format((float)$row["amount"], 2); ?> • <?php echo h(cardShortDate($row["created_at"])); ?></small></span>
                    <span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span><span class="card-queue-arrow">›</span>
                </a>
            <?php endforeach; else: ?><div class="empty">No Card Approval requests in this view.</div><?php endif; ?>
        </div>
        <div class="empty" data-card-no-match hidden>No matching Card Approval request.</div>
    </section>
    <?php
}

function renderCardMonitoringList($rows, $mode, $actor) {
    $title = $actor === "adl" ? ($mode === "pending" ? "Needs Approval" : "Card Approval Requests") : ($mode === "pending" ? "Pending ADL Requests" : "Card Approval Requests");
    $subtitle = $actor === "adl" && $mode === "pending"
        ? "Review requests in submission order. Open a ticket to view full details and record your decision."
        : "Monitoring list only. Open a ticket to view the full request, attachment, ADL decision, comments, and activity history.";
    ?>
    <section class="panel monitor-frame">
        <div class="monitor-head">
            <div><h2><?php echo h($title); ?></h2><p><?php echo h($subtitle); ?></p></div>
            <span class="pill blue"><?php echo count($rows); ?> request<?php echo count($rows) === 1 ? "" : "s"; ?></span>
        </div>
        <div class="monitor-toolbar">
            <div class="monitor-search-wrap"><span aria-hidden="true">⌕</span><input type="search" placeholder="Search ticket, branch, SI number, item, payment..." data-card-search autocomplete="off"></div>
            <div class="monitor-hint">Click any ticket to open its dedicated details page.</div>
        </div>
        <div class="monitor-column-head" aria-hidden="true"><span>Ticket / Branch</span><span>Item / Payment</span><span>Final Amount</span><span>Submitted</span><span>Status</span><span></span></div>
        <div class="monitor-list" data-card-list>
            <?php if (count($rows) > 0): foreach ($rows as $row):
                $id = intval($row["id"] ?? 0);
                $search = strtolower(implode(" ", [(string)$row["ticket_no"], (string)$row["request_branch"], (string)($row["si_number"] ?? ""), (string)$row["item_code"], (string)$row["status"], (string)($row["mode_of_payment"] ?? ""), (string)($row["mode_of_payment_other"] ?? "")]));
                $paymentLabel = ($row["mode_of_payment"] ?: $row["terms_of_payment"]) ?: "-";
                if (($row["mode_of_payment"] ?? "") === "OTHER" && !empty($row["mode_of_payment_other"])) $paymentLabel .= " — " . $row["mode_of_payment_other"];
                ?>
                <a class="monitor-ticket" href="card_ticket_view.php?id=<?php echo $id; ?>&from=<?php echo h($mode); ?>" data-card-item data-search="<?php echo h($search); ?>">
                    <span class="monitor-primary"><strong><?php echo h($row["ticket_no"]); ?></strong><small><?php echo h($row["request_branch"]); ?> • SI <?php echo h($row["si_number"] ?: "-"); ?><?php if (!cardIsAdlFlow($row)): ?> • Legacy<?php endif; ?></small></span>
                    <span class="monitor-cell"><small>Item / Payment</small><b><?php echo h($row["item_code"] ?: "-"); ?></b><em><?php echo h($paymentLabel); ?></em></span>
                    <span class="monitor-cell"><small><?php echo $row["original_amount"] !== null && $row["original_amount"] !== "" ? "Final Amount" : "Amount"; ?></small><b>₱<?php echo number_format((float)$row["amount"], 2); ?></b><?php if ($row["original_amount"] !== null && $row["original_amount"] !== ""): ?><em><?php echo h(number_format((float)$row["discount_percentage"], 2)); ?>% discount</em><?php endif; ?></span>
                    <span class="monitor-cell"><small>Submitted</small><b><?php echo h(cardShortDate($row["created_at"])); ?></b><em><?php echo h(date("h:i A", strtotime($row["created_at"]))); ?></em></span>
                    <span class="monitor-status"><small>Status</small><span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span></span>
                    <span class="monitor-arrow" aria-hidden="true">›</span>
                </a>
            <?php endforeach; else: ?><div class="empty">No Card Approval requests in this view.</div><?php endif; ?>
        </div>
        <div class="empty" data-card-no-match hidden>No matching Card Approval request.</div>
    </section>
    <?php
}

function renderBillingComments($conn, $ticket, $is_billing, $mode) {
    $comments = cardRowsPrepared($conn, "SELECT * FROM billing_card_ticket_comments WHERE ticket_id=? ORDER BY created_at ASC, id ASC", "i", intval($ticket["id"]));
    ?>
    <section class="comment-panel" id="billing-comments">
        <div class="comment-head"><div><h3>Billing Comments</h3><p>Visible to Branch, ADL, and Billing.</p></div><span class="pill gray"><?php echo count($comments); ?></span></div>
        <div class="comment-thread">
            <?php if (count($comments) > 0): foreach ($comments as $comment): ?>
                <div class="comment-item">
                    <div class="comment-meta"><b><?php echo h($comment["created_by_name"] ?: $comment["created_by_email"] ?: "Billing"); ?></b><span><?php echo h(($comment["created_by_department"] ?: "BILLING") . " • " . cardDate($comment["created_at"])); ?></span></div>
                    <p><?php echo nl2br(h($comment["comment"])); ?></p>
                </div>
            <?php endforeach; else: ?><div class="comment-empty">No Billing comment yet.</div><?php endif; ?>
        </div>
        <?php if ($is_billing): ?>
            <form method="POST" class="comment-form" data-card-submit-form>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="billing_comment">
                <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                <input type="hidden" name="return_mode" value="<?php echo h($mode); ?>">
                <label>Add Billing Comment</label>
                <textarea name="comment" maxlength="4000" required placeholder="Write a comment for ADL and Branch..."></textarea>
                <div class="button-row"><button class="btn btn-primary" type="submit">Post Comment</button></div>
            </form>
        <?php endif; ?>
    </section>
    <?php
}

function renderCardDetails($conn, $ticket, $actor, $is_billing, $is_adl, $mode) {
    if (!$ticket) {
        echo '<section class="panel card-detail"><div class="empty">Select a Card Approval request to view details.</div></section>';
        return;
    }
    $isAdlFlow = cardIsAdlFlow($ticket);
    $status = strtoupper(trim((string)($ticket["status"] ?? "")));
    $logs = cardRowsPrepared($conn, "SELECT * FROM billing_card_ticket_logs WHERE ticket_id=? ORDER BY created_at DESC LIMIT 12", "i", intval($ticket["id"]));
    $isImageAttachment = !empty($ticket["attachment_path"]) && preg_match('/\.(jpe?g|png|webp|gif)$/i', (string)$ticket["attachment_path"]);
    ?>
    <section class="panel card-detail">
        <div class="panel-head">
            <div><h2>Card Approval Details</h2><p><?php echo h($ticket["ticket_no"]); ?> • <?php echo h($ticket["request_branch"]); ?> • Submitted <?php echo h(cardDate($ticket["created_at"])); ?></p></div>
            <span class="pill <?php echo h(cardStatusClass($ticket["status"])); ?>"><?php echo h(cardDisplayStatus($ticket["status"])); ?></span>
        </div>

        <?php if ($isAdlFlow && $is_adl && $status === "PENDING_ADL_APPROVAL"): ?>
            <div class="decision-card">
                <div><h3>ADL Decision</h3><p>Review the Branch request and Billing comments before deciding.</p></div>
                <form method="POST" data-adl-decision-form data-card-submit-form>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="adl_decision">
                    <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                    <label>ADL Remarks <span class="optional">Required for Decline</span></label>
                    <textarea name="adl_remarks" maxlength="4000" placeholder="Add decision remarks or decline reason..."></textarea>
                    <div class="button-row"><button class="btn btn-reject" type="submit" name="decision" value="DECLINED" data-decision="declined">Decline</button><button class="btn btn-primary" type="submit" name="decision" value="APPROVED" data-decision="approved">Approve</button></div>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$isAdlFlow && $is_billing && in_array($status, ["PENDING", "FIRST_APPROVED"], true)): ?>
            <div class="legacy-warning"><b>Legacy Card Ticket</b><span>This record uses the previous Billing approval flow. New Branch requests use ADL approval.</span></div>
            <div class="decision-card legacy-action">
                <div><h3>Legacy Billing Approval</h3><p>Use these controls only to finish an old Card Ticket created before the ADL workflow.</p></div>
                <form method="POST" data-card-submit-form>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="billing_approval">
                    <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                    <div class="legacy-form-grid"><div><label>Approval Code</label><input type="text" name="approval_code"></div><div><label>Remarks</label><input type="text" name="remarks"></div></div>
                    <div class="button-row">
                        <?php if ($status === "PENDING"): ?><button class="btn btn-primary" type="submit" name="next_status" value="FIRST_APPROVED">First Approve</button><?php else: ?><button class="btn btn-primary" type="submit" name="next_status" value="APPROVED">Final Approve</button><?php endif; ?>
                        <button class="btn btn-reject" type="submit" name="next_status" value="REJECTED">Reject</button>
                        <button class="btn btn-light" type="submit" name="next_status" value="CANCELLED">Cancel</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($isAdlFlow): ?>
            <div class="details-grid card-summary-grid">
                <div class="detail-box"><label>Branch</label><b><?php echo h($ticket["request_branch"]); ?></b></div>
                <div class="detail-box"><label>Submitted</label><b><?php echo h(cardDate($ticket["created_at"])); ?></b></div>
                <div class="detail-box"><label>SI Number</label><b><?php echo h($ticket["si_number"] ?: "-"); ?></b></div>
                <div class="detail-box final-amount-box"><label><?php echo $ticket["original_amount"] !== null && $ticket["original_amount"] !== "" ? "Final Amount" : "Submitted Amount"; ?></label><b>₱<?php echo number_format((float)$ticket["amount"], 2); ?></b></div>
                <div class="detail-box"><label>Item Code</label><b><?php echo h($ticket["item_code"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Discount Percentage</label><b><?php echo $ticket["discount_percentage"] !== null && $ticket["discount_percentage"] !== "" ? h(number_format((float)$ticket["discount_percentage"], 2)) . "%" : "-"; ?></b></div>
                <?php if ($ticket["original_amount"] !== null && $ticket["original_amount"] !== ""): ?>
                    <div class="detail-box"><label>Original Amount</label><b>₱<?php echo number_format((float)$ticket["original_amount"], 2); ?></b></div>
                    <div class="detail-box"><label>Discount Amount</label><b>- ₱<?php echo number_format((float)$ticket["discount_amount"], 2); ?></b></div>
                <?php endif; ?>
                <div class="detail-box"><label>Mode of Payment</label><b><?php $paymentLabel = ($ticket["mode_of_payment"] ?: $ticket["terms_of_payment"]) ?: "-"; if (($ticket["mode_of_payment"] ?? "") === "OTHER" && !empty($ticket["mode_of_payment_other"])) $paymentLabel .= " — " . $ticket["mode_of_payment_other"]; echo h($paymentLabel); ?></b></div>
                <div class="detail-box"><label>ADL Status</label><b><?php echo h($ticket["adl_status"] ? cardDisplayStatus($ticket["status"]) : "Pending ADL Approval"); ?></b></div>
            </div>
            <div class="decision-summary">
                <div><span>Decision By</span><b><?php echo h($ticket["adl_decision_by_email"] ?: "-"); ?></b></div>
                <div><span>Decision Date</span><b><?php echo h(cardDate($ticket["adl_decision_at"])); ?></b></div>
                <div class="wide"><span>ADL Remarks</span><b><?php echo nl2br(h(trim((string)$ticket["adl_remarks"]) ?: "-")); ?></b></div>
            </div>
        <?php else: ?>
            <div class="details-grid card-summary-grid">
                <div class="detail-box"><label>Branch</label><b><?php echo h($ticket["request_branch"]); ?></b></div>
                <div class="detail-box"><label>Customer</label><b><?php echo h($ticket["customer_name"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Amount</label><b>₱<?php echo number_format((float)$ticket["amount"], 2); ?></b></div>
                <div class="detail-box"><label>Terms</label><b><?php echo h($ticket["terms_of_payment"] ?: "-"); ?></b></div>
            </div>
            <div class="note-box"><b>Item Code / Details</b><p><?php echo nl2br(h($ticket["item_code"] ?: "-")); ?></p></div>
            <details class="card-secondary-details"><summary>Legacy Approval Details</summary><div class="details-grid approval-grid"><div class="detail-box"><label>First Status</label><b><?php echo h($ticket["first_status"] ?: "-"); ?></b></div><div class="detail-box"><label>First Date</label><b><?php echo h(cardDate($ticket["first_date"])); ?></b></div><div class="detail-box"><label>First Code</label><b><?php echo h($ticket["first_approval_code"] ?: "-"); ?></b></div><div class="detail-box"><label>Final Status</label><b><?php echo h($ticket["second_status"] ?: "-"); ?></b></div><div class="detail-box"><label>Final Date</label><b><?php echo h(cardDate($ticket["second_date"])); ?></b></div><div class="detail-box"><label>Final Code</label><b><?php echo h($ticket["second_approval_code"] ?: "-"); ?></b></div></div><div class="note-box"><b>Legacy Billing Remarks</b><p><?php echo nl2br(h(trim((string)$ticket["billing_remarks"]) ?: "-")); ?></p></div></details>
        <?php endif; ?>

        <div class="attachment-card">
            <div><b>Attachment</b><small><?php echo h($ticket["attachment_name"] ?: "No attachment submitted"); ?></small></div>
            <?php if (!empty($ticket["attachment_path"])): ?>
                <?php if ($isImageAttachment): ?><a class="attachment-preview" href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank"><img src="<?php echo h($ticket["attachment_path"]); ?>" alt="Card Approval attachment"></a><?php endif; ?>
                <a class="btn btn-light" href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank">Open Attachment</a>
            <?php else: ?><span class="pill gray">None</span><?php endif; ?>
        </div>

        <?php renderBillingComments($conn, $ticket, $is_billing, $mode); ?>

        <?php if (count($logs) > 0): ?>
            <details class="card-secondary-details"><summary>Activity History</summary><div class="activity-list">
                <?php foreach ($logs as $log): ?><div class="activity-item"><b><?php echo h(str_replace("_", " ", $log["action"])); ?></b><small><?php echo h(cardDate($log["created_at"])); ?> • <?php echo h($log["user_email"] ?: "System"); ?></small><p><?php echo nl2br(h($log["details"] ?: "")); ?></p></div><?php endforeach; ?>
            </div></details>
        <?php endif; ?>
    </section>
    <?php
}

function renderCardReports($conn) {
    $branchRows = cardRows($conn, "SELECT request_branch, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' GROUP BY request_branch ORDER BY request_branch ASC");
    $paymentRows = cardRows($conn, "SELECT COALESCE(NULLIF(mode_of_payment,''),NULLIF(terms_of_payment,''),'Unspecified') AS payment_mode, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE approval_flow='ADL_APPROVAL' GROUP BY payment_mode ORDER BY total_count DESC");
    ?>
    <div class="report-grid">
        <div class="panel"><h2>Branch Summary</h2><p class="panel-sub">New ADL-flow Card Approval requests grouped by Branch.</p><div class="table-wrap"><table class="report-table"><thead><tr><th>Branch</th><th>Requests</th><th>Final Amount</th></tr></thead><tbody><?php foreach ($branchRows as $row): ?><tr><td><b><?php echo h($row["request_branch"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td>₱<?php echo number_format((float)$row["total_amount"], 2); ?></td></tr><?php endforeach; ?><?php if (!$branchRows): ?><tr><td colspan="3" class="empty">No data yet.</td></tr><?php endif; ?></tbody></table></div></div>
        <div class="panel"><h2>Payment Summary</h2><p class="panel-sub">New ADL-flow requests grouped by Mode of Payment.</p><div class="table-wrap"><table class="report-table"><thead><tr><th>Mode</th><th>Requests</th><th>Final Amount</th></tr></thead><tbody><?php foreach ($paymentRows as $row): ?><tr><td><b><?php echo h($row["payment_mode"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td>₱<?php echo number_format((float)$row["total_amount"], 2); ?></td></tr><?php endforeach; ?><?php if (!$paymentRows): ?><tr><td colspan="3" class="empty">No data yet.</td></tr><?php endif; ?></tbody></table></div></div>
    </div>
    <?php
}

function renderCardHistory($rows) {
    ?>
    <div class="panel"><h2>Card Approval History</h2><p class="panel-sub">Submission, comments, ADL decisions, and legacy movements are audit logged.</p><div class="table-wrap"><table class="history-table"><thead><tr><th>Date</th><th>Ticket</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead><tbody><?php foreach ($rows as $log): ?><tr><td><?php echo h(cardDate($log["created_at"])); ?></td><td><b><?php echo h($log["ticket_no"]); ?></b></td><td><?php echo h(str_replace("_", " ", $log["action"])); ?></td><td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td><td><?php echo h($log["details"]); ?></td><td><?php echo h($log["user_email"]); ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="6" class="empty">No Card Approval history yet.</td></tr><?php endif; ?></tbody></table></div></div>
    <?php
}
if (defined("ORDESK_CARD_TICKET_VIEW_ONLY")) {
    return;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
<link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<meta name="theme-color" content="#075BCF">
<meta charset="UTF-8">
<title>Card Approval | ORDESK</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/card_ticketing.css?v=20260923-2406">
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $is_branch ? h($branch . " Card Approval") : ($is_adl ? "ADL Card Approvals" : "Card Approval Monitoring"); ?></h1>
            <p><?php echo $is_branch ? "Submit and track Card Approval requests for your Branch." : ($is_adl ? "Review Branch Card Approval requests and record the official ADL decision." : "View Card Approval requests from submission onward, monitor ADL decisions, and post Billing comments."); ?></p>
        </div>
        <div class="topbar-actions"><span class="pill blue"><?php echo h($is_branch ? "BRANCH" : ($is_adl ? "ADL" : ($is_admin ? "SYSTEM ADMIN" : "BILLING"))); ?></span><span class="pill gray"><?php echo h($is_branch ? $branch : ($full_name ?: $email)); ?></span></div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="cards">
        <div class="stat-card"><h3>Month Total</h3><p>₱<?php echo number_format($monthAmount, 2); ?></p><small><?php echo h(date("F Y")); ?></small></div>
        <div class="stat-card"><h3>Requests</h3><p><?php echo intval($totalCards); ?></p><small><?php echo $is_branch ? "Your Branch" : ($is_adl ? "ADL workflow" : "All visible records"); ?></small></div>
        <div class="stat-card"><h3>Pending ADL</h3><p><?php echo intval($pendingCards); ?></p><small><?php echo $is_adl ? "Needs your decision" : "Waiting for ADL decision"; ?></small></div>
        <div class="stat-card"><h3>Approved</h3><p><?php echo intval($approvedCards); ?></p><small><?php echo intval($declinedCards); ?> declined / closed</small></div>
    </div>

    <?php renderCardTabs($actor, $mode); ?>

    <?php if ($mode === "submit" && $is_branch): ?>
        <?php renderCardForm($branch, $PAYMENT_MODES); ?>
    <?php elseif ($mode === "reports" && $is_billing): ?>
        <?php renderCardReports($conn); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderCardHistory($historyRows); ?>
    <?php elseif (!$is_branch && in_array($mode, ["all", "pending", "approved", "declined"], true)): ?>
        <?php renderCardMonitoringList($ticketRows, $mode, $actor); ?>
    <?php else: ?>
        <div class="panel">
            <div class="panel-head"><div><h2><?php echo $mode === "approved" ? "Approved Card Requests" : ($mode === "declined" ? "Declined / Closed Card Requests" : "My Card Approval Requests"); ?></h2><p>Requests are ordered by submission date, newest first.</p></div><?php if ($is_branch): ?><a class="btn btn-primary" href="card_ticketing.php?mode=submit">+ New Request</a><?php endif; ?></div>
            <?php renderCardTable($ticketRows, $mode, $actor); ?>
        </div>
        <?php if ($selectedTicket): ?><?php renderCardDetails($conn, $selectedTicket, $actor, $is_billing, $is_adl, $mode); ?><?php endif; ?>
    <?php endif; ?>
</div>
<script>
(function(){
    var payment=document.querySelector('[data-payment-mode]'),otherWrap=document.querySelector('[data-payment-other-wrap]'),other=document.querySelector('[data-payment-other]');
    function syncPayment(){if(!payment||!otherWrap||!other)return;var show=payment.value==='OTHER';otherWrap.hidden=!show;other.required=show;if(!show)other.value='';}
    if(payment){payment.addEventListener('change',syncPayment);syncPayment();}

    var originalAmount=document.querySelector('[data-card-original-amount]'),discountPercent=document.querySelector('[name="discount_percentage"]'),calcOriginal=document.querySelector('[data-calc-original]'),calcDiscount=document.querySelector('[data-calc-discount]'),calcPercent=document.querySelector('[data-calc-percent]'),calcFinal=document.querySelector('[data-calc-final]');
    function money(value){return '₱'+Number(value||0).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});}
    function syncDiscountCalculation(){if(!originalAmount||!discountPercent)return;var original=Math.max(0,parseFloat(originalAmount.value)||0),percent=Math.min(100,Math.max(0,parseFloat(discountPercent.value)||0)),discount=Math.round((original*(percent/100)+Number.EPSILON)*100)/100,finalAmount=Math.round((Math.max(0,original-discount)+Number.EPSILON)*100)/100;if(calcOriginal)calcOriginal.textContent=money(original);if(calcDiscount)calcDiscount.textContent='- '+money(discount);if(calcPercent)calcPercent.textContent=percent.toFixed(2)+'%';if(calcFinal)calcFinal.textContent=money(finalAmount);}
    if(originalAmount&&discountPercent){originalAmount.addEventListener('input',syncDiscountCalculation);discountPercent.addEventListener('input',syncDiscountCalculation);syncDiscountCalculation();}

    var search=document.querySelector('[data-card-search]'),list=document.querySelector('[data-card-list]'),empty=document.querySelector('[data-card-no-match]');
    if(search&&list){search.addEventListener('input',function(){var term=String(search.value||'').trim().toLowerCase(),visible=0;list.querySelectorAll('[data-card-item]').forEach(function(item){var show=!term||String(item.getAttribute('data-search')||item.textContent||'').toLowerCase().indexOf(term)!==-1;item.hidden=!show;if(show)visible++;});if(empty)empty.hidden=visible>0||!term;});}

    document.querySelectorAll('[data-adl-decision-form]').forEach(function(form){form.addEventListener('submit',function(event){var submitter=event.submitter;var remarks=form.querySelector('[name="adl_remarks"]');if(submitter&&submitter.value==='DECLINED'&&remarks&&!String(remarks.value||'').trim()){event.preventDefault();remarks.required=true;remarks.focus();remarks.reportValidity();return;}if(remarks)remarks.required=false;});});

    document.querySelectorAll('[data-card-submit-form]').forEach(function(form){form.addEventListener('submit',function(event){if(event.defaultPrevented)return;if(!form.checkValidity())return;if(form.dataset.submitting==='1'){event.preventDefault();return;}form.dataset.submitting='1';window.setTimeout(function(){form.querySelectorAll('button[type="submit"]').forEach(function(btn){btn.disabled=true;});},0);});});
})();
</script>
</body>
</html>
