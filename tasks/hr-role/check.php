<?php
/* HR role boundary: no DB needed (the HR rules return before any query). Run: php tasks/hr-role/check.php */
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 2);
$_SESSION = ['user_id' => 5, 'role' => 'STAFF', 'department' => 'HR', 'email' => 'hr@example.invalid'];
require $root . '/helpers/access.php';

$fail = 0;
function t($name, $ok) { global $fail; if (!$ok) { $fail++; echo "FAIL $name\n"; } }

t('old HR staff read as HR', ordesk_raw_role() === 'HR');
t('HR is not HR-department staff any more', !ordesk_is_staff_department(['HR']));
$want = ['CEO_APPROVALS' => 'MANAGE', 'LOG_APPROVALS' => 'MANAGE', 'ADMIN_TICKETS' => 'MANAGE', 'SYSTEM_SUPPORT' => 'VIEW'];
foreach (array_unique(array_merge(array_keys(ordesk_module_catalog()), array_keys($want))) as $m) {
    $got = ordesk_module_access_level($m);
    t("$m = $got", $got === ($want[$m] ?? 'NONE'));
}
t('HR ignores custom rows', !ordesk_user_has_custom_module_access());

/* Extra modules (2026-12-22). Saved rows are faked through the request cache, so still no DB. */
$rows = function ($r) { $GLOBALS['ordesk_module_access_cache'][5] = $r; };
$levels = function () { $o = []; foreach (array_keys(ordesk_module_catalog()) as $m) { $l = ordesk_module_access_level($m); if ($l !== 'NONE') $o[$m] = $l; } return $o; };
$_SESSION['role'] = 'HR';
$fixed = $levels();
$rows(['STOCK_REQUESTS' => 'MANAGE', 'INVENTORY' => 'NONE', 'DORM' => 'VIEW']); // converted account with old rows
t('HR old rows stay inert', $levels() === $fixed && !ordesk_user_added_modules());
$rows(['STOCK_REQUESTS' => 'MANAGE', 'REPORTS' => 'VIEW', 'HR_REQUESTS' => 'MANAGE', 'ACCOUNTING_CALENDAR' => 'MANAGE', 'ACCOUNTING_CONTRACTS' => 'MANAGE', 'USER_CONTROL' => 'MANAGE', 'INVENTORY' => 'MANAGE']);
t('User Control is never an extra', !ordesk_module_grantable('USER_CONTROL'));
t('HR extras add to the defaults', $levels() == array_replace($fixed, ['STOCK_REQUESTS' => 'MANAGE', 'REPORTS' => 'VIEW']) && ordesk_module_access_level('ADMIN_TICKETS') === 'MANAGE');
t('HR added list', array_keys(ordesk_user_added_modules()) === ['STOCK_REQUESTS', 'REPORTS']);
t('HR with extras is not restricted', !ordesk_user_has_custom_module_access());
$_SESSION['role'] = 'STAFF'; $_SESSION['department'] = 'PRODUCTION'; $rows([]);
$plain = $levels();
$rows(['ACCOUNTING_PAYMENTS' => 'VIEW', 'DORM' => 'VIEW']);
t('extra never downgrades a role default', ordesk_module_access_level('ACCOUNTING_PAYMENTS') === 'MANAGE');
t('extra opens only itself', $levels() == array_replace($plain, ['DORM' => 'VIEW']) && array_keys(ordesk_user_added_modules()) === ['DORM']);
$rows(['STOCK_REQUESTS' => 'VIEW', 'DORM' => 'NONE']);
t('old style account stays restricted', ordesk_user_has_custom_module_access() && ordesk_module_access_level('DORM') === 'NONE' && ordesk_module_access_level('STOCK_REQUESTS') === 'VIEW' && !ordesk_user_added_modules());
$rows([]);

$_SESSION['role'] = 'RETAIL'; $_SESSION['department'] = 'RETAIL'; $_SESSION['branch'] = 'OGAL';
t('branch HR Requests closed', ordesk_module_access_level('HR_REQUESTS') === 'NONE');
$_SESSION['role'] = 'ADMIN';
t('admin keeps old HR records', ordesk_module_access_level('HR_REQUESTS') !== 'NONE');
$_SESSION['role'] = 'HR'; $_SESSION['department'] = 'HR'; $_SESSION['branch'] = '';
require $root . '/helpers/charges_monitoring.php';
t('HR has no Charges actor', acm_actor()['kind'] === '');
echo $fail ? "$fail failed\n" : "PASS\n";
exit($fail ? 1 : 0);
