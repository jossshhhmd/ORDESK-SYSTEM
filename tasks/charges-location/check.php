<?php
// T8: pure-function check for Charges location rules. No DB, no session.
require_once __DIR__ . '/../../helpers/charges_monitoring.php';

$fail = 0;
function ok($name, $cond) { global $fail; echo ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$cond) $fail++; }
function throws(callable $f) { try { $f(); } catch (Exception $e) { return true; } return false; }

$staff = ['kind' => 'ADMIN', 'branch' => ''];
$retail = ['kind' => 'RETAIL', 'branch' => 'ASIA'];
$res = function ($a, $loc, $dept, $sec, $area, $br, $grp = '', $ex = null) { return acm_resolve_location($a, $loc, $dept, $sec, $area, $br, $grp, $ex); };

// 1. HO
$r = $res($staff, 'HO', 'MANPOWER PLANNING', 'AUDIT', '', '');
ok('1a HO MANPOWER PLANNING/AUDIT -> H.O/AUDIT', $r['area'] === 'H.O' && $r['branch'] === 'AUDIT');
$r = $res($staff, 'HO', 'HR', '', '', '');
ok('1b HO HR blank section -> H.O/HR', $r['area'] === 'H.O' && $r['branch'] === 'HR');
ok('1c HO MANPOWER PLANNING + section HR throws', throws(function () use ($res, $staff) { $res($staff, 'HO', 'MANPOWER PLANNING', 'HR', '', ''); }));

// 2. Rejects
ok('2a Retail MM1 + branch of another area (ANGO=MM3) throws', throws(function () use ($res, $staff) { $res($staff, 'RETAIL', '', '', 'MM1', 'ANGO'); }));
ok('2b Retail new row MIS/MP throws', throws(function () use ($res, $staff) { $res($staff, 'RETAIL', '', '', 'MP', 'MIS'); }));
ok('2c RETAIL actor + HO throws', throws(function () use ($res, $retail) { $res($retail, 'HO', 'HR', '', '', ''); }));
ok('2d missing location throws', throws(function () use ($res, $staff) { $res($staff, '', 'HR', '', '', ''); }));
$r = $res($staff, 'RETAIL', '', '', 'MM1', 'ASIA');
ok('2e control: Retail MM1/ASIA resolves', $r['area'] === 'MM1' && $r['branch'] === 'ASIA');

// 3. Old row + lists
$old = ['branch_section' => 'MIS', 'area_ho' => 'MP'];
$r = $res($staff, 'RETAIL', '', '', 'MP', 'MIS', '', $old);
ok('3a existing MIS/MP posted unchanged passes', $r['area'] === 'MP' && $r['branch'] === 'MIS' && $r['company'] === null);
ok('3b MANPOWER PLANNING sections = MIS, AUDIT, ADMIN OFFICE, PMMD', (acm_ho_departments()['MANPOWER PLANNING'] ?? null) === ['MIS', 'AUDIT', 'ADMIN OFFICE', 'PMMD']);
ok('3c retail areas exclude MP/FINANCE/MARKETING/IM/ONLINE', !array_intersect(acm_retail_areas(), ['MP', 'FINANCE', 'MARKETING', 'IM', 'ONLINE']));

echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
