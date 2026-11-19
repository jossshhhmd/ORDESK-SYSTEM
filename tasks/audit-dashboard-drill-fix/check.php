<?php
// In-memory, no DB. Run: php check.php
$root = dirname(__DIR__, 2);
$fail = 0;
function ok(string $name, bool $cond): void { global $fail; echo ($cond ? 'PASS' : 'FAIL') . " $name\n"; if (!$cond) $fail++; }
require_once "$root/helpers/audit_schedule_kpi.php";

// S1 branch matcher
$m = ask_branch_matcher([['b' => 'MM1', 'a' => 'A1', 'c' => 'C1', 'g' => 'SW'], ['b' => 'MM12'], ['b' => 'MM1-045']]);
$mb = fn($t) => ($r = ask_match_branch($t, $m)) ? $r['b'] : null;
ok('S1 "Inventory MM1-045" -> MM1-045', $mb('Inventory MM1-045') === 'MM1-045');
ok('S1 "inv mm12 today" -> MM12', $mb('inv mm12 today') === 'MM12');
ok('S1 "MM1 and MM12" -> MM1 (leftmost)', $mb('MM1 and MM12') === 'MM1');
foreach (['Training', 'Meeting with HR', 'MM123'] as $t) ok("S1 \"$t\" -> null", $mb($t) === null);
$e = ask_branch_matcher([]);
ok('S1 empty list -> re empty, null', $e['re'] === '' && ask_match_branch('MM1', $e) === null);

// S2 H.O place
$pl = fn($t) => ask_ho_parse($t, [], [])['pl'];
ok('S2 "H.O - Treasury" -> Treasury', $pl('H.O - Treasury') === 'Treasury');
ok('S2 "HO - treasury" -> Treasury', $pl('HO - treasury') === 'Treasury');
ok('S2 "H.O ACCOUNTING" -> Accounting', $pl('H.O ACCOUNTING') === 'Accounting');
ok('S2 "H.O" -> placeholder', $pl('H.O') === 'H.O (place not recorded)');
ok('S2 "H.O - Payroll / Reason: x" -> Payroll', $pl('H.O - Payroll / Reason: x') === 'Payroll');
$h = ask_ho_parse('H.O - Dept · Sec / Reason: R', ["Dept\nSec" => 'SW'], ['RC' => 'Reason']);
ok('S2 master text -> secs filled, pl empty', $h['secs'] === [['Dept', 'Sec', 'SW']] && $h['pl'] === '' && $h['rv'] === 'RC');

// S3 static
$page = file_get_contents("$root/audit_calendar.php");
$js = file_get_contents("$root/assets/audit_calendar.js");
ok('S3 trend panel rendered hidden', (bool) preg_match('/<section class="panel" data-w[^\n]*\$w === \'trend\' \? \' hidden\'/', $page));
ok('S3 report() skips p.hidden', (bool) preg_match('/function report\(\)\{[^\n]*p\.hidden\|\|/', $js));
ok('S3 pdays RN[up( fallback', str_contains($js, '(r.p||[]).map(nm=>[RN[up(nm)]||\'\',nm])'));
ok('S3 KD passes b:r.b', str_contains($js, 'pl:r.pl,b:r.b'));
ok("S3 dedupe key r.id+'|'+r.dt", str_contains($js, "hs.add(r.id+'|'+r.dt)") && str_contains($js, "os.add(r.id+'|'+r.dt)"));
ok('S3 ?v=2.900 audit_calendar.php', str_contains($page, 'audit_calendar.css?v=2.900') && str_contains($page, 'audit_calendar.js?v=2.900'));
ok('S3 ?v=2.900 audit_time_off.php', str_contains(file_get_contents("$root/audit_time_off.php"), 'audit_calendar.css?v=2.900'));
// S4 V2.895 imported H.O text -> [dept, section, company]
$S = ["Finance
Audit" => "SW", "Stock Management
Prod SW" => "", "Stock Management
Prod Ocampos" => ""];
$g = fn($t) => ask_ho_guess($t, $S);
ok("S4 \"H.O 8-5\" -> Finance/Audit/SW", $g("H.O 8-5") === ["Finance", "Audit", "SW"]);
ok("S4 \"H.O 9-6\" -> Audit", $g("H.O 9-6")[1] === "Audit");
ok("S4 \"H.O /Ermi Report 8-5\" -> Finance/Audit", $g("H.O /Ermi Report 8-5") === ["Finance", "Audit", "SW"]);
ok("S4 \"H.O /Necklace 8-5\" -> Finance/Audit", $g("H.O /Necklace 8-5") === ["Finance", "Audit", "SW"]);
ok("S4 \"H.O /Prod 8-5\" -> Prod SW & Ocampos", $g("H.O /Prod 8-5") === ["Stock Management", "Prod SW & Ocampos", ""]);
ok("S4 \"H.O /Ilo-Ilo 12Pm\" -> Audit", $g("H.O /Ilo-Ilo 12Pm")[1] === "Audit");
ok("S4 \"H.O /Far3 Report 8:30-5:30\" -> Audit", $g("H.O /Far3 Report 8:30-5:30")[1] === "Audit");
ok("S4 \"H.O - Stock Management\" -> dept match", $g("H.O - Stock Management") === ["Stock Management", "Section not recorded", ""]);
ok("S4 no master -> Finance fallback", ask_ho_guess("H.O 8-5", []) === ["Finance", "Audit", ""]);
ok("S4 kpi data fills secs for imported H.O", str_contains(file_get_contents("$root/helpers/audit_schedule_kpi.php"), 'if (!$row[\'secs\']) $row[\'secs\'] = [ask_ho_guess('));
// S5 V2.900 attendance in Summary per Audit Personnel (same rule as Personnel), bar details, scroll keep
preg_match('/const ATT=\{[^\n]*\};/', $js, $a1); preg_match('/function attOf\(R\)\{.*?return M;\}/s', $js, $a2);
$rows = [['2026-11-03','ONS'],['2026-11-04','HO'],['2026-11-04','ACT'],['2026-11-05','RD'],['2026-11-06','LWP'],['2026-11-07','LV'],['2026-11-08','ABS'],['2026-11-08','HO']];
$tmpBase = tempnam(sys_get_temp_dir(), 'att'); $tmp = $tmpBase . '.js';
file_put_contents($tmp, ($a1[0] ?? '') . "\n" . ($a2[0] ?? '') . "\nconst M=attOf(" . json_encode(array_map(fn($r) => ['dt' => $r[0], 'k' => $r[1]], $rows)) . ");console.log(JSON.stringify(Object.fromEntries(Object.entries(M).map(([k,v])=>[k,v.size]))));");
$res = json_decode((string) shell_exec('node ' . escapeshellarg($tmp)), true); @unlink($tmp); @unlink($tmpBase);
ok('S5 attOf: Present 2 (HO+ACT same day = 1, HO on Absent day not present), Absent 1, Leave 2, RD 1', $res === ['ppres' => 2, 'pabs' => 1, 'pleave' => 2, 'prd' => 1]);
ok('S5 fap series = H.O, Onsite, Present, Absent, Leave, RD', str_contains($js, "if(w==='fap')return['pho','pons','ppres','pabs','pleave','prd'];"));
ok('S5 fap gets the Graph Options filters', str_contains($js, "FKEYS.includes(w)||w==='fap'?fHtml(w)"));
ok('S5 bar details on fun/fap/hod/brd/acc, text escaped', str_contains($js, "DETW=['fun','fap','hod','brd','acc']") && str_contains($js, "'<td data-l=\"'+esc(d.h[i])+'\">'+esc(x)+'</td>'"));
ok('S5 sidebar loads scroll keep', str_contains(file_get_contents("$root/sidebar.php"), 'assets/ordesk-scroll-keep.js?v=2.900') && is_file("$root/assets/ordesk-scroll-keep.js"));
exit($fail ? 1 : 0);
