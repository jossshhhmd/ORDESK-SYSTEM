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
     action=request_fix             ticket_id (adt_can_request_fix), tracking_no, courier, vehicle, req_date, origin_*, trip, via[], via_add, reason
     action=decide_fix              ticket_id (adt_can_decide_fix), decision CONFIRM|DECLINE, fix_at (the request shown), remarks (DECLINE only)
     action=update_delivery         ticket_id (adt_can_monitor), ver (adt_dlv_ver), delivery_status ('' = keep | Completed | Cancelled), price, edit_reason (required once Completed)
     action=save_remarks            ticket_id (adt_can_track), ver (adt_remarks_ver), admin_remarks, edit_reason (required once Completed)
     V2.1084 courier booking (Courier Booking tickets of courier departments and every branch account): courier, vehicle, req_date (Booking Date), booked_by ADMIN|SELF,
       origin_kind BRANCH|SECTION, origin_group, origin_branch | origin_section, trip ONE|TWO, via[], via_add, tracking_no (SELF only; send goes straight to BOOKED), booker_name, booker_number on save_draft|send|resend.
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
// John 2026-12-23: only these two can be picked. Anything else (stored 'Waiting For Pickup', old 'In Transit') shows as Pending.
const ADT_DLV_DONE = ['Completed' => '#15803d', 'Cancelled' => '#b42318'];
function adt_dlv_label($status) { return isset(ADT_DLV_DONE[$status]) ? $status : 'Pending'; }
const ADT_FIX_FIELDS = ['tracking_no' => 'Tracking #', 'courier' => 'Courier', 'origin_kind' => 'Branch / Section type', 'company' => 'Branch / Section', 'vehicle' => 'Vehicle', 'requested_at' => 'Booking Date', 'trip' => 'Trip', 'via_branches' => 'Pasabay branches'];
// John 2026-12-23: fixed vehicle list per courier. Lalamove names = lalamove.com/philippines/manila/en/pricing.
const ADT_VEHICLES = [
    'Transportify' => ['SEDAN', 'SUV', 'L300', 'H100', 'LIGHT VAN', 'SMALL PICKUP', 'CLOSED VAN', 'OPEN TRUCK', '6-WHEELER FORWARD TRUCK', 'WING VAN', 'CANOPY MULTICAB (Visayas / Mindanao)', 'BONGO TRUCK (Visayas / Mindanao)'], // first 4 = John's; rest = transportify.com.ph/pricing
    'Lalamove' => ['Motorcycle (20 kg)', 'Sedan (200 kg)', 'Small Crossover SUV (300 kg)', '7-seater SUV / Minivan (600 kg)', 'Pickup (800 kg)', 'L300 / Cargo Van (1000 kg)',
        'FB-type Long Van (2000 kg)', 'Aluminum Van (2000 kg)', '6W Aluminum Van (3000 kg)', '6W Large Aluminum Van (5000 kg)', '6W FWD Aluminum Van (7000 kg)', '10W Wing Van (12000 kg)'],
];
const ADT_TRIPS = ['ONE' => 'One Way', 'TWO' => 'Two Way'];
const ADT_GROUPS = ['SW' => 'SW', 'OCAMPOS' => 'Ocampos'];
const ADT_DLV_LABELS = ['delivery_status' => 'Status', 'stop_date' => 'Reach Final Stop date', 'stop_from' => 'Reach Final Stop from', 'stop_to' => 'Reach Final Stop to', 'completed_at' => 'Completed', 'stops' => 'Destinations', 'distance_km' => 'Distance', 'price' => 'Price', 'payment' => 'Payment'];
// KPI cards: key => [label, dot colour, SQL over admin_tickets t LEFT JOIN admin_ticket_delivery dl]. Fixed text only, never user input.
const ADT_KPIS = [
    'review' => ['For Review', '#b7791f', "t.ticket_type='BOOKING' AND (t.status='PENDING_ADMIN' OR (t.status='BOOKED' AND dl.booked_by='SELF' AND dl.delivery_status<>'Completed' AND dl.admin_remarks IS NULL))"],
    'pending' => ['Pending', '#8a5a00', "t.status='BOOKED' AND dl.delivery_status NOT IN ('Completed','Cancelled')"],
    'completed' => ['Completed', '#15803d', "t.status='BOOKED' AND dl.delivery_status='Completed'"],
    'cancelled' => ['Cancelled', '#b42318', "t.status='BOOKED' AND dl.delivery_status='Cancelled'"],
];
// Stored users.department values: PMMD, the Admin section, and Inventory Management with everything under it (John 2026-12-22).
const ADT_COURIER_DEPTS = ['PMMD', 'PMDD', 'ADMIN OFFICE', 'INVENTORY MANAGEMENT', 'STOCK MANAGEMENT', 'SW STOCK MANAGEMENT', 'STOCK CONTROL', 'STOCK MANAGEMENT / STOCK CONTROL', 'PRODUCTION', 'PRODUCTION SW'];

/** V2.1076 table check, kept apart from adt_ready(): without the migration the module works as before. */
function adt_delivery_ready($conn) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'admin_ticket_delivery'");
    return $r && mysqli_num_rows($r) > 0;
}
/** V2.1084 + V2.1085 columns, checked apart: before the migrations the courier form, remarks and KPI cards stay off and monitoring works as before. */
function adt_courier_ready($conn) {
    if (!adt_delivery_ready($conn)) return false;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM admin_ticket_delivery WHERE Field IN ('remarks_at', 'booker_number')");
    return $r && mysqli_num_rows($r) === 2;
}
/** Courier fields: every branch account, and head-office accounts in a courier department. $row = null for a new ticket. */
function adt_courier_on($conn, $row, array $a) {
    $branch = $row ? $row['requester_type'] === 'BRANCH' : $a['is_branch'];
    $dept = strtoupper((string)($row ? $row['requester_department'] : $a['department']));
    return ($branch || in_array($dept, ADT_COURIER_DEPTS, true)) && adt_courier_ready($conn);
}
/** SW / Ocampos branches from the branch catalog, head-office entries left out: code => ['group', 'areas' (display area first)]. */
function adt_branches($conn) {
    static $cache = [];
    $key = spl_object_id($conn);
    if (isset($cache[$key])) return $cache[$key];
    require_once __DIR__ . '/charges_monitoring.php'; // acm_normalize_area_ho
    require_once __DIR__ . '/audit_branch_catalog.php';
    $seen = []; // the catalog has no weights: the area most used in Audit rows is the one shown first (CENT MM1, GALE MM2)
    if (abc_table_exists($conn, 'audit_charge_monitoring')) {
        foreach (ap_rows($conn, "SELECT branch_section b, area_ho a, COUNT(*) n FROM audit_charge_monitoring WHERE COALESCE(area_ho,'')<>'' GROUP BY branch_section, area_ho") as $r) {
            $b = abc_normalize_branch_code($r['b']); $ar = acm_normalize_area_ho($r['a']);
            $seen[$b][$ar] = ($seen[$b][$ar] ?? 0) + (int)$r['n'];
        }
    }
    $out = [];
    foreach (abc_load_branch_catalog($conn) as $code => $e) {
        $group = $e['groups'][0] ?? '';
        if (!isset(ADT_GROUPS[$group]) || $e['areas'] === ['H.O']) continue;
        $areas = array_values(array_diff($e['areas'], ['H.O']));
        $w = $seen[$code] ?? [];
        usort($areas, fn($x, $y) => (($w[$y] ?? 0) <=> ($w[$x] ?? 0)) ?: strcmp($x, $y));
        $out[(string)$code] = ['group' => $group, 'areas' => $areas];
    }
    return $cache[$key] = $out;
}
/** "SW · ASIA (MM1)" */
function adt_branch_label($conn, $code) {
    $code = strtoupper(trim((string)$code));
    $b = adt_branches($conn)[$code] ?? null;
    $group = $b['group'] ?? (abc_operational_group_for_branch($code) ?: 'SW');
    return ADT_GROUPS[$group] . " \u{00B7} " . $code . (!empty($b['areas']) ? ' (' . $b['areas'][0] . ')' : '');
}
/** Branches with a courier booking still open (yes/no only: no other department's ticket details). */
function adt_open_branches($conn, $exceptId = 0) {
    return array_column(ap_rows($conn, "SELECT DISTINCT d.company FROM admin_ticket_delivery d JOIN admin_tickets t ON t.id=d.ticket_id WHERE d.origin_kind='BRANCH' AND d.ticket_id<>? AND (t.status='PENDING_ADMIN' OR (t.status='BOOKED' AND d.delivery_status IN ('Waiting For Pickup','In Transit')))", 'i', (int)$exceptId), 'company');
}
/** Route text parts for the view and the list: [from, end, "Two Way via X" | "One Way" | ''] */
function adt_route_parts($kind, $code, $trip, $via, $pin) {
    $code = (string)$code;
    if ($code === '') return ['', '', ''];
    if ($kind === null || $kind === '') return [$code, '', '']; // booked before V2.1084: free-text company, no trip known
    $from = $kind === 'SECTION' ? adt_req_title($code) : $code;
    $stops = array_values(array_filter(explode(',', (string)$via), 'strlen'));
    if ($trip === 'TWO') return ['H.O', $from, 'Two Way' . ($stops ? ' via ' . implode(', ', $stops) : '')]; // John 2026-12-23: Two Way starts at H.O
    $pin = trim((string)$pin);
    return [$from, $pin === '' || preg_match('~^https?://~i', $pin) ? 'Drop pin' : $pin, 'One Way'];
}
function adt_route_text($kind, $code, $trip, $via, $pin) {
    [$from, $end] = adt_route_parts($kind, $code, $trip, $via, $pin);
    if ($from === '') return '-';
    if ($end === '') return $from;
    $stops = $trip === 'TWO' ? array_values(array_filter(explode(',', (string)$via), 'strlen')) : [];
    return implode(" \u{2192} ", array_merge([$from], $stops, [$end]));
}
/** "Y-m-d" + "H:i" => "Y-m-d H:i:00"; both blank => null unless required; half filled or impossible => error. */
function adt_datetime($date, $time, $label, $required) {
    $date = trim((string)$date); $time = trim((string)$time);
    if ($date === '' && $time === '' && !$required) return null;
    $d = DateTime::createFromFormat('!Y-m-d H:i', "$date $time");
    if (!$d || $d->format('Y-m-d H:i') !== "$date $time") throw new InvalidArgumentException("Enter the $label.");
    return $d->format('Y-m-d H:i:s');
}
/** Name + phone of one contact. [name|null, number|null]; both required when $strict. */
function adt_contact($name, $num, $strict, $who) {
    $name = trim((string)$name); $num = trim((string)$num);
    if (($strict || $name !== '') && (mb_strlen($name) < 2 || mb_strlen($name) > 100)) throw new InvalidArgumentException("Enter the $who (2 to 100 characters).");
    if (($strict || $num !== '') && !preg_match('/^[0-9+\- ]{7,20}$/', $num)) throw new InvalidArgumentException('Enter a valid ' . ($who === 'contact person' ? 'contact' : 'booker') . ' number (7 to 20 digits, + or -).');
    return [$name === '' ? null : $name, $num === '' ? null : $num];
}
/** Courier fields of the form. $ownBranch = the ticket's branch for a branch account ('' for head office); the server never takes a branch account's pickup from the form. */
function adt_clean_courier($conn, array $in, $strict, array $a, $ownBranch, array $saved = []) { // $saved: stored courier + vehicle of the ticket
    $courier = trim((string)($in['courier'] ?? ''));
    if (($strict || $courier !== '') && !isset(ADT_COURIERS[$courier])) throw new InvalidArgumentException('Choose the courier: ' . implode(' or ', array_keys(ADT_COURIERS)) . '.');
    $vehicle = trim((string)($in['vehicle'] ?? ''));
    if (($strict && $vehicle === '') || mb_strlen($vehicle) > 100) throw new InvalidArgumentException('Choose the vehicle.');
    $typedBefore = $courier === ($saved['courier'] ?? '') && $vehicle === ($saved['vehicle'] ?? ''); // booked before the list: the typed text may stay
    if ($vehicle !== '' && isset(ADT_VEHICLES[$courier]) && !in_array($vehicle, ADT_VEHICLES[$courier], true) && !$typedBefore) throw new InvalidArgumentException("Choose a $courier vehicle from the list.");
    $date = trim((string)($in['req_date'] ?? ''));
    $at = adt_datetime($date, $date === '' ? '' : '00:00', 'Booking Date', $strict);

    $list = adt_branches($conn);
    $ownBranch = strtoupper(trim((string)$ownBranch));
    $kind = strtoupper(trim((string)($in['origin_kind'] ?? '')));
    $code = null;
    if ($ownBranch !== '') { $kind = 'BRANCH'; $code = $ownBranch; }
    elseif ($kind === 'BRANCH') {
        $b = strtoupper(trim((string)($in['origin_branch'] ?? '')));
        $g = strtoupper(trim((string)($in['origin_group'] ?? '')));
        if ($b !== '' && (!isset($list[$b]) || ($g !== '' && $list[$b]['group'] !== $g))) throw new InvalidArgumentException('Choose a valid branch.');
        if ($strict && $b === '') throw new InvalidArgumentException('Choose the company group and branch.');
        $code = $b === '' ? null : $b;
    } elseif ($kind === 'SECTION') {
        $sec = strtoupper(trim((string)($in['origin_section'] ?? '')));
        if ($sec !== '' && !in_array($sec, array_merge(...array_values(adt_requesting_groups($a))), true)) throw new InvalidArgumentException('Choose a section under your department.');
        if ($strict && $sec === '') throw new InvalidArgumentException('Choose the section.');
        $code = $sec === '' ? null : $sec;
    } else {
        if ($kind !== '' || $strict) throw new InvalidArgumentException('Choose Branch or Section.');
        $kind = null;
    }

    $trip = strtoupper(trim((string)($in['trip'] ?? '')));
    if (!isset(ADT_TRIPS[$trip])) {
        if ($strict || $trip !== '') throw new InvalidArgumentException('Choose the trip: One Way or Two Way.');
        $trip = 'ONE';
    }
    if ($trip === 'TWO' && $kind !== 'BRANCH') throw new InvalidArgumentException('Two Way is for branch bookings only.');
    $via = [];
    if ($trip === 'TWO') {
        foreach (array_merge((array)($in['via'] ?? []), [$in['via_add'] ?? '']) as $v) {
            $v = strtoupper(trim((string)$v));
            if ($v === '' || $v === $code) continue;
            if (!isset($list[$v])) throw new InvalidArgumentException('Choose valid pasabay branches.');
            $via[$v] = $v;
        }
        if ($strict && !$via) throw new InvalidArgumentException('Pick at least one pasabay branch for a Two Way trip.');
    }
    $via = implode(',', $via);
    if (strlen($via) > 500) throw new InvalidArgumentException('Too many pasabay branches.');

    return ['courier' => $courier === '' ? null : $courier, 'company' => $code, 'vehicle' => $vehicle === '' ? null : $vehicle, 'requested_at' => $at,
        'origin_kind' => $kind, 'trip' => $trip, 'via_branches' => $via === '' ? null : $via];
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
    return ['APPROVAL' => 'Approval', 'BOOKING' => 'Courier Booking'];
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
    return ap_rows($conn, 'SELECT l.*, u.full_name AS actor_name FROM admin_ticket_logs l LEFT JOIN users u ON u.id=l.actor_id WHERE l.ticket_id=? ORDER BY l.id', 'i', (int)$id);
}

/** BRANCH ticket = same branch; HO ticket = same department. The ticket snapshots requester_type, so no section mapping is needed. */
function adt_scope_match($row, array $a) {
    if (!$row) return false;
    if ((string)$row['requester_type'] === 'BRANCH') return $a['is_branch'] && $a['branch'] !== '' && strtoupper((string)$row['requester_branch']) === $a['branch'];
    return !$a['is_branch'] && $a['department'] !== '' && (string)$row['requester_department'] === $a['department'] && !ordesk_own_requests_only();
}

function adt_can_create(array $a) {
    return $a['user_id'] > 0 && !$a['is_admin'] && $a['department'] !== '';
}

function adt_can_queue(array $a) {
    return $a['is_admin_office'] || $a['is_admin'] || ($a['is_admin_mode'] && !ordesk_own_requests_only());
}

/** Admin section review remarks (both booked_by). */
function adt_can_track($row, array $a) {
    return $row && $row['ticket_type'] === 'BOOKING' && $row['status'] === 'BOOKED' && !empty($row['delivery']) && (bool)$a['is_admin_office'];
}

/** Delivery status + price (John 2026-12-23). Self-Book: the booker until Completed, then the Admin section. Admin-booked: the Admin section. */
function adt_can_monitor($row, array $a) {
    if (!$row || $row['ticket_type'] !== 'BOOKING' || $row['status'] !== 'BOOKED' || empty($row['delivery'])) return false;
    $d = $row['delivery'];
    if ($d['booked_by'] === 'SELF' && $d['delivery_status'] !== 'Completed') return adt_is_requester($row, $a);
    return (bool)$a['is_admin_office'];
}

/** A self-booked tracking number is locked; changes go to the Admin section, one open request at a time, none after Completed. */
function adt_can_request_fix($row, array $a) {
    return $row && $row['ticket_type'] === 'BOOKING' && $row['status'] === 'BOOKED' && !empty($row['delivery']) && array_key_exists('trip', $row['delivery'])
        && $row['delivery']['booked_by'] === 'SELF' && $row['delivery']['delivery_status'] !== 'Completed' && !$row['delivery']['fix_at'] && adt_is_requester($row, $a);
}
/** Still answerable after Completed, otherwise an open request would hang forever. Nobody confirms their own. */
function adt_can_decide_fix($row, array $a) {
    return $row && $row['status'] === 'BOOKED' && !empty($row['delivery']['fix_at']) && $a['is_admin_office']
        && (int)$row['requester_id'] !== $a['user_id'] && (int)$row['delivery']['fix_by'] !== $a['user_id'];
}

function adt_fix_current(array $row) {
    $d = $row['delivery'];
    return ['tracking_no' => $row['tracking_no'], 'courier' => $d['courier'], 'origin_kind' => $d['origin_kind'] ?? null, 'company' => $d['company'], 'vehicle' => $d['vehicle'],
        'requested_at' => $d['requested_at'], 'trip' => $d['trip'] ?? 'ONE', 'via_branches' => $d['via_branches'] ?? null];
}
/** Open request => ['name' => who asked, 'new' => [field => requested value]]. */
function adt_fix_data(array $row) {
    $x = json_decode((string)($row['delivery']['fix_data'] ?? ''), true);
    return ['name' => (string)($x['name'] ?? ''), 'new' => array_intersect_key((array)($x['new'] ?? []), ADT_FIX_FIELDS)];
}

function adt_fix_show($field, $v) {
    $v = (string)$v;
    if ($field === 'requested_at') return $v === '' ? '(blank)' : date('M j, Y', strtotime($v));
    if ($field === 'trip') return ADT_TRIPS[$v] ?? $v;
    if ($field === 'origin_kind') return $v === '' ? '(blank)' : ucfirst(strtolower($v));
    if ($field === 'via_branches') return $v === '' ? '(none)' : str_replace(',', ', ', $v);
    return $v === '' ? '(blank)' : $v;
}

/** "Label: old -> new", one line. */
function adt_change_line($label, $old, $new) { return $label . ': ' . adt_one_line($old) . " \u{2192} " . adt_one_line($new); }
/** Log text is one entry per line, so typed text may never start a line of its own. */
function adt_one_line($s) { return trim((string)preg_replace('/[\s\x{2028}\x{2029}]+/u', ' ', (string)$s)); }

function adt_request_fix($conn, array $a, $id, array $in) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_request_fix($row, $a)) throw new InvalidArgumentException('You cannot request a correction on this delivery. Refresh the page.');
    $cur = adt_fix_current($row);
    $own = $row['requester_type'] === 'BRANCH' ? (string)$row['requester_branch'] : '';
    $legacy = $cur['origin_kind'] === null && $own === '' && trim((string)($in['origin_kind'] ?? '')) === ''; // booked before V2.1084 and left as is
    $new = adt_clean_courier($conn, $legacy ? ['origin_kind' => '', 'origin_branch' => '', 'trip' => 'ONE'] + $in : $in, !$legacy, $a, $own, $cur);
    if ($legacy) {
        if ($new['courier'] === null || $new['vehicle'] === null || $new['requested_at'] === null) throw new InvalidArgumentException('Fill in the courier, vehicle and Booking Date.');
        $new['company'] = $cur['company'];
    }
    $new = ['tracking_no' => adt_tracking($in['tracking_no'] ?? '')] + $new;
    $reason = adt_one_line($in['reason'] ?? '');
    if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) throw new InvalidArgumentException('Enter the reason for the correction (3 to 500 characters).');
    foreach ($new as $k => $v) {
        $same = $k === 'requested_at' ? substr((string)$v, 0, 10) === substr((string)$cur[$k], 0, 10) : (string)$v === (string)$cur[$k]; // Booking Date has no time
        if ($same) unset($new[$k]);
    }
    if (!$new) throw new InvalidArgumentException('Change at least one value before you send the request.');
    adt_tx($conn, function () use ($conn, $a, $row, $new, $cur, $reason) {
        $now = ap_rows($conn, 'SELECT t.status, d.delivery_status, d.fix_at FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.id=? FOR UPDATE', 'i', (int)$row['id'])[0] ?? null;
        if (!$now || $now['status'] !== 'BOOKED' || $now['delivery_status'] === 'Completed' || $now['fix_at']) throw new InvalidArgumentException(ADT_STALE);
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET fix_data=?, fix_reason=?, fix_by=?, fix_at=NOW() WHERE ticket_id=?', 'ssii', json_encode(['name' => $a['name'], 'new' => $new]), $reason, $a['user_id'], (int)$row['id']);
        $lines = [];
        foreach (array_intersect_key(ADT_FIX_FIELDS, $new) as $k => $label) $lines[] = adt_change_line($label, adt_fix_show($k, $cur[$k]), adt_fix_show($k, $new[$k]));
        adt_log($conn, $row, $a, 'CORRECTION_REQUEST', implode("\n", $lines) . "\nReason: " . $reason, 'BOOKED', 'BOOKED');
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
        if ($decision === 'CONFIRM') $cur = adt_fix_current(adt_get($conn, (int)$row['id'])); // old values as they are under the row lock
        if ($decision === 'CONFIRM') foreach (adt_fix_data($row)['new'] as $k => $v) { // $k is a key of ADT_FIX_FIELDS, safe as a column name
            // tracking_no lives on the ticket; updated_at stays or the bell repeats "Ticket booked"
            ap_exec($conn, $k === 'tracking_no' ? 'UPDATE admin_tickets SET tracking_no=?, updated_at=updated_at WHERE id=?' : "UPDATE admin_ticket_delivery SET $k=? WHERE ticket_id=?", 'si', $v, (int)$row['id']);
            $said[] = adt_change_line(ADT_FIX_FIELDS[$k], adt_fix_show($k, $cur[$k]), adt_fix_show($k, $v));
        }
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET fix_data=NULL, fix_reason=NULL, fix_by=NULL, fix_at=NULL WHERE ticket_id=?', 'i', (int)$row['id']);
        adt_log($conn, $row, $a, 'CORRECTION_' . $decision, $decision === 'CONFIRM' ? implode("\n", $said) : '"' . adt_one_line($remarks) . '"', 'BOOKED', 'BOOKED');
    });
}

/** Draft = creator only. Otherwise: System Admin/acting mode, Admin section, the assigned ADL, the creator, or the requester's branch/section. */
function adt_can_view($row, array $a) {
    if (!$row || $a['user_id'] <= 0) return false;
    if ($row['status'] === 'DRAFT') return (int)$row['requester_id'] === $a['user_id'];
    if ($a['is_admin'] || $a['is_admin_office'] || ($a['is_admin_mode'] && !ordesk_own_requests_only())) return true; // acting as own-only staff sees what they see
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
    [$person, $num] = adt_contact($in['contact_person'] ?? '', $in['contact_number'] ?? '', $strict, 'contact person');
    $pin = trim((string)($in['drop_pin_url'] ?? ''));
    if (($strict || $pin !== '') && ($strict && $pin === '' || mb_strlen($pin) > 500)) throw new InvalidArgumentException('Enter the drop pin or location (up to 500 characters).'); // free text: a map link or a plain place, links are only rendered clickable when https
    $pickup = null;
    if ($a['is_branch']) {
        $pickup = trim((string)($in['pickup_location'] ?? ''));
        if (($strict && $pickup === '') || mb_strlen($pickup) > 255) throw new InvalidArgumentException('Enter the pickup location (up to 255 characters).');
    }
    $c['contact_person'] = $person;
    $c['contact_number'] = $num;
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
    $courier = $type === 'BOOKING' && adt_courier_on($conn, $row, $a)
        ? adt_clean_courier($conn, $in, $send, $a, $isBranch ? (string)($row ? $row['requester_branch'] : $a['branch']) : '', $row['delivery'] ?? []) : null;
    if ($courier) [$courier['booker_name'], $courier['booker_number']] = adt_contact($in['booker_name'] ?? '', $in['booker_number'] ?? '', $send, 'booker name'); // not a locked field, so not in adt_clean_courier (corrections use it)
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
            $cols = array_keys($courier); $cols[] = 'booked_by'; // keys are fixed: adt_clean_courier + the booker pair above
            ap_exec($conn, 'INSERT INTO admin_ticket_delivery (ticket_id,' . implode(',', $cols) . ') VALUES (?' . str_repeat(',?', count($cols)) . ') ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c=VALUES($c)", $cols)),
                'i' . str_repeat('s', count($cols)), $tid, ...array_merge(array_values($courier), [$self ? 'SELF' : 'ADMIN']));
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

/** Monitoring values in one comparable form (form, database and History must agree on what "changed" means). */
function adt_dlv_values(array $d) {
    $s = fn($k) => (string)($d[$k] ?? '');
    $num = fn($k, $dec) => $s($k) === '' ? '' : number_format((float)$d[$k], $dec, '.', '');
    return ['delivery_status' => $s('delivery_status'), 'stop_date' => $s('stop_date'), 'stop_from' => substr($s('stop_from'), 0, 5), 'stop_to' => substr($s('stop_to'), 0, 5),
        'completed_at' => substr($s('completed_at'), 0, 16), 'stops' => $num('stops', 0), 'distance_km' => $num('distance_km', 1), 'price' => $num('price', 2), 'payment' => $s('payment')];
}
/** The form posts the version it was loaded with; a newer save by someone else is never overwritten unseen. */
function adt_dlv_ver(array $d) { return sha1(json_encode(adt_dlv_values($d))); }
function adt_remarks_ver(array $d) { return sha1((string)($d['admin_remarks'] ?? '')); }
function adt_dlv_show($k, $v) {
    if ($k === 'delivery_status') return adt_dlv_label($v);
    if ($v === '') return '(blank)';
    if ($k === 'price') return "\u{20B1}" . number_format((float)$v, 2);
    if ($k === 'distance_km') return $v . ' km';
    if ($k === 'completed_at') return date('M j, Y g:i A', strtotime($v));
    if ($k === 'stop_date') return date('M j, Y', strtotime($v));
    if ($k === 'stop_from' || $k === 'stop_to') return date('g:i A', strtotime($v));
    return $v;
}
/** Every edit of a Completed delivery needs a reason. */
function adt_edit_reason(array $in) {
    $r = adt_one_line($in['edit_reason'] ?? '');
    if (mb_strlen($r) < 3 || mb_strlen($r) > 500) throw new InvalidArgumentException('Enter the reason for this edit (3 to 500 characters). The delivery is already Completed.');
    return $r;
}
/** Ticket + full delivery row, locked. Call inside adt_tx. */
function adt_locked_delivery($conn, $id) {
    $cur = ap_rows($conn, 'SELECT t.status AS ticket_status, d.* FROM admin_tickets t JOIN admin_ticket_delivery d ON d.ticket_id=t.id WHERE t.id=? FOR UPDATE', 'i', (int)$id)[0] ?? null;
    if (!$cur || $cur['ticket_status'] !== 'BOOKED') throw new InvalidArgumentException(ADT_STALE);
    return $cur;
}

/** Saves status + price of a booked delivery and logs old -> new. Every other column keeps its stored value. Returns false when nothing changed. */
function adt_update_delivery($conn, array $a, $id, array $in) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_monitor($row, $a)) throw new InvalidArgumentException('You cannot update this delivery. Refresh the page.');
    $status = trim((string)($in['delivery_status'] ?? ''));
    $price = str_replace(["\u{20B1}", ' '], '', trim((string)($in['price'] ?? '')));
    $price = $price === '' ? '' : number_format((float)ap_amount($price), 2, '.', '');
    return adt_tx($conn, function () use ($conn, $a, $row, $in, $status, $price) {
        $cur = adt_locked_delivery($conn, $row['id']);
        if (!adt_can_monitor(['delivery' => $cur] + $row, $a) || !hash_equals(adt_dlv_ver($cur), (string)($in['ver'] ?? ''))) throw new InvalidArgumentException(ADT_STALE);
        $old = adt_dlv_values($cur);
        $done = $old['delivery_status'] === 'Completed'; // never leaves Completed: the posted status is ignored
        $new = ['price' => $price] + $old;
        if (!$done && $status !== '') {
            if (!isset(ADT_DLV_DONE[$status])) throw new InvalidArgumentException('Choose the delivery status: ' . implode(' or ', array_keys(ADT_DLV_DONE)) . '.');
            $new['delivery_status'] = $status;
            if ($status === 'Completed') $new['completed_at'] = date('Y-m-d H:i');
        }
        $lines = [];
        foreach ($old as $k => $v) if ($new[$k] !== $v) $lines[] = adt_change_line(ADT_DLV_LABELS[$k], adt_dlv_show($k, $v), adt_dlv_show($k, $new[$k]));
        if (!$lines) return false;
        if ($new['delivery_status'] === 'Completed' && $new['price'] === '') throw new InvalidArgumentException('Enter the price. A Completed delivery needs one.'); // John 2026-12-23
        if ($done) $lines[] = 'Reason: ' . adt_edit_reason($in);
        $n = fn($k) => $new[$k] === '' ? null : $new[$k];
        // admin_tickets.updated_at stays untouched: the bell keys on it and would repeat "Ticket booked"
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET delivery_status=?, completed_at=?, price=?, updated_by=?, updated_at=NOW() WHERE ticket_id=?',
            'sssii', $new['delivery_status'], $n('completed_at'), $n('price'), $a['user_id'], (int)$row['id']);
        adt_log($conn, $row, $a, $done ? 'DELIVERY_EDIT_DONE' : 'DELIVERY_UPDATE', implode("\n", $lines), 'BOOKED', 'BOOKED');
        return true;
    });
}

/** V2.1084 Admin section remarks. Same rules: old -> new in History, reason once Completed, no silent overwrite. */
function adt_save_remarks($conn, array $a, $id, array $in) {
    $row = adt_get($conn, $id);
    if (!$row || !adt_can_track($row, $a) || !array_key_exists('admin_remarks', $row['delivery'])) throw new InvalidArgumentException('You cannot add remarks to this delivery. Refresh the page.');
    $text = adt_one_line($in['admin_remarks'] ?? '');
    if (mb_strlen($text) > 1000) throw new InvalidArgumentException('Keep the remarks within 1000 characters.');
    return adt_tx($conn, function () use ($conn, $a, $row, $in, $text) {
        $cur = adt_locked_delivery($conn, $row['id']);
        if (!hash_equals(adt_remarks_ver($cur), (string)($in['ver'] ?? ''))) throw new InvalidArgumentException(ADT_STALE);
        $old = (string)($cur['admin_remarks'] ?? '');
        if ($text === $old) return false;
        $done = $cur['delivery_status'] === 'Completed';
        $details = adt_change_line('Remarks', $old === '' ? '(blank)' : $old, $text === '' ? '(blank)' : $text) . ($done ? "\nReason: " . adt_edit_reason($in) : '');
        ap_exec($conn, 'UPDATE admin_ticket_delivery SET admin_remarks=?, remarks_by=?, remarks_at=NOW() WHERE ticket_id=?', 'sii', $text === '' ? null : $text, $a['user_id'], (int)$row['id']);
        adt_log($conn, $row, $a, $done ? 'DELIVERY_EDIT_DONE' : 'REMARKS', $details, 'BOOKED', 'BOOKED');
        return true;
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
/** [where, types, params] of one list mode, or null when the account has no such list. Shared by the list and the KPI cards. */
function adt_scope_sql(array $a, $mode) {
    $where = []; $t = ''; $p = [];
    if ($mode === 'adl') {
        if (!$a['is_adl']) return null;
        $where[] = "t.status='PENDING_ADL' AND t.adl_user_id=?"; $t .= 'i'; $p[] = $a['user_id'];
    } elseif ($mode === 'involved') {
        if ($a['is_branch'] || $a['is_admin'] || $a['department'] === '') return null;
        $d = strtoupper($a['department']);
        $where[] = "t.ticket_type='APPROVAL' AND t.requester_id<>? AND EXISTS (SELECT 1 FROM admin_ticket_departments x WHERE x.ticket_id=t.id AND x.kind='RECV' AND x.department=? AND x.department<>'ADMIN OFFICE') AND (t.status IN ('PENDING_INVOLVED','APPROVED') OR (t.status='FOR_REVISION' AND EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=?)))";
        $t .= 'iss'; array_push($p, $a['user_id'], $d, $d);
    } elseif ($mode === 'queue') {
        if (!adt_can_queue($a)) return null;
        $where[] = "t.status<>'DRAFT'";
    } else {
        $where[] = "((t.status='DRAFT' AND t.requester_id=?) OR (t.status<>'DRAFT' AND (t.requester_id=? OR (t.requester_type='BRANCH' AND t.requester_branch=?) OR (t.requester_type='HO' AND t.requester_department=?))))";
        $t .= 'iiss'; array_push($p, $a['user_id'], $a['user_id'], $a['is_branch'] ? $a['branch'] : '', $a['is_branch'] || ordesk_own_requests_only() ? '' : $a['department']); // scope by user type, same as adt_scope_match
    }
    return [$where, $t, $p];
}

/** $f: type, status, q, kpi (a key of ADT_KPIS), page. With a page: 20 rows and $pg = page, pages, total, approvals (of the whole filtered list); without: the newest 300. */
function adt_list($conn, array $a, $mode, array $f = [], &$pg = null) {
    $pg = ['page' => 1, 'pages' => 1, 'total' => 0, 'approvals' => 0];
    $scope = adt_scope_sql($a, $mode);
    if (!$scope) return [];
    [$where, $t, $p] = $scope;
    $cr = adt_courier_ready($conn);
    $kpi = (string)($f['kpi'] ?? '');
    if (isset(ADT_KPIS[$kpi]) && $cr) $where[] = '(' . ADT_KPIS[$kpi][2] . ')';
    $type = strtoupper((string)($f['type'] ?? ''));
    if (isset(adt_types()[$type])) { $where[] = 't.ticket_type=?'; $t .= 's'; $p[] = $type; }
    $st = strtoupper((string)($f['status'] ?? ''));
    if (isset(adt_statuses()[$st])) { $where[] = 't.status=?'; $t .= 's'; $p[] = $st; }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') { $where[] = '(t.ticket_no LIKE ? OR t.requester_name LIKE ?)'; $t .= 'ss'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($p, $like, $like); }
    $dl = adt_delivery_ready($conn);
    $limit = 'LIMIT 300';
    if (isset($f['page'])) {
        $n = ap_rows($conn, "SELECT COUNT(*) n, COALESCE(SUM(t.ticket_type='APPROVAL'),0) a FROM admin_tickets t " . ($dl ? 'LEFT JOIN admin_ticket_delivery dl ON dl.ticket_id=t.id ' : '') . 'WHERE ' . implode(' AND ', $where), $t, ...$p)[0];
        $pg = ['total' => (int)$n['n'], 'approvals' => (int)$n['a'], 'pages' => max(1, (int)ceil((int)$n['n'] / 20))];
        $pg['page'] = min(max(1, (int)$f['page']), $pg['pages']);
        $limit = 'LIMIT 20 OFFSET ' . (($pg['page'] - 1) * 20);
    }
    return ap_rows($conn, 'SELECT t.*, ' . ($dl ? 'dl.courier AS dlv_courier, dl.delivery_status AS dlv_status, dl.booked_by AS dlv_by, dl.fix_at AS dlv_fix_at, ' : '') . ($cr ? 'dl.origin_kind AS dlv_kind, dl.company AS dlv_company, dl.trip AS dlv_trip, dl.via_branches AS dlv_via, ' : '') . '(SELECT COUNT(*) FROM admin_ticket_items i WHERE i.ticket_id=t.id) AS item_count, (SELECT COUNT(*) FROM admin_ticket_departments d WHERE d.ticket_id=t.id AND d.kind=\'RECV\' AND d.department<>\'ADMIN OFFICE\' AND NOT EXISTS (SELECT 1 FROM admin_ticket_marks m WHERE m.ticket_id=t.id AND m.department=d.department AND m.state=\'MARKED\')) AS pending_n FROM admin_tickets t ' . ($dl ? 'LEFT JOIN admin_ticket_delivery dl ON dl.ticket_id=t.id ' : '') . 'WHERE ' . implode(' AND ', $where) . ' ORDER BY t.updated_at DESC, t.id DESC ' . $limit, $t, ...$p);
}

/** KPI card numbers over the same rows the list shows (not capped at the list's 300). */
function adt_kpi_counts($conn, array $a, $mode) {
    $scope = adt_scope_sql($a, $mode);
    if (!$scope || !adt_courier_ready($conn)) return [];
    [$where, $t, $p] = $scope;
    $sum = [];
    foreach (ADT_KPIS as $k => $d) $sum[] = 'COALESCE(SUM(' . $d[2] . "),0) AS $k";
    $r = ap_rows($conn, 'SELECT ' . implode(', ', $sum) . ' FROM admin_tickets t LEFT JOIN admin_ticket_delivery dl ON dl.ticket_id=t.id WHERE ' . implode(' AND ', $where), $t, ...$p);
    return array_map('intval', $r[0] ?? []);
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
