<?php
/* check_http.php helper (auto_prepend_file for its private php -S server). Fakes a login per request from header X-Test-User (JSON).
   Only ever started against a fixture DB by check_http.php. */
$j = json_decode((string)($_SERVER['HTTP_X_TEST_USER'] ?? ''), true);
if (is_array($j)) {
    session_save_path(sys_get_temp_dir());
    session_name('ORDESKSESSID');
    session_id('chkhttp' . md5(json_encode($j)));
    session_start();
    foreach ($j as $k => $v) $_SESSION[$k] = $v;
    $_SESSION['csrf_token'] = 'testcsrf';
}
