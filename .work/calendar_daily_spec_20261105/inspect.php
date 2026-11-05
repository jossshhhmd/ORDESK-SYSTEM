<?php
// Read-only workbook diagnosis: existing parser, no database/bootstrap/import commit.
require __DIR__ . '/../../helpers/audit_calendar.php';
$path = 'C:/Users/John Joshua/Downloads/#02_CALENDAR  (1).xlsx';
$zip = new ZipArchive();
if ($zip->open($path) !== true) throw new RuntimeException('Cannot read workbook');
$map = acal_xlsx_sheet_map($zip);
$shared = acal_xlsx_shared_strings($zip);
$summary = [];
$daily = [];
foreach ($map as $name => $part) {
    $rows = acal_xlsx_read_sheet($zip, $part, $shared);
    $summary[$name] = ['nonempty_rows' => count($rows), 'sample' => array_slice($rows, 0, 7, true)];
    if ($name === 'DAILY SCHEDULE') {
        foreach ($rows as $n => $cells) {
            $a = $cells['A'] ?? '';
            $daily[] = ['row' => $n, 'a' => $a, 'date' => is_numeric($a) ? acal_parse_dates($a)[0] : null, 'sample' => array_slice($cells, 1, 5, true)];
        }
    }
}
$zip->close();
$parsed = acal_parse_workbook($path, 2026);
$counts = [];
$nov = [];
foreach ($parsed['rows'] as $r) {
    $key = $r['inventory_date'] === null ? 'UNDATED' : substr($r['inventory_date'], 0, 7);
    $counts[$key] = ($counts[$key] ?? 0) + 1;
    if ($r['month_no'] === 11) $nov[] = $r;
}
ksort($counts);
$out = ['sha256' => hash_file('sha256', $path), 'sheets' => $summary, 'daily' => $daily, 'parsed' => [
    'format' => $parsed['format'], 'per_sheet' => $parsed['per_sheet'], 'rows' => count($parsed['rows']),
    'date_counts' => $counts, 'warnings' => $parsed['warnings'], 'november_rows' => count($nov), 'november_sample' => array_slice($nov, 0, 4)
]];
file_put_contents(__DIR__ . '/inspection.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo json_encode(['sha256' => $out['sha256'], 'sheet_names' => array_keys($map), 'daily' => $daily, 'parsed' => $out['parsed']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
