<?php
/* Admin Edit Details: Price correction check. CLI only. Fixture DB ordesk_chk_adminprice is created and dropped here.
   Real `admin_branch_detail_edit` block + helpers are extracted from jobs_ticketing.php and eval'd (exit -> exception). */
if (PHP_SAPI !== 'cli') exit('CLI only');
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
$DB = 'ordesk_chk_adminprice';
$conn = mysqli_connect(getenv('ORDESK_DB_HOST') ?: 'localhost', getenv('ORDESK_DB_USER') ?: 'root', getenv('ORDESK_DB_PASS') ?: '', '', (int)(getenv('ORDESK_DB_PORT') ?: 3306));
if (!$conn) exit("FAIL cannot connect\n");
$pass = 0; $fail = 0;
function t($n, $c, $d = '') { global $pass, $fail; if ($c) { $pass++; echo "PASS  $n\n"; } else { $fail++; echo "FAIL  $n" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function one($conn, $sql) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; }
register_shutdown_function(function () use ($conn, $DB) { mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`"); });

try {
    mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`");
    mysqli_query($conn, "CREATE DATABASE `$DB` CHARACTER SET utf8mb4");
    mysqli_select_db($conn, $DB);
    foreach ([
        "CREATE TABLE job_tickets (id INT AUTO_INCREMENT PRIMARY KEY, job_no VARCHAR(80), ticket_type VARCHAR(30), request_branch VARCHAR(80), status VARCHAR(40),
            rr_no VARCHAR(100), invoice_no VARCHAR(100), price DECIMAL(12,2), initial_payment DECIMAL(12,2), balance DECIMAL(12,2), payment_status VARCHAR(40),
            billing_status VARCHAR(40), billing_date DATETIME NULL, backjob_charge_type VARCHAR(40) NULL) ENGINE=InnoDB",
        "CREATE TABLE job_ticket_logs (id INT AUTO_INCREMENT PRIMARY KEY, job_id INT, job_no VARCHAR(80), action VARCHAR(60), old_status VARCHAR(60), new_status VARCHAR(60), details TEXT, user_id INT, user_email VARCHAR(160)) ENGINE=InnoDB",
        file_get_contents($root . '/migrations/V2_958_job_branch_findings.sql'),
    ] as $sql) if (!mysqli_query($conn, $sql)) throw new RuntimeException("DDL failed: " . mysqli_error($conn));
    $ins = "INSERT INTO job_tickets (job_no, ticket_type, request_branch, status, rr_no, invoice_no, price, initial_payment, balance, payment_status, billing_status, billing_date) VALUES ";
    foreach ([
        "('J-1','JOB','TESTBR','OPEN','100','INV-1',1000,1000,0,'FULLY PAID','VERIFIED','2026-12-01 10:00:00')",   // 1 fully paid, billing verified
        "('J-2','JOB','TESTBR','OPEN','100','INV-2',1000,500,500,'DOWN PAYMENT','FOR VERIFICATION',NULL)",       // 2 down payment
        "('J-3','JOB','TESTBR','OPEN','100','INV-3',1000,500,500,'DOWN PAYMENT','FOR VERIFICATION',NULL)",       // 3 price below paid
        "('Q-4','QUOTATION','TESTBR','OPEN','100','',2000,0,0,'','',NULL)",                                      // 4 quotation
        "('J-5','JOB','TESTBR','OPEN','100','INV-5',1000,1000,0,'FULLY PAID','FOR VERIFICATION',NULL)",          // 5 no-change / validation / non-admin
        "('J-6','JOB','TESTBR','OPEN','100','',1000,0,0,'NO CHARGE / WARRANTY','FOR VERIFICATION',NULL)",       // 6 no charge
    ] as $row) mysqli_query($conn, $ins . $row);

    $src = file_get_contents($root . '/jobs_ticketing.php');
    $code = '';
    foreach (['jobsIsBackJobType', 'jobsIsQuotationType', 'jobsModeUrl', 'getJobTicket', 'jobsNormalizePaymentStatus', 'jobsIsNoChargeBackJob', 'jobsNormalizeBackJobChargeType', 'jobsLog'] as $fn) {
        if (!preg_match('/^function ' . $fn . '\(.*?^\}\n/ms', $src, $m)) throw new RuntimeException("function $fn not found");
        $code .= $m[0] . "\n";
    }
    eval($code);
    if (!preg_match('/^    if \(\$action === "admin_branch_detail_edit".*?^    \}\n/ms', $src, $m)) throw new RuntimeException("handler block not found");
    $handler = preg_replace('/\bexit;/', 'throw new RuntimeException("EXIT");', $m[0]);
    $handler = preg_replace('/^\s*header\(.*?\);\n/m', '', $handler);
    function ordesk_workspace_actor_is_system_admin() { return $GLOBALS['isAdmin']; }
    function ordesk_admin_actor_id() { return 1; }
    function ordesk_admin_actor_email() { return 'admin@test'; }
    function csrf_field() { return ''; }
    function jobsFlash($type, $message) { $GLOBALS['flash'] = [$type, $message]; }

    $submit = function (int $id, array $post, bool $admin = true) use ($conn, $handler) {
        $GLOBALS['flash'] = null; $GLOBALS['isAdmin'] = $admin;
        $_POST = $post + ["action" => "admin_branch_detail_edit", "job_id" => $id, "rr_no" => "100", "edit_reason" => "Staff typed wrong price"];
        $action = "admin_branch_detail_edit"; $user_id = 1; $email = "admin@test";
        try { eval($handler); } catch (RuntimeException $e) { if ($e->getMessage() !== "EXIT") throw $e; }
        return $GLOBALS['flash'];
    };
    $job = fn($id) => one($conn, "SELECT * FROM job_tickets WHERE id=$id");
    $cnt = fn($sql) => (int)one($conn, $sql)['c'];
    $F = fn($id, $field) => one($conn, "SELECT * FROM job_branch_findings WHERE job_id=$id AND field='$field'");

    // 1. Fully Paid + billing-verified: price up -> paid follows, balance 0, finding + log carry old/new, billing note
    $f = $submit(1, ['invoice_no' => 'INV-1', 'price' => '1500']);
    $j = $job(1); $fp = $F(1, 'price');
    t('1a success flash', ($f[0] ?? '') === 'success', json_encode($f));
    t('1b price/paid/balance = 1500/1500/0', $j['price'] == 1500 && $j['initial_payment'] == 1500 && $j['balance'] == 0, json_encode($j));
    t('1c exactly one finding (price) 1000.00 -> 1500.00', $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=1") === 1 && $fp && $fp['old_value'] === '1000.00' && $fp['new_value'] === '1500.00');
    t('1d finding carries branch, reason, admin email', $fp && $fp['branch'] === 'TESTBR' && strpos($fp['billing_reason'], 'wrong price') !== false && $fp['corrected_by_email'] === 'admin@test');
    $log = one($conn, "SELECT details FROM job_ticket_logs WHERE job_id=1 AND action='ADMIN_EDIT_DETAILS'");
    t('1e log mentions Price + Billing already verified', $log && strpos($log['details'], 'Price: 1,000.00 -> 1,500.00') !== false && strpos($log['details'], 'Billing had already verified') !== false, (string)($log['details'] ?? ''));
    t('1f billing_date/status untouched (no silent re-verify)', $j['billing_status'] === 'VERIFIED' && $j['billing_date'] !== null);

    // 2. Down payment: price up -> balance = price - paid, paid unchanged
    $submit(2, ['invoice_no' => 'INV-2', 'price' => '1200']);
    $j = $job(2);
    t('2 down payment 1200: paid 500, balance 700', $j['price'] == 1200 && $j['initial_payment'] == 500 && $j['balance'] == 700, json_encode($j));

    // 3. Price below amount paid -> balance floors at 0, never negative
    $submit(3, ['invoice_no' => 'INV-3', 'price' => '400']);
    $j = $job(3);
    t('3 price below paid: balance 0 (not negative)', $j['price'] == 400 && $j['balance'] == 0, json_encode($j));

    // 4. Quotation: posted price ignored, nothing changed
    $f = $submit(4, ['price' => '9999']);
    t('4 quotation price ignored', ($f[0] ?? '') === 'error' && $job(4)['price'] == 2000 && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=4") === 0, json_encode($f));

    // 5. No Charge / Warranty: price locked
    $f = $submit(6, ['price' => '5555']);
    t('5 no-charge price locked', $job(6)['price'] == 1000 && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=6") === 0, json_encode($f));

    // 6. Validation: blank / negative / text / huge rejected, no write, no finding
    foreach (['' => 'blank', '-5' => 'negative', 'abc' => 'text', '1e99' => 'huge'] as $bad => $label) {
        $f = $submit(5, ['invoice_no' => 'INV-5', 'price' => (string)$bad]);
        t("6 $label price rejected", ($f[0] ?? '') === 'error' && $job(5)['price'] == 1000 && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=5") === 0, json_encode($f));
    }
    $f = $submit(5, ['invoice_no' => 'INV-5']);
    t('6e missing price field rejected', ($f[0] ?? '') === 'error' && $job(5)['price'] == 1000, json_encode($f));

    // 7. Same values -> "Nothing was changed"
    $f = $submit(5, ['invoice_no' => 'INV-5', 'price' => '1000.00']);
    t('7 same price = Nothing was changed', ($f[1] ?? '') === 'Nothing was changed.' && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=5") === 0, json_encode($f));

    // 8. Non-admin blocked
    $submit(5, ['invoice_no' => 'INV-5', 'price' => '1'], false);
    t('8 non-admin cannot change price', $job(5)['price'] == 1000 && $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=5") === 0);

    // 9. Price + LWF + invoice together -> three findings, one log
    $f = $submit(5, ['rr_no' => '777', 'invoice_no' => 'INV-9', 'price' => '1250.5']);
    $j = $job(5);
    t('9a combined edit saved', $j['rr_no'] === '777' && $j['invoice_no'] === 'INV-9' && $j['price'] == 1250.5 && $j['initial_payment'] == 1250.5, json_encode($j));
    t('9b three findings (lwf_no, invoice_no, price)', $cnt("SELECT COUNT(*) c FROM job_branch_findings WHERE job_id=5") === 3);

    // 9c. Billing's Branch Findings report data shows the price row as "Final Amount"
    foreach (['jobsRowsPrepared', 'jobsFindingFieldLabels', 'jobsFindingsData'] as $fn) {
        if (!function_exists($fn)) { if (!preg_match('/^function ' . $fn . '\(.*?^\}\n/ms', $src, $m2)) throw new RuntimeException("function $fn not found"); eval($m2[0]); }
    }
    $fd = jobsFindingsData($conn);
    $priceRows = array_filter($fd['recent'] ?? [], fn($r) => $r['field'] === 'price' && $r['job_no'] === 'J-1');
    $pr = reset($priceRows);
    t('9c report shows J-1 price finding labelled Final Amount', $pr && ($pr['field_label'] ?? $pr['label'] ?? '') === 'Final Amount' && $pr['new_value'] === '1500.00', json_encode($pr));

    // 10. Page rendering: Price input only for editable jobs
    $page = file_get_contents($root . '/jobs_ticketing.php');
    t('10 Price input lives inside the $adminEditInv block', (bool)preg_match('/if \(\$adminEditInv\): \?><div><label>Invoice #.*?name="price".*?<\?php endif; \?>/s', $page));
} catch (Throwable $e) { $fail++; echo "FAIL  exception: " . $e->getMessage() . "\n"; }
echo "\nPassed $pass, Failed $fail\n";
exit($fail ? 1 : 0);
