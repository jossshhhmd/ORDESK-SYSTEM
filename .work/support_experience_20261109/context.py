from edit import *
context = r'''/* patch-v2.807: navigation is separate from the durable request payload. */
function ss_calendar_stages() {
    return ['Under Review','Planned','In Progress','Waiting for Requester','Deferred','For Checking','Completed support workflow','Completed','Rejected / removed from accepted work'];
}
function ss_calendar_context($input) {
    if (!is_array($input)) return [];
    $out=[];
    try {
        foreach (['date','day','view','display','department','stage'] as $key) {
            if (!isset($input[$key])) continue;
            $value=ss_text($input[$key],$key==='department'?120:80);
            if ($key==='date'||$key==='day') $value=ss_date($value);
            if ($key==='view'&&!in_array($value,['month','week'],true)) return [];
            if ($key==='display'&&!in_array($value,['calendar','gantt'],true)) return [];
            if ($key==='stage'&&$value!==''&&!in_array($value,ss_calendar_stages(),true)) return [];
            $out[$key]=$value;
        }
    } catch (InvalidArgumentException $e) { return []; }
    return $out;
}
function ss_calendar_return($context) {
    $query=http_build_query(ss_calendar_context($context));
    return 'support_calendar.php'.($query?'?'.$query:'').'#day-list';
}
function ss_calendar_request_url($day,$context) {
    return 'system_support.php?'.http_build_query(['mode'=>'new','preferred_date'=>ss_date($day),'calendar'=>ss_calendar_context($context)]);
}
function ss_calendar_preferences($query,$draft) {
    if ($draft&&($draft['action']??'')==='create_request') {
        $f=$draft['fields'];
        return [$f['preferred_start_date']??'',$f['preferred_end_date']??'',$f['preferred_date_note']??'',''];
    }
    if (!array_key_exists('preferred_date',$query)) return ['','','',''];
    try {
        $date=ss_date(ss_text($query['preferred_date'],10));
        ss_preferences(['preferred_start_date'=>$date,'preferred_end_date'=>$date]);
        return [$date,$date,'',''];
    } catch (InvalidArgumentException $e) { return ['','','','Choose a valid preferred date today or later. Your request can also be submitted without preferred dates.']; }
}

'''
replace('helpers/system_support.php', 'function ss_date($value) {', context+'function ss_date($value) {')
s=read('system_support.php')
start=s.index("$preferredStart='';$preferredEnd='';$preferredNote='';")
end=s.index('$types =', start)
s=s[:start]+'''$preferredStart='';$preferredEnd='';$preferredNote='';
[$preferredStart,$preferredEnd,$preferredNote,$preferenceError]=ss_calendar_preferences($_GET,$savedDraft);
$calendarContext=ss_calendar_context($_GET['calendar']??[]);
if($mode==='new'&&$savedDraft&&$savedDraft['action']==='create_request')$calendarContext=ss_calendar_context($savedDraft['calendar']??$calendarContext);
if($preferenceError!==''&&$error==='')$error=$preferenceError;
$preferencesOpen=$preferredStart!==''||$preferredEnd!==''||$preferredNote!=='';

'''+s[end:]
s=s.replace("$action=ss_text($_POST['action']??'',40);", "$action=ss_text($_POST['action']??'',40);\n    $returnContext=$action==='create_request'?ss_calendar_context($_POST['calendar']??[]):[];\n    $contextQuery=$returnContext?'&'.http_build_query(['calendar'=>$returnContext]):'';")
s=s.replace("'system_support.php?mode=detail&request_id='.$id:'system_support.php?mode=feedback'", "'system_support.php?mode=detail&request_id='.$id.$contextQuery:'system_support.php?mode=feedback'",1)
s=s.replace("$_SESSION['ss_draft']=['time'=>time(),'action'=>$action,'fields'=>$draft];", "$_SESSION['ss_draft']=['time'=>time(),'action'=>$action,'fields'=>$draft,'calendar'=>$returnContext];",1)
s=s.replace("$action==='create_request'?'system_support.php?mode=new':'system_support.php?mode=feedback'", "$action==='create_request'?'system_support.php?mode=new'.$contextQuery:'system_support.php?mode=feedback'",1)
s=s.replace('<form method="post" enctype="multipart/form-data" data-support-submit>', '<form method="post" enctype="multipart/form-data" data-support-submit data-support-request>\n    <?php foreach($calendarContext as$key=>$value): ?><input type="hidden" name="calendar[<?php echo ss_h($key); ?>]" value="<?php echo ss_h($value); ?>"><?php endforeach; ?>',1)
s=s.replace('<main class="ss-main">','<main class="ss-main" data-support-workspace>',1)
s=s.replace("<?php if ($success!==''): ?>", "<?php if($calendarContext): ?><p class=\"ss-context\"><a class=\"ss-btn\" href=\"<?php echo ss_h(ss_calendar_return($calendarContext)); ?>\">&#8592; Back to selected calendar day</a> <span class=\"ss-muted\">Requested dates stay tentative until confirmed.</span></p><?php endif; ?>\n<?php if ($success!==''): ?>",1)
s=s.replace('<div class="ss-alert error">','<div class="ss-alert error" id="support-errors" role="alert" tabindex="-1"><strong>Please review your request.</strong> ',1)
s=s.replace('<div class="ss-sticky-submit"><button', '<p class="ss-help">On a failed submission, your safe text and dates are retained. If attachments are not recovered, please select them again before retrying.</p><div class="ss-sticky-submit"><button',1)
s=s.replace('</head>', '<link rel="stylesheet" href="assets/support_ui.css?v=2.807">\n<link rel="stylesheet" href="assets/support_calendar.css?v=2.807">\n<script defer src="assets/calendar_kpi_alpine.min.js?v=3.17.5"></script>\n<script defer src="assets/support_calendar.js?v=2.807"></script>\n</head>',1)
s=s.replace('<!-- patch-v2.806-support-calendar-fix -->','<!-- patch-v2.806-support-calendar-fix -->\n<!-- patch-v2.807-support-experience -->',1)
write('system_support.php',s)
print('Implemented context helpers, both-date prefill, draft/PRG recovery and Support asset callers.')
