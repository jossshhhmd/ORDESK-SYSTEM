from pathlib import Path
p=Path('.work/calendar_actions_v2784/test.php');s=p.read_text().replace('codex_actions_v2784f','codex_edit_v2785');s+='''
// Run the actual shipped save transaction against isolated fixture tables.
function convert_fixture($conn,$post){
    $_POST=$post;$entryId=0;$entryYear=(int)$post['year'];$userId=2;$userName='TC Two';$row=null;
    $source=file_get_contents(__DIR__.'/../../audit_calendar.php');
    $start=strpos($source,'$savedId=aper_tx(');$end=strpos($source,"            acal_flash('success', $entryId",$start);
    if($start===false||$end===false)throw new RuntimeException('Handler not found');
    eval(substr($source,$start,$end-$start));return $savedId;
}
session_as(2,'TC');$day=date_at(70);imported($conn,$day);$sid=$conn->insert_id;
$post=['convert_activity'=>'1','source_kind'=>'IMPORTED','source_id'=>(string)$sid,'revision'=>'0','year'=>substr($day,0,4),'branch_code'=>'TEST','inventory_date'=>$day,'inventory_type'=>'REGULAR','physical_ids'=>'1','reporting_ids'=>'1'];
$bad=$post;$bad['branch_code']='';blocked(fn()=>convert_fixture($conn,$bad));
ok(!aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=?",[$sid]),'failed target validation rolls back source retirement');
$target=convert_fixture($conn,$post);
ok((bool)aper_query($conn,'SELECT id FROM audit_cal_inventories WHERE id=?',[$target]),'target persisted');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_daily_activities WHERE id=?",[$sid]),'original source kept');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=? AND action='REMOVE'",[$sid]),'source retired');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_logs WHERE action='ACTIVITY_CONVERT' AND record_id=?",[$target]),'source target audit link');
blocked(fn()=>convert_fixture($conn,$post),409);
session_as(1);$other=$post;$other['source_id']='1';blocked(fn()=>convert_fixture($conn,$other),403);
echo 'CONVERSION assertions='.$GLOBALS['asserts'].PHP_EOL;
''';Path('.work/calendar_edit_v2785/test.php').write_text(s)
