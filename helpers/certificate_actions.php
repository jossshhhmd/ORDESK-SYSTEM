<?php
/* V2.1011: ONE definition of "Certificate Request needs action", shared by the sidebar badge, the bell and the list chip.
   Dependency-free on purpose (sidebar.php loads it without the Certificate helper). */
if (!defined('CERTIFICATE_FEEDBACK_OVERDUE_DAYS')) define('CERTIFICATE_FEEDBACK_OVERDUE_DAYS',7);
if (!function_exists('certificate_action_where')) {
    // Stock Control/Admin: to prepare/send + overdue feedback. Branch: corrections + feedback still owed (add the branch filter separately).
    function certificate_action_where($staff) {
        return $staff
            ? "(status IN ('NEW','PREPARING','READY') OR (status='RECEIVED' AND feedback_at IS NULL AND received_at IS NOT NULL AND DATEDIFF(CURDATE(),received_at)>=".(int)CERTIFICATE_FEEDBACK_OVERDUE_DAYS."))"
            : "(status='NEEDS_CORRECTION' OR (status='RECEIVED' AND feedback_at IS NULL))";
    }
}
