<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.704: employee-owned field activity, independent of inventory/report statuses. */
require_once __DIR__ . '/audit_calendar.php';
require_once __DIR__ . '/audit_calendar_daily.php';
require_once __DIR__ . '/audit_field_reports.php';

function af_labels() {
    return ['SCHEDULED'=>'Scheduled', 'ON_THE_WAY'=>'On the Way', 'ARRIVED'=>'Arrived at Branch',
        'COUNTING'=>'Ongoing Activity', 'COMPLETED'=>'Activity Completed'];
}

function af_coordinator() {
    return ordesk_is_admin() || adir_can_manage();
}

function af_allowed() {
    return af_coordinator() || (in_array(ordesk_current_department(), adir_departments(), true) && ordesk_raw_role() === 'STAFF');
}

function af_error($message, $code = 422) { throw new RuntimeException($message, $code); }

function af_require_schema($conn) {
    try { aper_require_schema($conn); }
    catch(Throwable $e) { af_error($e->getMessage(),503); }
    $engines = aper_query($conn, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".fcal_t('field_events')."','".fcal_t('inventories')."','".fcal_t('personnel_assignments')."','".adir_t('directory')."','".adir_t('links')."','users') AND ENGINE='InnoDB'");
    if (count($engines)!==6) af_error('Field activity requires the complete InnoDB setup. Contact your administrator.',503);
    $columns = aper_query($conn, "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('field_events')."'");
    $required = ['id','inventory_id','employee_id','employee_name','branch_code','inventory_date','inventory_end_date','from_status','to_status','previous_event_id','request_key','is_correction','reason','actor_user_id','effective_user_id','actor_name','effective_name','created_at'];
    if (array_diff($required, array_column($columns, 'COLUMN_NAME'))) {
        af_error('Field activity setup is unavailable. Ask your administrator to apply the V2.704 field activity migration.', 503);
    }
    $indexes = aper_query($conn, "SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('field_events')."' GROUP BY INDEX_NAME,NON_UNIQUE");
    $found = [];
    foreach ($indexes as $index) $found[$index['INDEX_NAME']] = $index;
    foreach (['PRIMARY'=>'id','uq_af_request'=>'request_key','idx_af_inventory_employee'=>'inventory_id,employee_id,id','idx_af_employee_inventory'=>'employee_id,inventory_id,id'] as $name=>$cols) {
        if (($found[$name]['cols'] ?? '') !== $cols || (in_array($name, ['PRIMARY','uq_af_request'], true) && (int)$found[$name]['NON_UNIQUE'] !== 0)) af_error('Field activity indexes are incomplete. Contact your administrator.', 503);
    }
}

function af_identity($conn, $lock = false) {
    $id = (int)($_SESSION['user_id'] ?? 0);
    $rows = aper_query($conn, 'SELECT d.id,d.full_name,d.employee_code FROM '.adir_t('links').' l JOIN '.adir_t('directory').' d ON d.id=l.employee_id JOIN users u ON u.id=l.user_id WHERE l.user_id=? AND d.status=\'ACTIVE\' AND u.status=\'ACTIVE\' AND BINARY u.employee_code=BINARY d.employee_code' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    return count($rows) === 1 ? $rows[0] : null;
}

function af_latest($conn, $id, $employee) {
    return aper_query($conn, 'SELECT * FROM '.fcal_t('field_events').' WHERE inventory_id=? AND employee_id=? ORDER BY id DESC LIMIT 1', [$id,$employee])[0] ?? null;
}

function af_writable(array $row) {
    $state = strtoupper(trim((string)($row['branch_status'] ?? '')));
    if (!in_array($state, ['ACTIVE','OPEN'], true)) return 'This schedule is cancelled or the branch is no longer active.';
    if (empty($row['inventory_date'])) return 'An inventory date must be set before field activity can start.';
    if (!empty($row['closed_report_date'])) return 'This schedule already has a closed report. Field activity is read-only.';
    if ($row['inventory_date'] > date('Y-m-d')) return 'Field activity can start on the inventory date.';
    return '';
}

function af_schedule($conn, $id, $lock = false) {
    $row = aper_query($conn, 'SELECT * FROM '.fcal_t('inventories').' WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id])[0] ?? null;
    if (!$row) af_error('Schedule not found or access is unavailable.', 404);
    if (!af_coordinator()) {
        $person = af_identity($conn, $lock);
        if (!$person || !aper_query($conn, 'SELECT employee_id FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND employee_id=? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$id,$person['id']])) {
            af_error('Schedule not found or access is unavailable.', 404);
        }
    }
    return $row;
}

function af_summary($conn, array $row, $employee = 0, $branchNames = null, $instructions = null) {
    if ($branchNames === null) $branchNames = acal_calendar_branch_names($conn);
    [$report,$due] = acal_row_status($row, date('Y-m-d'), acal_report_due_days($conn));
    $event = $employee ? af_latest($conn, $row['id'], $employee) : null;
    if($instructions===null)$instructions=$employee?aci_load($conn,'INVENTORY',[$row['id']],$employee):[];
    return ['instruction'=>$instructions[$row['id']][$employee]??null,'inventory_type'=>$row['inventory_type'],'id'=>(int)$row['id'],'branch_code'=>$row['branch_code'],
        'branch_name'=>$branchNames[abc_normalize_branch_code($row['branch_code'])] ?? '',
        'company'=>$row['company'],'date'=>$row['inventory_date'],'end_date'=>$row['inventory_end_date'],
        'report_status'=>acal_status_labels()[$report] ?? $report,'report_due'=>$due,
        'remarks'=>$row['remarks'],'activity'=>$event['to_status'] ?? 'SCHEDULED',
        'version'=>(string)($event['id'] ?? '0'),'updated_at'=>$event['created_at'] ?? null,
        'blocked'=>af_writable($row)];
}

function af_with_daily($conn, array $out, $from, $to) {
    $out['activities'] = [];
    $out['dailyNotice'] = '';
    if (empty($out['person']['id'])) return $out;
    try {
        if (acd_ready($conn)) $out['activities'] = acd_own_rows($conn, (int) $out['person']['id'], $from, $to);
        else $out['dailyNotice'] = acd_notice();
    } catch (Throwable $e) {
        error_log('ORDESK own daily activities load failed.');
        $out['dailyNotice'] = 'Daily activities could not be loaded. Retry or contact your '.fcal_profile()['label'].' Coordinator.';
    }
    return $out;
}

function af_list($conn, array $query) {
    $person = af_identity($conn);
    $out = ['person'=>$person,'mapping_required'=>!$person,'groups'=>[],'coordinator'=>af_coordinator(),'activities'=>[],'dailyNotice'=>''];
    if (!$person) return $out;
    $today = date('Y-m-d');
    $groups = ['today'=>"i.inventory_date<=? AND COALESCE(i.inventory_end_date,i.inventory_date)>=?",
        'upcoming'=>"(i.inventory_date>? OR i.inventory_date IS NULL)",
        'previous'=>"COALESCE(i.inventory_end_date,i.inventory_date)<?"];
    $branchNames = acal_calendar_branch_names($conn);
    foreach ($groups as $group=>$where) {
        if (!empty($query['group']) && $query['group'] !== $group) continue;
        $page = max(1, min(100000, (int)($query['page'] ?? 1)));
        $params = [$person['id'],$today];
        if ($group === 'today') $params[] = $today;
        $base = ' FROM '.fcal_t('inventories').' i WHERE EXISTS(SELECT 1 FROM '.fcal_t('personnel_assignments').' a WHERE a.inventory_id=i.id AND a.employee_id=?) AND (' . $where . ')';
        $total = (int)aper_query($conn, 'SELECT COUNT(*) n' . $base, $params)[0]['n'];
        $order = $group === 'previous' ? 'DESC' : 'ASC';
        $rows = aper_query($conn, 'SELECT i.*' . $base . ' ORDER BY i.inventory_date ' . $order . ',i.id ' . $order . ' LIMIT 20 OFFSET ' . (($page-1)*20), $params);
        $instructions=aci_load($conn,'INVENTORY',array_column($rows,'id'),$person['id']);
        $out['groups'][$group] = ['total'=>$total,'page'=>$page,'more'=>$page*20<$total,'rows'=>array_map(fn($r)=>af_summary($conn,$r,$person['id'],$branchNames,$instructions), $rows)];
    }
    $monthStart = date('Y-m-01');
    return af_with_daily($conn, $out, $monthStart, (new DateTimeImmutable($monthStart))->modify('first day of next month')->format('Y-m-d'));
}

function af_month($conn, $year, $month) {
    if ($year < 1900 || $year > 2100 || $month < 1 || $month > 12) af_error('Invalid calendar month.');
    $person = af_identity($conn);
    $out = ['person'=>$person, 'mapping_required'=>!$person, 'rows'=>[], 'undated'=>[], 'activities'=>[], 'dailyNotice'=>''];
    if (!$person) return $out;
    $start = sprintf('%04d-%02d-01', $year, $month);
    $end = (new DateTimeImmutable($start))->modify('first day of next month')->format('Y-m-d');
    $rows = aper_query($conn, 'SELECT i.* FROM '.fcal_t('inventories').' i WHERE i.inventory_date<? AND COALESCE(i.inventory_end_date,i.inventory_date)>=? AND EXISTS(SELECT 1 FROM '.fcal_t('personnel_assignments').' a WHERE a.inventory_id=i.id AND a.employee_id=?) ORDER BY i.inventory_date,i.id', [$end,$start,$person['id']]);
    $names = acal_calendar_branch_names($conn);
    $instructions=aci_load($conn,'INVENTORY',array_column($rows,'id'),$person['id']);
    $out['rows'] = array_map(fn($row)=>af_summary($conn,$row,$person['id'],$names,$instructions), $rows);
    $undated = aper_query($conn, 'SELECT i.* FROM '.fcal_t('inventories').' i WHERE i.inventory_date IS NULL AND EXISTS(SELECT 1 FROM '.fcal_t('personnel_assignments').' a WHERE a.inventory_id=i.id AND a.employee_id=?) ORDER BY i.id', [$person['id']]);
    $instructions=aci_load($conn,'INVENTORY',array_column($undated,'id'),$person['id']);
    $out['undated'] = array_map(fn($row)=>af_summary($conn,$row,$person['id'],$names,$instructions), $undated);
    return af_with_daily($conn, $out, $start, $end);
}

function af_picture_ready($conn) {
    $tables = aper_query($conn, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('field_event_pictures')."' AND ENGINE='InnoDB'");
    if (!$tables) af_error('Field picture setup is unavailable. Ask an administrator to apply the V2.743 migration.', 503);
    $extra = aper_query($conn, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('field_event_picture_extra')."' AND ENGINE='InnoDB'");
    if (!$extra) af_error('Apply the V2.745 field picture migration before continuing.', 503);
}

function af_event_picture($conn, $eventId) {
    af_picture_ready($conn);
    $slot = filter_var($_GET['slot'] ?? '1', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>5]]);
    if (!$slot) af_error('Invalid picture.', 404);
    $record = $slot === 1
        ? (aper_query($conn, 'SELECT e.inventory_id,e.employee_id,p.picture_mime,p.picture_data FROM '.fcal_t('field_event_pictures').' p JOIN '.fcal_t('field_events').' e ON e.id=p.event_id WHERE p.event_id=?', [$eventId])[0] ?? null)
        : (aper_query($conn, 'SELECT e.inventory_id,e.employee_id,p.picture_mime,p.picture_data FROM '.fcal_t('field_event_picture_extra').' p JOIN '.fcal_t('field_events').' e ON e.id=p.event_id WHERE p.event_id=? AND p.slot=?', [$eventId,$slot])[0] ?? null);
    if (!$record) af_error('Picture not found.',404);
    af_schedule($conn,(int)$record['inventory_id']);
    if (!af_coordinator() && (int)(af_identity($conn)['id'] ?? 0) !== (int)$record['employee_id']) af_error('Picture not found.',404);
    header('Content-Type: '.$record['picture_mime']);
    header('Content-Disposition: inline');
    header('X-Content-Type-Options: nosniff');
    echo $record['picture_data'];
}

function af_history($conn, $id, $employee, $before = 0) {
    af_schedule($conn, $id);
    if (!af_coordinator() && (int)(af_identity($conn)['id'] ?? 0) !== $employee) af_error('Activity history is unavailable.', 403);
    $sql = 'SELECT e.id,e.from_status,e.to_status,e.is_correction,e.reason,e.actor_name,e.effective_name,e.actor_user_id,e.effective_user_id,e.created_at,e.branch_code,e.inventory_date,e.inventory_end_date,(p.event_id IS NOT NULL) has_picture FROM '.fcal_t('field_events').' e LEFT JOIN '.fcal_t('field_event_pictures').' p ON p.event_id=e.id WHERE e.inventory_id=? AND e.employee_id=?';
    $params = [$id,$employee];
    if ($before > 0) { $sql .= ' AND e.id<?'; $params[] = $before; }
    af_picture_ready($conn);
    $events = aper_query($conn, $sql . ' ORDER BY e.id DESC LIMIT 30', $params);
    foreach ($events as &$event) {
        $event['attachment_url'] = $event['has_picture'] ? ''.fcal_profile()['api_route'].'?action=event_picture&id='.(int)$event['id'] : null;
        $event['picture_urls'] = $event['attachment_url'] ? [$event['attachment_url']] : [];
        foreach (aper_query($conn,'SELECT slot FROM '.fcal_t('field_event_picture_extra').' WHERE event_id=? ORDER BY slot',[$event['id']]) as $extra) $event['picture_urls'][] = ''.fcal_profile()['api_route'].'?action=event_picture&id='.(int)$event['id'].'&slot='.(int)$extra['slot'];
    }
    unset($event);
    return $events;
}

function af_detail($conn, $id) {
    $row = af_schedule($conn, $id);
    $person = af_identity($conn);
    $assignments = aper_query($conn, 'SELECT a.employee_id,a.kind,a.name_snapshot,d.full_name,d.status employment,l.user_id FROM '.fcal_t('personnel_assignments').' a LEFT JOIN '.adir_t('directory').' d ON d.id=a.employee_id LEFT JOIN '.adir_t('links').' l ON l.employee_id=a.employee_id WHERE a.inventory_id=? ORDER BY a.employee_id,a.kind', [$id]);
    $members = [];
    foreach ($assignments as $assignment) {
        $eid = (int)$assignment['employee_id'];
        if (!isset($members[$eid])) $members[$eid] = ['employee_id'=>$eid,'full_name'=>trim((string)$assignment['full_name']) ?: $assignment['name_snapshot'], 'kinds'=>'','employment'=>$assignment['employment'],'user_id'=>$assignment['user_id']];
        $members[$eid]['kinds'] .= ($members[$eid]['kinds'] === '' ? '' : ',') . $assignment['kind'];
    }
    $team = array_values($members);
    usort($team,fn($a,$b)=>strcasecmp($a['full_name'],$b['full_name']));
    $instructions=aci_load($conn,'INVENTORY',[$id],af_coordinator()?null:(int)($person['id']??0));
    foreach ($team as &$member) {
        $member['instruction']=$instructions[$id][$member['employee_id']]??null;
        $event = af_latest($conn,$id,$member['employee_id']);
        $member['activity'] = $event['to_status'] ?? 'SCHEDULED';
        $member['version'] = (string)($event['id'] ?? '0');
        $member['updated_at'] = $event['created_at'] ?? null;
        $member['mine'] = (int)($person['id'] ?? 0) === (int)$member['employee_id'];
        $member['can_update'] = $member['mine'] && ordesk_can_manage_module(fcal_profile()['module']) && af_writable($row) === '';
        $member['can_correct'] = af_coordinator() && ordesk_can_manage_module(fcal_profile()['module']) && af_writable($row) === '' && $member['employment'] === 'ACTIVE';
        $member['history'] = ($member['mine'] || af_coordinator()) ? af_history($conn,$id,(int)$member['employee_id']) : [];
        if (!af_coordinator()) unset($member['user_id'],$member['employment']);
    }
    unset($member);
    return ['schedule'=>af_summary($conn,$row,(int)($person['id'] ?? 0)),'team'=>$team,
        'legacy_physical'=>$row['physical_by'],'legacy_reporting'=>$row['reporting_by'],
        'coordinator'=>af_coordinator(),'labels'=>af_labels()] + af_report_data($conn,$id,$row,$person);
}

function af_diagnostics($conn) {
    if (!af_coordinator()) af_error('Coordinator access required.', 403);
    return aper_query($conn, "SELECT u.id,u.full_name,CASE WHEN l.user_id IS NULL THEN 'Missing Directory account link' ELSE 'Employee Code mismatch' END issue FROM users u LEFT JOIN ".adir_t('links')." l ON l.user_id=u.id LEFT JOIN ".adir_t('directory')." d ON d.id=l.employee_id WHERE u.department='AUDIT' AND u.status='ACTIVE' AND (l.user_id IS NULL OR d.id IS NULL OR u.employee_code IS NULL OR BINARY u.employee_code<>BINARY d.employee_code) ORDER BY u.full_name LIMIT 100");
}

function af_update($conn, array $post, array $files) {
    if (!ordesk_can_manage_module(fcal_profile()['module'])) af_error('Your account has view-only access.', 403);
    foreach (['id','employee_id','status','request_key','version','correction','reason'] as $field) {
        if (isset($post[$field]) && !is_string($post[$field]) && !is_int($post[$field])) af_error('Invalid activity input. Reload the assignment.');
    }
    $id = filter_var($post['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $employee = filter_var($post['employee_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $to = (string)($post['status'] ?? '');
    $key = (string)($post['request_key'] ?? '');
    $expected = (string)($post['version'] ?? '');
    $correction = ($post['correction'] ?? '') === '1';
    $reason = trim((string)($post['reason'] ?? ''));
    if (!$id || !$employee || !isset(af_labels()[$to]) || !preg_match('/^[a-f0-9]{64}$/D',$key) || !preg_match('/^\d{1,20}$/D',$expected)) af_error('Invalid activity request. Reload the assignment.');
    if ($correction && (!af_coordinator() || mb_strlen($reason)<5 || mb_strlen($reason)>500)) af_error('Authorized corrections require a reason of 5 to 500 characters.', 403);
    if (!$correction && $reason !== '') af_error('Use the correction form to record a correction reason.');
    af_picture_ready($conn);
    $pictures = [];
    if (!$correction) {
        $input = $files['pictures'] ?? null;
        if (!$input || !isset($input['name']) || !is_array($input['name']) || count($input['name']) < 1 || count($input['name']) > 5) af_error('Select one to five pictures.');
        foreach (array_keys($input['name']) as $i) {
            $file = []; foreach (['name','type','tmp_name','error','size'] as $field) $file[$field] = $input[$field][$i] ?? null;
            $pictures[] = af_read_picture($file, true);
        }
    }
    return aper_tx($conn, function() use($conn,$id,$employee,$to,$key,$expected,$correction,$reason,$pictures) {
        // Schedule locking serializes transitions and cooperates with the existing schedule editor.
        $row = af_schedule($conn,$id,true);
        $person = af_identity($conn,true);
        if (!$correction && (int)($person['id'] ?? 0) !== $employee) af_error('You can update only your own assigned activity.',403);
        $member = aper_query($conn, "SELECT d.full_name FROM ".fcal_t('personnel_assignments')." a JOIN ".adir_t('directory')." d ON d.id=a.employee_id WHERE a.inventory_id=? AND a.employee_id=? AND d.status='ACTIVE' LIMIT 1 FOR UPDATE", [$id,$employee])[0] ?? null;
        if (!$member) af_error('This employee is no longer actively assigned.',409);
        if ($blocked = af_writable($row)) af_error($blocked,409);
        $effective = (int)$_SESSION['user_id'];
        $actor = (int)(ordesk_admin_actor_id() ?: $effective);
        $users = aper_query($conn, "SELECT id,full_name FROM users WHERE id IN (?,?) AND status='ACTIVE' FOR UPDATE", [$actor,$effective]);
        $names = array_column($users,'full_name','id');
        if (!isset($names[$actor],$names[$effective])) af_error('Account access has ended.',403);
        $replay = aper_query($conn,'SELECT * FROM '.fcal_t('field_events').' WHERE request_key=?',[$key])[0] ?? null;
        if ($replay) {
            if ((int)$replay['inventory_id']!==$id || (int)$replay['employee_id']!==$employee || (int)$replay['actor_user_id']!==$actor || (int)$replay['effective_user_id']!==$effective || $replay['to_status']!==$to || (bool)$replay['is_correction']!==$correction || $replay['reason']!==$reason || (string)$replay['previous_event_id']!==$expected) af_error('Request key already used. Reload the assignment.',409);
            if (!$correction) {
                $saved = aper_query($conn,'SELECT picture_data,picture_mime FROM '.fcal_t('field_event_pictures').' WHERE event_id=?',[$replay['id']]);
                $saved = array_merge($saved, aper_query($conn,'SELECT picture_data,picture_mime FROM '.fcal_t('field_event_picture_extra').' WHERE event_id=? ORDER BY slot',[$replay['id']]));
                if (count($saved) !== count($pictures)) af_error('Request pictures differ from the original. Reload the assignment.',409);
                foreach ($pictures as $i => $pic) if ($saved[$i]['picture_mime'] !== $pic[1] || !hash_equals(hash('sha256',$saved[$i]['picture_data']),hash('sha256',$pic[0]))) af_error('Request pictures differ from the original. Reload the assignment.',409);
            }
            return ['saved'=>true,'duplicate'=>true];
        }
        $last = af_latest($conn,$id,$employee);
        if ((string)($last['id'] ?? '0')!==$expected) af_error('Activity changed since you opened it. Reload before updating.',409);
        $from = $last['to_status'] ?? 'SCHEDULED';
        $keys = array_keys(af_labels());
        if ($from === $to || (!$correction && ($keys[array_search($from,$keys,true)+1] ?? null)!==$to)) af_error('Invalid transition. Follow the next activity step.',409);
        aper_query($conn,'INSERT INTO '.fcal_t('field_events').'(inventory_id,employee_id,employee_name,branch_code,inventory_date,inventory_end_date,from_status,to_status,previous_event_id,request_key,is_correction,reason,actor_user_id,effective_user_id,actor_name,effective_name) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id,$employee,$member['full_name'],$row['branch_code'],$row['inventory_date'],$row['inventory_end_date'],$from,$to,$expected,$key,(int)$correction,$reason,$actor,$effective,$names[$actor],$names[$effective]]);
        if (!$correction) {
            $eventId = mysqli_insert_id($conn);
            aper_query($conn,'INSERT INTO '.fcal_t('field_event_pictures').'(event_id,picture_mime,picture_data) VALUES(?,?,?)',[$eventId,$pictures[0][1],$pictures[0][0]]);
            foreach (array_slice($pictures,1) as $i => $pic) aper_query($conn,'INSERT INTO '.fcal_t('field_event_picture_extra').'(event_id,slot,picture_mime,picture_data) VALUES(?,?,?,?)',[$eventId,$i+2,$pic[1],$pic[0]]);
        }
        return ['saved'=>true,'duplicate'=>false];
    });
}
