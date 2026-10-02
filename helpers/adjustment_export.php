<?php
/* ORDESK V2.455: sequential database export and disk-backed XLSX generation. */
if (!class_exists('ArmExportException', false)) {
    class ArmExportException extends RuntimeException {}
}

function arm_export_xml($value)
{
    $text = (string) $value;
    // XML 1.0 cannot represent these control characters.
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
    $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return preg_replace('/[\x{FFFE}\x{FFFF}]/u', '', $escaped);
}

function arm_export_column($index)
{
    $name = '';
    for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
        $name = chr(($index - 1) % 26 + 65) . $name;
    }
    return $name;
}

function arm_export_write($handle, $text)
{
    $length = strlen($text);
    $offset = 0;
    while ($offset < $length) {
        $written = @fwrite($handle, substr($text, $offset));
        if ($written === false || $written === 0) {
            throw new ArmExportException('Export storage is unavailable or full. Please contact the administrator.');
        }
        $offset += $written;
    }
}

function arm_export_temp(&$paths)
{
    $path = @tempnam(sys_get_temp_dir(), 'ordesk_export_');
    if ($path === false) {
        throw new ArmExportException('Export temporary storage is unavailable. Please contact the administrator.');
    }
    @chmod($path, 0600);
    $paths[] = $path;
    return $path;
}

function arm_export_row_xml($row, $rowNumber, $numericColumns)
{
    $xml = '<row r="' . $rowNumber . '">';
    foreach (array_values($row) as $column => $value) {
        $ref = arm_export_column($column) . $rowNumber;
        if ($value === null || $value === '') {
            $xml .= '<c r="' . $ref . '"/>';
            continue;
        }
        $text = (string) $value;
        // Excel stores only 15 significant digits in numeric cells. Longer
        // decimals remain text so the stored value is not silently rounded.
        $digits = preg_replace('/[^0-9]/', '', $text);
        $significant = strlen(ltrim($digits, '0'));
        $numeric = $rowNumber > 1 && isset($numericColumns[$column])
            && preg_match('/^-?\d+(?:\.\d+)?$/D', $text)
            && $significant <= 15;
        if ($numeric) {
            $xml .= '<c r="' . $ref . '"><v>' . arm_export_xml($text) . '</v></c>';
        } else {
            $characters = function_exists('mb_convert_encoding')
                ? intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2)
                : strlen($text);
            if ($characters > 32767) {
                throw new ArmExportException('A value exceeds the Excel cell limit at ' . $ref . '. Narrow the report or ask the administrator to review that record.');
            }
            // Inline strings preserve leading zeroes and never create formulas.
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                . arm_export_xml($text) . '</t></is></c>';
        }
    }
    return $xml . '</row>';
}

function arm_export_build_xlsx($headers, iterable $rows, $numericColumnIndices = [], $sheetRowLimit = 1048576)
{
    if (!class_exists('ZipArchive')) {
        throw new ArmExportException('Excel export requires the PHP ZIP extension. Please contact the administrator.');
    }
    if (!$headers || count($headers) > 16384 || $sheetRowLimit < 2 || $sheetRowLimit > 1048576) {
        throw new ArmExportException('Invalid Excel export configuration.');
    }
    $paths = [];
    // Normal completion, exceptions and PHP shutdown all remove temporary files.
    register_shutdown_function(function () use (&$paths) {
        foreach ($paths as $path) { if (is_file($path)) { @unlink($path); } }
    });
    $handle = null;
    $zip = null;
    $zipOpen = false;
    $success = false;
    $zipPath = null;
    try {
        $zipPath = arm_export_temp($paths);
        $sheets = [];
        $numericColumns = array_fill_keys($numericColumnIndices, true);
        $count = 0;
        $rowNumber = 1;
        $lastColumn = arm_export_column(count($headers) - 1);
        $openSheet = function () use (&$paths, &$sheets, &$handle, $headers, &$rowNumber) {
            $path = arm_export_temp($paths);
            $handle = @fopen($path, 'wb');
            if ($handle === false) {
                throw new ArmExportException('Unable to write the export temporary file.');
            }
            $sheets[] = $path;
            $rowNumber = 1;
            arm_export_write($handle, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>');
            arm_export_write($handle, arm_export_row_xml($headers, 1, []));
        };
        $closeSheet = function () use (&$handle, &$rowNumber, $lastColumn) {
            arm_export_write($handle, '</sheetData><autoFilter ref="A1:' . $lastColumn . $rowNumber . '"/></worksheet>');
            $flushed = fflush($handle);
            $closed = fclose($handle);
            $handle = null;
            if (!$flushed || !$closed) {
                throw new ArmExportException('Unable to finish writing the export temporary file.');
            }
        };
        $openSheet();
        foreach ($rows as $row) {
            if (count($row) !== count($headers)) {
                throw new ArmExportException('The export row does not match the report columns.');
            }
            if ($rowNumber >= $sheetRowLimit) {
                $closeSheet();
                $openSheet();
            }
            $rowNumber++;
            arm_export_write($handle, arm_export_row_xml($row, $rowNumber, $numericColumns));
            $count++;
            if ($count % 2000 === 0 && connection_aborted()) {
                throw new ArmExportException('The export connection was closed.');
            }
        }
        $closeSheet();
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new ArmExportException('Unable to create the Excel export archive.');
        }
        $zipOpen = true;
        $contentTypes = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $workbook = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $relationships = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($sheets as $index => $path) {
            $number = $index + 1;
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbook .= '<sheet name="Adjustment Records' . ($number > 1 ? ' ' . $number : '') . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
            $relationships .= '<Relationship Id="rId' . $number . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
            if (!$zip->addFile($path, 'xl/worksheets/sheet' . $number . '.xml')) {
                throw new ArmExportException('Unable to add a worksheet to the export.');
            }
        }
        $parts = [
            '[Content_Types].xml' => $contentTypes . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $workbook . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $relationships . '</Relationships>',
        ];
        foreach ($parts as $name => $xml) {
            if (!$zip->addFromString($name, $xml)) {
                throw new ArmExportException('Unable to write the export workbook metadata.');
            }
        }
        if (!$zip->close()) {
            $zipOpen = false;
            throw new ArmExportException('Unable to finish the Excel export. Check available temporary disk space.');
        }
        $zipOpen = false;
        clearstatcache(true, $zipPath);
        if (!is_file($zipPath) || filesize($zipPath) <= 0) {
            throw new ArmExportException('The Excel export file is unavailable.');
        }
        $success = true;
        return ['path' => $zipPath, 'rows' => $count, 'sheets' => count($sheets)];
    } finally {
        if (is_resource($handle)) { @fclose($handle); }
        if ($zipOpen) { @$zip->close(); }
        foreach ($paths as $path) {
            if ((!$success || $path !== $zipPath) && is_file($path)) { @unlink($path); }
        }
    }
}

function arm_export_record_values($row)
{
    return [
        intval($row['report_year']), arm_month_name($row['report_month']),
        $row['adjustment_created_date'], $row['adjustment_posted_date'],
        ail_display_type($row['source_record_type']), $row['source_no'],
        $row['document_number'], $row['company_raw'], $row['company'],
        $row['transacting_location'], $row['adjustment_reason'], $row['adjustment_type'],
        $row['item_code'], $row['category_1'], $row['ref_code'], $row['ref_no'],
        $row['item_qty'], $row['total_amount'], $row['memo'], $row['record_status'],
        $row['data_quality_status'], $row['source_type'],
    ];
}

function arm_export_database_rows($conn, $sql)
{
    $result = mysqli_query($conn, $sql, MYSQLI_USE_RESULT);
    if ($result === false) { throw new ArmExportException('Unable to read the export records. Please contact the administrator.'); }
    try {
        while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) {
            yield arm_export_record_values($row);
        }
        if (mysqli_errno($conn) !== 0) {
            throw new ArmExportException('The export database connection was interrupted. Please retry.');
        }
    } finally {
        mysqli_free_result($result);
    }
}

function arm_export_download($path, $filename)
{
    if (headers_sent()) { throw new ArmExportException('The export response has already started. Please contact the administrator.'); }
    $handle = @fopen($path, 'rb');
    if ($handle === false) { throw new ArmExportException('Unable to open the completed export.'); }
    try {
        while (ob_get_level() > 0) {
            if (!@ob_end_clean()) { throw new ArmExportException('Unable to prepare the export download.'); }
        }
        @ini_set('zlib.output_compression', '0');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        while (!feof($handle)) {
            $chunk = fread($handle, 1048576);
            if ($chunk === false) { throw new ArmExportException('The export download was interrupted.'); }
            echo $chunk;
            flush();
            if (connection_aborted()) { break; }
        }
    } finally {
        fclose($handle);
        @unlink($path);
    }
}
