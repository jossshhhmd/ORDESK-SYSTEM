<?php
/*
PATCH V2 426: Area/H.O aliases H.O and H.O. are canonicalized to H.O for dependency metadata.

PATCH V2 340: Authoritative Audit Branch + Parent Filter Catalog

Purpose:
- Branch filter options must come from operational/master branch data, not only
  from charge rows that happen to exist in audit_charge_monitoring.
- Historical Audit branches remain available for 2022+ reporting.
- Branch code is the stable filter key. Display labels do not control SQL.
- Parent-filter metadata (SW/OCAMPOS + Area/H.O) is catalog metadata and is
  never derived from the currently filtered dashboard result set.
- RETAIL workspace ownership is authoritative for SW vs OCAMPOS so stale Audit
  rows cannot mix SilverWorks branches into Ocampos (or hide valid Ocampos branches).
*/

if (!function_exists('abc_normalize_branch_code')) {
    function abc_normalize_branch_code($value) {
        if (function_exists('ordesk_normalize_branch_code')) {
            return ordesk_normalize_branch_code($value);
        }
        $value = strtoupper(trim((string)$value));
        $aliases = [
            'SW ASIA' => 'SWASIA',
            'SW-ASIA' => 'SWASIA',
            'SW ASIAN' => 'SWASIA',
        ];
        return $aliases[$value] ?? $value;
    }
}


if (!function_exists('abc_normalize_business_group')) {
    function abc_normalize_business_group($value) {
        $value = strtoupper(trim((string)$value));
        $compact = preg_replace('/[^A-Z0-9]+/', '', $value);
        if (in_array($compact, ['OCAMPOS','OCAMPO','OCAMPOSGROUP'], true)) return 'OCAMPOS';
        if (in_array($compact, ['SW','SILVERWORKS','SILVERWORK'], true)) return 'SW';
        return $value;
    }
}

if (!function_exists('abc_operational_group_for_branch')) {
    function abc_operational_group_for_branch($value) {
        $code = abc_normalize_branch_code($value);
        if ($code === '') return '';

        // These are the established Ocampos retail workspaces used throughout
        // ORDESK (Jobs, Pouch Delivery, Creatives, Card Ticketing, etc.).
        if (in_array($code, ['OFAR','OGAL','OBIC','OMOA','ORMI','OMEG','OFJI'], true)) return 'OCAMPOS';

        // Explicit SilverWorks workspaces that may have no Audit-history rows yet.
        if (in_array($code, ['STAR','SWASIA','ALTC','MKT2','PITX','SCT3','SNUV','HAB2'], true)) return 'SW';
        return '';
    }
}

if (!function_exists('abc_table_exists')) {
    function abc_table_exists($conn, $table) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $result = @mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('abc_table_columns')) {
    function abc_table_columns($conn, $table) {
        if (!abc_table_exists($conn, $table)) return [];
        $columns = [];
        $result = @mysqli_query($conn, 'SHOW COLUMNS FROM `' . $table . '`');
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $field = (string)($row['Field'] ?? '');
                if ($field !== '') $columns[strtolower($field)] = $field;
            }
        }
        return $columns;
    }
}

if (!function_exists('abc_pick_column')) {
    function abc_pick_column($columns, $candidates) {
        foreach ((array)$candidates as $candidate) {
            $key = strtolower((string)$candidate);
            if (isset($columns[$key])) return $columns[$key];
        }
        return '';
    }
}

if (!function_exists('abc_ident')) {
    function abc_ident($value) {
        $value = (string)$value;
        if (!preg_match('/^[A-Za-z0-9_]+$/', $value)) return '';
        return '`' . $value . '`';
    }
}

if (!function_exists('abc_add_entry')) {
    function abc_add_entry(&$catalog, $code, $label = '', $group = '', $area = '', $source = '', $auditValue = '', $authoritativeGroup = false) {
        $rawCode = strtoupper(trim((string)$code));
        $code = abc_normalize_branch_code($rawCode);
        if ($code === '') return;

        if (!isset($catalog[$code])) {
            $catalog[$code] = [
                'code' => $code,
                'label' => $code,
                'groups' => [],
                'authoritative_groups' => [],
                'areas' => [],
                'pairs' => [],
                'sources' => [],
                'audit_values' => [],
            ];
        }

        $label = trim((string)$label);
        // Preserve the familiar ORDESK branch code as the UI label unless the
        // source has no code at all. Filtering always uses the stable code.
        if ($catalog[$code]['label'] === '' && $label !== '') $catalog[$code]['label'] = $label;

        $group = abc_normalize_business_group($group);
        $area = function_exists('acm_normalize_area_ho') ? acm_normalize_area_ho($area) : strtoupper(trim((string)$area));
        if ($group !== '') {
            $catalog[$code]['groups'][] = $group;
            if ($authoritativeGroup) $catalog[$code]['authoritative_groups'][] = $group;
        }
        if ($area !== '') $catalog[$code]['areas'][] = $area;
        if ($group !== '' && $area !== '') $catalog[$code]['pairs'][] = $group . '~' . $area;
        if ($source !== '') $catalog[$code]['sources'][] = (string)$source;

        $auditValue = strtoupper(trim((string)$auditValue));
        if ($auditValue !== '') $catalog[$code]['audit_values'][] = $auditValue;
    }
}

if (!function_exists('abc_load_master_table')) {
    function abc_load_master_table($conn, &$catalog) {
        // Prefer a real branch master table when the deployed ORDESK database
        // has one. Column discovery keeps this patch compatible with the
        // current database without assuming a schema that may not exist.
        $candidateTables = ['branch_masterlist', 'branch_master', 'branches', 'master_branches', 'branch_locations'];
        foreach ($candidateTables as $table) {
            if (!abc_table_exists($conn, $table)) continue;
            $columns = abc_table_columns($conn, $table);
            $codeCol = abc_pick_column($columns, ['branch_code', 'code', 'branch', 'branch_section', 'branch_id']);
            if ($codeCol === '') continue;
            $nameCol = abc_pick_column($columns, ['branch_name', 'name', 'display_name', 'label']);
            $groupCol = abc_pick_column($columns, ['business_group', 'brand', 'group_name', 'business_unit']);
            $areaCol = abc_pick_column($columns, ['area_ho', 'area', 'region', 'territory']);

            $codeSql = abc_ident($codeCol);
            $nameSql = $nameCol !== '' ? abc_ident($nameCol) : "''";
            $groupSql = $groupCol !== '' ? abc_ident($groupCol) : "''";
            $areaSql = $areaCol !== '' ? abc_ident($areaCol) : "''";
            if ($codeSql === '') continue;

            $sql = "SELECT {$codeSql} branch_code, {$nameSql} branch_name, {$groupSql} business_group, {$areaSql} area_ho FROM `{$table}` WHERE COALESCE(TRIM(CAST({$codeSql} AS CHAR)),'')<>''";
            $result = @mysqli_query($conn, $sql);
            if (!$result) continue;
            while ($row = mysqli_fetch_assoc($result)) {
                abc_add_entry(
                    $catalog,
                    $row['branch_code'] ?? '',
                    $row['branch_name'] ?? '',
                    $row['business_group'] ?? '',
                    $row['area_ho'] ?? '',
                    'MASTER:' . $table,
                    '',
                    trim((string)($row['business_group'] ?? '')) !== ''
                );
            }
            // A valid dedicated master table is authoritative. Additional
            // sources below still preserve historical codes and metadata.
            return $table;
        }
        return '';
    }
}

if (!function_exists('abc_load_user_branches')) {
    function abc_load_user_branches($conn, &$catalog) {
        if (!abc_table_exists($conn, 'users')) return;
        $columns = abc_table_columns($conn, 'users');
        $branchCol = abc_pick_column($columns, ['branch', 'branch_code', 'branch_section']);
        if ($branchCol === '') return;
        $roleCol = abc_pick_column($columns, ['role']);
        $branchSql = abc_ident($branchCol);
        if ($branchSql === '') return;
        $where = "COALESCE(TRIM(CAST({$branchSql} AS CHAR)),'')<>''";
        if ($roleCol !== '') {
            $roleSql = abc_ident($roleCol);
            $where .= " AND UPPER(TRIM(CAST({$roleSql} AS CHAR)))='RETAIL'";
        }
        // Do not filter by ACTIVE status. Inactive Branch accounts may still
        // represent valid historical branches needed by Audit reporting.
        $result = @mysqli_query($conn, "SELECT DISTINCT {$branchSql} branch_code FROM `users` WHERE {$where} ORDER BY {$branchSql}");
        if (!$result) return;
        while ($row = mysqli_fetch_assoc($result)) {
            $branchCode = $row['branch_code'] ?? '';
            $operationalGroup = abc_operational_group_for_branch($branchCode);
            // Every RETAIL workspace in ORDESK belongs to one of the two Audit
            // business groups. Known Ocampos codes are classified explicitly;
            // other RETAIL workspaces are SilverWorks.
            if ($operationalGroup === '') $operationalGroup = 'SW';
            abc_add_entry($catalog, $branchCode, '', $operationalGroup, '', 'USERS', '', true);
        }
    }
}

if (!function_exists('abc_load_audit_master_branches')) {
    function abc_load_audit_master_branches($conn, &$catalog) {
        if (!abc_table_exists($conn, 'audit_charge_master_options')) return;
        $sql = "SELECT option_value FROM audit_charge_master_options WHERE option_group='BRANCH_SECTION' AND COALESCE(option_value,'')<>'' ORDER BY sort_order,option_value";
        $result = @mysqli_query($conn, $sql);
        if (!$result) return;
        while ($row = mysqli_fetch_assoc($result)) {
            abc_add_entry($catalog, $row['option_value'] ?? '', '', '', '', 'AUDIT_MASTER_OPTION');
        }
    }
}

if (!function_exists('abc_load_historical_audit_branches')) {
    function abc_load_historical_audit_branches($conn, &$catalog) {
        if (!abc_table_exists($conn, 'audit_charge_monitoring')) return;
        $sql = "SELECT DISTINCT branch_section,business_group,area_ho FROM audit_charge_monitoring WHERE COALESCE(branch_section,'')<>'' ORDER BY branch_section";
        $result = @mysqli_query($conn, $sql);
        if (!$result) return;
        while ($row = mysqli_fetch_assoc($result)) {
            abc_add_entry(
                $catalog,
                $row['branch_section'] ?? '',
                '',
                $row['business_group'] ?? '',
                $row['area_ho'] ?? '',
                'AUDIT_HISTORY',
                $row['branch_section'] ?? ''
            );
        }
    }
}

if (!function_exists('abc_finalize_catalog')) {
    function abc_finalize_catalog($catalog) {
        foreach ($catalog as &$entry) {
            foreach (['groups', 'authoritative_groups', 'areas', 'pairs', 'sources', 'audit_values'] as $key) {
                $entry[$key] = array_values(array_unique(array_filter($entry[$key] ?? [])));
                sort($entry[$key]);
            }

            // Operational/master ownership wins over stale historical Audit rows.
            // Example: OGAL must remain OCAMPOS even if an old spreadsheet row
            // accidentally tagged it as SW.
            $operationalGroup = abc_operational_group_for_branch($entry['code'] ?? '');
            if ($operationalGroup !== '') {
                // Explicit ORDESK workspace ownership has highest priority for
                // known Ocampos/SilverWorks branches, even over stale master/history rows.
                $entry['groups'] = [$operationalGroup];
                $entry['authoritative_groups'] = [$operationalGroup];
            } elseif (!empty($entry['authoritative_groups'])) {
                $entry['groups'] = $entry['authoritative_groups'];
            }
            if (!empty($entry['authoritative_groups'])) {
                $allowedGroupMap = array_fill_keys($entry['groups'], true);
                $entry['pairs'] = array_values(array_filter($entry['pairs'], function($pair) use ($allowedGroupMap) {
                    $parts = explode('~', (string)$pair, 2);
                    return isset($allowedGroupMap[$parts[0] ?? '']);
                }));
            }

            if (empty($entry['audit_values'])) $entry['audit_values'] = [$entry['code']];
            elseif (!in_array($entry['code'], $entry['audit_values'], true)) $entry['audit_values'][] = $entry['code'];
            sort($entry['audit_values']);
        }
        unset($entry);
        ksort($catalog, SORT_NATURAL | SORT_FLAG_CASE);
        return $catalog;
    }
}

if (!function_exists('abc_load_branch_catalog')) {
    function abc_load_branch_catalog($conn) {
        $catalog = [];
        abc_load_master_table($conn, $catalog);
        abc_load_user_branches($conn, $catalog);
        abc_load_audit_master_branches($conn, $catalog);
        abc_load_historical_audit_branches($conn, $catalog);
        return abc_finalize_catalog($catalog);
    }
}

if (!function_exists('abc_option_map')) {
    function abc_option_map($catalog) {
        $result = [];
        foreach ((array)$catalog as $code => $entry) {
            $result[(string)$code] = trim((string)($entry['label'] ?? '')) ?: (string)$code;
        }
        return $result;
    }
}

if (!function_exists('abc_dependency_meta')) {
    function abc_dependency_meta($catalog) {
        $result = [];
        foreach ((array)$catalog as $code => $entry) {
            $result[(string)$code] = [
                'groups' => array_values($entry['groups'] ?? []),
                'areas' => array_values($entry['areas'] ?? []),
                'pairs' => array_values($entry['pairs'] ?? []),
            ];
        }
        return $result;
    }
}


if (!function_exists('abc_branch_is_compatible')) {
    function abc_branch_is_compatible($entry, $selectedGroups = [], $selectedAreas = []) {
        $groups = array_values(array_unique(array_filter(array_map('abc_normalize_business_group', (array)$selectedGroups))));
        $areas = array_values(array_unique(array_filter(array_map(function($v){ return function_exists('acm_normalize_area_ho') ? acm_normalize_area_ho($v) : strtoupper(trim((string)$v)); }, (array)$selectedAreas))));
        $entryGroups = array_values(array_unique(array_filter(array_map('abc_normalize_business_group', (array)($entry['groups'] ?? [])))));
        $entryAreas = array_values(array_unique(array_filter(array_map(function($v){ return function_exists('acm_normalize_area_ho') ? acm_normalize_area_ho($v) : strtoupper(trim((string)$v)); }, (array)($entry['areas'] ?? [])))));

        if ($groups) {
            if (!$entryGroups || !array_intersect($groups, $entryGroups)) return false;
        }
        if ($areas) {
            if (!$entryAreas || !array_intersect($areas, $entryAreas)) return false;
        }

        $pairs = array_values(array_unique(array_filter((array)($entry['pairs'] ?? []))));
        if ($groups && $areas && $pairs) {
            $matched = false;
            foreach ($pairs as $pair) {
                $parts = explode('~', (string)$pair, 2);
                $pairGroup = abc_normalize_business_group($parts[0] ?? '');
                $pairArea = function_exists('acm_normalize_area_ho') ? acm_normalize_area_ho($parts[1] ?? '') : strtoupper(trim((string)($parts[1] ?? '')));
                if (in_array($pairGroup, $groups, true) && in_array($pairArea, $areas, true)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) return false;
        }
        return true;
    }
}

if (!function_exists('abc_compatible_branch_codes')) {
    function abc_compatible_branch_codes($catalog, $selectedGroups = [], $selectedAreas = [], $preserveCodes = []) {
        $preserve = [];
        foreach ((array)$preserveCodes as $code) {
            $code = abc_normalize_branch_code($code);
            if ($code !== '') $preserve[$code] = true;
        }
        $result = [];
        foreach ((array)$catalog as $code => $entry) {
            $code = abc_normalize_branch_code($code);
            if ($code === '') continue;
            if (isset($preserve[$code]) || abc_branch_is_compatible($entry, $selectedGroups, $selectedAreas)) $result[] = $code;
        }
        $result = array_values(array_unique($result));
        sort($result, SORT_NATURAL | SORT_FLAG_CASE);
        return $result;
    }
}

if (!function_exists('abc_query_values')) {
    function abc_query_values($catalog, $selectedCodes) {
        $values = [];
        foreach ((array)$selectedCodes as $selectedCode) {
            $code = abc_normalize_branch_code($selectedCode);
            if ($code === '') continue;
            $entry = $catalog[$code] ?? null;
            if ($entry) {
                foreach (($entry['audit_values'] ?? []) as $value) {
                    $value = strtoupper(trim((string)$value));
                    if ($value !== '') $values[] = $value;
                }
            }
            $values[] = strtoupper(trim((string)$code));
        }
        return array_values(array_unique(array_filter($values)));
    }
}
