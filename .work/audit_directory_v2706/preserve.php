<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';require __DIR__.'/../../config/database.php';
require __DIR__.'/../../helpers/audit_directory.php';
$before=json_decode(file_get_contents(__DIR__.'/before.json'),true);$out=[];
foreach($before as $table=>$old){
 $columns=implode(',',array_map(fn($c)=>'`'.$c.'`',$old['columns']));
 $rows=aper_query($conn,"SELECT $columns FROM `$table` ORDER BY 1");
 $hash=hash('sha256',json_encode($rows));
 $out[$table]=['rows'=>count($rows),'unchanged'=>$hash===$old['sha256'],'sha256'=>$hash];
 if(!$out[$table]['unchanged'])throw new RuntimeException('Unexpected source-data change: '.$table);
}
$r=['id'=>1,'employee_code'=>'T','full_name'=>'Test','position'=>'','status'=>'TERMINATED','date_hired'=>'2025-01-01','termination_date'=>'2026-03-01'];
if(adir_tenure_records([$r],'2026-01-01')[0]['days']!==365)throw new RuntimeException('As-of cap mismatch');
$r['termination_date']='2099-01-01';if(adir_tenure_records([$r],adir_today())[0]['days']!==null)throw new RuntimeException('Future separation must be unavailable');
file_put_contents(__DIR__.'/preservation.json',json_encode(['status'=>'PASS','tables'=>$out,'additional_tenure_checks'=>2],JSON_PRETTY_PRINT));
echo json_encode(['status'=>'PASS','unchanged_source_tables'=>count($out),'original_directory_rows'=>$out['audit_directory']['rows'],'tenure_corrections'=>2]),PHP_EOL;
