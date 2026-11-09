from pathlib import Path
import re
root=Path(__file__).resolve().parents[2]
def read(rel):return (root/rel).read_bytes().decode('utf-8-sig').replace('\r\n','\n')
def write(rel,s):(root/rel).write_bytes(s.replace('\n','\r\n').encode())
s=read('helpers/system_support.php')
anchor="    $files=in_array($action,['create_request','reply','submit_feedback'],true)?ss_stage_files($scope,$token):[];"
s=s.replace(anchor,"""    $known=ss_rows($conn,'SELECT actor_user_id FROM system_support_history WHERE submission_token=?',[$token]);
    if (!ss_form_token_valid($scope,$token,false) && (!$known||(int)$known[0]['actor_user_id']!==$uid)) {
        $feedback=$action==='submit_feedback'?ss_rows($conn,'SELECT user_id FROM system_feedback WHERE submission_token=?',[$token]):[];
        if(!$feedback||(int)$feedback[0]['user_id']!==$uid)throw new InvalidArgumentException('Form expired. Preserve your input and refresh.');
    }
"""+anchor,1)
# Feedback receipt recovery also works after the session form token expires.
s=s.replace("        if(!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('This form expired. Refresh after saving your text.');", "        if($action!=='submit_feedback'&&!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('This form expired. Refresh after saving your text.');",1)
s=s.replace("            ss_exec($conn,'INSERT INTO system_feedback(user_id", "            if(!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('Feedback form expired.');\n            ss_exec($conn,'INSERT INTO system_feedback(user_id",1)
# Unsafe old lower-level writer has no remaining callers; fail rather than persist outside the command boundary.
start=s.index("if (!function_exists('ss_store_attachments')) {")
end=s.index("\nif (!function_exists('",start+1)
s=s[:start]+"if (!function_exists('ss_store_attachments')) {\n    function ss_store_attachments($conn,$field,$requestId=null,$messageId=null,$feedbackId=null,$maxFiles=5) {\n        throw new RuntimeException('Use the transactional support submission command.');\n    }\n}\n"+s[end:]
write('helpers/system_support.php',s)
s=read('system_support.php')
# Description appears once, with a simple timeline marker rather than repeated full text.
s=re.sub(r'<div class="ss-message <\?php echo strtoupper\(\(string\)\$request\[\'requester_role\'\]\).*?<\?php foreach\(\$messages as \$m\):', '<p class="ss-muted">Request submitted; original description is above.</p><?php foreach($messages as $m):',s,count=1,flags=re.S)
s=s.replace("!$isSupportOperator && in_array(strtoupper((string)$request['status']),['RESOLVED','CLOSED'],true)","intval($request['requester_user_id'])===$userId && $request['status']==='CLOSED'")
# Effective requester may also be an operator.
s=s.replace("!$isSupportOperator && strtoupper((string)$request['status'])==='RESOLVED'","intval($request['requester_user_id'])===$userId && strtoupper((string)$request['status'])==='RESOLVED'")
# Latest draft identity matches request/feedback, not every similar form on the page.
s=s.replace("if(form.querySelector('[name=\"action\"]')?.value!==supportDraft.action)return;", "if(form.querySelector('[name=\"action\"]')?.value!==supportDraft.action)return;if(supportDraft.fields.request_id&&form.querySelector('[name=\"request_id\"]')?.value!==supportDraft.fields.request_id)return;if(supportDraft.fields.feedback_id&&form.querySelector('[name=\"feedback_id\"]')?.value!==supportDraft.fields.feedback_id)return;")
# Only restore the last token element in forms with a scoped create/reply token.
s=s.replace("const el=form.elements.namedItem(key);if(!el||el.type==='file')continue;", "const matches=[...form.querySelectorAll('[name]')].filter(el=>el.name===key);const el=matches.at(-1);if(!el||el.type==='file')continue;")
s=s.replace("if(el instanceof RadioNodeList){for(const radio of el)radio.checked=radio.value===value;}else el.value=value;", "if(el.type==='radio'){for(const radio of matches)radio.checked=radio.value===value;}else el.value=value;")
# Server readiness is 503, not a false application failure.
s=s.replace('http_response_code(500);', 'http_response_code(503);',1)
write('system_support.php',s)
s=read('helpers/live_notifications.php')
anchor='return substr(strtoupper(preg_replace('
idx=s.index(anchor,s.index('function ordesk_live_event_key'))
s=s[:idx]+'''if ($module === "SYSTEM_SUPPORT") $status = "";
        '''+s[idx:]
idx=s.index('        if (ordesk_live_table_exists($conn, "system_support_notification_events")')
s=s[:idx]+'        $supportReadAliases = [];\n'+s[idx:]
s=s.replace('r.ticket_no,r.status FROM system_support_notification_events e', '''r.ticket_no,r.status,r.assigned_to_user_id,r.requester_user_id,NOT EXISTS(SELECT 1 FROM system_support_notification_events later WHERE later.request_id=e.request_id AND later.id>e.id AND later.event_type IN ('USER_REPLY','USER_REOPENED','SUPPORT_REPLY','STATUS_CHANGED','USER_CONFIRMED','SUPPORT_ASSIGNED')) current_event FROM system_support_notification_events e''')
anchor='            foreach ($supportRows as $r) {\n                ordesk_live_add('
assert anchor in s
s=s.replace(anchor,'''            foreach ($supportRows as $r) {
                $actionNeeded = !empty($r["current_event"]) && !empty($r["actionable"]) && (
                    ($isSupportOperator && in_array($r["status"],["NEEDS_REVIEW","PLANNED","IN_PROGRESS","DEFERRED"],true) && (!intval($r["assigned_to_user_id"]) || intval($r["assigned_to_user_id"])===intval($ctx["user_id"])) && in_array($r["event_type"],["REQUEST_CREATED","USER_REPLY","USER_REOPENED","SUPPORT_ASSIGNED"],true)) ||
                    (intval($r["requester_user_id"])===intval($ctx["user_id"]) && in_array($r["status"],["WAITING_FOR_USER","RESOLVED"],true) && in_array($r["event_type"],["STATUS_CHANGED","SUPPORT_REPLY"],true))
                );
                $stable=ordesk_live_event_key("SYSTEM_SUPPORT",intval($r["request_id"]),(string)$r["event_type"],"","event:".intval($r["event_id"]));
                foreach(["NEEDS_REVIEW","PLANNED","IN_PROGRESS","WAITING_FOR_USER","DEFERRED","RESOLVED","CLOSED","REJECTED"] as $legacyStatus) {
                    $old="SYSTEM_SUPPORT:".sha1(implode("|",["SYSTEM_SUPPORT",(string)$r["request_id"],(string)$r["event_type"],$legacyStatus,"event:".intval($r["event_id"])]));
                    $supportReadAliases[$old]=$stable;
                }
                ordesk_live_add(''',1)
# Only the support block's two action flags are replaced.
start=s.index('            foreach ($supportRows as $r)')
end=s.index('        /* Apply per-user read state. */',start)
block=s[start:end].replace('!empty($r["actionable"]) ? 95 : 58','$actionNeeded ? 95 : 58').replace('                    !empty($r["actionable"]),','                    $actionNeeded,')
s=s[:start]+block+s[end:]
s=s.replace('$keys = array_keys($items);', '$keys = array_values(array_unique(array_merge(array_keys($items),array_keys($supportReadAliases))));',1)
s=s.replace('if (isset($items[$key])) $items[$key]["is_read"] = true;', 'if (isset($items[$key])) $items[$key]["is_read"] = true;\n                if (isset($supportReadAliases[$key],$items[$supportReadAliases[$key]])) $items[$supportReadAliases[$key]]["is_read"] = true;',1)
write('helpers/live_notifications.php',s)
s=read('sidebar.php')
start=s.index('// PATCH 355: Restore System Support badge')
end=s.index('if ($sb_has_custom_access)',start)
s=s[:start]+'''// patch-v2.805: one support pending definition; unavailable is explicit.
require_once __DIR__ . '/helpers/system_support.php';
$sb_support_pending_count = isset($conn) && $conn ? ss_pending_count($conn) : null;
$sb_support_badge = $sb_support_pending_count===null ? '<span class="badge" title="Support pending count unavailable">Unavailable</span>' : sb_badge($sb_support_pending_count);
'''+s[end:]
s=s.replace('sb_is_page("system_support.php") ? "open"', '(sb_is_page("system_support.php") || sb_is_page("support_calendar.php")) ? "open"',1)
anchor='    <!-- PATCH 355: Global System Support menu restored outside department-specific navigation. -->'
idx=s.index(anchor);section=s[idx:]
section=section.replace('<div class="side-submenu">','''<div class="side-submenu">
            <a href="support_calendar.php" class="<?php echo sb_is_page("support_calendar.php")?'active':''; ?>">Support Calendar</a>
            <?php if ($sb_is_support_operator): ?><a href="system_support.php?mode=new">New Request</a><a href="system_support.php?mode=my">My Requests</a><?php endif; ?>''',1)
s=s[:idx]+section
write('sidebar.php',s)
print('Integrated stable support notifications/read aliases, sidebar, draft and private form guards.')
