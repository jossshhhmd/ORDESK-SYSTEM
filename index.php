<?php
/* V2.1115 Clean URLs: the server sends a path with no matching file here (Nginx try_files; XAMPP .htaccess).
   /page runs page.php. Only root pages: the name pattern blocks folders, dots and traversal. */
$__base = rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/') . '/';
$__path = explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[0];
$__page = strpos($__path, $__base) === 0 ? substr($__path, strlen($__base)) : '';
if ($__page === 'index' || !preg_match('/^[A-Za-z0-9_-]+$/D', $__page) || !is_file(__DIR__ . "/$__page.php")) {
    http_response_code(404);
    // 404.php links its assets relatively, so it only renders correctly one level deep.
    if (strpos($__page, '/') !== false) exit('404 Not Found');
    require __DIR__ . '/404.php';
    exit;
}
// Pages and guards read these to know which page is running.
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . DIRECTORY_SEPARATOR . "$__page.php";
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $__base . "$__page.php";
chdir(__DIR__);
require $_SERVER['SCRIPT_FILENAME']; // top level on purpose: pages use globals
