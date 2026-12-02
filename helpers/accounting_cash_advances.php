<?php
/* V2.955 Accounting Phase 2 C: cash advance + liquidation. Same rules shape as accounting_payments.php (ap_ helpers are reused, not copied).
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (detail goes to error_log). */
require_once __DIR__ . '/accounting_payments.php';

const CA_LIQUIDATION_DAYS = 15;

function ca_statuses() {
    return ['SUBMITTED' => 'Submitted', 'RETURNED' => 'Returned', 'APPROVED' => 'Approved', 'RELEASED' => 'Released', 'LIQ_SUBMITTED' => 'Liquidation Submitted',
        'LIQ_RETURNED' => 'Liquidation Returned', 'CLOSED' => 'Closed', 'CANCELLED' => 'Cancelled'];
}

function ca_is_final($status) {
    return in_array((string)$status, ['CLOSED', 'CANCELLED'], true);
}

function ca_ready($conn) {
    foreach (['acc_cash_advances', 'acc_cash_advance_files', 'acc_cash_advance_logs', 'acc_cash_advance_seq'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return false;
    }
    return true;
}

function ca_rows($conn, $sql, $types = '', ...$params) { return ap_rows($conn, $sql, $types, ...$params); }
function ca_exec($conn, $sql, $types, ...$params) { return ap_exec($conn, $sql, $types, ...$params); }

/** ap_actor() with can_request taken from the Cash Advances module key. */
function ca_actor() {
    $a = ap_actor();
    $a['can_request'] = !$a['is_ceo'] && !$a['is_acc'] && ordesk_module_access_level('ACCOUNTING_CASH_ADVANCE') === 'MANAGE';
    return $a;
}

function ca_get($conn, $id) {
    return ca_rows($conn, 'SELECT * FROM acc_cash_advances WHERE id=? LIMIT 1', 'i', (int)$id)[0] ?? null;
}

/** Staff/CEO see all, everyone else only their own department. */
function ca_can_view($ca, array $a) { return ap_can_view($ca, $a); }

/** $stage: 'REQUEST' | 'LIQUIDATION' | null (all). */
function ca_files($conn, $id, $stage = null) {
    if ($stage === null) return ca_rows($conn, 'SELECT * FROM acc_cash_advance_files WHERE ca_id=? ORDER BY id', 'i', (int)$id);
    return ca_rows($conn, 'SELECT * FROM acc_cash_advance_files WHERE ca_id=? AND stage=? ORDER BY id', 'is', (int)$id, (string)$stage);
}

function ca_file($conn, $fileId) {
    return ca_rows($conn, 'SELECT * FROM acc_cash_advance_files WHERE id=? LIMIT 1', 'i', (int)$fileId)[0] ?? null;
}

function ca_logs($conn, $id) {
    return ca_rows($conn, 'SELECT * FROM acc_cash_advance_logs WHERE ca_id=? ORDER BY id', 'i', (int)$id);
}

function ca_log($conn, array $c, array $a, $action, $details, $old, $new) {
    ca_exec($conn,
        'INSERT INTO acc_cash_advance_logs (ca_id,ca_no,action,details,old_status,new_status,updated_by,updated_by_email,role,department) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$c['id'], $c['ca_no'], $action, $details, $old, $new, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

function ca_tx($conn, callable $fn, array $paths = []) {
    mysqli_begin_transaction($conn);
    try {
        $out = $fn();
        mysqli_commit($conn);
        return $out;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        ap_unlink($paths);
        if ($e instanceof InvalidArgumentException) throw $e;
        error_log('Accounting cash advances: ' . $e->getMessage());
        throw new RuntimeException('The cash advance could not be saved. Please try again.');
    }
}

/** Next CA-YYYY-NNNN from its own sequence table. Call inside ca_tx. */
function ca_next_no($conn) {
    $year = (int)date('Y');
    ca_exec($conn, 'INSERT INTO acc_cash_advance_seq (year,last_no) VALUES (?,1) ON DUPLICATE KEY UPDATE last_no=last_no+1', 'i', $year);
    $row = ca_rows($conn, 'SELECT last_no FROM acc_cash_advance_seq WHERE year=?', 'i', $year)[0] ?? null;
    if (!$row) throw new RuntimeException('Cash advance number sequence failed.');
    return sprintf('CA-%d-%04d', $year, (int)$row['last_no']);
}

/** DECIMAL string ('1234.5') -> integer centavos (123450). Input must already be a valid amount string. */
function ca_cents($amount) {
    $p = explode('.', str_replace(',', '', trim((string)$amount)));
    return (int)$p[0] * 100 + (int)str_pad(substr($p[1] ?? '', 0, 2), 2, '0');
}

/** Variance in integer centavos: released - liquidated. > 0 excess (requester returns cash), < 0 shortage (Accounting reimburses), 0 exact. */
function ca_variance($released, $liquidated) {
    return ca_cents($released) - ca_cents($liquidated);
}

/** Like ap_amount() but 0 is allowed (full return of the advance). */
function ca_amount_zero_ok($raw) {
    $s = str_replace(',', '', trim((string)$raw));
    if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $s)) throw new InvalidArgumentException('Enter the total amount spent (0 or more, up to 2 decimals).');
    return $s;
}

function ca_date($raw, $msg, $notFuture = false) {
    $s = trim((string)$raw);
    $d = DateTime::createFromFormat('Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s || ($notFuture && $s > date('Y-m-d'))) throw new InvalidArgumentException($msg);
    return $s;
}

/** Request fields shared by create and resubmit: amount, purpose, needed_date. */
function ca_clean_input(array $in) {
    $purpose = trim((string)($in['purpose'] ?? ''));
    if (mb_strlen($purpose) < 3 || mb_strlen($purpose) > 5000) throw new InvalidArgumentException('Enter the purpose (3 to 5000 characters).');
    $needed = trim((string)($in['needed_date'] ?? ''));
    if ($needed !== '') $needed = ca_date($needed, 'Enter a valid needed date.');
    return ['amount' => ap_amount($in['amount'] ?? ''), 'purpose' => $purpose, 'needed_date' => $needed === '' ? null : $needed];
}

function ca_insert_files($conn, $id, array $saved, array $a, $stage) {
    foreach ($saved as $f) {
        ca_exec($conn, 'INSERT INTO acc_cash_advance_files (ca_id,stored_path,original_name,mime,size,doc_type,stage,uploaded_by) VALUES (?,?,?,?,?,?,?,?)',
            'isssissi', (int)$id, $f['path'], $f['original_name'], $f['mime'], (int)$f['size'], $f['doc_type'], $stage, $a['user_id']);
    }
}

/** Aging for one row: ['open'=>bool, 'days_since'=>int release age, 'overdue'=>bool, 'days_over'=>int, 'bucket'=>'OVERDUE'|'0-7'|'8-15'|'16-30'|'30+'|'']. Only RELEASED / LIQ_RETURNED are open. */
function ca_aging_bucket(array $ca, $today = null) {
    $none = ['open' => false, 'days_since' => 0, 'overdue' => false, 'days_over' => 0, 'bucket' => ''];
    if (!in_array((string)$ca['status'], ['RELEASED', 'LIQ_RETURNED'], true) || empty($ca['released_at'])) return $none;
    $now = new DateTime($today ?: date('Y-m-d'));
    $since = (int)(new DateTime((string)$ca['released_at']))->diff($now)->format('%r%a');
    $over = empty($ca['liquidation_due']) ? 0 : (int)(new DateTime((string)$ca['liquidation_due']))->diff($now)->format('%r%a');
    $bucket = $since <= 7 ? '0-7' : ($since <= 15 ? '8-15' : ($since <= 30 ? '16-30' : '30+'));
    return ['open' => true, 'days_since' => $since, 'overdue' => $over > 0, 'days_over' => max(0, $over), 'bucket' => $over > 0 ? 'OVERDUE' : $bucket];
}

/** The requester's oldest overdue CA row, or null. */
function ca_overdue_for($conn, $userId) {
    return ca_rows($conn, "SELECT * FROM acc_cash_advances WHERE created_by=? AND status IN ('RELEASED','LIQ_RETURNED') AND liquidation_due<CURDATE() ORDER BY liquidation_due LIMIT 1", 'i', (int)$userId)[0] ?? null;
}

/** New request. $in: amount, purpose, needed_date; $upload = $_FILES['files'] (0-5 files). Returns new id. */
function ca_create($conn, array $a, array $in, $upload) {
    if (!$a['can_request']) throw new InvalidArgumentException('Your account cannot submit cash advance requests.');
    if ($a['department'] === '') throw new InvalidArgumentException('Your account has no department. Ask System Admin to set it first.');
    $od = ca_overdue_for($conn, $a['user_id']);
    if ($od) throw new InvalidArgumentException('You have an overdue cash advance (' . $od['ca_no'] . '). Liquidate it first.');
    $v = ca_clean_input($in);
    $saved = ap_store_files($upload, false, 'SUPPORTING', 5, 'accounting_cash_advances');
    return ca_tx($conn, function () use ($conn, $a, $v, $saved) {
        $no = ca_next_no($conn);
        ca_exec($conn, "INSERT INTO acc_cash_advances (ca_no,status,department,created_by,created_by_email,requested_by_name,amount,purpose,needed_date) VALUES (?,'SUBMITTED',?,?,?,?,?,?,?)",
            'ssisssss', $no, $a['department'], $a['user_id'], $a['email'], $a['name'], $v['amount'], $v['purpose'], $v['needed_date']);
        $id = (int)mysqli_insert_id($conn);
        ca_insert_files($conn, $id, $saved, $a, 'REQUEST');
        ca_log($conn, ['id' => $id, 'ca_no' => $no], $a, 'CREATE', 'PHP ' . $v['amount'] . ' (' . count($saved) . ' file(s))', null, 'SUBMITTED');
        return $id;
    }, array_column($saved, 'path'));
}

/** Requester fixes a RETURNED request (amount, purpose, needed_date + optional new files); back to SUBMITTED. */
function ca_resubmit($conn, array $a, $id, array $in, $upload) {
    $c = ca_get($conn, $id);
    if (!ca_can_view($c, $a)) throw new InvalidArgumentException('Cash advance not found.');
    if (!$a['can_request'] || (!$a['is_admin'] && (string)$c['department'] !== $a['department'])) throw new InvalidArgumentException('Only the requesting department can resubmit this request.');
    if ((string)$c['status'] !== 'RETURNED') throw new InvalidArgumentException('Only returned requests can be resubmitted.');
    $v = ca_clean_input($in);
    $saved = ap_store_files($upload, false, 'SUPPORTING', 5, 'accounting_cash_advances');
    ca_tx($conn, function () use ($conn, $a, $c, $v, $saved) {
        $n = ca_exec($conn, "UPDATE acc_cash_advances SET status='SUBMITTED', amount=?, purpose=?, needed_date=? WHERE id=? AND status='RETURNED'", 'sssi', $v['amount'], $v['purpose'], $v['needed_date'], (int)$c['id']);
        if ($n < 1) throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        ca_insert_files($conn, $c['id'], $saved, $a, 'REQUEST');
        ca_log($conn, $c, $a, 'RESUBMIT', 'Resubmitted' . ($saved ? ' with ' . count($saved) . ' new file(s)' : ''), 'RETURNED', 'SUBMITTED');
    }, array_column($saved, 'path'));
}

/** Requester submits (or resubmits) the liquidation. $in: liquidated_amount, settlement_note; $upload = $_FILES['files'] (receipts, 1-20 in total). Returns 'LIQ_SUBMITTED'. */
function ca_submit_liquidation($conn, array $a, $id, array $in, $upload) {
    $c = ca_get($conn, $id);
    if (!ca_can_view($c, $a)) throw new InvalidArgumentException('Cash advance not found.');
    if (!$a['can_request'] || (!$a['is_admin'] && (int)$c['created_by'] !== $a['user_id'])) throw new InvalidArgumentException('Only the requester can submit the liquidation.');
    if (!in_array((string)$c['status'], ['RELEASED', 'LIQ_RETURNED'], true)) throw new InvalidArgumentException('This cash advance cannot be liquidated in its current status.');
    $spent = ca_amount_zero_ok($in['liquidated_amount'] ?? '');
    $note = trim((string)($in['settlement_note'] ?? ''));
    if (mb_strlen($note) > 5000) throw new InvalidArgumentException('Settlement note is too long (max 5000 characters).');
    $var = ca_variance($c['released_amount'], $spent);
    if ($var !== 0 && $note === '') throw new InvalidArgumentException('Add a settlement note for the difference.');
    $saved = ap_store_files($upload, false, 'RECEIPT', 20, 'accounting_cash_advances');
    $have = count(ca_files($conn, $c['id'], 'LIQUIDATION'));
    if (!$saved && !$have) { throw new InvalidArgumentException('Attach at least one receipt (PDF, JPG or PNG).'); }
    if ($have + count($saved) > 20) { ap_unlink(array_column($saved, 'path')); throw new InvalidArgumentException('A liquidation can have at most 20 files.'); }
    $old = (string)$c['status'];
    ca_tx($conn, function () use ($conn, $a, $c, $spent, $note, $saved, $var, $old) {
        $n = ca_exec($conn, "UPDATE acc_cash_advances SET status='LIQ_SUBMITTED', liquidated_amount=?, settlement_note=?, liq_submitted_at=NOW() WHERE id=? AND status=?", 'ssis', $spent, $note === '' ? null : $note, (int)$c['id'], $old);
        if ($n < 1) throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        ca_insert_files($conn, $c['id'], $saved, $a, 'LIQUIDATION');
        ca_log($conn, $c, $a, 'LIQ_SUBMIT', 'Spent PHP ' . $spent . ', difference ' . sprintf('%.2f', $var / 100) . ' (' . count($saved) . ' new file(s)). ' . $note, $old, 'LIQ_SUBMITTED');
    }, array_column($saved, 'path'));
    return 'LIQ_SUBMITTED';
}

/** Status moves. Actions: APPROVE, RETURN (remarks), RELEASE ($extra: released_amount, released_at Y-m-d, release_ref), APPROVE_LIQ, RETURN_LIQ (remarks), CANCEL. Returns the new status. */
function ca_transition($conn, array $a, $id, $action, $remarks = '', array $extra = []) {
    $map = [
        'APPROVE' => [['SUBMITTED'], 'APPROVED'],
        'RETURN' => [['SUBMITTED'], 'RETURNED'],
        'RELEASE' => [['APPROVED'], 'RELEASED'],
        'APPROVE_LIQ' => [['LIQ_SUBMITTED'], 'CLOSED'],
        'RETURN_LIQ' => [['LIQ_SUBMITTED'], 'LIQ_RETURNED'],
        'CANCEL' => [['SUBMITTED', 'RETURNED', 'APPROVED'], 'CANCELLED'],
    ];
    $action = strtoupper((string)$action);
    if (!isset($map[$action])) throw new InvalidArgumentException('Unknown action.');
    $c = ca_get($conn, $id);
    if (!ca_can_view($c, $a)) throw new InvalidArgumentException('Cash advance not found.');
    [$from, $to] = $map[$action];
    if ($action !== 'CANCEL' && (int)$c['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    if (!$a['is_staff'] && ($action !== 'CANCEL' || !$a['can_request'] || (int)$c['created_by'] !== $a['user_id'])) throw new InvalidArgumentException('Only Accounting can do this.');
    if (($action === 'APPROVE' || $action === 'APPROVE_LIQ') && !$a['is_acc_manager'] && !$a['is_admin']) throw new InvalidArgumentException('Only the Accounting manager can approve.');
    $old = (string)$c['status'];
    if (!in_array($old, $from, true)) throw new InvalidArgumentException('This request cannot be changed from its current status.');
    $remarks = trim((string)$remarks);
    if (mb_strlen($remarks) > 5000) throw new InvalidArgumentException('Remarks are too long (max 5000 characters).');
    if (($action === 'RETURN' || $action === 'RETURN_LIQ') && $remarks === '') throw new InvalidArgumentException('Add a remark explaining what needs to be corrected.');

    $set = 'status=?, last_remarks=?';
    $types = 'ss';
    $params = [$to, $remarks !== '' ? $remarks : $c['last_remarks']];
    $details = $remarks;
    if ($action === 'APPROVE') {
        $set .= ', approved_by=?, approved_at=NOW()';
        $types .= 'i'; $params[] = $a['user_id'];
    } elseif ($action === 'APPROVE_LIQ') {
        $set .= ', closed_by=?, closed_at=NOW()';
        $types .= 'i'; $params[] = $a['user_id'];
    } elseif ($action === 'RELEASE') {
        // Overdue block also applies here: requests filed before the overdue one existed must not slip through.
        $od = ca_overdue_for($conn, $c['created_by']);
        if ($od) throw new InvalidArgumentException('The requester has an overdue cash advance (' . $od['ca_no'] . '). It must be liquidated before another is released.');
        $amt =ap_amount($extra['released_amount'] ?? '');
        if (ca_cents($amt) > ca_cents($c['amount'])) throw new InvalidArgumentException('Released amount cannot be more than the approved amount.');
        $at = ca_date($extra['released_at'] ?? '', 'Enter a valid release date (not in the future).', true);
        $ref = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string)($extra['release_ref'] ?? '')));
        if ($ref === '' || mb_strlen($ref) > 80) throw new InvalidArgumentException('Enter the release reference (max 80 characters).');
        $due = (new DateTime($at))->modify('+' . CA_LIQUIDATION_DAYS . ' days')->format('Y-m-d');
        $set .= ', released_amount=?, released_at=?, release_ref=?, released_by=?, liquidation_due=?';
        $types .= 'sssis'; array_push($params, $amt, $at, $ref, $a['user_id'], $due);
        $details = trim('Released PHP ' . $amt . ' on ' . $at . ', ref ' . $ref . ', liquidate by ' . $due . '. ' . $remarks);
    }
    $types .= 'is'; array_push($params, (int)$id, $old);

    ca_tx($conn, function () use ($conn, $a, $c, $set, $types, $params, $action, $details, $old, $to) {
        // WHERE status=? stops two users (e.g. two releasers) from moving the same CA twice.
        if (ca_exec($conn, "UPDATE acc_cash_advances SET $set WHERE id=? AND status=?", $types, ...$params) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ca_log($conn, $c, $a, $action, $details, $old, $to);
    });
    return $to;
}

/** Filters: status (ca_statuses key), department (staff/CEO), aging (OVERDUE|0-7|8-15|16-30|30+), q (CA no or requester). Newest 300. */
function ca_list($conn, array $a, array $f = []) {
    $where = ['1=1']; $types = ''; $params = [];
    ap_scope($a, $where, $types, $params);
    $status = strtoupper((string)($f['status'] ?? ''));
    if (isset(ca_statuses()[$status])) { $where[] = 'status=?'; $types .= 's'; $params[] = $status; }
    $dept = strtoupper(trim((string)($f['department'] ?? '')));
    if ($dept !== '' && ($a['is_staff'] || $a['is_ceo'])) { $where[] = 'department=?'; $types .= 's'; $params[] = $dept; }
    $age = (string)($f['aging'] ?? '');
    $open = "status IN ('RELEASED','LIQ_RETURNED') AND released_at IS NOT NULL";
    $d = 'DATEDIFF(CURDATE(),released_at)';
    $agingSql = ['OVERDUE' => "$open AND liquidation_due<CURDATE()", '0-7' => "$open AND liquidation_due>=CURDATE() AND $d<=7",
        '8-15' => "$open AND liquidation_due>=CURDATE() AND $d BETWEEN 8 AND 15", '16-30' => "$open AND liquidation_due>=CURDATE() AND $d BETWEEN 16 AND 30",
        '30+' => "$open AND liquidation_due>=CURDATE() AND $d>30"];
    if (isset($agingSql[$age])) $where[] = '(' . $agingSql[$age] . ')';
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') { $where[] = '(ca_no LIKE ? OR requested_by_name LIKE ?)'; $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%'; $types .= 'ss'; array_push($params, $like, $like); }
    // shortcut: newest 300 only, add paging when a filter commonly returns more.
    return ca_rows($conn, 'SELECT * FROM acc_cash_advances WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 300', $types, ...$params);
}

/** Stat chips in the actor's scope: count per status key + OVERDUE + STAFF_QUEUE (SUBMITTED + LIQ_SUBMITTED, sidebar badge). */
function ca_summary($conn, array $a) {
    $where = ['1=1']; $types = ''; $params = [];
    ap_scope($a, $where, $types, $params);
    $out = array_fill_keys(array_keys(ca_statuses()), 0) + ['OVERDUE' => 0, 'STAFF_QUEUE' => 0];
    $sql = "SELECT status, COUNT(*) AS n, SUM(status IN ('RELEASED','LIQ_RETURNED') AND liquidation_due<CURDATE()) AS od FROM acc_cash_advances WHERE " . implode(' AND ', $where) . ' GROUP BY status';
    foreach (ca_rows($conn, $sql, $types, ...$params) as $r) {
        if (isset($out[$r['status']])) $out[$r['status']] = (int)$r['n'];
        $out['OVERDUE'] += (int)$r['od'];
    }
    $out['STAFF_QUEUE'] = $out['SUBMITTED'] + $out['LIQ_SUBMITTED'];
    return $out;
}
