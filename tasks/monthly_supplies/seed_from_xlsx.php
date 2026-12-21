<?php
/* One-time seed of supply_allotments from "MONTHLY SUPPLIES REQUEST.xlsx" (sheet "DECEMBER 2026" = sheet13).
   Usage: php seed_from_xlsx.php [path.xlsx] [--apply]    (dry-run by default; local use only) */
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/admin_supplies.php';

$apply = in_array('--apply', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), function ($a) { return $a !== '--apply'; }));
$file = $args[0] ?? 'C:/Users/John Joshua/Downloads/MONTHLY SUPPLIES REQUEST.xlsx';
$sections = ['D' => 'Accounting', 'E' => 'Treasury', 'F' => 'Audit', 'G' => 'Billing & Collection', 'H' => 'Creatives', 'I' => 'Online', 'J' => 'Production', 'K' => 'Stock Management', 'L' => 'Stock Control', 'M' => 'HR', 'N' => 'MIS', 'O' => 'PMMD'];
$expected = [2, 2, 0, 5, 10, 5, 9, 19, 5, 10, 17, 0]; // SPEC L25, same order as $sections

$z = new ZipArchive;
if ($z->open($file) !== true) { fwrite(STDERR, "Cannot open $file\n"); exit(1); }
$ss = [];
foreach (simplexml_load_string($z->getFromName('xl/sharedStrings.xml'))->si as $si) {
    $t = ''; foreach ($si->xpath('.//*[local-name()="t"]') as $x) $t .= $x; $ss[] = $t;
}
$sheet = simplexml_load_string($z->getFromName('xl/worksheets/sheet13.xml'));

$rows = []; $category = '';
foreach ($sheet->sheetData->row as $row) {
    $cells = [];
    foreach ($row->c as $c) {
        $col = preg_replace('/\d+/', '', (string)$c['r']);
        $v = (string)$c->v;
        if ($v === '') continue;
        $cells[$col] = (string)$c['t'] === 's' ? $ss[(int)$v] : $v;
    }
    if (isset($cells['A']) && trim($cells['A']) !== '') $category = trim(preg_replace('/\s+/', ' ', $cells['A']));
    if ((int)$row['r'] < 3 || empty($cells['B'])) continue;
    $qty = [];
    foreach ($sections as $col => $label) {
        if (isset($cells[$col]) && preg_match('/^\s*(\d+(?:\.\d+)?)/', $cells[$col], $m) && (float)$m[1] > 0) {
            $qty[$label] = (float)$m[1];
            if (!is_numeric(trim($cells[$col]))) echo "Note: {$cells['B']} / $label cell \"" . trim($cells[$col]) . "\" read as {$m[1]}\n";
        }
    }
    if (!$qty) continue;
    $rows[] = ['category' => $category, 'item' => trim(preg_replace('/\s+/', ' ', $cells['B'])), 'uom' => trim($cells['C'] ?? ''), 'threshold' => is_numeric($cells['S'] ?? '') ? (float)$cells['S'] : 0.0, 'qty' => $qty];
}

$counts = array_fill_keys(array_values($sections), 0);
foreach ($rows as $r) foreach ($r['qty'] as $label => $q) $counts[$label]++;
$ok = array_values($counts) === $expected;
foreach ($counts as $label => $n) echo str_pad($label, 22) . $n . "\n";
if (!$ok) { fwrite(STDERR, "Counts differ from SPEC (" . implode(',', $expected) . "). Nothing written.\n"); exit(1); }

$catalog = [];
$res = mysqli_query($conn, "SELECT id, item_description FROM office_supply_items");
while ($res && ($r = mysqli_fetch_assoc($res))) $catalog[supply_normalize_master_name($r['item_description'])] = (int)$r['id'];
$missing = 0;
foreach ($rows as $r) if (!isset($catalog[supply_normalize_master_name($r['item'])])) { $missing++; echo "New item: {$r['item']} ({$r['uom']}, {$r['category']}, threshold {$r['threshold']})\n"; }
echo "Items to create: $missing\n";
if (!$apply) { echo "Dry run OK. Re-run with --apply to write.\n"; exit(0); }

supply_ensure_schema($conn);
mysqli_begin_transaction($conn);
try {
    $insItem = mysqli_prepare($conn, "INSERT INTO office_supply_items (item_code, category, item_description, uom, threshold_qty, on_hand_qty) VALUES (?,?,?,?,?,0)");
    $insAllot = mysqli_prepare($conn, "INSERT INTO supply_allotments (requester_type, requester_name, supply_item_id, qty_per_month, is_active) VALUES ('SECTION',?,?,?,1) ON DUPLICATE KEY UPDATE qty_per_month=VALUES(qty_per_month), is_active=1");
    foreach ($rows as $r) {
        $key = supply_normalize_master_name($r['item']);
        if (!isset($catalog[$key])) {
            $code = supply_generate_item_code($conn);
            $desc = strtoupper($r['item']);
            mysqli_stmt_bind_param($insItem, 'ssssd', $code, $r['category'], $desc, $r['uom'], $r['threshold']);
            if (!mysqli_stmt_execute($insItem)) throw new Exception('Item insert failed: ' . mysqli_error($conn));
            $catalog[$key] = (int)mysqli_insert_id($conn);
        }
        foreach ($r['qty'] as $label => $q) {
            $id = $catalog[$key];
            mysqli_stmt_bind_param($insAllot, 'sid', $label, $id, $q);
            if (!mysqli_stmt_execute($insAllot)) throw new Exception('Allotment insert failed: ' . mysqli_error($conn));
        }
    }
    mysqli_commit($conn);
    supply_sync_master_lists($conn);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$n = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM supply_allotments"))[0];
echo "Applied. supply_allotments rows: $n\n";
