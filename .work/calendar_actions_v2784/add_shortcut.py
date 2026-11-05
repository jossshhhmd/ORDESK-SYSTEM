from pathlib import Path
p=Path('helpers/audit_calendar_requests.php');s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
a="    $reserved=aper_query($conn,'SELECT activity_date FROM audit_cal_native_daily WHERE employee_id=? AND activity_date BETWEEN ? AND ?',[(int)$person['id'],$from,$to]);"
assert s.count(a)==1
s=s.replace(a,'    // shortcut: corrected native source dates remain reserved, upgrade with an archival-safe rebooking design.\n'+a,1)
p.write_bytes(s.replace('\n',nl).encode('utf-8'))
