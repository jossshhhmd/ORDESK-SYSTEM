<?php
/* V2.1096 Telecom Expenses Management (John 2026-12-28). The MIS TC files, one branch per file; the Manpower Dept Manager
   approves and the printed Schedule of Expenses carries their e-signature.
   sidebar.php includes this file on every page, so it requires nothing at the top. The page loads accounting_payments.php
   (ap_rows, ap_exec, ap_store_files, ap_unlink), ceo_approvals.php (ca_companies) and audit_branch_catalog.php.
   Errors: InvalidArgumentException = safe message for the user; RuntimeException = generic. */

const TEM_MIS_DEPTS = ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'];
const TEM_SIG_DIR = 'private_storage/telecom_expenses/signature';
const TEM_PER_PAGE = 20;
const TEM_MAX_LINES = 20;

function tem_statuses() { return ['DRAFT' => 'Draft', 'WAITING' => 'Waiting', 'RETURNED' => 'Returned', 'APPROVED' => 'Approved']; }

function tem_actor() {
    $raw = ordesk_raw_role();
    $dept = ordesk_current_department();
    $mis = in_array($dept, TEM_MIS_DEPTS, true);
    // Never ordesk_current_role() or ordesk_can_manage_mis_personnel() here: both would let the TC approve.
    $a = [
        'user_id' => (int)($_SESSION['user_id'] ?? 0),
        'name' => (string)($_SESSION['full_name'] ?? ''),
        'email' => (string)($_SESSION['email'] ?? ''),
        'department' => $dept,
        'is_admin' => ordesk_is_admin(),
        'is_admin_mode' => function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active(),
        'can_file' => $raw === 'TC' && $mis,
        // John: System Admin (own session or acting as a user) is always permitted, as in CEO/LGT approvals.
        'can_approve' => ordesk_is_admin() || ($raw === 'MANAGER' && $mis) || ordesk_parent_manager_covers(['MIS']),
    ];
    $a['can_view'] = $a['can_file'] || $a['can_approve'] || $a['is_admin'];
    return $a;
}

function tem_ready($conn) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'tem\\_%'");
    return $r && mysqli_num_rows($r) >= 4;
}

/** Sidebar link with its badge: manager = waiting files, TC = returned files. */
function tem_sidebar_link($conn) {
    if (!$conn || !function_exists('ordesk_raw_role') || !function_exists('sb_icon')) return '';
    $a = tem_actor();
    if (!$a['can_view']) return '';
    $badge = '';
    $status = $a['can_approve'] ? 'WAITING' : ($a['can_file'] ? 'RETURNED' : '');
    if ($status !== '' && tem_ready($conn)) {
        $r = mysqli_query($conn, "SELECT COUNT(*) c FROM tem_files WHERE status='$status'");
        $n = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
        if ($n > 0) $badge = '<span class="nav-badge">' . $n . '</span>';
    }
    $active = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'telecom_expenses.php' ? 'active' : '';
    return '<a href="telecom_expenses.php" class="' . $active . '"><span class="nav-left">' . sb_icon('card') . '<span class="nav-text">Telecom Expenses</span></span>' . $badge . '</a>';
}

/* ---------- reads ---------- */

function tem_can_view($file, array $a) {
    if (!$file || !$a['can_view']) return false;
    return $file['status'] !== 'DRAFT' || $a['can_file'] || $a['is_admin'];
}

function tem_get($conn, $id) {
    $file = ap_rows($conn, 'SELECT * FROM tem_files WHERE id=?', 'i', (int)$id)[0] ?? null;
    if ($file) $file['lines'] = ap_rows($conn, 'SELECT * FROM tem_lines WHERE file_id=? ORDER BY id', 'i', (int)$id);
    return $file;
}

function tem_branches($conn) {
    $codes = array_map('strval', array_keys(abc_load_branch_catalog($conn)));
    sort($codes);
    return $codes;
}

/** "MONTEPULCIANO TRADING CORPORATION" -> "MONTEPULCIANO", the way the paper form writes it. */
function tem_company_short($name) {
    return rtrim((string)preg_replace('/,?\s+(TRADING|VENTURES|WAREHOUSE|HOLDINGS|INC)\b.*$/i', '', trim((string)$name)), ', ');
}

/** branch => company, to prefill the form: the last file of the branch wins, else the company Charges uses most. */
function tem_company_map($conn) {
    $key = function ($n) { return preg_replace('/[^A-Z0-9]/', '', strtoupper(tem_company_short($n))); };
    $known = [];
    foreach (ca_companies() as $c) $known[$key($c)] = $c;
    $map = [];
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'audit_charge_monitoring'");
    if ($r && mysqli_num_rows($r)) {
        foreach (ap_rows($conn, "SELECT branch_section b, company c, COUNT(*) n FROM audit_charge_monitoring WHERE COALESCE(company,'')<>'' GROUP BY branch_section, company ORDER BY n") as $row) {
            if (isset($known[$key($row['c'])])) $map[strtoupper(trim($row['b']))] = $known[$key($row['c'])];
        }
    }
    foreach (ap_rows($conn, 'SELECT branch, company FROM tem_files ORDER BY id') as $row) $map[$row['branch']] = $row['company'];
    return $map;
}

function tem_ref_key($ref) {
    $k = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)$ref));
    return $k === '' ? null : substr($k, 0, 60);
}

/** The line that already holds this reference number or receipt photo, else null. $col is ref_key or receipt_key. */
function tem_owner($conn, $col, $value, $exceptLine = 0) {
    if ($value === null || $value === '') return null;
    $col = $col === 'receipt_key' ? 'receipt_key' : 'ref_key';
    return ap_rows($conn, "SELECT l.id line_id, f.id file_id, f.control_no, f.branch, l.loaded_at FROM tem_lines l JOIN tem_files f ON f.id=l.file_id WHERE l.$col=? AND l.id<>?", 'si', $value, (int)$exceptLine)[0] ?? null;
}

function tem_owner_text(array $o) {
    return $o['control_no'] . ' (' . $o['branch'] . ($o['loaded_at'] ? ', ' . date('M j, Y', strtotime($o['loaded_at'])) : '') . ')';
}

function tem_list($conn, array $a, $status, $q, $page) {
    $where = ['1=1']; $types = ''; $args = [];
    if (!$a['can_file'] && !$a['is_admin']) $where[] = "f.status<>'DRAFT'";
    if (isset(tem_statuses()[$status])) { $where[] = 'f.status=?'; $types .= 's'; $args[] = $status; }
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(f.branch LIKE ? OR f.control_no LIKE ? OR EXISTS (SELECT 1 FROM tem_lines x WHERE x.file_id=f.id AND x.ref_no LIKE ?))';
        $types .= 'sss'; array_push($args, $like, $like, $like);
    }
    $sql = implode(' AND ', $where);
    $total = (int)ap_rows($conn, "SELECT COUNT(*) c FROM tem_files f WHERE $sql", $types, ...$args)[0]['c'];
    $pages = max(1, (int)ceil($total / TEM_PER_PAGE));
    $page = min(max(1, (int)$page), $pages);
    $rows = ap_rows($conn, "SELECT f.*, (SELECT MIN(cover_from) FROM tem_lines WHERE file_id=f.id) cf, (SELECT MAX(cover_to) FROM tem_lines WHERE file_id=f.id) ct FROM tem_files f WHERE $sql ORDER BY f.id DESC LIMIT " . TEM_PER_PAGE . ' OFFSET ' . (($page - 1) * TEM_PER_PAGE), $types, ...$args);
    return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
}

/** Latest load per branch and router that ends within 3 days (or ended in the last 7). */
function tem_ending($conn) {
    return ap_rows($conn, "SELECT f.branch, l.mobile_no, MAX(l.cover_to) ends, MAX(l.id) line_id FROM tem_lines l JOIN tem_files f ON f.id=l.file_id
        WHERE f.status IN ('WAITING','APPROVED') GROUP BY f.branch, l.mobile_no
        HAVING ends BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND DATE_ADD(CURDATE(), INTERVAL 3 DAY) ORDER BY ends, f.branch");
}

function tem_kpis($conn) {
    $r = ap_rows($conn, "SELECT COALESCE(SUM(status='WAITING'),0) waiting, COALESCE(SUM(IF(status='APPROVED' AND decided_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01'), total, 0)),0) approved FROM tem_files")[0];
    return ['waiting' => (int)$r['waiting'], 'approved' => (float)$r['approved']];
}

/** Automatic checks shown to the approver: [ok, text] per line. */
function tem_checks($conn, array $file, array $line) {
    $out = [
        $line['ref_key'] ? [true, 'Reference no. never used before'] : [false, 'Reference no. is used on another record'],
        $line['receipt_key'] ? [true, 'Receipt photo never uploaded before'] : [false, 'Receipt photo is used on another record'],
    ];
    $usual = ap_rows($conn, "SELECT l.amount, COUNT(*) n FROM tem_lines l JOIN tem_files f ON f.id=l.file_id WHERE f.branch=? AND f.status='APPROVED' AND f.id<>? GROUP BY l.amount ORDER BY n DESC, MAX(l.id) DESC LIMIT 1", 'si', $file['branch'], (int)$file['id'])[0] ?? null;
    if (!$usual) $out[] = [true, 'First approved load for ' . $file['branch']];
    elseif (abs((float)$usual['amount'] - (float)$line['amount']) < 0.005) $out[] = [true, 'Amount is the usual PHP ' . number_format((float)$usual['amount'], 2) . ' for ' . $file['branch']];
    else $out[] = [false, 'Amount differs from the usual PHP ' . number_format((float)$usual['amount'], 2) . ' for ' . $file['branch']];
    $old = ap_rows($conn, "SELECT MAX(l.cover_to) ends FROM tem_lines l JOIN tem_files f ON f.id=l.file_id WHERE f.branch=? AND l.mobile_no=? AND f.status IN ('WAITING','APPROVED') AND l.id<>? AND l.cover_from<?", 'ssis', $file['branch'], $line['mobile_no'], (int)$line['id'], (string)$line['cover_from'])[0]['ends'] ?? null;
    $left = $old ? (int)round((strtotime($old) - strtotime((string)$line['cover_from'])) / 86400) : 0;
    $out[] = $left > 0 ? [false, 'Old load still had ' . $left . ' day' . ($left === 1 ? '' : 's') . ' left when reloaded'] : [true, 'No overlap with the previous load'];
    return $out;
}

/* ---------- writes ---------- */

function tem_tx($conn, callable $fn, array $newFiles = []) {
    mysqli_begin_transaction($conn);
    try {
        $out = $fn();
        mysqli_commit($conn);
        return $out;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        ap_unlink($newFiles);
        if ($e instanceof InvalidArgumentException) throw $e;
        error_log('Telecom expenses: ' . $e->getMessage());
        throw new RuntimeException('The record could not be saved. Please try again.');
    }
}

function tem_log($conn, $id, $no, array $a, $action, $details = '') {
    $by = ''; // acting-as: the trail keeps the acting user and names the real System Admin
    if (!empty($a['is_admin_mode'])) {
        $s = ordesk_admin_actor_snapshot();
        $by = ' (by System Admin ' . ($s['email'] ?? $s['user_id'] ?? '') . ')';
    }
    ap_exec($conn, 'INSERT INTO tem_logs (file_id,control_no,action,details,user_id,user_name) VALUES (?,?,?,?,?,?)', 'isssis', (int)$id, $no, $action, trim(mb_substr((string)$details, 0, 600 - mb_strlen($by)) . $by), $a['user_id'], $a['name']);
}

/** Row lock so two clicks or two users cannot move the same file twice. Call inside tem_tx. */
function tem_lock($conn, $id, array $allowed) {
    $f = ap_rows($conn, 'SELECT * FROM tem_files WHERE id=? FOR UPDATE', 'i', (int)$id)[0] ?? null;
    if (!$f) throw new InvalidArgumentException('Record not found.');
    if (!in_array($f['status'], $allowed, true)) throw new InvalidArgumentException('This record is already ' . strtolower(tem_statuses()[$f['status']] ?? $f['status']) . '. Reload the page.');
    return $f;
}

function tem_clean_line(array $in, $n) {
    $text = function ($k, $max) use ($in) { return mb_substr(trim((string)($in[$k] ?? '')), 0, $max); };
    $date = function ($k, $format, $out, $label) use ($in, $n) {
        $s = trim((string)($in[$k] ?? ''));
        if ($s === '') return null;
        $d = DateTime::createFromFormat('!' . $format, $s);
        if (!$d || $d->format($format) !== $s) throw new InvalidArgumentException("Load $n: $label is not a valid date.");
        return $d->format($out);
    };
    $amount = str_replace(',', '', trim((string)($in['amount'] ?? '')));
    if ($amount !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount)) throw new InvalidArgumentException("Load $n: enter the amount as a number, up to 2 decimals.");
    return [
        'load_type' => $text('load_type', 100),
        'mobile_no' => $text('mobile_no', 30),
        'loaded_at' => $date('loaded_at', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'load date and time'),
        'cover_from' => $date('cover_from', 'Y-m-d', 'Y-m-d', 'covers from'),
        'cover_to' => $date('cover_to', 'Y-m-d', 'Y-m-d', 'covers to'),
        'amount' => $amount === '' ? null : $amount,
        'paid_via' => $text('paid_via', 30),
        'ref_no' => $text('ref_no', 60),
    ];
}

/** What still blocks a submit, as one message per problem. */
function tem_problems($conn, array $file) {
    $out = [];
    if (!$file['lines']) $out[] = 'Add at least one load.';
    foreach ($file['lines'] as $i => $l) {
        $n = $i + 1;
        $missing = [];
        foreach (['load_type' => 'load type', 'mobile_no' => 'router / mobile no.', 'loaded_at' => 'load date and time', 'cover_from' => 'covers from', 'cover_to' => 'covers to', 'paid_via' => 'paid via', 'ref_no' => 'reference no.', 'receipt_path' => 'receipt photo'] as $k => $label) {
            if ((string)$l[$k] === '') $missing[] = $label;
        }
        if ((float)$l['amount'] <= 0) $missing[] = 'amount';
        if ($missing) $out[] = "Load $n: fill in " . implode(', ', $missing) . '.';
        if ($l['cover_from'] && $l['cover_to'] && $l['cover_to'] < $l['cover_from']) $out[] = "Load $n: covers to is earlier than covers from.";
        if ($l['ref_no'] !== '' && !$l['ref_key']) {
            $o = tem_owner($conn, 'ref_key', tem_ref_key($l['ref_no']), $l['id']);
            $out[] = "Load $n: reference no. " . $l['ref_no'] . ' is already on ' . ($o ? tem_owner_text($o) : 'another load') . '.';
        }
        if ($l['receipt_path'] && !$l['receipt_key']) {
            $o = tem_owner($conn, 'receipt_key', $l['receipt_hash'], $l['id']);
            $out[] = "Load $n: this receipt photo is already on " . ($o ? tem_owner_text($o) : 'another load') . '.';
        }
    }
    return $out;
}

/** Saves a draft (new or edit). $in: branch, company, lines[i][...]; $uploads = $_FILES['receipt'] keyed by the same i. Returns the id. */
function tem_save($conn, array $a, $id, array $in, $uploads) {
    if (!$a['can_file']) throw new InvalidArgumentException('Only the MIS TC can file telecom expenses.');
    $branch = strtoupper(trim((string)($in['branch'] ?? '')));
    if (!in_array($branch, tem_branches($conn), true)) throw new InvalidArgumentException('Pick a branch from the list.');
    $company = (string)($in['company'] ?? '');
    if (!in_array($company, ca_companies(), true)) throw new InvalidArgumentException('Pick the company.');
    $posted = is_array($in['lines'] ?? null) ? $in['lines'] : [];
    if (count($posted) > TEM_MAX_LINES) throw new InvalidArgumentException('One file can hold at most ' . TEM_MAX_LINES . ' loads.');

    $lines = []; $newFiles = []; $n = 0;
    try {
        foreach ($posted as $i => $row) {
            $n++;
            if (!is_array($row)) continue;
            $line = tem_clean_line($row, $n) + ['id' => (int)($row['id'] ?? 0), 'file' => null];
            if (isset($uploads['name'][$i]) && $uploads['name'][$i] !== '') {
                $one = [];
                foreach (['name', 'tmp_name', 'size', 'error'] as $k) $one[$k] = [$uploads[$k][$i]];
                $line['file'] = ap_store_files($one, false, 'SUPPORTING', 1, 'telecom_expenses', ['jpg', 'jpeg', 'png'])[0] ?? null;
                if ($line['file']) $newFiles[] = $line['file']['path'];
            }
            $lines[] = $line;
        }
    } catch (Throwable $e) {
        ap_unlink($newFiles);
        throw $e;
    }

    $drop = [];
    $id = tem_tx($conn, function () use ($conn, $a, $id, $branch, $company, $lines, &$drop) {
        if ($id) {
            $file = tem_lock($conn, $id, ['DRAFT', 'RETURNED']);
            $no = $file['control_no'];
        } else {
            $year = (int)date('Y');
            ap_exec($conn, 'INSERT INTO tem_seq (year,last_no) VALUES (?,1) ON DUPLICATE KEY UPDATE last_no=last_no+1', 'i', $year);
            $no = sprintf('TEM-%d-%04d', $year, (int)ap_rows($conn, 'SELECT last_no FROM tem_seq WHERE year=?', 'i', $year)[0]['last_no']);
            ap_exec($conn, 'INSERT INTO tem_files (control_no,branch,company,prepared_by,prepared_name) VALUES (?,?,?,?,?)', 'sssis', $no, $branch, $company, $a['user_id'], $a['name']);
            $id = (int)mysqli_insert_id($conn);
        }
        $old = array_column(ap_rows($conn, 'SELECT * FROM tem_lines WHERE file_id=?', 'i', (int)$id), null, 'id');
        // Release this file's numbers first so edits and swaps re-claim them cleanly.
        ap_exec($conn, 'UPDATE tem_lines SET ref_key=NULL, receipt_key=NULL WHERE file_id=?', 'i', (int)$id);
        $kept = []; $total = 0.0;
        foreach ($lines as $l) {
            $lineId = isset($old[$l['id']]) ? (int)$l['id'] : 0;
            $vals = [$l['load_type'], $l['mobile_no'], $l['loaded_at'], $l['cover_from'], $l['cover_to'], $l['amount'], $l['paid_via'], $l['ref_no']];
            if ($lineId) ap_exec($conn, 'UPDATE tem_lines SET load_type=?,mobile_no=?,loaded_at=?,cover_from=?,cover_to=?,amount=?,paid_via=?,ref_no=? WHERE id=?', 'ssssssssi', ...array_merge($vals, [$lineId]));
            else { ap_exec($conn, 'INSERT INTO tem_lines (load_type,mobile_no,loaded_at,cover_from,cover_to,amount,paid_via,ref_no,file_id) VALUES (?,?,?,?,?,?,?,?,?)', 'ssssssssi', ...array_merge($vals, [(int)$id])); $lineId = (int)mysqli_insert_id($conn); }
            $hash = $lineId && isset($old[$lineId]) ? $old[$lineId]['receipt_hash'] : null;
            if ($l['file']) {
                if (!empty($old[$lineId]['receipt_path'])) $drop[] = $old[$lineId]['receipt_path'];
                $hash = hash_file('sha256', __DIR__ . '/../' . $l['file']['path']);
                ap_exec($conn, 'UPDATE tem_lines SET receipt_path=?,receipt_name=?,receipt_mime=?,receipt_hash=? WHERE id=?', 'ssssi', $l['file']['path'], $l['file']['original_name'], $l['file']['mime'], $hash, $lineId);
            }
            // A taken number stays NULL (the draft keeps the typed value and submit is blocked).
            foreach (['ref_key' => tem_ref_key($l['ref_no']), 'receipt_key' => $hash] as $col => $value) {
                if ($value !== null && !tem_owner($conn, $col, $value, $lineId)) ap_exec($conn, "UPDATE tem_lines SET $col=? WHERE id=?", 'si', $value, $lineId);
            }
            $kept[$lineId] = true;
            $total += (float)$l['amount'];
        }
        foreach ($old as $lineId => $row) {
            if (isset($kept[$lineId])) continue;
            ap_exec($conn, 'DELETE FROM tem_lines WHERE id=?', 'i', (int)$lineId);
            if ($row['receipt_path']) $drop[] = $row['receipt_path'];
        }
        ap_exec($conn, 'UPDATE tem_files SET branch=?,company=?,total=?,prepared_by=?,prepared_name=? WHERE id=?', 'sssisi', $branch, $company, number_format($total, 2, '.', ''), $a['user_id'], $a['name'], (int)$id);
        tem_log($conn, $id, $no, $a, 'SAVE', $branch . ', ' . count($lines) . ' load(s), PHP ' . number_format($total, 2));
        return (int)$id;
    }, $newFiles);
    ap_unlink($drop);
    return $id;
}

function tem_submit($conn, array $a, $id) {
    if (!$a['can_file']) throw new InvalidArgumentException('Only the MIS TC can submit.');
    return tem_tx($conn, function () use ($conn, $a, $id) {
        $file = tem_lock($conn, $id, ['DRAFT', 'RETURNED']);
        $file['lines'] = ap_rows($conn, 'SELECT * FROM tem_lines WHERE file_id=? ORDER BY id', 'i', (int)$id);
        $problems = tem_problems($conn, $file);
        if ($problems) throw new InvalidArgumentException('Saved as draft, not sent. ' . implode(' ', $problems));
        ap_exec($conn, "UPDATE tem_files SET status='WAITING', submitted_at=NOW(), remark=NULL WHERE id=?", 'i', (int)$id);
        tem_log($conn, $id, $file['control_no'], $a, 'SUBMIT');
        return true;
    });
}

/** The approver's signature: <email slug>-<random>.png, so the URL cannot be guessed if a server ignores .htaccess. '' = none. */
function tem_signature_file($email) {
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower((string)$email)), '_');
    $found = $slug === '' ? [] : glob(__DIR__ . '/../' . TEM_SIG_DIR . '/' . $slug . '-*.png');
    return $found ? TEM_SIG_DIR . '/' . basename($found[0]) : '';
}

/** $action: APPROVE | RETURN. Returns the new status. */
function tem_decide($conn, array $a, $id, $action, $remark = '') {
    if (!$a['can_approve']) throw new InvalidArgumentException('Only the Manpower Dept Manager can approve or return.');
    $remark = mb_substr(trim((string)$remark), 0, 500);
    if (!in_array($action, ['APPROVE', 'RETURN'], true)) throw new InvalidArgumentException('Unknown action.');
    if ($action === 'RETURN' && $remark === '') throw new InvalidArgumentException('Write a remark so the preparer knows what to fix.');
    return tem_tx($conn, function () use ($conn, $a, $id, $action, $remark) {
        $file = tem_lock($conn, $id, ['WAITING']);
        if ((int)$file['prepared_by'] === $a['user_id']) throw new InvalidArgumentException('You cannot approve your own record.');
        $status = $action === 'APPROVE' ? 'APPROVED' : 'RETURNED';
        $title = $a['department'] === 'MANPOWER PLANNING' ? 'MANPOWER DEPT MANAGER' : $a['department'] . ' MANAGER';
        if ($a['is_admin']) $title = 'SYSTEM ADMIN';
        $signature = null;
        $source = tem_signature_file($a['email']);
        if ($status === 'APPROVED' && $source !== '') {
            // Keep the signature used on this file, even if the manager's file changes later.
            $signature = TEM_SIG_DIR . '/used/' . bin2hex(random_bytes(18)) . '.png';
            $dir = __DIR__ . '/../' . TEM_SIG_DIR . '/used';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            if (!copy(__DIR__ . '/../' . $source, __DIR__ . '/../' . $signature)) throw new RuntimeException('Signature copy failed.');
        }
        ap_exec($conn, 'UPDATE tem_files SET status=?,decided_by=?,decided_name=?,decided_title=?,decided_at=NOW(),remark=?,signature_path=? WHERE id=?', 'sissssi', $status, $a['user_id'], $a['name'], $title, $remark, $signature, (int)$id);
        tem_log($conn, $id, $file['control_no'], $a, $action, $remark);
        return $status;
    });
}

/** System Admin permanent delete: records, loads and their files; the log row stays. Returns the count. */
function tem_delete($conn, array $a, array $ids) {
    if (!$a['is_admin']) throw new InvalidArgumentException('Only System Admin can delete.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) throw new InvalidArgumentException('Tick the records to delete.');
    $drop = [];
    $count = tem_tx($conn, function () use ($conn, $a, $ids, &$drop) {
        $done = 0;
        foreach ($ids as $id) {
            $file = tem_get($conn, $id);
            if (!$file) continue;
            foreach ($file['lines'] as $l) if ($l['receipt_path']) $drop[] = $l['receipt_path'];
            if ($file['signature_path']) $drop[] = $file['signature_path'];
            ap_exec($conn, 'DELETE FROM tem_lines WHERE file_id=?', 'i', $id);
            ap_exec($conn, 'DELETE FROM tem_files WHERE id=?', 'i', $id);
            tem_log($conn, $id, $file['control_no'], $a, 'DELETE', $file['branch'] . ', PHP ' . $file['total']);
            $done++;
        }
        return $done;
    });
    ap_unlink($drop);
    return $count;
}
