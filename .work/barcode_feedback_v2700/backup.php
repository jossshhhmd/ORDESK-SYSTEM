<?php
require __DIR__.'/inspect.php';
$dir='C:/Users/John Joshua/.codex/private-backups/ORDESK_V2.700_'.date('Ymd_His');
if(!mkdir($dir,0700,true)) throw new RuntimeException('Backup directory failed');
$file=$dir.'/before_V2_697_setup.sql';
$command=['C:/xampp/mysql/bin/mysqldump.exe','--host='.(getenv('ORDESK_DB_HOST')?:'localhost'),'--user='.(getenv('ORDESK_DB_USER')?:'root'),'--port='.(getenv('ORDESK_DB_PORT')?:3306),'--single-transaction','--routines','--events','--triggers','--hex-blob','--default-character-set=utf8mb4','--result-file='.$file,getenv('ORDESK_DB_NAME')?:'monitoring_system'];
$env=getenv(); $env['MYSQL_PWD']=getenv('ORDESK_DB_PASS')?:'';
$p=proc_open($command,[0=>['pipe','r'],1=>['file',$dir.'/stdout.txt','w'],2=>['file',$dir.'/stderr.txt','w']],$pipes,null,$env); fclose($pipes[0]);
if(proc_close($p)!==0) throw new RuntimeException('Backup export failed; do not migrate');
$dump=file_get_contents($file);
$tables=rows($c,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
foreach($tables as $t) if(strpos($dump,'CREATE TABLE `'.$t['TABLE_NAME'].'`')===false) throw new RuntimeException('Backup table missing');
if(!preg_match('/-- Dump completed on [^\r\n]+\s*$/',$dump)) throw new RuntimeException('Backup incomplete');
$out=['path'=>$file,'bytes'=>filesize($file),'sha256'=>hash_file('sha256',$file),'tables'=>count($tables),'export_exit'=>0,'all_table_definitions'=>true,'completion_marker'=>true,'restore_tested'=>false,'source_database'=>rows($c,'SELECT DATABASE() AS db')[0]['db']];
file_put_contents($dir.'/VERIFIED.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
file_put_contents('.work/barcode_feedback_v2700/DB_BACKUP.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo "\nBACKUP ".json_encode($out,JSON_UNESCAPED_SLASHES)."\n";
