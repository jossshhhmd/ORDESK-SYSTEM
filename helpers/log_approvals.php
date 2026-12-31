<?php
/* V2.1047 LOG Approvals. All permission rules live here (page, file endpoint, sidebar badge and check.php share them).
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (detail goes to error_log).
   Reuses Accounting helpers (no copies): ap_rows, ap_exec, ap_tx, ap_unlink, ap_store_files, ap_form_token*.

   API ($a = loa_actor(); $row = loa_get() row incl. 'involved'):
   loa_ready($conn): bool                         all 4 tables exist (page shows "not set up yet" when false)
   loa_statuses(): [CODE => Label]                PENDING, APPROVED, RETURNED, DECLINED, CANCELLED
   loa_priorities(): [CODE => Label]              LOW, NORMAL (default), HIGH, URGENT
   loa_actor(): array                             user_id,email,name,role,raw_role,department,group,branch,is_approver,is_admin,is_admin_mode,can_request
   loa_group_of($dept): string                    group key from ordesk_department_groups(), unknown = 'OTHER'
   loa_get($conn,$id): ?array                     log_approvals row + 'involved' => [involved rows ordered by sort_no]
   loa_logs($conn,$id): array                     log rows, oldest first
   loa_can_view($row,$a,$involvedDepts=null): bool  LOG approver/admin all; submitter (requester_id); own section; receiving section once APPROVED
   loa_can_decide($a): bool                       LOG approver or Admin
   loa_can_act($row,$a): bool                     APPROVED + my section has an OPEN receiver row (sort_no >= 2)
   loa_receivers($row): array                     receiver rows (sort_no >= 2, up to 5); loa_completed($row) = all receivers DONE
   loa_next_no($conn): string                     'LOG-0007' (never resets); call inside a transaction
   loa_log($conn,$row,$a,$action,$details,$old,$new): void
   loa_request_types(): [CODE => Label]           PO_APPROVAL, CASH_ADVANCE, FLIGHT_TICKET, OTHER; loa_type_label($row), loa_has_type($conn)
   loa_display_no($dbNo): string                  'LOG-0001' -> 'LOG-001' (display only)
   loa_clean_input(array $in): array              description, request_type(+_other), payee, date_needed (required), involved => [requesting, receiver 1..5]; priority always NORMAL (LOG sets it)
   loa_create($conn,$a,array $in,$upload): int    new id; $upload = $_FILES['file'] (optional, 1 file, 10 MB)
   loa_decide($conn,$a,$id,$action,$comment,$priority=''): void  $action APPROVE|DECLINE|RETURN; APPROVE needs a loa_priorities() key; comment required for DECLINE/RETURN
   loa_resubmit($conn,$a,$id,array $in,$upload): void  RETURNED -> PENDING, requester section only; new file replaces old
   loa_cancel($conn,$a,$id): void                 PENDING/RETURNED -> CANCELLED, requester section only
   loa_mark_done($conn,$a,$id,$note): void        my section's involved row OPEN -> DONE
   loa_list($conn,$a,array $f=[]): array          rows (+ 'involved'); $f: status, group, section, priority, from, to (Y-m-d), q
   loa_to_act($conn,$a): array                    APPROVED rows where my section is still OPEN (+ 'involved')
   loa_counts($conn,$a): array                    [PENDING,APPROVED,RETURNED,DECLINED,CANCELLED,TO_ACT => int] in my scope */
require_once __DIR__ . '/accounting_payments.php';
require_once __DIR__ . '/approval_files.php';
require_once __DIR__ . '/acc_view.php';
require_once __DIR__ . '/admin_user_control.php';

const LOA_STALE = 'This request was already updated. Refresh the page.';

function loa_ready($conn) {
    static $ready = null;
    if ($ready !== null) return $ready;
    foreach (['log_approvals', 'log_approval_involved', 'log_approval_logs', 'log_approval_seq'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return $ready = false;
    }
    return $ready = true;
}

/** V2.979: budget_amount column is optional until the migration is imported; without it the budget is simply ignored. */
function loa_has_budget($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'budget_amount'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.1070: budget currency column; without it every budget stays PHP. */
function loa_has_cur($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'budget_currency'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}
/** Budget currencies, code => symbol (a code with no symbol shows as "CODE 1,000.00"). */
function loa_currencies() {
    return ['PHP' => "\u{20B1}", 'USD' => '$', 'EUR' => "\u{20AC}", 'GBP' => "\u{00A3}", 'JPY' => "\u{00A5}", 'CNY' => 'CNY', 'KRW' => "\u{20A9}", 'INR' => "\u{20B9}", 'THB' => "\u{0E3F}",
        'SGD' => 'SGD', 'HKD' => 'HKD', 'AUD' => 'AUD', 'CAD' => 'CAD', 'CHF' => 'CHF', 'AED' => 'AED', 'SAR' => 'SAR', 'MYR' => 'MYR', 'TWD' => 'TWD', 'VND' => 'VND'];
}
function loa_money($v, $cur = 'PHP') {
    $s = loa_currencies()[$cur] ?? $cur;
    return $s . (ctype_alpha($s) ? ' ' : '') . number_format((float)$v, 2);
}
/** Budget totals per currency ([code => total]); currencies are never added together. */
function loa_sums(array $rows) {
    $o = [];
    foreach ($rows as $r) { if (($r['budget_amount'] ?? null) === null) continue; $k = ($r['budget_currency'] ?? '') ?: 'PHP'; $o[$k] = ($o[$k] ?? 0) + (float)$r['budget_amount']; }
    return $o;
}
function loa_sums_label(array $sums) {
    return $sums ? implode(' · ', array_map(fn($c, $t) => loa_money($t, $c), array_keys($sums), $sums)) : '-';
}

/** V2.1005: request_type columns are optional until the migration is imported; validation still runs, storing is skipped. */
function loa_has_type($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'request_type'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.1048: company + request_priority columns are optional until the migration is imported; the form still validates them. */
function loa_has_rev($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'request_priority'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.1048: log_approval_involved.branch (the Retail branch a requester picked); without it the branch is simply not stored. */
function loa_has_inv_branch($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approval_involved LIKE 'branch'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.1017: payee column is optional until the migration is imported; validation still runs, storing is skipped. */
function loa_has_payee($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'payee'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}
/** V2.1072: optional 'Payment from' (who pays); stored only after the migration is imported. */
function loa_has_payfrom($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM log_approvals LIKE 'payment_from'");
    return $has = ($r && mysqli_num_rows($r) > 0);
}

/** V2.979: tab key under a department group: Stock Control = Ocampos SM (every Stock account is Ocampos for now; users.sc_tag is only an account code SC1-SC4), Retail = branch, else the department. shortcut: add a real location field when SW SM requests start. */
function loa_section_key(array $row) {
    $dept = (string)($row['requester_department'] ?? '');
    if ($dept === 'STOCK MANAGEMENT') return 'OCAMPOS SM';
    $branch = strtoupper(trim((string)($row['requester_branch'] ?? '')));
    if ($dept === 'RETAIL' && $branch !== '') return $branch;
    return $dept;
}

function loa_statuses() {
    return ['PENDING' => 'Pending', 'APPROVED' => 'Approved', 'RETURNED' => 'Returned', 'DECLINED' => 'Declined', 'CANCELLED' => 'Cancelled'];
}

function loa_priorities() {
    return ['LOW' => 'Low', 'NORMAL' => 'Normal', 'HIGH' => 'High', 'URGENT' => 'Urgent']; // LOW only labels old rows
}

/** John 2026-12-16: the requester and LOG both pick Normal, High or Urgent (no Low). */
/** John 2026-12-16: Priority is only asked when the Date needed is within this many days; a later date is saved as Normal. */
function loa_prio_days() {
    return 14;
}

function loa_priority_choices() {
    return array_diff_key(loa_priorities(), ['LOW' => 1]);
}

/** Hours LOG has to answer, by the priority the requester picked. */
function loa_sla_hours() {
    return ['NORMAL' => 72, 'HIGH' => 48, 'URGENT' => 12];
}

/** Respond-by time (Y-m-d H:i:s) = created_at + the SLA of the requester's priority; '' for old rows without one. */
function loa_sla_due(array $row) {
    $h = loa_sla_hours()[strtoupper((string)($row['request_priority'] ?? ''))] ?? 0;
    return $h && !empty($row['created_at']) ? date('Y-m-d H:i:s', strtotime((string)$row['created_at']) + $h * 3600) : '';
}

/** John 2026-12-16: the 12 inventory companies (same names as Charges/Adjustment); "Others" is typed by the requester. */
function loa_companies() {
    return ['2L.O.G., INC.', 'ALMANDITE VENTURES INC', 'ARTCHIC VENTURES OPC', 'CORTONA TRADING CORPORATION', 'CRYSSOBERYL VENTURES INC.', 'MONTEPULCIANO TRADING CORPORATION', "OCAMPO'S VENTURES, INC.", 'ORVIETO TRADING CORPORATION', 'PERUGIA VENTURES, INC.', 'POSITANO TRADING CORPORATION', 'STERLING WAREHOUSE, INC.', 'VICENZA TRADING CORPORATION'];
}

/** John 2026-12-16: branches a Retail requester can pick. SW = Desktop "Sw Branch.txt" list; Ocampos = its 6 branch codes (OFJI is Stock Control). */
function loa_retail_branches() {
    return [
        'SW' => ['ALABANG TOWN CENTER', 'AYALA CEBU', 'AYALA CENTRIO', 'AYALA HARBORPOINT', 'FILINVEST MALL', 'FISHERMALL', 'GLORIETTA', 'GREENHILLS', 'LIMKETKAI', 'MARKET-MARKET (KIOSK)', 'MARKET-MARKET (STORE)', 'ROBINSON ANTIPOLO', 'ROBINSON ERMINTA', 'ROBINSON GALLERIA', 'ROBINSON ILOILO', 'ROBINSON STARMILLS', 'SM ANGONO', 'SM BACOOR', 'SM BALANGA', 'SM BALIWAG', 'SM BICUTAN', 'SM CABANATUAN', 'SM CAGAYAN DE ORO', 'SM CEBU', 'SM CENTERPOINT', 'SM CLARK', 'SM DASMARINAS', 'SM DAVAO', 'SM FAIRVIEW (KIOSK)', 'SM FAIRVIEW (STORE)', 'SM GENERAL SANTOS', 'SM ILOILO', 'SM LAZARO', 'SM LIPA', 'SM LUCENA', 'SM MALL OF ASIA', 'SM MANILA', 'SM MARIKINA', 'SM MARILAO', 'SM MASINAG', 'SM MEGAMALL', 'SM NAGA', 'SM NORTH EDSA (KIOSK)', 'SM NORTH EDSA (STORE)', 'SM NOVALICHES', 'SM OLONGAPO', 'SM PAMPANGA', 'SM SAN JOSE DEL MONTE', 'SM SAN PABLO', 'SM SOUTHMALL', 'SM STA.ROSA', 'SM SUCAT', 'SM TAYTAY', 'STA. LUCIA MALL', 'TRINOMA', 'VENICE MALL'],
        'OCAMPOS' => ['OFAR', 'OGAL', 'OBIC', 'OMOA', 'ORMI', 'OMEG'],
    ];
}

function loa_request_types() {
    // Every code keeps its label so old rows still read well (ALLOWANCE, BRIDAL_FAIR, DEPARTMENT_BUDGET are retired; OTHER is still used by the Accounting payment-request link). The form offers only loa_request_type_groups().
    return ['PO_APPROVAL' => 'P.O Approval', 'CASH_ADVANCE' => 'Cash Advance', 'FLIGHT_TICKET' => 'Flight Booking', 'REFUND' => 'Refund', 'INCENTIVES' => 'Incentives', 'EVENT' => 'Event',
        'MGMT_DOCUMENTATION' => 'Documentation (Report & Memo)', 'MGMT_ADMINISTRATIVE' => 'Administrative (Approval of Official Letters)', 'MGMT_SYSTEM_ACCESS' => 'System Access Request',
        'SUPPLIER_PAYMENT' => 'Supplier Payment', 'FORWARDER_PAYMENT' => 'Forwarder Payment', 'MGMT_PRICING' => 'Pricing',
        'REQUEST_FOR_PAYMENT' => 'Request For Payment',
        'ALLOWANCE' => 'Allowance', 'BRIDAL_FAIR' => 'Bridal Fair', 'DEPARTMENT_BUDGET' => 'Department Budget', 'OTHER' => 'Other'] + array_map(fn($t) => $t['label'], loa_custom_types_all());
}

/** John 2026-12-18: managers add their own request types (table log_approval_custom_types, auto-created on first add). Code = 'C' . id; scope = the manager's department group, so the whole team sees it. */
function loa_custom_types_all() {
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    $conn = $GLOBALS['conn'] ?? null;
    if (!($conn instanceof mysqli)) return $rows;
    $r = @mysqli_query($conn, "SHOW TABLES LIKE 'log_approval_custom_types'");
    if (!$r || mysqli_num_rows($r) === 0) return $rows;
    $q = mysqli_query($conn, 'SELECT id, scope, grp, label, active FROM log_approval_custom_types ORDER BY id');
    while ($q && ($x = mysqli_fetch_assoc($q))) $rows['C' . $x['id']] = ['label' => $x['label'], 'grp' => $x['grp'], 'scope' => $x['scope'], 'active' => (int)$x['active'] === 1];
    return $rows;
}

function loa_type_scope($dept) {
    $d = strtoupper(trim((string)$dept));
    $g = loa_group_of($d);
    return $g === 'OTHER' ? $d : $g;
}

function loa_can_manage_types(array $a) {
    $role = strtoupper((string)($a['role'] ?? ''));
    $dept = trim((string)($a['department'] ?? ''));
    return $dept !== '' && ($role === 'MANAGER' || ($role === 'STAFF' && $dept === 'ACCOUNTING')); // John 2026-12-28: Accounting Staff = TC
}

/** Active custom types of this department group: [code => [label, grp, scope, active]]. */
function loa_custom_types_for($dept) {
    $sc = loa_type_scope($dept);
    return array_filter(loa_custom_types_all(), fn($t) => $t['active'] && $t['scope'] === $sc);
}

function loa_add_custom_type($conn, array $a, $grp, $label) {
    if (!loa_can_manage_types($a)) throw new InvalidArgumentException('Only a manager can add request types.');
    $grp = strtoupper(trim((string)$grp));
    if (!in_array($grp, ['EXPENSES', 'MANAGEMENT'], true)) throw new InvalidArgumentException('Choose Expenses or Management.');
    $label = trim(preg_replace('/\s+/u', ' ', (string)$label));
    if (mb_strlen($label) < 2 || mb_strlen($label) > 40 || !preg_match("/^[\\p{L}\\p{N} &.,\\/()'-]+$/u", $label)) throw new InvalidArgumentException('Type a request type name of 2 to 40 characters (letters, numbers and & . , / ( ) - only).');
    $scope = loa_type_scope($a['department']);
    $names = array_map(fn($c) => loa_request_types()[$c], array_merge(...array_column(loa_request_type_groups($a['department']), 1)));
    foreach ($names as $n) if (mb_strtolower($n) === mb_strtolower($label)) throw new InvalidArgumentException('That request type already exists.');
    if (count(loa_custom_types_for($a['department'])) >= 30) throw new InvalidArgumentException('Your team already has 30 custom request types. Remove one first.');
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS log_approval_custom_types (id INT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(80) NOT NULL, grp VARCHAR(12) NOT NULL, label VARCHAR(60) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_by INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_scope (scope, active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ap_exec($conn, 'INSERT INTO log_approval_custom_types (scope, grp, label, created_by) VALUES (?,?,?,?)', 'sssi', $scope, $grp, $label, (int)$a['user_id']);
}

function loa_remove_custom_type($conn, array $a, $code) {
    if (!loa_can_manage_types($a)) throw new InvalidArgumentException('Only a manager can remove request types.');
    $t = loa_custom_types_all()[(string)$code] ?? null;
    if (!$t || !$t['active'] || $t['scope'] !== loa_type_scope($a['department'])) throw new InvalidArgumentException('That request type was not found.');
    ap_exec($conn, 'UPDATE log_approval_custom_types SET active=0 WHERE id=? AND scope=?', 'is', (int)substr((string)$code, 1), $t['scope']); // soft delete: old requests keep their label
}

/** John 2026-12-17: request types are per department. Inventory Management + its sections (loa_group_of = STOCK MANAGEMENT) lose Flight Booking and add Supplier Payment, Forwarder Payment (Expenses) and Pricing (Management). Add other departments' rules here. */
function loa_type_overrides($dept) {
    if ($dept !== null && loa_group_of($dept) === 'STOCK MANAGEMENT') return ['remove' => ['FLIGHT_TICKET'], 'EXPENSES' => ['SUPPLIER_PAYMENT', 'FORWARDER_PAYMENT'], 'MANAGEMENT' => ['MGMT_PRICING']];
    // John 2026-12-18: Manpower Planning group = Request For Payment first, then P.O, Cash Advance, Flight Booking (Refund, Incentives, Event, Allowance removed).
    if ($dept !== null && loa_group_of($dept) === 'MANPOWER PLANNING') return ['remove' => ['REFUND', 'INCENTIVES', 'EVENT', 'ALLOWANCE'], 'first' => ['REQUEST_FOR_PAYMENT'], 'EXPENSES' => [], 'MANAGEMENT' => []];
    return ['remove' => [], 'EXPENSES' => [], 'MANAGEMENT' => []];
}

/** John 2026-12-16: step 1 of Request type. CODE => [label, [type codes]]. $dept = requester department (null = every code, for lookups). */
function loa_request_type_groups($dept = null) {
    $g = ['EXPENSES' => ['Expenses Approval', ['PO_APPROVAL', 'CASH_ADVANCE', 'FLIGHT_TICKET', 'REFUND', 'INCENTIVES', 'EVENT', 'ALLOWANCE']],
        'MANAGEMENT' => ['Management Approval', ['MGMT_DOCUMENTATION', 'MGMT_ADMINISTRATIVE', 'MGMT_SYSTEM_ACCESS']]];
    if ($dept === null) { // lookups: every code, custom ones included
        $g['EXPENSES'][1] = array_merge($g['EXPENSES'][1], ['SUPPLIER_PAYMENT', 'FORWARDER_PAYMENT', 'REQUEST_FOR_PAYMENT']); $g['MANAGEMENT'][1][] = 'MGMT_PRICING';
        foreach (loa_custom_types_all() as $c => $t) $g[$t['grp']][1][] = $c;
        return $g;
    }
    $o = loa_type_overrides($dept);
    foreach (['EXPENSES', 'MANAGEMENT'] as $k) $g[$k][1] = array_values(array_diff(array_merge($o['first'] ?? [], $g[$k][1], $o[$k]), $o['remove']));
    foreach (loa_custom_types_for($dept) as $c => $t) $g[$t['grp']][1][] = $c;
    return $g;
}

function loa_type_group_of($code) {
    foreach (loa_request_type_groups() as $g => $d) if (in_array((string)$code, $d[1], true)) return $g;
    return '';
}

/** Label for a row: type, "Other: text", or '' for old rows without a type. */
function loa_type_label(array $row) {
    $t = (string)($row['request_type'] ?? '');
    if ($t === '' || !isset(loa_request_types()[$t])) return '';
    $o = trim((string)($row['request_type_other'] ?? ''));
    return $t === 'OTHER' && $o !== '' ? 'Other: ' . $o : loa_request_types()[$t];
}

/** Display only: DB keeps LOG-0001, screens show LOG-001 (3-digit pad, grows past 999). */
function loa_display_no($n) {
    return preg_match('/(\d+)\s*$/', (string)$n, $m) ? 'LOG-' . str_pad((string)(int)$m[1], 3, '0', STR_PAD_LEFT) : (string)$n;
}

function loa_group_of($dept) {
    $dept = strtoupper(trim((string)$dept));
    if ($dept === 'INVENTORY MANAGEMENT') return 'STOCK MANAGEMENT'; // no IM queue tab: its rows sit in the Stock tab
    if ($dept === 'MARKETING' || $dept === 'CREATIVES AND MARKETING') return 'ONLINE AND MARKETING';
    if (in_array($dept, ['SW STOCK MANAGEMENT', 'PRODUCTION SW'], true)) return 'STOCK MANAGEMENT'; // V2.1047 receiving choices, no accounts yet
    foreach (ordesk_department_groups() as $g => $list) if (in_array($dept, $list, true)) return $g;
    foreach (ordesk_department_sections() as $g => $list) if (in_array($dept, $list, true)) return $g;
    return 'OTHER';
}

/** Effective session (Admin Access acting mode included). is_admin_mode blocks decisions and Mark Done. */
function loa_actor() {
    $dept = ordesk_current_department();
    $isApprover = ordesk_is_log_approver();
    $isAdmin = ordesk_is_admin();
    return [
        'user_id' => intval($_SESSION['user_id'] ?? 0),
        'email' => (string)($_SESSION['email'] ?? ''),
        'name' => (string)($_SESSION['full_name'] ?? ''),
        'role' => ordesk_current_role(),
        'raw_role' => ordesk_raw_role(),
        'department' => $dept,
        'group' => loa_group_of($dept),
        'branch' => strtoupper(trim((string)($_SESSION['branch'] ?? ''))),
        'is_approver' => $isApprover,
        'is_admin' => $isAdmin,
        'is_admin_mode' => ordesk_admin_mode_active(),
        'can_request' => !$isApprover && !$isAdmin && ordesk_module_access_level('LOG_APPROVALS') === 'MANAGE',
    ];
}

function loa_involved($conn, array $ids) {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $rows = ap_rows($conn, 'SELECT * FROM log_approval_involved WHERE approval_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY approval_id, sort_no',
        str_repeat('i', count($ids)), ...$ids);
    $out = [];
    foreach ($rows as $r) $out[(int)$r['approval_id']][] = $r;
    return $out;
}

function loa_attach_involved($conn, array $rows) {
    $map = loa_involved($conn, array_column($rows, 'id'));
    foreach ($rows as &$r) $r['involved'] = $map[(int)$r['id']] ?? [];
    return $rows;
}

function loa_get($conn, $id) {
    $rel = ap_releases_log_ready($conn) ? ', (SELECT COUNT(*) FROM acc_payment_releases r WHERE r.log_approval_id=a.id) AS rel_n' : '';
    $rows = ap_rows($conn, 'SELECT a.*' . $rel . ' FROM log_approvals a WHERE a.id=? LIMIT 1', 'i', (int)$id);
    return $rows ? loa_attach_involved($conn, $rows)[0] : null;
}

function loa_logs($conn, $id) {
    return ap_rows($conn, 'SELECT * FROM log_approval_logs WHERE approval_id=? ORDER BY id', 'i', (int)$id);
}

/** The requester's note from the latest edit/resubmit, only while no newer action (decision, return, edit) has replaced it. */
function loa_requester_remark(array $logs) {
    $l = $logs ? end($logs) : null;
    if (!$l || $l['action'] !== 'REMARK') return '';
    return trim(preg_replace('/\s*\(by System Admin [^)]*\)\s*$/', '', (string)$l['details']));
}

function loa_team_view($row, array $a) { return $row && apf_team_manager($a) && in_array((string)$row['requester_department'], APF_TEAM_DEPTS, true); }

function loa_team_where($status, $uid) {
    $where = 'requester_department IN (?,?,?,?)'; $types = 'ssss'; $params = APF_TEAM_DEPTS;
    if (isset(loa_statuses()[$status])) { $where .= ' AND status=?'; $types .= 's'; $params[] = $status; }
    if ($uid > 0) { $where .= ' AND requester_id=?'; $types .= 'i'; $params[] = (int)$uid; }
    return [$where, $types, $params];
}
/** Own list (not loa_list: My Requests and its badges stay as they are). Callers check loa_team_manager first. */
function loa_team_list($conn, $status, $uid, $page) {
    [$where, $types, $params] = loa_team_where($status, $uid);
    return loa_attach_involved($conn, ap_rows($conn, "SELECT * FROM log_approvals WHERE $where ORDER BY created_at DESC, id DESC LIMIT 20 OFFSET " . (max(0, (int)$page - 1) * 20), $types, ...$params));
}
function loa_team_counts($conn, $uid) {
    [$where, $types, $params] = loa_team_where('', $uid);
    $out = array_fill_keys(array_keys(loa_statuses()), 0);
    foreach (ap_rows($conn, "SELECT status, COUNT(*) n FROM log_approvals WHERE $where GROUP BY status", $types, ...$params) as $r) if (isset($out[$r['status']])) $out[$r['status']] = (int)$r['n'];
    return $out;
}
function loa_team_staff($conn) {
    [$where, $types, $params] = loa_team_where('', 0);
    return ap_rows($conn, "SELECT requester_id, MAX(COALESCE(NULLIF(requester_name,''), requester_email)) AS name, MAX(requester_department) AS department FROM log_approvals WHERE $where GROUP BY requester_id ORDER BY name", $types, ...$params);
}

function loa_can_view($row, array $a, $involvedDepts = null) {
    if (!$row) return false;
    if ($a['is_approver'] || $a['is_admin']) return true;
    if (loa_team_view($row, $a)) return true;
    if ($a['user_id'] > 0 && (int)($row['requester_id'] ?? 0) === $a['user_id']) return true; // submitter keeps access after a department move
    if ($a['department'] === '') return false;
    if ((string)$row['requester_department'] === $a['department'] && !ordesk_own_requests_only()) return true;
    if ($involvedDepts === null) $involvedDepts = array_column(loa_receivers($row), 'department'); // Requesting picks are labels only
    return $row['status'] === 'APPROVED' && in_array($a['department'], $involvedDepts, true);
}

/** John 2026-12-03: System Admin (own session or acting as a user) has the full rights of the role it uses, for testing. */
function loa_can_decide(array $a) {
    return $a['is_approver'] || $a['is_admin'];
}

function loa_can_act($row, array $a) {
    if (!$row || $row['status'] !== 'APPROVED' || $a['department'] === '') return false;
    foreach (loa_receivers($row) as $i) if ($i['department'] === $a['department'] && $i['status'] === 'OPEN') return true;
    return false;
}

/** V2.1017: sort_no 1 = Requesting section (owns the ticket), sort_no 2..6 = Receiving sections; each receiver marks its own row Done. */
function loa_requesters($row) {
    return array_values(array_filter($row['involved'] ?? [], fn($i) => (int)$i['sort_no'] <= 1));
}

function loa_receivers($row) {
    return array_values(array_filter($row['involved'] ?? [], fn($i) => (int)$i['sort_no'] >= 2));
}

/** V2.1048: Primary receivers only (Secondary rows have status VIEW). Completion, Accounting and Treasury work read this list. */
function loa_primary_receivers($row) {
    return array_values(array_filter(loa_receivers($row), fn($i) => (string)$i['status'] !== 'VIEW'));
}

function loa_completed($row) {
    $r = loa_primary_receivers($row);
    foreach ($r as $i) if ($i['status'] !== 'DONE') return false;
    return true; // no receiving sections (LOG-only request) = nothing left to do once approved
}

const LOA_BATCH_MAX = 20;

/** Approved Requests list: the requester's own APPROVED tickets only (receiver progress does not matter). */
function loa_approved_mine($conn, array $a) {
    if ($a['user_id'] <= 0) return [];
    // shortcut: newest 500 only, add paging if one requester passes that
    return loa_attach_involved($conn, ap_rows($conn, "SELECT * FROM log_approvals WHERE status='APPROVED' AND requester_id=? ORDER BY decided_at DESC, id DESC LIMIT 500", 'i', $a['user_id']));
}

/** Batch download gate: full rows (request order) when EVERY id is the caller's own APPROVED ticket and 1..LOA_BATCH_MAX ids, else null (caller answers one uniform 404). */
function loa_approved_for_requester($conn, array $ids, $uid) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    $uid = (int)$uid;
    if (!$ids || count($ids) > LOA_BATCH_MAX || $uid <= 0) return null;
    $ok = ap_rows($conn, "SELECT id FROM log_approvals WHERE status='APPROVED' AND requester_id=? AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')',
        'i' . str_repeat('i', count($ids)), $uid, ...$ids);
    if (count($ok) !== count($ids)) return null;
    $out = [];
    foreach ($ids as $id) { $r = loa_get($conn, $id); if (!$r) return null; $out[] = $r; }
    return $out;
}

function loaf_title($s) {
    $s = trim((string)$s);
    if ($s === 'STOCK MANAGEMENT') return 'Ocampos Stock Management';
    if ($s === 'SW STOCK MANAGEMENT') return 'SW Stock Management';
    if ($s === 'PRODUCTION') return 'Production Ocampos';
    if ($s === 'PRODUCTION SW') return 'Production SW';
    if ($s === 'CASH MANAGEMENT') return 'Treasury';
    if ($s === 'ADMIN OFFICE') return 'Admin Section';
    if ($s === 'CREATIVES / MARKETING') return 'Creatives';
    if ($s === 'CREATIVES AND MARKETING' || $s === 'ONLINE AND MARKETING') return 'Marketing / Creatives';
    if ($s === 'CREATIVE MARKETING / ONLINE') return 'Online Marketing';
    if ($s === 'MARKETING') return 'Retail Marketing'; // John 2026-12-16 display only
    $t = preg_replace_callback('/\b(Mis|Hr|Pmmd|Pmdd|Adl|Sm)\b/', function ($m) { return strtoupper($m[1]); }, ucwords(strtolower($s), ' /-'));
    return str_replace(' And ', ' and ', $t);
}

/** Inline table styles the form card needs (shared by log_approval_form.php and log_approved_forms.php). */
function loa_form_style() {
    return '<style>.adt-page .ceaf-rel{width:100%;border-collapse:collapse;margin:0 0 12px}.adt-page .ceaf-rel th,.adt-page .ceaf-rel td{padding:8px 10px;text-align:left;border-bottom:1px solid #d9e2f1;overflow-wrap:anywhere;font-size:14px;vertical-align:top}.adt-page .ceaf-rel thead th{background:#e8f0fe;color:#0b2a6b;font-size:12px;text-transform:uppercase}.adt-page .ceaf-rel tfoot th,.adt-page .ceaf-rel tfoot td{border-top:2px solid #b7c6e0;background:#f3f7fe}.adt-page .ceaf-rel th:nth-child(1),.adt-page .ceaf-rel td:nth-child(1),.adt-page .ceaf-rel th:nth-child(2),.adt-page .ceaf-rel td:nth-child(2){white-space:nowrap}.adt-page .ceaf-rel td:nth-child(3){white-space:nowrap}.adt-page .ceaf-rel th:nth-child(4),.adt-page .ceaf-rel td:nth-child(4){overflow-wrap:anywhere}@media(max-width:560px){.adt-page .ceaf-rel th,.adt-page .ceaf-rel td{padding:6px 4px;font-size:11px}.adt-page .ceaf-rel thead th{font-size:10px}}</style>';
}

/** One approval form page: the exported [data-adt-page] block (banner, details, releases, signatures). $row comes from loa_get. */
function loa_form_card_html($conn, array $row) {
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $fmtDate = fn($v) => $v ? date('M j, Y g:i A', strtotime((string)$v)) : '-';
    $money = fn($v) => '&#8369;' . number_format((float)$v, 2);
    $userName = function ($id) use ($conn) { $r = $id ? ap_rows($conn, 'SELECT full_name FROM users WHERE id=? LIMIT 1', 'i', (int)$id) : []; return $r ? (string)$r[0]['full_name'] : '-'; };
    $no = loa_display_no($row['approval_no']);
    $receivers = loa_receivers($row);
    $releases = loa_releases($conn, $row['id']);
    $budget = (float)($row['budget_amount'] ?? 0);
    $type = loa_type_label($row);
    $approvedAt = $row['decided_at'];
    $reqName = $row['requester_name'] ?: $row['requester_email'];
    ob_start(); ?>
        <div data-adt-page class="adt-main-page">
        <div class="ceaf-banner"><span class="ceaf-banner-ic" aria-hidden="true">&#10003;</span><div><strong>APPROVED BY LOG</strong><span><?= $row["decided_by"] ? $h($userName($row["decided_by"])) . " &middot; " : "" ?><?= $h($fmtDate($approvedAt)) ?></span></div></div>
        <div class="adt-card-head">
            <div>
                <h2>Approval Form</h2>
                <p class="adt-muted">ORDESK LOG Approvals</p>
            </div>
            <strong><?= $h($no) ?></strong>
        </div>
        <dl class="adt-meta">
            <div><dt>Requester</dt><dd><?= $h($reqName) ?></dd></div>
            <div><dt>Department</dt><dd><?= $h(loaf_title($row['requester_department'])) ?></dd></div>
            <?php if ($type !== ''): ?><div><dt>Request type</dt><dd><?= $h($type) ?></dd></div><?php endif; ?>
            <?php if ((string)($row['payee'] ?? '') !== ''): ?><div><dt>Payee</dt><dd><?= $h($row['payee']) ?></dd></div><?php endif; ?>
            <?php if ((string)($row['payment_from'] ?? '') !== ''): ?><div><dt>Payment from</dt><dd><?= $h($row['payment_from']) ?></dd></div><?php endif; ?>
            <?php if ($budget > 0): ?><div><dt>Budget</dt><dd><?= $money($budget) ?></dd></div><?php endif; ?>
            <?php if ((string)($row['company'] ?? '') !== ''): ?><div><dt>Company</dt><dd><?= $h(str_replace(' | ', ', ', $row['company'])) ?></dd></div><?php endif; ?>
            <?php if ((string)($row['request_priority'] ?? '') !== ''): ?><div><dt>Requested priority</dt><dd><?= $h(ucfirst(strtolower((string)$row['request_priority']))) ?></dd></div><?php endif; ?>
            <div><dt>Priority</dt><dd><?= $h(ucfirst(strtolower((string)$row['priority']))) ?></dd></div>
            <div><dt>Receiving</dt><dd><?= $h(implode(', ', array_map(fn($i) => loaf_title($i['department']) . ((string)$i['status'] === 'VIEW' ? ' (Secondary)' : ''), $receivers))) ?></dd></div>
            <div><dt>Date sent</dt><dd><?= $h($fmtDate($row['created_at'])) ?></dd></div>
            <div><dt>Date approved</dt><dd><?= $h($fmtDate($approvedAt)) ?></dd></div>
        </dl>
        <h3>Request</h3>
        <p style="white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 12px"><?= $h($row['description']) ?></p>
        <?php if ($releases): ?>
        <h3>Releases</h3>
        <table class="ceaf-rel">
            <thead><tr><th scope="col">#</th><th scope="col">Amount</th><th scope="col">Paid on</th><th scope="col">Control no.</th></tr></thead>
            <tbody>
            <?php $paidTotal = 0; foreach ($releases as $rl): $paid = (string)$rl['status'] === 'RELEASED'; if ($paid) $paidTotal += (float)$rl['amount']; ?>
            <tr><td><?= intval($rl['release_no']) ?></td><td><?= $money($rl['amount']) ?></td>
                <td><?= $paid ? $h(date('M j, Y', strtotime((string)$rl['released_at']))) : '-' ?></td><td><?= $paid ? $h($rl['release_ref']) : '-' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total paid</th><td colspan="2"><strong><?= $money($paidTotal) ?></strong></td></tr></tfoot>
        </table>
        <?php endif; ?>
        <div class="adt-sign">
            <div><strong><?= $h($reqName) ?></strong><br><span class="adt-muted">Requested &middot; <?= $h($fmtDate($row['created_at'])) ?></span></div>
            <div><strong><?= $h($userName($row["decided_by"])) ?></strong><br><span class="adt-muted">LOG approval &middot; <?= $h($fmtDate($approvedAt)) ?></span></div>
            <?php foreach ($receivers as $i):
                if ((string)$i['status'] !== 'DONE') continue; // a section that is not done yet has no signature
                $who = $i['done_by']; $when = $i['done_at'];
                // Treasury mode: Treasury's payment closes the Accounting row too, so Accounting signs with its own last release (who + when), never the payment time.
                if ((string)$i['department'] === 'ACCOUNTING' && $releases && end($releases)['sent_by']) { $who = end($releases)['sent_by']; $when = end($releases)['sent_at']; } ?>
            <div><strong><?= $h($userName($who)) ?></strong><br><span class="adt-muted"><?= $h(loaf_title($i['department'])) ?> done &middot; <?= $h($fmtDate($when)) ?></span></div>
            <?php endforeach; ?>
            <div class="ceaf-stamp">APPROVED</div>
        </div>
        </div>
    <?php return ob_get_clean();
}

function loa_is_requester_section($row, array $a) {
    if (!$row || $a['is_approver'] || $a['is_admin']) return false;
    if ($a['user_id'] > 0 && (int)($row['requester_id'] ?? 0) === $a['user_id']) return true;
    return $a['department'] !== '' && (string)$row['requester_department'] === $a['department'] && !ordesk_own_requests_only();
}

/** Next LOG-NNNN from the single seq row; the UPDATE row lock keeps two creates apart. Call inside ap_tx. */
function loa_next_no($conn) {
    if (ap_exec($conn, 'UPDATE log_approval_seq SET last_no=last_no+1 WHERE id=?', 'i', 1) !== 1) throw new RuntimeException('LOG approval number sequence row is missing.');
    $row = ap_rows($conn, 'SELECT last_no FROM log_approval_seq WHERE id=1')[0] ?? null;
    if (!$row) throw new RuntimeException('LOG approval number sequence failed.');
    return sprintf('LOG-%04d', (int)$row['last_no']);
}

function loa_log($conn, array $row, array $a, $action, $details, $old, $new) {
    if (!empty($a['is_admin_mode'])) { // trail keeps the acting user as actor and names the real System Admin
        $s = ordesk_admin_actor_snapshot();
        $details = trim($details . ' (by System Admin ' . (string)($s['email'] ?? $s['user_id'] ?? '') . ')');
    }
    ap_exec($conn,
        'INSERT INTO log_approval_logs (approval_id,approval_no,action,details,old_status,new_status,actor_id,actor_email,role,department) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$row['id'], $row['approval_no'], $action, $details, $old, $new, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

/** RECEIVING list: no EXECUTIVE (the CEO), no ADMIN (System Admin cannot act), no parent heads (receivers must be specific sections). */
function loa_picker_groups(array $a = null) {
    $g = ordesk_department_groups();
    unset($g['EXECUTIVE'], $g['ADMIN']);
    $g['MANPOWER PLANNING'] = array_values(array_diff($g['MANPOWER PLANNING'] ?? [], ['MANPOWER PLANNING', 'PMMD']));
    // John 2026-12-16: HR and PMMD sit together under Individual Contributor (PMMD leaves Manpower Planning). Stored values HR / PMMD unchanged.
    $g0 = [];
    foreach ($g as $k => $list) { if ($k === 'HR') $g0['INDIVIDUAL CONTRIBUTOR'] = ['HR', 'PMMD']; else $g0[$k] = $list; }
    $g = $g0;
    // John 2026-12-15: Online and Marketing group becomes Creatives and Marketing (Creatives, Marketing, Online). Stored dept values for Creatives/Online unchanged.
    $g['CREATIVES AND MARKETING'] = ['CREATIVES / MARKETING', 'MARKETING', 'CREATIVE MARKETING / ONLINE'];
    unset($g['ONLINE AND MARKETING']);
    // John 2026-12-16: Stock Management reads Inventory Management. STOCK MANAGEMENT (Ocampos Stock Management, live JOBS route to it) and PRODUCTION (Production Ocampos) keep their stored values; the SW entries get accounts later.
    $out = [];
    foreach ($g as $k => $list) {
        if ($k === 'STOCK MANAGEMENT') $out['INVENTORY MANAGEMENT'] = ['STOCK MANAGEMENT', 'SW STOCK MANAGEMENT', 'PRODUCTION', 'PRODUCTION SW'];
        else $out[$k] = $list;
    }
    // John 2026-12-16: the receiving list never shows the requester's own department (the form passes the actor; the requesting list passes none).
    if ($a !== null && ($own = loa_picker_key($a, $out)) !== '') unset($out[$own]);
    return $out;
}

/** The picker group an actor belongs to ('' when none): by department (heads too), then by stored group. */
function loa_picker_key(array $a, array $g) {
    $d = strtoupper(trim((string)($a['department'] ?? '')));
    foreach ($g as $k => $list) if ($d !== '' && ($d === $k || in_array($d, $list, true))) return $k;
    $k = ['STOCK MANAGEMENT' => 'INVENTORY MANAGEMENT', 'ONLINE AND MARKETING' => 'CREATIVES AND MARKETING'][$a['group'] ?? ''] ?? ($a['group'] ?? '');
    return isset($g[$k]) ? $k : '';
}

/** Manager-identification heads on the From picker (label only; value = the stored head). */
function loa_manager_heads() { return ['FINANCE' => 'Finance Manager', 'MANPOWER PLANNING' => 'Manpower Planning Manager', 'INVENTORY MANAGEMENT' => 'Inventory Manager', 'CREATIVES AND MARKETING' => 'Marketing / Creatives Manager']; }

/** REQUESTING list (John 2026-12-09): same groups, each parent head selectable; Stock Management shows as Inventory Management. Labels only, no access. */
function loa_requesting_groups(array $a = null) {
    $g = [];
    foreach (loa_picker_groups() as $k => $list) {
        if (in_array($k, ['FINANCE', 'MANPOWER PLANNING', 'CREATIVES AND MARKETING', 'INVENTORY MANAGEMENT'], true)) $list = array_merge([$k], $list);
        $g[$k] = array_values(array_unique($list));
    }
    // John 2026-12-16: a requester only sees (and can only send as) his own department group. No limit when the group is unknown.
    if ($a !== null) {
        $k = loa_picker_key($a, $g);
        if ($k !== '') return [$k => $g[$k]];
    }
    return $g;
}

/** ap_tx with a LOG Approvals failure message (ap_tx's generic text mentions payment requests). */
function loa_tx($conn, callable $fn, array $paths = []) {
    try {
        return ap_tx($conn, $fn, $paths);
    } catch (RuntimeException $e) {
        throw new RuntimeException('The LOG approval request could not be saved. Please try again.');
    }
}

/** V2.1017: the requester sets Payee + Date Needed; priority is set by LOG on approve (loa_decide), so any posted priority is ignored. */
function loa_clean_input(array $in, array $actor = null) {
    foreach (['description', 'request_type', 'request_type_other', 'payee', 'payment_from', 'date_needed', 'budget_amount'] as $k) if (isset($in[$k]) && !is_scalar($in[$k])) throw new InvalidArgumentException('Invalid form data.'); // arrays would become the text "Array"
    $desc = trim((string)($in['description'] ?? ''));
    if ($desc === '' || mb_strlen($desc) > 5000) throw new InvalidArgumentException('Enter the description (up to 5000 characters).');
    $type = strtoupper(trim((string)($in['request_type'] ?? '')));
    if (!isset(loa_request_types()[$type])) throw new InvalidArgumentException('Choose the request type.');
    $typeOther = null;
    if ($type === 'OTHER') {
        $typeOther = trim((string)($in['request_type_other'] ?? ''));
        if (mb_strlen($typeOther) < 3 || mb_strlen($typeOther) > 60) throw new InvalidArgumentException('Specify the request type (3 to 60 characters).');
    }
    $payee = trim((string)($in['payee'] ?? ''));
    if ($payee !== '' && (mb_strlen($payee) < 2 || mb_strlen($payee) > 180)) throw new InvalidArgumentException('The payee must be 2 to 180 characters.');
    $payfrom = trim((string)($in['payment_from'] ?? ''));
    if ($payfrom !== '' && (mb_strlen($payfrom) < 2 || mb_strlen($payfrom) > 120)) throw new InvalidArgumentException('Payment from must be 2 to 120 characters.');
    $date = trim((string)($in['date_needed'] ?? ''));
    if ($date === '') throw new InvalidArgumentException('Choose the date needed.');
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Enter a valid Date Needed.');
    if ($date < date('Y-m-d')) throw new InvalidArgumentException('Date Needed cannot be in the past.');
    $valid = array_merge(...array_values(loa_picker_groups()));
    $valid1 = array_merge(...array_values(loa_requesting_groups($actor)));
    // involved_1[] / involved_2[] come from the chip pickers; a single string is accepted too
    $list = fn($k) => array_values(array_unique(array_filter(array_map(fn($x) => strtoupper(trim((string)$x)), (array)($in[$k] ?? [])), fn($x) => $x !== '')));
    $inv2 = $list('involved_2');
    $rows1 = []; // "DEPT" or "RETAIL|BRANCH" (V2.1048: a Retail requester picks the branch)
    foreach ((array)($in['involved_1'] ?? []) as $x) {
        [$d, $b] = array_pad(explode('|', strtoupper(trim((string)$x)), 2), 2, '');
        $d = trim($d); $b = trim($b);
        if ($d === '') continue;
        if ($b !== '' && ($d !== 'RETAIL' || !in_array($b, array_merge(...array_values(loa_retail_branches())), true))) throw new InvalidArgumentException('Choose a valid branch.');
        $rows1[$d . '|' . $b] = [$d, $b === '' ? null : $b];
    }
    $rows1 = array_values($rows1);
    $inv1 = array_values(array_unique(array_column($rows1, 0)));
    if (!$rows1) throw new InvalidArgumentException('Choose at least one requesting department / section.');
    if (count($rows1) > 5) throw new InvalidArgumentException('Choose up to 5 requesting sections.');
    foreach ($inv1 as $x) if (!in_array($x, $valid1, true)) throw new InvalidArgumentException('Choose a valid requesting department / section.');
    if (count($inv2) > 5) throw new InvalidArgumentException('Choose up to 5 receiving sections.');
    foreach ($inv2 as $x) {
        if (!in_array($x, $valid, true)) throw new InvalidArgumentException('Choose a valid receiving department / section.');
        if (in_array($x, $inv1, true)) throw new InvalidArgumentException('The receiving department must be different from the requesting department.');
    }
    $budget = null; $cur = 'PHP';
    if (!empty($in['has_budget'])) {
        $rawIn = trim((string)($in['budget_amount'] ?? ''));
        $cur = strtoupper(trim((string)($in['budget_currency'] ?? '')));
        if ($cur === '') foreach (loa_currencies() as $k => $sym) if ($sym !== $k && strpos($rawIn, $sym) !== false) $cur = $k; // old form: a typed symbol picks the currency
        if ($cur === '') $cur = 'PHP';
        if (!isset(loa_currencies()[$cur])) throw new InvalidArgumentException('Choose a valid currency.');
        $raw = str_replace(array_merge([',', ' '], array_values(loa_currencies())), '', preg_replace('/^[A-Za-z]{3}|[A-Za-z]{3}$/', '', $rawIn));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) || (float)$raw <= 0) throw new InvalidArgumentException('Enter the budget amount, for example 25000 or 25000.50.');
        $budget = number_format((float)$raw, 2, '.', '');
    }
    // John 2026-12-16: an Expenses request with no receiving section goes to Accounting (Primary) then Treasury (Secondary), minus the requester's own section
    if (!$inv2 && in_array($type, loa_request_type_groups()['EXPENSES'][1], true)) $inv2 = array_values(array_diff(['ACCOUNTING', 'CASH MANAGEMENT'], $inv1));
    if ($inv2) { // V2.1048: the first receiver is Primary (acts), the rest are Secondary (view only)
        $prim = strtoupper(trim((string)($in['rcv_primary'] ?? '')));
        if (!in_array($prim, $inv2, true)) $prim = $inv2[0];
        $inv2 = array_merge([$prim], array_values(array_diff($inv2, [$prim])));
    }
    // John 2026-12-18: Company is multiple (one service paid by several companies). Stored joined with ' | ' (column widened to 500 by migration V2_1075).
    $parts = [];
    foreach (array_values(array_unique(array_filter(array_map(fn($x) => trim((string)$x), array_filter((array)($in['company'] ?? []), 'is_scalar')), fn($x) => $x !== ''))) as $cc) {
        if ($cc === 'OTHERS') {
            $o = trim((string)($in['company_other'] ?? ''));
            if (mb_strlen($o) < 2 || mb_strlen($o) > 120 || strpos($o, '|') !== false) throw new InvalidArgumentException('Type the company name (2 to 120 characters, no | sign).');
            $parts[] = $o;
        } else {
            if (!in_array($cc, loa_companies(), true)) throw new InvalidArgumentException('Choose a valid company.');
            $parts[] = $cc;
        }
    }
    $company = implode(' | ', $parts);
    if (mb_strlen($company) > 500) throw new InvalidArgumentException('Too many companies selected.');
    $rp = strtoupper(trim((string)($in['request_priority'] ?? '')));
    if ($date > date('Y-m-d', strtotime('+' . loa_prio_days() . ' days'))) $rp = 'NORMAL'; // far date: no priority question
    if ($rp !== '' && !isset(loa_priority_choices()[$rp])) throw new InvalidArgumentException('Choose Normal, High or Urgent.');
    return ['description' => $desc, 'request_type' => $type, 'request_type_other' => $typeOther, 'payee' => $payee, 'payment_from' => $payfrom, 'priority' => 'NORMAL', 'priority_reason' => null, 'date_needed' => $date, 'budget_amount' => $budget, 'budget_currency' => $cur,
        'requesters' => $inv1, 'req_rows' => $rows1, 'receivers' => $inv2, 'company' => $company, 'request_priority' => $rp];
}

/** V2.1048: what the New Request / Resubmit form must send. The Accounting payment link calls loa_clean_input directly and skips this. $hasFile = new upload or the file already kept. */
function loa_require_form_fields(array $c, $hasFile, $dept = null) {
    if (!in_array($c['request_type'], array_merge(...array_column(loa_request_type_groups($dept), 1)), true)) throw new InvalidArgumentException('Choose the request type.');
    if ($c['company'] === '') throw new InvalidArgumentException('Choose at least one company.');
    if ($c['request_priority'] === '') throw new InvalidArgumentException('Choose the priority: Normal, High or Urgent.');
    if (!$hasFile) throw new InvalidArgumentException('Attach the supporting file.');
}

/** V2.1048: stores Company + the requester's priority (kept off the long INSERT/UPDATE so the code still runs before the migration is imported). */
function loa_save_rev($conn, $id, array $c, $defaultPriority = false) {
    if (!loa_has_rev($conn)) return;
    ap_exec($conn, 'UPDATE log_approvals SET company=COALESCE(?, company), request_priority=COALESCE(?, request_priority) WHERE id=?', 'ssi', $c['company'] === '' ? null : $c['company'], $c['request_priority'] !== '' ? $c['request_priority'] : ($defaultPriority ? 'NORMAL' : null), (int)$id);
}

/** V2.1048: server-side rules of the New Request / Resubmit form (own-group requesting, request type list, company, priority, file). The page calls it before loa_create / loa_resubmit; other callers (the Accounting payment link) skip it. $keptFile = the request already has a file. */
function loa_validate_form(array $in, array $a, $upload, $keptFile = false) {
    $c = loa_clean_input($in, $a);
    loa_require_form_fields($c, apf_has_upload($upload) || $keptFile, (string)($a['department'] ?? ''));
}

/** sort_no: first requester 1, extra requesters 0,-1,-2,-3 (receiver queries use sort_no>=2, untouched), receivers 2..6. $c = loa_clean_input result. */
function loa_insert_involved($conn, $id, array $c) {
    $rows = [];
    $byDept = []; // one row per department; several Retail branches share the row (unique key is approval + department)
    foreach ($c['req_rows'] as [$d, $b]) { $byDept[$d] = $byDept[$d] ?? []; if ($b !== null) $byDept[$d][] = $b; }
    $i = 0;
    foreach ($byDept as $d => $bs) { $rows[] = [$d, $i === 0 ? 1 : 1 - $i, 'OPEN', $bs ? implode(' | ', $bs) : null]; $i++; }
    foreach ($c['receivers'] as $i => $d) $rows[] = [$d, $i + 2, $i === 0 ? 'OPEN' : 'VIEW', null]; // VIEW = Secondary: sees the request, never acts, never blocks completion
    $withBranch = loa_has_inv_branch($conn);
    foreach ($rows as [$d, $n, $st, $b]) {
        if ($withBranch) ap_exec($conn, 'INSERT INTO log_approval_involved (approval_id,department,sort_no,status,branch) VALUES (?,?,?,?,?)', 'isiss', (int)$id, $d, $n, $st, $b);
        else ap_exec($conn, 'INSERT INTO log_approval_involved (approval_id,department,sort_no,status) VALUES (?,?,?,?)', 'isis', (int)$id, $d, $n, $st);
    }
}

/** Name, department, group and branch come from the session only; posted values are ignored. */
function loa_create($conn, array $a, array $in, $upload) {
    if (!$a['can_request']) throw new InvalidArgumentException('Your account cannot submit LOG approval requests.');
    if ($a['department'] === '') throw new InvalidArgumentException('Your account has no department. Ask System Admin to set it first.');
    $c = loa_clean_input($in);
    $saved = apf_store($conn, 'loa', $upload);
    return loa_tx($conn, function () use ($conn, $a, $c, $saved) {
        $id = loa_insert_request($conn, $a, $c, $saved[0] ?? null);
        apf_add_new($conn, 'loa', $id, $saved);
        return $id;
    }, array_column($saved, 'path'));
}

/** Inserts a cleaned request (+ involved rows + CREATE log); returns the id. NO transaction and no permission check: call inside loa_tx/ap_tx. */
function loa_insert_request($conn, array $a, array $c, $file) {
        $no = loa_next_no($conn);
        $withBudget = loa_has_budget($conn);
        $withCur = loa_has_cur($conn);
        $withType = loa_has_type($conn);
        $withPayee = loa_has_payee($conn); $withPF = loa_has_payfrom($conn);
        ap_exec($conn,
            'INSERT INTO log_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,requester_branch,description,priority,priority_reason,date_needed,file_path,file_name,file_mime,file_size' . ($withBudget ? ',budget_amount' : '') . ($withCur ? ',budget_currency' : '') . ($withType ? ',request_type,request_type_other' : '') . ($withPayee ? ',payee' : '') . ($withPF ? ',payment_from' : '') . ') VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?' . ($withBudget ? ',?' : '') . ($withCur ? ',?' : '') . ($withType ? ',?,?' : '') . ($withPayee ? ',?' : '') . ($withPF ? ',?' : '') . ')',
            'sissssssssssssi' . ($withBudget ? 's' : '') . ($withCur ? 's' : '') . ($withType ? 'ss' : '') . ($withPayee ? 's' : '') . ($withPF ? 's' : ''), ...array_merge([$no, $a['user_id'], $a['name'], $a['email'], $a['department'], $a['group'], $a['branch'] === '' ? null : $a['branch'],
            $c['description'], $c['priority'], $c['priority_reason'], $c['date_needed'],
            $file['path'] ?? null, $file['original_name'] ?? null, $file['mime'] ?? null, $file ? (int)$file['size'] : null], $withBudget ? [$c['budget_amount']] : [], $withCur ? [$c['budget_currency']] : [], $withType ? [$c['request_type'], $c['request_type_other']] : [], $withPayee ? [$c['payee']] : [], $withPF ? [$c['payment_from']] : []));
        $id = (int)mysqli_insert_id($conn);
        loa_insert_involved($conn, $id, $c);
        loa_save_rev($conn, $id, $c, true);
        loa_log($conn, ['id' => $id, 'approval_no' => $no], $a, 'CREATE', 'Request submitted (' . loa_request_types()[$c['request_type']] . ')' . ($withBudget && $c['budget_amount'] !== null ? ', budget ' . loa_money($c['budget_amount'], $c['budget_currency'] ?? 'PHP') : '') . '.', null, 'PENDING');
        return $id;
}

function loa_decide($conn, array $a, $id, $action, $comment, $priority = '') {
    if (!loa_can_decide($a)) throw new InvalidArgumentException('Only LOG can decide on requests.');
    $map = ['APPROVE' => 'APPROVED', 'DECLINE' => 'DECLINED', 'RETURN' => 'RETURNED'];
    $action = strtoupper((string)$action);
    if (!isset($map[$action])) throw new InvalidArgumentException('Choose Approve, Return or Decline.');
    $priority = strtoupper(trim((string)$priority));
    if ($action === 'APPROVE' && !isset(loa_priority_choices()[$priority])) throw new InvalidArgumentException('Choose the priority before approving.');
    $comment = trim((string)$comment);
    if ($action !== 'APPROVE' && mb_strlen($comment) < 3) throw new InvalidArgumentException('Add a comment so the requester knows why.');
    if (mb_strlen($comment) > 5000) throw new InvalidArgumentException('Comment is too long (max 5000 characters).');
    $row = loa_get($conn, $id);
    if (!$row || $row['status'] !== 'PENDING') throw new InvalidArgumentException(LOA_STALE);
    $link = ap_log_link($conn, (int)$row['id']);
    if ($link && $action === 'RETURN') throw new InvalidArgumentException('Use Approve or Decline for payment requests.');
    $new = $map[$action];
    $prio = $action === 'APPROVE' ? $priority : (string)$row['priority']; // RETURN/DECLINE keep the stored value
    loa_tx($conn, function () use ($conn, $a, $row, $new, $comment, $link, $prio, $action) {
        if (ap_exec($conn, 'UPDATE log_approvals SET status=?, ceo_comment=?, decided_by=?, decided_at=NOW(), priority=? WHERE id=? AND status=?',
            'ssisis', $new, $comment === '' ? null : $comment, $a['user_id'], $prio, (int)$row['id'], 'PENDING') !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_log($conn, $row, $a, $new, trim($comment . ($action === 'APPROVE' ? ' Priority set to ' . loa_priorities()[$prio] . '.' : '')), 'PENDING', $new);
        if ($link) ap_log_sync($conn, $row, $new, $comment, $a);
    });
}

/** The real System Admin, even while acting as another user (loa_actor() is the acting user then). */
function loa_real_admin() {
    $role = ordesk_admin_mode_active() ? (string)((ordesk_admin_actor_snapshot()['role'] ?? '')) : ordesk_raw_role();
    return strtoupper(trim($role)) === 'ADMIN';
}

/** System Admin only: permanently deletes requests + involved rows + history + attachment files (hard delete). $reset restarts LOG-001, only when the table ends up empty. */
function loa_bulk_delete($conn, array $ids, $confirm, $reset) {
    if (!loa_real_admin()) throw new InvalidArgumentException('Only the System Admin can delete requests.');
    if ($confirm !== 'DELETE') throw new InvalidArgumentException('Type DELETE to confirm.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) throw new InvalidArgumentException('Select at least one request.');
    if (count($ids) > 500) throw new InvalidArgumentException('Select at most 500 requests at a time.');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $t = str_repeat('i', count($ids));
    $files = []; $nos = []; $left = 1;
    loa_tx($conn, function () use ($conn, $ids, $in, $t, $reset, &$files, &$nos, &$left) {
        $rows = ap_rows($conn, "SELECT id, approval_no, file_path FROM log_approvals WHERE id IN ($in)", $t, ...$ids);
        if (!$rows) throw new InvalidArgumentException('Those requests no longer exist.');
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = implode(',', array_fill(0, count($ids), '?')); $t = str_repeat('i', count($ids));
        foreach ($rows as $r) { $nos[] = $r['approval_no']; if (!empty($r['file_path'])) $files[] = $r['file_path']; }
        if (ap_log_ready($conn)) { // payment tickets keep working: unlink, and send a ticket waiting on LOG back to Accounting review
            ap_exec($conn, "UPDATE acc_payment_tickets SET status=IF(status='FOR_LOG','IN_REVIEW',status), log_approval_id=NULL WHERE log_approval_id IN ($in)", $t, ...$ids);
        }
        if (ap_releases_log_ready($conn)) ap_exec($conn, "DELETE FROM acc_payment_releases WHERE log_approval_id IN ($in)", $t, ...$ids); // no orphan releases in Treasury
        if (odav_ready($conn, 'loa')) ap_exec($conn, "DELETE FROM log_approval_acc_remarks WHERE approval_id IN ($in)", $t, ...$ids); // private remarks must never reattach after numbering restarts
        $files = array_merge($files, apf_delete_all($conn, 'loa', $ids));
        foreach (['log_approval_logs', 'log_approval_involved'] as $tbl) ap_exec($conn, "DELETE FROM $tbl WHERE approval_id IN ($in)", $t, ...$ids);
        ap_exec($conn, "DELETE FROM log_approvals WHERE id IN ($in)", $t, ...$ids);
        $left = (int)(ap_rows($conn, 'SELECT COUNT(*) n FROM log_approvals')[0]['n'] ?? 1);
        if ($reset && $left === 0) ap_exec($conn, 'UPDATE log_approval_seq SET last_no=0 WHERE id=?', 'i', 1);
    });
    ap_unlink(array_unique($files)); // after commit, like loa_resubmit
    error_log('LOG bulk delete by user ' . (int)($_SESSION['user_id'] ?? 0) . ' real admin ' . ordesk_admin_actor_id() . ': ' . implode(',', $nos));
    return ['count' => count($nos), 'reset' => $reset && $left === 0];
}

/** Involved rows are all OPEN before approval, so they are replaced with the resubmitted choice. Old file is removed after commit. */
function loa_resubmit($conn, array $a, $id, array $in, $upload) {
    $row = loa_get($conn, $id);
    if (!loa_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can resubmit this request.');
    if (!in_array($row['status'], ['PENDING', 'RETURNED'], true)) throw new InvalidArgumentException(LOA_STALE);
    if ($row['status'] === 'PENDING' && ap_log_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LOG request belongs to a payment request and cannot be edited here.');
    $was = $row['status']; // John 2026-12-09: PENDING can be edited in place by the requester; RETURNED resubmits as before
    $c = loa_clean_input($in);
    $saved = apf_store($conn, 'loa', $upload);
    $dropped = [];
    loa_tx($conn, function () use ($conn, $a, $row, $c, $saved, $was, $in, &$dropped) {
        $set = 'description=?, date_needed=?, updated_at=NOW()'; // explicit: an edit with only a new remark must still move the live-notification hash
        $types = 'ss';
        $vals = [$c['description'], $c['date_needed']];
        if (loa_has_payee($conn)) { $set .= ', payee=?'; $types .= 's'; $vals[] = $c['payee']; }
        if (loa_has_payfrom($conn)) { $set .= ', payment_from=?'; $types .= 's'; $vals[] = $c['payment_from']; }
        if (loa_has_budget($conn)) { $set .= ', budget_amount=?'; $types .= 's'; $vals[] = $c['budget_amount']; }
        if (loa_has_cur($conn)) { $set .= ', budget_currency=?'; $types .= 's'; $vals[] = $c['budget_currency']; }
        if (loa_has_type($conn)) { $set .= ', request_type=?, request_type_other=?'; $types .= 'ss'; array_push($vals, $c['request_type'], $c['request_type_other']); }
        $ok = ap_exec($conn, 'UPDATE log_approvals SET ' . $set . ', status=? WHERE id=? AND status=?', $types . 'sis', ...array_merge($vals, ['PENDING', (int)$row['id'], $was]));
        // MySQL reports 0 rows when a PENDING edit changed only the receiving sections; that is not stale unless the status moved.
        if ($ok !== 1 && ($was !== 'PENDING' || (ap_rows($conn, 'SELECT status FROM log_approvals WHERE id=? FOR UPDATE', 'i', (int)$row['id'])[0]['status'] ?? '') !== 'PENDING')) throw new InvalidArgumentException(LOA_STALE);
        ap_exec($conn, "DELETE FROM log_approval_involved WHERE approval_id=? AND status IN ('OPEN','VIEW')", 'i', (int)$row['id']);
        loa_insert_involved($conn, (int)$row['id'], $c);
        loa_save_rev($conn, (int)$row['id'], $c);
        $dropped = apf_change($conn, 'loa', (int)$row['id'], $saved, $in['remove'] ?? []);
        $verb = $was === 'PENDING' ? 'Edited' : 'Resubmitted';
        loa_log($conn, $row, $a, $was === 'PENDING' ? 'EDIT' : 'RESUBMIT', $verb . ($saved ? ' with a new file.' : ($dropped ? ' with a file removed.' : '.')), $was, 'PENDING');
        $rm = trim((string)($in['remarks'] ?? ''));
        if ($rm !== '') loa_log($conn, $row, $a, 'REMARK', mb_substr($rm, 0, 500), 'PENDING', 'PENDING'); // shown to LOG under the attachment while it is the newest entry
    }, array_column($saved, 'path'));
    ap_unlink($dropped);
}

function loa_cancel($conn, array $a, $id) {
    $row = loa_get($conn, $id);
    if (!loa_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can cancel this request.');
    if (ap_log_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LOG request belongs to a payment request and cannot be cancelled here.');
    if (!in_array($row['status'], ['PENDING', 'RETURNED'], true)) throw new InvalidArgumentException(LOA_STALE);
    loa_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, 'UPDATE log_approvals SET status=? WHERE id=? AND status=?', 'sis', 'CANCELLED', (int)$row['id'], $row['status']) !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_log($conn, $row, $a, 'CANCEL', 'Request cancelled.', $row['status'], 'CANCELLED');
    });
}

/** John 2026-12-09: a cancelled request can be brought back to PENDING by its requesting section, then edited while pending. */
function loa_reopen($conn, array $a, $id) {
    $row = loa_get($conn, $id);
    if (!loa_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can reopen this request.');
    if (ap_log_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LOG request belongs to a payment request and cannot be reopened here.');
    if ($row['status'] !== 'CANCELLED') throw new InvalidArgumentException(LOA_STALE);
    loa_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, 'UPDATE log_approvals SET status=? WHERE id=? AND status=?', 'sis', 'PENDING', (int)$row['id'], 'CANCELLED') !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_log($conn, $row, $a, 'REOPEN', 'Request reopened.', 'CANCELLED', 'PENDING');
    });
}

/** John 2026-12-04: requester pulls an APPROVED request back for changes while no section has started. It becomes RETURNED so the normal edit + resubmit flow brings it back to LOG. */
function loa_revise($conn, array $a, $id, $reason) {
    $row = loa_get($conn, $id);
    if (!loa_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can request a revision.');
    if (ap_log_link($conn, (int)$row['id'])) throw new InvalidArgumentException('This LOG request belongs to a payment request and cannot be revised here.');
    if (!loa_can_revise($row)) throw new InvalidArgumentException(LOA_STALE);
    $reason = trim((string)$reason);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('Add a short reason so LOG knows what changes.');
    if (mb_strlen($reason) > 500) throw new InvalidArgumentException('Reason is too long (max 500 characters).');
    loa_tx($conn, function () use ($conn, $a, $row, $reason) {
        $noRel = ap_releases_log_ready($conn) ? ' AND NOT EXISTS (SELECT 1 FROM acc_payment_releases WHERE log_approval_id=' . (int)$row['id'] . ')' : '';
        if (ap_exec($conn, "UPDATE log_approvals SET status='RETURNED', ceo_comment=? WHERE id=? AND status='APPROVED' AND NOT EXISTS (SELECT 1 FROM log_approval_involved WHERE approval_id=? AND status='DONE')" . $noRel,
            'sii', $reason, (int)$row['id'], (int)$row['id']) !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_log($conn, $row, $a, 'REVISE', 'Revision requested: ' . $reason, 'APPROVED', 'RETURNED');
    });
}

/** Revision is allowed only while the request is APPROVED and every involved section is still OPEN. */
function loa_can_revise($row) {
    if (!$row || $row['status'] !== 'APPROVED' || !empty($row['rel_n'])) return false;
    foreach ($row['involved'] ?? [] as $i) if (!in_array((string)$i['status'], ['OPEN', 'VIEW'], true)) return false;
    return true;
}

function loa_mark_done($conn, array $a, $id, $note) {
    $row = loa_get($conn, $id);
    if (!loa_can_act($row, $a)) throw new InvalidArgumentException(LOA_STALE);
    if (in_array($a['department'], ['ACCOUNTING', 'CASH MANAGEMENT'], true) && loa_treasury_mode($conn, $row)) throw new InvalidArgumentException(odav_send_off($conn, 'loa') ? 'Use the Done button on the request page.' : 'This request is paid through Treasury.');
    $note = trim((string)$note);
    if (mb_strlen($note) > 500) throw new InvalidArgumentException('Note is too long (max 500 characters).');
    loa_tx($conn, function () use ($conn, $a, $row, $note) {
        if (ap_exec($conn, "UPDATE log_approval_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW() WHERE approval_id=? AND department=? AND sort_no>=2 AND status='OPEN'",
            'isis', $a['user_id'], $note === '' ? null : $note, (int)$row['id'], $a['department']) !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_log($conn, $row, $a, 'DONE', $a['department'] . ' marked done.' . ($note === '' ? '' : ' ' . $note), 'APPROVED', 'APPROVED');
    });
}

/** V2.1018 treasury mode: budget > 0, an ACCOUNTING receiver row, no linked payment ticket. Such requests are paid via Treasury releases. */
function loa_treasury_mode($conn, $row) {
    if (!$row || (float)($row['budget_amount'] ?? 0) <= 0 || !ap_releases_log_ready($conn) || ap_log_link($conn, (int)$row['id'])) return false;
    foreach (loa_primary_receivers($row) as $i) if ((string)$i['department'] === 'ACCOUNTING') return true;
    return false;
}

function loa_releases($conn, $id) {
    return ap_releases_log_ready($conn) ? ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE log_approval_id=? ORDER BY release_no', 'i', (int)$id) : [];
}

/** Accounting section (or acting admin) with an Accounting receiver row, never the requester. */
function loa_acc_can($row, array $a) {
    if (!$row || ((string)$a['department'] !== 'ACCOUNTING' && empty($a['is_admin']))) return false;
    if ((int)$row['requester_id'] === (int)$a['user_id']) return false;
    foreach (loa_primary_receivers($row) as $i) if ((string)$i['department'] === 'ACCOUNTING') return true;
    return false;
}

/** Accounting row of the request locked for update, with every treasury precondition checked. Call inside loa_tx. */
function loa_lock_acc($conn, $id, $needStatus) {
    $r = ap_rows($conn, 'SELECT * FROM log_approvals WHERE id=? FOR UPDATE', 'i', (int)$id)[0] ?? null;
    if (!$r || (string)$r['status'] !== 'APPROVED') throw new InvalidArgumentException(LOA_STALE);
    $acc = ap_rows($conn, "SELECT status FROM log_approval_involved WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 LIMIT 1", 'i', (int)$id)[0] ?? null;
    if (!$acc || (string)$acc['status'] !== $needStatus) throw new InvalidArgumentException(LOA_STALE);
    return $r;
}

/** Accounting sends one release (max 5, sum <= budget) to Treasury. Returns the release number. */
function loa_add_release($conn, array $a, $id, $amount) {
    $amt = ap_amount($amount);
    $row = loa_get($conn, $id);
    if (!loa_acc_can($row, $a) || !loa_treasury_mode($conn, $row)) throw new InvalidArgumentException('Only Accounting can send this request to Treasury.');
    if (odav_send_off($conn, 'loa')) throw new InvalidArgumentException('Sending to Treasury is turned off. Use the Done button.');
    return loa_tx($conn, function () use ($conn, $a, $row, $amt) {
        $r = loa_lock_acc($conn, $row['id'], 'OPEN');
        $s = ap_rows($conn, 'SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM acc_payment_releases WHERE log_approval_id=?', 'i', (int)$r['id'])[0];
        if ((int)$s['n'] >= 5) throw new InvalidArgumentException('A request can have at most 5 releases.');
        if (ap_centavos($s['total']) + ap_centavos($amt) > ap_centavos($r['budget_amount'])) throw new InvalidArgumentException('Releases cannot exceed the request budget.');
        $no = (int)$s['n'] + 1;
        if ($no === 5 && ap_centavos($s['total']) + ap_centavos($amt) !== ap_centavos($r['budget_amount'])) throw new InvalidArgumentException('The 5th release must be the full remaining amount so the request can complete.');
        ap_exec($conn, "INSERT INTO acc_payment_releases (ticket_id,log_approval_id,release_no,amount,status,sent_by,sent_at) VALUES (NULL,?,?,?,'SENT',?,NOW())", 'iisi', (int)$r['id'], $no, $amt, $a['user_id']);
        loa_log($conn, $r, $a, $no === 1 ? 'SEND_TREASURY' : 'ADD_RELEASE', 'Release #' . $no . ' (PHP ' . number_format((float)$amt, 2) . ') sent to Treasury.', 'APPROVED', 'APPROVED');
        return $no;
    });
}

/** Accounting returns the request to the requester before any release exists. Request stays APPROVED; the Accounting row becomes RETURN. */
function loa_acc_return($conn, array $a, $id, $remark) {
    $row = loa_get($conn, $id);
    if (!loa_acc_can($row, $a) || !loa_treasury_mode($conn, $row)) throw new InvalidArgumentException('Only Accounting can return this request.');
    $remark = trim((string)$remark);
    if (mb_strlen($remark) < 3 || mb_strlen($remark) > 500) throw new InvalidArgumentException('Add a remark for the requester (3 to 500 characters).');
    loa_tx($conn, function () use ($conn, $a, $row, $remark) {
        $r = loa_lock_acc($conn, $row['id'], 'OPEN');
        if (ap_exec($conn, "UPDATE log_approval_involved SET status='RETURN', done_note=?, done_by=? WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN' AND NOT EXISTS (SELECT 1 FROM acc_payment_releases WHERE log_approval_id=?)",
            'siii', $remark, $a['user_id'], (int)$r['id'], (int)$r['id']) !== 1) throw new InvalidArgumentException('Return is no longer possible: a release was already sent.');
        if (odav_ready($conn, 'loa')) ap_exec($conn, "UPDATE log_approval_involved SET cutoff_date=NULL, cutoff_by=NULL, cutoff_at=NULL WHERE approval_id=? AND department='ACCOUNTING'", 'i', (int)$r['id']);
        loa_log($conn, $r, $a, 'ACC_RETURN', 'Accounting returned the request: ' . $remark, 'APPROVED', 'APPROVED');
    });
}

/** Requester fixes a request Accounting returned; the Accounting row goes back to OPEN. Request stays APPROVED, receivers are not editable. */
function loa_acc_resubmit($conn, array $a, $id, array $in, $upload) {
    $row = loa_get($conn, $id);
    if (!loa_is_requester_section($row, $a)) throw new InvalidArgumentException('Only the requesting section can resubmit this request.');
    if ($row['status'] !== 'APPROVED') throw new InvalidArgumentException(LOA_STALE);
    $in['involved_1'] = array_column(loa_requesters($row), 'department');
    $in['involved_2'] = array_column(loa_receivers($row), 'department');
    $c = loa_clean_input($in);
    if ($c['budget_amount'] === null) throw new InvalidArgumentException('Budget is required while Accounting is handling this request.');
    $saved = apf_store($conn, 'loa', $upload);
    $dropped = [];
    $again = loa_tx($conn, function () use ($conn, $a, $row, $c, $saved, $in, &$dropped) {
        $r = loa_lock_acc($conn, $row['id'], 'RETURN');
        $set = 'description=?, date_needed=?, payee=?, budget_amount=?, request_type=?, request_type_other=?';
        $types = 'ssssss';
        $vals = [$c['description'], $c['date_needed'], $c['payee'], $c['budget_amount'], $c['request_type'], $c['request_type_other']];
        if (loa_has_cur($conn)) { $set .= ', budget_currency=?'; $types .= 's'; $vals[] = $c['budget_currency']; }
        if (loa_has_payfrom($conn)) { $set .= ', payment_from=?'; $types .= 's'; $vals[] = $c['payment_from']; }
        $oldCur = (string)($r['budget_currency'] ?? '') ?: 'PHP';
        $newCur = loa_has_cur($conn) ? ((string)($c['budget_currency'] ?? '') ?: 'PHP') : $oldCur;
        $again = ap_centavos($r['budget_amount']) !== ap_centavos($c['budget_amount']) || $oldCur !== $newCur; // John 2026-12-28: a new amount needs a new approval
        if ($again) $set .= ", status='PENDING', updated_at=NOW()";
        if (ap_exec($conn, 'UPDATE log_approvals SET ' . $set . " WHERE id=? AND status='APPROVED'", $types . 'i', ...array_merge($vals, [(int)$r['id']])) < 0) throw new InvalidArgumentException(LOA_STALE);
        if (ap_exec($conn, "UPDATE log_approval_involved SET status='OPEN', done_note=NULL, done_by=NULL WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='RETURN'", 'i', (int)$r['id']) !== 1) throw new InvalidArgumentException(LOA_STALE);
        loa_save_rev($conn, (int)$r['id'], $c);
        $dropped = apf_change($conn, 'loa', (int)$r['id'], $saved, $in['remove'] ?? []);
        if ($again) loa_log($conn, $r, $a, 'ACC_RESUBMIT', 'Budget changed from ' . $oldCur . ' ' . number_format((float)$r['budget_amount'], 2) . ' to ' . $newCur . ' ' . number_format((float)$c['budget_amount'], 2) . ($saved ? ', with a new file' : '') . '. Sent back to LOG for approval.', 'APPROVED', 'PENDING');
        else loa_log($conn, $r, $a, 'ACC_RESUBMIT', $saved ? 'Resubmitted to Accounting with a new file.' : 'Resubmitted to Accounting.', 'APPROVED', 'APPROVED');
        return $again;
    }, array_column($saved, 'path'));
    ap_unlink($dropped);
    return $again;
}

/** Treasury (or admin, not the requester) marks one LOG release paid with the NetSuite control number.
    Returns 'DONE' when the paid releases add up to the budget (Accounting + Treasury receiver rows close), else 'SENT'. */
function loa_release_paid($conn, array $apActor, $releaseId, $ctrl) {
    if (!ap_releases_log_ready($conn)) throw new InvalidArgumentException('Treasury releases are not installed yet.');
    if (empty($apActor['is_cash']) && empty($apActor['is_admin'])) throw new InvalidArgumentException('Only Treasury can do this.');
    $ctrl = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string)$ctrl));
    if ($ctrl === '' || mb_strlen($ctrl) > 80) throw new InvalidArgumentException('Enter the NetSuite control number (max 80 characters).');
    $rel = ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE id=? AND log_approval_id IS NOT NULL LIMIT 1', 'i', (int)$releaseId)[0] ?? null;
    $row = $rel ? loa_get($conn, $rel['log_approval_id']) : null;
    if (!$row) throw new InvalidArgumentException('LOG request not found.');
    if ((int)$row['requester_id'] === (int)$apActor['user_id']) throw new InvalidArgumentException('You cannot process a request you submitted.');
    $a = loa_actor();
    return loa_tx($conn, function () use ($conn, $a, $rel, $apActor, $ctrl) {
        $r = ap_rows($conn, 'SELECT * FROM log_approvals WHERE id=? FOR UPDATE', 'i', (int)$rel['log_approval_id'])[0] ?? null;
        if (!$r || (string)$r['status'] !== 'APPROVED') throw new InvalidArgumentException(LOA_STALE);
        if (ap_rows($conn, 'SELECT id FROM acc_payment_releases WHERE log_approval_id=? AND release_ref=? AND id<>? LIMIT 1', 'isi', (int)$r['id'], $ctrl, (int)$rel['id'])) throw new InvalidArgumentException('This control number is already used on another release of this request.');
        if (ap_exec($conn, "UPDATE acc_payment_releases SET status='RELEASED', released_by=?, released_at=CURDATE(), release_ref=? WHERE id=? AND log_approval_id=? AND status='SENT'", 'isii', (int)$apActor['user_id'], $ctrl, (int)$rel['id'], (int)$r['id']) !== 1) {
            throw new InvalidArgumentException('This request was changed by someone else. Reload and try again.');
        }
        loa_log($conn, $r, $a, 'RELEASE_PAID', 'Release #' . (int)$rel['release_no'] . ' (PHP ' . number_format((float)$rel['amount'], 2) . ') paid, NetSuite control no. ' . $ctrl . '.', 'APPROVED', 'APPROVED');
        $paid = ap_rows($conn, "SELECT COALESCE(SUM(amount),0) s FROM acc_payment_releases WHERE log_approval_id=? AND status='RELEASED'", 'i', (int)$r['id'])[0]['s'];
        if (ap_centavos($paid) !== ap_centavos($r['budget_amount'])) return 'SENT';
        // Each department keeps the time of its own last action: Accounting = its last release sent, Treasury = this payment.
        $last = ap_rows($conn, 'SELECT sent_by, sent_at FROM acc_payment_releases WHERE log_approval_id=? ORDER BY release_no DESC LIMIT 1', 'i', (int)$r['id'])[0];
        ap_exec($conn, "UPDATE log_approval_involved SET status='DONE', done_by=?, done_note='Paid via Treasury', done_at=? WHERE approval_id=? AND sort_no>=2 AND department='ACCOUNTING' AND status='OPEN'", 'isi', (int)$last['sent_by'], $last['sent_at'], (int)$r['id']);
        ap_exec($conn, "UPDATE log_approval_involved SET status='DONE', done_by=?, done_note='Paid via Treasury', done_at=NOW() WHERE approval_id=? AND sort_no>=2 AND department='CASH MANAGEMENT' AND status='OPEN'", 'ii', (int)$apActor['user_id'], (int)$r['id']);
        loa_log($conn, $r, $a, 'COMPLETE', 'All releases paid. Accounting part complete.', 'APPROVED', 'APPROVED');
        return 'DONE';
    });
}

/** Treasury tab: treasury-mode LOG requests that have releases, newest first, each with 'releases'. Staff/CEO/Treasury/admin only. */
function loa_treasury_list($conn, array $apActor) {
    if (!ap_releases_log_ready($conn) || (!$apActor['is_staff'] && !ordesk_is_log_approver() && empty($apActor['is_cash']))) return [];
    // shortcut: newest 500 only, add paging if the list grows past that
    $rows = ap_rows($conn, 'SELECT a.* FROM log_approvals a WHERE EXISTS (SELECT 1 FROM acc_payment_releases r WHERE r.log_approval_id=a.id) ORDER BY a.id DESC LIMIT 500');
    $map = [];
    if ($rows) {
        $ids = array_map('intval', array_column($rows, 'id'));
        foreach (ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE log_approval_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY log_approval_id, release_no', str_repeat('i', count($ids)), ...$ids) as $r) $map[(int)$r['log_approval_id']][] = $r;
    }
    foreach ($rows as &$r) { $r['releases'] = $map[(int)$r['id']] ?? []; $r['rel_n'] = count($r['releases']); }
    unset($r);
    return $rows;
}

function loa_list($conn, array $a, array $f = []) {
    $all = $a['is_approver'] || $a['is_admin'];
    if (!$all && $a['department'] === '' && $a['user_id'] <= 0) return [];
    $where = [];
    $types = '';
    $params = [];
    $add = function ($sql, $t, $v) use (&$where, &$types, &$params) { $where[] = $sql; $types .= $t; $params[] = $v; };
    if (!$all && ($a['department'] === '' || ordesk_own_requests_only())) { $where[] = 'requester_id=?'; $types .= 'i'; $params[] = $a['user_id']; }
    elseif (!$all) { $where[] = '(requester_department=? OR requester_id=?)'; $types .= 'si'; array_push($params, $a['department'], $a['user_id']); }
    $status = array_key_exists('status', $f) ? strtoupper((string)$f['status']) : ($a['is_approver'] ? 'PENDING' : '');
    if (isset(loa_statuses()[$status])) $add('status=?', 's', $status);
    if (!empty($f['group'])) $add('requester_group=?', 's', strtoupper((string)$f['group']));
    if (!empty($f['section'])) $add('requester_department=?', 's', strtoupper((string)$f['section']));
    if (!empty($f['priority']) && isset(loa_priorities()[strtoupper((string)$f['priority'])])) $add('priority=?', 's', strtoupper((string)$f['priority']));
    if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f['from'])) $add('created_at>=?', 's', $f['from'] . ' 00:00:00');
    if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f['to'])) $add('created_at<=?', 's', $f['to'] . ' 23:59:59');
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
        // 001, 0001, LOG-001 and LOG-0001 all search the numeric part of the stored LOG-NNNN. shortcut: "1" also hits 0010-0019, tighten if that annoys.
        $noLike = preg_match('/^(?:LOG-)?(\d{1,9})$/i', $q, $m) ? '%' . (ltrim($m[1], '0') === '' ? '0' : ltrim($m[1], '0')) . '%' : $like;
        $typeSql = loa_has_type($conn) ? ' OR request_type_other LIKE ?' : '';
        $where[] = '(approval_no LIKE ? OR requester_name LIKE ? OR description LIKE ?' . $typeSql . ')';
        $types .= 'sss' . ($typeSql ? 's' : '');
        array_push($params, $noLike, $like, $like);
        if ($typeSql) $params[] = $like;
    }
    // shortcut: newest 500 only, add paging if the queue grows past that
    $sql = 'SELECT * FROM log_approvals' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC, id DESC LIMIT 500';
    return loa_attach_involved($conn, ap_rows($conn, $sql, $types, ...$params));
}

function loa_to_act($conn, array $a) {
    if ($a['department'] === '') return [];
    $rows = ap_rows($conn, "SELECT a.* FROM log_approvals a JOIN log_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.sort_no>=2 ORDER BY (i.status='OPEN') DESC, a.decided_at DESC, a.id DESC LIMIT 500", // Done rows stay as this department's history
        's', $a['department']);
    return loa_attach_involved($conn, $rows);
}

function loa_counts($conn, array $a) {
    $out = array_fill_keys(array_keys(loa_statuses()), 0);
    $all = $a['is_approver'] || $a['is_admin'];
    if ($all || $a['department'] !== '' || $a['user_id'] > 0) {
        $rows = $all
            ? ap_rows($conn, 'SELECT status, COUNT(*) n FROM log_approvals GROUP BY status')
            : ($a['department'] === '' || ordesk_own_requests_only()
                ? ap_rows($conn, 'SELECT status, COUNT(*) n FROM log_approvals WHERE requester_id=? GROUP BY status', 'i', $a['user_id'])
                : ap_rows($conn, 'SELECT status, COUNT(*) n FROM log_approvals WHERE (requester_department=? OR requester_id=?) GROUP BY status', 'si', $a['department'], $a['user_id']));
        foreach ($rows as $r) if (isset($out[$r['status']])) $out[$r['status']] = (int)$r['n'];
    }
    $out['TO_ACT'] = 0;
    if ($a['department'] !== '') {
        $out['TO_ACT'] = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM log_approvals a JOIN log_approval_involved i ON i.approval_id=a.id WHERE a.status='APPROVED' AND i.department=? AND i.status='OPEN' AND i.sort_no>=2", 's', $a['department'])[0]['n'] ?? 0);
    }
    return $out;
}

/* ---------- V2.1009 Dashboard tab (John 2026-12-03): every LOG Ticketing user, scoped to what they already see ---------- */

/** Own department's requests + requests that involve it. Same visibility as My Requests / Involved, no new permission. */
function loa_dash_rows($conn, array $a) {
    $seen = [];
    $out = [];
    foreach (array_merge(loa_list($conn, $a, ['status' => '']), loa_to_act($conn, $a)) as $r) {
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
function loa_dash_model(array $rows, $today = null, $secLabel = null) {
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
        $t = loa_type_label($r);
        $t = $t === '' ? 'Not set' : (strpos($t, 'Other') === 0 ? 'Other' : $t);
        $rc = loa_receivers($r)[0] ?? null; // shortcut: dashboard groups by the first receiver only, split per receiver if John asks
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
