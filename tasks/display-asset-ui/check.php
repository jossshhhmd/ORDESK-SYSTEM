<?php
// V2.890 Display Asset labels check: php tasks/display-asset-ui/check.php (no DB, no login).
$src = file_get_contents(__DIR__ . "/../../display_assets.php");
$fail = 0;
function ok($cond, $name) { global $fail; echo ($cond ? "PASS " : "FAIL ") . $name . "\n"; if (!$cond) $fail++; }

foreach (["h", "daCode128Patterns", "daCode128Svg", "daLabelType", "daShortCode"] as $fn) {
    if (!preg_match('/^function ' . $fn . '\(.*?^}$/ms', $src, $m)) { ok(false, "extract $fn"); exit(1); }
    eval($m[0]);
}

// 1. Pattern table: 107 distinct entries, data/start = 11 modules, stop = 13.
$p = daCode128Patterns();
$sums = array_map(function ($s) { return array_sum(str_split($s)); }, $p);
ok(count($p) === 107 && count(array_unique($p)) === 107, "107 distinct Code128 patterns");
ok(count(array_filter(array_slice($sums, 0, 106), function ($s) { return $s !== 11; })) === 0 && $sums[106] === 13, "pattern widths 11 / stop 13");
ok($p[33] === "111323" && $p[104] === "211214" && $p[106] === "2331112", "known patterns (A, Start B, Stop)");

// 2. Round trip: read bars back out of the SVG and decode them.
$code = "SM-SC4-JT7N";
$svg = daCode128Svg($code);
preg_match_all('/<rect x="(\d+)" y="0" width="(\d+)"/', $svg, $r);
$widths = []; $prevEnd = 10;
foreach ($r[1] as $i => $x) { if ($i > 0) $widths[] = $x - $prevEnd; $widths[] = (int)$r[2][$i]; $prevEnd = $x + $r[2][$i]; }
$values = [];
for ($i = 0; $i + 6 <= count($widths) - 7; $i += 6) $values[] = array_search(implode("", array_slice($widths, $i, 6)), $p, true);
$decoded = implode("", array_map(function ($v) { return chr($v + 32); }, array_slice($values, 1, -1)));
$check = 104; foreach (array_slice($values, 1, -1) as $i => $v) $check += $v * ($i + 1);
ok($values[0] === 104 && $decoded === $code && end($values) === $check % 103, "SVG decodes back to $code with valid checksum");

// 3. Label text rules.
ok(daLabelType("DM04 OCTAGON FOR SET") === "DM04 OCTAGON" && daLabelType("STUCHI") === "STUCHI", "label type drops trailing FOR SET only");
ok(daShortCode(["base_code" => "", "display_code" => "SM-SC4-JT7N"]) === "JT7N", "short code fallback");
ok(strpos(daCode128Svg('"><script>'), "<script>") === false, "barcode aria-label escaped");

// 4. Label route guarded for SM users and ids cast to int.
ok(preg_match('/isset\(\$_GET\["labels"\]\)\) \{\s*if \(!isSmUser\(\$role\)\)/', $src) === 1, "labels route requires isSmUser");
ok(strpos($src, '$labelId = intval($rawId);') !== false, "label ids cast to int");

echo $fail ? "$fail FAIL\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
