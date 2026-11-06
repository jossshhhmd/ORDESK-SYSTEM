<?php
// Read-only diagnosis; never call import/schema/setup paths.
date_default_timezone_set('Asia/Manila');
require dirname(__DIR__, 2) . '/helpers/audit_calendar.php';
require dirname(__DIR__, 2) . '/helpers/charges_entry_catalog.php';
require dirname(__DIR__, 2) . '/helpers/audit_branch_catalog.php';
$path = 'C:/Users/John Joshua/Downloads/#02_CALENDAR  (1) (1).xlsx';
$today = '2026-11-06';
$before = hash_file('sha256', $path);
$zip = new ZipArchive();
if ($zip->open($path) !== true) throw new RuntimeException('Workbook unavailable');
$map = acal_xlsx_sheet_map($zip);
$shared = acal_xlsx_shared_strings($zip);
$sheets = [];
$branchRaw = [];
foreach ($map as $name => $part) {
    $raw = acal_xlsx_read_sheet($zip, $part, $shared);
    $xml = simplexml_load_string($zip->getFromName($part));
    $formulas = [];
    foreach ($xml->sheetData->row as $xr) foreach ($xr->c as $cell) {
        if (isset($cell->f)) $formulas[] = ['cell' => (string) $cell['r'], 'formula' => (string) $cell->f, 'cached' => (string) $cell->v];
    }
    $sheets[$name] = ['nonempty_rows' => count($raw), 'formulas' => $formulas];
    if (stripos($name, 'BRANCH') !== false || stripos($name, 'QTR') !== false) {
        $sheets[$name]['header_sample'] = array_slice($raw, 0, 2, true);
    }
    if ($name === 'BRANCH INVENTORY SCHEDULE') $branchRaw = $raw;
}
$zip->close();
$parsed = acal_parse_workbook($path, 2026);
$catalog = acd_entry_catalog()['branches'];
$companies = [];
foreach ($catalog as $branch => $entry) {
    $key = $entry['group'] . ' | ' . $entry['company'];
    $companies[$key][] = $branch;
}
ksort($companies);
$keep = array_flip(['id','schedule_year','sheet','source_sheet','excel_row','month_no','quarter_no','area','branch_code','company','outlet_type','inventory_date','inventory_end_date','inventory_text','inventory_type','closed_report_date','closed_text','branch_status','report_submitted_at','status','closed_late','inactive','batch_id','source']);
$out = ['workbook' => ['path' => $path, 'sha256' => $before, 'sheets' => $sheets, 'parse' => array_diff_key($parsed, ['rows' => true]), 'rows' => array_map(fn($r) => array_intersect_key($r, $keep), $parsed['rows'])], 'catalog' => $catalog, 'catalog_company_groups' => $companies, 'cutoff' => $today];
$out['workbook']['raw_branch_rows'] = [];
foreach ($branchRaw as $number => $row) {
    // Preserve source cells except staff names and free-text remarks.
    $out['workbook']['raw_branch_rows'][$number] = array_intersect_key($row, array_flip(['A','B','C','D','E','F','G','H','I','L']));
}
file_put_contents(__DIR__ . '/reconciliation-input.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo json_encode(['workbook_rows' => count($parsed['rows']), 'sheets' => array_map(fn($s) => ['nonempty_rows' => $s['nonempty_rows'], 'formulas' => count($s['formulas'])], $sheets), 'company_groups' => $companies, 'warnings' => $parsed['warnings']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;

require dirname(__DIR__, 2) . '/config/database.php';
if (!preg_match('/localhost|127\.0\.0\.1|::1/i', mysqli_get_host_info($conn))) throw new RuntimeException('Configured DB is not confirmed local; comparison stopped');
if (!mysqli_begin_transaction($conn, MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) throw new RuntimeException('Cannot open read-only snapshot');
try {
    $out['system_branch_catalog'] = abc_load_branch_catalog($conn);
    $rows = acal_load_rows($conn, 2026, $today);
    $out['system'] = ['scope' => 'local configured DB; all 2026 inventory rows; not hosting', 'due_days' => acal_report_due_days($conn), 'row_count' => count($rows), 'rows' => array_map(fn($r) => array_intersect_key($r, $keep), $rows), 'current_kpis_all_active' => acal_kpis(array_values(array_filter($rows, fn($r) => empty($r['inactive']))), $today)];
    $out['system']['read_only_transaction'] = true;
} finally {
    mysqli_rollback($conn);
    mysqli_close($conn);
}
if (hash_file('sha256', $path) !== $before) throw new RuntimeException('Workbook changed during diagnosis');
file_put_contents(__DIR__ . '/reconciliation-input.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo json_encode(['system_rows' => $out['system']['row_count'], 'system_current_kpis_active' => $out['system']['current_kpis_all_active'], 'read_only_transaction' => true, 'workbook_unchanged' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
