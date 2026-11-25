<?php
// V2.962 P2P workbook import: parse/diff/commit/session/permission. Run: php tasks/p2p-import/check.php
// Throw-away fixture DB (local XAMPP root) built from V2_863 + V2_962, dropped at shutdown. The .xlsx is built in the system temp dir and deleted.
$root = dirname(__DIR__, 2);
mysqli_report(MYSQLI_REPORT_OFF);
$GLOBALS['logs'] = [];
function acal_log($conn, $action, $detail, $recordId, $userId, $userName) { $GLOBALS['logs'][] = $detail; }
function acal_branch_suggestions($conn) {
    $b = [];
    foreach (['JOSE', 'EXIST', 'SAME', 'GALE', 'KEEP'] as $c) $b[$c] = ['company' => 'Co ' . $c, 'area' => 'MM1'];
    return ['branches' => $b];
}
require_once "$root/helpers/audit_calendar.php"; // acal_text + acal_xlsx_* readers
require_once "$root/helpers/audit_transpo.php";

$conn = new mysqli('127.0.0.1', 'root', '');
if ($conn->connect_errno) { echo "SKIP no local MySQL\n"; exit(1); }
$fixture = 'ordesk_test_p2p_' . bin2hex(random_bytes(6));
$conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(function () use ($conn, $fixture) { $conn->query("DROP DATABASE IF EXISTS `$fixture`"); });
$conn->select_db($fixture);
$conn->set_charset('utf8mb4');

$checks = [];
$throws = function (callable $fn, $code = null) { try { $fn(); return false; } catch (Throwable $e) { return $code === null || $e->getCode() === $code; } };
$actor = ['id' => 7, 'name' => 'TC Tester'];
$tmp = sys_get_temp_dir() . '/p2p_check_' . bin2hex(random_bytes(4));
mkdir($tmp);
$sum = function () use ($conn) { $o = []; foreach (['rates', 'releases', 'lines', 'files'] as $t) $o[] = $conn->query("CHECKSUM TABLE audit_transpo_$t")->fetch_row()[1]; return implode(',', $o); };
$rate = function ($b) use ($conn) { return aper_query($conn, "SELECT * FROM audit_transpo_rates WHERE branch_code=?", [$b])[0] ?? null; };

/* Same layout as the real sheet: note row 1, header row 3 (AREA, BRANCH, COMPANY, H.O TO BRANCH, VEHICLE, AMOUNT, BRANCH TO H.O, VEHICLE, AMOUNT, MEAL ALLOWANCE, TOTAL, SST). */
function p2p_make_xlsx($path, $sheetName, array $rows) {
    $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $n => $cells) {
        $xml .= '<row r="' . $n . '">';
        foreach ($cells as $L => $v) $xml .= is_int($v) ? '<c r="' . $L . $n . '"><v>' . $v . '</v></c>' : '<c r="' . $L . $n . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($v, ENT_XML1) . '</t></is></c>';
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    $z = new ZipArchive(); $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . htmlspecialchars($sheetName, ENT_XML1) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
    $z->addFromString('xl/worksheets/sheet1.xml', $xml);
    $z->close();
}
/* The read half of atr_import_read (CLI cannot pass is_uploaded_file, so the upload gate is covered separately in scenario c). */
function p2p_read($path, $sheet = ATR_IMPORT_SHEET) {
    $z = new ZipArchive(); $z->open($path);
    $map = acal_xlsx_sheet_map($z); $key = strtoupper($sheet);
    $rows = isset($map[$key]) ? acal_xlsx_read_sheet($z, $map[$key], acal_xlsx_shared_strings($z)) : null;
    $z->close();
    return $rows;
}

try {
    foreach (['V2_863_audit_transpo_liquidation', 'V2_962_audit_transpo_route_back'] as $m) {
        $conn->multi_query(file_get_contents("$root/migrations/$m.sql"));
        do { if ($r = $conn->store_result()) $r->free(); } while ($conn->more_results() && $conn->next_result());
    }
    $checks['Migrations apply, transpo ready, route_back column present'] = $conn->errno === 0 && atr_ready($conn) && atr_has_route_back($conn);

    // Existing rates: EXIST (inactive, sort 555, old fare), SAME (matches the file), KEEP (not in the file at all).
    $ins = function ($b, $label, $fare, $meal, $active, $sort) use ($conn) {
        aper_query($conn, "INSERT INTO audit_transpo_rates (route_type,branch_code,company,area,route_label,vehicle_notes,fare_amount,meal_amount,active,sort,updated_by) VALUES ('HO_BRANCH',?,?,?,?,?,?,?,?,?, 'seed')", [$b, 'Co ' . $b, 'MM1', $label, '', $fare, $meal, $active, $sort]);
    };
    $ins('EXIST', 'OLD ROUTE', '50.00', '0.00', 0, 555);
    $ins('SAME', 'H.O - SAME', '40.00', '0.00', 1, 20);
    $ins('KEEP', 'H.O - KEEP', '10.00', '0.00', 1, 30);
    aper_query($conn, "UPDATE audit_transpo_rates SET route_back=NULL WHERE branch_code='SAME'");

    $hdr = ['A' => 'AREA', 'B' => 'BRANCH', 'C' => 'COMPANY', 'D' => 'H.O TO BRANCH', 'E' => 'VEHICLE', 'F' => 'AMOUNT', 'G' => 'BRANCH TO H.O', 'H' => 'VEHICLE', 'I' => 'AMOUNT', 'J' => 'MEAL ALLOWANCE', 'K' => 'TOTAL', 'L' => 'SST'];
    $rows = [
        1 => ['A' => 'NOTE: fixture'],
        3 => $hdr,
        4 => ['A' => 'MM1', 'B' => 'JOSE', 'C' => 'STERLING WAREHOUSE INC', 'D' => "H.O TO ORTIGAS\nORTIGAS TO SM NORTH", 'E' => "WALK\nBUS", 'F' => "N/A\n200", 'G' => "SM NORTH TO H.O", 'H' => 'UV', 'I' => '18', 'J' => 100, 'K' => 318, 'L' => 46239],
        5 => ['A' => 'MM1', 'B' => 'GALE', 'C' => 'X', 'D' => 'H.O TO GALE', 'E' => 'N/A', 'F' => 'N/A', 'J' => 'N/A', 'K' => 'N/A'],
        6 => ['A' => 'MM1', 'B' => 'EXIST', 'C' => 'Co EXIST', 'D' => 'NEW ROUTE', 'E' => 'BUS', 'F' => '60', 'J' => 'N/A', 'K' => 60],
        7 => ['A' => 'MM1', 'B' => 'SAME', 'C' => 'Co SAME', 'D' => 'H.O - SAME', 'E' => '', 'F' => '40', 'J' => 'N/A', 'K' => 40],
        8 => ['A' => 'MM1', 'C' => 'no branch cell', 'K' => 99],
        9 => ['A' => 'VIS', 'B' => 'NAGA', 'C' => 'ATLANTIC CORP', 'D' => 'H.O TO NAGA', 'E' => 'PLANE', 'F' => '350', 'J' => 100, 'K' => 450],
    ];
    $file = "$tmp/p2p.xlsx";
    p2p_make_xlsx($file, ATR_IMPORT_SHEET, $rows);
    $sheet = p2p_read($file);
    $branches = acal_branch_suggestions($conn)['branches'];

    // ---- (a) preview: counts + DB untouched
    $before = $sum(); $logs0 = count($GLOBALS['logs']);
    $parsed = atr_import_parse($sheet, $branches);
    $d = atr_import_diff($parsed, atr_import_existing($conn));
    $by = []; foreach ($d['rows'] as $r) $by[$r['branch'] !== '' ? $r['branch'] : '(blank)'] = $r;
    $c = $d['counts'];
    $checks['(a) counts: 2 new (JOSE, NAGA), 1 updated (EXIST), 1 unchanged (SAME), 2 skipped (GALE, blank)'] = $c['NEW'] === 2 && $c['UPDATED'] === 1 && $c['UNCHANGED'] === 1 && $c['SKIPPED'] === 2;
    $checks['(a) JOSE total 318 -> fare 218.00 (= 318 - meal 100), legs match so no warn'] = $by['JOSE']['fare'] === '218.00' && $by['JOSE']['meal'] === '100.00' && $by['JOSE']['total'] === '318.00' && $by['JOSE']['warn'] === '' && $by['JOSE']['status'] === 'NEW';
    $checks['(a) JOSE return route + vehicles read from the right-hand block'] = $by['JOSE']['route_back'] === 'SM NORTH TO H.O' && strpos($by['JOSE']['vehicle_notes'], 'Return: UV') !== false;
    $checks['(a) GALE 0/N/A skipped; blank branch cell skipped'] = $by['GALE']['status'] === 'SKIPPED' && $by['(blank)']['status'] === 'SKIPPED';
    $checks['(a) NAGA unlisted = NEW, closed, keeps workbook company/area'] = $by['NAGA']['status'] === 'NEW' && $by['NAGA']['closed'] === true && $by['NAGA']['company'] === 'ATLANTIC CORP' && $by['NAGA']['area'] === 'VIS' && $by['NAGA']['fare'] === '350.00';
    $checks['(a) EXIST = UPDATED with old values; SAME = UNCHANGED'] = $by['EXIST']['status'] === 'UPDATED' && $by['EXIST']['old']['fare'] === '50.00' && $by['SAME']['status'] === 'UNCHANGED';
    $checks['(a) preview wrote nothing (table checksums + log unchanged)'] = $sum() === $before && count($GLOBALS['logs']) === $logs0;

    // ---- (b) confirm
    $rowsBefore = (int) aper_query($conn, 'SELECT COUNT(*) n FROM audit_transpo_rates')[0]['n'];
    $keepBefore = $rate('KEEP'); $sameBefore = $rate('SAME'); $existBefore = $rate('EXIST');
    $GLOBALS['logs'] = [];
    $cc = atr_import_commit($conn, $d['rows'], 'p2p.xlsx', $actor);
    $rowsAfter = (int) aper_query($conn, 'SELECT COUNT(*) n FROM audit_transpo_rates')[0]['n'];
    $checks['(b) confirm returns 2 new / 1 updated; rate count +2 and nothing deleted'] = $cc['NEW'] === 2 && $cc['UPDATED'] === 1 && $rowsAfter === $rowsBefore + 2 && $rate('KEEP') === $keepBefore && $rate('GALE') === null;
    $e = $rate('EXIST');
    $checks['(b) UPDATED row: new fare/route written, active (0) and sort (555) kept'] = $e['fare_amount'] === '60.00' && $e['route_label'] === 'NEW ROUTE' && (int) $e['active'] === 0 && (int) $e['sort'] === 555;
    $checks['(b) UNCHANGED row untouched'] = $rate('SAME') === $sameBefore;
    $n = $rate('NAGA'); $j = $rate('JOSE');
    $checks['(b) NEW rows: active=1, closed NAGA saved with workbook company/area'] = (int) $n['active'] === 1 && (int) $j['active'] === 1 && $n['company'] === 'ATLANTIC CORP' && $n['area'] === 'VIS';
    $checks['(b) route_back round-trips through atr_rates'] = (function () use ($conn) { foreach (atr_rates($conn) as $r) if ($r['branch_code'] === 'JOSE') return $r['route_back'] === 'SM NORTH TO H.O'; return false; })();
    $summary = array_filter($GLOBALS['logs'], function ($l) { return strpos($l, 'P2P rate import from p2p.xlsx') === 0; });
    $checks['(b) exactly one summary log row (2 new, 1 updated, 1 unchanged, 2 skipped) + one per changed branch'] = count($summary) === 1 && reset($summary) === 'P2P rate import from p2p.xlsx: 2 new, 1 updated, 1 unchanged, 2 skipped' && count($GLOBALS['logs']) === 4;
    $checks['(b) no release/line/file rows written'] = (int) aper_query($conn, 'SELECT (SELECT COUNT(*) FROM audit_transpo_releases)+(SELECT COUNT(*) FROM audit_transpo_lines)+(SELECT COUNT(*) FROM audit_transpo_files) n')[0]['n'] === 0;
    $after = $sum(); $GLOBALS['logs'] = [];
    $cr = atr_import_commit($conn, $d['rows'], 'p2p.xlsx', $actor); // replay of the same preview rows
    $checks['(b) replay writes 0 rows (re-diff under lock: all UNCHANGED)'] = $cr['NEW'] === 0 && $cr['UPDATED'] === 0 && $sum() === $after;
    // session token: valid for its owner only, gone after unset, expired ones rejected
    $_SESSION = ['user_id' => 7, 'atr_import' => ['token' => 'abc', 'uid' => 7, 'expires' => time() + 60, 'rows' => $d['rows']]];
    $ok = atr_import_session_valid() !== null;
    $_SESSION['user_id'] = 8; $other = atr_import_session_valid() === null;
    $_SESSION['user_id'] = 7; $_SESSION['atr_import']['expires'] = time() - 1; $exp = atr_import_session_valid() === null;
    $_SESSION['atr_import']['expires'] = time() + 60; unset($_SESSION['atr_import']); $gone = atr_import_session_valid() === null;
    $checks['(b) preview token: owner ok, other user / expired / after confirm rejected'] = $ok && $other && $exp && $gone;
    // closed-branch rate stays editable; a NEW unlisted code is still refused
    atr_save_rate($conn, ['rate_id' => $n['id'], 'branch_code' => 'NAGA', 'route_label' => 'EDITED', 'fare_amount' => '351', 'meal_amount' => '100', 'route_back' => "line1\nline2"], $actor);
    $n2 = $rate('NAGA');
    $checks['(b) closed NAGA editable: company/area kept, route_back text kept; new unlisted code rejected 422'] = $n2['route_label'] === 'EDITED' && $n2['company'] === 'ATLANTIC CORP' && $n2['route_back'] === "line1\nline2"
        && $throws(function () use ($conn, $actor) { atr_save_rate($conn, ['branch_code' => 'ZZZZ', 'route_label' => 'x', 'fare_amount' => '1', 'meal_amount' => '0'], $actor); }, 422);

    // ---- (c) rejections
    $before = $sum(); $GLOBALS['logs'] = [];
    $txt = "$tmp/notes.txt"; file_put_contents($txt, 'hello');
    $checks['(c) non-xlsx upload rejected (422)'] = $throws(function () use ($txt) { atr_import_read(['name' => 'notes.txt', 'tmp_name' => $txt, 'size' => 5, 'error' => UPLOAD_ERR_OK]); }, 422);
    $checks['(c) no file chosen rejected (422)'] = $throws(function () { atr_import_read([]); }, 422);
    $other = "$tmp/other.xlsx"; p2p_make_xlsx($other, 'SOME OTHER SHEET', $rows);
    $checks['(c) workbook without the P2P sheet: sheet lookup misses (the 422 message path)'] = p2p_read($other) === null && isset(acal_xlsx_sheet_map((function () use ($other) { $z = new ZipArchive(); $z->open($other); return $z; })())['SOME OTHER SHEET']);
    $checks['(c) sheet without AREA/BRANCH/COMPANY header rejected (422)'] = $throws(function () { atr_import_parse([1 => ['A' => 'hello']], []); }, 422);
    $checks['(c) rejected inputs wrote nothing'] = $sum() === $before && !$GLOBALS['logs'];
    // Permission: gate is inline in audit_calendar.php; pin it and prove the import actions sit after it in the same transpo_ block.
    $page = file_get_contents("$root/audit_calendar.php");
    $gate = strpos($page, "if (!\$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the Audit Team Coordinator or System Admin can change transpo.', 403);");
    $imp = strpos($page, "'transpo_import_preview', 'transpo_import_confirm', 'transpo_import_cancel'");
    $checks['(c) non-TC actor: 403 gate precedes every transpo_import_* action'] = $gate !== false && $imp !== false && $gate < $imp && strpos($page, "str_starts_with(\$action, 'transpo_')") < $gate
        && strpos($page, "function acal_can_reset_import() { return ordesk_is_admin() || af_report_coordinator(); }") !== false;
    echo 'upload_max_filesize=' . ini_get('upload_max_filesize') . ' post_max_size=' . ini_get('post_max_size') . "\n";
} catch (Throwable $e) {
    $checks['Unexpected exception: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()] = false;
}

foreach (glob("$tmp/*") ?: [] as $f) @unlink($f);
@rmdir($tmp);
$fail = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
