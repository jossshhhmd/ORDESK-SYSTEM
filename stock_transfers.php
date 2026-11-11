<?php
/* PATCH Stock Transfer: request first (Branch <-> Branch) and Branch -> H.O. -> Branch transfers. In-app notifications only. */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/stock_transfers.php';

ordesk_require_login();
ordesk_require_module_access('STOCK_TRANSFERS', 'You are not allowed to access Stock Transfer.');
ordesk_require_module_manage_on_post('STOCK_TRANSFERS');
// PHP drops POST fields and files above post_max_size; say so instead of failing silently.
$uploadTooBig = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
if (!$uploadTooBig) require_csrf_for_post();

try { sttr_ensure_schema($conn); }
catch (Throwable $e) { http_response_code(500); exit(function_exists('ordesk_is_production') && ordesk_is_production() ? 'Unable to initialize Stock Transfer.' : 'Unable to initialize Stock Transfer: '.$e->getMessage()); }

$actor = sttr_actor();
if (!$actor) { http_response_code(403); exit('You are not allowed to access Stock Transfer.'); }
$isStock = in_array($actor['kind'], ['STOCK', 'ADMIN'], true);
$isBranch = $actor['kind'] === 'BRANCH';

function sttr_flash($type, $msg) { $_SESSION['sttr_flash'] = ['type' => $type, 'message' => $msg]; }
function sttr_redirect($qs) { header('Location: stock_transfers.php'.($qs ? '?'.$qs : '')); exit; }
function sttr_fdate($v) { return $v ? date('d M Y, g:i A', strtotime($v)) : '-'; }

/* Guarded attachment download: id + transfer id lookup, view permission on the effective role. */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'download_attachment') {
    $att = sttr_attachment_get($conn, (int)($_GET['id'] ?? 0), (int)($_GET['transfer_id'] ?? 0));
    $row = $att ? sttr_get($conn, (int)$att['transfer_id']) : null;
    $file = $att ? __DIR__.'/'.STTR_UPLOAD_DIR.'/'.basename((string)$att['file_path']) : '';
    if (!$att || !sttr_can('view', $row, $actor) || !is_file($file)) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Attachment not found.'); }
    $types = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: '.($types[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'"); header('Cache-Control: private, no-store'); header('Content-Length: '.filesize($file));
    header("Content-Disposition: ".(isset($types[$ext]) ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode((string)$att['file_name']));
    readfile($file); exit;
}

/* ---------- POST actions ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $act = (string)($_POST['action'] ?? ''); $id = (int)($_POST['id'] ?? 0); $back = $id > 0 ? 'id='.$id : '';
    try {
        if ($uploadTooBig) throw new InvalidArgumentException('The upload is too large for the server. Attach fewer or smaller photos and try again.');
        $items = ['name'=>$_POST['item_name'] ?? [], 'code'=>$_POST['item_code'] ?? [], 'unit'=>$_POST['item_unit'] ?? [], 'qty'=>$_POST['item_qty'] ?? []];
        $files = $_FILES['proof'] ?? [];
        switch ($act) {
            case 'create_request':
                $r = sttr_create_request($conn, $actor, $_POST['from_loc'] ?? '', $_POST['reason'] ?? '', $items, $_POST['route'] ?? 'DIRECT');
                sttr_flash('success', $r['transfer_no'].' requested. The other side was notified.'); sttr_redirect('id='.$r['id']);
            case 'create_send':
                $r = sttr_create_send($conn, $actor, $_POST['to_loc'] ?? '', $_POST['mode'] ?? '', $_POST['reason'] ?? '', $_POST['description'] ?? '', $_POST['package_count'] ?? 0, $items, $files, $_POST['courier'] ?? '', $_POST['courier_name'] ?? '', $_POST['route'] ?? 'VIA_HO');
                sttr_flash('success', $r['transfer_no'].($isBranch ? ' sent to H.O. Stock Control for verification.' : ' sent. The branch was notified.')); sttr_redirect('id='.$r['id']);
            case 'send_request':
                sttr_send_request($conn, $actor, $id, $_POST['mode'] ?? '', $_POST['description'] ?? '', $_POST['package_count'] ?? 0, $_POST['sent_qty'] ?? [], $_POST['note'] ?? '', $files, $_POST['courier'] ?? '', $_POST['courier_name'] ?? '');
                sttr_flash('success', 'Sent. The requesting branch was notified to receive it.'); break;
            case 'decline': sttr_decline($conn, $actor, $id, $_POST['note'] ?? ''); sttr_flash('success', 'Request declined.'); break;
            case 'cancel': sttr_cancel($conn, $actor, $id, $_POST['note'] ?? ''); sttr_flash('success', 'Transfer cancelled.'); break;
            case 'verify_forward':
                sttr_verify_forward($conn, $actor, $id, $_POST['note'] ?? '', $_POST['counted_qty'] ?? [], $files);
                sttr_flash('success', 'Verified and forwarded. The destination branch was notified to receive it.'); break;
            case 'reject_verify': sttr_reject_verify($conn, $actor, $id, $_POST['note'] ?? ''); sttr_flash('success', 'Transfer rejected.'); break;
            case 'receive':
                sttr_receive($conn, $actor, $id, $_POST['note'] ?? '', $_POST['received_qty'] ?? [], $_POST['received_packages'] ?? '', $files, $_POST['receiver_name'] ?? '', $_POST['receiver_id_number'] ?? '');
                sttr_flash('success', 'Received. Stock Control was notified to check and approve.'); break;
            case 'decide':
                sttr_decide($conn, $actor, $id, $_POST['decision'] ?? '', $_POST['note'] ?? '');
                $d = strtoupper((string)($_POST['decision'] ?? '')); sttr_flash('success', $d === 'APPROVE' ? 'Approved and posted.' : ($d === 'PENDING' ? 'Kept on hold as Pending.' : 'Transfer rejected.')); break;
            default: throw new InvalidArgumentException('Unknown action.');
        }
    } catch (InvalidArgumentException|RuntimeException $e) {
        sttr_flash('error', $e->getMessage());
    } catch (Throwable $e) {
        sttr_flash('error', 'Unable to save. Please try again.');
    }
    if ($act === 'create_request' || $act === 'create_send') { // failed create: return to the same form and keep the choices (shortcut: item rows are not kept)
        $_SESSION['sttr_old'] = ['route'=>(string)($_POST['route'] ?? ''), 'from_loc'=>(string)($_POST['from_loc'] ?? ''), 'to_loc'=>(string)($_POST['to_loc'] ?? ''), 'reason'=>(string)($_POST['reason'] ?? '')];
        $back = 'view='.($act === 'create_request' ? 'request' : 'send');
    }
    sttr_redirect($back);
}

/* ---------- view state ---------- */
$flash = $_SESSION['sttr_flash'] ?? null; unset($_SESSION['sttr_flash']);
$old = $_SESSION['sttr_old'] ?? []; unset($_SESSION['sttr_old']); $oldRoute = ($old['route'] ?? '') === 'VIA_HO' ? 'VIA_HO' : 'DIRECT';
$oldSel = function ($f, $v) use ($old) { return ($old[$f] ?? '') === $v ? ' selected' : ''; };
$selId = (int)($_GET['id'] ?? 0);
$sel = $selId > 0 ? sttr_get($conn, $selId) : null;
if ($sel && !sttr_can('view', $sel, $actor)) $sel = null;
$needCount = sttr_action_count($conn, $actor);
$view = (string)($_GET['view'] ?? ''); if (!in_array($view, ['action','all','request','send'], true)) $view = $needCount > 0 ? 'action' : 'all';
if ($view === 'request' && !$isBranch) $view = 'all';
if ($view === 'send' && !$isBranch && $actor['kind'] !== 'STOCK') $view = 'all';
$all = $sel ? [] : sttr_list($conn, $actor);
$list = $all;
if ($view === 'action') $list = array_values(array_filter($all, function ($r) use ($actor) { foreach (['send','verify','receive','decide'] as $a) if (sttr_can($a, $r, $actor)) return true; return false; }));
$chipClass = ['REQUESTED'=>'info','PENDING_VERIFY'=>'warn','FOR_RECEIVING'=>'info','RECEIVED'=>'warn','POSTED'=>'ok','REJECTED'=>'bad','DECLINED'=>'bad','CANCELLED'=>'mute'];
function sttr_chip($r) { global $chipClass; return '<span class="stx-chip '.sttr_h($chipClass[$r['status']] ?? 'mute').'">'.sttr_h(sttr_status_label($r['status'], $r['on_hold'] ?? 0)).'</span>'; }
function sttr_route_label($r) { return $r['route'] === 'VIA_HO' ? 'Via H.O.' : 'Direct'; }
function sttr_mode_label($r) { return $r['mode'] === 'WITH_ITEM' ? 'With item' : ($r['mode'] === 'WITHOUT_ITEM' ? 'Without item' : 'Not sent yet'); }
function sttr_item_rows_form($prefix = '') {
    return '<div class="stx-items" data-items><div class="stx-items-head"><span>Code</span><span>Item name</span><span>Qty</span><span>Unit</span><span></span></div>'
        .'<div data-rows>'.str_repeat(sttr_item_row(), 2).'</div>'
        .'<button type="button" class="stx-btn ghost" data-add-row>+ Add item</button><template data-row-template>'.sttr_item_row().'</template></div>';
}
function sttr_item_row() {
    return '<div class="stx-item-row" data-row><input name="item_code[]" maxlength="80" placeholder="Code" aria-label="Item code"><input name="item_name[]" maxlength="190" placeholder="Item name" aria-label="Item name"><input name="item_qty[]" type="number" min="0.01" step="0.01" placeholder="0" aria-label="Quantity"><input name="item_unit[]" maxlength="30" value="PCS" aria-label="Unit"><button type="button" class="stx-x" data-remove-row aria-label="Remove item">&times;</button></div>';
}
$steps = [];
if ($sel) {
    $steps = $sel['route'] === 'VIA_HO' ? ['PENDING_VERIFY'=>'Sent to H.O.','FOR_RECEIVING'=>'Forwarded','RECEIVED'=>'Received','POSTED'=>'Posted']
                                        : ['REQUESTED'=>'Requested','FOR_RECEIVING'=>'Sent','RECEIVED'=>'Received','POSTED'=>'Posted'];
}
$locOptions = array_values(array_diff($isBranch ? sttr_locations() : sttr_branches(), [$actor['loc']]));
$branchOptions = array_values(array_diff(sttr_branches(), [$actor['loc']]));
$pageTitle = $sel ? $sel['transfer_no'] : 'Stock Transfer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo sttr_h($pageTitle); ?> | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608">
<link rel="stylesheet" href="assets/stock_transfers.css?v=20261113">
<script src="assets/stock_transfers.js?v=20261112" defer></script>
</head>
<body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="stx">
<header class="stx-head">
    <div>
        <p class="stx-eyebrow">Stock Control &amp; Branch</p>
        <h1>Stock Transfer</h1>
        <p class="stx-sub">Request items from another branch, or send via H.O. Stock Control. Every step is logged until Stock Control approves.</p>
    </div>
</header>

<?php if ($flash): ?><div class="stx-notice <?php echo sttr_h($flash['type']); ?>" role="status"><?php echo sttr_h($flash['message']); ?></div><?php endif; ?>

<?php if ($sel): /* ================= DETAIL ================= */
    $items = sttr_items($conn, $selId); $atts = sttr_attachments($conn, $selId); $logs = sttr_logs($conn, $selId);
    if ($sel['route'] === 'DIRECT' && ($logs[0]['action'] ?? '') !== 'REQUEST') unset($steps['REQUESTED']); // H.O. dispatch has no request step
    elseif ($sel['route'] === 'VIA_HO' && ($logs[0]['action'] ?? '') === 'REQUEST') $steps = ['REQUESTED'=>'Requested'] + $steps; // request routed via H.O.
    $canSend = sttr_can('send', $sel, $actor); $canCancel = sttr_can('cancel', $sel, $actor); $canVerify = sttr_can('verify', $sel, $actor);
    $canReceive = sttr_can('receive', $sel, $actor); $canDecide = sttr_can('decide', $sel, $actor);
    $stage = array_keys($steps); $curIdx = array_search($sel['status'], $stage, true);
    $closed = in_array($sel['status'], ['REJECTED','DECLINED','CANCELLED'], true);
?>
<a class="stx-back" href="stock_transfers.php">&larr; Back to transfers</a>
<section class="stx-card">
    <div class="stx-card-head"><div><h2><?php echo sttr_h($sel['transfer_no']); ?></h2>
        <p class="stx-muted"><?php echo sttr_h(sttr_loc_label($sel['from_loc'])); ?> &rarr; <?php echo sttr_h(sttr_loc_label($sel['to_loc'])); ?> &middot; <?php echo sttr_h(sttr_route_label($sel)); ?> &middot; <?php echo sttr_h(sttr_mode_label($sel)); ?></p></div>
        <?php echo sttr_chip($sel); ?></div>
    <?php if (!$closed): ?><ol class="stx-steps" aria-label="Progress"><?php foreach ($stage as $i => $k): ?><li class="<?php echo $curIdx !== false && $i < $curIdx ? 'done' : ($i === $curIdx ? (in_array($sel['status'], ['RECEIVED','POSTED'], true) ? 'done' : 'now') : ($sel['status'] === 'RECEIVED' && $i === $curIdx + 1 ? 'now' : '')); ?>"><span><?php echo ($curIdx !== false && ($i < $curIdx || ($i === $curIdx && in_array($sel['status'], ['RECEIVED','POSTED'], true)))) ? '&#10003;' : $i + 1; ?></span><?php echo sttr_h($steps[$k]); ?></li><?php endforeach; ?></ol><?php endif; ?>
    <dl class="stx-facts">
        <div><dt>Created by</dt><dd><?php echo sttr_h($sel['requested_by_name'] ?: '-'); ?></dd></div>
        <div><dt>Created</dt><dd><?php echo sttr_h(sttr_fdate($sel['created_at'])); ?></dd></div>
        <?php if ($sel['reason']): ?><div class="wide"><dt>Reason / reference</dt><dd><?php echo nl2br(sttr_h($sel['reason'])); ?></dd></div><?php endif; ?>
        <?php if ($sel['mode'] === 'WITHOUT_ITEM'): ?><div class="wide"><dt>What is being sent</dt><dd><?php echo nl2br(sttr_h($sel['description'])); ?> &middot; <?php echo (int)$sel['package_count']; ?> package(s)<?php echo $sel['received_package_count'] !== null ? ' &middot; received '.(int)$sel['received_package_count'] : ''; ?></dd></div><?php endif; ?>
        <?php if ($sel['sent_by_name']): ?><div><dt>Sent by</dt><dd><?php echo sttr_h($sel['sent_by_name']); ?> &middot; <?php echo sttr_h(sttr_fdate($sel['sent_at'])); ?></dd></div><?php endif; ?>
        <?php if (!empty($sel['courier'])): ?><div><dt>Delivered by</dt><dd><?php echo sttr_h(sttr_courier_labels()[$sel['courier']] ?? $sel['courier']); ?><?php echo $sel['courier_name'] ? ' &middot; '.sttr_h($sel['courier_name']) : ''; ?></dd></div><?php endif; ?>
        <?php if ($sel['verified_by_name']): ?><div><dt>H.O. verified by</dt><dd><?php echo sttr_h($sel['verified_by_name']); ?> &middot; <?php echo sttr_h(sttr_fdate($sel['verified_at'])); ?><?php echo $sel['verify_notes'] ? '<br><span class="stx-muted">'.sttr_h($sel['verify_notes']).'</span>' : ''; ?></dd></div><?php endif; ?>
        <?php if ($sel['received_by_name']): ?><div><dt>Received by</dt><dd><?php echo sttr_h($sel['receiver_name'] ?: $sel['received_by_name']); ?><?php echo !empty($sel['receiver_id_number']) ? ' (ID '.sttr_h($sel['receiver_id_number']).')' : ''; ?> &middot; <?php echo sttr_h(sttr_fdate($sel['received_at'])); ?><?php echo $sel['receive_notes'] ? '<br><span class="stx-muted">'.sttr_h($sel['receive_notes']).'</span>' : ''; ?></dd></div><?php endif; ?>
        <?php if ($sel['decision_by_name']): ?><div><dt>Decision</dt><dd><?php echo sttr_h($sel['decision_by_name']); ?> &middot; <?php echo sttr_h(sttr_fdate($sel['decision_at'])); ?><?php echo $sel['decision_notes'] ? '<br><span class="stx-muted">'.sttr_h($sel['decision_notes']).'</span>' : ''; ?></dd></div><?php endif; ?>
    </dl>

    <?php if ($items): ?>
    <h3>Items</h3>
    <div class="stx-table-wrap"><table class="stx-table"><thead><tr><th>Code</th><th>Item</th><th class="num">Requested</th><th class="num">Sent</th><th class="num">Received</th></tr></thead><tbody>
    <?php foreach ($items as $it): $diff = $it['qty_received'] !== null && abs((float)$it['qty_received'] - (float)$it['qty_sent']) > 0.001; ?>
        <tr><td><?php echo sttr_h($it['item_code'] ?: '-'); ?></td><td><?php echo sttr_h($it['item_name']); ?></td><td class="num"><?php echo sttr_h(rtrim(rtrim($it['qty_requested'], '0'), '.')); ?> <?php echo sttr_h($it['unit']); ?></td>
        <td class="num"><?php echo $sel['mode'] ? sttr_h(rtrim(rtrim($it['qty_sent'], '0'), '.')) : '-'; ?></td><td class="num <?php echo $diff ? 'diff' : ''; ?>"><?php echo $it['qty_received'] !== null ? sttr_h(rtrim(rtrim($it['qty_received'], '0'), '.')) : '-'; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>

    <?php if ($atts): ?>
    <h3>Attachments</h3>
    <ul class="stx-atts"><?php foreach ($atts as $at): ?><li><span class="stx-chip mute"><?php echo sttr_h(['SEND'=>'Sent','FORWARD'=>'H.O.','RECEIVE'=>'Receipt'][$at['stage']] ?? $at['stage']); ?></span> <a href="stock_transfers.php?action=download_attachment&amp;id=<?php echo (int)$at['id']; ?>&amp;transfer_id=<?php echo (int)$sel['id']; ?>" target="_blank" rel="noopener"><?php echo sttr_h($at['file_name']); ?></a></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>

<?php if ($canSend): ?>
<section class="stx-card" aria-labelledby="stx-send-h">
    <h2 id="stx-send-h">Answer this request</h2>
    <p class="stx-muted">Route chosen by <?php echo sttr_h(sttr_loc_label($sel['to_loc'])); ?>: <b><?php echo $sel['route'] === 'VIA_HO' ? 'Via H.O. (Stock Control verifies, then forwards it)' : 'Direct (sent straight to them)'; ?></b>. Before sending, choose With item or Without item. If you cannot send, decline with a reason.</p>
    <form method="post" enctype="multipart/form-data" class="stx-form" data-mode-form>
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="send_request"><input type="hidden" name="id" value="<?php echo $selId; ?>">
        <fieldset class="stx-choice"><legend>Send</legend>
            <label><input type="radio" name="mode" value="WITH_ITEM" required> <b>With item</b><small>List the items and quantities you are sending.</small></label>
            <label><input type="radio" name="mode" value="WITHOUT_ITEM"> <b>Without item</b><small>Describe the package(s) only.</small></label>
        </fieldset>
        <div data-mode-panel="WITH_ITEM"><div class="stx-table-wrap"><table class="stx-table"><thead><tr><th>Item</th><th class="num">Requested</th><th class="num">Quantity sending</th></tr></thead><tbody>
            <?php foreach ($items as $it): ?><tr><td><?php echo sttr_h($it['item_name']); ?></td><td class="num"><?php echo sttr_h(rtrim(rtrim($it['qty_requested'], '0'), '.')); ?> <?php echo sttr_h($it['unit']); ?></td><td class="num"><input class="stx-qty" type="number" min="0" step="0.01" name="sent_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo sttr_h(rtrim(rtrim($it['qty_requested'], '0'), '.')); ?>" aria-label="Quantity sending for <?php echo sttr_h($it['item_name']); ?>"></td></tr><?php endforeach; ?>
        </tbody></table></div></div>
        <div data-mode-panel="WITHOUT_ITEM" hidden>
            <label class="stx-field">What is being sent<textarea name="description" rows="2" maxlength="500" placeholder="Example: small box of rings for the OMEG customer"></textarea></label>
            <label class="stx-field narrow">Number of packages<input type="number" name="package_count" min="1" max="999" value="1"></label>
        </div>
        <label class="stx-field">Note (optional)<input name="note" maxlength="500"></label>
        <label class="stx-field">Attachment (optional, up to 5 photos or PDF)<input type="file" name="proof[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit">Send</button></div>
    </form>
    <details class="stx-more"><summary>Decline this request</summary>
        <form method="post" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="decline"><input type="hidden" name="id" value="<?php echo $selId; ?>">
            <label class="stx-field">Reason for declining (required)<input name="note" maxlength="500" required minlength="3"></label>
            <div class="stx-actions"><button class="stx-btn danger" type="submit">Decline request</button></div></form></details>
</section>
<?php endif; ?>

<?php if ($canVerify): ?>
<section class="stx-card" aria-labelledby="stx-ver-h">
    <h2 id="stx-ver-h">Verify and forward</h2>
    <p class="stx-muted">Check what the branch sent. You may recount and attach a photo, then forward it to <?php echo sttr_h(sttr_loc_label($sel['to_loc'])); ?>.</p>
    <form method="post" enctype="multipart/form-data" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="verify_forward"><input type="hidden" name="id" value="<?php echo $selId; ?>">
        <?php if ($items): ?><div class="stx-table-wrap"><table class="stx-table"><thead><tr><th>Item</th><th class="num">Branch sent</th><th class="num">H.O. count (optional)</th></tr></thead><tbody>
            <?php foreach ($items as $it): ?><tr><td><?php echo sttr_h($it['item_name']); ?></td><td class="num"><?php echo sttr_h(rtrim(rtrim($it['qty_sent'], '0'), '.')); ?> <?php echo sttr_h($it['unit']); ?></td><td class="num"><input class="stx-qty" type="number" min="0" step="0.01" name="counted_qty[<?php echo (int)$it['id']; ?>]" aria-label="H.O. count for <?php echo sttr_h($it['item_name']); ?>"></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <label class="stx-field">Note (optional)<input name="note" maxlength="500"></label>
        <label class="stx-field">Attachment (optional)<input type="file" name="proof[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit">Verify &amp; forward</button></div>
    </form>
    <details class="stx-more"><summary>Reject this transfer</summary>
        <form method="post" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reject_verify"><input type="hidden" name="id" value="<?php echo $selId; ?>">
            <label class="stx-field">Reason for rejecting (required)<input name="note" maxlength="500" required minlength="3"></label>
            <div class="stx-actions"><button class="stx-btn danger" type="submit">Reject transfer</button></div></form></details>
</section>
<?php endif; ?>

<?php if ($canReceive): ?>
<section class="stx-card" aria-labelledby="stx-rec-h">
    <h2 id="stx-rec-h">Receive</h2>
    <p class="stx-muted">Check what arrived. A photo or PDF is required as proof. If the count is different, add a note.</p>
    <form method="post" enctype="multipart/form-data" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="receive"><input type="hidden" name="id" value="<?php echo $selId; ?>">
        <?php if ($sel['mode'] === 'WITH_ITEM'): ?><div class="stx-table-wrap"><table class="stx-table"><thead><tr><th>Item</th><th class="num">Sent</th><th class="num">Quantity received</th></tr></thead><tbody>
            <?php foreach ($items as $it): ?><tr><td><?php echo sttr_h($it['item_name']); ?></td><td class="num"><?php echo sttr_h(rtrim(rtrim($it['qty_sent'], '0'), '.')); ?> <?php echo sttr_h($it['unit']); ?></td><td class="num"><input class="stx-qty" type="number" min="0" step="0.01" required name="received_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo sttr_h(rtrim(rtrim($it['qty_sent'], '0'), '.')); ?>" aria-label="Quantity received for <?php echo sttr_h($it['item_name']); ?>"></td></tr><?php endforeach; ?></tbody></table></div>
        <?php else: ?><label class="stx-field narrow">Packages received (sent: <?php echo (int)$sel['package_count']; ?>)<input type="number" name="received_packages" min="0" max="999" required value="<?php echo (int)$sel['package_count']; ?>"></label><?php endif; ?>
        <div class="stx-row2">
            <label class="stx-field">Receiver name<input name="receiver_name" maxlength="150" required value="<?php echo sttr_h($actor['name']); ?>" placeholder="Enter receiver name"></label>
            <label class="stx-field">Receiver ID number<input name="receiver_id_number" maxlength="150" required placeholder="Enter ID number" autocomplete="off"></label>
        </div>
        <label class="stx-field">Note (required if different)<input name="note" maxlength="500"></label>
        <label class="stx-field">Proof of receipt (required, up to 5 photos or PDF)<input type="file" name="proof[]" multiple required accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit">Confirm received</button></div>
    </form>
</section>
<?php endif; ?>

<?php if ($canDecide): ?>
<section class="stx-card" aria-labelledby="stx-dec-h">
    <h2 id="stx-dec-h">Stock Control decision</h2>
    <p class="stx-muted">Review the receipt and attachments above. Approve posts the transfer. Pending keeps it on hold. Reject needs a reason.</p>
    <form method="post" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?php echo $selId; ?>">
        <label class="stx-field">Note (required for Pending and Reject)<input name="note" maxlength="500" value=""></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit" name="decision" value="APPROVE">Approve &amp; post</button><button class="stx-btn" type="submit" name="decision" value="PENDING">Keep pending</button><button class="stx-btn danger" type="submit" name="decision" value="REJECT">Reject</button></div>
    </form>
</section>
<?php endif; ?>

<?php if ($canCancel): ?>
<section class="stx-card"><details class="stx-more flat"><summary>Cancel this <?php echo $sel['status'] === 'REQUESTED' ? 'request' : 'transfer'; ?></summary>
    <form method="post" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?php echo $selId; ?>">
        <label class="stx-field">Note (optional)<input name="note" maxlength="500"></label>
        <div class="stx-actions"><button class="stx-btn danger" type="submit">Cancel</button></div></form></details></section>
<?php endif; ?>

<section class="stx-card"><h3>History</h3>
    <ul class="stx-log"><?php foreach (array_reverse($logs) as $lg): ?><li><b><?php echo sttr_h(ucwords(strtolower(str_replace('_', ' ', $lg['action'])))); ?></b> <span class="stx-muted">by <?php echo sttr_h($lg['actor_name']); ?> (<?php echo sttr_h($lg['actor_loc'] === 'SM' ? 'H.O.' : $lg['actor_loc']); ?>) &middot; <?php echo sttr_h(sttr_fdate($lg['created_at'])); ?></span><?php echo $lg['note'] ? '<div class="stx-muted">'.sttr_h($lg['note']).'</div>' : ''; ?></li><?php endforeach; ?></ul>
</section>

<?php else: /* ================= LIST + FORMS ================= */ ?>
<nav class="stx-tabs" aria-label="Stock Transfer sections">
    <a class="<?php echo $view === 'action' ? 'active' : ''; ?>" href="stock_transfers.php?view=action">Needs my action<?php echo $needCount ? ' <span class="stx-count">'.(int)$needCount.'</span>' : ''; ?></a>
    <a class="<?php echo $view === 'all' ? 'active' : ''; ?>" href="stock_transfers.php?view=all">All transfers</a>
    <?php if ($isBranch): ?><a class="<?php echo $view === 'request' ? 'active' : ''; ?>" href="stock_transfers.php?view=request">Request items</a><?php endif; ?>
    <?php if ($isBranch || $actor['kind'] === 'STOCK'): ?><a class="<?php echo $view === 'send' ? 'active' : ''; ?>" href="stock_transfers.php?view=send"><?php echo $isBranch ? 'Send items' : 'Send from H.O.'; ?></a><?php endif; ?>
</nav>

<?php if ($view === 'request' && $isBranch): ?>
<section class="stx-card"><h2>Request items from another location</h2>
    <p class="stx-muted">Your branch (<?php echo sttr_h(sttr_loc_label($actor['loc'])); ?>) asks the location that has the item to send it to you. They will be notified.</p>
    <form method="post" class="stx-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="create_request">
        <label class="stx-field narrow">Request from<select name="from_loc" required><option value="">Choose location</option><?php foreach ($locOptions as $l): ?><option value="<?php echo sttr_h($l); ?>"<?php echo $oldSel('from_loc', $l); ?>><?php echo sttr_h(sttr_loc_label($l)); ?></option><?php endforeach; ?></select></label>
        <?php echo sttr_item_rows_form(); ?>
        <fieldset class="stx-choice"><legend>How should it be sent?</legend>
            <label><input type="radio" name="route" value="DIRECT"<?php echo $oldRoute === 'DIRECT' ? ' checked' : ''; ?>> <b>Direct</b><small>The branch sends it straight to you.</small></label>
            <label><input type="radio" name="route" value="VIA_HO"<?php echo $oldRoute === 'VIA_HO' ? ' checked' : ''; ?>> <b>Via H.O.</b><small>Stock Control verifies first, then forwards it.</small></label>
        </fieldset>
        <label class="stx-field">Reason / customer reference (optional)<input name="reason" maxlength="500" value="<?php echo sttr_h($old['reason'] ?? ''); ?>" placeholder="Example: customer sale, customer will wait"></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit">Send request</button></div>
    </form></section>

<?php elseif ($view === 'send' && ($isBranch || $actor['kind'] === 'STOCK')): ?>
<section class="stx-card"><h2><?php echo $isBranch ? 'Send items' : 'Send from H.O. to a branch'; ?></h2>
    <p class="stx-muted"><?php echo $isBranch ? 'Send straight to another branch (no request needed), or send through H.O. Stock Control. Stock Control approves at the end either way.' :'Dispatch directly from H.O. to a branch. The branch receives it, then you approve.'; ?></p>
    <form method="post" enctype="multipart/form-data" class="stx-form" data-mode-form><?php echo csrf_field(); ?><input type="hidden" name="action" value="create_send">
        <?php if ($isBranch): ?><fieldset class="stx-choice"><legend>Send to</legend>
            <label><input type="radio" name="route" value="DIRECT"<?php echo $oldRoute === 'DIRECT' ? ' checked' : ''; ?>> <b>Another branch (direct)</b><small>The branch receives it right away.</small></label>
            <label><input type="radio" name="route" value="VIA_HO"<?php echo $oldRoute === 'VIA_HO' ? ' checked' : ''; ?>> <b>Via H.O.</b><small>Stock Control verifies first, then forwards it.</small></label>
        </fieldset><?php endif; ?>
        <label class="stx-field narrow">Destination branch<select name="to_loc" required><option value="">Choose branch</option><?php foreach ($branchOptions as $l): ?><option value="<?php echo sttr_h($l); ?>"<?php echo $oldSel('to_loc', $l); ?>><?php echo sttr_h(sttr_loc_label($l)); ?></option><?php endforeach; ?></select></label>
        <fieldset class="stx-choice"><legend>Before sending, choose</legend>
            <label><input type="radio" name="mode" value="WITH_ITEM" required> <b>With item</b><small>List the items and quantities.</small></label>
            <label><input type="radio" name="mode" value="WITHOUT_ITEM"> <b>Without item</b><small>Describe the package(s) only.</small></label>
        </fieldset>
        <div data-mode-panel="WITH_ITEM"><?php echo sttr_item_rows_form(); ?></div>
        <div data-mode-panel="WITHOUT_ITEM" hidden>
            <label class="stx-field">What is being sent<textarea name="description" rows="2" maxlength="500" placeholder="Example: documents and one sealed box"></textarea></label>
            <label class="stx-field narrow">Number of packages<input type="number" name="package_count" min="1" max="999" value="1"></label>
        </div>
        <label class="stx-field">Reason / reference (optional)<input name="reason" maxlength="500"></label>
        <label class="stx-field">Attachment (optional, up to 5 photos or PDF)<input type="file" name="proof[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <div class="stx-actions"><button class="stx-btn primary" type="submit">Send</button></div>
    </form></section>

<?php else: ?>
<section class="stx-card flush">
<?php if (!$list): ?>
    <div class="stx-empty"><h2><?php echo $view === 'action' ? 'Nothing needs your action' : 'No transfers yet'; ?></h2>
        <p class="stx-muted"><?php echo $isBranch ? 'Use Request items to ask another branch for stock, or Send items.' : 'Transfers waiting for verification or approval will show here.'; ?></p></div>
<?php else: ?>
    <div class="stx-table-wrap"><table class="stx-table list"><thead><tr><th>Transfer</th><th>From &rarr; To</th><th>Route</th><th>Type</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $r): ?><tr>
        <td><a href="stock_transfers.php?id=<?php echo (int)$r['id']; ?>"><b><?php echo sttr_h($r['transfer_no']); ?></b></a></td>
        <td><?php echo sttr_h(sttr_loc_label($r['from_loc'])); ?> &rarr; <?php echo sttr_h(sttr_loc_label($r['to_loc'])); ?></td>
        <td><?php echo sttr_h(sttr_route_label($r)); ?></td><td><?php echo sttr_h(sttr_mode_label($r)); ?></td><td><?php echo sttr_chip($r); ?></td>
        <td class="stx-muted"><?php echo sttr_h(sttr_fdate($r['updated_at'])); ?></td><td><a class="stx-btn ghost sm" href="stock_transfers.php?id=<?php echo (int)$r['id']; ?>">Open</a></td></tr><?php endforeach; ?>
    </tbody></table></div>
<?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
<?php if (!empty($canSend) || $view === 'send'): ?>
<div class="stx-modal" id="stxCourierModal" hidden>
    <div class="stx-dialog" role="dialog" aria-modal="true" aria-labelledby="stxCourierTitle">
        <div class="stx-dhead"><div><h2 id="stxCourierTitle">Select Delivery Courier</h2><p>Choose how this will be delivered.</p></div>
            <button type="button" class="stx-x" data-courier-cancel aria-label="Close">&times;</button></div>
        <div class="stx-copts">
            <?php foreach ([['PMMD','PMMD','pmmd','PMMD Courier','Delivered by the PMMD courier.'],['LGT_DRIVER','LGT','lgt','LGT Driver','Delivered by an LGT driver.'],['OFFICE_STAFF','STAFF','staff','Office Staff','Delivered directly by an office staff member.'],['STORE_STAFF','STORE','store','Store Staff','Delivered by a store staff member.'],['OTHER','&bull;&bull;&bull;','other','Other','Delivered by someone else.']] as $c): ?>
            <label class="stx-copt"><input type="radio" name="courier_choice" value="<?php echo $c[0]; ?>"><span class="stx-cicon <?php echo $c[2]; ?>"><?php echo $c[1]; ?></span><span><b><?php echo $c[3]; ?></b><small><?php echo $c[4]; ?></small></span></label>
            <?php if ($c[0] === 'OFFICE_STAFF' || $c[0] === 'OTHER'): ?><div class="stx-cname" data-cname-for="<?php echo $c[0]; ?>" hidden><label>Delivered by (name) *<input type="text" maxlength="150" autocomplete="off" placeholder="Enter name"></label></div><?php endif; ?>
            <?php endforeach; ?>
        </div>
        <p class="stx-cerr" id="stxCourierErr" role="alert" hidden></p>
        <div class="stx-dfoot"><button type="button" class="stx-btn ghost" data-courier-cancel>Cancel</button><button type="button" class="stx-btn primary" data-courier-confirm>Confirm Dispatch</button></div>
    </div>
</div>
<?php endif; ?>
</main>
</body>
</html>
