<?php
/* V2.842 pure checks: no database, no app config. */
require_once __DIR__.'/../../helpers/audit_calendar.php';
require_once __DIR__.'/../../helpers/audit_calendar_instructions.php';
function check($ok,$l){if(!$ok){fwrite(STDERR,"FAIL: $l\n");exit(1);}}
function bad(array $p,$l){try{acal_clean_visit($p);}catch(InvalidArgumentException $e){return;}check(false,$l);}
$ok=['start_time'=>'08:00','end_time'=>'17:30','visit_reason'=>'regular','visit_checklist'=>['PRODUCT','permits','X']];
$v=acal_clean_visit($ok);
check($v==['start_time'=>'08:00','end_time'=>'17:30','visit_reason'=>'REGULAR','visit_checklist'=>'PRODUCT,PERMITS'],'valid visit normalised');
bad(array_diff_key($ok,['start_time'=>1]),'missing start');
bad(array_diff_key($ok,['end_time'=>1]),'missing end');
bad(['end_time'=>'08:00']+$ok,'end equals start');
bad(['end_time'=>'07:00']+$ok,'end before start');
bad(['visit_reason'=>'NOPE']+$ok,'bad reason');
bad(['visit_checklist'=>[]]+$ok,'empty checklist');
bad(['visit_checklist'=>['X']]+$ok,'unknown checklist');
$r=aci_retry_post(['visit_checklist'=>['PRODUCT','bad<']]+$ok);
check($r['start_time']==='08:00'&&$r['visit_reason']==='regular'&&$r['visit_checklist']===['PRODUCT'],'retry keeps visit keys');
echo "PASS onsite V2.842\n";
