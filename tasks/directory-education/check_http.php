<?php
/* V2.968 Educational Attainment + combined-workbook import - HTTP end-to-end (CLI only).
   Private php -S server (port 8131) against a fixture DB cloned (schema only) from monitoring_system. Fake sessions via
   charges-billing-flow/http_prepend.php. Fixture DB, temp xlsx and server are always removed. Run: php tasks/directory-education/check_http.php */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8131;
$db = 'ordesk_chk_edu_' . bin2hex(random_bytes(4));
$mp = 'C:/Users/John Joshua/Downloads/MP_DIRECTORY.xlsx';
$tmp = sys_get_temp_dir() . '/ordesk_edu_' . bin2hex(random_bytes(3)) . '.xlsx';
$fail = 0; $pass = 0; $proc = null; $created = false; $phpErr = [];
function ok($c, $l) { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l\n"; } }
function run_sql($c, $sql) { mysqli_multi_query($c, $sql); do { if ($r = mysqli_store_result($c)) mysqli_free_result($r); } while (mysqli_more_results($c) && mysqli_next_result($c)); }
function make_xlsx($path, array $rows) { // header row + data rows, sheet "PERSONAL INFORMATION", inline strings
    $z = new ZipArchive(); $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="PERSONAL INFORMATION" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $x = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $i => $row) { $x .= '<row r="' . ($i + 1) . '">'; foreach ($row as $j => $v) $x .= '<c r="' . chr(65 + $j) . ($i + 1) . '" t="inlineStr"><is><t>' . htmlspecialchars((string)$v, ENT_XML1) . '</t></is></c>'; $x .= '</row>'; }
    $z->addFromString('xl/worksheets/sheet1.xml', $x . '</sheetData></worksheet>'); $z->close();
}
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\""); $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db); mysqli_query($conn, "SET SESSION sql_mode=''");
    $mis = file_get_contents("$root/migrations/V2_967_mis_directory.sql");
    $ao = str_replace(['mis_directory_status_ledger', 'mis_directory', 'mis_personnel_links', 'mis_personnel_schema', '2967'], ['admin_office_directory_status_ledger', 'admin_office_directory', 'admin_office_personnel_links', 'admin_office_personnel_schema', '2965'], $mis);
    run_sql($conn, $mis); run_sql($conn, $ao); mysqli_query($conn, "INSERT IGNORE INTO audit_personnel_schema (version) VALUES (2688)"); // schema row the real V2.688 SQL writes
    mysqli_query($conn, "ALTER TABLE audit_directory DROP COLUMN educational_attainment"); // simulate production before the V2.968 SQL
    $users = ['aud' => [11, 'Audit TC', 'TC', 'AUDIT'], 'mis' => [12, 'MIS TC', 'TC', 'MIS'], 'ao' => [13, 'AO TC', 'TC', 'ADMIN OFFICE']];
    $U = [];
    foreach ($users as $k => [$id, $n, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'$n','u$id@test.local','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@test.local", 'full_name' => $n, 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes); usleep(1500000);
    $req = function ($who, $path, $post = null, $file = null) use (&$U, $port, &$phpErr) {
        $h = "X-Test-User: " . json_encode($U[$who]) . "\r\n"; $content = null;
        if ($file !== null) { $b = 'bnd' . bin2hex(random_bytes(6)); $content = '';
            foreach (($post ?? []) + ['csrf_token' => 'testcsrf'] as $k => $v) $content .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
            $content .= "--$b\r\nContent-Disposition: form-data; name=\"import_file\"; filename=\"" . basename($file) . "\"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n" . file_get_contents($file) . "\r\n--$b--\r\n";
            $h .= "Content-Type: multipart/form-data; boundary=$b\r\n";
        } elseif ($post !== null) { $h .= "Content-Type: application/x-www-form-urlencoded\r\n"; $content = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $o = ['http' => ['method' => $content === null ? 'GET' : 'POST', 'header' => $h, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]];
        if ($content !== null) $o['http']['content'] = $content;
        $body = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? []; if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $body, $m)) $phpErr[] = "$who $path: " . substr($body, strpos($body, $m[0]), 200);
        return [$code, $body, $hd];
    };
    $q = fn($sql) => mysqli_fetch_assoc(mysqli_query($conn, $sql));
    $P = ['aud' => ['audit_directory.php', 'audit_directory', 'AUDIT', 'My Audit Team', 16], 'mis' => ['mis_directory.php', 'mis_directory', 'MIS', 'My MIS Team', 4], 'ao' => ['admin_office_directory.php', 'admin_office_directory', 'ADMIN', 'My Admin Office Team', 4]];

    echo "== 1. Before the SQL is imported (Audit column missing) ==\n";
    [$c, $b] = $req('aud', 'audit_directory.php');
    ok(in_array($c, [200, 503], true) && stripos($b, "setup is incomplete") !== false, "Audit page shows the setup-incomplete message, not a crash (HTTP $c)");
    run_sql($conn, "ALTER TABLE audit_directory ADD COLUMN educational_attainment VARCHAR(160) NOT NULL DEFAULT '' AFTER position;");
    foreach (['mis_directory', 'admin_office_directory'] as $t) { $col = $q("SHOW COLUMNS FROM $t LIKE 'educational_attainment'"); if (!$col) { run_sql($conn, "ALTER TABLE $t ADD COLUMN educational_attainment VARCHAR(160) NOT NULL DEFAULT '' AFTER position;"); } }
    $sql = file_get_contents("$root/migrations/V2_999_directory_educational_attainment.sql");
    ok(preg_match_all('/ADD COLUMN educational_attainment VARCHAR\(160\) NOT NULL DEFAULT \'\' AFTER position/', $sql) === 3 && stripos($sql, 'information_schema') === false && stripos($sql, 'DROP') === false, 'migration file: 3 additive ALTERs, no DROP, no information_schema');

    echo "== 2. Import the combined MP_DIRECTORY.xlsx into each directory ==\n";
    foreach ($P as $who => [$page, $tbl, $tab, $teamTab, $expect]) {
        [$c, $b] = $req($who, "$page?view=import");
        ok($c === 200 && strpos($b, 'Directory workbook') !== false && strpos($b, $teamTab) !== false && ($who === 'aud' || strpos($b, 'My Audit Team') === false), "$who import page 200, own team tab '$teamTab', no 'My Audit Team' leak");
        [$c] = $req($who, "$page", ['action' => 'preview_import'], $mp);
        [, $b] = $req($who, "$page?view=import");
        ok(strpos($b, "<th>Education</th>") !== false && preg_match('/' . $expect . ' rows?|Preview/', $b), "$who preview shows the Education column");
        ok(preg_match('/name="token" value="([a-f0-9]{32})"/', $b, $m) === 1, "$who preview has a confirm token");
        $token = $m[1] ?? '';
        [$c] = $req($who, $page, ['action' => 'confirm_import', 'token' => $token]);
        $n = (int)$q("SELECT COUNT(*) c FROM $tbl")['c'];
        ok($n === $expect, "$who imported $n of $expect rows from tab $tab");
        ok((int)$q("SELECT COUNT(*) c FROM $tbl WHERE educational_attainment<>''")['c'] === 0, "$who blank Education in file leaves every row blank");
    }
    $g = $q("SELECT * FROM audit_directory WHERE employee_code='14570'");
    ok($g && substr_count($g['company_email'], "\n") === 2 && $g['position'] === 'Audit Team Coordinator', 'Glaiza: 3 company emails stored (one per line), position mapped TC -> Audit Team Coordinator');
    ok((int)$q("SELECT COUNT(*) c FROM audit_directory WHERE position=''")['c'] === 14, 'Audit: 14 STAFF rows left with blank position for Clerk decision');
    ok($q("SELECT position FROM mis_directory WHERE employee_code='16044'")['position'] === 'TC' && $q("SELECT position FROM mis_directory WHERE employee_code='17377'")['position'] === 'STAFF', 'MIS: free-text positions TC / STAFF kept');

    echo "== 3. Re-import is idempotent; Education values in a file import and update ==\n";
    [$c] = $req('mis', 'mis_directory.php', ['action' => 'preview_import'], $mp); [, $b] = $req('mis', 'mis_directory.php?view=import');
    ok(preg_match('/4 same|SAME/', $b) || strpos($b, '>SAME<') !== false, 'MIS re-import previews as SAME (no duplicates)');
    $hdr = ['EMPLOYEE CODE', 'NAME', 'EDUCATIONAL ATTAINMENT'];
    make_xlsx($tmp, [$hdr, ['17377', 'JYSREL CARL RENIEL', 'College Graduate, BS Information Technology'], ['18116', 'ACE JAIRUZ MAG LACAS SALVA', str_repeat('E', 200)], ['99001', 'NEW PERSON', '<script>alert(1)</script>']]);
    $req('mis', 'mis_directory.php', ['action' => 'preview_import'], $tmp); [, $b] = $req('mis', 'mis_directory.php?view=import');
    preg_match('/name="token" value="([a-f0-9]{32})"/', $b, $m); $req('mis', 'mis_directory.php', ['action' => 'confirm_import', 'token' => $m[1] ?? '']);
    ok($q("SELECT educational_attainment e FROM mis_directory WHERE employee_code='17377'")['e'] === 'College Graduate, BS Information Technology', 'Education imported (UPDATE) for an existing employee');
    ok(strlen($q("SELECT educational_attainment e FROM mis_directory WHERE employee_code='18116'")['e']) === 160, 'Over-long Education is cut to 160 characters');
    ok($q("SELECT educational_attainment e FROM mis_directory WHERE employee_code='99001'")['e'] === '<script>alert(1)</script>' && $q("SELECT position p FROM mis_directory WHERE employee_code='17377'")['p'] === 'STAFF', 'New row saved as typed; other fields (Position) untouched by the Education-only file');
    make_xlsx($tmp, [$hdr, ['17377', 'JYSREL CARL RENIEL', '']]);
    $req('mis', 'mis_directory.php', ['action' => 'preview_import'], $tmp); [, $b] = $req('mis', 'mis_directory.php?view=import');
    preg_match('/name="token" value="([a-f0-9]{32})"/', $b, $m); $req('mis', 'mis_directory.php', ['action' => 'confirm_import', 'token' => $m[1] ?? '']);
    ok($q("SELECT educational_attainment e FROM mis_directory WHERE employee_code='17377'")['e'] === 'College Graduate, BS Information Technology', 'Blank Education in a later import never erases the saved value');

    echo "== 4. Form, details, CSV, XSS, team tabs ==\n";
    $mid = (int)$q("SELECT id FROM mis_directory WHERE employee_code='17377'")['id'];
    [$c, $b] = $req('mis', "mis_directory.php?view=form&id=$mid");
    ok($c === 200 && strpos($b, 'name="educational_attainment"') !== false && strpos($b, 'value="College Graduate, BS Information Technology"') !== false, "MIS edit form has Educational Attainment with the saved value (HTTP $c)");
    ok(strpos($b, '<input id="personnelPosition" name="position"') !== false && strpos($b, 'value="STAFF"') !== false && strpos($b, '<select id="personnelPosition"') === false, 'MIS form: Position is a text box holding STAFF (was a select that wiped it on save)');
    $aid = (int)$q("SELECT id FROM audit_directory WHERE employee_code='14570'")['id'];
    [$c, $b] = $req('aud', "audit_directory.php?view=form&id=$aid");
    ok($c === 200 && strpos($b, '<select id="personnelPosition"') !== false && strpos($b, 'name="educational_attainment"') !== false, 'Audit form keeps the Position dropdown and has Educational Attainment');
    $post = ['action' => 'save_entry', 'id' => $mid, 'employee_code' => '17377', 'full_name' => 'JYSREL CARL RENIEL', 'status' => 'ACTIVE', 'position' => 'STAFF', 'educational_attainment' => 'Senior High School', 'company_email' => "a@x.com\nb@x.com"];
    [$c] = $req('mis', 'mis_directory.php', $post);
    $r = $q("SELECT educational_attainment e, position p, company_email ce FROM mis_directory WHERE id=$mid");
    ok($r['e'] === 'Senior High School' && $r['p'] === 'STAFF' && $r['ce'] === "a@x.com\nb@x.com", "MIS form save: Education changed, Position kept, 2 emails kept (HTTP $c)");
    $req('mis', 'mis_directory.php', ['educational_attainment' => ''] + $post);
    ok($q("SELECT educational_attainment e FROM mis_directory WHERE id=$mid")['e'] === '', 'Clearing Education on the form clears it');
    $xid = (int)$q("SELECT id FROM mis_directory WHERE employee_code='99001'")['id'];
    [$c, $b] = $req('mis', "mis_directory.php?view=details&id=$xid");
    ok($c === 200 && strpos($b, '<script>alert(1)</script>') === false && strpos($b, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false && strpos($b, 'Educational Attainment') !== false, 'Details (drawer content) escapes a script in Education');
    [, $b] = $req('mis', "mis_directory.php?view=details&id=$mid");
    ok(strpos($b, 'Not provided yet') !== false, 'Blank Education shows "Not provided yet"');
    [$c, $b] = $req('mis', 'mis_directory.php?view=export');
    ok($c === 200 && strpos($b, 'Educational Attainment') !== false, 'CSV export has the Educational Attainment column');
    foreach ($P as $who => [$page, , , $teamTab]) {
        [$c, $b] = $req($who, $page . "?view=list");
        ok($c === 200 && strpos($b, $teamTab) !== false && ($who === 'aud' || strpos($b, 'My Audit Team') === false) && strpos($b, 'Grid View') !== false, "$who dashboard/directory page: own team tab, Grid View present (HTTP $c)");
    }
    [, $b] = $req('ao', 'admin_office_directory.php?view=list');
    ok(strpos($b, 'View Profile') !== false && strpos($b, 'data-profile-drawer') !== false && strpos($b, 'Your Admin Office team') !== false, 'Admin Office list: cards + profile drawer + "Your Admin Office team"');

    echo "== 5. Permission ==\n";
    [$c] = $req('mis', 'audit_directory.php'); ok($c === 403, "MIS TC cannot open Audit Directory (HTTP $c)");
    [$c] = $req('aud', 'mis_directory.php'); ok($c === 403, "Audit TC cannot open MIS Directory (HTTP $c)");
    echo "== 6. PHP warnings/notices in any response ==\n";
    ok(!$phpErr, $phpErr ? implode(' | ', array_slice($phpErr, 0, 3)) : 'no PHP warnings, notices or fatals');
} catch (Throwable $e) { $fail++; echo "FAIL  exception: " . $e->getMessage() . "\n"; }
finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . $st['pid'] . ' 2>NUL'); proc_close($proc); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    @unlink($tmp);
}
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
