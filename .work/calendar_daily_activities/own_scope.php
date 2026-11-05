<?php
// Scenario 3 server-side contract, isolated from the application's database/config.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', 'root', '', '', 33317);
$server = $conn->query('SELECT @@port port, @@datadir datadir')->fetch_assoc();
if ((int)$server['port'] !== 33317 || strpos(str_replace('\\', '/', $server['datadir']), '/.work/calendar_daily_activities/db_fixture/') === false) throw new RuntimeException('Refuse non-fixture database');
$conn->query('CREATE DATABASE IF NOT EXISTS codex_daily_scope_v2777 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$conn->select_db('codex_daily_scope_v2777');
$conn->set_charset('utf8mb4');
$conn->query("CREATE TABLE IF NOT EXISTS users (id INT PRIMARY KEY,full_name VARCHAR(160),employee_code VARCHAR(30),status VARCHAR(20)) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS audit_directory (id INT PRIMARY KEY,full_name VARCHAR(160),employee_code VARCHAR(30),status VARCHAR(20)) ENGINE=InnoDB");
$conn->query('CREATE TABLE IF NOT EXISTS audit_personnel_links (employee_id INT PRIMARY KEY,user_id INT UNIQUE) ENGINE=InnoDB');
$conn->query('CREATE TABLE IF NOT EXISTS audit_cal_inventories (id INT PRIMARY KEY, inventory_date DATE NULL, inventory_end_date DATE NULL) ENGINE=InnoDB');
$conn->query('CREATE TABLE IF NOT EXISTS audit_cal_personnel_assignments (inventory_id INT,employee_id INT,kind VARCHAR(12),PRIMARY KEY(inventory_id,employee_id,kind)) ENGINE=InnoDB');
$conn->query("INSERT IGNORE INTO users VALUES (101,'Staff One','E11','ACTIVE'),(102,'Staff Two','E12','ACTIVE'),(201,'Coordinator','TC1','ACTIVE')");
$conn->query("INSERT IGNORE INTO audit_directory VALUES (11,'Staff One','E11','ACTIVE'),(12,'Staff Two','E12','ACTIVE')");
$conn->query('INSERT IGNORE INTO audit_personnel_links VALUES (11,101),(12,102)');
$_SESSION = ['user_id'=>101,'full_name'=>'Staff One'];
$GLOBALS['testCoordinator'] = false;
function ordesk_is_admin() { return $GLOBALS['testCoordinator']; }
function ordesk_can_manage_audit_personnel() { return $GLOBALS['testCoordinator']; }
function ordesk_can_manage_module($module) { return true; }
require __DIR__ . '/../../helpers/audit_field_operations.php';
function verifyScope($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$data = af_month($conn, 2026, 11);
verifyScope(array_key_exists('activities', $data), 'RED: own calendar response must include separate daily activities');
verifyScope(array_key_exists('dailyNotice', $data), 'Own calendar exposes daily availability notice separately');
$missingSetup = !acd_ready($conn);
if ($missingSetup) verifyScope($data['activities'] === [] && $data['dailyNotice'] !== '', 'Missing daily schema leaves inventories usable with a notice');
$sql = file_get_contents(__DIR__ . '/../../migrations/audit_calendar_daily_activities.sql');
$conn->multi_query($sql);
do { if ($result = $conn->store_result()) $result->free(); } while ($conn->more_results() && $conn->next_result());
verifyScope(acd_ready($conn), 'Additive daily schema ready in the own-scope fixture');
$fixture = __DIR__ . '/scope-fixture.xlsx';
$sheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
    . '<row r="1"><c r="A1"><v>46327</v></c></row>'
    . '<row r="2"><c r="A2" t="inlineStr"><is><t>AUDIT</t></is></c><c r="F2"><v>5</v></c></row>';
foreach ([3=>['Staff One',"H.O &lt;script&gt;safe&lt;/script&gt;\nREPORTING"],4=>['Staff Two','PRIVATE TWO'],5=>['Unknown Historical Staff','RD']] as $n=>$cells) {
    $sheet .= '<row r="'.$n.'"><c r="A'.$n.'" t="inlineStr"><is><t>'.$cells[0].'</t></is></c><c r="F'.$n.'" t="inlineStr"><is><t>'.$cells[1].'</t></is></c></row>';
}
$sheet .= '</sheetData></worksheet>';
$zip = new ZipArchive();
$zip->open($fixture, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="DAILY SCHEDULE" sheetId="1" r:id="rId1"/></sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
$zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
$zip->close();
$GLOBALS['testCoordinator'] = true;
$actor = ['id'=>201,'name'=>'Coordinator','effective_id'=>101,'effective_name'=>'Staff One'];
$batch = acd_create_batch($conn,'scope-fixture.xlsx','fixture-only/scope-fixture.xlsx',$fixture,$actor);
acd_commit_batch($conn,$batch,[acd_staff_key('Staff One')=>'11',acd_staff_key('Staff Two')=>'12',acd_staff_key('Unknown Historical Staff')=>''],true,$actor);
$GLOBALS['testCoordinator'] = false;
$first = af_month($conn,2026,11);
verifyScope(count($first['activities']) === 1 && $first['activities'][0]['employee_id'] === '11', 'Own month returns only verified Staff One, excluding other staff and unmapped activities');
verifyScope(str_contains($first['activities'][0]['text'],'<script>safe</script>'), 'Activity text stays original for output escaping');
verifyScope($first['rows'] === [] && $first['undated'] === [], 'Daily rows do not enter inventory arrays');
$spoof = af_list($conn,['employee_id'=>12]);
verifyScope(array_reduce($spoof['activities'],fn($ok,$r)=>$ok&&$r['employee_id']==='11',true),'Client employee ID cannot broaden list scope');
try { acd_own_rows($conn,12,'2026-11-01','2026-12-01'); throw new LogicException('Cross-person daily read was allowed'); }
catch (RuntimeException $e) { verifyScope($e->getCode()===403,'Direct daily helper rejects cross-person reads'); }
$_SESSION['user_id'] = 102;
$second = af_month($conn,2026,11);
verifyScope(count($second['activities']) === 1 && $second['activities'][0]['text']==='PRIVATE TWO','Switching effective user selects only the new verified person');
$_SESSION['user_id'] = 999;
$unlinked = af_month($conn,2026,11);
verifyScope($unlinked['mapping_required'] && $unlinked['activities']===[],'Unlinked account gets no daily data');
$_SESSION['user_id'] = 101;
$GLOBALS['testCoordinator'] = true;
$coordinator = acd_calendar_rows($conn,2026,[11],[],'');
verifyScope(count($coordinator)===3,'Coordinator sees both verified and explicitly acknowledged historical activities');
verifyScope(count(acd_calendar_rows($conn,2026,[10],[],''))===0,'Daily month filtering uses actual dates');
verifyScope(count(acd_calendar_rows($conn,2026,[11],['11'],''))===1,'Coordinator staff filter selects immutable ID');
verifyScope(count(acd_calendar_rows($conn,2026,[11],[],'PRIVATE TWO'))===1,'Raw daily activity search is applied');
verifyScope(acd_years($conn)===[2026],'Daily-only year is available independently of inventories');
file_put_contents(__DIR__.'/own-scope-payload.json',json_encode(['coordinator'=>$coordinator,'own'=>$first],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
// Render the actual fallback template after its loader boundary using the verified payload.
$_GET=[];$afInitial=['person'=>$first['person'],'mapping_required'=>false,'activities'=>$first['activities'],'dailyNotice'=>'','groups'=>array_fill_keys(['today','upcoming','previous'],['total'=>0,'rows'=>[]])];$afInitialError='';
$template=file_get_contents(__DIR__.'/../../helpers/audit_field_view.php');
ob_start();eval('?>'.substr($template,strpos($template,'?>')+2));$html=ob_get_clean();
verifyScope(str_contains($html,'Daily activities')&&str_contains($html,'&lt;script&gt;safe&lt;/script&gt;')&&!str_contains($html,'<script>safe</script>'),'Actual server fallback shows escaped daily text without inventory action links');
verifyScope(str_contains($html,'Original staff: Staff One')&&str_contains($html,'white-space:pre-wrap'),'Server fallback preserves original staff provenance and multiline spacing');
verifyScope(!str_contains($html,'PRIVATE TWO')&&!str_contains($html,'Unknown Historical Staff'),'Fallback never includes another staff or unresolved text');
// Exercise the actual page's period-selection block in isolation with a query spy.
$page=file_get_contents(__DIR__.'/../../audit_calendar.php');
$selection=substr($page,strpos($page,"            \$dailyMonths = acal_effective_months(\$f);"));
$selection=substr($selection,0,strpos($selection,"\n        } else \$calPayload['dailyNotice']"));
$selection=str_replace('acd_calendar_rows(', 'recordDailyQuery(', $selection);
$GLOBALS['dailyQueryCalls']=0;
function recordDailyQuery(...$args) { $GLOBALS['dailyQueryCalls']++;return ['selected']; }
$f=['year'=>2026,'months'=>[11],'quarters'=>[1],'auditors'=>[],'q'=>''];$calPayload=['activities'=>[]];
eval($selection);
verifyScope($calPayload['activities']===[]&&$GLOBALS['dailyQueryCalls']===0,'Actual Calendar caller does not expand an empty month/quarter intersection to all months');
$f['quarters']=[4];eval($selection);
verifyScope($calPayload['activities']===['selected']&&$GLOBALS['dailyQueryCalls']===1,'Actual Calendar caller queries compatible period selection');
echo "PASS scenario 3 own-scope server contract, query spoofing, daily-only year, raw source and escaped PHP fallback\n";
