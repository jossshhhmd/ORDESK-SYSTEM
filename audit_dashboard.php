<?php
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
require_once __DIR__ . '/helpers/audit_dashboard_dataset.php';
require_once __DIR__ . '/helpers/audit_branch_catalog.php';

ordesk_require_module_access('CHARGES_DASHBOARD', 'This Charges Dashboard is available to Audit, ADL, HR, MIS, Billing, and System Admin accounts.');
ordesk_require_module_manage_on_post('CHARGES_DASHBOARD', 'This shared Charges Dashboard is read-only for your department.');
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userEmail = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$isAuditUser = ($role === 'ADMIN') || (in_array($role, ['STAFF', 'MANAGER'], true) && $department === 'AUDIT');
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
        ['c.area_ho', $filters['area_ho'] ?? [], 's'],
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
        $areaValues = $isEmployee ? ad_employee_dimension_values($row, 'area_ho', 'monitoring') : [ad_upper($row['area_ho'] ?? '')];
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
        if (!ad_matches_any($areaValues, $filters['area_ho'] ?? [], 'ad_upper')) return false;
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
        if (!ad_matches_any(ad_employee_dimension_values($row, 'area_ho', $dimensionMode), $filters['area_ho'] ?? [], 'ad_upper')) return false;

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
$areaOptions = array_values(array_unique(array_filter(array_map('ad_upper', $areaOptions))));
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
$yearRaw = $filtersSubmitted ? ($_GET['year'] ?? []) : [$defaultYear];
$monthRaw = $filtersSubmitted ? ($_GET['months'] ?? []) : [];
$quarterRaw = $filtersSubmitted ? ($_GET['quarters'] ?? []) : ($preferences['default_quarters'] ?? [1,2,3,4]);
$yearsSelected = ad_allowed(array_map('intval', ad_values($yearRaw)), $yearOptions);
$months = ad_allowed(array_map('intval', ad_values($monthRaw)), range(1,12));
$quarters = ad_allowed(array_map('intval', ad_values($quarterRaw)), [1,2,3,4]);
rsort($yearsSelected, SORT_NUMERIC); sort($months); sort($quarters);
$businessGroups = ad_allowed(ad_values($_GET['business_group'] ?? [], 'abc_normalize_business_group'), $businessGroupOptions);
$areas = ad_allowed(ad_values($_GET['area_ho'] ?? [], 'ad_upper'), $areaOptions);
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

/*
 * Canonical Audit dataset.
 *
 * Load the year scope once, normalize Company values, and attach optional
 * source metadata to Employee rows before applying dashboard filters. Every
 * valid row keeps its own Main Category and remains countable; Control No.
 * relationships are used only for safe fallback/filter context.
 */
$scopeFilters = ['year' => $effectiveYears];
[$scopeWhereSql, $scopeWhereTypes, $scopeWhereParams] = ad_build_where($scopeFilters, false);
$scopeRows = ad_prepared_rows(
    $conn,
    "SELECT c.* FROM audit_charge_monitoring c WHERE {$scopeWhereSql} ORDER BY c.transaction_date DESC,c.id DESC",
    $scopeWhereTypes,
    $scopeWhereParams
);
$scopeRows = acm_apply_company_mapping($conn, $scopeRows);
$scopeRows = ad_apply_authoritative_branch_ownership($scopeRows, $branchCatalog);
$scopeRows = ad_dashboard_normalize_rows($scopeRows);
$auditUniverse = ada_prepare_dataset($scopeRows);
$employeeMonitoringView = ad_is_employee_monitoring_view($categoryFilters);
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
        ordesk_forbidden('Export is available only to Audit/System Admin Charges Monitoring managers.');
    }
    /* Export uses the exact rows currently represented by the dashboard. */
    $exportRows = $dashboardRows;
    $headers = ['Record No','Main Category','Detail Category','Negative Category','Positive Category','Transaction Date','Year','Month','Quarter','SW/Ocampos','Area/H.O','Branch/Section','Company','Control No','Employee Code','Employee Name','Employee Status','Charge Status','Code','Negative Code','Negative Qty','Positive Code','Positive Qty','Particular','Quantity','Charge Amount','System Status','Remarks'];
    $rows = [];
    foreach ($exportRows as $row) {
        $rows[] = [
            $row['record_no'], acm_category_label($row['category']), $row['detail_category'], $row['negative_category'], $row['positive_category'], $row['transaction_date'],
            $row['report_year'], acm_month_name($row['report_month']), 'Q' . $row['report_quarter'], $row['business_group'], $row['area_ho'], $row['branch_section'], $row['company'], $row['control_no'],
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

$quarterData = ada_quarter_totals($analyticsRows);
$quarterMax = 1;
foreach ($displayQuarters as $q) $quarterMax = max($quarterMax, (float)$quarterData[$q]['total']);

$branchTotals = ada_group_totals($analyticsRows, 'branch_section', '', 10);
$branchMax = 1;
foreach ($branchTotals as $row) $branchMax = max($branchMax, (float)$row['total']);
// dashboardRows already carry the canonical Company field from the shared mapping service.
$companyTotals = ada_group_totals($analyticsRows, 'company', '', 10);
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

$focusBranchOptions = abc_compatible_branch_codes($branchCatalog, $businessGroups, $areas, $branches);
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

/* Values for the selected-quarter line chart. */
$linePoints = [];
$lineWidth = 520; $lineHeight = 180; $linePadding = 24;
$activeQuarterPositions = $displayQuarters;
$positionCount = count($activeQuarterPositions);
foreach ($activeQuarterPositions as $i => $q) {
    $x = $positionCount > 1 ? $linePadding + ($i * (($lineWidth - 2*$linePadding) / ($positionCount - 1))) : ($lineWidth / 2);
    $ratio = $quarterMax > 0 ? ((float)$quarterData[$q]['total'] / $quarterMax) : 0;
    $y = $lineHeight - $linePadding - ($ratio * ($lineHeight - 2*$linePadding));
    $linePoints[] = round($x,1) . ',' . round($y,1);
}
$linePointsAttr = implode(' ', $linePoints);
$quarterColors = [1=>'#2866ce',2=>'#e17a19',3=>'#14a0ad',4=>'#7b4bc4'];
$quarterSelectedTotal = 0.0;
foreach ($displayQuarters as $q) $quarterSelectedTotal += (float)$quarterData[$q]['total'];
$quarterDonutParts = [];
$cumulativeQuarterPct = 0.0;
if ($quarterSelectedTotal > 0) {
    foreach ($displayQuarters as $q) {
        $startPct = $cumulativeQuarterPct;
        $cumulativeQuarterPct += ((float)$quarterData[$q]['total'] / $quarterSelectedTotal) * 100;
        $quarterDonutParts[] = $quarterColors[$q] . ' ' . round($startPct,2) . '% ' . round($cumulativeQuarterPct,2) . '%';
    }
}
$quarterDonutGradient = $quarterDonutParts ? implode(',', $quarterDonutParts) : '#e9eff8 0 100%';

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
    'size'=>$widgetSize
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Charges Monitoring Dashboard | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<style>
:root{--blue:#1559c6;--deep:#123f86;--text:#183a70;--muted:#6d7a90;--line:#dce6f5;--bg:#f4f7fb;--green:#15864a;--orange:#e47a11;--red:#d13e4d;--purple:#7848c7;--cyan:#1198ab}
*{box-sizing:border-box;font-family:Inter,"Segoe UI",Arial,sans-serif}html,body{max-width:100%;overflow-x:hidden}body{margin:0;background:var(--bg);color:var(--text)}.main{margin-left:260px;padding:22px;max-width:calc(100vw - 260px)}
.hero{background:#fff;border:1px solid var(--line);border-radius:20px;padding:20px 22px;margin-bottom:16px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px;box-shadow:0 10px 28px rgba(18,61,120,.06)}.hero h1{margin:0;font-size:28px;letter-spacing:-.5px;color:#154692}.hero p{margin:7px 0 0;color:var(--muted);font-weight:650;font-size:13px}.audit-only{display:inline-flex;padding:7px 10px;border-radius:999px;background:#edf4ff;color:#1b58b6;border:1px solid #d5e4fb;font-size:11px;font-weight:900;white-space:nowrap}.hero-actions{display:flex;gap:8px;flex-wrap:wrap}.btn{border:0;border-radius:10px;padding:10px 13px;font-size:12px;font-weight:850;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px}.btn-primary{background:var(--blue);color:white}.btn-light{background:#edf3fc;color:#24529a}.btn-success{background:#16874b;color:#fff}.btn-danger{background:#fff0f1;color:#aa2431;border:1px solid #ffd6da}
.alert{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:800}.alert.success{background:#e7f8ee;color:#146e3f}.alert.error{background:#ffe9ea;color:#a52834}
.filter-panel,.panel,.customizer{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 8px 24px rgba(18,61,120,.05)}.filter-panel{padding:15px;margin-bottom:16px;overflow:visible;position:relative;z-index:20}.filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end;min-width:0}.filter-field{min-width:0;position:relative}.filter-field>label,.customizer label.section-label{display:block;color:#52627b;font-size:10px;text-transform:uppercase;letter-spacing:.05em;font-weight:900;margin-bottom:6px}.filter-actions{display:flex;gap:8px;align-items:center;min-height:40px}.ms-wrap{position:relative;min-width:0}.ms-trigger{width:100%;height:40px;border:1px solid #cfdced;border-radius:10px;padding:0 11px;background:#fff;color:#284b82;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;text-align:left;transition:border-color .15s ease,box-shadow .15s ease}.ms-trigger:hover,.ms-field.open .ms-trigger{border-color:#7ca7e4;box-shadow:0 0 0 3px rgba(48,108,199,.08)}.ms-summary{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ms-chevron{font-size:14px;color:#71829b;transition:transform .15s ease}.ms-field.open .ms-chevron{transform:rotate(180deg)}.ms-menu{display:none;position:absolute;z-index:1000;top:calc(100% + 6px);left:0;width:max(100%,280px);max-width:min(360px,calc(100vw - 32px));background:#fff;border:1px solid #d5e1f1;border-radius:12px;box-shadow:0 18px 40px rgba(24,58,112,.18);padding:8px;overflow:hidden}.ms-field.open .ms-menu{display:block}.ms-menu.align-right{left:auto;right:0}.ms-search-wrap{padding-bottom:7px}.ms-search{width:100%;height:34px;border:1px solid #d5e1f1;border-radius:8px;padding:0 9px;color:#294e84;font-size:11px;outline:none}.ms-search:focus{border-color:#78a6e4;box-shadow:0 0 0 3px rgba(48,108,199,.08)}.ms-option{display:flex!important;align-items:center;gap:8px;margin:0!important;padding:8px 7px;border-radius:8px;color:#354f73!important;font-size:11px!important;font-weight:750!important;text-transform:none!important;letter-spacing:0!important;cursor:pointer;line-height:1.3}.ms-option:hover{background:#f3f7fd}.ms-option input{width:15px;height:15px;margin:0;accent-color:#1b62cf;flex:0 0 auto}.ms-option span{min-width:0;overflow-wrap:anywhere}.ms-select-all{border-bottom:1px solid #edf1f7;border-radius:8px 8px 0 0;margin-bottom:4px!important;font-weight:900!important;color:#234e8c!important}.ms-options{max-height:220px;overflow:auto;padding-right:2px}.ms-option.dependency-hidden,.ms-option.search-hidden{display:none!important}.ms-empty{padding:14px 8px;text-align:center;color:#7a889c;font-size:10px;font-weight:800}.employee-summary-table{width:100%;border-collapse:collapse;table-layout:fixed}.employee-summary-table th,.employee-summary-table td{padding:10px 8px;border-bottom:1px solid #edf1f7;font-size:10px;vertical-align:top;overflow-wrap:anywhere}.employee-summary-table th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.employee-summary-table .employee-name{font-weight:900;color:#244d88}.employee-breakdown{display:flex;flex-wrap:wrap;gap:5px;margin-top:4px}.employee-breakdown span{display:inline-flex;padding:4px 6px;border-radius:999px;background:#f0f5fc;color:#4b6384;font-size:9px;font-weight:800}.employee-summary-table .amount{text-align:right;font-weight:900;color:#174793}
.dashboard-layout{display:grid;grid-template-columns:minmax(0,1fr) 286px;gap:16px;align-items:start}.dashboard-layout.viewer-only{grid-template-columns:minmax(0,1fr)}.dashboard-content{min-width:0;display:flex;flex-direction:column;gap:16px}.panel{padding:17px;min-width:0;overflow:hidden}.panel-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:13px}.panel h2{margin:0;font-size:17px;color:#174793}.panel .sub{margin-top:4px;color:var(--muted);font-size:11px;font-weight:650}.kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.kpi{border:1px solid #e0e9f6;background:#fff;border-radius:14px;padding:13px;min-width:0;position:relative;overflow:hidden}.kpi:before{content:"";position:absolute;inset:0 auto 0 0;width:4px;background:#cbdcf5}.kpi.total:before{background:var(--blue)}.kpi.records:before{background:var(--green)}.kpi.employee:before{background:var(--purple)}.kpi.lost:before{background:var(--orange)}.kpi.sr:before{background:var(--cyan)}.kpi.account:before{background:#ed5367}.kpi.other:before{background:#7e8da5}.kpi.services:before{background:#9366cf}.kpi span{display:block;color:#6d7990;font-size:9px;text-transform:uppercase;font-weight:900;letter-spacing:.04em;min-height:22px}.kpi strong{display:block;margin-top:5px;color:#173e7b;font-size:18px;line-height:1.05;overflow-wrap:anywhere}.kpi small{display:block;margin-top:5px;color:#718098;font-size:10px;font-weight:750}.chart-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.chart-panel{min-height:300px}.bars{height:220px;display:flex;align-items:flex-end;gap:8px;padding:12px 4px 0}.bar-col{flex:1;min-width:0;text-align:center}.bar-value{font-size:10px;font-weight:850;color:#315789;display:block;margin-bottom:5px;overflow-wrap:anywhere}.bar-stick{width:62%;margin:0 auto;background:linear-gradient(180deg,#2b68d2,#88b3f4);border-radius:7px 7px 2px 2px;min-height:7px}.bar-label{display:block;margin-top:7px;font-size:10px;font-weight:900;color:#64738b}.line-chart{width:100%;height:220px;display:block}.line-chart polyline{fill:none;stroke:#2863ca;stroke-width:4;stroke-linecap:round;stroke-linejoin:round}.line-chart circle{fill:white;stroke:#2863ca;stroke-width:3}.chart-legend{display:grid;gap:8px}.hbar-row{display:grid;grid-template-columns:minmax(100px,145px) minmax(0,1fr) minmax(82px,92px);gap:10px;align-items:center}.hbar-name{font-size:11px;font-weight:850;color:#2c4d7d;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.25}.hbar-track{height:10px;background:#edf3fb;border-radius:999px;overflow:hidden}.hbar-fill{height:100%;background:#3772d8;border-radius:999px}.hbar-value{font-size:10px;font-weight:850;color:#31527f;text-align:right;white-space:nowrap}.donut-wrap{display:grid;grid-template-columns:170px minmax(0,1fr);gap:18px;align-items:center}.donut{width:155px;height:155px;border-radius:50%;margin:auto;position:relative;background:conic-gradient(#2866ce 0 28%,#e17a19 28% 50%,#14a0ad 50% 66%,#7b4bc4 66% 80%,#e85266 80% 91%,#7b8da9 91% 100%)}.donut:after{content:"";position:absolute;inset:29px;background:white;border-radius:50%}.donut-center{position:absolute;inset:0;z-index:2;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#60708a;padding:0 18px;text-align:center}.donut-center b{font-size:15px;color:#214d90;line-height:1.15;max-width:100%;overflow-wrap:anywhere}.mini-list{display:grid;gap:8px}.mini-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(96px,max-content);gap:10px;align-items:start;border-bottom:1px solid #edf1f7;padding-bottom:8px}.mini-row:last-child{border-bottom:0}.mini-text{min-width:0}.mini-title{display:block;font-size:11px;color:#284d86;font-weight:850;line-height:1.3;overflow-wrap:anywhere}.mini-meta{display:block;margin-top:3px;font-size:10px;color:#728098;font-weight:700;line-height:1.35;overflow-wrap:anywhere}.mini-value{display:block;font-size:11px;color:#284d86;font-weight:900;text-align:right;white-space:nowrap;line-height:1.3}.status-grid,.management-grid,.branch-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.summary-box{border:1px solid #e0e9f5;border-radius:13px;padding:12px;min-width:0}.summary-box span{display:block;color:#718099;font-size:9px;text-transform:uppercase;font-weight:900}.summary-box b{display:block;margin-top:6px;color:#174793;font-size:16px;overflow-wrap:anywhere}.summary-box small{display:block;color:#75839a;font-size:10px;margin-top:4px;font-weight:700}.branch-head{display:flex;gap:10px;align-items:center}.branch-head select{border:1px solid #ccd9eb;border-radius:9px;padding:7px 9px;color:#27518d;font-weight:800}.month-bars{height:170px;display:flex;align-items:flex-end;gap:5px}.month-bars .bar-stick{width:80%}.month-bars .bar-label{font-size:8px}.matrix{width:100%;border-collapse:collapse;table-layout:fixed}.matrix th,.matrix td{padding:9px 8px;border-bottom:1px solid #edf1f7;font-size:10px;overflow-wrap:anywhere;text-align:right}.matrix th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.matrix th:first-child,.matrix td:first-child{text-align:left;font-weight:850;color:#244b86}.matrix td:last-child{font-weight:900;color:#174793}.detail-table{width:100%;border-collapse:collapse;table-layout:fixed}.detail-table th,.detail-table td{padding:9px 8px;border-bottom:1px solid #edf1f7;font-size:10px;vertical-align:top;overflow-wrap:anywhere}.detail-table th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:9px}.detail-table .money{text-align:right;font-weight:900;color:#174793}.detail-table .pill{display:inline-flex;border-radius:999px;background:#edf4ff;color:#2456a8;padding:4px 6px;font-size:9px;font-weight:900}.empty{text-align:center;color:#78869b;font-weight:800;padding:24px}
.customizer{padding:15px;position:sticky;top:16px;max-height:calc(100vh - 32px);overflow-y:auto}.customizer h2{margin:0;color:#174793;font-size:17px}.customizer .help{color:#76849a;font-size:10px;font-weight:650;margin:5px 0 13px}.style-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}.style-choice input{position:absolute;opacity:0;pointer-events:none}.style-choice span{display:flex;min-height:70px;border:1px solid #d9e4f3;border-radius:10px;align-items:center;justify-content:center;text-align:center;padding:8px;color:#31578f;font-size:10px;font-weight:850;background:#fff}.style-choice input:checked+span{border:2px solid #2164d0;background:#f3f8ff;color:#174b9d}.custom-section{padding-top:13px;margin-top:13px;border-top:1px solid #edf1f7}.toggle-row{display:flex;justify-content:space-between;gap:8px;align-items:center;margin:8px 0;color:#405574;font-size:10px;font-weight:800}.toggle-row input{accent-color:#1d66d6}.segmented{display:grid;grid-template-columns:repeat(4,1fr);gap:5px}.segmented label input{position:absolute;opacity:0}.segmented label span{display:block;border:1px solid #d8e3f2;border-radius:8px;text-align:center;padding:8px 3px;font-size:9px;color:#47617f;font-weight:850}.segmented label input:checked+span{background:#edf5ff;border-color:#3c76d7;color:#174f9f}.custom-actions{display:grid;gap:7px;margin-top:14px}.audit-note{margin-top:14px;background:#f0f6ff;border:1px solid #d5e4fb;border-radius:11px;padding:11px;color:#31558d;font-size:10px;line-height:1.45;font-weight:750}
.style-compact .panel{padding:12px}.style-compact .dashboard-content{gap:10px}.style-compact .kpi{padding:10px}.style-compact .kpi strong{font-size:15px}.style-compact .chart-panel{min-height:250px}.style-visual .chart-grid{grid-template-columns:1fr}.style-visual .chart-panel{min-height:340px}.style-executive .kpi-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.style-executive .detail-report-panel{display:none}.style-branch_focus .branch-dashboard-panel{order:-6}.style-branch_focus .branch-dashboard-panel{border:2px solid #cfe0fa}.style-audit_matrix .matrix-panel{order:-7;border:2px solid #cfe0fa}.widget-small .chart-panel{min-height:245px}.widget-large .chart-panel{min-height:345px}.widget-full .chart-grid{grid-template-columns:1fr}
@media(max-width:1450px){.filter-actions{grid-column:span 1}.kpi-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.dashboard-layout{grid-template-columns:minmax(0,1fr) 260px}.dashboard-layout.viewer-only{grid-template-columns:minmax(0,1fr)}}
@media(max-width:1180px){.dashboard-layout{grid-template-columns:1fr}.customizer{position:static;max-height:none;order:-1}.style-grid{grid-template-columns:repeat(3,1fr)}.main{padding:16px}.chart-grid{grid-template-columns:1fr 1fr}}
@media(max-width:900px){.main{margin-left:0;max-width:100%;padding:12px}.filter-grid{grid-template-columns:1fr 1fr}.kpi-grid,.status-grid,.management-grid,.branch-kpis{grid-template-columns:1fr 1fr}.chart-grid{grid-template-columns:1fr}.donut-wrap{grid-template-columns:1fr}.mini-row{grid-template-columns:minmax(0,1fr)}.mini-value{text-align:left;white-space:normal}.detail-table thead{display:none}.detail-table,.detail-table tbody,.detail-table tr,.detail-table td{display:block;width:100%}.detail-table tr{border:1px solid #e2e9f4;border-radius:12px;padding:8px;margin-bottom:9px}.detail-table td{border:0;padding:5px 7px}.detail-table td:before{content:attr(data-label);display:block;font-size:8px;text-transform:uppercase;color:#8190a4;font-weight:900;margin-bottom:2px}.matrix th,.matrix td{font-size:8px;padding:7px 4px}}
@media(max-width:600px){.filter-grid{grid-template-columns:1fr}.ms-menu{width:100%;max-width:calc(100vw - 48px)}.kpi-grid,.status-grid,.management-grid,.branch-kpis{grid-template-columns:1fr}.style-grid{grid-template-columns:1fr 1fr}.hero{flex-direction:column}.hero-actions{width:100%}.hero-actions .btn{flex:1}.matrix th:nth-child(2),.matrix td:nth-child(2),.matrix th:nth-child(3),.matrix td:nth-child(3){display:none}.employee-summary-table thead{display:none}.employee-summary-table,.employee-summary-table tbody,.employee-summary-table tr,.employee-summary-table td{display:block;width:100%}.employee-summary-table tr{border:1px solid #e3eaf5;border-radius:10px;padding:7px;margin-bottom:8px}.employee-summary-table td{border:0;padding:5px 6px}.employee-summary-table td:before{content:attr(data-label);display:block;font-size:8px;color:#8290a4;text-transform:uppercase;font-weight:900;margin-bottom:2px}.employee-summary-table .amount{text-align:left}}
</style>
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main style-<?php echo acm_h($dashboardStyle); ?> widget-<?php echo acm_h($widgetSize); ?>">
    <div class="hero">
        <div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><h1>Charges Monitoring Dashboard</h1><span class="audit-only"><?php echo $isSharedChargesViewer ? 'READ-ONLY ANALYTICS' : 'AUDIT MANAGEMENT'; ?></span></div>
            <p><?php echo $isSharedChargesViewer ? 'Shared Charges Monitoring analytics for ADL, HR, MIS, and Billing. Filters and dashboards are view-only.' : 'Charges Monitoring analytics, multi-period comparisons, branch/company filters, detailed records, and saved dashboard styles.'; ?></p>
        </div>
        <?php if ($canManageChargesDashboard): ?>
        <div class="hero-actions">
            <a class="btn btn-light" href="charges_monitoring.php?view=records&type=EMPLOYEE">Open Records</a>
            <a class="btn btn-success" href="<?php echo acm_h(ad_filter_url(array_merge($filterParams,['export'=>'xlsx']))); ?>">Export Filtered Excel</a>
        </div>
        <?php endif; ?>
    </div>

    <?php if($success!==''): ?><div class="alert success"><?php echo acm_h($success); ?></div><?php endif; ?>
    <?php if($error!==''): ?><div class="alert error"><?php echo acm_h($error); ?></div><?php endif; ?>

    <div class="filter-panel">
        <form method="GET" class="filter-grid" id="auditFilterForm">
            <input type="hidden" name="filters_submitted" value="1">
            <?php
            ad_multiselect('year', 'Year', ad_option_map($yearOptions), $yearsSelected, 'All Years', 'Year', 'Years');
            ad_multiselect('months', 'Month', $monthOptions, $months, 'All Months', 'Month', 'Months');
            ad_multiselect('quarters', 'Quarter', ['1'=>'Q1','2'=>'Q2','3'=>'Q3','4'=>'Q4'], $quarters, 'All Quarters', 'Quarter', 'Quarters');
            ad_multiselect('business_group', 'SW / OCAMPOS', ad_option_map($businessGroupOptions), $businessGroups, 'All Groups', 'Group', 'Groups');
            ad_multiselect('area_ho', 'Area / H.O', ad_option_map($areaOptions), $areas, 'All Areas', 'Area', 'Areas');
            ad_multiselect('branch', 'Branch', $branchOptionMap, $branches, 'All Branches', 'Branch', 'Branches', 'Search branches...', $branchMeta);
            ad_multiselect('company', 'Company', ad_option_map($companyOptions), $companies, 'All Companies', 'Company', 'Companies', 'Search companies...');
            ad_multiselect('category', 'Main Category', $categoryOptions, $categoryFilters, 'All Categories', 'Category', 'Categories');
            ad_multiselect('detail_category', 'Detail Category', ad_option_map($allDetailOptions), $detailCategories, 'All Detail Categories', 'Detail Category', 'Detail Categories', 'Search detail categories...', $detailMeta);
            ad_multiselect('employee_status', 'Employee Status', ad_option_map($employeeStatusOptions), $employeeStatuses, 'All Statuses', 'Status', 'Statuses');
            ?>
            <input type="hidden" name="style" value="<?php echo acm_h($dashboardStyle); ?>"><input type="hidden" name="chart" value="<?php echo acm_h($chartType); ?>"><input type="hidden" name="size" value="<?php echo acm_h($widgetSize); ?>">
            <div class="filter-actions"><button class="btn btn-primary" type="submit">Apply Filters</button><a class="btn btn-light" href="audit_dashboard.php">Reset</a></div>
        </form>
    </div>

    <div class="dashboard-layout<?php echo $isSharedChargesViewer ? ' viewer-only' : ''; ?>">
        <div class="dashboard-content">
            <?php if(ad_widget($preferences,'kpis')): ?>
            <section class="panel kpi-panel">
                <div class="panel-head"><div><h2>Charges Monitoring Summary</h2><div class="sub"><?php echo acm_h($yearLabel); ?> • <?php echo acm_h($monthLabel); ?> • <?php echo acm_h($quarterLabel); ?> • <?php echo acm_h($dashboardModeDescription); ?></div></div></div>
                <div class="kpi-grid">
                    <div class="kpi total"><span><?php echo acm_h($dashboardAmountLabel); ?></span><strong><?php echo ad_money($kpi['total_charges']); ?></strong><small><?php echo ad_int($kpi['records']); ?> matching records</small></div>
                    <?php $cardMeta=['EMPLOYEE'=>['employee','Employee Charges'],'LOST_PRODUCT'=>['lost','Lost Product'],'SR'=>['sr','SR'],'ACCOUNTABILITY'=>['account','Accountability'],'OTHER_CHARGES'=>['other','Other Charges']];foreach($cardMeta as $key=>$meta):$row=$categoryMap[$key]??['records'=>0,'total'=>0]; ?>
                    <div class="kpi <?php echo acm_h($meta[0]); ?>"><span><?php echo acm_h($meta[1]); ?></span><strong><?php echo ad_money($row['total']); ?></strong><small><?php echo ad_int($row['records']); ?> records<?php echo $key==='EMPLOYEE' ? ' • separate from Total Charges' : ' • ' . ad_percent($row['total'],$kpi['total_charges']) . ' of charges'; ?></small></div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <div class="chart-grid">
                <?php if(ad_widget($preferences,'quarterly')): ?>
                <section class="panel chart-panel quarterly-panel">
                    <div class="panel-head"><div><h2>Quarterly Trend</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Employee Charges by quarter.' : 'Total active charges for the selected filters.'; ?></div></div><span class="audit-only"><?php echo strtoupper(acm_h($chartType)); ?></span></div>
                    <?php if($chartType==='line'): ?>
                        <svg class="line-chart" viewBox="0 0 <?php echo $lineWidth; ?> <?php echo $lineHeight; ?>" preserveAspectRatio="none" aria-label="Quarterly trend line chart">
                            <line x1="24" y1="156" x2="496" y2="156" stroke="#dbe5f3" stroke-width="1"/>
                            <polyline points="<?php echo acm_h($linePointsAttr); ?>"></polyline>
                            <?php foreach($activeQuarterPositions as $i=>$q):$pt=explode(',',$linePoints[$i]);?><circle cx="<?php echo $pt[0]; ?>" cy="<?php echo $pt[1]; ?>" r="5"></circle><?php endforeach;?>
                        </svg>
                        <div style="display:grid;grid-template-columns:repeat(<?php echo max(1,count($displayQuarters)); ?>,1fr);gap:6px"><?php foreach($displayQuarters as $q):?><div style="text-align:center;font-size:10px;font-weight:800;color:#61728b"><b style="display:block;color:#234f8e">Q<?php echo $q; ?></b><?php echo ad_money($quarterData[$q]['total']); ?></div><?php endforeach;?></div>
                    <?php elseif($chartType==='donut'): ?>
                        <div class="donut-wrap"><div class="donut" style="background:conic-gradient(<?php echo acm_h($quarterDonutGradient); ?>)"><div class="donut-center"><b><?php echo ad_money($analyticsKpi['total_charges']); ?></b><span><?php echo $employeeMonitoringView ? 'Employee' : 'Total'; ?></span></div></div><div class="mini-list"><?php foreach($displayQuarters as $q):?><div class="mini-row"><div><b>Q<?php echo $q; ?></b><span><?php echo ad_int($quarterData[$q]['records']); ?> records</span></div><b><?php echo ad_money($quarterData[$q]['total']); ?></b></div><?php endforeach;?></div></div>
                    <?php elseif($chartType==='table'): ?>
                        <div class="branch-kpis"><?php foreach($displayQuarters as $q):?><div class="summary-box"><span>Q<?php echo $q; ?></span><b><?php echo ad_money($quarterData[$q]['total']); ?></b><small><?php echo ad_int($quarterData[$q]['records']); ?> records</small></div><?php endforeach;?></div>
                    <?php else: ?>
                        <div class="bars"><?php foreach($displayQuarters as $q):$height=max(7,(int)round(($quarterData[$q]['total']/$quarterMax)*175));?><div class="bar-col"><span class="bar-value"><?php echo $quarterData[$q]['total']>0?ad_money($quarterData[$q]['total']):'₱0'; ?></span><div class="bar-stick" style="height:<?php echo $height; ?>px"></div><span class="bar-label">Q<?php echo $q; ?><br><?php echo ad_int($quarterData[$q]['records']); ?> rec</span></div><?php endforeach;?></div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if(ad_widget($preferences,'branches')): ?>
                <section class="panel chart-panel branches-panel"><div class="panel-head"><div><h2>Branch Performance</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Top branches by Employee Charges.' : 'Top branches by active charges.'; ?></div></div></div><div class="chart-legend"><?php foreach($branchTotals as $row):$pct=max(2,($row['total']/$branchMax)*100);?><div class="hbar-row"><span class="hbar-name" title="<?php echo acm_h($row['branch_section']); ?>"><?php echo acm_h($row['branch_section']); ?></span><div class="hbar-track"><div class="hbar-fill" style="width:<?php echo $pct; ?>%"></div></div><span class="hbar-value"><?php echo ad_money($row['total']); ?></span></div><?php endforeach;if(!$branchTotals):?><div class="empty">No branch data.</div><?php endif;?></div></section>
                <?php endif; ?>

                <?php if(ad_widget($preferences,'categories')): ?>
                <section class="panel chart-panel categories-panel"><div class="panel-head"><div><h2>Category Breakdown</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Employee Charges in the selected period.' : 'Categories included in Total Charges.'; ?></div></div></div><div class="donut-wrap"><div class="donut"><div class="donut-center"><b><?php echo ad_money($analyticsKpi['total_charges']); ?></b><span><?php echo $employeeMonitoringView ? 'Employee' : 'Total'; ?></span></div></div><div class="mini-list"><?php foreach($categoryTotals as $row):?><div class="mini-row"><div class="mini-text"><span class="mini-title"><?php echo acm_h(acm_category_label($row['category'])); ?></span><span class="mini-meta"><?php echo ad_percent($row['total'],$analyticsKpi['total_charges']); ?> • <?php echo ad_int($row['records']); ?> rec</span></div><span class="mini-value"><?php echo ad_money($row['total']); ?></span></div><?php endforeach;if(!$categoryTotals):?><div class="empty">No category data.</div><?php endif;?></div></div></section>
                <?php endif; ?>

                <?php if(ad_widget($preferences,'companies')): ?>
                <section class="panel chart-panel companies-panel"><div class="panel-head"><div><h2>Company Breakdown</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Top companies by Employee Charges.' : 'Top companies by active charges.'; ?></div></div></div><div class="chart-legend"><?php foreach($companyTotals as $row):$pct=max(2,($row['total']/$companyMax)*100);?><div class="hbar-row"><span class="hbar-name" title="<?php echo acm_h($row['company']); ?>"><?php echo acm_h($row['company']); ?></span><div class="hbar-track"><div class="hbar-fill" style="width:<?php echo $pct; ?>%"></div></div><span class="hbar-value"><?php echo ad_money($row['total']); ?></span></div><?php endforeach;if(!$companyTotals):?><div class="empty">No company data.</div><?php endif;?></div></section>
                <?php endif; ?>
            </div>

            <?php if(ad_widget($preferences,'employees')): ?>
            <section class="panel employee-panel"><div class="panel-head"><div><h2>Employee Status Summary</h2><div class="sub"><?php echo ad_int($employeeMonitoringCard['records']); ?> Employee Charges records • <?php echo ad_money($employeeMonitoringCard['total']); ?> total Employee Charges.</div></div></div><div class="status-grid"><?php foreach(array_slice($employeeStatusRows,0,8) as $row):?><div class="summary-box"><span><?php echo acm_h($row['employee_status']); ?></span><b><?php echo ad_int($row['records']); ?></b><small><?php echo ad_money($row['total']); ?></small></div><?php endforeach;if(!$employeeStatusRows):?><div class="empty" style="grid-column:1/-1">No employee status data.</div><?php endif;?></div></section>
            <?php if($showEmployeeChargeSummary): ?>
            <section class="panel employee-charge-summary"><div class="panel-head"><div><h2>Employee Charges Monitoring</h2><div class="sub">Employee-level allocation view using the current dashboard filters.</div></div></div>
                <table class="employee-summary-table"><thead><tr><th style="width:24%">Employee</th><th style="width:13%">Records</th><th style="width:18%">Monitored Amount</th><th>Category Breakdown</th></tr></thead><tbody>
                <?php foreach($employeeSummary as $employee): ?>
                    <tr><td data-label="Employee"><span class="employee-name"><?php echo acm_h($employee['employee_name']); ?></span><?php if(trim((string)$employee['employee_code'])!==''): ?><div class="mini-meta"><?php echo acm_h($employee['employee_code']); ?></div><?php endif; ?></td><td data-label="Records"><?php echo ad_int($employee['records']); ?></td><td data-label="Monitored Amount" class="amount"><?php echo ad_money($employee['total']); ?></td><td data-label="Category Breakdown"><div class="employee-breakdown"><?php foreach($employee['breakdown'] as $catKey=>$amount): ?><span><?php echo acm_h($catKey==='EMPLOYEE' ? 'Employee Charges' : (isset($categories[$catKey]) ? acm_category_label($catKey) : $catKey)); ?>: <?php echo ad_money($amount); ?></span><?php endforeach; ?></div></td></tr>
                <?php endforeach; if(!$employeeSummary): ?><tr><td colspan="4" class="empty">No employee charge records match the selected filters.</td></tr><?php endif; ?>
                </tbody></table>
            </section>
            <?php endif; ?>
            <?php endif; ?>

            <?php if(ad_widget($preferences,'management')): ?>
            <section class="panel management-panel"><div class="panel-head"><div><h2>Management Summary</h2><div class="sub">Audit operational indicators for the selected filters.</div></div></div><div class="management-grid"><div class="summary-box"><span>Top Branch</span><b><?php echo acm_h($topBranch['branch_section'] ?: '-'); ?></b><small><?php echo ad_money($topBranch['total']); ?></small></div><div class="summary-box"><span>Top Category</span><b><?php echo $topCategory['category']?acm_h(acm_category_label($topCategory['category'])):'-'; ?></b><small><?php echo ad_money($topCategory['total']); ?></small></div><div class="summary-box"><span>Open Outstanding</span><b><?php echo ad_int($financial['open_records']); ?></b><small><?php echo ad_money($financial['outstanding']); ?> outstanding</small></div><div class="summary-box"><span>Settled / Collected</span><b><?php echo ad_money($financial['settled']); ?></b><small>Recorded settlements</small></div></div></section>
            <?php endif; ?>

            <?php if(ad_widget($preferences,'branch_dashboard')): ?>
            <section class="panel branch-dashboard-panel"><div class="panel-head"><div><h2>Branch Dashboard</h2><div class="sub">Focused branch view within the current multi-filter selection.</div></div><form method="GET" class="branch-head"><input type="hidden" name="filters_submitted" value="1"><?php ad_hidden_values('year',$yearsSelected); ad_hidden_values('months',$months); ad_hidden_values('quarters',$quarters); ad_hidden_values('business_group',$businessGroups); ad_hidden_values('area_ho',$areas); ad_hidden_values('branch',$branches); ad_hidden_values('company',$companies); ad_hidden_values('category',$categoryFilters); ad_hidden_values('detail_category',$detailCategories); ad_hidden_values('employee_status',$employeeStatuses); ?><input type="hidden" name="style" value="<?php echo acm_h($dashboardStyle); ?>"><input type="hidden" name="chart" value="<?php echo acm_h($chartType); ?>"><input type="hidden" name="size" value="<?php echo acm_h($widgetSize); ?>"><select name="focus_branch" onchange="this.form.submit()"><option value="">Auto-select Branch</option><?php foreach($focusBranchOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $selectedBranch===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></form></div>
                <?php if($selectedBranch!==''): ?>
                <div class="branch-kpis"><div class="summary-box"><span>Branch</span><b><?php echo acm_h($selectedBranch); ?></b><small>Selected branch</small></div><div class="summary-box"><span>Charges</span><b><?php echo ad_money($branchKpi['total']); ?></b><small>Active charges</small></div><div class="summary-box"><span>Records</span><b><?php echo ad_int($branchKpi['records']); ?></b><small>Matching records</small></div><div class="summary-box"><span>Share of Filtered Total</span><b><?php echo ad_percent($branchKpi['total'],$analyticsKpi['total_charges']); ?></b><small>Current filter scope</small></div></div>
                <div class="chart-grid" style="margin-top:14px"><div><div class="sub" style="margin-bottom:8px;font-weight:900;color:#31558d">Monthly Trend</div><div class="month-bars"><?php for($m=1;$m<=12;$m++):$height=max(5,(int)round(($branchMonthData[$m]['total']/$branchMonthMax)*120));?><div class="bar-col"><div class="bar-stick" style="height:<?php echo $height; ?>px"></div><span class="bar-label"><?php echo substr(acm_month_name($m),0,3); ?></span></div><?php endfor;?></div></div><div><div class="sub" style="margin-bottom:8px;font-weight:900;color:#31558d">Category Mix</div><div class="mini-list"><?php foreach($branchCategoryRows as $row):?><div class="mini-row"><div><b><?php echo acm_h(acm_category_label($row['category'])); ?></b><span><?php echo ad_int($row['records']); ?> records</span></div><b><?php echo ad_money($row['total']); ?></b></div><?php endforeach;if(!$branchCategoryRows):?><div class="empty">No branch category data.</div><?php endif;?></div></div></div>
                <?php else: ?><div class="empty">No branch available for the current filter.</div><?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if(ad_widget($preferences,'matrix')): ?>
            <section class="panel matrix-panel"><div class="panel-head"><div><h2>Audit Matrix</h2><div class="sub">Branch totals by quarter for <?php echo acm_h($yearLabel); ?>.</div></div></div><table class="matrix"><thead><tr><th>Branch</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Total</th></tr></thead><tbody><?php foreach($matrixRows as $row):?><tr><td><?php echo acm_h($row['branch_section']); ?></td><td><?php echo ad_money($row['q1']); ?></td><td><?php echo ad_money($row['q2']); ?></td><td><?php echo ad_money($row['q3']); ?></td><td><?php echo ad_money($row['q4']); ?></td><td><?php echo ad_money($row['total']); ?></td></tr><?php endforeach;if(!$matrixRows):?><tr><td colspan="6" class="empty">No matrix data.</td></tr><?php endif;?></tbody></table></section>
            <?php endif; ?>

            <?php if(ad_widget($preferences,'details')): ?>
            <section class="panel detail-report-panel"><div class="panel-head"><div><h2>Detailed Audit Report</h2><div class="sub"><?php echo $employeeMonitoringView ? 'Latest 40 Employee Charges records matching the dashboard filters.' : 'Latest 40 canonical charge records matching the dashboard filters.'; ?></div></div><?php if ($canManageChargesDashboard): ?><a class="btn btn-light" href="charges_monitoring.php?view=records&type=<?php echo acm_h(count($categoryFilters)===1?$categoryFilters[0]:'EMPLOYEE'); ?>">Open Full Records</a><?php endif; ?></div><table class="detail-table"><thead><tr><th style="width:11%">Date</th><th style="width:12%">Branch</th><th style="width:15%">Company</th><th style="width:15%">Main Category</th><th style="width:16%">Detail Category</th><th style="width:12%">Employee Status</th><th style="width:11%">Amount</th><th style="width:8%">Quarter</th></tr></thead><tbody><?php foreach($detailRows as $row):$detail=$row['category']==='SR'?trim(($row['negative_category']?:'-').' / '.($row['positive_category']?:'-')):($row['detail_category']?:'-');?><tr><td data-label="Date"><?php echo acm_h($row['transaction_date'] ?: '-'); ?></td><td data-label="Branch"><?php echo acm_h($row['branch_section'] ?: '-'); ?></td><td data-label="Company"><?php echo acm_h($row['company'] ?: '-'); ?></td><td data-label="Main Category"><?php echo acm_h(acm_category_label($row['category'])); ?></td><td data-label="Detail Category"><?php echo acm_h($detail); ?></td><td data-label="Employee Status"><?php echo acm_h($row['employee_status'] ?: '-'); ?></td><td data-label="Amount" class="money"><?php echo ad_money($row['charge_amount']); ?></td><td data-label="Quarter"><span class="pill">Q<?php echo intval($row['report_quarter']); ?></span></td></tr><?php endforeach;if(!$detailRows):?><tr><td colspan="8" class="empty">No audit records match the selected filters.</td></tr><?php endif;?></tbody></table></section>
            <?php endif; ?>
        </div>

        <?php if ($canManageChargesDashboard): ?>
        <aside class="customizer">
            <h2>Customize Dashboard</h2>
            <div class="help">Choose a saved Audit dashboard style. Customization changes layout/visuals only, never data permissions.</div>
            <form method="POST">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="save_dashboard_preferences"><input type="hidden" name="default_year" value="<?php echo intval($yearsSelected[0] ?? $latestYearOption); ?>"><?php foreach(($quarters ?: [1,2,3,4]) as $q):?><input type="hidden" name="default_quarters[]" value="<?php echo $q; ?>"><?php endforeach;?>
                <label class="section-label">Dashboard Style</label><div class="style-grid"><?php foreach($styles as $key=>$label):?><label class="style-choice"><input type="radio" name="dashboard_style" value="<?php echo acm_h($key); ?>" <?php echo $dashboardStyle===$key?'checked':''; ?>><span><?php echo acm_h($label); ?></span></label><?php endforeach;?></div>
                <div class="custom-section"><label class="section-label">Widget Controls</label><?php foreach($widgets as $key=>$label):?><label class="toggle-row"><span><?php echo acm_h($label); ?></span><input type="checkbox" name="visible_widgets[]" value="<?php echo acm_h($key); ?>" <?php echo ad_widget($preferences,$key)?'checked':''; ?>></label><?php endforeach;?></div>
                <div class="custom-section"><label class="section-label">Chart Type</label><div class="segmented"><?php foreach(['bar'=>'Bar','line'=>'Line','donut'=>'Donut','table'=>'Table'] as $key=>$label):?><label><input type="radio" name="chart_type" value="<?php echo $key; ?>" <?php echo $chartType===$key?'checked':''; ?>><span><?php echo $label; ?></span></label><?php endforeach;?></div></div>
                <div class="custom-section"><label class="section-label">Widget Size</label><div class="segmented"><?php foreach(['small'=>'Small','medium'=>'Medium','large'=>'Large','full'=>'Full'] as $key=>$label):?><label><input type="radio" name="widget_size" value="<?php echo $key; ?>" <?php echo $widgetSize===$key?'checked':''; ?>><span><?php echo $label; ?></span></label><?php endforeach;?></div></div>
                <div class="custom-actions"><button class="btn btn-primary" type="submit">Save My Dashboard</button></div>
            </form>
            <form method="POST" class="custom-actions" onsubmit="return confirm('Reset your Audit dashboard layout to default?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reset_dashboard_preferences"><button class="btn btn-danger" type="submit">Reset to Default</button></form>
            <div class="audit-note"><b>Audit management controls.</b><br>ADL, HR, MIS, and Billing accounts receive the same dashboard analytics in read-only mode. Record management and export stay with Audit/System Admin.</div>
        </aside>
        <?php endif; ?>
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
    updateDependencies();
})();
</script>
</body>
</html>
