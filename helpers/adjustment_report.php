<?php
require_once __DIR__ . '/adjustment_performance.php';
require_once __DIR__ . '/adjustment_years.php';
/* PATCH V2 378: Audit Adjustment Report / Monitoring canonical data + Excel reconciliation engine. */

if (!function_exists('arm_h')) {
    function arm_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('arm_q')) {
    function arm_q($conn, $v) { return "'" . mysqli_real_escape_string($conn, (string)$v) . "'"; }
}
if (!function_exists('arm_rows')) {
    function arm_rows($conn, $sql) {
        $result = mysqli_query($conn, $sql);
        if (!$result) { error_log('Adjustment Report SQL error: '.mysqli_error($conn)); return []; }
        $rows = [];
        while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
        mysqli_free_result($result);
        return $rows;
    }
}
if (!function_exists('arm_table_exists')) {
    function arm_table_exists($conn, $table) {
        $table = mysqli_real_escape_string($conn, (string)$table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$table}'");
        $ok = $res && mysqli_num_rows($res) > 0;
        if ($res) mysqli_free_result($res);
        return $ok;
    }
}
if (!function_exists('arm_money')) {
    function arm_money($v) { $n=(float)$v; return ($n<0?'-₱':'₱') . number_format(abs($n), 2); }
}
if (!function_exists('arm_num')) {
    function arm_num($v, $decimals = 2) {
        if ($v === null || $v === '') return '-';
        $n = (float)$v;
        if (abs($n - round($n)) < 0.0000005) return number_format($n, 0);
        return number_format($n, $decimals);
    }
}
if (!function_exists('arm_normalize_space')) {
    function arm_normalize_space($v) {
        $v = str_replace(["\xC2\xA0", "\xE2\x80\xAF"], ' ', (string)$v);
        return trim(preg_replace('/\s+/', ' ', $v));
    }
}
if (!function_exists('arm_canon')) {
    function arm_canon($v) { return strtoupper(arm_normalize_space($v)); }
}
if (!function_exists('arm_header_key')) {
    function arm_header_key($v) {
        $v = arm_canon($v);
        $v = str_replace(['’', '`'], "'", $v);
        $v = preg_replace('/\s*\/\s*/', '/', $v);
        $v = preg_replace('/\s+/', ' ', $v);
        return trim($v);
    }
}
if (!function_exists('arm_month_name')) {
    function arm_month_name($m) {
        $names = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
        return $names[intval($m)] ?? 'Unmapped';
    }
}
if (!function_exists('arm_month_number')) {
    function arm_month_number($v) {
        $v = arm_canon($v);
        $map = ['JANUARY'=>1,'FEBRUARY'=>2,'MARCH'=>3,'APRIL'=>4,'MAY'=>5,'JUNE'=>6,'JULY'=>7,'AUGUST'=>8,'SEPTEMBER'=>9,'OCTOBER'=>10,'NOVEMBER'=>11,'DECEMBER'=>12,
            'JAN'=>1,'FEB'=>2,'MAR'=>3,'APR'=>4,'JUN'=>6,'JUL'=>7,'AUG'=>8,'SEP'=>9,'SEPT'=>9,'OCT'=>10,'NOV'=>11,'DEC'=>12];
        return intval($map[$v] ?? 0);
    }
}
if (!function_exists('arm_excel_serial_date')) {
    function arm_excel_serial_date($raw) {
        if (!is_numeric($raw)) return null;
        $serial = (float)$raw;
        if ($serial < 1 || $serial > 100000) return null;
        // Excel's 1900 system includes the historical leap-year bug; 25569 is 1970-01-01.
        $seconds = (int)round(($serial - 25569) * 86400);
        return gmdate('Y-m-d', $seconds);
    }
}
if (!function_exists('arm_parse_date')) {
    function arm_parse_date($raw, $kind = '') {
        $raw = trim((string)$raw);
        if ($raw === '') return null;
        if (in_array($kind, ['NUMERIC','FORMULA_NUMERIC'], true) && is_numeric($raw)) return arm_excel_serial_date($raw);
        if (preg_match('/^\d+(?:\.0+)?$/', $raw) && (float)$raw > 25000 && (float)$raw < 80000) return arm_excel_serial_date($raw);
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d', $ts) : null;
    }
}
if (!function_exists('arm_fixed_options')) {
    function arm_fixed_options() {
        return [
            'MONTH' => ['JANUARY','FEBRUARY','MARCH','APRIL','MAY','JUNE','JULY','AUGUST','SEPTEMBER','OCTOBER','NOVEMBER','DECEMBER'],
            'FINDINGS_OF' => ['AUDIT','RETAIL','ONLINE','SM','PROD','BILLING','OFJI'],
            'AREA_SECTION' => ['MM1','MM2','SOUTH','NORTH','VISAYAS','MINDANAO','OFJI','SW SM','SW PROD','OFJI SM','OFJI PROD','SW ONLINE','OFJI ONLINE','MM3','BILLING'],
            'COMPANY' => ['SW','OCAMPOS'],
            'REASON' => ['FOR UPLOAD','CHANGE CODE','SR (STOCKS REPLACEMENT)','SR (SALES REPLACEMENT)','SALES RETURN (RETAIL)','WRONG ENCODED SALES','UN ENCODED SALES','PO. POSITIVE','WRONG ENTRY','SALES (ONLINE)','SALES RETURN (ONLINE)','VOID+REVERSED','REVERSAL','NEGATIVE TO BRANCH','LOST ITEM'],
            'ADJUSTMENT_TYPE' => ['CC-IN','CC-OUT','AF - PLUS','AF - MINUS','CASH SALES INTEGRATED','CONS - IN','CONS - OUT','DISC - IN','DISC - OUT','DISPOSAL','RM - OUT','RM - IN','FREEBIES','+FUP','-FUP','P.O (INTEGRATED)','SALES RETURNS (INTEGRATED)'],
        ];
    }
}
if (!function_exists('arm_source_profiles')) {
    function arm_source_profiles() {
        return [
            'ADJUSTMENT MONITORING 2026' => ['year'=>2026,'label'=>'2026 official monitoring'],
            'ADJUSTMENT MONITORING 2024' => ['year'=>2024,'label'=>'2024 historical monitoring'],
            'ADJUSTMENT MONITORING 2025' => ['year'=>2025,'label'=>'2025 hidden monitoring candidate'],
            'ADJUSTMENT SUMMARY MONITORING 2' => ['year'=>2025,'label'=>'2025 visible summary monitoring'],
            '2025' => ['year'=>2025,'label'=>'2025 hidden archive candidate'],
        ];
    }
}
if (!function_exists('arm_auto_source_sheets')) {
    function arm_auto_source_sheets($sheetMap) {
        // V381: import one workbook as one reporting set. Known official year sheets are
        // selected by name, not by Excel visibility state, because Google Sheets/Excel
        // exports can preserve different hidden/visible flags. Archive/helper sheets are
        // still explicitly excluded so they cannot double count a year.
        $byYear = [];
        $summary2025 = null;
        $monitor2025 = null;
        foreach ((array)$sheetMap as $sheet) {
            $norm = arm_canon($sheet['name'] ?? '');
            if ($norm === '' || strpos($norm, 'ADJUSTMENT SPECIFIC SKUS') === 0) continue;
            if ($norm === '2025') continue; // archive candidate is never an automatic source
            if ($norm === 'ADJUSTMENT SUMMARY MONITORING 2') {
                $sheet['source_year'] = 2025;
                $sheet['priority'] = 100;
                $summary2025 = $sheet;
                continue;
            }
            if (preg_match('/^ADJUSTMENT MONITORING (20\d{2})$/', $norm, $m)) {
                $year = intval($m[1]);
                $sheet['source_year'] = $year;
                $sheet['priority'] = ($year === 2025 ? 40 : 90);
                if ($year === 2025) $monitor2025 = $sheet;
                else $byYear[$year] = $sheet;
            }
        }
        // 2025 workbook rule agreed with Audit: visible summary monitoring is the official
        // automatic source. The hidden monitoring sheet is only a fallback if the summary
        // sheet is absent; the plain "2025" archive is never auto-selected.
        if ($summary2025) $byYear[2025] = $summary2025;
        elseif ($monitor2025) $byYear[2025] = $monitor2025;
        ksort($byYear);
        return array_values($byYear);
    }
}if (!function_exists('arm_ocampos_locations')) {
    function arm_ocampos_locations() { return ['OBIC','OGAL','OMOA','ORMI','OFAR','OMEG','OFJI']; }
}
if (!function_exists('arm_canonical_company')) {
    function arm_canonical_company($rawCompany, $location = '', $area = '') {
        $raw = arm_canon($rawCompany);
        $loc = arm_canon($location);
        $area = arm_canon($area);
        $isOcampos = in_array($loc, arm_ocampos_locations(), true) || $loc === 'OFJI' || strpos($loc, 'OFJI ') === 0 || $area === 'OFJI' || strpos($area, 'OFJI ') === 0;
        if ($isOcampos) return 'OCAMPOS';
        if ($raw === 'OCAMPOS') return 'OCAMPOS';
        if ($raw === 'SW' || $raw === 'SW SM') return 'SW';
        return $raw;
    }
}
if (!function_exists('arm_canonical_category')) {
    function arm_canonical_category($group, $raw) {
        $v = arm_canon($raw);
        if ($v === '') return '';
        $options = arm_fixed_options();
        $aliases = [
            'ADJUSTMENT_TYPE' => [
                'DISPOSAL'=>'DISPOSAL','+FUP'=>'+FUP','-FUP'=>'-FUP',
                'P.O(INTEGRATED)'=>'P.O (INTEGRATED)','P.O  (INTEGRATED)'=>'P.O (INTEGRATED)',
                'SALES RETURNS(INTEGRATED)'=>'SALES RETURNS (INTEGRATED)'
            ],
        ];
        if (isset($aliases[$group][$v])) return $aliases[$group][$v];
        foreach (($options[$group] ?? []) as $opt) if (arm_canon($opt) === $v) return $opt;
        return $v;
    }
}
if (!function_exists('arm_identifier')) {
    function arm_identifier($raw) {
        $v = arm_normalize_space($raw);
        if (preg_match('/^([+-]?\d+)\.0+$/', $v, $m)) return $m[1];
        return strtoupper($v);
    }
}
if (!function_exists('arm_numeric_value')) {
    function arm_numeric_value($raw, $kind) {
        $raw = trim((string)$raw);
        if (!in_array($kind, ['NUMERIC','FORMULA_NUMERIC'], true)) return null;
        if ($raw === '' || !is_numeric($raw)) return null;
        return (float)$raw;
    }
}
if (!function_exists('arm_quality_rank')) {
    function arm_quality_rank($status) {
        return ['VALID'=>0,'WARNING'=>1,'UNMAPPED'=>2,'ERROR'=>3][strtoupper((string)$status)] ?? 0;
    }
}
if (!function_exists('arm_quality_merge')) {
    function arm_quality_merge($current, $candidate) {
        return arm_quality_rank($candidate) > arm_quality_rank($current) ? $candidate : $current;
    }
}
if (!function_exists('arm_ensure_schema')) {
    function arm_ensure_schema($conn) {
        $sqls = [];
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_records (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            record_no VARCHAR(64) NOT NULL,
            report_year SMALLINT NOT NULL,
            report_month TINYINT NOT NULL DEFAULT 0,
            adjustment_created_date DATE NULL,
            adjustment_posted_date DATE NULL,
            findings_of_raw VARCHAR(160) NULL,
            findings_of VARCHAR(160) NULL,
            area_section_raw VARCHAR(160) NULL,
            area_section VARCHAR(160) NULL,
            company_raw VARCHAR(120) NULL,
            company VARCHAR(120) NULL,
            transacting_location_raw VARCHAR(190) NULL,
            transacting_location VARCHAR(190) NULL,
            warehouse_raw VARCHAR(190) NULL,
            warehouse VARCHAR(190) NULL,
            adjustment_reason_raw VARCHAR(255) NULL,
            adjustment_reason VARCHAR(255) NULL,
            adjustment_type_raw VARCHAR(255) NULL,
            adjustment_type VARCHAR(255) NULL,
            ref_code_raw VARCHAR(255) NULL,
            ref_code VARCHAR(255) NULL,
            ref_no_raw VARCHAR(255) NULL,
            ref_no VARCHAR(255) NULL,
            sku_count_raw VARCHAR(255) NULL,
            sku_count DECIMAL(24,6) NULL,
            sku_count_kind VARCHAR(32) NOT NULL DEFAULT 'NUMERIC',
            item_qty_raw VARCHAR(255) NULL,
            item_qty DECIMAL(24,6) NULL,
            item_qty_kind VARCHAR(32) NOT NULL DEFAULT 'NUMERIC',
            total_amount_raw VARCHAR(255) NULL,
            total_amount DECIMAL(24,6) NULL,
            amount_kind VARCHAR(32) NOT NULL DEFAULT 'NUMERIC',
            remarks TEXT NULL,
            record_status VARCHAR(24) NOT NULL DEFAULT 'POSTED',
            data_quality_status VARCHAR(24) NOT NULL DEFAULT 'VALID',
            quality_message TEXT NULL,
            source_type VARCHAR(32) NOT NULL DEFAULT 'SYSTEM_ENTRY',
            source_file VARCHAR(255) NULL,
            source_sheet VARCHAR(255) NULL,
            source_row INT NULL,
            source_batch_id BIGINT NULL,
            import_identity CHAR(64) NULL,
            import_hash CHAR(64) NULL,
            created_by INT NULL,
            created_by_email VARCHAR(190) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(190) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_arm_record_no (record_no),
            KEY idx_arm_period (report_year, report_month, record_status),
            KEY idx_arm_company (company, transacting_location),
            KEY idx_arm_ref (ref_no, ref_code),
            KEY idx_arm_import_identity (import_identity),
            KEY idx_arm_batch (source_batch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_import_batches (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            original_file_name VARCHAR(255) NOT NULL,
            stored_file_path VARCHAR(500) NULL,
            selected_sheet VARCHAR(255) NOT NULL,
            source_year SMALLINT NOT NULL DEFAULT 0,
            status VARCHAR(32) NOT NULL DEFAULT 'PREVIEW',
            source_metrics_json LONGTEXT NULL,
            preview_metrics_json LONGTEXT NULL,
            committed_metrics_json LONGTEXT NULL,
            uploaded_by INT NULL,
            uploaded_by_email VARCHAR(190) NULL,
            committed_by INT NULL,
            committed_by_email VARCHAR(190) NULL,
            committed_at DATETIME NULL,
            rolled_back_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_arm_batch_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_import_rows (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            batch_id BIGINT NOT NULL,
            source_sheet VARCHAR(255) NOT NULL,
            source_row INT NOT NULL,
            payload_json LONGTEXT NOT NULL,
            import_identity CHAR(64) NULL,
            import_hash CHAR(64) NULL,
            import_action VARCHAR(32) NOT NULL,
            existing_record_id BIGINT NULL,
            validation_status VARCHAR(24) NOT NULL,
            validation_message TEXT NULL,
            previous_snapshot_json LONGTEXT NULL,
            imported_record_id BIGINT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_arm_import_rows_batch (batch_id, source_row),
            KEY idx_arm_import_rows_action (batch_id, import_action, validation_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_master_values (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            master_group VARCHAR(64) NOT NULL,
            company VARCHAR(120) NOT NULL DEFAULT '',
            raw_value VARCHAR(255) NOT NULL,
            canonical_value VARCHAR(255) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            source_type VARCHAR(32) NOT NULL DEFAULT 'SYSTEM',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_arm_master (master_group, company, canonical_value),
            KEY idx_arm_master_group (master_group, company, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            record_id BIGINT NULL,
            action VARCHAR(64) NOT NULL,
            details TEXT NULL,
            old_values_json LONGTEXT NULL,
            new_values_json LONGTEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(190) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_arm_logs_record (record_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sqls[] = "CREATE TABLE IF NOT EXISTS audit_adjustment_period_locks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            report_year SMALLINT NOT NULL,
            report_month TINYINT NOT NULL,
            is_locked TINYINT(1) NOT NULL DEFAULT 1,
            locked_by INT NULL,
            locked_by_email VARCHAR(190) NULL,
            locked_at DATETIME NULL,
            unlocked_by INT NULL,
            unlocked_by_email VARCHAR(190) NULL,
            unlocked_at DATETIME NULL,
            UNIQUE KEY uq_arm_lock_period (report_year, report_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        foreach ($sqls as $sql) {
            if (!mysqli_query($conn, $sql)) throw new Exception('Unable to initialize Adjustment Report schema: ' . mysqli_error($conn));
        }
        arm_seed_masters($conn);
        return true;
    }
}
if (!function_exists('arm_seed_masters')) {
    function arm_seed_masters($conn) {
        $fixed = arm_fixed_options();
        foreach ($fixed as $group => $values) {
            foreach ($values as $value) arm_master_upsert($conn, $group, '', $value, $value, 'EXCEL_VALIDATION');
        }
        foreach (arm_ocampos_locations() as $value) arm_master_upsert($conn, 'TRANSACTING_LOCATION', 'OCAMPOS', $value, $value, 'BUSINESS_RULE');
    }
}
if (!function_exists('arm_master_upsert')) {
    function arm_master_upsert($conn, $group, $company, $raw, $canonical, $source = 'SYSTEM') {
        $group = arm_canon($group); $company = arm_canon($company); $raw = arm_normalize_space($raw); $canonical = arm_canon($canonical); $source = arm_canon($source);
        if ($group === '' || $canonical === '') return;
        $stmt = mysqli_prepare($conn, "INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value), is_active=1");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'sssss', $group, $company, $raw, $canonical, $source);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
    }
}
if (!function_exists('arm_master_options')) {
    function arm_master_options($conn, $group, $company = '') {
        $g = arm_q($conn, arm_canon($group));
        $where = "master_group={$g} AND is_active=1";
        if ($company !== '') $where .= ' AND (company=' . arm_q($conn, arm_canon($company)) . " OR company='')";
        $rows = arm_rows($conn, "SELECT DISTINCT canonical_value FROM audit_adjustment_master_values WHERE {$where} ORDER BY canonical_value");
        return array_values(array_filter(array_map(function($r){ return trim((string)$r['canonical_value']); }, $rows)));
    }
}
if (!function_exists('arm_is_period_locked')) {
    function arm_is_period_locked($conn, $year, $month) {
        $year = intval($year); $month = intval($month);
        $rows = arm_rows($conn, "SELECT is_locked FROM audit_adjustment_period_locks WHERE report_year={$year} AND report_month={$month} LIMIT 1");
        return !empty($rows) && intval($rows[0]['is_locked']) === 1;
    }
}
if (!function_exists('arm_set_period_lock')) {
    function arm_set_period_lock($conn, $year, $month, $locked, $userId, $userEmail) {
        $year=intval($year);$month=intval($month);$locked=$locked?1:0;$userId=intval($userId);$email=arm_q($conn,$userEmail);
        if ($year<2000 || $year>2100 || $month<1 || $month>12) throw new Exception('Select a valid year and month.');
        if ($locked) {
            $sql="INSERT INTO audit_adjustment_period_locks (report_year,report_month,is_locked,locked_by,locked_by_email,locked_at) VALUES ({$year},{$month},1,{$userId},{$email},NOW()) ON DUPLICATE KEY UPDATE is_locked=1,locked_by={$userId},locked_by_email={$email},locked_at=NOW(),unlocked_by=NULL,unlocked_by_email=NULL,unlocked_at=NULL";
        } else {
            $sql="INSERT INTO audit_adjustment_period_locks (report_year,report_month,is_locked,unlocked_by,unlocked_by_email,unlocked_at) VALUES ({$year},{$month},0,{$userId},{$email},NOW()) ON DUPLICATE KEY UPDATE is_locked=0,unlocked_by={$userId},unlocked_by_email={$email},unlocked_at=NOW()";
        }
        if (!mysqli_query($conn,$sql)) throw new Exception('Unable to update period lock.');
    }
}
if (!function_exists('arm_next_record_no')) {
    function arm_next_record_no($conn, $prefix = 'ADJ') {
        for ($i=0;$i<10;$i++) {
            $candidate = strtoupper($prefix) . '-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $exists = arm_rows($conn, 'SELECT id FROM audit_adjustment_records WHERE record_no=' . arm_q($conn,$candidate) . ' LIMIT 1');
            if (!$exists) return $candidate;
            usleep(1000);
        }
        return strtoupper($prefix) . '-' . date('YmdHis') . '-' . random_int(1000,9999);
    }
}
if (!function_exists('arm_log')) {
    function arm_log($conn, $recordId, $action, $details, $userId, $userEmail, $old = null, $new = null) {
        $stmt=mysqli_prepare($conn,"INSERT INTO audit_adjustment_logs (record_id,action,details,old_values_json,new_values_json,user_id,user_email) VALUES (?,?,?,?,?,?,?)");
        if(!$stmt)return;
        $oldJson=$old===null?null:json_encode($old,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $newJson=$new===null?null:json_encode($new,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        mysqli_stmt_bind_param($stmt,'issssis',$recordId,$action,$details,$oldJson,$newJson,$userId,$userEmail);
        mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);
    }
}

/* XLSX reader: preserves original cell type/formula instead of blindly casting text. */
if (!function_exists('arm_xlsx_col_index')) {
    function arm_xlsx_col_index($ref) {
        preg_match('/^[A-Z]+/', strtoupper((string)$ref), $m); $letters=$m[0]??''; $n=0;
        for($i=0;$i<strlen($letters);$i++)$n=$n*26+(ord($letters[$i])-64);
        return max(0,$n-1);
    }
}
if (!function_exists('arm_xlsx_text')) {
    function arm_xlsx_text($node) { $parts=[]; foreach(($node->xpath('.//*[local-name()="t"]')?:[]) as $n)$parts[]=(string)$n; return implode('',$parts); }
}
if (!function_exists('arm_xlsx_shared_strings')) {
    function arm_xlsx_shared_strings($zip) {
        $out=[];$text=$zip->getFromName('xl/sharedStrings.xml');if($text===false)return$out;$xml=@simplexml_load_string($text);if(!$xml)return$out;
        foreach(($xml->xpath('//*[local-name()="si"]')?:[]) as $si)$out[]=arm_xlsx_text($si);return$out;
    }
}
if (!function_exists('arm_xlsx_sheet_map')) {
    function arm_xlsx_sheet_map($zip) {
        $wt=$zip->getFromName('xl/workbook.xml');$rt=$zip->getFromName('xl/_rels/workbook.xml.rels');if($wt===false||$rt===false)throw new Exception('Workbook metadata is incomplete.');
        $w=@simplexml_load_string($wt);$r=@simplexml_load_string($rt);if(!$w||!$r)throw new Exception('Unable to read workbook structure.');
        $rel=[];foreach(($r->xpath('//*[local-name()="Relationship"]')?:[]) as $x)$rel[(string)$x['Id']]=(string)$x['Target'];
        $s=[];foreach(($w->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]')?:[]) as $x){$a=$x->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');$id=(string)($a['id']??'');$t=$rel[$id]??'';if($t==='')continue;$t=str_replace('\\','/',$t);$t=preg_replace('#^(?:\.\./)+#','',$t);$path=strpos($t,'xl/')===0?$t:'xl/'.ltrim($t,'/');$name=trim((string)$x['name']);$s[]=['name'=>$name,'normalized'=>arm_canon($name),'state'=>strtolower((string)($x['state']??'visible'))?:'visible','path'=>$path];}return$s;
    }
}
if (!function_exists('arm_xlsx_cell')) {
    function arm_xlsx_cell($cell,$shared) {
        $type=strtolower(trim((string)$cell['t']));$vNodes=$cell->xpath('./*[local-name()="v"]')?:[];$raw=isset($vNodes[0])?(string)$vNodes[0]:'';$fNodes=$cell->xpath('./*[local-name()="f"]')?:[];$formula=isset($fNodes[0])?(string)$fNodes[0]:'';
        if($type==='s')$value=$shared[intval($raw)]??'';elseif($type==='inlinestr'){$is=$cell->xpath('./*[local-name()="is"]')?:[];$value=isset($is[0])?arm_xlsx_text($is[0]):'';}else$value=$raw;
        if($formula!==''){$kind=($type==='e')?'FORMULA_ERROR':(is_numeric($value)?'FORMULA_NUMERIC':'FORMULA_TEXT');}
        elseif(in_array($type,['s','inlinestr','str'],true))$kind='TEXT';elseif($type==='e')$kind='ERROR';elseif($type==='b')$kind='BOOLEAN';else$kind='NUMERIC';
        return ['value'=>$value,'kind'=>$kind,'formula'=>$formula];
    }
}
if (!function_exists('arm_xlsx_read_sheet')) {
    function arm_xlsx_read_sheet($zip,$path,$shared) {
        $text=$zip->getFromName($path);if($text===false)return[];$xml=@simplexml_load_string($text);if(!$xml)return[];$parsed=[];$fallback=0;
        foreach(($xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]')?:[]) as $row){$fallback++;$rowNo=intval((string)$row['r'])?:$fallback;$cells=[];foreach(($row->xpath('./*[local-name()="c"]')?:[]) as $c){$ref=strtoupper(trim((string)$c['r']));if($ref==='')continue;$cells[arm_xlsx_col_index($ref)]=arm_xlsx_cell($c,$shared);}if(!$cells)continue;$has=false;foreach($cells as $c)if(trim((string)$c['value'])!==''||trim((string)$c['formula'])!==''){$has=true;break;}if($has){ksort($cells);$parsed[]=['row_no'=>$rowNo,'cells'=>$cells];}}
        if(!$parsed)return[];
        $required=['POSTED MONTH','ADJUSTMENT CREATED DATE','ADJUSTMENT POSTED DATE','FINDINGS OF','AREA/SECTION','COMPANY','TRANSACTING BRANCH','WAREHOUSE TO ADJUST','REASONS OF ADJUSTMENT','ADJUSTMENT TYPE','REF CODE','REF NO.','NO. OF SKU\'S','ITEM QTY','TOTAL AMOUNT'];
        $best=-1;$headerIndex=0;for($i=0;$i<min(25,count($parsed));$i++){$vals=[];foreach($parsed[$i]['cells'] as $c)$vals[]=arm_header_key($c['value']);$score=0;foreach($required as $h)if(in_array($h,$vals,true))$score++;if($score>$best){$best=$score;$headerIndex=$i;}}
        if($best<10)return[];
        $headers=[];foreach($parsed[$headerIndex]['cells'] as $idx=>$c){$h=arm_header_key($c['value']);if($h!==''&&$h!=='NO')$headers[$idx]=$h;}
        $out=[];for($i=$headerIndex+1;$i<count($parsed);$i++){$data=[];$meta=[];foreach($headers as $idx=>$h){$cell=$parsed[$i]['cells'][$idx]??['value'=>'','kind'=>'BLANK','formula'=>''];$data[$h]=$cell['value'];$meta[$h]=['kind'=>$cell['kind'],'formula'=>$cell['formula']];}$out[]=['row_no'=>$parsed[$i]['row_no'],'data'=>$data,'meta'=>$meta];}return$out;
    }
}

/* V380 import reliability: stream large XLSX worksheets instead of loading whole XML sheets into memory. */
if (!function_exists('arm_import_runtime_guard')) {
    function arm_import_runtime_guard() {
        if (function_exists('set_time_limit')) @set_time_limit(300);
        @ini_set('max_execution_time','300');
        if (function_exists('ignore_user_abort')) @ignore_user_abort(true);
        if (function_exists('gc_enable')) @gc_enable();
    }
}
if (!function_exists('arm_xlsx_zip_uri')) {
    function arm_xlsx_zip_uri($xlsxPath,$innerPath) {
        $real=realpath($xlsxPath); if($real===false)$real=$xlsxPath;
        return 'zip://'.str_replace('\\','/',$real).'#'.ltrim(str_replace('\\','/',$innerPath),'/');
    }
}
if (!function_exists('arm_xlsx_parse_row_fragment')) {
    function arm_xlsx_parse_row_fragment($xml,$shared,$fallback=0) {
        $opts=LIBXML_NONET; if(defined('LIBXML_COMPACT'))$opts|=LIBXML_COMPACT; if(defined('LIBXML_PARSEHUGE'))$opts|=LIBXML_PARSEHUGE;
        $row=@simplexml_load_string($xml,'SimpleXMLElement',$opts); if(!$row)return null;
        $rowNo=intval((string)$row['r'])?:intval($fallback);$cells=[];
        foreach(($row->xpath('./*[local-name()="c"]')?:[]) as $c){$ref=strtoupper(trim((string)$c['r']));if($ref==='')continue;$cells[arm_xlsx_col_index($ref)]=arm_xlsx_cell($c,$shared);}if(!$cells)return null;
        $has=false;foreach($cells as $c){if(trim((string)$c['value'])!==''||trim((string)$c['formula'])!==''){$has=true;break;}}if(!$has)return null;ksort($cells);return ['row_no'=>$rowNo,'cells'=>$cells];
    }
}
if (!function_exists('arm_xlsx_stream_sheet')) {
    function arm_xlsx_stream_sheet($xlsxPath,$innerPath,$shared) {
        if(!class_exists('XMLReader'))throw new Exception('Large Adjustment workbook import requires PHP XMLReader.');
        $required=['POSTED MONTH','ADJUSTMENT CREATED DATE','ADJUSTMENT POSTED DATE','FINDINGS OF','AREA/SECTION','COMPANY','TRANSACTING BRANCH','WAREHOUSE TO ADJUST','REASONS OF ADJUSTMENT','ADJUSTMENT TYPE','REF CODE','REF NO.','NO. OF SKU\'S','ITEM QTY','TOTAL AMOUNT'];
        $opts=LIBXML_NONET; if(defined('LIBXML_COMPACT'))$opts|=LIBXML_COMPACT; if(defined('LIBXML_PARSEHUGE'))$opts|=LIBXML_PARSEHUGE;
        $xr=new XMLReader();if(!$xr->open(arm_xlsx_zip_uri($xlsxPath,$innerPath),null,$opts))throw new Exception('Unable to stream worksheet '.$innerPath.'.');
        $headers=null;$scan=0;$fallback=0;
        try{
            while($xr->read()){
                if($xr->nodeType!==XMLReader::ELEMENT||$xr->localName!=='row')continue;
                $fallback++;$fragment=$xr->readOuterXML();if($fragment==='')continue;$parsed=arm_xlsx_parse_row_fragment($fragment,$shared,$fallback);unset($fragment);if(!$parsed)continue;
                if($headers===null){$scan++;$vals=[];foreach($parsed['cells'] as $c)$vals[]=arm_header_key($c['value']);$score=0;foreach($required as $h)if(in_array($h,$vals,true))$score++;
                    if($score>=10){$headers=[];foreach($parsed['cells'] as $col=>$c){$h=arm_header_key($c['value']);if($h!==''&&$h!=='NO')$headers[$col]=$h;}continue;}
                    if($scan>=25)throw new Exception('Unable to find recognized Adjustment headers in '.$innerPath.'.');continue;
                }
                $data=[];$meta=[];foreach($headers as $col=>$h){$cell=$parsed['cells'][$col]??['value'=>'','kind'=>'BLANK','formula'=>''];$data[$h]=$cell['value'];$meta[$h]=['kind'=>$cell['kind'],'formula'=>$cell['formula']];}
                yield ['row_no'=>$parsed['row_no'],'data'=>$data,'meta'=>$meta];
            }
        } finally {$xr->close();}
        if($headers===null)throw new Exception('Unable to find recognized Adjustment headers in '.$innerPath.'.');
    }
}
if (!function_exists('arm_existing_identity_map')) {
    function arm_existing_identity_map($conn,$years) {
        $years=array_values(array_unique(array_filter(array_map('intval',(array)$years),function($y){return $y>=2000&&$y<=2100;})));$out=[];if(!$years)return$out;
        $res=mysqli_query($conn,"SELECT id,import_identity,import_hash,source_type FROM audit_adjustment_records WHERE report_year IN (".implode(',',$years).") AND import_identity IS NOT NULL AND import_identity<>''");if(!$res)return$out;
        while($r=mysqli_fetch_assoc($res)){if(!isset($out[$r['import_identity']]))$out[$r['import_identity']]=['id'=>intval($r['id']),'hash'=>(string)$r['import_hash'],'source_type'=>(string)$r['source_type']];}mysqli_free_result($res);return$out;
    }
}
if (!function_exists('arm_stage_import_rows')) {
    function arm_stage_import_rows($conn,$batchId,&$buffer) {
        if(!$buffer)return;$vals=[];foreach($buffer as $r){$vals[]='('.intval($batchId).','.arm_q($conn,$r['source_sheet']).','.intval($r['source_row']).','.arm_q($conn,$r['payload_json']).','.arm_q($conn,$r['identity']).','.arm_q($conn,$r['hash']).','.arm_q($conn,$r['action']).','.($r['existing_id']>0?intval($r['existing_id']):'NULL').','.arm_q($conn,$r['validation']).','.arm_q($conn,$r['message']).','.($r['previous']!==null?arm_q($conn,$r['previous']):'NULL').')';}
        $sql="INSERT INTO audit_adjustment_import_rows (batch_id,source_sheet,source_row,payload_json,import_identity,import_hash,import_action,existing_record_id,validation_status,validation_message,previous_snapshot_json) VALUES ".implode(',',$vals);
        if(!mysqli_query($conn,$sql))throw new Exception('Unable to stage Adjustment import rows: '.mysqli_error($conn));$buffer=[];
    }
}
if (!function_exists('arm_metrics_merge_aggregate')) {
    function arm_metrics_merge_aggregate(&$target,$row){foreach(['records','numeric_amount_rows'] as $k)$target[$k]=intval($target[$k]??0)+intval($row[$k]??0);foreach(['positive','negative','net','sku_total','qty_total'] as $k)$target[$k]=(float)($target[$k]??0)+(float)($row[$k]??0);}
}
if (!function_exists('arm_metrics_from_batch_db')) {
    function arm_metrics_from_batch_db($conn,$batchId) {
        $batchId=intval($batchId);$m=arm_metrics_init();$sql="SELECT r.report_year,r.report_month,COUNT(*) records,SUM(CASE WHEN r.total_amount IS NOT NULL THEN 1 ELSE 0 END) numeric_amount_rows,SUM(CASE WHEN r.total_amount>=0 THEN r.total_amount ELSE 0 END) positive,SUM(CASE WHEN r.total_amount<0 THEN r.total_amount ELSE 0 END) negative,SUM(COALESCE(r.total_amount,0)) net,SUM(COALESCE(r.sku_count,0)) sku_total,SUM(COALESCE(r.item_qty,0)) qty_total FROM audit_adjustment_import_rows ir JOIN audit_adjustment_records r ON r.id=COALESCE(ir.imported_record_id,ir.existing_record_id) WHERE ir.batch_id={$batchId} AND ir.import_action IN ('NEW','SOURCE_DUPLICATE','UPDATE','UNCHANGED') AND r.record_status='POSTED' GROUP BY r.report_year,r.report_month";
        foreach(arm_rows($conn,$sql) as $r){$y=intval($r['report_year']);$mo=intval($r['report_month']);arm_metrics_merge_aggregate($m,$r);if(!isset($m['months'][$mo]))$m['months'][$mo]=arm_metrics_bucket();arm_metrics_merge_aggregate($m['months'][$mo],$r);if(!isset($m['years'][$y]))$m['years'][$y]=arm_metrics_bucket();arm_metrics_merge_aggregate($m['years'][$y],$r);if(!isset($m['years'][$y]['months'][$mo]))$m['years'][$y]['months'][$mo]=arm_metrics_bucket();arm_metrics_merge_aggregate($m['years'][$y]['months'][$mo],$r);}return$m;
    }
}
if (!function_exists('arm_available_years')) {
    function arm_available_years($conn) {
        $set = [];
        // V2.463: seek one visible record per year instead of DISTINCT across all rows.
        foreach (arm_years_record_years($conn) as $y) $set[$y]=true;
        // Also read committed reconciliation snapshots. This keeps the year selector honest
        // even after a deployment while an old batch is being rechecked/repaired.
        foreach (arm_perf_rows($conn, "SELECT committed_metrics_json,source_metrics_json FROM audit_adjustment_import_batches WHERE status='COMMITTED' ORDER BY id DESC LIMIT 30") as $b) {
            $j=(string)($b['committed_metrics_json']??''); if($j==='')$j=(string)($b['source_metrics_json']??'');
            $m=json_decode($j,true); if(!is_array($m))continue;
            foreach(array_keys((array)($m['years']??[])) as $yk){$y=intval($yk);if($y>=2000&&$y<=2100)$set[$y]=true;}
        }
        $years=array_keys($set); rsort($years,SORT_NUMERIC);
        return array_map(function($y){return ['report_year'=>intval($y)];},$years);
    }
}
if (!function_exists('arm_refresh_import_masters')) {
    function arm_refresh_import_masters($conn,$batchId) {
        $batchId=intval($batchId);$queries=[
            "INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type) SELECT DISTINCT 'TRANSACTING_LOCATION',COALESCE(company,''),COALESCE(NULLIF(transacting_location_raw,''),transacting_location),transacting_location,'RECORD' FROM audit_adjustment_records WHERE source_batch_id={$batchId} AND transacting_location IS NOT NULL AND transacting_location<>'' ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value),is_active=1",
            "INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type) SELECT DISTINCT 'WAREHOUSE',COALESCE(company,''),COALESCE(NULLIF(warehouse_raw,''),warehouse),warehouse,'RECORD' FROM audit_adjustment_records WHERE source_batch_id={$batchId} AND warehouse IS NOT NULL AND warehouse<>'' ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value),is_active=1"
        ];foreach($queries as $sql){if(!mysqli_query($conn,$sql))error_log('Adjustment Report master refresh error: '.mysqli_error($conn));}
    }
}
if (!function_exists('arm_recover_formula_token')) {
    function arm_recover_formula_token($raw,$formula,$group) {
        $f=arm_canon($formula);$r=arm_canon($raw);if($group==='ADJUSTMENT_TYPE'&&in_array($f,['+FUP','-FUP'],true))return$f;return$r;
    }
}
if (!function_exists('arm_source_year_for_sheet')) {
    function arm_source_year_for_sheet($sheet) {
        $norm=arm_canon($sheet);$profiles=arm_source_profiles();foreach($profiles as $name=>$meta)if(arm_canon($name)===$norm)return intval($meta['year']);if(preg_match('/(20\d{2})/',$norm,$m))return intval($m[1]);return 0;
    }
}
if (!function_exists('arm_payload_from_excel_row')) {
    function arm_payload_from_excel_row($row,$sourceYear=0) {
        $d=$row['data'];$m=$row['meta'];$warnings=[];$errors=[];$quality='VALID';
        $get=function($key)use($d){return trim((string)($d[$key]??''));};$kind=function($key)use($m){return strtoupper((string)($m[$key]['kind']??'BLANK'));};$formula=function($key)use($m){return trim((string)($m[$key]['formula']??''));};
        $createdRaw=$get('ADJUSTMENT CREATED DATE');$postedRaw=$get('ADJUSTMENT POSTED DATE');$created=arm_parse_date($createdRaw,$kind('ADJUSTMENT CREATED DATE'));$posted=arm_parse_date($postedRaw,$kind('ADJUSTMENT POSTED DATE'));
        $monthRaw=$get('POSTED MONTH');$month=arm_month_number($monthRaw);$year=intval($sourceYear);if($year<=0&&$posted)$year=intval(substr($posted,0,4));if($year<=0&&$created)$year=intval(substr($created,0,4));
        if($month===0&&$posted){$month=intval(substr($posted,5,2));$warnings[]='POSTED MONTH is blank/invalid; reporting month was derived from Posted Date.';}
        if($month>0&&$posted&&$month!==intval(substr($posted,5,2)))$warnings[]='POSTED MONTH does not match the calendar month of Posted Date; source reporting month was preserved.';
        if($sourceYear>0&&$posted&&intval(substr($posted,0,4))!==intval($sourceYear))$warnings[]='Posted Date falls outside the source reporting year; source reporting year was preserved.';
        $findRaw=$get('FINDINGS OF');$areaRaw=$get('AREA/SECTION');$companyRaw=$get('COMPANY');$locRaw=$get('TRANSACTING BRANCH');$whRaw=$get('WAREHOUSE TO ADJUST');$reasonRaw=$get('REASONS OF ADJUSTMENT');$typeRaw=$get('ADJUSTMENT TYPE');
        if(strpos($kind('ADJUSTMENT TYPE'),'FORMULA')===0){$recovered=arm_recover_formula_token($typeRaw,$formula('ADJUSTMENT TYPE'),'ADJUSTMENT_TYPE');if($recovered!==arm_canon($typeRaw))$warnings[]='Adjustment Type was recovered from an Excel formula token.';$typeRaw=$recovered;}
        $find=arm_canonical_category('FINDINGS_OF',$findRaw);$area=arm_canonical_category('AREA_SECTION',$areaRaw);$reason=arm_canonical_category('REASON',$reasonRaw);$type=arm_canonical_category('ADJUSTMENT_TYPE',$typeRaw);$loc=arm_canon($locRaw);$wh=arm_canon($whRaw);$company=arm_canonical_company($companyRaw,$loc,$area);$fixed=arm_fixed_options();foreach([['FINDINGS_OF',$findRaw,$find],['AREA_SECTION',$areaRaw,$area],['REASON',$reasonRaw,$reason],['ADJUSTMENT_TYPE',$typeRaw,$type]] as $check){if(trim((string)$check[1])!==''&&!in_array($check[2],$fixed[$check[0]]??[],true))$warnings[]=$check[0].' value is outside the approved Excel dropdown master and was preserved for review.';}if($companyRaw!==''&&!in_array(arm_canon($companyRaw),['SW','OCAMPOS','SW SM'],true))$warnings[]='Company value is outside the approved SW / OCAMPOS source list.';
        if($company!==''&&arm_canon($companyRaw)!==''&&$company!==arm_canon($companyRaw))$warnings[]='Raw Company conflicts with the approved location/company mapping; raw value was preserved and canonical Company was used for analytics.';
        $refCodeRaw=$get('REF CODE');$refNoRaw=$get('REF NO.');$refCode=arm_identifier($refCodeRaw);$refNo=arm_identifier($refNoRaw);
        if(preg_match('/E[+-]?\d+$/i',$refCodeRaw)&&$kind('REF CODE')==='NUMERIC')$warnings[]='REF CODE is stored by Excel as a numeric/scientific value and may have lost identifier precision.';
        $skuRaw=$get("NO. OF SKU'S");$qtyRaw=$get('ITEM QTY');$amtRaw=$get('TOTAL AMOUNT');$skuKind=$kind("NO. OF SKU'S");$qtyKind=$kind('ITEM QTY');$amtKind=$kind('TOTAL AMOUNT');$sku=arm_numeric_value($skuRaw,$skuKind);$qty=arm_numeric_value($qtyRaw,$qtyKind);$amount=arm_numeric_value($amtRaw,$amtKind);
        if($skuRaw!==''&&$sku===null)$warnings[]='SKU count is not a numeric Excel cell and is excluded from SKU totals.';
        if($qtyRaw!==''&&$qty===null)$warnings[]='Item quantity is not a numeric Excel cell and is excluded from quantity totals.';
        if($amtRaw!==''&&$amount===null)$warnings[]='TOTAL AMOUNT is not a numeric Excel cell and is excluded from financial totals until reviewed.';
        $signal=0;foreach([$createdRaw,$postedRaw,$companyRaw,$locRaw,$whRaw,$reasonRaw,$typeRaw,$refCodeRaw,$skuRaw,$qtyRaw,$amtRaw] as $v)if(trim((string)$v)!=='')$signal++;
        $eligible = ($amtRaw!=='' || $refCodeRaw!=='' || ($refNoRaw!=='' && $signal>=4)) && $signal>=3;
        if(!$eligible)return [null,[],['PLACEHOLDER']];
        if($year<2000||$year>2100){$errors[]='Unable to determine reporting year.';}
        if($month===0)$warnings[]='Reporting month is unmapped.';
        if($refNo===''&&$refCode==='')$warnings[]='Both Ref No. and Ref Code are blank.';
        if($warnings)$quality='WARNING';if($errors)$quality='ERROR';
        $payload=[
            'report_year'=>$year,'report_month'=>$month,'adjustment_created_date'=>$created,'adjustment_posted_date'=>$posted,
            'findings_of_raw'=>$findRaw,'findings_of'=>$find,'area_section_raw'=>$areaRaw,'area_section'=>$area,
            'company_raw'=>$companyRaw,'company'=>$company,'transacting_location_raw'=>$locRaw,'transacting_location'=>$loc,
            'warehouse_raw'=>$whRaw,'warehouse'=>$wh,'adjustment_reason_raw'=>$reasonRaw,'adjustment_reason'=>$reason,
            'adjustment_type_raw'=>$typeRaw,'adjustment_type'=>$type,'ref_code_raw'=>$refCodeRaw,'ref_code'=>$refCode,'ref_no_raw'=>$refNoRaw,'ref_no'=>$refNo,
            'sku_count_raw'=>$skuRaw,'sku_count'=>$sku,'sku_count_kind'=>$skuKind,'item_qty_raw'=>$qtyRaw,'item_qty'=>$qty,'item_qty_kind'=>$qtyKind,
            'total_amount_raw'=>$amtRaw,'total_amount'=>$amount,'amount_kind'=>$amtKind,'record_status'=>'POSTED','data_quality_status'=>$quality,
            'quality_message'=>implode(' ',array_merge($errors,$warnings)),'remarks'=>'','source_row'=>intval($row['row_no'])
        ];
        return [$payload,$errors,$warnings];
    }
}
if (!function_exists('arm_import_identity')) {
    function arm_import_identity($p) {
        $parts=[intval($p['report_year']??0),arm_canon($p['ref_no']??''),arm_canon($p['ref_code']??''),arm_canon($p['transacting_location']??''),arm_canon($p['warehouse']??''),arm_canon($p['adjustment_type']??''),trim((string)($p['adjustment_posted_date']??''))];
        if(implode('',array_slice($parts,1))==='')return'';return hash('sha256',implode('|',$parts));
    }
}
if (!function_exists('arm_import_occurrence_identity')) {
    function arm_import_occurrence_identity($baseIdentity,$occurrence) {
        $baseIdentity=trim((string)$baseIdentity);$occurrence=max(1,intval($occurrence));
        if($baseIdentity===''||$occurrence<=1)return$baseIdentity;
        return hash('sha256',$baseIdentity.'|SOURCE_OCCURRENCE|'.$occurrence);
    }
}
if (!function_exists('arm_import_hash')) {
    function arm_import_hash($p) {
        $keys=['report_year','report_month','adjustment_created_date','adjustment_posted_date','findings_of','area_section','company','transacting_location','warehouse','adjustment_reason','adjustment_type','ref_code','ref_no','sku_count_raw','item_qty_raw','total_amount_raw','amount_kind'];$vals=[];foreach($keys as $k)$vals[]=(string)($p[$k]??'');return hash('sha256',implode('|',$vals));
    }
}
if (!function_exists('arm_metrics_init')) {
    function arm_metrics_init(){return ['records'=>0,'numeric_amount_rows'=>0,'positive'=>0.0,'negative'=>0.0,'net'=>0.0,'sku_total'=>0.0,'qty_total'=>0.0,'warnings'=>0,'errors'=>0,'months'=>[],'years'=>[]];}
}
if (!function_exists('arm_metrics_bucket')) {
    function arm_metrics_bucket(){return ['records'=>0,'numeric_amount_rows'=>0,'positive'=>0.0,'negative'=>0.0,'net'=>0.0,'sku_total'=>0.0,'qty_total'=>0.0,'warnings'=>0,'errors'=>0,'months'=>[]];}
}
if (!function_exists('arm_metrics_apply_value')) {
    function arm_metrics_apply_value(&$b,$p){$b['records']++;if($p['total_amount']!==null){$a=(float)$p['total_amount'];$b['numeric_amount_rows']++;if($a>=0)$b['positive']+=$a;else$b['negative']+=$a;$b['net']+=$a;}if($p['sku_count']!==null)$b['sku_total']+=(float)$p['sku_count'];if($p['item_qty']!==null)$b['qty_total']+=(float)$p['item_qty'];$q=strtoupper((string)($p['data_quality_status']??'VALID'));if($q==='ERROR')$b['errors']++;elseif($q!=='VALID')$b['warnings']++;}
}
if (!function_exists('arm_metrics_add')) {
    function arm_metrics_add(&$m,$p){arm_metrics_apply_value($m,$p);$month=intval($p['report_month']??0);$year=intval($p['report_year']??0);
        if(!isset($m['months'][$month]))$m['months'][$month]=arm_metrics_bucket();arm_metrics_apply_value($m['months'][$month],$p);
        if(!isset($m['years'][$year]))$m['years'][$year]=arm_metrics_bucket();arm_metrics_apply_value($m['years'][$year],$p);if(!isset($m['years'][$year]['months'][$month]))$m['years'][$year]['months'][$month]=arm_metrics_bucket();arm_metrics_apply_value($m['years'][$year]['months'][$month],$p);
    }
}
if (!function_exists('arm_metrics_compare_bucket')) {
    function arm_metrics_compare_bucket($a,$b){foreach(['records','numeric_amount_rows'] as $k)if(intval($a[$k]??0)!==intval($b[$k]??0))return false;foreach(['positive','negative','net','sku_total','qty_total'] as $k)if(abs((float)($a[$k]??0)-(float)($b[$k]??0))>0.005)return false;return true;}
}
if (!function_exists('arm_metrics_equal')) {
    function arm_metrics_equal($a,$b){if(!arm_metrics_compare_bucket($a,$b))return false;$years=array_values(array_unique(array_merge(array_map('intval',array_keys((array)($a['years']??[]))),array_map('intval',array_keys((array)($b['years']??[]))))));foreach($years as $y){$ay=$a['years'][$y]??[];$by=$b['years'][$y]??[];if(!arm_metrics_compare_bucket($ay,$by))return false;$months=array_values(array_unique(array_merge(array_map('intval',array_keys((array)($ay['months']??[]))),array_map('intval',array_keys((array)($by['months']??[]))))));foreach($months as $m)if(!arm_metrics_compare_bucket($ay['months'][$m]??[],$by['months'][$m]??[]))return false;}return true;}
}
if (!function_exists('arm_import_expected_years')) {
    function arm_import_expected_years() { return [2024,2025,2026]; }
}
if (!function_exists('arm_missing_reporting_years')) {
    function arm_missing_reporting_years($conn,$expected=null) {
        if($expected===null)$expected=arm_import_expected_years();$have=[];
        foreach(arm_rows($conn,"SELECT DISTINCT r.report_year FROM audit_adjustment_records r WHERE r.record_status='POSTED' AND r.report_year BETWEEN 2000 AND 2100 AND " . arm_perf_visibility_sql()) as $r){$have[intval($r['report_year'])]=true;}
        $missing=[];foreach((array)$expected as $y){$y=intval($y);if($y>=2000&&!isset($have[$y]))$missing[]=$y;}sort($missing);return$missing;
    }
}
if (!function_exists('arm_latest_stored_workbook')) {
    function arm_latest_stored_workbook($conn) {
        $rows=arm_rows($conn,"SELECT id,original_file_name,stored_file_path,created_at,status FROM audit_adjustment_import_batches WHERE stored_file_path IS NOT NULL AND stored_file_path<>'' ORDER BY id DESC LIMIT 20");
        foreach($rows as $r){$rel=ltrim((string)($r['stored_file_path']??''),'/');$local=realpath(__DIR__.'/../'.$rel);if($local&&is_file($local)){$r['local_path']=$local;return$r;}}
        return null;
    }
}
if (!function_exists('arm_workbook_official_sources')) {
    function arm_workbook_official_sources($local) {
        if(!class_exists('ZipArchive'))return[];$zip=new ZipArchive();if($zip->open($local)!==true)return[];try{$map=arm_xlsx_sheet_map($zip);return arm_auto_source_sheets($map);}finally{$zip->close();}
    }
}
if (!function_exists('arm_save_import_upload')) {
    function arm_save_import_upload($field='import_file') {
        if(empty($_FILES[$field])||empty($_FILES[$field]['name']))throw new Exception('Select the Adjustment Report XLSX file.');$f=$_FILES[$field];$info=ordesk_validate_uploaded_file($f['tmp_name'],$f['name'],$f['size'],$f['error'],'Adjustment Report Excel file');if(!$info||strtolower($info['extension'])!=='xlsx')throw new Exception('Only XLSX files are supported.');
        $dir=__DIR__.'/../uploads/audit_adjustment_imports';ordesk_ensure_upload_dir($dir);$safe='ADJUSTMENT-'.date('YmdHis').'-'.bin2hex(random_bytes(4)).'.xlsx';$target=$dir.'/'.$safe;if(!move_uploaded_file($f['tmp_name'],$target))throw new Exception('Unable to save the Excel file.');return[$info['original_name'],'uploads/audit_adjustment_imports/'.$safe,$target];
    }
}
if (!function_exists('arm_create_import_batch')) {
    function arm_create_import_batch($conn,$original,$stored,$local,$sheetName,$userId,$userEmail,$targetYears=[]) {
        arm_import_runtime_guard();
        if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))throw new Exception('Excel import needs PHP ZipArchive and SimpleXML.');
        if(!class_exists('XMLReader'))throw new Exception('Large Adjustment workbook import needs PHP XMLReader.');
        $zip=new ZipArchive();if($zip->open($local)!==true)throw new Exception('Unable to open the workbook.');$shared=arm_xlsx_shared_strings($zip);$map=arm_xlsx_sheet_map($zip);$selectedSheets=arm_auto_source_sheets($map);$zip->close();
        $targetYears=array_values(array_unique(array_filter(array_map('intval',(array)$targetYears),function($y){return $y>=2000&&$y<=2100;})));
        if($targetYears){$selectedSheets=array_values(array_filter($selectedSheets,function($sheet)use($targetYears){return in_array(intval($sheet['source_year']??0),$targetYears,true);}));}
        if(!$selectedSheets)throw new Exception($targetYears?'The stored workbook does not contain the requested missing reporting years.':'No official Adjustment Monitoring sheets were detected in this workbook.');
        $selectedNames=array_map(function($x){return $x['name'];},$selectedSheets);$years=array_values(array_unique(array_map(function($x){return intval($x['source_year']);},$selectedSheets)));$batchLabel='AUTO: '.implode(' + ',$selectedNames);$batchYear=count($years)===1?$years[0]:0;
        $stmt=mysqli_prepare($conn,"INSERT INTO audit_adjustment_import_batches (original_file_name,stored_file_path,selected_sheet,source_year,status,uploaded_by,uploaded_by_email) VALUES (?,?,?,?, 'PROCESSING',?,?)");if(!$stmt)throw new Exception('Unable to create import batch: '.mysqli_error($conn));
        mysqli_stmt_bind_param($stmt,'sssiis',$original,$stored,$batchLabel,$batchYear,$userId,$userEmail);if(!mysqli_stmt_execute($stmt)){mysqli_stmt_close($stmt);throw new Exception('Unable to create import batch.');}$batchId=intval(mysqli_insert_id($conn));mysqli_stmt_close($stmt);
        $sourceMetrics=arm_metrics_init();$previewMetrics=arm_metrics_init();$seen=[];$placeholders=0;$sheetStats=[];$stage=[];$existingMap=arm_existing_identity_map($conn,$years);
        try{
            foreach($selectedSheets as $selected){arm_import_runtime_guard();$year=intval($selected['source_year']);$sheetRecords=0;$sheetPlaceholders=0;
                foreach(arm_xlsx_stream_sheet($local,$selected['path'],$shared) as $r){[$payload,$errors,$warnings]=arm_payload_from_excel_row($r,$year);if($payload===null){$placeholders++;$sheetPlaceholders++;continue;}$sheetRecords++;arm_metrics_add($sourceMetrics,$payload);$baseIdentity=arm_import_identity($payload);$hash=arm_import_hash($payload);$identity=$baseIdentity;$action='NEW';$existingId=0;$previous=null;$validation=$errors?'ERROR':($warnings?'WARNING':'VALID');$message=implode(' ',array_merge($errors,$warnings));$sourceDuplicate=false;
                    if($baseIdentity!==''){
                        if(!isset($seen[$baseIdentity]))$seen[$baseIdentity]=['count'=>0,'first_hash'=>$hash];
                        $seen[$baseIdentity]['count']++;
                        $occurrence=intval($seen[$baseIdentity]['count']);
                        if($occurrence>1){
                            if(($seen[$baseIdentity]['first_hash']??'')===$hash){$sourceDuplicate=true;$identity=arm_import_occurrence_identity($baseIdentity,$occurrence);$action='SOURCE_DUPLICATE';$validation=$errors?'ERROR':'WARNING';$duplicateNote='Exact duplicate row exists in the official Excel source and is preserved as a separate transaction so ORDESK matches the workbook totals.';$message=trim($message.' '.$duplicateNote);if(!$errors){$payload['data_quality_status']='WARNING';$payload['quality_message']=trim((string)($payload['quality_message']??'').' '.$duplicateNote);}}
                            else{$action='DUPLICATE';$validation='WARNING';$message=trim($message.' Conflicting rows share the same business identity inside the workbook. Review before import.');}
                        }
                    }
                    $systemConflict=($baseIdentity!==''&&isset($existingMap[$baseIdentity])&&($existingMap[$baseIdentity]['source_type']??'')!=='EXCEL_IMPORT');
                    if($systemConflict){$e=$existingMap[$baseIdentity];$existingId=intval($e['id']);$action='POSSIBLE_DUPLICATE';$validation='WARNING';$message=trim($message.' Matching system-entered record exists; import will not overwrite it.');}
                    elseif($identity!==''&&isset($existingMap[$identity])){$e=$existingMap[$identity];$existingId=intval($e['id']);if(($e['source_type']??'')!=='EXCEL_IMPORT'){$action='POSSIBLE_DUPLICATE';$validation='WARNING';$message=trim($message.' Matching system-entered record exists; import will not overwrite it.');}elseif(($e['hash']??'')===$hash){$action='UNCHANGED';}else{$action='UPDATE';$snap=arm_rows($conn,"SELECT * FROM audit_adjustment_records WHERE id={$existingId} LIMIT 1");$previous=$snap?json_encode($snap[0],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;}}
                    if($validation!=='ERROR'&&$action!=='POSSIBLE_DUPLICATE'&&$action!=='DUPLICATE')arm_metrics_add($previewMetrics,$payload);
                    $payloadJson=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if($payloadJson===false)throw new Exception('Unable to encode import row '.$r['row_no'].' from '.$selected['name'].'.');
                    $stage[]=['source_sheet'=>$selected['name'],'source_row'=>intval($r['row_no']),'payload_json'=>$payloadJson,'identity'=>$identity,'hash'=>$hash,'action'=>$action,'existing_id'=>$existingId,'validation'=>$validation,'message'=>$message,'previous'=>$previous];
                    if(count($stage)>=100)arm_stage_import_rows($conn,$batchId,$stage);if(($sheetRecords%1000)===0){arm_import_runtime_guard();if(function_exists('gc_collect_cycles'))@gc_collect_cycles();}
                }
                arm_stage_import_rows($conn,$batchId,$stage);$sheetStats[$selected['name']]=['year'=>$year,'records'=>$sheetRecords,'placeholders'=>$sheetPlaceholders];if($sheetRecords<1)throw new Exception('Zero Adjustment transactions were parsed from '.$selected['name'].'.');
            }
            if(intval($sourceMetrics['records']??0)<1)throw new Exception('The workbook was recognized, but zero Adjustment transactions were parsed.');
            $sourceMetrics['placeholders']=$placeholders;$previewMetrics['placeholders']=$placeholders;$sourceMetrics['sheets']=$sheetStats;$previewMetrics['sheets']=$sheetStats;
            $sourceJson=arm_q($conn,json_encode($sourceMetrics,JSON_UNESCAPED_SLASHES));$previewJson=arm_q($conn,json_encode($previewMetrics,JSON_UNESCAPED_SLASHES));if(!mysqli_query($conn,"UPDATE audit_adjustment_import_batches SET status='PREVIEW',source_metrics_json={$sourceJson},preview_metrics_json={$previewJson} WHERE id={$batchId}"))throw new Exception('Unable to finalize import preview: '.mysqli_error($conn));return$batchId;
        }catch(Throwable $e){mysqli_query($conn,"DELETE FROM audit_adjustment_import_rows WHERE batch_id={$batchId}");mysqli_query($conn,"DELETE FROM audit_adjustment_import_batches WHERE id={$batchId}");error_log('Adjustment workbook preview failed: '.$e->getMessage());throw$e;}
    }
}
if (!function_exists('arm_insert_record')) {
    function arm_insert_record($conn,$p,$sourceType,$userId,$userEmail,$extra=[]) {
        $recordNo=$extra['record_no']??arm_next_record_no($conn,$sourceType==='EXCEL_IMPORT'?'ADJ-IMP':'ADJ');$p['record_status']=$p['record_status']??'POSTED';$p['data_quality_status']=$p['data_quality_status']??'VALID';
        $cols=['record_no','report_year','report_month','adjustment_created_date','adjustment_posted_date','findings_of_raw','findings_of','area_section_raw','area_section','company_raw','company','transacting_location_raw','transacting_location','warehouse_raw','warehouse','adjustment_reason_raw','adjustment_reason','adjustment_type_raw','adjustment_type','ref_code_raw','ref_code','ref_no_raw','ref_no','sku_count_raw','sku_count','sku_count_kind','item_qty_raw','item_qty','item_qty_kind','total_amount_raw','total_amount','amount_kind','remarks','record_status','data_quality_status','quality_message','source_type','source_file','source_sheet','source_row','source_batch_id','import_identity','import_hash','created_by','created_by_email','updated_by','updated_by_email'];
        $v=array_merge($p,['record_no'=>$recordNo,'source_type'=>$sourceType,'source_file'=>$extra['source_file']??null,'source_sheet'=>$extra['source_sheet']??null,'source_row'=>$extra['source_row']??null,'source_batch_id'=>$extra['source_batch_id']??null,'import_identity'=>$extra['import_identity']??null,'import_hash'=>$extra['import_hash']??null,'created_by'=>$userId,'created_by_email'=>$userEmail,'updated_by'=>$userId,'updated_by_email'=>$userEmail]);
        $values=[];foreach($cols as $c){$val=$v[$c]??null;if($val===null)$values[]='NULL';elseif(in_array($c,['report_year','report_month','source_row','source_batch_id','created_by','updated_by'],true))$values[]=intval($val);elseif(in_array($c,['sku_count','item_qty','total_amount'],true))$values[]=is_numeric($val)?sprintf('%.6F',(float)$val):'NULL';else$values[]=arm_q($conn,$val);} $sql='INSERT INTO audit_adjustment_records (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',$values).')';if(!mysqli_query($conn,$sql))throw new Exception('Unable to save Adjustment record: '.mysqli_error($conn));$id=intval(mysqli_insert_id($conn));
        if(empty($extra['skip_master'])){if(($p['transacting_location']??'')!=='')arm_master_upsert($conn,'TRANSACTING_LOCATION',$p['company']??'',$p['transacting_location_raw']??$p['transacting_location'],$p['transacting_location'],'RECORD');if(($p['warehouse']??'')!=='')arm_master_upsert($conn,'WAREHOUSE',$p['company']??'',$p['warehouse_raw']??$p['warehouse'],$p['warehouse'],'RECORD');}return[$id,$recordNo];
    }
}
if (!function_exists('arm_update_system_record')) {
    function arm_update_system_record($conn,$id,$p,$userId,$userEmail,$identity='',$hash='') {
        $id=intval($id);$sets=[];$fields=['report_year','report_month','adjustment_created_date','adjustment_posted_date','findings_of_raw','findings_of','area_section_raw','area_section','company_raw','company','transacting_location_raw','transacting_location','warehouse_raw','warehouse','adjustment_reason_raw','adjustment_reason','adjustment_type_raw','adjustment_type','ref_code_raw','ref_code','ref_no_raw','ref_no','sku_count_raw','sku_count','sku_count_kind','item_qty_raw','item_qty','item_qty_kind','total_amount_raw','total_amount','amount_kind','remarks','record_status','data_quality_status','quality_message'];
        foreach($fields as $f){$val=$p[$f]??null;if($val===null)$sets[]="`{$f}`=NULL";elseif(in_array($f,['report_year','report_month'],true))$sets[]="`{$f}`=".intval($val);elseif(in_array($f,['sku_count','item_qty','total_amount'],true))$sets[]="`{$f}`=".(is_numeric($val)?sprintf('%.6F',(float)$val):'NULL');else$sets[]="`{$f}`=".arm_q($conn,$val);} $sets[]='import_identity='.($identity!==''?arm_q($conn,$identity):'NULL');$sets[]='import_hash='.($hash!==''?arm_q($conn,$hash):'NULL');$sets[]='updated_by='.intval($userId);$sets[]='updated_by_email='.arm_q($conn,$userEmail);$sets[]='updated_at=NOW()';if(!mysqli_query($conn,'UPDATE audit_adjustment_records SET '.implode(',',$sets).' WHERE id='.$id.' LIMIT 1'))throw new Exception('Unable to update Adjustment record.');
        if(($p['transacting_location']??'')!=='')arm_master_upsert($conn,'TRANSACTING_LOCATION',$p['company']??'',$p['transacting_location_raw']??$p['transacting_location'],$p['transacting_location'],'RECORD');if(($p['warehouse']??'')!=='')arm_master_upsert($conn,'WAREHOUSE',$p['company']??'',$p['warehouse_raw']??$p['warehouse'],$p['warehouse'],'RECORD');return$id;
    }
}

if (!function_exists('arm_update_import_record')) {
    function arm_update_import_record($conn,$id,$p,$batchId,$sourceFile,$sourceSheet,$sourceRow,$identity,$hash,$userId,$userEmail) {
        $id=intval($id);$sets=[];$fields=['report_year','report_month','adjustment_created_date','adjustment_posted_date','findings_of_raw','findings_of','area_section_raw','area_section','company_raw','company','transacting_location_raw','transacting_location','warehouse_raw','warehouse','adjustment_reason_raw','adjustment_reason','adjustment_type_raw','adjustment_type','ref_code_raw','ref_code','ref_no_raw','ref_no','sku_count_raw','sku_count','sku_count_kind','item_qty_raw','item_qty','item_qty_kind','total_amount_raw','total_amount','amount_kind','record_status','data_quality_status','quality_message'];foreach($fields as $f){$val=$p[$f]??null;if($val===null)$sets[]="`{$f}`=NULL";elseif(in_array($f,['report_year','report_month'],true))$sets[]="`{$f}`=".intval($val);elseif(in_array($f,['sku_count','item_qty','total_amount'],true))$sets[]="`{$f}`=".(is_numeric($val)?sprintf('%.6F',(float)$val):'NULL');else$sets[]="`{$f}`=".arm_q($conn,$val);} $sets[]='source_batch_id='.intval($batchId);$sets[]='source_file='.arm_q($conn,$sourceFile);$sets[]='source_sheet='.arm_q($conn,$sourceSheet);$sets[]='source_row='.intval($sourceRow);$sets[]='import_identity='.arm_q($conn,$identity);$sets[]='import_hash='.arm_q($conn,$hash);$sets[]='updated_by='.intval($userId);$sets[]='updated_by_email='.arm_q($conn,$userEmail);$sets[]='updated_at=NOW()';if(!mysqli_query($conn,'UPDATE audit_adjustment_records SET '.implode(',',$sets).' WHERE id='.$id.' LIMIT 1'))throw new Exception('Unable to update imported Adjustment record.');
    }
}
if (!function_exists('arm_commit_import_batch')) {
    function arm_commit_import_batch($conn,$batchId,$userId,$userEmail) {
        arm_import_runtime_guard();$batchId=intval($batchId);$b=arm_rows($conn,"SELECT * FROM audit_adjustment_import_batches WHERE id={$batchId} LIMIT 1");if(!$b)throw new Exception('Import batch not found.');$batch=$b[0];if(($batch['status']??'')==='COMMITTED')throw new Exception('This import batch is already committed.');if(($batch['status']??'')!=='PREVIEW')throw new Exception('This import batch is not ready for commit.');
        $sourceMetrics=json_decode((string)$batch['source_metrics_json'],true)?:arm_metrics_init();$previewMetrics=json_decode((string)$batch['preview_metrics_json'],true)?:arm_metrics_init();$blocking=arm_rows($conn,"SELECT COUNT(*) c FROM audit_adjustment_import_rows WHERE batch_id={$batchId} AND (validation_status='ERROR' OR import_action IN ('DUPLICATE','POSSIBLE_DUPLICATE'))");if(intval($blocking[0]['c']??0)>0)throw new Exception('Resolve blocking import errors/duplicates before commit.');if(!arm_metrics_equal($sourceMetrics,$previewMetrics))throw new Exception('Source vs ORDESK preview reconciliation failed. Review the month/year differences before commit.');
        mysqli_begin_transaction($conn);try{$stats=['new'=>0,'updated'=>0,'unchanged'=>0];$last=0;
            while(true){arm_import_runtime_guard();$rows=arm_rows($conn,"SELECT * FROM audit_adjustment_import_rows WHERE batch_id={$batchId} AND id>{$last} ORDER BY id LIMIT 300");if(!$rows)break;foreach($rows as $r){$last=max($last,intval($r['id']));$action=$r['import_action'];if($action==='UNCHANGED'){$stats['unchanged']++;continue;}if(!in_array($action,['NEW','SOURCE_DUPLICATE','UPDATE'],true))continue;$p=json_decode((string)$r['payload_json'],true);if(!is_array($p))throw new Exception('Invalid import payload.');$year=intval($p['report_year']??0);$month=intval($p['report_month']??0);
                    if(in_array($action,['NEW','SOURCE_DUPLICATE'],true)){$recordNo='ADJ-IMP-'.$batchId.'-'.strtoupper(substr(sha1((string)$r['source_sheet']),0,5)).'-'.intval($r['source_row']);[$id]=arm_insert_record($conn,$p,'EXCEL_IMPORT',$userId,$userEmail,['record_no'=>$recordNo,'source_file'=>$batch['original_file_name'],'source_sheet'=>$r['source_sheet'],'source_row'=>$r['source_row'],'source_batch_id'=>$batchId,'import_identity'=>$r['import_identity'],'import_hash'=>$r['import_hash'],'skip_master'=>true]);$stats['new']++;}
                    else{$id=intval($r['existing_record_id']);arm_update_import_record($conn,$id,$p,$batchId,$batch['original_file_name'],$r['source_sheet'],$r['source_row'],$r['import_identity'],$r['import_hash'],$userId,$userEmail);$stats['updated']++;}
                }if(function_exists('gc_collect_cycles'))@gc_collect_cycles();}
            if(!mysqli_query($conn,"UPDATE audit_adjustment_import_rows ir JOIN audit_adjustment_records r ON r.source_batch_id={$batchId} AND r.import_identity=ir.import_identity SET ir.imported_record_id=r.id,ir.validation_status='IMPORTED' WHERE ir.batch_id={$batchId} AND ir.import_action IN ('NEW','SOURCE_DUPLICATE')"))throw new Exception('Unable to link imported records: '.mysqli_error($conn));
            if(!mysqli_query($conn,"UPDATE audit_adjustment_import_rows SET imported_record_id=existing_record_id,validation_status='IMPORTED' WHERE batch_id={$batchId} AND import_action='UPDATE'"))throw new Exception('Unable to finalize updated import rows: '.mysqli_error($conn));
            arm_refresh_import_masters($conn,$batchId);$actual=arm_metrics_from_batch_db($conn,$batchId);if(!arm_metrics_equal($previewMetrics,$actual))throw new Exception('Post-import database reconciliation failed at year/month level. No changes were committed.');$expectedYears=array_map('intval',array_keys((array)($sourceMetrics['years']??[])));foreach($expectedYears as $ey){if($ey>=2000&&intval($actual['years'][$ey]['records']??0)<1)throw new Exception('Imported workbook is missing committed records for '.$ey.'. No changes were committed.');}$j=arm_q($conn,json_encode($actual,JSON_UNESCAPED_SLASHES));$email=arm_q($conn,$userEmail);if(!mysqli_query($conn,"UPDATE audit_adjustment_import_batches SET status='COMMITTED',committed_metrics_json={$j},committed_by=".intval($userId).",committed_by_email={$email},committed_at=NOW() WHERE id={$batchId}"))throw new Exception('Unable to finalize import batch.');mysqli_commit($conn);return$stats;
        }catch(Throwable $e){mysqli_rollback($conn);error_log('Adjustment import commit failed: '.$e->getMessage());throw$e;}
    }
}
if (!function_exists('arm_rollback_import_batch')) {
    function arm_rollback_import_batch($conn,$batchId,$userId,$userEmail) {
        $batchId=intval($batchId);$b=arm_rows($conn,"SELECT * FROM audit_adjustment_import_batches WHERE id={$batchId} LIMIT 1");if(!$b||($b[0]['status']??'')!=='COMMITTED')throw new Exception('Only committed batches can be rolled back.');mysqli_begin_transaction($conn);try{$rows=arm_rows($conn,"SELECT * FROM audit_adjustment_import_rows WHERE batch_id={$batchId} ORDER BY id DESC");$removed=0;$restored=0;foreach($rows as $r){$id=intval($r['imported_record_id']);if($id<=0)continue;if(in_array($r['import_action'],['NEW','SOURCE_DUPLICATE'],true)){mysqli_query($conn,"DELETE FROM audit_adjustment_records WHERE id={$id} AND source_batch_id={$batchId} LIMIT 1");$removed+=mysqli_affected_rows($conn);}elseif($r['import_action']==='UPDATE'&&!empty($r['previous_snapshot_json'])){$old=json_decode((string)$r['previous_snapshot_json'],true);if(is_array($old)){// restore relevant columns only
                        $p=$old;arm_update_import_record($conn,$id,$p,intval($old['source_batch_id']??0),$old['source_file']??'',$old['source_sheet']??'',intval($old['source_row']??0),$old['import_identity']??'',$old['import_hash']??'',intval($old['updated_by']??$userId),$old['updated_by_email']??$userEmail);$restored++;}}
            }$email=arm_q($conn,$userEmail);mysqli_query($conn,"UPDATE audit_adjustment_import_batches SET status='ROLLED_BACK',rolled_back_at=NOW() WHERE id={$batchId}");mysqli_commit($conn);return['removed'=>$removed,'restored'=>$restored];}catch(Throwable$e){mysqli_rollback($conn);throw$e;}
    }
}
if (!function_exists('arm_excel_import_summary')) {
    function arm_excel_import_summary($conn) {
        $r=arm_rows($conn,"SELECT COUNT(*) records, GROUP_CONCAT(DISTINCT report_year ORDER BY report_year DESC SEPARATOR ', ') years FROM audit_adjustment_records WHERE source_type='EXCEL_IMPORT'");
        $b=arm_rows($conn,"SELECT COUNT(*) batches FROM audit_adjustment_import_batches");
        return ['records'=>intval($r[0]['records']??0),'batches'=>intval($b[0]['batches']??0),'years_label'=>trim((string)($r[0]['years']??''))?:'None'];
    }
}
if (!function_exists('arm_reset_excel_import_data')) {
    function arm_reset_excel_import_data($conn,$userId,$userEmail) {
        // V384: clean-slate reset for Excel imports only. System/Bulk entries remain untouched.
        $summary=arm_excel_import_summary($conn);$files=[];
        foreach(arm_rows($conn,"SELECT stored_file_path FROM audit_adjustment_import_batches WHERE stored_file_path IS NOT NULL AND stored_file_path<>''") as $r){$p=trim((string)$r['stored_file_path']);if($p!=='')$files[$p]=true;}
        mysqli_begin_transaction($conn);
        try{
            // Remove record-level logs for records that are about to disappear, then imported records.
            if(!mysqli_query($conn,"DELETE l FROM audit_adjustment_logs l JOIN audit_adjustment_records r ON r.id=l.record_id WHERE r.source_type='EXCEL_IMPORT'"))throw new Exception('Unable to clear imported Adjustment history: '.mysqli_error($conn));
            if(!mysqli_query($conn,"DELETE FROM audit_adjustment_records WHERE source_type='EXCEL_IMPORT'"))throw new Exception('Unable to clear imported Adjustment records: '.mysqli_error($conn));
            $removedRecords=mysqli_affected_rows($conn);
            if(!mysqli_query($conn,"DELETE FROM audit_adjustment_import_rows"))throw new Exception('Unable to clear Adjustment import staging rows: '.mysqli_error($conn));
            if(!mysqli_query($conn,"DELETE FROM audit_adjustment_import_batches"))throw new Exception('Unable to clear Adjustment import batches: '.mysqli_error($conn));
            $removedBatches=intval($summary['batches']??0);
            // Retire any old period locks because Period Control was removed from the Audit workflow in V384.
            mysqli_query($conn,"DELETE FROM audit_adjustment_period_locks");
            // Rebuild dynamic record-derived masters from any remaining System/Bulk entries only.
            mysqli_query($conn,"DELETE FROM audit_adjustment_master_values WHERE source_type='RECORD' AND master_group IN ('TRANSACTING_LOCATION','WAREHOUSE')");
            mysqli_query($conn,"INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type) SELECT DISTINCT 'TRANSACTING_LOCATION',COALESCE(company,''),COALESCE(NULLIF(transacting_location_raw,''),transacting_location),transacting_location,'RECORD' FROM audit_adjustment_records WHERE transacting_location IS NOT NULL AND transacting_location<>'' ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value),is_active=1");
            mysqli_query($conn,"INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type) SELECT DISTINCT 'WAREHOUSE',COALESCE(company,''),COALESCE(NULLIF(warehouse_raw,''),warehouse),warehouse,'RECORD' FROM audit_adjustment_records WHERE warehouse IS NOT NULL AND warehouse<>'' ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value),is_active=1");
            $details='Excel import reset: '.number_format($removedRecords).' imported records and '.number_format($removedBatches).' batches removed. System/Bulk entries retained.';
            $stmt=mysqli_prepare($conn,"INSERT INTO audit_adjustment_logs (record_id,action,details,user_id,user_email) VALUES (NULL,'IMPORT_DATA_RESET',?,?,?)");
            if($stmt){mysqli_stmt_bind_param($stmt,'sis',$details,$userId,$userEmail);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);}
            mysqli_commit($conn);
        }catch(Throwable $e){mysqli_rollback($conn);throw$e;}
        // Stored XLSX files are cleanup-only; database reset remains successful even if a file cannot be removed.
        foreach(array_keys($files) as $rel){$candidate=__DIR__.'/../'.ltrim(str_replace('\\','/',$rel),'/');$real=realpath($candidate);$base=realpath(__DIR__.'/../uploads/audit_adjustment_imports');if($real&&$base&&strpos(str_replace('\\','/',$real),str_replace('\\','/',$base).'/')===0&&is_file($real))@unlink($real);}
        return ['records_removed'=>$removedRecords,'batches_removed'=>$removedBatches];
    }
}
if (!function_exists('arm_metrics_from_db')) {
    function arm_metrics_from_db($conn,$where='1=1') {
        $r=arm_rows($conn,"SELECT COUNT(*) records, SUM(CASE WHEN total_amount IS NOT NULL THEN 1 ELSE 0 END) numeric_amount_rows, COALESCE(SUM(CASE WHEN total_amount>=0 THEN total_amount ELSE 0 END),0) positive, COALESCE(SUM(CASE WHEN total_amount<0 THEN total_amount ELSE 0 END),0) negative, COALESCE(SUM(total_amount),0) net, COALESCE(SUM(sku_count),0) sku_total, COALESCE(SUM(item_qty),0) qty_total, SUM(data_quality_status<>'VALID') warnings, SUM(data_quality_status='ERROR') errors FROM audit_adjustment_records r WHERE {$where}");return$r[0]??arm_metrics_init();
    }
}
if (!function_exists('arm_record_from_form')) {
    function arm_record_from_form($input,$strict=true) {
        $posted=arm_parse_date($input['adjustment_posted_date']??'','TEXT');$created=arm_parse_date($input['adjustment_created_date']??'','TEXT');if(!$created)$created=$posted;$year=$posted?intval(substr($posted,0,4)):intval($input['report_year']??0);$month=$posted?intval(substr($posted,5,2)):intval($input['report_month']??0);
        $findRaw=trim((string)($input['findings_of']??''));$areaRaw=trim((string)($input['area_section']??''));$companyRaw=trim((string)($input['company']??''));$locRaw=trim((string)($input['transacting_location']??''));$whRaw=trim((string)($input['warehouse']??''));$reasonRaw=trim((string)($input['adjustment_reason']??''));$typeRaw=trim((string)($input['adjustment_type']??''));$company=arm_canonical_company($companyRaw,$locRaw,$areaRaw);
        $errors=[];if($strict&&$companyRaw!==''&&$company!==arm_canon($companyRaw))$errors[]='Selected Company conflicts with the approved location/area mapping (OFJI belongs to OCAMPOS).';if($strict){foreach(['adjustment_posted_date'=>'Posted Date','company'=>'Company','transacting_location'=>'Transacting Branch / Location','warehouse'=>'Warehouse To Adjust','findings_of'=>'Findings Of','area_section'=>'Area / Section','adjustment_reason'=>'Reason of Adjustment','adjustment_type'=>'Adjustment Type','ref_code'=>'Ref Code','ref_no'=>'Ref No.','sku_count'=>'No. of SKUs','item_qty'=>'Item Qty','total_amount'=>'Total Amount'] as $k=>$label)if(trim((string)($input[$k]??''))==='')$errors[]="{$label} is required.";}
        foreach(['sku_count','item_qty','total_amount'] as $k)if(trim((string)($input[$k]??''))!==''&&!is_numeric(str_replace(',','',(string)$input[$k])))$errors[]=ucwords(str_replace('_',' ',$k)).' must be numeric.';
        $skuRaw=str_replace(',','',trim((string)($input['sku_count']??'')));$qtyRaw=str_replace(',','',trim((string)($input['item_qty']??'')));$amtRaw=str_replace(',','',trim((string)($input['total_amount']??'')));
        $p=['report_year'=>$year,'report_month'=>$month,'adjustment_created_date'=>$created,'adjustment_posted_date'=>$posted,'findings_of_raw'=>$findRaw,'findings_of'=>arm_canonical_category('FINDINGS_OF',$findRaw),'area_section_raw'=>$areaRaw,'area_section'=>arm_canonical_category('AREA_SECTION',$areaRaw),'company_raw'=>$companyRaw,'company'=>$company,'transacting_location_raw'=>$locRaw,'transacting_location'=>arm_canon($locRaw),'warehouse_raw'=>$whRaw,'warehouse'=>arm_canon($whRaw),'adjustment_reason_raw'=>$reasonRaw,'adjustment_reason'=>arm_canonical_category('REASON',$reasonRaw),'adjustment_type_raw'=>$typeRaw,'adjustment_type'=>arm_canonical_category('ADJUSTMENT_TYPE',$typeRaw),'ref_code_raw'=>trim((string)($input['ref_code']??'')),'ref_code'=>arm_identifier($input['ref_code']??''),'ref_no_raw'=>trim((string)($input['ref_no']??'')),'ref_no'=>arm_identifier($input['ref_no']??''),'sku_count_raw'=>$skuRaw,'sku_count'=>is_numeric($skuRaw)?(float)$skuRaw:null,'sku_count_kind'=>'NUMERIC','item_qty_raw'=>$qtyRaw,'item_qty'=>is_numeric($qtyRaw)?(float)$qtyRaw:null,'item_qty_kind'=>'NUMERIC','total_amount_raw'=>$amtRaw,'total_amount'=>is_numeric($amtRaw)?(float)$amtRaw:null,'amount_kind'=>'NUMERIC','remarks'=>trim((string)($input['remarks']??'')),'record_status'=>strtoupper((string)($input['record_status']??'POSTED')),'data_quality_status'=>'VALID','quality_message'=>''];return[$p,$errors];
    }
}
if (!function_exists('arm_export_xlsx')) {
    function arm_export_xlsx($filename,$headers,$rows,$sheetName='Adjustment Records') {
        if(!class_exists('ZipArchive'))return false;$tmp=tempnam(sys_get_temp_dir(),'armxlsx');$zip=new ZipArchive();if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)return false;
        $esc=function($v){return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',(string)$v),ENT_XML1|ENT_QUOTES,'UTF-8');}; /* control characters (pasted text) would make Excel report a corrupt file */$col=function($n){$s='';for($n++;$n>0;$n=intdiv($n-1,26))$s=chr(($n-1)%26+65).$s;return$s;};$all=array_merge([$headers],$rows);$sheetRows=[];foreach($all as $ri=>$row){$cells=[];foreach(array_values($row) as $ci=>$v){$ref=$col($ci).($ri+1);if($ri>0&&(is_int($v)||is_float($v)||preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/',(string)$v)))$cells[]='<c r="'.$ref.'"><v>'.$esc($v).'</v></c>';else$cells[]='<c r="'.$ref.'" t="inlineStr"><is><t>'.$esc($v).'</t></is></c>';}$sheetRows[]='<row r="'.($ri+1).'">'.implode('',$cells).'</row>';}
        $last=$col(max(0,count($headers)-1));$sheet='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.implode('',$sheetRows).'</sheetData><autoFilter ref="A1:'.$last.max(1,count($all)).'"/></worksheet>';
        $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$esc($sheetName).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');$zip->addFromString('xl/worksheets/sheet1.xml',$sheet);$zip->close();header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.filesize($tmp));readfile($tmp);@unlink($tmp);return true;
    }
}
