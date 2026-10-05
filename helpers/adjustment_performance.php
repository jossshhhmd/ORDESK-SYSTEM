<?php
/* V2.457: Completed Inventory batch visibility; retains bounded summaries and seek pagination. */

function arm_perf_ready($conn)
{
    static $ready = [];
    $key = spl_object_id($conn);
    if (array_key_exists($key, $ready)) {
        return $ready[$key];
    }
    $ready[$key] = false;
    // Only tiny support tables are initialized here. Record indexes are explicit maintenance.
    $sqls = [
        "CREATE TABLE IF NOT EXISTS audit_adjustment_perf_state (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            revision BIGINT UNSIGNED NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS audit_adjustment_perf_cache (
            cache_key CHAR(64) NOT NULL PRIMARY KEY,
            revision BIGINT UNSIGNED NOT NULL,
            payload_json MEDIUMTEXT NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_arm_perf_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "INSERT IGNORE INTO audit_adjustment_perf_state (id,revision) VALUES (1,1)",
    ];
    try {
        // Installed tables need no CREATE privileges or repeated DDL on normal requests.
        $state = mysqli_query($conn, 'SELECT revision FROM audit_adjustment_perf_state WHERE id=1');
        $cache = mysqli_query($conn, 'SELECT cache_key FROM audit_adjustment_perf_cache LIMIT 0');
        $installed = $state && $cache && mysqli_num_rows($state) === 1;
        if ($state) mysqli_free_result($state);
        if ($cache) mysqli_free_result($cache);
        if (!$installed) {
            foreach ($sqls as $sql) {
                if (!mysqli_query($conn, $sql)) {
                    error_log('Adjustment summary storage unavailable; using live queries.');
                    return false;
                }
            }
        }
        $ready[$key] = true;
    } catch (Throwable $e) {
        error_log('Adjustment summary storage unavailable; using live queries.');
    }
    return $ready[$key];
}

function arm_perf_revision($conn)
{
    $result = mysqli_query($conn, 'SELECT revision FROM audit_adjustment_perf_state WHERE id=1');
    if (!$result) return null;
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    return $row ? (string) $row['revision'] : null;
}

function arm_perf_invalidate($conn)
{
    if (!arm_perf_ready($conn)) return;
    try {
        if (!mysqli_query($conn, 'UPDATE audit_adjustment_perf_state SET revision=revision+1 WHERE id=1')) {
            // Expire everything as a fallback if the version update is unavailable.
            mysqli_query($conn, 'DELETE FROM audit_adjustment_perf_cache');
            error_log('Adjustment summary revision update failed.');
        }
    } catch (Throwable $e) {
        error_log('Adjustment summary invalidation failed.');
    }
}

function arm_perf_finish_write($conn)
{
    if (!empty($GLOBALS['arm_perf_mutation_active'])) {
        arm_perf_invalidate($conn);
        $GLOBALS['arm_perf_mutation_active'] = false;
    }
}

function arm_perf_rows($conn, $sql, $cacheable = true)
{
    if (!$cacheable || !arm_perf_ready($conn)) return arm_rows($conn, $sql);
    $key = hash('sha256', 'V2.457|' . $sql);
    $keySql = arm_q($conn, $key);
    $revision = null;
    try {
        $revision = arm_perf_revision($conn);
        $hit = mysqli_query($conn,
            "SELECT c.payload_json FROM audit_adjustment_perf_cache c
             JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=c.revision
             WHERE c.cache_key={$keySql} AND c.expires_at>NOW() LIMIT 1");
        if ($hit) {
            $cached = mysqli_fetch_assoc($hit);
            mysqli_free_result($hit);
            if ($cached) {
                $rows = json_decode($cached['payload_json'], true);
                if (is_array($rows)) return $rows;
            }
        }
    } catch (Throwable $e) {
        return arm_rows($conn, $sql);
    }

    // Serialize cache misses per database. Hits remain lock-free. Contention falls back
    // to the existing live read after a bounded wait; it never displays invented zeroes.
    $databaseResult = mysqli_query($conn, 'SELECT DATABASE() db');
    $databaseRow = $databaseResult ? mysqli_fetch_assoc($databaseResult) : [];
    if ($databaseResult) mysqli_free_result($databaseResult);
    $lockName = 'arm_perf_' . sha1((string) ($databaseRow['db'] ?? 'default'));
    $lockSql = arm_q($conn, $lockName);
    $lockResult = mysqli_query($conn, "SELECT GET_LOCK({$lockSql},5) acquired");
    $lockRow = $lockResult ? mysqli_fetch_assoc($lockResult) : [];
    if ($lockResult) mysqli_free_result($lockResult);
    if (intval($lockRow['acquired'] ?? 0) !== 1) return arm_rows($conn, $sql);
    try {
        // Another request may have published this summary while this connection waited.
        $revision = arm_perf_revision($conn);
        $hit = mysqli_query($conn,
            "SELECT c.payload_json FROM audit_adjustment_perf_cache c
             JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=c.revision
             WHERE c.cache_key={$keySql} AND c.expires_at>NOW() LIMIT 1");
        if ($hit) {
            $cached = mysqli_fetch_assoc($hit);
            mysqli_free_result($hit);
            $decoded = $cached ? json_decode($cached['payload_json'], true) : null;
            if (is_array($decoded)) return $decoded;
        }

    // Do not turn a failed aggregate query into a cached empty/zero result.
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        error_log('Adjustment summary SELECT failed: ' . mysqli_error($conn));
        return [];
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    mysqli_free_result($result);
    $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($revision === null || $json === false || strlen($json) > 1048576 || count($rows) > 1000) {
        return $rows;
    }
    try {
        // Bound storage to 128 small summaries, and discard obsolete generations on misses.
        mysqli_query($conn, "DELETE FROM audit_adjustment_perf_cache
            WHERE expires_at<=NOW() OR revision<>" . arm_q($conn, $revision));
        $countResult = mysqli_query($conn, 'SELECT COUNT(*) n FROM audit_adjustment_perf_cache');
        if ($countResult) {
            $count = mysqli_fetch_assoc($countResult);
            mysqli_free_result($countResult);
            if (intval($count['n'] ?? 0) >= 128) {
                mysqli_query($conn, 'DELETE FROM audit_adjustment_perf_cache ORDER BY created_at ASC LIMIT 1');
            }
        }
        // An overlapping write changes the revision; its older query is never published as new.
        $jsonSql = arm_q($conn, $json);
        $revisionSql = arm_q($conn, $revision);
        mysqli_query($conn,
            "INSERT INTO audit_adjustment_perf_cache
                (cache_key,revision,payload_json,expires_at,created_at)
             SELECT {$keySql},s.revision,{$jsonSql},DATE_ADD(NOW(),INTERVAL 1 HOUR),NOW()
             FROM audit_adjustment_perf_state s WHERE s.id=1 AND s.revision={$revisionSql}
             ON DUPLICATE KEY UPDATE revision=VALUES(revision),payload_json=VALUES(payload_json),
                 expires_at=VALUES(expires_at),created_at=VALUES(created_at)");
    } catch (Throwable $e) {
        error_log('Adjustment summary write unavailable; returning live result.');
    }
    return $rows;
    } finally {
        mysqli_query($conn, "SELECT RELEASE_LOCK({$lockSql})");
    }
}

function arm_perf_monthly_sql($where)
{
    return "SELECT report_month,
        COUNT(*) AS records,
        SUM(total_amount IS NOT NULL) AS numeric_amount_rows,
        SUM(item_qty IS NOT NULL) AS numeric_qty_rows,
        COALESCE(SUM(CASE WHEN total_amount>=0 THEN total_amount ELSE 0 END),0) AS amount_positive,
        COALESCE(SUM(CASE WHEN total_amount<0 THEN total_amount ELSE 0 END),0) AS amount_negative,
        COALESCE(SUM(total_amount),0) AS amount_net,
        COALESCE(SUM(CASE WHEN item_qty>=0 THEN item_qty ELSE 0 END),0) AS qty_positive,
        COALESCE(SUM(CASE WHEN item_qty<0 THEN item_qty ELSE 0 END),0) AS qty_negative,
        COALESCE(SUM(item_qty),0) AS qty_net,
        COALESCE(SUM(sku_count),0) AS sku_total,
        COALESCE(SUM(item_qty),0) AS qty_total,
        SUM(data_quality_status<>'VALID') AS warnings,
        SUM(data_quality_status='ERROR') AS errors
        FROM audit_adjustment_records r WHERE {$where}
        GROUP BY report_month ORDER BY report_month";
}

function arm_perf_type_sql($where)
{
    return "SELECT COALESCE(NULLIF(TRIM(source_record_type),''),'SYSTEM / LEGACY ENTRY') AS label,
        COUNT(*) AS records, COALESCE(SUM(sku_count),0) AS sku_total,
        COALESCE(SUM(item_qty),0) AS qty_total,
        SUM(item_qty IS NULL) AS blank_qty_rows
        FROM audit_adjustment_records r WHERE {$where}
        GROUP BY COALESCE(NULLIF(TRIM(source_record_type),''),'SYSTEM / LEGACY ENTRY') ORDER BY label";
}

function arm_perf_search_mode($value)
{
    return $value === 'text' ? 'text' : 'code';
}

function arm_perf_search_sql($conn, $query, $mode = 'code')
{
    // Escape LIKE metacharacters separately from SQL quoting. ! is the explicit LIKE escape.
    $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $query);
    $pattern = $mode === 'text' ? '%' . $literal . '%' : $literal . '%';
    $quoted = arm_q($conn, $pattern);
    $columns = ['record_no', 'ref_no', 'ref_code', 'source_no', 'document_number', 'item_code'];
    if ($mode === 'text') {
        $columns = array_merge($columns, ['transacting_location', 'warehouse', 'adjustment_reason',
            'adjustment_type', 'source_record_type', 'category_1', 'memo']);
    }
    return '(' . implode(' OR ', array_map(function ($column) use ($quoted) {
        return "r.{$column} LIKE {$quoted} ESCAPE '!'";
    }, $columns)) . ')';
}

function arm_perf_list_fields()
{
    return 'r.id,r.record_no,r.report_year,r.report_month,r.adjustment_posted_date,
        r.source_no,r.ref_no,r.ref_code,r.source_record_type,r.document_number,
        r.company,r.company_raw,r.transacting_location,r.item_code,r.category_1,
        r.adjustment_reason,r.item_qty,r.total_amount,r.record_status,r.data_quality_status';
}

function arm_perf_cursor_encode($row, $scope)
{
    $payload = ['d' => $row['adjustment_posted_date'] ?? null,
        'i' => (string) $row['id'], 's' => $scope];
    return rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
}

function arm_perf_cursor_decode($token, $scope)
{
    if (!is_string($token) || $token === '' || strlen($token) > 512
        || !preg_match('/^[A-Za-z0-9_-]+$/D', $token)) return null;
    $json = base64_decode(strtr($token, '-_', '+/'), true);
    $row = $json === false ? null : json_decode($json, true);
    if (!is_array($row) || !isset($row['i'], $row['s']) || !array_key_exists('d', $row)
        || !is_string($row['s']) || !hash_equals($scope, $row['s'])
        || !is_string($row['i']) || !preg_match('/^[1-9][0-9]{0,18}$/D', $row['i'])) return null;
    if (strlen($row['i']) > strlen((string) PHP_INT_MAX)
        || (strlen($row['i']) === strlen((string) PHP_INT_MAX)
            && strcmp($row['i'], (string) PHP_INT_MAX) > 0)) return null;
    if ($row['d'] !== null) {
        if (!is_string($row['d']) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $row['d'], $parts)
            || !checkdate(intval($parts[2]), intval($parts[3]), intval($parts[1]))) return null;
    }
    return ['d' => $row['d'], 'i' => intval($row['i'])];
}

function arm_perf_cursor_sql($conn, $cursor, $previous)
{
    $id = intval($cursor['i']);
    $op = $previous ? '>' : '<';
    if ($cursor['d'] === null) {
        $sameNull = "(r.adjustment_posted_date IS NULL AND r.id {$op} {$id})";
        return $previous ? "(r.adjustment_posted_date IS NOT NULL OR {$sameNull})" : $sameNull;
    }
    $date = arm_q($conn, $cursor['d']);
    $condition = "(r.adjustment_posted_date {$op} {$date}
        OR (r.adjustment_posted_date={$date} AND r.id {$op} {$id})";
    if (!$previous) $condition .= ' OR r.adjustment_posted_date IS NULL';
    return $condition . ')';
}

function arm_perf_index_specs()
{
    return [
        'idx_arm_period' => ['report_year', 'report_month', 'record_status'],
        'idx_ail_posted' => ['adjustment_posted_date', 'id'],
        'idx_ail_document' => ['document_number'],
        'idx_ail_item' => ['item_code'],
        'idx_arm_perf_ref_code' => ['ref_code'],
        'idx_arm_perf_source_no' => ['source_no'],
        'idx_arm_perf_year_posted' => ['report_year', 'adjustment_posted_date', 'id'],
        'idx_arm_perf_type_posted' => ['source_record_type', 'adjustment_posted_date', 'id'],
    ];
}

function arm_perf_existing_indexes($conn)
{
    $result = mysqli_query($conn, 'SHOW INDEX FROM audit_adjustment_records');
    if (!$result) throw new RuntimeException('Unable to inspect Adjustment record indexes.');
    $indexes = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $indexes[$row['Key_name']][intval($row['Seq_in_index'])] = $row['Column_name']
            . ($row['Sub_part'] !== null ? ' (prefix)' : '');
    }
    mysqli_free_result($result);
    foreach ($indexes as &$columns) {
        ksort($columns);
        $columns = array_values($columns);
    }
    unset($columns);
    return $indexes;
}

function arm_perf_has_index($existing, $wanted)
{
    foreach ($existing as $columns) {
        if (array_slice($columns, 0, count($wanted)) === $wanted) return true;
    }
    return false;
}

// Every report statement checks publication inside SQL, rather than taking a
// potentially stale list of blocked batch IDs before the statement starts.
function arm_perf_inventory_batch_sql($alias)
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias)) {
        throw new InvalidArgumentException('Invalid batch query alias.');
    }
    return "UPPER(TRIM(COALESCE({$alias}.selected_sheet,''))) LIKE 'INVENTORY LEDGER:%'";
}

function arm_perf_visibility_sql($alias = 'r')
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias)) {
        throw new InvalidArgumentException('Invalid report query alias.');
    }
    $inventory = arm_perf_inventory_batch_sql('publication_batch');
    return "(COALESCE({$alias}.source_type,'')<>'EXCEL_IMPORT'
        OR {$alias}.source_batch_id IS NULL
        OR {$alias}.source_batch_id NOT IN (
            SELECT publication_batch.id FROM audit_adjustment_import_batches publication_batch
            WHERE {$inventory} AND COALESCE(publication_batch.status,'')<>'COMMITTED'
        ))";
}

function arm_perf_commit_publishes($batch)
{
    $state = json_decode((string) ($batch['committed_metrics_json'] ?? ''), true);
    // Unknown/corrupt states retain conservative invalidation behavior.
    return !is_array($state) || !isset($state['phase'])
        || !in_array($state['phase'], ['COMMIT', 'FINALIZE_METRICS'], true);
}

function arm_perf_active_inventory_batches($conn)
{
    $inventory = arm_perf_inventory_batch_sql('b');
    $result = mysqli_query($conn,
        "SELECT b.id,b.status FROM audit_adjustment_import_batches b
         WHERE {$inventory} AND b.status='COMMITTING'
         ORDER BY b.id DESC LIMIT 6");
    if (!$result) { return null; }
    try {
        $rows = [];
        while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) { $rows[] = $row; }
        return $row === false ? null : $rows;
    } finally { mysqli_free_result($result); }
}
