<?php
/* Static check: php tasks/profile-photo-sidebar-jd/check.php  (no DB, no browser, writes nothing) */
$root = dirname(__DIR__, 2); $fail = 0;
function ok($c, $m) { global $fail; echo ($c ? 'PASS ' : 'FAIL ').$m."\n"; if (!$c) $fail++; }
require_once $root.'/helpers/audit_profile_photos.php';

ok(aph_sidebar_photo_url(null) === '', 'sidebar helper returns empty without a connection and never throws');
$_SESSION = [];
ok(function_exists('aph_sidebar_photo_url'), 'helper defined');

$jobs = aper_jobs(); $pos = array_key_first($jobs); $j = $jobs[$pos];
$html = aper_employee_profile_html(['position' => $pos, 'employee_code' => '<script>x</script>']);
ok(strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false, 'employee data is escaped');
$n = count($j['duties']);
ok(strpos($html, '>'.$n.($n === 1 ? ' duty' : ' duties').'<') !== false, "duty count badge shows $n");
ok(substr_count($html, 'data-jd-item') === $n, 'one row per duty');
ok(substr_count($html, 'class="jd-num"') === count($j['primary_functions']), 'one numbered card per primary function');
ok(!preg_match('~<p>\d+\.\s~', $html), 'primary function text has no leading "N." prefix');
ok(strpos($html, 'data-jd-search') !== false && strpos($html, 'aria-live="polite"') !== false, 'search + live region present');
ok(strpos(aper_employee_profile_html(['position' => 'Nonexistent', 'employee_code' => '1']), 'No Job Description is available') !== false, 'unknown position fallback renders');

$sb = file_get_contents($root.'/sidebar.php');
ok(strpos($sb, 'sb-avatar-img') !== false && strpos($sb, 'onerror="this.remove()"') !== false, 'sidebar avatar img with icon fallback');
$css = file_get_contents($root.'/assets/audit_profile_photos.css'); $prof = file_get_contents($root.'/profile.php');
ok(strpos($css, '.jd-duty') !== false && strpos($prof, '.personnel-facts') === false, 'JD css lives once in asset file');
ok(strpos(aph_assets(), 'v=20261110') !== false, 'asset version bumped');
exit($fail ? 1 : 0);
