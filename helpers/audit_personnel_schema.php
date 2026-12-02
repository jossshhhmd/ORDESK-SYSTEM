<?php
/* V2.689: actual required schema checks; no DDL on requests. V2.965: per directory profile. */ require_once __DIR__.'/personnel_directory_profile.php';
function aper_schema_ready($conn) {
 $p=adir_profile();$T=$p['tables'];static $ready=[];$key=spl_object_id($conn).':'.$p['key'];if(array_key_exists($key,$ready))return $ready[$key];
 $required=aper_schema_map($T,json_decode('{"audit_directory": ["id", "employee_code", "full_name", "birth_date", "mobile_number", "mobile_original", "permanent_address", "present_address", "date_hired", "personal_email", "company_email", "status", "status_remarks", "resignation_date", "source", "created_by", "created_by_name", "updated_by", "updated_by_name", "created_at", "updated_at", "position", "job_assignment", "educational_attainment"], "users": ["employee_code"], "audit_personnel_links": ["employee_id", "user_id", "access_epoch", "linked_by", "linked_at"], "audit_cal_personnel_assignments": ["inventory_id", "kind", "employee_id", "name_snapshot"], "audit_personnel_schema": ["version", "installed_at"]}',true));
 $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".implode("','",array_keys($required))."')");
 if(!$r)return $ready[$key]=false;$found=[];while($c=mysqli_fetch_assoc($r))$found[$c['TABLE_NAME']][$c['COLUMN_NAME']]=$c;
 foreach($required as $t=>$cols)foreach($cols as $c)if(!isset($found[$t][$c]))return $ready[$key]=false;
 $remarks=$found[$T['directory']]['status_remarks'];if(!in_array($remarks['DATA_TYPE'],['text','mediumtext','longtext'],true)&&(int)$remarks['CHARACTER_MAXIMUM_LENGTH']<1000)return $ready[$key]=false;
 $sizes=aper_schema_map($T,json_decode('{"audit_directory": {"employee_code": 40, "full_name": 160, "status": 8, "position": 80, "job_assignment": 40}, "users": {"employee_code": 40}, "audit_cal_personnel_assignments": {"kind": 12, "name_snapshot": 160}}',true));
 foreach($sizes as $t=>$cols)foreach($cols as $c=>$size)if((int)$found[$t][$c]['CHARACTER_MAXIMUM_LENGTH']<$size)return $ready[$key]=false;
 $indexes=aper_schema_map($T,json_decode('{"audit_directory": {"PRIMARY": ["id"], "uq_adir_code": ["employee_code"], "idx_adir_status": ["status", "full_name"]}, "users": {"uq_personnel_employee_code": ["employee_code"]}, "audit_personnel_links": {"PRIMARY": ["employee_id"], "uq_personnel_user": ["user_id"]}, "audit_cal_personnel_assignments": {"PRIMARY": ["inventory_id", "kind", "employee_id"], "idx_roster_employee": ["employee_id"]}, "audit_personnel_schema": {"PRIMARY": ["version"]}}',true));
 foreach($indexes as $t=>$names){
  $r=mysqli_query($conn,"SHOW INDEX FROM `$t`");if(!$r)return $ready[$key]=false;$actual=[];
  while($i=mysqli_fetch_assoc($r))$actual[$i['Key_name']][(int)$i['Seq_in_index']]=$i;
  foreach($names as $name=>$cols){if(count($actual[$name]??[])!==count($cols))return $ready[$key]=false;
   foreach($cols as $n=>$col){$i=$actual[$name][$n+1]??null;if(!$i||$i['Column_name']!==$col||$i['Sub_part']!==null)return $ready[$key]=false;
    if(($name==='PRIMARY'||strpos($name,'uq_')===0)&&(int)$i['Non_unique']!==0)return $ready[$key]=false;
   }
  }
 }
 $r=mysqli_query($conn,'SELECT version FROM `'.$T['schema'].'` WHERE version='.(int)$p['schema_version']);return $ready[$key]=$r&&mysqli_num_rows($r)>0;
}
// Audit table names in the lists above -> current profile tables (code constants); no roster table = not checked.
function aper_schema_map(array $T,array $list) {
 $map=['audit_directory'=>$T['directory'],'users'=>'users','audit_personnel_links'=>$T['links'],'audit_cal_personnel_assignments'=>$T['roster'],'audit_personnel_schema'=>$T['schema']];
 $out=[];foreach($list as $t=>$v)if(!empty($map[$t]))$out[$map[$t]]=$v;return $out;
}
