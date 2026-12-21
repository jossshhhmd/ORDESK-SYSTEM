<?php
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH 237: Professional Admin Office Reports workspace with fulfillment flow, aging, action-required monitoring, branch chart, and compact detailed report */
/* PATCH 196: Clean Branch catalog, floating cart drawer, and focused review flow */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/admin_supplies.php';
require_once __DIR__ . '/helpers/telegram_adl.php';

ordesk_require_module_access('ADMIN_SUPPLIES', 'Admin Office Supplies access is limited to Branch, Stock Control, ADL, Admin Office, and System Admin users.');
ordesk_require_module_manage_on_post("ADMIN_SUPPLIES");
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userEmail = (string)($_SESSION['email'] ?? '');
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$branch = strtoupper(trim((string)($_SESSION['branch'] ?? '')));
$isAdmin = function_exists('ordesk_is_admin') && ordesk_is_admin();
$isBranch = function_exists('ordesk_is_branch_user') && ordesk_is_branch_user();
$isAdminOffice = supply_is_admin_office();
$isAdl = supply_is_adl();
$isStockControl = function_exists('ordesk_is_stock_team') && ordesk_is_stock_team() && !$isAdminOffice && !$isAdl && !$isBranch;
$isRequester = $isBranch || $isStockControl;
$requesterType = $isStockControl ? 'STOCK_CONTROL' : 'BRANCH';
$requesterUnit = $isStockControl ? 'STOCK CONTROL' : $branch;
$canInventory = supply_can_manage_inventory();
$canApprove = supply_can_approve();
$canSeeSupplyPrices = $isAdminOffice;
$isAjaxRequest = ($_SERVER['REQUEST_METHOD'] === 'POST') && ((string)($_POST['ajax'] ?? '') === '1' || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

try {
    supply_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize the Admin Office Supplies module.' : supply_h($e->getMessage()));
}

function supply_flash($type, $message) {
    $_SESSION['supply_flash_' . $type] = (string)$message;
}
function supply_get_flash($type) {
    $key = 'supply_flash_' . $type;
    $message = (string)($_SESSION[$key] ?? '');
    unset($_SESSION[$key]);
    return $message;
}
function supply_redirect($mode = '', $params = []) {
    $url = 'admin_supplies.php';
    $query = [];
    if ($mode !== '') $query['mode'] = $mode;
    foreach ((array)$params as $key => $value) {
        if ($value === null || $value === '') continue;
        $query[(string)$key] = (string)$value;
    }
    if ($query) $url .= '?' . http_build_query($query);
    header('Location: ' . $url);
    exit;
}
function supply_request_row($conn, $requestId, $forUpdate = false) {
    $sql = 'SELECT * FROM office_supply_requests WHERE id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'i', $requestId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);
    return $row;
}
function supply_request_items($conn, $requestId, $forUpdate = false) {
    $sql = "SELECT ri.*, si.item_code, si.category, si.item_description, si.uom, si.threshold_qty, si.on_hand_qty, si.reserved_qty AS item_reserved_qty, si.is_accountable
            FROM office_supply_request_items ri
            INNER JOIN office_supply_items si ON si.id = ri.supply_item_id
            WHERE ri.request_id = ? ORDER BY si.category, si.item_description" . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    mysqli_stmt_bind_param($stmt, 'i', $requestId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}
function supply_num($value) {
    $n = (float)$value;
    return abs($n - round($n)) < 0.00001 ? number_format($n, 0) : number_format($n, 2);
}
function supply_money($value) {
    return $value === null || $value === '' ? 'N/A' : '₱' . number_format((float)$value, 2);
}

function supply_report_icon($name) {
    $icons = [
        'total' => '<path d="M7 3h10v4H7V3Z"></path><path d="M5 7h14v14H5V7Z"></path><path d="M9 11h6"></path><path d="M9 15h6"></path>',
        'processing' => '<path d="M12 3v3"></path><path d="M12 18v3"></path><path d="M3 12h3"></path><path d="M18 12h3"></path><path d="m5.6 5.6 2.1 2.1"></path><path d="m16.3 16.3 2.1 2.1"></path><path d="m18.4 5.6-2.1 2.1"></path><path d="m7.7 16.3-2.1 2.1"></path><circle cx="12" cy="12" r="3"></circle>',
        'ready' => '<path d="M4 5h16v14H4V5Z"></path><path d="M8 9h8"></path><path d="M8 13h5"></path><path d="m15 16 2 2 4-5"></path>',
        'release' => '<path d="M22 2 9.7 14.3"></path><path d="m22 2-7.8 20-4.5-7.7L2 9.8 22 2Z"></path>',
        'completed' => '<circle cx="12" cy="12" r="9"></circle><path d="m8 12 2.7 2.7L16.5 9"></path>',
        'stock' => '<path d="M4 7 12 3l8 4-8 4-8-4Z"></path><path d="M4 7v10l8 4 8-4V7"></path><path d="M12 11v10"></path>',
        'branch' => '<path d="M4 21V6l8-3 8 3v15"></path><path d="M8 9h2"></path><path d="M14 9h2"></path><path d="M8 13h2"></path><path d="M14 13h2"></path><path d="M10 21v-4h4v4"></path>',
        'supply' => '<rect x="4" y="5" width="16" height="14" rx="2"></rect><path d="M8 5V3h8v2"></path><path d="M8 10h8"></path><path d="M8 14h5"></path>',
        'aging' => '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
        'alert' => '<path d="M12 3 2.7 20h18.6L12 3Z"></path><path d="M12 9v5"></path><path d="M12 17h.01"></path>',
        'chart' => '<path d="M4 20V10"></path><path d="M9 20V4"></path><path d="M14 20v-7"></path><path d="M19 20V7"></path>',
        'search' => '<circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path>'
    ];
    $path = $icons[$name] ?? $icons['total'];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

function supply_report_status_label($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        'ADMIN_PENDING'=>'For Admin Office',
        'PENDING_ADL_APPROVAL'=>'Pending ADL Approval',
        'ADL_APPROVED'=>'Approved / For Processing',
        'ADL_PARTIALLY_APPROVED'=>'Partially Approved / For Processing',
        'PROCESSING'=>'Processing',
        'READY_FOR_RELEASE'=>'Ready for Release',
        'RELEASED'=>'Released / Awaiting Receipt',
        'PARTIALLY_RELEASED'=>'Partially Released',
        'COMPLETED'=>'Completed',
        'RETURNED_FOR_REVISION'=>'Returned for Revision',
        'ADL_REJECTED'=>'ADL Rejected',
        'CANCELLED'=>'Cancelled'
    ];
    return $labels[$status] ?? ucwords(strtolower(str_replace('_',' ', $status)));
}
function supply_report_status_class($status) {
    $status = strtoupper(trim((string)$status));
    if ($status === 'COMPLETED') return 'green';
    if (in_array($status, ['ADMIN_PENDING','ADL_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED'], true)) return 'purple';
    if (in_array($status, ['ADL_PARTIALLY_APPROVED','PARTIALLY_RELEASED','RETURNED_FOR_REVISION'], true)) return 'orange';
    if (in_array($status, ['ADL_REJECTED','CANCELLED'], true)) return 'red';
    return '';
}

// PATCH V2 356: Plain-language progress copy for Stock Control direct supply requests.
function supply_stock_control_progress_message($status) {
    $status = strtoupper(trim((string)$status));
    $messages = [
        'ADMIN_PENDING' => 'Admin Office received this request and it is waiting to be processed.',
        'PROCESSING' => 'Admin Office is preparing the requested supplies.',
        'READY_FOR_RELEASE' => 'The requested supplies are prepared and ready for release.',
        'RELEASED' => 'Supplies were released. Stock Control can confirm receipt below.',
        'PARTIALLY_RELEASED' => 'Part of the request was released. Review the released quantities and confirm receipt when received.',
        'COMPLETED' => 'Stock Control confirmed receipt. This request is completed.',
        'CANCELLED' => 'This request was cancelled.',
    ];
    return $messages[$status] ?? supply_report_status_label($status);
}
function supply_mode_default($isRequester, $isAdl, $isAdminOffice) {
    if ($isRequester) return 'request';
    if ($isAdl) return 'approvals';
    if ($isAdminOffice) return 'inventory';
    return 'requests';
}

function supply_movement_filter_state() {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01');
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d');
    if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }
    $flow = strtolower(trim((string)($_GET['flow'] ?? 'all')));
    if (!in_array($flow, ['all','in','out','adjustments'], true)) $flow = 'all';
    $itemId = max(0, intval($_GET['item_id'] ?? 0));
    $category = trim((string)($_GET['movement_category'] ?? ''));
    if (strlen($category) > 100) $category = substr($category, 0, 100);
    $branch = strtoupper(trim((string)($_GET['movement_branch'] ?? '')));
    if (strlen($branch) > 30) $branch = substr($branch, 0, 30);
    $user = trim((string)($_GET['movement_user'] ?? ''));
    if (strlen($user) > 180) $user = substr($user, 0, 180);
    $q = trim((string)($_GET['movement_q'] ?? ''));
    if (strlen($q) > 100) $q = substr($q, 0, 100);
    $dest = trim((string)($_GET['movement_dest'] ?? ''));
    if (strlen($dest) > 100) $dest = substr($dest, 0, 100);
    return ['from'=>$from,'to'=>$to,'flow'=>$flow,'item_id'=>$itemId,'category'=>$category,'branch'=>$branch,'user'=>$user,'q'=>$q,'dest'=>$dest];
}

/* supply_movement_dest_sql() and supply_movement_where_sql() live in helpers/admin_supplies.php (shared with inventory.php). */

function supply_movement_flow($before, $after) {
    $delta = (float)$after - (float)$before;
    if ($delta > 0.000001) return 'IN';
    if ($delta < -0.000001) return 'OUT';
    return 'SYSTEM';
}

function supply_movement_type_label($type) {
    $labels = [
        'STOCK_IN'=>'Stock In','ADJUSTMENT_ADD'=>'Adjustment In','ADJUSTMENT_DEDUCT'=>'Adjustment Out',
        'RELEASE'=>'Branch Release','RESERVE'=>'Stock Reservation','MERGE_IN'=>'Merge In','MERGE_OUT'=>'Merge Out',
        'REVERSAL_IN'=>'Reversal In','REVERSAL_OUT'=>'Reversal Out'
    ];
    $type = strtoupper((string)$type);
    return $labels[$type] ?? ucwords(strtolower(str_replace('_',' ',$type)));
}

function supply_item_snapshot($item) {
    if (!$item) return null;
    return [
        'item_code'=>(string)($item['item_code'] ?? ''),
        'category'=>(string)($item['category'] ?? ''),
        'item_description'=>(string)($item['item_description'] ?? ''),
        'uom'=>(string)($item['uom'] ?? ''),
        'unit_price'=>(array_key_exists('unit_price', $item) && $item['unit_price'] !== null ? (float)$item['unit_price'] : null),
        'threshold_qty'=>(float)($item['threshold_qty'] ?? 0),
        'target_stock_qty'=>(float)($item['target_stock_qty'] ?? 0),
        'is_accountable'=>(int)($item['is_accountable'] ?? 0),
        'preferred_supplier'=>(string)($item['preferred_supplier'] ?? ''),
        'search_aliases'=>(string)($item['search_aliases'] ?? ''),
        'item_photo_path'=>(string)($item['item_photo_path'] ?? ''),
        'is_active'=>(int)($item['is_active'] ?? 0),
        'merged_into_item_id'=>intval($item['merged_into_item_id'] ?? 0),
    ];
}
function supply_load_item($conn, $itemId, $forUpdate = false) {
    $sql = "SELECT *, GREATEST(on_hand_qty-reserved_qty,0) AS available_qty FROM office_supply_items WHERE id=? LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'i', $itemId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);
    return $row;
}
function supply_save_item_photo($file, $existingPath = '') {
    if (!$file || intval($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $existingPath;
    $validated = ordesk_validate_uploaded_file($file['tmp_name'], $file['name'], $file['size'], $file['error'], 'Supply photo', 3 * 1024 * 1024);
    if (!$validated || !in_array($validated['extension'], ['jpg','jpeg','png','webp'], true)) throw new Exception('Supply photo must be JPG, PNG, or WEBP.');
    $dir = __DIR__ . '/uploads/admin_supplies/items';
    ordesk_ensure_upload_dir($dir);
    $name = 'supply_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $validated['extension'];
    $target = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $target)) throw new Exception('Unable to save the supply photo.');
    return 'uploads/admin_supplies/items/' . $name;
}
function supply_similar_items($conn, $description, $excludeId = 0) {
    $normalized = supply_normalize_master_name($description);
    if ($normalized === '') return [];
    $result = mysqli_query($conn, "SELECT id,item_code,item_description,category FROM office_supply_items ORDER BY item_description");
    $matches = [];
    if ($result) while ($row = mysqli_fetch_assoc($result)) {
        if (intval($row['id']) === intval($excludeId)) continue;
        $candidate = supply_normalize_master_name($row['item_description']);
        if ($candidate === '') continue;
        $percent = 0.0;
        similar_text($normalized, $candidate, $percent);
        if ($percent >= 82 || strpos($candidate, $normalized) !== false || strpos($normalized, $candidate) !== false) {
            $matches[] = ['id'=>intval($row['id']),'item_code'=>$row['item_code'],'item_description'=>$row['item_description'],'category'=>$row['category'],'similarity'=>round($percent,1)];
            if (count($matches) >= 5) break;
        }
    }
    return $matches;
}
function supply_inventory_ajax_payload($conn, $itemId) {
    $item = supply_load_item($conn, $itemId, false);
    if (!$item) throw new Exception('Updated supply item was not found.');

    $available = max(0, (float)$item['on_hand_qty'] - (float)$item['reserved_qty']);
    $threshold = (float)$item['threshold_qty'];
    $status = intval($item['is_active']) !== 1 ? 'Inactive' : ($available <= 0 ? 'Out of Stock' : ($available <= $threshold ? 'Low Stock' : 'Normal'));
    $statusClass = intval($item['is_active']) !== 1 ? 'gray' : ($available <= 0 ? 'red' : ($available <= $threshold ? 'orange' : 'green'));
    $rowClass = intval($item['is_active']) !== 1 ? 'inactive' : ($available <= 0 ? 'out' : ($available <= $threshold ? 'low' : ''));

    $history = [];
    $stmt = mysqli_prepare($conn, "SELECT movement_type, quantity, before_on_hand, after_on_hand, reference_no, reason, performed_by_email, created_at FROM office_supply_movements WHERE supply_item_id = ? ORDER BY created_at DESC, id DESC LIMIT 5");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $itemId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) while ($row = mysqli_fetch_assoc($result)) {
            $createdTs = strtotime((string)$row['created_at']);
            $history[] = [
                'movement_type'=>(string)$row['movement_type'],'quantity'=>(float)$row['quantity'],
                'before_on_hand'=>(float)$row['before_on_hand'],'after_on_hand'=>(float)$row['after_on_hand'],
                'reference_no'=>(string)($row['reference_no'] ?? ''),'reason'=>(string)($row['reason'] ?? ''),
                'performed_by_email'=>(string)($row['performed_by_email'] ?? ''),
                'created_at'=>$createdTs ? date('M j, Y g:i A', $createdTs) : (string)$row['created_at'],
            ];
        }
        mysqli_stmt_close($stmt);
    }

    $changes = [];
    $stmt = mysqli_prepare($conn, "SELECT change_action, notes, changed_by_email, changed_at FROM office_supply_item_changes WHERE supply_item_id=? ORDER BY changed_at DESC,id DESC LIMIT 10");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $itemId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) while ($row = mysqli_fetch_assoc($result)) {
            $ts = strtotime((string)$row['changed_at']);
            $changes[] = ['action'=>(string)$row['change_action'],'notes'=>(string)($row['notes'] ?? ''),'email'=>(string)($row['changed_by_email'] ?? ''),'created_at'=>$ts?date('M j, Y g:i A',$ts):(string)$row['changed_at']];
        }
        mysqli_stmt_close($stmt);
    }

    $summary = ['total_items'=>0,'active_count'=>0,'inactive_count'=>0,'low_count'=>0,'out_count'=>0];
    $summaryResult = mysqli_query($conn, "SELECT COUNT(*) total_items, SUM(is_active=1) active_count, SUM(is_active=0) inactive_count, SUM(CASE WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=0 THEN 1 ELSE 0 END) out_count, SUM(CASE WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)>0 AND GREATEST(on_hand_qty-reserved_qty,0)<=threshold_qty THEN 1 ELSE 0 END) low_count FROM office_supply_items");
    if ($summaryResult && ($summaryRow = mysqli_fetch_assoc($summaryResult))) {
        foreach ($summary as $key=>$value) $summary[$key] = intval($summaryRow[$key] ?? 0);
    }

    $itemPayload = [
        'id'=>intval($item['id']),'item_code'=>(string)$item['item_code'],'category'=>(string)$item['category'],
        'item_description'=>(string)$item['item_description'],'uom'=>(string)$item['uom'],
        'on_hand'=>(float)$item['on_hand_qty'],'reserved'=>(float)$item['reserved_qty'],'available'=>$available,
        'threshold'=>$threshold,'target_stock'=>(float)($item['target_stock_qty'] ?? 0),
        'preferred_supplier'=>(string)($item['preferred_supplier'] ?? ''),'search_aliases'=>(string)($item['search_aliases'] ?? ''),
        'photo_path'=>(string)($item['item_photo_path'] ?? ''),'is_accountable'=>intval($item['is_accountable']),
        'is_active'=>intval($item['is_active']),'merged_into_item_id'=>intval($item['merged_into_item_id'] ?? 0),
        'status'=>$status,'status_class'=>$statusClass,'row_class'=>$rowClass,
    ];
    if (supply_is_admin_office()) {
        $itemPayload['unit_price'] = $item['unit_price'] === null ? null : (float)$item['unit_price'];
    }
    return [
        'item'=>$itemPayload,
        'history'=>$history,'changes'=>$changes,'summary'=>$summary,
    ];
}

function supply_json_exit($success, $message, $payload = [], $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(array_merge(['success'=>(bool)$success,'message'=>(string)$message], $payload), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($isRequester || $isAdl) throw new Exception('Supply Requests are retired. Use Monthly Supplies.');
        if ($action === 'create_request') {
            if (!$isRequester || $requesterUnit === '') throw new Exception('Only a valid Branch or Stock Control account can create a supply request.');
            $purpose = trim((string)($_POST['purpose'] ?? ''));
            $dateNeeded = trim((string)($_POST['date_needed'] ?? ''));
            $itemIds = (array)($_POST['item_id'] ?? []);
            $quantities = (array)($_POST['quantity'] ?? []);
            $usageReasons = (array)($_POST['usage_reason'] ?? []);
            $assignedTo = (array)($_POST['assigned_to'] ?? []);
            $revisionOfRequestId = intval($_POST['revision_of_request_id'] ?? 0);
            if ($purpose === '') throw new Exception('Purpose / justification is required.');
            if ($dateNeeded !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateNeeded)) throw new Exception('Invalid date needed.');
            if ($isStockControl && $revisionOfRequestId > 0) throw new Exception('Stock Control direct requests do not use the ADL revision flow.');

            $normalized = [];
            foreach ($itemIds as $index => $rawId) {
                $itemId = intval($rawId);
                $qty = (float)($quantities[$index] ?? 0);
                if ($itemId <= 0 || $qty <= 0) continue;
                if (!isset($normalized[$itemId])) {
                    $normalized[$itemId] = [
                        'qty' => 0,
                        'usage_reason' => trim((string)($usageReasons[$index] ?? '')),
                        'assigned_to' => trim((string)($assignedTo[$index] ?? ''))
                    ];
                }
                $normalized[$itemId]['qty'] += $qty;
            }
            if (!$normalized) throw new Exception('Add at least one supply item with a valid quantity.');

            mysqli_begin_transaction($conn);
            if ($revisionOfRequestId > 0) {
                $originalRequest = supply_request_row($conn, $revisionOfRequestId, true);
                if (!$isBranch || !$originalRequest || strtoupper((string)$originalRequest['branch']) !== $branch || strtoupper((string)$originalRequest['status']) !== 'ADL_REJECTED') {
                    throw new Exception('The declined request is no longer available for revision.');
                }
                $stmt = mysqli_prepare($conn, "SELECT id,request_no FROM office_supply_requests WHERE revision_of_request_id=? LIMIT 1 FOR UPDATE");
                if (!$stmt) throw new Exception('Unable to verify the revised request history.');
                mysqli_stmt_bind_param($stmt, 'i', $revisionOfRequestId);
                mysqli_stmt_execute($stmt);
                $revisionResult = mysqli_stmt_get_result($stmt);
                $existingRevision = $revisionResult ? mysqli_fetch_assoc($revisionResult) : null;
                mysqli_stmt_close($stmt);
                if ($existingRevision) throw new Exception('A revised request already exists: ' . $existingRevision['request_no'] . '.');
            }
            $validItems = [];
            $idList = implode(',', array_map('intval', array_keys($normalized)));
            $result = mysqli_query($conn, "SELECT id, item_description, is_accountable, GREATEST(on_hand_qty-reserved_qty,0) AS available_qty FROM office_supply_items WHERE is_active = 1 AND id IN ({$idList}) FOR UPDATE");
            if ($result) while ($row = mysqli_fetch_assoc($result)) $validItems[intval($row['id'])] = $row;
            if (count($validItems) !== count($normalized)) throw new Exception('One or more selected supplies are no longer available.');
            foreach ($normalized as $itemId => $values) {
                if ((float)($validItems[$itemId]['available_qty'] ?? 0) < (float)$values['qty']) {
                    throw new Exception('One or more requested items are no longer available in the requested quantity. Please update your request.');
                }
                if (intval($validItems[$itemId]['is_accountable'] ?? 0) === 1) {
                    if ($values['usage_reason'] === '' || $values['assigned_to'] === '') {
                        throw new Exception($validItems[$itemId]['item_description'] . ' is accountable. Reason and assigned employee are required.');
                    }
                }
            }

            $requestNo = supply_request_no($conn);
            $initialStatus = $isStockControl ? 'ADMIN_PENDING' : 'PENDING_ADL_APPROVAL';
            $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_requests (request_no, branch, requester_type, purpose, date_needed, status, requested_by, requested_by_email, revision_of_request_id) VALUES (?, ?, ?, ?, NULLIF(?, ''), ?, ?, ?, NULLIF(?, 0))");
            if (!$stmt) throw new Exception('Unable to prepare supply request.');
            mysqli_stmt_bind_param($stmt, 'ssssssisi', $requestNo, $requesterUnit, $requesterType, $purpose, $dateNeeded, $initialStatus, $userId, $userEmail, $revisionOfRequestId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save supply request.');
            $requestId = intval(mysqli_insert_id($conn));
            mysqli_stmt_close($stmt);

            $itemStmt = mysqli_prepare($conn, "INSERT INTO office_supply_request_items (request_id, supply_item_id, requested_qty, approved_qty, usage_reason, assigned_to) VALUES (?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''))");
            if (!$itemStmt) throw new Exception('Unable to prepare request items.');
            foreach ($normalized as $itemId => $values) {
                $qty = (float)$values['qty'];
                $approvedQty = $isStockControl ? $qty : 0.0;
                $usage = $values['usage_reason'];
                $assigned = $values['assigned_to'];
                mysqli_stmt_bind_param($itemStmt, 'iiddss', $requestId, $itemId, $qty, $approvedQty, $usage, $assigned);
                if (!mysqli_stmt_execute($itemStmt)) throw new Exception('Unable to save a requested supply item.');
            }
            mysqli_stmt_close($itemStmt);
            mysqli_commit($conn);

            if ($isStockControl) {
                supply_log_activity($conn, 'CREATE_REQUEST', $requestNo, 'Stock Control submitted ' . count($normalized) . ' supply item(s) directly to Admin Office for processing.');
                supply_flash('success', 'Supply request sent directly to Admin Office: ' . $requestNo);
            } else {
                supply_log_activity($conn, 'CREATE_REQUEST', $requestNo, $branch . ' submitted ' . count($normalized) . ' supply item(s) for mandatory ADL approval.' . ($revisionOfRequestId > 0 ? ' Revised from request ID ' . $revisionOfRequestId . '.' : ''));
                try {
                    $telegramResult = telegramAdlNotifyRequest($conn, $requestId);
                    if (empty($telegramResult['ok'])) error_log('ORDESK ADL Telegram notification failed for ' . $requestNo . ': ' . (string)($telegramResult['message'] ?? 'Unknown error'));
                } catch (Throwable $telegramError) {
                    error_log('ORDESK ADL Telegram notification exception for ' . $requestNo . ': ' . $telegramError->getMessage());
                }
                supply_flash('success', 'Supply request submitted to ADL: ' . $requestNo);
            }
            supply_redirect('request', ['view'=>'requests']);
        }

        if ($action === 'adl_decision') {
            if (!$canApprove) throw new Exception('Only ADL or System Admin can approve supply requests.');
            $requestId = intval($_POST['request_id'] ?? 0);
            $decision = strtoupper(trim((string)($_POST['decision'] ?? '')));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($decision === 'REJECT') $decision = 'DECLINE';
            if (!in_array($decision, ['APPROVE','DECLINE'], true)) throw new Exception('Choose Approve or Decline.');
            if ($decision === 'APPROVE') $notes = '';
            if ($decision === 'DECLINE' && $notes === '') throw new Exception('Decline reason is required.');
            $actor = ['id'=>$userId,'email'=>$userEmail,'role'=>$role,'department'=>$department,'branch'=>$branch];
            $decisionResult = telegramAdlApplyDecision($conn, $requestId, $decision, $notes, $actor, 'ORDESK');
            if (empty($decisionResult['ok'])) throw new Exception((string)($decisionResult['message'] ?? 'Unable to save ADL decision.'));
            $requestNo = (string)($decisionResult['request']['request_no'] ?? '');
            supply_flash('success', $decision === 'APPROVE' ? 'Request approved and sent to Admin Office: ' . $requestNo : 'Request declined. The Branch can now view the ADL note: ' . $requestNo);
            supply_redirect('approvals');
        }

        if ($action === 'resubmit_request') {
            if (!$isBranch) throw new Exception('Only the requesting Branch can resubmit.');
            $requestId = intval($_POST['request_id'] ?? 0);
            $purpose = trim((string)($_POST['purpose'] ?? ''));
            $dateNeeded = trim((string)($_POST['date_needed'] ?? ''));
            $requestItemIds = (array)($_POST['request_item_id'] ?? []);
            $revisedQuantities = (array)($_POST['revised_quantity'] ?? []);
            if ($purpose === '') throw new Exception('Purpose / justification is required.');
            mysqli_begin_transaction($conn);
            $request = supply_request_row($conn, $requestId, true);
            if (!$request || strtoupper($request['branch']) !== $branch || strtoupper($request['status']) !== 'RETURNED_FOR_REVISION') throw new Exception('This request is not available for revision.');
            $validCount = 0;
            $qtyStmt = mysqli_prepare($conn, "UPDATE office_supply_request_items SET requested_qty = ?, approved_qty = 0, reserved_qty = 0, released_qty = 0, received_qty = 0, adl_decision = NULL, adl_decision_reason = NULL, adl_action_by = NULL, adl_action_email = NULL, adl_action_at = NULL, adl_action_source = NULL WHERE id = ? AND request_id = ?");
            if (!$qtyStmt) throw new Exception('Unable to prepare revised quantities.');
            foreach ($requestItemIds as $index => $rawItemId) {
                $requestItemId = intval($rawItemId);
                $qty = (float)($revisedQuantities[$index] ?? 0);
                if ($requestItemId <= 0 || $qty <= 0) throw new Exception('Every revised item quantity must be greater than zero.');
                mysqli_stmt_bind_param($qtyStmt, 'dii', $qty, $requestItemId, $requestId);
                if (!mysqli_stmt_execute($qtyStmt) || mysqli_stmt_affected_rows($qtyStmt) < 0) throw new Exception('Unable to update a revised quantity.');
                $validCount++;
            }
            mysqli_stmt_close($qtyStmt);
            if ($validCount === 0) throw new Exception('No request item quantities were submitted for revision.');
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET purpose = ?, date_needed = NULLIF(?, ''), status = 'PENDING_ADL_APPROVAL', adl_action_by = NULL, adl_action_email = NULL, adl_notes = NULL, adl_action_at = NULL, adl_action_source = NULL WHERE id = ? AND branch = ? AND status = 'RETURNED_FOR_REVISION'");
            mysqli_stmt_bind_param($stmt, 'ssis', $purpose, $dateNeeded, $requestId, $branch);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Unable to resubmit this request.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            supply_log_activity($conn, 'RESUBMIT_REQUEST', $request['request_no'] ?? '', $branch . ' revised quantities and resubmitted the request to ADL.');
            supply_flash('success', 'Request revisions submitted to ADL.');
            supply_redirect('request');
        }

        if ($action === 'cancel_request') {
            if (!$isRequester) throw new Exception('Only the requester can cancel this supply request.');
            $requestId = intval($_POST['request_id'] ?? 0);
            $request = supply_request_row($conn, $requestId, false);
            $requestType = strtoupper(trim((string)($request['requester_type'] ?? 'BRANCH')));
            $owned = $isBranch
                ? ($request && $requestType === 'BRANCH' && strtoupper((string)$request['branch']) === $branch)
                : ($request && $requestType === 'STOCK_CONTROL' && intval($request['requested_by'] ?? 0) === $userId);
            if (!$owned) throw new Exception('This supply request does not belong to your account.');
            $allowedCancel = $isStockControl ? ['ADMIN_PENDING'] : ['PENDING_ADL_APPROVAL','RETURNED_FOR_REVISION'];
            if (!in_array(strtoupper((string)$request['status']), $allowedCancel, true)) throw new Exception('Request can no longer be cancelled.');
            $currentStatus = strtoupper((string)$request['status']);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET status = 'CANCELLED' WHERE id = ? AND status = ?");
            mysqli_stmt_bind_param($stmt, 'is', $requestId, $currentStatus);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Request can no longer be cancelled.');
            mysqli_stmt_close($stmt);
            if ($isBranch) {
                telegramAdlClearPendingByRequest($conn, $requestId);
                telegramAdlRefreshRequestMessages($conn, $requestId);
            }
            supply_flash('success', 'Supply request cancelled.');
            supply_redirect('request', ['view'=>'requests']);
        }

        if ($action === 'prepare_request') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can prepare approved requests.');
            $requestId = intval($_POST['request_id'] ?? 0);
            $adminNotes = trim((string)($_POST['admin_notes'] ?? ''));
            mysqli_begin_transaction($conn);
            $request = supply_request_row($conn, $requestId, true);
            $requestStatus = strtoupper((string)($request['status'] ?? ''));
            $requestType = strtoupper(trim((string)($request['requester_type'] ?? 'BRANCH')));
            if (!$request || !in_array($requestStatus, ['ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE'], true)) throw new Exception('This request is not ready for Admin Office preparation.');
            if ($requestStatus === 'ADMIN_PENDING' && $requestType !== 'STOCK_CONTROL') throw new Exception('Branch supply requests still require ADL approval before Admin Office processing.');
            $items = supply_request_items($conn, $requestId, true);
            if (!$items) throw new Exception('No request items found.');
            $totalReserved = 0; $shortCount = 0;
            foreach ($items as $item) {
                $already = (float)$item['reserved_qty'];
                $approved = (float)$item['approved_qty'];
                $onHand = (float)$item['on_hand_qty'];
                $itemReserved = (float)$item['item_reserved_qty'];
                $available = max(0, $onHand - $itemReserved);
                $needed = max(0, $approved - $already);
                $reserve = min($needed, $available);
                $totalReserved += $already;
                if (($already + $reserve) < $approved) $shortCount++;
                if ($reserve <= 0) continue;
                $beforeReserved = $itemReserved;
                $afterReserved = $itemReserved + $reserve;
                $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET reserved_qty = reserved_qty + ? WHERE id = ? AND (on_hand_qty - reserved_qty) >= ?");
                mysqli_stmt_bind_param($stmt, 'did', $reserve, $item['supply_item_id'], $reserve);
                if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Stock changed while preparing. Please retry.');
                mysqli_stmt_close($stmt);
                $stmt = mysqli_prepare($conn, "UPDATE office_supply_request_items SET reserved_qty = reserved_qty + ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, 'di', $reserve, $item['id']);
                if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to reserve request quantity.');
                mysqli_stmt_close($stmt);
                supply_add_movement($conn, intval($item['supply_item_id']), $requestId, 'RESERVE', $reserve, $onHand, $onHand, $beforeReserved, $afterReserved, $request['request_no'], $requestType === 'STOCK_CONTROL' ? 'Reserved for direct Stock Control supply request' : 'Reserved for approved Branch request');
                $totalReserved += $reserve;
            }
            $newStatus = $totalReserved > 0 ? 'READY_FOR_RELEASE' : 'PROCESSING';
            $note = $adminNotes;
            if ($shortCount > 0) $note = trim($note . ($note !== '' ? ' | ' : '') . $shortCount . ' item(s) have insufficient available stock.');
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET status = ?, admin_processed_by = ?, admin_processed_email = ?, admin_notes = NULLIF(?, ''), prepared_at = NOW() WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'sissi', $newStatus, $userId, $userEmail, $note, $requestId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update request preparation status.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            supply_log_activity($conn, 'PREPARE_REQUEST', $request['request_no'], 'Automatic stock reservation completed. Reserved total: ' . supply_num($totalReserved));
            supply_flash($totalReserved > 0 ? 'success' : 'error', $totalReserved > 0 ? 'Approved supplies reserved automatically. Ready for release.' : 'No available stock could be reserved. Request remains Processing.');
            supply_redirect('requests');
        }

        if ($action === 'release_request') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can release supplies.');
            $requestId = intval($_POST['request_id'] ?? 0);
            mysqli_begin_transaction($conn);
            $request = supply_request_row($conn, $requestId, true);
            if (!$request || strtoupper($request['status']) !== 'READY_FOR_RELEASE') throw new Exception('Request is not ready for release.');
            $items = supply_request_items($conn, $requestId, true);
            $totalReleased = 0; $isPartial = false;
            foreach ($items as $item) {
                $reserve = (float)$item['reserved_qty'];
                $approved = (float)$item['approved_qty'];
                if ($reserve < $approved) $isPartial = true;
                if ($reserve <= 0) continue;
                $onHand = (float)$item['on_hand_qty'];
                $itemReserved = (float)$item['item_reserved_qty'];
                if ($onHand < $reserve || $itemReserved < $reserve) throw new Exception('Reserved stock is inconsistent. Please retry preparation.');
                $afterOnHand = $onHand - $reserve;
                $afterReserved = $itemReserved - $reserve;
                $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty = on_hand_qty - ?, reserved_qty = reserved_qty - ? WHERE id = ? AND on_hand_qty >= ? AND reserved_qty >= ?");
                mysqli_stmt_bind_param($stmt, 'ddidd', $reserve, $reserve, $item['supply_item_id'], $reserve, $reserve);
                if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Stock changed before release. No deduction was committed.');
                mysqli_stmt_close($stmt);
                $stmt = mysqli_prepare($conn, "UPDATE office_supply_request_items SET released_qty = ?, reserved_qty = 0 WHERE id = ?");
                mysqli_stmt_bind_param($stmt, 'di', $reserve, $item['id']);
                if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save released quantity.');
                mysqli_stmt_close($stmt);
                supply_add_movement($conn, intval($item['supply_item_id']), $requestId, 'RELEASE', $reserve, $onHand, $afterOnHand, $itemReserved, $afterReserved, $request['request_no'], 'Automatic deduction on confirmed release');
                $totalReleased += $reserve;
            }
            if ($totalReleased <= 0) throw new Exception('No reserved supplies are available to release.');
            $newStatus = $isPartial ? 'PARTIALLY_RELEASED' : 'RELEASED';
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET status = ?, admin_processed_by = ?, admin_processed_email = ?, released_at = NOW() WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'sisi', $newStatus, $userId, $userEmail, $requestId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to complete release.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            supply_log_activity($conn, 'RELEASE_REQUEST', $request['request_no'], 'Inventory deducted automatically. Released total: ' . supply_num($totalReleased) . ($isPartial ? ' / Partial fulfillment' : ' / Full fulfillment'));
            supply_flash('success', 'Supplies released and inventory deducted automatically.');
            supply_redirect('requests');
        }

        if ($action === 'receive_request') {
            if (!$isRequester) throw new Exception('Only the requesting Branch or Stock Control account can confirm receipt.');
            $requestId = intval($_POST['request_id'] ?? 0);
            $receiverName = trim((string)($_POST['receiver_name'] ?? ''));
            $receiverId = trim((string)($_POST['receiver_id_number'] ?? ''));
            if ($receiverName === '' || $receiverId === '') throw new Exception('Receiver name and employee/ID number are required.');
            mysqli_begin_transaction($conn);
            $request = supply_request_row($conn, $requestId, true);
            $requestType = strtoupper(trim((string)($request['requester_type'] ?? 'BRANCH')));
            $owned = $isBranch
                ? ($request && $requestType === 'BRANCH' && strtoupper((string)$request['branch']) === $branch)
                : ($request && $requestType === 'STOCK_CONTROL' && intval($request['requested_by'] ?? 0) === $userId);
            if (!$owned || !in_array(strtoupper((string)($request['status'] ?? '')), ['RELEASED','PARTIALLY_RELEASED'], true)) throw new Exception('This request is not available for receipt.');
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_request_items SET received_qty = released_qty WHERE request_id = ?");
            mysqli_stmt_bind_param($stmt, 'i', $requestId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to confirm received quantities.');
            mysqli_stmt_close($stmt);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_requests SET status = 'COMPLETED', receiver_name = ?, receiver_id_number = ?, received_at = NOW() WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'ssi', $receiverName, $receiverId, $requestId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to complete request.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            $receiveUnit = $isStockControl ? 'Stock Control' : $branch;
            supply_log_activity($conn, $isStockControl ? 'STOCK_CONTROL_RECEIVE' : 'BRANCH_RECEIVE', $request['request_no'], $receiveUnit . ' confirmed receipt by ' . $receiverName . ' / ID: ' . $receiverId);
            supply_flash('success', 'Supplies received and request completed.');
            supply_redirect('request', ['view'=>'requests']);
        }

        if ($action === 'save_supply_item') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can manage the supply master.');
            $itemId = intval($_POST['item_id'] ?? 0);
            $description = strtoupper(trim((string)($_POST['item_description'] ?? '')));
            $category = strtoupper(trim((string)($_POST['category'] ?? '')));
            $uom = strtoupper(trim((string)($_POST['uom'] ?? '')));
            $threshold = (float)($_POST['threshold_qty'] ?? 0);
            $targetStock = (float)($_POST['target_stock_qty'] ?? 0);
            $unitPriceInput = $canSeeSupplyPrices ? trim((string)($_POST['unit_price'] ?? '')) : '';
            $supplier = trim((string)($_POST['preferred_supplier'] ?? ''));
            $aliases = trim((string)($_POST['search_aliases'] ?? ''));
            $accountable = isset($_POST['is_accountable']) ? 1 : 0;
            $active = isset($_POST['is_active']) ? 1 : 0;
            $confirmSimilar = isset($_POST['confirm_similar']) && (string)$_POST['confirm_similar'] === '1';
            if ($description === '' || $category === '' || $uom === '') throw new Exception('Item description, category, and UOM are required.');
            if ($threshold < 0 || $targetStock < 0) throw new Exception('Threshold and target stock cannot be negative.');
            if ($canSeeSupplyPrices && $unitPriceInput !== '' && (!is_numeric($unitPriceInput) || (float)$unitPriceInput < 0)) throw new Exception('Unit price must be a valid non-negative amount or left blank for N/A.');
            if (strlen($description) > 180 || strlen($category) > 100 || strlen($uom) > 30 || strlen($supplier) > 180 || strlen($aliases) > 1000) throw new Exception('One or more supply details exceed the allowed length.');

            $stmt = mysqli_prepare($conn, "SELECT id FROM office_supply_items WHERE LOWER(item_description)=LOWER(?) AND id<>? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'si', $description, $itemId);
            mysqli_stmt_execute($stmt);
            $duplicateResult = mysqli_stmt_get_result($stmt);
            $duplicate = $duplicateResult ? mysqli_fetch_assoc($duplicateResult) : null;
            mysqli_stmt_close($stmt);
            if ($duplicate) throw new Exception('A supply item with the same description already exists.');

            $similar = supply_similar_items($conn, $description, $itemId);
            if (!$confirmSimilar && $similar) {
                if ($isAjaxRequest) supply_json_exit(false, 'Similar supply items were found. Review them before saving.', ['requires_confirmation'=>true,'similar_matches'=>$similar], 409);
                throw new Exception('Similar supply items were found. Review the existing supply master before saving.');
            }

            $oldItem = $itemId > 0 ? supply_load_item($conn, $itemId, false) : null;
            if ($itemId > 0 && !$oldItem) throw new Exception('Supply item not found.');
            if ($canSeeSupplyPrices) {
                $unitPriceDb = $unitPriceInput === '' ? '' : number_format((float)$unitPriceInput, 2, '.', '');
            } else {
                $unitPriceDb = ($oldItem && $oldItem['unit_price'] !== null) ? number_format((float)$oldItem['unit_price'], 2, '.', '') : '';
            }
            if ($oldItem && intval($oldItem['merged_into_item_id'] ?? 0) > 0) throw new Exception('A merged supply item cannot be edited.');
            if ($oldItem && intval($oldItem['is_active']) === 1 && $active === 0) {
                $usage = supply_item_open_usage($conn, $itemId);
                if ($usage['blocked']) throw new Exception('This item cannot be deactivated while it has reserved stock or active requests.');
            }

            $newPhotoPath = (string)($oldItem['item_photo_path'] ?? '');
            $uploadedPhotoPath = '';
            if (isset($_FILES['item_photo']) && intval($_FILES['item_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $uploadedPhotoPath = supply_save_item_photo($_FILES['item_photo'], $newPhotoPath);
                $newPhotoPath = $uploadedPhotoPath;
            } elseif (isset($_POST['remove_photo']) && (string)$_POST['remove_photo'] === '1') {
                $newPhotoPath = '';
            }

            mysqli_begin_transaction($conn);
            try {
                // A deactivated category cannot receive items (an item already in it may still be edited without changing category).
                $catChk = mysqli_query($conn, "SELECT is_active FROM office_supply_categories WHERE name='" . mysqli_real_escape_string($conn,$category) . "' LIMIT 1");
                $catRow = $catChk ? mysqli_fetch_row($catChk) : null;
                if ($catRow && (int)$catRow[0] === 0 && !($oldItem && strcasecmp((string)$oldItem['category'], $category) === 0)) throw new Exception('Category "' . $category . '" is deactivated. Reactivate it or choose another category.');
                mysqli_query($conn, "INSERT IGNORE INTO office_supply_categories (name,is_active,created_by) VALUES ('" . mysqli_real_escape_string($conn,$category) . "',1,{$userId})");
                mysqli_query($conn, "INSERT IGNORE INTO office_supply_uoms (name,is_active,created_by) VALUES ('" . mysqli_real_escape_string($conn,$uom) . "',1,{$userId})");
                if ($itemId > 0) {
                    $before = supply_item_snapshot($oldItem);
                    $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET category=?, item_description=?, uom=?, unit_price=NULLIF(?,''), threshold_qty=?, target_stock_qty=?, is_accountable=?, preferred_supplier=NULLIF(?,''), search_aliases=NULLIF(?,''), item_photo_path=NULLIF(?,''), is_active=? WHERE id=?");
                    mysqli_stmt_bind_param($stmt, 'ssssddisssii', $category, $description, $uom, $unitPriceDb, $threshold, $targetStock, $accountable, $supplier, $aliases, $newPhotoPath, $active, $itemId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update supply item: ' . mysqli_stmt_error($stmt));
                    mysqli_stmt_close($stmt);
                    $afterItem = supply_load_item($conn, $itemId, false);
                    supply_log_item_change($conn, $itemId, 'UPDATED', $before, supply_item_snapshot($afterItem), 'Supply master details updated.');
                    $message = $description . ' was updated.';
                } else {
                    $itemCode = supply_generate_item_code($conn);
                    $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_items (item_code,category,item_description,uom,unit_price,threshold_qty,target_stock_qty,is_accountable,preferred_supplier,search_aliases,item_photo_path,is_active,created_by) VALUES (?,?,?,?,NULLIF(?,''),?,?,?,NULLIF(?,''),NULLIF(?,''),NULLIF(?,''),?,?)");
                    mysqli_stmt_bind_param($stmt, 'sssssddisssii', $itemCode, $category, $description, $uom, $unitPriceDb, $threshold, $targetStock, $accountable, $supplier, $aliases, $newPhotoPath, $active, $userId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to add supply item: ' . mysqli_stmt_error($stmt));
                    $itemId = intval(mysqli_insert_id($conn));
                    mysqli_stmt_close($stmt);
                    $afterItem = supply_load_item($conn, $itemId, false);
                    supply_log_item_change($conn, $itemId, 'CREATED', null, supply_item_snapshot($afterItem), 'Supply item added through the Supply Master UI.');
                    $message = $description . ' was added with code ' . $itemCode . '. Use Manage Stock to record inventory.';
                }
                mysqli_commit($conn);
            } catch (Throwable $inner) {
                mysqli_rollback($conn);
                if ($uploadedPhotoPath !== '' && is_file(__DIR__ . '/' . $uploadedPhotoPath)) @unlink(__DIR__ . '/' . $uploadedPhotoPath);
                throw $inner;
            }
            if ($oldItem && $newPhotoPath !== (string)($oldItem['item_photo_path'] ?? '') && (string)($oldItem['item_photo_path'] ?? '') !== '' && is_file(__DIR__ . '/' . $oldItem['item_photo_path'])) @unlink(__DIR__ . '/' . $oldItem['item_photo_path']);
            supply_log_activity($conn, $oldItem ? 'UPDATE_SUPPLY_ITEM' : 'ADD_SUPPLY_ITEM', $afterItem['item_code'], $message);
            if ($isAjaxRequest) supply_json_exit(true, $message, supply_inventory_ajax_payload($conn, $itemId));
            supply_flash('success', $message);
            supply_redirect('inventory');
        }

        if ($action === 'toggle_supply_item') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can change supply availability.');
            $itemId = intval($_POST['item_id'] ?? 0);
            $active = intval($_POST['active'] ?? 0) === 1 ? 1 : 0;
            mysqli_begin_transaction($conn);
            $item = supply_load_item($conn, $itemId, true);
            if (!$item) throw new Exception('Supply item not found.');
            if ($active === 1 && intval($item['merged_into_item_id'] ?? 0) > 0) throw new Exception('Merged items cannot be reactivated. Use the primary supply item instead.');
            if ($active === 0) {
                $usage = supply_item_open_usage($conn, $itemId);
                if ($usage['blocked']) throw new Exception('This item cannot be deactivated while it has reserved stock or active requests.');
            }
            $before = supply_item_snapshot($item);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET is_active=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'ii', $active, $itemId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update supply status.');
            mysqli_stmt_close($stmt);
            $after = supply_load_item($conn, $itemId, false);
            supply_log_item_change($conn, $itemId, $active ? 'REACTIVATED' : 'DEACTIVATED', $before, supply_item_snapshot($after), $active ? 'Supply item reactivated.' : 'Supply item deactivated.');
            mysqli_commit($conn);
            $message = $item['item_description'] . ($active ? ' is active again.' : ' was deactivated and hidden from new Branch requests.');
            supply_log_activity($conn, $active ? 'REACTIVATE_SUPPLY_ITEM' : 'DEACTIVATE_SUPPLY_ITEM', $item['item_code'], $message);
            if ($isAjaxRequest) supply_json_exit(true, $message, supply_inventory_ajax_payload($conn, $itemId));
            supply_flash('success', $message);
            supply_redirect('inventory');
        }

        if ($action === 'bulk_supply_status') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can run bulk supply actions.');
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['item_ids'] ?? [])))));
            $active = intval($_POST['active'] ?? 0) === 1 ? 1 : 0;
            if (!$ids) throw new Exception('Select at least one supply item.');
            if (count($ids) > 100) throw new Exception('Bulk actions are limited to 100 items.');
            mysqli_begin_transaction($conn);
            foreach ($ids as $itemId) {
                $item = supply_load_item($conn, $itemId, true);
                if (!$item) throw new Exception('One selected supply item no longer exists.');
                if ($active === 1 && intval($item['merged_into_item_id'] ?? 0) > 0) throw new Exception($item['item_description'] . ' is merged and cannot be reactivated.');
                if ($active === 0) {
                    $usage = supply_item_open_usage($conn, $itemId);
                    if ($usage['blocked']) throw new Exception($item['item_description'] . ' has reserved stock or an active request. No bulk changes were saved.');
                }
                $before = supply_item_snapshot($item);
                $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET is_active=? WHERE id=?");
                mysqli_stmt_bind_param($stmt, 'ii', $active, $itemId);
                if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update a selected supply item.');
                mysqli_stmt_close($stmt);
                $after = supply_load_item($conn, $itemId, false);
                supply_log_item_change($conn, $itemId, $active ? 'BULK_REACTIVATED' : 'BULK_DEACTIVATED', $before, supply_item_snapshot($after), 'Bulk supply master action.');
            }
            mysqli_commit($conn);
            $message = count($ids) . ' supply item(s) ' . ($active ? 'reactivated.' : 'deactivated.');
            supply_log_activity($conn, $active ? 'BULK_REACTIVATE_SUPPLIES' : 'BULK_DEACTIVATE_SUPPLIES', 'SUPPLY-MASTER', $message);
            if ($isAjaxRequest) supply_json_exit(true, $message, ['reload'=>true]);
            supply_flash('success', $message);
            supply_redirect('inventory');
        }

        if ($action === 'save_supply_list') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can manage categories and UOMs.');
            $type = strtoupper(trim((string)($_POST['list_type'] ?? '')));
            $operation = strtoupper(trim((string)($_POST['operation'] ?? 'ADD')));
            $listId = intval($_POST['list_id'] ?? 0);
            $name = strtoupper(trim((string)($_POST['name'] ?? '')));
            if (!in_array($type, ['CATEGORY','UOM'], true)) throw new Exception('Invalid supply list type.');
            $table = $type === 'CATEGORY' ? 'office_supply_categories' : 'office_supply_uoms';
            $itemColumn = $type === 'CATEGORY' ? 'category' : 'uom';
            $maxLength = $type === 'CATEGORY' ? 100 : 30;
            if ($operation !== 'TOGGLE' && ($name === '' || strlen($name) > $maxLength)) throw new Exception($type . ' name is required and must fit the allowed length.');
            mysqli_begin_transaction($conn);
            if ($operation === 'ADD') {
                $stmt = mysqli_prepare($conn, "INSERT INTO {$table} (name,is_active,created_by) VALUES (?,1,?)");
                mysqli_stmt_bind_param($stmt, 'si', $name, $userId);
                if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to add ' . strtolower($type) . '. It may already exist.');
                mysqli_stmt_close($stmt);
                $message = $name . ' was added.';
            } else {
                $stmt = mysqli_prepare($conn, "SELECT * FROM {$table} WHERE id=? LIMIT 1 FOR UPDATE");
                mysqli_stmt_bind_param($stmt, 'i', $listId);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($stmt);
                if (!$row) throw new Exception($type . ' entry not found.');
                if ($operation === 'TOGGLE') {
                    $newActive = intval($row['is_active']) === 1 ? 0 : 1;
                    $stmt = mysqli_prepare($conn, "UPDATE {$table} SET is_active=? WHERE id=?");
                    mysqli_stmt_bind_param($stmt, 'ii', $newActive, $listId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update list status.');
                    mysqli_stmt_close($stmt);
                    $message = $row['name'] . ($newActive ? ' is active again.' : ' was deactivated for new item entries.');
                } elseif ($operation === 'UPDATE') {
                    $oldName = (string)$row['name'];
                    $stmt = mysqli_prepare($conn, "UPDATE {$table} SET name=? WHERE id=?");
                    mysqli_stmt_bind_param($stmt, 'si', $name, $listId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to rename ' . strtolower($type) . '. It may already exist.');
                    mysqli_stmt_close($stmt);
                    $stmt = mysqli_prepare($conn, "SELECT * FROM office_supply_items WHERE {$itemColumn}=? FOR UPDATE");
                    mysqli_stmt_bind_param($stmt, 's', $oldName);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $affected = [];
                    if ($result) while ($item = mysqli_fetch_assoc($result)) $affected[] = $item;
                    mysqli_stmt_close($stmt);
                    $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET {$itemColumn}=? WHERE {$itemColumn}=?");
                    mysqli_stmt_bind_param($stmt, 'ss', $name, $oldName);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update existing supply items.');
                    mysqli_stmt_close($stmt);
                    foreach ($affected as $oldItem) {
                        $newItem = $oldItem; $newItem[$itemColumn] = $name;
                        supply_log_item_change($conn, intval($oldItem['id']), $type . '_RENAMED', supply_item_snapshot($oldItem), supply_item_snapshot($newItem), $oldName . ' → ' . $name);
                    }
                    $message = $oldName . ' was renamed to ' . $name . ' across the supply master.';
                } else throw new Exception('Invalid list operation.');
            }
            mysqli_commit($conn);
            supply_log_activity($conn, 'SUPPLY_' . $type . '_' . $operation, 'SUPPLY-MASTER', $message);
            if ($isAjaxRequest) supply_json_exit(true, $message, ['reload'=>true]);
            supply_flash('success', $message);
            supply_redirect('inventory');
        }

        if ($action === 'merge_supply_item') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can merge duplicate supplies.');
            $sourceId = intval($_POST['source_item_id'] ?? 0);
            $targetId = intval($_POST['target_item_id'] ?? 0);
            if ($sourceId <= 0 || $targetId <= 0 || $sourceId === $targetId) throw new Exception('Select a different primary supply item.');
            mysqli_begin_transaction($conn);
            $firstId = min($sourceId,$targetId); $secondId = max($sourceId,$targetId);
            $first = supply_load_item($conn,$firstId,true); $second = supply_load_item($conn,$secondId,true);
            $source = $sourceId === $firstId ? $first : $second;
            $target = $targetId === $firstId ? $first : $second;
            if (!$source || !$target) throw new Exception('One of the selected supply items no longer exists.');
            if (intval($source['merged_into_item_id'] ?? 0) > 0) throw new Exception('The source item has already been merged.');
            if (intval($target['is_active']) !== 1 || intval($target['merged_into_item_id'] ?? 0) > 0) throw new Exception('The primary supply item must be active and not merged.');
            if (strtoupper(trim((string)$source['uom'])) !== strtoupper(trim((string)$target['uom']))) throw new Exception('Duplicate items can only be merged when they use the same UOM.');
            $usage = supply_item_open_usage($conn, $sourceId);
            if ($usage['blocked']) throw new Exception('The duplicate item cannot be merged while it has reserved stock or active requests.');
            $transferQty = (float)$source['on_hand_qty'];
            $targetBefore = (float)$target['on_hand_qty'];
            $targetAfter = $targetBefore + $transferQty;
            $sourceBefore = supply_item_snapshot($source); $targetBeforeSnapshot = supply_item_snapshot($target);
            $targetAliases = trim((string)($target['search_aliases'] ?? ''));
            $aliasParts = array_filter(array_map('trim', preg_split('/[,;\n]+/', $targetAliases)));
            $aliasParts[] = (string)$source['item_description'];
            $aliasParts = array_values(array_unique(array_map('strtoupper',$aliasParts)));
            $targetAliases = implode(', ', $aliasParts);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty=?, search_aliases=NULLIF(?, '') WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'dsi', $targetAfter, $targetAliases, $targetId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update the primary supply item.');
            mysqli_stmt_close($stmt);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty=0, is_active=0, merged_into_item_id=?, merged_at=NOW() WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'ii', $targetId, $sourceId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to archive the duplicate supply item.');
            mysqli_stmt_close($stmt);
            if ($transferQty > 0) {
                supply_add_movement($conn, $sourceId, 0, 'MERGE_OUT', $transferQty, $transferQty, 0, 0, 0, $target['item_code'], 'Inventory transferred to primary item during merge.');
                supply_add_movement($conn, $targetId, 0, 'MERGE_IN', $transferQty, $targetBefore, $targetAfter, (float)$target['reserved_qty'], (float)$target['reserved_qty'], $source['item_code'], 'Inventory transferred from duplicate item during merge.');
            }
            $sourceAfter = supply_load_item($conn,$sourceId,false); $targetAfterItem = supply_load_item($conn,$targetId,false);
            supply_log_item_change($conn,$sourceId,'MERGED_ARCHIVED',$sourceBefore,supply_item_snapshot($sourceAfter),'Merged into '.$target['item_code'].' – '.$target['item_description']);
            supply_log_item_change($conn,$targetId,'MERGE_RECEIVED',$targetBeforeSnapshot,supply_item_snapshot($targetAfterItem),'Received duplicate name and '.$transferQty.' stock from '.$source['item_code']);
            mysqli_commit($conn);
            $message = $source['item_description'] . ' was archived and merged into ' . $target['item_description'] . '. Historical records remain unchanged.';
            supply_log_activity($conn,'MERGE_SUPPLY_ITEM',$source['item_code'],$message);
            if ($isAjaxRequest) supply_json_exit(true,$message,['reload'=>true]);
            supply_flash('success',$message); supply_redirect('inventory');
        }

        if ($action === 'import_supply_master') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can import the supply master.');
            $file = $_FILES['master_file'] ?? null;
            if (!$file || intval($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new Exception('Select a valid CSV file.');
            if (intval($file['size'] ?? 0) <= 0 || intval($file['size']) > 2*1024*1024) throw new Exception('Supply master CSV must be between 1 byte and 2MB.');
            if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'csv' || !is_uploaded_file($file['tmp_name'])) throw new Exception('Only a valid CSV file is allowed.');
            $modeImport = strtoupper(trim((string)($_POST['import_mode'] ?? 'ADD_ONLY')));
            if (!in_array($modeImport,['ADD_ONLY','UPDATE_BY_CODE'],true)) throw new Exception('Invalid import mode.');
            $allowSimilar = isset($_POST['allow_similar']);
            $handle = fopen($file['tmp_name'],'rb');
            if (!$handle) throw new Exception('Unable to read the CSV file.');
            $headers = fgetcsv($handle,0,',','"','\\');
            if (!$headers) { fclose($handle); throw new Exception('The CSV file has no header row.'); }
            $map=[]; foreach($headers as $index=>$header){$key=strtolower(trim(preg_replace('/[^a-z0-9]+/i','_', (string)$header),'_'));$map[$key]=$index;}
            foreach(['item_description','category','uom'] as $required) if(!array_key_exists($required,$map)){fclose($handle);throw new Exception('Missing required CSV column: '.$required);}
            $rows=[];$line=1;$negativeLines=[];
            while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $line++;
                $hasValue = false;
                foreach ($values as $csvValue) { if (trim((string)$csvValue) !== '') { $hasValue = true; break; } }
                if (!$hasValue) continue;
                if (count($rows) >= 1000) { fclose($handle); throw new Exception('Import is limited to 1,000 supply items.'); }
                $get=function($key)use($map,$values){return array_key_exists($key,$map)?trim((string)($values[$map[$key]]??'')):'';};
                $row=['line'=>$line,'item_code'=>strtoupper($get('item_code')),'item_description'=>strtoupper($get('item_description')),'category'=>strtoupper($get('category')),'uom'=>strtoupper($get('uom')),'threshold_qty'=>(float)$get('threshold_qty'),'target_stock_qty'=>(float)$get('target_stock_qty'),'preferred_supplier'=>$get('preferred_supplier'),'search_aliases'=>$get('search_aliases'),'is_accountable'=>in_array(strtolower($get('is_accountable')),['1','yes','true','y'],true)?1:0,'is_active'=>!in_array(strtolower($get('is_active')),['0','no','false','n','inactive'],true)?1:0];
                if($row['item_description']===''||$row['category']===''||$row['uom']==='') {fclose($handle);throw new Exception('CSV row '.$line.' is missing item description, category, or UOM.');}
                if($row['threshold_qty']<0||$row['target_stock_qty']<0){$row['threshold_qty']=max(0,$row['threshold_qty']);$row['target_stock_qty']=max(0,$row['target_stock_qty']);$negativeLines[]=$line;}
                $rows[]=$row;
            }
            fclose($handle);
            if(!$rows) throw new Exception('No supply item rows were found in the CSV file.');
            mysqli_begin_transaction($conn);
            $created = 0;
            $updated = 0;
            foreach ($rows as $row) {
                $lineNo = intval($row['line']);
                $itemCode = (string)$row['item_code'];
                $itemDescription = (string)$row['item_description'];
                $category = (string)$row['category'];
                $uom = (string)$row['uom'];
                $thresholdQty = (float)$row['threshold_qty'];
                $targetStockQty = (float)$row['target_stock_qty'];
                $preferredSupplier = (string)$row['preferred_supplier'];
                $searchAliases = (string)$row['search_aliases'];
                $isAccountable = intval($row['is_accountable']);
                $isActive = intval($row['is_active']);
                if ($itemCode !== '' && !preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $itemCode)) throw new Exception('CSV row ' . $lineNo . ' has an invalid item code.');
                if (strlen($itemDescription) > 180 || strlen($category) > 100 || strlen($uom) > 30 || strlen($preferredSupplier) > 180 || strlen($searchAliases) > 1000) throw new Exception('CSV row ' . $lineNo . ' exceeds an allowed field length.');

                $existing = null;
                if ($itemCode !== '') {
                    $stmt = mysqli_prepare($conn, "SELECT * FROM office_supply_items WHERE item_code=? LIMIT 1 FOR UPDATE");
                    mysqli_stmt_bind_param($stmt, 's', $itemCode);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $existing = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($stmt);
                }
                if (!$existing) {
                    $stmt = mysqli_prepare($conn, "SELECT * FROM office_supply_items WHERE LOWER(item_description)=LOWER(?) LIMIT 1 FOR UPDATE");
                    mysqli_stmt_bind_param($stmt, 's', $itemDescription);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $nameMatch = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($stmt);
                    if ($nameMatch) throw new Exception('CSV row ' . $lineNo . ' duplicates existing item ' . $nameMatch['item_code'] . '.');
                }
                if (!$allowSimilar && !$existing && supply_similar_items($conn, $itemDescription, 0)) throw new Exception('CSV row ' . $lineNo . ' looks similar to an existing supply. Enable Allow Similar Items only after review.');

                $categorySafe = mysqli_real_escape_string($conn, $category);
                $uomSafe = mysqli_real_escape_string($conn, $uom);
                $catChk = mysqli_query($conn, "SELECT is_active FROM office_supply_categories WHERE name='{$categorySafe}' LIMIT 1");
                $catRow = $catChk ? mysqli_fetch_row($catChk) : null;
                if ($catRow && (int)$catRow[0] === 0 && !($existing && strcasecmp((string)($existing['category'] ?? ''), $category) === 0)) throw new Exception('CSV row ' . $lineNo . ': category "' . $category . '" is deactivated. Reactivate it or use another category.');
                mysqli_query($conn, "INSERT IGNORE INTO office_supply_categories (name,is_active,created_by) VALUES ('{$categorySafe}',1,{$userId})");
                mysqli_query($conn, "INSERT IGNORE INTO office_supply_uoms (name,is_active,created_by) VALUES ('{$uomSafe}',1,{$userId})");

                if ($existing) {
                    if ($modeImport !== 'UPDATE_BY_CODE') throw new Exception('CSV row ' . $lineNo . ' uses existing code ' . $itemCode . '. Select Update by Item Code or remove that row.');
                    if (intval($existing['merged_into_item_id'] ?? 0) > 0) throw new Exception('CSV row ' . $lineNo . ' targets a merged item code.');
                    if (intval($existing['is_active']) === 1 && $isActive === 0) {
                        $usage = supply_item_open_usage($conn, intval($existing['id']));
                        if ($usage['blocked']) throw new Exception('CSV row ' . $lineNo . ' cannot deactivate an item with reserved stock or active requests.');
                    }
                    $before = supply_item_snapshot($existing);
                    $existingId = intval($existing['id']);
                    $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET category=?,item_description=?,uom=?,threshold_qty=?,target_stock_qty=?,preferred_supplier=NULLIF(?,''),search_aliases=NULLIF(?,''),is_accountable=?,is_active=? WHERE id=?");
                    mysqli_stmt_bind_param($stmt, 'sssddssiii', $category, $itemDescription, $uom, $thresholdQty, $targetStockQty, $preferredSupplier, $searchAliases, $isAccountable, $isActive, $existingId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update CSV row ' . $lineNo . ': ' . mysqli_stmt_error($stmt));
                    mysqli_stmt_close($stmt);
                    $after = supply_load_item($conn, $existingId, false);
                    supply_log_item_change($conn, $existingId, 'CSV_UPDATED', $before, supply_item_snapshot($after), 'Supply master CSV import.');
                    if (supply_item_snapshot($after) != $before) $updated++; // unchanged rows are not counted, so a re-run reports 0
                } else {
                    $code = $itemCode !== '' ? $itemCode : supply_generate_item_code($conn);
                    $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,target_stock_qty,preferred_supplier,search_aliases,is_accountable,is_active,created_by) VALUES (?,?,?,?,?,?,NULLIF(?,''),NULLIF(?,''),?,?,?)");
                    mysqli_stmt_bind_param($stmt, 'ssssddssiii', $code, $category, $itemDescription, $uom, $thresholdQty, $targetStockQty, $preferredSupplier, $searchAliases, $isAccountable, $isActive, $userId);
                    if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to import CSV row ' . $lineNo . ': ' . mysqli_stmt_error($stmt));
                    $newId = intval(mysqli_insert_id($conn));
                    mysqli_stmt_close($stmt);
                    $after = supply_load_item($conn, $newId, false);
                    supply_log_item_change($conn, $newId, 'CSV_CREATED', null, supply_item_snapshot($after), 'Supply master CSV import.');
                    $created++;
                }
            }
            $flagNote = $negativeLines ? ' Negative values were set to 0 on row(s) ' . implode(', ', $negativeLines) . '.' : '';
            if (isset($_POST['preview_only'])) {
                mysqli_rollback($conn);
                $message = 'Preview only: ' . $created . ' would be added, ' . $updated . ' would be updated. Nothing was saved.' . $flagNote;
                if ($isAjaxRequest) supply_json_exit(true, $message, ['preview'=>true]);
                supply_flash('success', $message);
                header('Location: ' . (($_POST['return_to'] ?? '') === 'inventory' ? 'inventory.php?view=import' : 'admin_supplies.php?mode=inventory'));
                exit;
            }
            mysqli_commit($conn);
            $message = 'Supply master import completed: ' . $created . ' added, ' . $updated . ' updated. Stock balances were not changed.' . $flagNote;
            supply_log_activity($conn, 'IMPORT_SUPPLY_MASTER', 'SUPPLY-MASTER', $message);
            if ($isAjaxRequest) supply_json_exit(true, $message, ['reload'=>true]);
            supply_flash('success', $message);
            supply_redirect('inventory');
        }

        if ($action === 'reverse_stock_movement') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can reverse a manual stock movement.');
            $movementId = intval($_POST['movement_id'] ?? 0);
            $reversalReason = trim((string)($_POST['reversal_reason'] ?? ''));
            if ($movementId <= 0 || $reversalReason === '') throw new Exception('Movement and reversal reason are required.');

            mysqli_begin_transaction($conn);
            $stmt = mysqli_prepare($conn, "SELECT m.*, i.item_code, i.item_description, i.on_hand_qty AS current_on_hand, i.reserved_qty AS current_reserved FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id WHERE m.id=? LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new Exception('Unable to prepare movement reversal.');
            mysqli_stmt_bind_param($stmt, 'i', $movementId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $movement = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
            if (!$movement) throw new Exception('Stock movement not found.');
            if (!empty($movement['reversed_at']) || intval($movement['reversal_movement_id'] ?? 0) > 0) throw new Exception('This stock movement has already been reversed.');
            if (intval($movement['original_movement_id'] ?? 0) > 0 || in_array(strtoupper((string)$movement['movement_type']), ['REVERSAL_IN','REVERSAL_OUT'], true)) throw new Exception('A reversal entry cannot be reversed again. Use a new adjustment if another correction is needed.');
            $reversibleTypes = ['STOCK_IN','ADJUSTMENT_ADD','ADJUSTMENT_DEDUCT'];
            if (!in_array(strtoupper((string)$movement['movement_type']), $reversibleTypes, true)) throw new Exception('System-generated release, reservation, and merge movements are read-only. Use a manual adjustment with a reference for corrections.');

            $delta = (float)$movement['after_on_hand'] - (float)$movement['before_on_hand'];
            if (abs($delta) < 0.000001) throw new Exception('This movement did not change on-hand stock and cannot be reversed.');
            $before = (float)$movement['current_on_hand'];
            $reserved = (float)$movement['current_reserved'];
            $after = $before - $delta;
            if ($after < -0.000001 || $after < $reserved - 0.000001) throw new Exception('Reversal would create negative available stock or deduct reserved stock.');

            $movementItemId = intval($movement['supply_item_id']);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'di', $after, $movementItemId);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Unable to apply the reversal to inventory.');
            mysqli_stmt_close($stmt);

            $reversalType = $delta > 0 ? 'REVERSAL_OUT' : 'REVERSAL_IN';
            $reversalQty = abs($delta);
            $reference = supply_generate_movement_reference($conn, 'REV');
            $reversalMovementId = supply_add_movement($conn, intval($movement['supply_item_id']), 0, $reversalType, $reversalQty, $before, $after, $reserved, $reserved, $reference, $reversalReason, $movementId);

            $stmt = mysqli_prepare($conn, "UPDATE office_supply_movements SET reversed_at=NOW(), reversed_by=?, reversed_by_email=?, reversal_movement_id=?, reversal_reason=? WHERE id=? AND reversed_at IS NULL");
            mysqli_stmt_bind_param($stmt, 'isisi', $userId, $userEmail, $reversalMovementId, $reversalReason, $movementId);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) throw new Exception('Unable to finalize the movement reversal.');
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);

            supply_log_activity($conn, 'REVERSE_STOCK_MOVEMENT', $reference, $movement['item_description'] . ' / Original movement #' . $movementId . ' / ' . $reversalReason);
            supply_flash('success', 'Stock movement reversed successfully. Reference: ' . $reference);
            supply_redirect('movements');
        }

        if ($action === 'stock_in' || $action === 'stock_adjust') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can change inventory.');
            $itemId = intval($_POST['item_id'] ?? 0);
            $qty = (float)($_POST['quantity'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            $reference = trim((string)($_POST['reference_no'] ?? ''));
            $direction = strtoupper(trim((string)($_POST['direction'] ?? 'ADD')));
            if ($action === 'stock_in') $direction = 'ADD';
            if (!in_array($direction, ['ADD','DEDUCT'], true)) throw new Exception('Invalid stock adjustment direction.');
            $movementType = $action === 'stock_in' ? 'STOCK_IN' : ($direction === 'ADD' ? 'ADJUSTMENT_ADD' : 'ADJUSTMENT_DEDUCT');
            mysqli_begin_transaction($conn);
            [$item, $before, $after] = supply_apply_stock_change($conn, $itemId, $movementType, $qty, $reference, $reason);
            mysqli_commit($conn);
            supply_log_activity($conn, $movementType, $item['item_code'], $item['item_description'] . ': ' . supply_num($before) . ' → ' . supply_num($after) . ' / ' . $reason);
            $successMessage = $item['item_description'] . ' inventory updated automatically.';
            if ($isAjaxRequest) supply_json_exit(true, $successMessage, supply_inventory_ajax_payload($conn, $itemId));
            supply_flash('success', $successMessage);
            supply_redirect('inventory');
        }

        if ($action === 'update_item') {
            if (!$canInventory) throw new Exception('Only Admin Office or System Admin can update supply settings.');
            $itemId = intval($_POST['item_id'] ?? 0);
            $threshold = (float)($_POST['threshold_qty'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            if ($itemId <= 0 || $threshold < 0) throw new Exception('Invalid supply settings.');
            mysqli_begin_transaction($conn);
            $item = supply_load_item($conn, $itemId, true);
            if (!$item) throw new Exception('Supply item not found.');
            if ($active === 0 && intval($item['is_active']) === 1) {
                $usage = supply_item_open_usage($conn, $itemId);
                if ($usage['blocked']) throw new Exception('This item cannot be deactivated while it has reserved stock or active requests.');
            }
            $before = supply_item_snapshot($item);
            $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET threshold_qty = ?, is_active = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'dii', $threshold, $active, $itemId);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update supply settings.');
            mysqli_stmt_close($stmt);
            $after = supply_load_item($conn, $itemId, false);
            supply_log_item_change($conn, $itemId, 'LEGACY_SETTINGS_UPDATED', $before, supply_item_snapshot($after), 'Legacy settings endpoint.');
            mysqli_commit($conn);
            $successMessage = 'Supply threshold/status updated.';
            if ($isAjaxRequest) supply_json_exit(true, $successMessage, supply_inventory_ajax_payload($conn, $itemId));
            supply_flash('success', $successMessage);
            supply_redirect('inventory');
        }
    } catch (Throwable $e) {
        @mysqli_rollback($conn);
        if ($isAjaxRequest) supply_json_exit(false, $e->getMessage(), [], 422);
        supply_flash('error', $e->getMessage());
        $fallback = $action === 'reverse_stock_movement' ? 'movements' : (in_array($action, ['stock_in','stock_adjust','update_item','save_supply_item','toggle_supply_item','bulk_supply_status','save_supply_list','merge_supply_item','import_supply_master'], true) ? 'inventory' : ($isRequester ? 'request' : ($isAdl ? 'approvals' : 'requests')));
        supply_redirect($fallback);
    }
}

$mode = strtolower(trim((string)($_GET['mode'] ?? supply_mode_default($isRequester, $isAdl, $isAdminOffice))));
$allowedModes = ['request','approvals','inventory','movements','requests','reports','history'];
if (!in_array($mode, $allowedModes, true)) $mode = supply_mode_default($isRequester, $isAdl, $isAdminOffice);
/* Monthly Supplies replaced Supply Requests for Branch / Stock Control / ADL accounts. */
if ($isRequester || $isAdl) { header('Location: monthly_supplies.php'); exit; }
if ($mode === 'approvals') $mode = 'requests';
$branchView = 'catalog';
if ($isRequester && $mode === 'request') {
    $requestedView = strtolower(trim((string)($_GET['view'] ?? 'catalog')));
    $branchView = in_array($requestedView, ['catalog','requests'], true) ? $requestedView : 'catalog';
}

$revisionDraft = null;
if ($isBranch && $mode === 'request' && $branchView === 'catalog') {
    $reviseFromId = max(0, intval($_GET['revise_from'] ?? 0));
    if ($reviseFromId > 0) {
        $original = supply_request_row($conn, $reviseFromId, false);
        if ($original && strtoupper((string)$original['branch']) === $branch && strtoupper((string)$original['status']) === 'ADL_REJECTED') {
            $draftCart = [];
            foreach (supply_request_items($conn, $reviseFromId, false) as $draftItem) {
                $draftCart[(string)intval($draftItem['supply_item_id'])] = [
                    'qty'=>(float)$draftItem['requested_qty'],
                    'usage_reason'=>(string)($draftItem['usage_reason'] ?? ''),
                    'assigned_to'=>(string)($draftItem['assigned_to'] ?? '')
                ];
            }
            $revisionDraft = [
                'revision_of_request_id'=>$reviseFromId,
                'cart'=>$draftCart,
                'purpose'=>(string)$original['purpose'],
                'date_needed'=>(string)($original['date_needed'] ?? ''),
                'source_request_no'=>(string)$original['request_no'],
                'adl_note'=>(string)($original['adl_notes'] ?? '')
            ];
        }
    }
}

$movementFilters = supply_movement_filter_state();
if ($mode === 'movements' && $canInventory && in_array((string)($_GET['movement_export'] ?? ''), ['csv','excel'], true)) {
    $movementWhere = supply_movement_where_sql($conn, $movementFilters, true);
    $sql = "SELECT m.*, i.item_code, i.item_description, i.category, i.uom, r.request_no, r.branch," . supply_movement_dest_sql() . " AS dest FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$movementWhere} ORDER BY m.created_at DESC,m.id DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    $format = (string)$_GET['movement_export'];
    $filenameBase = 'stock-movements-' . $movementFilters['from'] . '-to-' . $movementFilters['to'];
    $headers = ['Date','Item Code','Item Description','Category','UOM','Movement Type','Flow','Movement Qty','IN Qty','OUT Qty','Before','After','Reference','Branch / Section','Request No','Reason','Processed By','Reversal Status'];
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
        $out = fopen('php://output','w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            $delta = (float)$row['after_on_hand']-(float)$row['before_on_hand'];
            $flow = supply_movement_flow($row['before_on_hand'],$row['after_on_hand']);
            fputcsv($out, [
                $row['created_at'],$row['item_code'],$row['item_description'],$row['category'],$row['uom'],supply_movement_type_label($row['movement_type']),$flow,(float)$row['quantity'],
                $delta>0?$delta:0,$delta<0?abs($delta):0,$row['before_on_hand'],$row['after_on_hand'],$row['reference_no'],$row['dest'],$row['request_no'],$row['reason'],$row['performed_by_email'],
                !empty($row['reversed_at'])?'REVERSED':(intval($row['original_movement_id']??0)>0?'REVERSAL ENTRY':'ACTIVE')
            ]);
        }
        fclose($out); exit;
    }
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.xls"');
    echo "<html><head><meta charset='UTF-8'></head><body><table border='1'><thead><tr>";
    foreach ($headers as $header) echo '<th>' . supply_h($header) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $delta = (float)$row['after_on_hand']-(float)$row['before_on_hand'];
        $data = [
            $row['created_at'],$row['item_code'],$row['item_description'],$row['category'],$row['uom'],supply_movement_type_label($row['movement_type']),supply_movement_flow($row['before_on_hand'],$row['after_on_hand']),(float)$row['quantity'],
            $delta>0?$delta:0,$delta<0?abs($delta):0,$row['before_on_hand'],$row['after_on_hand'],$row['reference_no'],$row['dest'],$row['request_no'],$row['reason'],$row['performed_by_email'],
            !empty($row['reversed_at'])?'REVERSED':(intval($row['original_movement_id']??0)>0?'REVERSAL ENTRY':'ACTIVE')
        ];
        echo '<tr>'; foreach ($data as $value) echo '<td>' . supply_h($value) . '</td>'; echo '</tr>';
    }
    echo '</tbody></table></body></html>'; exit;
}

if ($mode === 'inventory' && $canInventory && in_array((string)($_GET['master_export'] ?? ''), ['csv','template'], true)) {
    $templateOnly = (string)$_GET['master_export'] === 'template';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . ($templateOnly ? 'supply-master-template.csv' : 'supply-master-' . date('Y-m-d') . '.csv') . '"');
    $out = fopen('php://output','w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['item_code','item_description','category','uom','threshold_qty','target_stock_qty','preferred_supplier','search_aliases','is_accountable','is_active','on_hand_read_only','reserved_read_only']);
    if (!$templateOnly) {
        $result = mysqli_query($conn, "SELECT item_code,item_description,category,uom,threshold_qty,target_stock_qty,preferred_supplier,search_aliases,is_accountable,is_active,on_hand_qty,reserved_qty FROM office_supply_items ORDER BY category,item_description");
        if ($result) while ($row = mysqli_fetch_assoc($result)) fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

if (($mode === 'reports') && (($_GET['export'] ?? '') === 'csv') && ($canInventory || $isAdmin)) {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-01');
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
    if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }

    $exportBranch = strtoupper(trim((string)($_GET['branch'] ?? '')));
    if (strlen($exportBranch) > 30) $exportBranch = substr($exportBranch, 0, 30);
    $exportStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
    $exportAllowedStatuses = ['','ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED','COMPLETED','RETURNED_FOR_REVISION','ADL_REJECTED','CANCELLED'];
    if (!in_array($exportStatus, $exportAllowedStatuses, true)) $exportStatus = '';
    $exportSearch = trim((string)($_GET['report_q'] ?? ''));
    if (strlen($exportSearch) > 100) $exportSearch = substr($exportSearch, 0, 100);

    $fromSafe = mysqli_real_escape_string($conn, $from);
    $toSafe = mysqli_real_escape_string($conn, $to);
    $exportWhere = ["DATE(r.created_at) BETWEEN '{$fromSafe}' AND '{$toSafe}'"];
    if ($exportBranch !== '') {
        $safe = mysqli_real_escape_string($conn, $exportBranch);
        $exportWhere[] = "r.branch='{$safe}'";
    }
    if ($exportStatus !== '') {
        $safe = mysqli_real_escape_string($conn, $exportStatus);
        $exportWhere[] = "r.status='{$safe}'";
    }
    if ($exportSearch !== '') {
        $safe = mysqli_real_escape_string($conn, $exportSearch);
        $exportWhere[] = "(r.request_no LIKE '%{$safe}%' OR r.branch LIKE '%{$safe}%' OR COALESCE(r.purpose,'') LIKE '%{$safe}%' OR i.item_description LIKE '%{$safe}%')";
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="admin-supplies-release-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Request No','Branch','Item','Category','Requested','Approved','Released','Received','UOM','Purpose','Status','Requested At','Released At','Received At','ADL Approver','Admin Processor','Receiver']);

    $exportSql = "SELECT r.request_no, r.branch, i.item_description, i.category, ri.requested_qty, ri.approved_qty, ri.released_qty, ri.received_qty, i.uom, r.purpose, r.status, r.created_at, r.released_at, r.received_at, r.adl_action_email, r.admin_processed_email, r.receiver_name
                  FROM office_supply_requests r
                  INNER JOIN office_supply_request_items ri ON ri.request_id=r.id
                  INNER JOIN office_supply_items i ON i.id=ri.supply_item_id
                  WHERE " . implode(' AND ', $exportWhere) . "
                  ORDER BY r.created_at DESC, r.request_no, i.item_description";
    $result = mysqli_query($conn, $exportSql);
    if ($result) while ($row = mysqli_fetch_row($result)) fputcsv($out, $row);
    fclose($out);
    exit;
}

$items = [];
$activeItems = [];
$inventoryItems = [];
$inventoryCategories = [];
$inventorySearch = trim((string)($_GET['q'] ?? ''));
if (strlen($inventorySearch) > 100) $inventorySearch = substr($inventorySearch, 0, 100);
$inventoryCategory = trim((string)($_GET['category'] ?? ''));
if (strlen($inventoryCategory) > 100) $inventoryCategory = substr($inventoryCategory, 0, 100);
$inventoryStatus = strtolower(trim((string)($_GET['stock_status'] ?? 'all')));
if (!in_array($inventoryStatus, ['all','normal','low','out','alert'], true)) $inventoryStatus = 'all';
$inventoryItemStatus = strtolower(trim((string)($_GET['item_status'] ?? 'all')));
if (!in_array($inventoryItemStatus, ['all','active','inactive'], true)) $inventoryItemStatus = 'all';
$inventoryPage = max(1, intval($_GET['page'] ?? 1));
$inventoryPerPage = 20;
$inventoryTotalFiltered = 0;
$inventoryTotalPages = 1;
$inventoryFrom = 0;
$inventoryTo = 0;
$inventoryMovementHistory = [];
$inventoryLedger = []; // itemId => ['n'=>total movements, 'rows'=>latest 6]
$inventoryChangeHistory = [];
$inventoryClientData = [];
$supplyCategoryOptions = [];
$supplyUomOptions = [];
$supplyMergeOptions = [];

$movementRows = [];
$movementDestChips = [];
$movementItemHead = null;
$movementClientData = [];
$movementItemOptions = [];
$movementCategoryOptions = [];
$movementBranchOptions = [];
$movementUserOptions = [];
$movementPage = max(1, intval($_GET['movement_page'] ?? 1));
$movementPerPage = 100;
$movementTotal = 0;
$movementTotalPages = 1;
$movementFromRow = 0;
$movementToRow = 0;
$movementSummary = ['count'=>0,'total_in'=>0.0,'total_out'=>0.0,'adjustments'=>0,'opening'=>0.0,'ending'=>0.0];

$inventoryTotalItems = 0;
$inventoryActiveCount = 0;
$inventoryInactiveCount = 0;
$inventoryLowCount = 0;
$inventoryOutCount = 0;
$summaryResult = mysqli_query($conn, "SELECT COUNT(*) AS total_items, SUM(is_active=1) AS active_count, SUM(is_active=0) AS inactive_count, SUM(CASE WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=0 THEN 1 ELSE 0 END) AS out_count, SUM(CASE WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)>0 AND GREATEST(on_hand_qty-reserved_qty,0)<=threshold_qty THEN 1 ELSE 0 END) AS low_count FROM office_supply_items");
if ($summaryResult && ($summaryRow = mysqli_fetch_assoc($summaryResult))) {
    $inventoryTotalItems = intval($summaryRow['total_items'] ?? 0);
    $inventoryActiveCount = intval($summaryRow['active_count'] ?? 0);
    $inventoryInactiveCount = intval($summaryRow['inactive_count'] ?? 0);
    $inventoryLowCount = intval($summaryRow['low_count'] ?? 0);
    $inventoryOutCount = intval($summaryRow['out_count'] ?? 0);
}

if ($mode === 'request' && $isRequester) {
    // PATCH 353: Branch and Stock Control requesters receive only a binary availability state,
    // never Admin Office stock balances or thresholds.
    $result = mysqli_query($conn, "SELECT id,item_code,category,item_description,uom,is_accountable,search_aliases,item_photo_path,CASE WHEN (on_hand_qty-reserved_qty)>0 THEN 1 ELSE 0 END AS is_available FROM office_supply_items WHERE is_active=1 AND merged_into_item_id IS NULL ORDER BY category, item_description");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $activeItems[] = $row;
}

if ($mode === 'reports') {
    $result = mysqli_query($conn, "SELECT *, GREATEST(on_hand_qty - reserved_qty, 0) AS available_qty FROM office_supply_items ORDER BY category, item_description");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $items[] = $row;
}

if ($mode === 'inventory' && $canInventory) {
    $categoryResult = mysqli_query($conn, "SELECT DISTINCT category FROM office_supply_items WHERE category<>'' ORDER BY category");
    if ($categoryResult) while ($row = mysqli_fetch_assoc($categoryResult)) $inventoryCategories[] = (string)$row['category'];
    $categoryMasterResult = mysqli_query($conn, "SELECT id,name,is_active FROM office_supply_categories ORDER BY is_active DESC,name");
    if ($categoryMasterResult) while ($row = mysqli_fetch_assoc($categoryMasterResult)) $supplyCategoryOptions[] = $row;
    $uomMasterResult = mysqli_query($conn, "SELECT id,name,is_active FROM office_supply_uoms ORDER BY is_active DESC,name");
    if ($uomMasterResult) while ($row = mysqli_fetch_assoc($uomMasterResult)) $supplyUomOptions[] = $row;
    $mergeResult = mysqli_query($conn, "SELECT id,item_code,item_description,category FROM office_supply_items WHERE is_active=1 AND merged_into_item_id IS NULL ORDER BY item_description");
    if ($mergeResult) while ($row = mysqli_fetch_assoc($mergeResult)) $supplyMergeOptions[] = $row;

    $inventoryWhere = ['1=1'];
    if ($inventorySearch !== '') {
        $searchSafe = mysqli_real_escape_string($conn, $inventorySearch);
        $inventoryWhere[] = "(item_description LIKE '%{$searchSafe}%' OR category LIKE '%{$searchSafe}%' OR item_code LIKE '%{$searchSafe}%' OR uom LIKE '%{$searchSafe}%' OR COALESCE(search_aliases,'') LIKE '%{$searchSafe}%' OR COALESCE(preferred_supplier,'') LIKE '%{$searchSafe}%')";
    }
    if ($inventoryCategory !== '') {
        $categorySafe = mysqli_real_escape_string($conn, $inventoryCategory);
        $inventoryWhere[] = "category='{$categorySafe}'";
    }
    if ($inventoryItemStatus === 'active') {
        $inventoryWhere[] = 'is_active=1';
    } elseif ($inventoryItemStatus === 'inactive') {
        $inventoryWhere[] = 'is_active=0';
    }
    if ($inventoryStatus === 'out') {
        $inventoryWhere[] = 'is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=0';
    } elseif ($inventoryStatus === 'alert') {
        $inventoryWhere[] = 'is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=threshold_qty';
    } elseif ($inventoryStatus === 'low') {
        $inventoryWhere[] = 'is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)>0 AND GREATEST(on_hand_qty-reserved_qty,0)<=threshold_qty';
    } elseif ($inventoryStatus === 'normal') {
        $inventoryWhere[] = 'is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)>threshold_qty';
    }
    if (intval($_GET['edit'] ?? 0) > 0) $inventoryWhere = ['id=' . intval($_GET['edit'])]; // deep link from Inventory "Edit item": show that item whatever the filters/page
    $inventoryWhereSql = implode(' AND ', $inventoryWhere);
    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM office_supply_items WHERE {$inventoryWhereSql}");
    if ($countResult && ($countRow = mysqli_fetch_assoc($countResult))) $inventoryTotalFiltered = intval($countRow['total'] ?? 0);
    $inventoryTotalPages = max(1, (int)ceil($inventoryTotalFiltered / $inventoryPerPage));
    if ($inventoryPage > $inventoryTotalPages) $inventoryPage = $inventoryTotalPages;
    $inventoryOffset = ($inventoryPage - 1) * $inventoryPerPage;
    $inventoryFrom = $inventoryTotalFiltered > 0 ? $inventoryOffset + 1 : 0;
    $inventoryTo = min($inventoryOffset + $inventoryPerPage, $inventoryTotalFiltered);
    $inventorySql = "SELECT *, GREATEST(on_hand_qty-reserved_qty,0) AS available_qty FROM office_supply_items WHERE {$inventoryWhereSql} ORDER BY is_active DESC, CASE WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=0 THEN 0 WHEN is_active=1 AND GREATEST(on_hand_qty-reserved_qty,0)<=threshold_qty THEN 1 ELSE 2 END, category, item_description LIMIT {$inventoryPerPage} OFFSET {$inventoryOffset}";
    $result = mysqli_query($conn, $inventorySql);
    if ($result) while ($row = mysqli_fetch_assoc($result)) $inventoryItems[] = $row;

    if ($inventoryItems) {
        $inventoryIds = array_map(function($row){ return intval($row['id']); }, $inventoryItems);
        $inventoryIdSql = implode(',', $inventoryIds);
        $historyResult = mysqli_query($conn, "SELECT supply_item_id, movement_type, quantity, before_on_hand, after_on_hand, reference_no, reason, performed_by_email, created_at FROM office_supply_movements WHERE supply_item_id IN ({$inventoryIdSql}) ORDER BY created_at DESC, id DESC");
        if ($historyResult) {
            while ($historyRow = mysqli_fetch_assoc($historyResult)) {
                $historyItemId = intval($historyRow['supply_item_id']);
                if (!isset($inventoryMovementHistory[$historyItemId])) $inventoryMovementHistory[$historyItemId] = [];
                if (count($inventoryMovementHistory[$historyItemId]) >= 5) continue;
                $createdTs = strtotime((string)$historyRow['created_at']);
                $inventoryMovementHistory[$historyItemId][] = [
                    'movement_type' => (string)$historyRow['movement_type'],
                    'quantity' => (float)$historyRow['quantity'],
                    'before_on_hand' => (float)$historyRow['before_on_hand'],
                    'after_on_hand' => (float)$historyRow['after_on_hand'],
                    'reference_no' => (string)($historyRow['reference_no'] ?? ''),
                    'reason' => (string)($historyRow['reason'] ?? ''),
                    'performed_by_email' => (string)($historyRow['performed_by_email'] ?? ''),
                    'created_at' => $createdTs ? date('M j, Y g:i A', $createdTs) : (string)$historyRow['created_at'],
                ];
            }
        }
        $cntResult = mysqli_query($conn, "SELECT supply_item_id, COUNT(*) c FROM office_supply_movements WHERE supply_item_id IN ({$inventoryIdSql}) AND after_on_hand<>before_on_hand GROUP BY supply_item_id");
        if ($cntResult) while ($cr = mysqli_fetch_assoc($cntResult)) $inventoryLedger[intval($cr['supply_item_id'])] = ['n'=>intval($cr['c']),'rows'=>[]];
        $ledResult = mysqli_query($conn, "SELECT m.supply_item_id, m.movement_type, m.before_on_hand, m.after_on_hand, m.created_at, " . supply_movement_dest_sql() . " AS dest FROM office_supply_movements m LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE m.supply_item_id IN ({$inventoryIdSql}) AND m.after_on_hand<>m.before_on_hand ORDER BY m.created_at DESC, m.id DESC");
        if ($ledResult) while ($lr = mysqli_fetch_assoc($ledResult)) {
            $lid = intval($lr['supply_item_id']);
            if (isset($inventoryLedger[$lid]) && count($inventoryLedger[$lid]['rows']) < 6) $inventoryLedger[$lid]['rows'][] = $lr;
        }
        $changeResult = mysqli_query($conn, "SELECT supply_item_id,change_action,notes,changed_by_email,changed_at FROM office_supply_item_changes WHERE supply_item_id IN ({$inventoryIdSql}) ORDER BY changed_at DESC,id DESC");
        if ($changeResult) while ($changeRow = mysqli_fetch_assoc($changeResult)) {
            $changeItemId = intval($changeRow['supply_item_id']);
            if (!isset($inventoryChangeHistory[$changeItemId])) $inventoryChangeHistory[$changeItemId] = [];
            if (count($inventoryChangeHistory[$changeItemId]) >= 10) continue;
            $createdTs = strtotime((string)$changeRow['changed_at']);
            $inventoryChangeHistory[$changeItemId][] = ['action'=>(string)$changeRow['change_action'],'notes'=>(string)($changeRow['notes']??''),'email'=>(string)($changeRow['changed_by_email']??''),'created_at'=>$createdTs?date('M j, Y g:i A',$createdTs):(string)$changeRow['changed_at']];
        }
    }

    foreach ($inventoryItems as $inventoryItem) {
        $availableQty = max(0, (float)$inventoryItem['on_hand_qty'] - (float)$inventoryItem['reserved_qty']);
        $thresholdQty = (float)$inventoryItem['threshold_qty'];
        $inventoryClientData[intval($inventoryItem['id'])] = [
            'id' => intval($inventoryItem['id']),
            'item_code' => (string)$inventoryItem['item_code'],
            'category' => (string)$inventoryItem['category'],
            'item_description' => (string)$inventoryItem['item_description'],
            'uom' => (string)$inventoryItem['uom'],
            'on_hand' => (float)$inventoryItem['on_hand_qty'],
            'reserved' => (float)$inventoryItem['reserved_qty'],
            'available' => $availableQty,
            'threshold' => $thresholdQty,
            'target_stock' => (float)($inventoryItem['target_stock_qty'] ?? 0),
            'preferred_supplier' => (string)($inventoryItem['preferred_supplier'] ?? ''),
            'search_aliases' => (string)($inventoryItem['search_aliases'] ?? ''),
            'photo_path' => (string)($inventoryItem['item_photo_path'] ?? ''),
            'is_accountable' => intval($inventoryItem['is_accountable']),
            'merged_into_item_id' => intval($inventoryItem['merged_into_item_id'] ?? 0),
            'is_active' => intval($inventoryItem['is_active']),
            'status' => intval($inventoryItem['is_active']) !== 1 ? 'Inactive' : ($availableQty <= 0 ? 'Out of Stock' : ($availableQty <= $thresholdQty ? 'Low Stock' : 'Normal')),
            'status_class' => intval($inventoryItem['is_active']) !== 1 ? 'gray' : ($availableQty <= 0 ? 'red' : ($availableQty <= $thresholdQty ? 'orange' : 'green')),
            'row_class' => intval($inventoryItem['is_active']) !== 1 ? 'inactive' : ($availableQty <= 0 ? 'out' : ($availableQty <= $thresholdQty ? 'low' : '')),
            'history' => $inventoryMovementHistory[intval($inventoryItem['id'])] ?? [],
            'changes' => $inventoryChangeHistory[intval($inventoryItem['id'])] ?? [],
        ];
        if ($canSeeSupplyPrices) {
            $inventoryClientData[intval($inventoryItem['id'])]['unit_price'] = $inventoryItem['unit_price'] === null ? null : (float)$inventoryItem['unit_price'];
        }
    }
}

if ($mode === 'movements' && $canInventory) {
    $optionResult = mysqli_query($conn, "SELECT id,item_code,item_description,category,uom FROM office_supply_items ORDER BY item_description");
    if ($optionResult) while ($row = mysqli_fetch_assoc($optionResult)) $movementItemOptions[] = $row;
    $optionResult = mysqli_query($conn, "SELECT DISTINCT category FROM office_supply_items WHERE TRIM(category)<>'' ORDER BY category");
    if ($optionResult) while ($row = mysqli_fetch_assoc($optionResult)) $movementCategoryOptions[] = (string)$row['category'];
    $optionResult = mysqli_query($conn, "SELECT DISTINCT branch FROM office_supply_requests WHERE TRIM(branch)<>'' ORDER BY branch");
    if ($optionResult) while ($row = mysqli_fetch_assoc($optionResult)) $movementBranchOptions[] = (string)$row['branch'];
    $optionResult = mysqli_query($conn, "SELECT DISTINCT performed_by_email FROM office_supply_movements WHERE TRIM(COALESCE(performed_by_email,''))<>'' ORDER BY performed_by_email");
    if ($optionResult) while ($row = mysqli_fetch_assoc($optionResult)) $movementUserOptions[] = (string)$row['performed_by_email'];

    $movementWhere = supply_movement_where_sql($conn, $movementFilters, true);
    $movementBaseWhere = supply_movement_where_sql($conn, $movementFilters, false);
    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$movementWhere}");
    $movementTotal = $countResult && ($countRow=mysqli_fetch_assoc($countResult)) ? intval($countRow['total']??0) : 0;
    $movementTotalPages = max(1, (int)ceil($movementTotal/$movementPerPage));
    if ($movementPage > $movementTotalPages) $movementPage = $movementTotalPages;
    $movementOffset = ($movementPage-1)*$movementPerPage;
    $movementFromRow = $movementTotal > 0 ? $movementOffset+1 : 0;
    $movementToRow = min($movementOffset+$movementPerPage,$movementTotal);

    $result = mysqli_query($conn, "SELECT m.*, i.item_code,i.item_description,i.category,i.uom,r.request_no,r.branch," . supply_movement_dest_sql() . " AS dest FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$movementWhere} ORDER BY m.created_at DESC,m.id DESC LIMIT {$movementPerPage} OFFSET {$movementOffset}");
    if ($result) while ($row = mysqli_fetch_assoc($result)) {
        $delta = (float)$row['after_on_hand']-(float)$row['before_on_hand'];
        $flow = supply_movement_flow($row['before_on_hand'],$row['after_on_hand']);
        $type = strtoupper((string)$row['movement_type']);
        $canReverse = empty($row['reversed_at']) && intval($row['reversal_movement_id']??0)===0 && intval($row['original_movement_id']??0)===0 && in_array($type,['STOCK_IN','ADJUSTMENT_ADD','ADJUSTMENT_DEDUCT'],true) && abs($delta)>0.000001;
        $row['delta'] = $delta;
        $row['flow'] = $flow;
        $row['type_label'] = supply_movement_type_label($type);
        $row['can_reverse'] = $canReverse;
        $movementRows[] = $row;
        $movementClientData[intval($row['id'])] = [
            'id'=>intval($row['id']),'item_code'=>(string)$row['item_code'],'item_description'=>(string)$row['item_description'],'category'=>(string)$row['category'],'uom'=>(string)$row['uom'],
            'movement_type'=>$type,'type_label'=>$row['type_label'],'flow'=>$flow,'quantity'=>(abs($delta)>0.000001?abs($delta):(float)$row['quantity']),'before'=>(float)$row['before_on_hand'],'after'=>(float)$row['after_on_hand'],
            'reference'=>(string)($row['reference_no']??''),'branch'=>(string)($row['dest']??''),'request_no'=>(string)($row['request_no']??''),'reason'=>(string)($row['reason']??''),
            'performed_by'=>(string)($row['performed_by_email']??''),'created_at'=>(string)$row['created_at'],'reversed_at'=>(string)($row['reversed_at']??''),'reversal_reason'=>(string)($row['reversal_reason']??''),
            'is_reversal'=>intval($row['original_movement_id']??0)>0,'can_reverse'=>$canReverse
        ];
    }

    $summaryResult = mysqli_query($conn, "SELECT COUNT(*) AS movement_count, COALESCE(SUM(CASE WHEN m.after_on_hand>m.before_on_hand THEN m.after_on_hand-m.before_on_hand ELSE 0 END),0) total_in, COALESCE(SUM(CASE WHEN m.after_on_hand<m.before_on_hand THEN m.before_on_hand-m.after_on_hand ELSE 0 END),0) total_out, SUM(CASE WHEN m.movement_type LIKE 'ADJUSTMENT_%' OR m.movement_type LIKE 'REVERSAL_%' THEN 1 ELSE 0 END) adjustment_count FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$movementBaseWhere}");
    if ($summaryResult && ($summaryRow=mysqli_fetch_assoc($summaryResult))) {
        $movementSummary['count']=intval($summaryRow['movement_count']??0);
        $movementSummary['total_in']=(float)($summaryRow['total_in']??0);
        $movementSummary['total_out']=(float)($summaryRow['total_out']??0);
        $movementSummary['adjustments']=intval($summaryRow['adjustment_count']??0);
    }

    // "Where it went": units taken out in the chosen range, per branch / section (ignores the Where filter so the chips stay clickable).
    $destWhere = supply_movement_where_sql($conn, array_merge($movementFilters, ['dest'=>'']), false);
    $destResult = mysqli_query($conn, "SELECT " . supply_movement_dest_sql() . " AS dest, SUM(m.before_on_hand-m.after_on_hand) AS qty FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$destWhere} AND m.after_on_hand<m.before_on_hand GROUP BY dest HAVING dest IS NOT NULL AND dest<>'' ORDER BY qty DESC LIMIT 12");
    if ($destResult) while ($row = mysqli_fetch_assoc($destResult)) $movementDestChips[(string)$row['dest']] = (float)$row['qty'];
    $movementItemHead = null;
    if (intval($movementFilters['item_id']) > 0) {
        $headResult = mysqli_query($conn, "SELECT item_description,item_code,uom,on_hand_qty FROM office_supply_items WHERE id=" . intval($movementFilters['item_id']) . " LIMIT 1");
        if ($headResult) $movementItemHead = mysqli_fetch_assoc($headResult) ?: null;
    }

    $itemIds = [];
    $idResult = mysqli_query($conn, "SELECT DISTINCT m.supply_item_id FROM office_supply_movements m INNER JOIN office_supply_items i ON i.id=m.supply_item_id LEFT JOIN office_supply_requests r ON r.id=m.request_id WHERE {$movementBaseWhere}");
    if ($idResult) while ($row=mysqli_fetch_assoc($idResult)) $itemIds[] = intval($row['supply_item_id']);
    if ($itemIds) {
        $idSql = implode(',',array_map('intval',$itemIds));
        $fromStart = mysqli_real_escape_string($conn,$movementFilters['from'].' 00:00:00');
        $toEnd = mysqli_real_escape_string($conn,$movementFilters['to'].' 23:59:59');
        $balanceSql = "SELECT COALESCE(SUM(i.on_hand_qty-COALESCE((SELECT SUM(f.after_on_hand-f.before_on_hand) FROM office_supply_movements f WHERE f.supply_item_id=i.id AND f.created_at>='{$fromStart}'),0)),0) opening_balance, COALESCE(SUM(i.on_hand_qty-COALESCE((SELECT SUM(f.after_on_hand-f.before_on_hand) FROM office_supply_movements f WHERE f.supply_item_id=i.id AND f.created_at>'{$toEnd}'),0)),0) ending_balance FROM office_supply_items i WHERE i.id IN ({$idSql})";
        $balanceResult = mysqli_query($conn,$balanceSql);
        if ($balanceResult && ($balanceRow=mysqli_fetch_assoc($balanceResult))) {
            $movementSummary['opening']=(float)($balanceRow['opening_balance']??0);
            $movementSummary['ending']=(float)($balanceRow['ending_balance']??0);
        }
    }
}

$where = "r.status<>'TEST_EXCLUDED'";
if ($isBranch) $where .= " AND UPPER(COALESCE(r.requester_type,'BRANCH'))='BRANCH' AND r.branch='" . mysqli_real_escape_string($conn, $branch) . "'";
if ($isStockControl) $where .= " AND UPPER(COALESCE(r.requester_type,''))='STOCK_CONTROL'"; // PATCH V2 356: Stock Control requests are department-visible so the team can track progress across shifts/accounts.
$requests = [];
$result = mysqli_query($conn, "SELECT r.*, (SELECT p.request_no FROM office_supply_requests p WHERE p.id=r.revision_of_request_id LIMIT 1) AS revision_of_request_no, (SELECT c.id FROM office_supply_requests c WHERE c.revision_of_request_id=r.id LIMIT 1) AS revised_request_id, (SELECT c.request_no FROM office_supply_requests c WHERE c.revision_of_request_id=r.id LIMIT 1) AS revised_request_no, COUNT(ri.id) AS item_count, COALESCE(SUM(ri.requested_qty),0) AS total_requested, COALESCE(SUM(ri.released_qty),0) AS total_released FROM office_supply_requests r LEFT JOIN office_supply_request_items ri ON ri.request_id=r.id WHERE {$where} GROUP BY r.id ORDER BY r.updated_at DESC LIMIT 200");
if ($result) while ($row = mysqli_fetch_assoc($result)) {
    $row['items'] = supply_request_items($conn, intval($row['id']));
    $requests[] = $row;
}

$success = supply_get_flash('success');
$error = supply_get_flash('error');

$kpiPendingAdl = 0; $kpiApproved = 0; $kpiReady = 0; $kpiLow = 0; $kpiCompleted = 0; $kpiToProcess = 0; $kpiBranchAction = 0; $kpiDirectPending = 0; $kpiRequesterProcessing = 0; $kpiRequesterAction = 0;
foreach ($requests as $r) {
    $s = strtoupper($r['status']);
    if ($s === 'PENDING_ADL_APPROVAL') $kpiPendingAdl++;
    if ($s === 'ADMIN_PENDING') $kpiDirectPending++;
    if (in_array($s, ['ADL_APPROVED','ADL_PARTIALLY_APPROVED'], true)) $kpiApproved++;
    if (in_array($s, ['ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING'], true)) $kpiToProcess++;
    if (in_array($s, ['PROCESSING','READY_FOR_RELEASE'], true)) $kpiRequesterProcessing++;
    if ($s === 'READY_FOR_RELEASE') $kpiReady++;
    if ($s === 'COMPLETED') $kpiCompleted++;
    if (in_array($s, ['ADL_REJECTED','RETURNED_FOR_REVISION','RELEASED','PARTIALLY_RELEASED'], true)) $kpiBranchAction++;
    if (in_array($s, ['RELEASED','PARTIALLY_RELEASED'], true)) $kpiRequesterAction++;
}
$kpiLow = $inventoryLowCount + $inventoryOutCount;
$kpiApprovedToday = 0; $kpiDeclinedToday = 0; $kpiReleasedToday = 0;
if ($isAdl) {
    $result = mysqli_query($conn, "SELECT SUM(CASE WHEN status IN ('ADL_APPROVED','ADL_PARTIALLY_APPROVED') AND DATE(adl_action_at)=CURDATE() THEN 1 ELSE 0 END) approved_today, SUM(CASE WHEN status='ADL_REJECTED' AND DATE(adl_action_at)=CURDATE() THEN 1 ELSE 0 END) declined_today FROM office_supply_requests");
    if ($result && ($row = mysqli_fetch_assoc($result))) { $kpiApprovedToday = intval($row['approved_today'] ?? 0); $kpiDeclinedToday = intval($row['declined_today'] ?? 0); }
}
if ($canInventory) {
    $result = mysqli_query($conn, "SELECT COUNT(*) total FROM office_supply_requests WHERE released_at IS NOT NULL AND DATE(released_at)=CURDATE()");
    if ($result && ($row = mysqli_fetch_assoc($result))) $kpiReleasedToday = intval($row['total'] ?? 0);
}

$pageHeading = 'Admin Office Supplies';
$pageIntro = 'Process approved and direct Stock Control requests, manage inventory, release supplies, and keep a clear history.';
if ($isBranch) {
    $pageHeading = 'Supply Requests';
    $pageIntro = 'Request supplies and track each request from ADL review through final receipt.';
} elseif ($isStockControl) {
    $pageHeading = 'Supply Requests';
    $pageIntro = 'Request office supplies directly from Admin Office and track them through release and receipt.';
} elseif ($isAdl) {
    $pageHeading = 'Supply Approvals';
    $pageIntro = 'Review Branch supply requests and approve or decline each request with a clear decision.';
}

$reportFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-01');
$reportTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
if ($reportFrom > $reportTo) { $tmp = $reportFrom; $reportFrom = $reportTo; $reportTo = $tmp; }

$reportBranch = strtoupper(trim((string)($_GET['branch'] ?? '')));
if (strlen($reportBranch) > 30) $reportBranch = substr($reportBranch, 0, 30);

$reportStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
$reportAllowedStatuses = ['','ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED','COMPLETED','RETURNED_FOR_REVISION','ADL_REJECTED','CANCELLED'];
if (!in_array($reportStatus, $reportAllowedStatuses, true)) $reportStatus = '';

$reportSearch = trim((string)($_GET['report_q'] ?? ''));
if (strlen($reportSearch) > 100) $reportSearch = substr($reportSearch, 0, 100);

$reportPage = max(1, intval($_GET['report_page'] ?? 1));
$reportPerPage = 12;
$reportTotalRows = 0;
$reportTotalPages = 1;
$reportRowFrom = 0;
$reportRowTo = 0;

$branchSummary = [];
$mostRequested = [];
$fulfillment = [];
$unusual = [];
$reportDetailedRequests = [];
$reportRequestTotals = [
    'total_requests'=>0,
    'approved_waiting'=>0,
    'processing'=>0,
    'ready_for_release'=>0,
    'released'=>0,
    'partial_released'=>0,
    'completed_requests'=>0,
    'returned_revision'=>0,
    'rejected'=>0,
    'cancelled'=>0
];
$reportAging = ['0_2'=>0,'3_5'=>0,'6_7'=>0,'8_plus'=>0,'active'=>0];
$reportQuantityTotals = ['requested'=>0.0,'approved'=>0.0,'released'=>0.0];

if ($mode === 'reports') {
    $dateFromSafe = mysqli_real_escape_string($conn, $reportFrom);
    $dateToSafe = mysqli_real_escape_string($conn, $reportTo);

    $reportWhere = ["r.status<>'TEST_EXCLUDED'", "DATE(r.created_at) BETWEEN '{$dateFromSafe}' AND '{$dateToSafe}'"];
    if ($reportBranch !== '') {
        $safe = mysqli_real_escape_string($conn, $reportBranch);
        $reportWhere[] = "r.branch='{$safe}'";
    }
    if ($reportStatus !== '') {
        $safe = mysqli_real_escape_string($conn, $reportStatus);
        $reportWhere[] = "r.status='{$safe}'";
    }
    if ($reportSearch !== '') {
        $safe = mysqli_real_escape_string($conn, $reportSearch);
        $reportWhere[] = "(r.request_no LIKE '%{$safe}%' OR r.branch LIKE '%{$safe}%' OR COALESCE(r.purpose,'') LIKE '%{$safe}%')";
    }
    $reportWhereSql = implode(' AND ', $reportWhere);

    $result = mysqli_query($conn, "SELECT r.branch,
            COUNT(DISTINCT r.id) total_requests,
            COUNT(DISTINCT CASE WHEN r.status='COMPLETED' THEN r.id END) completed_requests,
            COALESCE(SUM(ri.released_qty),0) total_released
        FROM office_supply_requests r
        LEFT JOIN office_supply_request_items ri ON ri.request_id=r.id
        WHERE {$reportWhereSql}
        GROUP BY r.branch
        ORDER BY total_requests DESC, total_released DESC");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $branchSummary[] = $row;

    $result = mysqli_query($conn, "SELECT
            COUNT(*) total_requests,
            SUM(CASE WHEN status IN ('ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED') THEN 1 ELSE 0 END) approved_waiting,
            SUM(CASE WHEN status='PROCESSING' THEN 1 ELSE 0 END) processing,
            SUM(CASE WHEN status='READY_FOR_RELEASE' THEN 1 ELSE 0 END) ready_for_release,
            SUM(CASE WHEN status='RELEASED' THEN 1 ELSE 0 END) released,
            SUM(CASE WHEN status='PARTIALLY_RELEASED' THEN 1 ELSE 0 END) partial_released,
            SUM(CASE WHEN status='COMPLETED' THEN 1 ELSE 0 END) completed_requests,
            SUM(CASE WHEN status='RETURNED_FOR_REVISION' THEN 1 ELSE 0 END) returned_revision,
            SUM(CASE WHEN status='ADL_REJECTED' THEN 1 ELSE 0 END) rejected,
            SUM(CASE WHEN status='CANCELLED' THEN 1 ELSE 0 END) cancelled
        FROM office_supply_requests r
        WHERE {$reportWhereSql}");
    if ($result && ($row = mysqli_fetch_assoc($result))) {
        foreach ($reportRequestTotals as $key => $_) $reportRequestTotals[$key] = intval($row[$key] ?? 0);
    }

    $activeStatusSql = "'ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED'";
    $result = mysqli_query($conn, "SELECT
            SUM(CASE WHEN DATEDIFF(CURDATE(), DATE(COALESCE(r.adl_action_at,r.created_at))) BETWEEN 0 AND 2 THEN 1 ELSE 0 END) d0_2,
            SUM(CASE WHEN DATEDIFF(CURDATE(), DATE(COALESCE(r.adl_action_at,r.created_at))) BETWEEN 3 AND 5 THEN 1 ELSE 0 END) d3_5,
            SUM(CASE WHEN DATEDIFF(CURDATE(), DATE(COALESCE(r.adl_action_at,r.created_at))) BETWEEN 6 AND 7 THEN 1 ELSE 0 END) d6_7,
            SUM(CASE WHEN DATEDIFF(CURDATE(), DATE(COALESCE(r.adl_action_at,r.created_at))) >= 8 THEN 1 ELSE 0 END) d8_plus,
            COUNT(*) active
        FROM office_supply_requests r
        WHERE {$reportWhereSql} AND r.status IN ({$activeStatusSql})");
    if ($result && ($row = mysqli_fetch_assoc($result))) {
        $reportAging = [
            '0_2'=>intval($row['d0_2'] ?? 0),
            '3_5'=>intval($row['d3_5'] ?? 0),
            '6_7'=>intval($row['d6_7'] ?? 0),
            '8_plus'=>intval($row['d8_plus'] ?? 0),
            'active'=>intval($row['active'] ?? 0)
        ];
    }

    $itemWhereExtra = '';
    if ($reportSearch !== '') {
        $safe = mysqli_real_escape_string($conn, $reportSearch);
        $itemWhereExtra = " AND (i.item_description LIKE '%{$safe}%' OR i.category LIKE '%{$safe}%' OR r.request_no LIKE '%{$safe}%' OR COALESCE(r.purpose,'') LIKE '%{$safe}%')";
    }

    $result = mysqli_query($conn, "SELECT
            COALESCE(SUM(ri.requested_qty),0) requested,
            COALESCE(SUM(ri.approved_qty),0) approved,
            COALESCE(SUM(ri.released_qty),0) released
        FROM office_supply_request_items ri
        INNER JOIN office_supply_requests r ON r.id=ri.request_id
        INNER JOIN office_supply_items i ON i.id=ri.supply_item_id
        WHERE {$reportWhereSql}{$itemWhereExtra}");
    if ($result && ($row = mysqli_fetch_assoc($result))) {
        $reportQuantityTotals = [
            'requested'=>(float)($row['requested'] ?? 0),
            'approved'=>(float)($row['approved'] ?? 0),
            'released'=>(float)($row['released'] ?? 0)
        ];
    }

    $result = mysqli_query($conn, "SELECT i.item_description, i.category, i.uom,
            COUNT(DISTINCT r.id) request_frequency,
            COALESCE(SUM(ri.requested_qty),0) total_requested,
            COALESCE(SUM(ri.released_qty),0) total_released
        FROM office_supply_request_items ri
        INNER JOIN office_supply_requests r ON r.id=ri.request_id
        INNER JOIN office_supply_items i ON i.id=ri.supply_item_id
        WHERE {$reportWhereSql}{$itemWhereExtra}
        GROUP BY i.id
        ORDER BY total_requested DESC, request_frequency DESC
        LIMIT 20");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $mostRequested[] = $row;

    $result = mysqli_query($conn, "SELECT i.item_description, i.uom,
            COALESCE(SUM(ri.requested_qty),0) requested,
            COALESCE(SUM(ri.approved_qty),0) approved,
            COALESCE(SUM(ri.released_qty),0) released
        FROM office_supply_request_items ri
        INNER JOIN office_supply_requests r ON r.id=ri.request_id
        INNER JOIN office_supply_items i ON i.id=ri.supply_item_id
        WHERE {$reportWhereSql}{$itemWhereExtra}
        GROUP BY i.id
        ORDER BY (SUM(ri.requested_qty)-SUM(ri.released_qty)) DESC
        LIMIT 15");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $fulfillment[] = $row;

    $result = mysqli_query($conn, "SELECT r.request_no, r.branch, i.item_description, ri.requested_qty, i.uom, i.threshold_qty,
            (SELECT COALESCE(AVG(pri.requested_qty),0)
                FROM office_supply_request_items pri
                INNER JOIN office_supply_requests pr ON pr.id=pri.request_id
                WHERE pri.supply_item_id=ri.supply_item_id
                  AND pr.branch=r.branch
                  AND pr.id<>r.id
                  AND pr.created_at>=DATE_SUB(r.created_at, INTERVAL 90 DAY)) avg_90d,
            (SELECT MAX(pr.created_at)
                FROM office_supply_request_items pri
                INNER JOIN office_supply_requests pr ON pr.id=pri.request_id
                WHERE pri.supply_item_id=ri.supply_item_id
                  AND pr.branch=r.branch
                  AND pr.id<>r.id
                  AND pr.created_at<r.created_at) previous_request_at
        FROM office_supply_request_items ri
        INNER JOIN office_supply_requests r ON r.id=ri.request_id
        INNER JOIN office_supply_items i ON i.id=ri.supply_item_id
        WHERE {$reportWhereSql}{$itemWhereExtra}
        ORDER BY r.created_at DESC");
    if ($result) while ($row = mysqli_fetch_assoc($result)) {
        $avg = (float)$row['avg_90d'];
        $qty = (float)$row['requested_qty'];
        $threshold = (float)$row['threshold_qty'];
        $flags = [];
        if ($qty > max($threshold * 2, $avg > 0 ? $avg * 2 : 0)) $flags[] = 'Unusual quantity';
        if (!empty($row['previous_request_at']) && strtotime($row['previous_request_at']) >= strtotime('-14 days')) $flags[] = 'Repeat within 14 days';
        if ($flags) {
            $row['flags'] = implode(', ', $flags);
            $unusual[] = $row;
        }
        if (count($unusual) >= 20) break;
    }

    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM office_supply_requests r WHERE {$reportWhereSql}");
    if ($countResult && ($countRow = mysqli_fetch_assoc($countResult))) $reportTotalRows = intval($countRow['total'] ?? 0);
    $reportTotalPages = max(1, (int)ceil($reportTotalRows / $reportPerPage));
    if ($reportPage > $reportTotalPages) $reportPage = $reportTotalPages;
    $reportOffset = ($reportPage - 1) * $reportPerPage;
    $reportRowFrom = $reportTotalRows > 0 ? $reportOffset + 1 : 0;
    $reportRowTo = min($reportOffset + $reportPerPage, $reportTotalRows);

    $result = mysqli_query($conn, "SELECT r.id, r.request_no, r.branch, r.status, r.purpose, r.created_at, r.updated_at, r.released_at, r.received_at,
            COUNT(ri.id) item_count,
            COALESCE(SUM(ri.requested_qty),0) requested_qty,
            COALESCE(SUM(ri.approved_qty),0) approved_qty,
            COALESCE(SUM(ri.released_qty),0) released_qty
        FROM office_supply_requests r
        LEFT JOIN office_supply_request_items ri ON ri.request_id=r.id
        WHERE {$reportWhereSql}
        GROUP BY r.id
        ORDER BY r.created_at DESC, r.id DESC
        LIMIT {$reportPerPage} OFFSET {$reportOffset}");
    if ($result) while ($row = mysqli_fetch_assoc($result)) $reportDetailedRequests[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Office Supplies | ORDESK</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <style>
        *{box-sizing:border-box;font-family:Arial,sans-serif}body{margin:0;background:#f4f7fb;color:#15366b}.main{margin-left:260px;padding:24px}.hero,.panel{background:#fff;border:1px solid #e0e8f7;border-radius:18px;box-shadow:0 8px 24px rgba(18,61,120,.07);padding:20px;margin-bottom:18px}.hero{display:flex;justify-content:space-between;align-items:flex-start;gap:18px}.hero h1{margin:0;color:#174793;font-size:26px;line-height:1.2}.hero p{margin:7px 0 0;color:#667085;font-weight:600;font-size:13px;line-height:1.5}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.tab,.btn{border:0;border-radius:11px;padding:9px 13px;font-size:13px;font-weight:800;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px}.tab{background:#eef4ff;color:#2453a5}.tab.active,.btn-primary{background:#245ac4;color:#fff}.btn-success{background:#178a4b;color:#fff}.btn-warning{background:#d97706;color:#fff}.btn-danger{background:#c93636;color:#fff}.btn-light{background:#eef3fb;color:#254b8f}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.stat{background:#fff;border:1px solid #e0e8f7;border-radius:15px;padding:15px}.stat span{display:block;color:#6b7890;font-weight:800;font-size:12px;text-transform:uppercase}.stat strong{font-size:24px;color:#174793;display:block;margin-top:8px}.form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.form-group label{display:block;font-size:12px;font-weight:900;color:#46566f;margin-bottom:6px}input,select,textarea{width:100%;border:1px solid #ced9ea;border-radius:10px;padding:9px 10px;font-size:13px;background:#fff;color:#203b68}textarea{min-height:90px;resize:vertical}.table-wrap{overflow:auto;border:1px solid #e0e8f7;border-radius:14px}table{width:100%;border-collapse:collapse;min-width:860px}th{background:#edf4ff;color:#244e96;font-size:11px;text-transform:uppercase;text-align:left;padding:12px}td{padding:11px 12px;font-size:13px;border-bottom:1px solid #edf1f7;vertical-align:top;color:#33445f}.pill{display:inline-flex;padding:6px 9px;border-radius:999px;font-size:11px;font-weight:900}.pill.green{background:#dcf7e8;color:#13733c}.pill.orange{background:#fff0d4;color:#a45b00}.pill.blue{background:#e4efff;color:#1851a4}.pill.red{background:#ffe2e2;color:#a82121}.pill.gray{background:#edf0f5;color:#5e6879}.alert{padding:13px 15px;border-radius:12px;margin-bottom:14px;font-weight:800}.alert.success{background:#e2f8ea;color:#157541}.alert.error{background:#ffe4e4;color:#ac2424}.request-card{border:1px solid #dfe8f5;border-radius:16px;padding:16px;margin-bottom:13px;background:#fbfdff}.request-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.request-head h3{margin:0;color:#174793}.meta{color:#68768c;font-size:12px;font-weight:700;margin-top:5px}.request-items{display:grid;gap:8px;margin-top:13px}.request-item{display:grid;grid-template-columns:2fr repeat(4,minmax(90px,.7fr));gap:9px;padding:10px;background:#f3f7fd;border-radius:11px}.request-item.privacy-view{grid-template-columns:2fr repeat(3,minmax(90px,.7fr))}.request-item small{display:block;color:#718096;font-weight:800;text-transform:uppercase;font-size:10px}.request-item b{display:block;margin-top:4px}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.inline-form{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end}.inline-form .form-group{min-width:150px;flex:1}.item-row{display:grid;grid-template-columns:2fr .6fr 1fr 1fr 42px;gap:8px;align-items:end;margin-bottom:8px}.accountable-note{font-size:11px;color:#9a5b00;font-weight:800}.low{background:#fff7df}.out{background:#ffe7e7}.section-title{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}.section-title h2,.panel>h2{margin:0;color:#174793;font-size:18px;line-height:1.25}.note{background:#eef5ff;border:1px solid #d7e6ff;padding:13px;border-radius:12px;color:#315786;font-weight:700}.empty{text-align:center;padding:25px;color:#738096;font-weight:800}.two-col{display:grid;grid-template-columns:1fr 1fr;gap:16px}.inventory-toolbar{display:grid;grid-template-columns:minmax(240px,2fr) minmax(170px,1fr) minmax(160px,1fr) auto auto;gap:9px;align-items:end;margin-bottom:14px}.inventory-toolbar .form-group{min-width:0}.inventory-summary{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 12px}.summary-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid #dfe7f3;border-radius:999px;background:#f7faff;color:#46607f;font-size:12px;font-weight:800}.summary-chip strong{color:#174793}.inventory-result-line{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 10px;color:#68768c;font-size:12px;font-weight:700}.pagination{display:flex;align-items:center;justify-content:flex-end;gap:5px;flex-wrap:wrap;margin-top:14px}.page-link,.page-gap{min-width:34px;height:34px;padding:0 10px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-size:12px;font-weight:800}.page-link{background:#eef4ff;color:#2453a5;border:1px solid #dce7fa}.page-link:hover,.page-link.active{background:#245ac4;color:#fff;border-color:#245ac4}.page-link.disabled{pointer-events:none;opacity:.45}.page-gap{color:#7a8799}.inventory-table .item-name{font-size:13px;color:#173f82}.inventory-empty{padding:34px 16px;text-align:center;color:#718096;font-weight:800}.filter-note{font-size:11px;color:#7a8799;margin-top:4px}
@media(max-width:1100px){.inventory-toolbar{grid-template-columns:1fr 1fr}.inventory-toolbar .search-wide{grid-column:1/-1}}@media(max-width:980px){.main{margin-left:0;padding:16px}.grid{grid-template-columns:repeat(2,1fr)}.form-grid,.two-col{grid-template-columns:1fr}.item-row{grid-template-columns:1fr 100px}.item-row .account-field{grid-column:1/-1}.hero{flex-direction:column}.request-item,.request-item.privacy-view{grid-template-columns:1fr 1fr}}@media(max-width:560px){.inventory-toolbar{grid-template-columns:1fr}.inventory-toolbar .search-wide{grid-column:auto}.inventory-toolbar .btn{width:100%}.pagination{justify-content:center}.grid{grid-template-columns:1fr}.request-item,.request-item.privacy-view{grid-template-columns:1fr}.tabs .tab{flex:1}.item-row{grid-template-columns:1fr}.actions .btn{width:100%}}
    


        /* PATCH 228: Supply Reports UI/UX cleanup */
        .report-header-panel{padding:18px 20px}.report-heading-row{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:14px}.report-heading-row h2{margin:0;color:#174793;font-size:20px}.report-heading-row .meta{max-width:760px}.report-filter-form{display:grid;grid-template-columns:minmax(150px,.85fr) minmax(150px,.85fr) minmax(210px,1.15fr) auto auto;gap:10px;align-items:end}.report-filter-form .form-group{min-width:0}.report-filter-form .btn{min-height:38px;white-space:nowrap}.report-kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}.report-kpi-card{background:#fff;border:1px solid #e0e8f7;border-radius:16px;padding:15px 16px;display:grid;grid-template-columns:42px minmax(0,1fr);gap:12px;align-items:center;box-shadow:0 7px 20px rgba(18,61,120,.055)}.report-kpi-icon{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:#eef5ff;color:#245ac4;font-size:18px;font-weight:900}.report-kpi-icon.success{background:#e7f8ed;color:#178a4b}.report-kpi-icon.warning{background:#fff3df;color:#bd6800}.report-kpi-card span{display:block;color:#6b7890;font-size:11px;font-weight:900;text-transform:uppercase}.report-kpi-card strong{display:block;margin-top:4px;color:#174793;font-size:23px;line-height:1.1}.report-kpi-card small{display:block;margin-top:4px;color:#778398;font-size:11px;font-weight:700}.report-insights-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px}.report-insight-card{background:#fff;border:1px solid #e0e8f7;border-radius:17px;padding:16px 18px;box-shadow:0 7px 20px rgba(18,61,120,.055)}.report-card-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:9px}.report-card-head h3{margin:0;color:#174793;font-size:16px}.report-link{border:0;background:transparent;color:#245ac4;font-size:12px;font-weight:900;text-decoration:none;cursor:pointer;padding:4px 0}.report-link:hover{text-decoration:underline}.report-list{display:grid}.report-list-row{display:grid;grid-template-columns:28px minmax(0,1fr) auto;gap:10px;align-items:center;padding:9px 0;border-bottom:1px solid #edf1f7}.report-list-row:last-child{border-bottom:0}.report-rank{width:24px;height:24px;border-radius:999px;background:#eef4ff;color:#2453a5;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:900}.report-list-main{min-width:0}.report-list-main a,.report-list-main b{display:block;color:#28466f;font-size:12px;font-weight:900;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.report-list-main a:hover{color:#245ac4;text-decoration:underline}.report-list-main small{display:block;color:#7b8798;font-size:10px;font-weight:700;margin-top:2px}.report-list-value{text-align:right;color:#315786;font-size:11px;font-weight:900;white-space:nowrap}.report-list-value .pill{padding:4px 7px;font-size:9px}.report-list-extra[hidden]{display:none!important}.report-table-panel{background:#fff;border:1px solid #e0e8f7;border-radius:17px;padding:17px 18px;margin-bottom:18px;box-shadow:0 7px 20px rgba(18,61,120,.055)}.report-table-panel .report-card-head{margin-bottom:11px}.report-table-wrap{border:1px solid #e0e8f7;border-radius:13px;overflow:visible}.report-table{width:100%;min-width:0;table-layout:fixed}.report-table th{padding:10px 11px;font-size:10px}.report-table td{padding:10px 11px;font-size:12px;word-break:break-word}.report-table td.numeric,.report-table th.numeric{text-align:right}.report-table a{color:#28466f;font-weight:900;text-decoration:none}.report-table a:hover{color:#245ac4;text-decoration:underline}.report-progress-wrap{display:flex;align-items:center;gap:8px}.report-progress{height:10px;flex:1;min-width:70px;background:#edf1f6;border-radius:999px;overflow:hidden}.report-progress span{display:block;height:100%;border-radius:inherit;background:#3fa868}.report-progress.medium span{background:#d99b20}.report-progress.low span{background:#cb4d4d}.report-progress-label{min-width:45px;text-align:right;color:#315786;font-size:11px;font-weight:900}.report-empty{padding:24px 14px!important;text-align:center!important;color:#738096!important;font-weight:800}.report-help{display:flex;align-items:center;gap:8px;margin:-5px 2px 18px;color:#68768c;font-size:11px;font-weight:700}.report-help b{display:inline-flex;width:20px;height:20px;border-radius:999px;background:#eef4ff;color:#245ac4;align-items:center;justify-content:center;font-size:11px}.report-unusual-note{margin:0 0 11px;color:#68768c;font-size:11px;font-weight:700}.report-branch-col{width:34%}.report-item-col{width:38%}
        @media(max-width:1180px){.report-filter-form{grid-template-columns:1fr 1fr 1fr auto}.report-filter-form .btn-success{grid-column:1/-1;justify-self:end}.report-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:820px){.report-filter-form{grid-template-columns:1fr 1fr}.report-filter-form .form-group:nth-of-type(3){grid-column:1/-1}.report-filter-form .btn{width:100%}.report-filter-form .btn-success{grid-column:auto;justify-self:stretch}.report-insights-grid{grid-template-columns:1fr}.report-table-wrap{border:0}.report-table,.report-table tbody,.report-table tr,.report-table td{display:block;width:100%}.report-table thead{display:none}.report-table tbody{display:grid;gap:10px}.report-table tr{border:1px solid #e0e8f7;border-radius:12px;background:#fff;padding:9px 11px}.report-table td{display:grid;grid-template-columns:118px minmax(0,1fr);gap:10px;border:0;padding:6px 0;align-items:start}.report-table td:before{content:attr(data-label);color:#7a8799;font-size:9px;font-weight:900;text-transform:uppercase}.report-table td.numeric{text-align:left}.report-table td.report-empty{display:block}.report-table td.report-empty:before{display:none}.report-progress-wrap{max-width:310px}.report-help{margin-top:0}}
        @media(max-width:560px){.report-filter-form{grid-template-columns:1fr}.report-filter-form .form-group:nth-of-type(3){grid-column:auto}.report-kpi-grid{grid-template-columns:1fr}.report-heading-row{display:block}.report-heading-row .meta{margin-top:5px}.report-list-row{grid-template-columns:26px minmax(0,1fr)}.report-list-value{grid-column:2;text-align:left}.report-table td{grid-template-columns:102px minmax(0,1fr)}.report-table-panel,.report-insight-card,.report-header-panel{padding:14px}}

        .branch-toast{position:fixed;right:22px;top:22px;z-index:1500;max-width:min(430px,calc(100vw - 32px));padding:12px 15px;border-radius:12px;box-shadow:0 14px 38px rgba(20,65,125,.2);font-size:13px;font-weight:800;animation:branchToastIn .2s ease}.branch-toast.success{background:#e1f8e9;border:1px solid #bceacb;color:#116f39}@keyframes branchToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
        .branch-request-layout{display:grid;grid-template-columns:minmax(0,1fr) 370px;gap:16px;align-items:start}.branch-catalog-card,.request-cart-card{background:#fff;border:1px solid #dfe8f5;border-radius:18px;box-shadow:0 8px 24px rgba(18,61,120,.06)}.branch-catalog-card{padding:18px}.branch-section-head,.cart-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.branch-section-head h2,.cart-head h2{margin:0;color:#174793;font-size:18px}.branch-section-head p,.cart-head p{margin:5px 0 0;color:#68768c;font-size:12px;font-weight:700}.catalog-count{display:inline-flex;padding:6px 9px;border-radius:999px;background:#eef4ff;color:#2453a5;font-size:11px;font-weight:900;white-space:nowrap}.catalog-toolbar{display:grid;grid-template-columns:minmax(220px,1.7fr) minmax(150px,.8fr) minmax(145px,.75fr) auto auto;gap:8px;align-items:end;margin:15px 0}.catalog-toolbar .form-group{min-width:0}.catalog-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.catalog-item{display:grid;grid-template-columns:46px minmax(0,1fr) auto;gap:11px;align-items:center;border:1px solid #e0e8f5;border-radius:14px;padding:11px;background:#fbfdff;min-height:86px;transition:border-color .15s ease,box-shadow .15s ease}.catalog-item:hover{border-color:#b9cdf0;box-shadow:0 5px 15px rgba(29,76,145,.07)}.catalog-item.added{border-color:#87afea;background:#f3f8ff}.catalog-photo{width:46px;height:46px;border-radius:11px;background:#eaf2ff;display:flex;align-items:center;justify-content:center;color:#2453a5;font-weight:900;font-size:14px;overflow:hidden}.catalog-photo img{width:100%;height:100%;object-fit:cover}.catalog-info{min-width:0}.catalog-info strong{display:block;color:#173f82;font-size:13px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.catalog-info .meta{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.availability-line{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:6px}.availability-qty{font-size:11px;font-weight:900;color:#405b80}.catalog-add-btn{min-width:78px;padding:8px 10px}.catalog-add-btn[disabled]{background:#e4ebf5;color:#718096;cursor:default}.catalog-empty{padding:34px 16px;text-align:center;color:#718096;font-size:13px;font-weight:800;border:1px dashed #cad7e8;border-radius:14px}.catalog-pagination{display:flex;justify-content:center;align-items:center;gap:5px;flex-wrap:wrap;margin-top:15px}.catalog-pagination button{min-width:34px;height:34px;border:1px solid #dbe6f7;border-radius:9px;background:#eef4ff;color:#2453a5;font-size:12px;font-weight:900;cursor:pointer}.catalog-pagination button.active{background:#245ac4;color:#fff;border-color:#245ac4}.catalog-pagination button:disabled{opacity:.45;cursor:default}.request-cart-card{position:sticky;top:18px;padding:16px;max-height:calc(100vh - 36px);display:flex;flex-direction:column}.cart-mobile-close{display:none;border:0;background:#eef3fb;color:#2453a5;border-radius:9px;width:34px;height:34px;font-size:20px}.cart-empty{padding:24px 12px;text-align:center;border:1px dashed #cad7e8;border-radius:13px;color:#6e7d92;margin-top:13px}.cart-empty strong,.cart-empty span{display:block}.cart-empty span{margin-top:5px;font-size:11px;font-weight:700}.cart-items{display:grid;gap:9px;overflow:auto;margin-top:12px;padding-right:2px}.cart-item{border:1px solid #dfe8f5;border-radius:13px;padding:11px;background:#f8fbff}.cart-item-head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}.cart-item-head strong{color:#173f82;font-size:13px}.cart-remove{border:0;background:#ffe7e7;color:#a82121;width:28px;height:28px;border-radius:8px;font-size:16px;font-weight:900;cursor:pointer}.cart-item-meta{font-size:11px;color:#718096;font-weight:700;margin-top:3px}.qty-stepper{display:grid;grid-template-columns:34px minmax(54px,1fr) 34px;gap:5px;align-items:center;margin-top:9px}.qty-stepper button{height:34px;border:1px solid #d5e1f2;border-radius:9px;background:#eef4ff;color:#2453a5;font-weight:900;font-size:16px;cursor:pointer}.qty-stepper input{text-align:center;padding:7px}.cart-accountable{display:grid;gap:7px;margin-top:9px;padding-top:9px;border-top:1px solid #e4ebf5}.cart-warning{margin-top:7px;padding:7px 9px;border-radius:9px;background:#fff4df;color:#9a5b00;font-size:10px;font-weight:800}.cart-form-fields{display:grid;gap:10px;margin-top:13px;padding-top:13px;border-top:1px solid #e5ecf6}.cart-form-fields textarea{min-height:72px}.cart-total{display:flex;justify-content:space-between;align-items:center;margin-top:12px;padding:10px 12px;border-radius:11px;background:#eef5ff;color:#476184;font-size:12px;font-weight:800}.cart-total strong{font-size:17px;color:#174793}.cart-review-btn{width:100%;margin-top:10px}.cart-review-btn:disabled{opacity:.5;cursor:not-allowed}.cart-save-note{text-align:center;color:#7a8799;font-size:10px;font-weight:700;margin:8px 0 0}.mobile-cart-button,.branch-cart-backdrop{display:none}.review-summary-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}.review-summary-grid>div,.review-purpose{border:1px solid #dfe8f5;border-radius:12px;background:#f7faff;padding:11px}.review-summary-grid span,.review-purpose span{display:block;color:#718096;font-size:10px;font-weight:900;text-transform:uppercase}.review-summary-grid b{display:block;margin-top:4px;color:#173f82;font-size:13px}.review-purpose{margin-top:10px}.review-purpose p{margin:6px 0 0;color:#33445f;font-size:13px;white-space:pre-wrap}.review-items{display:grid;gap:8px;margin-top:13px}.review-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;padding:11px;border:1px solid #dfe8f5;border-radius:12px}.review-item strong{display:block;color:#173f82;font-size:13px}.review-item .review-qty{text-align:right;color:#173f82;font-weight:900}.review-warning{margin-top:12px;padding:11px;border-radius:11px;background:#fff4df;color:#945600;font-size:12px;font-weight:800}.request-timeline{display:grid;grid-template-columns:repeat(6,minmax(76px,1fr));margin:15px 0 4px;overflow:auto;padding-bottom:3px}.timeline-step{position:relative;text-align:center;min-width:78px;color:#8995a7}.timeline-step:before{content:'';position:absolute;left:0;right:0;top:14px;height:3px;background:#e2e8f1}.timeline-step:first-child:before{left:50%}.timeline-step:last-child:before{right:50%}.timeline-step span{position:relative;z-index:1;width:29px;height:29px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#edf1f6;border:3px solid #fff;box-shadow:0 0 0 1px #dfe6ef;font-size:10px;font-weight:900}.timeline-step b{display:block;margin-top:5px;font-size:9px;text-transform:uppercase;white-space:nowrap}.timeline-step.done:before,.timeline-step.current:before{background:#76a3eb}.timeline-step.done span{background:#2f73d8;color:#fff}.timeline-step.current span{background:#fff;color:#245ac4;box-shadow:0 0 0 2px #4d86df}.request-timeline.stopped .timeline-step.current span{color:#b42318;box-shadow:0 0 0 2px #e36b6b}
        @media(max-width:1180px){.branch-request-layout{grid-template-columns:minmax(0,1fr) 330px}.catalog-toolbar{grid-template-columns:1fr 1fr}.catalog-search{grid-column:1/-1}.catalog-grid{grid-template-columns:1fr}.catalog-toolbar .btn{width:100%}}
        @media(max-width:900px){.branch-request-layout{display:block}.request-cart-card{position:fixed;left:0;right:0;bottom:0;top:auto;z-index:1310;max-height:88vh;border-radius:20px 20px 0 0;transform:translateY(105%);transition:transform .22s ease;padding-bottom:max(16px,env(safe-area-inset-bottom));box-shadow:0 -18px 45px rgba(17,43,88,.22)}.request-cart-card.open{transform:translateY(0)}.cart-mobile-close{display:inline-flex;align-items:center;justify-content:center}.branch-cart-backdrop{position:fixed;inset:0;background:rgba(16,34,66,.42);z-index:1300;opacity:0;pointer-events:none;transition:opacity .2s ease}.branch-cart-backdrop.open{display:block;opacity:1;pointer-events:auto}.mobile-cart-button{position:fixed;right:18px;bottom:18px;z-index:1250;border:0;border-radius:999px;background:#245ac4;color:#fff;box-shadow:0 12px 30px rgba(36,90,196,.35);padding:11px 15px;font-size:12px;font-weight:900;display:flex;align-items:center;gap:8px}.mobile-cart-button b{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:24px;padding:0 6px;border-radius:999px;background:#fff;color:#245ac4}.branch-kpi-grid{grid-template-columns:repeat(2,1fr)}}
        @media(max-width:620px){.branch-catalog-card{padding:14px}.catalog-toolbar{grid-template-columns:1fr}.catalog-search{grid-column:auto}.catalog-grid{grid-template-columns:1fr}.catalog-item{grid-template-columns:42px minmax(0,1fr);padding:10px}.catalog-photo{width:42px;height:42px}.catalog-add-btn{grid-column:1/-1;width:100%}.review-summary-grid{grid-template-columns:1fr}.branch-kpi-grid{grid-template-columns:1fr 1fr}.request-timeline{grid-template-columns:repeat(6,82px)}}

        .inventory-table td{vertical-align:middle}.inventory-table .item-meta{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.inventory-table .threshold-value{font-weight:800;color:#254b8f}.inventory-table .row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}.inventory-table .manage-stock-btn{padding:9px 12px}.more-menu{position:relative}.more-menu-toggle{width:36px;height:36px;border:1px solid #d7e2f2;border-radius:10px;background:#f4f7fc;color:#2453a5;font-size:20px;font-weight:900;line-height:1;cursor:pointer}.more-menu-list{display:none;position:fixed;right:auto;top:auto;z-index:1190;width:205px;padding:7px;background:#fff;border:1px solid #dbe5f3;border-radius:12px;box-shadow:0 14px 34px rgba(24,57,110,.18)}.more-menu.open .more-menu-list{display:block}.more-menu-list button{display:block;width:100%;border:0;background:transparent;border-radius:8px;padding:9px 10px;text-align:left;color:#294b82;font-size:12px;font-weight:800;cursor:pointer}.more-menu-list button:hover{background:#eef4ff}.inventory-table tr.selected-row{outline:2px solid #6d9bf1;outline-offset:-2px}.drawer-backdrop{position:fixed;inset:0;background:rgba(16,34,66,.4);z-index:1200;opacity:0;pointer-events:none;transition:opacity .2s ease}.drawer-backdrop.open{opacity:1;pointer-events:auto}.stock-drawer{position:fixed;right:0;top:0;bottom:0;width:min(440px,100vw);background:#fff;z-index:1210;box-shadow:-18px 0 45px rgba(17,43,88,.2);transform:translateX(102%);transition:transform .24s ease;display:flex;flex-direction:column}.stock-drawer.open{transform:translateX(0)}.drawer-head{padding:18px 20px;border-bottom:1px solid #e4ebf5;display:flex;justify-content:space-between;align-items:flex-start;gap:14px}.drawer-head h2{margin:0;font-size:20px;color:#174793}.drawer-head p{margin:5px 0 0;color:#6b7890;font-size:12px;font-weight:700}.drawer-close{border:0;background:#eef3fb;color:#244e96;width:36px;height:36px;border-radius:10px;font-size:20px;cursor:pointer}.drawer-body{padding:18px 20px;overflow:auto;flex:1}.drawer-view[hidden]{display:none!important}.drawer-item-card{background:#f5f8fd;border:1px solid #dfe8f5;border-radius:14px;padding:14px;margin-bottom:15px}.drawer-item-card strong{display:block;color:#173f82;font-size:15px}.drawer-item-card .meta{margin-top:4px}.drawer-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px}.drawer-stat{background:#fff;border:1px solid #e0e8f4;border-radius:10px;padding:9px}.drawer-stat span{display:block;color:#778398;font-size:10px;font-weight:900;text-transform:uppercase}.drawer-stat b{display:block;margin-top:4px;color:#173f82;font-size:14px}.quick-qty{display:flex;gap:7px;flex-wrap:wrap;margin-top:7px}.quick-qty button{border:1px solid #d8e4f5;background:#f2f7ff;color:#2453a5;border-radius:9px;padding:7px 10px;font-size:12px;font-weight:900;cursor:pointer}.stock-preview{margin:14px 0;background:#eef6ff;border:1px solid #d4e6ff;border-radius:12px;padding:12px}.stock-preview-row{display:flex;justify-content:space-between;gap:12px;font-size:12px;font-weight:800;color:#4d6181;margin:5px 0}.stock-preview-row strong{color:#173f82}.stock-preview.invalid{background:#fff0f0;border-color:#ffcaca}.stock-preview.invalid .preview-result,.stock-preview.invalid .preview-message{color:#b42318}.preview-message{font-size:11px;font-weight:800;color:#60708b;margin-top:7px}.drawer-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:16px}.recent-movement{margin-top:16px;border-top:1px solid #e7edf6;padding-top:14px}.recent-movement h3,.history-list h3{margin:0 0 9px;color:#174793;font-size:14px}.movement-card{border:1px solid #e0e7f1;border-radius:11px;padding:10px 11px;margin-bottom:8px;background:#fbfdff}.movement-card strong{color:#214b8f;font-size:12px}.movement-card .movement-line{display:flex;justify-content:space-between;gap:12px;margin-top:5px;color:#60708b;font-size:11px;font-weight:700}.empty-history{padding:15px;text-align:center;color:#7a8799;background:#f7f9fc;border-radius:11px;font-size:12px;font-weight:800}.drawer-toggle{display:flex;align-items:center;gap:8px;padding:10px 0}.drawer-toggle input{width:auto}.drawer-toast{position:fixed;right:22px;bottom:22px;z-index:1300;max-width:360px;padding:13px 16px;border-radius:12px;background:#173f82;color:#fff;font-size:13px;font-weight:800;box-shadow:0 12px 30px rgba(18,47,98,.25);opacity:0;transform:translateY(12px);pointer-events:none;transition:.2s}.drawer-toast.show{opacity:1;transform:translateY(0)}.drawer-toast.error{background:#b42318}.loading-btn{opacity:.65;pointer-events:none}
        @media(max-width:640px){.stock-drawer{width:100vw}.drawer-stats{grid-template-columns:1fr}.inventory-table .row-actions{gap:5px}.inventory-table .manage-stock-btn{padding:8px 10px;font-size:12px}}

        /* PATCH 192: Supply Master UI */
        .inventory-title-row{align-items:flex-start}.master-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.inventory-toolbar-wide{grid-template-columns:minmax(260px,2fr) minmax(150px,1fr) minmax(145px,.9fr) minmax(145px,.9fr) auto auto}.btn:disabled,.more-menu-list button:disabled{opacity:.45;cursor:not-allowed}.inactive{background:#f5f6f8;color:#7c8798}.inactive .item-name{color:#667085!important}.select-col{width:42px;text-align:center}.select-col input,.item-select{width:17px;height:17px}.item-cell{display:flex;align-items:center;gap:10px;min-width:250px}.item-thumb{width:42px;height:42px;border-radius:10px;object-fit:cover;border:1px solid #dce5f2;background:#fff;flex:0 0 auto}.item-thumb.placeholder,.details-photo.placeholder{display:inline-flex;align-items:center;justify-content:center;color:#6d7c92;background:#eef3fa;font-size:20px}.supplier-line{margin-top:5px;color:#6f7d91;font-size:11px;font-weight:700}.target-value{font-size:10px}.bulk-bar{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 12px;border:1px solid #cadcf8;background:#eef5ff;border-radius:12px;margin-bottom:11px;color:#214b8f;font-size:12px}.bulk-actions{display:flex;gap:7px;flex-wrap:wrap}.compact-two{grid-template-columns:1fr 1fr}.compact-note{font-size:12px;line-height:1.45;margin-top:13px}.details-photo-wrap{display:flex;align-items:center;gap:12px}.details-photo{width:58px;height:58px;border-radius:12px;object-fit:cover;border:1px solid #dce5f2}.master-list-section{margin-bottom:22px}.master-list-section h3{margin:0 0 10px;color:#174793;font-size:15px}.list-add-form,.list-row-form{display:grid;grid-template-columns:1fr auto auto;gap:7px;align-items:center}.list-add-form{grid-template-columns:1fr auto;margin-bottom:10px}.list-row-form{padding:8px 0;border-bottom:1px solid #edf1f7}.master-list-items{max-height:280px;overflow:auto}.export-buttons{display:grid;grid-template-columns:1fr;gap:8px}.change-card{border:1px solid #e0e7f1;border-radius:11px;padding:10px 11px;margin-bottom:8px;background:#fbfdff}.change-card strong{color:#214b8f;font-size:12px}.change-card .meta{margin-top:5px}.stock-drawer{width:min(500px,100vw)}.more-menu-list{width:225px}.inventory-table .more-menu-list button[disabled]{background:#f6f7f9}.item-meta .pill{padding:3px 6px;font-size:9px}.form-grid.compact-two .form-group{min-width:0}
        @media(max-width:1100px){.inventory-toolbar-wide{grid-template-columns:1fr 1fr}.inventory-toolbar-wide .search-wide{grid-column:1/-1}.master-actions{justify-content:flex-start}}
        @media(max-width:640px){.master-actions,.bulk-bar,.bulk-actions{width:100%}.master-actions .btn,.bulk-actions .btn{flex:1}.compact-two,.list-row-form{grid-template-columns:1fr}.list-row-form .btn{width:100%}.item-cell{min-width:210px}}

        /* PATCH 194: Stock Movement Ledger UX cleanup */
        .movement-header{align-items:flex-start;margin-bottom:12px}.movement-header .meta{max-width:780px;line-height:1.45}.export-group{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.export-group .btn{min-width:112px}
        .movement-toolbar{display:flex;flex-direction:column;gap:11px;padding:13px;background:#f7faff;border:1px solid #e1e9f5;border-radius:13px}.movement-filter-grid{display:grid;gap:10px;align-items:end}.movement-filter-primary{grid-template-columns:minmax(280px,2fr) minmax(145px,.8fr) minmax(145px,.8fr) minmax(170px,1fr)}.movement-filter-secondary{grid-template-columns:minmax(250px,1.5fr) repeat(3,minmax(155px,1fr)) auto}.movement-toolbar .form-group{min-width:0}.movement-toolbar input,.movement-toolbar select{min-height:38px}.movement-filter-actions{display:flex;gap:8px;align-items:center;justify-content:flex-end}.movement-filter-actions .btn{min-height:38px;min-width:78px}.movement-filter-note{margin-top:10px;padding:9px 11px;border-radius:9px;background:#eef5ff;color:#60708b;font-size:11px;font-weight:700;line-height:1.45}
        .movement-summary-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:11px;margin-bottom:16px}.movement-summary-card{position:relative;overflow:hidden;background:#fff;border:1px solid #e0e8f7;border-radius:14px;padding:13px 14px}.movement-summary-card:before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;background:#8ba7d8}.movement-summary-card.in:before{background:#28a66a}.movement-summary-card.out:before{background:#d85d55}.movement-summary-card.ending:before{background:#356bd3}.movement-summary-card.adjustments:before{background:#9b6ee8}.movement-summary-card span{display:block;font-size:10px;font-weight:900;text-transform:uppercase;color:#718096;letter-spacing:.02em}.movement-summary-card strong{display:block;margin-top:6px;font-size:20px;color:#174793;line-height:1.1}.movement-summary-card.in strong{color:#147a43}.movement-summary-card.out strong{color:#b42318}.movement-summary-card small{display:block;margin-top:5px;color:#7b8799;font-size:10px;font-weight:700;line-height:1.35}
        .movement-list-panel{padding:16px}.movement-list-panel .inventory-result-line{margin-bottom:9px}.movement-table-wrap{overflow:auto;border:1px solid #e0e8f7;border-radius:13px}.movement-table{min-width:980px;table-layout:auto}.movement-table th{padding:10px 11px;white-space:nowrap}.movement-table th:last-child{width:112px}.movement-table td{padding:10px 11px;vertical-align:middle}.movement-row{border-left:4px solid transparent}.movement-row.flow-in{border-left-color:#36a96f}.movement-row.flow-out{border-left-color:#dc625c}.movement-row.flow-system{border-left-color:#9aa7ba}.movement-row:hover{background:#f8fbff}.movement-row.reversed{background:#f7f7f8;color:#7a8493}.movement-row.reversed .movement-ref{text-decoration:line-through;color:#7a8493}.movement-date b{display:block;color:#244a88;font-size:12px;white-space:nowrap}.movement-item{min-width:220px}.movement-item strong{display:block;color:#173f82;font-size:13px;line-height:1.25}.movement-type-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:7px}.movement-type-row .pill{padding:4px 7px;font-size:9px}.movement-flow-chip{display:inline-flex;align-items:center;padding:3px 7px;border-radius:999px;font-size:9px;font-weight:900;letter-spacing:.02em;background:#edf1f6;color:#617089}.movement-flow-chip.in{background:#e4f8ed;color:#147a43}.movement-flow-chip.out{background:#ffe9e8;color:#b42318}.movement-change{min-width:105px;font-weight:900}.movement-change strong{display:block;font-size:15px;line-height:1.1}.movement-change.in strong{color:#147a43}.movement-change.out strong{color:#b42318}.movement-change.system strong{color:#617089;font-size:12px}.movement-change small{display:block;margin-top:4px;color:#7b8799;font-size:10px;font-weight:800}.movement-balance{white-space:nowrap;font-weight:800;color:#315786}.movement-ref{font-weight:800;color:#2453a5;line-height:1.3;overflow-wrap:anywhere}.movement-user{display:block;max-width:165px;color:#40516c;font-size:12px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.movement-status-note{max-width:150px;font-size:10px;font-weight:800;margin-top:4px;color:#9b5b00;line-height:1.35}.movement-actions{display:flex;justify-content:flex-end}.movement-actions .btn{white-space:nowrap;padding:8px 10px;font-size:11px}.movement-empty{padding:34px 16px;text-align:center;color:#718096;font-weight:800}
        .movement-drawer{width:min(470px,100vw)}.movement-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:13px 0}.movement-detail{border:1px solid #e2e9f3;border-radius:10px;padding:10px;background:#fbfdff}.movement-detail span{display:block;color:#778398;font-size:10px;text-transform:uppercase;font-weight:900}.movement-detail b{display:block;margin-top:5px;color:#244a88;font-size:12px;word-break:break-word}.reversal-box{margin-top:16px;border-top:1px solid #e4ebf5;padding-top:15px}.reversal-box h3{margin:0 0 7px;color:#174793;font-size:14px}.reversal-box p{margin:0 0 11px;color:#6b7890;font-size:11px;font-weight:700;line-height:1.45}
        @media(max-width:1320px){.movement-filter-primary{grid-template-columns:2fr 1fr 1fr}.movement-filter-primary .form-group:last-child{grid-column:1/-1}.movement-filter-secondary{grid-template-columns:1fr 1fr 1fr}.movement-filter-actions{grid-column:1/-1;justify-content:flex-start}.movement-summary-grid{grid-template-columns:repeat(3,1fr)}}
        @media(max-width:900px){.movement-header{flex-direction:column}.export-group{width:100%;justify-content:flex-start}.movement-filter-primary,.movement-filter-secondary{grid-template-columns:1fr 1fr}.movement-filter-primary .form-group:last-child,.movement-filter-actions{grid-column:1/-1}.movement-summary-grid{grid-template-columns:1fr 1fr}.movement-table-wrap{border:0;overflow:visible}.movement-table{min-width:0}.movement-table thead{display:none}.movement-table,.movement-table tbody,.movement-table tr,.movement-table td{display:block;width:100%}.movement-table tbody{display:grid;gap:10px}.movement-table tr{border:1px solid #e0e8f7;border-left-width:4px;border-radius:13px;padding:10px;background:#fff;box-shadow:0 4px 12px rgba(18,61,120,.04)}.movement-table td{display:grid;grid-template-columns:112px minmax(0,1fr);gap:10px;padding:7px 4px;border:0;align-items:start}.movement-table td:before{content:attr(data-label);color:#718096;font-size:9px;font-weight:900;text-transform:uppercase;letter-spacing:.03em}.movement-table td.movement-item{display:block;padding-bottom:10px;border-bottom:1px solid #edf1f7}.movement-table td.movement-item:before{display:block;margin-bottom:6px}.movement-user{max-width:none;white-space:normal;overflow:visible}.movement-status-note{max-width:none}.movement-actions{justify-content:flex-start}.movement-actions .btn{width:100%}.movement-table td.movement-empty{display:block;width:100%;padding:28px 14px}.movement-table td.movement-empty:before{display:none}.movement-detail-grid{grid-template-columns:1fr}}
        .mv-presets{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 12px}.mv-preset{padding:6px 12px;border:1px solid #cfdaf0;border-radius:999px;background:#fff;color:#174793;font-size:12px;font-weight:800;text-decoration:none}.mv-preset.active{background:#174793;border-color:#174793;color:#fff}.mv-preset-note{font-size:11px;color:#7b8799}
        .mv-dest{margin-bottom:16px}.mv-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}.mv-chip{padding:5px 11px;border:1px solid #cfdaf0;border-radius:999px;background:#f5f8ff;color:#174793;font-size:12px;font-weight:800;text-decoration:none}.mv-chip em{font-style:normal;color:#b42318;margin-left:4px}.mv-chip.active{background:#174793;border-color:#174793;color:#fff}.mv-chip.active em{color:#ffd9d6}.mv-chip.clear{background:#fff}
        .movement-table tr.mv-month td{background:#eef3fc;color:#174793;font-weight:900;font-size:12px;text-transform:uppercase;letter-spacing:.03em;padding:8px 12px}.movement-table tr.mv-month td:before{display:none}
        .inv-led-row>td{padding:0 12px 12px;background:#f8faff}.inv-led{border:1px solid #dbe5f6;border-radius:12px;background:#fff;padding:12px 14px;display:grid;gap:10px}.inv-led-head{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;font-size:13px}.inv-led-tb{width:100%;border-collapse:collapse;font-size:12.5px}.inv-led-tb th,.inv-led-tb td{padding:6px 8px;border-bottom:1px solid #edf1f7;text-align:left}.inv-led-tb .r{text-align:right}.inv-led-tb .out{color:#b42318}.inv-led .btn{justify-self:start}
        @media print{.sidebar,#sidebar,.movement-toolbar,.mv-presets,.mv-dest,.export-group,.pagination,.movement-actions,.movement-filter-note{display:none!important}}
        @media(max-width:620px){.movement-filter-primary,.movement-filter-secondary{grid-template-columns:1fr}.movement-filter-primary .form-group:last-child,.movement-filter-actions{grid-column:auto}.movement-filter-actions{display:grid;grid-template-columns:1fr 1fr}.movement-filter-actions .btn{width:100%}.movement-summary-grid{grid-template-columns:1fr}.export-group .btn{flex:1}.movement-table td{grid-template-columns:92px minmax(0,1fr)}}
    
        /* PATCH 196: focused Branch catalog and drawer workflow */
        /* PATCH 243: Branch stock privacy — status only, no exact stock balance exposure. */
        .branch-request-layout{display:block}.branch-catalog-card{padding:18px}.catalog-head-meta{display:flex;flex-direction:column;align-items:flex-end;gap:5px}.catalog-freshness{font-size:10px;font-weight:700;color:#7a8799;white-space:nowrap}.catalog-toolbar{grid-template-columns:minmax(250px,1.8fr) minmax(160px,.8fr) minmax(150px,.75fr) auto auto}.catalog-table-header,.catalog-item{display:grid;grid-template-columns:minmax(260px,1.7fr) minmax(190px,1fr) minmax(120px,.65fr) 92px;gap:12px;align-items:center}.catalog-table-header{padding:10px 12px;background:#edf4ff;border:1px solid #dfe8f5;border-bottom:0;border-radius:12px 12px 0 0;color:#244e96;font-size:10px;font-weight:900;text-transform:uppercase}.catalog-grid{display:block;border:1px solid #dfe8f5;border-radius:0 0 12px 12px;overflow:hidden}.catalog-item{min-height:68px;padding:10px 12px;border:0;border-bottom:1px solid #edf1f7;border-radius:0;background:#fff;box-shadow:none}.catalog-item:last-child{border-bottom:0}.catalog-item:hover{background:#f8fbff;border-color:#edf1f7;box-shadow:none}.catalog-item.added{background:#f3f8ff}.catalog-primary{display:grid;grid-template-columns:40px minmax(0,1fr);gap:10px;align-items:center;min-width:0}.catalog-photo{width:40px;height:40px;border-radius:10px}.catalog-info strong{font-size:12px}.catalog-info .meta{font-size:10px;margin-top:3px}.catalog-category{font-size:11px;font-weight:800;color:#405b80;min-width:0}.catalog-category span{display:block}.catalog-category small{display:block;margin-top:3px;color:#7a8799;font-size:10px;font-weight:700}.catalog-status .pill{padding:5px 8px}.catalog-add-btn{min-width:78px;padding:8px 10px}.catalog-empty{border:1px solid #dfe8f5;border-top:0;border-radius:0 0 12px 12px}.catalog-empty strong,.catalog-empty span{display:block}.catalog-empty span{margin-top:5px;font-size:11px}.catalog-help{margin:12px 0 0;color:#7a8799;font-size:10px;font-weight:700;text-align:center}.request-cart-card{position:fixed;z-index:1202;top:12px;right:12px;bottom:12px;width:min(390px,calc(100vw - 24px));max-height:none;padding:16px;transform:translateX(calc(100% + 28px));transition:transform .2s ease;box-shadow:0 18px 50px rgba(13,45,96,.22);overflow:hidden}.request-cart-card.open{transform:translateX(0)}.cart-mobile-close{display:inline-flex;align-items:center;justify-content:center}.cart-items{flex:1;min-height:0}.branch-cart-backdrop{display:block;position:fixed;inset:0;background:rgba(13,35,70,.38);z-index:1201;opacity:0;pointer-events:none;transition:opacity .2s ease}.branch-cart-backdrop.open{opacity:1;pointer-events:auto}.mobile-cart-button{display:flex;position:fixed;z-index:1198;right:24px;bottom:24px;align-items:center;gap:10px;border:0;border-radius:14px;padding:12px 16px;background:#245ac4;color:#fff;font-size:13px;font-weight:900;box-shadow:0 12px 30px rgba(36,90,196,.28);cursor:pointer}.mobile-cart-button b{min-width:24px;height:24px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;background:#fff;color:#245ac4;font-size:11px}.cart-item{padding:10px}.cart-item-head strong{font-size:12px}.qty-stepper{grid-template-columns:34px minmax(54px,1fr) 34px}.review-form-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(150px,.7fr);gap:10px;margin-top:12px}.review-purpose-field textarea{min-height:82px}.review-item{display:block}.review-item-top{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px}.review-accountable-fields{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;padding-top:10px;border-top:1px solid #e3eaf4}.review-validation{margin-top:12px;padding:11px;border-radius:11px;background:#ffe7e7;color:#a82121;font-size:12px;font-weight:800}.review-item.invalid{border-color:#e46a6a;background:#fff8f8}.branch-toast{position:fixed;z-index:1305;right:22px;top:22px;max-width:360px;padding:11px 14px;border-radius:11px;background:#173f82;color:#fff;font-size:12px;font-weight:800;box-shadow:0 12px 28px rgba(13,45,96,.2)}.branch-toast.error{background:#a82121}.branch-toast[hidden]{display:none}.catalog-add-btn:disabled{background:#edf1f6;color:#8a95a5;cursor:not-allowed}.catalog-add-btn.loading{opacity:.72;pointer-events:none}
        @media(max-width:900px){.catalog-toolbar{grid-template-columns:1fr 1fr}.catalog-search{grid-column:1/-1}.catalog-toolbar .btn{width:100%}.catalog-table-header{display:none}.catalog-grid{border-radius:12px}.catalog-item{grid-template-columns:minmax(0,1.5fr) minmax(110px,.7fr) 88px;border-radius:0}.catalog-category{display:none}.catalog-primary{grid-column:1}.catalog-status{grid-column:2}.catalog-action{grid-column:3}.catalog-freshness{white-space:normal;text-align:right}}
        @media(max-width:620px){.branch-catalog-card{padding:14px}.branch-section-head{align-items:flex-start}.catalog-head-meta{align-items:flex-start}.catalog-toolbar{grid-template-columns:1fr}.catalog-search{grid-column:auto}.catalog-item{grid-template-columns:minmax(0,1fr) auto;gap:8px;padding:10px}.catalog-primary{grid-column:1}.catalog-status{grid-column:1;margin-left:50px}.catalog-action{grid-column:2;grid-row:1/3}.catalog-add-btn{width:86px}.review-form-grid,.review-accountable-fields{grid-template-columns:1fr}.mobile-cart-button{right:14px;bottom:14px}.request-cart-card{top:0;right:0;bottom:0;width:min(100%,420px);border-radius:0}.branch-toast{right:14px;left:14px;top:14px;max-width:none}}
        .stat-link{display:block;color:inherit;text-decoration:none;transition:transform .15s ease,border-color .15s ease,box-shadow .15s ease}.stat-link:hover{transform:translateY(-1px);border-color:#bfd2f1;box-shadow:0 8px 20px rgba(18,61,120,.08)}.decision-note{margin-top:12px;padding:12px 14px;border-radius:12px;background:#fff1f0;border:1px solid #f3c5c1;color:#8e2f28}.decision-note b{display:block;margin-bottom:5px;color:#a1261d}.request-copy{max-width:820px}.request-copy strong{color:#174793}
</style>

    <style>
        /* PATCH 239: Additional Analysis responsive table layout fix */
        /* PATCH 237: unified Admin Office reporting workspace */
        .ao-report-header{background:#fff;border:1px solid #dfe7f3;border-radius:18px;box-shadow:0 10px 24px rgba(15,35,80,.07);padding:20px 22px;margin-bottom:18px}
        .ao-report-headrow{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;flex-wrap:wrap}
        .ao-report-title h2{margin:0;color:#174793;font-size:26px}.ao-report-title p{margin:7px 0 0;color:#667085;font-size:13px;font-weight:700;line-height:1.45}
        .ao-report-updated{margin-left:auto;text-align:right;color:#778398;font-size:10px;font-weight:800;padding-top:5px;white-space:nowrap}
        .ao-filter{display:grid;grid-template-columns:minmax(135px,.8fr) minmax(135px,.8fr) minmax(160px,1fr) minmax(170px,1fr) minmax(190px,1.2fr);gap:10px;align-items:end;margin-top:16px;padding-top:16px;border-top:1px solid #edf1f7}
        .ao-report-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;margin-top:12px;padding-top:12px;border-top:1px solid #edf1f7}
        .ao-filter .form-group{min-width:0}.ao-filter .form-group label{font-size:10px}.ao-filter input,.ao-filter select{min-height:42px;font-size:12px}
        .ao-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-bottom:18px}
        .ao-kpi{background:#fff;border:1px solid #dfe7f3;border-radius:16px;padding:14px;display:grid;grid-template-columns:44px minmax(0,1fr);gap:11px;align-items:center;box-shadow:0 8px 20px rgba(15,35,80,.055);text-decoration:none}
        .ao-icon{width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;background:#edf4ff;color:#245ac4}.ao-icon svg{width:23px;height:23px}
        .ao-icon.orange{background:#fff3df;color:#c66a00}.ao-icon.cyan{background:#e7fbfc;color:#0791a3}.ao-icon.purple{background:#f0ebff;color:#6f42d9}.ao-icon.green{background:#eaf9ef;color:#178a4b}.ao-icon.red{background:#fff0f0;color:#bf2d2d}
        .ao-kpi span{display:block;color:#53647d;font-size:10px;font-weight:900}.ao-kpi strong{display:block;color:#174793;font-size:25px;line-height:1.08;margin-top:3px}.ao-kpi small{display:block;color:#7a8799;font-size:10px;font-weight:700;margin-top:4px}
        .ao-grid-main{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(330px,.85fr);gap:16px;margin-bottom:18px}
        .ao-card{background:#fff;border:1px solid #dfe7f3;border-radius:17px;padding:16px 18px;box-shadow:0 8px 20px rgba(15,35,80,.055);min-width:0}
        .ao-card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:13px}.ao-card-head h3{margin:0;color:#174793;font-size:17px}.ao-card-head p{margin:4px 0 0;color:#738096;font-size:10px;font-weight:700;line-height:1.4}
        .ao-badge{display:inline-flex;align-items:center;justify-content:center;min-height:26px;padding:4px 9px;border-radius:999px;background:#eef4ff;color:#2453a5;border:1px solid #d9e6fb;font-size:10px;font-weight:900;white-space:nowrap}
        .ao-workflow{display:grid;grid-template-columns:repeat(9,minmax(0,1fr));align-items:center;gap:6px}
        .ao-step{min-height:116px;border-radius:14px;border:1px solid #dfe7f3;background:#f8fbff;padding:12px 7px;text-align:center;display:flex;flex-direction:column;align-items:center;justify-content:center}
        .ao-step .ao-icon{width:36px;height:36px;border-radius:11px;margin-bottom:7px}.ao-step .ao-icon svg{width:19px;height:19px}.ao-step b{font-size:10px;color:#334c73;line-height:1.2}.ao-step strong{font-size:22px;color:#174793;margin-top:6px}.ao-arrow{text-align:center;color:#8d99aa;font-size:19px;font-weight:900}
        .ao-exceptions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;padding-top:11px;border-top:1px solid #edf1f7}.ao-exception{display:flex;align-items:center;gap:7px;background:#f8faff;border:1px solid #e1e8f3;border-radius:10px;padding:7px 9px;color:#5a6b82;font-size:10px;font-weight:800}.ao-exception b{color:#174793;font-size:13px}
        .ao-aging{display:grid;grid-template-columns:repeat(4,1fr);border:1px solid #e0e8f4;border-radius:13px;overflow:hidden}.ao-age{text-align:center;padding:13px 5px;border-right:1px solid #e7edf6}.ao-age:last-child{border-right:0}.ao-age span{font-size:10px;font-weight:900;color:#53647d}.ao-age strong{display:block;margin-top:6px;color:#174793;font-size:23px}.ao-age small{display:block;color:#7b8798;font-size:9px;font-weight:800;margin-top:3px}
        .ao-attention-strip{margin-top:10px;border:1px solid #ffcaca;background:#fff3f3;border-radius:12px;padding:11px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;color:#ad2b2b}.ao-attention-strip b{font-size:11px}.ao-attention-strip strong{font-size:20px}.ao-attention-strip span{font-size:10px;font-weight:900;text-align:right}
        .ao-two{display:grid;grid-template-columns:1.15fr .85fr;gap:16px;margin-bottom:18px}.ao-three{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:18px}
        .ao-bars{display:grid;gap:9px}.ao-bar-row{display:grid;grid-template-columns:minmax(110px,1.1fr) minmax(130px,2fr) 42px;gap:9px;align-items:center}.ao-bar-label{min-width:0;color:#425775;font-size:11px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.ao-bar-track{height:11px;border-radius:999px;background:#edf2f7;overflow:hidden}.ao-bar-fill{height:100%;border-radius:999px;background:#2f62c7}.ao-bar-fill.teal{background:#2fa7ad}.ao-bar-fill.green{background:#3ba56b}.ao-bar-value{text-align:right;color:#274f92;font-size:11px;font-weight:900}
        .ao-action-list{display:grid;gap:8px}.ao-action-row{display:grid;grid-template-columns:minmax(0,1fr) 42px auto;gap:9px;align-items:center;border:1px solid #e1e8f3;border-radius:11px;padding:9px 10px}.ao-action-row span:first-child{color:#3d526f;font-size:11px;font-weight:900}.ao-action-row b{color:#174793;text-align:right}.ao-priority{border-radius:999px;padding:4px 8px;font-size:9px;font-weight:900;background:#e9f6fb;color:#087b8f}.ao-priority.attention{background:#fff2d9;color:#a65b00}.ao-priority.critical{background:#ffe6e6;color:#b42318}
        .ao-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.ao-summary-item{border:1px solid #e1e8f3;border-radius:12px;background:#fbfdff;padding:11px;display:grid;grid-template-columns:34px minmax(0,1fr);gap:9px;align-items:center}.ao-summary-item .ao-icon{width:34px;height:34px;border-radius:10px}.ao-summary-item .ao-icon svg{width:18px;height:18px}.ao-summary-item span{display:block;color:#718096;font-size:9px;font-weight:900}.ao-summary-item strong{display:block;color:#174793;font-size:14px;margin-top:3px}.ao-summary-item small{display:block;color:#778398;font-size:9px;font-weight:700;margin-top:2px}
        .ao-table{width:100%;table-layout:fixed;border-collapse:collapse}.ao-table th{background:#eaf2ff!important;color:#123f8c!important;font-size:9px!important;padding:9px 10px!important}.ao-table td{font-size:11px!important;padding:9px 10px!important;vertical-align:middle!important;word-break:break-word}.ao-table .num{text-align:right}.ao-status{display:inline-block;padding:4px 7px;border-radius:999px;background:#edf3ff;color:#2453a5;font-size:9px;font-weight:900;white-space:nowrap}.ao-status.green{background:#eaf9ef;color:#137b3f}.ao-status.orange{background:#fff2dd;color:#9a5900}.ao-status.purple{background:#f1ebff;color:#6342c3}.ao-status.red{background:#ffeaea;color:#a92727}
        .ao-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:10px;color:#778398;font-size:10px;font-weight:800}.ao-pages{display:flex;gap:5px}.ao-pages a,.ao-pages span{min-width:30px;height:30px;padding:0 8px;border:1px solid #dce5f1;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;color:#2453a5;background:#fff}.ao-pages span{background:#2f62c7;color:#fff;border-color:#2f62c7}
        .ao-empty{text-align:center;padding:22px;color:#778398;font-size:11px;font-weight:800}.ao-note{color:#69778d;font-size:10px;font-weight:700;line-height:1.45;margin:0}

        .ao-column-chart{height:205px;display:flex;align-items:flex-end;gap:12px;padding:20px 8px 4px;border-left:1px solid #e1e8f3;border-bottom:1px solid #e1e8f3;background:repeating-linear-gradient(to top,transparent 0,transparent 39px,#edf2f8 40px,transparent 41px)}
        .ao-col{flex:1;min-width:0;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:6px}.ao-col-value{color:#254f96;font-size:10px;font-weight:900}.ao-col-bar{width:min(44px,70%);min-height:3px;border-radius:7px 7px 2px 2px;background:linear-gradient(180deg,#3b7fe1,#2f62c7)}.ao-col-label{width:100%;text-align:center;color:#50627c;font-size:9px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .ao-stock-list{display:grid;gap:8px}.ao-stock-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:center;border-bottom:1px solid #edf1f7;padding:8px 0}.ao-stock-row:last-child{border-bottom:0}.ao-stock-row b{display:block;color:#3e5575;font-size:11px}.ao-stock-row small{display:block;color:#7b8798;font-size:9px;font-weight:700;margin-top:3px}.ao-stock-right{text-align:right;font-size:10px;font-weight:900;color:#315786}
        details.ao-more{padding:0;overflow:hidden}details.ao-more>summary{list-style:none;cursor:pointer;padding:16px 18px;display:flex;justify-content:space-between;align-items:center;color:#174793;font-size:16px;font-weight:900}details.ao-more>summary::-webkit-details-marker{display:none}details.ao-more>summary:after{content:'Open';font-size:10px;background:#eef4ff;border:1px solid #dce7fa;border-radius:999px;padding:5px 9px;color:#2453a5}details.ao-more[open]>summary:after{content:'Hide'}.ao-more-body{padding:0 18px 18px}.ao-more-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:18px}.ao-more-grid>section{min-width:0}.ao-more-grid>section+section{padding-top:17px;border-top:1px solid #edf1f7}.ao-analysis-table-wrap{width:100%;max-width:100%;min-width:0;overflow:hidden}.ao-analysis-table{width:100%;min-width:0;table-layout:fixed}.ao-fulfillment-table th:nth-child(1),.ao-fulfillment-table td:nth-child(1){width:38%}.ao-fulfillment-table th:nth-child(2),.ao-fulfillment-table td:nth-child(2),.ao-fulfillment-table th:nth-child(3),.ao-fulfillment-table td:nth-child(3),.ao-fulfillment-table th:nth-child(4),.ao-fulfillment-table td:nth-child(4){width:14%}.ao-fulfillment-table th:nth-child(5),.ao-fulfillment-table td:nth-child(5){width:20%}.ao-unusual-table th:nth-child(1),.ao-unusual-table td:nth-child(1){width:19%}.ao-unusual-table th:nth-child(2),.ao-unusual-table td:nth-child(2){width:14%}.ao-unusual-table th:nth-child(3),.ao-unusual-table td:nth-child(3){width:33%}.ao-unusual-table th:nth-child(4),.ao-unusual-table td:nth-child(4){width:15%}.ao-unusual-table th:nth-child(5),.ao-unusual-table td:nth-child(5){width:19%}.ao-unusual-table .ao-status{white-space:normal;line-height:1.25;text-align:left;max-width:100%}

        @media(max-width:1300px){.ao-kpis{grid-template-columns:repeat(3,1fr)}.ao-grid-main,.ao-two{grid-template-columns:1fr}.ao-three{grid-template-columns:1fr 1fr}.ao-filter{grid-template-columns:repeat(3,1fr)}}
        @media(max-width:820px){.ao-more-grid{grid-template-columns:1fr}.ao-kpis{grid-template-columns:repeat(2,1fr)}.ao-three{grid-template-columns:1fr}.ao-summary{grid-template-columns:1fr 1fr}.ao-filter{grid-template-columns:1fr 1fr}.ao-workflow{grid-template-columns:1fr}.ao-arrow{transform:rotate(90deg)}.ao-table,.ao-table tbody,.ao-table tr,.ao-table td{display:block;width:100%}.ao-table thead{display:none}.ao-table tr{border:1px solid #e1e8f3;border-radius:11px;margin-bottom:9px;padding:8px}.ao-table td{display:grid;grid-template-columns:115px minmax(0,1fr);border:0!important;padding:5px!important}.ao-table td:before{content:attr(data-label);color:#7b8798;font-size:9px;font-weight:900}.ao-table .num{text-align:left}}
        @media(max-width:540px){.ao-kpis,.ao-summary,.ao-filter{grid-template-columns:1fr}.ao-report-actions{justify-content:stretch}.ao-report-actions .btn{flex:1 1 45%}.ao-aging{grid-template-columns:1fr 1fr}.ao-age:nth-child(2){border-right:0}.ao-age:nth-child(-n+2){border-bottom:1px solid #e7edf6}.ao-bar-row{grid-template-columns:100px minmax(90px,1fr) 34px}}
        @media print{.ao-report-actions,.ao-filter,.ao-pagination,.sidebar{display:none!important}.main{margin-left:0!important;padding:0!important}.ao-report-header,.ao-card,.ao-kpi{box-shadow:none!important}.ao-kpis{grid-template-columns:repeat(6,1fr)!important}}
    </style>

</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main">
    <div class="hero">
        <div class="request-copy"><h1><?php echo supply_h($pageHeading); ?></h1><p><?php echo supply_h($pageIntro); ?></p>
            <?php if ($isAdmin): ?><div class="tabs">
                <?php if ($canInventory): ?><a class="tab <?php echo $mode==='requests'?'active':''; ?>" href="admin_supplies.php?mode=requests">Processing</a><a class="tab <?php echo $mode==='inventory'?'active':''; ?>" href="admin_supplies.php?mode=inventory">Inventory</a><a class="tab <?php echo $mode==='movements'?'active':''; ?>" href="admin_supplies.php?mode=movements">Stock Movements</a><a class="tab <?php echo $mode==='reports'?'active':''; ?>" href="admin_supplies.php?mode=reports">Reports</a><?php endif; ?>
                <a class="tab <?php echo $mode==='history'?'active':''; ?>" href="admin_supplies.php?mode=history">History</a>
            </div><?php endif; ?>
        </div>
        <span class="pill blue"><?php echo supply_h($isBranch ? $branch . ' BRANCH' : ($isStockControl ? 'STOCK CONTROL' : ($department ?: $role))); ?></span>
    </div>

    <?php if ($success !== ''): ?>
        <?php if ($isRequester): ?><div class="branch-toast success" id="branchServerToast"><?php echo supply_h($success); ?></div><?php else: ?><div class="alert success"><?php echo supply_h($success); ?></div><?php endif; ?>
    <?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert error"><?php echo supply_h($error); ?></div><?php endif; ?>

    <?php if (!($isRequester && $mode === 'request' && $branchView === 'catalog')): ?>
        <div class="grid branch-kpi-grid" style="margin-bottom:18px">
            <?php if ($isBranch): ?>
                <div class="stat"><span>Waiting for ADL</span><strong><?php echo $kpiPendingAdl; ?></strong></div>
                <div class="stat"><span>Approved</span><strong><?php echo $kpiApproved; ?></strong></div>
                <div class="stat"><span>Ready for Release</span><strong><?php echo $kpiReady; ?></strong></div>
                <div class="stat"><span>Needs Your Action</span><strong><?php echo $kpiBranchAction; ?></strong></div>
            <?php elseif ($isStockControl): ?>
                <div class="stat"><span>For Admin Office</span><strong><?php echo $kpiDirectPending; ?></strong></div>
                <div class="stat"><span>Processing</span><strong><?php echo $kpiRequesterProcessing; ?></strong></div>
                <div class="stat"><span>Ready for Release</span><strong><?php echo $kpiReady; ?></strong></div>
                <div class="stat"><span>Needs Stock Control Action</span><strong><?php echo $kpiRequesterAction; ?></strong></div>
            <?php elseif ($isAdl): ?>
                <div class="stat"><span>Waiting for Approval</span><strong><?php echo $kpiPendingAdl; ?></strong></div>
                <div class="stat"><span>Approved Today</span><strong><?php echo $kpiApprovedToday; ?></strong></div>
                <div class="stat"><span>Declined Today</span><strong><?php echo $kpiDeclinedToday; ?></strong></div>
                <div class="stat"><span>Approval History</span><strong><?php echo max(0, count($requests)-$kpiPendingAdl); ?></strong></div>
            <?php else: ?>
                <div class="stat"><span>To Process</span><strong><?php echo $kpiToProcess; ?></strong></div>
                <div class="stat"><span>Ready for Release</span><strong><?php echo $kpiReady; ?></strong></div>
                <div class="stat"><span>Released Today</span><strong><?php echo $kpiReleasedToday; ?></strong></div>
                <a class="stat stat-link" href="admin_supplies.php?mode=inventory&stock_status=alert" title="Open low and out-of-stock supplies"><span>Stock Alerts</span><strong><?php echo $kpiLow; ?></strong></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'request' && $isRequester && $branchView === 'catalog'): ?>
        <?php if ($revisionDraft): ?><div class="panel" style="border-color:#c9daf7;background:#f7faff"><h2 style="margin-top:0">Revised Request Draft</h2><p class="meta">Copied from <?php echo supply_h($revisionDraft['source_request_no']); ?>. Review the items and quantities before submitting a new request number.</p><?php if (trim((string)$revisionDraft['adl_note']) !== ''): ?><div class="note"><b>ADL Decline Note:</b> <?php echo nl2br(supply_h($revisionDraft['adl_note'])); ?></div><?php endif; ?></div><?php endif; ?>
        <form method="POST" id="supplyRequestForm" novalidate>
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="create_request">
            <input type="hidden" name="revision_of_request_id" id="revisionOfRequestId" value="<?php echo intval($revisionDraft['revision_of_request_id'] ?? 0); ?>">
            <input type="hidden" name="purpose" id="requestPurpose">
            <input type="hidden" name="date_needed" id="requestDateNeeded">
            <div class="branch-request-layout" id="branchCatalog">
                <section class="branch-catalog-card">
                    <div class="branch-section-head">
                        <div><h2>Supply Catalog</h2><p>Check current availability, then add the supplies you need.</p></div>
                        <div class="catalog-head-meta">
                            <span class="catalog-count" id="catalogResultCount">0 supplies</span>
                            <span class="catalog-freshness">Availability refreshed <?php echo supply_h(date('M j, Y g:i A')); ?></span>
                        </div>
                    </div>
                    <div class="catalog-toolbar">
                        <div class="form-group catalog-search"><label>Search Supplies</label><input type="search" id="catalogSearch" placeholder="Search by item, code, category, or keyword" autocomplete="off"></div>
                        <div class="form-group"><label>Category</label><select id="catalogCategory"><option value="">All Categories</option></select></div>
                        <div class="form-group"><label>Availability</label><select id="catalogAvailability"><option value="all">All Supplies</option><option value="available">Available</option><option value="out">Out of Stock</option></select></div>
                        <button type="button" class="btn btn-primary" id="catalogSearchBtn">Search</button>
                        <button type="button" class="btn btn-light" id="catalogClearBtn">Clear</button>
                    </div>
                    <div class="catalog-table-header" aria-hidden="true"><span>Item</span><span>Category / Code</span><span>Status</span><span>Action</span></div>
                    <div class="catalog-grid" id="catalogGrid" aria-live="polite"></div>
                    <div class="catalog-empty" id="catalogEmpty" hidden><strong>No supplies found.</strong><span>Try a different search, category, or availability filter.</span></div>
                    <div class="catalog-pagination" id="catalogPagination"></div>
                    <p class="catalog-help">Out-of-stock items remain visible for reference but cannot be added to a new request.</p>
                </section>

                <aside class="request-cart-card" id="requestCartPanel" aria-label="Supply request cart" aria-hidden="true">
                    <div class="cart-head"><div><h2>Request Cart</h2><p id="cartSummaryText">No supplies added yet.</p></div><button type="button" class="cart-mobile-close" id="cartMobileClose" aria-label="Close cart">×</button></div>
                    <div class="cart-empty" id="cartEmpty"><strong>Your cart is empty.</strong><span>Add available supplies from the catalog to begin.</span></div>
                    <div class="cart-items" id="requestItems"></div>
                    <div class="cart-total"><span>Total Requested Quantity</span><strong id="cartTotalQty">0</strong></div>
                    <button type="button" class="btn btn-primary cart-review-btn" id="reviewRequestBtn" disabled>Review Request</button>
                    <p class="cart-save-note" id="cartSaveNote">Draft cart is saved automatically on this device.</p>
                </aside>
            </div>
        </form>

        <div class="branch-toast" id="branchClientToast" hidden role="status" aria-live="polite"></div>
        <div class="branch-cart-backdrop" id="branchCartBackdrop"></div>
        <button type="button" class="mobile-cart-button" id="mobileCartButton" aria-label="Open request cart"><span>Request Cart</span><b id="mobileCartCount">0</b></button>

        <div class="drawer-backdrop" id="requestReviewBackdrop"></div>
        <aside class="stock-drawer review-drawer" id="requestReviewDrawer" aria-hidden="true">
            <div class="drawer-head"><div><h2>Review Supply Request</h2><p><?php echo supply_h($isStockControl ? 'Complete the request details, then send directly to Admin Office.' : 'Complete the request details, then submit to ADL.'); ?></p></div><button type="button" class="drawer-close" id="requestReviewClose">×</button></div>
            <div class="drawer-body">
                <div class="review-summary-grid"><div><span><?php echo $isStockControl ? 'Requester' : 'Branch'; ?></span><b><?php echo supply_h($requesterUnit); ?></b></div><div><span>Items</span><b id="reviewItemCount">0</b></div><div><span>Total Quantity</span><b id="reviewTotalQty">0</b></div></div>
                <div class="review-form-grid">
                    <div class="form-group review-purpose-field"><label for="reviewPurposeInput">Purpose / Justification *</label><textarea id="reviewPurposeInput" maxlength="1000" placeholder="Explain why these supplies are needed."></textarea></div>
                    <div class="form-group"><label for="reviewDateNeededInput">Date Needed</label><input type="date" id="reviewDateNeededInput" min="<?php echo date('Y-m-d'); ?>"></div>
                </div>
                <div class="review-items" id="reviewItems"></div>
                <div class="review-warning" id="reviewWarnings" hidden></div>
                <div class="review-validation" id="reviewValidation" hidden role="alert"></div>
                <div class="drawer-actions"><button type="button" class="btn btn-light" id="backToCartBtn">Back to Cart</button><button type="button" class="btn btn-primary" id="submitReviewedRequestBtn"><?php echo $isStockControl ? 'Send to Admin Office' : 'Submit to ADL'; ?></button></div>
            </div>
        </aside>
    <?php endif; ?>

    <?php if ($mode === 'inventory' && $canInventory): ?>
        <div class="panel">
            <div class="section-title inventory-title-row">
                <div>
                    <h2>Supply Inventory</h2>
                    <div class="meta">Manage supply items and stock settings in one place. Every stock change is recorded in the movement history.</div>
                </div>
                <div class="master-actions">
                    <button type="button" class="btn btn-primary" id="addSupplyBtn">+ Add Supply</button>
                    <button type="button" class="btn btn-light" id="manageListsBtn">Categories & UOM</button>
                    <button type="button" class="btn btn-light" id="importExportBtn">Import / Export</button>
                </div>
            </div>

            <form method="GET" class="inventory-toolbar inventory-toolbar-wide">
                <input type="hidden" name="mode" value="inventory">
                <div class="form-group search-wide">
                    <label>Search</label>
                    <input type="search" name="q" value="<?php echo supply_h($inventorySearch); ?>" placeholder="Item, code, alias, supplier, category, or UOM">
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category">
                        <option value="">All Categories</option>
                        <?php foreach ($inventoryCategories as $categoryOption): ?>
                            <option value="<?php echo supply_h($categoryOption); ?>" <?php echo $inventoryCategory === $categoryOption ? 'selected' : ''; ?>><?php echo supply_h($categoryOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Stock Status</label>
                    <select name="stock_status">
                        <option value="all" <?php echo $inventoryStatus === 'all' ? 'selected' : ''; ?>>All Stock Levels</option>
                        <option value="alert" <?php echo $inventoryStatus === 'alert' ? 'selected' : ''; ?>>Low / Out of Stock</option>
                        <option value="out" <?php echo $inventoryStatus === 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                        <option value="low" <?php echo $inventoryStatus === 'low' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="normal" <?php echo $inventoryStatus === 'normal' ? 'selected' : ''; ?>>Normal Stock</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Item Status</label>
                    <select name="item_status">
                        <option value="all" <?php echo $inventoryItemStatus === 'all' ? 'selected' : ''; ?>>Active & Inactive</option>
                        <option value="active" <?php echo $inventoryItemStatus === 'active' ? 'selected' : ''; ?>>Active Only</option>
                        <option value="inactive" <?php echo $inventoryItemStatus === 'inactive' ? 'selected' : ''; ?>>Inactive Only</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">Search</button>
                <a class="btn btn-light" href="admin_supplies.php?mode=inventory">Clear</a>
            </form>

            <div class="inventory-summary">
                <span class="summary-chip">Total <strong id="inventoryTotalItems"><?php echo $inventoryTotalItems; ?></strong></span>
                <span class="summary-chip">Active <strong id="inventoryActiveCount"><?php echo $inventoryActiveCount; ?></strong></span>
                <span class="summary-chip">Inactive <strong id="inventoryInactiveCount"><?php echo $inventoryInactiveCount; ?></strong></span>
                <span class="summary-chip">Low Stock <strong id="inventoryLowCount"><?php echo $inventoryLowCount; ?></strong></span>
                <span class="summary-chip">Out of Stock <strong id="inventoryOutCount"><?php echo $inventoryOutCount; ?></strong></span>
                <?php if ($inventorySearch !== '' || $inventoryCategory !== '' || $inventoryStatus !== 'all' || $inventoryItemStatus !== 'all'): ?>
                    <span class="summary-chip">Filtered <strong><?php echo $inventoryTotalFiltered; ?></strong></span>
                <?php endif; ?>
            </div>

            <div class="bulk-bar" id="bulkBar" hidden>
                <div><strong id="bulkCount">0</strong> item(s) selected</div>
                <div class="bulk-actions"><button type="button" class="btn btn-light" id="bulkActivateBtn">Activate</button><button type="button" class="btn btn-danger" id="bulkDeactivateBtn">Deactivate</button><button type="button" class="btn btn-light" id="bulkClearBtn">Clear</button></div>
            </div>

            <div class="inventory-result-line">
                <span>Showing <?php echo $inventoryFrom; ?>–<?php echo $inventoryTo; ?> of <?php echo $inventoryTotalFiltered; ?> matching item(s)</span>
                <span>Out-of-stock and low-stock active items are prioritized.</span>
            </div>

            <div class="table-wrap inventory-table"><table><thead><tr><th class="select-col"><input type="checkbox" id="selectAllItems" aria-label="Select all items on this page"></th><th>Item</th><?php if ($canSeeSupplyPrices): ?><th>Unit Price</th><?php endif; ?><th>On Hand</th><th>Reserved</th><th>Available</th><th>Threshold / Target</th><th>Status</th><th>Action</th></tr></thead><tbody>
            <?php foreach ($inventoryItems as $item):
                $available=(float)$item['available_qty'];$threshold=(float)$item['threshold_qty'];$target=(float)($item['target_stock_qty']??0);$itemId=intval($item['id']);
                $isActive=intval($item['is_active'])===1;$rowClass=!$isActive?'inactive':($available<=0?'out':($available<=$threshold?'low':''));
                $statusLabel=!$isActive?'Inactive':($available<=0?'Out of Stock':($available<=$threshold?'Low Stock':'Normal'));
                $statusClass=!$isActive?'gray':($available<=0?'red':($available<=$threshold?'orange':'green'));
            ?>
                <tr id="inventory-row-<?php echo $itemId; ?>" class="<?php echo $rowClass; ?>" data-item-id="<?php echo $itemId; ?>">
                    <td class="select-col"><input type="checkbox" class="item-select" value="<?php echo $itemId; ?>" aria-label="Select <?php echo supply_h($item['item_description']); ?>"></td>
                    <td>
                        <div class="item-cell">
                            <?php if (!empty($item['item_photo_path'])): ?><img class="item-thumb" src="<?php echo supply_h($item['item_photo_path']); ?>" alt=""><?php else: ?><span class="item-thumb placeholder">▦</span><?php endif; ?>
                            <div><b class="item-name"><?php echo supply_h($item['item_description']); ?></b><div class="meta item-meta"><span class="item-category-code"><?php echo supply_h($item['category'].' • '.$item['item_code'].($item['is_accountable']?' • ACCOUNTABLE':'')); ?></span><?php if (!empty($item['merged_into_item_id'])): ?><span class="pill gray">Merged</span><?php endif; ?></div><?php if (!empty($item['preferred_supplier'])): ?><div class="supplier-line">Supplier: <?php echo supply_h($item['preferred_supplier']); ?></div><?php endif; ?></div>
                        </div>
                    </td>
                    <?php if ($canSeeSupplyPrices): ?><td class="cell-unit-price"><b><?php echo supply_h(supply_money($item['unit_price'])); ?></b><div class="meta">per <?php echo supply_h(strtolower((string)$item['uom'])); ?></div></td><?php endif; ?>
                    <td class="cell-on-hand"><?php echo supply_num($item['on_hand_qty']).' '.supply_h($item['uom']); ?></td>
                    <td class="cell-reserved"><?php echo supply_num($item['reserved_qty']); ?></td>
                    <td class="cell-available"><b><?php echo supply_num($available); ?></b></td>
                    <td class="cell-threshold"><span class="threshold-value"><?php echo supply_num($threshold); ?></span><div class="meta target-value">Target: <?php echo supply_num($target); ?></div></td>
                    <td class="cell-status"><span class="pill <?php echo $statusClass; ?>"><?php echo $statusLabel; ?></span></td>
                    <td>
                        <div class="row-actions">
                            <button type="button" class="btn btn-light inv-led-btn" data-led="inv-led-<?php echo $itemId; ?>" aria-expanded="false" aria-controls="inv-led-<?php echo $itemId; ?>">Ledger</button>
                            <button type="button" class="btn btn-primary manage-stock-btn" data-item-id="<?php echo $itemId; ?>" <?php echo !$isActive||!empty($item['merged_into_item_id'])?'disabled':''; ?>>Manage Stock</button>
                            <div class="more-menu">
                                <button type="button" class="more-menu-toggle" aria-label="More actions" aria-expanded="false">⋮</button>
                                <div class="more-menu-list">
                                    <button type="button" class="edit-settings-btn" data-item-id="<?php echo $itemId; ?>">Edit Supply Details</button>
                                    <button type="button" class="toggle-active-btn" data-item-id="<?php echo $itemId; ?>" <?php echo !empty($item['merged_into_item_id'])?'disabled':''; ?>><?php echo $isActive?'Deactivate Item':'Reactivate Item'; ?></button>
                                    <button type="button" class="view-history-btn" data-item-id="<?php echo $itemId; ?>">View Stock History</button>
                                    <button type="button" class="view-changes-btn" data-item-id="<?php echo $itemId; ?>">View Change History</button>
                                    <button type="button" class="merge-item-btn" data-item-id="<?php echo $itemId; ?>" <?php echo !empty($item['merged_into_item_id'])?'disabled':''; ?>>Merge Duplicate</button>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <tr class="inv-led-row" id="inv-led-<?php echo $itemId; ?>" hidden><td colspan="<?php echo $canSeeSupplyPrices ? 9 : 8; ?>">
                    <?php $led = $inventoryLedger[$itemId] ?? ['n'=>0,'rows'=>[]]; ?>
                    <div class="inv-led"><div class="inv-led-head"><b>Stock Ledger</b><span>On hand now: <b><?php echo supply_num($item['on_hand_qty']) . ' ' . supply_h($item['uom']); ?></b></span></div>
                    <?php if ($led['rows']): ?><table class="inv-led-tb"><thead><tr><th>Date</th><th>Details</th><th class="r">Stock In</th><th class="r">Stock Out</th><th class="r">Balance</th></tr></thead><tbody>
                    <?php foreach ($led['rows'] as $lr): $d = (float)$lr['after_on_hand']-(float)$lr['before_on_hand']; ?>
                        <tr><td><?php echo supply_h(date('m/d/Y', strtotime($lr['created_at']))); ?></td><td><?php echo supply_h(supply_movement_type_label($lr['movement_type']) . ($lr['dest'] ? ' — ' . $lr['dest'] : '')); ?></td><td class="r"><?php echo $d>0 ? '+'.supply_num($d) : ''; ?></td><td class="r out"><?php echo $d<0 ? '-'.supply_num(abs($d)) : ''; ?></td><td class="r"><?php echo supply_num($lr['after_on_hand']); ?></td></tr>
                    <?php endforeach; ?></tbody></table>
                    <a class="btn btn-light" href="admin_supplies.php?<?php echo supply_h(http_build_query(['mode'=>'movements','item_id'=>$itemId,'from'=>'2000-01-01','to'=>date('Y-m-d')])); ?>">View all <?php echo intval($led['n']); ?> movements</a>
                    <?php else: ?><div class="meta">No stock movements recorded yet.</div><?php endif; ?></div>
                </td></tr>
            <?php endforeach; if (!$inventoryItems): ?>
                <tr><td colspan="<?php echo $canSeeSupplyPrices ? 9 : 8; ?>" class="inventory-empty">No inventory items match the selected search or filters.</td></tr>
            <?php endif; ?></tbody></table></div>

            <?php if ($inventoryTotalPages > 1):
                $inventoryBaseParams = ['mode'=>'inventory','q'=>$inventorySearch,'category'=>$inventoryCategory,'stock_status'=>$inventoryStatus,'item_status'=>$inventoryItemStatus];
                $pageStart = max(1, $inventoryPage - 2);
                $pageEnd = min($inventoryTotalPages, $inventoryPage + 2);
            ?>
                <nav class="pagination" aria-label="Inventory pagination">
                    <?php $previousPage = max(1, $inventoryPage - 1); ?>
                    <a class="page-link <?php echo $inventoryPage <= 1 ? 'disabled' : ''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($inventoryBaseParams,['page'=>$previousPage]))); ?>">Previous</a>
                    <?php if ($pageStart > 1): ?><a class="page-link" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($inventoryBaseParams,['page'=>1]))); ?>">1</a><?php if ($pageStart > 2): ?><span class="page-gap">…</span><?php endif; ?><?php endif; ?>
                    <?php for ($pageNo=$pageStart; $pageNo<=$pageEnd; $pageNo++): ?><a class="page-link <?php echo $pageNo === $inventoryPage ? 'active' : ''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($inventoryBaseParams,['page'=>$pageNo]))); ?>"><?php echo $pageNo; ?></a><?php endfor; ?>
                    <?php if ($pageEnd < $inventoryTotalPages): ?><?php if ($pageEnd < $inventoryTotalPages - 1): ?><span class="page-gap">…</span><?php endif; ?><a class="page-link" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($inventoryBaseParams,['page'=>$inventoryTotalPages]))); ?>"><?php echo $inventoryTotalPages; ?></a><?php endif; ?>
                    <?php $nextPage = min($inventoryTotalPages, $inventoryPage + 1); ?><a class="page-link <?php echo $inventoryPage >= $inventoryTotalPages ? 'disabled' : ''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($inventoryBaseParams,['page'=>$nextPage]))); ?>">Next</a>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'inventory' && $canInventory): ?>
        <script>document.addEventListener('click',function(e){var b=e.target.closest('.inv-led-btn');if(!b)return;var p=document.getElementById(b.getAttribute('data-led'));if(!p)return;var o=p.hidden;p.hidden=!o;b.setAttribute('aria-expanded',o?'true':'false');});</script>
        <div class="drawer-backdrop" id="stockDrawerBackdrop"></div>
        <aside class="stock-drawer" id="stockDrawer" aria-hidden="true" aria-labelledby="stockDrawerTitle">
            <div class="drawer-head">
                <div><h2 id="stockDrawerTitle">Manage Stock</h2><p id="stockDrawerSubtitle">Update one item with a clear before-and-after preview.</p></div>
                <button type="button" class="drawer-close" id="stockDrawerClose" aria-label="Close">×</button>
            </div>
            <div class="drawer-body">
                <section class="drawer-view" id="stockManageView">
                    <div class="drawer-item-card"><strong id="manageItemName">Supply item</strong><div class="meta" id="manageItemMeta"></div><div class="drawer-stats"><div class="drawer-stat"><span>On Hand</span><b id="manageOnHand">0</b></div><div class="drawer-stat"><span>Reserved</span><b id="manageReserved">0</b></div><div class="drawer-stat"><span>Available</span><b id="manageAvailable">0</b></div></div></div>
                    <form method="POST" id="stockMovementForm"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="item_id" id="movementItemId"><input type="hidden" name="reason" id="movementReason">
                        <div class="form-group"><label>Movement Type</label><select name="action" id="movementAction"><option value="stock_in">Stock In</option><option value="stock_adjust">Adjustment</option></select></div>
                        <div class="form-group" id="directionGroup" style="margin-top:11px"><label>Direction</label><select name="direction" id="movementDirection"><option value="ADD">Add</option><option value="DEDUCT">Deduct</option></select></div>
                        <div class="form-group" style="margin-top:11px"><label>Quantity</label><input required type="number" step="0.01" min="0.01" name="quantity" id="movementQuantity" inputmode="decimal"><div class="quick-qty"><button type="button" data-qty="1">+1</button><button type="button" data-qty="5">+5</button><button type="button" data-qty="10">+10</button><button type="button" data-qty="20">+20</button></div></div>
                        <div class="form-group" style="margin-top:11px"><label>Reference <span class="meta">(optional)</span></label><input name="reference_no" id="movementReference" placeholder="PO / DR / Count sheet — auto-generated if blank"></div>
                        <div class="form-group" style="margin-top:11px"><label>Reason</label><select id="movementReasonPreset"><option value="">Select reason...</option><option>Initial Inventory</option><option>Purchase Delivery</option><option>Physical Count Correction</option><option>Damaged Item</option><option>Expired Item</option><option>Returned Stock</option><option value="OTHER">Other</option></select></div>
                        <div class="form-group" id="otherReasonGroup" style="display:none;margin-top:11px"><label>Other Reason</label><input id="movementOtherReason" placeholder="Enter a specific reason"></div>
                        <div class="stock-preview" id="stockPreview"><div class="stock-preview-row"><span>Current Stock</span><strong id="previewCurrent">0</strong></div><div class="stock-preview-row"><span>Movement</span><strong id="previewMovement">+0</strong></div><div class="stock-preview-row"><span>Stock After Action</span><strong class="preview-result" id="previewResult">0</strong></div><div class="preview-message" id="previewMessage">Enter a quantity to preview the result.</div></div>
                        <div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Cancel</button><button type="submit" class="btn btn-success" id="confirmMovementBtn">Confirm Stock Movement</button></div>
                    </form><div class="recent-movement"><h3>Most Recent Movement</h3><div id="recentMovementContent"></div></div>
                </section>

                <section class="drawer-view" id="supplyDetailsView" hidden>
                    <form method="POST" enctype="multipart/form-data" id="supplyDetailsForm"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="save_supply_item"><input type="hidden" name="item_id" id="detailsItemId"><input type="hidden" name="confirm_similar" id="detailsConfirmSimilar" value="0">
                        <div class="drawer-item-card"><div class="details-photo-wrap"><img id="detailsPhotoPreview" class="details-photo" alt="" hidden><span id="detailsPhotoPlaceholder" class="details-photo placeholder">▦</span><div><strong id="detailsHeading">New Supply</strong><div class="meta" id="detailsCode">Item code will be generated automatically.</div></div></div></div>
                        <div class="form-group"><label>Item Description *</label><input required maxlength="180" name="item_description" id="detailsDescription" placeholder="e.g., BONDPAPER - A4"></div>
                        <div class="form-grid compact-two" style="margin-top:11px"><div class="form-group"><label>Category *</label><select required name="category" id="detailsCategory"><option value="">Select category...</option><?php foreach($supplyCategoryOptions as $option): if(!intval($option['is_active']))continue; ?><option value="<?php echo supply_h($option['name']); ?>"><?php echo supply_h($option['name']); ?></option><?php endforeach; ?></select></div><div class="form-group"><label>UOM *</label><select required name="uom" id="detailsUom"><option value="">Select UOM...</option><?php foreach($supplyUomOptions as $option): if(!intval($option['is_active']))continue; ?><option value="<?php echo supply_h($option['name']); ?>"><?php echo supply_h($option['name']); ?></option><?php endforeach; ?></select></div></div>
                        <?php if ($canSeeSupplyPrices): ?><div class="form-group" style="margin-top:11px"><label>Unit Price (PHP)</label><input type="number" min="0" step="0.01" name="unit_price" id="detailsUnitPrice" placeholder="Leave blank for N/A"><div class="filter-note">Visible and editable only by Admin Office.</div></div><?php endif; ?>
                        <div class="form-grid compact-two" style="margin-top:11px"><div class="form-group"><label>Low-Stock Threshold</label><input required type="number" min="0" step="0.01" name="threshold_qty" id="detailsThreshold" value="0"></div><div class="form-group"><label>Target Stock</label><input required type="number" min="0" step="0.01" name="target_stock_qty" id="detailsTarget" value="0"></div></div>
                        <div class="form-group" style="margin-top:11px"><label>Preferred Supplier</label><input maxlength="180" name="preferred_supplier" id="detailsSupplier" placeholder="Optional"></div>
                        <div class="form-group" style="margin-top:11px"><label>Search Aliases</label><textarea maxlength="1000" name="search_aliases" id="detailsAliases" placeholder="Comma-separated alternate names, e.g., A4 paper, copy paper"></textarea></div>
                        <div class="form-group" style="margin-top:11px"><label>Item Photo</label><input type="file" accept="image/jpeg,image/png,image/webp" name="item_photo" id="detailsPhoto"><div class="filter-note">Optional JPG, PNG, or WEBP up to 3MB.</div><label class="drawer-toggle" id="removePhotoLabel" hidden><input type="checkbox" name="remove_photo" value="1" id="detailsRemovePhoto"> Remove current photo</label></div>
                        <label class="drawer-toggle"><input type="checkbox" name="is_accountable" id="detailsAccountable"> <span>Accountable item</span></label>
                        <label class="drawer-toggle"><input type="checkbox" name="is_active" id="detailsActive" checked> <span>Active and available for new Branch / Stock Control requests</span></label>
                        <div class="note compact-note">Initial stock is intentionally excluded. Use Manage Stock after saving so every balance change is logged.</div>
                        <div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Cancel</button><button type="submit" class="btn btn-primary" id="saveSupplyBtn">Save Supply</button></div>
                    </form>
                </section>

                <section class="drawer-view" id="stockHistoryView" hidden><div class="drawer-item-card"><strong id="historyItemName">Supply item</strong><div class="meta" id="historyItemMeta"></div></div><div class="history-list"><h3>Recent Stock History</h3><div id="stockHistoryContent"></div></div><div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Close</button></div></section>
                <section class="drawer-view" id="changeHistoryView" hidden><div class="drawer-item-card"><strong id="changeItemName">Supply item</strong><div class="meta" id="changeItemMeta"></div></div><div class="history-list"><h3>Supply Master Change History</h3><div id="changeHistoryContent"></div></div><div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Close</button></div></section>

                <section class="drawer-view" id="masterListsView" hidden>
                    <div class="note compact-note">Categories and UOMs can be added, renamed, deactivated, and reactivated without editing code. Renaming updates existing supply records.</div>
                    <div class="master-list-section"><h3>Categories</h3><form class="list-add-form" data-list-type="CATEGORY"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="operation" value="ADD"><input type="hidden" name="list_type" value="CATEGORY"><input name="name" maxlength="100" placeholder="New category" required><button class="btn btn-primary">Add</button></form><div class="master-list-items"><?php foreach($supplyCategoryOptions as $option): ?><form class="list-row-form" data-original="<?php echo supply_h($option['name']); ?>"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="list_type" value="CATEGORY"><input type="hidden" name="list_id" value="<?php echo intval($option['id']); ?>"><input name="name" value="<?php echo supply_h($option['name']); ?>" maxlength="100"><button name="operation" value="UPDATE" class="btn btn-light">Rename</button><button name="operation" value="TOGGLE" class="btn <?php echo intval($option['is_active'])?'btn-danger':'btn-success'; ?>"><?php echo intval($option['is_active'])?'Deactivate':'Activate'; ?></button></form><?php endforeach; ?></div></div>
                    <div class="master-list-section"><h3>Units of Measure</h3><form class="list-add-form" data-list-type="UOM"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="operation" value="ADD"><input type="hidden" name="list_type" value="UOM"><input name="name" maxlength="30" placeholder="New UOM" required><button class="btn btn-primary">Add</button></form><div class="master-list-items"><?php foreach($supplyUomOptions as $option): ?><form class="list-row-form"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="save_supply_list"><input type="hidden" name="list_type" value="UOM"><input type="hidden" name="list_id" value="<?php echo intval($option['id']); ?>"><input name="name" value="<?php echo supply_h($option['name']); ?>" maxlength="30"><button name="operation" value="UPDATE" class="btn btn-light">Rename</button><button name="operation" value="TOGGLE" class="btn <?php echo intval($option['is_active'])?'btn-danger':'btn-success'; ?>"><?php echo intval($option['is_active'])?'Deactivate':'Activate'; ?></button></form><?php endforeach; ?></div></div>
                </section>

                <section class="drawer-view" id="importExportView" hidden>
                    <div class="drawer-item-card"><strong>Supply Master Import / Export</strong><div class="meta">Excel can open the exported CSV. Stock balances in exported files are read-only and never imported.</div></div>
                    <div class="export-buttons"><a class="btn btn-success" href="admin_supplies.php?mode=inventory&master_export=csv">Export Current Supply Master</a><a class="btn btn-light" href="admin_supplies.php?mode=inventory&master_export=template">Download Blank Template</a></div>
                    <form method="POST" enctype="multipart/form-data" id="masterImportForm" style="margin-top:18px"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="import_supply_master"><div class="form-group"><label>Supply Master CSV</label><input required type="file" accept=".csv,text/csv" name="master_file"></div><div class="form-group" style="margin-top:11px"><label>Import Mode</label><select name="import_mode"><option value="ADD_ONLY">Add New Items Only</option><option value="UPDATE_BY_CODE">Add New + Update Existing by Item Code</option></select></div><label class="drawer-toggle"><input type="checkbox" name="allow_similar" value="1"> <span>Allow similar item names after manual review</span></label><div class="note compact-note">The import is all-or-nothing. If one row is invalid, no rows are saved. Inventory quantities are not changed.</div><div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Cancel</button><button class="btn btn-primary" id="importMasterBtn">Import CSV</button></div></form>
                </section>

                <section class="drawer-view" id="mergeSupplyView" hidden>
                    <div class="drawer-item-card"><strong id="mergeSourceName">Duplicate supply</strong><div class="meta" id="mergeSourceMeta"></div></div>
                    <form method="POST" id="mergeSupplyForm"><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="merge_supply_item"><input type="hidden" name="source_item_id" id="mergeSourceId"><div class="form-group"><label>Primary Supply Item</label><select required name="target_item_id" id="mergeTargetId"><option value="">Select primary item...</option><?php foreach($supplyMergeOptions as $option): ?><option value="<?php echo intval($option['id']); ?>"><?php echo supply_h($option['item_description'].' — '.$option['item_code'].' — '.$option['category']); ?></option><?php endforeach; ?></select></div><div class="note compact-note" style="margin-top:12px">The duplicate will be deactivated. Its available stock is transferred automatically to the primary item. Historical requests remain linked to the original item for audit traceability.</div><div class="drawer-actions"><button type="button" class="btn btn-light drawer-cancel">Cancel</button><button class="btn btn-danger" id="confirmMergeBtn">Merge & Archive Duplicate</button></div></form>
                </section>
            </div>
        </aside>
        <form method="POST" id="bulkSupplyForm" hidden><?php echo csrf_field(); ?><input type="hidden" name="ajax" value="1"><input type="hidden" name="action" value="bulk_supply_status"><input type="hidden" name="active" id="bulkActiveValue"></form>
        <div class="drawer-toast" id="inventoryToast" role="status" aria-live="polite"></div>
    <?php endif; ?>

    <?php if ($mode === 'movements' && $canInventory):
        $movementQueryParams = [
            'mode'=>'movements','from'=>$movementFilters['from'],'to'=>$movementFilters['to'],'flow'=>$movementFilters['flow'],
            'item_id'=>$movementFilters['item_id'],'movement_category'=>$movementFilters['category'],'movement_branch'=>$movementFilters['branch'],
            'movement_user'=>$movementFilters['user'],'movement_q'=>$movementFilters['q'],'movement_dest'=>$movementFilters['dest']
        ];
        $mvToday = date('Y-m-d');
        $mvPresets = [
            'Today'=>[$mvToday,$mvToday],'Last 7 days'=>[date('Y-m-d',strtotime('-6 days')),$mvToday],'This month'=>[date('Y-m-01'),$mvToday],
            'Last month'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('last day of last month'))],
            'This quarter'=>[date('Y-m-01',strtotime(date('Y').'-'.(floor((date('n')-1)/3)*3+1).'-01')),$mvToday],
            'This year'=>[date('Y-01-01'),$mvToday],'All time'=>['2000-01-01',$mvToday]
        ];
        $mvPresetUrl = function($range) use ($movementQueryParams) { return 'admin_supplies.php?' . http_build_query(array_merge($movementQueryParams,['from'=>$range[0],'to'=>$range[1]])); };
        $mvDestUrl = function($dest) use ($movementQueryParams) { return 'admin_supplies.php?' . http_build_query(array_merge($movementQueryParams,['movement_dest'=>$dest])); };
        $mvLastMonth = '';
        $movementExportCsv = 'admin_supplies.php?' . http_build_query(array_merge($movementQueryParams,['movement_export'=>'csv']));
        $movementExportExcel = 'admin_supplies.php?' . http_build_query(array_merge($movementQueryParams,['movement_export'=>'excel']));
    ?>
        <div class="panel">
            <div class="section-title movement-header">
                <div><h2><?php echo $movementItemHead ? 'Stock Ledger — ' . supply_h($movementItemHead['item_description']) : 'Stock Movement Ledger'; ?></h2><div class="meta"><?php echo $movementItemHead ? supply_h($movementItemHead['item_code'] . ' • On hand now: ' . supply_num($movementItemHead['on_hand_qty']) . ' ' . $movementItemHead['uom']) . ' • <a href="admin_supplies.php?mode=inventory">Back to Inventory</a>' : 'Review inventory receipts, releases, adjustments, reservations, and corrections in one searchable ledger.'; ?></div></div>
                <div class="export-group"><a class="btn btn-light" href="<?php echo supply_h($movementExportCsv); ?>">Export CSV</a><a class="btn btn-success" href="<?php echo supply_h($movementExportExcel); ?>">Export Excel</a><button type="button" class="btn btn-light" onclick="window.print()">PDF</button></div>
            </div>
            <div class="mv-presets" aria-label="Date range presets"><?php foreach ($mvPresets as $label => $range): $on = $movementFilters['from']===$range[0] && $movementFilters['to']===$range[1]; ?><a class="mv-preset <?php echo $on?'active':''; ?>" href="<?php echo supply_h($mvPresetUrl($range)); ?>"><?php echo supply_h($label); ?></a><?php endforeach; ?><span class="mv-preset-note">or pick From / To below</span></div>
            <form method="GET" class="movement-toolbar">
                <input type="hidden" name="mode" value="movements">
                <div class="movement-filter-grid movement-filter-primary">
                    <div class="form-group movement-search"><label>Search</label><input type="search" name="movement_q" value="<?php echo supply_h($movementFilters['q']); ?>" placeholder="Item, reference, request, reason, user, or branch"></div>
                    <div class="form-group"><label>From</label><input type="date" name="from" value="<?php echo supply_h($movementFilters['from']); ?>"></div>
                    <div class="form-group"><label>To</label><input type="date" name="to" value="<?php echo supply_h($movementFilters['to']); ?>"></div>
                    <div class="form-group"><label>Movement Type</label><select name="flow"><option value="all" <?php echo $movementFilters['flow']==='all'?'selected':''; ?>>All Movements</option><option value="in" <?php echo $movementFilters['flow']==='in'?'selected':''; ?>>IN Only</option><option value="out" <?php echo $movementFilters['flow']==='out'?'selected':''; ?>>OUT Only</option><option value="adjustments" <?php echo $movementFilters['flow']==='adjustments'?'selected':''; ?>>Adjustments & Reversals</option></select></div>
                </div>
                <div class="movement-filter-grid movement-filter-secondary">
                    <div class="form-group"><label>Supply Item</label><select name="item_id"><option value="0">All Items</option><?php foreach($movementItemOptions as $option): ?><option value="<?php echo intval($option['id']); ?>" <?php echo intval($movementFilters['item_id'])===intval($option['id'])?'selected':''; ?>><?php echo supply_h($option['item_description'].' — '.$option['item_code']); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>Category</label><select name="movement_category"><option value="">All Categories</option><?php foreach($movementCategoryOptions as $option): ?><option value="<?php echo supply_h($option); ?>" <?php echo $movementFilters['category']===$option?'selected':''; ?>><?php echo supply_h($option); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>Branch</label><select name="movement_branch"><option value="">All Branches</option><?php foreach($movementBranchOptions as $option): ?><option value="<?php echo supply_h($option); ?>" <?php echo $movementFilters['branch']===$option?'selected':''; ?>><?php echo supply_h($option); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>Processed By</label><select name="movement_user"><option value="">All Users</option><?php foreach($movementUserOptions as $option): ?><option value="<?php echo supply_h($option); ?>" <?php echo $movementFilters['user']===$option?'selected':''; ?>><?php echo supply_h($option); ?></option><?php endforeach; ?></select></div>
                    <div class="movement-filter-actions"><button class="btn btn-primary" type="submit">Apply Filters</button><a class="btn btn-light" href="admin_supplies.php?mode=movements">Clear</a></div>
                </div>
            </form>
            <div class="movement-filter-note">Balances follow the selected date range and item filters. Reservation-only records are excluded from the IN and OUT totals.</div>
        </div>

        <div class="movement-summary-grid">
            <div class="movement-summary-card"><span>Opening Balance</span><strong><?php echo supply_num($movementSummary['opening']); ?></strong><small>At the beginning of the selected period</small></div>
            <div class="movement-summary-card in"><span>Total IN</span><strong>+<?php echo supply_num($movementSummary['total_in']); ?></strong><small>Stock received or restored</small></div>
            <div class="movement-summary-card out"><span>Total OUT</span><strong>-<?php echo supply_num($movementSummary['total_out']); ?></strong><small>Stock released or deducted</small></div>
            <div class="movement-summary-card ending"><span>Ending Balance</span><strong><?php echo supply_num($movementSummary['ending']); ?></strong><small>At the end of the selected period</small></div>
            <div class="movement-summary-card adjustments"><span>Adjustments</span><strong><?php echo intval($movementSummary['adjustments']); ?></strong><small><?php echo intval($movementSummary['count']); ?> total movement records</small></div>
        </div>

        <?php if ($movementDestChips): ?><div class="panel mv-dest"><b>Where it went</b><div class="mv-chips"><?php foreach ($movementDestChips as $dest => $qty): ?><a class="mv-chip <?php echo $movementFilters['dest']===(string)$dest?'active':''; ?>" href="<?php echo supply_h($mvDestUrl($movementFilters['dest']===(string)$dest?'':(string)$dest)); ?>"><?php echo supply_h($dest); ?> <em>-<?php echo supply_num($qty); ?></em></a><?php endforeach; ?><?php if ($movementFilters['dest']!==''): ?><a class="mv-chip clear" href="<?php echo supply_h($mvDestUrl('')); ?>">Show all</a><?php endif; ?></div></div><?php endif; ?>

        <div class="panel movement-list-panel">
            <div class="inventory-result-line"><span>Showing <?php echo $movementFromRow; ?>–<?php echo $movementToRow; ?> of <?php echo $movementTotal; ?> movement(s)</span><span>100 records per page</span></div>
            <div class="movement-table-wrap"><table class="movement-table"><thead><tr><th>Date</th><th>Supply / Movement</th><th>Change</th><th>Balance</th><th>Reference / Destination</th><th>Processed By</th><th>Status</th><th>Action</th></tr></thead><tbody>
                <?php foreach($movementRows as $movement):
                    $isReversed = !empty($movement['reversed_at']);
                    $delta = (float)$movement['delta'];
                    $flowClass = strtolower($movement['flow']);
                    $rowFlowClass = in_array($flowClass,['in','out','system'],true) ? 'flow-'.$flowClass : 'flow-system';
                    $mvMonth = date('F Y',strtotime($movement['created_at']));
                ?>
                    <?php if ($mvMonth !== $mvLastMonth): $mvLastMonth = $mvMonth; ?><tr class="mv-month"><td colspan="8"><?php echo supply_h($mvMonth); ?></td></tr><?php endif; ?>
                    <tr class="movement-row <?php echo $rowFlowClass; ?> <?php echo $isReversed?'reversed':''; ?>">
                        <td data-label="Date" class="movement-date"><b><?php echo supply_h(date('M d, Y',strtotime($movement['created_at']))); ?></b><div class="meta"><?php echo supply_h(date('h:i A',strtotime($movement['created_at']))); ?></div></td>
                        <td data-label="Supply / Movement" class="movement-item"><strong><?php echo supply_h($movement['item_description']); ?></strong><div class="meta"><?php echo supply_h($movement['item_code'].' • '.$movement['category'].' • '.$movement['uom']); ?></div><div class="movement-type-row"><span class="pill <?php echo $movement['flow']==='IN'?'green':($movement['flow']==='OUT'?'red':'gray'); ?>"><?php echo supply_h($movement['type_label']); ?></span><span class="movement-flow-chip <?php echo $flowClass; ?>"><?php echo supply_h($movement['flow']); ?></span></div></td>
                        <td data-label="Change" class="movement-change <?php echo $flowClass; ?>">
                            <?php if($delta>0): ?><strong>+<?php echo supply_num($delta); ?></strong><small><?php echo supply_h($movement['uom']); ?> added</small>
                            <?php elseif($delta<0): ?><strong>-<?php echo supply_num(abs($delta)); ?></strong><small><?php echo supply_h($movement['uom']); ?> deducted</small>
                            <?php else: ?><strong><?php echo supply_num($movement['quantity']); ?> <?php echo supply_h($movement['uom']); ?></strong><small>No on-hand change</small><?php endif; ?>
                        </td>
                        <td data-label="Balance" class="movement-balance"><?php echo supply_num($movement['before_on_hand']); ?> → <?php echo supply_num($movement['after_on_hand']); ?></td>
                        <td data-label="Reference / Destination"><div class="movement-ref"><?php echo supply_h($movement['reference_no']?:'No reference'); ?></div><div class="meta"><?php echo supply_h(($movement['dest']?:'No branch or section').($movement['request_no']?' • '.$movement['request_no']:'')); ?></div></td>
                        <td data-label="Processed By"><span class="movement-user" title="<?php echo supply_h($movement['performed_by_email']?:'System user'); ?>"><?php echo supply_h($movement['performed_by_email']?:'System user'); ?></span></td>
                        <td data-label="Status"><?php if($isReversed): ?><span class="pill gray">Reversed</span><div class="movement-status-note"><?php echo supply_h($movement['reversal_reason']?:'Corrected by reversal'); ?></div><?php elseif(intval($movement['original_movement_id']??0)>0): ?><span class="pill blue">Reversal Entry</span><?php else: ?><span class="pill green">Active</span><?php endif; ?></td>
                        <td data-label="Action"><div class="movement-actions"><button type="button" class="btn btn-light view-movement-btn" data-movement-id="<?php echo intval($movement['id']); ?>" data-can-reverse="<?php echo $movement['can_reverse']?'1':'0'; ?>">View Details</button></div></td>
                    </tr>
                <?php endforeach; if(!$movementRows): ?><tr><td colspan="8" class="movement-empty">No stock movements match the selected filters.</td></tr><?php endif; ?>
            </tbody></table></div>
            <?php if($movementTotalPages>1): ?><div class="pagination">
                <?php $prevParams=array_merge($movementQueryParams,['movement_page'=>max(1,$movementPage-1)]); ?><a class="page-link <?php echo $movementPage<=1?'disabled':''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query($prevParams)); ?>">Previous</a>
                <?php $start=max(1,$movementPage-2);$end=min($movementTotalPages,$movementPage+2);if($start>1): ?><a class="page-link" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($movementQueryParams,['movement_page'=>1]))); ?>">1</a><?php if($start>2): ?><span class="page-gap">…</span><?php endif; ?><?php endif; ?>
                <?php for($pageNo=$start;$pageNo<=$end;$pageNo++): ?><a class="page-link <?php echo $pageNo===$movementPage?'active':''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($movementQueryParams,['movement_page'=>$pageNo]))); ?>"><?php echo $pageNo; ?></a><?php endfor; ?>
                <?php if($end<$movementTotalPages): if($end<$movementTotalPages-1): ?><span class="page-gap">…</span><?php endif; ?><a class="page-link" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($movementQueryParams,['movement_page'=>$movementTotalPages]))); ?>"><?php echo $movementTotalPages; ?></a><?php endif; ?>
                <?php $nextParams=array_merge($movementQueryParams,['movement_page'=>min($movementTotalPages,$movementPage+1)]); ?><a class="page-link <?php echo $movementPage>=$movementTotalPages?'disabled':''; ?>" href="admin_supplies.php?<?php echo supply_h(http_build_query($nextParams)); ?>">Next</a>
            </div><?php endif; ?>
        </div>

        <div class="drawer-backdrop" id="movementDrawerBackdrop"></div>
        <aside class="stock-drawer movement-drawer" id="movementDrawer" aria-hidden="true">
            <div class="drawer-head"><div><h2>Movement Details</h2><p id="movementDrawerSubtitle">Inventory audit record</p></div><button type="button" class="drawer-close" id="movementDrawerClose">×</button></div>
            <div class="drawer-body">
                <div class="drawer-item-card"><strong id="movementItemName">Supply item</strong><div class="meta" id="movementItemMeta"></div></div>
                <div class="movement-detail-grid">
                    <div class="movement-detail"><span>Movement</span><b id="movementTypeText"></b></div><div class="movement-detail"><span>Quantity</span><b id="movementQtyText"></b></div>
                    <div class="movement-detail"><span>Balance</span><b id="movementBalanceText"></b></div><div class="movement-detail"><span>Date & Time</span><b id="movementDateText"></b></div>
                    <div class="movement-detail"><span>Reference</span><b id="movementReferenceText"></b></div><div class="movement-detail"><span>Branch / Request</span><b id="movementBranchText"></b></div>
                    <div class="movement-detail"><span>Processed By</span><b id="movementUserText"></b></div><div class="movement-detail"><span>Status</span><b id="movementStatusText"></b></div>
                </div>
                <div class="note"><b>Reason:</b> <span id="movementReasonText"></span></div>
                <div class="reversal-box" id="movementReversalBox" hidden><h3>Reverse Manual Movement</h3><p>This creates an opposite stock entry and keeps both records in the audit trail. System-generated releases, reservations, and merges cannot be reversed here.</p><form method="POST" id="movementReversalForm" onsubmit="return confirm('Create a reversal for this stock movement?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reverse_stock_movement"><input type="hidden" name="movement_id" id="reversalMovementId"><div class="form-group"><label>Reversal Reason *</label><textarea name="reversal_reason" required maxlength="255" placeholder="Explain why this movement must be corrected."></textarea></div><div class="drawer-actions"><button type="button" class="btn btn-light" id="movementDrawerCancel">Cancel</button><button class="btn btn-danger">Confirm Reversal</button></div></form></div>
                <div class="drawer-actions" id="movementCloseOnly"><button type="button" class="btn btn-light" id="movementDrawerCloseBottom">Close</button></div>
            </div>
        </aside>
    <?php endif; ?>

    <?php if (in_array($mode, ['request','approvals','requests','history'], true) && !($mode === 'request' && $isRequester && $branchView !== 'requests')): ?>
        <div class="panel">
            <div class="section-title"><div><h2><?php echo $mode==='approvals'?'Pending Approvals':($mode==='requests'?'Processing':($isStockControl?'Stock Control Supply Requests':($isRequester?'My Supply Requests':'Supply Request History'))); ?></h2><div class="meta"><?php echo $isBranch ? 'Track each request and take action when a request is declined or released.' : ($isStockControl ? 'Track all Stock Control supply requests and their current Admin Office progress.' : ($mode==='approvals' ? 'Approve Branch supply requests before Admin Office processing.' : ($mode==='requests' ? 'ADL-approved Branch requests and direct Stock Control requests are shown here for processing.' : 'Review completed, declined, cancelled, and closed supply requests.'))); ?></div></div><?php if ($isRequester && $mode==='request'): ?><a class="btn btn-primary" href="admin_supplies.php?mode=request&view=catalog">+ New Request</a><?php endif; ?></div>
            <?php $shown=0; foreach ($requests as $request):
                $status=strtoupper($request['status']);
                if ($mode==='history' && in_array($status,['ADMIN_PENDING','PENDING_ADL_APPROVAL','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE'],true)) continue;
                if ($mode==='requests' && in_array($status,['PENDING_ADL_APPROVAL','ADL_REJECTED','RETURNED_FOR_REVISION','CANCELLED','COMPLETED'],true)) continue;
                if ($mode==='request' && !$isRequester) continue;
                $shown++;
            ?>
                <?php
                    $timelineStep = 1;
                    if (in_array($status,['ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED','COMPLETED'],true)) $timelineStep = 2;
                    if (in_array($status,['PROCESSING','READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED','COMPLETED'],true)) $timelineStep = 3;
                    if (in_array($status,['READY_FOR_RELEASE','RELEASED','PARTIALLY_RELEASED','COMPLETED'],true)) $timelineStep = 4;
                    if (in_array($status,['RELEASED','PARTIALLY_RELEASED','COMPLETED'],true)) $timelineStep = 5;
                    if ($status==='COMPLETED') $timelineStep = 6;
                    $timelineStopped = in_array($status,['ADL_REJECTED','CANCELLED','RETURNED_FOR_REVISION'],true);
                    $declinedByAdlCount = 0;
                    $approvedTotalQty = 0;
                    foreach ((array)$request['items'] as $summaryItem) {
                        $summaryDecision = strtoupper(trim((string)($summaryItem['adl_decision'] ?? '')));
                        if ($summaryDecision === 'DECLINED') $declinedByAdlCount++;
                        else $approvedTotalQty += (float)($summaryItem['approved_qty'] ?? 0);
                    }
                    $adminProcessingView = $isAdminOffice && $mode==='requests' && in_array($status,['ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE'],true);
                ?>
                <?php
                    $requestType = strtoupper(trim((string)($request['requester_type'] ?? 'BRANCH')));
                    $requesterLabel = $requestType === 'STOCK_CONTROL' ? 'Stock Control' : ('Branch: ' . (string)$request['branch']);
                    $requesterEmailLabel = trim((string)($request['requested_by_email'] ?? ''));
                    $canRequesterActOnThis = $isBranch
                        ? ($requestType === 'BRANCH' && strtoupper((string)$request['branch']) === $branch)
                        : ($isStockControl && $requestType === 'STOCK_CONTROL' && intval($request['requested_by'] ?? 0) === $userId);
                ?>
                <div class="request-card" id="request-<?php echo intval($request['id']); ?>"><div class="request-head"><div><h3><?php echo supply_h($request['request_no']); ?> <span class="pill <?php echo supply_status_class($status); ?>"><?php echo supply_h(supply_status_label($status)); ?></span></h3><div class="meta"><?php echo supply_h($requesterLabel); ?><?php if ($requestType === 'STOCK_CONTROL' && $requesterEmailLabel !== ''): ?> • Requested by: <?php echo supply_h($requesterEmailLabel); ?><?php endif; ?> • Requested: <?php echo supply_h(date('M d, Y h:i A', strtotime($request['created_at']))); ?><?php echo $request['date_needed']?' • Needed: '.supply_h($request['date_needed']):''; ?><?php echo !empty($request['revision_of_request_no'])?' • Revised from '.supply_h($request['revision_of_request_no']):''; ?></div></div><div><b><?php echo supply_num($adminProcessingView ? $approvedTotalQty : $request['total_requested']); ?></b><div class="meta"><?php echo ($adminProcessingView && $status==='ADMIN_PENDING') ? 'Total request qty' : ($adminProcessingView ? 'Total approved qty' : 'Total requested qty'); ?></div></div></div>
                    <?php if ($isStockControl && $requestType === 'STOCK_CONTROL'): ?><div class="note" style="margin-top:12px;background:#f4f8ff;border-color:#cfe0fb;color:#234b86"><b>Current Progress: <?php echo supply_h(supply_status_label($status)); ?></b><br><?php echo supply_h(supply_stock_control_progress_message($status)); ?></div><?php endif; ?>
                    <?php if ($isRequester): $timelineLabels = ($requestType === 'STOCK_CONTROL') ? ['Submitted','Admin Office','Processing','Ready','Released','Received'] : ['Submitted','ADL Review','Processing','Ready','Released','Received']; ?><div class="request-timeline <?php echo $timelineStopped?'stopped':''; ?>"><?php foreach ($timelineLabels as $timelineIndex=>$timelineLabel): $stepNo=$timelineIndex+1; ?><div class="timeline-step <?php echo $stepNo<$timelineStep?'done':($stepNo===$timelineStep?'current':''); ?>"><span><?php echo $stepNo<$timelineStep?'✓':$stepNo; ?></span><b><?php echo supply_h($timelineLabel); ?></b></div><?php endforeach; ?></div><?php endif; ?>
                    <div class="note" style="margin-top:12px"><b>Purpose:</b> <?php echo nl2br(supply_h($request['purpose'])); ?><?php if ($request['adl_notes'] && !in_array($status,['ADL_REJECTED','RETURNED_FOR_REVISION'],true)): ?><br><b>ADL Note:</b> <?php echo nl2br(supply_h($request['adl_notes'])); ?><?php endif; ?><?php if ($request['admin_notes']): ?><br><b>Admin Office Note:</b> <?php echo nl2br(supply_h($request['admin_notes'])); ?><?php endif; ?></div>
                    <?php if ($request['adl_notes'] && in_array($status,['ADL_REJECTED','RETURNED_FOR_REVISION'],true)): ?><div class="decision-note"><b>Reason from ADL</b><?php echo nl2br(supply_h($request['adl_notes'])); ?></div><?php endif; ?>
                    <?php if ($adminProcessingView && $declinedByAdlCount>0): ?><div class="note" style="margin-top:10px;background:#fff8e8;border-color:#f2d48a;color:#7a5200"><b><?php echo intval($declinedByAdlCount); ?> item<?php echo $declinedByAdlCount===1?'':'s'; ?> declined by ADL</b> — excluded from Admin Office processing.</div><?php endif; ?>
                    <div class="request-items"><?php foreach ($request['items'] as $ri): $available=max(0,(float)$ri['on_hand_qty']-(float)$ri['item_reserved_qty']); $itemDecision=strtoupper(trim((string)($ri['adl_decision']??''))); if ($adminProcessingView && $itemDecision==='DECLINED') continue; ?>
                        <div class="request-item <?php echo $isAdminOffice ? '' : 'privacy-view'; ?>"><div><small>Supply</small><b><?php echo supply_h($ri['item_description']); ?></b><div class="meta"><?php echo supply_h($ri['category'].' • '.$ri['uom']); ?><?php if ($ri['is_accountable']): ?> • Accountable: <?php echo supply_h(($ri['usage_reason']?:'-').' / Assigned: '.($ri['assigned_to']?:'-')); ?><?php endif; ?></div><?php if ($itemDecision!==''): ?><div class="meta" style="margin-top:6px;font-weight:800;color:<?php echo $itemDecision==='DECLINED'?'#a82121':($itemDecision==='ADJUSTED'?'#a45b00':'#13733c'); ?>"><?php echo $itemDecision==='DECLINED'?'❌ Declined by ADL':($itemDecision==='ADJUSTED'?'✏ Adjusted by ADL':'✓ Approved by ADL'); ?><?php if ($itemDecision==='DECLINED' && trim((string)($ri['adl_decision_reason']??''))!==''): ?> — <?php echo supply_h($ri['adl_decision_reason']); ?><?php endif; ?></div><?php endif; ?></div><div><small>Requested</small><b><?php echo supply_num($ri['requested_qty']); ?></b></div><div><small><?php echo $requestType === 'STOCK_CONTROL' ? 'For Processing' : 'Approved'; ?></small><b><?php echo supply_num($ri['approved_qty']); ?></b></div><div><small>Released</small><b><?php echo supply_num($ri['released_qty']); ?></b></div><?php if ($isAdminOffice): ?><div><small>Available</small><b><?php echo supply_num($available); ?></b></div><?php endif; ?></div>
                    <?php endforeach; ?></div>
                    <div class="actions">
                        <?php if ($mode==='requests' && in_array($status,['ADMIN_PENDING','ADL_APPROVED','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE'],true) && $canInventory): ?><form method="POST" class="inline-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="prepare_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="form-group"><label>Admin Notes</label><input name="admin_notes" placeholder="Optional preparation note"></div><button class="btn btn-primary"><?php echo $status==='READY_FOR_RELEASE'?'Refresh Reservation':'Auto Reserve Stock'; ?></button></form><?php endif; ?>
                        <?php if ($mode==='requests' && $status==='READY_FOR_RELEASE' && $canInventory): ?><form method="POST" onsubmit="return confirm('Release supplies and deduct inventory automatically?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="release_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><button class="btn btn-success">Confirm Release + Auto Deduct</button></form><?php endif; ?>
                        <?php if ($isBranch && $status==='RETURNED_FOR_REVISION'): ?><form method="POST" style="width:100%"><div class="inline-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="resubmit_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="form-group"><label>Revised Purpose</label><input required name="purpose" value="<?php echo supply_h($request['purpose']); ?>"></div><div class="form-group"><label>Date Needed</label><input type="date" name="date_needed" value="<?php echo supply_h($request['date_needed']); ?>"></div></div><div class="inline-form" style="margin-top:8px"><?php foreach($request['items'] as $revisionItem): ?><div class="form-group"><input type="hidden" name="request_item_id[]" value="<?php echo intval($revisionItem['id']); ?>"><label><?php echo supply_h($revisionItem['item_description']); ?> Qty</label><input required type="number" min="0.01" step="0.01" name="revised_quantity[]" value="<?php echo supply_h($revisionItem['requested_qty']); ?>"></div><?php endforeach; ?></div><button class="btn btn-primary" style="margin-top:8px">Update & Resubmit to ADL</button></form><?php endif; ?>
                        <?php if ($isBranch && $status==='ADL_REJECTED' && empty($request['revised_request_id'])): ?><a class="btn btn-primary" href="admin_supplies.php?mode=request&view=catalog&revise_from=<?php echo intval($request['id']); ?>">Create Revised Request</a><?php elseif ($isBranch && $status==='ADL_REJECTED' && !empty($request['revised_request_id'])): ?><a class="btn btn-light" href="admin_supplies.php?mode=request&view=requests&request_id=<?php echo intval($request['revised_request_id']); ?>">View Revised Request <?php echo supply_h($request['revised_request_no']); ?></a><?php endif; ?>
                        <?php if ($canRequesterActOnThis && in_array($status,['RELEASED','PARTIALLY_RELEASED'],true)): ?><form method="POST" class="inline-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="receive_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="form-group"><label>Receiver Name</label><input required name="receiver_name"></div><div class="form-group"><label>Employee / ID No.</label><input required name="receiver_id_number"></div><button class="btn btn-success">Confirm Received</button></form><?php endif; ?>
                        <?php if (($isBranch && $canRequesterActOnThis && in_array($status,['PENDING_ADL_APPROVAL','RETURNED_FOR_REVISION'],true)) || ($isStockControl && $canRequesterActOnThis && $status==='ADMIN_PENDING')): ?><form method="POST" onsubmit="return confirm('Cancel this supply request?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><button class="btn btn-danger">Cancel</button></form><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; if ($shown===0): ?><div class="empty"><?php echo supply_h($mode==='approvals' ? 'No requests are waiting for your approval.' : ($mode==='requests' ? 'No supply requests are waiting for Admin Office processing.' : ($isStockControl ? 'No Stock Control supply requests are available in this view.' : ($isRequester ? 'You have no supply requests in this view.' : 'No supply request history is available for this view.')))); ?></div><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'reports' && $canInventory): ?>
        <?php
            $reportTotalRequests = intval($reportRequestTotals['total_requests'] ?? 0);
            $reportApprovedWaiting = intval($reportRequestTotals['approved_waiting'] ?? 0);
            $reportProcessing = intval($reportRequestTotals['processing'] ?? 0);
            $reportReady = intval($reportRequestTotals['ready_for_release'] ?? 0);
            $reportReleasedOnly = intval($reportRequestTotals['released'] ?? 0);
            $reportPartial = intval($reportRequestTotals['partial_released'] ?? 0);
            $reportCompletedRequests = intval($reportRequestTotals['completed_requests'] ?? 0);
            $reportReturned = intval($reportRequestTotals['returned_revision'] ?? 0);
            $reportRejected = intval($reportRequestTotals['rejected'] ?? 0);
            $reportCancelled = intval($reportRequestTotals['cancelled'] ?? 0);
            $reportFulfillmentRate = (float)$reportQuantityTotals['approved'] > 0
                ? ((float)$reportQuantityTotals['released'] / (float)$reportQuantityTotals['approved'] * 100)
                : 0;

            $reportLowItems = [];
            $reportOutItems = 0;
            foreach ($items as $reportStockItem) {
                if (intval($reportStockItem['is_active'] ?? 1) !== 1) continue;
                $reportAvailable = (float)($reportStockItem['available_qty'] ?? 0);
                $reportThreshold = (float)($reportStockItem['threshold_qty'] ?? 0);
                if ($reportAvailable <= $reportThreshold) {
                    $reportLowItems[] = $reportStockItem;
                    if ($reportAvailable <= 0) $reportOutItems++;
                }
            }
            usort($reportLowItems, function($a, $b) {
                $aAvailable = (float)($a['available_qty'] ?? 0);
                $bAvailable = (float)($b['available_qty'] ?? 0);
                if (abs($aAvailable - $bAvailable) > 0.00001) return $aAvailable <=> $bAvailable;
                return strcasecmp((string)($a['item_description'] ?? ''), (string)($b['item_description'] ?? ''));
            });

            $reportActive = intval($reportAging['active'] ?? 0);
            $reportOld = intval($reportAging['8_plus'] ?? 0);
            $reportActionTotal = $reportApprovedWaiting + $reportProcessing + $reportReady + $reportPartial + count($reportLowItems) + count($unusual);

            $topSupplyRows = array_slice($mostRequested, 0, 7);
            $topSupplyMax = 1.0;
            foreach ($topSupplyRows as $r) $topSupplyMax = max($topSupplyMax, (float)($r['total_requested'] ?? 0));

            $branchRows = array_slice($branchSummary, 0, 8);
            $branchMax = 1;
            foreach ($branchRows as $r) $branchMax = max($branchMax, intval($r['total_requests'] ?? 0));

            $highestBranch = $branchSummary[0] ?? null;
            $highestBranchLabel = $highestBranch
                ? (function_exists('ordesk_branch_label') ? ordesk_branch_label((string)$highestBranch['branch']) : (string)$highestBranch['branch'])
                : 'No activity';
            $topSupply = $mostRequested[0] ?? null;
            $topSupplyLabel = $topSupply ? (string)$topSupply['item_description'] : 'No activity';

            $filterLabel = $reportBranch !== ''
                ? (function_exists('ordesk_branch_label') ? ordesk_branch_label($reportBranch) : $reportBranch)
                : 'All branches';
            $lastUpdated = date('M j, Y • g:i A');

            $statusOptions = [
                ''=>'All Status',
                'ADMIN_PENDING'=>'For Admin Office (Stock Control)',
                'ADL_APPROVED'=>'Approved / For Processing',
                'ADL_PARTIALLY_APPROVED'=>'Partially Approved / For Processing',
                'PROCESSING'=>'Processing',
                'READY_FOR_RELEASE'=>'Ready for Release',
                'RELEASED'=>'Released / Awaiting Receipt',
                'PARTIALLY_RELEASED'=>'Partially Released',
                'COMPLETED'=>'Completed',
                'RETURNED_FOR_REVISION'=>'Returned for Revision',
                'ADL_REJECTED'=>'ADL Rejected',
                'CANCELLED'=>'Cancelled'
            ];

            $pageBase = [
                'mode'=>'reports',
                'from'=>$reportFrom,
                'to'=>$reportTo,
                'branch'=>$reportBranch,
                'status'=>$reportStatus,
                'report_q'=>$reportSearch
            ];
        ?>

        <section class="ao-report-header">
            <div class="ao-report-headrow">
                <div class="ao-report-title">
                    <h2>Admin Office Supply Reports</h2>
                    <p>Supply request fulfillment, inventory attention, branch demand, aging, and management summary.</p>
                </div>
                <div class="ao-report-updated">Last updated: <?php echo supply_h($lastUpdated); ?></div>
            </div>

            <form method="GET" class="ao-filter" id="adminOfficeReportFilter">
                <input type="hidden" name="mode" value="reports">
                <div class="form-group">
                    <label>Date From</label>
                    <input type="date" name="from" value="<?php echo supply_h($reportFrom); ?>">
                </div>
                <div class="form-group">
                    <label>Date To</label>
                    <input type="date" name="to" value="<?php echo supply_h($reportTo); ?>">
                </div>
                <div class="form-group">
                    <label>Branch</label>
                    <select name="branch">
                        <option value="">All Branches</option>
                        <?php foreach (['OFAR','OGAL','OBIC','OMOA','ORMI','OMEG','SWASIA'] as $b): ?>
                            <option value="<?php echo supply_h($b); ?>" <?php echo $reportBranch === $b ? 'selected' : ''; ?>><?php echo supply_h(function_exists('ordesk_branch_label') ? ordesk_branch_label($b) : $b); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?php echo supply_h($value); ?>" <?php echo $reportStatus === $value ? 'selected' : ''; ?>><?php echo supply_h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="report_q" placeholder="Request no., branch, purpose..." value="<?php echo supply_h($reportSearch); ?>">
                </div>
            </form>
            <div class="ao-report-actions">
                <button class="btn btn-primary" type="submit" form="adminOfficeReportFilter">Apply</button>
                <a class="btn btn-light" href="admin_supplies.php?mode=reports">Clear</a>
                <a class="btn btn-light" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($pageBase,['export'=>'csv']))); ?>">Export CSV</a>
                <button class="btn btn-light" type="button" onclick="window.print()">Summary Report</button>
            </div>
        </section>

        <div class="ao-kpis" aria-label="Admin Office report summary">
            <div class="ao-kpi">
                <div class="ao-icon"><?php echo supply_report_icon('total'); ?></div>
                <div><span>Total Requests</span><strong><?php echo number_format($reportTotalRequests); ?></strong><small><?php echo supply_h($filterLabel); ?> • filtered period</small></div>
            </div>
            <div class="ao-kpi">
                <div class="ao-icon orange"><?php echo supply_report_icon('supply'); ?></div>
                <div><span>For Processing</span><strong><?php echo number_format($reportApprovedWaiting); ?></strong><small>ADL approved requests</small></div>
            </div>
            <div class="ao-kpi">
                <div class="ao-icon cyan"><?php echo supply_report_icon('processing'); ?></div>
                <div><span>Processing</span><strong><?php echo number_format($reportProcessing); ?></strong><small>Currently being prepared</small></div>
            </div>
            <div class="ao-kpi">
                <div class="ao-icon purple"><?php echo supply_report_icon('ready'); ?></div>
                <div><span>Ready for Release</span><strong><?php echo number_format($reportReady); ?></strong><small>Waiting for release</small></div>
            </div>
            <div class="ao-kpi">
                <div class="ao-icon green"><?php echo supply_report_icon('completed'); ?></div>
                <div><span>Completed</span><strong><?php echo number_format($reportCompletedRequests); ?></strong><small>Received and completed</small></div>
            </div>
            <a class="ao-kpi" href="admin_supplies.php?mode=inventory&amp;stock_status=alert" title="Open inventory items that need attention">
                <div class="ao-icon red"><?php echo supply_report_icon('stock'); ?></div>
                <div><span>Low / Out of Stock</span><strong><?php echo number_format(count($reportLowItems)); ?></strong><small><?php echo number_format($reportOutItems); ?> out of stock</small></div>
            </a>
        </div>

        <div class="ao-grid-main">
            <section class="ao-card">
                <div class="ao-card-head">
                    <div>
                        <h3>Request Fulfillment Flow</h3>
                        <p>Admin Office stages after ADL approval. Exceptions stay separate so the main process remains easy to read.</p>
                    </div>
                    <span class="ao-badge"><?php echo number_format($reportActive); ?> active</span>
                </div>
                <div class="ao-workflow">
                    <div class="ao-step">
                        <div class="ao-icon orange"><?php echo supply_report_icon('supply'); ?></div>
                        <b>Approved / For Processing</b><strong><?php echo number_format($reportApprovedWaiting); ?></strong>
                    </div>
                    <div class="ao-arrow">→</div>
                    <div class="ao-step">
                        <div class="ao-icon cyan"><?php echo supply_report_icon('processing'); ?></div>
                        <b>Processing</b><strong><?php echo number_format($reportProcessing); ?></strong>
                    </div>
                    <div class="ao-arrow">→</div>
                    <div class="ao-step">
                        <div class="ao-icon purple"><?php echo supply_report_icon('ready'); ?></div>
                        <b>Ready for Release</b><strong><?php echo number_format($reportReady); ?></strong>
                    </div>
                    <div class="ao-arrow">→</div>
                    <div class="ao-step">
                        <div class="ao-icon"><?php echo supply_report_icon('release'); ?></div>
                        <b>Released / Awaiting Receipt</b><strong><?php echo number_format($reportReleasedOnly); ?></strong>
                    </div>
                    <div class="ao-arrow">→</div>
                    <div class="ao-step">
                        <div class="ao-icon green"><?php echo supply_report_icon('completed'); ?></div>
                        <b>Completed</b><strong><?php echo number_format($reportCompletedRequests); ?></strong>
                    </div>
                </div>
                <div class="ao-exceptions">
                    <div class="ao-exception">Partial Release <b><?php echo number_format($reportPartial); ?></b></div>
                    <div class="ao-exception">Returned for Revision <b><?php echo number_format($reportReturned); ?></b></div>
                    <div class="ao-exception">Rejected <b><?php echo number_format($reportRejected); ?></b></div>
                    <div class="ao-exception">Cancelled <b><?php echo number_format($reportCancelled); ?></b></div>
                </div>
            </section>

            <section class="ao-card">
                <div class="ao-card-head">
                    <div>
                        <h3>Request Aging & Attention</h3>
                        <p>Age of active Admin Office requests from ADL approval. Older requests are easier to spot.</p>
                    </div>
                    <span class="ao-badge"><?php echo number_format($reportActive); ?> active</span>
                </div>
                <div class="ao-aging">
                    <?php
                        $ageBuckets = [
                            ['0–2 days', intval($reportAging['0_2'] ?? 0)],
                            ['3–5 days', intval($reportAging['3_5'] ?? 0)],
                            ['6–7 days', intval($reportAging['6_7'] ?? 0)],
                            ['8+ days', intval($reportAging['8_plus'] ?? 0)]
                        ];
                        foreach ($ageBuckets as $bucket):
                            $pct = $reportActive > 0 ? ($bucket[1] / $reportActive * 100) : 0;
                    ?>
                        <div class="ao-age"><span><?php echo supply_h($bucket[0]); ?></span><strong><?php echo number_format($bucket[1]); ?></strong><small><?php echo number_format($pct,1); ?>%</small></div>
                    <?php endforeach; ?>
                </div>
                <div class="ao-attention-strip">
                    <div><b>8+ Days Open</b><br><strong><?php echo number_format($reportOld); ?></strong></div>
                    <span><?php echo $reportOld > 0 ? 'Priority follow-up recommended' : 'No long-open requests'; ?><br><?php echo number_format($reportActive > 0 ? ($reportOld / $reportActive * 100) : 0,1); ?>% of active requests</span>
                </div>
            </section>
        </div>

        <div class="ao-two">
            <section class="ao-card">
                <div class="ao-card-head">
                    <div><h3>Most Requested Supplies</h3><p>Requested quantity for the selected period.</p></div>
                    <span class="ao-badge">Top <?php echo number_format(count($topSupplyRows)); ?></span>
                </div>
                <?php if ($topSupplyRows): ?>
                    <div class="ao-column-chart" aria-label="Most requested supplies bar graph">
                        <?php foreach ($topSupplyRows as $r):
                            $qty = (float)($r['total_requested'] ?? 0);
                            $height = max(4, min(100, ($qty / $topSupplyMax) * 100));
                        ?>
                            <div class="ao-col" title="<?php echo supply_h($r['item_description'] . ': ' . supply_num($qty) . ' ' . $r['uom']); ?>">
                                <div class="ao-col-value"><?php echo supply_num($qty); ?></div>
                                <div class="ao-col-bar" style="height:<?php echo number_format($height,1,'.',''); ?>%"></div>
                                <div class="ao-col-label"><?php echo supply_h($r['item_description']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><div class="ao-empty">No supply requests match the selected filters.</div><?php endif; ?>
            </section>

            <section class="ao-card">
                <div class="ao-card-head">
                    <div><h3>Action Required</h3><p>Items that may need Admin Office action or follow-up now.</p></div>
                    <span class="ao-badge"><?php echo number_format($reportActionTotal); ?> signals</span>
                </div>
                <?php
                    $actionRows = [
                        ['Approved / Start Processing',$reportApprovedWaiting,'Normal'],
                        ['Currently Processing',$reportProcessing,'Normal'],
                        ['Ready for Release',$reportReady,'Attention'],
                        ['Partial Release',$reportPartial,'Attention'],
                        ['Low / Out of Stock',count($reportLowItems),$reportOutItems > 0 ? 'Critical' : 'Attention'],
                        ['Unusual Request Flags',count($unusual),count($unusual) > 0 ? 'Attention' : 'Normal']
                    ];
                    $hasAction = false;
                    foreach ($actionRows as $ar) if ($ar[1] > 0) $hasAction = true;
                ?>
                <?php if ($hasAction): ?>
                    <div class="ao-action-list">
                        <?php foreach ($actionRows as $ar): if ($ar[1] <= 0) continue;
                            $priorityClass = strtolower($ar[2]) === 'critical' ? 'critical' : (strtolower($ar[2]) === 'attention' ? 'attention' : '');
                        ?>
                            <div class="ao-action-row"><span><?php echo supply_h($ar[0]); ?></span><b><?php echo number_format($ar[1]); ?></b><span class="ao-priority <?php echo $priorityClass; ?>"><?php echo supply_h($ar[2]); ?></span></div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="ao-empty">No items need Admin Office action right now.</div>
                <?php endif; ?>
            </section>
        </div>

        <div class="ao-two">
            <section class="ao-card">
                <div class="ao-card-head">
                    <div><h3>Requests by Branch</h3><p>Request volume by originating branch for the filtered period.</p></div>
                </div>
                <?php if ($branchRows): ?>
                    <div class="ao-bars">
                        <?php foreach ($branchRows as $r):
                            $count = intval($r['total_requests'] ?? 0);
                            $width = max(2, min(100, ($count / $branchMax) * 100));
                            $branchCode = (string)$r['branch'];
                            $branchName = function_exists('ordesk_branch_label') ? ordesk_branch_label($branchCode) : $branchCode;
                        ?>
                            <div class="ao-bar-row">
                                <a class="ao-bar-label" href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($pageBase,['branch'=>$branchCode,'report_page'=>1]))); ?>"><?php echo supply_h($branchName); ?></a>
                                <div class="ao-bar-track"><div class="ao-bar-fill" style="width:<?php echo number_format($width,1,'.',''); ?>%"></div></div>
                                <div class="ao-bar-value"><?php echo number_format($count); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><div class="ao-empty">No branch activity for the selected filters.</div><?php endif; ?>
            </section>

            <section class="ao-card">
                <div class="ao-card-head">
                    <div><h3>Inventory Attention</h3><p>Low and out-of-stock items with suggested replenishment quantities.</p></div>
                    <?php if (count($reportLowItems) > 5): ?><a class="report-link" href="admin_supplies.php?mode=inventory&amp;stock_status=alert">View all</a><?php endif; ?>
                </div>
                <?php if ($reportLowItems): ?>
                    <div class="ao-stock-list">
                        <?php foreach (array_slice($reportLowItems,0,5) as $item):
                            $available = (float)$item['available_qty'];
                            $threshold = (float)$item['threshold_qty'];
                            $target = (float)($item['target_stock_qty'] ?? 0);
                            $reorderTarget = $target > 0 ? $target : $threshold;
                            $suggest = max(0, $reorderTarget - $available);
                        ?>
                            <div class="ao-stock-row">
                                <div><b><?php echo supply_h($item['item_description']); ?></b><small><?php echo supply_num($available); ?> <?php echo supply_h($item['uom']); ?> available • threshold <?php echo supply_num($threshold); ?></small></div>
                                <div class="ao-stock-right"><span class="ao-status <?php echo $available <= 0 ? 'red' : 'orange'; ?>"><?php echo $available <= 0 ? 'Out' : 'Low'; ?></span><br>Suggest <?php echo supply_num($suggest); ?> <?php echo supply_h($item['uom']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><div class="ao-empty">All active inventory items are above threshold.</div><?php endif; ?>
            </section>
        </div>

        <section class="ao-card" style="margin-bottom:18px">
            <div class="ao-card-head">
                <div><h3>Management Summary</h3><p>Quick operational indicators for Admin Office reporting and manager review.</p></div>
            </div>
            <div class="ao-summary">
                <div class="ao-summary-item">
                    <div class="ao-icon"><?php echo supply_report_icon('branch'); ?></div>
                    <div><span>Highest Requesting Branch</span><strong><?php echo supply_h($highestBranchLabel); ?></strong><small><?php echo $highestBranch ? number_format(intval($highestBranch['total_requests'])) . ' requests' : 'No activity'; ?></small></div>
                </div>
                <div class="ao-summary-item">
                    <div class="ao-icon cyan"><?php echo supply_report_icon('supply'); ?></div>
                    <div><span>Most Requested Supply</span><strong title="<?php echo supply_h($topSupplyLabel); ?>"><?php echo supply_h($topSupplyLabel); ?></strong><small><?php echo $topSupply ? supply_num($topSupply['total_requested']) . ' ' . supply_h($topSupply['uom']) : 'No activity'; ?></small></div>
                </div>
                <div class="ao-summary-item">
                    <div class="ao-icon green"><?php echo supply_report_icon('completed'); ?></div>
                    <div><span>Fulfillment Rate</span><strong><?php echo number_format($reportFulfillmentRate,1); ?>%</strong><small>Released quantity / approved quantity</small></div>
                </div>
                <div class="ao-summary-item">
                    <div class="ao-icon red"><?php echo supply_report_icon('stock'); ?></div>
                    <div><span>Inventory Attention</span><strong><?php echo number_format(count($reportLowItems)); ?> items</strong><small><?php echo number_format($reportOutItems); ?> currently out of stock</small></div>
                </div>
            </div>
        </section>

        <details class="ao-card ao-more" style="margin-bottom:18px">
            <summary>Additional Analysis</summary>
            <div class="ao-more-body">
                <div class="ao-more-grid">
                    <section>
                        <div class="ao-card-head"><div><h3>Requested vs Released</h3><p>Supply-level fulfillment for the selected filters.</p></div></div>
                        <div class="report-table-wrap ao-analysis-table-wrap">
                            <table class="ao-table ao-analysis-table ao-fulfillment-table">
                                <thead><tr><th>Item</th><th class="num">Requested</th><th class="num">Approved</th><th class="num">Released</th><th>Fulfillment</th></tr></thead>
                                <tbody>
                                    <?php foreach (array_slice($fulfillment,0,10) as $r):
                                        $pct = (float)$r['approved'] > 0 ? ((float)$r['released'] / (float)$r['approved'] * 100) : 0;
                                    ?>
                                        <tr>
                                            <td data-label="Item"><?php echo supply_h($r['item_description']); ?></td>
                                            <td class="num" data-label="Requested"><?php echo supply_num($r['requested']); ?></td>
                                            <td class="num" data-label="Approved"><?php echo supply_num($r['approved']); ?></td>
                                            <td class="num" data-label="Released"><?php echo supply_num($r['released']); ?></td>
                                            <td data-label="Fulfillment"><?php echo number_format($pct,1); ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$fulfillment): ?><tr><td colspan="5" class="ao-empty">No fulfillment data for the selected filters.</td></tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section>
                        <div class="ao-card-head"><div><h3>Possible Unusual Requests</h3><p>Decision support only; these indicators do not automatically reject a request.</p></div></div>
                        <div class="report-table-wrap ao-analysis-table-wrap">
                            <table class="ao-table ao-analysis-table ao-unusual-table">
                                <thead><tr><th>Request</th><th>Branch</th><th>Item</th><th class="num">Qty</th><th>Flag</th></tr></thead>
                                <tbody>
                                    <?php foreach (array_slice($unusual,0,10) as $r): ?>
                                        <tr>
                                            <td data-label="Request"><?php echo supply_h($r['request_no']); ?></td>
                                            <td data-label="Branch"><?php echo supply_h(function_exists('ordesk_branch_label') ? ordesk_branch_label((string)$r['branch']) : $r['branch']); ?></td>
                                            <td data-label="Item"><?php echo supply_h($r['item_description']); ?></td>
                                            <td class="num" data-label="Qty"><?php echo supply_num($r['requested_qty']); ?> <?php echo supply_h($r['uom']); ?></td>
                                            <td data-label="Flag"><span class="ao-status orange"><?php echo supply_h($r['flags']); ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$unusual): ?><tr><td colspan="5" class="ao-empty">No unusual request indicators for this period.</td></tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </details>

        <section class="ao-card" style="margin-bottom:18px">
            <div class="ao-card-head">
                <div><h3>Detailed Supply Requests</h3><p>Compact request-level report. Open a request only when more detail is needed.</p></div>
                <span class="ao-badge"><?php echo number_format($reportTotalRows); ?> records</span>
            </div>
            <div class="report-table-wrap">
                <table class="ao-table">
                    <thead>
                        <tr><th style="width:15%">Request</th><th style="width:9%">Date</th><th style="width:13%">Status</th><th style="width:10%">Branch</th><th>Purpose</th><th class="num" style="width:7%">Items</th><th class="num" style="width:9%">Released</th><th style="width:8%">Action</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportDetailedRequests as $r): ?>
                            <tr>
                                <td data-label="Request"><b><?php echo supply_h($r['request_no']); ?></b></td>
                                <td data-label="Date"><?php echo supply_h(date('m/d/Y', strtotime((string)$r['created_at']))); ?></td>
                                <td data-label="Status"><span class="ao-status <?php echo supply_report_status_class($r['status']); ?>"><?php echo supply_h(supply_report_status_label($r['status'])); ?></span></td>
                                <td data-label="Branch"><?php echo supply_h(function_exists('ordesk_branch_label') ? ordesk_branch_label((string)$r['branch']) : $r['branch']); ?></td>
                                <td data-label="Purpose"><?php echo supply_h($r['purpose'] ?: '—'); ?></td>
                                <td class="num" data-label="Items"><?php echo number_format(intval($r['item_count'])); ?></td>
                                <td class="num" data-label="Released"><?php echo supply_num($r['released_qty']); ?></td>
                                <td data-label="Action"><a class="btn btn-small btn-light" href="admin_supplies.php?mode=requests&amp;request_id=<?php echo intval($r['id']); ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$reportDetailedRequests): ?><tr><td colspan="8" class="ao-empty">No supply requests match the selected filters.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="ao-pagination">
                <span>Showing <?php echo number_format($reportRowFrom); ?> to <?php echo number_format($reportRowTo); ?> of <?php echo number_format($reportTotalRows); ?> entries</span>
                <?php if ($reportTotalPages > 1): ?>
                    <div class="ao-pages">
                        <?php if ($reportPage > 1): ?><a href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($pageBase,['report_page'=>$reportPage-1]))); ?>">‹</a><?php endif; ?>
                        <?php
                            $pageStart = max(1, $reportPage - 2);
                            $pageEnd = min($reportTotalPages, $pageStart + 4);
                            $pageStart = max(1, $pageEnd - 4);
                            for ($p = $pageStart; $p <= $pageEnd; $p++):
                        ?>
                            <?php if ($p === $reportPage): ?><span><?php echo $p; ?></span><?php else: ?><a href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($pageBase,['report_page'=>$p]))); ?>"><?php echo $p; ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($reportPage < $reportTotalPages): ?><a href="admin_supplies.php?<?php echo supply_h(http_build_query(array_merge($pageBase,['report_page'=>$reportPage+1]))); ?>">›</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
<script>
(function(){
 const itemData=<?php echo json_encode(array_map(function($i){return ['id'=>(int)$i['id'],'code'=>(string)$i['item_code'],'name'=>(string)$i['item_description'],'category'=>(string)$i['category'],'uom'=>(string)$i['uom'],'status'=>intval($i['is_available']??0)===1?'available':'out','accountable'=>(int)$i['is_accountable'],'aliases'=>(string)($i['search_aliases']??''),'photo'=>(string)($i['item_photo_path']??'')];},$activeItems),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
 const form=document.getElementById('supplyRequestForm');
 const storageKey='ordesk_supply_request_cart_<?php echo preg_replace('/[^A-Z0-9_-]/','_',strtoupper($branch)); ?>';
 const submittedSuccessfully=<?php echo json_encode(strpos($success,'Supply request submitted to ADL:')===0 || strpos($success,'Supply request sent directly to Admin Office:')===0); ?>;
 function escapeHtml(v){return String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));}
 function formatQty(v){const n=Number(v||0);return Number.isInteger(n)?String(n):n.toFixed(2).replace(/0+$/,'').replace(/\.$/,'');}
 function safeDraft(){try{const parsed=JSON.parse(localStorage.getItem(storageKey)||'{}');return parsed&&typeof parsed==='object'?parsed:{};}catch(e){return {};}}
 if(submittedSuccessfully){localStorage.removeItem(storageKey);const toast=document.getElementById('branchServerToast');if(toast)setTimeout(()=>toast.remove(),4500);}
 const revisionDraft=<?php echo json_encode($revisionDraft,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
 const storedDraft=revisionDraft&&typeof revisionDraft==='object'?revisionDraft:safeDraft();const storedDraftCount=storedDraft.cart&&typeof storedDraft.cart==='object'?Object.keys(storedDraft.cart).length:0;const draftKpi=document.getElementById('branchDraftCount');if(draftKpi)draftKpi.textContent=storedDraftCount;
 if(form){
   const grid=document.getElementById('catalogGrid'),empty=document.getElementById('catalogEmpty'),pagination=document.getElementById('catalogPagination'),count=document.getElementById('catalogResultCount');
   const search=document.getElementById('catalogSearch'),category=document.getElementById('catalogCategory'),availability=document.getElementById('catalogAvailability');
   const cartPanel=document.getElementById('requestCartPanel'),cartItems=document.getElementById('requestItems'),cartEmpty=document.getElementById('cartEmpty');
   const purposeHidden=document.getElementById('requestPurpose'),dateHidden=document.getElementById('requestDateNeeded'),revisionHidden=document.getElementById('revisionOfRequestId'),reviewBtn=document.getElementById('reviewRequestBtn');
   const reviewPurpose=document.getElementById('reviewPurposeInput'),reviewDate=document.getElementById('reviewDateNeededInput');
   const mobileBtn=document.getElementById('mobileCartButton'),mobileCount=document.getElementById('mobileCartCount'),cartBackdrop=document.getElementById('branchCartBackdrop');
   const reviewDrawer=document.getElementById('requestReviewDrawer'),reviewBackdrop=document.getElementById('requestReviewBackdrop'),reviewValidation=document.getElementById('reviewValidation');
   const clientToast=document.getElementById('branchClientToast'),submitBtn=document.getElementById('submitReviewedRequestBtn');
   const perPage=20;let page=1;let cart={};let isSubmitting=false;let toastTimer=null;const draft=storedDraft;
   if(draft.cart&&typeof draft.cart==='object')cart=draft.cart;if(typeof draft.purpose==='string')purposeHidden.value=draft.purpose;if(typeof draft.date_needed==='string')dateHidden.value=draft.date_needed;if(revisionHidden&&Number(draft.revision_of_request_id||0)>0)revisionHidden.value=String(Number(draft.revision_of_request_id));
   reviewPurpose.value=purposeHidden.value;reviewDate.value=dateHidden.value;
   if(revisionDraft&&revisionDraft.source_request_no){setTimeout(()=>showBranchToast('Revised draft loaded from '+revisionDraft.source_request_no+'. Review the ADL note and edit before submitting.'),250);}
   [...new Set(itemData.map(i=>i.category).filter(Boolean))].sort().forEach(value=>{const option=document.createElement('option');option.value=value;option.textContent=value;category.appendChild(option);});
   function showBranchToast(message,isError=false){if(!clientToast)return;clientToast.textContent=message;clientToast.classList.toggle('error',isError);clientToast.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>{clientToast.hidden=true;},3200);}
   function itemById(id){return itemData.find(i=>Number(i.id)===Number(id));}
   Object.keys(cart).forEach(id=>{if(!itemById(id))delete cart[id];});
   function filteredItems(){const q=search.value.trim().toLowerCase(),cat=category.value,status=availability.value;return itemData.filter(item=>{const hay=(item.name+' '+item.code+' '+item.category+' '+item.uom+' '+item.aliases).toLowerCase();return(!q||hay.includes(q))&&(!cat||item.category===cat)&&(status==='all'||item.status===status);});}
   function statusLabel(item){return item.status==='out'?'Out of Stock':'Available';}
   function statusClass(item){return item.status==='out'?'red':'green';}
   function renderCatalog(){const items=filteredItems();const pages=Math.max(1,Math.ceil(items.length/perPage));if(page>pages)page=pages;const start=(page-1)*perPage;const shown=items.slice(start,start+perPage);const fromRow=shown.length?start+1:0,toRow=Math.min(start+perPage,items.length);count.textContent='Showing '+fromRow+'–'+toRow+' of '+items.length;grid.innerHTML='';empty.hidden=shown.length>0;shown.forEach(item=>{const added=Boolean(cart[item.id]);const unavailable=item.status==='out';const initials=item.name.split(/\s+/).slice(0,2).map(x=>x.charAt(0)).join('');const row=document.createElement('article');row.className='catalog-item'+(added?' added':'');row.innerHTML='<div class="catalog-primary"><div class="catalog-photo">'+(item.photo?'<img src="'+escapeHtml(item.photo)+'" alt="">':escapeHtml(initials))+'</div><div class="catalog-info"><strong title="'+escapeHtml(item.name)+'">'+escapeHtml(item.name)+'</strong><div class="meta">'+escapeHtml(item.uom)+'</div></div></div><div class="catalog-category"><span>'+escapeHtml(item.category)+'</span><small>'+escapeHtml(item.code)+'</small></div><div class="catalog-status"><span class="pill '+statusClass(item)+'">'+statusLabel(item)+'</span></div><div class="catalog-action"><button type="button" class="btn '+(added?'btn-light':'btn-primary')+' catalog-add-btn" data-id="'+item.id+'" '+(unavailable?'disabled':'')+'>'+(unavailable?'Unavailable':(added?'Added':'Add'))+'</button></div>';grid.appendChild(row);});
     grid.querySelectorAll('.catalog-add-btn').forEach(btn=>btn.addEventListener('click',()=>{const id=Number(btn.dataset.id),item=itemById(id);if(!item||item.status==='out')return;if(cart[id]){openCart();return;}btn.classList.add('loading');btn.disabled=true;btn.textContent='Adding...';setTimeout(()=>{cart[id]={qty:1,usage_reason:'',assigned_to:''};saveDraft();renderAll();showBranchToast(item.name+' added to the request cart.');},120);}));
     pagination.innerHTML='';if(pages>1){const make=(label,target,disabled,active=false)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=disabled;b.className=active?'active':'';b.addEventListener('click',()=>{page=target;renderCatalog();document.getElementById('branchCatalog').scrollIntoView({behavior:'smooth',block:'start'});});pagination.appendChild(b);};make('Previous',Math.max(1,page-1),page===1);let from=Math.max(1,page-2),to=Math.min(pages,from+4);from=Math.max(1,to-4);for(let n=from;n<=to;n++)make(String(n),n,false,n===page);make('Next',Math.min(pages,page+1),page===pages);}}
   function saveDraft(){purposeHidden.value=reviewPurpose.value.trim();dateHidden.value=reviewDate.value;const payload={cart,purpose:purposeHidden.value,date_needed:dateHidden.value,revision_of_request_id:revisionHidden?Number(revisionHidden.value||0):0,updated_at:new Date().toISOString()};const note=document.getElementById('cartSaveNote');try{localStorage.setItem(storageKey,JSON.stringify(payload));note.textContent='Draft saved automatically at '+new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});}catch(e){note.textContent='Draft could not be saved on this device.';}}
   function setCartField(id,key,value){if(!cart[id])return;cart[id][key]=value;saveDraft();}
   function renderCart(){cartItems.innerHTML='';const entries=Object.entries(cart);cartEmpty.hidden=entries.length>0;entries.forEach(([id,data])=>{const item=itemById(id);if(!item)return;const row=document.createElement('div');row.className='cart-item';const unavailable=item.status==='out';row.innerHTML='<div class="cart-item-head"><div><strong>'+escapeHtml(item.name)+'</strong><div class="cart-item-meta">'+escapeHtml(item.code+' • '+item.uom)+' • '+statusLabel(item)+'</div></div><button type="button" class="cart-remove" aria-label="Remove item">×</button></div><input type="hidden" name="item_id[]" value="'+item.id+'"><input type="hidden" name="usage_reason[]" value="'+escapeHtml(data.usage_reason||'')+'"><input type="hidden" name="assigned_to[]" value="'+escapeHtml(data.assigned_to||'')+'"><div class="qty-stepper"><button type="button" data-step="-1">−</button><input name="quantity[]" type="number" min="0.01" step="0.01" value="'+escapeHtml(formatQty(data.qty))+'" aria-label="Requested quantity"><button type="button" data-step="1">+</button></div>'+(unavailable?'<div class="cart-warning">This item is no longer available. Remove it before submitting.</div>':'');cartItems.appendChild(row);
       const qty=row.querySelector('input[name="quantity[]"]');qty.addEventListener('input',()=>{const raw=Number(qty.value);cart[id].qty=Number.isFinite(raw)?raw:0;saveDraft();renderSummary();});row.querySelectorAll('[data-step]').forEach(button=>button.addEventListener('click',()=>{cart[id].qty=Math.max(.01,Number(cart[id].qty||0)+Number(button.dataset.step));saveDraft();renderAll();}));row.querySelector('.cart-remove').addEventListener('click',()=>{delete cart[id];saveDraft();renderAll();});
     });renderSummary();}
   function renderSummary(){const entries=Object.entries(cart);const total=entries.reduce((sum,[id,data])=>sum+Number(data.qty||0),0);document.getElementById('cartTotalQty').textContent=formatQty(total);document.getElementById('cartSummaryText').textContent=entries.length?entries.length+' item(s) in request':'No supplies added yet.';mobileCount.textContent=entries.length;const draftCount=document.getElementById('branchDraftCount');if(draftCount)draftCount.textContent=entries.length;reviewBtn.disabled=entries.length===0;}
   function renderAll(){renderCatalog();renderCart();}
   function openCart(){cartPanel.classList.add('open');cartBackdrop.classList.add('open');cartPanel.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';}
   function closeCart(){cartPanel.classList.remove('open');cartBackdrop.classList.remove('open');cartPanel.setAttribute('aria-hidden','true');document.body.style.overflow='';}
   function cartErrors(){const errors=[];if(!Object.keys(cart).length)errors.push('Add at least one supply item.');Object.entries(cart).forEach(([id,data])=>{const item=itemById(id);if(!item)return;if(Number(data.qty)<=0)errors.push(item.name+': enter a valid quantity.');if(item.status==='out')errors.push(item.name+': this item is currently out of stock.');});return errors;}
   function reviewErrors(){const errors=cartErrors();if(!reviewPurpose.value.trim())errors.push('Purpose / justification is required.');Object.entries(cart).forEach(([id,data])=>{const item=itemById(id);if(item&&item.accountable&&(!String(data.usage_reason||'').trim()||!String(data.assigned_to||'').trim()))errors.push(item.name+': accountable reason and assigned employee are required.');});return errors;}
   function renderReviewItems(){const reviewItems=document.getElementById('reviewItems');reviewItems.innerHTML='';Object.entries(cart).forEach(([id,data])=>{const item=itemById(id);if(!item)return;const div=document.createElement('div');div.className='review-item';div.dataset.itemId=id;div.innerHTML='<div class="review-item-top"><div><strong>'+escapeHtml(item.name)+'</strong><div class="meta">'+escapeHtml(item.category+' • '+statusLabel(item))+'</div></div><div class="review-qty">'+formatQty(data.qty)+' '+escapeHtml(item.uom)+'</div></div>'+(item.accountable?'<div class="review-accountable-fields"><div class="form-group"><label>Accountable Reason *</label><select class="review-reason"><option value="">Select reason</option><option value="NEW">New</option><option value="REPLACEMENT">Replacement</option><option value="DAMAGED">Damaged</option><option value="LOST">Lost</option></select></div><div class="form-group"><label>Assigned Employee *</label><input class="review-assigned" maxlength="150" placeholder="Employee name or ID"></div></div>':'');reviewItems.appendChild(div);if(item.accountable){const reason=div.querySelector('.review-reason'),assigned=div.querySelector('.review-assigned');reason.value=data.usage_reason||'';assigned.value=data.assigned_to||'';reason.addEventListener('change',()=>{setCartField(id,'usage_reason',reason.value);div.classList.remove('invalid');});assigned.addEventListener('input',()=>{setCartField(id,'assigned_to',assigned.value);div.classList.remove('invalid');});}});}
   function showReviewValidation(errors){reviewValidation.hidden=!errors.length;reviewValidation.textContent=errors.length?errors.join(' '):'';document.querySelectorAll('.review-item').forEach(node=>node.classList.remove('invalid'));if(errors.length){Object.entries(cart).forEach(([id,data])=>{const item=itemById(id);if(item&&item.accountable&&(!String(data.usage_reason||'').trim()||!String(data.assigned_to||'').trim()))document.querySelector('.review-item[data-item-id="'+id+'"]')?.classList.add('invalid');});}}
   function openReview(){const errors=cartErrors();if(errors.length){showBranchToast(errors.join(' '),true);openCart();return;}closeCart();const entries=Object.entries(cart),total=entries.reduce((sum,[id,data])=>sum+Number(data.qty||0),0);reviewPurpose.value=purposeHidden.value||reviewPurpose.value;reviewDate.value=dateHidden.value||reviewDate.value;document.getElementById('reviewItemCount').textContent=entries.length;document.getElementById('reviewTotalQty').textContent=formatQty(total);renderReviewItems();const warning=document.getElementById('reviewWarnings');warning.hidden=true;warning.textContent='';showReviewValidation([]);reviewDrawer.classList.add('open');reviewBackdrop.classList.add('open');reviewDrawer.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';setTimeout(()=>reviewPurpose.focus(),220);}
   function closeReview(){purposeHidden.value=reviewPurpose.value.trim();dateHidden.value=reviewDate.value;saveDraft();reviewDrawer.classList.remove('open');reviewBackdrop.classList.remove('open');reviewDrawer.setAttribute('aria-hidden','true');document.body.style.overflow='';}
   function applyFilters(){page=1;renderCatalog();}
   category.addEventListener('change',applyFilters);availability.addEventListener('change',applyFilters);document.getElementById('catalogSearchBtn').addEventListener('click',applyFilters);search.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();applyFilters();}});document.getElementById('catalogClearBtn').addEventListener('click',()=>{search.value='';category.value='';availability.value='all';page=1;renderCatalog();search.focus();});
   [reviewPurpose,reviewDate].forEach(el=>el.addEventListener('input',saveDraft));mobileBtn.addEventListener('click',openCart);document.getElementById('cartMobileClose').addEventListener('click',closeCart);cartBackdrop.addEventListener('click',closeCart);reviewBtn.addEventListener('click',openReview);document.getElementById('requestReviewClose').addEventListener('click',closeReview);document.getElementById('backToCartBtn').addEventListener('click',()=>{closeReview();openCart();});reviewBackdrop.addEventListener('click',closeReview);submitBtn.addEventListener('click',()=>{const errors=reviewErrors();showReviewValidation(errors);if(errors.length){showBranchToast('Complete the highlighted request details.',true);return;}purposeHidden.value=reviewPurpose.value.trim();dateHidden.value=reviewDate.value;saveDraft();renderCart();isSubmitting=true;submitBtn.disabled=true;submitBtn.textContent='Submitting...';form.submit();});document.addEventListener('keydown',event=>{if(event.key==='Escape'){if(reviewDrawer.classList.contains('open'))closeReview();else closeCart();}});form.addEventListener('submit',event=>{if(!isSubmitting)event.preventDefault();});window.addEventListener('beforeunload',event=>{if(!isSubmitting&&Object.keys(cart).length){event.preventDefault();event.returnValue='';}});
   renderAll();
 }

 const requestedCardId=<?php echo intval($_GET['request_id'] ?? 0); ?>;
 if(requestedCardId>0){const requestedCard=document.getElementById('request-'+requestedCardId);if(requestedCard){requestedCard.scrollIntoView({behavior:'smooth',block:'center'});requestedCard.style.boxShadow='0 0 0 3px rgba(36,90,196,.22),0 10px 30px rgba(18,61,120,.08)';}}
 const inventoryItems=<?php echo json_encode($inventoryClientData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
 const drawer=document.getElementById('stockDrawer');
 if(!drawer)return;
 const backdrop=document.getElementById('stockDrawerBackdrop');
 const closeBtn=document.getElementById('stockDrawerClose');
 const toast=document.getElementById('inventoryToast');
 const views={
   manage:document.getElementById('stockManageView'),
   details:document.getElementById('supplyDetailsView'),
   history:document.getElementById('stockHistoryView'),
   changes:document.getElementById('changeHistoryView'),
   lists:document.getElementById('masterListsView'),
   import:document.getElementById('importExportView'),
   merge:document.getElementById('mergeSupplyView')
 };
 const movementForm=document.getElementById('stockMovementForm');
 const detailsForm=document.getElementById('supplyDetailsForm');
 const bulkForm=document.getElementById('bulkSupplyForm');
 let activeItemId=0;
 let toastTimer=null;

 function num(value){const n=Number(value||0);return Number.isInteger(n)?String(n):n.toFixed(2).replace(/0+$/,'').replace(/\.$/,'');}
 function money(value){return value===null||value===''||typeof value==='undefined'?'N/A':'₱'+Number(value).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
 function itemUnit(item,value){return num(value)+' '+item.uom;}
 function movementLabel(type){return String(type||'').replace(/_/g,' ').toLowerCase().replace(/\b\w/g,c=>c.toUpperCase());}
 function escapeHtml(v){return String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));}
 function showToast(message,isError){if(!toast)return;toast.textContent=message;toast.classList.toggle('error',!!isError);toast.classList.add('show');clearTimeout(toastTimer);toastTimer=setTimeout(()=>toast.classList.remove('show'),3600);}
 function closeMenus(){document.querySelectorAll('.more-menu.open').forEach(m=>{m.classList.remove('open');const b=m.querySelector('.more-menu-toggle');if(b)b.setAttribute('aria-expanded','false');});}
 function setView(view){Object.entries(views).forEach(([key,node])=>{if(node)node.hidden=key!==view;});const titles={manage:['Manage Stock','Update one item with a clear before-and-after preview.'],details:[activeItemId?'Edit Supply Details':'Add Supply',activeItemId?'Update master data without changing stock balances.':'Create a supply item without editing code.'],history:['Stock History','Review recent logged inventory movements.'],changes:['Change History','Review who changed the supply master and when.'],lists:['Categories & UOM','Maintain reusable dropdown values without editing code.'],import:['Import / Export','Move the supply master through an Excel-compatible CSV.'],merge:['Merge Duplicate','Archive a duplicate while preserving historical records.']};const t=titles[view]||['Supply Inventory',''];document.getElementById('stockDrawerTitle').textContent=t[0];document.getElementById('stockDrawerSubtitle').textContent=t[1];}
 function openDrawer(itemId,view){activeItemId=Number(itemId||0);document.querySelectorAll('.inventory-table tr.selected-row').forEach(r=>r.classList.remove('selected-row'));if(activeItemId){const row=document.getElementById('inventory-row-'+activeItemId);if(row)row.classList.add('selected-row');}setView(view);const item=inventoryItems[activeItemId];if(view==='manage'&&item)populateManage(item);if(view==='details')populateDetails(item||null);if(view==='history'&&item)populateHistory(item);if(view==='changes'&&item)populateChanges(item);if(view==='merge'&&item)populateMerge(item);backdrop.classList.add('open');drawer.classList.add('open');drawer.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';closeMenus();}
 function closeDrawer(){backdrop.classList.remove('open');drawer.classList.remove('open');drawer.setAttribute('aria-hidden','true');document.body.style.overflow='';document.querySelectorAll('.inventory-table tr.selected-row').forEach(r=>r.classList.remove('selected-row'));}
 function historyHtml(history,latestOnly){const rows=Array.isArray(history)?history:[];const selected=latestOnly?rows.slice(0,1):rows;if(!selected.length)return '<div class="empty-history">No stock movement has been recorded yet.</div>';return selected.map(h=>'<div class="movement-card"><strong>'+escapeHtml(movementLabel(h.movement_type))+' • '+escapeHtml(num(h.quantity))+'</strong><div class="movement-line"><span>'+escapeHtml(num(h.before_on_hand))+' → '+escapeHtml(num(h.after_on_hand))+'</span><span>'+escapeHtml(h.created_at||'')+'</span></div><div class="movement-line"><span>'+escapeHtml(h.reason||'No reason')+'</span><span>'+escapeHtml(h.reference_no||'No reference')+'</span></div><div class="movement-line"><span>'+escapeHtml(h.performed_by_email||'System user')+'</span><span></span></div></div>').join('');}
 function changesHtml(changes){const rows=Array.isArray(changes)?changes:[];if(!rows.length)return '<div class="empty-history">No supply master change has been recorded yet.</div>';return rows.map(h=>'<div class="change-card"><strong>'+escapeHtml(movementLabel(h.action))+'</strong><div class="meta">'+escapeHtml(h.notes||'Supply master updated.')+'</div><div class="movement-line"><span>'+escapeHtml(h.email||'System user')+'</span><span>'+escapeHtml(h.created_at||'')+'</span></div></div>').join('');}
 function populateManage(item){document.getElementById('manageItemName').textContent=item.item_description;document.getElementById('manageItemMeta').textContent=item.category+' • '+item.item_code+' • '+item.uom;document.getElementById('manageOnHand').textContent=itemUnit(item,item.on_hand);document.getElementById('manageReserved').textContent=itemUnit(item,item.reserved);document.getElementById('manageAvailable').textContent=itemUnit(item,item.available);document.getElementById('movementItemId').value=item.id;document.getElementById('movementAction').value='stock_in';document.getElementById('movementDirection').value='ADD';document.getElementById('movementQuantity').value='';document.getElementById('movementReference').value='';document.getElementById('movementReasonPreset').value='';document.getElementById('movementOtherReason').value='';document.getElementById('otherReasonGroup').style.display='none';document.getElementById('recentMovementContent').innerHTML=historyHtml(item.history,true);syncMovementControls();updatePreview();setTimeout(()=>document.getElementById('movementQuantity').focus(),240);}
 function setSelectValue(select,value){if(!select)return;const exists=Array.from(select.options).some(o=>o.value===String(value||''));if(value&&!exists){const option=new Option(value,value);select.add(option);}select.value=value||'';}
 function populateDetails(item){detailsForm.reset();document.getElementById('detailsConfirmSimilar').value='0';document.getElementById('detailsItemId').value=item?item.id:'';document.getElementById('detailsHeading').textContent=item?item.item_description:'New Supply';document.getElementById('detailsCode').textContent=item?(item.item_code+' • Stock balances are edited separately.'):'Item code will be generated automatically.';document.getElementById('detailsDescription').value=item?item.item_description:'';setSelectValue(document.getElementById('detailsCategory'),item?item.category:'');setSelectValue(document.getElementById('detailsUom'),item?item.uom:'');document.getElementById('detailsThreshold').value=item?num(item.threshold):'0';document.getElementById('detailsTarget').value=item?num(item.target_stock):'0';const priceInput=document.getElementById('detailsUnitPrice');if(priceInput)priceInput.value=item&&item.unit_price!==null&&typeof item.unit_price!=='undefined'?Number(item.unit_price).toFixed(2):'';document.getElementById('detailsSupplier').value=item?item.preferred_supplier||'':'';document.getElementById('detailsAliases').value=item?item.search_aliases||'':'';document.getElementById('detailsAccountable').checked=!!(item&&Number(item.is_accountable)===1);document.getElementById('detailsActive').checked=item?Number(item.is_active)===1:true;document.getElementById('detailsRemovePhoto').checked=false;const preview=document.getElementById('detailsPhotoPreview');const placeholder=document.getElementById('detailsPhotoPlaceholder');const removeLabel=document.getElementById('removePhotoLabel');if(item&&item.photo_path){preview.src=item.photo_path;preview.hidden=false;placeholder.hidden=true;removeLabel.hidden=false;}else{preview.removeAttribute('src');preview.hidden=true;placeholder.hidden=false;removeLabel.hidden=true;}setTimeout(()=>document.getElementById('detailsDescription').focus(),240);}
 function populateHistory(item){document.getElementById('historyItemName').textContent=item.item_description;document.getElementById('historyItemMeta').textContent=item.category+' • '+item.item_code+' • '+item.uom;document.getElementById('stockHistoryContent').innerHTML=historyHtml(item.history,false);}
 function populateChanges(item){document.getElementById('changeItemName').textContent=item.item_description;document.getElementById('changeItemMeta').textContent=item.category+' • '+item.item_code+' • '+item.uom;document.getElementById('changeHistoryContent').innerHTML=changesHtml(item.changes);}
 function populateMerge(item){document.getElementById('mergeSourceName').textContent=item.item_description;document.getElementById('mergeSourceMeta').textContent=item.category+' • '+item.item_code+' • On hand: '+itemUnit(item,item.on_hand);document.getElementById('mergeSourceId').value=item.id;const select=document.getElementById('mergeTargetId');select.value='';Array.from(select.options).forEach(o=>{o.disabled=Number(o.value)===Number(item.id);});}
 function syncMovementControls(){const action=document.getElementById('movementAction').value;const direction=document.getElementById('movementDirection');const group=document.getElementById('directionGroup');if(action==='stock_in'){direction.value='ADD';group.style.display='none';}else group.style.display='block';updatePreview();}
 function updatePreview(){const item=inventoryItems[activeItemId];if(!item)return;const action=document.getElementById('movementAction').value;const direction=action==='stock_in'?'ADD':document.getElementById('movementDirection').value;const qty=Math.max(0,Number(document.getElementById('movementQuantity').value||0));const sign=direction==='DEDUCT'?-1:1;const result=Number(item.on_hand)+(sign*qty);const availableAfter=result-Number(item.reserved);document.getElementById('previewCurrent').textContent=itemUnit(item,item.on_hand);document.getElementById('previewMovement').textContent=(sign>0?'+':'-')+itemUnit(item,qty);document.getElementById('previewResult').textContent=itemUnit(item,Math.max(0,result));const preview=document.getElementById('stockPreview');const button=document.getElementById('confirmMovementBtn');let invalid=false;let message=qty>0?'Ready to confirm.':'Enter a quantity to preview the result.';if(direction==='DEDUCT'&&qty>Number(item.available)){invalid=true;message='Invalid: deduction exceeds available stock or touches reserved stock.';}if(result<0||availableAfter<0){invalid=true;message='Invalid: this movement would create a negative balance.';}preview.classList.toggle('invalid',invalid);document.getElementById('previewMessage').textContent=message;button.disabled=invalid||qty<=0;}
 function updateRow(item){inventoryItems[item.id]=Object.assign({},inventoryItems[item.id]||{},item,{history:item.history||(inventoryItems[item.id]&&inventoryItems[item.id].history)||[],changes:item.changes||(inventoryItems[item.id]&&inventoryItems[item.id].changes)||[]});const row=document.getElementById('inventory-row-'+item.id);if(!row)return;row.classList.remove('low','out','inactive');if(item.row_class)row.classList.add(item.row_class);row.querySelector('.item-name').textContent=item.item_description;const categoryCode=row.querySelector('.item-category-code');if(categoryCode)categoryCode.textContent=item.category+' • '+item.item_code+(Number(item.is_accountable)===1?' • ACCOUNTABLE':'');const priceCell=row.querySelector('.cell-unit-price');if(priceCell)priceCell.innerHTML='<b>'+escapeHtml(money(item.unit_price))+'</b><div class="meta">per '+escapeHtml(String(item.uom||'').toLowerCase())+'</div>';row.querySelector('.cell-on-hand').textContent=itemUnit(item,item.on_hand);row.querySelector('.cell-reserved').textContent=num(item.reserved);row.querySelector('.cell-available').innerHTML='<b>'+escapeHtml(num(item.available))+'</b>';row.querySelector('.threshold-value').textContent=num(item.threshold);const target=row.querySelector('.target-value');if(target)target.textContent='Target: '+num(item.target_stock);row.querySelector('.cell-status').innerHTML='<span class="pill '+escapeHtml(item.status_class)+'">'+escapeHtml(item.status)+'</span>';let supplier=row.querySelector('.supplier-line');if(item.preferred_supplier){if(!supplier){supplier=document.createElement('div');supplier.className='supplier-line';row.querySelector('.item-cell>div:last-child').appendChild(supplier);}supplier.textContent='Supplier: '+item.preferred_supplier;}else if(supplier)supplier.remove();const manage=row.querySelector('.manage-stock-btn');if(manage)manage.disabled=Number(item.is_active)!==1||Number(item.merged_into_item_id)>0;const toggle=row.querySelector('.toggle-active-btn');if(toggle){toggle.textContent=Number(item.is_active)===1?'Deactivate Item':'Reactivate Item';toggle.disabled=Number(item.merged_into_item_id)>0;}}
 function updateSummary(summary){if(!summary)return;[['inventoryTotalItems','total_items'],['inventoryActiveCount','active_count'],['inventoryInactiveCount','inactive_count'],['inventoryLowCount','low_count'],['inventoryOutCount','out_count']].forEach(([id,key])=>{const node=document.getElementById(id);if(node)node.textContent=summary[key]??0;});}
 async function submitAjax(source,button,extra){const original=button?button.textContent:'';if(button){button.classList.add('loading-btn');button.textContent='Saving...';}try{const body=source instanceof FormData?source:new FormData(source);if(extra)Object.entries(extra).forEach(([key,value])=>body.set(key,value));const response=await fetch('admin_supplies.php?mode=inventory',{method:'POST',body,headers:{'X-Requested-With':'XMLHttpRequest'}});let data;try{data=await response.json();}catch(e){throw Object.assign(new Error('The server returned an unexpected response.'),{payload:{}});}if(!response.ok||!data.success)throw Object.assign(new Error(data.message||'Unable to save changes.'),{payload:data});if(data.item){const current=inventoryItems[data.item.id]||{};inventoryItems[data.item.id]=Object.assign({},current,data.item,{history:data.history||current.history||[],changes:data.changes||current.changes||[]});updateRow(inventoryItems[data.item.id]);}updateSummary(data.summary);showToast(data.message||'Changes saved.',false);return data;}catch(error){showToast(error.message||'Unable to save changes.',true);throw error;}finally{if(button){button.classList.remove('loading-btn');button.textContent=original;}}}
 function actionFormData(action,fields){const fd=new FormData(bulkForm);fd.set('ajax','1');fd.set('action',action);Object.entries(fields||{}).forEach(([k,v])=>fd.set(k,v));return fd;}

 document.getElementById('addSupplyBtn')?.addEventListener('click',()=>openDrawer(0,'details'));
 document.getElementById('manageListsBtn')?.addEventListener('click',()=>openDrawer(0,'lists'));
 document.getElementById('importExportBtn')?.addEventListener('click',()=>openDrawer(0,'import'));
 document.querySelectorAll('.manage-stock-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer(Number(btn.dataset.itemId),'manage')));
 document.querySelectorAll('.edit-settings-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer(Number(btn.dataset.itemId),'details')));
 document.querySelectorAll('.view-history-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer(Number(btn.dataset.itemId),'history')));
 document.querySelectorAll('.view-changes-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer(Number(btn.dataset.itemId),'changes')));
 document.querySelectorAll('.merge-item-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer(Number(btn.dataset.itemId),'merge')));
 {const eid=Number(new URLSearchParams(location.search).get('edit')||0);if(eid&&inventoryItems[eid]&&document.querySelector('.edit-settings-btn[data-item-id="'+eid+'"]'))openDrawer(eid,'details');} // deep link from Inventory popup "Edit item"
 document.querySelectorAll('.more-menu-toggle').forEach(btn=>btn.addEventListener('click',e=>{e.stopPropagation();const menu=btn.closest('.more-menu');const list=menu.querySelector('.more-menu-list');const opening=!menu.classList.contains('open');closeMenus();if(opening){const rect=btn.getBoundingClientRect();list.style.top=(rect.bottom+6)+'px';list.style.left=Math.max(8,Math.min(window.innerWidth-233,rect.right-225))+'px';menu.classList.add('open');btn.setAttribute('aria-expanded','true');}}));
 document.querySelectorAll('.toggle-active-btn').forEach(btn=>btn.addEventListener('click',async()=>{if(btn.disabled)return;const item=inventoryItems[Number(btn.dataset.itemId)];if(!item)return;closeMenus();const activating=Number(item.is_active)!==1;if(!confirm((activating?'Reactivate ':'Deactivate ')+item.item_description+'?'))return;try{await submitAjax(actionFormData('toggle_supply_item',{item_id:item.id,active:activating?'1':'0'}),null);setTimeout(()=>location.reload(),450);}catch(e){}}));
 document.addEventListener('click',e=>{if(!e.target.closest('.more-menu'))closeMenus();});window.addEventListener('resize',closeMenus);window.addEventListener('scroll',closeMenus,true);
 closeBtn.addEventListener('click',closeDrawer);backdrop.addEventListener('click',closeDrawer);document.querySelectorAll('.drawer-cancel').forEach(btn=>btn.addEventListener('click',closeDrawer));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&drawer.classList.contains('open'))closeDrawer();});
 document.getElementById('movementAction').addEventListener('change',syncMovementControls);document.getElementById('movementDirection').addEventListener('change',updatePreview);document.getElementById('movementQuantity').addEventListener('input',updatePreview);
 document.querySelectorAll('.quick-qty button').forEach(btn=>btn.addEventListener('click',()=>{const input=document.getElementById('movementQuantity');input.value=num(Number(input.value||0)+Number(btn.dataset.qty||0));updatePreview();}));
 document.getElementById('movementReasonPreset').addEventListener('change',e=>{document.getElementById('otherReasonGroup').style.display=e.target.value==='OTHER'?'block':'none';if(e.target.value==='OTHER')document.getElementById('movementOtherReason').focus();});
 movementForm.addEventListener('submit',async e=>{e.preventDefault();const preset=document.getElementById('movementReasonPreset').value;const other=document.getElementById('movementOtherReason').value.trim();const reason=preset==='OTHER'?other:preset;if(!reason){showToast('Select or enter a reason.',true);return;}document.getElementById('movementReason').value=reason;try{await submitAjax(movementForm,document.getElementById('confirmMovementBtn'));closeDrawer();}catch(err){}});
 detailsForm.addEventListener('submit',async e=>{e.preventDefault();try{await submitAjax(detailsForm,document.getElementById('saveSupplyBtn'));closeDrawer();setTimeout(()=>location.reload(),450);}catch(err){const payload=err.payload||{};if(payload.requires_confirmation&&Array.isArray(payload.similar_matches)){const names=payload.similar_matches.map(x=>'• '+x.item_description+' ('+x.item_code+')').join('\n');if(confirm('Similar supplies were found:\n\n'+names+'\n\nSave anyway?')){document.getElementById('detailsConfirmSimilar').value='1';try{await submitAjax(detailsForm,document.getElementById('saveSupplyBtn'));closeDrawer();setTimeout(()=>location.reload(),450);}catch(e2){}}}}});
 document.getElementById('detailsPhoto').addEventListener('change',e=>{const file=e.target.files&&e.target.files[0];if(!file)return;const preview=document.getElementById('detailsPhotoPreview');preview.src=URL.createObjectURL(file);preview.hidden=false;document.getElementById('detailsPhotoPlaceholder').hidden=true;});
 document.querySelectorAll('.list-add-form,.list-row-form').forEach(form=>form.addEventListener('submit',async e=>{e.preventDefault();const submitter=e.submitter;const fd=new FormData(form);if(submitter&&submitter.name)fd.set(submitter.name,submitter.value);try{await submitAjax(fd,submitter||form.querySelector('button'));setTimeout(()=>location.reload(),450);}catch(err){}}));
 document.getElementById('masterImportForm').addEventListener('submit',async e=>{e.preventDefault();if(!confirm('Import this supply master CSV? The batch will be rejected if any row is invalid.'))return;try{await submitAjax(e.currentTarget,document.getElementById('importMasterBtn'));setTimeout(()=>location.reload(),500);}catch(err){}});
 document.getElementById('mergeSupplyForm').addEventListener('submit',async e=>{e.preventDefault();const item=inventoryItems[activeItemId];if(!confirm('Merge and archive '+(item?item.item_description:'this item')+'? This cannot be undone from the UI.'))return;try{await submitAjax(e.currentTarget,document.getElementById('confirmMergeBtn'));setTimeout(()=>location.reload(),500);}catch(err){}});

 const itemChecks=Array.from(document.querySelectorAll('.item-select'));const selectAll=document.getElementById('selectAllItems');const bulkBar=document.getElementById('bulkBar');
 function updateBulk(){const selected=itemChecks.filter(c=>c.checked);document.getElementById('bulkCount').textContent=selected.length;bulkBar.hidden=selected.length===0;if(selectAll){selectAll.checked=selected.length>0&&selected.length===itemChecks.length;selectAll.indeterminate=selected.length>0&&selected.length<itemChecks.length;}}
 itemChecks.forEach(c=>c.addEventListener('change',updateBulk));selectAll?.addEventListener('change',()=>{itemChecks.forEach(c=>c.checked=selectAll.checked);updateBulk();});document.getElementById('bulkClearBtn')?.addEventListener('click',()=>{itemChecks.forEach(c=>c.checked=false);updateBulk();});
 async function runBulk(active){const selected=itemChecks.filter(c=>c.checked).map(c=>c.value);if(!selected.length)return;if(!confirm((active?'Reactivate ':'Deactivate ')+selected.length+' selected item(s)?'))return;const fd=new FormData(bulkForm);fd.set('active',active?'1':'0');selected.forEach(id=>fd.append('item_ids[]',id));try{await submitAjax(fd,active?document.getElementById('bulkActivateBtn'):document.getElementById('bulkDeactivateBtn'));setTimeout(()=>location.reload(),450);}catch(e){}}
 document.getElementById('bulkActivateBtn')?.addEventListener('click',()=>runBulk(true));document.getElementById('bulkDeactivateBtn')?.addEventListener('click',()=>runBulk(false));
})();
</script>
<script>
(function(){
 const movements=<?php echo json_encode($movementClientData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
 const drawer=document.getElementById('movementDrawer');
 if(!drawer)return;
 const backdrop=document.getElementById('movementDrawerBackdrop');
 const closeTop=document.getElementById('movementDrawerClose');
 const closeBottom=document.getElementById('movementDrawerCloseBottom');
 const cancel=document.getElementById('movementDrawerCancel');
 const reversalBox=document.getElementById('movementReversalBox');
 const closeOnly=document.getElementById('movementCloseOnly');
 function num(v){const n=Number(v||0);return Number.isInteger(n)?n.toLocaleString():n.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
 function text(id,value){const node=document.getElementById(id);if(node)node.textContent=value||'—';}
 function openMovement(id,showReversal){const movement=movements[id];if(!movement)return;text('movementItemName',movement.item_description);text('movementItemMeta',movement.item_code+' • '+movement.category+' • '+movement.uom);text('movementDrawerSubtitle','Movement #'+movement.id);text('movementTypeText',movement.type_label+' / '+movement.flow);text('movementQtyText',(movement.flow==='IN'?'+':(movement.flow==='OUT'?'-':''))+num(movement.quantity)+' '+movement.uom);text('movementBalanceText',num(movement.before)+' → '+num(movement.after)+' '+movement.uom);text('movementDateText',movement.created_at);text('movementReferenceText',movement.reference||'No reference');text('movementBranchText',(movement.branch||'No branch')+(movement.request_no?' • '+movement.request_no:''));text('movementUserText',movement.performed_by||'System user');text('movementStatusText',movement.reversed_at?'Reversed':(movement.is_reversal?'Reversal Entry':'Active'));text('movementReasonText',movement.reversal_reason&&movement.reversed_at?movement.reason+' | Reversal: '+movement.reversal_reason:(movement.reason||'No reason recorded'));const canReverse=Boolean(movement.can_reverse)&&showReversal;reversalBox.hidden=!canReverse;closeOnly.hidden=canReverse;document.getElementById('reversalMovementId').value=movement.id;const reason=document.querySelector('#movementReversalForm textarea[name="reversal_reason"]');if(reason)reason.value='';drawer.classList.add('open');backdrop.classList.add('open');drawer.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';if(canReverse&&reason)setTimeout(()=>reason.focus(),220);}
 function closeMovement(){drawer.classList.remove('open');backdrop.classList.remove('open');drawer.setAttribute('aria-hidden','true');document.body.style.overflow='';}
 document.querySelectorAll('.view-movement-btn').forEach(btn=>btn.addEventListener('click',()=>openMovement(Number(btn.dataset.movementId),btn.dataset.canReverse==='1')));
 [closeTop,closeBottom,cancel,backdrop].forEach(node=>node&&node.addEventListener('click',closeMovement));
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&drawer.classList.contains('open'))closeMovement();});
})();
</script>
</body></html>
