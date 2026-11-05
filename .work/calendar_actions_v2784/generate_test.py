from pathlib import Path
source=Path('.work/calendar_ho_requests_v2783/test.php').read_text(encoding='utf-8')
source=source.replace('codex_ho_v2783','codex_actions_v2784f')
needle="sql($conn,__DIR__.'/../../migrations/audit_calendar_manual_requests.sql');"
assert source.count(needle)==1
source=source.replace(needle,needle+"sql($conn,__DIR__.'/../../migrations/audit_calendar_activity_corrections.sql');")
source += r'''
// Corrections: imported receipt remains intact, current projections and access remain consistent.
session_as(2,'TC');
$day=date_at(40);$moved=date_at(41);$row=['activity_date'=>$day,'staff_key'=>acd_staff_key('Staff Six'),'staff_name'=>'Staff Six','activity_text'=>'Rest Day','source_sheet'=>'DAILY SCHEDULE','source_cell'=>'D6'];
aper_query($conn,"INSERT INTO audit_cal_daily_batches(id,original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES(100,'Fixture.xlsx','fixture.xlsx',?,?,?,?)",[str_repeat('b',64),json_encode([$row]),json_encode(['errors'=>[]]),'[]']);$batch=$conn->insert_id;
$importActor=['id'=>2,'name'=>'TC Two','effective_id'=>2,'effective_name'=>'TC Two'];
ok(acd_commit_batch($conn,$batch,[$row['staff_key']=>'6'],false,$importActor)['inserted']===1,'actual import committed');
$raw=aper_query($conn,'SELECT * FROM audit_cal_daily_activities WHERE batch_id=?',[$batch])[0];
$edit=['source_kind'=>'IMPORTED','source_id'=>(string)$raw['id'],'revision'=>'0','correction_action'=>'EDIT','activity_date'=>$moved,'employee_id'=>'1','activity_text'=>'Head Office'];
session_as(4,'MANAGER');blocked(fn()=>acx_save($conn,$edit),403);session_as(1);blocked(fn()=>acx_save($conn,$edit),403);session_as(1,'STAFF',5);blocked(fn()=>acx_save($conn,$edit),403);session_as(2,'TC');
ok(acx_save($conn,$edit)==='EDIT','TC edits imported row');
ok(aper_query($conn,'SELECT * FROM audit_cal_daily_activities WHERE id=?',[$raw['id']])[0]===$raw,'original imported row remains unchanged');
$revision=aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=? ORDER BY id DESC LIMIT 1",[$raw['id']])[0]['id'];
$visible=acd_calendar_rows($conn,(int)substr($moved,0,4),[(int)substr($moved,5,2)],['1']);
ok(count(array_filter($visible,fn($r)=>$r['id']==='daily:'.$raw['id']&&$r['date']===$moved&&$r['text']==='Head Office'))===1,'corrected calendar projection');
$own=acd_own_rows($conn,1,$day,date_at(42));ok(count(array_filter($own,fn($r)=>$r['id']==='daily:'.$raw['id']&&$r['date']===$moved))===1,'new staff own calendar projection');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'previous staff no longer sees reassigned activity');
blocked(fn()=>acx_save($conn,$edit),409);
try{acd_undo_batch($conn,$batch,$importActor,'UNDO DAILY IMPORT');throw new LogicException('Undo unexpectedly succeeded');}catch(RuntimeException $e){ok(str_contains($e->getMessage(),'corrected activities'),'Undo specifically blocked for correction history');}
blocked(fn()=>acn_create_ho($conn,['request_key'=>bin2hex(random_bytes(32)),'activity_date'=>$moved,'staff_ids'=>['1'],'time_text'=>'']),409);
$remove=$edit;$remove['revision']=(string)$revision;$remove['correction_action']='REMOVE';ok(acx_save($conn,$remove)==='REMOVE','TC removes corrected imported activity');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'removed activity absent');
ok(count(aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=?",[$raw['id']]))===2,'edit and remove history retained');
ok(acd_classify($conn,[array_merge($row,['employee_id'=>6,'employee_name'=>'Staff Six'])])['skipped']===1,'reimport cannot silently recreate original');
aper_query($conn,"INSERT INTO audit_cal_daily_batches(id,original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES(101,'Fixture.xlsx','fixture.xlsx',?,?,?,?)",[str_repeat('b',64),json_encode([$row]),json_encode(['errors'=>[]]),'[]']);
$reimport=acd_commit_batch($conn,101,[$row['staff_key']=>'6'],false,$importActor);ok($reimport['inserted']===0&&$reimport['skipped']===1,'actual reimport does not resurrect removed entry');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'reimport preserves removal');
$requestRows=aper_query($conn,'SELECT * FROM audit_cal_native_daily WHERE request_id=? ORDER BY id',[$id]);$native=$requestRows[0];
$nativeEdit=['source_kind'=>'NATIVE','source_id'=>(string)$native['id'],'revision'=>'0','correction_action'=>'EDIT','activity_date'=>date_at(43),'employee_id'=>'1','activity_text'=>'Head Office'];
$before=aper_query($conn,'SELECT * FROM audit_cal_time_off_requests WHERE id=?',[$id])[0];ok(acx_save($conn,$nativeEdit)==='EDIT','approved activity corrected');
ok(aper_query($conn,'SELECT * FROM audit_cal_time_off_requests WHERE id=?',[$id])[0]===$before,'request decision history unchanged');
ok(count(array_filter(acn_daily_rows($conn,date_at(42),date_at(44),[1]),fn($r)=>$r['id']==='daily:native:'.$native['id']))===1,'native reader sees corrected date');
try{acn_create_ho($conn,['request_key'=>bin2hex(random_bytes(32)),'activity_date'=>$native['activity_date'],'staff_ids'=>['1'],'time_text'=>'']);throw new LogicException('Reservation unexpectedly reused');}catch(RuntimeException $e){ok($e->getCode()===409&&str_contains($e->getMessage(),'still reserves'),'original native date reservation reported clearly');}
ok(strpos(json_encode(acd_own_rows($conn,1,date_at(42),date_at(44))),'Private reason')===false,'private reason stays private');
echo 'CORRECTIONS PASS assertions='.$GLOBALS['asserts'].PHP_EOL;
'''
Path('.work/calendar_actions_v2784/test.php').write_text(source,encoding='utf-8')
