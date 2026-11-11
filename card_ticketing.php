<?php
/*
PATCH V2 406: Card Approval payment routing + ADL fallback approval fix.
- Branch form calculates Original Amount -> Discount -> Final Amount.
- Single or Split Payment with per-payment proof and routing.
- CASH -> Cash Approval Team (Mam Angel / Mam Alice).
- CARD / BANK TRANSFER / OTHER -> ADL (Mam Cherry / configured ADL approver).
- Billing monitors all requests and comments; Billing never approves new V405 payments.
- Monitoring is list-only. Ticket details open in card_ticket_view.php.
- Legacy records remain readable and actionable only through their original flow.
*/

require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/card_approvals.php';

cap_ensure_schema($conn);
ordesk_require_module_access('CARD_TICKETING', 'Only authorized Branch, Sales Payment Approval approvers, Billing, and System Admin accounts can open Sales Payment Approval.');
ordesk_require_module_manage_on_post('CARD_TICKETING');
require_csrf_for_post();

$user_id = intval($_SESSION['user_id'] ?? 0);
$full_name = trim((string)($_SESSION['full_name'] ?? ''));
$email = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$branch = strtoupper(trim((string)($_SESSION['branch'] ?? '')));

$is_admin = $role === 'ADMIN';
$is_billing = $is_admin || (in_array($role, ['STAFF','MANAGER'], true) && in_array($department, ['BILLING','BILLING AND COLLECTION'], true));
$is_branch = $role === 'RETAIL' && $branch !== '';
$approval_groups = cap_user_groups($conn, $user_id, $full_name, $department);
$view_groups = cap_user_view_groups($conn, $user_id, $full_name, $department, $role);
$is_approver = count($approval_groups) > 0;
$is_adl_viewer = in_array('ADL_APPROVER', $view_groups, true);
$is_adl = in_array('ADL_APPROVER', $approval_groups, true);
$is_cash_approver = in_array('CASH_APPROVER', $approval_groups, true);

if (!$is_admin && !$is_billing && !$is_branch && !$is_approver && !$is_adl_viewer) {
    ordesk_forbidden('Only authorized Branch, Sales Payment Approval approvers, Billing, and System Admin accounts can open Sales Payment Approval.');
}

function cardFlash($type, $message) { $_SESSION['card_' . $type] = $message; }
function getCardFlash($type) {
    $key = 'card_' . $type;
    if (!empty($_SESSION[$key])) { $v = $_SESSION[$key]; unset($_SESSION[$key]); return $v; }
    return '';
}

function cardUploadIndexed($fieldName, $index) {
    if (empty($_FILES[$fieldName]) || !isset($_FILES[$fieldName]['name'][$index])) throw new Exception('Payment attachment is required.');
    $file = [
        'name' => $_FILES[$fieldName]['name'][$index] ?? '',
        'type' => $_FILES[$fieldName]['type'][$index] ?? '',
        'tmp_name' => $_FILES[$fieldName]['tmp_name'][$index] ?? '',
        'error' => $_FILES[$fieldName]['error'][$index] ?? UPLOAD_ERR_NO_FILE,
        'size' => $_FILES[$fieldName]['size'][$index] ?? 0
    ];
    if (trim((string)$file['name']) === '' || intval($file['error']) === UPLOAD_ERR_NO_FILE) throw new Exception('Each payment method requires its own attachment/proof.');
    $fileInfo = ordesk_validate_uploaded_file($file['tmp_name'], $file['name'], $file['size'], $file['error'], 'Card approval payment attachment');
    if (!$fileInfo) throw new Exception('Invalid Sales Payment Approval attachment.');
    $uploadDir = __DIR__ . '/uploads/card_ticketing';
    ordesk_ensure_upload_dir($uploadDir);
    $safeName = 'CARDPAY-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $fileInfo['extension'];
    $target = $uploadDir . '/' . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $target)) throw new Exception('Failed to save Sales Payment Approval attachment.');
    return ['uploads/card_ticketing/' . $safeName, $fileInfo['original_name'], $target];
}

$BRANCHES = ['OFAR','OGAL','OBIC','OMOA','ORMI','OMEG'];
$PAYMENT_METHODS = cap_payment_methods();
$CARD_TERMS = cap_card_terms();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'create_card_ticket' && $is_branch) {
        $request_branch = $branch;
        $si_number = trim((string)($_POST['si_number'] ?? ''));
        $item_code = trim((string)($_POST['item_code'] ?? ''));
        $original_raw = trim((string)($_POST['original_amount'] ?? ''));
        $discount_raw = trim((string)($_POST['discount_percentage'] ?? ''));
        $payment_type = strtoupper(trim((string)($_POST['payment_type'] ?? 'SINGLE')));
        $methods = (array)($_POST['payment_method'] ?? []);
        $amounts = (array)($_POST['payment_amount'] ?? []);
        $terms = (array)($_POST['card_term'] ?? []);
        $others = (array)($_POST['other_method'] ?? []);

        if (!in_array($request_branch, $BRANCHES, true)) {
            cardFlash('error', 'Your account does not have a valid Branch assignment for Sales Payment Approval.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        if ($si_number === '' || $item_code === '' || $original_raw === '' || $discount_raw === '') {
            cardFlash('error', 'SI Number, Item Code, Original Amount, Discount Percentage, and Payment Breakdown are required.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        if (!is_numeric($original_raw) || !is_numeric($discount_raw)) {
            cardFlash('error', 'Original Amount and Discount Percentage must be valid numbers.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        $original_amount = round((float)$original_raw, 2);
        $discount_percentage = round((float)$discount_raw, 2);
        if ($original_amount <= 0 || $discount_percentage < 0 || $discount_percentage > 100) {
            cardFlash('error', 'Original Amount must be greater than zero and Discount Percentage must be between 0 and 100.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        $discount_amount = round($original_amount * ($discount_percentage / 100), 2);
        $final_amount = round($original_amount - $discount_amount, 2);
        if ($final_amount <= 0) {
            cardFlash('error', 'Final Amount after discount must be greater than zero for Sales Payment Approval.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        if (!in_array($payment_type, ['SINGLE','SPLIT'], true)) $payment_type = count($methods) > 1 ? 'SPLIT' : 'SINGLE';
        if (!$methods || count($methods) < 1 || count($methods) > 8) {
            cardFlash('error', 'Add at least one payment method. A maximum of 8 payment components is allowed.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
        if ($payment_type === 'SINGLE' && count($methods) !== 1) $payment_type = 'SPLIT';

        $components = [];
        $sum = 0.0;
        foreach ($methods as $i => $methodRaw) {
            $method = strtoupper(trim((string)$methodRaw));
            $amountRaw = trim((string)($amounts[$i] ?? ''));
            $term = strtoupper(trim((string)($terms[$i] ?? '')));
            $other = trim((string)($others[$i] ?? ''));
            if (!in_array($method, $PAYMENT_METHODS, true)) {
                cardFlash('error', 'Please select a valid payment method for every payment component.');
                header('Location: card_ticketing.php?mode=submit'); exit;
            }
            if (!is_numeric($amountRaw) || round((float)$amountRaw, 2) <= 0) {
                cardFlash('error', 'Each payment component must have an amount greater than zero.');
                header('Location: card_ticketing.php?mode=submit'); exit;
            }
            $amount = round((float)$amountRaw, 2);
            if ($method === 'CARD') {
                if (!in_array($term, $CARD_TERMS, true)) {
                    cardFlash('error', 'Card Payment Term is required for every CARD payment.');
                    header('Location: card_ticketing.php?mode=submit'); exit;
                }
            } else $term = '';
            if ($method === 'OTHER') {
                if ($other === '') {
                    cardFlash('error', 'Specify the payment method when OTHER is selected.');
                    header('Location: card_ticketing.php?mode=submit'); exit;
                }
            } else $other = '';
            if (empty($_FILES['payment_attachment']['name'][$i])) {
                cardFlash('error', 'Each payment method requires its own attachment/proof.');
                header('Location: card_ticketing.php?mode=submit'); exit;
            }
            $sum = round($sum + $amount, 2);
            $components[] = [
                'index' => $i,
                'method' => $method,
                'amount' => $amount,
                'term' => $term,
                'other' => $other,
                'group' => cap_group_for_method($method)
            ];
        }
        if (abs($sum - $final_amount) > 0.009) {
            cardFlash('error', 'Payment Breakdown must equal the Final Amount after discount. Final Amount is ₱' . number_format($final_amount, 2) . ', but payment rows total ₱' . number_format($sum, 2) . '.');
            header('Location: card_ticketing.php?mode=submit'); exit;
        }

        $uploaded = [];
        try {
            foreach ($components as $idx => $component) {
                [$path, $name, $absolute] = cardUploadIndexed('payment_attachment', $component['index']);
                $components[$idx]['attachment_path'] = $path;
                $components[$idx]['attachment_name'] = $name;
                $uploaded[] = $absolute;
            }
        } catch (Exception $e) {
            foreach ($uploaded as $filePath) if (is_file($filePath)) @unlink($filePath);
            cardFlash('error', $e->getMessage());
            header('Location: card_ticketing.php?mode=submit'); exit;
        }

        $ticket_no = 'CARD-' . date('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $status = 'PENDING_APPROVAL';
        $approval_flow = 'PAYMENT_ROUTING';
        $mainMode = count($components) > 1 ? 'SPLIT PAYMENT' : $components[0]['method'];
        $modeOther = count($components) === 1 ? $components[0]['other'] : '';
        $termsOfPayment = count($components) > 1 ? 'SPLIT PAYMENT' : ($components[0]['method'] === 'CARD' ? 'CARD - ' . $components[0]['term'] : $components[0]['method']);
        $mainAttachmentPath = $components[0]['attachment_path'];
        $mainAttachmentName = $components[0]['attachment_name'];

        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "INSERT INTO billing_card_tickets
                (ticket_no,request_branch,amount,original_amount,item_code,terms_of_payment,si_number,discount_percentage,discount_amount,final_amount,mode_of_payment,mode_of_payment_other,payment_type,approval_flow,adl_status,attachment_path,attachment_name,status,created_by,created_by_email,updated_by,updated_by_email)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            if (!$stmt) throw new Exception('Unable to prepare Sales Payment Approval request.');
            $hasAdlComponent = false;
            foreach ($components as $component) if ($component['group'] === 'ADL_APPROVER') { $hasAdlComponent = true; break; }
            $adlStatus = $hasAdlComponent ? 'PENDING' : null;
            mysqli_stmt_bind_param($stmt, 'ssddsssdddssssssssisis', $ticket_no, $request_branch, $final_amount, $original_amount, $item_code, $termsOfPayment, $si_number, $discount_percentage, $discount_amount, $final_amount, $mainMode, $modeOther, $payment_type, $approval_flow, $adlStatus, $mainAttachmentPath, $mainAttachmentName, $status, $user_id, $email, $user_id, $email);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Failed to create Sales Payment Approval request: ' . mysqli_error($conn));
            $ticket_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $sort = 1;
            foreach ($components as $component) {
                $paymentStatus = 'PENDING';
                $stmtPay = mysqli_prepare($conn, "INSERT INTO billing_card_ticket_payments
                    (ticket_id,ticket_no,sort_order,payment_method,amount,card_term,other_method,approval_group,approval_status,attachment_path,attachment_name)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                if (!$stmtPay) throw new Exception('Unable to prepare payment breakdown.');
                mysqli_stmt_bind_param($stmtPay, 'isisdssssss', $ticket_id, $ticket_no, $sort, $component['method'], $component['amount'], $component['term'], $component['other'], $component['group'], $paymentStatus, $component['attachment_path'], $component['attachment_name']);
                if (!mysqli_stmt_execute($stmtPay)) throw new Exception('Unable to save payment breakdown.');
                mysqli_stmt_close($stmtPay);
                $sort++;
            }

            $details = 'Branch submitted Sales Payment Approval. Original ₱' . number_format($original_amount, 2) . ' - Discount ' . number_format($discount_percentage, 2) . '% (₱' . number_format($discount_amount, 2) . ') = Final ₱' . number_format($final_amount, 2) . '. Payment components: ' . count($components) . '.';
            cap_log($conn, $ticket_id, $ticket_no, 'CARD_SUBMITTED', '', $status, $details, $user_id, $email);
            mysqli_commit($conn);
            cardFlash('success', 'Sales Payment Approval submitted successfully: ' . $ticket_no);
            header('Location: card_ticket_view.php?id=' . intval($ticket_id) . '&return_mode=my_cards'); exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            foreach ($uploaded as $filePath) if (is_file($filePath)) @unlink($filePath);
            cardFlash('error', $e->getMessage());
            header('Location: card_ticketing.php?mode=submit'); exit;
        }
    }

    if ($action === 'save_approver_routes' && $is_admin) {
        $cashIds = array_values(array_unique(array_map('intval', (array)($_POST['cash_approvers'] ?? []))));
        $adlIds = array_values(array_unique(array_map('intval', (array)($_POST['adl_approvers'] ?? []))));
        mysqli_begin_transaction($conn);
        try {
            @mysqli_query($conn, "UPDATE billing_card_approval_approvers SET active=0 WHERE approval_group IN ('CASH_APPROVER','ADL_APPROVER')");
            $insert = mysqli_prepare($conn, "INSERT INTO billing_card_approval_approvers (user_id,approval_group,active,assigned_by) VALUES (?,?,1,?) ON DUPLICATE KEY UPDATE active=1,assigned_by=VALUES(assigned_by)");
            foreach ([['CASH_APPROVER',$cashIds],['ADL_APPROVER',$adlIds]] as $pair) {
                [$group,$ids] = $pair;
                foreach ($ids as $uid) {
                    if ($uid <= 0) continue;
                    mysqli_stmt_bind_param($insert, 'isi', $uid, $group, $user_id);
                    if (!mysqli_stmt_execute($insert)) throw new Exception('Unable to save approver routing.');
                }
            }
            mysqli_stmt_close($insert);
            mysqli_commit($conn);
            cardFlash('success', 'Sales Payment Approval routing updated.');
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            cardFlash('error', $e->getMessage());
        }
        header('Location: card_ticketing.php?mode=routing'); exit;
    }
}

$actor = $is_branch ? 'branch' : ($is_billing ? 'billing' : 'approver');
$defaultMode = $is_branch ? 'submit' : ($is_billing ? 'all' : 'pending');
$mode = trim((string)($_GET['mode'] ?? $defaultMode));
if ($is_branch) $allowedModes = ['submit','my_cards','approved','declined','history'];
elseif ($is_billing) $allowedModes = ['all','pending','partial','approved','declined','reports','history'];
else $allowedModes = ['pending','approved','declined','history'];
if ($is_admin) $allowedModes[] = 'routing';
if (!in_array($mode, $allowedModes, true)) $mode = $defaultMode;

function cardListForActor($conn, $mode, $actor, $branch, $approvalGroups) {
    if ($actor === 'branch') {
        if ($mode === 'approved') return cap_rows_prepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? AND status='APPROVED' ORDER BY created_at DESC,id DESC LIMIT 250", 's', $branch);
        if ($mode === 'declined') return cap_rows_prepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? AND status IN ('DECLINED','REJECTED','CANCELLED') ORDER BY created_at DESC,id DESC LIMIT 250", 's', $branch);
        return cap_rows_prepared($conn, "SELECT * FROM billing_card_tickets WHERE request_branch=? ORDER BY created_at DESC,id DESC LIMIT 250", 's', $branch);
    }
    if ($actor === 'billing') {
        if ($mode === 'pending') return cap_rows($conn, "SELECT * FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED') ORDER BY created_at DESC,id DESC LIMIT 300");
        if ($mode === 'partial') return cap_rows($conn, "SELECT * FROM billing_card_tickets WHERE status='PARTIALLY_APPROVED' ORDER BY created_at DESC,id DESC LIMIT 300");
        if ($mode === 'approved') return cap_rows($conn, "SELECT * FROM billing_card_tickets WHERE status='APPROVED' ORDER BY created_at DESC,id DESC LIMIT 300");
        if ($mode === 'declined') return cap_rows($conn, "SELECT * FROM billing_card_tickets WHERE status IN ('DECLINED','REJECTED','CANCELLED') ORDER BY created_at DESC,id DESC LIMIT 300");
        return cap_rows($conn, "SELECT * FROM billing_card_tickets ORDER BY created_at DESC,id DESC LIMIT 350");
    }
    if (!$approvalGroups) return [];
    $quoted = implode(',', array_map(function($g) use ($conn) { return "'" . mysqli_real_escape_string($conn, $g) . "'"; }, $approvalGroups));
    $hasAdl = in_array('ADL_APPROVER', $approvalGroups, true);
    if ($mode === 'pending') {
        $legacyClause = $hasAdl ? " OR (t.approval_flow='ADL_APPROVAL' AND t.status='PENDING_ADL_APPROVAL')" : "";
        return cap_rows($conn, "SELECT DISTINCT t.* FROM billing_card_tickets t LEFT JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE (t.approval_flow='PAYMENT_ROUTING' AND p.approval_group IN ({$quoted}) AND p.approval_status='PENDING'){$legacyClause} ORDER BY t.created_at ASC,t.id ASC LIMIT 250");
    }
    if ($mode === 'approved') {
        $legacyClause = $hasAdl ? " OR (t.approval_flow='ADL_APPROVAL' AND t.status='APPROVED')" : "";
        return cap_rows($conn, "SELECT DISTINCT t.* FROM billing_card_tickets t LEFT JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE (t.approval_flow='PAYMENT_ROUTING' AND p.approval_group IN ({$quoted}) AND p.approval_status='APPROVED' AND NOT EXISTS (SELECT 1 FROM billing_card_ticket_payments px WHERE px.ticket_id=t.id AND px.approval_group IN ({$quoted}) AND px.approval_status='PENDING')){$legacyClause} ORDER BY t.updated_at DESC,t.id DESC LIMIT 250");
    }
    if ($mode === 'declined') {
        $legacyClause = $hasAdl ? " OR (t.approval_flow='ADL_APPROVAL' AND t.status='DECLINED')" : "";
        return cap_rows($conn, "SELECT DISTINCT t.* FROM billing_card_tickets t LEFT JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE (t.approval_flow='PAYMENT_ROUTING' AND p.approval_group IN ({$quoted}) AND p.approval_status='DECLINED'){$legacyClause} ORDER BY t.updated_at DESC,t.id DESC LIMIT 250");
    }
    return [];
}

$ticketRows = in_array($mode, ['my_cards','all','pending','partial','approved','declined'], true) ? cardListForActor($conn, $mode, $actor, $branch, $view_groups) : [];

if ($is_branch) {
    $totalCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE request_branch=?", 's', $branch);
    $pendingCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE request_branch=? AND status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')", 's', $branch);
    $approvedCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE request_branch=? AND status='APPROVED'", 's', $branch);
    $declinedCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE request_branch=? AND status IN ('DECLINED','REJECTED','CANCELLED')", 's', $branch);
    $monthRow = cap_one_prepared($conn, "SELECT COALESCE(SUM(COALESCE(final_amount,amount)),0) total_amount FROM billing_card_tickets WHERE request_branch=? AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())", 's', $branch);
} elseif ($is_billing) {
    $totalCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets");
    $pendingCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE status IN ('PENDING_APPROVAL','PARTIALLY_APPROVED','PENDING_ADL_APPROVAL','PENDING','FIRST_APPROVED')");
    $approvedCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE status='APPROVED'");
    $declinedCards = cap_count_prepared($conn, "SELECT COUNT(*) total FROM billing_card_tickets WHERE status IN ('DECLINED','REJECTED','CANCELLED')");
    $monthRow = cap_one_prepared($conn, "SELECT COALESCE(SUM(COALESCE(final_amount,amount)),0) total_amount FROM billing_card_tickets WHERE YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())");
} else {
    $quoted = $view_groups ? implode(',', array_map(function($g) use ($conn) { return "'" . mysqli_real_escape_string($conn, $g) . "'"; }, $view_groups)) : "''";
    $totalCards = cap_count_prepared($conn, "SELECT COUNT(DISTINCT t.id) total FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ({$quoted})");
    $pendingCards = cap_count_prepared($conn, "SELECT COUNT(DISTINCT t.id) total FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ({$quoted}) AND p.approval_status='PENDING'");
    $approvedCards = cap_count_prepared($conn, "SELECT COUNT(DISTINCT t.id) total FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ({$quoted}) AND p.approval_status='APPROVED'");
    $declinedCards = cap_count_prepared($conn, "SELECT COUNT(DISTINCT t.id) total FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ({$quoted}) AND p.approval_status='DECLINED'");
    $monthRow = cap_one_prepared($conn, "SELECT COALESCE(SUM(x.ticket_amount),0) total_amount FROM (SELECT DISTINCT t.id,COALESCE(t.final_amount,t.amount) ticket_amount FROM billing_card_tickets t JOIN billing_card_ticket_payments p ON p.ticket_id=t.id WHERE p.approval_group IN ({$quoted}) AND YEAR(t.created_at)=YEAR(CURDATE()) AND MONTH(t.created_at)=MONTH(CURDATE())) x");
}
$monthAmount = floatval($monthRow['total_amount'] ?? 0);

$historyRows = [];
if ($mode === 'history') {
    if ($is_branch) $historyRows = cap_rows_prepared($conn, "SELECT l.* FROM billing_card_ticket_logs l JOIN billing_card_tickets t ON t.id=l.ticket_id WHERE t.request_branch=? ORDER BY l.created_at DESC LIMIT 250", 's', $branch);
    elseif ($is_billing) $historyRows = cap_rows($conn, "SELECT * FROM billing_card_ticket_logs ORDER BY created_at DESC LIMIT 300");
    else {
        $quoted = $view_groups ? implode(',', array_map(function($g) use ($conn) { return "'" . mysqli_real_escape_string($conn, $g) . "'"; }, $view_groups)) : "''";
        $historyRows = cap_rows($conn, "SELECT DISTINCT l.* FROM billing_card_ticket_logs l JOIN billing_card_ticket_payments p ON p.ticket_id=l.ticket_id WHERE p.approval_group IN ({$quoted}) ORDER BY l.created_at DESC LIMIT 250");
    }
}

function renderCardTabs($actor, $mode, $isAdmin = false) {
    if ($actor === 'branch') $tabs = ['submit'=>'New Request','my_cards'=>'My Requests','approved'=>'Approved','declined'=>'Declined','history'=>'History'];
    elseif ($actor === 'billing') $tabs = ['all'=>'All Requests','pending'=>'Pending','partial'=>'Partially Approved','approved'=>'Approved','declined'=>'Declined','reports'=>'Reports','history'=>'History'];
    else $tabs = ['pending'=>'Pending','approved'=>'Approved','declined'=>'Declined','history'=>'History'];
    if ($isAdmin) $tabs['routing'] = 'Approval Routing';
    echo '<div class="tabs">';
    foreach ($tabs as $key=>$label) echo '<a class="tab' . ($mode===$key?' active':'') . '" href="card_ticketing.php?mode=' . cap_h($key) . '">' . cap_h($label) . '</a>';
    echo '</div>';
}

function renderCardForm($branch) {
    $methods = cap_payment_methods(); $terms = cap_card_terms();
    ?>
    <section class="panel request-form-panel">
        <div class="panel-head"><div><h2>New Sales Payment Approval Request</h2><p>Branch and submission time are server-controlled. Discount and final amount are calculated automatically.</p></div><span class="pill blue">PAYMENT ROUTING</span></div>
        <form method="POST" enctype="multipart/form-data" id="cardApprovalForm" data-card-submit-form>
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="create_card_ticket">
            <div class="auto-info-grid">
                <div class="auto-info-card"><span>Branch</span><strong><?php echo cap_h($branch); ?></strong><small>Automatically assigned from your account</small></div>
                <div class="auto-info-card"><span>Date Submitted</span><strong><?php echo cap_h(date('M d, Y')); ?></strong><small><?php echo cap_h(date('h:i A')); ?> • Philippine Time • automatically recorded</small></div>
            </div>
            <div class="form-grid">
                <div><label>SI Number <em>*</em></label><input type="text" name="si_number" maxlength="120" required autocomplete="off" placeholder="Enter SI number"></div>
                <div><label>Item Code <em>*</em></label><input type="text" name="item_code" maxlength="500" required autocomplete="off" placeholder="Enter item code"></div>
                <div><label>Original Amount <em>*</em></label><div class="input-prefix"><span>₱</span><input type="number" name="original_amount" min="0.01" step="0.01" required placeholder="0.00" data-original-amount></div></div>
                <div><label>Discount Percentage <em>*</em></label><div class="input-suffix"><input type="number" name="discount_percentage" min="0" max="100" step="0.01" required placeholder="0.00" data-discount-percent><span>%</span></div></div>
            </div>
            <div class="calculation-strip">
                <div><span>Original Amount</span><strong data-original-display>₱0.00</strong></div>
                <div><span>Discount Amount</span><strong data-discount-display>₱0.00</strong></div>
                <div class="final"><span>Final Amount</span><strong data-final-display>₱0.00</strong></div>
            </div>

            <div class="payment-section">
                <div class="section-head"><div><h3>Payment Breakdown</h3><p>Payment row total must equal the Final Amount after discount.</p></div><div class="payment-type-control"><label>Payment Type</label><select name="payment_type" data-payment-type><option value="SINGLE">Single Payment</option><option value="SPLIT">Split Payment</option></select></div></div>
                <div id="paymentRows" class="payment-rows"></div>
                <button class="btn btn-light" type="button" data-add-payment hidden>+ Add Payment Method</button>
                <div class="breakdown-total"><span>Payment Breakdown Total</span><strong data-breakdown-total>₱0.00</strong><small data-breakdown-message>Must match Final Amount.</small></div>
            </div>
            <div class="workflow-note"><b>Automatic routing:</b> CASH goes to Mam Angel / Mam Alice (either can decide). CARD, BANK TRANSFER, and OTHER go to Mam Cherry / ADL. Billing sees the request immediately and may comment. Overall approval is completed only when every payment component is approved.</div>
            <div class="button-row"><button class="btn btn-primary" type="submit">Submit Sales Payment Approval</button></div>
        </form>
    </section>
    <template id="paymentRowTemplate">
        <article class="payment-row" data-payment-row>
            <div class="payment-row-top"><div><span class="payment-number">Payment 1</span><small data-route-hint>Select a method to see approver routing.</small></div><button type="button" class="remove-payment" data-remove-payment aria-label="Remove this payment" title="Remove this payment"><span aria-hidden="true">×</span> Remove Payment</button></div>
            <div class="payment-grid">
                <div><label>Payment Method <em>*</em></label><select name="payment_method[]" required data-payment-method><option value="">Select method</option><?php foreach ($methods as $m): ?><option value="<?php echo cap_h($m); ?>"><?php echo cap_h($m); ?></option><?php endforeach; ?></select></div>
                <div><label>Amount <em>*</em></label><div class="input-prefix"><span>₱</span><input type="number" name="payment_amount[]" min="0.01" step="0.01" required placeholder="0.00" data-payment-amount></div></div>
                <div data-card-term-wrap hidden><label>Card Payment Term <em>*</em></label><select name="card_term[]" data-card-term><option value="">Select term</option><?php foreach ($terms as $t): ?><option value="<?php echo cap_h($t); ?>"><?php echo cap_h($t); ?></option><?php endforeach; ?></select></div>
                <div data-other-method-wrap hidden><label>Specify Other Method <em>*</em></label><input type="text" name="other_method[]" maxlength="160" data-other-method placeholder="Specify payment method"></div>
                <div class="payment-attachment"><label>Attachment / Proof <em>*</em></label><input type="file" name="payment_attachment[]" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" required><small>Required for this payment component.</small></div>
            </div>
        </article>
    </template>
    <?php
}

function renderCardList($conn, $rows, $mode, $actor) {
    ?>
    <section class="panel list-panel">
        <div class="panel-head"><div><h2><?php echo $actor==='approver' ? 'Sales Payment Approval Queue' : 'Sales Payment Approval Requests'; ?></h2><p>One monitoring frame only. Click any ticket to open its dedicated details page.</p></div><span class="pill blue"><?php echo count($rows); ?> record(s)</span></div>
        <div class="filters"><input type="search" placeholder="Search ticket, branch, SI, item..." data-list-search><select data-list-status><option value="">All statuses</option><option value="PENDING_APPROVAL">Pending Approval</option><option value="PARTIALLY_APPROVED">Partially Approved</option><option value="APPROVED">Approved</option><option value="DECLINED">Declined</option></select></div>
        <div class="request-list" data-request-list>
            <?php if ($rows): foreach ($rows as $row):
                $status = strtoupper((string)$row['status']);
                $search = strtolower(implode(' ', [(string)$row['ticket_no'],(string)$row['request_branch'],(string)($row['si_number']??''),(string)$row['item_code'],cap_payment_summary($conn,$row),$status]));
                $final = cap_final_amount($row);
            ?>
            <a class="request-card" href="card_ticket_view.php?id=<?php echo intval($row['id']); ?>&return_mode=<?php echo rawurlencode($mode); ?>" data-request-card data-search="<?php echo cap_h($search); ?>" data-status="<?php echo cap_h($status); ?>">
                <div class="request-main"><strong><?php echo cap_h($row['ticket_no']); ?></strong><span><?php echo cap_h($row['request_branch']); ?> • SI <?php echo cap_h($row['si_number'] ?: '-'); ?></span><small><?php echo cap_h(cardDateShort($row['created_at'])); ?> • <?php echo cap_h(cap_payment_summary($conn,$row)); ?></small></div>
                <div class="request-meta"><span><b><?php echo cap_h($row['item_code'] ?: '-'); ?></b><small>Item</small></span><span><b>₱<?php echo number_format($final,2); ?></b><small>Final Amount</small></span><span class="pill <?php echo cap_h(cap_status_class($status)); ?>"><?php echo cap_h(cap_status_label($status)); ?></span><span class="open-arrow">›</span></div>
            </a>
            <?php endforeach; else: ?><div class="empty">No Sales Payment Approval requests found in this view.</div><?php endif; ?>
            <div class="empty" data-list-empty hidden>No matching Sales Payment Approval request.</div>
        </div>
    </section>
    <?php
}

function cardDateShort($value) { return cap_date($value, true); }

function renderCardHistory($rows) {
    ?>
    <section class="panel"><div class="panel-head"><div><h2>Sales Payment Approval History</h2><p>Submission, payment decisions, Billing comments, and overall status changes are audit logged.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Ticket</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead><tbody><?php foreach ($rows as $log): ?><tr><td><?php echo cap_h(cap_date($log['created_at'])); ?></td><td><b><?php echo cap_h($log['ticket_no']); ?></b></td><td><?php echo cap_h(str_replace('_',' ',$log['action'])); ?></td><td><?php echo cap_h(($log['old_status']?:'-') . ' → ' . ($log['new_status']?:'-')); ?></td><td><?php echo cap_h($log['details']); ?></td><td><?php echo cap_h($log['user_email']?:'System'); ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="6" class="empty">No Sales Payment Approval history yet.</td></tr><?php endif; ?></tbody></table></div></section>
    <?php
}

function renderCardReports($conn) {
    $branchRows = cap_rows($conn, "SELECT request_branch,COUNT(*) total_count,COALESCE(SUM(COALESCE(final_amount,amount)),0) total_amount FROM billing_card_tickets WHERE approval_flow='PAYMENT_ROUTING' GROUP BY request_branch ORDER BY request_branch");
    $methodRows = cap_rows($conn, "SELECT payment_method,COUNT(*) component_count,COALESCE(SUM(amount),0) total_amount FROM billing_card_ticket_payments GROUP BY payment_method ORDER BY component_count DESC");
    ?>
    <div class="report-grid"><section class="panel"><h2>Branch Summary</h2><p class="panel-sub">V405 Sales Payment Approval requests by Branch.</p><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Requests</th><th>Final Amount</th></tr></thead><tbody><?php foreach($branchRows as $r): ?><tr><td><b><?php echo cap_h($r['request_branch']); ?></b></td><td><?php echo intval($r['total_count']); ?></td><td>₱<?php echo number_format((float)$r['total_amount'],2); ?></td></tr><?php endforeach; ?><?php if(!$branchRows): ?><tr><td colspan="3" class="empty">No V405 data yet.</td></tr><?php endif; ?></tbody></table></div></section><section class="panel"><h2>Payment Method Summary</h2><p class="panel-sub">Payment components across V405 requests.</p><div class="table-wrap"><table><thead><tr><th>Method</th><th>Components</th><th>Amount</th></tr></thead><tbody><?php foreach($methodRows as $r): ?><tr><td><b><?php echo cap_h($r['payment_method']); ?></b></td><td><?php echo intval($r['component_count']); ?></td><td>₱<?php echo number_format((float)$r['total_amount'],2); ?></td></tr><?php endforeach; ?><?php if(!$methodRows): ?><tr><td colspan="3" class="empty">No V405 payment data yet.</td></tr><?php endif; ?></tbody></table></div></section></div>
    <?php
}

function renderApproverRouting($conn) {
    $users = cap_rows($conn, "SELECT id,full_name,email,role,department,status FROM users WHERE UPPER(COALESCE(status,'ACTIVE'))='ACTIVE' ORDER BY full_name,email");
    $current = cap_rows($conn, "SELECT user_id,approval_group FROM billing_card_approval_approvers WHERE active=1");
    $cash=[];$adl=[]; foreach($current as $r){ if($r['approval_group']==='CASH_APPROVER')$cash[intval($r['user_id'])]=true; if($r['approval_group']==='ADL_APPROVER')$adl[intval($r['user_id'])]=true; }
    ?>
    <section class="panel"><div class="panel-head"><div><h2>Approval Routing</h2><p>System Admin configuration. Initial auto-seed looks for Mam Angel/Mam Alice for Cash and Mam Cherry/ADL for Card/Bank/Other.</p></div><span class="pill blue">ADMIN</span></div>
    <form method="POST" data-card-submit-form><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_approver_routes"><div class="routing-grid"><div><h3>Cash Approval Team</h3><p class="panel-sub">Either assigned user can approve a CASH component.</p><select name="cash_approvers[]" multiple size="12"><?php foreach($users as $u): ?><option value="<?php echo intval($u['id']); ?>" <?php echo isset($cash[intval($u['id'])])?'selected':''; ?>><?php echo cap_h(($u['full_name']?:$u['email']) . ' • ' . ($u['department']?:$u['role'])); ?></option><?php endforeach; ?></select></div><div><h3>ADL Payment Approver</h3><p class="panel-sub">CARD, BANK TRANSFER, and OTHER route here.</p><select name="adl_approvers[]" multiple size="12"><?php foreach($users as $u): ?><option value="<?php echo intval($u['id']); ?>" <?php echo isset($adl[intval($u['id'])])?'selected':''; ?>><?php echo cap_h(($u['full_name']?:$u['email']) . ' • ' . ($u['department']?:$u['role'])); ?></option><?php endforeach; ?></select></div></div><div class="button-row"><button class="btn btn-primary" type="submit">Save Approval Routing</button></div></form></section>
    <?php
}

$success = getCardFlash('success');
$error = getCardFlash('error');

$actorLabel = $is_branch ? 'BRANCH' : ($is_billing ? ($is_admin?'SYSTEM ADMIN':'BILLING') : ($approval_groups ? implode(' + ', array_map('cap_group_label',$approval_groups)) : 'ADL MONITORING'));
$pageTitle = $is_branch ? $branch . ' Sales Payment Approval' : ($is_billing ? 'Sales Payment Approval Monitoring' : 'Sales Payment Approval Queue');
$pageSubtitle = $is_branch ? 'Submit and track Sales Payment Approval requests for your Branch.' : ($is_billing ? 'Monitor every Sales Payment Approval from submission onward and post Billing comments.' : ($is_approver ? 'Review payment components assigned to your approval group.' : 'Monitor Sales Payment Approval requests routed to ADL.'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title><?php echo cap_h($pageTitle); ?></title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<style>
:root{--blue:#244a95;--blue2:#1268dc;--line:#dce7fa;--muted:#667085;--bg:#f4f7fd}*{box-sizing:border-box}body{margin:0;font-family:Inter,Arial,sans-serif;background:var(--bg);color:#1d2939}.main{margin-left:260px;padding:28px;min-height:100vh}.topbar,.stat-card,.panel{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 6px 20px rgba(15,35,80,.05)}.topbar{padding:22px 26px;margin-bottom:18px;display:flex;justify-content:space-between;gap:15px;align-items:flex-start}.topbar h1{margin:0;color:var(--blue);font-size:28px}.topbar p{margin:6px 0 0;color:var(--muted);font-size:12px;font-weight:700}.topbar-actions{display:flex;gap:8px;flex-wrap:wrap}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}.stat-card{padding:18px}.stat-card h3{margin:0 0 10px;color:#475467;font-size:11px;text-transform:uppercase}.stat-card p{margin:0;color:var(--blue);font-size:27px;font-weight:900}.stat-card small{display:block;margin-top:5px;color:var(--muted);font-size:10px;font-weight:700}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}.tab{padding:10px 14px;border-radius:12px;text-decoration:none;border:1px solid var(--line);background:#fff;color:var(--blue);font-size:11px;font-weight:900}.tab.active{background:linear-gradient(135deg,var(--blue2),var(--blue));color:#fff;border-color:transparent}.panel{padding:20px;margin-bottom:16px}.panel-head,.section-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap;margin-bottom:16px}.panel h2,.panel h3{margin:0;color:var(--blue)}.panel-head p,.section-head p,.panel-sub{margin:5px 0 0;color:var(--muted);font-size:11px;font-weight:700}.message,.error{padding:13px 16px;border-radius:13px;margin-bottom:14px;font-weight:800}.message{background:#eaf8ee;color:#147a32;border:1px solid #bfe8ca}.error{background:#fff0f0;color:#a51522;border:1px solid #ffcfd3}.pill{display:inline-flex;align-items:center;justify-content:center;padding:6px 9px;border-radius:999px;font-size:9px;font-weight:900;border:1px solid transparent;white-space:nowrap}.blue{background:#edf3ff;color:#244a95;border-color:#dce7fa}.green{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.red{background:#ffe9e9;color:#9b1c1c;border-color:#ffd1d1}.amber{background:#fff3d6;color:#8a5b00;border-color:#f4d487}.gray{background:#eef1f6;color:#475467;border-color:#dbe3ef}label{display:block;color:#344054;font-size:10px;font-weight:900;margin:10px 0 6px}label em{color:#dc2626;font-style:normal}input,select,textarea{width:100%;border:1px solid #d5dce8;border-radius:11px;padding:11px 12px;background:#fff;color:#111827;font-size:12px;outline:none}input:focus,select:focus,textarea:focus{border-color:#2e5dbd;box-shadow:0 0 0 3px rgba(46,93,189,.1)}.form-grid,.auto-info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.auto-info-grid{margin-bottom:10px}.auto-info-card{padding:14px;border:1px solid var(--line);border-radius:14px;background:#f8fbff}.auto-info-card span{display:block;color:#667085;font-size:9px;font-weight:900;text-transform:uppercase}.auto-info-card strong{display:block;color:#173d83;font-size:17px;margin-top:4px}.auto-info-card small{display:block;color:#667085;font-size:9px;font-weight:700;margin-top:3px}.input-prefix,.input-suffix{display:flex;border:1px solid #d5dce8;border-radius:11px;background:#fff;overflow:hidden}.input-prefix input,.input-suffix input{border:0;border-radius:0;box-shadow:none!important}.input-prefix span,.input-suffix span{display:flex;align-items:center;padding:0 12px;background:#f6f8fb;color:#475467;font-weight:900}.input-prefix span{border-right:1px solid #e1e6ef}.input-suffix span{border-left:1px solid #e1e6ef}.calculation-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:16px 0}.calculation-strip>div{padding:14px;border:1px solid #e1e8f7;border-radius:13px;background:#fbfdff}.calculation-strip span{display:block;color:#667085;font-size:9px;font-weight:900;text-transform:uppercase}.calculation-strip strong{display:block;margin-top:5px;color:#344054;font-size:18px}.calculation-strip .final{background:#edf7ff;border-color:#c9defa}.calculation-strip .final strong{color:#1268dc}.payment-section{margin-top:18px;padding-top:18px;border-top:1px solid #edf2f8}.payment-type-control{min-width:200px}.payment-type-control label{margin-top:0}.payment-rows{display:grid;gap:12px}.payment-row{border:1px solid #dce7fa;border-radius:14px;background:#fbfdff;padding:14px}.payment-row-top{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}.payment-number{display:block;color:#244a95;font-size:12px;font-weight:900}.payment-row-top small{display:block;color:#667085;font-size:9px;margin-top:3px;font-weight:700}.remove-payment{display:none;align-items:center;justify-content:center;gap:5px;border:1px solid #ffc9c5;background:#fff3f2;color:#b42318;border-radius:9px;min-height:32px;padding:7px 10px;font-size:10px;font-weight:900;cursor:pointer;white-space:nowrap}.remove-payment:hover{background:#ffe7e5;border-color:#ffaaa3}.payment-row.is-removable .remove-payment{display:inline-flex}.payment-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 12px}.payment-attachment{grid-column:1/-1}.payment-attachment small{display:block;color:#667085;font-size:9px;margin-top:5px}.breakdown-total{margin-top:12px;padding:12px 14px;border:1px solid #dce7fa;border-radius:12px;background:#fff;display:flex;align-items:center;gap:10px;flex-wrap:wrap}.breakdown-total span{font-size:10px;font-weight:900;color:#475467}.breakdown-total strong{font-size:17px;color:#244a95}.breakdown-total small{margin-left:auto;color:#667085;font-size:9px;font-weight:800}.breakdown-total.match{border-color:#bfe8ca;background:#f1fbf4}.breakdown-total.match small{color:#147a32}.breakdown-total.mismatch{border-color:#ffd1d1;background:#fff7f7}.breakdown-total.mismatch small{color:#a51522}.workflow-note{margin-top:14px;padding:12px 14px;border:1px solid #cfe0fb;border-radius:12px;background:#f5f8ff;color:#244a95;font-size:10px;line-height:1.55}.button-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:13px}.btn{border:0;border-radius:10px;padding:10px 13px;cursor:pointer;font-weight:900;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;font-size:10px}.btn-primary{background:linear-gradient(135deg,#1268dc,#244a95);color:#fff}.btn-light{background:#eef3fb;color:#244a95}.filters{display:grid;grid-template-columns:minmax(220px,1fr) 220px;gap:10px;margin-bottom:12px}.request-list{border:1px solid #e5ebf5;border-radius:14px;overflow:hidden}.request-card{display:grid;grid-template-columns:minmax(260px,1fr) minmax(420px,1.2fr);gap:16px;padding:14px 16px;border-bottom:1px solid #edf2f8;text-decoration:none;color:inherit;background:#fff;align-items:center}.request-card:last-of-type{border-bottom:0}.request-card:hover{background:#f8fbff}.request-main strong{display:block;color:#244a95;font-size:12px}.request-main span{display:block;color:#344054;font-size:10px;font-weight:800;margin-top:3px}.request-main small{display:block;color:#667085;font-size:9px;font-weight:700;margin-top:3px}.request-meta{display:grid;grid-template-columns:minmax(110px,1fr) minmax(110px,.8fr) auto 22px;gap:12px;align-items:center}.request-meta>span:not(.pill):not(.open-arrow){min-width:0}.request-meta b{display:block;color:#0b2453;font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.request-meta small{display:block;color:#98a2b3;font-size:8px;font-weight:800;text-transform:uppercase;margin-top:2px}.open-arrow{font-size:22px;color:#244a95}.empty{text-align:center;padding:26px;color:#667085;font-size:11px;font-weight:800}.table-wrap{overflow:auto;border:1px solid #edf2ff;border-radius:14px}table{width:100%;min-width:900px;border-collapse:collapse}th{background:#edf3ff;color:#244a95;text-align:left;padding:11px;font-size:9px;text-transform:uppercase}td{padding:11px;border-bottom:1px solid #eef1f5;color:#344054;font-size:10px;font-weight:700;vertical-align:top}.report-grid,.routing-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.routing-grid select[multiple]{min-height:280px}.topbar-actions{display:flex;gap:7px}.request-form-panel{max-width:1100px}.section-head h3{font-size:17px}
@media(max-width:1150px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.request-card{grid-template-columns:1fr}.request-meta{grid-template-columns:repeat(3,minmax(0,1fr)) 22px}}
@media(max-width:760px){.main{margin-left:0;padding:16px}.cards,.form-grid,.auto-info-grid,.calculation-strip,.payment-grid,.report-grid,.routing-grid,.filters{grid-template-columns:1fr}.payment-attachment{grid-column:auto}.request-meta{grid-template-columns:1fr 1fr}.request-meta .pill{justify-self:start}.open-arrow{display:none}.topbar{padding:17px}.topbar h1{font-size:24px}.panel{padding:15px}}
</style>
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="main">
    <section class="topbar"><div><h1><?php echo cap_h($pageTitle); ?></h1><p><?php echo cap_h($pageSubtitle); ?></p></div><div class="topbar-actions"><span class="pill blue"><?php echo cap_h($actorLabel); ?></span><?php if(!$is_branch): ?><span class="pill gray"><?php echo cap_h($full_name ?: $email); ?></span><?php endif; ?></div></section>
    <?php if($success): ?><div class="message"><?php echo cap_h($success); ?></div><?php endif; ?>
    <?php if($error): ?><div class="error"><?php echo cap_h($error); ?></div><?php endif; ?>
    <section class="cards"><div class="stat-card"><h3>Month Final Amount</h3><p>₱<?php echo number_format($monthAmount,2); ?></p><small><?php echo cap_h(date('F Y')); ?></small></div><div class="stat-card"><h3>Requests</h3><p><?php echo intval($totalCards); ?></p><small><?php echo $is_branch?'Your Branch':($is_billing?'All visible records':'Assigned to your approval group'); ?></small></div><div class="stat-card"><h3>Needs Attention</h3><p><?php echo intval($pendingCards); ?></p><small>Pending / partially approved</small></div><div class="stat-card"><h3>Approved</h3><p><?php echo intval($approvedCards); ?></p><small><?php echo intval($declinedCards); ?> declined / closed</small></div></section>
    <?php renderCardTabs($actor,$mode,$is_admin); ?>
    <?php if($mode==='submit' && $is_branch): renderCardForm($branch);
    elseif($mode==='history'): renderCardHistory($historyRows);
    elseif($mode==='reports' && $is_billing): renderCardReports($conn);
    elseif($mode==='routing' && $is_admin): renderApproverRouting($conn);
    else: renderCardList($conn,$ticketRows,$mode,$actor); endif; ?>
</main>
<script>
(function(){
 const form=document.getElementById('cardApprovalForm');
 if(form){
  const original=form.querySelector('[data-original-amount]'),discount=form.querySelector('[data-discount-percent]'),originalDisplay=form.querySelector('[data-original-display]'),discountDisplay=form.querySelector('[data-discount-display]'),finalDisplay=form.querySelector('[data-final-display]'),rowsWrap=form.querySelector('#paymentRows'),tpl=document.getElementById('paymentRowTemplate'),type=form.querySelector('[data-payment-type]'),addBtn=form.querySelector('[data-add-payment]'),totalEl=form.querySelector('[data-breakdown-total]'),msg=form.querySelector('[data-breakdown-message]'),totalBox=totalEl.closest('.breakdown-total');
  const money=n=>'₱'+(Number(n||0)).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});
  const calcFinal=()=>{const o=Math.max(0,parseFloat(original.value)||0),p=Math.min(100,Math.max(0,parseFloat(discount.value)||0)),d=Math.round((o*p/100)*100)/100,f=Math.round((o-d)*100)/100;originalDisplay.textContent=money(o);discountDisplay.textContent=money(d);finalDisplay.textContent=money(f);return f;};
  function syncRow(row){const method=row.querySelector('[data-payment-method]'),termWrap=row.querySelector('[data-card-term-wrap]'),term=row.querySelector('[data-card-term]'),otherWrap=row.querySelector('[data-other-method-wrap]'),other=row.querySelector('[data-other-method]'),hint=row.querySelector('[data-route-hint]');const v=method.value;const card=v==='CARD',oth=v==='OTHER';termWrap.hidden=!card;term.required=card;if(!card)term.value='';otherWrap.hidden=!oth;other.required=oth;if(!oth)other.value='';hint.textContent=v==='CASH'?'Approver: Mam Angel / Mam Alice (either can decide)':(v?'Approver: Mam Cherry / ADL':'Select a method to see approver routing.');}
  function renumber(){const rows=[...rowsWrap.querySelectorAll('[data-payment-row]')];rows.forEach((r,i)=>{r.querySelector('.payment-number').textContent='Payment '+(i+1);const removable=type.value==='SPLIT'&&i>0;r.classList.toggle('is-removable',removable);const removeBtn=r.querySelector('[data-remove-payment]');if(removeBtn){removeBtn.hidden=false;removeBtn.disabled=!removable;removeBtn.setAttribute('aria-hidden',removable?'false':'true');}});}
  function recalc(){const f=calcFinal();let t=0;rowsWrap.querySelectorAll('[data-payment-amount]').forEach(i=>t+=parseFloat(i.value)||0);t=Math.round(t*100)/100;totalEl.textContent=money(t);const ok=f>0&&Math.abs(t-f)<.01;totalBox.classList.toggle('match',ok);totalBox.classList.toggle('mismatch',!ok&&t>0);msg.textContent=ok?'Payment breakdown matches Final Amount.':'Must match Final Amount '+money(f)+'.';return ok;}
  function removeRow(row){const rows=[...rowsWrap.querySelectorAll('[data-payment-row]')];if(type.value!=='SPLIT'||rows.length<=1||rows[0]===row)return;const hasValue=[...row.querySelectorAll('input,select')].some(el=>el.type==='file'?(el.files&&el.files.length>0):String(el.value||'').trim()!=='');if(hasValue&&!window.confirm('Remove this payment component and its entered details?'))return;row.remove();renumber();recalc();}
  function addRow(){if(rowsWrap.querySelectorAll('[data-payment-row]').length>=8)return;const frag=tpl.content.cloneNode(true),row=frag.querySelector('[data-payment-row]');row.querySelector('[data-payment-method]').addEventListener('change',()=>{syncRow(row);recalc();});row.querySelector('[data-payment-amount]').addEventListener('input',recalc);rowsWrap.appendChild(frag);syncRow(row);renumber();recalc();}
  rowsWrap.addEventListener('click',e=>{const btn=e.target.closest('[data-remove-payment]');if(!btn)return;e.preventDefault();removeRow(btn.closest('[data-payment-row]'));});
  original.addEventListener('input',recalc);discount.addEventListener('input',recalc);type.addEventListener('change',()=>{const split=type.value==='SPLIT';addBtn.hidden=!split;if(!split){while(rowsWrap.querySelectorAll('[data-payment-row]').length>1)rowsWrap.lastElementChild.remove();}renumber();recalc();});addBtn.addEventListener('click',addRow);addRow();
  form.addEventListener('submit',e=>{if(!recalc()){e.preventDefault();totalBox.scrollIntoView({behavior:'smooth',block:'center'});return;}if(form.dataset.submitting==='1'){e.preventDefault();return;}if(form.checkValidity()){form.dataset.submitting='1';setTimeout(()=>form.querySelectorAll('button[type="submit"]').forEach(b=>b.disabled=true),0);}});
 }
 const search=document.querySelector('[data-list-search]'),status=document.querySelector('[data-list-status]'),cards=[...document.querySelectorAll('[data-request-card]')],empty=document.querySelector('[data-list-empty]');
 function filter(){if(!cards.length)return;const q=(search?.value||'').trim().toLowerCase(),s=status?.value||'';let visible=0;cards.forEach(c=>{const show=(!q||(c.dataset.search||'').includes(q))&&(!s||c.dataset.status===s);c.hidden=!show;if(show)visible++;});if(empty)empty.hidden=visible>0;}
 if(search)search.addEventListener('input',filter);if(status)status.addEventListener('change',filter);
 document.querySelectorAll('[data-card-submit-form]').forEach(f=>{if(f.id==='cardApprovalForm')return;f.addEventListener('submit',e=>{if(f.dataset.submitting==='1'){e.preventDefault();return;}if(f.checkValidity()){f.dataset.submitting='1';setTimeout(()=>f.querySelectorAll('button[type="submit"]').forEach(b=>b.disabled=true),0);}});});
})();
</script>
</body></html>
