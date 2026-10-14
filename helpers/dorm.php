<?php
/* V2.620: Dorm module (Admin Office). Brindisi first; every table carries dorm_code so other dorms plug in later.
 * Schema, native XLSX reader (ZipArchive + SimpleXML, no PhpSpreadsheet), import preview / commit / undo,
 * and the aggregations behind the Dorm dashboard. Nothing here touches Audit (Charges / Adjustment) code. */

if (!function_exists('dorm_h')) {
    function dorm_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

if (!function_exists('dorm_catalog')) {
    /* Dorms shown on the Dorm page. Only active ones open; the rest are "coming soon". */
    function dorm_catalog()
    {
        return [
            'BRINDISI' => ['name' => 'Brindisi', 'active' => true],
        ];
    }
}

if (!function_exists('dorm_month_names')) {
    function dorm_month_names()
    {
        return [1 => 'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];
    }
}

if (!function_exists('dorm_month_from_text')) {
    function dorm_month_from_text($text)
    {
        $text = strtoupper(trim((string) $text));
        if ($text === '') return 0;
        foreach (dorm_month_names() as $number => $name) {
            if ($text === $name || $text === substr($name, 0, 3) || ($text === 'SEPT' && $number === 9)) return $number;
        }
        return 0;
    }
}

if (!function_exists('dorm_table_exists')) {
    function dorm_table_exists($conn, $table)
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $result = @mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('dorm_ensure_schema')) {
    function dorm_ensure_schema($conn)
    {
        $tables = [
            "CREATE TABLE IF NOT EXISTS dorm_beds (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dorm_code VARCHAR(30) NOT NULL,
                report_year SMALLINT NOT NULL,
                floor_label VARCHAR(20) NOT NULL,
                room_label VARCHAR(20) NOT NULL,
                bed_seq SMALLINT NOT NULL,
                gender VARCHAR(20) NOT NULL DEFAULT '',
                bed_type VARCHAR(20) NOT NULL DEFAULT '',
                renter_name VARCHAR(160) NOT NULL DEFAULT '',
                permanent_address VARCHAR(255) NOT NULL DEFAULT '',
                work_address VARCHAR(255) NOT NULL DEFAULT '',
                contact_no VARCHAR(40) NOT NULL DEFAULT '',
                email VARCHAR(190) NOT NULL DEFAULT '',
                emergency_name VARCHAR(160) NOT NULL DEFAULT '',
                emergency_contact_no VARCHAR(40) NOT NULL DEFAULT '',
                emergency_relationship VARCHAR(60) NOT NULL DEFAULT '',
                rental_amount DECIMAL(12,2) NULL,
                electric_amount DECIMAL(12,2) NULL,
                move_in_date DATE NULL,
                move_in_text VARCHAR(60) NOT NULL DEFAULT '',
                move_out_date DATE NULL,
                move_out_text VARCHAR(60) NOT NULL DEFAULT '',
                status VARCHAR(12) NOT NULL DEFAULT 'VACANT',
                row_hash CHAR(32) NOT NULL DEFAULT '',
                batch_id INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_dorm_bed (dorm_code, report_year, floor_label, room_label, bed_seq),
                KEY idx_dorm_bed_status (dorm_code, report_year, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS dorm_bed_payments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dorm_code VARCHAR(30) NOT NULL,
                report_year SMALLINT NOT NULL,
                floor_label VARCHAR(20) NOT NULL,
                room_label VARCHAR(20) NOT NULL,
                bed_seq SMALLINT NOT NULL,
                pay_month TINYINT NOT NULL,
                amount DECIMAL(12,2) NOT NULL,
                batch_id INT NULL,
                UNIQUE KEY uq_dorm_payment (dorm_code, report_year, floor_label, room_label, bed_seq, pay_month)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS dorm_collections (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dorm_code VARCHAR(30) NOT NULL,
                report_year SMALLINT NOT NULL,
                pay_month TINYINT NOT NULL,
                quarter_no TINYINT NOT NULL,
                amount DECIMAL(14,2) NOT NULL,
                batch_id INT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_dorm_collection (dorm_code, report_year, pay_month)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS dorm_import_batches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dorm_code VARCHAR(30) NOT NULL,
                report_year SMALLINT NOT NULL,
                original_name VARCHAR(255) NOT NULL DEFAULT '',
                stored_path VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(12) NOT NULL DEFAULT 'PREVIEW',
                summary_json MEDIUMTEXT NULL,
                payload_json LONGTEXT NULL,
                undo_json LONGTEXT NULL,
                created_by INT NULL,
                created_by_name VARCHAR(160) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                committed_at DATETIME NULL,
                undone_at DATETIME NULL,
                KEY idx_dorm_batch (dorm_code, report_year, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS dorm_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dorm_code VARCHAR(30) NOT NULL,
                action VARCHAR(40) NOT NULL,
                detail VARCHAR(255) NOT NULL DEFAULT '',
                user_id INT NULL,
                user_name VARCHAR(160) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($tables as $sql) {
            if (!mysqli_query($conn, $sql)) throw new RuntimeException('Unable to prepare Dorm tables: ' . mysqli_error($conn));
        }
    }
}

if (!function_exists('dorm_schema_ready')) {
    function dorm_schema_ready($conn)
    {
        foreach (['dorm_beds', 'dorm_bed_payments', 'dorm_collections', 'dorm_import_batches', 'dorm_logs'] as $table) {
            if (!dorm_table_exists($conn, $table)) return false;
        }
        return true;
    }
}

if (!function_exists('dorm_rows')) {
    function dorm_rows($conn, $sql)
    {
        $out = [];
        $result = mysqli_query($conn, $sql);
        if (!$result) throw new RuntimeException('Dorm query failed: ' . mysqli_error($conn));
        while ($row = mysqli_fetch_assoc($result)) $out[] = $row;
        mysqli_free_result($result);
        return $out;
    }
}

if (!function_exists('dorm_q')) {
    function dorm_q($conn, $value) { return "'" . mysqli_real_escape_string($conn, (string) $value) . "'"; }
}

/* ---------------------------------------------------------------- XLSX reading */

if (!function_exists('dorm_xlsx_shared_strings')) {
    function dorm_xlsx_shared_strings($zip)
    {
        $out = [];
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) return $out;
        $doc = @simplexml_load_string($xml);
        if (!$doc) return $out;
        foreach ($doc->si as $si) {
            $text = '';
            if (isset($si->t)) $text = (string) $si->t;
            foreach ($si->r as $run) $text .= (string) $run->t;
            $out[] = $text;
        }
        return $out;
    }
}

if (!function_exists('dorm_xlsx_sheet_map')) {
    /* Sheet name (upper-case, trimmed) => zip path. Hidden sheets are included on purpose. */
    function dorm_xlsx_sheet_map($zip)
    {
        $workbook = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $rels = @simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        if (!$workbook || !$rels) throw new RuntimeException('The workbook structure could not be read.');
        $targets = [];
        foreach ($rels->Relationship as $rel) {
            $target = (string) $rel['Target'];
            $targets[(string) $rel['Id']] = $target !== '' && $target[0] === '/' ? ltrim($target, '/') : 'xl/' . $target;
        }
        $map = [];
        foreach ($workbook->sheets->sheet as $sheet) {
            $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string) ($attrs['id'] ?? '');
            if ($rid !== '' && isset($targets[$rid])) $map[strtoupper(trim((string) $sheet['name']))] = $targets[$rid];
        }
        return $map;
    }
}

if (!function_exists('dorm_xlsx_col_letters')) {
    function dorm_xlsx_col_letters($ref) { return preg_replace('/\d+/', '', (string) $ref); }
}

if (!function_exists('dorm_xlsx_read_sheet')) {
    /* Returns [rowNumber => [COLUMN => value]]. Empty cells are left out. Numbers stay numeric. */
    function dorm_xlsx_read_sheet($zip, $path, $shared)
    {
        $raw = $zip->getFromName($path);
        if ($raw === false) throw new RuntimeException('A sheet could not be read from the workbook.');
        $doc = @simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        if (!$doc) throw new RuntimeException('A sheet in the workbook is not valid.');
        $rows = [];
        foreach ($doc->sheetData->row as $row) {
            $number = (int) $row['r'];
            foreach ($row->c as $cell) {
                $type = (string) $cell['t'];
                $value = null;
                if ($type === 'inlineStr') {
                    $value = (string) $cell->is->t;
                    if ($value === '' && isset($cell->is->r)) { foreach ($cell->is->r as $run) $value .= (string) $run->t; }
                } elseif (isset($cell->v)) {
                    $v = (string) $cell->v;
                    if ($type === 's') $value = $shared[(int) $v] ?? '';
                    elseif ($type === 'str' || $type === 'e') $value = $v;
                    elseif ($type === 'b') $value = $v === '1' ? 'TRUE' : 'FALSE';
                    else $value = is_numeric($v) ? $v + 0 : $v;
                }
                if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) continue;
                $rows[$number][dorm_xlsx_col_letters($cell['r'])] = is_string($value) ? trim($value) : $value;
            }
        }
        return $rows;
    }
}

if (!function_exists('dorm_text')) {
    function dorm_text($value)
    {
        if ($value === null) return '';
        if (is_float($value) || is_int($value)) return rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }
}

if (!function_exists('dorm_phone')) {
    /* Contact numbers arrive as floats (9.5E9). Return the digits with the leading 0 restored. */
    function dorm_phone($value)
    {
        if ($value === null || $value === '') return '';
        if (is_int($value) || is_float($value)) {
            $digits = sprintf('%.0f', $value);
            return strlen($digits) === 10 && $digits[0] === '9' ? '0' . $digits : $digits;
        }
        return dorm_text($value);
    }
}

if (!function_exists('dorm_money')) {
    function dorm_money($value)
    {
        if ($value === null || $value === '') return null;
        if (is_int($value) || is_float($value)) return round((float) $value, 2);
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value);
        return $clean !== '' && is_numeric($clean) ? round((float) $clean, 2) : null;
    }
}

if (!function_exists('dorm_date')) {
    /* Excel serial or text such as "OCTOBER 2.2026" => [Y-m-d|null, original text]. */
    function dorm_date($value)
    {
        if ($value === null || $value === '') return [null, ''];
        if (is_int($value) || is_float($value)) {
            $n = (float) $value;
            if ($n > 20000 && $n < 80000) return [gmdate('Y-m-d', (int) round(($n - 25569) * 86400)), ''];
            return [null, dorm_text($value)];
        }
        $text = dorm_text($value);
        if (preg_match('/^([A-Za-z]+)\s+(\d{1,2})[\.,\s\-\/]+(\d{4})$/', $text, $m) && dorm_month_from_text($m[1]) > 0) {
            $month = dorm_month_from_text($m[1]);
            if (checkdate($month, (int) $m[2], (int) $m[3])) return [sprintf('%04d-%02d-%02d', $m[3], $month, $m[2]), $text];
        }
        $time = strtotime($text);
        if ($time !== false && $time > 0) return [gmdate('Y-m-d', $time), $text];
        return [null, $text];
    }
}

if (!function_exists('dorm_parse_workbook')) {
    /* Reads RENTER LIST and PAYMENT REPORT (hidden sheets included). Pivot / report sheets are ignored. */
    function dorm_parse_workbook($path, $year)
    {
        if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) throw new RuntimeException('Excel import needs PHP ZipArchive and SimpleXML.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('Unable to open the workbook.');
        $warnings = [];
        try {
            $shared = dorm_xlsx_shared_strings($zip);
            $sheets = dorm_xlsx_sheet_map($zip);
            if (!isset($sheets['RENTER LIST'])) throw new RuntimeException('The sheet "RENTER LIST" was not found in this workbook.');
            $renter = dorm_xlsx_read_sheet($zip, $sheets['RENTER LIST'], $shared);
            $payment = isset($sheets['PAYMENT REPORT']) ? dorm_xlsx_read_sheet($zip, $sheets['PAYMENT REPORT'], $shared) : [];
        } finally {
            $zip->close();
        }
        if (!isset($sheets['PAYMENT REPORT'])) $warnings[] = 'The sheet "PAYMENT REPORT" was not found, so no monthly collections were imported.';

        // ---- RENTER LIST: find the header row, then map columns by header text.
        $headerRow = 0;
        foreach ($renter as $number => $cells) {
            if ($number > 8) break;
            $upper = array_map(function ($v) { return strtoupper(dorm_text($v)); }, $cells);
            if (in_array('FLOOR', $upper, true) && in_array('ROOM ASSIGNMENT', $upper, true)) { $headerRow = $number; break; }
        }
        if ($headerRow === 0) throw new RuntimeException('The RENTER LIST header row (FLOOR, ROOM ASSIGNMENT ...) was not found.');
        $cols = [];
        $contactSeen = 0;
        $monthCols = [];
        foreach ($renter[$headerRow] as $letter => $label) {
            $key = strtoupper(dorm_text($label));
            if ($key === 'FLOOR') $cols['floor'] = $letter;
            elseif ($key === 'ROOM ASSIGNMENT') $cols['room'] = $letter;
            elseif ($key === 'GENDER') $cols['gender'] = $letter;
            elseif ($key === 'RENTER NAME') $cols['name'] = $letter;
            elseif ($key === 'BED ASSIGNMENT') $cols['bed'] = $letter;
            elseif ($key === 'PERMANENT ADDRESS') $cols['perm'] = $letter;
            elseif ($key === 'WORK ADDRESS') $cols['work'] = $letter;
            elseif ($key === 'CONTACT NUMBER') { $contactSeen++; $cols[$contactSeen === 1 ? 'contact' : 'em_contact'] = $letter; }
            elseif ($key === 'EMAIL NUMBER' || $key === 'EMAIL') $cols['email'] = $letter;
            elseif ($key === 'NAME') $cols['em_name'] = $letter;
            elseif ($key === 'RELATIONSHIP') $cols['em_rel'] = $letter;
            elseif ($key === 'RENTAL AMOUNT') $cols['rent'] = $letter;
            elseif ($key === 'ELRCTRIC' || $key === 'ELECTRIC' || $key === 'ELECTRICITY') $cols['electric'] = $letter;
            elseif ($key === 'MOVE IN DATE') $cols['in'] = $letter;
            elseif ($key === 'MOVE OUT DATE') $cols['out'] = $letter;
            elseif (dorm_month_from_text($key) > 0 && isset($cols['out'])) $monthCols[dorm_month_from_text($key)] = $letter;
        }
        foreach (['floor', 'room', 'name'] as $required) {
            if (!isset($cols[$required])) throw new RuntimeException('RENTER LIST is missing the ' . strtoupper($required) . ' column.');
        }
        $get = function ($cells, $key) use ($cols) { return isset($cols[$key]) ? ($cells[$cols[$key]] ?? null) : null; };

        $beds = [];
        $payments = [];
        $seq = [];
        $badDates = 0;
        $badPayments = 0;
        ksort($renter);
        foreach ($renter as $number => $cells) {
            if ($number <= $headerRow) continue;
            $floor = strtoupper(dorm_text($get($cells, 'floor')));
            $room = strtoupper(dorm_text($get($cells, 'room')));
            if ($floor === '' && $room === '') continue;
            if ($floor === '' || $room === '') { $warnings[] = 'Row ' . $number . ' has no floor or room and was skipped.'; continue; }
            $k = $floor . '|' . $room;
            $seq[$k] = ($seq[$k] ?? 0) + 1;
            [$in, $inText] = dorm_date($get($cells, 'in'));
            [$out, $outText] = dorm_date($get($cells, 'out'));
            if ($in === null && $inText !== '') $badDates++;
            if ($out === null && $outText !== '') $badDates++;
            $name = dorm_text($get($cells, 'name'));
            $bed = [
                'floor' => $floor, 'room' => $room, 'seq' => $seq[$k],
                'gender' => strtoupper(dorm_text($get($cells, 'gender'))),
                'bed_type' => strtoupper(dorm_text($get($cells, 'bed'))),
                'name' => $name,
                'perm' => dorm_text($get($cells, 'perm')),
                'work' => dorm_text($get($cells, 'work')),
                'contact' => dorm_phone($get($cells, 'contact')),
                'email' => dorm_text($get($cells, 'email')),
                'em_name' => dorm_text($get($cells, 'em_name')),
                'em_contact' => dorm_phone($get($cells, 'em_contact')),
                'em_rel' => dorm_text($get($cells, 'em_rel')),
                'rent' => dorm_money($get($cells, 'rent')),
                'electric' => dorm_money($get($cells, 'electric')),
                'in' => $in, 'in_text' => $in === null ? $inText : '',
                'out' => $out, 'out_text' => $out === null ? $outText : '',
                'status' => ($name !== '' && $out === null && $outText === '') ? 'OCCUPIED' : 'VACANT',
                'source_row' => $number,
            ];
            $bed['hash'] = md5(json_encode(array_diff_key($bed, ['source_row' => 1]), JSON_UNESCAPED_UNICODE));
            $beds[] = $bed;
            foreach ($monthCols as $month => $letter) {
                $raw = $cells[$letter] ?? null;
                if ($raw === null || $raw === '') continue;
                $amount = dorm_money($raw);
                if ($amount === null) { $badPayments++; continue; }
                $payments[] = ['floor' => $floor, 'room' => $room, 'seq' => $seq[$k], 'month' => $month, 'amount' => $amount];
            }
        }
        if (!$beds) throw new RuntimeException('RENTER LIST has no bed rows.');
        if ($badDates > 0) $warnings[] = $badDates . ' move-in / move-out value(s) could not be read as dates; the original text was kept.';
        if ($badPayments > 0) $warnings[] = $badPayments . ' monthly payment cell(s) were not numbers and were left out.';

        // ---- PAYMENT REPORT: QUARTER | MONTH | TOTAL COLLECTED AMOUNT (only columns A-C of the top table).
        $collections = [];
        $payHeader = 0;
        $payCols = [];
        foreach ($payment as $number => $cells) {
            if ($number > 8) break;
            foreach ($cells as $letter => $label) {
                $key = strtoupper(dorm_text($label));
                if ($key === 'MONTH') $payCols['month'] = $letter;
                elseif ($key === 'TOTAL COLLECTED AMOUNT' && !isset($payCols['amount'])) $payCols['amount'] = $letter;
            }
            if (isset($payCols['month'], $payCols['amount'])) { $payHeader = $number; break; }
        }
        if ($payment && $payHeader === 0) $warnings[] = 'PAYMENT REPORT has no MONTH / TOTAL COLLECTED AMOUNT header, so no collections were imported.';
        if ($payHeader > 0) {
            ksort($payment);
            foreach ($payment as $number => $cells) {
                if ($number <= $payHeader) continue;
                $month = dorm_month_from_text($cells[$payCols['month']] ?? '');
                if ($month === 0) continue;
                $amount = dorm_money($cells[$payCols['amount']] ?? null);
                if ($amount === null) { $warnings[] = 'PAYMENT REPORT row ' . $number . ' has no amount and was skipped.'; continue; }
                $collections[$month] = ['month' => $month, 'quarter' => (int) ceil($month / 3), 'amount' => $amount];
            }
            ksort($collections);
        }
        return ['year' => (int) $year, 'beds' => $beds, 'payments' => $payments, 'collections' => array_values($collections), 'warnings' => $warnings];
    }
}

/* ---------------------------------------------------------------- Import batches */

if (!function_exists('dorm_save_import_upload')) {
    function dorm_save_import_upload($field = 'import_file')
    {
        if (empty($_FILES[$field]) || empty($_FILES[$field]['name'])) throw new Exception('Select the Brindisi Excel (XLSX) file.');
        $f = $_FILES[$field];
        $info = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], 'Dorm Excel file');
        if (!$info || strtolower($info['extension']) !== 'xlsx') throw new Exception('Only XLSX files are supported.');
        $dir = __DIR__ . '/../uploads/dorm_imports';
        ordesk_ensure_upload_dir($dir);
        $safe = 'DORM-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.xlsx';
        $target = $dir . '/' . $safe;
        if (!move_uploaded_file($f['tmp_name'], $target)) throw new Exception('Unable to save the Excel file.');
        return [$info['original_name'], 'uploads/dorm_imports/' . $safe, $target];
    }
}

if (!function_exists('dorm_existing_state')) {
    function dorm_existing_state($conn, $dorm, $year)
    {
        $d = dorm_q($conn, $dorm);
        $year = (int) $year;
        $beds = [];
        foreach (dorm_rows($conn, "SELECT floor_label, room_label, bed_seq, row_hash FROM dorm_beds WHERE dorm_code={$d} AND report_year={$year}") as $r) {
            $beds[$r['floor_label'] . '|' . $r['room_label'] . '|' . $r['bed_seq']] = $r['row_hash'];
        }
        $collections = [];
        foreach (dorm_rows($conn, "SELECT pay_month, amount FROM dorm_collections WHERE dorm_code={$d} AND report_year={$year}") as $r) {
            $collections[(int) $r['pay_month']] = (float) $r['amount'];
        }
        return [$beds, $collections];
    }
}

if (!function_exists('dorm_create_batch')) {
    function dorm_create_batch($conn, $dorm, $year, $original, $stored, $local, $userId, $userName)
    {
        $parsed = dorm_parse_workbook($local, $year);
        [$existingBeds, $existingCollections] = dorm_existing_state($conn, $dorm, $year);
        $new = $update = $same = 0;
        foreach ($parsed['beds'] as $bed) {
            $key = $bed['floor'] . '|' . $bed['room'] . '|' . $bed['seq'];
            if (!isset($existingBeds[$key])) $new++;
            elseif ($existingBeds[$key] !== $bed['hash']) $update++;
            else $same++;
        }
        $fileKeys = [];
        foreach ($parsed['beds'] as $bed) $fileKeys[$bed['floor'] . '|' . $bed['room'] . '|' . $bed['seq']] = true;
        $bedsRemove = count(array_diff_key($existingBeds, $fileKeys));
        $fileMonths = array_column($parsed['collections'], 'month');
        $collectionsRemove = $fileMonths ? count(array_diff(array_keys($existingCollections), $fileMonths)) : 0;
        $cNew = $cUpdate = $cSame = 0;
        foreach ($parsed['collections'] as $c) {
            if (!isset($existingCollections[$c['month']])) $cNew++;
            elseif (abs($existingCollections[$c['month']] - $c['amount']) > 0.004) $cUpdate++;
            else $cSame++;
        }
        $occupied = count(array_filter($parsed['beds'], function ($b) { return $b['status'] === 'OCCUPIED'; }));
        $summary = [
            'beds' => count($parsed['beds']), 'occupied' => $occupied, 'vacant' => count($parsed['beds']) - $occupied,
            'beds_new' => $new, 'beds_update' => $update, 'beds_same' => $same, 'beds_remove' => $bedsRemove, 'collections_remove' => $collectionsRemove,
            'collections' => count($parsed['collections']), 'collections_new' => $cNew, 'collections_update' => $cUpdate, 'collections_same' => $cSame,
            'collected_total' => round(array_sum(array_column($parsed['collections'], 'amount')), 2),
            'payments' => count($parsed['payments']),
            'warnings' => $parsed['warnings'],
        ];
        $summaryJson = json_encode($summary, JSON_UNESCAPED_UNICODE);
        $payloadJson = json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($payloadJson === false) throw new RuntimeException('The workbook contains text that could not be stored.');
        $stmt = mysqli_prepare($conn, "INSERT INTO dorm_import_batches (dorm_code, report_year, original_name, stored_path, status, summary_json, payload_json, created_by, created_by_name) VALUES (?,?,?,?, 'PREVIEW', ?,?,?,?)");
        $year = (int) $year;
        $userId = (int) $userId;
        mysqli_stmt_bind_param($stmt, 'sissssis', $dorm, $year, $original, $stored, $summaryJson, $payloadJson, $userId, $userName);
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Unable to save the import preview.');
        $id = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        return $id;
    }
}

if (!function_exists('dorm_get_batch')) {
    function dorm_get_batch($conn, $id, $withPayload = false)
    {
        $id = (int) $id;
        $cols = 'id, dorm_code, report_year, original_name, status, summary_json, created_by_name, created_at, committed_at, undone_at' . ($withPayload ? ', payload_json' : '');
        $rows = dorm_rows($conn, "SELECT {$cols} FROM dorm_import_batches WHERE id={$id} LIMIT 1");
        return $rows[0] ?? null;
    }
}

if (!function_exists('dorm_log')) {
    function dorm_log($conn, $dorm, $action, $detail, $userId, $userName)
    {
        $stmt = mysqli_prepare($conn, 'INSERT INTO dorm_logs (dorm_code, action, detail, user_id, user_name) VALUES (?,?,?,?,?)');
        $userId = (int) $userId;
        $detail = mb_substr((string) $detail, 0, 250);
        mysqli_stmt_bind_param($stmt, 'sssis', $dorm, $action, $detail, $userId, $userName);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('dorm_snapshot_year')) {
    function dorm_snapshot_year($conn, $dorm, $year)
    {
        $d = dorm_q($conn, $dorm);
        $year = (int) $year;
        return [
            'beds' => dorm_rows($conn, "SELECT * FROM dorm_beds WHERE dorm_code={$d} AND report_year={$year}"),
            'payments' => dorm_rows($conn, "SELECT * FROM dorm_bed_payments WHERE dorm_code={$d} AND report_year={$year}"),
            'collections' => dorm_rows($conn, "SELECT * FROM dorm_collections WHERE dorm_code={$d} AND report_year={$year}"),
        ];
    }
}

if (!function_exists('dorm_insert_bed')) {
    function dorm_insert_bed($conn, $dorm, $year, $b, $batchId)
    {
        $sql = "INSERT INTO dorm_beds (dorm_code, report_year, floor_label, room_label, bed_seq, gender, bed_type, renter_name, permanent_address, work_address, contact_no, email, emergency_name, emergency_contact_no, emergency_relationship, rental_amount, electric_amount, move_in_date, move_in_text, move_out_date, move_out_text, status, row_hash, batch_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE gender=VALUES(gender), bed_type=VALUES(bed_type), renter_name=VALUES(renter_name), permanent_address=VALUES(permanent_address), work_address=VALUES(work_address), contact_no=VALUES(contact_no), email=VALUES(email), emergency_name=VALUES(emergency_name), emergency_contact_no=VALUES(emergency_contact_no), emergency_relationship=VALUES(emergency_relationship), rental_amount=VALUES(rental_amount), electric_amount=VALUES(electric_amount), move_in_date=VALUES(move_in_date), move_in_text=VALUES(move_in_text), move_out_date=VALUES(move_out_date), move_out_text=VALUES(move_out_text), status=VALUES(status), row_hash=VALUES(row_hash), batch_id=VALUES(batch_id)";
        $stmt = mysqli_prepare($conn, $sql);
        $year = (int) $year;
        $batchId = (int) $batchId;
        $rent = $b['rent'] ?? null;
        $electric = $b['electric'] ?? null;
        mysqli_stmt_bind_param($stmt, 'sissi' . 'ssssssssss' . 'dd' . 'ssssss' . 'i',
            $dorm, $year, $b['floor'], $b['room'], $b['seq'], $b['gender'], $b['bed_type'], $b['name'], $b['perm'], $b['work'],
            $b['contact'], $b['email'], $b['em_name'], $b['em_contact'], $b['em_rel'], $rent, $electric,
            $b['in'], $b['in_text'], $b['out'], $b['out_text'], $b['status'], $b['hash'], $batchId);
        if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Bed save failed: ' . $e); }
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('dorm_commit_batch')) {
    function dorm_commit_batch($conn, $id, $userId, $userName)
    {
        $batch = dorm_get_batch($conn, $id, true);
        if (!$batch) throw new RuntimeException('Import not found.');
        if ($batch['status'] !== 'PREVIEW') throw new RuntimeException('This import was already ' . strtolower($batch['status']) . '.');
        $payload = json_decode((string) $batch['payload_json'], true);
        if (!is_array($payload)) throw new RuntimeException('The import preview is unreadable. Upload the file again.');
        $dorm = $batch['dorm_code'];
        $year = (int) $batch['report_year'];
        $undo = json_encode(dorm_snapshot_year($conn, $dorm, $year), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        mysqli_begin_transaction($conn);
        try {
            $d = dorm_q($conn, $dorm);
            // Replace, not merge: beds, per-bed payments and collection months that are not in this file are removed.
            $keep = [];
            foreach ($payload['beds'] as $bed) { dorm_insert_bed($conn, $dorm, $year, $bed, $id); $keep[$bed['floor'] . '|' . $bed['room'] . '|' . $bed['seq']] = true; }
            foreach (dorm_rows($conn, "SELECT id, floor_label, room_label, bed_seq FROM dorm_beds WHERE dorm_code={$d} AND report_year={$year}") as $old) {
                if (!isset($keep[$old['floor_label'] . '|' . $old['room_label'] . '|' . $old['bed_seq']])) mysqli_query($conn, 'DELETE FROM dorm_beds WHERE id=' . (int) $old['id']);
            }
            mysqli_query($conn, "DELETE FROM dorm_bed_payments WHERE dorm_code={$d} AND report_year={$year}");
            $stmt = mysqli_prepare($conn, 'INSERT INTO dorm_bed_payments (dorm_code, report_year, floor_label, room_label, bed_seq, pay_month, amount, batch_id) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount), batch_id=VALUES(batch_id)');
            $batchId = (int) $id;
            foreach ($payload['payments'] as $p) {
                mysqli_stmt_bind_param($stmt, 'sissiidi', $dorm, $year, $p['floor'], $p['room'], $p['seq'], $p['month'], $p['amount'], $batchId);
                mysqli_stmt_execute($stmt);
            }
            mysqli_stmt_close($stmt);
            $stmt = mysqli_prepare($conn, 'INSERT INTO dorm_collections (dorm_code, report_year, pay_month, quarter_no, amount, batch_id) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE quarter_no=VALUES(quarter_no), amount=VALUES(amount), batch_id=VALUES(batch_id)');
            foreach ($payload['collections'] as $c) {
                mysqli_stmt_bind_param($stmt, 'siiidi', $dorm, $year, $c['month'], $c['quarter'], $c['amount'], $batchId);
                mysqli_stmt_execute($stmt);
            }
            mysqli_stmt_close($stmt);
            if ($payload['collections']) {
                $months = array_map('intval', array_column($payload['collections'], 'month'));
                mysqli_query($conn, "DELETE FROM dorm_collections WHERE dorm_code={$d} AND report_year={$year} AND pay_month NOT IN (" . implode(',', $months) . ')');
            }
            $upd = mysqli_prepare($conn, "UPDATE dorm_import_batches SET status='COMMITTED', undo_json=?, committed_at=NOW(), payload_json=NULL WHERE id=?");
            $batchId = (int) $id;
            mysqli_stmt_bind_param($upd, 'si', $undo, $batchId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            dorm_log($conn, $dorm, 'IMPORT_COMMIT', 'Batch #' . $id . ' · ' . $year . ' · ' . count($payload['beds']) . ' beds, ' . count($payload['collections']) . ' collection months', $userId, $userName);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('dorm_undo_batch')) {
    /* Restores the dorm + year to how it was just before this batch. Only the latest committed batch can be undone. */
    function dorm_undo_batch($conn, $id, $userId, $userName)
    {
        $id = (int) $id;
        $rows = dorm_rows($conn, "SELECT id, dorm_code, report_year, status, undo_json FROM dorm_import_batches WHERE id={$id} LIMIT 1");
        $batch = $rows[0] ?? null;
        if (!$batch || $batch['status'] !== 'COMMITTED') throw new RuntimeException('Only a committed import can be undone.');
        $d = dorm_q($conn, $batch['dorm_code']);
        $year = (int) $batch['report_year'];
        $later = dorm_rows($conn, "SELECT id FROM dorm_import_batches WHERE dorm_code={$d} AND report_year={$year} AND status='COMMITTED' AND id>{$id} LIMIT 1");
        if ($later) throw new RuntimeException('A newer import exists for this year. Undo that one first.');
        $snap = json_decode((string) $batch['undo_json'], true);
        if (!is_array($snap)) throw new RuntimeException('No undo information was saved for this import.');
        mysqli_begin_transaction($conn);
        try {
            foreach (['dorm_beds', 'dorm_bed_payments', 'dorm_collections'] as $table) {
                mysqli_query($conn, "DELETE FROM {$table} WHERE dorm_code={$d} AND report_year={$year}");
            }
            foreach (['beds' => 'dorm_beds', 'payments' => 'dorm_bed_payments', 'collections' => 'dorm_collections'] as $key => $table) {
                foreach ((array) ($snap[$key] ?? []) as $row) {
                    unset($row['id'], $row['updated_at'], $row['created_at']);
                    $cols = [];
                    $vals = [];
                    foreach ($row as $col => $val) {
                        $cols[] = '`' . preg_replace('/[^a-z_]/', '', $col) . '`';
                        $vals[] = $val === null ? 'NULL' : dorm_q($conn, $val);
                    }
                    if ($cols && !mysqli_query($conn, "INSERT INTO {$table} (" . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')')) {
                        throw new RuntimeException('Undo failed: ' . mysqli_error($conn));
                    }
                }
            }
            mysqli_query($conn, "UPDATE dorm_import_batches SET status='UNDONE', undone_at=NOW() WHERE id={$id}");
            dorm_log($conn, $batch['dorm_code'], 'IMPORT_UNDO', 'Batch #' . $id . ' · ' . $year, $userId, $userName);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('dorm_discard_batch')) {
    function dorm_discard_batch($conn, $id)
    {
        $id = (int) $id;
        mysqli_query($conn, "DELETE FROM dorm_import_batches WHERE id={$id} AND status='PREVIEW'");
    }
}

/* ---------------------------------------------------------------- Dashboard queries */

if (!function_exists('dorm_list_param')) {
    function dorm_list_param($raw, $upper = true)
    {
        if ($raw === null || $raw === '') return [];
        if (!is_array($raw)) $raw = [$raw];
        $out = [];
        foreach ($raw as $v) {
            if (is_array($v)) continue;
            $v = trim((string) $v);
            if ($v === '') continue;
            $out[] = $upper ? strtoupper($v) : $v;
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('dorm_years')) {
    function dorm_years($conn, $dorm)
    {
        $d = dorm_q($conn, $dorm);
        $years = [];
        foreach (dorm_rows($conn, "SELECT DISTINCT report_year FROM dorm_beds WHERE dorm_code={$d} UNION SELECT DISTINCT report_year FROM dorm_collections WHERE dorm_code={$d}") as $r) $years[] = (int) $r['report_year'];
        rsort($years);
        return $years;
    }
}

if (!function_exists('dorm_filter_state')) {
    /* year, floors, rooms, genders, beds (UPPER/LOWER), months (1-12), quarters (1-4). */
    function dorm_filter_state($conn, $dorm, array $query)
    {
        $years = dorm_years($conn, $dorm);
        $year = (int) ($query['year'] ?? 0);
        if (!in_array($year, $years, true)) $year = $years[0] ?? (int) date('Y');
        $months = array_values(array_filter(array_map('intval', dorm_list_param($query['months'] ?? [])), function ($m) { return $m >= 1 && $m <= 12; }));
        $quarters = array_values(array_filter(array_map('intval', dorm_list_param($query['quarters'] ?? [])), function ($q) { return $q >= 1 && $q <= 4; }));
        return [
            'dorm' => $dorm, 'year' => $year, 'years' => $years,
            'floors' => dorm_list_param($query['floors'] ?? []),
            'rooms' => dorm_list_param($query['rooms'] ?? []),
            'genders' => dorm_list_param($query['genders'] ?? []),
            'beds' => dorm_list_param($query['beds'] ?? []),
            'months' => array_values(array_unique($months)),
            'quarters' => array_values(array_unique($quarters)),
        ];
    }
}

if (!function_exists('dorm_in_sql')) {
    function dorm_in_sql($conn, $column, array $values)
    {
        if (!$values) return '';
        $quoted = array_map(function ($v) use ($conn) { return is_int($v) ? (string) $v : dorm_q($conn, $v); }, $values);
        return ' AND ' . $column . ' IN (' . implode(',', $quoted) . ')';
    }
}

if (!function_exists('dorm_bed_where')) {
    function dorm_bed_where($conn, array $f)
    {
        return 'dorm_code=' . dorm_q($conn, $f['dorm']) . ' AND report_year=' . (int) $f['year']
            . dorm_in_sql($conn, 'floor_label', $f['floors']) . dorm_in_sql($conn, 'room_label', $f['rooms'])
            . dorm_in_sql($conn, 'gender', $f['genders']) . dorm_in_sql($conn, 'bed_type', $f['beds']);
    }
}

if (!function_exists('dorm_effective_months')) {
    /* Months chosen directly, or via quarters; empty = every month. */
    function dorm_effective_months(array $f)
    {
        $months = $f['months'];
        foreach ($f['quarters'] as $q) { for ($m = $q * 3 - 2; $m <= $q * 3; $m++) $months[] = $m; }
        $months = array_values(array_unique($months));
        if ($f['months'] && $f['quarters']) {
            $fromQuarters = [];
            foreach ($f['quarters'] as $q) { for ($m = $q * 3 - 2; $m <= $q * 3; $m++) $fromQuarters[] = $m; }
            $months = array_values(array_intersect($f['months'], $fromQuarters));
        }
        sort($months);
        return $months;
    }
}

if (!function_exists('dorm_kpis')) {
    function dorm_kpis($conn, array $f)
    {
        $where = dorm_bed_where($conn, $f);
        $row = dorm_rows($conn, "SELECT COUNT(*) AS beds, SUM(status='OCCUPIED') AS occupied, SUM(CASE WHEN status='OCCUPIED' THEN COALESCE(rental_amount,0) ELSE 0 END) AS expected FROM dorm_beds WHERE {$where}")[0];
        $beds = (int) $row['beds'];
        $occupied = (int) $row['occupied'];
        $expected = (float) $row['expected'];
        $months = dorm_effective_months($f);
        $d = dorm_q($conn, $f['dorm']);
        $year = (int) $f['year'];
        $c = dorm_rows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS total FROM dorm_collections WHERE dorm_code={$d} AND report_year={$year}" . dorm_in_sql($conn, 'pay_month', $months))[0];
        $collected = (float) $c['total'];
        $monthsWithData = (int) $c['n'];
        $expectedPeriod = $expected * $monthsWithData;
        return [
            'beds' => $beds, 'occupied' => $occupied, 'vacant' => $beds - $occupied,
            'occupancy' => $beds > 0 ? 100 * $occupied / $beds : null,
            'expected_monthly' => $expected,
            'collected' => $monthsWithData > 0 ? $collected : null,
            'collection_months' => $monthsWithData,
            'collection_rate' => $expectedPeriod > 0 && $monthsWithData > 0 ? 100 * $collected / $expectedPeriod : null,
        ];
    }
}

if (!function_exists('dorm_group_counts')) {
    /* $column must be one of the known bed columns. Rows: label, qty (renters), sku (beds), records (vacant). */
    function dorm_group_counts($conn, array $f, $column, $sort = 'label')
    {
        $allowed = ['room_label', 'floor_label', 'gender', 'bed_type'];
        if (!in_array($column, $allowed, true)) throw new InvalidArgumentException('Unknown group.');
        $where = dorm_bed_where($conn, $f);
        $rows = dorm_rows($conn, "SELECT {$column} AS label, SUM(status='OCCUPIED') AS renters, COUNT(*) AS beds FROM dorm_beds WHERE {$where} GROUP BY {$column} ORDER BY {$column}");
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['label' => $r['label'] === '' ? 'UNSPECIFIED' : $r['label'], 'renters' => (int) $r['renters'], 'beds' => (int) $r['beds'], 'vacant' => (int) $r['beds'] - (int) $r['renters']];
        }
        return $out;
    }
}

if (!function_exists('dorm_floor_room_counts')) {
    function dorm_floor_room_counts($conn, array $f)
    {
        $where = dorm_bed_where($conn, $f);
        $rows = dorm_rows($conn, "SELECT floor_label, room_label, SUM(status='OCCUPIED') AS renters, COUNT(*) AS beds FROM dorm_beds WHERE {$where} GROUP BY floor_label, room_label ORDER BY room_label, floor_label");
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['floor' => $r['floor_label'], 'room' => $r['room_label'], 'renters' => (int) $r['renters'], 'beds' => (int) $r['beds'], 'vacant' => (int) $r['beds'] - (int) $r['renters']];
        }
        return $out;
    }
}

if (!function_exists('dorm_collection_rows')) {
    function dorm_collection_rows($conn, array $f, $expectedMonthly)
    {
        $d = dorm_q($conn, $f['dorm']);
        $year = (int) $f['year'];
        $rows = dorm_rows($conn, "SELECT pay_month, quarter_no, amount FROM dorm_collections WHERE dorm_code={$d} AND report_year={$year}" . dorm_in_sql($conn, 'pay_month', dorm_effective_months($f)) . ' ORDER BY pay_month');
        $names = dorm_month_names();
        $byMonth = [];
        $byQuarter = [];
        foreach ($rows as $r) {
            $m = (int) $r['pay_month'];
            $q = (int) $r['quarter_no'];
            $short = substr($names[$m], 0, 3);
            $byMonth[] = ['label' => $short, 'full_label' => ucfirst(strtolower($names[$m])) . ' ' . $year, 'collected' => (float) $r['amount'], 'expected' => $expectedMonthly > 0 ? $expectedMonthly : null, 'month' => $m];
            if (!isset($byQuarter[$q])) $byQuarter[$q] = ['label' => 'Q' . $q, 'full_label' => 'Quarter ' . $q . ' ' . $year, 'sub' => substr($names[$q * 3 - 2], 0, 3) . '-' . substr($names[$q * 3], 0, 3), 'collected' => 0.0, 'expected' => 0.0, 'months' => 0];
            $byQuarter[$q]['collected'] += (float) $r['amount'];
            $byQuarter[$q]['expected'] += $expectedMonthly;
            $byQuarter[$q]['months']++;
        }
        ksort($byQuarter);
        foreach ($byQuarter as &$qr) { if ($qr['expected'] <= 0) $qr['expected'] = null; }
        unset($qr);
        return [$byMonth, array_values($byQuarter)];
    }
}

if (!function_exists('dorm_move_in_rows')) {
    function dorm_move_in_rows($conn, array $f)
    {
        $where = dorm_bed_where($conn, $f);
        $year = (int) $f['year'];
        $rows = dorm_rows($conn, "SELECT MONTH(move_in_date) AS m, COUNT(*) AS n FROM dorm_beds WHERE {$where} AND status='OCCUPIED' AND move_in_date IS NOT NULL AND YEAR(move_in_date)={$year}" . dorm_in_sql($conn, 'MONTH(move_in_date)', dorm_effective_months($f)) . ' GROUP BY MONTH(move_in_date) ORDER BY m');
        $names = dorm_month_names();
        $out = [];
        foreach ($rows as $r) $out[] = ['label' => substr($names[(int) $r['m']], 0, 3), 'full_label' => ucfirst(strtolower($names[(int) $r['m']])) . ' ' . $year, 'moveins' => (int) $r['n']];
        return $out;
    }
}

if (!function_exists('dorm_filter_options')) {
    function dorm_filter_options($conn, $dorm, $year)
    {
        $d = dorm_q($conn, $dorm);
        $year = (int) $year;
        $col = function ($column) use ($conn, $d, $year) {
            $out = [];
            foreach (dorm_rows($conn, "SELECT DISTINCT {$column} AS v FROM dorm_beds WHERE dorm_code={$d} AND report_year={$year} AND {$column}<>'' ORDER BY {$column}") as $r) $out[$r['v']] = $r['v'];
            return $out;
        };
        return ['floors' => $col('floor_label'), 'rooms' => $col('room_label'), 'genders' => $col('gender'), 'beds' => $col('bed_type')];
    }
}

if (!function_exists('dorm_floor_summary')) {
    /* V2.621: beds per floor - occupied, vacant, total, plus Lower / Upper occupied and vacant.
     * Returns [rows, total]; floors follow 2ND, 3RD, 4TH order. */
    function dorm_floor_summary($conn, array $f)
    {
        $where = dorm_bed_where($conn, $f);
        $rows = dorm_rows($conn, "SELECT floor_label, COUNT(*) AS beds, SUM(status='OCCUPIED') AS occ,
            SUM(bed_type='LOWER') AS lower_beds, SUM(bed_type='LOWER' AND status='OCCUPIED') AS lower_occ,
            SUM(bed_type='UPPER') AS upper_beds, SUM(bed_type='UPPER' AND status='OCCUPIED') AS upper_occ
            FROM dorm_beds WHERE {$where} GROUP BY floor_label ORDER BY FIELD(floor_label,'2ND','3RD','4TH'), floor_label");
        $keys = ['beds', 'occupied', 'vacant', 'lower_occupied', 'lower_vacant', 'upper_occupied', 'upper_vacant'];
        $total = array_fill_keys($keys, 0);
        $out = [];
        foreach ($rows as $r) {
            $row = [
                'floor' => $r['floor_label'] === '' ? 'UNSPECIFIED' : $r['floor_label'],
                'beds' => (int) $r['beds'], 'occupied' => (int) $r['occ'], 'vacant' => (int) $r['beds'] - (int) $r['occ'],
                'lower_occupied' => (int) $r['lower_occ'], 'lower_vacant' => (int) $r['lower_beds'] - (int) $r['lower_occ'],
                'upper_occupied' => (int) $r['upper_occ'], 'upper_vacant' => (int) $r['upper_beds'] - (int) $r['upper_occ'],
            ];
            foreach ($keys as $k) $total[$k] += $row[$k];
            $out[] = $row;
        }
        return [$out, $total];
    }
}

if (!function_exists('dorm_year_counts')) {
    /* What is stored per year, for the delete box on the Import page. */
    function dorm_year_counts($conn, $dorm)
    {
        $d = dorm_q($conn, $dorm);
        $out = [];
        foreach (dorm_rows($conn, "SELECT report_year, COUNT(*) AS beds, SUM(status='OCCUPIED') AS occupied FROM dorm_beds WHERE dorm_code={$d} GROUP BY report_year") as $r) {
            $out[(int) $r['report_year']] = ['beds' => (int) $r['beds'], 'occupied' => (int) $r['occupied'], 'months' => 0];
        }
        foreach (dorm_rows($conn, "SELECT report_year, COUNT(*) AS n FROM dorm_collections WHERE dorm_code={$d} GROUP BY report_year") as $r) {
            $y = (int) $r['report_year'];
            if (!isset($out[$y])) $out[$y] = ['beds' => 0, 'occupied' => 0, 'months' => 0];
            $out[$y]['months'] = (int) $r['n'];
        }
        krsort($out);
        return $out;
    }
}

if (!function_exists('dorm_delete_year')) {
    /* Deletes every imported row of one dorm + year. The rows are saved first as an undo snapshot in a batch
     * named "DELETE <year>", so Undo in the import history brings them back. */
    function dorm_delete_year($conn, $dorm, $year, $userId, $userName)
    {
        $year = (int) $year;
        if ($year < 2000 || $year > 2100) throw new RuntimeException('Choose a valid year to delete.');
        $d = dorm_q($conn, $dorm);
        $snap = dorm_snapshot_year($conn, $dorm, $year);
        if (!$snap['beds'] && !$snap['collections'] && !$snap['payments']) throw new RuntimeException('There is no ' . $year . ' data to delete.');
        $undo = json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $summary = json_encode(['type' => 'delete', 'beds' => count($snap['beds']), 'collections' => count($snap['collections']), 'warnings' => []], JSON_UNESCAPED_UNICODE);
        $name = 'DELETE ' . $year . ' data';
        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "INSERT INTO dorm_import_batches (dorm_code, report_year, original_name, stored_path, status, summary_json, undo_json, created_by, created_by_name, committed_at) VALUES (?,?,?, '', 'COMMITTED', ?,?,?,?, NOW())");
            $userId = (int) $userId;
            mysqli_stmt_bind_param($stmt, 'sisssis', $dorm, $year, $name, $summary, $undo, $userId, $userName);
            if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Unable to record the delete.');
            mysqli_stmt_close($stmt);
            foreach (['dorm_beds', 'dorm_bed_payments', 'dorm_collections'] as $table) {
                if (!mysqli_query($conn, "DELETE FROM {$table} WHERE dorm_code={$d} AND report_year={$year}")) throw new RuntimeException('Delete failed: ' . mysqli_error($conn));
            }
            dorm_log($conn, $dorm, 'DATA_DELETE', $year . ' · ' . count($snap['beds']) . ' beds, ' . count($snap['collections']) . ' collection months', $userId, $userName);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}
