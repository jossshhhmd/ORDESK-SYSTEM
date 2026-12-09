<?php
/* V2.1018 Addendum A DEEP E2E check (CLI only). Same harness as check.php: private php -S on a schema-only fixture DB, fake sessions via
   charges-billing-flow/http_prepend.php, CSRF 'testcsrf'. Everything goes through real HTTP POST/GET; DB is read only to assert.
   Fixture DB is dropped and the server killed at the end. No files, no screenshots. GAP lines = behavior findings, not counted as FAIL. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8132;
$db = 'ordesk_chk_lgta_' . bin2hex(random_bytes(4));
$pass = 0; $fail = 0; $proc = null; $created = false; $phpErr = []; $gaps = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function gap($m) { global $gaps; $gaps[] = $m; echo "GAP   $m\n"; }
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_report(MYSQLI_REPORT_OFF); // the fixture is cloned from a local DB that already has some of these columns
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury', 'V2_1018_lgt_direct_treasury'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [1, 'STAFF', 'STOCK MANAGEMENT'], 'acc' => [2, 'STAFF', 'ACCOUNTING'], 'ceo' => [4, 'CEO', 'CEO'], 'cash' => [10, 'STAFF', 'CASH MANAGEMENT'],
             'mis' => [40, 'STAFF', 'MIS'], 'hr' => [22, 'STAFF', 'HR'], 'bill' => [21, 'STAFF', 'BILLING'], 'adm' => [30, 'ADMIN', ''], 'adx' => [31, 'ADMIN', 'MIS']];
    $U = [];
    foreach ($spec as $k => [$id, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','u$id@chk.test','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@chk.test", 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    /* ---- helpers ---- */
    $http = function ($who, $path, $post = null, $csrf = true) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($csrf ? $post + ['csrf_token' => 'testcsrf'] : $post); }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; };
    $n = fn($sql) => (int)($q($sql)['n'] ?? 0);
    $has = fn($b, $s) => strpos($b, $s) !== false;
    $view = fn($who, $ca) => $http($who, "ceo_approvals.php?mode=view&id=$ca")[1];
    $vp = fn($ca) => "ceo_approvals.php?mode=view&id=$ca";
    /** POST then GET $view as the same user; returns code, flash type (ok|err), flash text, body. */
    $act = function ($who, $path, $post, $viewPath, $csrf = true) use ($http) {
        $http($who, $viewPath); // consume any stale flash first so the one read below belongs to this POST
        [$c] = $http($who, $path, $post, $csrf);
        [, $b] = $http($who, $viewPath);
        $f = preg_match('#<div class="ap-alert ap-(ok|err)"[^>]*>(.*?)</div>#s', $b, $m) ? [$m[1], html_entity_decode(trim(strip_tags($m[2])), ENT_QUOTES)] : ['', ''];
        return ['c' => $c, 't' => $f[0], 'm' => $f[1], 'b' => $b];
    };
    $refused = fn($r, $s = '') => $r['t'] === 'err' && ($s === '' || stripos($r['m'], $s) !== false);
    $tok = function ($who, $path) use ($http) { [, $b] = $http($who, $path); return preg_match('/name="form_token" value="([0-9a-f]+)"/', $b, $m) ? $m[1] : ''; };
    $create = function ($who, $over = []) use ($http, $tok, $q) {
        $before = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        $f = ['action' => 'create', 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')),
              'involved_1' => ['MIS'], 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT'], 'has_budget' => '1', 'budget_amount' => '80,000', 'form_token' => $tok($who, 'ceo_approvals.php?mode=new')];
        $http($who, 'ceo_approvals.php', $over + $f);
        $after = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        return $after > $before ? $after : 0;
    };
    $approve = fn($ca, $p = 'NORMAL') => $http('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $ca, 'decision' => 'APPROVE', 'comment' => '', 'priority' => $p]);
    $accSend = fn($ca, $amt, $who = 'acc') => $act($who, 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $ca, 'amount' => $amt], $vp($ca));
    $pay = fn($rid, $ref, $who = 'cash') => $act($who, 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $rid, 'release_ref' => $ref], 'accounting_payments.php?mode=treasury');
    $relN = fn($ca) => $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ceo_approval_id=$ca");
    $relIds = function ($ca) use ($conn) { $o = []; $r = mysqli_query($conn, "SELECT id FROM acc_payment_releases WHERE ceo_approval_id=$ca ORDER BY release_no"); while ($x = mysqli_fetch_assoc($r)) $o[] = (int)$x['id']; return $o; };
    $accRow = fn($ca, $dept = 'ACCOUNTING') => $q("SELECT status,done_note FROM ceo_approval_involved WHERE approval_id=$ca AND department='$dept' AND sort_no>=2");
    $lgtNo = fn($ca) => 'LGT-' . str_pad((string)(int)preg_replace('/\D/', '', (string)$q("SELECT approval_no a FROM ceo_approvals WHERE id=$ca")['a']), 3, '0', STR_PAD_LEFT);
    $bell = function ($who) use ($http) {
        [$c, $b] = $http($who, 'live_notifications.php');
        $j = json_decode($b, true);
        $it = is_array($j) ? array_values($j['snapshot']['items'] ?? []) : [];
        return ['c' => $c, 'ok' => is_array($j) && !empty($j['ok']), 'items' => $it, 'k' => array_count_values(array_column($it, 'kind')), 'raw' => $b];
    };
    $badge = fn($b) => preg_match('#Cash Management(?:</span>)?<span class="nav-badge">(\d+)</span>#', $b, $m) ? (int)$m[1] : 0;
    $sent = fn() => $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE status='SENT'");
    $ticketRow = "(ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name,supplier_email) VALUES";

    echo "== Scenario 1: direct LGT (MIS -> ACCOUNTING + CASH MANAGEMENT, budget 80,000) create -> CEO approve -> role views ==\n";
    [$c, $b] = $http('mis', 'ceo_approvals.php?mode=new');
    ok($c === 200 && $has($b, 'name="payee"') && $has($b, 'name="has_budget"') && $has($b, 'name="budget_amount"') && $has($b, 'name="form_token"'), "MIS requester form loads with payee + budget fields (HTTP $c)");
    $A = $create('mis');
    ok($A > 0, 'create A via HTTP POST');
    $r = $q("SELECT status,budget_amount,payee,requester_department FROM ceo_approvals WHERE id=$A");
    ok($r['status'] === 'PENDING' && $r['budget_amount'] === '80000.00' && $r['payee'] === 'Dell Philippines' && $r['requester_department'] === 'MIS', "A stored PENDING, budget 80000.00, payee, MIS ($r[status]/$r[budget_amount])");
    ok($n("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$A AND sort_no>=2 AND status='OPEN'") === 2, 'A has 2 OPEN receiver rows (Accounting + Cash Management)');
    $b = $view('ceo', $A);
    ok($has($b, 'name="priority"') && $has($b, 'value="APPROVE"'), 'CEO view of pending A: priority radios + Approve');
    $http('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $A, 'decision' => 'APPROVE', 'comment' => '']);
    ok($q("SELECT status FROM ceo_approvals WHERE id=$A")['status'] === 'PENDING', 'APPROVE without priority rejected (A still PENDING)');
    $approve($A, 'HIGH');
    $r = $q("SELECT status,priority FROM ceo_approvals WHERE id=$A");
    ok($r['status'] === 'APPROVED' && $r['priority'] === 'HIGH', "CEO approve with priority HIGH ($r[status]/$r[priority])");
    $nA = $lgtNo($A);
    // requester
    $b = $view('mis', $A);
    ok($has($b, 'aria-label="Progress"') && $has($b, 'Next step: Accounting returns the request or sends it to Cash Management.'), 'requester sees Progress strip + Accounting next-step text');
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'value="done"') && !$has($b, 'Mark done') && !$has($b, 'name="release_ref"'), 'requester sees no Accounting / Done / control-no controls');
    ok($has($b, 'value="revise"'), 'requester may still revise before any release (record: Need to change something card)');
    // accounting
    $b = $view('acc', $A);
    ok($has($b, 'value="acc_send"') && $has($b, 'name="amount"') && $has($b, 'value="80000.00"'), 'Accounting: acc_send form, amount defaults to remaining 80000.00');
    ok($has($b, 'value="acc_return"') && $has($b, 'name="remark"') && $has($b, 'Return to requester'), 'Accounting: Return form with required remark');
    ok(!$has($b, 'Mark done') && !$has($b, 'value="done"') && !$has($b, 'name="release_ref"') && $has($b, 'aria-label="Progress"'), 'Accounting: no plain Mark done, no control-no input, strip shown');
    // cash management
    $b = $view('cash', $A);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'Mark done') && !$has($b, 'value="done"') && !$has($b, 'name="release_ref"'), 'Cash Management on LGT page: no Accounting forms, no Mark done, no control-no input');
    ok($has($b, 'Open the Cash Management tab') && $has($b, 'aria-label="Progress"'), 'Cash Management on LGT page: points to the Cash Management tab + strip');
    // CEO + other dept
    $b = $view('ceo', $A);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="done"') && !$has($b, 'name="priority"') && $has($b, 'aria-label="Progress"'), 'CEO view of approved A: strip only, no actions');
    [$c, $b] = $http('hr', $vp($A));
    ok($c === 200 && !$has($b, 'Dell Philippines') && !$has($b, 'value="acc_send"'), 'other-dept (HR) user cannot see A or its forms');
    // Received tab
    [$c, $b] = $http('acc', 'ceo_approvals.php?mode=involved');
    ok($c === 200 && $has($b, $nA), "Accounting Received tab lists $nA (HTTP $c)");
    if ($has($b, 'value="done"')) gap('Received tab shows a plain "Mark done" form to Accounting for treasury-mode ' . $nA . '; server refuses it ("paid through Cash Management"). ceo_approvals.php:844-850 does not hide it.');
    [$c, $b] = $http('cash', 'ceo_approvals.php?mode=involved');
    if ($has($b, 'value="done"')) gap('Received tab shows a plain "Mark done" form to Cash Management for treasury-mode ' . $nA . '; server refuses it. ceo_approvals.php:844-850.');
    // early refusals
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $A, 'note' => ''], $vp($A));
    ok($refused($r, 'paid through Cash Management') && $accRow($A)['status'] === 'OPEN', "Accounting plain done in treasury mode refused ($r[m])");
    $r = $act('cash', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $A, 'note' => ''], $vp($A));
    ok($refused($r, 'paid through Cash Management') && $accRow($A, 'CASH MANAGEMENT')['status'] === 'OPEN', "Cash Management plain done in treasury mode refused ($r[m])");
    foreach (['hr', 'mis', 'ceo', 'cash'] as $w) {
        $http($w, 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $A, 'amount' => '1000']);
    }
    ok($relN($A) === 0, 'acc_send by HR / requester / CEO / Cash Management creates no release');
    $r = $act('mis', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $A, 'remark' => 'trying to self return'], $vp($A));
    ok($refused($r) && $accRow($A)['status'] === 'OPEN', 'acc_return by requester refused');
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => 999999, 'amount' => '10'], $vp($A));
    ok($refused($r), 'acc_send on a non-existent request refused');

    echo "== Scenario 2: Accounting releases (A), over-budget/invalid/cap, return rules ==\n";
    $r = $accSend($A, '50,000');
    ok($r['t'] === 'ok' && $r['m'] === 'Release sent to Cash Management.' && $relN($A) === 1, "acc_send 50,000 -> flash '$r[m]'");
    $x = $q("SELECT amount,status,ticket_id,release_no,sent_by FROM acc_payment_releases WHERE ceo_approval_id=$A");
    ok($x['amount'] === '50000.00' && $x['status'] === 'SENT' && $x['ticket_id'] === null && (int)$x['release_no'] === 1 && (int)$x['sent_by'] === 2, 'release #1 row: 50000.00 SENT, ticket_id NULL, sent_by Accounting');
    ok($q("SELECT status FROM ceo_approvals WHERE id=$A")['status'] === 'APPROVED', 'request stays APPROVED after sending');
    $b = $r['b'];
    ok($has($b, 'value="30000.00"') && !$has($b, 'value="acc_return"') && $has($b, '0 of 1 paid') && $has($b, 'Waiting for Cash Management') && $has($b, 'ap-reltable'), 'Accounting view after #1: default 30000.00, Return gone, "0 of 1 paid", releases table');
    $b = $view('mis', $A);
    ok(!$has($b, 'value="revise"') && $has($b, '0 of 1 paid'), 'requester can no longer revise after a release; sees progress 0 of 1 paid');
    foreach (['30,000.01' => 'cannot exceed', '0' => 'greater than 0', '0.00' => 'greater than 0', '-5' => 'greater than 0', 'abc' => 'greater than 0', '' => 'greater than 0', '1e3' => 'greater than 0', '10.123' => 'greater than 0', '99999999999' => 'cannot exceed'] as $amt => $msg) {
        $r = $accSend($A, (string)$amt);
        ok($refused($r, $msg) && $relN($A) === 1, "acc_send '" . $amt . "' refused with visible error ($r[m])");
    }
    $r = $accSend($A, '30,000');
    ok($r['t'] === 'ok' && $relN($A) === 2, 'acc_send 30,000 -> second release');
    $r = $accSend($A, '30,000');
    ok($refused($r, 'cannot exceed') && $relN($A) === 2, "double-submit replay of 30,000 refused ($r[m])");
    $r = $accSend($A, '0.01');
    ok($refused($r, 'cannot exceed') && $relN($A) === 2 && !$has($r['b'], 'value="acc_send"'), 'any extra amount after full budget refused and the send form is gone');
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $A, 'remark' => 'too late to return'], $vp($A));
    ok($refused($r, 'no longer possible') && $accRow($A)['status'] === 'OPEN', "acc_return AFTER release refused ($r[m])");
    // 6th release / cap
    $B = $create('mis', ['budget_amount' => '100', 'involved_2' => ['ACCOUNTING']]);
    $approve($B, 'NORMAL');
    $okAll = true; for ($i = 0; $i < 4; $i++) { $r = $accSend($B, '10'); $okAll = $okAll && $r['t'] === 'ok'; }
    ok($B > 0 && $okAll && $relN($B) === 4, 'B (budget 100): four 10-peso releases accepted');
    $r = $accSend($B, '10');
    ok($refused($r, '5th release must be the full remaining') && $relN($B) === 4, "5th release below the remaining amount refused ($r[m])");
    $r = $accSend($B, '60');
    ok($r['t'] === 'ok' && $relN($B) === 5, '5th release = remaining 60 accepted (V2.1018 rule)');
    $r = $accSend($B, '10');
    ok($refused($r, 'at most 5') && $relN($B) === 5, "6th release refused ($r[m])");
    $r = $accSend($B, '1');
    ok($refused($r, 'at most 5') && $relN($B) === 5, 'any release past 5 refused');
    $b = $r['b'];
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"'), 'B after 5 releases: no send / return forms');
    // Return before release -> requester fix -> resubmit -> send again
    $C = $create('mis', ['budget_amount' => '5000']);
    $approve($C, 'LOW');
    foreach (['' => 'Add a remark', 'ab' => 'Add a remark', str_repeat('x', 501) => 'Add a remark'] as $rm => $msg) {
        $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $C, 'remark' => (string)$rm], $vp($C));
        ok($refused($r, $msg) && $accRow($C)['status'] === 'OPEN', 'acc_return remark len ' . strlen((string)$rm) . ' refused');
    }
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $C, 'remark' => 'Payee name is wrong'], $vp($C));
    $x = $accRow($C);
    ok($r['t'] === 'ok' && $r['m'] === 'Returned to the requesting department.' && $x['status'] === 'RETURN' && $x['done_note'] === 'Payee name is wrong' && $q("SELECT status FROM ceo_approvals WHERE id=$C")['status'] === 'APPROVED', "acc_return before release -> row RETURN, request APPROVED ($r[m])");
    ok(!$has($r['b'], 'value="acc_send"') && !$has($r['b'], 'value="acc_return"') && !$has($r['b'], 'Mark done') && $has($r['b'], 'Returned'), 'Accounting view in RETURN state: no send/return/done, strip says Returned');
    $r = $accSend($C, '100');
    ok($refused($r) && $relN($C) === 0, 'acc_send while Accounting row is RETURN refused');
    $b = $view('mis', $C);
    ok($has($b, 'value="acc_resubmit"') && $has($b, 'Payee name is wrong') && $has($b, 'Send back to Accounting') && $has($b, 'name="form_token"') && $has($b, 'Returned'), 'requester sees Return state: remark + resubmit form (Send back to Accounting)');
    $b = $view('cash', $C);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'Mark done') && !$has($b, 'value="done"'), 'Cash Management on RETURN request: no actions');
    $form = ['action' => 'acc_resubmit', 'approval_id' => $C, 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines Inc', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'has_budget' => '1', 'budget_amount' => '5,000'];
    $st = fn($ca) => $accRow($ca)['status'];
    foreach (['hr', 'acc', 'cash', 'ceo'] as $w) {
        $r = $act($w, 'ceo_approvals.php', $form + ['form_token' => $tok($w, 'accounting_payments.php?mode=new')], $vp($C)); // token pool is per session, shared by both pages
        ok($st($C) === 'RETURN' && $q("SELECT payee FROM ceo_approvals WHERE id=$C")['payee'] === 'Dell Philippines', "acc_resubmit by $w (not requester) changes nothing");
    }
    $r = $act('mis', 'ceo_approvals.php', array_diff_key($form, ['has_budget' => 1]) + ['form_token' => $tok('mis', $vp($C))], $vp($C));
    ok($refused($r, 'Budget is required') && $st($C) === 'RETURN', "acc_resubmit without budget refused ($r[m])");
    $t = $tok('mis', $vp($C));
    $r = $act('mis', 'ceo_approvals.php', $form + ['form_token' => $t], $vp($C));
    $c0 = $q("SELECT payee,status FROM ceo_approvals WHERE id=$C");
    ok($r['t'] === 'ok' && $r['m'] === 'Request sent back to Accounting.' && $st($C) === 'OPEN' && $accRow($C)['done_note'] === null && $c0['payee'] === 'Dell Philippines Inc' && $c0['status'] === 'APPROVED', "acc_resubmit by requester -> row OPEN, status APPROVED, payee updated ($r[m])");
    $r = $act('mis', 'ceo_approvals.php', $form + ['form_token' => $t, 'payee' => 'Replay Payee'], $vp($C));
    ok($refused($r, 'already submitted') && $q("SELECT payee FROM ceo_approvals WHERE id=$C")['payee'] === 'Dell Philippines Inc', "form token replay refused ($r[m])");
    $r = $act('mis', 'ceo_approvals.php', $form + ['form_token' => $tok('mis', $vp($C))], $vp($C));
    ok($r['t'] === 'err' && $st($C) === 'OPEN', "acc_resubmit when row is not RETURN refused even with a fresh token ($r[m])");
    $r = $accSend($C, '5,000');
    ok($r['t'] === 'ok' && $relN($C) === 1, 'Accounting sends C again after resubmit (full 5,000)');

    echo "== Payment-ticket flow setup (SEND_LGT -> approve -> two releases) ==\n";
    mysqli_query($conn, "INSERT INTO acc_payment_tickets $ticketRow ('ACC-T-0001','IN_REVIEW','Acme Supplies','80000.00','Display cases',NULL,'CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1','sup@chk.test')");
    $tid = (int)mysqli_insert_id($conn);
    $http('acc', 'accounting_payments.php', ['action' => 'SEND_LGT', 'ticket_id' => $tid]);
    $T = $q("SELECT status,ceo_approval_id FROM acc_payment_tickets WHERE id=$tid"); $TL = (int)$T['ceo_approval_id'];
    ok($T['status'] === 'FOR_LGT' && $TL > 0, "SEND_LGT -> FOR_LGT with LGT row #$TL");
    $approve($TL, 'HIGH');
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'APPROVED', 'ticket APPROVED after LGT approval');
    $http('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '50,000']);
    $http('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '30,000']);
    $tRel = []; $rs = mysqli_query($conn, "SELECT id FROM acc_payment_releases WHERE ticket_id=$tid ORDER BY release_no"); while ($x = mysqli_fetch_assoc($rs)) $tRel[] = (int)$x['id'];
    ok(count($tRel) === 2 && $q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'FOR_TREASURY', 'two ticket releases SENT, ticket FOR_TREASURY');
    ok($n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid AND ceo_approval_id IS NOT NULL") === 0, 'ticket releases carry ceo_approval_id NULL');

    echo "== Scenario 6a: bells + sidebar badges while releases are SENT ==\n";
    $bc = $bell('cash'); $ba = $bell('acc'); $bm = $bell('mis'); $bce = $bell('ceo'); $bh = $bell('hr');
    ok($bc['c'] === 200 && $bc['ok'] && $ba['ok'] && $bm['ok'] && $bce['ok'] && $bh['ok'], 'live_notifications.php returns ok JSON for cash/acc/requester/CEO/HR (SQL ran, no 500)');
    $lt = array_values(array_filter($bc['items'], fn($i) => $i['kind'] === 'LGT_TREASURY'));
    $nSentL = $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE status='SENT' AND ceo_approval_id IS NOT NULL");
    ok(count($lt) === $nSentL && $nSentL === 8, 'Cash Management bell: one LGT_TREASURY item per SENT LGT release (' . count($lt) . ' of ' . $nSentL . ')');
    ok($lt && $has($lt[0]['message'], 'LGT-') && $has($lt[0]['message'], 'is ready to pay') && $lt[0]['url'] === 'accounting_payments.php?mode=treasury' && $lt[0]['module'] === 'ACCOUNTING', 'LGT_TREASURY item text + url -> Cash Management tab');
    ok(count(array_unique(array_column($bc['items'], 'event_key'))) === count($bc['items']), 'bell event keys unique (L-prefixed LGT keys never collide with ticket R keys)');
    ok(($bc['k']['ACC_TREASURY'] ?? 0) === 2, 'Cash Management bell still has the 2 ticket ACC_TREASURY items');
    ok(empty($ba['k']['LGT_TREASURY']) && empty($bh['k']['LGT_TREASURY']) && empty($bm['k']['LGT_TREASURY']) && empty($bce['k']['LGT_TREASURY']), 'Accounting/HR/requester/CEO bells carry no LGT_TREASURY items');
    $ret = array_values(array_filter($bm['items'], fn($i) => $i['kind'] === 'LGT_ACC_RETURN'));
    ok(count($ret) === 0, 'requester bell: no LGT_ACC_RETURN now that C was resubmitted (state is OPEN)');
    ok(!empty($ba['k']['CEO_ACT']) || !empty($bc['k']['CEO_ACT']), 'bell: receiving sections still get CEO_ACT for open rows (record)');
    $actTxt = array_values(array_filter($bc['items'], fn($i) => $i['kind'] === 'CEO_ACT'));
    if ($actTxt && $has($actTxt[0]['message'], 'mark it done when finished')) gap('CEO_ACT bell tells Accounting/Cash Management "mark it done when finished" for treasury-mode requests, where plain Mark done is refused. live_notifications.php:1021-1022 has no treasury exclusion.');
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $badge($b) === $sent(), "Cash Management sidebar badge = SENT releases ({$badge($b)} of {$sent()})");
    [$c, $b] = $http('acc', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $badge($b) === 0, 'Accounting sidebar shows no Cash Management badge');
    [$c, $b] = $http('mis', 'ceo_approvals.php?mode=my');
    ok($c === 200 && $badge($b) === 0, 'requester sidebar shows no Cash Management badge');
    // C in RETURN state bell: temporary D-style check via a fresh request
    $D0 = $create('mis', ['budget_amount' => '700']); $approve($D0, 'NORMAL');
    $http('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $D0, 'remark' => 'Attach the quotation']);
    $bm = $bell('mis'); $bc = $bell('cash'); $ba = $bell('acc');
    $ret = array_values(array_filter($bm['items'], fn($i) => $i['kind'] === 'LGT_ACC_RETURN'));
    ok(count($ret) === 1 && $has($ret[0]['message'], 'Attach the quotation') && $ret[0]['actionable'] === true && $ret[0]['action_label'] === 'Update Request', 'requester bell: LGT_ACC_RETURN with remark, actionable "Update Request"');
    ok(empty($ba['k']['LGT_ACC_RETURN']) && empty($bc['k']['LGT_ACC_RETURN']), 'Accounting / Cash Management do not get the return bell');
    $ba2 = array_filter($ba['items'], fn($i) => $i['kind'] === 'CEO_ACT' && $i['record_id'] === $D0);
    if ($ba2) gap('Accounting still gets an actionable CEO_ACT bell for a request it returned (RETURN row): live_notifications.php:1021 only filters i.status=OPEN, so this should be absent -- recorded for review.');
    // D0 stays RETURN; finish it for later steps: requester resubmit
    $r = $act('mis', 'ceo_approvals.php', ['action' => 'acc_resubmit', 'approval_id' => $D0, 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'has_budget' => '1', 'budget_amount' => '700', 'form_token' => $tok('mis', $vp($D0))], $vp($D0));
    ok($r['t'] === 'ok' && $st($D0) === 'OPEN', 'D0 resubmitted back to Accounting');

    echo "== Scenario 3: Cash Management tab, mark paid, completion ==\n";
    [$a1, $a2] = $relIds($A); [$b1, $b2, $b3, $b4, $b5] = $relIds($B); [$c1] = $relIds($C);
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    $nSent = $sent();
    ok($c === 200 && $has($b, 'Payment requests') && $has($b, 'ACC-T-0001') && $has($b, 'LGT requests') && $has($b, $nA) && $has($b, $lgtNo($B)) && $has($b, $lgtNo($C)), 'Treasury list shows ticket row AND LGT request rows (A, B, C)');
    // ticket releases are paid on the ticket page (V2.1017), so the tab only carries the LGT release forms
    ok(substr_count($b, 'name="release_ref"') === $nSent - 2 && substr_count($b, 'value="ca_release_paid"') === $nSent - 2 && substr_count($b, 'value="release_paid"') === 0, "control-no input only for cash: " . ($nSent - 2) . " LGT release forms on the tab, none for ticket rows");
    ok($has($b, 'Dell Philippines') && $has($b, '80,000.00') && $has($b, '#2') && $has($b, 'Sent'), 'LGT row shows payee, budget, releases');
    ok(!$has($b, 'value="acc_return"') && !$has($b, 'value="acc_send"') && !$has($b, 'value="acc_resubmit"'), 'Cash Management tab: no Return / Accounting actions');
    [$c, $b] = $http('acc', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, $nA) && $has($b, 'ACC-T-0001') && !$has($b, 'name="release_ref"') && $has($b, 'Waiting for Cash Management'), 'Accounting sees the same list, no control-no inputs, "Waiting for Cash Management"');
    foreach (['mis', 'hr'] as $w) {
        [$c, $b] = $http($w, 'accounting_payments.php?mode=treasury');
        ok($c === 200 && !$has($b, 'name="release_ref"') && !$has($b, 'Dell Philippines') && !$has($b, $nA), "$w sees no treasury rows / forms (HTTP $c)");
    }
    [$c, $b] = $http('ceo', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, $nA) && !$has($b, 'name="release_ref"'), 'CEO sees the list read-only');
    foreach ([['', 'Enter the NetSuite control number'], [str_repeat('X', 81), 'max 80'], ["  \t ", 'Enter the NetSuite control number']] as [$ref, $msg]) {
        $r = $pay($a1, $ref);
        ok($refused($r, $msg) && $q("SELECT status FROM acc_payment_releases WHERE id=$a1")['status'] === 'SENT', 'mark paid control no len ' . strlen($ref) . ' refused (' . $r['m'] . ')');
    }
    foreach (['acc', 'mis', 'hr', 'ceo', 'bill'] as $w) {
        $r = $pay($a1, 'NS-HACK', $w);
        ok($q("SELECT status FROM acc_payment_releases WHERE id=$a1")['status'] === 'SENT', "$w ca_release_paid does not pay the release");
        if (in_array($w, ['acc', 'mis'], true)) ok($refused($r, 'Only Cash Management'), "$w POST ca_release_paid refused visibly ($r[m])");
    }
    $r = $pay($a1, 'NS-L1');
    $x = $q("SELECT status,release_ref,released_by,released_at FROM acc_payment_releases WHERE id=$a1");
    ok($r['t'] === 'ok' && $r['m'] === 'Release marked as paid.' && $x['status'] === 'RELEASED' && $x['release_ref'] === 'NS-L1' && (int)$x['released_by'] === 10 && $x['released_at'] === date('Y-m-d'), "cash pays release #1 with control no ($r[m])");
    ok($accRow($A)['status'] === 'OPEN' && $accRow($A, 'CASH MANAGEMENT')['status'] === 'OPEN', 'A not complete after first paid release (rows still OPEN)');
    $b = $view('acc', $A);
    ok($has($b, '1 of 2 paid') && $has($b, 'NS-L1') && $has($b, 'Next step: Cash Management pays each release'), 'Accounting LGT view: 1 of 2 paid, control no shown');
    $r = $pay($a1, 'NS-OTHER');
    ok($refused($r, 'changed by someone else') && $q("SELECT release_ref FROM acc_payment_releases WHERE id=$a1")['release_ref'] === 'NS-L1', "pay the same release twice refused, ref unchanged ($r[m])");
    $r = $pay($a2, 'NS-L1');
    ok($refused($r, 'already used'), "duplicate control no on the same request refused ($r[m])"); $r = $pay($a2, 'NS-L2');
    ok($r['t'] === 'ok' && $r['m'] === 'Release marked as paid. The LGT request is now Complete.', "last paid release -> Complete flash ($r[m])");
    ok($accRow($A)['status'] === 'DONE' && $accRow($A)['done_note'] === 'Paid via Cash Management' && $accRow($A, 'CASH MANAGEMENT')['status'] === 'DONE' && $q("SELECT status FROM ceo_approvals WHERE id=$A")['status'] === 'APPROVED', 'Accounting + Cash Management receiver rows DONE, request Completed (status APPROVED)');
    ok($q("SELECT done_at FROM ceo_approval_involved WHERE approval_id=$A AND department='ACCOUNTING' AND sort_no>=2")['done_at'] === $q("SELECT sent_at FROM acc_payment_releases WHERE ceo_approval_id=$A ORDER BY release_no DESC LIMIT 1")['sent_at'], 'Accounting done time = its last release sent time (not reset to payment time)');
    ok($n("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$A AND sort_no>=2 AND status<>'DONE'") === 0, 'ca_completed condition true: no receiver row left open');
    $b = $view('mis', $A);
    ok($has($b, 'Completed') && $has($b, 'All paid') && !$has($b, 'value="acc_send"'), 'requester view: Completed + All paid');
    $b = $view('acc', $A);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'value="done"') && $has($b, 'ap-reltable'), 'Accounting view after completion: no forms, releases table kept');
    $r = $accSend($A, '1'); ok($refused($r) && $relN($A) === 2, 'acc_send after completion refused');
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $A, 'remark' => 'after complete'], $vp($A)); ok($refused($r) && $accRow($A)['status'] === 'DONE', 'acc_return after completion refused');
    $r = $pay($a2, 'NS-L9'); ok($refused($r) && $q("SELECT release_ref FROM acc_payment_releases WHERE id=$a2")['release_ref'] !== 'NS-L9', 'pay after completion refused');
    // C: exactly 80-char control no completes C
    $r = $pay($c1, str_repeat('Z', 80));
    ok($r['t'] === 'ok' && $has($r['m'], 'Complete') && strlen($q("SELECT release_ref r FROM acc_payment_releases WHERE id=$c1")['r']) === 80 && $accRow($C)['status'] === 'DONE', '80-char control no accepted; single full release completes C');
    // B: pay releases 2..5 (not 1: kept SENT for the CSRF/IDOR scenario)
    foreach ([$b2, $b3, $b4, $b5] as $i => $rid) { $r = $pay($rid, 'NS-B' . ($i + 2)); }
    ok($n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ceo_approval_id=$B AND status='RELEASED'") === 4 && $accRow($B)['status'] === 'OPEN', 'B: 4 of 5 releases paid, Accounting row still OPEN');
    // other receiver independence: bell #2
    echo "== Scenario 6b: bells after payments ==\n";
    $ba = $bell('acc'); $bc = $bell('cash'); $bm = $bell('mis');
    ok($ba['ok'] && !empty($ba['k']['LGT_RELEASE_PAID']) && ($ba['k']['LGT_COMPLETE'] ?? 0) === 2, 'Accounting bell: LGT_RELEASE_PAID items + LGT_COMPLETE for A and C (' . json_encode($ba['k']) . ')');
    $rp = array_values(array_filter($ba['items'], fn($i) => $i['kind'] === 'LGT_RELEASE_PAID'));
    ok($rp && $has($rp[0]['message'], 'was paid by Cash Management') && $rp[0]['actionable'] === false && $has($rp[0]['url'], 'ceo_approvals.php?mode=view&id='), 'LGT_RELEASE_PAID text/url/non-actionable');
    $lt = array_values(array_filter($bc['items'], fn($i) => $i['kind'] === 'LGT_TREASURY'));
    ok(count($lt) === 1 && $has($lt[0]['message'], 'release #1'), 'Cash Management bell: only B release #1 still waiting (' . count($lt) . ')');
    $dn = array_values(array_filter($bm['items'], fn($i) => $i['kind'] === 'CEO_DONE'));
    ok(count($dn) >= 1, 'requester bell hears completion (CEO_DONE: Accounting / Cash Management marked done)');
    $reqNotice = array_filter($bm['items'], fn($i) => $i['record_id'] === $A);
    ok(count($reqNotice) >= 1 && $has(json_encode($reqNotice), 'LGT-'), 'requester has a notice for completed A');
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $badge($b) === $sent(), "Cash Management sidebar badge follows SENT count after payments ({$badge($b)} = {$sent()})");

    echo "== Scenario 4: CSRF + IDOR ==\n";
    $D = $create('mis', ['budget_amount' => '1000']); $approve($D, 'NORMAL');
    [$c] = $http('acc', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $D, 'amount' => '500'], false);
    ok($c === 403 && $relN($D) === 0, "acc_send without CSRF token blocked (HTTP $c)");
    [$c] = $http('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $D, 'remark' => 'no token'], false);
    ok($c === 403 && $accRow($D)['status'] === 'OPEN', "acc_return without CSRF token blocked (HTTP $c)");
    [$c] = $http('acc', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $D, 'note' => ''], false);
    ok($c === 403 && $accRow($D)['status'] === 'OPEN', "done without CSRF token blocked (HTTP $c)");
    $http('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $D, 'remark' => 'Fix the amount']);
    ok($accRow($D)['status'] === 'RETURN', 'D returned legitimately (setup for acc_resubmit CSRF)');
    [$c] = $http('mis', 'ceo_approvals.php', ['action' => 'acc_resubmit', 'approval_id' => $D, 'description' => 'x', 'request_type' => 'PO_APPROVAL', 'payee' => 'Hacker', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'has_budget' => '1', 'budget_amount' => '1', 'form_token' => $tok('mis', $vp($D))], false);
    ok($c === 403 && $accRow($D)['status'] === 'RETURN' && $q("SELECT payee FROM ceo_approvals WHERE id=$D")['payee'] === 'Dell Philippines', "acc_resubmit without CSRF token blocked (HTTP $c)");
    [$c] = $http('cash', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $b1, 'release_ref' => 'NS-NOTOKEN'], false);
    ok($c === 403 && $q("SELECT status FROM acc_payment_releases WHERE id=$b1")['status'] === 'SENT', "ca_release_paid without CSRF token blocked (HTTP $c)");
    [$c] = $http('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $tRel[0], 'release_ref' => 'NS-NOTOKEN'], false);
    ok($c === 403 && $q("SELECT status FROM acc_payment_releases WHERE id=$tRel[0]")['status'] === 'SENT', "ticket release_paid without CSRF token blocked (HTTP $c)");
    // IDOR
    $r = $pay($tRel[0], 'NS-IDOR');
    ok($refused($r, 'LGT request not found') && $q("SELECT status FROM acc_payment_releases WHERE id=$tRel[0]")['status'] === 'SENT', "ca_release_paid on a payment-ticket release id refused ($r[m])");
    $r = $act('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $b1, 'release_ref' => 'NS-IDOR2'], 'accounting_payments.php?mode=treasury');
    ok($refused($r, 'Payment request not found') && $q("SELECT status FROM acc_payment_releases WHERE id=$b1")['status'] === 'SENT', "ticket-flow release_paid on an LGT release id refused ($r[m])");
    $r = $act('cash', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => 987654, 'release_ref' => 'NS-X'], 'accounting_payments.php?mode=treasury');
    ok($refused($r, 'LGT request not found'), 'ca_release_paid on a non-existent release id refused');
    $r = $act('cash', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $a1, 'release_ref' => 'NS-X'], 'accounting_payments.php?mode=treasury');
    ok($refused($r) && $q("SELECT release_ref FROM acc_payment_releases WHERE id=$a1")['release_ref'] === 'NS-L1', 'paying an already-paid release of another request refused, ref intact');
    // mismatched ticket_id in the ticket flow: server derives ticket from the release id
    $r = $act('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => 999999, 'release_id' => $tRel[1], 'release_ref' => 'NS-T2'], 'accounting_payments.php?mode=treasury');
    ok($q("SELECT status FROM acc_payment_releases WHERE id=$tRel[1]")['status'] === 'RELEASED', 'ticket flow uses the release id, posted ticket_id is ignored (record; no cross-request effect)');
    $http('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $tRel[0], 'release_ref' => 'NS-T1']);
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'PAID', 'ticket flow: both releases paid -> ticket PAID (regression)');
    // LGT actions on a payment-ticket-linked LGT
    ok($q("SELECT status FROM ceo_approvals WHERE id=$TL")['status'] === 'APPROVED', 'ticket-linked LGT is APPROVED');
    $r = $accSend($TL, '100');
    ok($refused($r) && $relN($TL) === 0, "acc_send on a payment-ticket-linked LGT refused ($r[m])");
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $TL, 'remark' => 'linked return'], $vp($TL));
    ok($refused($r) && $accRow($TL)['status'] !== 'RETURN', 'acc_return on a payment-ticket-linked LGT refused');
    $b = $view('acc', $TL);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'aria-label="Progress"'), 'ticket-linked LGT page: no treasury forms / strip (stays in Payment Queue)');
    // B final release paid -> stuck
    $r = $pay($b1, 'NS-B1');
    ok($r['t'] === 'ok' && $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ceo_approval_id=$B AND status='RELEASED'") === 5, 'B: all 5 releases paid');
    ok($accRow($B)['status'] === 'DONE', 'B: sum of releases = budget, all paid -> Accounting row DONE (no stuck state)');

    echo "== Scenario 5: regression ==\n";
    // legacy: budget but NO Accounting receiver
    $E = $create('mis', ['budget_amount' => '5000', 'involved_2' => ['BILLING']]); $approve($E, 'NORMAL');
    $b = $view('bill', $E);
    ok($has($b, 'value="done"') && $has($b, 'Mark done') && !$has($b, 'value="acc_send"') && !$has($b, 'aria-label="Progress"'), 'budget LGT without Accounting receiver: plain Mark done, no treasury UI');
    $r = $act('bill', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $E, 'note' => 'ok'], $vp($E));
    ok($r['t'] === 'ok' && $accRow($E, 'BILLING')['status'] === 'DONE', 'Billing plain Mark done works');
    ok($has($view('mis', $E), 'Completed'), 'requester sees Completed for the plain-done request');
    $r = $accSend($E, '100'); ok($refused($r) && $relN($E) === 0, 'acc_send on non-treasury request refused');
    // legacy: no budget, Accounting + CM receivers
    $F = $create('mis', ['has_budget' => '']); $approve($F, 'NORMAL');
    ok($q("SELECT budget_amount b FROM ceo_approvals WHERE id=$F")['b'] === null, 'F created with no budget');
    $b = $view('acc', $F);
    ok($has($b, 'value="done"') && $has($b, 'Mark done') && !$has($b, 'value="acc_send"') && !$has($b, 'aria-label="Progress"'), 'no-budget LGT: Accounting sees plain Mark done');
    $r = $act('acc', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $F, 'note' => 'ok'], $vp($F));
    ok($r['t'] === 'ok' && $accRow($F)['status'] === 'DONE', 'Accounting Mark done works on no-budget LGT');
    $b = $view('cash', $F);
    ok($has($b, 'Mark done'), 'no-budget LGT: Cash Management sees plain Mark done');
    $r = $act('cash', 'ceo_approvals.php', ['action' => 'done', 'approval_id' => $F, 'note' => ''], $vp($F));
    ok($r['t'] === 'ok' && $accRow($F, 'CASH MANAGEMENT')['status'] === 'DONE' && $n("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$F AND sort_no>=2 AND status<>'DONE'") === 0, 'both receivers done -> no-budget LGT completes');
    // legacy ticket release rows (ceo_approval_id NULL) render in the Cash Management tab and can be paid
    mysqli_query($conn, "INSERT INTO acc_payment_tickets $ticketRow ('ACC-T-0900','FOR_TREASURY','Legacy Co','1000.00','old',NULL,'CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1',NULL)");
    $lt9 = (int)mysqli_insert_id($conn);
    mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,ceo_approval_id,release_no,amount,status,sent_by,sent_at) VALUES ($lt9,NULL,1,1000,'SENT',2,NOW())");
    $l9 = (int)mysqli_insert_id($conn);
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, 'ACC-T-0900') && $has($b, 'Legacy Co'), 'legacy ticket release row (ceo_approval_id NULL) renders in the Cash Management tab');
    [$c, $b] = $http('cash', "accounting_payments.php?mode=view&id=$lt9");
    ok($c === 200 && $has($b, 'Mark paid') && $has($b, 'name="release_ref"'), 'legacy ticket view: Cash Management Mark paid form');
    $http('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $lt9, 'release_id' => $l9, 'release_ref' => 'NS-LEG']);
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$lt9")['status'] === 'PAID', 'legacy ticket release paid -> PAID');
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, 'ACC-T-0900') && $has($b, 'ACC-T-0001'), 'PAID legacy + new ticket rows still listed after payment');
    // plain list pages as every role
    foreach ([['mis', 'ceo_approvals.php?mode=my'], ['mis', 'ceo_approvals.php?mode=dashboard'], ['acc', 'ceo_approvals.php?mode=involved'], ['cash', 'ceo_approvals.php?mode=involved'], ['ceo', 'ceo_approvals.php?mode=queue&status='], ['ceo', 'ceo_approvals.php?mode=queue&status=APPROVED'], ['adm', 'ceo_approvals.php?mode=queue&status=APPROVED'],
             ['acc', 'accounting_payments.php?mode=queue'], ['acc', 'accounting_payments.php?mode=my'], ['acc', "accounting_payments.php?mode=view&id=$tid"], ['cash', "accounting_payments.php?mode=view&id=$tid"], ['acc', 'notifications.php'], ['cash', 'notifications.php'], ['mis', 'notifications.php']] as [$w, $p]) {
        [$c, $b] = $http($w, $p);
        ok($c === 200 && !$has($b, 'Fatal error'), "$w GET $p loads (HTTP $c)");
    }

    echo "== Scenario 7: bulk_delete + other readers ==\n";
    $keepB = $relN($B); $keepT = $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid"); $keepC = $relN($C); $keepA = $relN($A);
    foreach (['acc', 'mis', 'ceo', 'cash'] as $w) {
        $r = $act($w, 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$A], 'confirm_text' => 'DELETE', 'back_mode' => 'my'], $vp($A));
        ok($q("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$A")['n'] === '1' && $relN($A) === $keepA, "non-admin ($w) bulk_delete refused, A and its releases intact");
    }
    $r = $act('adm', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$A], 'confirm_text' => 'nope', 'back_mode' => 'queue'], 'ceo_approvals.php?mode=queue&status=APPROVED');
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$A") === 1, 'admin bulk_delete without typing DELETE refused');
    $r = $act('adm', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$A], 'confirm_text' => 'DELETE', 'back_mode' => 'queue'], 'ceo_approvals.php?mode=queue&status=APPROVED');
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$A") === 0 && $relN($A) === 0 && $n("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$A") === 0, "System Admin bulk_delete removes A, its $keepA releases and involved rows ($r[m])");
    ok($relN($B) === $keepB && $relN($C) === $keepC && $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid") === $keepT && $n("SELECT COUNT(*) n FROM ceo_approvals WHERE id IN ($B,$C,$TL)") === 3, 'other requests (B, C, ticket-linked) keep their releases');
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && !$has($b, $nA . '</') && $has($b, $lgtNo($B)), 'Cash Management tab no longer lists the deleted A, still lists B');
    // delete the ticket-linked LGT: ticket + its releases survive, no orphan
    $http('adm', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$TL], 'confirm_text' => 'DELETE', 'back_mode' => 'queue']);
    ok($n("SELECT COUNT(*) n FROM acc_payment_tickets WHERE id=$tid AND ceo_approval_id IS NULL") === 1 && $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid") === $keepT, 'deleting a ticket-linked LGT keeps the payment ticket and its releases');
    foreach ([['adm', 'dashboard.php'], ['ceo', 'dashboard.php'], ['acc', 'dashboard.php'], ['cash', 'dashboard.php'], ['mis', 'dashboard.php'], ['acc', 'ceo_approvals.php?mode=involved'], ['cash', 'accounting_payments.php?mode=treasury'], ['ceo', 'ceo_approvals.php?mode=queue&status=APPROVED']] as [$w, $p]) {
        [$c, $b] = $http($w, $p);
        ok($c === 200 && !$has($b, 'Fatal error'), "$w GET $p loads after delete (HTTP $c)");
    }
    $bcc = $bell('cash'); $bac = $bell('acc');
    ok($bcc['ok'] && $bac['ok'], 'bells still ok after delete');

    echo "== Scenario 8: System Admin direct + Admin Access (acting as user) ==\n";
    // Same session keys as ordesk_admin_open_workspace(): actor snapshot of the admin + mode ACCESS; user_id/role/department become the target's.
    $snap = ['user_id' => 31, 'full_name' => 'User 31', 'email' => 'u31@chk.test', 'role' => 'ADMIN', 'department' => 'MIS', 'branch' => '', 'sc_tag' => ''];
    foreach (['acc', 'cash', 'mis', 'hr'] as $t) $U["as_$t"] = $U[$t] + ['ordesk_admin_actor' => $snap, 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_target_user_id' => $U[$t]['user_id']];
    $E = $create('mis', ['budget_amount' => '90,000']); $approve($E, 'HIGH');
    ok($E > 0 && $q("SELECT status FROM ceo_approvals WHERE id=$E")['status'] === 'APPROVED', 'S8 fixture: fresh treasury LGT E (budget 90,000) approved');
    // a) Admin direct
    $b = $view('adx', $E);
    ok($has($b, 'value="acc_send"') && $has($b, 'value="acc_return"') && $has($b, 'name="remark"') && !$has($b, 'You are using Admin Access'), 'a) admin direct: Accounting send + Return forms, no acting banner');
    $r = $accSend($E, '20,000', 'adx');
    ok($r['t'] === 'ok' && $relN($E) === 1 && (int)$q("SELECT sent_by s FROM acc_payment_releases WHERE ceo_approval_id=$E")['s'] === 31, "a) admin direct acc_send works, sent_by = admin ($r[m])");
    $r = $accSend($E, '10,000', 'adx');
    [$e1, $e2] = $relIds($E);
    [, $b] = $http('adx', 'accounting_payments.php?mode=treasury');
    ok($r['t'] === 'ok' && $e2 > 0 && $has($b, 'value="ca_release_paid"') && $has($b, 'name="release_ref"'), 'a) admin direct: second release sent, Cash tab shows Mark paid control-no forms');
    $r = $pay($e1, 'NS-ADM', 'adx');
    $x = $q("SELECT status,release_ref,released_by FROM acc_payment_releases WHERE id=$e1");
    ok($r['t'] === 'ok' && $x['status'] === 'RELEASED' && $x['release_ref'] === 'NS-ADM' && (int)$x['released_by'] === 31, "a) admin direct pays release w/ control no ($r[m])");
    $G = $create('mis', ['budget_amount' => '100']); $approve($G, 'LOW');
    $act('adx', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$G], 'confirm_text' => 'DELETE', 'back_mode' => 'queue'], 'ceo_approvals.php?mode=queue&status=APPROVED');
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$G") === 0, 'a) admin direct bulk_delete allowed');
    // b) acting as Accounting
    $F = $create('mis', ['budget_amount' => '50,000']); $approve($F, 'NORMAL');
    $b = $view('as_acc', $F);
    ok($has($b, 'value="acc_send"') && $has($b, 'value="acc_return"') && $has($b, 'You are using Admin Access') && !$has($b, 'name="release_ref"') && !$has($b, 'value="done"'), 'b) acting as Accounting: send + Return forms, banner, no control-no / Mark done');
    $r = $accSend($F, '10,000', 'as_acc');
    $x = $q("SELECT sent_by s FROM acc_payment_releases WHERE ceo_approval_id=$F");
    ok($r['t'] === 'ok' && $relN($F) === 1 && (int)$x['s'] === 2, "b) acting as Accounting: acc_send works, sent_by = acting user 2 ($r[m])");
    [$f1] = $relIds($F);
    [, $b] = $http('as_acc', 'accounting_payments.php?mode=treasury');
    ok(!$has($b, 'name="release_ref"') && $has($b, 'Waiting for Cash Management'), 'b) acting as Accounting: Cash tab has no Mark paid forms');
    $r = $pay($f1, 'NS-NO', 'as_acc');
    ok($refused($r, 'Only Cash Management') && $q("SELECT status FROM acc_payment_releases WHERE id=$f1")['status'] === 'SENT', "b) acting as Accounting: mark paid refused ($r[m])");
    // c) acting as Cash Management
    $b = $view('as_cash', $F);
    ok(!$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"'), 'c) acting as Cash Management: no Accounting forms on the LGT page');
    $http('as_cash', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $F, 'amount' => '1,000']);
    ok($relN($F) === 1, 'c) acting as Cash Management: acc_send refused (no new release)');
    $r = $pay($f1, 'NS-CASH', 'as_cash');
    $x = $q("SELECT status,released_by FROM acc_payment_releases WHERE id=$f1");
    ok($r['t'] === 'ok' && $x['status'] === 'RELEASED' && (int)$x['released_by'] === 10, "c) acting as Cash Management: mark paid works, released_by = acting user 10 ($r[m])");
    // d) + g) acting as the requester (MIS)
    $H = $create('mis', ['budget_amount' => '3,000']); $approve($H, 'NORMAL');
    $r = $act('as_acc', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $H, 'remark' => 'Attach the quotation'], $vp($H));
    ok($r['t'] === 'ok' && $accRow($H)['status'] === 'RETURN', "b) acting as Accounting: acc_return works ($r[m])");
    $b = $view('as_mis', $H);
    ok($has($b, 'value="acc_resubmit"') && !$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'name="release_ref"'), 'd) acting as requester: resubmit form only, no release controls');
    $http('as_mis', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $E, 'amount' => '1,000']);
    $http('as_mis', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $E, 'remark' => 'self return attempt']);
    $r = $pay($e2, 'NS-REQ', 'as_mis');
    ok($relN($E) === 2 && $accRow($E)['status'] === 'OPEN' && $q("SELECT status FROM acc_payment_releases WHERE id=$e2")['status'] === 'SENT' && $refused($r), "d/g) acting as requester: acc_send, acc_return and mark paid all refused ($r[m])");
    $form = ['action' => 'acc_resubmit', 'approval_id' => $H, 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'has_budget' => '1', 'budget_amount' => '3,000'];
    $r = $act('as_mis', 'ceo_approvals.php', $form + ['form_token' => $tok('as_mis', $vp($H))], $vp($H));
    ok($r['t'] === 'ok' && $accRow($H)['status'] === 'OPEN', "d) acting as requester: resubmit after Return works ($r[m])");
    // e) acting as an unrelated department (HR): nothing changes
    $lg0 = $n("SELECT COUNT(*) n FROM ceo_approval_logs"); $rl0 = $n("SELECT COUNT(*) n FROM acc_payment_releases");
    [$c, $b] = $http('as_hr', $vp($H));
    ok($c === 200 && !$has($b, 'value="acc_send"') && !$has($b, 'value="acc_return"') && !$has($b, 'name="release_ref"'), "e) acting as HR: no release controls on the LGT page (HTTP $c)");
    [, $b] = $http('as_hr', 'accounting_payments.php?mode=treasury');
    ok(!$has($b, 'name="release_ref"') && !$has($b, 'Dell Philippines'), 'e) acting as HR: Cash tab shows no rows / forms');
    $http('as_hr', 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $H, 'amount' => '1,000']);
    $http('as_hr', 'ceo_approvals.php', ['action' => 'acc_return', 'approval_id' => $H, 'remark' => 'hr return attempt']);
    $http('as_hr', 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $e2, 'release_ref' => 'NS-HR']);
    ok($n("SELECT COUNT(*) n FROM ceo_approval_logs") === $lg0 && $n("SELECT COUNT(*) n FROM acc_payment_releases") === $rl0 && $accRow($H)['status'] === 'OPEN' && $q("SELECT status FROM acc_payment_releases WHERE id=$e2")['status'] === 'SENT', 'e) acting as HR: acc_send / acc_return / paid POSTs change nothing (no log, no release)');
    // f) bells + badge use the acting user's view
    $keys = fn($bl) => (function ($k) { sort($k); return $k; })(array_column($bl['items'], 'event_key'));
    foreach (['acc', 'cash'] as $t) {
        $d = $bell($t); $x = $bell("as_$t");
        ok($d['ok'] && $x['ok'] && $d['items'] && $keys($d) === $keys($x) && $d['k'] == $x['k'], "f) acting as $t: bell = direct $t bell (" . count($x['items']) . " vs " . count($d['items']) . ' items)');
    }
    [, $bd] = $http('cash', 'accounting_payments.php?mode=treasury'); [, $bx] = $http('as_cash', 'accounting_payments.php?mode=treasury');
    ok($badge($bx) === $badge($bd) && $badge($bx) === $sent() && $sent() > 0, "f) acting as Cash: sidebar badge {$badge($bx)} = direct {$badge($bd)} = SENT {$sent()}");
    [, $bx] = $http('as_acc', 'accounting_payments.php?mode=treasury');
    ok($badge($bx) === 0, 'f) acting as Accounting: no Cash Management badge');
    // b) bulk_delete while acting: ca_real_admin() reads the actor snapshot ("the real System Admin, even while acting"), so it is allowed by design.
    $keepRel = $relN($F);
    $act('as_acc', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$F], 'confirm_text' => 'DELETE', 'back_mode' => 'queue'], $vp($F));
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$F") === 0 && $relN($F) === 0 && $keepRel === 1, 'b) acting as Accounting: bulk_delete ALLOWED (matches ca_real_admin comment: real admin while acting)');
    $keepRel = $relN($E);
    $act('as_hr', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$E], 'confirm_text' => 'DELETE', 'back_mode' => 'queue'], $vp($E));
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$E") === 0 && $keepRel === 2, 'e) acting as HR: bulk_delete also allowed (same real-admin rule)');

    echo "== Scenario 5b: V2.1017 DB without the V2_1018 columns (ap_releases_ca_ready false) ==\n";
    mysqli_query($conn, "DELETE FROM acc_payment_releases WHERE ceo_approval_id IS NOT NULL");
    $e1 = mysqli_query($conn, "ALTER TABLE acc_payment_releases DROP INDEX uq_apr_ca_no");
    $e2 = mysqli_query($conn, "ALTER TABLE acc_payment_releases DROP COLUMN ceo_approval_id");
    $e3 = mysqli_query($conn, "ALTER TABLE acc_payment_releases MODIFY ticket_id INT NOT NULL");
    ok($e1 && $e2 && $e3, 'fixture rolled back to the V2.1017 schema (' . mysqli_error($conn) . ')');
    mysqli_query($conn, "INSERT INTO acc_payment_tickets $ticketRow ('ACC-T-0901','FOR_TREASURY','Old Schema Co','500.00','old',NULL,'CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1',NULL)");
    $ot = (int)mysqli_insert_id($conn);
    mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,release_no,amount,status,sent_by,sent_at) VALUES ($ot,1,500,'SENT',2,NOW())");
    $H = $create('mis', ['budget_amount' => '900']); $approve($H, 'NORMAL');
    ok($H > 0, 'create + approve a budget LGT on the old schema');
    $b = $view('acc', $H);
    ok($has($b, 'value="done"') && $has($b, 'Mark done') && !$has($b, 'value="acc_send"') && !$has($b, 'aria-label="Progress"'), 'old schema: LGT page loads, falls back to plain Mark done (no treasury UI)');
    $r = $accSend($H, '100');
    ok($refused($r) && $r['m'] !== 'Something went wrong. Please try again.', "old schema: acc_send refused politely ($r[m])");
    foreach ([['cash', 'accounting_payments.php?mode=treasury'], ['acc', 'accounting_payments.php?mode=treasury'], ['cash', "accounting_payments.php?mode=view&id=$ot"], ['acc', 'accounting_payments.php?mode=queue'], ['mis', 'ceo_approvals.php?mode=my'], ['ceo', 'ceo_approvals.php?mode=queue&status=APPROVED'], ['acc', 'ceo_approvals.php?mode=involved'], ['cash', 'dashboard.php'], ['ceo', 'dashboard.php'], ['acc', 'notifications.php']] as [$w, $p]) {
        [$c, $b] = $http($w, $p);
        ok($c === 200 && !$has($b, 'Fatal error'), "old schema: $w GET $p loads (HTTP $c)");
    }
    [$c, $b] = $http('cash', 'accounting_payments.php?mode=treasury');
    ok($has($b, 'ACC-T-0901') && $has($b, 'Old Schema Co') && !$has($b, 'LGT requests'), 'old schema: ticket rows still listed, no LGT table');
    $bcc = $bell('cash'); $bac = $bell('acc'); $bmc = $bell('mis');
    ok($bcc['ok'] && $bac['ok'] && $bmc['ok'] && empty($bcc['k']['LGT_TREASURY']) && ($bcc['k']['ACC_TREASURY'] ?? 0) >= 1, 'old schema: bells still ok, ticket ACC_TREASURY intact, no LGT items');
    $http('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $ot, 'release_id' => (int)$q("SELECT id FROM acc_payment_releases WHERE ticket_id=$ot")['id'], 'release_ref' => 'NS-OLD']);
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$ot")['status'] === 'PAID', 'old schema: ticket release_paid still works');
    $r = $act('adm', 'ceo_approvals.php', ['action' => 'bulk_delete', 'ids' => [$H], 'confirm_text' => 'DELETE', 'back_mode' => 'queue'], 'ceo_approvals.php?mode=queue&status=APPROVED');
    ok($n("SELECT COUNT(*) n FROM ceo_approvals WHERE id=$H") === 0, 'old schema: bulk_delete works without the releases column');
    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response' . ($phpErr ? ': ' . implode(' || ', array_slice($phpErr, 0, 3)) : ''));
    echo "\nRESULT: $pass passed, $fail failed, " . count($gaps) . " behavior gaps\n";
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
}
