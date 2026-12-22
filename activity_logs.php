<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if (function_exists("ordesk_is_sw_asia_branch") && ordesk_is_sw_asia_branch()) {
    header("Location: jobs_ticketing.php?mode=my_jobs");
    exit;
}

if (function_exists("ordesk_is_stock_report_viewer") && ordesk_is_stock_report_viewer()) {
    header("Location: reports.php?type=jobs");
    exit;
}

if (ordesk_raw_role() === "HR") { header("Location: dashboard.php"); exit; } // HR role has no History page

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = $_SESSION["role"] ?? "";
$branch = $_SESSION["branch"] ?? "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function countQuery($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function countPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (!$result) return 0;

    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function getVisiblePouchCodesForRetail($conn, $branch) {
    $codes = [];

    $sql = "SELECT pouch_code
            FROM pouches
            WHERE source_branch = ?
            OR target_branch = ?
            OR current_branch = ?";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "sss", $branch, $branch, $branch);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $codes[] = $row["pouch_code"];
        }
    }

    return $codes;
}

$search = trim($_GET["search"] ?? "");
$module_filter = trim($_GET["module_filter"] ?? "");
$action_filter = trim($_GET["action_filter"] ?? "");
$date_from = trim($_GET["date_from"] ?? "");
$date_to = trim($_GET["date_to"] ?? "");

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $where[] = "(user_email LIKE ? OR action LIKE ? OR reference_code LIKE ? OR details LIKE ? OR role LIKE ? OR branch LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "ssssss";
}

if ($module_filter !== "") {
    $where[] = "module = ?";
    $params[] = $module_filter;
    $types .= "s";
}

if ($action_filter !== "") {
    $where[] = "action = ?";
    $params[] = $action_filter;
    $types .= "s";
}

if ($date_from !== "") {
    $where[] = "DATE(created_at) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to !== "") {
    $where[] = "DATE(created_at) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

if ($role === "RETAIL") {
    $visibleCodes = getVisiblePouchCodesForRetail($conn, $branch);

    if (count($visibleCodes) > 0) {
        $placeholders = implode(",", array_fill(0, count($visibleCodes), "?"));
        $where[] = "(branch = ? OR reference_code IN ($placeholders))";
        $params[] = $branch;
        $types .= "s";

        foreach ($visibleCodes as $code) {
            $params[] = $code;
            $types .= "s";
        }
    } else {
        $where[] = "branch = ?";
        $params[] = $branch;
        $types .= "s";
    }
}

$sql = "SELECT * FROM activity_logs";

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY created_at DESC LIMIT 200";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$logs = mysqli_stmt_get_result($stmt);

$filtered_count = $logs ? mysqli_num_rows($logs) : 0;

if ($role === "RETAIL") {
    $today_count = countPrepared($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE branch = ? AND DATE(created_at) = CURDATE()", "s", $branch);
    $pouch_logs_count = countPrepared($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE branch = ? AND module = 'POUCH_DELIVERY'", "s", $branch);
    $user_logs_count = 0;
    $all_logs_count = countPrepared($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE branch = ?", "s", $branch);
} else {
    $today_count = countQuery($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE DATE(created_at) = CURDATE()");
    $pouch_logs_count = countQuery($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE module = 'POUCH_DELIVERY'");
    $user_logs_count = countQuery($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE module = 'USER_MANAGEMENT'");
    $all_logs_count = countQuery($conn, "SELECT COUNT(*) AS total FROM activity_logs");
}

$modules = [];
$moduleSql = $role === "RETAIL"
    ? "SELECT DISTINCT module FROM activity_logs WHERE branch = '" . mysqli_real_escape_string($conn, $branch) . "' AND module IS NOT NULL AND module <> '' ORDER BY module"
    : "SELECT DISTINCT module FROM activity_logs WHERE module IS NOT NULL AND module <> '' ORDER BY module";

$moduleResult = mysqli_query($conn, $moduleSql);

if ($moduleResult) {
    while ($row = mysqli_fetch_assoc($moduleResult)) {
        $modules[] = $row["module"];
    }
}

$actions = [];
$actionSql = $role === "RETAIL"
    ? "SELECT DISTINCT action FROM activity_logs WHERE branch = '" . mysqli_real_escape_string($conn, $branch) . "' AND action IS NOT NULL AND action <> '' ORDER BY action"
    : "SELECT DISTINCT action FROM activity_logs WHERE action IS NOT NULL AND action <> '' ORDER BY action";

$actionResult = mysqli_query($conn, $actionSql);

if ($actionResult) {
    while ($row = mysqli_fetch_assoc($actionResult)) {
        $actions[] = $row["action"];
    }
}

function actionClass($action) {
    if (strpos($action, "CREATE") !== false) return "blue";
    if (strpos($action, "ADD") !== false) return "green";
    if (strpos($action, "SEND") !== false) return "orange";
    if (strpos($action, "RECEIVE") !== false) return "cyan";
    if (strpos($action, "ASSIGN") !== false) return "purple";
    if (strpos($action, "CANCEL") !== false || strpos($action, "DELETE") !== false) return "red";
    return "gray";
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
    <title>Activity Logs | Monitoring System</title>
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

        .main {
            margin-left: 260px;
            padding: 30px;
        }

        .page-header {
            background: white;
            padding: 26px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
        }

        .page-header h1 {
            margin: 0;
            color: #244a95;
            font-size: 34px;
        }

        .page-header p {
            margin: 8px 0 0;
            color: #667085;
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
            color: #667085;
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

        .filter-row {
            display: grid;
            grid-template-columns: 1fr 210px 210px 160px 160px auto auto;
            gap: 10px;
            align-items: end;
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 6px;
            color: #333;
        }

        input,
        select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d5d9e2;
            border-radius: 10px;
            outline: none;
            background: white;
        }

        input:focus,
        select:focus {
            border-color: #2e5dbd;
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
            display: inline-block;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: bold;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .blue {
            background: #e9f1ff;
            color: #1f4ea8;
            border-color: #cfe0ff;
        }

        .green {
            background: #e9fff0;
            color: #0f7a3b;
            border-color: #c9f5d7;
        }

        .orange {
            background: #fff0e6;
            color: #a14b00;
            border-color: #ffd7bb;
        }

        .cyan {
            background: #e8fbff;
            color: #087b8f;
            border-color: #c7f3fb;
        }

        .purple {
            background: #f3e8ff;
            color: #6b21a8;
            border-color: #e9d5ff;
        }

        .red {
            background: #ffe9e9;
            color: #9b1c1c;
            border-color: #ffd1d1;
        }

        .gray {
            background: #eef1f6;
            color: #334155;
            border-color: #dbe3ef;
        }

        .details {
            max-width: 460px;
            line-height: 1.45;
            color: #475569;
        }

        .code {
            font-weight: bold;
            color: #244a95;
            overflow-wrap: anywhere;
        }

        .empty {
            text-align: center;
            color: #777;
            padding: 24px;
        }

        @media (max-width: 1200px) {
            .filter-row {
                grid-template-columns: 1fr 1fr 1fr;
            }

            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 760px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .summary-grid,
            .filter-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>Activity Logs</h1>
            <p>
                View system history, pouch delivery actions, and user activity.
                <?php if ($role === "RETAIL"): ?>
                    Showing logs connected to your branch only.
                <?php endif; ?>
            </p>
        </div>

        <a href="dashboard.php" class="btn btn-light">Back to Home</a>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <h3>Filtered Logs</h3>
            <p><?php echo intval($filtered_count); ?></p>
        </div>

        <div class="summary-card">
            <h3>Logs Today</h3>
            <p><?php echo intval($today_count); ?></p>
        </div>

        <div class="summary-card">
            <h3>Pouch Logs</h3>
            <p><?php echo intval($pouch_logs_count); ?></p>
        </div>

        <div class="summary-card">
            <h3><?php echo $role === "RETAIL" ? "Branch Logs" : "All Logs"; ?></h3>
            <p><?php echo intval($role === "RETAIL" ? $all_logs_count : $all_logs_count); ?></p>
        </div>
    </div>

    <div class="card">
        <h2>Search & Filter Logs</h2>

        <form method="GET" class="filter-row">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="search" placeholder="Search user, action, pouch code, details..." value="<?php echo h($search); ?>">
            </div>

            <div class="form-group">
                <label>Module</label>
                <select name="module_filter">
                    <option value="">All Modules</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?php echo h($m); ?>" <?php echo $module_filter === $m ? "selected" : ""; ?>>
                            <?php echo h($m); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Action</label>
                <select name="action_filter">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?php echo h($a); ?>" <?php echo $action_filter === $a ? "selected" : ""; ?>>
                            <?php echo h($a); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Date From</label>
                <input type="date" name="date_from" value="<?php echo h($date_from); ?>">
            </div>

            <div class="form-group">
                <label>Date To</label>
                <input type="date" name="date_to" value="<?php echo h($date_to); ?>">
            </div>

            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="activity_logs.php" class="btn btn-light">Clear</a>
        </form>
    </div>

    <div class="card">
        <h2>History List</h2>

        <table>
            <thead>
                <tr>
                    <th>Date / Time</th>
                    <th>Module</th>
                    <th>Action</th>
                    <th>Reference</th>
                    <th>User</th>
                    <th>Role</th>
                    <th>Branch</th>
                    <th>Details</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($logs && mysqli_num_rows($logs) > 0): ?>
                    <?php while ($log = mysqli_fetch_assoc($logs)): ?>
                        <tr>
                            <td><?php echo h($log["created_at"]); ?></td>
                            <td><?php echo h($log["module"]); ?></td>
                            <td>
                                <span class="pill <?php echo actionClass($log["action"]); ?>">
                                    <?php echo h($log["action"]); ?>
                                </span>
                            </td>
                            <td>
                                <span class="code"><?php echo h($log["reference_code"]); ?></span>
                            </td>
                            <td><?php echo h($log["user_email"]); ?></td>
                            <td><?php echo h($log["role"]); ?></td>
                            <td><?php echo h($log["branch"] ?: "-"); ?></td>
                            <td>
                                <div class="details"><?php echo h($log["details"]); ?></div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty">No activity logs found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
