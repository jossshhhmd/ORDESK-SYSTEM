<?php
/* V2.958 branch payment findings check. CLI only. Fixture DB ordesk_chk_v2958 is created and dropped here; the real DB is never opened.
   The handler needs a full page include, so the real `branch_full_payment_correction` block and the helper functions it calls are
   extracted from jobs_ticketing.php source and eval'd, with exit/header/flash/upload stubbed (exit -> exception). */
if (PHP_SAPI !== 'cli') exit('CLI only');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__, 2);
$DB = 'ordesk_chk_v2958';
$conn = mysqli_connect(getenv('ORDESK_DB_HOST') ?: 'localhost', getenv('ORDESK_DB_USER') ?: 'root', getenv('ORDESK_DB_PASS') ?: '', '', (int)(getenv('ORDESK_DB_PORT') ?: 3306));
if (!$conn) exit("FAIL cannot connect\n");

$pass = 0; $fail = 0;
function t($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
function one($conn, $sql) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; }

register_shutdown_function(function () use ($conn, $DB) { mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`"); });

try {
    mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`");
    mysqli_query($conn, "CREATE DATABASE `$DB` CHARACTER SET utf8mb4");
    mysqli_select_db($conn, $DB);
    $ddl = [
        "CREATE TABLE job_tickets (id INT AUTO_INCREMENT PRIMARY KEY, job_no VARCHAR(80), ticket_type VARCHAR(30), request_branch VARCHAR(80), status VARCHAR(40),
            customer_name VARCHAR(160), contact_no VARCHAR(80), lwf_from_no VARCHAR(100), lwf_to_no VARCHAR(100), alliance_no VARCHAR(100), invoice_no VARCHAR(100),
            price DECIMAL(12,2), initial_payment DECIMAL(12,2), balance DECIMAL(12,2), payment_status VARCHAR(40), billing_status VARCHAR(40), billing_date DATETIME NULL,
            billing_checked_by INT NULL, billing_remarks TEXT NULL, attachment_path VARCHAR(255), attachment_name VARCHAR(255), updated_by INT NULL, updated_by_email VARCHAR(160) NULL,
            backjob_charge_type VARCHAR(40) NULL) ENGINE=InnoDB",
        "CREATE TABLE job_ticket_logs (id INT AUTO_INCREMENT PRIMARY KEY, job_id INT, job_no VARCHAR(80), action VARCHAR(60), old_status VARCHAR(60), new_status VARCHAR(60), details TEXT, user_id INT, user_email VARCHAR(160)) ENGINE=InnoDB",
        file_get_contents($root . '/migrations/V2_958_job_branch_findings.sql'),
    ];
    foreach ($ddl as $sql) if (!mysqli_query($conn, $sql)) throw new RuntimeException("DDL failed: " . mysqli_error($conn));
    $ins = "INSERT INTO job_tickets (job_no, ticket_type, request_branch, status, customer_name, contact_no, lwf_from_no, lwf_to_no, alliance_no, invoice_no, price, initial_payment, balance, payment_status, billing_status, billing_remarks, attachment_path, attachment_name) VALUES ";
    foreach ([
        "('J-1','JOB','TESTBR','OPEN','Old Name','0917','1','2','A1','INV-1',1000,1000,0,'FULLY PAID','PAYMENT NEEDS FIX','Fully Paid payment declined by Billing. Reason: wrong invoice','up/old.jpg','old.jpg')",
        "('J-2','JOB','TESTBR','OPEN','Name Two','0917','1','2','A1','INV-1',1000,1000,0,'FULLY PAID','PAYMENT NEEDS FIX','','up/old.jpg','old.jpg')",
        "('J-3','JOB','TESTBR','CANCELLED','Name Three','0917','1','2','A1','INV-1',1000,1000,0,'FULLY PAID','PAYMENT NEEDS FIX','','up/old.jpg','old.jpg')",
    ] as $row) mysqli_query($conn, $ins . $row);

    // 0. banner count leaves Cancelled J-3 out (J-1 + J-2 only); runs before the submits clear the fix state
    $srcFix = file_get_contents($root . '/jobs_ticketing.php');
    foreach (['jobsTypeWhere', 'jobsCountPrepared', 'jobsBranchFullPaymentFixCount'] as $fn) {
        if (!preg_match('/^function ' . $fn . '\(.*?^\}\n/ms', $srcFix, $m0)) throw new RuntimeException("function $fn not found in jobs_ticketing.php");
        eval($m0[0]);
    }
    t('0a Fully Paid fix count excludes Cancelled', jobsBranchFullPaymentFixCount($conn, 'TESTBR') === 2, (string)jobsBranchFullPaymentFixCount($conn, 'TESTBR'));

    // Real source, extracted: helpers by name, handler block by its `if` line up to the next top-level-in-block `}` at 4-space indent.
    $src = file_get_contents($root . '/jobs_ticketing.php');
    $code = '';
    foreach (['jobsIsBackJobType', 'jobsIsQuotationType', 'jobsModeUrl', 'getJobTicket', 'jobsNormalizePaymentStatus', 'jobsIsFullyPaidPayment', 'jobsFindingFieldLabels',
             'jobsIsFullPaymentFixRequired', 'jobsIsNoChargeBackJob', 'jobsNormalizeBackJobChargeType', 'jobsLog'] as $fn) {
        if (!preg_match('/^function ' . $fn . '\(.*?^\}\n/ms', $src, $m)) throw new RuntimeException("function $fn not found in jobs_ticketing.php");
        $code .= $m[0] . "\n";
    }
    eval($code);
    if (!preg_match('/^    if \(\$action === "branch_full_payment_correction".*?^    \}\n/ms', $src, $m)) throw new RuntimeException("handler block not found");
    $handler = preg_replace('/\bexit;/', 'throw new RuntimeException("EXIT");', $m[0]);
    $handler = preg_replace('/^\s*header\(.*?\);\n/m', '', $handler);
    function jobsFlash($type, $message) { $GLOBALS['flash'] = [$type, $message]; }
    function jobsUpload($f) { return $GLOBALS['upload'] ?? ["", ""]; }

    // Submit = run the real handler block; returns the flash type, or null if no flash.
    $submit = function (int $id, array $post, array $upload = ["", ""]) use ($conn, $handler) {
        $GLOBALS['flash'] = null; $GLOBALS['upload'] = $upload;
        $_POST = $post + ["action" => "branch_full_payment_correction", "job_id" => $id];
        $action = "branch_full_payment_correction"; $is_branch = true; $is_admin = false; $branch = "TESTBR"; $user_id = 7; $email = "br@test";
        try { eval($handler); } catch (RuntimeException $e) { if ($e->getMessage() !== "EXIT") throw $e; }
        return $GLOBALS['flash'];
    };
    $cnt = fn($sql) => (int)one($conn, $sql)['c'];
    $same = ['customer_name' => 'Old Name', 'contact_no' => '0917', 'lwf_from_no' => '1', 'lwf_to_no' => '2', 'alliance_no' => 'A1', 'invoice_no' => 'INV-1', 'final_amount' => '1000'];

    // 1. customer_name only, no file
    $f = $submit(1, ['customer_name' => 'New Name'] + $same);
    $j = one($conn, "SELECT * FROM job_tickets WHERE id=1");
    t('1a billing_status FOR VERIFICATION', $j['billing_status'] === 'FOR VERIFICATION', $j['billing_status'] . ' flash=' . json_encode($f));
    t('1b proof unchanged', $j['attachment_path'] === 'up/old.jpg' && $j['attachment_name'] === 'old.jpg');
    t('1c exactly 1 finding row (customer_name)', $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=1 AND field='customer_name' AND old_value='Old Name' AND new_value='New Name'") === 1 && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=1") === 1);
    t('1d finding carries billing reason', strpos((string)one($conn, "SELECT billing_reason r FROM job_branch_findings WHERE job_id=1")['r'], 'wrong invoice') !== false);
    t('1e BRANCH_FINDING log written', $cnt("SELECT COUNT(*) c FROM job_ticket_logs WHERE job_id=1 AND action='BRANCH_FINDING'") === 1);
    $submit(1, ['customer_name' => 'Newer Name'] + $same);
    t('1f second submit adds no rows', $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=1") === 1 && $cnt("SELECT COUNT(*) c FROM job_ticket_logs WHERE job_id=1 AND action='BRANCH_FINDING'") === 1);

    // 2. price + invoice + new receipt
    $submit(2, ['final_amount' => '1500', 'invoice_no' => 'INV-2'] + ['customer_name' => 'Name Two'] + $same, ["up/new.jpg", "new.jpg"]);
    $fields = [];
    $r = mysqli_query($conn, "SELECT field FROM job_branch_findings WHERE job_id=2 ORDER BY field");
    while ($row = mysqli_fetch_assoc($r)) $fields[] = $row['field'];
    t('2a findings = invoice_no + price only', $fields === ['invoice_no', 'price'], json_encode($fields));
    $j = one($conn, "SELECT * FROM job_tickets WHERE id=2");
    t('2b new receipt stored, not a finding', $j['attachment_name'] === 'new.jpg' && !in_array('attachment_name', $fields, true));
    t('2c receipt change logged (RESUBMIT log mentions Previous proof)', $cnt("SELECT COUNT(*) c FROM job_ticket_logs WHERE job_id=2 AND action='RESUBMIT_FULL_PAYMENT' AND details LIKE '%Previous proof: old.jpg. New proof: new.jpg%'") === 1);

    // 3. CANCELLED + PAYMENT NEEDS FIX
    $j3 = getJobTicket($conn, 3);
    t('3a gate returns false', jobsIsFullPaymentFixRequired($j3) === false);
    $f = $submit(3, ['customer_name' => 'Hacked'] + $same);
    $j = one($conn, "SELECT customer_name, billing_status FROM job_tickets WHERE id=3");
    t('3b POST rejected: error flash, no UPDATE, no finding', ($f[0] ?? '') === 'error' && $j['customer_name'] === 'Name Three' && $j['billing_status'] === 'PAYMENT NEEDS FIX' && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=3") === 0, json_encode($f));
} catch (Throwable $e) {
    $fail++; echo "FAIL  exception " . $e->getMessage() . " @ " . basename($e->getFile()) . ":" . $e->getLine() . "\n";
}

mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`");
$gone = mysqli_num_rows(mysqli_query($conn, "SHOW DATABASES LIKE '$DB'")) === 0;
echo "\n$pass passed, $fail failed; fixture DB dropped: " . ($gone ? 'yes' : 'NO') . "\n";
exit($fail || !$gone ? 1 : 0);
