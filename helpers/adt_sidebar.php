<?php
/* V2.1013 Admin Ticketing sidebar links. Fails safe: any error returns "" so the sidebar of every other module keeps working. */
if (!function_exists("adt_sidebar_links_html")) {
    function adt_sidebar_links_html() {
        try {
            global $conn;
            if (!($conn instanceof mysqli) || !function_exists("sb_icon") || !function_exists("sb_is_page") || !function_exists("sb_table_exists")) return "";
            if (!function_exists("ordesk_can_access_module") || !ordesk_can_access_module("ADMIN_TICKETS") || !sb_table_exists($conn, "admin_tickets")) return "";
            // admin_tickets.php picks the default tab itself (queue / adl / mine), so the link needs no mode.
            $on = sb_is_page("admin_tickets.php") || sb_is_page("admin_ticket_form.php");
            $html = '<a href="admin_tickets.php" class="' . ($on ? "active" : "") . '"><span class="nav-left">' . sb_icon("requests") . '<span class="nav-text">Admin Tickets</span></span></a>';
            $sysAdmin = function_exists("ordesk_is_admin") && ordesk_is_admin() && !(function_exists("ordesk_admin_mode_active") && ordesk_admin_mode_active());
            if ($sysAdmin) $html .= '<a href="adl_branch_setup.php" class="' . (sb_is_page("adl_branch_setup.php") ? "active" : "") . '"><span class="nav-left">' . sb_icon("requests") . '<span class="nav-text">ADL Branch Setup</span></span></a>';
            return $html;
        } catch (Throwable $e) {
            error_log("adt_sidebar: " . $e->getMessage());
            return "";
        }
    }
}
