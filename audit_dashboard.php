<?php
/* PATCH V2 426: Canonical Area / H.O value; H.O and H.O. display/filter as one H.O option while historical raw rows remain compatible. */
/* PATCH V2 424: Audit rounding reconciliation tolerance (< ₱0.05 ignored for comparison display only). */
/* PATCH V2 389: Shared read-only Charges Monitoring Dashboard for ADL, HR, MIS, and Billing. */
/* PATCH 357: Custom module View/Manage guard. */
/*
PATCH V2 348: Audit Dashboard Month Filter
- Adds Month beside Year in the existing Audit Dashboard filter row.
- Month filtering applies to the same canonical dataset used by KPIs, charts, branch views, details, and export.
- Preserves all V342-V347 reconciliation, category, negative-adjustment, safe-import, and Employee Charges separation logic.
*/
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/charges_monitoring.php';
require_once __DIR__ . '/helpers/dashboard_report_export.php';
require_once __DIR__ . '/helpers/charges_dashboard_view.php';
require_once __DIR__ . '/helpers/charges_overview.php';
require_once __DIR__ . '/helpers/charges_overview_years.php';
require_once __DIR__ . '/helpers/charges_graph_options.php';
require_once __DIR__ . '/helpers/charges_audit_report.php';
require_once __DIR__ . '/helpers/company_scorecards.php';
require_once __DIR__ . '/helpers/audit_dashboard_dataset.php';
require_once __DIR__ . '/helpers/audit_branch_catalog.php';

ordesk_require_module_access('CHARGES_DASHBOARD', 'This Charges Dashboard is available to Audit, ADL, HR, MIS, Billing, and System Admin accounts.');
ordesk_require_module_manage_on_post('CHARGES_DASHBOARD', 'This shared Charges Dashboard is read-only for your department.');
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userEmail = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$isAuditUser = ($role === 'ADMIN') || (in_array((function_exists('ordesk_effective_role') ? ordesk_effective_role() : $role), ['STAFF', 'MANAGER'], true) && ($department === 'AUDIT' || ordesk_parent_manager_covers(['AUDIT']))); // V2.686: TC = MANAGER
$canManageChargesDashboard = function_exists('ordesk_can_manage_module') && ordesk_can_manage_module('CHARGES_DASHBOARD');
$isSharedChargesViewer = !$canManageChargesDashboard;

try {
    acm_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize the Audit Dashboard.' : acm_h($e->getMessage()));
}

function ad_money($value) {
    return '₱' . number_format((float)$value, 2);
}
function ad_int($value) {
    return number_format((int)$value);
}
function ad_percent($part, $whole) {
    $whole = (float)$whole;
    if ($whole <= 0) return '0.0%';
    return number_format(((float)$part / $whole) * 100, 1) . '%';
}
/* V2.529: Employee comparison totals use nearest-whole-peso rounding.
   Round the completed aggregate, not individual records. Source/database
   amounts and raw exports remain unchanged; real differences are not forced
   to match the financial Total Charges. */
function ad_reconciliation_variance_centavos($referenceAmount, $candidateAmount) {
    return (int)round(abs((float)$candidateAmount - (float)$referenceAmount) * 100);
}
function ad_reconciled_display_amount($referenceAmount, $candidateAmount) {
    $varianceCentavos = ad_reconciliation_variance_centavos($referenceAmount, $candidateAmount);
    $roundedAmount = round((float)$candidateAmount, 0, PHP_ROUND_HALF_UP);
    $ignored = ($varianceCentavos > 0 && abs($roundedAmount - (float)$referenceAmount) < 0.005);
    return [
        'display' => $roundedAmount,
        'raw' => (float)$candidateAmount,
        'variance_centavos' => $varianceCentavos,
        'ignored' => $ignored,
    ];
}
function ad_reconcile_period_totals($referenceData, $candidateData) {
    $result = (array)$candidateData;
    foreach ($result as $period => &$row) {
        $referenceTotal = (float)($referenceData[$period]['total'] ?? 0.0);
        $candidateTotal = (float)($row['total'] ?? 0.0);
        $reconciled = ad_reconciled_display_amount($referenceTotal, $candidateTotal);
        $row['raw_total'] = $candidateTotal;
        $row['total'] = $reconciled['display'];
        $row['rounding_variance_centavos'] = $reconciled['variance_centavos'];
        $row['rounding_variance_ignored'] = $reconciled['ignored'];
    }
    unset($row);
    return $result;
}
function ad_widget($preferences, $key) {
    return in_array($key, $preferences['visible_widgets'] ?? [], true);
}
function ad_safe_style($value) {
    $value = strtolower(trim((string)$value));
    return array_key_exists($value, acm_dashboard_styles()) ? $value : 'analytics';
}
function ad_safe_chart($value) {
    $value = strtolower(trim((string)$value));
    return in_array($value, ['bar','line','donut','table'], true) ? $value : 'bar';
}
function ad_safe_size($value) {
    $value = strtolower(trim((string)$value));
    return in_array($value, ['small','medium','large','full'], true) ? $value : 'medium';
}
function ad_filter_url($params = []) {
    $url = 'audit_dashboard.php';
    if ($params) $url .= '?' . http_build_query($params);
    return $url;
}
function ad_values($raw, $normalizer = null) {
    if ($raw === null || $raw === '') return [];
    if (!is_array($raw)) $raw = [$raw];
    $values = [];
    foreach ($raw as $value) {
        if (is_array($value)) continue;
        $value = trim((string)$value);
        if ($value === '') continue;
        $value = $normalizer ? call_user_func($normalizer, $value) : $value;
        if ($value === '' || $value === null) continue;
        $values[] = $value;
    }
    return array_values(array_unique($values, SORT_REGULAR));
}
function ad_upper($value) {
    return strtoupper(trim((string)$value));
}
function ad_dashboard_category($value) {
    $category = ad_upper($value);
    // Services is no longer a separate Audit Dashboard main category. Keep the
    // stored source row untouched and normalize only the in-memory dashboard view.
    return $category === 'SERVICES' ? 'OTHER_CHARGES' : $category;
}
function ad_dashboard_normalize_rows($rows) {
    $normalized = [];
    foreach ((array)$rows as $row) {
        if (ad_upper($row['category'] ?? '') === 'SERVICES') {
            $row['category'] = 'OTHER_CHARGES';
        }
        $row['area_ho'] = acm_normalize_area_ho($row['area_ho'] ?? '');
        $normalized[] = $row;
    }
    return $normalized;
}

/* PATCH V2 388: normalize SW / OCAMPOS ownership from the authoritative
   Branch Catalog before dashboard filtering. Historical Audit rows can carry a
   stale business_group value (for example STAR tagged as OCAMPOS). The raw
   database value is preserved; only the in-memory dashboard row is corrected. */
function ad_apply_authoritative_branch_ownership($rows, $branchCatalog) {
    $normalized = [];
    foreach ((array)$rows as $row) {
        $branchCode = abc_normalize_branch_code($row['branch_section'] ?? '');
        $entry = ($branchCode !== '' && isset($branchCatalog[$branchCode])) ? $branchCatalog[$branchCode] : null;
        if ($entry) {
            $groups = array_values(array_unique(array_filter(array_map('abc_normalize_business_group', (array)($entry['groups'] ?? [])))));
            if (count($groups) === 1) {
                $rawGroup = abc_normalize_business_group($row['business_group'] ?? '');
                if ($rawGroup !== '' && $rawGroup !== $groups[0]) $row['_raw_business_group'] = $row['business_group'];
                $row['business_group'] = $groups[0];
            }
        }
        $normalized[] = $row;
    }
    return $normalized;
}
function ad_allowed($values, $allowed) {
    $allowedMap = [];
    foreach ($allowed as $value) $allowedMap[(string)$value] = $value;
    $clean = [];
    foreach ($values as $value) {
        $key = (string)$value;
        if (array_key_exists($key, $allowedMap)) $clean[] = $allowedMap[$key];
    }
    return array_values(array_unique($clean, SORT_REGULAR));
}
function ad_prepared_rows($conn, $sql, $types = '', $params = []) {
    if ($types === '' || !$params) return acm_rows($conn, $sql);
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) throw new Exception('Unable to prepare Audit Dashboard query.');
    $bind = array_merge([$types], array_values($params));
    $refs = [];
    foreach ($bind as $key => $value) $refs[$key] = &$bind[$key];
    if (!call_user_func_array([$stmt, 'bind_param'], $refs)) {
        mysqli_stmt_close($stmt);
        throw new Exception('Unable to bind Audit Dashboard filters.');
    }
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new Exception('Unable to load Audit Dashboard data.');
    }
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}
function ad_in_condition($column, $values, $type, &$types, &$params) {
    if (!$values) return '';
    $types .= str_repeat($type, count($values));
    foreach ($values as $value) $params[] = $value;
    return $column . ' IN (' . implode(',', array_fill(0, count($values), '?')) . ')';
}
function ad_build_where($filters, $includeCompany = true) {
    $clauses = [];
    $types = '';
    $params = [];
    $specs = [
        ['c.report_year', $filters['year'] ?? [], 'i'],
        ['c.report_month', $filters['months'] ?? [], 'i'],
        ['c.report_quarter', $filters['quarters'] ?? [], 'i'],
        ['c.business_group', $filters['business_group'] ?? [], 's'],
        ['c.category', $filters['category'] ?? [], 's'],
        ['c.employee_status', $filters['employee_status'] ?? [], 's'],
    ];
    // Company is filtered after canonical mapping when requested. This prevents
    // historical rows with a malformed raw Company value from bypassing the
    // shared Company source of truth or producing dashboard/export mismatches.
    if ($includeCompany) $specs[] = ['c.company', $filters['company'] ?? [], 's'];
    foreach ($specs as $spec) {
        $condition = ad_in_condition($spec[0], $spec[1], $spec[2], $types, $params);
        if ($condition !== '') $clauses[] = $condition;
    }
    // H.O and H.O. are one canonical Area / H.O selection. Expand only at SQL compatibility boundary.
    $areaQueryValues = acm_area_ho_query_values($filters['area_ho'] ?? []);
    if ($areaQueryValues) {
        $condition = ad_in_condition('UPPER(TRIM(c.area_ho))', $areaQueryValues, 's', $types, $params);
        if ($condition !== '') $clauses[] = $condition;
    }
    // Branch values use stable ORDESK branch codes in the UI. Expand those
    // codes to any historical Audit spellings/aliases before filtering rows.
    $branchQueryValues = $filters['branch_query_values'] ?? ($filters['branch'] ?? []);
    if ($branchQueryValues) {
        $condition = ad_in_condition('UPPER(TRIM(c.branch_section))', $branchQueryValues, 's', $types, $params);
        if ($condition !== '') $clauses[] = $condition;
    }

    $details = $filters['detail_category'] ?? [];
    if ($details) {
        $parts = [];
        foreach (['c.detail_category','c.negative_category','c.positive_category'] as $column) {
            $parts[] = ad_in_condition($column, $details, 's', $types, $params);
        }
        $clauses[] = '(' . implode(' OR ', $parts) . ')';
    }
    return [$clauses ? implode(' AND ', $clauses) : '1=1', $types, $params];
}
function ad_option_map($values) {
    $result = [];
    foreach ($values as $value) $result[(string)$value] = (string)$value;
    return $result;
}
function ad_filter_canonical_companies($rows, $selectedCompanies) {
    if (!$selectedCompanies) return array_values((array)$rows);
    $allowed = array_fill_keys(array_map('strval', $selectedCompanies), true);
    return array_values(array_filter((array)$rows, function($row) use ($allowed) {
        $company = trim((string)($row['company'] ?? ''));
        return $company !== '' && isset($allowed[$company]);
    }));
}
function ad_matches_any($values, $selected, $normalizer = null) {
    if (!$selected) return true;
    $wanted = [];
    foreach ((array)$selected as $value) {
        $key = $normalizer ? call_user_func($normalizer, $value) : (string)$value;
        $wanted[(string)$key] = true;
    }
    foreach ((array)$values as $value) {
        $key = $normalizer ? call_user_func($normalizer, $value) : (string)$value;
        if (isset($wanted[(string)$key])) return true;
    }
    return false;
}
function ad_employee_dimension_values($row, $field, $mode = 'source') {
    $direct = [];
    $directValue = $row[$field] ?? '';
    if ($directValue !== '' && $directValue !== null) $direct[] = $directValue;

    $source = [];
    $sourceKey = trim((string)($row['_source_group_key'] ?? ''));
    $sourceMeta = $row['_source_meta'] ?? [];
    if ($sourceKey !== '' && !empty($sourceMeta[$field]) && is_array($sourceMeta[$field])) {
        $source = array_values($sourceMeta[$field]);
    }

    // Employee Charges keeps its own Excel/database dimensions. Source metadata
    // is a fallback only when the Employee row is blank. The source-first mode
    // is reserved for Employee summaries shown while a non-Employee category
    // (Lost Product/SR/etc.) is being inspected.
    if ($mode === 'monitoring') return $direct ?: $source;
    if ($mode === 'source') return $source ?: $direct;

    $values = [];
    foreach (array_merge($direct, $source) as $value) {
        $key = is_scalar($value) ? (string)$value : '';
        if ($key === '') continue;
        $values[$key] = $value;
    }
    return array_values($values);
}
function ad_detail_values($row, $preferSource = false) {
    $values = [];
    foreach (['detail_category','negative_category','positive_category'] as $field) {
        $fieldValues = $preferSource ? ad_employee_dimension_values($row, $field, 'source') : [($row[$field] ?? '')];
        foreach ($fieldValues as $value) {
            $value = ad_upper($value);
            if ($value !== '') $values[$value] = true;
        }
    }
    return array_keys($values);
}
function ad_employee_detail_values($row, $mode = 'source') {
    $values = [];
    foreach (['detail_category','negative_category','positive_category'] as $field) {
        // Employee sheets frequently leave detail fields blank. Keep the direct
        // Excel value when present, but allow the verified source detail as the
        // fallback so Detail Category filtering still works for linked rows.
        $fieldValues = ad_employee_dimension_values($row, $field, $mode);
        if (!$fieldValues && $mode === 'monitoring') $fieldValues = ad_employee_dimension_values($row, $field, 'source');
        foreach ($fieldValues as $value) {
            $value = ad_upper($value);
            if ($value !== '') $values[$value] = true;
        }
    }
    return array_keys($values);
}
function ad_filter_financial_rows($financialRows, $allEmployeeRows, $filters) {
    $statusesBySource = [];
    foreach ((array)$allEmployeeRows as $employeeRow) {
        $sourceKey = trim((string)($employeeRow['_source_group_key'] ?? ''));
        $status = ad_upper($employeeRow['employee_status'] ?? '');
        if ($sourceKey !== '' && $status !== '') $statusesBySource[$sourceKey][$status] = true;
    }

    return array_values(array_filter((array)$financialRows, function($row) use ($filters, $statusesBySource) {
        $category = ad_upper($row['category'] ?? '');
        $isEmployee = ($category === 'EMPLOYEE');

        // Employee Charges uses the Employee-sheet dimensions first. Verified
        // source metadata is only a fallback when an Employee cell is blank.
        $yearValues = $isEmployee ? ad_employee_dimension_values($row, 'report_year', 'monitoring') : [intval($row['report_year'] ?? 0)];
        $monthValues = $isEmployee ? ad_employee_dimension_values($row, 'report_month', 'monitoring') : [intval($row['report_month'] ?? 0)];
        $quarterValues = $isEmployee ? ad_employee_dimension_values($row, 'report_quarter', 'monitoring') : [intval($row['report_quarter'] ?? 0)];
        $groupValues = $isEmployee
            ? array_map('abc_normalize_business_group', ad_employee_dimension_values($row, 'business_group', 'monitoring'))
            : [abc_normalize_business_group($row['business_group'] ?? '')];
        $areaValues = $isEmployee ? array_map('acm_normalize_area_ho', ad_employee_dimension_values($row, 'area_ho', 'monitoring')) : [acm_normalize_area_ho($row['area_ho'] ?? '')];
        $branchValues = $isEmployee
            ? array_map('abc_normalize_branch_code', ad_employee_dimension_values($row, 'branch_section', 'monitoring'))
            : [abc_normalize_branch_code($row['branch_section'] ?? '')];
        $companyValues = $isEmployee
            ? array_map('acm_normalize_company', ad_employee_dimension_values($row, 'company', 'monitoring'))
            : [acm_normalize_company($row['company'] ?? '')];

        if (!ad_matches_any($yearValues, $filters['year'] ?? [], 'intval')) return false;
        if (!ad_matches_any($monthValues, $filters['months'] ?? [], 'intval')) return false;
        if (!ad_matches_any($quarterValues, $filters['quarters'] ?? [], 'intval')) return false;
        if (!ad_matches_any($groupValues, $filters['business_group'] ?? [], 'abc_normalize_business_group')) return false;
        if (!ad_matches_any($areaValues, $filters['area_ho'] ?? [], 'acm_normalize_area_ho')) return false;
        if (!ad_matches_any($branchValues, $filters['branch'] ?? [], 'abc_normalize_branch_code')) return false;
        if (!ad_matches_any($companyValues, $filters['company'] ?? [], 'acm_normalize_company')) return false;

        // Main Category always means the row's own category. A linked Employee
        // record must never be silently reclassified to its source category.
        if (!ad_matches_any([$category], $filters['category'] ?? [], 'ad_upper')) return false;

        if (($filters['detail_category'] ?? [])) {
            $detailValues = $isEmployee
                ? ad_employee_detail_values($row, 'monitoring')
                : ad_detail_values($row, false);
            if (!ad_matches_any($detailValues, $filters['detail_category'], 'ad_upper')) return false;
        }

        $employeeStatuses = $filters['employee_status'] ?? [];
        if ($employeeStatuses) {
            $candidateStatuses = [];
            $directStatus = ad_upper($row['employee_status'] ?? '');
            if ($directStatus !== '') $candidateStatuses[$directStatus] = true;

            // For source-category rows, Employee Status can be resolved from
            // linked Employee Charges rows. For Employee rows, the direct
            // Employee-sheet status remains authoritative.
            if (!$isEmployee) {
                $sourceKey = trim((string)($row['_source_group_key'] ?? ''));
                if ($sourceKey !== '' && isset($statusesBySource[$sourceKey])) {
                    foreach (array_keys($statusesBySource[$sourceKey]) as $status) $candidateStatuses[$status] = true;
                }
            }
            if (!ad_matches_any(array_keys($candidateStatuses), $employeeStatuses, 'ad_upper')) return false;
        }
        return true;
    }));
}
function ad_filter_employee_rows($employeeRows, $filters, $mode = 'auto') {
    $selectedCategories = array_values(array_unique(array_filter(array_map('ad_upper', (array)($filters['category'] ?? [])))));
    $employeeExplicit = in_array('EMPLOYEE', $selectedCategories, true);
    $selectedSourceCategories = array_values(array_filter($selectedCategories, function($category){ return $category !== 'EMPLOYEE'; }));

    // No Main Category filter (or a selection that includes EMPLOYEE) means the
    // Employee sheet itself is the reporting context. A source-only category
    // selection uses linked source metadata so Employee Status/Summary widgets
    // can still describe the selected Lost Product/SR/etc. records.
    $dimensionMode = ($employeeExplicit || !$selectedCategories || $mode === 'monitoring') ? 'monitoring' : 'source';

    return array_values(array_filter((array)$employeeRows, function($row) use ($filters, $selectedCategories, $employeeExplicit, $selectedSourceCategories, $dimensionMode) {
        if (!ad_matches_any(ad_employee_dimension_values($row, 'report_year', $dimensionMode), $filters['year'] ?? [], 'intval')) return false;
        if (!ad_matches_any(ad_employee_dimension_values($row, 'report_month', $dimensionMode), $filters['months'] ?? [], 'intval')) return false;
        if (!ad_matches_any(ad_employee_dimension_values($row, 'report_quarter', $dimensionMode), $filters['quarters'] ?? [], 'intval')) return false;
        if (!ad_matches_any(ad_employee_dimension_values($row, 'business_group', $dimensionMode), $filters['business_group'] ?? [], 'abc_normalize_business_group')) return false;
        if (!ad_matches_any(ad_employee_dimension_values($row, 'area_ho', $dimensionMode), $filters['area_ho'] ?? [], 'acm_normalize_area_ho')) return false;

        $branchValues = array_map('abc_normalize_branch_code', ad_employee_dimension_values($row, 'branch_section', $dimensionMode));
        if (!ad_matches_any($branchValues, $filters['branch'] ?? [], 'abc_normalize_branch_code')) return false;

        $companyValues = array_map('acm_normalize_company', ad_employee_dimension_values($row, 'company', $dimensionMode));
        if (!ad_matches_any($companyValues, $filters['company'] ?? [], 'acm_normalize_company')) return false;

        if ($selectedCategories && !$employeeExplicit) {
            $sourceCategories = array_map('ad_upper', ad_employee_dimension_values($row, 'category', 'source'));
            if (!$selectedSourceCategories || !ad_matches_any($sourceCategories, $selectedSourceCategories, 'ad_upper')) return false;
        }
        // When EMPLOYEE is selected (alone, mixed, or Select All), the Employee
        // row itself is a valid selected category regardless of source link.

        if (($filters['detail_category'] ?? [])) {
            $detailMode = $employeeExplicit || !$selectedCategories ? 'monitoring' : 'source';
            if (!ad_matches_any(ad_employee_detail_values($row, $detailMode), $filters['detail_category'], 'ad_upper')) return false;
        }

        $employeeStatus = ad_upper($row['employee_status'] ?? '');
        if (!ad_matches_any([$employeeStatus], $filters['employee_status'] ?? [], 'ad_upper')) return false;
        return true;
    }));
}
function ad_is_employee_monitoring_view($categoryFilters) {
    $categories = array_values(array_unique(array_filter(array_map('ad_upper', (array)$categoryFilters))));
    return count($categories) === 1 && $categories[0] === 'EMPLOYEE';
}
function ad_selection_summary($options, $selected, $allLabel, $pluralLabel) {
    $total = count($options);
    $count = count($selected);
    if ($count === 0 || ($total > 0 && $count >= $total)) return $allLabel;
    $labels = [];
    foreach ($selected as $value) if (isset($options[(string)$value])) $labels[] = $options[(string)$value];
    if (count($labels) === 1) return $labels[0];
    if (count($labels) === 2) return implode(', ', $labels);
    return count($labels) . ' ' . $pluralLabel . ' Selected';
}
function ad_multiselect($name, $label, $options, $selected, $allLabel, $singular, $plural, $searchPlaceholder = '', $metadata = []) {
    $summary = ad_selection_summary($options, $selected, $allLabel, $plural);
    $selectedMap = array_fill_keys(array_map('strval', $selected), true);
    $allChecked = count($options) > 0 && count($selectedMap) === count($options);
    echo '<div class="filter-field ms-field" data-filter="' . acm_h($name) . '" data-singular="' . acm_h($singular) . '" data-plural="' . acm_h($plural) . '" data-all-label="' . acm_h($allLabel) . '">';
    echo '<label>' . acm_h($label) . '</label><div class="ms-wrap">';
    echo '<button type="button" class="ms-trigger" aria-expanded="false"><span class="ms-summary">' . acm_h($summary) . '</span><span class="ms-chevron" aria-hidden="true">⌄</span></button>';
    echo '<div class="ms-menu" role="group" aria-label="' . acm_h($label) . '">';
    if ($searchPlaceholder !== '') echo '<div class="ms-search-wrap"><input type="search" class="ms-search" placeholder="' . acm_h($searchPlaceholder) . '" autocomplete="off"></div>';
    echo '<label class="ms-option ms-select-all"><input type="checkbox" data-select-all ' . ($allChecked ? 'checked' : '') . '><span>Select All</span></label><div class="ms-options">';
    foreach ($options as $value => $optionLabel) {
        $key = (string)$value;
        $meta = $metadata[$key] ?? [];
        $attrs = '';
        foreach (['groups','areas','pairs','categories'] as $metaKey) {
            if (!empty($meta[$metaKey]) && is_array($meta[$metaKey])) $attrs .= ' data-' . $metaKey . '="' . acm_h(implode('|', $meta[$metaKey])) . '"';
        }
        echo '<label class="ms-option ms-value" data-search="' . acm_h(strtolower($optionLabel)) . '"' . $attrs . '><input type="checkbox" name="' . acm_h($name) . '[]" value="' . acm_h($key) . '" ' . (isset($selectedMap[$key]) ? 'checked' : '') . '><span>' . acm_h($optionLabel) . '</span></label>';
    }
    echo '</div><div class="ms-empty" hidden>No matching options.</div></div></div></div>';
}
function ad_hidden_values($name, $values) {
    foreach ($values as $value) echo '<input type="hidden" name="' . acm_h($name) . '[]" value="' . acm_h($value) . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'save_dashboard_preferences') {
        $style = ad_safe_style($_POST['dashboard_style'] ?? 'analytics');
        $chart = ad_safe_chart($_POST['chart_type'] ?? 'bar');
        $size = ad_safe_size($_POST['widget_size'] ?? 'medium');
        $widgets = $_POST['visible_widgets'] ?? [];
        $year = intval($_POST['default_year'] ?? date('Y'));
        $quarters = $_POST['default_quarters'] ?? [1,2,3,4];
        if (!acm_save_dashboard_preferences($conn, $userId, $style, $chart, $size, $widgets, $year, $quarters)) {
            $_SESSION['audit_dashboard_error'] = 'Unable to save dashboard preferences.';
        } else {
            $_SESSION['audit_dashboard_success'] = 'Dashboard style saved for your Audit account.';
        }
        header('Location: audit_dashboard.php');
        exit;
    }
    if ($action === 'save_donut_value_display') {
        $displayMode = strtolower(trim((string)($_POST['donut_value_display'] ?? 'both')));
        if (!in_array($displayMode, ['amount','percentage','both'], true)) $displayMode = 'both';
        if (!acm_save_donut_value_display($conn, $userId, $displayMode)) {
            $_SESSION['audit_dashboard_error'] = 'Unable to save donut display preference.';
        }
        $returnUri = (string)($_SERVER['REQUEST_URI'] ?? 'audit_dashboard.php');
        if ($returnUri === '' || !preg_match('~/audit_dashboard(\.php)?(\?|$)~', $returnUri) || preg_match('/[\r\n]/', $returnUri)) $returnUri = 'audit_dashboard.php';
        header('Location: ' . $returnUri);
        exit;
    }
    if ($action === 'reset_dashboard_preferences') {
        acm_reset_dashboard_preferences($conn, $userId);
        $_SESSION['audit_dashboard_success'] = 'Dashboard reset to the default Audit layout.';
        header('Location: audit_dashboard.php');
        exit;
    }
}

$success = trim((string)($_SESSION['audit_dashboard_success'] ?? ''));
$error = trim((string)($_SESSION['audit_dashboard_error'] ?? ''));
unset($_SESSION['audit_dashboard_success'], $_SESSION['audit_dashboard_error']);

$preferences = acm_get_dashboard_preferences($conn, $userId);
$dashboardStyle = ad_safe_style($_GET['style'] ?? $preferences['dashboard_style']);
$chartType = ad_safe_chart($_GET['chart'] ?? $preferences['chart_type']);
$widgetSize = ad_safe_size($_GET['size'] ?? $preferences['widget_size']);
$donutValueDisplay = strtolower(trim((string)($preferences['donut_value_display'] ?? 'both')));
if (!in_array($donutValueDisplay, ['amount','percentage','both'], true)) $donutValueDisplay = 'both';
$trendPeriod = strtolower(trim((string)($_GET['trend_period'] ?? 'quarterly')));
if (!in_array($trendPeriod, ['quarterly', 'monthly'], true)) $trendPeriod = 'quarterly';
$workspace = strtolower(trim((string)($_GET['workspace'] ?? 'overview')));
if (!in_array($workspace, ['overview', 'trends', 'branch_company', 'matrix', 'management'], true)) $workspace = 'overview';
$filtersSubmitted = isset($_GET['filters_submitted']);

/* Year filter: keep the established 2022-2026 reporting range, then merge any real years found in Audit data.
   This lets future years (for example 2027) appear automatically once records exist. */
$yearOptions = [2022, 2023, 2024, 2025, 2026];
$yearRows = acm_rows($conn, "SELECT DISTINCT report_year FROM audit_charge_monitoring WHERE report_year IS NOT NULL AND report_year > 0 ORDER BY report_year DESC");
foreach ($yearRows as $row) {
    $yearValue = intval($row['report_year'] ?? 0);
    if ($yearValue > 0) $yearOptions[] = $yearValue;
}
$yearOptions = array_values(array_unique($yearOptions));
rsort($yearOptions, SORT_NUMERIC);
$latestYearOption = $yearOptions[0] ?? intval(date('Y'));
$latestDataYear = $yearRows ? max(array_map('intval', array_column($yearRows, 'report_year'))) : intval(date('Y'));
$monthOptions = [];
for ($monthNo = 1; $monthNo <= 12; $monthNo++) $monthOptions[$monthNo] = acm_month_name($monthNo);
$businessGroupOptions = array_values(array_unique(array_merge(acm_master_options($conn, 'BUSINESS_GROUP'), array_column(acm_rows($conn, "SELECT DISTINCT business_group FROM audit_charge_monitoring WHERE COALESCE(business_group,'')<>'' ORDER BY business_group"), 'business_group'))));
$areaOptions = array_values(array_unique(array_merge(acm_master_options($conn, 'AREA_HO'), array_column(acm_rows($conn, "SELECT DISTINCT area_ho FROM audit_charge_monitoring WHERE COALESCE(area_ho,'')<>'' ORDER BY area_ho"), 'area_ho'))));
// Branch catalog remains independent from the currently matching charge rows.
// Parent-filter metadata comes from authoritative operational/master ownership
// where available, while historical Audit rows are fallback metadata only.
$branchCatalog = abc_load_branch_catalog($conn);
$branchOptionMap = abc_option_map($branchCatalog);
$branchOptions = array_keys($branchOptionMap);
// Company choices come from the Audit Company masterlist/shared company service.
// Never learn Company filter values from arbitrary charge rows; malformed rows
// must not turn employee/person names into selectable companies.
$companyOptions = acm_company_options($conn);
$employeeStatusOptions = array_values(array_unique(array_merge(acm_master_options($conn, 'EMPLOYEE_STATUS'), array_column(acm_rows($conn, "SELECT DISTINCT employee_status FROM audit_charge_monitoring WHERE COALESCE(employee_status,'')<>'' ORDER BY employee_status"), 'employee_status'))));
$businessGroupOptions = array_values(array_unique(array_filter(array_map('abc_normalize_business_group', $businessGroupOptions))));
$areaOptions = array_values(array_unique(array_filter(array_map('acm_normalize_area_ho', $areaOptions))));
// ADL: dashboard rows and the Branch filter are limited to the ADL scope branches (Billing/HR/MIS unchanged).
$adDashActor = acm_actor();
$adDashAdlScope = $adDashActor['kind'] === 'ADL' ? ' AND ' . acm_scope_where($conn, $adDashActor) : '';
if ($adDashAdlScope !== '') $branchOptions = array_values(array_intersect($branchOptions, acm_adl_scope_branches()));
$employeeStatusOptions = array_values(array_unique(array_filter(array_map('ad_upper', $employeeStatusOptions))));
sort($businessGroupOptions); sort($areaOptions); sort($employeeStatusOptions); sort($companyOptions);

$categories = acm_categories();
$categoryOptions = [];
foreach ($categories as $key => $meta) {
    if ($key === 'SERVICES') continue;
    $categoryOptions[$key] = $key === 'EMPLOYEE' ? 'Employee Charges' : $meta['label'];
}

$allDetailRows = acm_rows($conn, "SELECT detail_value FROM (
    SELECT DISTINCT detail_category detail_value FROM audit_charge_monitoring WHERE COALESCE(detail_category,'')<>''
    UNION SELECT DISTINCT negative_category FROM audit_charge_monitoring WHERE COALESCE(negative_category,'')<>''
    UNION SELECT DISTINCT positive_category FROM audit_charge_monitoring WHERE COALESCE(positive_category,'')<>''
) x ORDER BY detail_value");
$allDetailOptions = [];
foreach ($allDetailRows as $row) {
    $value = ad_upper($row['detail_value'] ?? '');
    if ($value !== '') $allDetailOptions[] = $value;
}
foreach (array_keys($categories) as $catKey) $allDetailOptions = array_merge($allDetailOptions, acm_master_options($conn, 'DETAIL_CATEGORY', $catKey));
$allDetailOptions = array_values(array_unique(array_filter(array_map('ad_upper', $allDetailOptions))));
sort($allDetailOptions);

/* Dependency metadata is UI-only. It never replaces backend validation.
   Branch relationships come from the authoritative catalog when available and
   are supplemented by historical Audit data inside abc_load_branch_catalog(). */
$branchMeta = abc_dependency_meta($branchCatalog);

$detailMeta = [];
$detailRelationRows = acm_rows($conn, "SELECT category,detail_value FROM (
    SELECT category,detail_category detail_value FROM audit_charge_monitoring WHERE COALESCE(detail_category,'')<>''
    UNION SELECT category,negative_category FROM audit_charge_monitoring WHERE COALESCE(negative_category,'')<>''
    UNION SELECT category,positive_category FROM audit_charge_monitoring WHERE COALESCE(positive_category,'')<>''
) d WHERE COALESCE(detail_value,'')<>''");
foreach ($detailRelationRows as $row) {
    $detailKey = ad_upper($row['detail_value'] ?? '');
    $catKey = ad_dashboard_category($row['category'] ?? '');
    if ($detailKey === '' || !isset($categoryOptions[$catKey])) continue;
    if (!isset($detailMeta[$detailKey])) $detailMeta[$detailKey] = ['categories'=>[]];
    $detailMeta[$detailKey]['categories'][] = $catKey;
}
foreach (array_keys($categories) as $sourceCatKey) {
    $catKey = ad_dashboard_category($sourceCatKey);
    if (!isset($categoryOptions[$catKey])) continue;
    foreach (acm_master_options($conn, 'DETAIL_CATEGORY', $sourceCatKey) as $detailValue) {
        $detailKey = ad_upper($detailValue);
        if (!isset($detailMeta[$detailKey])) $detailMeta[$detailKey] = ['categories'=>[]];
        $detailMeta[$detailKey]['categories'][] = $catKey;
    }
}
foreach ($detailMeta as &$meta) $meta['categories'] = array_values(array_unique($meta['categories']));
unset($meta);

/* Employee Charges Monitoring can be linked to any source category. Keep all
   existing Detail Category options available when Employee Charges is selected;
   backend filtering will still return only rows that actually match. */
if (isset($categories['EMPLOYEE'])) {
    foreach ($allDetailOptions as $detailValue) {
        if (!isset($detailMeta[$detailValue])) $detailMeta[$detailValue] = ['categories'=>[]];
        if (!in_array('EMPLOYEE', $detailMeta[$detailValue]['categories'], true)) $detailMeta[$detailValue]['categories'][] = 'EMPLOYEE';
    }
}

$defaultYear = intval($preferences['default_year'] ?? date('Y'));
if (!in_array($defaultYear, $yearOptions, true)) $defaultYear = $latestYearOption;
$yearRaw = $filtersSubmitted ? ($_GET['year'] ?? []) : [$workspace === 'overview' ? $latestDataYear : $defaultYear];
$monthRaw = $filtersSubmitted ? ($_GET['months'] ?? []) : [];
$quarterRaw = $filtersSubmitted ? ($_GET['quarters'] ?? []) : ($workspace === 'overview' ? [] : ($preferences['default_quarters'] ?? [1,2,3,4]));
$yearsSelected = ad_allowed(array_map('intval', ad_values($yearRaw)), $yearOptions);
$months = ad_allowed(array_map('intval', ad_values($monthRaw)), range(1,12));
$quarters = ad_allowed(array_map('intval', ad_values($quarterRaw)), [1,2,3,4]);
// V2.635: the years keep the order they were chosen in (year[]=2025&year[]=2026 shows 2025 first); a plain filter submit still lists newest first.
sort($months); sort($quarters);
$businessGroups = ad_allowed(ad_values($_GET['business_group'] ?? [], 'abc_normalize_business_group'), $businessGroupOptions);
$areas = ad_allowed(ad_values($_GET['area_ho'] ?? [], 'acm_normalize_area_ho'), $areaOptions);
$branches = ad_allowed(ad_values($_GET['branch'] ?? [], 'abc_normalize_branch_code'), $branchOptions);
$companies = ad_allowed(ad_values($_GET['company'] ?? [], 'acm_normalize_company'), $companyOptions);
$requestedCategoryFilters = ad_values($_GET['category'] ?? [], 'ad_dashboard_category');
$categoryFilters = ad_allowed($requestedCategoryFilters, array_keys($categoryOptions));
$detailCategories = ad_allowed(ad_values($_GET['detail_category'] ?? [], 'ad_upper'), $allDetailOptions);
$employeeStatuses = ad_allowed(ad_values($_GET['employee_status'] ?? [], 'ad_upper'), $employeeStatusOptions);

/* Filter selections are never rewritten on the server. Dependency metadata
   only helps users browse compatible options in the UI. If a user deliberately
   selects Branch + Area + Company + Category combinations, the backend applies
   the exact intersection instead of silently dropping one of the filters. */

$effectiveYears = $yearsSelected ?: $yearOptions;
$effectiveMonths = $months ?: range(1,12);
$effectiveQuarters = $quarters ?: [1,2,3,4];
$filters = [
    'year' => $effectiveYears,
    'months' => $effectiveMonths,
    'quarters' => $effectiveQuarters,
    'business_group' => $businessGroups,
    'area_ho' => $areas,
    'branch' => $branches,
    'branch_query_values' => abc_query_values($branchCatalog, $branches),
    'company' => $companies,
    'category' => $categoryFilters,
    'detail_category' => $detailCategories,
    'employee_status' => $employeeStatuses,
];
$displayYears = $effectiveYears;
$displayMonths = $effectiveMonths;
$displayQuarters = $effectiveQuarters;
$yearLabel = implode(' + ', $displayYears);
$monthLabel = count($months) === 0 || count($months) === 12
    ? 'All Months'
    : implode(' + ', array_map(function($m){ return acm_month_name($m); }, $displayMonths));
$quarterLabel = implode(' + ', array_map(function($q){ return 'Q' . $q; }, $displayQuarters));
// V2.559: Show applied selection, not unsaved checkbox edits.
$areaFilterLabel = !$areas || count($areas) === count($areaOptions) ? 'All Areas' : implode(' + ', $areas);

/*
 * Canonical Audit dataset.
 *
 * Load the year scope once, normalize Company values, and attach optional
 * source metadata to Employee rows before applying dashboard filters. Every
 * valid row keeps its own Main Category and remains countable; Control No.
 * relationships are used only for safe fallback/filter context.
 */
/* V2.543: Only explicitly selected years are queried; comparison is by year. */
$overviewComparisonRequested = false;
$overviewCompare = false;
$overviewPreviousYears = [];
$scopeFilters = ['year' => $effectiveYears];
[$scopeWhereSql, $scopeWhereTypes, $scopeWhereParams] = ad_build_where($scopeFilters, false);
$scopeRows = ad_prepared_rows(
    $conn,
    // Billing flow: a charge counts from submit (acm_counted_sql: not Draft/Returned/Cancelled/Charges Status Cancel); CANCELLED/REVERSED rows are left out like the Home card (dashboard.php); ADL sees only its scope branches.
    "SELECT c.* FROM audit_charge_monitoring c WHERE {$scopeWhereSql} AND c.status NOT IN ('CANCELLED','REVERSED') AND " . acm_counted_sql('c') . $adDashAdlScope . " ORDER BY c.transaction_date DESC,c.id DESC",
    $scopeWhereTypes,
    $scopeWhereParams
);
$scopeRows = acm_apply_company_mapping($conn, $scopeRows);
$scopeRows = ad_apply_authoritative_branch_ownership($scopeRows, $branchCatalog);
$scopeRows = ad_dashboard_normalize_rows($scopeRows);
$covUniverse = null;
if ($overviewCompare) {
    $covUniverse = ada_prepare_dataset(array_values(array_filter($scopeRows, function ($row) use ($overviewPreviousYears) {
        return in_array(intval($row['report_year'] ?? 0), $overviewPreviousYears, true);
    })));
    $scopeRows = array_values(array_filter($scopeRows, function ($row) use ($effectiveYears) {
        return in_array(intval($row['report_year'] ?? 0), $effectiveYears, true);
    }));
}
$auditUniverse = ada_prepare_dataset($scopeRows);
$employeeMonitoringView = ad_is_employee_monitoring_view($categoryFilters);
$trendDataMode = strtolower(trim((string)($_GET['trend_data'] ?? ($employeeMonitoringView ? 'employee' : 'total'))));
if (!in_array($trendDataMode, ['total', 'employee'], true)) $trendDataMode = $employeeMonitoringView ? 'employee' : 'total';
$financialRows = ad_filter_financial_rows($auditUniverse['financial_rows'], $auditUniverse['employee_rows'], $filters);
$employeeRows = ad_filter_employee_rows($auditUniverse['employee_rows'], $filters, 'auto');

/* One additive dataset for every dashboard/filter combination. Employee Charges
   is a normal Main Category, including when Select All / All Categories is used.
   The Employee-only view is simply the same shared dataset filtered to EMPLOYEE. */
$dashboardRows = $financialRows;
$dashboardAmountLabel = 'Total Charges';
$dashboardModeDescription = $employeeMonitoringView
    ? 'Employee Charges records for the selected filters.'
    : 'Total Charges excludes Employee Charges and includes Lost Product, SR, Accountability, and Other Charges only.';

if (!empty($_GET['export']) && strtolower((string)$_GET['export']) === 'xlsx') {
    if (!$canManageChargesDashboard) {
        ordesk_forbidden('Export is available only to Audit/System Admin Charges Report managers.');
    }
    /* Export uses the exact rows currently represented by the dashboard. */
    $exportRows = $dashboardRows;
    $headers = ['Record No','Main Category','Detail Category','Negative Category','Positive Category','Transaction Date','Year','Month','Quarter','SW/Ocampos','Area/H.O','Branch/Section','Company','Control No','Employee Code','Employee Name','Employee Status','Charge Status','Code','Negative Code','Negative Qty','Positive Code','Positive Qty','Particular','Quantity','Charge Amount','System Status','Remarks'];
    $rows = [];
    foreach ($exportRows as $row) {
        $rows[] = [
            $row['record_no'], acm_category_label($row['category']), $row['detail_category'], $row['negative_category'], $row['positive_category'], $row['transaction_date'],
            $row['report_year'], acm_month_name($row['report_month']), 'Q' . $row['report_quarter'], $row['business_group'], acm_normalize_area_ho($row['area_ho'] ?? ''), $row['branch_section'], $row['company'], $row['control_no'],
            $row['employee_code'], $row['employee_name'], $row['employee_status'], $row['charge_status'], $row['code'], $row['code_negative'], $row['qty_negative'], $row['code_positive'], $row['qty_positive'],
            $row['particular'], $row['quantity'], $row['charge_amount'], $row['status'], $row['remarks']
        ];
    }
    $filename = 'ORDESK-Audit-Dashboard-' . implode('-', $displayYears) . '-' . date('Ymd-His') . '.xlsx';
    if (!acm_export_xlsx($filename, $headers, $rows)) acm_export_excel_fallback($filename, $headers, $rows);
}

$employeeMonitoringCard = ada_employee_card_total($employeeRows);

/* PATCH V2 343 financial split.
   Employee Charges is a separate monitoring/charge stream and must never inflate
   the Audit Dashboard Total Charges. The Total Charges KPI and all normal
   total-linked analytics use only the four financial categories requested by Audit:
   LOST_PRODUCT + SR + ACCOUNTABILITY + OTHER_CHARGES.

   Keep the full dashboardRows dataset intact for filters, Employee Charges card,
   detailed report, and export. This prevents data loss while separating the totals. */
$totalChargeCategories = ['LOST_PRODUCT', 'SR', 'ACCOUNTABILITY', 'OTHER_CHARGES'];
$totalChargeRows = array_values(array_filter($dashboardRows, function($row) use ($totalChargeCategories) {
    return in_array(ad_upper($row['category'] ?? ''), $totalChargeCategories, true);
}));

$kpi = ada_kpi($totalChargeRows);
$allCategoryTotals = ada_category_totals($dashboardRows);
$totalCategoryTotals = ada_category_totals($totalChargeRows);
$categoryMap = [];
foreach ($allCategoryTotals as $row) $categoryMap[$row['category']] = $row;

/* V2.529: Apply the same whole-peso display rule for every selected year:
   positive totals below .50 round down; .50 and above round up. Keep the
   original Employee aggregate available for source auditing and raw exports. */
$employeeRawTotal = (float)($categoryMap['EMPLOYEE']['total'] ?? 0.0);
$employeeReconciliation = ad_reconciled_display_amount((float)$kpi['total_charges'], $employeeRawTotal);
$employeeDisplayTotal = (float)$employeeReconciliation['display'];
$employeeRoundingIgnored = !empty($employeeReconciliation['ignored']);
$employeeRoundingVarianceCentavos = intval($employeeReconciliation['variance_centavos']);

/* In an Employee Charges-only filter, preserve the existing Employee analytics
   experience. In every other filter mode, charts that represent Total Charges
   follow the non-Employee financial dataset so they reconcile with the KPI. */
$analyticsRows = $employeeMonitoringView ? $dashboardRows : $totalChargeRows;
$analyticsKpi = ada_kpi($analyticsRows);
$categoryTotals = ada_category_totals($analyticsRows);

/* Runtime reconciliation invariant for Total Charges. Employee Charges is
   intentionally excluded, so only totalCategoryTotals must reconcile with $kpi. */
$canonicalCategoryTotal = 0.0;
$canonicalCategoryRecords = 0;
foreach ($totalCategoryTotals as $row) {
    $canonicalCategoryTotal += (float)$row['total'];
    $canonicalCategoryRecords += intval($row['records']);
}
if (abs($canonicalCategoryTotal - (float)$kpi['total_charges']) > 0.009 || $canonicalCategoryRecords !== intval($kpi['records'])) {
    error_log('[ORDESK Audit Dashboard] Total Charges reconciliation failed. KPI=' . intval($kpi['records']) . '/' . $kpi['total_charges'] . ' FinancialCategories=' . $canonicalCategoryRecords . '/' . $canonicalCategoryTotal);
}

/* PATCH V2 413: the approved dashboard keeps Total Charges and Employee Charges
   visibly separate while allowing either dataset to drive the same Monthly / Quarterly
   trend card. This is presentation-level selection only; accounting/category rules are
   unchanged. */
$trendRows = $trendDataMode === 'employee' ? $employeeRows : $totalChargeRows;
$trendKpi = ada_kpi($trendRows);
$totalMonthData = ada_month_totals($totalChargeRows);
$totalQuarterData = ada_quarter_totals($totalChargeRows);
if ($trendDataMode === 'employee') {
    $monthData = ad_reconcile_period_totals($totalMonthData, ada_month_totals($employeeRows));
    $quarterData = ad_reconcile_period_totals($totalQuarterData, ada_quarter_totals($employeeRows));
    $trendKpi['raw_total_charges'] = (float)$trendKpi['total_charges'];
    $trendKpi['total_charges'] = $employeeDisplayTotal;
    $trendKpi['rounding_variance_centavos'] = $employeeRoundingVarianceCentavos;
    $trendKpi['rounding_variance_ignored'] = $employeeRoundingIgnored;
} else {
    $monthData = $totalMonthData;
    $quarterData = $totalQuarterData;
}
$trendMonths = range(1, 12);
$trendQuarters = range(1, 4);
$monthMax = 1;
foreach ($trendMonths as $m) $monthMax = max($monthMax, (float)$monthData[$m]['total']);
$quarterMax = 1;
foreach ($trendQuarters as $q) $quarterMax = max($quarterMax, (float)$quarterData[$q]['total']);
$trendYearLabel = $yearsSelected ? implode(' + ', $yearsSelected) : 'All Years';

/* PATCH V2 418: Branch & Company workspace must show the complete authoritative
   lists instead of a hidden Top-10 slice. Active filtered totals remain the
   source for amounts/records; zero-activity catalog entries are appended with
   0 records / ₱0.00 and sorted below active entries. Overview still uses an
   explicit top-five slice for its compact preview. */
$branchActiveTotals = ada_group_totals($analyticsRows, 'branch_section');
$branchListOptions = $branches
    ? array_values(array_unique(array_map('abc_normalize_branch_code', $branches)))
    : abc_compatible_branch_codes($branchCatalog, $businessGroups, $areas, []);
$branchTotalsMap = [];
foreach ($branchActiveTotals as $row) {
    $code = abc_normalize_branch_code($row['branch_section'] ?? '');
    if ($code === '') continue;
    $row['branch_section'] = $code;
    $branchTotalsMap[$code] = $row;
}
foreach ($branchListOptions as $code) {
    $code = abc_normalize_branch_code($code);
    if ($code === '' || isset($branchTotalsMap[$code])) continue;
    $branchTotalsMap[$code] = ['branch_section'=>$code,'records'=>0,'total'=>0.0];
}
$branchTotals = array_values($branchTotalsMap);
usort($branchTotals, function($a, $b) {
    $totalCompare = ((float)$b['total']) <=> ((float)$a['total']);
    if ($totalCompare !== 0) return $totalCompare;
    $recordCompare = ((int)$b['records']) <=> ((int)$a['records']);
    if ($recordCompare !== 0) return $recordCompare;
    return strnatcasecmp((string)$a['branch_section'], (string)$b['branch_section']);
});
$branchMax = 1;
foreach ($branchTotals as $row) $branchMax = max($branchMax, (float)$row['total']);

// dashboardRows already carry the canonical Company field from the shared mapping service.
// PATCH V2 429: All Company Breakdown continues to show the complete Company
// master/catalog (including zero-activity companies), except for the two
// explicitly hidden display-only entries requested by Audit: Ocampo's Fine
// Jewellery and SilverWorks. This does NOT delete/deactivate those companies or
// alter filters, imports, exports, historical records, or the masterlist.
$companyBreakdownHiddenNames = [
    "OCAMPO'S FINE JEWELLERY" => true,
    'SILVERWORKS' => true,
];
$companyBreakdownIsHidden = function($companyValue) use ($companyBreakdownHiddenNames) {
    $company = acm_normalize_company($companyValue);
    // Normalize apostrophe variants for display matching only.
    $company = str_replace(["’", "`"], "'", $company);
    return $company !== '' && isset($companyBreakdownHiddenNames[$company]);
};

$companyActiveTotals = ada_group_totals($analyticsRows, 'company');
$companyListOptions = $companies ? $companies : $companyOptions;
$companyTotalsMap = [];
foreach ($companyActiveTotals as $row) {
    $company = acm_normalize_company($row['company'] ?? '');
    if ($company === '' || $companyBreakdownIsHidden($company)) continue;
    $row['company'] = $company;
    $companyTotalsMap[$company] = $row;
}
foreach ($companyListOptions as $companyValue) {
    $company = acm_normalize_company($companyValue);
    if ($company === '' || $companyBreakdownIsHidden($company) || isset($companyTotalsMap[$company])) continue;
    $companyTotalsMap[$company] = ['company'=>$company,'records'=>0,'total'=>0.0];
}
$companyTotals = array_values($companyTotalsMap);
usort($companyTotals, function($a, $b) {
    $totalCompare = ((float)$b['total']) <=> ((float)$a['total']);
    if ($totalCompare !== 0) return $totalCompare;
    $recordCompare = ((int)$b['records']) <=> ((int)$a['records']);
    if ($recordCompare !== 0) return $recordCompare;
    return strnatcasecmp((string)$a['company'], (string)$b['company']);
});
$companyMax = 1;
foreach ($companyTotals as $row) $companyMax = max($companyMax, (float)$row['total']);
$employeeStatusRows = ada_employee_status_totals($employeeRows);

/* Settlements reconcile only against canonical financial charge IDs. */
$settledByCharge = [];
$financialIds = array_values(array_filter(array_map(function($row){ return intval($row['id'] ?? 0); }, $financialRows)));
if ($financialIds) {
    $settlementTypes = str_repeat('i', count($financialIds));
    $settlementPlaceholders = implode(',', array_fill(0, count($financialIds), '?'));
    $settlementDataRows = ad_prepared_rows(
        $conn,
        "SELECT charge_id,COALESCE(SUM(amount),0) settled FROM audit_charge_monitoring_settlements WHERE charge_id IN ({$settlementPlaceholders}) GROUP BY charge_id",
        $settlementTypes,
        $financialIds
    );
    foreach ($settlementDataRows as $settlementRow) $settledByCharge[intval($settlementRow['charge_id'])] = (float)$settlementRow['settled'];
}
$financial = ['outstanding'=>0.0,'settled'=>0.0,'open_records'=>0];
foreach ($financialRows as $row) {
    if (!ada_is_active_charge($row)) continue;
    $amount = (float)$row['charge_amount'];
    $settled = (float)($settledByCharge[intval($row['id'] ?? 0)] ?? 0);
    $outstanding = max($amount - $settled, 0);
    $financial['settled'] += $settled;
    $financial['outstanding'] += $outstanding;
    if ($outstanding > 0) $financial['open_records']++;
}

$topBranch = $branchTotals[0] ?? ['branch_section'=>'-','total'=>0,'records'=>0];
$topCategory = $categoryTotals[0] ?? ['category'=>'','total'=>0,'records'=>0];

/* Employee summary uses the filtered Employee monitoring rows, not the financial
   source rows. This keeps employee accountability visible without double-counting. */
$showEmployeeChargeSummary = !$categoryFilters || in_array('EMPLOYEE', $categoryFilters, true);
$employeeSummary = $showEmployeeChargeSummary ? ada_employee_summary($employeeRows) : [];

$focusBranchOptions = $branchListOptions;
$focusBranch = abc_normalize_branch_code($_GET['focus_branch'] ?? '');
if ($focusBranch !== '' && !in_array($focusBranch, $focusBranchOptions, true)) $focusBranch = '';
$selectedBranch = $focusBranch !== '' ? $focusBranch : (count($branches) === 1 ? $branches[0] : abc_normalize_branch_code($topBranch['branch_section'] ?? ''));
$branchKpi = ['records'=>0,'total'=>0];
$branchCategoryRows = [];
$branchMonthRows = [];
if ($selectedBranch !== '') {
    /* Branch Focus is a view of the already-filtered canonical dataset. It must
       never run a second query with different transaction classification. */
    $branchFinancialRows = array_values(array_filter($analyticsRows, function($row) use ($selectedBranch) {
        return abc_normalize_branch_code($row['branch_section'] ?? '') === $selectedBranch;
    }));
    $branchKpiRaw = ada_kpi($branchFinancialRows);
    $branchKpi = ['records'=>$branchKpiRaw['records'],'total'=>$branchKpiRaw['total_charges']];
    $branchCategoryRows = ada_category_totals($branchFinancialRows);
    $branchMonthRows = ada_group_totals($branchFinancialRows, 'report_month');
}
$branchMonthData = [];
$branchMonthMax = 1;
for ($m=1; $m<=12; $m++) {
    $found = ['records'=>0,'total'=>0];
    foreach ($branchMonthRows as $row) if (intval($row['report_month'] ?? 0) === $m) { $found = $row; break; }
    $branchMonthData[$m] = ['records'=>intval($found['records']),'total'=>(float)$found['total']];
    $branchMonthMax = max($branchMonthMax, (float)$found['total']);
}

$matrixRows = ada_matrix_rows($analyticsRows, 15);
$detailRows = array_slice($dashboardRows, 0, 40);

/* Values for the selected Charges Trend view. */
$trendIsMonthly = $trendPeriod === 'monthly';
$trendPositions = $trendIsMonthly ? $trendMonths : $trendQuarters;
$trendData = $trendIsMonthly ? $monthData : $quarterData;
$trendMax = $trendIsMonthly ? $monthMax : $quarterMax;
$trendCategoryTitleSuffix = '';
$trendCategorySelectionCount = count($categoryFilters);
$trendCategoryOptionCount = count($categoryOptions);
if ($trendCategorySelectionCount > 0 && ($trendCategoryOptionCount === 0 || $trendCategorySelectionCount < $trendCategoryOptionCount)) {
    $trendCategoryLabels = [];
    foreach ($categoryFilters as $categoryKey) {
        if (isset($categoryOptions[$categoryKey])) $trendCategoryLabels[] = $categoryOptions[$categoryKey];
    }
    if (count($trendCategoryLabels) === 1) {
        $trendCategoryTitleSuffix = ' – ' . $trendCategoryLabels[0];
    } elseif (count($trendCategoryLabels) === 2) {
        $trendCategoryTitleSuffix = ' – ' . implode(' + ', $trendCategoryLabels);
    } elseif (count($trendCategoryLabels) > 2) {
        $trendCategoryTitleSuffix = ' – ' . count($trendCategoryLabels) . ' Categories';
    }
}
$trendTitle = $trendYearLabel . ' Charges Trend' . $trendCategoryTitleSuffix;
$trendSeriesLabel = $trendDataMode === 'employee' ? 'Employee Charges' : 'Total Charges';
$trendSub = 'Visualize ' . $trendSeriesLabel . ' by ' . ($trendIsMonthly ? 'month' : 'quarter') . ' using the current dashboard filters.';
$linePoints = [];
$lineWidth = $trendIsMonthly ? 760 : 520;
$lineHeight = 180;
$linePadding = 24;
$positionCount = count($trendPositions);
foreach ($trendPositions as $i => $periodNo) {
    $x = $positionCount > 1 ? $linePadding + ($i * (($lineWidth - 2*$linePadding) / ($positionCount - 1))) : ($lineWidth / 2);
    $ratio = $trendMax > 0 ? ((float)$trendData[$periodNo]['total'] / $trendMax) : 0;
    $y = $lineHeight - $linePadding - ($ratio * ($lineHeight - 2*$linePadding));
    $linePoints[] = round($x,1) . ',' . round($y,1);
}
$linePointsAttr = implode(' ', $linePoints);
$trendColors = $trendIsMonthly
    ? ['#2866ce','#3c78d8','#5b8fe1','#7aa6e9','#14a0ad','#2cb5b7','#56c5bd','#7b4bc4','#9366cf','#ad81da','#e17a19','#ed9a47']
    : ['#2866ce','#e17a19','#14a0ad','#7b4bc4'];
$trendSelectedTotal = 0.0;
foreach ($trendPositions as $periodNo) $trendSelectedTotal += (float)$trendData[$periodNo]['total'];
$trendDonutParts = [];
$cumulativeTrendPct = 0.0;
if ($trendSelectedTotal > 0) {
    foreach ($trendPositions as $i => $periodNo) {
        $startPct = $cumulativeTrendPct;
        $cumulativeTrendPct += ((float)$trendData[$periodNo]['total'] / $trendSelectedTotal) * 100;
        $trendDonutParts[] = $trendColors[$i] . ' ' . round($startPct,2) . '% ' . round($cumulativeTrendPct,2) . '%';
    }
}
$trendDonutGradient = $trendDonutParts ? implode(',', $trendDonutParts) : '#e9eff8 0 100%';

/* V2.543: Project filtered canonical data once per selected year; no extra SQL. */
$covCurrentLabel = implode(' + ', $effectiveYears) . ' · ' . $monthLabel . ' · ' . $quarterLabel;
$covPreviousLabel = '';
$covSeries = $covYearData = $covTrendRows = $covEmployeeRows = $covBranchRows = $covCategoryRows = $covCompanyRows = [];
$covKpiPayload = [];
if (in_array($workspace, ['overview','trends','branch_company'], true)) {
    foreach ($effectiveYears as $year) $covSeries[] = ['id'=>(string)$year, 'label'=>(string)$year,
        'scope'=>$year . ' · ' . $monthLabel . ' · ' . $quarterLabel];
    $covYearData = cov_year_data($effectiveYears, $financialRows, $totalChargeRows, $employeeRows, $analyticsRows, $filters);
    // Report controls switch periods using the same filtered aggregates and rounding helpers.
    $covReportPeriods = [];
    foreach (['monthly'=>'month', 'quarterly'=>'quarter'] as $reportPeriod=>$reportKind) {
        $reportMonthly = $reportPeriod === 'monthly';
        $reportPositions = array_values(array_filter($reportMonthly ? $effectiveMonths : $effectiveQuarters,
            static function ($position) use ($reportMonthly, $effectiveMonths, $effectiveQuarters) {
                return $reportMonthly ? in_array(intval(ceil($position / 3)), $effectiveQuarters, true)
                    : (bool)array_intersect($effectiveMonths, range(($position - 1) * 3 + 1, $position * 3));
            }));
        $reportTotal = $reportMonthly ? $totalMonthData : $totalQuarterData;
        $reportEmployee = ad_reconcile_period_totals($reportTotal, $reportMonthly ? ada_month_totals($employeeRows) : ada_quarter_totals($employeeRows));
        $covReportPeriods[$reportPeriod.'_total'] = cov_year_period_rows($reportTotal, $covYearData, $effectiveYears, $reportKind, $reportPositions, $reportMonthly);
        $covReportPeriods[$reportPeriod.'_employee'] = cov_year_period_rows($reportEmployee, $covYearData, $effectiveYears, 'employee_'.$reportKind, $reportPositions, $reportMonthly);
    }

    $covGraphChoices = cov_graph_choices($totalChargeRows, $employeeRows, $effectiveYears, $effectiveMonths, $effectiveQuarters, $filters,
        ['companies'=>array_column($companyTotals,'company'),'branches'=>array_column($branchTotals,'branch_section'),
         'categories'=>array_column($categoryTotals,'category'),'areas'=>[],'business-groups'=>[]],
        $covReportPeriods, $trendPeriod, $employeeMonitoringView ? 'employee' : 'total');
    // Existing Trend/Summary start with their already-applied dataset selection.
    foreach (['summary-total','summary-employee','detail-summary'] as $graphId) $covGraphChoices[$graphId]['defaultData']=$trendDataMode;

    $covBusinessRows = cov_year_group_rows(ada_group_totals($analyticsRows, 'business_group', 'Unspecified'), $covYearData, $effectiveYears, 'business', 'business_group');
    $covAreaRows = cov_year_group_rows(ada_group_totals($analyticsRows, 'area_ho', 'Unspecified'), $covYearData, $effectiveYears, 'areas', 'area_ho');
    $covBranchRows = cov_year_group_rows($branchTotals, $covYearData, $effectiveYears, 'branches', 'branch_section');
    $covCategoryRows = cov_year_group_rows($categoryTotals, $covYearData, $effectiveYears, 'categories', 'category', true);
    $covCompanyRows = cov_year_group_rows($companyTotals, $covYearData, $effectiveYears, 'companies', 'company');
    $covPositions = array_values(array_filter($trendIsMonthly ? $effectiveMonths : $effectiveQuarters, function ($position) use ($trendIsMonthly, $effectiveQuarters, $effectiveMonths) {
        return $trendIsMonthly ? in_array(intval(ceil($position / 3)), $effectiveQuarters, true)
            : (bool)array_intersect($effectiveMonths, range(($position - 1) * 3 + 1, $position * 3));
    }));
    $periodKind = $trendIsMonthly ? 'month' : 'quarter';
    $trendKind = ($trendDataMode === 'employee' ? 'employee_' : '') . $periodKind;
    $covTrendRows = cov_year_period_rows($trendData, $covYearData, $effectiveYears, $trendKind, $covPositions, $trendIsMonthly);
    $employeePeriods = $trendIsMonthly
        ? ad_reconcile_period_totals($totalMonthData, ada_month_totals($employeeRows))
        : ad_reconcile_period_totals($totalQuarterData, ada_quarter_totals($employeeRows));
    $covEmployeeRows = cov_year_period_rows($employeePeriods, $covYearData, $effectiveYears, 'employee_'.$periodKind, $covPositions, $trendIsMonthly);
    $combinedIndicators = [
        'total'=>['label'=>'Total Charges', 'amount'=>(float)$kpi['total_charges'], 'records'=>(int)$kpi['records']],
        'employee'=>['label'=>'Employee Charges', 'amount'=>(float)$employeeDisplayTotal, 'records'=>(int)($categoryMap['EMPLOYEE']['records'] ?? 0)],
    ];
    foreach (['lost'=>['LOST_PRODUCT','Lost Product'], 'sr'=>['SR','SR Charges'], 'account'=>['ACCOUNTABILITY','Accountability'], 'other'=>['OTHER_CHARGES','Other Charges']] as $key=>$category) {
        $value = $categoryMap[$category[0]] ?? ['total'=>0.0, 'records'=>0];
        $combinedIndicators[$key] = ['label'=>$category[1], 'amount'=>(float)$value['total'], 'records'=>(int)$value['records']];
    }
    foreach ($combinedIndicators as $key=>$indicator) {
        $indicator['years'] = [];
        foreach ($effectiveYears as $year) $indicator['years'][(string)$year] = $covYearData[$year]['kpis'][$key];
        $covKpiPayload[] = $indicator;
    }
}

$styles = acm_dashboard_styles();
$widgets = acm_dashboard_widgets();
$filterParams = [
    'filters_submitted'=>1,
    'year'=>$yearsSelected,
    'months'=>$months,
    'quarters'=>$quarters,
    'business_group'=>$businessGroups,
    'area_ho'=>$areas,
    'branch'=>$branches,
    'company'=>$companies,
    'category'=>$categoryFilters,
    'detail_category'=>$detailCategories,
    'employee_status'=>$employeeStatuses,
    'focus_branch'=>$focusBranch,
    'style'=>$dashboardStyle,
    'chart'=>$chartType,
    'size'=>$widgetSize,
    'trend_period'=>$trendPeriod,
    'trend_data'=>$trendDataMode,
    'workspace'=>$workspace
];

/* V2.583: Company KPI Cards live at the top of Branch & Company; Company
   Performance "View All" links there. Same filtered rows and company universe. No additional SQL. */
$companyScorecards = null;
if (in_array($workspace, ['overview', 'branch_company'], true) && ($workspace === 'overview' || ad_widget($preferences, 'companies'))) {
    $scorecardRecordsUrl = '';
    if ($canManageChargesDashboard) {
        $scorecardRecordsUrl = 'charges_monitoring.php?' . http_build_query([
            'view'=>'records',
            'type'=>count($categoryFilters) === 1 ? $categoryFilters[0] : 'ALL',
            'year'=>$yearsSelected,
            'month'=>$months,
            'quarter'=>$quarters,
            'branch'=>$branches,
        ]);
    }
    $companyScorecards = ccs_payload($analyticsRows, $companyTotals, $effectiveYears, $effectiveMonths, $effectiveQuarters, $trendIsMonthly,
        $employeeMonitoringView ? 'Employee Charges' : 'Total Charges', $covCurrentLabel, $scorecardRecordsUrl);
}

?>
<!DOCTYPE html>
<!-- patch-v2.687 -->
<html lang="en">
<head><!-- patch-v2.689 -->
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Charges Report Dashboard | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<style>
:root{--blue:#1559c6;--deep:#123f86;--text:#183a70;--muted:#6d7a90;--line:#dce6f5;--bg:#f4f7fb;--green:#15864a;--orange:#e47a11;--red:#d13e4d;--purple:#7848c7;--cyan:#1198ab}
*{box-sizing:border-box;font-family:Inter,"Segoe UI",Arial,sans-serif}html,body{max-width:100%;overflow-x:hidden}body{margin:0;background:var(--bg);color:var(--text)}.main{margin-left:260px;padding:22px;max-width:calc(100vw - 260px)}
.hero{background:#fff;border:1px solid var(--line);border-radius:20px;padding:20px 22px;margin-bottom:16px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px;box-shadow:0 10px 28px rgba(18,61,120,.06)}.hero h1{margin:0;font-size:28px;letter-spacing:-.5px;color:#154692}.hero p{margin:7px 0 0;color:var(--muted);font-weight:650;font-size:13px}.audit-only{display:inline-flex;padding:7px 10px;border-radius:999px;background:#edf4ff;color:#1b58b6;border:1px solid #d5e4fb;font-size:11px;font-weight:900;white-space:nowrap}.hero-actions{display:flex;gap:8px;flex-wrap:wrap}.btn{border:0;border-radius:10px;padding:10px 13px;font-size:12px;font-weight:850;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px}.btn-primary{background:var(--blue);color:white}.btn-light{background:#edf3fc;color:#24529a}.btn-success{background:#16874b;color:#fff}.btn-danger{background:#fff0f1;color:#aa2431;border:1px solid #ffd6da}
.alert{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:800}.alert.success{background:#e7f8ee;color:#146e3f}.alert.error{background:#ffe9ea;color:#a52834}
.filter-panel,.panel,.customizer{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 8px 24px rgba(18,61,120,.05)}.filter-panel{padding:15px;margin-bottom:16px;overflow:visible;position:relative;z-index:20}.filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end;min-width:0}.filter-field{min-width:0;position:relative}.filter-field>label,.customizer label.section-label{display:block;color:#52627b;font-size:10px;text-transform:uppercase;letter-spacing:.05em;font-weight:900;margin-bottom:6px}.filter-actions{display:flex;gap:8px;align-items:center;min-height:40px}.ms-wrap{position:relative;min-width:0}.ms-trigger{width:100%;height:40px;border:1px solid #cfdced;border-radius:10px;padding:0 11px;background:#fff;color:#284b82;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;text-align:left;transition:border-color .15s ease,box-shadow .15s ease}.ms-trigger:hover,.ms-field.open .ms-trigger{border-color:#7ca7e4;box-shadow:0 0 0 3px rgba(48,108,199,.08)}.ms-summary{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ms-chevron{font-size:14px;color:#71829b;transition:transform .15s ease}.ms-field.open .ms-chevron{transform:rotate(180deg)}.ms-menu{display:none;position:absolute;z-index:1000;top:calc(100% + 6px);left:0;width:max(100%,280px);max-width:min(360px,calc(100vw - 32px));background:#fff;border:1px solid #d5e1f1;border-radius:12px;box-shadow:0 18px 40px rgba(24,58,112,.18);padding:8px;overflow:hidden}.ms-field.open .ms-menu{display:block}.ms-menu.align-right{left:auto;right:0}.ms-search-wrap{padding-bottom:7px}.ms-search{width:100%;height:34px;border:1px solid #d5e1f1;border-radius:8px;padding:0 9px;color:#294e84;font-size:11px;outline:none}.ms-search:focus{border-color:#78a6e4;box-shadow:0 0 0 3px rgba(48,108,199,.08)}.ms-option{display:flex!important;align-items:center;gap:8px;margin:0!important;padding:8px 7px;border-radius:8px;color:#354f73!important;font-size:11px!important;font-weight:750!important;text-transform:none!important;letter-spacing:0!important;cursor:pointer;line-height:1.3}.ms-option:hover{background:#f3f7fd}.ms-option input{width:15px;height:15px;margin:0;accent-color:#1b62cf;flex:0 0 auto}.ms-option span{min-width:0;overflow-wrap:anywhere}.ms-select-all{border-bottom:1px solid #edf1f7;border-radius:8px 8px 0 0;margin-bottom:4px!important;font-weight:900!important;color:#234e8c!important}.ms-options{max-height:220px;overflow:auto;padding-right:2px}.ms-option.dependency-hidden,.ms-option.search-hidden{display:none!important}.ms-empty{padding:14px 8px;text-align:center;color:#7a889c;font-size:10px;font-weight:800}.employee-summary-table{width:100%;border-collapse:collapse;table-layout:fixed}.employee-summary-table th,.employee-summary-table td{padding:10px 8px;border-bottom:1px solid #edf1f7;font-size:10px;vertical-align:top;overflow-wrap:anywhere}.employee-summary-table th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.employee-summary-table .employee-name{font-weight:900;color:#244d88}.employee-branches{display:flex;flex-wrap:wrap;gap:5px}.employee-branches span{display:inline-flex;align-items:center;padding:4px 7px;border-radius:999px;background:#eef5ff;border:1px solid #dbe9fb;color:#315d99;font-size:9px;font-weight:900}.employee-branches .unassigned{background:#f7f8fa;border-color:#e4e8ee;color:#7c8798}.employee-breakdown{display:flex;flex-wrap:wrap;gap:5px;margin-top:4px}.employee-breakdown span{display:inline-flex;padding:4px 6px;border-radius:999px;background:#f0f5fc;color:#4b6384;font-size:9px;font-weight:800}.employee-summary-table .amount{text-align:right;font-weight:900;color:#174793}
.dashboard-layout{display:grid;grid-template-columns:minmax(0,1fr) 286px;gap:16px;align-items:start}.dashboard-layout.viewer-only{grid-template-columns:minmax(0,1fr)}.dashboard-content{min-width:0;display:flex;flex-direction:column;gap:16px}.panel{padding:17px;min-width:0;overflow:hidden}.panel-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:13px}.panel h2{margin:0;font-size:17px;color:#174793}.panel .sub{margin-top:4px;color:var(--muted);font-size:11px;font-weight:650}.kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.kpi{border:1px solid #e0e9f6;background:#fff;border-radius:14px;padding:13px;min-width:0;position:relative;overflow:hidden}.kpi:before{content:"";position:absolute;inset:0 auto 0 0;width:4px;background:#cbdcf5}.kpi.total:before{background:var(--blue)}.kpi.records:before{background:var(--green)}.kpi.employee:before{background:var(--purple)}.kpi.lost:before{background:var(--orange)}.kpi.sr:before{background:var(--cyan)}.kpi.account:before{background:#ed5367}.kpi.other:before{background:#7e8da5}.kpi.services:before{background:#9366cf}.kpi span{display:block;color:#6d7990;font-size:9px;text-transform:uppercase;font-weight:900;letter-spacing:.04em;min-height:22px}.kpi strong{display:block;margin-top:5px;color:#173e7b;font-size:18px;line-height:1.05;overflow-wrap:anywhere}.kpi small{display:block;margin-top:5px;color:#718098;font-size:10px;font-weight:750}.chart-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.chart-panel{min-height:300px}.trend-panel{grid-column:1/-1}.trend-panel .bars{gap:6px}.trend-panel .bar-value{font-size:9px}.trend-panel .bar-label{font-size:9px}.trend-head-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}.trend-switch{display:inline-flex;padding:3px;border:1px solid #d8e3f2;background:#f7faff;border-radius:10px;gap:3px}.trend-switch a,.trend-switch button{display:inline-flex;align-items:center;justify-content:center;padding:6px 9px;border:0;border-radius:7px;text-decoration:none;color:#4a6485;background:transparent;font:inherit;font-size:10px;font-weight:900;white-space:nowrap;cursor:pointer}.trend-switch a.active,.trend-switch button.active{background:#fff;color:#174f9f;box-shadow:0 1px 4px rgba(24,70,145,.13)}.trend-switch button:focus-visible{outline:2px solid #6e9de0;outline-offset:1px}.donut-display-form{margin:0}.donut-display-form .trend-switch{display:inline-flex}.bars{height:220px;display:flex;align-items:flex-end;gap:8px;padding:12px 4px 0}.bar-col{flex:1;min-width:0;text-align:center}.bar-value{font-size:10px;font-weight:850;color:#315789;display:block;margin-bottom:5px;overflow-wrap:anywhere}.bar-stick{width:62%;margin:0 auto;background:linear-gradient(180deg,#2b68d2,#88b3f4);border-radius:7px 7px 2px 2px;min-height:7px}.bar-label{display:block;margin-top:7px;font-size:10px;font-weight:900;color:#64738b}.line-chart{width:100%;height:220px;display:block}.line-chart polyline{fill:none;stroke:#2863ca;stroke-width:4;stroke-linecap:round;stroke-linejoin:round}.line-chart circle{fill:white;stroke:#2863ca;stroke-width:3}.chart-legend{display:grid;gap:8px}.hbar-row{display:grid;grid-template-columns:minmax(100px,145px) minmax(0,1fr) minmax(82px,92px);gap:10px;align-items:center}.hbar-name{font-size:11px;font-weight:850;color:#2c4d7d;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.25}.hbar-track{height:10px;background:#edf3fb;border-radius:999px;overflow:hidden}.hbar-fill{height:100%;background:#3772d8;border-radius:999px}.hbar-value{font-size:10px;font-weight:850;color:#31527f;text-align:right;white-space:nowrap}.donut-wrap{display:grid;grid-template-columns:170px minmax(0,1fr);gap:18px;align-items:center}.donut{width:155px;height:155px;border-radius:50%;margin:auto;position:relative;background:conic-gradient(#2866ce 0 28%,#e17a19 28% 50%,#14a0ad 50% 66%,#7b4bc4 66% 80%,#e85266 80% 91%,#7b8da9 91% 100%)}.donut:after{content:"";position:absolute;inset:29px;background:white;border-radius:50%}.donut-center{position:absolute;inset:0;z-index:2;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#60708a;padding:0 18px;text-align:center}.donut-center b{font-size:15px;color:#214d90;line-height:1.15;max-width:100%;overflow-wrap:anywhere}.mini-list{display:grid;gap:8px}.mini-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(96px,max-content);gap:10px;align-items:start;border-bottom:1px solid #edf1f7;padding-bottom:8px}.mini-row:last-child{border-bottom:0}.mini-text{min-width:0}.mini-title{display:block;font-size:11px;color:#284d86;font-weight:850;line-height:1.3;overflow-wrap:anywhere}.mini-meta{display:block;margin-top:3px;font-size:10px;color:#728098;font-weight:700;line-height:1.35;overflow-wrap:anywhere}.mini-value{display:block;font-size:11px;color:#284d86;font-weight:900;text-align:right;white-space:nowrap;line-height:1.3}.trend-donut-list .mini-row{align-items:center}.trend-period-summary{display:flex;align-items:baseline;gap:6px;min-width:0}.trend-period-label{font-size:11px;color:#284d86;font-weight:900;white-space:nowrap}.trend-period-records{font-size:11px;color:#284d86;font-weight:700;white-space:nowrap}.trend-period-value{display:flex;align-items:baseline;justify-content:flex-end;gap:6px;font-size:11px;color:#284d86;font-weight:900;white-space:nowrap}.trend-period-pct{color:#60708a;font-weight:800}.status-grid,.management-grid,.branch-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.summary-box{border:1px solid #e0e9f5;border-radius:13px;padding:12px;min-width:0}.summary-box span{display:block;color:#718099;font-size:9px;text-transform:uppercase;font-weight:900}.summary-box b{display:block;margin-top:6px;color:#174793;font-size:16px;overflow-wrap:anywhere}.summary-box small{display:block;color:#75839a;font-size:10px;margin-top:4px;font-weight:700}.branch-head{display:flex;gap:10px;align-items:center}.branch-head select{border:1px solid #ccd9eb;border-radius:9px;padding:7px 9px;color:#27518d;font-weight:800}.month-bars{height:170px;display:flex;align-items:flex-end;gap:5px}.month-bars .bar-stick{width:80%}.month-bars .bar-label{font-size:8px}.matrix{width:100%;border-collapse:collapse;table-layout:fixed}.matrix th,.matrix td{padding:9px 8px;border-bottom:1px solid #edf1f7;font-size:10px;overflow-wrap:anywhere;text-align:right}.matrix th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.matrix th:first-child,.matrix td:first-child{text-align:left;font-weight:850;color:#244b86}.matrix td:last-child{font-weight:900;color:#174793}.detail-table{width:100%;border-collapse:collapse;table-layout:fixed}.detail-table th,.detail-table td{padding:9px 8px;border-bottom:1px solid #edf1f7;font-size:10px;vertical-align:top;overflow-wrap:anywhere}.detail-table th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.detail-table .money{text-align:right;font-weight:900;color:#174793}.detail-table .pill{display:inline-flex;border-radius:999px;background:#edf4ff;color:#2456a8;padding:4px 6px;font-size:9px;font-weight:900}.empty{text-align:center;color:#78869b;font-weight:800;padding:24px}
.customizer{padding:15px;position:sticky;top:16px;max-height:calc(100vh - 32px);overflow-y:auto}.customizer h2{margin:0;color:#174793;font-size:17px}.customizer .help{color:#76849a;font-size:10px;font-weight:650;margin:5px 0 13px}.style-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}.style-choice input{position:absolute;opacity:0;pointer-events:none}.style-choice span{display:flex;min-height:70px;border:1px solid #d9e4f3;border-radius:10px;align-items:center;justify-content:center;text-align:center;padding:8px;color:#31578f;font-size:10px;font-weight:850;background:#fff}.style-choice input:checked+span{border:2px solid #2164d0;background:#f3f8ff;color:#174b9d}.custom-section{padding-top:13px;margin-top:13px;border-top:1px solid #edf1f7}.toggle-row{display:flex;justify-content:space-between;gap:8px;align-items:center;margin:8px 0;color:#405574;font-size:10px;font-weight:800}.toggle-row input{accent-color:#1d66d6}.segmented{display:grid;grid-template-columns:repeat(4,1fr);gap:5px}.segmented label input{position:absolute;opacity:0}.segmented label span{display:block;border:1px solid #d8e3f2;border-radius:8px;text-align:center;padding:8px 3px;font-size:9px;color:#47617f;font-weight:850}.segmented label input:checked+span{background:#edf5ff;border-color:#3c76d7;color:#174f9f}.custom-actions{display:grid;gap:7px;margin-top:14px}.audit-note{margin-top:14px;background:#f0f6ff;border:1px solid #d5e4fb;border-radius:11px;padding:11px;color:#31558d;font-size:10px;line-height:1.45;font-weight:750}
.style-compact .panel{padding:12px}.style-compact .dashboard-content{gap:10px}.style-compact .kpi{padding:10px}.style-compact .kpi strong{font-size:15px}.style-compact .chart-panel{min-height:250px}.style-visual .chart-grid{grid-template-columns:1fr}.style-visual .chart-panel{min-height:340px}.style-executive .kpi-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.style-executive .detail-report-panel{display:none}.style-branch_focus .branch-dashboard-panel{order:-6}.style-branch_focus .branch-dashboard-panel{border:2px solid #cfe0fa}.style-audit_matrix .matrix-panel{order:-7;border:2px solid #cfe0fa}.widget-small .chart-panel{min-height:245px}.widget-large .chart-panel{min-height:345px}.widget-full .chart-grid{grid-template-columns:1fr}
@media(max-width:1450px){.filter-actions{grid-column:span 1}.kpi-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.dashboard-layout{grid-template-columns:minmax(0,1fr) 260px}.dashboard-layout.viewer-only{grid-template-columns:minmax(0,1fr)}}
@media(max-width:1180px){.dashboard-layout{grid-template-columns:1fr}.customizer{position:static;max-height:none;order:-1}.style-grid{grid-template-columns:repeat(3,1fr)}.main{padding:16px}.chart-grid{grid-template-columns:1fr 1fr}}
@media(max-width:900px){.main{margin-left:0;max-width:100%;padding:12px}.filter-grid{grid-template-columns:1fr 1fr}.kpi-grid,.status-grid,.management-grid,.branch-kpis{grid-template-columns:1fr 1fr}.chart-grid{grid-template-columns:1fr}.donut-wrap{grid-template-columns:1fr}.mini-row{grid-template-columns:minmax(0,1fr)}.mini-value{text-align:left;white-space:normal}.detail-table thead{display:none}.detail-table,.detail-table tbody,.detail-table tr,.detail-table td{display:block;width:100%}.detail-table tr{border:1px solid #e2e9f4;border-radius:12px;padding:8px;margin-bottom:9px}.detail-table td{border:0;padding:5px 7px}.detail-table td:before{content:attr(data-label);display:block;font-size:8px;text-transform:uppercase;color:#8190a4;font-weight:900;margin-bottom:2px}.matrix th,.matrix td{font-size:8px;padding:7px 4px}}
@media(max-width:600px){.filter-grid{grid-template-columns:1fr}.ms-menu{width:100%;max-width:calc(100vw - 48px)}.kpi-grid,.status-grid,.management-grid,.branch-kpis{grid-template-columns:1fr}.style-grid{grid-template-columns:1fr 1fr}.hero{flex-direction:column}.hero-actions{width:100%}.hero-actions .btn{flex:1}.matrix th:nth-child(2),.matrix td:nth-child(2),.matrix th:nth-child(3),.matrix td:nth-child(3){display:none}.employee-summary-table thead{display:none}.employee-summary-table,.employee-summary-table tbody,.employee-summary-table tr,.employee-summary-table td{display:block;width:100%}.employee-summary-table tr{border:1px solid #e3eaf5;border-radius:10px;padding:7px;margin-bottom:8px}.employee-summary-table td{border:0;padding:5px 6px}.employee-summary-table td:before{content:attr(data-label);display:block;font-size:8px;color:#8290a4;text-transform:uppercase;font-weight:900;margin-bottom:2px}.employee-summary-table .amount{text-align:left}}
/* PATCH V2 413 — Approved Audit Charges Monitoring Dashboard UI/UX */
.approved-hero{padding:18px 20px;border-radius:16px;align-items:center;box-shadow:none;background:#fff}
.approved-hero .hero-copy{min-width:0}.approved-hero h1{font-size:28px;line-height:1.08;color:#123f86}.approved-hero p{font-size:13px;margin-top:6px;color:#62738e;font-weight:650}
.hero-side{display:flex;align-items:center;justify-content:flex-end;gap:12px;flex-wrap:wrap;max-width:610px}.hero-info{display:flex;align-items:center;gap:10px;max-width:390px;padding:11px 13px;border-radius:12px;background:#edf5ff;color:#486487;font-size:11px;font-weight:700;line-height:1.45}.hero-info-icon{width:20px;height:20px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;background:#2f72d8;color:#fff;font-size:12px;font-weight:900}.hero-actions{margin:0}
.workspace-tabs{display:flex;align-items:center;gap:6px;border-bottom:1px solid #dce6f5;margin:0 0 14px;padding:0 4px;overflow-x:auto;scrollbar-width:thin}.workspace-tab{display:inline-flex;align-items:center;gap:8px;min-height:46px;padding:0 18px;text-decoration:none;color:#536987;font-size:12px;font-weight:850;border-bottom:3px solid transparent;white-space:nowrap;border-radius:10px 10px 0 0}.workspace-tab:hover{background:#f3f7fd;color:#245eaf}.workspace-tab.active{background:#edf5ff;color:#1763cf;border-bottom-color:#1763cf}.workspace-icon{width:20px;height:20px;display:inline-flex}.workspace-icon svg,.kpi-icon svg{width:100%;height:100%;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.filter-shell{padding:0;margin-bottom:14px;overflow:visible}.filter-shell>summary{list-style:none;cursor:pointer;padding:11px 14px;display:flex;align-items:center;justify-content:space-between;gap:12px;color:#284e84}.filter-shell>summary::-webkit-details-marker{display:none}.filter-shell>summary span:first-child{display:flex;align-items:center;gap:10px;min-width:0}.filter-shell>summary b{font-size:12px}.filter-shell>summary small{font-size:10px;color:#7b899d;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.filter-summary-action{font-size:10px;font-weight:850;color:#1e64c5}.filter-shell[open]>summary{border-bottom:1px solid #e8eef7}.filter-shell .filter-grid{padding:14px}
.dashboard-layout,.dashboard-layout.viewer-only{display:block}.dashboard-content{gap:14px}.panel{border-radius:16px;box-shadow:none;padding:16px}.panel h2{font-size:18px;color:#14478f}.panel .sub{font-size:11px}.panel-head{margin-bottom:12px;align-items:center}
/* V2.521: Geometry and semantic colors use the shared KPI component. */
.approved-kpi-panel {
    padding: 12px;
}
.approved-kpi-grid {
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 10px;
}
.approved-kpi-grid .kpi:before {
    display: none;
}
.approved-trend-panel{min-height:330px;padding:17px}.trend-panel-head{align-items:flex-start}.trend-toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end}.trend-control{display:flex;align-items:center;gap:7px}.trend-control-label{font-size:10px;font-weight:900;color:#284e84;white-space:nowrap}.trend-divider{width:1px;height:26px;background:#dbe5f2}.trend-switch{padding:2px;border:1px solid #dbe5f2;background:#f5f8fc;border-radius:9px}.trend-switch a{padding:7px 11px;font-size:10px}.trend-switch a.active{background:#1767d5;color:#fff;box-shadow:none}.trend-note{display:flex;align-items:center;justify-content:flex-end;min-height:22px;margin:-4px 0 2px;color:#6b7d96;font-size:10px;font-weight:700}.approved-bars{height:230px;padding:18px 4px 0;gap:8px}.approved-bars .bar-stick{background:#4d82dd;border-radius:5px 5px 1px 1px;width:58%}.approved-bars .bar-value{font-size:9px;color:#224d8c}.approved-bars .bar-label{font-size:9px;color:#385983}.approved-bars .bar-label small{display:block;margin-top:3px;color:#7c899b;font-size:8px;font-weight:750}.trend-label-grid{display:grid;gap:5px;margin-top:7px}.trend-label-grid>div{text-align:center;font-size:9px;color:#667892;min-width:0}.trend-label-grid b{display:block;color:#234f8e}.trend-label-grid span,.trend-label-grid small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.trend-label-grid small{font-size:8px;margin-top:2px}
.overview-lower,.workspace-two-column{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.overview-card{min-height:260px}.view-all{display:inline-flex;align-items:center;gap:6px;color:#1764c8;text-decoration:none;font-size:10px;font-weight:900;padding:7px 10px;border:1px solid #d9e6f6;border-radius:9px}.view-all:hover{background:#f1f6fd}
.rank-table,.category-table{display:grid;gap:0}.rank-row{display:grid;grid-template-columns:52px minmax(80px,1fr) 72px 104px minmax(100px,1fr);gap:10px;align-items:center;min-height:34px;padding:6px 8px;border-bottom:1px solid #edf1f7;font-size:10px;color:#415c81}.rank-row strong{color:#183f7d;text-align:right}.rank-head{min-height:28px;background:#f4f7fc;border-radius:7px;text-transform:uppercase;color:#718099;font-size:8px;font-weight:900}.rank-pill{width:24px;height:24px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:900;background:#e8f1fd;color:#285caa}.rank-1{background:#fff1bf;color:#8f6500}.rank-2{background:#edf2f7;color:#627187}.rank-3{background:#f7e6d4;color:#8d5a27}.progress-track{display:block;height:8px;background:#edf3fb;border-radius:99px;overflow:hidden}.progress-track i{display:block;height:100%;background:#4b83df;border-radius:99px}.category-row{display:grid;grid-template-columns:minmax(130px,1.4fr) 70px 112px minmax(115px,1fr);gap:10px;align-items:center;min-height:39px;padding:7px 8px;border-bottom:1px solid #edf1f7;font-size:10px;color:#456084}.category-head{min-height:28px;background:#f4f7fc;border-radius:7px;text-transform:uppercase;color:#718099;font-size:8px;font-weight:900}.category-name{display:flex;align-items:center;gap:8px;font-weight:850;color:#284e84}.category-dot{width:8px;height:8px;border-radius:50%;background:#7f90a8}.cat-lost_product{background:#e84e58}.cat-other_charges{background:#7e8da5}.cat-sr{background:#7848c7}.cat-accountability{background:#e6a400}.cat-employee{background:#1a9b55}.category-row strong{color:#173f7c}.share-cell{display:grid;grid-template-columns:42px minmax(60px,1fr);gap:7px;align-items:center}.share-cell b{font-size:9px;color:#60728e}.category-overview-card .progress-track i{background:#68a0ed}
.workspace-two-column .chart-panel{min-height:310px}.full-breakdown-panel{align-self:start}.full-breakdown-list{max-height:620px;overflow:auto;padding-right:4px;scrollbar-gutter:stable}.full-breakdown-list .hbar-row{min-height:31px}.full-breakdown-list .zero-activity{opacity:.68}.full-breakdown-list .zero-activity .hbar-track{background:#f2f5f9}.full-list-count{display:inline-flex;align-items:center;justify-content:center;border:1px solid #dce7f5;background:#f6f9fe;color:#44678f;border-radius:999px;padding:5px 8px;font-size:9px;font-weight:900;white-space:nowrap}.hbar-name small{display:block;margin-top:2px;color:#8a96a8;font-size:8px;font-weight:700}.responsive-table{width:100%;overflow:auto}.management-customizer{position:static!important;max-height:none!important;width:100%;padding:16px}.management-customizer .style-grid{grid-template-columns:repeat(6,minmax(0,1fr))}.custom-widget-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.customizer-controls{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.management-customizer .toggle-row{border:1px solid #e4ebf5;border-radius:9px;padding:9px 10px}.management-customizer .custom-actions{margin-top:12px}.management-customizer .audit-note{margin-top:12px}
.style-executive .approved-kpi-grid,.style-analytics .approved-kpi-grid,.style-visual .approved-kpi-grid,.style-compact .approved-kpi-grid,.style-branch_focus .approved-kpi-grid,.style-audit_matrix .approved-kpi-grid{grid-template-columns:repeat(6,minmax(0,1fr))}.style-visual .workspace-two-column,.style-visual .overview-lower{grid-template-columns:repeat(2,minmax(0,1fr))}
@media(max-width:1320px){.approved-kpi-grid,.style-executive .approved-kpi-grid,.style-analytics .approved-kpi-grid,.style-visual .approved-kpi-grid,.style-compact .approved-kpi-grid,.style-branch_focus .approved-kpi-grid,.style-audit_matrix .approved-kpi-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.hero-side{max-width:520px}.management-customizer .style-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:1000px){.approved-hero{align-items:flex-start}.hero-side{max-width:100%;width:100%;justify-content:flex-start}.workspace-tabs{padding-bottom:1px}.overview-lower,.workspace-two-column{grid-template-columns:1fr}.trend-panel-head{flex-direction:column;align-items:flex-start}.trend-toolbar{justify-content:flex-start}.approved-bars{overflow-x:auto}.rank-row{grid-template-columns:44px minmax(80px,1fr) 64px 96px minmax(80px,1fr)}.custom-widget-grid,.customizer-controls{grid-template-columns:1fr}}
@media(max-width:700px){.approved-kpi-grid,.style-executive .approved-kpi-grid,.style-analytics .approved-kpi-grid,.style-visual .approved-kpi-grid,.style-compact .approved-kpi-grid,.style-branch_focus .approved-kpi-grid,.style-audit_matrix .approved-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.approved-hero h1{font-size:24px}.hero-info{max-width:100%}.trend-toolbar{width:100%;display:grid;grid-template-columns:1fr}.trend-divider{display:none}.trend-control{align-items:flex-start;flex-direction:column}.trend-switch{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.trend-switch a{width:100%}.rank-row{grid-template-columns:34px minmax(72px,1fr) 62px 90px}.rank-row>span:last-child{display:none}.category-row{grid-template-columns:minmax(120px,1fr) 60px 96px}.category-row>span:last-child{display:none}.filter-shell>summary small{display:none}.management-customizer .style-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.approved-kpi-grid,.style-executive .approved-kpi-grid,.style-analytics .approved-kpi-grid,.style-visual .approved-kpi-grid,.style-compact .approved-kpi-grid,.style-branch_focus .approved-kpi-grid,.style-audit_matrix .approved-kpi-grid{grid-template-columns:1fr}.workspace-tab{padding:0 13px}.workspace-tab span:last-child{font-size:11px}.hero-actions{width:100%}.hero-actions .btn{flex:1}.rank-row{grid-template-columns:34px minmax(70px,1fr) 84px}.rank-row>span:nth-child(3){display:none}.category-row{grid-template-columns:minmax(100px,1fr) 92px}.category-row>span:nth-child(2){display:none}.approved-bars{min-width:0}}

</style>
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.878">
<script src="assets/dashboard_prefs.js?v=2.675" defer></script>
<script src="assets/dashboard_report_export.js?v=2.965" defer></script>
<link rel="stylesheet" href="assets/charges_dashboard.css?v=2.521">
<script src="assets/dashboard_table_totals.js?v=2.687" defer></script><script src="assets/charges_overview.js?v=2.909" defer></script>
<script src="assets/charges_dashboard.js?v=2.675" defer></script>
<link rel="stylesheet" href="assets/dashboard_sort.css?v=2.519">
<script src="assets/dashboard_sort.js?v=2.519" defer></script>
<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.521">
<link rel="stylesheet" href="assets/charges_overview.css?v=2.687">
<link rel="stylesheet" href="assets/charges_graph_options.css?v=579">
<link rel="stylesheet" href="assets/kpi_peso.css?v=2.620">
<script src="assets/kpi_peso.js?v=2.675" defer></script>
<link rel="stylesheet" href="assets/dashboard_year_switch.css?v=2.636"><link rel="stylesheet" href="assets/dashboard_options_compact.css?v=2.642">
<script src="assets/dashboard_year_switch.js?v=2.642" defer></script><script src="assets/dashboard_options_compact.js?v=2.640" defer></script>
<?php if ($companyScorecards && $workspace === 'branch_company'): ?>
<link rel="stylesheet" href="assets/company_scorecards.css?v=2.585">
<script src="assets/company_scorecards.js?v=2.637" defer></script>
<?php endif; ?>
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main charges-dashboard-shell style-<?php echo acm_h($dashboardStyle); ?> widget-<?php echo acm_h($widgetSize); ?>">
    <?php
    $workspaceItems = [
        'overview' => ['Overview', 'home'],
        'trends' => ['Trends', 'chart'],
        'branch_company' => ['Branch & Company', 'building'],
        'matrix' => ['Audit Matrix', 'grid'],
        'management' => ['Management', 'pie'],
    ];
    $overviewUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>'overview']));
    $branchCompanyUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>'branch_company']));
    $matrixUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>'matrix']));
    $trendTotalUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>$workspace, 'trend_data'=>'total']));
    $trendEmployeeUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>$workspace, 'trend_data'=>'employee']));
    $monthlyTrendUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>$workspace, 'trend_period'=>'monthly']));
    $quarterlyTrendUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>$workspace, 'trend_period'=>'quarterly']));
    ?>

    <header class="hero approved-hero report-dashboard-header">
        <div class="hero-copy">
            <h1>Charges Report Dashboard</h1>
            <p>Monitor charges, branches, companies and key analytics for the selected period.</p>
        </div>
        <?php if ($canManageChargesDashboard): ?>
        <div class="hero-actions">
            <a class="btn btn-light" href="charges_monitoring.php?view=records&type=EMPLOYEE">Open Records</a>
            <?php if ($workspace === 'overview'): ?><button class="btn btn-primary" type="button" data-open-report data-report-entry="overview" aria-haspopup="dialog">Download Report</button><?php endif; ?>
            <details class="report-dashboard-tools"><summary class="btn btn-light">Dashboard Tools <span aria-hidden="true">▾</span></summary><div>
                <a href="<?php echo acm_h(ad_filter_url(array_merge($filterParams,['workspace'=>'management']))); ?>#chargesDashboardCustomizer">Customize Dashboard</a>
                <a href="<?php echo acm_h(ad_filter_url(array_merge($filterParams,['export'=>'xlsx']))); ?>">Export Raw Filtered Excel</a>
            </div></details>
        </div>
        <?php endif; ?>
    </header>

    <?php if($success!==''): ?><div class="alert success"><?php echo acm_h($success); ?></div><?php endif; ?>
    <?php if($error!==''): ?><div class="alert error"><?php echo acm_h($error); ?></div><?php endif; ?>

    <nav class="workspace-tabs" aria-label="Charges Report workspace">
        <?php foreach ($workspaceItems as $workspaceKey => $workspaceMeta):
            $workspaceUrl = ad_filter_url(array_merge($filterParams, ['workspace'=>$workspaceKey]));
        ?>
        <a class="workspace-tab <?php echo $workspace===$workspaceKey?'active':''; ?>" <?php echo $workspace===$workspaceKey?'aria-current="page"':''; ?> href="<?php echo acm_h($workspaceUrl); ?>">
            <span class="workspace-icon" aria-hidden="true">
                <?php if($workspaceMeta[1]==='home'): ?><svg viewBox="0 0 24 24"><path d="M3 11.5 12 4l9 7.5v8a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                <?php elseif($workspaceMeta[1]==='chart'): ?><svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg>
                <?php elseif($workspaceMeta[1]==='building'): ?><svg viewBox="0 0 24 24"><path d="M4 21h16M6 21V5l6-2v18M12 8h6v13M8 8h1M8 12h1M8 16h1M15 11h1M15 15h1"/></svg>
                <?php elseif($workspaceMeta[1]==='grid'): ?><svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 10h16M10 4v16"/></svg>
                <?php else: ?><svg viewBox="0 0 24 24"><path d="M12 3v9h9A9 9 0 1 1 12 3z"/><path d="M15 3.5A8.5 8.5 0 0 1 20.5 9H15z"/></svg><?php endif; ?>
            </span>
            <span><?php echo acm_h($workspaceMeta[0]); ?></span>
        </a>
        <?php endforeach; ?>
    </nav>

    <details class="filter-panel filter-shell">
        <summary>
            <span><b>Filters</b><small><?php echo acm_h($yearLabel); ?> • <?php echo acm_h($monthLabel); ?> • <?php echo acm_h($quarterLabel); ?> • Area / H.O: <?php echo acm_h($areaFilterLabel); ?></small></span>
            <span class="filter-summary-action">Show / Hide</span>
        </summary>
        <form method="GET" class="filter-grid" id="auditFilterForm">
            <input type="hidden" name="filters_submitted" value="1">
            <?php
            ad_multiselect('year', 'Year', ad_option_map($yearOptions), $yearsSelected, 'All Years', 'Year', 'Years');
            ad_multiselect('months', 'Month', $monthOptions, $months, 'All Months', 'Month', 'Months');
            ad_multiselect('quarters', 'Quarter', ['1'=>'Q1','2'=>'Q2','3'=>'Q3','4'=>'Q4'], $quarters, 'All Quarters', 'Quarter', 'Quarters');
            ad_multiselect('business_group', 'SW / OCAMPOS', ad_option_map($businessGroupOptions), $businessGroups, 'All Groups', 'Group', 'Groups');
            ad_multiselect('area_ho', 'Area / H.O', ad_option_map($areaOptions), $areas, 'All Areas', 'Area', 'Areas');
            ad_multiselect('branch', 'Branch / Section', $branchOptionMap, $branches, 'All Branches / Sections', 'Branch / Section', 'Branches / Sections', 'Search branches / sections...', $branchMeta);
            ad_multiselect('company', 'Company', ad_option_map($companyOptions), $companies, 'All Companies', 'Company', 'Companies', 'Search companies...');
            ad_multiselect('category', 'Main Category', $categoryOptions, $categoryFilters, 'All Categories', 'Category', 'Categories');
            ad_multiselect('detail_category', 'Detail Category', ad_option_map($allDetailOptions), $detailCategories, 'All Detail Categories', 'Detail Category', 'Detail Categories', 'Search detail categories...', $detailMeta);
            ad_multiselect('employee_status', 'Employee Status', ad_option_map($employeeStatusOptions), $employeeStatuses, 'All Statuses', 'Status', 'Statuses');
            ?>
            <input type="hidden" name="style" value="<?php echo acm_h($dashboardStyle); ?>">
            <input type="hidden" name="chart" value="<?php echo acm_h($chartType); ?>">
            <input type="hidden" name="size" value="<?php echo acm_h($widgetSize); ?>">
            <input type="hidden" name="trend_period" value="<?php echo acm_h($trendPeriod); ?>">
            <input type="hidden" name="trend_data" value="<?php echo acm_h($trendDataMode); ?>">
            <input type="hidden" name="workspace" value="<?php echo acm_h($workspace); ?>">
            <div class="filter-actions"><button class="btn btn-primary" type="submit">Apply Filters</button><a class="btn btn-light" href="audit_dashboard.php">Reset</a></div>
        </form>
    </details>

    <div class="dashboard-layout viewer-only">
        <?php ob_start(); ?>
        <div class="dashboard-content" data-workspace="<?php echo acm_h($workspace); ?>" data-year-switch="<?php echo cdv_payload(['kind' => 'charges', 'years' => array_values(array_map('intval', $yearOptions)), 'selected' => array_values(array_map('intval', $displayYears))]); ?>">



            <?php if($workspace==='overview' && ad_widget($preferences,'kpis')): ?>
            <section class="panel kpi-panel approved-kpi-panel ordesk-kpi-panel" data-cov-kpis="<?php echo cdv_payload(['series'=>$covSeries, 'rows'=>$covKpiPayload]); ?>">
                <p class="cov-kpi-heading"><?php echo count($covSeries) > 1 ? 'Selected Years Total · ' : 'Year · '; ?><?php echo acm_h($yearLabel); ?></p>
                <div class="kpi-grid approved-kpi-grid ordesk-kpi-grid">
                    <article class="kpi total ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v5c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 11v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5"/></svg></span>
                        <div><span>Total Charges</span><strong><?php echo ad_money($kpi['total_charges']); ?></strong><small><?php echo ad_int($kpi['records']); ?> records</small></div>
                    </article>
                    <?php $empRow=$categoryMap['EMPLOYEE']??['records'=>0,'total'=>0]; ?>
                    <article class="kpi employee ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3.5 19c.7-3.3 2.6-5 5.5-5s4.8 1.7 5.5 5M14 15c2.8-.7 5.2.7 6.5 4"/></svg></span>
                        <div><span>Employee Charges</span><strong title="<?php echo acm_h('Raw source total '.ad_money($employeeRawTotal).' • Display rounded to the nearest whole peso'); ?>"><?php echo ad_money($employeeDisplayTotal); ?></strong><small><?php echo ad_int($empRow['records']); ?> records</small></div>
                    </article>
                    <?php $lostRow=$categoryMap['LOST_PRODUCT']??['records'=>0,'total'=>0]; ?>
                    <article class="kpi lost ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/></svg></span>
                        <div><span>Lost Product</span><strong><?php echo ad_money($lostRow['total']); ?></strong><small><?php echo ad_int($lostRow['records']); ?> records</small></div>
                    </article>
                    <?php $srRow=$categoryMap['SR']??['records'=>0,'total'=>0]; ?>
                    <article class="kpi sr ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M6 3h9l3 3v15H6zM15 3v4h4M9 11h6M9 15h6"/></svg></span>
                        <div><span>SR Charges</span><strong><?php echo ad_money($srRow['total']); ?></strong><small><?php echo ad_int($srRow['records']); ?> records</small></div>
                    </article>
                    <?php $accountRow=$categoryMap['ACCOUNTABILITY']??['records'=>0,'total'=>0]; ?>
                    <article class="kpi account ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M12 3 5 6v5c0 4.5 2.8 7.8 7 10 4.2-2.2 7-5.5 7-10V6zM9 12l2 2 4-4"/></svg></span>
                        <div><span>Accountability</span><strong><?php echo ad_money($accountRow['total']); ?></strong><small><?php echo ad_int($accountRow['records']); ?> records</small></div>
                    </article>
                    <?php $otherRow=$categoryMap['OTHER_CHARGES']??['records'=>0,'total'=>0]; ?>
                    <article class="kpi other ordesk-kpi-card">
                        <span class="kpi-icon"><svg viewBox="0 0 24 24"><circle cx="6" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="18" cy="12" r="1.5"/></svg></span>
                        <div><span>Other Charges</span><strong><?php echo ad_money($otherRow['total']); ?></strong><small><?php echo ad_int($otherRow['records']); ?> records</small></div>
                    </article>
                </div>
                <?php if (count($covSeries) > 1) cov_kpi_breakdown($covKpiPayload, $covSeries); ?>
            </section>
            <?php endif; ?>

            <?php if($workspace === 'trends' && ad_widget($preferences,'quarterly')): ?>
            <?php cov_panel($trendYearLabel.' Charges Summary'.$trendCategoryTitleSuffix,
                $covTrendRows, $covCurrentLabel, $covPreviousLabel, false, 'detail-summary', $overviewUrl ?? $monthlyTrendUrl,
                0, 'bar', $trendSeriesLabel.' movement and activity for the selected period. · Area / H.O: '.$areaFilterLabel, [
                    'Trend Data'=>['Total Charges'=>$trendTotalUrl, 'Employee Charges'=>$trendEmployeeUrl],
                    'Period'=>['Monthly'=>$monthlyTrendUrl, 'Quarterly'=>$quarterlyTrendUrl]
                ], $covSeries); ?>
            <?php endif; ?>

            <?php if ($workspace === 'trends' && ad_widget($preferences, 'branches')): ?>
            <?php cov_panel('Branch / Section Performance', $covBranchRows, $covCurrentLabel, '', false,
                'branches', $branchCompanyUrl, 0, 'bar',
                'All branches in selected sort order · '.($employeeMonitoringView ? 'Employee Charges' : 'Total Charges').' · Area / H.O: '.$areaFilterLabel.' · View All for every branch',
                [], $covSeries); ?>
            <?php endif; ?>

            <?php if ($workspace === 'overview'): ?>
            <?php if (ad_widget($preferences, 'companies')): ?>
            <div class="ccs-overview-link"><a class="view-all" href="<?php echo acm_h($branchCompanyUrl.'#company-kpis'); ?>">Company KPI Cards →</a></div>
            <?php endif; ?>
            <div class="cov-overview-simple">
                <?php if (ad_widget($preferences, 'quarterly')): ?>
                <div class="cov-overview-column">
                <?php if (ad_widget($preferences, 'quarterly')) {
                    cov_panel('Charges Trend', $covTrendRows, $covCurrentLabel, '', false,
                        'summary-'.$trendDataMode, ad_filter_url(array_merge($filterParams, ['workspace'=>'trends'])),
                        0, 'bar', 'Selected period movement · '.$trendSeriesLabel, [
                            'Period'=>['Monthly'=>$monthlyTrendUrl, 'Quarterly'=>$quarterlyTrendUrl],
                            'Trend Data'=>['Total Charges'=>$trendTotalUrl, 'Employee Charges'=>$trendEmployeeUrl]
                        ], $covSeries);
                } ?>
                </div>
                <?php endif; ?>
                <div class="cov-overview-column">
                <?php if (ad_widget($preferences, 'categories')) {
                    cov_panel('Category Breakdown', $covCategoryRows, $covCurrentLabel, '', false,
                        'categories', $matrixUrl, 0, 'gauge', 'Overall · applied filters', [], $covSeries);
                } ?>
                <?php cov_panel('SW / Ocampos Breakdown', $covBusinessRows, $covCurrentLabel, '', false,
                    'business-groups', $branchCompanyUrl, 0, 'bar', 'Business groups · monthly / quarterly comparison', [], $covSeries); ?>
                </div>
            </div>
            <?php cov_audit_report_sources($covSeries, $covKpiPayload, $covCompanyRows, $analyticsRows, $totalChargeRows, $effectiveYears, $covPositions, $trendIsMonthly, $covReportPeriods, $companyScorecards ? ccs_report_model($companyScorecards) : null); ?>
            <?php endif; ?>            <?php if($workspace==='branch_company'): ?>
                <?php ccs_render_section($companyScorecards); ?>
                <div class="workspace-two-column">
                    <?php if(ad_widget($preferences,'branches')): ?>
                    <?php cov_panel('All Branch / Section Performance', $covBranchRows, $covCurrentLabel, '', false, 'branches', $branchCompanyUrl, 0, 'bar', 'All filtered branches / sections · separate selected-year values', [], $covSeries); ?>
                    <?php endif; ?>
                    <?php if(ad_widget($preferences,'companies')): ?>
                    <?php cov_panel('All Company Breakdown', $covCompanyRows, $covCurrentLabel, '', false, 'companies', $branchCompanyUrl.'#company-kpis', 0, 'bar', 'All filtered companies · monthly / quarterly comparison', [], $covSeries); ?>
                    <?php endif; ?>
                </div>
                <?php cov_panel('Area / H.O Performance', $covAreaRows, $covCurrentLabel, '', false, 'areas', $branchCompanyUrl, 0, 'bar', 'All filtered areas / departments · separate selected-year values', [], $covSeries); ?>
                <?php if(ad_widget($preferences,'branch_dashboard')): ?>
                <section class="panel branch-dashboard-panel"><div class="panel-head"><div><h2>Branch / Section Dashboard</h2><div class="sub">Focused branch / section view within the current multi-filter selection.</div></div><form method="GET" class="branch-head"><input type="hidden" name="filters_submitted" value="1"><?php ad_hidden_values('year',$yearsSelected); ad_hidden_values('months',$months); ad_hidden_values('quarters',$quarters); ad_hidden_values('business_group',$businessGroups); ad_hidden_values('area_ho',$areas); ad_hidden_values('branch',$branches); ad_hidden_values('company',$companies); ad_hidden_values('category',$categoryFilters); ad_hidden_values('detail_category',$detailCategories); ad_hidden_values('employee_status',$employeeStatuses); ?><input type="hidden" name="style" value="<?php echo acm_h($dashboardStyle); ?>"><input type="hidden" name="chart" value="<?php echo acm_h($chartType); ?>"><input type="hidden" name="size" value="<?php echo acm_h($widgetSize); ?>"><input type="hidden" name="trend_period" value="<?php echo acm_h($trendPeriod); ?>"><input type="hidden" name="trend_data" value="<?php echo acm_h($trendDataMode); ?>"><input type="hidden" name="workspace" value="branch_company"><select name="focus_branch" onchange="this.form.submit()"><option value="">Auto-select Branch / Section</option><?php foreach($focusBranchOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $selectedBranch===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></form></div>
                    <?php if($selectedBranch!==''): ?>
                    <div class="branch-kpis"><div class="summary-box"><span>Branch / Section</span><b><?php echo acm_h($selectedBranch); ?></b><small>Selected branch / section</small></div><div class="summary-box"><span>Charges</span><b><?php echo ad_money($branchKpi['total']); ?></b><small>Active charges</small></div><div class="summary-box"><span>Records</span><b><?php echo ad_int($branchKpi['records']); ?></b><small>Matching records</small></div><div class="summary-box"><span>Share of Filtered Total</span><b><?php echo ad_percent($branchKpi['total'],$analyticsKpi['total_charges']); ?></b><small>Current filter scope</small></div></div>
                    <div class="chart-grid" style="margin-top:14px"><div><div class="sub" style="margin-bottom:8px;font-weight:900;color:#31558d">Monthly Trend</div><div class="month-bars"><?php for($m=1;$m<=12;$m++):$height=max(5,(int)round(($branchMonthData[$m]['total']/$branchMonthMax)*120));?><div class="bar-col" data-report-value="<?php echo (float)$branchMonthData[$m]['total']; ?>" data-report-records="<?php echo (int)$branchMonthData[$m]['records']; ?>"><div class="bar-stick" style="height:<?php echo $height; ?>px"></div><span class="bar-label"><?php echo substr(acm_month_name($m),0,3); ?></span></div><?php endfor;?></div></div><div><div class="sub" style="margin-bottom:8px;font-weight:900;color:#31558d">Category Mix</div><div class="mini-list"><?php foreach($branchCategoryRows as $row):?><div class="mini-row"><div><b><?php echo acm_h(acm_category_label($row['category'])); ?></b><span><?php echo ad_int($row['records']); ?> records</span></div><b><?php echo ad_money($row['total']); ?></b></div><?php endforeach;if(!$branchCategoryRows):?><div class="empty">No branch category data.</div><?php endif;?></div></div></div>
                    <?php else: ?><div class="empty">No branch available for the current filter.</div><?php endif; ?>
                </section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if($workspace==='matrix'): ?>
                <?php if(ad_widget($preferences,'matrix')): ?>
                <section class="panel matrix-panel"><div class="panel-head"><div><h2>Audit Matrix</h2><div class="sub">Branch / Section totals by quarter for <?php echo acm_h($yearLabel); ?>.</div></div></div><div class="responsive-table"><table class="matrix"><thead><tr><th>Branch / Section</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Total</th></tr></thead><tbody><?php foreach($matrixRows as $row):?><tr><td><?php echo acm_h($row['branch_section']); ?></td><td><?php echo ad_money($row['q1']); ?></td><td><?php echo ad_money($row['q2']); ?></td><td><?php echo ad_money($row['q3']); ?></td><td><?php echo ad_money($row['q4']); ?></td><td><?php echo ad_money($row['total']); ?></td></tr><?php endforeach;if(!$matrixRows):?><tr><td colspan="6" class="empty">No matrix data.</td></tr><?php endif;?></tbody></table></div></section>
                <?php endif; ?>
                <?php if(ad_widget($preferences,'details')): ?>
                <section class="panel detail-report-panel"><div class="panel-head"><div><h2>Detailed Audit Report</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Latest 40 Employee Charges records matching the dashboard filters.' : 'Latest 40 canonical charge records matching the dashboard filters.'; ?></div></div><?php if ($canManageChargesDashboard): ?><a class="btn btn-light" href="charges_monitoring.php?view=records&type=<?php echo acm_h(count($categoryFilters)===1?$categoryFilters[0]:'EMPLOYEE'); ?>">Open Full Records</a><?php endif; ?></div><div class="responsive-table"><table class="detail-table"><thead><tr><th style="width:11%">Date</th><th style="width:12%">Branch / Section</th><th style="width:15%">Company</th><th style="width:15%">Main Category</th><th style="width:16%">Detail Category</th><th style="width:12%">Employee Status</th><th style="width:11%">Amount</th><th style="width:8%">Quarter</th></tr></thead><tbody><?php foreach($detailRows as $row):$detail=$row['category']==='SR'?trim(($row['negative_category']?:'-').' / '.($row['positive_category']?:'-')):($row['detail_category']?:'-');?><tr><td data-label="Date"><?php echo acm_h($row['transaction_date'] ?: '-'); ?></td><td data-label="Branch / Section"><?php echo acm_h($row['branch_section'] ?: '-'); ?></td><td data-label="Company"><?php echo acm_h($row['company'] ?: '-'); ?></td><td data-label="Main Category"><?php echo acm_h(acm_category_label($row['category'])); ?></td><td data-label="Detail Category"><?php echo acm_h($detail); ?></td><td data-label="Employee Status"><?php echo acm_h($row['employee_status'] ?: '-'); ?></td><td data-label="Amount" class="money"><?php echo ad_money($row['charge_amount']); ?></td><td data-label="Quarter"><span class="pill">Q<?php echo intval($row['report_quarter']); ?></span></td></tr><?php endforeach;if(!$detailRows):?><tr><td colspan="8" class="empty">No audit records match the selected filters.</td></tr><?php endif;?></tbody></table></div></section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if($workspace==='management'): ?>
                <?php if(ad_widget($preferences,'management')): ?>
                <section class="panel management-panel"><div class="panel-head"><div><h2>Management Summary</h2><div class="sub">Audit operational indicators for the selected filters.</div></div></div><div class="management-grid"><div class="summary-box"><span>Top Branch / Section</span><b><?php echo acm_h($topBranch['branch_section'] ?: '-'); ?></b><small><?php echo ad_money($topBranch['total']); ?></small></div><div class="summary-box"><span>Top Category</span><b><?php echo $topCategory['category']?acm_h(acm_category_label($topCategory['category'])):'-'; ?></b><small><?php echo ad_money($topCategory['total']); ?></small></div><div class="summary-box"><span>Open Outstanding</span><b><?php echo ad_int($financial['open_records']); ?></b><small><?php echo ad_money($financial['outstanding']); ?> outstanding</small></div><div class="summary-box"><span>Settled / Collected</span><b><?php echo ad_money($financial['settled']); ?></b><small>Recorded settlements</small></div></div></section>
                <?php endif; ?>
                <?php if(ad_widget($preferences,'employees')): ?>
                <section class="panel employee-panel"><div class="panel-head"><div><h2>Employee Status Summary</h2><div class="sub"><?php echo ad_int($employeeMonitoringCard['records']); ?> Employee Charges records • <?php echo ad_money($employeeMonitoringCard['total']); ?> total Employee Charges.</div></div></div><div class="status-grid"><?php foreach(array_slice($employeeStatusRows,0,8) as $row):?><div class="summary-box"><span><?php echo acm_h($row['employee_status']); ?></span><b><?php echo ad_int($row['records']); ?></b><small><?php echo ad_money($row['total']); ?></small></div><?php endforeach;if(!$employeeStatusRows):?><div class="empty" style="grid-column:1/-1">No employee status data.</div><?php endif;?></div></section>
                <?php if($showEmployeeChargeSummary): ?>
                <section class="panel employee-charge-summary"><div class="panel-head"><div><h2>Employee Charges</h2><div class="sub">Employee-level allocation with the actual Branch / Section represented by the current dashboard filters.</div></div></div><div class="responsive-table"><table class="employee-summary-table"><thead><tr><th style="width:21%">Employee</th><th style="width:19%">Branch / Section</th><th style="width:10%">Records</th><th style="width:17%">Monitored Amount</th><th>Category Breakdown</th></tr></thead><tbody><?php foreach($employeeSummary as $employee): ?><tr><td data-label="Employee"><span class="employee-name"><?php echo acm_h($employee['employee_name']); ?></span><?php if(trim((string)$employee['employee_code'])!==''): ?><div class="mini-meta"><?php echo acm_h($employee['employee_code']); ?></div><?php endif; ?></td><td data-label="Branch / Section"><div class="employee-branches"><?php if(!empty($employee['branches'])): ?><?php foreach($employee['branches'] as $employeeBranch): ?><span><?php echo acm_h($employeeBranch); ?></span><?php endforeach; ?><?php else: ?><span class="unassigned">Unassigned</span><?php endif; ?></div></td><td data-label="Records"><?php echo ad_int($employee['records']); ?></td><td data-label="Monitored Amount" class="amount"><?php echo ad_money($employee['total']); ?></td><td data-label="Category Breakdown"><div class="employee-breakdown"><?php foreach($employee['breakdown'] as $catKey=>$amount): ?><span><?php echo acm_h($catKey==='EMPLOYEE' ? 'Employee Charges' : (isset($categories[$catKey]) ? acm_category_label($catKey) : $catKey)); ?>: <?php echo ad_money($amount); ?></span><?php endforeach; ?></div></td></tr><?php endforeach; if(!$employeeSummary): ?><tr><td colspan="5" class="empty">No employee charge records match the selected filters.</td></tr><?php endif; ?></tbody></table></div></section>
                <?php endif; ?>
                <?php endif; ?>

                <?php if ($canManageChargesDashboard): ?>
                <section class="panel customizer management-customizer" id="chargesDashboardCustomizer">
                    <div class="panel-head"><div><h2>Customize Dashboard</h2><div class="sub">Visual preferences only. Data permissions and calculations remain unchanged.</div></div></div>
                    <form method="POST">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_dashboard_preferences"><input type="hidden" name="default_year" value="<?php echo intval($yearsSelected ? max($yearsSelected) : $latestYearOption); ?>"><?php foreach(($quarters ?: [1,2,3,4]) as $q):?><input type="hidden" name="default_quarters[]" value="<?php echo $q; ?>"><?php endforeach;?>
                        <label class="section-label">Dashboard Style</label><div class="style-grid"><?php foreach($styles as $key=>$label):?><label class="style-choice"><input type="radio" name="dashboard_style" value="<?php echo acm_h($key); ?>" <?php echo $dashboardStyle===$key?'checked':''; ?>><span><?php echo acm_h($label); ?></span></label><?php endforeach;?></div>
                        <div class="custom-section"><label class="section-label">Widget Controls</label><div class="custom-widget-grid"><?php foreach($widgets as $key=>$label):?><label class="toggle-row"><span><?php echo acm_h($label); ?></span><input type="checkbox" name="visible_widgets[]" value="<?php echo acm_h($key); ?>" <?php echo ad_widget($preferences,$key)?'checked':''; ?>></label><?php endforeach;?></div></div>
                        <div class="customizer-controls"><div class="custom-section"><label class="section-label">Chart Type</label><div class="segmented"><?php foreach(['bar'=>'Bar','line'=>'Line','donut'=>'Donut','table'=>'Table'] as $key=>$label):?><label><input type="radio" name="chart_type" value="<?php echo $key; ?>" <?php echo $chartType===$key?'checked':''; ?>><span><?php echo $label; ?></span></label><?php endforeach;?></div></div><div class="custom-section"><label class="section-label">Widget Size</label><div class="segmented"><?php foreach(['small'=>'Small','medium'=>'Medium','large'=>'Large','full'=>'Full'] as $key=>$label):?><label><input type="radio" name="widget_size" value="<?php echo $key; ?>" <?php echo $widgetSize===$key?'checked':''; ?>><span><?php echo $label; ?></span></label><?php endforeach;?></div></div></div>
                        <div class="custom-actions"><button class="btn btn-primary" type="submit">Save My Dashboard</button></div>
                    </form>
                    <form method="POST" class="custom-actions" onsubmit="return confirm('Reset your Audit dashboard layout to default?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reset_dashboard_preferences"><button class="btn btn-danger" type="submit">Reset to Default</button></form>
                    <div class="audit-note"><b>Audit management controls.</b><br>ADL, HR, MIS, and Billing accounts receive the same dashboard analytics in read-only mode. Record management and export stay with Audit/System Admin.</div>
                </section>
                <?php endif; ?>
            <?php endif; ?>

        </div>
        <?php echo odr_register_html(ob_get_clean(), odr_charges_context($filterParams, $workspace, $_SESSION)); ?>
    </div>
</div>

<script>
(function(){
    var fields = Array.prototype.slice.call(document.querySelectorAll('.ms-field'));
    function valueOptions(field){ return Array.prototype.slice.call(field.querySelectorAll('.ms-value')); }
    function checkboxes(field){ return valueOptions(field).map(function(row){ return row.querySelector('input[type="checkbox"]'); }); }
    function selectedValues(field){ return checkboxes(field).filter(function(cb){ return cb.checked; }).map(function(cb){ return cb.value; }); }
    function eligibleRows(field){ return valueOptions(field).filter(function(row){ return !row.classList.contains('dependency-hidden'); }); }
    function updateEmpty(field){
        var visible = eligibleRows(field).filter(function(row){ return !row.classList.contains('search-hidden'); });
        var empty = field.querySelector('.ms-empty');
        if (empty) empty.hidden = visible.length > 0;
    }
    function updateField(field){
        if (!field) return;
        var rows = eligibleRows(field);
        var checked = rows.filter(function(row){ return row.querySelector('input').checked; });
        var all = field.querySelector('[data-select-all]');
        if (all) {
            all.checked = rows.length > 0 && checked.length === rows.length;
            all.indeterminate = checked.length > 0 && checked.length < rows.length;
        }
        var summary = field.querySelector('.ms-summary');
        if (summary) {
            var labels = checked.map(function(row){ return row.querySelector('span').textContent.trim(); });
            var allLabel = field.getAttribute('data-all-label') || 'All';
            if (labels.length === 0 || (rows.length > 0 && labels.length === rows.length)) summary.textContent = allLabel;
            else if (labels.length <= 2) summary.textContent = labels.join(', ');
            else summary.textContent = labels.length + ' ' + (field.getAttribute('data-plural') || 'Items') + ' Selected';
        }
        updateEmpty(field);
    }
    function fieldByName(name){ return document.querySelector('.ms-field[data-filter="' + name + '"]'); }
    function isRestrictive(field){
        if (!field) return false;
        var total = valueOptions(field).length;
        var selected = selectedValues(field).length;
        return selected > 0 && selected < total;
    }
    function splitMeta(row, key){
        var value = row.getAttribute('data-' + key) || '';
        return value ? value.split('|').filter(Boolean) : [];
    }
    function intersects(values, selected){ return values.some(function(value){ return selected.indexOf(value) !== -1; }); }
    function updateDependencies(){
        var groupField = fieldByName('business_group');
        var areaField = fieldByName('area_ho');
        var branchField = fieldByName('branch');
        var categoryField = fieldByName('category');
        var detailField = fieldByName('detail_category');
        var groupSelected = selectedValues(groupField);
        var areaSelected = selectedValues(areaField);
        var categorySelected = selectedValues(categoryField);
        var groupRestricted = isRestrictive(groupField);
        var areaRestricted = isRestrictive(areaField);
        var categoryRestricted = isRestrictive(categoryField);

        if (branchField) valueOptions(branchField).forEach(function(row){
            var groups = splitMeta(row, 'groups');
            var areas = splitMeta(row, 'areas');
            var pairs = splitMeta(row, 'pairs');
            var groupOkay = !groupRestricted || (groups.length > 0 && intersects(groups, groupSelected));
            var areaOkay = !areaRestricted || (areas.length > 0 && intersects(areas, areaSelected));
            var pairOkay = true;
            if (groupRestricted && areaRestricted && pairs.length) {
                pairOkay = pairs.some(function(pair){
                    var parts = pair.split('~');
                    return groupSelected.indexOf(parts[0] || '') !== -1 && areaSelected.indexOf(parts[1] || '') !== -1;
                });
            }
            var input = row.querySelector('input');
            var compatible = groupOkay && areaOkay && pairOkay;
            // Dependencies are browsing assistance only. Never silently clear a
            // user's selected Branch; the backend applies the exact intersection.
            row.classList.toggle('dependency-hidden', !compatible && !input.checked);
        });
        if (detailField) valueOptions(detailField).forEach(function(row){
            var categories = splitMeta(row, 'categories');
            var input = row.querySelector('input');
            var compatible = !categoryRestricted || categories.length === 0 || intersects(categories, categorySelected);
            // Preserve deliberate Detail Category selections even when another
            // filter changes; do not mutate the submitted filter behind the user.
            row.classList.toggle('dependency-hidden', !compatible && !input.checked);
        });
        updateField(branchField);
        updateField(detailField);
    }
    function closeAll(except){
        fields.forEach(function(field){
            if (field !== except) {
                field.classList.remove('open');
                var trigger = field.querySelector('.ms-trigger');
                if (trigger) trigger.setAttribute('aria-expanded','false');
            }
        });
    }
    fields.forEach(function(field){
        var trigger = field.querySelector('.ms-trigger');
        var menu = field.querySelector('.ms-menu');
        var all = field.querySelector('[data-select-all]');
        var search = field.querySelector('.ms-search');
        if (trigger) trigger.addEventListener('click', function(){
            var opening = !field.classList.contains('open');
            closeAll(field);
            field.classList.toggle('open', opening);
            trigger.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (opening && menu) {
                menu.classList.remove('align-right');
                requestAnimationFrame(function(){
                    var rect = menu.getBoundingClientRect();
                    if (rect.right > window.innerWidth - 12) menu.classList.add('align-right');
                    if (search) { search.focus(); search.select(); }
                });
            }
        });
        if (menu) menu.addEventListener('click', function(event){ event.stopPropagation(); });
        if (all) all.addEventListener('change', function(){
            eligibleRows(field).forEach(function(row){ row.querySelector('input').checked = all.checked; });
            updateField(field);
            if (['business_group','area_ho','category'].indexOf(field.getAttribute('data-filter')) !== -1) updateDependencies();
        });
        valueOptions(field).forEach(function(row){
            row.querySelector('input').addEventListener('change', function(){
                updateField(field);
                if (['business_group','area_ho','category'].indexOf(field.getAttribute('data-filter')) !== -1) updateDependencies();
            });
        });
        if (search) search.addEventListener('input', function(){
            var term = search.value.trim().toLowerCase();
            valueOptions(field).forEach(function(row){
                var text = row.getAttribute('data-search') || '';
                row.classList.toggle('search-hidden', term !== '' && text.indexOf(term) === -1);
            });
            updateEmpty(field);
        });
        updateField(field);
    });
    document.addEventListener('click', function(event){
        if (!event.target.closest('.ms-field')) closeAll();
    });
    document.addEventListener('keydown', function(event){ if (event.key === 'Escape') closeAll(); });
    window.addEventListener('resize', function(){ closeAll(); });

    // PATCH V2 434: Keep complete KPI values visible on one line.
    // Only the font size is reduced when the rendered value is wider than
    // the available KPI copy area; calculations, formatting and layout stay intact.
    var kpiFitFrame = 0;
    function fitAuditKpiValues(){
        document.querySelectorAll('.approved-kpi-grid .kpi strong').forEach(function(value){
            // Shared compact KPI typography already fits the supported money range.
            if (value.closest('.ordesk-kpi-card')) return;
            value.style.removeProperty('font-size');
            value.style.removeProperty('letter-spacing');
            var available = value.clientWidth;
            if (!available) return;
            var size = parseFloat(window.getComputedStyle(value).fontSize) || 18;
            var guard = 0;
            while (value.scrollWidth > available && size > 9.5 && guard < 40) {
                size = Math.max(9.5, size - 0.5);
                value.style.fontSize = size.toFixed(1) + 'px';
                guard++;
            }
            if (value.scrollWidth > available) {
                value.style.letterSpacing = '-0.65px';
                while (value.scrollWidth > available && size > 8.5 && guard < 60) {
                    size = Math.max(8.5, size - 0.5);
                    value.style.fontSize = size.toFixed(1) + 'px';
                    guard++;
                }
            }
        });
    }
    function scheduleAuditKpiFit(){
        if (kpiFitFrame) cancelAnimationFrame(kpiFitFrame);
        kpiFitFrame = requestAnimationFrame(fitAuditKpiValues);
    }
    scheduleAuditKpiFit();
    window.addEventListener('resize', scheduleAuditKpiFit, {passive:true});
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(scheduleAuditKpiFit);

    updateDependencies();
})();
</script>
</body>
</html>
