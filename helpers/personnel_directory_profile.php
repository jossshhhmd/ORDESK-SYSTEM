<?php
/* V2.965: one source of truth for the per-department personnel directory (Audit, Admin Office).
 * Default profile is 'audit' so Audit-only callers keep their exact tables, routes and text.
 * The profile is set only by entry pages or from the session department, never from a client parameter. */
function adir_profiles(): array {
    return [
        'audit' => ['department' => 'AUDIT', 'label' => 'Audit', 'module' => 'AUDIT_DIRECTORY', 'prefs_key' => 'audit_directory',
            'route' => 'audit_directory.php', 'team_route' => 'audit_team.php', 'team_title' => 'My Audit Team',
            'tables' => ['directory' => 'audit_directory', 'links' => 'audit_personnel_links', 'ledger' => 'audit_directory_status_ledger', 'schema' => 'audit_personnel_schema', 'roster' => 'audit_cal_personnel_assignments'],
            'schema_version' => 2688, 'migration' => 'migrations/V2_688_audit_personnel_update.sql', 'photo_dir' => 'audit_profile_photos',
            'jobs_file' => 'config/audit_job_descriptions.json', 'can_manage' => 'ordesk_can_manage_audit_personnel', 'require' => 'ordesk_require_audit_personnel',
            'can_manage_account' => 'ordesk_audit_tc_can_manage_account', 'calendar_links' => true],
        'admin_office' => ['department' => 'ADMIN OFFICE', 'label' => 'Admin Section', 'module' => 'ADMIN_OFFICE_DIRECTORY', 'prefs_key' => 'admin_office_directory',
            'route' => 'admin_office_directory.php', 'team_route' => 'admin_office_team.php', 'team_title' => 'My Admin Section Team',
            'tables' => ['directory' => 'admin_office_directory', 'links' => 'admin_office_personnel_links', 'ledger' => 'admin_office_directory_status_ledger', 'schema' => 'admin_office_personnel_schema', 'roster' => 'admin_cal_personnel_assignments'],
            'schema_version' => 2965, 'migration' => 'migrations/V2_965_admin_office_directory.sql', 'photo_dir' => 'admin_office_profile_photos',
            // shortcut: free-text Position (no job-description file yet), add config/admin_office_job_descriptions.json when John sends the list.
            'jobs_file' => null, 'can_manage' => 'ordesk_can_manage_admin_office_personnel', 'require' => 'ordesk_require_admin_office_personnel',
            'can_manage_account' => 'ordesk_admin_office_tc_can_manage_account', 'calendar_links' => true],
        'mis' => ['department' => 'MIS', 'departments' => ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'], 'label' => 'MIS', 'module' => 'MIS_DIRECTORY', 'prefs_key' => 'mis_directory',
            'route' => 'mis_directory.php', 'team_route' => 'mis_team.php', 'team_title' => 'My MIS Team',
            'tables' => ['directory' => 'mis_directory', 'links' => 'mis_personnel_links', 'ledger' => 'mis_directory_status_ledger', 'schema' => 'mis_personnel_schema', 'roster' => 'mis_cal_personnel_assignments'],
            'schema_version' => 2967, 'migration' => 'migrations/V2_967_mis_directory.sql', 'photo_dir' => 'mis_profile_photos',
            // shortcut: free-text Position (no job-description file yet), add config/mis_job_descriptions.json when John sends the list.
            'jobs_file' => null, 'can_manage' => 'ordesk_can_manage_mis_personnel', 'require' => 'ordesk_require_mis_personnel',
            'can_manage_account' => 'ordesk_mis_tc_can_manage_account', 'calendar_links' => true],
    ];
}
function adir_profile(?string $set = null): array {
    static $key = 'audit';
    $profiles = adir_profiles();
    if ($set !== null) {
        if (!isset($profiles[$set])) throw new InvalidArgumentException('Unknown directory profile.');
        $key = $set;
    }
    return $profiles[$key] + ['key' => $key];
}
function adir_t(string $table): string { return (string)adir_profile()['tables'][$table]; }
// V2.967: stored department values of the current profile (MIS has 3 legacy aliases; others = one value).
function adir_departments(): array { $p = adir_profile(); return $p['departments'] ?? [$p['department']]; }
function adir_profile_for_department($department): string {
    $department = strtoupper(trim((string)$department));
    if (in_array($department, ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'], true)) return 'mis';
    return $department === 'ADMIN OFFICE' ? 'admin_office' : 'audit'; // MANPOWER PLANNING falls to audit
}
function adir_can_manage(): bool { $fn = adir_profile()['can_manage']; return function_exists($fn) && $fn(); }
