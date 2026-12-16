<?php
/* V2.949 Accounting Phase 1: payment tickets. All permission rules live here so the page, file endpoint and check.php share them.
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (detail goes to error_log). */
require_once __DIR__ . '/upload.php';

// V2.1007: requests at or above this amount (pesos) must go to LGT; Accounting cannot approve them.
if (!defined('ORDESK_PAYMENT_LGT_LIMIT')) define('ORDESK_PAYMENT_LGT_LIMIT', 50000);

function ap_statuses() {
    return ['SUBMITTED' => 'Submitted', 'IN_REVIEW' => 'In Review', 'FOR_LGT' => 'For LGT Approval', 'FOR_LOG' => 'For LOG Approval', 'RETURNED' => 'Returned', 'APPROVED' => 'Approved', 'FOR_TREASURY' => 'For Cash Management', 'PAID' => 'Complete', 'CANCELLED' => 'Cancelled'];
}

function ap_is_final($status) {
    return in_array((string)$status, ['PAID', 'CANCELLED'], true);
}

function ap_ready($conn) {
    foreach (['acc_payment_tickets', 'acc_payment_ticket_files', 'acc_payment_ticket_logs', 'acc_payment_ticket_seq'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return false;
    }
    return true;
}

function ap_rows($conn, $sql, $types = '', ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) throw new RuntimeException('Accounting query failed.');
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Accounting query failed.');
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
}

function ap_exec($conn, $sql, $types, ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) throw new RuntimeException('Accounting save failed.');
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Accounting save failed.');
    return mysqli_stmt_affected_rows($stmt);
}

/** Effective session (Admin Access acting mode included). Approve uses the RAW role so a TC never approves. */
function ap_actor() {
    $raw = ordesk_raw_role();
    $dept = ordesk_current_department();
    $isAcc = ordesk_is_accounting_team();
    $isAdmin = ordesk_is_admin();
    $isCeo = ordesk_is_ceo();
    return [
        'user_id' => intval($_SESSION['user_id'] ?? 0),
        'email' => (string)($_SESSION['email'] ?? ''),
        'name' => (string)($_SESSION['full_name'] ?? ''),
        'role' => ordesk_current_role(),
        'raw_role' => $raw,
        'department' => $dept,
        'is_acc' => $isAcc,
        'is_acc_manager' => $isAcc && $raw === 'MANAGER',
        'is_acc_approver' => $isAcc && in_array($raw, ['TC', 'MANAGER'], true),
        'is_admin' => $isAdmin,
        'is_ceo' => $isCeo,
        'is_staff' => $isAcc || $isAdmin,
        'is_cash' => ordesk_is_cash_management_team(), // V2.1017: pays releases only; never part of is_staff
        'can_request' => !$isCeo && !$isAcc && !ordesk_is_cash_management_team() && ordesk_module_access_level('ACCOUNTING_PAYMENTS') === 'MANAGE',
    ];
}

function ap_get($conn, $id) {
    $rel = ap_releases_ready($conn) ? ', (SELECT COUNT(*) FROM acc_payment_releases r WHERE r.ticket_id=t.id) AS rel_n' : '';
    $rows = ap_rows($conn, 'SELECT t.*' . $rel . ' FROM acc_payment_tickets t WHERE t.id=? LIMIT 1', 'i', (int)$id);
    return $rows[0] ?? null;
}

function ap_can_view($ticket, array $a) {
    if (!$ticket) return false;
    if ($a['is_staff'] || $a['is_ceo']) return true;
    // Cash Management sees tickets with releases only: FOR_TREASURY always has one; PAID needs rel_n (set by ap_get), so pre-V2.1017 PAID tickets stay closed.
    if (!empty($a['is_cash']) && ((string)$ticket['status'] === 'FOR_TREASURY' || ((string)$ticket['status'] === 'PAID' && (int)($ticket['rel_n'] ?? 0) > 0))) return true;
    return $a['department'] !== '' && (string)$ticket['department'] === $a['department'];
}

function ap_files($conn, $ticketId) {
    return ap_rows($conn, 'SELECT * FROM acc_payment_ticket_files WHERE ticket_id=? ORDER BY id', 'i', (int)$ticketId);
}

function ap_file($conn, $fileId) {
    $rows = ap_rows($conn, 'SELECT * FROM acc_payment_ticket_files WHERE id=? LIMIT 1', 'i', (int)$fileId);
    return $rows[0] ?? null;
}

function ap_logs($conn, $ticketId) {
    return ap_rows($conn, 'SELECT * FROM acc_payment_ticket_logs WHERE ticket_id=? ORDER BY id', 'i', (int)$ticketId);
}

/** Accounting users that can hold a ticket (Assign dropdown + Handler filter). */
function ap_handlers($conn) {
    return ap_rows($conn, "SELECT id,full_name,email FROM users WHERE UPPER(department)='ACCOUNTING' AND UPPER(role) IN ('STAFF','MANAGER','TC') AND UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' ORDER BY full_name,email");
}

function ap_log($conn, array $t, array $a, $action, $details, $old, $new) {
    ap_exec($conn,
        'INSERT INTO acc_payment_ticket_logs (ticket_id,ticket_no,action,details,old_status,new_status,updated_by,updated_by_email,role,department) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$t['id'], $t['ticket_no'], $action, $details, $old, $new, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

/** Runs $fn in one transaction; on failure rolls back and removes files saved for it. */
function ap_tx($conn, callable $fn, array $paths = []) {
    mysqli_begin_transaction($conn);
    try {
        $out = $fn();
        mysqli_commit($conn);
        return $out;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        ap_unlink($paths);
        if ($e instanceof InvalidArgumentException) throw $e;
        error_log('Accounting payments: ' . $e->getMessage());
        throw new RuntimeException('The payment request could not be saved. Please try again.');
    }
}

function ap_unlink(array $paths) {
    foreach ($paths as $p) @unlink(__DIR__ . '/../' . $p);
}

/** Next ACC-YYYY-NNNN; the upsert row lock keeps two creates from sharing a number. Call inside ap_tx. */
function ap_next_no($conn) {
    $year = (int)date('Y');
    ap_exec($conn, 'INSERT INTO acc_payment_ticket_seq (year,last_no) VALUES (?,1) ON DUPLICATE KEY UPDATE last_no=last_no+1', 'i', $year);
    $row = ap_rows($conn, 'SELECT last_no FROM acc_payment_ticket_seq WHERE year=?', 'i', $year)[0] ?? null;
    if (!$row) throw new RuntimeException('Ticket number sequence failed.');
    return sprintf('ACC-%d-%04d', $year, (int)$row['last_no']);
}

/** Amount as a DECIMAL string (never float): > 0 and <= 999,999,999,999.99. */
function ap_amount($raw) {
    $s = str_replace(',', '', trim((string)$raw));
    if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $s) || !preg_match('/[1-9]/', $s)) throw new InvalidArgumentException('Enter an amount greater than 0 (up to 2 decimals).');
    return $s;
}

/** Validates the request form fields shared by create and resubmit. */
function ap_clean_input(array $in) {
    $payee = trim((string)($in['payee'] ?? ''));
    if (mb_strlen($payee) < 2 || mb_strlen($payee) > 180) throw new InvalidArgumentException('Enter the payee (2 to 180 characters).');
    $purpose = trim((string)($in['purpose'] ?? ''));
    if (mb_strlen($purpose) < 3 || mb_strlen($purpose) > 5000) throw new InvalidArgumentException('Enter the purpose (3 to 5000 characters).');
    $due = trim((string)($in['due_date'] ?? ''));
    if ($due !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $due);
        if (!$d || $d->format('Y-m-d') !== $due) throw new InvalidArgumentException('Enter a valid due date.');
    }
    $costRef = trim((string)($in['cost_ref'] ?? ''));
    if (mb_strlen($costRef) > 120) throw new InvalidArgumentException('Cost reference is too long (max 120 characters).');
    $email = trim((string)($in['supplier_email'] ?? ''));
    if ($email !== '' && (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new InvalidArgumentException('Enter a valid supplier email.');
    return ['payee' => $payee, 'amount' => ap_amount($in['amount'] ?? ''), 'purpose' => $purpose, 'due_date' => $due === '' ? null : $due, 'cost_ref' => $costRef === '' ? null : $costRef,
        'supplier_email' => $email === '' ? null : $email, 'needs_2307' => empty($in['needs_2307']) ? 0 : 1];
}

/** Saves up to 5 uploads from a multi-file input ($_FILES['files']) into private storage. First file gets $mainType.
    Returns [['path','original_name','mime','size','doc_type'], ...]. Caller must ap_unlink() the paths if the DB write fails. */
function ap_store_files($upload, $required, $mainType = 'SUPPORTING', $max = 5, $folder = 'accounting_payments', $allowed = ['pdf', 'jpg', 'jpeg', 'png']) {
    $list = [];
    if (is_array($upload) && isset($upload['name'])) {
        foreach ((array)$upload['name'] as $i => $name) {
            $err = intval(((array)$upload['error'])[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE || trim((string)$name) === '') continue;
            $list[] = ['name' => $name, 'tmp_name' => ((array)$upload['tmp_name'])[$i] ?? '', 'size' => ((array)$upload['size'])[$i] ?? 0, 'error' => $err];
        }
    }
    if (!$list && $required) throw new InvalidArgumentException('Attach the invoice or quotation (PDF, JPG or PNG).');
    if (count($list) > $max) throw new InvalidArgumentException('Attach at most ' . $max . ' files.');
    $saved = [];
    try {
        foreach ($list as $i => $f) {
            $meta = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], 'File ' . ($i + 1));
            if (!$meta) continue;
            if (!in_array($meta['extension'], $allowed, true)) {
                $up = array_map('strtoupper', array_values(array_diff($allowed, ['jpeg'])));
                $last = array_pop($up);
                throw new InvalidArgumentException('Files must be ' . ($up ? implode(', ', $up) . ' or ' : '') . $last . '.');
            }
            $relative = 'private_storage/' . $folder . '/' . date('Y') . '/' . date('m');
            $dir = __DIR__ . '/../' . $relative;
            ordesk_ensure_upload_dir($dir);
            $stored = bin2hex(random_bytes(18)) . '.' . $meta['extension'];
            if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $stored)) throw new RuntimeException('Unable to save the uploaded file.');
            $saved[] = ['path' => $relative . '/' . $stored, 'original_name' => mb_substr($meta['original_name'], 0, 255), 'mime' => $meta['mime'], 'size' => $meta['size'], 'doc_type' => $i === 0 ? $mainType : 'SUPPORTING'];
        }
    } catch (Throwable $e) {
        ap_unlink(array_column($saved, 'path'));
        if ($e instanceof InvalidArgumentException) throw $e;
        // upload.php throws plain Exception with a user-safe message (type/size/content).
        if (get_class($e) === 'Exception') throw new InvalidArgumentException($e->getMessage());
        error_log('Accounting payments upload: ' . $e->getMessage());
        throw new RuntimeException('Unable to save the uploaded file.');
    }
    if (!$saved && $required) throw new InvalidArgumentException('Attach the invoice or quotation (PDF, JPG or PNG).');
    return $saved;
}

function ap_insert_files($conn, $ticketId, array $saved, array $a) {
    foreach ($saved as $f) {
        ap_exec($conn, 'INSERT INTO acc_payment_ticket_files (ticket_id,stored_path,original_name,mime,size,doc_type,uploaded_by) VALUES (?,?,?,?,?,?,?)',
            'isssisi', (int)$ticketId, $f['path'], $f['original_name'], $f['mime'], (int)$f['size'], $f['doc_type'], $a['user_id']);
    }
}

/** New request. $in: payee, amount, purpose, due_date, cost_ref, doc_type (INVOICE|QUOTATION); $upload = $_FILES['files']. Returns new id. */
function ap_create($conn, array $a, array $in, $upload) {
    if (!$a['can_request']) throw new InvalidArgumentException('Your account cannot submit payment requests.');
    if ($a['department'] === '') throw new InvalidArgumentException('Your account has no department. Ask System Admin to set it first.');
    $v = ap_clean_input($in);
    $mainType = strtoupper((string)($in['doc_type'] ?? '')) === 'QUOTATION' ? 'QUOTATION' : 'INVOICE';
    $saved = ap_store_files($upload, true, $mainType);
    return ap_tx($conn, function () use ($conn, $a, $v, $saved) {
        $no = ap_next_no($conn);
        ap_exec($conn,
            "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES (?,'SUBMITTED',?,?,?,?,?,?,?,?,?)",
            'sssssssiss', $no, $v['payee'], $v['amount'], $v['purpose'], $v['due_date'], $v['cost_ref'], $a['department'], $a['user_id'], $a['email'], $a['name']);
        $id = (int)mysqli_insert_id($conn);
        ap_save_notice_fields($conn, $id, $v);
        ap_insert_files($conn, $id, $saved, $a);
        ap_log($conn, ['id' => $id, 'ticket_no' => $no], $a, 'CREATE', $v['payee'] . ' - PHP ' . $v['amount'] . ' (' . count($saved) . ' file(s))', null, 'SUBMITTED');
        return $id;
    }, array_column($saved, 'path'));
}

/** Status moves. Actions: START_REVIEW, RETURN (remarks required), APPROVE, CANCEL.
    V2.1017: paying is ap_add_release (Accounting) + ap_release_paid (Cash Management); the last paid release completes the ticket.
    Returns the new status. */
function ap_transition($conn, array $a, $id, $action, $remarks = '', array $extra = []) {
    $map = [
        'START_REVIEW' => [['SUBMITTED'], 'IN_REVIEW'],
        'RETURN' => [['SUBMITTED', 'IN_REVIEW'], 'RETURNED'],
        'APPROVE' => [['IN_REVIEW'], 'APPROVED'],
        'CANCEL' => [['SUBMITTED', 'IN_REVIEW', 'RETURNED', 'APPROVED'], 'CANCELLED'],
    ];
    $action = strtoupper((string)$action);
    if (!isset($map[$action])) throw new InvalidArgumentException('Unknown action.');
    $t = ap_get($conn, $id);
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    [$from, $to] = $map[$action];
    if ($action !== 'CANCEL' && (int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    if (!$a['is_staff']) {
        // Only the creator may cancel as requester, and only before Accounting picks it up again.
        if ($action !== 'CANCEL' || !$a['can_request'] || (int)$t['created_by'] !== $a['user_id']) throw new InvalidArgumentException('Only Accounting can do this.');
        $from = ['SUBMITTED', 'RETURNED'];
    }
    if ($action === 'APPROVE') {
        if (!$a['is_acc_approver'] && !$a['is_admin']) throw new InvalidArgumentException('Only the Accounting TC or manager can approve.');
        if (ap_needs_lgt($t)) throw new InvalidArgumentException('This request needs LGT approval first.');
    }
    $old = (string)$t['status'];
    if (!in_array($old, $from, true)) throw new InvalidArgumentException('This request cannot be changed from its current status.');
    $remarks = trim((string)$remarks);
    if (mb_strlen($remarks) > 5000) throw new InvalidArgumentException('Remarks are too long (max 5000 characters).');
    if ($action === 'RETURN' && $remarks === '') throw new InvalidArgumentException('Add a remark explaining what needs to be corrected.');

    $set = 'status=?, last_remarks=?';
    $types = 'ss';
    $params = [$to, $remarks !== '' ? $remarks : $t['last_remarks']];
    $details = $remarks;
    if ($action === 'START_REVIEW') {
        $set .= ', handler_id=COALESCE(handler_id,?), handler_email=COALESCE(handler_email,?)';
        $types .= 'is'; array_push($params, $a['user_id'], $a['email']);
    } elseif ($action === 'APPROVE') {
        $set .= ', approved_by=?, approved_at=NOW()';
        $types .= 'i'; $params[] = $a['user_id'];
    }
    $types .= 'is'; array_push($params, (int)$id, $old);

    ap_tx($conn, function () use ($conn, $a, $t, $set, $types, $params, $action, $details, $old, $to) {
        // WHERE status=? stops two users from moving the same ticket twice.
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET $set WHERE id=? AND status=?", $types, ...$params) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, $action, $details, $old, $to);
    });
    return $to;
}

/** V2.1017 release rows of one ticket, by release_no ([] before the migration). */
function ap_releases($conn, $ticketId) {
    return ap_releases_ready($conn) ? ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE ticket_id=? ORDER BY release_no', 'i', (int)$ticketId) : [];
}

/** Pesos DECIMAL string -> integer centavos, so money sums are compared exactly. */
function ap_centavos($v) {
    return (int)round((float)$v * 100);
}

/** Accounting (staff/admin, not the submitter) sends a release (max 5, total <= ticket amount) to Cash Management.
    First release moves APPROVED -> FOR_TREASURY. Returns the release number. */
function ap_add_release($conn, array $a, $id, $amount) {
    if (!ap_releases_ready($conn)) throw new InvalidArgumentException('Cash Management releases are not installed yet.');
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can do this.');
    $amt = ap_amount($amount);
    $t = ap_get($conn, $id);
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    if ((int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    return ap_tx($conn, function () use ($conn, $a, $id, $amt) {
        // Ticket row lock first: two clicks cannot both pass the count/sum check.
        $t = ap_rows($conn, 'SELECT * FROM acc_payment_tickets WHERE id=? FOR UPDATE', 'i', (int)$id)[0] ?? null;
        $old = (string)($t['status'] ?? '');
        if (!in_array($old, ['APPROVED', 'FOR_TREASURY'], true)) throw new InvalidArgumentException('This request cannot be changed from its current status.');
        $s = ap_rows($conn, 'SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM acc_payment_releases WHERE ticket_id=?', 'i', (int)$id)[0];
        if ((int)$s['n'] >= 5) throw new InvalidArgumentException('A request can have at most 5 releases.');
        if (ap_centavos($s['total']) + ap_centavos($amt) > ap_centavos($t['amount'])) throw new InvalidArgumentException('Releases cannot exceed the request amount.');
        $no = (int)$s['n'] + 1;
        ap_exec($conn, "INSERT INTO acc_payment_releases (ticket_id,release_no,amount,status,sent_by,sent_at) VALUES (?,?,?,'SENT',?,NOW())", 'iisi', (int)$id, $no, $amt, $a['user_id']);
        if ($old === 'APPROVED' && ap_exec($conn, "UPDATE acc_payment_tickets SET status='FOR_TREASURY' WHERE id=? AND status='APPROVED'", 'i', (int)$id) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, $old === 'APPROVED' ? 'SEND_TREASURY' : 'ADD_RELEASE', 'Release #' . $no . ' (PHP ' . number_format((float)$amt, 2) . ') sent to Cash Management.', $old, 'FOR_TREASURY');
        return $no;
    });
}

/** Cash Management (or admin, not the submitter) marks a SENT release paid with the NetSuite control number.
    When the paid releases add up to the ticket amount the ticket becomes PAID (Complete) in the same transaction.
    Returns 'PAID' | 'FOR_TREASURY'. Caller sends ap_send_notice() after a PAID result (outside the transaction). */
function ap_release_paid($conn, array $a, $releaseId, $ctrlNo) {
    if (!ap_releases_ready($conn)) throw new InvalidArgumentException('Cash Management releases are not installed yet.');
    if (empty($a['is_cash']) && !$a['is_admin']) throw new InvalidArgumentException('Only Cash Management can do this.');
    $ctrl = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string)$ctrlNo));
    if ($ctrl === '' || mb_strlen($ctrl) > 80) throw new InvalidArgumentException('Enter the NetSuite control number (max 80 characters).');
    $r = ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE id=? LIMIT 1', 'i', (int)$releaseId)[0] ?? null;
    $t = ($r && $r['ticket_id'] !== null) ? ap_get($conn, $r['ticket_id']) : null; // LGT releases (ticket_id NULL) are paid via ca_release_paid
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    if ((int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    return ap_tx($conn, function () use ($conn, $a, $r, $ctrl) {
        $t = ap_rows($conn, 'SELECT * FROM acc_payment_tickets WHERE id=? FOR UPDATE', 'i', (int)$r['ticket_id'])[0] ?? null;
        if (!$t || (string)$t['status'] !== 'FOR_TREASURY') throw new InvalidArgumentException('This request cannot be changed from its current status.');
        if (ap_exec($conn, "UPDATE acc_payment_releases SET status='RELEASED', released_by=?, released_at=CURDATE(), release_ref=? WHERE id=? AND status='SENT'", 'isi', $a['user_id'], $ctrl, (int)$r['id']) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, 'RELEASE_PAID', 'Release #' . (int)$r['release_no'] . ' (PHP ' . number_format((float)$r['amount'], 2) . ') paid, NetSuite control no. ' . $ctrl . '.', 'FOR_TREASURY', 'FOR_TREASURY');
        $paid = ap_rows($conn, "SELECT COALESCE(SUM(amount),0) s FROM acc_payment_releases WHERE ticket_id=? AND status='RELEASED'", 'i', (int)$t['id'])[0]['s'];
        if (ap_centavos($paid) !== ap_centavos($t['amount'])) return 'FOR_TREASURY';
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET status='PAID', paid_at=CURDATE(), paid_by=?, netsuite_ref=? WHERE id=? AND status='FOR_TREASURY'", 'isi', $a['user_id'], $ctrl, (int)$t['id']) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, 'COMPLETE', 'All releases paid. Request complete.', 'FOR_TREASURY', 'PAID');
        return 'PAID';
    });
}

/** Cash Management tab: FOR_TREASURY + PAID-with-releases tickets, newest first, each with 'releases'. Staff/admin/CEO/Cash Management only. */
function ap_treasury_list($conn, array $a) {
    if (!ap_releases_ready($conn) || (!$a['is_staff'] && !$a['is_ceo'] && empty($a['is_cash']))) return [];
    // shortcut: newest 500 only, add paging if the Cash Management list grows past that
    $rows = ap_rows($conn, "SELECT * FROM acc_payment_tickets t WHERE t.status='FOR_TREASURY' OR (t.status='PAID' AND EXISTS (SELECT 1 FROM acc_payment_releases r WHERE r.ticket_id=t.id)) ORDER BY t.id DESC LIMIT 500");
    $map = [];
    if ($rows) {
        $ids = array_map('intval', array_column($rows, 'id'));
        foreach (ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE ticket_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY ticket_id, release_no', str_repeat('i', count($ids)), ...$ids) as $r) $map[(int)$r['ticket_id']][] = $r;
    }
    foreach ($rows as &$t) $t['releases'] = $map[(int)$t['id']] ?? [];
    unset($t);
    return $rows;
}

/** Requester fixes a RETURNED request (same fields as create) and may add files; goes back to SUBMITTED. Old files are kept. */
function ap_resubmit($conn, array $a, $id, array $in, $upload) {
    $t = ap_get($conn, $id);
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    if (!$a['can_request'] || (!$a['is_admin'] && (string)$t['department'] !== $a['department'])) throw new InvalidArgumentException('Only the requesting department can resubmit this request.');
    if ((string)$t['status'] !== 'RETURNED') throw new InvalidArgumentException('Only returned requests can be resubmitted.');
    $v = ap_clean_input($in);
    $saved = ap_store_files($upload, false);
    ap_tx($conn, function () use ($conn, $a, $t, $v, $saved) {
        $n = ap_exec($conn, "UPDATE acc_payment_tickets SET status='SUBMITTED', payee=?, amount=?, purpose=?, due_date=?, cost_ref=? WHERE id=? AND status='RETURNED'",
            'sssssi', $v['payee'], $v['amount'], $v['purpose'], $v['due_date'], $v['cost_ref'], (int)$t['id']);
        if ($n < 1) throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        ap_save_notice_fields($conn, $t['id'], $v);
        ap_insert_files($conn, $t['id'], $saved, $a);
        ap_log($conn, $t, $a, 'RESUBMIT', 'Resubmitted' . ($saved ? ' with ' . count($saved) . ' new file(s)' : ''), 'RETURNED', 'SUBMITTED');
    }, array_column($saved, 'path'));
}

/** Accounting sets the handler: an active Accounting user, or the actor ("Assign to me", covers System Admin). */
function ap_assign($conn, array $a, $id, $handlerId) {
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can assign requests.');
    $t = ap_get($conn, $id);
    if (!$t) throw new InvalidArgumentException('Payment request not found.');
    if ((int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    if (ap_is_final($t['status'])) throw new InvalidArgumentException('This request is closed and can no longer be changed.');
    $handlerId = (int)$handlerId;
    $email = null;
    if ($handlerId === $a['user_id']) {
        $email = $a['email'];
    } else {
        foreach (ap_handlers($conn) as $u) if ((int)$u['id'] === $handlerId) $email = (string)$u['email'];
        if ($email === null) throw new InvalidArgumentException('Choose an Accounting user as handler.');
    }
    if ((int)$t['handler_id'] === $handlerId) throw new InvalidArgumentException('This request is already assigned to that user.');
    ap_tx($conn, function () use ($conn, $a, $t, $handlerId, $email) {
        $n = ap_exec($conn, 'UPDATE acc_payment_tickets SET handler_id=?, handler_email=? WHERE id=? AND status=?', 'isis', $handlerId, $email, (int)$t['id'], $t['status']);
        if ($n < 1) throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        ap_log($conn, $t, $a, 'ASSIGN', 'Handler: ' . $email, $t['status'], $t['status']);
    });
}

/** Accounting note on any request; also shown as the latest remark. */
function ap_remark($conn, array $a, $id, $remarks) {
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can add remarks.');
    $t = ap_get($conn, $id);
    if (!$t) throw new InvalidArgumentException('Payment request not found.');
    if (ap_is_final($t['status'])) throw new InvalidArgumentException('This request is closed and can no longer be changed.');
    $remarks = trim((string)$remarks);
    if ($remarks === '' || mb_strlen($remarks) > 5000) throw new InvalidArgumentException('Enter a remark (max 5000 characters).');
    ap_tx($conn, function () use ($conn, $a, $t, $remarks) {
        ap_exec($conn, 'UPDATE acc_payment_tickets SET last_remarks=? WHERE id=?', 'si', $remarks, (int)$t['id']);
        ap_log($conn, $t, $a, 'REMARK', $remarks, $t['status'], $t['status']);
    });
}

/** Supplier notice schema (V2.954) present? Page and helpers work before the SQL is imported. */
function ap_notice_ready($conn) {
    $c = mysqli_query($conn, "SHOW COLUMNS FROM acc_payment_tickets LIKE 'supplier_email'");
    $t = mysqli_query($conn, "SHOW TABLES LIKE 'acc_supplier_notices'");
    return $c && mysqli_num_rows($c) > 0 && $t && mysqli_num_rows($t) > 0;
}

/** Amount (2-decimal DECIMAL string) >= limit, compared in integer centavos. */
function ap_needs_lgt(array $t) {
    return (int)round((float)$t['amount'] * 100) >= ORDESK_PAYMENT_LGT_LIMIT * 100;
}

/** V2.1007 ceo_approval_id column present? No static cache (same as ap_notice_ready). */
function ap_lgt_ready($conn) {
    $t = mysqli_query($conn, "SHOW TABLES LIKE 'acc_payment_tickets'");
    if (!$t || mysqli_num_rows($t) === 0) return false;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM acc_payment_tickets LIKE 'ceo_approval_id'");
    return $c && mysqli_num_rows($c) > 0;
}

/** V2.1017 acc_payment_releases table present? No static cache (same as ap_lgt_ready). */
function ap_releases_ready($conn) {
    $t = mysqli_query($conn, "SHOW TABLES LIKE 'acc_payment_releases'");
    return $t && mysqli_num_rows($t) > 0;
}

/** V2.1018 releases can belong to an LGT request (ceo_approval_id column present). No static cache. */
function ap_releases_ca_ready($conn) {
    if (!ap_releases_ready($conn)) return false;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM acc_payment_releases LIKE 'ceo_approval_id'");
    return $c && mysqli_num_rows($c) > 0;
}

/** Payment ticket linked to an LGT (ceo_approvals) row, or null. */
function ap_lgt_link($conn, $caId) {
    if (!ap_lgt_ready($conn)) return null;
    $rows = ap_rows($conn, 'SELECT * FROM acc_payment_tickets WHERE ceo_approval_id=? LIMIT 1', 'i', (int)$caId);
    return $rows[0] ?? null;
}

/** Accounting (any staff, not the submitter) sends an IN_REVIEW ticket to LGT: creates one PENDING ceo_approvals row and moves the ticket to FOR_LGT.
    Returns the LGT display number (LGT-00N). */
function ap_send_lgt($conn, array $a, $id) {
    require_once __DIR__ . '/ceo_approvals.php'; // lazy: live_notifications.php cannot load ca_* at top level
    if (!ca_ready($conn) || !ap_lgt_ready($conn)) throw new InvalidArgumentException('LGT link is not installed yet.');
    $t = ap_get($conn, $id);
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can do this.');
    if ((int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    if ((string)$t['status'] !== 'IN_REVIEW') throw new InvalidArgumentException('This request cannot be changed from its current status.');
    $dept = strtoupper(trim((string)$t['department']));
    $valid = array_merge(...array_values(ca_picker_groups()));
    $head = 'Payment request ' . $t['ticket_no'] . ' from Accounting: payee ' . $t['payee'] . ', PHP ' . number_format((float)$t['amount'], 2)
        . ($t['due_date'] ? ', due ' . date('M j, Y', strtotime($t['due_date'])) : '') . ', requested by ' . ($dept !== '' ? $dept : 'a department') . '. Purpose: ';
    $c = ca_clean_input([
        'description' => $head . mb_substr((string)$t['purpose'], 0, max(0, 5000 - mb_strlen($head))),
        'request_type' => 'OTHER', 'request_type_other' => 'Payment request', 'payee' => (string)$t['payee'], 'date_needed' => max((string)$t['due_date'], date('Y-m-d')),
        'has_budget' => 1, 'budget_amount' => (string)$t['amount'],
        // John 2026-12-09: ACCOUNTING is the LGT receiver; the ticket's department is the requesting section
        'involved_1' => in_array($dept, $valid, true) && $dept !== 'ACCOUNTING' ? $dept : 'CASH MANAGEMENT', 'involved_2' => ['ACCOUNTING'],
    ]);
    $ca = ca_actor();
    $ca['department'] = 'ACCOUNTING';
    $ca['group'] = 'FINANCE';
    return ap_tx($conn, function () use ($conn, $a, $t, $c, $ca) {
        $caId = ca_insert_request($conn, $ca, $c, null);
        $lgt = ca_display_no(ap_rows($conn, 'SELECT approval_no FROM ceo_approvals WHERE id=?', 'i', $caId)[0]['approval_no'] ?? '');
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET status='FOR_LGT', ceo_approval_id=? WHERE id=? AND status='IN_REVIEW'", 'ii', $caId, (int)$t['id']) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, 'SEND_LGT', 'Sent to LGT as ' . $lgt, 'IN_REVIEW', 'FOR_LGT');
        return $lgt;
    });
}

/** Called by ca_decide INSIDE its transaction (no own tx). LGT APPROVED -> ticket APPROVED + involved rows DONE; DECLINED -> RETURNED. */
function ap_lgt_sync($conn, array $caRow, $newStatus, $comment, array $caActor) {
    $t = ap_lgt_link($conn, (int)$caRow['id']);
    if (!$t || !in_array($newStatus, ['APPROVED', 'DECLINED'], true)) return;
    $comment = trim((string)$comment);
    $lgt = ca_display_no($caRow['approval_no']);
    if ($newStatus === 'APPROVED') {
        $n = ap_exec($conn, "UPDATE acc_payment_tickets SET status='APPROVED', approved_by=?, approved_at=NOW(), last_remarks=? WHERE id=? AND status='FOR_LGT'",
            'isi', $caActor['user_id'], $comment !== '' ? 'LGT: ' . $comment : 'Approved by LGT.', (int)$t['id']);
        if ($n < 1) throw new InvalidArgumentException(CA_STALE);
        ap_exec($conn, "UPDATE ceo_approval_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW() WHERE approval_id=? AND status='OPEN'",
            'isi', $caActor['user_id'], 'Closed by the payment request ' . $t['ticket_no'] . '.', (int)$caRow['id']);
        ap_log($conn, $t, $caActor, 'LGT_APPROVED', 'Approved by LGT (' . $lgt . ')' . ($comment !== '' ? ': ' . $comment : '.'), 'FOR_LGT', 'APPROVED');
    } else {
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET status='RETURNED', last_remarks=? WHERE id=? AND status='FOR_LGT'", 'si', 'LGT: ' . $comment, (int)$t['id']) < 1) {
            throw new InvalidArgumentException(CA_STALE);
        }
        ap_log($conn, $t, $caActor, 'LGT_DECLINED', 'Declined by LGT (' . $lgt . '): ' . $comment, 'FOR_LGT', 'RETURNED');
    }
}

/** V2.1047 log_approval_id column present? No static cache (same as ap_notice_ready). */
function ap_log_ready($conn) {
    $t = mysqli_query($conn, "SHOW TABLES LIKE 'acc_payment_tickets'");
    if (!$t || mysqli_num_rows($t) === 0) return false;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM acc_payment_tickets LIKE 'log_approval_id'");
    return $c && mysqli_num_rows($c) > 0;
}

/** V2.1047 releases can belong to a LOG request (log_approval_id column present). No static cache. */
function ap_releases_log_ready($conn) {
    if (!ap_releases_ready($conn)) return false;
    $c = mysqli_query($conn, "SHOW COLUMNS FROM acc_payment_releases LIKE 'log_approval_id'");
    return $c && mysqli_num_rows($c) > 0;
}

/** Payment ticket linked to a LOG (log_approvals) row, or null. */
function ap_log_link($conn, $caId) {
    if (!ap_log_ready($conn)) return null;
    $rows = ap_rows($conn, 'SELECT * FROM acc_payment_tickets WHERE log_approval_id=? LIMIT 1', 'i', (int)$caId);
    return $rows[0] ?? null;
}

/** Accounting (any staff, not the submitter) sends an IN_REVIEW ticket to LOG: creates one PENDING log_approvals row and moves the ticket to FOR_LOG.
    Returns the LOG display number (LOG-00N). */
function ap_send_log($conn, array $a, $id) {
    require_once __DIR__ . '/log_approvals.php'; // lazy: live_notifications.php cannot load loa_* at top level
    if (!loa_ready($conn) || !ap_log_ready($conn)) throw new InvalidArgumentException('LOG link is not installed yet.');
    $t = ap_get($conn, $id);
    if (!ap_can_view($t, $a)) throw new InvalidArgumentException('Payment request not found.');
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can do this.');
    if ((int)$t['created_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    if ((string)$t['status'] !== 'IN_REVIEW') throw new InvalidArgumentException('This request cannot be changed from its current status.');
    $dept = strtoupper(trim((string)$t['department']));
    $valid = array_merge(...array_values(loa_picker_groups()));
    $head = 'Payment request ' . $t['ticket_no'] . ' from Accounting: payee ' . $t['payee'] . ', PHP ' . number_format((float)$t['amount'], 2)
        . ($t['due_date'] ? ', due ' . date('M j, Y', strtotime($t['due_date'])) : '') . ', requested by ' . ($dept !== '' ? $dept : 'a department') . '. Purpose: ';
    $c = loa_clean_input([
        'description' => $head . mb_substr((string)$t['purpose'], 0, max(0, 5000 - mb_strlen($head))),
        'request_type' => 'OTHER', 'request_type_other' => 'Payment request', 'payee' => (string)$t['payee'], 'date_needed' => max((string)$t['due_date'], date('Y-m-d')),
        'has_budget' => 1, 'budget_amount' => (string)$t['amount'],
        // John 2026-12-09: ACCOUNTING is the LOG receiver; the ticket's department is the requesting section
        'involved_1' => in_array($dept, $valid, true) && $dept !== 'ACCOUNTING' ? $dept : 'CASH MANAGEMENT', 'involved_2' => ['ACCOUNTING'],
    ]);
    $ca = loa_actor();
    $ca['department'] = 'ACCOUNTING';
    $ca['group'] = 'FINANCE';
    return ap_tx($conn, function () use ($conn, $a, $t, $c, $ca) {
        $caId = loa_insert_request($conn, $ca, $c, null);
        $lgt = loa_display_no(ap_rows($conn, 'SELECT approval_no FROM log_approvals WHERE id=?', 'i', $caId)[0]['approval_no'] ?? '');
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET status='FOR_LOG', log_approval_id=? WHERE id=? AND status='IN_REVIEW'", 'ii', $caId, (int)$t['id']) < 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        ap_log($conn, $t, $a, 'SEND_LOG', 'Sent to LOG as ' . $lgt, 'IN_REVIEW', 'FOR_LOG');
        return $lgt;
    });
}

/** Called by loa_decide INSIDE its transaction (no own tx). LOG APPROVED -> ticket APPROVED + involved rows DONE; DECLINED -> RETURNED. */
function ap_log_sync($conn, array $caRow, $newStatus, $comment, array $caActor) {
    $t = ap_log_link($conn, (int)$caRow['id']);
    if (!$t || !in_array($newStatus, ['APPROVED', 'DECLINED'], true)) return;
    $comment = trim((string)$comment);
    $lgt = loa_display_no($caRow['approval_no']);
    if ($newStatus === 'APPROVED') {
        $n = ap_exec($conn, "UPDATE acc_payment_tickets SET status='APPROVED', approved_by=?, approved_at=NOW(), last_remarks=? WHERE id=? AND status='FOR_LOG'",
            'isi', $caActor['user_id'], $comment !== '' ? 'LOG: ' . $comment : 'Approved by LOG.', (int)$t['id']);
        if ($n < 1) throw new InvalidArgumentException(LOA_STALE);
        ap_exec($conn, "UPDATE log_approval_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW() WHERE approval_id=? AND status='OPEN'",
            'isi', $caActor['user_id'], 'Closed by the payment request ' . $t['ticket_no'] . '.', (int)$caRow['id']);
        ap_log($conn, $t, $caActor, 'LOG_APPROVED', 'Approved by LOG (' . $lgt . ')' . ($comment !== '' ? ': ' . $comment : '.'), 'FOR_LOG', 'APPROVED');
    } else {
        if (ap_exec($conn, "UPDATE acc_payment_tickets SET status='RETURNED', last_remarks=? WHERE id=? AND status='FOR_LOG'", 'si', 'LOG: ' . $comment, (int)$t['id']) < 1) {
            throw new InvalidArgumentException(LOA_STALE);
        }
        ap_log($conn, $t, $caActor, 'LOG_DECLINED', 'Declined by LOG (' . $lgt . '): ' . $comment, 'FOR_LOG', 'RETURNED');
    }
}

/** Call inside ap_tx after the ticket row exists. */
function ap_save_notice_fields($conn, $id, array $v) {
    if (ap_notice_ready($conn)) ap_exec($conn, 'UPDATE acc_payment_tickets SET supplier_email=?, needs_2307=? WHERE id=?', 'sii', $v['supplier_email'], $v['needs_2307'], (int)$id);
}

/** Staff attach the BIR 2307 ($upload = $_FILES['files']); if a held notice is waiting it is sent now. Returns ap_send_notice() result or ''. */
function ap_add_2307($conn, array $a, $id, $upload) {
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can attach the BIR 2307.');
    $t = ap_get($conn, $id);
    if (!$t) throw new InvalidArgumentException('Payment request not found.');
    if ((string)$t['status'] === 'CANCELLED') throw new InvalidArgumentException('This request is closed and can no longer be changed.');
    $saved = ap_store_files($upload, true, 'BIR_2307');
    ap_tx($conn, function () use ($conn, $a, $t, $saved) {
        ap_insert_files($conn, $t['id'], $saved, $a);
        ap_log($conn, $t, $a, 'FILE_ADD', 'BIR 2307: ' . $saved[0]['original_name'], $t['status'], $t['status']);
    }, array_column($saved, 'path'));
    $last = ap_notice_ready($conn) ? (ap_rows($conn, 'SELECT status FROM acc_supplier_notices WHERE ticket_id=? ORDER BY id DESC LIMIT 1', 'i', (int)$id)[0]['status'] ?? '') : '';
    return $last === 'HELD' ? ap_send_notice($conn, $a, $id) : '';
}

/** Emails the supplier after PAID is committed (never call inside ap_tx). Returns NONE | OFF | HELD | SENT | FAILED.
    Only the BIR_2307 file is attached. Failure never changes the ticket. */
function ap_send_notice($conn, array $a, $id) {
    $t = ap_get($conn, $id);
    if (!$t || !ap_notice_ready($conn) || (string)$t['status'] !== 'PAID' || trim((string)$t['supplier_email']) === '') return 'NONE';
    if ((string)ordesk_env('ORDESK_ACC_MAIL_ENABLED', '0') !== '1') return 'OFF';
    $file = null;
    if ((int)$t['needs_2307'] === 1) {
        $file = ap_rows($conn, "SELECT * FROM acc_payment_ticket_files WHERE ticket_id=? AND doc_type='BIR_2307' ORDER BY id DESC LIMIT 1", 'i', (int)$id)[0] ?? null;
    }
    $status = 'SENT'; $reason = null;
    if ((int)$t['needs_2307'] === 1 && !$file) {
        $status = 'HELD'; $reason = '2307 missing';
    } else {
        try {
            require_once __DIR__ . '/mail.php';
            $path = $file ? __DIR__ . '/../' . $file['stored_path'] : '';
            if ($file && !is_file($path)) throw new RuntimeException('Attachment missing.');
            $body = "Hello,\n\nPayment for " . $t['ticket_no'] . " has been released.\nPayee: " . $t['payee'] . "\nAmount: PHP " . number_format((float)$t['amount'], 2)
                . "\nPaid date: " . $t['paid_at'] . (trim((string)$t['disbursement_ref']) !== '' ? "\nDisbursement reference: " . $t['disbursement_ref'] : '')
                . ($file ? "\n\nPlease find BIR Form 2307 attached." : '') . "\n\nThank you.\nORDESK Accounting";
            ordesk_smtp_send($t['supplier_email'], 'Payment released - ' . $t['ticket_no'], $body, $file ? [[$path, (string)$file['original_name']]] : []);
        } catch (Throwable $e) {
            error_log('[ORDESK][acc_notice] send_failed ticket_id=' . (int)$id . ' type=' . get_class($e));
            $status = 'FAILED'; $reason = 'Send error';
        }
    }
    $fileId = $file && $status === 'SENT' ? (int)$file['id'] : null;
    ap_exec($conn, 'INSERT INTO acc_supplier_notices (ticket_id,to_email,status,reason,attachment_file_id,sent_by) VALUES (?,?,?,?,?,?)',
        'isssii', (int)$id, $t['supplier_email'], $status, $reason, $fileId, $a['user_id']);
    return $status;
}

/** Staff resend; one attempt per 10 minutes. Returns ap_send_notice() result. */
function ap_resend_notice($conn, array $a, $id) {
    if (!$a['is_staff']) throw new InvalidArgumentException('Only Accounting can resend the notice.');
    if (!ap_notice_ready($conn)) throw new InvalidArgumentException('Supplier notices are not available yet.');
    if (ap_rows($conn, 'SELECT id FROM acc_supplier_notices WHERE ticket_id=? AND created_at>DATE_SUB(NOW(), INTERVAL 10 MINUTE) LIMIT 1', 'i', (int)$id)) {
        throw new InvalidArgumentException('Please wait 10 minutes before resending.');
    }
    return ap_send_notice($conn, $a, $id);
}

/** One-line status for the detail page ('' when the ticket is not PAID or schema is missing). */
function ap_notice_status($conn, $id) {
    $t = ap_get($conn, $id);
    if (!$t || !ap_notice_ready($conn) || (string)$t['status'] !== 'PAID') return '';
    if (trim((string)$t['supplier_email']) === '') return 'Not sent (no email)';
    $n = ap_rows($conn, 'SELECT status,reason,created_at FROM acc_supplier_notices WHERE ticket_id=? ORDER BY id DESC LIMIT 1', 'i', (int)$id)[0] ?? null;
    if (!$n) return (string)ordesk_env('ORDESK_ACC_MAIL_ENABLED', '0') !== '1' ? 'Not sent - email is turned off' : 'Not sent yet';
    $when = date('M j H:i', strtotime((string)$n['created_at']));
    if ($n['status'] === 'SENT') return 'Sent ' . $when;
    if ($n['status'] === 'HELD') return 'Held - 2307 missing';
    return 'Failed ' . $when;
}

/** One-time form token (double-submit guard). Own session key, never the CSRF one. */
function ap_form_token() {
    $tok = bin2hex(random_bytes(16));
    $_SESSION['acc_pay_form'][$tok] = 0;
    $_SESSION['acc_pay_form'] = array_slice($_SESSION['acc_pay_form'], -20, null, true);
    return $tok;
}

/** True once per issued token; reused or unknown tokens return false. */
function ap_form_token_use($token) {
    $token = (string)$token;
    if (!isset($_SESSION['acc_pay_form'][$token]) || $_SESSION['acc_pay_form'][$token] !== 0) return false;
    $_SESSION['acc_pay_form'][$token] = -1;
    return true;
}

/** Remember the ticket a used token produced (call after ap_create / ap_resubmit). */
function ap_form_token_done($token, $ticketId) {
    if (isset($_SESSION['acc_pay_form'][(string)$token])) $_SESSION['acc_pay_form'][(string)$token] = (int)$ticketId;
}

/** Ticket id stored for a used token, 0 if none. */
function ap_form_token_ticket($token) {
    return max(0, (int)($_SESSION['acc_pay_form'][(string)$token] ?? 0));
}
/** WHERE for the actor's scope: Accounting/admin/CEO = all, everyone else = own department only. */
function ap_scope(array $a, array &$where, &$types, array &$params) {
    if ($a['is_staff'] || $a['is_ceo']) return;
    $where[] = 'department=?'; $types .= 's'; $params[] = $a['department'];
}

/** Filters: status (key of ap_statuses), department, handler_id (int; -1 = unassigned), q (ticket no or payee). */
function ap_list($conn, array $a, array $f = []) {
    $where = ['1=1']; $types = ''; $params = [];
    ap_scope($a, $where, $types, $params);
    $status = strtoupper((string)($f['status'] ?? ''));
    if (isset(ap_statuses()[$status])) { $where[] = 'status=?'; $types .= 's'; $params[] = $status; }
    $dept = strtoupper(trim((string)($f['department'] ?? '')));
    if ($dept !== '' && ($a['is_staff'] || $a['is_ceo'])) { $where[] = 'department=?'; $types .= 's'; $params[] = $dept; }
    $handler = (int)($f['handler_id'] ?? 0);
    if ($handler === -1) $where[] = 'handler_id IS NULL';
    elseif ($handler > 0) { $where[] = 'handler_id=?'; $types .= 'i'; $params[] = $handler; }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') { $where[] = '(ticket_no LIKE ? OR payee LIKE ?)'; $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%'; $types .= 'ss'; array_push($params, $like, $like); }
    // shortcut: newest 300 only, add paging when a filter commonly returns more.
    return ap_rows($conn, 'SELECT * FROM acc_payment_tickets WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 300', $types, ...$params);
}

/** Stat chips in the actor's scope: counts per status key + PAID_MONTH (paid this calendar month). */
function ap_summary($conn, array $a) {
    $where = ['1=1']; $types = ''; $params = [];
    ap_scope($a, $where, $types, $params);
    $out = array_fill_keys(array_keys(ap_statuses()), 0) + ['PAID_MONTH' => 0];
    $sql = "SELECT status, COUNT(*) AS n, SUM(status='PAID' AND paid_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')) AS pm FROM acc_payment_tickets WHERE " . implode(' AND ', $where) . ' GROUP BY status';
    foreach (ap_rows($conn, $sql, $types, ...$params) as $r) {
        if (isset($out[$r['status']])) $out[$r['status']] = (int)$r['n'];
        $out['PAID_MONTH'] += (int)$r['pm'];
    }
    return $out;
}
