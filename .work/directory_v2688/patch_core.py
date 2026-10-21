from pathlib import Path
import re
def edit(p,fn):
 s=Path(p).read_text(encoding='utf-8');Path(p).write_text(fn(s),encoding='utf-8')
def replace(s,a,b):
 if a not in s: raise ValueError('Missing target '+a[:100])
 return s.replace(a,b)
def access(s):
 s=replace(s,'if (!ordesk_is_audit_tc()) return [false, "Only the Audit Team Coordinator can manage Audit staff accounts."];','if (!ordesk_can_manage_audit_personnel()) return [false, "Only Audit TC / Audit Manager can manage Audit staff accounts."];')
 s=replace(s,'ordesk_is_audit_tc()) ? "MANAGE" : "NONE"','ordesk_can_manage_audit_personnel()) ? "MANAGE" : "NONE"')
 s=replace(s,'"route" => "audit_directory.php"','"route" => "audit_directory.php?view=dashboard"')
 s += '''
// V2.688: effective workspace role only; no permission inheritance from the admin actor.
function ordesk_can_manage_audit_personnel() {
    return ordesk_is_logged_in() && ordesk_current_department() === 'AUDIT' && in_array(ordesk_raw_role(), ['TC','MANAGER'], true);
}
function ordesk_require_audit_personnel() {
    ordesk_require_login();
    if (ordesk_can_manage_audit_personnel()) return;
    http_response_code(403);
    if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false) {
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'message'=>'Audit TC / Audit Manager access required.']); exit;
    }
    ordesk_forbidden('Audit TC / Audit Manager access required.');
}
'''
 # Existing files sometimes end in closing tags.
 s=s.replace('?>\n\n// V2.688','\n// V2.688')
 return s
edit('helpers/access.php',access)
def directory(s):
 s=s.replace("require_once __DIR__ . '/dorm.php';","require_once __DIR__ . '/dorm.php';\nrequire_once __DIR__ . '/audit_personnel.php';")
 s=s.replace("'resignation_date' => 'Resignation Date',","'resignation_date' => 'Resignation Date',\n            'status_remarks' => 'Remarks',\n            'position' => 'Position',\n            'job_assignment' => 'Job Assignment',")
 s=s.replace("'RESIGNATION DATE' => 'resignation_date',","'RESIGNATION DATE' => 'resignation_date',\n            'REMARKS' => 'status_remarks',\n            'STATUS NOTE RESIGN ONLY' => 'status_remarks',\n            'POSITION' => 'position',\n            'JOB ASSIGNMENT' => 'job_assignment',")
 s=s.replace("if (!function_exists('adir_ensure_schema')) {\n    function adir_ensure_schema($conn)","if (!function_exists('adir_ensure_base_schema')) {\n    function adir_ensure_base_schema($conn)")
 s=s.replace("if ($text === 'ACTIVE') return ['ACTIVE', '', null];","if (in_array($text, ['ACTIVE','AWOL','TRANSFER'],true)) return [$text, '', null];")
 s=s.replace('(use ACTIVE or RESIGN)','(use ACTIVE, RESIGN, AWOL or TRANSFER)')
 target="if ($statusErr !== null) $errors[] = $statusErr;"
 s=replace(s,target,target+'''
        if (isset($raw['status_remarks']) && trim((string)$raw['status_remarks'])!=='') $data['status_remarks']=mb_substr(trim((string)$raw['status_remarks']),0,1000);
        $data['position']=trim((string)($raw['position']??''));
        $data['job_assignment']=aper_assignment_key($raw['job_assignment']??'');
        // Import can omit Position while updating Assignment; merged validation runs in classify.
        if ($data['position']!=='' && !in_array($data['position'],aper_positions(),true)) $errors[]='Invalid Position';
        if ($data['job_assignment']!=='' && !isset(aper_jobs()[$data['job_assignment']])) $errors[]='Invalid Job Assignment';
''')
 s=s.replace("'status_remarks', 'resignation_date'] as $field)","'status_remarks', 'resignation_date', 'position', 'job_assignment'] as $field)")
 s=s.replace("            if ($field === 'status_remarks' && ($data['status'] ?? '') === '') continue;\n",'')
 s=re.sub(r'        // A status change also clears an old remark.*?\n        return array_values', '        return array_values',s,flags=re.S)
 target="            $code = $r['data']['employee_code'];\n            if (!isset($existing[$code]))"
 s=replace(s,target,"""            $code = $r['data']['employee_code'];
            $merged=$existing[$code]??[];
            foreach($r['data'] as $k=>$v)if($v!==null && $v!=='')$merged[$k]=$v;
            $err=aper_assignment_error($merged['position']??'', $merged['job_assignment']??'');
            if($err!==''){$r['errors'][]=$err;$r['action']='ERROR';$summary['error']++;continue;}
            if (!isset($existing[$code]))""")
 s=s.replace("        [$rows, $summary, $existing] = adir_classify($conn, $rows);\n        mysqli_begin_transaction($conn);","        mysqli_begin_transaction($conn);\n        aper_query($conn,'SELECT id FROM audit_directory ORDER BY id FOR UPDATE');\n        [$rows, $summary, $existing] = adir_classify($conn, $rows);")
 s=s.replace("        mysqli_stmt_close($stmt);\n        return $id;\n    }\n}\n\nif (!function_exists('adir_update'))", "        mysqli_stmt_close($stmt);\n        aper_query($conn,'UPDATE audit_directory SET position=?,job_assignment=? WHERE id=?',[$d['position']??'',$d['job_assignment']??'',$id]);\n        adir_log($conn,'PERSONNEL_ADD',$d['employee_code'],'employee_id='.$id.'; source='.$source.'; status='.$d['status'].'.');\n        return $id;\n    }\n}\n\nif (!function_exists('adir_update'))")
 s=s.replace("'status_remarks', 'resignation_date'];","'status_remarks', 'resignation_date', 'position', 'job_assignment'];")
 # Wrap the existing update in a transaction so status + account disable are atomic, even outside imports.
 s=replace(s,"        $allowed = ['full_name'", "        return aper_tx($conn,function()use($conn,$id,$set,$actor){\n        $before=aper_query($conn,'SELECT * FROM audit_directory WHERE id=? FOR UPDATE',[$id])[0]??null;\n        if(!$before)throw new RuntimeException('Employee not found.');\n        $allowed = ['full_name'")
 target="        if (!$ok) throw new RuntimeException('Unable to update the directory row.');\n        return true;"
 s=replace(s,target,"""        if (!$ok) throw new RuntimeException('Unable to update the directory row.');
        if(isset($set['status']))aper_disable($conn,$id,$set['status']);
        adir_log($conn,'PERSONNEL_EDIT',$before['employee_code'],'employee_id='.$id.'; fields='.implode(',',array_keys($set)).'; status '.$before['status'].' -> '.($set['status']??$before['status']).'.');
        return true;
        });""")
 s=s.replace("['ACTIVE', 'RESIGN']", "['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER']")
 s=s.replace('Choose ACTIVE or RESIGN','Choose ACTIVE, RESIGN, AWOL or TRANSFER')
 s=replace(s,"$d['status_remarks'] = $status === 'RESIGN' ? mb_substr(strtoupper(trim((string) ($post['status_remarks'] ?? ''))), 0, 60) : '';","$d['status_remarks'] = mb_substr(trim((string) ($post['status_remarks'] ?? '')), 0, 1000);\n        $assignmentError=aper_assignment_error($d['position'],$d['job_assignment']);\n        if($assignmentError!=='')throw new RuntimeException($assignmentError);")
 s=s.replace("        if ($status === 'ACTIVE') $set['status_remarks'] = '';\n",'')
 s=s.replace("if ($status === 'ACTIVE' || $status === 'RESIGN')", "if (in_array($status,['ACTIVE','RESIGN','AWOL','TRANSFER'],true))")
 s=s.replace("FIELD(status,'ACTIVE','RESIGN')","FIELD(status,'ACTIVE','RESIGN','AWOL','TRANSFER')")
 s=s.replace("$out = ['ACTIVE' => 0, 'RESIGN' => 0];","$out = ['ACTIVE' => 0, 'RESIGN' => 0, 'AWOL' => 0, 'TRANSFER' => 0];")
 s+='\nfunction adir_ensure_schema($conn) { aper_require_schema($conn);return true; }\n'
 return s
edit('helpers/audit_directory.php',directory)
def admin(s):
 s=replace(s,"        ordesk_admin_control_ensure_tables($conn);\n        if (!ordesk_admin_control_table_exists($conn, 'ordesk_session_registry')) return;","        require_once __DIR__.'/personnel_access.php';\n        pacc_enforce($conn);\n        ordesk_admin_control_ensure_tables($conn);\n        if (!ordesk_admin_control_table_exists($conn, 'ordesk_session_registry')) return;")
 target="        $_SESSION['user_id'] = intval($u['id']);"
 s=replace(s,target,target+"\n        require_once __DIR__.'/personnel_access.php';\n        pacc_capture($conn,intval($u['id']));")
 return s
edit('helpers/admin_user_control.php',admin)
def login(s):
 s=replace(s,'} elseif (strtoupper((string)($user["status"] ?? "ACTIVE")) !== "ACTIVE") {','} elseif (!pacc_eligible(pacc_state($conn,(int)$user["id"]))) {')
 s=replace(s,'$_SESSION["user_id"] = intval($user["id"]);','$_SESSION["user_id"] = intval($user["id"]);\n                pacc_capture($conn,intval($user["id"]));')
 # Config loads admin session helper but no active user; ensure auth functions exist on login.
 s=replace(s,'require_once "config/database.php";','require_once "config/database.php";\nrequire_once __DIR__."/helpers/personnel_access.php";')
 return s
edit('login.php',login)
def profile(s):
 s=replace(s,'require_once __DIR__ . "/helpers/password_policy.php";','require_once __DIR__ . "/helpers/password_policy.php";\nrequire_once __DIR__."/helpers/audit_personnel.php";')
 s=replace(s,'    <div class="grid">','    <!-- patch-v2.688 -->\n    <?php echo aper_profile_html($conn,$user_id); ?>\n    <div class="grid">')
 s=replace(s,'    </style>', '''    .personnel-jd {margin:20px 0;overflow-wrap:anywhere}
    .personnel-jd li {margin:10px 0;line-height:1.6}
    .personnel-duties {display:grid;gap:12px}
    .personnel-duties article {padding:16px;background:#f5f8fc;border:1px solid #dce5ef;border-radius:12px}
    .personnel-duty {white-space:pre-wrap;line-height:1.6}
    .personnel-duties p {margin:8px 0;line-height:1.5}
    </style>''')
 return s
edit('profile.php',profile)
