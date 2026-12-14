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
     BOTH TYPES (V2.1015): requesting_dept (defaults to the requester's department), receivers[] (1 or more department codes, not the requesting one; picker = adt_dept_groups()).
     action=resend                  ticket_id (FOR_REVISION; adt_can_edit)  same item/contact fields
       APPROVAL fields: items[N][name], items[N][description], items[N][amount], items[N][id] (existing item id on edit/resend, else omit),
                        file inputs items[N][photo] and items[N][receipt] (JPEG or PDF; omit = keep the existing file). N = 0..9 (max 10 rows).
       BOOKING fields:  contact_person, contact_number, drop_pin_url (map link or plain location), pickup_location (Branch requesters only)
     action=decide                  ticket_id, decision ADL_APPROVE|ADL_REVISION|ADMIN_APPROVE|ADMIN_REVISION|ADMIN_REJECT|BOOKED,
                                    remarks (required for *_REVISION and ADMIN_REJECT, 3-2000), tracking_no (BOOKED only, 3-60)
     action=cancel                  ticket_id
     action=delete_draft            ticket_id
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

const ADT_STALE = 'This ticket was already updated. Refresh the page.';
const ADT_MAX_ITEMS = 10;
const ADT_DROPS = ['Booking', 'Purchase Supplies', 'For Purchase', 'Permit']; // fixed list for the item "Drop"; stored in admin_ticket_items.item_name
const ADT_MAX_FILES = 10; // files per item (item pictures + receipts together)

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
    if (!in_array($req, $valid, true)) { if ($strict) throw new InvalidArgumentException('Choose a valid requesting department / section.'); $req = ''; }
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
    $adl = null; $invResend = false; $keepMarked = [];
    if ($send) {
        $needsAdl = $type === 'APPROVAL' && $isBranch && (!$row || $row['status'] === 'DRAFT' || $row['revision_by'] === 'ADL');
        if ($needsAdl) {
            $adl = adt_adl_for_branch($conn, $row ? $row['requester_branch'] : $a['branch']);
            if (!$adl) throw new InvalidArgumentException('Your branch has no ADL assigned yet. Ask System Admin.');
        }
        $to = $needsAdl ? 'PENDING_ADL' : 'PENDING_ADMIN';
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
    $newId = adt_tx($conn, function () use ($conn, $a, $row, $c, $to, $adl, $send, $existing, $saved, $invResend, $keepMarked, &$old) {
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
        adt_log($conn, ['id' => $tid, 'ticket_no' => $no], $a, $action, adt_types()[$c['type']] . ' ticket' . ($send ? ' sent.' : ' saved as draft.'), $row['status'] ?? null, $to);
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
        $track = trim((string)$tracking);
        if (mb_strlen($track) < 3 || mb_strlen($track) > 60) throw new InvalidArgumentException('Enter the tracking number (3 to 60 characters).');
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
    return ap_rows($conn, 'SELECT t.*, (SELECT COUNT(*) FROM admin_ticket_items i WHERE i.ticket_id=t.id) AS item_count, (SELECT COUNT(*) FROM admin_ticket_departments d WHERE d.ticket_id=t.id AND d.kind=\'RECV\' AND d.department<>\'ADMIN OFFICE\' AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=d.department AND m.state=\'MARKED\')) AS pending_n FROM admin_tickets t WHERE ' . implode(' AND ', $where) . ' ORDER BY t.updated_at DESC, t.id DESC LIMIT 300', $t, ...$p);
}

function adt_counts($conn, array $a) {
    $n = fn($mode) => count(adt_list($conn, $a, $mode));
    $inv = 0;
    if (!$a['is_branch'] && !$a['is_admin'] && $a['department'] !== '') {
        $d = strtoupper($a['department']);
        $inv = (int)(ap_rows($conn, "SELECT COUNT(*) n FROM admin_tickets t WHERE t.status='PENDING_INVOLVED' AND t.ticket_type='APPROVAL' AND t.requester_id<>? AND EXISTS (SELECT 1 FROM admin_ticket_departments x WHERE x.ticket_id=t.id AND x.kind='RECV' AND x.department=? AND x.department<>'ADMIN OFFICE') AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=?)", 'iss', $a['user_id'], $d, $d)[0]['n'] ?? 0);
    }
    return ['involved' => $inv, 'involved_any' => $inv > 0 ? 1 : count(adt_list($conn, $a, 'involved')), 'mine' => $n('mine'), 'adl' => $a['is_adl'] ? $n('adl') : 0, 'queue' => adt_can_queue($a) ? (int)(ap_rows($conn, "SELECT COUNT(*) n FROM admin_tickets WHERE status='PENDING_ADMIN'")[0]['n'] ?? 0) : 0];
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
