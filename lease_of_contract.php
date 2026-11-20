<?php
/* V2.717: Lease of Contract with protected branch-linked documents. */
require_once __DIR__.'/helpers/bootstrap.php';ordesk_start_session();
require_once __DIR__.'/config/database.php';require_once __DIR__.'/helpers/access.php';require_once __DIR__.'/helpers/security.php';require_once __DIR__.'/helpers/upload.php';require_once __DIR__.'/helpers/permit_files.php';require_once __DIR__.'/helpers/branch_records.php';require_once __DIR__.'/helpers/lease_contracts.php';
ordesk_require_module_access('PERMIT_FILES','Lease of Contract is available to Admin Office and System Admin accounts only.');
header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');
function lc_json($value,$status=200){http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
$method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
if($method==='POST'){
    ordesk_require_module_manage_on_post('PERMIT_FILES');$limit=permit_files_ini_bytes(ini_get('post_max_size'));if($limit>0&&(int)($_SERVER['CONTENT_LENGTH']??0)>$limit)lc_json(['ok'=>false,'message'=>'The upload request is too large.'],413);
    require_csrf_for_post();
    try{$actor=(int)$_SESSION['user_id'];switch($_POST['action']??''){
        case 'save_lease':$id=lc_save($conn,$_POST,$_FILES,$actor);break;
        case 'upload_attachment':$id=lc_upload($conn,$_POST,$_FILES,$actor);break;
        default:lc_json(['ok'=>false,'message'=>'Unknown lease action.'],400);
    }lc_json(['ok'=>true,'id'=>$id,'message'=>'Saved successfully.']);}
    catch(BranchRecordConflict $e){lc_json(['ok'=>false,'message'=>$e->getMessage()],409);}
    catch(InvalidArgumentException $e){lc_json(['ok'=>false,'message'=>$e->getMessage()],422);}
    catch(Throwable $e){error_log('LEASE_OF_CONTRACT: '.$e->getMessage());lc_json(['ok'=>false,'message'=>'The lease could not be saved. Please try again.'],500);}
}
if(!in_array($method,['GET','HEAD'],true)){header('Allow: GET, HEAD, POST');lc_json(['ok'=>false,'message'=>'Method not allowed.'],405);}
if(isset($_GET['attachment'])){
    $document=lc_resolve_attachment($conn,$_GET['attachment'],$_GET['record']??null);
    if(!$document||!is_file($document['path'])||!is_readable($document['path']))ordesk_not_found('Lease document not found.');
    $inline=$document['viewable']&&($_GET['download']??'')!=='1';header('Content-Type: '.($document['mime']?:'application/octet-stream'));header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="lease-document.'.strtolower(pathinfo($document['name'],PATHINFO_EXTENSION)).'"; filename*=UTF-8\'\''.rawurlencode($document['name']));
    header('Content-Length: '.filesize($document['path']));session_write_close();if($method!=='HEAD')readfile($document['path']);exit;
}
if(isset($_GET['data'])){try{lc_json(lc_data($conn));}catch(Throwable $e){error_log('LEASE_OF_CONTRACT data: '.$e->getMessage());lc_json(['ok'=>false,'message'=>'Lease information could not be loaded.'],500);}}
?>
<!doctype html><html lang="en"><head>
<!-- patch-v2.718 | Lease branch details displayed once -->
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Lease of Contract | Administrative Documents | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608"><link rel="stylesheet" href="assets/permit_files.css?v=2.715"><link rel="stylesheet" href="assets/branch_records.css?v=2.918"><link rel="stylesheet" href="assets/lease_contracts.css?v=2.717"><script src="assets/lease_contracts.js?v=2.719" defer></script>
</head><body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="main pf-main br-main lc-main">
<header class="br-page-header"><div><p class="pf-overline">ADMINISTRATIVE DOCUMENTS · PROPERTIES</p><h1>Lease of Contract</h1><p>Branch information, lease contacts and supporting documents in one place.</p></div><button type="button" class="pf-btn" id="lcRefresh">Refresh</button></header>
<p id="lcMessage" class="br-message" role="status" aria-live="polite">Loading lease information…</p>
<div id="lcSetup" class="pf-error" hidden>Lease installation is incomplete. Contact the administrator; existing files remain protected.</div>
<section class="br-card"><div class="br-form-grid"><label>Branch name<select id="lcBranch"><option value="">Choose a branch</option></select></label><label>Area<input id="lcArea" readonly placeholder="Select a branch"></label><label>Company name<input id="lcCompany" readonly placeholder="Select a branch"></label></div></section>
<section id="lcContent" aria-live="polite"><p class="pf-empty">Choose a branch to see its saved branch and lease information.</p></section>
</main>
<dialog id="lcUpload" class="pf-upload-dialog" aria-labelledby="lcUploadTitle"><div class="pf-dialog-head"><h2 id="lcUploadTitle">Add File / Document</h2><button type="button" class="pf-btn" data-lc-close="lcUpload">Close</button></div><form id="lcUploadForm"><input type="hidden" name="action" value="upload_attachment"><input type="hidden" name="record_id"><input type="hidden" name="csrf_token"><p id="lcUploadContext" class="pf-muted"></p><label>Document Name<input name="document_name" maxlength="160" required value="Lease of Contract"></label><label>Year<input name="attachment_year" type="number" min="1900" max="2199" readonly required></label><label>File<input type="file" name="document" required><span class="lc-upload-rules pf-muted"></span></label><label>Description (optional)<textarea name="description" rows="3" maxlength="1000"></textarea></label><p class="br-form-error" role="alert"></p><button type="submit" class="pf-btn primary">Upload file</button></form></dialog>
<dialog id="lcPreview" class="pf-upload-dialog br-preview-dialog" aria-labelledby="lcPreviewTitle"><h2 id="lcPreviewTitle">Document preview</h2><div id="lcPreviewBody"></div><div class="pf-actions"><a class="pf-btn" id="lcPreviewDownload" href="#">Download</a><button type="button" class="pf-btn" data-lc-close="lcPreview">Close</button></div></dialog>
</body></html>
