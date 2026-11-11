<?php
/* PATCH Stock Transfer: Branch <-> Branch (request first) and Branch -> H.O. -> Branch (verify + forward) transfers.
   Stock Control = H.O. = location 'SM' (same code pouch_delivery uses). Records only: POSTED never changes on-hand stock. */
require_once __DIR__.'/stock_requests.php'; // attachment validate/normalize/move helpers are reused

if (!function_exists('mb_strlen')) { function mb_strlen($s) { return strlen((string)$s); } }
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return $l === null ? substr((string)$s, $a) : substr((string)$s, $a, $l); } }
if (!defined('STTR_HO')) define('STTR_HO', 'SM');
if (!defined('STTR_UPLOAD_DIR')) define('STTR_UPLOAD_DIR', 'uploads/stock_transfers');

if (!function_exists('sttr_h')) {
    function sttr_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('sttr_branches')) {
    function sttr_branches() { return ['OFAR','OGAL','OMEG','ORMI','OMOA','OBIC']; } // SW Asia has no default module access, so it could never receive; add it when it gets access
}
if (!function_exists('sttr_locations')) {
    function sttr_locations() { return array_merge(sttr_branches(), [STTR_HO]); }
}
if (!function_exists('sttr_loc_label')) {
    function sttr_loc_label($loc) {
        $loc = strtoupper(trim((string)$loc));
        if ($loc === STTR_HO) return 'H.O. (Stock Control)';
        return function_exists('ordesk_branch_label') ? ordesk_branch_label($loc) : $loc;
    }
}
if (!function_exists('sttr_status_label')) {
    function sttr_status_label($s, $onHold = 0) {
        $m = ['REQUESTED'=>'Requested','PENDING_VERIFY'=>'Pending (H.O. verify)','FOR_RECEIVING'=>'For receiving','RECEIVED'=>'Received - for approval',
              'POSTED'=>'Posted','REJECTED'=>'Rejected','DECLINED'=>'Declined','CANCELLED'=>'Cancelled'];
        $l = $m[$s] ?? $s;
        return ($s === 'RECEIVED' && $onHold) ? 'Received - on hold' : $l;
    }
}

/* ---------- schema ---------- */
if (!function_exists('sttr_ensure_schema')) {
    function sttr_ensure_schema($conn) {
        static $done = false; if ($done) return; $done = true;
        $sql = [
            "CREATE TABLE IF NOT EXISTS stock_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transfer_no VARCHAR(40) NOT NULL,
                route VARCHAR(12) NOT NULL,
                mode VARCHAR(16) NULL,
                from_loc VARCHAR(20) NOT NULL,
                to_loc VARCHAR(20) NOT NULL,
                status VARCHAR(20) NOT NULL,
                on_hold TINYINT(1) NOT NULL DEFAULT 0,
                reason VARCHAR(500) NULL,
                description VARCHAR(500) NULL,
                package_count INT NULL,
                courier VARCHAR(20) NULL, courier_name VARCHAR(150) NULL,
                received_package_count INT NULL,
                requested_by INT NULL, requested_by_name VARCHAR(190) NULL,
                sent_by INT NULL, sent_by_name VARCHAR(190) NULL, sent_at DATETIME NULL,
                verified_by INT NULL, verified_by_name VARCHAR(190) NULL, verified_at DATETIME NULL, verify_notes VARCHAR(500) NULL,
                received_by INT NULL, received_by_name VARCHAR(190) NULL, received_at DATETIME NULL, receive_notes VARCHAR(500) NULL,
                receiver_name VARCHAR(150) NULL, receiver_id_number VARCHAR(150) NULL,
                decision_by INT NULL, decision_by_name VARCHAR(190) NULL, decision_at DATETIME NULL, decision_notes VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_sttr_no (transfer_no),
                INDEX idx_sttr_status (status), INDEX idx_sttr_from (from_loc), INDEX idx_sttr_to (to_loc)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_transfer_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transfer_id INT NOT NULL,
                item_code VARCHAR(80) NULL,
                item_name VARCHAR(190) NOT NULL,
                unit VARCHAR(30) NOT NULL DEFAULT 'PCS',
                qty_requested DECIMAL(14,2) NOT NULL DEFAULT 0,
                qty_sent DECIMAL(14,2) NOT NULL DEFAULT 0,
                qty_received DECIMAL(14,2) NULL,
                note VARCHAR(255) NULL,
                INDEX idx_sttr_item_transfer (transfer_id),
                CONSTRAINT fk_sttr_item_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_transfer_attachments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transfer_id INT NOT NULL,
                stage VARCHAR(12) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                mime VARCHAR(100) NULL,
                size INT NULL,
                uploaded_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sttr_att_transfer (transfer_id),
                CONSTRAINT fk_sttr_att_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_transfer_logs (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                transfer_id INT NOT NULL,
                action VARCHAR(30) NOT NULL,
                from_status VARCHAR(20) NULL,
                to_status VARCHAR(20) NULL,
                actor_id INT NULL,
                actor_name VARCHAR(190) NULL,
                actor_loc VARCHAR(20) NULL,
                note VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sttr_log_transfer (transfer_id),
                CONSTRAINT fk_sttr_log_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($sql as $q) { if (!mysqli_query($conn, $q)) throw new RuntimeException('Unable to prepare Stock Transfer tables.'); }
        foreach (['courier' => "ADD COLUMN courier VARCHAR(20) NULL AFTER package_count, ADD COLUMN courier_name VARCHAR(150) NULL AFTER courier",
                  'receiver_id_number' => "ADD COLUMN receiver_name VARCHAR(150) NULL AFTER receive_notes, ADD COLUMN receiver_id_number VARCHAR(150) NULL AFTER receiver_name"] as $col => $alter) { // tables created before these columns
            $has = mysqli_query($conn, "SHOW COLUMNS FROM stock_transfers LIKE '$col'");
            if ($has && mysqli_num_rows($has) === 0 && !mysqli_query($conn, "ALTER TABLE stock_transfers $alter")) throw new RuntimeException('Unable to prepare Stock Transfer tables.');
        }
    }
}

/* ---------- actor + permissions ---------- */
if (!function_exists('sttr_actor')) {
    /* Effective session role only (V2.684). kind: ADMIN | STOCK (loc SM) | BRANCH (loc = own branch) | null. */
    function sttr_actor() {
        $id = (int)($_SESSION['user_id'] ?? 0); if ($id <= 0) return null;
        $name = trim((string)($_SESSION['full_name'] ?? $_SESSION['email'] ?? 'User'));
        if (function_exists('ordesk_is_admin') && ordesk_is_admin()) return ['id'=>$id,'name'=>$name,'kind'=>'ADMIN','loc'=>''];
        if (function_exists('ordesk_is_stock_team') && ordesk_is_stock_team()) return ['id'=>$id,'name'=>$name,'kind'=>'STOCK','loc'=>STTR_HO];
        if (function_exists('ordesk_is_branch_user') && ordesk_is_branch_user() && in_array(ordesk_current_branch(), sttr_branches(), true))
            return ['id'=>$id,'name'=>$name,'kind'=>'BRANCH','loc'=>ordesk_current_branch()];
        return null;
    }
}
if (!function_exists('sttr_can')) {
    /* One permission table, used by the page, the notifications and check.php. */
    function sttr_can($action, $t, $a) {
        if (!$a || !$t) return false;
        $s = $t['status']; $route = $t['route']; $kind = $a['kind']; $loc = $a['loc'];
        $stockLike = in_array($kind, ['STOCK','ADMIN'], true);
        $atFrom = $kind !== 'ADMIN' && $loc === $t['from_loc'];
        $atTo = $kind !== 'ADMIN' && $loc === $t['to_loc'];
        switch ($action) {
            case 'view':    return $stockLike || $atFrom || $atTo;
            case 'send':    // holder answers a request
            case 'decline': return $s === 'REQUESTED' && $atFrom;
            case 'cancel':
                if ($s === 'REQUESTED') return $atTo;
                if ($s === 'PENDING_VERIFY') return $atFrom;
                if ($s === 'FOR_RECEIVING') return $route === 'DIRECT' ? $atFrom : $stockLike;
                return false;
            case 'verify':
            case 'reject_verify': return $s === 'PENDING_VERIFY' && $route === 'VIA_HO' && $stockLike;
            case 'receive': return $s === 'FOR_RECEIVING' && $atTo;
            case 'decide':  return $s === 'RECEIVED' && $stockLike;
        }
        return false;
    }
}

/* ---------- reads ---------- */
if (!function_exists('sttr_rows')) {
    function sttr_rows($conn, $sql, $types = '', $params = []) {
        $st = mysqli_prepare($conn, $sql); if (!$st) return [];
        if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
        mysqli_stmt_execute($st); $r = mysqli_stmt_get_result($st); $out = [];
        while ($r && ($row = mysqli_fetch_assoc($r))) $out[] = $row;
        mysqli_stmt_close($st); return $out;
    }
}
if (!function_exists('sttr_get')) {
    function sttr_get($conn, $id) { $r = sttr_rows($conn, "SELECT * FROM stock_transfers WHERE id=? LIMIT 1", 'i', [(int)$id]); return $r[0] ?? null; }
}
if (!function_exists('sttr_items')) {
    function sttr_items($conn, $id) { return sttr_rows($conn, "SELECT * FROM stock_transfer_items WHERE transfer_id=? ORDER BY id", 'i', [(int)$id]); }
}
if (!function_exists('sttr_logs')) {
    function sttr_logs($conn, $id) { return sttr_rows($conn, "SELECT * FROM stock_transfer_logs WHERE transfer_id=? ORDER BY id", 'i', [(int)$id]); }
}
if (!function_exists('sttr_attachments')) {
    function sttr_attachments($conn, $id) { return sttr_rows($conn, "SELECT id,transfer_id,stage,file_name,mime,size,created_at FROM stock_transfer_attachments WHERE transfer_id=? ORDER BY id", 'i', [(int)$id]); }
}
if (!function_exists('sttr_attachment_get')) {
    function sttr_attachment_get($conn, $id, $tid) { $r = sttr_rows($conn, "SELECT * FROM stock_transfer_attachments WHERE id=? AND transfer_id=? LIMIT 1", 'ii', [(int)$id, (int)$tid]); return $r[0] ?? null; }
}
if (!function_exists('sttr_action_where')) {
    /* Rows that need THIS actor to act. Shared by the sidebar count, the bell and the "Needs my action" tab. */
    function sttr_action_where($a) {
        if (!$a) return ['0=1', '', []];
        if ($a['kind'] === 'ADMIN') return ["status IN ('PENDING_VERIFY','RECEIVED')", '', []];
        $loc = $a['loc']; $p = [$loc, $loc];
        $own = "((status='REQUESTED' AND from_loc=?) OR (status='FOR_RECEIVING' AND to_loc=?))";
        if ($a['kind'] === 'STOCK') return ["(status IN ('PENDING_VERIFY','RECEIVED') OR $own)", 'ss', $p];
        return [$own, 'ss', $p];
    }
}
if (!function_exists('sttr_action_rows')) {
    function sttr_action_rows($conn, $a, $limit = 50) {
        [$w, $t, $p] = sttr_action_where($a);
        return sttr_rows($conn, "SELECT * FROM stock_transfers WHERE $w ORDER BY updated_at DESC LIMIT ".(int)$limit, $t, $p);
    }
}
if (!function_exists('sttr_action_count')) {
    function sttr_action_count($conn, $a) {
        [$w, $t, $p] = sttr_action_where($a);
        $r = sttr_rows($conn, "SELECT COUNT(*) AS c FROM stock_transfers WHERE $w", $t, $p); return (int)($r[0]['c'] ?? 0);
    }
}
if (!function_exists('sttr_list')) {
    function sttr_list($conn, $a, $limit = 200) {
        if (!$a) return [];
        $limit = (int)$limit;
        if (in_array($a['kind'], ['STOCK','ADMIN'], true)) return sttr_rows($conn, "SELECT * FROM stock_transfers ORDER BY updated_at DESC LIMIT $limit");
        return sttr_rows($conn, "SELECT * FROM stock_transfers WHERE from_loc=? OR to_loc=? ORDER BY updated_at DESC LIMIT $limit", 'ss', [$a['loc'], $a['loc']]);
    }
}

/* ---------- writes ---------- */
if (!function_exists('sttr_exec')) {
    function sttr_exec($conn, $sql, $types = '', $params = []) {
        $st = mysqli_prepare($conn, $sql); if (!$st) throw new RuntimeException('Unable to save. Please try again.');
        if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
        if (!mysqli_stmt_execute($st)) { mysqli_stmt_close($st); throw new RuntimeException('Unable to save. Please try again.'); }
        $n = mysqli_stmt_affected_rows($st); $id = mysqli_insert_id($conn); mysqli_stmt_close($st);
        return [$n, $id];
    }
}
if (!function_exists('sttr_log')) {
    function sttr_log($conn, $tid, $action, $from, $to, $a, $note = '') {
        sttr_exec($conn, "INSERT INTO stock_transfer_logs (transfer_id,action,from_status,to_status,actor_id,actor_name,actor_loc,note) VALUES (?,?,?,?,?,?,?,?)",
            'isssisss', [(int)$tid, $action, $from, $to, (int)$a['id'], $a['name'], $a['loc'] ?: $a['kind'], mb_substr((string)$note, 0, 500)]);
    }
}
if (!function_exists('sttr_transition')) {
    /* Status guard: the UPDATE only matches while the row is still in $from, so a double click or a second user cannot move it twice. */
    function sttr_transition($conn, $id, $from, $to, $a, $action, $note = '', $sets = []) {
        $sets = $sets + ['on_hold' => 0]; // $sets keys are fixed column names from the callers below, never user input
        $cols = ['status=?']; $vals = [$to]; $types = 's';
        foreach ($sets as $c => $v) { $cols[] = "$c=?"; $vals[] = $v; $types .= 's'; }
        $vals[] = (int)$id; $vals[] = $from; $types .= 'is';
        [$n] = sttr_exec($conn, "UPDATE stock_transfers SET ".implode(',', $cols)." WHERE id=? AND status=?", $types, $vals);
        if ($n !== 1) return false;
        sttr_log($conn, $id, $action, $from, $to, $a, $note);
        return true;
    }
}
if (!function_exists('sttr_next_no')) {
    function sttr_next_no($conn) {
        for ($i = 0; $i < 8; $i++) {
            $no = 'ST-'.date('Ymd').'-'.random_int(1000, 9999);
            if (!sttr_rows($conn, "SELECT id FROM stock_transfers WHERE transfer_no=?", 's', [$no])) return $no;
        }
        throw new RuntimeException('Unable to create a transfer number. Please try again.');
    }
}
if (!function_exists('sttr_note')) {
    function sttr_note($v, $required, $label = 'Note') {
        $v = trim((string)$v);
        if ($required && mb_strlen($v) < 3) throw new InvalidArgumentException($label.' is required (at least 3 characters).');
        if (mb_strlen($v) > 500) throw new InvalidArgumentException($label.' must be 500 characters or less.');
        return $v;
    }
}
if (!function_exists('sttr_clean_items')) {
    /* $raw = ['name'=>[], 'code'=>[], 'unit'=>[], 'qty'=>[]]; blank rows are skipped. */
    function sttr_clean_items($raw) {
        $out = []; $names = (array)($raw['name'] ?? []);
        foreach ($names as $i => $name) {
            $name = trim((string)$name); $qtyRaw = trim((string)(((array)($raw['qty'] ?? []))[$i] ?? ''));
            if ($name === '' && $qtyRaw === '') continue;
            if ($name === '') throw new InvalidArgumentException('Item '.($i+1).' needs a name.');
            if (!is_numeric($qtyRaw) || (float)$qtyRaw <= 0) throw new InvalidArgumentException('Item "'.$name.'" needs a quantity above 0.');
            $out[] = ['code'=>mb_substr(trim((string)(((array)($raw['code'] ?? []))[$i] ?? '')), 0, 80), 'name'=>mb_substr($name, 0, 190),
                      'unit'=>mb_substr(trim((string)(((array)($raw['unit'] ?? []))[$i] ?? '')) ?: 'PCS', 0, 30), 'qty'=>round((float)$qtyRaw, 2)];
        }
        if (count($out) > 50) throw new InvalidArgumentException('You can add up to 50 items.');
        return $out;
    }
}
if (!function_exists('sttr_attach_validate')) {
    /* Returns validated files ([] when none picked). $require => at least one. */
    function sttr_attach_validate($files, $require) {
        if (!$require && !stockreq_normalize_files($files)) return [];
        try { return stockreq_validate_attachments($files); }
        catch (InvalidArgumentException $e) { throw new InvalidArgumentException($require ? 'Attach at least one photo or PDF as proof of receipt.' : $e->getMessage()); }
    }
}
if (!function_exists('sttr_save_attachments')) {
    function sttr_save_attachments($conn, $tid, $no, $stage, $checked, &$disk) {
        if (!$checked) return;
        $dir = dirname(__DIR__).DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'stock_transfers';
        ordesk_ensure_upload_dir($dir);
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$no); $uid = (int)($_SESSION['user_id'] ?? 0);
        foreach ($checked as $c) {
            $info = $c['info']; $stored = $safe.'_'.strtolower($stage).'_'.bin2hex(random_bytes(5)).'.'.$info['extension'];
            $target = $dir.DIRECTORY_SEPARATOR.$stored;
            if (!stockreq_move_upload($c['tmp'], $target)) throw new RuntimeException('Failed to save attachment.');
            $disk[] = $target;
            sttr_exec($conn, "INSERT INTO stock_transfer_attachments (transfer_id,stage,file_path,file_name,mime,size,uploaded_by) VALUES (?,?,?,?,?,?,?)",
                'issssii', [(int)$tid, $stage, STTR_UPLOAD_DIR.'/'.$stored, mb_substr((string)$info['original_name'], 0, 255), (string)$info['mime'], (int)$info['size'], $uid]);
        }
    }
}
if (!function_exists('sttr_tx')) {
    /* Runs $fn in a transaction; on any failure rolls back and removes files already moved to disk. */
    function sttr_tx($conn, $fn) {
        $disk = [];
        mysqli_begin_transaction($conn);
        try { $res = $fn($disk); mysqli_commit($conn); return $res; }
        catch (Throwable $e) { mysqli_rollback($conn); foreach ($disk as $f) { if (is_file($f)) @unlink($f); } throw $e; }
    }
}
if (!function_exists('sttr_insert_items')) {
    function sttr_insert_items($conn, $tid, $items, $sent) {
        foreach ($items as $it) sttr_exec($conn, "INSERT INTO stock_transfer_items (transfer_id,item_code,item_name,unit,qty_requested,qty_sent) VALUES (?,?,?,?,?,?)",
            'isssdd', [$tid, $it['code'], $it['name'], $it['unit'], $it['qty'], $sent ? $it['qty'] : 0]);
    }
}
if (!function_exists('sttr_guard_loc')) {
    function sttr_guard_loc($loc, $allowHo = true) {
        $loc = strtoupper(trim((string)$loc));
        if (!in_array($loc, $allowHo ? sttr_locations() : sttr_branches(), true)) throw new InvalidArgumentException('Choose a valid location.');
        return $loc;
    }
}

/* 1) DIRECT: the branch that needs the item asks the branch that has it. */
if (!function_exists('sttr_create_request')) {
    function sttr_create_request($conn, $a, $fromLoc, $reason, $rawItems, $route = 'DIRECT') {
        $route = $route === 'VIA_HO' ? 'VIA_HO' : 'DIRECT'; // requester decides; anything else = direct
        if (!$a || $a['kind'] !== 'BRANCH') throw new InvalidArgumentException('Only a branch can create a transfer request.');
        $from = sttr_guard_loc($fromLoc); $to = $a['loc'];
        if ($from === $to) throw new InvalidArgumentException('Choose a different location to request from.');
        $items = sttr_clean_items($rawItems); if (!$items) throw new InvalidArgumentException('Add at least one item.');
        $reason = sttr_note($reason, false, 'Reason');
        return sttr_tx($conn, function (&$disk) use ($conn, $a, $from, $to, $reason, $items, $route) {
            $no = sttr_next_no($conn);
            [, $id] = sttr_exec($conn, "INSERT INTO stock_transfers (transfer_no,route,from_loc,to_loc,status,reason,requested_by,requested_by_name) VALUES (?,?,?,?,?,?,?,?)",
                'ssssssis', [$no, $route, $from, $to, 'REQUESTED', $reason, $a['id'], $a['name']]);
            sttr_insert_items($conn, $id, $items, false);
            sttr_log($conn, $id, 'REQUEST', null, 'REQUESTED', $a, $reason);
            return ['id'=>(int)$id, 'transfer_no'=>$no];
        });
    }
}
/* 2) VIA H.O.: a branch sends to H.O. first (PENDING). Stock Control can also dispatch straight from H.O. to a branch. */
if (!function_exists('sttr_courier_labels')) {
    function sttr_courier_labels() { return ['PMMD'=>'PMMD Courier','LGT_DRIVER'=>'LGT Driver','OFFICE_STAFF'=>'Office Staff','STORE_STAFF'=>'Store Staff','OTHER'=>'Other']; }
    /* Returns [code, name]. Office Staff and Other need the delivering person's name. */
    function sttr_courier($code, $name) {
        $code = strtoupper(trim((string)$code));
        if (!isset(sttr_courier_labels()[$code])) throw new InvalidArgumentException('Choose how this will be delivered.');
        $name = trim((string)$name);
        if (!in_array($code, ['OFFICE_STAFF','OTHER'], true)) return [$code, null];
        if ($name === '') throw new InvalidArgumentException('Enter the name of the person delivering.');
        return [$code, mb_substr($name, 0, 150)];
    }
}
if (!function_exists('sttr_create_send')) {
    function sttr_create_send($conn, $a, $toLoc, $mode, $reason, $description, $packageCount, $rawItems, $files, $courier = null, $courierName = '', $route = 'VIA_HO') {
        if (!$a || !in_array($a['kind'], ['BRANCH','STOCK'], true)) throw new InvalidArgumentException('You cannot send a transfer.');
        $mode = strtoupper((string)$mode); if (!in_array($mode, ['WITH_ITEM','WITHOUT_ITEM'], true)) throw new InvalidArgumentException('Choose With item or Without item.');
        $viaHo = $a['kind'] === 'BRANCH' && strtoupper((string)$route) !== 'DIRECT'; // branch may send straight to another branch
        $to = sttr_guard_loc($toLoc, false); // destination is always a branch here
        if ($to === $a['loc']) throw new InvalidArgumentException('Choose a different destination.');
        $reason = sttr_note($reason, false, 'Reason'); [$items, $desc, $pkg] = sttr_mode_fields($mode, $rawItems, $description, $packageCount);
        $checked = sttr_attach_validate($files, false); [$cc, $cn] = $courier === null ? [null, null] : sttr_courier($courier, $courierName);
        return sttr_tx($conn, function (&$disk) use ($conn, $a, $viaHo, $to, $mode, $reason, $items, $desc, $pkg, $checked, $cc, $cn) {
            $no = sttr_next_no($conn); $status = $viaHo ? 'PENDING_VERIFY' : 'FOR_RECEIVING';
            [, $id] = sttr_exec($conn, "INSERT INTO stock_transfers (transfer_no,route,mode,from_loc,to_loc,status,reason,description,package_count,requested_by,requested_by_name,sent_by,sent_by_name,sent_at,courier,courier_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)",
                'ssssssssiisiss'.'s', [$no, $viaHo ? 'VIA_HO' : 'DIRECT', $mode, $a['loc'], $to, $status, $reason, $desc, $pkg, $a['id'], $a['name'], $a['id'], $a['name'], $cc, $cn]);
            sttr_insert_items($conn, $id, $items, true);
            sttr_save_attachments($conn, $id, $no, 'SEND', $checked, $disk);
            sttr_log($conn, $id, 'SEND', null, $status, $a, $reason);
            return ['id'=>(int)$id, 'transfer_no'=>$no];
        });
    }
}
if (!function_exists('sttr_mode_fields')) {
    /* With item: >=1 line. Without item: description (3-500) + package count >=1. */
    function sttr_mode_fields($mode, $rawItems, $description, $packageCount) {
        if ($mode === 'WITH_ITEM') { $items = sttr_clean_items($rawItems); if (!$items) throw new InvalidArgumentException('Add at least one item.'); return [$items, null, null]; }
        $desc = sttr_note($description, true, 'Description of what is being sent');
        $pkg = (int)$packageCount; if ($pkg < 1 || $pkg > 999) throw new InvalidArgumentException('Package count must be between 1 and 999.');
        return [[], $desc, $pkg];
    }
}
/* 3) Holder answers a request: Send (choose With/Without item) or Decline. */
if (!function_exists('sttr_send_request')) {
    function sttr_send_request($conn, $a, $id, $mode, $description, $packageCount, $sentQty, $note, $files, $courier = null, $courierName = '') {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('send', $t, $a)) throw new InvalidArgumentException('You cannot send this request.');
        $mode = strtoupper((string)$mode); if (!in_array($mode, ['WITH_ITEM','WITHOUT_ITEM'], true)) throw new InvalidArgumentException('Choose With item or Without item.');
        $note = sttr_note($note, false); $checked = sttr_attach_validate($files, false); $items = sttr_items($conn, $id); $sent = []; $sets = ['mode'=>$mode, 'sent_by'=>$a['id'], 'sent_by_name'=>$a['name'], 'sent_at'=>date('Y-m-d H:i:s')];
        if ($courier !== null) [$sets['courier'], $sets['courier_name']] = sttr_courier($courier, $courierName);
        if ($mode === 'WITH_ITEM') {
            $total = 0; $sent = [];
            foreach ($items as $it) { $q = (array)$sentQty; $v = $q[$it['id']] ?? ''; if (!is_numeric($v) || (float)$v < 0) throw new InvalidArgumentException('Enter a sent quantity (0 or more) for "'.$it['item_name'].'".'); $sent[$it['id']] = round((float)$v, 2); $total += $sent[$it['id']]; }
            if ($total <= 0) throw new InvalidArgumentException('Send at least one item. Use Decline if you cannot send.');
        } else {
            sttr_mode_fields('WITHOUT_ITEM', [], $description, $packageCount); $sets['description'] = sttr_note($description, true); $sets['package_count'] = (int)$packageCount;
        }
        return sttr_tx($conn, function (&$disk) use ($conn, $a, $t, $id, $mode, $sets, $sent, $note, $checked) {
            if (!sttr_transition($conn, $id, 'REQUESTED', $t['route'] === 'VIA_HO' ? 'PENDING_VERIFY' : 'FOR_RECEIVING', $a, 'SEND', $note, $sets)) throw new RuntimeException('This request was already updated by someone else. Refresh and check.');
            foreach ($sent as $iid => $q) sttr_exec($conn, "UPDATE stock_transfer_items SET qty_sent=? WHERE id=? AND transfer_id=?", 'dii', [$q, $iid, $id]);
            sttr_save_attachments($conn, $id, $t['transfer_no'], 'SEND', $checked, $disk); return true;
        });
    }
}
if (!function_exists('sttr_decline')) {
    function sttr_decline($conn, $a, $id, $note) {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('decline', $t, $a)) throw new InvalidArgumentException('You cannot decline this request.');
        $note = sttr_note($note, true, 'Reason for declining');
        return sttr_tx($conn, function (&$d) use ($conn, $a, $id, $note) { if (!sttr_transition($conn, $id, 'REQUESTED', 'DECLINED', $a, 'DECLINE', $note, ['decision_by'=>$a['id'],'decision_by_name'=>$a['name'],'decision_at'=>date('Y-m-d H:i:s'),'decision_notes'=>$note])) throw new RuntimeException('This request was already updated by someone else.'); return true; });
    }
}
if (!function_exists('sttr_cancel')) {
    function sttr_cancel($conn, $a, $id, $note) {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('cancel', $t, $a)) throw new InvalidArgumentException('You cannot cancel this transfer.');
        $note = sttr_note($note, false); $from = $t['status'];
        return sttr_tx($conn, function (&$d) use ($conn, $a, $id, $from, $note) { if (!sttr_transition($conn, $id, $from, 'CANCELLED', $a, 'CANCEL', $note)) throw new RuntimeException('This transfer was already updated by someone else.'); return true; });
    }
}
/* 4) Stock Control verifies a Via H.O. transfer and forwards it (optional count + attachments), or rejects it. */
if (!function_exists('sttr_verify_forward')) {
    function sttr_verify_forward($conn, $a, $id, $note, $countedQty, $files) {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('verify', $t, $a)) throw new InvalidArgumentException('You cannot verify this transfer.');
        $note = sttr_note($note, false); $checked = sttr_attach_validate($files, false); $items = sttr_items($conn, $id); $upd = [];
        foreach ($items as $it) { $v = ((array)$countedQty)[$it['id']] ?? ''; if ($v === '' || $v === null) continue; if (!is_numeric($v) || (float)$v < 0) throw new InvalidArgumentException('Counted quantity for "'.$it['item_name'].'" must be 0 or more.'); $upd[$it['id']] = round((float)$v, 2); }
        return sttr_tx($conn, function (&$disk) use ($conn, $a, $t, $id, $note, $checked, $upd) {
            if (!sttr_transition($conn, $id, 'PENDING_VERIFY', 'FOR_RECEIVING', $a, 'VERIFY_FORWARD', $note, ['verified_by'=>$a['id'],'verified_by_name'=>$a['name'],'verified_at'=>date('Y-m-d H:i:s'),'verify_notes'=>$note])) throw new RuntimeException('This transfer was already updated by someone else.');
            foreach ($upd as $iid => $q) sttr_exec($conn, "UPDATE stock_transfer_items SET qty_sent=? WHERE id=? AND transfer_id=?", 'dii', [$q, $iid, $id]);
            sttr_save_attachments($conn, $id, $t['transfer_no'], 'FORWARD', $checked, $disk); return true;
        });
    }
}
if (!function_exists('sttr_reject_verify')) {
    function sttr_reject_verify($conn, $a, $id, $note) {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('reject_verify', $t, $a)) throw new InvalidArgumentException('You cannot reject this transfer.');
        $note = sttr_note($note, true, 'Reason for rejecting');
        return sttr_tx($conn, function (&$d) use ($conn, $a, $id, $note) { if (!sttr_transition($conn, $id, 'PENDING_VERIFY', 'REJECTED', $a, 'REJECT', $note, ['verified_by'=>$a['id'],'verified_by_name'=>$a['name'],'verified_at'=>date('Y-m-d H:i:s'),'verify_notes'=>$note])) throw new RuntimeException('This transfer was already updated by someone else.'); return true; });
    }
}
/* 5) Destination receives: proof attachment required; a note is required when the count differs. */
if (!function_exists('sttr_receive')) {
    function sttr_receive($conn, $a, $id, $note, $receivedQty, $receivedPackages, $files, $receiverName = null, $receiverId = '') {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('receive', $t, $a)) throw new InvalidArgumentException('You cannot receive this transfer.');
        $rn = $rid = null; // null = caller predates the receiver fields (check.php); the page always sends them
        if ($receiverName !== null) {
            $rn = trim((string)$receiverName); $rid = trim((string)$receiverId);
            if ($rn === '') throw new InvalidArgumentException('Enter the receiver name.');
            if ($rid === '') throw new InvalidArgumentException('Enter the receiver ID number.');
            if (mb_strlen($rn) > 150 || mb_strlen($rid) > 150) throw new InvalidArgumentException('Receiver name and ID number must be 150 characters or less.');
        }
        $note = sttr_note($note, false); $checked = sttr_attach_validate($files, true); $diff = false; $rec = []; $pkgRec = null;
        if ($t['mode'] === 'WITH_ITEM') {
            foreach (sttr_items($conn, $id) as $it) { $v = ((array)$receivedQty)[$it['id']] ?? ''; if (!is_numeric($v) || (float)$v < 0) throw new InvalidArgumentException('Enter the received quantity for "'.$it['item_name'].'".'); $rec[$it['id']] = round((float)$v, 2); if (abs($rec[$it['id']] - (float)$it['qty_sent']) > 0.001) $diff = true; }
        } else {
            if (!is_numeric($receivedPackages) || (int)$receivedPackages < 0) throw new InvalidArgumentException('Enter the number of packages received.'); $pkgRec = (int)$receivedPackages; if ($pkgRec !== (int)$t['package_count']) $diff = true;
        }
        if ($diff && mb_strlen($note) < 3) throw new InvalidArgumentException('The received count is different from what was sent. Add a note explaining the difference.');
        return sttr_tx($conn, function (&$disk) use ($conn, $a, $t, $id, $note, $checked, $rec, $pkgRec, $rn, $rid) {
            $sets = ['received_by'=>$a['id'],'received_by_name'=>$a['name'],'received_at'=>date('Y-m-d H:i:s'),'receive_notes'=>$note]; if ($rn !== null) { $sets['receiver_name'] = $rn; $sets['receiver_id_number'] = $rid; } if ($pkgRec !== null) $sets['received_package_count'] = $pkgRec;
            if (!sttr_transition($conn, $id, 'FOR_RECEIVING', 'RECEIVED', $a, 'RECEIVE', $note, $sets)) throw new RuntimeException('This transfer was already updated by someone else.');
            foreach ($rec as $iid => $q) sttr_exec($conn, "UPDATE stock_transfer_items SET qty_received=? WHERE id=? AND transfer_id=?", 'dii', [$q, $iid, $id]);
            sttr_save_attachments($conn, $id, $t['transfer_no'], 'RECEIVE', $checked, $disk); return true;
        });
    }
}
/* 6) Stock Control decision on a received transfer: APPROVE (= POSTED), REJECT (note), PENDING (hold, note). */
if (!function_exists('sttr_decide')) {
    function sttr_decide($conn, $a, $id, $decision, $note) {
        $t = sttr_get($conn, $id); if (!$t || !sttr_can('decide', $t, $a)) throw new InvalidArgumentException('You cannot decide on this transfer.');
        $decision = strtoupper((string)$decision); if (!in_array($decision, ['APPROVE','REJECT','PENDING'], true)) throw new InvalidArgumentException('Choose Approve, Reject or Pending.');
        $note = sttr_note($note, $decision !== 'APPROVE', $decision === 'REJECT' ? 'Reason for rejecting' : 'Note');
        $to = ['APPROVE'=>'POSTED','REJECT'=>'REJECTED','PENDING'=>'RECEIVED'][$decision];
        $sets = ['decision_by'=>$a['id'],'decision_by_name'=>$a['name'],'decision_at'=>date('Y-m-d H:i:s'),'decision_notes'=>$note];
        if ($decision === 'PENDING') $sets['on_hold'] = 1;
        return sttr_tx($conn, function (&$d) use ($conn, $a, $id, $to, $decision, $note, $sets) { if (!sttr_transition($conn, $id, 'RECEIVED', $to, $a, $decision, $note, $sets)) throw new RuntimeException('This transfer was already updated by someone else.'); return true; });
    }
}
