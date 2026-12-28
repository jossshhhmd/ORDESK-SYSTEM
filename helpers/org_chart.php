<?php
/* V2.1011/1012: Manpower Planning Manager org chart (MP Directory > Org Chart). View + edit Job description / Main duties,
 * one-click account creation for Directory employees without a login, reset password, activate/deactivate.
 * People come from users (role TC / STAFF, ACTIVE) by department; details live in org_chart_profiles.
 * V2.1093: the manager can deactivate / reactivate, set the level and add a person. A Management Trainee is a TC account
 * (same access on purpose) flagged in org_chart_trainees. */
require_once __DIR__ . '/credential_vault.php';
require_once __DIR__ . '/personnel_directory_profile.php';
require_once __DIR__ . '/audit_profile_photos.php';
function orgc_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function orgc_allowed() { return ordesk_is_logged_in() && ordesk_parent_manager_covers(['AUDIT', 'ADMIN OFFICE', 'MIS']); }
function orgc_require() {
    ordesk_require_login();
    if (!orgc_allowed()) ordesk_forbidden('Manpower Planning Manager access required.');
}
function orgc_ensure_schema($conn) {
    // Same statement as migrations/V2_1011_org_chart_profiles.sql (CREATE IF NOT EXISTS, safe to run every time).
    $ok = mysqli_query($conn, "CREATE TABLE IF NOT EXISTS org_chart_profiles (user_id INT NOT NULL PRIMARY KEY, job_description TEXT NULL, main_duties TEXT NULL, updated_by INT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$ok) { error_log('ORDESK org chart schema: ' . mysqli_error($conn)); throw new RuntimeException('Org Chart setup failed. Import migrations/V2_1011_org_chart_profiles.sql.'); }
    // Same statement as migrations/V2_1093_org_chart_trainees.sql.
    $ok = mysqli_query($conn, "CREATE TABLE IF NOT EXISTS org_chart_trainees (user_id INT NOT NULL PRIMARY KEY, created_by INT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$ok) { error_log('ORDESK org chart schema: ' . mysqli_error($conn)); throw new RuntimeException('Org Chart setup failed. Import migrations/V2_1093_org_chart_trainees.sql.'); }
}
function orgc_levels() { return ['STAFF' => 'Staff', 'MT' => 'Management Trainee', 'TC' => 'Team Coordinator']; }
function orgc_section_of($department) { foreach (orgc_sections() as $s) if (in_array(strtoupper(trim((string)$department)), $s['departments'], true)) return $s; return null; }
function orgc_actor_id() { return (int)(function_exists('ordesk_admin_actor_id') && ordesk_admin_actor_id() ? ordesk_admin_actor_id() : ($_SESSION['user_id'] ?? 0)); }
function orgc_sections() {
    return [
        ['key' => 'ad', 'profile' => 'admin_office', 'name' => 'Admin Section', 'short' => 'Admin', 'sub' => 'Admin Office', 'departments' => ['ADMIN OFFICE']],
        ['key' => 'au', 'profile' => 'audit', 'name' => 'Audit', 'short' => 'Audit', 'sub' => 'Audit Team', 'departments' => ['AUDIT']],
        ['key' => 'mi', 'profile' => 'mis', 'name' => 'MIS', 'short' => 'MIS', 'sub' => 'MIS Team', 'departments' => ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS']],
    ];
}
function orgc_section($key) { foreach (orgc_sections() as $s) if ($s['key'] === $key) return $s; return null; }
function orgc_initials($name) {
    $parts = preg_split('/\s+/', trim((string)$name)); $i = '';
    foreach (array_slice(array_filter($parts), 0, 2) as $p) $i .= strtoupper(substr($p, 0, 1));
    return $i !== '' ? $i : '?';
}
function orgc_table_exists($conn, $table) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE '" . mysqli_real_escape_string($conn, $table) . "'");
    return $r && mysqli_num_rows($r) > 0;
}
/** ACTIVE Directory employees of a section that have no linked login account. Table names come from adir_profiles(), never from input. */
function orgc_pending($conn, array $s) {
    $T = adir_profiles()[$s['profile']]['tables'];
    if (!orgc_table_exists($conn, $T['directory']) || !orgc_table_exists($conn, $T['links'])) return [];
    $out = [];
    $res = mysqli_query($conn, "SELECT d.id, d.employee_code, d.full_name FROM `{$T['directory']}` d LEFT JOIN `{$T['links']}` l ON l.employee_id = d.id WHERE d.status = 'ACTIVE' AND l.employee_id IS NULL ORDER BY d.full_name");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $out[] = ['key' => $s['key'] . ':' . $r['employee_code'], 'sec' => $s['key'], 'code' => $r['employee_code'], 'name' => (string)$r['full_name'],
            'ini' => orgc_initials($r['full_name']), 'role' => 'No account yet', 'team' => $s['name'], 'photo' => aph_url((int)$r['id'])];
    }
    return $out;
}
/** Returns ['manager'=>person, 'sections'=>[[... 'tcs'=>[person], 'staff'=>[person], 'pending'=>[employee]]], 'people'=>[id=>person], 'pending'=>[key=>employee]]. */
function orgc_load($conn) {
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $rows = [];
    $res = mysqli_query($conn, "SELECT u.id, u.full_name, u.email, UPPER(u.status) status, UPPER(u.role) role, UPPER(u.department) department, p.job_description, p.main_duties, t.user_id trainee
        FROM users u LEFT JOIN org_chart_profiles p ON p.user_id = u.id LEFT JOIN org_chart_trainees t ON t.user_id = u.id
        WHERE UPPER(u.status) = 'ACTIVE' AND (u.id = $uid OR UPPER(u.role) IN ('TC','STAFF')) ORDER BY u.full_name");
    while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
    $mk = function ($r, $role, $team, $reports, $sec, $photo = '') {
        return ['id' => (int)$r['id'], 'name' => (string)$r['full_name'], 'email' => (string)$r['email'], 'status' => (string)$r['status'], 'sec' => $sec,
            'ini' => orgc_initials($r['full_name']), 'role' => $role, 'team' => $team, 'reports' => $reports, 'photo' => $photo,
            'jd' => trim((string)$r['job_description']), 'duties' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$r['main_duties'])), 'strlen'))];
    };
    $manager = null;
    foreach ($rows as $r) if ((int)$r['id'] === $uid) $manager = $mk($r, 'Manpower Planning Manager', 'Manpower Planning', '', '', aph_sidebar_photo_url($conn));
    $people = $manager ? [$manager['id'] => $manager] : [];
    $sections = []; $pendingAll = [];
    foreach (orgc_sections() as $s) {
        $s['tcs'] = []; $s['mts'] = []; $s['staff'] = [];
        adir_profile($s['profile']); // photo store + links of this section's directory
        $T = adir_profile()['tables']; $emp = [];
        if (orgc_table_exists($conn, $T['links'])) { $lr = mysqli_query($conn, "SELECT user_id, employee_id FROM `{$T['links']}`"); while ($lr && ($l = mysqli_fetch_assoc($lr))) $emp[(int)$l['user_id']] = (int)$l['employee_id']; }
        $tcNames = [];
        foreach ($rows as $r) if ($r['role'] === 'TC' && !$r['trainee'] && in_array($r['department'], $s['departments'], true)) $tcNames[] = $r['full_name'];
        $tcReports = ($manager ? $manager['name'] . ', ' : '') . 'Manpower Planning Manager';
        $staffReports = $tcNames ? implode(' / ', $tcNames) . ', Team Coordinator' : 'Team Coordinator';
        foreach ($rows as $r) {
            if ((int)$r['id'] === $uid || !in_array($r['department'], $s['departments'], true)) continue;
            $photo = isset($emp[(int)$r['id']]) ? aph_url($emp[(int)$r['id']]) : '';
            // V2.1014: MIS / Admin Section teammates share one module access set; only fills accounts that have none.
            if (!(function_exists('ordesk_admin_is_view_mode') && ordesk_admin_is_view_mode())) { try { aper_apply_access_template($conn, (int)$r['id'], $s['profile']); } catch (Throwable $e) { error_log('ORDESK org chart access template: ' . $e->getMessage()); } }
            $level = $r['role'] === 'TC' ? ($r['trainee'] ? 'MT' : 'TC') : 'STAFF';
            $p = $mk($r, orgc_levels()[$level], $s['name'], $level === 'TC' ? $tcReports : $staffReports, $s['key'], $photo)
                + ['level' => $level, 'card' => $level === 'TC' ? 'TC ' . $s['short'] : orgc_levels()[$level] . " \u{00B7} " . $s['short']];
            $s[['TC' => 'tcs', 'MT' => 'mts', 'STAFF' => 'staff'][$level]][] = $p; $people[$p['id']] = $p;
        }
        $s['pending'] = orgc_pending($conn, $s);
        foreach ($s['pending'] as $e) $pendingAll[$e['key']] = $e;
        $sections[] = $s;
    }
    adir_profile('audit');
    return ['manager' => $manager, 'sections' => $sections, 'people' => $people, 'pending' => $pendingAll];
}
function orgc_save($conn, array $people, array $in) {
    $id = (int)($in['user_id'] ?? 0);
    if (!isset($people[$id])) throw new RuntimeException('That person is not in the org chart.');
    $jd = trim(str_replace("\r\n", "\n", (string)($in['job_description'] ?? '')));
    $duties = trim(str_replace("\r\n", "\n", (string)($in['main_duties'] ?? '')));
    if (mb_strlen($jd) > 2000) throw new RuntimeException('Job description is too long (max 2000 characters).');
    if (mb_strlen($duties) > 4000) throw new RuntimeException('Main duties are too long (max 4000 characters).');
    $by = orgc_actor_id();
    $st = mysqli_prepare($conn, 'INSERT INTO org_chart_profiles (user_id, job_description, main_duties, updated_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE job_description=VALUES(job_description), main_duties=VALUES(main_duties), updated_by=VALUES(updated_by)');
    mysqli_stmt_bind_param($st, 'issi', $id, $jd, $duties, $by);
    if (!mysqli_stmt_execute($st)) { error_log('ORDESK org chart save: ' . mysqli_error($conn)); throw new RuntimeException('Could not save. Please try again.'); }
    return 'Details saved for ' . $people[$id]['name'] . '.';
}
/** One-click account for a Directory employee: generated login email + temp password, created and linked by the existing add_staff flow
 *  (STAFF in that department, transaction, history log). The adir profile must already be set to the employee's directory.
 *  Returns the credentials once so the creator can hand them over; they are never stored in plain text (only in the encrypted vault). */
function orgc_auto_create_account($conn, $employeeCode) {
    if (!adir_can_manage()) throw new RuntimeException(adir_profile()['label'] . ' TC / Manager access required.');
    $code = trim((string)$employeeCode);
    $r = aper_query($conn, 'SELECT full_name FROM ' . adir_t('directory') . ' WHERE employee_code=? LIMIT 1', [$code]);
    if (!$r) throw new RuntimeException('Employee Code not found in ' . adir_profile()['label'] . ' Directory.');
    $name = (string)$r[0]['full_name'];
    $email = cvault_email_for_name($conn, $name);
    $pw = cvault_generate_password($email, $name);
    $msg = aper_account_action($conn, ['action' => 'add_staff', 'employee_code' => $code, 'role' => 'STAFF', 'department' => adir_profile()['department'],
        'email' => $email, 'password' => $pw, 'password_confirm' => $pw]);
    $u = aper_query($conn, 'SELECT id FROM users WHERE email=? LIMIT 1', [$email]);
    return ['message' => $msg, 'name' => $name, 'email' => $email, 'password' => $pw, 'user_id' => (int)($u[0]['id'] ?? 0)];
}
/** Reset a Staff, MT or TC account to a new generated temp password. Manpower Planning Manager only, never own account (John 2026-12-28). */
function orgc_reset_password($conn, $userId) {
    if (!ordesk_parent_manager_covers(['AUDIT', 'ADMIN OFFICE', 'MIS'])) throw new RuntimeException('Not allowed.');
    $t = orgc_target($conn, $userId);
    $u = aper_query($conn, 'SELECT * FROM users WHERE id=? LIMIT 1', [(int)$t['id']])[0];
    $pw = cvault_generate_password($u['email'], $u['full_name']);
    aper_query($conn, 'UPDATE users SET password_hash=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), (int)$u['id']]);
    cvault_store($conn, (int)$u['id'], $pw);
    orgc_sign_out($conn, $u['id']);
    adir_log($conn, 'ACCOUNT_PASSWORD_RESET', (string)$u['id'], 'Temporary password issued from the Org Chart; user_id=' . (int)$u['id'] . '.');
    return ['message' => 'Password reset for ' . $u['full_name'] . '.', 'name' => $u['full_name'], 'email' => $u['email'], 'password' => $pw, 'user_id' => (int)$u['id']];
}

/* Manager actions. The page is already limited to the Manpower Planning Manager; this limits WHOM they may change:
 * a TC / Staff account of the three sections, never their own. */
function orgc_target($conn, $userId) {
    $u = aper_query($conn, 'SELECT id, full_name, UPPER(role) role, department, UPPER(status) status FROM users WHERE id=? LIMIT 1', [(int)$userId])[0] ?? null;
    $sec = $u ? orgc_section_of($u['department']) : null;
    if (!$sec || !in_array($u['role'], ['TC', 'STAFF'], true) || (int)$u['id'] === (int)($_SESSION['user_id'] ?? 0)) throw new RuntimeException('That person is not in the org chart.');
    adir_profile($sec['profile']);
    return $u + ['sec' => $sec];
}
/** Ends the person's open sessions so a new status or level applies at once. */
function orgc_sign_out($conn, $userId) {
    if (orgc_table_exists($conn, adir_t('links'))) aper_query($conn, 'UPDATE ' . adir_t('links') . ' SET access_epoch=access_epoch+1 WHERE user_id=?', [(int)$userId]);
    if (function_exists('ordesk_admin_force_logout_user')) ordesk_admin_force_logout_user($conn, (int)$userId);
}
function orgc_set_status($conn, $userId, $status) {
    if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) throw new RuntimeException('Invalid account status.');
    $u = orgc_target($conn, $userId);
    if ($status === 'ACTIVE' && orgc_table_exists($conn, adir_t('links'))) {
        $l = aper_query($conn, 'SELECT d.status FROM ' . adir_t('links') . ' l JOIN ' . adir_t('directory') . ' d ON d.id=l.employee_id WHERE l.user_id=?', [(int)$u['id']]);
        if ($l && $l[0]['status'] !== 'ACTIVE') throw new RuntimeException($u['full_name'] . ' is ' . $l[0]['status'] . ' in the ' . $u['sec']['name'] . ' Directory. Set the employee to ACTIVE there first.');
    }
    aper_query($conn, 'UPDATE users SET status=? WHERE id=?', [$status, (int)$u['id']]);
    if ($status === 'INACTIVE') orgc_sign_out($conn, $u['id']);
    adir_log($conn, 'ACCOUNT_STATUS', (string)$u['id'], $u['status'] . ' -> ' . $status . ' from the Org Chart.');
    return $u['full_name'] . ($status === 'ACTIVE' ? ' was reactivated.' : ' was deactivated.');
}
function orgc_set_level($conn, $userId, $level) {
    if (!isset(orgc_levels()[$level])) throw new RuntimeException('Pick a level.');
    $u = orgc_target($conn, $userId);
    if ($u['status'] !== 'ACTIVE') throw new RuntimeException('Reactivate the account first.');
    $id = (int)$u['id'];
    $trainee = (bool)aper_query($conn, 'SELECT user_id FROM org_chart_trainees WHERE user_id=?', [$id]);
    $old = $u['role'] === 'TC' ? ($trainee ? 'MT' : 'TC') : 'STAFF';
    if ($old === $level) return 'No change for ' . $u['full_name'] . '.';
    aper_tx($conn, function () use ($conn, $id, $level) {
        aper_query($conn, 'UPDATE users SET role=? WHERE id=?', [$level === 'STAFF' ? 'STAFF' : 'TC', $id]);
        if ($level === 'MT') aper_query($conn, 'REPLACE INTO org_chart_trainees (user_id, created_by) VALUES (?,?)', [$id, orgc_actor_id()]);
        else aper_query($conn, 'DELETE FROM org_chart_trainees WHERE user_id=?', [$id]);
    });
    orgc_sign_out($conn, $id);
    adir_log($conn, 'ACCOUNT_LEVEL', (string)$id, $old . ' -> ' . $level . ' from the Org Chart.');
    return $u['full_name'] . ' is now ' . orgc_levels()[$level] . '.';
}
/** Deactivated TC / Staff accounts of the three sections. */
function orgc_inactive($conn) {
    $out = [];
    $res = mysqli_query($conn, "SELECT u.id, u.full_name, UPPER(u.role) role, u.department, t.user_id trainee FROM users u LEFT JOIN org_chart_trainees t ON t.user_id = u.id WHERE UPPER(u.status) = 'INACTIVE' AND UPPER(u.role) IN ('TC','STAFF') ORDER BY u.full_name, u.id");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $sec = orgc_section_of($r['department']);
        if ($sec) $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['full_name'], 'sub' => orgc_levels()[$r['role'] === 'TC' ? ($r['trainee'] ? 'MT' : 'TC') : 'STAFF'] . " \u{00B7} " . $sec['name']];
    }
    return $out;
}
/** New person: Directory row, then the login, then the level. If the login step fails the person stays in the
 *  Directory and shows as "No account yet" with a Create account button, so nothing is lost or typed twice. */
function orgc_add_person($conn, array $in) {
    $sec = orgc_section((string)($in['section'] ?? ''));
    $level = (string)($in['level'] ?? '');
    $name = trim((string)($in['full_name'] ?? ''));
    if (!$sec) throw new RuntimeException('Pick a section.');
    if (!isset(orgc_levels()[$level])) throw new RuntimeException('Pick a level.');
    adir_profile($sec['profile']);
    if (!adir_can_manage()) throw new RuntimeException('Not allowed.');
    $code = adir_code((string)($in['employee_code'] ?? ''));
    if ($name === '' || $code === '') throw new RuntimeException('Enter the full name and Employee Code.');
    if (mb_strlen($name) > 160 || mb_strlen($code) > 40) throw new RuntimeException('Full name is limited to 160 characters and Employee Code to 40.');
    if (aper_query($conn, 'SELECT id FROM users WHERE employee_code=? LIMIT 1', [$code])) throw new RuntimeException('Employee Code ' . $code . ' already has an account.');
    // One account per code, so a code held by any section's Directory would leave one of the two without a login.
    foreach (orgc_sections() as $s) {
        $table = adir_profiles()[$s['profile']]['tables']['directory'];
        if (!orgc_table_exists($conn, $table)) continue;
        $r = aper_query($conn, "SELECT full_name FROM `$table` WHERE employee_code=? LIMIT 1", [$code]);
        if ($r) throw new RuntimeException('Employee Code ' . $code . ' is already in the ' . $s['name'] . ' Directory (' . $r[0]['full_name'] . ').');
    }
    adir_save_manual($conn, ['employee_code' => $code, 'full_name' => $name, 'status' => 'ACTIVE'], 0);
    try {
        $res = orgc_auto_create_account($conn, $code);
        if ($level !== 'STAFF') orgc_set_level($conn, $res['user_id'], $level);
    } catch (Throwable $e) {
        throw new RuntimeException($name . ' was added to the Directory, but the account setup did not finish: ' . $e->getMessage() . ' Check the person on the chart before trying again.');
    }
    return $res;
}
