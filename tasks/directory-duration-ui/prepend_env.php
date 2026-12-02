<?php
/* auto_prepend_file for the render test servers: fakes a login from env ORDESK_TEST_USER (JSON). Fixture DB only. */
$j = json_decode((string)getenv('ORDESK_TEST_USER'), true);
if (is_array($j)) {
    session_save_path(sys_get_temp_dir()); session_name('ORDESKSESSID'); session_id('chkdur' . md5(json_encode($j)));
    session_start(); foreach ($j as $k => $v) $_SESSION[$k] = $v; $_SESSION['csrf_token'] = 'testcsrf';
}
