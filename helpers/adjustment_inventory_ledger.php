<?php
/* PATCH V2 458: Year/month/Type quantity reconciliation; retains V2.456 import reliability. */
require_once __DIR__ . '/adjustment_import_runtime.php';
require_once __DIR__ . '/adjustment_inventory_controls.php';
/* PATCH V2 445: Cached record-type metadata for large Adjustment datasets. */
/* PATCH V2 439: Header-based Audit Inventory workbook detection for renamed yearly sheets. */
/* PATCH V2 437: Resumable chunked Inventory import engine. */
/*
 * PATCH V2 435: Inventory Adjustment / Inventory Worksheet workbook importer.
 * Supports the Sept. 30, 2026 CAT1 workbook layout without staging 1M+ JSON rows.
 */

if (!function_exists('ail_column_exists')) {
    function ail_column_exists($conn, $table, $column)
    {
        $table = mysqli_real_escape_string($conn, (string) $table);
        $column = mysqli_real_escape_string($conn, (string) $column);

        $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        $exists = $result && mysqli_num_rows($result) > 0;

        if ($result) {
            mysqli_free_result($result);
        }

        return $exists;
    }
}

if (!function_exists('ail_index_exists')) {
    function ail_index_exists($conn, $table, $index)
    {
        $table = mysqli_real_escape_string($conn, (string) $table);
        $index = mysqli_real_escape_string($conn, (string) $index);

        $result = mysqli_query($conn, "SHOW INDEX FROM `{$table}` WHERE Key_name='{$index}'");
        $exists = $result && mysqli_num_rows($result) > 0;

        if ($result) {
            mysqli_free_result($result);
        }

        return $exists;
    }
}

if (!function_exists('ail_ensure_schema')) {
    function ail_ensure_schema($conn)
    {
        if (!arm_table_exists($conn, 'audit_adjustment_records')) {
            return;
        }

        $columns = [
            'source_record_type_raw' => "VARCHAR(80) NULL AFTER quality_message",
            'source_record_type' => "VARCHAR(80) NULL AFTER source_record_type_raw",
            'source_no' => "VARCHAR(80) NULL AFTER source_record_type",
            'document_number' => "VARCHAR(120) NULL AFTER source_no",
            'item_code' => "VARCHAR(120) NULL AFTER document_number",
            'category_1' => "VARCHAR(120) NULL AFTER item_code",
            'memo' => "TEXT NULL AFTER category_1",
        ];

        foreach ($columns as $name => $ddl) {
            if (ail_column_exists($conn, 'audit_adjustment_records', $name)) {
                continue;
            }

            $sql = "ALTER TABLE audit_adjustment_records ADD COLUMN `{$name}` {$ddl}";

            if (!mysqli_query($conn, $sql)) {
                throw new Exception(
                    'Unable to add Adjustment inventory field ' . $name . ': ' . mysqli_error($conn)
                );
            }
        }

        $indexes = [
            'idx_ail_record_type' => '(`source_record_type`,`report_year`,`report_month`)',
            'idx_ail_document' => '(`document_number`)',
            'idx_ail_item' => '(`item_code`)',
            'idx_ail_category' => '(`category_1`)',
            'idx_ail_posted' => '(`adjustment_posted_date`,`id`)',
        ];

        foreach ($indexes as $name => $expression) {
            if (ail_index_exists($conn, 'audit_adjustment_records', $name)) {
                continue;
            }

            @mysqli_query(
                $conn,
                "ALTER TABLE audit_adjustment_records ADD INDEX `{$name}` {$expression}"
            );
        }
    }
}

if (!function_exists('ail_inventory_company')) {
    function ail_inventory_company($subsidiary, $location)
    {
        $locationCanonical = arm_canon($location);
        $subsidiaryCanonical = arm_canon($subsidiary);

        $isOcampos = in_array($locationCanonical, arm_ocampos_locations(), true)
            || $locationCanonical === 'OFJI'
            || strpos($locationCanonical, 'OFJI ') === 0
            || strpos($subsidiaryCanonical, 'OCAMPO') !== false;

        if ($isOcampos) {
            return 'OCAMPOS';
        }

        return ($locationCanonical !== '' || $subsidiaryCanonical !== '') ? 'SW' : '';
    }
}

if (!function_exists('ail_normalize_adjustment_reason')) {
    function ail_normalize_adjustment_reason($raw)
    {
        $value = arm_canon($raw);

        $aliases = [
            'AF-PLUS' => 'AF - PLUS',
            'AF PLUS' => 'AF - PLUS',
            'AF-MINUS' => 'AF - MINUS',
            'AF MINUS' => 'AF - MINUS',
            'CONS IN' => 'CONS - IN',
            'CONS OUT' => 'CONS - OUT',
            'DISC IN' => 'DISC - IN',
            'DISC OUT' => 'DISC - OUT',
            'RM IN' => 'RM - IN',
            'RM OUT' => 'RM - OUT',
            'CC IN' => 'CC-IN',
            'CC OUT' => 'CC-OUT',
        ];

        return $aliases[$value] ?? $value;
    }
}

if (!function_exists('ail_save_import_upload')) {
    function ail_save_import_upload($field = 'import_file')
    {
        if (empty($_FILES[$field]) || empty($_FILES[$field]['name'])) {
            throw new Exception('Select the Adjustment Report XLSX file.');
        }

        $file = $_FILES[$field];
        $maxBytes = 100 * 1024 * 1024;

        $info = ordesk_validate_uploaded_file(
            $file['tmp_name'],
            $file['name'],
            $file['size'],
            $file['error'],
            'Adjustment Report Excel file',
            $maxBytes
        );

        if (!$info || strtolower($info['extension']) !== 'xlsx') {
            throw new Exception('Only XLSX files are supported.');
        }

        $directory = __DIR__ . '/../uploads/audit_adjustment_imports';
        ordesk_ensure_upload_dir($directory);

        $safeName = 'ADJUSTMENT-'
            . date('YmdHis')
            . '-'
            . bin2hex(random_bytes(4))
            . '.xlsx';

        $target = $directory . '/' . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            throw new Exception('Unable to save the Excel file.');
        }

        return [
            $info['original_name'],
            'uploads/audit_adjustment_imports/' . $safeName,
            $target,
        ];
    }
}

if (!function_exists('ail_inventory_header_key')) {
    function ail_inventory_header_key($value)
    {
        $header = arm_header_key($value);

        $aliases = [
            'MEMO (MAIN)' => 'MEMO',
            'MEMO MAIN' => 'MEMO',
            'CATEGORY 1' => 'CATEGORY 1 - CATEGORY TYPE',
            'CATEGORY 1 - CATEGORY' => 'CATEGORY 1 - CATEGORY TYPE',
            'SUBSIDIARY' => 'SUBSIDIARY (NO HIERARCHY)',
        ];

        return $aliases[$header] ?? $header;
    }
}

if (!function_exists('ail_inventory_required_headers')) {
    function ail_inventory_required_headers()
    {
        return [
            'SUBSIDIARY (NO HIERARCHY)',
            'LOCATION',
            'DATE',
            'TYPE',
            'NO.',
            'DOCUMENT NUMBER',
            'ADJUSTMENT REASON',
            'ITEM',
            'QUANTITY',
            'ALLIANCE REFERENCE CODE',
            'MEMO',
            'CATEGORY 1 - CATEGORY TYPE',
        ];
    }
}

if (!function_exists('ail_inventory_sheet_years_from_name')) {
    function ail_inventory_sheet_years_from_name($sheetName)
    {
        $name = arm_canon($sheetName);

        if (preg_match('/^(20\\d{2})-(20\\d{2})$/', $name, $match)) {
            $start = intval($match[1]);
            $end = intval($match[2]);

            if ($start >= 2000 && $end <= 2100 && $end >= $start && ($end - $start) <= 10) {
                return range($start, $end);
            }
        }

        preg_match_all('/20\\d{2}/', $name, $matches);
        $years = array_values(array_unique(array_map('intval', $matches[0] ?? [])));

        return array_values(
            array_filter(
                $years,
                function ($year) {
                    return $year >= 2000 && $year <= 2100;
                }
            )
        );
    }
}

if (!function_exists('ail_inventory_sheet_has_headers')) {
    function ail_inventory_sheet_has_headers($xlsxPath, $innerPath, $shared)
    {
        if (!class_exists('XMLReader')) {
            return false;
        }

        $requiredHeaders = ail_inventory_required_headers();
        $options = LIBXML_NONET;

        if (defined('LIBXML_COMPACT')) {
            $options |= LIBXML_COMPACT;
        }

        if (defined('LIBXML_PARSEHUGE')) {
            $options |= LIBXML_PARSEHUGE;
        }

        $reader = new XMLReader();
        $uri = arm_xlsx_zip_uri($xlsxPath, $innerPath);

        if (!$reader->open($uri, null, $options)) {
            return false;
        }

        $rowsScanned = 0;
        $fallbackRowNumber = 0;

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $fallbackRowNumber++;
                $fragment = $reader->readOuterXML();

                if ($fragment === '') {
                    continue;
                }

                $parsed = arm_xlsx_parse_row_fragment(
                    $fragment,
                    $shared,
                    $fallbackRowNumber
                );

                unset($fragment);

                if (!$parsed) {
                    continue;
                }

                $rowsScanned++;
                $values = [];

                foreach ($parsed['cells'] as $cell) {
                    $values[] = ail_inventory_header_key($cell['value']);
                }

                $score = 0;

                foreach ($requiredHeaders as $requiredHeader) {
                    if (in_array($requiredHeader, $values, true)) {
                        $score++;
                    }
                }

                $hasCoreHeaders = $score >= 9
                    && in_array('DATE', $values, true)
                    && in_array('TYPE', $values, true)
                    && in_array('ITEM', $values, true)
                    && in_array('QUANTITY', $values, true)
                    && in_array('DOCUMENT NUMBER', $values, true);

                if ($hasCoreHeaders) {
                    return true;
                }

                if ($rowsScanned >= 10) {
                    return false;
                }
            }
        } finally {
            $reader->close();
        }

        return false;
    }
}

if (!function_exists('ail_inventory_sources')) {
    function ail_inventory_sources($local)
    {
        if (!class_exists('ZipArchive')) {
            return [];
        }

        $zip = new ZipArchive();

        if ($zip->open($local) !== true) {
            return [];
        }

        try {
            $sheetMap = arm_xlsx_sheet_map($zip);
            $shared = arm_xlsx_shared_strings($zip);
        } finally {
            $zip->close();
        }

        $sources = [];

        foreach ($sheetMap as $sheet) {
            $innerPath = (string) ($sheet['path'] ?? '');

            if ($innerPath === '') {
                continue;
            }

            if (!ail_inventory_sheet_has_headers($local, $innerPath, $shared)) {
                continue;
            }

            $years = ail_inventory_sheet_years_from_name($sheet['name'] ?? '');

            $sheet['profile'] = 'INVENTORY_LEDGER';
            $sheet['source_year'] = count($years) === 1 ? intval($years[0]) : 0;
            $sheet['source_years'] = $years;
            $sources[] = $sheet;
        }

        return $sources;
    }
}

if (!function_exists('ail_is_inventory_workbook')) {
    function ail_is_inventory_workbook($local)
    {
        return count(ail_inventory_sources($local)) >= 1;
    }
}

if (!function_exists('ail_xlsx_stream_sheet')) {
    function ail_xlsx_stream_sheet($xlsxPath, $innerPath, $shared)
    {
        if (!class_exists('XMLReader')) {
            throw new Exception('Large Inventory workbook import requires PHP XMLReader.');
        }

        $requiredHeaders = [
            'SUBSIDIARY (NO HIERARCHY)',
            'LOCATION',
            'DATE',
            'TYPE',
            'NO.',
            'DOCUMENT NUMBER',
            'ADJUSTMENT REASON',
            'ITEM',
            'QUANTITY',
            'ALLIANCE REFERENCE CODE',
            'MEMO',
            'CATEGORY 1 - CATEGORY TYPE',
        ];

        $options = LIBXML_NONET;

        if (defined('LIBXML_COMPACT')) {
            $options |= LIBXML_COMPACT;
        }

        if (defined('LIBXML_PARSEHUGE')) {
            $options |= LIBXML_PARSEHUGE;
        }

        $reader = new XMLReader();
        $uri = arm_xlsx_zip_uri($xlsxPath, $innerPath);

        if (!$reader->open($uri, null, $options)) {
            throw new Exception('Unable to stream Inventory worksheet ' . $innerPath . '.');
        }

        $headers = null;
        $headerScanCount = 0;
        $fallbackRowNumber = 0;

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $fallbackRowNumber++;
                $fragment = $reader->readOuterXML();

                if ($fragment === '') {
                    continue;
                }

                $parsed = arm_xlsx_parse_row_fragment(
                    $fragment,
                    $shared,
                    $fallbackRowNumber
                );

                unset($fragment);

                if (!$parsed) {
                    continue;
                }

                if ($headers === null) {
                    $headerScanCount++;
                    $values = [];

                    foreach ($parsed['cells'] as $cell) {
                        $values[] = ail_inventory_header_key($cell['value']);
                    }

                    $score = 0;

                    foreach ($requiredHeaders as $requiredHeader) {
                        if (in_array($requiredHeader, $values, true)) {
                            $score++;
                        }
                    }

                    $hasCoreHeaders = $score >= 9
                        && in_array('TYPE', $values, true)
                        && in_array('ITEM', $values, true)
                        && in_array('QUANTITY', $values, true);

                    if ($hasCoreHeaders) {
                        $headers = [];

                        foreach ($parsed['cells'] as $column => $cell) {
                            $header = ail_inventory_header_key($cell['value']);

                            if ($header !== '') {
                                $headers[$column] = $header;
                            }
                        }

                        continue;
                    }

                    if ($headerScanCount >= 10) {
                        throw new Exception(
                            'Unable to find the Inventory Adjustment headers in ' . $innerPath . '.'
                        );
                    }

                    continue;
                }

                $data = [];
                $meta = [];

                foreach ($headers as $column => $header) {
                    $cell = $parsed['cells'][$column] ?? [
                        'value' => '',
                        'kind' => 'BLANK',
                        'formula' => '',
                    ];

                    $data[$header] = $cell['value'];
                    $meta[$header] = [
                        'kind' => $cell['kind'],
                        'formula' => $cell['formula'],
                    ];
                }

                yield [
                    'row_no' => $parsed['row_no'],
                    'data' => $data,
                    'meta' => $meta,
                ];
            }
        } finally {
            $reader->close();
        }

        if ($headers === null) {
            throw new Exception('Unable to find the Inventory Adjustment headers in ' . $innerPath . '.');
        }
    }
}

if (!function_exists('ail_payload_from_row')) {
    function ail_payload_from_row($row)
    {
        $data = $row['data'];
        $meta = $row['meta'];
        $warnings = [];
        $errors = [];

        $get = function ($key) use ($data) {
            return trim((string) ($data[$key] ?? ''));
        };

        $kind = function ($key) use ($meta) {
            return strtoupper((string) ($meta[$key]['kind'] ?? 'BLANK'));
        };

        $dateRaw = $get('DATE');
        $date = arm_parse_date($dateRaw, $kind('DATE'));

        if (!$date) {
            $errors[] = 'Invalid or missing Date.';
        }

        $year = $date ? intval(substr($date, 0, 4)) : 0;
        $month = $date ? intval(substr($date, 5, 2)) : 0;

        $subsidiary = $get('SUBSIDIARY (NO HIERARCHY)');
        $locationRaw = $get('LOCATION');
        $location = arm_canon($locationRaw);
        $company = ail_inventory_company($subsidiary, $locationRaw);

        $typeRaw = $get('TYPE');
        $sourceRecordType = arm_canon($typeRaw);

        // V2.593: Inventory Worksheet (IW) rows are opening-balance loads with no Alliance
        // Reference Code. They are not imported, so they no longer appear as UNMAPPED.
        if ($sourceRecordType === 'INVENTORY WORKSHEET' && !(defined('ORDESK_IMPORT_INVENTORY_WORKSHEET') && ORDESK_IMPORT_INVENTORY_WORKSHEET)) {
            return [null, [], ['INVENTORY WORKSHEET SKIPPED']];
        }

        if ($sourceRecordType === '') {
            $errors[] = 'Missing Type.';
        } elseif (!in_array(
            $sourceRecordType,
            ['INVENTORY ADJUSTMENT', 'INVENTORY WORKSHEET'],
            true
        )) {
            $warnings[] = 'Unrecognized inventory source Type was preserved.';
        }

        $sourceNoRaw = $get('NO.');
        $sourceNo = arm_identifier($sourceNoRaw);
        $documentNumber = arm_identifier($get('DOCUMENT NUMBER'));

        $reasonRaw = $get('ADJUSTMENT REASON');
        $reason = ail_normalize_adjustment_reason($reasonRaw);

        $itemRaw = $get('ITEM');
        $item = arm_identifier($itemRaw);

        $quantityRaw = $get('QUANTITY');
        $quantity = arm_numeric_value($quantityRaw, $kind('QUANTITY'));

        if ($quantityRaw !== '' && $quantity === null) {
            $warnings[] = 'Quantity is not a numeric Excel cell and is excluded from quantity totals.';
        }

        $allianceRaw = $get('ALLIANCE REFERENCE CODE');
        $alliance = arm_identifier($allianceRaw);
        $memo = $get('MEMO');
        $category = arm_canon($get('CATEGORY 1 - CATEGORY TYPE'));

        $signal = 0;
        $signalValues = [
            $dateRaw,
            $subsidiary,
            $locationRaw,
            $typeRaw,
            $sourceNoRaw,
            $documentNumber,
            $reasonRaw,
            $itemRaw,
            $quantityRaw,
            $allianceRaw,
            $memo,
            $category,
        ];

        foreach ($signalValues as $value) {
            if (trim((string) $value) !== '') {
                $signal++;
            }
        }

        if ($signal < 2) {
            return [null, [], ['PLACEHOLDER']];
        }

        if ($item === '' && $memo === '') {
            $warnings[] = 'Item is blank.';
        }

        if ($quantityRaw === '') {
            $warnings[] = 'Quantity is blank.';
        }

        $quality = $errors ? 'ERROR' : ($warnings ? 'WARNING' : 'VALID');

        $payload = [
            'report_year' => $year,
            'report_month' => $month,
            'adjustment_created_date' => $date,
            'adjustment_posted_date' => $date,
            'findings_of_raw' => '',
            'findings_of' => '',
            'area_section_raw' => '',
            'area_section' => '',
            'company_raw' => $subsidiary,
            'company' => $company,
            'transacting_location_raw' => $locationRaw,
            'transacting_location' => $location,
            'warehouse_raw' => '',
            'warehouse' => '',
            'adjustment_reason_raw' => $reasonRaw,
            'adjustment_reason' => $reason,
            'adjustment_type_raw' => $reasonRaw,
            'adjustment_type' => $reason,
            'ref_code_raw' => $allianceRaw,
            'ref_code' => $alliance,
            'ref_no_raw' => $sourceNoRaw,
            'ref_no' => $sourceNo,
            'sku_count_raw' => $item !== '' ? '1' : '',
            'sku_count' => $item !== '' ? 1.0 : null,
            'sku_count_kind' => $item !== '' ? 'NUMERIC' : 'BLANK',
            'item_qty_raw' => $quantityRaw,
            'item_qty' => $quantity,
            'item_qty_kind' => $kind('QUANTITY'),
            'total_amount_raw' => '',
            'total_amount' => null,
            'amount_kind' => 'BLANK',
            'remarks' => $memo,
            'record_status' => 'POSTED',
            'data_quality_status' => $quality,
            'quality_message' => implode(' ', array_merge($errors, $warnings)),
            'source_record_type_raw' => $typeRaw,
            'source_record_type' => $sourceRecordType,
            'source_no' => $sourceNo,
            'document_number' => $documentNumber,
            'item_code' => $item,
            'category_1' => $category,
            'memo' => $memo,
            'source_row' => intval($row['row_no']),
        ];

        return [$payload, $errors, $warnings];
    }
}

if (!function_exists('ail_payload_hash')) {
    function ail_payload_hash($payload)
    {
        $keys = [
            'report_year',
            'report_month',
            'adjustment_posted_date',
            'company',
            'transacting_location',
            'source_record_type',
            'source_no',
            'document_number',
            'adjustment_reason',
            'item_code',
            'item_qty_raw',
            'ref_code',
            'category_1',
            'memo',
        ];

        $values = [];

        foreach ($keys as $key) {
            $values[] = (string) ($payload[$key] ?? '');
        }

        return hash('sha256', implode('|', $values));
    }
}

if (!function_exists('ail_import_identity')) {
    function ail_import_identity($payload, $sheet, $row)
    {
        return hash(
            'sha256',
            arm_canon($sheet) . '|' . intval($row) . '|' . ail_payload_hash($payload)
        );
    }
}

if (!function_exists('ail_create_import_preview')) {
    function ail_create_import_preview($conn, $original, $stored, $local, $userId, $userEmail)
    {
        arm_import_runtime_guard();

        $sources = ail_inventory_sources($local);

        if (!$sources) {
            throw new Exception(
                'The uploaded workbook is not the supported Inventory Adjustment / Inventory Worksheet format.'
            );
        }

        $zip = new ZipArchive();

        if ($zip->open($local) !== true) {
            throw new Exception('Unable to open the workbook.');
        }

        $shared = arm_xlsx_shared_strings($zip);
        $zip->close();

        $sheetNames = array_map(
            function ($sheet) {
                return $sheet['name'];
            },
            $sources
        );

        $selectedSheetLabel = 'INVENTORY LEDGER: ' . implode(' + ', $sheetNames);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_adjustment_import_batches
                (original_file_name, stored_file_path, selected_sheet, source_year, status, uploaded_by, uploaded_by_email)
             VALUES (?, ?, ?, 0, 'PROCESSING', ?, ?)"
        );

        if (!$stmt) {
            throw new Exception('Unable to create Inventory import batch.');
        }

        mysqli_stmt_bind_param(
            $stmt,
            'sssis',
            $original,
            $stored,
            $selectedSheetLabel,
            $userId,
            $userEmail
        );

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new Exception('Unable to create Inventory import batch.');
        }

        $batchId = intval(mysqli_insert_id($conn));
        mysqli_stmt_close($stmt);

        $metrics = arm_metrics_init();
        $metrics['import_mode'] = 'INVENTORY_LEDGER_V1';
        $metrics['types'] = [];
        $metrics['sheets'] = [];

        $placeholderCount = 0;
        $samples = [];
        $sampleCount = 0;

        try {
            foreach ($sources as $sourceSheet) {
                $sheetRecordCount = 0;
                $sheetPlaceholderCount = 0;
                $sheetTypes = [];
                $sheetYears = [];
                $sheetWarningCount = 0;
                $sheetErrorCount = 0;

                foreach (
                    ail_xlsx_stream_sheet($local, $sourceSheet['path'], $shared) as $row
                ) {
                    [$payload, $errors, $warnings] = ail_payload_from_row($row);

                    if ($payload === null) {
                        $placeholderCount++;
                        $sheetPlaceholderCount++;
                        continue;
                    }

                    $sheetRecordCount++;
                    arm_metrics_add($metrics, $payload);

                    $recordType = (string) ($payload['source_record_type'] ?? 'UNMAPPED');
                    $recordYear = intval($payload['report_year'] ?? 0);

                    $metrics['types'][$recordType] = intval($metrics['types'][$recordType] ?? 0) + 1;
                    $sheetTypes[$recordType] = intval($sheetTypes[$recordType] ?? 0) + 1;
                    $sheetYears[$recordYear] = intval($sheetYears[$recordYear] ?? 0) + 1;

                    if ($errors) {
                        $sheetErrorCount++;
                    } elseif ($warnings) {
                        $sheetWarningCount++;
                    }

                    $shouldStageSample = $sampleCount < 200
                        && ($sheetRecordCount <= 25 || $errors || $warnings);

                    if ($shouldStageSample) {
                        $sampleCount++;

                        $samples[] = [
                            'source_sheet' => $sourceSheet['name'],
                            'source_row' => intval($row['row_no']),
                            'payload_json' => json_encode(
                                $payload,
                                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                            ),
                            'identity' => ail_import_identity(
                                $payload,
                                $sourceSheet['name'],
                                $row['row_no']
                            ),
                            'hash' => ail_payload_hash($payload),
                            'action' => 'PREVIEW_ONLY',
                            'existing_id' => 0,
                            'validation' => $errors ? 'ERROR' : ($warnings ? 'WARNING' : 'VALID'),
                            'message' => implode(' ', array_merge($errors, $warnings)),
                            'previous' => null,
                        ];

                        if (count($samples) >= 100) {
                            arm_stage_import_rows($conn, $batchId, $samples);
                        }
                    }

                    if (($sheetRecordCount % 10000) === 0) {
                        arm_import_runtime_guard();
                    }
                }

                arm_stage_import_rows($conn, $batchId, $samples);

                $metrics['sheets'][$sourceSheet['name']] = [
                    'records' => $sheetRecordCount,
                    'placeholders' => $sheetPlaceholderCount,
                    'types' => $sheetTypes,
                    'years' => $sheetYears,
                    'warnings' => $sheetWarningCount,
                    'errors' => $sheetErrorCount,
                ];

                if ($sheetRecordCount < 1) {
                    throw new Exception(
                        'Zero inventory transactions were parsed from ' . $sourceSheet['name'] . '.'
                    );
                }
            }

            $metrics['placeholders'] = $placeholderCount;
            $previewMetrics = $metrics;

            $sourceMetricsSql = arm_q(
                $conn,
                json_encode($metrics, JSON_UNESCAPED_SLASHES)
            );

            $previewMetricsSql = arm_q(
                $conn,
                json_encode($previewMetrics, JSON_UNESCAPED_SLASHES)
            );

            $sql = "UPDATE audit_adjustment_import_batches
                    SET status='PREVIEW',
                        source_metrics_json={$sourceMetricsSql},
                        preview_metrics_json={$previewMetricsSql}
                    WHERE id={$batchId}";

            if (!mysqli_query($conn, $sql)) {
                throw new Exception('Unable to finalize Inventory workbook preview.');
            }

            return $batchId;
        } catch (Throwable $e) {
            mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_import_rows WHERE batch_id={$batchId}"
            );

            mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_import_batches WHERE id={$batchId}"
            );

            throw $e;
        }
    }
}

if (!function_exists('ail_is_inventory_batch_row')) {
    function ail_is_inventory_batch_row($batch)
    {
        if (!$batch) {
            return false;
        }

        $metrics = json_decode(
            (string) ($batch['source_metrics_json'] ?? ''),
            true
        );

        $mode = is_array($metrics)
            ? (string) ($metrics['import_mode'] ?? '')
            : '';

        if (in_array(
            $mode,
            ['INVENTORY_LEDGER_V1', 'INVENTORY_LEDGER_ASYNC_V2'],
            true
        )) {
            return true;
        }

        // V2_436 may have timed out after creating the batch but before writing
        // source metrics. The selected-sheet label is already specific enough to
        // identify that unfinished Inventory Ledger batch for safe recovery.
        $selectedSheet = arm_canon($batch['selected_sheet'] ?? '');
        $status = arm_canon($batch['status'] ?? '');

        return $status === 'PROCESSING'
            && strpos($selectedSheet, 'INVENTORY LEDGER:') === 0;
    }
}

if (!function_exists('ail_get_batch')) {
    function ail_get_batch($conn, $id)
    {
        $id = intval($id);
        $rows = arm_rows(
            $conn,
            "SELECT * FROM audit_adjustment_import_batches WHERE id={$id} LIMIT 1"
        );

        return $rows[0] ?? null;
    }
}

if (!function_exists('ail_record_columns')) {
    function ail_record_columns()
    {
        return [
            'record_no',
            'report_year',
            'report_month',
            'adjustment_created_date',
            'adjustment_posted_date',
            'findings_of_raw',
            'findings_of',
            'area_section_raw',
            'area_section',
            'company_raw',
            'company',
            'transacting_location_raw',
            'transacting_location',
            'warehouse_raw',
            'warehouse',
            'adjustment_reason_raw',
            'adjustment_reason',
            'adjustment_type_raw',
            'adjustment_type',
            'ref_code_raw',
            'ref_code',
            'ref_no_raw',
            'ref_no',
            'sku_count_raw',
            'sku_count',
            'sku_count_kind',
            'item_qty_raw',
            'item_qty',
            'item_qty_kind',
            'total_amount_raw',
            'total_amount',
            'amount_kind',
            'remarks',
            'record_status',
            'data_quality_status',
            'quality_message',
            'source_record_type_raw',
            'source_record_type',
            'source_no',
            'document_number',
            'item_code',
            'category_1',
            'memo',
            'source_type',
            'source_file',
            'source_sheet',
            'source_row',
            'source_batch_id',
            'import_identity',
            'import_hash',
            'created_by',
            'created_by_email',
            'updated_by',
            'updated_by_email',
        ];
    }
}

if (!function_exists('ail_record_tuple')) {
    function ail_record_tuple($conn, $payload, $batch, $sheet, $row, $userId, $userEmail)
    {
        $recordNo = 'ADJ-INV-'
            . intval($batch['id'])
            . '-'
            . strtoupper(substr(sha1((string) $sheet), 0, 5))
            . '-'
            . intval($row);

        $values = array_merge(
            $payload,
            [
                'record_no' => $recordNo,
                'source_type' => 'EXCEL_IMPORT',
                'source_file' => $batch['original_file_name'],
                'source_sheet' => $sheet,
                'source_row' => intval($row),
                'source_batch_id' => intval($batch['id']),
                'import_identity' => ail_import_identity($payload, $sheet, $row),
                'import_hash' => ail_payload_hash($payload),
                'created_by' => $userId,
                'created_by_email' => $userEmail,
                'updated_by' => $userId,
                'updated_by_email' => $userEmail,
            ]
        );

        $parts = [];
        $integerColumns = [
            'report_year',
            'report_month',
            'source_row',
            'source_batch_id',
            'created_by',
            'updated_by',
        ];
        $numericColumns = ['sku_count', 'item_qty', 'total_amount'];

        foreach (ail_record_columns() as $column) {
            $value = $values[$column] ?? null;

            if ($value === null) {
                $parts[] = 'NULL';
                continue;
            }

            if (in_array($column, $integerColumns, true)) {
                $parts[] = intval($value);
                continue;
            }

            if (in_array($column, $numericColumns, true)) {
                $parts[] = is_numeric($value)
                    ? sprintf('%.6F', (float) $value)
                    : 'NULL';
                continue;
            }

            $parts[] = arm_q($conn, $value);
        }

        return '(' . implode(',', $parts) . ')';
    }
}

if (!function_exists('ail_flush_bulk_records')) {
    function ail_flush_bulk_records($conn, &$tuples)
    {
        if (!$tuples) {
            return;
        }

        $columns = ail_record_columns();
        $sql = 'INSERT INTO audit_adjustment_records (`'
            . implode('`,`', $columns)
            . '`) VALUES '
            . implode(',', $tuples);

        if (!mysqli_query($conn, $sql)) {
            throw new Exception(
                'Unable to bulk import Inventory records: ' . mysqli_error($conn)
            );
        }

        $tuples = [];
    }
}

if (!function_exists('ail_metrics_from_batch_records')) {
    function ail_metrics_from_batch_records($conn, $batchId)
    {
        $batchId = intval($batchId);
        $metrics = arm_metrics_init();

        $sql = "SELECT
                    report_year,
                    report_month,
                    COUNT(*) records,
                    SUM(CASE WHEN total_amount IS NOT NULL THEN 1 ELSE 0 END) numeric_amount_rows,
                    COALESCE(SUM(CASE WHEN total_amount >= 0 THEN total_amount ELSE 0 END), 0) positive,
                    COALESCE(SUM(CASE WHEN total_amount < 0 THEN total_amount ELSE 0 END), 0) negative,
                    COALESCE(SUM(total_amount), 0) net,
                    COALESCE(SUM(sku_count), 0) sku_total,
                    COALESCE(SUM(item_qty), 0) qty_total,
                    SUM(data_quality_status <> 'VALID') warnings,
                    SUM(data_quality_status = 'ERROR') errors
                FROM audit_adjustment_records
                WHERE source_batch_id={$batchId}
                  AND record_status='POSTED'
                GROUP BY report_year, report_month";

        foreach (ail_runtime_rows($conn, $sql) as $row) {
            $year = intval($row['report_year']);
            $month = intval($row['report_month']);

            arm_metrics_merge_aggregate($metrics, $row);

            $metrics['warnings'] = intval($metrics['warnings'] ?? 0)
                + intval($row['warnings'] ?? 0);
            $metrics['errors'] = intval($metrics['errors'] ?? 0)
                + intval($row['errors'] ?? 0);

            if (!isset($metrics['months'][$month])) {
                $metrics['months'][$month] = arm_metrics_bucket();
            }

            arm_metrics_merge_aggregate($metrics['months'][$month], $row);

            if (!isset($metrics['years'][$year])) {
                $metrics['years'][$year] = arm_metrics_bucket();
            }

            arm_metrics_merge_aggregate($metrics['years'][$year], $row);

            if (!isset($metrics['years'][$year]['months'][$month])) {
                $metrics['years'][$year]['months'][$month] = arm_metrics_bucket();
            }

            arm_metrics_merge_aggregate(
                $metrics['years'][$year]['months'][$month],
                $row
            );
        }

        return $metrics;
    }
}

if (!function_exists('ail_commit_import_batch')) {
    function ail_commit_import_batch($conn, $batchId, $userId, $userEmail)
    {
        $batch = ail_get_batch($conn, $batchId);

        if (!$batch || !ail_is_inventory_batch_row($batch)) {
            throw new Exception('Inventory import batch not found.');
        }

        if (($batch['status'] ?? '') === 'COMMITTED') {
            return [
                'new' => 0,
                'updated' => 0,
                'unchanged' => 0,
            ];
        }

        if (($batch['status'] ?? '') !== 'PREVIEW') {
            throw new Exception('This Inventory import batch is not ready for commit.');
        }

        $sourceMetrics = json_decode(
            (string) $batch['source_metrics_json'],
            true
        ) ?: arm_metrics_init();

        if (intval($sourceMetrics['errors'] ?? 0) > 0) {
            throw new Exception(
                'Inventory workbook contains validation errors. Review the preview before commit.'
            );
        }

        $existingRows = arm_rows(
            $conn,
            'SELECT COUNT(*) c FROM audit_adjustment_records'
        );

        if (intval($existingRows[0]['c'] ?? 0) > 0) {
            throw new Exception(
                'Clean-slate import requires the existing Adjustment Records to be deleted first. '
                . 'Use Delete ALL Adjustment Data, then commit this batch.'
            );
        }

        $relativePath = ltrim((string) $batch['stored_file_path'], '/');
        $localPath = realpath(__DIR__ . '/../' . $relativePath);

        if (!$localPath || !is_file($localPath)) {
            throw new Exception(
                'Stored Inventory workbook is no longer available. Upload it again.'
            );
        }

        $sources = ail_inventory_sources($localPath);

        if (!$sources) {
            throw new Exception(
                'Stored workbook no longer matches the Inventory ledger format.'
            );
        }

        $zip = new ZipArchive();

        if ($zip->open($localPath) !== true) {
            throw new Exception('Unable to open stored workbook.');
        }

        $shared = arm_xlsx_shared_strings($zip);
        $zip->close();

        arm_import_runtime_guard();

        $inserted = 0;
        $tuples = [];

        mysqli_begin_transaction($conn);

        try {
            foreach ($sources as $sourceSheet) {
                foreach (
                    ail_xlsx_stream_sheet($localPath, $sourceSheet['path'], $shared) as $row
                ) {
                    [$payload, $errors] = ail_payload_from_row($row);

                    if ($payload === null) {
                        continue;
                    }

                    if ($errors) {
                        throw new Exception(
                            'Validation error at '
                            . $sourceSheet['name']
                            . ' row '
                            . $row['row_no']
                            . ': '
                            . implode(' ', $errors)
                        );
                    }

                    $tuples[] = ail_record_tuple(
                        $conn,
                        $payload,
                        $batch,
                        $sourceSheet['name'],
                        $row['row_no'],
                        $userId,
                        $userEmail
                    );

                    $inserted++;

                    if (count($tuples) >= 250) {
                        ail_flush_bulk_records($conn, $tuples);
                    }

                    if (($inserted % 10000) === 0) {
                        arm_import_runtime_guard();
                    }
                }

                ail_flush_bulk_records($conn, $tuples);
            }

            arm_refresh_import_masters($conn, intval($batch['id']));

            $actualMetrics = ail_metrics_from_batch_records(
                $conn,
                intval($batch['id'])
            );

            if (!arm_metrics_equal($sourceMetrics, $actualMetrics)) {
                throw new Exception(
                    'Post-import reconciliation failed. No Inventory data was committed.'
                );
            }

            $actualMetrics['import_mode'] = 'INVENTORY_LEDGER_V1';

            $metricsSql = arm_q(
                $conn,
                json_encode($actualMetrics, JSON_UNESCAPED_SLASHES)
            );
            $emailSql = arm_q($conn, $userEmail);
            $batchIdSql = intval($batch['id']);

            $sql = "UPDATE audit_adjustment_import_batches
                    SET status='COMMITTED',
                        committed_metrics_json={$metricsSql},
                        committed_by=" . intval($userId) . ",
                        committed_by_email={$emailSql},
                        committed_at=NOW()
                    WHERE id={$batchIdSql}";

            if (!mysqli_query($conn, $sql)) {
                throw new Exception('Unable to finalize Inventory import batch.');
            }

            mysqli_query(
                $conn,
                "UPDATE audit_adjustment_import_rows
                 SET validation_status='IMPORTED'
                 WHERE batch_id={$batchIdSql}"
            );

            mysqli_commit($conn);

            return [
                'new' => $inserted,
                'updated' => 0,
                'unchanged' => 0,
            ];
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('ail_rollback_import_batch')) {
    function ail_rollback_import_batch($conn, $batchId, $userId, $userEmail)
    {
        $batch = ail_get_batch($conn, $batchId);

        if (
            !$batch
            || !ail_is_inventory_batch_row($batch)
            || ($batch['status'] ?? '') !== 'COMMITTED'
        ) {
            throw new Exception('Committed Inventory import batch not found.');
        }

        mysqli_begin_transaction($conn);

        try {
            $id = intval($batch['id']);

            mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_logs
                 WHERE record_id IN (
                     SELECT id
                     FROM audit_adjustment_records
                     WHERE source_batch_id={$id}
                 )"
            );

            if (!mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_records WHERE source_batch_id={$id}"
            )) {
                throw new Exception('Unable to rollback Inventory records.');
            }

            $removed = mysqli_affected_rows($conn);

            mysqli_query(
                $conn,
                "UPDATE audit_adjustment_import_batches
                 SET status='ROLLED_BACK', rolled_back_at=NOW()
                 WHERE id={$id}"
            );

            mysqli_commit($conn);

            return [
                'removed' => $removed,
                'restored' => 0,
            ];
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('ail_reset_all_adjustment_data')) {
    function ail_reset_all_adjustment_data($conn, $userId, $userEmail)
    {
        $recordSummary = arm_rows(
            $conn,
            'SELECT COUNT(*) records FROM audit_adjustment_records'
        );
        $batchSummary = arm_rows(
            $conn,
            'SELECT COUNT(*) batches FROM audit_adjustment_import_batches'
        );

        $files = [];
        $storedFileRows = arm_rows(
            $conn,
            "SELECT stored_file_path
             FROM audit_adjustment_import_batches
             WHERE stored_file_path IS NOT NULL
               AND stored_file_path <> ''"
        );

        foreach ($storedFileRows as $row) {
            $path = trim((string) $row['stored_file_path']);

            if ($path !== '') {
                $files[$path] = true;
            }
        }

        $records = intval($recordSummary[0]['records'] ?? 0);
        $batches = intval($batchSummary[0]['batches'] ?? 0);

        mysqli_begin_transaction($conn);

        try {
            if (!mysqli_query($conn, 'DELETE FROM audit_adjustment_logs')) {
                throw new Exception('Unable to clear Adjustment history.');
            }

            if (!mysqli_query($conn, 'DELETE FROM audit_adjustment_records')) {
                throw new Exception('Unable to clear Adjustment records.');
            }

            if (!mysqli_query($conn, 'DELETE FROM audit_adjustment_import_rows')) {
                throw new Exception('Unable to clear Adjustment import staging.');
            }

            if (!mysqli_query($conn, 'DELETE FROM audit_adjustment_import_batches')) {
                throw new Exception('Unable to clear Adjustment import batches.');
            }

            mysqli_query($conn, 'DELETE FROM audit_adjustment_period_locks');
            mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_master_values
                 WHERE source_type='RECORD'
                   AND master_group IN ('TRANSACTING_LOCATION','WAREHOUSE')"
            );

            $details = 'Full Adjustment clean slate: '
                . number_format($records)
                . ' records and '
                . number_format($batches)
                . ' import batches removed.';

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO audit_adjustment_logs
                    (record_id, action, details, user_id, user_email)
                 VALUES (NULL, 'FULL_DATA_RESET', ?, ?, ?)"
            );

            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'sis',
                    $details,
                    $userId,
                    $userEmail
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }

        foreach (array_keys($files) as $relativePath) {
            $candidate = __DIR__
                . '/../'
                . ltrim(str_replace('\\', '/', $relativePath), '/');
            $realPath = realpath($candidate);
            $basePath = realpath(__DIR__ . '/../uploads/audit_adjustment_imports');

            $isInsideUploadDirectory = $realPath
                && $basePath
                && strpos(
                    str_replace('\\', '/', $realPath),
                    str_replace('\\', '/', $basePath) . '/'
                ) === 0;

            if ($isInsideUploadDirectory && is_file($realPath)) {
                @unlink($realPath);
            }
        }

        return [
            'records_removed' => $records,
            'batches_removed' => $batches,
        ];
    }
}

if (!function_exists('ail_record_type_options')) {
    function ail_record_type_options($conn)
    {
        // V2.445: These are the two canonical Inventory ledger source types.
        // Do not run SELECT DISTINCT across the 900k+ transaction table every
        // time Audit opens Records just to populate this small dropdown.
        return [
            'INVENTORY ADJUSTMENT',
            'INVENTORY WORKSHEET',
        ];
    }
}

if (!function_exists('ail_display_type')) {
    function ail_display_type($value)
    {
        $value = arm_canon($value);

        if ($value === 'INVENTORY WORKSHEET') {
            return 'Inventory Worksheet';
        }

        if ($value === 'INVENTORY ADJUSTMENT') {
            return 'Inventory Adjustment';
        }

        return $value !== '' ? ucwords(strtolower($value)) : '-';
    }
}

/*
 * PATCH V2 437: Resumable chunked Inventory Ledger import.
 *
 * Large Inventory workbooks are processed across many short HTTP requests instead
 * of keeping one browser request open for the entire 1M+ row workbook. Progress
 * is stored in the import batch so a retry resumes from the last committed byte
 * offset and never restarts from row one.
 */

if (!function_exists('ail_async_import_mode')) {
    function ail_async_import_mode()
    {
        return 'INVENTORY_LEDGER_ASYNC_V2';
    }
}

/*
 * "Add to existing data" import mode (Audit TC / System Admin).
 * The mode flag lives in the batch's source_metrics_json (preview state, then preview metrics),
 * so no schema change is needed. A document ("No.") already stored by ANOTHER batch is skipped
 * as a whole; every line of a new document is inserted. Preview and commit use the same test,
 * so the reconciliation compares like with like.
 */
if (!function_exists('ail_batch_append_mode')) {
    function ail_batch_append_mode($batch)
    {
        $metrics = json_decode((string) ($batch['source_metrics_json'] ?? ''), true);

        return is_array($metrics) && !empty($metrics['append_mode']);
    }
}

if (!function_exists('ail_append_should_skip')) {
    function ail_append_should_skip($conn, $batchId, $payload)
    {
        static $cache = [];

        $refNo = trim((string) ($payload['ref_no'] ?? ''));

        if ($refNo === '') {
            return false; // no document number: cannot match, so keep the row
        }

        $key = intval($batchId) . '|' . $refNo;

        if (!isset($cache[$key])) {
            $stmt = mysqli_prepare(
                $conn,
                'SELECT 1 FROM audit_adjustment_records
                 WHERE ref_no=? AND (source_batch_id IS NULL OR source_batch_id<>?) LIMIT 1'
            );

            if (!$stmt) {
                throw new Exception('Unable to check existing Adjustment documents.');
            }

            $id = intval($batchId);
            mysqli_stmt_bind_param($stmt, 'si', $refNo, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            $cache[$key] = mysqli_stmt_num_rows($stmt) > 0;
            mysqli_stmt_close($stmt);
        }

        return $cache[$key];
    }
}

if (!function_exists('ail_async_work_dir')) {
    function ail_async_work_dir($batchId)
    {
        $batchId = intval($batchId);
        $base = __DIR__ . '/../private_storage/adjustment_import_work';
        $directory = $base . '/batch_' . $batchId;

        if (function_exists('ordesk_ensure_upload_dir')) {
            ordesk_ensure_upload_dir($directory);
        } elseif (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new Exception('Unable to create the private Inventory import workspace.');
        }

        if (!is_dir($directory) || !is_writable($directory)) {
            throw new Exception('Private Inventory import workspace is not writable.');
        }

        return $directory;
    }
}

if (!function_exists('ail_async_remove_work_dir')) {
    function ail_async_remove_work_dir($batchId)
    {
        $batchId = intval($batchId);
        if ($batchId <= 0) {
            return;
        }

        $directory = __DIR__ . '/../private_storage/adjustment_import_work/batch_' . $batchId;
        if (!is_dir($directory)) {
            return;
        }

        $items = @scandir($directory);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                $path = $directory . '/' . $item;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }

        @rmdir($directory);
    }
}

if (!function_exists('ail_async_source_rows')) {
    function ail_async_source_rows($xlsxPath, $innerPath)
    {
        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            return 0;
        }

        $stream = $zip->getStream($innerPath);
        if (!$stream) {
            $zip->close();
            return 0;
        }

        $head = '';
        while (!feof($stream) && strlen($head) < 16384) {
            $chunk = fread($stream, 4096);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $head .= $chunk;
        }

        fclose($stream);
        $zip->close();

        if (preg_match('/<dimension\s+ref="[A-Z]+\d+:[A-Z]+(\d+)"/i', $head, $match)) {
            return max(0, intval($match[1]) - 1);
        }

        if (preg_match('/<dimension\s+ref="[A-Z]+(\d+)"/i', $head, $match)) {
            return max(0, intval($match[1]) - 1);
        }

        return 0;
    }
}

if (!function_exists('ail_async_source_meta')) {
    function ail_async_source_meta($xlsxPath)
    {
        $sources = ail_inventory_sources($xlsxPath);
        $meta = [];
        $estimatedTotal = 0;

        foreach ($sources as $source) {
            $estimatedRows = ail_async_source_rows($xlsxPath, $source['path']);
            $estimatedTotal += $estimatedRows;

            $meta[] = [
                'name' => (string) $source['name'],
                'path' => (string) $source['path'],
                'estimated_rows' => $estimatedRows,
            ];
        }

        return [$meta, $estimatedTotal];
    }
}

if (!function_exists('ail_async_extract_sheet')) {
    function ail_async_extract_sheet($xlsxPath, $innerPath, $batchId, $sheetIndex)
    {
        $directory = ail_async_work_dir($batchId);
        $target = $directory . '/sheet_' . intval($sheetIndex) . '.xml';

        if (is_file($target) && filesize($target) > 0) {
            return $target;
        }

        $temporary = $target . '.part';
        @unlink($temporary);

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new Exception('Unable to open the stored Inventory workbook.');
        }

        $input = $zip->getStream($innerPath);
        if (!$input) {
            $zip->close();
            throw new Exception('Unable to open Inventory worksheet ' . $innerPath . '.');
        }

        $output = @fopen($temporary, 'wb');
        if (!$output) {
            fclose($input);
            $zip->close();
            throw new Exception('Unable to prepare the Inventory worksheet workspace.');
        }

        $copied = stream_copy_to_stream($input, $output);

        fclose($input);
        fclose($output);
        $zip->close();

        if ($copied === false || $copied <= 0) {
            @unlink($temporary);
            throw new Exception('Unable to extract the Inventory worksheet for chunked processing.');
        }

        if (!@rename($temporary, $target)) {
            @unlink($temporary);
            throw new Exception('Unable to finalize the Inventory worksheet workspace.');
        }

        return $target;
    }
}

if (!function_exists('ail_async_find_row_start')) {
    function ail_async_find_row_start($buffer)
    {
        if (preg_match('/<row(?:\s|>)/', $buffer, $match, PREG_OFFSET_CAPTURE)) {
            return intval($match[0][1]);
        }

        return false;
    }
}

if (!function_exists('ail_async_parse_row_fragment')) {
    function ail_async_parse_row_fragment($fragment, $shared, $fallbackRowNumber)
    {
        // Row fragments extracted from the worksheet no longer inherit namespace
        // declarations from <worksheet>. Remove namespace-only row attributes before
        // sending the fragment to the existing cell parser.
        $fragment = preg_replace(
            '/\s+[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.:-]*="[^"]*"/',
            '',
            $fragment
        );

        return arm_xlsx_parse_row_fragment(
            $fragment,
            $shared,
            $fallbackRowNumber
        );
    }
}

if (!function_exists('ail_async_read_chunk')) {
    function ail_async_read_chunk(
        $xmlPath,
        $offset,
        $headers,
        $headerScanCount,
        $shared,
        $maxDataRows = 3500
    ) {
        $requiredHeaders = [
            'SUBSIDIARY (NO HIERARCHY)',
            'LOCATION',
            'DATE',
            'TYPE',
            'NO.',
            'DOCUMENT NUMBER',
            'ADJUSTMENT REASON',
            'ITEM',
            'QUANTITY',
            'ALLIANCE REFERENCE CODE',
            'MEMO',
            'CATEGORY 1 - CATEGORY TYPE',
        ];

        $handle = @fopen($xmlPath, 'rb');
        if (!$handle) {
            throw new Exception('Unable to read the prepared Inventory worksheet.');
        }

        $offset = max(0, intval($offset));
        if ($offset > 0 && fseek($handle, $offset) !== 0) {
            fclose($handle);
            throw new Exception('Unable to resume the Inventory worksheet at the saved position.');
        }

        $baseOffset = $offset;
        $buffer = '';
        $rows = [];
        $dataRowCount = 0;
        $fallbackRowNumber = 0;
        $eof = false;
        $startedAt = microtime(true);
        $maxSeconds = 6.0;

        try {
            while ($dataRowCount < $maxDataRows && (microtime(true) - $startedAt) < $maxSeconds) {
                $rowStart = ail_async_find_row_start($buffer);

                while ($rowStart === false) {
                    $chunk = fread($handle, 1024 * 1024);

                    if ($chunk === false || $chunk === '') {
                        if (feof($handle)) {
                            $eof = true;
                            break 2;
                        }

                        continue;
                    }

                    $buffer .= $chunk;
                    $rowStart = ail_async_find_row_start($buffer);

                    if ($rowStart === false && strlen($buffer) > 64) {
                        $discard = strlen($buffer) - 64;
                        $buffer = substr($buffer, $discard);
                        $baseOffset += $discard;
                    }
                }

                if ($rowStart > 0) {
                    $buffer = substr($buffer, $rowStart);
                    $baseOffset += $rowStart;
                }

                $rowEnd = strpos($buffer, '</row>');

                while ($rowEnd === false) {
                    $chunk = fread($handle, 1024 * 1024);

                    if ($chunk === false || $chunk === '') {
                        if (feof($handle)) {
                            $eof = true;
                            break 2;
                        }

                        continue;
                    }

                    $buffer .= $chunk;
                    $rowEnd = strpos($buffer, '</row>');
                }

                $consumed = $rowEnd + 6;
                $fragment = substr($buffer, 0, $consumed);
                $buffer = substr($buffer, $consumed);
                $baseOffset += $consumed;
                $fallbackRowNumber++;

                $parsed = ail_async_parse_row_fragment(
                    $fragment,
                    $shared,
                    $fallbackRowNumber
                );

                unset($fragment);

                if (!$parsed) {
                    continue;
                }

                if ($headers === null) {
                    $headerScanCount++;
                    $values = [];

                    foreach ($parsed['cells'] as $cell) {
                        $values[] = ail_inventory_header_key($cell['value']);
                    }

                    $score = 0;
                    foreach ($requiredHeaders as $requiredHeader) {
                        if (in_array($requiredHeader, $values, true)) {
                            $score++;
                        }
                    }

                    $hasCoreHeaders = $score >= 9
                        && in_array('TYPE', $values, true)
                        && in_array('ITEM', $values, true)
                        && in_array('QUANTITY', $values, true);

                    if ($hasCoreHeaders) {
                        $headers = [];

                        foreach ($parsed['cells'] as $column => $cell) {
                            $header = ail_inventory_header_key($cell['value']);
                            if ($header !== '') {
                                $headers[$column] = $header;
                            }
                        }

                        continue;
                    }

                    if ($headerScanCount >= 10) {
                        throw new Exception('Unable to find the Inventory Adjustment headers.');
                    }

                    continue;
                }

                $data = [];
                $meta = [];

                foreach ($headers as $column => $header) {
                    $cell = $parsed['cells'][$column] ?? [
                        'value' => '',
                        'kind' => 'BLANK',
                        'formula' => '',
                    ];

                    $data[$header] = $cell['value'];
                    $meta[$header] = [
                        'kind' => $cell['kind'],
                        'formula' => $cell['formula'],
                    ];
                }

                $rows[] = [
                    'row_no' => intval($parsed['row_no']),
                    'data' => $data,
                    'meta' => $meta,
                ];
                $dataRowCount++;
            }
        } finally {
            fclose($handle);
        }

        if (!$eof && is_file($xmlPath)) {
            $size = filesize($xmlPath);
            if ($size !== false && $baseOffset >= $size) {
                $eof = true;
            }
        }

        return [
            'rows' => $rows,
            'next_offset' => $baseOffset,
            'headers' => $headers,
            'header_scan_count' => $headerScanCount,
            'eof' => $eof,
        ];
    }
}

if (!function_exists('ail_async_initial_sheet_stats')) {
    function ail_async_initial_sheet_stats()
    {
        return [
            'records' => 0,
            'placeholders' => 0,
            'types' => [],
            'years' => [],
            'warnings' => 0,
            'errors' => 0,
        ];
    }
}

if (!function_exists('ail_create_async_import_batch')) {
    function ail_create_async_import_batch(
        $conn,
        $original,
        $stored,
        $local,
        $userId,
        $userEmail,
        $appendMode = false
    ) {
        [$sources, $estimatedTotal] = ail_async_source_meta($local);

        if (!$sources) {
            throw new Exception(
                'The uploaded workbook is not the supported Inventory Adjustment / Inventory Worksheet format.'
            );
        }

        $selectedSheetLabel = 'INVENTORY LEDGER: ' . implode(
            ' + ',
            array_map(
                function ($source) {
                    return $source['name'];
                },
                $sources
            )
        );

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_adjustment_import_batches
                (original_file_name, stored_file_path, selected_sheet, source_year, status, uploaded_by, uploaded_by_email)
             VALUES (?, ?, ?, 0, 'PROCESSING', ?, ?)"
        );

        if (!$stmt) {
            throw new Exception('Unable to create the Inventory import batch.');
        }

        mysqli_stmt_bind_param(
            $stmt,
            'sssis',
            $original,
            $stored,
            $selectedSheetLabel,
            $userId,
            $userEmail
        );

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new Exception('Unable to create the Inventory import batch.');
        }

        $batchId = intval(mysqli_insert_id($conn));
        mysqli_stmt_close($stmt);

        $metrics = arm_metrics_init();
        $metrics['types'] = [];
        $metrics['sheets'] = [];

        $state = [
            'import_mode' => ail_async_import_mode(),
            'phase' => 'PREVIEW',
            'sheet_index' => 0,
            'offset' => 0,
            'headers' => null,
            'header_scan_count' => 0,
            'sample_count' => 0,
            'processed_records' => 0,
            'processed_rows' => 0,
            'placeholder_count' => 0,
            'estimated_total' => intval($estimatedTotal),
            'sources' => $sources,
            'metrics' => $metrics,
            'sheet_stats' => ail_async_initial_sheet_stats(),
        ];

        if ($appendMode) {
            $state['append_mode'] = 1;
            $state['append_skipped_rows'] = 0;
        }

        $stateSql = arm_q(
            $conn,
            json_encode($state, JSON_UNESCAPED_SLASHES)
        );

        if (!mysqli_query(
            $conn,
            "UPDATE audit_adjustment_import_batches
             SET source_metrics_json={$stateSql}
             WHERE id={$batchId}"
        )) {
            mysqli_query(
                $conn,
                "DELETE FROM audit_adjustment_import_batches WHERE id={$batchId}"
            );
            throw new Exception('Unable to initialize resumable Inventory processing.');
        }

        return $batchId;
    }
}

if (!function_exists('ail_async_batch_state')) {
    function ail_async_batch_state($batch, $field = 'source_metrics_json')
    {
        $state = json_decode((string) ($batch[$field] ?? ''), true);
        return is_array($state) ? $state : [];
    }
}

if (!function_exists('ail_async_progress_payload')) {
    function ail_async_progress_payload($batch, $state, $message = '')
    {
        $processed = intval(
            $state['processed_records']
                ?? $state['inserted']
                ?? 0
        );
        // V2.595: Progress counts every scanned row (skipped Inventory Worksheet rows included),
        // because the estimate is the total row count of the workbook. This applies to reading and
        // to saving. States saved before this patch have no counter and keep the previous behavior.
        if (isset($state['processed_rows'])) {
            $processed = intval($state['processed_rows']);
        }
        $estimated = max(1, intval($state['estimated_total'] ?? 0));
        $percent = min(99.8, ($processed / $estimated) * 100);

        if (($batch['status'] ?? '') === 'PREVIEW') {
            $percent = 100.0;
        }

        if (($batch['status'] ?? '') === 'COMMITTED') {
            $percent = 100.0;
        }

        $sources = (array) ($state['sources'] ?? []);
        $sheetIndex = intval($state['sheet_index'] ?? 0);
        $sheetName = $sources[$sheetIndex]['name'] ?? '';

        return [
            'ok' => true,
            'batch_id' => intval($batch['id'] ?? 0),
            'status' => (string) ($batch['status'] ?? ''),
            'phase' => (string) ($state['phase'] ?? ''),
            'processed' => $processed,
            'estimated_total' => intval($state['estimated_total'] ?? 0),
            'percent' => round($percent, 2),
            'sheet' => (string) $sheetName,
            'sheet_index' => $sheetIndex,
            'sheet_count' => count($sources),
            'message' => $message,
            'done' => in_array(
                (string) ($batch['status'] ?? ''),
                ['PREVIEW', 'COMMITTED', 'FAILED'],
                true
            ),
        ];
    }
}

if (!function_exists('ail_async_shared_strings')) {
    function ail_async_shared_strings($localPath, $batchId = 0)
    {
        $cachePath = null;

        if (intval($batchId) > 0) {
            $cachePath = ail_async_work_dir($batchId) . '/shared_strings.cache';

            if (is_file($cachePath)) {
                $cached = @file_get_contents($cachePath);
                if ($cached !== false && $cached !== '') {
                    $shared = @unserialize($cached, ['allowed_classes' => false]);
                    if (is_array($shared)) {
                        return $shared;
                    }
                }
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($localPath) !== true) {
            throw new Exception('Unable to open the stored Inventory workbook.');
        }

        try {
            $shared = arm_xlsx_shared_strings($zip);
        } finally {
            $zip->close();
        }

        if ($cachePath !== null) {
            @file_put_contents(
                $cachePath,
                serialize($shared),
                LOCK_EX
            );
        }

        return $shared;
    }
}

if (!function_exists('ail_process_async_preview_step')) {
    function ail_process_async_preview_step($conn, $batchId)
    {
        arm_import_runtime_guard();

        $batch = ail_get_batch($conn, $batchId);

        if (!$batch) {
            throw new Exception('Inventory import batch not found.');
        }

        if (($batch['status'] ?? '') === 'PREVIEW') {
            return ail_async_progress_payload(
                $batch,
                [
                    'processed_records' => json_decode(
                        (string) $batch['source_metrics_json'],
                        true
                    )['records'] ?? 0,
                    'estimated_total' => json_decode(
                        (string) $batch['source_metrics_json'],
                        true
                    )['records'] ?? 0,
                    'phase' => 'PREVIEW_READY',
                    'sources' => [],
                ],
                'Preview is ready.'
            );
        }

        if (($batch['status'] ?? '') !== 'PROCESSING') {
            throw new Exception('This Inventory batch is not in preview processing.');
        }

        $state = ail_async_batch_state($batch);
        if (($state['import_mode'] ?? '') !== ail_async_import_mode()) {
            throw new Exception('This Inventory batch does not use the resumable importer.');
        }

        $relativePath = ltrim((string) $batch['stored_file_path'], '/');
        $localPath = realpath(__DIR__ . '/../' . $relativePath);

        if (!$localPath || !is_file($localPath)) {
            throw new Exception('Stored Inventory workbook is no longer available. Upload it again.');
        }

        $sources = (array) ($state['sources'] ?? []);
        $sheetIndex = intval($state['sheet_index'] ?? 0);

        if ($sheetIndex >= count($sources)) {
            throw new Exception('Inventory preview state is already complete but was not finalized.');
        }

        $source = $sources[$sheetIndex];
        $xmlPath = ail_async_extract_sheet(
            $localPath,
            $source['path'],
            intval($batch['id']),
            $sheetIndex
        );

        $shared = ail_async_shared_strings($localPath, intval($batch['id']));
        $chunk = ail_async_read_chunk(
            $xmlPath,
            intval($state['offset'] ?? 0),
            $state['headers'] ?? null,
            intval($state['header_scan_count'] ?? 0),
            $shared,
            ail_runtime_chunk_rows('PREVIEW')
        );

        unset($shared);

        $metrics = is_array($state['metrics'] ?? null)
            ? $state['metrics']
            : arm_metrics_init();
        if (intval($state['processed_records'] ?? 0) === 0 && !isset($metrics['inventory_controls_version'])) {
            $metrics['inventory_controls_version'] = 1;
            $metrics['inventory_controls'] = [];
        }
        $sheetStats = is_array($state['sheet_stats'] ?? null)
            ? $state['sheet_stats']
            : ail_async_initial_sheet_stats();
        $samples = [];

        foreach ($chunk['rows'] as $row) {
            $state['processed_rows'] = intval($state['processed_rows'] ?? 0) + 1;
            [$payload, $errors, $warnings] = ail_payload_from_row($row);

            if ($payload === null) {
                $state['placeholder_count'] = intval($state['placeholder_count'] ?? 0) + 1;
                $sheetStats['placeholders']++;
                continue;
            }

            if (!empty($state['append_mode']) && ail_append_should_skip($conn, $batch['id'], $payload)) {
                $state['append_skipped_rows'] = intval($state['append_skipped_rows'] ?? 0) + 1;
                continue;
            }

            $state['processed_records'] = intval($state['processed_records'] ?? 0) + 1;
            $sheetStats['records']++;
            arm_metrics_add($metrics, $payload);
            ail_controls_add_payload($metrics, $payload);

            $recordType = (string) ($payload['source_record_type'] ?? 'UNMAPPED');
            $recordYear = intval($payload['report_year'] ?? 0);

            $metrics['types'][$recordType] = intval($metrics['types'][$recordType] ?? 0) + 1;
            $sheetStats['types'][$recordType] = intval($sheetStats['types'][$recordType] ?? 0) + 1;
            $sheetStats['years'][$recordYear] = intval($sheetStats['years'][$recordYear] ?? 0) + 1;

            if ($errors) {
                $sheetStats['errors']++;
            } elseif ($warnings) {
                $sheetStats['warnings']++;
            }

            $sampleCount = intval($state['sample_count'] ?? 0);
            $shouldStageSample = $sampleCount < 200
                && ($sheetStats['records'] <= 25 || $errors || $warnings);

            if ($shouldStageSample) {
                $state['sample_count'] = $sampleCount + 1;
                $samples[] = [
                    'source_sheet' => $source['name'],
                    'source_row' => intval($row['row_no']),
                    'payload_json' => json_encode(
                        $payload,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ),
                    'identity' => ail_import_identity(
                        $payload,
                        $source['name'],
                        $row['row_no']
                    ),
                    'hash' => ail_payload_hash($payload),
                    'action' => 'PREVIEW_ONLY',
                    'existing_id' => 0,
                    'validation' => $errors ? 'ERROR' : ($warnings ? 'WARNING' : 'VALID'),
                    'message' => implode(' ', array_merge($errors, $warnings)),
                    'previous' => null,
                ];
            }
        }

        $state['offset'] = intval($chunk['next_offset']);
        $state['headers'] = $chunk['headers'];
        $state['header_scan_count'] = intval($chunk['header_scan_count']);
        $state['metrics'] = $metrics;
        $state['sheet_stats'] = $sheetStats;

        if ($chunk['eof']) {
            $metrics['sheets'][$source['name']] = $sheetStats;
            $state['metrics'] = $metrics;
            $state['sheet_index'] = $sheetIndex + 1;
            $state['offset'] = 0;
            $state['headers'] = null;
            $state['header_scan_count'] = 0;
            $state['sheet_stats'] = ail_async_initial_sheet_stats();
        }

        // Preview samples and the matching byte offset are one transaction.
        ail_runtime_begin($conn);
        try {
            if ($samples) { arm_stage_import_rows($conn, intval($batch['id']), $samples); }
            if (intval($state['sheet_index']) >= count($sources)) {
                $metrics = $state['metrics'];
                $metrics['placeholders'] = intval($state['placeholder_count'] ?? 0);
                $metrics['import_mode'] = ail_async_import_mode();
                $metrics['estimated_total'] = intval($state['estimated_total'] ?? 0);
                if (!empty($state['append_mode'])) {
                    $metrics['append_mode'] = 1;
                    $metrics['append_skipped_rows'] = intval($state['append_skipped_rows'] ?? 0);
                }
                ail_runtime_checkpoint($conn, intval($batch['id']), 'source_metrics_json', $metrics, 'PROCESSING', 'PREVIEW');
                ail_runtime_commit($conn);
                ail_async_remove_work_dir(intval($batch['id']));
                $batch['status'] = 'PREVIEW';
                return [
                    'ok' => true, 'batch_id' => intval($batch['id']), 'status' => 'PREVIEW',
                    'phase' => 'PREVIEW_READY', 'processed' => intval($metrics['records'] ?? 0),
                    'estimated_total' => intval($metrics['records'] ?? 0), 'percent' => 100.0,
                    'sheet' => '', 'sheet_index' => count($sources), 'sheet_count' => count($sources),
                    'message' => 'Workbook preview completed. Review reconciliation before commit.', 'done' => true,
                ];
            }
            ail_runtime_checkpoint($conn, intval($batch['id']), 'source_metrics_json', $state, 'PROCESSING');
            ail_runtime_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        if ($chunk['eof']) { @unlink($xmlPath); }
        $batch['status'] = 'PROCESSING';
        return ail_async_progress_payload($batch, $state, 'Reading and validating the Inventory workbook in bounded chunks.');
    }
}


if (!function_exists('ail_begin_async_commit')) {
    function ail_begin_async_commit($conn, $batchId, $userId, $userEmail)
    {
        $startLock = ail_runtime_start_lock($conn);
        try {
            if (!ail_async_acquire_lock($conn, $batchId)) {
                throw new Exception('This Inventory batch is processing in another request. Retry after it finishes.');
            }
            try {
                $batch = ail_get_batch($conn, $batchId);

                if (!$batch || !ail_is_inventory_batch_row($batch)) {
                    throw new Exception('Inventory import batch not found.');
                }

                if (($batch['status'] ?? '') !== 'PREVIEW') {
                    throw new Exception('This Inventory import batch is not ready for commit.');
                }

                $sourceMetrics = json_decode(
                    (string) $batch['source_metrics_json'],
                    true
                ) ?: arm_metrics_init();

                if (intval($sourceMetrics['errors'] ?? 0) > 0) {
                    throw new Exception('Inventory workbook contains validation errors.');
                }

                if (intval($sourceMetrics['inventory_controls_version'] ?? 0) !== 1
                    || !is_array($sourceMetrics['inventory_controls'] ?? null)) {
                    throw new Exception('Rebuild this Inventory preview with V2.458 before starting commit. Existing records were not changed.');
                }

                $activeBatches = ail_runtime_rows($conn,
                    "SELECT id FROM audit_adjustment_import_batches WHERE status='COMMITTING' AND id<>" . intval($batch['id']) . ' LIMIT 1');
                if ($activeBatches) {
                    throw new Exception('Another Inventory batch is committing. Finish that batch before starting this one.');
                }

                $existingRows = ail_runtime_rows(
                    $conn,
                    'SELECT COUNT(*) c FROM audit_adjustment_records'
                );

                if (!empty($sourceMetrics['append_mode'])) {
                    if (intval($sourceMetrics['records'] ?? 0) < 1) {
                        throw new Exception('Nothing new to add: every document in this workbook is already imported.');
                    }
                } elseif (intval($existingRows[0]['c'] ?? 0) > 0) {
                    throw new Exception(
                        'Clean-slate import requires the existing Adjustment Records to be deleted first.'
                    );
                }

                $relativePath = ltrim((string) $batch['stored_file_path'], '/');
                $localPath = realpath(__DIR__ . '/../' . $relativePath);

                if (!$localPath || !is_file($localPath)) {
                    throw new Exception('Stored Inventory workbook is no longer available. Upload it again.');
                }

                [$sources, $estimatedTotal] = ail_async_source_meta($localPath);

                $state = [
                    'import_mode' => ail_async_import_mode(),
                    'phase' => 'COMMIT',
                    'sheet_index' => 0,
                    'offset' => 0,
                    'headers' => null,
                    'header_scan_count' => 0,
                    'inserted' => 0,
                    'processed_records' => 0,
                    'processed_rows' => 0,
                    'estimated_total' => intval($estimatedTotal),
                    'sources' => $sources,
                    'started_by' => intval($userId),
                    'started_by_email' => (string) $userEmail,
                ];

                ail_runtime_checkpoint($conn, intval($batch['id']), 'committed_metrics_json', $state, 'PREVIEW', 'COMMITTING');

                return true;
            } finally {
                ail_async_release_lock($conn, $batchId);
            }
        } finally {
            @mysqli_query($conn, 'DO RELEASE_LOCK(' . arm_q($conn, $startLock) . ')');
        }
    }
}

if (!function_exists('ail_fail_async_commit')) {
    function ail_fail_async_commit($conn, $batchId, $message)
    {
        $batchId = intval($batchId);
        $message = trim((string) $message);

        $payload = ['import_mode' => ail_async_import_mode(), 'phase' => 'FAILED', 'message' => $message];
        ail_runtime_begin($conn);
        try {
            // Retain the existing policy: remove ONLY this batch on a genuine mismatch.
            ail_runtime_query($conn, "DELETE FROM audit_adjustment_records WHERE source_batch_id={$batchId}",
                'Unable to roll back the Inventory batch. Contact the administrator before retrying.');
            ail_runtime_checkpoint($conn, $batchId, 'committed_metrics_json', $payload, 'COMMITTING', 'FAILED');
            ail_runtime_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        ail_async_remove_work_dir($batchId);
    }
}


if (!function_exists('ail_process_async_commit_step')) {
    function ail_process_async_commit_step($conn, $batchId, $userId, $userEmail)
    {
        arm_import_runtime_guard();

        $batch = ail_get_batch($conn, $batchId);

        if (!$batch) {
            throw new Exception('Inventory import batch not found.');
        }

        if (($batch['status'] ?? '') === 'COMMITTED') {
            return [
                'ok' => true,
                'batch_id' => intval($batch['id']),
                'status' => 'COMMITTED',
                'phase' => 'DONE',
                'processed' => 0,
                'estimated_total' => 0,
                'percent' => 100.0,
                'sheet' => '',
                'sheet_index' => 0,
                'sheet_count' => 0,
                'message' => 'Inventory import already committed.',
                'done' => true,
            ];
        }

        if (($batch['status'] ?? '') !== 'COMMITTING') {
            throw new Exception('This Inventory batch is not currently committing.');
        }

        $state = ail_async_batch_state($batch, 'committed_metrics_json');
        if (($state['import_mode'] ?? '') !== ail_async_import_mode()) {
            throw new Exception('Invalid resumable Inventory commit state.');
        }

        // A commit that started before V2.595 has no scanned-row counter. Continue from the saved
        // record count so the progress figure keeps rising instead of restarting at zero.
        if (!isset($state['processed_rows'])) {
            $state['processed_rows'] = intval($state['processed_records'] ?? 0);
        }

        $relativePath = ltrim((string) $batch['stored_file_path'], '/');
        $localPath = realpath(__DIR__ . '/../' . $relativePath);

        if (!$localPath || !is_file($localPath)) {
            throw new Exception('Stored Inventory workbook is no longer available.');
        }

        if (($state['phase'] ?? '') === 'FINALIZE_METRICS') {
            $sourceMetrics = json_decode(
                (string) $batch['source_metrics_json'],
                true
            ) ?: arm_metrics_init();

            $actualMetrics = ail_metrics_from_batch_records(
                $conn,
                intval($batch['id'])
            );

            if (!arm_metrics_equal($sourceMetrics, $actualMetrics)) {
                ail_fail_async_commit(
                    $conn,
                    intval($batch['id']),
                    'Post-import reconciliation failed. Partial Inventory rows were removed.'
                );

                throw new Exception(
                    'Post-import reconciliation failed. Partial Inventory rows were removed.'
                );
            }

            $actualMetrics = ail_controls_reconcile($conn, $batch, $actualMetrics);
            $state['inventory_controls_verified'] = 1;
            $state['phase'] = 'FINALIZE_MASTERS';
            $state['actual_metrics'] = $actualMetrics;

            ail_runtime_checkpoint($conn, intval($batch['id']), 'committed_metrics_json', $state, 'COMMITTING');

            $batch['status'] = 'COMMITTING';
            return ail_async_progress_payload(
                $batch,
                $state,
                ($actualMetrics['inventory_control_scope'] ?? '') === 'LEGACY_TYPE_COUNTS_ONLY'
                    ? 'Legacy year/month totals and Type counts matched. Finalizing master values.'
                    : 'Year/month/Type counts, blank quantities and signed quantities matched. Finalizing master values.'
            );
        }

        if (($state['phase'] ?? '') === 'FINALIZE_MASTERS') {
            // Also check a legacy batch paused in this phase before the patch.
            if (intval($state['inventory_controls_verified'] ?? 0) !== 1) {
                $state['actual_metrics'] = ail_controls_reconcile($conn, $batch,
                    is_array($state['actual_metrics'] ?? null) ? $state['actual_metrics'] : ail_metrics_from_batch_records($conn, intval($batch['id'])));
            }
            ail_runtime_refresh_masters($conn, intval($batch['id']));

            $actualMetrics = is_array($state['actual_metrics'] ?? null)
                ? $state['actual_metrics']
                : ail_metrics_from_batch_records($conn, intval($batch['id']));
            $actualMetrics['import_mode'] = ail_async_import_mode();

            $metricsSql = arm_q(
                $conn,
                ail_runtime_json($actualMetrics)
            );
            $emailSql = arm_q($conn, $userEmail);

            if (!mysqli_query(
                $conn,
                "UPDATE audit_adjustment_import_batches
                 SET status='COMMITTED',
                     committed_metrics_json={$metricsSql},
                     committed_by=" . intval($userId) . ",
                     committed_by_email={$emailSql},
                     committed_at=NOW()
                 WHERE id=" . intval($batch['id']) . " AND status='COMMITTING'"
            )) {
                throw new Exception('Unable to finalize the Inventory import batch.');
            }

            if (mysqli_affected_rows($conn) !== 1) {
                throw new Exception('Inventory batch status changed before finalization. Reload the import page.');
            }
            ail_async_remove_work_dir(intval($batch['id']));

            return [
                'ok' => true,
                'batch_id' => intval($batch['id']),
                'status' => 'COMMITTED',
                'phase' => 'DONE',
                'processed' => intval($actualMetrics['records'] ?? 0),
                'estimated_total' => intval($actualMetrics['records'] ?? 0),
                'percent' => 100.0,
                'sheet' => '',
                'sheet_index' => count((array) ($state['sources'] ?? [])),
                'sheet_count' => count((array) ($state['sources'] ?? [])),
                'message' => 'Inventory import completed successfully.',
                'done' => true,
            ];
        }

        $sources = (array) ($state['sources'] ?? []);
        $sheetIndex = intval($state['sheet_index'] ?? 0);

        if ($sheetIndex >= count($sources)) {
            $state['phase'] = 'FINALIZE_METRICS';
            ail_runtime_checkpoint($conn, intval($batch['id']), 'committed_metrics_json', $state, 'COMMITTING');

            $batch['status'] = 'COMMITTING';
            return ail_async_progress_payload(
                $batch,
                $state,
                'All source rows were inserted. Reconciling database totals.'
            );
        }

        $source = $sources[$sheetIndex];
        $xmlPath = ail_async_extract_sheet(
            $localPath,
            $source['path'],
            intval($batch['id']),
            $sheetIndex
        );
        $shared = ail_async_shared_strings($localPath, intval($batch['id']));
        $chunk = ail_async_read_chunk(
            $xmlPath,
            intval($state['offset'] ?? 0),
            $state['headers'] ?? null,
            intval($state['header_scan_count'] ?? 0),
            $shared,
            ail_runtime_chunk_rows('COMMIT')
        );

        unset($shared);
        ail_runtime_begin($conn);

        try {
            $tuples = [];
            $appendMode = ail_batch_append_mode($batch);

            foreach ($chunk['rows'] as $row) {
                // Counted before the skip test so saving progress keeps moving through skipped rows.
                $state['processed_rows'] = intval($state['processed_rows'] ?? 0) + 1;
                [$payload, $errors] = ail_payload_from_row($row);

                if ($payload === null) {
                    continue;
                }

                if ($appendMode && ail_append_should_skip($conn, $batch['id'], $payload)) {
                    continue;
                }

                if ($errors) {
                    throw new Exception(
                        'Validation error at '
                        . $source['name']
                        . ' row '
                        . intval($row['row_no'])
                        . ': '
                        . implode(' ', $errors)
                    );
                }

                $tuples[] = ail_record_tuple(
                    $conn,
                    $payload,
                    $batch,
                    $source['name'],
                    $row['row_no'],
                    $userId,
                    $userEmail
                );

                $state['inserted'] = intval($state['inserted'] ?? 0) + 1;
                $state['processed_records'] = intval($state['processed_records'] ?? 0) + 1;

                if (count($tuples) >= 250) {
                    ail_flush_bulk_records($conn, $tuples);
                }
            }

            ail_flush_bulk_records($conn, $tuples);

            $state['offset'] = intval($chunk['next_offset']);
            $state['headers'] = $chunk['headers'];
            $state['header_scan_count'] = intval($chunk['header_scan_count']);

            if ($chunk['eof']) {
                $state['sheet_index'] = $sheetIndex + 1;
                $state['offset'] = 0;
                $state['headers'] = null;
                $state['header_scan_count'] = 0;
            }

            if (intval($state['sheet_index']) >= count($sources)) {
                $state['phase'] = 'FINALIZE_METRICS';
            }

            ail_runtime_checkpoint($conn, intval($batch['id']), 'committed_metrics_json', $state, 'COMMITTING');


            ail_runtime_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }

        if ($chunk['eof']) { @unlink($xmlPath); }

        $batch['status'] = 'COMMITTING';
        return ail_async_progress_payload(
            $batch,
            $state,
            'Saving Inventory records in resumable chunks.'
        );
    }
}

if (!function_exists('ail_restart_async_preview')) {
    function ail_restart_async_preview($conn, $batchId)
    {
        if (!ail_async_acquire_lock($conn, $batchId)) {
            throw new Exception('This Inventory batch is processing in another request. Retry after it finishes.');
        }
        try {
            $batch = ail_get_batch($conn, $batchId);

            if (!$batch || !ail_is_inventory_batch_row($batch)) {
                throw new Exception('Inventory import batch not found.');
            }

            if (!in_array(($batch['status'] ?? ''), ['PREVIEW', 'FAILED', 'PROCESSING'], true)) {
                throw new Exception('This Inventory batch cannot be rebuilt in its current status.');
            }

            $relativePath = ltrim((string) $batch['stored_file_path'], '/');
            $localPath = realpath(__DIR__ . '/../' . $relativePath);

            if (!$localPath || !is_file($localPath)) {
                throw new Exception('Stored Inventory workbook is no longer available.');
            }

            [$sources, $estimatedTotal] = ail_async_source_meta($localPath);
            $metrics = arm_metrics_init();
            $metrics['types'] = [];
            $metrics['sheets'] = [];

            $state = [
                'import_mode' => ail_async_import_mode(),
                'phase' => 'PREVIEW',
                'sheet_index' => 0,
                'offset' => 0,
                'headers' => null,
                'header_scan_count' => 0,
                'sample_count' => 0,
                'processed_records' => 0,
                'processed_rows' => 0,
                'placeholder_count' => 0,
                'estimated_total' => intval($estimatedTotal),
                'sources' => $sources,
                'metrics' => $metrics,
                'sheet_stats' => ail_async_initial_sheet_stats(),
            ];

            if (ail_batch_append_mode($batch)) {
                $state['append_mode'] = 1;
                $state['append_skipped_rows'] = 0;
            }

            ail_runtime_begin($conn);
            try {
                ail_runtime_query($conn, 'DELETE FROM audit_adjustment_import_rows WHERE batch_id=' . intval($batch['id']),
                    'Unable to rebuild Inventory preview samples.');
                $stateJson = arm_q($conn, ail_runtime_json($state));
                ail_runtime_query($conn,
                    "UPDATE audit_adjustment_import_batches SET status='PROCESSING', source_metrics_json={$stateJson},
                     preview_metrics_json=NULL, committed_metrics_json=NULL WHERE id=" . intval($batch['id'])
                     . " AND status IN ('PREVIEW','FAILED','PROCESSING')",
                    'Unable to restart the Inventory preview.');
                if (mysqli_affected_rows($conn) !== 1) { throw new Exception('Inventory preview state did not change. Reload the import page.'); }
                ail_runtime_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                throw $e;
            }
            ail_async_remove_work_dir(intval($batch['id']));
            return true;
        } finally {
            ail_async_release_lock($conn, $batchId);
        }
    }
}


if (!function_exists('ail_async_acquire_lock')) {
    function ail_async_acquire_lock($conn, $batchId)
    {
        $lockName = 'ordesk_adjustment_inventory_' . intval($batchId);
        $sql = 'SELECT GET_LOCK(' . arm_q($conn, $lockName) . ', 0) AS acquired';
        $result = @mysqli_query($conn, $sql);

        if (!$result) {
            throw new Exception('Inventory processing requires a database batch lock. Contact the administrator; no step was started.');
        }

        $row = mysqli_fetch_assoc($result) ?: [];
        mysqli_free_result($result);

        if (!array_key_exists('acquired', $row) || $row['acquired'] === null) {
            throw new Exception('Unable to confirm the Inventory batch lock. No step was started.');
        }

        return intval($row['acquired']) === 1;
    }
}

if (!function_exists('ail_async_release_lock')) {
    function ail_async_release_lock($conn, $batchId)
    {
        $lockName = 'ordesk_adjustment_inventory_' . intval($batchId);
        @mysqli_query(
            $conn,
            'SELECT RELEASE_LOCK(' . arm_q($conn, $lockName) . ')'
        );
    }
}

if (!function_exists('ail_upgrade_stuck_processing_batch')) {
    function ail_upgrade_stuck_processing_batch($conn, $batch)
    {
        if (!$batch || arm_canon($batch['status'] ?? '') !== 'PROCESSING') {
            return $batch;
        }

        $currentState = json_decode(
            (string) ($batch['source_metrics_json'] ?? ''),
            true
        );

        if (
            is_array($currentState)
            && ($currentState['import_mode'] ?? '') === ail_async_import_mode()
        ) {
            return $batch;
        }

        $selectedSheet = arm_canon($batch['selected_sheet'] ?? '');
        if (strpos($selectedSheet, 'INVENTORY LEDGER:') !== 0) {
            return $batch;
        }

        $relativePath = ltrim((string) ($batch['stored_file_path'] ?? ''), '/');
        $localPath = $relativePath !== ''
            ? realpath(__DIR__ . '/../' . $relativePath)
            : false;

        if (!$localPath || !is_file($localPath) || !ail_is_inventory_workbook($localPath)) {
            return $batch;
        }

        [$sources, $estimatedTotal] = ail_async_source_meta($localPath);
        if (!$sources) {
            return $batch;
        }

        $metrics = arm_metrics_init();
        $metrics['types'] = [];
        $metrics['sheets'] = [];

        $state = [
            'import_mode' => ail_async_import_mode(),
            'phase' => 'PREVIEW',
            'sheet_index' => 0,
            'offset' => 0,
            'headers' => null,
            'header_scan_count' => 0,
            'sample_count' => 0,
            'processed_records' => 0,
            'processed_rows' => 0,
            'placeholder_count' => 0,
            'estimated_total' => intval($estimatedTotal),
            'sources' => $sources,
            'metrics' => $metrics,
            'sheet_stats' => ail_async_initial_sheet_stats(),
        ];

        $batchId = intval($batch['id']);

        // The old request may have written only a partial 200-row preview sample.
        // Clear that unfinished staging before restarting from a deterministic offset.
        mysqli_query(
            $conn,
            "DELETE FROM audit_adjustment_import_rows WHERE batch_id={$batchId}"
        );
        ail_async_remove_work_dir($batchId);

        $stateSql = arm_q(
            $conn,
            json_encode($state, JSON_UNESCAPED_SLASHES)
        );

        if (!mysqli_query(
            $conn,
            "UPDATE audit_adjustment_import_batches
             SET source_metrics_json={$stateSql},
                 preview_metrics_json=NULL,
                 committed_metrics_json=NULL
             WHERE id={$batchId}
               AND status='PROCESSING'"
        )) {
            throw new Exception('Unable to recover the timed-out Inventory preview.');
        }

        $batch['source_metrics_json'] = json_encode(
            $state,
            JSON_UNESCAPED_SLASHES
        );
        $batch['preview_metrics_json'] = null;
        $batch['committed_metrics_json'] = null;

        return $batch;
    }
}
