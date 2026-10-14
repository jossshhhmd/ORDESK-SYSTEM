<?php
/* V2.472: Joint summaries for mixed filters. */
/* V2.471: Corporate Company, Inventory Category and prepared period dimensions. */
require_once __DIR__.'/charges_monitoring.php';
require_once __DIR__.'/adjustment_inventory_controls.php';
require_once __DIR__.'/adjustment_filter_summaries.php';

function arm_dims_rows($conn,$sql,$limit=8000)
{
    $r=mysqli_query($conn,$sql);if(!$r)throw new RuntimeException('Adjustment summary query failed.');
    try{$rows=[];while(($row=mysqli_fetch_assoc($r))!==null&&$row!==false){
        if(count($rows)>=$limit)throw new RuntimeException('Summary group limit exceeded. Existing prepared data retained.');
        $rows[]=$row;
    }if($row===false)throw new RuntimeException('Adjustment summary read was incomplete.');return $rows;}
    finally{mysqli_free_result($r);}
}

function arm_dims_inventory_companies(){
    return ['2L.O.G., INC.',
        'ALMANDITE VENTURES INC',
        'ARTCHIC VENTURES OPC',
        'CORTONA TRADING CORPORATION',
        'CRYSSOBERYL VENTURES INC.',
        'MONTEPULCIANO TRADING CORPORATION',
        'OCAMPO\'S VENTURES, INC.',
        'ORVIETO TRADING CORPORATION',
        'PERUGIA VENTURES, INC.',
        'POSITANO TRADING CORPORATION',
        'STERLING WAREHOUSE, INC.',
        'VICENZA TRADING CORPORATION'];
}

function arm_dims_catalog($conn)
{
    // Same names/codes/normalizer and legacy fallback as Charges; no schema initialization.
    $map=[];$add=function($value,$name='')use(&$map){
        $key=acm_normalize_company($value);$canonical=acm_normalize_company($name!==''?$name:$value);
        if($canonical!==''&&!in_array($canonical,['SW','OCAMPOS'],true)){$map[$canonical]=$canonical;if($key!=='')$map[$key]=$canonical;}
    };
    foreach(acm_master_catalog()['COMPANY']??[] as $v)$add($v);
    $master=[];
    if(acm_table_exists($conn,'audit_companies')){
        $master=arm_dims_rows($conn,"SELECT company_name,company_code FROM audit_companies WHERE UPPER(TRIM(COALESCE(status,'ACTIVE')))='ACTIVE' AND COALESCE(TRIM(company_name),'')<>'' ORDER BY company_name",1000);
        foreach($master as $row){$add($row['company_name']);if(trim((string)($row['company_code']??''))!=='')$add($row['company_code'],$row['company_name']);}
    }
    if(!$master&&acm_table_exists($conn,'audit_charge_monitoring')){
        foreach(arm_dims_rows($conn,"SELECT DISTINCT company FROM audit_charge_monitoring WHERE COALESCE(TRIM(company),'')<>'' AND UPPER(TRIM(COALESCE(category,'')))<>'EMPLOYEE' ORDER BY company",1000) as $row)$add($row['company']);
    }
    // V2.503: Verified Inventory Subsidiaries must not depend on a partial Charges master.
    // Use their complete Excel names for display; retain master code/spelling matching.
    $inventory=[];
    foreach(arm_dims_inventory_companies() as $name)$inventory[arm_dims_match_key($name)]=$name;
    foreach($map as $key=>$target){$folded=arm_dims_match_key($target);if(isset($inventory[$folded]))$map[$key]=$inventory[$folded];}
    foreach(arm_dims_inventory_companies() as $name){$map[acm_normalize_company($name)]=$name;$map[$name]=$name;}
    $names=array_values(array_unique(array_values($map)));sort($names,SORT_NATURAL|SORT_FLAG_CASE);
    // Add Charges' spelling variants, but only when their target is in its actual master.
    foreach(['CORTONA TRADING CORPORATION','CORTONA TRADINGS CORPORATION','CORTONAT TRADING CORP','2LOG','2 L.O.G. INC.','2 L.O.G. INC','2 L.O.G INC.',
        'OCAMPOS VENTURES INC',"OCAMPO'S VENTURES, INC.","OCAMPO'S VENTURES",'CRYSSOBERYL VENTURES INC','CRYSSOBERYL VENTURES INC.','CRYSSOBERYL VENTURES, INC','VICENZA'] as $alias){
        $normalizedTarget=acm_normalize_company($alias);$target=$map[$normalizedTarget]??$normalizedTarget;if(in_array($target,$names,true))$map[$alias]=$target;
    }
    $aliases=[];
    try{$aliases=arm_dims_rows($conn,'SELECT source_key,company_name FROM audit_adjustment_company_aliases ORDER BY source_key',1000);}
    catch(Throwable $e){if(acm_table_exists($conn,'audit_adjustment_company_aliases'))throw $e;}
    foreach($aliases as $row){$key=acm_normalize_company($row['source_key']);$normalizedTarget=acm_normalize_company($row['company_name']);$target=$map[$normalizedTarget]??$normalizedTarget;
        if($key!==''&&!in_array($key,['SW','OCAMPOS'],true)&&in_array($target,$names,true)&&(!isset($map[$key])||$map[$key]===$target))$map[$key]=$target;
    }
    // A business-group value cannot identify one of the many corporate companies.
    unset($map['SW'],$map['SW SM'],$map['OCAMPOS']);ksort($map);
    $candidates=[];foreach($map as $key=>$target)$candidates[arm_dims_match_key($key)][$target]=true;
    $normalized=[];foreach($candidates as $key=>$targets)if(count($targets)===1)$normalized[$key]=array_keys($targets)[0];ksort($normalized);
    return ['map'=>$map,'normalized'=>$normalized,'names'=>$names,'aliases'=>$aliases,'hash'=>hash('sha256',json_encode([$map,$normalized,$names,$master,$aliases],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))];
}

function arm_dims_match_key($value)
{
    $key=acm_normalize_company($value);$key=str_replace(["'",'’','.',','],'',$key);
    return preg_replace(['/ CORPORATION$/D','/ INCORPORATED$/D'],[' CORP',' INC'],$key);
}
function arm_dims_match_company($value,$catalog)
{
    $key=acm_normalize_company($value);return $catalog['map'][$key]??$catalog['normalized'][arm_dims_match_key($value)]??'UNMAPPED';
}

function arm_dims_company_sql($conn,$catalog)
{
    $raw="COALESCE(NULLIF(TRIM(r.company_raw),''),r.company,'')";
    foreach([9,10,13] as $code)$raw="REPLACE({$raw},CHAR({$code}),' ')";
    for($i=0;$i<7;$i++)$raw="REPLACE({$raw},'  ',' ')";
    $raw="UPPER(TRIM({$raw}))";
    $cases=[];foreach($catalog['map'] as $key=>$name)$cases[]='WHEN '.arm_q($conn,$key).' THEN '.arm_q($conn,$name);
    $fold=$raw;foreach(["'",'’','.',','] as $mark)$fold='REPLACE('.$fold.','.arm_q($conn,$mark).",'')";
    $fold="(CASE WHEN SUBSTR({$fold},-12)=' CORPORATION' THEN CONCAT(SUBSTR({$fold},1,CHAR_LENGTH({$fold})-12),' CORP') WHEN SUBSTR({$fold},-13)=' INCORPORATED' THEN CONCAT(SUBSTR({$fold},1,CHAR_LENGTH({$fold})-13),' INC') ELSE {$fold} END)";
    $normalized=[];foreach($catalog['normalized'] as $key=>$name)$normalized[]='WHEN '.arm_q($conn,$key).' THEN '.arm_q($conn,$name);
    return '(CASE '.$raw.' '.implode(' ',$cases).' ELSE (CASE '.$fold.' '.implode(' ',$normalized)." ELSE 'UNMAPPED' END) END)";
}
function arm_dims_group_sql(){return "(CASE UPPER(TRIM(COALESCE(r.company,''))) WHEN 'SW' THEN 'SW' WHEN 'SW SM' THEN 'SW' WHEN 'OCAMPOS' THEN 'OCAMPOS' ELSE 'UNMAPPED' END)";}
function arm_dims_category_sql(){return "COALESCE(NULLIF(UPPER(TRIM(r.category_1)),''),'UNMAPPED')";}

function arm_dims_int_values($raw,$min,$max)
{
    if($raw===null||$raw==='')return [];
    if(!is_array($raw))$raw=[$raw];if(count($raw)>101)throw new InvalidArgumentException('Too many period selections.');
    $out=[];foreach($raw as $v){if(!is_scalar($v)||!preg_match('/^[0-9]+$/D',(string)$v)||intval($v)<$min||intval($v)>$max)throw new InvalidArgumentException('Invalid period selection.');$out[]=intval($v);}
    $out=array_values(array_unique($out));sort($out);return $out;
}
function arm_dims_filters($conn,$base,$query,$availableYears,$catalog)
{
    $years=arm_dims_int_values($query['years']??null,2000,2100);
    if(!$years){
        if(($query['period_mode']??'')==='multi')$years=array_map(function($r){return intval($r['report_year']);},$availableYears);
        if(!$years)$years=[intval($base['year'])];
    }
    $years=arm_dims_int_values($years,2000,2100);$anchor=max($years);
    $quarters=arm_dims_int_values($query['quarters']??null,1,4);
    if(!$quarters&&intval($query['quarter']??0)>=1&&intval($query['quarter']??0)<=4)$quarters=[intval($query['quarter'])];
    $allowed=[];foreach($quarters as $q)$allowed=array_merge($allowed,arm_quarter_months($q));
    $months=arm_filter_values($query['months']??[],false);$months=array_values(array_filter(array_map('intval',$months),function($m){return $m===-1||($m>=1&&$m<=12);}));
    if(!$months&&intval($query['month']??0)!==0)$months=[intval($query['month'])];
    if($quarters)$months=$months?array_values(array_intersect($months,$allowed)):[];
    $monthSelections=$months;
    if($quarters&&!$months)$months=$allowed;
    $companies=arm_filter_values($query['companies']??[]);$groups=arm_filter_values($query['business_groups']??[]);$categories=arm_filter_values($query['categories']??[]);
    // Old shared URLs carrying SW/Ocampos in companies still select the same group.
    foreach($companies as $i=>$v)if(in_array($v,['SW','OCAMPOS'],true)){$groups[]=$v;unset($companies[$i]);}
    $legacy=arm_canon($query['company']??'');if($legacy!==''){if(in_array($legacy,['SW','OCAMPOS'],true))$groups[]=$legacy;else $companies[]=$legacy;}
    foreach($companies as $i=>$value){$resolved=arm_dims_match_company($value,$catalog);if($resolved!=='UNMAPPED')$companies[$i]=$resolved;}
    $companies=array_values(array_unique($companies));foreach($companies as $v)if($v!=='UNMAPPED'&&!in_array($v,$catalog['names'],true))throw new InvalidArgumentException('Select Company from the Inventory Subsidiary / Company list.');
    $groups=array_values(array_unique($groups));foreach($groups as $v)if(!in_array($v,['SW','OCAMPOS','UNMAPPED'],true))throw new InvalidArgumentException('Invalid SW/Ocampos selection.');
    $w=[];foreach($base['w'] as $part){if(preg_match('/^r\.report_year=|^r\.report_month BETWEEN |^\(r\.report_month|^r\.company IN /',$part))continue;$w[]=$part;}
    $w[]='r.report_year IN ('.implode(',',$years).')';
    if($months)$w[]='r.report_month IN ('.implode(',',array_map(function($m){return $m===-1?0:$m;},$months)).')';
    foreach([[arm_dims_company_sql($conn,$catalog),$companies],[arm_dims_group_sql(),$groups],[arm_dims_category_sql(),$categories]] as $spec){if($spec[1])$w[]=$spec[0].' IN ('.implode(',',array_map(function($v)use($conn){return arm_q($conn,$v);},$spec[1])).')';}
    // V2.635: the order the years were chosen in (year_order=2025,2026); years not listed follow, newest first.
    $yearOrder=[];foreach(explode(',',(string)($query['year_order']??'')) as $y){$y=intval($y);if($y&&in_array($y,$years,true)&&!in_array($y,$yearOrder,true))$yearOrder[]=$y;}
    $rest=array_values(array_diff($years,$yearOrder));rsort($rest);$yearOrder=array_merge($yearOrder,$rest);
    $base['w']=$w;$base['year']=$anchor;$base['years']=$years;$base['yearOrder']=$yearOrder;$base['quarters']=$quarters;$base['quarter']=count($quarters)===1?$quarters[0]:0;
    $base['months']=$months;$base['monthSelections']=$monthSelections;$base['companies']=$companies;$base['businessGroups']=$groups;$base['categories']=$categories;
    return $base;
}

function arm_dims_labels($conn,$catalog)
{
    return ['allLocations'=>"COALESCE(NULLIF(TRIM(r.transacting_location),''),'UNMAPPED')",
        'companyTotals'=>arm_dims_company_sql($conn,$catalog),'categoryTotals'=>arm_dims_category_sql(),'businessGroupTotals'=>arm_dims_group_sql(),
        'allReasons'=>"COALESCE(NULLIF(TRIM(r.adjustment_reason),''),'UNMAPPED')",'allTypes'=>"COALESCE(NULLIF(TRIM(r.adjustment_type),''),'UNMAPPED')",
        'warehouseTotals'=>"COALESCE(NULLIF(TRIM(r.warehouse),''),'UNMAPPED')",'sourceTotals'=>"COALESCE(NULLIF(TRIM(r.source_type),''),'UNMAPPED')"];
}
function arm_dims_movement_sql(){return "COUNT(*) records,COALESCE(SUM(total_amount),0) amount_total,COALESCE(SUM(item_qty),0) qty_total,
    COALESCE(SUM(CASE WHEN total_amount>=0 THEN total_amount ELSE 0 END),0) amount_positive,COALESCE(SUM(CASE WHEN total_amount<0 THEN total_amount ELSE 0 END),0) amount_negative,
    COALESCE(SUM(CASE WHEN item_qty>=0 THEN item_qty ELSE 0 END),0) qty_positive,COALESCE(SUM(CASE WHEN item_qty<0 THEN item_qty ELSE 0 END),0) qty_negative";}
function arm_dims_breakdown_sql($conn,$name,$where,$catalog,$quantity)
{
    $labels=arm_dims_labels($conn,$catalog);if(!isset($labels[$name]))throw new InvalidArgumentException('Unknown reporting dimension.');
    $label=$labels[$name];$col=$quantity?'item_qty':'total_amount';
    return "SELECT {$label} label,COUNT(*) records,COALESCE(SUM(r.sku_count),0) sku_total,COALESCE(SUM({$col}),0) total,
        COALESCE(SUM(CASE WHEN {$col}>=0 THEN {$col} ELSE 0 END),0) positive,
        COALESCE(SUM(CASE WHEN {$col}<0 THEN {$col} ELSE 0 END),0) negative
        FROM audit_adjustment_records r WHERE {$where} GROUP BY {$label} ORDER BY ABS(COALESCE(SUM({$col}),0)) DESC,records DESC,label";
}
function arm_dims_prepare_sql($conn,$year,$catalog)
{
    $where='r.report_year='.intval($year)." AND r.record_status='POSTED' AND ".arm_perf_visibility_sql();
    return ['facts'=>arm_mix_sql($conn,$where,$catalog)];
}

function arm_dims_count($value)
{
    if(!is_scalar($value)||!ctype_digit((string)$value)||strlen((string)$value)>12)throw new RuntimeException('Invalid summary count.');return intval($value);
}
function arm_dims_decimal($value)
{
    if(!is_scalar($value)||strlen((string)$value)>40)throw new RuntimeException('Invalid summary decimal.');return ail_controls_units($value);
}
function arm_dims_sum($a,$b){return ail_controls_decimal(ail_controls_add_units(arm_dims_decimal($a),arm_dims_decimal($b)));}
function arm_dims_context($r){return json_encode([intval($r['report_month']),$r['company_label'],$r['business_group'],$r['category_label']]);}
function arm_dims_validate($p,$year,$hash)
{
    if(is_array($p)&&($p['version']??null)===2)return arm_mix_validate_payload($p,$year,$hash);
    if(!is_array($p)||($p['version']??null)!==1||($p['year']??null)!==$year||($p['catalog_hash']??null)!==$hash||!isset($p['rows'],$p['raw_companies'])||!is_array($p['rows']))throw new RuntimeException('Incompatible prepared periods.');
    $expected=['monthly','types','allLocations','companyTotals','categoryTotals','businessGroupTotals','allReasons','allTypes','warehouseTotals','sourceTotals'];
    if(array_keys($p['rows'])!==$expected)throw new RuntimeException('Incomplete prepared dimensions.');
    $control=[];$totalRows=0;
    foreach($expected as $name){$rows=$p['rows'][$name];if(!is_array($rows)||count($rows)>8000)throw new RuntimeException('Prepared row limit exceeded.');$totalRows+=count($rows);if($totalRows>24000)throw new RuntimeException('Prepared total row limit exceeded.');$counts=[];$qty=[];$amount=[];$seen=[];
        foreach($rows as $r){foreach(['report_month','company_label','business_group','category_label','records'] as $f)if(!array_key_exists($f,$r))throw new RuntimeException('Missing prepared dimension field.');
            if(!is_scalar($r['report_month'])||!ctype_digit((string)$r['report_month'])||intval($r['report_month'])>12)throw new RuntimeException('Invalid prepared month.');
            foreach(['company_label','business_group','category_label'] as $f)if(!is_string($r[$f])||strlen($r[$f])>512)throw new RuntimeException('Invalid dimension label.');
            if(!in_array($r['business_group'],['SW','OCAMPOS','UNMAPPED'],true))throw new RuntimeException('Invalid prepared group.');
            if($name!=='monthly'&&(!isset($r['label'])||!is_string($r['label'])||strlen($r['label'])>512))throw new RuntimeException('Invalid prepared label.');
            $key=arm_dims_context($r);$identity=$key.'|'.($r['label']??'');if(isset($seen[$identity]))throw new RuntimeException('Duplicate prepared group.');$seen[$identity]=true;
            $counts[$key]=($counts[$key]??0)+arm_dims_count($r['records']);if($counts[$key]>999999999999)throw new RuntimeException('Prepared count limit exceeded.');
            if($name==='monthly'){
                foreach(['numeric_amount_rows','numeric_qty_rows','warnings','errors'] as $f)if(!isset($r[$f])||arm_dims_count($r[$f])>intval($r['records']))throw new RuntimeException('Invalid monthly control.');
                foreach(['amount_positive','amount_negative','amount_net','qty_positive','qty_negative','qty_net','sku_total','qty_total'] as $f){if(!isset($r[$f]))throw new RuntimeException('Missing monthly movement.');arm_dims_decimal($r[$f]);}
                $q=$r['qty_net'];$a=$r['amount_net'];
            }elseif($name==='types'){
                if(!isset($r['qty_total'],$r['blank_qty_rows'])||arm_dims_count($r['blank_qty_rows'])>intval($r['records']))throw new RuntimeException('Invalid Type control.');$q=$r['qty_total'];$a=null;
            }else{
                foreach(['amount_total','qty_total','amount_positive','amount_negative','qty_positive','qty_negative'] as $f){if(!isset($r[$f]))throw new RuntimeException('Missing dimension movement.');arm_dims_decimal($r[$f]);}$q=$r['qty_total'];$a=$r['amount_total'];
            }
            $qty[$key]=arm_dims_sum($qty[$key]??'0',$q);if($a!==null)$amount[$key]=arm_dims_sum($amount[$key]??'0',$a);
        }
        ksort($counts);ksort($qty);ksort($amount);
        if($name==='monthly')$control=[$counts,$qty,$amount];elseif($counts!==$control[0]||$qty!==$control[1]||($name!=='types'&&$amount!==$control[2]))throw new RuntimeException('Prepared dimensions do not reconcile.');
    }
    if(!is_array($p['raw_companies'])||count($p['raw_companies'])>1000)throw new RuntimeException('Invalid Company source list.');
    $rawCount=0;$rawSeen=[];
    foreach($p['raw_companies'] as $r){if(!is_string($r['source_value']??null)||strlen($r['source_value'])>512||!isset($r['records']))throw new RuntimeException('Invalid Company source row.');
        if(isset($rawSeen[$r['source_value']]))throw new RuntimeException('Duplicate Company source row.');$rawSeen[$r['source_value']]=true;$rawCount+=arm_dims_count($r['records']);
    }
    if($rawCount!==array_sum($control[0]))throw new RuntimeException('Company sources do not reconcile.');
    return array_sum($control[0]);
}
function arm_dims_read($conn,$year,$catalog,$withRevision=false,$format=0)
{
    if(!is_int($year)||$year<2000||$year>2100)throw new InvalidArgumentException('Invalid reporting year.');
    $formatSql=in_array($format,[1,2],true)?'p.format_version='.intval($format):'p.format_version IN (1,2)';
    try{$rows=arm_dims_rows($conn,"SELECT p.payload_json,p.prepared_at,p.revision FROM audit_adjustment_period_packs p JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=p.revision
        WHERE p.report_year={$year} AND p.catalog_hash=".arm_q($conn,$catalog['hash'])." AND {$formatSql} AND OCTET_LENGTH(p.payload_json)<=8388608 LIMIT 1",1);
        if(!$rows)return null;$p=json_decode($rows[0]['payload_json'],true);arm_dims_validate($p,$year,$catalog['hash']);if($format&&$p['version']!==$format)return null;
        if($withRevision){if(!isset($rows[0]['revision']))throw new RuntimeException('Prepared revision is missing.');return ['pack'=>$p,'revision'=>(string)$rows[0]['revision']];}return $p;
    }catch(Throwable $e){return null;}
}
function arm_dims_legacy_eligible($f)
{
    if(($f['status']??'')!=='POSTED'||($f['quality']??'')!==''||($f['search']??'')!=='')return false;
    foreach(['locations','warehouses','reasons','types','sources','recordTypes'] as $key)if(($f[$key]??null)!==[])return false;
    return true;
}
function arm_dims_sources($conn,$year)
{
    // Admin mapping can use unchanged source codes while the Company catalog is being edited.
    // This metadata never supplies Audit totals; the record revision must still be current.
    if(!is_int($year)||$year<2000||$year>2100)return [];
    try{$rows=arm_dims_rows($conn,"SELECT p.payload_json,p.catalog_hash FROM audit_adjustment_period_packs p JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=p.revision WHERE p.report_year={$year} AND p.format_version IN (1,2) AND OCTET_LENGTH(p.payload_json)<=8388608 LIMIT 1",1);
        if(!$rows)return [];$p=json_decode($rows[0]['payload_json'],true);arm_dims_validate($p,$year,$rows[0]['catalog_hash']);return $p['raw_companies'];
    }catch(Throwable $e){return [];}
}
function arm_dims_bundle_legacy($conn,$f,$catalog)
{
    if(!arm_dims_legacy_eligible($f))return null;$merged=['monthly'=>[],'types'=>[],'breakdowns'=>[],'category_options'=>[]];
    $revision=null;
    foreach($f['years'] as $year){$read=arm_dims_read($conn,$year,$catalog,true,1);if($read===null)return null;
        if($revision!==null&&$revision!==$read['revision'])return null;$revision=$read['revision'];$p=$read['pack'];
        foreach($p['rows']['monthly'] as $r)$merged['category_options'][$r['category_label']]=$r['category_label'];
        foreach($p['rows'] as $name=>$rows)foreach($rows as $row){
            if($f['months']&&!in_array(intval($row['report_month'])?:-1,$f['months'],true))continue;
            if($f['companies']&&!in_array($row['company_label'],$f['companies'],true))continue;
            if($f['businessGroups']&&!in_array($row['business_group'],$f['businessGroups'],true))continue;
            if($f['categories']&&!in_array($row['category_label'],$f['categories'],true))continue;
            $key=$name==='monthly'?(string)intval($row['report_month']):$row['label'];
            if($name==='monthly'){$target=&$merged['monthly'];$fields=['numeric_amount_rows','numeric_qty_rows','warnings','errors','amount_positive','amount_negative','amount_net','qty_positive','qty_negative','qty_net','sku_total','qty_total'];$counts=['numeric_amount_rows','numeric_qty_rows','warnings','errors'];}
            elseif($name==='types'){$target=&$merged['types'];$fields=['qty_total','blank_qty_rows'];$counts=['blank_qty_rows'];}
            else{if(!isset($merged['breakdowns'][$name]))$merged['breakdowns'][$name]=[];$target=&$merged['breakdowns'][$name];$fields=['amount_total','qty_total','amount_positive','amount_negative','qty_positive','qty_negative'];$counts=[];}
            if(!isset($target[$key]))$target[$key]=$name==='monthly'?['report_month'=>intval($row['report_month']),'records'=>0]:['label'=>$row['label'],'records'=>0];
            $target[$key]['records']+=intval($row['records']);foreach($fields as $field)$target[$key][$field]=in_array($field,$counts,true)?intval($target[$key][$field]??0)+intval($row[$field]):arm_dims_sum($target[$key][$field]??'0',$row[$field]);unset($target);
        }
    }
    ksort($merged['monthly']);$merged['monthly']=array_values($merged['monthly']);$merged['types']=array_values($merged['types']);
    $amountRows=0;$qtyRows=0;foreach($merged['monthly'] as $r){$amountRows+=intval($r['numeric_amount_rows']);$qtyRows+=intval($r['numeric_qty_rows']);}$quantity=$amountRows===0&&$qtyRows>0;
    foreach(array_keys(arm_dims_labels($conn,$catalog)) as $name){$rows=array_values($merged['breakdowns'][$name]??[]);foreach($rows as &$r){$prefix=$quantity?'qty':'amount';$r['total']=$r[$prefix.'_total'];$r['positive']=$r[$prefix.'_positive'];$r['negative']=$r[$prefix.'_negative'];}unset($r);
        usort($rows,function($a,$b){return abs((float)$b['total'])<=>abs((float)$a['total'])?:intval($b['records'])<=>intval($a['records'])?:strcmp($a['label'],$b['label']);});$merged['breakdowns'][$name]=$rows;
    }
    if($revision!==null&&arm_perf_revision($conn)!==$revision)return null;
    $merged['category_options']=array_values($merged['category_options']);sort($merged['category_options']);return $merged;
}
function arm_dims_eligible($f){return ($f['status']??'')==='POSTED'&&($f['search']??'')==='';}
function arm_dims_bundle($conn,$f,$catalog,$workspace='all')
{
    if(!arm_dims_eligible($f))return null;$revision=null;
    $packs=(function()use($conn,$f,$catalog,&$revision){foreach($f['years'] as $year){
        $read=arm_dims_read($conn,$year,$catalog,true,2);
        if($read===null||($revision!==null&&$read['revision']!==$revision))throw new ArmMixUnavailableException('Current mixed-filter summary unavailable.');
        $revision=$read['revision'];yield $read['pack'];unset($read);
    }})();
    try{$bundle=arm_mix_collect($packs,$f,$catalog,$workspace);}
    catch(ArmMixUnavailableException $e){return arm_dims_bundle_legacy($conn,$f,$catalog);}
    if($revision!==null&&arm_perf_revision($conn)!==$revision)return null;
    return $bundle;
}
function arm_dims_prepare($conn,$year,$catalog)
{
    if(!is_int($year)||$year<2000||$year>2100)throw new InvalidArgumentException('Invalid reporting year.');
    $driver=new mysqli_driver();$oldMode=$driver->report_mode;mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$lock=null;
    try{
        if(!arm_perf_ready($conn))throw new RuntimeException('Existing revision storage is unavailable.');
        $db=arm_dims_rows($conn,'SELECT DATABASE() db',1)[0]['db']??'default';$name='arm_period_'.sha1($db);
        if(intval(arm_dims_rows($conn,'SELECT GET_LOCK('.arm_q($conn,$name).',0) acquired',1)[0]['acquired']??0)!==1)throw new RuntimeException('Another preparation is running.');$lock=$name;
        if(!mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_adjustment_period_packs (report_year SMALLINT UNSIGNED PRIMARY KEY,revision BIGINT UNSIGNED NOT NULL,catalog_hash CHAR(64) NOT NULL,format_version TINYINT UNSIGNED NOT NULL,payload_json MEDIUMTEXT NOT NULL,prepared_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"))throw new RuntimeException('Prepared period storage could not be created.');
        $revision=arm_perf_revision($conn);if($revision===null)throw new RuntimeException('Revision unavailable.');
        $rows=[];$total=0;foreach(arm_dims_prepare_sql($conn,$year,$catalog) as $key=>$sql){$rows[$key]=arm_dims_rows($conn,$sql.' LIMIT 16001',16000);$total+=count($rows[$key]);if($total>16000)throw new RuntimeException('Summary total group limit exceeded.');}
        $raw=arm_dims_rows($conn,"SELECT COALESCE(NULLIF(TRIM(r.company_raw),''),r.company,'') source_value,COUNT(*) records FROM audit_adjustment_records r WHERE r.report_year={$year} AND r.record_status='POSTED' AND ".arm_perf_visibility_sql()." GROUP BY COALESCE(NULLIF(TRIM(r.company_raw),''),r.company,'') ORDER BY records DESC LIMIT 1001",1000);
        $p=['version'=>2,'sku_split_version'=>1,'year'=>$year,'catalog_hash'=>$catalog['hash'],'facts'=>$rows['facts'],'raw_companies'=>$raw];$records=arm_dims_validate($p,$year,$catalog['hash']);$json=json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if($json===false||strlen($json)>8388608)throw new RuntimeException('Prepared result exceeds 8 MB.');
        if(arm_perf_revision($conn)!==$revision||arm_dims_catalog($conn)['hash']!==$catalog['hash'])throw new RuntimeException('Records or Company mapping changed; retry preparation.');
        $rev=arm_q($conn,$revision);$hash=arm_q($conn,$catalog['hash']);$payload=arm_q($conn,$json);
        if(!mysqli_query($conn,"INSERT INTO audit_adjustment_period_packs (report_year,revision,catalog_hash,format_version,payload_json,prepared_at) SELECT {$year},s.revision,{$hash},2,{$payload},NOW() FROM audit_adjustment_perf_state s WHERE s.id=1 AND s.revision={$rev} ON DUPLICATE KEY UPDATE revision={$rev},catalog_hash={$hash},format_version=2,payload_json={$payload},prepared_at=NOW()"))throw new RuntimeException('Prepared result could not be saved.');
        $saved=arm_dims_read($conn,$year,$catalog);if(json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)!==$json||arm_perf_revision($conn)!==$revision||arm_dims_catalog($conn)['hash']!==$catalog['hash'])throw new RuntimeException('Prepared result was not verified.');
        return ['records'=>$records,'groups'=>$total,'bytes'=>strlen($json)];
    }finally{try{if($lock!==null)mysqli_query($conn,'SELECT RELEASE_LOCK('.arm_q($conn,$lock).')');}finally{mysqli_report($oldMode);}}
}
function arm_dims_save_alias($conn,$source,$target,$catalog)
{
    $source=acm_normalize_company($source);$target=arm_dims_match_company($target,$catalog);
    if($source===''||strlen($source)>120||in_array($source,['SW','SW SM','OCAMPOS'],true)||$target==='UNMAPPED'||!in_array($target,$catalog['names'],true))throw new InvalidArgumentException('Choose a specific raw Subsidiary and a Company from the Inventory/Charges catalog. SW/Ocampos alone cannot identify a Company.');
    $known=arm_dims_match_company($source,$catalog);
    if($known!=='UNMAPPED'&&$known!==$target&&!in_array($source,array_column($catalog['aliases'],'source_key'),true))throw new InvalidArgumentException('This source already identifies a different Company in the master.');
    if(!mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_adjustment_company_aliases (source_key VARCHAR(120) PRIMARY KEY,company_name VARCHAR(255) NOT NULL,updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"))throw new RuntimeException('Company mapping storage unavailable.');
    if(!mysqli_query($conn,'INSERT INTO audit_adjustment_company_aliases (source_key,company_name,updated_at) VALUES ('.arm_q($conn,$source).','.arm_q($conn,$target).',NOW()) ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),updated_at=NOW()'))throw new RuntimeException('Company mapping was not saved.');
    $saved=arm_dims_rows($conn,'SELECT source_key,company_name FROM audit_adjustment_company_aliases WHERE source_key='.arm_q($conn,$source).' LIMIT 1',1);
    if(count($saved)!==1||arm_dims_match_company($saved[0]['company_name'],$catalog)!==$target)throw new RuntimeException('Company mapping was not verified.');
}
