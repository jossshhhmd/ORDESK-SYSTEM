<?php
require_once __DIR__ . '/helpers/field_calendar_profile.php';
/* V2.643: Audit Calendar (Audit team): Branch Inventory Schedule with coverage, QTR report, add / edit and Excel import (preview / commit / undo).
 * V2.644: Calendar tab (Month / Week / Agenda / Year, detail drawer, add / edit drawer, close report).
 * V2.646: Report tab (replaces Coverage & QTR Report, with Download Report) and the new single-sheet workbook import.
 * V2.647: Report charts use the Charges Monitoring chart engine with Graph Options per card; auditor name alias list in Settings. Team Roster and Transpo come in later patches. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/audit_calendar.php';
require_once __DIR__ . '/helpers/audit_calendar_overview.php';
require_once __DIR__ . '/helpers/audit_field_operations.php';
require_once __DIR__ . '/helpers/dashboard_report_export.php';
require_once __DIR__ . '/helpers/audit_schedule_kpi.php';
require_once __DIR__ . '/helpers/audit_transpo.php';

ordesk_require_module_access(fcal_profile()['module'], 'Only '.fcal_profile()['label'].' and System Admin accounts can open the '.fcal_profile()['label'].' Calendar.');
if (!af_allowed()) ordesk_forbidden(''.fcal_profile()['label'].' staff or coordinator access required.');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !af_coordinator()) ordesk_forbidden('Only '.fcal_profile()['label'].' coordinators can change schedules.');
ordesk_require_module_manage_on_post(fcal_profile()['module']);
require_csrf_for_post();
// Transpo Liquidation is Audit-only (no transpo tables for other sections): block every transpo entry point.
if (!fcal_profile()['transpo'] && (($_GET['workspace'] ?? '') === 'transpo' || in_array((string) ($_GET['action'] ?? ''), ['transpo_file', 'transpo_export', 'transpo_print'], true) || strncmp((string) ($_POST['action'] ?? ''), 'transpo_', 8) === 0)) ordesk_forbidden('Transpo Liquidation is not available for '.fcal_profile()['label'].'.');
try { aper_require_schema($conn); } catch(Throwable $e) { http_response_code(503);exit(acal_h($e->getMessage())); }

try { acal_load_aliases($conn); } catch (Throwable $e) { /* the built-in spellings still work */ }
$userId = intval($_SESSION['user_id'] ?? 0);
$userName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['email'] ?? 'User'));
$canManage = function_exists('ordesk_can_manage_module') ? ordesk_can_manage_module(fcal_profile()['module']) : true;

try {
    if (!acal_schema_ready($conn)) acal_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code($e->getCode() === 503 ? 503 : 500);
    exit(ordesk_is_production() && $e->getCode() !== 503 ? 'Unable to initialize the '.fcal_profile()['label'].' Calendar.' : acal_h($e->getMessage()));
}

$view = (string) ($_GET['view'] ?? (af_coordinator() ? 'dashboard' : 'mine'));
if (!af_coordinator() && $view !== 'mine') ordesk_forbidden('Open My Summary Schedule to view your own assignments.');
if (!in_array($view, ['dashboard', 'entry', 'import', 'mine'], true)) $view = 'dashboard';

function acal_can_reset_import() { return ordesk_is_admin() || af_report_coordinator(); }
function acal_flash($type, $message) { $_SESSION['acal_flash_' . $type] = (string) $message; }
function acal_take_flash($type) { $k = 'acal_flash_' . $type; $m = (string) ($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function acal_redirect(array $params = []) { header('Location: '.fcal_profile()['route'].'' . ($params ? '?' . http_build_query($params) : '')); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['view'] ?? '') === 'import' && ($_GET['seg'] ?? '') === 'p2p') acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo', 'tab' => 'rates']); // V2.964: P2P rates + import moved to Transpo Liquidation
/* ---------------------------------------------------------------- POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $backYear = (int) ($_POST['year'] ?? 0);
    $delStr = fn($k) => is_string($_POST[$k] ?? null) ? substr($_POST[$k], 0, 10) : '';
    $delFilter = ['del_staff' => array_values(array_filter((array) ($_POST['del_staff'] ?? []), fn($v) => is_string($v) && ctype_digit($v))), 'del_from' => $delStr('del_from'), 'del_to' => $delStr('del_to'), 'del_kind' => $delStr('del_kind')]; // Delete data filter, kept on redirect
    try {
        // V2.856: no schedule change without its history row.
        if (in_array($action, ['save_entry', 'delete_entry', 'revert_conversion', 'commit_import', 'undo_import', 'delete_imported_calendar_data', 'delete_activity_permanent', 'delete_data'], true)) ash_require_ready($conn); // daily helpers check it themselves
        if (str_starts_with($action, 'daily_')) {
            $actorId = (int) (ordesk_admin_actor_id() ?: $userId);
            $actorNames = array_column(aper_query($conn, "SELECT id,full_name FROM users WHERE id IN (?,?) AND status='ACTIVE'", [$actorId, $userId]), 'full_name', 'id');
            if (!isset($actorNames[$actorId], $actorNames[$userId])) throw new RuntimeException('Account access has ended. Sign in again.');
            $dailyActor = ['id' => $actorId, 'name' => $actorNames[$actorId], 'effective_id' => $userId, 'effective_name' => $actorNames[$userId]];
            if ($action === 'daily_upload') {
                acd_require_ready($conn);
                [$original, $stored, $local] = acal_save_import_upload('daily_file');
                $dailyId = acd_create_batch($conn, $original, $stored, $local, $dailyActor);
                acal_flash('success', 'Daily activities read. Review dates, staff mappings and conflicts before committing. Inventory rows were not changed.');
            } else {
                $dailyId = filter_var($_POST['daily_batch_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$dailyId) throw new RuntimeException('Select a valid daily import.');
                if ($action === 'daily_commit') {
                    if (!is_array($_POST['mappings'] ?? [])) throw new RuntimeException('Invalid staff mappings.');
                    $result = acd_commit_batch($conn, $dailyId, $_POST['mappings'] ?? [], ($_POST['ack_unresolved'] ?? '') === '1', $dailyActor);
                    acal_flash('success', number_format($result['inserted']) . ' daily activities added; ' . number_format($result['overwritten']) . ' overwritten; ' . number_format($result['skipped']) . ' identical activities skipped. Inventory rows were not changed.');
                } elseif ($action === 'daily_discard') {
                    acd_discard_batch($conn, $dailyId, $dailyActor);
                    acal_flash('success', 'Daily preview discarded.');
                } elseif ($action === 'daily_undo') {
                    $confirmation = $_POST['undo_confirmation'] ?? '';
                    if (!is_string($confirmation)) throw new RuntimeException('Invalid undo confirmation.');
                    acd_undo_batch($conn, $dailyId, $dailyActor, $confirmation);
                    acal_flash('success', 'Only this daily import\'s unchanged inserted activities were removed. Inventories and earlier skipped activities were kept.');
                } else throw new RuntimeException('Unknown daily import action.');
            }
            acal_redirect(['view' => 'import', 'daily_batch' => $dailyId]);
        } elseif ($action === 'correct_activity') {
            $result = acx_save($conn, $_POST);
            acal_flash('success', $result === 'REMOVE' ? 'Activity removed.' : 'Activity updated.');
            $date = is_string($_POST['activity_date'] ?? null) ? $_POST['activity_date'] : '';
            if (!acd_valid_date($date)) $date = sprintf('%04d-01-01', max(2000, min(2100, $backYear)));
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
        } elseif ($action === 'create_ho_drawer') {
            $count = acn_create_ho($conn, $_POST);
            acal_flash('success', 'Head Office saved for ' . $count . ' staff.');
            $date = (string) ($_POST['activity_date'] ?? '');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
        } elseif ($action === 'manual_daily') {
            // V2.1065: TC enters Rest Day / Leave / Absent for a day; an existing On-site or daily row is replaced and stays in History.
            $res = acn_manual_daily($conn, $_POST);
            $date = (string) ($_POST['activity_date'] ?? '');
            acal_flash('success', $res['changed'] . ' staff updated' . ($res['same'] ? ', ' . $res['same'] . ' already had it' : '') . '. The earlier schedule is kept in History.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
        } elseif ($action === 'upload_import') {
            $year = (int) ($_POST['schedule_year'] ?? 0);
            if ($year !== 0 && ($year < 2000 || $year > 2100)) throw new Exception('Enter a valid schedule year, or leave it empty to read it from the dates.');
            [$original, $stored, $local] = acal_save_import_upload('import_file');
            $batchId = acal_create_batch($conn, $year, $original, $stored, $local, $userId, $userName);
            acal_flash('success', 'File read. Review the preview, then press Commit Import.');
            acal_redirect(['view' => 'import', 'batch' => $batchId]);
        } elseif ($action === 'commit_import') {
            $batch = acal_get_batch($conn, (int) ($_POST['batch_id'] ?? 0));
            acal_commit_batch($conn, (int) ($_POST['batch_id'] ?? 0), $userId, $userName);
            acal_flash('success', 'Import merged. New rows were added and existing rows were overwritten; nothing was deleted.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) ($batch['schedule_year'] ?? 0)]);
        } elseif ($action === 'discard_import') {
            acal_discard_batch($conn, (int) ($_POST['batch_id'] ?? 0));
            acal_flash('success', 'Preview discarded.');
            acal_redirect(['view' => 'import', 'seg' => 'inventory']);
        } elseif ($action === 'undo_import') {
            acal_undo_batch($conn, (int) ($_POST['batch_id'] ?? 0), $userId, $userName);
            acal_flash('success', 'Import undone. The imported rows are back to how they were before that import.');
            acal_redirect(['view' => 'import', 'seg' => 'inventory']);
        } elseif ($action === 'delete_imported_calendar_data') {
            if (!acal_can_reset_import()) throw new Exception('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can delete imported '.fcal_profile()['label'].' Calendar data.');
            if (strtoupper(trim((string) ($_POST['delete_confirmation'] ?? ''))) !== 'DELETE IMPORTED DATA') throw new Exception('Type DELETE IMPORTED DATA exactly to confirm the reset.');
            $gone = acal_delete_imported_data($conn, $userId, $userName);
            acal_flash('success', number_format($gone['imported']) . ' imported and ' . number_format($gone['manual']) . ' manual schedule row(s) and ' . number_format($gone['history']) . ' staff assignment/activity/report row(s) were deleted. You can now import the new workbook.');
            acal_redirect(['view' => 'import', 'seg' => 'settings']);
        } elseif ($action === 'save_label_colors') {
            // V2.887: Audit TC (or System Admin) only; CSRF via require_csrf_for_post() above.
            if (!$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator can change label colors.', 403);
            $colors = [];
            foreach (acal_label_names() as $key => $name) {
                $color = is_string($_POST['color'][$key] ?? null) ? $_POST['color'][$key] : '';
                if (!preg_match('/^#[0-9a-f]{6}$/i', $color)) throw new RuntimeException('Pick a valid color for ' . $name . '.', 422);
                $colors[$key] = strtolower($color);
            }
            acal_set_setting($conn, 'daily_label_colors', json_encode($colors), $userName);
            acal_flash('success', 'Label colors saved.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => $backYear ?: (int) date('Y')]);
        } elseif ($action === 'delete_activity_permanent' || $action === 'delete_data') {
            // V2.867: raw TC or System Admin; acx_delete_permanent() checks again. CSRF via require_csrf_for_post() above.
            if (!$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can delete data.', 403);
            if (strtoupper(trim(is_string($_POST['delete_confirmation'] ?? null) ? $_POST['delete_confirmation'] : '')) !== 'DELETE DATA') throw new RuntimeException('Type DELETE DATA exactly to confirm. Nothing was deleted.', 422);
            if ($action === 'delete_activity_permanent') {
                $delKind = is_string($_POST['source_kind'] ?? null) ? $_POST['source_kind'] : '';
                $delId = is_string($_POST['source_id'] ?? null) ? $_POST['source_id'] : '';
                acx_delete_permanent($conn, [$delKind . ':' . $delId]);
                acal_flash('success', 'Activity permanently deleted.');
                $date = is_string($_POST['activity_date'] ?? null) ? $_POST['activity_date'] : '';
                if (!acd_valid_date($date)) $date = sprintf('%04d-01-01', max(2000, min(2100, $backYear)));
                acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($date, 0, 4), 'm' => (int) substr($date, 5, 2)]);
            }
            $gone = acx_delete_permanent($conn, array_values(array_filter((array) ($_POST['keys'] ?? []), 'is_string')), ['staff' => $delFilter['del_staff'], 'from' => $delFilter['del_from'], 'to' => $delFilter['del_to'], 'kind' => $delFilter['del_kind']]);
            acal_flash('success', 'Deleted ' . number_format($gone['activities']) . ' activities, ' . number_format($gone['reports']) . ' reports, ' . number_format($gone['instructions']) . ' instructions, ' . number_format($gone['corrections']) . ' corrections.');
            acal_redirect(['view' => 'import', 'seg' => 'settings'] + $delFilter);
        } elseif ($action === 'save_setting') {
            $days = (int) ($_POST['report_due_days'] ?? -1);
            if ($days < 0 || $days > 60) throw new Exception('Enter a number of days from 0 to 60.');
            acal_set_setting($conn, 'report_due_days', (string) $days, $userName);
            acal_log($conn, 'SETTING', 'Report due days = ' . $days, null, $userId, $userName);
            acal_flash('success', 'Saved. A report is Late when it is not closed ' . $days . ' working day(s) after the last inventory day (Saturday and Sunday do not count).');
            acal_redirect(['view' => 'import', 'seg' => 'settings']);
        } elseif ($action === 'save_aliases') {
            $text = mb_substr(trim((string) ($_POST['auditor_aliases'] ?? '')), 0, 4000);
            $clean = [];
            foreach (acal_parse_alias_text($text) as $wrong => $right) $clean[] = $wrong . '=' . $right;
            acal_set_setting($conn, 'auditor_aliases', implode("\n", $clean), $userName);
            acal_log($conn, 'SETTING', 'Auditor name aliases = ' . count($clean) . ' line(s)', null, $userId, $userName);
            acal_flash('success', 'Saved. ' . count($clean) . ' name alias(es) are used in the filters, workload and Report.');
            acal_redirect(['view' => 'import', 'seg' => 'settings']);
        } elseif ($action === 'save_master_item') {
            if (!$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can change these lists.', 403);
            $label = ash_save_item($conn, $_POST, $userName);
            acal_log($conn, 'SETTING', 'Master list ' . (string) ($_POST['list_key'] ?? '') . ' saved: ' . $label, null, $userId, $userName);
            acal_flash('success', 'Saved "' . $label . '".');
            acal_redirect(['view' => 'import', 'seg' => 'settings']);
        } elseif ($action === 'add_visit_item') { // V2.1061: TC adds a reason of visit / checklist item inline from the schedule form (JSON reply)
            if (empty(fcal_profile()['visit_lists']) || !$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can add these items.', 403);
            $list = ($_POST['kind'] ?? '') === 'reason' ? 'VISIT_REASON' : 'VISIT_CHECK';
            if ($list === 'VISIT_REASON' && !ash_items($conn, $list, false)) fcal_seed_visit_reasons($conn, $userName); // first edit: keep the 7 defaults
            $_POST = ['list_key' => $list, 'label' => $_POST['label'] ?? '', 'active' => '1', 'sort' => '999'];
            $label = ash_save_item($conn, $_POST, $userName);
            acal_log($conn, 'SETTING', 'Master list ' . $list . ' saved: ' . $label, null, $userId, $userName);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => true, 'data' => array_map(function ($r) { return [$r['code'], $r['label'], $r['department']]; }, ash_items($conn, $list))]));
        } elseif ($action === 'location_item') { // MIS: TC adds / hides / restores a location from the schedule form (JSON reply)
            if (!fo_on() || !$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can change locations.', 403);
            $name = fo_location_save($conn, (string) ($_POST['op'] ?? ''), $_POST['name'] ?? '', $userName);
            acal_log($conn, 'SETTING', 'Location ' . (string) ($_POST['op'] ?? '') . ': ' . $name, null, $userId, $userName);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => true, 'data' => ['name' => $name]]));
        } elseif (str_starts_with($action, 'transpo_')) {
            // V2.863: the only transpo write path. Raw TC or admin (not the MANAGER alias); CSRF via require_csrf_for_post() above.
            if (!$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can change transpo.', 403);
            atr_require_ready($conn);
            $tActor = ['id' => $userId, 'name' => $userName];
            $tRelease = (int) ($_POST['release_id'] ?? 0);
            if ($action === 'transpo_save_rate') {
                $label = atr_save_rate($conn, $_POST, $tActor);
                acal_flash('success', 'P2P rate "' . $label . '" saved.');
                acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo', 'tab' => 'rates']);
            } elseif (in_array($action, ['transpo_import_preview', 'transpo_import_confirm', 'transpo_import_cancel'], true)) {
                if ($action === 'transpo_import_cancel') unset($_SESSION['atr_import']);
                else {
                    if (!atr_has_route_back($conn)) throw new RuntimeException('Import needs migrations/V2_962_audit_transpo_route_back.sql. Ask the system administrator to import it first.', 503);
                    if ($action === 'transpo_import_preview') {
                        $d = atr_import_diff(atr_import_parse(atr_import_read($_FILES['import_file'] ?? []), acal_branch_suggestions($conn)['branches']), atr_import_existing($conn));
                        $_SESSION['atr_import'] = ['token' => bin2hex(random_bytes(16)), 'uid' => $userId, 'expires' => time() + 1800, 'filename' => mb_substr(basename((string) $_FILES['import_file']['name']), 0, 120), 'counts' => $d['counts'], 'rows' => $d['rows']];
                    } else {
                        $s = atr_import_session_valid();
                        if (!$s || !hash_equals($s['token'], (string) ($_POST['token'] ?? ''))) throw new RuntimeException('The preview expired. Upload the file again.', 410);
                        $c = atr_import_commit($conn, $s['rows'], $s['filename'], $tActor);
                        unset($_SESSION['atr_import']); // a replay finds no token; a concurrent one re-diffs under lock and writes nothing
                        acal_flash('success', 'P2P import done: ' . $c['NEW'] . ' new, ' . $c['UPDATED'] . ' updated, ' . $c['UNCHANGED'] . ' unchanged, ' . $c['SKIPPED'] . ' skipped. Draft releases keep their saved amounts.');
                    }
                }
                acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo', 'tab' => 'rates']);
            } elseif ($action === 'transpo_prepare') {
                $tRelease = atr_prepare($conn, (string) ($_POST['week_start'] ?? ''), (int) ($_POST['employee_id'] ?? 0), $tActor);
                acal_flash('success', 'Draft release prepared. Review the lines before marking it released.');
            } elseif ($action === 'transpo_save_line') {
                atr_save_line($conn, $_POST, $tActor);
                acal_flash('success', 'Line saved.');
            } elseif ($action === 'transpo_remove_line') {
                atr_remove_line($conn, $tRelease, (int) ($_POST['line_id'] ?? 0), $tActor);
                acal_flash('success', 'Line removed.');
            } elseif ($action === 'transpo_release') {
                atr_mark_released($conn, $tRelease, $_POST['released_at'] ?? '', $_POST['received_by_name'] ?? '', $tActor);
                acal_flash('success', 'Marked released. Advance amounts are now locked.');
            } elseif ($action === 'transpo_actuals') {
                atr_save_actuals($conn, $tRelease, $_POST['lines'] ?? null, $tActor);
                acal_flash('success', 'Liquidation saved.');
            } elseif ($action === 'transpo_upload') {
                atr_save_file($conn, $tRelease, (int) ($_POST['line_id'] ?? 0), (string) ($_POST['kind'] ?? ''), 'transpo_file', $tActor);
                acal_flash('success', 'File uploaded.');
            } elseif ($action === 'transpo_liquidated') {
                atr_mark_liquidated($conn, $tRelease, $tActor);
                acal_flash('success', 'Marked liquidated.');
            } elseif ($action === 'transpo_settle') {
                atr_mark_settled($conn, $tRelease, $_POST['settled_at'] ?? '', $tActor);
                acal_flash('success', 'Marked settled. This release is now read-only.');
            } elseif ($action === 'transpo_reopen') {
                if (!ordesk_is_admin()) throw new RuntimeException('Only a System Admin can reopen a release.', 403);
                atr_reopen($conn, $tRelease, $_POST['reopen_reason'] ?? '', $tActor);
                acal_flash('success', 'Release reopened.');
            } else throw new RuntimeException('Unknown transpo action.', 422);
            $tWeek = (string) ($_POST['week_start'] ?? '');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo'] + (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tWeek) ? ['week' => $tWeek] : []) + ($tRelease > 0 ? ['open' => $tRelease] : []));
        } elseif ($action === 'save_entry') {
            $entryYear = (int) ($_POST['year'] ?? 0);
            if ($entryYear < 2000 || $entryYear > 2100) throw new Exception('The year of this schedule is missing.');
            $entryId = (int) ($_POST['entry_id'] ?? 0);
            $made=0;
            $savedId=aper_tx($conn,function()use($conn,$entryId,$entryYear,$userId,$userName,&$row,&$made){
                acn_lock($conn);
                $converting=isset($_POST['convert_activity']);
                if($converting) {
                    if($entryId!==0 || ($_POST['convert_activity']??null)!=='1')throw new RuntimeException('Invalid schedule conversion.',422);
                    acx_save($conn,array_merge($_POST,['correction_action'=>'REMOVE']),true);
                }
                $existing=$entryId>0 ? (aper_query($conn,'SELECT * FROM '.fcal_t('inventories').' WHERE id=? FOR UPDATE',[$entryId])[0]??null):null;
                if($entryId>0&&!$existing)throw new RuntimeException('Schedule not found.');
                if ($existing && !empty($existing['closed_report_date']) && !af_report_coordinator()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator can edit a closed report.');
                // New schedule: one row per chosen branch, same date/time/reason/checklist/team. Edit keeps the single branch_code.
                $codes=[''];
                if(!$existing&&is_array($_POST['branch_codes']??null)){
                    $codes=array_slice(array_values(array_unique(array_filter(array_map(fn($c)=>strtoupper(trim((string)$c)),$_POST['branch_codes'])))),0,30);
                    if(!$codes)throw new RuntimeException('Choose at least one location.',422);
                    if($converting&&count($codes)>1)throw new RuntimeException('Replace a daily activity with one location only.',422);
                }
              foreach($codes as $code){
                $sched=$_POST;
                if($code!==''){
                    $known=acal_branch_suggestions($conn)['branches'][$code]??null;
                    if(!$known)throw new RuntimeException('Choose an existing branch code from the branch list.',422);
                    $sched=array_merge($sched,['branch_code'=>$code,'area'=>$known['area'],'company'=>$known['company'],'outlet_type'=>$_POST['outlet_type']??'']);
                }
                $assignment=aper_calendar_prepare($conn,$sched,$existing);
                $post=array_merge($sched,['physical_by'=>$assignment['physical_by'],'reporting_by'=>$assignment['reporting_by']]);
                $row=acal_entry_from_post($post,$entryYear);
                if(!$existing&&!isset(acal_branch_suggestions($conn)['branches'][$row['branch_code']]))throw new RuntimeException('Choose an existing branch code from the branch list.',422);
                if ($existing && !empty($existing['closed_report_date']) && empty($row['closed_report_date'])) throw new RuntimeException('A closed report must remain closed.');
                if (!$existing && !empty($row['closed_report_date'])) throw new RuntimeException('Save the schedule first; the assigned reporting staff must submit the report before closing.');
                if ($existing && empty($existing['closed_report_date']) && !empty($row['closed_report_date']) && !af_report_coordinator()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator can close a report.');
                $id=acal_save_entry($conn,$entryId,$entryYear,$row,$userId,$userName);
                aper_calendar_save($conn,$id,$assignment);
                $actor=acn_actor($conn);
                if($assignment['instructions']!==null)aci_save($conn,'INVENTORY',$id,$assignment['instructions'],'',$actor);
                ash_record($conn,['source_kind'=>'INVENTORY','source_id'=>$id,'event'=>$existing?'EDIT':'CREATE',
                    'date_old'=>$existing['inventory_date']??null,'date_new'=>$row['inventory_date'],
                    'employee_old'=>$existing['physical_by']??'','employee_new'=>$row['physical_by'],
                    'place_old'=>$existing['branch_code']??'','place_new'=>$row['branch_code'],
                    'reason_code'=>$_POST['change_reason']??'','reason_remarks'=>$_POST['change_remarks']??'','snapshot'=>$existing],$actor);
                acn_inventory_guard($conn,$id);
                if ($existing && empty($existing['closed_report_date']) && !empty($row['closed_report_date'])) af_require_submitted_report($conn,$id);
                if($converting)aper_query($conn,'INSERT INTO '.fcal_t('logs').'(action,detail,record_id,user_id,user_name) VALUES(?,?,?,?,?)',['ACTIVITY_CONVERT','Source '.$_POST['source_kind'].':'.$_POST['source_id'].'; revision '.$_POST['revision'].' replaced by inventory #'.$id,$id,$userId,$userName]);
                $made++;
              }
                return $id;
            });
            acal_flash('success', $entryId > 0 ? 'Schedule updated.' : ($made > 1 ? $made . ' schedules added.' : 'Schedule added.'));
            $back = ['view' => 'dashboard', 'workspace' => 'calendar', 'year' => $entryYear, 'm' => (int) $row['month_no']];
            $keepStaff = array_values(array_filter(array_map('strval', (array) ($_POST['keep_auditors'] ?? [])), 'ctype_digit'));
            if ($keepStaff) $back['auditors'] = $keepStaff; // V2.765: stay on the staff calendar after Save
            if (!empty($_POST['again']) && $entryId <= 0) $back['add'] = 1;
            acal_redirect($back);
        } elseif ($action === 'close_report') {
            $closeId = (int) ($_POST['entry_id'] ?? 0);
            $closeRow = aper_tx($conn, function() use($conn,$closeId,$userId,$userName) {
                $locked = aper_query($conn,'SELECT * FROM '.fcal_t('inventories').' WHERE id=? FOR UPDATE',[$closeId])[0] ?? null;
                if (!$locked) throw new RuntimeException('Schedule not found.');
                if (!af_report_coordinator()) throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator can close a report.');
                if (empty($locked['closed_report_date'])) af_require_submitted_report($conn,$closeId);
                acal_close_report($conn, $closeId, (string) ($_POST['closed_report_date'] ?? ''), $userId, $userName);
                return $locked;
            });
            acal_flash('success', 'Report closed.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) ($closeRow['schedule_year'] ?? 0), 'm' => (int) ($closeRow['month_no'] ?? 0)]);
        } elseif ($action === 'revert_conversion') {
            // V2.934: change a person back from a converted On-site inventory (Rest Day/H.O/Leave/Absent). Only that person leaves the inventory; reports are never deleted. TC only.
            $invId = (int) ($_POST['entry_id'] ?? 0);
            $pick = (string) ($_POST['rd_change'] ?? '');
            if (!in_array($pick, ['rd', 'ho', 'leave', 'absent'], true)) throw new RuntimeException('Choose what replaces the On-site schedule.', 422);
            $revDate = aper_tx($conn, function () use ($conn, $invId, $pick, $userId, $userName) {
                acn_lock($conn, true); acn_require_tc(); $actor = acn_actor($conn);
                $inv = aper_query($conn, 'SELECT * FROM '.fcal_t('inventories').' WHERE id=? FOR UPDATE', [$invId])[0] ?? null;
                if (!$inv) throw new RuntimeException('That schedule row no longer exists.', 404);
                $log = (string) (aper_query($conn, "SELECT detail FROM ".fcal_t('logs')." WHERE action='ACTIVITY_CONVERT' AND record_id=? ORDER BY id DESC LIMIT 1", [$invId])[0]['detail'] ?? '');
                if (!preg_match('/^Source (IMPORTED|NATIVE):(\d+);/', $log, $m)) throw new RuntimeException('This schedule was not made from a daily activity.', 422);
                $last = aper_query($conn, 'SELECT id,action,activity_date,employee_id FROM '.fcal_t('activity_corrections').' WHERE source_kind=? AND source_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$m[1], (int) $m[2]])[0] ?? null;
                $eid = (int) ($last['employee_id'] ?? 0);
                $inTeam = $eid > 0 && aper_query($conn, 'SELECT 1 FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND employee_id=? LIMIT 1', [$invId, $eid]);
                if (!$last || $last['action'] !== 'REMOVE' || !$inTeam) throw new RuntimeException('This schedule changed. Reload the Calendar.', 409);
                $reason = ['reason_code' => $_POST['change_reason'] ?? '', 'reason_remarks' => $_POST['change_remarks'] ?? ''];
                // Others left on the inventory keep it; the last person cancels it like delete_entry. Report rows are never touched.
                $rest = aper_query($conn, 'SELECT a.kind,COALESCE(d.full_name,a.name_snapshot) n FROM '.fcal_t('personnel_assignments').' a LEFT JOIN '.adir_t('directory').' d ON d.id=a.employee_id WHERE a.inventory_id=? AND a.employee_id<>? ORDER BY a.employee_id', [$invId, $eid]);
                if (!$rest) {
                    ash_record($conn, ['source_kind' => 'INVENTORY', 'source_id' => $invId, 'event' => 'CANCEL', 'date_old' => $inv['inventory_date'], 'employee_old' => $inv['physical_by'], 'place_old' => $inv['branch_code'], 'snapshot' => $inv] + $reason, $actor);
                    acal_delete_entry($conn, $invId, $userId, $userName);
                } else {
                    $by = ['physical' => [], 'reporting' => []];
                    foreach ($rest as $x) if (isset($by[$x['kind']])) $by[$x['kind']][] = $x['n'];
                    $phys = mb_substr(implode(' / ', array_unique($by['physical'])), 0, 120); $rep = mb_substr(implode(' / ', array_unique($by['reporting'])), 0, 120);
                    ash_record($conn, ['source_kind' => 'INVENTORY', 'source_id' => $invId, 'event' => 'EDIT', 'date_old' => $inv['inventory_date'], 'date_new' => $inv['inventory_date'], 'employee_old' => $inv['physical_by'], 'employee_new' => $phys, 'place_old' => $inv['branch_code'], 'place_new' => $inv['branch_code'], 'snapshot' => $inv] + $reason, $actor);
                    aper_query($conn, 'DELETE FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND employee_id=?', [$invId, $eid]);
                    aper_query($conn, 'UPDATE '.fcal_t('inventories').' SET physical_by=?, reporting_by=?, updated_by_name=? WHERE id=?', [$phys, $rep, $userName, $invId]);
                }
                aper_query($conn, 'INSERT INTO '.fcal_t('logs').'(action,detail,record_id,user_id,user_name) VALUES(?,?,?,?,?)', ['ACTIVITY_REVERT', 'Source ' . $m[1] . ':' . $m[2] . '; changed back to ' . $pick . ' from inventory #' . $invId, $invId, $userId, $userName]);
                // The date and person come from the stored REMOVE row, never from the form.
                acx_save($conn, array_merge($_POST, ['source_kind' => $m[1], 'source_id' => (int) $m[2], 'revision' => (int) $last['id'], 'correction_action' => 'EDIT', 'activity_date' => $last['activity_date'], 'employee_id' => $eid, 'activity_text' => ['rd' => 'Rest Day', 'ho' => 'H.O', 'leave' => 'Leave', 'absent' => 'Absent'][$pick]]), false, true);
                return $last['activity_date'];
            });
            acal_flash('success', 'Changed back from On-site. Other staff on the same schedule were not changed.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($revDate, 0, 4), 'm' => (int) substr($revDate, 5, 2)]);
        } elseif ($action === 'visit_change_person') {
            $visDate = acn_visit_change($conn, $_POST);
            acal_flash('success', 'Schedule changed for every day of the visit. Other staff on the same schedule were not changed.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) substr($visDate, 0, 4), 'm' => (int) substr($visDate, 5, 2)]);
        } elseif ($action === 'delete_entry') {
            aper_tx($conn, function () use ($conn, $userId, $userName) {
                $delId = (int) ($_POST['entry_id'] ?? 0);
                $old = aper_query($conn, 'SELECT * FROM '.fcal_t('inventories').' WHERE id=? FOR UPDATE', [$delId])[0] ?? null;
                if (!$old) throw new RuntimeException('That schedule row no longer exists.', 404);
                // Snapshot first: the row itself is hard-deleted below.
                ash_record($conn, ['source_kind' => 'INVENTORY', 'source_id' => $delId, 'event' => 'CANCEL', 'date_old' => $old['inventory_date'], 'employee_old' => $old['physical_by'], 'place_old' => $old['branch_code'],
                    'reason_code' => $_POST['change_reason'] ?? '', 'reason_remarks' => $_POST['change_remarks'] ?? '', 'snapshot' => $old], acn_actor($conn));
                acal_delete_entry($conn, $delId, $userId, $userName);
            });
            acal_flash('success', 'Schedule row deleted. Its history is kept.');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => $backYear]);
        }
    } catch (Throwable $e) {
        error_log('ORDESK '.fcal_profile()['label'].' Calendar: ' . $e->getMessage());
        $coded = in_array($e->getCode(), [403, 404, 409, 410, 422, 503], true);
        if ($action === 'add_visit_item' || $action === 'location_item') { http_response_code($coded ? (int) $e->getCode() : 500); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'message' => $coded ? $e->getMessage() : 'Could not add the item. Please retry.'])); }
        $safeError = (in_array($action, ['correct_activity', 'revert_conversion', 'visit_change_person', 'create_ho_drawer', 'manual_daily', 'delete_activity_permanent', 'delete_data'], true) || strncmp($action, 'transpo_', 8) === 0) && !$coded ? 'Could not save. Please retry or contact your '.fcal_profile()['label'].' Coordinator.' : (!$coded && $e->getMessage() === 'Personnel database operation failed.' ? 'The database rejected the change. Nothing was saved. Please retry or contact the System Admin.' : $e->getMessage());
        acal_flash('error', $safeError);
        if ($action === 'correct_activity') {
            $_SESSION['acal_correction_retry'] = aci_retry_post($_POST);
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => max(2000, min(2100, $backYear))]);
        }
        if ($action === 'revert_conversion' || $action === 'manual_daily' || $action === 'visit_change_person') acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => max(2000, min(2100, $backYear))]);
        if ($action === 'create_ho_drawer') {
            $_SESSION['acal_ho_retry'] = [
                'section_codes' => array_values(array_filter(is_array($_POST['section_codes'] ?? null) ? $_POST['section_codes'] : [], fn($c) => is_string($c) && strlen($c) <= 8)),
                'instructions' => aci_retry_instructions($_POST['instructions'] ?? []),
                'task' => is_string($_POST['task'] ?? null) ? mb_substr($_POST['task'], 0, 200) : '',
                'activity_date' => is_string($_POST['activity_date'] ?? null) ? substr($_POST['activity_date'], 0, 10) : '',
                'start_time' => is_string($_POST['start_time'] ?? null) ? substr($_POST['start_time'], 0, 5) : '',
                'end_time' => is_string($_POST['end_time'] ?? null) ? substr($_POST['end_time'], 0, 5) : '',
                'reason_code' => is_string($_POST['reason_code'] ?? null) ? substr($_POST['reason_code'], 0, 8) : '',
                'reason_remarks' => is_string($_POST['reason_remarks'] ?? null) ? mb_substr($_POST['reason_remarks'], 0, 60) : '',
                'staff_ids' => array_values(array_filter((array) ($_POST['staff_ids'] ?? []), fn($id) => is_string($id) && ctype_digit($id))),
                'request_key' => is_string($_POST['request_key'] ?? null) ? substr($_POST['request_key'], 0, 64) : '',
            ];
            acal_redirect(['view' => 'dashboard', 'workspace' => ($_POST['return_to'] ?? '') === 'create' ? 'create' : 'calendar', 'year' => $backYear, 'ho' => 1]);
        }
        if ($action === 'save_entry') {
            $failId = (int) ($_POST['entry_id'] ?? 0);
            if ($failId > 0) $_SESSION['acal_branch_retry'] = aci_retry_post($_POST);
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) ($_POST['year'] ?? 0)] + ($failId > 0 ? ['edit' => $failId] : []));
        }
        if ($action === 'close_report') {
            $failRow = acal_get_entry($conn, (int) ($_POST['entry_id'] ?? 0));
            acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => (int) ($failRow['schedule_year'] ?? 0), 'edit' => (int) ($_POST['entry_id'] ?? 0)]);
        }
        if (str_starts_with($action, 'daily_')) acal_redirect(['view' => 'import', 'daily_batch' => max(0, (int) ($_POST['daily_batch_id'] ?? 0))]);
        if (in_array($action, ['transpo_save_rate', 'transpo_import_preview', 'transpo_import_confirm', 'transpo_import_cancel'], true)) acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo', 'tab' => 'rates']);
        if ($action === 'delete_data') acal_redirect(['view' => 'import', 'seg' => 'settings'] + $delFilter);
        if ($action === 'delete_activity_permanent') acal_redirect(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => max(2000, min(2100, $backYear))]);
        if (str_starts_with($action, 'transpo_')) {
            $tWeek = (string) ($_POST['week_start'] ?? '');
            acal_redirect(['view' => 'dashboard', 'workspace' => 'transpo'] + (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tWeek) ? ['week' => $tWeek] : []) + ((int) ($_POST['release_id'] ?? 0) > 0 ? ['open' => (int) $_POST['release_id']] : []));
        }
        acal_redirect(['view' => $view === 'entry' ? 'dashboard' : $view]);
    }
}

/* V2.745: filtered, sorted monitoring and recorded activity XLSX export. */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (string) ($_GET['action'] ?? '') === 'export_xlsx') {
    if (!af_coordinator()) ordesk_forbidden('Only '.fcal_profile()['label'].' coordinators can export the inventory monitoring.');
    $xf = acal_filter_state($conn, $_GET);
    $xRecords = (string) ($_GET['workspace'] ?? '') === 'records';
    $xAllYears = $xRecords && (string) ($_GET['year'] ?? 'all') === 'all';
    // the calendar can show a year that has only Head Office rows (or nothing yet): export the year on screen
    $xYear = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
    if (!$xRecords && $xYear) $xf['year'] = $xYear;
    $xAll = [];
    foreach ($xAllYears ? $xf['years'] : [$xf['year']] as $year) $xAll = array_merge($xAll, acal_load_rows($conn, $year));
    $xOptions = acal_filter_options($xAll, $conn);
    $xf['auditors'] = array_values(array_intersect($xf['auditors'], array_map('strval', array_keys($xOptions['auditors']))));
    $xRows = acal_apply_filters($xAll, $xf);
    if (!$xRecords && !empty($_GET['staff']) && is_scalar($_GET['staff'])) {
        $staff = (string) $_GET['staff'];
        $xRows = array_values(array_filter($xRows, function ($row) use ($staff) { return in_array($staff, array_map('strval', $row['auditor_ids'] ?? []), true); }));
    }
    if (!empty($_GET['dated'])) $xRows = array_values(array_filter($xRows, function ($r) { return $r['inventory_date'] !== null; }));
    $xRows = acal_sort_monitor($xRows, (string) ($_GET['sort'] ?? 'latest') === 'oldest' ? 'oldest' : 'latest');
    $xNames = [];
    if ($xRows) foreach (acal_calendar_payload($conn, $xRows, $xAll, $xf['year'], $canManage, $dueDays ?? acal_report_due_days($conn), date('Y-m-d'))['rows'] as $item) $xNames[$item['id']] = $item;
    require_once __DIR__ . '/helpers/audit_calendar_xlsx.php';
    $staffSheets = [];
    $xCalendar = (string) ($_GET['workspace'] ?? '') === 'calendar';
    $xDesc = (string) ($_GET['sort'] ?? 'latest') !== 'oldest';
    /* Created H.O schedules (daily activities) join the On-site inventories, same filters. Rest Day / Leave / Absent are not creation-form data. */
    $hoGroups = [];
    try {
        if (acd_ready($conn)) {
            $dailyMonths = acal_effective_months($xf);
            if (!($xf['months'] && $xf['quarters'] && !$dailyMonths)) foreach ($xAllYears ? $xf['years'] : [$xf['year']] as $year) $hoGroups = array_merge($hoGroups, acal_ho_export_groups(acd_calendar_rows($conn, $year, $dailyMonths, $xf['auditors'], $xf['q'])));
        }
    } catch (Throwable $e) { error_log(''.fcal_profile()['label'].' Calendar XLSX H.O: '.$e->getMessage()); http_response_code(503); exit('Head Office schedules could not be loaded. Retry or contact your '.fcal_profile()['label'].' Coordinator.'); }
    if ($xRecords || $xCalendar) $staffSheets[] = ['name' => 'SCHEDULE', 'id' => 0, 'rows' => acal_export_rows($xRows, $xNames, $hoGroups, $xDesc)];
    else foreach (aper_roster($conn) as $person) {
        if (isset($staff) && (string)$person['id'] !== $staff) continue;
        $staffRows = array_values(array_filter($xRows, function ($row) use ($person) { return in_array((string)$person['id'], array_map('strval', $row['auditor_ids'] ?? []), true); }));
        $staffHo = array_values(array_filter($hoGroups, function ($g) use ($person) { return in_array((string)$person['id'], $g['ids'], true); }));
        $staffSheets[] = ['name' => $person['full_name'], 'id' => (int)$person['id'], 'rows' => acal_export_rows($staffRows, $xNames, $staffHo, $xDesc)];
    }
    try { $file = acal_monitor_xlsx(acal_export_header(), $staffSheets, null); }
    catch (Throwable $e) { error_log(''.fcal_profile()['label'].' Calendar XLSX: '.$e->getMessage()); http_response_code(503); exit('Excel export is unavailable. Please contact the administrator.'); }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . ($xCalendar ? 'Calendar_Schedule_' : 'Schedule_Monitoring_') . ($xAllYears ? 'All_Years' : (int)$xf['year']) . '.xlsx"');
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($file)); readfile($file); unlink($file);
    exit;
}

/* V2.863: Transpo GET routes. File: TC/admin any file, everyone else only files of their own non-draft release. Export/print: TC/admin only. */
$tGet = $_SERVER['REQUEST_METHOD'] === 'GET' ? (string) ($_GET['action'] ?? '') : '';
if (in_array($tGet, ['transpo_file', 'transpo_export', 'transpo_print'], true)) {
    $tManager = $canManage && acal_can_reset_import();
    if (!atr_ready($conn)) { http_response_code(503); exit(acal_h($tManager ? atr_notice() : 'Not available yet.')); }
    if ($tGet === 'transpo_file') {
        $tPerson = $tManager ? null : af_identity($conn);
        if (!atr_send_file($conn, (int) ($_GET['id'] ?? 0), $tManager, (int) ($tPerson['id'] ?? 0))) { http_response_code(404); exit('File not found.'); }
        exit;
    }
    if (!$tManager) ordesk_forbidden('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can open transpo reports.');
    if ($tGet === 'transpo_print') {
        try { $transpoWeek = atr_week_start(is_string($_GET['week'] ?? null) ? $_GET['week'] : date('Y-m-d')); }
        catch (Throwable $e) { http_response_code(422); exit(acal_h($e->getMessage())); }
        $transpoReleases = atr_week($conn, $transpoWeek);
        require __DIR__ . '/helpers/audit_transpo_print.php';
        exit;
    }
    try {
        $tx = atr_export_rows($conn, is_string($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-01'), is_string($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-t'));
        require_once __DIR__ . '/helpers/audit_calendar_xlsx.php';
        $file = acal_monitor_xlsx($tx['summary_headers'], [['name' => 'Summary', 'id' => null, 'rows' => $tx['summary']]], $tx['detail'], 'Line Detail', $tx['detail_headers']);
    } catch (InvalidArgumentException $e) { http_response_code(422); exit(acal_h($e->getMessage())); }
    catch (Throwable $e) { error_log('Audit Transpo XLSX: '.$e->getMessage()); http_response_code(503); exit('Excel export is unavailable. Please contact the administrator.'); }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Transpo_Liquidation_' . $tx['from'] . '_to_' . $tx['to'] . '.xlsx"');
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($file)); readfile($file); unlink($file);
    exit;
}

$success = acal_take_flash('success');
$error = acal_take_flash('error');
$personnelEmpty = !aper_roster($conn);

function acal_multiselect($name, $label, array $options, array $selected, $allLabel, $plural)
{
    $sel = array_fill_keys(array_map('strval', $selected), true);
    echo '<div class="form-group ms-field" data-all-label="' . acal_h($allLabel) . '" data-plural="' . acal_h($plural) . '"><label for="acalMs_' . acal_h($name) . '">' . acal_h($label) . '</label><div class="ms-wrap"><button type="button" class="ms-trigger" id="acalMs_' . acal_h($name) . '"><span class="ms-summary">' . acal_h($allLabel) . '</span><span>⌄</span></button><div class="ms-menu">';
    echo '<label class="ms-option ms-select-all"><input type="checkbox" data-select-all><span>Select All</span></label><div class="ms-options">';
    foreach ($options as $value => $text) {
        $key = (string) $value;
        echo '<label class="ms-option ms-value"><input type="checkbox" name="' . acal_h($name) . '[]" value="' . acal_h($key) . '"' . (isset($sel[$key]) ? ' checked' : '') . '><span>' . acal_h($text) . '</span></label>';
    }
    echo '</div></div></div></div>';
}

/* One filter bar for every Audit Calendar page (V2.875). $cfg: controls[] (t = search|select|ms|date), hidden[name=>value|array],
   summary, summary_id, reset (url), chips[[label, href, on]], hint, js (true = Dashboard: no form, JS reads the control ids). */
function acal_filter_bar(array $cfg)
{
    $js = !empty($cfg['js']);
    $h = 'acal_h';
    echo $js ? '<div class="acal-fbar" id="acalRepF" data-acal-fbar-js>' : '<form method="get" class="acal-fbar" action="'.fcal_profile()['route'].'">';
    foreach ($cfg['hidden'] ?? [] as $k => $v) {
        foreach ((array) $v as $one) echo '<input type="hidden" name="' . $h($k) . (is_array($v) ? '[]' : '') . '" value="' . $h($one) . '">';
    }
    echo '<div class="acal-fbar-head"><b>Filters</b><small' . (isset($cfg['summary_id']) ? ' id="' . $h($cfg['summary_id']) . '"' : '') . '>' . $h($cfg['summary'] ?? '') . '</small>';
    if (!empty($cfg['reset'])) echo '<a class="acal-fbar-reset" href="' . $h($cfg['reset']) . '">Reset</a>';
    echo '</div><div class="acal-fgrid">';
    foreach ($cfg['controls'] as $c) {
        if ($c['t'] === 'ms') { acal_multiselect($c['name'], $c['label'], $c['options'], $c['sel'], 'All', $c['plural']); continue; }
        $id = $h($c['id']);
        $nameAttr = isset($c['name']) ? ' name="' . $h($c['name']) . '"' : '';
        echo '<div class="form-group"><label for="' . $id . '">' . $h($c['label']) . '</label>';
        if ($c['t'] === 'select') {
            echo '<select id="' . $id . '"' . $nameAttr . '>';
            foreach ($c['options'] ?? [] as $v => $text) echo '<option value="' . $h($v) . '"' . ((string) $v === (string) ($c['sel'] ?? '') ? ' selected' : '') . '>' . $h($text) . '</option>';
            echo '</select>';
        } elseif ($c['t'] === 'date') {
            echo '<input type="date" id="' . $id . '"' . $nameAttr . (isset($c['value']) ? ' value="' . $h($c['value']) . '"' : '') . (!empty($c['min']) ? ' min="' . $h($c['min']) . '"' : '') . (!empty($c['max']) ? ' max="' . $h($c['max']) . '"' : '') . '>';
        } else {
            echo '<input type="search" autocomplete="off" id="' . $id . '"' . $nameAttr . ' value="' . $h($c['value'] ?? '') . '" placeholder="' . $h($c['ph'] ?? '') . '">';
        }
        echo '</div>';
    }
    if (!$js) echo '<div class="filter-apply"><button class="btn primary" type="submit">Apply</button></div>';
    echo '</div>';
    if (!empty($cfg['chips'])) {
        echo '<nav class="fchips" aria-label="Quick area filter">';
        foreach ($cfg['chips'] as [$label, $href, $on]) echo '<a class="fchip' . ($on ? ' on' : '') . '" href="' . $h($href) . '">' . $h($label) . '</a>';
        echo '</nav>';
    }
    if (!empty($cfg['hint'])) echo '<p class="meta acal-fhint">' . $h($cfg['hint']) . '</p>';
    echo $js ? '</div>' : '</form>';
}

function acal_kpi($label, $value, $note, $tone, $icon)
{
    $icons = [
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'file' => '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h5"/>',
        'alert' => '<path d="M12 3 2.5 20h19zM12 10v5M12 18h.01"/>',
        'blank' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
    ];
    echo '<article class="adjustment-kpi ordesk-kpi-card ' . acal_h($tone) . '"><span class="kpi-icon"><svg viewBox="0 0 24 24">' . ($icons[$icon] ?? $icons['list']) . '</svg></span><div><span>' . acal_h($label) . '</span><strong>' . acal_h($value) . '</strong><small>' . acal_h($note) . '</small></div></article>';
}

function acal_rep_head($w, array $d)
{
    echo '<div class="panel-head rep-head"><div><h2>' . acal_h($d[0]) . '</h2><div class="sub" data-sub>' . acal_h($d[1]) . '</div></div><div class="cov-head-actions"><details class="gopt cov-options" data-gopt="' . acal_h($w) . '"><summary aria-label="Graph Options for ' . acal_h($d[0]) . '">Graph Options</summary><div class="gbody cov-options-body"><div data-go></div><div class="gfoot"><button class="btn sm" type="button" data-greset="' . acal_h($w) . '">Reset graph</button><button class="btn sm primary" type="button" data-gdone>Done</button></div></div></details><button class="cov-viewall" type="button" data-viewall="' . acal_h($w) . '"' . ($w === 'fun' ? ' aria-expanded="false">Show H.O and Onsite &#9662;' : '>View All &rarr;') . '</button></div></div>';
}

function acal_status_pill($status, $closedLate = 0)
{
    $labels = acal_status_labels();
    $tones = acal_status_tones();
    $html = '<span class="pill ' . acal_h($tones[$status] ?? 'gray') . '">' . acal_h($labels[$status] ?? $status) . '</span>';
    if ($status === 'CLOSED' && $closedLate) $html .= ' <span class="pill orange" title="The report was closed after the allowed days">closed late</span>';
    return $html;
}

/* ---------------------------------------------------------------- page data */
$years = acal_years($conn);
$dueDays = acal_report_due_days($conn);
$batch = null;
$batchSummary = null;
$batches = [];
$entry = null;
$filters = null;
$entryYear = 0;

if ($view === 'dashboard') {
    $filters = acal_filter_state($conn, $_GET);
    // Inventory workspaces keep their own year scope; Calendar also supports daily-only years.
    if ($view === 'dashboard' && in_array((string) ($_GET['workspace'] ?? 'calendar'), ['calendar', 'create'], true)) {
        try {
            $dailyYears = acd_years($conn);
            $filters['years'] = array_values(array_unique(array_merge($filters['years'], $dailyYears, [(int) date('Y'), (int) date('Y') + 1]))); // this and next year are always open
            rsort($filters['years']);
            $requestedYear = filter_var($_GET['year'] ?? date('Y'), FILTER_VALIDATE_INT);
            if (in_array($requestedYear, $filters['years'], true)) $filters['year'] = $requestedYear;
            elseif ($filters['years'] && !in_array($filters['year'], $filters['years'], true)) $filters['year'] = $filters['years'][0];
        } catch (Throwable $e) { error_log('ORDESK daily Calendar years unavailable.'); }
    }
}
if ($view === 'import') {
    $batchId = (int) ($_GET['batch'] ?? 0);
    if ($batchId > 0) {
        $batch = acal_get_batch($conn, $batchId);
        if ($batch) $batchSummary = json_decode((string) $batch['summary_json'], true) ?: [];
    }
    $batches = acal_rows($conn, 'SELECT id, schedule_year, original_name, status, summary_json, created_by_name, created_at, committed_at FROM '.fcal_t('import_batches').' ORDER BY id DESC LIMIT 15');
    $latestCommitted = [];
    foreach ($batches as $b) { if ($b['status'] === 'COMMITTED' && !isset($latestCommitted[$b['schedule_year']])) $latestCommitted[$b['schedule_year']] = (int) $b['id']; }
}
if ($view === 'entry') {
    $entryId = (int) ($_GET['id'] ?? 0);
    if ($entryId > 0) {
        $entry = acal_get_entry($conn, $entryId);
        if (!$entry) { acal_flash('error', 'That schedule row was not found.'); acal_redirect(['view' => 'dashboard']); }
        $entryYear = (int) $entry['schedule_year'];
    } else {
        $entryYear = (int) ($_GET['year'] ?? 0);
        if ($entryYear < 2000 || $entryYear > 2100) $entryYear = $years ? $years[0] : (int) date('Y');
    }
}

?>
<!doctype html><!-- patch-v2.687 --><html><head><meta charset="utf-8"><!-- patch-v2.689 --><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo fcal_profile()['label']; ?> Calendar | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<!-- patch-v2.703 --><!-- patch-v2.704 --><!-- patch-v2.705 --><!-- patch-v2.725 --><!-- patch-v2.737 --><!-- patch-v2.738 --><!-- patch-v2.782 --><!-- patch-v2.783-head-office-requests -->
<!-- patch-v2.804-general-audit-calendar -->
<link rel="stylesheet" href="assets/audit_calendar.css?v=2.1065">
<link rel="stylesheet" href="assets/audit_calendar_kpi_ui.css?v=2.805">
<link rel="stylesheet" href="assets/audit_field_operations.css?v=2.841">
<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.588">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.1056">
</head><body data-fcal-route="<?php echo fcal_profile()['route']; ?>" data-fcal-api="<?php echo fcal_profile()['api_route']; ?>"<?php echo fo_on() ? ' data-fcal-output="1"' : ''; ?>  data-fcal-label="<?php echo acal_h(fcal_profile()['label']); ?>" data-fcal-staff="<?php echo acal_h(fcal_profile()['staff_label']); ?>"<?php if ($view === 'mine') echo ' class="af-field-page"'; ?>>
<!-- patch-v2.777-daily-activities -->
<!-- patch-v2.778-calendar-privacy -->
<!-- patch-v2.689 -->
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
<?php $navHo = !empty($_GET['ho']); ?>
<div class="af-navbar<?= $view === 'mine' ? ' af-navbar-narrow' : '' ?>">
<?php if (af_coordinator()): ?><nav class="af-nav" aria-label="<?php echo fcal_profile()['label']; ?> workspaces"><a href="<?php echo fcal_profile()['route']; ?>?view=dashboard"<?php if ($view === 'dashboard' && !$navHo) echo ' aria-current="page"'; ?> data-live-badge="<?php echo fcal_profile()['module']; ?>">Summary Schedule</a><a href="<?php echo fcal_profile()['team_route']; ?>#staff-account-linking">Staff Account Linking</a></nav><?php endif; ?>
<nav class="af-nav" aria-label="Head Office and requests"><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=mine">My RD/Leave Requests</a><?php if (af_report_coordinator() && $canManage): ?><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=review">TC Review</a><?php endif; ?><?php if (af_coordinator() && $canManage): ?><a href="<?php echo fcal_profile()['route']; ?>?view=dashboard&amp;workspace=calendar&amp;ho=1"<?php if ($navHo) echo ' aria-current="page"'; ?>>Head Office</a><?php endif; ?></nav>
</div>
<?php if($personnelEmpty && af_coordinator()):?><div class="alert">No <?php echo fcal_profile()['key'] === 'audit' ? 'audit' : fcal_profile()['label']; ?> personnel yet. Add or import employees in <?php echo fcal_profile()['label']; ?> Directory.</div><?php endif;?>
<?php if ($success !== ''): ?><div class="alert success"><?php echo acal_h($success); ?></div><?php endif; ?>
<?php if ($error !== '' && $view !== 'import'): ?><div class="alert error"><?php echo acal_h($error); ?></div><?php endif; ?>

<?php if ($view === 'mine'): require __DIR__ . '/helpers/audit_field_view.php'; ?>
<?php elseif ($view === 'import'): ?>
<?php /* V2.867: one segment at a time. daily_batch forces Daily, batch forces Inventory. */
$seg = (string) ($_GET['seg'] ?? 'daily');
if (!in_array($seg, ['daily', 'inventory', 'settings'], true)) $seg = 'daily';
if (!empty($_GET['daily_batch'])) $seg = 'daily'; elseif (!empty($_GET['batch'])) $seg = 'inventory';
if (!$canManage) $seg = 'daily';
$segTabs = ['daily' => 'Daily activities', 'inventory' => 'Branch inventories'] + ($canManage ? ['settings' => 'Settings'] : []); // V2.964: P2P moved to Transpo Liquidation
if (!isset($segTabs[$seg])) $seg = 'daily'; ?>
<div class="hero"><div><a class="meta" href="<?php echo fcal_profile()['route']; ?>?view=dashboard">&larr; Back to Schedule</a><h1>Import Excel</h1><p>Bring daily staff activities or branch inventories into the <?php echo fcal_profile()['label']; ?> Calendar. Each import is previewed before anything is saved.</p>
    <nav class="acal-seg" aria-label="Import type"><?php foreach ($segTabs as $k => $label): ?><a href="<?php echo fcal_profile()['route']; ?>?view=import&amp;seg=<?php echo $k; ?>"<?php if ($k === $seg) echo ' aria-current="page"'; ?>><?php echo acal_h($label); ?></a><?php endforeach; ?></nav></div><span class="pill blue"><?php echo strtoupper(fcal_profile()['label']); ?></span></div>
    <?php if ($error !== ''): ?><div class="alert error" role="alert"><?php echo acal_h($error); ?></div><?php endif; ?>

    <?php if ($canManage && $seg === 'daily') { require_once __DIR__ . '/helpers/audit_calendar_daily_view.php'; acd_render_import($conn); } ?>

    <?php if ($canManage && $seg === 'settings' && acal_can_reset_import()): require_once __DIR__ . '/helpers/audit_calendar_data_delete_view.php'; acx_render_delete_data($conn); $wipe = acal_imported_data_counts($conn); ?>
    <details class="panel acal-danger"><summary><b>Clear all imported data</b> <span class="pill red">TC / ADMIN ONLY</span></summary>
    <div style="margin-top:12px">
        <div class="meta">Use this to clear the imported <?php echo fcal_profile()['label']; ?> Calendar data before importing a new workbook.</div>
        <div class="recon" style="grid-template-columns:repeat(3,minmax(0,1fr))">
            <div><label>Imported schedule rows</label><strong><?php echo number_format($wipe['imported']); ?></strong></div>
            <div><label>Staff assignment / activity / report rows</label><strong><?php echo number_format($wipe['history']); ?></strong></div>
            <div><label>Manual schedule rows</label><strong><?php echo number_format($wipe['manual']); ?></strong></div>
        </div>
        <div class="alert warn">This permanently deletes ALL schedule rows (imported and manual) together with their staff assignments, field activity, pictures, submitted staff reports, imported daily activities and old import history, so Branch Overview and Records become empty. <?php echo fcal_profile()['label']; ?> Directory, staff account links and settings are not removed. This cannot be undone.</div>
        <form method="post" class="upload import-form" onsubmit="return confirm('Delete all imported <?php echo fcal_profile()['label']; ?> Calendar data and the related staff history now? This cannot be undone.');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="delete_imported_calendar_data">
            <div class="form-group"><label>Type DELETE IMPORTED DATA to confirm</label><input name="delete_confirmation" autocomplete="off" required placeholder="DELETE IMPORTED DATA"></div>
            <button class="btn btn-danger" type="submit"<?php echo ($wipe['imported'] + $wipe['manual'] + $wipe['history']) < 1 ? ' disabled' : ''; ?>>Delete Imported <?php echo acal_h(fcal_profile()['label']); ?> Data</button>
        </form>
    </div></details>
    <?php endif; ?>

    <?php if ($canManage && $seg === 'inventory'): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Import branch inventories</h2><div class="meta">Committing merges the file into the year: rows that are missing are added and rows that already exist are overwritten. Nothing is deleted, and rows you added or edited here are kept. Undo removes what the import added and restores what it overwrote. Daily activities, Transpo and Liquidation are not read here.</div></div></div>
        <form method="post" enctype="multipart/form-data" class="upload import-form" data-busy-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="upload_import">
            <div class="form-group"><label>Schedule year (optional)</label><input type="number" name="schedule_year" min="2000" max="2100" placeholder="From the dates" value=""></div>
            <div class="form-group"><label>Calendar workbook (.xlsx)</label><input type="file" name="import_file" accept=".xlsx" required></div>
            <button class="btn btn-primary" type="submit">Read file</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($seg === 'inventory' && $batch && $batchSummary !== null): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Preview · <?php echo acal_h($batch['original_name']); ?> · <?php echo intval($batch['schedule_year']); ?></h2><div class="meta">Status: <?php echo acal_h($batch['status']); ?> · Merge: nothing is deleted; <?php echo intval($batchSummary['manual_kept'] ?? 0); ?> row(s) added by hand are kept.</div></div></div>
        <?php if (!empty($batchSummary['merge'])): ?>
        <div class="recon">
            <div><label>Will be added (new)</label><strong><?php echo number_format($batchSummary['add_n'] ?? 0); ?></strong></div>
            <div><label>Will be overwritten (changed)</label><strong><?php echo number_format($batchSummary['update_n'] ?? 0); ?></strong></div>
            <div><label>Already the same (untouched)</label><strong><?php echo number_format($batchSummary['same_n'] ?? 0); ?></strong></div>
            <div><label>Edited in the system (not overwritten)</label><strong><?php echo number_format($batchSummary['edited_skip'] ?? 0); ?></strong></div>
            <div><label>Has assigned staff or activity (kept as is)</label><strong><?php echo number_format($batchSummary['protected_n'] ?? 0); ?></strong></div>
            <div><label>In the system but not in the file (kept)</label><strong><?php echo number_format($batchSummary['missing_n'] ?? 0); ?></strong></div>
        </div>
        <?php if (!empty($batchSummary['missing_list'])): ?>
        <details class="meta" style="margin:8px 0"><summary><b>Show the <?php echo number_format($batchSummary['missing_n'] ?? 0); ?> row(s) that are in the system but not in the file</b> (they are not deleted)</summary><p><?php echo acal_h(implode('; ', $batchSummary['missing_list'])); ?><?php if (($batchSummary['missing_n'] ?? 0) > count($batchSummary['missing_list'])): ?>; and <?php echo number_format(($batchSummary['missing_n'] ?? 0) - count($batchSummary['missing_list'])); ?> more.<?php endif; ?></p></details>
        <?php endif; endif; ?>
        <div class="recon">
            <div><label>Rows in file</label><strong><?php echo number_format($batchSummary['rows'] ?? 0); ?></strong></div>
            <div><label>Sheet read</label><strong style="font-size:13px"><?php echo acal_h($batchSummary['format'] ?? '—'); ?></strong></div>
            <div><label>Closed / not open branches (kept, not counted)</label><strong><?php echo number_format($batchSummary['inactive'] ?? 0); ?></strong></div>
            <div><label>With / without inventory date</label><strong><?php echo number_format($batchSummary['with_date'] ?? 0); ?> / <?php echo number_format($batchSummary['without_date'] ?? 0); ?></strong></div>
            <div><label>Branches</label><strong><?php echo number_format($batchSummary['branches'] ?? 0); ?></strong></div>
        </div>
        <?php if (!empty($batchSummary['areas'])): ?>
        <div class="table-wrap"><table><thead><tr><th>Area</th><th class="num">Rows</th></tr></thead><tbody>
            <?php foreach ($batchSummary['areas'] as $area => $count): ?><tr><td><?php echo acal_h($area !== '' ? $area : '—'); ?></td><td class="num"><?php echo number_format($count); ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        <?php if (!empty($batchSummary['auditors'])): ?>
        <p class="meta" style="margin-top:12px"><b>Names found in Physical Inventory / Reporting:</b> <?php $bits = []; foreach ($batchSummary['auditors'] as $name => $count) $bits[] = acal_h($name) . ' (' . intval($count) . ')'; echo implode(', ', $bits); ?>. Names that are not in the list of known auditors stay as written.</p>
        <?php endif; ?>
        <?php foreach ((array) ($batchSummary['warnings'] ?? []) as $warning): ?><div class="alert warn"><?php echo acal_h($warning); ?></div><?php endforeach; ?>
        <?php if ($batch['status'] === 'PREVIEW' && $canManage): ?>
        <div class="actions">
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="commit_import"><input type="hidden" name="batch_id" value="<?php echo intval($batch['id']); ?>"><button class="btn btn-success" type="submit">Commit Import</button></form>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="discard_import"><input type="hidden" name="batch_id" value="<?php echo intval($batch['id']); ?>"><button class="btn btn-light" type="submit">Discard</button></form>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canManage && $seg === 'settings'): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Report due days</h2><div class="meta">A report is <b>Late</b> when its Closed Report Date is empty and more than this many <b>working days</b> (Saturday and Sunday do not count) have passed since the last inventory day. Audit confirmed 2 working days. Currently <b><?php echo intval($dueDays); ?></b> working day(s).</div></div></div>
        <form method="post" class="acal-due-form">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_setting">
            <div class="form-group"><label for="acalDueDays">Working days after inventory</label><input id="acalDueDays" type="number" inputmode="numeric" name="report_due_days" min="0" max="60" value="<?php echo intval($dueDays); ?>" required></div>
            <button class="btn btn-primary" type="submit">Save</button>
        </form>
    </div>
    <div class="panel">
        <div class="section-title"><div><h2><?php echo acal_h(fcal_profile()['staff_label']); ?> name aliases</h2><div class="meta">Names in the workbook are not always spelled the same. Write one line per spelling as <b>WRONG=Right</b> (for example <b>CJAY=C-Jay</b>) so the person is counted once in the filters, the Auditor Workload and the Report. The common ones are already built in. Slash, comma and &amp; split two people in one cell.</div></div></div>
        <form method="post">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_aliases">
            <div class="form-group"><label>Alias list</label><textarea name="auditor_aliases" rows="5" placeholder="NRO=Neo"><?php echo acal_h(acal_setting($conn, 'auditor_aliases', '')); ?></textarea></div>
            <div class="actions"><button class="btn btn-primary" type="submit">Save aliases</button></div>
        </form>
    </div>
    <?php endif; ?>

    <?php /* V2.857: master lists. Everyone on this page can read them; only TC or System Admin can change them. */
    if ($seg === 'settings' && ash_ready($conn)): $canEditLists = $canManage && acal_can_reset_import();
    $acmiFields = function (array $item, $ho, $lk = '') { $v = function ($k) use ($item) { return acal_h((string) ($item[$k] ?? '')); };
        return '<div class="acmi-grid"><label>' . ($ho ? 'Section' : ($lk === 'VISIT_CHECK' ? 'Checklist item' : 'Reason')) . '<input name="label" maxlength="120" required value="' . $v('label') . '"></label>'
            . ($lk === 'VISIT_CHECK' ? '<label>Description <span class="meta">(optional, small text under the name)</span><input name="department" maxlength="80" value="' . $v('department') . '"></label>' : '')
            . ($ho ?'<label>Department<input name="department" maxlength="120" required value="' . $v('department') . '"></label><label>Company<input name="company" maxlength="190" value="' . $v('company') . '"></label><label>Location <span class="meta">(optional, e.g. PMMD warehouse)</span><input name="location" maxlength="190" value="' . $v('location') . '"></label>' : '')
            . '<label>Order<input type="number" name="sort" min="0" max="100000" value="' . (int) ($item['sort'] ?? 0) . '"></label>'
            . '<label class="acmi-check"><input type="checkbox" name="active" value="1"' . (($item['active'] ?? 1) ? ' checked' : '') . '> Active (shown in forms)</label></div>'; };
    $masterLists = ['HO_SECTION' => ['Head Office sections', 'Picking a section in the Head Office form fills in its Department, Company and Location.'], 'CHANGE_REASON' => ['Reasons of change', 'Asked when a schedule date or staff is changed, or a schedule is cancelled.']];
    if (!empty(fcal_profile()['visit_lists'])) $masterLists += ['VISIT_REASON' => ['Reasons of visit', 'The choices in "Reason of visit" when adding an on-site schedule.'], 'VISIT_CHECK' => ['Checklist', 'Tick-boxes shown in the on-site schedule form. While this list is empty the checklist is hidden.']];
    foreach ($masterLists as $listKey => [$listTitle, $listNote]): $ho = $listKey === 'HO_SECTION'; $vl = strpos($listKey, 'VISIT_') === 0; ?>
    <div class="panel acmi">
        <div class="section-title"><div><h2><?php echo $listTitle; ?></h2><div class="meta"><?php echo $listNote; ?> Items are deactivated, not deleted, so old schedules and history keep their names.<?php if (!$canEditLists) echo ' Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can change this list.'; ?></div></div></div>
        <?php foreach (ash_items($conn, $listKey, false) as $item): ?>
        <details class="acmi-item"><summary><b><?php echo acal_h($item['label']); ?></b><?php if ($ho): ?> <span class="meta"><?php echo acal_h(implode(' · ', array_filter([$item['department'], $item['company'] !== '' ? $item['company'] : 'No company yet', $item['location']]))); ?></span><?php endif; ?><?php if (!$item['active']): ?> <span class="acmi-off">Inactive</span><?php endif; ?> <code><?php echo acal_h($item['code']); ?></code></summary>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_master_item"><input type="hidden" name="list_key" value="<?php echo $listKey; ?>"><input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
                <fieldset<?php if (!$canEditLists) echo ' disabled'; ?>><?php echo $acmiFields($item, $ho, $listKey); ?></fieldset>
                <?php if ($canEditLists): ?><div class="actions"><button class="btn btn-primary" type="submit">Save</button></div><?php endif; ?>
            </form>
        </details>
        <?php endforeach; ?>
        <?php if ($canEditLists): ?>
        <details class="acmi-item acmi-add"><summary><b>+ Add <?php echo $ho ? 'section' : ($listKey === 'VISIT_CHECK' ? 'checklist item' : 'reason'); ?></b></summary>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_master_item"><input type="hidden" name="list_key" value="<?php echo $listKey; ?>">
                <?php if (!$vl): ?><div class="acmi-grid"><label>Code <span class="meta">(A-Z, 0-9, _; <?php echo $ho ? '2-8' : '2-12'; ?> characters; cannot be changed later)</span><input name="code" required maxlength="<?php echo $ho ? 8 : 12; ?>" pattern="[A-Za-z][A-Za-z0-9_]{1,<?php echo $ho ? 7 : 11; ?>}" autocapitalize="characters"></label></div><?php endif; ?>
                <?php echo $acmiFields(['active' => 1, 'sort' => 999], $ho, $listKey); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Add</button></div>
            </form>
        </details>
        <?php endif; ?>
    </div>
    <?php endforeach; endif; ?>

    <?php if ($seg === 'inventory'): ?>
    <div class="panel">
        <div class="section-title"><div><h2>Import history</h2><div class="meta">Latest 15 imports. Undo restores the year's imported rows to how they were before that import (newest import of a year first).</div></div></div>
        <?php if (!$batches): ?><div class="empty">No imports yet.</div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>Year</th><th>File</th><th>Status</th><th>By</th><th>Uploaded</th><th></th></tr></thead><tbody>
        <?php foreach ($batches as $b): $tone = $b['status'] === 'COMMITTED' ? 'green' : ($b['status'] === 'PREVIEW' ? 'orange' : 'gray'); ?>
            <tr><td><?php echo intval($b['id']); ?></td><td><?php echo intval($b['schedule_year']); ?></td><td><?php echo acal_h($b['original_name']); ?></td><td><span class="pill <?php echo $tone; ?>"><?php echo acal_h($b['status']); ?></span></td><td><?php echo acal_h($b['created_by_name']); ?></td><td><?php echo acal_h($b['created_at']); ?></td>
            <td>
                <?php if ($b['status'] === 'PREVIEW'): ?><a class="btn btn-light btn-sm" href="<?php echo fcal_profile()['route']; ?>?view=import&amp;seg=inventory&amp;batch=<?php echo intval($b['id']); ?>">Open preview</a><?php endif; ?>
                <?php if ($b['status'] === 'COMMITTED' && $canManage && ($latestCommitted[$b['schedule_year']] ?? 0) === (int) $b['id']): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Undo this import? The imported rows of the year go back to how they were before.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="undo_import"><input type="hidden" name="batch_id" value="<?php echo intval($b['id']); ?>"><button class="btn btn-danger btn-sm" type="submit">Undo</button></form>
                <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php elseif ($view === 'entry'): ?>
<?php
    $sugg = acal_branch_suggestions($conn);
    $e = $entry ?: ['branch_code' => '', 'area' => '', 'company' => '', 'outlet_type' => '', 'month_no' => 0, 'inventory_date' => '', 'inventory_end_date' => '', 'inventory_type' => 'REGULAR', 'physical_by' => '', 'reporting_by' => '', 'closed_report_date' => '', 'remarks' => ''];
    $canEditThis = $canManage && (empty($e['closed_report_date']) || af_report_coordinator());
?>
<div class="hero"><div><h1><?php echo $entry ? 'Edit schedule' : 'Add schedule'; ?> · <?php echo $entryYear; ?></h1><p>One branch inventory: when, who counts, who reports, and when the report was closed.</p>
    <div class="tabs"><a class="tab" href="<?php echo fcal_profile()['route']; ?>?view=dashboard&year=<?php echo $entryYear; ?>">Back to schedule</a></div></div><span class="pill blue"><?php echo strtoupper(fcal_profile()['label']); ?></span></div>
<div class="panel">
    <?php if ($canManage && empty($entry['id'])): ?><p><a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=dashboard&amp;workspace=calendar&amp;ho=1">Add Head Office activity</a></p><?php endif; ?>
    <?php if (!$canEditThis): ?><div class="alert warn">You can view this schedule but not change it.</div><?php endif; ?>
    <form method="post" class="entry-form" data-busy-submit data-branch-map="<?php echo acal_h(json_encode($sugg['branches'], JSON_UNESCAPED_UNICODE)); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_entry"><input type="hidden" name="entry_id" value="<?php echo intval($entry['id'] ?? 0); ?>"><input type="hidden" name="year" value="<?php echo $entryYear; ?>">
        <div class="form-group"><label>Branch code</label><input name="branch_code" list="acalBranches" value="<?php echo acal_h($e['branch_code']); ?>" required maxlength="30" autocomplete="off"></div>
        <div class="form-group"><label>Store / Kiosk</label><select name="outlet_type"><?php foreach (['' => '—', 'STORE' => 'Store', 'KIOSK' => 'Kiosk', 'SM' => 'SM'] as $v => $t): ?><option value="<?php echo acal_h($v); ?>"<?php echo $e['outlet_type'] === $v ? ' selected' : ''; ?>><?php echo acal_h($t); ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Area</label><input name="area" list="acalAreas" value="<?php echo acal_h($e['area']); ?>" maxlength="40"></div>
        <div class="form-group"><label>Company</label><input name="company" list="acalCompanies" value="<?php echo acal_h($e['company']); ?>" maxlength="190"></div>
        <div class="form-group"><label>Inventory date (start)</label><input type="date" name="inventory_date" value="<?php echo acal_h($e['inventory_date']); ?>"></div>
        <div class="form-group"><label>Inventory date (end, if more than a day)</label><input type="date" name="inventory_end_date" value="<?php echo acal_h($e['inventory_end_date']); ?>"></div>
        <div class="form-group"><label>Month (when there is no date yet)</label><select name="month_no"><option value="0">—</option><?php foreach (acal_month_names() as $n => $name): ?><option value="<?php echo $n; ?>"<?php echo (int) $e['month_no'] === $n ? ' selected' : ''; ?>><?php echo acal_h(ucfirst(strtolower($name))); ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Type of inventory</label><select name="inventory_type"><?php $types = ['REGULAR INVENTORY', 'TURNOVER INVENTORY', 'SPECIAL INVENTORY']; if ($e['inventory_type'] !== '' && !in_array($e['inventory_type'], $types, true)) $types[] = $e['inventory_type']; foreach ($types as $t): ?><option<?php echo $e['inventory_type'] === $t ? ' selected' : ''; ?>><?php echo acal_h($t); ?></option><?php endforeach; ?></select></div>
        <?php $entryInstructions = $entry ? (aci_load($conn,'INVENTORY',[(int)$entry['id']])[(int)$entry['id']] ?? []) : [];
        $entryLinks = $entry ? (aper_calendar_links($conn)[(int)$entry['id']] ?? []) : [];
        $retry = $_SESSION['acal_branch_retry'] ?? null; unset($_SESSION['acal_branch_retry']);
        ?>
        <fieldset class="form-group wide" data-entry-team>
        <legend>Personnel, duties and work instructions</legend>
        <?php if($entry): ?><p>Current physical: <?=acal_h($e['physical_by'])?>; reporting: <?=acal_h($e['reporting_by'])?>. Unchanged teams and historical instructions are preserved.</p><label><input type="checkbox" name="assignment_flow" value="1" data-entry-replace> Replace team (1-3 personnel)</label>
        <?php else: ?><input type="hidden" name="assignment_flow" value="1"><?php endif; ?>
        <p data-entry-count role="status"></p>
        <?php foreach(aper_roster($conn) as $person): $eid=(int)$person['id'];
            $physical=in_array((string)$eid,array_map('strval',$entryLinks['physical']??[]),true);$reporting=in_array((string)$eid,array_map('strval',$entryLinks['reporting']??[]),true);
            $selected=$retry ? in_array((string)$eid,(array)($retry['staff_ids']??[]),true) : ($physical||$reporting);
            $duty=$retry['duties'][$eid]??($physical?($reporting?'both':'physical'):'reporting');
            $instruction=$retry['instructions'][$eid]??($entryInstructions[$eid]['remarks']??''); ?>
            <div class="acal-entry-person"><label><input type="checkbox" name="staff_ids[]" value="<?=$eid?>" data-entry-person <?=$selected?'checked':''?>> <?=acal_h($person['full_name'].' ('.$person['employee_code'].')')?></label>
            <div data-entry-fields><label>Duty for <?=acal_h($person['full_name'])?><select name="duties[<?=$eid?>]"><?php foreach(['both'=>'Inventory and Reporting','physical'=>'Inventory','reporting'=>'Reporting'] as $key=>$label): ?><option value="<?=$key?>" <?=$key===$duty?'selected':''?>><?=$label?></option><?php endforeach; ?></select></label>
            <label>Work instructions for <?=acal_h($person['full_name'])?> (optional)<textarea name="instructions[<?=$eid?>]" maxlength="4000" rows="3"><?=acal_h($instruction)?></textarea></label></div></div>
        <?php endforeach; ?></fieldset>
        <div class="form-group"><label>Closed report date</label><input type="date" name="closed_report_date" value="<?php echo acal_h($e['closed_report_date']); ?>"<?php echo af_report_coordinator() ? '' : ' readonly'; ?>></div>
        <div class="form-group wide"><label><?php echo fcal_profile()['label']; ?> TC remarks</label><textarea name="remarks" rows="3" maxlength="500"><?php echo acal_h($e['remarks']); ?></textarea></div>
        <datalist id="acalBranches"><?php foreach ($sugg['branches'] as $code => $meta): ?><option value="<?php echo acal_h($code); ?>"><?php echo acal_h($meta['company']); ?></option><?php endforeach; ?></datalist>
        <datalist id="acalAreas"><?php foreach (array_keys($sugg['areas']) as $a): ?><option value="<?php echo acal_h($a); ?>"></option><?php endforeach; ?></datalist>
        <datalist id="acalCompanies"><?php foreach (array_keys($sugg['companies']) as $c): ?><option value="<?php echo acal_h($c); ?>"></option><?php endforeach; ?></datalist>
        <?php $changeReasons = ash_ready($conn) ? array_column(ash_items($conn, 'CHANGE_REASON'), 'label', 'code') : [];
        $reasonFields = function ($required, $suffix) use ($changeReasons) { ?>
            <div class="form-group"><label for="chgReason<?php echo $suffix; ?>">Reason of change<?php echo $required ? '' : ' (required when the date or team changes)'; ?></label><select id="chgReason<?php echo $suffix; ?>" name="change_reason"<?php echo $required ? ' required' : ''; ?>><option value="">Choose reason</option><?php foreach ($changeReasons as $code => $label): ?><option value="<?php echo acal_h($code); ?>"><?php echo acal_h($label); ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label for="chgRemarks<?php echo $suffix; ?>">Reason remarks (required for Other)</label><input id="chgRemarks<?php echo $suffix; ?>" name="change_remarks" maxlength="255"></div>
        <?php }; ?>
        <?php if ($entry) $reasonFields(false, 'Edit'); ?>

        <input type="hidden" name="assignment_complete" value="1">
        <?php if ($canEditThis): ?><div class="actions wide"><button class="btn btn-primary" type="submit">Save</button><a class="btn btn-light" href="<?php echo fcal_profile()['route']; ?>?view=dashboard&year=<?php echo $entryYear; ?>">Cancel</a></div><?php endif; ?>
    </form>
    <?php if ($entry && $canManage): ?>
    <form method="post" class="acal-delete-form" style="margin-top:14px"><?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_entry"><input type="hidden" name="entry_id" value="<?php echo intval($entry['id']); ?>"><input type="hidden" name="year" value="<?php echo $entryYear; ?>"><?php $reasonFields(true, 'Delete'); ?><button class="btn btn-danger btn-sm" type="submit">Delete this row</button></form>
    <?php endif; ?>
    <?php if ($entry && af_coordinator()): $hist = ash_view($conn, 'INVENTORY', (int) $entry['id']); $histEvents = ['CREATE' => 'Created', 'EDIT' => 'Edited', 'CANCEL' => 'Cancelled']; ?>
    <details class="acal-hist" open><summary>History</summary><div class="acal-hist-body">
        <?php if ($hist['notice']): ?><p class="note"><?php echo acal_h($hist['notice']); ?></p>
        <?php elseif (!$hist['rows']): ?><p class="note">No changes recorded yet.</p>
        <?php else: ?><ol class="acal-hist-list"><?php foreach (array_reverse($hist['rows']) as $h): $isNew = $h['event'] === 'CREATE'; ?>
            <li><p class="acal-hist-head"><strong><?php echo acal_h($histEvents[$h['event']] ?? $h['event']); ?></strong> <span><?php echo acal_h($h['created_at'] . ' · ' . ($h['actor_name'] === $h['effective_name'] ? $h['actor_name'] : $h['actor_name'] . ' for ' . $h['effective_name'])); ?></span></p>
            <?php if ($h['event'] === 'EDIT'): foreach (['Date' => 'date', 'Staff' => 'employee', 'Place' => 'place'] as $lbl => $k): if ((string) $h[$k . '_old'] !== (string) $h[$k . '_new']): ?>
                <p><?php echo acal_h($lbl . ': ' . ($h[$k . '_old'] ?: '—') . ' → ' . ($h[$k . '_new'] ?: '—')); ?></p>
            <?php endif; endforeach; else: ?>
                <p><?php echo acal_h(implode(' · ', array_filter([$h[$isNew ? 'date_new' : 'date_old'], $h[$isNew ? 'employee_new' : 'employee_old'], $h[$isNew ? 'place_new' : 'place_old']]))); ?></p>
            <?php endif; ?>
            <?php if ($h['reason_label']): ?><p><?php echo acal_h('Reason: ' . $h['reason_label'] . ($h['reason_remarks'] ? ' — ' . $h['reason_remarks'] : '')); ?></p><?php endif; ?></li>
        <?php endforeach; ?></ol><?php endif; ?>
        <p class="note">Newest first. Changes made before history was turned on are not listed.</p>
    </div></details>
    <?php endif; ?>
</div>

<?php else: /* dashboard */
    $f = $filters;
    $workspace = (string) ($_GET['workspace'] ?? 'calendar');
    // Calendar / Audit Overview / Create have no filter bar: ignore stale filter params (year + auditors stay).
    if (in_array($workspace, ['calendar', 'schedule', 'create'], true)) { $f['q'] = ''; foreach (['quarters', 'months', 'areas', 'companies', 'types', 'statuses'] as $k) $f[$k] = []; }
    $recordsAllYears = in_array($workspace, ['records', 'branches'], true) && (string) ($_GET['year'] ?? 'all') === 'all';
    $allRows = [];
    foreach ($recordsAllYears ? $f['years'] : [$f['year']] as $year) $allRows = array_merge($allRows, acal_load_rows($conn, $year));
    $closedList = acal_closed_branches($allRows); // V2.1038: Closed branches (card, list, Branch Overview tag)
    $options = acal_filter_options($allRows,$conn);
    $f['auditors']=array_values(array_intersect($f['auditors'],array_map('strval',array_keys($options['auditors']))));
    $rows = acal_apply_filters($allRows, $f);
    // V2.794: coverage targets come from the schedule roster; status/search filters narrow lists, not the target. An auditor filter has no per-auditor target, so coverage is Unavailable and the old filtered cards stay.
    $fCover = $f;
    if ($f['auditors']) $coverRoster = ['available' => false, 'reason' => 'Targets are not assigned per auditor, so coverage is unavailable while an auditor filter is applied'];
    else { $fCover['statuses'] = []; $fCover['q'] = ''; $coverRoster = acal_tc_roster($allRows, $f); }
    $tcSummary = acal_tc_summary(acal_kpi_rows($allRows, $fCover), null, $coverRoster);
    $kpis = acal_kpis($rows, null, null, $tcSummary);
    $workspaceItems = ['calendar' => 'Calendar', 'schedule' => fcal_profile()['label'] . ' Overview', 'branches' => 'Branch Overview', 'records' => 'Records', 'report' => 'Dashboard'];
    $workspace = (string) ($_GET['workspace'] ?? 'calendar');
    if ($workspace === 'coverage') $workspace = 'report';
    // V2.863: Transpo Liquidation = raw TC or System Admin only (not the MANAGER alias); others get 403, no silent redirect.
    // V2.964: managers open it too (P2P rates read-only); Releases + Download report stay raw TC / System Admin inside audit_transpo_view.php.
    if ($canManage && fcal_profile()['transpo']) $workspaceItems['transpo'] = 'Transpo Liquidation';
    elseif ($workspace === 'transpo') ordesk_forbidden('Only '.fcal_profile()['label'].' managers can open Transpo Liquidation.');
    // V2.830 Schedule Creation: Calendar data and JS, with the assignment form shown inline.
    $createPage = $workspace === 'create' && $canManage;
    if (!isset($workspaceItems[$workspace])) $workspace = 'calendar';
    // V2.795 Branch Overview: own scope = Group + year + period only; Records link filters (area/company/type/status/auditor/search) are not inherited, search only narrows rows.
    $bo = null;
    if ($workspace === 'branches') {
        $boGroup = ['sw' => 'SW', 'ocampos' => 'OCAMPOS'][is_string($_GET['group'] ?? null) ? strtolower($_GET['group']) : ''] ?? '';
        $boKpi = in_array($_GET['kpi'] ?? null, ['visited', 'remaining', 'repeat', 'closed'], true) ? $_GET['kpi'] : '';
        $fBo = $f;
        foreach (['areas', 'types', 'statuses', 'auditors'] as $boKey) $fBo[$boKey] = [];
        $fBo['q'] = '';
        // Date From/To replaces Quarter/Month here: touched months feed the roster, dated rows are then trimmed to the exact range.
        $boRange = ['from' => '', 'to' => '', 'min' => $recordsAllYears ? '' : $f['year'] . '-01-01', 'max' => $recordsAllYears ? '' : $f['year'] . '-12-31', 'note' => ''];
        $fBo['quarters'] = []; $fBo['months'] = [];
        $boDates = [];
        if (!$recordsAllYears) {
            foreach (['from', 'to'] as $k) {
                $raw = is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
                if ($raw === '') { $boDates[$k] = $boRange['min'] === '' ? '' : ($k === 'from' ? $boRange['min'] : $boRange['max']); continue; }
                $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                $boDates[$k] = ($dt && $dt->format('Y-m-d') === $raw) ? $raw : null;
            }
            $bad = in_array(null, $boDates, true) || $boDates['from'] < $boRange['min'] || $boDates['to'] > $boRange['max'] || $boDates['from'] > $boDates['to'];
            if ($bad) { $boRange['note'] = 'Date range ignored: use valid dates inside ' . $f['year'] . ', with From on or before To.'; $boDates = []; }
            elseif (($_GET['from'] ?? '') !== '' || ($_GET['to'] ?? '') !== '') {
                $boRange['from'] = is_string($_GET['from'] ?? null) ? $_GET['from'] : ''; $boRange['to'] = is_string($_GET['to'] ?? null) ? $_GET['to'] : '';
                $fBo['months'] = range((int) substr($boDates['from'], 5, 2), (int) substr($boDates['to'], 5, 2));
            } else $boDates = [];
        }
        $boRows = acal_kpi_rows($allRows, $fBo);
        if ($boDates) $boRows = array_values(array_filter($boRows, function ($r) use ($boDates) { $d = $r['inventory_date'] ?? null; return $d === null || ($d >= $boDates['from'] && $d <= $boDates['to']); }));
        $boSummary = acal_tc_summary($boRows, null, acal_tc_roster($allRows, $fBo));
        $bo = acal_branch_overview($boSummary, $boGroup, $boKpi, $f['q'], $_GET['page'] ?? 1, $closedList);
        $boQuery = array_filter(['workspace' => 'branches', 'year' => $recordsAllYears ? 'all' : $f['year'], 'group' => strtolower($boGroup), 'companies' => $f['companies'], 'from' => $boRange['from'], 'to' => $boRange['to'], 'q' => $f['q']], function ($v) { return $v !== [] && $v !== ''; });
        $boUrl = function ($kpi = '', $page = 1) use ($boQuery) {
            $q = $boQuery;
            if ($kpi !== '') $q['kpi'] = $kpi;
            if ($page > 1) $q['page'] = $page;
            return ''.fcal_profile()['route'].'?' . http_build_query($q);
        };
    }
    $progress = acal_progress($rows);
    $progressTotal = array_sum($progress);
    $scopeLabel = $recordsAllYears ? 'All years' : ($f['quarters'] ? implode(' + ', array_map(function ($q) { return 'Q' . $q; }, $f['quarters'])) . ' ' . $f['year'] : ($f['months'] ? implode(' + ', array_map(function ($m) { return ucfirst(strtolower(acal_month_names()[$m])); }, $f['months'])) . ' ' . $f['year'] : (string) $f['year']));
    $queryBase = array_filter(['view' => 'dashboard', 'year' => $f['year'], 'quarters' => $f['quarters'], 'months' => $f['months'], 'areas' => $f['areas'], 'companies' => $f['companies'], 'types' => $f['types'], 'statuses' => $f['statuses'], 'auditors' => $f['auditors'], 'q' => $f['q']], function ($v) { return $v !== [] && $v !== ''; });
    if ($recordsAllYears) $queryBase['year'] = 'all';
    if ($workspace === 'schedule') {
        foreach (['staff', 'sort', 'undated'] as $key) if (isset($_GET[$key]) && is_scalar($_GET[$key])) $queryBase[$key] = (string) $_GET[$key];
    }
    // Audit Overview: attendance per linked audit staff (Mon-Sat). Default range = 1st of this month..today, max 366 days.
    $ao = null;
    if ($workspace === 'schedule') {
        $aoDate = function ($k) { $raw = is_string($_GET[$k] ?? null) ? $_GET[$k] : ''; $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw); return ($dt && $dt->format('Y-m-d') === $raw) ? $dt : null; };
        $aoFrom = $aoDate('from'); $aoTo = $aoDate('to');
        $ao = ['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'days' => 0, 'rows' => [], 'unlinked' => 0, 'notice' => '', 'error' => ''];
        if (isset($_GET['from']) || isset($_GET['to'])) {
            if ($aoFrom && $aoTo && $aoFrom <= $aoTo && $aoFrom->diff($aoTo)->days < 366) { $ao['from'] = $aoFrom->format('Y-m-d'); $ao['to'] = $aoTo->format('Y-m-d'); }
            else $ao['error'] = 'Date range ignored: use valid From and To dates, From on or before To, within 366 days.';
        }
        if (!(ordesk_is_admin() || adir_can_manage())) $ao['notice'] = 'Audit Overview is available to the '.fcal_profile()['label'].' Coordinator only.';
        else try {
            if (!(acd_ready($conn) && acx_ready($conn))) $ao['notice'] = acd_notice();
            else {
                $att = ask_attendance(acx_rows($conn, $ao['from'], date('Y-m-d', strtotime($ao['to'] . ' +1 day'))), $ao['from'], $ao['to']);
                $aoRole = [];
                foreach (aper_query($conn, 'SELECT l.employee_id,u.role FROM '.adir_t('links').' l JOIN users u ON u.id=l.user_id') as $l) $aoRole[(string) $l['employee_id']] = strtoupper((string) $l['role']);
                foreach (aper_roster($conn) as $p) {
                    $id = (string) $p['id'];
                    if (!isset($aoRole[$id])) continue; // no linked account: hidden
                    $ao['rows'][] = ['id' => $id, 'name' => (string) $p['full_name'], 'code' => (string) ($p['employee_code'] ?? '')] + ($att['by'][$id] ?? ['present' => 0, 'leave' => 0, 'absent' => 0]);
                }
                $ao['days'] = $att['days']; $ao['unlinked'] = $att['unlinked'];
            }
        } catch (Throwable $e) {
            error_log('audit overview: ' . $e->getMessage());
            $ao['rows'] = [];
            $ao['notice'] = 'Attendance could not be loaded. Retry or contact your '.fcal_profile()['label'].' Coordinator.';
        }
    }
    $monthLabels = array_map(function ($m) { return substr(acal_month_names()[$m], 0, 3); }, $f['months']);
    $filterLabel = function ($values, $empty = 'All') { return $values ? implode(' + ', $values) : $empty; };
    $hasData = (bool) $years || in_array($workspace, ['schedule', 'records', 'branches'], true);
    $labels = acal_status_labels();
    ?>
<!-- patch-v2.739 --><!-- patch-v2.741 --><!-- patch-v2.742 --><!-- patch-v2.743 --><!-- patch-v2.744 --><!-- patch-v2.745 --><!-- patch-v2.746 --><!-- patch-v2.747 --><!-- patch-v2.748 --><!-- patch-v2.749 --><!-- patch-v2.750 --><!-- patch-v2.752 -->
<div class="mk" id="acalMk">
<?php if ($workspace === 'transpo'): require __DIR__ . '/helpers/audit_transpo_view.php'; /* V2.863: own page, skips hero, year filter, KPI, coverage and content */ else: ?>
<?php if ($createPage): ?>
<header class="acal-create-head">
    <a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=dashboard&amp;workspace=calendar&amp;year=<?php echo intval($f['year']); ?>">&larr; Back to Calendar</a>
    <div><h1>Schedule Creation</h1><p>Create Head Office or On-site schedules for <?php echo acal_h(fcal_profile()['label']); ?> personnel.</p></div>
</header>
<?php else: ?>
<header class="hero big" data-year-switch="<?php echo acal_h(json_encode(['kind' => 'single', 'single' => true, 'years' => array_values(array_map('intval', $f['years'] ?: [$f['year']])), 'selected' => [intval($f['year'])]])); ?>">
    <div style="display:flex;flex-direction:column;justify-content:space-between;gap:14px">
        <div><h1><?php echo in_array($workspace, ['calendar', 'schedule', 'branches'], true) ? 'Summary Schedule' : ''.fcal_profile()['label'].' Calendar'; ?></h1><p>Who counts which branch, and which reports are still open.</p></div>
        <div class="row">
            <?php if ($canManage): ?><a class="btn primary" href="<?php echo fcal_profile()['route']; ?>?<?php echo acal_h(http_build_query(['view' => 'dashboard', 'workspace' => 'create', 'year' => intval($f['year'])])); ?>" data-acal-add>+ Add schedule</a><a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=import">Import Excel</a><?php endif; ?>
            <?php if (af_coordinator()): $calExport = $queryBase; unset($calExport['view'], $calExport['staff']); ?><a class="btn" href="<?php echo fcal_profile()['route']; ?>?<?php echo acal_h(http_build_query(array_merge($calExport, ['action' => 'export_xlsx', 'workspace' => 'calendar']))); ?>" download>Export Excel</a><?php endif; ?>
        </div>
    </div>
    <div class="qprog"><b><?php echo acal_h(strtoupper($scopeLabel)); ?> PROGRESS</b>
        <?php $segColors = ['CLOSED' => '#1f9d63', 'REPORTING' => '#7c4dff', 'LATE' => '#e5484d', 'PLANNED' => '#2f6fe0', 'OPEN' => '#e3ebf7']; $segDots = ['CLOSED' => '#1f9d63', 'REPORTING' => '#7c4dff', 'LATE' => '#e5484d', 'PLANNED' => '#2f6fe0', 'OPEN' => '#b8c6dc']; $segNames = ['CLOSED' => 'Closed', 'REPORTING' => 'Reporting', 'LATE' => 'Late', 'PLANNED' => 'Planned', 'OPEN' => 'Not yet scheduled']; ?>
        <div class="qbar" role="img" aria-label="<?php echo acal_h('Closed ' . $progress['CLOSED'] . ', Reporting ' . $progress['REPORTING'] . ', Late ' . $progress['LATE'] . ', Planned ' . $progress['PLANNED'] . ', Not yet scheduled ' . $progress['OPEN']); ?>"><?php foreach ($progress as $key => $count): if ($count > 0 && $progressTotal > 0): ?><i style="width:<?php echo round(100 * $count / $progressTotal, 2); ?>%;background:<?php echo $segColors[$key]; ?>"></i><?php endif; endforeach; ?></div>
        <div class="qleg"><?php foreach ($segNames as $key => $name): ?><span style="--c:<?php echo $segDots[$key]; ?>"><?php echo acal_h($name); ?> <?php echo intval($progress[$key]); ?></span><?php endforeach; ?></div>
    </div>
</header>
<?php /* V2.765: context banner when the calendar is opened for one staff from Audit Overview */
$focusStaff = null;
if ($workspace === 'calendar' && count($f['auditors']) === 1) foreach (aper_roster($conn) as $person) if ((string) $person['id'] === (string) $f['auditors'][0]) $focusStaff = $person;
if ($focusStaff): $focusBack = ''.fcal_profile()['route'].'?' . http_build_query(array_merge(array_diff_key($queryBase, ['auditors' => 1]), ['workspace' => 'schedule'])); ?>
<section class="acal-focus" aria-label="Staff calendar">
    <span class="acal-focus-av" aria-hidden="true"><?php echo acal_h(strtoupper(substr(trim((string) $focusStaff['full_name']), 0, 1))); ?></span>
    <div class="acal-focus-text"><strong><?php echo acal_h($focusStaff['full_name']); ?></strong><span>Showing this staff's schedule only. Click a date to deploy them; they are added to Physical and Reporting, and you can add teammates.</span></div>
    <a class="btn acal-focus-back" href="<?php echo acal_h($focusBack); ?>">&larr; All staff</a>
</section>
<?php endif; ?>
<?php endif; /* createPage header */ ?>

<?php if (!$hasData && $workspace !== 'calendar'):
    // V2.869 daily rows without the branch inventory import: say so instead of "No schedule yet." (counts for coordinators only)
    $emptyDaily = null; $emptyCoord = false;
    try {
        $emptyCoord = $canManage && (ordesk_is_admin() || adir_can_manage());
        if ($emptyCoord) {
            if (acd_ready($conn) && acx_ready($conn)) { $t = ask_daily_totals(acx_rows($conn, '2000-01-01', '2101-01-01')); $emptyDaily = $t['n'] > 0 ? $t : null; }
        } elseif (acd_has_rows($conn)) { $emptyDaily = true; }
    } catch (Throwable $e) { $emptyDaily = null; }
?>
<?php if ($emptyCoord && is_array($emptyDaily)): ?>
<div class="panel"><div class="empty">Daily activities loaded (<?php echo intval($emptyDaily['n']); ?> activities, <?php echo intval($emptyDaily['m']); ?> staff). Branch inventory schedule not imported yet.<div class="row" style="margin-top:12px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap"><a class="btn primary" href="<?php echo fcal_profile()['route']; ?>?view=import&amp;seg=inventory">Import branch inventory</a><a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=dashboard&amp;workspace=calendar">View Summary Schedule</a></div></div></div>
<?php elseif (!$emptyCoord && $emptyDaily === true): ?>
<div class="panel"><div class="empty">Schedule not imported yet. Please contact the <?php echo acal_h(fcal_profile()['label']); ?> team.</div></div>
<?php else: ?>
<div class="panel"><div class="empty">No schedule yet.<?php if ($canManage): ?> <a href="<?php echo fcal_profile()['route']; ?>?view=import">Import your calendar Excel</a> or <a href="<?php echo fcal_profile()['route']; ?>?view=entry">add a schedule</a> to start.<?php endif; ?></div></div>
<?php endif; ?>
<?php else: ?>


<?php if ($workspace === 'records' && !$createPage): /* V2.904: Calendar and Audit Overview have no filter bar */
    $fbMonths = [];
    for ($m = 1; $m <= 12; $m++) $fbMonths[$m] = ucfirst(strtolower(acal_month_names()[$m]));
    $fbStaff = array_map(function ($id) use ($options) { return $options['auditors'][$id] ?? $id; }, $f['auditors']);
    $allQ = $queryBase; unset($allQ['areas']);
    $fbChips = [['All', ''.fcal_profile()['route'].'?' . http_build_query(array_merge($allQ, ['workspace' => $workspace])), !$f['areas']]];
    foreach ($options['areas'] as $areaName) $fbChips[] = [$areaName, ''.fcal_profile()['route'].'?' . http_build_query(array_merge($allQ, ['workspace' => $workspace, 'areas' => [$areaName]])), in_array($areaName, $f['areas'], true)];
    $fbYears = [];
    if ($workspace === 'records') $fbYears['all'] = 'All years';
    foreach ($f['years'] ?: [$f['year']] as $y) $fbYears[(int) $y] = (int) $y;
    $fbHidden = ['view' => 'dashboard', 'workspace' => $workspace];
    acal_filter_bar([
        'hidden' => $fbHidden,
        'summary' => ($recordsAllYears ? 'All years' : (string) intval($f['year'])) . ' · ' . ($f['quarters'] ? implode(' + ', array_map(function ($q) { return 'Q' . $q; }, $f['quarters'])) : $filterLabel($monthLabels, 'All months')) . ' · ' . $filterLabel($f['areas'], 'All areas') . ' · ' . $filterLabel($fbStaff, 'All staff') . ' · ' . count($rows) . ' inventory slots',
        'reset' => ''.fcal_profile()['route'].'?view=dashboard&year=' . ($workspace === 'records' ? 'all' : intval($f['year'])) . '&workspace=' . $workspace,
        'chips' => $fbChips,
        'hint' => ($workspace === 'calendar' ? 'Area, company, type and status apply to inventories only. ' : '') . 'Late = report not closed ' . intval($dueDays) . ' working days (Monday to Friday) after the last inventory day. Staff matches Physical Inventory or Reporting.',
        'controls' => [
            ['t' => 'search', 'id' => 'acalSearch', 'name' => 'q', 'label' => 'Search', 'value' => $f['q'], 'ph' => 'Branch, company, remarks'],
            ['t' => 'select', 'id' => 'acalYear', 'name' => 'year', 'label' => 'Year', 'options' => $fbYears, 'sel' => $recordsAllYears ? 'all' : (int) $f['year']],
            ['t' => 'ms', 'name' => 'quarters', 'label' => 'Quarter', 'options' => [1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4'], 'sel' => $f['quarters'], 'plural' => 'Quarters'],
            ['t' => 'ms', 'name' => 'months', 'label' => 'Month', 'options' => $fbMonths, 'sel' => $f['months'], 'plural' => 'Months'],
            $options['auditors'] ? ['t' => 'ms', 'name' => 'auditors', 'label' => 'Staff', 'options' => $options['auditors'], 'sel' => $f['auditors'], 'plural' => 'Staff']
                : ['t' => 'select', 'id' => 'acalNoStaff', 'label' => 'Staff', 'options' => ['' => 'No staff in the '.fcal_profile()['label'].' Directory yet']],
            ['t' => 'ms', 'name' => 'statuses', 'label' => 'Status', 'options' => $labels, 'sel' => $f['statuses'], 'plural' => 'Statuses'],
            ['t' => 'ms', 'name' => 'areas', 'label' => 'Area', 'options' => $options['areas'], 'sel' => $f['areas'], 'plural' => 'Areas'],
            ['t' => 'ms', 'name' => 'companies', 'label' => 'Company', 'options' => $options['companies'], 'sel' => $f['companies'], 'plural' => 'Companies'],
            ['t' => 'ms', 'name' => 'types', 'label' => 'Type', 'options' => ['REGULAR' => 'Regular', 'SPECIAL' => 'T.O / Special', 'CLOSED' => 'Closed branch', 'OTHER' => 'Other'], 'sel' => $f['types'], 'plural' => 'Types'],
        ],
    ]);
?>
<?php endif; /* filters */ ?>
<?php if (in_array($workspace, ['calendar', 'schedule', 'branches'], true) && !$createPage): /* V2.904: Audit Overview and Branch Overview are tabs of Summary Schedule */ $wsTabBase = array_diff_key($queryBase, ['staff' => 1, 'sort' => 1, 'undated' => 1, 'auditors' => 1]); ?>
<nav class="acal-ws-tabs" aria-label="Summary Schedule sections">
    <a href="<?php echo acal_h(''.fcal_profile()['route'].'?' . http_build_query(array_merge($wsTabBase, ['workspace' => 'calendar']))); ?>"<?php echo $workspace === 'calendar' ? ' aria-current="page"' : ''; ?>>Calendar</a>
    <a href="<?php echo acal_h(''.fcal_profile()['route'].'?' . http_build_query(array_merge($wsTabBase, ['workspace' => 'schedule']))); ?>" data-live-badge="<?php echo fcal_profile()['notif_prefix']; ?>_REVIEW"<?php echo $workspace === 'schedule' ? ' aria-current="page"' : ''; ?>><?php echo acal_h(fcal_profile()['label']); ?> Overview</a>
    <a href="<?php echo acal_h(''.fcal_profile()['route'].'?' . http_build_query(array_merge($wsTabBase, ['workspace' => 'branches', 'year' => 'all']))); ?>"<?php echo $workspace === 'branches' ? ' aria-current="page"' : ''; ?>>Branch Overview</a>
</nav>
<?php endif; ?>

<div id="acalDashboardContent" data-workspace="<?php echo acal_h($workspace); ?>">
<?php if ($workspace === 'calendar'): ?>
<?php
    $calPayload = acal_calendar_payload($conn, $rows, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'), true);
    $branchNames = acal_calendar_branch_names($conn);
    foreach(acal_branch_suggestions($conn)['branches'] as $code=>$meta) {
        if(!isset($calPayload['branches'][$code]))$calPayload['branches'][$code]=['co'=>$meta['company'],'a'=>$meta['area'],'t'=>''];
        $calPayload['branches'][$code]['name']=$branchNames[abc_normalize_branch_code($code)]??($code==='PMBBD-WH'?'PMBBD Warehouse':'');
        $calPayload['branches'][$code]['g']=$meta['group']??'';
        if(!empty($meta['hidden']))$calPayload['branches'][$code]['x']=1;
    }
    $calPayload['activities'] = [];
    $calPayload['dailyNotice'] = '';
    try {
        if (acd_ready($conn)) {
            $dailyMonths = acal_effective_months($f);
            if (!($f['months'] && $f['quarters'] && !$dailyMonths)) $calPayload['activities'] = acd_calendar_rows($conn, $f['year'], $dailyMonths, $f['auditors'], $f['q']);
            // Branch code per daily row (first code in the text wins, same as the KPI On-site bucket); JS shows it only in a one-staff view.
            $placeMatch = ask_branch_matcher(array_map(function ($c) { return ['b' => $c]; }, array_keys($calPayload['branches'])));
            foreach ($calPayload['activities'] as &$act) $act['b'] = (ask_match_branch($act['text'] ?? '', $placeMatch)['b'] ?? '');
            unset($act);
        } else $calPayload['dailyNotice'] = acd_notice();
    } catch (Throwable $e) {
        error_log('ORDESK daily Calendar load failed.');
        $calPayload['dailyNotice'] = 'Daily activities could not be loaded. Retry or contact your '.fcal_profile()['label'].' Coordinator.';
    }
    $calPayload['canReportManage'] = $canManage && af_report_coordinator();
    $calPayload['canDataDelete'] = $canManage && acal_can_reset_import();
    $calPayload['canVisitChange'] = $canManage && acn_can_visit_change();
    $calPayload['csrf'] = csrf_field();
    $calPayload['canHeadOffice'] = $canManage && af_coordinator();
    $calPayload['hoError'] = !empty($_GET['ho']) ? $error : '';
    $calPayload['hoRetry'] = $_SESSION['acal_ho_retry'] ?? null;
    unset($_SESSION['acal_ho_retry']);
    $calPayload['correctionRetry'] = $_SESSION['acal_correction_retry'] ?? null;
    unset($_SESSION['acal_correction_retry']);
    $calPayload['branchRetry'] = $_SESSION['acal_branch_retry'] ?? null;
    unset($_SESSION['acal_branch_retry']);
    $calPayload['hoKey'] = bin2hex(random_bytes(32));
    $calPayload['links'] = ['import' => ''.fcal_profile()['route'].'?view=import', 'create' => ''.fcal_profile()['route'].'?view=dashboard&workspace=create&year=' . intval($f['year'])];
    $calPayload['monthStart'] = (int) ($_GET['m'] ?? 0);
    $calPayload['years'] = array_values(array_map('intval', $f['years'])); // year steps of the month arrows
    $calPayload['open'] = ['edit' => (int) ($_GET['edit'] ?? 0), 'add' => !empty($_GET['add']) ? 1 : 0, 'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : '', 'ho' => !empty($_GET['ho']) ? 1 : 0];
    $calPayload['hoDepartments'] = aci_departments();
    $calPayload['hoSectionInfo'] = aci_section_info();
    $calPayload['hoReasons'] = aci_reasons();
    $calPayload['visitReasons'] = fcal_visit_options($conn)['reasons'];
    $calPayload['visitChecks'] = fcal_visit_options($conn)['checks'];
    $calPayload['canAddCheck'] = !empty(fcal_profile()['visit_lists']) && $canManage && acal_can_reset_import() && ash_ready($conn);
    $calPayload['changeReasons'] = ash_ready($conn) ? array_column(ash_items($conn, 'CHANGE_REASON'), 'label', 'code') : [];
    $calPayload['createPage'] = $createPage;
    $labelColors = acal_label_colors($conn);
    $calPayload['labelColors'] = $labelColors;
    $calPayload['focus'] = (string) ($focusStaff['full_name'] ?? ''); // V2.855: one-staff view hides teammates
    $calJson = json_encode($calPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!-- patch-v2.785-calendar-edit --><!-- patch-v2.784-calendar-actions --><!-- patch-v2.779 --><section id="acalCal" data-year="<?php echo intval($f['year']); ?>"<?php echo $createPage ? ' hidden' : ''; ?>>
    <div class="cal-layout">
        <div class="panel">
            <div class="toolbar">
                <div class="row"><button class="btn sm" type="button" id="prevBtn" aria-label="Previous">‹</button><h2 id="calTitle"></h2><button class="btn sm" type="button" id="nextBtn" aria-label="Next">›</button><button class="btn sm" type="button" id="todayBtn">Today</button></div>
                <div class="seg" id="viewSeg" role="group" aria-label="Calendar view"><button type="button" class="on" data-view="month" aria-pressed="true">Month</button><button type="button" data-view="week" aria-pressed="false">Week</button><button type="button" data-view="agenda" aria-pressed="false">Agenda</button><button type="button" data-view="year" aria-pressed="false">Year</button></div>
            </div>
            <div class="legend acal-label-legend"><b>Daily activity:</b><?php foreach (acal_label_names() as $key => $name): ?><span class="acal-label-dot" style="--c:<?php echo acal_h($labelColors[$key]); ?>"><?php echo acal_h($name); ?></span><?php endforeach; ?>
            <?php if ($canManage && acal_can_reset_import()): ?>
            <details class="acal-label-colors"><summary class="btn sm">Label colors <span aria-hidden="true">▾</span></summary>
                <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_label_colors"><input type="hidden" name="year" value="<?php echo intval($f['year']); ?>">
                    <?php foreach (acal_label_names() as $key => $name): ?><label><input type="color" name="color[<?php echo acal_h($key); ?>]" value="<?php echo acal_h($labelColors[$key]); ?>"> <?php echo acal_h($name); ?></label><?php endforeach; ?>
                    <button class="btn primary sm" type="submit">Save colors</button>
                </form>
            </details>
            <?php endif; ?>
            </div>
            <div id="calBody"></div>
        </div>
        <aside class="rail">
            <div class="panel" id="dayPanel" aria-live="polite"><h3 id="dayPanelTitle" tabindex="-1">Day details</h3><div id="dayPanelBody"><p class="note">Select a day to see its details.</p></div></div>
            <div class="panel"><div class="mini" id="mini"></div></div>
            <div class="panel"><h3 id="calTodayTitle">Today</h3><div class="sub">What needs attention today</div><div class="today-list" id="todayList"></div></div>
            <div class="panel"><h3>Not yet scheduled</h3><div class="sub" id="trayCount"></div><div class="tray" id="tray"></div></div>
            <div class="rulebox"><span aria-hidden="true">⏱</span><span><b>Attendance late rule:</b> there is a 15-minute grace period after shift start. The Team Roster will use it when it is added.</span></div>
        </aside>
    </div>
</section>
<div class="scrim" id="scrim" hidden></div>
<?php if ($createPage): ?><aside class="drawer acal-inline" id="drawer" hidden aria-label="Schedule Creation"></aside>
<?php else: ?><aside class="drawer" id="drawer" hidden role="dialog" aria-modal="true" aria-label="Details"></aside><?php endif; ?>
<script type="application/json" id="acalCalData"><?php echo $calJson; ?></script>

<?php elseif ($workspace === 'schedule'):
    /* V2.904: Audit Overview = attendance per linked staff from daily activities ($ao built in the controller). */
    $aoRows = $ao['rows'] ?? [];
    $aoNotice = !isset($ao) ?'Attendance could not be loaded. Retry or contact your '.fcal_profile()['label'].' Coordinator.' : (string) ($ao['notice'] ?? '');
    $aoError = (string) ($ao['error'] ?? '');
    $aoUnlinked = (int) ($ao['unlinked'] ?? 0);
?>
<section class="panel acal-ao" aria-labelledby="aoHeading">
    <h2 id="aoHeading"><?php echo acal_h($workspaceItems['schedule'] ?? 'Audit Overview'); ?></h2>
    <p class="note">Attendance from daily activities, Monday to Saturday<?php if (!empty($ao['days'])): ?> &middot; <b><?php echo (int) $ao['days']; ?> working days</b> in this range<?php endif; ?>. Select a name to open that staff's schedule.</p>
    <form class="acal-ao-form" method="get" action="<?php echo fcal_profile()['route']; ?>">
        <input type="hidden" name="view" value="dashboard"><input type="hidden" name="workspace" value="schedule"><input type="hidden" name="year" value="<?php echo acal_h((string) $f['year']); ?>">
        <div class="form-group"><label for="aoFrom">Date from</label><input type="date" id="aoFrom" name="from" value="<?php echo acal_h($ao['from'] ?? ''); ?>" required></div>
        <div class="form-group"><label for="aoTo">Date to</label><input type="date" id="aoTo" name="to" value="<?php echo acal_h($ao['to'] ?? ''); ?>" required></div>
        <div class="filter-apply"><button class="btn primary" type="submit">Apply</button></div>
    </form>
    <?php if ($aoError !== ''): ?><p class="note" role="alert"><?php echo acal_h($aoError); ?></p><?php endif; ?>
    <?php if ($aoNotice !== ''): ?><p class="note" role="status"><?php echo acal_h($aoNotice); ?></p><?php endif; ?>
    <?php if ($aoRows): ?>
    <div class="table-wrap"><table class="acal-table acal-ao-table"><thead><tr><th scope="col"><?php echo acal_h(fcal_profile()['label']); ?> Personnel</th><th scope="col">Present</th><th scope="col">Leave</th><th scope="col">Absent</th></tr></thead><tbody>
    <?php foreach ($aoRows as $aoRow):
        $aoName = (string) ($aoRow['name'] ?? '');
        $aoLabel = trim((string) ($aoRow['code'] ?? '')) !== '' ? $aoRow['code'] . ' - ' . $aoName : $aoName; // Audit TC: code first
        $aoWords = preg_split('/\s+/', trim($aoName)) ?: [];
        $aoInit = strtoupper(substr((string) ($aoWords[0] ?? ''), 0, 1) . (count($aoWords) > 1 ? substr((string) end($aoWords), 0, 1) : ''));
        $aoFromTs = strtotime((string) ($ao['from'] ?? '')) ?: time();
        $aoToTs = strtotime((string) ($ao['to'] ?? '')) ?: $aoFromTs;
        $aoLink = ''.fcal_profile()['route'].'?' . http_build_query(['view' => 'dashboard', 'workspace' => 'calendar', 'year' => date('Y', $aoFromTs), 'months' => date('Y', $aoFromTs) === date('Y', $aoToTs) ? range((int) date('n', $aoFromTs), (int) date('n', $aoToTs)) : [], 'auditors' => [(string) ($aoRow['id'] ?? '')]]);
    ?>
        <tr><th scope="row"><div class="acal-ao-who"><span class="acal-ao-av" aria-hidden="true"><?php echo acal_h($aoInit); ?></span><a class="acal-ao-name" href="<?php echo acal_h($aoLink); ?>" title="<?php echo acal_h($aoLabel); ?>: open schedule"><?php echo acal_h($aoLabel); ?></a></div></th><td class="acal-ao-p<?php echo empty($aoRow['present']) ? ' zero' : ''; ?>" data-label="Present"><?php echo (int) ($aoRow['present'] ?? 0); ?></td><td class="acal-ao-l<?php echo empty($aoRow['leave']) ? ' zero' : ''; ?>" data-label="Leave"><?php echo (int) ($aoRow['leave'] ?? 0); ?></td><td class="acal-ao-a<?php echo empty($aoRow['absent']) ? ' zero' : ''; ?>" data-label="Absent"><?php echo (int) ($aoRow['absent'] ?? 0); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php elseif ($aoNotice === ''): ?>
    <div class="empty">No linked audit staff found.</div>
    <?php endif; ?>
    <?php if ($aoUnlinked > 0): ?><p class="note"><?php echo number_format($aoUnlinked); ?> daily <?php echo $aoUnlinked === 1 ? 'activity has' : 'activities have'; ?> no linked staff and <?php echo $aoUnlinked === 1 ? 'is' : 'are'; ?> not counted.</p><?php endif; ?>
</section>

<?php elseif ($workspace === 'records'): ?>
<?php
    /* V2.739: latest inventory date first by default, 20 rows per page; undated rows are always listed. */
    $monSort = (string) ($_GET['sort'] ?? 'latest') === 'oldest' ? 'oldest' : 'latest';
    $listRows = acal_sort_monitor($rows, $monSort);
    $perPage = 20;
    $pageCount = max(1, (int) ceil(count($listRows) / $perPage));
    $page = min($pageCount, max(1, (int) ($_GET['page'] ?? 1)));
    $pageOffset = ($page - 1) * $perPage;
    $shown = array_slice($listRows, $pageOffset, $perPage);
    $monitorBase = $queryBase; unset($monitorBase['view'], $monitorBase['staff']);
    $monKeep = ['workspace' => $workspace, 'sort' => $monSort, 'undated' => 1];
    $pageUrl = function ($p) use ($queryBase, $monKeep) { return ''.fcal_profile()['route'].'?' . http_build_query(array_merge($queryBase, $monKeep, $p > 1 ? ['page' => $p] : [])); };
    $sortUrl = function ($s) use ($queryBase, $workspace) { return ''.fcal_profile()['route'].'?' . http_build_query(array_merge($queryBase, ['workspace' => $workspace, 'sort' => $s, 'undated' => 1])); };
    $exportUrl = ''.fcal_profile()['route'].'?' . http_build_query(array_merge($monitorBase, ['action' => 'export_xlsx', 'workspace' => $workspace, 'sort' => $monSort]));
    $auditStatusLabels = ['PLANNED' => ['Planned', 'gray'], 'REPORTING' => ['Reporting', 'orange'], 'REPORT SUBMITTED' => ['Report submitted', 'blue'], 'CLOSED' => ['Closed', 'green'], 'LATE' => ['Late', 'red']];
    $monitorNames = [];
    $monitorEvents = [];
    $monitorPeople = [];
    $monitorReports = [];
    $monitorAvailable = true;
    if ($shown) {
        $payload = acal_calendar_payload($conn, $shown, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'));
        foreach ($payload['rows'] as $item) $monitorNames[$item['id']] = $item;
        $ids = implode(',', array_map('intval', array_column($shown, 'id')));
        try {
            foreach (aper_query($conn, "SELECT a.inventory_id,a.employee_id,a.name_snapshot,d.full_name FROM ".fcal_t('personnel_assignments')." a LEFT JOIN ".adir_t('directory')." d ON d.id=a.employee_id WHERE a.inventory_id IN ($ids)") as $person) $monitorPeople[$person['inventory_id']][$person['employee_id']] = trim((string)($person['full_name'] ?: $person['name_snapshot']));
            foreach (aper_query($conn, "SELECT e.inventory_id,e.employee_id,e.to_status FROM ".fcal_t('field_events')." e JOIN (SELECT inventory_id,employee_id,MAX(id) id FROM ".fcal_t('field_events')." WHERE inventory_id IN ($ids) GROUP BY inventory_id,employee_id) latest ON latest.id=e.id") as $event) $monitorEvents[$event['inventory_id']][$event['employee_id']] = $event['to_status'];
            if (af_report_coordinator()) foreach (aper_query($conn, "SELECT DISTINCT u.inventory_id FROM ".fcal_t('staff_updates')." u JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.kind='REPORT' AND u.inventory_id IN ($ids)") as $report) $monitorReports[$report['inventory_id']] = true;
        } catch (Throwable $e) { $monitorAvailable = false; }
    }
?>
<section class="panel kpi-panel acal-table-panel">
    <div class="panel-head"><div><h2>Records</h2><div class="sub"><?php echo $listRows ? ($pageOffset + 1) . '–' . ($pageOffset + count($shown)) : 0; ?> of <?php echo count($listRows); ?> row(s) · <?php echo $recordsAllYears ? 'All years' : intval($f['year']); ?> · <?php echo $monSort === 'oldest' ? 'oldest first' : 'latest first'; ?></div><div class="sub">Live system records · Refresh the page to see the latest activity and report updates.</div></div>
        <div class="acal-tools">
            <div class="seg" role="group" aria-label="Sort order"><a class="<?php echo $monSort === 'latest' ? 'on' : ''; ?>" href="<?php echo acal_h($sortUrl('latest')); ?>" aria-pressed="<?php echo $monSort === 'latest' ? 'true' : 'false'; ?>">Latest first</a><a class="<?php echo $monSort === 'oldest' ? 'on' : ''; ?>" href="<?php echo acal_h($sortUrl('oldest')); ?>" aria-pressed="<?php echo $monSort === 'oldest' ? 'true' : 'false'; ?>">Oldest first</a></div>
            <?php if (af_coordinator()): ?><a class="btn btn-light btn-sm" href="<?php echo acal_h($exportUrl); ?>" download>Export Excel (XLSX)</a><?php endif; ?>
        </div></div>
    <?php if (!$monitorAvailable): ?><p class="alert">Staff activity and report submission are unavailable. Contact your administrator.</p><?php endif; ?>
    <?php if (!$listRows): ?><div class="empty">No rows match the current filters.</div><?php else: ?>
    <div class="table-wrap"><table class="acal-table acal-monitor"><thead><tr><th>No</th><th>Assigned staff</th><th>Branch</th><th>Company</th><th>Inventory date</th><th><?php echo acal_h(fcal_profile()['label']); ?> status</th><th>Types of inventory</th><th>Physical inventory</th><th>Reporting</th><th>Closed report date</th><th><?php echo fcal_profile()['label']; ?> TC remarks</th><th>Activity / report</th></tr></thead><tbody>
    <?php foreach ($shown as $index => $r): $names = $monitorNames[$r['id']] ?? []; ?>
        <tr>
            <td data-label="No"><?php echo $pageOffset + $index + 1; ?></td>
            <td data-label="Assigned staff"><?php echo acal_h(implode(', ', array_unique(array_merge($names['pn'] ?? [], $names['rn'] ?? [])))); ?></td>
            <td data-label="Branch"><strong><?php echo acal_h($r['branch_code']); ?></strong><small><?php echo acal_h(implode(' · ', array_filter([$r['area'] ?: '', $r['outlet_type'] ?? '', $r['branch_status'] ?: '']))); ?></small></td>
            <td data-label="Company"><?php echo acal_h($r['company'] ?: '—'); ?></td>
            <?php $fullDate = $r['inventory_date'] !== null ? date('n/j/Y', strtotime($r['inventory_date'])) . (!empty($r['inventory_end_date']) && $r['inventory_end_date'] !== $r['inventory_date'] ? ' – ' . date('n/j/Y', strtotime($r['inventory_end_date'])) : '') : ''; $au = $auditStatusLabels[$r['audit_status'] ?? ''] ?? null; ?>
            <td data-label="Inventory date" class="acal-date"<?php echo $fullDate !== '' ? ' title="' . acal_h($fullDate) . '"' : ''; ?>><?php echo acal_h(acal_range_text($r) ?: '—'); ?></td>
            <td data-label="<?php echo acal_h(fcal_profile()['label']); ?> status"><?php echo $au ? '<span class="pill ' . $au[1] . '">' . acal_h($au[0]) . '</span>' : '—'; ?></td>
            <td data-label="Types of inventory"><?php echo acal_h($r['inventory_type'] ?: '—'); ?></td>
            <td data-label="Physical inventory"><?php echo acal_h(implode(', ', $names['pn'] ?? []) ?: '—'); ?></td><td data-label="Reporting"><?php echo acal_h(implode(', ', $names['rn'] ?? []) ?: '—'); ?></td>
            <td data-label="Closed report date"><?php echo $r['closed_report_date'] ? acal_h(acal_date_text($r['closed_report_date'])) : ($r['closed_text'] !== '' ? acal_h($r['closed_text']) : '—'); ?></td>
            <td data-label="<?php echo fcal_profile()['label']; ?> TC remarks"><?php echo acal_h($r['remarks'] ?: '—'); ?></td>
            <td data-label="Activity / report" class="acal-activity"><?php echo acal_status_pill($r['status'], $r['closed_late']); ?>
                <?php if ($monitorAvailable): ?><?php if (af_report_coordinator()): ?><?php $repDone = !empty($monitorReports[$r['id']]); ?><span class="acal-rep<?php echo $repDone ? ' done' : ''; ?>"><?php echo $repDone ? 'Report submitted' : 'Report not submitted'; ?></span><?php endif; ?>
                <?php $seenActivity = []; foreach (['physical','reporting'] as $kind): foreach (($r['personnel_links'][$kind] ?? []) as $eid): if (isset($seenActivity[$eid])) continue; $seenActivity[$eid] = true; $activity = $monitorEvents[$r['id']][$eid] ?? 'SCHEDULED'; $personName = $monitorPeople[$r['id']][$eid] ?? ''; ?><span class="acal-person"><b><?php echo acal_h($personName ?: ('Employee #'.(int)$eid)); ?></b><?php echo acal_h(af_labels()[$activity] ?? $activity); ?></span><?php endforeach; endforeach; ?>
                <?php endif; ?>
                <span class="acal-row-actions"><?php if (af_allowed()): ?><button type="button" class="btn btn-light btn-sm acal-open" data-af-summary="<?php echo (int)$r['id']; ?>" aria-haspopup="dialog">View report</button><?php endif; ?>
                <?php if ($canManage || !af_allowed()): ?><a class="btn btn-light btn-sm acal-open" href="<?php echo fcal_profile()['route']; ?>?<?php echo acal_h(http_build_query(array_merge($queryBase, ['workspace'=>'calendar','year'=>(int)$r['schedule_year'],'m'=>(int)$r['month_no'],'edit'=>(int)$r['id']]))); ?>"><?php echo $canManage ? 'Edit' : 'View'; ?></a><?php endif; ?></span></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($pageCount > 1): ?><nav class="acal-pager" aria-label="Pages">
        <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?php echo acal_h($pageUrl($page - 1)); ?>" rel="prev">‹ Previous</a><?php else: ?><span class="btn btn-light btn-sm" aria-disabled="true">‹ Previous</span><?php endif; ?>
        <span class="meta">Page <?php echo $page; ?> of <?php echo $pageCount; ?></span>
        <?php if ($page < $pageCount): ?><a class="btn btn-light btn-sm" href="<?php echo acal_h($pageUrl($page + 1)); ?>" rel="next">Next ›</a><?php else: ?><span class="btn btn-light btn-sm" aria-disabled="true">Next ›</span><?php endif; ?>
    </nav><?php endif; ?>
    <?php endif; ?>
</section>

<?php elseif ($workspace === 'branches'): ?>
<!-- patch-v2.795-branch-overview -->
<!-- patch-v2.796-branch-overview-polish -->
<!-- patch-v2.797-branch-overview-redesign -->
<!-- patch-v2.798-branch-overview-compact -->
<!-- patch-v2.799-branch-overview-row-alignment -->
<!-- patch-v2.800-css-cachebust -->
<!-- patch-v2.801-branch-overview-layout-filters -->
<!-- patch-v2.802-branch-overview-row-inset -->
<!-- patch-v2.803-branch-overview-cache-refresh -->
<?php
$boFmt = function ($d) { return (new DateTimeImmutable($d))->format('M j, Y'); };
$boPct = function ($n, $d) { return $d > 0 ? (string) min(100, max(0, round(100 * $n / $d, 1))) : '0'; };
$boPeriod = function ($g) { return $g['year'] . ' · ' . ($g['period'][0] === 'M' ? ucfirst(strtolower(acal_month_names()[(int) substr($g['period'], 1)])) : $g['period']); };
$boGroupLabel = ['SW' => 'SW', 'OCAMPOS' => 'Ocampos'];
$boAllData = $boGroup !== '' ? acal_branch_overview($boSummary, '', '', '', 1, $closedList) : $bo;
$boRange = ($boRange ?? []) + ['from' => '', 'to' => '', 'min' => '', 'max' => '', 'note' => ''];
$boDay = function ($d) { $t = strtotime($d); return $t ? date('M j, Y', $t) : $d; };
$boSpan = $boRange['from'] !== '' && $boRange['to'] !== '' ? $boDay($boRange['from']) . ' – ' . $boDay($boRange['to']) : ($boRange['from'] !== '' ? 'From ' . $boDay($boRange['from']) : ($boRange['to'] !== '' ? 'Until ' . $boDay($boRange['to']) : 'All dates'));
$boCompanies = $f['companies'] ? count($f['companies']) . (count($f['companies']) === 1 ? ' company' : ' companies') : 'All companies';
$boScope = ($boGroup !== '' ? $boGroupLabel[$boGroup] : 'All groups') . ' · ' . ($recordsAllYears ? 'All years' : (string) $f['year']) . ' · ' . $boSpan . ' · ' . $boCompanies;
?>
<div class="bo">
<section class="panel bo-top" aria-labelledby="boHeading">
    <div class="bo-top-head"><div><p class="tc-eyebrow">Summary Schedule</p><h2 id="boHeading">Branch Overview</h2></div><p class="bo-scope"><strong><?php echo acal_h($boScope); ?></strong><?php echo $boAllData['available'] ? ' · ' . number_format($boAllData['total']) . ' unique branches' : ''; ?><?php echo $f['q'] !== '' ? ' · Search “' . acal_h($f['q']) . '”' : ''; ?></p></div>
    <?php
    $boYears = ['all' => 'All years'];
    foreach ($f['years'] ?: [$f['year']] as $y) $boYears[(int) $y] = (int) $y;
    acal_filter_bar([
        'hidden' => ['workspace' => 'branches'],
        'summary' => $boScope . ($boAllData['available'] ? ' · ' . number_format($boAllData['total']) . ' unique branches' : ''),
        'reset' => ''.fcal_profile()['route'].'?workspace=branches',
        'controls' => [
            ['t' => 'search', 'id' => 'acalSearch', 'name' => 'q', 'label' => 'Search', 'value' => $f['q'], 'ph' => 'Branch code, name or area'],
            ['t' => 'select', 'id' => 'boYear', 'name' => 'year', 'label' => 'Year', 'options' => $boYears, 'sel' => $recordsAllYears ? 'all' : (int) $f['year']],
            ['t' => 'ms', 'name' => 'companies', 'label' => 'Company', 'options' => $options['companies'], 'sel' => $f['companies'], 'plural' => 'Companies'],
            ['t' => 'date', 'id' => 'boFrom', 'name' => 'from', 'label' => 'Date from', 'value' => $boRange['from'], 'min' => $boRange['min'], 'max' => $boRange['max']],
            ['t' => 'date', 'id' => 'boTo', 'name' => 'to', 'label' => 'Date to', 'value' => $boRange['to'], 'min' => $boRange['min'], 'max' => $boRange['max']],
            ['t' => 'select', 'id' => 'boGroup', 'name' => 'group', 'label' => 'Group', 'options' => ['' => 'All groups', 'sw' => 'SW', 'ocampos' => 'Ocampos'], 'sel' => strtolower($boGroup)],
        ],
    ]);
    if ($boRange['note'] !== '') echo '<p class="note" role="status">' . acal_h($boRange['note']) . '</p>';
    ?>
</section>
<?php
// Overall stays on top; with a Group filter, that group's own block sits below it.
$boBlocks = $boGroup !== '' ? [[$boAllData, 'Branch coverage', false], [$bo, ($boGroupLabel[$boGroup] ?? $boGroup) . ' coverage', true]] : [[$bo, 'Branch coverage', true]];
foreach ($boBlocks as $boBi => [$boD, $boTitle, $boActive]):
    $boHid = 'boCoverage' . $boBi;
?>
<?php if (!$boD['available']): ?>
<section class="panel tc-coverage" role="status"><p class="tc-cov-unavail"><strong><?php echo acal_h($boTitle); ?> unavailable</strong><span><?php echo acal_h($boD['reason'] ?: 'The target roster could not be built for this selection.'); ?></span></p></section>
<?php else: ?>
<section class="panel tc-coverage" aria-labelledby="<?php echo $boHid; ?>">
    <h2 id="<?php echo $boHid; ?>"><?php echo acal_h($boTitle); ?></h2>
    <?php if ($boD['total'] === 0): ?>
    <p class="tc-cov-unavail"><strong>No target branches</strong><span>No branch is due for inventory in this selection.</span></p>
    <?php else: ?>
    <p class="tc-cov-pct"><strong><?php echo acal_h(rtrim(rtrim(number_format($boD['pct'], 2), '0'), '.')); ?>%</strong> <span><?php echo number_format($boD['visited']); ?> of <?php echo number_format($boD['total']); ?> branches visited at least once · <?php echo number_format($boD['team_visits']); ?> team visits</span></p>
    <?php endif; ?>
</section>
<section class="kpis tc-branch-kpis" aria-label="<?php echo acal_h($boTitle); ?> summary">
<?php foreach ([['', 'Total branches', $boD['total'], 'Unique target branches', 'green'], ['visited', 'Visited', $boD['visited'], 'At least one visit', 'green'], ['remaining', 'Remaining', $boD['remaining'], 'No visit yet', 'amber'], ['repeat', 'Repeat-visited', $boD['repeat'], 'Two or more visit dates', 'violet'], ['closed', 'Closed', $boD['closed'] ?? 0, 'Not counted while closed', 'slate']] as [$boK, $boLabel, $boVal, $boNote, $boTone]): ?>
<a class="kpi <?php echo $boTone; ?>" href="<?php echo acal_h($boUrl($boK)); ?>#boList"<?php echo $boActive && $boKpi === $boK ? ' aria-current="true"' : ''; ?>><span class="tc-kpi-label"><?php echo acal_h($boLabel); ?></span><strong><?php echo number_format($boVal); ?></strong><span><?php echo acal_h($boNote); ?></span></a>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($bo['available']): ?>
<?php if ($bo['conflicts'] > 0): ?><p class="meta"><?php echo number_format($bo['conflicts']); ?> branch code(s) appear under two groups and are marked "Group conflict"; they are not merged.</p><?php endif; ?>
<section id="acalKpiDetails" class="panel tc-details" aria-labelledby="boListHeading">
    <div class="tc-details-head tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3" id="boList"><div><p class="tc-eyebrow">Unique branches</p><h2 id="boListHeading" tabindex="-1"><?php echo acal_h(['' => 'All branches', 'visited' => 'Visited branches', 'remaining' => 'Remaining branches', 'repeat' => 'Repeat-visited branches', 'closed' => 'Closed branches'][$boKpi]); ?></h2><p><?php echo $bo['count'] ? 'Showing ' . (($bo['page'] - 1) * 20 + 1) . '–' . min($bo['page'] * 20, $bo['count']) . ' of ' . number_format($bo['count']) . ' branches' : 'No branches to show'; ?><?php echo $f['q'] !== '' ? ' · Search “' . acal_h($f['q']) . '”' : ''; ?></p></div><?php if ($boKpi !== ''): ?><a class="tw:kpi-btn" href="<?php echo acal_h($boUrl('')); ?>#boList">Show all branches</a><?php endif; ?></div>
    <?php if (!$bo['count']): ?>
    <p class="tc-empty"><?php echo $bo['total'] === 0 ? 'No target branches in this selection.' : 'No branch matches this card and search. Totals above are unchanged.'; ?></p>
    <?php else: ?>
    <div class="bo-list" role="list">
        <div class="bo-head" aria-hidden="true"><span>Code</span><span>Branch / Company</span><span>Group</span><span>Latest visit</span><span>Team visits</span><span>Inventory</span><span>Reports</span><span></span></div>
        <?php foreach ($bo['rows'] as $b): $boInv = $boPct($b['done'], $b['obligations']); $boUnit = $b['group'] === 'SW' ? 'quarters' : 'months'; $boState = $b['obligations'] > 0 && $b['done'] >= $b['obligations'] ? 'complete' : ($b['visits'] > 0 ? 'progress' : 'none'); $boSeg = min(12, max(0, (int) $b['obligations'])); $boSegOn = $b['obligations'] > 0 ? (int) round($boSeg * min(1, $b['done'] / $b['obligations'])) : 0; $boRep = function ($n) use ($b) { return $b['obligations'] > 0 && $n >= $b['obligations'] ? 'is-done' : ($n > 0 ? 'is-part' : 'is-zero'); }; ?>
        <details class="bo-row" role="listitem" data-state="<?php echo $boState; ?>">
            <summary class="bo-sum">
                <strong class="bo-code"><?php echo acal_h($b['code']); ?></strong>
                <span class="bo-name"><span class="bo-company"><?php echo acal_h($b['company'] ?: $b['code']); ?></span><span class="bo-area"><?php echo acal_h($b['area'] !== '' ? 'Area · ' . $b['area'] : 'Area not set'); ?></span><?php if (!empty($b['closed_info'])): ?><span class="bo-closed"><?php echo acal_h($b['closed_info']['label']); ?></span><?php endif; ?></span>
                <span class="bo-f"><span class="bo-lab">Group</span><span class="bo-v"><span class="bo-grp" data-g="<?php echo acal_h($b['group']); ?>"><?php echo acal_h($boGroupLabel[$b['group']] ?? $b['group']); ?></span><?php if ($b['conflict']): ?> <span class="tw:kpi-badge tc-pending">Group conflict</span><?php endif; ?></span></span>
                <span class="bo-f"><span class="bo-lab">Latest visit</span><span class="bo-v"><?php if ($b['latest']): ?><time class="bo-date" datetime="<?php echo acal_h($b['latest']); ?>"><?php echo acal_h($boFmt($b['latest'])); ?></time><?php else: ?><span class="bo-none">Not yet visited</span><?php endif; ?></span></span>
                <span class="bo-f"><span class="bo-lab">Team visits</span><span class="bo-v bo-num bo-visits"><strong><?php echo (int) $b['visits']; ?></strong> <?php echo (int) $b['visits'] === 1 ? 'visit' : 'visits'; ?></span></span>
                <span class="bo-f bo-wide"><span class="bo-lab">Inventory</span><span class="bo-v"><?php if ($b['obligations'] > 0): ?><span class="bo-num bo-invtxt"><strong><?php echo number_format($b['done']); ?></strong> of <?php echo number_format($b['obligations']); ?> <?php echo $boUnit; ?></span><span class="bo-bar" aria-hidden="true"><?php if ($b['obligations'] <= 12): for ($i = 0; $i < $boSeg; $i++): ?><span class="<?php echo $i < $boSegOn ? 'on' : ''; ?>"></span><?php endfor; else: ?><span class="fill" style="width:<?php echo acal_h($boInv); ?>%"></span><?php endif; ?></span><?php else: ?><span class="bo-none">No <?php echo $boUnit; ?> due</span><?php endif; ?></span></span>
                <span class="bo-f bo-wide"><span class="bo-lab">Reports</span><span class="bo-v bo-rep"><span class="bo-chip <?php echo $boRep($b['submitted']); ?>"><b>Initial</b> <span class="bo-num"><?php echo number_format($b['submitted']); ?>/<?php echo number_format($b['obligations']); ?></span></span><span class="bo-chip <?php echo $boRep($b['closed']); ?>"><b>Final</b> <span class="bo-num"><?php echo number_format($b['closed']); ?>/<?php echo number_format($b['obligations']); ?></span></span></span></span>
                <span class="bo-hist">History<span class="tw:sr-only"> for <?php echo acal_h($b['code']); ?></span><span class="bo-chev" aria-hidden="true">⌄</span></span>
            </summary>
            <div class="bo-hist-body">
                <div class="bo-full"><strong><?php echo acal_h($b['company'] ?: $b['code']); ?></strong><span><?php echo acal_h($b['area'] !== '' ? 'Area · ' . $b['area'] : 'Area not set'); ?></span></div>
                <ol class="bo-periods">
                <?php foreach ($b['periods'] as $p): ?>
                    <li class="bo-period">
                        <div class="bo-period-head"><strong><?php echo acal_h($boPeriod($p)); ?></strong><span class="tw:kpi-badge <?php echo !empty($p['visited']) ? 'tc-success' : 'tc-neutral'; ?>"><?php echo !empty($p['visited']) ? 'Visited' : (!empty($p['planned']) ? 'Planned' : 'Not scheduled'); ?></span></div>
                        <?php if (!empty($p['visit_dates'])): ?><p><?php foreach ($p['visit_dates'] as $d => $ids): ?><time datetime="<?php echo acal_h($d); ?>"><?php echo acal_h($boFmt($d)); ?></time><br><?php endforeach; ?></p><?php elseif (empty($p['rows'])): ?><p>No schedule record for this period.</p><?php else: ?><p>No completed visit date.</p><?php endif; ?>
                        <?php if (!empty($p['closed_late'])): ?><div class="bo-period-tags"><span class="tc-late">Closed late</span></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ol>
            </div>
        </details>
        <?php endforeach; ?>
    </div>
    <nav class="tc-details-head tc-pagination" aria-label="Branch pages"><span>Page <?php echo (int) $bo['page']; ?> of <?php echo (int) $bo['pages']; ?> · 20 branches per page</span><div class="tw:flex tw:flex-wrap tw:gap-2">
    <?php if ($bo['page'] > 1): ?><a class="tw:kpi-btn" href="<?php echo acal_h($boUrl($boKpi, $bo['page'] - 1)); ?>#boList">Previous</a><?php endif; ?>
    <?php if ($bo['page'] < $bo['pages']): ?><a class="tw:kpi-btn" href="<?php echo acal_h($boUrl($boKpi, $bo['page'] + 1)); ?>#boList">Next</a><?php endif; ?></div></nav>
    <?php endif; ?>
</section>
<?php endif; ?>
</div>
<?php else: /* report */ ?>
<?php
    $repLevel = ob_get_level();
    try {
    $repYears = $f['years'] ?: [$f['year']];
    // Yearly mode compares every year, so the Dashboard loads all years (each row carries its year).
    $repAll = [];
    foreach ($repYears as $repY) $repAll = array_merge($repAll, acal_load_rows($conn, (int) $repY));
    $repRows = acal_report_rows($repAll);
    $repPanels = [
        'trend' => ['Inventory Trend', 'Report status per period'],
        'area' => ['Area Coverage', 'Counted vs planned slots per area'],
        'aud' => [fcal_profile()['staff_label'] . ' Workload', 'Physical counts plus reports handled'],
        'tim' => ['Report Timeliness', 'Closed reports vs the ' . $dueDays . ' working day rule'],
        'qtr' => ['QTR Report', 'Counted and planned slots by area and period'],
        'ons' => ['Onsite Visits', 'Visited vs remaining branches'],
        'ho' => ['Head Office Visits', 'H.O visits by reason of visit'],
        'chg' => ['Cancelled / Changed', 'Schedule changes by reason of change'],
        'per' => ['Personnel', 'Days per staff'],
        'act' => ['Daily Activities', 'Staff-days by activity type'],
        'fun' => ['Functional Assignments', 'H.O + Onsite staff-days'],
        'fap' => ['Summary per ' . fcal_profile()['label'] . ' Personnel', 'Staff-days per staff'],
        'hod' => ['H.O Assignment', 'Staff-days per department and section'],
        'brd' => ['Branches', 'Visited vs for visit branches'],
        'acc' => ['Accomplishment', 'SW per quarter, Ocampos per month'],
    ];
    $repContext = ['version' => 1, 'module' => fcal_profile()['prefs_key'], 'reportTitle' => ''.fcal_profile()['label'].' Calendar Report', 'workspace' => 'report', 'workspaceName' => 'Dashboard',
        'generatedBy' => $userName ?: fcal_profile()['label'] . ' User',
        'filters' => [['label' => 'Year', 'value' => (string) $f['year']], ['label' => 'Area', 'value' => 'All'], ['label' => 'Company', 'value' => 'All'], ['label' => fcal_profile()['staff_label'], 'value' => 'All']],
        'dataScope' => 'Active branches of the selected year. Branches that are CLOSED, CL or NOT OPEN are not counted.'];
    ob_start();
?>
<div class="adjustment-dashboard" id="acalReportContent" data-report-context="{}" data-workspace="report" data-due="<?php echo intval($dueDays); ?>">
<div class="rep">
    <div class="panel">
        <div class="rep-head"><div><h2>Inventory Dashboard</h2><div class="sub">Counts, report timeliness and workload for the selected year. A report is on time when it is closed within <?php echo intval($dueDays); ?> working days after the last count day. Closed or not-open branches are not counted.</div></div>
            <div class="dlmenu"><button class="btn primary" type="button" id="acalDlBtn" aria-haspopup="true" aria-expanded="false">Download Report &#9662;</button>
                <div class="dlpop" id="acalDlPop" hidden role="menu">
                    <button type="button" role="menuitem" data-open-report data-fmt="png">PNG Image<small>Visual snapshot of the selected sections</small></button>
                    <button type="button" role="menuitem" data-open-report data-fmt="pdf">PDF Report<small>Print-ready pages</small></button>
                    <button type="button" role="menuitem" data-open-report data-fmt="xlsx">Excel Data<small>The numbers behind the charts</small></button>
                </div></div></div>
    </div>
    <?php
    // V2.879: Dashboard tabs. Coverage = same numbers as Branch Overview (whole year, no group/period/search narrowing).
    $dbF = $f; foreach (['areas', 'companies', 'types', 'statuses', 'auditors', 'quarters', 'months'] as $dbK) $dbF[$dbK] = []; $dbF['q'] = '';
    $dbSum = acal_tc_summary(acal_kpi_rows($allRows, $dbF), null, acal_tc_roster($allRows, $dbF));
    $dbBo = acal_branch_overview($dbSum, '', '', '', 1);
    $dbBr = !empty($dbBo['available']) ? acal_dash_branch_rows($dbSum, $conn) : [];
    // V2.862 Schedule KPI: coordinators only (same rule as the daily Calendar rows). V2.894: branch list marks Onsite work.
    $repKpi = $canManage && (ordesk_is_admin() || adir_can_manage()) ? ask_kpi_data($conn, $repYears, $dbBr) : null;
    $dbLink = function ($kpi) use ($f) { return ''.fcal_profile()['route'].'?' . http_build_query(array_filter(['view' => 'dashboard', 'workspace' => 'branches', 'year' => $f['year'], 'kpi' => $kpi])) . '#boList'; };
    $dbTabs = ['overview' => ['Overview', ['trend']], 'areas' => ['Areas & QTR', ['area', 'qtr']], 'reports' => ['Reports', array_merge(['tim'], $repKpi !== null ? ['chg'] : [])], 'team' => ['Team', array_merge(['aud'], $repKpi !== null ? ['per', 'act'] : [])]];
    if ($repKpi !== null) $dbTabs['visits'] = ['Visits', ['ons', 'ho']];
    $dbTab = 'overview'; // tab bar hidden for now (John 2026-11-19); other panels stay for Download Report
    ?>
    <nav class="acal-tabs" role="tablist" aria-label="Dashboard sections" style="display:none">
        <?php foreach ($dbTabs as $dbKey => $dbT): ?><button type="button" role="tab" id="acalTab-<?php echo $dbKey; ?>" aria-controls="acalTP-<?php echo $dbKey; ?>" aria-selected="<?php echo $dbKey === $dbTab ? 'true' : 'false'; ?>" tabindex="<?php echo $dbKey === $dbTab ? '0' : '-1'; ?>" data-tab="<?php echo $dbKey; ?>"><?php echo acal_h($dbT[0]); ?></button><?php endforeach; ?>
    </nav>
    <?php foreach ($dbTabs as $dbKey => $dbT): ?>
    <div class="acal-tabpanel" role="tabpanel" id="acalTP-<?php echo $dbKey; ?>" aria-labelledby="acalTab-<?php echo $dbKey; ?>" data-tabpanel="<?php echo $dbKey; ?>"<?php echo $dbKey === $dbTab ? '' : ' hidden'; ?>>
        <?php if ($dbKey === 'overview'): ?>
        <?php
        // Audit KPIs (V2.893): assignment cards for coordinators, branch cards for every viewer; numbers below are filled by audit_calendar.js.
        $dbOk = $dbBo['available'] && $dbBo['total'] > 0;
        $dbIc = ['pct' => '<path d="M19 5 5 19M7 7h.01M17 17h.01"/><circle cx="7" cy="7" r="2"/><circle cx="17" cy="17" r="2"/>', 'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>', 'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>', 'blank' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>', 'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0M16 5a3 3 0 0 1 0 6M21 20a6 6 0 0 0-4-5.6"/>', 'office' => '<path d="M4 21V5l8-3 8 3v16M9 21v-4h6v4M8 8h.01M12 8h.01M16 8h.01M8 12h.01M12 12h.01M16 12h.01"/>', 'pin' => '<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>'];
        $dbCard = function ($tag, $k, $label, $val, $note, $tone, $ic, $href = '') use ($dbIc) {
            echo '<' . $tag . ' class="adjustment-kpi ordesk-kpi-card ' . acal_h($tone) . '" data-kcard="' . acal_h($k) . '"' . ($tag === 'a' ? ' href="' . acal_h($href) . '"' : ' type="button" aria-pressed="false"') . ' aria-controls="acalDrill"><span class="kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24">' . $dbIc[$ic] . '</svg></span><div><span>' . acal_h($label) . '</span><strong>' . acal_h($val) . '</strong><small>' . acal_h($note) . '</small></div></' . $tag . '>';
        };
        ?>
        <section class="panel adjustment-kpi-panel ordesk-kpi-panel acal-kpis" aria-label="<?php echo acal_h(fcal_profile()['label']); ?> KPIs" data-report-name="<?php echo acal_h(fcal_profile()['label']); ?> KPIs"><div class="kpi-head"><div class="kpi-cap"><strong><?php echo acal_h(fcal_profile()['label']); ?> KPIs</strong><span id="acalPerCap">Monthly · all 12 months · <?php echo (int) $f['year']; ?></span></div>
            <details class="gopt cov-options" id="acalPerBar"><summary>Change period</summary><div class="gbody cov-options-body"><div id="acalPerBody"></div><div id="acalKF"></div></div></details></div>
            <p class="acal-kpi-note acal-sched-note" id="acalSchedNote" role="status" hidden></p>
            <?php if ($repKpi !== null && !empty($repKpi['notice'])): ?><p class="acal-kpi-note" role="status"><?php echo acal_h($repKpi['notice']); ?></p><?php endif; ?>
            <?php if ($repKpi !== null): ?>
            <div class="adjustment-kpi-grid ordesk-kpi-grid acal-k1" data-label-plain>
                <?php $dbCard('button', 'fun', 'Functional Assignment', '—', 'H.O + Onsite staff-days', 'blue', 'users'); $dbCard('button', 'ho', 'H.O Assignment', '—', 'Staff-days at H.O', 'violet', 'office'); $dbCard('button', 'ons', 'Onsite Assignment', '—', 'Staff-days on branch inventory', 'green', 'pin'); ?>
            </div>
            <?php endif; ?>
            <?php if (!$dbOk): ?>
            <div class="tc-coverage" role="status"><p class="tc-cov-unavail"><strong><?php echo $dbBo['available'] ? 'No target branches' : 'Branch coverage unavailable'; ?></strong><span><?php echo acal_h($dbBo['available'] ? 'No branch is due for inventory this year.' : ($dbBo['reason'] ?: 'The target roster could not be built for this year.')); ?></span></p></div>
            <?php else: ?>
            <div class="adjustment-kpi-grid ordesk-kpi-grid acal-k2" data-label-plain>
                <?php $dbCard('a', 'br', 'No. of Branch', number_format($dbBo['total']), 'Target branches', 'blue', 'list', $dbLink(''));
                $dbCard('a', 'vis', 'Visited Branch', number_format($dbBo['visited']), 'At least one visit', 'green', 'check', $dbLink('visited'));
                $dbCard('a', 'rem', 'Branch for Visit', number_format($dbBo['remaining']), 'No visit yet', 'amber', 'blank', $dbLink('remaining'));
                $dbCard('button', 'acc', 'Accomplishment', '—', 'SW per quarter · Ocampos per month', 'violet', 'pct'); ?>
                <button type="button" class="adjustment-kpi ordesk-kpi-card slate" data-cl-card aria-expanded="false" aria-controls="acalClosed"><span class="kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span><div><span>Closed Branches</span><strong>—</strong><small>Not counted · closed this period</small></div></button>
            </div>
            <?php endif; ?>
        </section>
        <section class="panel acal-closed" id="acalClosed" aria-label="Closed branches" hidden></section>
        <div id="acalDrill" class="acal-drill">
            <?php foreach (array_merge($repKpi !== null ? ['fun' => ['fun', 'fap'], 'hod' => ['hod']] : [], ['brd' => ['brd'], 'acc' => ['acc']]) as $dbDk => $dbDw): ?>
            <section class="acal-dsec" data-drill="<?php echo $dbDk; ?>" data-report-name="<?php echo acal_h($repPanels[$dbDw[0]][0]); ?>" hidden>
                <div class="acal-dhead"><button type="button" class="btn sm" data-drill-back>Back</button><nav class="acal-crumbs" aria-label="Drill path" data-crumbs></nav>
                    <?php if ($dbDk === 'brd'): ?><a class="btn sm" data-bo-link href="<?php echo acal_h($dbLink('visited')); ?>" data-href-vis="<?php echo acal_h($dbLink('visited')); ?>" data-href-rem="<?php echo acal_h($dbLink('remaining')); ?>">Open in Branch Overview</a><?php endif; ?></div>
                <?php foreach ($dbDw as $w): ?>
                <section class="panel" data-w="<?php echo $w; ?>"><?php acal_rep_head($w, $repPanels[$w]); ?><div data-qk></div><div data-box style="margin-top:12px"></div></section>
                <?php endforeach; ?>
            </section>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php foreach ($dbT[1] as $w): ?>
        <section class="panel" data-w="<?php echo $w; ?>"<?php echo $w === 'trend' ? ' hidden' : ''; ?>><?php acal_rep_head($w, $repPanels[$w]); ?><div data-qk></div><div data-box<?php echo $w === 'trend' ? '' : ' style="margin-top:12px"'; ?>></div></section>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
</div>
<?php
    $repJson = json_encode(['rows' => $repRows, 'kpi' => $repKpi, 'br' => $dbBr, 'closed' => $closedList, 'brNote' => !empty($dbBo['available']) ? '' : (string) ($dbBo['reason'] ?? ''), 'today' => date('Y-m-d'), 'visitReasons' => fcal_visit_options($conn)['reasons'], 'hoReasons' => aci_reasons(), 'due' => (int) $dueDays, 'year' => (int) $f['year'], 'years' => array_values(array_map('intval', $repYears)), 'roster'=>aper_roster_options($conn), 'staffAll'=>aper_staff_labels($conn), 'alias'=>acal_auditor_aliases(), 'init' => ['a' => count($f['areas']) === 1 ? (string) reset($f['areas']) : 'All', 'c' => count($f['companies']) === 1 ? (string) reset($f['companies']) : 'All', 'u' => count($f['auditors']) === 1 ? (string) reset($f['auditors']) : 'All']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $repHtml = ob_get_clean();
    $repOut = odr_register_html($repHtml, $repContext);
    echo $repOut !== '' ? $repOut : $repHtml;
    echo '<script type="application/json" id="acalRepData">' . ($repJson ?: '{"rows":[],"due":2,"year":0}') . '</script>';
    } catch (Throwable $e) {
        while (ob_get_level() > $repLevel) ob_end_clean();
        error_log(''.fcal_profile()['label'].' Calendar report: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        echo '<div class="panel"><div class="empty">The Dashboard could not be built: ' . acal_h($e->getMessage()) . ' (' . acal_h(basename($e->getFile())) . ':' . (int) $e->getLine() . ')</div></div>';
    }
?>
<?php endif; ?>
</div>
<?php endif; /* hasData */ ?>
<?php endif; /* transpo */ ?>
</div><!-- .mk -->
<?php endif; /* view */ ?>
</div>
<script src="assets/dashboard_prefs.js?v=2.675" defer></script>
<?php if (fo_on()): ?><link rel="stylesheet" href="assets/field_output.css?v=2.1081"><script src="assets/field_output.js?v=2.1081" defer></script><?php endif; ?>
<script src="assets/audit_calendar.js?v=2.1082" defer></script>
<script type="application/json" id="afConfig"><?php echo json_encode(['csrf'=>csrf_token(),'coordinator'=>af_coordinator(),'labels'=>af_labels()], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?></script>
<script src="assets/audit_field_operations.js?v=2.1081" defer></script>
<?php if ($view === 'dashboard' && $workspace === 'report'): ?><script src="assets/dashboard_report_export.js?v=2.1056" defer></script><?php endif; ?>
</body></html>
