<?php
/* V2.695: Directory/dashboard viewing state and calendar durations. Employee data is never list context. */
require_once __DIR__.'/dashboard_prefs.php';

function adir_today(): string { static $today;return $today??($today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d')); }
function adir_calendar_date($value): ?DateTimeImmutable {
    if(!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)||substr($value,0,4)==='0000')return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Manila'));
    return $d&&$d->format('Y-m-d')===$value?$d:null;
}
function adir_employment_errors(array $d): array {
    $errors=[];$h=adir_calendar_date($d['date_hired']??null);$today=adir_today();
    if($h&&$h->format('Y-m-d')>$today)$errors[]='Date Hired cannot be in the future.';
    foreach(['resignation_date'=>'Resignation Date','transfer_date'=>'Transfer Date','awol_date'=>'AWOL Date','termination_date'=>'Termination Date']as $f=>$label){
        $event=adir_calendar_date($d[$f]??null);
        if(!empty($d[$f])&&!$event){$errors[]=$label.' is invalid.';continue;}
        if($event&&$event->format('Y-m-d')>$today)$errors[]=$label.' cannot be in the future.';
        if($event&&$h&&$event<$h)$errors[]=$label.' cannot be before Date Hired.';
    }
    return $errors;
}
function adir_elapsed($start,$end,?string $today=null): ?array {
    $a=adir_calendar_date($start);$b=adir_calendar_date($end);$today=$today??adir_today();
    if(!$a||!$b||$b<$a||$end>$today)return null;
    $i=$a->diff($b);$parts=[];
    foreach(['y'=>'year','m'=>'month','d'=>'day']as $k=>$label)if($i->$k)$parts[]=$i->$k.' '.$label.($i->$k===1?'':'s');
    return ['days'=>(int)$i->days,'text'=>$parts?implode(', ',$parts):'0 days'];
}
function adir_durations(array $r,?string $today=null): array {
    $today=$today??adir_today();$h=$r['date_hired']??null;
    if($r['status']==='ACTIVE')return ['Current Tenure'=>adir_elapsed($h,$today,$today)];
    $event=$r[$r['status']==='RESIGN'?'resignation_date':'transfer_date']??null;
    $ordered=!(adir_calendar_date($h)&&adir_calendar_date($event)&&$event<$h);
    if($r['status']==='RESIGN')return ['Service Duration'=>adir_elapsed($h,$event,$today),'Days Since Resignation'=>$ordered?adir_elapsed($event,$today,$today):null];
    if($r['status']==='TRANSFER')return ['Service Before Transfer'=>adir_elapsed($h,$event,$today),'Days Since Transfer'=>$ordered?adir_elapsed($event,$today,$today):null];
    if(in_array($r['status'],['AWOL','TERMINATED'],true))return ['Service Duration'=>adir_elapsed($h,$r[adir_end_field($r['status'])]??null,$today)];
    return [];
}
function adir_duration_value(string $label,?array $value): string {
    if($value===null)return 'Not available';
    $days=number_format($value['days']).($value['days']===1?' day':' days');
    return strpos($label,'Days Since')===0?$days:($value['text']===$days?$days:$value['text'].' ('.$days.')');
}
function adir_display_date($value): string {return adir_calendar_date($value)?adir_date_text($value):'Not available';}
function adir_sort_options(): array {return ['code_asc'=>'Employee Code: Lowest to Highest','code_desc'=>'Employee Code: Highest to Lowest','name_asc'=>'Name: A to Z','name_desc'=>'Name: Z to A'];}
function adir_filter_defaults(): array {return ['q'=>'','status'=>'ACTIVE','position'=>'','hired_from'=>'','hired_to'=>'','sort'=>'code_asc','layout'=>'grid'];}
function adir_filters(array $raw): array {
    $f=adir_filter_defaults();$errors=[];
    foreach($f as $k=>$default){if(isset($raw[$k])&&!is_scalar($raw[$k])){$errors[]='Invalid filter value.';continue;}$f[$k]=trim((string)($raw[$k]??$default));}
    if(!in_array($f['layout'],['grid','table'],true))$f['layout']='grid';
    $f['q']=mb_substr($f['q'],0,80);$f['position']=mb_substr($f['position'],0,80);$f['status']=strtoupper($f['status']);
    if(!array_key_exists($f['sort'],adir_sort_options())){$errors[]='Choose a valid Sort By option.';$f['sort']='code_asc';}
    if(!in_array($f['status'],['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER','ALL'],true)){$errors[]='Choose a valid Status.';$f['status']='ACTIVE';}
    foreach(['hired_from'=>'Date Hired From','hired_to'=>'Date Hired To']as $k=>$label)if($f[$k]!==''&&!adir_calendar_date($f[$k]))$errors[]=$label.' is invalid.';
    if(!$errors&&$f['hired_from']!==''&&$f['hired_to']!==''&&$f['hired_from']>$f['hired_to'])$errors[]='Date Hired From must be on or before Date Hired To.';
    return [$f,$errors];
}
function adir_filter_state($conn,int $userId,array $get,bool $persist=true): array {
    $key='ordesk.'.adir_t('directory').'.filters.v1';
    $saved=json_decode(dpref_load($conn,$userId)[$key]??'{}',true);
    [$saved,$bad]=adir_filters(is_array($saved)?$saved:[]);if($bad)$saved=adir_filter_defaults();
    $explicit=(string)($get['filters']??'')==='1';
    foreach(array_keys(adir_filter_defaults())as $k)if(array_key_exists($k,$get))$explicit=true;
    // Partial dashboard links override only supplied keys. Forms supply the complete context.
    [$f,$errors]=adir_filters(($get['reset_filters']??'')==='1'?adir_filter_defaults():($explicit?array_replace($saved,array_intersect_key($get,adir_filter_defaults())):$saved));
    $ok=true;
    if($persist&&!$errors&&($explicit||($get['reset_filters']??'')==='1'))$ok=dpref_save($conn,$userId,adir_profile()['prefs_key'],$key,json_encode($f,JSON_THROW_ON_ERROR));
    return [$f,$errors,$ok];
}
function adir_list_params(array $filters,int $page=1): array {return ['view'=>'list','filters'=>'1']+$filters+['page'=>max(1,$page)];}
function adir_url(array $params): string {return adir_profile()['route'].'?'.http_build_query($params);}
function adir_return_context($raw,array $fallback): array {
    // A query only, never a URL/path. Whitelist all destination and filter keys.
    if(!is_string($raw)||strlen($raw)>2000||preg_match('/[\r\n#]/',$raw))return $fallback;
    parse_str($raw,$p);if(($p['view']??'')!=='list'||array_diff(array_keys($p),array_merge(['view','filters','page'],array_keys(adir_filter_defaults()))))return $fallback;
    [$f,$errors]=adir_filters($p);if($errors)return $fallback;
    $page=filter_var($p['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
    return $page===false?$fallback:adir_list_params($f,$page);
}
function adir_where(array $f): array {
    $w=[];$v=[];
    if($f['status']!=='ALL'){$w[]='status=?';$v[]=$f['status'];}
    if($f['position']==='__unassigned__')$w[]="COALESCE(TRIM(position),'')=''";
    elseif($f['position']!==''){$w[]='position=?';$v[]=$f['position'];}
    foreach(['hired_from'=>'>=','hired_to'=>'<=']as $k=>$op)if($f[$k]!==''){$w[]='date_hired '.$op.' ?';$v[]=$f[$k];}
    if($f['hired_from']!==''||$f['hired_to']!=='')$w[]="date_hired IS NOT NULL AND date_hired<>'0000-00-00'";
    if($f['q']!==''){
        $like='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$f['q']).'%';
        $cols=['employee_code','full_name','mobile_number','mobile_original','personal_email','company_email','present_address','permanent_address'];
        $w[]='('.implode(' OR ',array_map(fn($c)=>$c.' LIKE ?',$cols)).')';foreach($cols as $c)$v[]=$like;
    }
    return [$w?' WHERE '.implode(' AND ',$w):'',$v];
}
function adir_filtered_rows($conn,array $f,?int $limit=null,int $offset=0): array {
    [$where,$values]=adir_where($f);
    return aper_query($conn,'SELECT * FROM '.adir_t('directory').''.$where.' ORDER BY '.adir_order_sql($f['sort']??'code_asc').($limit===null?'':' LIMIT '.max(1,$limit).' OFFSET '.max(0,$offset)),$values);
}
function adir_order_sql(string $sort): string {
    // Only literal allowlisted SQL. Digit length/value avoids casts, overflow and loss of leading zeros.
    if($sort==='name_asc')return 'full_name ASC,id ASC';
    if($sort==='name_desc')return 'full_name DESC,id ASC';
    $direction=$sort==='code_desc'?'DESC':'ASC';
    $numeric="employee_code REGEXP '^[0-9]+$'";$digits="TRIM(LEADING '0' FROM employee_code)";
    return "CASE WHEN $numeric THEN 0 ELSE 1 END ASC,CASE WHEN $numeric THEN CHAR_LENGTH($digits) END $direction,CAST(CASE WHEN $numeric THEN $digits END AS BINARY) $direction,CAST(employee_code AS BINARY) $direction,id ASC";
}
function adir_filtered_page($conn,array $f,int $requested,int $size=50): array {
    [$where,$values]=adir_where($f);$total=(int)aper_query($conn,'SELECT COUNT(*) n FROM '.adir_t('directory').''.$where,$values)[0]['n'];
    $pages=max(1,(int)ceil($total/$size));$page=min(max(1,$requested),$pages);
    return ['rows'=>adir_filtered_rows($conn,$f,$size,($page-1)*$size),'total'=>$total,'pages'=>$pages,'page'=>$page,'size'=>$size];
}
function adir_duration_summary(array $records,?string $today=null): array {
    $groups=['Current Tenure'=>['status'=>'ACTIVE','days'=>[]],'Service Duration'=>['status'=>'RESIGN','days'=>[]],'Days Since Resignation'=>['status'=>'RESIGN','days'=>[]],'Service Before Transfer'=>['status'=>'TRANSFER','days'=>[]],'Days Since Transfer'=>['status'=>'TRANSFER','days'=>[]]];
    foreach($records as $r)foreach(adir_durations($r,$today)as $label=>$value)if($value!==null)$groups[$label]['days'][]=$value['days'];
    $out=[];foreach($groups as $label=>$g){$n=count($g['days']);$out[]=['label'=>$label,'population'=>$g['status'],'average'=>$n?number_format(array_sum($g['days'])/$n,1).' days':'Not available','included'=>$n];}return $out;
}

/* V2.695: dashboard scope is independent of the Directory's saved status/search. */
function adir_metric_options(): array {return ['tenure'=>['Current Tenure','ACTIVE',null],'service'=>['Service Duration','RESIGN','resignation_date'],'since_resignation'=>['Days Since Resignation','RESIGN','resignation_date'],'before_transfer'=>['Service Before Transfer','TRANSFER','transfer_date'],'since_transfer'=>['Days Since Transfer','TRANSFER','transfer_date']];}
function adir_duration_sorts(): array {return ['longest'=>'Longest First','shortest'=>'Shortest First','code'=>'Employee Code','name'=>'Name'];}
function adir_dashboard_defaults(): array {return ['position'=>'','hired_from'=>'','hired_to'=>'','duration_metric'=>'tenure','duration_sort'=>'longest','detail_view'=>'summary'];}
function adir_dashboard_state($conn,int $userId,array $get,bool $persist=true): array {
    $defaults=adir_dashboard_defaults();$key='ordesk.'.adir_t('directory').'.dashboard.v1';
    $saved=json_decode(dpref_load($conn,$userId)[$key]??'{}',true);
    $state=array_replace($defaults,is_array($saved)?array_intersect_key($saved,$defaults):[]);
    $explicit=(($get['dashboard_filters']??'')==='1')||count(array_intersect_key($get,$defaults))>0;
    if(($get['reset_dashboard']??'')==='1')$state=$defaults;
    elseif($explicit)$state=array_replace($state,array_intersect_key($get,$defaults));
    $errors=[];
    foreach($state as $k=>$value){if(!is_scalar($value)){$errors[]='Invalid dashboard control.';$state[$k]=$defaults[$k];}else $state[$k]=trim((string)$value);}
    [$scope,$filterErrors]=adir_filters(array_replace(adir_filter_defaults(),['status'=>'ALL'],array_intersect_key($state,['position'=>1,'hired_from'=>1,'hired_to'=>1])));
    $errors=array_merge($errors,$filterErrors);$state['position']=$scope['position'];
    foreach(['duration_metric'=>adir_metric_options(),'duration_sort'=>adir_duration_sorts(),'detail_view'=>array_fill_keys(['summary','all','included','excluded'],true)]as $k=>$options)
        if(!isset($options[$state[$k]])){$errors[]='Choose a valid dashboard control.';$state[$k]=$defaults[$k];}
    $ok=true;
    if($persist&&!$errors&&($explicit||($get['reset_dashboard']??'')==='1'))$ok=dpref_save($conn,$userId,adir_profile()['prefs_key'],$key,json_encode($state,JSON_THROW_ON_ERROR));
    return [$state,$errors,$ok,$scope];
}
function adir_dashboard_url(array $state,array $changes=[]): string {return adir_url(['view'=>'dashboard','dashboard_filters'=>'1']+array_replace($state,$changes));}
function adir_scope_text(array $scope): string {
    $parts=[$scope['position']==='__unassigned__'?'Not Assigned':($scope['position']?:'All Positions')];
    if($scope['hired_from']!=='')$parts[]='Hired from '.adir_date_text($scope['hired_from']);
    if($scope['hired_to']!=='')$parts[]='Hired to '.adir_date_text($scope['hired_to']);
    return implode(' · ',$parts);
}
function adir_duration_reason(array $r,string $metric,?string $today=null): string {
    $today=$today??adir_today();[,,$event]=adir_metric_options()[$metric];$since=strpos($metric,'since_')===0;
    $fields=$since?[$event]:array_filter(['date_hired',$event]);
    $labels=['date_hired'=>'Date Hired','resignation_date'=>'Resignation Date','transfer_date'=>'Transfer Date'];
    foreach($fields as $f){if(empty($r[$f])||$r[$f]==='0000-00-00')return 'Missing '.$labels[$f].'.';if(!adir_calendar_date($r[$f]))return 'Invalid '.$labels[$f].'.';if($r[$f]>$today)return $labels[$f].' is in the future.';}
    if($event&&adir_calendar_date($r['date_hired']??null)&&adir_calendar_date($r[$event]??null)&&$r[$event]<$r['date_hired'])return $labels[$event].' is before Date Hired.';
    return 'Invalid date range.';
}
function adir_code_compare(string $a,string $b): int {
    $an=preg_match('/^[0-9]+$/D',$a);$bn=preg_match('/^[0-9]+$/D',$b);
    if($an&&$bn){$x=ltrim($a,'0');$y=ltrim($b,'0');return (strlen($x)<=>strlen($y))?:strcmp($x,$y)?:strcmp($a,$b);}
    return $an!==$bn?($an?-1:1):strcmp($a,$b);
}
function adir_duration_details(array $records,string $metric,string $sort,?string $today=null): array {
    $today=$today??adir_today();[$label,$population,$event]=adir_metric_options()[$metric];$rows=[];$sum=0;$included=0;
    foreach($records as $r){if($r['status']!==$population)continue;$value=adir_durations($r,$today)[$label]??null;
        if($value!==null){$sum+=$value['days'];$included++;}
        $rows[]=['id'=>(int)$r['id'],'employee_code'=>$r['employee_code'],'name'=>$r['full_name'],'position'=>$r['position']?:'Not Assigned','date_hired'=>adir_calendar_date($r['date_hired']??null)?adir_date_text($r['date_hired']):'Not available','event_date'=>$event?(adir_calendar_date($r[$event]??null)?adir_date_text($r[$event]):'Not available'):adir_date_text($today),'duration'=>adir_duration_value($label,$value),'elapsed_days'=>$value['days']??null,'reason'=>$value===null?adir_duration_reason($r,$metric,$today):'Included'];
    }
    usort($rows,static function($a,$b)use($sort){
        if($sort==='name')$cmp=strnatcasecmp($a['name'],$b['name']);
        elseif($sort==='code')$cmp=adir_code_compare($a['employee_code'],$b['employee_code']);
        else $cmp=(($a['elapsed_days']===null)<=>($b['elapsed_days']===null))?:($sort==='longest'?($b['elapsed_days']<=>$a['elapsed_days']):($a['elapsed_days']<=>$b['elapsed_days']));
        return $cmp?:($a['id']<=>$b['id']);
    });
    return ['rows'=>$rows,'included'=>$included,'excluded'=>count($rows)-$included,'average'=>$included?round($sum/$included,1):null,'label'=>$label,'population'=>$population,'event'=>$event];
}
