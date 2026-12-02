<?php
/* V2.686: Audit Directory (Audit Team Coordinator only). One row per employee, keyed by employee_code.
 * The XLSX import reads only the "PERSONAL INFORMATION" sheet with the
 * native reader from helpers/dorm.php, shows a preview, then merges by Employee Code (rows missing from the file
 * are kept). Data is sensitive (birth date, address, mobile): every page view and change goes to activity_logs. */

require_once __DIR__ . '/dorm.php';
require_once __DIR__ . '/audit_personnel.php';
require_once __DIR__ . '/audit_directory_context.php';
require_once __DIR__ . '/audit_directory_analytics.php';
require_once __DIR__ . '/audit_directory_history.php';

if (!defined('ADIR_MAX_UPLOAD_BYTES')) define('ADIR_MAX_UPLOAD_BYTES', 5 * 1024 * 1024);
if (!defined('ADIR_MAX_ROWS')) define('ADIR_MAX_ROWS', 3000);
if (!defined('ADIR_PREVIEW_TTL')) define('ADIR_PREVIEW_TTL', 1800);
if (!defined('ADIR_IMPORT_SHEET')) define('ADIR_IMPORT_SHEET', 'PERSONAL INFORMATION');

if (!function_exists('adir_h')) {
    function adir_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

if (!function_exists('adir_fields')) {
    /* Field => label; PERSONAL INFORMATION uses header row 1, columns A-K, with optional personnel fields. */
    function adir_fields()
    {
        return [
            'employee_code' => 'Employee Code',
            'full_name' => 'Name',
            'birth_date' => 'Birth Date',
            'mobile_number' => 'Mobile Number',
            'permanent_address' => 'Permanent Address',
            'present_address' => 'Present Address',
            'date_hired' => 'Date Hired',
            'personal_email' => 'Personal Email',
            'company_email' => 'Company Email',
            'status' => 'Status',
            'resignation_date' => 'Resignation Date',
            'transfer_date' => 'Transfer Date',
            'awol_date' => 'AWOL Date',
            'termination_date' => 'Termination Date',
            'status_remarks' => 'Remarks',
            'position' => 'Position',
            'educational_attainment' => 'Educational Attainment',
        ];
    }
}

if (!function_exists('adir_header_map')) {
    /* Normalized sheet header => field. Only these headers are read; any other filled header is reported and ignored. */
    function adir_header_map()
    {
        return [
            'EMPLOYEE CODE' => 'employee_code',
            'NAME' => 'full_name',
            'BIRTH DATE' => 'birth_date',
            'MOBILE NUMBER' => 'mobile_number',
            'PERMANENT ADDRESS' => 'permanent_address',
            'PRESENT ADDRESS' => 'present_address',
            'DATE HIRED' => 'date_hired',
            'PERSONAL EMAIL' => 'personal_email',
            'COMPANY EMAIL' => 'company_email',
            'STATUS' => 'status',
            'RESIGNATION DATE' => 'resignation_date',
            'TRANSFER DATE' => 'transfer_date',
            'AWOL DATE' => 'awol_date',
            'TERMINATION DATE' => 'termination_date',
            'REMARKS' => 'status_remarks',
            'STATUS NOTE RESIGN ONLY' => 'status_remarks',
            'POSITION' => 'position',
            'EDUCATIONAL ATTAINMENT' => 'educational_attainment',
        ];
    }
}

if (!function_exists('adir_ensure_base_schema')) {
    function adir_ensure_base_schema($conn)
    {
        if (adir_t('directory') !== 'audit_directory') return aper_schema_ready($conn); // other profiles: no DDL on requests, the migration owns the table
        static $ready = false;
        if ($ready) return true;
        $sql = "CREATE TABLE IF NOT EXISTS audit_directory (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_code VARCHAR(40) NOT NULL,
            full_name VARCHAR(160) NOT NULL,
            birth_date DATE NULL,
            mobile_number VARCHAR(120) NOT NULL DEFAULT '',
            mobile_original VARCHAR(160) NOT NULL DEFAULT '',
            permanent_address VARCHAR(500) NOT NULL DEFAULT '',
            present_address VARCHAR(500) NOT NULL DEFAULT '',
            date_hired DATE NULL,
            personal_email VARCHAR(190) NOT NULL DEFAULT '',
            company_email VARCHAR(1000) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'ACTIVE',
            status_remarks VARCHAR(60) NOT NULL DEFAULT '',
            resignation_date DATE NULL,
            source VARCHAR(10) NOT NULL DEFAULT 'MANUAL',
            created_by INT NULL,
            created_by_name VARCHAR(160) NOT NULL DEFAULT '',
            updated_by INT NULL,
            updated_by_name VARCHAR(160) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_adir_code (employee_code),
            KEY idx_adir_status (status, full_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!mysqli_query($conn, $sql)) throw new RuntimeException('Unable to prepare the Audit Directory table: ' . mysqli_error($conn));
        $ready = true;
        return true;
    }
}

if (!function_exists('adir_actor')) {
    /* Effective session user (the TC). In "System Admin acting as" mode the admin email is added for the log. */
    function adir_actor()
    {
        $name = trim((string) ($_SESSION['full_name'] ?? ''));
        $via = '';
        if (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()) {
            $actor = ordesk_admin_actor_snapshot();
            $via = trim((string) ($actor['email'] ?? ''));
        }
        return [
            'id' => intval($_SESSION['user_id'] ?? 0),
            'name' => $name !== '' ? $name : (string) ($_SESSION['email'] ?? 'User'),
            'via' => $via,
        ];
    }
}

if (!function_exists('adir_log')) {
    /* activity_logs row (module AUDIT_DIRECTORY). Details never carry birth dates, addresses or mobile numbers. */
    function adir_log($conn, $action, $reference, $details)
    {
        $check = @mysqli_query($conn, "SHOW TABLES LIKE 'activity_logs'");
        if (!$check || mysqli_num_rows($check) === 0) return;
        $actor = adir_actor();
        $details = 'By ' . $actor['name'] . ($actor['via'] !== '' ? ' (via ' . $actor['via'] . ')' : '') . ': ' . $details;
        $userId = $actor['id'];
        $email = (string) ($_SESSION['email'] ?? '');
        $role = (string) ($_SESSION['role'] ?? '');
        $branch = (string) ($_SESSION['branch'] ?? '');
        $module = adir_profile()['module'];
        $action = substr((string) $action, 0, 100);
        $reference = substr((string) $reference, 0, 100);
        $stmt = @mysqli_prepare($conn, "INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isssssss', $userId, $email, $role, $branch, $module, $action, $reference, $details);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

/* ------------------------------------------------------------------ value cleaning */

if (!function_exists('adir_is_blank_marker')) {
    function adir_is_blank_marker($text)
    {
        return in_array(strtoupper(trim((string) $text)), ['', 'N/A', 'NA', 'N.A.', '-', '--', 'NONE', 'NULL'], true);
    }
}

if (!function_exists('adir_code')) {
    function adir_code($value)
    {
        $code = strtoupper(preg_replace('/\s+/', '', dorm_text($value)));
        return $code;
    }
}

if (!function_exists('adir_date')) {
    /* [Y-m-d|null, error|null]. Excel serials and common text dates; N/A and blanks are empty. */
    function adir_date($value, $label)
    {
        if ($value === null || (is_string($value) && adir_is_blank_marker($value))) return [null, null];
        $date = null;
        $text = dorm_text($value);
        if (is_int($value) || is_float($value)) {
            [$date] = dorm_date($value); // Excel serial (UTC based, no time zone shift)
        } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) $date = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $text, $m)) {
            if (checkdate((int) $m[1], (int) $m[2], (int) $m[3])) $date = sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]); // m/d/Y like Excel
        } else {
            // Local date() on purpose: strtotime() reads the text in the app time zone (dorm_date's gmdate() shifts it a day back).
            $time = strtotime($text);
            if ($time !== false && $time > 0) $date = date('Y-m-d', $time);
        }
        if ($date === null) return [null, 'Invalid ' . $label . ' "' . mb_substr((string) $text, 0, 40) . '"'];
        $year = (int) substr($date, 0, 4);
        if ($year < 1900 || $year > 2100) return [null, 'Invalid ' . $label . ' "' . $date . '"'];
        return [$date, null];
    }
}

if (!function_exists('adir_mobile')) {
    /* [normalized, original]. Numbers are split on " - ", "/", ",", ";" or new lines and joined with " - ".
     * A 10-digit number starting with 9 (Excel dropped the leading 0) gets its 0 back; +63 / 63 becomes 0.
     * The original text is always kept so nothing is lost. */
    function adir_mobile($value)
    {
        if ($value === null || $value === '') return ['', ''];
        $original = (is_int($value) || is_float($value)) ? dorm_text($value) : trim(preg_replace('/[ \t]+/', ' ', str_replace(["\r\n", "\r"], "\n", (string) $value)));
        if (adir_is_blank_marker($original)) return ['', ''];
        $parts = preg_split('/\s+-\s+|[\/,;|\n]+|\s+or\s+/i', $original);
        $out = [];
        foreach ($parts as $part) {
            $pieces = [$part];
            $digitsOnly = preg_replace('/\D/', '', $part);
            if (strlen($digitsOnly) > 13 && strpos($part, '-') !== false) $pieces = explode('-', $part);
            foreach ($pieces as $piece) {
                $digits = preg_replace('/\D/', '', $piece);
                if ($digits === '') continue;
                if (strlen($digits) === 12 && substr($digits, 0, 2) === '63') $digits = '0' . substr($digits, 2);
                elseif (strlen($digits) === 10 && $digits[0] === '9') $digits = '0' . $digits;
                if (!in_array($digits, $out, true)) $out[] = $digits;
            }
        }
        return [substr(implode(' - ', $out), 0, 120), substr(str_replace("\n", ' / ', $original), 0, 160)];
    }
}

if (!function_exists('adir_company_emails')) {
    /* Multi-line company email cell -> one address per line, lower case, no duplicates. Odd values are kept as typed. */
    function adir_company_emails($value)
    {
        if ($value === null) return '';
        $text = trim((string) $value);
        if (adir_is_blank_marker($text)) return '';
        $out = [];
        foreach (preg_split('/[\s,;]+/', $text) as $part) {
            $part = strtolower(trim($part));
            if ($part !== '' && !in_array($part, $out, true)) $out[] = $part;
        }
        return substr(implode("\n", $out), 0, 1000);
    }
}

if (!function_exists('adir_status')) {
    /* [ACTIVE|RESIGN|'' (blank), remarks, error|null]. "FORCE RESIGN" etc. become RESIGN and keep the text as remarks. */
    function adir_status($value)
    {
        $text = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $value)));
        if ($text === '') return ['', '', null];
        if (strpos($text, 'RESIGN') !== false) return ['RESIGN', $text === 'RESIGN' ? '' : substr($text, 0, 60), null];
        if (in_array($text, ['TERMINATE','TERMINATION'],true)) $text = 'TERMINATED';
        if (in_array($text, ['ACTIVE','AWOL','TERMINATED','TRANSFER'],true)) return [$text, '', null];
        return ['', '', 'Unknown Status "' . mb_substr($text, 0, 30) . '" (use ACTIVE, RESIGN, AWOL, TERMINATED or TRANSFER)'];
    }
}

if (!function_exists('adir_clean_record')) {
    /* Raw field values -> ['data' => cleaned, 'errors' => [], 'notes' => []]. Empty strings / null mean "not given". */
    function adir_clean_record(array $raw)
    {
        $errors = [];
        $notes = [];
        $data = [];
        $data['employee_code'] = adir_code($raw['employee_code'] ?? '');
        if ($data['employee_code'] === '') $errors[] = 'No Employee Code';
        elseif (strlen($data['employee_code']) > 40 || !preg_match('/^[A-Z0-9][A-Z0-9._\/-]*$/', $data['employee_code'])) $errors[] = 'Invalid Employee Code "' . mb_substr($data['employee_code'], 0, 40) . '"';

        $data['full_name'] = mb_substr(dorm_text($raw['full_name'] ?? ''), 0, 160);
        if ($data['full_name'] === '' || adir_is_blank_marker($data['full_name'])) { $data['full_name'] = ''; $errors[] = 'No name'; }

        foreach (['birth_date' => 'Birth Date', 'date_hired' => 'Date Hired', 'resignation_date' => 'Resignation Date', 'transfer_date' => 'Transfer Date', 'awol_date' => 'AWOL Date', 'termination_date' => 'Termination Date'] as $field => $label) {
            [$date, $err] = adir_date($raw[$field] ?? null, $label);
            $data[$field] = $date;
            if ($err !== null) $errors[] = $err;
        }

        [$data['mobile_number'], $data['mobile_original']] = adir_mobile($raw['mobile_number'] ?? '');

        foreach (['permanent_address', 'present_address'] as $field) {
            $text = mb_substr(dorm_text($raw[$field] ?? ''), 0, 500);
            $data[$field] = adir_is_blank_marker($text) ? '' : $text;
        }

        $personal = strtolower(trim((string) ($raw['personal_email'] ?? '')));
        $data['personal_email'] = adir_is_blank_marker($personal) ? '' : mb_substr($personal, 0, 190);
        if ($data['personal_email'] !== '' && !filter_var($data['personal_email'], FILTER_VALIDATE_EMAIL)) $notes[] = 'Personal email looks invalid (kept as typed)';

        $data['company_email'] = adir_company_emails($raw['company_email'] ?? '');
        foreach ($data['company_email'] === '' ? [] : explode("\n", $data['company_email']) as $mail) {
            if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) { $notes[] = 'Company email "' . $mail . '" looks invalid (kept as typed)'; break; }
        }

        [$data['status'], $data['status_remarks'], $statusErr] = adir_status($raw['status'] ?? '');
        if ($statusErr !== null) $errors[] = $statusErr;
        if (isset($raw['status_remarks']) && trim((string)$raw['status_remarks'])!=='') $data['status_remarks']=mb_substr(trim((string)$raw['status_remarks']),0,1000);
        $data['position']=aper_position($raw['position']??'');
        $edu = mb_substr(dorm_text($raw['educational_attainment'] ?? ''), 0, 160); // optional free text; blank keeps the saved value on import
        $data['educational_attainment'] = adir_is_blank_marker($edu) ? '' : $edu;
        // Validate against the existing record after merge; never infer a Clerk type.
        if(array_key_exists('job_assignment',$raw))$notes[]='Legacy Job Assignment is no longer used and was ignored.';


        return ['data' => $data, 'errors' => $errors, 'notes' => $notes];
    }
}

/* ------------------------------------------------------------------ XLSX import */

if (!function_exists('adir_header_key')) {
    function adir_header_key($text)
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9]+/', ' ', strtoupper((string) $text))));
    }
}

if (!function_exists('adir_parse_workbook')) {
    /* V2.692: PERSONAL INFORMATION only; verified row-1 headers, data from row 2, empty padding skipped.
     * Returns ['rows' => [[row, data, errors, notes]], 'warnings' => [], 'columns' => [letter => header]]. */
    function adir_parse_workbook($path)
    {
        if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) throw new RuntimeException('Excel import needs PHP ZipArchive and SimpleXML.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('Unable to open the workbook. Save it as .xlsx and try again.');
        try {
            $map = dorm_xlsx_sheet_map($zip);
            // V2.999: a combined directory workbook (tabs ADMIN / MIS / AUDIT) imports the tab of the open directory.
            $tab = ['audit' => 'AUDIT', 'mis' => 'MIS', 'admin_office' => 'ADMIN'][adir_profile()['key']] ?? '';
            $use = isset($map[ADIR_IMPORT_SHEET]) ? ADIR_IMPORT_SHEET : (isset($map[$tab]) ? $tab : '');
            if ($use === '') {
                throw new RuntimeException('Sheet "' . ADIR_IMPORT_SHEET . '"' . ($tab !== '' ? ' or "' . $tab . '"' : '') . ' was not found. Sheets in this file: ' . implode(', ', array_keys($map)) . '.');
            }
            $sheet = dorm_xlsx_read_sheet($zip, $map[$use], dorm_xlsx_shared_strings($zip));
        } finally {
            $zip->close();
        }

        $headerMap = adir_header_map();
        $columns = [];
        $warnings = [];
        foreach ((array) ($sheet[1] ?? []) as $letter => $header) {
            $key = adir_header_key($header);
            if ($key === '') continue;
            if ($key === 'JOB ASSIGNMENT') {
                $warnings[] = 'Legacy Job Assignment is no longer used and was ignored.';
                continue;
            }
            if (isset($headerMap[$key]) && !in_array($headerMap[$key], $columns, true)) $columns[$letter] = $headerMap[$key];
            else $warnings[] = 'Column ' . $letter . ' "' . mb_substr((string) $header, 0, 40) . '" is not part of the directory and was ignored.';
        }
        if (!in_array('employee_code', $columns, true) || !in_array('full_name', $columns, true)) {
            throw new RuntimeException('Header row 1 of "' . ADIR_IMPORT_SHEET . '" must have EMPLOYEE CODE and NAME.');
        }
        foreach (adir_fields() as $field => $label) {
            if (!in_array($field, $columns, true)) $warnings[] = 'Column "' . $label . '" is missing; existing values for it are kept.';
        }

        $rows = [];
        foreach ($sheet as $rowNumber => $cells) {
            if ($rowNumber <= 1) continue;
            $raw = [];
            foreach ($columns as $letter => $field) {
                if (isset($cells[$letter])) $raw[$field] = $cells[$letter];
            }
            if (!$raw) continue; // padding row: nothing in the directory columns
            // This workbook repeats ACTIVE in the date column for ACTIVE employees; it supplies no date.
            if (strtoupper(trim((string) ($raw['status'] ?? ''))) === 'ACTIVE'
                && strtoupper(trim((string) ($raw['resignation_date'] ?? ''))) === 'ACTIVE') {
                $raw['resignation_date'] = null;
            }
            if (count($rows) >= ADIR_MAX_ROWS) throw new RuntimeException('The sheet has more than ' . ADIR_MAX_ROWS . ' rows. Split the file and import again.');
            // V2.999: combined workbook uses short Audit titles; map the unambiguous ones, never guess the Clerk type (STAFF stays blank for authorized review).
            $posNote = '';
            if (isset($raw['position']) && aper_jobs()) {
                $p = strtoupper(trim((string) $raw['position']));
                $alias = ['TC' => 'Audit Team Coordinator', 'SPECIALIST' => 'Audit Specialist'];
                if (isset($alias[$p])) $raw['position'] = $alias[$p];
                elseif ($p === 'STAFF') { $raw['position'] = ''; $posNote = 'Position STAFF left blank: choose Internal or External Clerk after import.'; }
            }
            $clean = adir_clean_record($raw);
            if ($posNote !== '') $clean['notes'][] = $posNote;
            $rows[] = ['row' => (int) $rowNumber, 'data' => $clean['data'], 'errors' => $clean['errors'], 'notes' => $clean['notes']];
        }

        $seen = [];
        foreach ($rows as $i => $r) {
            $code = $r['data']['employee_code'];
            if ($code !== '') $seen[$code][] = $i;
        }
        foreach ($seen as $code => $indexes) {
            if (count($indexes) < 2) continue;
            $numbers = array_map(function ($i) use ($rows) { return $rows[$i]['row']; }, $indexes);
            foreach ($indexes as $i) $rows[$i]['errors'][] = 'Duplicate Employee Code in file (rows ' . implode(', ', $numbers) . ')';
        }

        return ['sheet' => ADIR_IMPORT_SHEET, 'rows' => $rows, 'warnings' => $warnings, 'columns' => $columns];
    }
}

if (!function_exists('adir_read_upload')) {
    /* Validates the uploaded file (xlsx only, max 5MB) and parses it straight from the temp file; it is never stored. */
    function adir_read_upload($field = 'import_file')
    {
        if (empty($_FILES[$field]) || empty($_FILES[$field]['name'])) throw new Exception('Select the '.adir_profile()['label'].' Directory'.' Excel (.xlsx) file.');
        $f = $_FILES[$field];
        if (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'xlsx') throw new Exception('Only .xlsx files are supported.');
        $info = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], ''.adir_profile()['label'].' Directory'.' Excel file', ADIR_MAX_UPLOAD_BYTES);
        if (!$info) throw new Exception('Select the '.adir_profile()['label'].' Directory'.' Excel (.xlsx) file.');
        return [basename((string) $f['name']), adir_parse_workbook($f['tmp_name'])];
    }
}

if (!function_exists('adir_existing_by_codes')) {
    function adir_existing_by_codes($conn, array $codes)
    {
        $codes = array_values(array_unique(array_filter($codes, 'strlen')));
        $out = [];
        foreach (array_chunk($codes, 200) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = mysqli_prepare($conn, "SELECT * FROM ".adir_t('directory')." WHERE employee_code IN ($in)");
            if (!$stmt) continue;
            mysqli_stmt_bind_param($stmt, str_repeat('s', count($chunk)), ...$chunk);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($res && ($row = mysqli_fetch_assoc($res))) $out[strtoupper($row['employee_code'])] = $row;
            mysqli_stmt_close($stmt);
        }
        return $out;
    }
}

if (!function_exists('adir_changes')) {
    /* Fields the file would change. Values the file leaves empty keep what is saved. */
    function adir_changes(array $data, array $existing)
    {
        $changed = [];
        foreach (['full_name', 'birth_date', 'mobile_number', 'permanent_address', 'present_address', 'date_hired', 'personal_email', 'company_email', 'status', 'status_remarks', 'resignation_date', 'transfer_date', 'awol_date', 'termination_date', 'position', 'educational_attainment'] as $field) {
            $new = $data[$field] ?? null;
            if ($new === null || $new === '') continue;
            if ((string) $new !== (string) ($existing[$field] ?? '')) $changed[] = $field;
        }
        return array_values(array_unique($changed));
    }
}

if (!function_exists('adir_classify')) {
    /* Adds 'action' (NEW / UPDATE / SAME / ERROR) and 'changed' to every parsed row, against the current table. */
    function adir_classify($conn, array $rows)
    {
        $existing = adir_existing_by_codes($conn, array_map(function ($r) { return $r['data']['employee_code']; }, $rows));
        $summary = ['total' => count($rows), 'new' => 0, 'update' => 0, 'same' => 0, 'error' => 0];
        foreach ($rows as &$r) {
            $r['changed'] = [];
            // Also neutralize previews created before V2.690; never write a legacy assignment.
            if(array_key_exists('job_assignment',$r['data'])) {
                unset($r['data']['job_assignment']);
                $r['notes'][]='Legacy Job Assignment is no longer used and was ignored.';
            }
            $r['data']['position']=aper_position($r['data']['position']??'');
            if ($r['errors']) { $r['action'] = 'ERROR'; $summary['error']++; continue; }
            $code = $r['data']['employee_code'];
            $merged=$existing[$code]??[];
            foreach($r['data'] as $k=>$v)if($v!==null && $v!=='')$merged[$k]=$v;
            $dateErrors=adir_employment_errors($merged);
            if($dateErrors){$r['errors']=array_merge($r['errors'],$dateErrors);$r['action']='ERROR';$summary['error']++;continue;}
            $err=aper_position_error($merged['position']??'', $existing[$code]['position']??'');
            if($err!==''){$r['errors'][]=$err;$r['action']='ERROR';$summary['error']++;continue;}
            if(aper_position_review($merged['position']??''))$r['notes'][]='Legacy Position preserved. Authorized correction required; Audit Staff is not automatically mapped to either Clerk.';
            if (!isset($existing[$code])) { $r['action'] = 'NEW'; $summary['new']++; continue; }
            $r['changed'] = adir_changes($r['data'], $existing[$code]);
            $r['action'] = $r['changed'] ? 'UPDATE' : 'SAME';
            $summary[$r['changed'] ? 'update' : 'same']++;
        }
        unset($r);
        return [$rows, $summary, $existing];
    }
}

if (!function_exists('adir_commit_rows')) {
    /* Merge by Employee Code inside one transaction. Classification is recomputed here, not trusted from the preview. */
    function adir_commit_rows($conn, array $rows)
    {
        adir_ensure_schema($conn);
        $actor = adir_actor();
        mysqli_begin_transaction($conn);
        try {
            aper_query($conn,'SELECT id FROM '.adir_t('directory').' ORDER BY id FOR UPDATE');
            [$rows, $summary, $existing] = adir_classify($conn, $rows);
            foreach ($rows as $r) {
                if ($r['action'] === 'NEW') {
                    $d = $r['data'];
                    if ($d['status'] === '') $d['status'] = 'ACTIVE';
                    adir_insert($conn, $d, 'IMPORT', $actor);
                } elseif ($r['action'] === 'UPDATE') {
                    $set = [];
                    foreach ($r['changed'] as $field) $set[$field] = $field === 'status_remarks' && ($r['data']['status_remarks'] ?? '') === '' ? '' : $r['data'][$field];
                    if (in_array('mobile_number', $r['changed'], true)) $set['mobile_original'] = $r['data']['mobile_original'];
                    adir_update($conn, (int) $existing[$r['data']['employee_code']]['id'], $set, $actor, 'IMPORT');
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        return $summary;
    }
}

/* ------------------------------------------------------------------ table writes / reads */

if (!function_exists('adir_insert')) {
    function adir_insert($conn, array $d, $source, array $actor)
    {
        $dateErrors=adir_employment_errors($d);if($dateErrors)throw new RuntimeException(implode(' ',$dateErrors));
        $d['position']=aper_position($d['position']??'');
        $positionError=aper_position_error($d['position']);
        if($positionError!=='')throw new RuntimeException($positionError);
        $stmt = mysqli_prepare($conn, "INSERT INTO ".adir_t('directory')." (employee_code,full_name,birth_date,mobile_number,mobile_original,permanent_address,present_address,date_hired,personal_email,company_email,status,status_remarks,resignation_date,transfer_date,source,created_by,created_by_name,updated_by,updated_by_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        if (!$stmt) throw new RuntimeException('Unable to save the directory row.');
        $vals = [$d['employee_code'], $d['full_name'], $d['birth_date'], $d['mobile_number'], $d['mobile_original'], $d['permanent_address'], $d['present_address'], $d['date_hired'], $d['personal_email'], $d['company_email'], $d['status'], $d['status_remarks'], $d['resignation_date'], $d['transfer_date']??null, $source];
        $uid = $actor['id'];
        $uname = $actor['name'];
        mysqli_stmt_bind_param($stmt, str_repeat('s', 15) . 'isis', ...array_merge($vals, [$uid, $uname, $uid, $uname]));
        if (!mysqli_stmt_execute($stmt)) {
            $err = mysqli_errno($conn) === 1062 ? 'Employee Code ' . $d['employee_code'] . ' already exists.' : 'Unable to save the directory row.';
            mysqli_stmt_close($stmt);
            throw new RuntimeException($err);
        }
        $id = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        aper_query($conn,'UPDATE '.adir_t('directory').' SET position=?,educational_attainment=?,awol_date=?,termination_date=? WHERE id=?',[$d['position'],$d['educational_attainment']??'',$d['awol_date']??null,$d['termination_date']??null,$id]);
        adir_ledger_record($conn,null,['id'=>$id]+$d,$source==='IMPORT'?'IMPORT':'ADD');
        adir_log($conn,'PERSONNEL_ADD',$d['employee_code'],'employee_id='.$id.'; source='.$source.'; status='.$d['status'].'.');
        return $id;
    }
}

if (!function_exists('adir_update')) {
    /* $set: field => value, limited to the directory columns. */
    function adir_update($conn, $id, array $set, array $actor, string $source = 'EDIT', string $note = '')
    {
        return aper_tx($conn,function()use($conn,$id,$set,$actor,$source,$note){
        $before=aper_query($conn,'SELECT * FROM '.adir_t('directory').' WHERE id=? FOR UPDATE',[$id])[0]??null;
        if(!$before)throw new RuntimeException('Employee not found.');
        $dateErrors=adir_employment_errors(array_replace($before,$set));if($dateErrors)throw new RuntimeException(implode(' ',$dateErrors));
        if(array_key_exists('position',$set)) {
            $set['position']=aper_position($set['position']);
            $positionError=aper_position_error($set['position'],$before['position']);
            if($positionError!=='')throw new RuntimeException($positionError);
        }
        $allowed = ['full_name', 'birth_date', 'mobile_number', 'mobile_original', 'permanent_address', 'present_address', 'date_hired', 'personal_email', 'company_email', 'status', 'status_remarks', 'resignation_date', 'transfer_date', 'awol_date', 'termination_date', 'position', 'educational_attainment'];
        $parts = [];
        $vals = [];
        foreach ($set as $field => $value) {
            if (!in_array($field, $allowed, true)) continue;
            $parts[] = $field . '=?';
            $vals[] = $value;
        }
        if (!$parts) return false;
        $sql = 'UPDATE '.adir_t('directory').' SET ' . implode(',', $parts) . ',updated_by=?,updated_by_name=? WHERE id=?';
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) throw new RuntimeException('Unable to update the directory row.');
        $types = str_repeat('s', count($vals)) . 'isi';
        $vals[] = $actor['id'];
        $vals[] = $actor['name'];
        $vals[] = (int) $id;
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) throw new RuntimeException('Unable to update the directory row.');
        if(isset($set['status']))aper_disable($conn,$id,$set['status']);
        // V2.707: every status change and dated correction joins the status ledger in this transaction.
        $after=aper_query($conn,'SELECT * FROM '.adir_t('directory').' WHERE id=?',[$id])[0]??null;
        if($after)adir_ledger_record($conn,$before,$after,$source,$note);
        adir_log($conn,'PERSONNEL_EDIT',$before['employee_code'],'employee_id='.$id.'; fields='.implode(',',array_keys($set)).'; status '.$before['status'].' -> '.($set['status']??$before['status']).'.');
        return true;
        });
    }
}

if (!function_exists('adir_get')) {
    function adir_get($conn, $id)
    {
        $stmt = mysqli_prepare($conn, 'SELECT * FROM '.adir_t('directory').' WHERE id=? LIMIT 1');
        if (!$stmt) return null;
        $id = (int) $id;
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('adir_save_manual')) {
    /* Add New / Edit form. The form is the whole record: an empty field clears that value. Employee Code is fixed on edit. */
    function adir_save_manual($conn, array $post, $id = 0)
    {
        adir_ensure_schema($conn);
        $actor = adir_actor();
        $existing = $id > 0 ? adir_get($conn, $id) : null;
        if ($id > 0 && !$existing) throw new RuntimeException('Directory row not found.');
        $raw = [];
        foreach (array_keys(adir_fields()) as $field) $raw[$field] = isset($post[$field]) ? trim((string) $post[$field]) : '';
        if ($existing) { $raw['employee_code'] = $existing['employee_code'];
            foreach(['resignation_date','transfer_date','awol_date','termination_date']as $f)if(!array_key_exists($f,$post))$raw[$f]=$existing[$f]??null;
        }
        $clean = adir_clean_record($raw);
        $d = $clean['data'];
        $status = strtoupper(trim((string) ($post['status'] ?? '')));
        if (!in_array($status, ['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER', 'TERMINATED'], true)) $clean['errors'][] = 'Choose ACTIVE, RESIGN, AWOL, TERMINATED or TRANSFER';
        if ($clean['errors']) throw new RuntimeException(implode('. ', array_unique($clean['errors'])) . '.');
        $d['status'] = $status;
        $d['status_remarks'] = mb_substr(trim((string) ($post['status_remarks'] ?? '')), 0, 1000);
        $positionError=aper_position_error($d['position'],$existing['position']??'');
        if($positionError!=='')throw new RuntimeException($positionError);
        if ($existing) {
            $set = $d;
            unset($set['employee_code']);
            $changed = [];
            foreach ($set as $field => $value) if ((string) $value !== (string) ($existing[$field] ?? '')) $changed[] = $field;
            if ($changed) adir_update($conn, (int) $existing['id'], $set, $actor);
            return [(int) $existing['id'], $d['employee_code'], $changed, $clean['notes']];
        }
        if (adir_existing_by_codes($conn, [$d['employee_code']])) throw new RuntimeException('Employee Code ' . $d['employee_code'] . ' already exists. Use Edit instead.');
        $newId = aper_tx($conn,fn()=>adir_insert($conn, $d, 'MANUAL', $actor));
        return [$newId, $d['employee_code'], array_keys(adir_fields()), $clean['notes']];
    }
}

if (!function_exists('adir_set_status')) {
    function adir_set_status($conn, $id, $status)
    {
        $row = adir_get($conn, $id);
        if (!$row) throw new RuntimeException('Directory row not found.');
        $status = strtoupper(trim((string) $status));
        if (!in_array($status, ['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER', 'TERMINATED'], true)) throw new RuntimeException('Choose ACTIVE, RESIGN, AWOL, TERMINATED or TRANSFER.');
        if ($row['status'] === $status) return [$row, false];
        $set = ['status' => $status];
        adir_update($conn, (int) $row['id'], $set, adir_actor(), 'STATUS');
        return [$row, true];
    }
}

if (!function_exists('adir_list')) {
    function adir_list($conn, $q, $status) { return adir_filtered_rows($conn,array_replace(adir_filter_defaults(),['q'=>$q,'status'=>$status])); }
}

if (!function_exists('adir_counts')) {
    function adir_counts($conn)
    {
        $out = ['ACTIVE' => 0, 'RESIGN' => 0, 'AWOL' => 0, 'TRANSFER' => 0];
        $res = @mysqli_query($conn, 'SELECT status, COUNT(*) total FROM '.adir_t('directory').' GROUP BY status');
        while ($res && ($row = mysqli_fetch_assoc($res))) $out[$row['status']] = (int) $row['total'];
        return $out;
    }
}

if (!function_exists('adir_date_text')) {
    function adir_date_text($date)
    {
        if (!$date) return '';
        $t = strtotime((string) $date);
        return $t ? date('M j, Y', $t) : (string) $date;
    }
}

function adir_ensure_schema($conn) {
    aper_require_schema($conn);
    if(!aper_query($conn,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".adir_t('directory')."' AND COLUMN_NAME='transfer_date' AND DATA_TYPE='date' AND IS_NULLABLE='YES'"))throw new RuntimeException(''.adir_profile()['label'].' Directory'.' setup is incomplete. Import migrations/V2_694_audit_directory_transfer_date.sql after a database backup.');
    $dates=aper_query($conn,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".adir_t('directory')."' AND COLUMN_NAME IN ('awol_date','termination_date') AND DATA_TYPE='date' AND IS_NULLABLE='YES'");
    if(count($dates)!==2)throw new RuntimeException(''.adir_profile()['label'].' Directory'.' setup is incomplete. Import migrations/V2_706_audit_directory_end_dates.sql after a database backup.');
    adir_ledger_ready($conn);
    return true;
}
