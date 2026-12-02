<?php
/* V2.957 Accounting Contracts - HTTP end-to-end check (CLI only). Private php -S server (port 8127) on a fixture DB cloned (schema only)
   from monitoring_system; fake sessions via charges-billing-flow/http_prepend.php. REAL multipart uploads. Files it writes into
   private_storage/accounting_contracts are removed at the end; server killed; fixture dropped. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8127;
$db = 'ordesk_chk_httpe_' . bin2hex(random_bytes(4));
$store = $root . '/private_storage/accounting_contracts';
$fail = 0; $pass = 0; $proc = null; $created = false; $phpErr = [];
function ok($c, $l) { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l\n"; } }
function listFiles($dir) { $o = []; if (!is_dir($dir)) return $o; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) $o[] = $f->getPathname(); return $o; }
$before = listFiles($store);
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_957_accounting_contracts.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    $users = ['acc' => [2, 'Acct Staff', 'STAFF', 'ACCOUNTING'], 'mgr' => [3, 'Acct Manager', 'MANAGER', 'ACCOUNTING'], 'hr' => [6, 'Plain Staff', 'STAFF', 'HR'],
              'ceo' => [7, 'The CEO', 'CEO', 'CEO'], 'adm' => [8, 'Sys Admin', 'ADMIN', 'SYSTEM ADMIN']];
    $U = [];
    foreach ($users as $k => [$id, $n, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'$n','u$id@test.local','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@test.local", 'full_name' => $n, 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);

    /* $post = fields; $files = [[name, content, mime], ...] sent as files[]. Returns [code, body, headers]. */
    $req = function ($who, $path, $post = null, $files = [], $csrf = true) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null && (($post['action'] ?? '') === 'create') && !isset($post['form_token'])) {
            $g = (string)@file_get_contents("http://127.0.0.1:$port/accounting_contracts.php?new=1", false, stream_context_create(['http' => ['header' => "X-Test-User: " . json_encode($U[$who]) . "
", 'ignore_errors' => true]]));
            $post['form_token'] = preg_match('#name="form_token" value="([0-9a-f]+)"#', $g, $mm) ? $mm[1] : '';
        }
        if ($post !== null) {
            $post += ['csrf_token' => $csrf ? 'testcsrf' : 'wrong'];
            $b = '----chk' . bin2hex(random_bytes(6)); $body = '';
            foreach ($post as $k => $v) foreach ((array)$v as $vv) $body .= "--$b\r\nContent-Disposition: form-data; name=\"" . ($k === 'departments' ? 'departments[]' : $k) . "\"\r\n\r\n$vv\r\n";
            foreach ($files as [$fn, $content, $mime]) $body .= "--$b\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"$fn\"\r\nContent-Type: $mime\r\n\r\n$content\r\n";
            $body .= "--$b--\r\n";
            $o['http']['header'] .= "Content-Type: multipart/form-data; boundary=$b\r\n"; $o['http']['content'] = $body;
        }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 160);
        return [$code, $res, $hd];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; };
    $n = fn($sql) => (int)($q($sql)['n'] ?? -1);
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')));
    $fut = $today->modify('+10 days')->format('Y-m-d'); $far = $today->modify('+400 days')->format('Y-m-d'); $past = $today->modify('-5 days')->format('Y-m-d');
    $mk = fn($title, $end = null) => ['action' => 'create', 'title' => $title, 'counterparty' => 'Acme Corp', 'contract_type' => 'Lease', 'start_date' => '2026-01-01', 'end_date' => $end ?? $far, 'reminder_days' => '30'];

    echo "== Create + real upload (Accounting manager) ==\n";
    [$c, $b] = $req('mgr', 'accounting_contracts.php');
    ok($c === 200 && strpos($b, 'New contract') !== false, "mgr list 200 with New contract button (HTTP $c)");
    [$c, $b] = $req('mgr', 'accounting_contracts.php?new=1');
    ok($c === 200 && strpos($b, 'enctype="multipart/form-data"') !== false && strpos($b, 'name="files[]"') !== false, "mgr new form has file input (HTTP $c)");
    [$c, , $h] = $req('mgr', 'accounting_contracts.php', $mk('Office Lease <b>X</b>'), [['lease.pdf', $PDF, 'application/pdf'], ['scan.png', $PNG, 'image/png']]);
    $con = $q("SELECT id FROM acc_contracts WHERE title LIKE 'Office Lease%'");
    $cid = (int)($con['id'] ?? 0);
    ok($c === 302 && $cid > 0, "create with PDF + PNG -> redirect and row (HTTP $c, id $cid)");
    ok($n("SELECT COUNT(*) n FROM acc_contract_files WHERE contract_id=$cid") === 2, 'two file rows saved');
    $fr = []; $rs = mysqli_query($conn, "SELECT * FROM acc_contract_files WHERE contract_id=$cid ORDER BY id"); while ($r = mysqli_fetch_assoc($rs)) $fr[] = $r;
    $onDisk = $fr && is_file($root . '/' . $fr[0]['stored_path']) && is_file($root . '/' . $fr[1]['stored_path']);
    ok($onDisk, 'both files exist on disk under private_storage/accounting_contracts');
    ok($fr && file_get_contents($root . '/' . $fr[0]['stored_path']) === $PDF, 'stored PDF bytes identical to upload');
    ok($fr && strpos($fr[0]['stored_path'], 'private_storage/accounting_contracts/') === 0 && !preg_match('#lease#i', $fr[0]['stored_path']), 'stored name is random (no original name on disk)');
    ok($n("SELECT COUNT(*) n FROM acc_contract_logs WHERE contract_id=$cid AND action='CREATE'") === 1, 'CREATE log row written');
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Office Lease <b>X</b>' AND created_by=3") === 1, 'created_by = uploader');

    echo "== Detail + download ==\n";
    [$c, $b] = $req('mgr', "accounting_contracts.php?id=$cid");
    ok($c === 200 && strpos($b, '&lt;b&gt;X&lt;/b&gt;') !== false && strpos($b, '<b>X</b>') === false, 'title with HTML is escaped on detail (no XSS)');
    ok(strpos($b, 'accounting_contract_file.php?id=' . $fr[0]['id']) !== false && strpos($b, 'Edit details') !== false && strpos($b, 'Activity') !== false, 'detail shows Open links, Edit details, Activity');
    [$c, $b, $h] = $req('mgr', 'accounting_contract_file.php?id=' . $fr[0]['id']);
    $hs = strtolower(implode("\n", $h));
    ok($c === 200 && $b === $PDF && strpos($hs, 'content-type: application/pdf') !== false && strpos($hs, 'inline') !== false, "PDF download returns exact bytes, inline (HTTP $c)");
    ok(strpos($hs, 'x-content-type-options: nosniff') !== false && strpos($hs, 'content-security-policy: sandbox') !== false && strpos($hs, 'no-store') !== false, 'download has nosniff + CSP sandbox + no-store');
    ok($n("SELECT COUNT(*) n FROM acc_contract_logs WHERE contract_id=$cid AND action='DOWNLOAD'") === 1, 'DOWNLOAD logged');
    [$c, $b] = $req('mgr', 'accounting_contract_file.php?id=' . $fr[1]['id']);
    ok($c === 200 && $b === $PNG, "PNG download exact bytes (HTTP $c)");
    [$c] = $req('mgr', 'accounting_contract_file.php?id=99999');
    ok(in_array($c, [403, 404], true), "unknown file id denied (HTTP $c)");
    [$c] = $req('mgr', 'accounting_contract_file.php?id=0');
    ok(in_array($c, [403, 404], true), "file id 0 denied (HTTP $c)");
    [$c] = $req('mgr', 'accounting_contract_file.php?id=abc');
    ok(in_array($c, [403, 404], true), "non-numeric file id denied (HTTP $c)");
    // tampered stored_path must never leave private_storage/accounting_contracts
    mysqli_query($conn, "UPDATE acc_contract_files SET stored_path='private_storage/accounting_contracts/../../config/database.php' WHERE id=" . (int)$fr[1]['id']);
    [$c, $b] = $req('mgr', 'accounting_contract_file.php?id=' . $fr[1]['id']);
    ok(in_array($c, [403, 404], true) && strpos($b, 'DB_PASS') === false && strpos($b, '<?php') === false, "tampered stored_path (../) is refused (HTTP $c)");
    mysqli_query($conn, "UPDATE acc_contract_files SET stored_path='" . mysqli_real_escape_string($conn, $fr[1]['stored_path']) . "' WHERE id=" . (int)$fr[1]['id']);

    echo "== Upload validation ==\n";
    $cnt0 = $n('SELECT COUNT(*) n FROM acc_contracts');
    $f0 = count(listFiles($store));
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Fake PDF'), [['evil.pdf', "<?php echo 'pwn'; ?>", 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Fake PDF'") === 0, 'PHP code renamed .pdf rejected, no row');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Real PHP'), [['evil.php', "<?php echo 1;", 'application/x-php']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Real PHP'") === 0, '.php upload rejected, no row');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Double ext'), [['evil.php.pdf', "<?php echo 1;", 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Double ext'") === 0, '.php.pdf with PHP content rejected');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Empty file'), [['empty.pdf', '', 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Empty file'") === 0, 'zero-byte file rejected');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Docx file'), [['a.docx', 'PK', 'application/zip']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Docx file'") === 0, '.docx not accepted (PDF/JPG/PNG only)');
    $six = []; for ($i = 1; $i <= 6; $i++) $six[] = ["f$i.pdf", $PDF, 'application/pdf'];
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Six files'), $six);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Six files'") === 0, '6 files rejected, no row');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Mixed bad'), [['ok.pdf', $PDF, 'application/pdf'], ['bad.pdf', 'not a pdf at all', 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Mixed bad'") === 0 && count(listFiles($store)) === $f0, 'good+bad file: nothing saved AND the good file is not left orphaned on disk');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('No file'));
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='No file'") === 0, 'create without a file rejected');
    [$c, $b] = $req('mgr', 'accounting_contracts.php?new=1');
    ok(strpos($b, 'Attach the contract file') !== false || strpos($b, 'role="alert"') !== false, 'after a failed create the user sees an error message on the form');
    [$c] = $req('mgr', 'accounting_contracts.php', $mk('Bad csrf'), [['a.pdf', $PDF, 'application/pdf']], false);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Bad csrf'") === 0 && count(listFiles($store)) === $f0, "wrong CSRF token creates nothing (HTTP $c)");
    ok($n('SELECT COUNT(*) n FROM acc_contracts') === $cnt0, 'contract count unchanged after all rejected uploads');

    echo "== Edit + add files + limit ==\n";
    [$c] = $req('mgr', 'accounting_contracts.php', ['action' => 'update', 'id' => $cid, 'title' => 'Office Lease 2', 'counterparty' => 'Acme', 'contract_type' => '', 'start_date' => '', 'end_date' => $fut, 'reminder_days' => '30']);
    $r = $q("SELECT title,end_date,contract_type FROM acc_contracts WHERE id=$cid");
    ok($c === 302 && $r['title'] === 'Office Lease 2' && $r['end_date'] === $fut && $r['contract_type'] === null, 'update saves; blank type stored as NULL');
    ok($n("SELECT COUNT(*) n FROM acc_contract_logs WHERE contract_id=$cid AND action='EDIT'") === 1, 'EDIT logged');
    $req('mgr', 'accounting_contracts.php', ['action' => 'update', 'id' => $cid, 'title' => 'Bad Dates', 'counterparty' => 'Acme', 'end_date' => '2026-02-31', 'reminder_days' => '30']);
    ok($q("SELECT title FROM acc_contracts WHERE id=$cid")['title'] === 'Office Lease 2', 'impossible date 2026-02-31 rejected, record unchanged');
    $req('mgr', 'accounting_contracts.php', ['action' => 'update', 'id' => 99999, 'title' => 'Ghost', 'counterparty' => 'Acme', 'end_date' => $fut, 'reminder_days' => '30']);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Ghost'") === 0, 'update of missing id creates nothing');
    $req('mgr', 'accounting_contracts.php', ['action' => 'add_files', 'id' => $cid], [['a.pdf', $PDF, 'application/pdf'], ['b.pdf', $PDF, 'application/pdf'], ['c.pdf', $PDF, 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contract_files WHERE contract_id=$cid") === 5, 'add 3 files -> 5 total');
    $f1 = count(listFiles($store));
    $req('mgr', 'accounting_contracts.php', ['action' => 'add_files', 'id' => $cid], [['d.pdf', $PDF, 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contract_files WHERE contract_id=$cid") === 5 && count(listFiles($store)) === $f1, '6th file refused, no orphan on disk');
    [, $b] = $req('mgr', "accounting_contracts.php?id=$cid");
    ok(strpos($b, 'name="files[]"') === false, 'Add-files form hidden once 5 files are on the contract');

    echo "== Double submit / duplicates ==\n";
    $dup = $mk('Dup Click');
    [, $gb] = $req('mgr', 'accounting_contracts.php?new=1'); preg_match('#name="form_token" value="([0-9a-f]+)"#', $gb, $tm); $dup['form_token'] = $tm[1] ?? '';
    $req('mgr', 'accounting_contracts.php', $dup, [['a.pdf', $PDF, 'application/pdf']]);
    $req('mgr', 'accounting_contracts.php', $dup, [['a.pdf', $PDF, 'application/pdf']]);
    $dn = $n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Dup Click'");
    ok($dn === 1, "same create submitted twice -> $dn contract(s) (1 expected; >1 = double-click hole)");

    echo "== List, search, status ==\n";
    $req('mgr', 'accounting_contracts.php', $mk('Soon Ends', $fut), [['a.pdf', $PDF, 'application/pdf']]);
    $req('mgr', 'accounting_contracts.php', $mk('Already Over', $past), [['a.pdf', $PDF, 'application/pdf']]);
    [$c, $b] = $req('mgr', 'accounting_contracts.php?status=Expired');
    ok(strpos($b, 'Already Over') !== false && strpos($b, 'Soon Ends') === false, 'Expired filter shows only the past contract');
    [$c, $b] = $req('mgr', 'accounting_contracts.php?status=Expiring');
    ok(strpos($b, 'Soon Ends') !== false && strpos($b, 'Already Over') === false, 'Expiring filter shows contract ending within reminder window');
    [$c, $b] = $req('mgr', 'accounting_contracts.php?q=' . urlencode('100%_'));
    ok($c === 200 && strpos($b, 'No contracts match') !== false, 'search with % and _ is literal (no match, no error)');
    [$c, $b] = $req('mgr', 'accounting_contracts.php?q=' . urlencode('"><script>alert(1)</script>'));
    ok($c === 200 && strpos($b, '<script>alert(1)</script>') === false, 'search term reflected escaped');
    [$c, $b] = $req('mgr', 'accounting_contracts.php?q=' . urlencode("' OR 1=1 -- "));
    ok($c === 200 && strpos($b, 'No contracts match') !== false, 'SQL-injection style search returns nothing');

    echo "== Other roles ==\n";
    [$c, $b] = $req('acc', 'accounting_contracts.php');
    ok($c === 200 && strpos($b, 'Soon Ends') !== false && strpos($b, 'New contract') !== false, "Accounting staff: list + New contract (HTTP $c)");
    [$c] = $req('acc', 'accounting_contracts.php', $mk('By Staff'), [['a.pdf', $PDF, 'application/pdf']]);
    ok($n("SELECT COUNT(*) n FROM acc_contracts WHERE title='By Staff'") === 1, 'Accounting staff (not only manager) can upload');
    foreach (['ceo' => 'CEO', 'adm' => 'Admin'] as $w => $lbl) {
        [$c, $b] = $req($w, 'accounting_contracts.php');
        ok($c === 200 && strpos($b, 'Soon Ends') !== false && strpos($b, 'New contract') === false, "$lbl sees list, no New contract button (HTTP $c)");
        [$c, $b] = $req($w, "accounting_contracts.php?id=$cid&edit=1");
        ok($c === 200 && strpos($b, 'Edit details') === false && strpos($b, 'name="files[]"') === false && strpos($b, 'value="update"') === false, "$lbl detail: no edit form, no upload form even with &edit=1");
        ok(strpos($b, 'Activity') !== false, "$lbl sees Activity log");
        [$c, $b] = $req($w, 'accounting_contract_file.php?id=' . $fr[0]['id']);
        ok($c === 200 && $b === $PDF, "$lbl can open files");
        $b4 = $n('SELECT COUNT(*) n FROM acc_contracts');
        $req($w, 'accounting_contracts.php', $mk("By $lbl"), [['a.pdf', $PDF, 'application/pdf']]);
        $req($w, 'accounting_contracts.php', ['action' => 'update', 'id' => $cid, 'title' => "Hacked $lbl", 'counterparty' => 'X', 'end_date' => $far, 'reminder_days' => '5']);
        $req($w, 'accounting_contracts.php', ['action' => 'add_files', 'id' => $cid], [['x.pdf', $PDF, 'application/pdf']]);
        ok($n('SELECT COUNT(*) n FROM acc_contracts') === $b4 && $n("SELECT COUNT(*) n FROM acc_contracts WHERE title='Hacked $lbl'") === 0 && $n("SELECT COUNT(*) n FROM acc_contract_files WHERE contract_id=$cid") === 5, "$lbl POST create/update/add_files all blocked");
    }
    [$c, $b] = $req('hr', 'accounting_contracts.php');
    ok($c !== 200 || strpos($b, 'Soon Ends') === false, "HR staff cannot see the list (HTTP $c)");
    [$c, $b] = $req('hr', "accounting_contracts.php?id=$cid");
    ok(strpos($b, 'Office Lease 2') === false, "HR staff cannot open a contract by id (HTTP $c)");
    [$c, $b] = $req('hr', 'accounting_contract_file.php?id=' . $fr[0]['id']);
    ok($b !== $PDF && in_array($c, [302, 403, 404], true), "HR staff cannot download a file (HTTP $c)");
    $b4 = $n('SELECT COUNT(*) n FROM acc_contracts');
    $req('hr', 'accounting_contracts.php', $mk('By HR'), [['a.pdf', $PDF, 'application/pdf']]);
    $req('hr', 'accounting_contracts.php', ['action' => 'access', 'id' => $cid, 'departments' => ['HR']]);
    ok($n('SELECT COUNT(*) n FROM acc_contracts') === $b4 && $n("SELECT COUNT(*) n FROM acc_contract_access WHERE contract_id=$cid") === 0, 'HR POST create/access blocked, no access row granted');
    [$c, $b] = $req('mgr', 'accounting_contracts.php', ['action' => 'access', 'id' => $cid, 'departments' => ['HR']]);
    ok($n("SELECT COUNT(*) n FROM acc_contract_access WHERE contract_id=$cid") <= 1, 'access action by Accounting still writes at most the posted dept (sharing is off in UI)');
    mysqli_query($conn, "DELETE FROM acc_contract_access WHERE contract_id=$cid");
    [$c, $b] = $req('hr', "accounting_contracts.php?id=$cid");
    ok(strpos($b, 'Office Lease 2') === false, 'HR still blocked after an access row exists (ORDESK_CONTRACTS_SHARE=false)');

    echo "== Sidebar + bell ==\n";
    [, $b] = $req('acc', 'accounting_contracts.php');
    ok(strpos($b, 'href="accounting_contracts.php"') !== false, 'sidebar: Contracts link for Accounting');
    [, $b] = $req('ceo', 'accounting_contracts.php');
    ok(strpos($b, 'href="accounting_contracts.php"') !== false, 'sidebar: Contracts link for CEO');
    [, $b] = $req('adm', 'accounting_contracts.php');
    ok(strpos($b, 'href="accounting_contracts.php"') !== false, 'sidebar: Contracts link for Admin');
    [, $b] = $req('hr', 'accounting_calendar.php');
    ok(strpos($b, 'href="accounting_contracts.php"') === false, 'sidebar: no Contracts link for HR');
    [$c, $b] = $req('acc', 'live_notifications.php?modules=ACCOUNTING_CON');
    $items = array_values(array_filter((array)(json_decode($b, true)['snapshot']['items'] ?? []), fn($i) => ($i['module'] ?? '') === 'ACCOUNTING_CON'));
    ok($c === 200 && $items && strpos(json_encode($items), 'Soon Ends') !== false, 'bell: Accounting gets expiring-contract item (items ' . count($items) . ')');
    [$c, $b] = $req('hr', 'live_notifications.php?modules=ACCOUNTING_CON');
    $items = array_values(array_filter((array)(json_decode($b, true)['snapshot']['items'] ?? []), fn($i) => ($i['module'] ?? '') === 'ACCOUNTING_CON'));
    ok(!$items, 'bell: HR gets no contract items');

    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response' . ($phpErr ? ': ' . $phpErr[0] : ''));
    echo "\nRESULT: $pass passed, $fail failed\n";
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    foreach (array_diff(listFiles($store), $before) as $f) @unlink($f);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
    echo "Test files removed from private_storage/accounting_contracts\n";
}
