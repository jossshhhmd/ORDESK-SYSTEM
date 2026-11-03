<?php
// CLI harness: Add-to-existing import. Local DB only. Cleans up everything it creates.
// usage: php harness.php "<October xlsx>"
chdir(__DIR__ . '/../..');
require_once 'helpers/bootstrap.php';
require_once 'config/database.php';
require_once 'helpers/adjustment_report.php';
require_once 'helpers/adjustment_inventory_ledger.php';
foreach (['helpers/adjustment_inventory_controls.php','helpers/adjustment_import_runtime.php'] as $f) if (is_file($f)) require_once $f;
$src = $argv[1]; $fail = 0;
function ok($c, $m) { global $fail; echo ($c ? 'PASS ' : 'FAIL ') . $m . "\n"; if (!$c) $fail++; }
function q($sql) { global $conn; $r = mysqli_query($conn, $sql); if (!$r) die("SQL error: " . mysqli_error($conn) . "\n$sql\n"); return $r; }
function one($sql) { $r = mysqli_fetch_row(q($sql)); return $r ? $r[0] : null; }
ail_ensure_schema($conn);
if (one('SELECT COUNT(*) FROM audit_adjustment_records') != 0) die("Refusing: local audit_adjustment_records is not empty\n");

$rel = 'uploads/audit_adjustment_imports/HARNESS-' . bin2hex(random_bytes(3)) . '.xlsx';
@mkdir(dirname($rel), 0777, true); copy($src, $rel); $local = realpath($rel);
$batches = [];
function run($conn, $local, $rel, $append, &$batches) {
    $id = ail_create_async_import_batch($conn, 'harness.xlsx', $rel, $local, 1, 'harness@local', $append);
    $batches[] = $id;
    for ($i = 0; $i < 200; $i++) { $p = ail_process_async_preview_step($conn, $id); if (!empty($p['done'])) break; }
    return $id;
}
function commit($conn, $id) {
    ail_begin_async_commit($conn, $id, 1, 'harness@local');
    for ($i = 0; $i < 400; $i++) { $p = ail_process_async_commit_step($conn, $id, 1, 'harness@local'); if (!empty($p['done'])) return $p; }
    throw new Exception('commit did not finish');
}
try {
    // doc already in DB (seeded by another batch/manual): pick the first document in the file
    $z = new ZipArchive; $z->open($local);
    $seedNo = '00073754';
    q("INSERT INTO audit_adjustment_records (record_no, report_year, report_month, ref_no, source_batch_id) VALUES ('HARNESS-SEED', 2026, 10, '$seedNo', NULL)");
    $linesSeed = 0; // count lines of that document in the file via a no-skip preview
    // Scenario 0: replace mode must still be refused when records exist
    $b0 = run($conn, $local, $rel, false, $batches);
    $m0 = json_decode(ail_get_batch($conn, $b0)['source_metrics_json'], true);
    $total = intval($m0['records']);
    try { ail_begin_async_commit($conn, $b0, 1, 'h'); ok(false, 'replace mode refused with existing rows'); }
    catch (Exception $e) { ok(strpos($e->getMessage(), 'Clean-slate') !== false, 'replace mode still refused with existing rows'); }

    // Scenario 1: append onto existing data
    $b1 = run($conn, $local, $rel, true, $batches);
    $m1 = json_decode(ail_get_batch($conn, $b1)['source_metrics_json'], true);
    $skipped = intval($m1['append_skipped_rows']);
    ok(!empty($m1['append_mode']) && $skipped > 0 && intval($m1['records']) === $total - $skipped, "preview: total=$total new={$m1['records']} skipped=$skipped");
    commit($conn, $b1);
    $added = intval(one("SELECT COUNT(*) FROM audit_adjustment_records WHERE source_batch_id=$b1"));
    ok($added === $total - $skipped, "scenario1 committed $added rows (expected " . ($total - $skipped) . ')');
    ok(intval(one("SELECT COUNT(*) FROM audit_adjustment_records WHERE ref_no='$seedNo' AND source_batch_id=$b1")) === 0, 'skipped document not inserted again');
    ok(intval(one("SELECT COUNT(*) FROM audit_adjustment_records WHERE record_no='HARNESS-SEED'")) === 1, 'existing record untouched');
    ok(intval(one("SELECT COUNT(*) FROM audit_adjustment_records WHERE source_batch_id=$b1 AND ref_no<>''")) > 600 , 'multi-line documents kept (rows > distinct docs)');

    // Scenario 2: same file again -> nothing new
    $b2 = run($conn, $local, $rel, true, $batches);
    $m2 = json_decode(ail_get_batch($conn, $b2)['source_metrics_json'], true);
    ok(intval($m2['records']) === 0, 'rerun preview: 0 new rows');
    try { ail_begin_async_commit($conn, $b2, 1, 'h'); ok(false, 'rerun commit refused'); }
    catch (Exception $e) { ok(strpos($e->getMessage(), 'Nothing new') !== false, 'rerun commit refused: nothing new'); }

    // rollback of the add batch leaves the earlier data
    ail_rollback_import_batch($conn, $b1, 1, 'h');
    ok(intval(one('SELECT COUNT(*) FROM audit_adjustment_records')) === 1, 'rollback removes only the add batch');
} finally {
    q("DELETE FROM audit_adjustment_records WHERE record_no='HARNESS-SEED' OR source_batch_id IN (" . ($batches ? implode(',', $batches) : '0') . ")");
    if ($batches) { q("DELETE FROM audit_adjustment_import_rows WHERE batch_id IN (" . implode(',', $batches) . ")"); q("DELETE FROM audit_adjustment_import_batches WHERE id IN (" . implode(',', $batches) . ")"); }
    @unlink($local);
}
echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
