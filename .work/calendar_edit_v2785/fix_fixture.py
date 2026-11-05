from pathlib import Path
p=Path('.work/calendar_edit_v2785/test.php');s=p.read_text().replace('codex_edit_v2785b','codex_edit_v2785c')
mark='// Run the actual shipped save transaction'
fix='''// Complete the isolated personnel fixture contract (never application DB).
$schema=file_get_contents(__DIR__.'/../../helpers/audit_personnel_schema.php');
preg_match('/\\$required=json_decode\\(\\\'(.*?)\\\',true\\)/s',$schema,$m);$required=json_decode($m[1],true);
aper_query($conn,'CREATE TABLE audit_personnel_schema(version INT PRIMARY KEY,installed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');aper_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
foreach($required as $table=>$cols){$have=array_column(aper_query($conn,'SHOW COLUMNS FROM `'.$table.'`'),'Field');foreach($cols as $col)if(!in_array($col,$have,true))aper_query($conn,'ALTER TABLE `'.$table.'` ADD `'.$col.'` '.($col==='status_remarks'?'TEXT':'VARCHAR(190)').' NULL');}
foreach(['ALTER TABLE audit_directory ADD UNIQUE KEY uq_adir_code(employee_code),ADD KEY idx_adir_status(status,full_name)','ALTER TABLE users ADD UNIQUE KEY uq_personnel_employee_code(employee_code)','ALTER TABLE audit_personnel_links ADD UNIQUE KEY uq_personnel_user(user_id)','ALTER TABLE audit_cal_personnel_assignments ADD KEY idx_roster_employee(employee_id)'] as $ddl)aper_query($conn,$ddl);
$conn=new mysqli('127.0.0.1','root','','codex_edit_v2785c',33318);
'''
assert mark in s;s=s.replace(mark,fix+mark);p.write_text(s)
