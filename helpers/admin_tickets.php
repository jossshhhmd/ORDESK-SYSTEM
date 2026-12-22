<?php
/* V2.1013 Admin Ticketing (Approval + Booking). All permission rules live here (page, file endpoint, form page, setup page and check.php share them).
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (detail goes to error_log).
   Reuses Accounting helpers (no copies): ap_rows, ap_exec, ap_tx, ap_unlink, ap_store_files, ap_amount, ap_form_token*.

   ===== CONTRACT (for the UI: admin_tickets.php views, adl_branch_setup.php, admin_ticket_form.php) =====
   Page admin_tickets.php: GET ?mode=new|mine|adl|queue|view. new: &type=APPROVAL|BOOKING. view: &id=N. queue filters (GET): type, status, q.
   Controller (already done) exposes to the views: $actor, $ready (adt_ready), $mode, $counts [mine,adl,queue], $rows (list modes), $ticket (view mode,
   adt_get row, permission already checked), $newType, $loadError, $old (re-fill values after a failed POST), h(), adtx_take('success'|'error'), adtx_url().
   Every POST form: method=post enctype=multipart/form-data, csrf_field(), and the actions below. Forms that save/send also carry
   <input type=hidden name=form_token value="<?= ap_form_token() ?>"> (one-time; a new token per page render).
     action=save_draft | send       (new ticket, or an existing DRAFT: add ticket_id)  fields: ticket_type APPROVAL|BOOKING (new only)
     BOTH TYPES (V2.1015): requesting_dept (defaults to the requester's department), receivers[] (1 or more department codes, not the requesting one; picker = adt_dept_groups(); requesting picker = adt_requesting_groups($a)).
     action=resend                  ticket_id (FOR_REVISION; adt_can_edit)  same item/contact fields
       APPROVAL fields: items[N][name], items[N][description], items[N][amount], items[N][id] (existing item id on edit/resend, else omit),
                        file inputs items[N][photo] and items[N][receipt] (JPEG or PDF; omit = keep the existing file). N = 0..9 (max 10 rows).
       BOOKING fields:  contact_person, contact_number, drop_pin_url (map link or plain location), pickup_location (Branch requesters only)
     action=decide                  ticket_id, decision ADL_APPROVE|ADL_REVISION|ADMIN_APPROVE|ADMIN_REVISION|ADMIN_REJECT|BOOKED,
                                    remarks (required for *_REVISION and ADMIN_REJECT, 3-2000), tracking_no (BOOKED only, 3-60)
     action=cancel                  ticket_id
     action=delete_draft            ticket_id
     action=request_fix             ticket_id (adt_can_request_fix), tracking_no, courier, company, vehicle, req_date, req_time, reason
     action=decide_fix              ticket_id (adt_can_decide_fix), decision CONFIRM|DECLINE, fix_at (the request shown), remarks (DECLINE only)
     action=update_delivery         ticket_id (adt_can_track: SELF = requester, ADMIN = Admin section), delivery_status, stop_date, stop_from, stop_to, done_date, done_time, stops, distance_km, price, payment
     V2.1076 courier (Delivery tickets of adt_courier_on departments only): courier, company, vehicle, req_date, req_time, booked_by ADMIN|SELF,
       tracking_no (SELF only; send goes straight to BOOKED) on save_draft|send|resend.
   Setup page adl_branch_setup.php (System Admin only): POST action=save_assignments, adl_user_id, branches[] (branch codes). Read: adt_adl_users, adt_branch_options,
     adt_assignments (branch => adl_user_id), adt_pending_by_branch (branch => PENDING_ADL count).
   Download buttons: adt_can_form($row,$a) = APPROVAL + (PENDING_INVOLVED|APPROVED) + adt_can_view. Files: admin_ticket_file.php?id=<file id> (file rows are in $ticket['items'][i]['files']['ITEM_PHOTO'|'RECEIPT']).

   API ($a = adt_actor(); $row = adt_get() row incl. 'items' [item + 'files' => [KIND => file row]])
   adt_ready($conn): bool                          all 6 tables exist
   adt_statuses(), adt_types(): [CODE => Label]     DRAFT, PENDING_ADL, PENDING_ADMIN, FOR_REVISION, APPROVED, BOOKED, REJECTED, CANCELLED / APPROVAL, BOOKING
   adt_actor(): array                              user_id,email,name,role,raw_role,department,branch,is_branch,is_adl,is_admin_office,is_admin,is_admin_mode
   adt_get($conn,$id): ?array; adt_file($conn,$fileId): ?array (file row); adt_logs($conn,$id): array
   adt_can_create($a), adt_can_queue($a), adt_can_view($row,$a), adt_can_edit($row,$a), adt_can_cancel($row,$a), adt_can_adl($row,$a), adt_can_admin($row,$a), adt_can_form($row,$a): bool
   adt_scope_match($row,$a): bool                  BRANCH row = same branch; HO row = same department
   adt_save($conn,$a,$id,array $in,$files,$send): int   $id 0 = new; $files = $_FILES['items'] ?? null; returns ticket id; $send false = draft
   adt_decide($conn,$a,$id,$decision,$remarks,$tracking): string new status; V2.1016 adds INVOLVED_APPROVE | INVOLVED_REVISION (adt_can_involved) and ADMIN_APPROVE -> PENDING_INVOLVED when the ticket has involved departments
   adt_cancel($conn,$a,$id): void; adt_delete_draft($conn,$a,$id): void
   adt_list($conn,$a,$mode,array $f=[]): array     mode mine|adl|queue; $f: type, status, q; rows carry item_count
   adt_counts($conn,$a): array                     [mine, adl, queue]
   adt_adl_for_branch($conn,$branch): ?int         ACTIVE ADL user who owns the branch
   adt_branch_options / adt_adl_users / adt_assignments / adt_pending_by_branch / adt_save_assignments($conn,$a,$adlUserId,array $branches): see above */
require_once __DIR__ . '/accounting_payments.php';
require_once __DIR__ . '/admin_user_control.php';
require_once __DIR__ . '/log_approvals.php';

const ADT_STALE = 'This ticket was already updated. Refresh the page.';
const ADT_MAX_ITEMS = 10;
const ADT_DROPS = ['Booking', 'Purchase Supplies', 'For Purchase', 'Permit']; // fixed list for the item "Drop"; stored in admin_ticket_items.item_name
const ADT_MAX_FILES = 10; // files per item (item pictures + receipts together)
const ADT_COURIERS = ['Transportify' => ['T', '#2f7d32'], 'Lalamove' => ['L', '#c2540a']]; // name => [badge, colour]
const ADT_DLV_STATUSES = ['Waiting For Pickup' => '#b7791f', 'In Transit' => '#075bcf', 'Completed' => '#15803d', 'Cancelled' => '#b42318'];
const ADT_PAYMENTS = ['Credit', 'Cash'];
const ADT_FIX_FIELDS = ['tracking_no' => 'Tracking #', 'courier' => 'Courier', 'company' => 'Company', 'vehicle' => 'Vehicle', 'requested_at' => 'Requested by (date and time)'];
// Stored users.department values: PMMD, the Admin section, and Inventory Management with everything under it (John 2026-12-22).
const ADT_COURIER_DEPTS = ['PMMD', 'PMDD', 'ADMIN OFFICE', 'INVENTORY MANAGEMENT', 'STOCK MANAGEMENT', 'SW STOCK MANAGEMENT', 'STOCK CONTROL', 'STOCK MANAGEMENT / STOCK CONTROL', 'PRODUCTION', 'PRODUCTION SW'];

/** V2.1076 table check, kept apart from adt_ready(): without the migration the module works as before. */
function adt_delivery_ready($conn) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'admin_ticket_delivery'");
    return $r && mysqli_num_rows($r) > 0;
}
/** Courier fields: head-office requester in a courier department. $row = null for a new ticket. */
function adt_courier_on($conn, $row, array $a) {
    $branch = $row ? $row['requester_type'] === 'BRANCH' : $a['is_branch'];
    $dept = strtoupper((string)($row ? $row['requester_department'] : $a['department']));
    return !$branch && in_array($dept, ADT_COURIER_DEPTS, true) && adt_delivery_ready($conn);
}
/** "Y-m-d" + "H:i" => "Y-m-d H:i:00"; both blank => null unless required; half filled or impossible => error. */
function adt_datetime($date, $time, $label, $required) {
    $date = trim((string)$date); $time = trim((string)$time);
    if ($date === '' && $time === '' && !$required) return null;
    $d = DateTime::createFromFormat('!Y-m-d H:i', "$date $time");
    if (!$d || $d->format('Y-m-d H:i') !== "$date $time") throw new InvalidArgumentException("Enter the $label.");
    return $d->format('Y-m-d H:i:s');
}
function adt_clean_courier(array $in, $strict) {
    $courier = trim((string)($in['courier'] ?? ''));
    if (($strict || $courier !== '') && !isset(ADT_COURIERS[$courier])) throw new InvalidArgumentException('Choose the courier: ' . implode(' or ', array_keys(ADT_COURIERS)) . '.');
    $text = [];
    foreach (['company', 'vehicle'] as $k) {
        $v = trim((string)($in[$k] ?? ''));
        if (($strict && $v === '') || mb_strlen($v) > 100) throw new InvalidArgumentException("Enter the $k (up to 100 characters).");
        $text[$k] = $v === '' ? null : $v;
    }
    if ($text['company'] !== null) $text['company'] = mb_strtoupper($text['company']);
    return [$courier === '' ? null : $courier, $text['company'], $text['vehicle'], adt_datetime($in['req_date'] ?? '', $in['req_time'] ?? '', 'requested date and time', $strict)];
}

function adt_tracking($v) {
    $v = trim((string)$v);
    if (mb_strlen($v) < 3 || mb_strlen($v) > 60) throw new InvalidArgumentException('Enter the tracking number (3 to 60 characters).');
    return $v;
}

function adt_ready($conn) {
    static $ready = null;
    if ($ready !== null) return $ready;
    foreach (['admin_tickets', 'admin_ticket_items', 'admin_ticket_files', 'admin_ticket_logs', 'admin_ticket_seq', 'adl_branch_assignments', 'admin_ticket_departments', 'admin_ticket_item_notes', 'admin_ticket_marks'] as $table) {
        $r = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        if (!$r || mysqli_num_rows($r) === 0) return $ready = false;
    }
    return $ready = true;
}

function adt_statuses() {
    return ['DRAFT' => 'Draft', 'PENDING_ADL' => 'Waiting for ADL', 'PENDING_ADMIN' => 'Waiting for Admin', 'PENDING_INVOLVED' => 'Approved by Admin', 'FOR_REVISION' => 'For Revision', 'APPROVED' => 'Approved', 'BOOKED' => 'Booked', 'REJECTED' => 'Rejected', 'CANCELLED' => 'Cancelled'];
}

function adt_types() {
    return ['APPROVAL' => 'Approval', 'BOOKING' => 'Delivery'];
}

/** Effective session (Admin Access acting mode included). Acting mode may create and decide as the acted user (John 2026-12-07, for testing); the log names the real System Admin. */
function adt_actor() {
    $raw = ordesk_raw_role();
    $staff = in_array($raw, ['STAFF', 'MANAGER'], true); // a Team Coordinator (TC) never decides
    return [
        'user_id' => intval($_SESSION['user_id'] ?? 0),
        'email' => (string)($_SESSION['email'] ?? ''),
        'name' => (string)($_SESSION['full_name'] ?? ''),
        'role' => ordesk_current_role(),
        'raw_role' => $raw,
        'department' => ordesk_current_department(),
        'branch' => strtoupper(trim((string)($_SESSION['branch'] ?? ''))),
        'is_branch' => ordesk_is_branch_user(),
        'is_adl' => $staff && ordesk_is_adl_team(),
        'is_admin_office' => $staff && ordesk_is_admin_office_team(),
        'is_admin' => ordesk_is_admin(),
        'is_admin_mode' => ordesk_admin_mode_active(),
    ];
}

/** Department picker, same list as the LGT request form (EXECUTIVE and ADMIN are not request departments). */
function adt_dept_groups() {
    $g = ordesk_department_groups();
    unset($g['EXECUTIVE'], $g['ADMIN']);
    $g['MANPOWER PLANNING'] = array_values(array_diff($g['MANPOWER PLANNING'] ?? [], ['MANPOWER PLANNING']));
    return $g;
}
function adt_dept_list() { return array_merge(...array_values(adt_dept_groups())); }
/** John 2026-12-22: the requesting list is the account's own sections, same as LGT/LOG Approvals. Unknown department = all groups. */
function adt_requesting_groups(array $a) { return loa_requesting_groups($a + ['group' => loa_group_of($a['department'] ?? '')]); }
/** Requesting-side name as LGT/LOG shows it. */
function adt_req_title($s) { return loa_manager_heads()[$s] ?? loaf_title($s); }
/** Display name only; the stored value stays the department code. */
function adt_dept_title($s) {
    $s = trim((string)$s);
    if ($s === 'STOCK MANAGEMENT') return 'Stock Control';
    if ($s === 'ADMIN OFFICE') return 'Admin Section';
    $t = ucwords(strtolower($s), ' /-');
    $t = preg_replace_callback('/\b(Mis|Hr|Pmmd|Pmdd|Adl|Sm)\b/', function ($m) { return strtoupper($m[1]); }, $t);
    return str_replace(' And ', ' and ', $t);
}

/** V2.1016: the stored kind keeps the (item_id, kind) unique key: ITEM_PHOTO, ITEM_PHOTO2 .. ITEM_PHOTO10, RECEIPT, RECEIPT2 .. The role is the kind without its number. */
function adt_kind_role($kind) { return rtrim((string)$kind, '0123456789'); }
function adt_free_kind($role, array $taken) {
    for ($i = 1; $i <= ADT_MAX_FILES; $i++) { $k = $i === 1 ? $role : $role . $i; if (!in_array($k, $taken, true)) return $k; }
    throw new InvalidArgumentException('An entry can have at most ' . ADT_MAX_FILES . ' files.');
}
function adt_item_files(array $it) { return $it['files'] ? array_merge(...array_values($it['files'])) : []; }

function adt_get($conn, $id) {
    $row = ap_rows($conn, 'SELECT * FROM admin_tickets WHERE id=? LIMIT 1', 'i', (int)$id)[0] ?? null;
    if (!$row) return null;
    $row['items'] = ap_rows($conn, 'SELECT * FROM admin_ticket_items WHERE ticket_id=? ORDER BY sort_no, id', 'i', (int)$id);
    $files = [];
    foreach (ap_rows($conn, 'SELECT * FROM admin_ticket_files WHERE ticket_id=? ORDER BY id', 'i', (int)$id) as $f) $files[(int)$f['item_id']][adt_kind_role($f['kind'])][] = $f; // role => list of files
    $notes = [];
    foreach (ap_rows($conn, 'SELECT n.item_id, n.description FROM admin_ticket_item_notes n JOIN admin_ticket_items i ON i.id=n.item_id WHERE i.ticket_id=?', 'i', (int)$id) as $n) $notes[(int)$n['item_id']] = $n['description'];
    foreach ($row['items'] as &$it) { $it['files'] = $files[(int)$it['id']] ?? []; $it['description'] = $notes[(int)$it['id']] ?? ''; }
    unset($it);
    $row['requesting'] = ''; $row['receivers'] = [];
    foreach (ap_rows($conn, 'SELECT kind, department FROM admin_ticket_departments WHERE ticket_id=? ORDER BY sort_no, id', 'i', (int)$id) as $d) {
        if ($d['kind'] === 'REQ') $row['requesting'] = $d['department']; else $row['receivers'][] = $d['department'];
    }
    $row['marks'] = [];
    foreach (ap_rows($conn, 'SELECT * FROM admin_ticket_marks WHERE ticket_id=?', 'i', (int)$id) as $m) $row['marks'][$m['department']] = $m;
    $row['delivery'] = $row['ticket_type'] === 'BOOKING' && adt_delivery_ready($conn) ? (ap_rows($conn, 'SELECT * FROM admin_ticket_delivery WHERE ticket_id=?', 'i', (int)$id)[0] ?? null) : null;
    return $row;
}

function adt_file($conn, $fileId) {
    return ap_rows($conn, 'SELECT * FROM admin_ticket_files WHERE id=? LIMIT 1', 'i', (int)$fileId)[0] ?? null;
}

function adt_logs($conn, $id) {
    return ap_rows($conn, 'SELECT * FROM admin_ticket_logs WHERE ticket_id=? ORDER BY id', 'i', (int)$id);
}

/** BRANCH ticket = same branch; HO ticket = same department. The ticket snapshots requester_type, so no section mapping is needed. */
function adt_scope_match($row, array $a) {
    if (!$row) return false;
    if ((string)$row['requester_type'] === 'BRANCH') return $a['is_branch'] && $a['branch'] !== '' && strtoupper((string)$row['requester_branch']) === $a['branch'];
    return !$a['is_branch'] && $a['department'] !== '' && (string)$row['requester_department'] === $a['department'];
}

function adt_can_create(array $a) {
    return $a['user_id'] > 0 && !$a['is_admin'] && $a['department'] !== '';
}

function adt_can_queue(array $a) {
    return $a['is_admin_office'] || $a['is_admin'] || $a['is_admin_mode'];
}

/** V2.1076: whoever booked follows the delivery until Completed: Self-Book = the requester, otherwise the Admin section. */
function adt_can_track($row, array $a) {
    if (!$row || $row['ticket_type'] !== 'BOOKING' || $row['status'] !== 'BOOKED' || empty($row['delivery']) || $row['delivery']['delivery_status'] === 'Completed') return false;
    return $row['delivery']['booked_by'] === 'SELF' ? adt_is_requester($row, $a) : (bool)$a['is_admin_office'];
}

/** A self-booked tracking number is locked; changes go to the Admin section, one open request at a time, none after Completed. */
function adt_can_request_fix($row, array $a) {
    return adt_can_track($row, $a) && $row['delivery']['booked_by'] === 'SELF' && !$row['delivery']['fix_at'];
}

/** Still answerable after Completed, otherwise an open request would hang forever. Nobody confirms their own. */
function adt_can_decide_fix($row, array $a) {
    return $row && $row['status'] === 'BOOKED' && !empty($row['delivery']['fix_at']) && $a['is_admin_office']
        && (int)$row['requester_id'] !== $a['user_id'] && (int)$row['delivery']['fix_by'] !== $a['user_id'];
}

function adt_fix_current(array $row) {
    $d = $row['delivery'];
    return ['tracking_no' => $row['tracking_no'], 'courier' => $d['courier'], 'company' => $d['company'], 'vehicle' => $d['vehicle'], 'requested_at' => $d['requested_at']];
}

/** Open request => ['name' => who asked, 'new' => [field => requested value]]. */
function adt_fix_data(array $row) {
    $x = json_decode((string)($row['delivery']['fix_data'] ?? ''), true);
    return ['name' => (string)($x['name'] ?? ''), 'new' => array_intersect_key((array)($x['new'] ?? []), ADT_FIX_FIELDS)];
}

function adt_fix_show($field, $v) {
    return $field === 'requested_at' && $v ? date('M j, Y g:i A', strtotime((string)$v)) : (string)$v;
}

function adt_request_fix($conn, array $a, $id, array $in) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_request_fix($row, $a)) throw new InvalidArgumentException('You cannot request a correction on this delivery. Refresh the page.');
    [$courier, $company, $vehicle, $at] = adt_clean_courier($in, true);
    $track = adt_tracking($in['tracking_no'] ?? '');
    $reason = trim((string)($in['reason'] ?? ''));
    if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) throw new InvalidArgumentException('Enter the reason for the correction (3 to 500 characters).');
    $new = ['tracking_no' => $track, 'courier' => $courier, 'company' => $company, 'vehicle' => $vehicle, 'requested_at' => $at];
    $cur = adt_fix_current($row);
    foreach ($new as $k => $v) if ((string)$v === (string)$cur[$k]) unset($new[$k]);
    if (!$new) throw new InvalidArgumentException('Change at least one value before you send the request.');
    adt_tx($conn, function () use ($conn, $a, $row, $new, $reason) {
        $now = ap_rows($conn, 'SELECT t.status, d.delivery_status, d.fix_at FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.id=? FOR UPDATE', 'i', (int)$row['id'])[0] ?? null;
        if (!$now || $now['status'] !== 'BOOKED' || $now['delivery_status'] === 'Completed' || $now['fix_at']) throw new InvalidArgumentException(ADT_STALE);
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET fix_data=?, fix_reason=?, fix_by=?, fix_at=NOW() WHERE ticket_id=?', 'ssii', json_encode(['name' => $a['name'], 'new' => $new]), $reason, $a['user_id'], (int)$row['id']);
        adt_log($conn, $row, $a, 'CORRECTION_REQUEST', 'Change ' . implode(', ', array_intersect_key(ADT_FIX_FIELDS, $new)) . '. Reason: ' . $reason, 'BOOKED', 'BOOKED');
    });
}

/** $fixAt = the request the Admin section was looking at, so a newer one is never confirmed unseen. */
function adt_decide_fix($conn, array $a, $id, $decision, $remarks, $fixAt) {
    $decision = strtoupper((string)$decision);
    if (!in_array($decision, ['CONFIRM', 'DECLINE'], true)) throw new InvalidArgumentException('Choose a valid action.');
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_decide_fix($row, $a)) throw new InvalidArgumentException('You cannot answer this correction. Refresh the page.');
    $remarks = trim((string)$remarks);
    if ($decision === 'DECLINE' && (mb_strlen($remarks) < 3 || mb_strlen($remarks) > 500)) throw new InvalidArgumentException('Add remarks so the requester knows why (3 to 500 characters).');
    adt_tx($conn, function () use ($conn, $a, $row, $decision, $remarks, $fixAt) {
        $now = ap_rows($conn, 'SELECT d.fix_at FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.id=? FOR UPDATE', 'i', (int)$row['id'])[0] ?? null;
        if (!$now || !$now['fix_at'] || (string)$now['fix_at'] !== (string)$fixAt) throw new InvalidArgumentException(ADT_STALE);
        $said = [];
        if ($decision === 'CONFIRM') foreach (adt_fix_data($row)['new'] as $k => $v) { // $k is a key of ADT_FIX_FIELDS, safe as a column name
            // tracking_no lives on the ticket; updated_at stays or the bell repeats "Ticket booked"
            ap_exec($conn, $k === 'tracking_no' ? 'UPDATE admin_tickets SET tracking_no=?, updated_at=updated_at WHERE id=?' : "UPDATE admin_ticket_delivery SET $k=? WHERE ticket_id=?", 'si', $v, (int)$row['id']);
            $said[] = ADT_FIX_FIELDS[$k] . ' is now ' . adt_fix_show($k, $v) . '.';
        }
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET fix_data=NULL, fix_reason=NULL, fix_by=NULL, fix_at=NULL WHERE ticket_id=?', 'i', (int)$row['id']);
        adt_log($conn, $row, $a, 'CORRECTION_' . $decision, $decision === 'CONFIRM' ? implode(' ', $said) : '"' . $remarks . '"', 'BOOKED', 'BOOKED');
    });
}

/** Draft = creator only. Otherwise: System Admin/acting mode, Admin section, the assigned ADL, the creator, or the requester's branch/section. */
function adt_can_view($row, array $a) {
    if (!$row || $a['user_id'] <= 0) return false;
    if ($row['status'] === 'DRAFT') return (int)$row['requester_id'] === $a['user_id'];
    if ($a['is_admin'] || $a['is_admin_mode'] || $a['is_admin_office']) return true;
    if ($a['is_adl'] && (int)$row['adl_user_id'] === $a['user_id']) return true;
    if (adt_involved_match($row, $a)) { // an involved department sees the ticket once it reaches them (V2.1016)
        if (in_array($row['status'], ['PENDING_INVOLVED', 'APPROVED'], true)) return true;
        if ($row['status'] === 'FOR_REVISION' && isset($row['marks'][strtoupper($a['department'])])) return true;
    }
    return (int)$row['requester_id'] === $a['user_id'] || adt_scope_match($row, $a);
}

/** V2.1016: involved = Approver receivers except the Admin section (Admin Office has its own approval). Delivery tickets have none. */
function adt_involved_depts($row) {
    if (!$row || ($row['ticket_type'] ?? '') !== 'APPROVAL') return [];
    return array_values(array_diff($row['receivers'] ?? [], ['ADMIN OFFICE']));
}
function adt_pending_depts($row) {
    return array_values(array_filter(adt_involved_depts($row), fn($d) => (($row['marks'][$d]['state'] ?? '') !== 'MARKED')));
}
/** Head-office user of an involved department; never the requester, never a branch user. */
function adt_involved_match($row, array $a) {
    return $row && $a['user_id'] > 0 && !$a['is_admin'] && !$a['is_branch'] && $a['department'] !== ''
        && in_array(strtoupper($a['department']), adt_involved_depts($row), true) && (int)$row['requester_id'] !== $a['user_id'];
}
function adt_can_involved($row, array $a) {
    return $row && $row['status'] === 'PENDING_INVOLVED' && adt_involved_match($row, $a) && in_array(strtoupper($a['department']), adt_pending_depts($row), true);
}

function adt_is_requester($row, array $a) {
    if (!$row || $a['is_admin'] || $a['user_id'] <= 0) return false;
    if ((int)$row['requester_id'] === $a['user_id']) return true;
    return $row['status'] !== 'DRAFT' && adt_scope_match($row, $a);
}

function adt_can_edit($row, array $a) {
    return $row && in_array($row['status'], ['DRAFT', 'FOR_REVISION'], true) && adt_is_requester($row, $a);
}

function adt_can_cancel($row, array $a) {
    return $row && in_array($row['status'], ['PENDING_ADL', 'PENDING_ADMIN', 'PENDING_INVOLVED', 'FOR_REVISION'], true) && adt_is_requester($row, $a);
}

/** The real System Admin never decides; acting mode decides as the acted user. */
function adt_can_adl($row, array $a) {
    return $row && $row['status'] === 'PENDING_ADL' && $a['is_adl'] && (int)$row['adl_user_id'] === $a['user_id'];
}

function adt_can_admin($row, array $a) {
    return $row && $row['status'] === 'PENDING_ADMIN' && $a['is_admin_office'] && (int)$row['requester_id'] !== $a['user_id']; // nobody approves their own ticket
}

function adt_can_form($row, array $a) {
    // V2.1033: Admin's approval is enough; the form does not wait for the involved departments (it shows who is still pending).
    return $row && $row['ticket_type'] === 'APPROVAL' && in_array($row['status'], ['PENDING_INVOLVED', 'APPROVED'], true) && adt_can_view($row, $a);
}

/** Next ADT-NNNN from the single seq row; the UPDATE row lock keeps two sends apart. Call inside adt_tx. */
function adt_next_no($conn) {
    if (ap_exec($conn, 'UPDATE admin_ticket_seq SET last_no=last_no+1 WHERE id=?', 'i', 1) !== 1) throw new RuntimeException('Admin ticket number sequence row is missing.');
    $row = ap_rows($conn, 'SELECT last_no FROM admin_ticket_seq WHERE id=1')[0] ?? null;
    if (!$row) throw new RuntimeException('Admin ticket number sequence failed.');
    return sprintf('ADT-%04d', (int)$row['last_no']);
}

function adt_log($conn, array $row, array $a, $action, $details, $old, $new) {
    if (!empty($a['is_admin_mode'])) { // trail keeps the acting user as actor and names the real System Admin
        $s = ordesk_admin_actor_snapshot();
        $details = trim($details . ' (by System Admin ' . (string)($s['email'] ?? $s['user_id'] ?? '') . ')');
    }
    ap_exec($conn,
        'INSERT INTO admin_ticket_logs (ticket_id,ticket_no,action,details,old_status,new_status,actor_id,actor_email,role,department) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'isssssisss', (int)$row['id'], $row['ticket_no'] ?? null, $action, $details, $old, $new, $a['user_id'], $a['email'], $a['raw_role'], $a['department']);
}

/** ap_tx with an Admin Ticketing failure message (ap_tx's generic text mentions payment requests). */
function adt_tx($conn, callable $fn, array $paths = []) {
    try {
        return ap_tx($conn, $fn, $paths);
    } catch (RuntimeException $e) {
        throw new RuntimeException('The admin ticket could not be saved. Please try again.');
    }
}

/** Active ADL user who owns the branch, or null (an INACTIVE owner does not count). */
function adt_adl_for_branch($conn, $branch) {
    $r = ap_rows($conn, "SELECT a.adl_user_id FROM adl_branch_assignments a JOIN users u ON u.id=a.adl_user_id WHERE a.branch_code=? AND UPPER(COALESCE(u.status,'ACTIVE'))='ACTIVE' LIMIT 1", 's', strtoupper(trim((string)$branch)));
    return $r ? (int)$r[0]['adl_user_id'] : null;
}

/** Validates the form. $strict (Send/Resend) requires everything; a draft only checks the values that were filled in. Name/department/branch are never read from $in. */
function adt_clean_input($type, array $in, array $a, $strict) {
    if (!isset(adt_types()[$type])) throw new InvalidArgumentException('Choose the ticket type.');
    $valid = adt_dept_list();
    $req = strtoupper(trim((string)($in['requesting_dept'] ?? '')));
    if ($req === '') $req = strtoupper((string)$a['department']); // prefilled with the requester's own department
    if (!in_array($req, array_merge(...array_values(adt_requesting_groups($a))), true)) { if ($strict) throw new InvalidArgumentException('Choose a valid requesting department / section.'); $req = ''; }
    $recv = [];
    foreach ((array)($in['receivers'] ?? []) as $d) {
        $d = strtoupper(trim((string)$d));
        if (in_array($d, $valid, true)) $recv[$d] = $d;
        elseif ($strict) throw new InvalidArgumentException('Choose a valid receiving department / section.');
    }
    unset($recv['ADMIN OFFICE']);
    $recv = array_values($recv);
    if ($req !== '' && in_array($req, $recv, true)) throw new InvalidArgumentException('The receiving department must be different from the requesting department.');
    if ($req !== 'ADMIN OFFICE') array_unshift($recv, 'ADMIN OFFICE'); // Admin always receives every ticket; the form only asks for the other involved departments
    $c = ['type' => $type, 'requesting' => $req, 'receivers' => $recv, 'items' => [], 'total' => null, 'contact_person' => null, 'contact_number' => null, 'drop_pin_url' => null, 'pickup_location' => null];
    if ($type === 'APPROVAL') {
        $cents = 0;
        foreach ((array)($in['items'] ?? []) as $n => $it) {
            if (!is_array($it)) continue;
            $name = trim((string)($it['name'] ?? ''));
            $amt = str_replace(["\u{20B1}", ' '], '', trim((string)($it['amount'] ?? '')));
            $id = intval($it['id'] ?? 0);
            $desc = trim((string)($it['description'] ?? ''));
            if ($name === '' && $amt === '' && $desc === '' && $id === 0 && empty($it['has_file'])) continue; // untouched blank row
            if (($strict || $name !== '') && !in_array($name, ADT_DROPS, true)) throw new InvalidArgumentException('Choose a category for each entry: ' . implode(', ', ADT_DROPS) . '.');
            if (($strict || $desc !== '') && (mb_strlen($desc) < 2 || mb_strlen($desc) > 500)) throw new InvalidArgumentException('Enter a description for each entry (2 to 500 characters).');
            $amt = $amt === '' ? '0' : ap_amount($amt); // amount is optional; blank = 0
            $cents += (int)round((float)$amt * 100);
            $c['items'][] = ['idx' => $n, 'id' => $id, 'name' => $name, 'amount' => $amt, 'description' => $desc, 'remove' => array_values(array_filter(array_map('intval', (array)($it['remove'] ?? [])))) ];
        }
        if (count($c['items']) > ADT_MAX_ITEMS) throw new InvalidArgumentException('Add at most ' . ADT_MAX_ITEMS . ' entries.');
        if ($strict && !$c['items']) throw new InvalidArgumentException('Add at least one entry.');
        $c['total'] = number_format($cents / 100, 2, '.', '');
        return $c;
    }
    $person = trim((string)($in['contact_person'] ?? ''));
    if (($strict || $person !== '') && (mb_strlen($person) < 2 || mb_strlen($person) > 100)) throw new InvalidArgumentException('Enter the contact person (2 to 100 characters).');
    $num = trim((string)($in['contact_number'] ?? ''));
    if (($strict || $num !== '') && !preg_match('/^[0-9+\- ]{7,20}$/', $num)) throw new InvalidArgumentException('Enter a valid contact number (7 to 20 digits, + or -).');
    $pin = trim((string)($in['drop_pin_url'] ?? ''));
    if (($strict || $pin !== '') && ($strict && $pin === '' || mb_strlen($pin) > 500)) throw new InvalidArgumentException('Enter the drop pin or location (up to 500 characters).'); // free text: a map link or a plain place, links are only rendered clickable when https
    $pickup = null;
    if ($a['is_branch']) {
        $pickup = trim((string)($in['pickup_location'] ?? ''));
        if (($strict && $pickup === '') || mb_strlen($pickup) > 255) throw new InvalidArgumentException('Enter the pickup location (up to 255 characters).');
    }
    $c['contact_person'] = $person === '' ? null : $person;
    $c['contact_number'] = $num === '' ? null : $num;
    $c['drop_pin_url'] = $pin === '' ? null : $pin;
    $c['pickup_location'] = $pickup === '' ? null : $pickup;
    return $c;
}

/** One-file upload array for ap_store_files from the nested $_FILES['items'][N][kind]; null when absent. */
function adt_upload($files, $n, $kind) {
    if (!is_array($files) || !isset($files['name'][$n][$kind])) return null;
    $u = [];
    foreach (['name', 'tmp_name', 'size', 'error'] as $k) $u[$k] = (array)($files[$k][$n][$kind] ?? []); // items[N][photo][] posts many files; a single value still works
    return $u;
}

/** Creates or updates a DRAFT, or sends it (new, draft, or resend of a FOR_REVISION ticket). Returns the ticket id. */
function adt_save($conn, array $a, $id, array $in, $files, $send) {
    $id = (int)$id;
    $row = null;
    if ($id > 0) {
        $row = adt_get($conn, $id);
        if (!$row || !adt_can_edit($row, $a)) throw new InvalidArgumentException(ADT_STALE);
        if ($row['status'] === 'FOR_REVISION' && !$send) throw new InvalidArgumentException('Use Revise & Resend for this ticket.');
        $type = $row['ticket_type'];
    } else {
        if (!adt_can_create($a)) throw new InvalidArgumentException('Your account cannot create admin tickets.');
        $type = strtoupper(trim((string)($in['ticket_type'] ?? '')));
    }
    $isBranch = $row ? $row['requester_type'] === 'BRANCH' : $a['is_branch'];
    if ($row && $isBranch !== $a['is_branch']) $a['is_branch'] = $isBranch; // pickup rule follows the ticket's origin
    foreach ((array)($in['items'] ?? []) as $n => $it) if (is_array($it) && (!empty($files['name'][$n]['photo']) || !empty($files['name'][$n]['receipt']))) $in['items'][$n]['has_file'] = 1; // a row with only a file is not blank
    $c = adt_clean_input($type, $in, $a, $send);
    $courier = $type === 'BOOKING' && adt_courier_on($conn, $row, $a) ? adt_clean_courier($in, $send) : null;
    $self = $courier && ($in['booked_by'] ?? '') === 'SELF'; // only departments with the courier section can self-book
    $track = $self && ($send || trim((string)($in['tracking_no'] ?? '')) !== '') ? adt_tracking($in['tracking_no'] ?? '') : null;
    $adl = null; $invResend = false; $keepMarked = [];
    if ($send) {
        $needsAdl = $type === 'APPROVAL' && $isBranch && (!$row || $row['status'] === 'DRAFT' || $row['revision_by'] === 'ADL');
        if ($needsAdl) {
            $adl = adt_adl_for_branch($conn, $row ? $row['requester_branch'] : $a['branch']);
            if (!$adl) throw new InvalidArgumentException('Your branch has no ADL assigned yet. Ask System Admin.');
        }
        $to = $self ? 'BOOKED' : ($needsAdl ? 'PENDING_ADL' : 'PENDING_ADMIN');
        if ($row && $row['status'] === 'FOR_REVISION' && $row['revision_by'] === 'INV' && $type === 'APPROVAL') { // back to the department(s) that asked; the ones who already approved keep it
            $invResend = true;
            $involved = array_values(array_diff($c['receivers'], ['ADMIN OFFICE']));
            $keepMarked = array_values(array_filter($involved, fn($d) => (($row['marks'][$d]['state'] ?? '') === 'MARKED')));
            $to = array_diff($involved, $keepMarked) ? 'PENDING_INVOLVED' : 'APPROVED';
        }
    } else {
        $to = 'DRAFT';
    }
    $existing = [];
    foreach ($row['items'] ?? [] as $it) $existing[(int)$it['id']] = $it;
    $paths = []; $saved = [];
    try { // save the uploads first; adt_tx (or this catch) removes them if anything fails
        foreach ($c['items'] as $k => $it) {
            $keptIds = [];
            foreach (adt_item_files($existing[$it['id']] ?? ['files' => []]) as $ef) if (!in_array((int)$ef['id'], $it['remove'], true)) $keptIds[] = (int)$ef['id'];
            $count = count($keptIds);
            foreach (['photo' => 'ITEM_PHOTO', 'receipt' => 'RECEIPT'] as $field => $role) {
                foreach (ap_store_files(adt_upload($files, $it['idx'], $field), false, $role, ADT_MAX_FILES, 'admin_tickets', ['jpg', 'jpeg', 'pdf']) as $f) { $saved[$k][] = [$role, $f]; $paths[] = $f['path']; $count++; }
            }
            if ($count > ADT_MAX_FILES) throw new InvalidArgumentException('An entry can have at most ' . ADT_MAX_FILES . ' files.');
            if ($send && $count < 1) throw new InvalidArgumentException('Attach at least one file (item picture or receipt, JPG or PDF) for every entry.');
        }
    } catch (Throwable $e) {
        ap_unlink($paths);
        throw $e;
    }
    $old = [];
    $newId = adt_tx($conn, function () use ($conn, $a, $row, $c, $courier, $self, $track, $to, $adl, $send, $existing, $saved, $invResend, $keepMarked, &$old) {
        if (!$row) {
            ap_exec($conn, 'INSERT INTO admin_tickets (ticket_type,requester_type,requester_id,requester_name,requester_email,requester_department,requester_branch,status) VALUES (?,?,?,?,?,?,?,?)',
                'ssisssss', $c['type'], $a['is_branch'] ? 'BRANCH' : 'HO', $a['user_id'], $a['name'], $a['email'], $a['department'], $a['is_branch'] ? $a['branch'] : null, 'DRAFT');
            $tid = (int)mysqli_insert_id($conn);
            $cur = ['id' => $tid, 'status' => 'DRAFT', 'ticket_no' => null, 'sent_at' => null];
        } else {
            $tid = (int)$row['id'];
            $cur = ap_rows($conn, 'SELECT id,status,ticket_no,sent_at FROM admin_tickets WHERE id=? FOR UPDATE', 'i', $tid)[0] ?? null; // row lock = the status guard
            if (!$cur || $cur['status'] !== $row['status']) throw new InvalidArgumentException(ADT_STALE);
        }
        $no = $cur['ticket_no'];
        if ($send && $no === null) $no = adt_next_no($conn);
        $set = 'total_amount=?, contact_person=?, contact_number=?, drop_pin_url=?, pickup_location=?, status=?, ticket_no=?, adl_user_id=?, sent_at=?, revision_by=NULL, updated_at=NOW()';
        if ($to === 'PENDING_ADL') $set .= ', adl_name=NULL, adl_at=NULL';
        ap_exec($conn, 'UPDATE admin_tickets SET ' . $set . ' WHERE id=?', 'sssssssisi', $c['total'], $c['contact_person'], $c['contact_number'], $c['drop_pin_url'], $c['pickup_location'], $to, $no,
            $to === 'PENDING_ADL' ? $adl : ($row['adl_user_id'] ?? null), $send ? ($cur['sent_at'] ?: date('Y-m-d H:i:s')) : null, $tid);
        if ($courier) {
            ap_exec($conn, 'INSERT INTO admin_ticket_delivery (ticket_id,courier,company,vehicle,requested_at,booked_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE courier=VALUES(courier), company=VALUES(company), vehicle=VALUES(vehicle), requested_at=VALUES(requested_at), booked_by=VALUES(booked_by)', 'isssss', $tid, ...array_merge($courier, [$self ? 'SELF' : 'ADMIN']));
            ap_exec($conn, 'UPDATE admin_tickets SET tracking_no=? WHERE id=?', 'si', $track, $tid); // null again when the draft goes back to Admin Section
        }
        ap_exec($conn, 'DELETE FROM admin_ticket_departments WHERE ticket_id=?', 'i', $tid);
        if ($c['requesting'] !== '') ap_exec($conn, "INSERT INTO admin_ticket_departments (ticket_id,kind,department,sort_no) VALUES (?, 'REQ', ?, 1)", 'is', $tid, $c['requesting']);
        foreach ($c['receivers'] as $i => $d) ap_exec($conn, "INSERT INTO admin_ticket_departments (ticket_id,kind,department,sort_no) VALUES (?, 'RECV', ?, ?)", 'isi', $tid, $d, $i + 1);
        if ($invResend) foreach (ap_rows($conn, 'SELECT department FROM admin_ticket_marks WHERE ticket_id=?', 'i', $tid) as $m) {
            if (!in_array($m['department'], $keepMarked, true)) ap_exec($conn, 'DELETE FROM admin_ticket_marks WHERE ticket_id=? AND department=?', 'is', $tid, $m['department']);
        }
        $keep = [];
        foreach ($c['items'] as $k => $it) {
            if ($it['id'] > 0 && isset($existing[$it['id']])) {
                $iid = $it['id'];
                ap_exec($conn, 'UPDATE admin_ticket_items SET sort_no=?, item_name=?, amount=? WHERE id=?', 'issi', $k + 1, $it['name'], $it['amount'], $iid);
            } else {
                ap_exec($conn, 'INSERT INTO admin_ticket_items (ticket_id,sort_no,item_name,amount) VALUES (?,?,?,?)', 'iiss', $tid, $k + 1, $it['name'], $it['amount']);
                $iid = (int)mysqli_insert_id($conn);
            }
            $keep[] = $iid;
            ap_exec($conn, 'REPLACE INTO admin_ticket_item_notes (item_id,description) VALUES (?,?)', 'is', $iid, $it['description']);
            foreach (adt_item_files($existing[$iid] ?? ['files' => []]) as $ef) { // files removed on the form
                if (!in_array((int)$ef['id'], $it['remove'], true)) continue;
                $old[] = $ef['path']; ap_exec($conn, 'DELETE FROM admin_ticket_files WHERE id=? AND item_id=?', 'ii', (int)$ef['id'], $iid);
            }
            $taken = array_column(ap_rows($conn, 'SELECT kind FROM admin_ticket_files WHERE item_id=?', 'i', $iid), 'kind');
            foreach ($saved[$k] ?? [] as [$role, $f]) {
                $kind = adt_free_kind($role, $taken); $taken[] = $kind;
                ap_exec($conn, 'INSERT INTO admin_ticket_files (ticket_id,item_id,kind,path,original_name,mime,size) VALUES (?,?,?,?,?,?,?)', 'iissssi', $tid, $iid, $kind, $f['path'], $f['original_name'], $f['mime'], (int)$f['size']);
            }
        }
        foreach ($existing as $iid => $it) { // items removed on the form
            if (in_array($iid, $keep, true)) continue;
            foreach (adt_item_files($it) as $f) $old[] = $f['path'];
            ap_exec($conn, 'DELETE FROM admin_ticket_files WHERE item_id=?', 'i', $iid);
            ap_exec($conn, 'DELETE FROM admin_ticket_item_notes WHERE item_id=?', 'i', $iid);
            ap_exec($conn, 'DELETE FROM admin_ticket_items WHERE id=?', 'i', $iid);
        }
        $action = !$send ? ($row ? 'UPDATE_DRAFT' : 'CREATE_DRAFT') : ($row && $row['status'] === 'FOR_REVISION' ? 'RESEND' : 'SEND');
        $details = adt_types()[$c['type']] . ' ticket' . ($send ? ' sent.' : ' saved as draft.');
        if ($send && $self) { $action = 'SELF_BOOKED'; $details = 'Tracking ' . $track; }
        adt_log($conn, ['id' => $tid, 'ticket_no' => $no], $a, $action, $details, $row['status'] ?? null, $to);
        return $tid;
    }, $paths);
    ap_unlink($old); // replaced / removed files go after commit
    return $newId;
}

function adt_decide($conn, array $a, $id, $decision, $remarks, $tracking) {
    $rules = [ // decision => [from, to, role, type|null, needs remarks, revision_by]
        'ADL_APPROVE' => ['PENDING_ADL', 'PENDING_ADMIN', 'adl', null, false, null],
        'ADL_REVISION' => ['PENDING_ADL', 'FOR_REVISION', 'adl', null, true, 'ADL'],
        'ADMIN_APPROVE' => ['PENDING_ADMIN', 'APPROVED', 'admin', 'APPROVAL', false, null],
        'ADMIN_REVISION' => ['PENDING_ADMIN', 'FOR_REVISION', 'admin', null, true, 'ADMIN'],
        'ADMIN_REJECT' => ['PENDING_ADMIN', 'REJECTED', 'admin', null, true, null],
        'BOOKED' => ['PENDING_ADMIN', 'BOOKED', 'admin', 'BOOKING', false, null],
        'INVOLVED_APPROVE' => ['PENDING_INVOLVED', 'PENDING_INVOLVED', 'inv', 'APPROVAL', false, null],
        'INVOLVED_REVISION' => ['PENDING_INVOLVED', 'FOR_REVISION', 'inv', 'APPROVAL', true, 'INV'],
    ];
    $decision = strtoupper((string)$decision);
    if (!isset($rules[$decision])) throw new InvalidArgumentException('Choose a valid action.');
    [$from, $to, $role, $type, $needRemarks, $revBy] = $rules[$decision];
    $row = adt_get($conn, $id);
    if (!$row || $row['status'] !== $from) throw new InvalidArgumentException(ADT_STALE);
    if (!($role === 'adl' ? adt_can_adl($row, $a) : ($role === 'inv' ? adt_can_involved($row, $a) : adt_can_admin($row, $a)))) throw new InvalidArgumentException('You cannot take this action on this ticket.');
    if ($type !== null && $row['ticket_type'] !== $type) throw new InvalidArgumentException('This action does not apply to this ticket type.');
    $remarks = trim((string)$remarks);
    if (($needRemarks && mb_strlen($remarks) < 3) || mb_strlen($remarks) > 2000) throw new InvalidArgumentException('Add remarks so the requester knows why (3 to 2000 characters).');
    if ($role === 'inv') return adt_involved($conn, $a, $row, $decision, $remarks);
    if ($decision === 'ADMIN_APPROVE' && adt_involved_depts($row)) $to = 'PENDING_INVOLVED'; // the other receiving departments must approve before APPROVED
    $track = null;
    if ($decision === 'BOOKED') {
        $track = adt_tracking($tracking);
    }
    adt_tx($conn, function () use ($conn, $a, $row, $decision, $from, $to, $role, $remarks, $track, $revBy) {
        $set = 'status=?, revision_by=?, last_remarks=?, tracking_no=COALESCE(?,tracking_no)'; $t = 'ssss';
        $v = [$to, $revBy, $remarks === '' ? null : $remarks, $track];
        if ($decision === 'ADL_APPROVE') { $set .= ', adl_name=?, adl_at=NOW()'; $t .= 's'; $v[] = $a['name']; }
        if ($role === 'admin' && $revBy === null) { $set .= ', admin_by=?, admin_name=?, admin_at=NOW()'; $t .= 'is'; array_push($v, $a['user_id'], $a['name']); }
        if (ap_exec($conn, 'UPDATE admin_tickets SET ' . $set . ' WHERE id=? AND status=?', $t . 'is', ...array_merge($v, [(int)$row['id'], $from])) !== 1) throw new InvalidArgumentException(ADT_STALE);
        adt_log($conn, $row, $a, $decision, $track !== null ? 'Booked. Tracking ' . $track . ($remarks !== '' ? '. ' . $remarks : '.') : $remarks, $from, $to);
    });
    return $to;
}

/** V2.1016: one involved department approves or asks for revision. Returns the ticket's new status. Row lock + UNIQUE(ticket, department) keep two clicks apart. */
function adt_involved($conn, array $a, array $row, $decision, $remarks) {
    $dept = strtoupper($a['department']);
    $title = adt_dept_title($dept);
    return adt_tx($conn, function () use ($conn, $a, $row, $decision, $remarks, $dept, $title) {
        $tid = (int)$row['id'];
        $cur = ap_rows($conn, 'SELECT status FROM admin_tickets WHERE id=? FOR UPDATE', 'i', $tid)[0] ?? null;
        if (!$cur || $cur['status'] !== 'PENDING_INVOLVED') throw new InvalidArgumentException(ADT_STALE);
        if (ap_rows($conn, 'SELECT id FROM admin_ticket_marks WHERE ticket_id=? AND department=?', 'is', $tid, $dept)) throw new InvalidArgumentException(ADT_STALE);
        $state = $decision === 'INVOLVED_REVISION' ? 'REVISION' : 'MARKED';
        ap_exec($conn, 'INSERT INTO admin_ticket_marks (ticket_id,department,state,user_id,user_name,remarks) VALUES (?,?,?,?,?,?)', 'ississ', $tid, $dept, $state, $a['user_id'], $a['name'], $remarks === '' ? null : $remarks);
        if ($state === 'REVISION') {
            ap_exec($conn, "UPDATE admin_tickets SET status='FOR_REVISION', revision_by='INV', last_remarks=? WHERE id=?", 'si', $title . ': ' . $remarks, $tid);
            adt_log($conn, $row, $a, $decision, $title . ' asked for revision: ' . $remarks, 'PENDING_INVOLVED', 'FOR_REVISION');
            return 'FOR_REVISION';
        }
        $marked = array_column(ap_rows($conn, "SELECT department FROM admin_ticket_marks WHERE ticket_id=? AND state='MARKED'", 'i', $tid), 'department');
        $left = array_values(array_diff(adt_involved_depts($row), $marked));
        if (!$left) {
            ap_exec($conn, "UPDATE admin_tickets SET status='APPROVED', last_remarks=NULL WHERE id=?", 'i', $tid);
            adt_log($conn, $row, $a, $decision, $title . ' approved. All involved departments approved.', 'PENDING_INVOLVED', 'APPROVED');
            return 'APPROVED';
        }
        adt_log($conn, $row, $a, $decision, $title . ' approved. Still waiting for: ' . implode(', ', array_map('adt_dept_title', $left)) . '.', 'PENDING_INVOLVED', 'PENDING_INVOLVED');
        return 'PENDING_INVOLVED';
    });
}

function adt_cancel($conn, array $a, $id) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_cancel($row, $a)) throw new InvalidArgumentException(ADT_STALE);
    adt_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, "UPDATE admin_tickets SET status='CANCELLED' WHERE id=? AND status=?", 'is', (int)$row['id'], $row['status']) !== 1) throw new InvalidArgumentException(ADT_STALE);
        adt_log($conn, $row, $a, 'CANCEL', 'Ticket cancelled.', $row['status'], 'CANCELLED');
    });
}

/** V2.1076: saves the monitoring fields of a booked delivery. The row lock keeps a Completed delivery closed. */
function adt_update_delivery($conn, array $a, $id, array $in) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_track($row, $a)) throw new InvalidArgumentException('You cannot update this delivery. Refresh the page.');
    $get = fn($k) => trim((string)($in[$k] ?? ''));
    $status = $get('delivery_status');
    if (!isset(ADT_DLV_STATUSES[$status])) throw new InvalidArgumentException('Choose the delivery status.');
    $stopDate = $get('stop_date'); $from = $get('stop_from'); $to = $get('stop_to');
    if ($stopDate !== '') adt_datetime($stopDate, '00:00', 'Reach Final Stop By date', true);
    foreach ([$from, $to] as $time) if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new InvalidArgumentException('Enter a valid Reach Final Stop By time.');
    $done = adt_datetime($get('done_date'), $get('done_time'), 'completed date and time', $status === 'Completed');
    if ($done !== null && $status !== 'Completed') throw new InvalidArgumentException('Set the status to Completed to save a completed date.');
    $stops = $get('stops');
    if ($stops !== '' && !preg_match('/^\d{1,2}$/', $stops)) throw new InvalidArgumentException('Enter the number of destinations (0 to 99).');
    $km = $get('distance_km');
    if ($km !== '' && !preg_match('/^\d{1,5}(\.\d)?$/', $km)) throw new InvalidArgumentException('Enter the distance in km (one decimal at most).');
    $price = str_replace(["\u{20B1}", ' '], '', $get('price'));
    $price = $price === '' ? null : ap_amount($price);
    $pay = $get('payment');
    if ($pay !== '' && !in_array($pay, ADT_PAYMENTS, true)) throw new InvalidArgumentException('Choose the payment: ' . implode(' or ', ADT_PAYMENTS) . '.');
    $n = fn($v) => $v === '' ? null : $v;
    adt_tx($conn, function () use ($conn, $a, $row, $status, $stopDate, $from, $to, $done, $stops, $km, $price, $pay, $n) {
        $cur = ap_rows($conn, 'SELECT t.status, d.delivery_status FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.id=? FOR UPDATE', 'i', (int)$row['id'])[0] ?? null;
        if (!$cur || $cur['status'] !== 'BOOKED' || $cur['delivery_status'] === 'Completed') throw new InvalidArgumentException(ADT_STALE);
        // admin_tickets.updated_at stays untouched: the bell keys on it and would repeat "Ticket booked"
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET delivery_status=?, stop_date=?, stop_from=?, stop_to=?, completed_at=?, stops=?, distance_km=?, price=?, payment=?, updated_by=?, updated_at=NOW() WHERE ticket_id=?',
            'sssssssssii', $status, $n($stopDate), $n($from), $n($to), $done, $n($stops), $n($km), $price, $n($pay), $a['user_id'], (int)$row['id']);
        adt_log($conn, $row, $a, 'DELIVERY_UPDATE', $cur['delivery_status'] === $status ? 'Delivery details saved. Status: ' . $status . '.' : $cur['delivery_status'] . ' to ' . $status . '.', 'BOOKED', 'BOOKED');
    });
}

/** Creator only, DRAFT only: removes the rows and the files. */
function adt_delete_draft($conn, array $a, $id) {
    $row = adt_get($conn, $id);
    if (!$row || $row['status'] !== 'DRAFT' || !adt_can_edit($row, $a)) throw new InvalidArgumentException(ADT_STALE);
    $paths = [];
    foreach ($row['items'] as $it) foreach (adt_item_files($it) as $f) $paths[] = $f['path'];
    adt_tx($conn, function () use ($conn, $a, $row) {
        if (ap_exec($conn, "DELETE FROM admin_tickets WHERE id=? AND status='DRAFT'", 'i', (int)$row['id']) !== 1) throw new InvalidArgumentException(ADT_STALE);
        ap_exec($conn, 'DELETE FROM admin_ticket_files WHERE ticket_id=?', 'i', (int)$row['id']);
        ap_exec($conn, 'DELETE n FROM admin_ticket_item_notes n JOIN admin_ticket_items i ON i.id=n.item_id WHERE i.ticket_id=?', 'i', (int)$row['id']);
        ap_exec($conn, 'DELETE FROM admin_ticket_departments WHERE ticket_id=?', 'i', (int)$row['id']);
        ap_exec($conn, 'DELETE FROM admin_ticket_items WHERE ticket_id=?', 'i', (int)$row['id']);
        if (adt_delivery_ready($conn)) ap_exec($conn, 'DELETE FROM admin_ticket_delivery WHERE ticket_id=?', 'i', (int)$row['id']);
        adt_log($conn, $row, $a, 'DELETE_DRAFT', 'Draft deleted.', 'DRAFT', null);
    });
    ap_unlink($paths);
}

/** mine = my drafts + my branch/section's tickets; adl = waiting for me; queue = Admin/System Admin, no drafts. Always parameterized. */
function adt_list($conn, array $a, $mode, array $f = []) {
    $where = []; $t = ''; $p = [];
    if ($mode === 'adl') {
        if (!$a['is_adl']) return [];
        $where[] = "t.status='PENDING_ADL' AND t.adl_user_id=?"; $t .= 'i'; $p[] = $a['user_id'];
    } elseif ($mode === 'involved') {
        if ($a['is_branch'] || $a['is_admin'] || $a['department'] === '') return [];
        $d = strtoupper($a['department']);
        $where[] = "t.ticket_type='APPROVAL' AND t.requester_id<>? AND EXISTS (SELECT 1 FROM admin_ticket_departments x WHERE x.ticket_id=t.id AND x.kind='RECV' AND x.department=? AND x.department<>'ADMIN OFFICE') AND (t.status IN ('PENDING_INVOLVED','APPROVED') OR (t.status='FOR_REVISION' AND EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=?)))";
        $t .= 'iss'; array_push($p, $a['user_id'], $d, $d);
    } elseif ($mode === 'queue') {
        if (!adt_can_queue($a)) return [];
        $where[] = "t.status<>'DRAFT'";
    } else {
        $where[] = "((t.status='DRAFT' AND t.requester_id=?) OR (t.status<>'DRAFT' AND (t.requester_id=? OR (t.requester_type='BRANCH' AND t.requester_branch=?) OR (t.requester_type='HO' AND t.requester_department=?))))";
        $t .= 'iiss'; array_push($p, $a['user_id'], $a['user_id'], $a['is_branch'] ? $a['branch'] : '', $a['is_branch'] ? '' : $a['department']); // scope by user type, same as adt_scope_match
    }
    $type = strtoupper((string)($f['type'] ?? ''));
    if (isset(adt_types()[$type])) { $where[] = 't.ticket_type=?'; $t .= 's'; $p[] = $type; }
    $st = strtoupper((string)($f['status'] ?? ''));
    if (isset(adt_statuses()[$st])) { $where[] = 't.status=?'; $t .= 's'; $p[] = $st; }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') { $where[] = '(t.ticket_no LIKE ? OR t.requester_name LIKE ?)'; $t .= 'ss'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($p, $like, $like); }
    $dl = adt_delivery_ready($conn);
    return ap_rows($conn, 'SELECT t.*, ' . ($dl ? 'dl.courier AS dlv_courier, dl.delivery_status AS dlv_status, dl.booked_by AS dlv_by, dl.fix_at AS dlv_fix_at, ' : '') . '(SELECT COUNT(*) FROM admin_ticket_items i WHERE i.ticket_id=t.id) AS item_count, (SELECT COUNT(*) FROM admin_ticket_departments d WHERE d.ticket_id=t.id AND d.kind=\'RECV\' AND d.department<>\'ADMIN OFFICE\' AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=d.department AND m.state=\'MARKED\')) AS pending_n FROM admin_tickets t ' . ($dl ? 'LEFT JOIN admin_ticket_delivery dl ON dl.ticket_id=t.id ' : '') . 'WHERE ' . implode(' AND ', $where) . ' ORDER BY t.updated_at DESC, t.id DESC LIMIT 300', $t, ...$p);
}

function adt_counts($conn, array $a) {
    $n = fn($mode) => count(adt_list($conn, $a, $mode));
    $inv = 0;
    if (!$a['is_branch'] && !$a['is_admin'] && $a['department'] !== '') {
        $d = strtoupper($a['department']);
        $inv = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM admin_tickets t WHERE t.status='PENDING_INVOLVED' AND t.ticket_type='APPROVAL' AND t.requester_id<>? AND EXISTS (SELECT 1 FROM admin_ticket_departments x WHERE x.ticket_id=t.id AND x.kind='RECV' AND x.department=? AND x.department<>'ADMIN OFFICE') AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=?)", 'iss', $a['user_id'], $d, $d)[0]['n'] ?? 0);
    }
    $fixes = adt_can_queue($a) && adt_delivery_ready($conn) ? (int)(ap_rows($conn, "SELECT COUNT(*) n FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.status='BOOKED' AND d.fix_at IS NOT NULL")[0]['n'] ?? 0) : 0;
    return ['involved' => $inv, 'involved_any' => $inv > 0 ? 1 : count(adt_list($conn, $a, 'involved')), 'mine' => $n('mine'), 'adl' => $a['is_adl'] ? $n('adl') : 0, 'queue' => adt_can_queue($a) ? (int)(ap_rows($conn, "SELECT COUNT(*) n FROM admin_tickets WHERE status='PENDING_ADMIN'")[0]['n'] ?? 0) + $fixes : 0];
}

/** Branches to assign: ACTIVE RETAIL accounts' branches + any branch already assigned (no hard-coded list). */
function adt_branch_options($conn) {
    return array_column(ap_rows($conn, "SELECT b FROM (SELECT DISTINCT UPPER(TRIM(branch)) COLLATE utf8mb4_general_ci b FROM users WHERE UPPER(role)='RETAIL' AND TRIM(COALESCE(branch,''))<>'' AND UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' UNION SELECT branch_code COLLATE utf8mb4_general_ci FROM adl_branch_assignments) x ORDER BY b"), 'b');
}

/** ACTIVE ADL staff/managers, plus INACTIVE ones that still own branches (status shows which). */
function adt_adl_users($conn) {
    return ap_rows($conn, "SELECT id, full_name, email, UPPER(COALESCE(status,'ACTIVE')) AS status FROM users WHERE UPPER(department)='ADL' AND UPPER(role) IN ('STAFF','MANAGER') AND (UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' OR id IN (SELECT adl_user_id FROM adl_branch_assignments)) ORDER BY full_name");
}

function adt_assignments($conn) {
    return array_map('intval', array_column(ap_rows($conn, 'SELECT branch_code, adl_user_id FROM adl_branch_assignments'), 'adl_user_id', 'branch_code'));
}

function adt_pending_by_branch($conn) {
    return array_map('intval', array_column(ap_rows($conn, "SELECT requester_branch b, COUNT(*) n FROM admin_tickets WHERE status='PENDING_ADL' AND requester_branch IS NOT NULL GROUP BY requester_branch"), 'n', 'b'));
}

/** System Admin only (not acting mode). Replaces this ADL's branch set; a branch taken from another ADL moves its PENDING_ADL tickets (ADL_REASSIGN). */
function adt_save_assignments($conn, array $a, $adlUserId, array $branches) {
    if (!$a['is_admin'] || $a['is_admin_mode']) throw new InvalidArgumentException('Only the System Admin can change ADL branch assignments.');
    $adlUserId = (int)$adlUserId;
    if (!in_array($adlUserId, array_map('intval', array_column(adt_adl_users($conn), 'id')), true)) throw new InvalidArgumentException('Choose a valid ADL user.');
    $valid = adt_branch_options($conn);
    $branches = array_values(array_unique(array_map(fn($b) => strtoupper(trim((string)$b)), $branches)));
    foreach ($branches as $b) if (!in_array($b, $valid, true)) throw new InvalidArgumentException('Choose valid branches only.');
    adt_tx($conn, function () use ($conn, $a, $adlUserId, $branches) {
        ap_exec($conn, 'DELETE FROM adl_branch_assignments WHERE adl_user_id=?', 'i', $adlUserId);
        $moved = 0;
        foreach ($branches as $b) {
            ap_exec($conn, 'INSERT INTO adl_branch_assignments (branch_code,adl_user_id,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE adl_user_id=VALUES(adl_user_id), updated_by=VALUES(updated_by)', 'sii', $b, $adlUserId, $a['user_id']);
            foreach (ap_rows($conn, "SELECT id, ticket_no FROM admin_tickets WHERE status='PENDING_ADL' AND requester_branch=? AND (adl_user_id IS NULL OR adl_user_id<>?) FOR UPDATE", 'si', $b, $adlUserId) as $t) {
                ap_exec($conn, 'UPDATE admin_tickets SET adl_user_id=? WHERE id=?', 'ii', $adlUserId, (int)$t['id']);
                adt_log($conn, $t, $a, 'ADL_REASSIGN', 'Pending ticket moved to a new ADL (branch ' . $b . ').', 'PENDING_ADL', 'PENDING_ADL');
                $moved++;
            }
        }
        adt_log($conn, ['id' => 0, 'ticket_no' => null], $a, 'ADL_ASSIGN', 'ADL user ' . $adlUserId . ' assigned: ' . ($branches ? implode(', ', $branches) : 'no branches') . ($moved ? '; ' . $moved . ' pending ticket(s) moved.' : '.'), null, null);
    });
}
