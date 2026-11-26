<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 75: Audit Adjustment Tracker
ORDESK - Office Request & Dispatch System
- Audit adjustment workflow from Audit manual monitoring process
- Separate tracker for adjustment requests, proof attachments, reports, and locked final statuses
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("AUDIT", "Only Audit accounts can open Adjustment Tracker.");
ordesk_require_module_manage_on_post("AUDIT");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");

$is_admin = $role === "ADMIN";
$is_audit = (in_array(ordesk_effective_role(), ["STAFF", "MANAGER"], true) || $role === "ADMIN") && (($department === "AUDIT" || ordesk_parent_manager_covers(['AUDIT'])) || $is_admin); // V2.686: TC = MANAGER

if (!$is_audit) {
    ordesk_forbidden("Only Audit accounts can open Adjustment Tracker.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function adjFlash($type, $message) {
    $_SESSION["audit_adj_" . $type] = $message;
}

function getAdjFlash($type) {
    $key = "audit_adj_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function adjTableExists($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function adjCount($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function adjRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function adjPreparedRows($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function adjDateOrNull($value) {
    $value = trim((string)$value);
    if ($value === "") return null;
    $ts = strtotime($value);
    return $ts ? date("Y-m-d", $ts) : null;
}

function adjDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y, h:i A", $ts) : $value;
}

function adjStatusClass($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ["APPROVED", "POSTED", "COMPLETED"], true)) return "green";
    if ($status === "FOR_REVIEW") return "blue";
    if (in_array($status, ["DRAFT", "DISPUTED"], true)) return "orange";
    if ($status === "CANCELLED") return "red";
    return "gray";
}

function adjDisplayStatus($status) {
    return ucwords(strtolower(str_replace("_", " ", (string)$status)));
}

function adjFinalStatuses() {
    return ["APPROVED", "POSTED", "COMPLETED", "CANCELLED"];
}

function adjIsFinal($status) {
    return in_array(strtoupper((string)$status), adjFinalStatuses(), true);
}

function adjUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Adjustment proof"
    );

    if (!$fileInfo) {
        return ["", ""];
    }

    $uploadDir = __DIR__ . "/uploads/audit_adjustments";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "ADJ-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/audit_adjustments/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save adjustment proof.");
}

function createAdjustmentTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_adjustments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            adjustment_no VARCHAR(70) NOT NULL UNIQUE,
            status VARCHAR(40) NOT NULL DEFAULT 'DRAFT',
            posted_month VARCHAR(30) NULL,
            adjustment_created_date DATE NULL,
            adjustment_posted_date DATE NULL,
            findings_of VARCHAR(80) NULL,
            area_section VARCHAR(120) NULL,
            company VARCHAR(80) NULL,
            transacting_branch VARCHAR(80) NULL,
            warehouse_to_adjust VARCHAR(80) NULL,
            reason_of_adjustment VARCHAR(160) NULL,
            adjustment_type VARCHAR(160) NULL,
            ref_code VARCHAR(120) NULL,
            ref_no VARCHAR(120) NULL,
            sku_count INT NOT NULL DEFAULT 0,
            item_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            proof_path VARCHAR(255) NULL,
            proof_name VARCHAR(255) NULL,
            remarks TEXT NULL,
            encoded_by INT NULL,
            encoded_by_email VARCHAR(160) NULL,
            reviewed_by INT NULL,
            reviewed_by_email VARCHAR(160) NULL,
            approved_by INT NULL,
            approved_by_email VARCHAR(160) NULL,
            approved_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_posted_month (posted_month),
            INDEX idx_transacting_branch (transacting_branch),
            INDEX idx_warehouse (warehouse_to_adjust),
            INDEX idx_reason (reason_of_adjustment),
            INDEX idx_adjustment_type (adjustment_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_adjustment_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            adjustment_id INT NULL,
            adjustment_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(40) NULL,
            new_status VARCHAR(40) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_adjustment_id (adjustment_id),
            INDEX idx_adjustment_no (adjustment_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function getAdjustment($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM audit_adjustments WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function adjLog($conn, $id, $no, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO audit_adjustment_logs (adjustment_id, adjustment_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "isssssis", $id, $no, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
}

createAdjustmentTables($conn);

$MONTHS = ["JANUARY", "FEBRUARY", "MARCH", "APRIL", "MAY", "JUNE", "JULY", "AUGUST", "SEPTEMBER", "OCTOBER", "NOVEMBER", "DECEMBER"];
$FINDINGS_OF = ["AUDIT", "RETAIL", "ONLINE", "SM", "PROD", "BILLING", "OFJI"];
$AREAS = ["MM1", "MM2", "MM3", "SOUTH", "NORTH", "VISAYAS", "MINDANAO", "OFJI", "SW SM", "SW PROD", "OFJI SM", "OFJI PROD", "SW ONLINE", "OFJI ONLINE", "BILLING"];
$COMPANIES = ["SW", "OCAMPOS"];
$BRANCHES = ["ALTC", "ANGO", "ASIA", "BACO", "BALI", "BICU", "BTGS", "CENT", "CLRK", "DSMA", "ERMI", "FAR3", "FILI", "FISH", "GALE", "GEN3", "GLOR", "HAB2", "HILS", "INTRANSIT", "JARO", "JOSE", "KINA", "LCNA", "LIM2", "LIP2", "LZRO", "MAIN", "MAN2", "MANI", "MEGA", "MERD", "MERD OFJI", "MKT2", "MLAO", "MRKT", "NAGA", "NOMA", "NOVA", "OBIC", "OFAR", "OFJI", "OGAL", "OMEG", "OMOA", "ONLINE", "ORMI", "PAMP", "PITX", "POLO", "PROD", "ROSA", "SBAC", "SCAB", "SCBU", "SCDO", "SCT3", "SDAV", "SGEN", "SIDE", "SILO", "SLOWSW", "SMBB", "SMLU", "SNAG", "SOUT", "SPAB", "STAR", "STAY", "STLU", "SWHO", "TIKTOK", "TNZA", "TRIO", "VENI"];
$WAREHOUSES = ["ACQUI", "ALTC", "ANGO", "ASIA", "BACO", "BALI", "BICU", "BTGS", "CENT", "CLRK", "CONSIGNMENT", "DSMA", "ERMI", "FAR3", "FILI", "FISH", "GALE", "GEN3", "GLOR", "HAB2", "HILS", "INTRANSIT", "JARO", "JOSE", "KINA", "LCNA", "LIM2", "LIP2", "LZRO", "MAIN", "MAN2", "MANI", "MEGA", "MERD", "MERD OFJI", "MKT2", "MLAO", "MRKT", "NAGA", "NOMA", "NOVA", "OBIC", "OFAR", "OFJI CONSIGNMENT", "OFJI", "OFJI ONLINE", "OGAL", "OMEG", "OMOA", "ONLINE", "ORMI", "PAMP", "PITX", "POLO", "PROD", "ROSA", "SBAC", "SCAB", "SCBU", "SCDO", "SCT3", "SDAV", "SDEFSW", "SGEN", "SHOPIFY", "SIDE", "SILO", "SLOWSW", "SMBB", "SMLU", "SNAG", "SOUT", "SPAB", "STAR", "STAY", "STLU", "SWHO", "TIKTOK", "TNZA", "TRIO", "VENI"];
$REASONS = ["CHANGE CODE", "FOR UPLOAD", "LOST ITEM", "NEGATIVE TO BRANCH", "P.O POSITIVE", "REVERSAL", "SALES (ONLINE)", "SALES RETURN (ONLINE)", "SALES RETURN (RETAIL)", "SR (SALES REPLACEMENT)", "SR (STOCKS REPLACEMENT)", "UN ENCODED SALES", "WRONG ENCODED SALES"];
$ADJUSTMENT_TYPES = ["FUP-", "FUP+", "CASH SALES INTEGRATED", "CC-IN", "CC-OUT", "CONS - IN", "CONS - OUT", "DISC - IN", "DISC - OUT", "FREEBIES", "P.O (INTEGRATED)", "RM - IN", "RM - OUT", "SALES RETURNS (INTEGRATED)", "SR (STOCKS REPLACEMENT)"];
$STATUSES = ["DRAFT", "FOR_REVIEW", "APPROVED", "DISPUTED", "POSTED", "COMPLETED", "CANCELLED"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_adjustment") {
        $posted_month = strtoupper(trim($_POST["posted_month"] ?? ""));
        $created_date = adjDateOrNull($_POST["adjustment_created_date"] ?? "");
        $posted_date = adjDateOrNull($_POST["adjustment_posted_date"] ?? "");
        $findings_of = strtoupper(trim($_POST["findings_of"] ?? ""));
        $area_section = trim($_POST["area_section"] ?? "");
        $company = trim($_POST["company"] ?? "");
        $transacting_branch = strtoupper(trim($_POST["transacting_branch"] ?? ""));
        $warehouse_to_adjust = strtoupper(trim($_POST["warehouse_to_adjust"] ?? ""));
        $reason = trim($_POST["reason_of_adjustment"] ?? "");
        $type = trim($_POST["adjustment_type"] ?? "");
        $ref_code = trim($_POST["ref_code"] ?? "");
        $ref_no = trim($_POST["ref_no"] ?? "");
        $sku_count = intval($_POST["sku_count"] ?? 0);
        $item_qty = floatval($_POST["item_qty"] ?? 0);
        $total_amount = floatval($_POST["total_amount"] ?? 0);
        $remarks = trim($_POST["remarks"] ?? "");
        $submit_mode = $_POST["submit_mode"] ?? "for_review";
        $status = $submit_mode === "save_draft" ? "DRAFT" : "FOR_REVIEW";

        if ($posted_month === "" || $findings_of === "" || $reason === "" || $type === "") {
            adjFlash("error", "Please complete posted month, findings of, reason, and adjustment type.");
            header("Location: audit_adjustments.php?mode=new");
            exit;
        }

        try {
            [$proof_path, $proof_name] = adjUpload("proof");
        } catch (Exception $e) {
            adjFlash("error", $e->getMessage());
            header("Location: audit_adjustments.php?mode=new");
            exit;
        }

        $adjustment_no = "ADJ-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_adjustments
            (adjustment_no, status, posted_month, adjustment_created_date, adjustment_posted_date, findings_of, area_section, company, transacting_branch, warehouse_to_adjust, reason_of_adjustment, adjustment_type, ref_code, ref_no, sku_count, item_qty, total_amount, proof_path, proof_name, remarks, encoded_by, encoded_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "ssssssssssssssiddsssis",
            $adjustment_no,
            $status,
            $posted_month,
            $created_date,
            $posted_date,
            $findings_of,
            $area_section,
            $company,
            $transacting_branch,
            $warehouse_to_adjust,
            $reason,
            $type,
            $ref_code,
            $ref_no,
            $sku_count,
            $item_qty,
            $total_amount,
            $proof_path,
            $proof_name,
            $remarks,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $id = mysqli_insert_id($conn);
            adjLog($conn, $id, $adjustment_no, "CREATE_ADJUSTMENT", "", $status, "Adjustment record created.", $user_id, $email);
            adjFlash("success", "Adjustment record created successfully: " . $adjustment_no);
        } else {
            adjFlash("error", "Failed to create adjustment: " . mysqli_error($conn));
        }

        header("Location: audit_adjustments.php?mode=" . ($status === "DRAFT" ? "dashboard" : "for_review"));
        exit;
    }

    if ($action === "update_status") {
        $id = intval($_POST["adjustment_id"] ?? 0);
        $next_status = strtoupper(trim($_POST["next_status"] ?? ""));
        $remarks = trim($_POST["remarks"] ?? "");

        if (!in_array($next_status, $STATUSES, true)) {
            adjFlash("error", "Invalid adjustment status.");
            header("Location: audit_adjustments.php");
            exit;
        }

        $record = getAdjustment($conn, $id);
        if (!$record) {
            adjFlash("error", "Adjustment record not found.");
            header("Location: audit_adjustments.php");
            exit;
        }

        if (adjIsFinal($record["status"])) {
            adjFlash("error", "This adjustment is locked because it is already " . adjDisplayStatus($record["status"]) . ".");
            header("Location: audit_adjustments.php?mode=dashboard&adjustment_id=" . $id);
            exit;
        }

        $approvedBy = in_array($next_status, ["APPROVED", "POSTED", "COMPLETED"], true) ? $user_id : null;
        $approvedEmail = in_array($next_status, ["APPROVED", "POSTED", "COMPLETED"], true) ? $email : null;
        $approvedAt = in_array($next_status, ["APPROVED", "POSTED", "COMPLETED"], true) ? date("Y-m-d H:i:s") : null;
        $postedDate = in_array($next_status, ["POSTED", "COMPLETED"], true) ? date("Y-m-d") : null;

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE audit_adjustments
             SET status = ?, remarks = CONCAT(COALESCE(remarks,''), '\n', ?), reviewed_by = ?, reviewed_by_email = ?, approved_by = ?, approved_by_email = ?, approved_at = COALESCE(?, approved_at), adjustment_posted_date = COALESCE(?, adjustment_posted_date)
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssisisssi", $next_status, $remarks, $user_id, $email, $approvedBy, $approvedEmail, $approvedAt, $postedDate, $id);

        if (mysqli_stmt_execute($stmt)) {
            adjLog($conn, $id, $record["adjustment_no"], "UPDATE_STATUS", $record["status"], $next_status, $remarks, $user_id, $email);
            adjFlash("success", "Adjustment status updated to " . adjDisplayStatus($next_status) . ".");
        } else {
            adjFlash("error", "Failed to update adjustment: " . mysqli_error($conn));
        }

        header("Location: audit_adjustments.php?mode=dashboard&adjustment_id=" . $id);
        exit;
    }
}

$mode = $_GET["mode"] ?? "dashboard";
$allowedModes = ["dashboard", "new", "for_review", "approved", "reports", "history"];
if (!in_array($mode, $allowedModes, true)) $mode = "dashboard";

$selected_id = intval($_GET["adjustment_id"] ?? 0);
$selected = $selected_id > 0 ? getAdjustment($conn, $selected_id) : null;

$success = getAdjFlash("success");
$error = getAdjFlash("error");

$totalRecords = adjCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustments");
$forReview = adjCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustments WHERE status IN ('DRAFT','FOR_REVIEW','DISPUTED')");
$approved = adjCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustments WHERE status = 'APPROVED'");
$posted = adjCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustments WHERE status IN ('POSTED','COMPLETED')");
$totalAmountRows = adjRows($conn, "SELECT COALESCE(SUM(total_amount),0) AS amount FROM audit_adjustments WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())");
$totalAmount = floatval($totalAmountRows[0]["amount"] ?? 0);

function getAdjustmentRows($conn, $mode) {
    if ($mode === "for_review") {
        return adjRows($conn, "SELECT * FROM audit_adjustments WHERE status IN ('DRAFT','FOR_REVIEW','DISPUTED') ORDER BY updated_at DESC");
    }
    if ($mode === "approved") {
        return adjRows($conn, "SELECT * FROM audit_adjustments WHERE status IN ('APPROVED','POSTED','COMPLETED') ORDER BY updated_at DESC");
    }
    return adjRows($conn, "SELECT * FROM audit_adjustments ORDER BY updated_at DESC LIMIT 100");
}

$rows = in_array($mode, ["dashboard", "for_review", "approved"], true) ? getAdjustmentRows($conn, $mode) : [];
$historyRows = $mode === "history" ? adjRows($conn, "SELECT * FROM audit_adjustment_logs ORDER BY created_at DESC LIMIT 150") : [];

function selectOptions($items, $selected = "") {
    foreach ($items as $item) {
        $sel = strtoupper((string)$selected) === strtoupper((string)$item) ? " selected" : "";
        echo '<option value="' . h($item) . '"' . $sel . '>' . h($item) . '</option>';
    }
}

function renderAdjTabs($mode) {
    $tabs = [
        "dashboard" => "Dashboard",
        "new" => "New Adjustment",
        "for_review" => "For Review",
        "approved" => "Approved / Posted",
        "reports" => "Reports",
        "history" => "History"
    ];
    echo '<div class="tabs">';
    foreach ($tabs as $key => $label) {
        echo '<a class="tab ' . ($mode === $key ? "active" : "") . '" href="audit_adjustments.php?mode=' . h($key) . '">' . h($label) . '</a>';
    }
    echo '</div>';
}

function renderAdjTable($rows) {
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Adjustment No.</th>
                    <th>Status</th>
                    <th>Posted Month</th>
                    <th>Branch / Warehouse</th>
                    <th>Reason / Type</th>
                    <th>Qty / Amount</th>
                    <th>Proof</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><b><?php echo h($row["adjustment_no"]); ?></b><br><small><?php echo h(adjDate($row["updated_at"])); ?></small></td>
                            <td><span class="pill <?php echo h(adjStatusClass($row["status"])); ?>"><?php echo h(adjDisplayStatus($row["status"])); ?></span></td>
                            <td><?php echo h($row["posted_month"] ?: "-"); ?></td>
                            <td><?php echo h($row["transacting_branch"] ?: "-"); ?><br><small><?php echo h($row["warehouse_to_adjust"] ?: "-"); ?></small></td>
                            <td><?php echo h($row["reason_of_adjustment"] ?: "-"); ?><br><small><?php echo h($row["adjustment_type"] ?: "-"); ?></small></td>
                            <td><?php echo number_format(floatval($row["item_qty"]), 2); ?><br><small>PHP <?php echo number_format(floatval($row["total_amount"]), 2); ?></small></td>
                            <td>
                                <?php if (!empty($row["proof_path"])): ?>
                                    <a class="btn btn-light btn-sm" href="<?php echo h($row["proof_path"]); ?>" target="_blank">Open Proof</a>
                                <?php else: ?>
                                    <span class="pill gray">No proof</span>
                                <?php endif; ?>
                            </td>
                            <td><a class="btn btn-primary btn-sm" href="audit_adjustments.php?mode=<?php echo h($_GET["mode"] ?? "dashboard"); ?>&adjustment_id=<?php echo intval($row["id"]); ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8" class="empty">No adjustment records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderNewAdjustment($MONTHS, $FINDINGS_OF, $AREAS, $COMPANIES, $BRANCHES, $WAREHOUSES, $REASONS, $ADJUSTMENT_TYPES) {
    ?>
    <div class="panel">
        <h2>New Adjustment Record</h2>
        <p class="panel-sub">Encode adjustment details from Audit monitoring. Proof is optional but recommended.</p>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_adjustment">
            <div class="form-grid">
                <div><label>Posted Month</label><select name="posted_month" required><option value="">Select Month</option><?php selectOptions($MONTHS); ?></select></div>
                <div><label>Adjustment Created Date</label><input type="date" name="adjustment_created_date"></div>
                <div><label>Adjustment Posted Date</label><input type="date" name="adjustment_posted_date"></div>
                <div><label>Findings Of</label><select name="findings_of" required><option value="">Select Source</option><?php selectOptions($FINDINGS_OF); ?></select></div>
                <div><label>Area / Section</label><select name="area_section"><option value="">Select Area</option><?php selectOptions($AREAS); ?></select></div>
                <div><label>Company</label><select name="company"><option value="">Select Company</option><?php selectOptions($COMPANIES); ?></select></div>
                <div><label>Transacting Branch</label><select name="transacting_branch"><option value="">Select Branch</option><?php selectOptions($BRANCHES); ?></select></div>
                <div><label>Warehouse To Adjust</label><select name="warehouse_to_adjust"><option value="">Select Warehouse</option><?php selectOptions($WAREHOUSES); ?></select></div>
                <div><label>Reason Of Adjustment</label><select name="reason_of_adjustment" required><option value="">Select Reason</option><?php selectOptions($REASONS); ?></select></div>
                <div><label>Adjustment Type</label><select name="adjustment_type" required><option value="">Select Type</option><?php selectOptions($ADJUSTMENT_TYPES); ?></select></div>
                <div><label>Ref Code</label><input type="text" name="ref_code" placeholder="Reference code"></div>
                <div><label>Ref No.</label><input type="text" name="ref_no" placeholder="Reference no."></div>
                <div><label>No. Of SKUs</label><input type="number" name="sku_count" min="0" placeholder="0"></div>
                <div><label>Item Qty</label><input type="number" name="item_qty" step="0.01" placeholder="0"></div>
                <div><label>Total Amount</label><input type="number" name="total_amount" step="0.01" placeholder="0.00"></div>
                <div><label>Proof / Attachment</label><input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div>
            </div>
            <label>Remarks</label>
            <textarea name="remarks" placeholder="Optional remarks or adjustment context..."></textarea>
            <div class="button-row">
                <button class="btn btn-light" type="submit" name="submit_mode" value="save_draft">Save Draft</button>
                <button class="btn btn-primary" type="submit" name="submit_mode" value="for_review">Save for Review</button>
            </div>
        </form>
    </div>
    <?php
}

function renderAdjDetail($record, $STATUSES) {
    if (!$record) return;
    ?>
    <div class="panel">
        <div class="panel-head">
            <div>
                <h2>Adjustment Details</h2>
                <p><?php echo h($record["adjustment_no"]); ?> / <?php echo h($record["posted_month"] ?: "-"); ?></p>
            </div>
            <span class="pill <?php echo h(adjStatusClass($record["status"])); ?>"><?php echo h(adjDisplayStatus($record["status"])); ?></span>
        </div>
        <div class="details-grid">
            <div class="detail-box"><label>Findings Of</label><b><?php echo h($record["findings_of"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Area / Section</label><b><?php echo h($record["area_section"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Company</label><b><?php echo h($record["company"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Transacting Branch</label><b><?php echo h($record["transacting_branch"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Warehouse To Adjust</label><b><?php echo h($record["warehouse_to_adjust"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Reason</label><b><?php echo h($record["reason_of_adjustment"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Adjustment Type</label><b><?php echo h($record["adjustment_type"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Reference</label><b><?php echo h(trim(($record["ref_code"] ?: "") . " " . ($record["ref_no"] ?: "")) ?: "-"); ?></b></div>
            <div class="detail-box"><label>SKU Count</label><b><?php echo intval($record["sku_count"]); ?></b></div>
            <div class="detail-box"><label>Item Qty</label><b><?php echo number_format(floatval($record["item_qty"]), 2); ?></b></div>
            <div class="detail-box"><label>Total Amount</label><b>PHP <?php echo number_format(floatval($record["total_amount"]), 2); ?></b></div>
            <div class="detail-box"><label>Posted Date</label><b><?php echo h($record["adjustment_posted_date"] ?: "-"); ?></b></div>
        </div>
        <div class="note-box">
            <b>Remarks</b>
            <p><?php echo nl2br(h(trim($record["remarks"]) ?: "-")); ?></p>
        </div>
        <?php if (!empty($record["proof_path"])): ?>
            <div class="note-box">
                <b>Proof Attachment</b>
                <p><a class="btn btn-light" href="<?php echo h($record["proof_path"]); ?>" target="_blank">Open Proof</a> <?php echo h($record["proof_name"]); ?></p>
            </div>
        <?php endif; ?>
        <?php if (adjIsFinal($record["status"])): ?>
            <div class="note-box locked-note">
                <b>Locked Record</b>
                <p>This adjustment is already <?php echo h(adjDisplayStatus($record["status"])); ?>. Final records are locked to protect Audit history.</p>
            </div>
        <?php else: ?>
            <div class="form-card compact">
                <h3>Audit Action</h3>
                <form method="POST" class="action-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="adjustment_id" value="<?php echo intval($record["id"]); ?>">
                    <div>
                        <label>Next Status</label>
                        <select name="next_status" required>
                            <option value="FOR_REVIEW">Move to For Review</option>
                            <option value="DISPUTED">Mark Disputed</option>
                            <option value="APPROVED">Approve & Lock</option>
                            <option value="POSTED">Post & Lock</option>
                            <option value="COMPLETED">Complete & Lock</option>
                            <option value="CANCELLED">Cancel & Lock</option>
                        </select>
                    </div>
                    <div>
                        <label>Remarks</label>
                        <input type="text" name="remarks" placeholder="Optional remarks for this action">
                    </div>
                    <button class="btn btn-primary" type="submit">Update Status</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function renderAdjReports($conn) {
    $reasonRows = adjRows($conn, "SELECT reason_of_adjustment, COUNT(*) AS total_count, COALESCE(SUM(total_amount),0) AS total_amount FROM audit_adjustments GROUP BY reason_of_adjustment ORDER BY total_count DESC");
    $warehouseRows = adjRows($conn, "SELECT warehouse_to_adjust, COUNT(*) AS total_count, COALESCE(SUM(item_qty),0) AS total_qty, COALESCE(SUM(total_amount),0) AS total_amount FROM audit_adjustments GROUP BY warehouse_to_adjust ORDER BY total_amount DESC");
    ?>
    <div class="panel">
        <h2>Reason Summary</h2>
        <p class="panel-sub">Adjustment records grouped by reason.</p>
        <div class="table-wrap">
            <table><thead><tr><th>Reason</th><th>Records</th><th>Total Amount</th></tr></thead><tbody>
                <?php foreach ($reasonRows as $row): ?>
                    <tr><td><b><?php echo h($row["reason_of_adjustment"] ?: "-"); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td>PHP <?php echo number_format(floatval($row["total_amount"]), 2); ?></td></tr>
                <?php endforeach; ?>
                <?php if (count($reasonRows) === 0): ?><tr><td colspan="3" class="empty">No reason summary yet.</td></tr><?php endif; ?>
            </tbody></table>
        </div>
    </div>
    <div class="panel">
        <h2>Warehouse Summary</h2>
        <p class="panel-sub">Adjustment quantity and amount grouped by warehouse.</p>
        <div class="table-wrap">
            <table><thead><tr><th>Warehouse</th><th>Records</th><th>Total Qty</th><th>Total Amount</th></tr></thead><tbody>
                <?php foreach ($warehouseRows as $row): ?>
                    <tr><td><b><?php echo h($row["warehouse_to_adjust"] ?: "-"); ?></b></td><td><?php echo intval($row["total_count"]); ?></td><td><?php echo number_format(floatval($row["total_qty"]), 2); ?></td><td>PHP <?php echo number_format(floatval($row["total_amount"]), 2); ?></td></tr>
                <?php endforeach; ?>
                <?php if (count($warehouseRows) === 0): ?><tr><td colspan="4" class="empty">No warehouse summary yet.</td></tr><?php endif; ?>
            </tbody></table>
        </div>
    </div>
    <?php
}

function renderAdjHistory($historyRows) {
    ?>
    <div class="panel">
        <h2>Adjustment History Logs</h2>
        <div class="table-wrap">
            <table><thead><tr><th>Date</th><th>Adjustment No.</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead><tbody>
                <?php foreach ($historyRows as $log): ?>
                    <tr><td><?php echo h(adjDate($log["created_at"])); ?></td><td><b><?php echo h($log["adjustment_no"]); ?></b></td><td><span class="pill gray"><?php echo h($log["action"]); ?></span></td><td><?php echo h(($log["old_status"] ?: "-") . " -> " . ($log["new_status"] ?: "-")); ?></td><td><?php echo h($log["details"]); ?></td><td><?php echo h($log["user_email"]); ?></td></tr>
                <?php endforeach; ?>
                <?php if (count($historyRows) === 0): ?><tr><td colspan="6" class="empty">No adjustment logs yet.</td></tr><?php endif; ?>
            </tbody></table>
        </div>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta charset="UTF-8">
    <title>Audit Adjustment Tracker | ORDESK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { box-sizing:border-box; font-family:Arial, sans-serif !important; letter-spacing:normal !important; }
        :root { --blue:#244a95; --blue2:#2e5dbd; --muted:#667085; --line:#e1e8f7; }
        body { margin:0; background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%); color:#17233c; }
        .main { margin-left:260px; padding:30px; }
        .topbar, .panel, .stat-card, .form-card { background:#fff; border:1px solid var(--line); border-radius:20px; box-shadow:0 8px 25px rgba(0,0,0,.06); }
        .topbar { padding:26px 28px; margin-bottom:18px; display:flex; justify-content:space-between; gap:18px; flex-wrap:wrap; }
        .topbar h1 { margin:0; color:var(--blue); font-size:32px; }
        .topbar p, .panel-sub { color:var(--muted); font-weight:700; line-height:1.45; }
        .cards { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:18px; }
        .stat-card { padding:20px; min-height:116px; }
        .stat-card h3 { margin:0 0 12px; color:#344054; font-size:14px; }
        .stat-card p { margin:0; color:var(--blue); font-size:28px; font-weight:900; }
        .panel { padding:24px; margin-bottom:18px; }
        .panel h2 { margin:0; color:var(--blue); font-size:22px; }
        .tabs { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px; }
        .tab { padding:12px 16px; border-radius:14px; border:1px solid #dce7fa; background:#fff; color:var(--blue); text-decoration:none; font-weight:900; }
        .tab.active { background:linear-gradient(135deg,#2e5dbd,#244a95); color:#fff; border-color:transparent; }
        .pill { display:inline-flex; align-items:center; justify-content:center; border-radius:999px; padding:7px 11px; font-size:12px; font-weight:900; border:1px solid transparent; }
        .blue { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .green { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .orange { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#eef1f6; color:#334155; border-color:#dbe3ef; }
        .message, .error { border-radius:16px; padding:14px 18px; margin-bottom:16px; font-weight:900; }
        .message { background:#e8f8ed; color:#147a32; }
        .error { background:#ffe5e5; color:#b00020; }
        label { display:block; color:#344054; font-size:12px; font-weight:900; margin:14px 0 7px; }
        input, select, textarea { width:100%; border:1px solid #d5dce8; border-radius:12px; padding:12px 13px; color:#111827; background:#fff; }
        textarea { min-height:95px; resize:vertical; }
        input:focus, select:focus, textarea:focus { border-color:#2e5dbd; box-shadow:0 0 0 3px rgba(46,93,189,.12); outline:none; }
        .form-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; }
        .button-row, .actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:14px; }
        .btn { border:none; border-radius:12px; padding:11px 15px; cursor:pointer; font-weight:900; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; white-space:nowrap; font-size:13px; }
        .btn-sm { padding:8px 11px; font-size:12px; }
        .btn-primary { background:linear-gradient(135deg,#2e5dbd,#244a95); color:#fff; }
        .btn-light { background:#eef3fb; color:#244a95; }
        .table-wrap { overflow-x:auto; border:1px solid #edf2ff; border-radius:16px; }
        table { width:100%; min-width:1050px; border-collapse:collapse; }
        th { background:#edf3ff; color:var(--blue); text-align:left; padding:14px; font-size:12px; text-transform:uppercase; font-weight:900; }
        td { padding:14px; border-bottom:1px solid #eef1f5; color:#334155; font-size:13px; font-weight:700; vertical-align:top; }
        tr:nth-child(even) td { background:#fbfdff; }
        small { color:#667085; font-weight:800; }
        .empty { text-align:center; padding:28px; color:#667085; font-weight:900; }
        .panel-head { display:flex; justify-content:space-between; align-items:flex-start; gap:14px; flex-wrap:wrap; margin-bottom:18px; }
        .details-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:14px; }
        .detail-box, .note-box { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; }
        .detail-box label { margin:0 0 6px; color:#667085; text-transform:uppercase; }
        .detail-box b, .note-box b { color:#0b2453; }
        .note-box { margin-top:12px; }
        .note-box p { color:#334155; font-weight:700; line-height:1.45; margin:8px 0 0; }
        .form-card { padding:18px; margin-top:16px; }
        .action-form { display:grid; grid-template-columns:220px 1fr auto; gap:12px; align-items:end; }
        .locked-note { border-color:#bfe8ca; background:#f3fbf6; }
        @media (max-width:1200px) { .cards, .form-grid, .details-grid { grid-template-columns:repeat(2,1fr); } .action-form { grid-template-columns:1fr; } }
        @media (max-width:760px) { .main { margin-left:0; padding:18px; } .cards, .form-grid, .details-grid { grid-template-columns:1fr; } .topbar h1 { font-size:27px; } }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <div>
            <h1>Adjustment Tracker</h1>
            <p>Audit adjustment records, references, proof attachments, status approvals, and dashboard reports.</p>
        </div>
        <div class="button-row">
            <span class="pill blue">AUDIT</span>
            <span class="pill gray"><?php echo h($full_name ?: $email); ?></span>
        </div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="cards">
        <div class="stat-card"><h3>Total Adjustments</h3><p><?php echo intval($totalRecords); ?></p><small>All records</small></div>
        <div class="stat-card"><h3>For Review</h3><p><?php echo intval($forReview); ?></p><small>Draft, review, disputed</small></div>
        <div class="stat-card"><h3>Approved</h3><p><?php echo intval($approved); ?></p><small>Locked approved</small></div>
        <div class="stat-card"><h3>This Month Amount</h3><p>PHP <?php echo number_format($totalAmount, 2); ?></p><small>Current month encoded</small></div>
    </div>

    <?php renderAdjTabs($mode); ?>

    <?php if ($mode === "new"): ?>
        <?php renderNewAdjustment($MONTHS, $FINDINGS_OF, $AREAS, $COMPANIES, $BRANCHES, $WAREHOUSES, $REASONS, $ADJUSTMENT_TYPES); ?>
    <?php elseif ($mode === "reports"): ?>
        <?php renderAdjReports($conn); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderAdjHistory($historyRows); ?>
    <?php else: ?>
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2><?php echo $mode === "for_review" ? "For Review" : ($mode === "approved" ? "Approved / Posted" : "Adjustment Queue"); ?></h2>
                    <p class="panel-sub">Clean list view based on current adjustment status.</p>
                </div>
                <a class="btn btn-primary" href="audit_adjustments.php?mode=new">+ New Adjustment</a>
            </div>
            <?php renderAdjTable($rows); ?>
        </div>
    <?php endif; ?>

    <?php if ($selected): ?>
        <?php renderAdjDetail($selected, $STATUSES); ?>
    <?php endif; ?>
</div>
</body>
</html>
