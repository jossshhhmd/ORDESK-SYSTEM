<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 63: Card Ticketing Branch Notification and Form Cleanup
ORDESK - Office Request & Dispatch System
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("CARD_TICKETING", "Only Billing and branch accounts can open Card Ticketing.");
ordesk_require_module_manage_on_post("CARD_TICKETING");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

$is_admin = $role === "ADMIN";
$is_billing = ($role === "STAFF" || $role === "MANAGER" || $role === "ADMIN") && ($department === "BILLING" || $department === "BILLING AND COLLECTION" || $is_admin);
$is_branch = $role === "RETAIL" && $branch !== "";

if (!$is_billing && !$is_branch) {
    ordesk_forbidden("Only Billing and branch accounts can open Card Ticketing.");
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

function getCardTicket($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM billing_card_tickets WHERE id = ? LIMIT 1");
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

function cardStatusClass($status) {
    $status = strtoupper((string)$status);
    if ($status === "APPROVED") return "green";
    if (in_array($status, ["PENDING", "FIRST_APPROVED"], true)) return "blue";
    if (in_array($status, ["REJECTED", "CANCELLED"], true)) return "red";
    return "gray";
}

function cardDisplayStatus($status) {
    $status = strtoupper((string)$status);
    $labels = [
        "PENDING" => "Pending",
        "FIRST_APPROVED" => "First Approved",
        "APPROVED" => "Approved",
        "REJECTED" => "Rejected",
        "CANCELLED" => "Cancelled"
    ];
    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function cardUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Card ticket attachment"
    );

    if (!$fileInfo) return ["", ""];

    $uploadDir = __DIR__ . "/uploads/card_ticketing";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "CARD-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/card_ticketing/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save card ticket attachment.");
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
            item_code TEXT NULL,
            terms_of_payment VARCHAR(160) NULL,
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
}

function cardLog($conn, $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO billing_card_ticket_logs (ticket_id, ticket_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "isssssis", $ticketId, $ticketNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
}

createCardTables($conn);

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];
$PAYMENT_TERMS = [
    "BDO STRAIGHT",
    "BDO INSTALLMENT 3 MONTHS",
    "BDO INSTALLMENT 6 MONTHS",
    "BDO INSTALLMENT 9 MONTHS",
    "BDO INSTALLMENT 12 MONTHS",
    "BPI STRAIGHT",
    "BPI INSTALLMENT",
    "PNB MC",
    "RCBC MC",
    "FOR CARD APPROVAL",
    "OTHERS"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_card_ticket" && ($is_branch || $is_billing)) {
        $request_branch = $is_branch ? $branch : strtoupper(trim($_POST["request_branch"] ?? ""));
        $customer_name = trim($_POST["customer_name"] ?? "");
        $branch_section = $is_branch ? $request_branch : trim($_POST["branch_section"] ?? "");
        $service_department = trim($_POST["service_department"] ?? "");
        $assisted_by = trim($_POST["assisted_by"] ?? "");
        $buddy_by = trim($_POST["buddy_by"] ?? "");
        $amount = floatval($_POST["amount"] ?? 0);
        $item_code = trim($_POST["item_code"] ?? "");
        $terms_of_payment = trim($_POST["terms_of_payment"] ?? "");

        if (!in_array($request_branch, $BRANCHES, true)) {
            cardFlash("error", "Please select a valid branch.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }

        if ($customer_name === "" && $amount <= 0 && $item_code === "") {
            cardFlash("error", "Please enter at least customer name, amount, or item code.");
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }

        try {
            [$attachment_path, $attachment_name] = cardUpload("file_attachment");
        } catch (Exception $e) {
            cardFlash("error", $e->getMessage());
            header("Location: card_ticketing.php?mode=submit");
            exit;
        }
        $ticket_no = "CARD-" . date("YmdHis") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $status = "PENDING";

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO billing_card_tickets
            (ticket_no, request_branch, customer_name, branch_section, service_department, assisted_by, buddy_by, amount, item_code, terms_of_payment, attachment_path, attachment_name, status, created_by, created_by_email, updated_by, updated_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "sssssssdsssssisis",
            $ticket_no,
            $request_branch,
            $customer_name,
            $branch_section,
            $service_department,
            $assisted_by,
            $buddy_by,
            $amount,
            $item_code,
            $terms_of_payment,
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
            cardLog($conn, $ticket_id, $ticket_no, "CREATE_CARD_TICKET", "", $status, "Card ticket submitted for Billing approval.", $user_id, $email);
            cardFlash("success", "Card ticket created successfully: " . $ticket_no);
        } else {
            cardFlash("error", "Failed to create card ticket: " . mysqli_error($conn));
        }

        header("Location: card_ticketing.php?mode=" . ($is_branch ? "my_cards" : "pending"));
        exit;
    }

    if ($action === "billing_approval" && $is_billing) {
        $ticket_id = intval($_POST["ticket_id"] ?? 0);
        $next_status = strtoupper(trim($_POST["next_status"] ?? ""));
        $approval_code = trim($_POST["approval_code"] ?? "");
        $remarks = trim($_POST["remarks"] ?? "");

        if (!in_array($next_status, ["FIRST_APPROVED", "APPROVED", "REJECTED", "CANCELLED"], true)) {
            cardFlash("error", "Invalid card ticket status.");
            header("Location: card_ticketing.php");
            exit;
        }

        $ticket = getCardTicket($conn, $ticket_id);
        if (!$ticket) {
            cardFlash("error", "Card ticket not found.");
            header("Location: card_ticketing.php");
            exit;
        }

        $old_status = $ticket["status"];
        $now = date("Y-m-d H:i:s");

        if ($next_status === "FIRST_APPROVED") {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE billing_card_tickets
                 SET status = ?, first_status = 'APPROVED', first_date = ?, first_approval_code = ?, first_approved_by = ?, first_approved_by_email = ?,
                     billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by = ?, updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "sssissisi", $next_status, $now, $approval_code, $user_id, $email, $remarks, $user_id, $email, $ticket_id);
        } elseif ($next_status === "APPROVED") {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE billing_card_tickets
                 SET status = ?, second_status = 'APPROVED', second_date = ?, second_approval_code = ?, second_approved_by = ?, second_approved_by_email = ?,
                     billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by = ?, updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "sssissisi", $next_status, $now, $approval_code, $user_id, $email, $remarks, $user_id, $email, $ticket_id);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE billing_card_tickets
                 SET status = ?, billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by = ?, updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssisi", $next_status, $remarks, $user_id, $email, $ticket_id);
        }

        if (mysqli_stmt_execute($stmt)) {
            cardLog($conn, $ticket_id, $ticket["ticket_no"], "BILLING_APPROVAL", $old_status, $next_status, $remarks . ($approval_code ? " | Code: " . $approval_code : ""), $user_id, $email);
            cardFlash("success", "Card ticket updated to " . cardDisplayStatus($next_status) . ".");
        } else {
            cardFlash("error", "Failed to update card ticket: " . mysqli_error($conn));
        }

        $returnMode = $next_status === "FIRST_APPROVED" ? "final_approval" : (strtoupper((string)$old_status) === "FIRST_APPROVED" ? "final_approval" : "pending");
        header("Location: card_ticketing.php?mode=" . $returnMode);
        exit;
    }
}

$mode = $_GET["mode"] ?? ($is_branch ? "submit" : "dashboard");

if ($is_branch) {
    $allowedBranchModes = ["submit", "my_cards", "approved", "history"];
    if (!in_array($mode, $allowedBranchModes, true)) $mode = "submit";
} else {
    $allowedBillingModes = ["dashboard", "pending", "first_approval", "final_approval", "approved", "rejected", "reports", "history"];
    if (!in_array($mode, $allowedBillingModes, true)) $mode = "pending";
    if ($mode === "dashboard") $mode = "pending";
}

$selected_id = intval($_GET["ticket_id"] ?? 0);
$selectedTicket = $selected_id > 0 ? getCardTicket($conn, $selected_id) : null;
if ($selectedTicket && $is_branch && strtoupper($selectedTicket["request_branch"]) !== $branch) $selectedTicket = null;

$success = getCardFlash("success");
$error = getCardFlash("error");

$totalCards = $is_branch ? cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch = ?", "s", $branch) : cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets");
$pendingCards = $is_branch ? cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch = ? AND status IN ('PENDING','FIRST_APPROVED')", "s", $branch) : cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status = 'PENDING'");
$finalCards = $is_branch ? cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch = ? AND status = 'FIRST_APPROVED'", "s", $branch) : cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status = 'FIRST_APPROVED'");
$approvedCards = $is_branch ? cardCountPrepared($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch = ? AND status = 'APPROVED'", "s", $branch) : cardCount($conn, "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status = 'APPROVED'");
$monthAmountRows = $is_branch
    ? cardRowsPrepared($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE request_branch = ? AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())", "s", $branch)
    : cardRows($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())");
$monthAmount = floatval($monthAmountRows[0]["total_amount"] ?? 0);

function getCardList($conn, $mode, $is_branch, $branch) {
    if ($is_branch) {
        if ($mode === "approved") return cardRowsPrepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch = ? AND status = 'APPROVED' ORDER BY updated_at DESC", "s", $branch);
        return cardRowsPrepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch = ? ORDER BY updated_at DESC LIMIT 100", "s", $branch);
    }

    if ($mode === "pending" || $mode === "first_approval") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status = 'PENDING' ORDER BY updated_at DESC");
    if ($mode === "final_approval") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status = 'FIRST_APPROVED' ORDER BY updated_at DESC");
    if ($mode === "approved") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status = 'APPROVED' ORDER BY updated_at DESC");
    if ($mode === "rejected") return cardRows($conn, "SELECT * FROM billing_card_tickets WHERE status IN ('REJECTED','CANCELLED') ORDER BY updated_at DESC");
    return cardRows($conn, "SELECT * FROM billing_card_tickets ORDER BY updated_at DESC LIMIT 100");
}

$ticketRows = in_array($mode, ["dashboard", "pending", "first_approval", "final_approval", "approved", "rejected", "my_cards"], true) ? getCardList($conn, $mode, $is_branch, $branch) : [];

// PATCH 249: Billing approval pages open the first waiting card automatically.
if (!$is_branch && !$selectedTicket && $selected_id <= 0 && in_array($mode, ["dashboard", "pending", "first_approval", "final_approval"], true) && count($ticketRows) > 0) {
    $selected_id = intval($ticketRows[0]["id"] ?? 0);
    if ($selected_id > 0) $selectedTicket = getCardTicket($conn, $selected_id);
}

$historyRows = $mode === "history" ? cardRows($conn, "SELECT * FROM billing_card_ticket_logs ORDER BY created_at DESC LIMIT 150") : [];
if ($is_branch && $mode === "history") {
    $historyRows = cardRowsPrepared(
        $conn,
        "SELECT l.* FROM billing_card_ticket_logs l JOIN billing_card_tickets t ON t.id = l.ticket_id WHERE t.request_branch = ? ORDER BY l.created_at DESC LIMIT 150",
        "s",
        $branch
    );
}

function renderCardTabs($is_branch, $mode) {
    if (!$is_branch) {
        $tabs = ["pending" => "Needs Action", "final_approval" => "Final Approval", "approved" => "Approved", "rejected" => "Rejected / Cancelled", "reports" => "Reports", "history" => "History"];
        echo '<div class="tabs billing-card-tabs">';
        foreach ($tabs as $key => $label) {
            $active = ($mode === $key || ($mode === "dashboard" && $key === "pending")) ? " active" : "";
            echo '<a class="tab' . $active . '" href="card_ticketing.php?mode=' . h($key) . '">' . h($label) . '</a>';
        }
        echo '</div>';
        return;
    }

    $tabs = ["submit" => "Submit Card Ticket", "my_cards" => "My Card Tickets", "approved" => "Approved Cards", "history" => "History"];
    echo '<form method="GET" action="card_ticketing.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:16px;box-shadow:0 8px 20px rgba(15,35,80,.05);margin-bottom:18px;">';
    echo '<div><label>View</label><select name="mode">';
    foreach ($tabs as $key => $label) {
        $selected = $mode === $key ? " selected" : "";
        echo '<option value="' . h($key) . '"' . $selected . '>' . h($label) . '</option>';
    }
    echo '</select></div>';
    echo '<button class="btn btn-primary" type="submit">Apply View</button>';
    echo '<span style="color:#667085;font-size:12px;font-weight:800;align-self:center;">' . h($tabs[$mode] ?? "Selected view") . ' shown below.</span>';
    echo '</form>';
}

function renderCardForm($is_branch, $branch, $BRANCHES, $PAYMENT_TERMS) {
    ?>
    <div class="panel">
        <h2>New Card Ticket</h2>
        <p class="panel-sub">Submit card approval details for Billing review. Attach supporting files when available.</p>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_card_ticket">
            <div class="form-grid">
                <?php if (!$is_branch): ?>
                    <div><label>Branch</label><select name="request_branch" required><option value="">Select Branch</option><?php foreach ($BRANCHES as $b): ?><option value="<?php echo h($b); ?>"><?php echo h($b); ?></option><?php endforeach; ?></select></div>
                <?php else: ?>
                    <div><label>Branch</label><input type="text" value="<?php echo h($branch); ?>" readonly></div>
                <?php endif; ?>
                <div><label>Customer Name</label><input type="text" name="customer_name" placeholder="Customer name"></div>
                <?php if (!$is_branch): ?>
                    <div><label>Branch / Section</label><input type="text" name="branch_section" placeholder="Example: Ocampo's - OFAR"></div>
                <?php endif; ?>
                <div><label>Service Department</label><input type="text" name="service_department" placeholder="Example: ADL - OCAMPOS"></div>
                <div><label>Assisted By</label><input type="text" name="assisted_by" placeholder="Employee / SA name"></div>
                <div><label>Buddy By</label><input type="text" name="buddy_by" placeholder="Buddy / verifier"></div>
                <div><label>Amount</label><input type="number" step="0.01" name="amount" placeholder="0.00"></div>
                <div><label>Terms of Payment</label><select name="terms_of_payment"><option value="">Select Terms</option><?php foreach ($PAYMENT_TERMS as $term): ?><option value="<?php echo h($term); ?>"><?php echo h($term); ?></option><?php endforeach; ?></select></div>
            </div>
            <label>Item Code / Details</label>
            <textarea name="item_code" placeholder="Item code/s, jewelry code, or transaction details..."></textarea>
            <label>File Attachment</label>
            <input type="file" name="file_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
            <div class="button-row"><button class="btn btn-primary" type="submit">Submit Card Ticket</button></div>
        </form>
    </div>
    <?php
}

function renderCardTable($rows, $is_branch) {
    if (!$is_branch) {
        ?>
        <div class="table-wrap billing-card-compact-wrap">
            <table class="billing-card-compact-table">
                <thead><tr><th>Ticket</th><th>Branch / Customer</th><th>Amount</th><th>Status</th><th>Updated</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (count($rows) > 0): foreach ($rows as $row): ?>
                    <tr>
                        <td><b><?php echo h($row["ticket_no"]); ?></b><br><small><?php echo h($row["terms_of_payment"] ?: "-"); ?></small></td>
                        <td><b><?php echo h($row["request_branch"]); ?></b><br><small><?php echo h($row["customer_name"] ?: "-"); ?></small></td>
                        <td>₱<?php echo number_format(floatval($row["amount"]), 2); ?></td>
                        <td><span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span></td>
                        <td><?php echo h(cardDate($row["updated_at"])); ?></td>
                        <td><a class="btn btn-light" href="card_ticketing.php?mode=<?php echo h($_GET["mode"] ?? "approved"); ?>&ticket_id=<?php echo intval($row["id"]); ?>&focus=action">Open</a></td>
                    </tr>
                <?php endforeach; else: ?><tr><td colspan="6" class="empty">No card tickets found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return;
    }
    ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Ticket No.</th><th>Status</th><th>Branch</th><th>Name</th><th>Amount</th><th>Terms</th><th>First Code</th><th>Final Code</th><th>Updated</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (count($rows) > 0): foreach ($rows as $row): ?>
                <tr>
                    <td><b><?php echo h($row["ticket_no"]); ?></b></td>
                    <td><span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span></td>
                    <td><?php echo h($row["request_branch"]); ?></td>
                    <td><?php echo h($row["customer_name"] ?: "-"); ?><br><small><?php echo h($row["assisted_by"] ?: ""); ?></small></td>
                    <td>₱<?php echo number_format(floatval($row["amount"]), 2); ?></td>
                    <td><?php echo h($row["terms_of_payment"] ?: "-"); ?></td>
                    <td><?php echo h($row["first_approval_code"] ?: "-"); ?></td>
                    <td><?php echo h($row["second_approval_code"] ?: "-"); ?></td>
                    <td><?php echo h(cardDate($row["updated_at"])); ?></td>
                    <td><a class="btn btn-primary" href="card_ticketing.php?mode=<?php echo h($_GET["mode"] ?? "my_cards"); ?>&ticket_id=<?php echo intval($row["id"]); ?>">View Details</a></td>
                </tr>
            <?php endforeach; else: ?><tr><td colspan="10" class="empty">No card tickets found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderBillingCardQueue($rows, $selectedId) {
    ?>
    <section class="panel billing-card-queue">
        <div class="billing-card-queue-head"><div><h2>Needs Action</h2><p>Card tickets waiting for Billing review.</p></div><span class="pill blue"><?php echo count($rows); ?></span></div>
        <input type="search" class="billing-card-search" placeholder="Search ticket, branch, customer..." data-billing-card-search autocomplete="off">
        <div class="billing-card-queue-list" data-billing-card-list>
            <?php if (count($rows) > 0): foreach ($rows as $row): ?>
                <?php
                $id = intval($row["id"] ?? 0);
                $mode = strtoupper((string)($row["status"] ?? "")) === "FIRST_APPROVED" ? "final_approval" : "pending";
                $search = strtolower(implode(" ", [(string)$row["ticket_no"], (string)$row["request_branch"], (string)$row["customer_name"], (string)$row["status"], (string)$row["terms_of_payment"]]));
                ?>
                <a class="billing-card-queue-item <?php echo $id === intval($selectedId) ? "active" : ""; ?>" href="card_ticketing.php?mode=<?php echo h($mode); ?>&ticket_id=<?php echo $id; ?>&focus=action#card-billing-action" data-billing-card-item data-search="<?php echo h($search); ?>">
                    <span class="billing-card-queue-copy"><strong><?php echo h($row["ticket_no"]); ?></strong><small><?php echo h($row["request_branch"]); ?> • <?php echo h($row["customer_name"] ?: "No customer name"); ?></small><small>₱<?php echo number_format(floatval($row["amount"]), 2); ?> • <?php echo h($row["terms_of_payment"] ?: "No terms"); ?></small></span>
                    <span class="pill <?php echo h(cardStatusClass($row["status"])); ?>"><?php echo h(cardDisplayStatus($row["status"])); ?></span><span class="billing-card-arrow">›</span>
                </a>
            <?php endforeach; else: ?>
                <div class="empty">No card approval is waiting right now.</div>
            <?php endif; ?>
        </div>
        <div class="empty" data-billing-card-no-match hidden>No matching card ticket.</div>
    </section>
    <?php
}

function renderCardDetails($conn, $ticket, $is_billing) {
    if (!$ticket) {
        if ($is_billing) echo '<section class="panel billing-card-detail"><div class="empty">No card approval selected.</div></section>';
        return;
    }
    $logs = cardRowsPrepared($conn, "SELECT * FROM billing_card_ticket_logs WHERE ticket_id = ? ORDER BY created_at DESC LIMIT 8", "i", intval($ticket["id"]));
    $status = strtoupper(trim((string)($ticket["status"] ?? "")));
    $approvalNext = $status === "FIRST_APPROVED" ? "APPROVED" : "FIRST_APPROVED";
    $approvalLabel = $status === "FIRST_APPROVED" ? "Final Approve" : "First Approve";
    $isImageAttachment = !empty($ticket["attachment_path"]) && (strpos(strtolower((string)($ticket["attachment_type"] ?? "")), "image/") === 0 || preg_match('/\.(jpe?g|png|webp|gif)$/i', (string)$ticket["attachment_path"]));
    ?>
    <section class="panel <?php echo $is_billing ? "billing-card-detail" : ""; ?>" <?php echo $is_billing ? 'id="card-billing-action"' : ''; ?>>
        <?php if ($is_billing): ?><div class="card-direct-note">Opened from the queue or notification — Billing action is ready here.</div><?php endif; ?>
        <div class="panel-head"><div><h2>Card Ticket Details</h2><p><?php echo h($ticket["ticket_no"]); ?> • <?php echo h($ticket["request_branch"]); ?></p></div><span class="pill <?php echo h(cardStatusClass($ticket["status"])); ?>"><?php echo h(cardDisplayStatus($ticket["status"])); ?></span></div>

        <?php if ($is_billing && in_array($status, ["PENDING", "FIRST_APPROVED"], true)): ?>
            <div class="form-card card-billing-action-card">
                <div><h3>Billing Approval</h3><p>Review the key details below, then complete the current approval step.</p></div>
                <form method="POST" class="card-action-form" data-card-action-form>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="billing_approval">
                    <input type="hidden" name="ticket_id" value="<?php echo intval($ticket["id"]); ?>">
                    <div><label>Approval Code</label><input type="text" name="approval_code" placeholder="Example: CRD430"></div>
                    <div><label>Remarks</label><input type="text" name="remarks" placeholder="Optional remarks"></div>
                    <div class="card-decision-buttons">
                        <button class="btn btn-primary" type="submit" name="next_status" value="<?php echo h($approvalNext); ?>"><?php echo h($approvalLabel); ?></button>
                        <button class="btn btn-reject" type="submit" name="next_status" value="REJECTED">Reject</button>
                        <button class="btn btn-light" type="submit" name="next_status" value="CANCELLED">Cancel</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="details-grid billing-card-summary">
            <div class="detail-box"><label>Customer</label><b><?php echo h($ticket["customer_name"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Amount</label><b>₱<?php echo number_format(floatval($ticket["amount"]), 2); ?></b></div>
            <div class="detail-box"><label>Terms</label><b><?php echo h($ticket["terms_of_payment"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Assisted By</label><b><?php echo h($ticket["assisted_by"] ?: "-"); ?></b></div>
        </div>
        <div class="card-detail-main">
            <div>
                <div class="note-box"><b>Item Code / Details</b><p><?php echo nl2br(h($ticket["item_code"] ?: "-")); ?></p></div>
                <div class="note-box"><b>Service Department</b><p><?php echo h($ticket["service_department"] ?: "-"); ?><?php if (!empty($ticket["branch_section"])): ?> • <?php echo h($ticket["branch_section"]); ?><?php endif; ?></p></div>
            </div>
            <div class="card-proof-box">
                <b>File Attachment</b>
                <?php if (!empty($ticket["attachment_path"])): ?>
                    <?php if ($isImageAttachment): ?><a href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank"><img src="<?php echo h($ticket["attachment_path"]); ?>" alt="Card ticket attachment preview"></a><?php endif; ?>
                    <a class="btn btn-light" href="<?php echo h($ticket["attachment_path"]); ?>" target="_blank">Open Attachment</a>
                    <small><?php echo h($ticket["attachment_name"]); ?></small>
                <?php else: ?><span class="pill gray">No Attachment</span><?php endif; ?>
            </div>
        </div>

        <details class="card-secondary-details">
            <summary>Approval Details</summary>
            <div class="details-grid approval-grid">
                <div class="detail-box"><label>First Status</label><b><?php echo h($ticket["first_status"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>First Date</label><b><?php echo h(cardDate($ticket["first_date"])); ?></b></div>
                <div class="detail-box"><label>First Code</label><b><?php echo h($ticket["first_approval_code"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>First By</label><b><?php echo h($ticket["first_approved_by_email"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Final Status</label><b><?php echo h($ticket["second_status"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Final Date</label><b><?php echo h(cardDate($ticket["second_date"])); ?></b></div>
                <div class="detail-box"><label>Final Code</label><b><?php echo h($ticket["second_approval_code"] ?: "-"); ?></b></div>
                <div class="detail-box"><label>Final By</label><b><?php echo h($ticket["second_approved_by_email"] ?: "-"); ?></b></div>
            </div>
            <div class="note-box"><b>Billing Remarks</b><p><?php echo nl2br(h(trim($ticket["billing_remarks"]) ?: "-")); ?></p></div>
        </details>

        <?php if (count($logs) > 0): ?>
            <details class="card-secondary-details"><summary>Recent Movements</summary><div class="card-log-list">
            <?php foreach ($logs as $log): ?><div class="response-card"><b><?php echo h($log["action"]); ?></b><small><?php echo h(cardDate($log["created_at"])); ?> • <?php echo h($log["user_email"]); ?></small><p><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?><br><?php echo nl2br(h($log["details"] ?: "")); ?></p></div><?php endforeach; ?>
            </div></details>
        <?php endif; ?>
    </section>
    <?php
}

function renderCardReports($conn) {
    $branchRows = cardRows($conn, "SELECT request_branch, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets GROUP BY request_branch ORDER BY total_amount DESC");
    $termsRows = cardRows($conn, "SELECT terms_of_payment, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM billing_card_tickets WHERE terms_of_payment IS NOT NULL AND terms_of_payment <> '' GROUP BY terms_of_payment ORDER BY total_count DESC");
    ?>
    <div class="report-grid">
        <div class="panel"><h2>Branch Summary</h2><p class="panel-sub">Card tickets grouped by branch.</p><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Tickets</th><th>Total Amount</th></tr></thead><tbody><?php foreach ($branchRows as $row): ?><tr><td><b><?php echo h($row["request_branch"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td>₱<?php echo number_format(floatval($row["total_amount"]), 2); ?></td></tr><?php endforeach; ?><?php if (count($branchRows) === 0): ?><tr><td colspan="3" class="empty">No branch summary yet.</td></tr><?php endif; ?></tbody></table></div></div>
        <div class="panel"><h2>Payment Terms Summary</h2><p class="panel-sub">Card tickets grouped by payment terms.</p><div class="table-wrap"><table><thead><tr><th>Terms</th><th>Tickets</th><th>Total Amount</th></tr></thead><tbody><?php foreach ($termsRows as $row): ?><tr><td><b><?php echo h($row["terms_of_payment"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td>₱<?php echo number_format(floatval($row["total_amount"]), 2); ?></td></tr><?php endforeach; ?><?php if (count($termsRows) === 0): ?><tr><td colspan="3" class="empty">No payment terms summary yet.</td></tr><?php endif; ?></tbody></table></div></div>
    </div>
    <?php
}

function renderCardHistory($historyRows) {
    ?>
    <div class="panel"><h2>Card Ticketing History</h2><p class="panel-sub">Important movements only.</p><div class="table-wrap billing-card-history-wrap"><table class="billing-card-history-table"><thead><tr><th>Date</th><th>Ticket No.</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead><tbody><?php foreach ($historyRows as $log): ?><tr><td><?php echo h(cardDate($log["created_at"])); ?></td><td><b><?php echo h($log["ticket_no"]); ?></b></td><td><span class="pill gray"><?php echo h($log["action"]); ?></span></td><td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td><td><?php echo h($log["details"]); ?></td><td><?php echo h($log["user_email"]); ?></td></tr><?php endforeach; ?><?php if (count($historyRows) === 0): ?><tr><td colspan="6" class="empty">No card ticket history yet.</td></tr><?php endif; ?></tbody></table></div></div>
    <?php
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
<title>Card Ticketing | ORDESK</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
*{box-sizing:border-box;font-family:Arial,sans-serif!important;letter-spacing:normal!important}:root{--blue:#244a95;--muted:#667085;--line:#e1e8f7}body{margin:0;background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%);color:#17233c}.main{margin-left:260px;padding:30px}.topbar{background:#fff;border:1px solid var(--line);border-radius:22px;padding:26px 28px;box-shadow:0 10px 30px rgba(0,0,0,.06);margin-bottom:18px;display:flex;justify-content:space-between;align-items:flex-start;gap:18px;flex-wrap:wrap}.topbar h1{margin:0;color:var(--blue);font-size:32px;font-weight:700}.topbar p{margin:9px 0 0;color:var(--muted);font-weight:600;line-height:1.45}.topbar-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:18px}.stat-card,.panel,.form-card{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 8px 25px rgba(0,0,0,.06)}.stat-card{padding:20px;min-height:120px}.stat-card h3{margin:0 0 12px;color:#344054;font-size:14px;font-weight:700}.stat-card p{margin:0;color:var(--blue);font-size:28px;font-weight:800}.stat-card small{display:block;margin-top:8px;color:var(--muted);font-size:12px;font-weight:600}.tabs{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:18px}.tab{padding:12px 16px;border-radius:14px;text-decoration:none;border:1px solid #dce7fa;background:#fff;color:var(--blue);font-weight:800;box-shadow:0 5px 15px rgba(0,0,0,.04)}.tab.active{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff;border-color:transparent}.panel{padding:24px;margin-bottom:18px}.panel h2{margin:0;color:var(--blue);font-size:22px;font-weight:700}.panel h3,.form-card h3{color:var(--blue);margin:0 0 12px}.panel-sub{margin:8px 0 18px;color:var(--muted);font-weight:600;font-size:13px;line-height:1.4}.message,.error{border-radius:16px;padding:14px 18px;margin-bottom:16px;font-weight:800;border:1px solid transparent}.message{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.error{background:#ffe5e5;color:#b00020;border-color:#ffcaca}.pill{display:inline-flex;align-items:center;justify-content:center;padding:7px 11px;border-radius:999px;font-size:12px;font-weight:800;border:1px solid transparent}.blue{background:#edf3ff;color:#244a95;border-color:#dce7fa}.green{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.red{background:#ffe9e9;color:#9b1c1c;border-color:#ffd1d1}.gray{background:#eef1f6;color:#334155;border-color:#dbe3ef}label{display:block;color:#344054;font-size:12px;font-weight:800;margin:14px 0 7px}input,select,textarea{width:100%;border:1px solid #d5dce8;border-radius:12px;padding:12px 13px;outline:none;background:#fff;color:#111827}textarea{min-height:95px;resize:vertical}input:focus,select:focus,textarea:focus{border-color:#2e5dbd;box-shadow:0 0 0 3px rgba(46,93,189,.12)}.form-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.button-row,.actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:14px}.btn{border:none;border-radius:12px;padding:11px 15px;cursor:pointer;font-weight:800;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap;font-size:13px}.btn-primary{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff}.btn-light{background:#eef3fb;color:#244a95}.table-wrap{overflow-x:auto;border:1px solid #edf2ff;border-radius:16px}table{width:100%;min-width:1120px;border-collapse:collapse}th{background:#edf3ff;color:var(--blue);text-align:left;padding:14px;font-size:12px;text-transform:uppercase;font-weight:800}td{padding:14px;border-bottom:1px solid #eef1f5;color:#334155;font-size:13px;font-weight:600;vertical-align:top}tr:nth-child(even) td{background:#fbfdff}.empty{text-align:center;padding:28px;color:var(--muted);font-weight:800}.panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}.panel-head p{margin:6px 0 0;color:var(--muted);font-weight:700}.details-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:14px}.detail-box{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px}.detail-box label{margin:0 0 6px;color:#667085;text-transform:uppercase}.detail-box b{color:#0b2453}.note-box{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px;margin-top:12px}.note-box b{color:var(--blue)}.note-box p{color:#334155;font-weight:600;line-height:1.45;margin:8px 0 0}.form-card{padding:18px;margin-top:16px}.action-form{display:grid;grid-template-columns:210px 180px 1fr auto;gap:12px;align-items:end}.response-card{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px;margin-top:10px}.response-card small{display:block;color:#667085;font-weight:700;margin-top:4px}.response-card p{color:#334155;line-height:1.45;font-weight:600}.subheading{margin-top:18px!important}.report-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px}@media(max-width:1200px){.cards,.form-grid,.details-grid,.report-grid{grid-template-columns:repeat(2,1fr)}.action-form{grid-template-columns:1fr}}@media(max-width:760px){.main{margin-left:0;padding:18px}.cards,.form-grid,.details-grid,.report-grid{grid-template-columns:1fr}.topbar h1{font-size:27px}}

/* PATCH 249: Card approvals use the same direct Billing work pattern. */
.billing-card-tabs{margin-bottom:18px}.billing-card-action-center{display:grid;grid-template-columns:minmax(320px,.8fr) minmax(0,1.55fr);gap:16px;align-items:start;margin-bottom:18px}.billing-card-queue{padding:0;margin:0;overflow:hidden;position:sticky;top:16px;min-width:0}.billing-card-queue-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;padding:18px 18px 12px;border-bottom:1px solid #edf2ff}.billing-card-queue-head h2{font-size:19px}.billing-card-queue-head p{margin:5px 0 0;font-size:11px;color:#667085;font-weight:700}.billing-card-search{width:calc(100% - 32px);margin:12px 16px;padding:10px 12px;font-size:12px}.billing-card-queue-list{max-height:calc(100vh - 310px);overflow-y:auto}.billing-card-queue-item{position:relative;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px 10px;align-items:center;padding:13px 34px 13px 16px;border-bottom:1px solid #edf2ff;text-decoration:none;color:inherit;background:#fff}.billing-card-queue-item:hover{background:#f8fbff}.billing-card-queue-item.active{background:#f3f7ff;box-shadow:inset 4px 0 0 #2e5dbd}.billing-card-queue-copy{min-width:0}.billing-card-queue-copy strong{display:block;color:#244a95;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.billing-card-queue-copy small{display:block;margin-top:3px;color:#667085;font-size:10px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.billing-card-queue-item .pill{font-size:10px;padding:5px 8px;white-space:nowrap}.billing-card-arrow{position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:22px;color:#244a95}.billing-card-detail{margin:0;min-width:0;scroll-margin-top:16px}.card-direct-note{margin:-4px 0 14px;padding:10px 12px;border:1px solid #dce7fa;border-radius:12px;background:#f5f8ff;color:#244a95;font-size:11px;font-weight:800}.card-billing-action-card{display:grid;grid-template-columns:minmax(170px,.55fr) minmax(0,1.45fr);gap:14px;align-items:center;margin:0 0 14px;padding:14px;border-color:#cfe0fb;background:#fbfdff}.card-billing-action-card h3{margin:0 0 4px}.card-billing-action-card p{margin:0;color:#667085;font-size:10px;font-weight:700}.card-action-form{display:grid;grid-template-columns:minmax(120px,.6fr) minmax(160px,1fr) auto;gap:9px;align-items:end}.card-action-form label{margin-top:0}.card-decision-buttons{display:flex;gap:7px;align-items:center;flex-wrap:nowrap}.card-decision-buttons .btn{padding:10px 11px;font-size:11px}.btn-reject{background:#dc2f45;color:#fff}.billing-card-summary{grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:12px}.billing-card-summary .detail-box{padding:12px}.billing-card-summary b{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.card-detail-main{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(210px,.75fr);gap:12px;align-items:stretch;margin-bottom:12px}.card-detail-main .note-box{margin-top:0;margin-bottom:9px}.card-proof-box{display:flex;flex-direction:column;gap:8px;border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:13px;min-width:0}.card-proof-box>b{color:#244a95}.card-proof-box img{display:block;width:100%;max-height:190px;object-fit:contain;border:1px solid #e6ebf4;border-radius:10px;background:#fff}.card-proof-box small{color:#667085;font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.card-secondary-details{border:1px solid #e1e8f7;border-radius:14px;background:#fff;margin-top:9px;overflow:hidden}.card-secondary-details>summary{cursor:pointer;list-style:none;padding:12px 14px;color:#244a95;font-size:12px;font-weight:900;background:#fbfdff}.card-secondary-details>summary::-webkit-details-marker{display:none}.card-secondary-details>summary:after{content:'⌄';float:right}.card-secondary-details[open]>summary:after{transform:rotate(180deg)}.card-secondary-details .details-grid,.card-secondary-details .note-box,.card-log-list{margin:12px}.card-secondary-details .approval-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.card-log-list .response-card{margin-top:8px}.billing-card-detail .table-wrap{overflow-x:hidden}.billing-card-detail table{min-width:0}
.billing-card-compact-wrap,.billing-card-history-wrap{overflow-x:hidden}.billing-card-compact-table,.billing-card-history-table{min-width:0!important;width:100%;table-layout:auto}.billing-card-compact-table th,.billing-card-compact-table td,.billing-card-history-table th,.billing-card-history-table td{padding:11px 10px}.billing-card-compact-table .pill,.billing-card-history-table .pill{white-space:nowrap;font-size:10px;padding:5px 8px}.billing-card-history-table td{font-size:11px;overflow-wrap:anywhere}
@media(max-width:1180px){.billing-card-action-center{grid-template-columns:1fr}.billing-card-queue{position:relative;top:auto}.billing-card-queue-list{max-height:360px}.card-billing-action-card{grid-template-columns:1fr}.card-action-form{grid-template-columns:1fr 1fr}.card-decision-buttons{grid-column:1/-1}.billing-card-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:720px){.card-action-form,.billing-card-summary,.card-detail-main,.card-secondary-details .approval-grid{grid-template-columns:1fr}.card-decision-buttons{flex-wrap:wrap}}
</style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $is_branch ? h($branch . " Card Ticketing") : "Card Ticketing"; ?></h1>
            <p><?php echo $is_branch ? "Submit and track card approval tickets connected to your branch." : "Review card tickets, approval codes, payment terms, and branch card transactions."; ?></p>
        </div>
        <div class="topbar-actions"><span class="pill blue"><?php echo $is_branch ? "BRANCH" : "BILLING"; ?></span><span class="pill gray"><?php echo h($is_branch ? $branch : ($full_name ?: $email)); ?></span></div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="cards">
        <div class="stat-card"><h3>Total Amount</h3><p>₱<?php echo number_format($monthAmount, 2); ?></p><small><?php echo date("F Y"); ?></small></div>
        <div class="stat-card"><h3>Card Tickets</h3><p><?php echo intval($totalCards); ?></p><small><?php echo $is_branch ? "Your branch records" : "All branch records"; ?></small></div>
        <div class="stat-card"><h3><?php echo $is_branch ? "Pending" : "For First Approval"; ?></h3><p><?php echo intval($pendingCards); ?></p><small>Needs Billing review</small></div>
        <div class="stat-card"><h3>Approved</h3><p><?php echo intval($approvedCards); ?></p><small>Final approved cards</small></div>
    </div>

    <?php renderCardTabs($is_branch, $mode); ?>

    <?php if ($mode === "submit"): ?>
        <?php renderCardForm($is_branch, $branch, $BRANCHES, $PAYMENT_TERMS); ?>
    <?php elseif (!$is_branch && $mode === "reports"): ?>
        <?php renderCardReports($conn); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderCardHistory($historyRows); ?>
    <?php else: ?>
        <?php if ($is_billing && in_array($mode, ["dashboard","pending","first_approval","final_approval"], true)): ?>
            <div class="billing-card-action-center">
                <?php renderBillingCardQueue($ticketRows, $selected_id); ?>
                <?php renderCardDetails($conn, $selectedTicket, true); ?>
            </div>
        <?php else: ?>
            <div class="panel">
                <div class="panel-head">
                    <div>
                        <h2><?php
                            if ($mode === "approved") echo "Approved Cards";
                            elseif ($mode === "rejected") echo "Rejected / Cancelled";
                            elseif ($mode === "my_cards") echo "My Card Tickets";
                            else echo $is_branch ? "Card Tickets" : "Card Ticketing";
                        ?></h2>
                        <p>Card approval records based on your selected workspace.</p>
                    </div>
                    <?php if ($is_branch): ?><a class="btn btn-primary" href="card_ticketing.php?mode=submit">+ New Card Ticket</a><?php endif; ?>
                </div>
                <?php renderCardTable($ticketRows, $is_branch); ?>
            </div>
            <?php if ($selectedTicket): ?><?php renderCardDetails($conn, $selectedTicket, $is_billing); ?><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
(function(){
    var search=document.querySelector('[data-billing-card-search]'),list=document.querySelector('[data-billing-card-list]'),empty=document.querySelector('[data-billing-card-no-match]');
    if(search&&list){search.addEventListener('input',function(){var term=String(search.value||'').trim().toLowerCase(),visible=0;list.querySelectorAll('[data-billing-card-item]').forEach(function(item){var show=!term||String(item.getAttribute('data-search')||item.textContent||'').toLowerCase().indexOf(term)!==-1;item.hidden=!show;if(show)visible++;});if(empty)empty.hidden=visible>0||!term;});}
    if(new URLSearchParams(window.location.search).get('focus')==='action'){window.setTimeout(function(){var target=document.getElementById('card-billing-action');if(target&&target.scrollIntoView)target.scrollIntoView({behavior:'smooth',block:'start'});},160);}
    document.querySelectorAll('[data-card-action-form]').forEach(function(form){form.addEventListener('submit',function(event){if(form.dataset.submitting==='1'){event.preventDefault();return;}if(!form.checkValidity())return;form.dataset.submitting='1';form.querySelectorAll('button[type="submit"]').forEach(function(btn){btn.disabled=true;});if(event.submitter)event.submitter.textContent='Saving...';});});
})();
</script>
</body>
</html>
