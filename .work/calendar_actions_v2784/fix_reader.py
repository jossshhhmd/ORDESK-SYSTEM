from pathlib import Path
p=Path('helpers/audit_calendar_requests.php');s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
start=s.index('function acn_daily_rows(')
old=s[start:]
if not old.rstrip().endswith('}'):raise RuntimeError('unexpected file suffix')
new='''function acn_daily_rows($conn,$from,$to,array $employees=[],$q='') {
    if(!acn_ready($conn)) {
        if(aper_query($conn,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('audit_cal_native_daily','audit_cal_time_off_requests','audit_cal_write_guard') LIMIT 1"))throw new RuntimeException(acn_notice(),503);
        return [];
    }
    $out=[];foreach(acx_rows($conn,$from,$to) as $row) {
        if($row['kind_code']!=='NATIVE')continue;
        if($employees&&!in_array((string)$row['employee_id'],array_map('strval',$employees),true))continue;
        $item=acx_payload($row);
        if($q!==''&&mb_stripos($item['text'].' '.$item['staff_name'],$q)===false)continue;
        $out[]=$item;
    }
    usort($out,fn($a,$b)=>[$a['date'],$a['staff_name'],$a['id']]<=>[$b['date'],$b['staff_name'],$b['id']]);return $out;
}
'''
p.write_bytes((s[:start]+new).replace('\n',nl).encode('utf-8'))
