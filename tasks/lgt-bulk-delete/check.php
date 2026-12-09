<?php
/* LGT bulk delete check. CLI only. Own fixture DB ordesk_chk_lgtdel_<random>, dropped at the end; real DB never opened. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$db = 'ordesk_chk_lgtdel_' . bin2hex(random_bytes(5));
$conn = mysqli_connect('localhost', 'root', '');
mysqli_query($conn, "CREATE DATABASE `$db` CHARACTER SET utf8mb4");
mysqli_select_db($conn, $db);
$GLOBALS['conn'] = $conn;
$fail = 0;
function ck($ok, $l) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $l . "\n"; if (!$ok) $fail++; }
try {
    foreach (['V2_970_ceo_approvals.sql', 'V2_979_ceo_budget_amount.sql', 'V2_1017_lgt_treasury.sql', 'V2_1018_lgt_direct_treasury.sql'] as $m) {
        mysqli_multi_query($conn, file_get_contents("$root/migrations/$m"));
        do { if ($r = mysqli_store_result($conn)) mysqli_free_result($r); } while (mysqli_more_results($conn) && mysqli_next_result($conn));
    }
    mysqli_query($conn, "CREATE TABLE acc_payment_tickets (id INT AUTO_INCREMENT PRIMARY KEY, status VARCHAR(20))");
    mysqli_multi_query($conn, file_get_contents("$root/migrations/V2_1007_accounting_payment_lgt.sql"));
    do { if ($r = mysqli_store_result($conn)) mysqli_free_result($r); } while (mysqli_more_results($conn) && mysqli_next_result($conn));
    require_once "$root/helpers/access.php";
    require_once "$root/helpers/ceo_approvals.php";
    $file = 'private_storage/ceo_approvals/chk_' . $db . '.txt';
    @mkdir("$root/private_storage/ceo_approvals", 0777, true);
    file_put_contents("$root/$file", 'x');
    $ins = function ($no, $fp = null) use ($conn) {
        mysqli_query($conn, "UPDATE ceo_approval_seq SET last_no=last_no+1 WHERE id=1");
        mysqli_query($conn, "INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,requester_branch,description,priority,status" . ($fp ? ',file_path' : '') . ") VALUES ('$no',1,'T','t@t','HR','HR','','d','NORMAL','PENDING'" . ($fp ? ",'$fp'" : '') . ")");
        $id = mysqli_insert_id($conn);
        mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no) VALUES ($id,'HR',1)");
        mysqli_query($conn, "INSERT INTO ceo_approval_logs (approval_id,approval_no,action,details,actor_id,actor_email,role,department) VALUES ($id,'$no','CREATE','x',1,'t@t','USER','HR')");
        return $id;
    };
    $a = $ins('CEO-0001', $file); $b = $ins('CEO-0002'); $c = $ins('CEO-0003');
    // V2.1017: $b has 3 receiving sections (sort_no 2..4); delete must remove every involved row
    mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no) VALUES ($b,'BILLING',2),($b,'MIS',3),($b,'ACCOUNTING',4)");
    $n = fn($t) => (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM $t"))[0];
    ck($n('ceo_approval_involved') === 6 && (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM ceo_approvals WHERE payee IS NULL"))[0] === 3, 'V2.1017 fixture: raw insert works with payee NULL, 3-receiver row has 4 involved rows');
    $thr = function ($f) { try { $f(); return null; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };

    mysqli_query($conn, "INSERT INTO acc_payment_tickets (status,ceo_approval_id) VALUES ('FOR_LGT',$a),('APPROVED',$b),('PAID',$c)");
    mysqli_query($conn, "INSERT INTO acc_payment_releases (ticket_id,ceo_approval_id,release_no,amount,status) VALUES (NULL,$b,1,'10.00','SENT'),(NULL,$b,2,'5.00','RELEASED'),(NULL,$c,1,'7.00','SENT')");
    $_SESSION = ['role' => 'USER'];
    ck($thr(fn() => ca_bulk_delete($conn, [$a], 'DELETE', false)) === 'Only the System Admin can delete requests.', 'non-admin refused');
    $_SESSION = ['role' => 'USER', 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_actor' => ['user_id' => 1, 'role' => 'USER']];
    ck($thr(fn() => ca_bulk_delete($conn, [$a], 'DELETE', false)) !== null, 'acting as someone, real actor not admin: refused');
    $_SESSION = ['role' => 'ADMIN'];
    ck($thr(fn() => ca_bulk_delete($conn, [$a], 'delete', false)) === 'Type DELETE to confirm.', 'wrong confirm text refused');
    ck($thr(fn() => ca_bulk_delete($conn, [], 'DELETE', false)) === 'Select at least one request.', 'empty selection refused');
    ck($n('ceo_approvals') === 3, 'nothing deleted by refusals');

    $r = ca_bulk_delete($conn, [$a, $b], 'DELETE', true);
    ck($r['count'] === 2 && !$r['reset'], 'partial delete: count 2, no reset');
    ck($n('ceo_approvals') === 1 && $n('ceo_approval_involved') === 1 && $n('ceo_approval_logs') === 1, 'children deleted with their requests');
    $tk = mysqli_fetch_all(mysqli_query($conn, 'SELECT status, ceo_approval_id FROM acc_payment_tickets ORDER BY id'), MYSQLI_ASSOC);
    ck($tk[0]['status'] === 'IN_REVIEW' && $tk[0]['ceo_approval_id'] === null && $tk[1]['status'] === 'APPROVED' && $tk[1]['ceo_approval_id'] === null && (int)$tk[2]['ceo_approval_id'] === $c, 'payment tickets: FOR_LGT back to IN_REVIEW, links cleared, other rows untouched');
    ck($n('acc_payment_releases') === 1 && (int)mysqli_fetch_row(mysqli_query($conn, 'SELECT ceo_approval_id FROM acc_payment_releases'))[0] === $c, 'V2.1018: deleted request releases removed, other LGT release kept');
    ck(!file_exists("$root/$file"), 'attachment file removed');
    ck((int)mysqli_fetch_row(mysqli_query($conn, 'SELECT last_no FROM ceo_approval_seq'))[0] === 3, 'numbering kept when requests remain');

    $_SESSION = ['role' => 'USER', 'ordesk_admin_mode' => 'ACCESS', 'ordesk_admin_actor' => ['user_id' => 1, 'role' => 'ADMIN']];
    $r = ca_bulk_delete($conn, [$c], 'DELETE', true);
    ck($r['count'] === 1 && $r['reset'] && $n('ceo_approvals') === 0, 'admin acting as user: delete all + reset');
    ck((int)mysqli_fetch_row(mysqli_query($conn, 'SELECT last_no FROM ceo_approval_seq'))[0] === 0, 'next request is LGT-001 again');
} catch (Throwable $e) { echo 'FAIL exception ' . $e->getMessage() . "\n"; $fail++; }
@unlink("$root/private_storage/ceo_approvals/chk_$db.txt");
mysqli_query($conn, "DROP DATABASE `$db`");
echo $fail ? "FAILED $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
