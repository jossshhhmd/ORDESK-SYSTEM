<?php
/* V2.686: Audit Directory - Audit Team Coordinator (role TC, department AUDIT) only.
 * Directory table with search/status filter (RESIGN hidden until chosen), Add New / Edit / Mark RESIGN-ACTIVE,
 * and the PERSONAL INFORMATION sheet import with preview -> Confirm (merge by Employee Code).
 * Guard: effective session role (works for "System Admin acting as" the TC); everyone else gets 403 on GET and POST. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
require_once __DIR__ . '/helpers/audit_directory.php';
require_once __DIR__ . '/helpers/audit_profile_photos.php';

(adir_profile()['require'])();
require_csrf_for_post();

try {
    adir_ensure_schema($conn);
} catch (Throwable $e) {
    error_log('ORDESK Audit Directory: ' . $e->getMessage());
    http_response_code(503);
    exit(adir_h($e->getMessage()));
}

$view = (string) ($_GET['view'] ?? 'dashboard');
if (!in_array($view, ['dashboard', 'list', 'details', 'form', 'import', 'export', 'backfill'], true)) $view = 'dashboard';

function adir_flash($type, $message) { $_SESSION['adir_flash_' . (int)$_SESSION['user_id'].'_'.$type] = (string) $message; }
function adir_take_flash($type) { $k = 'adir_flash_' . (int)$_SESSION['user_id'].'_'.$type; $m = (string) ($_SESSION[$k] ?? ''); unset($_SESSION[$k]); return $m; }
function adir_redirect(array $params = []) { header('Location: '.adir_profile()['route'].'' . ($params ? '?' . http_build_query($params) : '')); exit; }
function adir_preview_session()
{
    $p = $_SESSION['adir_preview'] ?? null;
    if (!is_array($p)) return null;
    if (($p['position_mapping_version'] ?? 0) !== 2690 || ($p['sheet'] ?? '') !== ADIR_IMPORT_SHEET) { unset($_SESSION['adir_preview']); return null; }
    if (intval($p['user_id'] ?? 0) !== intval($_SESSION['user_id'] ?? 0) || (time() - intval($p['created'] ?? 0)) > ADIR_PREVIEW_TTL) {
        unset($_SESSION['adir_preview']);
        return null;
    }
    return $p;
}

$effectiveUserId=(int)($_SESSION['user_id']??0);
[$filters,$filterErrors,$preferenceSaved]=adir_filter_state($conn,$effectiveUserId,$_GET,$_SERVER['REQUEST_METHOD']==='GET'&&in_array($view,['list','export'],true)&&!isset($_GET['ordesk_ro']));
[$dashboardState,$dashboardErrors,$dashboardSaved,$dashboardScope]=adir_dashboard_state($conn,$effectiveUserId,$_GET,$_SERVER['REQUEST_METHOD']==='GET'&&$view==='dashboard'&&!isset($_GET['ordesk_ro']));
$fallbackContext=adir_list_params($filters);
$returnContext=adir_return_context($_POST['return_context']??$_GET['return_context']??null,$fallbackContext);
$returnQuery=http_build_query($returnContext);
$draftKey='adir_draft_'.$effectiveUserId;

/* ---------------------------------------------------------------- POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $back = ['view' => 'list'];
    try {
        if ($action === 'preview_import') {
            $back = ['view' => 'import'];
            [$fileName, $parsed] = adir_read_upload('import_file');
            [, $summary] = adir_classify($conn, $parsed['rows']);
            $_SESSION['adir_preview'] = [
                'position_mapping_version' => 2690,
                'sheet' => $parsed['sheet'],
                'token' => bin2hex(random_bytes(16)),
                'user_id' => intval($_SESSION['user_id'] ?? 0),
                'created' => time(),
                'file' => $fileName,
                'rows' => $parsed['rows'],
                'warnings' => $parsed['warnings'],
            ];
            adir_log($conn, 'IMPORT_PREVIEW', strtoupper(adir_profile()['label']).' DIRECTORY', 'Read ' . $fileName . ': ' . $summary['total'] . ' rows, ' . $summary['new'] . ' new, ' . $summary['update'] . ' update, ' . $summary['same'] . ' same, ' . $summary['error'] . ' error.');
            adir_flash('success', 'File read. Check the preview, then press Confirm Import.');
            adir_redirect(['view' => 'import']);
        } elseif ($action === 'confirm_import') {
            $back = ['view' => 'import'];
            $preview = adir_preview_session();
            if (!$preview || !hash_equals((string) $preview['token'], (string) ($_POST['token'] ?? ''))) throw new RuntimeException('The preview expired. Read the file again.');
            $summary = adir_commit_rows($conn, $preview['rows']);
            unset($_SESSION['adir_preview']);
            adir_log($conn, 'IMPORT', strtoupper(adir_profile()['label']).' DIRECTORY', 'Imported ' . $preview['file'] . ': ' . $summary['new'] . ' added, ' . $summary['update'] . ' updated, ' . $summary['same'] . ' unchanged, ' . $summary['error'] . ' skipped (errors).');
            adir_flash('success', 'Import saved: ' . $summary['new'] . ' added, ' . $summary['update'] . ' updated, ' . $summary['same'] . ' unchanged' . ($summary['error'] ? ', ' . $summary['error'] . ' skipped because of errors' : '') . '.');
            adir_redirect(['view' => 'list']);
        } elseif ($action === 'discard_import') {
            unset($_SESSION['adir_preview']);
            adir_flash('success', 'Preview discarded. Nothing was saved.');
            adir_redirect(['view' => 'import']);
        } elseif ($action === 'save_entry') {
            $id = intval($_POST['id'] ?? 0);
            $back = ['view'=>'form','return_context'=>$returnQuery]+($id>0?['id'=>$id]:[]);
            [$savedId, $code, $changed, $notes] = adir_save_manual($conn, $_POST, $id);
            if ($id > 0) {
                $labels = array_map(function ($f) { return adir_fields()[$f] ?? ($f === 'status_remarks' ? 'Remarks' : ($f === 'mobile_original' ? 'Mobile (original)' : $f)); }, $changed);
                adir_log($conn, 'EDIT', $code, $changed ? 'Edited ' . $code . ': ' . implode(', ', $labels) . '.' : 'Opened Edit for ' . $code . ' and saved with no change.');
                adir_flash('success', $changed ? 'Saved changes for ' . $code . '.' : 'No changes to save for ' . $code . '.');
            } else {
                adir_log($conn, 'ADD', $code, 'Added ' . $code . ' to the '.adir_profile()['label'].' Directory'.'.');
                adir_flash('success', 'Added ' . $code . '.' . ($notes ? ' Note: ' . implode('; ', $notes) . '.' : ''));
            }
            unset($_SESSION[$draftKey]);
            [$returnFilters]=adir_filters($returnContext);[$where,$values]=adir_where($returnFilters);
            $matches=aper_query($conn,'SELECT id FROM '.adir_t('directory').''.$where.($where?' AND':' WHERE').' id=?',array_merge($values,[$savedId]));
            if(!$matches)adir_flash('success','Saved ' . $code . '. This employee no longer matches the current filters.');
            adir_redirect($returnContext);
        } elseif ($action === 'save_backfill') {
            $back = ['view' => 'backfill'];
            [$saved, $rowErrors] = adir_save_backfill($conn, is_array($_POST['dates'] ?? null) ? $_POST['dates'] : [], is_array($_POST['notes'] ?? null) ? $_POST['notes'] : []);
            if ($saved) adir_flash('success', 'Saved dates for ' . $saved . ' employee' . ($saved === 1 ? '' : 's') . '.');
            if ($rowErrors) adir_flash('error', 'Not saved: ' . implode(' ', array_slice($rowErrors, 0, 10)) . (count($rowErrors) > 10 ? ' (' . (count($rowErrors) - 10) . ' more)' : ''));
            if (!$saved && !$rowErrors) adir_flash('error', 'Enter at least one date to save.');
            adir_redirect($back);
        } elseif ($action === 'set_status') {
            $status = strtoupper(trim((string) ($_POST['status'] ?? '')));
            $back = $returnContext;
            [$row, $didChange] = adir_set_status($conn, intval($_POST['id'] ?? 0), $status);
            if ($didChange) adir_log($conn, 'STATUS_CHANGE', $row['employee_code'], $row['employee_code'] . ' marked ' . $status . ' (was ' . $row['status'] . ').');
            adir_flash('success', $row['employee_code'] . ' is now ' . $status . '.');
            adir_redirect($back);
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        if($action==='save_entry'){
            $draft=[];foreach(array_keys(adir_fields())as $f)if(isset($_POST[$f])&&is_scalar($_POST[$f]))$draft[$f]=mb_substr((string)$_POST[$f],0,2000);
            $_SESSION[$draftKey]=['id'=>(int)($_POST['id']??0),'values'=>$draft,'created'=>time()];
        }
        error_log('ORDESK Audit Directory: ' . $e->getMessage());
        adir_flash('error', $e instanceof mysqli_sql_exception ? 'Unable to save the Directory change. Check duplicate Employee Codes or contact the system administrator.' : $e->getMessage());
        adir_redirect($back);
    }
}

// Export the same selected criteria, across every matching page.
if($view==='export'&&!$filterErrors) {
    adir_log($conn,'EXPORT',strtoupper(adir_profile()['label']).' DIRECTORY','Exported filtered Directory CSV.');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.str_replace(" ","_",adir_profile()["label"]).'_Directory.csv"');header('Cache-Control: no-store');
    $durationLabels=['Current Tenure','Service Duration','Days Since Resignation','Service Before Transfer','Days Since Transfer'];
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_merge(array_values(adir_fields()),$durationLabels));
    $today=adir_today();
    foreach(adir_filtered_rows($conn,$filters)as $record){
        $values=[];foreach(adir_fields()as $field=>$label)$values[]=(string)($record[$field]??'');
        $durations=adir_durations($record,$today);foreach($durationLabels as $label)$values[]=array_key_exists($label,$durations)?adir_duration_value($label,$durations[$label]):'Not applicable';
        $values=array_map(fn($v)=>preg_match('/^[=+@-]/',$v)?"'".$v:$v,$values);fputcsv($out,$values);
    }fclose($out);exit;
}
if($view==='export')$view='list';
/* ---------------------------------------------------------------- page data */
$success = adir_take_flash('success');
$error = adir_take_flash('error');
$statusFilter=$filters['status'];$q=$filters['q'];
if($view==='dashboard'){$filterErrors=$dashboardErrors;$preferenceSaved=$dashboardSaved;}
if($filterErrors)$error=trim($error.' '.implode(' ',$filterErrors));
if(!$preferenceSaved)$error=trim($error.' Filters could not be remembered. Apply again or contact the system administrator.');
$counts = adir_counts($conn);
$legacyPositions = array_values(array_filter(aper_query($conn,"SELECT position,COUNT(*) total FROM ".adir_t('directory')." WHERE position<>'' GROUP BY position"),fn($r)=>aper_position_review($r['position'])));
$editRow = null;
if (in_array($view,['form','details'],true) && intval($_GET['id'] ?? 0) > 0) {
    $editRow = adir_get($conn, intval($_GET['id']));
    if (!$editRow) { adir_flash('error', 'Directory row not found.'); adir_redirect(['view' => 'list']); }
}
$pageData=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1,'size'=>50];
if($view==='list'&&!$filterErrors)$pageData=adir_filtered_page($conn,$filters,min(1000000,max(1,(int)($_GET['page']??1))));
if($view==='list'&&!$filterErrors&&(int)($_GET['page']??1)>$pageData['pages'])adir_redirect(adir_list_params($filters,$pageData['page']));
$rows=$pageData['rows'];$listContext=adir_list_params($filters,$pageData['page']);
$listQuery=http_build_query($listContext);$exportContext=$listContext;$exportContext['view']='export';unset($exportContext['page']);
$positionOptions=array_values(array_unique(array_merge(aper_positions(),array_column(aper_query($conn,"SELECT DISTINCT position FROM ".adir_t('directory')." WHERE position<>'' ORDER BY position"),'position'),$filters['position']!==''?[$filters['position']]:[])));
$draft=$_SESSION[$draftKey]??null;
if($view==='details'&&!$editRow){adir_flash('error','Directory row not found.');adir_redirect($returnContext);}
if($view==='form')unset($_SESSION[$draftKey]);
if(!is_array($draft)||(int)($draft['id']??-1)!==(int)($editRow['id']??0)||time()-(int)($draft['created']??0)>1800)$draft=null;
$preview = $view === 'import' ? adir_preview_session() : null;
$previewRows = [];
$previewSummary = null;
if ($preview) [$previewRows, $previewSummary] = adir_classify($conn, $preview['rows']);

$backfillRows = $view === 'backfill' ? adir_backfill_rows($conn) : [];
adir_log($conn, 'VIEW', strtoupper(adir_profile()['label']).' DIRECTORY', 'Opened ' . ($view === 'backfill' ? 'Backfill Dates (' . count($backfillRows) . ' employees)' : '') . ($view === 'dashboard' ? 'Dashboard' : '') . ($view === 'backfill' || $view === 'dashboard' ? '' : ($view === 'form' ?($editRow ? 'Edit ' . $editRow['employee_code'] : 'Add New') : ($view === 'import' ? 'Import Excel' . ($preview ? ' (preview)' : '') : 'Directory (status ' . $statusFilter . ($q !== '' ? ', search' : '') . ', ' . count($rows) . ' rows)'))) . '.');

$fieldValue = function ($field) use ($editRow,$draft) {
    if($draft&&array_key_exists($field,$draft['values'])&&($field!=='employee_code'||!$editRow))return (string)$draft['values'][$field];
    if (!$editRow) return '';
    return (string) ($editRow[$field] ?? '');
};
$actionTone = ['NEW' => 'green', 'UPDATE' => 'blue', 'SAME' => 'gray', 'ERROR' => 'red'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=adir_h(adir_profile()['label'])?> Directory | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<!-- patch-v2.706 -->
<!-- patch-v2.707 -->
<!-- patch-v2.710 -->
<!-- patch-v2.712 -->
<!-- patch-v2.713 -->
<!-- patch-v2.714 -->
<!-- patch-v2.722 -->
<!-- patch-v2.723 -->
<!-- patch-v2.724 -->
<!-- patch-v2.726 -->
<!-- patch-v2.727 -->
<!-- patch-v2.728 -->
<!-- patch-v2.731 -->
<!-- patch-v2.732 -->
<!-- patch-v2.733 -->
<!-- patch-v2.735 -->
<!-- patch-v2.757 -->
<meta name="ordesk-build" content="audit_directory V2.727">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/dorm.css?v=2.626">
<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.689">
<link rel="stylesheet" href="assets/charges_dashboard.css?v=2.689">
<link rel="stylesheet" href="assets/charges_overview.css?v=2.689">
<link rel="stylesheet" href="assets/charges_graph_options.css?v=2.689">
<link rel="stylesheet" href="assets/audit_personnel.css?v=2.689">
<link rel="stylesheet" href="assets/audit_directory.css?v=2.736">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.878"><?=aph_assets()?>
</head><body class="audit-directory-page">
<button type="button" class="btn btn-light adir-menu-toggle" data-directory-menu aria-expanded="false">Menu</button>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main <?=$view==='dashboard'?'charges-dashboard-shell':''?>">
<?php if ($success !== ''): ?><div class="alert success"><?php echo adir_h($success); ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error"><?php echo adir_h($error); ?></div><?php endif; ?>

<header class="hero directory-header">
    <div class="directory-heading"><span class="directory-team-icon" aria-hidden="true"><?=sb_icon('users')?></span><div><h1><?=adir_h(adir_profile()['label'])?> Directory</h1><p>Your <?=adir_h(adir_profile()['label'])?> team at a glance.</p></div></div>
    <div class="hero-actions"><a class="btn btn-primary" href="<?=adir_h(adir_url(['view'=>'form','return_context'=>$view==='list'?$listQuery:$returnQuery]))?>">+ Add Employee</a><a class="btn btn-light" href="<?=adir_h(adir_profile()['route'])?>?view=import">Import Excel</a><a class="btn btn-light" href="<?=adir_h(adir_profile()['route'])?>?view=backfill">Backfill Dates</a></div>
</header>
<nav class="workspace-tabs" aria-label="<?=adir_h(adir_profile()['label'])?> Directory">
    <a class="workspace-tab <?=$view==='dashboard'?'active':''?>" <?=$view==='dashboard'?'aria-current="page"':''?> href="<?=adir_h(adir_profile()['route'])?>">Dashboard</a>
    <a class="workspace-tab <?=in_array($view,['list','details','form'],true)?'active':''?>" <?=in_array($view,['list','details','form'],true)?'aria-current="page"':''?> href="<?=adir_h(adir_profile()['route'])?>?view=list">Directory</a>
    <a class="workspace-tab" href="<?=adir_h(adir_profile()['team_route'])?>"><?=adir_h(adir_profile()['team_title'])?></a>
</nav>

<?php if($legacyPositions):?><div class="alert warn">Legacy Positions require authorized review: <?php foreach($legacyPositions as $legacy):?><?=adir_h($legacy['position'])?> (<?=(int)$legacy['total']?> employees). <?php endforeach;?>Review Audit Staff and select Internal or External Clerk. Use Directory and search to review each employee.</div><?php endif;?>
<?php if ($view === 'dashboard'): include __DIR__.'/helpers/audit_directory_dashboard.php'; ?>
<?php elseif ($view === 'list'): ?>
<div class="panel directory-list">
    <div class="section-title"><div><h2>Directory</h2><div class="meta"><?=number_format($pageData['total'])?> matching employees</div></div><a class="btn btn-light" href="<?=adir_h(adir_url($exportContext))?>">Export Directory CSV</a></div>
    <details class="directory-filter" open><summary>Directory Filters</summary>
    <form method="get" class="records-filter" data-directory-search-form><input type="hidden" name="layout" value="<?=adir_h($filters['layout'])?>"><input type="hidden" name="view" value="list"><input type="hidden" name="filters" value="1">
        <div class="form-group"><label for="directorySearch">Search Employee Code or Name</label><input id="directorySearch" name="q" value="<?=adir_h($q)?>" placeholder="Code, name, mobile, email, address" maxlength="80"><button type="button" class="btn btn-light" data-directory-clear>Clear Search</button></div>
        <div class="form-group"><label for="directoryPosition">Position</label><select id="directoryPosition" name="position"><option value="">All Positions</option><option value="__unassigned__" <?=$filters['position']==='__unassigned__'?'selected':''?>>Not Assigned</option><?php foreach(array_diff($positionOptions,['__unassigned__']) as $p):?><option value="<?=adir_h($p)?>" <?=$filters['position']===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directoryStatus">Status</label><select id="directoryStatus" name="status"><?php foreach(['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER','ALL']as $v):?><option value="<?=$v?>" <?=$statusFilter===$v?'selected':''?>><?=$v==='ALL'?'All':$v?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directorySort">Sort By</label><select id="directorySort" name="sort"><?php foreach(adir_sort_options()as $value=>$label):?><option value="<?=$value?>" <?=$filters['sort']===$value?'selected':''?>><?=adir_h($label)?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directoryHiredFrom">Date Hired From</label><input id="directoryHiredFrom" type="date" name="hired_from" value="<?=adir_h($filters['hired_from'])?>"></div>
        <div class="form-group"><label for="directoryHiredTo">Date Hired To</label><input id="directoryHiredTo" type="date" name="hired_to" value="<?=adir_h($filters['hired_to'])?>"></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Apply Filters</button><a class="btn btn-light" href="<?=adir_h(adir_profile()['route'])?>?view=list&amp;reset_filters=1">Reset Filters</a></div>
    </form></details>
    <?php if (!$rows): ?><div class="empty"><?php echo array_sum($counts) === 0 ? 'No directory rows yet. Use Import Excel or Add New.' : 'No employees match these filters.'; ?></div><?php else: ?>
    <?php include __DIR__.'/helpers/audit_directory_cards.php'; ?>
    <div class="directory-table-shell" <?=$filters['layout']!=='table'?'hidden':''?>>
<table class="directory-table"><thead><tr><th>Employee Code</th><th>Employee</th><th>Position</th><th>Date Hired</th><th>Status</th><th>Tenure</th><th>Actions</th></tr></thead><tbody>
    <?php foreach($rows as $r): $isResign=$r['status']!=='ACTIVE';$durations=adir_durations($r);$primaryLabel=array_key_first($durations); ?>
    <tr>
        <td data-label="Employee Code"><strong><?=adir_h($r['employee_code'])?></strong></td>
        <td data-label="Employee"><strong><?=adir_h($r['full_name'])?></strong></td>
        <td data-label="Position"><?=adir_h($r['position']?:'Not Assigned')?><?php if(aper_position_review($r['position'])):?><span class="sub directory-secondary">Position review required</span><?php endif;?></td>
        <td data-label="Date Hired"><?=adir_h(adir_display_date($r['date_hired']))?></td>
        <td data-label="Status"><span class="pill <?=$isResign?'gray':'green'?>"><?=adir_h(['ACTIVE'=>'Active','RESIGN'=>'Resigned','AWOL'=>'AWOL','TERMINATED'=>'Terminated','TRANSFER'=>'Transferred'][$r['status']]??$r['status'])?></span></td>
        <td data-label="Tenure"><?php if($primaryLabel!==null):?><span class="directory-secondary"><?=adir_h($primaryLabel)?></span><span class="directory-duration-value"><?=adir_h(adir_duration_value($primaryLabel,$durations[$primaryLabel]))?></span><?php else:?>Not applicable<?php endif;?></td>
        <td data-label="Actions"><div class="directory-row-actions">
            <a class="btn btn-light" data-profile-open aria-label="View details for <?=adir_h($r['full_name'])?>" href="<?=adir_h(adir_url(['view'=>'details','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">View Profile</a>
            <a class="btn btn-light" aria-label="Edit <?=adir_h($r['full_name'])?>" href="<?=adir_h(adir_url(['view'=>'form','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">Edit</a>
            <form method="post" onsubmit="return confirm(this.dataset.confirm)" data-confirm="<?=adir_h('Mark '.$r['employee_code'].' as '.($isResign?'ACTIVE':'RESIGN').'?')?>"><?=csrf_field()?>
                <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="status" value="<?=$isResign?'ACTIVE':'RESIGN'?>"><input type="hidden" name="return_context" value="<?=adir_h($listQuery)?>">
                <button class="btn <?=$isResign?'btn-success':'btn-danger'?>" type="submit">Mark <?=$isResign?'ACTIVE':'RESIGN'?></button>
            </form>
        </div></td>
    </tr><?php endforeach;?>
    </tbody></table></div>
    <div class="directory-pagination"><span class="meta">Showing <?=number_format(($pageData['page']-1)*$pageData['size']+1)?>–<?=number_format(min($pageData['page']*$pageData['size'],$pageData['total']))?> of <?=number_format($pageData['total'])?></span><nav aria-label="Directory pages"><?php if($pageData['page']>1):?><a class="btn btn-light" href="<?=adir_h(adir_url(adir_list_params($filters,$pageData['page']-1)))?>">Previous</a><?php endif;?><span class="meta">Page <?=$pageData['page']?> of <?=$pageData['pages']?></span><?php if($pageData['page']<$pageData['pages']):?><a class="btn btn-light" href="<?=adir_h(adir_url(adir_list_params($filters,$pageData['page']+1)))?>">Next</a><?php endif;?></nav></div>
    <?php endif; ?>
</div>

<?php elseif($view==='details'): $r=$editRow; ?>
<article class="panel directory-details">
    <div class="section-title"><div class="aph-head"><span class="aph-avatar aph-lg" aria-hidden="true"><?=aph_avatar_inner((int)$r['id'],$r['full_name'],adir_initials($r['full_name']))?></span><div><h2><?=adir_h($r['full_name'])?></h2><p class="meta">Employee Code <?=adir_h($r['employee_code'])?></p></div></div><div class="actions"><a class="btn btn-primary" href="<?=adir_h(adir_url(['view'=>'form','id'=>(int)$r['id'],'return_context'=>$returnQuery]))?>">Edit</a><a class="btn btn-light" href="<?=adir_h(adir_url($returnContext))?>">Back to Directory</a></div></div>
    <?php if(aph_can_write_other()):?><?=aph_form_html('save_employee',(int)$r['id'],$returnQuery)?><?php endif;?><dl class="directory-detail-grid"><?php foreach(adir_fields()as $field=>$label):if(in_array($field,['employee_code','full_name'],true))continue;$value=$r[$field]??'';if(in_array($field,['birth_date','date_hired','resignation_date','transfer_date','awol_date','termination_date'],true))$value=adir_display_date($value);?>
        <div><dt><?=adir_h($label)?></dt><dd><?=nl2br(adir_h((string)$value!==''?(string)$value:($field==='educational_attainment'?'Not provided yet':'Not available')))?></dd></div>
    <?php endforeach;?><?php if(!empty($r['mobile_original'])):?><div><dt>Mobile as first entered</dt><dd><?=adir_h($r['mobile_original'])?></dd></div><?php endif;?></dl>
    <h3>Employment Duration</h3><dl class="directory-detail-grid"><?php $durations=adir_durations($r);foreach($durations as $label=>$value):?><div><dt><?=adir_h($label)?></dt><dd><?=adir_h(adir_duration_value($label,$value))?></dd></div><?php endforeach;?><?php if(!$durations):?><div><dt>Duration</dt><dd>Not applicable</dd></div><?php endif;?></dl>
</article>

<?php elseif ($view === 'form'): ?>
<div class="panel directory-form">
    <div class="section-title"><div><h2><?php echo $editRow ? 'Edit ' . adir_h($editRow['employee_code']) : 'Add Employee'; ?></h2><div class="meta">Mobile numbers: separate two numbers with " - "; a missing leading 0 is added. Company email: one address per line.<?php echo $editRow ? ' Employee Code cannot be changed.' : ''; ?></div></div></div>
    <form method="post" data-busy-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="return_context" value="<?=adir_h($returnQuery)?>"><input type="hidden" name="action" value="save_entry"><input type="hidden" name="id" value="<?php echo $editRow ? intval($editRow['id']) : 0; ?>">
        <div class="dashboard-filter-grid">
            <div class="form-group"><label>Employee Code *</label><input name="employee_code" value="<?php echo adir_h($fieldValue('employee_code')); ?>" maxlength="40" required<?php echo $editRow ? ' readonly' : ''; ?>></div>
            <div class="form-group"><label>Name *</label><input name="full_name" value="<?php echo adir_h($fieldValue('full_name')); ?>" maxlength="160" required></div>
            <div class="form-group"><label>Birth Date</label><input type="date" name="birth_date" value="<?php echo adir_h($fieldValue('birth_date')); ?>"></div>
            <div class="form-group"><label>Mobile Number</label><input name="mobile_number" value="<?php echo adir_h($fieldValue('mobile_number')); ?>" maxlength="120" placeholder="09xxxxxxxxx - 09xxxxxxxxx"></div>
            <div class="form-group"><label for="directoryDateHired">Date Hired</label><input id="directoryDateHired" type="date" name="date_hired" max="<?=adir_today()?>" value="<?php echo adir_h($fieldValue('date_hired')); ?>"></div>
            <div class="form-group"><label>Personal Email</label><input name="personal_email" value="<?php echo adir_h($fieldValue('personal_email')); ?>" maxlength="190"></div>
            <div class="form-group"><label for="personnelPosition">Position</label><?php if(aper_jobs()):?><select id="personnelPosition" name="position"><option value="">Not assigned</option><?php if($editRow && aper_position_review($fieldValue('position'))):?><option value="<?=adir_h($fieldValue('position'))?>" selected><?=adir_h($fieldValue('position'))?> (legacy - review required)</option><?php endif;?><?php foreach(aper_positions() as $p):?><option value="<?=adir_h($p)?>" <?=$fieldValue('position')===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select><?php else:?><input id="personnelPosition" name="position" maxlength="80" value="<?=adir_h($fieldValue('position'))?>" placeholder="e.g. STAFF"><?php endif;?></div>
            <div class="form-group"><label for="directoryEducation">Educational Attainment</label><input id="directoryEducation" name="educational_attainment" maxlength="160" value="<?=adir_h($fieldValue('educational_attainment'))?>" placeholder="e.g. College Graduate, BS Accountancy"><div class="meta">Optional. Leave blank until submitted.</div></div>
            <div class="form-group"><label>Status *</label><select name="status" required><?php foreach (['ACTIVE', 'RESIGN', 'AWOL', 'TERMINATED', 'TRANSFER'] as $s): ?><option<?php echo ($fieldValue('status') ?: 'ACTIVE') === $s ? ' selected' : ''; ?>><?php echo $s; ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Resignation Date</label><input type="date" name="resignation_date" max="<?=adir_today()?>" value="<?php echo adir_h($fieldValue('resignation_date')); ?>"></div>
            <div class="form-group"><label for="directoryTransferDate">Transfer Date</label><input id="directoryTransferDate" type="date" name="transfer_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('transfer_date'))?>"></div>
            <div class="form-group"><label>AWOL Date</label><input type="date" name="awol_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('awol_date'))?>"></div>
            <div class="form-group"><label>Termination Date</label><input type="date" name="termination_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('termination_date'))?>"></div>
            <div class="form-group"><label>Remarks</label><input name="status_remarks" value="<?php echo adir_h($fieldValue('status_remarks')); ?>" maxlength="1000" placeholder="Remarks for any employment status"></div>
            <div class="form-group"><label>Company Email</label><textarea name="company_email" rows="3" maxlength="1000"><?php echo adir_h($fieldValue('company_email')); ?></textarea></div>
            <div class="form-group"><label>Present Address</label><textarea name="present_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('present_address')); ?></textarea></div>
            <div class="form-group"><label>Permanent Address</label><textarea name="permanent_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('permanent_address')); ?></textarea></div>
        </div>
        <?php if ($editRow && $editRow['mobile_original'] !== '' && $editRow['mobile_original'] !== $editRow['mobile_number']): ?><div class="meta">Mobile as first entered: <?php echo adir_h($editRow['mobile_original']); ?></div><?php endif; ?>
        <div class="actions"><button class="btn btn-primary" type="submit"><?php echo $editRow ? 'Save Changes' : 'Add to Directory'; ?></button><a class="btn btn-light" href="<?=adir_h(adir_url($returnContext))?>">Cancel</a></div>
    </form>
</div>

<?php elseif ($view === 'backfill'): ?>
<div class="panel directory-backfill">
    <div class="section-title"><div><h2>Backfill Dates</h2><div class="meta">Employees whose history cannot be placed on the Employee Status Report. Enter the dates you know, then Save. Saved dates are not changed here; use Edit to correct them.</div></div><a class="btn btn-light" href="<?=adir_h(adir_profile()['route'])?>">Back to Dashboard</a></div>
    <?php if (!$backfillRows): ?><div class="empty">All employment dates are recorded.</div><?php else: ?>
    <form method="post" data-busy-submit>
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_backfill">
        <div class="table-wrap"><table class="directory-backfill-table"><thead><tr><th>Employee Code</th><th>Employee</th><th>Status</th><th>Date Hired</th><th>Status Date</th><th>Note</th></tr></thead><tbody>
        <?php foreach ($backfillRows as $item): $r = $item['row']; $id = (int)$r['id']; $endField = adir_end_field((string)$r['status']); ?>
            <tr>
                <td data-label="Employee Code"><strong><?=adir_h($r['employee_code'])?></strong></td>
                <td data-label="Employee"><?=adir_h($r['full_name'])?><span class="directory-secondary"><?=adir_h($r['position']?:'Not Assigned')?></span></td>
                <td data-label="Status"><span class="adir-status adir-status-<?=strtolower((string)$r['status'])?>"><?=adir_h(adir_status_labels()[$r['status']]??$r['status'])?></span></td>
                <td data-label="Date Hired"><?php if ($item['hire']): ?><label class="sr-only" for="bfHire<?=$id?>">Date Hired for <?=adir_h($r['employee_code'])?></label><input id="bfHire<?=$id?>" type="date" name="dates[<?=$id?>][date_hired]" max="<?=adir_today()?>"><?php else: ?><?=adir_h(adir_display_date($r['date_hired']))?><?php endif; ?></td>
                <td data-label="Status Date"><?php if ($item['end']): ?><label for="bfEnd<?=$id?>"><?=adir_h(adir_fields()[$endField] ?? 'Date')?></label><input id="bfEnd<?=$id?>" type="date" name="dates[<?=$id?>][end]" max="<?=adir_today()?>"><?php elseif ($item['return']): ?><label for="bfReturn<?=$id?>">Return to Active</label><input id="bfReturn<?=$id?>" type="date" name="dates[<?=$id?>][return]" max="<?=adir_today()?>"><?php else: ?><?=adir_h($endField ? adir_display_date($r[$endField] ?? null) : '—')?><?php endif; ?></td>
                <td data-label="Note"><input type="text" name="notes[<?=$id?>]" maxlength="255" placeholder="Source of the date (optional)" aria-label="Note for <?=adir_h($r['employee_code'])?>"></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Save Dates</button><span class="meta"><?=number_format(count($backfillRows))?> employees need a date.</span></div>
    </form>
    <?php endif; ?>
</div>

<?php else: /* import */ ?>
<div class="panel">
    <div class="section-title"><div><h2>Import Excel</h2><div class="meta">Select the workbook containing a "PERSONAL INFORMATION" sheet, or a combined workbook with an AUDIT, MIS or ADMIN sheet (the sheet matching this directory is read). Review the preview, then Confirm Import to save. Employee Code matches update existing employees; new codes are added. Blank optional cells keep saved values, and employees missing from the file are kept. .xlsx only, up to 5MB.</div></div></div>
    <form method="post" enctype="multipart/form-data" class="upload" data-busy-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="preview_import">
        <div class="form-group"><label>Directory workbook (.xlsx)</label><input type="file" name="import_file" accept=".xlsx" required></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Read file (Preview)</button></div>
    </form>
</div>

<?php if ($preview && $previewSummary !== null): $saveCount = $previewSummary['new'] + $previewSummary['update']; ?>
<div class="panel">
    <div class="section-title"><div><h2>Preview · <?php echo adir_h($preview['file']); ?></h2><div class="meta">Rows with errors are skipped on Confirm. The preview expires after 30 minutes.</div></div></div>
    <div class="recon">
        <div><label>Rows in file</label><strong><?php echo number_format($previewSummary['total']); ?></strong></div>
        <div><label>New</label><strong><?php echo number_format($previewSummary['new']); ?></strong></div>
        <div><label>To update</label><strong><?php echo number_format($previewSummary['update']); ?></strong></div>
        <div><label>No change</label><strong><?php echo number_format($previewSummary['same']); ?></strong></div>
        <div><label>Errors (skipped)</label><strong><?php echo number_format($previewSummary['error']); ?></strong></div>
    </div>
    <?php foreach ((array) $preview['warnings'] as $warning): ?><div class="alert warn"><?php echo adir_h($warning); ?></div><?php endforeach; ?>
    <div class="table-wrap"><table><thead><tr><th class="num">Row</th><th>Result</th><th>Employee Code</th><th>Name</th><th>Position</th><th>Education</th><th>Mobile</th><th>Company Email</th><th>Status</th><th>Remarks</th><th>Details</th></tr></thead><tbody>
    <?php foreach ($previewRows as $r): $d = $r['data']; $r['notes'][]='Position: '.($d['position']?:'keep existing / not assigned').'; Remarks: '.($d['status_remarks']?:'keep existing'); ?>
        <tr>
            <td class="num"><?php echo intval($r['row']); ?></td>
            <td><span class="pill <?php echo $actionTone[$r['action']] ?? 'gray'; ?>"><?php echo adir_h($r['action']); ?></span></td>
            <td><strong><?php echo adir_h($d['employee_code'] ?: '—'); ?></strong></td>
            <td><?php echo adir_h($d['full_name'] ?: '—'); ?></td>
            <td><?=adir_h($d['position'] ?: 'Not assigned')?></td>
            <td><?=adir_h($d['educational_attainment'] !== '' ? $d['educational_attainment'] : '—')?></td>
            <td><?php echo $d['mobile_number'] !== '' ? str_replace(' - ', '<br>', adir_h($d['mobile_number'])) : '—'; ?><?php if ($d['mobile_original'] !== '' && $d['mobile_original'] !== $d['mobile_number']): ?><div class="sub">File: <?php echo adir_h($d['mobile_original']); ?></div><?php endif; ?></td>
            <td><?php echo $d['company_email'] !== '' ? nl2br(adir_h($d['company_email'])) : '—'; ?></td>
            <td><?php echo adir_h($d['status'] ?: 'Keep existing'); ?></td>
            <td><?=adir_h($d['status_remarks'] ?: 'Keep existing')?></td>
            <td>
                <?php if ($r['errors']): ?><div><strong>Error:</strong> <?php echo adir_h(implode('; ', $r['errors'])); ?></div><?php endif; ?>
                <?php if ($r['action'] === 'UPDATE'): ?><div class="sub">Changes: <?php echo adir_h(implode(', ', array_map(function ($f) { return adir_fields()[$f] ?? ($f === 'status_remarks' ? 'Remarks' : $f); }, $r['changed']))); ?></div><?php endif; ?>
                <?php if ($r['notes']): ?><div class="sub"><?php echo adir_h(implode('; ', $r['notes'])); ?></div><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <div class="actions">
        <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="confirm_import"><input type="hidden" name="token" value="<?php echo adir_h($preview['token']); ?>"><button class="btn btn-success" type="submit"<?php echo $saveCount === 0 ? ' disabled' : ''; ?>>Confirm Import (<?php echo number_format($saveCount); ?> to save)</button></form>
        <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="discard_import"><button class="btn btn-light" type="submit">Discard</button></form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
</div>
<script src="assets/dorm.js?v=2.623" defer></script>
<script src="assets/dashboard_prefs.js?v=2.675" defer></script>
<?php if($view==='dashboard'):?><script src="assets/dashboard_table_totals.js?v=2.689" defer></script><script src="assets/charges_overview.js?v=2.909" defer></script><script src="assets/dashboard_report_export.js?v=2.965" defer></script><?php endif;?>
<dialog class="adir-profile-drawer" data-profile-drawer aria-labelledby="adirProfileTitle"><div class="adir-drawer-header"><h2 id="adirProfileTitle">Employee Profile</h2><button type="button" class="btn btn-light" data-profile-close aria-label="Close employee profile">Close</button></div><div data-profile-content></div></dialog>
<script src="assets/audit_directory_insights.js?v=2.966" defer></script>
</body></html>

