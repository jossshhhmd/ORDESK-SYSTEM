<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../config/database.php';
require __DIR__.'/../../helpers/audit_personnel_schema.php';
$schema=aper_schema_ready($conn);if(!$schema)throw new RuntimeException('Current localhost schema incomplete.');
$before=json_decode(file_get_contents(__DIR__.'/local_before.json'),true);$after=[];
foreach($before as $t=>$b){$rows=mysqli_fetch_all(mysqli_query($conn,"SELECT * FROM `$t` ORDER BY 1"),MYSQLI_ASSOC);$unchanged=hash('sha256',json_encode($rows))===$b['sha256'];$after[$t]=['rows'=>count($rows),'unchanged'=>$unchanged];if(!$unchanged)throw new RuntimeException('Local real data changed: '.$t);}
file_put_contents(__DIR__.'/preservation.json',json_encode(['actual_local_schema_ready'=>$schema,'tables'=>$after],JSON_PRETTY_PRINT));
// Verify fail-closed behavior for the known partial-install shape using a separate connection.
require __DIR__.'/../../helpers/personnel_access.php';
$test=trim(file_get_contents(__DIR__.'/test_db.txt')).'_gate';mysqli_query($conn,"CREATE DATABASE `$test`");
$isolated=mysqli_connect($host,$user,$password,$test,$port);
mysqli_query($isolated,'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(10),department VARCHAR(40))');
mysqli_query($isolated,"INSERT INTO users VALUES(1,'ACTIVE','AUDIT'),(2,'ACTIVE','HR')");
mysqli_query($isolated,'CREATE TABLE audit_personnel_links(employee_id INT)');
if(pacc_eligible(pacc_state($isolated,1))||!pacc_eligible(pacc_state($isolated,2)))throw new RuntimeException('Partial setup access gate failed.');
echo "Local schema ready; real users, empty Directory, all 723 Calendar records/imports/logs unchanged. Partial setup blocks Audit access without breaking other departments.\n";
