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
   ca_can_act($row,$a): bool                     APPROVED + my section has an OPEN involved row + not admin mode
   ca_next_no($conn): string                     'CEO-0007' (never resets); call inside a transaction
   ca_log($conn,$row,$a,$action,$details,$old,$new): void
   ca_clean_input(array $in): array              description, priority, priority_reason, date_needed, involved => [dept1(, dept2)]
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
        'can_request' => !$isCeo && !$isAdmin && !ordesk_admin_mode_active() && ordesk_module_access_level('CEO_APPROVALS') === 'MANAGE',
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

/** F1: in Admin Access acting mode the raw session role IS the target's role, so admin mode must be excluded too. */
function ca_can_decide(array $a) {
    return $a['raw_role'] === 'CEO' && empty($a['is_admin_mode']);
}

function ca_can_act($row, array $a) {
    if (!$row || $row['status'] !== 'APPROVED' || !empty($a['is_admin_mode']) || $a['department'] === '') return false;
    foreach ($row['involved'] ?? [] as $i) if ($i['department'] === $a['department'] && $i['status'] === 'OPEN') return true;
    return false;
}

function ca_is_requester_section($row, array $a) {
    return $row && !$a['is_ceo'] && !$a['is_admin'] && empty($a['is_admin_mode']) && $a['department'] !== '' && (string)$row['requester_department'] === $a['department'];
}

/** Next CEO-NNNN from the single seq row; the UPDATE row lock keeps two creates apart. Call inside ap_tx. */
function ca_next_no($conn) {
    if (ap_exec($conn, 'UPDATE ceo_approval_seq SET last_no=last_no+1 WHERE id=?', 'i', 1) !== 1) throw new RuntimeException('CEO approval number sequence row is missing.');
    $row = ap_rows($conn, 'SELECT last_no FROM ceo_approval_seq WHERE id=1')[0] ?? null;
    if (!$row) throw new RuntimeException('CEO approval number sequence failed.');
    return sprintf('CEO-%04d', (int)$row['last_no']);
}

function ca_log($conn, array $row, array $a, $action, $details, $old, $new) {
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
        throw new RuntimeException('The CEO approval request could not be saved. Please try again.');
    }
}

function ca_clean_input(array $in) {
    $desc = trim((string)($in['description'] ?? ''));
    if (mb_strlen($desc) < 10 || mb_strlen($desc) > 5000) throw new InvalidArgumentException('Enter the description (10 to 5000 characters).');
    $priority = strtoupper(trim((string)($in['priority'] ?? 'NORMAL'))) ?: 'NORMAL';
    if (!isset(ca_priorities()[$priority])) throw new InvalidArgumentException('Choose a valid priority.');
    $date = trim((string)($in['date_needed'] ?? ''));
    $reason = trim((string)($in['priority_reason'] ?? ''));
    $urgent = in_array($priority, ['HIGH', 'URGENT'], true);
    if ($date !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Enter a valid Date Needed.');
        if ($date < date('Y-m-d')) throw new InvalidArgumentException('Date Needed cannot be in the past.');
    } elseif ($urgent) {
        throw new InvalidArgumentException('High and Urgent requests need a Date Needed.');
    }
    if ($urgent && (mb_strlen($reason) < 3 || mb_strlen($reason) > 255)) throw new InvalidArgumentException('Give a short reason for the High or Urgent priority (3 to 255 characters).');
    $valid = array_merge(...array_values(ca_picker_groups()));
    $inv1 = strtoupper(trim((string)($in['involved_1'] ?? '')));
    $inv2 = strtoupper(trim((string)($in['involved_2'] ?? '')));
    if (!in_array($inv1, $valid, true)) throw new InvalidArgumentException('Choose the first involved department.');
    if ($inv2 !== '' && !in_array($inv2, $valid, true)) throw new InvalidArgumentException('Choose a valid second involved department.');
    if ($inv2 === $inv1) throw new InvalidArgumentException('The second involved department must be different from the first.');
    $budget = null;
    if (!empty($in['has_budget'])) {
        $raw = str_replace([',', ' ', '₱'], '', trim((string)($in['budget_amount'] ?? '')));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) || (float)$raw <= 0) throw new InvalidArgumentException('Enter the budget in pesos, for example 25000 or 25000.50.');
        $budget = number_format((float)$raw, 2, '.', '');
    }
    return ['description' => $desc, 'priority' => $priority, 'priority_reason' => $urgent ? $reason : null, 'date_needed' => $date === '' ? null : $date, 'budget_amount' => $budget,
        'involved' => $inv2 === '' ? [$inv1] : [$inv1, $inv2]];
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
    if (!$a['can_request']) throw new InvalidArgumentException('Your account cannot submit CEO approval requests.');
    if ($a['department'] === '') throw new InvalidArgumentException('Your account has no department. Ask System Admin to set it first.');
    $c = ca_clean_input($in);
    $file = ca_store_file($upload);
    $paths = $file ? [$file['path']] : [];
    return ca_tx($conn, function () use ($conn, $a, $c, $file) {
        $no = ca_next_no($conn);
        $withBudget = ca_has_budget($conn);
        ap_exec($conn,
            'INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,requester_branch,description,priority,priority_reason,date_needed,file_path,file_name,file_mime,file_size' . ($withBudget ? ',budget_amount' : '') . ') VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?' . ($withBudget ? ',?' : '') . ')',
            'sissssssssssssi' . ($withBudget ? 's' : ''), ...array_merge([$no, $a['user_id'], $a['name'], $a['email'], $a['department'], $a['group'], $a['branch'] === '' ? null : $a['branch'],
            $c['description'], $c['priority'], $c['priority_reason'], $c['date_needed'],
            $file['path'] ?? null, $file['original_name'] ?? null, $file['mime'] ?? null, $file ? (int)$file['size'] : null], $withBudget ? [$c['budget_amount']] : []));
        $id = (int)mysqli_insert_id($conn);
        ca_insert_involved($conn, $id, $c['involved']);
        ca_log($conn, ['id' => $id, 'approval_no' => $no], $a, 'CREATE', 'Request submitted (' . ca_priorities()[$c['priority']] . ')' . ($withBudget && $c['budget_amount'] !== null ? ', budget ' . number_format((float)$c['budget_amount'], 2) : '') . '.', null, 'PENDING');
        return $id;
    }, $paths);
}

function ca_decide($conn, array $a, $id, $action, $comment) {
    if (!ca_can_decide($a)) throw new InvalidArgumentException('Only the CEO can decide on requests.');
    $map = ['APPROVE' => 'APPROVED', 'DECLINE' => 'DECLINED', 'RETURN' => 'RETURNED'];
    $action = strtoupper((string)$action);
    if (!isset($map[$action])) throw new InvalidArgumentException('Choose Approve, Return or Decline.');
    $comment = trim((string)$comment);
    if ($action !== 'APPROVE' && mb_strlen($comment) < 3) throw new InvalidArgumentException('Add a comment so the requester knows why.');
    if (mb_strlen($comment) > 5000) throw new InvalidArgumentException('Comment is too long (max 5000 characters).');
    $row = ca_get($conn, $id);
    if (!$row || $row['status'] !== 'PENDING') throw new InvalidArgumentException(CA_STALE);
    $new = $map[$action];
    ca_tx($conn, function () use ($conn, $a, $row, $new, $comment) {
        if (ap_exec($conn, 'UPDATE ceo_approvals SET status=?, ceo_comment=?, decided_by=?, decided_at=NOW() WHERE id=? AND status=?',
            'ssiis', $new, $comment === '' ? null : $comment, $a['user_id'], (int)$row['id'], 'PENDING') !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, $new, $comment, 'PENDING', $new);
    });
}

/** Involved rows are all OPEN before approval, so they are replaced with the resubmitted choice. Old file is removed after commit. */
function ca_resubmit($conn, array $a, $id, array $in, $upload) {
    $row = ca_get($conn, $id);
    if (!ca_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can resubmit this request.');
    if ($row['status'] !== 'RETURNED') throw new InvalidArgumentException(CA_STALE);
    $c = ca_clean_input($in);
    $file = ca_store_file($upload);
    $paths = $file ? [$file['path']] : [];
    ca_tx($conn, function () use ($conn, $a, $row, $c, $file) {
        $set = 'description=?, priority=?, priority_reason=?, date_needed=?';
        $types = 'ssss';
        $vals = [$c['description'], $c['priority'], $c['priority_reason'], $c['date_needed']];
        if (ca_has_budget($conn)) { $set .= ', budget_amount=?'; $types .= 's'; $vals[] = $c['budget_amount']; }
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
    if (!in_array($row['status'], ['PENDING', 'RETURNED'], true)) throw new InvalidArgumentException(CA_STALE);
    ca_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, 'UPDATE ceo_approvals SET status=? WHERE id=? AND status=?', 'sis', 'CANCELLED', (int)$row['id'], $row['status']) !== 1) throw new InvalidArgumentException(CA_STALE);
        ca_log($conn, $row, $a, 'CANCEL', 'Request cancelled.', $row['status'], 'CANCELLED');
    });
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
        $where[] = '(approval_no LIKE ? OR requester_name LIKE ? OR description LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }
    // shortcut: newest 500 only, add paging if the queue grows past that
    $sql = 'SELECT * FROM ceo_approvals' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC, id DESC LIMIT 500';
    return ca_attach_involved($conn, ap_rows($conn, $sql, $types, ...$params));
}

function ca_to_act($conn, array $a) {
    if (!empty($a['is_admin_mode']) || $a['department'] === '') return [];
    $rows = ap_rows($conn, "SELECT a.* FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? ORDER BY (i.status='OPEN') DESC, a.decided_at DESC, a.id DESC LIMIT 500", // Done rows stay as this department's history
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
    if (empty($a['is_admin_mode']) && $a['department'] !== '') {
        $out['TO_ACT'] = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM ceo_approvals a JOIN ceo_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.status='OPEN'", 's', $a['department'])[0]['n'] ?? 0);
    }
    return $out;
}
