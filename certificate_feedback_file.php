<?php
/* V2.1010: guarded Certificate Request feedback photo (stored outside the web root). */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/stock_requests.php';
require_once __DIR__.'/helpers/certificate_requests.php';
ordesk_require_login();
ordesk_require_module_access('STOCK_REQUESTS');
if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
try {
    $request=certificate_ready($conn)?certificate_get($conn,(int)($_GET['id']??0)):null;
    // Branch = own branch only, Stock Control/Admin = all, everyone else (Audit) = 404.
    if (!$request || !bfi_can_view($request)) throw new RuntimeException('Unavailable');
    $stored=basename((string)$request['feedback_file_stored']);
    if (!preg_match('/\A[a-f0-9]{48}\.(jpg|jpeg|png|webp)\z/D',$stored)) throw new RuntimeException('Unavailable');
    $path=certificate_storage_dir().'/'.$stored;
    if (!is_file($path)) throw new RuntimeException('Unavailable');
    $mime=in_array((string)$request['feedback_file_mime'],['image/jpeg','image/png','image/webp'],true)?(string)$request['feedback_file_mime']:'application/octet-stream';
    header('Content-Type: '.$mime);
    header('Content-Length: '.filesize($path));
    header('Content-Disposition: inline; filename="certificate-feedback.'.pathinfo($path,PATHINFO_EXTENSION).'"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    session_write_close();
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') readfile($path);
} catch(Throwable $e) { http_response_code(404); echo 'Feedback photo is unavailable.'; }
