<?php
/*
PATCH V2 361: System Admin + MIS shared Support Team workspace, assignment, and operator actions.
PATCH V2 341: System Support shared service.
- System-wide support requests and feedback for all authenticated users
- Backend ownership enforcement, admin workflow controls, secure attachments
- Conversation/history, feedback conversion, ratings, notification events
*/

require_once __DIR__ . '/access.php';
require_once __DIR__ . '/upload.php';

if (!function_exists('ss_h')) {
    function ss_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('ss_table_exists')) {
    function ss_table_exists($conn, $table) {
        if (!$conn || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) return false;
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $res = @mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('ss_column_exists')) {
    function ss_column_exists($conn, $table, $column) {
        if (!$conn || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table) || !preg_match('/^[A-Za-z0-9_]+$/', (string)$column)) return false;
        $safeColumn = mysqli_real_escape_string($conn, (string)$column);
        $res = @mysqli_query($conn, "SHOW COLUMNS FROM `" . $table . "` LIKE '$safeColumn'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('ss_ensure_schema')) {
function ss_ensure_schema($conn) {
    try {
        $required = [
            'system_support_sequences'=>['sequence_date','last_number'],
            'system_support_requests'=>['id','submission_token','assigned_to_user_id','workflow_version','preferred_start_date','preferred_end_date','preferred_date_note'],
            'system_support_messages'=>['id','is_internal','submission_token'],
            'system_feedback'=>['id','submission_token','converted_request_id'],
            'system_support_attachments'=>['id','message_id','stored_path'],
            'system_support_history'=>['id','submission_token','payload_hash'],
            'support_ratings'=>['id','rating_mode'], 'system_support_notification_events'=>['id','event_type']
        ];
        foreach ($required as $table=>$columns) {
            $rows=ss_rows($conn, 'SHOW TABLE STATUS WHERE Name=?', [$table]);
            if (!$rows || strtoupper($rows[0]['Engine'])!=='INNODB') return false;
            $present=array_column(ss_rows($conn,"SHOW COLUMNS FROM `$table`"),'Field');
            if (array_diff($columns,$present)) return false;
        }
        $index=ss_rows($conn,"SHOW INDEX FROM system_support_history WHERE Key_name='uq_ss_history_submission'");
        return count($index)===1 && !$index[0]['Non_unique'] && $index[0]['Column_name']==='submission_token';
    } catch (Throwable $e) { error_log('Support readiness: '.$e->getMessage()); return false; }
}
}

if (!function_exists('ss_request_types')) {
    function ss_request_types() {
        return [
            'SYSTEM_PROBLEM' => 'System Problem',
            'NEW_FEATURE' => 'New Feature',
            'UI_LAYOUT' => 'UI / Layout Improvement',
            'ACCESS_PERMISSION' => 'Access / Permission',
            'REPORT_DATA' => 'Report / Data Request',
            'DATA_CORRECTION' => 'Data Correction',
            'OTHER' => 'Other',
        ];
    }
}

if (!function_exists('ss_statuses')) {
    function ss_statuses() {
        return [
            'NEEDS_REVIEW' => 'Needs Review',
            'PLANNED' => 'Planned',
            'IN_PROGRESS' => 'In Progress',
            'WAITING_FOR_USER' => 'Waiting for User',
            'RESOLVED' => 'Resolved',
            'CLOSED' => 'Closed',
            'REJECTED' => 'Rejected',
            'DEFERRED' => 'Deferred',
        ];
    }
}

if (!function_exists('ss_impacts')) {
    function ss_impacts() {
        return [
            'MINOR' => 'Minor',
            'NORMAL' => 'Normal',
            'BLOCKING' => 'Blocking my work',
        ];
    }
}

if (!function_exists('ss_priorities')) {
    function ss_priorities() {
        return [
            'LOW' => 'Low',
            'NORMAL' => 'Normal',
            'HIGH' => 'High',
            'URGENT' => 'Urgent',
        ];
    }
}

if (!function_exists('ss_feedback_categories')) {
    function ss_feedback_categories() {
        return [
            'SUGGESTION' => 'Suggestion',
            'UI_UX' => 'UI / UX',
            'WORKFLOW' => 'Workflow Improvement',
            'FEATURE_IDEA' => 'Feature Idea',
            'PERFORMANCE' => 'Performance',
            'GENERAL' => 'General Feedback',
        ];
    }
}

if (!function_exists('ss_module_options')) {
    function ss_module_options() {
        return [
            'Home',
            'Audit Dashboard',
            'Charges Monitoring',
            'Audit Monitoring',
            'Stock Requests',
            'Pouch Delivery',
            'Inventory',
            'Reimbursements',
            'Job Ticketing',
            'Billing Ticketing',
            'Sales Payment Approval',
            'HR Ticketing',
            'HR Inventory',
            'Admin Office Supplies',
            'Marketing Materials',
            'Display Asset',
            'Reports',
            'Notifications',
            'Profile Settings',
            'System Support',
            'Goldsmith Accomplishments',
            'Dorm',
            'Accounting Payments',
            'Cash Advances',
            'Secure Storage',
            'LGT Approval',
            'LOG Approval',
            'Admin Tickets',
            'MIS Ticketing',
            'User Control',
            'Other',
        ];
    }
}

if (!function_exists('ss_module_map')) {
    function ss_module_map() {
        return [
            'dashboard.php' => 'Home',
            'audit_dashboard.php' => 'Audit Dashboard',
            'charges_monitoring.php' => 'Charges Monitoring',
            'audit.php' => 'Audit Monitoring',
            'audit_adjustments.php' => 'Audit Monitoring',
            'stock_requests.php' => 'Stock Requests',
            'pouch_delivery.php' => 'Pouch Delivery',
            'inventory.php' => 'Inventory',
            'stock_reimbursements.php' => 'Reimbursements',
            'jobs_ticketing.php' => 'Job Ticketing',
            'billing_ticketing.php' => 'Billing Ticketing',
            'card_ticketing.php' => 'Sales Payment Approval',
            'hr_ticketing.php' => 'HR Ticketing',
            'hr_inventory_request.php' => 'HR Inventory',
            'admin_supplies.php' => 'Admin Office Supplies',
            'creatives.php' => 'Marketing Materials',
            'display_assets.php' => 'Display Asset',
            'reports.php' => 'Reports',
            'notifications.php' => 'Notifications',
            'profile.php' => 'Profile Settings',
            'system_support.php' => 'System Support',
        ];
    }
}

if (!function_exists('ss_detect_current_module')) {
    function ss_detect_current_module($explicitModule = '') {
        $explicitModule = trim((string)$explicitModule);
        if ($explicitModule !== '' && in_array($explicitModule, ss_module_options(), true)) return $explicitModule;

        $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($ref !== '') {
            $path = parse_url($ref, PHP_URL_PATH);
            $page = basename((string)$path, '.php') . '.php'; // clean URLs have no extension
            $map = ss_module_map();
            if (isset($map[$page]) && $map[$page] !== 'System Support') return $map[$page];
        }
        return 'Other';
    }
}

if (!function_exists('ss_detect_page_path')) {
    function ss_detect_page_path($explicit = '') {
        $explicit = trim((string)$explicit);
        if ($explicit !== '') return substr($explicit, 0, 255);
        $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($ref === '') return '';
        $path = (string)(parse_url($ref, PHP_URL_PATH) ?? '');
        $query = (string)(parse_url($ref, PHP_URL_QUERY) ?? '');
        $page = basename($path, '.php');
        $value = ($page === '' ? '' : $page . '.php') . ($query !== '' ? '?' . $query : '');
        return substr($value, 0, 255);
    }
}

if (!function_exists('ss_is_admin')) {
    function ss_is_admin() {
        return strtoupper(trim((string)($_SESSION['role'] ?? ''))) === 'ADMIN';
    }
}

if (!function_exists('ss_is_support_operator')) {
    function ss_is_support_operator() {
        return function_exists('ordesk_is_system_support_operator')
            ? ordesk_is_system_support_operator()
            : ss_is_admin();
    }
}

if (!function_exists('ss_user_record_is_support_operator')) {
    function ss_user_record_is_support_operator($user) {
        if (!$user) return false;
        $role = strtoupper(trim((string)($user['role'] ?? '')));
        $department = strtoupper(trim((string)($user['department'] ?? '')));
        return $role === 'ADMIN'
            || (in_array($role, ['STAFF','MANAGER'], true)
                && in_array($department, ['MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS'], true));
    }
}

if (!function_exists('ss_support_operator_label')) {
    function ss_support_operator_label() {
        return ss_is_admin() ? 'System Admin' : 'MIS Support';
    }
}

if (!function_exists('ss_get_user')) {
    function ss_get_user($conn, $userId) {
        $userId = intval($userId);
        if ($userId <= 0) return null;
        $stmt = mysqli_prepare($conn, "SELECT id,full_name,email,role,department,branch,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_label')) {
    function ss_label($map, $key, $fallback = '') {
        return $map[$key] ?? ($fallback !== '' ? $fallback : ucwords(strtolower(str_replace('_', ' ', (string)$key))));
    }
}

if (!function_exists('ss_generate_ticket_no')) {
function ss_generate_ticket_no($conn, $date = null) {
    $date=$date ?: date('Y-m-d');
    ss_exec($conn,'INSERT INTO system_support_sequences(sequence_date,last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE sequence_date=VALUES(sequence_date)',[$date]);
    $row=ss_rows($conn,'SELECT last_number FROM system_support_sequences WHERE sequence_date=? FOR UPDATE',[$date])[0];
    $next=(int)$row['last_number']+1;
    ss_exec($conn,'UPDATE system_support_sequences SET last_number=? WHERE sequence_date=?',[$next,$date]);
    return 'SYS-'.str_replace('-','',$date).'-'.str_pad((string)$next,4,'0',STR_PAD_LEFT);
}
}

if (!function_exists('ss_history')) {
function ss_history($conn,$requestId,$action,$fromStatus='',$toStatus='',$note='',$internal=false,$actorId=null) {
    ss_exec($conn,'INSERT INTO system_support_history(request_id,action_code,actor_user_id,from_status,to_status,note,is_internal) VALUES (?,?,?,?,?,?,?)',[(int)$requestId,$action,(int)($actorId??$_SESSION['user_id']),$fromStatus,$toStatus,$note,(int)$internal]);
    return true;
}
}

if (!function_exists('ss_notify')) {
function ss_notify($conn,$requestId,$targetUserId,$targetAdmin,$eventType,$title,$message,$actionable=false) {
    ss_exec($conn,'INSERT INTO system_support_notification_events(request_id,target_user_id,target_admin,event_type,title,message,actionable) VALUES (?,?,?,?,?,?,?)',[(int)$requestId,$targetUserId,(int)$targetAdmin,$eventType,$title,$message,(int)$actionable]);
    return true;
}
}

/* V2.810: filing a request for a department, and "Schedule now". Operator-only; the department list is the active users' departments. */
if (!function_exists('ss_has_for_department')) {
function ss_has_for_department($conn) { return ss_column_exists($conn,'system_support_requests','for_department'); }
}
function ss_department_options($conn) {
    return array_map('strval',array_column(ss_rows($conn,"SELECT DISTINCT TRIM(department) department FROM users WHERE status='ACTIVE' AND TRIM(COALESCE(department,''))<>'' ORDER BY department LIMIT 300"),'department'));
}
function ss_department_member_ids($conn,$department,$exceptUserId) {
    return array_map('intval',array_column(ss_rows($conn,"SELECT id FROM users WHERE status='ACTIVE' AND TRIM(department)=? AND id<>? ORDER BY id LIMIT 200",[(string)$department,(int)$exceptUserId]),'id'));
}
/* Validates and normalises the operator-only fields. For everyone else they are blanked, never trusted. */
function ss_prepare_filing($conn,$fields) {
    $schedule=['sched_start','sched_end','sched_title','sched_note','sched_draft','sched_reason'];
    if(!ss_is_support_operator()){foreach(array_merge(['filing_for','for_department','schedule_now'],$schedule)as$k)$fields[$k]='';return $fields;}
    $fields['filing_for']=$fields['filing_for']==='department'?'department':'myself';
    if($fields['filing_for']==='department'){
        if(!ss_has_for_department($conn))throw new InvalidArgumentException('Department filing is not installed yet. Run migrations/system_support_request_department.sql first, then try again.');
        if(!in_array($fields['for_department'],ss_department_options($conn),true))throw new InvalidArgumentException('Choose a department to file this request for.');
    }else $fields['for_department']='';
    if($fields['schedule_now']!=='1'){foreach($schedule as$k)$fields[$k]='';$fields['schedule_now']='';return $fields;}
    if($fields['filing_for']!=='department')throw new InvalidArgumentException('Choose a department to schedule for, or clear Schedule now.');
    $fields['sched_start']=ss_date($fields['sched_start']);$fields['sched_end']=ss_date($fields['sched_end']);
    if($fields['sched_end']<$fields['sched_start'])throw new InvalidArgumentException('The schedule cannot end before it starts.');
    if($fields['sched_title']===''||mb_strlen($fields['sched_title'])>160)throw new InvalidArgumentException('Enter the calendar title the department will see (up to 160 characters).');
    $fields['sched_draft']=$fields['sched_draft']==='1'?'1':'';
    return $fields;
}
/* Runs inside the create transaction: one confirmed calendar item linked to the new ticket, or nothing at all. */
function ss_schedule_new_request($conn,$fields,$request) {
    require_once __DIR__.'/support_calendar.php';
    $config=sc_readiness($conn,$why);
    if(!$config)throw new InvalidArgumentException('The Support Calendar is not ready, so nothing was saved. Clear Schedule now or finish the calendar setup.');
    if(!sc_is_owner($config))throw new InvalidArgumentException('Only the calendar owner can schedule now. Clear Schedule now to save the request without a schedule.');
    sc_lock_config($conn,$config);
    $id=(int)$request['id'];$published=$fields['sched_draft']!=='1';
    $v=sc_normalize(['action'=>'save','entry_kind'=>'WORK','public_title'=>$fields['sched_title'],'department'=>$fields['for_department'],'start_date'=>$fields['sched_start'],'end_date'=>$fields['sched_end'],'publication_state'=>$published?'PUBLISHED':'DRAFT','standalone_stage'=>'PLANNED','public_note'=>$fields['sched_note'],'reason'=>$fields['sched_reason'],'request_ids'=>[$id],'ticket_versions'=>[$id=>(int)$request['workflow_version']]]);
    sc_save_locked($conn,$v,$config,hash('sha256','sc-from-request|'.$request['submission_token']),hash('sha256',json_encode($v,JSON_THROW_ON_ERROR)));
    if(!$published)return;
    $when=$fields['sched_start']===$fields['sched_end']?$fields['sched_start']:$fields['sched_start'].' to '.$fields['sched_end'];
    $title=mb_substr('Support schedule: '.$fields['for_department'],0,160);$message=mb_substr($fields['sched_title'].' is scheduled for '.$when.'.',0,500);
    foreach(ss_department_member_ids($conn,$fields['for_department'],(int)$_SESSION['user_id'])as$member)ss_notify($conn,$id,$member,false,'DEPARTMENT_SCHEDULED',$title,$message,false);
}

if (!function_exists('ss_log_activity')) {
    function ss_log_activity($conn, $action, $reference, $details) {
        if (!ss_table_exists($conn, 'activity_logs')) return;
        $userId = intval($_SESSION['user_id'] ?? 0);
        $email = (string)($_SESSION['email'] ?? '');
        $role = (string)($_SESSION['role'] ?? '');
        $branch = (string)($_SESSION['branch'] ?? '');
        $module = 'SYSTEM_SUPPORT';
        $stmt = mysqli_prepare($conn, "INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)");
        if (!$stmt) return;
        mysqli_stmt_bind_param($stmt, 'isssssss', $userId, $email, $role, $branch, $module, $action, $reference, $details);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('ss_flash')) {
    function ss_flash($type, $message) {
        $_SESSION['system_support_flash_' . $type] = (string)$message;
    }
}

if (!function_exists('ss_get_flash')) {
    function ss_get_flash($type) {
        $key = 'system_support_flash_' . $type;
        $message = (string)($_SESSION[$key] ?? '');
        unset($_SESSION[$key]);
        return $message;
    }
}

/* PATCH V2 358: Keep multiple one-time System Support form tokens valid per session.
   This prevents a newer page load/tab/prefetch from invalidating a form that the user is already filling out. */
if (!function_exists('ss_form_token_bucket')) {
    function ss_form_token_bucket($scope) {
        $scope = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$scope);
        return 'system_support_tokens_' . $scope;
    }
}

if (!function_exists('ss_prune_form_tokens')) {
    function ss_prune_form_tokens($scope) {
        $key = ss_form_token_bucket($scope);
        $now = time();
        $maxAge = 43200; // 12 hours: long enough for a user to finish a support form safely.
        $maxTokens = 12; // Allows multiple tabs/page reloads without unbounded session growth.
        $tokens = $_SESSION[$key] ?? [];
        if (!is_array($tokens)) $tokens = [];

        foreach ($tokens as $value => $createdAt) {
            if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/', $value) || intval($createdAt) <= 0 || ($now - intval($createdAt)) > $maxAge) {
                unset($tokens[$value]);
            }
        }
        if (count($tokens) > $maxTokens) {
            asort($tokens, SORT_NUMERIC);
            $tokens = array_slice($tokens, -$maxTokens, null, true);
        }
        $_SESSION[$key] = $tokens;
        return $tokens;
    }
}

if (!function_exists('ss_new_form_token')) {
    function ss_new_form_token($scope) {
        $token = bin2hex(random_bytes(32));
        $key = ss_form_token_bucket($scope);
        $tokens = ss_prune_form_tokens($scope);
        $tokens[$token] = time();
        if (count($tokens) > 12) {
            asort($tokens, SORT_NUMERIC);
            $tokens = array_slice($tokens, -12, null, true);
        }
        $_SESSION[$key] = $tokens;

        // Keep the legacy single-token value during rollout so mixed patch versions remain compatible.
        $_SESSION['system_support_token_' . $scope] = $token;
        return $token;
    }
}

if (!function_exists('ss_form_token_valid')) {
    function ss_form_token_valid($scope, $token, $consume = true) {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return false;

        $key = ss_form_token_bucket($scope);
        $tokens = ss_prune_form_tokens($scope);
        $valid = array_key_exists($token, $tokens);

        // Backward-compatible fallback for a form rendered before PATCH V2 358 was deployed.
        if (!$valid) {
            $legacyKey = 'system_support_token_' . $scope;
            $expected = (string)($_SESSION[$legacyKey] ?? '');
            $valid = $expected !== '' && hash_equals($expected, $token);
        }

        if ($valid && $consume) {
            unset($tokens[$token]);
            $_SESSION[$key] = $tokens;
            $legacyKey = 'system_support_token_' . $scope;
            if (isset($_SESSION[$legacyKey]) && is_string($_SESSION[$legacyKey]) && hash_equals($_SESSION[$legacyKey], $token)) {
                unset($_SESSION[$legacyKey]);
            }
        }
        return $valid;
    }
}

if (!function_exists('ss_get_request')) {
    function ss_get_request($conn, $requestId) {
        $requestId = intval($requestId);
        if ($requestId <= 0) return null;
        $sql = "SELECT r.*,u.full_name requester_name,u.email requester_email,u.role requester_role,u.department requester_department,u.branch requester_branch,
                       au.full_name assigned_name,au.email assigned_email,au.role assigned_role,au.department assigned_department,
                       abu.full_name assigned_by_name
                FROM system_support_requests r
                LEFT JOIN users u ON u.id=r.requester_user_id
                LEFT JOIN users au ON au.id=r.assigned_to_user_id
                LEFT JOIN users abu ON abu.id=r.assigned_by_user_id
                WHERE r.id=? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_can_view_request')) {
    function ss_can_view_request($request) {
        if (!$request) return false;
        if (ss_is_support_operator()) return true;
        return intval($request['requester_user_id'] ?? 0) === intval($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('ss_require_request_access')) {
    function ss_require_request_access($request) {
        if (!ss_can_view_request($request)) {
            http_response_code(403);
            include __DIR__ . '/../403.php';
            exit;
        }
    }
}

if (!function_exists('ss_get_messages')) {
    function ss_get_messages($conn, $requestId, $includeInternal = false) {
        $requestId = intval($requestId);
        $where = $includeInternal ? '' : ' AND m.is_internal=0';
        $sql = "SELECT m.*,u.full_name sender_name,u.role sender_role,u.department sender_department FROM system_support_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.request_id=?$where ORDER BY m.created_at ASC,m.id ASC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_get_history')) {
    function ss_get_history($conn, $requestId, $includeInternal = false) {
        $requestId = intval($requestId);
        $where = $includeInternal ? '' : ' AND h.is_internal=0';
        $sql = "SELECT h.*,u.full_name actor_name FROM system_support_history h LEFT JOIN users u ON u.id=h.actor_user_id WHERE h.request_id=?$where ORDER BY h.created_at DESC,h.id DESC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_get_attachments')) {
    function ss_get_attachments($conn, $requestId = 0, $messageId = 0, $feedbackId = 0) {
        $where = [];
        $types = '';
        $params = [];
        if ($requestId > 0) { $where[] = 'request_id=?'; $types .= 'i'; $params[] = intval($requestId); }
        if ($messageId > 0) { $where[] = 'message_id=?'; $types .= 'i'; $params[] = intval($messageId); }
        if ($feedbackId > 0) { $where[] = 'feedback_id=?'; $types .= 'i'; $params[] = intval($feedbackId); }
        if (!$where) return [];
        $stmt = mysqli_prepare($conn, "SELECT * FROM system_support_attachments WHERE " . implode(' AND ', $where) . " ORDER BY created_at ASC,id ASC");
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

if (!function_exists('ss_uploaded_files')) {
    function ss_uploaded_files($field) {
        $files = $_FILES[$field] ?? null;
        if (!$files || !isset($files['name'])) return [];
        if (!is_array($files['name'])) return [$files];
        $out = [];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $out[] = [
                'name' => $files['name'][$i] ?? '',
                'type' => $files['type'][$i] ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$i] ?? 0,
            ];
        }
        return $out;
    }
}

if (!function_exists('ss_prevalidate_attachments')) {
    function ss_prevalidate_attachments($field, $maxFiles = 5) {
        $files = ss_uploaded_files($field);
        $usable = array_values(array_filter($files, function ($f) {
            return intval($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && trim((string)($f['name'] ?? '')) !== '';
        }));
        if (count($usable) > $maxFiles) throw new Exception('Please attach no more than ' . intval($maxFiles) . ' files.');
        foreach ($usable as $file) {
            ordesk_validate_uploaded_file(
                (string)($file['tmp_name'] ?? ''),
                (string)($file['name'] ?? ''),
                intval($file['size'] ?? 0),
                intval($file['error'] ?? UPLOAD_ERR_NO_FILE),
                'Support attachment'
            );
        }
        return true;
    }
}

if (!function_exists('ss_store_attachments')) {
    function ss_store_attachments($conn,$field,$requestId=null,$messageId=null,$feedbackId=null,$maxFiles=5) {
        throw new RuntimeException('Use the transactional support submission command.');
    }
}

if (!function_exists('ss_status_action_label')) {
    function ss_status_action_label($status) {
        $labels = ss_statuses();
        return $labels[$status] ?? ucwords(strtolower(str_replace('_', ' ', (string)$status)));
    }
}

if (!function_exists('ss_status_notification')) {
    function ss_status_notification($conn, $request, $newStatus) {
        $ticket = (string)($request['ticket_no'] ?? 'System Support request');
        $uid = intval($request['requester_user_id'] ?? 0);
        $label = ss_status_action_label($newStatus);
        $actionable = in_array($newStatus, ['WAITING_FOR_USER', 'RESOLVED'], true);
        $title = 'System Support';
        $message = $ticket . ' is now ' . $label . '.';
        if ($newStatus === 'WAITING_FOR_USER') $message = $ticket . ' needs more information from you.';
        if ($newStatus === 'RESOLVED') $message = $ticket . ' was marked resolved. Please confirm whether the issue is fixed.';
        ss_notify($conn, intval($request['id']), $uid, false, 'STATUS_' . $newStatus, $title, $message, $actionable);
    }
}

if (!function_exists('ss_validate_request_fields')) {
    function ss_validate_request_fields($input) {
        $types = ss_request_types();
        $impacts = ss_impacts();
        $type = strtoupper(trim((string)($input['request_type'] ?? '')));
        $subject = trim((string)($input['subject'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $module = trim((string)($input['module_area'] ?? 'Other'));
        $impact = strtoupper(trim((string)($input['impact'] ?? 'NORMAL')));
        if (!isset($types[$type])) throw new Exception('Please choose what you need help with.');
        if ($subject === '' || mb_strlen($subject) < 4) throw new Exception('Please enter a short subject.');
        if (mb_strlen($subject) > 180) throw new Exception('Subject is too long.');
        if ($description === '' || mb_strlen($description) < 5) throw new Exception('Please briefly describe what you need.');
        if (!in_array($module, ss_module_options(), true)) $module = 'Other';
        if (!isset($impacts[$impact])) $impact = 'NORMAL';
        return [
            'request_type' => $type,
            'subject' => $subject,
            'description' => $description,
            'module_area' => $module,
            'impact' => $impact,
            'page_path' => substr(trim((string)($input['page_path'] ?? '')), 0, 255),
            'extra_when_happened' => substr(trim((string)($input['extra_when_happened'] ?? '')), 0, 160),
            'extra_permission_needed' => trim((string)($input['extra_permission_needed'] ?? '')),
            'extra_report_data_needed' => trim((string)($input['extra_report_data_needed'] ?? '')),
        ];
    }
}

if (!function_exists('ss_create_request')) {
function ss_create_request($conn,$fields,$submissionToken,$requesterUserId=null,$convertedFeedbackId=null,$createdAt=null) {
    if ($requesterUserId!==null || $convertedFeedbackId!==null || $createdAt!==null) throw new RuntimeException('Use the reviewed conversion command.');
    return ss_command($conn,'create_request',array_merge($fields,['submission_token'=>$submissionToken]));
}
}

if (!function_exists('ss_add_message')) {
function ss_add_message($conn,$request,$messageText,$submissionToken,$internal=false) {
    return ss_command($conn,'reply',array_merge($_POST,['request_id'=>$request['id'],'message_text'=>$messageText,'submission_token'=>$submissionToken,'internal'=>(int)$internal]));
}
}

if (!function_exists('ss_update_status')) {
function ss_update_status($conn,$request,$newStatus,$note='') {
    return ss_command($conn,'admin_status',array_merge($_POST,['request_id'=>$request['id'],'status'=>$newStatus,'status_note'=>$note]));
}
}

if (!function_exists('ss_update_admin_fields')) {
function ss_update_admin_fields($conn,$request,$priority,$internalNote) {
    return ss_command($conn,'admin_fields',array_merge($_POST,['request_id'=>$request['id'],'internal_priority'=>$priority,'internal_note'=>$internalNote]));
}
}

if (!function_exists('ss_user_resolution_action')) {
function ss_user_resolution_action($conn,$request,$confirmed) {
    return ss_command($conn,'resolution',array_merge($_POST,['request_id'=>$request['id'],'resolution_action'=>$confirmed?'confirm':'reopen']));
}
}

if (!function_exists('ss_save_rating')) {
function ss_save_rating($conn,$request,$resolvedYes,$rating,$feedback) {
    return ss_command($conn,'support_rating',array_merge($_POST,['request_id'=>$request['id'],'rating'=>$rating,'additional_feedback'=>$feedback]));
}
}

if (!function_exists('ss_mark_admin_viewed')) {
function ss_mark_admin_viewed($conn,$request) {
    if (!ss_is_support_operator() || !empty($request['first_viewed_at'])) return;
    ss_transaction($conn,function()use($conn,$request){
        $n=ss_exec($conn,'UPDATE system_support_requests SET first_viewed_at=NOW(),updated_at=updated_at WHERE id=? AND first_viewed_at IS NULL',[(int)$request['id']]);
        if ($n) ss_history($conn,$request['id'],'SUPPORT_VIEWED',$request['status'],$request['status'],'Support viewed the request.');
        return true;
    });
}
}

if (!function_exists('ss_support_operator_users')) {
    function ss_support_operator_users($conn) {
        $rows = [];
        $sql = "SELECT id,full_name,email,role,department,branch FROM users
                WHERE status='ACTIVE' AND (UPPER(TRIM(role))='ADMIN' OR (UPPER(TRIM(role)) IN ('STAFF','MANAGER') AND UPPER(TRIM(department)) IN ('MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS')))
                ORDER BY CASE WHEN UPPER(TRIM(role))='ADMIN' THEN 0 ELSE 1 END,full_name,email";
        $res = mysqli_query($conn, $sql);
        while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        return $rows;
    }
}

if (!function_exists('ss_assign_request')) {
function ss_assign_request($conn,$request,$assigneeId) {
    return ss_command($conn,'support_assign',array_merge($_POST,['request_id'=>$request['id'],'assigned_to_user_id'=>$assigneeId]));
}
}

if (!function_exists('ss_count')) {
    function ss_count($conn, $sql, $types = '', ...$params) {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return 0;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return intval($row['total'] ?? 0);
    }
}

if (!function_exists('ss_create_feedback')) {
function ss_create_feedback($conn,$rating,$category,$moduleArea,$pagePath,$feedbackText,$submissionToken) {
    return ss_command($conn,'submit_feedback',['rating'=>$rating,'category'=>$category,'module_area'=>$moduleArea,'page_path'=>$pagePath,'feedback_text'=>$feedbackText,'submission_token'=>$submissionToken]);
}
}

if (!function_exists('ss_get_feedback')) {
    function ss_get_feedback($conn, $feedbackId) {
        $feedbackId = intval($feedbackId);
        $stmt = mysqli_prepare($conn, "SELECT f.*,u.full_name,u.email,u.role,u.department,u.branch FROM system_feedback f LEFT JOIN users u ON u.id=f.user_id WHERE f.id=? LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $feedbackId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('ss_convert_feedback')) {
function ss_convert_feedback($conn,$feedback) {
    return ss_command($conn,'convert_feedback',array_merge($_POST,['feedback_id'=>$feedback['id']]));
}
}

if (!function_exists('ss_datetime')) {
    function ss_datetime($value) {
        $ts = strtotime((string)$value);
        return $ts ? date('M j, Y · g:i A', $ts) : '-';
    }
}

if (!function_exists('ss_status_class')) {
    function ss_status_class($status) {
        $status = strtoupper((string)$status);
        if (in_array($status, ['RESOLVED','CLOSED'], true)) return 'success';
        if (in_array($status, ['REJECTED'], true)) return 'danger';
        if (in_array($status, ['WAITING_FOR_USER','DEFERRED'], true)) return 'warning';
        if (in_array($status, ['IN_PROGRESS','PLANNED'], true)) return 'info';
        return 'neutral';
    }
}

if (!function_exists('ss_history_label')) {
    function ss_history_label($row) {
        $action = strtoupper((string)($row['action_code'] ?? ''));
        $map = [
            'REQUEST_SUBMITTED' => 'Request Submitted',
            'ADMIN_VIEWED' => 'System Admin Viewed',
            'SUPPORT_VIEWED' => 'Support Team Viewed',
            'STATUS_CHANGED' => 'Status Changed',
            'REPLY_ADDED' => 'Reply Added',
            'ADMIN_REPLIED' => 'System Admin Replied',
            'SUPPORT_REPLIED' => 'Support Team Replied',
            'USER_REPLIED' => 'Requester Replied',
            'REQUEST_CLOSED' => 'Closed',
            'INTERNAL_NOTE_ADDED' => 'Internal Note Added',
            'ADMIN_DETAILS_UPDATED' => 'Admin Details Updated',
            'SUPPORT_DETAILS_UPDATED' => 'Support Details Updated',
            'SUPPORT_DETAILS_UPDATED' => 'Support Details Updated',
            'SUPPORT_ASSIGNED' => 'Assigned to Support Staff',
            'SUPPORT_UNASSIGNED' => 'Returned to Support Queue',
            'USER_CONFIRMED' => 'User Confirmed',
            'USER_REOPENED' => 'Still Having an Issue',
            'SUPPORT_RATED' => 'Support Rated',
            'CONVERTED_FROM_FEEDBACK' => 'Converted from Feedback',
        ];
        if ($action === 'STATUS_CHANGED' && !empty($row['to_status'])) return 'Status Changed to ' . ss_status_action_label($row['to_status']);
        return $map[$action] ?? ucwords(strtolower(str_replace('_', ' ', $action)));
    }
}

function ss_exec($conn,$sql,$params=[]) {
    $stmt=mysqli_prepare($conn,$sql);
    if (!$stmt) throw new RuntimeException('Support storage operation failed.');
    try {
        if ($params) { $types=''; foreach($params as $v) $types.=is_int($v)?'i':'s'; mysqli_stmt_bind_param($stmt,$types,...$params); }
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Support storage operation failed.');
        $n=mysqli_stmt_affected_rows($stmt);
    } finally { mysqli_stmt_close($stmt); }
    return $n;
}
function ss_rows($conn,$sql,$params=[]) {
    $stmt=mysqli_prepare($conn,$sql);
    if (!$stmt) throw new RuntimeException('Support data is unavailable.');
    try {
        if ($params) { $types='';foreach($params as $v)$types.=is_int($v)?'i':'s';mysqli_stmt_bind_param($stmt,$types,...$params); }
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Support data is unavailable.');
        $res=mysqli_stmt_get_result($stmt); if (!$res) throw new RuntimeException('Support data is unavailable.');
        return mysqli_fetch_all($res,MYSQLI_ASSOC);
    } finally { mysqli_stmt_close($stmt); }
}
function ss_transaction($conn,$write) {
    for($attempt=0;;$attempt++) {
        mysqli_begin_transaction($conn); $committing=false;
        try { $result=$write(); $committing=true; if (!mysqli_commit($conn)) throw new RuntimeException('Commit response unavailable.'); return $result; }
        catch(Throwable $e) {
            try { mysqli_rollback($conn); } catch(Throwable $ignored) {}
            if ($committing) throw new RuntimeException('Save outcome uncertain. Retry the same form to check its saved receipt.');
            if ($attempt<2 && in_array((int)$e->getCode(),[1205,1213],true)) continue;
            throw $e;
        }
    }
}
/* patch-v2.807: navigation is separate from the durable request payload. */
function ss_calendar_stages() {
    return ['Under Review','Planned','In Progress','Waiting for Requester','Deferred','For Checking','Completed support workflow','Completed','Rejected / removed from accepted work'];
}
function ss_calendar_context($input) {
    if (!is_array($input)) return [];
    $out=[];
    try {
        foreach (['date','day','view','display','department','stage'] as $key) {
            if (!isset($input[$key])) continue;
            $value=ss_text($input[$key],$key==='department'?120:80);
            if ($key==='date'||$key==='day') $value=ss_date($value);
            if ($key==='view'&&!in_array($value,['month','week'],true)) return [];
            if ($key==='display'&&!in_array($value,['calendar','gantt'],true)) return [];
            if ($key==='stage'&&$value!==''&&!in_array($value,ss_calendar_stages(),true)) return [];
            $out[$key]=$value;
        }
    } catch (InvalidArgumentException $e) { return []; }
    return $out;
}
function ss_calendar_return($context) {
    $query=http_build_query(ss_calendar_context($context));
    return 'support_calendar.php'.($query?'?'.$query:'').'#day-list';
}
function ss_calendar_request_url($day,$context,$endDay=null) {
    $query=['mode'=>'new','preferred_date'=>ss_date($day)];
    if($endDay!==null&&$endDay!==$day)$query['preferred_end_date']=ss_date($endDay);
    return 'system_support.php?'.http_build_query($query+['calendar'=>ss_calendar_context($context)]);
}
function ss_calendar_preferences($query,$draft) {
    if ($draft&&($draft['action']??'')==='create_request') {
        $f=$draft['fields'];
        return [$f['preferred_start_date']??'',$f['preferred_end_date']??'',$f['preferred_date_note']??'',''];
    }
    if (!array_key_exists('preferred_date',$query)) return ['','','',''];
    try {
        $date=ss_date(ss_text($query['preferred_date'],10));
        // V2.808: a calendar range selection hands over its end date too.
        $end=array_key_exists('preferred_end_date',$query)?ss_date(ss_text($query['preferred_end_date'],10)):$date;
        ss_preferences(['preferred_start_date'=>$date,'preferred_end_date'=>$end]);
        return [$date,$end,'',''];
    } catch (InvalidArgumentException $e) { return ['','','','Choose valid preferred dates today or later. Your request can also be submitted without preferred dates.']; }
}

/* V2.808: one tone for every ticket status, work stage and publication state (color is never the only signal: the label is always shown). */
function ss_tone($value) {
    $key=strtoupper(str_replace(' ','_',trim((string)$value)));
    if (str_starts_with($key,'COMPLETED')||in_array($key,['FOR_CHECKING','LIVE_ACCEPTED'],true)) return 'success';
    if (str_starts_with($key,'REJECTED')||$key==='CANCELLED') return 'danger';
    if (in_array($key,['WAITING_FOR_REQUESTER','REOPENED'],true)) return 'warning';
    if ($key==='PUBLISHED') return 'info';
    return ss_status_class($key);
}
/* V2.808: ticket progress steps; Waiting/Deferred/Rejected show as a labelled branch instead of a fake "done". */
function ss_steps($status) {
    $status=strtoupper((string)$status);
    $at=['NEEDS_REVIEW'=>1,'PLANNED'=>2,'IN_PROGRESS'=>2,'WAITING_FOR_USER'=>2,'DEFERRED'=>2,'RESOLVED'=>3,'CLOSED'=>5,'REJECTED'=>1][$status]??0;
    $branch=['WAITING_FOR_USER'=>'Waiting for you','DEFERRED'=>'Deferred','REJECTED'=>'Rejected'][$status]??'';
    $steps=[];
    foreach(['Submitted','Under Review','In Progress','Resolved','Closed'] as $i=>$label){
        $state=$i<$at?'done':($i===$at?($branch!==''?'branch':'current'):'');
        $steps[]=[$i===$at&&$branch!==''?$branch:$label,$state];
    }
    return $steps;
}
function ss_chip($value,$label=null) {
    $text=trim((string)($label??$value));
    return '<span class="sc-pill ss-chip tone-'.ss_tone($value).'">'.ss_h($text!==''?$text:'Unknown').'</span>';
}

function ss_date($value) {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$value,new DateTimeZone('Asia/Manila'));
    if (!$date || $date->format('Y-m-d')!==$value) throw new InvalidArgumentException('Please enter a valid date.');
    return $value;
}
function ss_preferences($input) {
    $start=trim((string)($input['preferred_start_date']??'')); $end=trim((string)($input['preferred_end_date']??''));
    $note=ss_text($input['preferred_date_note']??'',5000);
    if ($start==='') { if($end!=='')throw new InvalidArgumentException('Choose a preferred start date.');return [null,null,$note?:null]; }
    ss_date($start); $end=$end?:$start;ss_date($end);
    if ($end<$start || $start<(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d')) throw new InvalidArgumentException('Preferred dates must be today or later, with end on or after start.');
    return [$start,$end,$note?:null];
}
function ss_text($value,$max=5000) {
    if (!is_scalar($value) && $value!==null) throw new InvalidArgumentException('Invalid form value.');
    $v=trim((string)$value);if(mb_strlen($v)>$max)throw new InvalidArgumentException('Text exceeds '.$max.' characters.');return $v;
}
function ss_command_fields($action,$input) {
    $keys=[
        'create_request'=>['request_type','subject','description','module_area','impact','page_path','extra_when_happened','extra_permission_needed','extra_report_data_needed','preferred_start_date','preferred_end_date','preferred_date_note','filing_for','for_department','schedule_now','sched_start','sched_end','sched_title','sched_note','sched_draft','sched_reason'],
        'reply'=>['request_id','message_text','internal'], 'support_update'=>['request_id','status','status_note','internal_priority','internal_note','assigned_to_user_id'],
        'admin_status'=>['request_id','status','status_note'], 'admin_fields'=>['request_id','internal_priority','internal_note'], 'support_assign'=>['request_id','assigned_to_user_id'],
        'resolution'=>['request_id','resolution_action','reason'], 'reopen_request'=>['request_id','reason'],
        'support_rating'=>['request_id','rating','additional_feedback'],
        'submit_feedback'=>['rating','category','module_area','page_path','feedback_text'],
        'convert_feedback'=>['feedback_id','request_type','subject','description','module_area','impact']
    ];
    if(!isset($keys[$action]))throw new InvalidArgumentException('Unknown support action.');
    $out=[];foreach($keys[$action] as $key)$out[$key]=ss_text($input[$key]??'',in_array($key,['description','feedback_text'],true)?20000:5000);
    return $out;
}
function ss_stage_files($scope,$token) {
    $files=ss_uploaded_files('attachments');$usable=array_values(array_filter($files,fn($f)=>(int)$f['error']!==UPLOAD_ERR_NO_FILE));
    $root=defined('SS_FIXTURE_STORAGE')?SS_FIXTURE_STORAGE:dirname(__DIR__).'/storage/system_support';
    $relative='storage/system_support/'.hash('sha256',$scope.'|'.(int)$_SESSION['user_id'].'|'.$token);
    $dir=$root.'/'.basename($relative);
    $manifest=$dir.'/manifest.json';
    if (!$usable) {
        $stored=is_file($manifest)?json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR):[];
        foreach($stored as$f){$file=$dir.'/'.basename($f['path']);if(!is_file($file)||!hash_equals($f['sha256'],hash_file('sha256',$file)))throw new InvalidArgumentException('A staged attachment is missing. Reselect the same files and retry.');}
        return $stored;
    }
    if(count($usable)>5)throw new InvalidArgumentException('Please attach no more than 5 files.');
    $metas=[];foreach($usable as $file){$m=ordesk_validate_uploaded_file($file['tmp_name'],$file['name'],(int)$file['size'],(int)$file['error'],'Support attachment');if($m)$metas[]=[$file,$m];}
    if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir))throw new RuntimeException('Support file storage unavailable.');
    $deny="Options -Indexes\nRequire all denied\n";
    if(file_put_contents($root.'/.htaccess',$deny,LOCK_EX)===false||file_get_contents($root.'/.htaccess')!==$deny)throw new RuntimeException('Cannot protect support storage.');
    $out=[];
    foreach($metas as $i=>[$file,$meta]){
        $digest=hash_file('sha256',$file['tmp_name']);$name=$i.'_'.$digest.'.'.$meta['extension'];$dest=$dir.'/'.$name;
        if(!is_file($dest)&&!move_uploaded_file($file['tmp_name'],$dest))throw new RuntimeException('Unable to stage attachment. Reselect files and retry.');
        if(hash_file('sha256',$dest)!==$digest)throw new RuntimeException('Staged attachment mismatch.');
        $out[]=['path'=>$relative.'/'.$name,'name'=>$meta['original_name'],'mime'=>$meta['mime'],'size'=>(int)$meta['size'],'sha256'=>$digest];
    }
    if(is_file($manifest)&&json_decode(file_get_contents($manifest),true)!==$out)throw new InvalidArgumentException('This submission already has different files. Use a fresh form.');
    if(file_put_contents($manifest,json_encode($out,JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Cannot save attachment recovery receipt.');
    // shortcut: an interrupted save can leave private token files, recover via the same token or explicit operator review.
    return $out;
}
function ss_insert_files($conn,$files,$rid=null,$mid=null,$fid=null) {
    foreach($files as $f)ss_exec($conn,'INSERT INTO system_support_attachments(request_id,message_id,feedback_id,uploaded_by,original_name,stored_path,mime_type,file_size) VALUES (?,?,?,?,?,?,?,?)',[$rid,$mid,$fid,(int)$_SESSION['user_id'],$f['name'],$f['path'],$f['mime'],$f['size']]);
}
function ss_pending_count($conn) {
    try { if(!ss_table_exists($conn,'system_support_requests'))return null;
        return (int)ss_rows($conn,ss_is_support_operator()?"SELECT COUNT(*) n FROM system_support_requests WHERE status IN ('NEEDS_REVIEW','PLANNED','IN_PROGRESS','DEFERRED')":"SELECT COUNT(*) n FROM system_support_requests WHERE requester_user_id=? AND status IN ('WAITING_FOR_USER','RESOLVED')",ss_is_support_operator()?[]:[(int)$_SESSION['user_id']])[0]['n'];
    }catch(Throwable $e){return null;}
}
function ss_transition_allowed($old,$new) {
    $map=['NEEDS_REVIEW'=>['PLANNED','IN_PROGRESS','WAITING_FOR_USER','DEFERRED','REJECTED'],'PLANNED'=>['IN_PROGRESS','WAITING_FOR_USER','DEFERRED','REJECTED'],'IN_PROGRESS'=>['WAITING_FOR_USER','RESOLVED','DEFERRED'],'WAITING_FOR_USER'=>['IN_PROGRESS','DEFERRED','REJECTED'],'DEFERRED'=>['NEEDS_REVIEW','PLANNED','IN_PROGRESS','REJECTED'],'RESOLVED'=>['IN_PROGRESS','CLOSED'],'CLOSED'=>['IN_PROGRESS'],'REJECTED'=>['NEEDS_REVIEW']];
    return $old===$new || in_array($new,$map[$old]??[],true);
}
function ss_create_request_row($conn,$fields,$token,$uid,$fid=null) {
    $v=ss_validate_request_fields($fields);[$start,$end,$note]=ss_preferences($fields);$ticket=ss_generate_ticket_no($conn);
    $columns=['ticket_no','request_type','subject','description','module_area','page_path','impact','extra_when_happened','extra_permission_needed','extra_report_data_needed','requester_user_id','converted_from_feedback_id','submission_token','preferred_start_date','preferred_end_date','preferred_date_note'];
    $params=[$ticket,$v['request_type'],$v['subject'],$v['description'],$v['module_area'],$v['page_path'],$v['impact'],$v['extra_when_happened'],$v['extra_permission_needed'],$v['extra_report_data_needed'],$uid,$fid,$token,$start,$end,$note];
    ss_exec($conn,'INSERT INTO system_support_requests('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($params),'?')).')',$params);
    $id=(int)mysqli_insert_id($conn);
    /* V2.810: a request an operator files for a department is already reviewed by that operator, so no "needs review" notice. */
    $dept=trim((string)($fields['for_department']??''));
    if($dept!=='')ss_exec($conn,'UPDATE system_support_requests SET for_department=? WHERE id=?',[$dept,$id]);
    else ss_notify($conn,$id,null,true,'REQUEST_CREATED','New support request',$ticket.' needs review.',true);
    return [$id,$ticket,false];
}
function ss_command($conn,$action,$input) {
    $fields=ss_command_fields($action,$input);if($action==='create_request')$fields=ss_prepare_filing($conn,$fields);$uid=(int)($_SESSION['user_id']??0);$token=ss_text($input['submission_token']??'',64);
    if($uid<1||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('This form expired. Preserve your text and refresh.');
    $rid=(int)($fields['request_id']??0);$scope=$action==='create_request'?'new_request':($action==='reply'?'reply_'.$rid:($action==='submit_feedback'?'feedback':($action==='convert_feedback'?'convert_'.(int)$fields['feedback_id']:'command')));
    $known=ss_rows($conn,'SELECT actor_user_id FROM system_support_history WHERE submission_token=?',[$token]);
    if (!ss_form_token_valid($scope,$token,false) && (!$known||(int)$known[0]['actor_user_id']!==$uid)) {
        $feedback=$action==='submit_feedback'?ss_rows($conn,'SELECT user_id FROM system_feedback WHERE submission_token=?',[$token]):[];
        if(!$feedback||(int)$feedback[0]['user_id']!==$uid)throw new InvalidArgumentException('Form expired. Preserve your input and refresh.');
    }
    $files=in_array($action,['create_request','reply','submit_feedback'],true)?ss_stage_files($scope,$token):[];
    $hash=hash('sha256',json_encode([$action,$fields,$files],JSON_THROW_ON_ERROR));
    $saved=false;
    $out=ss_transaction($conn,function()use($conn,$action,$fields,$uid,$token,$rid,$scope,$hash,$files,$input,&$saved){
        $saved=false;
        $prior=ss_rows($conn,'SELECT * FROM system_support_history WHERE submission_token=? FOR UPDATE',[$token]);
        if($prior){$p=$prior[0];if((int)$p['actor_user_id']!==$uid||!hash_equals($p['payload_hash'],$hash))throw new InvalidArgumentException('Submission identity does not match. Use a fresh form.');$r=ss_get_request($conn,$p['request_id']);if(!ss_can_view_request($r))throw new InvalidArgumentException('Request unavailable.');return $action==='create_request'?[(int)$r['id'],$r['ticket_no'],true]:($action==='convert_feedback'?(int)$r['id']:true);}
        if($action!=='submit_feedback'&&!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('This form expired. Refresh after saving your text.');
        if($action==='submit_feedback'){
            $rating=(int)$fields['rating'];if($rating<1||$rating>5||!isset(ss_feedback_categories()[$fields['category']])||mb_strlen($fields['feedback_text'])<2)throw new InvalidArgumentException('Choose a rating/category and enter feedback.');
            $old=ss_rows($conn,'SELECT * FROM system_feedback WHERE submission_token=? FOR UPDATE',[$token]);
            if($old){foreach(['rating','category','module_area','page_path','feedback_text']as$k)if((string)$old[0][$k]!==$fields[$k])throw new InvalidArgumentException('Feedback retry differs from saved input.');if((int)$old[0]['user_id']!==$uid)throw new InvalidArgumentException('Feedback unavailable.');return [(int)$old[0]['id'],true];}
            if(!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('Feedback form expired.');
            ss_exec($conn,'INSERT INTO system_feedback(user_id,rating,category,module_area,page_path,feedback_text,submission_token) VALUES (?,?,?,?,?,?,?)',[$uid,$rating,$fields['category'],$fields['module_area'],$fields['page_path'],$fields['feedback_text'],$token]);$id=(int)mysqli_insert_id($conn);ss_insert_files($conn,$files,null,null,$id);$saved=true;return [$id,false];
        }
        $new=false;$result=true;$note='';$internal=false;
        if($action==='create_request'){$result=ss_create_request_row($conn,$fields,$token,$uid);$r=ss_get_request($conn,$result[0]);ss_insert_files($conn,$files,(int)$r['id']);$new=true;$note='Request created.';if($fields['schedule_now']==='1')ss_schedule_new_request($conn,$fields,$r);}
        elseif($action==='convert_feedback'){
            if(!ss_is_admin())throw new InvalidArgumentException('Only System Admin may convert feedback.');
            $f=ss_rows($conn,'SELECT * FROM system_feedback WHERE id=? FOR UPDATE',[(int)$fields['feedback_id']])[0]??null;if(!$f)throw new InvalidArgumentException('Feedback unavailable.');if($f['converted_request_id'])return (int)$f['converted_request_id'];
            $v=$fields;$v['page_path']=$f['page_path'];$created=ss_create_request_row($conn,$v,hash('sha256','feedback-conversion|'.$f['id']),(int)$f['user_id'],(int)$f['id']);$r=ss_get_request($conn,$created[0]);$result=(int)$r['id'];$new=true;
            ss_exec($conn,'UPDATE system_feedback SET converted_request_id=? WHERE id=?',[$result,(int)$f['id']]);ss_exec($conn,'UPDATE system_support_attachments SET request_id=? WHERE feedback_id=? AND request_id IS NULL',[$result,(int)$f['id']]);ss_notify($conn,$result,(int)$f['user_id'],false,'FEEDBACK_CONVERTED','Feedback follow-up','Your feedback now has a support request.');$note='Converted from feedback #'.$f['id'].'.';
        }else{
            $r=ss_rows($conn,'SELECT * FROM system_support_requests WHERE id=? FOR UPDATE',[$rid])[0]??null;
            if(!ss_can_view_request($r))throw new InvalidArgumentException('Request unavailable.');
            if(!isset($input['expected_version'])||!ctype_digit((string)$input['expected_version'])||(int)$input['expected_version']!==(int)$r['workflow_version'])throw new InvalidArgumentException('This request changed. Reload and review; your input is preserved.');
        }
        $id=(int)$r['id'];$old=$r['status'];$next=$old;
        if($action==='reply'){
            if(in_array($old,['CLOSED','REJECTED'],true))throw new InvalidArgumentException('This ticket is read-only. Use explicit Reopen when available.');
            $text=ss_text($fields['message_text']);if($text==='')throw new InvalidArgumentException('Enter a reply.');$internal=$fields['internal']==='1';if($internal&&!ss_is_support_operator())throw new InvalidArgumentException('Internal notes require Support access.');
            ss_exec($conn,'INSERT INTO system_support_messages(request_id,sender_user_id,message_text,is_internal,submission_token) VALUES (?,?,?,?,?)',[$id,$uid,$text,(int)$internal,$token]);$mid=(int)mysqli_insert_id($conn);ss_insert_files($conn,$files,$id,$mid);
            if(!$internal){if(!ss_is_support_operator()&&$old==='WAITING_FOR_USER')$next='IN_PROGRESS';ss_notify($conn,$id,ss_is_support_operator()?(int)$r['requester_user_id']:null,!ss_is_support_operator(),ss_is_support_operator()?'SUPPORT_REPLY':'USER_REPLY','Support reply','A new reply is available.',true);}$note=$internal?'Internal note added.':'Reply added.';
        }elseif(in_array($action,['support_update','admin_status','admin_fields','support_assign'],true)){
            if(!ss_is_support_operator())throw new InvalidArgumentException('Support operator access required.');
            $next=$fields['status']??$old;if(!ss_transition_allowed($old,$next))throw new InvalidArgumentException('Choose a permitted status transition.');
            $note=$fields['status_note']??'';
            if($next!==$old&&(in_array($old,['CLOSED','REJECTED','RESOLVED'],true)||$next==='CLOSED')&&$note==='')throw new InvalidArgumentException('A reason is required for closing or reopening.');
            $priority=$fields['internal_priority']??$r['internal_priority'];if(!isset(ss_priorities()[$priority]))throw new InvalidArgumentException('Invalid internal priority.');$private=$fields['internal_note']??$r['internal_note'];$assigned=(int)($fields['assigned_to_user_id']??$r['assigned_to_user_id']);
            if($assigned){$user=ss_get_user($conn,$assigned);if(!$user||$user['status']!=='ACTIVE'||!ss_user_record_is_support_operator($user))throw new InvalidArgumentException('Choose an active support operator.');}
            $changed=$next!==$old||$priority!==$r['internal_priority']||(string)$private!==(string)$r['internal_note']||$assigned!==(int)$r['assigned_to_user_id'];
            if(!$changed)return true;
            ss_history($conn,$id,'SUPPORT_DETAILS_UPDATED',$old,$old,json_encode(['prior_priority'=>$r['internal_priority'],'prior_note'=>$r['internal_note'],'prior_assignee'=>$r['assigned_to_user_id']],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,'UPDATE system_support_requests SET internal_priority=?,internal_note=?,assigned_to_user_id=?,assigned_by_user_id=?,assigned_at=? WHERE id=?',[$priority,$private,$assigned?:null,$assigned?$uid:null,$assigned?date('Y-m-d H:i:s'):null,$id]);
            if($assigned!==(int)$r['assigned_to_user_id']&&$assigned)ss_notify($conn,$id,$assigned,false,'SUPPORT_ASSIGNED','Support assignment','A support request was assigned to you.',true);
            if($next!==$old)ss_notify($conn,$id,(int)$r['requester_user_id'],false,'STATUS_CHANGED','Support update','Your support request status has changed.',in_array($next,['RESOLVED','WAITING_FOR_USER'],true));
        }elseif(in_array($action,['resolution','reopen_request'],true)){
            $choice=$action==='reopen_request'?'reopen':$fields['resolution_action'];
            if((int)$r['requester_user_id']!==$uid&& !($action==='reopen_request'&&ss_is_support_operator()))throw new InvalidArgumentException('Only the requester may confirm resolution.');
            if($action==='resolution'&&$old!=='RESOLVED'||$action==='reopen_request'&&$old!=='CLOSED'||!in_array($choice,['confirm','reopen'],true))throw new InvalidArgumentException('Resolution action is not available.');
            $note=$fields['reason'];if($choice==='reopen'&&$note==='')throw new InvalidArgumentException('Enter the reason for reopening.');$next=$choice==='confirm'?'CLOSED':'IN_PROGRESS';ss_notify($conn,$id,null,true,$choice==='confirm'?'USER_CONFIRMED':'USER_REOPENED','Support follow-up','Requester updated the support resolution.',$choice!=='confirm');
        }elseif($action==='support_rating'){
            $rating=(int)$fields['rating'];if((int)$r['requester_user_id']!==$uid||$old!=='CLOSED'||$rating<1||$rating>5)throw new InvalidArgumentException('Rate your closed request from 1 to 5.');
            $prior=ss_rows($conn,'SELECT * FROM support_ratings WHERE request_id=? FOR UPDATE',[$id]);
            if($prior&&(int)$prior[0]['rating']===$rating&&(string)$prior[0]['additional_feedback']===$fields['additional_feedback']&&$prior[0]['rating_mode']==='SATISFACTION')return true;
            if($prior)ss_history($conn,$id,'PRIOR_RATING',$old,$old,json_encode($prior[0],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,"INSERT INTO support_ratings(request_id,user_id,rating,additional_feedback,rating_mode) VALUES (?,?,?,?,'SATISFACTION') ON DUPLICATE KEY UPDATE rating=VALUES(rating),additional_feedback=VALUES(additional_feedback),rating_mode='SATISFACTION'",[$id,$uid,$rating,$fields['additional_feedback']]);$note='Satisfaction rating saved.';
        }
        if(!$new){$resolved=$next==='RESOLVED'?($r['resolved_at']?:date('Y-m-d H:i:s')):($next==='CLOSED'?$r['resolved_at']:null);$closed=$next==='CLOSED'?($r['closed_at']?:date('Y-m-d H:i:s')):null;
            if($old!==$next&&($r['closed_at']||$r['resolved_at']))ss_history($conn,$id,'PRIOR_RESOLUTION',$old,$next,json_encode(['resolved_at'=>$r['resolved_at'],'closed_at'=>$r['closed_at']],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,'UPDATE system_support_requests SET status=?,resolved_at=?,closed_at=?,workflow_version=workflow_version+1,updated_at=NOW() WHERE id=?',[$next,$resolved,$closed,$id]);
        }
        ss_exec($conn,'INSERT INTO system_support_history(request_id,action_code,actor_user_id,from_status,to_status,note,is_internal,submission_token,payload_hash) VALUES (?,?,?,?,?,?,?,?,?)',[$id,strtoupper($action),$uid,$old,$next,$note,(int)$internal,$token,$hash]);
        $saved=true;return $result;
    });
    if($saved){try{ss_log_activity($conn,strtoupper($action),'SUPPORT', 'Support command committed.');}catch(Throwable $e){error_log('Support activity log: '.$e->getMessage());}}
    return $out;
}

/* V2.808: Support Dashboard period model (read-only). One query per panel, grouped by year/month/series; every
   Monthly / Quarterly / Yearly bucket is built in PHP so totals always equal the raw counts. Future periods are
   marked, never counted. A value outside the known series lands in "Other" instead of being dropped. */
function ss_dashboard_panels() {
    return [
        'status'=>['title'=>'Requests by status','sub'=>'Support requests created in each period, split by their current status.','sql'=>"SELECT YEAR(created_at) y,MONTH(created_at) m,status s,COUNT(*) n FROM system_support_requests GROUP BY y,m,s",'series'=>ss_statuses()],
        'type'=>['title'=>'Requests by type','sub'=>'Support requests created in each period, split by request type.','sql'=>"SELECT YEAR(created_at) y,MONTH(created_at) m,request_type s,COUNT(*) n FROM system_support_requests GROUP BY y,m,s",'series'=>ss_request_types()],
        'feedback'=>['title'=>'Feedback ratings','sub'=>'Feedback received in each period, grouped by rating.','sql'=>"SELECT YEAR(created_at) y,MONTH(created_at) m,CASE WHEN rating<=2 THEN 'LOW' WHEN rating=3 THEN 'MID' WHEN rating>=4 THEN 'HIGH' ELSE 'OTHER' END s,COUNT(*) n FROM system_feedback GROUP BY y,m,s",'series'=>['LOW'=>'Low (1-2 stars)','MID'=>'Neutral (3 stars)','HIGH'=>'Good (4-5 stars)']],
    ];
}
function ss_period_model(array $rows, array $series, DateTimeImmutable $today) {
    $known=array_keys($series);$counts=[];$years=[(int)$today->format('Y')];$other=0;
    foreach ($rows as $r) {
        $y=(int)$r['y'];$m=(int)$r['m'];$key=(string)$r['s'];$n=(int)$r['n'];if ($y<1970||$m<1||$m>12) continue;
        if (!in_array($key,$known,true)) {$key='__OTHER';$other+=$n;}
        $counts[$y][$m][$key]=($counts[$y][$m][$key]??0)+$n;$years[]=$y;
    }
    $list=[];foreach ($series as $k=>$label) $list[]=['key'=>(string)$k,'label'=>(string)$label];
    if ($other>0) $list[]=['key'=>'__OTHER','label'=>'Other'];
    $sum=function($y,$from,$to)use($counts,$list){$v=[];foreach ($list as $s)$v[$s['key']]=0;for($m=$from;$m<=$to;$m++)foreach(($counts[$y][$m]??[])as$k=>$n)$v[$k]+=$n;return $v;};
    $thisYear=(int)$today->format('Y');$first=$today->format('Y-m-d');$month=(int)$today->format('n');
    $modes=['monthly'=>[],'quarterly'=>[],'yearly'=>[]];
    for ($m=1;$m<=12;$m++) $modes['monthly'][]=['id'=>sprintf('%d-%02d',$thisYear,$m),'label'=>date('F',mktime(0,0,0,$m,1,2000)),'future'=>$m>$month,'values'=>$m>$month?$sum($thisYear,0,-1):$sum($thisYear,$m,$m)];
    for ($q=1;$q<=4;$q++) {$start=($q-1)*3+1;$modes['quarterly'][]=['id'=>$thisYear.'-Q'.$q,'label'=>'Q'.$q,'future'=>$start>$month,'values'=>$start>$month?$sum($thisYear,0,-1):$sum($thisYear,$start,min(12,$q*3))];}
    for ($y=min($years);$y<=$thisYear;$y++) $modes['yearly'][]=['id'=>(string)$y,'label'=>(string)$y,'future'=>false,'values'=>$sum($y,1,12)];
    return ['series'=>$list,'modes'=>$modes,'year'=>$thisYear,'asOf'=>$first];
}
function ss_dashboard_models($conn) {
    $today=new DateTimeImmutable('today',new DateTimeZone('Asia/Manila'));$out=[];
    foreach (ss_dashboard_panels() as $id=>$panel) {
        try {$model=ss_period_model(ss_rows($conn,$panel['sql']),$panel['series'],$today);$model['available']=true;}
        catch (Throwable $e) {error_log('Support dashboard '.$id.': '.$e->getMessage());$model=['available'=>false,'series'=>[],'modes'=>[]];}
        $out[$id]=$model+['id'=>$id,'title'=>$panel['title'],'sub'=>$panel['sub']];
    }
    return $out;
}
