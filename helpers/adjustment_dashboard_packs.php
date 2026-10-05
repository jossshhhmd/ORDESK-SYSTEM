<?php
/* V2.470: Overview prefers the current Analysis payload for its two charts. */
/* V2.468: Overview/Trends reuse verified monthly/Type data from any current detailed pack. */
/* V2.464: explicitly prepared, revision-bound default dashboard summaries. */
class ArmDashboardPackException extends RuntimeException {}
function arm_pack_workspaces()
{
    return ['location_company','analysis','management'];
}

function arm_pack_selection($year, $workspace)
{
    if (!is_int($year) || $year < 2000 || $year > 2100 || !in_array($workspace,arm_pack_workspaces(),true)) {
        throw new InvalidArgumentException('Choose a valid year and detailed dashboard workspace.');
    }
}

function arm_pack_default_filters($filters)
{
    if (($filters['status']??'') !== 'POSTED' || ($filters['search']??'') !== ''
        || ($filters['quality']??'') !== '' || intval($filters['quarter']??0) !== 0
        || intval($filters['month']??0) !== 0) return false;
    foreach (['months','companies','locations','warehouses','reasons','types','sources','recordTypes'] as $field) {
        if (!array_key_exists($field,$filters) || $filters[$field] !== []) return false;
    }
    return true;
}

function arm_pack_record_count($rows, $required)
{
    if (!is_array($rows) || count($rows)>1000) throw new ArmDashboardPackException('Prepared summary exceeds its row limit.');
    $count=0;
    foreach ($rows as $row) {
        if (!is_array($row)) throw new ArmDashboardPackException('Prepared summary is incomplete.');
        foreach ($required as $field) if (!array_key_exists($field,$row)) throw new ArmDashboardPackException('Prepared summary is incomplete.');
        $value=$row['records'];
        if (!is_scalar($value) || !ctype_digit((string)$value) || strlen((string)$value)>12) throw new ArmDashboardPackException('Prepared record count is invalid.');
        $count+=intval($value);
        if ($count>999999999999) throw new ArmDashboardPackException('Prepared record count exceeds its limit.');
    }
    return $count;
}

function arm_pack_validate($pack, $year, $workspace)
{
    if (!is_array($pack) || ($pack['version']??null)!==1 || ($pack['year']??null)!==$year
        || ($pack['workspace']??null)!==$workspace || !isset($pack['monthly'],$pack['types'],$pack['breakdowns'])) {
        throw new ArmDashboardPackException('Prepared dashboard is incompatible.');
    }
    $monthlyFields=['report_month','records','numeric_amount_rows','numeric_qty_rows','amount_positive','amount_negative','amount_net',
        'qty_positive','qty_negative','qty_net','sku_total','qty_total','warnings','errors'];
    $records=arm_pack_record_count($pack['monthly'],$monthlyFields);
    if (arm_pack_record_count($pack['types'],['label','records','sku_total','qty_total','blank_qty_rows'])!==$records) throw new ArmDashboardPackException('Prepared monthly/Type counts differ.');
    $columns=arm_dashboard_breakdown_sql($workspace,'1=0','r.item_qty');
    if (!is_array($pack['breakdowns']) || array_keys($pack['breakdowns'])!==array_keys($columns)) throw new ArmDashboardPackException('Prepared breakdowns are incomplete.');
    foreach ($columns as $name=>$sql) {
        $required=['label','records','sku_total','total'];
        if ($name==='companyTotals') $required=array_merge($required,['positive','negative']);
        if (arm_pack_record_count($pack['breakdowns'][$name],$required)!==$records) throw new ArmDashboardPackException('Prepared breakdown counts differ.');
    }
    return $records;
}

function arm_pack_read($conn, $year, $workspace)
{
    arm_pack_selection($year,$workspace);
    $result=null;
    try {
        // No table creation or report aggregates on this read path. Unprepared uses the existing live path.
        $result=mysqli_query($conn,"SELECT p.payload_json,p.prepared_at FROM audit_adjustment_dashboard_packs p
            JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=p.revision
            WHERE p.report_year={$year} AND p.workspace=".arm_q($conn,$workspace)." AND p.format_version=1
              AND OCTET_LENGTH(p.payload_json)<=3145728 LIMIT 1");
        if (!$result) return null;
        $row=mysqli_fetch_assoc($result);
        if (!$row) return null;
        $pack=json_decode($row['payload_json'],true);
        arm_pack_validate($pack,$year,$workspace);
        return $pack;
    } catch (Throwable $e) {
        // Missing storage, stale format or corrupt payload falls back to the prior report.
        return null;
    } finally {
        if ($result) mysqli_free_result($result);
    }
}

function arm_pack_status($conn, $year)
{
    if (!is_int($year) || $year<2000 || $year>2100) throw new InvalidArgumentException('Choose a valid year.');
    $result=null;
    try {
        $result=mysqli_query($conn,"SELECT p.workspace,p.prepared_at,OCTET_LENGTH(p.payload_json) AS payload_bytes,
            (p.revision=s.revision AND p.format_version=1 AND OCTET_LENGTH(p.payload_json)<=3145728) AS current_pack
            FROM audit_adjustment_dashboard_packs p JOIN audit_adjustment_perf_state s ON s.id=1
            WHERE p.report_year={$year} LIMIT 3");
        if (!$result) return ['available'=>false,'rows'=>[]];
        $rows=[];
        while($row=mysqli_fetch_assoc($result)) $rows[]=$row;
        return ['available'=>true,'rows'=>$rows];
    } catch(Throwable $e) {return ['available'=>false,'rows'=>[]];}
    finally {if($result)mysqli_free_result($result);}
}

function arm_pack_prepare($conn, $year, $workspace)
{
    arm_pack_selection($year,$workspace);
    $driver=new mysqli_driver();$oldMode=$driver->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
    $lock=null;
    try {
        if (!arm_perf_ready($conn)) throw new ArmDashboardPackException('Summary revision storage is unavailable.');
        if (!mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_adjustment_dashboard_packs (
            report_year SMALLINT UNSIGNED NOT NULL, workspace VARCHAR(24) NOT NULL,
            revision BIGINT UNSIGNED NOT NULL,format_version TINYINT UNSIGNED NOT NULL,
            payload_json MEDIUMTEXT NOT NULL,prepared_at DATETIME NOT NULL,
            PRIMARY KEY(report_year,workspace)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) throw new ArmDashboardPackException('Prepared summary storage is unavailable.');
        $database=arm_rows($conn,'SELECT DATABASE() db')[0]??[];
        $lockName='arm_pack_'.sha1((string)($database['db']??'default'));
        $acquired=arm_rows($conn,'SELECT GET_LOCK('.arm_q($conn,$lockName).',0) acquired')[0]??[];
        if (intval($acquired['acquired']??0)!==1) throw new ArmDashboardPackException('Another preparation is running. Retry after it finishes.');
        $lock=$lockName;
        $revision=arm_perf_revision($conn);
        if ($revision===null) throw new ArmDashboardPackException('Summary revision is unavailable.');
        $where="1=1 AND r.report_year={$year} AND r.record_status='POSTED' AND ".arm_perf_visibility_sql();
        // Exact existing templates/precision: no new grouping or movement interpretation.
        $monthly=arm_pack_query_rows($conn,arm_perf_monthly_sql($where));
        $types=arm_pack_query_rows($conn,arm_perf_type_sql($where));
        $amountRows=0;$qtyRows=0;
        foreach($monthly as $row){$amountRows+=intval($row['numeric_amount_rows']??0);$qtyRows+=intval($row['numeric_qty_rows']??0);}
        $movement=$amountRows===0&&$qtyRows>0?'r.item_qty':'r.total_amount';
        $breakdowns=[];
        foreach(arm_dashboard_breakdown_sql($workspace,$where,$movement) as $name=>$sql)$breakdowns[$name]=arm_pack_query_rows($conn,$sql);
        $pack=['version'=>1,'year'=>$year,'workspace'=>$workspace,'monthly'=>$monthly,'types'=>$types,'breakdowns'=>$breakdowns];
        $records=arm_pack_validate($pack,$year,$workspace);
        $json=json_encode($pack,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($json===false || strlen($json)>3145728) throw new ArmDashboardPackException('Prepared summary exceeds its 3 MB limit.');
        if (arm_perf_revision($conn)!==$revision) throw new ArmDashboardPackException('Records changed during preparation. Retry after writes finish.');
        $revisionSql=arm_q($conn,$revision);$jsonSql=arm_q($conn,$json);
        $sql="INSERT INTO audit_adjustment_dashboard_packs (report_year,workspace,revision,format_version,payload_json,prepared_at)
            SELECT {$year},".arm_q($conn,$workspace).",s.revision,1,{$jsonSql},NOW()
            FROM audit_adjustment_perf_state s WHERE s.id=1 AND s.revision={$revisionSql}
            ON DUPLICATE KEY UPDATE revision={$revisionSql},format_version=1,payload_json={$jsonSql},prepared_at=NOW()";
        if (!mysqli_query($conn,$sql)) throw new ArmDashboardPackException('Prepared summary could not be saved.');
        $saved=arm_pack_read($conn,$year,$workspace);
        if (json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)!==$json || arm_perf_revision($conn)!==$revision) throw new ArmDashboardPackException('Prepared summary was not verified. Check storage permissions or retry after writes finish.');
        return ['year'=>$year,'workspace'=>$workspace,'records'=>$records,'bytes'=>strlen($json)];
    } finally {
        try {if($lock!==null)mysqli_query($conn,'SELECT RELEASE_LOCK('.arm_q($conn,$lock).')');}
        finally {mysqli_report($oldMode);}
    }
}

function arm_pack_query_rows($conn,$sql)
{
    // These fixed grouped templates end in ORDER BY; an extra row detects oversize without serving truncation.
    $result=mysqli_query($conn,$sql.' LIMIT 1001');
    if(!$result)throw new ArmDashboardPackException('A preparation query failed. No prepared result was published.');
    try{
        $rows=[];
        while(($row=mysqli_fetch_assoc($result))!==null && $row!==false){
            if(count($rows)>=1000)throw new ArmDashboardPackException('Prepared summary exceeds 1000 groups. Existing live reporting remains available.');
            $rows[]=$row;
        }
        if($row===false)throw new ArmDashboardPackException('A preparation result could not be read completely.');
        return $rows;
    }finally{mysqli_free_result($result);}
}


// Default Overview and Trends need the same monthly/Type results already saved
// by every detailed workspace. Reuse them without an hourly-cache dependency.
function arm_pack_read_core($conn,$year,$preferAnalysis=false)
{
    if(!is_int($year)||$year<2000||$year>2100)throw new InvalidArgumentException('Choose a valid reporting year.');
    $result=null;
    try{
        // Only up to three bounded prepared rows for one year, no source scan.
        // Overview prefers Analysis to reuse its two breakdowns in the same read.
        // Trends keeps the smallest-payload preference; invalid candidates fall back.
        $order=$preferAnalysis ? "CASE WHEN p.workspace='analysis' THEN 0 ELSE 1 END," : '';
        $result=mysqli_query($conn,"SELECT p.workspace,p.payload_json FROM audit_adjustment_dashboard_packs p
            JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=p.revision
            WHERE p.report_year={$year} AND p.workspace IN ('location_company','analysis','management')
              AND p.format_version=1 AND OCTET_LENGTH(p.payload_json)<=3145728
            ORDER BY {$order}OCTET_LENGTH(p.payload_json),p.workspace LIMIT 3");
        if(!$result)return null;
        while(($row=mysqli_fetch_assoc($result))!==null&&$row!==false){
            $workspace=$row['workspace']??'';
            if(!in_array($workspace,arm_pack_workspaces(),true))continue;
            try{
                $pack=json_decode($row['payload_json']??'',true);
                arm_pack_validate($pack,$year,$workspace);
                return ['monthly'=>$pack['monthly'],'types'=>$pack['types'],'source_workspace'=>$workspace,
                    'analysis_breakdowns'=>$workspace==='analysis'?$pack['breakdowns']:null];
            }catch(Throwable $invalid){ /* Keep searching only these bounded candidates. */ }
        }
        return null;
    }catch(Throwable $e){return null;}
    finally{if($result)mysqli_free_result($result);}
}
