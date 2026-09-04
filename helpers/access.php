<?php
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
- Friendly 403 / 404 rendering for live deployment
*/

if (!function_exists("ordesk_current_role")) {
    function ordesk_current_role() {
        return strtoupper(trim((string)($_SESSION["role"] ?? "")));
    }
}

if (!function_exists("ordesk_current_department")) {
    function ordesk_current_department() {
        return strtoupper(trim((string)($_SESSION["department"] ?? "")));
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
        return ordesk_is_staff_department(["AUDIT"]);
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

if (!function_exists("ordesk_is_manager_oversight")) {
    function ordesk_is_manager_oversight() {
        if (ordesk_current_role() !== "MANAGER") {
            return false;
        }

        $configuredEmail = function_exists("ordesk_env")
            ? strtolower(trim((string)ordesk_env("ORDESK_STOCK_MANAGER_APPROVER_EMAIL", "")))
            : "";
        $currentEmail = strtolower(trim((string)($_SESSION["email"] ?? "")));

        // When a dedicated approver email is configured, only that Manager is oversight.
        if ($configuredEmail !== "") {
            return $currentEmail !== "" && $currentEmail === $configuredEmail;
        }

        // Safe no-env fallback used by the live setup: Manager + ADMIN department.
        return ordesk_current_department() === "ADMIN";
    }
}

if (!function_exists("ordesk_can_access_module")) {
    function ordesk_can_access_module($module) {
        $module = strtoupper(trim((string)$module));
        $role = ordesk_current_role();

        if ($module === "ADMIN") {
            return ordesk_is_admin();
        }

        if (ordesk_is_admin()) {
            return true;
        }

        // PATCH 355: System Support remains available even for otherwise restricted roles.
        if ($module === "SYSTEM_SUPPORT") {
            return ordesk_is_logged_in();
        }

        // PATCH 221: SW Asia is a dual Branch/Goldsmith workspace account with a deliberately
        // small surface. The sidebar shows only Jobs Ticketing and Jobs Reports; direct URLs
        // to unrelated branch modules are blocked here as well.
        if (ordesk_is_sw_asia_branch()) {
            return in_array($module, ["JOBS_TICKETING", "GOLDSMITH_ACCOMPLISHMENTS"], true);
        }

        if ($module === "POUCH_DELIVERY") {
            return ordesk_is_stock_team() || ordesk_is_branch_user() || ordesk_is_pmmd_team() || ordesk_is_manager_oversight();
        }

        if ($module === "DISPLAY_ASSETS") {
            return ordesk_is_stock_team() || ordesk_is_branch_user();
        }

        if ($module === "ADMIN_SUPPLIES") {
            // PATCH 353: Stock Control can request Admin Office supplies using the same
            // requester workspace as Branch, while keeping the Branch ADL approval route intact.
            return ordesk_is_branch_user() || ordesk_is_stock_team() || ordesk_is_admin_office_team() || ordesk_is_adl_team();
        }

        if ($module === "STOCK_REQUESTS") {
            return ordesk_is_stock_team()
                || ordesk_is_branch_user()
                || ordesk_is_admin_office_team()
                || strtoupper((string)ordesk_current_role()) === "MANAGER";
        }

        if ($module === "HR_REQUESTS") {
            return ordesk_is_staff_department(["HR"]) || ordesk_is_branch_user();
        }

        if ($module === "HR_INVENTORY") {
            return ordesk_is_staff_department(["HR", "ADMIN OFFICE"]);
        }

        if ($module === "JOBS_TICKETING") {
            return ordesk_is_stock_team()
                || ordesk_is_branch_user()
                || ordesk_is_billing_team()
                || ordesk_is_manager_oversight();
        }

        if ($module === "GOLDSMITH_ACCOMPLISHMENTS") {
            return ordesk_is_stock_team()
                || (ordesk_is_branch_user() && in_array(ordesk_current_branch(), ["OFAR", "OGAL", "OMOA", "OBIC", "SWASIA"], true));
        }

        if ($module === "CREATIVES") {
            return ordesk_is_branch_user()
                || ordesk_is_staff_department(["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"]);
        }

        if ($module === "CHARGES_MONITORING") {
            return ordesk_is_audit_team();
        }

        if ($module === "AUDIT") {
            return ordesk_is_branch_user() || ordesk_is_staff_department(["AUDIT"]);
        }

        if (in_array($module, ["BILLING", "CARD_TICKETING"], true)) {
            return ordesk_is_branch_user()
                || ordesk_is_staff_department(["BILLING", "BILLING AND COLLECTION"]);
        }

        if ($module === "SECURE_STORAGE") {
            return ordesk_is_stock_team()
                || ordesk_is_branch_user()
                || ordesk_is_staff_department([
                    "HR",
                    "CREATIVES / MARKETING",
                    "CREATIVE MARKETING / ONLINE",
                    "BILLING",
                    "BILLING AND COLLECTION",
                    "AUDIT",
                    "ADMIN OFFICE"
                ]);
        }

        return false;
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
?>
