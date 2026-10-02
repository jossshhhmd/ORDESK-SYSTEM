<?php
/* ORDESK V2.456: checked import checkpoints and bounded request sizes. */
function ail_runtime_chunk_rows($phase)
{
    $key = $phase === 'PREVIEW' ? 'ORDESK_INVENTORY_PREVIEW_ROWS' : 'ORDESK_INVENTORY_COMMIT_ROWS';
    $configured = getenv($key);
    $default = $phase === 'PREVIEW' ? 1000 : 750;
    $rows = $configured !== false && preg_match('/^\d+$/D', $configured)
        ? intval($configured) : $default;
    return max(250, min(1500, $rows));
}

function ail_runtime_json($value)
{
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { throw new Exception('Unable to encode Inventory progress. No new checkpoint was saved.'); }
    return $json;
}

function ail_runtime_query($conn, $sql, $message)
{
    $result = mysqli_query($conn, $sql);
    if ($result === false) { throw new Exception($message); }
    return $result;
}

function ail_runtime_begin($conn)
{
    if (!mysqli_begin_transaction($conn)) {
        throw new Exception('Unable to start the Inventory transaction. No chunk was started.');
    }
}

function ail_runtime_commit($conn)
{
    if (!mysqli_commit($conn)) {
        throw new Exception('Unable to confirm the Inventory checkpoint. Retry to read the last saved position.');
    }
}

function ail_runtime_checkpoint($conn, $batchId, $column, $state, $expectedStatus, $newStatus = null)
{
    if (!in_array($column, ['source_metrics_json', 'committed_metrics_json'], true)
        || !in_array($expectedStatus, ['PROCESSING', 'PREVIEW', 'COMMITTING'], true)
        || ($newStatus !== null && !in_array($newStatus, ['PROCESSING', 'PREVIEW', 'COMMITTING', 'FAILED'], true))) {
        throw new Exception('Invalid Inventory checkpoint configuration.');
    }
    $json = arm_q($conn, ail_runtime_json($state));
    $set = "{$column}={$json}";
    if ($newStatus !== null) { $set .= ', status=' . arm_q($conn, $newStatus); }
    if ($newStatus === 'PREVIEW') { $set .= ", preview_metrics_json={$json}"; }
    ail_runtime_query($conn,
        "UPDATE audit_adjustment_import_batches SET {$set} WHERE id=" . intval($batchId)
        . ' AND status=' . arm_q($conn, $expectedStatus),
        'Unable to save Inventory progress. Retry from the last saved position.');
    if (mysqli_affected_rows($conn) !== 1) {
        throw new Exception('Inventory batch status changed or progress did not advance. Reload the import page before retrying.');
    }
}

function ail_runtime_rows($conn, $sql)
{
    $result = ail_runtime_query($conn, $sql, 'Unable to read Inventory reconciliation totals. Records were retained. Retry Processing.');
    try {
        $rows = [];
        while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) { $rows[] = $row; }
        if ($row === false) { throw new Exception('Inventory reconciliation results could not be read. Records were retained. Retry Processing.'); }
        return $rows;
    } finally {
        mysqli_free_result($result);
    }
}

function ail_runtime_refresh_masters($conn, $batchId)
{
    $batchId = intval($batchId);
    foreach (['TRANSACTING_LOCATION' => ['transacting_location_raw', 'transacting_location'],
        'WAREHOUSE' => ['warehouse_raw', 'warehouse']] as $group => $fields) {
        [$raw, $canonical] = $fields;
        ail_runtime_query($conn,
            "INSERT INTO audit_adjustment_master_values (master_group,company,raw_value,canonical_value,source_type)
             SELECT DISTINCT '{$group}',COALESCE(company,''),COALESCE(NULLIF({$raw},''),{$canonical}),{$canonical},'RECORD'
             FROM audit_adjustment_records WHERE source_batch_id={$batchId} AND {$canonical} IS NOT NULL AND {$canonical}<>''
             ON DUPLICATE KEY UPDATE raw_value=VALUES(raw_value),is_active=1",
            'Unable to refresh Inventory master values. Retry Processing to finish this batch.');
    }
}

function ail_runtime_start_lock($conn)
{
    $database = ail_runtime_rows($conn, 'SELECT DATABASE() AS db');
    $name = 'ordesk_inv_start_' . sha1((string) ($database[0]['db'] ?? ''));
    $result = ail_runtime_query($conn, 'SELECT GET_LOCK(' . arm_q($conn, $name) . ',0) AS acquired',
        'Unable to prepare the Inventory commit lock. No commit was started.');
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    if (!isset($row['acquired']) || intval($row['acquired']) !== 1) {
        throw new Exception('Another Inventory commit is starting or the database lock is unavailable. Retry after it finishes.');
    }
    return $name;
}
