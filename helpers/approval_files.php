<?php
/* V2.1104 Multiple attachments for LOG ($kind 'loa') and LGT ($kind 'ca') approvals (John 2026-12-29).
   The first file stays mirrored in the request's file_* columns, so older readers keep working. A request with no child
   rows (filed before this, or table not imported yet) is read from those columns as file id 0.
   No permission checks here: callers gate by request. */
require_once __DIR__ . '/accounting_payments.php';

const APF_MAX = 5;
const APF_MAX_TOTAL = 25 * 1048576;
const APF_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'pptx'];
const APF_ACCEPT = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.pptx';

function apf_kind($kind) {
    return $kind === 'ca'
        ? ['files' => 'ceo_approval_files', 'main' => 'ceo_approvals', 'folder' => 'ceo_approvals', 'url' => 'ceo_approval_file.php']
        : ['files' => 'log_approval_files', 'main' => 'log_approvals', 'folder' => 'log_approvals', 'url' => 'log_approval_file.php'];
}

function apf_ready($conn, $kind) {
    static $has = [];
    if (isset($has[$kind])) return $has[$kind];
    $r = mysqli_query($conn, "SHOW TABLES LIKE '" . apf_kind($kind)['files'] . "'");
    return $has[$kind] = ($r && mysqli_num_rows($r) > 0);
}

/** Without the child table only one file can be kept, so only one is accepted. */
function apf_max($conn, $kind) { return apf_ready($conn, $kind) ? APF_MAX : 1; }

function apf_list($conn, $kind, array $row) {
    if (apf_ready($conn, $kind)) {
        $rows = ap_rows($conn, 'SELECT id, stored_path AS path, original_name AS name, mime, size FROM ' . apf_kind($kind)['files'] . ' WHERE approval_id=? ORDER BY sort_no, id', 'i', (int)$row['id']);
        if ($rows) return $rows;
    }
    if (trim((string)($row['file_path'] ?? '')) === '') return [];
    return [['id' => 0, 'path' => $row['file_path'], 'name' => (string)$row['file_name'], 'mime' => (string)$row['file_mime'], 'size' => (int)$row['file_size']]];
}

/** The files of $files whose id was posted in remove[]; ids of other requests match nothing. */
function apf_removed(array $files, $remove) {
    $ids = array_map('intval', array_filter((array)$remove, 'is_scalar'));
    return array_values(array_filter($files, fn($f) => in_array((int)$f['id'], $ids, true)));
}

function apf_kept_count($conn, $kind, $row, $remove) {
    if (!$row) return 0;
    $files = apf_list($conn, $kind, $row);
    return count($files) - count(apf_removed($files, $remove));
}

function apf_has_upload($upload) {
    if (!is_array($upload)) return false;
    foreach ((array)($upload['error'] ?? UPLOAD_ERR_NO_FILE) as $e) if ((int)$e !== UPLOAD_ERR_NO_FILE) return true;
    return false;
}

/** Stores the posted files (10 MB each, checked by upload.php). Nothing stays on disk when the set is refused. */
function apf_store($conn, $kind, $upload) {
    $saved = ap_store_files($upload, false, 'SUPPORTING', apf_max($conn, $kind), apf_kind($kind)['folder'], APF_EXT);
    if (array_sum(array_column($saved, 'size')) > APF_MAX_TOTAL) {
        ap_unlink(array_column($saved, 'path'));
        throw new InvalidArgumentException('The files are larger than 25 MB in total.');
    }
    return $saved;
}

function apf_insert($conn, $kind, $id, array $f, $sort) {
    ap_exec($conn, 'INSERT INTO ' . apf_kind($kind)['files'] . ' (approval_id,stored_path,original_name,mime,size,sort_no) VALUES (?,?,?,?,?,?)',
        'isssii', (int)$id, $f['path'], $f['name'], $f['mime'], (int)$f['size'], (int)$sort);
}

function apf_from_saved(array $s) { return ['path' => $s['path'], 'name' => $s['original_name'], 'mime' => $s['mime'], 'size' => $s['size']]; }

/** New request (its file_* columns already hold the first file). Call inside the transaction. */
function apf_add_new($conn, $kind, $id, array $saved) {
    if (!apf_ready($conn, $kind)) return;
    foreach (array_values($saved) as $i => $s) apf_insert($conn, $kind, $id, apf_from_saved($s), $i + 1);
}

/** Resubmit: drops the posted remove[] ids and appends $saved. Call inside the transaction.
    Returns the dropped paths: unlink them only after the commit. */
function apf_change($conn, $kind, $id, array $saved, $remove) {
    $k = apf_kind($kind);
    $row = ap_rows($conn, 'SELECT id, file_path, file_name, file_mime, file_size FROM ' . $k['main'] . ' WHERE id=? FOR UPDATE', 'i', (int)$id)[0] ?? null;
    if (!$row) throw new InvalidArgumentException('Request not found.');
    $files = apf_list($conn, $kind, $row);
    $out = apf_removed($files, $remove);
    if (!$saved && !$out) return [];
    $new = array_map('apf_from_saved', array_values($saved));
    $many = apf_ready($conn, $kind);
    $keep = array_values(array_filter($files, fn($f) => !in_array((int)$f['id'], array_map(fn($o) => (int)$o['id'], $out), true)));
    if (!$many && $new) { $out = $files; $keep = []; } // one column: a new file replaces the old one
    $all = array_merge($keep, $new);
    if (!$all) throw new InvalidArgumentException('Attach the supporting file.');
    if (count($all) > apf_max($conn, $kind)) throw new InvalidArgumentException('Attach at most ' . apf_max($conn, $kind) . ' files.');
    if (array_sum(array_column($all, 'size')) > APF_MAX_TOTAL) throw new InvalidArgumentException('The files are larger than 25 MB in total.');
    if ($many) {
        foreach ($out as $f) if ((int)$f['id'] > 0) ap_exec($conn, 'DELETE FROM ' . $k['files'] . ' WHERE id=? AND approval_id=?', 'ii', (int)$f['id'], (int)$id);
        $sort = (int)(ap_rows($conn, 'SELECT COALESCE(MAX(sort_no),0) n FROM ' . $k['files'] . ' WHERE approval_id=?', 'i', (int)$id)[0]['n'] ?? 0);
        foreach ($keep as $f) if ((int)$f['id'] === 0) apf_insert($conn, $kind, $id, $f, ++$sort); // the pre-V2.1104 file moves into the table first
        foreach ($new as $f) apf_insert($conn, $kind, $id, $f, ++$sort);
    }
    ap_exec($conn, 'UPDATE ' . $k['main'] . ' SET file_path=?, file_name=?, file_mime=?, file_size=? WHERE id=?', 'sssii', $all[0]['path'], $all[0]['name'], $all[0]['mime'], (int)$all[0]['size'], (int)$id);
    return array_column($out, 'path');
}

/** Permanent delete: child rows go, their paths come back for unlinking. Call inside the delete transaction. */
function apf_delete_all($conn, $kind, array $ids) {
    if (!apf_ready($conn, $kind) || !$ids) return [];
    $t = apf_kind($kind)['files'];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $paths = array_column(ap_rows($conn, "SELECT stored_path FROM $t WHERE approval_id IN ($in)", $types, ...$ids), 'stored_path');
    ap_exec($conn, "DELETE FROM $t WHERE approval_id IN ($in)", $types, ...$ids);
    return $paths;
}

/** Sends one attachment and exits. $row must already be permission-checked; ?f must belong to it (no ?f = first file). */
function apf_deliver($conn, $kind, array $row) {
    $k = apf_kind($kind);
    $pick = null;
    foreach (apf_list($conn, $kind, $row) as $f) {
        if (!isset($_GET['f']) || (string)$f['id'] === (string)$_GET['f']) { $pick = $f; break; }
    }
    if (!$pick) ordesk_not_found('File not found.');
    $root = dirname(__DIR__);
    $storage = realpath($root . '/private_storage/' . $k['folder']);
    $relative = str_replace(['\\', "\0"], ['/', ''], (string)$pick['path']);
    $absolute = realpath($root . '/' . ltrim($relative, '/'));
    if (strpos($relative, 'private_storage/' . $k['folder'] . '/') !== 0 || $storage === false || $absolute === false || strpos($absolute, $storage . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
        ordesk_not_found('File not found.');
    }
    $name = str_replace(['"', "\r", "\n", '\\'], '', basename((string)$pick['name']) ?: 'attachment');
    $mime = trim((string)$pick['mime']) ?: 'application/octet-stream';
    $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true) && !isset($_GET['download']);
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . filesize($absolute));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    // Chrome's PDF viewer refuses a sandboxed PDF; the type is fixed + nosniff, so only PDFs skip it.
    if (!($inline && $mime === 'application/pdf')) header('Content-Security-Policy: sandbox');
    readfile($absolute);
    exit;
}

function apf_mb($size) { return number_format((int)$size / 1048576, 2) . ' MB'; }

/** One preview card. $remove = resubmit form (Remove button) instead of the ticket (Download link). assets/approval_files.js draws the preview. */
function apf_card_html($kind, $rid, array $f, $remove) {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $url = apf_kind($kind)['url'] . '?id=' . (int)$rid . '&f=' . (int)$f['id'];
    return '<div class="apf-card" data-apf-card data-id="' . (int)$f['id'] . '" data-url="' . $e($url) . '" data-name="' . $e($f['name']) . '" data-size="' . (int)$f['size'] . '">'
        . '<button type="button" class="apf-shot" data-apf-open aria-label="Open ' . $e($f['name']) . ' preview"><span class="apf-none">Preview</span></button>'
        . '<div class="apf-name">' . $e($f['name']) . '</div><div class="apf-meta" data-apf-meta>' . $e(apf_mb($f['size'])) . '</div>'
        . '<div class="apf-btns"><button type="button" class="btn btn-light" data-apf-open>View</button>'
        . ($remove ? '<button type="button" class="btn btn-light" data-apf-remove>Remove</button>' : '<a class="btn btn-light" href="' . $e($url) . '&amp;download=1">Download</a>')
        . '</div></div>';
}

/* V2.1104 (John 2026-12-29): the Inventory Manager sees the LOG and LGT requests of the sections under Inventory Management, view only.
   Own login or System Admin acting as them (the session role is then theirs). TC and Staff do not. */
const APF_TEAM_DEPTS = ['PRODUCTION SW', 'PRODUCTION', 'STOCK MANAGEMENT', 'SW STOCK MANAGEMENT'];
function apf_team_manager(array $a) { return ($a['raw_role'] ?? '') === 'MANAGER' && ($a['department'] ?? '') === 'INVENTORY MANAGEMENT'; }

/** Ticket view: every attachment as a card. */
function apf_cards_html($conn, $kind, array $row) {
    $files = apf_list($conn, $kind, $row);
    if (!$files) return '<h3>Attachment</h3><p class="ap-muted">No file attached.</p>';
    $html = '<h3>' . (count($files) > 1 ? 'Attachments (' . count($files) . ')' : 'Attachment') . '</h3><div class="apf-grid">';
    foreach ($files as $f) $html .= apf_card_html($kind, $row['id'], $f, false);
    return $html . '</div><p class="apf-phone-hint">Tap to open. Pinch to zoom, drag to move.</p>';
}

/** New Request ($row null) / Resubmit file field: posts file[] and remove[]. Works without JavaScript (native input). */
function apf_field_html($conn, $kind, $row) {
    $files = $row ? apf_list($conn, $kind, $row) : [];
    $max = apf_max($conn, $kind);
    $need = !$files;
    $html = '<div class="cea-block cea-filerow apf-field" data-apf-field data-max="' . $max . '" data-required="' . ($row ? ($files ? 'keep' : '1') : '1') . '">'
        . '<label for="cea-file" class="apf-label">' . ($max > 1 ? 'Attach files' : 'Attach file') . ' <span class="cea-req">(' . ($need ? 'required' : 'optional') . ($max > 1 ? ', up to ' . $max . ', 10 MB each' : ', max 10 MB') . ')</span></label>'
        . '<div class="apf-grid" data-apf-grid>';
    foreach ($files as $f) $html .= apf_card_html($kind, $row['id'], $f, true);
    $html .= '</div><input id="cea-file" type="file" name="file[]" accept="' . APF_ACCEPT . '"' . ($max > 1 ? ' multiple' : '') . ($need ? ' required' : '') . ' data-ordesk-file-preview="off" aria-describedby="cea-file-hint">'
        . '<div class="apf-btns"><button type="button" class="btn btn-light" data-apf-add hidden>Add file</button></div>'
        . '<p class="apf-err" data-apf-err role="alert" hidden></p>'
        . '<div class="hint" id="cea-file-hint">PDF, JPG, PNG, Word, Excel or PowerPoint (.pptx).' . ($max > 1 ? ' Up to 25 MB in total.' : ($files ? ' A new file replaces the current one.' : '')) . '</div></div>';
    return $html;
}
