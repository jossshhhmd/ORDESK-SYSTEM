from pathlib import Path

root=Path(__file__).resolve().parents[2]
def edit(name, old, new):
    p=root/name;data=p.read_bytes();s=data.decode()
    old=old.replace('\r\n','\n');new=new.replace('\r\n','\n');s=s.replace('\r\n','\n')
    if s.count(old)!=1:raise RuntimeError(f'Expected one match in {name}: {old[:90]} ({s.count(old)})')
    s=s.replace(old,new,1)
    p.write_bytes(s.replace('\n','\r\n').encode() if b'\r\n' in data else s.encode())

edit('helpers/support_calendar.php','function sc_readiness($conn) {\n    try {', "function sc_readiness($conn, &$reason=null) {\n    $reason='QUERY_FAILED';\n    try {")
edit('helpers/support_calendar.php', '''            if(!$status||strtoupper($status[0]['Engine'])!=='INNODB'||array_diff($columns,array_column(ss_rows($conn,"SHOW COLUMNS FROM `$table`"),'Field')))return null;''', '''            if(!$status){$reason='MISSING_TABLE';return null;}
            if(strtoupper($status[0]['Engine'])!=='INNODB'){$reason='INVALID_ENGINE';return null;}
            if(array_diff($columns,array_column(ss_rows($conn,"SHOW COLUMNS FROM `$table`"),'Field'))){$reason='MISSING_COLUMNS';return null;}''')
edit('helpers/support_calendar.php', '''$idx=ss_rows($conn,"SHOW INDEX FROM `$t` WHERE Key_name=?",[$key]);if(count($idx)!==1||$idx[0]['Non_unique']||$idx[0]['Column_name']!==$column)return null;''', '''$idx=ss_rows($conn,"SHOW INDEX FROM `$t` WHERE Key_name=?",[$key]);if(count($idx)!==1||$idx[0]['Non_unique']||$idx[0]['Column_name']!==$column){$reason='INVALID_INDEX';return null;}''')
edit('helpers/support_calendar.php', '''        $u=$c?ss_get_user($conn,(int)$c['owner_user_id']):null;
        return $u&&$u['status']==='ACTIVE'&&ss_user_record_is_support_operator($u)&&trim($c['public_owner_label'])!==''?$c:null;''', '''        if(!$c){$reason='MISSING_CONFIG';return null;}
        $u=ss_get_user($conn,(int)$c['owner_user_id']);
        if(!$u||$u['status']!=='ACTIVE'||!ss_user_record_is_support_operator($u)){$reason='INVALID_OWNER';return null;}
        if(trim($c['public_owner_label'])===''){$reason='MISSING_LABEL';return null;}
        $reason=null;return $c;''')

edit('support_calendar.php', "$config=sc_readiness($conn);$owner=sc_is_owner($config);", "$setupReason=null;$config=sc_readiness($conn,$setupReason);$owner=sc_is_owner($config);$isSupportOperator=ss_is_support_operator();$workflowReady=ss_ensure_schema($conn);$calendarLoaded=false;")
edit('support_calendar.php', "    if($config){\n        $entries=sc_list_range", "    if($config&&$workflowReady){\n        $entries=sc_list_range")
edit('support_calendar.php', '''            $evidence=sc_evidence($conn,$selected);
        }
    }
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Calendar data is unavailable.';$entries=[];}''', '''            $evidence=sc_evidence($conn,$selected);
        }
        $calendarLoaded=true;
    }
}catch(Throwable $e){error_log('Support Calendar load: '.$e->getMessage());$error=$e instanceof InvalidArgumentException?$e->getMessage():'Calendar data is unavailable.';$entries=[];$detail=null;$calendarLoaded=false;}''')
edit('support_calendar.php', "$editing=$owner && (", "$editing=$owner && $workflowReady && $calendarLoaded && (")
edit('support_calendar.php', 'assets/support_calendar.css?v=2.805', 'assets/support_calendar.css?v=2.806')
edit('support_calendar.php', '<!-- patch-v2.805-support-calendar -->', '<!-- patch-v2.805-support-calendar -->\n<!-- patch-v2.806-support-calendar-fix -->')
edit('support_calendar.php', '<a class="sc-btn primary" href="system_support.php?mode=new&amp;preferred_date=<?php echo ss_h($day); ?>">Request Support</a><?php if($owner): ?>', '<?php if($workflowReady): ?><a class="sc-btn primary" href="system_support.php?mode=new&amp;preferred_date=<?php echo ss_h($day); ?>">Request Support</a><?php endif; ?><?php if($owner&&$workflowReady&&$calendarLoaded): ?>')
edit('support_calendar.php', '''<?php if(!$config): ?><section class="sc-card"><h2>Calendar setup unavailable</h2><p>The calendar tables and verified active owner must be configured before published allocations can be shown.</p><a class="sc-btn" href="system_support.php?mode=new">Submit an ordinary support request</a></section><?php else: ?>''', '''<?php if(!$calendarLoaded): ?><section class="sc-card sc-unavailable" id="calendar-availability" role="status"><h2>Schedule unavailable</h2><p>Published schedules cannot be loaded. The dates below do not indicate free time or confirmed availability.</p>
<?php if(!$workflowReady): ?><p>Support requests are also temporarily unavailable while setup is checked.</p><?php endif; ?>
<?php if(!$config&&$isSupportOperator): $setupMessages=['MISSING_TABLE'=>'A required calendar table is missing.','INVALID_ENGINE'=>'A calendar table requires InnoDB.','MISSING_COLUMNS'=>'Required calendar columns are missing.','INVALID_INDEX'=>'A required unique calendar index is missing or incompatible.','MISSING_CONFIG'=>'The calendar owner has not been configured.','INVALID_OWNER'=>'The configured owner must be an existing active support operator.','MISSING_LABEL'=>'The public calendar owner label is missing.','QUERY_FAILED'=>'Setup could not be verified; check database connectivity and metadata access.']; ?><p><strong>Setup check: <?php echo ss_h($setupReason); ?></strong> — <?php echo ss_h($setupMessages[$setupReason]??'Setup could not be verified.'); ?></p><p class="sc-muted">Verify the V2.805 prerequisites and owner configuration with the system administrator. Do not guess an account ID or re-import SQL blindly.</p><?php endif; ?></section><?php endif; ?>''')
edit('support_calendar.php', '<section class="sc-card sc-calendar" aria-label=', '<section class="sc-card sc-calendar" <?php echo !$calendarLoaded?\'aria-describedby="calendar-availability"\':\'\'; ?> aria-label=')
edit('support_calendar.php', "$cell->format('l, j F Y').', '.count($items).' allocations'", "$cell->format('l, j F Y').($calendarLoaded?', '.count($items).' allocations':', schedule unavailable')")
edit('support_calendar.php', '<?php echo count($items); ?> <span>allocations</span>', "<?php if($calendarLoaded): ?><?php echo count($items); ?> <span>allocations</span><?php else: ?>Unavailable<?php endif; ?>")
edit('support_calendar.php', '''<span class="sc-pill"><?php echo count($dayEntries); ?> allocations</span></div><?php if(!$dayEntries): ?><p class="sc-muted">No published allocation. This does not guarantee availability.</p><?php endif; ?>''', '''<div class="sc-actions"><?php if($calendarLoaded): ?><span class="sc-pill"><?php echo count($dayEntries); ?> allocations</span><?php endif; ?><?php if($workflowReady): ?><a class="sc-btn primary" href="system_support.php?mode=new&amp;preferred_date=<?php echo ss_h($day); ?>">Request schedule for this day</a><?php endif; ?></div></div><?php if(!$calendarLoaded): ?><p class="sc-muted">Schedule unavailable. Availability cannot be confirmed.</p><?php elseif(!$dayEntries): ?><p class="sc-muted">No published allocation. This does not guarantee availability.</p><?php endif; ?><p class="sc-muted">Requested dates are tentative until the calendar owner confirms and publishes the schedule.</p>''')
edit('support_calendar.php', '<?php endif; ?></main><script src="assets/support_calendar.js?v=2.805"', '</main><script src="assets/support_calendar.js?v=2.805"')

edit('system_support.php', "$types = ss_request_types();", '''$preferredStart='';$preferredEnd='';$preferredNote='';
try{$preferredStart=ss_date(ss_text($_GET['preferred_date']??'',10));}catch(InvalidArgumentException $ignored){}
$preferenceFields=$savedDraft&&$savedDraft['action']==='create_request'?$savedDraft['fields']:null;
if($preferenceFields!==null){$preferredStart=$preferenceFields['preferred_start_date']??'';$preferredEnd=$preferenceFields['preferred_end_date']??'';$preferredNote=$preferenceFields['preferred_date_note']??'';}
$preferencesOpen=$preferredStart!==''||$preferredEnd!==''||$preferredNote!=='';

$types = ss_request_types();''')
edit('system_support.php', '<details class="ss-card"><summary>Preferred support dates', '<details class="ss-card" <?php echo $preferencesOpen?\'open\':\'\'; ?>><summary>Preferred support dates')
edit('system_support.php', "ss_h(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',(string)($_GET['preferred_date']??''))?$_GET['preferred_date']:'')", 'ss_h($preferredStart)')
edit('system_support.php', 'id="preferred-end" name="preferred_end_date">', 'id="preferred-end" name="preferred_end_date" value="<?php echo ss_h($preferredEnd); ?>">')
edit('system_support.php', 'name="preferred_date_note" maxlength="5000"></textarea>', 'name="preferred_date_note" maxlength="5000"><?php echo ss_h($preferredNote); ?></textarea>')
edit('system_support.php', '</body>\n</html>', '<!-- patch-v2.806-support-calendar-fix -->\n</body>\n</html>')

edit('sidebar.php', '.ordesk-admin-mode-bar{box-sizing:border-box;', '.ordesk-admin-mode-bar{font-family:Inter,ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;box-sizing:border-box;')
edit('sidebar.php', '.ordesk-admin-mode-bar form{margin:0}', '.ordesk-admin-mode-bar form{margin:0}.ordesk-admin-mode-bar button{font-family:inherit}')
edit('sidebar.php', '<!-- patch-v2.780 -->', '<!-- patch-v2.806-support-calendar-fix -->\n<!-- patch-v2.780 -->')
p=root/'assets/support_calendar.css'
data=p.read_bytes();s='''\n/* patch-v2.806-support-calendar-fix: keep dates visible without implying availability. */
.sc-unavailable{border-color:#e5c792;background:#fffaf0}.sc-unavailable p:last-child{margin-bottom:0}.sc-calendar[aria-describedby] .sc-day-count{color:#627690}.sc #day-list{scroll-margin-top:78px}
@media(min-width:761px){.sc{margin-left:260px}html.ordesk-sidebar-collapsed .sc{margin-left:84px}html.ordesk-admin-mode-active .sc{padding-top:78px}}
@media(max-width:760px){.sc{margin-left:0}html.ordesk-admin-mode-active .sc{padding-top:18px}.sc #day-list .sc-actions{width:100%}.sc #day-list .sc-btn{width:100%}}
'''
p.write_bytes(data+s.replace('\n','\r\n').encode())
print('Applied targeted V2.806 changes to five runtime files; original CRLF preserved.')
