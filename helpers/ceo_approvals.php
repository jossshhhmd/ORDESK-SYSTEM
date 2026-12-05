<?php
/* V2.970 CEO Approvals. All permission rules live here (page, file endpoint, sidebar badge and check.php share them).
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (detail goes to error_log).
   Reuses Accounting helpers (no copies): ap_rows, ap_exec, ap_tx, ap_unlink, ap_store_files, ap_form_token*.

   API ($a = ca_actor(); $row = ca_get() row incl. 'involved'):
   ca_ready($conn): bool                         all 4 tables exist (page shows "not set up yet" when false)
   ca_statuses(): [CODE => Label]                PENDING, APPROVED, RETURNED, DECLINED, CANCELLED
   ca_priorities(): [CODE => Label]              LOW, NORMAL (default), HIGH, URGENT
   ca_actor(): array                             user_id,email,name,role,raw_role,department,group,branch,is_ceo,is_admin,is_admin_mode,can_request
   ca_group_of($dept): string                    group key from ordesk_department_groups(), unknown = 'OTHER'
   ca_get($conn,$id): ?array                     ceo_approvals row + 'involved' => [involved rows ordered by sort_no]
   ca_logs($conn,$id): array                     log rows, oldest first
   ca_can_view($row,$a,$involvedDepts=null): bool  CEO/admin all; own section; involved section once APPROVED
   ca_can_decide($a): bool                       raw CEO and NOT Admin acting mode (F1)
   ca_can_act($row,$a): bool                     APPROVED + my section is the Receiving (last) involved row and OPEN + not admin mode
   ca_next_no($conn): string                     'CEO-0007' (never resets); call inside a transaction
   ca_log($conn,$row,$a,$action,$details,$old,$new): void
   ca_request_types(): [CODE => Label]           PO_APPROVAL, CASH_ADVANCE, FLIGHT_TICKET, OTHER; ca_type_label($row), ca_has_type($conn)
   ca_display_no($dbNo): string                  'CEO-0001' -> 'LGT-001' (display only)
   ca_clean_input(array $in, $legacyPriority=null): array  description, request_type(+_other), priority, priority_reason, date_needed, involved => [requesting, receiving]
   ca_create($conn,$a,array $in,$upload): int    new id; $upload = $_FILES['file'] (optional, 1 file, 10 MB)
   ca_decide($conn,$a,$id,$action,$comment): void  $action APPROVE|DECLINE|RETURN; comment required for DECLINE/RETURN
   ca_resubmit($conn,$a,$id,array $in,$upload): void  RETURNED -> PENDING, requester section only; new file replaces old
   ca_cancel($conn,$a,$id): void                 PENDING/RETURNED -> CANCELLED, requester section only
   ca_mark_done($conn,$a,$id,$note): void        my section's involved row OPEN -> DONE
   ca_list($conn,$a,array $f=[]): array          rows (+ 'involved'); $f: status, group, section, priority, from, to (Y-m-d), q
   ca_to_act($conn,$a): array                    APPROVED rows where my section is still OPEN (+ 'involved')
   ca_counts($conn,$a): array                    [PENDING,APPROVED,RETURNED,DECLINED,CANCELLED,TO_ACT => int] in my scope */
require_once __DIR__ . '/accounting_payments.php';
require_once __DIR__ . '/admin_user_control.php';

const CA_STALE = 'This request was already updated. Refresh the page.';

function ca_ready($conn) {
    static $ready = null;
    if ($ready !== null) return $ready;
    foreach (['ceo_approvals', 'ceo_approval_involved', 'ceo_approval_logs', 'ceo_approval_seq'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return $ready = false;
    }
    return $ready = true;
}

/** V2.979: budget_amount column is optional until the migration is imported; without it the budget is simply ignored. */
function ca_has_budget($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM ceo_approvals LIKE 'budget_amount'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.1005: request_type columns are optional until the migration is imported; validation still runs, storing is skipped. */
function ca_has_type($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM ceo_approvals LIKE 'request_type'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.979: tab key under a department group: Stock Control = Ocampos SM (every Stock account is Ocampos for now; users.sc_tag is only an account code SC1-SC4), Retail = branch, else the department. shortcut: add a real location field when SW SM requests start. */
function ca_section_key(array $row) {
    $dept = (string)($row['requester_department'] ?? '');
    if ($dept === 'STOCK MANAGEMENT') return 'OCAMPOS SM';
    $branch = strtoupper(trim((string)($row['requester_branch'] ?? '')));
    if ($dept === 'RETAIL' && $branch !== '') return $branch;
    return $dept;
}

function ca_statuses() {
    return ['PENDING' => 'Pending', 'APPROVED' => 'Approved', 'RETURNED' => 'Returned', 'DECLINED' => 'Declined', 'CANCELLED' => 'Cancelled'];
}

function ca_priorities() {
    return ['LOW' => 'Low', 'NORMAL' => 'Normal', 'HIGH' => 'High', 'URGENT' => 'Urgent'];
}

function ca_request_types() {
    return ['PO_APPROVAL' => 'P.O Approval', 'CASH_ADVANCE' => 'Cash Advance', 'FLIGHT_TICKET' => 'Flight Ticket', 'OTHER' => 'Other'];
}

/** Label for a row: type, "Other: text", or '' for old rows without a type. */
function ca_type_label(array $row) {
    $t = (string)($row['request_type'] ?? '');
    if ($t === '' || !isset(ca_request_types()[$t])) return '';
    $o = trim((string)($row['request_type_other'] ?? ''));
    return $t === 'OTHER' && $o !== '' ? 'Other: ' . $o : ca_request_types()[$t];
}

/** Display only: DB keeps CEO-0001, screens show LGT-001 (3-digit pad, grows past 999). */
function ca_display_no($n) {
    return preg_match('/(\d+)\s*$/', (string)$n, $m) ? 'LGT-' . str_pad((string)(int)$m[1], 3, '0', STR_PAD_LEFT) : (string)$n;
}

function ca_group_of($dept) {
    $dept = strtoupper(trim((string)$dept));
    foreach (ordesk_department_groups() as $g => $list) if (in_array($dept, $list, true)) return $g;
    foreach (ordesk_department_sections() as $g => $list) if (in_array($dept, $list, true)) return $g;
    return 'OTHER';
}

/** Effective session (Admin Access acting mode included). is_admin_mode blocks decisions and Mark Done. */
function ca_actor() {
    $dept = ordesk_current_department();
    $isCeo = ordesk_is_ceo();
    $isAdmin = ordesk_is_admin();
    return [
        'user_id' => intval($_SESSION['user_id'] ?? 0),
        'email' => (string)($_SESSION['email'] ?? ''),
        'name' => (string)($_SESSION['full_name'] ?? ''),
        'role' => ordesk_current_role(),
        'raw_role' => ordesk_raw_role(),
        'department' => $dept,
        'group' => ca_group_of($dept),
        'branch' => strtoupper(trim((string)($_SESSION['branch'] ?? ''))),
        'is_ceo' => $isCeo,
        'is_admin' => $isAdmin,
        'is_admin_mode' => ordesk_admin_mode_active(),
        'can_request' => !$isCeo && !$isAdmin && ordesk_module_access_level('CEO_APPROVALS') === 'MANAGE',
    ];
}

function ca_involved($conn, array $ids) {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $rows = ap_rows($conn, 'SELECT * FROM ceo_approval_involved WHERE approval_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY approval_id, sort_no',
        str_repeat('i', count($ids)), ...$ids);
    $out = [];
    foreach ($rows as $r) $out[(int)$r['approval_id']][] = $r;
    return $out;
}

function ca_attach_involved($conn, array $rows) {
    $map = ca_involved($conn, array_column($rows, 'id'));
    foreach ($rows as &$r) $r['involved'] = $map[(int)$r['id']] ?? [];
    return $rows;
}

function ca_get($conn, $id) {
    $rows = ap_rows($conn, 'SELECT * FROM ceo_approvals WHERE id=? LIMIT 1', 'i', (int)$id);
    return $rows ? ca_attach_involved($conn, $rows)[0] : null;
}

function ca_logs($conn, $id) {
    return ap_rows($conn, 'SELECT * FROM ceo_approval_logs WHERE approval_id=? ORDER BY id', 'i', (int)$id);
}

function ca_can_view($row, array $a, $involvedDepts = null) {
    if (!$row) return false;
    if ($a['is_ceo'] || $a['is_admin']) return true;
    if ($a['department'] === '') return false;
    if ((string)$row['requester_department'] === $a['department']) return true;
    if ($involvedDepts === null) $involvedDepts = array_column($row['involved'] ?? [], 'department');
    return $row['status'] === 'APPROVED' && in_array($a['department'], $involvedDepts, true);
}

/** John 2026-12-03: System Admin (own session or acting as a user) has the full rights of the role it uses, for testing. */
function ca_can_decide(array $a) {
    return $a['raw_role'] === 'CEO' || $a['is_admin'];
}

function ca_can_act($row, array $a) {
    if (!$row || $row['status'] !== 'APPROVED' || $a['department'] === '') return false;
    $i = ca_receiving($row);
    return $i && $i['department'] === $a['department'] && $i['status'] === 'OPEN';
}

/** John 2026-12-03: only the Receiving section (last involved row) acts; the Requesting section just owns the ticket. */
function ca_receiving($row) {
    $inv = $row['involved'] ?? [];
    return $inv ? end($inv) : null;
}

function ca_completed($row) {
    $i = ca_receiving($row);
    return $i && $i['status'] === 'DONE';
}

function ca_is_requester_section($row, array $a) {
    return $row && !$a['is_ceo'] && !$a['is_admin'] && $a['department'] !== '' && (string)$row['requester_department'] === $a['department'];
}

/** Next CEO-NNNN from the single seq row; the UPDATE row lock keeps two creates apart. Call inside ap_tx. */
function ca_next_no($conn) {
    if (ap_exec($conn, 'UPDATE ceo_approval_seq SET last_no=last_no+1 WHERE id=?', 'i', 1) !== 1) throw new RuntimeException('CEO approval number sequence row is missing.');
    $row = ap_rows($conn, 'SELECT last_no FROM ceo_approval_seq WHERE id=1')[0] ?? null;
    if (!$row) throw new RuntimeException('CEO approval number sequence failed.');
    return sprintf('CEO-%04d', (int)$row['last_no']);
}

function ca_log($conn, array $row, array $a, $action, $details, $old, $new) {
    if (!empty($a['is_admin_mode'])) { // trail keeps the acting user as actor and names the real System Admin
        $s = ordesk_admin_actor_snapshot();
        $details = trim($details . ' (by System Admin ' . (string)($s['email'] ?? $s['user_id'] ?? '') . ')');
    }
    ap_exec($conn,
        'INSERT INTO ceo_approval_logs (approval_id,approval_no,action,details,old_status,new_status,actor_id,actor_email,role,department) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$row['id'], $row['approval_no'], $action, $details, $old, $new, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

/** Departments a request can involve: no EXECUTIVE (the CEO), no ADMIN (System Admin cannot act), no MANPOWER PLANNING parent (its sections are listed). Picker + validation share this. */
function ca_picker_groups() {
    $g = ordesk_department_groups();
    unset($g['EXECUTIVE'], $g['ADMIN']);
    $g['MANPOWER PLANNING'] = array_values(array_diff($g['MANPOWER PLANNING'] ?? [], ['MANPOWER PLANNING']));
    return $g;
}

/** ap_tx with a CEO Approvals failure message (ap_tx's generic text mentions payment requests). */
function ca_tx($conn, callable $fn, array $paths = []) {
    try {
        return ap_tx($conn, $fn, $paths);
    } catch (RuntimeException $e) {
        throw new RuntimeException('The LGT approval request could not be saved. Please try again.');
    }
}

/** $legacyPriority = the stored LOW/HIGH of a row being resubmitted: only that value may stay; new requests are NORMAL or URGENT. */
function ca_clean_input(array $in, $legacyPriority = null) {
    $desc = trim((string)($in['description'] ?? ''));
    if ($desc === '' || mb_strlen($desc) > 5000) throw new InvalidArgumentException('Enter the description (up to 5000 characters).');
    $type = strtoupper(trim((string)($in['request_type'] ?? '')));
    if (!isset(ca_request_types()[$type])) throw new InvalidArgumentException('Choose the request type.');
    $typeOther = null;
    if ($type === 'OTHER') {
        $typeOther = trim((string)($in['request_type_other'] ?? ''));
        if (mb_strlen($typeOther) < 3 || mb_strlen($typeOther) > 60) throw new InvalidArgumentException('Specify the request type (3 to 60 characters).');
    }
    $priority = strtoupper(trim((string)($in['priority'] ?? 'NORMAL'))) ?: 'NORMAL';
    if (!in_array($priority, ['NORMAL', 'URGENT'], true) && !($legacyPriority !== null && $priority === $legacyPriority && isset(ca_priorities()[$priority]))) throw new InvalidArgumentException('Choose a valid priority.');
    $date = trim((string)($in['date_needed'] ?? ''));
    $urgent = in_array($priority, ['HIGH', 'URGENT'], true);
    if ($date !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Enter a valid Date Needed.');
        if ($date < date('Y-m-d')) throw new InvalidArgumentException('Date Needed cannot be in the past.');
    } elseif ($urgent) {
        throw new InvalidArgumentException('Urgent requests need a Date Needed.');
    }
    $valid = array_merge(...array_values(ca_picker_groups()));
    $inv1 = strtoupper(trim((string)($in['involved_1'] ?? '')));
    $inv2 = strtoupper(trim((string)($in['involved_2'] ?? '')));
    if (!in_array($inv1, $valid, true)) throw new InvalidArgumentException('Choose the requesting department / section.');
    if ($inv2 === '') throw new InvalidArgumentException('Choose the receiving department / section.');
    if (!in_array($inv2, $valid, true)) throw new InvalidArgumentException('Choose a valid receiving department / section.');
    if ($inv2 === $inv1) throw new InvalidArgumentException('The receiving department must be different from the requesting department.');
    $budget = null;
    if (!empty($in['has_budget'])) {
        $raw = str_replace([',', ' ', '₱'], '', trim((string)($in['budget_amount'] ?? '')));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) || (float)$raw <= 0) throw new InvalidArgumentException('Enter the budget in pesos, for example 25000 or 25000.50.');
        $budget = number_format((float)$raw, 2, '.', '');
    }
    return ['description' => $desc, 'request_type' => $type, 'request_type_other' => $typeOther, 'priority' => $priority, 'priority_reason' => null, 'date_needed' => $date === '' ? null : $date, 'budget_amount' => $budget,
        'involved' => [$inv1, $inv2]];
}

function ca_store_file($upload) {
    $saved = ap_store_files($upload, false, 'SUPPORTING', 1, 'ceo_approvals', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'pptx']);
    return $saved[0] ?? null;
}

function ca_insert_involved($conn, $id, array $depts) {
    foreach ($depts as $i => $d) ap_exec($conn, 'INSERT INTO ceo_approval_involved (approval_id,department,sort_no) VALUES (?,?,?)', 'isi', (int)$id, $d, $i + 1);
}

/** Name, department, group and branch come from the session only; posted values are ignored. */
function ca_create($conn, array $a, array $in, $upload) {
    if (!$a['can_request']) throw new InvalidArgumentException('Your account cannot submit LGT approval requests.');
    if ($a['department'] === '') throw new InvalidArgumentException('Your account has no department. Ask System Admin to set it first.');
    $c = ca_clean_input($in);
    $file = ca_store_file($upload);
    $paths = $file ? [$file['path']] : [];
    return ca_tx($conn, function () use ($conn, $a, $c, $file) {
        return ca_insert_request($conn, $a, $c, $file);
    }, $paths);
}

/** Inserts a cleaned request (+ involved rows + CREATE log); returns the id. NO transaction and no permission check: call inside ca_tx/ap_tx. */
function ca_insert_request($conn, array $a, array $c, $file) {
        $no = ca_next_no($conn);
        $withBudget = ca_has_budget($conn);
        $withType = ca_has_type($conn);
        ap_exec($conn,
            'INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,requester_branch,description,priority,priority_reason,date_needed,file_path,file_name,file_mime,file_size' . ($withBudget ? ',budget_amount' : '') . ($withType ? ',request_type,request_type_other' : '') . ') VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?' . ($withBudget ? ',?' : '') . ($withType ? ',?,?' : '') . ')',
            'sissssssssssssi' . ($withBudget ? 's' : '') . ($withType ? 'ss' : ''), ...array_merge([$no, $a['user_id'], $a['name'], $a['email'], $a['department'], $a['group'], $a['branch'] === '' ? null : $a['branch'],
            $c['description'], $c['priority'], $c['priority_reason'], $c['date_needed'],
            $file['path'] ?? null, $file['original_name'] ?? null, $file['mime'] ?? null, $file ? (int)$file['size'] : null], $withBudget ? [$c['budget_amount']] : [], $withType ? [$c['request_type'], $c['request_type_other']] : []));
        $id = (int)mysqli_insert_id($conn);
        ca_insert_involved($conn, $id, $c['involved']);
        ca_log($conn, ['id' => $id, 'approval_no' => $no], $a, 'CREATE', 'Request submitted (' . ca_request_types()[$c['request_type']] . ', ' . ca_priorities()[$c['priority']] . ')' . ($withBudget && $c['budget_amount'] !== null ? ', budget ' . number_format((float)$c['budget_amount'], 2) : '') . '.', null, 'PENDING');
        return $id;
}

function ca_decide($conn, array $a, $id, $action, $comment) {
    if (!ca_can_decide($a)) throw new InvalidArgumentException('Only LGT can decide on requests.');
    $map = ['APPROVE' => 'APPROVED', 'DECLINE' => 'DECLINED', 'RETURN' => 'RETURNED'];
    $action = strtoupper((string)$action);
    if (!isset($map[$action])) throw new InvalidArgumentException('Choose Approve, Return or Decline.');
    $comment = trim((string)$comment);
    if ($action !== 'APPROVE' && mb_strlen($comment) < 3) throw new InvalidArgumentException('Add a comment so the requester knows why.');
    if (mb_strlen($comment) > 5000) throw new InvalidArgumentException('Comment is too long (max 5000 characters).');
    $row = ca_get($conn, $id);
    if (!$row || $row['status'] !== 'PENDING') throw new InvalidArgumentException(CA_STALE);
    $link = ap_lgt_link($conn, (int)$row['id']);
    if ($link && $action === 'RETURN') throw new InvalidArgumentException('Use Approve or Decline for payment requests.');
    $new = $map[$action];
    ca_tx($conn, function () use ($conn, $a, $row, $new, $comment, $link) {
        if (ap_exec($conn, 'UPDATE ceo_approvals SET status=?, ceo_comment=?, decided_by=?, decided_at=NOW() WHERE id=? AND status=?',
            'ssiis', $new, $comment === '' ? null : $comment, $a['user_id'], (int)$row['id'], 'PENDING') !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, $new, $comment, 'PENDING', $new);
        if ($link) ap_lgt_sync($conn, $row, $new, $comment, $a);
    });
}

/** The real System Admin, even while acting as another user (ca_actor() is the acting user then). */
function ca_real_admin() {
    $role = ordesk_admin_mode_active() ? (string)((ordesk_admin_actor_snapshot()['role'] ?? '')) : ordesk_raw_role();
    return strtoupper(trim($role)) === 'ADMIN';
}

/** System Admin only: permanently deletes requests + involved rows + history + attachment files (hard delete). $reset restarts LGT-001, only when the table ends up empty. */
function ca_bulk_delete($conn, array $ids, $confirm, $reset) {
    if (!ca_real_admin()) throw new InvalidArgumentException('Only the System Admin can delete requests.');
    if ($confirm !== 'DELETE') throw new InvalidArgumentException('Type DELETE to confirm.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) throw new InvalidArgumentException('Select at least one request.');
    if (count($ids) > 500) throw new InvalidArgumentException('Select at most 500 requests at a time.');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $t = str_repeat('i', count($ids));
    $files = []; $nos = []; $left = 1;
    ca_tx($conn, function () use ($conn, $ids, $in, $t, $reset, &$files, &$nos, &$left) {
        $rows = ap_rows($conn, "SELECT id, approval_no, file_path FROM ceo_approvals WHERE id IN ($in)", $t, ...$ids);
        if (!$rows) throw new InvalidArgumentException('Those requests no longer exist.');
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = implode(',', array_fill(0, count($ids), '?')); $t = str_repeat('i', count($ids));
        foreach ($rows as $r) { $nos[] = $r['approval_no']; if (!empty($r['file_path'])) $files[] = $r['file_path']; }
        if (ap_lgt_ready($conn)) { // payment tickets keep working: unlink, and send a ticket waiting on LGT back to Accounting review
            ap_exec($conn, "UPDATE acc_payment_tickets SET status=IF(status='FOR_LGT','IN_REVIEW',status), ceo_approval_id=NULL WHERE ceo_approval_id IN ($in)", $t, ...$ids);
        }
        foreach (['ceo_approval_logs', 'ceo_approval_involved'] as $tbl) ap_exec($conn, "DELETE FROM $tbl WHERE approval_id IN ($in)", $t, ...$ids);
        ap_exec($conn, "DELETE FROM ceo_approvals WHERE id IN ($in)", $t, ...$ids);
        $left = (int)(ap_rows($conn, 'SELECT COUNT(*) n FROM ceo_approvals')[0]['n'] ?? 1);
        if ($reset && $left === 0) ap_exec($conn, 'UPDATE ceo_approval_seq SET last_no=0 WHERE id=?', 'i', 1);
    });
    ap_unlink($files); // after commit, like ca_resubmit
    error_log('LGT bulk delete by user ' . (int)($_SESSION['user_id'] ?? 0) . ' real admin ' . ordesk_admin_actor_id() . ': ' . implode(',', $nos));
    return ['count' => count($nos), 'reset' => $reset && $left === 0];
}

/** Involved rows are all OPEN before approval, so they are replaced with the resubmitted choice. Old file is removed after commit. */
function ca_resubmit($conn, array $a, $id, array $in, $upload) {
    $row = ca_get($conn, $id);
    if (!ca_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can resubmit this request.');
    if ($row['status'] !== 'RETURNED') throw new InvalidArgumentException(CA_STALE);
    $c = ca_clean_input($in, (string)$row['priority']);
    $file = ca_store_file($upload);
    $paths = $file ? [$file['path']] : [];
    ca_tx($conn, function () use ($conn, $a, $row, $c, $file) {
        $set = 'description=?, priority=?, priority_reason=?, date_needed=?';
        $types = 'ssss';
        $vals = [$c['description'], $c['priority'], $c['priority_reason'], $c['date_needed']];
        if (ca_has_budget($conn)) { $set .= ', budget_amount=?'; $types .= 's'; $vals[] = $c['budget_amount']; }
        if (ca_has_type($conn)) { $set .= ', request_type=?, request_type_other=?'; $types .= 'ss'; array_push($vals, $c['request_type'], $c['request_type_other']); }
        if ($file) { $set .= ', file_path=?, file_name=?, file_mime=?, file_size=?'; $types .= 'sssi'; array_push($vals, $file['path'], $file['original_name'], $file['mime'], (int)$file['size']); }
        $ok = ap_exec($conn, 'UPDATE ceo_approvals SET ' . $set . ', status=? WHERE id=? AND status=?', $types . 'sis', ...array_merge($vals, ['PENDING', (int)$row['id'], 'RETURNED']));
        if ($ok !== 1) throw new InvalidArgumentException(CA_STALE);
        ap_exec($conn, "DELETE FROM ceo_approval_involved WHERE approval_id=? AND status='OPEN'", 'i', (int)$row['id']);
        ca_insert_involved($conn, (int)$row['id'], $c['involved']);
        ca_log($conn, $row, $a, 'RESUBMIT', $file ? 'Resubmitted with a new file.' : 'Resubmitted.', 'RETURNED', 'PENDING');
    }, $paths);
    if ($file && !empty($row['file_path'])) ap_unlink([$row['file_path']]);
}

function ca_cancel($conn, array $a, $id) {
    $row = ca_get($conn, $id);
    if (!ca_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can cancel this request.');
    if (ap_lgt_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LGT request belongs to a payment request and cannot be cancelled here.');
    if (!in_array($row['status'], ['PENDING', 'RETURNED'], true)) throw new InvalidArgumentException(CA_STALE);
    ca_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, 'UPDATE ceo_approvals SET status=? WHERE id=? AND status=?', 'sis', 'CANCELLED', (int)$row['id'], $row['status']) !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, 'CANCEL', 'Request cancelled.', $row['status'], 'CANCELLED');
    });
}

/** John 2026-12-04: requester pulls an APPROVED request back for changes while no section has started. It becomes RETURNED so the normal edit + resubmit flow brings it back to LGT. */
function ca_revise($conn, array $a, $id, $reason) {
    $row = ca_get($conn, $id);
    if (!ca_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can request a revision.');
    if (ap_lgt_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LGT request belongs to a payment request and cannot be revised here.');
    if (!ca_can_revise($row)) throw new InvalidArgumentException(CA_STALE);
    $reason = trim((string)$reason);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('Add a short reason so LGT knows what changes.');
    if (mb_strlen($reason) > 500) throw new InvalidArgumentException('Reason is too long (max 500 characters).');
    ca_tx($conn, function () use ($conn, $a, $row, $reason) {
        if (ap_exec($conn, "UPDATE ceo_approvals SET status='RETURNED', ceo_comment=? WHERE id=? AND status='APPROVED' AND NOT EXISTS (SELECT 1 FROM ceo_approval_involved WHERE approval_id=? AND status='DONE')",
            'sii', $reason, (int)$row['id'], (int)$row['id']) !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, 'REVISE', 'Revision requested: ' . $reason, 'APPROVED', 'RETURNED');
    });
}

/** Revision is allowed only while the request is APPROVED and every involved section is still OPEN. */
function ca_can_revise($row) {
    if (!$row || $row['status'] !== 'APPROVED') return false;
    foreach ($row['involved'] ?? [] as $i) if ((string)$i['status'] !== 'OPEN') return false;
    return true;
}

function ca_mark_done($conn, array $a, $id, $note) {
    $row = ca_get($conn, $id);
    if (!ca_can_act($row, $a)) throw new InvalidArgumentException(CA_STALE);
    $note = trim((string)$note);
    if (mb_strlen($note) > 500) throw new InvalidArgumentException('Note is too long (max 500 characters).');
    ca_tx($conn, function () use ($conn, $a, $row, $note) {
        if (ap_exec($conn, "UPDATE ceo_approval_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW() WHERE approval_id=? AND department=? AND status='OPEN'",
            'isis', $a['user_id'], $note === '' ? null : $note, (int)$row['id'], $a['department']) !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, 'DONE', $a['department'] . ' marked done.' . ($note === '' ? '' : ' ' . $note), 'APPROVED', 'APPROVED');
    });
}

function ca_list($conn, array $a, array $f = []) {
    $all = $a['is_ceo'] || $a['is_admin'];
    if (!$all && $a['department'] === '') return [];
    $where = [];
    $types = '';
    $params = [];
    $add = function ($sql, $t, $v) use (&$where, &$types, &$params) { $where[] = $sql; $types .= $t; $params[] = $v; };
    if (!$all) $add('requester_department=?', 's', $a['department']);
    $status = array_key_exists('status', $f) ? strtoupper((string)$f['status']) : ($a['is_ceo'] ? 'PENDING' : '');
    if (isset(ca_statuses()[$status])) $add('status=?', 's', $status);
    if (!empty($f['group'])) $add('requester_group=?', 's', strtoupper((string)$f['group']));
    if (!empty($f['section'])) $add('requester_department=?', 's', strtoupper((string)$f['section']));
    if (!empty($f['priority']) && isset(ca_priorities()[strtoupper((string)$f['priority'])])) $add('priority=?', 's', strtoupper((string)$f['priority']));
    if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f['from'])) $add('created_at>=?', 's', $f['from'] . ' 00:00:00');
    if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f['to'])) $add('created_at<=?', 's', $f['to'] . ' 23:59:59');
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
        // 001, 0001, LGT-001 and CEO-0001 all search the numeric part of the stored CEO-NNNN. shortcut: "1" also hits 0010-0019, tighten if that annoys.
        $noLike = preg_match('/^(?:(?:LGT|CEO)-)?(\d{1,9})$/i', $q, $m) ? '%' . (ltrim($m[1], '0') === '' ? '0' : ltrim($m[1], '0')) . '%' : $like;
        $typeSql = ca_has_type($conn) ? ' OR request_type_other LIKE ?' : '';
        $where[] = '(approval_no LIKE ? OR requester_name LIKE ? OR description LIKE ?' . $typeSql . ')';
        $types .= 'sss' . ($typeSql ? 's' : '');
        array_push($params, $noLike, $like, $like);
        if ($typeSql) $params[] = $like;
    }
    // shortcut: newest 500 only, add paging if the queue grows past that
    $sql = 'SELECT * FROM ceo_approvals' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC, id DESC LIMIT 500';
    return ca_attach_involved($conn, ap_rows($conn, $sql, $types, ...$params));
}

function ca_to_act($conn, array $a) {
    if ($a['department'] === '') return [];
    $rows = ap_rows($conn, "SELECT a.* FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.sort_no=(SELECT MAX(x.sort_no) FROM ceo_approval_involved x WHERE x.approval_id=a.id) ORDER BY (i.status='OPEN') DESC, a.decided_at DESC, a.id DESC LIMIT 500", // Done rows stay as this department's history
        's', $a['department']);
    return ca_attach_involved($conn, $rows);
}

function ca_counts($conn, array $a) {
    $out = array_fill_keys(array_keys(ca_statuses()), 0);
    $all = $a['is_ceo'] || $a['is_admin'];
    if ($all || $a['department'] !== '') {
        $rows = $all
            ? ap_rows($conn, 'SELECT status, COUNT(*) n FROM ceo_approvals GROUP BY status')
            : ap_rows($conn, 'SELECT status, COUNT(*) n FROM ceo_approvals WHERE requester_department=? GROUP BY status', 's', $a['department']);
        foreach ($rows as $r) if (isset($out[$r['status']])) $out[$r['status']] = (int)$r['n'];
    }
    $out['TO_ACT'] = 0;
    if ($a['department'] !== '') {
        $out['TO_ACT'] = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.status='OPEN' AND i.sort_no=(SELECT MAX(x.sort_no) FROM ceo_approval_involved x WHERE x.approval_id=a.id)", 's', $a['department'])[0]['n'] ?? 0);
    }
    return $out;
}

/* ---------- V2.1009 Dashboard tab (John 2026-12-03): every LGT Ticketing user, scoped to what they already see ---------- */

/** Own department's requests + requests that involve it. Same visibility as My Requests / Involved, no new permission. */
function ca_dash_rows($conn, array $a) {
    $seen = [];
    $out = [];
    foreach (array_merge(ca_list($conn, $a, ['status' => '']), ca_to_act($conn, $a)) as $r) {
        if (isset($seen[$r['id']])) continue;
        $seen[$r['id']] = 1;
        $out[] = $r;
    }
    return $out;
}

/**
 * Data for the Dashboard JS (assets/lgt_dashboard.js). Same period shape as the Audit Directory model
 * (id/label/full/start/end/state) so the shared period picker works unchanged. Counting happens in JS from `rows`.
 * Period = date submitted. Cancelled requests are left out. $secLabel turns a stored department into its screen name.
 */
function ca_dash_model(array $rows, $today = null, $secLabel = null) {
    $today = $today ?: date('Y-m-d');
    $cy = (int)substr($today, 0, 4);
    $first = $cy;
    $out = [];
    foreach ($rows as $r) {
        $s = (string)$r['status'];
        if (!in_array($s, ['PENDING', 'APPROVED', 'RETURNED', 'DECLINED'], true)) continue;
        $d = substr((string)$r['created_at'], 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) continue;
        $first = min($first, (int)substr($d, 0, 4));
        $t = ca_type_label($r);
        $t = $t === '' ? 'Not set' : (strpos($t, 'Other') === 0 ? 'Other' : $t);
        $rc = ca_receiving($r);
        $dept = $rc ? (string)$rc['department'] : '';
        $out[] = ['d' => $d, 's' => $s, 't' => $t, 'r' => $dept === '' ? 'Not set' : ($secLabel ? $secLabel($dept) : $dept)];
    }
    $mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $mk = function ($start, $end, $id, $label, $full) use ($today) {
        return ['id' => $id, 'label' => $label, 'full' => $full, 'start' => $start, 'end' => $end,
            'state' => $start > $today ? 'future' : ($end >= $today ? 'current' : 'past')];
    };
    $monthly = $quarterly = $yearly = [];
    $years = range($first, $cy);
    foreach ($years as $y) {
        for ($m = 1; $m <= 12; $m++) {
            $st = sprintf('%04d-%02d-01', $y, $m);
            $monthly[$y][] = $mk($st, date('Y-m-t', strtotime($st)), (string)$m, $mon[$m - 1], date('F', strtotime($st)) . ' ' . $y);
        }
        for ($q = 1; $q <= 4; $q++) {
            $st = sprintf('%04d-%02d-01', $y, $q * 3 - 2);
            $quarterly[$y][] = $mk($st, date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $q * 3))), (string)$q, 'Q' . $q, 'Q' . $q . ' ' . $y);
        }
        $yearly[] = $mk($y . '-01-01', $y . '-12-31', (string)$y, (string)$y, (string)$y);
    }
    return ['year' => $cy, 'years' => $years, 'today' => $today, 'periods' => ['monthly' => $monthly, 'quarterly' => $quarterly, 'yearly' => $yearly], 'rows' => $out];
}
