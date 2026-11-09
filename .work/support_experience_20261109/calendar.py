from edit import *
s=read('support_calendar.php')
s=s.replace("'view','date','department','stage','entry','day','day_page','history_page','edit','ticket_search','ticket_page'", "'view','date','department','stage','entry','day','day_page','history_page','edit','ticket_search','ticket_page','display','gantt_page'")
s=s.replace("foreach($changes as$k=>$v){", "if(array_intersect(array_keys($changes),['view','date','department','stage','display']))unset($query['gantt_page']);\n    foreach($changes as$k=>$v){",1)
s=s.replace("$selected=(int)", "$display=ss_text($_GET['display']??'calendar',10);if(!in_array($display,['calendar','gantt'],true)){http_response_code(400);exit('Invalid calendar display.');}\n$gantt=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];$dayResult=null;\n$selected=(int)",1)
s=s.replace("$entries=sc_list_range($conn,$from,$to,$department,$owner,$stage);", "if($display==='gantt'){$gantt=sc_gantt_page($conn,$from,$to,$department,$stage,max(1,(int)($_GET['gantt_page']??1)));$dayResult=sc_gantt_page($conn,$day,$day,$department,$stage,max(1,(int)($_GET['day_page']??1)));}\n        else $entries=sc_list_range($conn,$from,$to,$department,$owner,$stage);",1)
s=s.replace("if(!$raw||(!in_array", "if(!$raw||($display==='gantt'&&!in_array($raw['publication_state'],['PUBLISHED','CANCELLED'],true))||(!in_array",1)
s=s.replace('$editing=$owner &&', "$editing=$display==='calendar' && $owner &&",1)
anchor='?>\n<!DOCTYPE html>'
vars='''$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$past=$day<$today;$requestDay=$past?$today:$day;
$calendarContext=ss_calendar_context(['view'=>$view,'date'=>$date,'day'=>$day,'department'=>$department,'stage'=>$stage,'display'=>$display]);
$requestUrl=ss_calendar_request_url($requestDay,$calendarContext);
$daySize=$display==='gantt'?25:15;$dayTotal=$dayResult?$dayResult['total']:count($dayEntries);
if($dayResult)$dayPage=$dayResult['page'];
$visibleDayEntries=$dayResult?$dayResult['rows']:array_slice($dayEntries,($dayPage-1)*15,15);
?>
<!DOCTYPE html>'''
assert s.count(anchor)==1;s=s.replace(anchor,vars,1)
s=s.replace('assets/support_calendar.css?v=2.806','assets/support_calendar.css?v=2.807')
s=s.replace('</head>', '<link rel="stylesheet" href="assets/support_ui.css?v=2.807"><script defer src="assets/calendar_kpi_alpine.min.js?v=3.17.5"></script></head>',1)
s=s.replace('<!-- patch-v2.806-support-calendar-fix -->','<!-- patch-v2.806-support-calendar-fix -->\n<!-- patch-v2.807-support-experience -->',1)
old='href="system_support.php?mode=new&amp;preferred_date=<?php echo ss_h($day); ?>"'
s=s.replace(old, 'href="<?php echo ss_h($requestUrl); ?>"')
s=s.replace('>Request Support</a>', "><?php echo $past?'Request support today':'Request Support'; ?></a>",1)
s=s.replace('>Request schedule for this day</a>', "><?php echo $past?'Request schedule for today':'Request schedule for this day'; ?></a>",1)
s=s.replace("<?php if($owner&&$workflowReady&&$calendarLoaded): ?>", "<?php if($owner&&$workflowReady&&$calendarLoaded&&$display==='calendar'): ?>",1)
s=s.replace('<details class="sc-filters">','<nav class="sc-actions sc-view-switch" aria-label="Support view"><?php foreach([\'calendar\'=>\'Calendar\',\'gantt\'=>\'Project Gantt\']as$mode=>$label): ?><a class="sc-btn" <?php echo $display===$mode?\'aria-current="page"\':\'\'; ?> href="<?php echo ss_h(sc_url([\'display\'=>$mode,\'entry\'=>null,\'day_page\'=>null])); ?>"><?php echo $label; ?></a><?php endforeach; ?></nav>\n<details class="sc-filters">',1)
s=s.replace('<form method="get"><input type="hidden" name="date"', '<form method="get"><input type="hidden" name="display" value="<?php echo ss_h($display); ?>"><input type="hidden" name="date"',1)
s=s.replace("sc_url(['day'=>$key,'day_page'=>null])", "sc_url(['day'=>$key,'day_page'=>null])",1)
s=s.replace('href="<?php echo ss_h(sc_url([\'day\'=>$key,\'day_page\'=>null])); ?>"', 'data-sc-day="<?php echo ss_h($key); ?>" href="<?php echo ss_h(sc_url([\'day\'=>$key,\'day_page\'=>null])); ?>#day-list"',1)
start=s.index('<section class="sc-card" id="day-list">');end=s.index('<?php if($detail): ?>', start)
panel=s[start:end]
panel=panel.replace('id="day-list"','id="day-list" tabindex="-1" aria-live="polite"',1)
panel=panel.replace('count($dayEntries); ?> allocations','$dayTotal; ?> allocations',1)
panel=panel.replace("<?php foreach(array_slice($dayEntries,($dayPage-1)*15,15)as$e): ?>", '<?php foreach($visibleDayEntries as$e): ?>')
panel=panel.replace('count($dayEntries)>15','$dayTotal>$daySize').replace('$dayPage*15<count($dayEntries)','$dayPage*$daySize<$dayTotal')
panel=panel.replace("elseif(!$dayEntries)", "elseif(!$dayTotal)")
panel=panel.replace('<p class="sc-muted">Requested dates', '<?php if($past): ?><p class="sc-muted">This is a past date. New preferred dates must be today or later; the action above explicitly requests today.</p><?php endif; ?><p class="sc-muted">Requested dates',1)
s=s[:start]+s[end:]
grid=s.index('<section class="sc-card sc-calendar"');gridEnd=s.index('<?php if($detail): ?>',grid)
s=s[:grid]+panel+"<?php if($display==='calendar'): ?>\n"+s[grid:gridEnd]+"<?php endif; ?>\n"+(WORK/'gantt-view.php.txt').read_text()+s[gridEnd:]
s=s.replace("sc_url(['edit'=>$detail['id']])", "sc_url(['edit'=>$detail['id'],'display'=>'calendar'])")
s=s.replace('assets/support_calendar.js?v=2.805','assets/support_calendar.js?v=2.807')
s=s.replace('</main><script', '</main><?php if($display===\'gantt\'): ?><script src="assets/support_gantt.min.js?v=1.2.2" defer></script><?php endif; ?><script',1)
# Attach actual daisyUI components while retaining house behavior selectors.
s=s.replace('class="sc-btn','class="sup-btn sc-btn').replace('class="sc-card','class="sup-card sc-card')
write('support_calendar.php',s)
s=read('system_support.php').replace('class="ss-btn','class="sup-btn ss-btn').replace('class="ss-card','class="sup-card ss-card')
write('system_support.php',s)
print('Calendar/day panel/Gantt server view integrated; source-only syntax checks follow.')
