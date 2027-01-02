<?php
/* V2.1092 Accounting view check, LGT + LOG (CLI only). Private php -S on a schema-only fixture DB, fake sessions via
   charges-billing-flow/http_prepend.php. Real DB is never written; the fixture DB is dropped and the server killed at the end. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8151;
$db = 'ordesk_chk_accv_' . bin2hex(random_bytes(4));
$pass = 0; $fail = 0; $proc = null; $created = false; $phpErr = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) $pass++; else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_report(MYSQLI_REPORT_OFF);
    foreach (['ceo', 'log'] as $x) { // the cloned schema may already be migrated; start clean so the real SQL file is what gets tested
        mysqli_query($conn, "ALTER TABLE {$x}_approval_involved DROP COLUMN IF EXISTS cutoff_date, DROP COLUMN IF EXISTS cutoff_by, DROP COLUMN IF EXISTS cutoff_at, DROP COLUMN IF EXISTS paid_ref");
        mysqli_query($conn, "DROP TABLE IF EXISTS {$x}_approval_acc_remarks");
    }
    mysqli_multi_query($conn, file_get_contents("$root/migrations/V2_1092_accounting_view.sql"));
    do { } while (mysqli_more_results($conn) && mysqli_next_result($conn));
    ok(mysqli_errno($conn) === 0, 'V2_1092 SQL file imports cleanly', mysqli_error($conn));

    define('ORDESK_CHK', 1);
    preg_match('/ORDESK_LOG_APPROVER_EMAILS["\']?\s*(?:,|=)\s*\[\s*["\']([^"\']+)/', file_get_contents("$root/helpers/access.php"), $m);
    $logMail = $m[1] ?? 'log@chk.test';
    $spec = ['req' => [1, 'STAFF', 'STOCK MANAGEMENT', 'u1@chk.test'], 'acc' => [2, 'STAFF', 'ACCOUNTING', 'u2@chk.test'], 'acc2' => [3, 'STAFF', 'ACCOUNTING', 'u3@chk.test'], 'ceo' => [4, 'CEO', 'CEO', 'u4@chk.test'],
        'log' => [5, 'MANAGER', 'EXECUTIVE', $logMail], 'cash' => [10, 'STAFF', 'CASH MANAGEMENT', 'u10@chk.test'], 'adm' => [30, 'ADMIN', '', 'u30@chk.test']];
    $U = [];
    foreach ($spec as $k => [$id, $role, $dept, $mail]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','$mail','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => $mail, 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $start = function ($send) use (&$proc, $cmd) { // restart the server with the Treasury switch on or off
        if ($proc) { exec('taskkill /F /T /PID ' . (int)proc_get_status($proc)['pid'] . ' >NUL 2>&1'); usleep(500000); }
        putenv($send ? 'ORDESK_TREASURY_SEND=1' : 'ORDESK_TREASURY_SEND=0');
        $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
        usleep(1500000);
    };
    $start(false);

    $http = function ($who, $path, $post = null) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        $loc = ''; foreach ($http_response_header ?? [] as $h) if (stripos($h, 'Location:') === 0) $loc = trim(substr($h, 9));
        return [$res, $loc];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); if ($r === false) echo 'SQL: ' . mysqli_error($conn) . "\n"; return $r instanceof mysqli_result ? mysqli_fetch_assoc($r) : null; };
    $has = fn($b, $s) => strpos($b, $s) !== false;

    foreach ([['ca', 'ceo_approvals.php', 'ceo', 'LGT', 'ceo'], ['loa', 'log_approvals.php', 'log', 'LOG', 'log']] as [$p, $page, $b, $L, $boss]) {
        echo "== $L ==\n";
        $T = "{$b}_approval_involved"; $n = 0;
        $mk = function ($budget, $rcv) use ($conn, $b, $T, $L, &$n) {
            $n++;
            $no = ($b === 'ceo' ? 'CEO' : 'LOG') . sprintf('-%04d', $n);
            if (!mysqli_query($conn, "INSERT INTO {$b}_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,description,priority,status,date_needed,budget_amount,payee,company,decided_at,created_at,request_type)
                VALUES ('$no',1,'User 1','u1@chk.test','STOCK MANAGEMENT','STOCK MANAGEMENT','Chair repair $n','NORMAL','APPROVED',CURDATE()," . ($budget === null ? 'NULL' : $budget) . ",'Payee $n','FIRST CO | SECOND CO',NOW(),NOW(),'PO_APPROVAL')")) exit('seed: ' . mysqli_error($conn) . "\n");
            $id = mysqli_insert_id($conn);
            mysqli_query($conn, "INSERT INTO $T (approval_id,department,sort_no,status) VALUES ($id,'STOCK MANAGEMENT',1,'OPEN')");
            $s = 2; foreach ($rcv as $d => $st) mysqli_query($conn, "INSERT INTO $T (approval_id,department,sort_no,status) VALUES ($id,'$d'," . $s++ . ",'$st')");
            return $id;
        };
        $row = fn($id, $d = 'ACCOUNTING') => $q("SELECT * FROM $T WHERE approval_id=$id AND department='$d' AND sort_no>=2");
        $view = fn($who, $id) => $http($who, "$page?mode=view&id=$id")[0];
        $act = fn($who, $id, $post) => $http($who, $page, $post + ['approval_id' => $id])[1];
        $next = date('Y-m-d', strtotime('+2 days'));

        $A = $mk(3300, ['ACCOUNTING' => 'OPEN', 'CASH MANAGEMENT' => 'VIEW']);
        $B = $mk(500, ['ACCOUNTING' => 'OPEN', 'CASH MANAGEMENT' => 'OPEN']);
        $C = $mk(null, ['ACCOUNTING' => 'OPEN']);
        $D = $mk(100, ['ACCOUNTING' => 'OPEN']);
        $E = $mk(100, ['ACCOUNTING' => 'OPEN']);
        mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,{$b}_approval_id,release_no,amount,status,sent_by,sent_at,released_at,release_ref) VALUES (NULL,$D,1,40,'RELEASED',2,NOW(),CURDATE(),'OLD-1')");
        mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,{$b}_approval_id,release_no,amount,status,sent_by,sent_at) VALUES (NULL,$E,1,40,'SENT',2,NOW())");

        [$list] = $http('acc', "$page?mode=involved");
        ok($has($list, 'class="odav-t') && $has($list, 'Due today (0)') && $has($list, 'All (5)') && $has($list, 'data-cut="' . $A . '"') && $has($list, '+1 more company'), "$L Accounting list: table, tabs, cut-off button, company");
        ok($has($list, 'Sent to Treasury'), "$L list shows the pending old release");
        [$other] = $http('cash', "$page?mode=involved");
        ok(!$has($other, 'class="odav-t') && !$has($other, 'data-cut='), "$L other departments keep the old list");

        $loc = $act('acc', $A, ['action' => 'cutoff', 'cutoff_date' => $next, 'back' => 'involved', 'l_tab' => 'all', 'l_pg' => '1']);
        ok($row($A)['cutoff_date'] === $next && $has($loc, 'mode=involved') && $has($loc, 'tab=all'), "$L cut-off saved and returns to the list", $loc);
        $act('acc', $B, ['action' => 'cutoff', 'cutoff_date' => date('Y-m-d')]);
        ok($row($B)['cutoff_date'] === null, "$L cut-off date today is refused");
        $act('req', $B, ['action' => 'cutoff', 'cutoff_date' => $next]);
        ok($row($B)['cutoff_date'] === null, "$L requester cannot tag a cut-off");
        $v = $view('req', $A);
        ok($has($v, 'Received after the Accounting cut-off') && !$has($v, 'data-cut=') && !$has($v, 'Tagged by') && !$has($v, 'Accounting remarks'), "$L requester reads tag + date only");
        ok($has($view($boss, $A), 'Received after the Accounting cut-off'), "$L approver reads the cut-off");
        ok(stripos($view('cash', $A), 'cut-off') === false, "$L Treasury HTML holds no cut-off");
        $v = $view('acc', $A);
        ok($has($v, 'Tagged by User 2') && $has($v, 'Change date') && $has($v, 'value="paid"') && $has($v, 'marks it done or returns it') && !$has($v, 'NetSuite') && !$has($v, 'name="control_no"') && !$has($v, 'value="acc_send"') && !$has($v, '<b>Treasury</b>') && $has($v, 'acc_view.js'), "$L Accounting request page: banner, finish card, no Treasury");
        mysqli_query($conn, "UPDATE $T SET cutoff_date=CURDATE() WHERE approval_id=$A AND department='ACCOUNTING'");
        [$list] = $http('acc', "$page?mode=involved&tab=today");
        ok($has($list, 'Due today (1)') && $has($list, 'For today') && $has($list, 'Cut-off from'), "$L due cut-off shows as For today");
        $act('acc', $A, ['action' => 'cutoff_undo']);
        ok($row($A)['cutoff_date'] === null, "$L undo cut-off");

        $act('acc', $A, ['action' => 'acc_remark', 'body' => 'SECRET-REMARK <b>x</b>']);
        ok($has($view('acc', $A), 'SECRET-REMARK &lt;b&gt;x'), "$L Accounting sees its remark, escaped");
        foreach (['req', 'cash', 'adm', $boss] as $who) ok(!$has($view($who, $A), 'SECRET-REMARK'), "$L $who cannot read remarks");
        $act('req', $A, ['action' => 'acc_remark', 'body' => 'SNEAK']);
        $act('adm', $A, ['action' => 'acc_remark', 'body' => 'SNEAK']);
        ok((int)$q("SELECT COUNT(*) n FROM {$b}_approval_acc_remarks WHERE approval_id=$A")['n'] === 1, "$L only Accounting can write a remark");

        $rm = fn($id) => $q("SELECT * FROM {$b}_approval_acc_remarks WHERE approval_id=$id ORDER BY id LIMIT 1");
        $mid = (int)$rm($A)['id'];
        $v = $view('acc', $A);
        ok($has($v, 'value="acc_remark_edit"') && !$has($view('acc2', $A), 'value="acc_remark_edit"'), "$L only the author sees Edit");
        foreach (['acc2', 'req', 'adm'] as $who) $act($who, $A, ['action' => 'acc_remark_edit', 'remark_id' => $mid, 'body' => 'HIJACK']);
        ok(strpos($rm($A)['body'], 'SECRET-REMARK') === 0 && $rm($A)['edited_at'] === null, "$L others cannot edit the remark");
        $act('acc', $A, ['action' => 'acc_remark_edit', 'remark_id' => $mid, 'body' => 'SECRET-REMARK edited']);
        ok($rm($A)['body'] === 'SECRET-REMARK edited' && $rm($A)['edited_at'] !== null && $has($view('acc', $A), '&middot; edited '), "$L author edits, marked edited");

        $act('acc', $A, ['action' => 'acc_send', 'amount' => '10']);
        ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE {$b}_approval_id=$A")['n'] === 0, "$L direct acc_send is refused");
        $act('req', $A, ['action' => 'paid', 'control_no' => 'X']);
        ok($row($A)['status'] === 'OPEN', "$L requester cannot mark paid");
        $act('acc', $A, ['action' => 'done', 'note' => '']);
        ok($row($A)['status'] === 'OPEN', "$L plain Mark done still refused for a budgeted request");
        $act('acc', $A, ['action' => 'paid', 'control_no' => 'CN-0001', 'note' => 'ok']);
        $r = $row($A);
        ok($r['status'] === 'DONE' && $r['paid_ref'] === 'CN-0001', "$L Mark as paid stores the control no.");
        $act('acc', $A, ['action' => 'acc_remark_edit', 'remark_id' => $mid, 'body' => 'LATE']);
        ok($rm($A)['body'] === 'SECRET-REMARK edited' && !$has($view('acc', $A), 'value="acc_remark_edit"'), "$L no edit after Done");
        $v = $view('req', $A);
        ok($has($v, 'marked paid') && $has($v, 'NetSuite control no. CN-0001') && $has($v, 'Completed'), "$L requester sees Paid + control no.");
        $act('acc', $B, ['action' => 'paid']);
        ok($row($B)['status'] === 'DONE' && $row($B, 'CASH MANAGEMENT')['status'] === 'VIEW', "$L open Treasury row is closed to view only");
        $v = $view('req', $B);
        ok($row($B)['paid_ref'] === null && $has($v, 'marked done') && !$has($v, 'marked paid') && !$has($v, '<span>Paid</span>'), "$L Done without a NetSuite no. is Done, not Paid");
        $act('acc', $C, ['action' => 'paid']);
        ok($row($C)['status'] === 'OPEN', "$L no-budget request is not a payment");
        $v = $view('acc', $C);
        ok($has($v, 'value="done"') && $has($v, 'as done?') && !$has($v, 'value="paid"'), "$L no-budget keeps Mark done, with a confirm");
        $act('acc', $C, ['action' => 'done']);
        ok($row($C)['status'] === 'DONE', "$L Mark done works");
        $v = $view('acc', $D);
        ok($has($v, 'value="paid"') && !$has($v, 'value="acc_return"') && !$has($v, 'value="acc_send"') && $has($v, 'OLD-1'), "$L partly paid old request can still be finished");
        $act('acc', $D, ['action' => 'paid', 'control_no' => 'CN-REST']);
        ok($row($D)['status'] === 'DONE', "$L partly paid request marked paid");
        $v = $view('acc', $E);
        ok(!$has($v, 'value="paid"') && !$has($v, 'value="acc_send"') && $has($v, '<b>Treasury</b>'), "$L release still with Treasury keeps the old flow, no new send");
        $act('acc', $E, ['action' => 'paid']);
        ok($row($E)['status'] === 'OPEN', "$L cannot mark paid while Treasury holds a release");

        [$list] = $http('acc', "$page?mode=involved&tab=paid");
        ok($has($list, 'Paid (2)') && $has($list, 'CN-0001') && $has($list, 'CN-REST'), "$L Paid tab = only those with a number");
        [$list] = $http('acc', "$page?mode=involved&q=Payee+3");
        ok($has($list, 'All (1)'), "$L search by payee");

        // public remark: saved before Done, read by everyone on the request, changed only by its writer
        foreach (['G' => 900, 'H' => null] as $k => $budget) {
            $act_ = $budget === null ? 'done' : 'paid';
            $G = $mk($budget, ['ACCOUNTING' => 'OPEN']);
            $v = $view('acc', $G);
            ok($has($v, 'name="note_only"') && $has($v, 'Save remark'), "$L $k: Save remark button");
            $act('acc', $G, ['action' => $act_, 'note_only' => '1', 'note' => 'Waiting for <OR>']);
            ok($row($G)['status'] === 'OPEN' && $row($G)['done_note'] === 'Waiting for <OR>', "$L $k: remark saved, still open");
            $v = $view('req', $G);
            ok($has($v, 'odav-pubnote') && $has($v, 'Waiting for &lt;OR&gt;'), "$L $k: requester reads it, escaped");
            foreach (['req', 'cash'] as $who) $act($who, $G, ['action' => $act_, 'note_only' => '1', 'note' => 'HIJACK']);
            ok($row($G)['done_note'] === 'Waiting for <OR>', "$L $k: nobody outside Accounting can change it");
            $v = $view('acc2', $G);
            ok($has($v, 'name="note_only"') && $has($v, 'value="Waiting for &lt;OR&gt;"'), "$L $k: a teammate gets the Remark box too");
            $act('acc2', $G, ['action' => $act_, 'note_only' => '1', 'note' => 'Teammate update']);
            ok($row($G)['done_note'] === 'Teammate update', "$L $k: a teammate can change it");
            $act('acc', $G, ['action' => $act_, 'note_only' => '1', 'note' => 'OR received']);
            ok($row($G)['done_note'] === 'OR received' && $has($view('acc', $G), 'value="OR received"'), "$L $k: edited again, field is prefilled");
            $act('acc2', $G, ['action' => $act_, 'note' => 'OR received']); // the box is prefilled, so Done sends it
            ok($row($G)['status'] === 'DONE' && $row($G)['done_note'] === 'OR received', "$L $k: Done keeps what is in the box");
            $act('acc', $G, ['action' => $act_, 'note_only' => '1', 'note' => 'LATE']);
            ok($row($G)['done_note'] === 'OR received' && !$has($view('acc', $G), 'name="note_only"'), "$L $k: locked after Done");
            mysqli_query($conn, "UPDATE $T SET status='OPEN' WHERE approval_id=$G AND department='ACCOUNTING'");
            $act('acc2', $G, ['action' => $act_, 'note' => '']);
            ok($row($G)['status'] === 'DONE' && $row($G)['done_note'] === null, "$L $k: an emptied box is cleared by Done");
        }

        // History: newest first, 5 shown, the rest behind "Show older"; important entries coloured
        $H = $mk(10, ['ACCOUNTING' => 'OPEN']);
        foreach (['CREATE', 'APPROVED', 'ACC_RETURN', 'ACC_RESUBMIT', 'CUT-OFF', 'NOTE', 'NOTE'] as $i => $action) mysqli_query($conn, "INSERT INTO {$b}_approval_logs (approval_id,approval_no,action,details,actor_email) VALUES ($H,'H','$action','entry $i','x@chk.test')");
        $v = $view('acc', $H);
        $older = strpos($v, 'class="odav-more"');
        ok($older !== false && $has($v, 'Show older (2)') && strpos($v, 'entry 6') < strpos($v, 'entry 2') && strpos($v, 'entry 2') < $older && strpos($v, 'entry 1') > $older, "$L History: 5 newest first, 2 older behind the button");
        ok($has($v, 'class="odav-h-yellow"><strong>Note') && $has($v, 'class="odav-h-orange"><strong>Acc Return') && $has($v, 'class="odav-h-green"><strong>Approved') && $has($v, '<li><strong>Create'), "$L History colours");

        $F = $mk(700, ['ACCOUNTING' => 'OPEN']);
        $act('acc', $F, ['action' => 'cutoff', 'cutoff_date' => $next]);
        $act('acc', $F, ['action' => 'acc_return', 'remark' => 'Wrong amount']);
        $r = $row($F);
        ok($r['status'] === 'RETURN' && $r['cutoff_date'] === null, "$L return works and clears the cut-off");
        $v = $view('req', $F);
        preg_match('/name="form_token" value="([0-9a-f]+)"/', $v, $m);
        $head = fn() => $q("SELECT status, budget_amount FROM {$b}_approvals WHERE id=$F");
        $resub = function ($amount) use ($view, $act, $F, $next) {
            preg_match('/name="form_token" value="([0-9a-f]+)"/', $view('req', $F), $m);
            $act('req', $F, ['action' => 'acc_resubmit', 'form_token' => $m[1] ?? '', 'description' => 'Fixed', 'request_type' => 'PO_APPROVAL', 'payee' => 'Payee 6', 'date_needed' => $next, 'has_budget' => '1', 'budget_amount' => $amount]);
        };
        $resub('700.00');
        ok($head()['status'] === 'APPROVED' && $row($F)['status'] === 'OPEN', "$L same amount goes straight back to Accounting");
        $act('acc', $F, ['action' => 'acc_return', 'remark' => 'Wrong amount']);
        ok($has($view('req', $F), 'If you change the budget'), "$L resubmit form warns about a budget change");
        $resub('650');
        ok($head()['status'] === 'PENDING' && (float)$head()['budget_amount'] === 650.0 && $row($F)['status'] === 'OPEN', "$L new amount goes back for approval", json_encode($head()));
        [$list] = $http('acc', "$page?mode=involved");
        ok(!$has($list, '?mode=view&amp;id=' . $F . '"'), "$L pending re-approval is not in Accounting's list");
        $act($boss, $F, ['action' => 'decide', 'decision' => 'RETURN', 'comment' => 'Explain the new amount']);
        ok($head()['status'] === 'RETURNED', "$L approver can return the re-approval", $head()['status']);
        mysqli_query($conn, "UPDATE {$b}_approvals SET file_path='x.pdf', file_name='x.pdf' WHERE id=$F"); // the normal resubmit form needs a file, company and priority
        preg_match('/name="form_token" value="([0-9a-f]+)"/', $view('req', $F), $m);
        $act('req', $F, ['action' => 'resubmit', 'company' => ['OTHERS'], 'company_other' => 'FIRST CO', 'request_priority' => 'NORMAL', 'form_token' => $m[1] ?? '', 'description' => 'Explained', 'request_type' => 'PO_APPROVAL', 'payee' => 'Payee 6', 'date_needed' => $next, 'has_budget' => '1', 'budget_amount' => '650', 'involved_1' => ['STOCK MANAGEMENT'], 'involved_2' => ['ACCOUNTING']]);
        ok($head()['status'] === 'PENDING' && (int)$q("SELECT COUNT(*) n FROM $T WHERE approval_id=$F AND department='ACCOUNTING'")['n'] === 1, "$L resubmit after that keeps one Accounting row", $head()['status']);
        $act($boss, $F, ['action' => 'decide', 'decision' => 'APPROVE', 'priority' => 'NORMAL', 'comment' => '']);
        [$list] = $http('acc', "$page?mode=involved");
        ok($head()['status'] === 'APPROVED' && $row($F)['status'] === 'OPEN' && $has($list, '?mode=view&amp;id=' . $F . '"'), "$L approved again, back in Accounting's list", $head()['status']);

        for ($i = 0; $i < 16; $i++) $mk(10, ['ACCOUNTING' => 'OPEN']);
        [$list] = $http('acc', "$page?mode=involved");
        ok($has($list, '1 to 20 of 25') && $has($list, '>Next<'), "$L 20 rows + Next");
        [$list] = $http('acc', "$page?mode=involved&pg=2");
        ok($has($list, '21 to 25 of 25') && $has($list, '>Previous<'), "$L page 2");

        $act('adm', 0, ['action' => 'bulk_delete', 'ids' => [$A], 'confirm_text' => 'DELETE', 'back_mode' => 'queue']);
        ok((int)$q("SELECT COUNT(*) n FROM {$b}_approval_acc_remarks")['n'] === 0, "$L bulk delete removes the private remarks");

        $start(true); // switch back on: the old Treasury flow returns
        $G = $mk(200, ['ACCOUNTING' => 'OPEN', 'CASH MANAGEMENT' => 'VIEW']);
        $v = $view('acc', $G);
        ok($has($v, 'value="acc_send"') && !$has($v, 'value="paid"') && $has($v, '<b>Treasury</b>'), "$L switch on: send form back, no Mark as paid");
        $act('acc', $G, ['action' => 'paid']);
        ok($row($G)['status'] === 'OPEN', "$L switch on: direct paid is refused");
        $act('acc', $G, ['action' => 'acc_send', 'amount' => '200']);
        ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE {$b}_approval_id=$G AND status='SENT'")['n'] === 1, "$L switch on: release is sent to Treasury");
        $start(false);
    }
    ok(!$phpErr, 'no PHP warnings', implode(' | ', array_slice($phpErr, 0, 3)));
} finally {
    if ($proc) { $s = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$s['pid'] . ' >NUL 2>&1'); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
}
echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
