from pathlib import Path
p=Path('helpers/audit_calendar_requests.php');s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
old="""    if($conflicts)throw new RuntimeException('Schedule conflict for '.$person['full_name'].': '.implode(', ',array_keys($conflicts)).'. Existing schedules were kept.',409);
}"""
new="""    if($conflicts)throw new RuntimeException('Schedule conflict for '.$person['full_name'].': '.implode(', ',array_keys($conflicts)).'. Existing schedules were kept.',409);
    // shortcut: corrected native source dates remain reserved, upgrade with an archival-safe rebooking design.
    $from=min($days);$to=max($days);
    $reserved=aper_query($conn,'SELECT activity_date FROM audit_cal_native_daily WHERE employee_id=? AND activity_date BETWEEN ? AND ?',[(int)$person['id'],$from,$to]);
    foreach($reserved as $row)if(in_array($row['activity_date'],$days,true))throw new RuntimeException('The original Head Office or approved request still reserves '.$row['activity_date'].'. Its correction history is preserved; contact the administrator before reusing that date.',409);
}"""
if s.count(old)!=1:raise RuntimeError('missing insertion point')
p.write_bytes(s.replace(old,new,1).replace('\n',nl).encode('utf-8'))
