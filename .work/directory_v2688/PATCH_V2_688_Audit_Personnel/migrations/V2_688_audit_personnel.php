<?php
/* PILIIN MUNA ANG DATABASE sa ORDESK_DB_NAME environment/config bago patakbuhin.
 * CLI only. Additive schema. No personnel import, no roster deletion, no account auto-link.
 * Run from project root: php migrations/V2_688_audit_personnel.php --apply
 * Recoverable affected-data backup is required and written BEFORE any DDL. Never package this backup. */
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--apply') { http_response_code(403); exit("CLI only: php migrations/V2_688_audit_personnel.php --apply\n"); }
require __DIR__.'/../config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$dir=__DIR__.'/../_codex_backups/V2.688_data_'.date('Ymd_His');
if(!mkdir($dir,0700,true)) throw new RuntimeException('Cannot create data backup.');
$tables=['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','audit_cal_inventories','audit_cal_import_batches','audit_cal_settings','audit_cal_logs','activity_logs','ordesk_session_registry'];
$dump="-- RECOVERY: select the original database first. Full before-migration snapshot. Contains private data.\nSET FOREIGN_KEY_CHECKS=0;\n";
foreach($tables as $t){
 $r=mysqli_query($conn,"SHOW TABLES LIKE '$t'");if(!mysqli_num_rows($r))continue;
 $r=mysqli_query($conn,"SHOW CREATE TABLE `$t`");$create=mysqli_fetch_row($r)[1];
 $dump.="DROP TABLE IF EXISTS `$t`;\n$create;\n";
 $r=mysqli_query($conn,"SELECT * FROM `$t`");while($row=mysqli_fetch_assoc($r)){
  $vals=array_map(fn($v)=>$v===null?'NULL':"'".mysqli_real_escape_string($conn,$v)."'",array_values($row));
  $dump.="INSERT INTO `$t` (`".implode('`,`',array_keys($row))."`) VALUES (".implode(',',$vals).");\n";
 }
}
$dump.="SET FOREIGN_KEY_CHECKS=1;\n";
if(file_put_contents($dir.'/restore.sql',$dump)!==strlen($dump))throw new RuntimeException('Data backup incomplete.');
unset($dump);
require __DIR__.'/../helpers/audit_directory.php';
// Existing V2.686 table creator; safe for installations without any Directory rows.
adir_ensure_base_schema($conn);
function v2688_add($conn,$t,$c,$definition){$r=mysqli_query($conn,"SHOW COLUMNS FROM `$t` LIKE '$c'");if(!mysqli_num_rows($r))mysqli_query($conn,"ALTER TABLE `$t` ADD COLUMN `$c` $definition");}
v2688_add($conn,'audit_directory','position',"VARCHAR(80) NOT NULL DEFAULT ''");
v2688_add($conn,'audit_directory','job_assignment',"VARCHAR(40) NOT NULL DEFAULT ''");
v2688_add($conn,'users','employee_code','VARCHAR(40) NULL DEFAULT NULL');
$r=mysqli_query($conn,"SHOW INDEX FROM users WHERE Key_name='uq_personnel_employee_code'");
if(!mysqli_num_rows($r))mysqli_query($conn,'ALTER TABLE users ADD UNIQUE KEY uq_personnel_employee_code (employee_code)');
$r=mysqli_query($conn,"SHOW COLUMNS FROM audit_directory LIKE 'status_remarks'");$col=mysqli_fetch_assoc($r);
if(preg_match('/varchar\((\d+)\)/i',$col['Type'],$m)&&(int)$m[1]<1000)mysqli_query($conn,"ALTER TABLE audit_directory MODIFY status_remarks VARCHAR(1000) NOT NULL DEFAULT ''");
mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_personnel_links (employee_id INT NOT NULL PRIMARY KEY,user_id INT NOT NULL,access_epoch INT NOT NULL DEFAULT 0,linked_by INT NULL,linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_personnel_user(user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_cal_personnel_assignments (inventory_id INT NOT NULL,kind VARCHAR(12) NOT NULL,employee_id INT NOT NULL,name_snapshot VARCHAR(160) NOT NULL,PRIMARY KEY(inventory_id,kind,employee_id),KEY idx_roster_employee(employee_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($conn,"CREATE TABLE IF NOT EXISTS audit_personnel_schema (version INT NOT NULL PRIMARY KEY,installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($conn,'INSERT IGNORE INTO audit_personnel_schema(version) VALUES(2688)');
echo "V2.688 schema installed. Backup: $dir/restore.sql\nNo personnel/account/history data reset.\n";
