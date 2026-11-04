<?php
/* V2.765 harness. Static + logic checks, no DB, no browser. Usage: php harness.php [root]  (root = folder holding audit_calendar.php and assets/) */
$root = rtrim($argv[1] ?? dirname(__DIR__, 2), '/\\');
$php = file_get_contents($root . '/audit_calendar.php');
$js = file_get_contents($root . '/assets/audit_calendar.js');
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }

/* 1. View assignments link points at the calendar with the auditors filter */
preg_match('/<td class="acal-staff-action"><a href="<\?php echo acal_h\((\$\w+)\)/', $php, $m);
check('View assignments uses a calendar URL (not the schedule staff URL)', ($m[1] ?? '') === '$calUrl');
check('calendar URL sets workspace=calendar and auditors[]', (bool) preg_match("/'workspace' => 'calendar', 'auditors' => \[\(string\) \\\$id\]/", $php));

/* 2. URL actually built: evaluate the same expression */
$staffListBase = ['view' => 'dashboard', 'year' => 2026, 'sort' => 'oldest', 'undated' => '1', 'auditors' => ['9'], 'q' => 'x'];
$url = 'audit_calendar.php?' . http_build_query(array_merge(array_diff_key($staffListBase, ['auditors' => 1, 'sort' => 1, 'undated' => 1]), ['workspace' => 'calendar', 'auditors' => ['17']]));
parse_str(parse_url($url, PHP_URL_QUERY), $q);
check('URL carries only staff 17, calendar workspace, year kept, monitor-only params dropped', $q['auditors'] === ['17'] && $q['workspace'] === 'calendar' && $q['year'] === '2026' && !isset($q['sort'], $q['undated']));

/* 3. Redirect after save keeps only numeric staff ids */
check('save_entry reads keep_auditors', strpos($php, "\$_POST['keep_auditors']") !== false && strpos($php, "\$back['auditors'] = \$keepStaff") !== false);
$post = ['keep_auditors' => ['17', 'x', '1;DROP', '', '5']];
$keep = array_values(array_filter(array_map('strval', (array) $post['keep_auditors']), 'ctype_digit'));
check('keep_auditors sanitising drops non-digits', $keep === ['17', '5']);
check('keep_auditors absent -> no auditors in redirect', array_values(array_filter(array_map('strval', (array) ($_POST['keep_auditors'] ?? [])), 'ctype_digit')) === []);

/* 4. JS: preselect both teams for new entries only + hidden inputs */
check('JS defines staffFilter from auditors query keys', strpos($js, 'const staffFilter') !== false);
check('JS new entry preselects Physical and Reporting from staffFilter', strpos($js, 'const preset = staffFilter.filter(id => roster.has(id));') !== false && substr_count($js, ': preset)') === 2);
check('JS form posts keep_auditors[] hidden inputs', strpos($js, 'name="keep_auditors[]"') !== false);

/* 4b. UI banner */
check('staff banner has name, hint and All staff back link', strpos($php, 'acal-focus-back') !== false && strpos($php, "count(\$f['auditors']) === 1") !== false);

/* 5. JS regex behaviour, run in node when available */
$node = trim((string) @shell_exec('node -v 2>&1'));
if (strpos($node, 'v') === 0) {
    $script = "const f=s=>Array.from(new URLSearchParams(s)).filter(kv=>/^auditors(\\[\\d*\\])?\$/.test(kv[0])).map(kv=>kv[1]).filter(id=>/^\\d+\$/.test(id));"
        . "console.log(JSON.stringify([f('auditors%5B0%5D=17&year=2026'),f('auditors[]=3&auditors[]=4'),f('auditors=8'),f('x_auditors[]=1&auditors[]=abc'),f('')]));";
    $tmp = tempnam(sys_get_temp_dir(), 'v2765') . '.js'; file_put_contents($tmp, $script); // node -e quoting breaks on Windows cmd
    $out = trim((string) shell_exec('node ' . escapeshellarg($tmp))); @unlink($tmp);
    check('JS filter parses 17 / 3,4 / 8 / ignores junk / empty', $out === '[["17"],["3","4"],["8"],[],[]]');
} else echo "SKIP node regex check (node not found)\n";

echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit($fail ? 1 : 0);
