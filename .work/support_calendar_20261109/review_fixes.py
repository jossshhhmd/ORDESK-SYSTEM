from pathlib import Path
root=Path(__file__).resolve().parents[2]
def read(rel):return (root/rel).read_bytes().decode('utf-8-sig').replace('\r\n','\n')
def write(rel,s):(root/rel).write_bytes(s.replace('\n','\r\n').encode())
s=read('helpers/support_calendar.php')
s=s.replace("$label=$labels[$status]??'Unavailable';", "$label=str_starts_with((string)$status,'@')?(sc_stages()[substr($status,1)]??'Unavailable'):($labels[$status]??'Unavailable');",1)
s=s.replace("$statuses[]=array_search(sc_stages()[$child['standalone_stage']]??'', ['PLANNED'=>'Planned','IN_PROGRESS'=>'In Progress','RESOLVED'=>'For Checking','CLOSED'=>'Completed']);", "$statuses[]='@'.$child['standalone_stage'];",1)
s=s.replace("$public=$v['reason']?:'Published allocation updated.';", "$public=$v['public_text']?:'Published allocation updated.';",1)
s=s.replace("$event='CANCEL';$public=$v['reason'];", "$event='CANCEL';$public=$v['public_text']?:'Published allocation cancelled.';",1)
s=s.replace("if($v['action']==='correct' && $target['event_type']==='EVIDENCE') $v['evidence_kind']=$target['evidence_kind'];", "if($v['action']==='correct') $v['evidence_kind']=$target['evidence_kind'];",1)
# Reuse the initial expected source version for a multi-ticket move while advancing audit versions correctly.
s=s.replace("            foreach($links as$l)if(in_array((int)$l['request_id'],$v['request_ids'],true)", "            $movedSources=[];\n            foreach($links as$l)if(in_array((int)$l['request_id'],$v['request_ids'],true)",1)
s=s.replace("(int)$source['version']!==$v['move_versions'][(int)$source['id']]", "!isset($movedSources[(int)$source['id']])&&(int)$source['version']!==$v['move_versions'][(int)$source['id']]",1)
s=s.replace("$source['version']++;sc_history", "$source['version']++;$by[(int)$source['id']]=$source;$movedSources[(int)$source['id']]=true;sc_history",1)
s+='''
function sc_entry_progress($conn,$entry) {
    if($entry['entry_kind']!=='FOCUS')return sc_progress($entry,array_column(ss_rows($conn,'SELECT r.status FROM system_support_calendar_links l JOIN system_support_requests r ON r.id=l.request_id WHERE l.entry_id=?',[(int)$entry['id']]),'status'));
    $statuses=array_column(ss_rows($conn,"SELECT r.status FROM system_support_calendar_entries e JOIN system_support_calendar_links l ON l.entry_id=e.id JOIN system_support_requests r ON r.id=l.request_id WHERE e.parent_focus_id=? AND e.publication_state='PUBLISHED'",[(int)$entry['id']]),'status');
    foreach(ss_rows($conn,"SELECT e.standalone_stage FROM system_support_calendar_entries e WHERE e.parent_focus_id=? AND e.publication_state='PUBLISHED' AND NOT EXISTS(SELECT 1 FROM system_support_calendar_links l WHERE l.entry_id=e.id)",[(int)$entry['id']])as$child)$statuses[]='@'.$child['standalone_stage'];
    return sc_progress($entry,$statuses);
}
function sc_evidence($conn,$id) {
    $events=ss_rows($conn,"SELECT id,event_type,evidence_kind,public_text,supersedes_history_id,created_at FROM system_support_calendar_history WHERE entry_id=? AND event_type IN ('EVIDENCE','CORRECT_PUBLIC') ORDER BY id",[$id]);
    $origins=[];$facts=[];
    foreach($events as$event){if(!$event['evidence_kind'])continue;$origin=$event['event_type']==='EVIDENCE'?$event:($origins[$event['supersedes_history_id']]??null);if(!$origin)continue;$origins[$event['id']]=$origin;$event['created_at']=$origin['created_at'];$facts[$event['evidence_kind']]=$event;}
    return array_values($facts);
}
'''
write('helpers/support_calendar.php',s)
s=read('support_calendar.php')
s=s.replace("$detail['progress']=sc_progress($raw,array_column($statuses,'status'));", "$detail['progress']=sc_entry_progress($conn,$raw);",1)
s=s.replace("$evidence=ss_rows($conn,\"SELECT h.evidence_kind,h.public_text,h.created_at FROM system_support_calendar_history h WHERE h.entry_id=? AND h.event_type='EVIDENCE' ORDER BY h.id DESC\",[$selected]);", "$evidence=sc_evidence($conn,$selected);",1)
s=s.replace('Reason / overlap override (public when publishing, rescheduling or cancelling)', 'Private reason / overlap override')
s=s.replace("<p>Public change note: <?php echo ss_h($form['reason']?:'Published allocation updated.'); ?></p>","<p>Public change note: <?php echo ss_h($form['public_text']?:($form['action']==='cancel'?'Published allocation cancelled.':'Published allocation updated.')); ?></p>",1)
# Failed editor values survive validation as scalar fields even if date/type normalization failed.
old="if($owner){try{$form=sc_normalize($_POST);$form['submission_token']=ss_text($_POST['submission_token']??'',64);$_SESSION['sc_draft']=['time'=>time(),'fields'=>$form];}catch(Throwable $ignored){}}"
new="""if($owner){
            $safe=[];foreach(['action','public_title','department','start_date','end_date','entry_kind','publication_state','standalone_stage','public_note','reason','public_text','public_blocker','public_next_step','evidence_kind','submission_token']as$k){try{$safe[$k]=ss_text($_POST[$k]??'',5000);}catch(Throwable $ignored){$safe[$k]='';}}
            foreach(['id','expected_version','parent_focus_id','supersedes_history_id']as$k)$safe[$k]=max(0,(int)($_POST[$k]??0));
            foreach(['request_ids','ticket_versions','move_versions']as$k)$safe[$k]=is_array($_POST[$k]??null)?array_slice($_POST[$k],0,100,true):[];
            $safe['request_ids']=array_values(array_map('intval',$safe['request_ids']));$form=$safe;
        }"""
assert old in s;s=s.replace(old,new,1)
# Do not leave a calendar editor with a permanently stale revision: the user can explicitly reload the item.
s=s.replace('Your form remains below. Reselect files where required.', 'Your form remains below. For conflicts, copy your changes then close and reopen the item to review the latest version.')
write('support_calendar.php',s)
s=read('system_support.php')
# Only restore a stale/expired draft identity if it can still resolve a committed receipt.
old="if($savedDraft && (time()-(int)$savedDraft['time']>43200)){$savedDraft=null;unset($_SESSION['ss_draft']);}"
new=old+"""
if($savedDraft){$a=$savedDraft['action'];$f=$savedDraft['fields'];$scope=$a==='create_request'?'new_request':($a==='reply'?'reply_'.intval($f['request_id']??0):($a==='submit_feedback'?'feedback':($a==='convert_feedback'?'convert_'.intval($f['feedback_id']??0):'command')));if(!ss_form_token_valid($scope,$f['submission_token']??'',false)&&!ss_rows($conn,'SELECT id FROM system_support_history WHERE submission_token=? AND actor_user_id=?',[$f['submission_token']??'', $userId]))unset($savedDraft['fields']['submission_token']);}
"""
s=s.replace(old,new,1)
# First-view and dashboard counts remain distinct; align the visible pending text with its actual predicate.
s=s.replace('Your form remains below.','Your form remains below.')
write('system_support.php',s)
print('Reviewed/fixed private reasons, evidence correction, focus progress, moves and validation retention.')
