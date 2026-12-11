<?php
/* V2.1018 DEEP check for ceo_approval_form.php (LGT Approval Form for a COMPLETED request). CLI only.
   Same harness as check_a.php: private php -S (port 8133) on a schema-only fixture DB, fake sessions via charges-billing-flow/http_prepend.php.
   Real export: headless Edge + a tiny node CDP script (temp files) against a 2nd private server (8134, fixed fake session). Everything is cleaned up in finally. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
$port = 8133; $port2 = 8134; $dbgPort = 9334;
$db = 'ordesk_chk_form_' . bin2hex(random_bytes(4));
$tmp = sys_get_temp_dir();
$tag = bin2hex(random_bytes(3));
$prof = "$tmp/chk-edge-prof-$tag"; $dl = "$tmp/chk-dl-$tag"; $pp = "$root/tasks/lgt-treasury/chk-form-prepend-$tag.php"; // not in %TEMP%: 8.3 short paths contain '~', which php -d parses as an operator
$js = "$tmp/chk-form-export-$tag.js"; $js = "$tmp/chk-form-export-$tag.js";
$pass = 0; $fail = 0; $proc = null; $proc2 = null; $edgeProc = null; $created = false; $phpErr = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function rrm($p) { if (is_dir($p)) { foreach (scandir($p) as $f) if ($f !== '.' && $f !== '..') rrm("$p/$f"); @rmdir($p); } elseif (file_exists($p)) @unlink($p); }
$U = [];
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    mysqli_report(MYSQLI_REPORT_OFF); // migrations may re-add columns the cloned schema already has
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury', 'V2_1018_lgt_direct_treasury'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [40, 'STAFF', 'MIS'], 'acc' => [2, 'STAFF', 'ACCOUNTING'], 'ceo' => [4, 'CEO', 'CEO'], 'cash' => [10, 'STAFF', 'CASH MANAGEMENT'],
             'hr' => [22, 'STAFF', 'HR'], 'bill' => [21, 'STAFF', 'BILLING'], 'adx' => [31, 'ADMIN', 'MIS']];
    foreach ($spec as $k => [$id, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','u$id@chk.test','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@chk.test", 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES (41,'Evil <img src=x onerror=alert(2)>','u41@chk.test','STAFF','HR','','ACTIVE')");
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    $http = function ($who, $path, $post = null) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; };
    $has = fn($b, $s) => strpos($b, $s) !== false;
    $form = fn($who, $id) => $http($who, "ceo_approval_form.php?id=$id");
    $vp = fn($ca) => "ceo_approvals.php?mode=view&id=$ca";
    $act = function ($who, $path, $post, $viewPath) use ($http) {
        $http($who, $viewPath); [$c] = $http($who, $path, $post); [, $b] = $http($who, $viewPath);
        $f = preg_match('#<div class="ap-alert ap-(ok|err)"[^>]*>(.*?)</div>#s', $b, $m) ? [$m[1], html_entity_decode(trim(strip_tags($m[2])), ENT_QUOTES)] : ['', ''];
        return ['c' => $c, 't' => $f[0], 'm' => $f[1], 'b' => $b];
    };
    $tok = function ($who, $path) use ($http) { [, $b] = $http($who, $path); return preg_match('/name="form_token" value="([0-9a-f]+)"/', $b, $m) ? $m[1] : ''; };
    $create = function ($who, $over = []) use ($http, $tok, $q) {
        $before = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        $f = ['action' => 'create', 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')),
              'involved_1' => ['MIS'], 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT', 'HR'], 'has_budget' => '1', 'budget_amount' => '80,000', 'form_token' => $tok($who, 'ceo_approvals.php?mode=new')];
        $http($who, 'ceo_approvals.php', $over + $f);
        $after = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        return $after > $before ? $after : 0;
    };
    $approve = fn($ca) => $http('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $ca, 'decision' => 'APPROVE', 'comment' => '', 'priority' => 'NORMAL']);
    $relIds = function ($ca) use ($conn) { $o = []; $r = mysqli_query($conn, "SELECT id FROM acc_payment_releases WHERE ceo_approval_id=$ca ORDER BY release_no"); while ($x = mysqli_fetch_assoc($r)) $o[] = (int)$x['id']; return $o; };
    $sign = function ($b) { $i = strpos($b, 'class="adt-sign"'); $j = strpos($b, '<script src=', (int)$i); return $i === false ? '' : substr($b, $i, ($j === false ? strlen($b) : $j) - $i); };
    $names = function ($b) use ($sign) { preg_match_all('#<strong>(.*?)</strong>#s', $sign($b), $m); return $m[1]; };
    $esc = fn($v) => $v === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, (string)$v) . "'";
    /** Direct fixture insert (legacy / edge states). rec = [[dept, sort_no, status, done_by, done_at]]. */
    $seq = 5000;
    $mk = function (array $o = []) use ($conn, $esc, &$seq) {
        $seq++;
        $d = $o + ['status' => 'APPROVED', 'rn' => 'User 40', 're' => 'u40@chk.test', 'rd' => 'MIS', 'desc' => 'Plain request', 'payee' => null, 'budget' => null, 'by' => 4, 'at' => '2026-12-02 09:30:00',
                   'type' => null, 'rec' => [['HR', 2, 'DONE', 22, '2026-12-03 10:00:00']]];
        $ok = mysqli_query($conn, "INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,description,payee,budget_amount,priority,status,decided_by,decided_at,request_type,created_at)
            VALUES ('CEO-$seq',40," . $esc($d['rn']) . ',' . $esc($d['re']) . ',' . $esc($d['rd']) . ",'OTHER'," . $esc($d['desc']) . ',' . $esc($d['payee']) . ',' . $esc($d['budget']) . ",'NORMAL'," . $esc($d['status']) . ',' . $esc($d['by']) . ',' . $esc($d['at']) . ',' . $esc($d['type']) . ",'2026-12-01 08:00:00')");
        if (!$ok) { echo "FIXTURE ERROR: " . mysqli_error($conn) . "\n"; return 0; }
        $id = (int)mysqli_insert_id($conn);
        mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no,status) VALUES ($id," . $esc($d['rd']) . ",1,'OPEN')");
        foreach ($d['rec'] as [$dep, $sn, $st, $by, $at]) mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no,status,done_by,done_at) VALUES ($id," . $esc($dep) . ",$sn," . $esc($st) . ',' . $esc($by) . ',' . $esc($at) . ')');
        return $id;
    };

    echo "== Scenario 1: completed treasury LGT (budget 80,000; ACCOUNTING + CASH MANAGEMENT + HR receivers; 2 releases paid) ==\n";
    $A = $create('req');
    ok($A > 0, 'create A via HTTP');
    $approve($A);
    $http('acc', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $A, 'amount' => '50,000']);
    $http('acc', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $A, 'amount' => '30,000']);
    [$a1, $a2] = $relIds($A) + [0, 0];
    ok($a1 > 0 && $a2 > 0, 'two releases sent');
    [$c0, $b0] = $form('ceo', $A);
    ok($c0 === 200 && $has($b0, 'class="adt-sign"') && $has($b0, 'APPROVED BY LGT'), "V2.1020 rule: at APPROVED (receivers still OPEN) the form opens with the APPROVED BY LGT banner (HTTP $c0)");
    $r = $act('cash', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $a1, 'release_ref' => 'NS-A-001'], 'accounting_payments.php?mode=treasury');
    [$c1, $b1] = $form('ceo', $A);
    ok($r['t'] === 'ok' && $c1 === 200 && $has($b1, 'class="adt-sign"') && $has($b1, 'APPROVED BY LGT'), "after 1st payment (still receivers OPEN) form shown with banner ($r[m])");
    $r = $act('cash', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $a2, 'release_ref' => 'NS-A-002'], 'accounting_payments.php?mode=treasury');
    [$c2, $b2] = $form('ceo', $A);
    ok($r['t'] === 'ok' && $c2 === 200 && $has($b2, 'class="adt-sign"') && $has($b2, 'APPROVED BY LGT') && $q("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$A AND sort_no>=2 AND status='OPEN'")['n'] === '1', 'after both payments ACCOUNTING+CASH done but HR still OPEN -> form available (opens at APPROVED)');
    $r = $act('hr', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $A, 'note' => ''], $vp($A));
    ok($r['t'] === 'ok' && $q("SELECT status FROM ceo_approvals WHERE id=$A")['status'] === 'APPROVED', "HR Mark done ($r[m])");
    $no = 'LGT-' . str_pad((string)(int)preg_replace('/\D/', '', (string)$q("SELECT approval_no a FROM ceo_approvals WHERE id=$A")['a']), 3, '0', STR_PAD_LEFT);
    $ceoSign = null;
    foreach (['req' => 'requester', 'ceo' => 'CEO', 'adx' => 'admin', 'acc' => 'Accounting', 'cash' => 'Cash Management', 'hr' => 'another receiver (HR)'] as $w => $label) {
        [$c, $b] = $form($w, $A);
        ok($c === 200, "$label gets 200 (HTTP $c)");
        ok($has($b, $no) && $has($b, 'User 40') && $has($b, 'Dell Philippines') && $has($b, '&#8369;80,000.00') && $has($b, 'Pay supplier for display cases.'), "$label: LGT no, requester, payee, budget, description");
        ok($has($b, '>Releases<') && $has($b, 'NS-A-001') && $has($b, 'NS-A-002') && $has($b, '&#8369;50,000.00') && $has($b, '&#8369;30,000.00') && $has($b, '<th scope="row" colspan="2">Total paid</th><td colspan="2"><strong>&#8369;80,000.00</strong>'), "$label: releases table with control nos + total 80,000.00", preg_replace('/\s+/', ' ', substr(strip_tags((string)substr($b, (int)strpos($b, '>Releases<'), 1500)), 0, 260)));
        $nm = $names($b); sort($nm);
        ok($nm === ['User 10', 'User 2', 'User 22', 'User 4', 'User 40'], "$label: signatures = requester 40, LGT approver 4, Accounting = release #1 sender 2, Cash = payer 10, HR done-by 22", implode('|', $nm));
        ok($has($b, 'Requested &middot;') && $has($b, 'LGT approval &middot;') && $has($b, 'Accounting done &middot;') && $has($b, 'Cash Management done &middot;') && $has($b, 'HR done &middot;'), "$label: signature captions incl. each receiver department");
        ok($has($b, 'data-adt-dl="pdf">Download PDF<') && $has($b, 'data-adt-dl="jpg">Download JPEG<') && $has($b, 'window.print()') && $has($b, '>Print<'), "$label: Download PDF / JPEG / Print buttons");
        ok($has($b, '<dt>Request type</dt>') && $has($b, '<dt>Date approved</dt><dd>Dec') || $has($b, '<dt>Date approved</dt>'), "$label: meta rows (type, dates)");
        if ($w === 'ceo') $ceoSign = $sign($b);
    }
    foreach (['bill' => 'unrelated dept (BILLING)'] as $w => $label) {
        [$c, $b] = $form($w, $A);
        ok($c === 403 && !$has($b, 'Dell Philippines') && !$has($b, 'NS-A-001') && !$has($b, 'class="adt-sign"'), "$label: forbidden, no content leaked (HTTP $c)");
    }
    echo "== Scenario 1b: not-available states (no content leaked) ==\n";
    $secret = ['desc' => 'SECRET-DESC-XYZ', 'payee' => 'SECRET-PAYEE-XYZ'];
    $done = [['HR', 2, 'DONE', 22, '2026-12-03 10:00:00']]; $open = [['HR', 2, 'OPEN', null, null]];
    $states = [
        'PENDING' => $mk($secret + ['status' => 'PENDING', 'by' => null, 'at' => null, 'rec' => $open]),
        'PENDING with all receivers DONE' => $mk($secret + ['status' => 'PENDING', 'by' => null, 'at' => null, 'rec' => $done]),
        'APPROVED, one receiver OPEN' => $mk($secret + ['rec' => [['HR', 2, 'DONE', 22, '2026-12-03 10:00:00'], ['ACCOUNTING', 3, 'OPEN', null, null]]]),
        'APPROVED, receiver RETURN' => $mk($secret + ['rec' => [['ACCOUNTING', 2, 'RETURN', 2, null]]]),
        'APPROVED, no receivers' => $mk($secret + ['rec' => []]),
        'RETURNED' => $mk($secret + ['status' => 'RETURNED', 'rec' => $done]),
        'DECLINED' => $mk($secret + ['status' => 'DECLINED', 'rec' => $done]),
        'CANCELLED' => $mk($secret + ['status' => 'CANCELLED', 'rec' => $done]),
    ];
    $apprOpen = ['APPROVED, one receiver OPEN', 'APPROVED, receiver RETURN', 'APPROVED, no receivers']; // V2.1020: the form opens at APPROVED
    foreach ($states as $label => $id) {
        foreach (['ceo', 'req', 'hr', 'adx'] as $w) {
            [$c, $b] = $form($w, $id);
            if (in_array($label, $apprOpen, true) && ($w !== 'hr' || $label === 'APPROVED, one receiver OPEN')) {
                ok($id > 0 && $c === 200 && $has($b, 'SECRET-') && $has($b, 'APPROVED BY LGT') && $has($b, 'class="adt-sign"'), "$label as $w: form opens with banner (HTTP $c)");
            } elseif (in_array($label, $apprOpen, true)) {
                ok($id > 0 && $c === 403 && !$has($b, 'SECRET-') && !$has($b, 'class="adt-sign"') && !$has($b, 'data-adt-dl'), "$label as $w (not involved): forbidden, nothing leaked (HTTP $c)");
            } else {
                ok($id > 0 && ($c === 404 || ($w === 'hr' && $c === 403)) && !$has($b, 'SECRET-') && !$has($b, 'class="adt-sign"') && !$has($b, 'data-adt-dl'), "$label as $w: not found, nothing leaked (HTTP $c)");
            }
        }
    }
    foreach (['id=999999', 'id=0', 'id=abc', 'id=-3', 'id=', ''] as $qs) {
        [$c, $b] = $http('ceo', 'ceo_approval_form.php' . ($qs === '' ? '' : "?$qs"));
        ok($c === 404 && !$has($b, 'class="adt-sign"') && !$has($b, 'data-adt-dl'), "ceo_approval_form.php?$qs -> not found (HTTP $c)");
    }
    [$c, $b] = $http('hr', 'ceo_approval_form.php?id=' . $states['APPROVED, one receiver OPEN']);
    ok($c === 200 && $has($b, 'APPROVED BY LGT'), "receiver HR on APPROVED request (other receiver OPEN): form opens (HTTP $c)");
    [$c, $b] = $http('bill', 'ceo_approval_form.php?id=' . $states['PENDING']);
    ok($c === 403 && !$has($b, 'SECRET-'), "unrelated dept on PENDING: forbidden, nothing leaked (HTTP $c)");

    echo "== Scenario 2: completed plain LGT (no budget, no releases, one receiver via Mark done) ==\n";
    $P = $create('req', ['has_budget' => '0', 'budget_amount' => '', 'payee' => '', 'involved_2' => ['HR']]);
    if ($P === 0) { echo "NOTE  plain create via HTTP refused; using direct fixture row, Mark done still via HTTP\n"; $P = $mk(['desc' => 'Plain LGT request.', 'rec' => [['HR', 2, 'OPEN', null, null]]]); }
    else $approve($P);
    $r = $act('hr', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $P, 'note' => 'ok'], $vp($P));
    ok($r['t'] === 'ok' && $q("SELECT status FROM ceo_approval_involved WHERE approval_id=$P AND sort_no>=2")['status'] === 'DONE', "plain LGT: HR Mark done ($r[m])");
    $noP = 'LGT-' . str_pad((string)(int)preg_replace('/\D/', '', (string)$q("SELECT approval_no a FROM ceo_approvals WHERE id=$P")['a']), 3, '0', STR_PAD_LEFT);
    foreach (['req', 'ceo', 'hr', 'adx'] as $w) {
        [$c, $b] = $form($w, $P);
        $nm = $names($b); sort($nm);
        ok($c === 200 && $has($b, $noP) && !$has($b, '>Releases<') && !$has($b, '<dt>Budget</dt>') && !$has($b, '<dt>Payee</dt>') && $has($b, 'data-adt-dl="pdf"') && $nm === ['User 22', 'User 4', 'User 40'], "plain LGT as $w: loads, no Releases/Budget/Payee, 3 signatures (HTTP $c)", implode('|', $nm));
    }

    echo "== Scenario 3: legacy / edge data ==\n";
    $E1 = $mk(['by' => 9999, 'rec' => [['HR', 2, 'DONE', null, null]], 'desc' => 'Legacy row']);
    [$c, $b] = $form('ceo', $E1);
    ok($c === 200 && $names($b) === ['User 40', '-', '-'] && $has($sign($b), 'HR done &middot; -') && $has($sign($b), 'LGT approval &middot; Dec 2, 2026') , "done_by NULL + deleted approver -> '-' (HTTP $c)", implode('|', $names($b)));
    $E1b = $mk(['by' => null, 'at' => null, 'rec' => [['HR', 2, 'DONE', 8888, null]]]);
    [$c, $b] = $form('ceo', $E1b);
    ok($c === 200 && $names($b) === ['User 40', '-', '-'] && $has($b, '<dt>Date approved</dt><dd>-</dd>'), "decided_by/at NULL + deleted done_by user -> '-' and Date approved '-' (HTTP $c)", implode('|', $names($b)));
    $xss = "<script>alert(\"d\")</script> \"dq\" 'sq' & <img src=x onerror=alert(1)>";
    $E2 = $mk(['desc' => $xss, 'payee' => $xss, 'rn' => "O'Brien <b>x</b>", 'budget' => '1234.5', 'rec' => [['HR', 2, 'DONE', 41, '2026-12-03 10:00:00']]]);
    [$c, $b] = $form('ceo', $E2);
    $esc2 = '&lt;script&gt;alert(&quot;d&quot;)&lt;/script&gt; &quot;dq&quot; &#039;sq&#039; &amp; &lt;img src=x onerror=alert(1)&gt;';
    ok($c === 200 && substr_count($b, $esc2) === 2 && !$has($b, '<script>alert("d")') && !$has($b, '<img src=x') && !$has($b, '<b>x</b>'), "description + payee with <script>/quotes escaped (HTTP $c)");
    ok($has($b, 'O&#039;Brien &lt;b&gt;x&lt;/b&gt;') && $has($b, 'Evil &lt;img src=x onerror=alert(2)&gt;') && $has($b, '&#8369;1,234.50'), 'requester name and done-by name escaped; budget 1,234.50 formatted');
    $E3 = $mk(['desc' => str_repeat('Long text 0123456789 ', 1500) . str_repeat('A', 3000) . 'TAILMARK', 'payee' => str_repeat('P', 170), 'rd' => 'STOCK MANAGEMENT', 'budget' => '99999999.99', 'type' => 'PO_APPROVAL',
        'rec' => [['HR', 2, 'DONE', 22, '2026-12-03 10:00:00'], ['MIS', 3, 'DONE', 22, '2026-12-03 10:00:00'], ['ACCOUNTING', 4, 'DONE', 2, '2026-12-03 10:00:00'], ['CASH MANAGEMENT', 5, 'DONE', 10, '2026-12-03 10:00:00'], ['ADMIN OFFICE', 6, 'DONE', 22, '2026-12-03 10:00:00']]]);
    [$c, $b] = $form('ceo', $E3);
    ok($c === 200 && $has($b, 'TAILMARK') && $has($b, 'overflow-wrap:anywhere') && count($names($b)) === 7 && $has($b, 'Stock Control') && $has($b, 'Admin Section') && $has($b, '&#8369;99,999,999.99'), 'very long description (~35 KB) + 5 receivers + Stock Control/Admin Section names (HTTP ' . $c . ')', (string)count($names($b)));
    $E5 = $mk(['rn' => '', 're' => 'legacy@chk.test', 'rec' => [['HR', 2, 'DONE', 22, '2026-12-03 10:00:00']]]);
    [$c, $b] = $form('ceo', $E5);
    ok($c === 200 && $has($b, '<dt>Requester</dt><dd>legacy@chk.test</dd>') && in_array('legacy@chk.test', $names($b), true) && !$has($b, '<dt>Request type</dt>') && !$has($b, '<dt>Payee</dt>'), "requester without name -> email; no type/payee rows (HTTP $c)");
    $E4 = $mk(['budget' => '1500.50', 'payee' => 'Partial Payee', 'rec' => [['ACCOUNTING', 2, 'DONE', 10, '2026-12-03 10:00:00']]]);
    mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,ceo_approval_id,release_no,amount,status,sent_by,sent_at,released_by,released_at,release_ref) VALUES (NULL,$E4,1,1000.50,'RELEASED',2,NOW(),10,'2026-12-03'," . $esc('NS-<b>1') . "),(NULL,$E4,2,500.00,'SENT',2,NOW(),NULL,NULL,NULL)");
    [$c, $b] = $form('ceo', $E4);
    ok($c === 200 && $has($b, 'NS-&lt;b&gt;1') && $has($b, '<strong>&#8369;1,000.50</strong>') && !$has($b, '&#8369;1,500.50</strong>') && $has($b, '<td>-</td><td>-</td></tr>'), "unpaid (SENT) release shows '-' and is left out of the total (HTTP $c)", substr(strip_tags((string)substr($b, (int)strpos($b, '>Releases<'), 900)), 0, 300));

    echo "== Scenario 4: 'Download approval form' button on ceo_approvals.php?mode=view ==\n";
    $btn = fn($b, $id) => $has($b, 'href="ceo_approval_form.php?id=' . $id . '"') && $has($b, 'Download approval form');
    foreach (['req', 'ceo', 'adx', 'acc', 'cash', 'hr'] as $w) { [$c, $b] = $http($w, $vp($A)); ok($c === 200 && $btn($b, $A), "completed A: button visible to $w (HTTP $c)"); }
    [$c, $b] = $http('bill', $vp($A));
    ok(!$btn($b, $A) && !$has($b, 'ceo_approval_form.php') && !$has($b, 'Dell Philippines'), "completed A: unrelated user sees no button and no content (HTTP $c)");
    foreach ($states as $label => $id) {
        foreach (['ceo', 'req', 'hr'] as $w) {
            $exp = in_array($label, $apprOpen, true) && ($w !== 'hr' || $label === 'APPROVED, one receiver OPEN'); // V2.1020: button at APPROVED for people who can view
            [$c, $b] = $http($w, $vp($id));
            ok($has($b, 'ceo_approval_form.php') === $exp && $has($b, 'Download approval form') === $exp, "$label: button " . ($exp ? 'shown' : 'hidden') . " for $w (HTTP $c)");
        }
    }
    // a request that is APPROVED but still OPEN (fresh via HTTP): V2.1020 shows the button
    $O = $create('req'); $approve($O);
    foreach (['ceo', 'req', 'acc'] as $w) { [$c, $b] = $http($w, $vp($O)); ok($c === 200 && $btn($b, $O), "live APPROVED/OPEN request: button shown for $w (HTTP $c)"); }
    [$c, $b] = $http('req', $vp($P)); ok($c === 200 && $btn($b, $P), 'completed plain LGT: button visible to requester');

    echo "== Scenario 5: Admin Access (acting as user) sees the same as the acting user ==\n";
    $snap = ['user_id' => 31, 'full_name' => 'User 31', 'email' => 'u31@chk.test', 'role' => 'ADMIN', 'department' => 'MIS', 'branch' => '', 'sc_tag' => ''];
    foreach (['acc', 'cash', 'req', 'hr', 'bill'] as $t) $U["as_$t"] = $U[$t] + ['ordesk_admin_actor' => $snap, 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_target_user_id' => $U[$t]['user_id']];
    foreach (['acc', 'cash', 'req', 'hr'] as $t) {
        [$c, $b] = $form("as_$t", $A);
        ok($c === 200 && $sign($b) === $ceoSign && $has($b, $no) && $has($b, 'NS-A-002') && $has($b, 'data-adt-dl="jpg"'), "acting as $t: same form and signatures as CEO (HTTP $c)");
        [$c, $b] = $http("as_$t", $vp($A)); ok($c === 200 && $btn($b, $A), "acting as $t: button on view page");
    }
    [$c, $b] = $form('as_bill', $A);
    ok($c === 403 && !$has($b, 'NS-A-001'), "acting as unrelated BILLING user: forbidden like the user (HTTP $c)");
    [$c, $b] = $form('as_hr', $states['APPROVED, one receiver OPEN']);
    ok($c === 200 && $has($b, 'SECRET-') && $has($b, 'APPROVED BY LGT'), "acting as HR on APPROVED request (other receiver OPEN): form opens like HR (HTTP $c)");

    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response', implode(' || ', array_slice($phpErr, 0, 3)));

    echo "== Scenario 6: REAL export (headless Edge + node CDP) of the form as Cash Management ==\n";
    $nodeSrc = <<<'JS'
const [,, dbg, base, dir, pdfLib, jobsJson] = process.argv;
const fs = require('fs'); const out = { steps: [] };
const sleep = ms => new Promise(r => setTimeout(r, ms));
setTimeout(() => { out.fatal = 'hard timeout 190s'; console.log(JSON.stringify(out)); process.exit(0); }, 190000);
async function getJson(p) { for (let i = 0; i < 40; i++) { try { return await (await fetch(`http://127.0.0.1:${dbg}${p}`)).json(); } catch (e) { await sleep(500); } } throw new Error('devtools not reachable'); }
function conn(u) { return new Promise((res, rej) => { const ws = new WebSocket(u); let id = 0; const pend = new Map(); const ev = [];
  ws.onmessage = m => { const d = JSON.parse(m.data); if (d.id && pend.has(d.id)) { pend.get(d.id)(d); pend.delete(d.id); } else ev.push(d); };
  ws.onopen = () => res({ ev, send: (method, params = {}) => new Promise(r => { const i = ++id; pend.set(i, r); ws.send(JSON.stringify({ id: i, method, params })); }) });
  ws.onerror = () => rej(new Error('ws error')); }); }
const HOOK = `window.__blobs=[];window.__names=[];(function(){var oc=URL.createObjectURL;URL.createObjectURL=function(b){var e={type:b.type,size:b.size,head:'',blob:b};window.__blobs.push(e);try{var fr=new FileReader();fr.onload=function(){e.head=Array.from(new Uint8Array(fr.result)).map(function(x){return x.toString(16).padStart(2,'0')}).join('')};fr.readAsArrayBuffer(b.slice(0,8))}catch(x){e.head='ERR'}return oc.call(URL,b)};var ac=HTMLAnchorElement.prototype.click;HTMLAnchorElement.prototype.click=function(){window.__names.push(this.download);return ac.call(this)}})();`;
async function ev(p, expression, extra = {}) { return (await p.send('Runtime.evaluate', { expression, returnByValue: true, ...extra })).result?.result?.value; }
async function waitBlob(p, ms) { const t0 = Date.now(); while (Date.now() - t0 < ms) { const v = await ev(p, 'JSON.stringify({b:window.__blobs,n:window.__names})'); const j = JSON.parse(v || '{"b":[]}'); if (j.b.length && j.b[0].head) return { ms: Date.now() - t0, ...j }; await sleep(300); } return { ms: -1 }; }
(async () => {
  try {
    const ver = await getJson('/json/version'); const b = await conn(ver.webSocketDebuggerUrl);
    const pg = (await getJson('/json/list')).find(t => t.type === 'page'); const p = await conn(pg.webSocketDebuggerUrl);
    await p.send('Page.enable'); await p.send('Runtime.enable'); await p.send('Log.enable');
    await p.send('Page.addScriptToEvaluateOnNewDocument', { source: HOOK });
    const logs = () => p.ev.filter(e => ['Runtime.consoleAPICalled', 'Runtime.exceptionThrown', 'Log.entryAdded'].includes(e.method)).map(e => e.method.split('.')[1] + ': ' + JSON.stringify(e.params).slice(0, 220)).slice(0, 4);
    for (const job of JSON.parse(jobsJson)) {
      p.ev.length = 0; await p.send('Page.navigate', { url: `${base}/ceo_approval_form.php?id=${job.id}` });
      const t0 = Date.now(); while (Date.now() - t0 < 30000 && !p.ev.some(e => e.method === 'Page.loadEventFired')) await sleep(200);
      const ready = (await p.send('Runtime.evaluate', { expression: `typeof html2canvas+'/'+typeof PDFLib+'/'+!!document.querySelector('[data-adt-dl=jpg]')`, returnByValue: true })).result?.result?.value;
      const info = (await p.send('Runtime.evaluate', { expression: "location.href+' | '+document.title+' | '+document.body.innerText.slice(0,160).replace(/\\s+/g,' ')", returnByValue: true })).result?.result?.value;
      out.steps.push({ id: job.id, ready, info });
      await ev(p, `window.__t={};(function(){var h=window.html2canvas;window.html2canvas=function(){var t=performance.now();return h.apply(this,arguments).then(function(r){window.__t.h2c=(performance.now()-t)/1000;return r})};var D=PDFLib.PDFDocument.prototype;['embedJpg','save'].forEach(function(m){var o=D[m];D[m]=function(){var t=performance.now(),self=this;return o.apply(self,arguments).then(function(r){window.__t[m]=(performance.now()-t)/1000;return r})}})})()`);
      for (const k of job.kinds) {
        await ev(p, `window.__t={};window.__blobs=[];window.__names=[];document.querySelector('[data-adt-dl=${k}]').click()`);
        const w = await waitBlob(p, 40000); const ms = w.ms;
        const err = (await p.send('Runtime.evaluate', { expression: `document.getElementById('adt-dl-error').hidden ? '' : document.getElementById('adt-dl-error').textContent`, returnByValue: true })).result?.result?.value;
        const exc = p.ev.filter(e => e.method === 'Runtime.exceptionThrown').map(e => e.params.exceptionDetails.text + ' ' + (e.params.exceptionDetails.exception?.description || '')).slice(0, 2);
        const o = { id: job.id, kind: k, ms, err, exc, blob: w.b?.[0], names: w.n, t: JSON.parse(await ev(p, 'JSON.stringify(window.__t)') || '{}'), logs: ms < 0 ? logs() : [] };
        if (ms < 0) { // does the engine work at all in this Edge?
          o.direct = await Promise.race([ev(p, `html2canvas(document.getElementById('adt-form-card'),{scale:2,backgroundColor:'#ffffff'}).then(c=>c.width+'x'+c.height+' jpeg='+c.toDataURL('image/jpeg',0.92).length,e=>'REJECT '+e)`, { awaitPromise: true }), sleep(40000).then(() => 'direct html2canvas also hung 40s')]);
        } else if (k === 'pdf') { // page count: read the real captured blob and load it with the app's own pdf-lib
          try { const b64 = await ev(p, `new Promise(r=>{var fr=new FileReader();fr.onload=function(){r(fr.result.split(',')[1])};fr.readAsDataURL(window.__blobs[0].blob)})`, { awaitPromise: true });
            o.pages = (await require(pdfLib).PDFDocument.load(Buffer.from(b64, 'base64'))).getPageCount(); } catch (e) { o.pdfErr = String(e).slice(0, 120); }
        }
        out.steps.push(o);
      }
    }
  } catch (e) { out.fatal = String(e).slice(0, 200); }
  console.log(JSON.stringify(out)); process.exit(0);
})();
JS;
    file_put_contents($js, $nodeSrc);
    file_put_contents($pp, '<?php $j=json_decode((string)getenv("CHK_EDGE_SESSION"),true); if(is_array($j)){session_save_path(sys_get_temp_dir());session_name("ORDESKSESSID");session_id("chkedge".md5(json_encode($j)));session_start();foreach($j as $k=>$v)$_SESSION[$k]=$v;$_SESSION["csrf_token"]="testcsrf";}');
    putenv('CHK_EDGE_SESSION=' . json_encode($U['cash']));
    $proc2 = proc_open('"' . PHP_BINARY . '" -d "auto_prepend_file=' . $pp . '" -S 127.0.0.1:' . $port2 . ' -t "' . $root . '"', [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes2);
    usleep(1500000);
    mkdir($dl, 0777, true); mkdir($prof, 0777, true);
    $edgeProc = proc_open([$edge, '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', "--remote-debugging-port=$dbgPort", "--user-data-dir=$prof", '--window-size=1280,1400', 'about:blank'], [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes3);
    $baseA = $no . '-approval-form';
    $noE3 = 'LGT-' . str_pad((string)(int)preg_replace('/\D/', '', (string)$q("SELECT approval_no a FROM ceo_approvals WHERE id=$E3")['a']), 3, '0', STR_PAD_LEFT);
    // E3 (long text, all sections) must be viewable by the Cash user: make CASH MANAGEMENT a receiver (it is, sort 5) -> ok
    $jobs = json_encode([['id' => $A, 'base' => $baseA, 'kinds' => ['jpg', 'pdf', 'jpg', 'pdf']], ['id' => $A, 'base' => $baseA, 'kinds' => ['pdf', 'jpg']], ['id' => $E3, 'base' => $noE3 . '-approval-form', 'kinds' => ['pdf']]]);
    $np = proc_open(['node', $js, (string)$dbgPort, "http://127.0.0.1:$port2", $dl, "$root/assets/vendor/report/pdf-lib-1.17.1.min.js", $jobs], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $np_pipes);
    $outTxt = stream_get_contents($np_pipes[1]); $errTxt = stream_get_contents($np_pipes[2]); proc_close($np);
    $res = json_decode(trim($outTxt), true);
    echo 'NOTE  node result: ' . substr(trim($outTxt) . ($errTxt ? " STDERR: $errTxt" : ''), 0, 900) . "\n";
    if (!is_array($res)) ok(false, 'export automation ran', 'no JSON from node: ' . substr($errTxt, 0, 200));
    else {
        ok(!isset($res['fatal']), 'export automation finished without fatal/timeout', (string)($res['fatal'] ?? ''));
        $S = []; foreach ($res['steps'] as $s) if (isset($s['kind'])) $S[$s['id'] . $s['kind']] = $s;
        $ja = $S[$A . 'jpg'] ?? []; $pa = $S[$A . 'pdf'] ?? []; $pe = $S[$E3 . 'pdf'] ?? [];
        $bj = $ja['blob'] ?? []; $bp = $pa['blob'] ?? []; $be = $pe['blob'] ?? [];
        ok(($ja['ms'] ?? -1) >= 0 && ($bj['type'] ?? '') === 'image/jpeg' && ($bj['size'] ?? 0) > 20480 && str_starts_with((string)($bj['head'] ?? ''), 'ffd8') && ($ja['names'][0] ?? '') === $baseA . '.jpg', 'JPEG export: blob image/jpeg, > 20 KB, starts FFD8, name ' . $baseA . '.jpg', json_encode($ja));
        ok(($pa['ms'] ?? -1) >= 0 && ($bp['type'] ?? '') === 'application/pdf' && ($bp['size'] ?? 0) > 10240 && str_starts_with((string)($bp['head'] ?? ''), '25504446') && ($pa['names'][0] ?? '') === $baseA . '.pdf' && ($pa['pages'] ?? 0) === 1, 'PDF export: blob application/pdf, > 10 KB, starts %PDF, 1 page, name ' . $baseA . '.pdf', json_encode($pa));
        ok(($pe['ms'] ?? -1) >= 0 && ($be['type'] ?? '') === 'application/pdf' && str_starts_with((string)($be['head'] ?? ''), '25504446') && ($pe['pages'] ?? 0) === 1, 'PDF of the long-text form (5 receivers, ~35 KB description): valid, still 1 page', json_encode($pe));
        $runs = array_values(array_filter($res['steps'], fn($s) => ($s['id'] ?? 0) === $A && isset($s['kind'])));
        foreach ($runs as $k => $s) echo 'NOTE  export run ' . ($k + 1) . ' ' . $s['kind'] . ': total ' . round(($s['ms'] ?? -1) / 1000, 1) . 's, html2canvas ' . round($s['t']['h2c'] ?? -1, 2) . 's, embedJpg ' . round($s['t']['embedJpg'] ?? -1, 2) . 's, save ' . round($s['t']['save'] ?? -1, 2) . 's, size ' . ($s['blob']['size'] ?? 0) . ', head ' . ($s['blob']['head'] ?? '') . ', pages ' . ($s['pages'] ?? '?') . "\n";
        ok(implode(',', array_column($runs, 'kind')) === 'jpg,pdf,jpg,pdf,pdf,jpg' && !array_filter($runs, fn($s) => ($s['ms'] ?? -1) < 0 || ($s['ms'] ?? 0) > 40000 || ($s['kind'] === 'pdf' ? (($s['pages'] ?? 0) !== 1 || !str_starts_with((string)($s['blob']['head'] ?? ''), '25504446')) : !str_starts_with((string)($s['blob']['head'] ?? ''), 'ffd8'))), 'same load JPEG,PDF,JPEG,PDF then fresh load PDF,JPEG: each blob valid (FFD8 / %PDF + 1 page) in < 40 s');
        ok(empty($ja['err']) && empty($pa['err']) && empty($pe['err']), 'no on-page export error shown (#adt-dl-error hidden)');
    }
} finally {
    foreach ([$edgeProc, $proc2, $proc] as $pr) if ($pr) { $st = proc_get_status($pr); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($pr); }
    // leftovers by command line: only our own profile dir / ports
    exec('powershell -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like \'*chk-edge-prof-' . $tag . '*\' -or $_.CommandLine -like \'*127.0.0.1:' . $port . '*\' -or $_.CommandLine -like \'*127.0.0.1:' . $port2 . '*\' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }" >NUL 2>&1');
    usleep(1500000);
    rrm($dl); rrm($prof); @unlink($pp); @unlink($js);
    foreach ($U as $u) @unlink("$tmp/sess_chkhttp" . md5(json_encode($u)));
    foreach (glob("$tmp/sess_chkedge*") ?: [] as $f) @unlink($f);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = trim((string)shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\""));
    echo "\nCLEANUP: fixture DB " . ($left === '' ? 'dropped' : 'STILL EXISTS') . '; dl dir ' . (file_exists($dl) ? 'LEFT' : 'removed') . '; profile ' . (file_exists($prof) ? 'LEFT' : 'removed') . "\n";
    echo "RESULT: $pass passed, $fail failed\n";
}
