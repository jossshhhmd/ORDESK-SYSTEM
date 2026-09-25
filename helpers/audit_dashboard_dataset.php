<?php
/*
PATCH V2 344: Audit safe re-import + Employee net-adjustment support (built on V2 339)

Business rules:
- Every valid audit_charge_monitoring row is one Audit category record and is
  counted once by its own Main Category.
- EMPLOYEE rows are valid Employee Charges records. A matching Control No. in
  another sheet is relationship metadata only; it must NOT suppress the
  Employee row from Total Charges or category totals.
- Source/Employee linking is still built before filters so blank Employee
  dimensions can safely fall back to verified source metadata. Linking never
  changes the row's own category or removes it from financial aggregation.
- Dashboard category cards must always reconcile exactly to Total Charges and
  Total Records for the same active filters.
*/

if (!function_exists('ada_upper')) {
    function ada_upper($value) {
        return strtoupper(trim((string)$value));
    }
}

if (!function_exists('ada_unique_rows_by_id')) {
    function ada_unique_rows_by_id($rows) {
        $unique = [];
        foreach ((array)$rows as $row) {
            $id = intval($row['id'] ?? 0);
            if ($id <= 0 || isset($unique[$id])) continue;
            $unique[$id] = $row;
        }
        return array_values($unique);
    }
}

if (!function_exists('ada_control_group_key')) {
    function ada_control_group_key($row) {
        $controlNo = ada_upper($row['control_no'] ?? '');
        if ($controlNo === '') return '';

        // Control No. is the strongest cross-sheet transaction reference that
        // exists in the current Audit schema. Year + Branch keeps reused control
        // numbers separated while still allowing Employee/source rows to match
        // even when a workbook sheet omits Company or SW/Ocampos metadata.
        return implode('|', [
            intval($row['report_year'] ?? 0),
            ada_upper($row['branch_section'] ?? ''),
            $controlNo,
        ]);
    }
}

if (!function_exists('ada_control_fallback_key')) {
    function ada_control_fallback_key($row) {
        $controlNo = ada_upper($row['control_no'] ?? '');
        if ($controlNo === '') return '';
        return intval($row['report_year'] ?? 0) . '|' . $controlNo;
    }
}

if (!function_exists('ada_is_active_charge')) {
    function ada_is_active_charge($row) {
        $status = ada_upper($row['status'] ?? '');
        $amount = (float)($row['charge_amount'] ?? 0);

        /*
         * PATCH V2 345: Dashboard totals are NET charge totals for every Audit
         * category. Positive POSTED/CLOSED rows add to the total and negative
         * POSTED/CLOSED Excel adjustments subtract from it. System-cancelled or
         * manually reversed rows remain excluded exactly as before.
         *
         * Employee Charges is still a separate KPI/stream under V343; this helper
         * only defines whether a row contributes to whichever stream it belongs to.
         */
        return $amount != 0.0 && !in_array($status, ['CANCELLED', 'REVERSED'], true);
    }
}

if (!function_exists('ada_source_group_index')) {
    function ada_source_group_index($rows) {
        $strong = [];
        $fallbackCandidates = [];
        $meta = [];
        $metaFields = [
            'report_year','report_month','report_quarter','business_group','area_ho',
            'branch_section','company','category','detail_category','negative_category','positive_category','charge_amount'
        ];

        foreach (ada_unique_rows_by_id($rows) as $row) {
            if (ada_upper($row['category'] ?? '') === 'EMPLOYEE') continue;
            $strongKey = ada_control_group_key($row);
            if ($strongKey === '') continue;

            $strong[$strongKey] = true;
            $fallbackKey = ada_control_fallback_key($row);
            if ($fallbackKey !== '') $fallbackCandidates[$fallbackKey][$strongKey] = true;

            if (!isset($meta[$strongKey])) $meta[$strongKey] = [];
            foreach ($metaFields as $field) {
                $value = $row[$field] ?? '';
                if (in_array($field, ['report_year','report_month','report_quarter'], true)) {
                    $value = intval($value);
                    if ($value <= 0) continue;
                    $key = (string)$value;
                } elseif ($field === 'charge_amount') {
                    $value = round((float)$value, 2);
                    $key = number_format($value, 2, '.', '');
                } else {
                    $value = trim((string)$value);
                    if ($value === '') continue;
                    $key = ada_upper($value);
                }
                $meta[$strongKey][$field][$key] = $value;
            }
        }

        $fallbackUnique = [];
        foreach ($fallbackCandidates as $fallbackKey => $groups) {
            $keys = array_keys($groups);
            if (count($keys) === 1) $fallbackUnique[$fallbackKey] = $keys[0];
        }

        foreach ($meta as $strongKey => &$fields) {
            foreach ($fields as $field => &$values) $values = array_values($values);
            unset($values);
        }
        unset($fields);

        return [
            'strong' => $strong,
            'fallback_unique' => $fallbackUnique,
            'meta' => $meta,
        ];
    }
}

if (!function_exists('ada_resolve_source_group_key')) {
    function ada_resolve_source_group_key($row, $sourceIndex) {
        $strongKey = ada_control_group_key($row);
        if ($strongKey !== '' && isset($sourceIndex['strong'][$strongKey])) return $strongKey;
        $fallbackKey = ada_control_fallback_key($row);
        if ($fallbackKey !== '' && isset($sourceIndex['fallback_unique'][$fallbackKey])) {
            $candidate = (string)$sourceIndex['fallback_unique'][$fallbackKey];
            $meta = $sourceIndex['meta'][$candidate] ?? [];

            // A branch spelling/alias mismatch may exist between source and
            // Employee sheets. Use Year + unique Control No. only when another
            // business value corroborates the relationship. This prevents an
            // unrelated reused control from being treated as a verified source relationship.
            $rowCompany = ada_upper($row['company'] ?? '');
            $sourceCompanies = array_map('ada_upper', (array)($meta['company'] ?? []));
            if ($rowCompany !== '' && in_array($rowCompany, $sourceCompanies, true)) return $candidate;

            $rowAmount = round((float)($row['charge_amount'] ?? 0), 2);
            $sourceAmounts = array_map(function($value){ return round((float)$value, 2); }, (array)($meta['charge_amount'] ?? []));
            if ($rowAmount > 0 && in_array($rowAmount, $sourceAmounts, true)) return $candidate;
            if ($rowAmount > 0 && $sourceAmounts && abs(array_sum($sourceAmounts) - $rowAmount) < 0.009) return $candidate;
        }
        return '';
    }
}

if (!function_exists('ada_prepare_dataset')) {
    function ada_prepare_dataset($rows, $sourceIndex = null) {
        $rows = ada_unique_rows_by_id($rows);
        if (!is_array($sourceIndex) || !isset($sourceIndex['strong'])) $sourceIndex = ada_source_group_index($rows);

        $financialRows = [];
        $employeeRows = [];
        $preparedRows = [];

        foreach ($rows as $row) {
            $category = ada_upper($row['category'] ?? '');

            if ($category === 'EMPLOYEE') {
                // A linked source transaction is useful for fallback dimensions
                // only. The Employee row remains its own financial/category row.
                $sourceKey = ada_resolve_source_group_key($row, $sourceIndex);
                $row['_source_group_key'] = $sourceKey;
                $row['_source_meta'] = $sourceKey !== '' ? ($sourceIndex['meta'][$sourceKey] ?? []) : [];
                $row['_financial_counted'] = true;
                $row['_financial_reason'] = $sourceKey !== ''
                    ? 'EMPLOYEE_CHARGE_WITH_LINKED_SOURCE'
                    : 'EMPLOYEE_CHARGE';
                $employeeRows[] = $row;
            } else {
                $sourceKey = ada_control_group_key($row);
                $row['_source_group_key'] = $sourceKey;
                $row['_source_meta'] = $sourceKey !== '' ? ($sourceIndex['meta'][$sourceKey] ?? []) : [];
                $row['_financial_counted'] = true;
                $row['_financial_reason'] = 'CATEGORY_CHARGE';
            }

            $financialRows[] = $row;
            $preparedRows[] = $row;
        }

        return [
            'rows' => $preparedRows,
            'financial_rows' => $financialRows,
            'employee_rows' => $employeeRows,
            // Compatibility key retained for callers from older patches.
            'suppressed_employee_rows' => [],
            'source_index' => $sourceIndex,
        ];
    }
}

if (!function_exists('ada_kpi')) {
    function ada_kpi($financialRows) {
        $result = [
            'records' => 0,
            'total_charges' => 0.0,
            'cancelled_records' => 0,
            'reversed_records' => 0,
        ];
        foreach ((array)$financialRows as $row) {
            $result['records']++;
            $status = ada_upper($row['status'] ?? '');
            if ($status === 'CANCELLED') $result['cancelled_records']++;
            if ($status === 'REVERSED') $result['reversed_records']++;
            if (ada_is_active_charge($row)) $result['total_charges'] += (float)$row['charge_amount'];
        }
        return $result;
    }
}

if (!function_exists('ada_employee_card_total')) {
    function ada_employee_card_total($employeeRows) {
        $result = ['category' => 'EMPLOYEE', 'records' => 0, 'total' => 0.0];
        foreach ((array)$employeeRows as $row) {
            $result['records']++;
            if (ada_is_active_charge($row)) $result['total'] += (float)$row['charge_amount'];
        }
        return $result;
    }
}

if (!function_exists('ada_group_totals')) {
    function ada_group_totals($rows, $field, $emptyLabel = '', $limit = 0) {
        $groups = [];
        foreach ((array)$rows as $row) {
            $key = trim((string)($row[$field] ?? ''));
            if ($key === '' && $emptyLabel === '') continue;
            if ($key === '') $key = $emptyLabel;
            if (!isset($groups[$key])) $groups[$key] = ['records' => 0, 'total' => 0.0];
            $groups[$key]['records']++;
            if (ada_is_active_charge($row)) $groups[$key]['total'] += (float)$row['charge_amount'];
        }
        $result = [];
        foreach ($groups as $key => $values) {
            $row = [$field => $key, 'records' => $values['records'], 'total' => $values['total']];
            $result[] = $row;
        }
        usort($result, function($a, $b) {
            if ((float)$a['total'] === (float)$b['total']) return ((int)$b['records']) <=> ((int)$a['records']);
            return ((float)$b['total'] <=> (float)$a['total']);
        });
        if ($limit > 0) $result = array_slice($result, 0, $limit);
        return $result;
    }
}

if (!function_exists('ada_category_totals')) {
    function ada_category_totals($financialRows) {
        $rows = ada_group_totals($financialRows, 'category');
        foreach ($rows as &$row) $row['category'] = ada_upper($row['category'] ?? '');
        unset($row);
        return $rows;
    }
}

if (!function_exists('ada_quarter_totals')) {
    function ada_quarter_totals($financialRows) {
        $data = [];
        for ($q = 1; $q <= 4; $q++) $data[$q] = ['quarter_no' => $q, 'records' => 0, 'total' => 0.0];
        foreach ((array)$financialRows as $row) {
            $q = intval($row['report_quarter'] ?? 0);
            if ($q < 1 || $q > 4) continue;
            $data[$q]['records']++;
            if (ada_is_active_charge($row)) $data[$q]['total'] += (float)$row['charge_amount'];
        }
        return $data;
    }
}

if (!function_exists('ada_month_totals')) {
    function ada_month_totals($financialRows) {
        $data = [];
        for ($m = 1; $m <= 12; $m++) $data[$m] = ['month_no' => $m, 'records' => 0, 'total' => 0.0];
        foreach ((array)$financialRows as $row) {
            $m = intval($row['report_month'] ?? 0);
            if ($m < 1 || $m > 12) continue;
            $data[$m]['records']++;
            if (ada_is_active_charge($row)) $data[$m]['total'] += (float)$row['charge_amount'];
        }
        return $data;
    }
}

if (!function_exists('ada_employee_status_totals')) {
    function ada_employee_status_totals($employeeRows) {
        $groups = [];
        foreach ((array)$employeeRows as $row) {
            $key = trim((string)($row['employee_status'] ?? ''));
            if ($key === '') $key = 'UNSPECIFIED';
            if (!isset($groups[$key])) $groups[$key] = ['employee_status' => $key, 'records' => 0, 'total' => 0.0];
            $groups[$key]['records']++;
            if (ada_is_active_charge($row)) $groups[$key]['total'] += (float)$row['charge_amount'];
        }
        $result = array_values($groups);
        usort($result, function($a, $b) { return ((int)$b['records']) <=> ((int)$a['records']); });
        return $result;
    }
}

if (!function_exists('ada_employee_summary')) {
    function ada_employee_summary($employeeRows) {
        $map = [];
        foreach ((array)$employeeRows as $row) {
            $employeeName = trim((string)($row['employee_name'] ?? ''));
            if ($employeeName === '') continue;
            $employeeCode = trim((string)($row['employee_code'] ?? ''));
            $key = $employeeCode . '|' . $employeeName;
            if (!isset($map[$key])) {
                $map[$key] = [
                    'employee_code' => $employeeCode,
                    'employee_name' => $employeeName,
                    'records' => 0,
                    'total' => 0.0,
                    'breakdown' => [],
                ];
            }
            $map[$key]['records']++;
            if (ada_is_active_charge($row)) $map[$key]['total'] += (float)$row['charge_amount'];

            // Employee Charges is a monitoring/allocation layer. Use the stored
            // detail category when available; otherwise keep the familiar label.
            $breakdown = ada_upper($row['detail_category'] ?? '');
            if ($breakdown === '') $breakdown = 'EMPLOYEE';
            if (!isset($map[$key]['breakdown'][$breakdown])) $map[$key]['breakdown'][$breakdown] = 0.0;
            if (ada_is_active_charge($row)) $map[$key]['breakdown'][$breakdown] += (float)$row['charge_amount'];
        }
        $result = array_values($map);
        usort($result, function($a, $b) { return ((float)$b['total'] <=> (float)$a['total']); });
        return array_slice($result, 0, 12);
    }
}

if (!function_exists('ada_matrix_rows')) {
    function ada_matrix_rows($financialRows, $limit = 15) {
        $map = [];
        foreach ((array)$financialRows as $row) {
            $branch = trim((string)($row['branch_section'] ?? ''));
            if ($branch === '') continue;
            if (!isset($map[$branch])) $map[$branch] = ['branch_section' => $branch, 'q1' => 0.0, 'q2' => 0.0, 'q3' => 0.0, 'q4' => 0.0, 'total' => 0.0];
            if (!ada_is_active_charge($row)) continue;
            $amount = (float)$row['charge_amount'];
            $q = intval($row['report_quarter'] ?? 0);
            if ($q >= 1 && $q <= 4) $map[$branch]['q' . $q] += $amount;
            $map[$branch]['total'] += $amount;
        }
        $result = array_values($map);
        usort($result, function($a, $b) { return ((float)$b['total'] <=> (float)$a['total']); });
        if ($limit > 0) $result = array_slice($result, 0, $limit);
        return $result;
    }
}

if (!function_exists('ada_filter_rows_by_value')) {
    function ada_filter_rows_by_value($rows, $field, $value) {
        $wanted = ada_upper($value);
        return array_values(array_filter((array)$rows, function($row) use ($field, $wanted) {
            return ada_upper($row[$field] ?? '') === $wanted;
        }));
    }
}
