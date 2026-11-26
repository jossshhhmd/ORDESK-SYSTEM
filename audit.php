<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 58: Audit Dashboard Premium KPI Cards
ORDESK - Office Request & Dispatch System
- Audit charges/findings module
- Audit users can create and review charges/findings
- Branch users can view/respond to assigned audit notices only
- ORDESK standard UI
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("AUDIT", "Only Audit and branch accounts can open Audit Monitoring.");
ordesk_require_module_manage_on_post("AUDIT");

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

$is_admin = $role === "ADMIN";
$is_audit = (in_array(ordesk_effective_role(), ["STAFF", "MANAGER"], true) || $role === "ADMIN") && (($department === "AUDIT" || ordesk_parent_manager_covers(['AUDIT'])) || $is_admin); // V2.686: TC = MANAGER
$is_branch = $role === "RETAIL" && $branch !== "";

if (!$is_audit && !$is_branch) {
    ordesk_forbidden("Only Audit and branch accounts can open Audit Monitoring.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function auditFlash($type, $message) {
    $_SESSION["audit_" . $type] = $message;
}

function getAuditFlash($type) {
    $key = "audit_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function tableExistsAudit($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function auditColumnExists($conn, $tableName, $columnName) {
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");
    return $result && mysqli_num_rows($result) > 0;
}

function auditEnsureColumn($conn, $tableName, $columnName, $definition) {
    if (!tableExistsAudit($conn, $tableName) || auditColumnExists($conn, $tableName, $columnName)) {
        return;
    }

    mysqli_query($conn, "ALTER TABLE `$tableName` ADD COLUMN `$columnName` $definition");
}

function auditDateOrNull($value) {
    $value = trim((string)$value);
    if ($value === "") return null;
    $ts = strtotime($value);
    return $ts ? date("Y-m-d", $ts) : null;
}

function auditFinalStatuses() {
    return ["APPROVED", "RESOLVED", "POSTED", "COMPLETED", "REJECTED", "CANCELLED"];
}

function auditIsFinalStatus($status) {
    return in_array(strtoupper((string)$status), auditFinalStatuses(), true);
}

function countAudit($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function countAuditPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function fetchAuditRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function fetchAuditPrepared($conn, $sql, $types = "", ...$params) {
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

function getAuditCharge($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM audit_charges WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function auditStatusClass($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ["APPROVED", "RESOLVED", "POSTED", "COMPLETED"], true)) return "green";
    if (in_array($status, ["FOR_REVIEW", "SENT_TO_BRANCH", "BRANCH_RESPONDED"], true)) return "blue";
    if (in_array($status, ["DRAFT", "DISPUTED", "FOR_CORRECTION", "RETURNED"], true)) return "orange";
    if (in_array($status, ["REJECTED", "CANCELLED"], true)) return "red";
    return "gray";
}

function auditDisplayStatus($status) {
    return ucwords(strtolower(str_replace("_", " ", (string)$status)));
}

function auditDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y, h:i A", $ts) : $value;
}

function auditUpload($fieldName, $label = "Audit attachment") {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        $label
    );

    if (!$fileInfo) {
        return ["", ""];
    }

    $uploadDir = __DIR__ . "/uploads/audit";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "AUDIT-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/audit/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save " . strtolower($label) . ".");
}

function createAuditTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_charges (
            id INT AUTO_INCREMENT PRIMARY KEY,
            charge_no VARCHAR(70) NOT NULL UNIQUE,
            qtr VARCHAR(30) NULL,
            report_year INT NULL,
            report_month VARCHAR(30) NULL,
            company VARCHAR(160) NULL,
            sub_company VARCHAR(80) NULL,
            assigned_branch VARCHAR(30) NOT NULL,
            area_section VARCHAR(160) NULL,
            employee_name VARCHAR(160) NULL,
            employee_id VARCHAR(80) NULL,
            employee_status VARCHAR(60) NULL,
            charge_type VARCHAR(160) NULL,
            item_code VARCHAR(120) NULL,
            qty_out DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            qty_in DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            qty_not_for_in_out DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            control_no VARCHAR(160) NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            inventory_date DATE NULL,
            incident_date DATE NULL,
            posted_date DATE NULL,
            description TEXT NULL,
            audit_remarks TEXT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'FOR_REVIEW',
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            approved_by INT NULL,
            approved_by_email VARCHAR(160) NULL,
            approved_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_assigned_branch (assigned_branch),
            INDEX idx_status (status),
            INDEX idx_charge_type (charge_type),
            INDEX idx_report_period (report_year, report_month),
            INDEX idx_company (company)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_charge_responses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            charge_id INT NOT NULL,
            response_text TEXT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            responded_by INT NULL,
            responded_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_charge_id (charge_id),
            CONSTRAINT fk_audit_charge_response_charge
                FOREIGN KEY (charge_id) REFERENCES audit_charges(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_charge_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            charge_id INT NULL,
            charge_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_charge_id (charge_id),
            INDEX idx_charge_no (charge_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_companies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            company_name VARCHAR(160) NOT NULL UNIQUE,
            company_code VARCHAR(60) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_area_sections (
            id INT AUTO_INCREMENT PRIMARY KEY,
            area_name VARCHAR(160) NOT NULL,
            company_name VARCHAR(160) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_area_company (area_name, company_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_charge_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            charge_type VARCHAR(160) NOT NULL UNIQUE,
            description TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    auditEnsureColumn($conn, "audit_charges", "qtr", "VARCHAR(30) NULL AFTER charge_no");
    auditEnsureColumn($conn, "audit_charges", "report_year", "INT NULL AFTER qtr");
    auditEnsureColumn($conn, "audit_charges", "report_month", "VARCHAR(30) NULL AFTER report_year");
    auditEnsureColumn($conn, "audit_charges", "sub_company", "VARCHAR(80) NULL AFTER company");
    auditEnsureColumn($conn, "audit_charges", "employee_status", "VARCHAR(60) NULL AFTER employee_id");
    auditEnsureColumn($conn, "audit_charges", "item_code", "VARCHAR(120) NULL AFTER charge_type");
    auditEnsureColumn($conn, "audit_charges", "qty_out", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER item_code");
    auditEnsureColumn($conn, "audit_charges", "qty_in", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_out");
    auditEnsureColumn($conn, "audit_charges", "qty_not_for_in_out", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_in");
    auditEnsureColumn($conn, "audit_charges", "control_no", "VARCHAR(160) NULL AFTER qty_not_for_in_out");
    auditEnsureColumn($conn, "audit_charges", "inventory_date", "DATE NULL AFTER amount");
    auditEnsureColumn($conn, "audit_charges", "posted_date", "DATE NULL AFTER incident_date");

    $defaultCompanies = [
        ["CORTONA TRADING CORP", ""],
        ["VICENZA TRADING CORP", ""],
        ["POSITANO TRADING CORP", ""],
        ["STERLING WAREHOUSE INC", ""],
        ["PERUGIA VENTURES INC", ""],
        ["MONTEPULCIANO TRADING CORP", ""],
        ["2LOG", "2LOG"],
        ["OCAMPO'S VENTURES INC", ""],
        ["ORVIETO TRADING CORP", ""],
        ["CRYSSOBERYL VENTURES, INC.", ""],
        ["SAN GIMIGNANO HOLDINGS INC", ""],
        ["ALMANDITE VENTURES INC", ""],
        ["Ocampo's Fine Jewellery", "OFJ"],
        ["Silverworks", "SW"]
    ];

    foreach ($defaultCompanies as $company) {
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_companies (company_name, company_code) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "ss", $company[0], $company[1]);
        mysqli_stmt_execute($stmt);
    }

    $defaultAreas = ["MM1", "MM2", "MM3", "SOUTH", "NORTH", "OFJI", "VISAYAS", "MINDANAO", "ADMIN", "AUDIT", "B&C", "ACCOUNTING", "CM", "MIS", "SW PROD", "SW SM", "ONLINE", "MARKETING", "CREATIVE", "OCAMPOS PROD", "OCAMPOS SM", "MANAGER", "HR", "Sales", "Vault", "Cashiering", "Inventory", "Operations"];
    foreach ($defaultAreas as $area) {
        $company = "";
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_area_sections (area_name, company_name) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "ss", $area, $company);
        mysqli_stmt_execute($stmt);
    }

    $defaultTypes = [
        ["Lost Product (Inventoriable)", "Lost product or inventory charge."],
        ["Defective Parts Charges", "Defective parts charge."],
        ["Defective Whole Charge", "Defective whole item charge."],
        ["Services", "Service-related charge."],
        ["Accountability", "Employee or branch accountability."],
        ["SR", "Sales or stock replacement reference."],
        ["Shortage", "Cash or inventory shortage."],
        ["Overage", "Cash or inventory overage."],
        ["Documentation Error", "Incorrect or missing document."],
        ["Policy Violation", "Branch or employee compliance issue."],
        ["Adjustment", "Adjustment entry for audit reporting."]
    ];

    foreach ($defaultTypes as $type) {
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_charge_types (charge_type, description) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "ss", $type[0], $type[1]);
        mysqli_stmt_execute($stmt);
    }
}

function auditLog($conn, $chargeId, $chargeNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO audit_charge_logs (charge_id, charge_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "isssssis", $chargeId, $chargeNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
}

createAuditTables($conn);

$BRANCHES = ["JOSE", "MLAO", "FAR3", "NOVA", "POLO", "PAMP", "STAR", "ALTC", "BACO", "FILI", "OFAR", "ROSA", "SCT3", "BICU", "SOUT", "ASIA", "ERMI", "FISH", "GLOR", "LZRO", "MANI", "MKT2", "VENI", "MRKT", "ANGO", "CENT", "GALE", "HILS", "KINA", "MAIN", "MAN2", "MEGA", "NOMA", "SNAG", "STAY", "STLU", "BALI", "CLRK", "DSMA", "LIP2", "OGAL", "OMEG", "OMOA", "ORMI", "PMMD", "HAB2", "SCAB", "SMBB", "SMOC", "NAGA", "OBIC", "BTGS", "LCNA", "SPAB", "CEBU", "LIM2", "SBAC", "SCBU", "SCDO", "SDAV", "SGEN", "SILO", "JARO", "TRIO", "SMLU", "SIDE", "TNZA", "GEN3", "PITX"];
$AUDIT_STATUSES = ["DRAFT", "FOR_REVIEW", "SENT_TO_BRANCH", "BRANCH_RESPONDED", "FOR_CORRECTION", "DISPUTED", "RESOLVED", "APPROVED", "POSTED", "COMPLETED", "REJECTED", "CANCELLED"];
$AUDIT_QTRS = ["1ST QTR", "2ND QTR", "3RD QTR", "4TH QTR"];
$AUDIT_MONTHS = ["JANUARY", "FEBRUARY", "MARCH", "APRIL", "MAY", "JUNE", "JULY", "AUGUST", "SEPTEMBER", "OCTOBER", "NOVEMBER", "DECEMBER"];
$AUDIT_YEARS = range(2022, 2030);
$AUDIT_SUB_COMPANIES = ["SW", "OCAMPOS", "HEAD OFFICE"];
$AUDIT_EMPLOYEE_STATUSES = ["ACTIVE", "RESIGNED", "TERMINATED"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_charge" && $is_audit) {
        $qtr = trim($_POST["qtr"] ?? "");
        $report_year = intval($_POST["report_year"] ?? 0);
        $report_month = strtoupper(trim($_POST["report_month"] ?? ""));
        $company = trim($_POST["company"] ?? "");
        $sub_company = trim($_POST["sub_company"] ?? "");
        $assigned_branch = strtoupper(trim($_POST["assigned_branch"] ?? ""));
        $area_section = trim($_POST["area_section"] ?? "");
        $employee_name = trim($_POST["employee_name"] ?? "");
        $employee_id = trim($_POST["employee_id"] ?? "");
        $employee_status = trim($_POST["employee_status"] ?? "");
        $charge_type = trim($_POST["charge_type"] ?? "");
        $item_code = strtoupper(trim($_POST["item_code"] ?? ""));
        $qty_out = floatval($_POST["qty_out"] ?? 0);
        $qty_in = floatval($_POST["qty_in"] ?? 0);
        $qty_not_for_in_out = floatval($_POST["qty_not_for_in_out"] ?? 0);
        $control_no = trim($_POST["control_no"] ?? "");
        $amount = floatval($_POST["amount"] ?? 0);
        $inventory_date = auditDateOrNull($_POST["inventory_date"] ?? "");
        $incident_date = trim($_POST["incident_date"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $audit_remarks = trim($_POST["audit_remarks"] ?? "");
        $submit_mode = $_POST["submit_mode"] ?? "for_review";

        if (!in_array($assigned_branch, $BRANCHES, true)) {
            auditFlash("error", "Please select a valid branch.");
            header("Location: audit.php?mode=new_charge");
            exit;
        }

        if ($description === "" && $charge_type === "" && $employee_name === "") {
            auditFlash("error", "Please enter at least a charge type, employee name, or finding description.");
            header("Location: audit.php?mode=new_charge");
            exit;
        }

        try {
            [$attachment_path, $attachment_name] = auditUpload("evidence", "Audit evidence attachment");
        } catch (Exception $e) {
            auditFlash("error", $e->getMessage());
            header("Location: audit.php?mode=new_charge");
            exit;
        }

        $charge_no = "AUD-" . date("Ymd-His") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $status = "FOR_REVIEW";
        if ($submit_mode === "save_draft") {
            $status = "DRAFT";
        } elseif ($submit_mode === "send_branch") {
            $status = "SENT_TO_BRANCH";
        }
        $incident_date_db = auditDateOrNull($incident_date);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_charges
            (charge_no, qtr, report_year, report_month, company, sub_company, assigned_branch, area_section, employee_name, employee_id, employee_status, charge_type, item_code, qty_out, qty_in, qty_not_for_in_out, control_no, amount, inventory_date, incident_date, description, audit_remarks, attachment_path, attachment_name, status, created_by, created_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ssissssssssssdddsdsssssssis",
            $charge_no,
            $qtr,
            $report_year,
            $report_month,
            $company,
            $sub_company,
            $assigned_branch,
            $area_section,
            $employee_name,
            $employee_id,
            $employee_status,
            $charge_type,
            $item_code,
            $qty_out,
            $qty_in,
            $qty_not_for_in_out,
            $control_no,
            $amount,
            $inventory_date,
            $incident_date_db,
            $description,
            $audit_remarks,
            $attachment_path,
            $attachment_name,
            $status,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $charge_id = mysqli_insert_id($conn);
            auditLog($conn, $charge_id, $charge_no, "CREATE_CHARGE", "", $status, "Audit charge/finding created.", $user_id, $email);
            auditFlash("success", "Audit record created successfully: " . $charge_no);
        } else {
            auditFlash("error", "Failed to create audit record: " . mysqli_error($conn));
        }

        $nextMode = $status === "SENT_TO_BRANCH" ? "branch_responses" : ($status === "DRAFT" ? "dashboard" : "for_review");
        header("Location: audit.php?mode=" . $nextMode);
        exit;
    }

    if ($action === "update_status" && $is_audit) {
        $charge_id = intval($_POST["charge_id"] ?? 0);
        $next_status = strtoupper(trim($_POST["next_status"] ?? ""));
        $remarks = trim($_POST["remarks"] ?? "");

        if (!in_array($next_status, $AUDIT_STATUSES, true)) {
            auditFlash("error", "Invalid audit status.");
            header("Location: audit.php");
            exit;
        }

        $charge = getAuditCharge($conn, $charge_id);

        if (!$charge) {
            auditFlash("error", "Audit record not found.");
            header("Location: audit.php");
            exit;
        }

        $old_status = $charge["status"];

        if (auditIsFinalStatus($old_status)) {
            auditFlash("error", "This audit record is already locked because its status is " . auditDisplayStatus($old_status) . ".");
            header("Location: audit.php?mode=branch_responses&charge_id=" . $charge_id);
            exit;
        }

        $approvedBy = null;
        $approvedEmail = null;
        $approvedAt = null;
        $postedDate = null;

        if (in_array($next_status, ["APPROVED", "RESOLVED", "POSTED", "COMPLETED"], true)) {
            $approvedBy = $user_id;
            $approvedEmail = $email;
            $approvedAt = date("Y-m-d H:i:s");
        }

        if (in_array($next_status, ["POSTED", "COMPLETED"], true)) {
            $postedDate = date("Y-m-d");
        }

        if ($approvedAt) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE audit_charges
                 SET status = ?, audit_remarks = CONCAT(COALESCE(audit_remarks,''), '\n', ?), approved_by = ?, approved_by_email = ?, approved_at = ?, posted_date = COALESCE(?, posted_date)
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssisssi", $next_status, $remarks, $approvedBy, $approvedEmail, $approvedAt, $postedDate, $charge_id);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE audit_charges
                 SET status = ?, audit_remarks = CONCAT(COALESCE(audit_remarks,''), '\n', ?)
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssi", $next_status, $remarks, $charge_id);
        }

        if (mysqli_stmt_execute($stmt)) {
            auditLog($conn, $charge_id, $charge["charge_no"], "UPDATE_STATUS", $old_status, $next_status, $remarks, $user_id, $email);
            auditFlash("success", "Audit status updated to " . auditDisplayStatus($next_status) . ".");
        } else {
            auditFlash("error", "Failed to update status: " . mysqli_error($conn));
        }

        header("Location: audit.php?mode=branch_responses&charge_id=" . $charge_id);
        exit;
    }

    if ($action === "branch_response" && $is_branch) {
        $charge_id = intval($_POST["charge_id"] ?? 0);
        $response_text = trim($_POST["response_text"] ?? "");

        $charge = getAuditCharge($conn, $charge_id);

        if (!$charge || strtoupper($charge["assigned_branch"]) !== $branch) {
            auditFlash("error", "Audit notice not found for your branch.");
            header("Location: audit.php?mode=for_response");
            exit;
        }

        if (!in_array($charge["status"], ["SENT_TO_BRANCH", "FOR_CORRECTION"], true)) {
            auditFlash("error", "This audit notice is not available for response.");
            header("Location: audit.php?mode=for_response");
            exit;
        }

        if ($response_text === "") {
            auditFlash("error", "Please enter your branch explanation or action taken.");
            header("Location: audit.php?mode=for_response&charge_id=" . $charge_id);
            exit;
        }

        try {
            [$attachment_path, $attachment_name] = auditUpload("response_attachment", "Audit response proof");
        } catch (Exception $e) {
            auditFlash("error", $e->getMessage());
            header("Location: audit.php?mode=for_response&charge_id=" . $charge_id);
            exit;
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_charge_responses
            (charge_id, response_text, attachment_path, attachment_name, responded_by, responded_by_email)
            VALUES (?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "isssis", $charge_id, $response_text, $attachment_path, $attachment_name, $user_id, $email);

        if (mysqli_stmt_execute($stmt)) {
            $old_status = $charge["status"];
            $next_status = "BRANCH_RESPONDED";
            $stmt2 = mysqli_prepare($conn, "UPDATE audit_charges SET status = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt2, "si", $next_status, $charge_id);
            mysqli_stmt_execute($stmt2);

            auditLog($conn, $charge_id, $charge["charge_no"], "BRANCH_RESPONSE", $old_status, $next_status, $response_text, $user_id, $email);
            auditFlash("success", "Response submitted to Audit successfully.");
        } else {
            auditFlash("error", "Failed to submit response: " . mysqli_error($conn));
        }

        header("Location: audit.php?mode=submitted&charge_id=" . $charge_id);
        exit;
    }

    if ($action === "add_masterlist" && $is_audit) {
        $list_type = $_POST["list_type"] ?? "";

        if ($list_type === "company") {
            $company_name = trim($_POST["company_name"] ?? "");
            $company_code = trim($_POST["company_code"] ?? "");

            if ($company_name !== "") {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_companies (company_name, company_code) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $company_name, $company_code);
                mysqli_stmt_execute($stmt);
                auditFlash("success", "Company added or already exists.");
            }
        } elseif ($list_type === "area") {
            $area_name = trim($_POST["area_name"] ?? "");
            $company_name = trim($_POST["area_company"] ?? "");

            if ($area_name !== "") {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_area_sections (area_name, company_name) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $area_name, $company_name);
                mysqli_stmt_execute($stmt);
                auditFlash("success", "Area / Section added or already exists.");
            }
        } elseif ($list_type === "charge_type") {
            $charge_type = trim($_POST["charge_type_name"] ?? "");
            $type_description = trim($_POST["type_description"] ?? "");

            if ($charge_type !== "") {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_charge_types (charge_type, description) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $charge_type, $type_description);
                mysqli_stmt_execute($stmt);
                auditFlash("success", "Charge type added or already exists.");
            }
        }

        header("Location: audit.php?mode=masterlist");
        exit;
    }
}

$mode = $_GET["mode"] ?? ($is_branch ? "for_response" : "dashboard");

if ($is_branch) {
    $allowedBranchModes = ["for_response", "submitted", "resolved", "history"];
    if (!in_array($mode, $allowedBranchModes, true)) $mode = "for_response";
} else {
    $allowedAuditModes = ["dashboard", "new_charge", "for_review", "approved", "branch_responses", "reports", "masterlist", "history"];
    if (!in_array($mode, $allowedAuditModes, true)) $mode = "dashboard";
}

$selected_id = intval($_GET["charge_id"] ?? 0);
$selectedCharge = $selected_id > 0 ? getAuditCharge($conn, $selected_id) : null;

if ($selectedCharge && $is_branch && strtoupper($selectedCharge["assigned_branch"]) !== $branch) {
    $selectedCharge = null;
}

$companies = fetchAuditRows($conn, "SELECT * FROM audit_companies WHERE status = 'ACTIVE' ORDER BY company_name ASC");
$areas = fetchAuditRows($conn, "SELECT * FROM audit_area_sections WHERE status = 'ACTIVE' ORDER BY area_name ASC");
$chargeTypes = fetchAuditRows($conn, "SELECT * FROM audit_charge_types WHERE status = 'ACTIVE' ORDER BY charge_type ASC");

$success = getAuditFlash("success");
$error = getAuditFlash("error");

$totalAudit = $is_branch
    ? countAuditPrepared($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ?", "s", $branch)
    : countAudit($conn, "SELECT COUNT(*) AS total FROM audit_charges");

$forReview = $is_branch
    ? countAuditPrepared($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status IN ('SENT_TO_BRANCH','FOR_CORRECTION')", "s", $branch)
    : countAudit($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status = 'FOR_REVIEW'");

$branchResponded = $is_branch
    ? countAuditPrepared($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status = 'BRANCH_RESPONDED'", "s", $branch)
    : countAudit($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status = 'BRANCH_RESPONDED'");

$resolvedCount = $is_branch
    ? countAuditPrepared($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status IN ('RESOLVED','APPROVED','POSTED','COMPLETED')", "s", $branch)
    : countAudit($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('RESOLVED','APPROVED','POSTED','COMPLETED')");

$auditMonthLabel = date("F Y");

if ($is_branch) {
    $auditAmountRows = fetchAuditPrepared(
        $conn,
        "SELECT COALESCE(SUM(amount),0) AS total_amount FROM audit_charges WHERE assigned_branch = ? AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())",
        "s",
        $branch
    );

    $openAdjustments = countAuditPrepared(
        $conn,
        "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status IN ('SENT_TO_BRANCH','FOR_CORRECTION','BRANCH_RESPONDED','DISPUTED')",
        "s",
        $branch
    );
} else {
    $auditAmountRows = fetchAuditRows(
        $conn,
        "SELECT COALESCE(SUM(amount),0) AS total_amount FROM audit_charges WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())"
    );

    $openAdjustments = countAudit(
        $conn,
        "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('DRAFT','FOR_REVIEW','SENT_TO_BRANCH','BRANCH_RESPONDED','FOR_CORRECTION','DISPUTED')"
    );
}

$auditTotalChargesAmount = floatval($auditAmountRows[0]["total_amount"] ?? 0);
$auditResolvedPercent = $totalAudit > 0 ? round(($resolvedCount / $totalAudit) * 100) : 0;

function getAuditList($conn, $mode, $is_branch, $branch) {
    if ($is_branch) {
        if ($mode === "for_response") {
            return fetchAuditPrepared($conn, "SELECT * FROM audit_charges WHERE assigned_branch = ? AND status IN ('SENT_TO_BRANCH','FOR_CORRECTION') ORDER BY updated_at DESC", "s", $branch);
        }
        if ($mode === "submitted") {
            return fetchAuditPrepared($conn, "SELECT * FROM audit_charges WHERE assigned_branch = ? AND status = 'BRANCH_RESPONDED' ORDER BY updated_at DESC", "s", $branch);
        }
        if ($mode === "resolved") {
            return fetchAuditPrepared($conn, "SELECT * FROM audit_charges WHERE assigned_branch = ? AND status IN ('RESOLVED','APPROVED','POSTED','COMPLETED') ORDER BY updated_at DESC", "s", $branch);
        }

        return fetchAuditPrepared($conn, "SELECT * FROM audit_charges WHERE assigned_branch = ? ORDER BY updated_at DESC", "s", $branch);
    }

    if ($mode === "for_review") {
        return fetchAuditRows($conn, "SELECT * FROM audit_charges WHERE status IN ('DRAFT','FOR_REVIEW') ORDER BY updated_at DESC");
    }
    if ($mode === "approved") {
        return fetchAuditRows($conn, "SELECT * FROM audit_charges WHERE status IN ('APPROVED','RESOLVED','POSTED','COMPLETED') ORDER BY updated_at DESC");
    }
    if ($mode === "branch_responses") {
        return fetchAuditRows($conn, "SELECT * FROM audit_charges WHERE status IN ('SENT_TO_BRANCH','BRANCH_RESPONDED','FOR_CORRECTION','DISPUTED') ORDER BY updated_at DESC");
    }

    return fetchAuditRows($conn, "SELECT * FROM audit_charges ORDER BY updated_at DESC LIMIT 80");
}

$chargeRows = in_array($mode, ["dashboard", "for_review", "approved", "branch_responses", "for_response", "submitted", "resolved"], true)
    ? getAuditList($conn, $mode, $is_branch, $branch)
    : [];

$historyRows = $mode === "history"
    ? fetchAuditRows($conn, "SELECT * FROM audit_charge_logs ORDER BY created_at DESC LIMIT 150")
    : [];

if ($is_branch && $mode === "history") {
    $historyRows = fetchAuditPrepared(
        $conn,
        "SELECT l.* FROM audit_charge_logs l
         JOIN audit_charges c ON c.id = l.charge_id
         WHERE c.assigned_branch = ?
         ORDER BY l.created_at DESC LIMIT 150",
        "s",
        $branch
    );
}

function renderAuditTabs($is_branch, $mode) {
    if ($is_branch) {
        $tabs = [
            "for_response" => "For Response",
            "submitted" => "Submitted",
            "resolved" => "Resolved",
            "history" => "History"
        ];
    } else {
        $tabs = [
            "dashboard" => "Dashboard",
            "new_charge" => "New Charge Entry",
            "for_review" => "For Review",
            "branch_responses" => "Branch Responses",
            "approved" => "Approved / Final",
            "reports" => "Reports",
            "masterlist" => "Masterlist",
            "history" => "History"
        ];
    }

    echo '<form method="GET" action="audit.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:16px;box-shadow:0 8px 20px rgba(15,35,80,.05);margin-bottom:18px;">';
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

function renderAuditTable($rows, $is_branch) {
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Charge No.</th>
                    <th>Period</th>
                    <th>Status</th>
                    <th>Branch</th>
                    <th>Item / Qty</th>
                    <th>Employee</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Proof</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><b><?php echo h($row["charge_no"]); ?></b></td>
                            <td><?php echo h(($row["qtr"] ?: "-") . " / " . ($row["report_year"] ?: "-")); ?><br><small><?php echo h($row["report_month"] ?: ""); ?></small></td>
                            <td><span class="pill <?php echo h(auditStatusClass($row["status"])); ?>"><?php echo h(auditDisplayStatus($row["status"])); ?></span></td>
                            <td><?php echo h($row["assigned_branch"]); ?></td>
                            <td><?php echo h($row["item_code"] ?: "-"); ?><br><small>Out: <?php echo number_format(floatval($row["qty_out"] ?? 0), 2); ?> / In: <?php echo number_format(floatval($row["qty_in"] ?? 0), 2); ?></small></td>
                            <td><?php echo h($row["employee_name"] ?: "-"); ?><br><small><?php echo h($row["employee_status"] ?: ($row["employee_id"] ?: "")); ?></small></td>
                            <td><?php echo h($row["charge_type"] ?: "-"); ?></td>
                            <td>₱<?php echo number_format(floatval($row["amount"]), 2); ?></td>
                            <td>
                                <?php if (!empty($row["attachment_path"])): ?>
                                    <a class="btn btn-light btn-sm" href="<?php echo h($row["attachment_path"]); ?>" target="_blank">Open Proof</a>
                                <?php else: ?>
                                    <span class="pill gray">No proof</span>
                                <?php endif; ?>
                                <br><small><?php echo h(auditDate($row["updated_at"])); ?></small>
                            </td>
                            <td class="action-cell">
                                <div class="actions">
                                    <a class="btn btn-primary" href="audit.php?mode=<?php echo h($_GET["mode"] ?? ($is_branch ? "for_response" : "dashboard")); ?>&charge_id=<?php echo intval($row["id"]); ?>">View Details</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10" class="empty">No audit records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderDetailPanel($conn, $charge, $is_audit, $is_branch, $branch) {
    if (!$charge) return;

    $responses = fetchAuditPrepared($conn, "SELECT * FROM audit_charge_responses WHERE charge_id = ? ORDER BY created_at DESC", "i", intval($charge["id"]));
    ?>
    <div class="panel">
        <div class="panel-head">
            <div>
                <h2>Audit Record Details</h2>
                <p><?php echo h($charge["charge_no"]); ?> • <?php echo h($charge["assigned_branch"]); ?></p>
            </div>
            <span class="pill <?php echo h(auditStatusClass($charge["status"])); ?>"><?php echo h(auditDisplayStatus($charge["status"])); ?></span>
        </div>

        <div class="details-grid">
            <div class="detail-box"><label>Quarter / Year</label><b><?php echo h(($charge["qtr"] ?: "-") . " / " . ($charge["report_year"] ?: "-")); ?></b></div>
            <div class="detail-box"><label>Month</label><b><?php echo h($charge["report_month"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Company</label><b><?php echo h($charge["company"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Sub Company</label><b><?php echo h($charge["sub_company"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Area / Section</label><b><?php echo h($charge["area_section"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Employee</label><b><?php echo h($charge["employee_name"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Employee ID</label><b><?php echo h($charge["employee_id"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Employee Status</label><b><?php echo h($charge["employee_status"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Charge Type</label><b><?php echo h($charge["charge_type"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Item Code</label><b><?php echo h($charge["item_code"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Qty Out / In</label><b><?php echo number_format(floatval($charge["qty_out"] ?? 0), 2); ?> / <?php echo number_format(floatval($charge["qty_in"] ?? 0), 2); ?></b></div>
            <div class="detail-box"><label>Qty Not For In/Out</label><b><?php echo number_format(floatval($charge["qty_not_for_in_out"] ?? 0), 2); ?></b></div>
            <div class="detail-box"><label>Control No.</label><b><?php echo h($charge["control_no"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Amount</label><b>₱<?php echo number_format(floatval($charge["amount"]), 2); ?></b></div>
            <div class="detail-box"><label>Inventory Date</label><b><?php echo h($charge["inventory_date"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Incident Date</label><b><?php echo h($charge["incident_date"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Posted Date</label><b><?php echo h($charge["posted_date"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Created By</label><b><?php echo h($charge["created_by_email"] ?: "-"); ?></b></div>
        </div>

        <div class="note-box">
            <b>Findings / Description</b>
            <p><?php echo nl2br(h($charge["description"] ?: "-")); ?></p>
        </div>

        <div class="note-box">
            <b>Audit Remarks</b>
            <p><?php echo nl2br(h(trim($charge["audit_remarks"]) ?: "-")); ?></p>
        </div>

        <?php if (!empty($charge["attachment_path"])): ?>
            <div class="note-box">
                <b>Evidence Attachment</b>
                <p><a class="btn btn-light" href="<?php echo h($charge["attachment_path"]); ?>" target="_blank">Open Evidence</a> <?php echo h($charge["attachment_name"]); ?></p>
            </div>
        <?php endif; ?>

        <?php if (count($responses) > 0): ?>
            <h3 class="subheading">Branch Responses</h3>
            <?php foreach ($responses as $response): ?>
                <div class="response-card">
                    <b><?php echo h($response["responded_by_email"]); ?></b>
                    <small><?php echo h(auditDate($response["created_at"])); ?></small>
                    <p><?php echo nl2br(h($response["response_text"])); ?></p>
                    <?php if (!empty($response["attachment_path"])): ?>
                        <a class="btn btn-light" href="<?php echo h($response["attachment_path"]); ?>" target="_blank">Open Proof</a>
                        <small><?php echo h($response["attachment_name"]); ?></small>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($is_branch && strtoupper($charge["assigned_branch"]) === $branch && in_array($charge["status"], ["SENT_TO_BRANCH", "FOR_CORRECTION"], true)): ?>
            <div class="form-card compact">
                <h3>Submit Branch Response</h3>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="branch_response">
                    <input type="hidden" name="charge_id" value="<?php echo intval($charge["id"]); ?>">

                    <label>Explanation / Action Taken</label>
                    <textarea name="response_text" placeholder="Enter branch explanation, action taken, or correction details..." required></textarea>

                    <label>Attachment / Proof</label>
                    <input type="file" name="response_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">

                    <button class="btn btn-primary" type="submit">Submit Response to Audit</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($is_audit && auditIsFinalStatus($charge["status"])): ?>
            <div class="note-box locked-note">
                <b>Locked Record</b>
                <p>This record is already <?php echo h(auditDisplayStatus($charge["status"])); ?>. Final audit records are locked to protect production history.</p>
            </div>
        <?php elseif ($is_audit): ?>
            <div class="form-card compact">
                <h3>Audit Action</h3>
                <form method="POST" class="action-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="charge_id" value="<?php echo intval($charge["id"]); ?>">

                    <div>
                        <label>Next Status</label>
                        <select name="next_status" required>
                            <option value="FOR_REVIEW">Move to For Review</option>
                            <option value="SENT_TO_BRANCH">Send to Branch</option>
                            <option value="FOR_CORRECTION">Return for Correction</option>
                            <option value="DISPUTED">Mark Disputed</option>
                            <option value="APPROVED">Approve & Lock</option>
                            <option value="POSTED">Post & Lock</option>
                            <option value="COMPLETED">Complete & Lock</option>
                            <option value="REJECTED">Reject & Lock</option>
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

function renderNewChargeForm($companies, $areas, $chargeTypes, $BRANCHES, $AUDIT_QTRS, $AUDIT_YEARS, $AUDIT_MONTHS, $AUDIT_SUB_COMPANIES, $AUDIT_EMPLOYEE_STATUSES) {
    ?>
    <div class="panel">
        <h2>New Charge Entry</h2>
        <p class="panel-sub">Create audit finding/charge and assign it to a branch. You may save it for review or send directly to branch.</p>

        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_charge">

            <div class="form-grid">
                <div>
                    <label>Quarter</label>
                    <select name="qtr">
                        <option value="">Select Quarter</option>
                        <?php foreach ($AUDIT_QTRS as $qtr): ?>
                            <option value="<?php echo h($qtr); ?>"><?php echo h($qtr); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Year</label>
                    <select name="report_year">
                        <option value="">Select Year</option>
                        <?php foreach ($AUDIT_YEARS as $year): ?>
                            <option value="<?php echo intval($year); ?>"><?php echo intval($year); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Month</label>
                    <select name="report_month">
                        <option value="">Select Month</option>
                        <?php foreach ($AUDIT_MONTHS as $month): ?>
                            <option value="<?php echo h($month); ?>"><?php echo h($month); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Inventory Date</label>
                    <input type="date" name="inventory_date">
                </div>

                <div>
                    <label>Company</label>
                    <select name="company">
                        <option value="">Select Company</option>
                        <?php foreach ($companies as $company): ?>
                            <option value="<?php echo h($company["company_name"]); ?>"><?php echo h($company["company_name"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Sub Company</label>
                    <select name="sub_company">
                        <option value="">Select Sub Company</option>
                        <?php foreach ($AUDIT_SUB_COMPANIES as $subCompany): ?>
                            <option value="<?php echo h($subCompany); ?>"><?php echo h($subCompany); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Branch</label>
                    <select name="assigned_branch" required>
                        <option value="">Select Branch</option>
                        <?php foreach ($BRANCHES as $b): ?>
                            <option value="<?php echo h($b); ?>"><?php echo h($b); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Area / Section</label>
                    <select name="area_section">
                        <option value="">Select Area / Section</option>
                        <?php foreach ($areas as $area): ?>
                            <option value="<?php echo h($area["area_name"]); ?>"><?php echo h($area["area_name"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Charge Type</label>
                    <select name="charge_type">
                        <option value="">Select Charge Type</option>
                        <?php foreach ($chargeTypes as $type): ?>
                            <option value="<?php echo h($type["charge_type"]); ?>"><?php echo h($type["charge_type"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Employee Name</label>
                    <input type="text" name="employee_name" placeholder="Employee name">
                </div>

                <div>
                    <label>Employee ID / Code</label>
                    <input type="text" name="employee_id" placeholder="Employee code">
                </div>

                <div>
                    <label>Employee Status</label>
                    <select name="employee_status">
                        <option value="">Select Status</option>
                        <?php foreach ($AUDIT_EMPLOYEE_STATUSES as $employeeStatus): ?>
                            <option value="<?php echo h($employeeStatus); ?>"><?php echo h($employeeStatus); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Item Code</label>
                    <input type="text" name="item_code" placeholder="SKU / item code">
                </div>

                <div>
                    <label>Qty Out</label>
                    <input type="number" step="0.01" name="qty_out" placeholder="0">
                </div>

                <div>
                    <label>Qty In</label>
                    <input type="number" step="0.01" name="qty_in" placeholder="0">
                </div>

                <div>
                    <label>Qty Not For In/Out</label>
                    <input type="number" step="0.01" name="qty_not_for_in_out" placeholder="0">
                </div>

                <div>
                    <label>Discrepancy / Charge Slip Ctrl No.</label>
                    <input type="text" name="control_no" placeholder="Control number">
                </div>

                <div>
                    <label>Amount</label>
                    <input type="number" step="0.01" name="amount" placeholder="0.00">
                </div>

                <div>
                    <label>Incident Date</label>
                    <input type="date" name="incident_date">
                </div>
            </div>

            <label>Findings / Description</label>
            <textarea name="description" placeholder="Audit finding, charge details, or issue description..."></textarea>

            <label>Audit Remarks</label>
            <textarea name="audit_remarks" placeholder="Internal audit remarks..."></textarea>

            <label>Evidence / Attachment</label>
            <input type="file" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">

            <div class="button-row">
                <button class="btn btn-light" type="submit" name="submit_mode" value="save_draft">Save Draft</button>
                <button class="btn btn-light" type="submit" name="submit_mode" value="for_review">Save for Review</button>
                <button class="btn btn-primary" type="submit" name="submit_mode" value="send_branch">Send to Branch</button>
            </div>
        </form>
    </div>
    <?php
}

function renderReports($conn, $BRANCHES) {
    $totalAmount = fetchAuditRows($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM audit_charges");
    $amount = floatval($totalAmount[0]["total_amount"] ?? 0);
    $approvedAmount = fetchAuditRows($conn, "SELECT COALESCE(SUM(amount),0) AS total_amount FROM audit_charges WHERE status IN ('APPROVED','RESOLVED')");
    $approved = floatval($approvedAmount[0]["total_amount"] ?? 0);

    $branchRows = fetchAuditRows($conn, "SELECT assigned_branch, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM audit_charges GROUP BY assigned_branch ORDER BY total_amount DESC");
    $employeeRows = fetchAuditRows($conn, "SELECT employee_name, assigned_branch, COUNT(*) AS total_count, COALESCE(SUM(amount),0) AS total_amount FROM audit_charges WHERE employee_name IS NOT NULL AND employee_name <> '' GROUP BY employee_name, assigned_branch ORDER BY total_amount DESC LIMIT 50");
    ?>
    <div class="cards">
        <div class="stat-card"><h3>Total Charges Amount</h3><p>₱<?php echo number_format($amount, 2); ?></p><small>All audit records</small></div>
        <div class="stat-card"><h3>Approved / Resolved</h3><p>₱<?php echo number_format($approved, 2); ?></p><small>Finalized audit amount</small></div>
        <div class="stat-card"><h3>Branch Count</h3><p><?php echo count($branchRows); ?></p><small>Branches with records</small></div>
        <div class="stat-card"><h3>Employee Records</h3><p><?php echo count($employeeRows); ?></p><small>Employees with records</small></div>
    </div>

    <div class="panel">
        <h2>Branch Summary</h2>
        <p class="panel-sub">Summary of audit charges/findings grouped by branch.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Branch</th><th>Records</th><th>Total Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($branchRows as $row): ?>
                        <tr>
                            <td><b><?php echo h($row["assigned_branch"]); ?></b></td>
                            <td><?php echo intval($row["total_count"]); ?></td>
                            <td>₱<?php echo number_format(floatval($row["total_amount"]), 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($branchRows) === 0): ?><tr><td colspan="3" class="empty">No branch summary yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h2>Employee Summary</h2>
        <p class="panel-sub">Summary of audit charges/findings grouped by employee.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Employee</th><th>Branch</th><th>Records</th><th>Total Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($employeeRows as $row): ?>
                        <tr>
                            <td><b><?php echo h($row["employee_name"]); ?></b></td>
                            <td><?php echo h($row["assigned_branch"]); ?></td>
                            <td><?php echo intval($row["total_count"]); ?></td>
                            <td>₱<?php echo number_format(floatval($row["total_amount"]), 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($employeeRows) === 0): ?><tr><td colspan="4" class="empty">No employee summary yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

function renderMasterlist($companies, $areas, $chargeTypes) {
    ?>
    <div class="master-grid">
        <div class="panel">
            <h2>Companies</h2>
            <form method="POST" class="mini-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_masterlist">
                <input type="hidden" name="list_type" value="company">
                <input name="company_name" placeholder="Company name" required>
                <input name="company_code" placeholder="Code">
                <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="mini-list">
                <?php foreach ($companies as $company): ?><span><?php echo h($company["company_name"]); ?></span><?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <h2>Area / Section</h2>
            <form method="POST" class="mini-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_masterlist">
                <input type="hidden" name="list_type" value="area">
                <input name="area_name" placeholder="Area / Section" required>
                <input name="area_company" placeholder="Company optional">
                <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="mini-list">
                <?php foreach ($areas as $area): ?><span><?php echo h($area["area_name"]); ?></span><?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <h2>Charges Type</h2>
            <form method="POST" class="mini-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_masterlist">
                <input type="hidden" name="list_type" value="charge_type">
                <input name="charge_type_name" placeholder="Charge type" required>
                <input name="type_description" placeholder="Description">
                <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="mini-list">
                <?php foreach ($chargeTypes as $type): ?><span><?php echo h($type["charge_type"]); ?></span><?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
}

function renderHistory($historyRows) {
    ?>
    <div class="panel">
        <h2>Audit History Logs</h2>
        <p class="panel-sub">Important audit movements only.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Charge No.</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead>
                <tbody>
                    <?php foreach ($historyRows as $log): ?>
                        <tr>
                            <td><?php echo h(auditDate($log["created_at"])); ?></td>
                            <td><b><?php echo h($log["charge_no"]); ?></b></td>
                            <td><span class="pill gray"><?php echo h($log["action"]); ?></span></td>
                            <td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td>
                            <td><?php echo h($log["details"]); ?></td>
                            <td><?php echo h($log["user_email"]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($historyRows) === 0): ?><tr><td colspan="6" class="empty">No audit history logs yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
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
    <title>Audit Monitoring | ORDESK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif !important; letter-spacing: normal !important; }
        :root {
            --blue:#244a95;
            --blue2:#2e5dbd;
            --navy:#0b2453;
            --muted:#667085;
            --line:#e1e8f7;
            --soft:#f4f7fb;
            --card:#ffffff;
        }
        body { margin:0; background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%); color:#17233c; }
        .main { margin-left:260px; padding:30px; }
        .topbar {
            background:white; border:1px solid var(--line); border-radius:22px; padding:26px 28px;
            box-shadow:0 10px 30px rgba(0,0,0,.06); margin-bottom:18px;
            display:flex; justify-content:space-between; align-items:flex-start; gap:18px; flex-wrap:wrap;
        }
        .topbar h1 { margin:0; color:var(--blue); font-size:32px; font-weight:700; }
        .topbar p { margin:9px 0 0; color:var(--muted); font-weight:600; line-height:1.45; }
        .topbar-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        .cards { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:18px; }
        .stat-card, .panel, .form-card {
            background:white; border:1px solid var(--line); border-radius:20px; box-shadow:0 8px 25px rgba(0,0,0,.06);
        }
        .stat-card { padding:20px; min-height:120px; }
        .stat-card h3 { margin:0 0 12px; color:#344054; font-size:14px; font-weight:700; }
        .stat-card p { margin:0; color:var(--blue); font-size:28px; font-weight:800; }
        .stat-card small { display:block; margin-top:8px; color:var(--muted); font-size:12px; font-weight:600; }

        .audit-kpi-grid {
            display:grid;
            grid-template-columns:repeat(4,1fr);
            gap:16px;
            margin-bottom:18px;
        }

        .audit-kpi-card {
            background:#ffffff;
            border:1px solid rgba(225,232,247,.9);
            border-radius:18px;
            min-height:126px;
            padding:20px 22px;
            box-shadow:0 10px 28px rgba(15,35,80,.06);
            position:relative;
            overflow:hidden;
        }

        .audit-kpi-card::after {
            content:"";
            position:absolute;
            right:-36px;
            top:-42px;
            width:104px;
            height:104px;
            border-radius:999px;
            background:rgba(46,93,189,.04);
        }

        .audit-kpi-top {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            margin-bottom:13px;
            position:relative;
            z-index:1;
        }

        .audit-kpi-icon {
            width:34px;
            height:34px;
            border-radius:12px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            position:relative;
            flex:0 0 34px;
        }

        .icon-dot {
            background:#edf3ff;
        }

        .icon-dot::before {
            content:"";
            width:20px;
            height:20px;
            border-radius:50%;
            background:#244a95;
            box-shadow:0 7px 14px rgba(36,74,149,.22);
        }

        .icon-record {
            background:#edf3ff;
        }

        .icon-record::before {
            content:"";
            width:16px;
            height:22px;
            border-radius:4px;
            background:#244a95;
            box-shadow:0 7px 14px rgba(36,74,149,.20);
        }

        .icon-alert {
            background:#fff4e8;
        }

        .icon-alert::before {
            content:"";
            width:0;
            height:0;
            border-left:12px solid transparent;
            border-right:12px solid transparent;
            border-bottom:24px solid #f97316;
            filter:drop-shadow(0 7px 10px rgba(249,115,22,.18));
        }

        .icon-check {
            background:#e9fbf3;
        }

        .icon-check::before {
            content:"✓";
            width:23px;
            height:23px;
            border-radius:50%;
            background:#20c27a;
            color:white;
            font-size:17px;
            font-weight:900;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            box-shadow:0 7px 14px rgba(32,194,122,.22);
        }

        .audit-live-pill {
            min-width:46px;
            height:25px;
            padding:0 12px;
            border-radius:999px;
            background:#eef3fb;
            color:#64748b;
            font-size:11px;
            font-weight:800;
            display:inline-flex;
            align-items:center;
            justify-content:center;
        }

        .audit-kpi-value {
            color:#17233c;
            font-size:27px;
            font-weight:900;
            line-height:1.05;
            position:relative;
            z-index:1;
        }

        .audit-kpi-label {
            color:#344054;
            font-size:13px;
            font-weight:900;
            margin-top:8px;
            position:relative;
            z-index:1;
        }

        .audit-kpi-sub {
            color:#8a94a6;
            font-size:11px;
            font-weight:800;
            margin-top:4px;
            position:relative;
            z-index:1;
        }

        .panel { padding:24px; margin-bottom:18px; }
        .panel h2 { margin:0; color:var(--blue); font-size:22px; font-weight:700; }
        .panel h3, .form-card h3 { color:var(--blue); margin:0 0 12px; }
        .panel-sub { margin:8px 0 18px; color:var(--muted); font-weight:600; font-size:13px; line-height:1.4; }
        .tabs { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:18px; }
        .tab {
            padding:12px 16px; border-radius:14px; text-decoration:none; border:1px solid #dce7fa;
            background:white; color:var(--blue); font-weight:800; box-shadow:0 5px 15px rgba(0,0,0,.04);
        }
        .tab.active { background:linear-gradient(135deg,#2e5dbd,#244a95); color:white; border-color:transparent; }
        .pill {
            display:inline-flex; align-items:center; justify-content:center; padding:7px 11px; border-radius:999px;
            font-size:12px; font-weight:800; border:1px solid transparent;
        }
        .blue { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .green { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .orange { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#eef1f6; color:#334155; border-color:#dbe3ef; }
        .message, .error {
            border-radius:16px; padding:14px 18px; margin-bottom:16px; font-weight:800; border:1px solid transparent;
        }
        .message { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .error { background:#ffe5e5; color:#b00020; border-color:#ffcaca; }
        label { display:block; color:#344054; font-size:12px; font-weight:800; margin:14px 0 7px; }
        input, select, textarea {
            width:100%; border:1px solid #d5dce8; border-radius:12px; padding:12px 13px; outline:none; background:white; color:#111827;
        }
        textarea { min-height:95px; resize:vertical; }
        input:focus, select:focus, textarea:focus { border-color:#2e5dbd; box-shadow:0 0 0 3px rgba(46,93,189,.12); }
        .form-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; }
        .button-row, .actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:14px; }
        .btn {
            border:none; border-radius:12px; padding:11px 15px; cursor:pointer; font-weight:800; text-decoration:none;
            display:inline-flex; align-items:center; justify-content:center; gap:6px; white-space:nowrap; font-size:13px;
        }
        .btn-sm { padding:8px 11px; font-size:12px; border-radius:10px; }
        .btn-primary { background:linear-gradient(135deg,#2e5dbd,#244a95); color:white; }
        .btn-light { background:#eef3fb; color:#244a95; }
        .table-wrap { overflow-x:auto; border:1px solid #edf2ff; border-radius:16px; }
        table { width:100%; min-width:980px; border-collapse:collapse; }
        th { background:#edf3ff; color:var(--blue); text-align:left; padding:14px; font-size:12px; text-transform:uppercase; font-weight:800; }
        td { padding:14px; border-bottom:1px solid #eef1f5; color:#334155; font-size:13px; font-weight:600; vertical-align:top; }
        tr:nth-child(even) td { background:#fbfdff; }
        .empty { text-align:center; padding:28px; color:var(--muted); font-weight:800; }
        .panel-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:18px; }
        .panel-head p { margin:6px 0 0; color:var(--muted); font-weight:700; }
        .details-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:14px; }
        .detail-box { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; }
        .detail-box label { margin:0 0 6px; color:#667085; text-transform:uppercase; }
        .detail-box b { color:#0b2453; }
        .note-box { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; margin-top:12px; }
        .locked-note { border-color:#bfe8ca; background:#f3fbf6; }
        .note-box b { color:var(--blue); }
        .note-box p { color:#334155; font-weight:600; line-height:1.45; margin:8px 0 0; }
        .form-card { padding:18px; margin-top:16px; }
        .compact textarea { min-height:86px; }
        .action-form { display:grid; grid-template-columns:220px 1fr auto; gap:12px; align-items:end; }
        .response-card { border:1px solid #e1e8f7; border-radius:14px; background:#fbfdff; padding:14px; margin-top:10px; }
        .response-card small { display:block; color:#667085; font-weight:700; margin-top:4px; }
        .response-card p { color:#334155; line-height:1.45; font-weight:600; }
        .subheading { margin-top:18px !important; }
        .master-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
        .mini-form { display:grid; gap:10px; margin-top:14px; }
        .mini-list { display:flex; flex-wrap:wrap; gap:8px; margin-top:16px; }
        .mini-list span { background:#edf3ff; color:var(--blue); border:1px solid #dce7fa; border-radius:999px; padding:7px 10px; font-size:12px; font-weight:800; }
        @media (max-width:1200px) {
            .cards, .audit-kpi-grid, .form-grid, .details-grid, .master-grid { grid-template-columns:repeat(2,1fr); }
            .action-form { grid-template-columns:1fr; }
        }
        @media (max-width:760px) {
            .main { margin-left:0; padding:18px; }
            .cards, .audit-kpi-grid, .form-grid, .details-grid, .master-grid { grid-template-columns:1fr; }
            .topbar h1 { font-size:27px; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div>
            <h1><?php echo $is_branch ? h($branch . " Audit Notices") : "Audit Monitoring"; ?></h1>
            <p>
                <?php if ($is_branch): ?>
                    Branch-only audit notices, responses, and resolved findings.
                <?php else: ?>
                    Charges, findings, branch compliance, reports, and masterlist management.
                <?php endif; ?>
            </p>
        </div>

        <div class="topbar-actions">
            <span class="pill blue"><?php echo $is_branch ? "BRANCH" : "AUDIT"; ?></span>
            <span class="pill gray"><?php echo h($is_branch ? $branch : ($full_name ?: $email)); ?></span>
        </div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if (!$is_branch): ?>
        <div class="audit-kpi-grid">
            <div class="audit-kpi-card audit-kpi-main">
                <div class="audit-kpi-top">
                    <span class="audit-kpi-icon icon-dot"></span>
                    <span class="audit-live-pill">Live</span>
                </div>
                <div class="audit-kpi-value">₱<?php echo number_format($auditTotalChargesAmount, 2); ?></div>
                <div class="audit-kpi-label">Total Charges</div>
                <div class="audit-kpi-sub"><?php echo h($auditMonthLabel); ?></div>
            </div>

            <div class="audit-kpi-card">
                <div class="audit-kpi-top">
                    <span class="audit-kpi-icon icon-record"></span>
                </div>
                <div class="audit-kpi-value"><?php echo intval($totalAudit); ?></div>
                <div class="audit-kpi-label">Charge Records</div>
                <div class="audit-kpi-sub">All branches</div>
            </div>

            <div class="audit-kpi-card">
                <div class="audit-kpi-top">
                    <span class="audit-kpi-icon icon-alert"></span>
                </div>
                <div class="audit-kpi-value"><?php echo intval($openAdjustments); ?></div>
                <div class="audit-kpi-label">Open Audit Records</div>
                <div class="audit-kpi-sub">Needs review</div>
            </div>

            <div class="audit-kpi-card">
                <div class="audit-kpi-top">
                    <span class="audit-kpi-icon icon-check"></span>
                </div>
                <div class="audit-kpi-value"><?php echo intval($auditResolvedPercent); ?>%</div>
                <div class="audit-kpi-label">Resolved</div>
                <div class="audit-kpi-sub">Resolved / approved</div>
            </div>
        </div>
    <?php else: ?>
        <div class="cards">
            <div class="stat-card"><h3>Total Records</h3><p><?php echo intval($totalAudit); ?></p><small>Connected to your branch.</small></div>
            <div class="stat-card"><h3>For Response</h3><p><?php echo intval($forReview); ?></p><small>Needs action.</small></div>
            <div class="stat-card"><h3>Submitted</h3><p><?php echo intval($branchResponded); ?></p><small>For audit review.</small></div>
            <div class="stat-card"><h3>Resolved / Approved</h3><p><?php echo intval($resolvedCount); ?></p><small>Completed audit records.</small></div>
        </div>
    <?php endif; ?>

    <?php renderAuditTabs($is_branch, $mode); ?>

    <?php if (!$is_branch && $mode === "new_charge"): ?>
        <?php renderNewChargeForm($companies, $areas, $chargeTypes, $BRANCHES, $AUDIT_QTRS, $AUDIT_YEARS, $AUDIT_MONTHS, $AUDIT_SUB_COMPANIES, $AUDIT_EMPLOYEE_STATUSES); ?>
    <?php elseif (!$is_branch && $mode === "reports"): ?>
        <?php renderReports($conn, $BRANCHES); ?>
    <?php elseif (!$is_branch && $mode === "masterlist"): ?>
        <?php renderMasterlist($companies, $areas, $chargeTypes); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderHistory($historyRows); ?>
    <?php else: ?>
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2>
                        <?php
                            if ($mode === "for_review") echo "For Review";
                            elseif ($mode === "approved") echo "Approved / Final Charges";
                            elseif ($mode === "branch_responses") echo "Branch Compliance";
                            elseif ($mode === "for_response") echo "For Branch Response";
                            elseif ($mode === "submitted") echo "Submitted Responses";
                            elseif ($mode === "resolved") echo "Resolved Findings";
                            else echo $is_branch ? "Audit Notices" : "Audit Dashboard Queue";
                        ?>
                    </h2>
                    <p>Clean list view based on your selected audit workspace.</p>
                </div>

                <?php if ($is_audit): ?>
                    <a class="btn btn-primary" href="audit.php?mode=new_charge">+ New Charge Entry</a>
                <?php endif; ?>
            </div>

            <?php renderAuditTable($chargeRows, $is_branch); ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedCharge): ?>
        <?php renderDetailPanel($conn, $selectedCharge, $is_audit, $is_branch, $branch); ?>
    <?php endif; ?>
</div>
</body>
</html>
