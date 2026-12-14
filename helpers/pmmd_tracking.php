<?php
/* V2.1023 PMMD Tracking (PMMD Team Coordinator only). Callers: pmmd_tracking.php, pmmd_file.php, pmmd_export.php.
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic (controller shows "could not save").
   Reuses Accounting helpers (no copies): ap_rows, ap_exec, ap_tx, ap_amount, ap_store_files, ap_unlink (via admin_tickets.php) and adt_branch_options.
   Stock moves and showcase codes run inside ap_tx; stock rows are locked with SELECT ... FOR UPDATE. Audit trail = activity_logs, module PMMD_TRACKING. */
require_once __DIR__ . '/admin_tickets.php';

function pmmd_schema_sql() {
    $a = 'created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_by INT UNSIGNED NULL, updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP';
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS pmmd_locations (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, $a, PRIMARY KEY (id), UNIQUE KEY uq_pmmd_location_name (name)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_materials (id INT UNSIGNED NOT NULL AUTO_INCREMENT, item_name VARCHAR(150) NOT NULL, brand VARCHAR(120) NULL, current_qty INT UNSIGNED NOT NULL DEFAULT 0, min_qty INT UNSIGNED NOT NULL DEFAULT 3, remarks TEXT NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, $a, PRIMARY KEY (id), KEY idx_pmmd_material_name (item_name)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_material_moves (id INT UNSIGNED NOT NULL AUTO_INCREMENT, material_id INT UNSIGNED NOT NULL, move_type ENUM('IN','OUT') NOT NULL, qty INT UNSIGNED NOT NULL, move_date DATE NOT NULL, location_id INT UNSIGNED NULL, personnel_user_id INT UNSIGNED NULL, personnel_other VARCHAR(120) NULL, remarks TEXT NULL, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_pmmd_move_material (material_id, move_date), KEY idx_pmmd_move_type (move_type, move_date), CONSTRAINT fk_pmmd_move_material FOREIGN KEY (material_id) REFERENCES pmmd_materials (id), CONSTRAINT fk_pmmd_move_location FOREIGN KEY (location_id) REFERENCES pmmd_locations (id)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_partners (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(150) NOT NULL, partner_type ENUM('CONTRACTOR','SUPPLIER','BOTH') NOT NULL, services VARCHAR(255) NULL, contact_person VARCHAR(120) NULL, contact_number VARCHAR(60) NULL, bank_account VARCHAR(255) NULL, remarks TEXT NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, $a, PRIMARY KEY (id), KEY idx_pmmd_partner_type (partner_type, name)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_projects (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(150) NOT NULL, description TEXT NULL, location_text VARCHAR(200) NULL, contractor_id INT UNSIGNED NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, $a, PRIMARY KEY (id), CONSTRAINT fk_pmmd_project_contractor FOREIGN KEY (contractor_id) REFERENCES pmmd_partners (id)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_project_suppliers (project_id INT UNSIGNED NOT NULL, partner_id INT UNSIGNED NOT NULL, PRIMARY KEY (project_id, partner_id), CONSTRAINT fk_pmmd_ps_project FOREIGN KEY (project_id) REFERENCES pmmd_projects (id), CONSTRAINT fk_pmmd_ps_partner FOREIGN KEY (partner_id) REFERENCES pmmd_partners (id)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_files (id INT UNSIGNED NOT NULL AUTO_INCREMENT, entity_type ENUM('PROJECT','PARTNER') NOT NULL, entity_id INT UNSIGNED NOT NULL, kind ENUM('INVOICE','BOQ','PLAN','PROFILE') NOT NULL, path VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL, mime VARCHAR(120) NULL, size INT UNSIGNED NOT NULL DEFAULT 0, amount DECIMAL(14,2) NULL, doc_date DATE NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, uploaded_by INT UNSIGNED NULL, uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_pmmd_file_entity (entity_type, entity_id, kind), KEY idx_pmmd_file_kind (kind, doc_date)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_showcases (id INT UNSIGNED NOT NULL AUTO_INCREMENT, code VARCHAR(20) NULL, width_cm DECIMAL(7,1) NOT NULL, depth_cm DECIMAL(7,1) NOT NULL, height_cm DECIMAL(7,1) NOT NULL, branch VARCHAR(150) NOT NULL, supplier_id INT UNSIGNED NULL, remarks TEXT NULL, is_archived TINYINT(1) NOT NULL DEFAULT 0, $a, PRIMARY KEY (id), UNIQUE KEY uq_pmmd_showcase_code (code), CONSTRAINT fk_pmmd_showcase_supplier FOREIGN KEY (supplier_id) REFERENCES pmmd_partners (id)) $t",
        "CREATE TABLE IF NOT EXISTS pmmd_showcase_entries (id INT UNSIGNED NOT NULL AUTO_INCREMENT, showcase_id INT UNSIGNED NOT NULL, entry_type ENUM('DEFECT','REMARK') NOT NULL, details TEXT NOT NULL, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_pmmd_entry_showcase (showcase_id), CONSTRAINT fk_pmmd_entry_showcase FOREIGN KEY (showcase_id) REFERENCES pmmd_showcases (id)) $t",
    ];
}

function pmmd_schema_ready($conn) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'pmmd_showcase_entries'"); // created last
    return $r && mysqli_num_rows($r) > 0;
}

function pmmd_ensure_schema($conn) {
    if (pmmd_schema_ready($conn)) return;
    foreach (pmmd_schema_sql() as $sql) if (!mysqli_query($conn, $sql)) throw new RuntimeException('PMMD Tracking tables could not be created: ' . mysqli_error($conn));
}

/** Audit trail in activity_logs. $details never carries the bank account (use "bank_account: changed"). Never throws. */
function pmmd_log($conn, $entity, $id, $action, $details = '') {
    try {
        ap_exec($conn, 'INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)', 'isssssss',
            (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['email'] ?? ''), (string)ordesk_raw_role(), (string)($_SESSION['branch'] ?? ''), 'PMMD_TRACKING', $action, strtoupper($entity) . ':' . (int)$id, mb_substr($details, 0, 4000));
    } catch (Throwable $e) {
        error_log('PMMD log: ' . $e->getMessage());
    }
}

/** "field: old -> new" for changed fields only; bank_account is written as "changed". */
function pmmd_diff(array $old, array $new) {
    $out = [];
    foreach ($new as $k => $v) {
        if ((string)($old[$k] ?? '') === (string)$v) continue;
        $out[] = $k === 'bank_account' ? 'bank_account: changed' : $k . ': ' . mb_substr((string)($old[$k] ?? ''), 0, 80) . ' -> ' . mb_substr((string)$v, 0, 80);
    }
    return implode('; ', $out);
}

function pmmd_history($conn, $entity, $id) {
    return ap_rows($conn, "SELECT created_at, user_email, action, details FROM activity_logs WHERE module='PMMD_TRACKING' AND reference_code=? ORDER BY id DESC LIMIT 50", 's', strtoupper($entity) . ':' . (int)$id);
}

function pmmd_uid() { return (int)($_SESSION['user_id'] ?? 0); }

/* ---------- input checks ---------- */
function pmmd_text($v, $label, $max, $required = false, $min = 0) {
    $v = trim((string)$v);
    if ($v === '') {
        if ($required) throw new InvalidArgumentException('Enter ' . $label . '.');
        return null;
    }
    if (mb_strlen($v) < max($min, 1) || mb_strlen($v) > $max) throw new InvalidArgumentException(ucfirst($label . ' must be ' . max($min, 1) . ' to ' . $max . ' characters.'));
    return $v;
}
function pmmd_qty($v, $min = 1) {
    $v = trim((string)$v);
    if (ctype_digit($v) && (int)$v > 1000000) throw new InvalidArgumentException('Enter 1,000,000 or less.');
    if (!ctype_digit($v) || (int)$v < $min) throw new InvalidArgumentException('Enter a whole number' . ($min > 0 ? ' greater than 0.' : ' (0 or more).'));
    return (int)$v;
}
function pmmd_date($v) {
    $v = trim((string)$v);
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) throw new InvalidArgumentException('Enter a valid date.');
    return $v;
}

/** Soft delete / restore. $entity: material|location|partner|project|showcase. */
function pmmd_archive($conn, $entity, $id, $archive = true) {
    $tables = ['material' => 'pmmd_materials', 'location' => 'pmmd_locations', 'partner' => 'pmmd_partners', 'project' => 'pmmd_projects', 'showcase' => 'pmmd_showcases'];
    if (!isset($tables[$entity])) throw new InvalidArgumentException('Unknown record type.');
    $id = (int)$id;
    if (!ap_rows($conn, 'SELECT id FROM ' . $tables[$entity] . ' WHERE id=?', 'i', $id)) throw new InvalidArgumentException('Record not found.');
    ap_exec($conn, 'UPDATE ' . $tables[$entity] . ' SET is_archived=?, updated_by=? WHERE id=?', 'iii', $archive ? 1 : 0, pmmd_uid(), $id);
    pmmd_log($conn, $entity, $id, $archive ? 'ARCHIVE' : 'RESTORE');
}

/** V2.1041 System Admin only (ca_real_admin from helpers/ceo_approvals.php, loaded by pmmd_tracking.php: also while acting as the TC). Hard delete with children, one transaction.
    material: moves; project: supplier links + files; partner: files (skipped while a project/showcase uses it); showcase: entries; location: skipped while usage rows use it.
    Files on disk are removed after commit (failures logged). Returns ['count' => deleted, 'skipped' => [message]]; throws when nothing could be deleted. */
function pmmd_bulk_delete($conn, $type, array $ids, $confirm) {
    if (!ca_real_admin()) throw new InvalidArgumentException('Only the System Admin can delete records permanently.');
    if ($confirm !== 'DELETE') throw new InvalidArgumentException('Type DELETE to confirm.');
    $map = ['material' => ['pmmd_materials', 'item_name'], 'project' => ['pmmd_projects', 'name'], 'partner' => ['pmmd_partners', 'name'], 'showcase' => ['pmmd_showcases', 'code'], 'location' => ['pmmd_locations', 'name']];
    if (!isset($map[$type])) throw new InvalidArgumentException('Unknown record type.');
    // digit strings only: intval() of a tampered nested array would be 1
    $ids = array_values(array_unique(array_map('intval', array_filter($ids, fn($v) => (is_string($v) && ctype_digit($v)) || is_int($v)))));
    $ids = array_values(array_filter($ids, fn($i) => $i > 0));
    if (!$ids) throw new InvalidArgumentException('Select at least one record.');
    if (count($ids) > 200) throw new InvalidArgumentException('Select at most 200 records at a time.');
    [$tbl, $col] = $map[$type];
    $files = []; $skipped = []; $count = 0;
    ap_tx($conn, function () use ($conn, $type, $ids, $tbl, $col, &$files, &$skipped, &$count) {
        $rows = ap_rows($conn, "SELECT id, $col AS label FROM $tbl WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') FOR UPDATE', str_repeat('i', count($ids)), ...$ids);
        if (!$rows) throw new InvalidArgumentException('Those records no longer exist.');
        $n = fn($sql, ...$a) => (int)(ap_rows($conn, $sql, str_repeat('i', count($a)), ...$a)[0]['n'] ?? 0);
        foreach ($rows as $r) {
            $id = (int)$r['id']; $label = (string)$r['label'];
            if ($type === 'partner') { // FKs also count archived projects/showcases
                $np = $n('SELECT COUNT(*) n FROM pmmd_projects WHERE contractor_id=? OR id IN (SELECT project_id FROM pmmd_project_suppliers WHERE partner_id=?)', $id, $id);
                $ns = $n('SELECT COUNT(*) n FROM pmmd_showcases WHERE supplier_id=?', $id);
                if ($np || $ns) { $skipped[] = $label . ': used by ' . implode(' and ', array_filter([$np ? $np . ' project' . ($np > 1 ? 's' : '') : '', $ns ? $ns . ' showcase' . ($ns > 1 ? 's' : '') : ''])) . '. Delete or reassign those first.'; continue; }
            }
            if ($type === 'location' && ($nu = $n('SELECT COUNT(*) n FROM pmmd_material_moves WHERE location_id=?', $id))) { $skipped[] = $label . ': used by ' . $nu . ' usage record' . ($nu > 1 ? 's' : '') . '. Archive it instead.'; continue; }
            if ($type === 'material') ap_exec($conn, 'DELETE FROM pmmd_material_moves WHERE material_id=?', 'i', $id);
            if ($type === 'project' || $type === 'partner') { // archived files too
                $files = array_merge($files, array_column(ap_rows($conn, 'SELECT path FROM pmmd_files WHERE entity_type=? AND entity_id=?', 'si', strtoupper($type), $id), 'path'));
                ap_exec($conn, 'DELETE FROM pmmd_files WHERE entity_type=? AND entity_id=?', 'si', strtoupper($type), $id);
            }
            if ($type === 'project') ap_exec($conn, 'DELETE FROM pmmd_project_suppliers WHERE project_id=?', 'i', $id);
            if ($type === 'showcase') ap_exec($conn, 'DELETE FROM pmmd_showcase_entries WHERE showcase_id=?', 'i', $id);
            ap_exec($conn, "DELETE FROM $tbl WHERE id=?", 'i', $id);
            pmmd_log($conn, $type, $id, 'DELETE', 'Deleted permanently: ' . $label . (ordesk_admin_mode_active() ? ' (System Admin user ' . ordesk_admin_actor_id() . ')' : ''));
            $count++;
        }
        if (!$count) throw new InvalidArgumentException('Nothing was deleted. ' . implode(' ', $skipped));
    });
    // same path check as pmmd_file.php: only files inside private_storage/pmmd_tracking
    $root = realpath(__DIR__ . '/../private_storage/pmmd_tracking');
    foreach ($files as $p) {
        $abs = realpath(__DIR__ . '/../' . ltrim(str_replace(['\\', "\0"], ['/', ''], (string)$p), '/'));
        if ($abs === false) continue; // already gone
        if (!$root || strpos($abs, $root . DIRECTORY_SEPARATOR) !== 0 || !@unlink($abs)) error_log('PMMD delete: file not removed: ' . $p);
    }
    return ['count' => $count, 'skipped' => $skipped];
}

/* ---------- locations ---------- */
function pmmd_locations($conn, $all = false) {
    return ap_rows($conn, 'SELECT id, name, is_archived FROM pmmd_locations' . ($all ? '' : ' WHERE is_archived=0') . ' ORDER BY name');
}

function pmmd_location_save($conn, $id, $name) {
    $name = pmmd_text($name, 'the location name', 120, true);
    $dup = ap_rows($conn, 'SELECT id, is_archived FROM pmmd_locations WHERE name=? AND id<>?', 'si', $name, (int)$id);
    if ($dup) throw new InvalidArgumentException($dup[0]['is_archived'] ? 'That location already exists but is archived. Restore it instead.' : 'That location already exists.');
    $action = $id ? 'RENAME' : 'CREATE';
    if ($id) {
        ap_exec($conn, 'UPDATE pmmd_locations SET name=?, updated_by=? WHERE id=?', 'sii', $name, pmmd_uid(), (int)$id);
    } else {
        ap_exec($conn, 'INSERT INTO pmmd_locations (name, created_by) VALUES (?,?)', 'si', $name, pmmd_uid());
        $id = (int)mysqli_insert_id($conn);
    }
    pmmd_log($conn, 'location', $id, $action, $name);
    return (int)$id;
}

/* ---------- materials ---------- */
// bought / used (all-time IN / OUT qty) and last_bought (latest IN date) of material m
const PMMD_MAT_SUMS = "(SELECT COALESCE(SUM(v.qty),0) FROM pmmd_material_moves v WHERE v.material_id=m.id AND v.move_type='IN') AS bought, (SELECT COALESCE(SUM(v.qty),0) FROM pmmd_material_moves v WHERE v.material_id=m.id AND v.move_type='OUT') AS used, (SELECT MAX(v.move_date) FROM pmmd_material_moves v WHERE v.material_id=m.id AND v.move_type='IN') AS last_bought";

/** Filters: $locationId / $person (personnel name) = has a usage there / by them; $status all|in|low. */
function pmmd_materials($conn, $q = '', $showArchived = false, $locationId = 0, $person = '', $status = 'all') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $status = in_array($status, ['in', 'low'], true) ? $status : 'all';
    return ap_rows($conn, 'SELECT m.*, ' . PMMD_MAT_SUMS . " FROM pmmd_materials m WHERE m.is_archived=? AND (m.item_name LIKE ? OR m.brand LIKE ?)
        AND (?=0 OR EXISTS (SELECT 1 FROM pmmd_material_moves v WHERE v.material_id=m.id AND v.move_type='OUT' AND v.location_id=?))
        AND (?='' OR EXISTS (SELECT 1 FROM pmmd_material_moves v LEFT JOIN users u ON u.id=v.personnel_user_id WHERE v.material_id=m.id AND v.move_type='OUT' AND COALESCE(u.full_name, v.personnel_other)=?))
        AND (?='all' OR (m.current_qty <= m.min_qty) = (?='low'))
        ORDER BY (m.current_qty <= m.min_qty) DESC, m.item_name", 'issiissss', $showArchived ? 1 : 0, $like, $like, (int)$locationId, (int)$locationId, (string)$person, (string)$person, $status, $status);
}

/** KPI cards over active items: items, bought, used, low. */
function pmmd_material_kpis($conn) {
    return ap_rows($conn, "SELECT (SELECT COUNT(*) FROM pmmd_materials WHERE is_archived=0) AS items,
        (SELECT COALESCE(SUM(v.qty),0) FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id WHERE m.is_archived=0 AND v.move_type='IN') AS bought,
        (SELECT COALESCE(SUM(v.qty),0) FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id WHERE m.is_archived=0 AND v.move_type='OUT') AS used,
        (SELECT COUNT(*) FROM pmmd_materials WHERE is_archived=0 AND current_qty <= min_qty) AS low")[0];
}

/** Distinct personnel names that logged usage (for the Personnel filter). */
function pmmd_personnel_used($conn) {
    return array_column(ap_rows($conn, "SELECT DISTINCT COALESCE(u.full_name, v.personnel_other) AS name FROM pmmd_material_moves v LEFT JOIN users u ON u.id=v.personnel_user_id WHERE v.move_type='OUT' HAVING name IS NOT NULL AND name<>'' ORDER BY name"), 'name');
}

function pmmd_material($conn, $id) {
    return ap_rows($conn, 'SELECT m.*, ' . PMMD_MAT_SUMS . ' FROM pmmd_materials m WHERE m.id=?', 'i', (int)$id)[0] ?? null;
}

/** type: '' | IN | OUT. Newest first. */
function pmmd_moves($conn, $materialId, $type = '') {
    $type = in_array($type, ['IN', 'OUT'], true) ? $type : '';
    return ap_rows($conn, "SELECT m.*, l.name AS location_name, COALESCE(u.full_name, m.personnel_other) AS personnel_name, c.full_name AS created_by_name FROM pmmd_material_moves m LEFT JOIN pmmd_locations l ON l.id=m.location_id LEFT JOIN users u ON u.id=m.personnel_user_id LEFT JOIN users c ON c.id=m.created_by WHERE m.material_id=? AND (?='' OR m.move_type=?) ORDER BY m.move_date DESC, m.id DESC LIMIT 300", 'iss', (int)$materialId, $type, $type);
}

/** "Personnel" picker: active PMMD users (department PMMD / PMDD) plus the current user. Same set is enforced when usage is saved. */
function pmmd_users($conn) {
    return ap_rows($conn, "SELECT id, full_name FROM users WHERE UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' AND TRIM(COALESCE(full_name,''))<>'' AND (UPPER(TRIM(COALESCE(department,''))) IN ('PMMD','PMDD') OR id=?) ORDER BY full_name", 'i', pmmd_uid());
}

/** Picker rows + the partners currently linked to a record even if archived / no longer of that type (so saving the form keeps them). Label gets "(archived)". */
function pmmd_partners_keep($conn, array $list, array $ids) {
    $have = array_map('intval', array_column($list, 'id'));
    $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $ids))), $have));
    foreach ($ids as $pid) {
        $r = ap_rows($conn, "SELECT id, CONCAT(name, IF(is_archived=1, ' (archived)', '')) AS name FROM pmmd_partners WHERE id=?", 'i', $pid)[0] ?? null;
        if ($r) $list[] = $r;
    }
    return $list;
}

/** New item ($id 0: first qty becomes an IN move) or edit item details (qty is changed only by moves). Returns id. */
function pmmd_material_save($conn, $id, array $in) {
    $id = (int)$id;
    $v = ['item_name' => pmmd_text($in['item_name'] ?? '', 'the item name', 150, true, 2), 'brand' => pmmd_text($in['brand'] ?? '', 'the brand', 120),
        'min_qty' => pmmd_qty($in['min_qty'] ?? '3', 0), 'remarks' => pmmd_text($in['remarks'] ?? '', 'remarks', 2000)];
    if ($id) {
        $old = pmmd_material($conn, $id);
        if (!$old) throw new InvalidArgumentException('Item not found.');
        ap_exec($conn, 'UPDATE pmmd_materials SET item_name=?, brand=?, min_qty=?, remarks=?, updated_by=? WHERE id=?', 'ssisii', $v['item_name'], $v['brand'], $v['min_qty'], $v['remarks'], pmmd_uid(), $id);
        pmmd_log($conn, 'material', $id, 'UPDATE', pmmd_diff($old, $v));
        return $id;
    }
    $qty = pmmd_qty(trim((string)($in['qty'] ?? '')) ?: '0', 0); // blank = no first stock
    $date = $qty > 0 ? pmmd_date($in['move_date'] ?? '') : null;
    return ap_tx($conn, function () use ($conn, $v, $qty, $date) {
        ap_exec($conn, 'INSERT INTO pmmd_materials (item_name, brand, current_qty, min_qty, remarks, created_by) VALUES (?,?,?,?,?,?)', 'ssiisi', $v['item_name'], $v['brand'], $qty, $v['min_qty'], $v['remarks'], pmmd_uid());
        $id = (int)mysqli_insert_id($conn);
        if ($qty > 0) ap_exec($conn, "INSERT INTO pmmd_material_moves (material_id, move_type, qty, move_date, remarks, created_by) VALUES (?, 'IN', ?, ?, 'First stock', ?)", 'iisi', $id, $qty, $date, pmmd_uid());
        pmmd_log($conn, 'material', $id, 'CREATE', $v['item_name'] . ', qty ' . $qty);
        return $id;
    });
}

function pmmd_stock_in($conn, $id, $qty, $date, $remarks = '') {
    $qty = pmmd_qty($qty); $date = pmmd_date($date); $remarks = pmmd_text($remarks, 'remarks', 2000);
    ap_tx($conn, function () use ($conn, $id, $qty, $date, $remarks) {
        $m = ap_rows($conn, 'SELECT id, item_name, current_qty FROM pmmd_materials WHERE id=? AND is_archived=0 FOR UPDATE', 'i', (int)$id)[0] ?? null;
        if (!$m) throw new InvalidArgumentException('Item not found.');
        ap_exec($conn, "INSERT INTO pmmd_material_moves (material_id, move_type, qty, move_date, remarks, created_by) VALUES (?, 'IN', ?, ?, ?, ?)", 'iissi', (int)$id, $qty, $date, $remarks, pmmd_uid());
        ap_exec($conn, 'UPDATE pmmd_materials SET current_qty=current_qty+?, updated_by=? WHERE id=?', 'iii', $qty, pmmd_uid(), (int)$id);
        pmmd_log($conn, 'material', $id, 'STOCK_IN', '+' . $qty . ' ' . $m['item_name'] . ' (now ' . ($m['current_qty'] + $qty) . ')');
    });
}

/** Usage. $personUserId OR $personOther is required. Never takes stock below 0. */
function pmmd_stock_out($conn, $id, $qty, $date, $locationId, $personUserId, $personOther, $remarks = '') {
    $qty = pmmd_qty($qty); $date = pmmd_date($date); $remarks = pmmd_text($remarks, 'remarks', 2000);
    $locationId = (int)$locationId; $personUserId = (int)$personUserId; $personOther = pmmd_text($personOther, 'the personnel name', 120);
    if ($locationId <= 0 || !ap_rows($conn, 'SELECT id FROM pmmd_locations WHERE id=? AND is_archived=0', 'i', $locationId)) throw new InvalidArgumentException('Choose a location.');
    if ($personUserId > 0) {
        if (!in_array($personUserId, array_map('intval', array_column(pmmd_users($conn), 'id')), true)) throw new InvalidArgumentException('Choose valid personnel.');
        $personOther = null;
    } elseif ($personOther === null) {
        throw new InvalidArgumentException('Choose the personnel or enter a name under Other.');
    }
    $personUserId = $personUserId > 0 ? $personUserId : null;
    ap_tx($conn, function () use ($conn, $id, $qty, $date, $locationId, $personUserId, $personOther, $remarks) {
        $m = ap_rows($conn, 'SELECT id, item_name, current_qty FROM pmmd_materials WHERE id=? AND is_archived=0 FOR UPDATE', 'i', (int)$id)[0] ?? null;
        if (!$m) throw new InvalidArgumentException('Item not found.');
        if ($qty > (int)$m['current_qty']) throw new InvalidArgumentException('Only ' . (int)$m['current_qty'] . ' left in stock.');
        ap_exec($conn, "INSERT INTO pmmd_material_moves (material_id, move_type, qty, move_date, location_id, personnel_user_id, personnel_other, remarks, created_by) VALUES (?, 'OUT', ?, ?, ?, ?, ?, ?, ?)", 'iisiissi', (int)$id, $qty, $date, $locationId, $personUserId, $personOther, $remarks, pmmd_uid());
        ap_exec($conn, 'UPDATE pmmd_materials SET current_qty=current_qty-?, updated_by=? WHERE id=?', 'iii', $qty, pmmd_uid(), (int)$id);
        pmmd_log($conn, 'material', $id, 'USAGE', '-' . $qty . ' ' . $m['item_name'] . ' (now ' . ($m['current_qty'] - $qty) . ')');
    });
}

/* ---------- partners (contractors + suppliers) ---------- */
function pmmd_partners($conn, $q = '', $type = '', $showArchived = false) {
    $type = in_array($type, ['CONTRACTOR', 'SUPPLIER', 'BOTH'], true) ? $type : '';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    return ap_rows($conn, 'SELECT p.id, p.name, p.partner_type, p.services, p.contact_person, p.contact_number, p.is_archived, EXISTS (SELECT 1 FROM pmmd_files f WHERE f.entity_type=\'PARTNER\' AND f.entity_id=p.id AND f.kind=\'PROFILE\' AND f.is_archived=0) AS has_profile FROM pmmd_partners p WHERE p.is_archived=? AND (p.name LIKE ? OR p.services LIKE ?) AND (?=\'\' OR p.partner_type=? OR p.partner_type=\'BOTH\') ORDER BY p.name', 'issss', $showArchived ? 1 : 0, $like, $like, $type, $type);
}

/** KPI cards over active records: contractors, with_profile, projects_linked, bank_hidden (records with a bank account on file). */
function pmmd_partner_kpis($conn) {
    return ap_rows($conn, "SELECT (SELECT COUNT(*) FROM pmmd_partners WHERE is_archived=0 AND partner_type IN ('CONTRACTOR','BOTH')) AS contractors,
        (SELECT COUNT(*) FROM pmmd_partners p WHERE p.is_archived=0 AND EXISTS (SELECT 1 FROM pmmd_files f WHERE f.entity_type='PARTNER' AND f.entity_id=p.id AND f.kind='PROFILE' AND f.is_archived=0)) AS with_profile,
        (SELECT COUNT(*) FROM pmmd_projects j WHERE j.is_archived=0 AND (j.contractor_id IS NOT NULL OR EXISTS (SELECT 1 FROM pmmd_project_suppliers s WHERE s.project_id=j.id))) AS projects_linked,
        (SELECT COUNT(*) FROM pmmd_partners WHERE is_archived=0 AND TRIM(COALESCE(bank_account,''))<>'') AS bank_hidden")[0];
}

/** Bank account with every digit but the last 4 replaced by '*' ('BDO 0012 3456 7632' -> 'BDO **** **** 7632'). */
function pmmd_mask_bank($s) {
    $s = (string)$s;
    $hide = max(0, preg_match_all('/\d/', $s) - 4);
    return preg_replace_callback('/\d/', function ($m) use (&$hide) { return $hide-- > 0 ? '*' : $m[0]; }, $s);
}

/** Full row incl. bank_account (detail page only; callers are TC-guarded). */
function pmmd_partner($conn, $id) {
    return ap_rows($conn, 'SELECT * FROM pmmd_partners WHERE id=?', 'i', (int)$id)[0] ?? null;
}

/** Projects where the partner is contractor or supplier, plus showcases it supplied. */
function pmmd_partner_links($conn, $id) {
    return [
        'projects' => ap_rows($conn, 'SELECT id, name FROM pmmd_projects WHERE is_archived=0 AND (contractor_id=? OR id IN (SELECT project_id FROM pmmd_project_suppliers WHERE partner_id=?)) ORDER BY name', 'ii', (int)$id, (int)$id),
        'showcases' => ap_rows($conn, 'SELECT id, code, branch FROM pmmd_showcases WHERE is_archived=0 AND supplier_id=? ORDER BY id DESC', 'i', (int)$id),
    ];
}

function pmmd_partner_save($conn, $id, array $in) {
    $id = (int)$id;
    $type = strtoupper((string)($in['partner_type'] ?? ''));
    if (!in_array($type, ['CONTRACTOR', 'SUPPLIER', 'BOTH'], true)) throw new InvalidArgumentException('Choose Contractor, Supplier or Both.');
    $v = ['name' => pmmd_text($in['name'] ?? '', 'the name', 150, true, 2), 'partner_type' => $type, 'services' => pmmd_text($in['services'] ?? '', 'services', 255),
        'contact_person' => pmmd_text($in['contact_person'] ?? '', 'the contact person', 120), 'contact_number' => pmmd_text($in['contact_number'] ?? '', 'the contact number', 60),
        'bank_account' => pmmd_text($in['bank_account'] ?? '', 'the bank account', 255), 'remarks' => pmmd_text($in['remarks'] ?? '', 'remarks', 2000)];
    // John 2026-12-14: no two contractors/suppliers with the same name (case-insensitive, archived ones included)
    // Only when creating or when the name really changed: a legacy duplicate can still be edited (remarks, phone) without renaming.
    $old = $id ? pmmd_partner($conn, $id) : null;
    if ($id && !$old) throw new InvalidArgumentException('Record not found.');
    if (!$old || mb_strtolower(trim((string)$old['name'])) !== mb_strtolower($v['name'])) {
        $dup = ap_rows($conn, 'SELECT id, is_archived FROM pmmd_partners WHERE LOWER(TRIM(name))=LOWER(?) AND id<>? LIMIT 1', 'si', $v['name'], $id);
        if ($dup) throw new InvalidArgumentException($dup[0]['is_archived'] ? 'A contractor or supplier with this name is archived. Restore it instead.' : 'A contractor or supplier with this name already exists.');
    }
    if ($id) {
        // the edit form never prints the saved number: blank = keep it, bank_clear=1 = remove it
        if ($v['bank_account'] === null && empty($in['bank_clear'])) $v['bank_account'] = $old['bank_account'];
        ap_exec($conn, 'UPDATE pmmd_partners SET name=?, partner_type=?, services=?, contact_person=?, contact_number=?, bank_account=?, remarks=?, updated_by=? WHERE id=?', 'sssssssii', $v['name'], $v['partner_type'], $v['services'], $v['contact_person'], $v['contact_number'], $v['bank_account'], $v['remarks'], pmmd_uid(), $id);
        pmmd_log($conn, 'partner', $id, 'UPDATE', pmmd_diff($old, $v));
        return $id;
    }
    ap_exec($conn, 'INSERT INTO pmmd_partners (name, partner_type, services, contact_person, contact_number, bank_account, remarks, created_by) VALUES (?,?,?,?,?,?,?,?)', 'sssssssi', $v['name'], $v['partner_type'], $v['services'], $v['contact_person'], $v['contact_number'], $v['bank_account'], $v['remarks'], pmmd_uid());
    $id = (int)mysqli_insert_id($conn);
    pmmd_log($conn, 'partner', $id, 'CREATE', $v['name'] . ' (' . $type . ')');
    return $id;
}

/* ---------- projects ---------- */
function pmmd_projects($conn, $q = '', $contractorId = 0, $showArchived = false) {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $rows = ap_rows($conn, "SELECT p.id, p.name, p.description, p.location_text, p.contractor_id, c.name AS contractor_name,
        (SELECT GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR '\x1F') FROM pmmd_project_suppliers s JOIN pmmd_partners a ON a.id=s.partner_id WHERE s.project_id=p.id) AS supplier_list,
        (SELECT COUNT(*) FROM pmmd_files f WHERE f.entity_type='PROJECT' AND f.entity_id=p.id AND f.is_archived=0) AS file_count
        FROM pmmd_projects p LEFT JOIN pmmd_partners c ON c.id=p.contractor_id WHERE p.is_archived=? AND (p.name LIKE ? OR p.description LIKE ? OR p.location_text LIKE ?) AND (?=0 OR p.contractor_id=?) ORDER BY p.name", 'isssii', $showArchived ? 1 : 0, $like, $like, $like, (int)$contractorId, (int)$contractorId);
    foreach ($rows as &$r) { $r['supplier_names'] = $r['supplier_list'] === null ? [] : explode("\x1F", $r['supplier_list']); unset($r['supplier_list']); }
    return $rows;
}

/** KPI cards over active projects: projects, contractors, suppliers (distinct), files (live). */
function pmmd_project_kpis($conn) {
    return ap_rows($conn, "SELECT COUNT(*) AS projects, COUNT(DISTINCT p.contractor_id) AS contractors,
        (SELECT COUNT(DISTINCT s.partner_id) FROM pmmd_project_suppliers s JOIN pmmd_projects j ON j.id=s.project_id WHERE j.is_archived=0) AS suppliers,
        (SELECT COUNT(*) FROM pmmd_files f JOIN pmmd_projects j ON j.id=f.entity_id WHERE f.entity_type='PROJECT' AND f.is_archived=0 AND j.is_archived=0) AS files
        FROM pmmd_projects p WHERE p.is_archived=0")[0];
}

/** Detail-card edits without the full form. $op contractor (partner 0 = none) | supplier_add | supplier_remove. */
function pmmd_project_link($conn, $projectId, $op, $partnerId) {
    $projectId = (int)$projectId; $partnerId = (int)$partnerId;
    $p = pmmd_project($conn, $projectId);
    if (!$p) throw new InvalidArgumentException('Project not found.');
    if ((int)$p['is_archived'] === 1) throw new InvalidArgumentException('Restore this project before changing it.');
    $want = ['contractor' => "'CONTRACTOR','BOTH'", 'supplier_add' => "'SUPPLIER','BOTH'", 'supplier_remove' => null];
    if (!array_key_exists($op, $want)) throw new InvalidArgumentException('Unknown action.');
    $unchanged = $op === 'contractor' && $partnerId === (int)$p['contractor_id']; // an archived contractor already on the project may stay
    if ($want[$op] && !$unchanged && ($partnerId || $op !== 'contractor') && !ap_rows($conn, "SELECT id FROM pmmd_partners WHERE id=? AND is_archived=0 AND partner_type IN ({$want[$op]})", 'i', $partnerId))
        throw new InvalidArgumentException($op === 'contractor' ? 'Choose a contractor from the directory.' : 'Choose a supplier from the directory.');
    if ($op === 'contractor') {
        ap_exec($conn, 'UPDATE pmmd_projects SET contractor_id=?, updated_by=? WHERE id=?', 'iii', $partnerId ?: null, pmmd_uid(), $projectId);
    } elseif ($op === 'supplier_add') {
        if (in_array($partnerId, $p['supplier_ids'], true)) return;
        ap_exec($conn, 'INSERT INTO pmmd_project_suppliers (project_id, partner_id) VALUES (?,?)', 'ii', $projectId, $partnerId);
    } else {
        if (!in_array($partnerId, $p['supplier_ids'], true)) throw new InvalidArgumentException('That supplier is not on this project.');
        ap_exec($conn, 'DELETE FROM pmmd_project_suppliers WHERE project_id=? AND partner_id=?', 'ii', $projectId, $partnerId);
    }
    pmmd_log($conn, 'project', $projectId, strtoupper($op), 'partner ' . $partnerId);
}

/** Row + 'supplier_ids' + 'suppliers' (id, name) + 'contractor_name'. */
function pmmd_project($conn, $id) {
    $p = ap_rows($conn, 'SELECT p.*, c.name AS contractor_name FROM pmmd_projects p LEFT JOIN pmmd_partners c ON c.id=p.contractor_id WHERE p.id=?', 'i', (int)$id)[0] ?? null;
    if (!$p) return null;
    $p['suppliers'] = ap_rows($conn, 'SELECT a.id, a.name FROM pmmd_project_suppliers s JOIN pmmd_partners a ON a.id=s.partner_id WHERE s.project_id=? ORDER BY a.name', 'i', (int)$id);
    $p['supplier_ids'] = array_map('intval', array_column($p['suppliers'], 'id'));
    return $p;
}

function pmmd_project_save($conn, $id, array $in) {
    $id = (int)$id;
    $old = $id ? pmmd_project($conn, $id) : null;
    if ($id && !$old) throw new InvalidArgumentException('Project not found.');
    // partners already on the project may stay even if archived since (the edit form lists them)
    $contractor = (int)($in['contractor_id'] ?? 0);
    if ($contractor && $contractor !== (int)($old['contractor_id'] ?? 0) && !ap_rows($conn, "SELECT id FROM pmmd_partners WHERE id=? AND is_archived=0 AND partner_type IN ('CONTRACTOR','BOTH')", 'i', $contractor)) throw new InvalidArgumentException('Choose a contractor from the directory.');
    $suppliers = array_values(array_unique(array_map('intval', (array)($in['supplier_ids'] ?? []))));
    foreach ($suppliers as $s) if (!in_array($s, $old['supplier_ids'] ?? [], true) && !ap_rows($conn, "SELECT id FROM pmmd_partners WHERE id=? AND is_archived=0 AND partner_type IN ('SUPPLIER','BOTH')", 'i', $s)) throw new InvalidArgumentException('Choose suppliers from the directory.');
    $v = ['name' => pmmd_text($in['name'] ?? '', 'the project name', 150, true, 2), 'description' => pmmd_text($in['description'] ?? '', 'the description', 5000),
        'location_text' => pmmd_text($in['location_text'] ?? '', 'the location', 200), 'contractor_id' => $contractor ?: null];
    return ap_tx($conn, function () use ($conn, $id, $v, $suppliers, $old) {
        $action = $id ? 'UPDATE' : 'CREATE';
        if ($id) {
            ap_exec($conn, 'UPDATE pmmd_projects SET name=?, description=?, location_text=?, contractor_id=?, updated_by=? WHERE id=?', 'sssiii', $v['name'], $v['description'], $v['location_text'], $v['contractor_id'], pmmd_uid(), $id);
            $changes = pmmd_diff($old, $v) . (array_map('intval', $old['supplier_ids']) == $suppliers ? '' : '; suppliers changed');
        } else {
            ap_exec($conn, 'INSERT INTO pmmd_projects (name, description, location_text, contractor_id, created_by) VALUES (?,?,?,?,?)', 'sssii', $v['name'], $v['description'], $v['location_text'], $v['contractor_id'], pmmd_uid());
            $id = (int)mysqli_insert_id($conn);
            $changes = $v['name'];
        }
        ap_exec($conn, 'DELETE FROM pmmd_project_suppliers WHERE project_id=?', 'i', $id); // this project only
        foreach ($suppliers as $s) ap_exec($conn, 'INSERT INTO pmmd_project_suppliers (project_id, partner_id) VALUES (?,?)', 'ii', $id, $s);
        pmmd_log($conn, 'project', $id, $action, $changes);
        return $id;
    });
}

/* ---------- files (private_storage/pmmd_tracking; streamed by pmmd_file.php) ---------- */
function pmmd_files($conn, $entityType, $entityId) {
    return ap_rows($conn, 'SELECT id, kind, original_name, mime, size, amount, doc_date, uploaded_at FROM pmmd_files WHERE entity_type=? AND entity_id=? AND is_archived=0 ORDER BY kind, id DESC', 'si', $entityType, (int)$entityId);
}

function pmmd_file($conn, $id) {
    return ap_rows($conn, 'SELECT * FROM pmmd_files WHERE id=? AND is_archived=0', 'i', (int)$id)[0] ?? null;
}

/** [per-file bytes, whole-request bytes] the server really takes: the shared 10 MB cap lowered by php.ini upload_max_filesize / post_max_size (live values unknown; 64 KB left for the form fields). */
function pmmd_upload_limits() {
    $b = function ($k) { $v = trim((string)ini_get($k)); $n = (float)$v; switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; } return (int)$n; };
    $post = $b('post_max_size') > 0 ? max(0, $b('post_max_size') - 65536) : PHP_INT_MAX; // 0 = unlimited
    $one = $b('upload_max_filesize') > 0 ? $b('upload_max_filesize') : PHP_INT_MAX;
    return [min(ORDESK_UPLOAD_MAX_BYTES, $one, $post), $post];
}
/** "10 MB" / "1.9 MB": rounded DOWN so the label never promises more than the server takes. */
function pmmd_mb($bytes) { return rtrim(rtrim(number_format(floor($bytes / 104857.6) / 10, 1, '.', ''), '0'), '.') . ' MB'; }

/** $upload = $_FILES['files']. PROJECT: INVOICE (amount > 0 + doc_date), BOQ, PLAN. PARTNER: PROFILE. */
function pmmd_file_add($conn, $entityType, $entityId, $kind, array $in, $upload) {
    $kinds = ['PROJECT' => ['INVOICE', 'BOQ', 'PLAN'], 'PARTNER' => ['PROFILE']];
    if (!in_array($kind, $kinds[$entityType] ?? [], true)) throw new InvalidArgumentException('Choose a valid file type.');
    $exists = $entityType === 'PROJECT' ? pmmd_project($conn, $entityId) : pmmd_partner($conn, $entityId);
    if (!$exists) throw new InvalidArgumentException('Record not found.');
    if ((int)$exists['is_archived'] === 1) throw new InvalidArgumentException('Restore this record before adding files.');
    $amount = $date = null;
    if ($kind === 'INVOICE') {
        // one amount per invoice file: several files would each add the same amount to the project cost
        if (count(array_filter((array)($upload['name'] ?? []), fn($n) => trim((string)$n) !== '')) > 1) throw new InvalidArgumentException('Upload one invoice file at a time, each with its own amount.');
        $amount = ap_amount($in['amount'] ?? '');
        $date = pmmd_date($in['doc_date'] ?? '');
    }
    // php.ini limit hit: PHP leaves the file empty with an error code; say which file and how big is allowed instead of "upload failed"
    [$maxOne] = pmmd_upload_limits();
    foreach ((array)($upload['name'] ?? []) as $i => $nm) {
        $err = (int)(((array)($upload['error'] ?? []))[$i] ?? 0); $sz = (int)(((array)($upload['size'] ?? []))[$i] ?? 0);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($err === UPLOAD_ERR_OK && $sz > $maxOne)) throw new InvalidArgumentException(basename((string)$nm) . ' is larger than ' . pmmd_mb($maxOne) . '.');
    }
    $saved = ap_store_files($upload, false, $kind, 5, 'pmmd_tracking', ['pdf', 'jpg', 'jpeg', 'png', 'xlsx']);
    if (!$saved) throw new InvalidArgumentException('Choose a file to upload.');
    ap_tx($conn, function () use ($conn, $entityType, $entityId, $kind, $saved, $amount, $date) {
        foreach ($saved as $f) {
            ap_exec($conn, 'INSERT INTO pmmd_files (entity_type, entity_id, kind, path, original_name, mime, size, amount, doc_date, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?,?)', 'sissssissi', $entityType, (int)$entityId, $kind, $f['path'], $f['original_name'], $f['mime'], (int)$f['size'], $amount, $date, pmmd_uid());
            pmmd_log($conn, strtolower($entityType), $entityId, 'FILE_ADD', $kind . ': ' . $f['original_name'] . ($amount !== null ? ' (' . $amount . ', ' . $date . ')' : ''));
        }
    }, array_column($saved, 'path'));
}

function pmmd_file_archive($conn, $fileId) {
    $f = pmmd_file($conn, $fileId);
    if (!$f) throw new InvalidArgumentException('File not found.');
    ap_exec($conn, 'UPDATE pmmd_files SET is_archived=1 WHERE id=?', 'i', (int)$fileId);
    pmmd_log($conn, strtolower($f['entity_type']), $f['entity_id'], 'FILE_ARCHIVE', $f['kind'] . ': ' . $f['original_name']);
    return $f;
}

/* ---------- showcases ---------- */
/** Every branch for the picker, grouped Ocampos / SW / Other: adt_branch_options + the Audit branch catalog + PMBBD-WH + scheduled audit inventories. */
function pmmd_branch_groups($conn) {
    require_once __DIR__ . '/audit_branch_catalog.php';
    $groups = ['Ocampos' => [], 'SW' => [], 'Other' => []];
    $catGroup = [];
    $codes = [];
    try { foreach (adt_branch_options($conn) as $c) $codes[] = (string)$c; } catch (Throwable $e) { error_log('PMMD branches: ' . $e->getMessage()); }
    try {
        // Not stores: Audit entries whose only area is H.O (ACCOUNTING, ADMIN, BILLING, ONLINE, SHOPIFY, IM MANAGER, ...) and master-list-only typos with no Audit group (MKRT).
        foreach (abc_load_branch_catalog($conn) as $c => $e) {
            if (($e['areas'] ?? []) === ['H.O'] || empty($e['groups'])) continue;
            $codes[] = (string)$c; $catGroup[(string)$c] = (string)$e['groups'][0];
        }
        $codes[] = 'PMBBD-WH'; // warehouse: showcases are stored there before delivery
        if (abc_table_exists($conn, 'audit_cal_inventories')) // scheduled sites not in the catalog; placeholder rows (area H.O / OTHERS, e.g. PMMD) are not stores
            foreach (ap_rows($conn, "SELECT branch_code, MAX(area='OFJI') AS oc FROM audit_cal_inventories WHERE branch_code<>'' GROUP BY branch_code HAVING SUM(COALESCE(area,'') NOT IN ('H.O','OTHERS'))>0") as $r) {
                $codes[] = (string)$r['branch_code'];
                if ($r['oc'] && !isset($catGroup[(string)$r['branch_code']])) $catGroup[(string)$r['branch_code']] = 'OCAMPOS'; // area OFJI = Ocampos (e.g. SM-OCAMPOS)
            }
    } catch (Throwable $e) { error_log('PMMD branch catalog: ' . $e->getMessage()); }
    foreach (array_unique(array_filter(array_map(fn($c) => strtoupper(trim($c)), $codes))) as $c) {
        $g = $c === 'PMBBD-WH' ? '' : (abc_operational_group_for_branch($c) ?: ($catGroup[$c] ?? ''));
        $groups[$g === 'OCAMPOS' ? 'Ocampos' : ($g === 'SW' ? 'SW' : 'Other')][] = $c;
    }
    foreach ($groups as &$l) sort($l, SORT_NATURAL | SORT_FLAG_CASE);
    return $groups;
}

/** Flat unique sorted list of branch codes (server validation + filters). */
function pmmd_branches($conn) {
    $all = array_merge(...array_values(pmmd_branch_groups($conn)));
    sort($all, SORT_NATURAL | SORT_FLAG_CASE);
    return $all;
}

function pmmd_showcases($conn, $q = '', $showArchived = false, $branch = '', $supplierId = 0) {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $branch = (string)$branch;
    // a real branch code matches exactly (SW1 must not also list SW10); anything else is a "contains" match, so a partial "SW" still works
    $exact = $branch !== '' && ap_rows($conn, 'SELECT 1 FROM pmmd_showcases WHERE branch=? LIMIT 1', 's', $branch) ? 1 : 0;
    return ap_rows($conn, "SELECT s.id, s.code, s.width_cm, s.depth_cm, s.height_cm, s.branch, s.supplier_id, DATE(s.created_at) AS added, p.name AS supplier_name, (SELECT COUNT(*) FROM pmmd_showcase_entries e WHERE e.showcase_id=s.id AND e.entry_type='DEFECT') AS defects FROM pmmd_showcases s LEFT JOIN pmmd_partners p ON p.id=s.supplier_id WHERE s.is_archived=? AND (s.code LIKE ? OR s.branch LIKE ? OR p.name LIKE ?) AND (s.branch=? OR (?=0 AND s.branch LIKE ?)) AND (?=0 OR s.supplier_id=?) ORDER BY s.id DESC", 'issssisii', $showArchived ? 1 : 0, $like, $like, $like, $branch, $exact, '%' . addcslashes($branch, '%_\\') . '%', (int)$supplierId, (int)$supplierId);
}

/** KPI cards over active showcases: showcases, no_defects, branches, suppliers. */
function pmmd_showcase_kpis($conn) {
    return ap_rows($conn, "SELECT COUNT(*) AS showcases, COALESCE(SUM(NOT EXISTS (SELECT 1 FROM pmmd_showcase_entries e WHERE e.showcase_id=s.id AND e.entry_type='DEFECT')),0) AS no_defects, COUNT(DISTINCT s.branch) AS branches, COUNT(DISTINCT s.supplier_id) AS suppliers FROM pmmd_showcases s WHERE s.is_archived=0")[0];
}

/** Row + supplier_name (never bank data) + 'entries' (newest first). */
function pmmd_showcase($conn, $id) {
    $s = ap_rows($conn, 'SELECT s.*, p.name AS supplier_name FROM pmmd_showcases s LEFT JOIN pmmd_partners p ON p.id=s.supplier_id WHERE s.id=?', 'i', (int)$id)[0] ?? null;
    if (!$s) return null;
    $s['entries'] = ap_rows($conn, 'SELECT e.entry_type, e.details, e.created_at, u.full_name AS created_by_name FROM pmmd_showcase_entries e LEFT JOIN users u ON u.id=e.created_by WHERE e.showcase_id=? ORDER BY e.id DESC', 'i', (int)$id);
    return $s;
}

/** Add ($id 0: code SC-0000001 from the new id, same transaction) or edit. Branch must come from pmmd_branches() (or stay as saved). */
function pmmd_showcase_save($conn, $id, array $in) {
    $id = (int)$id;
    $dim = function ($k, $label) use ($in) {
        $x = trim((string)($in[$k] ?? ''));
        if (!is_numeric($x) || (float)$x <= 0 || (float)$x > 9999) throw new InvalidArgumentException('Enter the ' . $label . ' in cm (greater than 0).');
        return number_format((float)$x, 1, '.', '');
    };
    $v = ['width_cm' => $dim('width_cm', 'width'), 'depth_cm' => $dim('depth_cm', 'depth'), 'height_cm' => $dim('height_cm', 'height'), 'branch' => strtoupper(trim((string)($in['branch'] ?? '')))];
    $old = $id ? pmmd_showcase($conn, $id) : null;
    if ($id && !$old) throw new InvalidArgumentException('Showcase not found.');
    if ($v['branch'] === '' || ($v['branch'] !== ($old['branch'] ?? null) && !in_array($v['branch'], pmmd_branches($conn), true))) throw new InvalidArgumentException('Choose a branch from the list.');
    $supplier = (int)($in['supplier_id'] ?? 0);
    if ($supplier && $supplier !== (int)($old['supplier_id'] ?? 0) && !ap_rows($conn, "SELECT id FROM pmmd_partners WHERE id=? AND is_archived=0 AND partner_type IN ('SUPPLIER','BOTH')", 'i', $supplier)) throw new InvalidArgumentException('Choose a supplier from the directory.');
    $v['supplier_id'] = $supplier ?: null;
    $v['remarks'] = pmmd_text($in['remarks'] ?? '', 'remarks', 2000);
    return ap_tx($conn, function () use ($conn, $id, $v, $old) {
        if ($id) {
            ap_exec($conn, 'UPDATE pmmd_showcases SET width_cm=?, depth_cm=?, height_cm=?, branch=?, supplier_id=?, remarks=?, updated_by=? WHERE id=?', 'sssssssi', $v['width_cm'], $v['depth_cm'], $v['height_cm'], $v['branch'], $v['supplier_id'], $v['remarks'], pmmd_uid(), $id);
            pmmd_log($conn, 'showcase', $id, 'UPDATE', pmmd_diff($old, $v));
            return $id;
        }
        ap_exec($conn, 'INSERT INTO pmmd_showcases (width_cm, depth_cm, height_cm, branch, supplier_id, remarks, created_by) VALUES (?,?,?,?,?,?,?)', 'ssssisi', $v['width_cm'], $v['depth_cm'], $v['height_cm'], $v['branch'], $v['supplier_id'], $v['remarks'], pmmd_uid());
        $id = (int)mysqli_insert_id($conn);
        ap_exec($conn, 'UPDATE pmmd_showcases SET code=? WHERE id=?', 'si', sprintf('SC-%07d', $id), $id);
        pmmd_log($conn, 'showcase', $id, 'CREATE', sprintf('SC-%07d', $id) . ' ' . $v['branch']);
        return $id;
    });
}

function pmmd_showcase_entry_add($conn, $id, $type, $details) {
    $type = strtoupper((string)$type);
    if (!in_array($type, ['DEFECT', 'REMARK'], true)) throw new InvalidArgumentException('Choose Defect or Remark.');
    $details = pmmd_text($details, 'the details', 2000, true, 2);
    $s = pmmd_showcase($conn, $id);
    if (!$s) throw new InvalidArgumentException('Showcase not found.');
    if ((int)$s['is_archived'] === 1) throw new InvalidArgumentException('Restore this showcase before adding entries.');
    ap_exec($conn, 'INSERT INTO pmmd_showcase_entries (showcase_id, entry_type, details, created_by) VALUES (?,?,?,?)', 'issi', (int)$id, $type, $details, pmmd_uid());
    pmmd_log($conn, 'showcase', $id, 'ENTRY', $type . ': ' . mb_substr($details, 0, 120));
}

/* ---------- reports + export ---------- */
/** Period keys of a date: monthly 2026-11, quarterly 2026-Q4, yearly 2026. */
function pmmd_period_keys($date) {
    $y = substr((string)$date, 0, 4); $m = (int)substr((string)$date, 5, 2);
    return ['monthly' => sprintf('%s-%02d', $y, $m), 'quarterly' => $y . '-Q' . (int)ceil($m / 3), 'yearly' => $y];
}

/** mode + checked period keys from a GET/POST array; invalid values are dropped. Empty periods = all. */
function pmmd_period_filter(array $src) {
    $mode = in_array($src['mode'] ?? '', ['monthly', 'quarterly', 'yearly'], true) ? $src['mode'] : 'monthly';
    $re = ['monthly' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'quarterly' => '/^\d{4}-Q[1-4]$/', 'yearly' => '/^\d{4}$/'][$mode];
    $periods = array_values(array_filter((array)($src['periods'] ?? []), fn($p) => is_string($p) && preg_match($re, $p)));
    // periods were sent but none is valid (unknown key, or "none" = nothing checked): match nothing, never "all"
    if (!$periods && !empty($src['periods'])) $periods = ['none'];
    return [$mode, $periods];
}

/** [material id => chart label] of active items: the item name, plus " #id" when two active items share a name (usage is grouped per item, never merged by name). */
function pmmd_material_labels($conn) {
    $rows = ap_rows($conn, 'SELECT id, item_name FROM pmmd_materials WHERE is_archived=0');
    $count = array_count_values(array_column($rows, 'item_name'));
    $out = [];
    foreach ($rows as $r) $out[(int)$r['id']] = $count[$r['item_name']] > 1 ? $r['item_name'] . ' #' . $r['id'] : $r['item_name'];
    return $out;
}

/* Model for the shared Charges-style engines (same layout as adir_history_slice in helpers/audit_directory_history.php):
   ['today','year','years','series'=>['cost'=>['amount'],'usage'=>['qty'],'defects'=>['count']],
    'periods'=>['monthly'=>[year=>[row,...12]], 'quarterly'=>[year=>[row,...4]], 'yearly'=>[row,...]]]
   row = id,label,full,start,end,key,state(future|current|past), cost (float, null if future), usage (map material name => qty, null if future),
         defects (map branch => count, null if future), defects_supplier (map supplier name | 'No supplier' => count, null if future).
   Cost = SUM(amount) of live INVOICE files by doc_date; usage = SUM(OUT qty) per material by move_date; defects = DEFECT entries of active showcases by entry date.
   Engine picks the Top 5 over checked periods. Dashboard sub-tabs: project_cost = cost, materials_used = usage, low_stock = usage limited to $lowStock names, showcases = defects. */
function pmmd_report_model($conn) {
    $today = date('Y-m-d');
    $inv = ap_rows($conn, "SELECT doc_date d, amount FROM pmmd_files WHERE kind='INVOICE' AND is_archived=0 AND doc_date IS NOT NULL AND amount IS NOT NULL AND entity_type='PROJECT' AND entity_id IN (SELECT id FROM pmmd_projects WHERE is_archived=0)");
    $use = ap_rows($conn, "SELECT v.move_date d, v.qty, m.id FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id WHERE v.move_type='OUT' AND m.is_archived=0");
    $names = pmmd_material_labels($conn);
    $def = ap_rows($conn, "SELECT DATE(e.created_at) d, s.branch, COALESCE(p.name, 'No supplier') AS supplier FROM pmmd_showcase_entries e JOIN pmmd_showcases s ON s.id=e.showcase_id LEFT JOIN pmmd_partners p ON p.id=s.supplier_id WHERE e.entry_type='DEFECT' AND s.is_archived=0");
    $cost = []; $usage = []; $defB = []; $defS = []; $years = [(int)date('Y')];
    foreach ($inv as $r) { $years[] = (int)substr($r['d'], 0, 4); foreach (pmmd_period_keys($r['d']) as $k) $cost[$k] = ($cost[$k] ?? 0) + (float)$r['amount']; }
    foreach ($use as $r) { $years[] = (int)substr($r['d'], 0, 4); $nm = $names[(int)$r['id']] ?? ('#' . $r['id']); foreach (pmmd_period_keys($r['d']) as $k) $usage[$k][$nm] = ($usage[$k][$nm] ?? 0) + (int)$r['qty']; }
    foreach ($def as $r) { $years[] = (int)substr($r['d'], 0, 4); foreach (pmmd_period_keys($r['d']) as $k) { $defB[$k][$r['branch']] = ($defB[$k][$r['branch']] ?? 0) + 1; $defS[$k][$r['supplier']] = ($defS[$k][$r['supplier']] ?? 0) + 1; } }
    $years = range(min($years), max($years));
    $row = function ($key, $id, $label, $full, $start, $end) use ($today, $cost, $usage, $defB, $defS) {
        $state = $start > $today ? 'future' : ($end >= $today ? 'current' : 'past');
        $f = $state === 'future';
        return ['id' => (string)$id, 'label' => $label, 'full' => $full, 'start' => $start, 'end' => $end, 'key' => $key, 'state' => $state,
            'cost' => $f ? null : round($cost[$key] ?? 0, 2), 'usage' => $f ? null : (object)($usage[$key] ?? []),
            'defects' => $f ? null : (object)($defB[$key] ?? []), 'defects_supplier' => $f ? null : (object)($defS[$key] ?? [])];
    };
    $mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $monthly = $quarterly = $yearly = [];
    foreach ($years as $y) {
        for ($m = 1; $m <= 12; $m++) {
            $s = sprintf('%04d-%02d-01', $y, $m);
            $monthly[$y][] = $row(sprintf('%d-%02d', $y, $m), $m, $mon[$m - 1], date('F', strtotime($s)) . ' ' . $y, $s, date('Y-m-t', strtotime($s)));
        }
        for ($q = 1; $q <= 4; $q++) $quarterly[$y][] = $row($y . '-Q' . $q, $q, 'Q' . $q, 'Q' . $q . ' ' . $y, sprintf('%04d-%02d-01', $y, $q * 3 - 2), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $q * 3))));
        $yearly[] = $row((string)$y, $y, (string)$y, (string)$y, $y . '-01-01', $y . '-12-31');
    }
    return ['today' => $today, 'year' => (int)date('Y'), 'years' => $years, 'series' => ['cost' => ['amount'], 'usage' => ['qty'], 'defects' => ['count']], 'periods' => ['monthly' => $monthly, 'quarterly' => $quarterly, 'yearly' => $yearly]];
}

/** [filename, headers, rows] for arm_export_xlsx. $module materials|projects|showcases; $periods empty = all. */
function pmmd_export_data($conn, $module, $mode, array $periods) {
    $keep = fn($date) => !$periods || in_array(pmmd_period_keys($date)[$mode], $periods, true);
    $rows = [];
    if ($module === 'projects') {
        $headers = ['Invoice Date', 'Project', 'Contractor', 'Amount', 'File'];
        foreach (ap_rows($conn, "SELECT f.doc_date, p.name AS project, c.name AS contractor, f.amount, f.original_name FROM pmmd_files f JOIN pmmd_projects p ON p.id=f.entity_id LEFT JOIN pmmd_partners c ON c.id=p.contractor_id WHERE f.entity_type='PROJECT' AND p.is_archived=0 AND f.kind='INVOICE' AND f.is_archived=0 AND f.doc_date IS NOT NULL ORDER BY f.doc_date, f.id") as $r)
            if ($keep($r['doc_date'])) $rows[] = [$r['doc_date'], $r['project'], (string)$r['contractor'], (float)$r['amount'], $r['original_name']];
    } elseif ($module === 'materials') {
        $headers = ['Date', 'Item', 'Brand', 'Qty Used', 'Location', 'Personnel', 'Remarks'];
        foreach (ap_rows($conn, "SELECT v.move_date, m.item_name, m.brand, v.qty, l.name AS location, COALESCE(u.full_name, v.personnel_other) AS personnel, v.remarks FROM pmmd_material_moves v JOIN pmmd_materials m ON m.id=v.material_id LEFT JOIN pmmd_locations l ON l.id=v.location_id LEFT JOIN users u ON u.id=v.personnel_user_id WHERE v.move_type='OUT' AND m.is_archived=0 ORDER BY v.move_date, v.id") as $r)
            if ($keep($r['move_date'])) $rows[] = [$r['move_date'], $r['item_name'], (string)$r['brand'], (int)$r['qty'], (string)$r['location'], (string)$r['personnel'], (string)$r['remarks']];
    } elseif ($module === 'low_stock') {
        // snapshot of items at or below their minimum; Used = OUT qty inside the checked periods
        $headers = ['Item', 'Brand', 'Current Qty', 'Minimum', 'Last Bought', 'Used in Period'];
        $used = [];
        foreach (ap_rows($conn, "SELECT material_id, move_date, qty FROM pmmd_material_moves WHERE move_type='OUT'") as $r)
            if ($keep($r['move_date'])) $used[$r['material_id']] = ($used[$r['material_id']] ?? 0) + (int)$r['qty'];
        foreach (ap_rows($conn, 'SELECT m.*, ' . PMMD_MAT_SUMS . ' FROM pmmd_materials m WHERE m.is_archived=0 AND m.current_qty <= m.min_qty ORDER BY m.item_name') as $r)
            $rows[] = [$r['item_name'], (string)$r['brand'], (int)$r['current_qty'], (int)$r['min_qty'], (string)$r['last_bought'], $used[$r['id']] ?? 0];
    } elseif ($module === 'defects') {
        $headers = ['Date', 'Showcase', 'Branch', 'Supplier', 'Details'];
        foreach (ap_rows($conn, "SELECT DATE(e.created_at) d, s.code, s.branch, p.name AS supplier, e.details FROM pmmd_showcase_entries e JOIN pmmd_showcases s ON s.id=e.showcase_id LEFT JOIN pmmd_partners p ON p.id=s.supplier_id WHERE e.entry_type='DEFECT' AND s.is_archived=0 ORDER BY e.created_at, e.id") as $r)
            if ($keep($r['d'])) $rows[] = [$r['d'], $r['code'], $r['branch'], (string)$r['supplier'], $r['details']];
    } else {
        $headers = ['Code', 'Width cm', 'Depth cm', 'Height cm', 'Branch', 'Supplier', 'Defects', 'Added'];
        foreach (pmmd_showcases($conn) as $r) {
            if ($keep($r['added'])) $rows[] = [$r['code'], (float)$r['width_cm'], (float)$r['depth_cm'], (float)$r['height_cm'], $r['branch'], (string)$r['supplier_name'], (int)$r['defects'], $r['added']];
        }
    }
    return ['PMMD-' . ucfirst($module) . '-' . date('Ymd') . '.xlsx', $headers, $rows];
}
