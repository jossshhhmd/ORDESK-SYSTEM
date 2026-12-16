<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/* V2.1028: background push worker. Cron every minute; runs ~55 s, one instance at a time (flock). Never starts a session. */
require_once __DIR__ . "/helpers/push_notifications.php";

if (in_array("--gen-keys", $argv ?? [], true)) {
    $k = ordesk_push_vapid_keys_generate();
    if (!$k) { fwrite(STDERR, "Key generation failed (openssl EC support missing?)\n"); exit(1); }
    echo "<?php\nreturn [\n    'VAPID_PUBLIC' => " . var_export($k["public"], true) . ",\n    'VAPID_PRIVATE_PEM' => " . var_export($k["private_pem"], true) . ",\n    'VAPID_SUBJECT' => 'mailto:CHANGE_ME@example.com',\n    // Only if the CLI cannot see the web DB env: 'ORDESK_DB_HOST' => '', 'ORDESK_DB_USER' => '', 'ORDESK_DB_PASS' => '', 'ORDESK_DB_NAME' => '', 'ORDESK_DB_PORT' => '3306',\n];\n";
    exit(0);
}

$cfg = ordesk_push_config();
if (!$cfg) exit(0); // push not configured: fully disabled

$lock = fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . "ordesk_push_worker.lock", "c");
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0); // another run is alive

foreach (["ORDESK_DB_HOST", "ORDESK_DB_USER", "ORDESK_DB_PASS", "ORDESK_DB_NAME", "ORDESK_DB_PORT"] as $k) {
    if (isset($cfg[$k]) && $cfg[$k] !== "") putenv($k . "=" . $cfg[$k]);
}
require_once __DIR__ . "/config/database.php"; // file scope: access.php helpers use `global $conn`
require_once __DIR__ . "/helpers/live_notifications.php";

// shortcut: module list duplicated from ordesk_live_normalize_modules(), update both when a bell module is added.
$modules = "JOBS,POUCH,STOCKREQ,STOCKTRANSFER,SUPPLIES,DISPLAY,BILLING,CARD,HR,HR_INVENTORY,CREATIVES,CREATIVE_MATERIALS,AUDIT,AUDIT_ADJUSTMENTS,SYSTEM_SUPPORT,ACCOUNTING,ACCOUNTING_CA,ACCOUNTING_CAL,ACCOUNTING_CON,CEO_APPROVALS,LOG_APPROVALS,CHARGES,ADMIN_TICKETS";
$end = time() + 55;
$rev = null;
ordesk_push_prune($conn);
do {
    $t = microtime(true);
    $cur = ordesk_live_module_revisions($conn, $modules);
    if ($rev === null || $cur !== $rev) { // first tick = full sweep (clock-based items have no table change)
        ordesk_push_tick($conn, "ordesk_push_send");
        $rev = $cur;
    }
    $dur = microtime(true) - $t;
    if ($dur > 3) error_log(sprintf("ORDESK push tick took %.1fs", $dur));
    if (time() + 5 >= $end) break;
    sleep(5);
} while (time() < $end);
flock($lock, LOCK_UN);
