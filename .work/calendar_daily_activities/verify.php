<?php
// Explicit isolated fixture only; never load the application's database configuration.
$scenario = $argv[2] ?? '';
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $fn, $message) { try { $fn(); } catch (Throwable $e) { return; } throw new RuntimeException($message); }
$helper = __DIR__.'/../../helpers/audit_calendar_daily.php';
check(is_file($helper), 'RED: daily backend helper is missing');
require $helper;
$workbook = 'C:/Users/John Joshua/Downloads/#02_CALENDAR  (1).xlsx';
function fixture_workbook($xml, $name) {
    $path=__DIR__.'/backend_'.$name.'.xlsx'; $z=new ZipArchive();$z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $z->addFromString('xl/workbook.xml','<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="DAILY SCHEDULE" r:id="r1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels','<Relationships><Relationship Id="r1" Target="worksheets/sheet1.xml"/></Relationships>');
    $z->addFromString('xl/worksheets/sheet1.xml','<worksheet><sheetData>'.$xml.'</sheetData></worksheet>');$z->close();return $path;
}
if ($scenario==='workbook') {
    $p=acd_parse_workbook($workbook);check(!$p['errors'],implode('; ',$p['errors']));check(count($p['months'])===12,'All twelve blocks parsed');
    $cells=array_column($p['rows'],null,'source_cell');
    foreach (['F101'=>'H.O 8-5','F103'=>'LZRO','F104'=>'MANI','F105'=>'MANI','F106'=>'LZRO'] as $cell=>$text) {
        check(($cells[$cell]['activity_date']??'')==='2026-11-05', $cell.' actual date');check(($cells[$cell]['activity_text']??'')===$text,$cell.' original text');
    }
    $head='<row r="1"><c r="A1"><v>46327</v></c></row><row r="2"><c r="B2"><v>1</v></c></row>';
    $xml=$head.'<row r="3"><c r="A3" t="inlineStr"><is><t>STAFF NAME</t></is></c><c r="B3" t="inlineStr"><is><t> H.O  /  RD&#10;8-5 </t></is></c></row>';
    $p2=acd_parse_workbook(fixture_workbook($xml,'text'));check(count($p2['rows'])===1,'One nonblank activity');check($p2['rows'][0]['activity_text']===" H.O  /  RD\n8-5 ",'Original whitespace retained');
    $bad=str_replace('<c r="B3" t="inlineStr"><is><t> H.O  /  RD&#10;8-5 </t></is></c>','<c r="B3"><f>1+1</f></c>',$xml);
    check((bool)acd_parse_workbook(fixture_workbook($bad,'formula'))['errors'],'Uncached formula rejected');
    $bad=str_replace('<v>1</v>','<v>31</v>',$xml);check((bool)acd_parse_workbook(fixture_workbook($bad,'date'))['errors'],'November 31 rejected');
    $bad=str_replace('<c r="A1"><v>46327</v></c>','<c r="A1" t="inlineStr"><is><t>UNKNOWN MONTH</t></is></c>',$xml);check((bool)acd_parse_workbook(fixture_workbook($bad,'block'))['errors'],'Orphan block rejected');
    echo json_encode(['scenario'=>'workbook','result'=>'PASS','activities'=>count($p['rows']),'months'=>$p['months'],'sha256'=>$p['sha256']],JSON_PRETTY_PRINT).PHP_EOL;exit;
}
check(in_array($scenario,['recovery','concurrent_child'],true),'Use --scenario workbook or recovery');
mysqli_report(MYSQLI_REPORT_OFF);
check(getenv('ACD_TEST_DATABASE')==='codex_daily_v2777'&&(int)getenv('ACD_TEST_PORT')===33317,'Explicit isolated fixture required');
function ordesk_is_admin() { return ($GLOBALS['fixture_role']??'coordinator')==='admin'; }
function ordesk_can_manage_audit_personnel() { return ($GLOBALS['fixture_role']??'coordinator')==='coordinator'; }
function ordesk_can_manage_module($module) { return $module==='AUDIT_CALENDAR'&&($GLOBALS['fixture_manage']??true); }
function af_identity($conn) { return ['id'=>1]; }
$conn=mysqli_connect('127.0.0.1',getenv('ACD_TEST_USER'),getenv('ACD_TEST_PASSWORD'),'codex_daily_v2777',(int)getenv('ACD_TEST_PORT'));
$connection=aper_query($conn,'SELECT DATABASE() d,@@port port,@@datadir datadir')[0];
check($connection['d']==='codex_daily_v2777'&&(int)$connection['port']===33317&&str_replace('\\','/',rtrim($connection['datadir'],'/\\'))==='C:/xampp/htdocs/monitoring_system/.work/calendar_daily_activities/db_fixture','Verified fixture connection, port and data directory');
$actor=['id'=>1,'name'=>'Test actor','effective_id'=>2,'effective_name'=>'Test coordinator'];
if($scenario==='concurrent_child') {
    echo "READY\n";flush();check(trim((string)fgets(STDIN))==='GO','Concurrent fixture signal');
    try { $result=acd_commit_batch($conn,(int)$argv[3],[],true,$actor);echo json_encode(['committed'=>$result]).PHP_EOL; }
    catch(Throwable $e) { echo json_encode(['blocked'=>$e->getMessage()]).PHP_EOL; }
    exit;
}
mysqli_multi_query($conn,file_get_contents(__DIR__.'/../../migrations/audit_calendar_daily_activities.sql'));
do { if($result=mysqli_store_result($conn))mysqli_free_result($result); } while(mysqli_more_results($conn)&&mysqli_next_result($conn));
aper_query($conn,'CREATE TABLE IF NOT EXISTS audit_directory(id INT PRIMARY KEY,full_name VARCHAR(160),employee_code VARCHAR(40),status VARCHAR(20)) ENGINE=InnoDB');
aper_query($conn,"INSERT IGNORE INTO audit_directory VALUES(1,'Fixture Employee','FIX1','ACTIVE'),(2,'Other Employee','FIX2','RESIGNED')");
aper_query($conn,'CREATE TABLE IF NOT EXISTS audit_cal_inventories(id INT PRIMARY KEY,remarks VARCHAR(160)) ENGINE=InnoDB');
aper_query($conn,"INSERT IGNORE INTO audit_cal_inventories VALUES(1,'Existing manual/inventory sentinel')");
check(acd_ready($conn),'Migration readiness');
$before=aper_query($conn,'SELECT * FROM audit_cal_inventories');
$path=fixture_workbook('<row r="1"><c r="A1"><v>46327</v></c></row><row r="2"><c r="B2"><v>1</v></c><c r="C2"><v>2</v></c></row><row r="3"><c r="A3" t="inlineStr"><is><t>Fixture Employee</t></is></c><c r="B3" t="inlineStr"><is><t>H.O</t></is></c><c r="C3" t="inlineStr"><is><t>RD</t></is></c></row>','recovery');
$parsed=acd_parse_workbook($path);$key=$parsed['rows'][0]['staff_key'];
$b=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);
$GLOBALS['fixture_role']='staff';rejects(fn()=>acd_commit_batch($conn,$b,[$key=>1],false,$actor),'Staff mutation denied');
rejects(fn()=>acd_calendar_rows($conn,2026),'Staff coordinator read denied');rejects(fn()=>acd_own_rows($conn,2,'2026-11-01','2026-12-01'),'Direct cross-identity own read denied');
$GLOBALS['fixture_role']='admin';$GLOBALS['fixture_manage']=false;rejects(fn()=>acd_discard_batch($conn,$b),'Manage permission denied');$GLOBALS['fixture_manage']=true;$GLOBALS['fixture_role']='coordinator';
rejects(fn()=>acd_commit_batch($conn,$b,[$key=>999999],false,$actor),'Unknown mapping denied');
rejects(fn()=>acd_commit_batch($conn,$b,[],false,$actor),'Unacknowledged mapping denied');
$r=acd_commit_batch($conn,$b,[$key=>1],false,$actor);check($r['inserted']===2,'First commit inserts both');
$b2=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);$r=acd_commit_batch($conn,$b2,[$key=>1],false,$actor);check($r['skipped']===2&&$r['inserted']===0,'Identical repeat skips');
$b3=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);rejects(fn()=>acd_commit_batch($conn,$b3,[$key=>2],false,$actor),'Mapping change conflicts');
check(acd_get_batch($conn,$b3)['status']==='PREVIEW','Conflict leaves preview untouched');
acd_discard_batch($conn,$b3,$actor);check(acd_get_batch($conn,$b3)['status']==='DISCARDED','Discard only preview');
check(count(acd_own_rows($conn,1,'2026-11-01','2026-12-01'))===2,'Mapped own scope');check(!acd_own_rows($conn,2,'2026-11-01','2026-12-01'),'Other own scope empty');
check(aper_query($conn,'SELECT * FROM audit_cal_inventories')===$before,'Inventories untouched');
rejects(fn()=>acd_undo_batch($conn,$b,$actor,''),'Explicit undo confirmation required');
acd_undo_batch($conn,$b2,$actor,'UNDO DAILY IMPORT');check(count(acd_own_rows($conn,1,'2026-11-01','2026-12-01'))===2,'Undo skips owns no rows');
aper_query($conn,"UPDATE audit_cal_daily_activities SET activity_text='changed' WHERE batch_id=? LIMIT 1",[$b]);rejects(fn()=>acd_undo_batch($conn,$b,$actor,'UNDO DAILY IMPORT'),'Changed row blocks undo');
aper_query($conn,"UPDATE audit_cal_daily_activities SET activity_text='H.O' WHERE batch_id=? AND source_cell='B3'",[$b]);
acd_undo_batch($conn,$b,$actor,'UNDO DAILY IMPORT');check(!acd_own_rows($conn,1,'2026-11-01','2026-12-01'),'Exact receipt undo');
$b4=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);$r=acd_commit_batch($conn,$b4,[],true,$actor);check($r['inserted']===2,'Explicit unresolved historical staff accepted');
check(!acd_own_rows($conn,1,'2026-11-01','2026-12-01'),'Unresolved activities excluded from own scope');check(count(acd_calendar_rows($conn,2026,[11],[],'H.O'))===1,'Coordinator text and month filters');check(!acd_calendar_rows($conn,2026,[12]),'Month filter excludes activities');
$audit=json_decode(aper_query($conn,'SELECT audit_json FROM audit_cal_daily_batches WHERE id=?',[$b4])[0]['audit_json'],true);check($audit[1]['actor_id']===1&&$audit[1]['effective_id']===2,'Both transition identities retained');
acd_undo_batch($conn,$b4,$actor,'UNDO DAILY IMPORT');
aper_query($conn,'ALTER TABLE audit_cal_daily_activities MODIFY activity_text VARCHAR(1) NOT NULL');check(!acd_ready($conn),'Malformed text capacity rejected');
aper_query($conn,'ALTER TABLE audit_cal_daily_activities MODIFY activity_text TEXT NOT NULL');
aper_query($conn,'ALTER TABLE audit_cal_daily_activities MODIFY id INT NOT NULL');check(!acd_ready($conn),'Missing auto-increment rejected');
aper_query($conn,'ALTER TABLE audit_cal_daily_activities MODIFY id INT NOT NULL AUTO_INCREMENT');check(acd_ready($conn),'Fixture schema restored and ready');
$race1=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);$race2=acd_create_batch($conn,'fixture.xlsx','fixture.xlsx',$path,$actor);
// A fixture-only trigger widens the absent-row race; retained with the disposable fixture, never packaged.
check(mysqli_query($conn,'CREATE TRIGGER acd_race_'.(int)$race1.' BEFORE INSERT ON audit_cal_daily_activities FOR EACH ROW SET @acd_fixture_delay=IF(NEW.batch_id IN ('.(int)$race1.','.(int)$race2.'),SLEEP(0.4),0)'),'Fixture race trigger: '.mysqli_error($conn));
$children=[];
foreach([$race1,$race2] as $race) {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--scenario','concurrent_child',(string)$race],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
    check(is_resource($process),'Concurrent PHP fixture child started');stream_set_timeout($pipes[1],10);check(trim((string)fgets($pipes[1]))==='READY','Concurrent child reached start barrier');$children[]=[$process,$pipes];
}
foreach($children as [$process,$pipes]) { fwrite($pipes[0],"GO\n");fflush($pipes[0]);fclose($pipes[0]); }
$concurrency=[];foreach($children as [$process,$pipes]) { $line=trim(stream_get_contents($pipes[1]));$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($process)===0&&!$errors,'Concurrent child completed cleanly: '.$errors);$concurrency[]=json_decode($line,true,512,JSON_THROW_ON_ERROR); }
check((int)aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_daily_activities')[0]['n']===2,'Concurrent commit produces exactly one copy');
foreach($concurrency as $outcome)if(isset($outcome['blocked']))check(strpos($outcome['blocked'],'Personnel')===false&&strpos($outcome['blocked'],'Nothing was imported')!==false,'Production MYSQLI_REPORT_OFF failure is daily-specific and safe');
foreach([$race1,$race2] as $race)if(acd_get_batch($conn,$race)['status']==='COMMITTED')acd_undo_batch($conn,$race,$actor,'UNDO DAILY IMPORT');
echo json_encode(['scenario'=>'recovery','result'=>'PASS','database'=>getenv('ACD_TEST_DATABASE'),'inventory_unchanged'=>true,'mysqli_report'=>'OFF','concurrency'=>$concurrency],JSON_PRETTY_PRINT).PHP_EOL;
