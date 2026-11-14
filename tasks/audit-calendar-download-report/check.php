<?php
// Static asserts, no DB. Run: php check.php
$root = dirname(__DIR__, 2);
$fail = 0;
function ok(string $name, bool $cond): void { global $fail; echo ($cond ? 'PASS' : 'FAIL') . " $name\n"; if (!$cond) $fail++; }
$js = file_get_contents("$root/assets/dashboard_report_export.js");
$css = file_get_contents("$root/assets/dashboard_report_export.css");
function fn_body(string $src, string $head): string {
    $p = strpos($src, $head);
    if ($p === false) return '';
    $n = strpos($src, "\n    }\n", $p);
    return substr($src, $p, ($n === false ? 2000 : $n - $p));
}

// S1
$note = fn_body($js, 'function layoutNote(');
ok('S1 layoutNote exists', $note !== '');
ok('S1 layoutNote has no className/offenders', !str_contains($note, 'className') && !str_contains($note, 'offenders'));
ok('S1 layoutNote says "may look crowded"', str_contains($note, 'may look crowded'));

// S2
$fit = fn_body($js, 'function fitKpi(');
ok('S2 fitKpi balanced columns formula', (bool)preg_match('/Math\.ceil\(count\s*\/\s*Math\.max\(1,\s*Math\.ceil\(count\s*\/\s*5\)\)\)/', $fit));
ok('S2 KPI no-chart slide skips Display caption', (bool)preg_match('/A KPI block has no display option.*?\n\s*if \(block\.chart \|\| !clone\.matches\(.*?\)\)\s*\(clone\.querySelector\(\'\.panel-head\'\) \|\| clone\)\.append\(settings\)/s', $js));
ok('S2 CSS .kpi-cap display:flex', (bool)preg_match('/\[data-report-module="audit_calendar"\]\s*\.kpi-cap\s*\{[^}]*display:\s*flex/', $css));

// S3
ok('S3 splitAcalCard defined', str_contains($js, 'function splitAcalCard('));
ok('S3 audit_calendar in measured-split branch', str_contains($js, "const acal = snapshot.context.module === 'audit_calendar'") && str_contains($js, 'acal ? splitAcalCard(original)'));
ok('S3 audit_directory branch still exists', str_contains($js, "if (snapshot.context.module === 'audit_directory') {"));
foreach (['audit_calendar', 'adjustment_report', 'audit_dashboard', 'audit_directory', 'dorm'] as $f) {
    $s = file_get_contents("$root/$f.php");
    $v = $f === 'audit_calendar' ? '2.882' : '2.878'; // V2.882 bumps only the page that carries the fix; the other pages keep their cache version.
    ok("S3 $f.php ?v=$v js+css", str_contains($s, "dashboard_report_export.js?v=$v") && str_contains($s, "dashboard_report_export.css?v=$v"));
}
exit($fail ? 1 : 0);
