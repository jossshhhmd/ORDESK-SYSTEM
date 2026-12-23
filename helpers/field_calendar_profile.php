<?php
/* MIS Calendar: one source of truth for the field-calendar section (Audit, MIS). Same pattern as personnel_directory_profile.php.
 * Default profile is 'audit' so Audit callers keep their exact tables, routes and text.
 * The profile is set only by entry wrappers (mis_calendar.php ...), never from a client parameter. */
require_once __DIR__ . '/personnel_directory_profile.php';
function fcal_profiles(): array {
    $keys = ['inventories', 'personnel_assignments', 'daily_activities', 'daily_reports', 'native_daily', 'field_events', 'daily_batches', 'activity_corrections', 'staff_updates',
        'time_off_requests', 'import_batches', 'assignment_instructions', 'master_items', 'schedule_history', 'field_event_pictures', 'field_event_picture_extra', 'write_guard', 'settings', 'logs'];
    $tables = function (string $prefix) use ($keys): array { return array_combine($keys, array_map(function ($k) use ($prefix) { return $prefix . $k; }, $keys)); };
    return [
        'audit' => ['label' => 'Audit', 'staff_label' => 'Auditor', 'module' => 'AUDIT_CALENDAR', 'prefs_key' => 'audit_calendar',
            'route' => 'audit_calendar.php', 'api_route' => 'audit_field_api.php', 'time_off_route' => 'audit_time_off.php', 'team_route' => 'audit_team.php',
            'dir_profile' => 'audit', 'notif_prefix' => 'AUDIT_CALENDAR', 'upload_imports' => 'uploads/audit_calendar_imports',
            'runtime_ddl' => true, 'transpo' => true, 'tables' => $tables('audit_cal_')],
        'mis' => ['label' => 'MIS', 'staff_label' => 'Staff', 'module' => 'MIS_CALENDAR', 'prefs_key' => 'mis_calendar',
            'route' => 'mis_calendar.php', 'api_route' => 'mis_field_api.php', 'time_off_route' => 'mis_time_off.php', 'team_route' => 'mis_team.php',
            'dir_profile' => 'mis', 'notif_prefix' => 'MIS_CALENDAR', 'upload_imports' => 'uploads/mis_calendar_imports',
            'runtime_ddl' => false, 'transpo' => false, 'visit_lists' => true, 'output' => true, 'tables' => $tables('mis_cal_')],
        'admin_office' => ['label' => 'Admin Section', 'staff_label' => 'Staff', 'module' => 'ADMIN_CALENDAR', 'prefs_key' => 'admin_calendar',
            'route' => 'admin_calendar.php', 'api_route' => 'admin_field_api.php', 'time_off_route' => 'admin_time_off.php', 'team_route' => 'admin_office_team.php',
            'dir_profile' => 'admin_office', 'notif_prefix' => 'ADMIN_CALENDAR', 'upload_imports' => 'uploads/admin_calendar_imports',
            'runtime_ddl' => false, 'transpo' => false, 'visit_lists' => true, 'dorm_targets' => true, 'tables' => $tables('admin_cal_')],
    ];
}
function fcal_profile(?string $set = null): array {
    static $key = 'audit';
    $profiles = fcal_profiles();
    if ($set !== null) {
        if (!isset($profiles[$set])) throw new InvalidArgumentException('Unknown calendar profile.');
        $key = $set;
    }
    return $profiles[$key] + ['key' => $key];
}
function fcal_t(string $table): string { return (string)fcal_profile()['tables'][$table]; }
