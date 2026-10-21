<?php
if (PHP_SAPI !== 'cli') exit;
putenv('SENTRY_ENABLED=0');
$root=dirname(__DIR__,2);
require $root.'/helpers/bootstrap.php';
require $root.'/helpers/audit_directory.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$original=ordesk_env('ORDESK_DB_NAME','monitoring_system');
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$original,(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
$db='ordesk_v2692_test_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
if(!preg_match('/^[a-zA-Z0-9_]+$/D',$original)||$db===$original)throw new Exception('Unsafe database isolation');
function check($ok,$message){if(!$ok)throw new Exception($message);}
function count_rows($conn,$table){return (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM `$table`"))[0];}
function state($conn){$out=[];foreach(['audit_directory','users','audit_personnel_links','activity_logs']as $t)$out[$t]=hash('sha256',json_encode(aper_query($conn,"SELECT * FROM `$t` ORDER BY 1")));return $out;}
function parsed_row($raw,$number=2){$c=adir_clean_record($raw);return ['row'=>$number,'data'=>$c['data'],'errors'=>$c['errors'],'notes'=>$c['notes']];}
$workbook='C:/Users/John Joshua/Downloads/#04_DIRECTORY (1).xlsx';$sourceHash=hash_file('sha256',$workbook);
$results=[];$temp=__DIR__.'/blank_optional.xlsx';
try{
 mysqli_query($conn,"CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
 foreach(['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','activity_logs']as $table)mysqli_query($conn,"CREATE TABLE `$db`.`$table` LIKE `$original`.`$table`");
 mysqli_select_db($conn,$db);check(mysqli_fetch_row(mysqli_query($conn,'SELECT DATABASE()'))[0]===$db,'Wrong test database');
 mysqli_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
 check(aper_ready($conn),'Cloned installed schema is not ready');
 $_SESSION=['user_id'=>9001,'full_name'=>'Isolated Import Tester','email'=>'fixture@example.invalid','role'=>'TC','department'=>'AUDIT','branch'=>''];
 foreach([[9001,'TC'],[9002,'STAFF'],[9003,'STAFF']]as [$id,$role])aper_query($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(?,?,?,'unusable',?,'AUDIT','ACTIVE','','')",[$id,'Isolated '.$id,'fixture'.$id.'@example.invalid',$role]);

 // Scenario 1: real workbook and exact preview classifier, no personnel writes.
 $before=state($conn);$parsed=adir_parse_workbook($workbook);
 check($parsed['sheet']==='PERSONAL INFORMATION','Wrong sheet');check(count($parsed['rows'])===14,'Expected exactly 14 populated personnel rows');
 check(array_column($parsed['rows'],'row')===range(2,15),'Padding or other sheets included');
 check(count($parsed['columns'])===11&&!in_array('position',$parsed['columns'],true),'Unexpected header mapping');
 foreach($parsed['rows']as $r)check(!$r['errors'],'Actual row '.$r['row'].' has errors: '.implode(';',$r['errors']));
 $rosella=$parsed['rows'][1];$resigned=$parsed['rows'][2];
 check($rosella['data']['employee_code']==='17116','Numeric Employee Code not preserved');
 check($rosella['data']['birth_date']==='1999-02-19'&&$rosella['data']['date_hired']==='2022-09-13','Excel serial dates shifted');
 check($rosella['data']['mobile_number']==='09973416502','Scientific notation phone conversion failed');
 check($rosella['data']['resignation_date']===null,'ACTIVE marker parsed as date');
 check($resigned['data']['resignation_date']==='2026-02-13','Resignation date not mapped');
 check(count(array_filter($parsed['rows'],fn($r)=>$r['data']['status']==='ACTIVE'))===7,'ACTIVE count');
 check(count(array_filter($parsed['rows'],fn($r)=>$r['data']['status']==='RESIGN'))===7,'RESIGN/FORCE RESIGN count');
 check($parsed['rows'][10]['data']['status_remarks']==='FORCE RESIGN','Original status qualifier lost');
 mysqli_query($conn,'SET TRANSACTION READ ONLY');mysqli_begin_transaction($conn);[, $preview]=adir_classify($conn,$parsed['rows']);mysqli_rollback($conn);
 check($preview['new']===14&&$preview['error']===0,'Preview classification');check(state($conn)===$before,'Preview saved data');
 // Inspect the actual preview-session gate and import markup without executing page actions.
 $page=file_get_contents($root.'/audit_directory.php');preg_match('/function adir_preview_session\(\)\s*\{.*?\n\}/s',$page,$m);check(isset($m[0]),'Preview gate not found');eval($m[0]);
 $sessionPreview=['position_mapping_version'=>2690,'token'=>'test-token','user_id'=>9001,'created'=>time(),'file'=>'reference.xlsx','rows'=>$parsed['rows'],'warnings'=>$parsed['warnings'],'sheet'=>$parsed['sheet']];
 $_SESSION['adir_preview']=$sessionPreview;check(adir_preview_session()!==null,'New preview rejected');unset($sessionPreview['sheet']);$_SESSION['adir_preview']=$sessionPreview;check(adir_preview_session()===null,'Old-sheet preview was accepted');
 $snippet=explode('<?php if ($preview && $previewSummary !== null):',explode('<?php else: /* import */ ?>',$page,2)[1],2)[0];
 function csrf_field(){return '<input type="hidden" name="csrf_token" value="isolated">';}
 ob_start();eval('?>'.$snippet);$html=ob_get_clean();check(str_contains($html,'PERSONAL INFORMATION workbook (.xlsx)')&&!str_contains($html,'AUDIT DIRECTORY'),'Import copy/label not updated');
 $results[]=['scenario'=>'Actual workbook parsing and preview','status'=>'PASS','rows'=>14,'columns'=>11,'active'=>7,'resign'=>7,'preview_writes'=>0,'other_sheets_excluded'=>true];

 // Scenario 2: Employee Code updates, stable account links, confirmed status rules, Edit.
 $old=$rosella['data'];$old['full_name']='ROSELLA CAMPO';$old['position']='Audit Clerk (Internal)';$old['personal_email']='saved@example.invalid';$old['status_remarks']='Saved remark';$old['resignation_date']='2020-01-01';
 $rosellaId=adir_insert($conn,$old,'MANUAL',adir_actor());
 $oldResign=$resigned['data'];$oldResign['status']='ACTIVE';$oldResign['position']='Audit Specialist';$resignedId=adir_insert($conn,$oldResign,'MANUAL',adir_actor());
 foreach([[$rosellaId,9002,'17116'],[$resignedId,9003,$resigned['data']['employee_code']]]as [$eid,$uid,$code]){aper_query($conn,'UPDATE users SET employee_code=? WHERE id=?',[$code,$uid]);aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,access_epoch,linked_by) VALUES(?,?,5,9001)',[$eid,$uid]);}
 $sameName=$old;$sameName['employee_code']='SYN-SAME-NAME';$sameName['full_name']=$rosella['data']['full_name'];$sameNameId=adir_insert($conn,$sameName,'MANUAL',adir_actor());
 $missing=$old;$missing['employee_code']='SYN-ABSENT';$missing['full_name']='Employee absent from workbook';$missingId=adir_insert($conn,$missing,'MANUAL',adir_actor());
 $before=state($conn);[$rows,$preview]=adir_classify($conn,$parsed['rows']);
 check($rows[1]['action']==='UPDATE'&&$rows[2]['action']==='UPDATE'&&$preview['new']===12,'Existing codes not classified as updates');check(state($conn)===$before,'Seeded preview saved changes');
 $accountCount=count_rows($conn,'users');$summary=adir_commit_rows($conn,$parsed['rows']);
 check($summary['new']===12&&$summary['update']===2&&$summary['error']===0,'Confirm summary');
 $after=adir_get($conn,$rosellaId);check($after['employee_code']==='17116'&&$after['full_name']===$rosella['data']['full_name'],'Matching record not updated');
 check(count(aper_query($conn,"SELECT id FROM audit_directory WHERE employee_code='17116'"))===1,'Duplicate Rosella code');
 check($after['position']===$old['position']&&$after['status_remarks']==='Saved remark'&&$after['resignation_date']==='2020-01-01','Absent/blank fields overwrote saved values');
 check(aper_query($conn,'SELECT user_id,access_epoch FROM audit_personnel_links WHERE employee_id=?',[$rosellaId])[0]==['user_id'=>9002,'access_epoch'=>5],'Active account link/epoch changed');
 check(adir_get($conn,$sameNameId)['full_name']===$sameName['full_name']&&adir_get($conn,$missingId)!==null,'Name-based matching or deletion');
 check(count_rows($conn,'audit_directory')===16&&count_rows($conn,'users')===$accountCount,'Duplicate personnel or automatic login creation');
 $disabled=aper_query($conn,'SELECT u.status,l.user_id,l.access_epoch FROM users u JOIN audit_personnel_links l ON l.user_id=u.id WHERE l.employee_id=?',[$resignedId])[0];
 check($disabled['status']==='INACTIVE'&&(int)$disabled['access_epoch']===6&&(int)$disabled['user_id']===9003,'Confirmed non-ACTIVE rules lost');
 $new=aper_employee_by_code($conn,$parsed['rows'][0]['data']['employee_code']);$post=$new;$post['status_remarks']='Edited in isolated test';[$editId]=adir_save_manual($conn,$post,(int)$new['id']);check($editId===$new['id']&&adir_get($conn,$editId)['status_remarks']==='Edited in isolated test','Imported record not editable');
 $results[]=['scenario'=>'Existing Employee Code update, links/status and Edit','status'=>'PASS','new'=>12,'updated'=>2,'same_code_records'=>1,'automatic_accounts'=>0,'missing_employee_preserved'=>true,'account_disable_and_epoch'=>true,'imported_edit'=>true];

 // Scenario 3: repeat import, real XLSX blank optional cells, invalid statuses and duplicate codes.
 $before=state($conn);$repeat=adir_commit_rows($conn,adir_parse_workbook($workbook)['rows']);check($repeat['same']===14&&$repeat['new']===0&&$repeat['update']===0&&$repeat['error']===0,'Repeat import was not idempotent');check(state($conn)===$before,'Repeat changed saved data');
 copy($workbook,$temp);$zip=new ZipArchive();check($zip->open($temp)===true,'Cannot open disposable blank fixture');
 $doc=new DOMDocument();check($doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml')),'Fixture XML');$xpath=new DOMXPath($doc);$xpath->registerNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
 foreach(iterator_to_array($xpath->query('//m:sheetData/m:row'))as $row){$number=(int)$row->getAttribute('r');if($number!==1&&$number!==3){$row->parentNode->removeChild($row);continue;}if($number===3)foreach(iterator_to_array($row->childNodes)as $cell)if($cell instanceof DOMElement&&!in_array($cell->getAttribute('r'),['A3','B3'],true))$row->removeChild($cell);}
 $zip->addFromString('xl/worksheets/sheet1.xml',$doc->saveXML());
 // Deliberately unreadable ignored sheets prove they are never parsed.
 $zip->addFromString('xl/worksheets/sheet2.xml','not a worksheet');$zip->addFromString('xl/worksheets/sheet3.xml','not a worksheet');$zip->close();
 $blank=adir_parse_workbook($temp);check(count($blank['rows'])===1&&!$blank['rows'][0]['errors'],'Blank Excel optional cells rejected');
 $blankSummary=adir_commit_rows($conn,$blank['rows']);check($blankSummary['same']===1&&state($conn)===$before,'Blank cells erased fields, links or status');
 $invalid=parsed_row(['employee_code'=>'SYN-INVALID','full_name'=>'Invalid status test','status'=>'UNKNOWN']);check($invalid['errors'],'Invalid status was accepted');$invalidSummary=adir_commit_rows($conn,[$invalid]);check($invalidSummary['error']===1&&state($conn)===$before,'Invalid status wrote data');
 // The workbook duplicate detection remains in the same parser; duplicate the retained data row in the disposable fixture.
 $zip=new ZipArchive();$zip->open($temp);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$doc->loadXML($xml);$xpath=new DOMXPath($doc);$xpath->registerNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');$data=$xpath->query('//m:sheetData')[0];$duplicate=$xpath->query('//m:row[@r="3"]')[0]->cloneNode(true);$duplicate->setAttribute('r','4');foreach($duplicate->childNodes as $cell)if($cell instanceof DOMElement)$cell->setAttribute('r',preg_replace('/3$/','4',$cell->getAttribute('r')));$data->appendChild($duplicate);$zip->addFromString('xl/worksheets/sheet1.xml',$doc->saveXML());$zip->close();$duplicates=adir_parse_workbook($temp);check(count($duplicates['rows'])===2&&$duplicates['rows'][0]['errors']&&$duplicates['rows'][1]['errors'],'Duplicate code guard lost');
 check(hash_file('sha256',$workbook)===$sourceHash,'Reference workbook was modified');
 $results[]=['scenario'=>'Repeat import and blank optional cells','status'=>'PASS','repeat_same'=>14,'blank_optional_same'=>1,'position_links_status_preserved'=>true,'ignored_sheet_contents_not_read'=>true,'invalid_status_and_duplicates_rejected'=>true,'reference_unchanged'=>true];
 file_put_contents(__DIR__.'/verification.json',json_encode(['scenarios'=>$results,'reference_sha256'=>$sourceHash,'isolated_database_removed'=>true,'migrations_run'=>false],JSON_PRETTY_PRINT));
 echo json_encode($results,JSON_PRETTY_PRINT).PHP_EOL;
}finally{
 if(is_file($temp))unlink($temp);
 if(preg_match('/^ordesk_v2692_test_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}$/D',$db)&&$db!==$original){mysqli_select_db($conn,$original);mysqli_query($conn,"DROP DATABASE IF EXISTS `$db`");}
 mysqli_close($conn);
}
