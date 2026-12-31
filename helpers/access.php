<?php
/* PATCH V2 389: Shared read-only Charges Dashboard access for ADL, HR, MIS, and Billing. */
/* PATCH 361: Shared System Support operator access for System Admin + MIS support staff. */
/* PATCH 357: System Admin dynamic module access + View/Manage permission levels. */
/* PATCH 355: Restore System Support access for every authenticated ORDESK user. */
/* PATCH 307: Manager Oversight access — Mam Jessa can monitor Pouch/Jobs/Reports read-only while approvals remain actionable. */
/* PATCH 247: Stock Control Reports-Only viewer role + dynamic operational SC separation. */
/* PATCH 222: HR Inventory notification link allows Admin Office read-only access. */
/* PATCH 198: Selected Goldsmith branch access */
/* PATCH 185: Audit Charges Monitoring access */
/* PATCH 183: Admin Office Supplies + ADL access */
/* PATCH 179: PMMD Mobile Pouch Courier Access */
/* PATCH 178: Goldsmith Accomplishment module access */
/*
ORDESK access helpers.
- Central login and role checks
- Dynamic per-user module permissions controlled by System Admin
- Friendly 403 / 404 rendering for live deployment
*/

/* V2.686: Team Coordinator (TC). The database keeps role 'TC'; every existing team/department check treats it
   as MANAGER through ordesk_effective_role(). Manager-only powers (Manager Oversight, approvals) read
   ordesk_raw_role() so a TC gets no approver power. TC works in any department. */
if (!function_exists("ordesk_role_aliases")) {
    function ordesk_role_aliases() {
        return ["TC" => "MANAGER"];
    }
}

if (!function_exists("ordesk_raw_role")) {
    function ordesk_raw_role() {
        return strtoupper(trim((string)($_SESSION["role"] ?? "")));
    }
}

if (!function_exists("ordesk_effective_role")) {
    function ordesk_effective_role($role = null) {
        $role = $role === null ? ordesk_raw_role() : strtoupper(trim((string)$role));
        $aliases = ordesk_role_aliases();
        return $aliases[$role] ?? $role;
    }
}

if (!function_exists("ordesk_current_role")) {
    function ordesk_current_role() {
        return ordesk_effective_role();
    }
}

if (!function_exists("ordesk_is_team_coordinator")) {
    function ordesk_is_team_coordinator() {
        return ordesk_raw_role() === "TC";
    }
}

/* V2.686: the only accounts an Audit TC may deactivate/reactivate: role STAFF in department AUDIT, never
   the TC's own account. Returns [allowed, reason]. Used by audit_team.php on every POST. */
if (!function_exists("ordesk_audit_tc_can_manage_account")) {
    function ordesk_audit_tc_can_manage_account($user) {
        return ordesk_dept_staff_can_manage_account($user, "AUDIT", ordesk_can_manage_audit_personnel(), "Audit");
    }
}
/* V2.965: same rules for the Admin Office TC / Manager (STAFF only, department ADMIN OFFICE, never own account). */
if (!function_exists("ordesk_admin_office_tc_can_manage_account")) {
    function ordesk_admin_office_tc_can_manage_account($user) {
        return ordesk_dept_staff_can_manage_account($user, "ADMIN OFFICE", ordesk_can_manage_admin_office_personnel(), "Admin Section");
    }
}
/* V2.967: same rules for the MIS TC / Manager; MIS has 3 stored department aliases. */
if (!function_exists("ordesk_mis_tc_can_manage_account")) {
    function ordesk_mis_tc_can_manage_account($user) {
        return ordesk_dept_staff_can_manage_account($user, ["MIS", "MANAGEMENT INFORMATION SYSTEM", "MANAGEMENT INFORMATION SYSTEMS"], ordesk_can_manage_mis_personnel(), "MIS");
    }
}
if (!function_exists("ordesk_dept_staff_can_manage_account")) {
    function ordesk_dept_staff_can_manage_account($user, $department, $canManage, $label) {
        if (!$canManage) return [false, "Only $label TC / $label Manager can manage $label staff accounts."];
        if (!is_array($user) || intval($user["id"] ?? 0) <= 0) return [false, "User not found."];
        if (intval($user["id"]) === intval($_SESSION["user_id"] ?? 0)) return [false, "You cannot change your own account."];
        $role = strtoupper(trim((string)($user["role"] ?? "")));
        $userDepartment = strtoupper(trim((string)($user["department"] ?? "")));
        $departments = (array)$department;
        if ($role !== "STAFF" || !in_array($userDepartment, $departments, true)) return [false, "You can only manage Staff accounts in the {$departments[0]} department."];
        return [true, ""];
    }
}

/* V2.686: the Audit TC (role TC + department AUDIT) owns Audit Directory and My Audit Team. Reads the effective
   session, so "System Admin acting as <TC>" passes and a direct System Admin login does not. */
if (!function_exists("ordesk_is_audit_tc")) {
    function ordesk_is_audit_tc() {
        return ordesk_is_logged_in() && ((ordesk_is_team_coordinator() && ordesk_current_department() === "AUDIT") || ordesk_parent_manager_covers(["AUDIT"])); // V2.967: + Manpower Planning Manager
    }
}

/* V2.1023: PMMD Tracking is for the PMMD Team Coordinator only (raw role TC; effective session, so "System Admin acting as" passes). */
if (!function_exists("ordesk_is_pmmd_tc")) {
    function ordesk_is_pmmd_tc() {
        return ordesk_is_logged_in() && ordesk_is_team_coordinator() && in_array(ordesk_current_department(), ["PMMD", "PMDD"], true);
    }
}

if (!function_exists("ordesk_current_department")) {
    function ordesk_current_department() {
        return strtoupper(trim((string)($_SESSION["department"] ?? "")));
    }
}

/* V2.967: parent department => sections (stored users.department values, incl. legacy aliases). users.php $departmentGroups mirrors it. */
if (!function_exists("ordesk_department_sections")) {
    function ordesk_department_sections() {
        return [
            "MANPOWER PLANNING" => ["MIS", "MANAGEMENT INFORMATION SYSTEM", "MANAGEMENT INFORMATION SYSTEMS", "AUDIT", "ADMIN OFFICE", "PMMD", "PMDD"],
            "FINANCE" => ["ACCOUNTING", "CASH MANAGEMENT", "BILLING", "BILLING AND COLLECTION"],
            "STOCK MANAGEMENT" => ["STOCK MANAGEMENT"],
            "ONLINE AND MARKETING" => ["CREATIVES / MARKETING", "MARKETING", "CREATIVE MARKETING / ONLINE"],
            "RETAIL" => ["RETAIL", "ADL"],
        ];
    }
}
/* V2.970: department dropdown groups (users.php + CEO Approvals involved picker); values = stored users.department. */
if (!function_exists("ordesk_department_groups")) {
    function ordesk_department_groups() {
        return [
            "ADMIN" => ["ADMIN"],
            "EXECUTIVE" => ["EXECUTIVE"],
            "HR" => ["HR"],
            "ONLINE" => ["ONLINE"], // no section; same default modules as HR
            "FINANCE" => ["ACCOUNTING", "CASH MANAGEMENT", "BILLING", "BILLING AND COLLECTION"],
            "MANPOWER PLANNING" => ["MANPOWER PLANNING", "MIS", "AUDIT", "ADMIN OFFICE", "PMMD"], // keep in step with ordesk_department_sections()
            "STOCK MANAGEMENT" => ["STOCK MANAGEMENT"],
            "ONLINE AND MARKETING" => ["CREATIVES / MARKETING", "MARKETING", "CREATIVE MARKETING / ONLINE"],
            "RETAIL" => ["RETAIL", "ADL"]
        ];
    }
}
/* V2.967: raw MANAGER whose stored department is a PURE parent (a key that is not itself a section) covers those sections. Zero DB. */
if (!function_exists("ordesk_parent_manager_covers")) {
    function ordesk_parent_manager_covers(array $sections) {
        if (ordesk_raw_role() !== "MANAGER") return false;
        $map = ordesk_department_sections();
        $department = ordesk_current_department();
        if (!isset($map[$department]) || in_array($department, array_merge(...array_values($map)), true)) return false;
        return (bool)array_intersect(array_map("strtoupper", $sections), $map[$department]);
    }
}

if (!function_exists("ordesk_normalize_branch_code")) {
    function ordesk_normalize_branch_code($value) {
        $value = strtoupper(trim((string)$value));
        $aliases = [
            "SW ASIA" => "SWASIA",
            "SW-ASIA" => "SWASIA",
            "SW ASIAN" => "SWASIA",
            "SWASIA" => "SWASIA",
        ];
        return $aliases[$value] ?? $value;
    }
}

if (!function_exists("ordesk_branch_label")) {
    function ordesk_branch_label($value) {
        $value = ordesk_normalize_branch_code($value);
        return $value === "SWASIA" ? "SW Asia" : $value;
    }
}

if (!function_exists("ordesk_current_branch")) {
    function ordesk_current_branch() {
        return ordesk_normalize_branch_code($_SESSION["branch"] ?? "");
    }
}

if (!function_exists("ordesk_is_sw_asia_branch")) {
    function ordesk_is_sw_asia_branch() {
        return ordesk_is_branch_user() && ordesk_current_branch() === "SWASIA";
    }
}

if (!function_exists("ordesk_is_logged_in")) {
    function ordesk_is_logged_in() {
        // Also covers endpoints that start their session after including database.php.
        if (!empty($_SESSION['user_id']) && ($GLOBALS['conn'] ?? null) instanceof mysqli) {
            require_once __DIR__.'/personnel_access.php';
            pacc_enforce($GLOBALS['conn']);
        }
        return !empty($_SESSION["user_id"]);
    }
}

if (!function_exists("ordesk_require_login")) {
    function ordesk_require_login() {
        if (!ordesk_is_logged_in()) {
            header("Location: login.php");
            exit;
        }
    }
}

if (!function_exists("ordesk_is_admin")) {
    function ordesk_is_admin() {
        return ordesk_current_role() === "ADMIN";
    }
}

if (!function_exists("ordesk_is_ceo")) {
    function ordesk_is_ceo() {
        return ordesk_current_role() === "CEO";
    }
}

// V2.1047 LOG Approvals: LOG is a separate approver desk, matched by login email (non-CEO account). log@2log.ordesk = John's default for every new environment.
if (!defined("ORDESK_LOG_APPROVER_EMAILS")) define("ORDESK_LOG_APPROVER_EMAILS", ["log@2log.ordesk", "log@monitoring.local"]);
if (!function_exists("ordesk_is_log_approver")) {
    function ordesk_is_log_approver() {
        $email = strtolower(trim((string)($_SESSION["email"] ?? "")));
        return $email !== "" && in_array($email, array_map("strtolower", ORDESK_LOG_APPROVER_EMAILS), true);
    }
}
// V2.1054: LOG is never the CEO. An account made with role CEO (the "Executive" pick) would get the LGT desk and no LOG Approval link, so it is read as MANAGER (what local LOG uses). sidebar/dashboard read $_SESSION["role"] directly, hence the session itself is normalised.
if (isset($_SESSION["role"]) && strtoupper(trim((string)$_SESSION["role"])) === "CEO" && ordesk_is_log_approver()) {
    $_SESSION["role"] = "MANAGER";
}
/* John 2026-12-29: HR and ONLINE office accounts share one access profile (HR role at runtime); in the production departments STAFF only.
   Keys = stored departments that may own a MIS ticket (fixed list, also used in SQL), values = display names. */
if (!defined("ORDESK_HR_PROFILE_DEPTS")) define("ORDESK_HR_PROFILE_DEPTS", ["HR" => "HR", "ONLINE" => "Online", "PRODUCTION SW" => "Production SW", "PRODUCTION" => "Production Ocampos", "SW STOCK MANAGEMENT" => "SW Stock Management"]);
if (!function_exists("ordesk_is_hr_profile_department")) {
    function ordesk_is_hr_profile_department($department, $role) {
        $department = strtoupper(trim((string)$department));
        $roles = in_array($department, ["HR", "ONLINE"], true) ? ["STAFF", "MANAGER", "TC"] : ["STAFF"];
        return isset(ORDESK_HR_PROFILE_DEPTS[$department]) && in_array(strtoupper(trim((string)$role)), $roles, true);
    }
}
/* John 2026-12-29: STAFF of the production departments see and act on their own LOG/LGT/Admin Tickets only; their Manager/TC see the department's.
   Effective session, so System Admin acting as them is the same. Receiving-section visibility is separate and unaffected. */
if (!function_exists("ordesk_own_requests_only")) {
    function ordesk_own_requests_only() {
        $department = ordesk_current_department();
        return !in_array($department, ["HR", "ONLINE"], true) && isset(ORDESK_HR_PROFILE_DEPTS[$department]) && in_array(ordesk_raw_role(), ["STAFF", "HR"], true);
    }
}
/* The department an HR-profile session files and tracks its tickets under. */
if (!function_exists("ordesk_hr_profile_home")) {
    function ordesk_hr_profile_home() {
        $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));
        return isset(ORDESK_HR_PROFILE_DEPTS[$department]) ? $department : "HR";
    }
}
/* Display only: stored group key / values stay as they are. */
if (!function_exists("ordesk_department_label")) {
    function ordesk_department_label($key) {
        return $key === "ONLINE AND MARKETING" ? "MARKETING / CREATIVES" : $key;
    }
}
// HR is its own role (John 2026-12-22), no HR Staff/Manager: older HR-department accounts are read as HR too, so no Staff/Manager menu or permission applies.
if (ordesk_is_hr_profile_department($_SESSION["department"] ?? "", $_SESSION["role"] ?? "")) {
    $_SESSION["role"] = "HR";
}

if (!function_exists("ordesk_is_branch_user")) {
    function ordesk_is_branch_user() {
        return ordesk_current_role() === "RETAIL" && ordesk_current_branch() !== "";
    }
}

if (!function_exists("ordesk_is_staff_department")) {
    function ordesk_is_staff_department($departments) {
        $role = ordesk_current_role();
        $department = ordesk_current_department();

        return in_array($role, ["STAFF", "MANAGER"], true)
            && in_array($department, array_map("strtoupper", (array)$departments), true);
    }
}

if (!function_exists("ordesk_is_card_special_approver")) {
    function ordesk_is_card_special_approver() {
        $userId = intval($_SESSION["user_id"] ?? 0);
        $name = strtoupper(trim((string)($_SESSION["full_name"] ?? "")));
        $department = strtoupper(trim((string)($_SESSION["department"] ?? "")));

        // Immediate identity fallback for the initially approved routing owners.
        if (strpos($name, "ANGEL") !== false || strpos($name, "ALICE") !== false || strpos($name, "CHERRY") !== false || $department === "ADL") {
            return true;
        }

        // Preferred source of truth after PATCH V2 405: configurable approver mapping by user ID.
        global $conn;
        if ($userId <= 0 || !isset($conn) || !($conn instanceof mysqli)) return false;
        $tableCheck = @mysqli_query($conn, "SHOW TABLES LIKE 'billing_card_approval_approvers'");
        if (!$tableCheck || mysqli_num_rows($tableCheck) <= 0) return false;
        $stmt = @mysqli_prepare($conn, "SELECT 1 FROM billing_card_approval_approvers WHERE user_id=? AND active=1 LIMIT 1");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, "i", $userId);
        @mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $ok = $result && mysqli_fetch_row($result);
        mysqli_stmt_close($stmt);
        return (bool)$ok;
    }
}

if (!function_exists("ordesk_is_stock_team")) {
    function ordesk_is_stock_team() {
        $role = ordesk_current_role();
        $department = ordesk_current_department();

        return $role === "STOCK_CONTROL"
            || (in_array($role, ["STAFF", "MANAGER"], true)
                && in_array($department, ["STOCK MANAGEMENT", "STOCK CONTROL", "STOCK MANAGEMENT / STOCK CONTROL"], true));
    }
}

if (!function_exists("ordesk_is_stock_report_viewer")) {
    function ordesk_is_stock_report_viewer() {
        return ordesk_current_role() === "STOCK_CONTROL_VIEWER";
    }
}

if (!function_exists("ordesk_is_pmmd_team")) {
    function ordesk_is_pmmd_team() {
        return ordesk_is_staff_department(["PMMD", "PMDD"]);
    }
}

if (!function_exists("ordesk_is_billing_team")) {
    function ordesk_is_billing_team() {
        return ordesk_is_staff_department(["BILLING", "BILLING AND COLLECTION"]);
    }
}

if (!function_exists("ordesk_is_audit_team")) {
    function ordesk_is_audit_team() {
        return ordesk_is_staff_department(["AUDIT"]) || ordesk_parent_manager_covers(["AUDIT"]); // V2.967: Manpower Planning Manager keeps Audit modules
    }
}

if (!function_exists("ordesk_is_admin_office_team")) {
    function ordesk_is_admin_office_team() {
        return ordesk_is_staff_department(["ADMIN OFFICE"]);
    }
}

if (!function_exists("ordesk_is_adl_team")) {
    function ordesk_is_adl_team() {
        return ordesk_is_staff_department(["ADL"]);
    }
}

/* V2.949: Accounting team = STAFF/MANAGER in ACCOUNTING (no new role). */
if (!function_exists("ordesk_is_accounting_team")) {
    function ordesk_is_accounting_team() {
        return ordesk_is_staff_department(["ACCOUNTING"]);
    }
}

/* V2.1017: Cash Management (Treasury) section under FINANCE pays Accounting releases. */
if (!function_exists("ordesk_is_cash_management_team")) {
    function ordesk_is_cash_management_team() {
        return ordesk_is_staff_department(["CASH MANAGEMENT"]);
    }
}

/* PATCH 361: MIS acts as System Support staff while System Admin keeps full authority. */
if (!function_exists("ordesk_is_mis_team")) {
    function ordesk_is_mis_team() {
        $role = ordesk_current_role();
        $department = ordesk_current_department();
        return in_array($role, ["STAFF", "MANAGER"], true)
            && in_array($department, ["MIS", "MANAGEMENT INFORMATION SYSTEM", "MANAGEMENT INFORMATION SYSTEMS"], true);
    }
}

if (!function_exists("ordesk_is_system_support_operator")) {
    function ordesk_is_system_support_operator() {
        return ordesk_is_admin() || ordesk_is_mis_team();
    }
}

if (!function_exists("ordesk_is_manager_oversight")) {
    function ordesk_is_manager_oversight() {
        // V2.686: real MANAGER only; a TC never gets Manager Oversight.
        if (ordesk_raw_role() !== "MANAGER") {
            return false;
        }

        $configuredEmail = function_exists("ordesk_env")
            ? strtolower(trim((string)ordesk_env("ORDESK_STOCK_MANAGER_APPROVER_EMAIL", "")))
            : "";
        $currentEmail = strtolower(trim((string)($_SESSION["email"] ?? "")));

        if ($configuredEmail !== "") {
            return $currentEmail !== "" && $currentEmail === $configuredEmail;
        }

        return ordesk_current_department() === "ADMIN";
    }
}

/* PATCH 357: Central module registry. Add a module here once and System Admin can assign it
   to any account without adding a new role/department condition in the sidebar. */
if (!function_exists("ordesk_module_catalog")) {
    function ordesk_module_catalog() {
        return [
            "INVENTORY" => ["label" => "Inventory", "route" => "inventory.php", "icon" => "inventory", "fixed" => true],
            "POUCH_DELIVERY" => ["label" => "Pouch Delivery", "route" => "pouch_delivery.php", "icon" => "pouch", "fixed" => true],
            "DISPLAY_ASSETS" => ["label" => "Display Assets", "route" => "display_assets.php", "icon" => "display"],
            "ADMIN_SUPPLIES" => ["label" => "Admin Office Supplies", "route" => "admin_supplies.php?mode=requests", "icon" => "inventory"],
            "STOCK_REQUESTS" => ["label" => "Stock Requests", "route" => "stock_requests.php", "icon" => "requests"],
            "STOCK_TRANSFERS" => ["label" => "Stock Transfer", "route" => "stock_transfers.php", "icon" => "requests", "fixed" => true],
            "HR_REQUESTS" => ["label" => "HR Requests", "route" => "hr_ticketing.php", "icon" => "ticket", "closed" => true],
            "HR_INVENTORY" => ["label" => "HR Inventory", "route" => "hr_inventory_request.php", "icon" => "inventory", "fixed" => true],
            "JOBS_TICKETING" => ["label" => "Jobs Ticketing", "route" => "jobs_ticketing.php", "icon" => "jobs", "fixed" => true],
            "GOLDSMITH_ACCOMPLISHMENTS" => ["label" => "Goldsmith Accomplishments", "route" => "goldsmith_accomplishments.php", "icon" => "jobs"],
            "CREATIVES" => ["label" => "Marketing Materials", "route" => "creatives.php", "icon" => "creative", "fixed" => true],
            "AUDIT" => ["label" => "Audit Monitoring", "route" => "audit.php", "icon" => "audit", "fixed" => true],
            "CHARGES_DASHBOARD" => ["label" => "Charges Dashboard", "route" => "audit_dashboard.php", "icon" => "reports", "always_on" => true],
            "CHARGES_MONITORING" => ["label" => "Charges Report", "route" => "charges_monitoring.php", "icon" => "audit", "fixed" => true],
            "CHARGES_SUBMIT" => ["label" => "Charges Entry", "route" => "charges_monitoring.php?view=entry", "icon" => "audit", "always_on" => true],
            "ADJUSTMENT_REPORT" => ["label" => "Adjustment Report", "route" => "adjustment_report.php", "icon" => "reports", "fixed" => true],
            "DORM" => ["label" => "Dorm", "route" => "dorm.php", "icon" => "reports"],
            "PERMIT_FILES" => ["label" => "Administrative Documents", "route" => "permit_files.php", "icon" => "inventory", "always_on" => true],
            "AUDIT_CALENDAR" => ["label" => "Audit Calendar", "route" => "audit_calendar.php", "icon" => "audit", "fixed" => true],
            "MIS_CALENDAR" => ["label" => "MIS Calendar", "route" => "mis_calendar.php", "icon" => "audit", "fixed" => true],
            "ADMIN_CALENDAR" => ["label" => "Admin Calendar", "route" => "admin_calendar.php", "icon" => "audit", "fixed" => true],
            "BILLING" => ["label" => "Billing Ticketing", "route" => "billing_ticketing.php", "icon" => "billing", "fixed" => true],
            "CARD_TICKETING" => ["label" => "Sales Payment Approval", "route" => "card_ticketing.php", "icon" => "card", "fixed" => true],
            "SECURE_STORAGE" => ["label" => "Secure Storage", "route" => "secure_storage.php", "icon" => "inventory", "fixed" => true],
            "ACCOUNTING_PAYMENTS" => ["label" => "Accounting Payments", "route" => "accounting_payments.php", "icon" => "billing"],
            "ACCOUNTING_CASH_ADVANCE" => ["label" => "Cash Advances", "route" => "accounting_cash_advances.php", "icon" => "billing"],
            "ACCOUNTING_CALENDAR" => ["label" => "Calendar", "route" => "accounting_calendar.php", "icon" => "billing", "fixed" => true],
            "ACCOUNTING_CONTRACTS" => ["label" => "Contracts", "route" => "accounting_contracts.php", "icon" => "billing", "fixed" => true],
            "REPORTS" => ["label" => "Reports", "route" => "reports.php", "icon" => "reports"],
            "USER_CONTROL" => ["label" => "User Control", "route" => "users.php", "icon" => "users", "fixed" => true],
            // V2.686: Audit TC only. Not assignable through Custom Access and not opened by the System Admin role.
            "AUDIT_DIRECTORY" => ["label" => "Audit Directory", "route" => "audit_directory.php?view=dashboard", "icon" => "users", "tc_only" => true],
            // V2.965: Admin Office TC / Manager only, same rules as Audit Directory.
            "ADMIN_OFFICE_DIRECTORY" => ["label" => "Admin Section Directory", "route" => "admin_office_directory.php?view=dashboard", "icon" => "users", "tc_only" => true],
            "MIS_DIRECTORY" => ["label" => "MIS Directory", "route" => "mis_directory.php?view=dashboard", "icon" => "users", "tc_only" => true],
            // Support intentionally stays global from PATCH 355. It cannot be switched off accidentally.
            "SYSTEM_SUPPORT" => ["label" => "System Support", "route" => "system_support.php", "icon" => "ticket", "always_on" => true],
        ];
    }
}

if (!function_exists("ordesk_access_db")) {
    function ordesk_access_db() {
        global $conn;
        return (isset($conn) && $conn instanceof mysqli) ? $conn : null;
    }
}

if (!function_exists("ordesk_access_ensure_schema")) {
    function ordesk_access_ensure_schema($db = null) {
        static $ready = null;
        if ($ready === true) return true;
        $db = $db ?: ordesk_access_db();
        if (!$db) return false;

        $sql = "CREATE TABLE IF NOT EXISTS ordesk_user_module_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            module_key VARCHAR(80) NOT NULL,
            access_level VARCHAR(20) NOT NULL DEFAULT 'NONE',
            granted_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ordesk_user_module (user_id, module_key),
            KEY idx_ordesk_module_user (user_id),
            KEY idx_ordesk_module_key (module_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $ready = @mysqli_query($db, $sql) ? true : false;
        return $ready;
    }
}

if (!function_exists("ordesk_access_invalidate_cache")) {
    function ordesk_access_invalidate_cache($userId = null) {
        if (!isset($GLOBALS["ordesk_module_access_cache"])) return;
        if ($userId === null) {
            $GLOBALS["ordesk_module_access_cache"] = [];
            return;
        }
        unset($GLOBALS["ordesk_module_access_cache"][intval($userId)]);
    }
}

if (!function_exists("ordesk_user_module_access_rows")) {
    function ordesk_user_module_access_rows($userId = null, $db = null) {
        $userId = $userId === null ? intval($_SESSION["user_id"] ?? 0) : intval($userId);
        if ($userId <= 0) return [];
        if (!isset($GLOBALS["ordesk_module_access_cache"])) $GLOBALS["ordesk_module_access_cache"] = [];
        if (array_key_exists($userId, $GLOBALS["ordesk_module_access_cache"])) {
            return $GLOBALS["ordesk_module_access_cache"][$userId];
        }

        $db = $db ?: ordesk_access_db();
        if (!$db || !ordesk_access_ensure_schema($db)) {
            $GLOBALS["ordesk_module_access_cache"][$userId] = [];
            return [];
        }

        $stmt = @mysqli_prepare($db, "SELECT module_key, access_level FROM ordesk_user_module_permissions WHERE user_id = ?");
        if (!$stmt) {
            $GLOBALS["ordesk_module_access_cache"][$userId] = [];
            return [];
        }
        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $key = strtoupper(trim((string)($row["module_key"] ?? "")));
            $level = strtoupper(trim((string)($row["access_level"] ?? "NONE")));
            if ($key !== "") $rows[$key] = in_array($level, ["VIEW", "MANAGE"], true) ? $level : "NONE";
        }
        mysqli_stmt_close($stmt);
        $GLOBALS["ordesk_module_access_cache"][$userId] = $rows;
        return $rows;
    }
}

/* Two kinds of Custom Access, told apart by the saved rows: a "NONE" row = old style, the picked modules REPLACE the role menu (restricted);
   only VIEW/MANAGE rows = extras ADDED to the role menu. HR is never restricted, so old rows on converted accounts stay inert. */
if (!function_exists("ordesk_user_has_custom_module_access")) {
    function ordesk_user_has_custom_module_access($userId = null, $db = null) {
        if (ordesk_raw_role() === "HR" && ($userId === null || intval($userId) === intval($_SESSION["user_id"] ?? 0))) return false;
        return in_array("NONE", ordesk_user_module_access_rows($userId, $db), true);
    }
}

/* May this module be given to a $role account as an extra? "fixed" = the page keeps its own role boundary, so a grant would not open it. */
if (!function_exists("ordesk_module_grantable")) {
    function ordesk_module_grantable($module) {
        $meta = ordesk_module_catalog()[$module] ?? null;
        return (bool)$meta && empty($meta["always_on"]) && empty($meta["tc_only"]) && empty($meta["closed"]) && empty($meta["fixed"]);
    }
}

if (!function_exists("ordesk_save_user_module_access")) {
    function ordesk_save_user_module_access($db, $userId, $levels, $grantedBy = 0, $additive = false, $role = "") {
        $userId = intval($userId);
        $grantedBy = intval($grantedBy);
        if (!$db || $userId <= 0 || !ordesk_access_ensure_schema($db)) return false;

        $catalog = ordesk_module_catalog();
        $stmt = mysqli_prepare($db, "INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level,granted_by)
            VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE access_level=VALUES(access_level),granted_by=VALUES(granted_by),updated_at=CURRENT_TIMESTAMP");
        if (!$stmt) return false;
        // Extras are stored as grants only; a leftover "NONE" row would turn the account back into a restricted one.
        if ($additive && !(mysqli_begin_transaction($db) && ordesk_clear_user_module_access($db, $userId))) { mysqli_rollback($db); return false; }

        foreach ($catalog as $key => $meta) {
            if (!empty($meta["always_on"]) || !empty($meta["tc_only"])) continue;
            $level = strtoupper(trim((string)($levels[$key] ?? "NONE")));
            if (!in_array($level, ["NONE", "VIEW", "MANAGE"], true)) $level = "NONE";
            if ($additive && ($level === "NONE" || !ordesk_module_grantable($key))) continue;
            $moduleKey = strtoupper($key);
            mysqli_stmt_bind_param($stmt, "issi", $userId, $moduleKey, $level, $grantedBy);
            if (!mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                if ($additive) mysqli_rollback($db);
                return false;
            }
        }
        mysqli_stmt_close($stmt);
        if ($additive && !mysqli_commit($db)) return false;
        ordesk_access_invalidate_cache($userId);
        return true;
    }
}

if (!function_exists("ordesk_clear_user_module_access")) {
    function ordesk_clear_user_module_access($db, $userId) {
        $userId = intval($userId);
        if (!$db || $userId <= 0 || !ordesk_access_ensure_schema($db)) return false;
        $stmt = mysqli_prepare($db, "DELETE FROM ordesk_user_module_permissions WHERE user_id = ?");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, "i", $userId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        ordesk_access_invalidate_cache($userId);
        return (bool)$ok;
    }
}

if (!function_exists("ordesk_legacy_can_access_module")) {
    function ordesk_legacy_can_access_module($module) {
        $module = strtoupper(trim((string)$module));
        $role = ordesk_current_role();

        if ($module === "ADMIN") return ordesk_is_admin();
        if (ordesk_is_admin()) return true;
        if ($module === "SYSTEM_SUPPORT") return ordesk_is_logged_in();
        if ($role === "CEO") return $module === "REPORTS"; // V2.990 CEO: Jobs Reports only
        if ($module === "USER_CONTROL") return false;
        if ($module === "REPORTS") return ordesk_is_logged_in();
        if ($module === "INVENTORY") return in_array($role, ["STOCK_CONTROL", "MANAGER", "STAFF"], true);

        if (ordesk_is_sw_asia_branch()) {
            return in_array($module, ["JOBS_TICKETING", "GOLDSMITH_ACCOMPLISHMENTS"], true);
        }
        if ($module === "POUCH_DELIVERY") {
            return ordesk_is_stock_team() || ordesk_is_branch_user() || ordesk_is_pmmd_team() || ordesk_is_manager_oversight();
        }
        if ($module === "DISPLAY_ASSETS") {
            return ordesk_is_stock_team() || ordesk_is_branch_user() || ordesk_is_staff_department(["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"]);
        }
        if ($module === "ADMIN_SUPPLIES") {
            return ordesk_is_branch_user() || ordesk_is_stock_team() || ordesk_is_admin_office_team() || ordesk_is_adl_team();
        }
        if ($module === "STOCK_REQUESTS") {
            // V2.686: any real MANAGER keeps this; a TC (Manager-equivalent for team checks) does not gain it.
            return ordesk_is_stock_team() || ordesk_is_branch_user() || ordesk_is_admin_office_team() || ordesk_raw_role() === "MANAGER";
        }
        if ($module === "STOCK_TRANSFERS") {
            return ordesk_is_stock_team() || ordesk_is_branch_user();
        }
        if ($module === "HR_REQUESTS") {
            return ordesk_is_staff_department(["HR"]) || ordesk_is_branch_user();
        }
        if ($module === "HR_INVENTORY") {
            return ordesk_is_staff_department(["HR", "ADMIN OFFICE"]);
        }
        if ($module === "JOBS_TICKETING") {
            return ordesk_is_stock_team() || ordesk_is_branch_user() || ordesk_is_billing_team() || ordesk_is_manager_oversight();
        }
        if ($module === "GOLDSMITH_ACCOMPLISHMENTS") {
            return ordesk_is_stock_team() || (ordesk_is_branch_user() && in_array(ordesk_current_branch(), ["OFAR", "OGAL", "OMOA", "OBIC", "SWASIA"], true));
        }
        if ($module === "CREATIVES") {
            return ordesk_is_branch_user() || ordesk_is_staff_department(["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"]);
        }
        if ($module === "CHARGES_DASHBOARD") {
            return ordesk_is_audit_team()
                || ordesk_is_staff_department([
                    "ADL",
                    "HR",
                    "MIS",
                    "MANAGEMENT INFORMATION SYSTEM",
                    "MANAGEMENT INFORMATION SYSTEMS",
                    "BILLING",
                    "BILLING AND COLLECTION"
                ]);
        }
        if ($module === "CHARGES_MONITORING") {
            return ordesk_is_audit_team();
        }
        if ($module === "CHARGES_SUBMIT") {
            return ordesk_is_logged_in();
        }
        if ($module === "ADJUSTMENT_REPORT") {
            return ordesk_is_audit_team();
        }
        if ($module === "DORM") {
            return ordesk_is_admin_office_team();
        }
        if ($module === "AUDIT_CALENDAR") {
            return ordesk_is_audit_team();
        }
        if ($module === "MIS_CALENDAR") {
            return ordesk_is_mis_team() || ordesk_parent_manager_covers(["MIS"]); // V2.1057: Manpower Planning Manager
        }
        if ($module === "ADMIN_CALENDAR") {
            return ordesk_is_admin_office_team() || ordesk_parent_manager_covers(["ADMIN OFFICE"]);
        }
        if ($module === "AUDIT") {
            return ordesk_is_branch_user() || ordesk_is_audit_team();
        }
        if ($module === "BILLING") {
            return ordesk_is_branch_user() || ordesk_is_staff_department(["BILLING", "BILLING AND COLLECTION"]);
        }
        if ($module === "CARD_TICKETING") {
            // PATCH V2 405: Branch submits; Billing monitors/comments; configured payment approvers decide.
            return ordesk_is_branch_user()
                || ordesk_is_staff_department(["ADL", "BILLING", "BILLING AND COLLECTION"])
                || ordesk_is_card_special_approver();
        }
        if ($module === "SECURE_STORAGE") {
            return ordesk_is_stock_team()
                || ordesk_is_branch_user()
                || ordesk_is_audit_team()
                || ordesk_is_staff_department(["HR", "CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE", "BILLING", "BILLING AND COLLECTION", "AUDIT", "ADMIN OFFICE"]);
        }
        if ($module === "ACCOUNTING_PAYMENTS" || $module === "ACCOUNTING_CASH_ADVANCE") {
            // V2.949: Stock Management + any STAFF/MANAGER/TC may request; CEO handled in ordesk_module_access_level.
            return ordesk_is_stock_team() || in_array($role, ["STAFF", "MANAGER"], true);
        }
        if ($module === "ACCOUNTING_CALENDAR") {
            return ordesk_is_admin() || ordesk_is_accounting_team() || ordesk_is_ceo();
        }
        if ($module === "ACCOUNTING_CONTRACTS") {
            // V2.957: page entry only; rows are filtered per department by acon_can_view().
            // John 2026-12-01: Accounting only for now; flip ORDESK_CONTRACTS_SHARE to true to let STAFF/MANAGER see contracts shared with their dept.
            if (!defined("ORDESK_CONTRACTS_SHARE")) define("ORDESK_CONTRACTS_SHARE", false);
            return ordesk_is_admin() || ordesk_is_accounting_team() || ordesk_is_ceo() || (ORDESK_CONTRACTS_SHARE && in_array($role, ["STAFF", "MANAGER"], true));
        }
        return false;
    }
}

if (!function_exists("ordesk_module_access_level")) {
    function ordesk_module_access_level($module, $userId = null, $db = null) {
        $module = strtoupper(trim((string)$module));
        $currentUser = intval($_SESSION["user_id"] ?? 0);
        $targetUser = $userId === null ? $currentUser : intval($userId);

        // HR role: LGT Approval, LOG Approval, Admin Tickets, System Support (MIS Ticketing is gated in mis_ticketing.php), plus only the extras System Admin added.
        if ($targetUser === $currentUser && ordesk_raw_role() === "HR") {
            if (!ordesk_is_logged_in()) return "NONE";
            if ($module === "SYSTEM_SUPPORT") return "VIEW";
            if (in_array($module, ["CEO_APPROVALS", "LOG_APPROVALS", "ADMIN_TICKETS"], true)) return "MANAGE";
            $rows = ordesk_user_module_access_rows($targetUser, $db);
            return (!in_array("NONE", $rows, true) && ordesk_module_grantable($module)) ? ($rows[$module] ?? "NONE") : "NONE";
        }

        // 2LOG / HR Requests closed to everyone but System Admin (John 2026-12-22): HR no longer handles them. Old records stay.
        if ($module === "HR_REQUESTS" && $targetUser === $currentUser && !ordesk_is_admin()) return "NONE";

        // V2.686: Audit Directory belongs to the Audit TC only, before the System Admin rule and custom rows.
        if ($module === "MIS_DIRECTORY") {
            return ($targetUser === $currentUser && ordesk_can_manage_mis_personnel()) ? "MANAGE" : "NONE";
        }
        if ($module === "ADMIN_OFFICE_DIRECTORY") {
            return ($targetUser === $currentUser && ordesk_can_manage_admin_office_personnel()) ? "MANAGE" : "NONE";
        }
        if ($module === "AUDIT_DIRECTORY") {
            return ($targetUser === $currentUser && ordesk_can_manage_audit_personnel()) ? "MANAGE" : "NONE";
        }

        // V2.711 (intern, Admin Office): fixed document-management role boundary on the EFFECTIVE session, before admin actor/custom grants.
        if ($module === "PERMIT_FILES") {
            return ($targetUser === $currentUser && (ordesk_is_admin() || ordesk_is_admin_office_team())) ? "MANAGE" : "NONE";
        }

        // V2.956: Accounting Calendar fixed boundary (before admin/custom rows): CEO view, Admin + Accounting manage, nobody else.
        if ($module === "ACCOUNTING_CALENDAR") {
            if ($targetUser !== $currentUser) return "NONE";
            if (ordesk_is_ceo()) return "VIEW";
            return (ordesk_is_admin() || ordesk_is_accounting_team()) ? "MANAGE" : "NONE";
        }

        // V2.957: Accounting Contracts fixed boundary: CEO view, Accounting manage, everyone else VIEW max (never upload/edit).
        if ($module === "ACCOUNTING_CONTRACTS") {
            if ($targetUser !== $currentUser) return "NONE";
            if (ordesk_is_ceo()) return "VIEW";
            if (ordesk_is_accounting_team()) return "MANAGE";
            return ordesk_legacy_can_access_module("ACCOUNTING_CONTRACTS") ? "VIEW" : "NONE";
        }

        // V2.949: CEO reads every payment ticket; Accounting keeps its queue even under Custom Access.
        if (($module === "ACCOUNTING_PAYMENTS" || $module === "ACCOUNTING_CASH_ADVANCE") && $targetUser === $currentUser) {
            if (ordesk_is_ceo()) return "VIEW";
            if (ordesk_is_accounting_team()) return "MANAGE";
            // V2.1017: Cash Management keeps the payment page (Cash Management tab) even under Custom Access; Cash Advances unchanged.
            if ($module === "ACCOUNTING_PAYMENTS" && ordesk_is_cash_management_team()) return "MANAGE";
        }

        // V2.970: CEO Approvals is always on for every logged-in user; CEO/Admin read (decide = ca_can_decide), others submit.
        // V2.1047 LOG Approvals: the LOG approver has no LGT desk; the CEO has no LOG desk; Admin reads both.
        if ($module === "LOG_APPROVALS" && $targetUser === $currentUser) {
            if (!ordesk_is_logged_in() || ordesk_is_ceo()) return "NONE";
            return (ordesk_is_log_approver() || ordesk_is_admin()) ? "VIEW" : "MANAGE";
        }

        if ($module === "CEO_APPROVALS" && $targetUser === $currentUser) {
            if (!ordesk_is_logged_in()) return "NONE";
            if (ordesk_is_log_approver()) return "NONE";
            return (ordesk_is_ceo() || ordesk_is_admin()) ? "VIEW" : "MANAGE";
        }

        // Admin Tickets: always on for every logged-in user (System Admin reads); per-ticket rules live in helpers/admin_tickets.php.
        if ($module === "ADMIN_TICKETS" && $targetUser === $currentUser) {
            if (!ordesk_is_logged_in()) return "NONE";
            return ordesk_is_admin() ? "VIEW" : "MANAGE";
        }

        // Charges billing flow: every logged-in user may submit charges; per-row scope is enforced in charges_monitoring.php.
        if ($module === "CHARGES_SUBMIT" && $targetUser === $currentUser) {
            return ordesk_is_logged_in() ? "MANAGE" : "NONE";
        }

        // System Admin is never restricted by custom permission rows.
        if ($targetUser === $currentUser && ordesk_is_admin()) return "MANAGE";

        // PATCH 361: System Support stays visible to every logged-in user, but only
        // System Admin and MIS support staff receive support-operator actions.
        if ($module === "SYSTEM_SUPPORT" && $targetUser === $currentUser && ordesk_is_logged_in()) {
            return ordesk_is_system_support_operator() ? "MANAGE" : "VIEW";
        }

        // PATCH V2 389: Charges Dashboard is a shared analytics surface. Audit/System
        // Admin keep management controls; ADL, HR, MIS, and Billing receive read-only access.
        // This rule is evaluated before custom module rows so those departments do not lose
        // the dashboard when System Admin has enabled Custom Access for the account.
        if ($module === "CHARGES_DASHBOARD" && $targetUser === $currentUser) {
            if (ordesk_is_admin() || ordesk_is_audit_team()) return "MANAGE";
            if (ordesk_is_staff_department([
                "ADL",
                "HR",
                "MIS",
                "MANAGEMENT INFORMATION SYSTEM",
                "MANAGEMENT INFORMATION SYSTEMS",
                "BILLING",
                "BILLING AND COLLECTION"
            ])) return "VIEW";
            return "NONE";
        }

        // PATCH V2 405: configured Card Approval approvers must retain their approval queue
        // even when the account uses Custom Access. Routing assignment is the source of truth.
        if ($module === "CARD_TICKETING" && $targetUser === $currentUser && ordesk_is_card_special_approver()) {
            return "MANAGE";
        }

        $catalog = ordesk_module_catalog();
        $rows = ordesk_user_module_access_rows($targetUser, $db);
        if (in_array("NONE", $rows, true) && array_key_exists($module, $catalog) && empty($catalog[$module]["always_on"])) {
            // V2.1060: the saved rows win (an explicit No Access stays No Access). Only the user's OWN team calendar is always on, and modules never saved for this user follow the role/section default.
            $teamCal = ($module === "MIS_CALENDAR" || $module === "ADMIN_CALENDAR");
            if ($targetUser === $currentUser && ($teamCal || !isset($rows[$module])) && ordesk_legacy_can_access_module($module)) return "MANAGE";
            return $rows[$module] ?? "NONE";
        }

        // The role/department default always wins (an extra never downgrades it); otherwise only an added extra opens the module.
        if ($targetUser === $currentUser && ordesk_legacy_can_access_module($module)) return "MANAGE";
        return ordesk_module_grantable($module) ? ($rows[$module] ?? "NONE") : "NONE";
    }
}

if (!function_exists("ordesk_can_access_module")) {
    function ordesk_can_access_module($module) {
        return ordesk_module_access_level($module) !== "NONE";
    }
}

if (!function_exists("ordesk_can_manage_module")) {
    function ordesk_can_manage_module($module) {
        return ordesk_module_access_level($module) === "MANAGE";
    }
}

if (!function_exists("ordesk_user_allowed_modules")) {
    function ordesk_user_allowed_modules($userId = null, $db = null) {
        $catalog = ordesk_module_catalog();
        $allowed = [];
        foreach ($catalog as $key => $meta) {
            if (!empty($meta["always_on"])) continue;
            $level = ordesk_module_access_level($key, $userId, $db);
            if ($level !== "NONE") {
                $meta["key"] = $key;
                $meta["access_level"] = $level;
                $allowed[$key] = $meta;
            }
        }
        return $allowed;
    }
}

/* Modules a role already has without any extra. The session is swapped only for the role rules; user_id stays, so the
   access-epoch check is untouched. HR's defaults are not catalog modules, so HR gets none here. */
if (!function_exists("ordesk_role_default_modules")) {
    function ordesk_role_default_modules($role, $department, $branch = "", $email = "") {
        $role = strtoupper(trim((string)$role));
        if ($role === "HR" || ordesk_is_hr_profile_department($department, $role)) return [];
        $keep = $_SESSION;
        $_SESSION["role"] = $role;
        $_SESSION["department"] = strtoupper(trim((string)$department));
        $_SESSION["branch"] = (string)$branch;
        $_SESSION["email"] = (string)$email;
        $dept = $_SESSION["department"];
        $reportsLinked = in_array($role, ["CEO", "STOCK_CONTROL", "STOCK_CONTROL_VIEWER"], true)
            || ($role === "RETAIL" && strtoupper((string)$branch) === "SWASIA")
            || (in_array($role, ["STAFF", "MANAGER", "TC"], true)
                && !in_array($dept, ["ACCOUNTING", "CASH MANAGEMENT", "AUDIT", "ADMIN OFFICE", "CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true)
                && !($role === "MANAGER" && $dept === "MANPOWER PLANNING") && !($role === "TC" && $dept === "PMMD"));
        $out = [];
        foreach (ordesk_module_catalog() as $key => $meta) {
            if (!empty($meta["always_on"]) || !empty($meta["tc_only"]) || !empty($meta["closed"])) continue;
            // Reports is a default only where the role menu links it (the sidebar never repeats a link either way).
            if ($key === "REPORTS" && !$reportsLinked) continue;
            if (ordesk_legacy_can_access_module($key)) $out[] = $key;
        }
        $_SESSION = $keep;
        return $out;
    }
}

/* The signed-in user's "Added Modules": saved extras the role does not already have. None for restricted accounts. */
if (!function_exists("ordesk_user_added_modules")) {
    function ordesk_user_added_modules() {
        $rows = ordesk_user_module_access_rows();
        if (!$rows || in_array("NONE", $rows, true)) return []; // restricted, or inert old rows on an HR account
        $have = ordesk_role_default_modules(ordesk_raw_role(), ordesk_current_department(), ordesk_current_branch(), $_SESSION["email"] ?? "");
        $out = [];
        foreach (ordesk_module_catalog() as $key => $meta) {
            if (($rows[$key] ?? "NONE") === "NONE" || !ordesk_module_grantable($key) || in_array($key, $have, true)) continue;
            $out[$key] = $meta + ["key" => $key, "access_level" => $rows[$key]];
        }
        return $out;
    }
}

/* PATCH 357: Custom-access notification filtering. Legacy notification generation can stay
   role-aware, while custom users only receive events for modules that System Admin assigned. */
if (!function_exists("ordesk_notification_permission_module")) {
    function ordesk_notification_permission_module($notificationModule) {
        $map = [
            "JOBS" => "JOBS_TICKETING",
            "POUCH" => "POUCH_DELIVERY",
            "STOCKREQ" => "STOCK_REQUESTS",
            "STOCKTRANSFER" => "STOCK_TRANSFERS",
            "SUPPLIES" => "ADMIN_SUPPLIES",
            "DISPLAY" => "DISPLAY_ASSETS",
            "BILLING" => "BILLING",
            "CARD" => "CARD_TICKETING",
            "HR" => "HR_REQUESTS",
            "HR_INVENTORY" => "HR_INVENTORY",
            "CREATIVES" => "CREATIVES",
            "CREATIVE_MATERIALS" => "SECURE_STORAGE",
            "AUDIT" => "AUDIT",
            "AUDIT_ADJUSTMENTS" => "AUDIT",
            "SYSTEM_SUPPORT" => "SYSTEM_SUPPORT",
            "PERMIT_FILES" => "PERMIT_FILES",
            "ACCOUNTING" => "ACCOUNTING_PAYMENTS",
            "ACCOUNTING_CA" => "ACCOUNTING_CASH_ADVANCE",
            "ACCOUNTING_CAL" => "ACCOUNTING_CALENDAR",
            "ACCOUNTING_CON" => "ACCOUNTING_CONTRACTS",
            "CHARGES" => "CHARGES_SUBMIT",
            "CEO_APPROVALS" => "CEO_APPROVALS",
            "LOG_APPROVALS" => "LOG_APPROVALS",
            "ADMIN_TICKETS" => "ADMIN_TICKETS",
        ];
        $key = strtoupper(trim((string)$notificationModule));
        return $map[$key] ?? "";
    }
}

if (!function_exists("ordesk_filter_notification_snapshot_for_access")) {
    function ordesk_filter_notification_snapshot_for_access($snapshot) {
        if (!is_array($snapshot) || !ordesk_user_has_custom_module_access()) return $snapshot;

        $filtered = [];
        foreach ((array)($snapshot["items"] ?? []) as $item) {
            // V2.1080: personal calendar, already limited to its owner by the collector; not an assignable module.
            if (($item["module"] ?? "") === "MY_CALENDAR") { $filtered[] = $item; continue; }
            $permissionModule = ordesk_notification_permission_module($item["module"] ?? "");
            if ($permissionModule === "") continue;
            $level = ordesk_module_access_level($permissionModule);
            if ($level === "NONE") continue;
            if ($level === "VIEW" && $permissionModule !== "SYSTEM_SUPPORT") {
                $item["actionable"] = false;
                $item["action_label"] = "View";
            }
            $filtered[] = $item;
        }

        $moduleCounts = [];
        $actionableCount = 0;
        $unreadCount = 0;
        foreach ($filtered as $item) {
            if (!empty($item["actionable"])) {
                $actionableCount++;
                $module = strtoupper((string)($item["module"] ?? ""));
                if ($module !== "") $moduleCounts[$module] = intval($moduleCounts[$module] ?? 0) + 1;
            }
            if (empty($item["is_read"])) $unreadCount++;
        }

        $moduleRevisions = [];
        foreach ((array)($snapshot["module_revisions"] ?? []) as $notificationModule => $revision) {
            $permissionModule = ordesk_notification_permission_module($notificationModule);
            if ($permissionModule !== "" && ordesk_module_access_level($permissionModule) !== "NONE") {
                $moduleRevisions[$notificationModule] = $revision;
            }
        }

        $snapshot["items"] = $filtered;
        $snapshot["actionable_count"] = $actionableCount;
        $snapshot["unread_count"] = $unreadCount;
        $snapshot["module_counts"] = $moduleCounts;
        $snapshot["module_revisions"] = $moduleRevisions;
        $snapshot["hash"] = sha1(json_encode([
            "feedback_unavailable" => !empty($snapshot["feedback_unavailable"]),
            "items" => array_map(function ($item) {
                return array_merge([$item["event_key"] ?? "", !empty($item["is_read"]), $item["updated_at"] ?? "", !empty($item["actionable"]), $item["days_remaining"] ?? null], ($item["module"] ?? "") === "MY_CALENDAR" ? [$item["title"]] : []);
            }, $filtered),
            "module_revisions" => $moduleRevisions,
        ]));
        return $snapshot;
    }
}

if (!function_exists("ordesk_forbidden")) {
    function ordesk_forbidden($message = "Your account does not have access to this page.") {
        $ordeskErrorMessage = $message;
        require __DIR__ . "/../403.php";
        exit;
    }
}

if (!function_exists("ordesk_not_found")) {
    function ordesk_not_found($message = "The page or file you requested could not be found.") {
        $ordeskErrorMessage = $message;
        require __DIR__ . "/../404.php";
        exit;
    }
}

if (!function_exists("ordesk_require_admin")) {
    function ordesk_require_admin() {
        ordesk_require_login();
        if (!ordesk_is_admin()) {
            ordesk_forbidden("Only system administrators can open this admin page.");
        }
    }
}

if (!function_exists("ordesk_require_module_access")) {
    function ordesk_require_module_access($module, $message = "") {
        ordesk_require_login();
        if (!ordesk_can_access_module($module)) {
            ordesk_forbidden($message !== "" ? $message : "Your account does not have access to this ORDESK module.");
        }
    }
}

if (!function_exists("ordesk_require_module_manage_on_post")) {
    function ordesk_require_module_manage_on_post($module, $message = "") {
        if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") return;
        if (!ordesk_can_manage_module($module)) {
            ordesk_forbidden($message !== "" ? $message : "Your account has view-only access to this module.");
        }
    }
}

/* PATCH V2 400: Generic Branch <-> Billing request/dispatch ticketing is temporarily disabled.
 * Jobs Billing, Card Approvals, and BSR Ticketing remain active.
 * Keep this centralized so the feature can be restored later without rebuilding role logic.
 */
if (!function_exists("ordesk_generic_billing_requests_enabled")) {
    function ordesk_generic_billing_requests_enabled() {
        return false;
    }
}

// V2.688: effective workspace role only; no permission inheritance from the admin actor.
function ordesk_can_manage_audit_personnel() {
    return ordesk_is_logged_in() && ((ordesk_current_department() === 'AUDIT' && in_array(ordesk_raw_role(), ['TC','MANAGER'], true)) || ordesk_parent_manager_covers(['AUDIT']));
}
function ordesk_require_audit_personnel() {
    ordesk_require_login();
    if (ordesk_can_manage_audit_personnel()) return;
    http_response_code(403);
    if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false) {
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'message'=>'Audit TC / Audit Manager access required.']); exit;
    }
    ordesk_forbidden('Audit TC / Audit Manager access required.');
}
// V2.965: Admin Section Directory owners, effective workspace role only (mirror of the Audit rule).
function ordesk_can_manage_admin_office_personnel() {
    return ordesk_is_logged_in() && ((ordesk_current_department() === 'ADMIN OFFICE' && in_array(ordesk_raw_role(), ['TC','MANAGER'], true)) || ordesk_parent_manager_covers(['ADMIN OFFICE']));
}
function ordesk_require_admin_office_personnel() {
    ordesk_require_login();
    if (ordesk_can_manage_admin_office_personnel()) return;
    http_response_code(403);
    if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false) {
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'message'=>'Admin Section TC / Admin Section Manager access required.']); exit;
    }
    ordesk_forbidden('Admin Section TC / Admin Section Manager access required.');
}
// V2.967: MIS Directory owners (3 MIS department aliases), or the Manpower Planning Manager.
function ordesk_can_manage_mis_personnel() {
    return ordesk_is_logged_in() && ((in_array(ordesk_current_department(), ['MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS'], true) && in_array(ordesk_raw_role(), ['TC','MANAGER'], true)) || ordesk_parent_manager_covers(['MIS']));
}
function ordesk_require_mis_personnel() {
    ordesk_require_login();
    if (ordesk_can_manage_mis_personnel()) return;
    http_response_code(403);
    if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false) {
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'message'=>'MIS TC / MIS Manager access required.']); exit;
    }
    ordesk_forbidden('MIS TC / MIS Manager access required.');
}
