<?php
/* Admin-edit -> Billing bell + Branch Findings badge check. CLI only. Fixture DB ordesk_chk_adminnotify created and dropped here.
   Real helper functions are extracted from helpers/live_notifications.php and eval'd. */
if (PHP_SAPI !== 'cli') exit('CLI only');
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
$DB = 'ordesk_chk_adminnotify';
$conn = mysqli_connect(getenv('ORDESK_DB_HOST') ?: 'localhost', getenv('ORDESK_DB_USER') ?: 'root', getenv('ORDESK_DB_PASS') ?: '', '', (int)(getenv('ORDESK_DB_PORT') ?: 3306));
if (!$conn) exit("FAIL cannot connect\n");
$pass = 0; $fail = 0;
function t($n, $c, $d = '') { global $pass, $fail; if ($c) { $pass++; echo "PASS  $n\n"; } else { $fail++; echo "FAIL  $n" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
register_shutdown_function(function () use ($conn, $DB) { mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`"); });
try {
    mysqli_query($conn, "DROP DATABASE IF EXISTS `$DB`");
    mysqli_query($conn, "CREATE DATABASE `$DB` CHARACTER SET utf8mb4");
    mysqli_select_db($conn, $DB);
    if (!mysqli_query($conn, file_get_contents($root . '/migrations/V2_958_job_branch_findings.sql'))) throw new RuntimeException(mysqli_error($conn));

    $src = file_get_contents($root . '/helpers/live_notifications.php');
    $code = '';
    foreach (['ordesk_live_table_exists', 'ordesk_live_rows', 'ordesk_live_ensure_read_table', 'ordesk_live_event_key', 'ordesk_live_mark_read',
              'ordesk_live_admin_edit_findings', 'ordesk_live_admin_edit_key', 'ordesk_live_unread_admin_edit_keys'] as $fn) {
        if (!preg_match('/^    function ' . $fn . '\(.*?^    \}\n/ms', $src, $m)) throw new RuntimeException("function $fn not found");
        $code .= $m[0] . "\n";
    }
    eval($code);

    $ins = function ($jobId, $jobNo, $field, $reason, $at) use ($conn) {
        $s = mysqli_prepare($conn, "INSERT INTO job_branch_findings (job_id, job_no, ticket_type, branch, field, old_value, new_value, billing_reason, corrected_by, corrected_by_email, corrected_at) VALUES (?, ?, 'JOB', 'OMOA', ?, 'a', 'b', ?, 1, 'x@y', ?)");
        mysqli_stmt_bind_param($s, "issss", $jobId, $jobNo, $field, $reason, $at);
        mysqli_stmt_execute($s);
    };
    $now = date("Y-m-d H:i:s");
    $adm = "System Admin correction: wrong price";
    // one admin save touching 3 fields = ONE group
    foreach (['lwf_no', 'invoice_no', 'price'] as $f) $ins(1, 'J-1', $f, $adm, $now);
    // branch's own correction (not admin) must not notify here
    $ins(2, 'J-2', 'customer_name', 'wrong invoice', $now);
    // old admin edit (>30 days) excluded
    $ins(3, 'J-3', 'price', $adm, date("Y-m-d H:i:s", strtotime("-40 days")));

    $g = ordesk_live_admin_edit_findings($conn);
    t('1 one group only (admin, recent), 3 fields merged', count($g) === 1 && $g[0]['job_no'] === 'J-1' && count(explode(',', $g[0]['fields'])) === 3, json_encode($g));
    t('2 branch-own and >30-day findings excluded', !array_filter($g, fn($r) => in_array($r['job_no'], ['J-2', 'J-3'], true)));
    t('3 billing user 10 sees 1 unread', count(ordesk_live_unread_admin_edit_keys($conn, 10)) === 1);
    ordesk_live_mark_read($conn, 10, ordesk_live_unread_admin_edit_keys($conn, 10));
    t('4 after opening Findings user 10 = 0 unread', count(ordesk_live_unread_admin_edit_keys($conn, 10)) === 0);
    t('5 other billing user 11 still sees 1 (per-user read)', count(ordesk_live_unread_admin_edit_keys($conn, 11)) === 1);
    $ins(1, 'J-1', 'price', $adm, date("Y-m-d H:i:s", strtotime("+5 seconds")));
    t('6 new admin edit after reading -> user 10 unread again = 1', count(ordesk_live_unread_admin_edit_keys($conn, 10)) === 1);
    t('7 no findings table -> safe empty', (function () use ($conn) { mysqli_query($conn, "RENAME TABLE job_branch_findings TO jbf_tmp"); $r = ordesk_live_admin_edit_findings($conn) === [] && ordesk_live_unread_admin_edit_keys($conn, 10) === []; mysqli_query($conn, "RENAME TABLE jbf_tmp TO job_branch_findings"); return $r; })());

    // wiring (static)
    $sb = file_get_contents($root . '/sidebar.php');
    $jt = file_get_contents($root . '/jobs_ticketing.php');
    t('8 sidebar Branch Findings link renders the badge', (bool)preg_match('/Branch Findings<\/span><\/span><\?php echo \$sb_findings_badge; \?>/', $sb));
    t('9 sidebar badge only for billing', (bool)preg_match('/if \(\$sb_is_billing && !empty\(\$conn\)\) \{.*?ordesk_live_unread_admin_edit_keys/s', $sb));
    t('10 bell item only for billing team, links to findings', (bool)preg_match('/if \(\$ctx\["is_billing"\]\) \{\s*\$findLabels.*?"ADMIN_EDIT".*?jobs_ticketing\.php\?mode=findings/s', $src));
    t('11 opening findings page marks read', (bool)preg_match('/if \(\$mode === "findings"\) \{.*?ordesk_live_mark_read/s', $jt));
} catch (Throwable $e) { $fail++; echo "FAIL  exception: " . $e->getMessage() . "\n"; }
echo "\nPassed $pass, Failed $fail\n";
exit($fail ? 1 : 0);
