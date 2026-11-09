from edit import *
name='tasks/support-calendar/check.php'
s=read(name)
s=s.replace("$root.'/.work/support_calendar_fix_20261109/fixture-errors.log'", "$root.'/.work/support_experience_20261109/fixture-errors.log'")
s=s.replace("$sources=['tasks", "$sources=['assets/support_calendar.js','assets/support_ui.css','tasks",1)
s=s.replace("$owner=false;$error='';", "$display='calendar';$gantt=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];$today=date('Y-m-d');$past=$day<$today;$requestDay=$past?$today:$day;$requestUrl=ss_calendar_request_url($requestDay,['date'=>$date,'day'=>$day,'view'=>$view]);$dayTotal=count($dayEntries);$daySize=15;$visibleDayEntries=$dayEntries;\n    $owner=false;$error='';",1)
# dayEntries is initialized later in the existing fragment renderer.
s=s.replace("$dayTotal=count($dayEntries);$daySize=15;$visibleDayEntries=$dayEntries;", "$daySize=15;",1)
s=s.replace("    ob_start();try{eval('?>'.$html);", "    $dayTotal=count($dayEntries);$visibleDayEntries=$dayEntries;\n    ob_start();try{eval('?>'.$html);",1)
s=s.replace("global $root;$_GET=$query;$page=", "global $root;$_GET=$query;$mode='new';$error='';$page=",1)
s=s.replace("assets/support_calendar.css?v=2.806", "assets/support_calendar.css?v=2.807")
context=r'''
    $context=ss_calendar_context(['date'=>'2035-02-01','day'=>'2035-02-03','view'=>'week','display'=>'gantt','department'=>'Audit','stage'=>'Planned','edit'=>'99','return_to'=>'https://evil.invalid']);
    check(count($context)===6&&!isset($context['edit'])&&!isset($context['return_to']),'return context excludes editor and arbitrary destinations');
    check(str_starts_with(ss_calendar_return($context),'support_calendar.php?')&&str_ends_with(ss_calendar_return($context),'#day-list'),'calendar return is local with panel anchor');
    check(ss_calendar_context(['date'=>['2035-01-01']])===[]&&ss_calendar_context(['view'=>'https://evil.invalid'])===[]&&ss_calendar_context(['stage'=>'UNTRUSTED'])===[],'invalid context rejected');
    $url=ss_calendar_request_url('2035-02-03',$context);parse_str(parse_url($url,PHP_URL_QUERY),$handoff);
    check($handoff['preferred_date']==='2035-02-03'&&$handoff['calendar']===$context,'date and return context survive handoff');
'''
s=s.replace("    $unavailable=calendar_view();",context+"    $unavailable=calendar_view();",1)
intake=r'''
    check(ss_calendar_preferences(['preferred_date'=>'2020-01-01'],null)[3]!=='','past selected day gets visible recoverable error');
    check(ss_calendar_preferences(['preferred_date'=>'2035-02-30'],null)[3]!=='','invalid selected day gets recoverable error');
    $cleared=['action'=>'create_request','fields'=>['preferred_start_date'=>'','preferred_end_date'=>'','preferred_date_note'=>'']];
    check(ss_calendar_preferences(['preferred_date'=>'2035-02-03'],$cleared)===['','','',''],'intentionally cleared preferences override query');
'''
s=s.replace("    $draft=['action'=>'create_request'",intake+"    $draft=['action'=>'create_request'",1)
# Append query assertions at the end of group 3, before the final closing brace.
end=s.rindex('\n}',0,s.rindex('echo json_encode'))
gantt=r'''
    actor(1);$fixtureStart='2040-02-01';$fixtureEnd='2040-02-29';
    $insert=function($title,$kind='WORK',$publication='PUBLISHED',$parent=null,$stage='IN_PROGRESS')use($conn){ss_exec($conn,'INSERT INTO system_support_calendar_entries(owner_user_id,entry_kind,department,start_date,end_date,public_title,public_note,publication_state,parent_focus_id,standalone_stage,created_at,updated_at) VALUES(1,?,?,?,?,?,?,?,?,?,NOW(),NOW())',[$kind,'Gantt fixture','2040-02-01','2040-02-29',$title,'Safe public note',$publication,$parent,$stage]);return (int)$conn->insert_id;};
    $focus=$insert('Public focus','FOCUS');$hidden=$insert('PRIVATE DRAFT TITLE','FOCUS','DRAFT');
    for($i=0;$i<29;$i++)$insert('Work '.$i,'WORK','PUBLISHED',$i===28?$hidden:$focus,$i<6?'COMPLETED':'IN_PROGRESS');
    $cancelled=$insert('Cancelled fixture','WORK','CANCELLED');
    $draftId=$insert('PRIVATE WORK DRAFT','WORK','DRAFT');
    actor(2);$first=sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'Gantt fixture');$second=sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'Gantt fixture','',2);
    check($first['total']===31&&count($first['rows'])===25&&count($second['rows'])===6,'Gantt 25-row pagination has complete matching count');
    check(!array_intersect(array_column($first['rows'],'id'),array_column($second['rows'],'id')),'Gantt pages are stable and disjoint');
    $all=array_merge($first['rows'],$second['rows']);$by=array_column($all,null,'id');
    check(!isset($by[$hidden])&&!isset($by[$draftId])&&!str_contains(json_encode($all),'PRIVATE'),'drafts and private parent names excluded even from chart JSON');
    $hiddenChildren=array_filter($all,fn($row)=>$row['public_title']==='Work 28');$hiddenChild=array_values($hiddenChildren)[0];
    check($hiddenChild['parent_focus_id']===null&&$hiddenChild['parent_title']==='','inaccessible parent reference removed');
    check($by[$focus]['progress']===['Completed'=>6,'In Progress'=>22]||$by[$focus]['progress']===['In Progress'=>22,'Completed'=>6],'focus counts include all published children beyond displayed page');
    $filtered=sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'Gantt fixture','Completed');
    check($filtered['total']===7&&count($filtered['rows'])===7,'stage predicate and COUNT agree before LIMIT');
    check(sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'Gantt fixture','',999)['page']===2,'out-of-range Gantt page clamps safely');
    check($by[$cancelled]['publication_state']==='CANCELLED','cancelled allocation remains explicitly labelled');
    actor(1);check(sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'Gantt fixture')['total']===31,'owner Gantt does not include private drafts');
    fails(fn()=>sc_gantt_page($conn,'2040-01-01','2040-04-01'),'oversized Gantt window rejected');fails(fn()=>sc_gantt_page($conn,$fixtureStart,$fixtureEnd,'','SQL injection'),'unknown stage rejected');
    $client=file_get_contents($root.'/assets/support_calendar.js');
    check(str_contains($client,'readonly: true')&&str_contains($client,'readonly_dates: true')&&str_contains($client,'popup: () => false')&&!str_contains($client,'on_date_change'),'timeline has no editing callback');
    check(str_contains($client,'request !== pending')&&str_contains($client,'AbortController')&&str_contains($client,'event.defaultPrevented'),'day selection handles racing responses and discard guard');
    check(strpos($calendar,'id="day-list"')<strpos($calendar,'sc-calendar"'),'selected-day action is before the calendar grid');
    check(str_contains($page,"'calendar'=>\$returnContext")&&str_contains($page,"'system_support.php?mode=new'.\$contextQuery"),'failed request preserves normalized return context');
'''
s=s[:end]+gantt+s[end:]
write(name,s)
print('Extended existing three fixture groups; prior regression assertions retained.')
