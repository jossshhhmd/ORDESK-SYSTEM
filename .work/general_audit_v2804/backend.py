from pathlib import Path
def edit(name,old,new):
    p=Path(name);s=p.read_bytes().decode();crlf='\r\n' in s;s=s.replace('\r\n','\n')
    assert old in s,(name,old[:100]);s=s.replace(old,new,1)
    p.write_bytes((s.replace('\n','\r\n') if crlf else s).encode())
edit('helpers/audit_calendar_requests.php',"require_once __DIR__.'/audit_personnel.php';","require_once __DIR__.'/audit_personnel.php';\nrequire_once __DIR__.'/audit_calendar_instructions.php';")
edit('helpers/audit_calendar_requests.php',"$time=acn_text($post['time_text']??'',40,false);$text='H.O'.($time!==''?' '.$time:'');\n    $ids=$post['staff_ids']??null;\n    if(!is_array($ids)||!$ids||count($ids)>100)throw new RuntimeException('Select one or more active staff (up to 100).',422);\n    foreach($ids as $id)if(!is_string($id)||!ctype_digit($id)||(int)$id<1)throw new RuntimeException('Select valid staff.',422);\n    $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids,SORT_NUMERIC);\n    return aper_tx($conn,function()use($conn,$post,$key,$days,$text,$ids) {", """aci_require_ready($conn);
    $section=$post['section_code']??null;
    if(!is_string($section)||!isset(aci_sections()[$section]))throw new RuntimeException('Choose a Head Office section.',422);
    $time=acn_text($post['time_text']??'',40,false);$text='H.O - '.aci_sections()[$section].($time!==''?' / '.$time:'');
    $ids=aci_ids($post['staff_ids']??null);
    $instructions=aci_instructions($post['instructions']??null,$ids);
    if(($post['assignment_complete']??'')!=='1')throw new RuntimeException('Incomplete assignment input. Check PHP input limits and retry.',422);
    return aper_tx($conn,function()use($conn,$post,$key,$days,$text,$ids,$section,$instructions) {""")
edit('helpers/audit_calendar_requests.php',"            return count($old);","""            $saved=aci_load($conn,'NATIVE',array_column($old,'id'));
            foreach($old as $r)if(($saved[$r['id']][$r['employee_id']]??null)!==['section_code'=>$section,'section'=>aci_sections()[$section],'remarks'=>$instructions[(int)$r['employee_id']]])throw new RuntimeException('Form already saved with different instructions. Reload it.',409);
            return count($old);""")
edit('helpers/audit_calendar_requests.php',"acn_assert_free($conn,$person,$days);acn_insert_daily($conn,$person,$days[0],$text,'HO',$key,null,$actor);","acn_assert_free($conn,$person,$days);acn_insert_daily($conn,$person,$days[0],$text,'HO',$key,null,$actor);\n            aci_save($conn,'NATIVE',mysqli_insert_id($conn),[$id=>$instructions[$id]],$section,$actor);")
# Branch validation lives in shared membership preparation, covering both forms.
edit('helpers/audit_personnel.php',"    $out=[];\n    foreach(['physical'=>'physical_by','reporting'=>'reporting_by']as $kind=>$field){","""    $structured=($post['assignment_flow']??'')==='1';
    $replace=$structured||!$existing||($post['replace_physical']??'')==='1'||($post['replace_reporting']??'')==='1';
    $instructions=null;
    if($replace) {
        if(!$structured)throw new RuntimeException('Use the personnel/duty/instruction assignment form to create or replace a team.',422);
        aci_require_ready($conn);
        if(($post['assignment_complete']??'')!=='1')throw new RuntimeException('Incomplete assignment input. Check PHP input limits and retry.',422);
        $team=aci_branch_input($post);$instructions=$team['instructions'];
        $post=array_merge($post,$team,['replace_physical'=>'1','replace_reporting'=>'1']);
        $allowed=['REGULAR','REGULAR INVENTORY','SPECIAL INVENTORY','TURNOVER INVENTORY'];
        if(!in_array($post['inventory_type']??null,$allowed,true)&&(!$existing||($post['inventory_type']??null)!==$existing['inventory_type']))throw new RuntimeException('Choose Regular, Special or Turnover Inventory.',422);
    }
    $out=['instructions'=>$instructions];
    foreach(['physical'=>'physical_by','reporting'=>'reporting_by']as $kind=>$field){""")
edit('helpers/audit_calendar_corrections.php',"    return $out;\n}\nfunction acx_payload", """    $nativeIds=array_column(array_filter($out,fn($r)=>$r['kind_code']==='NATIVE'),'id');
    $instructions=aci_load($conn,'NATIVE',$nativeIds);
    foreach($out as &$row)$row['instruction']=$row['kind_code']==='NATIVE'?($instructions[$row['id']][(int)$row['employee_id']]??null):null;
    unset($row);
    return $out;
}
function acx_payload""")
edit('helpers/audit_calendar_corrections.php',"'revision'=>(string)($row['correction_id']??'0')];","'revision'=>(string)($row['correction_id']??'0'),'instruction'=>$row['instruction']??null];")
edit('helpers/audit_calendar_corrections.php',"        aper_query($conn,'INSERT INTO audit_cal_activity_corrections", """        if($kind==='NATIVE'&&$action==='EDIT') {
            $saved=aci_load($conn,'NATIVE',[$id]);
            $previous=(int)($last['employee_id']??$original['employee_id']);
            if($saved) {
                $current=$saved[$id][$previous]??null;
                if(!$current)throw new RuntimeException('The current assignment instruction is unavailable. Contact your administrator.',503);
                if((int)$employee!==$previous||array_key_exists('instruction_remarks',$post)) {
                    $remarks=aci_instructions([(int)$employee=>$post['instruction_remarks']??null],[(int)$employee]);
                    aci_save($conn,'NATIVE',$id,$remarks,$current['section_code'],$actor);
                }
            }
        }
        aper_query($conn,'INSERT INTO audit_cal_activity_corrections""")
edit('helpers/audit_calendar.php',"strpos($text, 'TAKE') !== false ||", "strpos($text, 'TAKE') !== false || strpos($text, 'TURNOVER') !== false ||")
edit('helpers/audit_calendar.php',"$canManage, $dueDays, $today)\n    {\n        $out = [];", "$canManage, $dueDays, $today, $withInstructions = false)\n    {\n        $out = [];\n        $instructions = $withInstructions && $canManage && af_coordinator() ? aci_load($conn, 'INVENTORY', array_column($rows, 'id')) : [];")
edit('helpers/audit_calendar.php',"'rm' => $r['remarks'], 'src'", "'instructions' => $instructions[$r['id']] ?? [],\n                'rm' => $r['remarks'], 'src'")
edit('audit_calendar.php',"                acn_inventory_guard($conn,$id);","""                if($assignment['instructions']!==null)aci_save($conn,'INVENTORY',$id,$assignment['instructions'],'',acn_actor($conn));
                acn_inventory_guard($conn,$id);""")
# Own rows carry only the authenticated employee's instruction; prefetch once per result batch.
edit('helpers/audit_field_operations.php',"$employee = 0, $branchNames = null)","$employee = 0, $branchNames = null, $instructions = null)")
edit('helpers/audit_field_operations.php',"    return ['id'=>(int)$row['id'],'branch_code'", "    if($instructions===null)$instructions=$employee?aci_load($conn,'INVENTORY',[$row['id']],$employee):[];\n    return ['instruction'=>$instructions[$row['id']][$employee]??null,'inventory_type'=>$row['inventory_type'],'id'=>(int)$row['id'],'branch_code'")
edit('helpers/audit_field_operations.php',"        $out['groups'][$group] = ['total'", "        $instructions=aci_load($conn,'INVENTORY',array_column($rows,'id'),$person['id']);\n        $out['groups'][$group] = ['total'")
edit('helpers/audit_field_operations.php',"af_summary($conn,$r,$person['id'],$branchNames)","af_summary($conn,$r,$person['id'],$branchNames,$instructions)")
edit('helpers/audit_field_operations.php',"    $out['rows'] = array_map", "    $instructions=aci_load($conn,'INVENTORY',array_column($rows,'id'),$person['id']);\n    $out['rows'] = array_map")
edit('helpers/audit_field_operations.php',"af_summary($conn,$row,$person['id'],$names), $rows)","af_summary($conn,$row,$person['id'],$names,$instructions), $rows)")
edit('helpers/audit_field_operations.php',"    $out['undated'] = array_map", "    $instructions=aci_load($conn,'INVENTORY',array_column($undated,'id'),$person['id']);\n    $out['undated'] = array_map")
edit('helpers/audit_field_operations.php',"af_summary($conn,$row,$person['id'],$names), $undated)","af_summary($conn,$row,$person['id'],$names,$instructions), $undated)")
edit('helpers/audit_field_operations.php',"    foreach ($team as &$member) {", "    $instructions=aci_load($conn,'INVENTORY',[$id],af_coordinator()?null:(int)($person['id']??0));\n    foreach ($team as &$member) {\n        $member['instruction']=$instructions[$id][$member['employee_id']]??null;")
print('Backend integration applied')
