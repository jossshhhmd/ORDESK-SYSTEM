<?php
/* V2.717: Permit Files, preserving the PERMIT_FILES URL/permission and private uploads. */
require_once __DIR__.'/helpers/bootstrap.php';ordesk_start_session();
// Keep PHP diagnostics in the log so JSON clients receive a parseable response.
if (isset($_GET['data']) || isset($_GET['bulk_targets']) || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') ini_set('display_errors', '0');
require_once __DIR__.'/config/database.php';require_once __DIR__.'/helpers/access.php';require_once __DIR__.'/helpers/security.php';require_once __DIR__.'/helpers/upload.php';require_once __DIR__.'/helpers/permit_files.php';require_once __DIR__.'/helpers/branch_records.php';require_once __DIR__.'/helpers/branch_exchange.php';require_once __DIR__.'/helpers/branch_bulk.php';
ordesk_require_module_access('PERMIT_FILES','Permit Files is available to Admin Office and System Admin accounts only.');
header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');
function br_json($value,$status=200){http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
$method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
if($method==='POST'){
    ordesk_require_module_manage_on_post('PERMIT_FILES');
    $limit=permit_files_ini_bytes(ini_get('post_max_size'));if($limit>0&&(int)($_SERVER['CONTENT_LENGTH']??0)>$limit)br_json(['ok'=>false,'message'=>'The upload request is too large.'],413);
    require_csrf_for_post();
    try{
        $actor=(int)$_SESSION['user_id'];
        switch($_POST['action']??''){
            case 'save_record':$key=br_save_record($conn,$_POST,$_FILES,$actor);break;
            case 'create_record':$key=br_create_record($conn,$_POST,$_FILES,$actor);break;
            case 'save_document_expiry':$key=br_save_document_expiry($conn,$_POST,$actor);break;
            case 'edit_details':$key=br_edit_details($conn,$_POST,$actor);break;
            case 'delete_document':$key=br_delete_document($conn,$_POST,$actor);break;
            case 'delete_record':$key=br_delete_record($conn,$_POST,$actor);break;
            case 'bulk_preview':br_json(br_bulk_preview($conn,$_POST));break;
            case 'bulk_upload_file':br_json(br_bulk_upload_one($conn,$_POST,$_FILES,$actor));break;
            case 'upload_attachment':$key=br_upload($conn,$_POST,$_FILES,$actor);break;
            case 'preview_import':br_json(br_exchange_preview($conn,$_FILES));break;
            case 'save_template':$key=br_save_template($conn,$_POST,$actor);break;
            default:br_json(['ok'=>false,'message'=>'Unknown Permit Files action.'],400);
        }
        br_json(['ok'=>true,'key'=>$key,'message'=>'Saved successfully.']);
    }catch(BranchRecordConflict $e){br_json(['ok'=>false,'message'=>$e->getMessage()],409);}
    catch(InvalidArgumentException $e){br_json(['ok'=>false,'message'=>$e->getMessage()],422);}
    catch(Throwable $e){error_log('BRANCH_RECORDS: '.$e->getMessage());br_json(['ok'=>false,'message'=>'The change could not be saved. Check storage setup and try again.'],500);}
}
if(!in_array($method,['GET','HEAD'],true)){header('Allow: GET, HEAD, POST');br_json(['ok'=>false,'message'=>'Method not allowed.'],405);}
if(isset($_GET['attachment'])||isset($_GET['document'])||isset($_GET['file'])){
    if(isset($_GET['attachment']))$document=br_resolve_attachment($conn,$_GET['attachment'],$_GET['record']??null);
    else{$record=permit_files_scoped_record($_GET['permit']??null,$_GET['company']??null,$_GET['area']??null);$document=$record?permit_files_resolve_document($conn,$record,$_GET['document']??null):null;}
    if(!$document||br_document_deleted($conn,basename($document['path']))||!is_file($document['path'])||!is_readable($document['path']))ordesk_not_found('Document not found.');
    $inline=$document['viewable']&&($_GET['download']??'')!=='1';
    header('Content-Type: '.($document['mime']?:'application/octet-stream'));header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="document.'.strtolower(pathinfo($document['name'],PATHINFO_EXTENSION)).'"; filename*=UTF-8\'\''.rawurlencode($document['name']));
    header('Content-Length: '.filesize($document['path']));session_write_close();if($method!=='HEAD')readfile($document['path']);exit;
}
if(isset($_GET['bulk_targets'])){
    try{br_json(br_bulk_context($conn,br_text($_GET,'branch_key',64,true)));}catch(BranchRecordConflict $e){br_json(['ok'=>false,'message'=>$e->getMessage()],409);}catch(InvalidArgumentException $e){br_json(['ok'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('BR_BULK: '.$e->getMessage());br_json(['ok'=>false,'message'=>'Current records could not be loaded. Contact the administrator.'],500);}
}
if(isset($_GET['data'])){
    try{br_json(br_data($conn));}catch(Throwable $e){error_log('BRANCH_RECORDS data: '.$e->getMessage());br_json(['ok'=>false,'message'=>'Permit Files could not be loaded.'],500);}
}
$mode=$_GET['mode']??'overview';if(!is_string($mode)||!in_array($mode,['overview','add','bulk','files','history','exchange'],true))$mode='overview';
$titles=['overview'=>'Dashboard','add'=>'New Entry','bulk'=>'Bulk Entry','files'=>'Records','history'=>'Records','exchange'=>'Import/Export Excel'];
?>
<!doctype html><html lang="en"><head>
<!-- patch-v2.751 | Records and Dashboard No file/document filter -->
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Permit Files | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608"><link rel="stylesheet" href="assets/permit_files.css?v=2.715"><link rel="stylesheet" href="assets/branch_records.css?v=2.743"><script src="assets/branch_records.js?v=2.751" defer></script>
<link rel="stylesheet" href="assets/branch_bulk.css?v=2.746"><script src="assets/branch_bulk.js?v=2.749" defer></script>
</head><body data-br-mode="<?php echo $mode; ?>">
<?php include __DIR__.'/sidebar.php'; ?>
<main class="main pf-main br-main">
<header class="br-page-header"><div><span class="pf-overline">PERMIT FILES</span><h1><?php echo $titles[$mode]; ?></h1><p>Branch information, yearly documents and supporting files in one place.</p></div><div class="pf-actions"><button type="button" class="pf-btn" id="brRefresh">Refresh</button><?php if($mode==='overview'): ?><button type="button" class="pf-btn primary" id="brReport">Download Report</button><?php endif; ?></div></header>
<p id="brMessage" class="br-message" role="status" aria-live="polite">Loading Permit Files…</p>
<div id="brSetup" class="pf-error" hidden>Permit Files installation is incomplete. Contact the administrator; existing uploaded files remain readable.</div>
<?php if(!in_array($mode,['add','files','bulk'],true)): ?>
<details class="br-card br-filters" open><summary>Filters</summary><div class="br-form-grid">
<label>Branch name<select id="brFilterBranch"><option value="">All branches</option></select></label>
<label>Area<select id="brFilterArea"><option value="">All areas</option></select></label>
<label>Legal company<select id="brFilterCompany"><option value="">All legal companies</option></select></label>
<label <?php if($mode==='history') echo 'hidden'; ?>>Document type<select id="brFilterType"><option value="">All document types</option></select></label>
<label <?php if($mode==='history') echo 'hidden'; ?>>Year<select id="brFilterYear"><option value="">All years</option><option value="unknown">Year not set</option></select></label>
<button type="button" class="pf-btn" id="brClearFilters">Clear filters</button></div></details>
<?php endif; ?>
<?php if($mode==='files'): ?><section class="br-card br-area-picker"><div class="br-form-grid"><label>Branch name<select id="brFilterBranch"><option value="">Choose a branch</option></select></label><label>Area<select id="brFilterArea"><option value="">Choose an area</option></select></label><label>Legal company<select id="brFilterCompany"><option value="">Choose a legal company</option></select></label></div><input id="brFilterYear" type="hidden" value=""><input id="brFilterType" type="hidden" value=""><div id="brFileTypes" class="br-file-years" hidden></div><div id="brFileYears" class="br-file-years" hidden></div><p class="br-muted-note">Choose a legal company or branch, then select a permit card to see only its details and files. Year filtering is optional.</p></section><?php endif; ?>
<section id="brContent" aria-live="polite"><p class="pf-empty">Loading…</p></section>

</main>
<dialog id="brUpload" class="pf-upload-dialog" aria-labelledby="brUploadTitle"><div class="pf-dialog-head"><h2 id="brUploadTitle">Add File / Document</h2><button type="button" class="pf-btn" data-br-close="brUpload">Close</button></div>
<form id="brUploadForm"><input type="hidden" name="action" value="upload_attachment"><input type="hidden" name="record_key" id="brUploadKey"><input type="hidden" name="csrf_token">
<p id="brUploadContext" class="pf-muted"></p><label>Permit / document type<input name="permit_type" readonly></label><label>File title<input name="document_name" maxlength="160" required></label><label>Year<input name="attachment_year" type="number" min="1900" max="2199" required></label><label id="brUploadPeriodWrap" hidden>New record period<select name="record_period"><option value="past">Past</option><option value="current" selected>Current</option><option value="upcoming">Upcoming</option></select></label><label>File<input data-ordesk-file-preview="off" type="file" name="document" required><span class="br-upload-rules pf-muted"></span></label><label>Description (optional)<textarea name="description" rows="3" maxlength="1000"></textarea></label><p class="br-form-error" role="alert"></p><button type="submit" class="pf-btn primary">Upload file</button>
</form></dialog>
<dialog id="brPreviewInfo" class="pf-upload-dialog br-preview-dialog" aria-labelledby="brPreviewTitle"><h2 id="brPreviewTitle">File preview</h2><div id="brPreviewBody"></div><div class="pf-actions"><a class="pf-btn" id="brOfficeDownload" href="#">Download</a><button class="pf-btn" type="button" data-br-close="brPreviewInfo">Close</button></div></dialog>
</body></html>
