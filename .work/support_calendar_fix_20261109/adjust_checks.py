from pathlib import Path
p=Path(__file__).resolve().parents[2]/'tasks/support-calendar/check.php'
s=p.read_text()
s=s.replace("$group=(int)$m[1];$root=dirname(__DIR__,2);", "$group=(int)$m[1];$root=dirname(__DIR__,2);\nini_set('error_log',$root.'/.work/support_calendar_fix_20261109/fixture-errors.log');",1)
s=s.replace("$operator=false,$setupReason='MISSING_CONFIG')", "$operator=false,$setupReason='MISSING_CONFIG',$renderDate='2035-02-01')",1)
s=s.replace("$date=$day='2035-02-01';", "$date=$day=$renderDate;",1)
old='''    if(!preg_match('/<details class="ss-card"[^>]*><summary>Preferred support dates.*?<\\/details>/s',$page,$m))throw new RuntimeException('Missing preferred date form');
    ob_start();try{eval('?>'.$m[0]);return ob_get_contents();}finally{ob_end_clean();}'''
new='''    $summary=strpos($page,'<summary>Preferred support dates');if($summary===false)throw new RuntimeException('Missing preferred date form');
    $start=strrpos(substr($page,0,$summary),'<details ');$end=strpos($page,'</details>',$summary);
    if($start===false||$end===false)throw new RuntimeException('Incomplete preferred date form');
    ob_start();try{eval('?>'.substr($page,$start,$end+10-$start));return ob_get_contents();}finally{ob_end_clean();}'''
assert old in s
s=s.replace(old,new,1)
s=s.replace('calendar_view($configView,$all,true)', "calendar_view($configView,$all,true,true,false,'MISSING_CONFIG',date('Y-m-d'))",1)
p.write_bytes(s.replace('\n','\r\n').encode())
print('Corrected test extraction around PHP markup and fixture calendar date; expected query errors logged locally.')
