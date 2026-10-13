<?php
/* V2.482: Optional prepared SKU splits; old summaries remain usable without raw rescans. */
/* V2.472: Joint prepared dimensions and one grouped query per year for typed searches. */

class ArmMixLimitException extends RuntimeException {}
class ArmMixUnavailableException extends RuntimeException {}

function arm_mix_negate_units($units){return $units==='0'?'0':(strpos($units,'-')===0?substr($units,1):'-'.$units);}
function arm_mix_columns()
{
    return ['location_key'=>'transacting_location','warehouse_key'=>'warehouse','reason_key'=>'adjustment_reason',
        'type_key'=>'adjustment_type','source_key'=>'source_type','record_type_key'=>'source_record_type','quality_key'=>'data_quality_status'];
}
function arm_mix_sql($conn,$where,$catalog)
{
    $expressions=['report_month'=>'r.report_month','company_label'=>arm_dims_company_sql($conn,$catalog),
        'business_group'=>arm_dims_group_sql(),'category_label'=>arm_dims_category_sql()];
    foreach(arm_mix_columns() as $key=>$column)$expressions[$key]="COALESCE(r.{$column},'')";
    $select=[];foreach($expressions as $key=>$expr)$select[]=$expr.' '.$key;
    return 'SELECT '.implode(',',$select).",COUNT(*) records,
        SUM(r.total_amount IS NOT NULL) numeric_amount_rows,SUM(r.item_qty IS NOT NULL) numeric_qty_rows,SUM(r.item_qty IS NULL) blank_qty_rows,
        COALESCE(SUM(CASE WHEN r.total_amount>=0 THEN r.total_amount ELSE 0 END),0) amount_positive,
        COALESCE(SUM(CASE WHEN r.total_amount<0 THEN r.total_amount ELSE 0 END),0) amount_negative,COALESCE(SUM(r.total_amount),0) amount_net,
        COALESCE(SUM(CASE WHEN r.item_qty>=0 THEN r.item_qty ELSE 0 END),0) qty_positive,
        COALESCE(SUM(CASE WHEN r.item_qty<0 THEN r.item_qty ELSE 0 END),0) qty_negative,COALESCE(SUM(r.item_qty),0) qty_net,
        COALESCE(SUM(r.sku_count),0) sku_total,COALESCE(SUM(r.item_qty),0) qty_total,
        COALESCE(SUM(CASE WHEN r.item_qty>0 THEN r.sku_count ELSE 0 END),0) sku_positive,
        -COALESCE(SUM(CASE WHEN r.item_qty<0 THEN r.sku_count ELSE 0 END),0) sku_negative,
        COALESCE(SUM(CASE WHEN r.item_qty IS NULL OR r.item_qty=0 THEN r.sku_count ELSE 0 END),0) sku_neutral,
        COALESCE(SUM(r.sku_count<0),0) sku_invalid_rows,
        COALESCE(SUM(r.data_quality_status<>'VALID'),0) warnings,COALESCE(SUM(r.data_quality_status='ERROR'),0) errors
        FROM audit_adjustment_records r WHERE {$where} GROUP BY ".implode(',',array_values($expressions));
}
function arm_mix_validate_rows($rows)
{
    if(!is_array($rows)||count($rows)>16000)throw new ArmMixLimitException('Filtered summary exceeds the group limit.');
    $seen=[];$total=0;
    foreach($rows as $r){
        if(!is_array($r)||!isset($r['report_month'])||!ctype_digit((string)$r['report_month'])||intval($r['report_month'])>12)throw new RuntimeException('Invalid filter summary month.');
        $identity=[intval($r['report_month'])];
        foreach(array_merge(['company_label','business_group','category_label'],array_keys(arm_mix_columns())) as $key){
            if(!is_string($r[$key]??null)||strlen($r[$key])>512)throw new RuntimeException('Invalid filter summary label.');$identity[]=$r[$key];
        }
        if(!in_array($r['business_group'],['SW','OCAMPOS','UNMAPPED'],true))throw new RuntimeException('Invalid filter summary group.');
        $key=json_encode($identity);if(isset($seen[$key]))throw new RuntimeException('Duplicate filter summary group.');$seen[$key]=true;
        $records=arm_dims_count($r['records']??null);$total+=$records;if($total>999999999999)throw new ArmMixLimitException('Filtered summary exceeds the record count limit.');
        foreach(['numeric_amount_rows','numeric_qty_rows','blank_qty_rows','warnings','errors'] as $field)if(arm_dims_count($r[$field]??null)>$records)throw new RuntimeException('Invalid filter summary control.');
        if(intval($r['numeric_qty_rows'])+intval($r['blank_qty_rows'])!==$records||intval($r['errors'])>intval($r['warnings']))throw new RuntimeException('Filter summary availability does not reconcile.');
        foreach(['amount_positive','amount_negative','amount_net','qty_positive','qty_negative','qty_net','sku_total','qty_total'] as $field)arm_dims_decimal($r[$field]??null);
        foreach(['amount','qty'] as $prefix){
            if(strpos(arm_dims_decimal($r[$prefix.'_positive']),'-')===0||(arm_dims_decimal($r[$prefix.'_negative'])!=='0'&&strpos(arm_dims_decimal($r[$prefix.'_negative']),'-')!==0))throw new RuntimeException('Invalid signed filter movement.');
            if(arm_dims_sum($r[$prefix.'_positive'],$r[$prefix.'_negative'])!==arm_dims_sum($r[$prefix.'_net'],'0'))throw new RuntimeException('Signed filter movements do not reconcile.');
        }
        $splitFields=['sku_positive','sku_negative','sku_neutral','sku_invalid_rows'];
        $present=0;foreach($splitFields as $field)if(array_key_exists($field,$r))$present++;
        if($present&&$present!==count($splitFields))throw new RuntimeException('Incomplete SKU split.');
        if($present){
            foreach(['sku_positive','sku_negative','sku_neutral'] as $field)arm_dims_decimal($r[$field]);
            $invalid=arm_dims_count($r['sku_invalid_rows']);if($invalid>$records)throw new RuntimeException('Invalid SKU control.');
            $classified=arm_dims_sum($r['sku_positive'],ail_controls_decimal(ail_controls_add_units('0',arm_mix_negate_units(arm_dims_decimal($r['sku_negative'])))));
            if(arm_dims_sum($classified,$r['sku_neutral'])!==arm_dims_sum($r['sku_total'],'0'))throw new RuntimeException('SKU split does not reconcile.');
            if(!$invalid&&(strpos(arm_dims_decimal($r['sku_positive']),'-')===0||strpos(arm_dims_decimal($r['sku_neutral']),'-')===0||(arm_dims_decimal($r['sku_negative'])!=='0'&&strpos(arm_dims_decimal($r['sku_negative']),'-')!==0)))throw new RuntimeException('Invalid signed SKU split.');
        }
        if(arm_dims_sum($r['qty_net'],'0')!==arm_dims_sum($r['qty_total'],'0'))throw new RuntimeException('Filter quantity controls do not reconcile.');
    }
    return $total;
}
function arm_mix_validate_payload($p,$year,$hash)
{
    if(!is_array($p)||($p['version']??null)!==2||($p['year']??null)!==$year||($p['catalog_hash']??null)!==$hash||!isset($p['facts'],$p['raw_companies']))throw new RuntimeException('Incompatible filter summary.');
    $total=arm_mix_validate_rows($p['facts']);
    if(isset($p['sku_split_version'])){
        if($p['sku_split_version']!==1)throw new RuntimeException('Incompatible SKU summary.');
        foreach($p['facts'] as $row)foreach(['sku_positive','sku_negative','sku_neutral','sku_invalid_rows'] as $field)if(!array_key_exists($field,$row))throw new RuntimeException('Missing prepared SKU split.');
    }
    if(!is_array($p['raw_companies'])||count($p['raw_companies'])>1000)throw new RuntimeException('Invalid filter Company sources.');
    $seen=[];$count=0;foreach($p['raw_companies'] as $row){if(!is_string($row['source_value']??null)||strlen($row['source_value'])>512||isset($seen[$row['source_value']]))throw new RuntimeException('Invalid filter Company source.');
        $seen[$row['source_value']]=true;$count+=arm_dims_count($row['records']??null);
    }
    if($count!==$total)throw new RuntimeException('Filter Company sources do not reconcile.');return $total;
}
function arm_mix_sets($f)
{
    $sets=[];foreach(['companies'=>'company_label','businessGroups'=>'business_group','categories'=>'category_label',
        'locations'=>'location_key','warehouses'=>'warehouse_key','reasons'=>'reason_key','types'=>'type_key','sources'=>'source_key','recordTypes'=>'record_type_key'] as $filter=>$key){
        $sets[$key]=array_fill_keys($f[$filter]??[],true);
    }
    $sets['quality_key']=in_array($f['quality']??'',['VALID','WARNING','UNMAPPED','ERROR'],true)?[$f['quality']=>true]:[];
    return $sets;
}
function arm_mix_add(&$target, $key, $row, $units, $monthly = false, $type = false)
{
    if (!isset($target[$key])) {
        $target[$key] = $monthly
            ? ['report_month' => intval($key), 'records' => 0]
            : ['label' => $key, 'records' => 0];
    }

    $r =& $target[$key];
    $r['records'] += intval($row['records']);

    $counts = $monthly
        ? ['numeric_amount_rows', 'numeric_qty_rows', 'warnings', 'errors']
        : ($type ? ['blank_qty_rows'] : ['numeric_qty_rows']);

    foreach ($counts as $field) {
        $r[$field] = intval($r[$field] ?? 0) + intval($row[$field]);
    }

    $fields = $type
        ? ['qty_net', 'sku_total']
        : ['amount_positive', 'amount_negative', 'qty_positive', 'qty_negative', 'sku_total'];

    foreach ($fields as $field) {
        $r[$field] = ail_controls_add_units($r[$field] ?? '0', $units[$field]);
    }

    unset($r);
}
function arm_mix_finish($rows,$monthly=false,$type=false,$quantity=false)
{
    foreach($rows as &$r){
        if($type){
            $r['qty_total']=ail_controls_decimal($r['qty_net']);
            $r['sku_total']=ail_controls_decimal($r['sku_total']??'0');
            unset($r['qty_net']);
            continue;
        }
        foreach(['amount','qty'] as $prefix){$net=ail_controls_add_units($r[$prefix.'_positive'],$r[$prefix.'_negative']);
            $r[$prefix.'_net']=ail_controls_decimal($net);$r[$prefix.'_positive']=ail_controls_decimal($r[$prefix.'_positive']);$r[$prefix.'_negative']=ail_controls_decimal($r[$prefix.'_negative']);
        }
        if($monthly){$r['sku_total']=ail_controls_decimal($r['sku_total']);$r['qty_total']=$r['qty_net'];}
        else{
            $r['sku_total']=ail_controls_decimal($r['sku_total']??'0');
            $r['amount_total']=$r['amount_net'];
            $r['qty_total']=$r['qty_net'];
            $prefix=$quantity?'qty':'amount';
            $r['total']=$r[$prefix.'_net'];
            $r['positive']=$r[$prefix.'_positive'];
            $r['negative']=$r[$prefix.'_negative'];
        }
    }unset($r);
    if(!$monthly&&!$type)usort($rows,function($a,$b){return abs((float)$b['total'])<=>abs((float)$a['total'])?:intval($b['records'])<=>intval($a['records'])?:strcmp($a['label'],$b['label']);});
    return array_values($rows);
}
function arm_mix_collect($packs,$f,$catalog,$workspace='all',$alreadyFiltered=false)
{
    $needed=['overview'=>['allLocations','companyTotals','categoryTotals','businessGroupTotals','allReasons','allTypes'],
        'trends'=>[],'location_company'=>['allLocations','companyTotals','businessGroupTotals'],
        'analysis'=>['allReasons','allTypes','categoryTotals'],'management'=>['warehouseTotals','sourceTotals']];
    $analysisPeriods=[];$companyPeriods=[];$groupPeriods=[];$breakdownPeriods=[];$monthly=[];$types=[];$breakdowns=[];$categories=[];$sets=arm_mix_sets($f);$months=array_fill_keys($f['months']??[],true);
    $keys=['allLocations'=>'location_key','companyTotals'=>'company_label','categoryTotals'=>'category_label','businessGroupTotals'=>'business_group',
        'allReasons'=>'reason_key','allTypes'=>'type_key','warehouseTotals'=>'warehouse_key','sourceTotals'=>'source_key'];
    $needed=$needed[$workspace]??array_keys($keys);
    $shares=['total'=>0,'counts'=>[]];
    $skuReady=true;$skuUnits=['positive'=>'0','negative'=>'0','neutral'=>'0'];$skuInvalid=0;
    foreach($packs as $p){
        // Check the whole pack, including empty/filtered-out years, before claiming complete SKU totals.
        if(($p['sku_split_version']??null)!==1)$skuReady=false;
        foreach($p['facts'] as $row){
        $categories[$row['category_label']]=true;
        if(!$alreadyFiltered){
            if($months&&!isset($months[intval($row['report_month'])?:-1]))continue;$match=true;
            foreach($sets as $key=>$selected)if($selected&&!isset($selected[arm_canon($row[$key])])){$match=false;break;}
            if(!$match)continue;
        }
        foreach($skuUnits as $name=>$value){
            if(!array_key_exists('sku_'.$name,$row))$skuReady=false;
            else $skuUnits[$name]=ail_controls_add_units($value,arm_dims_decimal($row['sku_'.$name]));
        }
        if(!array_key_exists('sku_invalid_rows',$row))$skuReady=false;
        else $skuInvalid+=intval($row['sku_invalid_rows']);
        $n=intval($row['records']);$shares['total']+=$n;
        $values=['years'=>$p['year'],'months'=>intval($row['report_month'])?:-1,
            'quarters'=>intval($row['report_month'])?intval(ceil(intval($row['report_month'])/3)):0,
            'companies'=>$row['company_label'],'business_groups'=>$row['business_group'],'categories'=>$row['category_label']];
        foreach(['locations'=>'location_key','warehouses'=>'warehouse_key','reasons'=>'reason_key','types'=>'type_key',
            'sources'=>'source_key','record_types'=>'record_type_key','quality'=>'quality_key'] as $filter=>$key)$values[$filter]=arm_canon($row[$key]);
        foreach($values as $filter=>$value)$shares['counts'][$filter][$value]=($shares['counts'][$filter][$value]??0)+$n;
        $units=[];foreach(['amount_positive','amount_negative','qty_positive','qty_negative','qty_net','sku_total'] as $field)$units[$field]=arm_dims_decimal($row[$field]);
        arm_mix_add($monthly,intval($row['report_month']),$row,$units,true);
        if($workspace==='location_company'){ $m=intval($row['report_month']);if(!isset($companyPeriods[$m]))$companyPeriods[$m]=[];arm_mix_add($companyPeriods[$m],trim($row['company_label'])?:'UNMAPPED',$row,$units); }
        // V2.604: SW/Ocampos by month, so its panel can offer Monthly / Quarterly and period selection.
        if($workspace==='overview'||$workspace==='location_company'||$workspace==='all'){$m=intval($row['report_month']);if(!isset($groupPeriods[$m]))$groupPeriods[$m]=[];arm_mix_add($groupPeriods[$m],trim($row['business_group'])?:'UNMAPPED',$row,$units);}
        if($workspace==='analysis')foreach(['reason'=>'reason_key','category'=>'category_label'] as $domain=>$field){$m=intval($row['report_month']);if(!isset($analysisPeriods[$domain][$m]))$analysisPeriods[$domain][$m]=[];arm_mix_add($analysisPeriods[$domain][$m],trim($row[$field])?:'UNMAPPED',$row,$units);}
        if($workspace==='overview'||$workspace==='all')arm_mix_add($types,trim($row['record_type_key'])?:'SYSTEM / LEGACY ENTRY',$row,$units,false,true);
        foreach($needed as $name){$label=trim($row[$keys[$name]])?:'UNMAPPED';if(!isset($breakdowns[$name]))$breakdowns[$name]=[];arm_mix_add($breakdowns[$name],$label,$row,$units);
            // V2.614: the same groups by month, so Locations / Warehouse / Source get Monthly and Quarterly like every other chart.
            if(in_array($name,['allLocations','warehouseTotals','sourceTotals'],true)){$bm=intval($row['report_month']);if(!isset($breakdownPeriods[$name][$bm]))$breakdownPeriods[$name][$bm]=[];arm_mix_add($breakdownPeriods[$name][$bm],$label,$row,$units);}}
    }unset($row,$p);}
    ksort($monthly);$monthly=arm_mix_finish($monthly,true);$amount=0;$qty=0;foreach($monthly as $r){$amount+=$r['numeric_amount_rows'];$qty+=$r['numeric_qty_rows'];}$quantity=$amount===0&&$qty>0;
    foreach($keys as $name=>$key)$breakdowns[$name]=arm_mix_finish($breakdowns[$name]??[],false,false,$quantity);
    $categories=array_keys($categories);sort($categories);
    $skuMovements=null;
    if($skuReady&&$skuInvalid===0){$skuMovements=[];foreach($skuUnits as $name=>$value)$skuMovements[$name]=ail_controls_decimal($value);}
    foreach($groupPeriods as &$groupPeriod)$groupPeriod=arm_mix_finish($groupPeriod,false,false,$quantity);unset($groupPeriod);
    foreach($breakdownPeriods as &$bdName){foreach($bdName as &$bdMonth)$bdMonth=arm_mix_finish($bdMonth,false,false,$quantity);unset($bdMonth);}unset($bdName);
    foreach($companyPeriods as &$companyPeriod)$companyPeriod=arm_mix_finish($companyPeriod,false,false,$quantity);unset($companyPeriod);
    foreach($analysisPeriods as &$domainPeriods){foreach($domainPeriods as &$periodRows)$periodRows=arm_mix_finish($periodRows,false,false,$quantity);unset($periodRows);}unset($domainPeriods);
    return ['analysis_periods'=>$analysisPeriods,'company_periods'=>$companyPeriods,'group_periods'=>$groupPeriods,'breakdown_periods'=>$breakdownPeriods,'sku_movements'=>$skuMovements,'sku_invalid_rows'=>$skuInvalid,'monthly'=>$monthly,'types'=>arm_mix_finish($types,false,true),'breakdowns'=>$breakdowns,'category_options'=>$categories,'record_shares'=>$shares];
}
function arm_mix_query_rows($conn,$sql)
{
    // Small exact-filter cache entries reuse the installed revision store without its 5-second lock.
    $cache=false;$revision=null;$key=arm_q($conn,hash('sha256','V2.472|'.$sql));
    try{$cache=arm_perf_ready($conn);if($cache){$revision=arm_perf_revision($conn);
        $hit=arm_dims_rows($conn,"SELECT c.payload_json FROM audit_adjustment_perf_cache c JOIN audit_adjustment_perf_state s ON s.id=1 AND s.revision=c.revision WHERE c.cache_key={$key} AND c.expires_at>NOW() AND OCTET_LENGTH(c.payload_json)<=1048576 LIMIT 1",1);
        if($hit){$rows=json_decode($hit[0]['payload_json'],true);if(is_array($rows)&&count($rows)<=1000){arm_mix_validate_rows($rows);return $rows;}}
    }}catch(Throwable $e){$cache=false;}
    $r=mysqli_query($conn,$sql.' LIMIT 16001');if(!$r)throw new RuntimeException('Filtered report could not be read.');
    try{$rows=[];while(($row=mysqli_fetch_assoc($r))!==null&&$row!==false){if(count($rows)>=16000)throw new ArmMixLimitException('Filtered summary exceeds the group limit.');$rows[]=$row;}
        if($row===false)throw new RuntimeException('Filtered report read was incomplete.');
    }finally{mysqli_free_result($r);}
    arm_mix_validate_rows($rows);$json=json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($cache&&$revision!==null&&$json!==false&&strlen($json)<=1048576&&count($rows)<=1000){try{
        $rev=arm_q($conn,$revision);mysqli_query($conn,"DELETE FROM audit_adjustment_perf_cache WHERE expires_at<=NOW() OR revision<>{$rev}");
        $count=arm_dims_rows($conn,'SELECT COUNT(*) n FROM audit_adjustment_perf_cache',1);if(intval($count[0]['n']??0)>=128)mysqli_query($conn,'DELETE FROM audit_adjustment_perf_cache ORDER BY created_at ASC LIMIT 1');
        $payload=arm_q($conn,$json);mysqli_query($conn,"INSERT INTO audit_adjustment_perf_cache (cache_key,revision,payload_json,expires_at,created_at) SELECT {$key},s.revision,{$payload},DATE_ADD(NOW(),INTERVAL 1 HOUR),NOW() FROM audit_adjustment_perf_state s WHERE s.id=1 AND s.revision={$rev} ON DUPLICATE KEY UPDATE revision=VALUES(revision),payload_json=VALUES(payload_json),expires_at=VALUES(expires_at),created_at=VALUES(created_at)");
    }catch(Throwable $e){/* A cache write failure cannot alter the successfully read result. */}}
    return $rows;
}
function arm_mix_live_bundle($conn,$f,$catalog,$workspace='all')
{
    $revision=arm_perf_revision($conn);
    $packs=(function()use($conn,$f,$catalog){foreach($f['years'] as $year){$where=implode(' AND ',$f['w']).' AND r.report_year='.intval($year);
        yield ['year'=>$year,'sku_split_version'=>1,'facts'=>arm_mix_query_rows($conn,arm_mix_sql($conn,$where,$catalog))];}})();
    try{$bundle=arm_mix_collect($packs,$f,$catalog,$workspace,true);
    }catch(ArmMixLimitException $e){return null;}
    if($revision!==null&&arm_perf_revision($conn)!==$revision)throw new RuntimeException('Report data changed during filtering. Reload and apply the filters again.');
    return $bundle;
}

function arm_mix_percent($count,$total){return $total>0?number_format(100*intval($count)/intval($total),2).'%':'0.00%';}
// V2.596: Filter options show the plain value. Audit reads the shares from the dashboard panels,
// so the per-option percentage only made the lists harder to scan. Record shares are still
// computed by the prepared summary and remain available to other callers.
function arm_mix_option_labels($name,$options,$shares,$years=[])
{
    return $options;
}
function arm_mix_record_display($count,$total){return number_format(intval($count)).' ('.arm_mix_percent($count,$total).')';}
