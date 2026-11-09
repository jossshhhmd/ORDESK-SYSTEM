<?php
/* Explicitly isolated local fixtures. Never load config/database.php or application data. */
if(PHP_SAPI!=='cli')exit(1);
$arg=$argv[1]??'';if(!preg_match('/^--group=([123])$/D',$arg,$m))exit('Use --group=1|2|3'.PHP_EOL);
$group=(int)$m[1];$root=dirname(__DIR__,2);
ini_set('error_log',$root.'/.work/support_experience_20261109/fixture-errors.log');
$sources=['assets/support_calendar.js','assets/support_ui.css','tasks/support-calendar/check.php','helpers/system_support.php','helpers/support_calendar.php','support_calendar.php','system_support.php','sidebar.php','assets/support_calendar.css'];
$revision=substr(hash('sha256',implode('',array_map(fn($f)=>file_get_contents($root.'/'.$f),$sources))),0,8);
$db='codex_support_v2806_fixture_g'.$group.'_'.$revision.'_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(2));
if(!preg_match('/^codex_support_v2806_fixture_g[123]_[a-f0-9]{8}_[0-9]{14}_[a-f0-9]{4}$/D',$db))exit('Unsafe fixture target');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$conn=new mysqli('127.0.0.1','root','');$conn->set_charset('utf8mb4');
if($conn->query("SHOW DATABASES LIKE '$db'")->num_rows)exit('Fixture already exists; choose an explicitly reviewed fresh fixture run rather than overwriting data.'.PHP_EOL);
$conn->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$conn->select_db($db);
if($conn->query('SELECT DATABASE()')->fetch_row()[0]!==$db)exit('Wrong fixture database');
// V2.808: drop only the fixture this run created, so test runs never pile up databases on the machine.
register_shutdown_function(function()use($conn,$db){try{$conn->query("DROP DATABASE `$db`");}catch(Throwable $e){error_log('Fixture cleanup: '.$e->getMessage());}});
$root=dirname(__DIR__,2);define('SS_FIXTURE_STORAGE',$root.'/.work/support_calendar_fix_20261109/fixture_storage_'.$db);
date_default_timezone_set('Asia/Manila');
require_once $root.'/helpers/support_calendar.php';
$conn->query('CREATE TABLE users(id INT PRIMARY KEY,full_name VARCHAR(160),email VARCHAR(160),role VARCHAR(20),department VARCHAR(120),branch VARCHAR(120),status VARCHAR(20)) ENGINE=InnoDB');
$conn->query("INSERT INTO users VALUES(1,'Fixture Owner','owner@fixture.invalid','ADMIN','MIS','','ACTIVE'),(2,'Fixture Requester','requester@fixture.invalid','STAFF','Audit','','ACTIVE'),(3,'Fixture Stranger','stranger@fixture.invalid','STAFF','Audit','','ACTIVE'),(4,'Fixture MIS','mis@fixture.invalid','STAFF','MIS','','ACTIVE')");
foreach(['system_support_workflow_create.sql','system_support_calendar_create.sql']as$file){$sql=file_get_contents($root.'/migrations/'.$file);$conn->multi_query($sql);do{if($res=$conn->store_result())$res->free();}while($conn->more_results()&&$conn->next_result());}
$count=0;
function check($condition,$label){global$count;if(!$condition)throw new RuntimeException('FAIL: '.$label);$count++;}
function fails($fn,$label){try{$fn();}catch(Throwable$e){check(true,$label);return;}check(false,$label);}
function actor($id){$_SESSION=['user_id'=>$id,'role'=>$id===1?'ADMIN':'STAFF','department'=>$id===1||$id===4?'MIS':'Audit','branch'=>''];}
function token($scope='command'){return ss_new_form_token($scope);}
function request($extra=[]){global$conn;return ss_command($conn,'create_request',array_merge(['request_type'=>'SYSTEM_PROBLEM','subject'=>'Fixture request','description'=>'Fixture private description','module_area'=>'Other','impact'=>'NORMAL','submission_token'=>token('new_request')],$extra));}
function command($action,$id,$extra=[]){global$conn;$r=ss_get_request($conn,$id);return ss_command($conn,$action,array_merge(['request_id'=>(string)$id,'expected_version'=>(string)$r['workflow_version'],'submission_token'=>token()],$extra));}
function configure(){global$conn;ss_exec($conn,'INSERT INTO system_support_calendar_config(id,owner_user_id,public_owner_label,updated_at) VALUES(1,1,?,NOW())',['Fixture Owner']);}
function calendar($extra=[]){global$conn;$t=token('calendar');$v=array_merge(['action'=>'save','entry_kind'=>'WORK','public_title'=>'Safe work','department'=>'Audit','start_date'=>date('Y-m-d'),'end_date'=>date('Y-m-d'),'publication_state'=>'PUBLISHED','standalone_stage'=>'PLANNED','submission_token'=>$t],$extra);$normalized=sc_normalize($v);$_SESSION['sc_previews'][$t]=hash('sha256',json_encode($normalized,JSON_THROW_ON_ERROR));return [$v,sc_apply_command($conn,$v)];}
// Evaluate only real presentation fragments; never include an application controller/bootstrap.
function calendar_view($config=null,$entries=[],$calendarLoaded=false,$workflowReady=true,$operator=false,$setupReason='MISSING_CONFIG',$renderDate='2035-02-01',$renderDisplay='calendar',$renderGantt=null,$renderDetail=null,$renderOwner=false) {
    global $root;
    $source=file_get_contents($root.'/support_calendar.php');
    if(!function_exists('sc_url')){preg_match('/function sc_url\(.*?\n\}/s',$source,$m);if(!$m)throw new RuntimeException('Missing calendar URL function');eval($m[0]);}
    $html=substr($source,strpos($source,'<!DOCTYPE html>'));
    $html=str_replace("<?php include __DIR__.'/sidebar.php'; ?>",'',$html);
    $_GET=[];$view='month';$date=$day=$renderDate;[$from,$to]=sc_window($date,$view);$d=new DateTimeImmutable($date);$prev=$d->modify('first day of previous month');$next=$d->modify('first day of next month');
    $display=$renderDisplay;$gantt=$renderGantt??['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];$today=date('Y-m-d');$past=$day<$today;$requestDay=$past?$today:$day;$requestUrl=ss_calendar_request_url($requestDay,['date'=>$date,'day'=>$day,'view'=>$view]);$daySize=15;
    $owner=$renderOwner;$error='';$form=null;$preview=false;$department=$stage='';$detail=$renderDetail;$evidence=[];$publicHistory=[];$historyTotal=0;$historyPage=1;$ticketLinks=[];$departments=['Audit','MIS'];$editing=false;$dayPage=1;$dayEntries=array_values(array_filter($entries,fn($e)=>$e['start_date']<=$day&&$e['end_date']>=$day));$isSupportOperator=$operator;
    $dayTotal=count($dayEntries);$visibleDayEntries=$dayEntries;
    ob_start();try{eval('?>'.$html);return ob_get_contents();}finally{ob_end_clean();}
}
function preference_view($query=[],$savedDraft=null) {
    global $root;$_GET=$query;$mode='new';$error='';$page=file_get_contents($root.'/system_support.php');
    if(preg_match('/^\$preferredStart=.*?(?=^\$types =)/ms',$page,$m))eval($m[0]);
    // V2.810 (approved spec): the preferred dates are always visible, so extract the visible date block instead of a <details> section.
    $start=strpos($page,'<div class="ss-label ss-section-gap" id="ss-dates-label">');$note=strpos($page,'id="preferred-note"');$end=$note===false?false:strpos($page,'</textarea></div>',$note);
    if($start===false||$end===false)throw new RuntimeException('Missing preferred date form');
    $preferredStart=$preferredStart??'';$preferredEnd=$preferredEnd??'';$preferredNote=$preferredNote??'';
    ob_start();try{eval('?>'.substr($page,$start,$end+17-$start));return ob_get_contents();}finally{ob_end_clean();}
}
function html_document($html) {$doc=new DOMDocument();$old=libxml_use_internal_errors(true);$doc->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);}
actor(2);check(ss_ensure_schema($conn),'workflow setup ready');check(sc_readiness($conn)===null,'missing owner is explicit');
if($group===1){
    check(function_exists('ss_calendar_context'),'selected-day return context has strict shared contract');

    $context=ss_calendar_context(['date'=>'2035-02-01','day'=>'2035-02-03','view'=>'week','display'=>'gantt','department'=>'Audit','stage'=>'Planned','edit'=>'99','return_to'=>'https://evil.invalid']);
    check(count($context)===6&&!isset($context['edit'])&&!isset($context['return_to']),'return context excludes editor and arbitrary destinations');
    check(str_starts_with(ss_calendar_return($context),'support_calendar.php?')&&str_ends_with(ss_calendar_return($context),'#day-list'),'calendar return is local with panel anchor');
    check(ss_calendar_context(['date'=>['2035-01-01']])===[]&&ss_calendar_context(['view'=>'https://evil.invalid'])===[]&&ss_calendar_context(['stage'=>'UNTRUSTED'])===[],'invalid context rejected');
    $url=ss_calendar_request_url('2035-02-03',$context);parse_str(parse_url($url,PHP_URL_QUERY),$handoff);
    check($handoff['preferred_date']==='2035-02-03'&&$handoff['calendar']===$context,'date and return context survive handoff');
    $unavailable=calendar_view();$dom=html_document($unavailable);
    check($dom->query('//a[contains(concat(" ",normalize-space(@class)," ")," sc-day ")]')->length>=28,'unavailable setup still renders actual month dates');
    check(!str_contains($unavailable,'0 allocations')&&!str_contains($unavailable,'No published allocation'),'unavailable never masquerades as empty schedule');
    check(str_contains($unavailable,'Schedule unavailable')&&!str_contains($unavailable,'MISSING_CONFIG'),'ordinary user sees safe unavailable state');
    check(str_contains(calendar_view(null,[],false,true,true),'MISSING_CONFIG'),'operator receives safe setup reason');
    check(!str_contains(calendar_view(null,[],false,false),'system_support.php?mode=new'),'workflow unavailable does not offer a broken request action');
    $reason=null;check(sc_readiness($conn,$reason)===null&&$reason==='MISSING_CONFIG','missing owner config reason');
    $conn->query('RENAME TABLE system_support_calendar_entries TO fixture_hidden_entries');check(sc_readiness($conn,$reason)===null&&$reason==='MISSING_TABLE','missing calendar table reason');$conn->query('RENAME TABLE fixture_hidden_entries TO system_support_calendar_entries');
    $conn->query('ALTER TABLE system_support_calendar_entries CHANGE public_note fixture_hidden_note TEXT NULL');check(sc_readiness($conn,$reason)===null&&$reason==='MISSING_COLUMNS','missing calendar column reason');$conn->query('ALTER TABLE system_support_calendar_entries CHANGE fixture_hidden_note public_note TEXT NULL');
    $conn->query('ALTER TABLE system_support_calendar_links DROP INDEX uq_sc_request');check(sc_readiness($conn,$reason)===null&&$reason==='INVALID_INDEX','missing unique index reason');$conn->query('ALTER TABLE system_support_calendar_links ADD UNIQUE KEY uq_sc_request(request_id)');
    $queryFailure=new mysqli('127.0.0.1','root','',$db);$queryFailure->close();check(sc_readiness($queryFailure,$reason)===null&&$reason==='QUERY_FAILED','metadata failure stays unavailable');

    [$rid]=request();check(ss_can_view_request(ss_get_request($conn,$rid)),'own request view');actor(3);check(!ss_can_view_request(ss_get_request($conn,$rid)),'other requester denied');fails(fn()=>command('reply',$rid,['message_text'=>'forged','submission_token'=>token('reply_'.$rid)]),'forged reply denied');
    actor(1);configure();check(sc_is_owner(sc_readiness($conn)),'owner exact identity');actor(4);check(!sc_is_owner(sc_readiness($conn)),'MIS has no delegated edit');fails(fn()=>calendar(),'nonowner command denied');actor(1);
    $stale=ss_get_request($conn,$rid);command('admin_status',$rid,['status'=>'IN_PROGRESS']);fails(fn()=>ss_command($conn,'admin_status',['request_id'=>$rid,'expected_version'=>$stale['workflow_version'],'status'=>'DEFERRED','submission_token'=>token()]),'stale write rejected');
    fails(fn()=>command('admin_status',$rid,['status'=>'CLOSED']),'invalid transition rejected');command('admin_status',$rid,['status'=>'RESOLVED']);
    actor(2);fails(fn()=>command('resolution',$rid,['resolution_action'=>'bad']),'malformed resolution rejected');command('resolution',$rid,['resolution_action'=>'confirm']);
    fails(fn()=>command('reply',$rid,['message_text'=>'terminal','submission_token'=>token('reply_'.$rid)]),'closed POST reply blocked');command('support_rating',$rid,['rating'=>'1']);check(ss_get_request($conn,$rid)['status']==='CLOSED','negative rating independent');
    fails(fn()=>command('reopen_request',$rid,['reason'=>'']),'required reopen reason');command('reopen_request',$rid,['reason'=>'Same issue']);check(ss_get_request($conn,$rid)['status']==='IN_PROGRESS','same-ticket reopen');
    actor(1);[$input,$entry]=calendar();fails(fn()=>calendar(),'overlap requires explicit reason');[$override,$second]=calendar(['reason'=>'Intentional overlap']);check($second!==$entry,'explicit overlap override');
    $conn->query('ALTER TABLE system_support_requests CHANGE preferred_date_note fixture_hidden_note TEXT NULL');check(!ss_ensure_schema($conn),'partial workflow setup unavailable');$conn->query('ALTER TABLE system_support_requests CHANGE fixture_hidden_note preferred_date_note TEXT NULL');check(ss_ensure_schema($conn),'restored additive setup ready');
    $old=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$entry])[0];fails(fn()=>calendar(['id'=>$entry,'expected_version'=>999,'reason'=>'override']),'calendar stale version denied');
    fails(fn()=>ss_date('2026-02-30'),'invalid real date');fails(fn()=>ss_preferences(['preferred_start_date'=>'2020-01-01']),'past preference');fails(fn()=>ss_preferences(['preferred_start_date'=>'2035-02-02','preferred_end_date'=>'2035-02-01']),'reversed preference');
    ss_exec($conn,"UPDATE users SET status='INACTIVE' WHERE id=1");check(sc_readiness($conn)===null,'inactive owner unavailable');
    check(!ss_transition_allowed('REJECTED','IN_PROGRESS')&&ss_transition_allowed('REJECTED','NEEDS_REVIEW'),'rejected review policy');
    // A second real connection proves the owner allocation lock serializes competing writers.
    $other=new mysqli('127.0.0.1','root','',$db);$other->query('SET innodb_lock_wait_timeout=1');$conn->begin_transaction();ss_rows($conn,'SELECT * FROM system_support_calendar_config WHERE id=1 FOR UPDATE');
    fails(fn()=>$other->query('SELECT * FROM system_support_calendar_config WHERE id=1 FOR UPDATE'),'competing owner lock blocked');$conn->rollback();$other->close();
}elseif($group===2){
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-03']));
    check($dom->query('//details')->length===0&&$dom->query('//input[@name="preferred_start_date"]')->length===1,'calendar-selected preference controls are always visible (V2.810, no collapsed section)');
    check($dom->evaluate('string(//input[@name="preferred_end_date"]/@value)')==='2035-02-03','selected day prefills both start and end');
    check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='2035-02-03','selected day reaches request form');

    check(ss_calendar_preferences(['preferred_date'=>'2020-01-01'],null)[3]!=='','past selected day gets visible recoverable error');
    check(ss_calendar_preferences(['preferred_date'=>'2035-02-30'],null)[3]!=='','invalid selected day gets recoverable error');
    $cleared=['action'=>'create_request','fields'=>['preferred_start_date'=>'','preferred_end_date'=>'','preferred_date_note'=>'']];
    check(ss_calendar_preferences(['preferred_date'=>'2035-02-03'],$cleared)===['','','',''],'intentionally cleared preferences override query');
    $draft=['action'=>'create_request','fields'=>['preferred_start_date'=>'2035-03-04','preferred_end_date'=>'2035-03-05','preferred_date_note'=>'Private <note>']];
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-03'],$draft));
    check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='2035-03-04'&&$dom->evaluate('string(//input[@name="preferred_end_date"]/@value)')==='2035-03-05','recovered submitted range overrides query prefill');
    check($dom->evaluate('string(//textarea[@name="preferred_date_note"])')==='Private <note>'&&$dom->query('//note')->length===0,'private note recovered and escaped');
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-30']));check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='','impossible query date not prefilled');
    $dom=html_document(preference_view(['preferred_date'=>['2035-02-03']]));check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='','array query date rejected safely');
    check(html_document(preference_view([],['action'=>'reply','fields'=>['preferred_start_date'=>'2035-02-03']]))->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='','unrelated draft does not alter schedule request');


    $page=file_get_contents($root.'/system_support.php');$requestDraft=['subject'=>'Preserved <subject>','description'=>'Private <script>alert(1)</script>'];
    preg_match('/<input[^>]+name="subject"[^\n]+?maxlength="180"[^>]*>/', $page, $match);
    check(!empty($match),'server-rendered subject fragment exists');
    ob_start();eval('?>'.$match[0]);$rendered=ob_get_clean();
    check(str_contains($rendered,'Preserved &lt;subject&gt;'),'subject survives failure without client draft script');
    preg_match('/<textarea[^>]+name="description".*?<\/textarea>/s',$page,$match);
    ob_start();eval('?>'.$match[0]);$rendered=ob_get_clean();
    check(str_contains($rendered,'&lt;script&gt;')&&!str_contains($rendered,'<script>'),'description recovers escaped on server');
    $t=token('new_request');$input=['request_type'=>'SYSTEM_PROBLEM','subject'=>'One durable request','description'=>'Private fixture description','module_area'=>'Other','impact'=>'NORMAL','preferred_start_date'=>'2035-01-02','submission_token'=>$t];
    $a=ss_command($conn,'create_request',$input);$b=ss_command($conn,'create_request',$input);check($a[0]===$b[0]&&$b[2],'create receipt retry same request');fails(fn()=>ss_command($conn,'create_request',array_merge($input,['preferred_start_date'=>'2035-01-03'])),'changed preference hash denied');
    check(sc_confirmed($conn,$a[0])===null&&(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_entries')[0]['n']===0,'preferred request creates no reservation');
    $before=ss_get_request($conn,$a[0]);$replyToken=token('reply_'.$a[0]);$reply=['request_id'=>$a[0],'expected_version'=>$before['workflow_version'],'message_text'=>'More information','submission_token'=>$replyToken];ss_command($conn,'reply',$reply);ss_command($conn,'reply',$reply);check((int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_messages WHERE request_id=?',[$a[0]])[0]['n']===1,'reply receipt no duplicate');
    actor(1);configure();$before=ss_get_request($conn,$a[0]);ss_mark_admin_viewed($conn,$before);ss_mark_admin_viewed($conn,$before);$after=ss_get_request($conn,$a[0]);check($before['workflow_version']===$after['workflow_version']&&$before['updated_at']===$after['updated_at'],'first view preserves activity');check((int)ss_rows($conn,"SELECT COUNT(*) n FROM system_support_history WHERE action_code='SUPPORT_VIEWED'")[0]['n']===1,'first view history exactly once');
    $r=ss_get_request($conn,$a[0]);[$input,$id]=calendar(['start_date'=>'2035-01-02','end_date'=>'2035-01-02','request_ids'=>[$a[0]],'ticket_versions'=>[$a[0]=>$r['workflow_version']]]);check(sc_apply_command($conn,$input)===$id,'calendar committed receipt retry');check(sc_confirmed($conn,$a[0])['start_date']==='2035-01-02','confirmed from published link');actor(2);check(count(sc_list_range($conn,'2035-01-02','2035-01-02'))===1,'confirmed allocation visible to requester');actor(3);check(count(sc_list_range($conn,'2035-01-02','2035-01-02'))===1&&!ss_can_view_request(ss_get_request($conn,$a[0])),'other user sees allocation without private request access');actor(1);
    $h=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];[$unused,$same]=calendar(['action'=>'evidence','id'=>$id,'expected_version'=>$h['version'],'public_text'=>'Owner uploaded this fixture','evidence_kind'=>'OWNER_UPLOADED']);check($same===$id,'explicit release evidence');
    $h=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];[$unused,$same]=calendar(['action'=>'update','id'=>$id,'expected_version'=>$h['version'],'public_text'=>'Deliberate public progress','public_blocker'=>'Awaiting details']);
    $target=(int)ss_rows($conn,"SELECT id FROM system_support_calendar_history WHERE entry_id=? AND event_type='UPDATE_PUBLIC'",[$id])[0]['id'];$h=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];calendar(['action'=>'correct','id'=>$id,'expected_version'=>$h['version'],'public_text'=>'Corrected safe note','supersedes_history_id'=>$target]);[$history]=sc_public_history($conn,$id);check(!in_array($target,array_column($history,'id')),'sensitive target suppressed');check((int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_history WHERE id=?',[$target])[0]['n']===1,'private audit immutable');
    $ev=ss_rows($conn,"SELECT * FROM system_support_calendar_history WHERE entry_id=? AND event_type='EVIDENCE'",[$id])[0];$e=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];calendar(['action'=>'correct','id'=>$id,'expected_version'=>$e['version'],'public_text'=>'Safe corrected upload note','supersedes_history_id'=>$ev['id']]);$facts=sc_evidence($conn,$id);check($facts[0]['public_text']==='Safe corrected upload note'&&$facts[0]['created_at']===$ev['created_at']&&$facts[0]['evidence_kind']==='OWNER_UPLOADED','evidence correction preserves original fact/time');
    [$unused,$focus]=calendar(['entry_kind'=>'FOCUS','public_title'=>'Department focus','start_date'=>'2037-01-01','end_date'=>'2037-01-07']);[$unused,$child]=calendar(['public_title'=>'Child work','parent_focus_id'=>$focus,'start_date'=>'2037-01-02','end_date'=>'2037-01-03','standalone_stage'=>'IN_PROGRESS']);
    $parent=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$focus])[0];check(sc_entry_progress($conn,$parent)['In Progress']===1,'focus detail reflects standalone child');fails(fn()=>calendar(['action'=>'cancel','id'=>$focus,'expected_version'=>$parent['version'],'reason'=>'Cannot cancel children silently']),'focus cancellation preserves active child');fails(fn()=>calendar(['id'=>$focus,'entry_kind'=>'FOCUS','expected_version'=>$parent['version'],'start_date'=>'2037-01-04','end_date'=>'2037-01-07','reason'=>'Change range']),'focus reschedule containment');
    $r=ss_get_request($conn,$a[0]);$oldEntry=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];[$unused,$moved]=calendar(['start_date'=>'2038-01-01','end_date'=>'2038-01-02','request_ids'=>[$a[0]],'ticket_versions'=>[$a[0]=>$r['workflow_version']],'move_versions'=>[$id=>$oldEntry['version']],'reason'=>'Move support allocation','standalone_stage'=>'PLANNED']);check((int)sc_confirmed($conn,$a[0])['id']===$moved,'ticket moved to one current allocation');check((int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_links WHERE request_id=?',[$a[0]])[0]['n']===1,'one allocation per ticket');
    $state=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$moved])[0];$r=ss_get_request($conn,$a[0]);calendar(['action'=>'cancel','id'=>$moved,'expected_version'=>$state['version'],'ticket_versions'=>[$a[0]=>$r['workflow_version']],'reason'=>'Private scheduling reason']);check(sc_confirmed($conn,$a[0])===null,'cancelled date no longer confirmed');[$history]=sc_public_history($conn,$moved);check(!in_array('Private scheduling reason',array_column($history,'public_text'),true),'private reason not auto published');
    // Stage recovery uses fixture-only bytes, no real upload or application storage.
    actor(2);$stageToken=token('new_request');$dir=SS_FIXTURE_STORAGE.'/'.hash('sha256','new_request|2|'.$stageToken);if(!mkdir($dir,0770,true)&&!is_dir($dir))throw new RuntimeException('Fixture staging unavailable');$bytes='fixture staged content';file_put_contents($dir.'/fixture.pdf',$bytes);$meta=[['path'=>'storage/system_support/'.basename($dir).'/fixture.pdf','name'=>'fixture.pdf','mime'=>'application/pdf','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)]];file_put_contents($dir.'/manifest.json',json_encode($meta));check(ss_stage_files('new_request',$stageToken)===$meta,'staged files recover on same-token retry');file_put_contents($dir.'/fixture.pdf','altered fixture');fails(fn()=>ss_stage_files('new_request',$stageToken),'changed staged bytes rejected');
    $conn->query("CREATE TRIGGER fixture_fail_workflow BEFORE INSERT ON system_support_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture workflow failure'");$n=(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_requests')[0]['n'];fails(fn()=>request(),'required workflow history failure');check((int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_requests')[0]['n']===$n,'parent rollback with failed history');$conn->query('DROP TRIGGER fixture_fail_workflow');actor(1);
    // Required history failure must roll back calendar entry and notification/link metadata.
    $conn->query("CREATE TRIGGER fixture_fail_history BEFORE INSERT ON system_support_calendar_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture history failure'");$n=(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_entries')[0]['n'];fails(fn()=>calendar(['start_date'=>'2036-01-01','end_date'=>'2036-01-01']),'required history failure propagated');check((int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_entries')[0]['n']===$n,'calendar rollback on history failure');
    actor(2);$fid=ss_command($conn,'submit_feedback',['rating'=>'3','category'=>'GENERAL','module_area'=>'Other','page_path'=>'','feedback_text'=>'Bug','submission_token'=>token('feedback')])[0];actor(4);fails(fn()=>ss_command($conn,'convert_feedback',['feedback_id'=>$fid,'subject'=>'Bug follow-up','description'=>'Reviewed extra detail','request_type'=>'OTHER','module_area'=>'Other','impact'=>'NORMAL','submission_token'=>token('convert_'.$fid)]),'MIS conversion denied');actor(1);$out=ss_command($conn,'convert_feedback',['feedback_id'=>$fid,'subject'=>'Bug follow-up','description'=>'Reviewed extra detail','request_type'=>'OTHER','module_area'=>'Other','impact'=>'NORMAL','submission_token'=>token('convert_'.$fid)]);check($out>0,'short feedback reviewed conversion');
    $n=(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_requests')[0]['n'];$out2=ss_command($conn,'convert_feedback',['feedback_id'=>$fid,'subject'=>'Bug follow-up','description'=>'Reviewed extra detail','request_type'=>'OTHER','module_area'=>'Other','impact'=>'NORMAL','submission_token'=>token('convert_'.$fid)]);check($out===$out2&&(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_requests')[0]['n']===$n,'conversion one request');
}else{
    check(function_exists('sc_gantt_page'),'bounded public Gantt projection exists');
    $configView=['public_owner_label'=>'Fixture Owner'];$empty=calendar_view($configView,[],true);check(str_contains($empty,'No published allocation')&&!str_contains($empty,'Schedule unavailable'),'valid empty schedule is distinct from unavailable');
    $failed=calendar_view($configView,[],false);check(!str_contains($failed,'0 allocations')&&!str_contains($failed,'No published allocation'),'failed schedule load cannot claim empty success');
    $dom=html_document($empty);check($dom->query('//a[contains(@href,"preferred_date=2035-02-01") and contains(.,"Request schedule")]')->length===1,'selected-day action carries chosen date');
    $style=file_get_contents($root.'/assets/support_calendar.css');check(str_contains($style,'html.ordesk-admin-mode-active .sc')&&str_contains($style,'padding-top:')&&str_contains($style,'760px'),'calendar clearance covers admin banner/mobile breakpoint');
    $sidebar=file_get_contents($root.'/sidebar.php');check(preg_match('/\.ordesk-admin-mode-bar\{[^}]*font-family:[^}]*sans-serif/s',$sidebar)===1&&preg_match('/\.ordesk-admin-mode-bar button\{[^}]*font-family:inherit/s',$sidebar)===1,'banner and controls have consistent shared sans-serif font');
    [$rid]=request();actor(1);configure();[$draft,$id]=calendar(['publication_state'=>'DRAFT']);actor(2);check(sc_list_range($conn,date('Y-m-d'),date('Y-m-d'))===[],'draft excluded from public range');actor(1);$e=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE id=?',[$id])[0];calendar(['id'=>$id,'expected_version'=>$e['version'],'publication_state'=>'PUBLISHED']);actor(2);$list=sc_list_range($conn,date('Y-m-d'),date('Y-m-d'));check(count($list)===1,'published visible');check(!array_intersect(['owner_user_id','version','private_payload','requester_email'],array_keys($list[0])),'public allowlist');
    check(count(sc_list_range($conn,date('Y-m-d'),date('Y-m-d'),'Audit'))===1,'department filter binds actual department before dates');check(sc_list_range($conn,date('Y-m-d'),date('Y-m-d'),'Other')===[],'department mismatch empty');actor(1);ss_exec($conn,"INSERT INTO system_support_calendar_entries(owner_user_id,entry_kind,department,start_date,end_date,public_title,publication_state,standalone_stage,created_at,updated_at) VALUES(4,'WORK','Audit',?,?,'Other owners private draft','DRAFT','PLANNED',NOW(),NOW())",[date('Y-m-d'),date('Y-m-d')]);check(count(sc_list_range($conn,date('Y-m-d'),date('Y-m-d'),'Audit',true))===1,'owner range excludes another owners draft');
    actor(1);calendar(['department'=>'Finance','public_title'=>'Finance schedule','reason'=>'Cross-department fixture']);actor(2);$all=sc_list_range($conn,date('Y-m-d'),date('Y-m-d'));check(count($all)===2&&count(array_unique(array_column($all,'department')))===2,'default shared calendar shows both departments');
    $html=calendar_view($configView,$all,true,true,false,'MISSING_CONFIG',date('Y-m-d'));check(str_contains($html,'Finance schedule')&&str_contains($html,'Safe work')&&!str_contains($html,'Other owners private draft'),'actual calendar renders cross-department public titles only');
    $labels=['NEEDS_REVIEW'=>'Under Review','PLANNED'=>'Planned','IN_PROGRESS'=>'In Progress','WAITING_FOR_USER'=>'Waiting for Requester','DEFERRED'=>'Deferred','RESOLVED'=>'For Checking','CLOSED'=>'Completed support workflow','REJECTED'=>'Rejected / removed from accepted work'];foreach($labels as$status=>$label)check(isset(sc_progress(['entry_kind'=>'WORK','standalone_stage'=>'PLANNED'],[$status])[$label]),'linked label '.$status);
    [$start,$end]=sc_window('2035-02-01','month');check((new DateTimeImmutable($start))->format('N')==='1'&&(new DateTimeImmutable($end))->format('N')==='7','month whole weeks');check(sc_window('2035-02-01','week')[1]>=sc_window('2035-02-01','week')[0],'week date range');
    require_once $root.'/helpers/live_notifications.php';$a=ordesk_live_event_key('SYSTEM_SUPPORT',$rid,'STATUS_CHANGED','RESOLVED','event:1');$b=ordesk_live_event_key('SYSTEM_SUPPORT',$rid,'STATUS_CHANGED','CLOSED','event:1');check($a===$b,'support stable key');check(ordesk_live_event_key('OTHER',$rid,'STATUS_CHANGED','RESOLVED','event:1')!==ordesk_live_event_key('OTHER',$rid,'STATUS_CHANGED','CLOSED','event:1'),'unrelated keys unchanged');
    $source=file_get_contents($root.'/helpers/live_notifications.php');check(str_contains($source,'$supportReadAliases[$old]=$stable')&&str_contains($source,'$items[$supportReadAliases[$key]]["is_read"] = true'),'legacy read aliases applied');
    $page=file_get_contents($root.'/system_support.php');check(!str_contains($page,'name="resolved_yes"'),'rating question independent');check(substr_count($page,"ss_h(\$request['description'])")===1,'initial description once');check(str_contains($page,'LIMIT 25 OFFSET')&&str_contains($page,'ss_list_total'),'list pagination counts');check(str_contains($page,'preferred_start_date')&&str_contains($page,'sc_confirmed'),'requested/confirmed separation');
    preg_match('/function ss_request_list\(.*?\n\}/s',$page,$match);if(!$match)throw new RuntimeException('Missing real list query');eval($match[0]);actor(2);for($i=0;$i<29;$i++)request(['subject'=>'Page fixture '.$i]);$_GET=['list_page'=>1];$first=ss_request_list($conn,false,2);$_GET=['list_page'=>2];$second=ss_request_list($conn,false,2);check(count($first)===25&&count($second)===5&&$GLOBALS['ss_list_total']===30,'real pagination crosses first cap');check(!array_intersect(array_column($first,'id'),array_column($second,'id')),'pagination stable nonoverlapping');actor(1);$_GET=[];$pending=ss_request_list($conn,true,1,['pending_only'=>true]);check(count($pending)===25,'active work queue reachable');
    $calendar=file_get_contents($root.'/support_calendar.php');check(str_contains($calendar,'require_csrf_for_post()')&&str_contains($calendar,'sc_normalize($_POST)'),'calendar controller boundary');check(str_contains($calendar,'assets/support_calendar.css?v=2.809')&&str_contains($calendar,'patch-v2.806-support-calendar-fix')&&str_contains($calendar,'patch-v2.808-support-ui-upgrade'),'version/sentinel');check(str_contains(file_get_contents($root.'/assets/support_calendar.js'),'beforeunload'),'dirty form guard');check(str_contains(file_get_contents($root.'/system_support_file.php'),"empty(\$parent['is_internal'])||ss_is_support_operator()"),'internal attachment guard');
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
    check(strpos($calendar,'id="day-list"')>strpos($calendar,'sc-calendar"')&&str_contains($calendar,'data-sc-request'),'V2.809 selected-day panel and its request action sit under the calendar grid (approved spec)');
    check(str_contains($page,"'calendar'=>\$returnContext")&&str_contains($page,"'system_support.php?mode=new'.\$contextQuery"),'failed request preserves normalized return context');


    $rendered=calendar_view(['public_owner_label'=>'Fixture owner'],[],true,true,false,'','2040-02-01','gantt',$first);
    $dom=html_document($rendered);
    check($dom->query('//ul[@class="sc-work-list"]/li')->length===25,'actual Gantt server template renders bounded accessible work list');
    $json=$dom->evaluate('string(//script[@id="support-gantt-data"])');$payload=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    check(count($payload)===25&&!str_contains($json,'PRIVATE'),'actual chart payload matches public page and excludes drafts');
    check(str_contains($rendered,'Showing 1–25 of 31')&&str_contains($rendered,'Groups can continue'),'actual template reports total and partial grouping');
    check($dom->query('//div[@id="support-gantt"]')->length===1&&str_contains($rendered,'All work is available in the list below'),'actual timeline has useful no-JS fallback');
    $output=[];$exit=1;exec('node '.escapeshellarg($root.'/.work/support_experience_20261109/client-check.cjs'),$output,$exit);check($exit===0,'client adapter and compiled CSS safety assertions: '.implode(' ',$output));
    $gdom=html_document($rendered);check($gdom->query('//details[contains(@class,"sc-list-toggle")]//ul[@class="sc-work-list"]')->length===1,'V2.808 Gantt list sits in a Show as list toggle');

    // ---- V2.808 Support UI/UX upgrade ----
    foreach(array_merge(array_keys(ss_statuses()),array_values(sc_stages()),['Under Review','Waiting for Requester','Deferred','Completed support workflow','Rejected / removed from accepted work','PUBLISHED','DRAFT','CANCELLED'])as$v)check(in_array(ss_tone($v),['neutral','info','success','warning','danger'],true),'tone for '.$v);
    check(ss_tone('Completed')==='success'&&ss_tone('Rejected / removed from accepted work')==='danger'&&ss_tone('Waiting for Requester')==='warning'&&ss_tone('In Progress')==='info'&&ss_tone('CANCELLED')==='danger'&&ss_tone('mystery')==='neutral','tone map semantics');
    check(str_contains(ss_chip(''),'>Unknown<')&&!str_contains(ss_chip('<script>x</script>'),'<script>'),'chip shows Unknown and escapes');
    $t1=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Manila')))->format('Y-m-d');$t3=(new DateTimeImmutable('+3 days',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    check(ss_calendar_preferences(['preferred_date'=>$t1,'preferred_end_date'=>$t3],null)===[$t1,$t3,'',''],'range handoff keeps exact end date');
    check(ss_calendar_preferences(['preferred_date'=>$t3,'preferred_end_date'=>$t1],null)[3]!==''&&ss_calendar_preferences(['preferred_date'=>$t1,'preferred_end_date'=>'nope'],null)[3]!=='','reversed or invalid end rejected with message');
    check(str_contains(ss_calendar_request_url($t1,[],$t3),'preferred_end_date='.$t3)&&!str_contains(ss_calendar_request_url($t1,[],$t1),'preferred_end_date'),'range request URL');
    ss_exec($conn,"INSERT INTO system_support_calendar_entries(owner_user_id,entry_kind,department,start_date,end_date,public_title,public_note,publication_state,standalone_stage,created_at,updated_at) VALUES(1,'WORK','SECRET DEPT','2041-01-01','2041-01-01','x','','DRAFT','PLANNED',NOW(),NOW())");
    $deps=sc_departments($conn);check(in_array('Gantt fixture',$deps,true)&&!in_array('SECRET DEPT',$deps,true),'department filter lists public departments only');
    $now=date('Y-m-d');$e=fn($id,$title,$stage)=>['id'=>$id,'public_title'=>$title,'start_date'=>$now,'end_date'=>$now,'department'=>'Audit','entry_kind'=>'WORK','publication_state'=>'PUBLISHED','progress'=>[$stage=>1]];
    $html=calendar_view(['public_owner_label'=>'Fixture owner'],[$e(1,'Alpha','In Progress'),$e(2,'Beta','Completed'),$e(3,'<b>Gamma</b>','Planned')],true,true,false,'',$now);
    $cal=html_document($html);
    check($cal->query('//a[contains(concat(" ",@class," ")," today ")][@data-sc-day="'.$now.'"]')->length===1&&$cal->query('//a[@data-sc-day="'.$now.'"]//*[contains(@class,"sc-today-badge")]')->length===1,'today marker');
    check($cal->query('//a[@data-sc-day="'.$now.'"]//span[contains(@class,"tone-info")]')->length>=1&&$cal->query('//a[@data-sc-day="'.$now.'"]//span[contains(@class,"tone-success")]')->length>=1,'cells show toned stage chips');
    check(str_contains($html,'+1 more')&&!str_contains($html,'<b>Gamma</b>'),'+N more and escaped titles');
    check($cal->query('//details[contains(@class,"sc-filters")]')->length===0&&$cal->query('//form[@data-sc-filters]//select[@name="department"]/option[.="Audit"]')->length===1,'filter bar always visible with department dropdown');
    check($cal->query('//a[@data-sc-nav][@data-sc-prev]')->length===1&&$cal->query('//a[@data-sc-nav][@data-sc-next]')->length===1&&$cal->query('//a[@data-sc-nav][@data-sc-today]')->length===1,'in-place navigation hooks with working hrefs');
    foreach($cal->query('//a[@data-sc-nav]')as$a)check(str_starts_with($a->getAttribute('href'),'support_calendar.php?'),'nav link works without JS');
    check($cal->query('//details[contains(@class,"sc-help")]//kbd')->length>=5,'keyboard shortcut help');
    check($cal->query('//article[contains(@class,"sc-item")]//a[@data-sc-entry]')->length===3,'day list opens work detail in drawer');
    check(!preg_match('/\sstyle="/',file_get_contents($root.'/support_calendar.php')),'no inline styles on calendar page');
    $detailHtml=calendar_view(['public_owner_label'=>'Fixture owner'],[],true,true,false,'',$now,'calendar',null,['id'=>5,'department'=>'Audit','publication_state'=>'PUBLISHED','public_title'=>'Detail <i>x</i>','start_date'=>$now,'end_date'=>$now,'public_note'=>'n','progress'=>['In Progress'=>2,'Completed'=>1]]);
    $dd=html_document($detailHtml);
    check($dd->query('//*[@id="work-detail"]//*[contains(@class,"sc-stack")]/*[local-name()="rect"]')->length===2&&str_contains($detailHtml,'3 linked tickets'),'stage stepper uses real counts');
    check($dd->query('//*[contains(@class,"sc-evidence")]/div[contains(@class,"done")]')->length===0&&substr_count($detailHtml,'>Unknown<')>=3,'unknown evidence never shown as done');
    check(!str_contains($detailHtml,'Edit / update work')&&!str_contains($detailHtml,'<i>x</i>'),'non-owner has no edit link; escaped');
    check(str_contains(calendar_view(['public_owner_label'=>'Fixture owner'],[],true,true,false,'',$now,'calendar',null,['id'=>5,'department'=>'Audit','publication_state'=>'PUBLISHED','public_title'=>'D','start_date'=>$now,'end_date'=>$now,'public_note'=>'','progress'=>[]],true),'No linked tickets'),'empty stepper state');
    $page=file_get_contents($root.'/system_support.php');
    check(!preg_match('/class="ss-tab[^"]*"[^>]*>New Request</',$page),'single New Request entry');
    check(!preg_match('/\sstyle="/',$page),'no inline styles on support page');
    check(str_contains($page,'ss_chip($r[\'status\']')&&str_contains($page,'ss-stepper')&&str_contains($page,'assets/support_calendar.js?v=2.809'),'ticket chips, stepper, asset version');
    $prefs=file_get_contents($root.'/dashboard_prefs.php');check(str_contains($prefs,"'system_support'")&&str_contains($prefs,'ordesk_is_system_support_operator()'),'Support Dashboard preferences are operator-gated');
    $uiOut=[];$uiExit=1;exec('node --test '.escapeshellarg($root.'/tasks/support-ui-upgrade/ui.test.cjs').' 2>&1',$uiOut,$uiExit);check($uiExit===0,'V2.808 node logic tests');

    // ---- V2.808 Support Dashboard period model ----
    $T=new DateTimeImmutable('2026-05-15',new DateTimeZone('Asia/Manila'));
    $rows=[['y'=>2026,'m'=>1,'s'=>'A','n'=>2],['y'=>2026,'m'=>1,'s'=>'B','n'=>1],['y'=>2026,'m'=>4,'s'=>'A','n'=>3],['y'=>2026,'m'=>5,'s'=>'MYSTERY','n'=>4],['y'=>2024,'m'=>12,'s'=>'B','n'=>5]];
    $pm=ss_period_model($rows,['A'=>'Open','B'=>'Done'],$T);$total=fn($set)=>array_sum(array_map(fn($p)=>array_sum($p['values']),$set));
    check($total($pm['modes']['monthly'])===10&&$total($pm['modes']['quarterly'])===10&&$total($pm['modes']['yearly'])===15,'dashboard period totals equal raw counts per mode (2024 only in Yearly)');
    check(count($pm['modes']['monthly'])===12&&count($pm['modes']['quarterly'])===4&&array_column($pm['modes']['yearly'],'label')===['2024','2025','2026'],'dashboard buckets: 12 months, 4 quarters, every year including a zero year');
    check($pm['modes']['monthly'][4]['future']===false&&$pm['modes']['monthly'][5]['future']===true&&$pm['modes']['quarterly'][1]['future']===false&&$pm['modes']['quarterly'][2]['future']===true,'future months and quarters are marked');
    check(array_sum($pm['modes']['monthly'][5]['values'])===0&&array_sum($pm['modes']['monthly'][1]['values'])===0,'future and empty periods show zero instead of being hidden');
    check(in_array('Other',array_column($pm['series'],'label'),true)&&$pm['modes']['monthly'][4]['values']['__OTHER']===4,'unknown status is kept as Other');
    foreach(['2026-02-03 10:00:00','2026-02-20 10:00:00','2025-07-01 09:00:00'] as $i=>$stamp){actor(2);request(['subject'=>'Dash fixture '.$i]);ss_exec($conn,'UPDATE system_support_requests SET created_at=? WHERE id=(SELECT id FROM (SELECT MAX(id) id FROM system_support_requests) x)',[$stamp]);}
    $rawAll=(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_requests')[0]['n'];
    $models=ss_dashboard_models($conn);
    check($models['status']['available']===true&&$total($models['status']['modes']['yearly'])===$rawAll,'real status panel yearly total equals COUNT(*) of requests');
    check($total($models['type']['modes']['yearly'])===$rawAll,'real type panel yearly total equals COUNT(*) of requests');
    $dashPage=file_get_contents($root.'/system_support.php');
    check(str_contains($dashPage,'data-ordesk-report-root')&&str_contains($dashPage,"'module'=>'system_support'")&&str_contains($dashPage,'assets/support_dashboard.js?v=2.808')&&str_contains($dashPage,'data-sd-panel'),'dashboard root, module key, script and panels are rendered');
    check(str_contains($dashPage,'ss_dashboard_models(')&&str_contains($dashPage,"\$mode === 'dashboard' && \$isSupportOperator"),'dashboard data is loaded only for operators');
    check(!str_contains($dashPage,'dashboard_report_export.js')&&!str_contains($dashPage,'charges_overview.js'),'Support dashboard does not load or alter the Charges engine');


}
echo json_encode(['group'=>$group,'assertions'=>$count,'result'=>'PASS','database'=>$db,'limits'=>'No browser/HTTP/device/live tests; isolated local MariaDB only.'],JSON_PRETTY_PRINT).PHP_EOL;
