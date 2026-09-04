<?php
/*
ORDESK File Access Audit Dashboard
- Admin-only view for protected department file activity
- Shows upload/archive/view/download/denied/missing-file events
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";

ordesk_require_admin();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function fileAuditTableExists($conn, $tableName) {
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");
    return $result && mysqli_num_rows($result) > 0;
}

function fileAuditEnsureLogTable($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS department_file_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file_id INT NULL,
            storage_scope VARCHAR(80) NULL,
            action VARCHAR(80) NOT NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            department VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_file_id (file_id),
            INDEX idx_storage_scope (storage_scope),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function fileAuditCount($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return intval($row["total"] ?? 0);
}

function fileAuditRows($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function fileAuditActionClass($action) {
    $action = strtoupper((string)$action);

    if (strpos($action, "DENIED") !== false || strpos($action, "MISSING") !== false) return "red";
    if (strpos($action, "DOWNLOAD") !== false) return "green";
    if (strpos($action, "VIEW") !== false) return "blue";
    if (strpos($action, "UPLOAD") !== false) return "orange";
    if (strpos($action, "ARCHIVE") !== false) return "gray";
    return "neutral";
}

function fileAuditFormatBytes($bytes) {
    $bytes = max(0, intval($bytes));
    $units = ["B", "KB", "MB", "GB"];
    $index = 0;

    while ($bytes >= 1024 && $index < count($units) - 1) {
        $bytes = $bytes / 1024;
        $index++;
    }

    return ($index === 0 ? strval($bytes) : number_format($bytes, 2)) . " " . $units[$index];
}

fileAuditEnsureLogTable($conn);

$hasDepartmentFiles = fileAuditTableExists($conn, "department_files");
$search = trim($_GET["search"] ?? "");
$scopeFilter = strtoupper(trim($_GET["scope"] ?? ""));
$actionFilter = strtoupper(trim($_GET["action"] ?? ""));
$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $like = "%" . $search . "%";
    $searchParts = [
        "l.user_email LIKE ?",
        "l.action LIKE ?",
        "l.storage_scope LIKE ?",
        "l.role LIKE ?",
        "l.department LIKE ?",
        "l.details LIKE ?"
    ];
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
    $types .= "ssssss";

    if ($hasDepartmentFiles) {
        $searchParts[] = "f.file_title LIKE ?";
        $searchParts[] = "f.original_name LIKE ?";
        $params[] = $like;
        $params[] = $like;
        $types .= "ss";
    }

    $where[] = "(" . implode(" OR ", $searchParts) . ")";
}

if ($scopeFilter !== "") {
    $where[] = "l.storage_scope = ?";
    $params[] = $scopeFilter;
    $types .= "s";
}

if ($actionFilter !== "") {
    $where[] = "l.action = ?";
    $params[] = $actionFilter;
    $types .= "s";
}

if ($dateFrom !== "") {
    $where[] = "DATE(l.created_at) >= ?";
    $params[] = $dateFrom;
    $types .= "s";
}

if ($dateTo !== "") {
    $where[] = "DATE(l.created_at) <= ?";
    $params[] = $dateTo;
    $types .= "s";
}

$whereSql = count($where) > 0 ? " WHERE " . implode(" AND ", $where) : "";
$selectFileColumns = $hasDepartmentFiles
    ? "f.file_title, f.original_name, f.file_size, f.status AS file_status"
    : "NULL AS file_title, NULL AS original_name, NULL AS file_size, NULL AS file_status";
$joinSql = $hasDepartmentFiles ? " LEFT JOIN department_files f ON f.id = l.file_id" : "";

$logs = fileAuditRows(
    $conn,
    "SELECT l.*, $selectFileColumns
     FROM department_file_logs l
     $joinSql
     $whereSql
     ORDER BY l.created_at DESC
     LIMIT 250",
    $types,
    ...$params
);

$filteredCount = count($logs);
$totalLogs = fileAuditCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs");
$todayLogs = fileAuditCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE DATE(created_at) = CURDATE()");
$viewLogs = fileAuditCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE action = 'VIEW_FILE'");
$downloadLogs = fileAuditCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE action = 'DOWNLOAD_FILE'");
$deniedLogs = fileAuditCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE action IN ('DENIED_DOWNLOAD','MISSING_FILE')");

$scopes = [];
$scopeResult = mysqli_query($conn, "SELECT DISTINCT storage_scope FROM department_file_logs WHERE storage_scope IS NOT NULL AND storage_scope <> '' ORDER BY storage_scope");
if ($scopeResult) {
    while ($row = mysqli_fetch_assoc($scopeResult)) {
        $scopes[] = $row["storage_scope"];
    }
}

$actions = [];
$actionResult = mysqli_query($conn, "SELECT DISTINCT action FROM department_file_logs WHERE action IS NOT NULL AND action <> '' ORDER BY action");
if ($actionResult) {
    while ($row = mysqli_fetch_assoc($actionResult)) {
        $actions[] = $row["action"];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>File Access Audit | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; letter-spacing: 0; }
        body { margin: 0; background: #f4f7fb; color: #0b2453; }
        .main { margin-left: 260px; min-height: 100vh; padding: 30px; }
        .page-header, .card, .summary-card { background: #fff; border: 1px solid #e1e8f7; box-shadow: 0 8px 25px rgba(15,35,80,.06); }
        .page-header { border-radius: 18px; padding: 26px; margin-bottom: 20px; display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
        .page-header h1 { margin: 0; color: #244a95; font-size: 34px; line-height: 1.12; }
        .page-header p { margin: 8px 0 0; color: #667085; font-weight: 700; line-height: 1.45; }
        .summary-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
        .summary-card { border-radius: 16px; padding: 18px; min-height: 112px; }
        .summary-card h3 { margin: 0 0 10px; color: #59667a; font-size: 13px; }
        .summary-card p { margin: 0; color: #244a95; font-size: 30px; font-weight: 900; }
        .card { border-radius: 18px; padding: 22px; margin-bottom: 20px; }
        .card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
        .card h2 { margin: 0; color: #244a95; font-size: 22px; }
        .filter-row { display: grid; grid-template-columns: minmax(220px, 1fr) 180px 190px 150px 150px auto auto; gap: 10px; align-items: end; }
        label { display: block; font-size: 12px; font-weight: 900; margin-bottom: 6px; color: #344054; }
        input, select { width: 100%; padding: 11px 12px; border: 1px solid #d5dce8; border-radius: 10px; outline: none; background: #fff; color: #17233c; }
        .btn { border: 1px solid #dbe7ff; border-radius: 10px; min-height: 42px; padding: 11px 15px; cursor: pointer; font-weight: 900; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; white-space: nowrap; }
        .btn-primary { background: #2e5dbd; color: #fff; border-color: #2e5dbd; }
        .btn-light { background: #eef4ff; color: #244a95; }
        .table-wrap { overflow-x: auto; border: 1px solid #e1e8f7; border-radius: 12px; background: #fff; }
        table { width: 100%; min-width: 1120px; border-collapse: collapse; }
        th { background: #edf3ff; color: #244a95; text-align: left; padding: 13px; font-size: 12px; text-transform: uppercase; }
        td { padding: 13px; border-bottom: 1px solid #eef1f5; color: #334155; vertical-align: top; }
        tr:hover { background: #f8fbff; }
        .pill { display: inline-flex; align-items: center; justify-content: center; border-radius: 999px; padding: 7px 10px; font-size: 12px; font-weight: 900; border: 1px solid transparent; white-space: nowrap; }
        .blue { background: #e9f1ff; color: #1f4ea8; border-color: #cfe0ff; }
        .green { background: #e9fff0; color: #0f7a3b; border-color: #c9f5d7; }
        .orange { background: #fff0e6; color: #a14b00; border-color: #ffd7bb; }
        .red { background: #ffe9e9; color: #9b1c1c; border-color: #ffd1d1; }
        .gray, .neutral { background: #eef1f6; color: #334155; border-color: #dbe3ef; }
        .file-title { font-weight: 900; color: #0b2453; }
        .muted { display: block; color: #667085; font-weight: 700; margin-top: 4px; line-height: 1.35; }
        .details { max-width: 340px; color: #53647c; line-height: 1.45; font-weight: 650; }
        .empty { text-align: center; color: #667085; padding: 28px; font-weight: 900; }
        @media (max-width: 1180px) {
            .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .filter-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 760px) {
            .main { margin-left: 0; padding: 18px; }
            .summary-grid, .filter-row { grid-template-columns: 1fr; }
            .page-header h1 { font-size: 28px; }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>File Access Audit</h1>
            <p>Admin review for protected department storage activity, including HR confidential file views and downloads.</p>
        </div>
        <a href="activity_logs.php" class="btn btn-light">General History</a>
    </div>

    <div class="summary-grid">
        <div class="summary-card"><h3>Filtered Events</h3><p><?php echo intval($filteredCount); ?></p></div>
        <div class="summary-card"><h3>Events Today</h3><p><?php echo intval($todayLogs); ?></p></div>
        <div class="summary-card"><h3>Views</h3><p><?php echo intval($viewLogs); ?></p></div>
        <div class="summary-card"><h3>Downloads</h3><p><?php echo intval($downloadLogs); ?></p></div>
        <div class="summary-card"><h3>Denied / Missing</h3><p><?php echo intval($deniedLogs); ?></p></div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Search & Filters</h2>
            <span class="pill blue"><?php echo intval($totalLogs); ?> total events</span>
        </div>
        <form method="GET" class="filter-row">
            <div>
                <label>Search</label>
                <input type="text" name="search" placeholder="User, file, scope, action, details..." value="<?php echo h($search); ?>">
            </div>
            <div>
                <label>Storage Scope</label>
                <select name="scope">
                    <option value="">All Scopes</option>
                    <?php foreach ($scopes as $scope): ?>
                        <option value="<?php echo h($scope); ?>" <?php echo $scopeFilter === strtoupper($scope) ? "selected" : ""; ?>><?php echo h($scope); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Action</label>
                <select name="action">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?php echo h($action); ?>" <?php echo $actionFilter === strtoupper($action) ? "selected" : ""; ?>><?php echo h($action); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Date From</label>
                <input type="date" name="date_from" value="<?php echo h($dateFrom); ?>">
            </div>
            <div>
                <label>Date To</label>
                <input type="date" name="date_to" value="<?php echo h($dateTo); ?>">
            </div>
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="file_access_logs.php" class="btn btn-light">Clear</a>
        </form>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Protected File Activity</h2>
            <span class="pill blue"><?php echo intval(count($logs)); ?> visible</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date / Time</th>
                        <th>Action</th>
                        <th>Storage</th>
                        <th>File</th>
                        <th>User</th>
                        <th>Role / Dept</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($logs) > 0): ?>
                        <?php foreach ($logs as $log): ?>
                            <?php
                                $fileTitle = trim((string)($log["file_title"] ?? ""));
                                $originalName = trim((string)($log["original_name"] ?? ""));
                                $displayFile = $fileTitle !== "" ? $fileTitle : ($originalName !== "" ? $originalName : "File ID " . intval($log["file_id"] ?? 0));
                                $fileSize = intval($log["file_size"] ?? 0);
                            ?>
                            <tr>
                                <td><?php echo h($log["created_at"]); ?></td>
                                <td><span class="pill <?php echo h(fileAuditActionClass($log["action"])); ?>"><?php echo h($log["action"]); ?></span></td>
                                <td><span class="pill blue"><?php echo h($log["storage_scope"] ?: "-"); ?></span></td>
                                <td>
                                    <span class="file-title"><?php echo h($displayFile); ?></span>
                                    <?php if ($originalName !== "" && $originalName !== $displayFile): ?>
                                        <span class="muted"><?php echo h($originalName); ?></span>
                                    <?php endif; ?>
                                    <span class="muted">
                                        ID: <?php echo intval($log["file_id"] ?? 0); ?>
                                        <?php if ($fileSize > 0): ?> | <?php echo h(fileAuditFormatBytes($fileSize)); ?><?php endif; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo h($log["user_email"] ?: "-"); ?>
                                    <span class="muted">User ID: <?php echo intval($log["user_id"] ?? 0); ?></span>
                                </td>
                                <td>
                                    <?php echo h($log["role"] ?: "-"); ?>
                                    <span class="muted"><?php echo h($log["department"] ?: "-"); ?></span>
                                </td>
                                <td><div class="details"><?php echo h($log["details"] ?: "-"); ?></div></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="empty">No secure file activity found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
