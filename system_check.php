<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";

ordesk_require_admin();

$role = strtoupper($_SESSION["role"] ?? "");

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function checkTableExists($conn, $tableName) {
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");
    return $result && mysqli_num_rows($result) > 0;
}

function checkWritableOrCreatableDirectory($path) {
    if (is_dir($path)) {
        return is_writable($path);
    }

    $parent = dirname($path);
    return is_dir($parent) && is_writable($parent);
}

function addSystemCheck(&$checks, $group, $name, $status, $details) {
    $checks[] = [
        "group" => $group,
        "name" => $name,
        "status" => $status,
        "details" => $details
    ];
}

function addDeploymentItem(&$items, $phase, $name, $status, $details) {
    $items[] = [
        "phase" => $phase,
        "name" => $name,
        "status" => $status,
        "details" => $details
    ];
}

function systemCheckFormatBytes($bytes) {
    $bytes = max(0, intval($bytes));
    $units = ["B", "KB", "MB", "GB", "TB"];
    $index = 0;

    while ($bytes >= 1024 && $index < count($units) - 1) {
        $bytes = $bytes / 1024;
        $index++;
    }

    return ($index === 0 ? strval($bytes) : number_format($bytes, 2)) . " " . $units[$index];
}

function systemCheckParsePhpSize($value) {
    $value = trim((string)$value);
    if ($value === "") {
        return 0;
    }

    if ($value === "-1") {
        return -1;
    }

    $unit = strtolower(substr($value, -1));
    $number = floatval($value);

    if ($unit === "g") {
        $number *= 1024 * 1024 * 1024;
    } elseif ($unit === "m") {
        $number *= 1024 * 1024;
    } elseif ($unit === "k") {
        $number *= 1024;
    }

    return intval($number);
}

function systemCheckFormatPhpSize($bytes) {
    if (intval($bytes) < 0) {
        return "Unlimited";
    }

    return systemCheckFormatBytes($bytes);
}

function systemCheckAgeLabel($timestamp) {
    if (!$timestamp) {
        return "unknown age";
    }

    $seconds = max(0, time() - intval($timestamp));
    if ($seconds < 3600) {
        $minutes = max(1, intval(floor($seconds / 60)));
        return $minutes . " minute" . ($minutes === 1 ? "" : "s") . " ago";
    }

    if ($seconds < 86400) {
        $hours = intval(floor($seconds / 3600));
        return $hours . " hour" . ($hours === 1 ? "" : "s") . " ago";
    }

    $days = intval(floor($seconds / 86400));
    return $days . " day" . ($days === 1 ? "" : "s") . " ago";
}

function systemCheckQuoteIdentifier($identifier) {
    return "`" . str_replace("`", "``", (string)$identifier) . "`";
}

function systemCheckColumnExists($conn, $tableName, $columnName) {
    if (!$conn || !checkTableExists($conn, $tableName)) {
        return false;
    }

    $quotedTable = systemCheckQuoteIdentifier($tableName);
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM $quotedTable LIKE '$safeColumn'");
    return $result && mysqli_num_rows($result) > 0;
}

function systemCheckCountRows($conn, $tableName, $whereClause = "") {
    if (!$conn || !checkTableExists($conn, $tableName)) {
        return null;
    }

    $quotedTable = systemCheckQuoteIdentifier($tableName);
    $sql = "SELECT COUNT(*) AS total FROM $quotedTable";
    if (trim($whereClause) !== "") {
        $sql .= " WHERE " . $whereClause;
    }

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function systemCheckDirectoryStats($path) {
    $stats = ["files" => 0, "bytes" => 0];

    if (!is_dir($path)) {
        return $stats;
    }

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $stats["files"]++;
                $stats["bytes"] += $item->getSize();
            }
        }
    } catch (Exception $e) {
        return $stats;
    }

    return $stats;
}

function systemCheckLatestFile($directory, $pattern) {
    $files = glob($directory . DIRECTORY_SEPARATOR . $pattern);

    if (!$files) {
        return null;
    }

    usort($files, function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });

    $path = $files[0];
    return [
        "name" => basename($path),
        "path" => $path,
        "size" => filesize($path),
        "timestamp" => filemtime($path),
        "created" => date("Y-m-d H:i:s", filemtime($path))
    ];
}

$checks = [];
$appEnv = ordesk_app_env();
$requiredTables = [
    "users" => "User accounts, roles, and login access",
    "login_attempts" => "Login rate limiting and temporary lock records",
    "activity_logs" => "System movement history",
    "supply_allotments" => "Monthly Supplies allotments",
    "supply_monthly_issues" => "Monthly Supplies issue history",
    "supply_runout_flags" => "Monthly Supplies run-out flags",
    "pouches" => "Pouch Delivery records",
    "pouch_items" => "Pouch item rows",
    "pouch_receipts" => "Pouch receiving proof",
    "display_assets" => "Display Asset records",
    "display_asset_logs" => "Display Asset history",
    "billing_tickets" => "Billing ticket records",
    "billing_ticket_items" => "Billing ticket item rows",
    "billing_history_logs" => "Billing ticket history",
    "billing_card_tickets" => "Sales Payment Approval records",
    "billing_card_ticket_logs" => "Sales Payment Approval history",
    "job_tickets" => "Jobs Ticketing records",
    "job_ticket_logs" => "Jobs Ticketing history",
    "audit_charges" => "Audit charge records",
    "audit_charge_logs" => "Audit charge history",
    "audit_adjustments" => "Audit adjustment tracker records",
    "audit_adjustment_logs" => "Audit adjustment tracker history",
    "audit_import_batches" => "Audit Excel/CSV import batches",
    "audit_import_rows" => "Audit Excel/CSV import staging rows",
    "creative_requests" => "Marketing request records",
    "creative_request_logs" => "Marketing request history",
    "hr_tickets" => "HR ticket records",
    "hr_ticket_logs" => "HR ticket history",
    "department_inventory_requests" => "HR inventory requests",
    "department_files" => "Secure department storage records",
    "department_file_logs" => "Secure department storage access history",
    "creative_material_items" => "Creatives materials inventory records",
    "creative_material_dispatches" => "Creatives material dispatch and return workflow",
    "creative_material_logs" => "Creatives materials inventory history"
];

$requiredFiles = [
    ".htaccess" => "Root Apache protection",
    "config/.htaccess" => "Blocks direct config access",
    "helpers/.htaccess" => "Blocks direct helper access",
    "uploads/.htaccess" => "Blocks script execution inside uploads",
    "private_storage/.htaccess" => "Blocks direct secure storage access",
    "helpers/bootstrap.php" => "Runtime and session hardening",
    "helpers/security.php" => "CSRF helpers",
    "helpers/password_policy.php" => "Password strength policy helpers",
    "helpers/upload.php" => "Upload validation helpers",
    "helpers/admin_control.php" => "Admin Control Center monitoring helpers",
    "config/database.php" => "Database connection config",
    ".env.production.example" => "Production environment template",
    "DEPLOYMENT_GUIDE.md" => "Live deployment guide",
    "tools/.htaccess" => "Blocks direct access to CLI deployment tools",
    "tools/export_database.php" => "CLI SQL backup export helper",
    "tools/create_deployment_package.php" => "CLI code package helper",
    "tools/create_deployment_package.ps1" => "PowerShell package helper for XAMPP when PHP zip is unavailable",
    "deployment_exports/.htaccess" => "Blocks browser access to generated backups and packages",
    "secure_storage.php" => "Secure department storage page",
    "secure_file.php" => "Protected file download route",
    "file_access_logs.php" => "Admin secure file access audit dashboard"
];

$requiredRouteFiles = [
    "login.php" => "Login and first access route",
    "dashboard.php" => "Admin dashboard overview",
    "users.php" => "User and role management",
    "activity_logs.php" => "System activity audit trail",
    "file_access_logs.php" => "Secure storage access log",
    "admin_control_overview.php" => "Admin Control Center overview",
    "admin_issue_center.php" => "Admin issue detection dashboard",
    "admin_ticket_monitor.php" => "Admin all-ticket monitoring dashboard",
    "admin_user_activity.php" => "Admin user activity dashboard",
    "admin_department_overview.php" => "Admin department overview dashboard",
    "admin_import_error_logs.php" => "Admin import and error log dashboard",
    "pouch_delivery.php" => "Pouch Delivery workflow",
    "display_assets.php" => "Display Asset workflow",
    "jobs_ticketing.php" => "Jobs Ticketing workflow",
    "billing_ticketing.php" => "Billing Ticketing workflow",
    "card_ticketing.php" => "Sales Payment Approval workflow",
    "hr_ticketing.php" => "HR Requests workflow",
    "hr_inventory_request.php" => "HR Inventory Requests workflow",
    "audit.php" => "Audit charge monitoring",
    "audit_adjustments.php" => "Audit adjustment monitoring",
    "audit_import.php" => "Audit Excel/CSV import workflow",
    "creatives.php" => "Creatives requests and materials workflow",
    "secure_storage.php" => "Department storage workflow",
    "secure_file.php" => "Protected file access route",
    "reports.php" => "Reports dashboard",
    "system_check.php" => "Deployment readiness dashboard"
];

$uploadDirectories = [
    "uploads",
    "uploads/pouch_attachments",
    "uploads/billing_attachments",
    "uploads/card_ticketing",
    "uploads/jobs",
    "uploads/hr_requests",
    "uploads/hr_inventory",
    "uploads/audit",
    "uploads/creatives",
    "private_storage"
];

$storageScopeLabels = [
    "HR" => "HR Secure Storage",
    "CREATIVES" => "Creatives Department Storage",
    "BILLING" => "Billing Department Storage",
    "AUDIT" => "Audit Department Storage",
    "ADMIN_OFFICE" => "Admin Office Department Storage",
    "STOCK_CONTROL" => "Stock Control Department Storage"
];

addSystemCheck(
    $checks,
    "Runtime",
    "PHP version",
    version_compare(PHP_VERSION, "8.0.0", ">=") ? "ok" : "warn",
    "Detected PHP " . PHP_VERSION . ". PHP 8.0+ is recommended for production."
);

addSystemCheck(
    $checks,
    "Runtime",
    "Application environment",
    ordesk_is_production() ? "ok" : "warn",
    "ORDESK_ENV is currently '" . $appEnv . "'. Use production/live on the domain server."
);

// V2.1047 LOG Approval: warn when a listed LOG email is missing or has role CEO (would mix LOG with LGT).
$logMsgs = [];
foreach (ORDESK_LOG_APPROVER_EMAILS as $logEmail) {
    $logEmail = strtolower(trim((string)$logEmail));
    $lq = mysqli_prepare($conn, "SELECT role FROM users WHERE LOWER(email) = ? LIMIT 1");
    $lr = null;
    if ($lq) { mysqli_stmt_bind_param($lq, "s", $logEmail); mysqli_stmt_execute($lq); $lr = mysqli_fetch_assoc(mysqli_stmt_get_result($lq)); mysqli_stmt_close($lq); }
    if (!$lr) $logMsgs[] = $logEmail . ": no ORDESK account found";
    elseif (strtoupper((string)$lr["role"]) === "CEO") $logMsgs[] = $logEmail . ": has role CEO (must be a non-CEO account)";
}
addSystemCheck(
    $checks,
    "Runtime",
    "LOG approver list",
    $logMsgs ? "warn" : "ok",
    $logMsgs ? implode("; ", $logMsgs) : "All listed LOG approver emails have a non-CEO account."
);

$secureCookieReady = ordesk_is_https() || ordesk_env("ORDESK_FORCE_SECURE_COOKIES", "0") === "1";
addSystemCheck(
    $checks,
    "Runtime",
    "Secure session cookies",
    $secureCookieReady ? "ok" : "warn",
    $secureCookieReady ? "Secure cookies are enabled for this request." : "Use HTTPS on the live domain or set ORDESK_FORCE_SECURE_COOKIES=1."
);

$seedAccountsDisabled = ordesk_is_production() || ordesk_env("ORDESK_ALLOW_SEED_ACCOUNTS", "1") !== "1";
addSystemCheck(
    $checks,
    "Runtime",
    "Standard account seeding",
    $seedAccountsDisabled ? "ok" : "warn",
    $seedAccountsDisabled ? "Department seed accounts are disabled for production/live use." : "Department seed accounts are enabled for local setup only. Disable before live deployment."
);

$fileUploadsEnabled = ini_get("file_uploads") !== "0";
$uploadMaxBytes = systemCheckParsePhpSize(ini_get("upload_max_filesize"));
$postMaxBytes = systemCheckParsePhpSize(ini_get("post_max_size"));
$memoryLimitBytes = systemCheckParsePhpSize(ini_get("memory_limit"));
$maxExecutionTime = intval(ini_get("max_execution_time"));
$maxFileUploads = intval(ini_get("max_file_uploads"));
$minimumUploadBytes = 10 * 1024 * 1024;
$minimumPostBytes = 12 * 1024 * 1024;

addSystemCheck(
    $checks,
    "Runtime",
    "PHP file uploads",
    $fileUploadsEnabled ? "ok" : "fail",
    $fileUploadsEnabled ? "file_uploads is enabled." : "Enable file_uploads before using attachments and department storage."
);

addSystemCheck(
    $checks,
    "Runtime",
    "upload_max_filesize",
    $uploadMaxBytes >= $minimumUploadBytes ? "ok" : "warn",
    "Current value is " . ini_get("upload_max_filesize") . " (" . systemCheckFormatPhpSize($uploadMaxBytes) . "). Recommended minimum is 10 MB."
);

addSystemCheck(
    $checks,
    "Runtime",
    "post_max_size",
    $postMaxBytes >= max($uploadMaxBytes, $minimumPostBytes) ? "ok" : "warn",
    "Current value is " . ini_get("post_max_size") . " (" . systemCheckFormatPhpSize($postMaxBytes) . "). This should be larger than upload_max_filesize."
);

addSystemCheck(
    $checks,
    "Runtime",
    "memory_limit",
    ($memoryLimitBytes < 0 || $memoryLimitBytes >= 128 * 1024 * 1024) ? "ok" : "warn",
    "Current value is " . ini_get("memory_limit") . " (" . systemCheckFormatPhpSize($memoryLimitBytes) . "). Recommended minimum is 128 MB."
);

addSystemCheck(
    $checks,
    "Runtime",
    "max_execution_time",
    ($maxExecutionTime === 0 || $maxExecutionTime >= 30) ? "ok" : "warn",
    "Current value is " . ini_get("max_execution_time") . " seconds. 30 seconds or higher is safer for imports and backups."
);

addSystemCheck(
    $checks,
    "Runtime",
    "max_file_uploads",
    $maxFileUploads >= 10 ? "ok" : "warn",
    "Current value is " . ini_get("max_file_uploads") . ". 10 or higher is recommended for attachment-heavy workflows."
);

$requiredExtensions = ["mysqli", "fileinfo", "session", "json", "mbstring"];
foreach ($requiredExtensions as $extension) {
    addSystemCheck(
        $checks,
        "Runtime",
        "PHP extension: " . $extension,
        extension_loaded($extension) ? "ok" : "fail",
        extension_loaded($extension) ? "Loaded." : "Missing extension. Enable this before deployment."
    );
}

$recommendedExtensions = [
    "SimpleXML" => "Recommended for spreadsheet and XML-based import support.",
    "xmlreader" => "Recommended for reading Office spreadsheet structures.",
    "xmlwriter" => "Recommended for writing XML-based exports if added later."
];

foreach ($recommendedExtensions as $extension => $purpose) {
    addSystemCheck(
        $checks,
        "Runtime",
        "PHP extension: " . $extension,
        extension_loaded($extension) ? "ok" : "warn",
        extension_loaded($extension) ? "Loaded." : $purpose
    );
}

addSystemCheck(
    $checks,
    "Database",
    "Database connection",
    $conn ? "ok" : "fail",
    $conn ? "Connected to " . mysqli_get_host_info($conn) . "." : "Database connection is not available."
);

if ($conn) {
    addSystemCheck(
        $checks,
        "Database",
        "MySQL server",
        "ok",
        mysqli_get_server_info($conn)
    );
}

foreach ($requiredTables as $table => $purpose) {
    $exists = checkTableExists($conn, $table);
    addSystemCheck(
        $checks,
        "Database Tables",
        $table,
        $exists ? "ok" : "fail",
        $exists ? $purpose . " table found." : $purpose . " table is missing."
    );
}

foreach ($requiredFiles as $relativePath => $purpose) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relativePath);
    $exists = is_file($fullPath);
    $protectionReady = isset($protectionReady) ? $protectionReady && $exists : $exists;
    addSystemCheck(
        $checks,
        "Protection Files",
        $relativePath,
        $exists ? "ok" : "warn",
        $exists ? $purpose . " file found." : $purpose . " file is missing or not copied."
    );
}

foreach ($requiredRouteFiles as $relativePath => $purpose) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relativePath);
    $exists = is_file($fullPath);
    addSystemCheck(
        $checks,
        "Route Files",
        $relativePath,
        $exists ? "ok" : "fail",
        $exists ? $purpose . " file found." : $purpose . " file is missing from the application package."
    );
}

$uploadStorageReady = true;
foreach ($uploadDirectories as $relativePath) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relativePath);
    $ok = checkWritableOrCreatableDirectory($fullPath);
    $uploadStorageReady = $uploadStorageReady && $ok;
    addSystemCheck(
        $checks,
        "Upload Storage",
        $relativePath,
        $ok ? "ok" : "fail",
        $ok ? "Directory exists or can be created by PHP." : "Directory is not writable and cannot be created by PHP."
    );
}

$deploymentExportsPath = __DIR__ . DIRECTORY_SEPARATOR . "deployment_exports";
$deploymentExportsReady = checkWritableOrCreatableDirectory($deploymentExportsPath);
addSystemCheck(
    $checks,
    "Deployment Tools",
    "deployment_exports",
    $deploymentExportsReady ? "ok" : "fail",
    $deploymentExportsReady ? "Export folder exists or can be created by PHP CLI." : "Export folder is not writable and cannot be created."
);

$appDiskFreeBytes = @disk_free_space(__DIR__);
$appDiskTotalBytes = @disk_total_space(__DIR__);
$diskFreeReady = $appDiskFreeBytes === false || $appDiskFreeBytes >= 2 * 1024 * 1024 * 1024;
addSystemCheck(
    $checks,
    "Storage Capacity",
    "Server free disk space",
    $diskFreeReady ? "ok" : "warn",
    $appDiskFreeBytes === false
        ? "Disk free space could not be read on this server."
        : "Free space: " . systemCheckFormatBytes($appDiskFreeBytes) . " of " . systemCheckFormatBytes($appDiskTotalBytes) . ". Keep at least 2 GB free for uploads, backups, and logs."
);

$storageUsage = [];
foreach ($storageScopeLabels as $scope => $label) {
    $scopeFolder = __DIR__ . DIRECTORY_SEPARATOR . "private_storage" . DIRECTORY_SEPARATOR . $scope;
    $folderStats = systemCheckDirectoryStats($scopeFolder);

    $storageUsage[$scope] = [
        "label" => $label,
        "active" => 0,
        "archived" => 0,
        "records" => 0,
        "database_bytes" => 0,
        "folder_files" => $folderStats["files"],
        "folder_bytes" => $folderStats["bytes"]
    ];
}

if (checkTableExists($conn, "department_files")) {
    $usageResult = mysqli_query(
        $conn,
        "SELECT
            storage_scope,
            COUNT(*) AS records,
            SUM(CASE WHEN status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_files,
            SUM(CASE WHEN status = 'ARCHIVED' THEN 1 ELSE 0 END) AS archived_files,
            COALESCE(SUM(file_size), 0) AS database_bytes
         FROM department_files
         GROUP BY storage_scope"
    );

    if ($usageResult) {
        while ($row = mysqli_fetch_assoc($usageResult)) {
            $scope = strtoupper(trim($row["storage_scope"] ?? ""));
            if (!isset($storageUsage[$scope])) {
                $scopeFolder = __DIR__ . DIRECTORY_SEPARATOR . "private_storage" . DIRECTORY_SEPARATOR . preg_replace("/[^A-Z0-9_]/", "_", $scope);
                $folderStats = systemCheckDirectoryStats($scopeFolder);
                $storageUsage[$scope] = [
                    "label" => $scope,
                    "active" => 0,
                    "archived" => 0,
                    "records" => 0,
                    "database_bytes" => 0,
                    "folder_files" => $folderStats["files"],
                    "folder_bytes" => $folderStats["bytes"]
                ];
            }

            $storageUsage[$scope]["active"] = intval($row["active_files"] ?? 0);
            $storageUsage[$scope]["archived"] = intval($row["archived_files"] ?? 0);
            $storageUsage[$scope]["records"] = intval($row["records"] ?? 0);
            $storageUsage[$scope]["database_bytes"] = intval($row["database_bytes"] ?? 0);
        }
    }
}

$creativeProofStats = systemCheckDirectoryStats(__DIR__ . DIRECTORY_SEPARATOR . "private_storage" . DIRECTORY_SEPARATOR . "CREATIVE_MATERIALS");
$storageUsage["CREATIVE_MATERIALS"] = [
    "label" => "Creatives Materials Proofs",
    "active" => 0,
    "archived" => 0,
    "records" => $creativeProofStats["files"],
    "database_bytes" => 0,
    "folder_files" => $creativeProofStats["files"],
    "folder_bytes" => $creativeProofStats["bytes"]
];

$storageUsageTotals = ["records" => 0, "active" => 0, "archived" => 0, "database_bytes" => 0, "folder_files" => 0, "folder_bytes" => 0];
foreach ($storageUsage as $usage) {
    $storageUsageTotals["records"] += intval($usage["records"]);
    $storageUsageTotals["active"] += intval($usage["active"]);
    $storageUsageTotals["archived"] += intval($usage["archived"]);
    $storageUsageTotals["database_bytes"] += intval($usage["database_bytes"]);
    $storageUsageTotals["folder_files"] += intval($usage["folder_files"]);
    $storageUsageTotals["folder_bytes"] += intval($usage["folder_bytes"]);
}

$moduleDataTables = [
    "Users" => "users",
    "Pouches" => "pouches",
    "Display Assets" => "display_assets",
    "Jobs Tickets" => "job_tickets",
    "Billing Tickets" => "billing_tickets",
    "Sales Payment Approval Records" => "billing_card_tickets",
    "HR Requests" => "hr_tickets",
    "HR Inventory Requests" => "department_inventory_requests",
    "Audit Charges" => "audit_charges",
    "Audit Adjustments" => "audit_adjustments",
    "Audit Import Rows" => "audit_import_rows",
    "Creatives Requests" => "creative_requests",
    "Creatives Materials" => "creative_material_items",
    "Secure Storage Files" => "department_files",
    "Activity Logs" => "activity_logs"
];

$moduleDataSummary = [];
foreach ($moduleDataTables as $label => $tableName) {
    $count = systemCheckCountRows($conn, $tableName);
    $moduleDataSummary[] = [
        "label" => $label,
        "table" => $tableName,
        "count" => $count,
        "status" => $count === null ? "Missing" : "Ready"
    ];
}

$latestSqlBackup = systemCheckLatestFile($deploymentExportsPath, "*.sql");
$latestCodePackage = systemCheckLatestFile($deploymentExportsPath, "*.zip");
$sqlBackupReady = $latestSqlBackup !== null;
$codePackageReady = $latestCodePackage !== null;
$localExportCommand = "C:\\xampp\\php\\php.exe tools\\export_database.php";
$zipArchiveReady = class_exists("ZipArchive");
$localPackageCommand = $zipArchiveReady
    ? "C:\\xampp\\php\\php.exe tools\\create_deployment_package.php"
    : "powershell -ExecutionPolicy Bypass -File tools\\create_deployment_package.ps1";
$freshExportWindowSeconds = 48 * 60 * 60;
$sqlBackupFresh = $latestSqlBackup !== null && (time() - intval($latestSqlBackup["timestamp"])) <= $freshExportWindowSeconds;
$codePackageFresh = $latestCodePackage !== null && (time() - intval($latestCodePackage["timestamp"])) <= $freshExportWindowSeconds;

addSystemCheck(
    $checks,
    "Deployment Tools",
    "Latest SQL backup freshness",
    $latestSqlBackup === null ? "warn" : ($sqlBackupFresh ? "ok" : "warn"),
    $latestSqlBackup === null
        ? "No SQL backup found. Generate one before live upload."
        : "Latest SQL backup is " . systemCheckAgeLabel($latestSqlBackup["timestamp"]) . ". Regenerate if this is not today's final data."
);

addSystemCheck(
    $checks,
    "Deployment Tools",
    "Latest deployment ZIP freshness",
    $latestCodePackage === null ? "warn" : ($codePackageFresh ? "ok" : "warn"),
    $latestCodePackage === null
        ? "No deployment ZIP found. Create one after the latest code patch and SQL backup."
        : "Latest deployment ZIP is " . systemCheckAgeLabel($latestCodePackage["timestamp"]) . ". Regenerate after every code or database change."
);

addSystemCheck(
    $checks,
    "Deployment Tools",
    "PHP ZipArchive",
    $zipArchiveReady ? "ok" : "warn",
    $zipArchiveReady ? "ZipArchive is available for PHP package creation." : "PHP zip extension is not enabled. Use the PowerShell package helper or enable php_zip."
);

$dbEnvReady = ordesk_env("ORDESK_DB_HOST", "") !== ""
    && ordesk_env("ORDESK_DB_USER", "") !== ""
    && ordesk_env("ORDESK_DB_NAME", "") !== "";

$usersTableReady = checkTableExists($conn, "users");
$activeAdminCount = null;
$activeUserCount = null;
$inactiveUserCount = null;
$demoAccountCount = null;
$blankPasswordHashCount = null;

if ($usersTableReady) {
    $hasUserStatusColumn = systemCheckColumnExists($conn, "users", "status");
    $hasUserEmailColumn = systemCheckColumnExists($conn, "users", "email");
    $hasUserRoleColumn = systemCheckColumnExists($conn, "users", "role");
    $hasPasswordHashColumn = systemCheckColumnExists($conn, "users", "password_hash");

    if ($hasUserStatusColumn) {
        $activeUserCount = systemCheckCountRows($conn, "users", "UPPER(status) = 'ACTIVE'");
        $inactiveUserCount = systemCheckCountRows($conn, "users", "UPPER(status) <> 'ACTIVE'");
    }

    if ($hasUserRoleColumn) {
        $activeAdminWhere = "UPPER(role) = 'ADMIN'";
        if ($hasUserStatusColumn) {
            $activeAdminWhere .= " AND UPPER(status) = 'ACTIVE'";
        }
        $activeAdminCount = systemCheckCountRows($conn, "users", $activeAdminWhere);
    }

    if ($hasUserEmailColumn) {
        $demoAccountCount = systemCheckCountRows(
            $conn,
            "users",
            "LOWER(email) LIKE '%@monitoring.local' OR LOWER(email) LIKE '%example.%' OR LOWER(email) LIKE '%test%'"
        );
    }

    if ($hasPasswordHashColumn) {
        $blankPasswordHashCount = systemCheckCountRows($conn, "users", "password_hash IS NULL OR password_hash = ''");
    }
}

addSystemCheck(
    $checks,
    "Access Readiness",
    "Active admin accounts",
    $activeAdminCount !== null && $activeAdminCount > 0 ? "ok" : "warn",
    $activeAdminCount === null ? "Unable to count active admin accounts." : "Active admin accounts found: " . intval($activeAdminCount) . "."
);

addSystemCheck(
    $checks,
    "Access Readiness",
    "Active user accounts",
    $activeUserCount !== null && $activeUserCount > 0 ? "ok" : "warn",
    $activeUserCount === null ? "Unable to count active users." : "Active users: " . intval($activeUserCount) . ", inactive/non-active users: " . intval($inactiveUserCount ?? 0) . "."
);

addSystemCheck(
    $checks,
    "Access Readiness",
    "Demo or local emails",
    $demoAccountCount === 0 ? "ok" : "warn",
    $demoAccountCount === null ? "Unable to scan user emails." : "Accounts matching local/test email patterns: " . intval($demoAccountCount) . ". Replace these with real company emails before live rollout."
);

addSystemCheck(
    $checks,
    "Access Readiness",
    "Blank password hashes",
    $blankPasswordHashCount === null ? "warn" : ($blankPasswordHashCount === 0 ? "ok" : "fail"),
    $blankPasswordHashCount === null ? "Unable to scan password hashes." : "Users with blank password hashes: " . intval($blankPasswordHashCount) . "."
);

$accessReviewNeedsAttention = ($activeAdminCount !== null && $activeAdminCount <= 0)
    || ($demoAccountCount !== null && $demoAccountCount > 0)
    || ($blankPasswordHashCount !== null && $blankPasswordHashCount > 0);
$uploadLimitsReady = $fileUploadsEnabled
    && $uploadMaxBytes >= $minimumUploadBytes
    && $postMaxBytes >= max($uploadMaxBytes, $minimumPostBytes);

$deploymentChecklist = [];
addDeploymentItem(
    $deploymentChecklist,
    "Server",
    "Set production mode",
    ordesk_is_production() ? "ok" : "warn",
    "Set ORDESK_ENV=production or ORDESK_ENV=live on the domain server."
);
addDeploymentItem(
    $deploymentChecklist,
    "Server",
    "Enable HTTPS and secure cookies",
    $secureCookieReady ? "ok" : "warn",
    "Use SSL on the domain. If behind hosting/proxy, set ORDESK_FORCE_SECURE_COOKIES=1."
);
addDeploymentItem(
    $deploymentChecklist,
    "Server",
    "Confirm PHP upload limits",
    $uploadLimitsReady ? "ok" : "warn",
    "Set upload_max_filesize to at least 10M and post_max_size higher than upload_max_filesize for attachment uploads."
);
addDeploymentItem(
    $deploymentChecklist,
    "Database",
    "Use live database credentials",
    $dbEnvReady ? "ok" : "warn",
    "Set ORDESK_DB_HOST, ORDESK_DB_USER, ORDESK_DB_PASS, ORDESK_DB_NAME, and ORDESK_DB_PORT on the live server."
);
addDeploymentItem(
    $deploymentChecklist,
    "Database",
    "Generate latest SQL backup",
    $sqlBackupReady ? ($sqlBackupFresh ? "ok" : "warn") : "manual",
    $sqlBackupReady ? "Latest backup: " . $latestSqlBackup["name"] . " (" . systemCheckAgeLabel($latestSqlBackup["timestamp"]) . ")." : "Run " . $localExportCommand . " before upload."
);
addDeploymentItem(
    $deploymentChecklist,
    "Package",
    "Create deployment package",
    $codePackageReady ? ($codePackageFresh ? "ok" : "warn") : "manual",
    $codePackageReady ? "Latest package: " . $latestCodePackage["name"] . " (" . systemCheckAgeLabel($latestCodePackage["timestamp"]) . ")." : "Run " . $localPackageCommand . " after creating the SQL backup."
);
addDeploymentItem(
    $deploymentChecklist,
    "Database",
    "Import SQL backup on live server",
    "manual",
    "Create the live database, then import the latest SQL backup in phpMyAdmin or MySQL CLI before user testing."
);
addDeploymentItem(
    $deploymentChecklist,
    "Security",
    "Disable seed account helper",
    $seedAccountsDisabled ? "ok" : "warn",
    "Set ORDESK_ALLOW_SEED_ACCOUNTS=0 on live, and create real users manually."
);
addDeploymentItem(
    $deploymentChecklist,
    "Security",
    "Confirm protection files",
    !empty($protectionReady) ? "ok" : "warn",
    "Root, config, helpers, uploads, and private_storage protection files must be uploaded with the app."
);
addDeploymentItem(
    $deploymentChecklist,
    "Storage",
    "Confirm writable storage folders",
    $uploadStorageReady ? "ok" : "fail",
    "Uploads and private_storage must be writable by PHP but not directly browsable."
);
addDeploymentItem(
    $deploymentChecklist,
    "Storage",
    "Confirm hosting storage quota",
    $diskFreeReady ? "manual" : "warn",
    $appDiskFreeBytes === false
        ? "Ask hosting/provider for the available disk quota before enabling department storage."
        : "Current server free space is " . systemCheckFormatBytes($appDiskFreeBytes) . ". Confirm the live plan has enough storage for HR and department files."
);
addDeploymentItem(
    $deploymentChecklist,
    "Access",
    "Review real admin and department users",
    $accessReviewNeedsAttention ? "warn" : "manual",
    $accessReviewNeedsAttention
        ? "User access needs review: confirm active admin, replace local/demo emails, and reset department passwords."
        : "Confirm final user list, create real accounts, and reset passwords before rollout."
);
addDeploymentItem(
    $deploymentChecklist,
    "Testing",
    "Run live smoke test",
    "manual",
    "Test login, file upload, secure file preview/download, pouch flow, HR requests, and materials inventory after upload."
);

$deploymentSummary = ["ok" => 0, "warn" => 0, "fail" => 0, "manual" => 0];
foreach ($deploymentChecklist as $item) {
    $deploymentSummary[$item["status"]]++;
}

$summary = ["ok" => 0, "warn" => 0, "fail" => 0];
foreach ($checks as $check) {
    $summary[$check["status"]]++;
}

$readinessScore = 100
    - (intval($summary["fail"]) * 12)
    - (intval($summary["warn"]) * 4)
    - (intval($deploymentSummary["fail"]) * 10)
    - (intval($deploymentSummary["warn"]) * 3)
    - (intval($deploymentSummary["manual"]) * 2);
$readinessScore = max(0, min(100, $readinessScore));
$readinessLabel = $readinessScore >= 85
    ? "Ready for final smoke test"
    : ($readinessScore >= 70 ? "Review warnings before live" : "Fix blockers before live");

$groupedChecks = [];
foreach ($checks as $check) {
    $groupedChecks[$check["group"]][] = $check;
}

function systemCheckStatusLabel($status) {
    if ($status === "ok") return "OK";
    if ($status === "warn") return "Warning";
    return "Action Needed";
}

function deploymentStatusLabel($status) {
    if ($status === "ok") return "Done";
    if ($status === "warn") return "Review";
    if ($status === "manual") return "Manual";
    return "Action Needed";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>System Check | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            margin: 0;
            background: #f4f7fb;
            color: #0b2453;
        }

        .main {
            margin-left: 260px;
            min-height: 100vh;
            padding: 32px;
        }

        .page-header {
            background: #ffffff;
            border-radius: 18px;
            padding: 26px 28px;
            box-shadow: 0 18px 40px rgba(15, 35, 80, 0.08);
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            gap: 18px;
            align-items: flex-start;
        }

        .page-header h1 {
            margin: 0 0 8px;
            font-size: 32px;
            color: #184995;
        }

        .page-header p {
            margin: 0;
            color: #53647c;
            font-size: 15px;
            line-height: 1.5;
        }

        .timestamp {
            text-align: right;
            color: #53647c;
            font-size: 13px;
            line-height: 1.5;
            min-width: 190px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .summary-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 20px 22px;
            box-shadow: 0 18px 40px rgba(15, 35, 80, 0.08);
            border: 1px solid #e3ebf7;
        }

        .summary-card span {
            display: block;
            color: #53647c;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .summary-card strong {
            font-size: 34px;
            color: #184995;
        }

        .summary-card small {
            display: block;
            margin-top: 8px;
            color: #53647c;
            font-weight: 700;
            line-height: 1.35;
        }

        .score-card {
            border-left: 5px solid #2f63c8;
        }

        .deployment-board {
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 18px 40px rgba(15, 35, 80, 0.08);
            border: 1px solid #e3ebf7;
            margin-bottom: 24px;
            overflow: hidden;
        }

        .deployment-head {
            padding: 20px 22px;
            border-bottom: 1px solid #e3ebf7;
            background: #f8fbff;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
        }

        .deployment-head h2 {
            margin: 0 0 6px;
            color: #184995;
            font-size: 22px;
        }

        .deployment-head p {
            margin: 0;
            color: #53647c;
            font-size: 14px;
            line-height: 1.45;
            font-weight: 600;
        }

        .deployment-counts {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
            min-width: 260px;
        }

        .count-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 999px;
            padding: 8px 11px;
            background: #edf3ff;
            color: #184995;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .checklist-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 18px;
        }

        .deploy-item {
            border: 1px solid #e3ebf7;
            border-radius: 14px;
            padding: 16px;
            background: #ffffff;
        }

        .deploy-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .deploy-phase {
            color: #53647c;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .deploy-item h3 {
            margin: 0 0 8px;
            color: #0b2453;
            font-size: 15px;
        }

        .deploy-item p {
            margin: 0;
            color: #53647c;
            font-size: 13px;
            line-height: 1.45;
            font-weight: 600;
        }

        .usage-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            padding: 18px;
            border-bottom: 1px solid #e3ebf7;
        }

        .usage-card {
            border: 1px solid #e3ebf7;
            border-radius: 14px;
            padding: 16px;
            background: #ffffff;
        }

        .usage-card span {
            display: block;
            color: #53647c;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .usage-card strong {
            color: #184995;
            font-size: 24px;
        }

        .data-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 12px;
            padding: 18px;
        }

        .data-card {
            border: 1px solid #e3ebf7;
            border-radius: 14px;
            padding: 15px;
            background: #ffffff;
        }

        .data-card span {
            display: block;
            color: #53647c;
            font-size: 12px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-bottom: 8px;
        }

        .data-card strong {
            display: block;
            color: #184995;
            font-size: 26px;
            margin-bottom: 6px;
        }

        .data-card small {
            color: #53647c;
            font-size: 12px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .package-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            padding: 18px;
        }

        .package-card {
            border: 1px solid #e3ebf7;
            border-radius: 14px;
            padding: 16px;
            background: #ffffff;
        }

        .package-card h3 {
            margin: 0 0 10px;
            color: #0b2453;
            font-size: 16px;
        }

        .package-card p {
            margin: 0 0 12px;
            color: #53647c;
            font-size: 13px;
            line-height: 1.45;
            font-weight: 600;
        }

        .command-box {
            display: block;
            border-radius: 10px;
            padding: 12px;
            background: #f8fbff;
            color: #184995;
            border: 1px solid #dce8fb;
            font-size: 13px;
            font-weight: 800;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .panel {
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 18px 40px rgba(15, 35, 80, 0.08);
            border: 1px solid #e3ebf7;
            margin-bottom: 18px;
            overflow: hidden;
        }

        .panel h2 {
            margin: 0;
            padding: 18px 22px;
            font-size: 18px;
            color: #184995;
            background: #f8fbff;
            border-bottom: 1px solid #e3ebf7;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px 18px;
            border-bottom: 1px solid #edf2f8;
            text-align: left;
            vertical-align: top;
            font-size: 14px;
        }

        th {
            color: #184995;
            background: #f8fbff;
            font-size: 12px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        tr:last-child td {
            border-bottom: 0;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 104px;
            padding: 8px 10px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 12px;
        }

        .status-ok {
            background: #dcfce7;
            color: #166534;
        }

        .status-warn {
            background: #fef3c7;
            color: #92400e;
        }

        .status-fail {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-manual {
            background: #edf2ff;
            color: #184995;
        }

        .detail {
            color: #53647c;
            line-height: 1.45;
        }

        @media (max-width: 900px) {
            .main {
                margin-left: 0;
                padding: 20px;
            }

            .page-header,
            .summary-grid,
            .checklist-grid,
            .package-grid,
            .usage-summary,
            .data-grid {
                grid-template-columns: 1fr;
                display: grid;
            }

            .deployment-head {
                display: grid;
            }

            .timestamp {
                text-align: left;
            }
        }
    </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>System Check</h1>
            <p>Production readiness checks for ORDESK before domain deployment.</p>
        </div>
        <div class="timestamp">
            Generated<br>
            <strong><?php echo h(date("F d, Y h:i A")); ?></strong>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-card score-card">
            <span>Live Readiness</span>
            <strong><?php echo intval($readinessScore); ?>%</strong>
            <small><?php echo h($readinessLabel); ?></small>
        </div>
        <div class="summary-card">
            <span>Passed</span>
            <strong><?php echo intval($summary["ok"]); ?></strong>
        </div>
        <div class="summary-card">
            <span>Warnings</span>
            <strong><?php echo intval($summary["warn"]); ?></strong>
        </div>
        <div class="summary-card">
            <span>Action Needed</span>
            <strong><?php echo intval($summary["fail"]); ?></strong>
        </div>
    </div>

    <section class="deployment-board">
        <div class="deployment-head">
            <div>
                <h2>Live Deployment Checklist</h2>
                <p>Use this as the final admin checklist before uploading ORDESK to the domain and opening it to users.</p>
            </div>
            <div class="deployment-counts">
                <span class="count-pill">Done <?php echo intval($deploymentSummary["ok"]); ?></span>
                <span class="count-pill">Review <?php echo intval($deploymentSummary["warn"]); ?></span>
                <span class="count-pill">Manual <?php echo intval($deploymentSummary["manual"]); ?></span>
                <span class="count-pill">Action <?php echo intval($deploymentSummary["fail"]); ?></span>
            </div>
        </div>

        <div class="checklist-grid">
            <?php foreach ($deploymentChecklist as $item): ?>
                <article class="deploy-item">
                    <div class="deploy-meta">
                        <span class="deploy-phase"><?php echo h($item["phase"]); ?></span>
                        <span class="status-pill status-<?php echo h($item["status"]); ?>">
                            <?php echo h(deploymentStatusLabel($item["status"])); ?>
                        </span>
                    </div>
                    <h3><?php echo h($item["name"]); ?></h3>
                    <p><?php echo h($item["details"]); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="deployment-board">
        <div class="deployment-head">
            <div>
                <h2>Deployment Package & SQL Backup</h2>
                <p>Generate these local export files before sending ORDESK to hosting or importing into phpMyAdmin.</p>
            </div>
        </div>

        <div class="package-grid">
            <article class="package-card">
                <div class="deploy-meta">
                    <span class="deploy-phase">Database</span>
                    <span class="status-pill status-<?php echo $sqlBackupReady ? "ok" : "manual"; ?>">
                        <?php echo $sqlBackupReady ? "Ready" : "Manual"; ?>
                    </span>
                </div>
                <h3>SQL Backup</h3>
                <p>
                    <?php if ($sqlBackupReady): ?>
                        Latest: <?php echo h($latestSqlBackup["name"]); ?>,
                        <?php echo h(systemCheckFormatBytes($latestSqlBackup["size"])); ?>,
                        generated <?php echo h($latestSqlBackup["created"]); ?>.
                    <?php else: ?>
                        No SQL backup has been generated yet.
                    <?php endif; ?>
                </p>
                <code class="command-box"><?php echo h($localExportCommand); ?></code>
            </article>

            <article class="package-card">
                <div class="deploy-meta">
                    <span class="deploy-phase">Code Package</span>
                    <span class="status-pill status-<?php echo $codePackageReady ? "ok" : "manual"; ?>">
                        <?php echo $codePackageReady ? "Ready" : "Manual"; ?>
                    </span>
                </div>
                <h3>Deployment ZIP</h3>
                <p>
                    <?php if ($codePackageReady): ?>
                        Latest: <?php echo h($latestCodePackage["name"]); ?>,
                        <?php echo h(systemCheckFormatBytes($latestCodePackage["size"])); ?>,
                        generated <?php echo h($latestCodePackage["created"]); ?>.
                    <?php else: ?>
                        No deployment ZIP has been generated yet.
                    <?php endif; ?>
                </p>
                <code class="command-box"><?php echo h($localPackageCommand); ?></code>
            </article>
        </div>
    </section>

    <section class="deployment-board">
        <div class="deployment-head">
            <div>
                <h2>Module Data Snapshot</h2>
                <p>Use these counts after backup/import to confirm the live database contains the expected module records.</p>
            </div>
        </div>

        <div class="data-grid">
            <?php foreach ($moduleDataSummary as $module): ?>
                <article class="data-card">
                    <span><?php echo h($module["label"]); ?></span>
                    <strong><?php echo $module["count"] === null ? "-" : intval($module["count"]); ?></strong>
                    <small><?php echo h($module["table"]); ?> - <?php echo h($module["status"]); ?></small>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="deployment-board">
        <div class="deployment-head">
            <div>
                <h2>Storage Usage Overview</h2>
                <p>Monitor department file records and private folder size before moving the system to live hosting.</p>
            </div>
        </div>

        <div class="usage-summary">
            <div class="usage-card">
                <span>Total Records</span>
                <strong><?php echo intval($storageUsageTotals["records"]); ?></strong>
            </div>
            <div class="usage-card">
                <span>Active Files</span>
                <strong><?php echo intval($storageUsageTotals["active"]); ?></strong>
            </div>
            <div class="usage-card">
                <span>Archived Files</span>
                <strong><?php echo intval($storageUsageTotals["archived"]); ?></strong>
            </div>
            <div class="usage-card">
                <span>Private Folder Size</span>
                <strong><?php echo h(systemCheckFormatBytes($storageUsageTotals["folder_bytes"])); ?></strong>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Storage</th>
                    <th>Active</th>
                    <th>Archived</th>
                    <th>Records</th>
                    <th>DB Size</th>
                    <th>Folder Files</th>
                    <th>Folder Size</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($storageUsage as $usage): ?>
                    <tr>
                        <td><strong><?php echo h($usage["label"]); ?></strong></td>
                        <td><?php echo intval($usage["active"]); ?></td>
                        <td><?php echo intval($usage["archived"]); ?></td>
                        <td><?php echo intval($usage["records"]); ?></td>
                        <td class="detail"><?php echo h(systemCheckFormatBytes($usage["database_bytes"])); ?></td>
                        <td><?php echo intval($usage["folder_files"]); ?></td>
                        <td class="detail"><?php echo h(systemCheckFormatBytes($usage["folder_bytes"])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <?php foreach ($groupedChecks as $group => $items): ?>
        <section class="panel">
            <h2><?php echo h($group); ?></h2>
            <table>
                <thead>
                    <tr>
                        <th style="width: 26%;">Check</th>
                        <th style="width: 16%;">Status</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><strong><?php echo h($item["name"]); ?></strong></td>
                            <td>
                                <span class="status-pill status-<?php echo h($item["status"]); ?>">
                                    <?php echo h(systemCheckStatusLabel($item["status"])); ?>
                                </span>
                            </td>
                            <td class="detail"><?php echo h($item["details"]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endforeach; ?>
</div>

</body>
</html>
