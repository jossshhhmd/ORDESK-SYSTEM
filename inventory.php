<?php
/* PATCH 357: Inventory follows System Admin custom module View/Manage permissions. */
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/access.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_csrf_for_post();

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$branch = strtoupper($_SESSION["branch"] ?? "");

ordesk_require_module_access("INVENTORY", "Your account does not have access to Inventory.");

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectInventory() {
    header("Location: inventory.php");
    exit;
}

function flash($type, $message) {
    $_SESSION["inventory_flash_" . $type] = $message;
}

function getFlash($type) {
    $key = "inventory_flash_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function tableExists($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return $result && mysqli_num_rows($result) > 0;
}

function ensureInventoryTable($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS items_master (
            id INT AUTO_INCREMENT PRIMARY KEY,
            item_code VARCHAR(50) NOT NULL UNIQUE,
            item_name VARCHAR(150) NOT NULL,
            category VARCHAR(100) NULL,
            department VARCHAR(100) NOT NULL,
            quantity INT DEFAULT 0,
            unit VARCHAR(50) NULL,
            status VARCHAR(50) DEFAULT 'ACTIVE',
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function ensureActivityTable($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            module VARCHAR(100) NULL,
            action VARCHAR(100) NULL,
            reference_code VARCHAR(100) NULL,
            user_email VARCHAR(150) NULL,
            role VARCHAR(50) NULL,
            branch VARCHAR(50) NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function logActivity($conn, $module, $action, $reference, $details) {
    $userEmail = $_SESSION["email"] ?? "";
    $role = $_SESSION["role"] ?? "";
    $branch = $_SESSION["branch"] ?? "";

    ensureActivityTable($conn);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO activity_logs (module, action, reference_code, user_email, role, branch, details)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) return;

    mysqli_stmt_bind_param($stmt, "sssssss", $module, $action, $reference, $userEmail, $role, $branch, $details);
    mysqli_stmt_execute($stmt);
}

function countQuery($conn, $sql, $types = "", ...$params) {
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

function getDepartments($conn) {
    $departments = [
        "ADMIN",
        "HR",
        "MIS",
        "AUDIT",
        "ACCOUNTING",
        "BILLING AND COLLECTION",
        "STOCK MANAGEMENT",
        "CREATIVE MARKETING / ONLINE",
        "RETAIL"
    ];

    $result = mysqli_query($conn, "SELECT DISTINCT department FROM items_master WHERE department IS NOT NULL AND department <> '' ORDER BY department ASC");

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (!in_array($row["department"], $departments, true)) {
                $departments[] = $row["department"];
            }
        }
    }

    return $departments;
}

function stockStatusText($qty, $status) {
    $qty = intval($qty);
    $status = strtoupper((string)$status);

    if ($status === "INACTIVE") return "INACTIVE";
    if ($qty <= 0) return "OUT_OF_STOCK";
    if ($qty <= 10) return "LOW_STOCK";

    return "ACTIVE";
}

function stockStatusClass($statusText) {
    if ($statusText === "ACTIVE") return "green";
    if ($statusText === "LOW_STOCK") return "orange";
    if ($statusText === "OUT_OF_STOCK") return "red";
    if ($statusText === "INACTIVE") return "gray";
    return "blue";
}

ensureInventoryTable($conn);

$canManageInventory = ordesk_can_manage_module("INVENTORY");
$canDeleteInventory = $canManageInventory && in_array($role, ["ADMIN", "STOCK_CONTROL"], true);

$success = getFlash("success");
$error = getFlash("error");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "add_item") {
        if (!$canManageInventory) {
            flash("error", "You do not have permission to add inventory items.");
            redirectInventory();
        }

        $item_code = strtoupper(trim($_POST["item_code"] ?? ""));
        $item_name = trim($_POST["item_name"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $department = strtoupper(trim($_POST["department"] ?? ""));
        $quantity = intval($_POST["quantity"] ?? 0);
        $unit = trim($_POST["unit"] ?? "");
        $status = strtoupper(trim($_POST["status"] ?? "ACTIVE"));

        if ($item_code === "" || $item_name === "" || $department === "") {
            flash("error", "Item code, item name, and department are required.");
            redirectInventory();
        }

        if ($quantity < 0) {
            flash("error", "Quantity cannot be negative.");
            redirectInventory();
        }

        $check = mysqli_prepare($conn, "SELECT id FROM items_master WHERE item_code = ? LIMIT 1");
        mysqli_stmt_bind_param($check, "s", $item_code);
        mysqli_stmt_execute($check);
        $checkResult = mysqli_stmt_get_result($check);

        if ($checkResult && mysqli_num_rows($checkResult) > 0) {
            flash("error", "Item code already exists.");
            redirectInventory();
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO items_master (item_code, item_name, category, department, quantity, unit, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ssssissi",
            $item_code,
            $item_name,
            $category,
            $department,
            $quantity,
            $unit,
            $status,
            $user_id
        );

        if (mysqli_stmt_execute($stmt)) {
            logActivity($conn, "INVENTORY", "ADD_ITEM", $item_code, "Added inventory item $item_name with quantity $quantity");
            flash("success", "Item added successfully.");
        } else {
            flash("error", "Failed to add item: " . mysqli_error($conn));
        }

        redirectInventory();
    }

    if ($action === "update_quantity") {
        if (!$canManageInventory) {
            flash("error", "You do not have permission to update inventory.");
            redirectInventory();
        }

        $id = intval($_POST["item_id"] ?? 0);
        $quantity = intval($_POST["quantity"] ?? 0);

        if ($id <= 0 || $quantity < 0) {
            flash("error", "Invalid item or quantity.");
            redirectInventory();
        }

        $itemStmt = mysqli_prepare($conn, "SELECT item_code, item_name FROM items_master WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($itemStmt, "i", $id);
        mysqli_stmt_execute($itemStmt);
        $itemResult = mysqli_stmt_get_result($itemStmt);
        $item = $itemResult ? mysqli_fetch_assoc($itemResult) : null;

        if (!$item) {
            flash("error", "Item not found.");
            redirectInventory();
        }

        $stmt = mysqli_prepare($conn, "UPDATE items_master SET quantity = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $quantity, $id);

        if (mysqli_stmt_execute($stmt)) {
            logActivity($conn, "INVENTORY", "UPDATE_QTY", $item["item_code"], "Updated quantity of " . $item["item_name"] . " to $quantity");
            flash("success", "Quantity updated successfully.");
        } else {
            flash("error", "Failed to update quantity.");
        }

        redirectInventory();
    }

    if ($action === "delete_item") {
        if (!$canDeleteInventory) {
            flash("error", "Only Admin or Stock Control can delete inventory items.");
            redirectInventory();
        }

        $id = intval($_POST["item_id"] ?? 0);

        if ($id <= 0) {
            flash("error", "Invalid item.");
            redirectInventory();
        }

        $itemStmt = mysqli_prepare($conn, "SELECT item_code, item_name FROM items_master WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($itemStmt, "i", $id);
        mysqli_stmt_execute($itemStmt);
        $itemResult = mysqli_stmt_get_result($itemStmt);
        $item = $itemResult ? mysqli_fetch_assoc($itemResult) : null;

        if (!$item) {
            flash("error", "Item not found.");
            redirectInventory();
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM items_master WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            logActivity($conn, "INVENTORY", "DELETE_ITEM", $item["item_code"], "Deleted inventory item " . $item["item_name"]);
            flash("success", "Item deleted successfully.");
        } else {
            flash("error", "Failed to delete item.");
        }

        redirectInventory();
    }
}

$search = trim($_GET["search"] ?? "");
$departmentFilter = trim($_GET["department"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");
$stockFilter = trim($_GET["stock"] ?? "");

$hasFilters = ($search !== "" || $departmentFilter !== "" || $statusFilter !== "" || $stockFilter !== "");

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $where[] = "(item_code LIKE ? OR item_name LIKE ? OR category LIKE ? OR department LIKE ? OR unit LIKE ?)";
    $like = "%" . $search . "%";
    for ($i = 0; $i < 5; $i++) {
        $params[] = $like;
        $types .= "s";
    }
}

if ($departmentFilter !== "") {
    $where[] = "department = ?";
    $params[] = $departmentFilter;
    $types .= "s";
}

if ($statusFilter !== "") {
    $where[] = "status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

if ($stockFilter === "LOW_STOCK") {
    $where[] = "quantity BETWEEN 1 AND 10";
}

if ($stockFilter === "OUT_OF_STOCK") {
    $where[] = "quantity <= 0";
}

if ($stockFilter === "AVAILABLE") {
    $where[] = "quantity > 10";
}

$sql = "SELECT * FROM items_master";

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY updated_at DESC, item_name ASC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$items = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
}

$totalItems = countQuery($conn, "SELECT COUNT(*) AS total FROM items_master");
$lowStockItems = countQuery($conn, "SELECT COUNT(*) AS total FROM items_master WHERE quantity BETWEEN 1 AND 10");
$outOfStockItems = countQuery($conn, "SELECT COUNT(*) AS total FROM items_master WHERE quantity <= 0");
$totalQty = countQuery($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM items_master");
$filteredItems = count($items);
$departments = getDepartments($conn);
$statusOptions = ["ACTIVE", "INACTIVE"];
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
    <title>Inventory | Monitoring System</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }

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

        .sidebar h2 { margin: 0 0 30px; font-size: 20px; }

        .sidebar a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            color: white;
            text-decoration: none;
            padding: 12px 14px;
            margin-bottom: 8px;
            border-radius: 10px;
            font-size: 14px;
        }

        .sidebar a:hover,
        .sidebar a.active { background: rgba(255,255,255,0.18); }

        .nav-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 8px;
            border-radius: 999px;
            background: #ff4d4f;
            color: white;
            font-size: 12px;
            font-weight: bold;
            box-shadow: 0 8px 18px rgba(255,77,79,.25);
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
            line-height: 1.45;
        }

        .header-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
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
            white-space: nowrap;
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

        .message {
            background: #e8f8ed;
            color: #147a32;
            padding: 12px 14px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 14px;
            font-weight: 700;
            border: 1px solid #c9f5d7;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            padding: 12px 14px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 14px;
            font-weight: 700;
            border: 1px solid #ffc9c9;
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
            border: 1px solid #edf2ff;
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

        .summary-card small {
            display: block;
            margin-top: 8px;
            color: #64748b;
            font-weight: 600;
            line-height: 1.35;
        }

        .panel {
            background: white;
            border: 1px solid #e1e8f7;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 18px;
            overflow: hidden;
        }

        .panel summary {
            list-style: none;
            cursor: pointer;
            padding: 16px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            user-select: none;
        }

        .panel summary::-webkit-details-marker { display: none; }

        .panel-title {
            color: #244a95;
            font-size: 17px;
            font-weight: 900;
            margin-bottom: 4px;
        }

        .panel-sub {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
        }

        .panel-caret {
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

        .panel[open] .panel-caret { transform: rotate(180deg); }

        .panel-body {
            border-top: 1px solid #eef2ff;
            padding: 18px;
            background: #fbfdff;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            align-items: end;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 1fr 220px 220px 220px auto auto;
            gap: 10px;
            align-items: end;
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
            padding: 11px 12px;
            border: 1px solid #d5d9e2;
            border-radius: 10px;
            outline: none;
            background: white;
        }

        input:focus,
        select:focus {
            border-color: #2e5dbd;
            box-shadow: 0 0 0 3px rgba(46,93,189,.08);
        }

        .hint {
            color: #64748b;
            font-size: 12px;
            margin: 12px 0 0;
            font-weight: 700;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06);
            margin-bottom: 22px;
            border: 1px solid #edf2ff;
        }

        .card-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .card h2 {
            margin: 0;
            color: #244a95;
            font-size: 21px;
        }

        .card-head p {
            margin: 6px 0 0;
            color: #64748b;
            font-weight: 600;
            font-size: 13px;
        }

        .table-wrap {
            overflow-x: auto;
            border-radius: 14px;
            border: 1px solid #edf2ff;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        th {
            background: #edf3ff;
            color: #244a95;
            text-align: left;
            padding: 13px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .02em;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #eef1f5;
            font-size: 14px;
            color: #334155;
            vertical-align: middle;
        }

        tbody tr:hover { background: #f8fbff; }

        .item-code {
            font-weight: 900;
            color: #0b2453;
            overflow-wrap: anywhere;
        }

        .item-name {
            font-weight: 800;
            color: #0b2453;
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

        .green { background: #e9fff0; color:#0f7a3b; border-color:#c9f5d7; }
        .orange { background: #fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .red { background: #ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .gray { background: #eef1f6; color:#334155; border-color:#dbe3ef; }
        .blue { background: #e9f1ff; color:#1f4ea8; border-color:#cfe0ff; }

        .qty-form {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .qty-form input {
            width: 90px;
            padding: 9px 10px;
        }

        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .empty-state {
            padding: 32px;
            text-align: center;
            color: #64748b;
            font-weight: 700;
        }

        .empty-state h3 {
            margin: 0 0 8px;
            color: #244a95;
            font-size: 23px;
        }

        @media (max-width: 1200px) {
            .summary-grid { grid-template-columns: repeat(2, 1fr); }
            .form-grid, .filter-grid { grid-template-columns: 1fr 1fr; }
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
            .form-grid,
            .filter-grid {
                grid-template-columns: 1fr;
            }

            .panel summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-header h1 {
                font-size: 28px;
            }
        }
    </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>Inventory</h1>
            <p>Clean inventory monitoring for item records, quantity updates, and stock status.</p>
        </div>

        <div class="header-actions">
            <a href="reports.php" class="btn btn-light">Open Reports</a>
            <a href="activity_logs.php?module_filter=INVENTORY" class="btn btn-light">View Inventory Logs</a>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="message"><?php echo h($success); ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-card">
            <h3>Total Items</h3>
            <p><?php echo intval($totalItems); ?></p>
            <small>All inventory records in items master.</small>
        </div>

        <div class="summary-card">
            <h3>Total Quantity</h3>
            <p><?php echo intval($totalQty); ?></p>
            <small>Total quantity across all records.</small>
        </div>

        <div class="summary-card">
            <h3>Low Stock</h3>
            <p><?php echo intval($lowStockItems); ?></p>
            <small>Items with quantity 1 to 10.</small>
        </div>

        <div class="summary-card">
            <h3>Out of Stock</h3>
            <p><?php echo intval($outOfStockItems); ?></p>
            <small>Items with zero quantity.</small>
        </div>
    </div>

    <?php if ($canManageInventory): ?>
        <details class="panel">
            <summary>
                <div>
                    <div class="panel-title">Add New Inventory Item</div>
                    <div class="panel-sub">Click to open the add item form. Hidden by default to keep the page clean.</div>
                </div>
                <span class="panel-caret">⌄</span>
            </summary>

            <div class="panel-body">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add_item">

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Item Code</label>
                            <input type="text" name="item_code" placeholder="Example: ADM-0001" required>
                        </div>

                        <div class="form-group">
                            <label>Item Name</label>
                            <input type="text" name="item_name" placeholder="Item name" required>
                        </div>

                        <div class="form-group">
                            <label>Category</label>
                            <input type="text" name="category" placeholder="Office Supplies, Tools, etc.">
                        </div>

                        <div class="form-group">
                            <label>Department</label>
                            <select name="department" required>
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?php echo h($department); ?>"><?php echo h($department); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Quantity</label>
                            <input type="number" name="quantity" value="0" min="0" required>
                        </div>

                        <div class="form-group">
                            <label>Unit</label>
                            <input type="text" name="unit" placeholder="pcs, pack, box">
                        </div>

                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <?php foreach ($statusOptions as $status): ?>
                                    <option value="<?php echo h($status); ?>"><?php echo h($status); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary">Add Item</button>
                        </div>
                    </div>

                    <div class="hint">Friendly reminder: use unique item codes so records stay clean and searchable.</div>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <details class="panel" <?php echo $hasFilters ? "open" : ""; ?>>
        <summary>
            <div>
                <div class="panel-title">Search & Filter Inventory</div>
                <div class="panel-sub">Click to filter by item, department, status, or stock level.</div>
            </div>

            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <?php if ($hasFilters): ?>
                    <span class="pill orange">Filters Active</span>
                <?php endif; ?>
                <span class="pill blue"><?php echo intval($filteredItems); ?> shown</span>
                <span class="panel-caret">⌄</span>
            </div>
        </summary>

        <div class="panel-body">
            <form method="GET" class="filter-grid">
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="search" placeholder="Search item code, name, category..." value="<?php echo h($search); ?>">
                </div>

                <div class="form-group">
                    <label>Department</label>
                    <select name="department">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $department): ?>
                            <option value="<?php echo h($department); ?>" <?php echo $departmentFilter === $department ? "selected" : ""; ?>>
                                <?php echo h($department); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Status</option>
                        <?php foreach ($statusOptions as $status): ?>
                            <option value="<?php echo h($status); ?>" <?php echo $statusFilter === $status ? "selected" : ""; ?>>
                                <?php echo h($status); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Stock Level</label>
                    <select name="stock">
                        <option value="">All Stock</option>
                        <option value="AVAILABLE" <?php echo $stockFilter === "AVAILABLE" ? "selected" : ""; ?>>Available</option>
                        <option value="LOW_STOCK" <?php echo $stockFilter === "LOW_STOCK" ? "selected" : ""; ?>>Low Stock</option>
                        <option value="OUT_OF_STOCK" <?php echo $stockFilter === "OUT_OF_STOCK" ? "selected" : ""; ?>>Out of Stock</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="inventory.php" class="btn btn-light">Clear</a>
            </form>
        </div>
    </details>

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Inventory List</h2>
                <p>Showing <?php echo intval($filteredItems); ?> item record(s). Quantity can be updated directly from the table.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Item Code</th>
                        <th>Item Name</th>
                        <th>Category</th>
                        <th>Department</th>
                        <th>Quantity</th>
                        <th>Unit</th>
                        <th>Stock Status</th>
                        <th>Updated</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $item): ?>
                            <?php $statusText = stockStatusText($item["quantity"], $item["status"]); ?>
                            <tr>
                                <td><span class="item-code"><?php echo h($item["item_code"]); ?></span></td>
                                <td><span class="item-name"><?php echo h($item["item_name"]); ?></span></td>
                                <td><?php echo h($item["category"] ?: "-"); ?></td>
                                <td><?php echo h($item["department"]); ?></td>
                                <td>
                                    <?php if ($canManageInventory): ?>
                                        <form method="POST" class="qty-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="update_quantity">
                                            <input type="hidden" name="item_id" value="<?php echo intval($item["id"]); ?>">
                                            <input type="number" name="quantity" value="<?php echo intval($item["quantity"]); ?>" min="0">
                                            <button type="submit" class="btn btn-light">Save</button>
                                        </form>
                                    <?php else: ?>
                                        <?php echo intval($item["quantity"]); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($item["unit"] ?: "-"); ?></td>
                                <td>
                                    <span class="pill <?php echo stockStatusClass($statusText); ?>">
                                        <?php echo h($statusText); ?>
                                    </span>
                                </td>
                                <td><?php echo h($item["updated_at"]); ?></td>
                                <td class="action-cell">
                                    <div class="actions">
                                        <?php if ($canDeleteInventory): ?>
                                            <form method="POST" onsubmit="return confirm('Delete this inventory item? This cannot be undone.');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete_item">
                                                <input type="hidden" name="item_id" value="<?php echo intval($item["id"]); ?>">
                                                <button type="submit" class="btn btn-danger">Delete</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="pill gray">View Only</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <h3>No inventory records found</h3>
                                    <p>Try clearing your filters or add a new inventory item.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
