<?php
require_once __DIR__ . '/field_output.php';
require_once __DIR__ . '/field_calendar_profile.php';
/* Staff notes and report evidence remain private database content. */
require_once __DIR__ . '/upload.php';

function af_report_coordinator() {
    return (in_array(ordesk_current_department(), adir_departments(), true) && ordesk_raw_role() === 'TC') || ordesk_parent_manager_covers([adir_profile()['department']]); // V2.967: + Manpower Planning Manager
}

function af_reports_ready($conn) {
    $rows = aper_query($conn, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('staff_updates')."' AND ENGINE='InnoDB'");
    if (!$rows) af_error('Staff report setup is unavailable. Ask an administrator to apply the V2.736 migration.', 503);
}

function af_report_assigned($conn, $id, $employee, $lock = false) {
    if (!$employee) return false;
    return (bool)aper_query($conn, "SELECT employee_id FROM ".fcal_t('personnel_assignments')." WHERE inventory_id=? AND employee_id=? AND kind='reporting' LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$id,$employee]);
}

function af_report_data($conn, $id, $row, $person) {
    try { af_reports_ready($conn); }
    catch (Throwable $e) { return ['report'=>null, 'notes'=>[], 'can_note'=>false, 'report_unavailable'=>'Staff reports are unavailable until the V2.736 migration is installed.']; }
    $employee = (int)($person['id'] ?? 0);
    $coordinator = af_report_coordinator();
    $reporter = af_report_assigned($conn, $id, $employee);
    $assigned = $employee && (bool)aper_query($conn, 'SELECT employee_id FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND employee_id=? LIMIT 1', [$id,$employee]);
    $canWrite = $assigned && ordesk_can_manage_module(fcal_profile()['module']) && af_writable($row) === '';
    $notes = aper_query($conn, "SELECT id,employee_id,employee_name,remarks,created_at,(picture_data IS NOT NULL) has_picture FROM ".fcal_t('staff_updates')." WHERE inventory_id=? AND kind='NOTE'" . ($coordinator ? '' : ' AND employee_id=?') . ' ORDER BY id DESC LIMIT 100', $coordinator ? [$id] : [$id,$employee]);
    foreach ($notes as &$note) $note['attachment_url'] = $note['has_picture'] ? ''.fcal_profile()['api_route'].'?action=attachment&id='.(int)$note['id'] : null;
    unset($note);
    $report = null;
    if ($coordinator || $reporter) {
        $reports = aper_query($conn, "SELECT u.id,u.employee_id,u.employee_name,u.remarks,u.created_at,(u.picture_data IS NOT NULL) has_picture FROM ".fcal_t('staff_updates')." u JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.inventory_id=? AND u.kind='REPORT' ORDER BY u.id DESC LIMIT 1", [$id]);
        $current = $reports[0] ?? null;
        $history = $coordinator ? aper_query($conn, "SELECT id,employee_id,employee_name,remarks,created_at,(picture_data IS NOT NULL) has_picture FROM ".fcal_t('staff_updates')." WHERE inventory_id=? AND kind='REPORT' ORDER BY id DESC LIMIT 1", [$id]) : [];
        $r = $coordinator ? ($history[0] ?? null) : $current;
        $report = ['status'=>$current ? 'SUBMITTED' : 'NOT_SUBMITTED', 'historical'=>(bool)($r && (!$current || (int)$r['id'] !== (int)$current['id'])), 'remarks'=>$r['remarks'] ?? '', 'submitted_at'=>$r['created_at'] ?? null, 'author'=>$r['employee_name'] ?? '', 'attachment_url'=>!empty($r['has_picture']) ? ''.fcal_profile()['api_route'].'?action=attachment&id='.(int)$r['id'] : null, 'can_submit'=>(bool)($canWrite && $reporter && !$current)];
    }
    if (fo_on() && $report) { $report['can_submit'] = false; if ($report['status'] !== 'SUBMITTED' && !$report['historical']) $report = null; } // MIS submits through Output
    return ['report'=>$report, 'notes'=>$notes, 'can_note'=>(bool)$canWrite, 'output'=>fo_on()];
}

function af_read_picture($file, $required = false) {
    if (!$file || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) af_error('A picture is required for this activity.');
        return [null,null];
    }
    $meta = ordesk_validate_uploaded_file($file['tmp_name'] ?? '', $file['name'] ?? '', (int)($file['size'] ?? 0), (int)($file['error'] ?? UPLOAD_ERR_NO_FILE), 'Picture', 5*1024*1024);
    if (!$meta || !in_array($meta['extension'], ['jpg','jpeg','png','webp'], true) || !in_array($meta['mime'], ['image/jpeg','image/png','image/webp'], true) || !@getimagesize($file['tmp_name'])) af_error('Picture must be a valid JPG, PNG or WEBP, up to 5 MB.');
    $picture = file_get_contents($file['tmp_name']);
    if ($picture === false || strlen($picture) !== (int)$meta['size']) af_error('Picture could not be read.');
    return [$picture,$meta['mime']];
}

function af_staff_update($conn, array $post, array $files, $kind) {
    if (!ordesk_can_manage_module(fcal_profile()['module'])) af_error('Your account has view-only access.',403);
    $id = filter_var($post['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $remarks = trim((string)($post['remarks'] ?? ''));
    if (!$id || $remarks === '' || mb_strlen($remarks) > 4000) af_error('Enter remarks of up to 4000 characters.');
    [$picture,$mime] = af_read_picture($files['picture'] ?? null);
    return aper_tx($conn, function() use($conn,$id,$remarks,$kind,$picture,$mime) {
        $row = af_schedule($conn,$id,true);
        $person = af_identity($conn,true);
        $employee = (int)($person['id'] ?? 0);
        if (!$employee || !aper_query($conn,'SELECT employee_id FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND employee_id=? LIMIT 1 FOR UPDATE',[$id,$employee])) af_error('You must be assigned to this schedule.',403);
        if ($blocked=af_writable($row)) af_error($blocked,409);
        if ($kind === 'REPORT') {
            if (!af_report_assigned($conn,$id,$employee,true)) af_error('Only assigned reporting staff can submit the report.',403);
            if (aper_query($conn,"SELECT u.id FROM ".fcal_t('staff_updates')." u JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.inventory_id=? AND u.kind='REPORT' LIMIT 1",[$id])) af_error('This report was already submitted.',409);
        }
        $effective=(int)$_SESSION['user_id']; $actor=(int)(ordesk_admin_actor_id() ?: $effective);
        aper_query($conn,'INSERT INTO '.fcal_t('staff_updates').' (inventory_id,employee_id,employee_name,kind,remarks,actor_user_id,effective_user_id,picture_mime,picture_data) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$employee,$person['full_name'],$kind,$remarks,$actor,$effective,$mime,$picture]);
        if ($kind === 'REPORT') af_stamp_report_submitted($conn,$id,$row,$effective,(string)$person['full_name']);
        return ['saved'=>true];
    });
}

/* V2.738: the first submitted report stamps audit_cal_inventories.report_submitted_at once (never overwritten) and writes a History Log line.
 * Does nothing before V2_738_report_submitted_at.sql is installed; the monitoring page then reads the time from the report itself. */
function af_stamp_report_submitted($conn, $id, array $row, $userId, $userName) {
    if (!acal_has_report_submitted($conn) || !empty($row['report_submitted_at'])) return;
    aper_query($conn,'UPDATE '.fcal_t('inventories').' SET report_submitted_at=NOW() WHERE id=? AND report_submitted_at IS NULL',[$id]);
    acal_log($conn,'REPORT_SUBMIT',trim((string)($row['branch_code'] ?? '')).' · report submitted (automatic: Report Submitted time recorded)',$id,$userId,$userName);
}

function af_report_attachment($conn, $attachmentId) {
    $records = aper_query($conn,'SELECT id,inventory_id,employee_id,kind,picture_mime,picture_data FROM '.fcal_t('staff_updates').' WHERE id=?',[$attachmentId]);
    $record = $records[0] ?? null;
    if (!$record || $record['picture_data'] === null) af_error('Picture not found.',404);
    af_schedule($conn,(int)$record['inventory_id']);
    $person = af_identity($conn);
    if (!af_report_coordinator()) {
        $employee=(int)($person['id'] ?? 0);
        if ($record['kind'] === 'REPORT' ? !af_report_assigned($conn,(int)$record['inventory_id'],$employee) : $employee !== (int)$record['employee_id']) af_error('Picture not found.',404);
    }
    header('Content-Type: '.$record['picture_mime']);
    header('Content-Disposition: inline');
    header('X-Content-Type-Options: nosniff');
    echo $record['picture_data'];
}

function af_require_submitted_report($conn, $id) {
    if (fo_visit_done($conn, $id)) return; // MIS: a Done output counts as the report
    af_reports_ready($conn);
    $rows = aper_query($conn, "SELECT u.id FROM ".fcal_t('staff_updates')." u JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.inventory_id=? AND u.kind='REPORT' LIMIT 1", [$id]);
    if (!$rows) throw new RuntimeException('The assigned reporting staff must submit the report before it can be closed.');
}

/* V2.837: staff reports for Head Office / daily calendar activities (table audit_cal_daily_reports). */
function afd_ready($conn) {
    if (!aper_query($conn, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('daily_reports')."' AND ENGINE='InnoDB'"))
        af_error('Daily activity reports are unavailable. Ask an administrator to apply the V2.837 migration.', 503);
}

function afd_activity($conn, $key, $date, $employee) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date);
    if (!$employee || !preg_match('/^daily:(native:)?\d{1,12}$/', (string)$key) || !$d || $d->format('Y-m-d') !== $date) af_error('Invalid daily activity.');
    foreach (acd_own_rows($conn, $employee, $date, $d->modify('+1 day')->format('Y-m-d')) as $row)
        if ($row['id'] === $key) return $row;
    af_error('This activity is not assigned to your account.', 404);
}

/* Team Coordinators (and audit-personnel managers) may read every staff report; only a TC may reopen. */
function afd_viewer() { return af_report_coordinator() || adir_can_manage(); }

/* The additive reopened_at/reopened_by columns come from a manual SQL file; without them reports stay final. */
function afd_has_reopen($conn) {
    return (bool)aper_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('daily_reports')."' AND COLUMN_NAME='reopened_at' LIMIT 1");
}

function afd_list($conn, $key, $date) {
    $person = af_identity($conn);
    $employee = (int)($person['id'] ?? 0);
    $viewer = afd_viewer();
    $own = false;
    if ($employee) {
        try { afd_activity($conn, $key, $date, $employee); $own = true; }
        catch (Throwable $e) { if (!$viewer || $e->getCode() !== 404) throw $e; }
    } elseif (!$viewer) afd_activity($conn, $key, $date, 0);
    try { afd_ready($conn); } catch (Throwable $e) { return ['reports'=>[], 'can_report'=>false, 'unavailable'=>$e->getMessage()]; }
    $re = afd_has_reopen($conn);
    $rows = aper_query($conn, 'SELECT id,employee_id,employee_name,remarks,created_at,' . ($re ? 'reopened_at' : 'NULL reopened_at') . ',(picture_data IS NOT NULL) has_picture FROM '.fcal_t('daily_reports').' WHERE activity_key=?' . ($viewer ? '' : ' AND employee_id=?') . ' ORDER BY id ASC LIMIT 50', $viewer ? [$key] : [$key,$employee]);
    $canManage = ordesk_can_manage_module(fcal_profile()['module']);
    $mayReopen = $re && af_report_coordinator() && $canManage;
    $active = false;
    foreach ($rows as &$r) {
        $r['picture_url'] = $r['has_picture'] ? ''.fcal_profile()['api_route'].'?action=daily_picture&id='.(int)$r['id'] : null;
        $r['can_reopen'] = $mayReopen && $r['reopened_at'] === null;
        if ($own && (int)$r['employee_id'] === $employee && $r['reopened_at'] === null) $active = true;
        unset($r['has_picture'], $r['employee_id']);
    }
    unset($r);
    return ['reports'=>$rows, 'can_report'=>$own && $canManage && !$active, 'submitted'=>$active, 'viewer'=>$viewer];
}

/* Day list badges: which daily activities on a date already have a live (not reopened) report. */
function afd_status($conn, $date) {
    if (!afd_viewer()) af_error('Reports are available to Team Coordinators only.', 403);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) af_error('Invalid date.');
    try { afd_ready($conn); } catch (Throwable $e) { return ['submitted'=>[], 'unavailable'=>true]; }
    $re = afd_has_reopen($conn);
    $rows = aper_query($conn, 'SELECT DISTINCT activity_key FROM '.fcal_t('daily_reports').' WHERE activity_date=?' . ($re ? ' AND reopened_at IS NULL' : ''), [$date]);
    if (fo_ready($conn)) $rows = array_merge($rows, aper_query($conn, 'SELECT activity_key FROM '.fo_t('outputs')." WHERE activity_date=? AND status='DONE'", [$date]));
    return ['submitted'=>array_values(array_unique(array_column($rows, 'activity_key'))), 'unavailable'=>false];
}

function afd_reopen($conn, array $post) {
    if (!af_report_coordinator() || !ordesk_can_manage_module(fcal_profile()['module'])) af_error('Only a Team Coordinator can reopen a report.', 403);
    afd_ready($conn);
    if (!afd_has_reopen($conn)) af_error('Reopening is unavailable. Ask an administrator to apply the daily report reopen migration.', 503);
    $id = filter_var($post['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) af_error('Invalid report.');
    return aper_tx($conn, function() use($conn, $id) {
        $r = aper_query($conn, 'SELECT id,reopened_at FROM '.fcal_t('daily_reports').' WHERE id=? FOR UPDATE', [$id])[0] ?? null;
        if (!$r) af_error('Report not found.', 404);
        if ($r['reopened_at'] !== null) af_error('This report was already reopened.', 409);
        aper_query($conn, 'UPDATE '.fcal_t('daily_reports').' SET reopened_at=NOW(), reopened_by=? WHERE id=?', [(int)$_SESSION['user_id'], $id]);
        return ['reopened'=>true];
    });
}

function afd_submit($conn, array $post, array $files) {
    if (!ordesk_can_manage_module(fcal_profile()['module'])) af_error('Your account has view-only access.', 403);
    $remarks = trim((string)($post['remarks'] ?? ''));
    if ($remarks === '' || mb_strlen($remarks) > 4000) af_error('Enter a report of up to 4000 characters.');
    [$picture, $mime] = af_read_picture($files['picture'] ?? null);
    afd_ready($conn);
    $re = afd_has_reopen($conn);
    return aper_tx($conn, function() use($conn, $post, $remarks, $picture, $mime, $re) {
        $person = af_identity($conn, true);
        $employee = (int)($person['id'] ?? 0);
        afd_activity($conn, (string)($post['activity'] ?? ''), (string)($post['date'] ?? ''), $employee);
        // Final: one live report per activity and person; only a TC reopen (reopened_at set) allows another.
        if (aper_query($conn, 'SELECT id FROM '.fcal_t('daily_reports').' WHERE activity_key=? AND employee_id=?' . ($re ? ' AND reopened_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [(string)$post['activity'], $employee]))
            af_error('This report was already submitted and is final. Ask your Team Coordinator to reopen it.', 409);
        $effective = (int)$_SESSION['user_id']; $actor = (int)(ordesk_admin_actor_id() ?: $effective);
        aper_query($conn, 'INSERT INTO '.fcal_t('daily_reports').' (activity_key,activity_date,employee_id,employee_name,remarks,actor_user_id,effective_user_id,picture_mime,picture_data) VALUES (?,?,?,?,?,?,?,?,?)',
            [(string)$post['activity'], (string)$post['date'], $employee, (string)$person['full_name'], $remarks, $actor, $effective, $mime, $picture]);
        return ['saved'=>true];
    });
}

function afd_picture($conn, $id) {
    afd_ready($conn);
    $r = (aper_query($conn, 'SELECT employee_id,picture_mime,picture_data FROM '.fcal_t('daily_reports').' WHERE id=?', [$id]))[0] ?? null;
    if (!$r || $r['picture_data'] === null) af_error('Picture not found.', 404);
    if (!afd_viewer() && (int)(af_identity($conn)['id'] ?? 0) !== (int)$r['employee_id']) af_error('Picture not found.', 404);
    header('Content-Type: '.$r['picture_mime']); header('Content-Disposition: inline'); header('X-Content-Type-Options: nosniff');
    echo $r['picture_data'];
}
