<?php
/* V2.699: retained evidence reads are independent of activation/review setup. */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/stock_requests.php';
require_once __DIR__.'/helpers/barcode_requests.php';
require_once __DIR__.'/helpers/barcode_feedback.php';
ordesk_require_login();
ordesk_require_module_access('STOCK_REQUESTS');
if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
try {
    $photo=bfi_rows($conn,'SELECT p.*,s.request_id FROM barcode_feedback_photos p JOIN barcode_feedback_submissions s ON s.id=p.submission_id WHERE p.id=?','i',(int)($_GET['id']??0))[0]??null;
    $request=$photo?barcode_get($conn,$photo['request_id']):null;
    if (!$request || !bfi_can_view($request)) throw new RuntimeException('Unavailable');
    if (!preg_match('/\A[a-f0-9]{48}\.(jpg|jpeg|png|webp)\z/D',$photo['stored_name'])) throw new RuntimeException('Unavailable');
    $path=bfi_storage().'/'.$photo['stored_name'];
    if (!is_file($path)) throw new RuntimeException('Unavailable');
    header('Content-Type: '.$photo['mime']);
    header('Content-Length: '.filesize($path));
    header('Content-Disposition: inline; filename="installation-photo.'.pathinfo($path,PATHINFO_EXTENSION).'"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    session_write_close();
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') readfile($path);
} catch(Throwable $e) { http_response_code(404); echo 'Installation photo is unavailable.'; }
