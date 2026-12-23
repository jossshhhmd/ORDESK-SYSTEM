<?php
require_once __DIR__ . '/field_calendar_profile.php';
require_once __DIR__."/audit_personnel.php";
require_once __DIR__."/audit_calendar_requests.php";
require_once __DIR__."/audit_schedule_history.php";
/* V2.643: Audit Calendar - Branch Inventory Schedule (first patch).
 * Schema, native XLSX reader (ZipArchive + SimpleXML, no PhpSpreadsheet), Excel import with preview / commit / undo,
 * statuses and the aggregations behind the Audit Calendar page. It only reads/writes its own audit_cal_* tables and
 * reads the Audit branch catalog; nothing here touches Charges or Adjustment code. */

require_once __DIR__ . '/field_output.php';

if (!function_exists('acal_h')) {
    function acal_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

if (!function_exists('acal_month_names')) {
    function acal_month_names()
    {
        return [1 => 'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];
    }
}

if (!function_exists('acal_month_from_text')) {
    function acal_month_from_text($text)
    {
        $text = strtoupper(trim((string) $text));
        if ($text === '') return 0;
        foreach (acal_month_names() as $number => $name) {
            if ($text === $name || $text === substr($name, 0, 3) || ($text === 'SEPT' && $number === 9)) return $number;
        }
        return 0;
    }
}

if (!function_exists('acal_quarter_of_month')) {
    function acal_quarter_of_month($month) { return $month >= 1 && $month <= 12 ? (int) ceil($month / 3) : 0; }
}

if (!function_exists('acal_table_exists')) {
    function acal_table_exists($conn, $table)
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $result = @mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('acal_q')) {
    function acal_q($conn, $value) { return "'" . mysqli_real_escape_string($conn, (string) $value) . "'"; }
}

if (!function_exists('acal_rows')) {
    function acal_rows($conn, $sql)
    {
        $out = [];
        $result = mysqli_query($conn, $sql);
        if (!$result) throw new RuntimeException(''.fcal_profile()['label'].' Calendar query failed: ' . mysqli_error($conn));
        while ($row = mysqli_fetch_assoc($result)) $out[] = $row;
        mysqli_free_result($result);
        return $out;
    }
}

/* ---------------------------------------------------------------- schema */

if (!function_exists('acal_column_exists')) {
    function acal_column_exists($conn, $table, $column)
    {
        $result = @mysqli_query($conn, 'SHOW COLUMNS FROM `' . preg_replace('/[^a-z0-9_]/i', '', $table) . "` LIKE '" . mysqli_real_escape_string($conn, $column) . "'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('acal_has_report_submitted')) {
    /* V2.738: true when the additive column audit_cal_inventories.report_submitted_at exists (checked once per request),
     * so the code keeps working before V2_738_report_submitted_at.sql is run. */
    function acal_has_report_submitted($conn)
    {
        static $has = null;
        if ($has === null) $has = acal_column_exists($conn, fcal_t('inventories'), 'report_submitted_at');
        return $has;
    }
}

if (!function_exists('acal_has_visit_columns')) {
    /* V2.842: true once V2_842_audit_cal_onsite_visit.sql has been run (checked once per request). */
    function acal_has_visit_columns($conn)
    {
        static $has = null;
        if ($has === null) $has = acal_column_exists($conn, fcal_t('inventories'), 'visit_checklist');
        return $has;
    }
}

if (!function_exists('acal_clean_visit')) {
    /* V2.842: validates start/end time, reason of visit and checklist from the on-site form. */
    function acal_clean_visit(array $post)
    {
        $time = function ($key, $label) use ($post) {
            $v = trim((string) ($post[$key] ?? ''));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) throw new InvalidArgumentException('Enter the ' . $label . ' time.');
            return substr($v, 0, 5);
        };
        $start = $time('start_time', 'start');
        $end = $time('end_time', 'end');
        // V2.1067: a multi-day visit (later end date) may end at an earlier clock time, e.g. 12:23 PM -> 01:22 AM next day.
        $d1 = acal_clean_date($post['inventory_date'] ?? ''); $d2 = acal_clean_date($post['inventory_end_date'] ?? '');
        $overnight = $d1 !== null && $d2 !== null && $d2 > $d1;
        if (!$overnight && $end <= $start) throw new InvalidArgumentException('The end time must be after the start time.');
        $reason = strtoupper(trim((string) ($post['visit_reason'] ?? '')));
        $opt = fcal_visit_options();
        if (!in_array($reason, array_column($opt['reasons'], 0), true)) throw new InvalidArgumentException('Choose the reason of visit.');
        $sent = array_map('strtoupper', array_map('strval', (array) ($post['visit_checklist'] ?? [])));
        $checks = array_values(array_intersect(array_column($opt['checks'], 0), $sent));
        if ($opt['checks'] && !$checks) throw new InvalidArgumentException('Tick at least one checklist item.');
        return ['start_time' => $start, 'end_time' => $end, 'visit_reason' => $reason, 'visit_checklist' => implode(',', $checks)];
    }
}

if (!function_exists('acal_save_visit')) {
    /* V2.842: writes the on-site visit columns only when the form sent them and the columns exist. */
    function acal_save_visit($conn, $id, array $r)
    {
        if (empty($r['visit_reason']) || !acal_has_visit_columns($conn)) return;
        $stmt = mysqli_prepare($conn, 'UPDATE '.fcal_t('inventories').' SET start_time=?, end_time=?, visit_reason=?, visit_checklist=? WHERE id=?');
        $id = (int) $id;
        mysqli_stmt_bind_param($stmt, 'ssssi', $r['start_time'], $r['end_time'], $r['visit_reason'], $r['visit_checklist'], $id);
        if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Visit details save failed: ' . $e); }
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('acal_ensure_schema')) {
    function acal_ensure_schema($conn)
    {
        // Sections other than Audit get their tables from the imported migration; no silent runtime CREATE.
        if (!fcal_profile()['runtime_ddl']) throw new RuntimeException(fcal_profile()['label'] . ' Calendar is not set up yet. Ask the System Administrator to import migrations/V2_1052_mis_calendar.sql.', 503);
        $tables = [
            "CREATE TABLE IF NOT EXISTS ".fcal_t('inventories')." (
                id INT AUTO_INCREMENT PRIMARY KEY,
                schedule_year SMALLINT NOT NULL,
                month_no TINYINT NOT NULL DEFAULT 0,
                quarter_no TINYINT NOT NULL DEFAULT 0,
                area VARCHAR(40) NOT NULL DEFAULT '',
                branch_code VARCHAR(30) NOT NULL DEFAULT '',
                company VARCHAR(190) NOT NULL DEFAULT '',
                outlet_type VARCHAR(20) NOT NULL DEFAULT '',
                inventory_date DATE NULL,
                inventory_end_date DATE NULL,
                inventory_text VARCHAR(80) NOT NULL DEFAULT '',
                inventory_type VARCHAR(60) NOT NULL DEFAULT '',
                physical_by VARCHAR(120) NOT NULL DEFAULT '',
                reporting_by VARCHAR(120) NOT NULL DEFAULT '',
                closed_report_date DATE NULL,
                closed_text VARCHAR(40) NOT NULL DEFAULT '',
                remarks VARCHAR(500) NOT NULL DEFAULT '',
                branch_status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
                source VARCHAR(10) NOT NULL DEFAULT 'MANUAL',
                source_sheet VARCHAR(12) NOT NULL DEFAULT '',
                batch_id INT NULL,
                created_by INT NULL,
                created_by_name VARCHAR(160) NOT NULL DEFAULT '',
                updated_by_name VARCHAR(160) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_acal_year (schedule_year, month_no),
                KEY idx_acal_branch (schedule_year, branch_code),
                KEY idx_acal_source (schedule_year, source)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS ".fcal_t('import_batches')." (
                id INT AUTO_INCREMENT PRIMARY KEY,
                schedule_year SMALLINT NOT NULL,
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
                KEY idx_acal_batch (schedule_year, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS ".fcal_t('settings')." (
                setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL DEFAULT '',
                updated_by_name VARCHAR(160) NOT NULL DEFAULT '',
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS ".fcal_t('logs')." (
                id INT AUTO_INCREMENT PRIMARY KEY,
                action VARCHAR(40) NOT NULL,
                detail VARCHAR(255) NOT NULL DEFAULT '',
                record_id INT NULL,
                user_id INT NULL,
                user_name VARCHAR(160) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_acal_log (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($tables as $sql) {
            if (!mysqli_query($conn, $sql)) throw new RuntimeException('Unable to prepare '.fcal_profile()['label'].' Calendar tables: ' . mysqli_error($conn));
        }
        // V2.646: the new workbook has a branch Status (ACTIVE, CLOSED, CL, NOT OPEN). Older installs get the column once.
        if (!acal_column_exists($conn, fcal_t('inventories'), 'branch_status')) {
            if (!mysqli_query($conn, "ALTER TABLE ".fcal_t('inventories')." ADD COLUMN branch_status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' AFTER remarks")) throw new RuntimeException('Unable to add the branch status column: ' . mysqli_error($conn));
        }
    }
}

if (!function_exists('acal_schema_ready')) {
    function acal_schema_ready($conn)
    {
        foreach ([fcal_t('inventories'), fcal_t('import_batches'), fcal_t('settings'), fcal_t('logs')] as $table) {
            if (!acal_table_exists($conn, $table)) return false;
        }
        return acal_column_exists($conn, fcal_t('inventories'), 'branch_status');
    }
}

if (!function_exists('acal_log')) {
    function acal_log($conn, $action, $detail, $recordId, $userId, $userName)
    {
        $sql = 'INSERT INTO '.fcal_t('logs').' (action, detail, record_id, user_id, user_name) VALUES (' . acal_q($conn, $action) . ',' . acal_q($conn, mb_substr((string) $detail, 0, 250)) . ',' . ($recordId ? (int) $recordId : 'NULL') . ',' . ($userId ? (int) $userId : 'NULL') . ',' . acal_q($conn, mb_substr((string) $userName, 0, 150)) . ')';
        @mysqli_query($conn, $sql);
    }
}

if (!function_exists('acal_setting')) {
    function acal_setting($conn, $key, $default = '')
    {
        $rows = acal_rows($conn, 'SELECT setting_value FROM '.fcal_t('settings').' WHERE setting_key=' . acal_q($conn, $key) . ' LIMIT 1');
        return $rows ? (string) $rows[0]['setting_value'] : (string) $default;
    }
}

if (!function_exists('acal_set_setting')) {
    function acal_set_setting($conn, $key, $value, $userName)
    {
        $ok = mysqli_query($conn, 'INSERT INTO '.fcal_t('settings').' (setting_key, setting_value, updated_by_name) VALUES (' . acal_q($conn, $key) . ',' . acal_q($conn, $value) . ',' . acal_q($conn, mb_substr((string) $userName, 0, 150)) . ') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by_name=VALUES(updated_by_name)');
        if (!$ok) throw new RuntimeException('The setting could not be saved.');
    }
}

/* V2.887: daily activity label colors on the calendar; the Audit TC picks them (setting daily_label_colors, JSON). */
function acal_label_names() { return ['ONSITE' => 'On-site', 'HO' => 'H.O', 'RD' => 'Rest Day', 'LEAVE' => 'Leave', 'ABSENT' => 'Absent']; }
function acal_label_colors($conn)
{
    $colors = ['ONSITE' => '#1765db', 'HO' => '#0f9aa8', 'RD' => '#7a8aa3', 'LEAVE' => '#e0a100', 'ABSENT' => '#e5484d'];
    $saved = json_decode(acal_setting($conn, 'daily_label_colors', '{}'), true);
    foreach ($colors as $key => $color) if (is_array($saved) && is_string($saved[$key] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $saved[$key])) $colors[$key] = strtolower($saved[$key]);
    return $colors;
}

if (!function_exists('acal_report_due_days')) {
    /* Days after the last inventory day by which the report should be closed. Default 2 until Audit confirms the rule. */
    function acal_report_due_days($conn)
    {
        $days = (int) acal_setting($conn, 'report_due_days', '2');
        return $days >= 0 && $days <= 60 ? $days : 2;
    }
}

/* ---------------------------------------------------------------- XLSX reading */

if (!function_exists('acal_xlsx_shared_strings')) {
    function acal_xlsx_shared_strings($zip)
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

if (!function_exists('acal_xlsx_sheet_map')) {
    /* Sheet name (upper-case, trimmed) => zip path. Hidden sheets are included on purpose. */
    function acal_xlsx_sheet_map($zip)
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

if (!function_exists('acal_xlsx_col_letters')) {
    function acal_xlsx_col_letters($ref) { return preg_replace('/\d+/', '', (string) $ref); }
}

if (!function_exists('acal_xlsx_read_sheet')) {
    /* Returns [rowNumber => [COLUMN => value]]. Empty cells are left out. Numbers stay numeric. */
    function acal_xlsx_read_sheet($zip, $path, $shared)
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
                $rows[$number][acal_xlsx_col_letters($cell['r'])] = is_string($value) ? trim($value) : $value;
            }
        }
        return $rows;
    }
}

/* ---------------------------------------------------------------- cell cleaning */

if (!function_exists('acal_text')) {
    function acal_text($value)
    {
        if ($value === null) return '';
        if (is_float($value) || is_int($value)) return rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }
}

if (!function_exists('acal_serial_to_date')) {
    function acal_serial_to_date($n)
    {
        $n = (float) $n;
        if ($n > 20000 && $n < 80000) return gmdate('Y-m-d', (int) round(($n - 25569) * 86400));
        return null;
    }
}

if (!function_exists('acal_parse_dates')) {
    /* Excel serial or text => [startDate|null, endDate|null, originalText].
     * Understands: 46028, "02/21-22/2026", "0325-26/2026", "01.30.2026", "01/13/2026 01/29/2026". */
    function acal_parse_dates($value)
    {
        if ($value === null || $value === '') return [null, null, ''];
        if (is_int($value) || is_float($value)) {
            $date = acal_serial_to_date($value);
            return $date ? [$date, $date, ''] : [null, null, acal_text($value)];
        }
        $text = acal_text($value);
        if ($text === '') return [null, null, ''];
        $clean = str_replace('.', '/', $text);
        $clean = preg_replace('#(?<![\d/])(\d{1,2})/(\d{1,2})/(\d{2})(?!\d)#', '$1/$2/20$3', $clean); // 11.4.26 -> 11/4/2026
        $valid = function ($y, $m, $d) { return checkdate((int) $m, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null; };
        // 02/21-22/2026 or 0325-26/2026
        if (preg_match('#^(\d{1,2})/?(\d{2})\s*[-&,]\s*(\d{1,2})/(\d{4})$#', $clean, $m)) {
            $start = $valid($m[4], $m[1], $m[2]);
            $end = $valid($m[4], $m[1], $m[3]);
            if ($start && $end) return [$start, $end, $text];
        }
        // every full date in the text (mm/dd/yyyy), start = earliest, end = latest
        if (preg_match_all('#(\d{1,2})/(\d{1,2})/(\d{4})#', $clean, $all, PREG_SET_ORDER)) {
            $dates = [];
            foreach ($all as $one) { $d = $valid($one[3], $one[1], $one[2]); if ($d) $dates[] = $d; }
            if ($dates) { sort($dates); return [$dates[0], $dates[count($dates) - 1], count($dates) > 1 || strlen($text) > 10 ? $text : '']; }
        }
        if (preg_match('/^([A-Za-z]+)\s+(\d{1,2})[\.,\s\-\/]+(\d{4})$/', $text, $m) && acal_month_from_text($m[1]) > 0) {
            $month = acal_month_from_text($m[1]);
            $d = $valid($m[3], $month, $m[2]);
            if ($d) return [$d, $d, $text];
        }
        return [null, null, $text];
    }
}

if (!function_exists('acal_canon_area')) {
    function acal_canon_area($value)
    {
        // V2.738: trim, collapse every kind of space (incl. non-breaking) and upper-case. No spelling is renamed here: there is no master area list.
        $text = acal_text($value);
        $clean = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);
        $text = strtoupper(trim($clean === null ? $text : $clean));
        return mb_substr($text, 0, 40);
    }
}

if (!function_exists('acal_canon_outlet')) {
    function acal_canon_outlet($value)
    {
        $text = strtoupper(acal_text($value));
        if (preg_match('/KIOSK/', $text)) return 'KIOSK';
        if (preg_match('/STORE/', $text)) return 'STORE';
        if (preg_match('/^SM/', $text)) return 'SM';
        return mb_substr($text, 0, 20);
    }
}

if (!function_exists('acal_type_group')) {
    /* REGULAR / SPECIAL (T.O, special) / CLOSED / OTHER, from the free text of "Types of Inventory". */
    function acal_type_group($value)
    {
        $text = strtoupper((string) $value);
        if ($text === '') return '';
        if (strpos($text, 'CLOSED') !== false) return 'CLOSED';
        if (strpos($text, 'T.O') !== false || strpos($text, 'TAKE') !== false || strpos($text, 'TURNOVER') !== false || strpos($text, 'SPECIAL') !== false) return 'SPECIAL';
        if (strpos($text, 'REGULAR') !== false) return 'REGULAR';
        return 'OTHER';
    }
}

if (!function_exists('acal_auditor_aliases')) {
    /* Short names used in the Excel => the name shown. One place to extend when a new auditor appears. */
    /* Built-in spellings plus the Audit alias list from Settings (one "WRONG=Right" per line). Pass an array once per request to load the extra list. */
    function acal_auditor_aliases($extra = null)
    {
        static $custom = [];
        if (is_array($extra)) $custom = $extra;
        return array_merge(['ANNIE' => 'Anne', 'ANNE' => 'Anne', 'BEA' => 'Beatrice', 'BEATRICE' => 'Beatrice', 'GLAIZA' => 'Glaiza', 'ROSELLA' => 'Rosella', 'HAYDEN' => 'Hayden', 'JANELLE' => 'Janelle',
            'C-JAY' => 'C-Jay', 'CJAY' => 'C-Jay', 'C-JAYR' => 'C-Jay', 'MARJORE' => 'Marjorie', 'MARJORIE' => 'Marjorie', 'JESSA' => 'Jessa', 'JOEL' => 'Joel', 'NEO' => 'Neo', 'AKYZZA' => 'Akyzza'], $custom);
    }
    function acal_parse_alias_text($text)
    {
        $out = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            if (strpos($line, '=') === false) continue;
            list($wrong, $right) = array_map('trim', explode('=', $line, 2));
            $wrong = strtoupper($wrong);
            $right = mb_convert_case(mb_strtolower($right), MB_CASE_TITLE);
            if ($wrong !== '' && $right !== '' && mb_strlen($wrong) <= 40 && mb_strlen($right) <= 40) $out[$wrong] = $right;
        }
        return $out;
    }
    function acal_load_aliases($conn)
    {
        acal_auditor_aliases(acal_parse_alias_text(acal_setting($conn, 'auditor_aliases', '')));
    }
}

if (!function_exists('acal_auditor_names')) {
    /* "BEA/JANELLE" => ['Beatrice', 'Janelle'] (unknown names are kept as written, tidied). */
    function acal_auditor_names($value)
    {
        $aliases = acal_auditor_aliases();
        $out = [];
        foreach (preg_split('#[/,&]+#', (string) $value) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            // "HAYDEN ANNIE" is two people when every word is a known name.
            $words = preg_split('/\s+/', strtoupper($part));
            if (count($words) > 1 && count(array_filter($words, function ($w) use ($aliases) { return isset($aliases[$w]); })) === count($words)) {
                foreach ($words as $w) $out[] = $aliases[$w];
                continue;
            }
            $key = strtoupper($part);
            $out[] = $aliases[$key] ?? mb_convert_case(mb_strtolower($part), MB_CASE_TITLE);
        }
        return array_values(array_unique($out));
    }
}

/* ---------------------------------------------------------------- workbook parsing */

if (!function_exists('acal_header_map')) {
    /* Reads the header row of a schedule sheet: column letter => normalized field name. */
    function acal_header_map(array $row)
    {
        $fields = [
            'NO' => 'no', 'MONTH' => 'month', 'QTR' => 'qtr', 'AREA' => 'area', 'BRANCH' => 'branch', 'COMPANY' => 'company',
            'STORE/KIOSK' => 'outlet', 'INVENTORY DATE' => 'inv_date', 'TYPES OF INVENTORY' => 'type', 'PHYSICAL INVENTORY' => 'physical',
            'REPORTING' => 'reporting', 'CLOSED REPORT DATE' => 'closed', 'AUDIT TC REMARKS' => 'remarks', 'STATUS' => 'status',
        ] + (empty(fcal_profile()['dorm_targets']) ? [] : ['DORM' => 'dorm']);
        $map = [];
        foreach ($row as $col => $value) {
            $key = strtoupper(acal_text($value));
            if (isset($fields[$key])) $map[$col] = $fields[$key];
        }
        return $map;
    }
}

if (!function_exists('acal_parse_schedule_sheet')) {
    /* $sheetKind: 'MONTHLY' or 'QUARTERLY'. Returns [rows, skipped]. A row needs a branch code. */
    function acal_parse_schedule_sheet(array $sheetRows, $sheetKind, $year, array &$warnings)
    {
        $rows = [];
        $skipped = 0;
        $header = null;
        $headerRow = 0;
        foreach ($sheetRows as $number => $cells) {
            $map = acal_header_map($cells);
            if (in_array('branch', $map, true) && (in_array('inv_date', $map, true) || in_array('area', $map, true))) { $header = $map; $headerRow = $number; break; }
        }
        if ($header === null) {
            $warnings[] = 'The ' . strtolower($sheetKind) . ' branch schedule sheet has no header row (Branch / Inventory Date), so it was skipped.';
            return [[], 0];
        }
        $qtrNames = ['1ST' => 1, '2ND' => 2, '3RD' => 3, '4TH' => 4, '1' => 1, '2' => 2, '3' => 3, '4' => 4];
        foreach ($sheetRows as $number => $cells) {
            if ($number <= $headerRow) continue;
            $f = [];
            foreach ($header as $col => $name) $f[$name] = $cells[$col] ?? null;
            $branch = strtoupper(acal_text($f['branch'] ?? ''));
            if ($branch === '') { if (acal_text($f['area'] ?? '') !== '' || acal_text($f['company'] ?? '') !== '') $skipped++; continue; }
            $month = 0;
            if ($sheetKind === 'MONTHLY') {
                $month = acal_month_from_text($f['month'] ?? '');
                if ($month === 0 && is_numeric($f['no'] ?? null)) $month = max(0, min(12, (int) $f['no']));
            }
            [$start, $end, $invText] = acal_parse_dates($f['inv_date'] ?? null);
            [$closed, , $closedText] = acal_parse_dates($f['closed'] ?? null);
            if ($start !== null && $month === 0) $month = (int) substr($start, 5, 2);
            $quarter = $month > 0 ? acal_quarter_of_month($month) : 0;
            if ($sheetKind === 'QUARTERLY') {
                $q = $qtrNames[strtoupper(trim(acal_text($f['qtr'] ?? '')))] ?? 0;
                if ($q > 0) $quarter = $q;
                if ($start !== null) $month = (int) substr($start, 5, 2);
            }
            $row = [
                'sheet' => $sheetKind, 'excel_row' => $number, 'month_no' => $month, 'quarter_no' => $quarter,
                'area' => acal_canon_area($f['area'] ?? ''), 'branch_code' => mb_substr($branch, 0, 30),
                'company' => mb_substr(strtoupper(acal_text($f['company'] ?? '')), 0, 190),
                'outlet_type' => acal_canon_outlet($f['outlet'] ?? ''),
                'inventory_date' => $start, 'inventory_end_date' => $end, 'inventory_text' => mb_substr($invText, 0, 80),
                'inventory_type' => mb_substr(strtoupper(acal_text($f['type'] ?? '')), 0, 60),
                'physical_by' => mb_substr(acal_text($f['physical'] ?? ''), 0, 120),
                'reporting_by' => mb_substr(acal_text($f['reporting'] ?? ''), 0, 120),
                'closed_report_date' => $closed, 'closed_text' => mb_substr($closedText, 0, 40),
                'remarks' => mb_substr(acal_text($f['remarks'] ?? ''), 0, 500),
            ];
            if ($invText !== '' && $start === null) $warnings[] = ucfirst(strtolower($sheetKind)) . ' sheet row ' . $number . ' (' . $branch . '): the inventory date "' . $invText . '" could not be read as a date; it is kept as text.';
            if ($closedText !== '' && $closed === null) $warnings[] = ucfirst(strtolower($sheetKind)) . ' sheet row ' . $number . ' (' . $branch . '): the closed report date "' . $closedText . '" could not be read as a date.';
            $rows[] = $row;
        }
        return [$rows, $skipped];
    }
}

if (!function_exists('acal_row_hash')) {
    function acal_row_hash(array $r)
    {
        return md5(implode('|', [$r['sheet'], $r['month_no'], $r['quarter_no'], $r['branch_code'], $r['inventory_date'], $r['inventory_text'], $r['physical_by'], $r['reporting_by'], $r['excel_row']]));
    }
}

if (!function_exists('acal_parse_workbook')) {
    /* Reads MONTHLY BRANCH SCHEDULE and QUARTERLY BRANCH SCHEDULE. Transpo / daily sheets belong to later patches and are ignored. */
    function acal_parse_workbook($path, $year)
    {
        if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) throw new RuntimeException('Excel import needs PHP ZipArchive and SimpleXML.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('The file is not a valid .xlsx workbook.');
        try {
            $map = acal_xlsx_sheet_map($zip);
            $shared = acal_xlsx_shared_strings($zip);
            $warnings = [];
            // V2.646: the new workbook has ONE sheet, BRANCH INVENTORY SCHEDULE (one row per count day, with a Status column).
            if (isset($map['BRANCH INVENTORY SCHEDULE'])) {
                $stats = ['no_month' => 0, 'inactive' => 0, 'no_branch' => 0];
                $rows = acal_parse_branch_sheet(acal_xlsx_read_sheet($zip, $map['BRANCH INVENTORY SCHEDULE'], $shared), $warnings, $stats);
                if (!$rows) throw new RuntimeException('No branch schedule rows were found in the BRANCH INVENTORY SCHEDULE sheet.');
                $years = [];
                foreach ($rows as $row) { if ($row['inventory_date'] !== null) { $y = (int) substr($row['inventory_date'], 0, 4); $years[$y] = ($years[$y] ?? 0) + 1; } }
                arsort($years);
                $detected = $years ? (int) array_key_first($years) : 0;
                $useYear = (int) $year >= 2000 ? (int) $year : $detected;
                $outside = 0;
                foreach ($rows as &$row) { $row['row_hash'] = acal_row_hash($row); if ($row['inventory_date'] !== null && $useYear && (int) substr($row['inventory_date'], 0, 4) !== $useYear) $outside++; }
                unset($row);
                if ($outside > 0) $warnings[] = $outside . ' row(s) have an inventory date outside ' . $useYear . '. They are imported as written.';
                if ($stats['no_month'] > 0) $warnings[] = $stats['no_month'] . ' row(s) have no Month and were ignored.';
                return ['rows' => $rows, 'per_sheet' => ['BRANCH' => count($rows)], 'skipped' => $stats['no_month'] + $stats['no_branch'], 'warnings' => $warnings, 'year' => $useYear, 'inactive' => $stats['inactive'], 'format' => 'BRANCH INVENTORY SCHEDULE'];
            }
            $sheets = ['MONTHLY BRANCH SCHEDULE' => 'MONTHLY', 'QUARTERLY BRANCH SCHEDULE' => 'QUARTERLY'];
            $all = [];
            $perSheet = [];
            $skipped = 0;
            foreach ($sheets as $name => $kind) {
                if (!isset($map[$name])) { $warnings[] = 'Sheet "' . $name . '" was not found in the workbook.'; $perSheet[$kind] = 0; continue; }
                [$rows, $skip] = acal_parse_schedule_sheet(acal_xlsx_read_sheet($zip, $map[$name], $shared), $kind, $year, $warnings);
                $perSheet[$kind] = count($rows);
                $skipped += $skip;
                foreach ($rows as $row) $all[] = $row;
            }
            if (!$all) throw new RuntimeException('No branch schedule rows were found. The workbook needs the BRANCH INVENTORY SCHEDULE sheet (or the older MONTHLY / QUARTERLY BRANCH SCHEDULE sheets). Sheets found in this file: ' . ($map ? implode(', ', array_keys($map)) : 'none') . '.');
            foreach ($all as &$row) $row['row_hash'] = acal_row_hash($row);
            unset($row);
            // Dates outside the chosen year are almost always a typo; say so instead of hiding them.
            $outside = 0;
            foreach ($all as $row) { if ($row['inventory_date'] !== null && (int) substr($row['inventory_date'], 0, 4) !== (int) $year) $outside++; }
            if ($outside > 0) $warnings[] = $outside . ' row(s) have an inventory date outside ' . (int) $year . '. They are imported as written.';
            return ['rows' => $all, 'per_sheet' => $perSheet, 'skipped' => $skipped, 'warnings' => $warnings, 'year' => (int) $year, 'inactive' => 0, 'format' => 'MONTHLY / QUARTERLY'];
        } finally {
            $zip->close();
        }
    }
}

/* ---------------------------------------------------------------- import batches */

if (!function_exists('acal_save_import_upload')) {
    function acal_save_import_upload($field = 'import_file')
    {
        if (empty($_FILES[$field]) || empty($_FILES[$field]['name'])) throw new Exception('Select the '.fcal_profile()['label'].' Calendar Excel (XLSX) file.');
        $f = $_FILES[$field];
        $info = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], ''.fcal_profile()['label'].' Calendar Excel file');
        if (!$info || strtolower($info['extension']) !== 'xlsx') throw new Exception('Only XLSX files are supported.');
        $dir = __DIR__ . '/../' . fcal_profile()['upload_imports'];
        ordesk_ensure_upload_dir($dir);
        $safe = 'ACAL-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.xlsx';
        $target = $dir . '/' . $safe;
        if (!move_uploaded_file($f['tmp_name'], $target)) throw new Exception('Unable to save the Excel file.');
        return [$info['original_name'], fcal_profile()['upload_imports'] . '/' . $safe, $target];
    }
}

if (!function_exists('acal_merge_plan')) {
    /* Merge import: a file row matches a stored IMPORT row by sheet + month + branch + its order inside that group (so a branch visited twice a month keeps both rows,
     * and a changed date overwrites instead of duplicating). shortcut: order-based match, so swapping two same-branch same-month rows in the file swaps their data. */
    function acal_history_ids($conn)
    {
        $ids = [];
        foreach ([fcal_t('personnel_assignments'), fcal_t('field_events'), fcal_t('staff_updates')] as $t) {
            if (!acal_table_exists($conn, $t)) continue;
            foreach (acal_rows($conn, "SELECT DISTINCT inventory_id FROM `{$t}`") as $h) $ids[(int) $h['inventory_id']] = true;
        }
        foreach (fo_visit_ids($conn) as $id) $ids[$id] = true;
        return $ids;
    }
    function acal_merge_cols() { return ['month_no', 'quarter_no', 'area', 'company', 'outlet_type', 'inventory_date', 'inventory_end_date', 'inventory_text', 'inventory_type', 'physical_by', 'reporting_by', 'closed_report_date', 'closed_text', 'remarks', 'branch_status']; }
    function acal_merge_differs(array $d, array $r)
    {
        foreach (acal_merge_cols() as $c) {
            $a = (string) ($d[$c] ?? '');
            $b = (string) ($r[$c] ?? '');
            if ($c === 'branch_status') { $a = strtoupper(trim($a)) ?: 'ACTIVE'; $b = strtoupper(trim($b)) ?: 'ACTIVE'; }
            if ($a !== $b) return true;
        }
        return false;
    }
    function acal_merge_plan($conn, $year, array $rows)
    {
        $year = (int) $year;
        $edited = acal_edited_import_keys($conn, $year);
        $db = acal_rows($conn, "SELECT * FROM ".fcal_t('inventories')." WHERE schedule_year={$year} AND source='IMPORT' ORDER BY id");
        $hist = acal_history_ids($conn);
        $pool = [];
        foreach ($db as $d) $pool[strtoupper((string) $d['source_sheet']) . '|' . (int) $d['month_no'] . '|' . strtoupper((string) $d['branch_code'])][] = $d;
        $seen = [];
        $plan = ['add' => [], 'update' => [], 'same' => 0, 'edited' => 0, 'protected' => 0, 'matched' => []];
        foreach ($rows as $i => $r) {
            if (isset($edited[acal_import_key($r)])) { $plan['edited']++; continue; }
            $g = strtoupper((string) ($r['sheet'] ?? '')) . '|' . (int) $r['month_no'] . '|' . strtoupper((string) $r['branch_code']);
            $n = $seen[$g] = ($seen[$g] ?? -1) + 1;
            $d = $pool[$g][$n] ?? null;
            if (!$d) { $plan['add'][] = $i; continue; }
            $plan['matched'][(int) $d['id']] = true;
            if (!acal_merge_differs($d, $r)) $plan['same']++;
            elseif (isset($hist[(int) $d['id']])) $plan['protected']++;
            else $plan['update'][$i] = $d;
        }
        $plan['missing'] = array_values(array_filter($db, fn($d) => !isset($plan['matched'][(int) $d['id']])));
        return $plan;
    }
}

if (!function_exists('acal_create_batch')) {
    function acal_create_batch($conn, $year, $original, $stored, $local, $userId, $userName)
    {
        $parsed = acal_parse_workbook($local, $year);
        $year = (int) ($parsed['year'] ?? $year);
        if ($year < 2000 || $year > 2100) throw new RuntimeException('The year could not be read from the dates. Enter the schedule year and read the file again.');
        $existing = acal_rows($conn, "SELECT COUNT(*) c FROM ".fcal_t('inventories')." WHERE schedule_year={$year} AND source='IMPORT'");
        $manual = acal_rows($conn, "SELECT COUNT(*) c FROM ".fcal_t('inventories')." WHERE schedule_year={$year} AND source='MANUAL'");
        $dated = 0;
        $undated = 0;
        $branches = [];
        $areas = [];
        $auditors = [];
        foreach ($parsed['rows'] as $row) {
            if ($row['inventory_date'] !== null) $dated++; else $undated++;
            $branches[$row['branch_code']] = true;
            $areas[$row['area']] = ($areas[$row['area']] ?? 0) + 1;
            foreach (acal_auditor_names($row['physical_by'] . '/' . $row['reporting_by']) as $name) $auditors[$name] = ($auditors[$name] ?? 0) + 1;
        }
        ksort($areas);
        arsort($auditors);
        $editedKeys = acal_edited_import_keys($conn, $year);
        $editedSkip = 0;
        foreach ($parsed['rows'] as $row) { if (isset($editedKeys[acal_import_key($row)])) $editedSkip++; }
        $plan = acal_merge_plan($conn, $year, $parsed['rows']);
        // Honest heads-up: an inventory with no Closed Report Date shows as Late once the allowed days pass, even if the report was
        // really done and only the Excel was never filled in.
        $due = acal_report_due_days($conn);
        $today = date('Y-m-d');
        $pastNoClose = 0;
        foreach ($parsed['rows'] as $row) {
            if ($row['inventory_date'] === null || $row['closed_report_date'] !== null) continue;
            $end = $row['inventory_end_date'] ?: $row['inventory_date'];
            if (acal_add_working_days($end, $due) < $today) $pastNoClose++;
        }
        if ($pastNoClose > 0) $parsed['warnings'][] = $pastNoClose . ' row(s) have an inventory date in the past but no Closed Report Date. They will show as Late (more than ' . $due . ' working day(s) after the inventory) until the Closed Report Date is filled in the Excel or in the system.';
        $summary = [
            'rows' => count($parsed['rows']), 'monthly' => $parsed['per_sheet']['MONTHLY'] ?? 0, 'quarterly' => $parsed['per_sheet']['QUARTERLY'] ?? 0,
            'with_date' => $dated, 'without_date' => $undated, 'branches' => count($branches), 'areas' => $areas, 'auditors' => $auditors,
            'replace' => (int) ($existing[0]['c'] ?? 0), 'manual_kept' => (int) ($manual[0]['c'] ?? 0), 'merge' => 1,
            'add_n' => count($plan['add']), 'update_n' => count($plan['update']), 'same_n' => $plan['same'], 'protected_n' => $plan['protected'], 'missing_n' => count($plan['missing']),
            'missing_list' => array_map(fn($d) => $d['branch_code'] . ' · month ' . (int) $d['month_no'] . ($d['inventory_date'] ? ' · ' . $d['inventory_date'] : ' · no date'), array_slice($plan['missing'], 0, 60)),
            'skipped' => $parsed['skipped'], 'warnings' => $parsed['warnings'], 'edited_skip' => $editedSkip, 'year' => $year, 'inactive' => (int) ($parsed['inactive'] ?? 0), 'format' => $parsed['format'] ?? '',
        ];
        $summaryJson = json_encode($summary, JSON_UNESCAPED_UNICODE);
        $payloadJson = json_encode($parsed['rows'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($payloadJson === false) throw new RuntimeException('The workbook contains text that could not be stored.');
        $stmt = mysqli_prepare($conn, "INSERT INTO ".fcal_t('import_batches')." (schedule_year, original_name, stored_path, status, summary_json, payload_json, created_by, created_by_name) VALUES (?,?,?, 'PREVIEW', ?,?,?,?)");
        $userId = (int) $userId;
        mysqli_stmt_bind_param($stmt, 'issssis', $year, $original, $stored, $summaryJson, $payloadJson, $userId, $userName);
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Unable to save the import preview.');
        $id = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        return $id;
    }
}

if (!function_exists('acal_get_batch')) {
    function acal_get_batch($conn, $id, $withPayload = false)
    {
        $id = (int) $id;
        $cols = 'id, schedule_year, original_name, status, summary_json, created_by_name, created_at, committed_at, undone_at' . ($withPayload ? ', payload_json' : '');
        $rows = acal_rows($conn, "SELECT {$cols} FROM ".fcal_t('import_batches')." WHERE id={$id} LIMIT 1");
        return $rows[0] ?? null;
    }
}

if (!function_exists('acal_dorm_codes')) {
    /* Admin Section only: dorm targets (code => ['name'=>..]) from the Dorm catalog. Empty for Audit / MIS, so they never change. */
    function acal_dorm_codes()
    {
        if (empty(fcal_profile()['dorm_targets'])) return [];
        require_once __DIR__ . '/dorm.php';
        return array_filter(dorm_catalog(), fn($d) => !empty($d['active']));
    }
}

if (!function_exists('acal_save_target')) {
    /* shortcut: target type is derived from the location code (a dorm code = DORM), no separate type picker; upgrade if a dorm code can clash with a branch code. */
    function acal_save_target($conn, $id, $code)
    {
        if (!empty(fcal_profile()['dorm_targets'])) {
            $dorm = isset(acal_dorm_codes()[$code]);
            aper_query($conn, 'UPDATE '.fcal_t('inventories').' SET target_type=?, target_code=? WHERE id=?', [$dorm ? 'DORM' : 'BRANCH', $dorm ? $code : null, (int) $id]);
        }
    }
}

if (!function_exists('acal_insert_row')) {
    /* One schedule row. $source MANUAL or IMPORT. */
    function acal_insert_row($conn, $year, array $r, $source, $batchId, $userId, $userName)
    {
        $stmt = mysqli_prepare($conn, 'INSERT INTO '.fcal_t('inventories').' (schedule_year, month_no, quarter_no, area, branch_code, company, outlet_type, inventory_date, inventory_end_date, inventory_text, inventory_type, physical_by, reporting_by, closed_report_date, closed_text, remarks, branch_status, source, source_sheet, batch_id, created_by, created_by_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $year = (int) $year;
        $month = (int) $r['month_no'];
        $quarter = (int) $r['quarter_no'];
        $sheet = (string) ($r['sheet'] ?? '');
        $batch = $batchId ? (int) $batchId : null;
        $uid = $userId ? (int) $userId : null;
        $status = strtoupper(trim((string) ($r['branch_status'] ?? 'ACTIVE'))) ?: 'ACTIVE';
        mysqli_stmt_bind_param($stmt, 'iii' . str_repeat('s', 16) . 'iis', $year, $month, $quarter, $r['area'], $r['branch_code'], $r['company'], $r['outlet_type'], $r['inventory_date'], $r['inventory_end_date'], $r['inventory_text'], $r['inventory_type'], $r['physical_by'], $r['reporting_by'], $r['closed_report_date'], $r['closed_text'], $r['remarks'], $status, $source, $sheet, $batch, $uid, $userName);
        if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Schedule save failed: ' . $e); }
        $id = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        acal_save_visit($conn, $id, $r);
        acal_save_target($conn, $id, $r['branch_code']);
        return $id;
    }
}

if (!function_exists('acal_guard_import_history')) {
    function acal_guard_import_history($conn, $year) {
        acn_lock($conn);
        $year=(int)$year;
        aper_query($conn, "SELECT id FROM ".fcal_t('inventories')." WHERE schedule_year=? AND source='IMPORT' FOR UPDATE", [$year]);
        foreach ([fcal_t('personnel_assignments'),fcal_t('field_events'),fcal_t('staff_updates')] as $table) {
            if (!acal_table_exists($conn,$table)) continue;
            $found=aper_query($conn, "SELECT i.id FROM ".fcal_t('inventories')." i JOIN `{$table}` h ON h.inventory_id=i.id WHERE i.schedule_year=? AND i.source='IMPORT' LIMIT 1", [$year]);
            if ($found) throw new RuntimeException('Import cannot replace schedules with assigned staff or activity history. Contact the '.fcal_profile()['label'].' Coordinator.');
        }
        $done = fo_visit_ids($conn);
        if ($done && aper_query($conn, "SELECT id FROM ".fcal_t('inventories')." WHERE schedule_year=? AND source='IMPORT' AND id IN (".implode(',', array_map('intval', $done)).") LIMIT 1", [$year])) throw new RuntimeException('Import cannot replace schedules that already have an output.');
    }
}

if (!function_exists('acal_commit_batch')) {
    /* Replaces the IMPORT rows of the year with the file. Rows typed in by hand (MANUAL) are never touched. */
    function acal_commit_batch($conn, $id, $userId, $userName)
    {
        $batch = acal_get_batch($conn, $id, true);
        if (!$batch) throw new RuntimeException('Import not found.');
        if ($batch['status'] !== 'PREVIEW') throw new RuntimeException('This import was already ' . strtolower($batch['status']) . '.');
        $rows = json_decode((string) $batch['payload_json'], true);
        if (!is_array($rows)) throw new RuntimeException('The import preview is unreadable. Upload the file again.');
        $year = (int) $batch['schedule_year'];
        mysqli_begin_transaction($conn);
        try {
            // Merge: nothing is deleted. Missing rows are added, changed rows are overwritten in place (ids, assigned staff and history stay), identical rows are left alone.
            acn_lock($conn);
            aper_query($conn, "SELECT id FROM ".fcal_t('inventories')." WHERE schedule_year=? AND source='IMPORT' FOR UPDATE", [$year]);
            $plan = acal_merge_plan($conn, $year, $rows);
            $set = implode(',', array_map(fn($c) => "`{$c}`=?", array_merge(acal_merge_cols(), ['source_sheet'])));
            $inserted = [];
            $updated = [];
            foreach ($plan['update'] as $i => $d) {
                $r = $rows[$i];
                $stmt = mysqli_prepare($conn, "UPDATE ".fcal_t('inventories')." SET {$set} WHERE id=?");
                $vals = [];
                foreach (acal_merge_cols() as $c) $vals[] = $r[$c] ?? null;
                $vals[] = (string) ($r['sheet'] ?? '');
                $rid = (int) $d['id'];
                $vals[] = $rid;
                mysqli_stmt_bind_param($stmt, 'ii' . str_repeat('s', 14) . 'i', ...$vals);
                if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Schedule update failed: ' . $e); }
                mysqli_stmt_close($stmt);
                $updated[] = $d;
            }
            foreach ($plan['add'] as $i) $inserted[] = acal_insert_row($conn, $year, $rows[$i], 'IMPORT', (int) $id, $userId, $userName);
            $old = $updated;
            $undo = json_encode(['merge' => 1, 'inserted' => $inserted, 'updated' => $updated], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $upd =mysqli_prepare($conn, "UPDATE ".fcal_t('import_batches')." SET status='COMMITTED', undo_json=?, committed_at=NOW(), payload_json=NULL WHERE id=?");
            $batchId = (int) $id;
            mysqli_stmt_bind_param($upd, 'si', $undo, $batchId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            acal_log($conn, 'IMPORT_COMMIT', 'Batch #' . $id . ' · ' . $year . ' · ' . count($rows) . ' rows', null, $userId, $userName);
            ash_record($conn, ['source_kind' => 'BATCH', 'source_id' => $batchId, 'event' => 'IMPORT', 'place_new' => (string) $batch['original_name'], 'snapshot' => ['year' => $year, 'rows' => count($rows), 'added' => count($inserted), 'updated' => count($updated), 'unchanged' => $plan['same'], 'kept_not_in_file' => count($plan['missing'])]], acn_actor($conn));
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('acal_undo_batch')) {
    /* Puts the year's imported rows back to how they were before this batch. Only the newest committed batch of a year. */
    function acal_undo_batch($conn, $id, $userId, $userName)
    {
        $id = (int) $id;
        $rows = acal_rows($conn, "SELECT id, schedule_year, status, undo_json FROM ".fcal_t('import_batches')." WHERE id={$id} LIMIT 1");
        $batch = $rows[0] ?? null;
        if (!$batch || $batch['status'] !== 'COMMITTED') throw new RuntimeException('Only a committed import can be undone.');
        $year = (int) $batch['schedule_year'];
        $later = acal_rows($conn, "SELECT id FROM ".fcal_t('import_batches')." WHERE schedule_year={$year} AND status='COMMITTED' AND id>{$id} LIMIT 1");
        if ($later) throw new RuntimeException('A newer import exists for this year. Undo that one first.');
        $snap = json_decode((string) $batch['undo_json'], true);
        if (!is_array($snap)) throw new RuntimeException('No undo information was saved for this import.');
        $merged = !empty($snap['merge']);
        mysqli_begin_transaction($conn);
        try {
            if ($merged) {
                // Merge undo: remove only the rows this import added, put back the old values of the rows it overwrote.
                acn_lock($conn);
                $hist = acal_history_ids($conn);
                foreach ((array) $snap['inserted'] as $rid) if (isset($hist[(int) $rid])) throw new RuntimeException('Import cannot be undone: a row it added now has assigned staff or activity history.');
                foreach ((array) $snap['inserted'] as $rid) mysqli_query($conn, 'DELETE FROM '.fcal_t('inventories').' WHERE id=' . (int) $rid . " AND source='IMPORT'");
                foreach ((array) $snap['updated'] as $row) {
                    $sets = [];
                    foreach (array_merge(acal_merge_cols(), ['source_sheet']) as $col) $sets[] = "`{$col}`=" . (($row[$col] ?? null) === null ? 'NULL' : acal_q($conn, $row[$col]));
                    if (!mysqli_query($conn, 'UPDATE '.fcal_t('inventories').' SET ' . implode(',', $sets) . ' WHERE id=' . (int) $row['id'])) throw new RuntimeException('Undo failed: ' . mysqli_error($conn));
                }
                $snap = [];
            } else acal_guard_import_history($conn,$year);
            if (empty($merged)) mysqli_query($conn, "DELETE FROM ".fcal_t('inventories')." WHERE schedule_year={$year} AND source='IMPORT'");
            foreach ($snap as $row) {
                unset($row['id'], $row['created_at'], $row['updated_at']);
                $cols = [];
                $vals = [];
                foreach ($row as $col => $val) {
                    $cols[] = '`' . preg_replace('/[^a-z_]/', '', $col) . '`';
                    $vals[] = $val === null ? 'NULL' : acal_q($conn, $val);
                }
                if ($cols && !mysqli_query($conn, 'INSERT INTO '.fcal_t('inventories').' (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')')) throw new RuntimeException('Undo failed: ' . mysqli_error($conn));
            }
            mysqli_query($conn, "UPDATE ".fcal_t('import_batches')." SET status='UNDONE', undone_at=NOW() WHERE id={$id}");
            acal_log($conn, 'IMPORT_UNDO', 'Batch #' . $id . ' · ' . $year, null, $userId, $userName);
            ash_record($conn, ['source_kind' => 'BATCH', 'source_id' => $id, 'event' => 'UNDO_IMPORT', 'snapshot' => ['year' => $year, 'restored' => count($snap)]], acn_actor($conn));
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
}

if (!function_exists('acal_discard_batch')) {
    function acal_discard_batch($conn, $id)
    {
        $id = (int) $id;
        mysqli_query($conn, "DELETE FROM ".fcal_t('import_batches')." WHERE id={$id} AND status='PREVIEW'");
    }
}

if (!function_exists('acal_imported_data_counts')) {
    function acal_imported_data_counts($conn)
    {
        $one = function ($sql) use ($conn) { $r = acal_rows($conn, $sql); return (int) ($r[0]['n'] ?? 0); };
        $history = 0;
        foreach ([fcal_t('personnel_assignments'), fcal_t('field_events'), fcal_t('staff_updates')] as $t) {
            if (acal_table_exists($conn, $t)) $history += $one("SELECT COUNT(*) n FROM `{$t}` h JOIN ".fcal_t('inventories')." i ON i.id=h.inventory_id");
        }
        if (acal_table_exists($conn, fcal_t('daily_activities'))) $history += $one('SELECT COUNT(*) n FROM '.fcal_t('daily_activities').'');
        return [
            'imported' => $one("SELECT COUNT(*) n FROM ".fcal_t('inventories')." WHERE source='IMPORT'"),
            'manual' => $one("SELECT COUNT(*) n FROM ".fcal_t('inventories')." WHERE source<>'IMPORT'"),
            'history' => $history,
        ];
    }
}

if (!function_exists('acal_delete_imported_data')) {
    /* TC / System Admin clean-up before a fresh import. Removes IMPORT schedule rows with their staff assignments, activity, pictures and staff reports, plus import batch history. MANUAL rows, Audit Directory, links and settings stay. No foreign keys exist, so every child table is cleared explicitly. */
    function acal_delete_imported_data($conn, $userId, $userName)
    {
        $counts = acal_imported_data_counts($conn);
        $ids = "SELECT id FROM ".fcal_t('inventories').""; // every schedule row, manual too, so Branch Overview/Records are empty afterwards
        $steps = [];
        if (acal_table_exists($conn, fcal_t('field_events'))) {
            $ev = "SELECT id FROM ".fcal_t('field_events')." WHERE inventory_id IN ({$ids})";
            foreach ([fcal_t('field_event_pictures'), fcal_t('field_event_picture_extra')] as $t) {
                if (acal_table_exists($conn, $t)) $steps[] = "DELETE FROM `{$t}` WHERE event_id IN ({$ev})";
            }
            $steps[] = "DELETE FROM ".fcal_t('field_events')." WHERE inventory_id IN ({$ids})";
        }
        foreach ([fcal_t('staff_updates'), fcal_t('personnel_assignments')] as $t) {
            if (acal_table_exists($conn, $t)) $steps[] = "DELETE FROM `{$t}` WHERE inventory_id IN ({$ids})";
        }
        if (acal_table_exists($conn, fcal_t('assignment_instructions'))) $steps[] = "DELETE FROM ".fcal_t('assignment_instructions')." WHERE source_kind='INVENTORY'"; // every inventory row goes below
        $steps[] = "DELETE FROM ".fcal_t('inventories')."";
        if (fo_ready($conn)) $steps[] = "DELETE FROM " . fo_t('outputs') . " WHERE activity_key LIKE 'visit:%' OR (activity_key LIKE 'daily:%' AND activity_key NOT LIKE 'daily:native:%')";
        $steps[] = "DELETE FROM ".fcal_t('import_batches')."";
        /* Imported "Daily activity" rows (Import daily activities workbook) and the corrections made on them. Staff-entered native daily rows are not touched. */
        if (acal_table_exists($conn, fcal_t('daily_activities'))) {
            if (acal_table_exists($conn, fcal_t('activity_corrections'))) $steps[] = "DELETE FROM ".fcal_t('activity_corrections')." WHERE source_kind='IMPORTED'";
            $steps[] = "DELETE FROM ".fcal_t('daily_activities')."";
        }
        if (acal_table_exists($conn, fcal_t('daily_batches'))) $steps[] = "DELETE FROM ".fcal_t('daily_batches')."";
        if (fcal_profile()['transpo'] && acal_table_exists($conn, 'audit_transpo_lines') && acal_rows($conn, 'SELECT 1 FROM audit_transpo_lines WHERE inventory_id IS NOT NULL LIMIT 1')) throw new RuntimeException('Transpo Liquidation lines still point to these schedules. Clear-all was stopped; nothing was deleted.', 409);
        mysqli_begin_transaction($conn);
        try {
            foreach ($steps as $sql) {
                if (!mysqli_query($conn, $sql)) throw new RuntimeException('Unable to clear the imported '.fcal_profile()['label'].' Calendar data.');
            }
            acal_log($conn, 'IMPORT_RESET', $counts['imported'] . ' imported + ' . $counts['manual'] . ' manual row(s), ' . $counts['history'] . ' staff history row(s)', null, $userId, $userName);
            ash_record($conn, ['source_kind' => 'BATCH', 'source_id' => 0, 'event' => 'RESET_IMPORT', 'snapshot' => $counts], acn_actor($conn));
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        return $counts;
    }
}

/* ---------------------------------------------------------------- manual entries */

if (!function_exists('acal_clean_date')) {
    function acal_clean_date($value)
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) throw new InvalidArgumentException('A date is not valid: ' . $value);
        return $value;
    }
}

if (!function_exists('acal_entry_from_post')) {
    /* Validates the add / edit form. Returns the row array used by acal_insert_row. */
    function acal_entry_from_post(array $post, $year)
    {
        $branch = strtoupper(trim((string) ($post['branch_code'] ?? '')));
        if (in_array($branch, ['H.O', 'H.O.', 'HEAD OFFICE'], true)) throw new InvalidArgumentException('Use Head Office activity instead of a branch inventory.');
        if ($branch === '' || !preg_match('/^[A-Z0-9 .\-]{2,30}$/', $branch)) throw new InvalidArgumentException('Enter the branch code (letters and numbers).');
        $start = acal_clean_date($post['inventory_date'] ?? '');
        $end = acal_clean_date($post['inventory_end_date'] ?? '');
        if ($end !== null && $start === null) throw new InvalidArgumentException('Enter the inventory start date before the end date.');
        if ($start !== null && $end === null) $end = $start;
        if ($start !== null && $end < $start) throw new InvalidArgumentException('The inventory end date is before the start date.');
        if ($start !== null && (strtotime($end) - strtotime($start)) / 86400 >= 62) throw new InvalidArgumentException('A visit can last up to 62 days. Shorten the end date.');
        $closed = acal_clean_date($post['closed_report_date'] ?? '');
        if ($closed !== null && $start !== null && $closed < $start) throw new InvalidArgumentException('The report cannot be closed before the inventory started.');
        $month = (int) ($post['month_no'] ?? 0);
        if ($start !== null) $month = (int) substr($start, 5, 2);
        if ($month < 1 || $month > 12) throw new InvalidArgumentException('Choose the month of the schedule, or enter the inventory date.');
        if ($start !== null && (int) substr($start, 0, 4) !== (int) $year) throw new InvalidArgumentException('The inventory date must be in ' . (int) $year . ' (the year you are editing).');
        $type = strtoupper(trim((string) ($post['inventory_type'] ?? '')));
        $visit = ['start_time' => null, 'end_time' => null, 'visit_reason' => '', 'visit_checklist' => ''];
        if (!empty($post['onsite_v2'])) { // V2.842 on-site form: times, reason of visit and checklist are required
            $visit = acal_clean_visit($post);
            $type = $visit['visit_reason'];
            if ($type === 'OTHER' && trim((string) ($post['remarks'] ?? '')) === '') throw new InvalidArgumentException('Remarks are required when the reason of visit is Others.');
        }
        $text = function ($key, $max) use ($post) { return mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($post[$key] ?? ''))), 0, $max); };
        return [
            'sheet' => 'MANUAL', 'month_no' => $month, 'quarter_no' => acal_quarter_of_month($month),
            'area' => mb_substr(strtoupper($text('area', 40)), 0, 40), 'branch_code' => $branch,
            'company' => mb_substr(strtoupper($text('company', 190)), 0, 190), 'outlet_type' => acal_canon_outlet($post['outlet_type'] ?? ''),
            'inventory_date' => $start, 'inventory_end_date' => $end, 'inventory_text' => '',
            'inventory_type' => mb_substr($type, 0, 60), 'physical_by' => $text('physical_by', 120), 'reporting_by' => $text('reporting_by', 120),
            'closed_report_date' => $closed, 'closed_text' => '', 'remarks' => $text('remarks', 500),
        ] + $visit;
    }
}

if (!function_exists('acal_save_entry')) {
    /* Add (id 0) or update one row. An imported row that is edited becomes MANUAL so a later re-import cannot overwrite the change. */
    function acal_save_entry($conn, $id, $year, array $row, $userId, $userName)
    {
        $id = (int) $id;
        if ($id <= 0) {
            $newId = acal_insert_row($conn, $year, $row, 'MANUAL', null, $userId, $userName);
            acal_log($conn, 'ENTRY_ADD', $row['branch_code'] . ' · ' . ($row['inventory_date'] ?: 'no date'), $newId, $userId, $userName);
            return $newId;
        }
        $existing = acal_rows($conn, "SELECT id, schedule_year FROM ".fcal_t('inventories')." WHERE id={$id} LIMIT 1");
        if (!$existing) throw new RuntimeException('That schedule row no longer exists.');
        $stmt = mysqli_prepare($conn, "UPDATE ".fcal_t('inventories')." SET month_no=?, quarter_no=?, area=?, branch_code=?, company=?, outlet_type=?, inventory_date=?, inventory_end_date=?, inventory_text='', inventory_type=?, physical_by=?, reporting_by=?, closed_report_date=?, closed_text='', remarks=?, source='MANUAL', updated_by_name=? WHERE id=?");
        $month = (int) $row['month_no'];
        $quarter = (int) $row['quarter_no'];
        mysqli_stmt_bind_param($stmt, 'iissssssssssssi', $month, $quarter, $row['area'], $row['branch_code'], $row['company'], $row['outlet_type'], $row['inventory_date'], $row['inventory_end_date'], $row['inventory_type'], $row['physical_by'], $row['reporting_by'], $row['closed_report_date'], $row['remarks'], $userName, $id);
        if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Schedule update failed: ' . $e); }
        mysqli_stmt_close($stmt);
        acal_save_visit($conn, $id, $row);
        acal_save_target($conn, $id, $row['branch_code']);
        acal_log($conn, 'ENTRY_EDIT', $row['branch_code'] . ' · ' . ($row['inventory_date'] ?: 'no date'), $id, $userId, $userName);
        return $id;
    }
}

if (!function_exists('acal_delete_entry')) {
    function acal_delete_entry($conn, $id, $userId, $userName)
    {
        $id = (int) $id;
        $rows = acal_rows($conn, "SELECT branch_code, inventory_date, month_no FROM ".fcal_t('inventories')." WHERE id={$id} LIMIT 1");
        if (!$rows) throw new RuntimeException('That schedule row no longer exists.');
        mysqli_query($conn, "DELETE FROM ".fcal_t('inventories')." WHERE id={$id}");
        acal_log($conn, 'ENTRY_DELETE', $rows[0]['branch_code'] . ' · ' . ($rows[0]['inventory_date'] ?: 'month ' . $rows[0]['month_no']), $id, $userId, $userName);
    }
}

if (!function_exists('acal_get_entry')) {
    function acal_get_entry($conn, $id)
    {
        $id = (int) $id;
        $rows = acal_rows($conn, "SELECT * FROM ".fcal_t('inventories')." WHERE id={$id} LIMIT 1");
        return $rows[0] ?? null;
    }
}

/* ---------------------------------------------------------------- reading and statuses */

if (!function_exists('acal_years')) {
    function acal_years($conn)
    {
        $years = [];
        foreach (acal_rows($conn, 'SELECT DISTINCT schedule_year FROM '.fcal_t('inventories').' ORDER BY schedule_year DESC') as $r) $years[] = (int) $r['schedule_year'];
        return $years;
    }
}

if (!function_exists('acal_status_labels')) {
    function acal_status_labels()
    {
        return [
            'CLOSED' => 'Closed', 'REPORTING' => 'Reporting', 'LATE' => 'Late', 'PLANNED' => 'Planned',
            'OPEN' => 'Not yet scheduled', 'MISSED' => 'No schedule', 'CHECK' => 'Check date',
        ];
    }
}

if (!function_exists('acal_status_tones')) {
    function acal_status_tones()
    {
        return ['CLOSED' => 'green', 'REPORTING' => 'purple', 'LATE' => 'red', 'PLANNED' => 'blue', 'OPEN' => 'gray', 'MISSED' => 'orange', 'CHECK' => 'orange'];
    }
}

if (!function_exists('acal_holidays')) {
    /* Dates (Y-m-d => true) that do not count as working days besides Saturday and Sunday. There is no holiday list in the system yet. */
    function acal_holidays($year = 0) { return []; }
}

if (!function_exists('acal_add_working_days')) {
    /* The date that is $n WORKING days after $date: Saturday, Sunday and listed holidays are skipped. $n = 0 returns $date. */
    function acal_add_working_days($date, $n)
    {
        $time = strtotime($date . ' 12:00:00');
        if ($time === false) return $date;
        $holidays = [];
        $left = max(0, (int) $n);
        $guard = 0;
        while ($left > 0 && $guard++ < 400) {
            $time += 86400;
            $weekday = (int) date('N', $time);
            $iso = date('Y-m-d', $time);
            $year = substr($iso, 0, 4);
            if (!isset($holidays[$year])) $holidays[$year] = acal_holidays((int) $year);
            if ($weekday >= 6 || isset($holidays[$year][$iso])) continue;
            $left--;
        }
        return date('Y-m-d', $time);
    }
}

if (!function_exists('acal_row_status')) {
    /* PLANNED: inventory not finished yet. REPORTING: inventory done, report not closed, still inside the allowed days.
     * LATE: report not closed after the allowed days. CLOSED: Closed Report Date is filled. OPEN / MISSED: no inventory date,
     * the period is still ahead (OPEN) or already over (MISSED). Returns [status, dueDate|null, closedLate(bool)]. */
    function acal_row_status(array $r, $today, $dueDays)
    {
        $start = $r['inventory_date'] ?? null;
        $end = !empty($r['inventory_end_date']) ? $r['inventory_end_date'] : $start;
        if ($start === null) {
            if (trim((string) ($r['inventory_text'] ?? '')) !== '') return ['CHECK', null, false];
            $year = (int) $r['schedule_year'];
            $month = (int) $r['month_no'];
            $quarter = (int) $r['quarter_no'];
            $lastMonth = $month > 0 ? $month : ($quarter > 0 ? $quarter * 3 : 12);
            $periodEnd = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $lastMonth)));
            return [$periodEnd < $today ? 'MISSED' : 'OPEN', null, false];
        }
        $due = acal_add_working_days($end, (int) $dueDays);
        $closed = $r['closed_report_date'] ?? null;
        if ($closed !== null && $closed !== '') return ['CLOSED', $due, $closed > $due];
        if ($end >= $today) return ['PLANNED', $due, false];
        return [$today > $due ? 'LATE' : 'REPORTING', $due, false];
    }
}

if (!function_exists('acal_audit_status')) {
    /* V2.738: the status shown as a pill in Branch Inventory Monitoring. It is separate from acal_row_status, so KPI counts are unchanged.
     * PLANNED / REPORTING / REPORT SUBMITTED / CLOSED / LATE. Rows without an inventory date return ''. */
    function acal_audit_status($status, $reportSubmittedAt)
    {
        if ($status === 'CLOSED' || $status === 'LATE') return $status;
        if (!in_array($status, ['PLANNED', 'REPORTING'], true)) return '';
        if ($reportSubmittedAt !== null && $reportSubmittedAt !== '') return 'REPORT SUBMITTED';
        return $status;
    }
}

if (!function_exists('acal_report_submissions')) {
    /* inventory_id => first submitted-report time for a year, read from the staff reports (same rule as af_require_submitted_report).
     * Used when report_submitted_at is empty (column not installed yet, or the report was submitted before V2.738). */
    function acal_report_submissions($conn, $year)
    {
        $map = [];
        try {
            $sql = "SELECT u.inventory_id, MIN(u.created_at) AS submitted_at FROM ".fcal_t('staff_updates')." u JOIN ".fcal_t('inventories')." i ON i.id=u.inventory_id JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.kind='REPORT' AND i.schedule_year=? GROUP BY u.inventory_id";
            foreach (aper_query($conn, $sql, [(int) $year]) as $s) $map[(int) $s['inventory_id']] = $s['submitted_at'];
        } catch (Throwable $e) { /* staff reports are not installed: nothing is submitted */ }
        if (fo_ready($conn)) foreach (aper_query($conn, "SELECT i.id, MIN(o.submitted_at) AS submitted_at FROM ".fo_t('outputs')." o JOIN ".fcal_t('inventories')." i ON o.activity_key LIKE 'visit:%' AND i.id=CAST(SUBSTRING(o.activity_key,7) AS UNSIGNED) WHERE o.status='DONE' AND i.schedule_year=? GROUP BY i.id", [(int) $year]) as $s) $map += [(int) $s['id'] => $s['submitted_at']]; // MIS: a Done output is the report
        return $map;
    }
}

if (!function_exists('acal_load_rows')) {
    /* Every schedule row of a year with its status (a year has only a few hundred rows, so filtering is done in PHP). */
    function acal_load_rows($conn, $year, $today = null)
    {
        $today = $today ?: date('Y-m-d');
        $due = acal_report_due_days($conn);
        // V2.738: oldest inventory date first, undated rows last (month_no first put month 0 before January).
        $rows = acal_rows($conn, 'SELECT * FROM '.fcal_t('inventories').' WHERE schedule_year=' . (int) $year . ' ORDER BY COALESCE(inventory_date, \'9999-12-31\'), area, branch_code, id');
        $personnelLinks=aper_calendar_links($conn);
        $submissions = acal_report_submissions($conn, $year);
        foreach ($rows as &$r) {
            if (empty($r['report_submitted_at'])) $r['report_submitted_at'] = $submissions[(int) $r['id']] ?? null;
            $r['personnel_links']=$personnelLinks[$r['id']]??[];
            $r['auditor_ids']=array_values(array_unique(array_merge($r['personnel_links']['physical']??[],$r['personnel_links']['reporting']??[])));
            [$status, $dueDate, $closedLate] = acal_row_status($r, $today, $due);
            $r['status'] = $status;
            $r['due_date'] = $dueDate;
            $r['closed_late'] = $closedLate ? 1 : 0;
            $r['audit_status'] = acal_audit_status($status, $r['report_submitted_at']);
            $r['type_group'] = acal_type_group($r['inventory_type']);
            $r['auditors'] = array_values(array_unique(array_merge(acal_auditor_names($r['physical_by']), acal_auditor_names($r['reporting_by']))));
            $r['frequency'] = $r['source_sheet'] === 'QUARTERLY' ? 'Quarterly' : 'Monthly';
            $r['closed_status'] = acal_branch_inactive($r['branch_status'] ?? 'ACTIVE') ? 1 : 0;
            // V2.1038: a Closed row that carries a visit date is a visit that happened (branch closed afterwards): it counts. Closed + no date stays out.
            $r['inactive'] = $r['closed_status'] && ($r['target_type'] ?? 'BRANCH') !== 'DORM' && empty($r['inventory_date']) && trim((string) ($r['inventory_text'] ?? '')) === '' ? 1 : 0;
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('acal_list_param')) {
    function acal_list_param($raw, $upper = true)
    {
        if ($raw === null || $raw === '') return [];
        if (!is_array($raw)) $raw = [$raw];
        $out = [];
        foreach ($raw as $v) {
            $v = trim((string) $v);
            if ($v === '' || mb_strlen($v) > 80) continue;
            $out[] = $upper ? strtoupper($v) : $v;
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('acal_filter_state')) {
    function acal_filter_state($conn, array $query)
    {
        $years = acal_years($conn);
        $year = (int) ($query['year'] ?? 0);
        $currentYear = (int) date('Y');
        if (!in_array($year, $years, true)) $year = in_array($currentYear, $years, true) ? $currentYear : ($years[0] ?? $currentYear);
        $quarters = array_values(array_filter(array_map('intval', acal_list_param($query['quarters'] ?? [], false)), function ($q) { return $q >= 1 && $q <= 4; }));
        $months = array_values(array_filter(array_map('intval', acal_list_param($query['months'] ?? [], false)), function ($m) { return $m >= 1 && $m <= 12; }));
        $statuses = array_values(array_intersect(acal_list_param($query['statuses'] ?? []), array_keys(acal_status_labels())));
        $types = array_values(array_intersect(acal_list_param($query['types'] ?? []), ['REGULAR', 'SPECIAL', 'CLOSED', 'OTHER']));
        return [
            'year' => $year, 'years' => $years, 'quarters' => array_values(array_unique($quarters)), 'months' => array_values(array_unique($months)),
            'areas' => acal_list_param($query['areas'] ?? []), 'companies' => acal_list_param($query['companies'] ?? []),
            'types' => $types, 'statuses' => $statuses, 'auditors' => acal_list_param($query['auditors'] ?? [], false),
            'q' => mb_substr(trim((string) ($query['q'] ?? '')), 0, 60),
        ];
    }
}

if (!function_exists('acal_effective_months')) {
    function acal_effective_months(array $f)
    {
        $months = $f['months'];
        if ($f['quarters']) {
            $fromQuarters = [];
            foreach ($f['quarters'] as $q) for ($m = $q * 3 - 2; $m <= $q * 3; $m++) $fromQuarters[] = $m;
            $months = $months ? array_values(array_intersect($months, $fromQuarters)) : $fromQuarters;
        }
        return $months;
    }
}

if (!function_exists('acal_sort_monitor')) {
    /* V2.739: Branch Inventory Monitoring order. 'latest' (default) = newest inventory date first, 'oldest' = earliest first; rows without a date always last. */
    function acal_sort_monitor(array $rows, $sort)
    {
        $dir = $sort === 'oldest' ? 1 : -1;
        usort($rows, function ($a, $b) use ($dir) {
            $da = (string) ($a['inventory_date'] ?? '');
            $db = (string) ($b['inventory_date'] ?? '');
            if ($da === '' || $db === '') return $da === $db ? ((int) $a['id'] <=> (int) $b['id']) : ($da === '' ? 1 : -1);
            if ($da !== $db) return $dir * strcmp($da, $db);
            $c = strcmp((string) $a['branch_code'], (string) $b['branch_code']);
            return $c !== 0 ? $c : ((int) $a['id'] <=> (int) $b['id']);
        });
        return $rows;
    }
}

if (!function_exists('acal_row_quarter')) {
    function acal_row_quarter(array $r)
    {
        $m = (int) ($r['month_no'] ?? 0);
        $q = $m >= 1 && $m <= 12 ? (int) ceil($m / 3) : (int) ($r['quarter_no'] ?? 0);
        return $q >= 1 && $q <= 4 ? $q : 0;
    }
}

if (!function_exists('acal_period_hit')) {
    /* V2.787: does a row fall inside the picked months? $wholeQuarter = judge by the row's quarter (SW quarterly cadence). */
    function acal_period_hit(array $r, array $months, $wholeQuarter)
    {
        $m = (int) ($r['month_no'] ?? 0);
        if ($m > 0 && !$wholeQuarter) return in_array($m, $months, true);
        $q = acal_row_quarter($r);
        return $q > 0 && (bool) array_intersect([$q * 3 - 2, $q * 3 - 1, $q * 3], $months);
    }
}

if (!function_exists('acal_branch_group')) {
    /* V2.787: OCAMPOS (monthly) or SW (quarterly) from ORDESK branch ownership, then the Charges entry directory; '' = unknown. */
    function acal_branch_group($code)
    {
        static $cache = [];
        $raw = strtoupper(trim((string) $code));
        if (isset($cache[$raw])) return $cache[$raw];
        require_once __DIR__ . '/audit_branch_catalog.php';
        require_once __DIR__ . '/charges_entry_catalog.php';
        $code = abc_normalize_branch_code($code);
        $cache[$raw] = abc_operational_group_for_branch($code) ?: (string) (acd_entry_catalog()['branches'][$code]['group'] ?? '');
        return $cache[$raw];
    }
}

if (!function_exists('acal_kpi_rows')) {
    /* V2.787: rows for the branch KPI cards = the list filters, except a picked month keeps the whole quarter for SW branches. */
    function acal_kpi_rows(array $rows, array $f)
    {
        $months = acal_effective_months($f);
        $periodPicked = $f['months'] || $f['quarters'];
        $f['months'] = $f['quarters'] = [];
        $out = [];
        foreach (acal_apply_filters($rows, $f) as $r) {
            if ($periodPicked && !acal_period_hit($r, $months, acal_branch_group($r['branch_code']) === 'SW')) continue;
            $out[] = $r;
        }
        return $out;
    }
}

if (!function_exists('acal_apply_filters')) {
    function acal_apply_filters(array $rows, array $f)
    {
        $months = acal_effective_months($f);
        $q = strtoupper($f['q']);
        $out = [];
        foreach ($rows as $r) {
            // V2.646: rows of a branch that is CLOSED / CL / NOT OPEN are kept in the data but never counted or shown.
            if (!empty($r['inactive'])) continue;
            // V2.787: a disjoint month+quarter pick shows nothing; a quarterly row without a month counts when a month of its quarter is picked.
            if (($f['months'] || $f['quarters']) && !acal_period_hit($r, $months, false)) continue;
            if ($f['areas'] && !in_array($r['area'], $f['areas'], true)) continue;
            if ($f['companies'] && !in_array($r['company'], $f['companies'], true)) continue;
            if ($f['types'] && !in_array($r['type_group'], $f['types'], true)) continue;
            if ($f['statuses'] && !in_array($r['status'], $f['statuses'], true)) continue;
            if ($f['auditors'] && !array_intersect($f['auditors'], $r['auditor_ids']??[])) continue;
            if ($q !== '' && strpos(strtoupper($r['branch_code'] . ' ' . $r['company'] . ' ' . $r['area'] . ' ' . $r['remarks']), $q) === false) continue;
            $out[] = $r;
        }
        return $out;
    }
}

if (!function_exists('acal_filter_options')) {
    function acal_filter_options(array $rows, $conn)
    {
        $areas = [];
        $companies = [];
        $auditors = aper_roster_options($conn);
        foreach ($rows as $r) {
            if ($r['area'] !== '') $areas[$r['area']] = $r['area'];
            if ($r['company'] !== '') $companies[$r['company']] = $r['company'];
        }
        ksort($areas);
        ksort($companies);
        ksort($auditors);
        return ['areas' => $areas, 'companies' => $companies, 'auditors' => $auditors];
    }
}

if (!function_exists('acal_tc_summary')) {
    function acal_tc_summary(array $rows, $today = null, $roster = null)
    {
        $tcBranches = [];
        $today = $today ?? date('Y-m-d');
        // V2.794: tc_target/tc_coverage/team visits stay null (= Unavailable) unless an available roster is given.
        $k = ['tc_visited' => 0, 'tc_remaining' => 0, 'tc_planned' => 0, 'tc_noschedule' => 0, 'tc_submitted' => 0, 'tc_closed' => 0, 'tc_closed_late' => 0, 'tc_blank_rows' => 0, 'tc_unresolved_rows' => 0,
            'tc_target' => null, 'tc_coverage' => null, 'tc_team_visits' => null, 'tc_repeat_visits' => null, 'tc_out_of_target' => 0, 'tc_period_conflicts' => 0, 'tc_coverage_reason' => (string) ($roster['reason'] ?? 'Target roster not loaded')];
        $useRoster = is_array($roster) && !empty($roster['available']);
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) $r['branch_code']));
            if ($code === '') { $k['tc_blank_rows']++; continue; }
            // V2.787: one count per branch-period. Ocampos = month, SW = quarter; unknown group or period is reported, never guessed.
            $group = acal_branch_group($code);
            $m = (int) ($r['month_no'] ?? 0);
            $q = acal_row_quarter($r);
            $period = $group === 'OCAMPOS' ? ($m >= 1 && $m <= 12 ? 'M' . $m : '') : ($group === 'SW' && $q ? 'Q' . $q : '');
            if ($period === '') { $k['tc_unresolved_rows']++; continue; }
            $key = $group . '|' . abc_normalize_branch_code($code) . '|' . (int) ($r['schedule_year'] ?? 0) . '|' . $period;
            $o = $tcBranches[$key] ?? ['visited' => false, 'planned' => false, 'submitted' => false, 'closed' => false, 'closed_late' => false];
            try { $end = acal_clean_date(($r['inventory_end_date'] ?? null) ?: ($r['inventory_date'] ?? null)); }
            catch (InvalidArgumentException $e) { $end = null; }
            $start = null;
            if ($useRoster && $end !== null) {
                try { $start = acal_clean_date($r['inventory_date'] ?? null); } catch (InvalidArgumentException $e) { $start = null; }
                $sm = $start === null ? 0 : (int) substr($start, 5, 2);
                $inPeriod = $start !== null && (int) substr($start, 0, 4) === (int) ($r['schedule_year'] ?? 0) && ($group === 'SW' ? (int) ceil($sm / 3) === $q : $sm === $m);
                // A start date outside its scheduled period is disclosed, never moved: it counts for neither coverage nor frequency.
                if (!$inPeriod || $end < $start) { $k['tc_period_conflicts']++; $end = null; $start = null; }
            }
            $o['visited'] = $o['visited'] || ($end !== null && $end < $today);
            $o['planned'] = $o['planned'] || ($end !== null && $end >= $today);
            if ($useRoster && $start !== null && $end < $today) {
                $o['visit_dates'][$start][] = (int) ($r['id'] ?? 0);
                // Two or more separate full dates in one cell ("01/21/2026 01/28/2026") = one visit each, when they sit in the same period and are past.
                if (preg_match_all('#(\\d{1,2})[/.](\\d{1,2})[/.](\\d{4})#', (string) ($r['inventory_text'] ?? ''), $tx, PREG_SET_ORDER) > 1) foreach ($tx as $t) {
                    $d = checkdate((int) $t[1], (int) $t[2], (int) $t[3]) ? sprintf('%04d-%02d-%02d', $t[3], $t[1], $t[2]) : null;
                    $dm = $d === null ? 0 : (int) substr($d, 5, 2);
                    if ($d !== null && $d < $today && (int) substr($d, 0, 4) === (int) ($r['schedule_year'] ?? 0) && ($group === 'SW' ? (int) ceil($dm / 3) === $q : $dm === $m)) $o['visit_dates'][$d][] = (int) ($r['id'] ?? 0);
                }
            }
            $o['submitted'] = $o['submitted'] || !empty($r['report_submitted_at']);
            $o['closed'] = $o['closed'] || !empty($r['closed_report_date']);
            $o['closed_late'] = $o['closed_late'] || (!empty($r['closed_report_date']) && !empty($r['closed_late']));
            $o['code'] = abc_normalize_branch_code($code);
            $o['group'] = $group;
            $o['year'] = (int) ($r['schedule_year'] ?? 0);
            $o['period'] = $period;
            $o['month'] = $group === 'SW' ? ($q - 1) * 3 + 1 : $m;
            $o['rows'][] = $r;
            $tcBranches[$key] = $o;
        }
        if ($useRoster) {
            // Coverage target = every roster obligation, with or without a schedule row; evidence outside the roster is disclosed, not counted.
            foreach ($tcBranches as $key => $o) if (!isset($roster['targets'][$key])) { $k['tc_out_of_target']++; unset($tcBranches[$key]); }
            foreach ($roster['targets'] as $key => $t) if (!isset($tcBranches[$key])) $tcBranches[$key] = $t + ['visited' => false, 'planned' => false, 'submitted' => false, 'closed' => false, 'closed_late' => false, 'rows' => [], 'no_row' => true];
            $k['tc_target'] = count($tcBranches);
            $k['tc_team_visits'] = $k['tc_repeat_visits'] = 0;
            foreach ($tcBranches as $key => &$o) {
                $dates = $o['visit_dates'] ?? [];
                ksort($dates);
                $o['visit_dates'] = $dates;
                $o['visit_count'] = count($dates);
                $k['tc_team_visits'] += $o['visit_count'];
                $k['tc_repeat_visits'] += max($o['visit_count'] - 1, 0);
            }
            unset($o);
        }
        foreach ($tcBranches as $branch) {
            // Branch coverage: a past visit takes precedence over another upcoming slot.
            if ($branch['visited']) $k['tc_visited']++;
            else {
                $k['tc_remaining']++;
                $k[$branch['planned'] ? 'tc_planned' : 'tc_noschedule']++;
            }
            if ($branch['submitted']) $k['tc_submitted']++;
            if ($branch['closed']) $k['tc_closed']++;
            if ($branch['closed_late']) $k['tc_closed_late']++;
        }
        if ($useRoster && $k['tc_target'] > 0) $k['tc_coverage'] = round(100 * $k['tc_visited'] / $k['tc_target'], 2);
        return ['groups' => $tcBranches, 'counts' => $k];
    }
}

if (!function_exists('acal_tc_roster')) {
    /* V2.794: coverage targets from the imported annual schedule (every code with an ACTIVE row that year). A branch counts from its first
       scheduled period; CLOSED / NOT OPEN rows end it. Shortcut: opening/closing is read from the sheet's own status rows, not a master table. */
    function acal_tc_roster(array $allRows, array $f)
    {
        require_once __DIR__ . '/audit_branch_catalog.php';
        $months = acal_effective_months($f);
        $picked = (bool) ($f['months'] || $f['quarters']);
        $by = [];
        $seen = 0;
        foreach ($allRows as $r) {
            $raw = strtoupper(trim((string) ($r['branch_code'] ?? '')));
            if ($raw === '') continue;
            $seen++;
            $by[abc_normalize_branch_code($raw) . '|' . (int) ($r['schedule_year'] ?? 0)][] = $r;
        }
        if (!$seen) return ['available' => false, 'reason' => 'No imported schedule found for the selected year', 'targets' => []];
        $targets = [];
        foreach ($by as $list) {
            $group = acal_branch_group($list[0]['branch_code']);
            if ($group !== 'OCAMPOS' && $group !== 'SW') continue;
            $monthly = $group === 'OCAMPOS';
            $active = $closed = $all = [];
            $any = null;
            foreach ($list as $r) {
                $p = $monthly ? (int) ($r['month_no'] ?? 0) : acal_row_quarter($r);
                if (empty($r['inactive'])) { $any = $any ?? $r; if ($p > 0) $active[$p] = true; } elseif ($p > 0) $closed[$p] = true;
                if ($p > 0) $all[$p] = true;
            }
            if ($any === null) continue;
            if (($f['areas'] && !in_array($any['area'], $f['areas'], true)) || ($f['companies'] && !in_array($any['company'], $f['companies'], true)) || ($f['types'] && !in_array($any['type_group'], $f['types'], true))) continue;
            $code = abc_normalize_branch_code($any['branch_code']);
            $year = (int) ($any['schedule_year'] ?? 0);
            // V2.1038: a branch is a target only in the periods it is scheduled (has a counted row); no schedule = not a target that period.
            foreach (array_keys($active) as $p) {
                if ($p > ($monthly ? 12 : 4)) continue;
                if ($picked && !array_intersect($monthly ? [$p] : [$p * 3 - 2, $p * 3 - 1, $p * 3], $months)) continue;
                $period = ($monthly ? 'M' : 'Q') . $p;
                $targets[$group . '|' . $code . '|' . $year . '|' . $period] = ['code' => $code, 'group' => $group, 'year' => $year, 'period' => $period, 'month' => $monthly ? $p : ($p - 1) * 3 + 1, 'company' => (string) $any['company'], 'area' => (string) $any['area']];
            }
        }
        return ['available' => true, 'reason' => '', 'targets' => $targets];
    }
}

if (!function_exists('acal_closed_branches')) {
    /* V2.1038: branches with Closed rows, per year. cm = 0-based months closed (Closed + no visit date), vm = months marked Closed but with a visit
       (the visit counts), am = months with a counted row. label = period-free text; the dashboard and Branch Overview both print it. */
    function acal_closed_branches(array $rows, $today = null)
    {
        $today = $today ?? date('Y-m-d');
        $by = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) ($r['branch_code'] ?? '')));
            $m = (int) ($r['month_no'] ?? 0);
            if ($code === '' || $m < 1 || $m > 12) continue; // no-group branches (e.g. SMOC) stay listed: awareness, not roster
            $k = $code . '|' . (int) ($r['schedule_year'] ?? 0);
            $b = $by[$k] ?? ['b' => $code, 'g' => acal_branch_group($code), 'y' => (int) ($r['schedule_year'] ?? 0), 'c' => '', 'a' => '', 'cm' => [], 'vm' => [], 'am' => [], 'last' => ''];
            $b['c'] = $b['c'] ?: (string) ($r['company'] ?? '');
            $b['a'] = $b['a'] ?: (string) ($r['area'] ?? '');
            if (!empty($r['inactive'])) $b['cm'][$m - 1] = $m - 1;
            else {
                $b['am'][$m - 1] = $m - 1;
                if (!empty($r['closed_status'])) $b['vm'][$m - 1] = $m - 1;
            }
            $d = (string) ($r['inventory_date'] ?? '');
            if ($d !== '' && $d <= $today && $d > $b['last']) $b['last'] = $d;
            $by[$k] = $b;
        }
        $out = [];
        foreach ($by as $b) {
            if (!$b['cm'] && !$b['vm']) continue;
            foreach (['cm', 'vm', 'am'] as $f) { sort($b[$f]); $b[$f] = array_values($b[$f]); }
            $b['label'] = acal_closed_label($b);
            $out[] = $b;
        }
        usort($out, function ($x, $y) { return strcmp($x['b'], $y['b']) ?: ($x['y'] <=> $y['y']); });
        return $out;
    }
}

if (!function_exists('acal_closed_label')) {
    function acal_closed_label(array $b)
    {
        $mn = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $ab = function ($i) use ($mn) { return substr($mn[$i], 0, 3); };
        if (!$b['cm']) return $ab($b['vm'][0]) . ' visit counted (row marked Closed)';
        $seen = array_unique(array_merge($b['cm'], $b['am']));
        rsort($seen);
        $since = null;
        foreach ($seen as $i) { if (in_array($i, $b['cm'], true)) $since = $i; else break; }
        if (!$b['am']) return min($b['cm']) === 0 && max($b['cm']) === 11 ? 'Closed all year' : 'Closed since ' . $mn[min($b['cm'])];
        if ($since !== null) return 'Closed since ' . $mn[$since];
        $lo = min($b['cm']); $hi = max($b['cm']);
        $next = null;
        foreach ($b['am'] as $i) if ($i > $hi) { $next = $i; break; }
        return 'Closed ' . ($lo === $hi ? $ab($lo) : $ab($lo) . '–' . $ab($hi)) . ($next !== null ? ' · reopened ' . $ab($next) : '');
    }
}
if (!function_exists('acal_branch_overview')) {
    /* V2.795: one row per branch code, folded from the branch-period summary. Visits = distinct completed start dates (same date = one visit);
       repeat visits never add to Visited. Unavailable (available=false) when the summary had no usable target roster. */
    function acal_branch_overview(array $summary, $group = '', $category = '', $q = '', $page = 1, array $closedList = [])
    {
        $closedBy = [];
        foreach ($closedList as $cb) $closedBy[$cb['b']] = $cb;
        $reason = (string) ($summary['counts']['tc_coverage_reason'] ?? '');
        if (($summary['counts']['tc_target'] ?? null) === null) return ['available' => false, 'reason' => $reason];
        $by = [];
        $conflicts = 0;
        foreach ($summary['groups'] as $g) {
            if ($group !== '' && $g['group'] !== $group) continue;
            $k = (string) $g['code'];
            $b = $by[$k] ?? ['code' => $k, 'group' => $g['group'], 'conflict' => false, 'company' => '', 'area' => '', 'dates' => [], 'periods' => [], 'obligations' => 0, 'done' => 0, 'submitted' => 0, 'closed' => 0];
            if ($b['group'] !== $g['group']) { if (!$b['conflict']) $conflicts++; $b['conflict'] = true; }
            $first = $g['rows'][0] ?? [];
            $b['company'] = $b['company'] ?: (string) ($first['company'] ?? $g['company'] ?? '');
            $b['area'] = $b['area'] ?: (string) ($first['area'] ?? $g['area'] ?? '');
            foreach (($g['visit_dates'] ?? []) as $d => $ids) $b['dates'][$d] = array_merge($b['dates'][$d] ?? [], $ids);
            $b['obligations']++;
            $b['done'] += !empty($g['visited']) ? 1 : 0;
            $b['submitted'] += !empty($g['submitted']) ? 1 : 0;
            $b['closed'] += !empty($g['closed']) ? 1 : 0;
            $b['periods'][] = $g;
            $by[$k] = $b;
        }
        ksort($by, SORT_STRING);
        $out = ['total' => count($by), 'visited' => 0, 'remaining' => 0, 'repeat' => 0, 'team_visits' => 0, 'conflicts' => $conflicts];
        $rows = [];
        $q = strtoupper(trim((string) $q));
        foreach ($by as $b) {
            ksort($b['dates']);
            $b['visits'] = count($b['dates']);
            $b['latest'] = $b['dates'] ? array_key_last($b['dates']) : null;
            usort($b['periods'], function ($x, $y) { return ($y['year'] <=> $x['year']) ?: ($y['month'] <=> $x['month']); });
            $out['visited'] += $b['visits'] >= 1 ? 1 : 0;
            $out['remaining'] += $b['visits'] >= 1 ? 0 : 1;
            $out['repeat'] += $b['visits'] >= 2 ? 1 : 0;
            $out['team_visits'] += $b['visits'];
            if ($category === 'visited' && $b['visits'] < 1) continue;
            if ($category === 'remaining' && $b['visits'] >= 1) continue;
            if ($category === 'repeat' && $b['visits'] < 2) continue;
            $b['closed_info'] = $closedBy[$b['code']] ?? null;
            if ($category === 'closed' && !$b['closed_info']) continue;
            if ($q !== '' && strpos(strtoupper($b['code'] . ' ' . $b['company'] . ' ' . $b['area']), $q) === false) continue;
            $rows[] = $b;
        }
        $out['closed'] = count($closedBy);
        if ($category === 'closed') { // branches closed all year have no counted row, so they are not in the roster: listed here so nobody wonders where they went
            $have = array_column($rows, 'code');
            foreach ($closedBy as $cb) if (!in_array($cb['b'], $have, true) && ($group === '' || $cb['g'] === $group) && ($q === '' || strpos(strtoupper($cb['b'] . ' ' . $cb['c'] . ' ' . $cb['a']), $q) !== false)) $rows[] = ['code' => $cb['b'], 'group' => $cb['g'], 'conflict' => false, 'company' => $cb['c'], 'area' => $cb['a'], 'dates' => [], 'periods' => [], 'obligations' => 0, 'done' => 0, 'submitted' => 0, 'closed' => 0, 'visits' => 0, 'latest' => $cb['last'] ?: null, 'closed_info' => $cb, 'outside' => true];
        }
        $pages = max(1, (int) ceil(count($rows) / 20));
        $page = is_scalar($page) ? filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $page = min($pages, $page ?: 1);
        return $out + ['available' => true, 'reason' => $reason, 'pct' => $out['total'] > 0 ? round(100 * $out['visited'] / $out['total'], 2) : null,
            'count' => count($rows), 'pages' => $pages, 'page' => $page, 'rows' => array_slice($rows, ($page - 1) * 20, 20)];
    }
}

if (!function_exists('acal_dash_branch_rows')) {
    /* Dashboard Branches panel: one row per roster branch-period from the same summary as acal_branch_overview (cards match). */
    function acal_dash_branch_rows(array $summary, $conn = null)
    {
        if (($summary['counts']['tc_target'] ?? null) === null) return [];
        // V2.896: staff per visit date = ID-linked assignments first, else the recorded Physical/Reporting text (same rule as Schedule Monitoring).
        $asg = $ids = [];
        foreach ($summary['groups'] as $g) foreach ($g['rows'] as $r) if ((int) ($r['id'] ?? 0) > 0) $ids[(int) $r['id']] = true;
        if ($conn && $ids) foreach (aper_query($conn, 'SELECT a.inventory_id,a.kind,a.name_snapshot,d.full_name FROM '.fcal_t('personnel_assignments').' a LEFT JOIN '.adir_t('directory').' d ON d.id=a.employee_id WHERE a.inventory_id IN (' . implode(',', array_keys($ids)) . ') ORDER BY a.inventory_id,a.kind,a.employee_id') as $a) {
            $n = trim((string) ($a['full_name'] ?? '')) ?: trim((string) $a['name_snapshot']);
            $asg[(int) $a['inventory_id']][$a['kind']] ??= [];
            if ($n !== '') $asg[(int) $a['inventory_id']][$a['kind']][] = $n;
        }
        $out = [];
        foreach ($summary['groups'] as $g) {
            $first = $g['rows'][0] ?? [];
            $byId = [];
            foreach ($g['rows'] as $r) $byId[(int) ($r['id'] ?? 0)] = $r;
            $sd = [];
            foreach (($g['visit_dates'] ?? []) as $d => $rowIds) {
                $p = $rp = [];
                foreach ($rowIds as $id) {
                    $r = $byId[(int) $id] ?? [];
                    $p = array_merge($p, $asg[(int) $id]['physical'] ?? acal_auditor_names($r['physical_by'] ?? ''));
                    $rp = array_merge($rp, $asg[(int) $id]['reporting'] ?? acal_auditor_names($r['reporting_by'] ?? ''));
                }
                $sd[(string) $d] = [array_values(array_unique($p)), array_values(array_unique($rp))];
            }
            $out[] = ['b' => (string) $g['code'], 'g' => $g['group'], 'y' => (int) $g['year'], 'p' => $g['period'], 'm' => (int) $g['month'] - 1,
                'a' => (string) ($first['area'] ?? $g['area'] ?? ''), 'c' => (string) ($first['company'] ?? $g['company'] ?? ''),
                'v' => !empty($g['visited']) ? 1 : 0, 'd' => array_map('strval', array_keys($g['visit_dates'] ?? [])), 'sd' => $sd];
        }
        return $out;
    }
}

if (!function_exists('acal_kpis')) {
    function acal_kpis(array $rows, $today = null, $tcRows = null, $tcSummary = null)
    {
        $k = ['today' => 0, 'total' => count($rows), 'done' => 0, 'planned' => 0, 'closed' => 0, 'late' => 0, 'reporting' => 0, 'noschedule' => 0, 'missed' => 0, 'open' => 0, 'closed_late' => 0, 'branches' => 0];
        $branches = [];
        $summary = $tcSummary ?? acal_tc_summary($tcRows ?? $rows, $today);
        $k += $summary['counts'];
        foreach ($rows as $r) {
            if (($r['target_type'] ?? 'BRANCH') !== 'DORM') $branches[$r['branch_code']] = true; // dorms are counted in their own DORM area, not as branches
            switch ($r['status']) {
                case 'CLOSED': $k['closed']++; $k['done']++; if ($r['closed_late']) $k['closed_late']++; break;
                case 'REPORTING': $k['reporting']++; $k['done']++; break;
                case 'LATE': $k['late']++; $k['done']++; break;
                case 'PLANNED': $k['planned']++; $todayIso = date('Y-m-d'); if ($r['inventory_date'] !== null && $r['inventory_date'] <= $todayIso && ($r['inventory_end_date'] ?: $r['inventory_date']) >= $todayIso) $k['today']++; break;
                case 'MISSED': $k['missed']++; $k['noschedule']++; break;
                case 'OPEN': $k['open']++; $k['noschedule']++; break;
            }
        }
        $k['branches'] = count($branches);
        return $k;
    }
}

if (!function_exists('acal_area_coverage')) {
    /* Per area: rows (slots), done, late, no schedule. */
    function acal_area_coverage(array $rows)
    {
        $out = [];
        foreach ($rows as $r) {
            $area = $r['area'] !== '' ? $r['area'] : 'UNSPECIFIED';
            if (!isset($out[$area])) $out[$area] = ['label' => $area, 'slots' => 0, 'done' => 0, 'late' => 0, 'noschedule' => 0, 'planned' => 0];
            $out[$area]['slots']++;
            if (in_array($r['status'], ['CLOSED', 'REPORTING', 'LATE'], true)) $out[$area]['done']++;
            if ($r['status'] === 'LATE') $out[$area]['late']++;
            if ($r['status'] === 'PLANNED') $out[$area]['planned']++;
            if (in_array($r['status'], ['OPEN', 'MISSED'], true)) $out[$area]['noschedule']++;
        }
        ksort($out);
        return array_values($out);
    }
}

if (!function_exists('acal_month_counts')) {
    /* Per month: slots, rows with an inventory date, done. */
    function acal_month_counts(array $rows)
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) $out[$m] = ['label' => substr(acal_month_names()[$m], 0, 3), 'full_label' => ucfirst(strtolower(acal_month_names()[$m])), 'slots' => 0, 'scheduled' => 0, 'done' => 0];
        foreach ($rows as $r) {
            $m = (int) $r['month_no'];
            if ($m < 1 || $m > 12) continue;
            $out[$m]['slots']++;
            if ($r['inventory_date'] !== null) $out[$m]['scheduled']++;
            if (in_array($r['status'], ['CLOSED', 'REPORTING', 'LATE'], true)) $out[$m]['done']++;
        }
        return array_values($out);
    }
}

if (!function_exists('acal_pivot')) {
    /* The QTR-REPORT of the Excel: inventories (rows with an inventory date) per branch per month. */
    function acal_pivot(array $rows)
    {
        $pivot = [];
        foreach ($rows as $r) {
            if ($r['inventory_date'] === null) continue;
            $m = (int) substr($r['inventory_date'], 5, 2);
            $b = $r['branch_code'];
            if (!isset($pivot[$b])) $pivot[$b] = ['branch' => $b, 'area' => $r['area'], 'company' => $r['company'], 'months' => array_fill(1, 12, 0), 'total' => 0];
            $pivot[$b]['months'][$m]++;
            $pivot[$b]['total']++;
        }
        ksort($pivot);
        return array_values($pivot);
    }
}

if (!function_exists('acal_workload')) {
    /* Inventories (physical) and reports per auditor name. */
    function acal_workload(array $rows)
    {
        $out = [];
        foreach ($rows as $r) {
            foreach (acal_auditor_names($r['physical_by']) as $name) { $out[$name]['label'] = $name; $out[$name]['physical'] = ($out[$name]['physical'] ?? 0) + 1; }
            foreach (acal_auditor_names($r['reporting_by']) as $name) { $out[$name]['label'] = $name; $out[$name]['reporting'] = ($out[$name]['reporting'] ?? 0) + 1; }
        }
        foreach ($out as &$o) { $o['physical'] = $o['physical'] ?? 0; $o['reporting'] = $o['reporting'] ?? 0; }
        unset($o);
        uasort($out, function ($a, $b) { return ($b['physical'] + $b['reporting']) <=> ($a['physical'] + $a['reporting']) ?: strcmp($a['label'], $b['label']); });
        return array_values($out);
    }
}

if (!function_exists('acal_date_text')) {
    function acal_date_text($date)
    {
        if ($date === null || $date === '') return '';
        $time = strtotime($date);
        return $time ? date('M j', $time) : (string) $date;
    }
}

if (!function_exists('acal_range_text')) {
    function acal_range_text(array $r)
    {
        if ($r['inventory_date'] === null) return $r['inventory_text'] !== '' ? $r['inventory_text'] : '';
        $a = acal_date_text($r['inventory_date']);
        $end = $r['inventory_end_date'] ?: $r['inventory_date'];
        if ($end === $r['inventory_date']) return $a;
        return substr($end, 0, 7) === substr($r['inventory_date'], 0, 7) ? $a . '–' . date('j', strtotime($end)) : $a . ' – ' . acal_date_text($end);
    }
}

if (!function_exists('acal_branch_suggestions')) {
    /* Branch / company / area values already used, for the form's suggestion lists. */
    function acal_branch_suggestions($conn)
    {
        $out = ['branches' => [], 'companies' => [], 'areas' => []];
        // V2.842: every Charges branch (SW / Ocampos) + PMBBD Warehouse, not only branches already scheduled.
        require_once __DIR__ . '/audit_branch_catalog.php';
        foreach (abc_load_branch_catalog($conn) as $code => $entry) {
            $code = (string) $code;
            $group = (string) (($entry['groups'] ?? [])[0] ?? '');
            $out['branches'][$code] = ['company' => '', 'area' => (string) (($entry['areas'] ?? [])[0] ?? ''), 'group' => $group === 'OCAMPOS' ? 'Ocampos' : $group];
        }
        $out['branches']['PMBBD-WH'] = ['company' => 'PMBBD Warehouse', 'area' => '', 'group' => 'Warehouse'];
        foreach (acal_rows($conn, "SELECT DISTINCT branch_code, company, area FROM ".fcal_t('inventories')." WHERE branch_code<>'' ORDER BY branch_code") as $r) {
            $out['branches'][$r['branch_code']] = ['company' => $r['company'], 'area' => $r['area'], 'group' => $out['branches'][$r['branch_code']]['group'] ?? ''];
            if ($r['company'] !== '') $out['companies'][$r['company']] = true;
            if ($r['area'] !== '') $out['areas'][$r['area']] = true;
        }
        foreach (acal_dorm_codes() as $code => $d) $out['branches'][$code] = ['company' => (string) $d['name'], 'area' => 'DORM', 'group' => 'Dorm']; // T14: dorms join the location picker
        foreach (fo_locations($conn) as $l) { // MIS: TC-added names join the picker; removed ones are only flagged so old schedules keep working
            $out['branches'] += [$l['label'] => ['company' => '', 'area' => '', 'group' => '']];
            if (!(int) $l['active']) $out['branches'][$l['label']]['hidden'] = true;
        }
        ksort($out['branches']);
        ksort($out['companies']);
        ksort($out['areas']);
        return $out;
    }
}

/* ---------------------------------------------------------------- V2.644 calendar tab */

if (!function_exists('acal_import_key')) {
    /* Identifies a schedule slot of an import: sheet + month + quarter + branch. */
    function acal_import_key(array $r)
    {
        return strtoupper((string) ($r['sheet'] ?? $r['source_sheet'] ?? '')) . '|' . (int) $r['month_no'] . '|' . strtoupper((string) $r['branch_code']) . '|' . (string) ($r['inventory_date'] ?? '');
    }
}

if (!function_exists('acal_edited_import_keys')) {
    /* Slots that came from an import and were later edited in the system (they are MANUAL now). */
    function acal_edited_import_keys($conn, $year)
    {
        $keys = [];
        foreach (acal_rows($conn, "SELECT source_sheet, month_no, quarter_no, branch_code, inventory_date FROM ".fcal_t('inventories')." WHERE schedule_year=" . (int) $year . " AND source='MANUAL' AND source_sheet IN ('MONTHLY','QUARTERLY','BRANCH')") as $r) {
            $keys[acal_import_key($r)] = true;
        }
        return $keys;
    }
}

if (!function_exists('acal_close_report')) {
    /* Sets the Closed Report Date of one row. The row becomes MANUAL so a later import cannot overwrite it. */
    function acal_close_report($conn, $id, $date, $userId, $userName)
    {
        $id = (int) $id;
        $date = acal_clean_date($date);
        $rows = acal_rows($conn, "SELECT id, branch_code, inventory_date, closed_report_date FROM ".fcal_t('inventories')." WHERE id={$id} LIMIT 1");
        if (!$rows) throw new RuntimeException('That schedule row no longer exists.');
        // V2.738: no date typed = today's date is recorded automatically; a date that is already saved is never replaced by the automatic one.
        $auto = $date === null;
        if ($auto && !empty($rows[0]['closed_report_date'])) return;
        if ($auto) $date = date('Y-m-d');
        if ($rows[0]['inventory_date'] === null) throw new InvalidArgumentException('Set the inventory date before closing the report.');
        if ($date < $rows[0]['inventory_date']) throw new InvalidArgumentException('The report cannot be closed before the inventory started.');
        $stmt = mysqli_prepare($conn, "UPDATE ".fcal_t('inventories')." SET closed_report_date=?, closed_text='', source='MANUAL', updated_by_name=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, 'ssi', $date, $userName, $id);
        if (!mysqli_stmt_execute($stmt)) { $e = mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('The report could not be closed: ' . $e); }
        mysqli_stmt_close($stmt);
        acal_log($conn, 'REPORT_CLOSE', $rows[0]['branch_code'] . ' · closed ' . $date . ($auto ? ' (automatic: date of closing)' : ''), $id, $userId, $userName);
    }
}

if (!function_exists('acal_csv_cell')) {
    /* V2.738: one CSV cell. A cell that starts with = + - @ (or a tab / return) gets a leading ' so a spreadsheet never runs it as a formula. */
    function acal_csv_cell($value)
    {
        $text = (string) $value;
        if ($text !== '' && strpbrk($text[0], "=+-@\t\r") !== false) $text = "'" . $text;
        return $text;
    }
}

if (!function_exists('acal_mdy')) {
    /* Y-m-d => M/D/YYYY (the Excel sheet format). Anything else is returned as it is. */
    function acal_mdy($date)
    {
        $date = (string) $date;
        if ($date === '') return '';
        $time = strtotime($date);
        return $time ? date('n/j/Y', $time) : $date;
    }
}

if (!function_exists('acal_export_header')) {
    /* Same fields as the Schedule Creation form: When, Type, Reason/Remarks, then the H.O fields or the On-site fields, then the team. */
    function acal_export_header()
    {
        return ['No', 'Date', 'End Date', 'Start Time', 'End Time', 'Type', 'Reason of Visit', 'Remarks', 'H.O Department / Sections', 'Location Code', 'Area', 'Company', 'Store/Kiosk', 'Checklist', 'H.O Personnel', 'Physical Team', 'Reporting Team'];
    }
}

if (!function_exists('acal_ho_export_groups')) {
    /* Created H.O schedules only (text built by acn_ho_text: "H.O - Dept . Sections / Reason[: remarks] / HH:MM-HH:MM"), one group per date+text with all its staff.
     * shortcut: reads the text back, so keep this regex in step with acn_ho_text; legacy imported "H.O" cells have no times and are skipped. */
    function acal_ho_export_groups(array $daily)
    {
        $groups = [];
        foreach ($daily as $d) {
            if (preg_match('/^H\.O \/ (\d\d:\d\d)-(\d\d:\d\d)$/', (string) $d['text'], $m)) { $m = [$m[0], '', $m[1], $m[2]]; $parts = ['', '']; } // MIS: no sections or reason
            elseif (!preg_match('/^H\.O - (.+) \/ (\d\d:\d\d)-(\d\d:\d\d)$/u', (string) $d['text'], $m)) continue;
            else { $parts = explode(' / ', $m[1], 2); if (count($parts) < 2) continue; }
            [$reason, $remarks] = array_pad(explode(': ', $parts[1], 2), 2, '');
            $k = $d['date'] . '|' . $d['text'];
            $groups[$k] = $groups[$k] ?? ['date' => $d['date'], 'start' => $m[2], 'end' => $m[3], 'places' => $parts[0], 'reason' => $reason, 'remarks' => $remarks, 'staff' => [], 'ids' => []];
            $groups[$k]['staff'][] = (string) $d['staff_name'];
            $groups[$k]['ids'][] = (string) ($d['employee_id'] ?? '');
        }
        return array_values($groups);
    }
}

if (!function_exists('acal_export_rows')) {
    /* On-site rows (already loaded and filtered; $names = acal_calendar_payload()['rows'] keyed by id) plus H.O groups, merged by date, as 17-column rows. */
    function acal_export_rows(array $rows, array $names, array $hoGroups = [], $desc = true)
    {
        $opt = fcal_visit_options();
        $reasons = array_column($opt['reasons'], 1, 0);
        $checks = array_column($opt['checks'], 1, 0);
        $items = [];
        foreach ($rows as $r) {
            $n = $names[(int) $r['id']] ?? [];
            $dated = $r['inventory_date'] !== null;
            $multi = $dated && !empty($r['inventory_end_date']) && $r['inventory_end_date'] !== $r['inventory_date'];
            $vc = [];
            foreach (array_filter(explode(',', (string) ($n['vc'] ?? ''))) as $c) $vc[] = $checks[$c] ?? $c;
            $items[] = [$dated ? $r['inventory_date'] : '', [$dated ? acal_mdy($r['inventory_date']) : (string) $r['inventory_text'], $multi ? acal_mdy($r['inventory_end_date']) : '',
                (string) ($n['vs'] ?? ''), (string) ($n['ve'] ?? ''), 'On-site', $reasons[$n['vr'] ?? ''] ?? (string) $r['inventory_type'], (string) $r['remarks'], '',
                $r['branch_code'], $r['area'], $r['company'], $r['outlet_type'], implode(', ', $vc), '', implode(', ', $n['pn'] ?? []), implode(', ', $n['rn'] ?? [])]];
        }
        foreach ($hoGroups as $g) {
            $items[] = [$g['date'], [acal_mdy($g['date']), '', $g['start'], $g['end'], 'H.O', $g['reason'], $g['remarks'], $g['places'], '', '', '', '', '', implode(', ', array_unique($g['staff'])), '', '']];
        }
        usort($items, function ($a, $b) use ($desc) {
            if ($a[0] === '' || $b[0] === '') return ($a[0] === '') <=> ($b[0] === ''); // undated rows last
            return $desc ? strcmp($b[0], $a[0]) : strcmp($a[0], $b[0]);
        });
        $out = [];
        foreach ($items as $i => $item) $out[] = array_merge([$i + 1], $item[1]);
        return $out;
    }
}

if (!function_exists('acal_progress')) {
    /* Segments of the hero progress bar: Closed, Reporting, Late, Planned, Not yet scheduled (CHECK counts as not yet scheduled). */
    function acal_progress(array $rows)
    {
        $seg = ['CLOSED' => 0, 'REPORTING' => 0, 'LATE' => 0, 'PLANNED' => 0, 'OPEN' => 0];
        foreach ($rows as $r) {
            $s = $r['status'];
            if ($s === 'MISSED' || $s === 'CHECK') $s = 'OPEN';
            if (isset($seg[$s])) $seg[$s]++;
        }
        return $seg;
    }
}

if (!function_exists('acal_type_code')) {
    function acal_type_code($group) { return $group === 'REGULAR' ? 'R' : ($group === 'SPECIAL' ? 'S' : ($group === 'CLOSED' ? 'C' : 'O')); }
}

/* V2.702: optional full branch names from the same master sources as the Audit catalog.
 * Codes remain the keys; missing or conflicting names must never be guessed. No DDL. */
if (!function_exists('acal_calendar_branch_names')) {
    function acal_calendar_branch_names($conn)
    {
        require_once __DIR__ . '/audit_branch_catalog.php';
        foreach (['branch_masterlist', 'branch_master', 'branches', 'master_branches', 'branch_locations'] as $table) {
            $columns = abc_table_columns($conn, $table);
            $code = abc_pick_column($columns, ['branch_code', 'code', 'branch', 'branch_section', 'branch_id']);
            $name = abc_pick_column($columns, ['branch_name', 'name', 'display_name', 'label']);
            if ($code === '' || $name === '') continue;
            $names = [];
            foreach (acal_rows($conn, 'SELECT ' . abc_ident($code) . ' code, ' . abc_ident($name) . ' name FROM ' . abc_ident($table)) as $row) {
                $key = abc_normalize_branch_code($row['code']);
                $label = trim((string) $row['name']);
                if ($key === '' || $label === '' || strcasecmp($label, $key) === 0) continue;
                $names[$key][$label] = true;
            }
            $out = [];
            foreach ($names as $key => $labels) if (count($labels) === 1) $out[$key] = (string) array_key_first($labels);
            return $out;
        }
        return [];
    }
}

if (!function_exists('acal_calendar_payload')) {
    /* Everything the Calendar tab needs, from rows that already went through acal_load_rows and acal_apply_filters. */
    function acal_calendar_payload($conn, array $rows, array $allRows, $year, $canManage, $dueDays, $today, $withInstructions = false)
    {
        $out = [];
        $convertedFrom = []; $convertedBy = []; $convertedSrc = [];
        // V2.928: inventory made by replacing a daily activity -> "Changed from <old activity>" (read from the conversion log + the daily's history; no writes).
        // V2.934: only while the daily is still replaced (last correction = REMOVE); cfs lets the TC change that person back.
        try {
            $ids = array_map('intval', array_column($rows, 'id'));
            $byRow = array_column($rows, null, 'id');
            if ($ids) foreach (aper_query($conn, "SELECT record_id,detail FROM ".fcal_t('logs')." WHERE action='ACTIVITY_CONVERT' AND record_id IN (" . implode(',', $ids) . ') ORDER BY id') as $l) {
                if (!preg_match('/^Source (IMPORTED|NATIVE):(\d+);/', $l['detail'], $m)) continue;
                $lc = aper_query($conn, 'SELECT c.id,c.action,c.activity_date,c.employee_id,COALESCE(d.full_name,c.employee_name) n FROM '.fcal_t('activity_corrections').' c LEFT JOIN '.adir_t('directory').' d ON d.id=c.employee_id WHERE c.source_kind=? AND c.source_id=? ORDER BY c.id DESC LIMIT 1', [$m[1], (int) $m[2]])[0] ?? null;
                if (!$lc || $lc['action'] !== 'REMOVE') continue;
                $pl = $byRow[(int) $l['record_id']]['personnel_links'] ?? [];
                if (!in_array((string) $lc['employee_id'], array_map('strval', array_merge($pl['physical'] ?? [], $pl['reporting'] ?? [])), true)) continue; // the converted person already left this inventory (changed back, or re-converted elsewhere)
                $convertedSrc[(int) $l['record_id']] =['k' => $m[1], 'i' => (int) $m[2], 'rev' => (int) $lc['id'], 'd' => $lc['activity_date'], 'e' => (int) $lc['employee_id'], 'n' => (string) $lc['n']];
                $hr = aper_query($conn, "SELECT place_old,created_at,effective_name FROM ".fcal_t('schedule_history')." WHERE source_kind=? AND source_id=? AND place_new LIKE 'Replaced by branch inventory%' ORDER BY id DESC LIMIT 1", [$m[1], (int) $m[2]])[0] ?? [];
                $h = (string) ($hr['place_old'] ?? '');
                if ($h !== '') { $convertedFrom[(int) $l['record_id']] = preg_match('/^\s*(RD|Rest Day)\b/i', $h) ? 'Rest Day' : $h; $convertedBy[(int) $l['record_id']] = ['at' => $hr['created_at'], 'by' => $hr['effective_name']]; }
            }
        } catch (Throwable $e) { $convertedFrom = []; $convertedBy = []; $convertedSrc = []; }
        $instructions = $withInstructions && $canManage && af_coordinator() ? aci_load($conn, 'INVENTORY', array_column($rows, 'id')) : [];
        $pool = array_map('strval',array_column(aper_roster($conn),'id'));
        $roster=aper_roster($conn);
        $branchNames = acal_calendar_branch_names($conn);
        $assignmentNames = [];
        $ids = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
        if ($ids) {
            // V2.703: resolve full names through the assigned immutable employee ID, including former staff.
            // Never infer identity from a short name, login account or branch. Snapshots cover removed records.
            foreach (aper_query($conn, 'SELECT a.inventory_id,a.kind,a.employee_id,a.name_snapshot,d.full_name FROM '.fcal_t('personnel_assignments').' a LEFT JOIN '.adir_t('directory').' d ON d.id=a.employee_id WHERE a.inventory_id IN (' . implode(',', $ids) . ') ORDER BY a.inventory_id,a.kind,a.employee_id') as $assignment) {
                $assignmentNames[$assignment['inventory_id']][$assignment['kind']] ??= [];
                $name = trim((string) ($assignment['full_name'] ?? ''));
                if ($name === '') $name = trim((string) $assignment['name_snapshot']);
                if ($name !== '') $assignmentNames[$assignment['inventory_id']][$assignment['kind']][] = $name;
            }
        }
        foreach ($rows as $r) {
            // Legacy rows without ID links retain only their recorded names; never guess missing surnames.
            $physicalNames = $assignmentNames[$r['id']]['physical'] ?? acal_auditor_names($r['physical_by']);
            $reportingNames = $assignmentNames[$r['id']]['reporting'] ?? acal_auditor_names($r['reporting_by']);
            $names = array_values(array_unique(array_merge($physicalNames, $reportingNames)));
            $out[] = [
                'names' => $names, 'title' => implode(' / ', $names) ?: 'Unassigned Auditor',
                'id' => (int) $r['id'], 'tt' => empty(fcal_profile()['dorm_targets']) ? '' : (string) ($r['target_type'] ?? 'BRANCH'), 'b' => $r['branch_code'], 'co' => $r['company'], 'a' => $r['area'], 't' => $r['outlet_type'],
                'bn' => $branchNames[abc_normalize_branch_code($r['branch_code'])] ?? '',
                'ty' => acal_type_code($r['type_group']), 'tyRaw' => $r['inventory_type'],
                'ds' => $r['inventory_date'], 'de' => $r['inventory_end_date'] ?: $r['inventory_date'], 'dtext' => $r['inventory_text'],
                'm' => (int) $r['month_no'], 'q' => (int) $r['quarter_no'], 's' => $r['status'], 'due' => $r['due_date'],
                'closed' => $r['closed_report_date'], 'cl' => (int) $r['closed_late'], 'rs' => $r['report_submitted_at'] ?? null, 'as' => $r['audit_status'] ?? '',
                'p' => $r['physical_by'], 'rp' => $r['reporting_by'], 'pn' => array_values(array_unique($physicalNames)), 'rn' => array_values(array_unique($reportingNames)),
                'pids'=>$r['personnel_links']['physical']??[], 'rids'=>$r['personnel_links']['reporting']??[], 'aids'=>$r['auditor_ids']??[],
                'instructions' => $instructions[$r['id']] ?? [],
                'rm' => $r['remarks'], 'src' => $r['source'], 'own' => $r['source_sheet'] === 'MANUAL', 'freq' => $r['frequency'], 'cf' => $convertedFrom[(int) $r['id']] ?? '', 'cfh' => $convertedBy[(int) $r['id']] ?? null, 'cfs' => $convertedSrc[(int) $r['id']] ?? null,
                'vs' => substr((string) ($r['start_time'] ?? ''), 0, 5), 've' => substr((string) ($r['end_time'] ?? ''), 0, 5),
                'vr' => (string) ($r['visit_reason'] ?? ''), 'vc' => (string) ($r['visit_checklist'] ?? ''),
            ];
        }
        $branches = [];
        foreach ($allRows as $r) {
            if ($r['branch_code'] === '' || isset($branches[$r['branch_code']])) continue;
            $branches[$r['branch_code']] = ['co' => $r['company'], 'a' => $r['area'], 't' => $r['outlet_type']];
        }
        $pool = array_values(array_unique($pool));
        sort($pool);
        return [
            'year' => (int) $year, 'today' => $today, 'canManage' => (bool) $canManage, 'dueDays' => (int) $dueDays,
            'rows' => $out, 'branches' => $branches, 'pool' => $pool, 'roster'=>$roster,
            'months' => array_values(array_map(function ($n) { return ucfirst(strtolower($n)); }, acal_month_names())),
        ];
    }
}

/* ---------------------------------------------------------------- V2.646 new workbook + Report */

if (!function_exists('acal_branch_inactive')) {
    function acal_branch_inactive($status)
    {
        return in_array(strtoupper(trim((string) $status)), ['CLOSED', 'CL', 'NOT OPEN'], true);
    }
}

if (!function_exists('acal_parse_branch_sheet')) {
    /* BRANCH INVENTORY SCHEDULE: No, Month, Area, Branch, Company, Store/Kiosk, Inventory Date, Status, Types of Inventory,
     * Physical Inventory, Reporting, Closed Report Date, Audit TC Remarks. One row per count day. */
    function acal_parse_branch_sheet(array $sheetRows, array &$warnings, array &$stats)
    {
        $header = null;
        $headerRow = 0;
        foreach ($sheetRows as $number => $cells) {
            $map = acal_header_map($cells);
            if (in_array('branch', $map, true) && in_array('inv_date', $map, true) && in_array('month', $map, true)) { $header = $map; $headerRow = $number; break; }
        }
        if ($header === null) throw new RuntimeException('The BRANCH INVENTORY SCHEDULE sheet has no header row (Month, Branch, Inventory Date).');
        $rows = [];
        $bad = 0;
        $hasMonth = [];
        foreach ($sheetRows as $number => $cells) {
            if ($number <= $headerRow) continue;
            $mi = array_search('month', $header, true); $bi = array_search('branch', $header, true);
            if (acal_month_from_text(acal_text($cells[$mi] ?? '')) > 0) $hasMonth[strtoupper(acal_text($cells[$bi] ?? ''))] = true;
        }
        foreach ($sheetRows as $number => $cells) {
            if ($number <= $headerRow) continue;
            $f = [];
            foreach ($header as $col => $name) $f[$name] = $cells[$col] ?? null;
            $monthText = acal_text($f['month'] ?? '');
            $branch = strtoupper(acal_text($f['branch'] ?? ''));
            if ($branch === '' && !empty($f['dorm'])) $branch = strtoupper(acal_text($f['dorm'])); // T14 optional Dorm column (Admin Section)
            if ($monthText === '' && $branch === '') continue;
            $month = acal_month_from_text($monthText);
            // A branch listed only without a Month (e.g. PMMD) still joins the roster: kept as one undated January slot.
            if ($month === 0 && $branch !== '' && empty($hasMonth[$branch])) { $month = 1; $hasMonth[$branch] = true; }
            if ($month === 0) { $stats['no_month']++; continue; }
            if ($branch === '') { $stats['no_branch']++; continue; }
            [$start, $end, $invText] = acal_parse_dates($f['inv_date'] ?? null);
            [$closed, , $closedText] = acal_parse_dates($f['closed'] ?? null);
            if ($start !== null) $month = (int) substr($start, 5, 2);
            $status = strtoupper(trim(acal_text($f['status'] ?? '')));
            if ($status === '') $status = 'ACTIVE';
            if (acal_branch_inactive($status) && $start === null && $invText === '') $stats['inactive']++; // V2.1038: a Closed row with a visit date is still a visit
            $row = [
                'sheet' => 'BRANCH', 'excel_row' => $number, 'month_no' => $month, 'quarter_no' => acal_quarter_of_month($month),
                'area' => acal_canon_area($f['area'] ?? ''), 'branch_code' => mb_substr($branch, 0, 30),
                'company' => mb_substr(strtoupper(acal_text($f['company'] ?? '')), 0, 190), 'outlet_type' => acal_canon_outlet($f['outlet'] ?? ''),
                'inventory_date' => $start, 'inventory_end_date' => $end, 'inventory_text' => mb_substr($invText, 0, 80),
                'inventory_type' => mb_substr(strtoupper(acal_text($f['type'] ?? '')), 0, 60),
                'physical_by' => mb_substr(acal_text($f['physical'] ?? ''), 0, 120), 'reporting_by' => mb_substr(acal_text($f['reporting'] ?? ''), 0, 120),
                'closed_report_date' => $closed, 'closed_text' => $closed === null ? mb_substr($closedText, 0, 40) : '', 'remarks' => mb_substr(acal_text($f['remarks'] ?? ''), 0, 500),
                'branch_status' => mb_substr($status, 0, 20),
            ];
            if ($invText !== '' && $start === null && ++$bad <= 25) $warnings[] = 'Row ' . $number . ' (' . $branch . '): the inventory date "' . $invText . '" could not be read as a date; it is kept as text.';
            if ($closedText !== '' && $closed === null && ++$bad <= 25) $warnings[] = 'Row ' . $number . ' (' . $branch . '): the closed report date "' . $closedText . '" could not be read as a date.';
            $rows[] = $row;
        }
        if ($bad > 25) $warnings[] = 'And ' . ($bad - 25) . ' more date(s) could not be read.';
        return $rows;
    }
}

if (!function_exists('acal_working_days_between')) {
    /* Working days after $from up to and including $to (Saturday and Sunday skipped). 0 when $to is not after $from. */
    function acal_working_days_between($from, $to)
    {
        if ($from === null || $to === null || $to <= $from) return 0;
        $n = 0;
        $d = strtotime($from . ' 12:00:00');
        $end = strtotime($to . ' 12:00:00');
        for ($guard = 0; $d < $end && $guard < 800; $guard++) {
            $d += 86400;
            if ((int) date('N', $d) < 6) $n++;
        }
        return $n;
    }
}

if (!function_exists('acal_report_rows')) {
    /* One compact row per active slot for the Report tab (the browser draws every chart from these). s: C closed, R counted with report open, P planned (date ahead), N no date yet. d: working days to close (-1 when open). */
    function acal_report_rows(array $rows)
    {
        $out = [];
        foreach ($rows as $r) {
            if (!empty($r['inactive'])) continue;
            $st = $r['status'];
            $state = $st === 'CLOSED' ? 'C' : ($st === 'REPORTING' || $st === 'LATE' ? 'R' : ($st === 'PLANNED' ? 'P' : 'N'));
            $last = $r['inventory_end_date'] ?: $r['inventory_date'];
            $m = (int) ($r['inventory_date'] ? substr($r['inventory_date'], 5, 2) : $r['month_no']);
            $out[] = [
                'y' => (int) ($r['schedule_year'] ?? 0),
                'm' => $m >= 1 && $m <= 12 ? $m - 1 : -1,
                'a' => $r['area'] !== '' ? $r['area'] : 'UNSPECIFIED',
                'c' => $r['company'],
                's' => $state,
                'd' => $state === 'C' && $last && $r['closed_report_date'] ? acal_working_days_between($last, $r['closed_report_date']) : -1,
                'aids'=>$r['auditor_ids']??[],
                'p' => acal_auditor_names($r['physical_by']),
                'r' => acal_auditor_names($r['reporting_by']),
                // V2.862 Schedule KPI: dates for Period date and Personnel onsite days, branch, reason of visit, physical counter ids.
                'dt' => $r['inventory_date'] ?: null,
                'de' => $r['inventory_end_date'] ?: null,
                'b' => (string) ($r['branch_code'] ?? ''),
                'g' => acal_branch_group((string) ($r['branch_code'] ?? '')),
                'vr' => (string) ($r['visit_reason'] ?? ''),
                'pids' => array_values(array_map('strval', $r['personnel_links']['physical'] ?? [])),
            ];
        }
        return $out;
    }
}

if (!function_exists('acal_report_data')) {
    /* Everything the Report tab shows, from the filtered rows (inactive branches are already out). $today is Y-m-d. */
    function acal_report_data(array $rows, $today, $dueDays)
    {
        $counted = ['CLOSED', 'REPORTING', 'LATE'];
        $k = ['planned' => count($rows), 'counted' => 0, 'closed' => 0, 'ontime' => 0, 'notscheduled' => 0, 'avgdays' => null, 'late' => 0];
        $daysSum = 0;
        $daysN = 0;
        $months = [];
        for ($m = 1; $m <= 12; $m++) $months[$m] = ['closed' => 0, 'open' => 0, 'planned' => 0, 'none' => 0];
        $areas = [];
        $workload = [];
        $buckets = ['ontime' => 0, 'slow' => 0, 'veryslow' => 0, 'open' => 0, 'late' => 0];
        $pivot = [];
        foreach ($rows as $r) {
            $st = $r['status'];
            $isCounted = in_array($st, $counted, true);
            if ($isCounted) $k['counted']++;
            if ($st === 'OPEN' || $st === 'MISSED' || $st === 'CHECK') $k['notscheduled']++;
            if ($st === 'LATE') $k['late']++;
            $last = $r['inventory_end_date'] ?: $r['inventory_date'];
            if ($st === 'CLOSED') {
                $k['closed']++;
                $days = acal_working_days_between($last, $r['closed_report_date']);
                $daysSum += $days;
                $daysN++;
                if (!$r['closed_late']) { $k['ontime']++; $buckets['ontime']++; } elseif ($days <= 5) $buckets['slow']++; else $buckets['veryslow']++;
            } elseif ($st === 'REPORTING') $buckets['open']++;
            elseif ($st === 'LATE') $buckets['late']++;
            // month segments for the trend
            $m = (int) ($r['inventory_date'] ? substr($r['inventory_date'], 5, 2) : $r['month_no']);
            if ($m >= 1 && $m <= 12) {
                if ($st === 'CLOSED') $months[$m]['closed']++;
                elseif ($st === 'REPORTING' || $st === 'LATE') $months[$m]['open']++;
                elseif ($st === 'PLANNED') $months[$m]['planned']++;
                else $months[$m]['none']++;
            }
            // areas
            $area = $r['area'] !== '' ? $r['area'] : 'UNSPECIFIED';
            if (!isset($areas[$area])) $areas[$area] = ['label' => $area, 'slots' => 0, 'counted' => 0, 'closed' => 0, 'late' => 0];
            $areas[$area]['slots']++;
            if ($isCounted) $areas[$area]['counted']++;
            if ($st === 'CLOSED') $areas[$area]['closed']++;
            if ($st === 'LATE') $areas[$area]['late']++;
            // workload (counts the people named, one count each)
            foreach (acal_auditor_names($r['physical_by']) as $n) { $workload[$n]['label'] = $n; $workload[$n]['physical'] = ($workload[$n]['physical'] ?? 0) + 1; }
            foreach (acal_auditor_names($r['reporting_by']) as $n) { $workload[$n]['label'] = $n; $workload[$n]['reporting'] = ($workload[$n]['reporting'] ?? 0) + 1; }
            // qtr pivot
            $q = (int) ceil(max(1, $m) / 3);
            if (!isset($pivot[$area])) $pivot[$area] = ['label' => $area, 'q' => [1 => ['c' => 0, 'p' => 0], 2 => ['c' => 0, 'p' => 0], 3 => ['c' => 0, 'p' => 0], 4 => ['c' => 0, 'p' => 0]]];
            $pivot[$area]['q'][$q]['p']++;
            if ($isCounted) $pivot[$area]['q'][$q]['c']++;
        }
        $k['avgdays'] = $daysN ? round($daysSum / $daysN, 1) : null;
        foreach ($workload as &$w) { $w['physical'] = $w['physical'] ?? 0; $w['reporting'] = $w['reporting'] ?? 0; }
        unset($w);
        uasort($workload, function ($a, $b) { return ($b['physical'] + $b['reporting']) <=> ($a['physical'] + $a['reporting']) ?: strcmp($a['label'], $b['label']); });
        ksort($areas);
        ksort($pivot);
        return ['kpis' => $k, 'months' => $months, 'areas' => array_values($areas), 'workload' => array_values($workload), 'buckets' => $buckets, 'pivot' => array_values($pivot), 'dueDays' => (int) $dueDays];
    }
}
