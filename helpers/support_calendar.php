<?php
/* patch-v2.805-support-calendar: explicit publication, one owner, private ticket boundaries. */
require_once __DIR__.'/system_support.php';

function sc_readiness($conn, &$reason=null) {
    $reason='QUERY_FAILED';
    try {
        $tables=[
            'system_support_calendar_config'=>['id','owner_user_id','public_owner_label','version','updated_at'],
            'system_support_calendar_entries'=>['id','entry_kind','owner_user_id','parent_focus_id','department','start_date','end_date','public_title','public_note','publication_state','standalone_stage','version','created_at','updated_at','published_at','cancelled_at'],
            'system_support_calendar_links'=>['entry_id','request_id'],
            'system_support_calendar_history'=>['id','entry_id','actor_user_id','event_type','entry_version','submission_token','payload_hash','private_payload','public_text','public_blocker','public_next_step','evidence_kind','supersedes_history_id','created_at']
        ];
        foreach($tables as $table=>$columns){
            $status=ss_rows($conn,'SHOW TABLE STATUS WHERE Name=?',[$table]);
            if(!$status){$reason='MISSING_TABLE';return null;}
            if(strtoupper($status[0]['Engine'])!=='INNODB'){$reason='INVALID_ENGINE';return null;}
            if(array_diff($columns,array_column(ss_rows($conn,"SHOW COLUMNS FROM `$table`"),'Field'))){$reason='MISSING_COLUMNS';return null;}
        }
        foreach(['system_support_calendar_links'=>['uq_sc_request','request_id'],'system_support_calendar_history'=>['uq_sc_history_token','submission_token']]as$t=>[$key,$column]){
            $idx=ss_rows($conn,"SHOW INDEX FROM `$t` WHERE Key_name=?",[$key]);if(count($idx)!==1||$idx[0]['Non_unique']||$idx[0]['Column_name']!==$column){$reason='INVALID_INDEX';return null;}
        }
        $c=ss_rows($conn,'SELECT * FROM system_support_calendar_config WHERE id=1')[0]??null;
        if(!$c){$reason='MISSING_CONFIG';return null;}
        $u=ss_get_user($conn,(int)$c['owner_user_id']);
        if(!$u||$u['status']!=='ACTIVE'||!ss_user_record_is_support_operator($u)){$reason='INVALID_OWNER';return null;}
        if(trim($c['public_owner_label'])===''){$reason='MISSING_LABEL';return null;}
        $reason=null;return $c;
    } catch(Throwable $e){error_log('Support Calendar readiness: '.$e->getMessage());return null;}
}
function sc_is_owner($config) {
    return $config && (int)$config['owner_user_id']===(int)($_SESSION['user_id']??0) && ss_is_support_operator();
}
function sc_stages() {return ['PLANNED'=>'Planned','IN_PROGRESS'=>'In Progress','FOR_CHECKING'=>'For Checking','COMPLETED'=>'Completed'];}
function sc_progress($entry,$statuses) {
    $labels=['NEEDS_REVIEW'=>'Under Review','PLANNED'=>'Planned','IN_PROGRESS'=>'In Progress','WAITING_FOR_USER'=>'Waiting for Requester','DEFERRED'=>'Deferred','RESOLVED'=>'For Checking','CLOSED'=>'Completed support workflow','REJECTED'=>'Rejected / removed from accepted work'];
    $counts=[];foreach($statuses as $status){$label=str_starts_with((string)$status,'@')?(sc_stages()[substr($status,1)]??'Unavailable'):($labels[$status]??'Unavailable');$counts[$label]=($counts[$label]??0)+1;}
    if(!$counts&&$entry['entry_kind']==='WORK')$counts[sc_stages()[$entry['standalone_stage']]??'Unavailable']=1;
    return $counts;
}
function sc_window($date,$view) {
    ss_date($date);if(!in_array($view,['month','week'],true))throw new InvalidArgumentException('Choose Month or Week.');
    $d=new DateTimeImmutable($date,new DateTimeZone('Asia/Manila'));
    $start=$view==='month'?$d->modify('first day of this month'):$d;
    $end=$view==='month'?$d->modify('last day of this month'):$d;
    $start=$start->modify('-'.((int)$start->format('N')-1).' days');$end=$end->modify('+'.(7-(int)$end->format('N')).' days');
    return [$start->format('Y-m-d'),$end->format('Y-m-d')];
}
function sc_list_range($conn,$start,$end,$department='',$owner=false,$stage='') {
    ss_date($start);ss_date($end);
    if($end<$start||strtotime($end)-strtotime($start)>42*86400)throw new InvalidArgumentException('Calendar range is too large.');
    $where=$owner?"(publication_state IN ('PUBLISHED','CANCELLED') OR (publication_state='DRAFT' AND owner_user_id=?))":"publication_state IN ('PUBLISHED','CANCELLED')";
    $params=$owner?[(int)$_SESSION['user_id']]:[];if($department!==''){$where.=' AND department=?';$params[]=$department;}
    $params[]=$end;$params[]=$start;
    $entries=ss_rows($conn,"SELECT * FROM system_support_calendar_entries WHERE $where AND start_date<=? AND end_date>=? ORDER BY start_date,id",$params);
    $ids=array_column($entries,'id');$linked=[];
    if($ids){$ph=implode(',',array_fill(0,count($ids),'?'));foreach(ss_rows($conn,"SELECT l.entry_id,r.status FROM system_support_calendar_links l JOIN system_support_requests r ON r.id=l.request_id WHERE l.entry_id IN ($ph)",$ids)as$row)$linked[$row['entry_id']][]=$row['status'];}
    $out=[];foreach($entries as$e){$p=sc_public_entry($e);$statuses=$linked[$e['id']]??[];
        if($e['entry_kind']==='FOCUS')foreach($entries as$child)if((int)$child['parent_focus_id']===(int)$e['id']&&$child['publication_state']==='PUBLISHED'){$statuses=array_merge($statuses,$linked[$child['id']]??[]);if(empty($linked[$child['id']]))$statuses[]='@'.$child['standalone_stage'];}
        $p['progress']=sc_progress($e,$statuses);if($stage!==''&&!isset($p['progress'][$stage]))continue;$out[]=$p;
    }
    return $out;
}
/* V2.816: open requests with preferred dates that are not scheduled yet. Operators see all, others only their own. */
function sc_requested_range($conn,$start,$end,$all=false) {
    ss_date($start);ss_date($end);
    $mine='';$params=[$end,$start];
    if(!$all&&!ss_is_support_operator()){$mine=' AND r.requester_user_id=?';$params[]=(int)$_SESSION['user_id'];}
    return ss_rows($conn,"SELECT r.id,r.ticket_no,r.subject,r.status,COALESCE(NULLIF(u.department,''),NULLIF(u.branch,''),'-') AS department,r.preferred_start_date AS start_date,COALESCE(r.preferred_end_date,r.preferred_start_date) AS end_date FROM system_support_requests r LEFT JOIN users u ON u.id=r.requester_user_id WHERE r.preferred_start_date IS NOT NULL AND r.status IN ('NEEDS_REVIEW','PLANNED','IN_PROGRESS','WAITING_FOR_USER','DEFERRED') AND r.preferred_start_date<=? AND COALESCE(r.preferred_end_date,r.preferred_start_date)>=?$mine AND NOT EXISTS (SELECT 1 FROM system_support_calendar_links l JOIN system_support_calendar_entries e ON e.id=l.entry_id WHERE l.request_id=r.id AND e.publication_state<>'CANCELLED') ORDER BY r.preferred_start_date,r.id LIMIT 200",$params);
}
/* V2.818: request-form availability for every user. Public allocation titles + department name only of pending requests (never subject/ticket). */
function sc_availability($conn,$start,$end) {
    ss_date($start);ss_date($end);$out=[];
    foreach(ss_rows($conn,"SELECT public_title,start_date,end_date FROM system_support_calendar_entries WHERE publication_state='PUBLISHED' AND start_date<=? AND end_date>=? ORDER BY start_date,id LIMIT 300",[$end,$start])as$e)$out[]=['k'=>'busy','s'=>$e['start_date'],'e'=>$e['end_date'],'t'=>$e['public_title']];
    foreach(sc_requested_range($conn,$start,$end,true)as$r)$out[]=['k'=>'req','s'=>$r['start_date'],'e'=>$r['end_date'],'t'=>$r['department']];
    return $out;
}
/* V2.808: filter choices come only from public allocations, so drafts never leak a department name. */
function sc_departments($conn) {
    return array_column(ss_rows($conn,"SELECT DISTINCT department FROM system_support_calendar_entries WHERE publication_state IN ('PUBLISHED','CANCELLED') AND department<>'' ORDER BY department LIMIT 200"),'department');
}
/* patch-v2.807: bounded published projection; ticket text never enters chart rows. */
function sc_gantt_page($conn,$start,$end,$department='',$stage='',$page=1) {
    sc_window(ss_date($start),'week');ss_date($end);
    if($end<$start||(new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days>42)throw new InvalidArgumentException('Calendar range is too large.');
    $department=ss_text($department,120);
    if($stage!==''&&!in_array($stage,ss_calendar_stages(),true))throw new InvalidArgumentException('Invalid work stage.');
    $where="e.publication_state IN ('PUBLISHED','CANCELLED') AND e.start_date<=? AND e.end_date>=?";
    $params=[$end,$start];
    if($department!==''){$where.=' AND e.department=?';$params[]=$department;}
    if($stage!==''){
        $linked=[];foreach(['NEEDS_REVIEW','PLANNED','IN_PROGRESS','WAITING_FOR_USER','DEFERRED','RESOLVED','CLOSED','REJECTED']as$status)if(isset(sc_progress(['entry_kind'=>'WORK'],[$status])[$stage]))$linked[]=$status;
        $standalone=[];foreach(sc_stages()as$key=>$label)if($label===$stage)$standalone[]=$key;
        // All values below come from the fixed house stage maps, never user SQL.
        $linkedSql=$linked?"r.status IN ('".implode("','",$linked)."')":'0=1';
        $standaloneSql=$standalone?"w.standalone_stage IN ('".implode("','",$standalone)."')":'0=1';
        $matches="(EXISTS(SELECT 1 FROM system_support_calendar_links l JOIN system_support_requests r ON r.id=l.request_id WHERE l.entry_id=w.id AND $linkedSql) OR (NOT EXISTS(SELECT 1 FROM system_support_calendar_links l WHERE l.entry_id=w.id) AND $standaloneSql))";
        $where.=" AND ((e.entry_kind='WORK' AND EXISTS(SELECT 1 FROM system_support_calendar_entries w WHERE w.id=e.id AND $matches)) OR (e.entry_kind='FOCUS' AND EXISTS(SELECT 1 FROM system_support_calendar_entries w WHERE w.parent_focus_id=e.id AND w.publication_state='PUBLISHED' AND $matches)))";
    }
    $total=(int)ss_rows($conn,"SELECT COUNT(*) n FROM system_support_calendar_entries e WHERE $where",$params)[0]['n'];
    $pages=max(1,(int)ceil($total/25));$page=max(1,min((int)$page,$pages));$offset=($page-1)*25;
    $raw=ss_rows($conn,"SELECT e.* FROM system_support_calendar_entries e WHERE $where ORDER BY e.start_date,e.id LIMIT 25 OFFSET $offset",$params);
    $rows=[];$counts=[];$parents=[];
    if($raw){
        $ids=array_map('intval',array_column($raw,'id'));$ph=implode(',',array_fill(0,count($ids),'?'));
        $groups=ss_rows($conn,"SELECT l.entry_id id,r.status marker,COUNT(*) n FROM system_support_calendar_links l JOIN system_support_requests r ON r.id=l.request_id WHERE l.entry_id IN ($ph) GROUP BY l.entry_id,r.status",$ids);
        $children=ss_rows($conn,"SELECT e.parent_focus_id id,r.status marker,COUNT(*) n FROM system_support_calendar_entries e JOIN system_support_calendar_links l ON l.entry_id=e.id JOIN system_support_requests r ON r.id=l.request_id WHERE e.parent_focus_id IN ($ph) AND e.publication_state='PUBLISHED' GROUP BY e.parent_focus_id,r.status",$ids);
        $standalones=ss_rows($conn,"SELECT e.parent_focus_id id,CONCAT('@',e.standalone_stage) marker,COUNT(*) n FROM system_support_calendar_entries e WHERE e.parent_focus_id IN ($ph) AND e.publication_state='PUBLISHED' AND NOT EXISTS(SELECT 1 FROM system_support_calendar_links l WHERE l.entry_id=e.id) GROUP BY e.parent_focus_id,e.standalone_stage",$ids);
        $kind=array_column($raw,'entry_kind','id');
        foreach($groups as$g)if(($kind[$g['id']]??'')==='WORK')$counts[$g['id']][]=$g;
        foreach(array_merge($children,$standalones)as$g)if(($kind[$g['id']]??'')==='FOCUS')$counts[$g['id']][]=$g;
        $parentIds=array_values(array_unique(array_filter(array_map('intval',array_column($raw,'parent_focus_id')))));
        if($parentIds){$pp=implode(',',array_fill(0,count($parentIds),'?'));$parents=array_column(ss_rows($conn,"SELECT id,public_title FROM system_support_calendar_entries WHERE id IN ($pp) AND publication_state='PUBLISHED'",$parentIds),'public_title','id');}
        foreach($raw as$entry){
            $row=sc_public_entry($entry);$row['progress']=[];
            foreach($counts[$entry['id']]??[]as$g){$label=array_key_first(sc_progress($entry,[$g['marker']]));$row['progress'][$label]=($row['progress'][$label]??0)+(int)$g['n'];}
            if(!$row['progress'])$row['progress']=sc_progress($entry,[]);
            $parent=(int)($entry['parent_focus_id']??0);$row['parent_title']=$parents[$parent]??'';
            if($row['parent_title']==='')$row['parent_focus_id']=null;
            $rows[]=$row;
        }
    }
    return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
}

function sc_public_entry($entry) {
    return array_intersect_key($entry,array_flip(['id','entry_kind','parent_focus_id','department','start_date','end_date','public_title','public_note','publication_state','standalone_stage','updated_at']));
}
function sc_public_history($conn,$id,$page=1) {
    $predicate="h.entry_id=? AND h.event_type IN ('PUBLISH','RESCHEDULE','CANCEL','UPDATE_PUBLIC','CORRECT_PUBLIC','EVIDENCE') AND NOT EXISTS (SELECT 1 FROM system_support_calendar_history c WHERE c.entry_id=h.entry_id AND c.event_type='CORRECT_PUBLIC' AND c.supersedes_history_id=h.id)";
    $total=(int)ss_rows($conn,"SELECT COUNT(*) n FROM system_support_calendar_history h WHERE $predicate",[$id])[0]['n'];$page=max(1,min($page,max(1,(int)ceil($total/15))));$offset=($page-1)*15;
    $rows=ss_rows($conn,"SELECT h.id,h.event_type,h.public_text,h.public_blocker,h.public_next_step,h.evidence_kind,h.created_at FROM system_support_calendar_history h WHERE $predicate ORDER BY h.id DESC LIMIT 15 OFFSET $offset",[$id]);
    return [$rows,$total,$page];
}
function sc_history($conn,$entry,$event,$private,$public='',$token=null,$hash=null,$blocker=null,$next=null,$evidence=null,$supersedes=null) {
    $json=json_encode($private,JSON_THROW_ON_ERROR);if(strlen($json)>262144)throw new InvalidArgumentException('Calendar change is too large.');
    ss_exec($conn,'INSERT INTO system_support_calendar_history(entry_id,actor_user_id,event_type,entry_version,submission_token,payload_hash,private_payload,public_text,public_blocker,public_next_step,evidence_kind,supersedes_history_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())',[(int)$entry['id'],(int)$_SESSION['user_id'],$event,(int)$entry['version'],$token,$hash,$json,$public,$blocker,$next,$evidence,$supersedes]);
}
function sc_normalize($input) {
    $v=[];foreach(['action','public_title','department','start_date','end_date','entry_kind','publication_state','standalone_stage','public_note','reason','public_text','public_blocker','public_next_step','evidence_kind']as$k)$v[$k]=ss_text($input[$k]??'',in_array($k,['public_title','department'],true)?($k==='public_title'?160:120):5000);
    foreach(['id','expected_version','parent_focus_id','supersedes_history_id']as$k){$raw=$input[$k]??'0';if(!ctype_digit((string)$raw))throw new InvalidArgumentException('Invalid calendar reference.');$v[$k]=(int)$raw;}
    $ids=$input['request_ids']??[];if(!is_array($ids)||count($ids)>50)throw new InvalidArgumentException('Select no more than 50 linked requests.');$v['request_ids']=[];
    foreach($ids as$id){if(!ctype_digit((string)$id)||(int)$id<1)throw new InvalidArgumentException('Invalid linked request.');$v['request_ids'][]=(int)$id;}$v['request_ids']=array_values(array_unique($v['request_ids']));sort($v['request_ids']);
    foreach(['ticket_versions','move_versions']as$key){$v[$key]=[];foreach(($input[$key]??[])as$id=>$version){if(!ctype_digit((string)$id)||!ctype_digit((string)$version))throw new InvalidArgumentException('Invalid linked version.');$v[$key][(int)$id]=(int)$version;}ksort($v[$key]);}
    if(!in_array($v['action'],['save','cancel','update','evidence','correct'],true))throw new InvalidArgumentException('Unknown calendar action.');
    if($v['action']==='save'){
        ss_date($v['start_date']);ss_date($v['end_date']);
        if($v['end_date']<$v['start_date']||$v['public_title']===''||$v['department']===''||!in_array($v['entry_kind'],['FOCUS','WORK'],true)||!in_array($v['publication_state'],['DRAFT','PUBLISHED'],true))throw new InvalidArgumentException('Complete the title, department, valid dates and work type.');
        if($v['entry_kind']==='FOCUS'&&($v['parent_focus_id']||$v['request_ids']))throw new InvalidArgumentException('Focus blocks contain work items, not direct ticket links.');
        if($v['entry_kind']==='WORK'&&!$v['request_ids']&&!isset(sc_stages()[$v['standalone_stage']]))throw new InvalidArgumentException('Choose the standalone work stage.');
    }
    return $v;
}
function sc_apply_command($conn,$input) {
    $config=sc_readiness($conn);if(!sc_is_owner($config))throw new InvalidArgumentException('Only the configured calendar owner may change this calendar.');
    $v=sc_normalize($input);$token=ss_text($input['submission_token']??'',64);if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('Calendar form expired.');
    $hash=hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));
    return ss_transaction($conn,function()use($conn,$v,$config,$token,$hash){
        sc_lock_config($conn,$config);
        $receipt=ss_rows($conn,'SELECT * FROM system_support_calendar_history WHERE submission_token=?',[$token]);
        if($receipt){$r=$receipt[0];if((int)$r['actor_user_id']!==(int)$_SESSION['user_id']||!hash_equals($r['payload_hash'],$hash))throw new InvalidArgumentException('Calendar retry differs from the saved operation.');return (int)$r['entry_id'];}
        if(!ss_form_token_valid('calendar',$token,false))throw new InvalidArgumentException('Calendar form expired. Your input is preserved.');
        if(!isset($_SESSION['sc_previews'][$token])||!hash_equals($_SESSION['sc_previews'][$token],$hash))throw new InvalidArgumentException('Preview this exact public change before saving.');
        return sc_save_locked($conn,$v,$config,$token,$hash);
    });
}
/* V2.810: the owner lock, shared by the calendar command and by "Schedule now" on a new request. Must run inside an open transaction. */
function sc_lock_config($conn,$config) {
    $locked=ss_rows($conn,'SELECT * FROM system_support_calendar_config WHERE id=1 FOR UPDATE')[0]??null;
    if(!$locked||$locked['owner_user_id']!==$config['owner_user_id']||!sc_is_owner($locked))throw new InvalidArgumentException('Calendar ownership changed. Reload.');
    $owner=ss_get_user($conn,(int)$locked['owner_user_id']);if(!$owner||$owner['status']!=='ACTIVE'||!ss_user_record_is_support_operator($owner))throw new InvalidArgumentException('Calendar owner is unavailable.');
}
/* V2.810: the unchanged body of the calendar command, moved out of its transaction closure so a new request and its schedule commit together (ss_transaction cannot nest).
   Caller owns the transaction, the owner lock, the form token and the preview gate. */
function sc_save_locked($conn,$v,$config,$token,$hash) {
        $links=ss_rows($conn,'SELECT entry_id,request_id FROM system_support_calendar_links ORDER BY request_id');$affected=in_array($v['action'],['save','cancel'],true)?$v['request_ids']:[];foreach($links as$l)if(in_array($v['action'],['save','cancel'],true)&&(int)$l['entry_id']===$v['id'])$affected[]=(int)$l['request_id'];$affected=array_values(array_unique($affected));sort($affected);
        $requests=[];foreach($affected as$id){$r=ss_rows($conn,'SELECT * FROM system_support_requests WHERE id=? FOR UPDATE',[$id])[0]??null;if(!ss_can_view_request($r)||!isset($v['ticket_versions'][$id])||(int)$r['workflow_version']!==$v['ticket_versions'][$id])throw new InvalidArgumentException('A linked request changed. Reload and review.');$requests[$id]=$r;}
        $all=ss_rows($conn,'SELECT * FROM system_support_calendar_entries WHERE owner_user_id=? ORDER BY id FOR UPDATE',[(int)$config['owner_user_id']]);$by=[];foreach($all as$e)$by[(int)$e['id']]=$e;
        $old=$v['id']?($by[$v['id']]??null):null;
        if($v['id']&&(!$old||(int)$old['version']!==$v['expected_version']))throw new InvalidArgumentException('Calendar item changed. Reload and review.');
        if(!$old&&$v['action']!=='save')throw new InvalidArgumentException('Save an item first.');
        $e=$old??['id'=>0,'version'=>0,'owner_user_id'=>$config['owner_user_id']];$event='EDIT';$public='';
        if($v['action']==='save'){
            if($old&&$old['publication_state']==='CANCELLED')throw new InvalidArgumentException('Create a new item after a cancellation.');
            if($old&&$old['publication_state']==='PUBLISHED'&&$v['publication_state']!=='PUBLISHED')throw new InvalidArgumentException('Published work cannot become a private draft. Cancel explicitly.');
            if($old&&$old['entry_kind']!==$v['entry_kind'])throw new InvalidArgumentException('Work type cannot change after creation.');
            if($v['parent_focus_id']){$parent=$by[$v['parent_focus_id']]??null;if(!$parent||$parent['entry_kind']!=='FOCUS'||$parent['publication_state']==='CANCELLED'||$v['parent_focus_id']===$v['id']||$v['start_date']<$parent['start_date']||$v['end_date']>$parent['end_date']||$v['publication_state']==='PUBLISHED'&&$parent['publication_state']!=='PUBLISHED')throw new InvalidArgumentException('Work must fit inside its active parent focus.');}
            foreach($all as$other){
                if((int)$other['parent_focus_id']===$v['id']&&$v['id']&&$other['publication_state']!=='CANCELLED'&&($other['start_date']<$v['start_date']||$other['end_date']>$v['end_date']))throw new InvalidArgumentException('Reschedule the child work first; it would be outside this focus.');
                if($v['publication_state']!=='PUBLISHED'||$other['publication_state']!=='PUBLISHED'||(int)$other['id']===$v['id']||$other['start_date']>$v['end_date']||$other['end_date']<$v['start_date'])continue;
                if((int)$other['id']===$v['parent_focus_id']||(int)$other['parent_focus_id']===$v['id']&&$v['id'])continue;
                if($v['reason']==='')throw new InvalidArgumentException('Overlapping published allocation: enter an explicit override reason to continue.');
            }
            if($old&&$old['publication_state']==='PUBLISHED'&&($old['start_date']!==$v['start_date']||$old['end_date']!==$v['end_date'])&&$v['reason']==='')throw new InvalidArgumentException('Enter a reason for rescheduling.');
            foreach(['entry_kind','department','start_date','end_date','public_title','public_note','publication_state','standalone_stage']as$k)$e[$k]=$v[$k];$e['parent_focus_id']=$v['parent_focus_id']?:null;
            if($e['entry_kind']==='FOCUS'||$v['request_ids'])$e['standalone_stage']=null;
            if(!$old){ss_exec($conn,'INSERT INTO system_support_calendar_entries(owner_user_id,entry_kind,department,start_date,end_date,public_title,public_note,publication_state,parent_focus_id,standalone_stage,created_at,updated_at,published_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW(),?)',[(int)$e['owner_user_id'],$e['entry_kind'],$e['department'],$e['start_date'],$e['end_date'],$e['public_title'],$e['public_note'],$e['publication_state'],$e['parent_focus_id'],$e['standalone_stage'],$e['publication_state']==='PUBLISHED'?date('Y-m-d H:i:s'):null]);$e['id']=(int)mysqli_insert_id($conn);$event='CREATE';}
            else{ss_exec($conn,'UPDATE system_support_calendar_entries SET department=?,start_date=?,end_date=?,public_title=?,public_note=?,publication_state=?,parent_focus_id=?,standalone_stage=?,version=version+1,updated_at=NOW(),published_at=IF(?=\'PUBLISHED\',COALESCE(published_at,NOW()),published_at) WHERE id=?',[$e['department'],$e['start_date'],$e['end_date'],$e['public_title'],$e['public_note'],$e['publication_state'],$e['parent_focus_id'],$e['standalone_stage'],$e['publication_state'],(int)$e['id']]);$e['version']++;}
            if($e['publication_state']==='PUBLISHED'){$event=$old&&$old['publication_state']==='PUBLISHED'?'RESCHEDULE':'PUBLISH';$public=$v['public_text']?:'Published allocation updated.';}
            $movedSources=[];
            foreach($links as$l)if(in_array((int)$l['request_id'],$v['request_ids'],true)&&(int)$l['entry_id']!==(int)$e['id']){
                $source=$by[(int)$l['entry_id']]??null;if(!$source||!isset($v['move_versions'][(int)$source['id']])||!isset($movedSources[(int)$source['id']])&&(int)$source['version']!==$v['move_versions'][(int)$source['id']])throw new InvalidArgumentException('Previous allocation changed. Review the move.');
                $remaining=ss_rows($conn,'SELECT request_id FROM system_support_calendar_links WHERE entry_id=? AND request_id<>?',[(int)$source['id'],(int)$l['request_id']]);if(!$remaining&&!isset(sc_stages()[$v['standalone_stage']]))throw new InvalidArgumentException('Choose an explicit stage for the previous work after unlinking.');
                ss_exec($conn,'UPDATE system_support_calendar_entries SET version=version+1,updated_at=NOW(),standalone_stage=IF(?=0,?,standalone_stage) WHERE id=?',[count($remaining),$v['standalone_stage'],(int)$source['id']]);$source['version']++;$by[(int)$source['id']]=$source;$movedSources[(int)$source['id']]=true;sc_history($conn,$source,'UNLINK',['request_id'=>$l['request_id'],'moved_to'=>$e['id'],'reason'=>$v['reason']]);
                ss_exec($conn,'DELETE FROM system_support_calendar_links WHERE request_id=?',[(int)$l['request_id']]);
            }
            $previous=[];foreach($links as$l)if((int)$l['entry_id']===(int)$e['id'])$previous[]=(int)$l['request_id'];
            foreach(array_diff($previous,$v['request_ids'])as$id){ss_exec($conn,'DELETE FROM system_support_calendar_links WHERE entry_id=? AND request_id=?',[(int)$e['id'],$id]);sc_history($conn,$e,'UNLINK',['request_id'=>$id]);}
            foreach(array_diff($v['request_ids'],$previous)as$id){ss_exec($conn,'INSERT INTO system_support_calendar_links(entry_id,request_id) VALUES (?,?)',[(int)$e['id'],$id]);sc_history($conn,$e,'LINK',['request_id'=>$id]);}
        }elseif($v['action']==='cancel'){
            if($old['publication_state']!=='PUBLISHED'||$v['reason']==='')throw new InvalidArgumentException('Only published work can be cancelled, with a reason.');
            foreach($all as$child)if((int)$child['parent_focus_id']===$v['id']&&$child['publication_state']==='PUBLISHED')throw new InvalidArgumentException('Reschedule or cancel the published child work first.');
            ss_exec($conn,"UPDATE system_support_calendar_entries SET publication_state='CANCELLED',cancelled_at=NOW(),version=version+1,updated_at=NOW() WHERE id=?",[$v['id']]);$e['version']++;$event='CANCEL';$public=$v['public_text']?:'Published allocation cancelled.';
        }else{
            if($old['publication_state']!=='PUBLISHED')throw new InvalidArgumentException('Public updates require a published item.');
            if($v['public_text']==='')throw new InvalidArgumentException('Enter a deliberate safe public note.');
            if($v['action']==='evidence'&&!in_array($v['evidence_kind'],['LOCAL_PREPARED','OWNER_UPLOADED','LIVE_ACCEPTED'],true))throw new InvalidArgumentException('Choose an explicit release evidence kind.');
            if($v['action']==='correct'){
                $target=ss_rows($conn,'SELECT * FROM system_support_calendar_history WHERE id=? AND entry_id=?',[$v['supersedes_history_id'],$v['id']])[0]??null;
                if(!$target||!in_array($target['event_type'],['UPDATE_PUBLIC','CORRECT_PUBLIC','PUBLISH','RESCHEDULE','CANCEL','EVIDENCE'],true))throw new InvalidArgumentException('Select a public history note from this item to correct.');
            }
            if($v['action']==='correct') $v['evidence_kind']=$target['evidence_kind'];
            $event=['update'=>'UPDATE_PUBLIC','evidence'=>'EVIDENCE','correct'=>'CORRECT_PUBLIC'][$v['action']];$public=$v['public_text'];ss_exec($conn,'UPDATE system_support_calendar_entries SET version=version+1,updated_at=NOW() WHERE id=?',[$v['id']]);$e['version']++;
        }
        if(in_array($v['action'],['save','cancel'],true))foreach($requests as$r){ss_exec($conn,'UPDATE system_support_requests SET workflow_version=workflow_version+1,updated_at=NOW() WHERE id=?',[(int)$r['id']]);ss_history($conn,$r['id'],'SCHEDULE_UPDATED',$r['status'],$r['status'],'Calendar allocation updated.',true);if((int)$r['requester_user_id']!==(int)$_SESSION['user_id'])ss_notify($conn,$r['id'],(int)$r['requester_user_id'],false,'SCHEDULE_UPDATED','Support schedule update','Review the confirmed dates on your support request.');}
        sc_history($conn,$e,$event,['before'=>$old,'after'=>$e,'reason'=>$v['reason'],'links'=>$v['request_ids']],$public,$token,$hash,$v['public_blocker']?:null,$v['public_next_step']?:null,in_array($v['action'],['evidence','correct'],true)?($v['evidence_kind']?:null):null,$v['action']==='correct'?$v['supersedes_history_id']:null);
        return (int)$e['id'];
}
function sc_confirmed($conn,$rid) {
    if(!sc_readiness($conn))return null;
    return ss_rows($conn,"SELECT e.start_date,e.end_date,e.id,e.public_title FROM system_support_calendar_links l JOIN system_support_calendar_entries e ON e.id=l.entry_id WHERE l.request_id=? AND e.publication_state='PUBLISHED'",[$rid])[0]??null;
}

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
