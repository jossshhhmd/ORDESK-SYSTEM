from pathlib import Path
r=Path(__file__).resolve().parents[2]
p=r/'helpers/audit_directory.php';s=p.read_text(encoding='utf-8-sig')
s=s.replace("require_once __DIR__ . '/audit_personnel.php';","require_once __DIR__ . '/audit_personnel.php';\nrequire_once __DIR__ . '/audit_directory_context.php';")
s=s.replace("'resignation_date' => 'Resignation Date',","'resignation_date' => 'Resignation Date',\n            'transfer_date' => 'Transfer Date',")
s=s.replace("'RESIGNATION DATE' => 'resignation_date',","'RESIGNATION DATE' => 'resignation_date',\n            'TRANSFER DATE' => 'transfer_date',")
s=s.replace("'resignation_date' => 'Resignation Date'] as", "'resignation_date' => 'Resignation Date', 'transfer_date' => 'Transfer Date'] as")
s=s.replace("'status_remarks', 'resignation_date', 'position'", "'status_remarks', 'resignation_date', 'transfer_date', 'position'")
s=s.replace("$err=aper_position_error($merged['position']??'', $existing[$code]['position']??'');", "$dateErrors=adir_employment_errors($merged);\n            if($dateErrors){$r['errors']=array_merge($r['errors'],$dateErrors);$r['action']='ERROR';$summary['error']++;continue;}\n            $err=aper_position_error($merged['position']??'', $existing[$code]['position']??'');")
s=s.replace("$d['position']=aper_position($d['position']??'');\n        $positionError", "$dateErrors=adir_employment_errors($d);if($dateErrors)throw new RuntimeException(implode(' ',$dateErrors));\n        $d['position']=aper_position($d['position']??'');\n        $positionError")
s=s.replace('status_remarks,resignation_date,source,created_by', 'status_remarks,resignation_date,transfer_date,source,created_by')
s=s.replace('VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)','VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
s=s.replace("$d['status_remarks'], $d['resignation_date'], $source", "$d['status_remarks'], $d['resignation_date'], $d['transfer_date']??null, $source")
s=s.replace("str_repeat('s', 14) . 'isis'", "str_repeat('s', 15) . 'isis'")
s=s.replace("if(!$before)throw new RuntimeException('Employee not found.');", "if(!$before)throw new RuntimeException('Employee not found.');\n        $dateErrors=adir_employment_errors(array_replace($before,$set));if($dateErrors)throw new RuntimeException(implode(' ',$dateErrors));")
# Fields absent from an older caller must preserve event history as well.
s=s.replace("if ($existing) $raw['employee_code'] = $existing['employee_code'];", "if ($existing) { $raw['employee_code'] = $existing['employee_code'];\n            foreach(['resignation_date','transfer_date']as $f)if(!array_key_exists($f,$post))$raw[$f]=$existing[$f]??null;\n        }")
start=s.index("if (!function_exists('adir_list'))")
end=s.index("if (!function_exists('adir_counts'))",start)
s=s[:start]+'''if (!function_exists('adir_list')) {
    function adir_list($conn, $q, $status) { return adir_filtered_rows($conn,array_replace(adir_filter_defaults(),['q'=>$q,'status'=>$status])); }
}

'''+s[end:]
s=s.replace("function adir_ensure_schema($conn) { aper_require_schema($conn);return true; }", """function adir_ensure_schema($conn) {
    aper_require_schema($conn);
    if(!aper_query($conn,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_directory' AND COLUMN_NAME='transfer_date' AND DATA_TYPE='date' AND IS_NULLABLE='YES'"))throw new RuntimeException('Audit Directory setup is incomplete. Import migrations/V2_694_audit_directory_transfer_date.sql after a database backup.');
    return true;
}""")
p.write_text(s,encoding='utf-8')
