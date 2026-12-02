<?php
/* V2.957 Accounting Phase 2 E: contracts shared per department. ap_ helpers are reused (rows/exec/actor/file storage).
   One rule for list, detail and file endpoint: acon_can_view(). Errors: InvalidArgumentException = safe user message;
   RuntimeException = generic. CSRF is checked by the page. Dates use Asia/Manila. */
require_once __DIR__ . '/accounting_payments.php';

const ACON_MAX_FILES = 5;

function acon_ready($conn) {
    foreach (['acc_contracts', 'acc_contract_access', 'acc_contract_files', 'acc_contract_logs'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return false;
    }
    return true;
}

function acon_today() { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d'); }

/** Accounting, CEO and Admin see every contract. */
function acon_sees_all(array $a) { return !empty($a['is_acc']) || !empty($a['is_ceo']) || !empty($a['is_admin']); }

/** Accounting uploads and edits; CEO is view only. */
function acon_can_manage(array $a) { return !empty($a['is_acc']) && empty($a['is_ceo']); }

/** $c = contract row (or null). Non-privileged users need an access row for their session department, read live every time. */
function acon_can_view($conn, $c, array $a) {
    if (!$c) return false;
    if (acon_sees_all($a)) return true;
    if (!defined('ORDESK_CONTRACTS_SHARE') || !ORDESK_CONTRACTS_SHARE) return false; // Accounting/CEO/Admin only for now
    $dept = (string)($a['department'] ?? '');
    if ($dept === '') return false;
    return (bool)ap_rows($conn, 'SELECT 1 FROM acc_contract_access WHERE contract_id=? AND department=? LIMIT 1', 'is', (int)$c['id'], $dept);
}

/** Active / Expiring (0..reminder_days days left) / Expired. */
function acon_status(array $c, $today = null) {
    $today = $today ?: acon_today();
    if ($c['end_date'] < $today) return 'Expired';
    $days = (int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($c['end_date']))->days;
    return $days <= (int)$c['reminder_days'] ? 'Expiring' : 'Active';
}

/** Department picker: users.php values, upper-cased like ordesk_current_department(). */
function acon_departments($conn) {
    return array_column(ap_rows($conn, "SELECT DISTINCT UPPER(TRIM(department)) AS d FROM users WHERE TRIM(COALESCE(department,''))<>'' ORDER BY d"), 'd');
}

/** Access rows of a contract: [['department'=>..., 'unknown'=>bool]]. unknown = no user has that department any more (renamed). */
function acon_access($conn, $contractId) {
    $known = array_flip(acon_departments($conn));
    $out = [];
    foreach (ap_rows($conn, 'SELECT department FROM acc_contract_access WHERE contract_id=? ORDER BY department', 'i', (int)$contractId) as $r) {
        $out[] = ['department' => $r['department'], 'unknown' => !isset($known[strtoupper($r['department'])])];
    }
    return $out;
}

/** Contract row + status, or null when missing or not visible (same answer either way). */
function acon_get($conn, array $a, $id) {
    $c = ap_rows($conn, 'SELECT c.*, u.full_name AS created_by_name FROM acc_contracts c LEFT JOIN users u ON u.id=c.created_by WHERE c.id=? LIMIT 1', 'i', (int)$id)[0] ?? null;
    if (!acon_can_view($conn, $c, $a)) return null;
    $c['status'] = acon_status($c);
    return $c;
}

function acon_files($conn, $contractId) {
    return ap_rows($conn, 'SELECT * FROM acc_contract_files WHERE contract_id=? ORDER BY id', 'i', (int)$contractId);
}

function acon_file($conn, $fileId) {
    return ap_rows($conn, 'SELECT * FROM acc_contract_files WHERE id=? LIMIT 1', 'i', (int)$fileId)[0] ?? null;
}

function acon_logs($conn, $contractId) {
    return ap_rows($conn, 'SELECT l.*, u.full_name FROM acc_contract_logs l LEFT JOIN users u ON u.id=l.updated_by WHERE l.contract_id=? ORDER BY l.id DESC', 'i', (int)$contractId);
}

function acon_log($conn, $contractId, array $a, $action, $details) {
    ap_exec($conn, 'INSERT INTO acc_contract_logs (contract_id,action,details,updated_by,updated_by_email,role,department) VALUES (?,?,?,?,?,?,?)',
        'ississs', (int)$contractId, $action, $details, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

/** Visible contracts. $f: q (title/counterparty/type search), status (Active|Expiring|Expired). */
function acon_list($conn, array $a, array $f = []) {
    $sql = 'SELECT c.*, (SELECT COUNT(*) FROM acc_contract_files x WHERE x.contract_id=c.id) AS file_count FROM acc_contracts c WHERE c.archived=0';
    $types = '';
    $params = [];
    if (!acon_sees_all($a)) {
        if ((string)$a['department'] === '' || !defined('ORDESK_CONTRACTS_SHARE') || !ORDESK_CONTRACTS_SHARE) return [];
        $sql .= ' AND EXISTS (SELECT 1 FROM acc_contract_access x WHERE x.contract_id=c.id AND x.department=?)';
        $types .= 's';
        $params[] = (string)$a['department'];
    }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 100)) . '%';
        $sql .= ' AND (c.title LIKE ? OR c.counterparty LIKE ? OR c.contract_type LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }
    $rows = ap_rows($conn, $sql . ' ORDER BY c.end_date, c.title LIMIT 500', $types, ...$params);
    $today = acon_today();
    $status = (string)($f['status'] ?? '');
    $out = [];
    // shortcut: status is filtered in PHP after the 500-row cap; move the CASE into SQL if contracts ever exceed that.
    foreach ($rows as $r) {
        $r['status'] = acon_status($r, $today);
        if ($status === '' || $r['status'] === $status) $out[] = $r;
    }
    return $out;
}

function acon_require_manage(array $a) {
    if (!acon_can_manage($a)) throw new InvalidArgumentException('Only the Accounting team can manage contracts.');
}

function acon_clean_input(array $in) {
    $title = trim((string)($in['title'] ?? ''));
    if (mb_strlen($title) < 2 || mb_strlen($title) > 180) throw new InvalidArgumentException('Enter the contract title (2 to 180 characters).');
    $party = trim((string)($in['counterparty'] ?? ''));
    if (mb_strlen($party) < 2 || mb_strlen($party) > 180) throw new InvalidArgumentException('Enter the counterparty (2 to 180 characters).');
    $type = trim((string)($in['contract_type'] ?? ''));
    if (mb_strlen($type) > 60) throw new InvalidArgumentException('Contract type is too long (max 60 characters).');
    $dates = [];
    foreach (['start_date' => 'start', 'end_date' => 'end'] as $k => $label) {
        $s = trim((string)($in[$k] ?? ''));
        $d = $s === '' ? null : DateTimeImmutable::createFromFormat('Y-m-d', $s);
        if ($s !== '' && (!$d || $d->format('Y-m-d') !== $s)) throw new InvalidArgumentException('Enter a valid ' . $label . ' date.');
        $dates[$k] = $s === '' ? null : $s;
    }
    if ($dates['end_date'] === null) throw new InvalidArgumentException('Enter the end date.');
    if ($dates['start_date'] !== null && $dates['end_date'] < $dates['start_date']) throw new InvalidArgumentException('The end date cannot be before the start date.');
    $rem = trim((string)($in['reminder_days'] ?? ''));
    $rem = $rem === '' ? 30 : (ctype_digit($rem) ? (int)$rem : -1);
    if ($rem < 0 || $rem > 365) throw new InvalidArgumentException('Reminder days must be from 0 to 365.');
    return ['title' => $title, 'counterparty' => $party, 'contract_type' => $type === '' ? null : $type,
        'start_date' => $dates['start_date'], 'end_date' => $dates['end_date'], 'reminder_days' => $rem];
}

function acon_tx($conn, callable $fn, array $paths = []) {
    mysqli_begin_transaction($conn);
    try {
        $out = $fn();
        mysqli_commit($conn);
        return $out;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        ap_unlink($paths);
        if ($e instanceof InvalidArgumentException) throw $e;
        error_log('Accounting contracts: ' . $e->getMessage());
        throw new RuntimeException('The contract could not be saved. Please try again.');
    }
}

function acon_store($upload, $max) {
    if ($max < 1) throw new InvalidArgumentException('A contract can have at most ' . ACON_MAX_FILES . ' files.');
    $saved = ap_store_files($upload, false, 'CONTRACT', $max, 'accounting_contracts');
    if (!$saved) throw new InvalidArgumentException('Attach the contract file (PDF, JPG or PNG).');
    return $saved;
}

/** Replaces the department list. Allowed = users.php departments plus rows already on the contract (orphans may be kept).
    Returns a change summary or '' when nothing changed. Call inside acon_tx. */
function acon_write_access($conn, $contractId, array $departments) {
    $current = array_column(ap_rows($conn, 'SELECT department FROM acc_contract_access WHERE contract_id=?', 'i', (int)$contractId), 'department');
    $current = array_map('strtoupper', $current);
    $allowed = array_flip(array_merge(acon_departments($conn), $current));
    $want = [];
    foreach ($departments as $d) {
        $d = strtoupper(trim((string)$d));
        if ($d === '') continue;
        if (!isset($allowed[$d])) throw new InvalidArgumentException('Choose departments from the list.');
        $want[$d] = true;
    }
    $want = array_keys($want);
    $added = array_diff($want, $current);
    $removed = array_diff($current, $want);
    foreach ($removed as $d) ap_exec($conn, 'DELETE FROM acc_contract_access WHERE contract_id=? AND department=?', 'is', (int)$contractId, $d);
    foreach ($added as $d) ap_exec($conn, 'INSERT INTO acc_contract_access (contract_id,department) VALUES (?,?)', 'is', (int)$contractId, $d);
    $parts = [];
    if ($added) $parts[] = 'Added: ' . implode(', ', $added);
    if ($removed) $parts[] = 'Removed: ' . implode(', ', $removed);
    return implode('. ', $parts);
}

/** New contract with 1-5 files ($upload = $_FILES['files']) and its department list. Returns the id. */
function acon_create($conn, array $a, array $in, $upload, array $departments) {
    acon_require_manage($a);
    $v = acon_clean_input($in);
    $saved = acon_store($upload, ACON_MAX_FILES);
    return acon_tx($conn, function () use ($conn, $a, $v, $saved, $departments) {
        ap_exec($conn, 'INSERT INTO acc_contracts (title,counterparty,contract_type,start_date,end_date,reminder_days,created_by) VALUES (?,?,?,?,?,?,?)',
            'sssssii', $v['title'], $v['counterparty'], $v['contract_type'], $v['start_date'], $v['end_date'], $v['reminder_days'], $a['user_id']);
        $id = (int)mysqli_insert_id($conn);
        acon_insert_files($conn, $id, $saved, $a);
        acon_log($conn, $id, $a, 'CREATE', $v['title'] . ' (' . count($saved) . ' file(s))');
        $change = acon_write_access($conn, $id, $departments);
        if ($change !== '') acon_log($conn, $id, $a, 'ACCESS_CHANGE', $change);
        return $id;
    }, array_column($saved, 'path'));
}

function acon_update($conn, array $a, $id, array $in) {
    acon_require_manage($a);
    $v = acon_clean_input($in);
    acon_tx($conn, function () use ($conn, $a, $id, $v) {
        if (!ap_rows($conn, 'SELECT id FROM acc_contracts WHERE id=? FOR UPDATE', 'i', (int)$id)) throw new InvalidArgumentException('Contract not found.');
        ap_exec($conn, 'UPDATE acc_contracts SET title=?,counterparty=?,contract_type=?,start_date=?,end_date=?,reminder_days=? WHERE id=?',
            'sssssii', $v['title'], $v['counterparty'], $v['contract_type'], $v['start_date'], $v['end_date'], $v['reminder_days'], (int)$id);
        acon_log($conn, $id, $a, 'EDIT', $v['title'] . ', ends ' . $v['end_date']);
    });
}

function acon_insert_files($conn, $contractId, array $saved, array $a) {
    foreach ($saved as $f) {
        ap_exec($conn, 'INSERT INTO acc_contract_files (contract_id,stored_path,original_name,mime,size,doc_type,uploaded_by) VALUES (?,?,?,?,?,?,?)',
            'isssisi', (int)$contractId, $f['path'], $f['original_name'], $f['mime'], (int)$f['size'], $f['doc_type'], $a['user_id']);
    }
}

/** Adds files while the contract stays at 5 or fewer. */
function acon_add_files($conn, array $a, $id, $upload) {
    acon_require_manage($a);
    if (!ap_rows($conn, 'SELECT id FROM acc_contracts WHERE id=?', 'i', (int)$id)) throw new InvalidArgumentException('Contract not found.');
    $have = (int)(ap_rows($conn, 'SELECT COUNT(*) AS n FROM acc_contract_files WHERE contract_id=?', 'i', (int)$id)[0]['n'] ?? 0);
    $saved = acon_store($upload, ACON_MAX_FILES - $have);
    acon_tx($conn, function () use ($conn, $a, $id, $saved) {
        ap_rows($conn, 'SELECT id FROM acc_contracts WHERE id=? FOR UPDATE', 'i', (int)$id);
        $n = (int)(ap_rows($conn, 'SELECT COUNT(*) AS n FROM acc_contract_files WHERE contract_id=?', 'i', (int)$id)[0]['n'] ?? 0);
        if ($n + count($saved) > ACON_MAX_FILES) throw new InvalidArgumentException('A contract can have at most ' . ACON_MAX_FILES . ' files.');
        acon_insert_files($conn, $id, $saved, $a);
        acon_log($conn, $id, $a, 'FILE_ADD', implode(', ', array_column($saved, 'original_name')));
    }, array_column($saved, 'path'));
}

/** Removing a department takes effect on the next request (acon_can_view reads the rows live). */
function acon_set_access($conn, array $a, $id, array $departments) {
    acon_require_manage($a);
    acon_tx($conn, function () use ($conn, $a, $id, $departments) {
        if (!ap_rows($conn, 'SELECT id FROM acc_contracts WHERE id=? FOR UPDATE', 'i', (int)$id)) throw new InvalidArgumentException('Contract not found.');
        $change = acon_write_access($conn, $id, $departments);
        if ($change !== '') acon_log($conn, $id, $a, 'ACCESS_CHANGE', $change);
    });
}
