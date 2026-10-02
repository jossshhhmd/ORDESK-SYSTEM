<?php
/* V2.462: Metadata/cache inspection and explicit EXPLAIN of fixed SELECT templates. */

function arm_diag_labels()
{
    return ['records'=>'Records first page', 'monthly'=>'Shared monthly totals',
        'record_types'=>'Records by Type', 'locations'=>'Locations', 'companies'=>'Companies',
        'reasons'=>'Reasons', 'adjustment_types'=>'Adjustment types', 'warehouses'=>'Warehouses',
        'sources'=>'Sources', 'monitor_stats'=>'Monitoring current month', 'monitor_recent'=>'Monitoring recent entries'];
}

function arm_diag_year($value)
{
    if (!is_string($value) || !preg_match('/^(?:20[0-9]{2}|2100)$/D', $value)) {
        throw new InvalidArgumentException('Choose a reporting year from 2000 to 2100.');
    }
    return intval($value);
}

function arm_diag_queries($year, $dbYear, $dbMonth, $movement)
{
    if (!in_array($movement, ['qty','amount'], true)) throw new InvalidArgumentException('Choose Quantity or Amount.');
    $year = arm_diag_year((string) $year);
    $where = "1=1 AND r.report_year={$year} AND r.record_status='POSTED' AND " . arm_perf_visibility_sql();
    $queries = [
        'records'=>"SELECT " . arm_perf_list_fields() . " FROM audit_adjustment_records r WHERE {$where} ORDER BY r.adjustment_posted_date DESC,r.id DESC LIMIT 16",
        'monthly'=>arm_perf_monthly_sql($where), 'record_types'=>arm_perf_type_sql($where),
    ];
    $column = $movement === 'qty' ? 'r.item_qty' : 'r.total_amount';
    $names = ['allLocations'=>'locations','companyTotals'=>'companies','allReasons'=>'reasons',
        'allTypes'=>'adjustment_types','warehouseTotals'=>'warehouses','sourceTotals'=>'sources'];
    foreach (['location_company','analysis','management'] as $workspace) {
        foreach (arm_dashboard_breakdown_sql($workspace, $where, $column) as $name=>$sql) $queries[$names[$name]] = $sql;
    }
    $queries['monitor_stats'] = arm_monitoring_stats_sql($dbYear, $dbMonth);
    $queries['monitor_recent'] = arm_monitoring_recent_sql();
    return $queries;
}

function arm_diag_read($conn, $sql, $label, &$timings, $maxRows = 256)
{
    $started = microtime(true);
    $result = null;
    try {
        $result = mysqli_query($conn, $sql);
        if (!$result) throw new RuntimeException($label . ' unavailable.');
        $rows = [];
        while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) {
            if (count($rows) >= $maxRows) throw new RuntimeException($label . ' exceeded its diagnostic result limit.');
            $rows[] = $row;
        }
        if ($row === false) throw new RuntimeException($label . ' could not be read completely.');
        return $rows;
    } catch (Throwable $e) {
        // Diagnostics must not expose driver exceptions, SQL values or connection details.
        throw new RuntimeException($label . ' unavailable.');
    } finally {
        if ($result) mysqli_free_result($result);
        $timings[] = ['check'=>$label, 'ms'=>round((microtime(true)-$started)*1000, 2)];
    }
}

function arm_diag_collect($conn, $requestedYear = null, $planKey = null, $movement = 'qty')
{
    $year = $requestedYear === null ? null : arm_diag_year($requestedYear);
    $labels = arm_diag_labels();
    if ($planKey !== null && (!is_string($planKey) || !isset($labels[$planKey]))) {
        throw new InvalidArgumentException('Choose one of the listed query plans.');
    }
    if (!in_array($movement, ['qty','amount'], true)) throw new InvalidArgumentException('Choose Quantity or Amount.');
    $timings = [];
    $issues = [];
    $clock = arm_diag_read($conn,
        'SELECT VERSION() AS db_version,CURDATE() AS db_date,YEAR(CURDATE()) AS report_year,MONTH(CURDATE()) AS report_month',
        'Database version and calendar', $timings, 1)[0] ?? [];
    $dbYear = intval($clock['report_year'] ?? 0);
    $dbMonth = intval($clock['report_month'] ?? 0);
    if ($dbYear < 2000 || $dbYear > 2100 || $dbMonth < 1 || $dbMonth > 12) throw new RuntimeException('Database calendar unavailable.');
    if ($year === null) $year = $dbYear;
    $queries = arm_diag_queries($year, $dbYear, $dbMonth, 'qty');
    $amountQueries = arm_diag_queries($year, $dbYear, $dbMonth, 'amount');
    $revision = null;
    $cacheSummary = null;
    $coverage = [];
    try {
        $state = arm_diag_read($conn, 'SELECT revision FROM audit_adjustment_perf_state WHERE id=1', 'Summary revision', $timings, 1);
        if (!$state || !isset($state[0]['revision']) || !ctype_digit((string)$state[0]['revision'])) throw new RuntimeException('Summary revision unavailable.');
        $revision = (string)$state[0]['revision'];
        $revisionSql = arm_q($conn, $revision);
        $cacheSummary = arm_diag_read($conn,
            "SELECT COUNT(*) AS entries,COALESCE(SUM(OCTET_LENGTH(payload_json)),0) AS payload_bytes,
             COALESCE(SUM(revision={$revisionSql} AND expires_at>NOW()),0) AS current_entries FROM audit_adjustment_perf_cache",
            'Saved summary storage', $timings, 1)[0] ?? null;
        $keys = [];
        foreach ($queries as $name=>$sql) {
            if ($name === 'records') continue;
            $keys[] = hash('sha256', 'V2.457|' . $sql);
            $keys[] = hash('sha256', 'V2.457|' . $amountQueries[$name]);
        }
        $quoted = array_map(function($key)use($conn){return arm_q($conn,$key);},array_values(array_unique($keys)));
        $saved = arm_diag_read($conn,
            "SELECT cache_key,revision,created_at,expires_at,OCTET_LENGTH(payload_json) AS payload_bytes,
             (expires_at>NOW()) AS unexpired FROM audit_adjustment_perf_cache WHERE cache_key IN (" . implode(',', $quoted) . ') LIMIT 32',
            'Common saved summary metadata', $timings, 32);
        $byKey = [];
        foreach ($saved as $row) $byKey[$row['cache_key']] = $row;
        foreach ($queries as $name=>$sql) {
            if ($name === 'records') continue;
            $variants = [];
            foreach (['qty'=>$sql,'amount'=>$amountQueries[$name]] as $mode=>$candidate) {
                $key = hash('sha256','V2.457|' . $candidate);
                if (isset($variants[$key])) continue;
                $row = $byKey[$key] ?? null;
                $status = !$row ? 'Not saved' : ((string)$row['revision'] !== $revision ? 'Older revision'
                    : (intval($row['unexpired']) !== 1 ? 'Expired' : 'Current'));
                $variants[$key] = ['mode'=>$sql === $amountQueries[$name] ? 'Shared' : ($mode==='qty'?'Quantity':'Amount'),
                    'status'=>$status,'expires_at'=>$row['expires_at']??null,'bytes'=>$row['payload_bytes']??null];
            }
            $coverage[$name] = array_values($variants);
        }
        if (!$cacheSummary) throw new RuntimeException('Saved summary storage unavailable.');
    } catch (Throwable $e) {
        $cacheSummary = null;
        $coverage = [];
        $issues[] = 'Saved summary inspection unavailable. Check setup/storage permissions; no storage was initialized here.';
    }
    $indexes = null;
    try {
        $rows = arm_diag_read($conn, 'SHOW INDEX FROM audit_adjustment_records', 'Record index definitions', $timings);
        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row['Key_name']][intval($row['Seq_in_index'])] = $row['Column_name'] . ($row['Sub_part']!==null?' (prefix)':'');
        }
        foreach ($indexes as &$columns) {ksort($columns);$columns=array_values($columns);} unset($columns);
    } catch (Throwable $e) {$issues[]='Record index inspection unavailable.';}
    $pending = null;
    try {
        $pending = arm_diag_read($conn, 'SELECT b.id,b.status FROM audit_adjustment_import_batches b WHERE '
            . arm_perf_inventory_batch_sql('b') . " AND b.status='COMMITTING' ORDER BY b.id DESC LIMIT 6",
            'Active Inventory publication', $timings, 6);
    } catch (Throwable $e) {$issues[]='Active Inventory import status unavailable.';}
    $plan = null;
    if ($planKey !== null) {
        try {
            $selected = $movement === 'qty' ? $queries : $amountQueries;
            $plan = arm_diag_read($conn, 'EXPLAIN ' . $selected[$planKey], 'Selected query plan', $timings, 64);
            if (!$plan) throw new RuntimeException('Selected query plan unavailable.');
        } catch (Throwable $e) {$plan=null;$issues[]='Selected query plan unavailable; inspect database support/permissions.';}
    }
    if ($revision !== null) {
        try {
            $after = arm_diag_read($conn, 'SELECT revision FROM audit_adjustment_perf_state WHERE id=1', 'Final summary revision', $timings, 1)[0]??[];
            if ((string)($after['revision']??'') !== $revision) $issues[]='Summary revision changed during this check. Reload after writes finish.';
        } catch (Throwable $e) {$issues[]='Final summary revision could not be checked.';}
    }
    return compact('year','clock','revision','cacheSummary','coverage','indexes','pending','plan','planKey','movement','timings','issues');
}
