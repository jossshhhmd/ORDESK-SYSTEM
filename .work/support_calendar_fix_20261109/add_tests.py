from pathlib import Path

root=Path(__file__).resolve().parents[2]
p=root/'tasks/support-calendar/check.php'
s=p.read_text()
start=s.index('$group=(int)$m[1];')
end=s.index('mysqli_report(',start)
s=s[:start]+'''$group=(int)$m[1];$root=dirname(__DIR__,2);
$sources=['tasks/support-calendar/check.php','helpers/system_support.php','helpers/support_calendar.php','support_calendar.php','system_support.php','sidebar.php','assets/support_calendar.css'];
$revision=substr(hash('sha256',implode('',array_map(fn($f)=>file_get_contents($root.'/'.$f),$sources))),0,8);
$db='codex_support_v2806_fixture_g'.$group.'_'.$revision.'_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(2));
if(!preg_match('/^codex_support_v2806_fixture_g[123]_[a-f0-9]{8}_[0-9]{14}_[a-f0-9]{4}$/D',$db))exit('Unsafe fixture target');
'''+s[end:]
s=s.replace("$root.'/.work/support_calendar_20261109/fixture_storage_g'.$group", "$root.'/.work/support_calendar_fix_20261109/fixture_storage_'.$db")
needle="actor(2);check(ss_ensure_schema($conn),'workflow setup ready');"
functions=r'''// Evaluate only real presentation fragments; never include an application controller/bootstrap.
function calendar_view($config=null,$entries=[],$calendarLoaded=false,$workflowReady=true,$operator=false,$setupReason='MISSING_CONFIG') {
    global $root;
    $source=file_get_contents($root.'/support_calendar.php');
    if(!function_exists('sc_url')){preg_match('/function sc_url\(.*?\n\}/s',$source,$m);if(!$m)throw new RuntimeException('Missing calendar URL function');eval($m[0]);}
    $html=substr($source,strpos($source,'<!DOCTYPE html>'));
    $html=str_replace("<?php include __DIR__.'/sidebar.php'; ?>",'',$html);
    $_GET=[];$view='month';$date=$day='2035-02-01';[$from,$to]=sc_window($date,$view);$d=new DateTimeImmutable($date);$prev=$d->modify('first day of previous month');$next=$d->modify('first day of next month');
    $owner=false;$error='';$form=null;$preview=false;$department=$stage='';$detail=null;$editing=false;$dayPage=1;$dayEntries=array_values(array_filter($entries,fn($e)=>$e['start_date']<=$day&&$e['end_date']>=$day));$isSupportOperator=$operator;
    ob_start();try{eval('?>'.$html);return ob_get_contents();}finally{ob_end_clean();}
}
function preference_view($query=[],$savedDraft=null) {
    global $root;$_GET=$query;$page=file_get_contents($root.'/system_support.php');
    if(preg_match('/^\$preferredStart=.*?(?=^\$types =)/ms',$page,$m))eval($m[0]);
    if(!preg_match('/<details class="ss-card"[^>]*><summary>Preferred support dates.*?<\/details>/s',$page,$m))throw new RuntimeException('Missing preferred date form');
    ob_start();try{eval('?>'.$m[0]);return ob_get_contents();}finally{ob_end_clean();}
}
function html_document($html) {$doc=new DOMDocument();$old=libxml_use_internal_errors(true);$doc->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);}
'''
assert needle in s
s=s.replace(needle,functions+needle,1)
s=s.replace("if($group===1){",r'''if($group===1){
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
''',1)
s=s.replace("}elseif($group===2){",r'''}elseif($group===2){
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-03']));
    check($dom->query('//details[@open]')->length===1,'calendar-selected preference controls are open');
    check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='2035-02-03','selected day reaches request form');
    $draft=['action'=>'create_request','fields'=>['preferred_start_date'=>'2035-03-04','preferred_end_date'=>'2035-03-05','preferred_date_note'=>'Private <note>']];
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-03'],$draft));
    check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='2035-03-04'&&$dom->evaluate('string(//input[@name="preferred_end_date"]/@value)')==='2035-03-05','recovered submitted range overrides query prefill');
    check($dom->evaluate('string(//textarea[@name="preferred_date_note"])')==='Private <note>'&&$dom->query('//note')->length===0,'private note recovered and escaped');
    $dom=html_document(preference_view(['preferred_date'=>'2035-02-30']));check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='','impossible query date not prefilled');
    $dom=html_document(preference_view(['preferred_date'=>['2035-02-03']]));check($dom->evaluate('string(//input[@name="preferred_start_date"]/@value)')==='','array query date rejected safely');
    check(html_document(preference_view([],['action'=>'reply','fields'=>['preferred_start_date'=>'2035-02-03']]))->query('//details[@open]')->length===0,'unrelated draft does not alter schedule request');
''',1)
needle="check(sc_confirmed($conn,$a[0])['start_date']==='2035-01-02','confirmed from published link');"
s=s.replace(needle,needle+"actor(2);check(count(sc_list_range($conn,'2035-01-02','2035-01-02'))===1,'confirmed allocation visible to requester');actor(3);check(count(sc_list_range($conn,'2035-01-02','2035-01-02'))===1&&!ss_can_view_request(ss_get_request($conn,$a[0])),'other user sees allocation without private request access');actor(1);",1)
needle="    $before=ss_get_request($conn,$a[0]);$replyToken="
s=s.replace(needle,"    check(sc_confirmed($conn,$a[0])===null&&(int)ss_rows($conn,'SELECT COUNT(*) n FROM system_support_calendar_entries')[0]['n']===0,'preferred request creates no reservation');\n"+needle,1)
needle="    [$rid]=request();actor(1);configure();"
checks=r'''    $configView=['public_owner_label'=>'Fixture Owner'];$empty=calendar_view($configView,[],true);check(str_contains($empty,'No published allocation')&&!str_contains($empty,'Schedule unavailable'),'valid empty schedule is distinct from unavailable');
    $failed=calendar_view($configView,[],false);check(!str_contains($failed,'0 allocations')&&!str_contains($failed,'No published allocation'),'failed schedule load cannot claim empty success');
    $dom=html_document($empty);check($dom->query('//a[contains(@href,"preferred_date=2035-02-01") and contains(.,"Request schedule")]')->length===1,'selected-day action carries chosen date');
    $style=file_get_contents($root.'/assets/support_calendar.css');check(str_contains($style,'html.ordesk-admin-mode-active .sc')&&str_contains($style,'padding-top:')&&str_contains($style,'760px'),'calendar clearance covers admin banner/mobile breakpoint');
    $sidebar=file_get_contents($root.'/sidebar.php');check(preg_match('/\.ordesk-admin-mode-bar\{[^}]*font-family:[^}]*sans-serif/s',$sidebar)===1&&preg_match('/\.ordesk-admin-mode-bar button\{[^}]*font-family:inherit/s',$sidebar)===1,'banner and controls have consistent shared sans-serif font');
'''
assert needle in s
s=s.replace(needle,checks+needle,1)
needle="    $labels=['NEEDS_REVIEW'"
cross=r'''    actor(1);calendar(['department'=>'Finance','public_title'=>'Finance schedule','reason'=>'Cross-department fixture']);actor(2);$all=sc_list_range($conn,date('Y-m-d'),date('Y-m-d'));check(count($all)===2&&count(array_unique(array_column($all,'department')))===2,'default shared calendar shows both departments');
    $html=calendar_view($configView,$all,true);check(str_contains($html,'Finance schedule')&&str_contains($html,'Safe work')&&!str_contains($html,'Other owners private draft'),'actual calendar renders cross-department public titles only');
'''
assert needle in s
s=s.replace(needle,cross+needle,1)
s=s.replace("assets/support_calendar.css?v=2.805", "assets/support_calendar.css?v=2.806").replace("str_contains($calendar,'patch-v2.805-support-calendar')", "str_contains($calendar,'patch-v2.806-support-calendar-fix')")
p.write_bytes(s.replace('\n','\r\n').encode())
print('Added RED regressions to existing three-group runner; runtime unchanged.')
