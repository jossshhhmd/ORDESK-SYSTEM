from pathlib import Path
root=Path(__file__).resolve().parents[2]
def read(rel):return (root/rel).read_bytes().decode('utf-8-sig').replace('\r\n','\n')
def save(rel,s):(root/rel).write_bytes(s.replace('\n','\r\n').encode())
s=read('system_support.php')
s=s.replace("require_once __DIR__ . '/helpers/system_support.php';","require_once __DIR__ . '/helpers/system_support.php';\nrequire_once __DIR__ . '/helpers/support_calendar.php';",1)
start=s.index("if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {")
end=s.index("\n$mode = strtolower",start)
s=s[:start]+'''function ss_form_identity($request=null) {
    return '<input type="hidden" name="submission_token" value="'.ss_h(ss_new_form_token('command')).'"><input type="hidden" name="expected_version" value="'.intval($request['workflow_version']??0).'">';
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action=ss_text($_POST['action']??'',40);
    try {
        $out=ss_command($conn,$action,$_POST);
        unset($_SESSION['ss_draft']);
        ss_flash('success','Saved successfully.');
        $id=$action==='create_request'?(int)$out[0]:($action==='convert_feedback'?(int)$out:(int)($_POST['request_id']??0));
        ss_redirect($id?'system_support.php?mode=detail&request_id='.$id:'system_support.php?mode=feedback');
    } catch (Throwable $e) {
        error_log('Support save: '.$e->getMessage());
        ss_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():($e instanceof RuntimeException&&str_contains($e->getMessage(),'outcome uncertain')?$e->getMessage():'Unable to complete the save. Your input is retained; retry this form.'));
        try { $draft=ss_command_fields($action,$_POST);$draft['submission_token']=ss_text($_POST['submission_token']??'',64);$_SESSION['ss_draft']=['time'=>time(),'action'=>$action,'fields'=>$draft]; } catch(Throwable $ignored) {}
        $id=(int)($_POST['request_id']??0);
        ss_redirect($id?'system_support.php?mode=detail&request_id='.$id:($action==='create_request'?'system_support.php?mode=new':'system_support.php?mode=feedback'));
    }
}
''' + s[end:]
s=s.replace("$allowedSupportModes = ['dashboard','all','feedback','detail'];","$allowedSupportModes = ['dashboard','all','new','my','feedback','detail'];")
s=s.replace("$mode === 'my' && !$isSupportOperator","$mode === 'my'").replace("$mode === 'new' && !$isSupportOperator","$mode === 'new'")
s=s.replace("if (!$isSupportOperator) {\n    $userCounts", "if (true) {\n    $userCounts",1)
s=s.replace("if (!$isSupportOperator && $mode !== 'new')", "if ($mode !== 'new')")
# Bounded list pagination: preserve filters and count with the same predicate.
s=s.replace("$sql .= ' ORDER BY r.updated_at DESC,r.id DESC LIMIT ' . max(1, min(500, intval($limit)));",'''$page=max(1,(int)($_GET['list_page']??1));
    $countSql=preg_replace('/^SELECT .*?FROM system_support_requests/s','SELECT COUNT(*) n FROM system_support_requests',$sql);
    $GLOBALS['ss_list_total']=(int)ss_rows($conn,$countSql,$params)[0]['n'];
    $page=min($page,max(1,(int)ceil($GLOBALS['ss_list_total']/25)));
    $GLOBALS['ss_list_page']=$page;
    $sql .= ' ORDER BY r.updated_at DESC,r.id DESC LIMIT 25 OFFSET '.(($page-1)*25);''')
s=s.replace("$requestRows = ss_request_list($conn, true, $userId, [], 20);","$requestRows = ss_request_list($conn, true, $userId, ['pending_only'=>true], 20);")
s=s.replace("$search = trim((string)($filters['search'] ?? ''));","if (!empty($filters['pending_only'])) $sql .= \" AND r.status IN ('NEEDS_REVIEW','PLANNED','IN_PROGRESS','DEFERRED')\";\n    $search = trim((string)($filters['search'] ?? ''));",1)
start=s.index("$feedbackRows = [];")
end=s.index("\n$newRequestToken",start)
s=s[:start]+'''$feedbackRows=[];
if ($mode==='feedback') {
    $where=$isSupportOperator?'1=1':'f.user_id=?';$params=$isSupportOperator?[]:[$userId];
    $feedbackTotal=(int)ss_rows($conn,"SELECT COUNT(*) n FROM system_feedback f WHERE $where",$params)[0]['n'];
    $feedbackPage=max(1,min((int)($_GET['list_page']??1),max(1,(int)ceil($feedbackTotal/25))));
    $offset=($feedbackPage-1)*25;
    $feedbackRows=ss_rows($conn,"SELECT f.*,u.full_name,u.email,u.department,u.branch,r.ticket_no converted_ticket_no FROM system_feedback f LEFT JOIN users u ON u.id=f.user_id LEFT JOIN system_support_requests r ON r.id=f.converted_request_id WHERE $where ORDER BY f.created_at DESC,f.id DESC LIMIT 25 OFFSET $offset",$params);
}
''' +s[end:]
# Shared forms need effective version/token; new/create forms retain their existing scoped token as last field.
s=s.replace('echo csrf_field();','echo csrf_field(); echo ss_form_identity($request);')
# New Request/My Requests tabs remain available for support operators too.
s=s.replace('<nav class="ss-tabs" aria-label="System Support navigation">','<nav class="ss-tabs" aria-label="System Support navigation"><a class="ss-tab" href="support_calendar.php">Support Calendar</a><?php if($isSupportOperator): ?><a class="ss-tab" href="system_support.php?mode=new">New Request</a><a class="ss-tab" href="system_support.php?mode=my">My Requests</a><?php endif; ?>',1)
s=s.replace('<body>','<body>\n<!-- patch-v2.805-support-calendar -->',1)
anchor='    <div class="ss-sticky-submit"><button class="ss-btn primary" type="submit" data-submit-button>Submit Request</button></div>'
assert anchor in s
s=s.replace(anchor,'''    <details class="ss-card"><summary>Preferred support dates (optional, tentative)</summary><p class="ss-muted">A preference is a request. Only the calendar owner confirms a schedule.</p><div class="ss-grid"><div class="ss-field"><label for="preferred-start">Preferred start</label><input class="ss-input" type="date" id="preferred-start" name="preferred_start_date" value="<?php echo ss_h(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',(string)($_GET['preferred_date']??''))?$_GET['preferred_date']:''); ?>"></div><div class="ss-field"><label for="preferred-end">Preferred end</label><input class="ss-input" type="date" id="preferred-end" name="preferred_end_date"></div></div><label for="preferred-note">Scheduling note (private)</label><textarea class="ss-textarea" id="preferred-note" name="preferred_date_note" maxlength="5000"></textarea></details>
'''+anchor,1)
# Replace redundant operator panels with one transactional action.
start=s.index('<?php if($isSupportOperator): ?><section class="ss-card"><h3>Support Team Actions</h3>')
end=s.index('<?php endif; ?>',start)+len('<?php endif; ?>')
s=s[:start]+'''<?php if($isSupportOperator): ?><section class="ss-card"><h3>Support Team Actions</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="support_update"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="ss-field"><label for="assigned">Assigned to</label><select class="ss-select" id="assigned" name="assigned_to_user_id"><option value="0">Shared Queue / Unassigned</option><?php foreach($supportOperators as $op): ?><option value="<?php echo intval($op['id']); ?>" <?php echo intval($request['assigned_to_user_id'])===intval($op['id'])?'selected':''; ?>><?php echo ss_h($op['full_name']?:$op['email']); ?></option><?php endforeach; ?></select></div><div class="ss-field"><label for="operator-status">Status</label><select class="ss-select" id="operator-status" name="status"><?php foreach($statuses as $v=>$label): if(!ss_transition_allowed($request['status'],$v))continue; ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['status']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select></div><label for="status-note">Public status note / reason</label><textarea class="ss-textarea" id="status-note" name="status_note" maxlength="5000"></textarea><label for="priority">Internal priority</label><select class="ss-select" id="priority" name="internal_priority"><?php foreach($priorities as $v=>$label): ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['internal_priority']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select><label for="internal-note">Internal note</label><textarea class="ss-textarea" id="internal-note" name="internal_note" maxlength="5000"><?php echo ss_h($request['internal_note']); ?></textarea><button class="ss-btn primary" type="submit">Save support update</button></form><p><a href="support_calendar.php?ticket=<?php echo intval($request['id']); ?>">Review calendar allocation</a></p></section><?php endif; ?>''' +s[end:]
# Remove the competing Yes/No resolution question from the rating form.
start=s.find('<div class="ss-field"><label>Is your concern resolved?</label>')
if start<0:
    start=s.find('<div class="ss-field"><label>Was your concern resolved?</label>')
if start>=0:
    end=s.index('</div>',start)+len('</div>');s=s[:start]+s[end:]
# Exact resolved_yes control can have a different legacy label; strip its containing field.
import re
s=re.sub(r'<div class="ss-field"><label>[^<]*</label><select class="ss-select" name="resolved_yes">.*?</select></div>','',s,flags=re.S)
s=s.replace("in_array($request['status'],['RESOLVED','CLOSED'],true)","$request['status']==='CLOSED'")
# Explicit reason on requester resolution and CLOSED reopen.
s=s.replace('<input type="hidden" name="action" value="resolution">','<input type="hidden" name="action" value="resolution"><label for="resolution-reason">Reason if still an issue</label><textarea class="ss-textarea" id="resolution-reason" name="reason" maxlength="5000"></textarea>',1)
anchor='<?php if($isSupportOperator): ?><section class="ss-card"><h3>Support Team Actions</h3>'
reopen='''<?php if($request['status']==='CLOSED' && (intval($request['requester_user_id'])===$userId||$isSupportOperator)): ?><section class="ss-card"><h3>Same issue again?</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="reopen_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><label for="reopen-reason">Reason for reopening</label><textarea class="ss-textarea" id="reopen-reason" name="reason" required maxlength="5000"></textarea><button class="ss-btn light">Reopen this request</button></form></section><?php endif; ?>
'''
s=s.replace(anchor,reopen+anchor,1)
# Detail keeps requested and authoritative confirmed dates distinct.
anchor='<aside>\n'
assert anchor in s
s=s.replace(anchor,'''<aside>
<section class="ss-card"><h3>Support dates</h3><p>Requested: <?php echo ss_h(($request['preferred_start_date']??'')? $request['preferred_start_date'].' to '.$request['preferred_end_date']:'No preferred dates'); ?></p><?php $confirmed=sc_confirmed($conn,(int)$request['id']); ?><p>Confirmed: <?php echo ss_h($confirmed?$confirmed['start_date'].' to '.$confirmed['end_date']:'Not confirmed'); ?></p><?php if(!empty($request['preferred_date_note'])): ?><p><?php echo nl2br(ss_h($request['preferred_date_note'])); ?></p><?php endif; ?></section>
''',1)
# Reviewed feedback conversion requires editable validated fields, keeping source feedback intact.
s=s.replace('<input type="hidden" name="action" value="convert_feedback">','''<input type="hidden" name="action" value="convert_feedback"><details><summary>Review conversion fields</summary><label>Subject<input class="ss-input" name="subject" minlength="4" maxlength="180" required value="<?php echo ss_h(mb_substr($f['feedback_text']??$r['feedback_text']??'',0,180)); ?>"></label><label>Description<textarea class="ss-textarea" name="description" minlength="5" required><?php echo ss_h($f['feedback_text']??$r['feedback_text']??''); ?></textarea></label><label>Request type<select name="request_type"><?php foreach($types as $type=>$label): ?><option value="<?php echo ss_h($type); ?>"><?php echo ss_h($label); ?></option><?php endforeach; ?></select></label><input type="hidden" name="impact" value="NORMAL"><input type="hidden" name="module_area" value="Other"></details>''')
# Batch feedback attachment queries rather than one query per row.
s=s.replace("ss_get_attachments($conn,0,0,intval($f['id']))", "($feedbackAttachments[intval($f['id'])]??[])")
before='$newRequestToken ='
idx=s.index(before)
s=s[:idx]+'''$feedbackAttachments=[];
if($feedbackRows){$ids=array_map('intval',array_column($feedbackRows,'id'));$ph=implode(',',array_fill(0,count($ids),'?'));foreach(ss_rows($conn,"SELECT * FROM system_support_attachments WHERE feedback_id IN ($ph) ORDER BY id",$ids)as$a)$feedbackAttachments[(int)$a['feedback_id']][]=$a;}
''' +s[idx:]
# One bounded server session draft, restored only into its matching form (never HTML injection).
idx=s.index('$types = ss_request_types(); $statuses')
s=s[:idx]+'''$savedDraft=$_SESSION['ss_draft']??null;
if($savedDraft && (time()-(int)$savedDraft['time']>43200)){$savedDraft=null;unset($_SESSION['ss_draft']);}
''' +s[idx:]
s=s.replace('</main>\n<script>','''</main>
<?php $total=$mode==='feedback'?($feedbackTotal??0):($GLOBALS['ss_list_total']??0);$current=$mode==='feedback'?($feedbackPage??1):($GLOBALS['ss_list_page']??1); if($total>25): ?><nav class="ss-main" aria-label="Support list pages"><span><?php echo intval($total); ?> records</span><?php for($p=max(1,$current-2);$p<=min((int)ceil($total/25),$current+2);$p++): $query=$_GET;$query['list_page']=$p; ?><a class="ss-tab" <?php echo $p===$current?'aria-current="page"':''; ?> href="?<?php echo ss_h(http_build_query($query)); ?>"><?php echo $p; ?></a><?php endfor; ?></nav><?php endif; ?>
<script>
const supportDraft=<?php echo json_encode($savedDraft,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
if(supportDraft){document.querySelectorAll('form[method="post"]').forEach(form=>{if(form.querySelector('[name="action"]')?.value!==supportDraft.action)return;for(const [key,value] of Object.entries(supportDraft.fields)){const el=form.elements.namedItem(key);if(!el||el.type==='file')continue;if(el instanceof RadioNodeList){for(const radio of el)radio.checked=radio.value===value;}else el.value=value;}});}
window.addEventListener('pageshow',()=>document.querySelectorAll('[data-submit-button]').forEach(b=>{b.disabled=false;if(b.dataset.original)b.textContent=b.dataset.original;}));
''',1)
save('system_support.php',s)
# File guard: deny parent-message internal bytes even if request or feedback itself is visible.
s=read('system_support_file.php').replace('ss_ensure_schema($conn);',"if (!ss_ensure_schema($conn)) { http_response_code(503); exit('System Support setup is unavailable.'); }",1)
anchor="if (!$allowed) { http_response_code(403);"
idx=s.index(anchor)
s=s[:idx]+'''if ($allowed && intval($attachment['message_id']??0)>0) {
    $parent=ss_rows($conn,'SELECT request_id,is_internal FROM system_support_messages WHERE id=?',[intval($attachment['message_id'])])[0]??null;
    $allowed=$parent && intval($parent['request_id'])===$requestId && (empty($parent['is_internal'])||ss_is_support_operator());
}
''' +s[idx:]
save('system_support_file.php',s)
print('Applied bounded page/controller/form/list and private-file changes.')
