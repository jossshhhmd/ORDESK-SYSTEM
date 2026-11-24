<?php
/* V2.745: two-sheet monitoring export; all cell values are inline strings. */
require_once __DIR__ . '/adjustment_export.php';
/* V2.863: optional last sheet name/headers (Transpo export); a staff sheet with 'id' => null gets no "(id)" suffix and no column H highlight. */
function acal_monitor_xlsx(array $headers, array $staffSheets, ?array $activity, $activityName = 'Staff Activity', array $activityHeaders = ['Branch','Staff','Status','Timestamp']) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('ZIP extension missing');
    $path = tempnam(sys_get_temp_dir(), 'acal_xlsx_');
    if ($path === false) throw new RuntimeException('Temporary storage unavailable');
    $zip = new ZipArchive();
    try {
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create workbook');
        $sheets = []; $sheetNames = []; $used = [mb_strtolower($activityName) => true];
        foreach ($staffSheets as $staff) {
            $base = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $staff['name']), " '");
            if ($base === '') $base = 'Staff';
            $suffix = isset($staff['id']) ? ' ('.$staff['id'].')' : '';
            $name = mb_substr($base, 0, max(1, 31 - mb_strlen($suffix))) . $suffix;
            $candidate = $name; $n = 2;
            while (isset($used[mb_strtolower($candidate)])) { $extra = ' '.$n++; $candidate = mb_substr($name, 0, 31 - mb_strlen($extra)).$extra; }
            $used[mb_strtolower($candidate)] = true; $sheetNames[] = $candidate;
            $sheets[] = [$headers, $staff['rows'], isset($staff['id']) ? false : null];
        }
        if ($activity !== null) { $sheetNames[] = $activityName; $sheets[] = [$activityHeaders, $activity, true]; } // null = schedule export has no activity sheet
        foreach ($sheets as $i => [$columns,$values,$isActivity]) {
            if (count($values) >= 1048576) throw new RuntimeException('Too many rows for Excel');
            $widths = count($columns) === 17 ? [7,12,12,11,11,10,22,36,44,14,18,36,12,34,30,30,30] : (!$isActivity ? [7,14,18,20,36,18,25,18,24,36,36,22,48] : [25,36,26,23]);
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
            foreach ($widths as $col => $width) $xml .= '<col min="'.($col+1).'" max="'.($col+1).'" width="'.$width.'" customWidth="1"/>';
            $xml .= '</cols><sheetData>';
            $xml .= preg_replace('/<c r="/', '<c s="1" r="', arm_export_row_xml($columns,1,[]));
            foreach ($values as $n => $row) {
                $rowXml = arm_export_row_xml($row,$n+2,[]);
                $statusStyles = ['On the Way'=>5, 'Arrived at Branch'=>6, 'Ongoing Activity'=>7, 'Activity Completed'=>8];
                $xml .= preg_replace_callback('/<c r="([A-Z]+)[0-9]+"/', function ($match) use ($isActivity, $n, $row, $statusStyles) {
                    $style = $n % 2 === 0 ? 2 : 3;
                    if ($isActivity === false && count($row) !== 17 && $match[1] === 'H' && !empty($row[7])) $style = 4; // old Status column highlight; the 17-column schedule has none
                    if ($isActivity && $match[1] === 'A') $style = 9;
                    if ($isActivity && $match[1] === 'C') $style = $statusStyles[$row[2] ?? ''] ?? $style;
                    return str_replace('<c ', '<c s="'.$style.'" ', $match[0]);
                }, $rowXml);
            }
            $lastColumn = arm_export_column(count($columns)-1);
            if (!$zip->addFromString('xl/worksheets/sheet'.($i+1).'.xml',$xml.'</sheetData><autoFilter ref="A1:'.$lastColumn.(count($values)+1).'"/></worksheet>')) throw new RuntimeException('Cannot add sheet');
        }
        $overrides = ''; $sheetXml = ''; $relationships = '';
        foreach ($sheetNames as $i => $name) {
            $num = $i + 1;
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$num.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetXml .= '<sheet name="'.htmlspecialchars($name, ENT_QUOTES | ENT_XML1, 'UTF-8').'" sheetId="'.$num.'" r:id="rId'.$num.'"/>';
            $relationships .= '<Relationship Id="rId'.$num.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$num.'.xml"/>';
        }
        $relationships .= '<Relationship Id="rId'.(count($sheetNames)+1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$overrides.'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheetXml.'</sheets></workbook>',
            'xl/styles.xml' => acal_monitor_xlsx_styles(),
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationships.'</Relationships>'
        ];
        foreach ($parts as $name => $xml) if (!$zip->addFromString($name,$xml)) throw new RuntimeException('Cannot write workbook');
        if (!$zip->close()) throw new RuntimeException('Cannot finish workbook');
        return $path;
    } catch (Throwable $e) { $zip->close(); @unlink($path); throw $e; }
}

function acal_monitor_xlsx_styles() {
    $fills = ['', 'FF1F4E78', 'FFFFFFFF', 'FFF2F6FA', 'FFE4EDF7', 'FFDCEBFF', 'FFFFF0C2', 'FFE8DDF7', 'FFDDF2DF', 'FFE2EEF7'];
    $xml = '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FF17365D"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="11"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
    foreach (array_slice($fills, 1) as $color) $xml .= '<fill><patternFill patternType="solid"><fgColor rgb="'.$color.'"/><bgColor indexed="64"/></patternFill></fill>';
    $xml .= '</fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="10"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
    for ($style = 1; $style <= 9; $style++) {
        $font = $style === 1 ? 1 : ($style >= 4 ? 2 : 0);
        $xml .= '<xf numFmtId="0" fontId="'.$font.'" fillId="'.($style+1).'" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>';
    }
    return $xml.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
}
