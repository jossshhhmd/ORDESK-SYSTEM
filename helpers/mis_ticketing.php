<?php
/* V2.858 MIS Ticketing: Branch -> MIS tickets. Rules live here so the page and check.php share them. */

function mt_categories() {
    return [
        'alliance_concern' => ['Alliance Concern', false],
        'laptop_borrow' => ['Laptop Borrow', false],
        'branch_multi_store' => ['Branch Multi-Store', false],
        'cctv' => ['CCTV', false],
        'biometric' => ['Biometric Concerns', false],
        'internet' => ['Internet', false],
        'computer_hardware' => ['Computer - Hardware', false],
        'computer_software' => ['Computer - Software', false],
        'ticketing_concern' => ['Ticketing Concern', false],
        'telephone' => ['Telephone', false],
        'inventory_sheets' => ['Inventory Sheets', false],
        'teamviewer' => ['TeamViewer Assistance', false],
        'new_email' => ['New Email Address', false],
        'burglar_alarm' => ['Burglar Alarm', false],
        'mis_cctv' => ['For MIS Only - CCTV', true],
        'mis_biometric' => ['For MIS Only - Biometric', true],
        'mis_hardware_software' => ['For MIS Only - Hardware / Software', true],
    ];
}

/** key => label of the categories this actor may file. */
function mt_allowed_categories(array $actor) {
    $out = [];
    foreach (mt_categories() as $key => [$label, $misOnly]) {
        if (!$misOnly || $actor['is_mis']) $out[$key] = $label;
    }
    return $out;
}

function mt_category_label($key) {
    $all = mt_categories();
    return isset($all[$key]) ? $all[$key][0] : (string)$key;
}

function mt_statuses() {
    return ['PENDING' => 'Pending', 'IN_PROGRESS' => 'In Progress', 'COMPLETED' => 'Completed', 'REJECTED' => 'Rejected', 'CANCELLED' => 'Cancelled'];
}

function mt_is_locked($status) {
    return in_array(strtoupper((string)$status), ['COMPLETED', 'REJECTED', 'CANCELLED'], true);
}

/** Status moves MIS may make from a given status. */
function mt_next_statuses($status) {
    $map = ['PENDING' => ['IN_PROGRESS', 'COMPLETED', 'REJECTED'], 'IN_PROGRESS' => ['COMPLETED', 'REJECTED']];
    return $map[strtoupper((string)$status)] ?? [];
}

function mt_ready($conn) {
    foreach (['mis_tickets', 'mis_ticket_logs'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return false;
    }
    return true;
}

function mt_rows($conn, $sql, $types = '', ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) throw new RuntimeException('MIS Ticketing query failed.');
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('MIS Ticketing query failed.');
    $res = mysqli_stmt_get_result($stmt);
    return $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
}

function mt_exec($conn, $sql, $types, ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) throw new RuntimeException('MIS Ticketing save failed.');
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('MIS Ticketing save failed.');
    return mysqli_stmt_affected_rows($stmt);
}

function mt_get($conn, $id) {
    $rows = mt_rows($conn, 'SELECT * FROM mis_tickets WHERE id=? LIMIT 1', 'i', (int)$id);
    return $rows[0] ?? null;
}

function mt_can_view($ticket, array $actor) {
    if (!$ticket) return false;
    if ($actor['is_mis']) return true;
    return $actor['is_branch'] && strtoupper((string)$ticket['request_branch']) === $actor['branch']
        && (empty($actor['own']) || (int)$ticket['created_by'] === (int)$actor['id']); // production staff: own tickets only
}

function mt_log($conn, array $ticket, array $actor, $action, $details, $old, $new) {
    mt_exec($conn,
        'INSERT INTO mis_ticket_logs (ticket_id,ticket_no,action,details,old_status,new_status,updated_by,updated_by_email,role,branch) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$ticket['id'], $ticket['ticket_no'], $action, $details, $old, $new, $actor['id'], $actor['email'], $actor['role'], $actor['branch']);
}

/** Creates a ticket; $attach comes from the page upload (path/name/type/size). Returns the new id. */
function mt_create($conn, array $actor, array $in, array $attach = []) {
    if (!$actor['is_branch']) throw new InvalidArgumentException('Only branch accounts can file MIS tickets.');
    $category = (string)($in['category'] ?? '');
    if (!isset(mt_allowed_categories($actor)[$category])) throw new InvalidArgumentException('Choose a valid category.');
    $title = trim((string)($in['title'] ?? ''));
    if (mb_strlen($title) < 3 || mb_strlen($title) > 180) throw new InvalidArgumentException('Enter a title (3 to 180 characters).');
    $details = trim((string)($in['details'] ?? ''));
    if (mb_strlen($details) > 5000) throw new InvalidArgumentException('Details are too long (max 5000 characters).');
    $priority = strtoupper((string)($in['priority'] ?? 'NORMAL')) === 'URGENT' ? 'URGENT' : 'NORMAL';
    // Branch tickets always belong to the session branch; MIS may tag a branch for internal work.
    $branch = $actor['is_branch'] ? $actor['branch'] : strtoupper(trim((string)($in['branch'] ?? '')));
    $branch = mb_substr($branch, 0, 80);
    $ticketNo = 'MIS-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));

    mt_exec($conn,
        'INSERT INTO mis_tickets (ticket_no,category,title,details,priority,status,created_by,created_by_email,request_branch,requested_by_name,attachment_path,attachment_name,attachment_type,attachment_size) VALUES (?,?,?,?,?,\'PENDING\',?,?,?,?,?,?,?,?)',
        'sssssissssssi', $ticketNo, $category, $title, $details, $priority, $actor['id'], $actor['email'], $branch, $actor['name'],
        $attach['path'] ?? '', $attach['name'] ?? '', $attach['type'] ?? '', (int)($attach['size'] ?? 0));
    $id = (int)mysqli_insert_id($conn);
    mt_log($conn, ['id' => $id, 'ticket_no' => $ticketNo], $actor, 'CREATED', mt_category_label($category) . ': ' . $title, null, 'PENDING');
    return $id;
}

/** MIS moves a ticket and/or saves remarks. */
function mt_update($conn, array $actor, $id, $newStatus, $remarks) {
    if (!$actor['is_mis']) throw new InvalidArgumentException('Only MIS can update tickets.');
    $t = mt_get($conn, $id);
    if (!$t) throw new InvalidArgumentException('Ticket not found.');
    $old = strtoupper($t['status']);
    if (mt_is_locked($old)) throw new InvalidArgumentException('This ticket is closed and can no longer be changed.');
    $newStatus = strtoupper((string)$newStatus);
    $remarks = trim((string)$remarks);
    if ($newStatus !== $old && !in_array($newStatus, mt_next_statuses($old), true)) throw new InvalidArgumentException('That status change is not allowed.');
    if ($newStatus === 'REJECTED' && $remarks === '') throw new InvalidArgumentException('Add a remark explaining why the ticket is rejected.');
    if ($newStatus === $old && $remarks === trim((string)$t['mis_remarks'])) throw new InvalidArgumentException('Nothing to update.');
    if (mb_strlen($remarks) > 5000) throw new InvalidArgumentException('Remarks are too long (max 5000 characters).');

    $resolved = in_array($newStatus, ['COMPLETED', 'REJECTED'], true) ? date('Y-m-d H:i:s') : null;
    // WHERE status=? stops two MIS users from overwriting each other's move.
    $n = mt_exec($conn, 'UPDATE mis_tickets SET status=?, mis_remarks=?, updated_by=?, updated_by_email=?, resolved_at=? WHERE id=? AND status=?',
        'ssissis', $newStatus, $remarks, $actor['id'], $actor['email'], $resolved, (int)$id, $old);
    if ($n < 1) throw new InvalidArgumentException('This ticket was changed by someone else. Reload and try again.');
    mt_log($conn, $t, $actor, $newStatus === $old ? 'REMARKS' : 'STATUS', $remarks, $old, $newStatus);
}

/** Branch cancels its own ticket while it is still pending. */
function mt_cancel($conn, array $actor, $id) {
    $t = mt_get($conn, $id);
    if (!$actor['is_branch'] || !mt_can_view($t, $actor)) throw new InvalidArgumentException('Ticket not found.');
    $n = mt_exec($conn, "UPDATE mis_tickets SET status='CANCELLED', updated_by=?, updated_by_email=? WHERE id=? AND status='PENDING'", 'isi', $actor['id'], $actor['email'], (int)$id);
    if ($n < 1) throw new InvalidArgumentException('Only pending tickets can be cancelled.');
    mt_log($conn, $t, $actor, 'CANCELLED', 'Cancelled by branch', 'PENDING', 'CANCELLED');
}

/** List for the actor: branch = own branch only; MIS = all. Filters: status, category, branch, q. */
function mt_list($conn, array $actor, array $f) {
    $where = ['1=1'];
    $types = '';
    $params = [];
    if (!$actor['is_mis']) { $where[] = 'request_branch=?'; $types .= 's'; $params[] = $actor['branch']; }
    if (!$actor['is_mis'] && !empty($actor['own'])) { $where[] = 'created_by=?'; $types .= 'i'; $params[] = (int)$actor['id']; }
    if (!empty($f['status']) && isset(mt_statuses()[$f['status']])) { $where[] = 'status=?'; $types .= 's'; $params[] = $f['status']; }
    if (!empty($f['category']) && isset(mt_categories()[$f['category']])) { $where[] = 'category=?'; $types .= 's'; $params[] = $f['category']; }
    if (($f['priority'] ?? '') === 'URGENT') $where[] = "priority='URGENT' AND status IN ('PENDING','IN_PROGRESS')";
    if ($actor['is_mis'] && !empty($f['branch'])) { $where[] = 'request_branch=?'; $types .= 's'; $params[] = strtoupper($f['branch']); }
    if (!empty($f['q'])) {
        $where[] = '(ticket_no LIKE ? OR title LIKE ? OR details LIKE ? OR requested_by_name LIKE ?)';
        $like = '%' . $f['q'] . '%';
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }
    // shortcut: newest 300 only, add paging if a queue ever passes that.
    return mt_rows($conn, 'SELECT * FROM mis_tickets WHERE ' . implode(' AND ', $where) . " ORDER BY FIELD(status,'IN_PROGRESS','PENDING') DESC, priority='URGENT' DESC, created_at DESC, id DESC LIMIT 300", $types, ...$params);
}

function mt_logs($conn, $ticketId) {
    return mt_rows($conn, 'SELECT * FROM mis_ticket_logs WHERE ticket_id=? ORDER BY id ASC', 'i', (int)$ticketId);
}

/** Counts for the list summary cards; a branch sees its own branch only. */
function mt_summary($conn, array $actor) {
    $sql = "SELECT COALESCE(SUM(status='PENDING'),0) pending, COALESCE(SUM(status='IN_PROGRESS'),0) in_progress,
        COALESCE(SUM(status IN ('PENDING','IN_PROGRESS') AND priority='URGENT'),0) urgent,
        COALESCE(SUM(status='COMPLETED' AND resolved_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')),0) completed_month FROM mis_tickets";
    $mine = empty($actor['own']) ? '' : ' AND created_by=' . (int)$actor['id'];
    $rows = $actor['is_mis'] ? mt_rows($conn, $sql) : mt_rows($conn, $sql . ' WHERE request_branch=?' . $mine, 's', $actor['branch']);
    return array_map('intval', $rows[0]);
}

function mt_pending_count($conn) {
    return (int)(mt_rows($conn, "SELECT COUNT(*) c FROM mis_tickets WHERE status='PENDING'")[0]['c'] ?? 0);
}
