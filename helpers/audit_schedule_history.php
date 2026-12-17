<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.856: Audit Schedule history trail. ash_record() is the only writer; rows are never updated or deleted. */
require_once __DIR__ . '/audit_personnel.php';

function ash_ready($conn) {
    try {
        $need = [
            fcal_t('schedule_history') => ['id', 'source_kind', 'source_id', 'event', 'date_old', 'date_new', 'employee_old', 'employee_new', 'place_old', 'place_new', 'reason_code', 'reason_remarks', 'snapshot', 'actor_user_id', 'effective_user_id', 'actor_name', 'effective_name', 'created_at'],
            fcal_t('master_items') => ['id', 'list_key', 'code', 'label', 'department', 'company', 'location', 'active', 'sort', 'updated_by'],
        ];
        foreach ($need as $table => $cols) {
            if ((aper_query($conn, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])[0]['ENGINE'] ?? '') !== 'InnoDB') return false;
            $have = array_column(aper_query($conn, 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]), 'COLUMN_NAME');
            if (array_diff($cols, $have)) return false;
        }
        return true;
    } catch (Throwable $e) { return false; }
}

function ash_require_ready($conn) {
    if (!ash_ready($conn)) throw new RuntimeException('Schedule history is not set up yet. Back up the database and apply migrations/V2_856_audit_schedule_history.sql and migrations/V2_856_audit_master_items.sql.', 503);
}

function ash_items($conn, $list, $activeOnly = true) {
    return aper_query($conn, 'SELECT id,code,label,department,company,location,active,sort FROM '.fcal_t('master_items').' WHERE list_key=?' . ($activeOnly ? ' AND active=1' : '') . ' ORDER BY sort,label', [$list]);
}

/* V2.1061: reason of visit + checklist. Only the MIS profile reads them from the Settings master lists (its Team Coordinator edits them);
 * Audit and Admin keep the built-in lists they always had. MIS reasons fall back to the 7 defaults until the seed SQL is imported; MIS checklist starts empty (the form hides it). */
function fcal_mis_default_reasons() { return [['PM', 'Preventive Maintenance'], ['CCTV', 'CCTV Repair'], ['COMPUTER', 'Computer Repair'], ['BIOMETRIC', 'Biometric'], ['LANDLINE', 'Landline / Internet Connection'], ['ALARM', 'Burglar Alarm'], ['ALLIANCE', 'System (Alliance)']]; }
function fcal_seed_visit_reasons($conn, $by) { if (fcal_profile()['key'] !== 'mis') return; foreach (fcal_mis_default_reasons() as $i => $r) aper_query($conn, 'INSERT IGNORE INTO '.fcal_t('master_items').' (list_key,code,label,sort,updated_by) VALUES (?,?,?,?,?)', ['VISIT_REASON', $r[0], $r[1], (string) ($i + 1), mb_substr((string) $by, 0, 160)]); }
function fcal_visit_options($conn = null) {
    static $cache = [];
    $key = fcal_profile()['key'];
    if (isset($cache[$key])) return $cache[$key];
    if (empty(fcal_profile()['visit_lists'])) {
        return $cache[$key] = ['reasons' => [['REGULAR', 'Regular Inventory'], ['TURNOVER', 'Turnover Inventory'], ['SPECIAL', 'Special Inventory'], ['OTHER', 'Others']],
            'checks' => [['PRODUCT', 'Product', 'Stock and items'], ['ACCOUNTABILITY', 'Accountability', 'Custody and responsibility'], ['PERMITS', 'Permits', 'Licenses and permits'], ['DOCUMENTS', 'Documents & Monitoring', 'Records and follow-up'], ['SALES', 'Sales Report', 'Daily sales records'], ['PETTY', 'Petty Cash', 'Cash on hand and vouchers'], ['OTHER', 'Others', 'Anything else']]];
    }
    $reasons = $key === 'mis' ? fcal_mis_default_reasons() : []; // Admin starts empty: its Team Coordinator adds both lists
    $checks = [];
    $conn = $conn ?: ($GLOBALS['conn'] ?? null);
    if ($conn && ash_ready($conn)) {
        if (ash_items($conn, 'VISIT_REASON', false)) $reasons = array_map(function ($r) { return [$r['code'], $r['label']]; }, ash_items($conn, 'VISIT_REASON'));
        $checks = array_map(function ($r) { return [$r['code'], $r['label'], $r['department']]; }, ash_items($conn, 'VISIT_CHECK'));
    }
    return $cache[$key] = ['reasons' => $reasons, 'checks' => $checks];
}

/* V2.857: Settings add/edit/deactivate for the master lists. No delete: history keeps the code, so the code never changes after it is added. Caller checks access. */
function ash_save_item($conn, array $post, $userName) {
    ash_require_ready($conn);
    $s = function ($k, $max) use ($post) { $v = $post[$k] ?? ''; return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; };
    $list = $s('list_key', 16);
    if (!in_array($list, ['HO_SECTION', 'CHANGE_REASON', 'VISIT_REASON', 'VISIT_CHECK'], true)) throw new RuntimeException('Unknown list.', 422);
    if (in_array($list, ['VISIT_REASON', 'VISIT_CHECK'], true) && empty(fcal_profile()['visit_lists'])) throw new RuntimeException('Unknown list.', 422);
    $label = $s('label', 120); $dept = $s('department', 120);
    if ($label === '') throw new RuntimeException('Enter a name.', 422);
    if ($list === 'HO_SECTION' && $dept === '') throw new RuntimeException('Enter the department.', 422);
    $fields = [$label, $list === 'HO_SECTION' ? $dept : ($list === 'VISIT_CHECK' ? mb_substr($dept, 0, 80) : ''), $list === 'HO_SECTION' ? $s('company', 190) : '', $list === 'HO_SECTION' ? $s('location', 190) : '', ($post['active'] ?? '') === '1' ? 1 : 0, max(0, min(100000, (int) $s('sort', 7))), mb_substr((string) $userName, 0, 160)];
    $id = (int) $s('id', 11);
    if ($id > 0) {
        aper_query($conn, 'UPDATE '.fcal_t('master_items').' SET label=?,department=?,company=?,location=?,active=?,sort=?,updated_by=? WHERE id=? AND list_key=?', array_merge($fields, [$id, $list]));
        return $label;
    }
    $code = strtoupper($s('code', 12));
    if ($code === '' && in_array($list, ['VISIT_REASON', 'VISIT_CHECK'], true)) { // TC never types a code: V + next free number
        $n = count(ash_items($conn, $list, false)) + 1;
        while (aper_query($conn, 'SELECT 1 FROM '.fcal_t('master_items').' WHERE list_key=? AND code=?', [$list, 'V' . $n])) $n++;
        $code = 'V' . $n;
    }
    // H.O section codes are stored in audit_cal_assignment_instructions.section_code VARCHAR(8).
    if (!preg_match($list === 'HO_SECTION' ? '/^[A-Z][A-Z0-9_]{1,7}$/' : '/^[A-Z][A-Z0-9_]{1,11}$/', $code)) throw new RuntimeException('Code must start with a letter and use only A-Z, 0-9 and _ (' . ($list === 'HO_SECTION' ? '2-8' : '2-12') . ' characters).', 422);
    if (aper_query($conn, 'SELECT 1 FROM '.fcal_t('master_items').' WHERE list_key=? AND code=?', [$list, $code])) throw new RuntimeException('Code ' . $code . ' already exists. Edit that item instead.', 409);
    aper_query($conn, 'INSERT INTO '.fcal_t('master_items').' (label,department,company,location,active,sort,updated_by,list_key,code) VALUES (?,?,?,?,?,?,?,?,?)', array_merge($fields, [$list, $code]));
    return $label;
}

/* A cancel, or an edit that moves a set date or changes assigned staff, must say why. Filling an empty date or team is not a change. */
function ash_needs_reason(array $e) {
    if ($e['event'] === 'CANCEL') return true;
    if ($e['event'] !== 'EDIT') return false;
    foreach (['date', 'employee'] as $k) {
        $old = (string) ($e[$k . '_old'] ?? '');
        if ($old !== '' && $old !== (string) ($e[$k . '_new'] ?? '')) return true;
    }
    return false;
}

/* Must run inside the caller's transaction so the change and its history commit or roll back together. */
function ash_record($conn, array $e, array $actor) {
    if (!in_array($e['source_kind'] ?? '', ['INVENTORY', 'NATIVE', 'IMPORTED', 'BATCH'], true)) throw new InvalidArgumentException('Unknown history source.');
    if (!in_array($e['event'] ?? '', ['CREATE', 'EDIT', 'CANCEL', 'IMPORT', 'UNDO_IMPORT', 'RESET_IMPORT', 'DATA_DELETE'], true)) throw new InvalidArgumentException('Unknown history event.');
    if (strlen($e['event']) > 12 || strlen($e['source_kind']) > 9) throw new LogicException('History event or source is longer than its column.'); // event VARCHAR(12)
    if (!(int) aper_query($conn, 'SELECT @@in_transaction t')[0]['t']) throw new LogicException('Schedule history must be written inside a transaction.');
    $text = function ($v) { return is_string($v) ? trim($v) : ''; }; // POST values may be arrays
    $reason = strtoupper($text($e['reason_code'] ?? ''));
    $remarks = $text($e['reason_remarks'] ?? '');
    if (ash_needs_reason($e)) {
        if ($reason === '' || !aper_query($conn, "SELECT 1 FROM ".fcal_t('master_items')." WHERE list_key='CHANGE_REASON' AND code=? AND active=1", [$reason])) throw new RuntimeException('Choose a reason of change.', 422);
        if ($reason === 'OTHER' && $remarks === '') throw new RuntimeException('Remarks are required when the reason is Other.', 422);
    }
    $date = function ($v) { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; };
    aper_query($conn, 'INSERT INTO '.fcal_t('schedule_history').' (source_kind,source_id,event,date_old,date_new,employee_old,employee_new,place_old,place_new,reason_code,reason_remarks,snapshot,actor_user_id,effective_user_id,actor_name,effective_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $e['source_kind'], (int) ($e['source_id'] ?? 0), $e['event'], $date($e['date_old'] ?? null), $date($e['date_new'] ?? null),
        mb_substr((string) ($e['employee_old'] ?? ''), 0, 160), mb_substr((string) ($e['employee_new'] ?? ''), 0, 160),
        mb_substr((string) ($e['place_old'] ?? ''), 0, 190), mb_substr((string) ($e['place_new'] ?? ''), 0, 190),
        $reason, mb_substr($remarks, 0, 255), isset($e['snapshot']) ? json_encode($e['snapshot'], JSON_UNESCAPED_UNICODE) : null,
        (int) $actor['actor'], (int) $actor['effective'], $actor['actor_name'], $actor['effective_name'],
    ]);
}

/* History of one schedule entry for the UI. The snapshot stays server-side. */
function ash_view($conn, $kind, $id) {
    if (!in_array($kind, ['INVENTORY', 'NATIVE', 'IMPORTED'], true) || (int) $id < 1) throw new RuntimeException('Invalid schedule.', 422);
    if (!ash_ready($conn)) return ['rows' => [], 'notice' => 'Schedule history is not set up yet.'];
    $keep = array_flip(['event', 'date_old', 'date_new', 'employee_old', 'employee_new', 'place_old', 'place_new', 'reason_label', 'reason_remarks', 'actor_name', 'effective_name', 'created_at']);
    return ['rows' => array_map(function ($r) use ($keep) { return array_intersect_key($r, $keep); }, ash_history($conn, $kind, $id)), 'notice' => ''];
}

/* One reader for the History view, the Changes list and the dashboard. Labels come from the master list, inactive included. */
function ash_history($conn, $kind = null, $id = null, $from = null, $to = null) {
    $where = []; $args = [];
    if ($kind !== null) { $where[] = 'h.source_kind=? AND h.source_id=?'; $args[] = $kind; $args[] = (int) $id; }
    if ($from !== null) { $where[] = 'COALESCE(h.date_old,h.date_new)>=?'; $args[] = $from; }
    if ($to !== null) { $where[] = 'COALESCE(h.date_old,h.date_new)<=?'; $args[] = $to; }
    return aper_query($conn, "SELECT h.*,COALESCE(r.label,h.reason_code) reason_label FROM ".fcal_t('schedule_history')." h LEFT JOIN ".fcal_t('master_items')." r ON r.list_key='CHANGE_REASON' AND r.code=h.reason_code" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY h.id', $args);
}
