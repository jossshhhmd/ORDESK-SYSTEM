<?php
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH 76: Audit Excel/CSV Import Preview
ORDESK - Office Request & Dispatch System
- Upload CSV/XLSX audit files
- Preview and validate before database insert
- Supports Charges and Adjustments import flows
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";

ordesk_require_module_access("AUDIT", "Only Audit accounts can open Audit Import.");
ordesk_require_module_manage_on_post("AUDIT");

$user_id = intval($_SESSION["user_id"] ?? 0);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");

$is_admin = $role === "ADMIN";
$is_audit = (in_array(ordesk_effective_role(), ["STAFF", "MANAGER"], true) || $role === "ADMIN") && (($department === "AUDIT" || ordesk_parent_manager_covers(['AUDIT'])) || $is_admin); // V2.686: TC = MANAGER

if (!$is_audit) {
    ordesk_forbidden("Only Audit accounts can open Audit Import.");
}

require_csrf_for_post();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function importFlash($type, $message) {
    $_SESSION["audit_import_" . $type] = $message;
}

function getImportFlash($type) {
    $key = "audit_import_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function importRows($conn, $sql, $types = "", ...$params) {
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

function importCount($conn, $sql, $types = "", ...$params) {
    $rows = importRows($conn, $sql, $types, ...$params);
    return intval($rows[0]["total"] ?? 0);
}

function importTableExists($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function importColumnExists($conn, $tableName, $columnName) {
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");
    return $result && mysqli_num_rows($result) > 0;
}

function importEnsureColumn($conn, $tableName, $columnName, $definition) {
    if (!importTableExists($conn, $tableName) || importColumnExists($conn, $tableName, $columnName)) return;
    mysqli_query($conn, "ALTER TABLE `$tableName` ADD COLUMN `$columnName` $definition");
}

function createImportTables($conn) {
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

    importEnsureColumn($conn, "audit_charges", "qtr", "VARCHAR(30) NULL AFTER charge_no");
    importEnsureColumn($conn, "audit_charges", "report_year", "INT NULL AFTER qtr");
    importEnsureColumn($conn, "audit_charges", "report_month", "VARCHAR(30) NULL AFTER report_year");
    importEnsureColumn($conn, "audit_charges", "sub_company", "VARCHAR(80) NULL AFTER company");
    importEnsureColumn($conn, "audit_charges", "employee_status", "VARCHAR(60) NULL AFTER employee_id");
    importEnsureColumn($conn, "audit_charges", "item_code", "VARCHAR(120) NULL AFTER charge_type");
    importEnsureColumn($conn, "audit_charges", "qty_out", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER item_code");
    importEnsureColumn($conn, "audit_charges", "qty_in", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_out");
    importEnsureColumn($conn, "audit_charges", "qty_not_for_in_out", "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_in");
    importEnsureColumn($conn, "audit_charges", "control_no", "VARCHAR(160) NULL AFTER qty_not_for_in_out");
    importEnsureColumn($conn, "audit_charges", "inventory_date", "DATE NULL AFTER amount");
    importEnsureColumn($conn, "audit_charges", "posted_date", "DATE NULL AFTER incident_date");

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

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_import_batches (
            id INT AUTO_INCREMENT PRIMARY KEY,
            import_type VARCHAR(30) NOT NULL,
            original_file_name VARCHAR(255) NOT NULL,
            stored_file_path VARCHAR(255) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'PREVIEW',
            total_rows INT NOT NULL DEFAULT 0,
            valid_rows INT NOT NULL DEFAULT 0,
            error_rows INT NOT NULL DEFAULT 0,
            imported_rows INT NOT NULL DEFAULT 0,
            uploaded_by INT NULL,
            uploaded_by_email VARCHAR(160) NULL,
            imported_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_import_type (import_type),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS audit_import_rows (
            id INT AUTO_INCREMENT PRIMARY KEY,
            batch_id INT NOT NULL,
            row_no INT NOT NULL,
            payload_json LONGTEXT NOT NULL,
            validation_status VARCHAR(20) NOT NULL,
            validation_errors TEXT NULL,
            imported_record_no VARCHAR(80) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_batch_id (batch_id),
            INDEX idx_validation_status (validation_status),
            CONSTRAINT fk_audit_import_rows_batch
                FOREIGN KEY (batch_id) REFERENCES audit_import_batches(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function normalizeHeader($value) {
    $value = strtoupper(trim((string)$value));
    $value = str_replace(["'", "’"], "", $value);
    $value = preg_replace("/[^A-Z0-9]+/", "_", $value);
    return trim($value, "_");
}

function rowValue($row, $aliases, $default = "") {
    foreach ($aliases as $alias) {
        $key = normalizeHeader($alias);
        if (array_key_exists($key, $row) && trim((string)$row[$key]) !== "") {
            return trim((string)$row[$key]);
        }
    }
    return $default;
}

function amountValue($value) {
    $value = trim((string)$value);
    if ($value === "") return 0.00;
    $clean = str_replace([",", "PHP", "₱", " "], "", strtoupper($value));
    return is_numeric($clean) ? floatval($clean) : 0.00;
}

function dateValue($value) {
    $value = trim((string)$value);
    if ($value === "") return null;
    if (is_numeric($value)) {
        $serial = intval($value);
        if ($serial > 20000 && $serial < 80000) {
            $timestamp = ($serial - 25569) * 86400;
            return gmdate("Y-m-d", $timestamp);
        }
    }
    $ts = strtotime($value);
    return $ts ? date("Y-m-d", $ts) : null;
}

function saveImportUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        throw new Exception("Please select a CSV or XLSX file.");
    }

    $file = $_FILES[$fieldName];
    if (intval($file["error"]) !== UPLOAD_ERR_OK) {
        throw new Exception("Import file upload failed.");
    }

    $original = basename((string)$file["name"]);
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!in_array($extension, ["csv", "xlsx"], true)) {
        throw new Exception("Only CSV and XLSX files are supported for import.");
    }

    $size = intval($file["size"]);
    if ($size <= 0 || $size > 10 * 1024 * 1024) {
        throw new Exception("Import file must be 10MB or smaller.");
    }

    if (!is_uploaded_file($file["tmp_name"])) {
        throw new Exception("Invalid import upload.");
    }

    $dir = __DIR__ . "/uploads/audit_imports";
    ordesk_ensure_upload_dir($dir);
    $safe = "IMPORT-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $extension;
    $target = $dir . "/" . $safe;

    if (!move_uploaded_file($file["tmp_name"], $target)) {
        throw new Exception("Failed to save import file.");
    }

    return [$original, "uploads/audit_imports/" . $safe, $target, $extension];
}

function parseCsvFile($path) {
    $handle = fopen($path, "rb");
    if (!$handle) throw new Exception("Unable to read CSV file.");

    $headers = [];
    $rows = [];
    $rowNo = 0;

    while (($data = fgetcsv($handle)) !== false) {
        $rowNo++;
        $isBlank = true;
        foreach ($data as $cell) {
            if (trim((string)$cell) !== "") {
                $isBlank = false;
                break;
            }
        }
        if ($isBlank) continue;

        if (count($headers) === 0) {
            $headers = array_map("normalizeHeader", $data);
            continue;
        }

        $row = [];
        foreach ($headers as $index => $header) {
            if ($header === "") continue;
            $row[$header] = $data[$index] ?? "";
        }
        $rows[] = ["row_no" => $rowNo, "data" => $row];
    }

    fclose($handle);
    return $rows;
}

function xlsxColumnIndex($cellRef) {
    preg_match("/^[A-Z]+/", $cellRef, $matches);
    $letters = $matches[0] ?? "";
    $index = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $index = $index * 26 + (ord($letters[$i]) - 64);
    }
    return max(0, $index - 1);
}

function parseXlsxFile($path) {
    if (!class_exists("ZipArchive")) {
        throw new Exception("XLSX import needs PHP ZipArchive. For now, export the sheet as CSV or enable the zip extension in XAMPP PHP.");
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new Exception("Unable to open XLSX file.");
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName("xl/sharedStrings.xml");
    if ($sharedXml !== false) {
        $xml = simplexml_load_string($sharedXml);
        if ($xml) {
            foreach ($xml->si as $si) {
                $text = "";
                if (isset($si->t)) {
                    $text = (string)$si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $run) {
                        $text .= (string)$run->t;
                    }
                }
                $sharedStrings[] = $text;
            }
        }
    }

    $sheetXml = $zip->getFromName("xl/worksheets/sheet1.xml");
    if ($sheetXml === false) {
        $zip->close();
        throw new Exception("No first worksheet found in XLSX file.");
    }

    $xml = simplexml_load_string($sheetXml);
    if (!$xml) {
        $zip->close();
        throw new Exception("Unable to read XLSX worksheet.");
    }

    $headers = [];
    $rows = [];

    foreach ($xml->sheetData->row as $rowNode) {
        $rowNo = intval($rowNode["r"]);
        $cells = [];
        foreach ($rowNode->c as $cell) {
            $ref = (string)$cell["r"];
            $index = xlsxColumnIndex($ref);
            $type = (string)$cell["t"];
            $value = "";
            if ($type === "s") {
                $sharedIndex = intval($cell->v);
                $value = $sharedStrings[$sharedIndex] ?? "";
            } elseif ($type === "inlineStr") {
                $value = (string)$cell->is->t;
            } else {
                $value = isset($cell->v) ? (string)$cell->v : "";
            }
            $cells[$index] = $value;
        }

        if (count($cells) === 0) continue;
        ksort($cells);
        $maxIndex = max(array_keys($cells));
        $data = [];
        for ($i = 0; $i <= $maxIndex; $i++) {
            $data[] = $cells[$i] ?? "";
        }

        $isBlank = true;
        foreach ($data as $cellValue) {
            if (trim((string)$cellValue) !== "") {
                $isBlank = false;
                break;
            }
        }
        if ($isBlank) continue;

        if (count($headers) === 0) {
            $headers = array_map("normalizeHeader", $data);
            continue;
        }

        $row = [];
        foreach ($headers as $index => $header) {
            if ($header === "") continue;
            $row[$header] = $data[$index] ?? "";
        }
        $rows[] = ["row_no" => $rowNo, "data" => $row];
    }

    $zip->close();
    return $rows;
}

function parseImportFile($path, $extension) {
    if ($extension === "csv") return parseCsvFile($path);
    if ($extension === "xlsx") return parseXlsxFile($path);
    throw new Exception("Unsupported import file.");
}

function chargePayload($row) {
    $payload = [
        "charge_no" => rowValue($row, ["CHARGE NO", "CHARGE_NO", "AUDIT NO", "REFERENCE NO"]),
        "qtr" => strtoupper(rowValue($row, ["QTR", "QUARTER"])),
        "report_year" => intval(rowValue($row, ["YEAR", "REPORT YEAR"])),
        "report_month" => strtoupper(rowValue($row, ["MONTH", "REPORT MONTH"])),
        "inventory_date" => dateValue(rowValue($row, ["INVENTORY DATE", "DATE"])),
        "assigned_branch" => strtoupper(rowValue($row, ["BRANCH", "ASSIGNED BRANCH"])),
        "company" => rowValue($row, ["COMPANY"]),
        "sub_company" => rowValue($row, ["SUB COMPANY", "SUB_COMPANY"]),
        "area_section" => rowValue($row, ["AREA/SECTION", "AREA SECTION", "AREA"]),
        "charge_type" => rowValue($row, ["CHARGES TYPE", "CHARGE TYPE", "TYPE"]),
        "audit_remarks" => rowValue($row, ["REMARKS", "AUDIT REMARKS"]),
        "item_code" => strtoupper(rowValue($row, ["CODE", "ITEM CODE", "SKU"])),
        "qty_out" => amountValue(rowValue($row, ["QTY (OUT)", "QTY OUT", "OUT"])),
        "qty_in" => amountValue(rowValue($row, ["QTY (IN)", "QTY IN", "IN"])),
        "qty_not_for_in_out" => amountValue(rowValue($row, ["QTY NOT FOR (IN/OUT)", "QTY NOT FOR IN OUT"])),
        "control_no" => rowValue($row, ["DISCREPANCY/CHARGE SLIP CTRL NO.", "CONTROL NO", "CTRL NO"]),
        "amount" => amountValue(rowValue($row, ["CHARGES AMOUNT", "AMOUNT", "CHARGE AMOUNT"])),
        "employee_name" => rowValue($row, ["NAME EMPLOYEE", "EMPLOYEE NAME", "NAME OF EMPLOYEE"]),
        "employee_id" => rowValue($row, ["EMPLOYEE ID", "EMPLOYEE CODE"]),
        "employee_status" => strtoupper(rowValue($row, ["EMPLOYEE STATUS", "STATUS"])),
        "description" => rowValue($row, ["DESCRIPTION", "FINDINGS", "DETAILS"]),
        "status" => "FOR_REVIEW"
    ];

    $errors = [];
    if ($payload["assigned_branch"] === "") $errors[] = "Missing branch.";
    if ($payload["charge_type"] === "" && $payload["employee_name"] === "" && $payload["audit_remarks"] === "" && $payload["description"] === "") {
        $errors[] = "Missing charge type, employee, remarks, or description.";
    }

    if ($payload["description"] === "") {
        $payload["description"] = trim($payload["audit_remarks"] ?: "Imported audit charge.");
    }

    return [$payload, $errors];
}

function adjustmentPayload($row) {
    $payload = [
        "adjustment_no" => rowValue($row, ["ADJUSTMENT NO", "ADJUSTMENT_NO", "REFERENCE NO"]),
        "posted_month" => strtoupper(rowValue($row, ["POSTED MONTH", "MONTH"])),
        "adjustment_created_date" => dateValue(rowValue($row, ["ADJUSTMENT CREATED DATE", "CREATED DATE"])),
        "adjustment_posted_date" => dateValue(rowValue($row, ["ADJUSTMENT POSTED DATE", "POSTED DATE"])),
        "findings_of" => strtoupper(rowValue($row, ["FINDINGS OF", "FINDINGS"])),
        "area_section" => rowValue($row, ["AREA/SECTION", "AREA SECTION", "AREA"]),
        "company" => rowValue($row, ["COMPANY"]),
        "transacting_branch" => strtoupper(rowValue($row, ["TRANSACTING BRANCH", "BRANCH"])),
        "warehouse_to_adjust" => strtoupper(rowValue($row, ["WAREHOUSE TO ADJUST", "WAREHOUSE"])),
        "reason_of_adjustment" => rowValue($row, ["REASONS OF ADJUSTMENT", "REASON OF ADJUSTMENT", "REASON"]),
        "adjustment_type" => rowValue($row, ["ADJUSTMENT TYPE", "TYPE"]),
        "ref_code" => rowValue($row, ["REF CODE", "REFERENCE CODE"]),
        "ref_no" => rowValue($row, ["REF NO.", "REF NO", "REFERENCE NO"]),
        "sku_count" => intval(amountValue(rowValue($row, ["NO. OF SKU'S", "NO OF SKUS", "SKU COUNT"]))),
        "item_qty" => amountValue(rowValue($row, ["ITEM QTY", "QTY"])),
        "total_amount" => amountValue(rowValue($row, ["TOTAL AMOUNT", "AMOUNT"])),
        "remarks" => rowValue($row, ["REMARKS", "NOTES", "DESCRIPTION"]),
        "status" => "FOR_REVIEW"
    ];

    $errors = [];
    if ($payload["posted_month"] === "") $errors[] = "Missing posted month.";
    if ($payload["findings_of"] === "") $errors[] = "Missing findings of.";
    if ($payload["reason_of_adjustment"] === "") $errors[] = "Missing reason of adjustment.";
    if ($payload["adjustment_type"] === "") $errors[] = "Missing adjustment type.";

    return [$payload, $errors];
}

function validateImportRow($conn, $importType, $row) {
    if ($importType === "charges") {
        [$payload, $errors] = chargePayload($row);
        if ($payload["charge_no"] !== "") {
            $exists = importCount($conn, "SELECT COUNT(*) AS total FROM audit_charges WHERE charge_no = ?", "s", $payload["charge_no"]);
            if ($exists > 0) $errors[] = "Duplicate charge no already exists.";
        }
        return [$payload, $errors];
    }

    [$payload, $errors] = adjustmentPayload($row);
    if ($payload["adjustment_no"] !== "") {
        $exists = importCount($conn, "SELECT COUNT(*) AS total FROM audit_adjustments WHERE adjustment_no = ?", "s", $payload["adjustment_no"]);
        if ($exists > 0) $errors[] = "Duplicate adjustment no already exists.";
    }
    return [$payload, $errors];
}

function createBatchFromUpload($conn, $importType, $originalName, $storedPath, $rows, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO audit_import_batches (import_type, original_file_name, stored_file_path, status, uploaded_by, uploaded_by_email)
         VALUES (?, ?, ?, 'PREVIEW', ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "sssis", $importType, $originalName, $storedPath, $userId, $userEmail);
    mysqli_stmt_execute($stmt);
    $batchId = mysqli_insert_id($conn);

    $total = 0;
    $valid = 0;
    $error = 0;

    foreach ($rows as $sourceRow) {
        $total++;
        [$payload, $errors] = validateImportRow($conn, $importType, $sourceRow["data"]);
        $status = count($errors) > 0 ? "ERROR" : "VALID";
        if ($status === "VALID") $valid++; else $error++;
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $errorText = implode(" ", $errors);
        $rowNo = intval($sourceRow["row_no"]);
        $stmtRow = mysqli_prepare(
            $conn,
            "INSERT INTO audit_import_rows (batch_id, row_no, payload_json, validation_status, validation_errors)
             VALUES (?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmtRow, "iisss", $batchId, $rowNo, $json, $status, $errorText);
        mysqli_stmt_execute($stmtRow);
    }

    $stmtUpdate = mysqli_prepare($conn, "UPDATE audit_import_batches SET total_rows = ?, valid_rows = ?, error_rows = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmtUpdate, "iiii", $total, $valid, $error, $batchId);
    mysqli_stmt_execute($stmtUpdate);

    return $batchId;
}

function generatedRecordNo($prefix, $rowId) {
    return $prefix . "-IMP-" . date("Ymd-His") . "-" . strtoupper(substr(hash("sha1", (string)$rowId . microtime(true)), 0, 5));
}

function insertChargeFromPayload($conn, $payload, $rowId, $userId, $userEmail) {
    $chargeNo = trim($payload["charge_no"] ?? "") ?: generatedRecordNo("AUD", $rowId);
    $qtr = $payload["qtr"] ?? "";
    $year = intval($payload["report_year"] ?? 0);
    $month = $payload["report_month"] ?? "";
    $company = $payload["company"] ?? "";
    $subCompany = $payload["sub_company"] ?? "";
    $branch = $payload["assigned_branch"] ?? "";
    $area = $payload["area_section"] ?? "";
    $employee = $payload["employee_name"] ?? "";
    $employeeId = $payload["employee_id"] ?? "";
    $employeeStatus = $payload["employee_status"] ?? "";
    $chargeType = $payload["charge_type"] ?? "";
    $itemCode = $payload["item_code"] ?? "";
    $qtyOut = floatval($payload["qty_out"] ?? 0);
    $qtyIn = floatval($payload["qty_in"] ?? 0);
    $qtyNot = floatval($payload["qty_not_for_in_out"] ?? 0);
    $controlNo = $payload["control_no"] ?? "";
    $amount = floatval($payload["amount"] ?? 0);
    $inventoryDate = $payload["inventory_date"] ?? null;
    $incidentDate = $inventoryDate;
    $description = $payload["description"] ?? "Imported audit charge.";
    $remarks = $payload["audit_remarks"] ?? "";
    $attachmentPath = "";
    $attachmentName = "";
    $status = "FOR_REVIEW";

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO audit_charges
        (charge_no, qtr, report_year, report_month, company, sub_company, assigned_branch, area_section, employee_name, employee_id, employee_status, charge_type, item_code, qty_out, qty_in, qty_not_for_in_out, control_no, amount, inventory_date, incident_date, description, audit_remarks, attachment_path, attachment_name, status, created_by, created_by_email)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param(
        $stmt,
        "ssissssssssssdddsdsssssssis",
        $chargeNo,
        $qtr,
        $year,
        $month,
        $company,
        $subCompany,
        $branch,
        $area,
        $employee,
        $employeeId,
        $employeeStatus,
        $chargeType,
        $itemCode,
        $qtyOut,
        $qtyIn,
        $qtyNot,
        $controlNo,
        $amount,
        $inventoryDate,
        $incidentDate,
        $description,
        $remarks,
        $attachmentPath,
        $attachmentName,
        $status,
        $userId,
        $userEmail
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception(mysqli_error($conn));
    }

    $chargeId = mysqli_insert_id($conn);
    $details = "Imported from Audit import preview.";
    $stmtLog = mysqli_prepare(
        $conn,
        "INSERT INTO audit_charge_logs (charge_id, charge_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, 'IMPORT_CHARGE', '', ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmtLog, "isssis", $chargeId, $chargeNo, $status, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmtLog);

    return $chargeNo;
}

function insertAdjustmentFromPayload($conn, $payload, $rowId, $userId, $userEmail) {
    $adjustmentNo = trim($payload["adjustment_no"] ?? "") ?: generatedRecordNo("ADJ", $rowId);
    $status = "FOR_REVIEW";
    $postedMonth = $payload["posted_month"] ?? "";
    $createdDate = $payload["adjustment_created_date"] ?? null;
    $postedDate = $payload["adjustment_posted_date"] ?? null;
    $findingsOf = $payload["findings_of"] ?? "";
    $area = $payload["area_section"] ?? "";
    $company = $payload["company"] ?? "";
    $branch = $payload["transacting_branch"] ?? "";
    $warehouse = $payload["warehouse_to_adjust"] ?? "";
    $reason = $payload["reason_of_adjustment"] ?? "";
    $type = $payload["adjustment_type"] ?? "";
    $refCode = $payload["ref_code"] ?? "";
    $refNo = $payload["ref_no"] ?? "";
    $skuCount = intval($payload["sku_count"] ?? 0);
    $itemQty = floatval($payload["item_qty"] ?? 0);
    $totalAmount = floatval($payload["total_amount"] ?? 0);
    $proofPath = "";
    $proofName = "";
    $remarks = $payload["remarks"] ?? "";

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO audit_adjustments
        (adjustment_no, status, posted_month, adjustment_created_date, adjustment_posted_date, findings_of, area_section, company, transacting_branch, warehouse_to_adjust, reason_of_adjustment, adjustment_type, ref_code, ref_no, sku_count, item_qty, total_amount, proof_path, proof_name, remarks, encoded_by, encoded_by_email)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param(
        $stmt,
        "ssssssssssssssiddsssis",
        $adjustmentNo,
        $status,
        $postedMonth,
        $createdDate,
        $postedDate,
        $findingsOf,
        $area,
        $company,
        $branch,
        $warehouse,
        $reason,
        $type,
        $refCode,
        $refNo,
        $skuCount,
        $itemQty,
        $totalAmount,
        $proofPath,
        $proofName,
        $remarks,
        $userId,
        $userEmail
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception(mysqli_error($conn));
    }

    $adjustmentId = mysqli_insert_id($conn);
    $details = "Imported from Audit import preview.";
    $stmtLog = mysqli_prepare(
        $conn,
        "INSERT INTO audit_adjustment_logs (adjustment_id, adjustment_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, 'IMPORT_ADJUSTMENT', '', ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmtLog, "isssis", $adjustmentId, $adjustmentNo, $status, $details, $userId, $userEmail);
    mysqli_stmt_execute($stmtLog);

    return $adjustmentNo;
}

function importBatch($conn, $batchId, $userId, $userEmail) {
    $batchRows = importRows($conn, "SELECT * FROM audit_import_batches WHERE id = ? LIMIT 1", "i", $batchId);
    if (count($batchRows) === 0) throw new Exception("Import batch not found.");
    $batch = $batchRows[0];
    if ($batch["status"] !== "PREVIEW") throw new Exception("This import batch is already " . $batch["status"] . ".");

    $rows = importRows($conn, "SELECT * FROM audit_import_rows WHERE batch_id = ? AND validation_status = 'VALID' AND imported_record_no IS NULL ORDER BY row_no ASC", "i", $batchId);
    $imported = 0;

    mysqli_begin_transaction($conn);
    try {
        foreach ($rows as $row) {
            $payload = json_decode($row["payload_json"], true);
            if (!is_array($payload)) continue;
            if ($batch["import_type"] === "charges") {
                $recordNo = insertChargeFromPayload($conn, $payload, intval($row["id"]), $userId, $userEmail);
            } else {
                $recordNo = insertAdjustmentFromPayload($conn, $payload, intval($row["id"]), $userId, $userEmail);
            }
            $stmt = mysqli_prepare($conn, "UPDATE audit_import_rows SET imported_record_no = ? WHERE id = ?");
            $rowId = intval($row["id"]);
            mysqli_stmt_bind_param($stmt, "si", $recordNo, $rowId);
            mysqli_stmt_execute($stmt);
            $imported++;
        }

        $now = date("Y-m-d H:i:s");
        $stmtBatch = mysqli_prepare($conn, "UPDATE audit_import_batches SET status = 'IMPORTED', imported_rows = ?, imported_at = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtBatch, "isi", $imported, $now, $batchId);
        mysqli_stmt_execute($stmtBatch);
        mysqli_commit($conn);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        throw $e;
    }

    return $imported;
}

createImportTables($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "upload_import") {
        $importType = $_POST["import_type"] ?? "";
        if (!in_array($importType, ["charges", "adjustments"], true)) {
            importFlash("error", "Please select Charges or Adjustments import type.");
            header("Location: audit_import.php");
            exit;
        }

        try {
            [$original, $storedPath, $absolutePath, $extension] = saveImportUpload("import_file");
            $parsedRows = parseImportFile($absolutePath, $extension);
            if (count($parsedRows) === 0) {
                throw new Exception("No readable rows found. Make sure the first row contains column headers.");
            }
            if (count($parsedRows) > 1000) {
                throw new Exception("Import limit is 1,000 rows per upload. Please split the file.");
            }
            $batchId = createBatchFromUpload($conn, $importType, $original, $storedPath, $parsedRows, $user_id, $email);
            importFlash("success", "Import preview created. Review the rows before confirming.");
            header("Location: audit_import.php?batch_id=" . intval($batchId));
            exit;
        } catch (Exception $e) {
            importFlash("error", $e->getMessage());
            header("Location: audit_import.php");
            exit;
        }
    }

    if ($action === "confirm_import") {
        $batchId = intval($_POST["batch_id"] ?? 0);
        try {
            $imported = importBatch($conn, $batchId, $user_id, $email);
            importFlash("success", $imported . " rows imported successfully.");
        } catch (Exception $e) {
            importFlash("error", "Import failed: " . $e->getMessage());
        }
        header("Location: audit_import.php?batch_id=" . $batchId);
        exit;
    }

    if ($action === "cancel_import") {
        $batchId = intval($_POST["batch_id"] ?? 0);
        $stmt = mysqli_prepare($conn, "UPDATE audit_import_batches SET status = 'CANCELLED' WHERE id = ? AND status = 'PREVIEW'");
        mysqli_stmt_bind_param($stmt, "i", $batchId);
        mysqli_stmt_execute($stmt);
        importFlash("success", "Import preview cancelled.");
        header("Location: audit_import.php?batch_id=" . $batchId);
        exit;
    }
}

$batchId = intval($_GET["batch_id"] ?? 0);
$selectedBatch = null;
$previewRows = [];
if ($batchId > 0) {
    $batchRows = importRows($conn, "SELECT * FROM audit_import_batches WHERE id = ? LIMIT 1", "i", $batchId);
    $selectedBatch = $batchRows[0] ?? null;
    if ($selectedBatch) {
        $previewRows = importRows($conn, "SELECT * FROM audit_import_rows WHERE batch_id = ? ORDER BY row_no ASC LIMIT 200", "i", $batchId);
    }
}

$recentBatches = importRows($conn, "SELECT * FROM audit_import_batches ORDER BY created_at DESC LIMIT 20");
$success = getImportFlash("success");
$error = getImportFlash("error");

function payloadPreview($payloadJson, $importType) {
    $payload = json_decode($payloadJson, true);
    if (!is_array($payload)) return [];
    if ($importType === "charges") {
        return [
            "No." => $payload["charge_no"] ?: "(auto)",
            "Branch" => $payload["assigned_branch"] ?? "",
            "Type" => $payload["charge_type"] ?? "",
            "Employee" => $payload["employee_name"] ?? "",
            "Amount" => number_format(floatval($payload["amount"] ?? 0), 2),
        ];
    }
    return [
        "No." => $payload["adjustment_no"] ?: "(auto)",
        "Month" => $payload["posted_month"] ?? "",
        "Branch" => $payload["transacting_branch"] ?? "",
        "Reason" => $payload["reason_of_adjustment"] ?? "",
        "Amount" => number_format(floatval($payload["total_amount"] ?? 0), 2),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <meta charset="UTF-8">
    <title>Audit Import | ORDESK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { box-sizing:border-box; font-family:Arial, sans-serif !important; letter-spacing:normal !important; }
        :root { --blue:#244a95; --blue2:#2e5dbd; --muted:#667085; --line:#e1e8f7; --page:#f4f7fb; }
        body { margin:0; background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%); color:#17233c; }
        .main { margin-left:260px; padding:30px; }
        .topbar, .panel, .stat-card { background:#fff; border:1px solid var(--line); border-radius:20px; box-shadow:0 8px 25px rgba(0,0,0,.06); }
        .topbar { padding:26px 28px; margin-bottom:18px; display:flex; justify-content:space-between; gap:18px; flex-wrap:wrap; }
        .topbar h1 { margin:0; color:var(--blue); font-size:32px; }
        .topbar p, .panel-sub { color:var(--muted); font-weight:700; line-height:1.45; }
        .panel { padding:24px; margin-bottom:18px; }
        .panel h2 { margin:0; color:var(--blue); font-size:22px; }
        .grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
        .stat-card { padding:18px; }
        .stat-card h3 { margin:0 0 10px; color:#344054; font-size:13px; }
        .stat-card p { margin:0; color:var(--blue); font-size:26px; font-weight:900; }
        label { display:block; color:#344054; font-size:12px; font-weight:900; margin:14px 0 7px; }
        input, select { width:100%; border:1px solid #d5dce8; border-radius:12px; padding:12px 13px; color:#111827; background:#fff; min-height:44px; }
        input:focus, select:focus { border-color:#2e5dbd; box-shadow:0 0 0 3px rgba(46,93,189,.12); outline:none; }
        .form-grid { display:grid; grid-template-columns:260px 1fr auto; gap:12px; align-items:end; }
        .button-row { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:14px; }
        .btn { border:none; border-radius:12px; padding:11px 15px; cursor:pointer; font-weight:900; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; white-space:nowrap; font-size:13px; }
        .btn-primary { background:linear-gradient(135deg,#2e5dbd,#244a95); color:#fff; }
        .btn-light { background:#eef3fb; color:#244a95; }
        .btn-danger { background:#e63247; color:#fff; }
        .pill { display:inline-flex; align-items:center; justify-content:center; border-radius:999px; padding:7px 11px; font-size:12px; font-weight:900; border:1px solid transparent; }
        .blue { background:#edf3ff; color:#244a95; border-color:#dce7fa; }
        .green { background:#e8f8ed; color:#147a32; border-color:#bfe8ca; }
        .orange { background:#fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background:#ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background:#eef1f6; color:#334155; border-color:#dbe3ef; }
        .message, .error { border-radius:16px; padding:14px 18px; margin-bottom:16px; font-weight:900; }
        .message { background:#e8f8ed; color:#147a32; }
        .error { background:#ffe5e5; color:#b00020; }
        .notice { border:1px solid #dce7fa; background:#f8fbff; border-radius:14px; padding:14px; color:#475467; font-weight:800; line-height:1.45; margin-top:14px; }
        .table-wrap { overflow-x:auto; border:1px solid #edf2ff; border-radius:16px; }
        table { width:100%; min-width:980px; border-collapse:collapse; }
        th { background:#edf3ff; color:var(--blue); text-align:left; padding:14px; font-size:12px; text-transform:uppercase; font-weight:900; }
        td { padding:14px; border-bottom:1px solid #eef1f5; color:#334155; font-size:13px; font-weight:700; vertical-align:top; }
        tr:nth-child(even) td { background:#fbfdff; }
        .empty { text-align:center; padding:28px; color:#667085; font-weight:900; }
        small { color:#667085; font-weight:800; }
        @media (max-width:1000px) { .grid, .form-grid { grid-template-columns:1fr; } }
        @media (max-width:760px) { .main { margin-left:0; padding:18px; } .topbar h1 { font-size:27px; } }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>
<div class="main">
    <div class="topbar">
        <div>
            <h1>Audit Import</h1>
            <p>Upload old Audit CSV/XLSX files, preview validated rows, then confirm import into ORDESK.</p>
        </div>
        <div class="button-row">
            <span class="pill blue">AUDIT</span>
            <span class="pill gray"><?php echo h($full_name ?: $email); ?></span>
        </div>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="panel">
        <h2>Upload Import File</h2>
        <p class="panel-sub">Use CSV export from Excel/Google Sheets for best compatibility. XLSX is ready once PHP ZipArchive is enabled.</p>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="upload_import">
            <div class="form-grid">
                <div>
                    <label>Import Type</label>
                    <select name="import_type" required>
                        <option value="">Select Type</option>
                        <option value="charges">Charges / Findings</option>
                        <option value="adjustments">Adjustments</option>
                    </select>
                </div>
                <div>
                    <label>CSV / XLSX File</label>
                    <input type="file" name="import_file" accept=".csv,.xlsx" required>
                </div>
                <button class="btn btn-primary" type="submit">Upload & Preview</button>
            </div>
        </form>
        <?php if (!class_exists("ZipArchive")): ?>
            <div class="notice">XLSX note: PHP ZipArchive is currently disabled on this XAMPP PHP. Export Excel/Google Sheets as CSV for now, or enable the PHP zip extension for direct XLSX import.</div>
        <?php endif; ?>
    </div>

    <?php if ($selectedBatch): ?>
        <div class="grid">
            <div class="stat-card"><h3>Total Rows</h3><p><?php echo intval($selectedBatch["total_rows"]); ?></p><small><?php echo h($selectedBatch["original_file_name"]); ?></small></div>
            <div class="stat-card"><h3>Valid Rows</h3><p><?php echo intval($selectedBatch["valid_rows"]); ?></p><small>Ready to import</small></div>
            <div class="stat-card"><h3>Error Rows</h3><p><?php echo intval($selectedBatch["error_rows"]); ?></p><small>Needs file correction</small></div>
        </div>

        <div class="panel">
            <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px;">
                <div>
                    <h2>Import Preview</h2>
                    <p class="panel-sub"><?php echo h(strtoupper($selectedBatch["import_type"])); ?> / Status: <?php echo h($selectedBatch["status"]); ?></p>
                </div>
                <?php if ($selectedBatch["status"] === "PREVIEW"): ?>
                    <div class="button-row" style="margin-top:0;">
                        <?php if (intval($selectedBatch["valid_rows"]) > 0): ?>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="confirm_import">
                                <input type="hidden" name="batch_id" value="<?php echo intval($selectedBatch["id"]); ?>">
                                <button class="btn btn-primary" type="submit">Confirm Import</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="cancel_import">
                            <input type="hidden" name="batch_id" value="<?php echo intval($selectedBatch["id"]); ?>">
                            <button class="btn btn-danger" type="submit">Cancel Preview</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>Status</th>
                            <th>Main Data</th>
                            <th>Errors</th>
                            <th>Imported Record</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewRows as $row): ?>
                            <?php $preview = payloadPreview($row["payload_json"], $selectedBatch["import_type"]); ?>
                            <tr>
                                <td><?php echo intval($row["row_no"]); ?></td>
                                <td><span class="pill <?php echo $row["validation_status"] === "VALID" ? "green" : "red"; ?>"><?php echo h($row["validation_status"]); ?></span></td>
                                <td>
                                    <?php foreach ($preview as $label => $value): ?>
                                        <b><?php echo h($label); ?>:</b> <?php echo h($value); ?><br>
                                    <?php endforeach; ?>
                                </td>
                                <td><?php echo h($row["validation_errors"] ?: "-"); ?></td>
                                <td><?php echo h($row["imported_record_no"] ?: "-"); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($previewRows) === 0): ?><tr><td colspan="5" class="empty">No preview rows found.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="panel">
        <h2>Recent Imports</h2>
        <p class="panel-sub">Latest import previews and confirmed imports.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Type</th><th>File</th><th>Status</th><th>Rows</th><th>Uploaded By</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($recentBatches as $batch): ?>
                        <tr>
                            <td><?php echo h($batch["created_at"]); ?></td>
                            <td><?php echo h(strtoupper($batch["import_type"])); ?></td>
                            <td><?php echo h($batch["original_file_name"]); ?></td>
                            <td><span class="pill <?php echo $batch["status"] === "IMPORTED" ? "green" : ($batch["status"] === "CANCELLED" ? "red" : "blue"); ?>"><?php echo h($batch["status"]); ?></span></td>
                            <td><?php echo intval($batch["valid_rows"]); ?> valid / <?php echo intval($batch["error_rows"]); ?> errors</td>
                            <td><?php echo h($batch["uploaded_by_email"]); ?></td>
                            <td><a class="btn btn-light" href="audit_import.php?batch_id=<?php echo intval($batch["id"]); ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($recentBatches) === 0): ?><tr><td colspan="7" class="empty">No imports yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
