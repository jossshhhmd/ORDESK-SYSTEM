<?php
/* V2.804: employee-keyed instructions; caller owns authorization and transaction. */
/* V2.830: H.O. Department -> Section offered in the form; codes fit section_code VARCHAR(8). */
function aci_departments() { return [
    'Finance'=>['FIN_AUD'=>'Audit','FIN_ACC'=>'Accounting','FIN_CASH'=>'Cash Management','FIN_BILL'=>'Billing'],
    'Manpower Planning'=>['MP_MIS'=>'MIS','MP_PMBBD'=>'PMBBD','MP_ADMIN'=>'Admin'],
    'Stock Management'=>['SM_SW'=>'SW SM','SM_OCA'=>'Ocampos SM','PR_SW'=>'Prod SW','PR_OCA'=>'Prod Ocampos'],
    'Online and Marketing Department'=>['OM_CRE'=>'Online Creatives','OM_RET'=>'Retail Marketing','OM_DIG'=>'Digital Marketing'],
]; }
function aci_reasons() { return ['TO'=>'T.O (Turn Over)','PI'=>'Product Inventory','BS'=>'Borrowed (Support)','SAR'=>'Special Audit Request','OTH'=>'Other']; }
/* Active sections first, then legacy labels (read-only: old records and corrections keep them). */
function aci_active_sections() { $out=[];foreach(aci_departments() as $dept=>$list)foreach($list as $code=>$label)$out[$code]=$dept.' · '.$label;return $out; }
function aci_sections() { return aci_active_sections()+['SM_OFJI'=>'SM OFJI','SW_PROD'=>'SW PROD','ALL'=>'All sections','MULTI'=>'Multiple sections']; }
function aci_retry_instructions($raw) {
    $out=[];
    if(is_array($raw))foreach($raw as $id=>$text)if(ctype_digit((string)$id)&&is_string($text))$out[$id]=mb_substr($text,0,4000);
    return $out;
}
function aci_retry_post(array $post) {
    $out=[];
    foreach(['entry_id','year','branch_code','area','company','outlet_type','inventory_date','inventory_end_date','month_no','inventory_type','closed_report_date','remarks','assignment_flow','convert_activity','source_kind','source_id','revision','activity_date','employee_id','activity_text','instruction_remarks'] as $key)if(isset($post[$key])&&is_string($post[$key]))$out[$key]=mb_substr($post[$key],0,$key==='activity_text'?65535:4000);
    $out['staff_ids']=array_values(array_filter((array)($post['staff_ids']??[]),fn($id)=>is_string($id)&&ctype_digit($id)));
    $out['instructions']=aci_retry_instructions($post['instructions']??[]);
    $out['duties']=[];
    if(is_array($post['duties']??null))foreach($post['duties'] as $id=>$value)if(ctype_digit((string)$id)&&in_array($value,['both','physical','reporting'],true))$out['duties'][$id]=$value;
    return $out;
}
function aci_notice() { return 'Assignment instructions setup is incomplete. Back up the selected database and apply migrations/audit_calendar_assignment_instructions.sql; verify its columns, InnoDB engine and indexes.'; }
function aci_ready($conn) {
    $table=aper_query($conn,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_assignment_instructions'");
    if(!$table)return false;
    if($table[0]['ENGINE']!=='InnoDB')throw new RuntimeException(aci_notice(),503);
    $columns=array_column(aper_query($conn,"SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_assignment_instructions'"),null,'COLUMN_NAME');
    foreach(['source_kind'=>['varchar',9],'source_id'=>['int',0],'employee_id'=>['int',0],'section_code'=>['varchar',8],'remarks'=>['text',65535],'created_actor_id'=>['int',0],'created_effective_id'=>['int',0],'updated_actor_id'=>['int',0],'updated_effective_id'=>['int',0],'created_at'=>['timestamp',0],'updated_at'=>['timestamp',0]] as $name=>[$type,$length]) {
        $c=$columns[$name]??[];
        if(($c['DATA_TYPE']??'')!==$type||($c['IS_NULLABLE']??'')!=='NO'||(int)($c['CHARACTER_MAXIMUM_LENGTH']??0)<$length)throw new RuntimeException(aci_notice(),503);
    }
    foreach(['created_at','updated_at'] as $name)if(stripos((string)$columns[$name]['COLUMN_DEFAULT'],'current_timestamp')===false)throw new RuntimeException(aci_notice(),503);
    $indexes=array_column(aper_query($conn,"SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols,SUM(SUB_PART IS NOT NULL) partials FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_assignment_instructions' GROUP BY INDEX_NAME,NON_UNIQUE"),null,'INDEX_NAME');
    foreach(['PRIMARY'=>['source_kind,source_id,employee_id',0],'idx_acai_employee'=>['employee_id,source_kind,source_id',1]] as $name=>[$cols,$unique])if(($indexes[$name]['cols']??'')!==$cols||(int)($indexes[$name]['NON_UNIQUE']??-1)!==$unique||(int)($indexes[$name]['partials']??1)!==0)throw new RuntimeException(aci_notice(),503);
    return true;
}
function aci_require_ready($conn) { if(!aci_ready($conn))throw new RuntimeException(aci_notice(),503); }
function aci_ids($raw,$limit=0) {
    if(!is_array($raw)||!$raw)throw new RuntimeException('Select one or more active personnel.',422);
    $ids=[];
    foreach($raw as $id) {
        if((!is_string($id)&&!is_int($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)||(float)$id>2147483647)throw new RuntimeException('Select valid personnel.',422);
        $ids[]=(int)$id;
    }
    $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
    if($limit&&count($ids)>$limit)throw new RuntimeException('On-site assignments allow 1-3 personnel.',422);
    return $ids;
}
function aci_instructions($raw,array $ids) {
    if(!is_array($raw))throw new RuntimeException('Enter work instructions for every selected person.',422);
    $out=[];
    foreach($raw as $id=>$text) {
        if(!in_array((int)$id,$ids,true)||(string)(int)$id!==(string)$id||!is_string($text))throw new RuntimeException('Invalid personnel instruction mapping.',422);
        $text=trim(str_replace(["\r\n","\r"],"\n",$text));
        if($text===''||mb_strlen($text)>4000||strlen($text)>65535||!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text))throw new RuntimeException('Each selected person needs valid work instructions (maximum 4,000 characters).',422);
        $out[(int)$id]=$text;
    }
    ksort($out,SORT_NUMERIC);
    if(array_keys($out)!==$ids)throw new RuntimeException('Enter work instructions for every selected person. If the team is large, ask the administrator to check PHP input limits.',422);
    return $out;
}
function aci_branch_input(array $post) {
    $ids=aci_ids($post['staff_ids']??null,3);
    $remarks=aci_instructions($post['instructions']??null,$ids);
    $duties=$post['duties']??null;
    if(!is_array($duties)||count($duties)!==count($ids))throw new RuntimeException('Choose each selected person\'s duty.',422);
    $out=['physical_ids'=>[],'reporting_ids'=>[],'instructions'=>$remarks];
    foreach($duties as $id=>$duty) {
        if(!in_array((int)$id,$ids,true)||(string)(int)$id!==(string)$id||!in_array($duty,['both','physical','reporting'],true))throw new RuntimeException('Invalid personnel duty mapping.',422);
        if($duty!=='reporting')$out['physical_ids'][]=(string)$id;
        if($duty!=='physical')$out['reporting_ids'][]=(string)$id;
    }
    return $out;
}
function aci_load($conn,$kind,array $ids,$employee=null) {
    if(!in_array($kind,['INVENTORY','NATIVE'],true))throw new LogicException('Invalid instruction source.');
    if(!$ids||!aci_ready($conn))return [];
    $ids=array_values(array_unique(array_map('intval',$ids)));
    $sql='SELECT x.* FROM audit_cal_assignment_instructions x WHERE x.source_kind=? AND x.source_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
    $params=array_merge([$kind],$ids);
    if($employee!==null){$sql.=' AND x.employee_id=?';$params[]=(int)$employee;}
    if($kind==='INVENTORY')$sql.=' AND EXISTS(SELECT 1 FROM audit_cal_personnel_assignments a WHERE a.inventory_id=x.source_id AND a.employee_id=x.employee_id)';
    $out=[];foreach(aper_query($conn,$sql,$params) as $row)$out[(int)$row['source_id']][(int)$row['employee_id']]=['section_code'=>$row['section_code'],'section'=>aci_sections()[$row['section_code']]??'','remarks'=>$row['remarks']];
    return $out;
}
function aci_save($conn,$kind,$id,array $instructions,$section,array $actor) {
    if(!in_array($kind,['INVENTORY','NATIVE'],true)||($kind==='NATIVE'?!isset(aci_sections()[$section]):$section!==''))throw new LogicException('Invalid instruction source/section.');
    if(!(int)(aper_query($conn,'SELECT @@in_transaction t')[0]['t']??0))throw new LogicException('Instructions require the schedule transaction.');
    aci_require_ready($conn);
    foreach($instructions as $employee=>$remarks)aper_query($conn,'INSERT INTO audit_cal_assignment_instructions(source_kind,source_id,employee_id,section_code,remarks,created_actor_id,created_effective_id,updated_actor_id,updated_effective_id) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE section_code=VALUES(section_code),remarks=VALUES(remarks),updated_actor_id=VALUES(updated_actor_id),updated_effective_id=VALUES(updated_effective_id),updated_at=CURRENT_TIMESTAMP',[$kind,$id,$employee,$section,$remarks,$actor['actor'],$actor['effective'],$actor['actor'],$actor['effective']]);
}
