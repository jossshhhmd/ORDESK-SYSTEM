<?php
global $conn; // no-op at top level; binds the DB handle when included from inside a function (helpers/admin_control.php)
/* PATCH V2 408: Card Approval attention badges + Billing Notifications navigation. */
/* PATCH V2 399: Stock Control sidebar separates OFJI Jobs, Quotations, and BackJobs. */
/* PATCH V2 389: Shared Charges Dashboard sidebar access for ADL, HR, MIS, and Billing. */
/* PATCH V2 371: Branch Stock Requests badge includes Barcode Requests needing correction. */
/* PATCH 362: MIS Support gains audited User Workspace Control and dynamic Support Access banner. */
/* PATCH 361: System Admin + MIS share the System Support staff navigation and queue badges. */
/* PATCH 357: Dynamic custom module navigation from System Admin permissions. */
/* PATCH 355: Restore System Support navigation/notifications after later Stock Control sidebar overlays. */
/* PATCH 322: Stock Request / Pouch live badge sync cache version. */
/* PATCH 321: For Reimbursement navigation and action badges. */
/* PATCH 314 preserved: Audit Dashboard navigation. */
/* PATCH 313: Stock Reports navigation for Stock Control and Manager oversight. */
/* PATCH 363: Merge MIS delegated User Control + workspace access into one sidebar entry. */
/* PATCH 307: Dedicated Manager Oversight sidebar for Pouch, Jobs, Approvals, Reports, Notifications, and Telegram. */
/* PATCH 310: Stock Control Inventory navigation. */
/* PATCH 303: Stock Requests + Manager Telegram approval navigation. */
/* PATCH 301: ADL Branch Reports sidebar — read-only Jobs + Pouch reports across six branch groups. */
/* PATCH 300: Add direct Cancelled Jobs history navigation for Goldsmith-enabled Job users. */
/* PATCH 297: Exclude terminal Goldsmith cancellations from active sidebar badges. */
/* PATCH 290: Promote the approved clean white sidebar UI to all ORDESK roles while preserving each role's existing menus, access, links, badges, and workflows. */
/* PATCH 289: System Admin white-sidebar logo refresh using the approved white-safe ORDESK brand asset. */
/* PATCH 288: Remove the System Admin logo background plate while retaining the official ORDESK logo asset. */
/* PATCH 287: Restore official ORDESK logo/brand asset in System Admin sidebar. */
/* PATCH 286: System Admin-only clean enterprise sidebar visual redesign. */
/* PATCH 266: Persistent OMOA / SW Asia Goldsmith reminder badges until completion. */
/* PATCH 265: OMOA notification/badge coverage for available SW Asia Goldsmith Jobs */
/* PATCH 256: Global dashboard navigation is labeled Home across ORDESK roles. */
/* PATCH 247: Stock Control Reports-Only viewer sidebar and notification isolation. */
/* PATCH 234: Billing Reports direct navigation */
/* PATCH 230: Global attachment/file preview for all ORDESK upload fields */
/* PATCH 223: Live-domain-safe notification sync and cache-busted client */
/* PATCH 218: Fully Paid immediate Billing badges and payment-fix actions */
/* PATCH 217: Billing all-branch active Jobs monitoring link */
/* PATCH 212: Raw Quotations count only as Stock Control approvals, never Goldsmith processing */
/* PATCH 210: Quotation badges follow Stock Control approval and Branch conversion */
/* PATCH 207: Unified Job / BackJob / converted-Quotation payment badges */
/* PATCH 206: Billing second-payment count uses pending receipt rows, not workflow stage */
/* PATCH 205: Billing second-payment badge and direct review menu */
/* PATCH 204: OGAL Goldsmith visibility is progress-only; no OFJI processing ownership */
/* PATCH 201: visible Jobs parent badge, role-based action notifications, and simplified Branch menu */
/* PATCH 200: OGAL sidebar uses OFJI / Stock Control Goldsmith queues and badges */
/* PATCH 198: Direct Goldsmith Routing Sidebar + Stock Control Shadow View */
/* PATCH 187: Audit Charges Monitoring compact sidebar; categories stay inside Records */
/* PATCH 186: Audit Charges Monitoring separate entry/bulk/records navigation */
/* PATCH 184: PMMD Telegram links */
/* PATCH 183: Admin Office Supplies + ADL sidebar */
/* PATCH 179: PMMD Mobile Pouch Courier Sidebar */
/* PATCH 178: Goldsmith Accomplishment Tracking Sidebar */
/* PATCH 173: Hide Billing/Audit Submenu for SM users */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 107: Sidebar Direct Access Guard
- Prevents sidebar.php from rendering as a standalone page
- Keeps normal include behavior unchanged
*/

$__ordeskSidebarExecutedDirectly = realpath($_SERVER["SCRIPT_FILENAME"] ?? "") === realpath(__FILE__);
if ($__ordeskSidebarExecutedDirectly) {
    require_once __DIR__ . "/helpers/bootstrap.php";
    ordesk_start_session();

    if (empty($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }

    header("Location: dashboard.php");
    exit;
}

/*
PATCH 148: Billing Check Submenu Visible Badge Hard Fix
PATCH 147: Billing Check Submenu Badge Deep Sync
PATCH 141: SM Process Submenu Badge
PATCH 140: Branch Approved Quotation Notification
PATCH 137: SM Quotation Badge Same-Source Count Fix
PATCH 136: SM Quotation Notification Robust Count
PATCH 135: SM Quotation Approval Notification Badge
PATCH 127: Branch For Receive Badge Cleanup
PATCH 124: Branch Jobs Payment Notification Badges
PATCH 114: BackJobs Billing Done Links
PATCH 74: SM Sidebar Remove Billing Modules Badges
Ocampo's Operations Hub
- Standard sidebar UI for all roles
- Role-based menus
- Profile edit link
*/

require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/goldsmith.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/admin_user_control.php";

if (!function_exists("sb_h")) {
    function sb_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

if (!function_exists("sb_active")) {
    function sb_active($page) {
        $current = basename($_SERVER["PHP_SELF"] ?? "");
        return $current === $page ? "active" : "";
    }
}

if (!function_exists("sb_is_page")) {
    function sb_is_page($page) {
        $current = basename($_SERVER["PHP_SELF"] ?? "");
        return $current === $page;
    }
}

if (!function_exists("sb_jobs_is_backjob")) {
    function sb_jobs_is_backjob() {
        $raw = strtolower(trim((string)($_GET["ticket_type"] ?? $_GET["type"] ?? "")));
        return in_array($raw, ["backjob", "backjobs", "back_job"], true);
    }
}

if (!function_exists("sb_jobs_is_quotation")) {
    function sb_jobs_is_quotation() {
        $raw = strtolower(trim((string)($_GET["ticket_type"] ?? $_GET["type"] ?? "")));
        return in_array($raw, ["quotation", "quotations", "quote", "qtn"], true);
    }
}

if (!function_exists("sb_initial")) {
    function sb_initial($name, $email = "") {
        $source = trim((string)$name) !== "" ? trim((string)$name) : trim((string)$email);
        return strtoupper(substr($source, 0, 1) ?: "U");
    }
}

if (!function_exists("sb_svg_path")) {
    function sb_svg_path($name) {
        $icons = [
            "dashboard" => '<path d="M4 13h6V4H4v9Z"></path><path d="M14 20h6V4h-6v16Z"></path><path d="M4 20h6v-3H4v3Z"></path>',
            "pouch" => '<path d="M7 8V6a5 5 0 0 1 10 0v2"></path><path d="M5 8h14l-1 12H6L5 8Z"></path><path d="M9 12h6"></path>',
            "display" => '<path d="M6 3h12l4 6-10 12L2 9l4-6Z"></path><path d="M11 3 8 9l4 12 4-12-3-6"></path><path d="M2 9h20"></path>',
            "billing" => '<path d="M7 3h10v18H7V3Z"></path><path d="M9 7h6"></path><path d="M9 11h6"></path><path d="M9 15h3"></path>',
            "approval" => '<path d="M9 3h6v3H9z"></path><path d="M16 4h2a1 1 0 0 1 1 1v15a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h2"></path><path d="m9 14 2 2 4-4"></path>',
            "card" => '<rect x="3" y="5" width="18" height="14" rx="3"></rect><path d="M3 10h18"></path><path d="M7 15h3"></path><path d="M14 15h3"></path>',
            "jobs" => '<path d="M8 4h8l2 2v14H6V6l2-2Z"></path><path d="M9 10h6"></path><path d="M9 14h6"></path><path d="M9 18h4"></path>',
            "creative" => '<path d="M12 3l2.4 4.9 5.4.8-3.9 3.8.9 5.4L12 15.4 7.2 18l.9-5.4-3.9-3.8 5.4-.8L12 3Z"></path><path d="M4 21h16"></path>',
            "audit" => '<path d="M9 3h6l1 2h3v16H5V5h3l1-2Z"></path><path d="M9 12l2 2 4-5"></path><path d="M8 18h8"></path>',
            "layaway" => '<path d="M5 7h14v12H5V7Z"></path><path d="M8 7V5h8v2"></path><path d="M8 12h8"></path>',
            "reports" => '<path d="M4 19V5"></path><path d="M8 19v-7"></path><path d="M12 19V9"></path><path d="M16 19v-4"></path><path d="M20 19V3"></path>',
            "cleanup" => '<path d="M3 6h18"></path><path d="M8 6V4h8v2"></path><path d="M7 6l1 14h8l1-14"></path><path d="M10 11v5"></path><path d="M14 11v5"></path>',
            "masterlist" => '<path d="M8 6h13"></path><path d="M8 12h13"></path><path d="M8 18h13"></path><path d="M3 6h.01"></path><path d="M3 12h.01"></path><path d="M3 18h.01"></path>',
            "calendar" => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4"></path><path d="M8 3v4"></path><path d="M3 10h18"></path><path d="M8 14h2"></path><path d="M14 14h2"></path><path d="M8 17h2"></path>',
            "inventory" => '<path d="M4 7 12 3l8 4-8 4-8-4Z"></path><path d="M4 7v10l8 4 8-4V7"></path><path d="M12 11v10"></path>',
            "ticket" => '<path d="M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v3a2 2 0 1 0 0 4v3a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-3a2 2 0 1 0 0-4V7Z"></path><path d="M12 7v10"></path>',
            "notifications" => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"></path><path d="M10 21h4"></path>',
            "telegram" => '<path d="M22 2 9.7 14.3"></path><path d="m22 2-7.8 20-4.5-7.7L2 9.8 22 2Z"></path>',
            "history" => '<path d="M3 12a9 9 0 1 0 3-6.7"></path><path d="M3 4v5h5"></path><path d="M12 7v6l4 2"></path>',
            "requests" => '<path d="M8 4h8l4 4v12H4V4h4Z"></path><path d="M16 4v4h4"></path><path d="M8 13h8"></path><path d="M8 17h5"></path>',
            "users" => '<path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"></path><circle cx="9.5" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
            "profile" => '<path d="M20 21a8 8 0 0 0-16 0"></path><circle cx="12" cy="7" r="4"></circle>',
            "settings" => '<path d="M12 15.5A3.5 3.5 0 1 0 12 8a3.5 3.5 0 0 0 0 7.5Z"></path><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 1.55V21a2 2 0 0 1-4 0v-.05a1.7 1.7 0 0 0-1-1.55a1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 0 1 0-4h.05a1.7 1.7 0 0 0 1.55-1a1.7 1.7 0 0 0-.34-1.87l-.06-.06A2 2 0 1 1 7.03 4.2l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 0 1 4 0v.05a1.7 1.7 0 0 0 1 1.55a1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9c.2.6.78 1 1.55 1H21a2 2 0 0 1 0 4h-.05A1.7 1.7 0 0 0 19.4 15Z"></path>',
            "logout" => '<path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path><path d="M21 3v18"></path>',
            "default" => '<circle cx="12" cy="12" r="8"></circle><path d="M12 8v4l3 2"></path>'
        ];

        return $icons[$name] ?? $icons["default"];
    }
}

if (!function_exists("sb_icon")) {
    function sb_icon($name) {
        return '<span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . sb_svg_path($name) . '</svg></span>';
    }
}

if (!function_exists("sb_profile_icon")) {
    function sb_profile_icon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21a8 8 0 0 0-16 0"></path><circle cx="12" cy="7" r="4"></circle></svg>';
    }
}

if (!function_exists("sb_table_exists")) {
    function sb_table_exists($conn, $tableName) {
        if (!$conn) return false;

        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");

        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists("sb_column_exists")) {
    function sb_column_exists($conn, $tableName, $columnName) {
        if (!$conn) return false;

        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $safeColumn = mysqli_real_escape_string($conn, $columnName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");

        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists("sb_count_prepared")) {
    function sb_count_prepared($conn, $sql, $types = "", ...$params) {
        if (!$conn) return 0;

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
}

$sb_role = strtoupper($_SESSION["role"] ?? "");
$sb_department = strtoupper($_SESSION["department"] ?? "");
$sb_branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper($_SESSION["branch"] ?? "");
$sb_sc_tag = strtoupper($_SESSION["sc_tag"] ?? "");
$sb_full_name = $_SESSION["full_name"] ?? "";
$sb_email = $_SESSION["email"] ?? "";

$sb_is_admin = $sb_role === "ADMIN";
$sb_is_ceo = $sb_role === "CEO";
$sb_is_log = !$sb_is_admin && function_exists("ordesk_is_log_approver") && ordesk_is_log_approver(); // V2.1048 LOG boss: Home, LOG Approval, Admin Tickets, Contracts, System Support only (John 2026-12-16)
$sb_is_support_operator = function_exists("ordesk_is_system_support_operator") ? ordesk_is_system_support_operator() : $sb_is_admin;
$sb_is_mis = function_exists("ordesk_is_mis_team") ? ordesk_is_mis_team() : (($sb_role === "STAFF" || $sb_role === "MANAGER") && in_array($sb_department, ["MIS", "MANAGEMENT INFORMATION SYSTEM", "MANAGEMENT INFORMATION SYSTEMS"], true));
$sb_is_stock_viewer = $sb_role === "STOCK_CONTROL_VIEWER";
$sb_is_sm = $sb_is_admin || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : ($sb_role === "STOCK_CONTROL"));
$sb_is_branch = $sb_role === "RETAIL";
$sb_is_hr = $sb_role === "HR"; // access.php reads HR-department office accounts as HR
$sb_is_billing = function_exists("ordesk_is_billing_team") ? ordesk_is_billing_team() : (($sb_role === "STAFF" || $sb_role === "MANAGER") && in_array($sb_department, ["BILLING", "BILLING AND COLLECTION"], true));
$sb_generic_billing_requests_enabled = function_exists("ordesk_generic_billing_requests_enabled") ? ordesk_generic_billing_requests_enabled() : true;
$sb_is_admin_office = in_array($sb_role, ["STAFF", "MANAGER", "TC"], true) && $sb_department === "ADMIN OFFICE";
$sb_is_creatives = in_array($sb_role, ["STAFF", "MANAGER", "TC"], true) && in_array($sb_department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true);
$sb_is_audit = function_exists("ordesk_is_audit_team") ? ordesk_is_audit_team() : (($sb_role === "STAFF" || $sb_role === "MANAGER") && $sb_department === "AUDIT");
// V2.686: Audit Directory and My Audit Team are for the Audit Team Coordinator only (effective session role, same rule as the pages).
// Manpower Planning Manager (parent) keeps today's Audit TC sidebar, so she also lands in the Audit branch.
$sb_is_mp_mgr = function_exists("ordesk_parent_manager_covers") && ordesk_parent_manager_covers(["AUDIT", "ADMIN OFFICE", "MIS"]);
$sb_is_audit_tc = (function_exists("ordesk_can_manage_audit_personnel") && ordesk_can_manage_audit_personnel())
    || (function_exists("ordesk_parent_manager_covers") && ordesk_parent_manager_covers(["AUDIT"]));
// V2.1057: MIS + Admin Calendar links render right under Audit Calendar when that section is shown; otherwise at their old spot further down.
$sb_field_cal_done = false;
$sb_field_cal = function () use (&$sb_field_cal_done) { $sb_field_cal_done = true; ?>
    <?php /* MIS Calendar (calendar only, no Transpo): coordinators get the group, MIS staff one link; mirrors the Audit block. */
    if (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("MIS_CALENDAR")):
        $sb_mis_cal_coord = (function_exists("ordesk_can_manage_mis_personnel") && ordesk_can_manage_mis_personnel()) || (function_exists("ordesk_is_admin") && ordesk_is_admin());
        $sb_mis_cal_ws = $_GET['workspace'] ?? 'calendar';
        if ($sb_mis_cal_coord): ?>
    <details class="side-dropdown" <?php echo sb_is_page("mis_calendar.php") ? "open" : ""; ?>>
        <summary><span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">MIS Calendar</span></span><span class="chev">&#8964;</span></summary>
        <div class="side-submenu">
            <a href="mis_calendar.php?workspace=report" class="<?php echo sb_is_page("mis_calendar.php") && $sb_mis_cal_ws === 'report' ? 'active' : ''; ?>">Dashboard</a>
            <a href="mis_calendar.php?workspace=calendar" data-live-badge="MIS_CALENDAR_ALL" class="<?php echo sb_is_page("mis_calendar.php") && in_array($sb_mis_cal_ws, ['calendar', 'schedule', 'branches'], true) ? 'active' : ''; ?>">Summary Schedule</a>
            <a href="mis_calendar.php?view=dashboard&amp;workspace=create" class="<?php echo sb_is_page("mis_calendar.php") && $sb_mis_cal_ws === 'create' ? 'active' : ''; ?>">Schedule Creation</a>
            <a href="mis_calendar.php?workspace=records" class="<?php echo sb_is_page("mis_calendar.php") && $sb_mis_cal_ws === 'records' ? 'active' : ''; ?>">Records</a>
        </div>
    </details>
        <?php else: ?>
    <a href="mis_calendar.php" class="<?php echo sb_is_page("mis_calendar.php") ? "active" : ""; ?>">
        <span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">MIS Calendar</span></span>
    </a>
        <?php endif; ?>
    <?php endif; ?>

    <?php /* V2.1096 Telecom Expenses: right under MIS Calendar (MIS TC, Manpower Planning Manager, System Admin). */
    if (is_file(__DIR__ . "/helpers/telecom_expenses.php")) { require_once __DIR__ . "/helpers/telecom_expenses.php"; echo tem_sidebar_link($GLOBALS["conn"] ?? null); } ?>

    <?php /* Admin Calendar (Admin Office team): same pattern as MIS Calendar above; one global block covers every Admin Office menu copy. */
    if (function_exists("ordesk_can_access_module") && ordesk_can_access_module("ADMIN_CALENDAR")):
        $sb_adm_cal_coord = (function_exists("ordesk_can_manage_admin_office_personnel") && ordesk_can_manage_admin_office_personnel()) || (function_exists("ordesk_is_admin") && ordesk_is_admin());
        $sb_adm_cal_ws = $_GET['workspace'] ?? 'calendar';
        $sb_adm_cal_page = sb_is_page("admin_calendar.php") || sb_is_page("admin_time_off.php");
        if ($sb_adm_cal_coord): ?>
    <details class="side-dropdown" <?php echo $sb_adm_cal_page ? "open" : ""; ?>>
        <summary><span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Admin Calendar</span></span><span class="chev">&#8964;</span></summary>
        <div class="side-submenu">
            <a href="admin_calendar.php?workspace=report" class="<?php echo sb_is_page("admin_calendar.php") && $sb_adm_cal_ws === 'report' ? 'active' : ''; ?>">Dashboard</a>
            <a href="admin_calendar.php?workspace=calendar" data-live-badge="ADMIN_CALENDAR_ALL" class="<?php echo sb_is_page("admin_calendar.php") && in_array($sb_adm_cal_ws, ['calendar', 'schedule', 'branches'], true) ? 'active' : ''; ?>">Summary Schedule</a>
            <a href="admin_calendar.php?view=dashboard&amp;workspace=create" class="<?php echo sb_is_page("admin_calendar.php") && $sb_adm_cal_ws === 'create' ? 'active' : ''; ?>">Schedule Creation</a>
            <a href="admin_calendar.php?workspace=records" class="<?php echo sb_is_page("admin_calendar.php") && $sb_adm_cal_ws === 'records' ? 'active' : ''; ?>">Records</a>
        </div>
    </details>
        <?php else: ?>
    <a href="admin_calendar.php" data-live-badge="ADMIN_CALENDAR_ALL" class="<?php echo $sb_adm_cal_page ? "active" : ""; ?>">
        <span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Admin Calendar</span></span>
    </a>
        <?php endif; ?>
    <?php endif; ?>
<?php };
// Admin Section Directory and My Admin Section Team: Admin Office TC/Manager only (helpers/access.php).
$sb_is_admin_office_mgr = function_exists("ordesk_can_manage_admin_office_personnel") && ordesk_can_manage_admin_office_personnel() && !$sb_is_mp_mgr;
// MIS Directory and My MIS Team: MIS TC/Manager only; the parent manager gets the combined group instead.
$sb_is_mis_mgr = function_exists("ordesk_can_manage_mis_personnel") && ordesk_can_manage_mis_personnel() && !$sb_is_mp_mgr;
// V2.682: Adjustment New Entry / Bulk Entry are for System Admin only; the same rule as $armEntryAllowed in adjustment_report.php, which also closes them on the server.
// V2.684: effective session role only, so "System Admin acting as Audit 1" sees the Audit menu (no New Entry / Bulk Entry).
// V2.685: same trimmed role as $role in adjustment_report.php, plus a build marker that adjustment_report.php prints in its footer check.
$sb_adjustment_entry_allowed = strtoupper(trim((string)($_SESSION["role"] ?? ""))) === "ADMIN";
// Manpower Planning Manager: ONE dropdown for the three directories (Audit / Admin Office / MIS).
if (!function_exists("sb_mp_directory_group")) {
    function sb_mp_directory_group(): void {
        // Three entries only; each page carries its own Dashboard / Directory / My Team tabs.
        $sections = [
            ["Audit Directory", "audit_directory.php", "audit_team.php"],
            ["Admin Section", "admin_office_directory.php", "admin_office_team.php"],
            ["MIS Directory", "mis_directory.php", "mis_team.php"],
        ];
        $open = sb_is_page("org_chart.php");
        foreach ($sections as $s) { if (sb_is_page($s[1]) || sb_is_page($s[2])) { $open = true; } }
        echo '<details class="side-dropdown"' . ($open ? ' open' : '') . '><summary><span class="nav-left">' . sb_icon("users")
            . '<span class="nav-text">MP Directory</span></span><span class="chev">&#8964;</span></summary><div class="side-submenu">';
        echo '<a href="org_chart.php" class="' . (sb_is_page("org_chart.php") ? "active" : "") . '">Org Chart</a>';
        foreach ($sections as $s) {
            $on = sb_is_page($s[1]) || sb_is_page($s[2]);
            echo '<a href="' . $s[1] . '?view=dashboard" class="' . ($on ? "active" : "") . '">' . sb_h($s[0]) . '</a>';
        }
        echo '</div></details>';
    }
}
if (!defined("ORDESK_SIDEBAR_BUILD")) define("ORDESK_SIDEBAR_BUILD", "V2.685");
$sb_is_adl = in_array($sb_role, ["STAFF", "MANAGER", "TC"], true) && $sb_department === "ADL";
$sb_is_card_special_approver = function_exists("ordesk_is_card_special_approver") ? ordesk_is_card_special_approver() : false;
$sb_is_pmmd = function_exists("ordesk_is_pmmd_team") ? ordesk_is_pmmd_team() : (($sb_role === "STAFF" || $sb_role === "MANAGER") && in_array($sb_department, ["PMMD", "PMDD"], true));
$sb_is_pmmd_tc = function_exists("ordesk_is_pmmd_tc") && ordesk_is_pmmd_tc();
$sb_can_view_shared_charges_dashboard = !$sb_is_admin && !$sb_is_audit && ($sb_is_adl || $sb_is_mis || $sb_is_billing)
    && (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("CHARGES_DASHBOARD"));
$sb_is_sw_asia = $sb_is_branch && $sb_branch === "SWASIA";
$sb_manager_approver_email = function_exists("ordesk_env") ? strtolower(trim((string)ordesk_env("ORDESK_STOCK_MANAGER_APPROVER_EMAIL", ""))) : "";
$sb_is_manager_approver = function_exists("ordesk_is_manager_oversight")
    ? ordesk_is_manager_oversight()
    : ($sb_role === "MANAGER" && (($sb_manager_approver_email !== "" && strtolower(trim((string)$sb_email)) === $sb_manager_approver_email) || ($sb_manager_approver_email === "" && $sb_department === "ADMIN")));
$sb_is_manager_oversight = $sb_is_manager_approver;
$sb_has_custom_access = !$sb_is_admin && function_exists("ordesk_user_has_custom_module_access") && ordesk_user_has_custom_module_access();
$sb_custom_modules = $sb_has_custom_access && function_exists("ordesk_user_allowed_modules") ? ordesk_user_allowed_modules() : [];
$sb_added_modules = !$sb_is_admin && function_exists("ordesk_user_added_modules") ? ordesk_user_added_modules() : [];

$sb_workspace_label = "Workspace";
if ($sb_is_admin) {
    $sb_workspace_label = "System Admin";
} elseif ($sb_is_ceo) {
    $sb_workspace_label = "LGT • Executive";
} elseif ($sb_is_stock_viewer) {
    $sb_workspace_label = "Stock Control • Reports Only";
} elseif ($sb_is_sm) {
    $sb_workspace_label = "Stock Control" . ($sb_sc_tag ? " • " . $sb_sc_tag : "");
} elseif ($sb_is_pmmd) {
    $sb_workspace_label = "PMMD Courier";
} elseif ($sb_is_branch) {
    $sb_workspace_label = (function_exists("ordesk_branch_label") ? ordesk_branch_label($sb_branch) : ($sb_branch ?: "Branch")) . " Branch";
} elseif ($sb_is_hr) {
    $sb_workspace_label = ORDESK_HR_PROFILE_DEPTS[ordesk_hr_profile_home()];
} elseif ($sb_department !== "") {
    $sb_workspace_label = ucwords(strtolower(str_replace("/", " / ", $sb_department)));
}

$sb_pouch_pending_count = 0;
$sb_pmmd_low_count = 0;
$sb_display_pending_count = 0;
$sb_billing_pending_count = 0;
$sb_bsr_pending_count = 0;
$sb_booklet_pending_count = 0;
$sb_card_pending_count = 0;
$sb_hr_pending_count = 0;
$sb_audit_pending_count = 0;
$sb_creatives_pending_count = 0;
$sb_jobs_pending_count = 0;
$sb_jobtickets_pending_count = 0;
$sb_second_payment_pending_count = 0;
$sb_backjob_second_payment_pending_count = 0;
$sb_backjobs_pending_count = 0;
$sb_quotation_pending_count = 0;
$sb_branch_jobs_payment_count = 0;
$sb_branch_backjobs_payment_count = 0;
$sb_branch_jobs_payment_fix_count = 0;
$sb_branch_backjobs_payment_fix_count = 0;
$sb_branch_jobs_receive_count = 0;
$sb_branch_backjobs_receive_count = 0;
$sb_sm_pending_jobs_count = 0;
$sb_sm_process_jobs_count = 0;
$sb_sm_final_jobs_count = 0;
$sb_goldsmith_assigned_count = 0;
$sb_goldsmith_monitor_attention_count = 0;
$sb_ofji_jobs_attention_count = 0;
$sb_omoa_sw_asia_support_count = 0;
$sb_jobs_actionable_count = 0;
$sb_supply_pending_count = 0;
$sb_stock_request_pending_count = 0;
$sb_barcode_pending_count = 0;
$sb_certificate_pending_count = 0;
$sb_stock_transfer_pending_count = 0;
$sb_reimbursement_pending_count = 0;

if (isset($conn)) {
    if (sb_table_exists($conn, "office_supply_requests")) {
        if ($sb_is_adl) {
            $sb_supply_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status = 'PENDING_ADL_APPROVAL'");
        } elseif ($sb_is_admin_office) {
            $sb_supply_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status IN ('ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE')");
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_supply_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE branch = ? AND status IN ('ADL_REJECTED','RETURNED_FOR_REVISION','RELEASED','PARTIALLY_RELEASED')", "s", $sb_branch);
        } elseif ($sb_is_sm && !$sb_is_admin) {
            $sb_supply_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE branch='STOCK CONTROL' AND requested_by=? AND status IN ('RELEASED','PARTIALLY_RELEASED')", "i", intval($_SESSION['user_id'] ?? 0));
        } elseif ($sb_is_admin) {
            $sb_supply_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM office_supply_requests WHERE status IN ('ADMIN_PENDING','PENDING_ADL_APPROVAL','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED')");
        }
    }

    if (sb_table_exists($conn, "stock_requests")) {
        if ($sb_is_admin) {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE status NOT IN ('COMPLETED','CANCELLED','MANAGER_DECLINED') AND NOT (request_type='STOCK_DOCUMENT' AND status<>'PENDING_MANAGER_APPROVAL')");
        } elseif ($sb_is_manager_approver && $sb_is_admin_office) {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE (request_type IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT') AND status='PENDING_MANAGER_APPROVAL') OR (request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','READY_FOR_RELEASE'))");
        } elseif ($sb_is_manager_approver) {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE request_type IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT') AND status='PENDING_MANAGER_APPROVAL'");
        } elseif ($sb_is_sm) {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE (request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND status IN ('SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','STOCK_PREPARING')) OR (request_type='STOCK_REPLENISHMENT' AND status='RELEASED')");
        } elseif ($sb_is_admin_office) {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','READY_FOR_RELEASE')");
        } elseif ($sb_is_branch && $sb_branch !== '') {
            $sb_stock_request_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_requests WHERE branch=? AND status='MANAGER_DECLINED' AND updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", "s", $sb_branch);
        }
    }

    /* PATCH V2 369: only Stock Control/Admin actionable Barcode Requests add to the Stock Requests badge. */
    if (sb_table_exists($conn, "barcode_requests")) {
        if ($sb_is_admin) {
            $sb_barcode_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM barcode_requests WHERE status IN ('NEW','PREPARING','READY')");
        } elseif ($sb_is_sm) {
            $sb_barcode_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM barcode_requests WHERE status IN ('NEW','PREPARING','READY')");
        } elseif ($sb_is_branch && $sb_branch !== '') {
            $sb_barcode_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM barcode_requests WHERE branch=? AND status='NEEDS_CORRECTION'", "s", $sb_branch);
        }
        $sb_stock_request_pending_count += $sb_barcode_pending_count;
    }

    /* V2.1011: Certificate Requests share the Stock Requests badge; ONE "needs action" definition (helpers/certificate_actions.php) also drives the bell + list chip. */
    if (sb_table_exists($conn, "certificate_requests")) {
        require_once __DIR__ . '/helpers/certificate_actions.php';
        if ($sb_is_admin || $sb_is_sm) {
            $sb_certificate_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM certificate_requests WHERE " . certificate_action_where(true));
        } elseif ($sb_is_branch && $sb_branch !== '') {
            $sb_certificate_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM certificate_requests WHERE branch=? AND " . certificate_action_where(false), "s", $sb_branch);
        }
        $sb_stock_request_pending_count += $sb_certificate_pending_count;
    }

    // V2.699: unknown feedback counts never imply zero; recovery obligations share list SQL.
    if (ordesk_can_manage_module('STOCK_REQUESTS') && ($sb_is_admin || $sb_is_sm || ($sb_is_branch && $sb_branch!==''))) {
        require_once __DIR__.'/helpers/barcode_feedback.php';
        $feedbackAttention=bfi_attention($conn,$sb_is_admin || $sb_is_sm,$sb_branch,true);
        if($feedbackAttention===null) $sb_feedback_count_unknown=true;
        else { $sb_stock_request_pending_count+=$feedbackAttention; $sb_barcode_pending_count+=$feedbackAttention; }
    }

    // Stock Transfer: same rules as sttr_action_where() in helpers/stock_transfers.php (inline so every page does not load the helper).
    if (($sb_is_branch || $sb_is_sm) && sb_table_exists($conn, "stock_transfers")) {
        $sb_st_loc = $sb_is_sm ? "SM" : $sb_branch;
        $sb_st_own = "((status='REQUESTED' AND from_loc=?) OR (status='FOR_RECEIVING' AND to_loc=?))";
        if ($sb_is_admin) $sb_stock_transfer_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_transfers WHERE status IN ('PENDING_VERIFY','RECEIVED')");
        elseif ($sb_is_sm) $sb_stock_transfer_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_transfers WHERE status IN ('PENDING_VERIFY','RECEIVED') OR $sb_st_own", "ss", $sb_st_loc, $sb_st_loc);
        elseif ($sb_st_loc !== "") $sb_stock_transfer_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_transfers WHERE $sb_st_own", "ss", $sb_st_loc, $sb_st_loc);
    }

    if (sb_table_exists($conn, "stock_reimbursements")) {
        if ($sb_is_admin) {
            $sb_reimbursement_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_reimbursements WHERE status IN ('PENDING_MANAGER_APPROVAL','PENDING_ADMIN_OFFICE_APPROVAL','RETURNED_FOR_CORRECTION')");
        } elseif ($sb_is_manager_oversight) {
            $sb_reimbursement_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_reimbursements WHERE status='PENDING_MANAGER_APPROVAL'");
        } elseif ($sb_is_admin_office) {
            $sb_reimbursement_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_reimbursements WHERE status='PENDING_ADMIN_OFFICE_APPROVAL'");
        } elseif ($sb_is_sm) {
            $sb_reimbursement_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM stock_reimbursements WHERE status='RETURNED_FOR_CORRECTION' AND requested_by=?", "i", intval($_SESSION["user_id"] ?? 0));
        }
    }

    if ($sb_is_pmmd_tc && sb_table_exists($conn, "pmmd_materials")) {
        $sb_pmmd_low_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM pmmd_materials WHERE is_archived=0 AND current_qty <= min_qty");
    }

    if (sb_table_exists($conn, "pouches")) {
        if ($sb_is_pmmd) {
            $sb_pouch_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM pouches WHERE status IN ('FOR_PMMD_PICKUP', 'IN_TRANSIT')"
            );
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_pouch_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM pouches WHERE target_branch = ? AND status IN ('FOR_RECEIVE', 'HANDED_OVER')",
                "s",
                $sb_branch
            );
        } elseif ($sb_is_sm) {
            // Stock Control needs badges for incoming receiving plus request-linked Drafts waiting for dispatch.
            $sbDraftClause = sb_column_exists($conn,"pouches","request_linked")
                ? " OR (source_branch='SM' AND current_branch='SM' AND request_linked=1 AND status='DRAFT')"
                : "";
            $sb_pouch_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM pouches WHERE (target_branch='SM' AND source_branch<>'SM' AND status IN ('SENT_TO_SM','HANDED_OVER'))" . $sbDraftClause
            );
        } elseif ($sb_is_admin) {
            $sb_pouch_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM pouches WHERE status IN ('FOR_PMMD_PICKUP', 'IN_TRANSIT', 'HANDED_OVER', 'SENT_TO_SM', 'FOR_RECEIVE')"
            );
        }
    }

    if (sb_table_exists($conn, "display_assets")) {
        if ($sb_is_branch && $sb_branch !== "") {
            $sb_display_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM display_assets WHERE assigned_branch = ? AND status = 'FOR_RECEIVE'",
                "s",
                $sb_branch
            );
        } elseif ($sb_is_admin || $sb_is_sm || $sb_is_creatives) {
            $sb_display_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM display_assets WHERE status = 'FOR_RETURN'" . ($sb_is_admin ? "" : ($sb_is_creatives ? " AND sc_tag NOT IN ('SC1','SC2','SC3','SC4')" : " AND sc_tag IN ('SC1','SC2','SC3','SC4')"))
            );
        }
    }

    if (sb_table_exists($conn, "billing_tickets")) {
        $sb_has_ticket_type = sb_column_exists($conn, "billing_tickets", "ticket_type");
        $sb_general_type_where = $sb_has_ticket_type ? " AND COALESCE(ticket_type,'GENERAL')='GENERAL'" : "";
        if ($sb_is_billing || $sb_is_admin) {
            $sb_billing_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM billing_tickets WHERE status IN ('PENDING', 'READY FOR DISPATCH', 'IN TRANSIT')" . $sb_general_type_where
            );
            if ($sb_has_ticket_type) {
                $sb_bsr_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(*) AS total FROM billing_tickets WHERE (ticket_type='BSR' AND status IN ('PENDING','SUBMITTED','UNDER REVIEW','APPROVED','RECEIVED')) OR (ticket_type='BSR_FORM_REQUEST' AND status IN ('PENDING','RECEIVED'))"
                );
            }
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_billing_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM billing_tickets WHERE receiver = ? AND status IN ('READY FOR DISPATCH', 'IN TRANSIT')" . $sb_general_type_where,
                "s",
                $sb_branch
            );
            if ($sb_has_ticket_type) {
                $sb_bsr_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(*) AS total FROM billing_tickets WHERE sender_branch=? AND ((ticket_type='BSR' AND status='NEED REVISION') OR (ticket_type='BSR_FORM_REQUEST' AND status='FORM SENT'))",
                    "s",
                    $sb_branch
                );
            }
        }
    }


    if (sb_table_exists($conn, "booklet_used_submissions") && sb_table_exists($conn, "booklet_requests")) {
        if ($sb_is_billing || $sb_is_admin) {
            $sb_booklet_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE status='FOR_VERIFICATION'");
            $sb_booklet_pending_count += sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM booklet_requests WHERE status IN ('PENDING','ISSUE_REPORTED') OR (status='PARTIALLY_RELEASED' AND released_qty<requested_qty)");
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_booklet_pending_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM booklet_used_submissions WHERE branch=? AND status='RETURNED_FOR_CORRECTION'", "s", $sb_branch);
            $sb_booklet_pending_count += sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM booklet_requests r WHERE r.branch=? AND r.status IN ('PARTIALLY_RELEASED','RELEASED') AND EXISTS (SELECT 1 FROM booklet_request_ranges rr WHERE rr.request_id=r.id AND rr.received_at IS NULL)", "s", $sb_branch);
        }
    }

    if (sb_table_exists($conn, "billing_card_tickets")) {
        $sb_has_card_payments = sb_table_exists($conn, "billing_card_ticket_payments");
        $sb_has_card_approvers = sb_table_exists($conn, "billing_card_approval_approvers");
        $sb_uid_card = intval($_SESSION['user_id'] ?? 0);

        if (($sb_is_adl || $sb_is_card_special_approver) && $sb_has_card_payments) {
            /*
             * PATCH V2 408: Card Approval badge is an attention queue, not only a personal assignment count.
             * - Every ADL user who can monitor Card Approval sees pending ADL-routed tickets.
             * - Cash approvers see their mapped CASH queue (with the legacy Angel/Alice fallback until configured).
             * This keeps the sidebar badge aligned with the list the user can actually see.
             */
            if ($sb_is_adl) {
                $sb_card_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(DISTINCT p.ticket_id) AS total FROM billing_card_ticket_payments p JOIN billing_card_tickets t ON t.id=p.ticket_id WHERE p.approval_group='ADL_APPROVER' AND p.approval_status='PENDING' AND t.status NOT IN ('DECLINED','CANCELLED')"
                );
            } elseif ($sb_has_card_approvers && $sb_uid_card > 0) {
                $sb_card_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(DISTINCT p.ticket_id) AS total FROM billing_card_ticket_payments p JOIN billing_card_approval_approvers a ON a.approval_group=p.approval_group AND a.user_id=? AND a.active=1 JOIN billing_card_tickets t ON t.id=p.ticket_id WHERE p.approval_status='PENDING' AND t.status NOT IN ('DECLINED','CANCELLED')",
                    "i",
                    $sb_uid_card
                );
            }

            $sb_cash_group_configured = $sb_has_card_approvers ? sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM billing_card_approval_approvers WHERE approval_group='CASH_APPROVER' AND active=1") > 0 : false;
            if ($sb_card_pending_count <= 0 && $sb_is_card_special_approver && !$sb_is_adl && !$sb_cash_group_configured) {
                $sb_name_upper = strtoupper(trim((string)($_SESSION['full_name'] ?? '')));
                if (strpos($sb_name_upper, 'ANGEL') !== false || strpos($sb_name_upper, 'ALICE') !== false) {
                    $sb_card_pending_count = sb_count_prepared($conn, "SELECT COUNT(DISTINCT p.ticket_id) AS total FROM billing_card_ticket_payments p JOIN billing_card_tickets t ON t.id=p.ticket_id WHERE p.approval_group='CASH_APPROVER' AND p.approval_status='PENDING' AND t.status NOT IN ('DECLINED','CANCELLED')");
                }
            }
        } elseif ($sb_is_billing || $sb_is_admin) {
            // Billing monitors all unresolved new requests plus unfinished legacy records.
            $sb_card_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')"
            );
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_card_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM billing_card_tickets WHERE request_branch = ? AND status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')",
                "s",
                $sb_branch
            );
        }
    }

    if (sb_table_exists($conn, "hr_tickets")) {
        if ($sb_is_admin) {
            $sb_hr_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM hr_tickets WHERE status = 'OPEN'"
            );
        }
    }

    if (sb_table_exists($conn, "audit_charges")) {
        if ($sb_is_audit || $sb_is_admin) {
            $sb_audit_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM audit_charges WHERE status IN ('FOR_REVIEW', 'BRANCH_RESPONDED')"
            );
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_audit_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM audit_charges WHERE assigned_branch = ? AND status IN ('SENT_TO_BRANCH', 'FOR_CORRECTION')",
                "s",
                $sb_branch
            );
        }
    }

    if (sb_table_exists($conn, "creative_requests")) {
        if ($sb_is_creatives || $sb_is_admin) {
            $sb_creatives_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM creative_requests WHERE status IN ('PENDING', 'RETURNED', 'INSTALLED')"
            );
        } elseif ($sb_is_branch && $sb_branch !== "") {
            $sb_creatives_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM creative_requests WHERE request_branch = ? AND status IN ('IN_TRANSIT', 'RETURNED')",
                "s",
                $sb_branch
            );
        }
    }

    if (sb_table_exists($conn, "job_tickets")) {
        if ($sb_is_branch && $sb_branch !== "") {
            // PATCH 197: Branch release badge is based on Billing-cleared, originating-Branch records.
            $sb_converted_quotation_where = "(COALESCE(source_quotation_no,'') <> '' OR COALESCE(source_quotation_id,0) > 0)";
            $sb_payment_pending_exclusion = sb_table_exists($conn, "job_payment_updates")
                ? " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id = job_tickets.id AND pu.status = 'PENDING')"
                : "";
            $sb_waiting_final_payment_where = sb_column_exists($conn, "job_tickets", "partial_payment_stage")
                ? "COALESCE(partial_payment_stage,'') = 'WAITING_FINAL_PAYMENT'"
                : "0 = 1";
            $sb_ready_for_receive_stage_where = sb_column_exists($conn, "job_tickets", "partial_payment_stage")
                ? "(COALESCE(partial_payment_stage,'') = '' OR COALESCE(partial_payment_stage,'') = 'READY_FOR_BRANCH_RECEIVE')"
                : "1 = 1";
            $sb_jobtickets_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE request_branch = ?
                   AND COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION')
                   AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')
                   AND billing_date IS NOT NULL
                   AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))" . $sb_payment_pending_exclusion,
                "s",
                $sb_branch
            );
            $sb_branch_jobs_receive_count = $sb_jobtickets_pending_count;
            $sb_backjobs_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND COALESCE(ticket_type, 'JOB') = 'BACKJOB' AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING','WAITING_FINAL_PAYMENT')",
                "s",
                $sb_branch
            );
            $sb_branch_backjobs_receive_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND COALESCE(ticket_type, 'JOB') = 'BACKJOB' AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE') AND billing_date IS NOT NULL AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))",
                "s",
                $sb_branch
            );
            $sb_branch_jobs_payment_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE request_branch = ?
                   AND COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION')
                   AND (($sb_converted_quotation_where AND COALESCE(status,'') IN ('WAITING_FINAL_PAYMENT','RELEASED_TO_BRANCH','FOR_BRANCH_RECEIVE','BRANCH_RECEIVED')) OR $sb_waiting_final_payment_where)
                   AND COALESCE(balance,0) > 0
                   AND COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')" . $sb_payment_pending_exclusion,
                "s",
                $sb_branch
            );
            $sb_branch_backjobs_payment_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND COALESCE(ticket_type, 'JOB') = 'BACKJOB' AND COALESCE(status,'') IN ('WAITING_FINAL_PAYMENT','RELEASED_TO_BRANCH','FOR_BRANCH_RECEIVE','BRANCH_RECEIVED') AND COALESCE(balance,0) > 0 AND COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')" . $sb_payment_pending_exclusion,
                "s",
                $sb_branch
            );
            $sb_branch_jobs_payment_fix_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND COALESCE(ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION') AND UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') AND UPPER(COALESCE(billing_status,'')) = 'PAYMENT NEEDS FIX' AND UPPER(COALESCE(status,'')) <> 'CANCELLED' AND billing_date IS NULL",
                "s",
                $sb_branch
            );
            $sb_branch_backjobs_payment_fix_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND COALESCE(ticket_type,'JOB') = 'BACKJOB' AND UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID') AND UPPER(COALESCE(billing_status,'')) = 'PAYMENT NEEDS FIX' AND UPPER(COALESCE(status,'')) <> 'CANCELLED' AND billing_date IS NULL",
                "s",
                $sb_branch
            );
            // PATCH 210: approved quotations go back to the originating Branch ready for Job conversion.
            $sb_quotation_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE request_branch = ?
                   AND (COALESCE(ticket_type, 'JOB') = 'QUOTATION' OR UPPER(COALESCE(job_no,'')) LIKE 'QTN-%')
                   AND COALESCE(status, '') IN ('QTN_APPROVED','QTN_CLIENT_APPROVED')",
                "s",
                $sb_branch
            );
            if (in_array($sb_branch, ["OFAR", "OMOA", "OBIC", "SWASIA"], true)) {
                $sb_goldsmith_assigned_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(*) AS total FROM job_tickets WHERE REPLACE(REPLACE(UPPER(TRIM(COALESCE(process_goldsmith,''))),' ',''),'-','') = REPLACE(REPLACE(UPPER(TRIM(?)),' ',''),'-','') AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED' AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'",
                    "s",
                    $sb_branch
                );
                if ($sb_branch === "OMOA") {
                    // PATCH 266: keep SW Asia support Jobs in the OMOA action/bell count while
                    // they are Pending or In Progress, including Jobs already handled by OMOA.
                    // Completion routes the parent Job out of these statuses, clearing the count.
                    $sb_omoa_sw_asia_support_count = sb_count_prepared(
                        $conn,
                        "SELECT COUNT(*) AS total FROM job_tickets WHERE REPLACE(REPLACE(UPPER(TRIM(COALESCE(process_goldsmith,''))),' ',''),'-','')='SWASIA' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED' AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'"
                    );
                }
            } elseif ($sb_branch === "OGAL") {
                // Informational progress count only: OGAL does not own the OFJI processing action.
                $sb_goldsmith_assigned_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(*) AS total
                     FROM job_tickets
                     WHERE UPPER(TRIM(COALESCE(request_branch,''))) = ?
                       AND UPPER(TRIM(COALESCE(process_goldsmith,''))) = 'OFJI'
                       AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')
                       AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'
                       AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'",
                    "s",
                    $sb_branch
                );
                $sb_goldsmith_monitor_attention_count = 0;
            }
        } elseif ($sb_is_sm || $sb_is_admin) {
            // PATCH 141: keep SM submenu badges specific so users can see exactly where action is needed.
            $sb_sm_pending_jobs_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION') AND status = 'FOR_GOLDSMITH' AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'"
            );
            $sb_sm_process_jobs_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL')
                   AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')
                   AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'
                   AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'"
            );
            $sb_goldsmith_monitor_attention_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')
                   AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')
                   AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
                   AND (
                        UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) IN ('UNABLE_TO_COMPLETE')
                        OR (due_date IS NOT NULL AND due_date < CURDATE())
                   )"
            );
            // PATCH V2 968: Stock Control Work Queue badge = the My Queue total on the page (OFJI jobs + open quotations).
            $sb_stock_wq_count = $sb_sm_process_jobs_count + sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets
                 WHERE COALESCE(ticket_type,'JOB')='QUOTATION'
                   AND COALESCE(status,'') IN ('QTN_SENT_TO_SM','QTN_CATEGORY_CORRECTION','QTN_APPROVED','QTN_CLIENT_APPROVED')"
            );
            $sb_sm_final_jobs_count = 0;
            $sb_jobtickets_pending_count = $sb_sm_process_jobs_count;
            $sb_backjobs_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type, 'JOB') = 'BACKJOB' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING','WAITING_FINAL_PAYMENT') AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'"
            );
            $sb_quotation_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM job_tickets
                 WHERE (COALESCE(ticket_type, 'JOB') = 'QUOTATION' OR UPPER(COALESCE(job_no,'')) LIKE 'QTN-%')
                   AND COALESCE(converted_job_id,0) = 0
                   AND COALESCE(converted_job_no,'') = ''
                   AND COALESCE(status, '') IN ('QTN_SENT_TO_SM','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING')"
            );

            // PATCH 137: fallback uses the same broad recognition used by the Quotation page.
            // This keeps the SM sidebar badge visible even when old rows have mixed status/source formats.
            if ($sb_quotation_pending_count <= 0) {
                $sb_quotation_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(*) AS total
                     FROM job_tickets
                     WHERE (
                        REPLACE(UPPER(COALESCE(ticket_type, '')), ' ', '_') IN ('QUOTATION','QUOTE','QTN')
                        OR REPLACE(UPPER(COALESCE(source, '')), ' ', '_') IN ('QUOTATION','QUOTE','QTN')
                        OR UPPER(COALESCE(job_no, '')) LIKE 'QTN-%'
                     )
                     AND COALESCE(converted_job_id,0) = 0
                     AND COALESCE(converted_job_no,'') = ''
                     AND REPLACE(UPPER(COALESCE(status, '')), ' ', '_') IN ('QTN_SENT_TO_SM','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING')"
                );
            }
        } elseif ($sb_is_billing) {
            // PATCH 146: Keep the Billing submenu badge synced with the visible For Billing Check rows.
            // Converted Quotation jobs can have a JOB number while still carrying an older QUOTATION ticket_type,
            // so regular job counts must include JOB-* records and only exclude actual QTN-* quotation records.
            $sb_regular_job_record_where = "(
                (COALESCE(ticket_type, 'JOB') NOT IN ('BACKJOB','QUOTATION') OR UPPER(COALESCE(job_no,'')) LIKE 'JOB-%')
                AND UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
            )";
            $sb_backjob_record_where = "(COALESCE(ticket_type, 'JOB') = 'BACKJOB' OR UPPER(COALESCE(job_no,'')) LIKE 'BJOB-%')";
            $sb_first_payment_stage_where = sb_column_exists($conn, "job_tickets", "partial_payment_stage")
                ? "COALESCE(partial_payment_stage,'') = 'FIRST_PAYMENT_VERIFICATION' OR "
                : "";
            $sb_pending_second_payment_exclusion = sb_table_exists($conn, "job_payment_updates")
                ? " AND NOT EXISTS (
                        SELECT 1
                        FROM job_payment_updates spu
                        WHERE spu.job_id = job_tickets.id
                          AND spu.status = 'PENDING'
                    )"
                : "";
            $sb_billing_action_where = "(
                (UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')
                 AND billing_date IS NULL
                 AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK'))
                OR $sb_first_payment_stage_where
                (
                    COALESCE(status,'') IN ('FOR_BILLING','FOR_VERIFICATION')
                    AND (
                        billing_date IS NULL
                        OR UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK')
                        OR REPLACE(UPPER(COALESCE(payment_status,'')), ' ', '_') IN ('PENDING_PAYMENT','PARTIAL_PAYMENT','FOR_COLLECTION','FOR_VERIFICATION','UNPAID','PARTIAL')
                        OR COALESCE(status,'') = 'FOR_VERIFICATION'
                    )
                )
            )";
            $sb_jobtickets_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE " . $sb_regular_job_record_where . " AND " . $sb_billing_action_where . $sb_pending_second_payment_exclusion
            );
            $sb_backjobs_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE " . $sb_backjob_record_where . " AND " . $sb_billing_action_where . $sb_pending_second_payment_exclusion
            );
            if (sb_table_exists($conn, "job_payment_updates")) {
                $sb_second_payment_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(DISTINCT p.job_id) AS total
                     FROM job_payment_updates p
                     JOIN job_tickets j ON j.id = p.job_id
                     WHERE p.status = 'PENDING'
                       AND COALESCE(j.ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION')"
                );
                $sb_backjob_second_payment_pending_count = sb_count_prepared(
                    $conn,
                    "SELECT COUNT(DISTINCT p.job_id) AS total
                     FROM job_payment_updates p
                     JOIN job_tickets j ON j.id = p.job_id
                     WHERE p.status = 'PENDING'
                       AND COALESCE(j.ticket_type,'JOB') = 'BACKJOB'"
                );
            }
            $sb_quotation_pending_count = sb_count_prepared(
                $conn,
                "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type,'JOB') = 'QUOTATION' AND status = 'FOR_BILLING'"
            );
        }

        $sb_jobs_pending_count = $sb_jobtickets_pending_count + $sb_second_payment_pending_count + $sb_backjob_second_payment_pending_count + $sb_backjobs_pending_count + $sb_quotation_pending_count + $sb_branch_jobs_payment_count + $sb_branch_backjobs_payment_count;
    }

}

// PATCH 201: the Jobs parent badge shows unique work that needs the signed-in user's action.
// Monitoring-only records are excluded except problem/overdue warnings for the OFJI group.
if ($sb_is_branch) {
    $sb_jobs_actionable_count = intval($sb_branch_jobs_receive_count)
        + intval($sb_branch_backjobs_receive_count)
        + intval($sb_branch_jobs_payment_count)
        + intval($sb_branch_backjobs_payment_count)
        + intval($sb_branch_jobs_payment_fix_count)
        + intval($sb_branch_backjobs_payment_fix_count)
        + intval($sb_quotation_pending_count)
        + ($sb_branch === "OGAL" ? 0 : intval($sb_goldsmith_assigned_count))
        + ($sb_branch === "OMOA" ? intval($sb_omoa_sw_asia_support_count) : 0);
    $sb_jobs_pending_count = $sb_jobs_actionable_count;
} elseif ($sb_is_sm && !$sb_is_admin && isset($conn)) {
    // A problem record may also be in My Queue. Count distinct IDs to avoid duplicate parent badges.
    $sb_jobs_actionable_count = sb_count_prepared(
        $conn,
        "SELECT COUNT(DISTINCT id) AS total
         FROM job_tickets
         WHERE (
             UPPER(COALESCE(job_no,'')) LIKE 'QTN-%'
             AND COALESCE(converted_job_id,0) = 0
             AND COALESCE(converted_job_no,'') = ''
             AND status IN ('QTN_SENT_TO_SM','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','FOR_BILLING')
         ) OR (
             UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
             AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFJI','OGAL')
             AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')
             AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'
         ) OR (
             UPPER(COALESCE(job_no,'')) NOT LIKE 'QTN-%'
             AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA','OGAL')
             AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')
             AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) <> 'CANCELLED'
             AND (
                 UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')), ' ', '_')) IN ('UNABLE_TO_COMPLETE')
                 OR (due_date IS NOT NULL AND due_date < CURDATE())
             )
         )"
    );
    $sb_jobs_pending_count = $sb_jobs_actionable_count;
} else {
    $sb_jobs_actionable_count = intval($sb_jobs_pending_count);
}

// PATCH 137: when already on Quotation Monitoring, trust the page's own computed pending count too.
// This prevents the sidebar from showing zero while the page cards correctly show Sent to SM records.
if ($sb_is_sm && sb_is_page("jobs_ticketing.php") && sb_jobs_is_quotation()) {
    if (isset($pendingJobs) && intval($pendingJobs) > $sb_quotation_pending_count) {
        $sb_quotation_pending_count = intval($pendingJobs);
    }
    if ($sb_quotation_pending_count > 0 && $sb_jobs_pending_count < $sb_quotation_pending_count) {
        $sb_jobs_pending_count = $sb_quotation_pending_count;
    }
}

// PATCH 197: When sidebar is included on Jobs Billing, trust the page's own card count too.
// This prevents the main menu and Billing submenu badges from disagreeing.
if ($sb_is_billing && sb_is_page("jobs_ticketing.php") && !sb_jobs_is_backjob() && !sb_jobs_is_quotation()) {
    if (isset($billingJobs) && intval($billingJobs) > $sb_jobtickets_pending_count && $sb_is_billing) {
        $sb_jobtickets_pending_count = intval($billingJobs);
    }
    $sb_jobs_pending_count = $sb_jobtickets_pending_count + $sb_second_payment_pending_count + $sb_backjob_second_payment_pending_count + $sb_backjobs_pending_count + $sb_quotation_pending_count + $sb_branch_jobs_payment_count + $sb_branch_backjobs_payment_count;
}

// PATCH 147: Billing submenu badge deep sync.
// Root cause of the repeated issue: the parent Jobs Billing badge can be non-zero
// while the For Billing Check submenu uses a narrower counter. Keep a separate
// display count for the submenu and sync it with the page's own Billing Check card
// when jobs_ticketing.php is open. This affects UI badges only, not workflow.
$sb_billing_check_submenu_count = intval($sb_jobtickets_pending_count);
if ($sb_is_billing) {
    if (isset($billingJobs)) {
        $sb_billing_check_submenu_count = max($sb_billing_check_submenu_count, intval($billingJobs));
    }

    // Safe fallback: if Jobs Billing has pending items and there are no BackJob or
    // quotation-only items counted, the pending item belongs to For Billing Check.
    if ($sb_billing_check_submenu_count <= 0 && intval($sb_jobs_pending_count) > 0 && (intval($sb_second_payment_pending_count) + intval($sb_backjob_second_payment_pending_count)) <= 0 && intval($sb_backjobs_pending_count) <= 0 && intval($sb_quotation_pending_count) <= 0) {
        $sb_billing_check_submenu_count = intval($sb_jobs_pending_count);
    }
}

function sb_badge($count) {
    if (intval($count) <= 0) return "";
    return '<span class="nav-badge">' . intval($count) . '</span>';
}

function sb_warning_badge($count) {
    if (intval($count) <= 0) return "";
    return '<span class="nav-badge nav-warning-badge" title="Needs attention" aria-label="' . intval($count) . ' record(s) need attention">!</span>';
}

$sb_supply_badge = sb_badge($sb_supply_pending_count);
$sb_stock_request_badge = !empty($sb_feedback_count_unknown)
    ? '<span class="nav-badge nav-warning-badge" title="Installation feedback count unavailable" aria-label="Installation feedback count unavailable">!</span>'
    : sb_badge($sb_stock_request_pending_count);
$sb_stock_transfer_badge = sb_badge($sb_stock_transfer_pending_count);
$sb_reimbursement_badge = sb_badge($sb_reimbursement_pending_count);
$sb_pouch_badge = sb_badge($sb_pouch_pending_count);
$sb_display_badge = sb_badge($sb_display_pending_count);
$sb_billing_badge = sb_badge($sb_billing_pending_count);
$sb_bsr_badge = sb_badge($sb_bsr_pending_count);
$sb_booklet_badge = sb_badge($sb_booklet_pending_count);
/* PATCH V2 369: Barcode Requests live inside Stock Requests for Branch and Stock Control. */
$sb_branch_billing_group_badge = sb_badge(intval($sb_billing_pending_count) + intval($sb_bsr_pending_count) + intval($sb_booklet_pending_count));
$sb_card_badge = sb_badge($sb_card_pending_count);
$sb_hr_badge = sb_badge($sb_hr_pending_count);
$sb_audit_badge = sb_badge($sb_audit_pending_count);
$sb_creatives_badge = sb_badge($sb_creatives_pending_count);
$sb_jobs_badge = sb_badge($sb_jobs_pending_count);
$sb_findings_badge = "";
if ($sb_is_billing && !empty($conn)) {
    try {
        require_once __DIR__ . "/helpers/live_notifications.php";
        $sb_findings_badge = sb_badge(count(ordesk_live_unread_admin_edit_keys($conn, intval($_SESSION["user_id"] ?? 0))));
    } catch (Throwable $e) { $sb_findings_badge = ""; }
}
$sb_jobtickets_badge = sb_badge($sb_jobtickets_pending_count);
$sb_second_payment_badge = sb_badge($sb_second_payment_pending_count);
$sb_backjob_second_payment_badge = sb_badge($sb_backjob_second_payment_pending_count);
$sb_billing_check_submenu_badge = sb_badge($sb_billing_check_submenu_count ?? $sb_jobtickets_pending_count);

// PATCH 149: final server-side hard fallback.
// The parent Jobs Billing badge is already correct on screen, so the For Billing Check submenu
// must mirror it when no more specific submenu badge was produced. This is UI badge only.
if ($sb_is_billing && intval($sb_second_payment_pending_count) <= 0 && trim((string)$sb_billing_check_submenu_badge) === '' && trim((string)$sb_jobs_badge) !== '') {
    $sb_billing_check_submenu_count = max(intval($sb_billing_check_submenu_count ?? 0), intval($sb_jobs_pending_count ?? 0));
    $sb_billing_check_submenu_badge = str_replace('class="nav-badge"', 'class="nav-badge submenu-force-badge"', $sb_jobs_badge);
}
// PATCH 148: hard-sync Billing Check submenu badge with the parent Jobs Billing count.
// If the parent Jobs Billing menu already knows there is 1 regular job needing Billing,
// the For Billing Check submenu must show the same visible badge. This is UI only.
if ($sb_is_billing) {
    $sb_force_billing_check_count = intval($sb_billing_check_submenu_count ?? 0);
    if ($sb_force_billing_check_count <= 0) {
        $sb_force_billing_check_count = max(intval($sb_jobtickets_pending_count), intval($sb_jobs_pending_count) - intval($sb_second_payment_pending_count) - intval($sb_backjob_second_payment_pending_count) - intval($sb_backjobs_pending_count) - intval($sb_quotation_pending_count));
    }
    if ($sb_force_billing_check_count > 0) {
        $sb_billing_check_submenu_count = $sb_force_billing_check_count;
        $sb_billing_check_submenu_badge = '<span class="nav-badge submenu-force-badge">' . intval($sb_force_billing_check_count) . '</span>';
    }
}
$sb_backjobs_badge = sb_badge($sb_backjobs_pending_count + $sb_branch_backjobs_payment_count + $sb_branch_backjobs_payment_fix_count);
$sb_quotation_badge = sb_badge($sb_quotation_pending_count);
$sb_branch_jobs_payment_badge = sb_badge($sb_branch_jobs_payment_count);
$sb_branch_jobs_receive_badge = sb_badge($sb_branch_jobs_receive_count);
$sb_sm_pending_jobs_badge = sb_badge($sb_sm_pending_jobs_count);
$sb_sm_process_jobs_badge = sb_badge($sb_sm_process_jobs_count);
$sb_sm_final_jobs_badge = sb_badge($sb_sm_final_jobs_count);
$sb_goldsmith_assigned_badge = sb_badge($sb_goldsmith_assigned_count);
$sb_goldsmith_monitor_attention_badge = sb_warning_badge($sb_goldsmith_monitor_attention_count);
$sb_ofji_jobs_attention_badge = sb_warning_badge($sb_ofji_jobs_attention_count);

// patch-v2.805: one support pending definition; unavailable is explicit.
require_once __DIR__ . '/helpers/system_support.php';
$sb_support_pending_count = isset($conn) && $conn ? ss_pending_count($conn) : null;
$sb_support_badge = $sb_support_pending_count===null ? '<span class="badge" title="Support pending count unavailable">Unavailable</span>' : sb_badge($sb_support_pending_count);
if ($sb_has_custom_access) {
    // Custom users only receive actionable badges from modules where System Admin granted Manage.
    $sb_notifications_pending_count = intval($sb_support_pending_count);
    if (ordesk_can_manage_module("POUCH_DELIVERY")) $sb_notifications_pending_count += intval($sb_pouch_pending_count);
    if (ordesk_can_manage_module("ADMIN_SUPPLIES")) $sb_notifications_pending_count += intval($sb_supply_pending_count);
    if (ordesk_can_manage_module("STOCK_REQUESTS")) $sb_notifications_pending_count += intval($sb_stock_request_pending_count);
    if (ordesk_can_manage_module("STOCK_TRANSFERS")) $sb_notifications_pending_count += intval($sb_stock_transfer_pending_count);
    if (ordesk_can_manage_module("JOBS_TICKETING") || ordesk_can_manage_module("GOLDSMITH_ACCOMPLISHMENTS")) $sb_notifications_pending_count += intval($sb_jobs_actionable_count);
    if (ordesk_can_manage_module("DISPLAY_ASSETS")) $sb_notifications_pending_count += intval($sb_display_pending_count);
    if (ordesk_can_manage_module("BILLING")) $sb_notifications_pending_count += intval($sb_billing_pending_count) + intval($sb_bsr_pending_count);
    // Card Approval notifications are also relevant to monitoring-only ADL/Billing users.
    if (ordesk_can_access_module("CARD_TICKETING")) $sb_notifications_pending_count += intval($sb_card_pending_count);
    if (ordesk_can_manage_module("HR_REQUESTS")) $sb_notifications_pending_count += intval($sb_hr_pending_count);
    if (ordesk_can_manage_module("AUDIT") || ordesk_can_manage_module("CHARGES_MONITORING")) $sb_notifications_pending_count += intval($sb_audit_pending_count);
    if (ordesk_can_manage_module("CREATIVES")) $sb_notifications_pending_count += intval($sb_creatives_pending_count);
} else {
    $sb_notifications_pending_count = intval($sb_pouch_pending_count)
        + intval($sb_supply_pending_count)
        + intval($sb_stock_request_pending_count)
        + intval($sb_stock_transfer_pending_count)
        + intval($sb_jobs_actionable_count)
        + intval($sb_display_pending_count)
        + intval($sb_billing_pending_count)
        + intval($sb_bsr_pending_count)
        + intval($sb_card_pending_count)
        + intval($sb_hr_pending_count)
        + intval($sb_audit_pending_count)
        + intval($sb_creatives_pending_count)
        + intval($sb_support_pending_count);
}
// Intern V2.745: include unread Permit Files reminders in the initial bell count.
if (ordesk_can_access_module("PERMIT_FILES")) {
    try {
        require_once __DIR__ . "/helpers/live_notifications.php";
        require_once __DIR__ . "/helpers/document_expiry.php";
        $permitItems = [];
        ordesk_add_permit_expiry_notifications($conn, $permitItems);
        $readKeys = [];
        if ($permitItems && ordesk_live_table_exists($conn, "ordesk_notification_reads")) {
            $keys = array_keys($permitItems);
            $marks = implode(",", array_fill(0, count($keys), "?"));
            foreach (ordesk_live_rows($conn, "SELECT event_key FROM ordesk_notification_reads WHERE user_id=? AND event_key IN ($marks)", "i" . str_repeat("s", count($keys)), (int)($_SESSION["user_id"] ?? 0), ...$keys) as $read) $readKeys[$read["event_key"]] = true;
        }
        foreach ($permitItems as $key => $item) if (!isset($readKeys[$key])) $sb_notifications_pending_count++;
    } catch (Throwable $e) {
        error_log("PERMIT reminder count: " . $e->getMessage());
    }
}
// Charges billing flow badge: Billing/Admin = SUBMITTED, submitter scope = RETURNED. Audit/ADL bells are info only, so no double count.
try {
    if (!function_exists('acm_actor')) require_once __DIR__ . '/helpers/charges_monitoring.php';
    $sbAcm = acm_actor();
    $sbAcmWhere = in_array($sbAcm['kind'], ['ADMIN', 'BILLING'], true) ? "c.billing_status='SUBMITTED'"
        : ($sbAcm['kind'] === 'AUDIT' ? "c.billing_status='RETURNED' AND c.created_by=" . intval($sbAcm['uid'])
        : (in_array($sbAcm['kind'], ['', 'ADL'], true) ? '' : "c.billing_status='RETURNED' AND " . acm_scope_where($conn, $sbAcm)));
    if ($sbAcmWhere !== '' && ($sbAcmRes = @mysqli_query($conn, "SELECT COUNT(*) FROM audit_charge_monitoring c WHERE {$sbAcmWhere}"))) $sb_notifications_pending_count += intval(mysqli_fetch_row($sbAcmRes)[0] ?? 0);
} catch (Throwable $e) { /* billing_status not migrated yet: no badge */ }
$sb_notifications_badge = !empty($sb_feedback_count_unknown) ? $sb_stock_request_badge : sb_badge($sb_notifications_pending_count);

$sb_current_page = basename($_SERVER["PHP_SELF"] ?? "");
?>

<script>
    (function () {
        try {
            if (localStorage.getItem("ordeskSidebarCollapsed") === "1") {
                document.documentElement.classList.add("ordesk-sidebar-collapsed");
            }
        } catch (error) {
            // Keep sidebar usable even when storage is blocked.
        }
    })();

    // PATCH 147 fail-safe: if PHP count and visible page card ever disagree,
    // copy the Billing Check card count into the For Billing Check submenu badge.
    document.addEventListener("DOMContentLoaded", function () {
        var billingLink = document.querySelector('[data-sidebar-badge-target="billing-check"]');
        if (!billingLink) return;

        var currentBadge = billingLink.querySelector(".nav-badge");
        var currentCount = currentBadge ? parseInt(currentBadge.textContent || "0", 10) || 0 : 0;
        var serverCount = parseInt(billingLink.getAttribute("data-server-count") || "0", 10) || 0;
        var parentCount = parseInt(billingLink.getAttribute("data-parent-count") || "0", 10) || 0;
        var cardCount = 0;
        document.querySelectorAll(".stat-card, .summary-card, .metric-card, .dashboard-card, .card").forEach(function (card) {
            var text = (card.textContent || "").replace(/\s+/g, " ").trim().toLowerCase();
            if (text.indexOf("billing check") !== -1) {
                var numMatch = text.match(/billing check\s*(\d+)/i) || text.match(/(\d+)\s*needs billing check/i);
                if (numMatch) cardCount = Math.max(cardCount, parseInt(numMatch[1], 10) || 0);
            }
        });
        var finalCount = Math.max(currentCount, serverCount, parentCount, cardCount);
        if (finalCount > 0 && !currentBadge) {
            var badge = document.createElement("span");
            badge.className = "nav-badge submenu-force-badge";
            badge.textContent = String(finalCount);
            billingLink.appendChild(badge);
        } else if (finalCount > currentCount && currentBadge) {
            currentBadge.textContent = String(finalCount);
            currentBadge.classList.add("submenu-force-badge");
        }
    });
</script>

<style>
    .sidebar {
        width: 260px !important;
        height: auto !important; /* V2.981: top+bottom fill the screen incl. the content-box padding (100vh + padding pushed Profile/Logout 38-48px below the screen) */
        bottom: 0 !important;
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        background: linear-gradient(180deg, #2e5dbd 0%, #244a95 100%) !important;
        color: #fff !important;
        padding: 24px 18px !important;
        overflow-y: auto !important;
        z-index: 1000 !important;
        box-shadow: 8px 0 30px rgba(15, 35, 80, 0.12) !important;
        transition: width .18s ease, padding .18s ease !important;
    }

    .sidebar * {
        box-sizing: border-box !important;
        font-family: Arial, sans-serif !important;
        letter-spacing: normal !important;
    }

    .sidebar::-webkit-scrollbar {
        width: 8px;
    }

    .sidebar::-webkit-scrollbar-thumb {
        background: rgba(255,255,255,0.22);
        border-radius: 999px;
    }

    .sidebar .brand-block {
        margin-bottom: 14px;
        padding: 2px 0 4px;
    }

    .sidebar .brand-row {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .sidebar .brand-logo {
        display: flex !important;
        align-items: center !important;
        justify-content: flex-start !important;
        width: 100% !important;
        min-height: auto !important;
        height: auto !important;
        padding: 0 !important;
        margin: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    .sidebar .brand-row .brand-logo {
        width: auto !important;
        flex: 1 1 auto !important;
        min-width: 0 !important;
    }

    .sidebar .brand-logo:hover,
    .sidebar .brand-logo.active {
        background: transparent !important;
    }

    .sidebar .brand-full-logo {
        width: 100% !important;
        max-width: 210px !important;
        height: auto !important;
        object-fit: contain !important;
        display: block !important;
        filter: drop-shadow(0 6px 12px rgba(0,0,0,0.18));
    }

    .sidebar .brand-mini {
        width: 42px;
        height: 42px;
        border-radius: 14px;
        background: rgba(255,255,255,0.94);
        border: 1px solid rgba(255,255,255,0.34);
        color: #244a95;
        display: none;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        font-weight: 900;
        box-shadow: 0 8px 18px rgba(15,35,80,0.16);
        overflow: hidden;
    }

    .sidebar .brand-mini img {
        width: 30px !important;
        max-width: 30px !important;
        height: 30px !important;
        object-fit: contain !important;
        display: block !important;
        filter: none !important;
    }

    .sidebar .brand-fallback {
        display: none;
        color: #ffffff;
        font-size: 24px;
        font-weight: 900;
        line-height: 1;
    }

    .sidebar .sidebar-toggle {
        width: 42px;
        height: 42px;
        border: 1px solid rgba(255,255,255,0.18);
        border-radius: 14px;
        background: rgba(255,255,255,0.12);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex: 0 0 42px;
        transition: background .18s ease, transform .18s ease;
    }

    .sidebar .sidebar-toggle:hover {
        background: rgba(255,255,255,0.22);
    }

    .sidebar .sidebar-toggle svg {
        width: 18px;
        height: 18px;
        display: block;
        transition: transform .18s ease;
    }

    .sidebar .sidebar-toggle-label {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }

    .sidebar .profile-card {
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr);
        gap: 12px;
        align-items: center;
        padding: 14px;
        border-radius: 18px;
        background: rgba(255,255,255,0.12);
        border: 1px solid rgba(255,255,255,0.15);
        margin-bottom: 22px;
    }

    .sidebar .avatar {
        width: 44px;
        height: 44px;
        border-radius: 15px;
        background: rgba(255,255,255,0.92);
        color: #244a95;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 900;
        font-size: 17px;
    }

    .sidebar .avatar { position: relative; overflow: hidden; }
    .sidebar .avatar:has(.sb-avatar-img) { border-radius: 50%; }
    .sidebar .avatar .sb-avatar-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 50%; background: #fff; }

    .sidebar .avatar svg {
        width: 23px;
        height: 23px;
        display: block;
    }

    .sidebar .profile-name {
        color: #fff;
        font-size: 14px;
        font-weight: 800;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: normal;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        line-height: 1.25;
        margin-bottom: 4px;
    }

    .sidebar .profile-role {
        color: #dbe8ff;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.25;
    }

    .sidebar .profile-actions {
        grid-column: 1 / -1;
        display: grid;
        grid-template-columns: 1fr;
        gap: 8px;
        margin-top: 4px;
    }

    .sidebar .profile-actions a {
        margin: 0 !important;
        padding: 8px 10px !important;
        border-radius: 10px !important;
        background: rgba(255,255,255,0.12) !important;
        justify-content: center !important;
        font-size: 12px !important;
    }

    .sidebar .profile-actions a:hover,
    .sidebar .profile-actions a.active {
        background: rgba(255,255,255,0.24) !important;
    }

    .sidebar .side-section-title {
        margin: 18px 10px 8px !important;
        font-size: 10px !important;
        letter-spacing: 0.15em !important;
        text-transform: uppercase !important;
        color: rgba(255,255,255,0.68) !important;
        font-weight: 900 !important;
    }

    .sidebar a,
    .sidebar .sidebar-return-admin,
    .sidebar .side-dropdown summary {
        position: relative !important;
        color: white !important;
        text-decoration: none !important;
        padding: 12px 14px !important;
        margin-bottom: 8px !important;
        border-radius: 13px !important;
        font-size: 14px !important;
        font-weight: 700 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 10px !important;
        min-height: 44px !important;
    }

    .sidebar a:hover,
    .sidebar .sidebar-return-admin:hover,
    .sidebar a.active,
    .sidebar .side-dropdown summary:hover,
    .sidebar .side-dropdown[open] summary {
        background: rgba(255,255,255,0.18) !important;
    }

    .sidebar .nav-left {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .sidebar .nav-icon {
        width: 28px;
        height: 28px;
        border-radius: 10px;
        background: rgba(255,255,255,0.13);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 28px;
        color: #ffffff;
    }

    .sidebar .nav-icon svg {
        width: 16px;
        height: 16px;
        display: block;
    }

    .sidebar .nav-text {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        transition: opacity .16s ease;
    }

    /* PATCH V2 410: Long primary module names that must remain fully readable. */
    .sidebar .nav-left.nav-left-full-label {
        flex: 1 1 auto;
        min-width: 0;
    }

    .sidebar .nav-text.nav-text-full-label {
        display: block;
        overflow: visible;
        text-overflow: clip;
        white-space: normal;
        overflow-wrap: normal;
        word-break: normal;
        line-height: 1.18;
    }

    .sidebar .nav-badge {
        min-width: 24px;
        height: 24px;
        padding: 0 8px;
        border-radius: 999px;
        background: #ffffff;
        color: #244a95;
        font-size: 12px;
        font-weight: 900;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .sidebar .nav-warning-badge {
        background: #fff2cc !important;
        color: #9a5b00 !important;
        border: 1px solid rgba(154,91,0,.18);
        min-width: 24px;
        padding: 0 7px;
    }

    .sidebar .side-dropdown {
        margin-bottom: 8px !important;
    }

    .sidebar .side-dropdown summary {
        cursor: pointer !important;
        list-style: none !important;
        user-select: none !important;
    }

    .sidebar .side-dropdown summary::-webkit-details-marker {
        display: none !important;
    }

    .sidebar .side-dropdown summary .chev {
        margin-left: auto;
        font-weight: 900;
        transition: transform .18s ease;
    }

    .sidebar .side-dropdown[open] summary .chev {
        transform: rotate(180deg);
    }

    .sidebar .side-submenu {
        padding: 2px 0 4px 14px !important;
        display: grid !important;
        gap: 6px !important;
    }

    .sidebar .side-submenu .side-submenu-group {
        padding: 7px 12px 2px !important;
        color: rgba(255,255,255,.62) !important;
        font-size: 10px !important;
        line-height: 1.2 !important;
        font-weight: 850 !important;
        letter-spacing: .07em !important;
        text-transform: uppercase !important;
        user-select: none !important;
    }

    .sidebar .side-submenu .side-submenu-group + a {
        margin-top: 0 !important;
    }

    .sidebar .side-submenu .side-submenu-group-bsr {
        margin-top: 4px !important;
        padding-top: 10px !important;
        border-top: 1px solid rgba(255,255,255,.12) !important;
    }

    .sidebar .side-submenu a {
        margin: 0 !important;
        padding: 10px 12px !important;
        min-height: 38px !important;
        border-radius: 12px !important;
        background: rgba(255,255,255,0.08) !important;
        font-size: 13px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 10px !important;
    }

    .sidebar .side-submenu a .submenu-label {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .sidebar .side-submenu a .nav-badge {
        min-width: 22px;
        height: 22px;
        font-size: 11px;
        padding: 0 7px;
        flex: 0 0 auto;
    }

    /* PATCH 149: hard visible badge for Billing Check submenu. */
    .sidebar .side-submenu a.billing-check-submenu .nav-badge {
        display: inline-flex !important;
        visibility: visible !important;
        opacity: 1 !important;
        margin-left: auto !important;
        background: #ffffff !important;
        color: #244a95 !important;
        flex: 0 0 auto !important;
    }


    /* PATCH 148: keep submenu notification badge visible even when the item is active/hovered. */
    .sidebar .side-submenu a .submenu-force-badge,
    .sidebar .side-submenu a.active .submenu-force-badge,
    .sidebar .side-submenu a:hover .submenu-force-badge {
        display: inline-flex !important;
        visibility: visible !important;
        opacity: 1 !important;
        margin-left: auto !important;
        background: #ffffff !important;
        color: #244a95 !important;
    }

    .sidebar .side-submenu a.active,
    .sidebar .side-submenu a:hover {
        background: rgba(255,255,255,0.20) !important;
    }

    .sidebar .sidebar-footer {
        margin-top: 22px;
        padding-top: 14px;
        border-top: 1px solid rgba(255,255,255,0.15);
    }

    @media screen and (min-width: 761px) {
        .main {
            transition: margin-left .18s ease, width .18s ease !important;
        }

        html.ordesk-sidebar-collapsed .sidebar {
            width: 84px !important;
            padding: 18px 12px !important;
            overflow-x: hidden !important;
        }

        html.ordesk-sidebar-collapsed .main {
            margin-left: 84px !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .brand-row {
            flex-direction: column;
            gap: 8px;
        }

        html.ordesk-sidebar-collapsed .sidebar .brand-logo {
            justify-content: center !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .brand-full-logo,
        html.ordesk-sidebar-collapsed .sidebar .brand-fallback {
            display: none !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .brand-mini {
            display: inline-flex !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .sidebar-toggle svg {
            transform: rotate(180deg);
        }

        html.ordesk-sidebar-collapsed .sidebar .profile-card {
            display: flex !important;
            justify-content: center !important;
            padding: 10px !important;
            margin-bottom: 16px !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .profile-card > :not(.avatar) {
            display: none !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .side-section-title,
        html.ordesk-sidebar-collapsed .sidebar .nav-text,
        html.ordesk-sidebar-collapsed .sidebar .chev,
        html.ordesk-sidebar-collapsed .sidebar .side-submenu {
            display: none !important;
        }

        html.ordesk-sidebar-collapsed .sidebar a,
        html.ordesk-sidebar-collapsed .sidebar .side-dropdown summary {
            justify-content: center !important;
            gap: 0 !important;
            padding: 10px !important;
            min-height: 48px !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .nav-left {
            justify-content: center !important;
            gap: 0 !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .nav-icon {
            width: 36px !important;
            height: 36px !important;
            flex-basis: 36px !important;
            border-radius: 12px !important;
        }

        html.ordesk-sidebar-collapsed .sidebar .nav-badge {
            position: absolute !important;
            top: 5px !important;
            right: 5px !important;
            min-width: 18px !important;
            height: 18px !important;
            padding: 0 5px !important;
            font-size: 10px !important;
        }
    }

    @media print {
        .sidebar {
            display: none !important;
        }

        .main {
            margin-left: 0 !important;
        }
    }

    @media (max-width: 760px) {
        .sidebar {
            width: 100% !important;
            height: auto !important;
            position: relative !important;
        }

        .sidebar .sidebar-toggle {
            display: none !important;
        }
    }



    /* PATCH 290 rollout: approved PATCH 286 clean sidebar styling now applies to every role; role navigation remains unchanged. */
    /* PATCH 294: Production-safe live notification asset refresh. */
    /* PATCH 293: Admin Access bar begins after the sidebar on desktop so it never covers/touches the ORDESK logo. */
    .sidebar.ordesk-admin-sidebar {
        background: #ffffff !important;
        color: #17233d !important;
        border-right: 1px solid #e4eaf2 !important;
        box-shadow: 5px 0 22px rgba(30, 55, 90, 0.07) !important;
        padding: 20px 16px 18px !important;
        display: flex !important;
        flex-direction: column !important;
        scrollbar-color: #cbd5e1 transparent;
    }

    .sidebar.ordesk-admin-sidebar * {
        font-family: Inter, ui-sans-serif, -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif !important;
    }

    .sidebar.ordesk-admin-sidebar::-webkit-scrollbar { width: 6px; }
    .sidebar.ordesk-admin-sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar.ordesk-admin-sidebar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }

    .sidebar.ordesk-admin-sidebar .brand-block {
        margin: 0 0 14px !important;
        padding: 0 2px 16px !important;
        border-bottom: 1px solid #edf1f6 !important;
    }

    .sidebar.ordesk-admin-sidebar .brand-row { gap: 8px !important; }

    /* PATCH 288: retain the official ORDESK artwork without a colored background plate. */
    .sidebar.ordesk-admin-sidebar .brand-logo {
        min-height: 58px !important;
        padding: 7px 3px !important;
        border-radius: 10px !important;
        background: transparent !important;
        border: 1px solid transparent !important;
        box-shadow: none !important;
    }
    .sidebar.ordesk-admin-sidebar .brand-logo:hover,
    .sidebar.ordesk-admin-sidebar .brand-logo:focus-visible {
        background: #f8fbff !important;
        border-color: #e4eaf2 !important;
        box-shadow: none !important;
    }
    .sidebar.ordesk-admin-sidebar .brand-full-logo {
        display: block !important;
        width: 100% !important;
        max-width: 196px !important;
        max-height: 76px !important;
        height: auto !important;
        object-fit: contain !important;
        filter: none !important;
    }
    .sidebar.ordesk-admin-sidebar .brand-fallback {
        display: none !important;
        color: #ffffff !important;
    }
    .sidebar.ordesk-admin-sidebar .brand-mini {
        background: #ffffff !important;
        border-color: #dfe7f1 !important;
        color: #1458b8 !important;
        box-shadow: 0 4px 12px rgba(30, 74, 135, .08) !important;
    }

    .sidebar.ordesk-admin-sidebar .sidebar-toggle {
        width: 36px !important;
        height: 36px !important;
        flex: 0 0 36px !important;
        border-radius: 11px !important;
        border: 1px solid #dde5ef !important;
        background: #f8fafc !important;
        color: #64748b !important;
        box-shadow: none !important;
    }
    .sidebar.ordesk-admin-sidebar .sidebar-toggle:hover {
        background: #eef4fb !important;
        color: #155dbd !important;
        border-color: #cbd9ea !important;
    }

    .sidebar.ordesk-admin-sidebar .profile-card {
        grid-template-columns: 48px minmax(0,1fr) !important;
        gap: 11px !important;
        padding: 13px !important;
        margin: 0 0 18px !important;
        border-radius: 14px !important;
        background: #ffffff !important;
        border: 1px solid #e4eaf2 !important;
        box-shadow: 0 6px 18px rgba(30, 55, 90, 0.05) !important;
    }
    .sidebar.ordesk-admin-sidebar .avatar {
        width: 48px !important;
        height: 48px !important;
        border-radius: 50% !important;
        background: #f2f6fb !important;
        border: 1px solid #dce5f0 !important;
        color: #155dbd !important;
    }
    .sidebar.ordesk-admin-sidebar .profile-name {
        color: #17233d !important;
        font-size: 13.5px !important;
        font-weight: 750 !important;
        line-height: 1.25 !important;
        margin-bottom: 2px !important;
    }
    .sidebar.ordesk-admin-sidebar .profile-role {
        color: #6b778c !important;
        font-size: 10.5px !important;
        font-weight: 600 !important;
        line-height: 1.3 !important;
    }
    .sidebar.ordesk-admin-sidebar .admin-profile-badge {
        display: inline-flex !important;
        align-items: center !important;
        width: fit-content !important;
        margin-top: 6px !important;
        padding: 3px 7px !important;
        border-radius: 999px !important;
        background: #eef5ff !important;
        border: 1px solid #d9e8fb !important;
        color: #155dbd !important;
        font-size: 9px !important;
        font-weight: 750 !important;
        line-height: 1.2 !important;
    }
    .sidebar.ordesk-admin-sidebar .profile-actions { display: none !important; }
    .sidebar.ordesk-admin-sidebar .side-section-title { display: none !important; }
    /* V2.995 ACCOUNTING section label (hidden in the collapsed rail) */

    .sidebar.ordesk-admin-sidebar > a,
    .sidebar.ordesk-admin-sidebar > .side-dropdown > summary,
    .sidebar.ordesk-admin-sidebar .sidebar-return-admin {
        color: #46556b !important;
        background: transparent !important;
        border: 1px solid transparent !important;
        border-radius: 9px !important;
        padding: 9px 10px !important;
        margin-bottom: 4px !important;
        min-height: 40px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        line-height: 1.2 !important;
        transition: background .16s ease, color .16s ease, border-color .16s ease, transform .16s ease !important;
    }
    .sidebar.ordesk-admin-sidebar > a:hover,
    .sidebar.ordesk-admin-sidebar > .side-dropdown > summary:hover,
    .sidebar.ordesk-admin-sidebar .sidebar-return-admin:hover {
        background: #f2f6fb !important;
        color: #154f9e !important;
        border-color: #e5edf7 !important;
    }
    .sidebar.ordesk-admin-sidebar > a.active,
    .sidebar.ordesk-admin-sidebar > .side-dropdown[open] > summary {
        background: #0f62ce !important;
        color: #ffffff !important;
        border-color: #0f62ce !important;
        box-shadow: 0 6px 14px rgba(15, 98, 206, .18) !important;
    }
    .sidebar.ordesk-admin-sidebar .nav-left { gap: 9px !important; }
    .sidebar.ordesk-admin-sidebar .nav-icon {
        width: 22px !important;
        height: 22px !important;
        flex: 0 0 22px !important;
        border-radius: 0 !important;
        background: transparent !important;
        color: #66768d !important;
    }
    .sidebar.ordesk-admin-sidebar .nav-icon svg {
        width: 16px !important;
        height: 16px !important;
        stroke-width: 1.9 !important;
    }
    .sidebar.ordesk-admin-sidebar > a:hover .nav-icon,
    .sidebar.ordesk-admin-sidebar > .side-dropdown > summary:hover .nav-icon { color: #155dbd !important; }
    .sidebar.ordesk-admin-sidebar > a.active .nav-icon,
    .sidebar.ordesk-admin-sidebar > .side-dropdown[open] > summary .nav-icon { color: #ffffff !important; }
    .sidebar.ordesk-admin-sidebar .nav-badge {
        min-width: 20px !important;
        height: 20px !important;
        padding: 0 6px !important;
        background: #eaf3ff !important;
        color: #155dbd !important;
        border: 1px solid #d8e8fc !important;
        font-size: 10px !important;
        font-weight: 800 !important;
    }
    .sidebar.ordesk-admin-sidebar > a.active .nav-badge,
    .sidebar.ordesk-admin-sidebar > .side-dropdown[open] > summary .nav-badge {
        background: #ffffff !important;
        color: #0f62ce !important;
        border-color: rgba(255,255,255,.72) !important;
    }
    .sidebar.ordesk-admin-sidebar .side-dropdown { margin-bottom: 4px !important; }
    .sidebar.ordesk-admin-sidebar .side-submenu {
        padding: 2px 0 5px 31px !important;
        gap: 3px !important;
    }
    .sidebar.ordesk-admin-sidebar .side-submenu .side-submenu-group {
        color: #94a3b8 !important;
    }
    .sidebar.ordesk-admin-sidebar .side-submenu .side-submenu-group-bsr {
        border-top-color: #e7edf5 !important;
    }
    .sidebar.ordesk-admin-sidebar .side-added { margin-top: 10px; padding: 12px 12px 4px; border-top: 1px solid #e6e9f0; color: #5b6577; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .side-added { height: 0; overflow: hidden; padding: 0; }
    .sidebar.ordesk-admin-sidebar .side-submenu a {
        color: #64748b !important;
        background: transparent !important;
        border: 0 !important;
        border-radius: 8px !important;
        min-height: 34px !important;
        padding: 7px 9px !important;
        font-size: 12px !important;
        font-weight: 600 !important;
    }
    .sidebar.ordesk-admin-sidebar .side-submenu a:hover,
    .sidebar.ordesk-admin-sidebar .side-submenu a.active {
        background: #f1f6fc !important;
        color: #155dbd !important;
    }
    .sidebar.ordesk-admin-sidebar .chev { color: #8a99ad !important; }
    .sidebar.ordesk-admin-sidebar .sidebar-footer {
        margin-top: auto !important;
        padding-top: 12px !important;
        border-top: 1px solid #edf1f6 !important;
    }
    .sidebar.ordesk-admin-sidebar .sidebar-footer a,
    .sidebar.ordesk-admin-sidebar .sidebar-footer .sidebar-return-admin {
        color: #5b697d !important;
        background: transparent !important;
        border-radius: 9px !important;
        padding: 9px 10px !important;
        margin-bottom: 3px !important;
        min-height: 40px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
    }
    .sidebar.ordesk-admin-sidebar .sidebar-footer a:hover,
    .sidebar.ordesk-admin-sidebar .sidebar-footer .sidebar-return-admin:hover {
        color: #155dbd !important;
        background: #f2f6fb !important;
    }

    @media screen and (min-width: 761px) {
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar {
            background: #ffffff !important;
            border-right-color: #e4eaf2 !important;
            padding: 16px 10px !important;
        }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .brand-block { padding-bottom: 12px !important; }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .brand-logo {
            min-height: auto !important;
            padding: 0 !important;
            background: transparent !important;
            border: 0 !important;
            box-shadow: none !important;
        }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .brand-mini { display: inline-flex !important; }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .profile-card {
            padding: 0 !important;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
        }
        /* V2.832: plain circle when collapsed; flex:none stops the photo squeezing into an oval */
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .avatar {
            flex: none !important;
            width: 44px !important;
            height: 44px !important;
            box-shadow: 0 0 0 3px #ffffff, 0 0 0 4px #dce5f0 !important;
        }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar > a,
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar > .side-dropdown > summary {
            min-height: 44px !important;
            padding: 9px !important;
            border-radius: 10px !important;
        }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar .nav-icon {
            width: 30px !important;
            height: 30px !important;
            flex-basis: 30px !important;
            border-radius: 8px !important;
        }
        html.ordesk-sidebar-collapsed .sidebar.ordesk-admin-sidebar > a.active .nav-icon { color: #ffffff !important; }
    }

    @media (max-width: 760px) {
        .sidebar.ordesk-admin-sidebar {
            background: #ffffff !important;
            border-right: 0 !important;
            border-bottom: 1px solid #e4eaf2 !important;
            box-shadow: 0 5px 18px rgba(30,55,90,.07) !important;
        }
        .sidebar.ordesk-admin-sidebar .profile-card { max-width: 420px; }
    }

    .ordesk-admin-mode-bar{font-family:Inter,ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;box-sizing:border-box;position:fixed;left:293px;right:0;top:0;z-index:10050;min-height:46px;padding:7px 16px;display:flex;align-items:center;justify-content:center;gap:10px;background:#173f86;color:#fff;box-shadow:0 4px 18px rgba(8,27,60,.2);font-size:12px;font-weight:700;transition:left .18s ease}.ordesk-admin-mode-bar.live{background:#8e2d2d}.ordesk-admin-mode-pill{background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:5px 9px;font-size:10px;font-weight:900;white-space:nowrap}.ordesk-admin-mode-bar form{margin:0}.ordesk-admin-mode-bar button{font-family:inherit}.ordesk-admin-return,.ordesk-admin-switch{border:1px solid rgba(255,255,255,.64);border-radius:8px;padding:6px 9px!important;min-height:0!important;/* ordesk-ui.css button{min-height:40px;padding:10px 14px!important} made the bar 54px, 8px over the 46px mobile-header offset */font-size:10px;font-weight:900;cursor:pointer;white-space:nowrap}.ordesk-admin-return{background:#fff;color:#173f86}.ordesk-admin-switch{background:transparent;color:#fff}.ordesk-admin-mode-bar.live .ordesk-admin-return{color:#7b2525}.ordesk-admin-mode-active .sidebar{top:0;height:100vh}.ordesk-admin-mode-active .main,.ordesk-admin-mode-active .admin-control-main{padding-top:70px!important}@media screen and (min-width:761px){html.ordesk-sidebar-collapsed .ordesk-admin-mode-bar{left:105px}}@media(max-width:760px){.ordesk-admin-mode-bar{left:0;justify-content:space-between;font-size:10px}.ordesk-admin-mode-bar .mode-detail{display:none}.ordesk-admin-switch{display:none}.ordesk-admin-mode-active .sidebar{top:46px;height:auto}}
    .ordesk-mobile-header{display:none}
    .ordesk-mobile-close,.ordesk-mobile-backdrop{display:none!important}/* ordesk-ui.css sets button{display:inline-flex!important}; must out-rank it */
    @media(max-width:760px){
        .ordesk-mobile-header{display:flex;align-items:center;gap:14px;padding:10px 16px;background:#fff;border-bottom:1px solid #e4eaf2;color:#173f86;font-weight:800}
        .ordesk-mobile-header button,.ordesk-mobile-close{min-height:44px;padding:8px 14px;border:1px solid #c7d2e4;border-radius:8px;background:#fff;color:#173f86;font:inherit;cursor:pointer}
        .ordesk-mobile-header button:focus-visible,.ordesk-mobile-close:focus-visible{outline:3px solid #2563eb;outline-offset:2px}
        .sidebar.ordesk-admin-sidebar{display:none!important;position:fixed!important;top:0!important;left:0!important;width:min(320px,88vw)!important;height:100dvh!important;overflow-y:auto!important;z-index:100001!important;box-sizing:border-box}
        html.ordesk-mobile-open .sidebar.ordesk-admin-sidebar{display:block!important}
        .ordesk-mobile-close{display:block!important;margin:0 0 14px auto}
        html.ordesk-mobile-open .ordesk-mobile-backdrop{display:block!important;position:fixed;inset:0;z-index:100000;border:0;background:rgba(15,30,52,.5)}
        html.ordesk-admin-mode-active .ordesk-mobile-header{margin-top:46px}
    }
</style>

<?php if (ordesk_admin_mode_active()):
    $adminModeLive = function_exists("ordesk_is_production") && ordesk_is_production();
    $workspaceActor = function_exists("ordesk_admin_actor_snapshot") ? ordesk_admin_actor_snapshot() : [];
    $workspaceActorRole = strtoupper(trim((string)($workspaceActor["role"] ?? "ADMIN")));
    $workspaceActorLabel = $workspaceActorRole === "ADMIN" ? "System Admin" : "MIS Support";
    $workspaceModePill = $workspaceActorRole === "ADMIN" ? "ADMIN ACCESS" : "MIS SUPPORT ACCESS";
?>
<div class="ordesk-admin-mode-bar <?php echo $adminModeLive ? "live" : ""; ?>">
    <span class="ordesk-admin-mode-pill"><?php echo sb_h($workspaceModePill); ?></span>
    <span class="mode-detail"><?php echo sb_h($workspaceActorLabel); ?> is acting as <b><?php echo sb_h($_SESSION["full_name"] ?? "User"); ?></b> • <?php echo $adminModeLive ? "LIVE SYSTEM" : "LOCAL"; ?></span>
    <form method="post" action="admin_user_mode.php"><?php echo csrf_field(); ?><input type="hidden" name="action" value="switch_user"><button class="ordesk-admin-switch" type="submit">Switch User</button></form>
    <form method="post" action="admin_user_mode.php"><?php echo csrf_field(); ?><input type="hidden" name="action" value="return_admin"><button class="ordesk-admin-return" type="submit">Return to <?php echo sb_h($workspaceActorLabel); ?></button></form>
</div>
<script>document.documentElement.classList.add("ordesk-admin-mode-active");document.addEventListener("DOMContentLoaded",function(){document.body.classList.add("ordesk-admin-mode-active");});</script>
<?php endif; ?>

<!-- patch-v2.806-support-calendar-fix -->
<!-- patch-v2.780 -->
<!-- patch-v2.781 -->
<div class="ordesk-mobile-header"><button type="button" id="ordeskMobileMenu" aria-controls="ordeskMobileSidebar" aria-expanded="false">☰ <span>Menu</span></button><span>ORDESK</span></div>
<button type="button" class="ordesk-mobile-backdrop" aria-label="Close navigation" tabindex="-1" hidden></button>
<?php $sb_mp_menu = $sb_is_mp_mgr && !$sb_is_admin && is_file(__DIR__ . "/helpers/mp_sidebar.php"); ?>
<div class="sidebar ordesk-admin-sidebar<?php echo $sb_mp_menu ? " mp-menu" : ""; ?>" id="ordeskMobileSidebar">
    <button type="button" class="ordesk-mobile-close" aria-label="Close navigation">Close ✕</button>
    <div class="brand-block">
        <div class="brand-row">
            <a class="brand-logo" href="dashboard.php" aria-label="ORDESK Home">
                <img class="brand-full-logo" src="assets/ordesk_sidebar_logo_white_v2.png" alt="ORDESK - Office Request & Dispatch System" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                <span class="brand-fallback">ORDESK</span>
                <span class="brand-mini" aria-hidden="true">
                    <img src="assets/favicon-48x48.png" alt="" onerror="this.style.display='none'; this.parentElement.textContent='O';">
                </span>
            </a>
            <button type="button" class="sidebar-toggle" id="ordeskSidebarToggle" aria-expanded="true" title="Collapse sidebar">
                <span class="sidebar-toggle-label">Collapse sidebar</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 18l-6-6 6-6"></path>
                </svg>
            </button>
        </div>
    </div>

    <div class="profile-card">
        <?php
        $sb_photo = "";
        // V2.1014: MIS and Admin Section directories have profile pictures too (aph_sidebar_photo_url picks the directory by department).
        if (in_array((function_exists("ordesk_current_department") ? ordesk_current_department() : $sb_department), ["AUDIT", "ADMIN OFFICE", "MIS", "MANAGEMENT INFORMATION SYSTEM", "MANAGEMENT INFORMATION SYSTEMS"], true) || (function_exists("ordesk_parent_manager_covers") && ordesk_parent_manager_covers(["AUDIT"]))) {
            try { require_once __DIR__ . "/helpers/audit_profile_photos.php"; $sb_photo = aph_sidebar_photo_url($conn ?? null); } catch (Throwable $sb_photo_error) { $sb_photo = ""; }
        }
        ?>
        <div class="avatar"><?php echo sb_profile_icon(); ?><?php if ($sb_photo !== ""): ?><img class="sb-avatar-img" src="<?php echo sb_h($sb_photo); ?>" alt="" onerror="this.remove()"><?php endif; ?></div>
        <div>
            <div class="profile-name" title="<?php echo sb_h($sb_full_name ?: "User Account"); ?>"><?php echo sb_h($sb_full_name ?: "User Account"); ?></div>
            <?php if ($sb_is_pmmd_tc): ?><div class="profile-role">PMMD</div><?php elseif (!$sb_is_pmmd): ?><div class="profile-role"><?php echo sb_h($sb_workspace_label); ?></div><?php endif; ?>
            <?php if ($sb_is_admin): ?><div class="admin-profile-badge">System Administrator</div><?php endif; ?>
        </div>
        <div class="profile-actions">
            <a href="profile.php" class="<?php echo sb_active("profile.php"); ?>">Edit Profile</a>
        </div>
    </div>

    <div class="side-section-title">Navigation</div>

    <?php ob_start(); ?>
    <?php /* V2.1047 LOG Approvals: own link ABOVE LGT Approval (the LOG approver has NONE on CEO_APPROVALS, so it cannot live inside that if). */
    if (function_exists("ordesk_can_access_module") && ordesk_can_access_module("LOG_APPROVALS")):
        $sb_loa_ceo = function_exists("ordesk_is_log_approver") && ordesk_is_log_approver();
        $sb_loa_dept = function_exists("ordesk_current_department") ? (string)ordesk_current_department() : "";
        $sb_loa_count = 0;
        // $sb_loa_count only picks the link target; the badge itself is the live UNREAD count (ordesk-live-notifications.js, module LOG_APPROVALS), so it clears when opened.
        if (sb_table_exists($conn, "log_approvals") && sb_table_exists($conn, "log_approval_involved")) {
            if ($sb_loa_ceo) $sb_loa_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM log_approvals WHERE status='PENDING'");
            elseif ($sb_loa_dept !== "" && !(function_exists("ordesk_is_admin") && ordesk_is_admin())) $sb_loa_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM log_approvals a JOIN log_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.status='OPEN' AND i.sort_no>=2 AND i.department=?", "s", $sb_loa_dept);
        }
        $sb_loa_mode = ($sb_loa_ceo || (function_exists("ordesk_is_admin") && ordesk_is_admin())) ? "queue" : ($sb_loa_count > 0 ? "involved" : "my"); ?>
    <a href="log_approvals.php?mode=<?php echo $sb_loa_mode; ?>" class="<?php echo sb_is_page("log_approvals.php") ? "active" : ""; ?>">
        <span class="nav-left"><?php echo sb_icon("approval"); ?><span class="nav-text"><?php echo "LOG Approval"; ?></span></span>
    </a>
    <?php endif; ?>
    <?php /* John 2026-12-03: rendered under Home for every role, one label. V2.970 CEO Approvals: one link for every role (no catalog entry, so no custom-access duplicate). Badge = what needs me now. */
    if (function_exists("ordesk_can_access_module") && ordesk_can_access_module("CEO_APPROVALS")):
        $sb_cea_ceo = function_exists("ordesk_raw_role") && ordesk_raw_role() === "CEO";
        $sb_cea_dept = function_exists("ordesk_current_department") ? (string)ordesk_current_department() : "";
        $sb_cea_count = 0;
        // $sb_cea_count only picks the link target; the badge itself is the live UNREAD count (ordesk-live-notifications.js, module CEO_APPROVALS), so it clears when opened.
        if (sb_table_exists($conn, "ceo_approvals") && sb_table_exists($conn, "ceo_approval_involved")) {
            if ($sb_cea_ceo) $sb_cea_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM ceo_approvals WHERE status='PENDING'");
            elseif ($sb_cea_dept !== "" && !(function_exists("ordesk_is_admin") && ordesk_is_admin())) $sb_cea_count = sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.status='OPEN' AND i.sort_no>=2 AND i.department=?", "s", $sb_cea_dept);
        }
        $sb_cea_mode = ($sb_cea_ceo || (function_exists("ordesk_is_admin") && ordesk_is_admin())) ? "queue" : ($sb_cea_count > 0 ? "involved" : "my"); ?>
    <a href="ceo_approvals.php?mode=<?php echo $sb_cea_mode; ?>" class="<?php echo sb_is_page("ceo_approvals.php") ? "active" : ""; ?>">
        <span class="nav-left"><?php echo sb_icon("approval"); ?><span class="nav-text"><?php echo "LGT Approval"; ?></span></span>
    </a>
    <?php endif; ?>
    <?php $sb_cea_html = ob_get_clean(); ?>
    <?php /* V2.1080: personal My Calendar, right under Home (Manpower Planning Manager only). */
    if ($sb_is_mp_mgr) $sb_cea_html = '<a href="my_calendar.php" class="' . sb_active("my_calendar.php") . '"><span class="nav-left">' . sb_icon("calendar") . '<span class="nav-text">My Calendar</span></span></a>' . $sb_cea_html; ?>
    <?php if (file_exists(__DIR__ . "/helpers/adt_sidebar.php")) require_once __DIR__ . "/helpers/adt_sidebar.php"; $sb_cea_html .= function_exists("adt_sidebar_links_html") ? adt_sidebar_links_html() : ""; ?>

    <?php ob_start(); /* role menu captured: an extra never repeats a link already in it */ ?>
    <?php if ($sb_is_admin): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <a href="admin_issue_center.php" class="<?php echo sb_active("admin_issue_center.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("ticket"); ?><span class="nav-text">Issue Center</span></span>
        </a>

        <a href="admin_users_control.php" class="<?php echo (sb_is_page("admin_users_control.php") || sb_is_page("users.php")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("users"); ?><span class="nav-text">User Control</span></span>
        </a>

        <a href="reports.php" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Admin Reports</span></span>
        </a>

        <a href="admin_supplies.php?mode=requests" class="<?php echo sb_active("admin_supplies.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Admin Supplies</span></span><?php echo $sb_supply_badge; ?>
        </a>

        <a href="stock_requests.php?mode=manager" class="<?php echo sb_active("stock_requests.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Requests</span></span><?php echo $sb_stock_request_badge; ?>
        </a>
<a href="stock_transfers.php" class="<?php echo sb_active("stock_transfers.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Transfer</span></span><?php echo $sb_stock_transfer_badge; ?>
        </a>


        <a href="telegram_pmmd_setup.php" class="<?php echo sb_active("telegram_pmmd_setup.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Telegram PMMD Setup</span></span>
        </a>

        <a href="telegram_adl_setup.php" class="<?php echo sb_active("telegram_adl_setup.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Telegram ADL Setup</span></span>
        </a>

        <a href="telegram_manager_setup.php" class="<?php echo sb_active("telegram_manager_setup.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Telegram Manager Setup</span></span>
        </a>

        <a href="goldsmith_accomplishments.php" class="<?php echo sb_active("goldsmith_accomplishments.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Goldsmith Accomplishments</span></span>
        </a>

        <a href="admin_data_cleanup.php" class="<?php echo sb_active("admin_data_cleanup.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("cleanup"); ?><span class="nav-text">Data Cleanup</span></span>
        </a>

        <a href="activity_logs.php" class="<?php echo sb_active("activity_logs.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">Activity Logs</span></span>
        </a>

    <?php elseif ($sb_is_log || $sb_is_hr): /* HR: Home + $sb_cea_html (LOG, LGT, Admin Tickets); MIS Ticketing and System Support follow below */ ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>
    <?php elseif ($sb_has_custom_access): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>
        <?php foreach ($sb_custom_modules as $moduleKey => $moduleMeta):
            $moduleKey = strtoupper((string)$moduleKey);
            if($moduleKey === "AUDIT_DIRECTORY" || $moduleKey === "ADMIN_OFFICE_DIRECTORY" || $moduleKey === "MIS_DIRECTORY" || $moduleKey === "MIS_CALENDAR" || $moduleKey === "ADMIN_CALENDAR") continue; // calendars render as groups via $sb_field_cal
            $moduleRoute = (string)($moduleMeta["route"] ?? "dashboard.php");
            $moduleIcon = (string)($moduleMeta["icon"] ?? "default");
            $moduleLabel = (string)($moduleMeta["label"] ?? $moduleKey);
            $moduleLevel = (string)($moduleMeta["access_level"] ?? "VIEW");

            // PATCH 363: MIS has two User Control capabilities: delegated account control
            // (users.php) and support workspace access (admin_users_control.php). Keep one
            // sidebar item and make the support workspace the landing page for both.
            if ($sb_is_mis && $moduleKey === "USER_CONTROL") {
                $moduleRoute = "admin_users_control.php";
                $moduleLabel = "User Control";
            }

            $modulePath = parse_url($moduleRoute, PHP_URL_PATH);
            $modulePage = basename((string)$modulePath);
            $moduleActive = ($sb_is_mis && $moduleKey === "USER_CONTROL")
                ? ((sb_is_page("admin_users_control.php") || sb_is_page("users.php")) ? "active" : "")
                : sb_active($modulePage);
        ?>
        <a href="<?php echo sb_h($moduleRoute); ?>" class="<?php echo $moduleActive; ?>" title="<?php echo sb_h($moduleLevel === 'MANAGE' ? 'Manage access' : 'View-only access'); ?>">
            <span class="nav-left"><?php echo sb_icon($moduleIcon); ?><span class="nav-text"><?php echo sb_h($moduleLabel); ?></span></span>
        </a>
        <?php endforeach; ?>
        <?php if ($sb_is_mp_mgr): sb_mp_directory_group(); elseif ($sb_is_audit_tc): ?>
        <!-- patch-v2.688 -->
        <details class="side-dropdown" <?php echo (sb_is_page('audit_directory.php')||sb_is_page('audit_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Audit Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="audit_directory.php" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="audit_directory.php?view=list" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="audit_team.php" class="<?php echo sb_active('audit_team.php'); ?>">My Audit Team</a>
          </div>
        </details>
        <?php endif; ?>
        <?php if ($sb_is_admin_office_mgr): ?>
        <details class="side-dropdown" <?php echo (sb_is_page('admin_office_directory.php')||sb_is_page('admin_office_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Admin Section Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="admin_office_directory.php?view=dashboard" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="admin_office_directory.php?view=list" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="admin_office_team.php" class="<?php echo sb_active('admin_office_team.php'); ?>">My Admin Section Team</a>
          </div>
        </details>
        <?php endif; ?>

    <?php elseif ($sb_is_ceo): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>
        <?php /* V2.990 CEO sees Jobs Reports; V2.991 it is the CEO "Jobs Dashboard" (read-only). */ ?>
        <a href="reports.php?type=jobs" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Jobs Dashboard</span></span>
        </a>

    <?php elseif ($sb_is_stock_viewer): ?>
        <a href="reports.php?type=jobs" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Jobs Reports</span></span>
        </a>

    <?php elseif ($sb_is_manager_oversight): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <a href="pouch_delivery.php" class="<?php echo sb_active("pouch_delivery.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Pouch Delivery</span></span><?php echo $sb_pouch_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo sb_is_page("jobs_ticketing.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Jobs Ticketing</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="jobs_ticketing.php?mode=dashboard" class="<?php echo (sb_is_page("jobs_ticketing.php") && (($_GET["mode"] ?? "dashboard") === "dashboard")) ? "active" : ""; ?>">All Jobs</a>
                <a href="jobs_ticketing.php?mode=completed" class="<?php echo (sb_is_page("jobs_ticketing.php") && (($_GET["mode"] ?? "") === "completed")) ? "active" : ""; ?>">Completed</a>
                <a href="jobs_ticketing.php?mode=cancelled" class="<?php echo (sb_is_page("jobs_ticketing.php") && (($_GET["mode"] ?? "") === "cancelled")) ? "active" : ""; ?>">Cancelled</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo sb_is_page("stock_requests.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Manager Approvals</span></span><?php echo $sb_stock_request_badge; ?>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="stock_requests.php?mode=manager" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "manager") === "manager")) ? "active" : ""; ?>">Pending Approval</a>
                <a href="stock_requests.php?mode=history" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">Approval History</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo sb_is_page("stock_reimbursements.php") ? "open" : ""; ?>>
            <summary><span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Reimbursements</span></span><?php echo $sb_reimbursement_badge; ?><span class="chev">&#8964;</span></summary>
            <div class="side-submenu">
                <a href="stock_reimbursements.php?mode=manager" class="<?php echo (sb_is_page("stock_reimbursements.php") && (($_GET["mode"] ?? "manager") === "manager")) ? "active" : ""; ?>">Pending Approval</a>
                <a href="stock_reimbursements.php?mode=history" class="<?php echo (sb_is_page("stock_reimbursements.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">History</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo sb_is_page("reports.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="reports.php?type=jobs" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "jobs")) === "jobs") ? "active" : ""; ?>">Jobs Reports</a>
                <a href="reports.php?type=pouch" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "")) === "pouch") ? "active" : ""; ?>">Pouch Reports</a>
                <a href="reports.php?type=stock" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "")) === "stock") ? "active" : ""; ?>">Stock Reports</a>
            </div>
        </details>


        <a href="telegram_manager_link.php" class="<?php echo sb_active("telegram_manager_link.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Manager Telegram Link</span></span>
        </a>

        <?php if ($sb_is_admin_office_mgr): ?>
        <details class="side-dropdown" <?php echo (sb_is_page('admin_office_directory.php')||sb_is_page('admin_office_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Admin Section Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="admin_office_directory.php?view=dashboard" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="admin_office_directory.php?view=list" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="admin_office_team.php" class="<?php echo sb_active('admin_office_team.php'); ?>">My Admin Section Team</a>
          </div>
        </details>
        <?php endif; ?>

    <?php elseif ($sb_is_billing): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>


        <a href="jobs_ticketing.php?mode=billing" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") !== "findings") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Jobs Billing</span></span><?php echo $sb_jobs_badge; ?>
        </a>

        <a href="jobs_ticketing.php?mode=findings" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") === "findings") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Branch Findings</span></span><?php echo $sb_findings_badge; ?>
        </a>

        <a href="card_ticketing.php?mode=all" class="<?php echo (sb_is_page("card_ticketing.php") || sb_is_page("card_ticket_view.php")) ? "active" : ""; ?>">
            <span class="nav-left nav-left-full-label"><?php echo sb_icon("card"); ?><span class="nav-text nav-text-full-label">Sales Payment Approval</span></span><?php echo $sb_card_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo (sb_is_page("billing_ticketing.php") || sb_is_page("bsr_ticketing.php") || sb_is_page("booklet_ticketing.php")) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Billing Ticketing</span></span>
                <?php echo sb_badge(($sb_generic_billing_requests_enabled ? intval($sb_billing_pending_count) : 0) + intval($sb_bsr_pending_count) + intval($sb_booklet_pending_count)); ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <?php if ($sb_generic_billing_requests_enabled): ?>
                    <div class="side-submenu-group">Billing Requests</div>
                    <a href="billing_ticketing.php?mode=branch_requests" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") !== "history") ? "active" : ""; ?>">Branch Requests<?php echo $sb_billing_badge; ?></a>
                    <a href="billing_ticketing.php?mode=history" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") === "history") ? "active" : ""; ?>">Billing History</a>
                <?php endif; ?>
                <div class="side-submenu-group<?php echo $sb_generic_billing_requests_enabled ? ' side-submenu-group-bsr' : ''; ?>">BSR Ticketing</div>
                <a href="bsr_ticketing.php?mode=received" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "received") === "received")) ? "active" : ""; ?>">Received BSR<?php echo $sb_bsr_badge; ?></a>
                <a href="bsr_ticketing.php?mode=form_requests" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "") === "form_requests")) ? "active" : ""; ?>">Blank Form Requests</a>
                <a href="bsr_ticketing.php?mode=history" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">BSR History</a>
                <div class="side-submenu-group side-submenu-group-bsr">Booklet</div>
                <a href="booklet_ticketing.php?page=queue" class="<?php echo (sb_is_page("booklet_ticketing.php") && (($_GET["page"] ?? "queue") !== "history")) ? "active" : ""; ?>">Booklet<?php echo $sb_booklet_badge; ?></a>
                <a href="booklet_ticketing.php?page=history" class="<?php echo (sb_is_page("booklet_ticketing.php") && (($_GET["page"] ?? "") === "history")) ? "active" : ""; ?>">Booklet History</a>
            </div>
        </details>

        <a href="reports.php?type=billing" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
        </a>

    <?php elseif ($sb_is_sw_asia): ?>
        <details class="side-dropdown" <?php echo (sb_is_page("jobs_ticketing.php") || sb_is_page("goldsmith_accomplishments.php")) ? "open" : ""; ?>>
            <summary data-jobs-default-href="jobs_ticketing.php?mode=my_jobs">
                <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Job Ticketing</span></span>
                <?php echo $sb_jobs_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="jobs_ticketing.php?mode=my_jobs" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") === "my_jobs" && !sb_jobs_is_backjob() && !sb_jobs_is_quotation()) ? "active" : ""; ?>">Active Jobs<?php echo $sb_branch_jobs_payment_badge; ?></a>
                <a href="jobs_ticketing.php?mode=for_receive" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") === "for_receive" && !sb_jobs_is_backjob() && !sb_jobs_is_quotation()) ? "active" : ""; ?>">For Client Release<?php echo $sb_branch_jobs_receive_badge; ?></a>
                <a href="jobs_ticketing.php?mode=my_jobs&ticket_type=quotation" class="<?php echo (sb_is_page("jobs_ticketing.php") && sb_jobs_is_quotation()) ? "active" : ""; ?>">Quotations<?php echo $sb_quotation_badge; ?></a>
                <a href="jobs_ticketing.php?mode=my_jobs&ticket_type=backjob" class="<?php echo (sb_is_page("jobs_ticketing.php") && sb_jobs_is_backjob()) ? "active" : ""; ?>">BackJobs<?php echo ($sb_branch_backjobs_receive_count + $sb_branch_backjobs_payment_count + $sb_branch_backjobs_payment_fix_count) > 0 ? sb_badge($sb_branch_backjobs_receive_count + $sb_branch_backjobs_payment_count + $sb_branch_backjobs_payment_fix_count) : ""; ?></a>
                <a href="goldsmith_accomplishments.php?view=my_queue" class="<?php echo (sb_is_page("goldsmith_accomplishments.php") && ($_GET["view"] ?? "my_queue") === "my_queue") ? "active" : ""; ?>">Assigned to SW Asia<?php echo $sb_goldsmith_assigned_badge; ?></a>
                <a href="goldsmith_accomplishments.php?view=cancelled" class="<?php echo (sb_is_page("goldsmith_accomplishments.php") && ($_GET["view"] ?? "") === "cancelled") ? "active" : ""; ?>">Cancelled Jobs</a>
            </div>
        </details>

        <a href="reports.php?type=jobs" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
        </a>

    <?php elseif ($sb_is_branch): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <details class="side-dropdown" <?php echo sb_is_page("pouch_delivery.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Pouch Delivery</span></span>
                <?php echo $sb_pouch_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="pouch_delivery.php" class="<?php echo (sb_is_page("pouch_delivery.php") && ($_GET["view"] ?? "") !== "tracking") ? "active" : ""; ?>">Delivery Workspace</a>
                <a href="pouch_delivery.php?view=tracking#pouch-tracking" class="<?php echo (sb_is_page("pouch_delivery.php") && ($_GET["view"] ?? "") === "tracking") ? "active" : ""; ?>">Pouch Tracking</a>
            </div>
        </details>

        <a href="display_assets.php" class="<?php echo sb_active("display_assets.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("display"); ?><span class="nav-text">Display Asset</span></span><?php echo $sb_display_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo sb_is_page("stock_requests.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Requests</span></span>
                <?php echo $sb_stock_request_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="stock_requests.php?mode=new" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "new") === "new")) ? "active" : ""; ?>">New Request</a>
                <a href="stock_requests.php?mode=my" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "my")) ? "active" : ""; ?>">My Requests</a>
                <a href="stock_requests.php?mode=barcode" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "barcode")) ? "active" : ""; ?>"><span class="submenu-label">Barcode Requests</span><?php echo sb_badge($sb_barcode_pending_count); ?></a>
                <a href="stock_requests.php?mode=certificate" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "certificate")) ? "active" : ""; ?>"><span class="submenu-label">Certificate Requests</span><?php echo sb_badge($sb_certificate_pending_count); ?></a>
            </div>
        </details>

<a href="stock_transfers.php" class="<?php echo sb_active("stock_transfers.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Transfer</span></span><?php echo $sb_stock_transfer_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo sb_is_page("admin_supplies.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Supply Requests</span></span>
                <?php echo $sb_supply_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="admin_supplies.php?mode=request&view=catalog" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "request") === "request") && (($_GET["view"] ?? "catalog") !== "requests")) ? "active" : ""; ?>">Browse Supplies</a>
                <a href="admin_supplies.php?mode=request&view=requests" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "request") === "request") && (($_GET["view"] ?? "") === "requests")) ? "active" : ""; ?>">My Requests</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo (sb_is_page("billing_ticketing.php") || sb_is_page("bsr_ticketing.php") || sb_is_page("booklet_ticketing.php")) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Billing Ticketing</span></span>
                <?php echo sb_badge(($sb_generic_billing_requests_enabled ? intval($sb_billing_pending_count) : 0) + intval($sb_bsr_pending_count) + intval($sb_booklet_pending_count)); ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <?php if ($sb_generic_billing_requests_enabled): ?>
                    <div class="side-submenu-group">Billing Requests</div>
                    <a href="billing_ticketing.php?mode=submit" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") === "submit") ? "active" : ""; ?>">Submit Ticket</a>
                    <a href="billing_ticketing.php?mode=my_requests" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") === "my_requests") ? "active" : ""; ?>">My Requests</a>
                    <a href="billing_ticketing.php?mode=incoming" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") === "incoming") ? "active" : ""; ?>">Incoming Dispatches</a>
                    <a href="billing_ticketing.php?mode=history" class="<?php echo (sb_is_page("billing_ticketing.php") && ($_GET["mode"] ?? "") === "history") ? "active" : ""; ?>">Billing History</a>
                <?php endif; ?>
                <div class="side-submenu-group<?php echo $sb_generic_billing_requests_enabled ? ' side-submenu-group-bsr' : ''; ?>">BSR Ticketing</div>
                <a href="bsr_ticketing.php?mode=send" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "send") === "send")) ? "active" : ""; ?>">Send BSR<?php echo $sb_bsr_badge; ?></a>
                <a href="bsr_ticketing.php?mode=request_form" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "") === "request_form")) ? "active" : ""; ?>">Request Blank Form</a>
                <a href="bsr_ticketing.php?mode=my_form_requests" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "") === "my_form_requests")) ? "active" : ""; ?>">My Form Requests</a>
                <a href="bsr_ticketing.php?mode=history" class="<?php echo (sb_is_page("bsr_ticketing.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">BSR History</a>
                <div class="side-submenu-group side-submenu-group-bsr">Booklet</div>
                <a href="booklet_ticketing.php?page=home" class="<?php echo (sb_is_page("booklet_ticketing.php") && (($_GET["page"] ?? "home") !== "history")) ? "active" : ""; ?>">Booklet<?php echo $sb_booklet_badge; ?></a>
                <a href="booklet_ticketing.php?page=history" class="<?php echo (sb_is_page("booklet_ticketing.php") && (($_GET["page"] ?? "") === "history")) ? "active" : ""; ?>">Booklet History</a>
            </div>
        </details>

        <?php if (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("CARD_TICKETING")): ?>
        <details class="side-dropdown" <?php echo (sb_is_page("card_ticketing.php") || sb_is_page("card_ticket_view.php")) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left nav-left-full-label"><?php echo sb_icon("card"); ?><span class="nav-text nav-text-full-label">Sales Payment Approval</span></span>
                <?php echo $sb_card_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="card_ticketing.php?mode=submit" class="<?php echo (sb_is_page("card_ticketing.php") && ($_GET["mode"] ?? "") === "submit") ? "active" : ""; ?>">New Request</a>
                <a href="card_ticketing.php?mode=my_cards" class="<?php echo (sb_is_page("card_ticketing.php") && ($_GET["mode"] ?? "") === "my_cards") ? "active" : ""; ?>">My Requests</a>
                <a href="card_ticketing.php?mode=approved" class="<?php echo (sb_is_page("card_ticketing.php") && ($_GET["mode"] ?? "") === "approved") ? "active" : ""; ?>">Approved</a>
                <a href="card_ticketing.php?mode=declined" class="<?php echo (sb_is_page("card_ticketing.php") && ($_GET["mode"] ?? "") === "declined") ? "active" : ""; ?>">Declined</a>
                <a href="card_ticketing.php?mode=history" class="<?php echo (sb_is_page("card_ticketing.php") && ($_GET["mode"] ?? "") === "history") ? "active" : ""; ?>">History</a>
            </div>
        </details>
        <?php endif; ?>

        <details class="side-dropdown" <?php echo (sb_is_page("jobs_ticketing.php") || sb_is_page("goldsmith_accomplishments.php")) ? "open" : ""; ?>>
            <summary data-jobs-default-href="jobs_ticketing.php?mode=my_jobs">
                <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Job Ticketing</span></span>
                <?php echo $sb_jobs_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="jobs_ticketing.php?mode=my_jobs" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") === "my_jobs" && !sb_jobs_is_backjob() && !sb_jobs_is_quotation()) ? "active" : ""; ?>">Active Jobs<?php echo $sb_branch_jobs_payment_badge; ?></a>
                <a href="jobs_ticketing.php?mode=for_receive" class="<?php echo (sb_is_page("jobs_ticketing.php") && ($_GET["mode"] ?? "") === "for_receive" && !sb_jobs_is_backjob() && !sb_jobs_is_quotation()) ? "active" : ""; ?>">For Client Release<?php echo $sb_branch_jobs_receive_badge; ?></a>
                <a href="jobs_ticketing.php?mode=my_jobs&ticket_type=quotation" class="<?php echo (sb_is_page("jobs_ticketing.php") && sb_jobs_is_quotation()) ? "active" : ""; ?>">Quotations<?php echo $sb_quotation_badge; ?></a>
                <a href="jobs_ticketing.php?mode=my_jobs&ticket_type=backjob" class="<?php echo (sb_is_page("jobs_ticketing.php") && sb_jobs_is_backjob()) ? "active" : ""; ?>">BackJobs<?php echo ($sb_branch_backjobs_receive_count + $sb_branch_backjobs_payment_count + $sb_branch_backjobs_payment_fix_count) > 0 ? sb_badge($sb_branch_backjobs_receive_count + $sb_branch_backjobs_payment_count + $sb_branch_backjobs_payment_fix_count) : ""; ?></a>
                <?php if (in_array($sb_branch, ["OFAR", "OMOA", "OBIC", "SWASIA"], true)): ?>
                    <a href="goldsmith_accomplishments.php?view=my_queue" class="<?php echo (sb_is_page("goldsmith_accomplishments.php") && ($_GET["view"] ?? "my_queue") === "my_queue") ? "active" : ""; ?>">Goldsmith Processing<?php echo $sb_goldsmith_assigned_badge; ?></a>
                    <a href="goldsmith_accomplishments.php?view=cancelled" class="<?php echo (sb_is_page("goldsmith_accomplishments.php") && ($_GET["view"] ?? "") === "cancelled") ? "active" : ""; ?>">Cancelled Jobs</a>
                <?php elseif ($sb_branch === "OGAL"): ?>
                    <a href="goldsmith_accomplishments.php?view=my_queue" class="<?php echo (sb_is_page("goldsmith_accomplishments.php") && ($_GET["view"] ?? "my_queue") === "my_queue") ? "active" : ""; ?>">Goldsmith Progress<?php echo $sb_goldsmith_assigned_badge; ?></a>
                <?php endif; ?>
            </div>
        </details>

        <details class="side-dropdown" <?php echo sb_is_page("audit.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("audit"); ?><span class="nav-text">Audit Notices</span></span>
                <?php echo $sb_audit_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="audit.php?mode=for_response" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "for_response") ? "active" : ""; ?>">For Response</a>
                <a href="audit.php?mode=submitted" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "submitted") ? "active" : ""; ?>">Submitted Responses</a>
                <a href="audit.php?mode=resolved" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "resolved") ? "active" : ""; ?>">Resolved Findings</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo sb_is_page("creatives.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("creative"); ?><span class="nav-text">Marketing Requests</span></span>
                <?php echo $sb_creatives_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="creatives.php?mode=submit" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "submit") ? "active" : ""; ?>">Submit Request</a>
                <a href="creatives.php?mode=my_requests" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "my_requests") ? "active" : ""; ?>">My Requests</a>
                <a href="creatives.php?mode=for_receive" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "for_receive") ? "active" : ""; ?>">For Receive</a>
                <a href="creatives.php?mode=completed" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "completed") ? "active" : ""; ?>">Received / Completed</a>
            </div>
        </details>


    <?php elseif ($sb_is_sm): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <details class="side-dropdown" <?php echo sb_is_page("pouch_delivery.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Pouch Delivery</span></span>
                <?php echo $sb_pouch_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="pouch_delivery.php" class="<?php echo (sb_is_page("pouch_delivery.php") && ($_GET["view"] ?? "") !== "tracking") ? "active" : ""; ?>">Delivery Workspace</a>
                <a href="pouch_delivery.php?view=tracking#pouch-tracking" class="<?php echo (sb_is_page("pouch_delivery.php") && ($_GET["view"] ?? "") === "tracking") ? "active" : ""; ?>">Pouch Tracking</a>
            </div>
        </details>

        <a href="display_assets.php" class="<?php echo sb_active("display_assets.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("display"); ?><span class="nav-text">Display Asset</span></span><?php echo $sb_display_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo sb_is_page("stock_requests.php") ? "open" : ""; ?>>
            <summary><span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Requests</span></span><?php echo $sb_stock_request_badge; ?><span class="chev">&#8964;</span></summary>
            <div class="side-submenu">
                <a href="stock_requests.php?mode=branch" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "branch") === "branch")) ? "active" : ""; ?>">Branch Requests</a>
                <a href="stock_requests.php?mode=barcode" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "barcode")) ? "active" : ""; ?>"><span class="submenu-label">Barcode Requests</span><?php echo sb_badge($sb_barcode_pending_count); ?></a>
                <a href="stock_requests.php?mode=certificate" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "certificate")) ? "active" : ""; ?>"><span class="submenu-label">Certificate Requests</span><?php echo sb_badge($sb_certificate_pending_count); ?></a>
                <a href="stock_requests.php?mode=replenishment" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "replenishment")) ? "active" : ""; ?>">My Replenishment</a>
                <a href="stock_requests.php?mode=docs" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "docs")) ? "active" : ""; ?>">Manager Approval</a>
                <a href="stock_requests.php?mode=receive" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "receive")) ? "active" : ""; ?>">For Receive</a>
                <a href="stock_requests.php?mode=inventory" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "inventory")) ? "active" : ""; ?>">Inventory</a>
                <a href="stock_requests.php?mode=history" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">History</a>
            </div>
        </details>

<a href="stock_transfers.php" class="<?php echo sb_active("stock_transfers.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Transfer</span></span><?php echo $sb_stock_transfer_badge; ?>
        </a>

        <details class="side-dropdown" <?php echo sb_is_page("admin_supplies.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Supply Requests</span></span>
                <?php echo $sb_supply_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="admin_supplies.php?mode=request&view=catalog" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "request") === "request") && (($_GET["view"] ?? "catalog") !== "requests")) ? "active" : ""; ?>">New Request</a>
                <a href="admin_supplies.php?mode=request&view=requests" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "request") === "request") && (($_GET["view"] ?? "") === "requests")) ? "active" : ""; ?>">My Requests</a>
            </div>
        </details>

        <a href="stock_reimbursements.php?mode=my" class="<?php echo sb_active("stock_reimbursements.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">For Reimbursement</span></span><?php echo $sb_reimbursement_badge; ?>
        </a>

        <?php
            /* PATCH V2 399: Stock Control keeps the grouped workspace, but ticket types now have
             * dedicated sidebar destinations. Normal Jobs Monitoring is OFJI / Stock Control only. */
            $sb_stock_jobs_workspace = strtolower(trim((string)($_GET["workspace"] ?? "")));
            $sb_stock_jobs_monitor_view = strtolower(trim((string)($_GET["view"] ?? "all")));
            if (!in_array($sb_stock_jobs_workspace, ["overview","work_queue","monitoring","create_submit"], true)) {
                if (sb_is_page("goldsmith_accomplishments.php")) $sb_stock_jobs_workspace = "work_queue";
                elseif (sb_is_page("jobs_ticketing.php") && strtolower(trim((string)($_GET["mode"] ?? ""))) === "submit") $sb_stock_jobs_workspace = "create_submit";
                elseif (sb_is_page("jobs_ticketing.php") && trim((string)($_GET["mode"] ?? "")) === "") $sb_stock_jobs_workspace = "overview";
                elseif (sb_is_page("jobs_ticketing.php")) $sb_stock_jobs_workspace = "monitoring";
            }
            if (!in_array($sb_stock_jobs_monitor_view, ["all","quotations","backjobs","completed","cancelled"], true)) {
                $sb_stock_jobs_monitor_view = "all";
            }
        ?>
        <details class="side-dropdown" <?php echo (sb_is_page("jobs_ticketing.php") || sb_is_page("goldsmith_accomplishments.php")) ? "open" : ""; ?>>
            <summary data-jobs-default-href="jobs_ticketing.php?workspace=overview" data-static-badge="1">
                <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Jobs Ticketing</span></span>
                <?php $sb_stock_wq_badge = sb_badge(intval($sb_stock_wq_count ?? 0)); echo $sb_stock_wq_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="jobs_ticketing.php?workspace=overview" class="<?php echo $sb_stock_jobs_workspace === "overview" ? "active" : ""; ?>">Overview</a>
                <a href="jobs_ticketing.php?workspace=work_queue&queue=my" class="<?php echo $sb_stock_jobs_workspace === "work_queue" ? "active" : ""; ?>">Work Queue<?php echo $sb_stock_wq_badge; ?></a>
                <a href="jobs_ticketing.php?workspace=monitoring&view=all" class="<?php echo ($sb_stock_jobs_workspace === "monitoring" && in_array($sb_stock_jobs_monitor_view, ["all","completed","cancelled"], true)) ? "active" : ""; ?>">OFJI Jobs</a>
                <a href="jobs_ticketing.php?workspace=monitoring&view=quotations" class="<?php echo ($sb_stock_jobs_workspace === "monitoring" && $sb_stock_jobs_monitor_view === "quotations") ? "active" : ""; ?>">Quotations<?php echo $sb_quotation_badge; ?></a>
                <a href="jobs_ticketing.php?workspace=monitoring&view=backjobs" class="<?php echo ($sb_stock_jobs_workspace === "monitoring" && $sb_stock_jobs_monitor_view === "backjobs") ? "active" : ""; ?>">BackJobs<?php echo $sb_backjobs_badge; ?></a>
                <a href="jobs_ticketing.php?workspace=create_submit" class="<?php echo $sb_stock_jobs_workspace === "create_submit" ? "active" : ""; ?>">Create / Submit</a>
            </div>
        </details>


        <details class="side-dropdown" <?php echo sb_is_page("reports.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="reports.php?type=jobs" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "jobs")) === "jobs") ? "active" : ""; ?>">Jobs Reports</a>
                <a href="reports.php?type=pouch" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "")) === "pouch") ? "active" : ""; ?>">Pouch Reports</a>
                <a href="reports.php?type=stock" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "")) === "stock") ? "active" : ""; ?>">Stock Reports</a>
            </div>
        </details>

        <a href="activity_logs.php" class="<?php echo sb_active("activity_logs.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">History</span></span>
        </a>

    <?php elseif ($sb_is_creatives): ?>
        <a href="creatives.php?mode=dashboard" class="<?php echo sb_active("creatives.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <details class="side-dropdown" <?php echo sb_is_page("creatives.php") && in_array(($_GET["mode"] ?? ""), ["dashboard", "branch_requests", "approved"]) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("creative"); ?><span class="nav-text">Branch Requests</span></span>
                <?php echo $sb_creatives_badge; ?><span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="creatives.php?mode=branch_requests" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "branch_requests") ? "active" : ""; ?>">For Review</a>
                <a href="creatives.php?mode=approved" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "approved") ? "active" : ""; ?>">Approved Requests</a>
                <a href="creatives.php?mode=dashboard" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "dashboard") ? "active" : ""; ?>">All Requests</a>
            </div>
        </details>

        <details class="side-dropdown" <?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "dispatch") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Dispatch to Branch</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="creatives.php?mode=dispatch" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "dispatch") ? "active" : ""; ?>">For Dispatch / Transit</a>
                <a href="creatives.php?mode=completed" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "completed") ? "active" : ""; ?>">Completed</a>
            </div>
        </details>

        <a href="creatives.php?mode=reports" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "reports") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
        </a>

        <a href="creatives.php?mode=masterlist" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "masterlist") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("masterlist"); ?><span class="nav-text">Masterlist</span></span>
        </a>

        <a href="creatives.php?mode=history" class="<?php echo (sb_is_page("creatives.php") && ($_GET["mode"] ?? "") === "history") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">History Logs</span></span>
        </a>

    <?php elseif ($sb_is_audit): ?>
        <a href="dashboard.php" class="<?php echo sb_is_page("dashboard.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>
        <?php if ($sb_is_mp_mgr) { sb_mp_directory_group(); } ?>

        <details class="side-dropdown" <?php echo (sb_is_page("charges_monitoring.php") || sb_is_page("audit_dashboard.php")) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Charges Report</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="audit_dashboard.php" class="<?php echo sb_is_page("audit_dashboard.php") ? "active" : ""; ?>">Dashboard</a>
                <a href="charges_monitoring.php?view=entry&type=EMPLOYEE" class="<?php echo (sb_is_page("charges_monitoring.php") && ($_GET["view"] ?? "") === "entry") ? "active" : ""; ?>">New Entry</a>
                <a href="charges_monitoring.php?view=bulk&type=EMPLOYEE" class="<?php echo (sb_is_page("charges_monitoring.php") && ($_GET["view"] ?? "") === "bulk") ? "active" : ""; ?>">Bulk Entry</a>
                <a href="charges_monitoring.php?view=records&type=EMPLOYEE" class="<?php echo (sb_is_page("charges_monitoring.php") && in_array(($_GET["view"] ?? "records"), ["records", "module"], true)) ? "active" : ""; ?>">Records</a>
                <a href="charges_monitoring.php?view=import" class="<?php echo (sb_is_page("charges_monitoring.php") && ($_GET["view"] ?? "") === "import") ? "active" : ""; ?>">Import / Export Excel</a>
            </div>
        </details>

        <!-- ORDESK sidebar V2.685 adj-entry=<?php echo $sb_adjustment_entry_allowed ? "1" : "0"; ?> -->
        <details class="side-dropdown" <?php echo sb_is_page("adjustment_report.php") ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Adjustment Report</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <a href="adjustment_report.php?view=dashboard" class="<?php echo (sb_is_page("adjustment_report.php") && ($_GET["view"] ?? "dashboard") === "dashboard") ? "active" : ""; ?>">Dashboard</a>
                <a href="adjustment_report.php?view=monitoring" class="<?php echo (sb_is_page("adjustment_report.php") && ($_GET["view"] ?? "") === "monitoring") ? "active" : ""; ?>">Adjustment Monitoring</a>
                <a href="adjustment_report.php?view=records" class="<?php echo (sb_is_page("adjustment_report.php") && in_array(($_GET["view"] ?? ""), ["records", "detail"], true)) ? "active" : ""; ?>">Records</a>
                <?php if ($sb_adjustment_entry_allowed): ?>
                <a href="adjustment_report.php?view=entry" class="<?php echo (sb_is_page("adjustment_report.php") && ($_GET["view"] ?? "") === "entry") ? "active" : ""; ?>">New Entry</a>
                <a href="adjustment_report.php?view=bulk" class="<?php echo (sb_is_page("adjustment_report.php") && ($_GET["view"] ?? "") === "bulk") ? "active" : ""; ?>">Bulk Entry</a>
                <?php endif; ?>
                <a href="adjustment_report.php?view=import" class="<?php echo (sb_is_page("adjustment_report.php") && ($_GET["view"] ?? "") === "import") ? "active" : ""; ?>">Import Excel</a>
            </div>
        </details>

        <?php if (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("AUDIT_CALENDAR")): ?>
        <?php if ($sb_is_audit_tc): ?>
        <details class="side-dropdown" <?php echo (sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') !== 'transpo') ? "open" : ""; ?>>
            <summary><span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Audit Calendar</span></span><span class="chev">&#8964;</span></summary>
            <div class="side-submenu">
                <a href="audit_calendar.php?workspace=report" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'report' ? 'active' : ''; ?>">Dashboard</a>
                <?php /* V2.904: Audit Overview is a tab of Summary Schedule; this link carries both counts. */ ?>
                <a href="audit_calendar.php?workspace=calendar" data-live-badge="AUDIT_CALENDAR_ALL" class="<?php echo sb_is_page("audit_calendar.php") && in_array($_GET['workspace'] ?? 'calendar', ['calendar', 'schedule', 'branches'], true) ? 'active' : ''; ?>">Summary Schedule</a>
                <?php if (!function_exists("ordesk_can_manage_module") || ordesk_can_manage_module("AUDIT_CALENDAR")): ?>
                <a href="audit_calendar.php?view=dashboard&amp;workspace=create" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'create' ? 'active' : ''; ?>">Schedule Creation</a>
                <?php endif; ?>
                <a href="audit_calendar.php?workspace=records" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'records' ? 'active' : ''; ?>">Records</a>
            </div>
        </details>
        <?php $sb_field_cal(); ?>
        <?php /* V2.964: every Audit manager sees it; only raw TC / System Admin get Releases + Download report, others see P2P rates read-only. */ ?>
        <a href="audit_calendar.php?view=dashboard&amp;workspace=transpo" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'transpo' ? 'active' : ''; ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Transpo Liquidation</span></span>
        </a>
        <?php else: ?>
        <a href="audit_calendar.php" class="<?php echo sb_is_page("audit_calendar.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Audit Calendar</span></span>
        </a>
        <?php $sb_field_cal(); ?>
        <?php endif; ?>
        <?php endif; ?>

        <!-- patch-v2.686 audit-tc=<?php echo $sb_is_audit_tc ? "1" : "0"; ?> -->
                <?php if (!$sb_is_mp_mgr && $sb_is_audit_tc): // MP Directory sits under Home for the Manpower Planning Manager ?>
        <!-- patch-v2.688 -->
        <details class="side-dropdown" <?php echo (sb_is_page('audit_directory.php')||sb_is_page('audit_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Audit Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="audit_directory.php" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="audit_directory.php?view=list" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="audit_team.php" class="<?php echo sb_active('audit_team.php'); ?>">My Audit Team</a>
          </div>
        </details>
        <?php endif; ?>

        <a href="audit.php?mode=reports" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "reports") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
        </a>

        <a href="audit.php?mode=masterlist" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "masterlist") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("masterlist"); ?><span class="nav-text">Masterlist</span></span>
        </a>

        <a href="audit.php?mode=history" class="<?php echo (sb_is_page("audit.php") && ($_GET["mode"] ?? "") === "history") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">History Logs</span></span>
        </a>

    <?php elseif ($sb_is_pmmd_tc): ?>
        <?php $sb_pt = sb_is_page("pmmd_tracking.php") ? (string)($_GET["tab"] ?? "materials") : ""; if ($sb_pt === "reports") $sb_pt = "dashboard"; /* old link alias */ ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <a href="pmmd_tracking.php?tab=dashboard" class="<?php echo $sb_pt === "dashboard" ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Dashboard</span></span>
        </a>
        <a href="pmmd_tracking.php?tab=materials" class="<?php echo ($sb_pt === "materials" || $sb_pt === "") && sb_is_page("pmmd_tracking.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Materials Inventory</span></span><?php echo sb_badge($sb_pmmd_low_count); ?>
        </a>
        <a href="pmmd_tracking.php?tab=projects" class="<?php echo $sb_pt === "projects" ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("jobs"); ?><span class="nav-text">Projects</span></span>
        </a>
        <a href="pmmd_tracking.php?tab=partners" class="<?php echo $sb_pt === "partners" ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("users"); ?><span class="nav-text">Contractors &amp; Suppliers</span></span>
        </a>
        <a href="pmmd_tracking.php?tab=showcases" class="<?php echo $sb_pt === "showcases" ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("display"); ?><span class="nav-text">Showcases</span></span>
        </a>

    <?php elseif ($sb_is_pmmd): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <a href="pouch_delivery.php" class="<?php echo sb_active("pouch_delivery.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Pouch Courier</span></span><?php echo $sb_pouch_badge; ?>
        </a>

        <a href="reports.php?type=pouch" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Pouch Reports</span></span>
        </a>

    <?php elseif ($sb_is_admin_office || $sb_is_adl): ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>


        <?php if ($sb_is_adl): ?>
            <?php if (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("CARD_TICKETING")): ?>
            <a href="card_ticketing.php?mode=pending" class="<?php echo (sb_is_page("card_ticketing.php") || sb_is_page("card_ticket_view.php")) ? "active" : ""; ?>">
                <span class="nav-left nav-left-full-label"><?php echo sb_icon("card"); ?><span class="nav-text nav-text-full-label">Sales Payment Approval</span></span><?php echo $sb_card_badge; ?>
            </a>
            <?php endif; ?>
            <a href="admin_supplies.php?mode=approvals" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "approvals") === "approvals")) ? "active" : ""; ?>">
                <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Pending Approvals</span></span><?php echo $sb_supply_badge; ?>
            </a>
            <a href="admin_supplies.php?mode=history" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">
                <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">Approval History</span></span>
            </a>
            <a href="telegram_adl_link.php" class="<?php echo sb_active("telegram_adl_link.php"); ?>">
                <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">ADL Telegram Link</span></span>
            </a>
            <?php if ($sb_is_manager_approver): ?>
            <a href="stock_requests.php?mode=manager" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "manager") === "manager")) ? "active" : ""; ?>"><span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Manager Approvals</span></span><?php echo $sb_stock_request_badge; ?></a>
            <a href="stock_requests.php?mode=history" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>"><span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">Approval History</span></span></a>
            <a href="telegram_manager_link.php" class="<?php echo sb_active("telegram_manager_link.php"); ?>"><span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Manager Telegram Link</span></span></a>
            <?php endif; ?>

            <details class="side-dropdown" <?php echo sb_is_page("reports.php") ? "open" : ""; ?>>
                <summary>
                    <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Branch Reports</span></span>
                    <span class="chev">&#8964;</span>
                </summary>
                <div class="side-submenu">
                    <a href="reports.php?type=jobs" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "jobs")) === "jobs") ? "active" : ""; ?>">Jobs Reports</a>
                    <a href="reports.php?type=pouch" class="<?php echo (sb_is_page("reports.php") && strtolower((string)($_GET["type"] ?? "")) === "pouch") ? "active" : ""; ?>">Pouch Reports</a>
                </div>
            </details>
        <?php else: ?>
            <details class="side-dropdown" <?php echo sb_is_page("stock_requests.php") ? "open" : ""; ?>>
                <summary><span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Stock Requests</span></span><?php echo $sb_stock_request_badge; ?><span class="chev">&#8964;</span></summary>
                <div class="side-submenu">
                    <?php if ($sb_is_manager_approver): ?><a href="stock_requests.php?mode=manager" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "manager")) ? "active" : ""; ?>">Manager Approvals</a><?php endif; ?>
                    <a href="stock_requests.php?mode=admin" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "admin") === "admin")) ? "active" : ""; ?>">For Release</a>
                    <a href="stock_requests.php?mode=history" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">History</a>
                    <?php if ($sb_is_manager_approver): ?><a href="telegram_manager_link.php" class="<?php echo sb_active("telegram_manager_link.php"); ?>">Manager Telegram Link</a><?php endif; ?>
                </div>
            </details>

            <details class="side-dropdown" <?php echo sb_is_page("stock_reimbursements.php") ? "open" : ""; ?>>
                <summary><span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Reimbursements</span></span><?php echo $sb_reimbursement_badge; ?><span class="chev">&#8964;</span></summary>
                <div class="side-submenu">
                    <a href="stock_reimbursements.php?mode=admin" class="<?php echo (sb_is_page("stock_reimbursements.php") && (($_GET["mode"] ?? "admin") === "admin")) ? "active" : ""; ?>">For Approval</a>
                    <a href="stock_reimbursements.php?mode=history" class="<?php echo (sb_is_page("stock_reimbursements.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">History</a>
                </div>
            </details>

            <details class="side-dropdown" <?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "requests") !== "reports")) ? "open" : ""; ?>>
                <summary>
                    <span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Admin Office Supplies</span></span>
                    <?php echo $sb_supply_badge; ?><span class="chev">&#8964;</span>
                </summary>
                <div class="side-submenu">
                    <a href="admin_supplies.php?mode=requests" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "requests") === "requests")) ? "active" : ""; ?>">Processing</a>
                    <a href="admin_supplies.php?mode=inventory" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "") === "inventory")) ? "active" : ""; ?>">Inventory</a>
                    <a href="admin_supplies.php?mode=movements" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "") === "movements")) ? "active" : ""; ?>">Stock Movements</a>
                    <a href="admin_supplies.php?mode=history" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">History</a>
                </div>
            </details>

            <a href="admin_supplies.php?mode=reports" class="<?php echo (sb_is_page("admin_supplies.php") && (($_GET["mode"] ?? "") === "reports")) ? "active" : ""; ?>">
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
            </a>

            <?php if (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("DORM")): ?>
            <a href="dorm.php" class="<?php echo sb_is_page("dorm.php") ? "active" : ""; ?>">
                <span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Dorm</span></span>
            </a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($sb_is_admin_office_mgr): ?>
        <details class="side-dropdown" <?php echo (sb_is_page('admin_office_directory.php')||sb_is_page('admin_office_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Admin Section Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="admin_office_directory.php?view=dashboard" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="admin_office_directory.php?view=list" class="<?php echo sb_is_page('admin_office_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="admin_office_team.php" class="<?php echo sb_active('admin_office_team.php'); ?>">My Admin Section Team</a>
          </div>
        </details>
        <?php endif; ?>

    <?php elseif ((function_exists("ordesk_is_accounting_team") && ordesk_is_accounting_team()) || (function_exists("ordesk_is_cash_management_team") && ordesk_is_cash_management_team())): ?>
        <?php /* V2.950 Accounting sees only Home; its Accounting dropdown, System Support and Profile render below. */ ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

    <?php else: ?>
        <a href="dashboard.php" class="<?php echo sb_active("dashboard.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("dashboard"); ?><span class="nav-text">Home</span></span>
        </a><?php echo $sb_cea_html ?? ""; ?>

        <a href="inventory.php" class="<?php echo sb_active("inventory.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Inventory</span></span>
        </a>

        <a href="pouch_delivery.php" class="<?php echo sb_active("pouch_delivery.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("pouch"); ?><span class="nav-text">Pouch Delivery</span></span><?php echo $sb_pouch_badge; ?>
        </a>

        <a href="display_assets.php" class="<?php echo sb_active("display_assets.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("display"); ?><span class="nav-text">Display Asset</span></span><?php echo $sb_display_badge; ?>
        </a>

        <a href="billing_ticketing.php?mode=branch_requests" class="<?php echo sb_active("billing_ticketing.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Billing Ticketing</span></span><?php echo $sb_billing_badge; ?>
        </a>

        <a href="creatives.php?mode=dashboard" class="<?php echo sb_active("creatives.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("creative"); ?><span class="nav-text">Marketing Materials</span></span><?php echo $sb_creatives_badge; ?>
        </a>

        <a href="audit.php?mode=dashboard" class="<?php echo sb_active("audit.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("audit"); ?><span class="nav-text">Audit Monitoring</span></span><?php echo $sb_audit_badge; ?>
        </a>

        <a href="users.php" class="<?php echo sb_active("users.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("users"); ?><span class="nav-text">Users</span></span>
        </a>

        <a href="reports.php" class="<?php echo sb_active("reports.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Reports</span></span>
        </a>

        <a href="activity_logs.php" class="<?php echo sb_active("activity_logs.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">History</span></span>
        </a>
    <?php endif; ?>

    <?php if ($sb_is_card_special_approver && !$sb_is_billing && !$sb_is_adl && !$sb_is_branch && (!function_exists("ordesk_can_access_module") || ordesk_can_access_module("CARD_TICKETING"))): ?>
        <a href="card_ticketing.php?mode=pending" class="<?php echo (sb_is_page("card_ticketing.php") || sb_is_page("card_ticket_view.php")) ? "active" : ""; ?>">
            <span class="nav-left nav-left-full-label"><?php echo sb_icon("card"); ?><span class="nav-text nav-text-full-label">Sales Payment Approval</span></span><?php echo $sb_card_badge; ?>
        </a>
    <?php endif; ?>

    <?php $sbAcmKind = isset($sbAcm['kind']) ? $sbAcm['kind'] : '';
    $sb_charges_last = !$sb_is_ceo && function_exists("ordesk_is_accounting_team") && ordesk_is_accounting_team();
    if ($sb_charges_last) ob_start(); ?>
    <?php if (!$sb_is_audit && !$sb_is_ceo && !in_array($sbAcmKind, ['', 'ADMIN', 'AUDIT'], true)): ?>
        <?php $sbAcmView = sb_is_page("charges_monitoring.php") ? strtolower((string)($_GET["view"] ?? "")) : ""; ?>
        <details class="side-dropdown" <?php echo (sb_is_page("charges_monitoring.php") || sb_is_page("audit_dashboard.php")) ? "open" : ""; ?>>
            <summary>
                <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Charges Report</span></span>
                <span class="chev">&#8964;</span>
            </summary>
            <div class="side-submenu">
                <?php if (acm_actor_can($sbAcm, 'dashboard') || $sb_can_view_shared_charges_dashboard): ?><a href="audit_dashboard.php" class="<?php echo sb_is_page("audit_dashboard.php") ? "active" : ""; ?>">Dashboard</a><?php endif; ?>
                <?php if (acm_actor_can($sbAcm, 'billing')): ?><a href="charges_monitoring.php?view=billing" class="<?php echo $sbAcmView === "billing" ? "active" : ""; ?>">Billing Review</a><?php endif; ?>
                <?php if (acm_actor_can($sbAcm, 'entry')): ?><a href="charges_monitoring.php?view=entry&type=EMPLOYEE" class="<?php echo $sbAcmView === "entry" ? "active" : ""; ?>">New Entry</a><?php endif; ?>
                <?php if (acm_actor_can($sbAcm, 'records')): ?><a href="charges_monitoring.php?view=records" class="<?php echo $sbAcmView === "records" ? "active" : ""; ?>">Records</a>
                <?php elseif (acm_actor_can($sbAcm, 'my')): ?><a href="charges_monitoring.php?view=my" class="<?php echo $sbAcmView === "my" ? "active" : ""; ?>">My Entries</a><?php endif; ?>
            </div>
        </details>
    <?php elseif ($sb_can_view_shared_charges_dashboard): ?>
        <a href="audit_dashboard.php" class="<?php echo sb_is_page("audit_dashboard.php") ? "active" : ""; ?>" title="Read-only Charges Report analytics">
            <span class="nav-left"><?php echo sb_icon("reports"); ?><span class="nav-text">Charges Dashboard</span></span>
        </a>
    <?php endif; ?>
    <?php $sb_charges_html = $sb_charges_last ? ob_get_clean() : ""; ?>

    <?php if (!$sb_has_custom_access && $sb_is_manager_approver && !$sb_is_manager_oversight && !$sb_is_admin && !$sb_is_admin_office && !$sb_is_adl): ?>
        <a href="stock_requests.php?mode=manager" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "manager") === "manager")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">Manager Approvals</span></span><?php echo $sb_stock_request_badge; ?>
        </a>
        <a href="stock_requests.php?mode=history" class="<?php echo (sb_is_page("stock_requests.php") && (($_GET["mode"] ?? "") === "history")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("history"); ?><span class="nav-text">Approval History</span></span>
        </a>
        <a href="telegram_manager_link.php" class="<?php echo sb_active("telegram_manager_link.php"); ?>">
            <span class="nav-left"><?php echo sb_icon("telegram"); ?><span class="nav-text">Manager Telegram Link</span></span>
        </a>
    <?php endif; ?>

    <?php
    // PATCH 363: If USER_CONTROL already came from the custom-access menu above,
    // do not render a second MIS User Control entry. MIS without that assigned
    // module still keeps workspace troubleshooting access from PATCH 362.
    $sb_mis_custom_user_control = $sb_has_custom_access && isset($sb_custom_modules["USER_CONTROL"]);
    if ($sb_is_mis && !$sb_is_admin && !$sb_mis_custom_user_control): ?>
        <a href="admin_users_control.php" class="<?php echo (sb_is_page("admin_users_control.php") || sb_is_page("users.php")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("users"); ?><span class="nav-text">User Control</span></span>
        </a>
    <?php endif; ?>

    <?php /* MIS TC/Manager (also System Admin acting as one): MIS Directory group; the parent manager gets the combined group instead. */
    if ($sb_is_mis_mgr): ?>
    <details class="side-dropdown" <?php echo (sb_is_page('mis_directory.php')||sb_is_page('mis_team.php'))?'open':''; ?>>
      <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">MIS Directory</span></span><span class="chev">&#8964;</span></summary>
      <div class="side-submenu">
        <a href="mis_directory.php?view=dashboard" class="<?php echo sb_is_page('mis_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
        <a href="mis_directory.php?view=list" class="<?php echo sb_is_page('mis_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
        <a href="mis_team.php" class="<?php echo sb_active('mis_team.php'); ?>">My MIS Team</a>
      </div>
    </details>
    <?php endif; ?>

    <?php if (!$sb_field_cal_done) $sb_field_cal(); ?>
    <?php /* V2.858 MIS Ticketing: branch files, MIS/Admin work the queue (badge = pending). */
    $sb_mis_ticket_staff = $sb_is_admin || $sb_is_mis;
    $sb_mis_filer = ($sb_is_branch && $sb_branch !== "") || $sb_role === "STOCK_CONTROL" || $sb_is_hr;
    if ($sb_mis_ticket_staff || $sb_mis_filer):
        $sb_mis_ticket_badge = "";
        if ($sb_mis_ticket_staff && sb_table_exists($conn, "mis_tickets")) {
            $sb_mis_ticket_badge = sb_badge(sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM mis_tickets WHERE status='PENDING'"));
        }
        $sb_mis_ticket_mode = strtolower((string)($_GET["mode"] ?? ""));
        $sb_mis_ticket_list = $sb_mis_ticket_staff ? "all" : "my"; ?>
    <details class="side-dropdown" <?php echo sb_is_page("mis_ticketing.php") ? "open" : ""; ?>>
        <summary>
            <span class="nav-left"><?php echo sb_icon("ticket"); ?><span class="nav-text">MIS Ticketing</span></span><?php echo $sb_mis_ticket_badge; ?>
            <span class="chev">&#8964;</span>
        </summary>
        <div class="side-submenu">
            <?php if ($sb_mis_filer): /* branches + Stock Control file tickets; MIS works the queue */ ?>
            <a href="mis_ticketing.php?mode=new" class="<?php echo (sb_is_page("mis_ticketing.php") && $sb_mis_ticket_mode === "new") ? "active" : ""; ?>">New Ticket</a>
            <?php endif; ?>
            <a href="mis_ticketing.php?mode=<?php echo $sb_mis_ticket_list; ?>" class="<?php echo (sb_is_page("mis_ticketing.php") && $sb_mis_ticket_mode !== "new") ? "active" : ""; ?>"><?php echo $sb_mis_ticket_staff ? "All Tickets" : "My Tickets"; ?></a>
        </div>
    </details>
    <?php endif; ?>

    <?php /* V2.949 Accounting payment requests: custom-access users get the catalog link from the loop above (no duplicate). */
    if (!$sb_is_ceo && empty($sb_has_custom_access) && !isset($sb_added_modules["ACCOUNTING_PAYMENTS"]) && function_exists("ordesk_can_access_module") && ordesk_can_access_module("ACCOUNTING_PAYMENTS")): // V2.990 CEO: no Accounting menu
        $sb_ap_ceo = function_exists("ordesk_is_ceo") && ordesk_is_ceo();
        $sb_ap_staff = !$sb_ap_ceo && ((function_exists("ordesk_is_admin") && ordesk_is_admin()) || (function_exists("ordesk_is_accounting_team") && ordesk_is_accounting_team()));
        $sb_ap_queue = $sb_ap_ceo || $sb_ap_staff;
        $sb_ap_badge = "";
        if ($sb_ap_staff && sb_table_exists($conn, "acc_payment_tickets")) {
            $sb_ap_badge = sb_badge(sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM acc_payment_tickets WHERE status='SUBMITTED'"));
        }
        $sb_ap_mode = strtolower((string)($_GET["mode"] ?? ""));
        // V2.1017 Cash Management tab: Cash Management section + Accounting staff/admin; badge = releases waiting to be paid (Cash Management only)
        $sb_ap_cash = function_exists("ordesk_is_cash_management_team") && ordesk_is_cash_management_team();
        $sb_ap_treasury = $sb_ap_cash || $sb_ap_staff;
        $sb_ap_tbadge = ($sb_ap_cash && sb_table_exists($conn, "acc_payment_releases")) ? sb_badge(sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM acc_payment_releases WHERE status='SENT'")) : ""; ?>
    <?php if (!ordesk_is_accounting_team()): /* V2.996 every other user keeps the original Accounting dropdown */ ?>
    <details class="side-dropdown" <?php echo (sb_is_page("accounting_payments.php") || sb_is_page("accounting_cash_advances.php") || sb_is_page("accounting_calendar.php") || sb_is_page("accounting_contracts.php")) ? "open" : ""; ?>>
        <summary>
            <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Accounting</span></span><?php echo $sb_ap_badge; ?>
            <span class="chev">&#8964;</span>
        </summary>
        <div class="side-submenu">
            <?php if (!$sb_ap_ceo && !($sb_ap_cash && !$sb_ap_staff)): /* V2.1017 Cash Management files no requests */ ?>
            <a href="accounting_payments.php?mode=new" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "new") ? "active" : ""; ?>">New Payment Request</a>
            <a href="accounting_payments.php?mode=my" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "my") ? "active" : ""; ?>">My Payment Requests</a>
            <?php endif; ?>
            <?php if ($sb_ap_queue): ?>
            <a href="accounting_payments.php?mode=queue" class="<?php echo (sb_is_page("accounting_payments.php") && ($sb_ap_mode === "queue" || $sb_ap_mode === "")) ? "active" : ""; ?>">Payment Queue</a>
            <?php endif; ?>
            <?php if ($sb_ap_treasury): ?>
            <a href="accounting_payments.php?mode=treasury" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "treasury") ? "active" : ""; ?>">Cash Management<?php echo $sb_ap_tbadge; ?></a>
            <?php endif; ?>
            <?php if (ordesk_can_access_module("ACCOUNTING_CASH_ADVANCE")): // V2.955
                $sb_ca_badge2 = ($sb_ap_staff && sb_table_exists($conn, "acc_cash_advances")) ? sb_badge(sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM acc_cash_advances WHERE status IN ('SUBMITTED','LIQ_SUBMITTED')")) : ""; ?>
            <a href="accounting_cash_advances.php" class="<?php echo sb_is_page("accounting_cash_advances.php") ? "active" : ""; ?>">Cash Advances<?php echo $sb_ca_badge2; ?></a>
            <?php endif; ?>
            <?php if (ordesk_can_access_module("ACCOUNTING_CALENDAR")): // V2.956 ?>
            <a href="accounting_calendar.php" class="<?php echo sb_is_page("accounting_calendar.php") ? "active" : ""; ?>">Calendar</a>
            <?php endif; ?>
            <?php /* V2.957: Admin always; others only when a contract is shared with their department (one EXISTS) */
            $sb_con_dept = ordesk_current_department();
            if (ordesk_can_access_module("ACCOUNTING_CONTRACTS") && (ordesk_is_admin() || (defined("ORDESK_CONTRACTS_SHARE") && ORDESK_CONTRACTS_SHARE && $sb_con_dept !== "" && sb_table_exists($conn, "acc_contract_access")
                && sb_count_prepared($conn, "SELECT EXISTS(SELECT 1 FROM acc_contract_access WHERE department=?) AS total", "s", $sb_con_dept) > 0))): ?>
            <a href="accounting_contracts.php" class="<?php echo sb_is_page("accounting_contracts.php") ? "active" : ""; ?>">Contracts</a>
            <?php endif; ?>
        </div>
    </details>
    <?php else: /* V2.995 Accounting team only: always-open ACCOUNTING section, flat icon links (work in the collapsed rail) */ ?>
    <?php if (!$sb_ap_ceo): ?>
        <?php if (!ordesk_is_accounting_team()): // Accounting handles requests, it does not file them ?>
        <a href="accounting_payments.php?mode=new" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "new") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">New Payment Request</span></span>
        </a>
        <?php endif; ?>
        <a href="accounting_payments.php?mode=my" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "my") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("requests"); ?><span class="nav-text">My Payment Requests</span></span>
        </a>
    <?php endif; ?>
    <?php if ($sb_ap_queue): ?>
        <a href="accounting_payments.php?mode=queue" class="<?php echo (sb_is_page("accounting_payments.php") && ($sb_ap_mode === "queue" || $sb_ap_mode === "")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Payment Queue</span></span><?php echo $sb_ap_badge; ?>
        </a>
    <?php endif; ?>
    <?php if ($sb_ap_treasury): ?>
        <a href="accounting_payments.php?mode=treasury" class="<?php echo (sb_is_page("accounting_payments.php") && $sb_ap_mode === "treasury") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Cash Management</span></span><?php echo $sb_ap_tbadge; ?>
        </a>
    <?php endif; ?>
    <?php if (ordesk_can_access_module("ACCOUNTING_CASH_ADVANCE")): // V2.955
        $sb_ca_badge = ($sb_ap_staff && sb_table_exists($conn, "acc_cash_advances")) ? sb_badge(sb_count_prepared($conn, "SELECT COUNT(*) AS total FROM acc_cash_advances WHERE status IN ('SUBMITTED','LIQ_SUBMITTED')")) : ""; ?>
        <a href="accounting_cash_advances.php" class="<?php echo sb_is_page("accounting_cash_advances.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("card"); ?><span class="nav-text">Cash Advances</span></span><?php echo $sb_ca_badge; ?>
        </a>
    <?php endif; ?>
    <?php if (ordesk_can_access_module("ACCOUNTING_CALENDAR")): // V2.956 ?>
        <a href="accounting_calendar.php" class="<?php echo sb_is_page("accounting_calendar.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Calendar</span></span>
        </a>
    <?php endif; ?>
    <?php if (ordesk_can_access_module("ACCOUNTING_CONTRACTS")): // V2.957 ?>
        <a href="accounting_contracts.php" class="<?php echo sb_is_page("accounting_contracts.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Contracts</span></span>
        </a>
    <?php endif; ?>
    <?php endif; /* accounting team vs others */ ?>
    <?php endif; ?>
    <?php if (!empty($sb_is_ceo) && empty($sb_has_custom_access) && ordesk_can_access_module("ACCOUNTING_CONTRACTS")): /* John 2026-12-01: CEO sees Contracts only (rest of Accounting stays hidden, V2.990) */ ?>
    <a href="accounting_contracts.php" class="<?php echo sb_is_page("accounting_contracts.php") ? "active" : ""; ?>">
        <span class="nav-left"><?php echo sb_icon("billing"); ?><span class="nav-text">Contracts</span></span>
    </a>
    <?php endif; ?>
    <?php echo $sb_charges_html ?? ""; // Accounting team: Charges Report sits below the Accounting section ?>


    <!-- Intern V2.710: Permit Files + Lease of Contract follow the same effective-role server gate. -->
    <?php if (function_exists("ordesk_can_access_module") && ordesk_can_access_module("PERMIT_FILES")): ?>
        <details class="side-dropdown" <?php echo (sb_is_page("permit_files.php") || sb_is_page("lease_of_contract.php")) ? "open" : ""; ?>>
            <summary><span class="nav-left"><?php echo sb_icon("inventory"); ?><span class="nav-text">Administrative Documents</span></span><span class="chev">&#8964;</span></summary>
            <div class="side-submenu">
                <div class="side-submenu-group">Retail</div>
                <?php foreach (["overview" => "Dashboard", "add" => "New Entry", "bulk" => "Bulk Entry", "history" => "Records", "exchange" => "Import/Export Excel"] as $brMode => $brLabel): ?>
                <a href="permit_files.php?mode=<?php echo $brMode; ?>" class="<?php echo (sb_is_page("permit_files.php") && ($_GET["mode"] ?? "overview") === $brMode) ? "active" : ""; ?>"><?php echo $brLabel; ?></a>
                <?php endforeach; ?>
                <div class="side-submenu-group side-submenu-group-bsr">Properties</div>
                <a href="lease_of_contract.php" class="<?php echo sb_is_page("lease_of_contract.php") ? "active" : ""; ?>">Lease of Contract</a>
            </div>
        </details>
    <?php endif; ?>

    <!-- PATCH 355: Global System Support menu restored outside department-specific navigation. -->
    <details class="side-dropdown" <?php echo (sb_is_page("system_support.php") || sb_is_page("support_calendar.php")) ? "open" : ""; ?>>
        <summary>
            <span class="nav-left"><?php echo sb_icon("ticket"); ?><span class="nav-text">System Support</span></span><?php echo $sb_support_badge; ?>
            <span class="chev">&#8964;</span>
        </summary>
        <div class="side-submenu">
            <a href="support_calendar.php" class="<?php echo sb_is_page("support_calendar.php")?'active':''; ?>">Support Calendar</a>
            <?php if ($sb_is_support_operator): ?><a href="system_support.php?mode=new">New Request</a><a href="system_support.php?mode=my">My Requests</a><?php endif; ?>
            <?php if ($sb_is_support_operator): ?>
                <a href="system_support.php?mode=dashboard" class="<?php echo (sb_is_page("system_support.php") && strtolower((string)($_GET["mode"] ?? "dashboard")) === "dashboard") ? "active" : ""; ?>">Support Dashboard</a>
                <a href="system_support.php?mode=all" class="<?php echo (sb_is_page("system_support.php") && strtolower((string)($_GET["mode"] ?? "")) === "all") ? "active" : ""; ?>">All Requests</a>
                <a href="system_support.php?mode=feedback" class="<?php echo (sb_is_page("system_support.php") && strtolower((string)($_GET["mode"] ?? "")) === "feedback") ? "active" : ""; ?>">Feedback &amp; Suggestions</a>
            <?php else: ?>
                <a href="system_support.php?mode=new" class="<?php echo (sb_is_page("system_support.php") && strtolower((string)($_GET["mode"] ?? "")) === "new") ? "active" : ""; ?>">New Request</a>
                <a href="system_support.php?mode=my" class="<?php echo (sb_is_page("system_support.php") && in_array(strtolower((string)($_GET["mode"] ?? "my")), ["my","detail"], true)) ? "active" : ""; ?>">My Requests</a>
                <a href="system_support.php?mode=feedback" class="<?php echo (sb_is_page("system_support.php") && strtolower((string)($_GET["mode"] ?? "")) === "feedback") ? "active" : ""; ?>">Feedback &amp; Suggestions</a>
            <?php endif; ?>
        </div>
    </details>

    <?php $sbRoleMenu = (string)ob_get_clean();
    /* John 2026-12-24: Manpower Planning Manager gets the grouped menu, without Accounting (menu only; pages stay open). */
    if ($sb_mp_menu) { require_once __DIR__ . "/helpers/mp_sidebar.php"; echo mp_sidebar_regroup($sbRoleMenu); $sb_added_modules = array_filter($sb_added_modules, function ($m) { return strpos((string)$m["route"], "accounting_") !== 0; }); }
    else echo $sbRoleMenu;
    foreach ($sb_added_modules as $sbKey => $sbExtra) if (strpos($sbRoleMenu, 'href="' . $sbExtra["route"]) !== false) unset($sb_added_modules[$sbKey]);
    if ($sb_added_modules): ?>
    <div class="side-added">Added Modules</div>
    <?php foreach ($sb_added_modules as $sbExtra): ?>
    <a href="<?php echo sb_h($sbExtra["route"]); ?>" class="<?php echo sb_active(basename((string)parse_url($sbExtra["route"], PHP_URL_PATH))); ?>" title="<?php echo sb_h($sbExtra["label"]); ?>">
        <span class="nav-left"><?php echo sb_icon($sbExtra["icon"]); ?><span class="nav-text"><?php echo sb_h($sbExtra["label"]); ?></span></span>
    </a>
    <?php endforeach; endif; ?>

    <div class="sidebar-footer">
        <a href="profile.php" class="<?php echo (sb_is_page("profile.php") || sb_is_page("telegram_pmmd_link.php")) ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("settings"); ?><span class="nav-text">Profile Settings</span></span>
        </a>

        <?php if (ordesk_admin_mode_active()):
            $footerActor = function_exists("ordesk_admin_actor_snapshot") ? ordesk_admin_actor_snapshot() : [];
            $footerActorLabel = strtoupper(trim((string)($footerActor["role"] ?? "ADMIN"))) === "ADMIN" ? "System Admin" : "MIS Support";
        ?>
            <form method="post" action="admin_user_mode.php" style="margin:0"><?php echo csrf_field(); ?><input type="hidden" name="action" value="stop_mode"><button type="submit" class="sidebar-return-admin" style="width:100%;border:0;background:transparent;color:inherit;text-align:left;cursor:pointer;padding:0"><span class="nav-left"><?php echo sb_icon("logout"); ?><span class="nav-text">Return to <?php echo sb_h($footerActorLabel); ?></span></span></button></form>
        <?php else: ?>
            <a href="logout.php">
                <span class="nav-left"><?php echo sb_icon("logout"); ?><span class="nav-text">Logout</span></span>
            </a>
        <?php endif; ?>
    </div>
</div>

<link rel="stylesheet" href="assets/ordesk-file-preview.css?v=20260807-230">
<?php
// Background push: key stays '' (feature off) when the helper is missing, push is not configured, or an admin is acting as another user.
$pushKey = '';
if (empty($workspaceActor ?? [])) {
    $pushHelper = __DIR__ . "/helpers/push_notifications.php";
    if (is_file($pushHelper)) { require_once $pushHelper; }
    if (function_exists("ordesk_push_public_key")) { try { $pushKey = (string)ordesk_push_public_key(); } catch (Throwable $e) { $pushKey = ''; } }
}
?>
<link rel="stylesheet" href="assets/ordesk-live-notifications.css?v=V2.1080">
<div id="ordeskLiveNotifications" class="ordesk-live-notification-root" data-endpoint="live_notifications.php" data-feedback-unavailable="<?php echo !empty($sb_feedback_count_unknown)?'1':'0'; ?>" data-csrf="<?php echo sb_h(csrf_token()); ?>" data-push-key="<?php echo sb_h($pushKey); ?>" data-push-sw="pmmd-live-sw.js?v=V2.1080">
    <button type="button" class="ordesk-live-bell" data-live-bell aria-label="Notifications" aria-expanded="false" aria-controls="ordeskLiveNotificationPanel">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"></path><path d="M10 21h4"></path></svg>
        <span class="ordesk-live-badge" data-live-badge <?php echo !empty($sb_feedback_count_unknown) || $sb_notifications_pending_count > 0 ? "" : "hidden"; ?>><?php echo !empty($sb_feedback_count_unknown)?'!':intval($sb_notifications_pending_count); ?></span>
        <span class="ordesk-live-dot" data-live-dot aria-hidden="true"></span>
    </button>
    <section id="ordeskLiveNotificationPanel" class="ordesk-live-panel" data-live-panel aria-label="Live notifications">
        <div class="ordesk-live-panel-head">
            <div><h2 class="ordesk-live-panel-title">Notifications</h2><p class="ordesk-live-panel-subtitle">Notifications and page data update automatically.</p></div>
            <button type="button" class="ordesk-live-close" data-live-close aria-label="Close notifications">&times;</button>
        </div>
        <div class="ordesk-live-push-box" data-live-push-box hidden>
            <div class="ordesk-live-push-banner" data-live-push-banner hidden>
                <span class="ordesk-live-push-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"></path><path d="M10 21h4"></path></svg></span>
                <div class="ordesk-live-push-copy">
                    <strong>Get alerts even when ORDESK is closed</strong>
                    <span>Turn on desktop alerts to see items that need your action right away, even with the browser window closed.</span>
                    <div class="ordesk-live-push-actions">
                        <button type="button" class="ordesk-live-push-on" data-live-push-on>Turn on alerts</button>
                        <button type="button" class="ordesk-live-push-later" data-live-push-later>Not now</button>
                    </div>
                </div>
            </div>
            <div class="ordesk-live-push-blocked" data-live-push-blocked hidden>Alerts are blocked in this browser. Click the lock icon next to the address bar, set Notifications to Allow, then reload this page.</div>
        </div>
        <div class="ordesk-live-tools">
            <button type="button" class="ordesk-live-tool" data-live-mark-all>Mark all read</button>
            <button type="button" class="ordesk-live-tool" data-live-sound>Sound Off</button>
            <button type="button" class="ordesk-live-tool is-on" data-live-push hidden>Desktop alerts: On</button>
            <button type="button" class="ordesk-live-tool" data-live-push-off hidden>Turn off</button>
            <span class="ordesk-live-status" data-live-status>Connecting</span>
        </div>
        <div class="ordesk-live-list" data-live-list><div class="ordesk-live-empty">Loading notifications...</div></div>
        <div class="ordesk-live-panel-footer">
            <span class="ordesk-live-count-summary" data-live-summary>Checking your actions...</span>
            <?php if ($sb_has_custom_access || (!$sb_is_sw_asia && !$sb_is_stock_viewer)): ?><a class="ordesk-live-view-all" href="notifications.php">Open Notification Center</a><?php endif; ?>
        </div>
    </section>
</div>
<div id="ordeskLiveToasts" class="ordesk-live-toasts" aria-live="polite" aria-atomic="false"></div>
<script src="assets/ordesk-live-notifications.js?v=V2.1115" defer></script>
<script src="assets/ordesk-file-preview.js?v=20260807-230" defer></script>
<script src="assets/ordesk-scroll-keep.js?v=2.1115" defer></script>

<script>
    (function () {
        const root = document.documentElement;
        const toggle = document.getElementById("ordeskSidebarToggle");
        const storageKey = "ordeskSidebarCollapsed";
        const mobileMenu = document.getElementById("ordeskMobileMenu");
        const mobileSidebar = document.getElementById("ordeskMobileSidebar");
        const mobileClose = mobileSidebar.querySelector(".ordesk-mobile-close");
        const backdrop = document.querySelector(".ordesk-mobile-backdrop");
        const mobileWidth = window.matchMedia("(max-width: 760px)");
        function setMobileMenu(open, restoreFocus) {
            root.classList.toggle("ordesk-mobile-open", open);
            mobileMenu.setAttribute("aria-expanded", String(open));
            backdrop.hidden = !open;
            if (open) mobileClose.focus();
            else if (restoreFocus) mobileMenu.focus();
        }
        mobileMenu.addEventListener("click", function () { setMobileMenu(true, false); });
        mobileClose.addEventListener("click", function () { setMobileMenu(false, true); });
        backdrop.addEventListener("click", function () { setMobileMenu(false, true); });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape" && root.classList.contains("ordesk-mobile-open")) setMobileMenu(false, true);
        });
        mobileWidth.addEventListener("change", function () { if (!mobileWidth.matches) setMobileMenu(false, false); });

        if (!toggle) return;

        function syncToggleLabel() {
            const collapsed = root.classList.contains("ordesk-sidebar-collapsed");
            toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
            toggle.setAttribute("title", collapsed ? "Expand sidebar" : "Collapse sidebar");

            const label = toggle.querySelector(".sidebar-toggle-label");
            if (label) {
                label.textContent = collapsed ? "Expand sidebar" : "Collapse sidebar";
            }
        }

        syncToggleLabel();

        toggle.addEventListener("click", function () {
            const collapsed = root.classList.toggle("ordesk-sidebar-collapsed");
            try {
                localStorage.setItem(storageKey, collapsed ? "1" : "0");
            } catch (error) {
                // Sidebar still toggles for the current page when storage is unavailable.
            }
            syncToggleLabel();
        });

        document.querySelectorAll("[data-jobs-default-href]").forEach(function (summary) {
            summary.addEventListener("click", function (event) {
                if (event.target.closest(".chev")) {
                    return;
                }

                const href = summary.getAttribute("data-jobs-default-href");
                if (!href) return;

                event.preventDefault();
                window.location.href = href;
            }, true);
        });
    })();

    /* V2.997 keep the sidebar scroll position between pages (every menu click is a full page load, so it used to jump to the top). */
    (function () {
        const nav = document.getElementById("ordeskMobileSidebar");
        if (!nav) return;
        const key = "ordeskSidebarScroll";
        const save = function () { try { sessionStorage.setItem(key, String(nav.scrollTop)); } catch (e) {} };
        let saved = 0;
        try { saved = parseInt(sessionStorage.getItem(key) || "0", 10) || 0; } catch (e) {}
        if (saved > 0) {
            nav.scrollTop = saved;
            window.addEventListener("load", function () { nav.scrollTop = saved; });
        }
        nav.addEventListener("click", function (event) { if (event.target.closest("a")) save(); });
        window.addEventListener("pagehide", save);
    })();
</script>

<!-- patch-v2.699 -->
