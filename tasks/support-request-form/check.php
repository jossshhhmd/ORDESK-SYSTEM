<?php
/* V2.810 request form + department filing checks. Explicitly isolated local fixtures. Never loads config/database.php or application data.
   Run: php tasks/support-request-form/check.php --group=1|2|3 */
if(PHP_SAPI!=='cli')exit(1);
$arg=$argv[1]??'';if(!preg_match('/^--group=([123])$/D',$arg,$m))exit('Use --group=1|2|3'.PHP_EOL);
$group=(int)$m[1];$root=dirname(__DIR__,2);
$work=$root.'/.work/support_request_form_20261109';if(!is_dir($work))mkdir($work,0777,true);
ini_set('error_log',$work.'/fixture-errors.log');
$sources=['system_support.php','helpers/system_support.php','helpers/support_calendar.php','helpers/live_notifications.php','migrations/system_support_request_department.sql','tasks/support-request-form/check.php'];
$revision=substr(hash('sha256',implode('',array_map(fn($f)=>file_get_contents($root.'/'.$f),$sources))),0,8);
$db='codex_support_v2810_fixture_g'.$group.'_'.$revision.'_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(2));
if(!preg_match('/^codex_support_v2810_fixture_g[123]_[a-f0-9]{8}_[0-9]{14}_[a-f0-9]{4}$/D',$db))exit('Unsafe fixture target');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$conn=new mysqli('127.0.0.1','root','');$conn->set_charset('utf8mb4');
$conn->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$conn->select_db($db);
if($conn->query('SELECT DATABASE()')->fetch_row()[0]!==$db)exit('Wrong fixture database');
register_shutdown_function(function()use($conn,$db){try{$conn->query("DROP DATABASE `$db`");}catch(Throwable $e){error_log('Fixture cleanup: '.$e->getMessage());}});
define('SS_FIXTURE_STORAGE',$work.'/fixture_storage_'.$db);
date_default_timezone_set('Asia/Manila');
require_once $root.'/helpers/support_calendar.php';
$conn->query('CREATE TABLE users(id INT PRIMARY KEY,full_name VARCHAR(160),email VARCHAR(160),role VARCHAR(20),department VARCHAR(120),branch VARCHAR(120),status VARCHAR(20)) ENGINE=InnoDB');
$conn->query("INSERT INTO users VALUES(1,'Fixture Owner','owner@fixture.invalid','ADMIN','MIS','','ACTIVE'),(2,'Audit One','a1@fixture.invalid','STAFF','Audit','','ACTIVE'),(3,'Audit Two','a2@fixture.invalid','STAFF','Audit','','ACTIVE'),(4,'MIS Staff','mis@fixture.invalid','STAFF','MIS','','ACTIVE'),(5,'Audit Gone','a5@fixture.invalid','STAFF','Audit','','INACTIVE'),(6,'Audit Six','a6@fixture.invalid','STAFF','Audit','','ACTIVE'),(7,'Ghost One','g1@fixture.invalid','STAFF','Ghost','','INACTIVE'),(8,'Second Admin','admin2@fixture.invalid','ADMIN','MIS','','ACTIVE')");
function run_sql_file($f){global$conn,$root;$conn->multi_query(file_get_contents($root.'/migrations/'.$f));do{if($res=$conn->store_result())$res->free();}while($conn->more_results()&&$conn->next_result());}
foreach(['system_support_workflow_create.sql','system_support_calendar_create.sql']as$file)run_sql_file($file);
$count=0;
function check($condition,$label){global$count;if(!$condition)throw new RuntimeException('FAIL: '.$label);$count++;}
function fails($fn,$label){try{$fn();}catch(Throwable$e){check(true,$label);return $e->getMessage();}check(false,$label);}
function actor($id){$_SESSION=['user_id'=>$id,'role'=>in_array($id,[1,8],true)?'ADMIN':'STAFF','department'=>in_array($id,[1,4,8],true)?'MIS':'Audit','branch'=>''];}
function token($scope='command'){return ss_new_form_token($scope);}
function n($sql,$p=[]){global$conn;return (int)ss_rows($conn,$sql,$p)[0]['n'];}
function request($extra=[],$tok=null){global$conn;return ss_command($conn,'create_request',array_merge(['request_type'=>'SYSTEM_PROBLEM','subject'=>'Private subject','description'=>'Private description text','module_area'=>'Other','impact'=>'NORMAL','submission_token'=>$tok??token('new_request')],$extra));}
function dept_request($dept,$extra=[],$tok=null){return request(array_merge(['filing_for'=>'department','for_department'=>$dept],$extra),$tok);}
function schedule($dept,$extra=[],$tok=null){return dept_request($dept,array_merge(['schedule_now'=>'1','sched_start'=>'2035-03-10','sched_end'=>'2035-03-12','sched_title'=>'Audit system training','sched_note'=>'Bring laptops'],$extra),$tok);}
function configure(){global$conn;ss_exec($conn,'INSERT INTO system_support_calendar_config(id,owner_user_id,public_owner_label,updated_at) VALUES(1,1,?,NOW())',['Fixture Owner']);}
function ticket($id){global$conn;return ss_rows($conn,'SELECT * FROM system_support_requests WHERE id=?',[$id])[0]??null;}
function html_xpath($html){$doc=new DOMDocument();$old=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="utf-8"?>'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);}

if($group===1){
    // --- Before the manual SQL: ordinary support keeps working, department filing explains itself.
    actor(1);check(ss_ensure_schema($conn),'support readiness does not require the new column');
    check(function_exists('ss_has_for_department')&&!ss_has_for_department($conn),'column is detected as missing before the SQL');
    actor(2);[$id0]=request();check($id0>0&&(int)ticket($id0)['requester_user_id']===2,'ordinary request works before the SQL');
    actor(1);$msg=fails(fn()=>dept_request('Audit'),'department filing is refused before the SQL');check(stripos($msg,'sql')!==false||stripos($msg,'not installed')!==false||stripos($msg,'not available')!==false,'refusal tells the operator the setup is missing');
    run_sql_file('system_support_request_department.sql');
    check(ss_has_for_department($conn),'column exists after the SQL');
    $col=ss_rows($conn,"SHOW COLUMNS FROM system_support_requests LIKE 'for_department'")[0];check($col['Null']==='YES'&&$col['Type']==='varchar(120)','column is nullable varchar(120)');
    // --- Department lists.
    $opts=ss_department_options($conn);check($opts===['Audit','MIS'],'department options come from active users only');
    check(ss_department_member_ids($conn,'Audit',1)===[2,3,6],'members exclude inactive users and other departments');
    check(ss_department_member_ids($conn,'Audit',2)===[3,6],'members exclude the actor');
    // --- Authorization: only a Support operator can set the target department.
    actor(2);[$idF]=dept_request('MIS',['schedule_now'=>'1','sched_start'=>'2035-04-01','sched_end'=>'2035-04-02','sched_title'=>'Forged']);
    $t=ticket($idF);check((int)$t['requester_user_id']===2&&$t['for_department']===null,'forged department from a non-operator is ignored');
    check(n('SELECT COUNT(*) n FROM system_support_calendar_entries')===0,'forged schedule from a non-operator creates nothing');
    // --- Operator files for a department.
    actor(1);$before=n('SELECT COUNT(*) n FROM system_support_requests');
    [$id1,$tk1]=dept_request('Audit');$t=ticket($id1);
    check((int)$t['requester_user_id']===1&&$t['for_department']==='Audit','ticket is owned by the operator and carries the department');
    $h=ss_rows($conn,"SELECT actor_user_id FROM system_support_history WHERE request_id=? AND action_code='CREATE_REQUEST'",[$id1]);check($h&&(int)$h[0]['actor_user_id']===1,'creating history row records the operator');
    check(n("SELECT COUNT(*) n FROM system_support_notification_events WHERE request_id=? AND event_type='REQUEST_CREATED'",[$id1])===0,'no self "needs review" notification for an operator-filed department ticket');
    [$idMe]=request();check(n("SELECT COUNT(*) n FROM system_support_notification_events WHERE request_id=? AND event_type='REQUEST_CREATED'",[$idMe])===1,'filing for myself keeps the normal notification');
    check(ticket($idMe)['for_department']===null,'filing for myself has no department');
    // --- Validation: unknown or inactive-only department saves nothing.
    $c=n('SELECT COUNT(*) n FROM system_support_requests');
    fails(fn()=>dept_request('Nope'),'unknown department is rejected');fails(fn()=>dept_request('Ghost'),'inactive-only department is rejected');fails(fn()=>dept_request(''),'blank department is rejected');
    check(n('SELECT COUNT(*) n FROM system_support_requests')===$c,'rejected filings save nothing');
    fails(fn()=>request(['filing_for'=>'myself','schedule_now'=>'1','sched_start'=>'2035-04-01','sched_end'=>'2035-04-02','sched_title'=>'X']),'schedule without a department is rejected for an operator');
    // --- Retry safety.
    $tok=token('new_request');[$ra]=dept_request('MIS',[],$tok);$c=n('SELECT COUNT(*) n FROM system_support_requests');[$rb]=dept_request('MIS',[],$tok);
    check($ra===$rb&&n('SELECT COUNT(*) n FROM system_support_requests')===$c,'same-token retry returns the same ticket');
    fails(fn()=>dept_request('Audit',[],$tok),'same token with a changed department is refused');
}
if($group===2){
    run_sql_file('system_support_request_department.sql');configure();actor(1);
    // --- Published schedule: one transaction, ticket + entry + link + notifications.
    $t0=n('SELECT COUNT(*) n FROM system_support_requests');
    [$id1,$tk1]=schedule('Audit');$e=ss_rows($conn,'SELECT * FROM system_support_calendar_entries')[0];
    check($e['department']==='Audit'&&$e['publication_state']==='PUBLISHED'&&$e['entry_kind']==='WORK'&&$e['start_date']==='2035-03-10'&&$e['end_date']==='2035-03-12'&&$e['public_title']==='Audit system training'&&$e['public_note']==='Bring laptops','published department entry has the typed public text');
    check(n('SELECT COUNT(*) n FROM system_support_calendar_links WHERE request_id=? AND entry_id=?',[$id1,(int)$e['id']])===1,'entry is linked to the new ticket');
    check(n('SELECT COUNT(*) n FROM system_support_requests')===$t0+1,'one ticket created');
    $ev=ss_rows($conn,"SELECT target_user_id,title,message,request_id FROM system_support_notification_events WHERE event_type='DEPARTMENT_SCHEDULED' ORDER BY target_user_id");
    check(array_column($ev,'target_user_id')===[2,3,6],'each active department member is notified once, nobody else');
    $text=json_encode($ev);check(strpos($text,'Audit system training')!==false&&strpos($text,'2035-03-10')!==false,'notification carries the public title and dates');
    foreach(['Private subject','Private description text',$tk1]as$secret)check(strpos($text,$secret)===false,'notification never carries private ticket text or number');
    check(n("SELECT COUNT(*) n FROM system_support_notification_events WHERE target_user_id=1 AND event_type IN ('SCHEDULE_UPDATED','REQUEST_CREATED')")===0,'operator gets no notification about his own action');
    $pub=json_encode(sc_list_range($conn,'2035-03-01','2035-03-31','Audit',false));
    check(strpos($pub,'Audit system training')!==false,'department sees the schedule in the public calendar');
    foreach(['Private subject','Private description text',$tk1]as$secret)check(strpos($pub,$secret)===false,'public calendar never exposes private ticket text');
    // --- Retry creates no duplicates.
    $tok=token('new_request');[$ra]=schedule('MIS',['sched_start'=>'2035-05-01','sched_end'=>'2035-05-01','sched_title'=>'MIS slot'],$tok);
    $e1=n('SELECT COUNT(*) n FROM system_support_calendar_entries');$v1=n("SELECT COUNT(*) n FROM system_support_notification_events WHERE event_type='DEPARTMENT_SCHEDULED'");$r1=n('SELECT COUNT(*) n FROM system_support_requests');
    [$rb]=schedule('MIS',['sched_start'=>'2035-05-01','sched_end'=>'2035-05-01','sched_title'=>'MIS slot'],$tok);
    check($ra===$rb&&n('SELECT COUNT(*) n FROM system_support_calendar_entries')===$e1&&n("SELECT COUNT(*) n FROM system_support_notification_events WHERE event_type='DEPARTMENT_SCHEDULED'")===$v1&&n('SELECT COUNT(*) n FROM system_support_requests')===$r1,'same-token retry creates no duplicate ticket, entry or notification');
    // --- Draft opt-out: nothing public, nobody notified.
    $v0=n("SELECT COUNT(*) n FROM system_support_notification_events WHERE event_type='DEPARTMENT_SCHEDULED'");
    schedule('Audit',['sched_start'=>'2035-06-01','sched_end'=>'2035-06-02','sched_title'=>'Draft slot','sched_draft'=>'1']);
    $d=ss_rows($conn,"SELECT * FROM system_support_calendar_entries WHERE public_title='Draft slot'")[0];check($d['publication_state']==='DRAFT','keep-as-draft stores a draft');
    check(n("SELECT COUNT(*) n FROM system_support_notification_events WHERE event_type='DEPARTMENT_SCHEDULED'")===$v0,'draft notifies nobody');
    check(strpos(json_encode(sc_list_range($conn,'2035-06-01','2035-06-30','Audit',false)),'Draft slot')===false,'draft is not in the public calendar');
    // --- Atomic failures save nothing and name the cause.
    $snap=fn()=>[n('SELECT COUNT(*) n FROM system_support_requests'),n('SELECT COUNT(*) n FROM system_support_calendar_entries'),n('SELECT COUNT(*) n FROM system_support_calendar_links'),n('SELECT COUNT(*) n FROM system_support_notification_events'),n('SELECT COUNT(*) n FROM system_support_history')];
    $s=$snap();$m=fails(fn()=>schedule('Audit',['sched_start'=>'2035-03-11','sched_end'=>'2035-03-11','sched_title'=>'Overlap']),'overlap without a reason is refused');check(stripos($m,'overlap')!==false,'overlap message is clear');check($snap()===$s,'overlap saves nothing (all-or-nothing)');
    [$idOv]=schedule('Audit',['sched_start'=>'2035-03-11','sched_end'=>'2035-03-11','sched_title'=>'Overlap ok','sched_reason'=>'Different team room']);check($idOv>0&&n("SELECT COUNT(*) n FROM system_support_calendar_entries WHERE public_title='Overlap ok'")===1,'overlap with an explicit reason succeeds');
    $s=$snap();
    fails(fn()=>schedule('Audit',['sched_title'=>'','sched_start'=>'2035-07-01','sched_end'=>'2035-07-02']),'blank calendar title is refused (never default to the private subject)');
    fails(fn()=>schedule('Audit',['sched_start'=>'2035-07-05','sched_end'=>'2035-07-01']),'end before start is refused');
    fails(fn()=>schedule('Audit',['sched_start'=>'not-a-date','sched_end'=>'2035-07-01']),'invalid date is refused');
    check($snap()===$s,'invalid schedule input saves nothing');
    actor(8);fails(fn()=>schedule('Audit',['sched_start'=>'2035-08-01','sched_end'=>'2035-08-01','sched_title'=>'Not owner']),'an operator who is not the calendar owner cannot schedule');check($snap()===$s,'non-owner attempt saves nothing');
    actor(1);ss_exec($conn,'DELETE FROM system_support_calendar_config WHERE id=1');
    fails(fn()=>schedule('Audit',['sched_start'=>'2035-08-01','sched_end'=>'2035-08-01','sched_title'=>'No calendar']),'unavailable calendar refuses schedule-now');check($snap()===$s,'unavailable calendar saves nothing');
    [$idPlain]=dept_request('Audit');check($idPlain>0,'department ticket without a schedule still works when the calendar is unavailable');
    // --- Existing calendar command still works after the extraction.
    configure();$t=token('calendar');$v=['action'=>'save','entry_kind'=>'WORK','public_title'=>'Plain entry','department'=>'MIS','start_date'=>'2035-09-01','end_date'=>'2035-09-01','publication_state'=>'PUBLISHED','standalone_stage'=>'PLANNED','submission_token'=>$t];
    fails(fn()=>sc_apply_command($conn,$v),'calendar command still requires the preview');
    $_SESSION['sc_previews'][$t]=hash('sha256',json_encode(sc_normalize($v),JSON_THROW_ON_ERROR));check(sc_apply_command($conn,$v)>0,'calendar command still saves after the preview');
}
if($group===3){
    run_sql_file('system_support_request_department.sql');
    $page=file_get_contents($root.'/system_support.php');
    $a=strpos($page,'/* ss-new-form:start */');$b=strpos($page,'/* ss-new-form:end */');
    check($a!==false&&$b!==false&&$b>$a,'new-request form has render markers');
    $fragment=substr($page,$a,$b-$a);$fragment=substr($fragment,strpos($fragment,'?>')+2);
    if(!function_exists('csrf_field')){function csrf_field(){return '<input type="hidden" name="csrf_token" value="x">';}}
    if(!function_exists('ss_form_identity')){function ss_form_identity($r=null){return '<input type="hidden" name="submission_token" value="'.str_repeat('a',64).'"><input type="hidden" name="expected_version" value="0">';}}
    function form_html($o=[]){global$fragment;
        $v=array_merge(['mode'=>'new','isSupportOperator'=>false,'deptReady'=>true,'scheduleReady'=>true,'scheduleHint'=>'','fileDepartments'=>['Audit','MIS'],'requestDraft'=>[],'calendarContext'=>[],'request'=>null,'newRequestToken'=>str_repeat('a',64),'currentPagePath'=>'audit_dashboard.php','currentModule'=>'Audit Dashboard','preferredStart'=>'','preferredEnd'=>'','preferredNote'=>'','preferencesOpen'=>false],$o);
        extract($v);$types=ss_request_types();$impacts=ss_impacts();$moduleOptions=ss_module_options();
        ob_start();try{eval('?>'.$fragment);return ob_get_contents();}finally{ob_end_clean();}
    }
    $h=form_html();$x=html_xpath($h);
    check($x->query('//*[contains(@class,"ss-step")]')->length===4,'form has four numbered sections');
    check($x->query('//*[contains(@class,"ss-type")]//input[@name="request_type"]')->length===7,'seven request types');
    check($x->query('//div[@class="ss-type"]//*[contains(@class,"ss-type-hint")]')->length===7,'every type card has a one-line hint');
    check($x->query('//select[@id="module_area"]')->length===1&&$x->query('//input[@id="module_area"]')->length===0,'module is a real select');
    check($x->query('//select[@id="module_area"]/option[@selected][.="Audit Dashboard"]')->length===1,'module is pre-filled from the page the user came from');
    check($x->query('//details')->length===0,'nothing is collapsed: dates are visible');
    check($x->query('//input[@name="preferred_start_date"]')->length===1&&$x->query('//input[@name="preferred_end_date"]')->length===1&&$x->query('//textarea[@name="preferred_date_note"]')->length===1,'preferred date fields are present');
    foreach(['Can wait','Slows my work','I cannot work']as$w)check(strpos($h,$w)!==false,"impact wording: $w");
    foreach(['MINOR','NORMAL','BLOCKING']as$val)check($x->query('//input[@name="impact"][@value="'.$val.'"]')->length===1,"impact value $val is unchanged");
    check(substr_count($h,'Tell us what you need')===1,'the heading text is not repeated as a field label');
    check(strpos($h,'style=')===false,'no inline style attributes');
    check($x->query('//input[@type="file"][@name="attachments[]"]')->length===1&&$x->query('//label[@for="support-attachments"]')->length>=1,'real file input stays (no-JS and keyboard safe)');
    check($x->query('//button[@type="submit"]')->length===1,'one submit button');
    check($x->query('//*[@name="filing_for"]')->length===0&&$x->query('//*[@name="schedule_now"]')->length===0,'operator tools are hidden from ordinary users');
    $o=html_xpath(form_html(['isSupportOperator'=>true]));
    check($o->query('//input[@name="filing_for"]')->length===2,'operator sees Myself / A department');
    check($o->query('//select[@name="for_department"]/option[.="Audit"]')->length===1&&$o->query('//select[@name="for_department"]/option[.="Ghost"]')->length===0,'department select lists only active departments');
    check($o->query('//input[@name="schedule_now"]')->length===1&&$o->query('//input[@name="sched_start"]')->length===1&&$o->query('//input[@name="sched_title"]')->length===1&&$o->query('//input[@name="sched_draft"]')->length===1&&$o->query('//input[@name="sched_reason"]')->length===1,'operator sees the schedule-now fields');
    $nc=html_xpath(form_html(['isSupportOperator'=>true,'deptReady'=>false]));
    check($nc->query('//input[@name="filing_for"][@value="department"]')->length===0&&strpos($nc->document->saveHTML(),'system_support_request_department.sql')!==false,'missing column hides the department option and names the SQL');
    $ns=html_xpath(form_html(['isSupportOperator'=>true,'scheduleReady'=>false,'scheduleHint'=>'The calendar owner setup is incomplete.']));
    check($ns->query('//input[@name="schedule_now"]')->length===0&&strpos($ns->document->saveHTML(),'calendar owner setup is incomplete')!==false,'schedule-now is hidden with a reason when the calendar is not ready');
    $d=form_html(['requestDraft'=>['subject'=>'Kept subject','description'=>'Kept text','impact'=>'BLOCKING','request_type'=>'NEW_FEATURE','preferred_start_date'=>'2035-01-02']]);
    check(strpos($d,'Kept subject')!==false&&strpos($d,'Kept text')!==false,'failed submission keeps text');
    // --- Department ticket is labelled on the page.
    check(strpos($page,'ss-for-dept')!==false&&substr_count($page,'For: ')>=2,'lists and detail show "For: <department>"');
    // --- Live notification rendering (real block, stubbed data source).
    $live=file_get_contents($root.'/helpers/live_notifications.php');
    $s=strpos($live,'/* SYSTEM SUPPORT');$e=strpos($live,'/* Apply per-user read state. */');check($s!==false&&$e>$s,'live notification support block found');
    function ordesk_live_table_exists($c,$t){return true;}
    function ordesk_live_rows($c,$sql,$types='',...$p){global$liveRows;return $liveRows;}
    function ordesk_live_event_key($m,$r,$k,$s,$x=''){return $m.':'.$r.':'.$k.':'.$x;}
    function ordesk_live_add(&$items,$module,$rid,$ref,$kind,$status,$title,$msg,$url,$label,$prio,$at,$act=true,$extra=''){$items[]=compact('module','rid','ref','kind','title','msg','url','label');}
    $liveRows=[['event_id'=>1,'request_id'=>77,'event_type'=>'DEPARTMENT_SCHEDULED','title'=>'Support schedule: Audit','message'=>'Audit system training is scheduled 2035-03-10 to 2035-03-12.','actionable'=>0,'created_at'=>'2035-03-01 08:00:00','ticket_no'=>'SUP-SECRET-1','status'=>'NEEDS_REVIEW','assigned_to_user_id'=>0,'requester_user_id'=>1,'current_event'=>1],
               ['event_id'=>2,'request_id'=>78,'event_type'=>'STATUS_CHANGED','title'=>'Support update','message'=>'Your support request status has changed.','actionable'=>0,'created_at'=>'2035-03-01 09:00:00','ticket_no'=>'SUP-REAL-2','status'=>'RESOLVED','assigned_to_user_id'=>0,'requester_user_id'=>2,'current_event'=>1]];
    $items=[];$supportReadAliases=[];$isSupportOperator=false;$ctx=['user_id'=>2];$liveConn=$conn;
    $block=substr($live,$s,$e-$s);(function()use($block,&$items,$isSupportOperator,$ctx,$conn){eval($block);})();
    check(count($items)===2,'both events are rendered');
    $dept=$items[0];check($dept['url']==='support_calendar.php'&&$dept['label']==='Open Calendar','department notification links to the calendar, not the ticket');
    check(strpos(json_encode($dept),'SUP-SECRET-1')===false,'department notification never shows the ticket number');
    check($items[1]['url']==='system_support.php?mode=detail&request_id=78'&&$items[1]['ref']==='SUP-REAL-2','other notifications are unchanged');
}
echo "OK group $group: $count assertions, revision $revision".PHP_EOL;
