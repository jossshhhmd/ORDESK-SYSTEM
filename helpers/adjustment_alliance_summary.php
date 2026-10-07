<?php
/* V2.499: Normalized ES prefix is included in SCA; existing families and original codes preserved. */
function arm_alliance_prefix_sql(){
    $normalized="UPPER(TRIM(COALESCE(r.ref_code,'')))";
    $plainPrefix="COALESCE(NULLIF(TRIM(REGEXP_REPLACE({$normalized},'[0-9]+$','')),''),'UNMAPPED')";
    return "CASE WHEN LEFT({$normalized},3)='BSR' THEN 'BSR' WHEN LEFT({$normalized},3)='RCC' THEN 'RCC' WHEN LEFT({$normalized},2)='SM' THEN 'SM' ELSE CASE WHEN {$plainPrefix}='A' THEN 'BCS-W' WHEN {$plainPrefix}='ES' THEN 'SCA' ELSE {$plainPrefix} END END";
}
function arm_alliance_page($conn,$where,$code,$page){
    $page=max(1,min(10000,intval($page)));$offset=($page-1)*10;
    $key=arm_alliance_prefix_sql();
    // Accept a prefix or a full code in search; the same suffix rule applies.
    $requestedCode=trim($code);
    $normalizedCode=strtoupper($requestedCode);
    $code=substr($normalizedCode,0,3)==='RCC'?'RCC':(substr($normalizedCode,0,2)==='SM'?'SM':trim(preg_replace('/[0-9]+$/','',$normalizedCode)));
    if(substr($normalizedCode,0,3)==='BSR')$code='BSR';
    if($code==='A')$code='BCS-W';
    if($code==='ES')$code='SCA';
    if($requestedCode!=='' && $code==='')$code='UNMAPPED';
    if($code!==''){$where.=' AND '.$key.'='.arm_q($conn,$code);$page=1;$offset=0;}
    $sql="SELECT /* V2.499 alliance-prefix */ {$key} label,COUNT(*) records,
        COALESCE(SUM(r.item_qty),0) qty_total,SUM(r.item_qty IS NOT NULL) numeric_qty_rows,
        COALESCE(SUM(r.sku_count),0) sku_total
        FROM audit_adjustment_records r WHERE {$where}
        GROUP BY {$key} ORDER BY ABS(COALESCE(SUM(r.item_qty),0)) DESC,label ASC LIMIT 1001";
    // Existing cache keys include escaped filters, page and code; cache revision follows record writes.
    try {
        $probe=mysqli_query($conn,"SELECT REGEXP_REPLACE('ADJ005551','[0-9]+$','') AS prefix_check");
        if(!$probe)throw new RuntimeException('Prefix function unavailable.');
        mysqli_free_result($probe);
        $rows=arm_perf_rows($conn,$sql,true);
        if(count($rows)>1000)throw new RuntimeException('Prefix group limit exceeded; no partial results displayed.');
    } catch(Throwable $e) {
        error_log('[ORDESK V2.499 alliance-prefix] '.$e->getMessage());
        return ['rows'=>[],'has_next'=>false,'page'=>1,'code'=>$code,'error'=>true];
    }
    return ['rows'=>$rows,'has_next'=>false,'page'=>1,'code'=>$code];
}
