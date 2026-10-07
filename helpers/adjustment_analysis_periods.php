<?php
/* V2.525: Bounded month/group aggregates within the authorized dashboard WHERE. */
function arm_analysis_periods($conn,$where,$bundle,$cacheable,$expectedRecords){
    $result=$bundle['analysis_periods']??[];
    $expressions=['reason'=>"COALESCE(NULLIF(TRIM(r.adjustment_reason),''),'UNMAPPED')",'category'=>arm_dims_category_sql(),'alliance'=>arm_alliance_prefix_sql()];
    foreach($expressions as $domain=>$key){
        if(array_key_exists($domain,$result))continue;
        try{
            $rows=arm_perf_rows($conn,"SELECT /* V2.525 analysis-period */ r.report_month,{$key} label,COUNT(*) records,
                COALESCE(SUM(r.item_qty),0) qty_total,SUM(r.item_qty IS NOT NULL) numeric_qty_rows,
                COALESCE(SUM(r.sku_count),0) sku_total
                FROM audit_adjustment_records r WHERE {$where}
                GROUP BY r.report_month,{$key} LIMIT 16001",$cacheable);
            if(count($rows)>16000)throw new RuntimeException('Analysis period group limit exceeded.');
            $count=0;foreach($rows as $row)$count+=intval($row['records']);
            if($count!==intval($expectedRecords))throw new RuntimeException('Analysis period counts do not reconcile.');
            $result[$domain]=[];
            foreach($rows as $row)$result[$domain][intval($row['report_month'])][]=$row;
        }catch(Throwable $e){error_log('[ORDESK V2.525 analysis-period] '.$e->getMessage());$result[$domain]=null;}
    }
    foreach($result as $domain=>&$months){
        if($months===null)continue;
        $count=0;$groups=0;
        foreach($months as &$rows)foreach($rows as &$row){
            $count+=intval($row['records']);$groups++;
            $row=array_intersect_key($row,array_flip(['label','records','qty_total','numeric_qty_rows','sku_total']));
        }
        unset($rows,$row);
        if($groups>16000||$count!==intval($expectedRecords))$months=null;
    }
    unset($months);
    return $result;
}
