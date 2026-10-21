exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
# Canonical schema stays version 2688: both the old CLI path and phpMyAdmin use this SQL.
import collections
base=(ROOT/'helpers/audit_directory.php').read_text(encoding='utf-8')
base=re.search(r'\$sql = "(CREATE TABLE IF NOT EXISTS audit_directory .*?)";',base,re.S).group(1)
tables=collections.OrderedDict()
tables['audit_directory']=collections.OrderedDict()
for line in base.splitlines()[1:]:
 line=line.strip().rstrip(',')
 if not line or line.startswith(('UNIQUE','KEY',')')):continue
 col,definition=line.split(' ',1);tables['audit_directory'][col]=definition
tables['audit_directory']['position']="VARCHAR(80) NOT NULL DEFAULT ''"
tables['audit_directory']['job_assignment']="VARCHAR(40) NOT NULL DEFAULT ''"
tables['audit_directory']['status_remarks']="VARCHAR(1000) NOT NULL DEFAULT ''"
tables['users']={'employee_code':'VARCHAR(40) NULL DEFAULT NULL'}
tables['audit_personnel_links']={'employee_id':'INT NOT NULL','user_id':'INT NOT NULL','access_epoch':'INT NOT NULL DEFAULT 0','linked_by':'INT NULL','linked_at':'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'}
tables['audit_cal_personnel_assignments']={'inventory_id':'INT NOT NULL','kind':'VARCHAR(12) NOT NULL','employee_id':'INT NOT NULL','name_snapshot':'VARCHAR(160) NOT NULL'}
tables['audit_personnel_schema']={'version':'INT NOT NULL','installed_at':'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'}
indexes={'audit_directory':{'PRIMARY':['id'],'uq_adir_code':['employee_code'],'idx_adir_status':['status','full_name']},'users':{'uq_personnel_employee_code':['employee_code']},'audit_personnel_links':{'PRIMARY':['employee_id'],'uq_personnel_user':['user_id']},'audit_cal_personnel_assignments':{'PRIMARY':['inventory_id','kind','employee_id'],'idx_roster_employee':['employee_id']},'audit_personnel_schema':{'PRIMARY':['version']}}
uniques={'PRIMARY','uq_adir_code','uq_personnel_employee_code','uq_personnel_user'}
def lit(s):return "'"+s.replace("'","''")+"'"
def col_exists(t,c):return f"EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}' AND COLUMN_NAME='{c}')"
def table_exists(t):return f"EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}')"
sql=['''-- PILIIN MUNA ANG TAMANG LIVE DATABASE sa phpMyAdmin, saka Import.
-- Export muna ng recovery copy sa pribadong lokasyon. Huwag mag-import ng localhost dump.
-- No database name is hardcoded. V2.689 corrects the existing V2.688 migration path.
-- Rerunnable additive schema only; no personnel, users, schedules or history reset.
-- Run during maintenance. If STOP/INCOMPLETE appears, keep maintenance enabled and report it.
SELECT DATABASE() AS selected_database;
SET @aper_ok = DATABASE() IS NOT NULL AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users');
SET @aper_duplicates = 0;
''']
def dynamic(statement,condition='1',fallback='SELECT 1 AS no_change'):
 sql.append(f"SET @aper_sql = IF(@aper_ok AND ({condition}), {lit(statement)}, {lit(fallback)});\nPREPARE aper_stmt FROM @aper_sql;\nEXECUTE aper_stmt;\nDEALLOCATE PREPARE aper_stmt;\n")
# All duplicate/code checks precede ANY feature DDL; no rewriting ambiguous records.
for t in ['users','audit_directory']:
 cond=col_exists(t,'employee_code')
 dynamic(f"SELECT COUNT(*) INTO @aper_duplicates_found FROM (SELECT UPPER(TRIM(employee_code)) code FROM `{t}` WHERE employee_code IS NOT NULL GROUP BY UPPER(TRIM(employee_code)) HAVING COUNT(*)>1) duplicates",cond,'SET @aper_duplicates_found = 0')
 sql.append('SET @aper_duplicates = @aper_duplicates + @aper_duplicates_found;\n')
 dynamic(f"SELECT 'STOP: duplicate Employee Codes in {t}; no schema changes will run' AS result, UPPER(TRIM(employee_code)) AS employee_code,COUNT(*) AS occurrences FROM `{t}` WHERE employee_code IS NOT NULL GROUP BY UPPER(TRIM(employee_code)) HAVING COUNT(*)>1",cond)
# Partial link tables may contain conflicts even if their unique indexes were never installed.
for t,cols in [('audit_personnel_links',['employee_id']),('audit_personnel_links',['user_id']),('audit_cal_personnel_assignments',['inventory_id','kind','employee_id'])]:
 names=','.join('`'+c+'`' for c in cols)
 dynamic(f"SELECT COUNT(*) INTO @aper_duplicates_found FROM (SELECT {names} FROM `{t}` GROUP BY {names} HAVING COUNT(*)>1) duplicates",' AND '.join(col_exists(t,c) for c in cols),'SET @aper_duplicates_found = 0')
 sql.append('SET @aper_duplicates = @aper_duplicates + @aper_duplicates_found;\n')
 dynamic(f"SELECT 'STOP: duplicate personnel links or assignments in {t}; review without deleting history' AS result,{names},COUNT(*) AS occurrences FROM `{t}` GROUP BY {names} HAVING COUNT(*)>1",' AND '.join(col_exists(t,c) for c in cols))
sql.append("SET @aper_ok = @aper_ok AND @aper_duplicates=0;\nSELECT IF(@aper_ok,'Preflight passed','STOP: select the correct database with users table and resolve reported duplicate codes/links first; no feature DDL will run') AS preflight_result;\n")
for t,cols in tables.items():
 if t=='users':continue
 defs=[f'`{c}` {d}' for c,d in cols.items()]
 for name,keys in indexes[t].items():
  if name=='PRIMARY' and any('PRIMARY KEY' in d for d in cols.values()):continue
  prefix='PRIMARY KEY' if name=='PRIMARY' else ('UNIQUE KEY' if name in uniques else 'KEY')+' `'+name+'`'
  defs.append(prefix+' ('+','.join('`'+c+'`' for c in keys)+')')
 dynamic(f"CREATE TABLE IF NOT EXISTS `{t}` ("+','.join(defs)+') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci')
# Missing required columns are added only to empty partial tables. Populated malformed tables stop safely.
for t,cols in tables.items():
 for c,d in cols.items():
  dynamic(f'ALTER TABLE `{t}` ADD COLUMN `{c}` {d}',f'NOT {col_exists(t,c)}')
dynamic("ALTER TABLE audit_directory MODIFY status_remarks VARCHAR(1000) NOT NULL DEFAULT ''","EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_directory' AND COLUMN_NAME='status_remarks' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH<1000)")
# Existing index names with the wrong shape are never silently accepted or replaced.
for t,idxs in indexes.items():
 for name,keys in idxs.items():
  cond=f"NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}' AND INDEX_NAME='{name}')"
  prefix='PRIMARY KEY' if name=='PRIMARY' else ('UNIQUE KEY' if name in uniques else 'KEY')+' `'+name+'`'
  dynamic(f'ALTER TABLE `{t}` ADD '+prefix+' ('+','.join('`'+c+'`' for c in keys)+')',cond)
checks=[]
for t,cols in tables.items():
 for c in cols:checks.append(col_exists(t,c))
checks.append("EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_directory' AND COLUMN_NAME='status_remarks' AND (DATA_TYPE IN ('text','mediumtext','longtext') OR CHARACTER_MAXIMUM_LENGTH>=1000))")
for t,idxs in indexes.items():
 for name,keys in idxs.items():
  conditions=[f"COUNT(*)={len(keys)}"]
  for i,c in enumerate(keys,1):conditions.append(f"SUM(SEQ_IN_INDEX={i} AND COLUMN_NAME='{c}' AND SUB_PART IS NULL)=1")
  if name in uniques:conditions.append('MAX(NON_UNIQUE)=0')
  checks.append(f"EXISTS(SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}' AND INDEX_NAME='{name}' GROUP BY INDEX_NAME HAVING "+' AND '.join(conditions)+')')
sql.append('SET @aper_complete = @aper_ok AND '+'\nAND '.join(checks)+';\n')
dynamic('INSERT IGNORE INTO audit_personnel_schema(version) VALUES(2688)','@aper_complete',"SELECT 'INCOMPLETE: required schema or unique indexes missing; completion was not recorded' AS result")
sql.append("SELECT DATABASE() AS selected_database,IF(@aper_complete,'V2.688 schema ready for V2.689 application','STOP / INCOMPLETE: review preceding results; do not open the application yet') AS installation_result;\n")
sql.append('''-- Verification queries (read-only). Expected: all required columns/indexes and version 2688.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME IN ('audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema') OR (TABLE_NAME='users' AND COLUMN_NAME='employee_code') OR (TABLE_NAME='audit_directory' AND COLUMN_NAME IN ('position','job_assignment','status_remarks'))) ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','users') AND INDEX_NAME IN ('PRIMARY','uq_adir_code','uq_personnel_employee_code','uq_personnel_user','idx_roster_employee') ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
''')
dynamic('SELECT version,installed_at FROM audit_personnel_schema WHERE version=2688',table_exists('audit_personnel_schema'))
write('migrations/V2_688_audit_personnel_update.sql','\n'.join(sql))
# Readiness validates actual schema, so an old marker cannot hide a partial/broken setup.
ready='''<?php
/* V2.689: inspect required schema without DDL or cached completion-marker assumptions. */
function aper_schema_ready($conn) {
    static $ready=[];$key=spl_object_id($conn);if(array_key_exists($key,$ready))return $ready[$key];
    $required = '''+repr({t:list(cols) for t,cols in tables.items()}).replace("'",'"')+''';
'''
# Generate PHP arrays through JSON to avoid hand-maintaining a second schema path.
ready='''<?php
/* V2.689: actual required schema checks; no DDL on requests. */
function aper_schema_ready($conn) {
 static $ready=[];$key=spl_object_id($conn);if(array_key_exists($key,$ready))return $ready[$key];
 $required=json_decode('''+lit(json.dumps({t:list(cols) for t,cols in tables.items()}))+''',true);
 $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('audit_directory','users','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema')");
 if(!$r)return $ready[$key]=false;$found=[];while($c=mysqli_fetch_assoc($r))$found[$c['TABLE_NAME']][$c['COLUMN_NAME']]=$c;
 foreach($required as $t=>$cols)foreach($cols as $c)if(!isset($found[$t][$c]))return $ready[$key]=false;
 $remarks=$found['audit_directory']['status_remarks'];if(!in_array($remarks['DATA_TYPE'],['text','mediumtext','longtext'],true)&&(int)$remarks['CHARACTER_MAXIMUM_LENGTH']<1000)return $ready[$key]=false;
 $indexes=json_decode('''+lit(json.dumps(indexes))+''',true);
 foreach($indexes as $t=>$names){
  $r=mysqli_query($conn,"SHOW INDEX FROM `$t`");if(!$r)return $ready[$key]=false;$actual=[];
  while($i=mysqli_fetch_assoc($r))$actual[$i['Key_name']][(int)$i['Seq_in_index']]=$i;
  foreach($names as $name=>$cols){if(count($actual[$name]??[])!==count($cols))return $ready[$key]=false;
   foreach($cols as $n=>$col){$i=$actual[$name][$n+1]??null;if(!$i||$i['Column_name']!==$col||$i['Sub_part']!==null)return $ready[$key]=false;
    if(($name==='PRIMARY'||strpos($name,'uq_')===0)&&(int)$i['Non_unique']!==0)return $ready[$key]=false;
   }
  }
 }
 $r=mysqli_query($conn,'SELECT version FROM audit_personnel_schema WHERE version=2688');return $ready[$key]=$r&&mysqli_num_rows($r)>0;
}
'''
write('helpers/audit_personnel_schema.php',ready)
edit('helpers/audit_personnel.php',[("require_once __DIR__.'/personnel_access.php';","require_once __DIR__.'/personnel_access.php';\nrequire_once __DIR__.'/audit_personnel_schema.php';"),("return pacc_table($conn,'audit_personnel_schema') && (bool)aper_query($conn,'SELECT version FROM audit_personnel_schema WHERE version=2688');","return aper_schema_ready($conn);")])
write('migrations/V2_688_audit_personnel.php',r'''<?php
/* V2.689: compatibility CLI entry point for the same standalone phpMyAdmin SQL.
 * Back up the correct database privately before either installation method.
 * No database dump is written under the public application root. */
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Command-line access only.');}
if(!in_array('--apply',$argv,true)||!in_array('--backup-confirmed',$argv,true))exit("Back up the selected database privately first. Then run:\nphp migrations/V2_688_audit_personnel.php --apply --backup-confirmed\nOr import migrations/V2_688_audit_personnel_update.sql in phpMyAdmin (preferred). Do not run both methods.\n");
require __DIR__.'/../config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
try {
 $sql=file_get_contents(__DIR__.'/V2_688_audit_personnel_update.sql');
 if($sql===false)throw new RuntimeException('The standalone personnel SQL update file is missing.');
 mysqli_multi_query($conn,$sql);
 do{if($r=mysqli_store_result($conn)){while($row=mysqli_fetch_assoc($r))echo json_encode($row,JSON_UNESCAPED_UNICODE).PHP_EOL;mysqli_free_result($r);}if(!mysqli_more_results($conn))break;mysqli_next_result($conn);}while(true);
 require __DIR__.'/../helpers/audit_personnel_schema.php';
 if(!aper_schema_ready($conn))throw new RuntimeException('Setup incomplete. Review reported duplicates, errors and required indexes.');
 echo "Personnel schema verified; no personnel or Calendar history reset.\n";
}catch(Throwable $e){fwrite(STDERR,"Personnel setup stopped: ".$e->getMessage().PHP_EOL);exit(1);}
''')
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
(WORK/'schema_contract.json').write_text(json.dumps({'tables':tables,'indexes':indexes},indent=2))
print('Canonical additive SQL and matching CLI/readiness created')
