<?php
/* PATCH V2 344: Admin clean Audit reset + safe UPSERT re-import (built on V2 343) */

if (!function_exists('acm_h')) {
    function acm_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}


if (!function_exists('acm_sql_q')) {
    function acm_sql_q($conn, $value) {
        return "'" . mysqli_real_escape_string($conn, (string)$value) . "'";
    }
}

if (!function_exists('acm_categories')) {
    function acm_categories() {
        return [
            'EMPLOYEE' => ['label' => 'Employee Charges', 'sheet' => 'EMPLOYEE CHARGES MONITORING'],
            'LOST_PRODUCT' => ['label' => 'Lost Product', 'sheet' => 'LOST PRODUCT'],
            'SR' => ['label' => 'SR', 'sheet' => 'SR'],
            'ACCOUNTABILITY' => ['label' => 'Accountability', 'sheet' => 'ACCOUNTABILITY'],
            'SERVICES' => ['label' => 'Services', 'sheet' => 'SERVICES'],
            'OTHER_CHARGES' => ['label' => 'Other Charges', 'sheet' => 'OTHER CHARGES']
        ];
    }
}



/* PATCH V2 426: Canonical Area / H.O value. Historical/workbook variants H.O and H.O. are one reporting value: H.O. */
if (!function_exists('acm_normalize_area_ho')) {
    function acm_normalize_area_ho($value) {
        $value = strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value)));
        if ($value === '') return '';
        // Treat punctuation-only variants of Head Office as one canonical value.
        $compact = preg_replace('/[^A-Z0-9]/', '', $value);
        if ($compact === 'HO') return 'H.O';
        // V2.559: Only the two approved SOUTH aliases share one filter identity.
        // SOUTH itself, SOUTH (M) and SOUTH (P) remain distinct areas.
        if (preg_match('/^SOUTH\s*\(\s*([MP])\s*\)$/', $value, $match)) {
            return 'SOUTH (' . $match[1] . ')';
        }
        return $value;
    }
}

if (!function_exists('acm_area_ho_query_values')) {
    function acm_area_ho_query_values($values) {
        $expanded = [];
        foreach ((array)$values as $value) {
            $canonical = acm_normalize_area_ho($value);
            if ($canonical === '') continue;
            if ($canonical === 'H.O') {
                // Existing historical rows may still store either spelling.
                $expanded['H.O'] = 'H.O';
                $expanded['H.O.'] = 'H.O.';
            } elseif ($canonical === 'SOUTH (M)' || $canonical === 'SOUTH (P)') {
                // Query historical rows without rewriting stored Area/H.O values.
                $expanded[$canonical] = $canonical;
                $legacy = str_replace(' (', '(', $canonical);
                $expanded[$legacy] = $legacy;
            } else {
                $expanded[$canonical] = $canonical;
            }
        }
        return array_values($expanded);
    }
}

if (!function_exists('acm_category_label')) {
    function acm_category_label($category) {
        if ($category === 'NOT_APPLICABLE') return 'Cancel'; // N/A charges type; not an import sheet, so kept out of acm_categories()
        $categories = acm_categories();
        return $categories[$category]['label'] ?? 'Charges Report';
    }
}

if (!function_exists('acm_valid_category')) {
    function acm_valid_category($category) {
        return array_key_exists(strtoupper(trim((string)$category)), acm_categories());
    }
}


/* PATCH V2 314: Audit workbook master dropdowns + customizable dashboard */
if (!function_exists('acm_master_catalog')) {
    function acm_master_catalog() {
        $productCategories = [
            'RING','PENDANT','BRACELET','NECKLACE','SET','EARRINGS','STEEL','TUNGSTEN','TITANIUM',
            'EBP','PKG','WATCH','AFTER CARE SOLUTION','LOCK','CLEANING CREAM','SAMPLE','EAR GEL'
        ];
        return [
            'BUSINESS_GROUP' => ['SW','OCAMPOS'],
            'AREA_HO' => ['MM1','MM2','MM3','SOUTH','NORTH','VISAYAS','MINDANAO','OFJI','H.O'],
            'EMPLOYEE_STATUS' => ['ACTIVE','RESIGNED','AWOL','TERMINATED','CANCEL DISCREPANCY','N/A'],
            'COMPANY' => ['2LOG INC','CORTONA TRADING CORP',"OCAMPO'S VENTURES INC",'VICENZA TRADING CORP'],
            'DETAIL_CATEGORY_LOST_PRODUCT' => $productCategories,
            'DETAIL_CATEGORY_SR' => $productCategories,
            'DETAIL_CATEGORY_ACCOUNTABILITY' => [
                'OFFICE SUPPLIES','OFFICE EQUIPMENT','COMPUTER EQUIPMENT & SYSTEM','COMPUTER PERIPHERALS',
                'COMMUNICATION DEVICE','CAMERA ACCESSORIES','PAYMENT GATEWAY DISPLAY','FURNITURE & FIXTURES',
                'TRANSPORTATION EQUIPMENT','MARKETING COLLATERALS'
            ],
            'DETAIL_CATEGORY_OTHER_CHARGES' => [
                'DEFECTIVE CHARGES','SERVICES CHARGES','BARCODE CHARGES','DEFECTIVE WHOLE CHARGE','CERTIFICATE CHARGES'
            ]
        ];
    }
}

if (!function_exists('acm_detail_category_options')) {
    function acm_detail_category_options($category) {
        $catalog = acm_master_catalog();
        $key = 'DETAIL_CATEGORY_' . strtoupper(trim((string)$category));
        return $catalog[$key] ?? [];
    }
}

if (!function_exists('acm_dashboard_styles')) {
    function acm_dashboard_styles() {
        return [
            'executive' => 'Executive',
            'analytics' => 'Analytics',
            'visual' => 'Visual',
            'compact' => 'Compact',
            'branch_focus' => 'Branch / Section Focus',
            'audit_matrix' => 'Audit Matrix'
        ];
    }
}

if (!function_exists('acm_dashboard_widgets')) {
    function acm_dashboard_widgets() {
        return [
            'kpis' => 'KPI Cards',
            'quarterly' => 'Charges Trend (Quarterly / Monthly)',
            'branches' => 'Branch / Section Performance',
            'categories' => 'Category Breakdown',
            'companies' => 'Company Breakdown',
            'employees' => 'Employee Status',
            'management' => 'Management Summary',
            'branch_dashboard' => 'Branch / Section Dashboard',
            'matrix' => 'Audit Matrix',
            'details' => 'Detailed Audit Report'
        ];
    }
}

if (!function_exists('acm_dashboard_default_preferences')) {
    function acm_dashboard_default_preferences() {
        return [
            'dashboard_style' => 'analytics',
            'chart_type' => 'bar',
            'widget_size' => 'medium',
            'visible_widgets' => array_keys(acm_dashboard_widgets()),
            'default_year' => intval(date('Y')),
            'default_quarters' => [1,2,3,4],
            'donut_value_display' => 'both'
        ];
    }
}

if (!function_exists('acm_get_dashboard_preferences')) {
    function acm_get_dashboard_preferences($conn, $userId) {
        $defaults = acm_dashboard_default_preferences();
        $userId = intval($userId);
        if ($userId <= 0 || !acm_table_exists($conn, 'audit_dashboard_preferences')) return $defaults;
        $rows = acm_rows($conn, "SELECT * FROM audit_dashboard_preferences WHERE user_id={$userId} LIMIT 1");
        if (!$rows) return $defaults;
        $row = $rows[0];
        $style = strtolower((string)($row['dashboard_style'] ?? ''));
        if (!array_key_exists($style, acm_dashboard_styles())) $style = $defaults['dashboard_style'];
        $chart = strtolower((string)($row['chart_type'] ?? ''));
        if (!in_array($chart, ['bar','line','donut','table'], true)) $chart = $defaults['chart_type'];
        $size = strtolower((string)($row['widget_size'] ?? ''));
        if (!in_array($size, ['small','medium','large','full'], true)) $size = $defaults['widget_size'];
        $widgets = json_decode((string)($row['visible_widgets_json'] ?? ''), true);
        if (!is_array($widgets)) $widgets = $defaults['visible_widgets'];
        $allowedWidgets = array_keys(acm_dashboard_widgets());
        $widgets = array_values(array_intersect($widgets, $allowedWidgets));
        if (!$widgets) $widgets = $defaults['visible_widgets'];
        $quarters = array_values(array_filter(array_map('intval', explode(',', (string)($row['default_quarters'] ?? '1,2,3,4'))), function($q){ return $q >= 1 && $q <= 4; }));
        if (!$quarters) $quarters = $defaults['default_quarters'];
        $donutValueDisplay = strtolower(trim((string)($row['donut_value_display'] ?? $defaults['donut_value_display'])));
        if (!in_array($donutValueDisplay, ['amount','percentage','both'], true)) $donutValueDisplay = $defaults['donut_value_display'];
        return [
            'dashboard_style' => $style,
            'chart_type' => $chart,
            'widget_size' => $size,
            'visible_widgets' => $widgets,
            'default_year' => intval($row['default_year'] ?? $defaults['default_year']),
            'default_quarters' => array_values(array_unique($quarters)),
            'donut_value_display' => $donutValueDisplay
        ];
    }
}

if (!function_exists('acm_save_dashboard_preferences')) {
    function acm_save_dashboard_preferences($conn, $userId, $style, $chartType, $widgetSize, $visibleWidgets, $defaultYear, $defaultQuarters) {
        $userId = intval($userId);
        if ($userId <= 0) return false;
        $style = strtolower(trim((string)$style));
        if (!array_key_exists($style, acm_dashboard_styles())) $style = 'analytics';
        $chartType = strtolower(trim((string)$chartType));
        if (!in_array($chartType, ['bar','line','donut','table'], true)) $chartType = 'bar';
        $widgetSize = strtolower(trim((string)$widgetSize));
        if (!in_array($widgetSize, ['small','medium','large','full'], true)) $widgetSize = 'medium';
        $allowed = array_keys(acm_dashboard_widgets());
        $visibleWidgets = is_array($visibleWidgets) ? array_values(array_intersect($visibleWidgets, $allowed)) : $allowed;
        if (!$visibleWidgets) $visibleWidgets = ['kpis','details'];
        $defaultYear = intval($defaultYear);
        if ($defaultYear < 2000 || $defaultYear > 2100) $defaultYear = intval(date('Y'));
        $defaultQuarters = is_array($defaultQuarters) ? array_values(array_unique(array_filter(array_map('intval', $defaultQuarters), function($q){ return $q >= 1 && $q <= 4; }))) : [1,2,3,4];
        if (!$defaultQuarters) $defaultQuarters = [1,2,3,4];
        sort($defaultQuarters);
        $widgetsJson = json_encode($visibleWidgets, JSON_UNESCAPED_SLASHES);
        $quartersCsv = implode(',', $defaultQuarters);
        $stmt = mysqli_prepare($conn, "INSERT INTO audit_dashboard_preferences (user_id,dashboard_style,chart_type,widget_size,visible_widgets_json,default_year,default_quarters) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE dashboard_style=VALUES(dashboard_style),chart_type=VALUES(chart_type),widget_size=VALUES(widget_size),visible_widgets_json=VALUES(visible_widgets_json),default_year=VALUES(default_year),default_quarters=VALUES(default_quarters),updated_at=CURRENT_TIMESTAMP");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'issssis', $userId, $style, $chartType, $widgetSize, $widgetsJson, $defaultYear, $quartersCsv);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('acm_reset_dashboard_preferences')) {
    function acm_reset_dashboard_preferences($conn, $userId) {
        $userId = intval($userId);
        if ($userId <= 0) return false;
        return (bool)mysqli_query($conn, "DELETE FROM audit_dashboard_preferences WHERE user_id={$userId}");
    }
}

if (!function_exists('acm_save_donut_value_display')) {
    function acm_save_donut_value_display($conn, $userId, $displayMode) {
        $userId = intval($userId);
        if ($userId <= 0 || !acm_table_exists($conn, 'audit_dashboard_preferences')) return false;
        $displayMode = strtolower(trim((string)$displayMode));
        if (!in_array($displayMode, ['amount','percentage','both'], true)) $displayMode = 'both';
        $stmt = mysqli_prepare($conn, "INSERT INTO audit_dashboard_preferences (user_id,donut_value_display) VALUES (?,?) ON DUPLICATE KEY UPDATE donut_value_display=VALUES(donut_value_display),updated_at=CURRENT_TIMESTAMP");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'is', $userId, $displayMode);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('acm_master_options')) {
    function acm_master_options($conn, $optionGroup, $category = '') {
        $optionGroup = strtoupper(trim((string)$optionGroup));
        $category = strtoupper(trim((string)$category));
        $values = [];
        if (acm_table_exists($conn, 'audit_charge_master_options')) {
            $groupSql = mysqli_real_escape_string($conn, $optionGroup);
            $categorySql = mysqli_real_escape_string($conn, $category);
            $rows = acm_rows($conn, "SELECT option_value FROM audit_charge_master_options WHERE option_group='{$groupSql}' AND category='{$categorySql}' AND is_active=1 ORDER BY sort_order,option_value");
            foreach ($rows as $row) {
                $value = trim((string)$row['option_value']);
                if ($optionGroup === 'AREA_HO') $value = acm_normalize_area_ho($value);
                if ($value !== '') $values[] = $value;
            }
        }
        return array_values(array_unique($values));
    }
}

if (!function_exists('acm_company_master_map')) {
    function acm_company_master_map($conn) {
        /*
         * One canonical Company mapping for the Audit module.
         *
         * Keys may be a normalized company name or a real Company Code from
         * audit_companies. Values are always the canonical normalized company
         * name shown by filters, records, dashboard widgets and exports.
         *
         * Transaction rows are never allowed to override an available master
         * list. They are used only as a compatibility fallback when the legacy
         * installation has no usable audit_companies master data at all.
         */
        static $cache = [];
        $connectionKey = is_object($conn) ? spl_object_hash($conn) : 'default';
        if (isset($cache[$connectionKey])) return $cache[$connectionKey];

        $map = [];
        $add = function($lookupValue, $canonicalValue = '') use (&$map) {
            $canonical = acm_normalize_company($canonicalValue !== '' ? $canonicalValue : $lookupValue);
            $lookup = acm_normalize_company($lookupValue);
            if ($canonical === '') return;
            $map[$canonical] = $canonical;
            if ($lookup !== '') $map[$lookup] = $canonical;
        };

        foreach ((acm_master_catalog()['COMPANY'] ?? []) as $value) $add($value);
        require_once __DIR__ . '/charges_entry_catalog.php';
        foreach (acd_entry_catalog()['branches'] as $entryBranch) $add($entryBranch['company']);

        $hasAuthoritativeMaster = false;
        if (acm_table_exists($conn, 'audit_companies')) {
            $rows = acm_rows($conn, "SELECT company_name,company_code FROM audit_companies WHERE UPPER(TRIM(COALESCE(status,'ACTIVE')))='ACTIVE' AND COALESCE(TRIM(company_name),'')<>'' ORDER BY company_name");
            foreach ($rows as $row) {
                $canonical = acm_normalize_company($row['company_name'] ?? '');
                if ($canonical === '') continue;
                $add($row['company_name'] ?? '', $canonical);
                $code = trim((string)($row['company_code'] ?? ''));
                if ($code !== '') $add($code, $canonical);
                $hasAuthoritativeMaster = true;
            }
        }

        if (!$hasAuthoritativeMaster && acm_table_exists($conn, 'audit_charge_monitoring')) {
            $rows = acm_rows($conn, "SELECT DISTINCT company FROM audit_charge_monitoring WHERE COALESCE(TRIM(company),'')<>'' AND UPPER(TRIM(COALESCE(category,'')))<>'EMPLOYEE' ORDER BY company");
            foreach ($rows as $row) $add($row['company'] ?? '');
        }

        $cache[$connectionKey] = $map;
        return $cache[$connectionKey];
    }
}

if (!function_exists('acm_company_options')) {
    function acm_company_options($conn) {
        $values = array_values(array_unique(array_values(acm_company_master_map($conn))));
        $values = array_values(array_filter($values));
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);
        return $values;
    }
}

if (!function_exists('acm_canonical_company')) {
    function acm_canonical_company($conn, $value) {
        $normalized = acm_normalize_company($value);
        if ($normalized === '') return '';
        $map = acm_company_master_map($conn);
        return $map[$normalized] ?? '';
    }
}

if (!function_exists('acm_company_is_valid')) {
    function acm_company_is_valid($conn, $value) {
        $value = trim((string)$value);
        if ($value === '') return true; // Company remains optional where the existing workflow allows it.
        return acm_canonical_company($conn, $value) !== '';
    }
}

if (!function_exists('acm_company_transaction_key')) {
    function acm_company_transaction_key($row) {
        $controlNo = strtoupper(trim((string)($row['control_no'] ?? '')));
        if ($controlNo === '') return '';
        return implode('|', [
            intval($row['report_year'] ?? 0),
            strtoupper(trim((string)($row['branch_section'] ?? ''))),
            $controlNo,
        ]);
    }
}

if (!function_exists('acm_apply_company_mapping')) {
    function acm_apply_company_mapping($conn, $rows) {
        /*
         * Canonicalize Company at read time without rewriting historical rows.
         * A malformed Company value is accepted only if it exists in the Company
         * master. Otherwise, a malformed row may inherit Company from exactly one
         * matching transaction whose Company already resolves to the Company master
         * (same Year + Branch + Control No.). This works across source and Employee
         * sheets without hardcoding any person's name. Ambiguous values stay blank.
         */
        $rows = array_values((array)$rows);
        if (!$rows) return [];

        $masterMap = acm_company_master_map($conn);
        $sourceCompanies = [];
        $unresolvedGroups = [];

        foreach ($rows as $row) {
            $normalized = acm_normalize_company($row['company'] ?? '');
            $canonical = $masterMap[$normalized] ?? '';
            $key = acm_company_transaction_key($row);

            if ($canonical !== '' && $key !== '') {
                $sourceCompanies[$key][$canonical] = true;
            }
            if ($canonical === '' && $key !== '') {
                $unresolvedGroups[$key] = [
                    'year' => intval($row['report_year'] ?? 0),
                    'branch' => strtoupper(trim((string)($row['branch_section'] ?? ''))),
                    'control' => strtoupper(trim((string)($row['control_no'] ?? ''))),
                ];
            }
        }

        // A single record drawer or paginated table may not contain its matching
        // source transaction in memory. Resolve only the unresolved transaction
        // keys from the database, in small batches, using the same strong key.
        if ($unresolvedGroups && acm_table_exists($conn, 'audit_charge_monitoring')) {
            foreach (array_chunk($unresolvedGroups, 100, true) as $chunk) {
                $or = [];
                foreach ($chunk as $spec) {
                    $year = intval($spec['year']);
                    $branch = acm_sql_q($conn, $spec['branch']);
                    $control = acm_sql_q($conn, $spec['control']);
                    $or[] = "(report_year={$year} AND UPPER(TRIM(COALESCE(branch_section,'')))={$branch} AND UPPER(TRIM(COALESCE(control_no,'')))={$control})";
                }
                if (!$or) continue;
                $sourceRows = acm_rows($conn, "SELECT report_year,branch_section,control_no,company FROM audit_charge_monitoring WHERE COALESCE(TRIM(company),'')<>'' AND (" . implode(' OR ', $or) . ")");
                foreach ($sourceRows as $sourceRow) {
                    $sourceNormalized = acm_normalize_company($sourceRow['company'] ?? '');
                    $sourceCanonical = $masterMap[$sourceNormalized] ?? '';
                    $sourceKey = acm_company_transaction_key($sourceRow);
                    if ($sourceCanonical !== '' && $sourceKey !== '') $sourceCompanies[$sourceKey][$sourceCanonical] = true;
                }
            }
        }

        foreach ($rows as &$row) {
            $rawCompany = trim((string)($row['company'] ?? ''));
            $normalized = acm_normalize_company($rawCompany);
            $canonical = $masterMap[$normalized] ?? '';
            $mapping = $canonical !== '' ? 'MASTER' : ($rawCompany === '' ? 'EMPTY' : 'INVALID');

            if ($canonical === '') {
                $key = acm_company_transaction_key($row);
                $candidates = $key !== '' ? array_keys($sourceCompanies[$key] ?? []) : [];
                if (count($candidates) === 1) {
                    $canonical = $candidates[0];
                    $mapping = 'SOURCE_TRANSACTION';
                }
            }

            // Keep the original value only as non-UI diagnostic metadata. All
            // Company consumers use the canonical `company` field below.
            $row['_raw_company'] = $rawCompany;
            $row['_company_mapping'] = $mapping;
            $row['company'] = $canonical;
        }
        unset($row);

        return $rows;
    }
}

if (!function_exists('acm_seed_master_options')) {
    function acm_seed_master_options($conn) {
        if (!acm_table_exists($conn, 'audit_charge_master_options')) return;
        $catalog = acm_master_catalog();
        foreach ($catalog as $group => $values) {
            $category = '';
            $optionGroup = $group;
            if (strpos($group, 'DETAIL_CATEGORY_') === 0) {
                $optionGroup = 'DETAIL_CATEGORY';
                $category = substr($group, strlen('DETAIL_CATEGORY_'));
            }
            $sort = 10;
            foreach ($values as $value) {
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_charge_master_options (option_group,category,option_value,is_active,sort_order) VALUES (?,?,?,1,?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'sssi', $optionGroup, $category, $value, $sort);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                $sort += 10;
            }
        }
        $dynamicMap = [
            'AREA_HO' => 'area_ho',
            'BRANCH_SECTION' => 'branch_section',
            // Company is intentionally excluded. Company choices are controlled
            // by audit_companies/acm_company_options(), not arbitrary transaction data.
            'EMPLOYEE_STATUS' => 'employee_status'
        ];
        foreach ($dynamicMap as $group => $field) {
            $rows = acm_rows($conn, "SELECT DISTINCT {$field} option_value FROM audit_charge_monitoring WHERE COALESCE({$field},'')<>'' ORDER BY {$field}");
            $sort = 5000;
            foreach ($rows as $row) {
                $value = strtoupper(trim((string)$row['option_value']));
                if ($value === '') continue;
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_charge_master_options (option_group,category,option_value,is_active,sort_order) VALUES (?,'',?,1,?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssi', $group, $value, $sort);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                $sort += 10;
            }
        }

        // Keep the Charges Monitoring company master synchronized from the
        // authoritative Audit Company masterlist only. Existing historical rows
        // are not modified or deleted by this synchronization.
        if (acm_table_exists($conn, 'audit_companies')) {
            $companyRows = acm_rows($conn, "SELECT company_name FROM audit_companies WHERE UPPER(TRIM(COALESCE(status,'ACTIVE')))='ACTIVE' AND COALESCE(TRIM(company_name),'')<>'' ORDER BY company_name");
            $companySort = 1000;
            foreach ($companyRows as $companyRow) {
                $companyValue = acm_normalize_company($companyRow['company_name'] ?? '');
                if ($companyValue === '') continue;
                $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO audit_charge_master_options (option_group,category,option_value,is_active,sort_order) VALUES ('COMPANY','',?,1,?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'si', $companyValue, $companySort);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                $companySort += 10;
            }
        }
    }
}

if (!function_exists('acm_table_exists')) {
    function acm_table_exists($conn, $tableName) {
        $safe = mysqli_real_escape_string($conn, (string)$tableName);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('acm_column_exists')) {
    function acm_column_exists($conn, $tableName, $columnName) {
        $table = mysqli_real_escape_string($conn, (string)$tableName);
        $column = mysqli_real_escape_string($conn, (string)$columnName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('acm_index_exists')) {
    function acm_index_exists($conn, $tableName, $indexName) {
        $table = str_replace('`', '``', (string)$tableName);
        $index = mysqli_real_escape_string($conn, (string)$indexName);
        $result = mysqli_query($conn, "SHOW INDEX FROM `{$table}` WHERE Key_name='{$index}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('acm_ensure_schema')) {
    function acm_ensure_schema($conn) {
        $queries = [];
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_monitoring (
                id INT AUTO_INCREMENT PRIMARY KEY,
                record_no VARCHAR(80) NOT NULL UNIQUE,
                category VARCHAR(40) NOT NULL,
                detail_category VARCHAR(160) NULL,
                negative_category VARCHAR(160) NULL,
                positive_category VARCHAR(160) NULL,
                transaction_date DATE NULL,
                report_year SMALLINT NOT NULL,
                report_month TINYINT NOT NULL,
                report_quarter TINYINT NOT NULL,
                business_group VARCHAR(50) NULL,
                area_ho VARCHAR(100) NULL,
                branch_section VARCHAR(100) NULL,
                company VARCHAR(180) NULL,
                control_no VARCHAR(120) NULL,
                employee_code VARCHAR(80) NULL,
                employee_name VARCHAR(180) NULL,
                employee_status VARCHAR(80) NULL,
                charge_status VARCHAR(100) NULL,
                code VARCHAR(255) NULL,
                code_negative VARCHAR(180) NULL,
                qty_negative DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                code_positive VARCHAR(180) NULL,
                qty_positive DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                particular VARCHAR(255) NULL,
                quantity DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                charge_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
                status VARCHAR(30) NOT NULL DEFAULT 'DRAFT',
                remarks TEXT NULL,
                attachment_path VARCHAR(255) NULL,
                attachment_name VARCHAR(255) NULL,
                source_file VARCHAR(255) NULL,
                source_sheet VARCHAR(120) NULL,
                source_row INT NULL,
                import_hash CHAR(64) NULL,
                import_identity CHAR(64) NULL,
                duplicate_override TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT NULL,
                created_by_email VARCHAR(180) NULL,
                posted_by INT NULL,
                posted_by_email VARCHAR(180) NULL,
                posted_at DATETIME NULL,
                closed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_acm_import_hash (import_hash),
                INDEX idx_acm_category (category),
                INDEX idx_acm_period (report_year, report_month, report_quarter),
                INDEX idx_acm_branch (branch_section),
                INDEX idx_acm_company (company),
                INDEX idx_acm_control (control_no),
                INDEX idx_acm_import_identity (import_identity),
                INDEX idx_acm_status (status),
                INDEX idx_acm_employee (employee_code, employee_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_monitoring_settlements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                charge_id INT NOT NULL,
                settlement_type VARCHAR(40) NOT NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                settlement_date DATE NOT NULL,
                reference_no VARCHAR(120) NULL,
                remarks TEXT NULL,
                created_by INT NULL,
                created_by_email VARCHAR(180) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_acm_settlement_charge (charge_id),
                INDEX idx_acm_settlement_date (settlement_date),
                INDEX idx_acm_settlement_type (settlement_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_monitoring_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                charge_id INT NULL,
                record_no VARCHAR(80) NULL,
                action VARCHAR(100) NOT NULL,
                old_status VARCHAR(30) NULL,
                new_status VARCHAR(30) NULL,
                details TEXT NULL,
                user_id INT NULL,
                user_email VARCHAR(180) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_acm_log_charge (charge_id),
                INDEX idx_acm_log_action (action),
                INDEX idx_acm_log_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_monitoring_import_batches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                original_file_name VARCHAR(255) NOT NULL,
                stored_file_path VARCHAR(255) NOT NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'PREVIEW',
                total_rows INT NOT NULL DEFAULT 0,
                valid_rows INT NOT NULL DEFAULT 0,
                warning_rows INT NOT NULL DEFAULT 0,
                duplicate_rows INT NOT NULL DEFAULT 0,
                error_rows INT NOT NULL DEFAULT 0,
                imported_rows INT NOT NULL DEFAULT 0,
                new_rows INT NOT NULL DEFAULT 0,
                updated_rows INT NOT NULL DEFAULT 0,
                unchanged_rows INT NOT NULL DEFAULT 0,
                uploaded_by INT NULL,
                uploaded_by_email VARCHAR(180) NULL,
                committed_by INT NULL,
                committed_by_email VARCHAR(180) NULL,
                committed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_acm_batch_status (status),
                INDEX idx_acm_batch_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_monitoring_import_rows (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                batch_id INT NOT NULL,
                source_sheet VARCHAR(120) NOT NULL,
                source_row INT NOT NULL,
                category VARCHAR(40) NOT NULL,
                payload_json LONGTEXT NOT NULL,
                import_hash CHAR(64) NOT NULL,
                import_identity CHAR(64) NULL,
                import_action VARCHAR(20) NOT NULL DEFAULT 'NEW',
                existing_record_id INT NULL,
                validation_status VARCHAR(30) NOT NULL,
                validation_message TEXT NULL,
                imported_record_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_acm_import_batch (batch_id),
                INDEX idx_acm_import_validation (validation_status),
                INDEX idx_acm_import_hash (import_hash),
                INDEX idx_acm_import_identity (import_identity),
                INDEX idx_acm_import_action (import_action)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_master_options (
                id INT AUTO_INCREMENT PRIMARY KEY,
                option_group VARCHAR(80) NOT NULL,
                category VARCHAR(40) NOT NULL DEFAULT '',
                option_value VARCHAR(180) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_acm_master_option (option_group,category,option_value),
                INDEX idx_acm_master_lookup (option_group,category,is_active,sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_dashboard_preferences (
                user_id INT NOT NULL PRIMARY KEY,
                dashboard_style VARCHAR(40) NOT NULL DEFAULT 'analytics',
                chart_type VARCHAR(20) NOT NULL DEFAULT 'bar',
                widget_size VARCHAR(20) NOT NULL DEFAULT 'medium',
                visible_widgets_json TEXT NULL,
                default_year SMALLINT NULL,
                default_quarters VARCHAR(20) NOT NULL DEFAULT '1,2,3,4',
                donut_value_display VARCHAR(20) NOT NULL DEFAULT 'both',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";

        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_data_reconciliation_migrations (
                migration_key VARCHAR(120) NOT NULL PRIMARY KEY,
                source_sha256 CHAR(64) NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
                inserted_rows INT NOT NULL DEFAULT 0,
                updated_rows INT NOT NULL DEFAULT 0,
                removed_duplicate_rows INT NOT NULL DEFAULT 0,
                verified_records INT NULL,
                verified_total DECIMAL(14,2) NULL,
                details TEXT NULL,
                applied_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";

        $queries[] = "
            CREATE TABLE IF NOT EXISTS audit_charge_ar_sequences (
                company_key VARCHAR(120) NOT NULL PRIMARY KEY,
                last_no INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";

        foreach ($queries as $sql) {
            if (!mysqli_query($conn, $sql)) {
                throw new Exception('Unable to initialize Charges Report database tables: ' . mysqli_error($conn));
            }
        }

        $tableColumns = [
            'audit_charge_monitoring' => [
                'detail_category' => "VARCHAR(160) NULL AFTER category",
                'negative_category' => "VARCHAR(160) NULL AFTER detail_category",
                'positive_category' => "VARCHAR(160) NULL AFTER negative_category",
                'import_identity' => "CHAR(64) NULL AFTER import_hash",
                // Charges billing flow: NULL billing_status = legacy row outside the flow.
                'billing_status' => "VARCHAR(20) NULL",
                'submitter_department' => "VARCHAR(60) NULL",
                'submitter_section' => "VARCHAR(100) NULL",
                'submitter_branch' => "VARCHAR(40) NULL",
                'billing_reason' => "TEXT NULL",
                'billing_by' => "INT NULL",
                'billing_at' => "DATETIME NULL",
                'resubmit_count' => "TINYINT NOT NULL DEFAULT 0",
                'ar_path' => "VARCHAR(255) NULL",
                'ar_name' => "VARCHAR(255) NULL",
                'ar_no' => "VARCHAR(20) NULL",
                'ar_company' => "VARCHAR(120) NULL",
                'ar_payment_mode' => "VARCHAR(60) NULL",
                'ar_reference_no' => "VARCHAR(80) NULL"
            ],
            'audit_charge_monitoring_import_batches' => [
                'new_rows' => "INT NOT NULL DEFAULT 0 AFTER imported_rows",
                'updated_rows' => "INT NOT NULL DEFAULT 0 AFTER new_rows",
                'unchanged_rows' => "INT NOT NULL DEFAULT 0 AFTER updated_rows"
            ],
            'audit_charge_monitoring_import_rows' => [
                'import_identity' => "CHAR(64) NULL AFTER import_hash",
                'import_action' => "VARCHAR(20) NOT NULL DEFAULT 'NEW' AFTER import_identity",
                'existing_record_id' => "INT NULL AFTER import_action"
            ],
            'audit_dashboard_preferences' => [
                'donut_value_display' => "VARCHAR(20) NOT NULL DEFAULT 'both' AFTER default_quarters"
            ]
        ];
        foreach ($tableColumns as $tableName => $columns) {
            foreach ($columns as $column => $definition) {
                if (!acm_column_exists($conn, $tableName, $column)) {
                    if (!mysqli_query($conn, "ALTER TABLE `{$tableName}` ADD COLUMN {$column} {$definition}")) {
                        throw new Exception('Unable to upgrade Charges Report schema: ' . mysqli_error($conn));
                    }
                }
            }
        }
        // V2.753: workbook rows with identical visible values share one hash; dedupe uses import_identity, so the hash index must not be UNIQUE.
        if (acm_index_exists($conn, 'audit_charge_monitoring', 'uniq_acm_import_hash')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring DROP INDEX uniq_acm_import_hash");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring', 'idx_acm_import_hash')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring ADD INDEX idx_acm_import_hash (import_hash)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring', 'idx_acm_import_identity')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring ADD INDEX idx_acm_import_identity (import_identity)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring', 'idx_acm_billing_status')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring ADD INDEX idx_acm_billing_status (billing_status)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring', 'idx_acm_submitter_department')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring ADD INDEX idx_acm_submitter_department (submitter_department)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring', 'uniq_acm_ar_company_no')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring ADD UNIQUE INDEX uniq_acm_ar_company_no (ar_company, ar_no)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring_import_rows', 'idx_acm_import_identity')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring_import_rows ADD INDEX idx_acm_import_identity (import_identity)");
        }
        if (!acm_index_exists($conn, 'audit_charge_monitoring_import_rows', 'idx_acm_import_action')) {
            @mysqli_query($conn, "ALTER TABLE audit_charge_monitoring_import_rows ADD INDEX idx_acm_import_action (import_action)");
        }

        /*
         * PATCH V2 347: preserve the source workbook's numeric precision until
         * totals are calculated. The historical workbook contains legitimate
         * numeric Employee Charge values with three decimal places. Storing every
         * row as DECIMAL(14,2) rounded each row before SUM and could differ from
         * Google Sheets by a few centavos. Display formatting remains two decimals.
         */
        $amountPrecisionMigrationKey = 'PATCH_V2_347_AUDIT_CHARGE_AMOUNT_PRECISION';
        $amountPrecisionMigrationKeySql = mysqli_real_escape_string($conn, $amountPrecisionMigrationKey);
        $amountPrecisionDone = false;
        $amountPrecisionResult = mysqli_query(
            $conn,
            "SELECT status FROM audit_data_reconciliation_migrations WHERE migration_key='{$amountPrecisionMigrationKeySql}' LIMIT 1"
        );
        if ($amountPrecisionResult && ($amountPrecisionRow = mysqli_fetch_assoc($amountPrecisionResult))) {
            $amountPrecisionDone = strtoupper(trim((string)($amountPrecisionRow['status'] ?? ''))) === 'COMPLETED';
        }
        if (!$amountPrecisionDone) {
            if (!mysqli_query(
                $conn,
                "INSERT INTO audit_data_reconciliation_migrations (migration_key,status,details) VALUES ('{$amountPrecisionMigrationKeySql}','RUNNING','Increasing Audit charge amount precision for exact workbook reconciliation.') ON DUPLICATE KEY UPDATE status='RUNNING',details=VALUES(details),updated_at=CURRENT_TIMESTAMP"
            )) {
                throw new Exception('Unable to start Audit amount-precision migration: ' . mysqli_error($conn));
            }
            if (!mysqli_query($conn, "ALTER TABLE audit_charge_monitoring MODIFY COLUMN charge_amount DECIMAL(18,6) NOT NULL DEFAULT 0.000000")) {
                @mysqli_query(
                    $conn,
                    "UPDATE audit_data_reconciliation_migrations SET status='FAILED',details=" . acm_sql_q($conn, mysqli_error($conn)) . ",updated_at=CURRENT_TIMESTAMP WHERE migration_key='{$amountPrecisionMigrationKeySql}'"
                );
                throw new Exception('Unable to upgrade Audit charge amount precision: ' . mysqli_error($conn));
            }
            if (!mysqli_query(
                $conn,
                "UPDATE audit_data_reconciliation_migrations SET status='COMPLETED',details='Audit charge amounts now preserve up to six decimal places; dashboard display remains two decimals.',applied_at=NOW(),updated_at=CURRENT_TIMESTAMP WHERE migration_key='{$amountPrecisionMigrationKeySql}'"
            )) {
                throw new Exception('Unable to complete Audit amount-precision migration: ' . mysqli_error($conn));
            }
        }

        acm_seed_master_options($conn);

        /*
         * PATCH V2 345 one-time compatibility repair.
         *
         * V344 already imported the workbook cleanly, but its importer marked
         * negative non-Employee rows as REVERSED. Those rows are valid Excel
         * adjustments and therefore must be POSTED so the dashboard nets them
         * against positive charges. Restrict the repair to imported negative rows
         * only; manually reversed positive records and all manual records are left
         * untouched.
         */
        $negativeAdjustmentMigrationKey = 'PATCH_V2_345_IMPORTED_NEGATIVE_ADJUSTMENTS';
        $negativeAdjustmentMigrationKeySql = mysqli_real_escape_string($conn, $negativeAdjustmentMigrationKey);
        $negativeAdjustmentMigrationDone = false;
        $negativeAdjustmentMigrationResult = mysqli_query(
            $conn,
            "SELECT status FROM audit_data_reconciliation_migrations WHERE migration_key='{$negativeAdjustmentMigrationKeySql}' LIMIT 1"
        );
        if ($negativeAdjustmentMigrationResult && ($negativeAdjustmentMigrationRow = mysqli_fetch_assoc($negativeAdjustmentMigrationResult))) {
            $negativeAdjustmentMigrationDone = strtoupper(trim((string)($negativeAdjustmentMigrationRow['status'] ?? ''))) === 'COMPLETED';
        }
        if (!$negativeAdjustmentMigrationDone) {
            mysqli_begin_transaction($conn);
            try {
                $migrationStartSql = "INSERT INTO audit_data_reconciliation_migrations (migration_key,status,details) VALUES ('{$negativeAdjustmentMigrationKeySql}','RUNNING','Normalizing imported negative Audit adjustments.') ON DUPLICATE KEY UPDATE status='RUNNING',details=VALUES(details),updated_at=CURRENT_TIMESTAMP";
                if (!mysqli_query($conn, $migrationStartSql)) {
                    throw new Exception('Unable to start Audit negative-adjustment migration: ' . mysqli_error($conn));
                }

                $repairSql = "UPDATE audit_charge_monitoring AS c
                    SET status='POSTED'
                    WHERE c.charge_amount < 0
                      AND c.status IN ('REVERSED','CANCELLED')
                      AND (
                           COALESCE(TRIM(c.import_hash),'')<>''
                        OR COALESCE(TRIM(c.import_identity),'')<>''
                        OR COALESCE(TRIM(c.source_file),'')<>''
                        OR c.record_no LIKE '%-IMP-%'
                      )
                      AND NOT EXISTS (
                          SELECT 1
                          FROM audit_charge_monitoring_logs l
                          WHERE l.charge_id=c.id
                            AND UPPER(TRIM(COALESCE(l.action,''))) IN ('REVERSE','CANCEL')
                      )";
                if (!mysqli_query($conn, $repairSql)) {
                    throw new Exception('Unable to normalize imported negative Audit adjustments: ' . mysqli_error($conn));
                }
                $repairedNegativeAdjustments = intval(mysqli_affected_rows($conn));

                $migrationDoneSql = "UPDATE audit_data_reconciliation_migrations
                    SET status='COMPLETED',updated_rows={$repairedNegativeAdjustments},details='Imported negative Audit adjustments normalized to POSTED so category totals use Excel net values.',applied_at=NOW(),updated_at=CURRENT_TIMESTAMP
                    WHERE migration_key='{$negativeAdjustmentMigrationKeySql}'";
                if (!mysqli_query($conn, $migrationDoneSql)) {
                    throw new Exception('Unable to complete Audit negative-adjustment migration: ' . mysqli_error($conn));
                }
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                @mysqli_query(
                    $conn,
                    "INSERT INTO audit_data_reconciliation_migrations (migration_key,status,details) VALUES ('{$negativeAdjustmentMigrationKeySql}','FAILED','" . mysqli_real_escape_string($conn, $e->getMessage()) . "') ON DUPLICATE KEY UPDATE status='FAILED',details=VALUES(details),updated_at=CURRENT_TIMESTAMP"
                );
                throw $e;
            }
        }

        /*
         * PATCH V2 344: the verified V336 snapshot is no longer auto-applied.
         * Audit data is now controlled only by the current workbook import/UPSERT
         * flow. This is essential after an Admin reset; otherwise old snapshot
         * rows would silently repopulate the database before the clean re-import.
         */
    }
}

/* Charges billing flow: actor, row scope, whitelist and Billing transitions. Scope comes from the session only. */
if (!function_exists('acm_adl_scope_branches')) {
    // shortcut: all ADL accounts = Ocampos 6; upgrade to an admin-editable table when a second ADL area exists
    function acm_adl_scope_branches() {
        return ['OMEG', 'OMOA', 'OGAL', 'OBIC', 'ORMI', 'OFAR'];
    }
}

/* V2.984: Charges New Entry location (H.O | Retail). One rule set for single and bulk save. */
if (!function_exists('acm_ho_departments')) {
    /** Head Office departments => sections (self entry dropped when a group has others; [] = no Section select). */
    function acm_ho_departments() {
        if (!function_exists('ordesk_department_groups')) require_once __DIR__ . '/access.php';
        $out = [];
        foreach (ordesk_department_groups() as $dept => $sections) {
            if (in_array($dept, ['RETAIL', 'ADMIN', 'EXECUTIVE'], true)) continue; // ADMIN = system admin, EXECUTIVE = CEO account only
            $out[$dept] = array_values(array_filter($sections, function ($s) use ($dept) { return $s !== $dept; }));
        }
        return $out;
    }
}

if (!function_exists('acm_retail_areas')) {
    function acm_retail_areas() {
        if (!function_exists('acd_entry_catalog')) require_once __DIR__ . '/charges_entry_catalog.php';
        $areas = [];
        foreach (acd_entry_catalog()['branches'] as $b) $areas[$b['area']] = true;
        $areas = array_diff(array_keys($areas), ['MP', 'FINANCE', 'MARKETING', 'IM', 'ONLINE']);
        natcasesort($areas);
        return array_values($areas);
    }
}

if (!function_exists('acm_resolve_location')) {
    /** Returns ['area','branch','group','company'] (company null = keep posted) or throws Exception with an English message. */
    function acm_resolve_location(array $actor, $location, $dept, $section, $area, $branch, $group, ?array $existing) {
        $location = strtoupper(trim((string)$location));
        $dept = strtoupper(trim((string)$dept));
        $section = strtoupper(trim((string)$section));
        $area = acm_normalize_area_ho($area);
        $branch = strtoupper(trim((string)$branch));
        $group = strtoupper(trim((string)$group));
        if ($location !== 'HO' && $location !== 'RETAIL') throw new Exception('Select a Location.');
        // Old rows keep their stored branch/area unchanged.
        if ($existing && $branch !== '' && $branch === strtoupper(trim((string)$existing['branch_section']))
            && $area === acm_normalize_area_ho($existing['area_ho'])) {
            return ['area' => $area, 'branch' => $branch, 'group' => $group, 'company' => null];
        }
        if ($location === 'HO') {
            if ($actor['kind'] === 'RETAIL') throw new Exception('Branch accounts can only submit charges for their own branch.');
            $depts = acm_ho_departments();
            if (!isset($depts[$dept])) throw new Exception('Select a Department.');
            if ($section !== '' && !in_array($section, $depts[$dept], true)) throw new Exception('Select a valid Section.');
            return ['area' => 'H.O', 'branch' => $section !== '' ? $section : $dept, 'group' => $group, 'company' => null];
        }
        if ($actor['kind'] === 'RETAIL' && $branch !== $actor['branch']) throw new Exception('Branch accounts can only submit charges for their own branch.');
        if (!in_array($area, acm_retail_areas(), true)) throw new Exception('Select an Area.');
        $m = acd_entry_catalog()['branches'][$branch] ?? null;
        if (!$m || $m['area'] !== $area) throw new Exception('Select a Branch from this Area.');
        if ($group !== '' && $group !== $m['group']) throw new Exception('The selected Branch does not belong to this SW / Ocampos group.');
        return ['area' => $m['area'], 'branch' => $branch, 'group' => $m['group'], 'company' => acm_normalize_company($m['company'])];
    }
}

if (!function_exists('acm_actor')) {
    /** section = stored users.department; dept = its parent group from ordesk_department_sections() (or itself when it is a parent/standalone). */
    function acm_actor() {
        $uid = intval($_SESSION['user_id'] ?? 0);
        $role = ordesk_effective_role();
        $section = ordesk_current_department();
        $parent = $section;
        foreach (ordesk_department_sections() as $group => $sections) {
            if ($group !== $section && in_array($section, $sections, true)) { $parent = $group; break; }
        }
        // V2.686: TC = MANAGER for team checks. John 2026-12-28: Accounting Staff = TC.
        $manager = $section !== '' && ($role === 'MANAGER' || ($role === 'STAFF' && $section === 'ACCOUNTING'));
        $a = ['kind' => '', 'uid' => $uid, 'email' => trim((string)($_SESSION['email'] ?? '')), 'dept' => $parent, 'section' => $section,
            'branch' => ordesk_current_branch(), 'manager' => $manager, 'dept_manager' => $manager && $parent === $section];
        if ($uid <= 0 || ordesk_raw_role() === 'HR') return $a; // HR role has no Charges module
        if (ordesk_raw_role() === 'ADMIN') $a['kind'] = 'ADMIN';
        elseif (in_array($role, ['STAFF', 'MANAGER'], true) && ($section === 'AUDIT' || ordesk_parent_manager_covers(['AUDIT'])) && ordesk_can_access_module('CHARGES_MONITORING')) $a['kind'] = 'AUDIT';
        elseif (ordesk_is_billing_team()) $a['kind'] = 'BILLING';
        elseif (ordesk_is_adl_team()) $a['kind'] = 'ADL';
        elseif (ordesk_is_branch_user()) $a['kind'] = 'RETAIL';
        elseif ($manager) $a['kind'] = $a['dept_manager'] ? 'DEPT_MANAGER' : 'SECTION_MANAGER';
        else $a['kind'] = 'STAFF';
        return $a;
    }
}

if (!function_exists('acm_scope_where')) {
    function acm_scope_where($conn, array $a, $alias = 'c') {
        $c = $alias === '' ? '' : $alias . '.';
        $q = function ($v) use ($conn) { return "'" . mysqli_real_escape_string($conn, (string)$v) . "'"; };
        $kind = $a['kind'] ?? '';
        if ($kind === 'ADMIN') return '1=1';
        // A Draft is private: only its author (and System Admin, above) sees it.
        $noDraft = "(COALESCE({$c}billing_status,'')<>'DRAFT' OR {$c}created_by=" . intval($a['uid'] ?? 0) . ')';
        switch ($kind) {
            case 'AUDIT': case 'BILLING': return $noDraft;
            case 'ADL': return "({$c}branch_section IN ('" . implode("','", acm_adl_scope_branches()) . "') AND {$noDraft})";
            case 'DEPT_MANAGER': return "({$c}submitter_department=" . $q($a['dept']) . " AND {$noDraft})";
            case 'SECTION_MANAGER':
                // Accounting Staff are in this scope too (2026-12-28): keep their own old/unstamped rows visible.
                $own = $a['section'] === 'ACCOUNTING' ? " OR {$c}created_by=" . intval($a['uid']) : '';
                return "((({$c}submitter_department=" . $q($a['dept']) . " AND {$c}submitter_section=" . $q($a['section']) . "){$own}) AND {$noDraft})";
            case 'RETAIL': return "(({$c}submitter_branch=" . $q($a['branch']) . " OR ({$c}branch_section=" . $q($a['branch']) . ' AND ' . acm_counted_sql($c === '' ? '' : rtrim($c, '.'), false) . ")) AND {$noDraft})";
            case 'STAFF': return "{$c}created_by=" . intval($a['uid']);
        }
        return '1=0';
    }
}

if (!function_exists('acm_counted_sql')) {
    /**
     * THE dashboard counting rule (John 2026-12-02, V2.1003): a charge counts the moment it is SUBMITTED to Billing (not after Receive).
     * Counted: NULL (legacy), SUBMITTED, PENDING_LINK ("For Receiving" Employee copy), RECEIVED, APPROVED.
     * Not counted: DRAFT (private), RETURNED (back with the submitter), CANCELLED (withdrawn), and a charge whose Charges Status is CANCEL.
     * $totals=false drops only the CANCEL test: the RETAIL visibility gate must still list a cancelled charge, just not total it.
     */
    function acm_counted_sql($alias = 'c', $totals = true) {
        $c = $alias === '' ? '' : $alias . '.';
        return "({$c}billing_status IS NULL OR {$c}billing_status IN ('SUBMITTED','PENDING_LINK','RECEIVED','APPROVED'))" . ($totals ? " AND COALESCE({$c}charge_status,'')<>'CANCEL'" : '');
    }
}

if (!function_exists('acm_charge_status_options')) {
    /**
     * Charges Status choices (V2.1004: no Reversal here; a reversal is the Audit-only "Reverse" action, status REVERSED, amount stays positive).
     * CANCEL: amount stays positive but acm_counted_sql leaves it out of totals; the record is still listed in Records.
     * A legacy stored REVERSAL value stays readable via acm_charge_status_clean/select but is no longer offered.
     */
    function acm_charge_status_options() { return ['COMPLETED' => 'Completed', 'CANCEL' => 'Cancel']; }
}

if (!function_exists('acm_charge_status_clean')) {
    /** Server whitelist: blank -> COMPLETED; a legacy value is accepted only when it is the record's own saved value. null = invalid. */
    function acm_charge_status_clean($value, $legacy = '') {
        $v = strtoupper(trim((string)$value));
        if ($v === '') return 'COMPLETED';
        return (isset(acm_charge_status_options()[$v]) || $v === strtoupper(trim((string)$legacy))) ? $v : null;
    }
}

if (!function_exists('acm_charge_status_select')) {
    /** The Charges Status dropdown (New Entry, Edit); a legacy saved value stays selectable. */
    function acm_charge_status_select($current, $id = '') {
        $cur = strtoupper(trim((string)$current));
        if ($cur === '') $cur = 'COMPLETED';
        $opts = acm_charge_status_options();
        if (!isset($opts[$cur])) $opts[$cur] = $cur;
        $html = '<select' . ($id !== '' ? ' id="' . acm_h($id) . '"' : '') . ' name="charge_status">';
        foreach ($opts as $v => $label) $html .= '<option value="' . acm_h($v) . '"' . ($v === $cur ? ' selected' : '') . '>' . acm_h($label) . '</option>';
        return $html . '</select>';
    }
}

if (!function_exists('acm_is_own_draft')) {
    /** A billing-DRAFT charge its author (or System Admin) may still edit and submit. */
    function acm_is_own_draft(array $a, array $row) {
        return strtoupper((string)($row['billing_status'] ?? '')) === 'DRAFT'
            && (($a['kind'] ?? '') === 'ADMIN' || intval($row['created_by'] ?? 0) === intval($a['uid'] ?? 0));
    }
}

if (!function_exists('acm_actor_can')) {
    /** Views + POST actions per kind. Audit/Admin keep every existing action; anything not listed is denied for everyone else. */
    function acm_actor_can(array $a, $what) {
        $k = (string)($a['kind'] ?? '');
        if ($k === '') return false;
        if (in_array($what, ['billing', 'billing_receive', 'billing_return', 'billing_approve', 'billing_approve_noar'], true)) return in_array($k, ['ADMIN', 'BILLING'], true);
        if ($k === 'ADMIN' || $k === 'AUDIT') return true;
        $submit = ['entry', 'save_record', 'billing_resubmit', 'billing_withdraw', 'ar_download'];
        $map = [
            'BILLING' => ['dashboard', 'records', 'ar_download'],
            'ADL' => ['dashboard', 'records', 'ar_download'],
            'DEPT_MANAGER' => array_merge($submit, ['records']),
            'SECTION_MANAGER' => array_merge($submit, ['records']),
            'RETAIL' => array_merge($submit, ['records']),
            'STAFF' => array_merge($submit, ['my']),
        ];
        return in_array($what, $map[$k] ?? [], true);
    }
}

if (!function_exists('acm_is_submitter')) {
    /** Creator, same retail branch, or a MANAGER/TC of the same department (+ section unless a department manager). */
    function acm_is_submitter(array $a, array $row) {
        if (($a['kind'] ?? '') === 'ADMIN') return true;
        if (intval($row['created_by'] ?? 0) === intval($a['uid'])) return true;
        if (($a['kind'] ?? '') === 'RETAIL') return $a['branch'] !== '' && strtoupper((string)($row['submitter_branch'] ?? '')) === $a['branch'];
        return !empty($a['manager']) && (string)($row['submitter_department'] ?? '') === $a['dept']
            && (!empty($a['dept_manager']) || (string)($row['submitter_section'] ?? '') === $a['section']);
    }
}

if (!function_exists('acm_can_reverse')) {
    /** Audit "Reverse" applies to any SUBMITTED charge (Submitted/Received/Approved, or a legacy Posted/Closed row): not Draft, Returned, Cancelled or already Reversed. */
    function acm_can_reverse(array $row) {
        $st = strtoupper((string)($row['status'] ?? ''));
        $bs = strtoupper((string)($row['billing_status'] ?? ''));
        if (in_array($bs, ['SUBMITTED', 'RECEIVED', 'APPROVED'], true)) return in_array($st, ['DRAFT', 'POSTED', 'CLOSED'], true);
        return $bs === '' && in_array($st, ['POSTED', 'CLOSED'], true);
    }
}

if (!function_exists('acm_get_record')) {
    /** One charge row; $scope = acm_scope_where() so a guessed id outside the actor's scope returns null. */
    function acm_get_record($conn, $id, $scope = '1=1') {
        $id = intval($id);
        $rows = acm_rows($conn, "SELECT c.*, COALESCE(s.settled_amount,0) settled_amount,
            GREATEST(CASE WHEN c.charge_amount > 0 AND c.status NOT IN ('CANCELLED','REVERSED') THEN c.charge_amount-COALESCE(s.settled_amount,0) ELSE 0 END,0) outstanding_amount
            FROM audit_charge_monitoring c
            LEFT JOIN (SELECT charge_id, SUM(amount) settled_amount FROM audit_charge_monitoring_settlements GROUP BY charge_id) s ON s.charge_id=c.id
            WHERE c.id={$id} AND ({$scope}) LIMIT 1");
        if (!$rows) return null;
        $rows = acm_apply_company_mapping($conn, $rows);
        return $rows[0] ?? null;
    }
}

if (!function_exists('acm_billing_transition')) {
    /**
     * Billing flow state change in one locked transaction. Throws on deny (code 403), bad state, bad reason or bad AR fields. Returns the old row.
     * $arFields (approve only): pay_mode, ref_no, id_no, uom (array by item index). Approve generates the AR docx.
     */
    function acm_billing_transition($conn, array $a, $action, $recordId, $reason = '', array $arFields = []) {
        $flow = [
            'billing_receive' => [['SUBMITTED'], 'RECEIVED'],
            'billing_return' => [['SUBMITTED', 'RECEIVED'], 'RETURNED'],
            'billing_approve' => [['RECEIVED'], 'APPROVED'],
            'billing_approve_noar' => [['RECEIVED'], 'APPROVED'], // AR is optional: approve and post without generating one
            'billing_resubmit' => [['RETURNED'], 'SUBMITTED'],
            'billing_withdraw' => [['SUBMITTED', 'RETURNED'], 'CANCELLED'],
        ];
        if (!isset($flow[$action]) || !acm_actor_can($a, $action)) throw new RuntimeException('You are not allowed to do this.', 403);
        [$from, $to] = $flow[$action];
        $reason = trim((string)$reason);
        $needsReason = in_array($action, ['billing_return', 'billing_withdraw'], true);
        if ($needsReason && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) throw new InvalidArgumentException('Enter a reason of 5 to 500 characters.');
        $q = function ($v) use ($conn) { return "'" . mysqli_real_escape_string($conn, (string)$v) . "'"; };
        $ar = [];
        mysqli_begin_transaction($conn);
        try {
            $id = acd_lock($conn, intval($recordId));
            $row = acm_get_record($conn, $id, acm_scope_where($conn, $a));
            if (!$row) throw new InvalidArgumentException('Charge record not found.');
            $old = (string)($row['billing_status'] ?? '');
            if (!in_array($old, $from, true)) throw new InvalidArgumentException('This charge is no longer ' . strtolower(implode(' or ', $from)) . '. Reload the record.');
            if (in_array($action, ['billing_resubmit', 'billing_withdraw'], true) && !acm_is_submitter($a, $row)) throw new RuntimeException('Only the submitter can do this.', 403);
            $isApprove = $action === 'billing_approve' || $action === 'billing_approve_noar';
            if ($isApprove && (string)$row['status'] !== 'DRAFT') throw new InvalidArgumentException('Only Draft charges can be approved.');
            $arNo = '';
            if ($action === 'billing_approve') {
                $s = function ($v) { return is_scalar($v) ? trim((string)$v) : ''; };
                $f = ['pay_mode' => $s($arFields['pay_mode'] ?? ''), 'ref_no' => $s($arFields['ref_no'] ?? ''), 'id_no' => $s($arFields['id_no'] ?? ''), 'uom' => []];
                if ($f['pay_mode'] === '' || mb_strlen($f['pay_mode']) > 60) throw new InvalidArgumentException('Enter the Mode of payment (up to 60 characters).');
                if (mb_strlen($f['ref_no']) > 80) throw new InvalidArgumentException('Reference No must be 80 characters or fewer.');
                if (mb_strlen($f['id_no']) > 30) throw new InvalidArgumentException('ID No. must be 30 characters or fewer.');
                foreach ((array)($arFields['uom'] ?? []) as $i => $u) {
                    $u = $s($u);
                    if (mb_strlen($u) > 10) throw new InvalidArgumentException('UOM must be 10 characters or fewer.');
                    $f['uom'][intval($i)] = $u === '' ? 'PC' : $u;
                }
                $f['received_from'] = trim((string)($row['employee_name'] ?? '')) !== '' ? trim((string)$row['employee_name']) : trim((string)($row['branch_section'] ?? ''));
                if ($f['received_from'] === '') throw new InvalidArgumentException('Enter the employee name or branch/section before approving.');
                if (!function_exists('aci_load')) require_once __DIR__ . '/charges_items.php';
                $items = aci_load($conn, $id);
                if ($items && array_sum(array_map(function ($it) { return (int)round((float)$it['amount'] * 100); }, $items)) !== (int)round((float)$row['charge_amount'] * 100)) {
                    throw new InvalidArgumentException('Item totals do not match the charge amount. Return the charge for correction.');
                }
                $co = acm_ar_company();
                $arNo = (string)($row['ar_no'] ?? '') !== '' ? (string)$row['ar_no'] : str_pad((string)acm_ar_next_no($conn, $co['key']), 4, '0', STR_PAD_LEFT);
                $u = acm_rows($conn, 'SELECT full_name FROM users WHERE id=' . intval($a['uid']) . ' LIMIT 1');
                $f['signed_by'] = trim((string)($u[0]['full_name'] ?? '')) !== '' ? trim((string)$u[0]['full_name']) : (string)$a['email'];
                $ar = [acm_ar_generate($row, $items, $arNo, $f)];
            }
            $set = "billing_status='{$to}', billing_by=" . intval($a['uid']) . ', billing_at=NOW()';
            if ($needsReason) $set .= ', billing_reason=' . $q($reason);
            if ($action === 'billing_resubmit') $set .= ', resubmit_count=resubmit_count+1';
            if ($action === 'billing_withdraw') $set .= ", status='CANCELLED'";
            if ($isApprove) $set .= ", status='POSTED', posted_by=" . intval($a['uid']) . ', posted_by_email=' . $q($a['email']) . ', posted_at=NOW()';
            if ($ar) $set .= ', ar_path=' . $q($ar[0]['path']) . ', ar_name=' . $q($ar[0]['original_name']) . ', ar_no=' . $q($arNo)
                . ', ar_company=' . $q($co['name']) . ', ar_payment_mode=' . $q($f['pay_mode']) . ', ar_reference_no=' . ($f['ref_no'] === '' ? 'NULL' : $q($f['ref_no']));
            if (!mysqli_query($conn, "UPDATE audit_charge_monitoring SET {$set} WHERE id={$id} AND billing_status=" . $q($old)) || mysqli_affected_rows($conn) !== 1) {
                throw new RuntimeException('This charge was changed by someone else. Reload and try again.');
            }
            $logAction = strtoupper($action);
            $note = $needsReason ? $reason : ($ar ? 'AR ' . $arNo . ' generated' . ($f['id_no'] !== '' ? ' ID No. ' . $f['id_no'] : '') : '');
            acd_log($conn, $id, $row['record_no'], $logAction, $old, $to, $note, intval($a['uid']), $a['email']);
            acd_sync($conn, $id, intval($a['uid']), $a['email'], $logAction); // linked Employee copy follows every step (received = counted, return = uncounted)
            if (!mysqli_commit($conn)) throw new RuntimeException('Unable to save the Billing update.');
        } catch (Throwable $e) {
            @mysqli_rollback($conn);
            foreach ($ar as $file) @unlink(__DIR__ . '/../' . $file['path']);
            throw $e;
        }
        return $row;
    }
}

if (!function_exists('acm_ar_company')) {
    /** The one AR issuer (John 2026-11-28): Billing's company, whatever the charge's company field says. */
    function acm_ar_company() {
        return ['key' => '2LOG', 'name' => '2 L.O.G., INC.', 'addr1' => '1406 Robinson Equitable Tower', 'addr2' => 'ADB Ave. cor Poveda Road',
            'addr3' => 'Ortigas Pasig City', 'tel' => 'Tel No: 86340097', 'tin' => 'TIN: 204-958-529-000'];
    }

    /** 12% VAT-inclusive split of gross cents: [net, vat], half-up net. */
    function acm_ar_vat_split(int $g) {
        $net = intdiv($g * 100 + 56, 112);
        return [$net, $g - $net];
    }

    /** Template path; $set overrides it (test seam for check.php). */
    function acm_ar_template_path($set = null) {
        static $path = null;
        if ($set !== null) $path = $set === '' ? null : $set;
        return $path ?? __DIR__ . '/../templates/ar_template.docx';
    }

    /** Next AR number for $key; runs inside the caller's transaction, so a rollback restores the counter. */
    function acm_ar_next_no($conn, $key) {
        $k = mysqli_real_escape_string($conn, (string)$key);
        if (!mysqli_query($conn, "INSERT INTO audit_charge_ar_sequences (company_key,last_no) VALUES ('{$k}', LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_no=LAST_INSERT_ID(last_no+1)")) {
            throw new RuntimeException('Unable to reserve the AR number. Please try again.');
        }
        $r = acm_rows($conn, 'SELECT LAST_INSERT_ID() n');
        return intval($r[0]['n'] ?? 0);
    }

    /** Writes the AR docx under private_storage/charge_billing; any failure throws only the safe message. */
    function acm_ar_generate(array $row, array $lines, string $arNo, array $f) {
        $tmp = '';
        $dest = '';
        try {
            if (!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive extension missing');
            $tpl = acm_ar_template_path();
            if (!is_file($tpl)) throw new RuntimeException('template missing: ' . $tpl);
            $money = function ($c) { return number_format($c / 100, 2); };
            $cents = function ($v) { return (int)round((float)$v * 100); };
            $qty = function ($v) { $v = (float)$v; return $v == floor($v) ? number_format($v, 0) : number_format($v, 2); };
            if (!$lines) {
                $amt = $cents($row['charge_amount'] ?? 0);
                $qn = (float)($row['quantity'] ?? 0);
                $lines = [['quantity' => $qn, 'code' => $row['code'] ?? '', 'particular' => $row['particular'] ?? '', 'unit_price' => $qn > 0 ? $amt / 100 / $qn : $amt / 100, 'amount' => $amt / 100]];
            }
            $rows = [];
            $gross = 0;
            foreach (array_values($lines) as $i => $it) {
                $sr = !array_key_exists('unit_price', $it) || $it['unit_price'] === null;
                $desc = $sr && trim((string)($it['code_negative'] ?? '')) !== '' ? trim($it['code_negative'] . ' / ' . ($it['code_positive'] ?? '')) : trim(($it['code'] ?? '') . ' ' . ($it['particular'] ?? ''));
                $total = $cents($it['amount'] ?? 0);
                $gross += $total;
                $rows[] = ['{{I_NO}}' => ($i + 1) . '.', '{{I_QTY}}' => $qty($it['quantity'] ?? 0), '{{I_UOM}}' => $f['uom'][$i] ?? 'PC', '{{I_DESC}}' => $desc,
                    '{{I_PRICE}}' => $sr ? '' : $money($cents($it['unit_price'])), '{{I_TOTAL}}' => $money($total)];
            }
            [$net, $vat] = acm_ar_vat_split($gross);
            $co = acm_ar_company();
            $tokens = ['{{CO_NAME}}' => $co['name'], '{{CO_ADDR1}}' => $co['addr1'], '{{CO_ADDR2}}' => $co['addr2'], '{{CO_ADDR3}}' => $co['addr3'],
                '{{CO_TEL}}' => $co['tel'], '{{CO_TIN}}' => $co['tin'], '{{AR_NO}}' => $arNo, '{{AR_DATE}}' => date('F j, Y'),
                '{{RECEIVED_FROM}}' => $f['received_from'], '{{AMOUNT}}' => '(Php ' . $money($gross) . ')', '{{PAY_MODE}}' => $f['pay_mode'],
                '{{REF_NO}}' => $f['ref_no'], '{{TOTAL}}' => $money($gross), '{{NET_OF_VAT}}' => $money($net), '{{VAT}}' => $money($vat),
                '{{AMOUNT_DUE}}' => $money($gross), '{{SIGNED_BY}}' => $f['signed_by'], '{{SIGNER_ID}}' => $f['id_no'] !== '' ? ' - ID No. ' . $f['id_no'] : ''];
            $esc = function (array $t) { return array_map('acm_xml_escape', $t); };
            $tmp = tempnam(sys_get_temp_dir(), 'ar');
            if ($tmp === false || !copy($tpl, $tmp)) throw new RuntimeException('temp copy failed');
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) throw new RuntimeException('zip open failed');
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false) throw new RuntimeException('document.xml missing');
            $xml = preg_replace_callback('#<w:tr\b(?:(?!</w:tr>).)*?\{\{I_NO\}\}.*?</w:tr>#s', function ($m) use ($rows, $esc) {
                $out = '';
                foreach ($rows as $r) $out .= strtr($m[0], $esc($r));
                return $out;
            }, $xml, 1, $n);
            if ($n !== 1) throw new RuntimeException('item row not found in template');
            $xml = strtr($xml, $esc($tokens));
            if (!$zip->addFromString('word/document.xml', $xml) || !$zip->close()) throw new RuntimeException('zip write failed');
            if (!function_exists('ordesk_ensure_upload_dir')) require_once __DIR__ . '/upload.php';
            $rel = 'private_storage/charge_billing/' . date('Y/m') . '/' . bin2hex(random_bytes(18)) . '.docx';
            ordesk_ensure_upload_dir(dirname(__DIR__ . '/../' . $rel));
            $dest = __DIR__ . '/../' . $rel;
            if (!@rename($tmp, $dest) && !copy($tmp, $dest)) throw new RuntimeException('store failed');
            if (is_file($tmp)) @unlink($tmp);
            return ['path' => $rel, 'original_name' => 'AR-' . $arNo . ' ' . (string)($row['record_no'] ?? '') . '.docx'];
        } catch (Throwable $e) {
            error_log('charges_ar: ' . $e->getMessage());
            if ($tmp !== '' && $tmp !== false && is_file($tmp)) @unlink($tmp);
            if ($dest !== '' && is_file($dest)) @unlink($dest);
            throw new RuntimeException('Unable to create the Acknowledgement Receipt. The charge was not approved. Please try again.');
        }
    }
}

if (!function_exists('acm_rows')) {
    function acm_rows($conn, $sql) {
        $rows = [];
        $result = mysqli_query($conn, $sql);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
        }
        return $rows;
    }
}

if (!function_exists('acm_count')) {
    function acm_count($conn, $sql) {
        $result = mysqli_query($conn, $sql);
        if (!$result) return 0;
        $row = mysqli_fetch_assoc($result);
        return intval($row['total'] ?? 0);
    }
}

if (!function_exists('acm_number')) {
    function acm_number($value, $decimals = 2) {
        $value = (float)$value;
        if (abs($value - round($value)) < 0.00001) return number_format($value, 0);
        return number_format($value, $decimals);
    }
}

if (!function_exists('acm_money')) {
    function acm_money($value) {
        return '₱' . number_format((float)$value, 2);
    }
}

if (!function_exists('acm_date_value')) {
    function acm_date_value($value) {
        $value = trim((string)$value);
        if ($value === '') return null;

        if (is_numeric($value)) {
            $serial = (float)$value;
            if ($serial > 20000 && $serial < 80000) {
                $timestamp = (int)round(($serial - 25569) * 86400);
                return gmdate('Y-m-d', $timestamp);
            }
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})-(\d{1,2})\/(\d{4})$/', $value, $match)) {
            $month = intval($match[1]);
            $day = intval($match[2]);
            $year = intval($match[4]);
            if (checkdate($month, $day, $year)) return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        $formats = ['Y-m-d', 'm/d/Y', 'n/j/Y', 'm-d-Y', 'n-j-Y', 'd/m/Y'];
        foreach ($formats as $format) {
            $date = DateTime::createFromFormat('!' . $format, $value);
            if ($date && $date->format($format) === $value) return $date->format('Y-m-d');
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }
}

/* PATCH V2 346: 2025 source-company reconciliation.
 * The verified workbook uses "CRYSSOBERYL VENTURES INC" while the Audit
 * Company master stores "CRYSSOBERYL VENTURES, INC.". Canonicalize those
 * punctuation variants so the valid 2025 Employee and SR rows are not rejected.
 */
if (!function_exists('acm_normalize_company')) {
    function acm_normalize_company($value) {
        $value = strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value)));
        $map = [
            'CORTONA TRADING CORPORATION' => 'CORTONA TRADING CORP',
            'CORTONA TRADINGS CORPORATION' => 'CORTONA TRADING CORP',
            'CORTONAT TRADING CORP' => 'CORTONA TRADING CORP',
            '2LOG' => '2LOG INC',
            '2 L.O.G. INC.' => '2LOG INC',
            '2 L.O.G. INC' => '2LOG INC',
            '2 L.O.G INC.' => '2LOG INC',
            'OCAMPOS VENTURES INC' => "OCAMPO'S VENTURES INC",
            "OCAMPO'S VENTURES, INC." => "OCAMPO'S VENTURES INC",
            "OCAMPO'S VENTURES" => "OCAMPO'S VENTURES INC",
            'CRYSSOBERYL VENTURES INC' => 'CRYSSOBERYL VENTURES, INC.',
            'CRYSSOBERYL VENTURES INC.' => 'CRYSSOBERYL VENTURES, INC.',
            'CRYSSOBERYL VENTURES, INC' => 'CRYSSOBERYL VENTURES, INC.',
            'VICENZA' => 'VICENZA TRADING CORP'
        ];
        return $map[$value] ?? $value;
    }
}

if (!function_exists('acm_month_number')) {
    function acm_month_number($value) {
        $value = strtoupper(trim((string)$value));
        if ($value === '') return 0;
        if (ctype_digit($value)) {
            $month = intval($value);
            return ($month >= 1 && $month <= 12) ? $month : 0;
        }
        $months = [
            'JANUARY' => 1, 'FEBRUARY' => 2, 'MARCH' => 3, 'APRIL' => 4,
            'MAY' => 5, 'JUNE' => 6, 'JULY' => 7, 'AUGUST' => 8,
            'SEPTEMBER' => 9, 'OCTOBER' => 10, 'NOVEMBER' => 11, 'DECEMBER' => 12
        ];
        return $months[$value] ?? 0;
    }
}

if (!function_exists('acm_month_name')) {
    function acm_month_name($month) {
        $month = intval($month);
        return ($month >= 1 && $month <= 12) ? strtoupper(date('F', mktime(0, 0, 0, $month, 1))) : '';
    }
}

if (!function_exists('acm_period_from_values')) {
    function acm_period_from_values($dateValue, $yearValue = 0, $monthValue = 0) {
        $date = acm_date_value($dateValue);
        $year = intval($yearValue);
        $month = acm_month_number($monthValue);

        if ($date !== null) {
            $year = intval(substr($date, 0, 4));
            $month = intval(substr($date, 5, 2));
        }

        if ($year < 2000 || $year > 2100) $year = intval(date('Y'));
        if ($month < 1 || $month > 12) $month = intval(date('n'));
        $quarter = (int)ceil($month / 3);

        return [$date, $year, $month, $quarter];
    }
}

if (!function_exists('acm_period_from_excel_values')) {
    function acm_period_from_excel_values($dateValue, $yearValue = 0, $monthValue = 0) {
        /*
         * Excel YEAR/MONTH are reporting fields and are authoritative when present.
         * DATE remains the transaction date. Only use DATE to fill a missing period.
         * This prevents a valid workbook month (for example AUGUST) from being moved
         * to another quarter because the inventory date happened in JUNE.
         */
        $date = acm_date_value($dateValue);
        $year = intval($yearValue);
        $month = acm_month_number($monthValue);

        if (($year < 2000 || $year > 2100) && $date !== null) $year = intval(substr($date, 0, 4));
        if (($month < 1 || $month > 12) && $date !== null) $month = intval(substr($date, 5, 2));

        if ($year < 2000 || $year > 2100) $year = 0;
        if ($month < 1 || $month > 12) $month = 0;
        $quarter = $month > 0 ? (int)ceil($month / 3) : 0;
        return [$date, $year, $month, $quarter];
    }
}

if (!function_exists('acm_record_prefix')) {
    function acm_record_prefix($category) {
        $prefixes = [
            'EMPLOYEE' => 'ECHG', 'LOST_PRODUCT' => 'LOST', 'SR' => 'SR',
            'ACCOUNTABILITY' => 'ACCT', 'SERVICES' => 'SERV', 'OTHER_CHARGES' => 'OTHR'
        ];
        return $prefixes[$category] ?? 'CHG';
    }
}

if (!function_exists('acm_import_record_no')) {
    function acm_import_record_no($category, $importHash, $sourceRow) {
        return acm_record_prefix($category) . '-IMP-' . date('Ymd') . '-' . strtoupper(substr((string)$importHash, 0, 10)) . '-' . intval($sourceRow);
    }
}

if (!function_exists('acm_record_no')) {
    function acm_record_no($conn, $category) {
        $prefix = acm_record_prefix($category);
        do {
            $recordNo = $prefix . '-' . date('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            $safe = mysqli_real_escape_string($conn, $recordNo);
            $exists = acm_count($conn, "SELECT COUNT(*) AS total FROM audit_charge_monitoring WHERE record_no = '{$safe}'");
        } while ($exists > 0);
        return $recordNo;
    }
}

if (!function_exists('acm_log')) {
    function acm_log($conn, $chargeId, $recordNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
        $stmt = mysqli_prepare($conn, "INSERT INTO audit_charge_monitoring_logs (charge_id, record_no, action, old_status, new_status, details, user_id, user_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isssssis', $chargeId, $recordNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('acm_save_attachment')) {
    function acm_save_attachment($fieldName, $existingPath = '', $existingName = '') {
        if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) {
            return [$existingPath, $existingName];
        }
        $file = $_FILES[$fieldName];
        $info = ordesk_validate_uploaded_file($file['tmp_name'], $file['name'], $file['size'], $file['error'], 'Charge attachment');
        if (!$info) return [$existingPath, $existingName];
        $dir = __DIR__ . '/../uploads/audit_charge_monitoring';
        ordesk_ensure_upload_dir($dir);
        $safeName = 'CHARGE-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $info['extension'];
        $target = $dir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new Exception('Unable to save charge attachment.');
        return ['uploads/audit_charge_monitoring/' . $safeName, $info['original_name']];
    }
}

if (!function_exists('acm_import_hash')) {
    function acm_import_hash($payload) {
        $parts = [
            $payload['category'] ?? '', $payload['detail_category'] ?? '', $payload['negative_category'] ?? '', $payload['positive_category'] ?? '',
            $payload['transaction_date'] ?? '', $payload['report_year'] ?? '', $payload['report_month'] ?? '', $payload['branch_section'] ?? '', $payload['control_no'] ?? '',
            $payload['employee_code'] ?? '', $payload['employee_name'] ?? '', $payload['code'] ?? '',
            $payload['code_negative'] ?? '', $payload['code_positive'] ?? '', $payload['particular'] ?? '',
            $payload['quantity'] ?? '', $payload['qty_negative'] ?? '', $payload['qty_positive'] ?? '',
            $payload['charge_amount'] ?? ''
        ];
        $normalized = array_map(function ($value) {
            $value = strtoupper(trim((string)$value));
            return preg_replace('/\s+/', ' ', $value);
        }, $parts);
        return hash('sha256', implode('|', $normalized));
    }
}



if (!function_exists('acm_import_identifier')) {
    function acm_import_identifier($value) {
        $value = strtoupper(trim((string)$value));
        $value = preg_replace('/\s+/', ' ', $value);
        if (in_array($value, ['', 'N/A', 'NA', 'NONE', '-', '--', 'NOT APPLICABLE'], true)) return '';
        return $value;
    }
}

if (!function_exists('acm_import_identity')) {
    function acm_import_identity($payload, $sourceSheet = '', $sourceRow = 0) {
        /*
         * Stable business identity for safe re-imports.
         *
         * Mutable values such as Amount, Employee Status, Company label, remarks,
         * and date are intentionally NOT the primary identity because those fields
         * may be corrected in Excel and should overwrite the same ORDESK record.
         *
         * The source Sheet/Row is used only as a final fallback for rows that do
         * not have enough business identifiers.
         */
        $category = strtoupper(trim((string)($payload['category'] ?? '')));
        $year = intval($payload['report_year'] ?? 0);
        $control = strtoupper(trim((string)($payload['control_no'] ?? '')));
        $branch = strtoupper(trim((string)($payload['branch_section'] ?? '')));
        $business = strtoupper(trim((string)($payload['business_group'] ?? '')));

        $parts = [$category, $year, $control, $branch, $business];

        $forceSourcePosition = false;
        if ($category === 'EMPLOYEE') {
            $employeeCode = acm_import_identifier($payload['employee_code'] ?? '');
            $employeeName = acm_import_identifier($payload['employee_name'] ?? '');
            if ($employeeCode !== '') {
                $parts[] = 'EMP:' . $employeeCode;
            } elseif ($employeeName !== '') {
                $parts[] = 'NAME:' . $employeeName;
            } else {
                // Unassigned/N/A Employee rows can legitimately appear more than
                // once under the same Control No. (for example +350 and -350).
                // Workbook position is the only safe identity for those rows.
                $parts[] = 'EMP:UNASSIGNED';
                $forceSourcePosition = true;
            }
        } elseif ($category === 'SR') {
            $parts[] = 'NEG:' . strtoupper(trim((string)($payload['code_negative'] ?? '')));
            $parts[] = 'POS:' . strtoupper(trim((string)($payload['code_positive'] ?? '')));
            $parts[] = 'NCAT:' . strtoupper(trim((string)($payload['negative_category'] ?? '')));
            $parts[] = 'PCAT:' . strtoupper(trim((string)($payload['positive_category'] ?? '')));
        } elseif ($category === 'ACCOUNTABILITY') {
            $particular = strtoupper(trim((string)($payload['particular'] ?? '')));
            $code = strtoupper(trim((string)($payload['code'] ?? '')));
            $parts[] = 'ITEM:' . ($code !== '' ? $code : preg_replace('/\s+/', ' ', $particular));
            $parts[] = 'DETAIL:' . strtoupper(trim((string)($payload['detail_category'] ?? '')));
        } else {
            $code = strtoupper(trim((string)($payload['code'] ?? '')));
            $particular = strtoupper(trim((string)($payload['particular'] ?? '')));
            $parts[] = 'ITEM:' . ($code !== '' ? $code : preg_replace('/\s+/', ' ', $particular));
            $parts[] = 'DETAIL:' . strtoupper(trim((string)($payload['detail_category'] ?? '')));
        }

        $meaningful = array_filter($parts, function($value) {
            $value = trim((string)$value);
            if ($value === '' || $value === '0') return false;
            return !preg_match('/^(EMP:|NAME:|NEG:|POS:|NCAT:|PCAT:|ITEM:|DETAIL:)$/', $value);
        });

        // The source workbook row is part of the primary identity whenever it
        // is available. This guarantees that two legitimate rows which happen to
        // share the same business values are both preserved. Re-importing the same
        // workbook updates that exact row; if rows move, exact-hash and unique
        // business fallback matching below can still recover the existing record.
        $sheet = acm_normalize_sheet_name($sourceSheet);
        if ($sheet !== '' && intval($sourceRow) > 0) {
            $parts[] = 'SOURCE:' . $sheet . ':' . intval($sourceRow);
        } elseif ($forceSourcePosition || count($meaningful) < 4) {
            $parts[] = 'SOURCE:UNKNOWN:0';
        }

        $normalized = array_map(function($value) {
            $value = strtoupper(trim((string)$value));
            return preg_replace('/\s+/', ' ', $value);
        }, $parts);

        return hash('sha256', implode('|', $normalized));
    }
}


if (!function_exists('acm_import_fallback_identity')) {
    function acm_import_fallback_identity($payload) {
        $category = strtoupper(trim((string)($payload['category'] ?? '')));
        $year = intval($payload['report_year'] ?? 0);
        $control = strtoupper(trim((string)($payload['control_no'] ?? '')));
        if ($category === '' || $year <= 0 || $control === '') return '';

        $parts = [$category, $year, $control];
        if ($category === 'EMPLOYEE') {
            $employeeCode = acm_import_identifier($payload['employee_code'] ?? '');
            $employeeName = acm_import_identifier($payload['employee_name'] ?? '');
            if ($employeeCode !== '') {
                $parts[] = 'EMP:' . $employeeCode;
            } elseif ($employeeName !== '') {
                $parts[] = 'NAME:' . $employeeName;
            } else {
                // Unassigned/N/A Employee rows can legitimately appear more than
                // once under the same Control No. Their stable primary identity
                // includes source Sheet/Row, so a branch-agnostic fallback would
                // incorrectly collapse separate rows. Disable fallback matching.
                return '';
            }
        } elseif ($category === 'SR') {
            $parts[] = 'NEG:' . strtoupper(trim((string)($payload['code_negative'] ?? '')));
            $parts[] = 'POS:' . strtoupper(trim((string)($payload['code_positive'] ?? '')));
        } else {
            $code = strtoupper(trim((string)($payload['code'] ?? '')));
            $particular = strtoupper(trim((string)($payload['particular'] ?? '')));
            $parts[] = 'ITEM:' . ($code !== '' ? $code : preg_replace('/\s+/', ' ', $particular));
        }

        return hash('sha256', implode('|', array_map(function($value) {
            return preg_replace('/\s+/', ' ', strtoupper(trim((string)$value)));
        }, $parts)));
    }
}

if (!function_exists('acm_existing_import_maps')) {
    function acm_existing_import_maps($conn) {
        $maps = ['source' => [], 'identity' => [], 'fallback_identity' => [], 'hash' => []];
        $rows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring ORDER BY id");
        foreach ($rows as $row) {
            $category = strtoupper(trim((string)($row['category'] ?? '')));
            $sourceSheet = trim((string)($row['source_sheet'] ?? ''));
            $sourceRow = intval($row['source_row'] ?? 0);
            if ($sourceSheet !== '' && $sourceRow > 0) {
                $sourceKey = $category . '|' . acm_normalize_sheet_name($sourceSheet) . '|' . $sourceRow;
                $maps['source'][$sourceKey][] = $row;
            }

            $identity = trim((string)($row['import_identity'] ?? ''));
            if ($identity === '') $identity = acm_import_identity($row, $sourceSheet, $sourceRow);
            if ($identity !== '') $maps['identity'][$identity][] = $row;

            $fallbackIdentity = acm_import_fallback_identity($row);
            if ($fallbackIdentity !== '') $maps['fallback_identity'][$fallbackIdentity][] = $row;

            $hash = trim((string)($row['import_hash'] ?? ''));
            if ($hash === '') $hash = acm_import_hash($row);
            if ($hash !== '') $maps['hash'][$hash][] = $row;
        }
        return $maps;
    }
}

if (!function_exists('acm_import_source_row_compatible')) {
    function acm_import_source_row_compatible($existing, $payload) {
        $category = strtoupper(trim((string)($payload['category'] ?? '')));
        if ($category !== strtoupper(trim((string)($existing['category'] ?? '')))) return false;

        $newControl = strtoupper(trim((string)($payload['control_no'] ?? '')));
        $oldControl = strtoupper(trim((string)($existing['control_no'] ?? '')));

        if ($category === 'EMPLOYEE') {
            $newCode = acm_import_identifier($payload['employee_code'] ?? '');
            $oldCode = acm_import_identifier($existing['employee_code'] ?? '');
            $newName = acm_import_identifier($payload['employee_name'] ?? '');
            $oldName = acm_import_identifier($existing['employee_name'] ?? '');

            // Either stable employee identifier may anchor a correction. This is
            // intentionally tolerant because the workbook contains historical rows
            // where employee codes were reused or later corrected.
            if ($newCode !== '' && $oldCode !== '' && $newCode === $oldCode) return true;
            if ($newName !== '' && $oldName !== '' && $newName === $oldName) return true;

            // For N/A/unassigned Employee rows, matching the exact source row is
            // the only safe fallback; reaching this function already guarantees
            // the same source Sheet/Row key.
            if ($newCode === '' && $oldCode === '' && $newName === '' && $oldName === '') return true;

            return false;
        }
        if ($category === 'SR') {
            return strtoupper(trim((string)($payload['code_negative'] ?? ''))) === strtoupper(trim((string)($existing['code_negative'] ?? '')))
                && strtoupper(trim((string)($payload['code_positive'] ?? ''))) === strtoupper(trim((string)($existing['code_positive'] ?? '')));
        }

        $newCode = strtoupper(trim((string)($payload['code'] ?? '')));
        $oldCode = strtoupper(trim((string)($existing['code'] ?? '')));
        if ($newCode !== '' && $oldCode !== '') return $newCode === $oldCode;

        $newParticular = strtoupper(trim((string)($payload['particular'] ?? '')));
        $oldParticular = strtoupper(trim((string)($existing['particular'] ?? '')));
        if ($newParticular !== '' && $oldParticular !== '') return $newParticular === $oldParticular;

        return $newControl !== '' && $newControl === $oldControl;
    }
}

if (!function_exists('acm_find_existing_import_match')) {
    function acm_find_existing_import_match($maps, $payload, $sourceSheet, $sourceRow, $identity, $hash) {
        // Prefer the business identity so inserted/deleted Excel rows do not cause
        // a shifted worksheet row number to overwrite the wrong ORDESK record.
        $identityMatches = $maps['identity'][$identity] ?? [];
        if (count($identityMatches) === 1) return [$identityMatches[0], 'BUSINESS_IDENTITY'];
        if (count($identityMatches) > 1) return [null, 'AMBIGUOUS_IDENTITY'];

        $hashMatches = $maps['hash'][$hash] ?? [];
        if (count($hashMatches) === 1) return [$hashMatches[0], 'EXACT_HASH'];
        if (count($hashMatches) > 1) return [null, 'AMBIGUOUS_HASH'];

        $fallbackIdentity = acm_import_fallback_identity($payload);
        if ($fallbackIdentity !== '') {
            $fallbackMatches = $maps['fallback_identity'][$fallbackIdentity] ?? [];
            if (count($fallbackMatches) === 1) return [$fallbackMatches[0], 'FALLBACK_IDENTITY'];
            // Do not fail on multiple fallback matches; source-row compatibility
            // can still disambiguate the correct record below.
        }

        // Source row is a correction fallback, not the primary identity.
        $category = strtoupper(trim((string)($payload['category'] ?? '')));
        $sourceKey = $category . '|' . acm_normalize_sheet_name($sourceSheet) . '|' . intval($sourceRow);
        $sourceMatches = $maps['source'][$sourceKey] ?? [];
        $compatible = array_values(array_filter($sourceMatches, function($row) use ($payload) {
            return acm_import_source_row_compatible($row, $payload);
        }));
        if (count($compatible) === 1) return [$compatible[0], 'SOURCE_ROW'];
        if (count($compatible) > 1) return [null, 'AMBIGUOUS_SOURCE_ROW'];

        return [null, 'NEW'];
    }
}

if (!function_exists('acm_import_payload_changed')) {
    function acm_import_payload_changed($existing, $payload, $hash) {
        /*
         * PATCH V2 347 compatibility check: older imports stored charge_amount in
         * DECIMAL(14,2), so the persisted row may have been rounded even though
         * import_hash still represents the original higher-precision Excel value.
         * Compare the actual stored amount first so a safe re-import repairs those
         * rows after the precision upgrade.
         */
        $existingAmount = (float)($existing['charge_amount'] ?? 0);
        $payloadAmount = (float)($payload['charge_amount'] ?? 0);
        if (abs($existingAmount - $payloadAmount) > 0.0000005) return true;

        $existingHash = trim((string)($existing['import_hash'] ?? ''));
        if ($existingHash !== '' && hash_equals($existingHash, (string)$hash)) return false;
        return !hash_equals(acm_import_hash($existing), (string)$hash);
    }
}

if (!function_exists('acm_header_key')) {
    function acm_header_key($value) {
        $value = strtoupper(trim((string)$value));
        $value = str_replace(['(-)', '(+)'], [' NEGATIVE ', ' POSITIVE '], $value);
        $value = str_replace(['#', '&'], [' NO ', ' AND '], $value);
        $value = preg_replace('/[^A-Z0-9]+/', ' ', $value);
        return trim(preg_replace('/\s+/', ' ', $value));
    }
}

if (!function_exists('acm_row_value')) {
    function acm_row_value($row, $aliases, $default = '') {
        foreach ((array)$aliases as $alias) {
            $key = acm_header_key($alias);
            if (array_key_exists($key, $row) && trim((string)$row[$key]) !== '') return $row[$key];
        }
        return $default;
    }
}

if (!function_exists('acm_row_cell_kind')) {
    function acm_row_cell_kind($row, $aliases) {
        $kinds = is_array($row['__ORDESK_CELL_KINDS'] ?? null) ? $row['__ORDESK_CELL_KINDS'] : [];
        foreach ((array)$aliases as $alias) {
            $key = acm_header_key($alias);
            if (array_key_exists($key, $row) && trim((string)$row[$key]) !== '') {
                return strtoupper(trim((string)($kinds[$key] ?? '')));
            }
        }
        return '';
    }
}

if (!function_exists('acm_import_status_label')) {
    function acm_import_status_label($status) {
        $status = strtoupper(trim((string)$status));
        $labels = [
            'VALID' => 'Ready to Import',
            'WARNING' => 'Needs Review',
            'DUPLICATE' => 'Duplicate',
            'ERROR' => 'Error',
            'IMPORTED' => 'Imported',
            'ROLLED_BACK' => 'Rolled Back'
        ];
        return $labels[$status] ?? acm_display_status($status);
    }
}


if (!function_exists('acm_import_action_label')) {
    function acm_import_action_label($action) {
        $action = strtoupper(trim((string)$action));
        $labels = [
            'NEW' => 'New Record',
            'UPDATE' => 'Update Existing',
            'UNCHANGED' => 'Already Up to Date',
            'DUPLICATE' => 'Duplicate in Workbook',
            'ERROR' => 'Error'
        ];
        return $labels[$action] ?? acm_display_status($action);
    }
}

if (!function_exists('acm_normalize_sheet_name')) {
    function acm_normalize_sheet_name($value) {
        $value = str_replace(["\xC2\xA0", "\xE2\x80\xAF"], ' ', (string)$value);
        $value = strtoupper(trim($value));
        return trim(preg_replace('/\s+/', ' ', $value));
    }
}

if (!function_exists('acm_xlsx_column_index')) {
    function acm_xlsx_column_index($reference) {
        preg_match('/^[A-Z]+/', strtoupper((string)$reference), $matches);
        $letters = $matches[0] ?? '';
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) $index = ($index * 26) + (ord($letters[$i]) - 64);
        return max(0, $index - 1);
    }
}

if (!function_exists('acm_xlsx_text')) {
    function acm_xlsx_text($node) {
        // Namespace-independent text extraction keeps the importer compatible with
        // Excel workbooks saved by different desktop/mobile Office versions.
        $parts = [];
        $textNodes = $node->xpath('.//*[local-name()="t"]') ?: [];
        foreach ($textNodes as $textNode) $parts[] = (string)$textNode;
        return implode('', $parts);
    }
}

if (!function_exists('acm_xlsx_shared_strings')) {
    function acm_xlsx_shared_strings($zip) {
        $strings = [];
        $xmlText = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlText === false) return $strings;
        $xml = @simplexml_load_string($xmlText);
        if (!$xml) return $strings;
        $items = $xml->xpath('//*[local-name()="si"]') ?: [];
        foreach ($items as $item) $strings[] = acm_xlsx_text($item);
        return $strings;
    }
}

if (!function_exists('acm_xlsx_sheet_map')) {
    function acm_xlsx_sheet_map($zip) {
        $workbookText = $zip->getFromName('xl/workbook.xml');
        $relsText = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbookText === false || $relsText === false) throw new Exception('This Excel file is missing required workbook metadata.');

        $workbook = @simplexml_load_string($workbookText);
        $rels = @simplexml_load_string($relsText);
        if (!$workbook || !$rels) throw new Exception('ORDESK could not read the Excel workbook structure.');

        $relMap = [];
        $relationshipNodes = $rels->xpath('//*[local-name()="Relationship"]') ?: [];
        foreach ($relationshipNodes as $relationship) {
            $id = trim((string)$relationship['Id']);
            $target = trim((string)$relationship['Target']);
            if ($id !== '' && $target !== '') $relMap[$id] = $target;
        }

        $sheets = [];
        $sheetNodes = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: [];
        foreach ($sheetNodes as $sheet) {
            $attributes = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $relationId = trim((string)($attributes['id'] ?? ''));
            $target = $relMap[$relationId] ?? '';
            if ($target === '') continue;

            $target = str_replace('\\', '/', $target);
            if (strpos($target, '/') === 0) {
                $path = ltrim($target, '/');
            } elseif (strpos($target, 'xl/') === 0) {
                $path = $target;
            } else {
                $target = preg_replace('#^(?:\.\./)+#', '', $target);
                $path = 'xl/' . ltrim($target, '/');
            }

            $sheets[] = [
                'name' => trim((string)$sheet['name']),
                'normalized_name' => acm_normalize_sheet_name((string)$sheet['name']),
                'state' => strtolower(trim((string)($sheet['state'] ?? 'visible'))) ?: 'visible',
                'path' => $path
            ];
        }
        return $sheets;
    }
}

if (!function_exists('acm_xlsx_cell_value')) {
    function acm_xlsx_cell_value($cell, $sharedStrings) {
        $type = strtolower(trim((string)$cell['t']));
        $valueNodes = $cell->xpath('./*[local-name()="v"]') ?: [];
        $raw = isset($valueNodes[0]) ? (string)$valueNodes[0] : '';

        if ($type === 's') return $sharedStrings[intval($raw)] ?? '';
        if ($type === 'inlinestr') {
            $inlineNodes = $cell->xpath('./*[local-name()="is"]') ?: [];
            return isset($inlineNodes[0]) ? acm_xlsx_text($inlineNodes[0]) : '';
        }
        return $raw;
    }
}

if (!function_exists('acm_xlsx_cell_kind')) {
    function acm_xlsx_cell_kind($cell) {
        $type = strtolower(trim((string)$cell['t']));
        if (in_array($type, ['s', 'inlinestr', 'str'], true)) return 'TEXT';
        if ($type === 'b') return 'BOOLEAN';
        if ($type === 'e') return 'ERROR';
        return 'NUMERIC';
    }
}

if (!function_exists('acm_xlsx_header_score')) {
    function acm_xlsx_header_score($category, $cells) {
        $keys = [];
        foreach ($cells as $value) {
            $key = acm_header_key($value);
            if ($key !== '') $keys[$key] = true;
        }

        $common = ['YEAR', 'MONTH', 'SW OCAMPOS', 'AREA H O', 'BRANCH SECTION', 'DATE', 'DATE OF INVENTORY', 'CTRL NO', 'CRTL NO', 'COMPANY'];
        $specific = [
            'EMPLOYEE' => ['AMOUNT', 'EMPLOYEE CODE', 'EMPLOYEE NAME', 'EMPLOYEE STATUS', 'CHARGES STATUS'],
            'LOST_PRODUCT' => ['CODE', 'QTY', 'CHARGES AMOUNT'],
            'SR' => ['CODE NEGATIVE VARIANCE', 'NEGATIVE QTY', 'CODE POSITIVE VARIANCE', 'POSITIVE QTY', 'CHARGES AMOUNT'],
            'ACCOUNTABILITY' => ['CODE', 'PARTICULAR', 'QTY', 'CHARGES AMOUNT'],
            'SERVICES' => ['CODE', 'QTY', 'CHARGES AMOUNT'],
            'OTHER_CHARGES' => ['CODE', 'QTY', 'CHARGES AMOUNT']
        ];

        $score = 0;
        foreach ($common as $header) if (isset($keys[$header])) $score++;
        foreach (($specific[$category] ?? []) as $header) if (isset($keys[$header])) $score += 2;
        return $score;
    }
}

if (!function_exists('acm_xlsx_read_sheet')) {
    function acm_xlsx_read_sheet($zip, $path, $sharedStrings, $category = '') {
        $sheetText = $zip->getFromName($path);
        if ($sheetText === false) return [];
        $xml = @simplexml_load_string($sheetText);
        if (!$xml) return [];

        // Do not depend on the worksheet's default namespace. The previous parser
        // could silently miss real rows on some production PHP/Excel combinations.
        $rowNodes = $xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
        $parsedRows = [];
        $fallbackRowNo = 0;
        foreach ($rowNodes as $rowNode) {
            $fallbackRowNo++;
            $rowNo = intval((string)$rowNode['r']);
            if ($rowNo <= 0) $rowNo = $fallbackRowNo;

            $cells = [];
            $cellKinds = [];
            $cellNodes = $rowNode->xpath('./*[local-name()="c"]') ?: [];
            foreach ($cellNodes as $cell) {
                $reference = strtoupper(trim((string)$cell['r']));
                if ($reference === '') continue;
                $index = acm_xlsx_column_index($reference);
                $cells[$index] = acm_xlsx_cell_value($cell, $sharedStrings);
                $cellKinds[$index] = acm_xlsx_cell_kind($cell);
            }
            if (!$cells) continue;

            $nonBlank = false;
            foreach ($cells as $value) {
                if (trim((string)$value) !== '') { $nonBlank = true; break; }
            }
            if (!$nonBlank) continue;
            ksort($cells);
            ksort($cellKinds);
            $parsedRows[] = ['row_no' => $rowNo, 'cells' => $cells, 'cell_kinds' => $cellKinds];
        }
        if (!$parsedRows) return [];

        // Locate the real header row instead of assuming the first formatted/non-empty
        // row is the header. This safely ignores workbook titles, merged banners, and
        // helper text if Audit changes the workbook presentation later.
        $headerIndex = 0;
        $bestScore = -1;
        $scanLimit = min(30, count($parsedRows));
        for ($i = 0; $i < $scanLimit; $i++) {
            $score = acm_xlsx_header_score($category, $parsedRows[$i]['cells']);
            if ($score > $bestScore) {
                $bestScore = $score;
                $headerIndex = $i;
            }
        }

        $headerCells = $parsedRows[$headerIndex]['cells'];
        $maxIndex = max(array_keys($headerCells));
        $headers = [];
        $headerOccurrences = [];
        for ($i = 0; $i <= $maxIndex; $i++) {
            $header = acm_header_key($headerCells[$i] ?? '');
            if ($header === '') { $headers[$i] = ''; continue; }
            $headerOccurrences[$header] = intval($headerOccurrences[$header] ?? 0) + 1;
            $occurrence = $headerOccurrences[$header];

            // The source workbook intentionally repeats a few visible headings.
            // Preserve their column meaning instead of allowing the later column
            // to overwrite the earlier value in the associative row map.
            if ($category === 'EMPLOYEE' && $header === 'EMPLOYEE STATUS') {
                $header = $occurrence === 1 ? 'EMPLOYEE STATUS' : 'CHARGE STATUS';
            } elseif ($category === 'SR' && $header === 'CATEGORY') {
                $header = $occurrence === 1 ? 'NEGATIVE VARIANCE CATEGORY' : 'POSITIVE VARIANCE CATEGORY';
            } elseif ($occurrence > 1) {
                $header .= ' ' . $occurrence;
            }
            $headers[$i] = $header;
        }

        // A real Charges Monitoring header has several known fields. If that cannot
        // be detected, fail clearly instead of turning a title row into a fake record.
        if ($bestScore < 4) return [];

        $rows = [];
        for ($i = $headerIndex + 1; $i < count($parsedRows); $i++) {
            $entry = $parsedRows[$i];
            $cells = $entry['cells'];
            $cellKinds = is_array($entry['cell_kinds'] ?? null) ? $entry['cell_kinds'] : [];

            // Ignore repeated header rows that may appear inside a long historical sheet.
            if (acm_xlsx_header_score($category, $cells) >= 4) continue;

            $row = [];
            $rowKinds = [];
            $hasMappedValue = false;
            foreach ($headers as $index => $header) {
                if ($header === '') continue;
                $value = $cells[$index] ?? '';
                if (!array_key_exists($header, $row) || (trim((string)$row[$header]) === '' && trim((string)$value) !== '')) {
                    $row[$header] = $value;
                    $rowKinds[$header] = strtoupper(trim((string)($cellKinds[$index] ?? '')));
                }
                if (trim((string)$value) !== '') $hasMappedValue = true;
            }
            if (!$hasMappedValue) continue;
            $row['__ORDESK_CELL_KINDS'] = $rowKinds;
            $rows[] = ['row_no' => intval($entry['row_no']), 'data' => $row];
        }
        return $rows;
    }
}

if (!function_exists('acm_amount_value')) {
    function acm_amount_value($value) {
        $value = trim((string)$value);
        if ($value === '') return 0.00;
        $clean = str_replace([',', 'PHP', '₱', ' '], '', strtoupper($value));
        return is_numeric($clean) ? (float)$clean : 0.00;
    }
}

if (!function_exists('acm_excel_identifier_value')) {
    function acm_excel_identifier_value($value) {
        $value = trim((string)$value);
        // Excel stores many IDs as numbers, which appear in worksheet XML as
        // 10268.0 / 16719.0 even though users see 10268 / 16719 in Excel.
        // Remove only a zero-only decimal suffix; preserve leading zeros/text IDs.
        if (preg_match('/^(-?\d+)\.0+$/', $value, $match)) return $match[1];
        return $value;
    }
}

if (!function_exists('acm_payload_from_excel_row')) {
    function acm_payload_from_excel_row($category, $row) {
        $dateRaw = acm_row_value($row, ['DATE OF INVENTORY', 'DATE']);
        $yearRaw = acm_row_value($row, ['YEAR']);
        $monthRaw = acm_row_value($row, ['MONTH', 'MONTHS']);
        [$date, $year, $month, $quarter] = acm_period_from_excel_values($dateRaw, $yearRaw, $monthRaw);

        /*
         * PATCH V2 347: mirror spreadsheet SUM semantics for the Amount column.
         * A real numeric XLSX cell contributes its raw numeric value. A text cell
         * such as "PHP1990" is a source-format issue and Google Sheets SUM ignores
         * it, so ORDESK must not silently convert it into a financial charge.
         * The source row is still retained with amount 0 and a preview warning so
         * Audit can correct the workbook cell and safely re-import later.
         */
        $amountAliases = ['CHARGES AMOUNT', 'CHARGE AMOUNT', 'AMOUNT'];
        $amountRaw = acm_row_value($row, $amountAliases, '');
        $amountCellKind = acm_row_cell_kind($row, $amountAliases);
        $amountIsText = trim((string)$amountRaw) !== '' && $amountCellKind === 'TEXT';
        $sourceAmount = $amountIsText ? 0.0 : acm_amount_value($amountRaw);

        $payload = [
            'category' => $category,
            'detail_category' => strtoupper(trim((string)acm_row_value($row, ['DETAIL CATEGORY', 'CATEGORY']))),
            'negative_category' => strtoupper(trim((string)acm_row_value($row, ['NEGATIVE VARIANCE CATEGORY', 'CATEGORY NEGATIVE VARIANCE', 'NEGATIVE CATEGORY']))),
            'positive_category' => strtoupper(trim((string)acm_row_value($row, ['POSITIVE VARIANCE CATEGORY', 'CATEGORY POSITIVE VARIANCE', 'POSITIVE CATEGORY']))),
            'transaction_date' => $date,
            'report_year' => $year,
            'report_month' => $month,
            'report_quarter' => $quarter,
            'business_group' => strtoupper(trim((string)acm_row_value($row, ['SW OCAMPOS', 'SW/OCAMPOS']))),
            'area_ho' => acm_normalize_area_ho(acm_row_value($row, ['AREA H O', 'AREA/H.O', 'AREA'])),
            'branch_section' => strtoupper(trim((string)acm_row_value($row, ['BRANCH SECTION', 'BRANCH/SECTION', 'BRANCH']))),
            'company' => acm_normalize_company(acm_row_value($row, ['COMPANY'])),
            'control_no' => acm_excel_identifier_value(acm_row_value($row, ['CRTL NO', 'CRTL', 'CTRL NO', 'CTRL', 'CONTROL NO'])),
            'employee_code' => acm_excel_identifier_value(acm_row_value($row, ['EMPLOYEE CODE', 'EMPLOYEE ID'])),
            'employee_name' => trim((string)acm_row_value($row, ['EMPLOYEE NAME', 'NAME EMPLOYEE'])),
            'employee_status' => strtoupper(trim((string)acm_row_value($row, ['EMPLOYEE STATUS']))),
            'charge_status' => strtoupper(trim((string)acm_row_value($row, ['CHARGES STATUS', 'CHARGE STATUS']))),
            'code' => acm_excel_identifier_value(acm_row_value($row, ['CODE'])),
            'code_negative' => acm_excel_identifier_value(acm_row_value($row, ['CODE NEGATIVE VARIANCE'])),
            'qty_negative' => abs(acm_amount_value(acm_row_value($row, ['NEGATIVE QTY', 'QTY NEGATIVE']))),
            'code_positive' => acm_excel_identifier_value(acm_row_value($row, ['CODE POSITIVE VARIANCE'])),
            'qty_positive' => abs(acm_amount_value(acm_row_value($row, ['POSITIVE QTY', 'QTY POSITIVE']))),
            'particular' => trim((string)acm_row_value($row, ['PARTICULAR', 'DESCRIPTION'])),
            'quantity' => acm_amount_value(acm_row_value($row, ['QTY', 'QUANTITY'], 0)),
            'charge_amount' => $sourceAmount,
            'status' => 'POSTED',
            'remarks' => ''
        ];

        if ($category === 'EMPLOYEE' && $payload['quantity'] == 0) $payload['quantity'] = 1;
        if ($category === 'SR') $payload['quantity'] = max($payload['qty_negative'], $payload['qty_positive']);

        /*
         * PATCH V2 345: every negative amount coming from the verified Excel
         * workbook is a financial adjustment. It must remain POSTED so it reduces
         * the category's net total instead of being excluded as a system reversal.
         *
         * This rule now applies consistently to Employee Charges, Lost Product,
         * SR, Accountability, and Other Charges. A positive source row explicitly
         * marked CANCEL/REVERSE still keeps the existing excluded status behavior.
         * Manual ORDESK Reverse/Cancel actions are untouched because they happen
         * after import and are stored as system status changes.
         */
        if ($payload['charge_amount'] < 0) {
            $payload['status'] = 'POSTED';
        } elseif ($category === 'EMPLOYEE') {
            $payload['status'] = 'POSTED';
        } elseif (strpos($payload['charge_status'], 'CANCEL') !== false) {
            $payload['status'] = 'CANCELLED';
        } elseif (strpos($payload['charge_status'], 'REVERSE') !== false) {
            $payload['status'] = 'REVERSED';
        }

        $errors = [];
        $warnings = [];
        if ($payload['branch_section'] === '') $errors[] = 'Missing Branch/Section.';
        if ($payload['report_year'] < 2000 || $payload['report_month'] < 1) $errors[] = 'Invalid reporting period.';
        if ($dateRaw !== '' && $payload['transaction_date'] === null) $warnings[] = 'Date could not be standardized; Year/Month were retained.';
        if ($payload['control_no'] === '') $warnings[] = 'Missing control number.';
        if ($amountIsText) {
            $warnings[] = 'Amount cell is stored as TEXT in Excel and is excluded from financial totals until the source cell is converted to a numeric amount.';
        } elseif ($payload['charge_amount'] == 0) {
            $warnings[] = 'Charge amount is zero.';
        }
        if ($category === 'EMPLOYEE' && $payload['employee_name'] === '') $errors[] = 'Missing employee name.';
        if (in_array($category, ['LOST_PRODUCT', 'SERVICES', 'OTHER_CHARGES'], true) && $payload['code'] === '') $warnings[] = 'Missing code/particular.';
        if ($category === 'SR' && ($payload['code_negative'] === '' || $payload['code_positive'] === '')) $errors[] = 'SR needs both negative and positive variance codes.';
        if ($category === 'ACCOUNTABILITY' && $payload['particular'] === '') $errors[] = 'Missing accountable particular.';

        return [$payload, $errors, $warnings];
    }
}

if (!function_exists('acm_save_import_upload')) {
    function acm_save_import_upload($fieldName) {
        if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) throw new Exception('Select the General Charges Monitoring XLSX file.');
        $file = $_FILES[$fieldName];
        $info = ordesk_validate_uploaded_file($file['tmp_name'], $file['name'], $file['size'], $file['error'], 'Charges Report Excel file');
        if (!$info || $info['extension'] !== 'xlsx') throw new Exception('Only XLSX files are supported for the six-sheet Charges Report import.');
        $dir = __DIR__ . '/../uploads/audit_charge_imports';
        ordesk_ensure_upload_dir($dir);
        $safeName = 'CHARGES-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.xlsx';
        $target = $dir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new Exception('Unable to save the Excel import file.');
        return [$info['original_name'], 'uploads/audit_charge_imports/' . $safeName, $target];
    }
}

if (!function_exists('acm_import_transaction_key')) {
    function acm_import_transaction_key($payload) {
        $control = strtoupper(trim((string)($payload['control_no'] ?? '')));
        if ($control === '') return '';
        return implode('|', [intval($payload['report_year'] ?? 0), strtoupper(trim((string)($payload['branch_section'] ?? ''))), $control]);
    }
}

if (!function_exists('acm_resolve_import_company')) {
    function acm_resolve_import_company($conn, $payload, $workbookCompanyCandidates = []) {
        $raw = acm_normalize_company($payload['company'] ?? '');
        $canonical = acm_canonical_company($conn, $raw);
        if ($canonical !== '') return [$canonical, 'MASTER'];

        $key = acm_import_transaction_key($payload);
        $candidates = $key !== '' ? array_keys($workbookCompanyCandidates[$key] ?? []) : [];
        if (count($candidates) === 1) return [$candidates[0], 'WORKBOOK_TRANSACTION'];

        // Fall back to already imported verified rows using the same strong key.
        if ($key !== '' && acm_table_exists($conn, 'audit_charge_monitoring')) {
            $year = intval($payload['report_year'] ?? 0);
            $branch = acm_sql_q($conn, strtoupper(trim((string)($payload['branch_section'] ?? ''))));
            $control = acm_sql_q($conn, strtoupper(trim((string)($payload['control_no'] ?? ''))));
            $rows = acm_rows($conn, "SELECT company FROM audit_charge_monitoring WHERE report_year={$year} AND UPPER(TRIM(COALESCE(branch_section,'')))={$branch} AND UPPER(TRIM(COALESCE(control_no,'')))={$control} AND COALESCE(TRIM(company),'')<>''");
            $dbCandidates = [];
            foreach ($rows as $row) {
                $value = acm_canonical_company($conn, $row['company'] ?? '');
                if ($value !== '') $dbCandidates[$value] = true;
            }
            if (count($dbCandidates) === 1) return [array_key_first($dbCandidates), 'DATABASE_TRANSACTION'];
        }
        return ['', $raw === '' ? 'EMPTY' : 'INVALID'];
    }
}

if (!function_exists('acm_create_import_batch')) {
    function acm_create_import_batch($conn, $originalName, $storedPath, $localPath, $userId, $userEmail) {
        if (!class_exists('ZipArchive')) throw new Exception('Excel import needs the PHP ZipArchive extension. Please ask the system administrator to enable it.');
        if (!function_exists('simplexml_load_string')) throw new Exception('Excel import needs the PHP SimpleXML extension. Please ask the system administrator to enable it.');
        $zip = new ZipArchive();
        if ($zip->open($localPath) !== true) throw new Exception('ORDESK could not open this Excel workbook.');

        $sharedStrings = acm_xlsx_shared_strings($zip);
        $sheetMap = acm_xlsx_sheet_map($zip);
        $recognized = [];
        foreach (acm_categories() as $category => $meta) $recognized[acm_normalize_sheet_name($meta['sheet'])] = $category;

        $matchedSheets = [];
        foreach ($sheetMap as $sheet) {
            $normalized = $sheet['normalized_name'] ?? acm_normalize_sheet_name($sheet['name']);
            if (($sheet['state'] ?? 'visible') === 'hidden') continue;
            if (isset($recognized[$normalized])) $matchedSheets[$normalized] = $sheet;
        }

        // SERVICES is optional because newer workbooks keep Service charges inside OTHER CHARGES.
        $requiredNormalized = [];
        foreach (acm_categories() as $requiredCategory => $requiredMeta) {
            if ($requiredCategory === 'SERVICES') continue;
            $requiredNormalized[] = acm_normalize_sheet_name($requiredMeta['sheet']);
        }
        $missingSheets = array_values(array_diff($requiredNormalized, array_keys($matchedSheets)));
        if ($missingSheets) {
            $zip->close();
            throw new Exception('This workbook is missing required Charges Report sheets: ' . implode(', ', $missingSheets) . '.');
        }

        $stmt = mysqli_prepare($conn, "INSERT INTO audit_charge_monitoring_import_batches (original_file_name, stored_file_path, uploaded_by, uploaded_by_email) VALUES (?, ?, ?, ?)");
        if (!$stmt) { $zip->close(); throw new Exception('Unable to create the import preview.'); }
        mysqli_stmt_bind_param($stmt, 'ssis', $originalName, $storedPath, $userId, $userEmail);
        if (!mysqli_stmt_execute($stmt)) { $zip->close(); throw new Exception('Unable to save the import preview.'); }
        $batchId = intval(mysqli_insert_id($conn));
        mysqli_stmt_close($stmt);

        $insert = mysqli_prepare($conn, "INSERT INTO audit_charge_monitoring_import_rows
            (batch_id, source_sheet, source_row, category, payload_json, import_hash, import_identity, import_action, existing_record_id, validation_status, validation_message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$insert) { $zip->close(); throw new Exception('Unable to prepare the Excel preview rows.'); }

        $counts = [
            'total' => 0, 'valid' => 0, 'warning' => 0, 'duplicate' => 0, 'error' => 0,
            'new' => 0, 'update' => 0, 'unchanged' => 0
        ];
        $existingMaps = acm_existing_import_maps($conn);
        $seenIdentities = [];

        // Build the same transaction-level Company candidate map used by the existing importer.
        $sourceRowsByCategory = [];
        $workbookCompanyCandidates = [];
        foreach (acm_categories() as $category => $meta) {
            $normalized = acm_normalize_sheet_name($meta['sheet']);
            if (!isset($matchedSheets[$normalized])) continue;
            $sheet = $matchedSheets[$normalized];
            $sourceRowsByCategory[$category] = [
                'sheet' => $sheet,
                'rows' => acm_xlsx_read_sheet($zip, $sheet['path'], $sharedStrings, $category)
            ];
            foreach ($sourceRowsByCategory[$category]['rows'] as $sourceRow) {
                [$candidatePayload] = acm_payload_from_excel_row($category, $sourceRow['data']);
                $candidateCompany = acm_canonical_company($conn, $candidatePayload['company'] ?? '');
                $candidateKey = acm_import_transaction_key($candidatePayload);
                if ($candidateCompany !== '' && $candidateKey !== '') $workbookCompanyCandidates[$candidateKey][$candidateCompany] = true;
            }
        }

        foreach (acm_categories() as $category => $meta) {
            if (!isset($sourceRowsByCategory[$category])) continue;
            $sheet = $sourceRowsByCategory[$category]['sheet'];
            $sourceRows = $sourceRowsByCategory[$category]['rows'];

            foreach ($sourceRows as $sourceRow) {
                [$payload, $errors, $warnings] = acm_payload_from_excel_row($category, $sourceRow['data']);
                [$payloadCompany] = acm_resolve_import_company($conn, $payload, $workbookCompanyCandidates);
                $payload['company'] = $payloadCompany;
                if ($payloadCompany === '' && trim((string)($sourceRow['data']['COMPANY'] ?? '')) !== '') {
                    $errors[] = 'Company could not be resolved to the Audit Company masterlist.';
                }

                $sourceSheet = $sheet['name'];
                $rowNo = intval($sourceRow['row_no']);
                $hash = acm_import_hash($payload);
                $identity = acm_import_identity($payload, $sourceSheet, $rowNo);
                $action = 'NEW';
                $existingId = 0;

                if ($errors) {
                    $validation = 'ERROR';
                    $action = 'ERROR';
                    $message = implode(' ', $errors);
                    $counts['error']++;
                } elseif (isset($seenIdentities[$identity])) {
                    $validation = 'DUPLICATE';
                    $action = 'DUPLICATE';
                    $message = 'This workbook contains more than one row for the same Audit record identity (first seen at row ' . intval($seenIdentities[$identity]) . ').';
                    $counts['duplicate']++;
                } else {
                    [$existing, $matchReason] = acm_find_existing_import_match($existingMaps, $payload, $sourceSheet, $rowNo, $identity, $hash);

                    if (strpos($matchReason, 'AMBIGUOUS_') === 0) {
                        $validation = 'DUPLICATE';
                        $action = 'DUPLICATE';
                        $message = 'Multiple existing ORDESK records match this Excel row. Use System Admin → Delete Imported Audit Data once, then re-import the verified workbook.';
                        $counts['duplicate']++;
                    } else {
                        if ($existing) {
                            $existingId = intval($existing['id'] ?? 0);
                            if (acm_import_payload_changed($existing, $payload, $hash)) {
                                $action = 'UPDATE';
                                $counts['update']++;
                            } else {
                                $action = 'UNCHANGED';
                                $counts['unchanged']++;
                            }
                        } else {
                            $action = 'NEW';
                            $counts['new']++;
                        }

                        if ($warnings) {
                            $validation = 'WARNING';
                            $message = implode(' ', $warnings);
                            $counts['warning']++;
                        } else {
                            $validation = 'VALID';
                            $message = '';
                            $counts['valid']++;
                        }
                    }
                }

                if ($action !== 'ERROR') $seenIdentities[$identity] = $rowNo;
                $counts['total']++;
                $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                mysqli_stmt_bind_param(
                    $insert,
                    'isisssssiss',
                    $batchId,
                    $sourceSheet,
                    $rowNo,
                    $category,
                    $payloadJson,
                    $hash,
                    $identity,
                    $action,
                    $existingId,
                    $validation,
                    $message
                );
                if (!mysqli_stmt_execute($insert)) {
                    mysqli_stmt_close($insert);
                    $zip->close();
                    throw new Exception('Unable to save an Excel preview row.');
                }
            }
        }

        mysqli_stmt_close($insert);
        $zip->close();

        $stmt = mysqli_prepare($conn, "UPDATE audit_charge_monitoring_import_batches
            SET total_rows=?, valid_rows=?, warning_rows=?, duplicate_rows=?, error_rows=?, new_rows=?, updated_rows=?, unchanged_rows=?
            WHERE id=?");
        mysqli_stmt_bind_param(
            $stmt,
            'iiiiiiiii',
            $counts['total'],
            $counts['valid'],
            $counts['warning'],
            $counts['duplicate'],
            $counts['error'],
            $counts['new'],
            $counts['update'],
            $counts['unchanged'],
            $batchId
        );
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $batchId;
    }
}

if (!function_exists('acm_insert_payload')) {
    function acm_insert_payload($conn, $payload, $sourceFile, $sourceSheet, $sourceRow, $importHash, $userId, $userEmail, $importIdentity = '') {
        $category = strtoupper(trim((string)($payload['category'] ?? '')));
        $recordNo = acm_import_record_no($category, $importHash, $sourceRow);
        $date = $payload['transaction_date'] ?? null;
        $year = intval($payload['report_year'] ?? date('Y'));
        $month = intval($payload['report_month'] ?? date('n'));
        $quarter = intval($payload['report_quarter'] ?? ceil($month / 3));
        $detailCategory = strtoupper(trim((string)($payload['detail_category'] ?? '')));
        $negativeCategory = strtoupper(trim((string)($payload['negative_category'] ?? '')));
        $positiveCategory = strtoupper(trim((string)($payload['positive_category'] ?? '')));
        $businessGroup = strtoupper(trim((string)($payload['business_group'] ?? '')));
        $area = acm_normalize_area_ho($payload['area_ho'] ?? '');
        $branch = strtoupper(trim((string)($payload['branch_section'] ?? '')));
        $company = acm_normalize_company($payload['company'] ?? '');
        if ($company !== '' && !acm_company_is_valid($conn, $company)) {
            throw new Exception('Imported Company is not in the Audit Company masterlist.');
        }
        $control = (string)($payload['control_no'] ?? '');
        $employeeCode = (string)($payload['employee_code'] ?? '');
        $employeeName = (string)($payload['employee_name'] ?? '');
        $employeeStatus = strtoupper(trim((string)($payload['employee_status'] ?? '')));
        $chargeStatus = strtoupper(trim((string)($payload['charge_status'] ?? '')));
        $code = (string)($payload['code'] ?? '');
        $codeNegative = (string)($payload['code_negative'] ?? '');
        $qtyNegative = (float)($payload['qty_negative'] ?? 0);
        $codePositive = (string)($payload['code_positive'] ?? '');
        $qtyPositive = (float)($payload['qty_positive'] ?? 0);
        $particular = (string)($payload['particular'] ?? '');
        $quantity = (float)($payload['quantity'] ?? 0);
        $amount = (float)($payload['charge_amount'] ?? 0);
        $status = strtoupper(trim((string)($payload['status'] ?? 'POSTED')));
        if (!in_array($status, ['DRAFT', 'POSTED', 'CLOSED', 'CANCELLED', 'REVERSED'], true)) $status = 'POSTED';
        $remarks = (string)($payload['remarks'] ?? '');
        $postedAt = $status === 'POSTED' ? date('Y-m-d H:i:s') : null;
        $dateSql = $date ? acm_sql_q($conn, $date) : 'NULL';
        $postedSql = $postedAt ? acm_sql_q($conn, $postedAt) : 'NULL';
        $hashSql = trim((string)$importHash) !== '' ? acm_sql_q($conn, $importHash) : 'NULL';
        if (trim((string)$importIdentity) === '') $importIdentity = acm_import_identity($payload, $sourceSheet, $sourceRow);
        $identitySql = trim((string)$importIdentity) !== '' ? acm_sql_q($conn, $importIdentity) : 'NULL';

        $sql = "INSERT INTO audit_charge_monitoring
            (record_no,category,detail_category,negative_category,positive_category,transaction_date,report_year,report_month,report_quarter,business_group,area_ho,branch_section,company,control_no,employee_code,employee_name,employee_status,charge_status,code,code_negative,qty_negative,code_positive,qty_positive,particular,quantity,charge_amount,status,remarks,source_file,source_sheet,source_row,import_hash,import_identity,created_by,created_by_email,posted_by,posted_by_email,posted_at)
            VALUES (" . acm_sql_q($conn,$recordNo) . ',' . acm_sql_q($conn,$category) . ',' . acm_sql_q($conn,$detailCategory) . ',' . acm_sql_q($conn,$negativeCategory) . ',' . acm_sql_q($conn,$positiveCategory) . ",{$dateSql},{$year},{$month},{$quarter}," .
            acm_sql_q($conn,$businessGroup) . ',' . acm_sql_q($conn,$area) . ',' . acm_sql_q($conn,$branch) . ',' . acm_sql_q($conn,$company) . ',' . acm_sql_q($conn,$control) . ',' . acm_sql_q($conn,$employeeCode) . ',' . acm_sql_q($conn,$employeeName) . ',' . acm_sql_q($conn,$employeeStatus) . ',' . acm_sql_q($conn,$chargeStatus) . ',' . acm_sql_q($conn,$code) . ',' . acm_sql_q($conn,$codeNegative) . ",{$qtyNegative}," . acm_sql_q($conn,$codePositive) . ",{$qtyPositive}," . acm_sql_q($conn,$particular) . ",{$quantity},{$amount}," . acm_sql_q($conn,$status) . ',' . acm_sql_q($conn,$remarks) . ',' . acm_sql_q($conn,$sourceFile) . ',' . acm_sql_q($conn,$sourceSheet) . ',' . intval($sourceRow) . ",{$hashSql},{$identitySql}," . intval($userId) . ',' . acm_sql_q($conn,$userEmail) . ',' . intval($userId) . ',' . acm_sql_q($conn,$userEmail) . ",{$postedSql})";
        if (!mysqli_query($conn, $sql)) throw new Exception(mysqli_error($conn) ?: 'Unable to insert imported charge.');
        $id = intval(mysqli_insert_id($conn));
        acm_log($conn, $id, $recordNo, 'IMPORT', '', $status, 'Imported from ' . $sourceFile . ' / ' . $sourceSheet . ' row ' . intval($sourceRow) . '.', $userId, $userEmail);
        return $id;
    }
}

if (!function_exists('acm_v336_payload_fields')) {
    function acm_v336_payload_fields() {
        return [
            'category','detail_category','negative_category','positive_category','transaction_date','report_year','report_month','report_quarter',
            'business_group','area_ho','branch_section','company','control_no','employee_code','employee_name','employee_status','charge_status',
            'code','code_negative','qty_negative','code_positive','qty_positive','particular','quantity','charge_amount','status'
        ];
    }
}

if (!function_exists('acm_v336_value_equal')) {
    function acm_v336_value_equal($field, $left, $right) {
        if (in_array($field, ['qty_negative','qty_positive','quantity','charge_amount'], true)) return abs((float)$left - (float)$right) < 0.005;
        if (in_array($field, ['report_year','report_month','report_quarter'], true)) return intval($left) === intval($right);
        return trim((string)$left) === trim((string)$right);
    }
}

if (!function_exists('acm_v336_sync_record')) {
    function acm_v336_sync_record($conn, $existing, $payload, $sourceFile, $sourceSheet, $sourceRow, $importHash) {
        $changes = [];
        foreach (acm_v336_payload_fields() as $field) {
            if (!acm_v336_value_equal($field, $existing[$field] ?? '', $payload[$field] ?? '')) $changes[] = $field;
        }
        if (trim((string)($existing['source_sheet'] ?? '')) !== $sourceSheet) $changes[] = 'source_sheet';
        if (intval($existing['source_row'] ?? 0) !== intval($sourceRow)) $changes[] = 'source_row';
        if (trim((string)($existing['import_hash'] ?? '')) !== $importHash) $changes[] = 'import_hash';
        if (!$changes) return [false, []];

        $assign = [];
        foreach (acm_v336_payload_fields() as $field) {
            $value = $payload[$field] ?? '';
            if ($field === 'transaction_date') $assign[] = "transaction_date=" . ($value ? acm_sql_q($conn, $value) : 'NULL');
            elseif (in_array($field, ['report_year','report_month','report_quarter'], true)) $assign[] = "{$field}=" . intval($value);
            elseif (in_array($field, ['qty_negative','qty_positive','quantity','charge_amount'], true)) $assign[] = "{$field}=" . (float)$value;
            else $assign[] = "{$field}=" . acm_sql_q($conn, $value);
        }
        $assign[] = 'source_file=' . acm_sql_q($conn, $sourceFile);
        $assign[] = 'source_sheet=' . acm_sql_q($conn, $sourceSheet);
        $assign[] = 'source_row=' . intval($sourceRow);
        $assign[] = 'import_hash=' . acm_sql_q($conn, $importHash);
        $id = intval($existing['id']);
        if (!mysqli_query($conn, "UPDATE audit_charge_monitoring SET " . implode(',', $assign) . " WHERE id={$id} LIMIT 1")) {
            throw new Exception('Unable to reconcile Audit source record #' . $id . ': ' . mysqli_error($conn));
        }
        acm_log($conn, $id, (string)($existing['record_no'] ?? ''), 'EXCEL_RECONCILE', (string)($existing['status'] ?? ''), (string)($payload['status'] ?? ''), 'Verified Excel reconciliation updated: ' . implode(', ', array_values(array_unique($changes))) . '.', 0, 'system@ordesk.local');
        return [true, array_values(array_unique($changes))];
    }
}

if (!function_exists('acm_v336_financial_totals')) {
    function acm_v336_financial_totals($conn, $year) {
        $rows = acm_rows($conn, 'SELECT * FROM audit_charge_monitoring WHERE report_year=' . intval($year) . ' ORDER BY id');
        $rows = acm_apply_company_mapping($conn, $rows);
        $unique = [];
        foreach ($rows as $row) { $id = intval($row['id'] ?? 0); if ($id > 0) $unique[$id] = $row; }
        $rows = array_values($unique);
        $sources = [];
        foreach ($rows as $row) {
            if (strtoupper(trim((string)($row['category'] ?? ''))) === 'EMPLOYEE') continue;
            $key = acm_company_transaction_key($row);
            if ($key !== '') $sources[$key] = true;
        }
        $financial = [];
        foreach ($rows as $row) {
            if (strtoupper(trim((string)($row['category'] ?? ''))) === 'EMPLOYEE') {
                $key = acm_company_transaction_key($row);
                if ($key !== '' && isset($sources[$key])) continue;
            }
            $financial[] = $row;
        }
        $result = ['records'=>count($financial),'total'=>0.0,'categories'=>[]];
        foreach ($financial as $row) {
            $cat = strtoupper(trim((string)($row['category'] ?? '')));
            if (!isset($result['categories'][$cat])) $result['categories'][$cat] = ['records'=>0,'total'=>0.0];
            $result['categories'][$cat]['records']++;
            $status = strtoupper(trim((string)($row['status'] ?? '')));
            if ((float)($row['charge_amount'] ?? 0) > 0 && !in_array($status, ['CANCELLED','REVERSED'], true)) {
                $amount = (float)$row['charge_amount'];
                $result['total'] += $amount;
                $result['categories'][$cat]['total'] += $amount;
            }
        }
        return $result;
    }
}

if (!function_exists('acm_apply_verified_reconciliation_v336')) {
    function acm_apply_verified_reconciliation_v336($conn) {
        $dataFile = __DIR__ . '/audit_reconciliation_v336_data.php';
        if (!is_file($dataFile)) return;
        $data = require $dataFile;
        if (!is_array($data) || empty($data['rows']) || empty($data['migration_key'])) return;
        $migrationKey = (string)$data['migration_key'];
        $keySql = acm_sql_q($conn, $migrationKey);
        $done = acm_rows($conn, "SELECT status FROM audit_data_reconciliation_migrations WHERE migration_key={$keySql} LIMIT 1");
        if ($done && strtoupper((string)($done[0]['status'] ?? '')) === 'COMPLETED') return;

        $lockName = 'ordesk-audit-v336-reconcile';
        $lockResult = acm_rows($conn, "SELECT GET_LOCK(" . acm_sql_q($conn, $lockName) . ",5) acquired");
        if (intval($lockResult[0]['acquired'] ?? 0) !== 1) return;

        $inserted = 0; $updated = 0; $removed = 0;
        $sourceFile = 'GENERAL CHARGES MONITORING [verified PATCH V2 336 source]';
        mysqli_begin_transaction($conn);
        try {
            mysqli_query($conn, "INSERT INTO audit_data_reconciliation_migrations (migration_key,source_sha256,status) VALUES ({$keySql}," . acm_sql_q($conn, (string)($data['source_sha256'] ?? '')) . ",'RUNNING') ON DUPLICATE KEY UPDATE status='RUNNING',source_sha256=VALUES(source_sha256),details=NULL");

            foreach ($data['rows'] as $payload) {
                if (!is_array($payload)) continue;
                $sourceSheet = trim((string)($payload['source_sheet'] ?? ''));
                $sourceRow = intval($payload['source_row'] ?? 0);
                if ($sourceSheet === '' || $sourceRow <= 0) continue;
                $payload['company'] = acm_normalize_company($payload['company'] ?? '');
                $hash = acm_import_hash($payload);
                $sheetSql = acm_sql_q($conn, $sourceSheet);
                $hashSql = acm_sql_q($conn, $hash);
                $categorySql = acm_sql_q($conn, strtoupper(trim((string)($payload['category'] ?? ''))));
                $matches = acm_rows($conn, "SELECT * FROM audit_charge_monitoring WHERE (source_sheet={$sheetSql} AND source_row={$sourceRow} AND category={$categorySql}) OR import_hash={$hashSql} ORDER BY (import_hash={$hashSql}) DESC,id DESC");

                if (!$matches) {
                    acm_insert_payload($conn, $payload, $sourceFile, $sourceSheet, $sourceRow, $hash, 0, 'system@ordesk.local');
                    $inserted++;
                    continue;
                }

                $target = $matches[0];
                [$changed] = acm_v336_sync_record($conn, $target, $payload, $sourceFile, $sourceSheet, $sourceRow, $hash);
                if ($changed) $updated++;

                // Remove only proven duplicate imports of this exact workbook row.
                if (count($matches) > 1) {
                    foreach (array_slice($matches, 1) as $duplicate) {
                        $duplicateId = intval($duplicate['id'] ?? 0);
                        if ($duplicateId <= 0 || $duplicateId === intval($target['id'])) continue;
                        $sameSource = trim((string)($duplicate['source_sheet'] ?? '')) === $sourceSheet && intval($duplicate['source_row'] ?? 0) === $sourceRow;
                        if (!$sameSource) continue;
                        $settlements = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring_settlements WHERE charge_id={$duplicateId}");
                        if ($settlements > 0) throw new Exception('Duplicate Audit source record #' . $duplicateId . ' has settlements and cannot be removed automatically.');
                        acm_log($conn, $duplicateId, (string)($duplicate['record_no'] ?? ''), 'EXCEL_RECONCILE_DUPLICATE_REMOVED', (string)($duplicate['status'] ?? ''), 'REMOVED', 'Duplicate imported copy of ' . $sourceSheet . ' row ' . $sourceRow . ' removed during verified Excel reconciliation.', 0, 'system@ordesk.local');
                        if (!mysqli_query($conn, "DELETE FROM audit_charge_monitoring WHERE id={$duplicateId} LIMIT 1")) throw new Exception('Unable to remove duplicate Audit source record.');
                        $removed++;
                    }
                }
            }

            $expected = $data['expected'] ?? [];
            $targetYear = intval($data['target_year'] ?? 2026);
            $actual = acm_v336_financial_totals($conn, $targetYear);
            $expectedRecords = intval($expected['records'] ?? 0);
            $expectedTotal = (float)($expected['total_charges'] ?? 0);
            $categoryMismatch = [];
            foreach (($expected['categories'] ?? []) as $category => $values) {
                $got = $actual['categories'][$category] ?? ['records'=>0,'total'=>0.0];
                if (intval($got['records']) !== intval($values['records'] ?? 0) || abs((float)$got['total'] - (float)($values['total'] ?? 0)) > 0.009) {
                    $categoryMismatch[] = $category . ' expected ' . intval($values['records'] ?? 0) . '/' . number_format((float)($values['total'] ?? 0),2,'.','') . ' got ' . intval($got['records']) . '/' . number_format((float)$got['total'],2,'.','');
                }
            }
            if (intval($actual['records']) !== $expectedRecords || abs((float)$actual['total'] - $expectedTotal) > 0.009 || $categoryMismatch) {
                throw new Exception('Audit reconciliation validation failed. Expected ' . $expectedRecords . ' / ' . number_format($expectedTotal,2,'.','') . ', got ' . intval($actual['records']) . ' / ' . number_format((float)$actual['total'],2,'.','') . ($categoryMismatch ? '. ' . implode('; ', $categoryMismatch) : ''));
            }

            $details = 'Verified against source SHA-256 ' . (string)($data['source_sha256'] ?? '') . '.';
            mysqli_query($conn, "UPDATE audit_data_reconciliation_migrations SET status='COMPLETED',inserted_rows={$inserted},updated_rows={$updated},removed_duplicate_rows={$removed},verified_records={$expectedRecords},verified_total={$expectedTotal},details=" . acm_sql_q($conn, $details) . ",applied_at=NOW() WHERE migration_key={$keySql}");
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            mysqli_query($conn, "INSERT INTO audit_data_reconciliation_migrations (migration_key,source_sha256,status,details) VALUES ({$keySql}," . acm_sql_q($conn, (string)($data['source_sha256'] ?? '')) . ",'FAILED'," . acm_sql_q($conn, $e->getMessage()) . ") ON DUPLICATE KEY UPDATE status='FAILED',details=VALUES(details),updated_at=CURRENT_TIMESTAMP");
            error_log('[ORDESK Audit] PATCH V2 336 reconciliation failed: ' . $e->getMessage());
        } finally {
            @mysqli_query($conn, "SELECT RELEASE_LOCK(" . acm_sql_q($conn, $lockName) . ")");
        }
    }
}


if (!function_exists('acm_update_imported_payload')) {
    function acm_update_imported_payload($conn, $existing, $payload, $sourceFile, $sourceSheet, $sourceRow, $importHash, $importIdentity, $userId, $userEmail) {
        $id = intval($existing['id'] ?? 0);
        if ($id <= 0) throw new Exception('Existing Audit record was not found for update.');

        $company = acm_normalize_company($payload['company'] ?? '');
        if ($company !== '' && !acm_company_is_valid($conn, $company)) {
            throw new Exception('Imported Company is not in the Audit Company masterlist.');
        }
        $payload['company'] = $company;

        $assign = [];
        foreach (acm_v336_payload_fields() as $field) {
            $value = $payload[$field] ?? '';
            if ($field === 'transaction_date') {
                $assign[] = "transaction_date=" . ($value ? acm_sql_q($conn, $value) : 'NULL');
            } elseif (in_array($field, ['report_year','report_month','report_quarter'], true)) {
                $assign[] = "{$field}=" . intval($value);
            } elseif (in_array($field, ['qty_negative','qty_positive','quantity','charge_amount'], true)) {
                $assign[] = "{$field}=" . (float)$value;
            } else {
                $assign[] = "{$field}=" . acm_sql_q($conn, $value);
            }
        }
        $assign[] = 'source_file=' . acm_sql_q($conn, $sourceFile);
        $assign[] = 'source_sheet=' . acm_sql_q($conn, $sourceSheet);
        $assign[] = 'source_row=' . intval($sourceRow);
        $assign[] = 'import_hash=' . acm_sql_q($conn, $importHash);
        $assign[] = 'import_identity=' . acm_sql_q($conn, $importIdentity);

        if (!mysqli_query($conn, "UPDATE audit_charge_monitoring SET " . implode(',', $assign) . " WHERE id={$id} LIMIT 1")) {
            throw new Exception('Unable to update existing Audit record #' . $id . ': ' . mysqli_error($conn));
        }

        acm_log(
            $conn,
            $id,
            (string)($existing['record_no'] ?? ''),
            'IMPORT_UPDATE',
            (string)($existing['status'] ?? ''),
            (string)($payload['status'] ?? ''),
            'Re-import matched the existing Audit record and updated it from ' . $sourceSheet . ' row ' . intval($sourceRow) . '.',
            $userId,
            $userEmail
        );
        return $id;
    }
}

if (!function_exists('acm_touch_import_source')) {
    function acm_touch_import_source($conn, $recordId, $sourceFile, $sourceSheet, $sourceRow, $importHash, $importIdentity) {
        $recordId = intval($recordId);
        if ($recordId <= 0) return false;
        return (bool)mysqli_query(
            $conn,
            "UPDATE audit_charge_monitoring SET source_file=" . acm_sql_q($conn, $sourceFile)
            . ",source_sheet=" . acm_sql_q($conn, $sourceSheet)
            . ",source_row=" . intval($sourceRow)
            . ",import_hash=" . acm_sql_q($conn, $importHash)
            . ",import_identity=" . acm_sql_q($conn, $importIdentity)
            . " WHERE id={$recordId} LIMIT 1"
        );
    }
}

if (!function_exists('acm_delete_imported_audit_data')) {
    function acm_delete_imported_audit_data($conn, $userId, $userEmail) {
        /*
         * System Admin reset used before a clean workbook re-import.
         * Delete imported transaction data only. Preserve manually-created Audit
         * records, master options, branch/company catalogs, users, permissions,
         * dashboard preferences, and other ORDESK modules.
         */
        // Billing-flow rows (billing_status set) are never part of an import reset.
        $importedWhere = "(c.billing_status IS NULL AND (COALESCE(TRIM(c.import_hash),'')<>'' OR COALESCE(TRIM(c.source_file),'')<>'' OR c.record_no LIKE '%-IMP-%' OR EXISTS (
            SELECT 1 FROM audit_charge_monitoring_import_rows ir WHERE ir.imported_record_id=c.id
        )))";

        $importedCount = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE {$importedWhere}");
        $manualCount = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE NOT {$importedWhere}");
        $settlementCount = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring_settlements s JOIN audit_charge_monitoring c ON c.id=s.charge_id WHERE {$importedWhere}");

        mysqli_begin_transaction($conn);
        try {
            if (!mysqli_query($conn, "DELETE s FROM audit_charge_monitoring_settlements s JOIN audit_charge_monitoring c ON c.id=s.charge_id WHERE {$importedWhere}")) {
                throw new Exception('Unable to remove settlements linked to imported Audit records.');
            }
            if (!mysqli_query($conn, "DELETE l FROM audit_charge_monitoring_logs l JOIN audit_charge_monitoring c ON c.id=l.charge_id WHERE {$importedWhere}")) {
                throw new Exception('Unable to remove history linked to imported Audit records.');
            }
            if (!mysqli_query($conn, "DELETE c FROM audit_charge_monitoring c WHERE {$importedWhere}")) {
                throw new Exception('Unable to remove imported Audit records.');
            }

            // Reset import preview/history rows so the next upload starts from a clean baseline.
            if (acm_table_exists($conn, 'audit_charge_monitoring_import_rows')) {
                if (!mysqli_query($conn, "DELETE FROM audit_charge_monitoring_import_rows")) {
                    throw new Exception('Unable to clear Audit import row history.');
                }
            }
            if (acm_table_exists($conn, 'audit_charge_monitoring_import_batches')) {
                if (!mysqli_query($conn, "DELETE FROM audit_charge_monitoring_import_batches")) {
                    throw new Exception('Unable to clear Audit import batch history.');
                }
            }

            // V336 was a one-time source snapshot. Mark it completed/superseded so
            // no legacy code can re-seed rows after this explicit Admin reset.
            if (acm_table_exists($conn, 'audit_data_reconciliation_migrations')) {
                @mysqli_query($conn, "UPDATE audit_data_reconciliation_migrations
                    SET status='COMPLETED',details='Superseded by PATCH V2 344 Admin reset + safe UPSERT import.',updated_at=CURRENT_TIMESTAMP
                    WHERE migration_key LIKE 'PATCH_V2_336_%'");
            }

            acm_log(
                $conn,
                0,
                'AUDIT-IMPORT-RESET-' . date('YmdHis'),
                'ADMIN_DELETE_IMPORTED_DATA',
                'IMPORTED_DATA',
                'CLEARED',
                number_format($importedCount) . ' imported Audit records and ' . number_format($settlementCount) . ' linked settlement records were removed. '
                . number_format($manualCount) . ' manual Audit records were preserved.',
                intval($userId),
                (string)$userEmail
            );

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }

        return [
            'deleted_records' => intval($importedCount),
            'deleted_settlements' => intval($settlementCount),
            'preserved_manual_records' => intval($manualCount)
        ];
    }
}

if (!function_exists('acm_commit_import_batch')) {
    function acm_commit_import_batch($conn, $batchId, $userId, $userEmail, $mode = 'upsert') {
        $batchId = intval($batchId);
        $append = $mode === 'append'; // Add mode: insert NEW rows only, never touch existing records.
        $batchRows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_batches WHERE id={$batchId} LIMIT 1");
        if (!$batchRows) throw new Exception('Import batch not found.');
        $batch = $batchRows[0];
        if ($batch['status'] !== 'PREVIEW') throw new Exception('This import batch was already finalized.');

        $rows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_rows
            WHERE batch_id={$batchId}
              AND validation_status IN ('VALID','WARNING')
              AND import_action IN ('NEW','UPDATE','UNCHANGED')
            ORDER BY id");

        $lockName = 'ordesk-audit-safe-import';
        $lockResult = acm_rows($conn, "SELECT GET_LOCK(" . acm_sql_q($conn, $lockName) . ",10) acquired");
        if (intval($lockResult[0]['acquired'] ?? 0) !== 1) {
            throw new Exception('Another Audit import is currently being committed. Please try again in a moment.');
        }

        $stats = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'processed' => 0, 'skipped' => 0];
        mysqli_begin_transaction($conn);
        try {
            // Snapshot only records that existed before this batch commit.
            // Rows inserted earlier in this same workbook must never be used to
            // deduplicate a later source row; the verified workbook may contain
            // two legitimate rows with identical visible values.
            $existingMaps = acm_existing_import_maps($conn);
            $claimedRecordIds = [];

            foreach ($rows as $row) {
                $payload = json_decode((string)$row['payload_json'], true);
                if (!is_array($payload)) {
                    throw new Exception('Import preview row #' . intval($row['id']) . ' contains invalid data.');
                }

                $sourceSheet = (string)$row['source_sheet'];
                $sourceRow = intval($row['source_row']);
                $rowHash = (string)$row['import_hash'];
                $identity = trim((string)($row['import_identity'] ?? ''));
                if ($identity === '') $identity = acm_import_identity($payload, $sourceSheet, $sourceRow);

                [$existing, $matchReason] = acm_find_existing_import_match(
                    $existingMaps,
                    $payload,
                    $sourceSheet,
                    $sourceRow,
                    $identity,
                    $rowHash
                );

                if ($append && ($existing || strpos($matchReason, 'AMBIGUOUS_') === 0)) {
                    $stats['skipped']++;
                    continue;
                }

                if (strpos($matchReason, 'AMBIGUOUS_') === 0) {
                    throw new Exception('Import stopped because multiple ORDESK records match ' . $sourceSheet . ' row ' . $sourceRow . '. Use the Admin imported-data reset before the clean re-import.');
                }

                if ($existing) {
                    $recordId = intval($existing['id']);
                    if (isset($claimedRecordIds[$recordId])) {
                        throw new Exception(
                            'Import stopped because ' . $sourceSheet . ' row ' . $sourceRow
                            . ' and another workbook row both resolve to Audit record #' . $recordId
                            . '. Review the workbook or use the Admin clean reset before importing.'
                        );
                    }
                    $claimedRecordIds[$recordId] = true;

                    if (acm_import_payload_changed($existing, $payload, $rowHash)) {
                        acm_update_imported_payload(
                            $conn,
                            $existing,
                            $payload,
                            $batch['original_file_name'],
                            $sourceSheet,
                            $sourceRow,
                            $rowHash,
                            $identity,
                            $userId,
                            $userEmail
                        );
                        $action = 'UPDATE';
                        $stats['updated']++;
                    } else {
                        if (!acm_touch_import_source(
                            $conn,
                            $recordId,
                            $batch['original_file_name'],
                            $sourceSheet,
                            $sourceRow,
                            $rowHash,
                            $identity
                        )) {
                            throw new Exception('Unable to refresh source metadata for existing Audit record #' . $recordId . '.');
                        }
                        $action = 'UNCHANGED';
                        $stats['unchanged']++;
                    }
                } else {
                    $recordId = acm_insert_payload(
                        $conn,
                        $payload,
                        $batch['original_file_name'],
                        $sourceSheet,
                        $sourceRow,
                        $rowHash,
                        $userId,
                        $userEmail,
                        $identity
                    );
                    $action = 'NEW';
                    $stats['new']++;
                }

                mysqli_query(
                    $conn,
                    "UPDATE audit_charge_monitoring_import_rows
                     SET validation_status='IMPORTED',
                         import_action=" . acm_sql_q($conn, $action) . ",
                         existing_record_id=" . ($action === 'NEW' ? 'NULL' : intval($recordId)) . ",
                         imported_record_id=" . intval($recordId) . "
                     WHERE id=" . intval($row['id'])
                );
                $stats['processed']++;
            }

            $emailSafe = mysqli_real_escape_string($conn, $userEmail);
            $affected = intval($stats['new'] + $stats['updated']);
            mysqli_query(
                $conn,
                "UPDATE audit_charge_monitoring_import_batches
                 SET status='COMPLETED',
                     imported_rows={$affected},
                     new_rows=" . intval($stats['new']) . ",
                     updated_rows=" . intval($stats['updated']) . ",
                     unchanged_rows=" . intval($stats['unchanged']) . ",
                     committed_by=" . intval($userId) . ",
                     committed_by_email='{$emailSafe}',
                     committed_at=NOW()
                 WHERE id={$batchId}"
            );

            acm_log(
                $conn,
                0,
                'IMPORT-BATCH-' . $batchId,
                'IMPORT_BATCH_UPSERT',
                'PREVIEW',
                'COMPLETED',
                'Import completed' . ($append ? ' (Add to existing data)' : '') . ': ' . intval($stats['new']) . ' new, ' . intval($stats['updated']) . ' updated, ' . intval($stats['unchanged']) . ' unchanged' . ($append ? ', ' . intval($stats['skipped']) . ' already existing skipped' : '') . '. No existing matching record was duplicated.',
                $userId,
                $userEmail
            );

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        } finally {
            @mysqli_query($conn, "SELECT RELEASE_LOCK(" . acm_sql_q($conn, $lockName) . ")");
        }

        return $stats;
    }
}

if (!function_exists('acm_import_batch_undo_check')) {
    function acm_import_batch_undo_check($conn, $batchId) {
        $batchId = intval($batchId);
        $batchRows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_batches WHERE id={$batchId} LIMIT 1");
        if (!$batchRows) return [false, 'Import batch not found.'];
        $batch = $batchRows[0];
        if ($batch['status'] !== 'COMPLETED') return [false, 'Only a completed import batch can be undone.'];

        // UPSERT batches that changed pre-existing records cannot be safely undone
        // without restoring an older payload snapshot. Never delete those records.
        if (acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring_import_rows WHERE batch_id={$batchId} AND import_action='UPDATE'") > 0) {
            return [false, 'This batch updated existing Audit records, so it cannot be undone automatically.'];
        }

        $recordRows = acm_rows($conn, "SELECT c.id,c.created_at,c.updated_at
            FROM audit_charge_monitoring_import_rows ir
            JOIN audit_charge_monitoring c ON c.id=ir.imported_record_id
            WHERE ir.batch_id={$batchId} AND ir.import_action='NEW' AND ir.imported_record_id IS NOT NULL");
        if (!$recordRows) return [false, 'This batch created no new records to undo.'];

        $ids = array_map('intval', array_column($recordRows, 'id'));
        $idList = implode(',', $ids);
        if (acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring_settlements WHERE charge_id IN ({$idList})") > 0) {
            return [false, 'This batch can no longer be undone because a deduction or collection was already recorded.'];
        }
        if (acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring WHERE id IN ({$idList}) AND updated_at > DATE_ADD(created_at, INTERVAL 3 SECOND)") > 0) {
            return [false, 'This batch can no longer be undone because one or more new imported records were already updated.'];
        }
        return [true, ''];
    }
}

if (!function_exists('acm_undo_import_batch')) {
    function acm_undo_import_batch($conn, $batchId, $userId, $userEmail) {
        $batchId = intval($batchId);
        [$allowed, $reason] = acm_import_batch_undo_check($conn, $batchId);
        if (!$allowed) throw new Exception($reason);

        $recordRows = acm_rows($conn, "SELECT c.id,c.record_no
            FROM audit_charge_monitoring_import_rows ir
            JOIN audit_charge_monitoring c ON c.id=ir.imported_record_id
            WHERE ir.batch_id={$batchId} AND ir.import_action='NEW' AND ir.imported_record_id IS NOT NULL");
        $ids = array_map('intval', array_column($recordRows, 'id'));
        $idList = implode(',', $ids);

        mysqli_begin_transaction($conn);
        try {
            if (!mysqli_query($conn, "DELETE FROM audit_charge_monitoring WHERE id IN ({$idList})")) {
                throw new Exception('Unable to remove the new records created by this import batch.');
            }
            mysqli_query($conn, "UPDATE audit_charge_monitoring_import_rows
                SET validation_status='ROLLED_BACK', validation_message='New record from this batch was removed.', imported_record_id=NULL
                WHERE batch_id={$batchId} AND import_action='NEW' AND imported_record_id IS NOT NULL");

            $emailSafe = mysqli_real_escape_string($conn, $userEmail);
            mysqli_query($conn, "UPDATE audit_charge_monitoring_import_batches
                SET status='ROLLED_BACK', imported_rows=0, new_rows=0,
                    committed_by=" . intval($userId) . ", committed_by_email='{$emailSafe}', committed_at=NOW()
                WHERE id={$batchId}");

            acm_log(
                $conn,
                0,
                'IMPORT-BATCH-' . $batchId,
                'IMPORT_BATCH_ROLLBACK',
                'COMPLETED',
                'ROLLED_BACK',
                count($ids) . ' new records created by batch #' . $batchId . ' were removed. Existing/unchanged records were preserved.',
                $userId,
                $userEmail
            );
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        return count($ids);
    }
}

if (!function_exists('acm_xml_escape')) {
    function acm_xml_escape($value) {
        // Strip XML-illegal control chars and "{{"/"}}" so user text cannot break the docx or inject template tokens.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$value);
        $value = str_replace(['{{', '}}'], ['{ {', '} }'], $value);
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('acm_excel_column_name')) {
    function acm_excel_column_name($number) {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }
}

if (!function_exists('acm_export_xlsx')) {
    function acm_export_xlsx($filename, $headers, $rows) {
        if (!class_exists('ZipArchive')) return false;
        $temp = tempnam(sys_get_temp_dir(), 'acm-xlsx-');
        $zip = new ZipArchive();
        if ($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Charges" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Arial"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF245AC4"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $sheetRows = [];
        $allRows = array_merge([$headers], $rows);
        foreach ($allRows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $cells = [];
            foreach (array_values($row) as $colIndex => $value) {
                $ref = acm_excel_column_name($colIndex + 1) . $excelRow;
                $style = $rowIndex === 0 ? ' s="1"' : '';
                if ($rowIndex > 0 && is_numeric($value) && !preg_match('/^0\d+$/', (string)$value)) {
                    $cells[] = '<c r="' . $ref . '"' . $style . '><v>' . acm_xml_escape($value) . '</v></c>';
                } else {
                    $cells[] = '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . acm_xml_escape($value) . '</t></is></c>';
                }
            }
            $sheetRows[] = '<row r="' . $excelRow . '">' . implode('', $cells) . '</row>';
        }
        $lastColumn = acm_excel_column_name(max(1, count($headers)));
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastColumn . max(1, count($allRows)) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData><autoFilter ref="A1:' . $lastColumn . max(1, count($allRows)) . '"/></worksheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . filesize($temp));
        readfile($temp);
        @unlink($temp);
        exit;
    }
}

if (!function_exists('acm_export_excel_fallback')) {
    function acm_export_excel_fallback($filename, $headers, $rows) {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/\.xlsx$/i', '.xls', $filename) . '"');
        echo "\xEF\xBB\xBF";
        echo '<table border="1"><tr>';
        foreach ($headers as $header) echo '<th>' . acm_h($header) . '</th>';
        echo '</tr>';
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $value) echo '<td>' . acm_h($value) . '</td>';
            echo '</tr>';
        }
        echo '</table>';
        exit;
    }
}
?>
