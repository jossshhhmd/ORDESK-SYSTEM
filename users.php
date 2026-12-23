<?php
/* PATCH 357: Dynamic System Admin module access with View/Manage levels and protected delegated User Control. */
/* PATCH 247: Dynamic Stock Control tags + Reports-Only viewer account. */
/*
PATCH 59: Creatives Accounts Setup
- Removes old hardcoded Monitoring System sidebar
- Uses latest shared sidebar.php with ORDESK logo and icons
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/password_policy.php";
require_once __DIR__ . "/helpers/audit_personnel_admin.php";
require_once __DIR__ . "/helpers/credential_vault.php";

ordesk_require_login();
// V2.965: System Admin links Audit or Admin Office accounts. Whitelist: only 'admin_office' switches; the target department must match the profile.
if (($_POST['directory'] ?? '') === 'admin_office' || isset($_GET['ao_link_user'])) adir_profile('admin_office');
elseif (($_POST['directory'] ?? '') === 'mis' || isset($_GET['mis_link_user'])) adir_profile('mis'); // V2.967
$adirLinkParam = ['admin_office' => 'ao_link_user', 'mis' => 'mis_link_user'][adir_profile()['key']] ?? 'audit_link_user';
$auditLinkActions = ['preview_audit_link', 'confirm_audit_link'];
$auditLinkRequest = isset($_GET[$adirLinkParam]) || in_array($_POST['action'] ?? '', $auditLinkActions, true);
if ($auditLinkRequest) {
    try { aper_admin_require_workspace($conn); }
    catch (Throwable $e) {
        $message = 'Return to the System Admin workspace to link an '.adir_profile()['label'].' account.';
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
            http_response_code(403); header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $message]); exit;
        }
        ordesk_forbidden($message);
    }
}
$canPrivilegedAuditLink = aper_admin_workspace_allowed();
$is_system_admin = ordesk_is_admin();
if (!$is_system_admin && !ordesk_can_access_module("USER_CONTROL")) {
    ordesk_forbidden("Your account does not have access to User Control.");
}

$current_user_id = intval($_SESSION["user_id"]);
$current_role = $_SESSION["role"] ?? "";
$can_manage_users = $is_system_admin || ordesk_can_manage_module("USER_CONTROL");

require_csrf_for_post();
cvault_ensure($conn);
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$can_manage_users) {
    ordesk_forbidden("Your User Control access is view-only.");
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectSelf() {
    header("Location: users.php");
    exit;
}

function flash($type, $message) {
    $_SESSION["flash_" . $type] = $message;
}

function getFlash($type) {
    $key = "flash_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function countQuery($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function userRoleLabel($role) {
    $role = strtoupper(trim((string)$role));
    $labels = [
        "STOCK_CONTROL" => "Stock Control — Operational",
        "STOCK_CONTROL_VIEWER" => "Stock Control — Reports Only",
        "CEO" => "CEO",
        "RETAIL" => "Retail / Branch",
        "ADMIN" => "System Admin",
        "MANAGER" => "Manager",
        "TC" => "Team Coordinator",
        "STAFF" => "Staff",
        "HR" => "HR",
    ];
    return $labels[$role] ?? ucwords(strtolower(str_replace("_", " ", $role)));
}

function userFetchScTags($conn) {
    $tags = ["SC1", "SC2", "SC3", "SC4"];
    $result = mysqli_query($conn, "SELECT DISTINCT UPPER(TRIM(sc_tag)) AS sc_tag FROM users WHERE TRIM(COALESCE(sc_tag,'')) <> ''");
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $tag = strtoupper(trim((string)($row["sc_tag"] ?? "")));
            if (preg_match('/^SC\d+$/', $tag)) $tags[] = $tag;
        }
    }
    $tags = array_values(array_unique($tags));
    usort($tags, function($a, $b) {
        return intval(substr($a, 2)) <=> intval(substr($b, 2));
    });
    return $tags;
}

function userNextScTag($conn) {
    $max = 0;
    foreach (userFetchScTags($conn) as $tag) {
        $max = max($max, intval(substr($tag, 2)));
    }
    return "SC" . ($max + 1);
}

function userResolveScTag($conn, $role, $scTag, $excludeUserId = 0) {
    if (strtoupper(trim((string)$role)) !== "STOCK_CONTROL") return "";
    $scTag = strtoupper(trim((string)$scTag));
    if ($scTag === "__NEXT__") $scTag = userNextScTag($conn);
    if (!preg_match('/^SC\d+$/', $scTag)) return "";

    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE UPPER(TRIM(COALESCE(sc_tag,''))) = ? AND id <> ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "si", $scTag, $excludeUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result && mysqli_num_rows($result) > 0) return "__DUPLICATE__";
    return $scTag;
}

function userManagementLog($conn, $action, $reference, $details) {
    $check = mysqli_query($conn, "SHOW TABLES LIKE 'activity_logs'");
    if (!$check || mysqli_num_rows($check) === 0) return;
    $userId = intval($_SESSION["user_id"] ?? 0);
    $userEmail = (string)($_SESSION["email"] ?? "");
    $role = (string)($_SESSION["role"] ?? "ADMIN");
    $branch = (string)($_SESSION["branch"] ?? "");
    $module = "USER_MANAGEMENT";
    $stmt = mysqli_prepare($conn, "INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
    if (!$stmt) return;
    mysqli_stmt_bind_param($stmt, "isssssss", $userId, $userEmail, $role, $branch, $module, $action, $reference, $details);
    @mysqli_stmt_execute($stmt);
}

function getUserById($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_assoc($result);
}

function normalizeUserFields($role, $department, $branch, $sc_tag) {
    $role = strtoupper(trim($role));
    $department = strtoupper(trim($department));
    $branch = function_exists("ordesk_normalize_branch_code") ? ordesk_normalize_branch_code($branch) : strtoupper(trim($branch));
    $sc_tag = strtoupper(trim($sc_tag));

    // HR is a role of its own: an HR-department office account is saved as role HR.
    if ($role === "HR" || ($department === "HR" && in_array($role, ["STAFF", "MANAGER", "TC"], true))) {
        $role = "HR";
        $department = "HR";
        $branch = "";
        $sc_tag = "";
    } elseif ($role === "RETAIL") {
        $department = "RETAIL";
        $sc_tag = "";
    } elseif ($role === "CEO") {
        $department = "EXECUTIVE";
        $branch = "";
        $sc_tag = "";
    } elseif ($role === "STOCK_CONTROL") {
        $department = "STOCK MANAGEMENT";
        $branch = "";
    } elseif ($role === "STOCK_CONTROL_VIEWER") {
        $department = "STOCK MANAGEMENT";
        $branch = "";
        $sc_tag = "";
    } else {
        $branch = "";
        $sc_tag = "";
    }

    return [$role, $department, $branch, $sc_tag];
}

/* Role list plus this account's added extras (restricted accounts already list exactly what they have). */
function accessReviewModules($user) {
    $labels = accessReviewRoleModules($user);
    $id = intval($user["id"] ?? 0);
    if ($id <= 0 || !function_exists("ordesk_module_grantable")) return $labels;
    $role = strtoupper(trim($user["role"] ?? ""));
    $department = strtoupper(trim($user["department"] ?? ""));
    if ($department === "HR" && in_array($role, ["STAFF", "MANAGER", "TC"], true)) $role = "HR";
    $rows = ordesk_user_module_access_rows($id);
    if (in_array("NONE", $rows, true)) return $labels;
    $has = ordesk_role_default_modules($role, $department, $user["branch"] ?? "", $user["email"] ?? "");
    foreach (ordesk_module_catalog() as $key => $meta) {
        if (isset($rows[$key]) && ordesk_module_grantable($key) && !in_array($key, $has, true)) $labels[] = $meta["label"] . ($rows[$key] === "VIEW" ? " (View)" : "") . " (added)";
    }
    return $labels;
}

function accessReviewRoleModules($user) {
    $role = strtoupper(trim($user["role"] ?? ""));
    $department = strtoupper(trim($user["department"] ?? ""));
    $reviewBranch = function_exists("ordesk_normalize_branch_code")
        ? ordesk_normalize_branch_code($user["branch"] ?? "")
        : strtoupper(trim($user["branch"] ?? ""));

    if ($role === "HR" || ($department === "HR" && in_array($role, ["STAFF", "MANAGER", "TC"], true))) {
        return ["Home", "LGT Approval", "LOG Approval", "Admin Tickets", "MIS Ticketing", "System Support"];
    }

    $reviewId = intval($user["id"] ?? 0);
    if ($reviewId > 0 && function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access($reviewId)) {
        $labels = [];
        foreach (ordesk_user_allowed_modules($reviewId) as $meta) {
            $labels[] = ($meta["label"] ?? $meta["key"]) . (($meta["access_level"] ?? "") === "VIEW" ? " (View)" : "");
        }
        $labels[] = "System Support";
        return $labels;
    }

    if ($role === "ADMIN") {
        return ["Home", "Users", "System Check", "Reports", "All Modules"];
    }

    if ($role === "CEO") {
        return ["Home", "Notifications", "System Support", "Profile"];
    }

    if ($role === "RETAIL") {
        if ($reviewBranch === "SWASIA") {
            return ["Jobs Ticketing", "Assigned to SW Asia", "Jobs Reports"];
        }
        require_once __DIR__ . "/helpers/inventory.php";
        if (inv_branch_company($reviewBranch) === "SW") {
            return ["Home", "Monthly Supplies"]; // John 2026-12-18: SW branch users
        }
        return ["Home", "Pouch Delivery", "Display Asset", "Billing Ticketing", "Creatives Materials"];
    }

    if ($role === "STOCK_CONTROL") {
        return ["Home", "Pouch Delivery", "Display Asset", "Jobs Ticketing", "Reports"];
    }

    if ($role === "STOCK_CONTROL_VIEWER") {
        return ["Jobs Reports", "CSV Export", "Excel by Service", "Print"];
    }

    if (in_array($department, ["PMMD", "PMDD"], true)) {
        return ["Home", "Pouch Delivery Mobile Courier Queue", "Pouch Reports"];
    }

    if ($department === "ADMIN OFFICE") {
        return ["Home", "Department Storage", "Supply Requests", "Reports"];
    }

    if (in_array($department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true)) {
        return ["Home", "Department Storage", "Materials Inventory", "Creatives Requests", "Reports"];
    }

    if (in_array($department, ["BILLING", "BILLING AND COLLECTION"], true)) {
        return ["Home", "Billing Storage", "Billing Ticketing", "Sales Payment Approval", "Jobs Billing"];
    }

    if ($department === "MANPOWER PLANNING") {
        return ["Home", "Audit Charges", "Jobs Audit", "Reports", "Audit Directory", "Admin Section Directory", "MIS Directory"];
    }

    if ($department === "AUDIT") {
        return $role === "TC"
            ? ["Home", "Audit Charges", "Jobs Audit", "Reports", "Audit Directory", "My Audit Team"]
            : ["Home", "Audit Charges", "Jobs Audit", "Reports"];
    }

    if ($department === "ADL") {
        return ["Home", "Branch Overview", "Reports"];
    }

    return ["Home", "Profile"];
}

function accessReviewWarnings($user, $departments, $branches, $scTags) {
    $warnings = [];
    $role = strtoupper(trim($user["role"] ?? ""));
    $department = strtoupper(trim($user["department"] ?? ""));
    $branch = function_exists("ordesk_normalize_branch_code") ? ordesk_normalize_branch_code($user["branch"] ?? "") : strtoupper(trim($user["branch"] ?? ""));
    $scTag = strtoupper(trim($user["sc_tag"] ?? ""));
    $status = strtoupper(trim($user["status"] ?? ""));
    $email = strtolower(trim($user["email"] ?? ""));

    if ($status !== "ACTIVE") {
        $warnings[] = "Inactive user";
    }

    if (!in_array($role, ["ADMIN", "CEO", "MANAGER", "TC", "STAFF", "STOCK_CONTROL", "STOCK_CONTROL_VIEWER", "RETAIL", "HR"], true)) {
        $warnings[] = "Invalid role";
    }

    if ($email !== "" && str_ends_with($email, "@monitoring.local")) {
        $warnings[] = "Local/demo email";
    }

    if ($role === "RETAIL") {
        if ($branch === "" || !in_array($branch, $branches, true)) {
            $warnings[] = "Branch required";
        }
    } elseif ($role === "CEO") {
        if ($department !== "EXECUTIVE") $warnings[] = "Department should be Executive";
        if ($branch !== "") $warnings[] = "CEO account should not have a branch";
        if ($scTag !== "") $warnings[] = "CEO account should not have an SC tag";
    } elseif ($role === "STOCK_CONTROL") {
        if ($scTag === "" || !in_array($scTag, $scTags, true)) {
            $warnings[] = "SC tag required";
        }
        if ($department !== "STOCK MANAGEMENT") {
            $warnings[] = "Section should be Ocampos Stock Management";
        }
    } elseif ($role === "STOCK_CONTROL_VIEWER") {
        if ($department !== "STOCK MANAGEMENT") $warnings[] = "Section should be Ocampos Stock Management";
        if ($branch !== "") $warnings[] = "Reports-only account should not have a branch";
        if ($scTag !== "") $warnings[] = "Reports-only account should not have an SC tag";
    } elseif ($role === "STAFF" || $role === "MANAGER" || $role === "TC") {
        if ($department === "" || !in_array($department, $departments, true)) {
            $warnings[] = "Department required";
        }
        if ($department === "MANPOWER PLANNING" && $role !== "MANAGER") $warnings[] = "Parent department needs role Manager";
        if ($branch !== "") {
            $warnings[] = "Office user has branch";
        }
        if ($scTag !== "") {
            $warnings[] = "Office user has SC tag";
        }
    }

    return $warnings;
}

// V2.686: TC = Team Coordinator (any department, Manager-equivalent for team checks; see ordesk_effective_role()).
$roles = ["ADMIN", "CEO", "MANAGER", "TC", "STAFF", "HR", "STOCK_CONTROL", "STOCK_CONTROL_VIEWER", "RETAIL"];
$assignableRoles = $is_system_admin ? $roles : array_values(array_filter($roles, function($roleOption) { return $roleOption !== "ADMIN"; }));
$moduleCatalog = function_exists("ordesk_module_catalog") ? ordesk_module_catalog() : [];
$configurableModules = array_filter($moduleCatalog, function($meta) { return empty($meta["always_on"]) && empty($meta["tc_only"]) && empty($meta["closed"]); });
/* Grouped like the Audit Calendar section picker; option values are unchanged department names. */
$departmentGroups = ordesk_department_groups();
// V2.1019 (John): the I.M manager's own department, with its sections under it (same list as LOG/LGT); kept out of access.php so parent-manager coverage (V2.967) does not widen
$departmentGroups["INVENTORY MANAGEMENT"] = ["INVENTORY MANAGEMENT", "STOCK MANAGEMENT", "SW STOCK MANAGEMENT", "PRODUCTION", "PRODUCTION SW"];
unset($departmentGroups["STOCK MANAGEMENT"]);
$departments = array_merge(...array_values($departmentGroups));
/* Module Access as "role defaults + extras": green tiles are what the role already has, the rest can be added. JS picks per role/department. */
function extraModuleGridHtml($catalog, $rows = []) {
    $out = "";
    foreach (["LOG Approval", "LGT Approval", "Admin Tickets", "MIS Ticketing", "System Support"] as $label) {
        $out .= '<div class="module-access-item always" data-fixed="' . h($label) . '"><b>' . h($label) . '</b><span></span></div>';
    }
    foreach ($catalog as $key => $meta) {
        if (!empty($meta["always_on"]) || !empty($meta["tc_only"]) || !empty($meta["closed"])) continue;
        $label = $meta["label"] ?? $key;
        $out .= '<div class="module-access-item" data-module="' . h($key) . '" data-label="' . h($label) . '"' . (!empty($meta["fixed"]) ? ' data-locked' : '') . '><b>' . h($label) . '</b><span></span><select name="module_access[' . h($key) . ']" aria-label="' . h($label) . '">';
        foreach (["NONE" => "No Access", "VIEW" => "View Only", "MANAGE" => "Manage"] as $value => $text) {
            if ($value === "VIEW" && $key === "DISPLAY_ASSETS") continue; // the page opens on Manage only, a View grant would be dead
            $out .= '<option value="' . $value . '"' . (($rows[$key] ?? "NONE") === $value ? " selected" : "") . '>' . $text . '</option>';
        }
        $out .= '</select></div>';
    }
    return $out;
}
function departmentOptionsHtml($groups, $selected = "") {
    $out = "";
    foreach ($groups as $label => $items) {
        $out .= '<optgroup label="' . h($label) . '">';
        foreach ($items as $d) {
            $out .= '<option value="' . h($d) . '"' . ($selected === $d ? " selected" : "") . '>' . h($d) . '</option>';
        }
        $out .= '</optgroup>';
    }
    return $out;
}
require_once __DIR__ . "/helpers/inventory.php";
$branches = array_merge(inv_all_branches(), ["SWASIA"]);
$roleDefaults = []; // "ROLE|DEPARTMENT|BRANCH" => module keys that role already has
if ($is_system_admin && function_exists("ordesk_role_default_modules")) {
    $forced = ["CEO" => "EXECUTIVE", "STOCK_CONTROL" => "STOCK MANAGEMENT", "STOCK_CONTROL_VIEWER" => "STOCK MANAGEMENT"];
    foreach ($roles as $r) {
        if ($r === "RETAIL") {
            foreach ($branches as $b) $roleDefaults["RETAIL|RETAIL|$b"] = ordesk_role_default_modules($r, "RETAIL", $b);
        } elseif ($r !== "HR") {
            foreach (isset($forced[$r]) ? [$forced[$r]] : $departments as $d) $roleDefaults["$r|$d|"] = ordesk_role_default_modules($r, $d);
        }
    }
}
$scTags = userFetchScTags($conn);
$nextScTag = userNextScTag($conn);
$allowDepartmentSeedAccounts = $is_system_admin && !ordesk_is_production() && ordesk_env("ORDESK_ALLOW_SEED_ACCOUNTS", "1") === "1";

$departmentDefaultAccounts = [
    [
        "full_name" => "HR Department User",
        "email" => "hr@monitoring.local",
        "role" => "HR",
        "department" => "HR"
    ],
    [
        "full_name" => "Admin Office User",
        "email" => "adminoffice@monitoring.local",
        "role" => "STAFF",
        "department" => "ADMIN OFFICE"
    ],
    [
        "full_name" => "Creatives / Marketing User",
        "email" => "creatives@monitoring.local",
        "role" => "STAFF",
        "department" => "CREATIVES / MARKETING"
    ],
    [
        "full_name" => "Creatives 1",
        "email" => "creatives1@monitoring.local",
        "role" => "STAFF",
        "department" => "CREATIVES / MARKETING"
    ],
    [
        "full_name" => "Creatives 2",
        "email" => "creatives2@monitoring.local",
        "role" => "STAFF",
        "department" => "CREATIVES / MARKETING"
    ],
    [
        "full_name" => "Creatives 3",
        "email" => "creatives3@monitoring.local",
        "role" => "STAFF",
        "department" => "CREATIVES / MARKETING"
    ],
    [
        "full_name" => "Billing Department User",
        "email" => "billing@monitoring.local",
        "role" => "STAFF",
        "department" => "BILLING"
    ],
    [
        "full_name" => "Billing 1",
        "email" => "billing1@monitoring.local",
        "role" => "STAFF",
        "department" => "BILLING"
    ],
    [
        "full_name" => "Billing 2",
        "email" => "billing2@monitoring.local",
        "role" => "STAFF",
        "department" => "BILLING"
    ],
    [
        "full_name" => "Billing 3",
        "email" => "billing3@monitoring.local",
        "role" => "STAFF",
        "department" => "BILLING"
    ],
    [
        "full_name" => "Audit Department User",
        "email" => "audit@monitoring.local",
        "role" => "STAFF",
        "department" => "AUDIT"
    ],
    [
        "full_name" => "Audit 1",
        "email" => "audit1@monitoring.local",
        "role" => "STAFF",
        "department" => "AUDIT"
    ],
    [
        "full_name" => "Audit 2",
        "email" => "audit2@monitoring.local",
        "role" => "STAFF",
        "department" => "AUDIT"
    ],
    [
        "full_name" => "Audit 3",
        "email" => "audit3@monitoring.local",
        "role" => "STAFF",
        "department" => "AUDIT"
    ],
    [
        "full_name" => "Ocampo's Area Development Leader",
        "email" => "adl@monitoring.local",
        "role" => "MANAGER",
        "department" => "ADL"
    ]
];

function createDepartmentSeedPassword($account) {
    $emailPrefix = explode("@", strtolower(trim($account["email"] ?? "ordesk")))[0] ?? "ordesk";
    $prefix = preg_replace("/[^a-z]/", "", $emailPrefix);
    $prefix = substr(ucfirst($prefix ?: "ordesk"), 0, 14);
    return $prefix . "@" . date("Y") . "!" . strtoupper(bin2hex(random_bytes(2)));
}

function createDefaultDepartmentUser($conn, $account) {
    $email = strtolower(trim($account["email"]));
    $full_name = trim($account["full_name"]);
    $password = trim($account["password"] ?? "");
    if ($password === "") {
        $password = createDepartmentSeedPassword($account);
    }
    $role = strtoupper(trim($account["role"]));
    $department = strtoupper(trim($account["department"]));
    $branch = "";
    $sc_tag = "";
    $status = "ACTIVE";

    $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($check, "s", $email);
    mysqli_stmt_execute($check);
    $checkResult = mysqli_stmt_get_result($check);

    if ($checkResult && mysqli_num_rows($checkResult) > 0) {
        return ["status" => "skipped", "email" => $email];
    }

    [$passwordOk, $passwordError] = ordesk_validate_password_policy($password, $email, $full_name);
    if (!$passwordOk) {
        return ["status" => "failed", "email" => $email, "error" => $passwordError];
    }

    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    $sql = "INSERT INTO users
            (full_name, email, password_hash, role, department, branch, sc_tag, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "ssssssss",
        $full_name,
        $email,
        $password_hash,
        $role,
        $department,
        $branch,
        $sc_tag,
        $status
    );

    if (mysqli_stmt_execute($stmt)) {
        cvault_store($conn, mysqli_insert_id($conn), $password);
        return ["status" => "created", "email" => $email];
    }

    return ["status" => "failed", "email" => $email, "error" => mysqli_error($conn)];
}

function postedModuleLevels($catalog) {
    $raw = $_POST["module_access"] ?? [];
    $levels = [];
    foreach ($catalog as $key => $meta) {
        if (!empty($meta["always_on"]) || !empty($meta["tc_only"])) continue;
        $value = strtoupper(trim((string)($raw[$key] ?? "NONE")));
        $levels[$key] = in_array($value, ["NONE", "VIEW", "MANAGE"], true) ? $value : "NONE";
    }
    return $levels;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if (in_array($action, $auditLinkActions, true)) {
        $accountId = (int)($_POST['user_id'] ?? 0);
        try {
            if ($action === 'preview_audit_link') {
                unset($_SESSION['audit_admin_link_review']);
                $review = aper_admin_prepare_link($conn, $accountId, $_POST['employee_code'] ?? '');
                aper_admin_link_log($conn, 'ADMIN_LINK_REVIEW', $accountId, $review['employee']['id'], $review['employee']['employee_code']);
                $_SESSION['audit_admin_link_review'] = $review;
                header('Location: users.php?' . $adirLinkParam . '=' . $accountId . '&review=1#audit-directory-link'); exit;
            }
            $review = $_SESSION['audit_admin_link_review'] ?? [];
            if ($accountId !== (int)($review['account']['id'] ?? 0)) throw new RuntimeException('Review the account and employee again.');
            $message = aper_admin_confirm_link($conn, $review, $_POST);
            unset($_SESSION['audit_admin_link_review']);
            flash('success', $message);
            redirectSelf();
        } catch (Throwable $e) {
            $review = $_SESSION['audit_admin_link_review'] ?? [];
            $code = (string)($review['employee']['employee_code'] ?? '');
            aper_admin_link_log($conn, 'ADMIN_LINK_BLOCKED', $accountId, (int)($review['employee']['id'] ?? 0), $code);
            unset($_SESSION['audit_admin_link_review']);
            flash('error', $e instanceof mysqli_sql_exception ? 'The link could not be saved. Review Employee Code and existing account links, then try again.' : $e->getMessage());
            header('Location: users.php?' . $adirLinkParam . '=' . $accountId . '#audit-directory-link'); exit;
        }
    }

    if ($action === "create_department_accounts" && !$is_system_admin) {
        flash("error", "Only System Admin can use account setup tools.");
        redirectSelf();
    }

    if ($action === "create_department_accounts") {
        if (!$allowDepartmentSeedAccounts) {
            flash("error", "Standard department account seeding is disabled in production/live mode. Create real users manually, then use Reset Password for onboarding.");
            redirectSelf();
        }

        $created = [];
        $skipped = [];
        $failed = [];

        foreach ($departmentDefaultAccounts as $account) {
            $result = createDefaultDepartmentUser($conn, $account);

            if ($result["status"] === "created") {
                $created[] = $result["email"];
            } elseif ($result["status"] === "skipped") {
                $skipped[] = $result["email"];
            } else {
                $failed[] = $result["email"] . " (" . ($result["error"] ?? "unknown error") . ")";
            }
        }

        $parts = [];

        if (count($created) > 0) {
            $parts[] = "Created: " . implode(", ", $created);
        }

        if (count($skipped) > 0) {
            $parts[] = "Already existing: " . implode(", ", $skipped);
        }

        if (count($failed) > 0) {
            flash("error", "Some accounts failed: " . implode(", ", $failed));
        } else {
            flash("success", count($parts) > 0 ? implode(" | ", $parts) . " | Generated passwords are not displayed. Use Reset Password before handoff." : "No department accounts needed to be created.");
        }

        redirectSelf();
    }

    if ($action === "add_user") {
        if (!$is_system_admin) {
            flash("error", "Only System Admin can create accounts. Delegated User Control can maintain existing non-admin accounts.");
            redirectSelf();
        }
        $full_name = trim($_POST["full_name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));
        $password = trim($_POST["password"] ?? "");
        $role = $_POST["role"] ?? "";
        $department = $_POST["department"] ?? "";
        $branch = $_POST["branch"] ?? "";
        $sc_tag = $_POST["sc_tag"] ?? "";
        $status = $_POST["status"] ?? "ACTIVE";

        if (!$is_system_admin && strtoupper(trim((string)$role)) === "ADMIN") {
            flash("error", "Only System Admin can create another System Admin account.");
            redirectSelf();
        }

        [$role, $department, $branch, $sc_tag] = normalizeUserFields($role, $department, $branch, $sc_tag);
        if ($department === 'MANPOWER PLANNING' && $role !== 'MANAGER') { flash('error', 'Manpower Planning (whole department) is for role Manager only.'); redirectSelf(); } // V2.967
        if ($department !== "" && !in_array($department, $departments, true)) { flash("error", "Choose a department from the list."); redirectSelf(); }
        if ($role === "STOCK_CONTROL") {
            $sc_tag = userResolveScTag($conn, $role, $sc_tag, 0);
            if ($sc_tag === "__DUPLICATE__") {
                flash("error", "That SC tag is already assigned. Choose Create Next SC Tag instead.");
                redirectSelf();
            }
        }

        if ($full_name === "" || $email === "" || $password === "" || $role === "") {
            flash("error", "Full name, email, password, and role are required.");
            redirectSelf();
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash("error", "Please enter a valid email address.");
            redirectSelf();
        }

        [$passwordOk, $passwordError] = ordesk_validate_password_policy($password, $email, $full_name);
        if (!$passwordOk) {
            flash("error", $passwordError);
            redirectSelf();
        }

        if ($role === "RETAIL" && $branch === "") {
            flash("error", "Retail users must have a branch.");
            redirectSelf();
        }
        if ($role === "RETAIL" && !in_array($branch, $branches, true)) {
            flash("error", "Choose a valid branch.");
            redirectSelf();
        }

        if ($role === "STOCK_CONTROL" && $sc_tag === "") {
            flash("error", "Stock Control users must have an SC tag.");
            redirectSelf();
        }

        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($check, "s", $email);
        mysqli_stmt_execute($check);
        $checkResult = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($checkResult) > 0) {
            flash("error", "Email already exists.");
            redirectSelf();
        }

        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users 
                (full_name, email, password_hash, role, department, branch, sc_tag, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param(
            $stmt,
            "ssssssss",
            $full_name,
            $email,
            $password_hash,
            $role,
            $department,
            $branch,
            $sc_tag,
            $status
        );

        if (mysqli_stmt_execute($stmt)) {
            $newUserId = intval(mysqli_insert_id($conn));
            cvault_store($conn, $newUserId, $password);
            userManagementLog($conn, "CREATE_USER", $email, "Created " . userRoleLabel($role) . " account" . ($sc_tag !== "" ? " / " . $sc_tag : "") . " / user_id=" . $newUserId . ".");
            if ($is_system_admin && !empty($_POST["custom_module_access"])) {
                $levels = postedModuleLevels($moduleCatalog);
                if (ordesk_save_user_module_access($conn, $newUserId, $levels, $current_user_id, true, $role)) {
                    $granted = array_keys(array_filter($levels, function($level) { return $level !== "NONE"; }));
                    userManagementLog($conn, "SET_MODULE_ACCESS", $email, "Custom module access enabled: " . ($granted ? implode(", ", $granted) : "Support only") . ".");
                }
            }
            flash("success", "User added successfully.");
        } else {
            flash("error", "Failed to add user: " . mysqli_error($conn));
        }

        redirectSelf();
    }

    if ($action === "update_user") {
        $id = intval($_POST["user_id"] ?? 0);
        $existing = getUserById($conn, $id);

        if (!$existing) {
            flash("error", "User not found.");
            redirectSelf();
        }
        if (!$is_system_admin && strtoupper(trim((string)($existing["role"] ?? ""))) === "ADMIN") {
            flash("error", "System Admin accounts are protected.");
            redirectSelf();
        }

        $full_name = trim($_POST["full_name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));
        $role = $_POST["role"] ?? "";
        $department = $_POST["department"] ?? "";
        $branch = $_POST["branch"] ?? "";
        $sc_tag = $_POST["sc_tag"] ?? "";
        $status = $_POST["status"] ?? "ACTIVE";

        if (!$is_system_admin) {
            // Delegated User Control may maintain identity/contact details, but only System Admin
            // can change role, department, branch, SC tag, status, or module access.
            $role = (string)($existing["role"] ?? "");
            $department = (string)($existing["department"] ?? "");
            $branch = (string)($existing["branch"] ?? "");
            $sc_tag = (string)($existing["sc_tag"] ?? "");
            $status = (string)($existing["status"] ?? "ACTIVE");
        }

        if (!$is_system_admin && strtoupper(trim((string)$role)) === "ADMIN") {
            flash("error", "Only System Admin can assign the System Admin role.");
            redirectSelf();
        }

        $existingRole = strtoupper(trim((string)($existing["role"] ?? "")));
        $existingScTag = strtoupper(trim((string)($existing["sc_tag"] ?? "")));
        if ($existingRole === "STOCK_CONTROL" && strtoupper(trim((string)$role)) !== "STOCK_CONTROL") {
            flash("error", "Operational Stock Control accounts keep their SC identity for history. Deactivate this account and create a separate Reports Only account instead.");
            redirectSelf();
        }

        [$role, $department, $branch, $sc_tag] = normalizeUserFields($role, $department, $branch, $sc_tag);
        if ($department === 'MANPOWER PLANNING' && $role !== 'MANAGER') { flash('error', 'Manpower Planning (whole department) is for role Manager only.'); redirectSelf(); } // V2.967
        if ($department !== "" && !in_array($department, $departments, true) && $department !== strtoupper(trim((string)($existing["department"] ?? "")))) { flash("error", "Choose a department from the list."); redirectSelf(); } // legacy value kept only if unchanged
        if ($existingRole === "STOCK_CONTROL" && $existingScTag !== "" && $role === "STOCK_CONTROL") {
            $sc_tag = $existingScTag;
        } elseif ($role === "STOCK_CONTROL") {
            $sc_tag = userResolveScTag($conn, $role, $sc_tag, $id);
            if ($sc_tag === "__DUPLICATE__") {
                flash("error", "That SC tag is already assigned to another account.");
                redirectSelf();
            }
        }

        if ($full_name === "" || $email === "" || $role === "") {
            flash("error", "Full name, email, and role are required.");
            redirectSelf();
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash("error", "Please enter a valid email address.");
            redirectSelf();
        }

        if ($role === "RETAIL" && $branch === "") {
            flash("error", "Retail users must have a branch.");
            redirectSelf();
        }
        if ($role === "RETAIL" && !in_array($branch, $branches, true)) {
            flash("error", "Choose a valid branch.");
            redirectSelf();
        }

        if ($role === "STOCK_CONTROL" && $sc_tag === "") {
            flash("error", "Stock Control users must have an SC tag.");
            redirectSelf();
        }

        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($check, "si", $email, $id);
        mysqli_stmt_execute($check);
        $checkResult = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($checkResult) > 0) {
            flash("error", "Email is already used by another user.");
            redirectSelf();
        }

        $sql = "UPDATE users
                SET full_name = ?,
                    email = ?,
                    role = ?,
                    department = ?,
                    branch = ?,
                    sc_tag = ?,
                    status = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param(
            $stmt,
            "sssssssi",
            $full_name,
            $email,
            $role,
            $department,
            $branch,
            $sc_tag,
            $status,
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            userManagementLog($conn, "UPDATE_USER", $email, "Updated " . userRoleLabel($role) . " account" . ($sc_tag !== "" ? " / " . $sc_tag : "") . ".");
            if ($is_system_admin) {
                if (!empty($_POST["custom_module_access"])) {
                    $levels = postedModuleLevels($moduleCatalog);
                    // Restricted (old grid on screen) stays restricted until switch_to_extras. HR never is, and old picks must not follow an account into HR.
                    $oldGrid = $existingRole !== "HR" && strtoupper(trim((string)($existing["department"] ?? ""))) !== "HR" && ordesk_user_has_custom_module_access($id, $conn);
                    $toHr = $role === "HR" || strtoupper(trim((string)$department)) === "HR";
                    if ($oldGrid && $toHr) $levels = [];
                    $additive = !$oldGrid || $toHr || !empty($_POST["switch_to_extras"]);
                    if (ordesk_save_user_module_access($conn, $id, $levels, $current_user_id, $additive, $role)) {
                        $granted = array_keys(array_filter($levels, function($level) { return $level !== "NONE"; }));
                        userManagementLog($conn, "SET_MODULE_ACCESS", $email, "Custom module access updated: " . ($granted ? implode(", ", $granted) : "Support only") . ".");
                    }
                } else {
                    if (ordesk_clear_user_module_access($conn, $id)) {
                        userManagementLog($conn, "RESET_MODULE_ACCESS", $email, "Custom module access removed. Role/department defaults restored.");
                    }
                }
            }
            flash("success", "User updated successfully.");
        } else {
            flash("error", "Failed to update user: " . mysqli_error($conn));
        }

        redirectSelf();
    }

    if ($action === "reveal_password") {
        // System Admin / MIS TC-Manager only; refused if the view cannot be logged (fail closed). The password is shown once on the next page load, never stored in a flash.
        $id = intval($_POST["user_id"] ?? 0);
        $existing = getUserById($conn, $id);
        if (!cvault_can_view()) {
            ordesk_forbidden("Only System Admin or MIS can view stored passwords.");
        }
        if (!$existing) {
            flash("error", "User not found.");
            redirectSelf();
        }
        if (!cvault_can_view_target($existing["role"] ?? "")) {
            flash("error", "You can only view passwords of Staff accounts.");
            redirectSelf();
        }
        if (!$is_system_admin && strtoupper(trim((string)($existing["role"] ?? ""))) === "ADMIN") {
            flash("error", "System Admin accounts are protected.");
            redirectSelf();
        }
        $plain = cvault_reveal($conn, $id);
        if ($plain === null) {
            flash("error", "No password is stored for this user yet. Use Reset Password to set one.");
            redirectSelf();
        }
        if (!cvault_log_reveal($conn, $id, (string)($existing["email"] ?? ""))) {
            flash("error", "The password view could not be logged, so it was not shown.");
            redirectSelf();
        }
        $_SESSION["cvault_shown"] = [$id => $plain, "_t" => time()];
        redirectSelf();
    }

    if ($action === "reset_password") {
        $id = intval($_POST["user_id"] ?? 0);
        $new_password = trim($_POST["new_password"] ?? "");
        $existing = getUserById($conn, $id);

        if (!$existing) {
            flash("error", "User not found.");
            redirectSelf();
        }
        if (!$is_system_admin && strtoupper(trim((string)($existing["role"] ?? ""))) === "ADMIN") {
            flash("error", "System Admin accounts are protected.");
            redirectSelf();
        }

        [$passwordOk, $passwordError] = ordesk_validate_password_policy($new_password, $existing["email"] ?? "", $existing["full_name"] ?? "");
        if (!$passwordOk) {
            flash("error", $passwordError);
            redirectSelf();
        }

        $password_hash = password_hash($new_password, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $password_hash, $id);

        if (mysqli_stmt_execute($stmt)) {
            cvault_store($conn, $id, $new_password);
            flash("success", "Password reset successfully.");
        } else {
            flash("error", "Failed to reset password.");
        }

        redirectSelf();
    }

    if ($action === "toggle_status") {
        $id = intval($_POST["user_id"] ?? 0);

        if ($id === $current_user_id) {
            flash("error", "You cannot deactivate your own account.");
            redirectSelf();
        }

        $existing = getUserById($conn, $id);

        if (!$existing) {
            flash("error", "User not found.");
            redirectSelf();
        }
        if (!$is_system_admin && strtoupper(trim((string)($existing["role"] ?? ""))) === "ADMIN") {
            flash("error", "System Admin accounts are protected.");
            redirectSelf();
        }

        $new_status = ($existing["status"] === "ACTIVE") ? "INACTIVE" : "ACTIVE";

        $stmt = mysqli_prepare($conn, "UPDATE users SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $id);

        if (mysqli_stmt_execute($stmt)) {
            userManagementLog($conn, "CHANGE_USER_STATUS", (string)($existing["email"] ?? $id), "Account status changed to " . $new_status . ". Existing SC tags remain reserved for history.");
            flash("success", "User status changed to " . $new_status . ".");
        } else {
            flash("error", "Failed to change user status.");
        }

        redirectSelf();
    }
}

$success = getFlash("success");
$error = getFlash("error");

$auditLinkAccount = null;
$auditLinkReview = null;
if (isset($_GET[$adirLinkParam])) {
    try {
        $auditLinkAccount = aper_admin_target($conn, (int)$_GET[$adirLinkParam]);
        $review = $_SESSION['audit_admin_link_review'] ?? null;
        if (($_GET['review'] ?? '') === '1' && is_array($review)
            && (int)($review['admin_id'] ?? 0) === $current_user_id
            && ($review['directory'] ?? 'audit') === adir_profile()['key'] && (int)($review['account']['id'] ?? 0) === (int)$auditLinkAccount['id']
            && time() - (int)($review['created'] ?? 0) <= 600) {
            $auditLinkReview = $review;
        } else {
            unset($_SESSION['audit_admin_link_review']);
        }
    } catch (Throwable $e) {
        unset($_SESSION['audit_admin_link_review']);
        $error = $e instanceof mysqli_sql_exception ? 'Unable to read the Audit account.' : $e->getMessage();
    }
}

$search = trim($_GET["search"] ?? "");
$role_filter = trim($_GET["role_filter"] ?? "");
$status_filter = trim($_GET["status_filter"] ?? "");

$where = [];
$params = [];
$types = "";

if (!$is_system_admin) {
    $where[] = "role <> 'ADMIN'";
}

if ($search !== "") {
    $where[] = "(full_name LIKE ? OR email LIKE ? OR department LIKE ? OR branch LIKE ? OR sc_tag LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sssss";
}

if ($role_filter !== "") {
    $where[] = "role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

if ($status_filter !== "") {
    $where[] = "status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$sql = "SELECT * FROM users";

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$users = mysqli_stmt_get_result($stmt);

$total_users = mysqli_num_rows($users);

$active_users = countQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE status = 'ACTIVE'");
$retail_users = countQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'RETAIL'");
$stock_control_users = countQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'STOCK_CONTROL'");
$stock_control_viewers = countQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'STOCK_CONTROL_VIEWER'");

$accessReviewRows = [];
$accessReviewSummary = ["ready" => 0, "needs_review" => 0, "inactive" => 0, "local_email" => 0];
$accessResultSql = "SELECT * FROM users" . (!$is_system_admin ? " WHERE role <> 'ADMIN'" : "") . " ORDER BY role ASC, department ASC, branch ASC, full_name ASC";
$accessResult = mysqli_query($conn, $accessResultSql);

if ($accessResult) {
    while ($row = mysqli_fetch_assoc($accessResult)) {
        $warnings = accessReviewWarnings($row, $departments, $branches, $scTags);
        $modules = accessReviewModules($row);
        $status = strtoupper(trim($row["status"] ?? ""));
        $email = strtolower(trim($row["email"] ?? ""));

        if (count($warnings) === 0) {
            $accessReviewSummary["ready"]++;
        } else {
            $accessReviewSummary["needs_review"]++;
        }

        if ($status !== "ACTIVE") {
            $accessReviewSummary["inactive"]++;
        }

        if ($email !== "" && str_ends_with($email, "@monitoring.local")) {
            $accessReviewSummary["local_email"]++;
        }

        $row["_warnings"] = $warnings;
        $row["_modules"] = $modules;
        $accessReviewRows[] = $row;
    }
}
?>

<?php
$cvaultShown = [];
if (!empty($_SESSION["cvault_shown"]) && is_array($_SESSION["cvault_shown"])) {
    $cvaultShown = (time() - (int)($_SESSION["cvault_shown"]["_t"] ?? 0) <= 120) ? $_SESSION["cvault_shown"] : [];
    unset($_SESSION["cvault_shown"]);
    header("Cache-Control: no-store, no-cache, must-revalidate, private");
    header("Pragma: no-cache");
}
$cvaultCanView = cvault_can_view();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Users | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <!-- patch-v2.693 -->
    <meta name="ordesk-build" content="users V2.693">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; letter-spacing: 0; }
        body { margin: 0; background: linear-gradient(135deg, #f8fbff 0%, #eef4ff 100%); color: #0b2453; }
        .main { margin-left: 260px; padding: 30px; }
        .page-header { background: white; padding: 26px; border-radius: 18px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); margin-bottom: 22px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; border: 1px solid #dce7fa; }
        .page-header h1 { margin: 0; color: #244a95; font-size: 34px; }
        .page-header p { margin: 8px 0 0; color: #667085; font-weight: 700; line-height: 1.45; }
        .page-actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
        .btn { border: none; padding: 11px 16px; border-radius: 10px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font-size: 13px; min-height: 42px; }
        .btn-primary { background: linear-gradient(135deg, #2e5dbd, #244a95); color: white; }
        .btn-light { background: #eef2f7; color: #244a95; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-warning { background: #ffb020; color: #3c2500; }
        .btn-small { padding: 7px 8px; min-height: 34px; border-radius: 8px; font-size: 11px; white-space: nowrap; }
        .message { background: #e8f8ed; color: #147a32; padding: 12px; border-radius: 10px; margin-bottom: 18px; font-size: 14px; }
        .error { background: #ffe5e5; color: #b00020; padding: 12px; border-radius: 10px; margin-bottom: 18px; font-size: 14px; }
        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
        .summary-card { background: white; padding: 20px; border-radius: 16px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); border: 1px solid #dce7fa; }
        .summary-card h3 { margin: 0; font-size: 13px; color: #667085; font-weight: 900; }
        .summary-card p { margin: 10px 0 0; font-size: 30px; font-weight: bold; color: #244a95; }
        .card { background: white; padding: 22px; border-radius: 18px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); margin-bottom: 22px; border: 1px solid #dce7fa; }
        .card h2 { margin: 0 0 16px; color: #244a95; font-size: 20px; }
        .form-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
        .form-group label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 6px; color: #333; }
        #audit-directory-link .form-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        #audit-directory-link .form-group { min-width: 0; overflow-wrap: anywhere; }
        #audit-directory-link .actions-row .form-group { width: 360px; max-width: 100%; }
        @media (max-width: 1100px) { #audit-directory-link .form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 760px) { #audit-directory-link .form-grid { grid-template-columns: minmax(0, 1fr); } }
        input, select { width: 100%; padding: 10px 12px; border: 1px solid #d5d9e2; border-radius: 10px; outline: none; background: white; }
        input:focus, select:focus { border-color: #2e5dbd; }
        .actions-row { margin-top: 14px; display: flex; gap: 10px; flex-wrap: wrap; }
        .filter-row { display: grid; grid-template-columns: 1fr 220px 220px auto auto; gap: 10px; align-items: end; margin-bottom: 16px; }
        .section-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; margin-bottom: 16px; flex-wrap: wrap; }
        .section-head h2 { margin-bottom: 6px; }
        .section-head p { margin: 0; color: #667085; font-size: 13px; line-height: 1.4; font-weight: 700; }
        details.clean-details { padding: 0; overflow: hidden; }
        details.clean-details > summary { list-style: none; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 14px; padding: 20px 22px; }
        details.clean-details > summary::-webkit-details-marker { display: none; }
        details.clean-details > summary h2 { margin: 0 0 6px; }
        details.clean-details > summary p { margin: 0; color: #667085; font-size: 13px; line-height: 1.4; font-weight: 700; }
        details.clean-details > summary::after { content: "Open"; background: #edf3ff; color: #244a95; border: 1px solid #dce7fa; border-radius: 999px; padding: 8px 12px; font-size: 12px; font-weight: 900; white-space: nowrap; }
        details.clean-details[open] > summary::after { content: "Hide"; }
        .details-body { padding: 0 22px 22px; }
        table { width: 100%; border-collapse: collapse; overflow: hidden; border-radius: 14px; }
        th { background: #edf3ff; color: #244a95; text-align: left; padding: 13px; font-size: 12px; text-transform: uppercase; }
        td { padding: 13px; border-bottom: 1px solid #eef1f5; font-size: 14px; color: #333; vertical-align: top; }
        td small { display: block; margin-top: 4px; color: #667085; font-size: 12px; font-weight: 700; line-height: 1.35; }
        tr:hover { background: #f8fbff; }
        .pill { display: inline-block; padding: 6px 10px; border-radius: 999px; font-size: 12px; font-weight: bold; border: 1px solid transparent; }
        .pill-active { background: #e9fff0; color: #0f7a3b; border-color: #c9f5d7; }
        .pill-inactive { background: #ffe9e9; color: #9b1c1c; border-color: #ffd1d1; }
        .pill-role { background: #e9f1ff; color: #1f4ea8; border-color: #cfe0ff; }
        .table-actions { display: flex; gap: 5px; flex-wrap: nowrap; justify-content: flex-end; align-items: center; min-width: 0; white-space: nowrap; }
        .inline-form { display: inline; }
        .edit-box, .password-box { background: #f8fbff; border: 1px solid #e1e8f7; border-radius: 14px; padding: 14px; margin-top: 12px; display: none; }
        .edit-box.open, .password-box.open { display: block; }
        .empty { text-align: center; color: #777; padding: 24px; }
        .hint { color: #667085; font-size: 12px; margin-top: 8px; font-weight: 600; }
        .dept-account-note { background: #f8fbff; border: 1px solid #e1e8f7; border-radius: 14px; padding: 14px; color: #475467; font-size: 13px; font-weight: 600; margin-bottom: 14px; line-height: 1.45; }
        .account-table-wrap { overflow-x: hidden; border: 1px solid #edf2ff; border-radius: 14px; margin-top: 14px; }
        .account-table-wrap table { min-width: 0; table-layout: fixed; }
        .user-table-wrap { overflow-x: hidden; border: 1px solid #edf2ff; border-radius: 14px; }
        .user-table-wrap table { min-width: 0; table-layout: fixed; }
        .user-cell b { color: #0b2453; }
        .workspace-stack b { display: block; color: #0b2453; margin-bottom: 4px; }
        .workspace-stack span { display: inline-flex; margin: 2px 4px 2px 0; }
        .access-kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
        .access-kpi { border: 1px solid #e1e8f7; border-radius: 14px; padding: 14px; background: #f8fbff; }
        .access-kpi span { display: block; color: #667085; font-size: 12px; font-weight: 800; margin-bottom: 8px; }
        .access-kpi b { display: block; color: #244a95; font-size: 24px; }
        .access-table-wrap { overflow-x: hidden; border: 1px solid #edf2ff; border-radius: 14px; }
        .access-table-wrap table { min-width: 0; table-layout: fixed; }
        .access-modules { display: flex; flex-wrap: wrap; gap: 6px; max-width: 430px; }
        .access-note-list { display: flex; flex-wrap: wrap; gap: 6px; max-width: 360px; }
        .mini-pill { display: inline-flex; align-items: center; border-radius: 999px; padding: 6px 9px; font-size: 11px; font-weight: 800; border: 1px solid #dce7fa; background: #edf3ff; color: #244a95; white-space: nowrap; }
        .mini-pill.warn { background: #fff7e6; color: #92400e; border-color: #fde4ae; }
        .mini-pill.ok { background: #e8f8ed; color: #147a32; border-color: #bfe8ca; }
        .mini-pill.gray { background: #eef2f7; color: #475467; border-color: #d9e2ef; }
        .review-status { font-weight: 900; }
        .review-status.ok { color: #147a32; }
        .review-status.warn { color: #92400e; }
        @media (max-width: 1100px) { .summary-grid { grid-template-columns: repeat(2, 1fr); } .form-grid, .filter-row { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 760px) { .main { margin-left: 0; padding: 18px; } .summary-grid, .form-grid, .filter-row, .access-kpis { grid-template-columns: 1fr; } }
        @media (min-width: 1101px) and (max-width: 1600px) { .user-form .form-grid { grid-template-columns: repeat(3, 1fr); } } /* Department/Section names must not clip */
    .access-preview{margin-top:14px;padding:13px 15px;border:1px solid #d7e4f8;border-radius:12px;background:#f7faff;display:grid;gap:4px;color:#46617f;font-size:13px}.access-preview b{color:#173f7a}.access-preview span:empty{display:none}.summary-grid{grid-template-columns:repeat(auto-fit,minmax(160px,1fr))!important}.sc-tag-row{display:flex;gap:8px;align-items:center}.sc-tag-row select{flex:1;min-width:0}.sc-tag-row .btn{white-space:nowrap}.sc-help{display:block;margin-top:6px;color:#718096}.sc-tag-fixed{border:1px solid #d7e4f8;background:#f7faff;border-radius:10px;padding:10px 12px;display:grid;gap:3px}.sc-tag-fixed small{color:#718096}@media(max-width:700px){.sc-tag-row{align-items:stretch;flex-direction:column}}

        .user-table-wrap th:nth-child(1){width:20%}.user-table-wrap th:nth-child(2){width:17%}.user-table-wrap th:nth-child(3){width:19%}.user-table-wrap th:nth-child(4){width:10%}.user-table-wrap th:nth-child(5){width:12%}.user-table-wrap th:nth-child(6){width:22%}.user-table-wrap td,.access-table-wrap td,.account-table-wrap td{overflow-wrap:anywhere}.user-table-wrap .pill,.user-table-wrap .mini-pill{white-space:nowrap;max-width:100%;overflow:hidden;text-overflow:ellipsis}.access-table-wrap .access-modules,.access-table-wrap .access-note-list{max-width:none}.access-table-wrap td{font-size:12px}.account-table-wrap td{font-size:12px}

.module-access-restricted{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;margin:0 0 12px;padding:12px 14px;border:1px solid #f0d9a8;border-radius:12px;background:#fff9ec}.module-access-restricted span{font-weight:800;color:#8a5a00}.module-access-restricted p{flex-basis:100%;margin:0;font-size:13px;color:#4a5568}.module-access-restricted b{color:#a52a2a}
        .module-access-box{margin-top:14px;border:1px solid #d9e5f7;border-radius:14px;background:#fbfdff;padding:15px}.module-access-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}.module-access-head h3{margin:0;color:#173f7a;font-size:15px}.module-access-head p{margin:5px 0 0;color:#667085;font-size:12px;font-weight:600;line-height:1.4}.module-access-toggle{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:900;color:#244a95}.module-access-toggle input{width:auto}.module-access-grid{margin-top:12px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.module-access-item{border:1px solid #e2e8f2;border-radius:11px;padding:10px;background:#fff}.module-access-item b{display:block;font-size:12px;color:#253b61;margin-bottom:6px}.module-access-item select{padding:8px 9px;font-size:12px}.module-access-item.always{background:#f2fff6;border-color:#caead4}.module-access-item.always span{font-size:11px;color:#147a32;font-weight:800}.module-access-grid.is-disabled{opacity:.5;pointer-events:none}.module-access-grid.is-extras.is-disabled{opacity:1;pointer-events:auto}.is-extras.is-disabled .module-access-item:not(.always):not(.is-def){opacity:.5;pointer-events:none}.module-access-item[hidden]{display:none}.module-access-item span{font-size:11px;color:#147a32;font-weight:800}.module-access-item span:empty{display:none}.module-access-item.is-def{background:#f2fff6;border-color:#caead4;order:-1}.module-access-item.is-def select,.module-access-item.is-def .os-select{display:none}.is-extras .module-access-item.always{order:-2}.module-access-item.is-picked{border-color:#244a95;background:#eef3fd}.protected-note{display:inline-flex;padding:7px 10px;border-radius:9px;background:#eef2f7;color:#667085;font-size:11px;font-weight:800}@media(max-width:900px){.module-access-grid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.module-access-grid{grid-template-columns:1fr}}
    </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="main">
    <div class="page-header">
        <div>
            <h1>User Management</h1>
            <p>Manage accounts and module access from one workspace. System Admin can assign View or Manage access without editing source code.</p>
        </div>
        <div class="page-actions">
            <?php if ($is_system_admin): ?><a href="admin_users_control.php" class="btn btn-light">User Control Center</a><?php endif; ?>
            <?php if ($is_system_admin): ?><a href="#add-user" class="btn btn-primary">Add User</a><?php endif; ?>
            <a href="#user-list" class="btn btn-light">User List</a>
            <a href="dashboard.php" class="btn btn-light">Back to Home</a>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="message"><?php echo h($success); ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <?php if ($auditLinkAccount): ?>
        <?php echo aper_admin_link_form($auditLinkAccount, $auditLinkReview); ?>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-card"><h3>Filtered Users</h3><p><?php echo intval($total_users); ?></p></div>
        <div class="summary-card"><h3>Active Users</h3><p><?php echo intval($active_users); ?></p></div>
        <div class="summary-card"><h3>Retail Users</h3><p><?php echo intval($retail_users); ?></p></div>
        <div class="summary-card"><h3>Stock Control</h3><p><?php echo intval($stock_control_users); ?></p></div>
        <div class="summary-card"><h3>Reports Only</h3><p><?php echo intval($stock_control_viewers); ?></p></div>
    </div>

    <details class="card clean-details">
        <summary>
            <div>
                <h2>Access Review</h2>
                <p>Optional pre-live checker for role, department, branch, SC tag, and module access.</p>
            </div>
        </summary>

        <div class="details-body">
            <div class="access-kpis">
                <div class="access-kpi"><span>Ready Accounts</span><b><?php echo intval($accessReviewSummary["ready"]); ?></b></div>
                <div class="access-kpi"><span>Needs Review</span><b><?php echo intval($accessReviewSummary["needs_review"]); ?></b></div>
                <div class="access-kpi"><span>Inactive Users</span><b><?php echo intval($accessReviewSummary["inactive"]); ?></b></div>
                <div class="access-kpi"><span>Local Emails</span><b><?php echo intval($accessReviewSummary["local_email"]); ?></b></div>
            </div>

            <div class="access-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Workspace</th>
                        <th>Expected Access</th>
                        <th>Status</th>
                        <th>Review Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($accessReviewRows) > 0): ?>
                        <?php foreach ($accessReviewRows as $reviewUser): ?>
                            <?php
                                $reviewRole = strtoupper(trim($reviewUser["role"] ?? ""));
                                $reviewDepartment = strtoupper(trim($reviewUser["department"] ?? ""));
                                $reviewBranch = strtoupper(trim($reviewUser["branch"] ?? ""));
                                $reviewScTag = strtoupper(trim($reviewUser["sc_tag"] ?? ""));
                                $reviewWarnings = $reviewUser["_warnings"] ?? [];
                                $reviewModules = $reviewUser["_modules"] ?? [];
                                $workspaceText = $reviewDepartment ?: "-";

                                if ($reviewRole === "RETAIL") {
                                    $workspaceText = $reviewBranch !== "" ? $reviewBranch . " Branch" : "Branch missing";
                                } elseif ($reviewRole === "STOCK_CONTROL") {
                                    $workspaceText = "Stock Management" . ($reviewScTag !== "" ? " / " . $reviewScTag : "");
                                } elseif ($reviewRole === "STOCK_CONTROL_VIEWER") {
                                    $workspaceText = "Stock Management / Reports Only";
                                } elseif ($reviewRole === "ADMIN") {
                                    $workspaceText = "Full Access";
                                }
                            ?>
                            <tr>
                                <td>
                                    <b><?php echo h($reviewUser["full_name"] ?? "-"); ?></b><br>
                                    <small><?php echo h($reviewUser["email"] ?? "-"); ?></small>
                                </td>
                                <td><span class="pill pill-role"><?php echo h($reviewRole ? userRoleLabel($reviewRole) : "-"); ?></span></td>
                                <td><?php echo h($workspaceText); ?></td>
                                <td>
                                    <div class="access-modules">
                                        <?php foreach ($reviewModules as $module): ?>
                                            <span class="mini-pill"><?php echo h($module); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if (count($reviewWarnings) === 0): ?>
                                        <span class="review-status ok">Ready</span>
                                    <?php else: ?>
                                        <span class="review-status warn">Review</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="access-note-list">
                                        <?php if (count($reviewWarnings) === 0): ?>
                                            <span class="mini-pill ok">No issue found</span>
                                        <?php else: ?>
                                            <?php foreach ($reviewWarnings as $warning): ?>
                                                <span class="mini-pill warn"><?php echo h($warning); ?></span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="empty">No users found for access review.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>

            <p class="hint">
                Tip: Local/demo emails are useful for XAMPP testing, but replace them with real company emails before production rollout.
            </p>
        </div>
    </details>

    <?php if ($is_system_admin): ?>
    <details class="card clean-details">
        <summary>
            <div>
                <h2>Advanced Setup Tools</h2>
                <p>Local helper for creating missing department accounts. Keep closed unless you are preparing test accounts.</p>
            </div>
        </summary>

        <div class="details-body">
            <?php if ($allowDepartmentSeedAccounts): ?>
            <div class="dept-account-note">
                Local setup helper only. This creates missing demo department accounts, skips existing emails, and generates hidden temporary passwords.
                Use Reset Password before handing any account to a real user.
            </div>

            <form method="POST" onsubmit="return confirm('Create missing standard department accounts? Existing accounts will be skipped.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create_department_accounts">
                <button type="submit" class="btn btn-primary">Create Missing Department Accounts</button>
            </form>

            <div class="account-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Password Setup</th>
                            <th>Role</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($departmentDefaultAccounts as $account): ?>
                            <tr>
                                <td><b><?php echo h($account["department"]); ?></b></td>
                                <td><?php echo h($account["full_name"]); ?></td>
                                <td><?php echo h($account["email"]); ?></td>
                                <td><span class="pill">Generated on create</span></td>
                                <td><span class="pill pill-role"><?php echo h($account["role"]); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="hint">
                Department users will have no branch and no SC tag. Their future dashboard will depend on their department.
            </p>
        <?php else: ?>
            <div class="dept-account-note">
                Disabled in production/live mode. Create real users manually, assign the correct department/role, and use Reset Password for secure onboarding.
            </div>
            <?php endif; ?>
        </div>
    </details>
    <?php endif; ?>

    <?php if ($is_system_admin): ?>
    <details class="card clean-details" id="add-user">
        <summary>
            <div>
                <h2>Add New User</h2>
                <p>Create a real account manually. Role selection will automatically show only the needed branch or SC tag field.</p>
            </div>
        </summary>

        <form method="POST" class="user-form details-body">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add_user">

            <div class="form-grid">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" placeholder="Example: OFAR Retail User" required>
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" placeholder="user@email.com" required>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="text" name="password" placeholder="<?php echo h(ordesk_password_policy_text()); ?>" required>
                </div>

                <div class="form-group">
                    <label>Role</label>
                    <select name="role" class="role-select" required>
                        <option value="">Select Role</option>
                        <?php foreach ($assignableRoles as $r): ?>
                            <option value="<?php echo h($r); ?>"><?php echo h(userRoleLabel($r)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group department-field">
                    <label>Department</label>
                    <select name="department" class="department-select">
                        <option value="">Select Department</option>
                        <?php echo departmentOptionsHtml($departmentGroups); ?>
                    </select>
                </div>

                <div class="form-group branch-field">
                    <label>Company</label>
                    <select data-branch-company aria-label="Company"><option value="">All</option><option value="SW">SW</option><option value="OCAMPOS">Ocampos</option></select>
                    <label>Area</label>
                    <select data-branch-area aria-label="Area"><option value="">All</option><?php foreach (array_keys(inv_branch_map()) as $a): if ($a !== "OCAMPOS"): ?><option value="<?php echo h($a); ?>"><?php echo h($a); ?></option><?php endif; endforeach; ?></select>
                    <label>Branch</label>
                    <select name="branch">
                        <option value="">Select Branch</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo h($b); ?>" data-company="<?php echo h(inv_branch_company($b)); ?>" data-area="<?php echo h(inv_branch_area($b)); ?>"><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group sc-field">
                    <label>SC Tag</label>
                    <div class="sc-tag-row">
                        <select name="sc_tag">
                            <option value="">Select SC Tag</option>
                            <?php foreach ($scTags as $s): ?>
                                <option value="<?php echo h($s); ?>"><?php echo h($s); ?></option>
                            <?php endforeach; ?>
                            <option value="__NEXT__">New: <?php echo h($nextScTag); ?></option>
                        </select>
                        <button type="button" class="btn btn-light btn-small create-next-sc" data-next-sc="<?php echo h($nextScTag); ?>">+ Add New SC Tag</button>
                    </div>
                    <small class="sc-help">Existing tags stay reserved. New operational users can create the next tag automatically.</small>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="ACTIVE">ACTIVE</option>
                        <option value="INACTIVE">INACTIVE</option>
                    </select>
                </div>
            </div>

            <div class="access-preview" data-access-preview>
                <b>Access Preview</b>
                <span data-preview-department>Choose a role to preview access.</span>
                <span data-preview-access></span>
                <span data-preview-tag></span>
                <span data-preview-default></span>
                <span data-preview-added></span>
            </div>
            <?php if ($is_system_admin): ?>
            <div class="module-access-box" data-module-access-box>
                <div class="module-access-head">
                    <div><h3>Module Access</h3><p>The default modules of the role always stay. Turn on Custom Access to add modules for this user only.</p></div>
                    <label class="module-access-toggle"><input type="checkbox" name="custom_module_access" value="1" data-custom-access-toggle> Custom Access</label>
                </div>
                <div class="module-access-grid is-extras is-disabled" data-module-access-grid>
                    <?php echo extraModuleGridHtml($moduleCatalog); ?>
                </div>
            </div>
            <?php endif; ?>
            <p class="hint">Operational workflow approvals still follow the user role. Custom access controls which modules appear and whether custom users can submit changes.</p>

            <div class="actions-row">
                <button type="submit" class="btn btn-primary">Add User</button>
            </div>
        </form>
    </details>
    <?php endif; ?>

    <div class="card" id="user-list">
        <div class="section-head">
            <div>
                <h2>User List</h2>
                <p>Main account list. Edit, reset password, or activate/deactivate users here.</p>
            </div>
            <span class="pill pill-role"><?php echo intval($total_users); ?> visible</span>
        </div>

        <form method="GET" class="filter-row">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="search" placeholder="Search name, email, department, branch..." value="<?php echo h($search); ?>">
            </div>

            <div class="form-group">
                <label>Role</label>
                <select name="role_filter">
                    <option value="">All Roles</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?php echo h($r); ?>" <?php echo $role_filter === $r ? "selected" : ""; ?>><?php echo h(userRoleLabel($r)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Status</label>
                <select name="status_filter">
                    <option value="">All Status</option>
                    <option value="ACTIVE" <?php echo $status_filter === "ACTIVE" ? "selected" : ""; ?>>ACTIVE</option>
                    <option value="INACTIVE" <?php echo $status_filter === "INACTIVE" ? "selected" : ""; ?>>INACTIVE</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <a href="users.php" class="btn btn-light">Clear</a>
        </form>

        <div class="user-table-wrap">
        <table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Workspace</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if (mysqli_num_rows($users) > 0): ?>
                    <?php while ($u = mysqli_fetch_assoc($users)): ?>
                        <?php
                            $userDepartment = trim((string)($u["department"] ?? ""));
                            $userBranch = trim((string)($u["branch"] ?? ""));
                            $userScTag = trim((string)($u["sc_tag"] ?? ""));
                            // Restricted = old style (saved rows replace the role menu). Otherwise saved rows are extras. Old rows on HR accounts do nothing.
                            $userModuleRows = $is_system_admin && function_exists("ordesk_user_module_access_rows") ? ordesk_user_module_access_rows(intval($u["id"]), $conn) : [];
                            $userRestricted = in_array("NONE", $userModuleRows, true);
                            if ($userRestricted && (strtoupper($userDepartment) === "HR" || strtoupper((string)($u["role"] ?? "")) === "HR")) { $userModuleRows = []; $userRestricted = false; }
                            $userHasCustomAccess = (bool)$userModuleRows;
                            $targetIsAdmin = strtoupper(trim((string)($u["role"] ?? ""))) === "ADMIN";
                            $canEditTarget = $can_manage_users && ($is_system_admin || !$targetIsAdmin);
                        ?>
                        <tr>
                            <td class="user-cell">
                                <b><?php echo h($u["full_name"]); ?></b>
                                <small><?php echo h($u["email"]); ?></small>
                            </td>
                            <td><span class="pill pill-role"><?php echo h(userRoleLabel($u["role"])); ?></span></td>
                            <td class="workspace-stack">
                                <b><?php echo h($userDepartment !== "" ? $userDepartment : "-"); ?></b>
                                <?php if ($userBranch !== ""): ?>
                                    <span class="mini-pill"><?php echo h($userBranch); ?> Branch</span>
                                <?php endif; ?>
                                <?php if ($userScTag !== ""): ?>
                                    <span class="mini-pill"><?php echo h($userScTag); ?></span>
                                <?php endif; ?>
                                <?php if ($userHasCustomAccess): ?>
                                    <span class="mini-pill ok">Custom Access</span>
                                <?php endif; ?>
                                <?php if ($userBranch === "" && $userScTag === ""): ?>
                                    <small>Office account</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="pill <?php echo $u["status"] === "ACTIVE" ? "pill-active" : "pill-inactive"; ?>">
                                    <?php echo h($u["status"]); ?>
                                </span>
                            </td>
                            <td><?php echo h($u["created_at"]); ?></td>
                            <td>
                                <div class="table-actions">
                                    <?php if ($canEditTarget): ?>
                                    <button type="button" class="btn btn-light btn-small toggle-edit">Edit</button>
                                    <button type="button" class="btn btn-warning btn-small toggle-password">Reset Password</button>

                                    <?php if (intval($u["id"]) !== $current_user_id): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Change user status?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?php echo intval($u["id"]); ?>">
                                            <button type="submit" class="btn btn-danger btn-small">
                                                <?php echo $u["status"] === "ACTIVE" ? "Deactivate" : "Activate"; ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php else: ?><span class="protected-note"><?php echo $targetIsAdmin ? "Protected Admin" : "View Only"; ?></span><?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <tr>
                            <td colspan="6">
                                <div class="edit-box">
                                    <form method="POST" class="user-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="update_user">
                                        <input type="hidden" name="user_id" value="<?php echo intval($u["id"]); ?>">

                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Full Name</label>
                                                <input type="text" name="full_name" value="<?php echo h($u["full_name"]); ?>" required>
                                            </div>

                                            <div class="form-group">
                                                <label>Email</label>
                                                <input type="email" name="email" value="<?php echo h($u["email"]); ?>" required>
                                            </div>

                                            <div class="form-group">
                                                <label>Role</label>
                                                <select name="role" class="role-select" required <?php echo !$is_system_admin ? "disabled" : ""; ?>>
                                                    <?php foreach ($assignableRoles as $r): ?>
                                                        <option value="<?php echo h($r); ?>" <?php echo $u["role"] === $r ? "selected" : ""; ?>>
                                                            <?php echo h(userRoleLabel($r)); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>

                                            <div class="form-group department-field">
                                                <label>Department</label>
                                                <select name="department" class="department-select" <?php echo !$is_system_admin ? "disabled" : ""; ?>>
                                                    <option value="">Select Department</option>
                                                    <?php echo departmentOptionsHtml($departmentGroups, (string)$u["department"]); ?>
                                                </select>
                                            </div>

                                            <div class="form-group branch-field">
                                                <label>Company</label>
                                                <select data-branch-company aria-label="Company" <?php echo !$is_system_admin ? "disabled" : ""; ?>><option value="">All</option><option value="SW">SW</option><option value="OCAMPOS">Ocampos</option></select>
                                                <label>Area</label>
                                                <select data-branch-area aria-label="Area" <?php echo !$is_system_admin ? "disabled" : ""; ?>><option value="">All</option><?php foreach (array_keys(inv_branch_map()) as $a): if ($a !== "OCAMPOS"): ?><option value="<?php echo h($a); ?>"><?php echo h($a); ?></option><?php endif; endforeach; ?></select>
                                                <label>Branch</label>
                                                <select name="branch" <?php echo !$is_system_admin ? "disabled" : ""; ?>>
                                                    <option value="">Select Branch</option>
                                                    <?php foreach ($branches as $b): ?>
                                                        <option value="<?php echo h($b); ?>" data-company="<?php echo h(inv_branch_company($b)); ?>" data-area="<?php echo h(inv_branch_area($b)); ?>" <?php echo (function_exists("ordesk_normalize_branch_code") ? ordesk_normalize_branch_code($u["branch"] ?? "") : strtoupper(trim($u["branch"] ?? ""))) === $b ? "selected" : ""; ?>>
                                                            <?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>

                                            <div class="form-group sc-field">
                                                <label>SC Tag</label>
                                                <?php if (strtoupper((string)$u["role"]) === "STOCK_CONTROL" && trim((string)$u["sc_tag"]) !== ""): ?>
                                                    <input type="hidden" name="sc_tag" value="<?php echo h($u["sc_tag"]); ?>">
                                                    <div class="sc-tag-fixed"><b><?php echo h($u["sc_tag"]); ?></b><small>Reserved for this operational account. Deactivate instead of reusing the tag.</small></div>
                                                <?php else: ?>
                                                    <div class="sc-tag-row">
                                                        <select name="sc_tag" <?php echo !$is_system_admin ? "disabled" : ""; ?>>
                                                            <option value="">Select SC Tag</option>
                                                            <?php foreach ($scTags as $s): ?>
                                                                <option value="<?php echo h($s); ?>" <?php echo $u["sc_tag"] === $s ? "selected" : ""; ?>><?php echo h($s); ?></option>
                                                            <?php endforeach; ?>
                                                            <option value="__NEXT__">New: <?php echo h($nextScTag); ?></option>
                                                        </select>
                                                        <button type="button" class="btn btn-light btn-small create-next-sc" data-next-sc="<?php echo h($nextScTag); ?>">+ Add New SC Tag</button>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="form-group">
                                                <label>Status</label>
                                                <select name="status" <?php echo !$is_system_admin ? "disabled" : ""; ?>>
                                                    <option value="ACTIVE" <?php echo $u["status"] === "ACTIVE" ? "selected" : ""; ?>>ACTIVE</option>
                                                    <option value="INACTIVE" <?php echo $u["status"] === "INACTIVE" ? "selected" : ""; ?>>INACTIVE</option>
                                                </select>
                                            </div>
                                        </div>

                                        <?php if (!$is_system_admin): ?>
                                        <div class="dept-account-note">Role, department, branch, SC tag, status, and module access are locked to System Admin. You can update the user's name/email, reset password, or activate/deactivate the account.</div>
                                        <?php endif; ?>
                                        <div class="access-preview" data-access-preview>
                                            <b>Access Preview</b><span data-preview-department></span><span data-preview-access></span><span data-preview-tag></span><span data-preview-default></span><span data-preview-added></span>
                                        </div>
                                        <?php if ($is_system_admin && !$targetIsAdmin): ?>
                                        <div class="module-access-box" data-module-access-box>
                                            <div class="module-access-head">
                                                <div><h3>Module Access</h3><p><?php echo $userRestricted ? "Custom access sets exactly the modules picked below. The user's own section calendar is always included. Turn it off to restore role defaults." : "The default modules of the role always stay. Turn on Custom Access to add modules for this user only."; ?></p></div>
                                                <label class="module-access-toggle"><input type="checkbox" name="custom_module_access" value="1" data-custom-access-toggle <?php echo $userHasCustomAccess ? "checked" : ""; ?>> Custom Access</label>
                                            </div>
                                            <?php if ($userRestricted):
                                                // Picks that a switch would drop: not grantable as extras and not part of the role. Shown before Save so nothing is lost silently.
                                                $roleHas = ordesk_role_default_modules($u["role"] ?? "", $userDepartment, $u["branch"] ?? "", $u["email"] ?? "");
                                                $dropped = [];
                                                foreach ($configurableModules as $k => $meta) if (($userModuleRows[$k] ?? "NONE") !== "NONE" && !ordesk_module_grantable($k) && !in_array($k, $roleHas, true)) $dropped[] = $meta["label"] ?? $k; ?>
                                            <div class="module-access-restricted">
                                                <span>Restricted menu</span>
                                                <label class="module-access-toggle"><input type="checkbox" name="switch_to_extras" value="1"> Switch to extra modules</label>
                                                <p>Gives back every default module of the role and keeps the picked modules as added modules. Applies on Save.<?php if ($dropped): ?> <b>Will be removed: <?php echo h(implode(", ", $dropped)); ?>.</b><?php endif; ?></p>
                                            </div>
                                            <?php endif; ?>
                                            <div class="module-access-grid <?php echo $userRestricted ? "" : "is-extras"; ?> <?php echo $userHasCustomAccess ? "" : "is-disabled"; ?>" data-module-access-grid>
                                                <?php if (!$userRestricted): echo extraModuleGridHtml($moduleCatalog, $userModuleRows); else: ?>
                                                <?php foreach ($configurableModules as $moduleKey => $moduleMeta): $savedLevel = strtoupper((string)($userModuleRows[$moduleKey] ?? "NONE")); ?>
                                                <div class="module-access-item">
                                                    <b><?php echo h($moduleMeta["label"] ?? $moduleKey); ?></b>
                                                    <select name="module_access[<?php echo h($moduleKey); ?>]">
                                                        <option value="NONE" <?php echo $savedLevel === "NONE" ? "selected" : ""; ?>>No Access</option>
                                                        <option value="VIEW" <?php echo $savedLevel === "VIEW" ? "selected" : ""; ?>>View Only</option>
                                                        <option value="MANAGE" <?php echo $savedLevel === "MANAGE" ? "selected" : ""; ?>>Manage</option>
                                                    </select>
                                                </div>
                                                <?php endforeach; ?>
                                                <div class="module-access-item always"><b>System Support</b><span>Always available to signed-in users</span></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <div class="actions-row">
                                            <button type="submit" class="btn btn-primary">Save Changes</button>
                                            <?php if ($canPrivilegedAuditLink && aper_admin_target_allowed($u, 'AUDIT')): ?>
                                                <a class="btn btn-light" href="users.php?audit_link_user=<?php echo (int)$u['id']; ?>#audit-directory-link">Link Audit Directory</a>
                                            <?php endif; ?>
                                            <?php if ($canPrivilegedAuditLink && aper_admin_target_allowed($u, ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'])): ?>
                                                <a class="btn btn-light" href="users.php?mis_link_user=<?php echo (int)$u['id']; ?>#audit-directory-link">Link MIS Directory</a>
                                            <?php endif; ?>
                                            <?php if ($canPrivilegedAuditLink && aper_admin_target_allowed($u, 'ADMIN OFFICE')): ?>
                                                <a class="btn btn-light" href="users.php?ao_link_user=<?php echo (int)$u['id']; ?>#audit-directory-link">Link Admin Section Directory</a>
                                            <?php endif; ?>
                                        </div>
                                    </form>
                                </div>

                                <div class="password-box">
                                    <form method="POST">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="user_id" value="<?php echo intval($u["id"]); ?>">

                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>New Password for <?php echo h($u["full_name"]); ?></label>
                                                <input type="text" name="new_password" placeholder="<?php echo h(ordesk_password_policy_text()); ?>" required>
                                            </div>
                                        </div>

                                        <div class="actions-row">
                                            <button type="submit" class="btn btn-warning">Reset Password</button>
                                        </div>
                                    </form>
                                    <?php if ($cvaultCanView && $can_manage_users && cvault_can_view_target($u["role"] ?? "")): ?>
                                    <form method="POST" autocomplete="off">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="reveal_password">
                                        <input type="hidden" name="user_id" value="<?php echo intval($u["id"]); ?>">
                                        <div class="actions-row">
                                            <?php if (isset($cvaultShown[intval($u["id"])])): ?>
                                                <span>Current password: <code><?php echo h($cvaultShown[intval($u["id"])]); ?></code> (shown once, this view is logged)</span>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-light">Show current password</button>
                                            <?php endif; ?>
                                        </div>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty">No users found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<script>
const DEPT_GROUPS = <?php echo json_encode($departmentGroups); ?>;
const ROLE_DEFAULTS = <?php echo json_encode((object)$roleDefaults); ?>;
// Inventory v1: Company/Area only filter the Branch options; only "branch" is posted (server re-checks it).
document.addEventListener("change", function (e) {
    if (!e.target.matches("[data-branch-company], [data-branch-area]")) return;
    const box = e.target.closest(".branch-field");
    const co = box.querySelector("[data-branch-company]").value;
    const areaSel = box.querySelector("[data-branch-area]");
    if (co !== "SW") areaSel.value = "";
    areaSel.disabled = co !== "SW";
    const sel = box.querySelector("select[name=branch]");
    sel.querySelectorAll("option[value]:not([value=''])").forEach(function (o) {
        const show = (!co || o.dataset.company === co) && (!areaSel.value || o.dataset.area === areaSel.value);
        o.hidden = !show;
        if (!show && o.selected) sel.value = "";
    });
});
const FORCED_DEPT = {RETAIL: "RETAIL", CEO: "EXECUTIVE", STOCK_CONTROL: "STOCK MANAGEMENT", STOCK_CONTROL_VIEWER: "STOCK MANAGEMENT", HR: "HR"};

function deptGroupOf(value) {
    return Object.keys(DEPT_GROUPS).find(function(g) { return DEPT_GROUPS[g].indexOf(value) !== -1; }) || "";
}

/* Department (group) -> Section (real department value). Manager of Manpower Planning = whole department only; TC/Staff pick a section under it. */
function setupDeptPicker(form) {
    if (form._dp) return form._dp;
    const field = form.querySelector(".department-field");
    const sel = form.querySelector(".department-select");
    if (!field || !sel) return null;
    const groupSel = document.createElement("select");
    groupSel.disabled = sel.disabled;
    const blank = document.createElement("option");
    blank.value = ""; blank.textContent = "Select Department";
    groupSel.appendChild(blank);
    Object.keys(DEPT_GROUPS).forEach(function(g) {
        const o = document.createElement("option");
        o.value = g; o.textContent = g;
        groupSel.appendChild(o);
    });
    const groupField = document.createElement("div");
    groupField.className = "form-group";
    const label = document.createElement("label");
    label.textContent = "Department";
    groupField.appendChild(label);
    groupField.appendChild(groupSel);
    field.parentNode.insertBefore(groupField, field);
    const secLabel = field.querySelector("label");
    if (secLabel) secLabel.textContent = "Section";
    groupSel.value = deptGroupOf(sel.value);
    groupSel.addEventListener("change", function() { updateUserFormVisibility(form); });
    form._dp = {field: field, sel: sel, groupSel: groupSel, groupField: groupField};
    return form._dp;
}

function renderSection(dp, role, all) {
    const group = dp.groupSel.value;
    let items = DEPT_GROUPS[group] || [];
    if (!all && group === "MANPOWER PLANNING" && role) items = role === "MANAGER" ? items.slice(0, 1) : items.slice(1);
    const cur = dp.sel.value;
    dp.sel.innerHTML = "";
    const blank = document.createElement("option");
    blank.value = ""; blank.textContent = "Select Section";
    dp.sel.appendChild(blank);
    items.forEach(function(d) {
        const o = document.createElement("option");
        o.value = d; o.textContent = {"STOCK MANAGEMENT": "OCAMPOS STOCK MANAGEMENT", "PRODUCTION": "PRODUCTION OCAMPOS"}[d] || d; // display only (LOG/LGT names); stored value unchanged
        dp.sel.appendChild(o);
    });
    // Inventory Management starts on the department itself, so a skipped Section never saves a blank department.
    dp.sel.value = items.indexOf(cur) !== -1 ? cur : (items.length === 1 || group === "INVENTORY MANAGEMENT" ? items[0] : "");
    dp.field.style.display = items.length > 1 ? "" : "none";
}

function updateUserFormVisibility(form) {
    const roleSelect = form.querySelector(".role-select");
    const dp = setupDeptPicker(form);
    const departmentSelect = dp ? dp.sel : null;
    const branchField = form.querySelector(".branch-field");
    const branchSelect = branchField ? branchField.querySelector("select") : null;
    const scField = form.querySelector(".sc-field");
    const scSelect = scField ? scField.querySelector("select") : null;

    if (!roleSelect) return;

    const role = roleSelect.value;

    const forced = FORCED_DEPT[role];
    if (branchField) branchField.style.display = "none";
    if (scField) scField.style.display = "none";

    if (dp) {
        if (forced) {
            dp.groupSel.value = deptGroupOf(forced);
            renderSection(dp, role, true);
            departmentSelect.value = forced;
            const stock = forced === "STOCK MANAGEMENT"; // show Department + Section (read-only) for Stock roles
            dp.groupField.style.display = stock ? "" : "none";
            dp.field.style.display = stock ? "" : "none";
            dp.groupSel.style.pointerEvents = dp.sel.style.pointerEvents = stock ? "none" : "";
        } else {
            dp.groupSel.style.pointerEvents = dp.sel.style.pointerEvents = "";
            dp.groupField.style.display = "";
            renderSection(dp, role, false);
        }
    }

    if (role === "RETAIL") {
        if (branchField) branchField.style.display = "";
        if (scSelect) scSelect.value = "";
    } else if (role === "CEO") {
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    } else if (role === "STOCK_CONTROL") {
        if (scField) scField.style.display = "";
        if (branchSelect) branchSelect.value = "";
    } else if (role === "STOCK_CONTROL_VIEWER") {
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    } else {
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    }

    const preview = form.querySelector("[data-access-preview]");
    if (preview) {
        const dep = preview.querySelector("[data-preview-department]");
        const access = preview.querySelector("[data-preview-access]");
        const tag = preview.querySelector("[data-preview-tag]");
        if (role === "CEO") {
            dep.textContent = "Workspace: CEO / Executive";
            access.textContent = "Access: Home, Notifications, System Support, and Profile only for now";
            tag.textContent = "Approval modules will be added separately.";
        } else if (role === "HR") {
            dep.textContent = "Department: HR";
            access.textContent = "Access: LGT Approval, LOG Approval, Admin Tickets, MIS Ticketing";
            tag.textContent = "";
        } else if (role === "STOCK_CONTROL_VIEWER") {
            dep.textContent = "Department: Inventory Management";
            access.textContent = "Access: Jobs Reports only • Read only • CSV / Excel / Print allowed";
            tag.textContent = "SC Tag: None";
        } else if (role === "STOCK_CONTROL") {
            dep.textContent = "Department: Inventory Management";
            access.textContent = "Access: Operational Stock Control + Jobs Reports";
            tag.textContent = "SC Tag: " + (scSelect && scSelect.value ? (scSelect.value === "__NEXT__" ? "Next new tag" : scSelect.value) : "Select a unique tag");
        } else if (role === "RETAIL") {
            dep.textContent = "Access: Branch workspace";
            const branchValue = (form.querySelector('select[name="branch"]') || {}).value;
            access.textContent = branchValue ? "Branch: " + branchValue : "Select a branch";
            tag.textContent = "";
        } else if (role) {
            dep.textContent = "Department: " + (departmentSelect && departmentSelect.value ? departmentSelect.selectedOptions[0].textContent : "Select department");
            access.textContent = "Access follows the selected department and role.";
            tag.textContent = "";
        } else {
            dep.textContent = "Choose a role to preview access.";
            access.textContent = "";
            tag.textContent = "";
        }
    }
    updateExtraModules(form, role);
}

/* Tiles and Default/Added preview lines for "role defaults + extras" boxes (restricted accounts keep the old grid). */
function updateExtraModules(form, role) {
    const dept = (form.querySelector(".department-select") || {}).value || "";
    if (dept === "HR" && ["STAFF", "MANAGER", "TC"].indexOf(role) !== -1) role = "HR"; // the account behaves as HR
    const grid = form.querySelector("[data-module-access-grid].is-extras");
    const preview = form.querySelector("[data-access-preview]");
    if (!grid || !preview) return;
    const department = (form.querySelector(".department-select") || {}).value || "";
    const branch = role === "RETAIL" ? (form.querySelector('select[name="branch"]') || {}).value || "" : "";
    const has = ROLE_DEFAULTS[role + "|" + department + "|" + branch] || [];
    const on = form.querySelector("[data-custom-access-toggle]").checked;
    const who = "Default for " + (["STAFF", "MANAGER", "TC"].indexOf(role) !== -1 && department ? form.querySelector(".department-select").selectedOptions[0].textContent : (role === "HR" ? "HR" : form.querySelector(".role-select").selectedOptions[0].textContent.trim()));
    const viewer = role === "STOCK_CONTROL_VIEWER";
    const fixed = {
        "LOG Approval": role !== "CEO" && !viewer,
        "LGT Approval": !viewer,
        "Admin Tickets": !viewer,
        "MIS Ticketing": role === "HR" || role === "STOCK_CONTROL" || branch !== "" || /^(MIS$|MANAGEMENT INFORMATION)/.test(department),
        "System Support": true
    };
    const defaults = [], added = [];
    grid.querySelectorAll("[data-fixed]").forEach(function(tile) {
        const show = role !== "" && fixed[tile.dataset.fixed];
        tile.hidden = !show;
        tile.querySelector("span").textContent = who;
        if (show) defaults.push(tile.dataset.fixed);
    });
    grid.querySelectorAll("[data-module]").forEach(function(tile) {
        const select = tile.querySelector("select");
        const isDefault = has.indexOf(tile.dataset.module) !== -1;
        const allowed = role !== "" && !isDefault && !tile.hasAttribute("data-locked") && !(tile.dataset.module === "USER_CONTROL" && role === "HR");
        const picked = allowed && on && select.value !== "NONE";
        tile.hidden = !isDefault && !allowed;
        tile.classList.toggle("is-def", isDefault);
        tile.classList.toggle("is-picked", picked);
        tile.querySelector("span").textContent = isDefault ? who : "";
        select.disabled = !allowed;
        if (isDefault) defaults.push(tile.dataset.label);
        if (picked) added.push(tile.dataset.label + (select.value === "VIEW" ? " (View)" : ""));
    });
    preview.querySelector("[data-preview-default]").textContent = role ? "Default: " + defaults.join(", ") : "";
    const line = preview.querySelector("[data-preview-added]");
    line.textContent = "";
    if (added.length) {
        const label = document.createElement("b");
        label.textContent = "Added: ";
        line.append(label, added.join(", "));
    }
    if (role && role !== "RETAIL" && role !== "STOCK_CONTROL" && !viewer) {
        preview.querySelector("[data-preview-access]").textContent = "";
        preview.querySelector("[data-preview-tag]").textContent = "";
    }
}

document.querySelectorAll("[data-module-access-box]").forEach(function(box){
    const toggle = box.querySelector("[data-custom-access-toggle]");
    const grid = box.querySelector("[data-module-access-grid]");
    if (!toggle || !grid) return;
    function sync(){ grid.classList.toggle("is-disabled", !toggle.checked); }
    toggle.addEventListener("change", sync);
    sync();
});

document.querySelectorAll(".user-form").forEach(function(form) {
    updateUserFormVisibility(form);

    const roleSelect = form.querySelector(".role-select");
    if (roleSelect) {
        roleSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    }
    const scSelect = form.querySelector(".sc-field select");
    if (scSelect) scSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    const createNextSc = form.querySelector(".create-next-sc");
    if (createNextSc && scSelect) {
        createNextSc.addEventListener("click", function() {
            scSelect.value = "__NEXT__";
            updateUserFormVisibility(form);
            createNextSc.textContent = "Selected " + (createNextSc.getAttribute("data-next-sc") || "next SC tag");
        });
    }
    form.querySelectorAll(".branch-field select").forEach(function(select) {
        select.addEventListener("change", function() { updateUserFormVisibility(form); });
    });
    const departmentSelect = form.querySelector(".department-select");
    if (departmentSelect) departmentSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    const moduleBox = form.querySelector("[data-module-access-box]");
    if (moduleBox) moduleBox.addEventListener("change", function() { updateUserFormVisibility(form); });
});

function openDetailsTarget(hash) {
    if (!hash) return;
    const target = document.querySelector(hash);
    if (target && target.tagName === "DETAILS") {
        target.open = true;
        target.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}

document.querySelectorAll('a[href^="#"]').forEach(function(link) {
    link.addEventListener("click", function() {
        window.setTimeout(function() {
            openDetailsTarget(link.getAttribute("href"));
        }, 0);
    });
});

openDetailsTarget(window.location.hash);

document.querySelectorAll(".toggle-edit").forEach(function(btn) {
    btn.addEventListener("click", function() {
        const row = btn.closest("tr");
        const next = row.nextElementSibling;
        const editBox = next.querySelector(".edit-box");
        const passwordBox = next.querySelector(".password-box");

        if (passwordBox) passwordBox.classList.remove("open");
        if (editBox) editBox.classList.toggle("open");
    });
});

document.querySelectorAll(".toggle-password").forEach(function(btn) {
    btn.addEventListener("click", function() {
        const row = btn.closest("tr");
        const next = row.nextElementSibling;
        const editBox = next.querySelector(".edit-box");
        const passwordBox = next.querySelector(".password-box");

        if (editBox) editBox.classList.remove("open");
        if (passwordBox) passwordBox.classList.toggle("open");
    });
});
</script>

</body>
</html>
