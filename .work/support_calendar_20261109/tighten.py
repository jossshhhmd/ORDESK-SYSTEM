from pathlib import Path
root=Path(__file__).resolve().parents[2]
def read(rel):return (root/rel).read_bytes().decode('utf-8-sig').replace('\r\n','\n')
def write(rel,s):(root/rel).write_bytes(s.replace('\n','\r\n').encode())
s=read('helpers/system_support.php')
s=s.replace("    if (!$usable) return is_file($manifest)?json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR):[];",'''    if (!$usable) {
        $stored=is_file($manifest)?json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR):[];
        foreach($stored as$f){$file=$dir.'/'.basename($f['path']);if(!is_file($file)||!hash_equals($f['sha256'],hash_file('sha256',$file)))throw new InvalidArgumentException('A staged attachment is missing. Reselect the same files and retry.');}
        return $stored;
    }''',1)
# Preserve application activity logging without reporting a post-commit log error as a failed save.
start=s.index('function ss_command($conn,$action,$input)')
tail=s[start:]
tail=tail.replace("    return ss_transaction($conn,function()use($conn,$action,$fields,$uid,$token,$rid,$scope,$hash,$files,$input){", "    $saved=false;\n    $out=ss_transaction($conn,function()use($conn,$action,$fields,$uid,$token,$rid,$scope,$hash,$files,$input,&$saved){\n        $saved=false;",1)
tail=tail.replace("ss_insert_files($conn,$files,null,null,$id);return [$id,false];", "ss_insert_files($conn,$files,null,null,$id);$saved=true;return [$id,false];",1)
tail=tail.replace("        return $result;\n    });\n}", "        $saved=true;return $result;\n    });\n    if($saved){try{ss_log_activity($conn,strtoupper($action),'SUPPORT', 'Support command committed.');}catch(Throwable $e){error_log('Support activity log: '.$e->getMessage());}}\n    return $out;\n}",1)
s=s[:start]+tail
write('helpers/system_support.php',s)
s=read('helpers/support_calendar.php')
s=s.replace("$affected=$v['request_ids'];foreach($links as$l)if((int)$l['entry_id']===$v['id'])$affected[]=(int)$l['request_id'];", "$affected=in_array($v['action'],['save','cancel'],true)?$v['request_ids']:[];foreach($links as$l)if(in_array($v['action'],['save','cancel'],true)&&(int)$l['entry_id']===$v['id'])$affected[]=(int)$l['request_id'];",1)
# Correcting an evidence note retains its original kind as an explicit historical fact.
s=s.replace("||$target['event_type']==='EVIDENCE'", "")
s=s.replace("throw new InvalidArgumentException('Select a public non-evidence history note to correct.');", "throw new InvalidArgumentException('Select a public history note from this item to correct.');",1)
s=s.replace("            $event=['update'=>'UPDATE_PUBLIC'", "            if($v['action']==='correct' && $target['event_type']==='EVIDENCE') $v['evidence_kind']=$target['evidence_kind'];\n            $event=['update'=>'UPDATE_PUBLIC'",1)
s=s.replace("$v['action']==='evidence'?$v['evidence_kind']:null", "in_array($v['action'],['evidence','correct'],true)?($v['evidence_kind']?:null):null",1)
# Explicit public-safe correction on entry title/note must preserve the private snapshot, not older public bytes.
write('helpers/support_calendar.php',s)
s=read('system_support.php')
# Reuse one bounded page token for multiple conversion forms, avoiding token-bucket eviction on a 25-row page.
s=s.replace("function ss_form_identity($request=null) {\n    return", "function ss_form_identity($request=null) {\n    static $token=null; if($token===null)$token=ss_new_form_token('command');\n    return",1)
s=s.replace("ss_h(ss_new_form_token('command'))", "ss_h($token)",1)
# Each conversion needs its own scoped token; a shared page token cannot identify different requests.
s=s.replace("<input type=\"hidden\" name=\"action\" value=\"convert_feedback\">", "<input type=\"hidden\" name=\"action\" value=\"convert_feedback\"><input type=\"hidden\" name=\"submission_token\" value=\"<?php echo ss_h(ss_new_form_token('convert_'.intval($f['id']))); ?>\">",1)
write('system_support.php',s)
s=read('helpers/system_support.php')
s=s.replace("($action==='submit_feedback'?'feedback':'command')", "($action==='submit_feedback'?'feedback':($action==='convert_feedback'?'convert_'.(int)$fields['feedback_id']:'command'))",1)
write('helpers/system_support.php',s)
# Tests use a separate schema per source revision when an actual failure requires a rerun.
s=read('tasks/support-calendar/check.php')
s=s.replace("$db='codex_support_v2805_fixture_20261109_g'.$group;", "$root=dirname(__DIR__,2);$revision=substr(hash('sha256',file_get_contents(__FILE__).file_get_contents($root.'/helpers/system_support.php').file_get_contents($root.'/helpers/support_calendar.php')),0,8);$db='codex_support_v2805_fixture_20261109_g'.$group.'_'.$revision;",1)
s=s.replace("/^codex_support_v2805_fixture_20261109_g[123]$/D", "/^codex_support_v2805_fixture_20261109_g[123]_[a-f0-9]{8}$/D",1)
s=s.replace("'submission_token'=>token()]),'MIS conversion denied'", "'submission_token'=>token('convert_'.$fid)]),'MIS conversion denied'",1)
s=s.replace("'submission_token'=>token()]);check($out>0", "'submission_token'=>token('convert_'.$fid)]);check($out>0",1)
s=s.replace("'submission_token'=>token()]);check($out===$out2", "'submission_token'=>token('convert_'.$fid)]);check($out===$out2",1)
write('tasks/support-calendar/check.php',s)
print('Tightened staged-file recovery, bounded tokens, activity logs and correction privacy.')
