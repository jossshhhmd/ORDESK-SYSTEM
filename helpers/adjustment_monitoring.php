<?php
/* V2.467: Durable current-period Monitoring packs; retains narrow recent selection. */

function arm_monitoring_stats_sql($year, $month)
{
    if (!is_int($year) || $year < 1 || $year > 9999
        || !is_int($month) || $month < 1 || $month > 12) {
        throw new InvalidArgumentException('Invalid Monitoring period.');
    }
    return "SELECT
            COUNT(*) AS total,
            SUM(record_status = 'POSTED') AS posted,
            SUM(record_status = 'DRAFT') AS drafts,
            SUM(data_quality_status <> 'VALID' AND record_status <> 'VOIDED') AS review,
            SUM(
                CASE
                    WHEN record_status = 'POSTED' AND total_amount IS NOT NULL THEN 1
                    ELSE 0
                END
            ) AS amount_rows,
            SUM(
                CASE
                    WHEN record_status = 'POSTED' AND item_qty IS NOT NULL THEN 1
                    ELSE 0
                END
            ) AS qty_rows,
            COALESCE(
                SUM(CASE WHEN record_status = 'POSTED' THEN total_amount ELSE 0 END),
                0
            ) AS amount_net,
            COALESCE(
                SUM(CASE WHEN record_status = 'POSTED' THEN item_qty ELSE 0 END),
                0
            ) AS qty_net
         FROM audit_adjustment_records r
         WHERE r.report_year = {$year}
           AND r.report_month = {$month} AND " . arm_perf_visibility_sql();
}

function arm_monitoring_recent_sql()
{
    // Select only 15 visible IDs before fetching their wider display fields.
    // The explicit updated_at/id maintenance index supports this ordering.
    return "SELECT " . arm_perf_list_fields() . " FROM (
        SELECT r.id FROM audit_adjustment_records r WHERE " . arm_perf_visibility_sql()
        . " ORDER BY r.updated_at DESC,r.id DESC LIMIT 15
    ) recent_ids JOIN audit_adjustment_records r ON r.id=recent_ids.id
    ORDER BY r.updated_at DESC,r.id DESC";
}

function arm_monitoring_load($conn)
{
    $driver = new mysqli_driver();
    $previousReportMode = $driver->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        // Use the DB clock, preserving the original server timezone. Literal
        // year/month in the SQL makes the cache key change at month rollover.
        $started=microtime(true);
        $period = arm_rows($conn,
            'SELECT YEAR(CURDATE()) AS report_year,MONTH(CURDATE()) AS report_month')[0] ?? [];
        $year = intval($period['report_year'] ?? 0);
        $month = intval($period['report_month'] ?? 0);
        $timings=['calendar'=>round((microtime(true)-$started)*1000,2)];
        $started=microtime(true);
        $pack=arm_monitoring_pack_read($conn,$year,$month);
        $timings['prepared_read']=round((microtime(true)-$started)*1000,2);
        if($pack!==null){
            $timings['stats']=0;$timings['recent']=0;
            return ['stats'=>$pack['stats'],'recent'=>$pack['recent'],'year'=>$year,'month'=>$month,'timings'=>$timings,'source'=>'prepared'];
        }
        $started=microtime(true);
        $statsRows = arm_perf_rows($conn, arm_monitoring_stats_sql($year, $month));
        if (count($statsRows) !== 1 || !is_array($statsRows[0])) {
            throw new RuntimeException('Monitoring summary unavailable.');
        }
        $stats = $statsRows[0];
        foreach (['total','posted','drafts','review','amount_rows','qty_rows','amount_net','qty_net'] as $field) {
            if (!array_key_exists($field, $stats)) throw new RuntimeException('Monitoring summary incomplete.');
        }
        $timings['stats']=round((microtime(true)-$started)*1000,2);
        $started=microtime(true);
        $recent = arm_perf_rows($conn, arm_monitoring_recent_sql());
        if (count($recent) > 15) throw new RuntimeException('Monitoring recent list exceeds its limit.');
        foreach ($recent as $row) {
            if (!is_array($row) || !isset($row['id'])) throw new RuntimeException('Monitoring recent list incomplete.');
        }
        $timings['recent']=round((microtime(true)-$started)*1000,2);
        return ['stats'=>$stats, 'recent'=>$recent,'year'=>$year,'month'=>$month,'timings'=>$timings,'source'=>'standard'];
    } finally {
        mysqli_report($previousReportMode);
    }
}



function arm_monitoring_query_rows($conn,$sql,$limit)
{
    $result=mysqli_query($conn,$sql);
    if(!$result)throw new RuntimeException('Monitoring preparation query failed.');
    try{
        $rows=[];
        while(($row=mysqli_fetch_assoc($result))!==null&&$row!==false){
            if(count($rows)>=$limit)throw new RuntimeException('Monitoring preparation exceeds its row limit.');
            $rows[]=$row;
        }
        if($row===false)throw new RuntimeException('Monitoring preparation read incomplete.');
        return $rows;
    }finally{mysqli_free_result($result);}
}

function arm_monitoring_pack_validate($pack,$year,$month)
{
    if(!is_array($pack)||($pack['version']??null)!==1||($pack['year']??null)!==$year
        ||($pack['month']??null)!==$month||!isset($pack['stats'],$pack['recent'])
        ||!is_array($pack['stats'])||!is_array($pack['recent'])||count($pack['recent'])>15)
        throw new RuntimeException('Prepared Monitoring is incompatible.');
    $stats=$pack['stats'];
    foreach(['total','posted','drafts','review','amount_rows','qty_rows','amount_net','qty_net'] as $field)
        if(!array_key_exists($field,$stats))throw new RuntimeException('Prepared Monitoring totals incomplete.');
    foreach(['total','posted','drafts','review','amount_rows','qty_rows'] as $field){
        $value=$stats[$field];
        if($value===null&&$field!=='total')continue; // SUM on an empty month preserves NULL.
        if(!is_scalar($value)||!ctype_digit((string)$value)||strlen((string)$value)>12)
            throw new RuntimeException('Prepared Monitoring count invalid.');
        if($field!=='total'&&intval($value)>intval($stats['total']))throw new RuntimeException('Prepared Monitoring counts differ.');
    }
    if(intval($stats['posted'])+intval($stats['drafts'])>intval($stats['total'])
        ||intval($stats['amount_rows'])>intval($stats['posted'])||intval($stats['qty_rows'])>intval($stats['posted']))
        throw new RuntimeException('Prepared Monitoring counts differ.');
    foreach(['amount_net','qty_net'] as $field)
        if(!is_scalar($stats[$field])||!is_numeric($stats[$field])||!is_finite((float)$stats[$field]))
            throw new RuntimeException('Prepared Monitoring movement invalid.');
    $fields=['id','record_no','report_year','report_month','adjustment_posted_date','source_no','ref_no','ref_code',
        'source_record_type','document_number','company','company_raw','transacting_location','item_code','category_1',
        'adjustment_reason','item_qty','total_amount','record_status','data_quality_status'];
    $ids=[];
    foreach($pack['recent'] as $row){
        if(!is_array($row))throw new RuntimeException('Prepared recent entry invalid.');
        foreach($fields as $field){
            if(!array_key_exists($field,$row)||($row[$field]!==null&&!is_scalar($row[$field])))
                throw new RuntimeException('Prepared recent entry incomplete.');
        }
        if(!ctype_digit((string)$row['id'])||strlen((string)$row['id'])>20||(string)$row['id']==='0'
            ||isset($ids[(string)$row['id']]))throw new RuntimeException('Prepared recent ID invalid.');
        $ids[(string)$row['id']]=true;
    }
}

function arm_monitoring_pack_read($conn,$year,$month)
{
    arm_monitoring_stats_sql($year,$month); // Validate the DB calendar before building SQL.
    $result=null;
    try {
        // Read-only, no hourly expiry. Join checks the current shared revision.
        $result=mysqli_query($conn,"SELECT p.payload_json FROM audit_adjustment_monitoring_packs p
            JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=p.revision
            WHERE p.report_year={$year} AND p.report_month={$month} AND p.format_version=1
              AND OCTET_LENGTH(p.payload_json)<=1048576 LIMIT 1");
        if(!$result)return null;
        $row=mysqli_fetch_assoc($result);if(!$row)return null;
        $pack=json_decode($row['payload_json']??'',true);
        arm_monitoring_pack_validate($pack,$year,$month);return $pack;
    } catch(Throwable $e){return null;}
    finally {if($result)mysqli_free_result($result);}
}

function arm_monitoring_pack_status($conn)
{
    try {
        $row=arm_monitoring_query_rows($conn,"SELECT p.prepared_at,
            (p.revision=s.revision AND p.format_version=1 AND OCTET_LENGTH(p.payload_json)<=1048576) AS current_pack
            FROM audit_adjustment_monitoring_packs p JOIN audit_adjustment_perf_state s ON s.id=1
            WHERE p.report_year=YEAR(CURDATE()) AND p.report_month=MONTH(CURDATE()) LIMIT 1",1)[0]??null;
        return ['available'=>true,'row'=>$row];
    }catch(Throwable $e){return ['available'=>false,'row'=>null];}
}

// Explicit Admin/CLI only: calculate fresh results and publish a checked pack.
function arm_monitoring_prepare($conn)
{
    $driver=new mysqli_driver();$previousReportMode=$driver->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$lock=null;
    try {
        if(!arm_perf_ready($conn))throw new RuntimeException('Monitoring revision storage unavailable.');
        if(!mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_adjustment_monitoring_packs (
            report_year SMALLINT UNSIGNED NOT NULL,report_month TINYINT UNSIGNED NOT NULL,
            revision BIGINT UNSIGNED NOT NULL,format_version TINYINT UNSIGNED NOT NULL,
            payload_json MEDIUMTEXT NOT NULL,prepared_at DATETIME NOT NULL,
            PRIMARY KEY(report_year,report_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"))throw new RuntimeException('Prepared Monitoring storage unavailable.');
        $database=arm_rows($conn,'SELECT DATABASE() db')[0]??[];
        $lockName='arm_monitor_pack_'.sha1((string)($database['db']??'default'));
        $acquired=arm_rows($conn,'SELECT GET_LOCK('.arm_q($conn,$lockName).',0) acquired')[0]??[];
        if(intval($acquired['acquired']??0)!==1)throw new RuntimeException('Another Monitoring preparation is running. Retry after it finishes.');
        $lock=$lockName;$revision=arm_perf_revision($conn);
        if($revision===null)throw new RuntimeException('Monitoring revision unavailable.');
        $period=arm_rows($conn,'SELECT YEAR(CURDATE()) AS report_year,MONTH(CURDATE()) AS report_month')[0]??[];
        $year=intval($period['report_year']??0);$month=intval($period['report_month']??0);
        $statsRows=arm_monitoring_query_rows($conn,arm_monitoring_stats_sql($year,$month),1);
        if(count($statsRows)!==1)throw new RuntimeException('Monitoring summary unavailable.');
        $recent=arm_monitoring_query_rows($conn,arm_monitoring_recent_sql(),15);
        $pack=['version'=>1,'year'=>$year,'month'=>$month,'stats'=>$statsRows[0],'recent'=>$recent];
        arm_monitoring_pack_validate($pack,$year,$month);
        $flags=JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION;
        $json=json_encode($pack,$flags);
        if($json===false||strlen($json)>1048576)throw new RuntimeException('Prepared Monitoring exceeds its 1 MB limit.');
        $periodAfter=arm_rows($conn,'SELECT YEAR(CURDATE()) AS report_year,MONTH(CURDATE()) AS report_month')[0]??[];
        if(intval($periodAfter['report_year']??0)!==$year||intval($periodAfter['report_month']??0)!==$month
            ||arm_perf_revision($conn)!==$revision)throw new RuntimeException('Monitoring period or revision changed. Retry preparation.');
        $revisionSql=arm_q($conn,$revision);$jsonSql=arm_q($conn,$json);
        $sql="INSERT INTO audit_adjustment_monitoring_packs (report_year,report_month,revision,format_version,payload_json,prepared_at)
            SELECT {$year},{$month},s.revision,1,{$jsonSql},NOW() FROM audit_adjustment_perf_state s
            WHERE s.id=1 AND s.revision={$revisionSql}
            ON DUPLICATE KEY UPDATE revision={$revisionSql},format_version=1,payload_json={$jsonSql},prepared_at=NOW()";
        if(!mysqli_query($conn,$sql))throw new RuntimeException('Prepared Monitoring could not be saved.');
        $saved=arm_monitoring_pack_read($conn,$year,$month);
        $periodFinal=arm_rows($conn,'SELECT YEAR(CURDATE()) AS report_year,MONTH(CURDATE()) AS report_month')[0]??[];
        if(json_encode($saved,$flags)!==$json||arm_perf_revision($conn)!==$revision
            ||intval($periodFinal['report_year']??0)!==$year||intval($periodFinal['report_month']??0)!==$month)
            throw new RuntimeException('Prepared Monitoring was not verified. Reload status before retrying.');
        return ['year'=>$year,'month'=>$month,'recent'=>count($recent)];
    } finally {
        try{if($lock!==null)mysqli_query($conn,'SELECT RELEASE_LOCK('.arm_q($conn,$lock).')');}
        finally{mysqli_report($previousReportMode);}
    }
}
